<?php

namespace App\Services\Consultas;

use App\Jobs\VerificarCertidaoPedidoJob;
use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\FranquiaConsumoRegistro;
use App\Services\Consultas\Cartorio\ConferenciaOnr;
use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\Contracts\FonteAvisaProximaConferencia;
use App\Services\Consultas\Contracts\FonteCodigoNoPdf;
use App\Services\Consultas\Contracts\FonteConferenciaEmSegundos;
use App\Services\Consultas\Contracts\FonteContextoPedido;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Contracts\FonteExigeCodigoNoPdf;
use App\Services\Consultas\Saude\EntregaPendencia;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Máquina de estados dos pedidos de certidão de 2 etapas (docs/verticais/advocacia/certidoes.md
 * fase 4). `criar()` nasce da etapa 1 bem-sucedida (chamada pelo ProcessarConsultaJob); `verificar()`
 * é o passo do follow-up disparado pelo sweep e, na conferência contínua, por delay de 30 s:
 * reivindica o pedido (claim atômico), polla a etapa 2, e ao emitir arquiva o PDF, grava em
 * `certidoes` e atualiza o card do lote. A agenda persiste em `proxima_verificacao_em`;
 * o sweep recupera delays perdidos e o claim atômico impede duas execuções do mesmo vencimento.
 */
class CertidaoPedidoService
{
    public function __construct(
        private FonteRegistry $registry,
        private ThrottleProvider $throttle,
        private ComprovanteArquivador $arquivador,
        private CertidaoRegistro $registro,
        private ProviderResolver $providerResolver,
    ) {}

    /**
     * Cria o pedido a partir da etapa 1 bem-sucedida e agenda a 1ª verificação da etapa 2.
     * Null quando a etapa 1 não devolveu as chaves de correlação (o chamador trata como falha).
     */
    public function criar(
        FonteDuasEtapas $fonte,
        array $alvo,
        array $etapa1Data,
        int $userId,
        string $alvoTipo,
        int $alvoId,
        string $documento,
        ?int $loteId,
        ?float $precoVenda = null,
    ): ?CertidaoPedido {
        if ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaDiretaFonte
            && isset($etapa1Data['_pedido_vm_id'])) {
            $intencao = CertidaoPedido::findOrFail((int) $etapa1Data['_pedido_vm_id']);
            if ($intencao->alvo_tipo !== $alvoTipo || (int) $intencao->{$alvoTipo.'_id'} !== $alvoId) {
                throw new \LogicException('Intenção de matrícula pertence a outro alvo.');
            }

            return app(\App\Services\Consultas\Cartorio\MatriculaOnrPedidoService::class)->ativar(
                $intencao, $userId, $loteId, (string) ($etapa1Data['numero_pedido'] ?? ''));
        }
        if ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte
            && isset($etapa1Data['_pedido_certidao_id'])) {
            $intencao = CertidaoPedido::findOrFail((int) $etapa1Data['_pedido_certidao_id']);
            if ($intencao->alvo_tipo !== $alvoTipo || (int) $intencao->{$alvoTipo.'_id'} !== $alvoId) {
                throw new \LogicException('Intenção de certidão pertence a outro alvo.');
            }

            return app(\App\Services\Consultas\Cartorio\CertidaoOnrPedidoService::class)->ativar(
                $intencao, $userId, $loteId, (string) ($etapa1Data['numero_pedido'] ?? ''));
        }
        $correlacao = $fonte->extrairCorrelacao($etapa1Data);
        if ($correlacao === []) {
            return null;
        }

        $documento = Documento::normalizar($documento) ?? '';
        $conferente = app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($fonte);
        $agenda = $conferente instanceof FonteConferenciaEmSegundos ? $conferente : $fonte;
        $prox = $this->agendar($agenda, $agenda->prazoInicialMinutos());

        // Contexto do ALVO congelado aqui porque a etapa 2 de algumas fontes não o devolve:
        // `matric/download` responde só `informacoes_conta` + `site_receipt`, e sem isto o card
        // do lote #301 exibiu um PDF de R$ 44,00 sem dizer de qual imóvel era.
        $alvoContexto = $fonte instanceof FonteContextoPedido
            ? ($fonte->contextoPedido($alvo) ?: [])
            : [];

        // 💰 Preço REAL cobrado por esta célula (fix #2, 2026-09-30). Fonte de preço ESTÁTICO
        // (certidao_tjsp/tjms/tjsc/tjrj — sem `FonteContextoPedido`) nunca congelava `preco.total`,
        // e `estornar()` recomputava pela tabela VIGENTE: uma célula coberta pela cota da franquia
        // (vendida a R$ 0) virava reembolso do preço cheio nunca cobrado, e nada marcava a unidade
        // da cota como devolvida. Cartório já traz o próprio breakdown (`preco.emolumento` + margem
        // do tier) — não sobrescreve.
        if ($precoVenda !== null && ! isset($alvoContexto['preco'])) {
            $alvoContexto['preco'] = ['total' => $precoVenda];
        }

        $pedido = CertidaoPedido::create([
            'user_id' => $userId,
            'cliente_id' => $alvoTipo === 'cliente' ? $alvoId : null,
            'participante_id' => $alvoTipo === 'participante' ? $alvoId : null,
            'alvo_tipo' => $alvoTipo,
            'alvo_documento' => $documento,
            'tipo' => $fonte->chave(),
            'slug_obter' => $fonte->slugObter($alvo),
            'estado' => CertidaoPedido::SOLICITADA,
            'correlacao' => $correlacao,
            'alvo_contexto' => $alvoContexto !== [] ? $alvoContexto : null,
            'tentativas' => 0,
            'proxima_verificacao_em' => $prox,
            'consulta_lote_id' => $loteId,
            'solicitado_em' => now(),
        ]);

        // Pedido aceito = documento vigente na nossa conta PJ. Registrar aqui é o que faz a PRÓXIMA
        // venda do mesmo imóvel ser recusada na tela, antes do débito, em vez de virar o ciclo
        // cobrar-recusar-estornar dos lotes #298 a #300.
        if ($fonte instanceof FonteContextoPedido && is_array($pedido->alvo_contexto)) {
            app(RegistroPedidosCartorio::class)->registrar(
                $fonte->chave(),
                $pedido->alvo_contexto,
                $userId,
                CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
                $correlacao['numero_pedido'] ?? null,
                $loteId,
            );

            // 🔴 O EMOLUMENTO no ledger — o mesmo instante, pelo mesmo motivo: pedido aceito é
            // dinheiro que saiu da nossa conta pré-paga no portal. Até 2026-08-31 ele não era
            // registrado em lugar nenhum (`provedor_custos` só via o que a InfoSimples fatura,
            // sob o provedor `infosimples`), então o saldo DERIVADO do `ridigital` descontava
            // sempre zero e ficava parado no último marco — o alerta de caixa baixo nunca
            // dispararia. Medido: derivado R$ 130,34 contra R$ 81,30 reais no portal.
            $emolumento = (float) (((array) $pedido->alvo_contexto)['preco']['emolumento'] ?? 0);
            app(\App\Services\Provedores\RegistroCustoProvedor::class)->registrarEmolumento(
                \App\Services\Provedores\SaldoProvedorService::RIDIGITAL,
                $fonte->chave(),
                $emolumento,
                $loteId,
            );
        }

        if ($agenda instanceof FonteConferenciaEmSegundos) {
            VerificarCertidaoPedidoJob::dispatch($pedido->id)->delay($prox);
        }

        // O sweep recupera delays perdidos; o claim atômico impede conferências duplicadas.
        return $pedido;
    }

    /**
     * Cria o pedido da trilha E-MAIL (docs/verticais/advocacia/certidoes.md): a etapa 1 foi
     * aceita mas o tribunal entrega o PDF por e-mail (CJF). Não tem `slug_obter` — não é pollado;
     * o `CertidaoEmailIngestor` (F2) o finaliza quando o e-mail chega. `proxima_verificacao_em` =
     * DEADLINE do timeout (o sweep falha o pedido se o e-mail não chegou até lá).
     *
     * Idempotente: um pedido e-mail ABERTO já existente pro mesmo alvo/fonte/lote não duplica
     * (o lote pode reprocessar no retry).
     */
    public function criarEmail(
        FonteEntregaEmail $fonte,
        array $alvo,
        array $bloco,
        int $userId,
        string $alvoTipo,
        int $alvoId,
        string $documento,
        ?int $loteId,
        ?float $precoVenda = null,
    ): ?CertidaoPedido {
        $correlacao = $fonte->correlacaoEmail($alvo, $bloco);
        if ($correlacao === []) {
            return null;
        }

        $documento = Documento::normalizar($documento) ?? '';
        $escopo = [
            'user_id' => $userId,
            'tipo' => $fonte->chave(),
            'entrega' => CertidaoPedido::ENTREGA_EMAIL,
            $alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id' => $alvoId,
            'consulta_lote_id' => $loteId,
        ];

        $existente = CertidaoPedido::where($escopo)
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->first();
        if ($existente) {
            return $existente;
        }

        // 💰 CONGELA o preço que o cliente PAGOU, quando a fonte tem preço dinâmico (repasse +
        // margem por tier). O estorno lê `alvo_contexto.preco.total` e só cai no catálogo quando
        // não há nada aqui — e o catálogo, sem alvo, devolve o preço de REFERÊNCIA (a margem mais
        // cara da escada). Enquanto o piso de margem domina, os dois números coincidem; no dia em
        // que pararem de coincidir, o cliente de tier barato receberia de volta mais do que pagou,
        // calado. Congelar aqui é o mesmo remédio que a trilha de 2 etapas já usa.
        //
        // Fonte de preço ESTÁTICO (sem `FontePrecoDinamico`, ex.: Certidão Unificada do CJF) cai no
        // preço VENDIDO desta célula (fix #2, 2026-09-30) — 0 quando a cota da franquia cobriu —,
        // pela mesma razão: sem isto `estornar()` recomputava pela tabela vigente.
        $preco = $fonte instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico
            ? $fonte->precoPara($alvo)
            : $precoVenda;

        $pedido = CertidaoPedido::create($escopo + [
            'cliente_id' => $alvoTipo === 'cliente' ? $alvoId : null,
            'participante_id' => $alvoTipo === 'participante' ? $alvoId : null,
            'alvo_tipo' => $alvoTipo,
            'alvo_documento' => $documento,
            // 🔴 Guarda TAMBÉM o que o operador precisa para protocolar. Sem isto, a fila de
            // atendimento assistido mostrava o CPF/CNPJ do consulente e mais nada — enquanto a UNAI
            // e a SVMA são emitidas sobre o IMÓVEL, pelo SQL, que ficava só no lote. O provider
            // `assistido` devolve esses campos em `params_operador` justamente para chegarem aqui.
            'alvo_contexto' => array_filter([
                'preco' => $preco !== null ? ['total' => $preco] : null,
                'operador' => $this->paramsDoOperador($fonte, $alvo),
            ]) ?: null,
            'slug_obter' => null,
            'estado' => CertidaoPedido::SOLICITADA,
            'correlacao' => $correlacao,
            'tentativas' => 0,
            // Deadline do timeout: o e-mail é a única forma de entrega, então a próxima "verificação"
            // é só o guarda que falha o pedido se o PDF não chegou a tempo.
            'proxima_verificacao_em' => now()->addDays($fonte->prazoEmailDias()),
            'solicitado_em' => now(),
        ]);

        $this->avisarEquipeAssistida($fonte, $pedido);

        return $pedido;
    }

    /**
     * Avisa a equipe que há pedido pago esperando UMA PESSOA.
     *
     * 🔴 Só para o atendimento assistido, e a razão é a assimetria: nas outras fontes, se ninguém
     * olhar, o robô entrega. Aqui a fila fica parada e **o prazo do órgão nem começou** — ele conta
     * do protocolo, não da compra. Um fim de semana sem ninguém ver come dias que o cliente acredita
     * estarem sendo usados.
     *
     * Destinatário é o mesmo dos demais avisos de operação (`is_admin` + `alertas_operacionais`),
     * sem papel novo: quem opera a fila é quem já recebe alerta de fonte fora do ar.
     *
     * ⚠️ **Nunca derruba a criação do pedido.** O pedido pago existir vale mais que o aviso sair; se
     * o e-mail falhar, a fila continua na tela e o `report()` deixa rastro.
     */
    private function avisarEquipeAssistida(FonteEntregaEmail $fonte, CertidaoPedido $pedido): void
    {
        if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteAtendimentoAssistido) {
            return;
        }

        try {
            $destinatarios = \App\Models\User::where('is_admin', true)
                ->where('alertas_operacionais', true)
                ->whereNotNull('email')
                ->get();

            if ($destinatarios->isEmpty()) {
                return;
            }

            \Illuminate\Support\Facades\Notification::send(
                $destinatarios,
                new \App\Notifications\AtendimentoAssistidoPendenteAdmin(
                    pedidoId: $pedido->id,
                    fonte: \App\Support\NomeFonte::de($fonte->chave()),
                    alvo: $pedido->alvo_documento,
                    balcao: $fonte->balcaoOperador(),
                    portal: $fonte->portalOperador(),
                    campos: (array) ($pedido->alvo_contexto['operador'] ?? []),
                    passos: $fonte->passosOperador(),
                    prazo: $fonte->prazoEmailDias().' dias',
                ),
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Os campos que a fila do operador exibe, e só eles.
     *
     * 🔴 Sai da PRÓPRIA FONTE: `params()` dá os valores e `camposOperador()` diz quais deles a fila
     * mostra, com o rótulo que a ORIGEM usa. O filtro não é decoração — `params()` carrega tudo o
     * que a origem receberia, e o que não ajuda a protocolar só polui uma tela de trabalho.
     *
     * Fonte que não implementa o contrato devolve `[]` e a tela degrada para o que já mostrava, em
     * vez de quebrar. Quem cobra a implementação é o teste, não um erro em produção.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, string>
     */
    private function paramsDoOperador(FonteEntregaEmail $fonte, array $alvo): array
    {
        if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteAtendimentoAssistido) {
            return [];
        }

        $params = $fonte->params($alvo);

        $saida = [];

        foreach ($fonte->camposOperador() as $chave => $rotulo) {
            $valor = trim((string) ($params[$chave] ?? ''));

            if ($valor !== '') {
                $saida[$rotulo] = $valor;
            }
        }

        return $saida;
    }

    /**
     * Confere a etapa 2 e transiciona o pedido. Sweep e delay contínuo compartilham o CLAIM
     * ATÔMICO abaixo. O job não usa unique-lock que descartaria seu próximo agendamento.
     */
    public function verificar(CertidaoPedido $pedido): void
    {
        // CLAIM atômico: empurra a próxima verificação pro futuro SÓ se o pedido ainda está aberto
        // e vencido. Se 0 linhas (outro worker já reivindicou, ou não está mais vencido/aberto),
        // sai — sem isto, dois sweeps sobrepostos pagariam a conferência 2×.
        if (! $this->reivindicar($pedido)) {
            return;
        }

        // Trilha E-MAIL: não há `obter` pra pollar — quem finaliza é o ingestor IMAP quando o PDF
        // chega. O sweep aqui faz duas coisas, sem consultar provedor:
        //  - DISPONIVEL: o e-mail JÁ chegou (ingestor arquivou o PDF) mas a persistência falhou →
        //    retoma o `concluir` SEM re-arquivar (o veredito está em `resultado_bloco`).
        //  - SOLICITADA/PROCESSANDO vencido: o e-mail não chegou dentro da deadline → timeout/falha.
        if ($pedido->entregaPorEmail()) {
            if ($pedido->estado === CertidaoPedido::DISPONIVEL && is_array($pedido->resultado_bloco)) {
                $this->concluir($pedido, $pedido->resultado_bloco, $pedido->arquivo_path);

                return;
            }

            $this->falhar(
                $pedido,
                'Certidão não chegou por e-mail dentro do prazo. Refaça a consulta ou verifique a fonte.',
            );

            return;
        }

        $fonte = $this->registry->get($pedido->tipo);
        // Fonte de 2 etapas que roda sob a chave de uma vendida de 1 etapa (CND estadual do PI, sob
        // `cnd_estadual`): o registry devolve a genérica, e a de 2 etapas sai do resolver pela UF
        // gravada na correlação do pedido.
        // Só a CND estadual: pedidos de cartório também gravam `uf` e têm resolução própria abaixo.
        if ($fonte instanceof \App\Services\Consultas\Fontes\CndEstadualFonte
            && ! $fonte instanceof FonteDuasEtapas
            && filled($pedido->correlacao['uf'] ?? null)) {
            $fonte = app(CaminhoDiretoResolver::class)->efetiva($fonte, [
                'uf' => (string) $pedido->correlacao['uf'],
                'documento' => $pedido->alvo_documento,
                \App\Support\Documento::ehCpf($pedido->alvo_documento) ? 'cpf' : 'cnpj' => $pedido->alvo_documento,
                'tipo_pessoa' => \App\Support\Documento::ehCpf($pedido->alvo_documento) ? 'PF' : 'PJ',
            ]);
        }
        if (! $fonte instanceof FonteDuasEtapas) {
            // Fonte fora do registry (deploy transitório sem a classe) é CONDIÇÃO PASSAGEIRA, não
            // motivo de falha terminal de um pedido já pago — parqueia e reconfere depois.
            $pedido->update([
                'proxima_verificacao_em' => now()->addHour(),
                'erro' => 'Fonte de 2 etapas indisponível no momento: '.$pedido->tipo,
            ]);

            return;
        }

        // 🔴 A CONFERÊNCIA também é execução de fonte, e pode sair pelo caminho direto. O pedido é
        // do PRODUTO: o protocolo pode ter saído pela revenda e a conferência pelo SAJ nosso — no
        // tribunal é o mesmo pedido. Quem decide é o resolver, pelo gate da direta; tirá-la de
        // `fontes_publicas_liberadas` devolve a conferência à revenda, sem deploy.
        $vendida = $fonte;
        $fonte = app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($fonte);
        if (isset($pedido->correlacao['vm_escopo']) || isset($pedido->correlacao['certidao_escopo'])) {
            // Intenção própria não muda de provider por gate transitório: nunca comprar fallback.
            $propria = $this->registry->get(isset($pedido->correlacao['certidao_escopo'])
                ? 'registradores_certidao_direta' : 'registradores_matricula_direta');
            if (! $propria instanceof FonteDuasEtapas) {
                $pedido->update(['proxima_verificacao_em' => now()->addMinutes(5)]);

                return;
            }
            $fonte = $propria;
        }

        // Prazo DESTE cartório, congelado na etapa 1. É o que decide onde o backoff denso termina —
        // e a fonte é instância única do registry, então gravar aqui (mesmo com null) é o que
        // impede o pedido anterior de ditar a agenda deste.
        $this->aplicarPrazoDoPedido($fonte, $pedido);

        // Retomada do estado DISPONIVEL: a etapa 2 já emitiu numa passada anterior (veredito+PDF em
        // `resultado_bloco`), mas a persistência final falhou. NÃO re-consultar (é pago) — só concluir.
        if ($pedido->estado === CertidaoPedido::DISPONIVEL && is_array($pedido->resultado_bloco)) {
            $this->finalizar($pedido, $fonte, $pedido->resultado_bloco);

            return;
        }

        // Delay/sweep pode executar um job atrasado depois do fechamento (reinício de worker,
        // fila represada ou agenda antiga). Revalidar ANTES da chamada paga, sem gastar tentativa.
        // A leitura própria contínua é exceção explícita: o portal pode liberar PDF fora do balcão.
        if ($fonte instanceof FonteEntregaEmHorasUteis && ! $fonte instanceof FonteConferenciaEmSegundos) {
            $expediente = ExpedienteCartorio::de($fonte->expediente());
            if (! $expediente->aberto(now())) {
                $pedido->update(['proxima_verificacao_em' => $expediente->proximaAbertura(now())]);

                return;
            }
        }

        try {
            // 🔴 O alvo da etapa 2 vem do PEDIDO, e o tipo de pessoa sai do próprio documento —
            // 11 dígitos é CPF. Enquanto isto era `['cnpj' => ...]` cravado, toda fonte de 2 etapas
            // de PESSOA FÍSICA mandava o CPF no param `cnpj` e a origem devolvia "O parâmetro
            // 'cnpj' é inválido" (medido nos pedidos #13–#15 do TJSP, 2026-08-30): o pedido já
            // estava protocolado e pago, e a etapa 2 falhava por um param que nós montamos errado.
            // O bug ficou dormente enquanto só existiam fontes PJ (TJMS, TJRJ, TRF3, ONR); para
            // elas nada muda — `cnpj` continua preenchido exatamente como antes.
            $ehPf = \App\Support\Documento::ehCpf($pedido->alvo_documento);
            $alvo = [
                'documento' => $pedido->alvo_documento,
                'tipo_pessoa' => $ehPf ? 'PF' : 'PJ',
                $ehPf ? 'cpf' : 'cnpj' => $pedido->alvo_documento,
            ];
            $this->throttle->aguardar($fonte->provider());

            // A conferência também gasta (cada `obter` da revenda é chamada paga), e o slug não
            // distingue a competência dentro da família — ver `RegistroCustoProvedor::$fonteChave`.
            $ledger = app(\App\Services\Provedores\RegistroCustoProvedor::class);
            // O LOTE também: sem ele o `matric/download` do lote #774 (2026-09-25) entrou no ledger
            // com `consulta_lote_id` nulo e sumiu da Trilha de consultas, que soma custo por lote.
            // Seguro limpar no `finally`: este método só roda no `VerificarCertidaoPedidoJob`.
            $ledger->contexto(
                'consulta',
                $pedido->consulta_lote_id,
                $pedido->user?->accountOwner()->ownedAccount?->id,
            );
            $ledger->fonte($fonte->chave());

            try {
                $resp = $this->providerResolver->resolver($fonte->provider())->consultar(
                    // O slug gravado é o do caminho que PROTOCOLOU; trocado o conferente, vale o dele.
                    $fonte === $vendida ? $pedido->slug_obter : $fonte->slugObter($alvo),
                    $fonte->paramsObter($alvo, $pedido->correlacao ?? []),
                );
            } finally {
                $ledger->esquecerContexto();
            }
        } catch (\Throwable $e) {
            // Exceção do provider (DNS/TLS, resposta não-classificável) é transitória: trata como
            // retry técnico, não deixa o pedido órfão nem manda o job pra failed_jobs sem teto.
            $this->retryTecnico($pedido, $fonte, $e->getMessage());

            return;
        }

        // FALHA TÉCNICA (transitória: 615 origem fora do ar, 605 timeout) ≠ "tribunal ainda não
        // emitiu". Não consome tentativa do tribunal e usa o retry CURTO da casa (15s → 30s).
        if ($resp->status === 'retry') {
            $this->retryTecnico($pedido, $fonte, $resp->mensagem);

            return;
        }

        if ($resp->status !== 'sucesso') {
            // "Ainda em processamento" disfarçado de erro (ex.: TJRJ devolve erro_participante
            // "Pré Análise" enquanto não emitiu). É transitório — reconferir depois emite —, então
            // trata como "tribunal ainda não emitiu": conferência real (backoff + teto), NÃO falha
            // terminal. Sem isto o usuário paga e nunca recebe a certidão que vai emitir.
            //
            // 🔴 O teste era `instanceof FonteCertidaoInfoSimples` e por isso não alcançava a
            // família `registradores/*`, que herda de `FonteDadosInfoSimples`. Na certidão de
            // inteiro teor isso custaria o pedido inteiro: durante as ~4 h de fila do cartório o
            // `certid/download` responde `612` ("Em Aberto"), que é `nao_encontrado` — TERMINAL —,
            // e o emolumento de R$ 76,98 já foi gasto e não é estornável pelo cartório.
            if ($fonte instanceof FonteEtapa2Processando && $fonte->etapa2AindaProcessando($resp->raw)) {
                $pedido->increment('tentativas');
                $pedido->update(['estado' => CertidaoPedido::PROCESSANDO, 'tentativas_tecnicas' => 0]);
                $this->reagendarOuFalhar($pedido, $fonte, $resp->mensagem);

                return;
            }

            // 🔴 Erro do NOSSO LADO disfarçado de erro do pedido. Medido no pedido #8 (lote 303,
            // 2026-08-12): às 22h37, instabilidade pontual do portal (não horário — ele protocolou
            // às 21h06 e às 05h16 nos dias vizinhos), o `certid/download` voltou
            // `608 erro_participante` — "Não foi possível realizar o login". Caiu na falha
            // determinística logo abaixo, matou o pedido e estornou R$ 98,00 — com o protocolo vivo
            // no cartório, a certidão a caminho e o emolumento de R$ 76,98 já gasto e não
            // estornável. Login que falha não diz nada sobre o documento: é retry técnico.
            if ($fonte instanceof FonteEtapa2FalhaTransitoria && $fonte->etapa2FalhaTransitoria($resp->raw)) {
                $this->retryTecnico($pedido, $fonte, $resp->mensagem);

                return;
            }

            // Falha determinística (fatal/param): re-tentar dá o mesmo erro e fatura — desiste.
            $this->falhar($pedido, 'Etapa 2 '.$resp->status.($resp->mensagem ? ': '.$resp->mensagem : ''));

            return;
        }

        $pedido->increment('tentativas');            // conferência efetiva ao tribunal
        $pedido->update(['tentativas_tecnicas' => 0]); // sucesso técnico zera o contador transitório

        $map = $fonte->mapearObter($resp->raw['data'][0] ?? []);

        if (empty($map['pronta'])) {
            // Tribunal ainda não emitiu — segue em conferência, com backoff escalonado.
            $pedido->update(['estado' => CertidaoPedido::PROCESSANDO]);
            $this->reagendarOuFalhar($pedido, $fonte, null);

            return;
        }

        $this->finalizar($pedido, $fonte, (array) $map['bloco']);
    }

    /**
     * Reivindicação atômica do pedido: UPDATE condicional que empurra `proxima_verificacao_em` pro
     * futuro (janela de segurança) SÓ se ainda estiver aberto e vencido. Devolve false se não
     * reivindicou (outro worker pegou) — a única defesa contra conferência paga em duplicidade.
     */
    private function reivindicar(CertidaoPedido $pedido): bool
    {
        $afetadas = CertidaoPedido::where('id', $pedido->id)
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->where(function ($q) {
                $q->whereNull('proxima_verificacao_em')->orWhere('proxima_verificacao_em', '<=', now());
            })
            ->update(['proxima_verificacao_em' => now()->addMinutes(10)]);

        if ($afetadas === 0) {
            return false;
        }

        $pedido->refresh();

        return true;
    }

    /**
     * Emitiu: arquiva o PDF, registra em `certidoes`, atualiza o card do lote e conclui. Se QUALQUER
     * passo de persistência falhar DEPOIS da emissão paga, o pedido vai pro estado DISPONIVEL com o
     * veredito guardado em `resultado_bloco` — o sweep retoma daqui SEM re-pagar o obter-certidao.
     */
    private function finalizar(CertidaoPedido $pedido, FonteDuasEtapas $fonte, array $bloco, bool $exigirCodigo = true): void
    {
        // Devolve ao bloco o que a etapa 2 não trouxe: o objeto pedido (matrícula, cartório) e o
        // protocolo da etapa 1. Antes do arquivamento porque o `resultado_bloco` guardado na
        // retomada tem que já estar completo. Idempotente por contrato — a retomada passa aqui de novo.
        if ($fonte instanceof FonteContextoPedido) {
            $bloco = $fonte->enriquecerBloco(
                $bloco,
                (array) ($pedido->alvo_contexto ?? []),
                (array) ($pedido->correlacao ?? []),
            );
        }

        // Arquiva o PDF pela URL (site_receipt expira em ~7d) — pode já ter sido arquivado numa
        // passada anterior (retomada do estado DISPONIVEL).
        $arquivoPath = $pedido->arquivo_path;
        if ($arquivoPath === null && ! empty($bloco['comprovante'])) {
            $arq = $this->arquivador->arquivar(
                $bloco['comprovante'],
                $pedido->user_id,
                ComprovanteArquivador::rotuloFonte($fonte->chave(), $pedido->alvo_documento),
                // Teto de DOCUMENTO, não de comprovante: aqui o PDF é a entrega paga. Ver o caso da
                // matrícula de 47 MB em ComprovanteArquivador::TAMANHO_MAXIMO_DOCUMENTO_BYTES.
                ComprovanteArquivador::tamanhoMaximoDe($fonte->chave()),
            );
            $arquivoPath = $arq['path'] ?? null;
        }

        // Documento que chega em BYTES: o SAJ serve o PDF na sessão que o baixou, e não há URL a
        // guardar. O rótulo é o do PRODUTO — o nome do arquivo que o cliente guarda não diz por qual
        // caminho a certidão saiu. A chave sai do bloco SEMPRE: PDF em base64 no `resultado_bloco`
        // e no card do lote incharia o jsonb sem servir a nada (mesma regra do job).
        if ($arquivoPath === null && ! empty($bloco['comprovante_bytes_base64'])) {
            $bytes = base64_decode((string) $bloco['comprovante_bytes_base64'], true);

            if (is_string($bytes) && $bytes !== '') {
                $produto = array_search($pedido->tipo, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true) ?: $pedido->tipo;
                $arq = $this->arquivador->arquivarBytes(
                    $bytes,
                    $pedido->user_id,
                    'pdf',
                    ComprovanteArquivador::rotuloFonte($produto, $pedido->alvo_documento),
                    ComprovanteArquivador::tamanhoMaximoDe($pedido->tipo),
                );
                $arquivoPath = $arq['path'] ?? null;
            }
        }
        unset($bloco['comprovante_bytes_base64']);

        $codigo = $this->codigoDoPdf($fonte, $arquivoPath);

        // 🔴 Sem o código, o PDF não é a certidão — é o recibo do pedido ou outro papel provisório
        // que a origem pôs no lugar enquanto o cartório trabalha (pedido #85, 2026-10-08). Concluir
        // aqui marcaria BAIXADA, pararia de conferir e mandaria o recibo como "certidão pronta".
        // `$exigirCodigo = false` só vem da entrega MANUAL, quando um humano abriu o PDF.
        if ($exigirCodigo && $fonte instanceof FonteExigeCodigoNoPdf && $codigo === null) {
            $this->reterDocumentoProvisorio($pedido, $fonte, $arquivoPath);

            return;
        }

        $bloco = $this->carimbarCodigoDoPdf($fonte, $bloco, $arquivoPath, $codigo);

        if ($codigo !== null) {
            $this->registrarMedicaoConferencia($pedido, $fonte, true);
        }

        $this->concluir($pedido, $bloco, $arquivoPath);
    }

    /** Medição observada pelo nosso robô; não afirma a hora em que o cartório emitiu. */
    private function registrarMedicaoConferencia(CertidaoPedido $pedido, FonteDuasEtapas $fonte, bool $pdfValido): void
    {
        if (! $fonte instanceof FonteConferenciaEmSegundos) {
            return;
        }

        DB::transaction(function () use ($pedido, $fonte, $pdfValido) {
            $atual = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $c = (array) $atual->correlacao;
            $medicao = (array) ($c['medicao_entrega'] ?? []);
            $agora = now();
            if ($pdfValido && ! isset($medicao['pdf_validado_em'])) {
                $medicao['pdf_validado_em'] = $agora->toIso8601String();
                $medicao['segundos_desde_inicio_pedido'] = round(max(0, ($atual->solicitado_em ?? $atual->created_at)->diffInSeconds($agora)), 3);
                $confirmado = $c['certidao_protocolo_confirmado_em'] ?? null;
                $medicao['segundos_desde_protocolo_confirmado'] = $confirmado === null ? null
                    : round(max(0, \Carbon\CarbonImmutable::parse($confirmado)->diffInSeconds($agora)), 3);
                $medicao['intervalo_conferencia_segundos'] = $fonte->intervaloVerificacaoSegundos();
                Log::info('Certidão ONR: tempo observado até PDF válido', ['pedido_id' => $atual->id,
                    'consulta_lote_id' => $atual->consulta_lote_id, 'medicao' => $medicao]);
            } elseif (! $pdfValido) {
                $medicao['ultima_conferencia_sem_pdf_em'] = $agora->toIso8601String();
            }
            $atual->update(['correlacao' => array_replace($c, ['medicao_entrega' => $medicao])]);
        });
        $pedido->refresh();
    }

    /**
     * Texto gravado em `erro` enquanto a origem só devolve papel provisório. A trilha do card
     * reconhece este texto ({@see \App\Services\Consultas\ResultadoDetalhePresenter}) para dizer
     * ao cliente o que está acontecendo em vez de "a origem não respondeu".
     */
    public const ERRO_DOCUMENTO_PROVISORIO = 'A origem devolveu um documento provisório (sem o código do validador), não a certidão.';

    /**
     * A origem respondeu "pronto", mas o PDF não prova ser a certidão: segura e segue conferindo.
     *
     * - O arquivo sai de `comprovantes/{user}` (é o que o Meus Arquivos lista e o que a API
     *   serviria) e fica em `retidos/{pedido}/` para auditoria.
     * - O pedido volta a PROCESSANDO e entra no backoff normal: a conferência já contou, e no fim
     *   da janela o caminho de sempre devolve o valor.
     * - `resultado_bloco` e `arquivo_path` zerados: na retomada do DISPONIVEL eles diriam "já
     *   emitiu" e o sweep finalizaria de novo sem perguntar à origem — laço sem fim.
     */
    private function reterDocumentoProvisorio(CertidaoPedido $pedido, FonteDuasEtapas $fonte, ?string $arquivoPath): void
    {
        $retido = $this->tirarDaPastaDoCliente($pedido, $arquivoPath);

        Log::warning('CertidaoPedido: documento provisório retido: PDF sem o código do validador', [
            'pedido' => $pedido->id,
            'tipo' => $pedido->tipo,
            'protocolo' => ((array) ($pedido->correlacao ?? []))['numero_pedido'] ?? null,
            'retido' => $retido,
        ]);

        $pedido->update([
            'estado' => CertidaoPedido::PROCESSANDO,
            'arquivo_path' => null,
            'resultado_bloco' => null,
        ]);

        $this->reagendarOuFalhar($pedido, $fonte, self::ERRO_DOCUMENTO_PROVISORIO);

        $this->avisarDocumentoRetido($pedido, $fonte, $retido);
    }

    /** Move o PDF para fora da pasta do cliente; devolve onde ficou (ou null, se não havia/sumiu). */
    private function tirarDaPastaDoCliente(CertidaoPedido $pedido, ?string $arquivoPath): ?string
    {
        if ($arquivoPath === null) {
            return null;
        }

        $disco = \Illuminate\Support\Facades\Storage::disk('local');

        try {
            if (! $disco->exists($arquivoPath)) {
                return null;
            }

            $destino = 'retidos/'.$pedido->id.'/'.basename($arquivoPath);

            if ($disco->move($arquivoPath, $destino)) {
                return $destino;
            }
        } catch (\Throwable $e) {
            Log::warning('CertidaoPedido: não moveu o documento retido', [
                'pedido' => $pedido->id, 'arquivo' => $arquivoPath, 'erro' => $e->getMessage(),
            ]);
        }

        // Não moveu: apaga. Na pasta do cliente ele seria lido como a certidão paga.
        try {
            $disco->delete($arquivoPath);
        } catch (\Throwable) {
            // nada a fazer — o log acima já registrou
        }

        return null;
    }

    /**
     * Dois avisos no máximo por pedido:
     *
     * 1. Na primeira retenção. O caso comum (cartório que anexa o recibo antes) é esperado, mas o
     *    mesmo sintoma aparece se a ORIGEM mudar o layout e a certidão vier sem o código.
     * 2. Quando o PRAZO DO CARTÓRIO vence e a origem ainda só entrega o provisório. É o pedido #85:
     *    o cartório emitiu às 13h15 e a InfoSimples seguiu devolvendo o recibo. Sem este aviso o
     *    pedido terminaria sozinho em estorno, com a certidão emitida no ONR e o emolumento perdido
     *    — a saída é baixar no portal e rodar `certidoes:entregar-manual`.
     *
     * Retenção que já nasce depois do prazo manda só o segundo: é ele que diz o que fazer.
     */
    private function avisarDocumentoRetido(CertidaoPedido $pedido, FonteDuasEtapas $fonte, ?string $retido): void
    {
        try {
            $prazoVencido = $this->prazoDoCartorioVencido($pedido, $fonte);
            $marca = $prazoVencido
                ? "certidao-retida-prazo-vencido:{$pedido->id}"
                : "certidao-retida-avisada:{$pedido->id}";

            if (! Cache::add($marca, true, now()->addDays(30))) {
                return;
            }

            if ($prazoVencido) {
                Cache::add("certidao-retida-avisada:{$pedido->id}", true, now()->addDays(30));
            }

            $admins = \App\Models\User::where('is_admin', true)->whereNotNull('email')->get();

            if ($admins->isEmpty()) {
                return;
            }

            $contexto = (array) ($pedido->alvo_contexto ?? []);
            $local = trim(($contexto['municipio'] ?? '').'/'.($contexto['uf'] ?? ''), '/');

            \Illuminate\Support\Facades\Notification::send($admins, new \App\Notifications\DocumentoProvisorioRetidoAdmin(
                pedidoId: $pedido->id,
                fonte: \App\Support\NomeFonte::de($pedido->tipo),
                protocolo: (string) (((array) ($pedido->correlacao ?? []))['numero_pedido'] ?? ''),
                origem: isset($contexto['cartorio']) ? $contexto['cartorio'].'º RI de '.$local : $local,
                retido: $retido,
                loteId: $pedido->consulta_lote_id,
                prazoVencido: $prazoVencido,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** O prazo deste pedido (congelado na etapa 1) já passou, contado no expediente da origem? */
    private function prazoDoCartorioVencido(CertidaoPedido $pedido, FonteDuasEtapas $fonte): bool
    {
        $protocolado = $pedido->solicitado_em ?? $pedido->created_at;

        if (! $fonte instanceof FonteEntregaEmHorasUteis || $protocolado === null) {
            return false;
        }

        return ExpedienteCartorio::de($fonte->expediente())
            ->somarMinutosUteis($protocolado, $fonte->prazoEntregaMinutos())
            ->isPast();
    }

    /**
     * Entrega MANUAL: o operador baixou o documento na origem porque o caminho automático não o
     * alcança (pedido #85: o cartório emitiu e a InfoSimples seguiu devolvendo o recibo) e o
     * entrega por aqui — pelo MESMO caminho da entrega automática: arquivo no Meus Arquivos, card,
     * registro de vencimento, e-mail, WhatsApp e webhook da API. Pedido já estornado também
     * aceita: `concluir()` entrega sem recobrar e registra o prejuízo.
     *
     * Exige a mesma prova da automática ({@see FonteExigeCodigoNoPdf}). `$exigirCodigo = false` é
     * a saída do trade-off daquele contrato — certidão verdadeira cujo código o extrator não acha —
     * e só um humano que abriu o PDF deve usá-la.
     *
     * @throws \RuntimeException com o motivo, sem tocar no pedido
     */
    public function entregarManualmente(CertidaoPedido $pedido, string $pdf, bool $exigirCodigo = true): void
    {
        if (! in_array($pedido->estado, [...CertidaoPedido::ABERTOS, CertidaoPedido::FALHOU], true)) {
            throw new \RuntimeException("O pedido #{$pedido->id} já está {$pedido->estado}: não há o que entregar.");
        }

        if (! str_starts_with($pdf, '%PDF')) {
            throw new \RuntimeException('O arquivo não é um PDF.');
        }

        $fonte = $this->registry->get($pedido->tipo);
        // O bloco de sucesso sai da própria fonte, como na conferência automática — para a tela
        // não distinguir uma entrega da outra.
        $mapa = $fonte instanceof FonteDuasEtapas ? $fonte->mapearObter(['site_receipt' => 'entrega-manual']) : [];

        if (empty($mapa['pronta']) || ! is_array($mapa['bloco'] ?? null)) {
            throw new \RuntimeException("A fonte {$pedido->tipo} não aceita entrega manual.");
        }

        if ($exigirCodigo && $fonte instanceof FonteExigeCodigoNoPdf
            && $fonte->codigoValidador(\App\Support\Pdf\TextoPdf::de($pdf)) === null) {
            throw new \RuntimeException('O PDF não traz o código do validador: não é a certidão (é o recibo do pedido?). '
                .'Só dispense a exigência depois de abrir o PDF e conferir.');
        }

        $bloco = $mapa['bloco'];
        unset($bloco['comprovante']);
        $bloco['comprovante_bytes_base64'] = base64_encode($pdf);

        // Tira o pedido do alcance do sweep enquanto entrega, e garante que o arquivo arquivado
        // seja o que o operador trouxe (o `finalizar()` reaproveita `arquivo_path` quando existe).
        $pedido->update(['proxima_verificacao_em' => now()->addHour(), 'arquivo_path' => null]);

        Log::warning('CertidaoPedido: entrega MANUAL', [
            'pedido' => $pedido->id, 'tipo' => $pedido->tipo, 'exigiu_codigo' => $exigirCodigo,
            'protocolo' => ((array) ($pedido->correlacao ?? []))['numero_pedido'] ?? null,
        ]);

        $this->finalizar($pedido, $fonte, $bloco, $exigirCodigo);
    }

    /**
     * O código que prova a autenticidade do PDF já arquivado ({@see FonteCodigoNoPdf}), ou null.
     *
     * Null quando a fonte não tem código, quando não há arquivo ou quando a leitura falha — e, para
     * a fonte que EXIGE o código ({@see FonteExigeCodigoNoPdf}), null significa "não entregar".
     */
    private function codigoDoPdf(FonteDuasEtapas $fonte, ?string $arquivoPath): ?string
    {
        if (! $fonte instanceof FonteCodigoNoPdf || $arquivoPath === null) {
            return null;
        }

        try {
            $disco = \Illuminate\Support\Facades\Storage::disk('local');

            if (! $disco->exists($arquivoPath)) {
                return null;
            }

            $codigo = $fonte->codigoValidador(\App\Support\Pdf\TextoPdf::de((string) $disco->get($arquivoPath)));
        } catch (\Throwable $e) {
            Log::warning('Falha ao extrair código do validador do PDF', [
                'tipo' => $fonte->chave(), 'arquivo' => $arquivoPath, 'erro' => $e->getMessage(),
            ]);

            return null;
        }

        if ($codigo === null && ! $fonte instanceof FonteExigeCodigoNoPdf) {
            // Fonte que entrega mesmo sem o código: não é erro de entrega, mas é sinal — ou a
            // origem mudou o layout, ou veio um PDF que não é o que esperamos.
            Log::warning('Certidão entregue sem código de validador no texto do PDF', [
                'tipo' => $fonte->chave(), 'arquivo' => $arquivoPath,
            ]);
        }

        return $codigo;
    }

    /**
     * Carimba no bloco o código já extraído e confere na origem.
     *
     * Roda DEPOIS do arquivamento e DEPOIS do `enriquecerBloco()` de propósito: o enriquecimento
     * reescreve `identificadores` do zero, e carimbar antes perderia o código.
     *
     * Best-effort: a conferência na origem não segura a entrega de um documento que já provou ser
     * o que é (o código está nele).
     */
    private function carimbarCodigoDoPdf(FonteDuasEtapas $fonte, array $bloco, ?string $arquivoPath, ?string $codigo): array
    {
        if (! $fonte instanceof FonteCodigoNoPdf || $codigo === null) {
            return $bloco;
        }

        try {
            // `certidao_codigo` é a coluna que as outras certidões do motor já usam (e que
            // `concluir()` persiste no pedido). Os `identificadores` são o que o card mostra.
            $bloco['certidao_codigo'] ??= $codigo;
            $bloco['identificadores']['codigo_validador'] = $codigo;
            $bloco['identificadores']['validador_url'] = $fonte->urlValidador($codigo);

            $bloco = $this->conferirNaOrigem($bloco, $codigo, $fonte->chave());
        } catch (\Throwable $e) {
            Log::warning('Falha ao conferir o código do validador na origem', [
                'tipo' => $fonte->chave(), 'arquivo' => $arquivoPath, 'erro' => $e->getMessage(),
            ]);
        }

        return $bloco;
    }

    /**
     * Pergunta ao ONR se o documento que acabamos de entregar existe e está assinado, e colhe o que
     * a origem publica sobre ele ({@see ConferenciaOnr}).
     *
     * 🔴 Isto é o que tira a SUPOSIÇÃO do meio. Sem a conferência, "a certidão é autêntica" era
     * inferência nossa a partir de um código achado no texto do PDF: no dia em que o cartório
     * mudasse o layout, entregaríamos documento sem prova nenhuma e o único sinal seria um
     * `warning` que ninguém lê.
     *
     * Traz de brinde o que faltava para o alerta de vencimento existir: `validade` e `emissao`
     * publicadas pela origem — dados que pareciam presos na camada de imagem do PDF.
     *
     * Assimétrico de propósito: conferência que não responde NÃO vira "documento inválido" nem
     * segura a entrega. O documento já custou emolumento não estornável e vale por si.
     *
     * @param  array<string,mixed>  $bloco
     * @return array<string,mixed>
     */
    private function conferirNaOrigem(array $bloco, string $codigo, string $chaveFonte): array
    {
        $conferencia = app(ConferenciaOnr::class)->conferir($codigo);

        if ($conferencia === null) {
            return $bloco;   // não conferido — o card simplesmente não afirma autenticidade
        }

        if (! $conferencia['confirmado']) {
            // 🔴 O ONR RESPONDEU que não reconhece o documento. Ou o PDF não é o que pensamos, ou o
            // código foi lido errado. Nível `error`: é o alarme que o silêncio de antes não tinha.
            Log::error('Certidão entregue NÃO confirmada pelo ONR', [
                'tipo' => $chaveFonte, 'codigo' => $codigo,
                'erros' => $conferencia['erros'], 'avisos' => $conferencia['avisos'],
            ]);

            return $bloco;
        }

        $bloco['identificadores']['autenticidade'] = 'Confirmada no ONR';
        $bloco['identificadores']['cns_serventia'] ??= $conferencia['cns'];

        // Chaves canônicas do `CertidaoRegistro`: é por elas que a certidão entra em `certidoes`
        // com `valida_ate` de origem "resposta" (e não de regra chutada) no dia em que esta fonte
        // passar a alimentar o alerta de vencimento.
        $bloco['emissao_data'] ??= $this->dataBr($conferencia['emitida_em']);
        $bloco['data_validade'] ??= $this->dataBr($conferencia['valida_ate']);

        if ($conferencia['cartorio'] !== null) {
            $bloco['dados']['cartorio'] = $bloco['dados']['cartorio'] ?? $conferencia['cartorio'];
        }

        return $bloco;
    }

    /** Data da origem (ISO) no formato que o resto do motor lê e exibe. */
    private function dataBr(?string $iso): ?string
    {
        if ($iso === null) {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($iso)->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Trilha E-MAIL (docs/verticais/advocacia/certidoes.md): o `CertidaoEmailIngestor` (F2)
     * chama isto quando o PDF chega na caixa de sistema. Arquiva os BYTES do anexo e conclui pelo
     * MESMO caminho da trilha protocolo (certidoes + card + notifica). `bloco` = veredito extraído
     * do e-mail (status/certidao_codigo/mensagem); o PDF é o comprovante.
     */
    public function finalizarPorEmail(CertidaoPedido $pedido, array $bloco, string $pdfBytes): void
    {
        $arquivoPath = $pedido->arquivo_path;
        if ($arquivoPath === null && $pdfBytes !== '') {
            $arq = $this->arquivador->arquivarBytes(
                $pdfBytes,
                $pedido->user_id,
                'pdf',
                ComprovanteArquivador::rotuloFonte($pedido->tipo, $pedido->alvo_documento),
                ComprovanteArquivador::tamanhoMaximoDe($pedido->tipo),
            );
            $arquivoPath = $arq['path'] ?? null;
        }

        $this->concluir($pedido, $bloco, $arquivoPath);
    }

    /**
     * Persistência final compartilhada pelas duas trilhas: grava em `certidoes`, atualiza o card do
     * lote, marca BAIXADA e notifica. Refund-safe: se QUALQUER passo falhar DEPOIS de a certidão já
     * existir (chamada paga / e-mail recebido), o pedido vai pra DISPONIVEL com o veredito guardado
     * em `resultado_bloco` — o sweep/ingestor retoma daqui SEM re-consultar/re-arquivar.
     */
    private function concluir(CertidaoPedido $pedido, array $bloco, ?string $arquivoPath): void
    {
        $bloco['comprovante_arquivo'] = $arquivoPath;

        // Chegou depois de o dinheiro já ter voltado? Entrega assim mesmo, sem recobrar — e a
        // perda vira registro, não silêncio.
        $estornado = $this->valorEstornado($pedido);

        if ($estornado !== null) {
            $bloco['mensagem'] = trim((string) ($bloco['mensagem'] ?? ''))
                .' Este documento chegou depois de o valor ter sido devolvido ao seu saldo, e '
                .'NÃO houve nova cobrança, ele é seu, sem custo.';
        }

        try {
            $this->registro->registrar(
                $pedido->tipo,
                $bloco,
                $pedido->user_id,
                $pedido->alvo_tipo,
                (int) ($pedido->cliente_id ?? $pedido->participante_id),
                $pedido->alvo_documento,
                (int) $pedido->consulta_lote_id,
            );

            // Atualiza o card da fonte no resultado do lote original (o "Em andamento" vira o veredito).
            $this->atualizarResultadoLote($pedido, $pedido->tipo, $bloco);

            $pedido->update([
                'estado' => CertidaoPedido::BAIXADA,
                'status_certidao' => $bloco['status'] ?? null,
                'certidao_codigo' => $bloco['certidao_codigo'] ?? null,
                'arquivo_path' => $arquivoPath,
                'resultado_bloco' => null,
                'erro' => null,
                'proxima_verificacao_em' => null,
                'concluido_em' => now(),
                // Marca só na primeira conclusão: a retomada do DISPONIVEL passa aqui de novo, e
                // reescrever a data faria o mesmo prejuízo parecer recente para sempre.
                'entregue_apos_estorno_em' => $estornado !== null
                    ? ($pedido->entregue_apos_estorno_em ?? now())
                    : $pedido->entregue_apos_estorno_em,
            ]);

            if ($estornado !== null) {
                // 🔴 Prejuízo NOSSO, e o único registro dele. O cliente ficou com o documento e com
                // o dinheiro; o emolumento saiu do nosso saldo no portal e o cartório não devolve.
                // Nível `error` de propósito: `info` some no volume e este é o evento que responde
                // "quanto custou entregar sem receber".
                Log::error('CertidaoPedido entregue APÓS estorno: prejuízo assumido, sem recobrança', [
                    'pedido' => $pedido->id,
                    'user' => $pedido->user_id,
                    'tipo' => $pedido->tipo,
                    'estornado' => $estornado,
                    // `numero_pedido` nas fontes de 2 etapas, `protocolo` na trilha assistida — o
                    // log que responde "quanto custou entregar sem receber" precisa dizer QUAL
                    // pedido, e o do IEF só tem o número do SEI.
                    'protocolo' => is_array($pedido->correlacao)
                        ? ($pedido->correlacao['numero_pedido'] ?? ($pedido->correlacao['protocolo'] ?? null))
                        : null,
                    'emolumento' => ((array) ($pedido->alvo_contexto ?? []))['preco']['emolumento'] ?? null,
                ]);
            }

            $this->notificarLoteSeCompleto($pedido);
            $this->notificarWebhookApi($pedido);
            $this->avisarRenovacao($pedido);
        } catch (\Throwable $e) {
            // Certidão já existe (paga/recebida) mas a persistência falhou: guarda o veredito e
            // marca DISPONIVEL. O sweep retoma o concluir SEM re-consultar/re-arquivar.
            Log::error('CertidaoPedido: falha ao concluir após emissão: retoma sem re-pagar', [
                'pedido' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
            $pedido->update([
                'estado' => CertidaoPedido::DISPONIVEL,
                'resultado_bloco' => $bloco,
                'arquivo_path' => $arquivoPath ?? $pedido->arquivo_path,
                'proxima_verificacao_em' => now()->addMinutes(5),
                'erro' => 'Falha ao concluir: '.$e->getMessage(),
            ]);
        }
    }

    /**
     * Origem ainda não emitiu: preserva a agenda da fonte; a contínua usa delay em segundos
     * e limite por data, as demais mantêm backoff e teto de tentativas.
     */
    private function reagendarOuFalhar(CertidaoPedido $pedido, FonteDuasEtapas $fonte, ?string $erro): void
    {
        $this->registrarMedicaoConferencia($pedido, $fonte, false);
        $limiteAtingido = $fonte instanceof FonteConferenciaEmSegundos
            ? now()->greaterThanOrEqualTo($fonte->limiteConferenciaEm($pedido->solicitado_em ?? $pedido->created_at))
            : $pedido->tentativas >= $fonte->maxVerificacoes();
        if ($limiteAtingido) {
            $this->falhar($pedido, $erro ?? 'Tribunal não emitiu a certidão dentro da janela de verificação.');

            return;
        }

        $prox = $this->agendar($fonte, $fonte->intervaloVerificacaoMinutos($pedido->tentativas));
        $pedido->update(['proxima_verificacao_em' => $prox, 'erro' => $erro]);
        if ($fonte instanceof FonteConferenciaEmSegundos) {
            VerificarCertidaoPedidoJob::dispatch($pedido->id)->delay($prox);
        }

        if ($fonte instanceof FonteAvisaProximaConferencia) {
            $this->avisarProximaConferencia($pedido, $fonte, $prox);
        }
    }

    /**
     * Reescreve só o TEXTO do card "Em andamento": quando é a próxima conferência e até quando a
     * origem tem para emitir. Status, número do pedido e comprovante ficam como estão.
     *
     * Best-effort: o reagendamento já foi gravado, e um card desatualizado não pode derrubar a
     * conferência seguinte.
     */
    private function avisarProximaConferencia(CertidaoPedido $pedido, FonteAvisaProximaConferencia $fonte, \Carbon\CarbonInterface $prox): void
    {
        try {
            $resultado = $this->resultadoDoLote($pedido);
            $atual = $resultado !== null ? (($resultado->resultado_dados ?? [])[$pedido->tipo] ?? null) : null;

            if (! is_array($atual)) {
                return;
            }

            $solicitado = $pedido->solicitado_em ?? $pedido->created_at ?? now();
            $atual['mensagem'] = $fonte->mensagemAguardando($prox, $solicitado);
            $atual['proxima_conferencia_em'] = $prox->toIso8601String();

            $dados = (array) $resultado->resultado_dados;
            $dados[$pedido->tipo] = $atual;
            $resultado->resultado_dados = $dados;
            $resultado->save();
        } catch (\Throwable $e) {
            Log::warning('CertidaoPedido: não atualizou o aviso de próxima conferência', [
                'pedido' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Traduz "daqui a N minutos" para o relógio da ORIGEM.
     *
     * Fonte comum: relógio corrido, como sempre foi. Fonte que promete prazo em horas ÚTEIS
     * ({@see FonteEntregaEmHorasUteis}): o relógio para quando o cartório fecha, e nenhuma
     * conferência é agendada de madrugada, fim de semana ou feriado.
     *
     * 🔴 Medido no lote 303 (2026-08-12): protocolo às 18h36, e o relógio corrido agendava sete
     * conferências entre 22h36 e 07h36 — R$ 1,40 em chamadas com o cartório fechado, sete das
     * conferências da janela queimadas, e a primeira conferência ÚTIL só às 13h36 do dia seguinte.
     */
    /**
     * Reaplica na fonte o prazo publicado que a etapa 1 congelou em `alvo_contexto`.
     *
     * A origem publica prazo por cartório e por tipo (4 h úteis no inteiro teor por matrícula,
     * 5 dias no `Documento Arquivado` do mesmo cartório). Sem isto, a agenda da etapa 2 usaria o
     * prazo publicado em config para todo mundo — e o backoff denso terminaria na hora errada.
     */
    private function aplicarPrazoDoPedido(FonteDuasEtapas $fonte, CertidaoPedido $pedido): void
    {
        if (! $fonte instanceof FonteEntregaEmHorasUteis) {
            return;
        }

        $minutos = ((array) ($pedido->alvo_contexto ?? []))['prazo_minutos'] ?? null;

        $fonte->usarPrazoEntregaMinutos(is_numeric($minutos) ? (int) $minutos : null);
    }

    private function agendar(FonteDuasEtapas $fonte, int $minutos): \Carbon\CarbonInterface
    {
        if ($fonte instanceof FonteConferenciaEmSegundos) {
            return now()->addSeconds($fonte->intervaloVerificacaoSegundos());
        }

        if (! $fonte instanceof FonteEntregaEmHorasUteis) {
            return now()->addMinutes($minutos);
        }

        return ExpedienteCartorio::de($fonte->expediente())->somarMinutosUteis(now(), $minutos);
    }

    /**
     * Falha transitória na conferência: re-tenta rápido (backoff da casa 15s → 30s) sem gastar
     * conferência do tribunal — só empurra `proxima_verificacao_em`; o sweep everyMinute redispara.
     * Esgotado o teto técnico, trata como conferência normal (backoff longo) — assim uma origem
     * persistentemente fora do ar não vira loop curto infinito.
     */
    private function retryTecnico(CertidaoPedido $pedido, FonteDuasEtapas $fonte, ?string $mensagem): void
    {
        $max = (int) config('consultas.pedidos.retry_tecnico_max', 2);
        $cooldown = (int) config('consultas.retry.auto.cooldown_segundos', 15);

        // Incremento no BANCO (expressão SQL), não em PHP: um read-modify-write deixava dois
        // sweeps sobrepostos lerem o mesmo valor, gravarem o mesmo +1 e estourarem o teto — e cada
        // conferência excedente é uma chamada PAGA ao provedor. `increment` já emite
        // `tentativas_tecnicas = tentativas_tecnicas + 1` e sincroniza o atributo no modelo.
        $pedido->increment('tentativas_tecnicas', 1, ['erro' => $mensagem]);
        $tecnicas = (int) $pedido->tentativas_tecnicas;

        if ($tecnicas > $max) {
            // Esgotou o retry rápido: conta como 1 conferência e cai no backoff longo.
            $pedido->increment('tentativas', 1, ['tentativas_tecnicas' => 0, 'estado' => CertidaoPedido::PROCESSANDO]);
            $pedido->refresh();
            $this->reagendarOuFalhar($pedido, $fonte, $mensagem);

            return;
        }

        $prox = now()->addSeconds($cooldown * $tecnicas);

        // 🔴 O retry rápido também respeita o expediente. Uma falha às 15h59m50s reagendava para
        // 16h00m05s — fora do horário, com o cartório fechado e a chamada paga do mesmo jeito
        // (R$ 0,20). Nesse caso a retentativa vai para a abertura seguinte; dentro do expediente
        // segue imediata, que é o ponto do retry técnico.
        if ($fonte instanceof FonteEntregaEmHorasUteis && ! $fonte instanceof FonteConferenciaEmSegundos) {
            $expediente = ExpedienteCartorio::de($fonte->expediente());

            if (! $expediente->aberto($prox)) {
                $prox = $expediente->proximaAbertura($prox);
            }
        }

        $pedido->update(['proxima_verificacao_em' => $prox]);
        if ($fonte instanceof FonteConferenciaEmSegundos) {
            VerificarCertidaoPedidoJob::dispatch($pedido->id)->delay($prox);
        }
    }

    /**
     * A ORIGEM disse que não emite — fecha o pedido já, devolve o valor e diz isso no card.
     *
     * Existe pela Certidão Unificada do CJF: para CNPJ com processos (Petrobras, Magazine Luiza — lote
     * 786) o CJF responde em ~30 s, por e-mail e sem PDF, que "não foi possível gerar a certidão" para
     * os TRFs 1 a 5. Sem isto o pedido ficava 3 dias prometendo "chega em até ~6 h" um documento que o
     * próprio emissor já tinha recusado, e só então o valor voltava.
     *
     * Mesma devolução do `falhar()` do prazo vencido (idempotente pela trilha de saldo). `$blocoExtra`
     * é o que a fonte sabe dizer além do motivo — no CJF, a tabela por TRF com o site de cada um.
     */
    public function naoEmitidaPelaOrigem(CertidaoPedido $pedido, string $motivo, array $blocoExtra = []): bool
    {
        if (! in_array($pedido->estado, CertidaoPedido::ABERTOS, true)) {
            return false;
        }

        $pedido->update([
            'estado' => CertidaoPedido::FALHOU,
            'erro' => $motivo,
            'proxima_verificacao_em' => null,
            'concluido_em' => now(),
        ]);

        // 🔴 Só devolve o que SAIU do saldo. Lote de cortesia/admin (lote 786: R$ 0,00 cobrado) não
        // tem o que devolver — o `estornar()` usa o preço de tabela e inventaria R$ 1,00. Os dois
        // sinais juntos: débito amarrado ao lote (desde 2026-09-12) e o bruto do lote, porque lote de
        // monitoramento debita por outra origem.
        $debitou = \App\Models\SaldoTransacao::where('source_type', \App\Models\ConsultaLote::class)
            ->where('source_id', $pedido->consulta_lote_id)
            ->where('amount', '<', 0)
            ->exists();
        $cobradoNoLote = (float) \App\Models\ConsultaLote::whereKey($pedido->consulta_lote_id)->value('creditos_cobrados');

        $cobrou = $debitou || $cobradoNoLote > 0;
        if ($cobrou) {
            $this->estornar($pedido, $motivo);
        } else {
            // Lote inteiro saiu a R$ 0 (tudo coberto pela cota da franquia): `estornar()` não roda
            // — ele existe para devolver DINHEIRO, e aqui não há dinheiro a devolver —, mas a
            // unidade da cota desta célula continua reservada se não a liberarmos aqui também
            // (fix #2, 2026-09-30).
            $this->liberarCotaDaFranquia($pedido);
        }

        $this->atualizarResultadoLote($pedido, $pedido->tipo, $blocoExtra + [
            'status_consulta' => 'INDISPONIVEL',
            'consultado_em' => now()->toIso8601String(),
            'mensagem' => $motivo.($cobrou
                ? ' O valor já voltou integralmente para o seu saldo, não é preciso pedir estorno.'
                : ' Nada foi cobrado por ela.'),
        ]);
        $this->avisarRenovacao($pedido);

        return true;
    }

    /**
     * Pedido que nunca chegou ao cartório (esperou crédito nosso no ONR e não saiu): falha com estorno e
     * card terminal, pelo mesmo caminho de qualquer falha. Idempotente: o estorno confere o anterior.
     */
    public function devolverSemAto(CertidaoPedido $pedido, string $erro): void
    {
        $this->falhar($pedido, $erro);
    }

    private function falhar(CertidaoPedido $pedido, string $erro): void
    {
        $pedido->update([
            'estado' => CertidaoPedido::FALHOU,
            'erro' => $erro,
            'proxima_verificacao_em' => null,
            'concluido_em' => now(),
        ]);

        $this->estornar($pedido, $erro);
        $this->avisarProtocoloOrfao($pedido, $erro);

        // 🔴 A TELA também precisa saber que acabou. Só `concluir()` reescrevia o bloco do lote, e
        // esse caminho não passa por aqui: o `status_consulta` ficava `EM_EMISSAO` para sempre. O
        // cliente reabria a página semanas depois e lia "Aguardando emissão", com a linha do tempo
        // prometendo "Devolvemos o valor" numa data futura — sobre dinheiro que já tinha voltado.
        // Pior: sem marco futuro nenhum, o painel entrava no ramo "acabou" e recarregava sozinho.
        $this->marcarBlocoComoFalho($pedido, $erro);
        $this->avisarRenovacao($pedido);
    }

    /**
     * Pedido de um lote de renovação terminou: o resumo das 18h diz o desfecho quando não veio
     * certidão nova (a nova já avisou pelo `CertidaoRegistro`). Best-effort: o pedido já fechou.
     */
    private function avisarRenovacao(CertidaoPedido $pedido): void
    {
        if (! $pedido->consulta_lote_id) {
            return;
        }

        try {
            app(\App\Support\Monitoramento\AvisosRenovacao::class)->avisarDesfecho((int) $pedido->consulta_lote_id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Reescreve o bloco da fonte no `resultado_dados` para o estado TERMINAL de falha, com o
     * estorno dito em português. Sem isto o cliente só descobre pelo extrato.
     */
    private function marcarBlocoComoFalho(CertidaoPedido $pedido, string $erro): void
    {
        // 🔴 SEM guard de `FonteDuasEtapas`. Ele estava aqui e excluía justamente as fontes de
        // ENTREGA POR E-MAIL — `FonteEntregaEmail` NÃO estende `FonteDuasEtapas` —, que são as de
        // prazo mais longo (CJF ~6 h, certidão florestal do IEF 30 dias). Resultado: o pedido
        // expirava, o dinheiro voltava, e o card do cliente seguia dizendo "Aguardando emissão"
        // para sempre, prometendo um documento morto. Era o mesmo defeito que o comentário acima
        // descreve como resolvido — resolvido só para metade das fontes. O método não usa a fonte
        // para nada: quem tem tudo de que ele precisa é o próprio pedido.
        $this->atualizarResultadoLote($pedido, $pedido->tipo, [
            // `INDISPONIVEL` e não `NAO_ENCONTRADO`: o documento não é ausente, o pedido é que
            // morreu. O presenter já pinta este estado como falha e o tira da contagem de
            // "consultado", então a Análise e a fita param de anunciar um documento a caminho.
            'status_consulta' => 'INDISPONIVEL',
            'identificadores' => array_filter([
                'numero_pedido' => is_array($pedido->correlacao) ? ($pedido->correlacao['numero_pedido'] ?? null) : null,
            ]),
            'consultado_em' => now()->toIso8601String(),
            'mensagem' => 'O pedido não foi concluído e o valor já voltou integralmente para o seu '
                .'saldo, não é preciso pedir estorno. Motivo: '.$erro,
        ]);
    }

    /**
     * Devolve ao saldo o que foi cobrado por esta fonte quando o pedido morre sem certidão.
     *
     * ⚠️ **Existe porque não existia.** Até 2026-07-31 `falhar()` só mudava o estado: a etapa 1
     * cobra no fechamento do lote (ela devolve `sucesso` — "solicitada, em andamento"), e se o
     * tribunal nunca emitisse, o cliente ficava sem a certidão E sem o dinheiro. Já tinha acontecido
     * em produção (pedido 2 do lote 267, 6 conferências queimadas, nada devolvido).
     *
     * Isso é o que torna o subsistema de 2 etapas vendável: as exceções continuam existindo — origem
     * fora do ar, tribunal que não emite, mensagem que muda de texto —, mas o **pior caso passa a ser
     * "espera e recebe de volta" em vez de "paga e perde"**.
     *
     * IDEMPOTENTE pela própria trilha (`source_type`+`source_id`+`type` em `saldo_transacoes`), sem
     * coluna nova: o sweep roda everyMinute e dois passes concorrentes não podem estornar duas vezes.
     *
     * Nunca estorna pedido que não nasceu de lote (`consulta_lote_id` nulo): sem lote não houve
     * cobrança, e creditar aí seria inventar dinheiro.
     */
    private function estornar(CertidaoPedido $pedido, string $motivo): void
    {
        if (! $pedido->consulta_lote_id) {
            return;
        }

        $jaEstornado = \App\Models\SaldoTransacao::where('source_type', CertidaoPedido::class)
            ->where('source_id', $pedido->getKey())
            ->where('type', 'consulta_refund')
            ->exists();

        if ($jaEstornado) {
            return;
        }

        // Cota da franquia (fix #2, 2026-09-30): célula coberta sai a R$ 0, então ela nunca cria a
        // `SaldoTransacao` que o guard acima verifica — cada chamada chegaria até aqui de novo. A
        // liberação é idempotente por si (`whereNull('estornado_em')`), então rodar de novo é
        // inofensivo. Fica ANTES do corte por `$valor <= 0` logo abaixo, que é exatamente o caso
        // que a cota cobre.
        $this->liberarCotaDaFranquia($pedido);

        // Lote a R$ 0 (relatório e documento de parceiro isento, `precosVenda` zerado): a célula não
        // cobrou nada, e o `preco.total` guardado é o do cartório. Creditá-lo seria dinheiro que ninguém
        // pagou; quem devolve é o pedido de cima (o relatório, ou o parceiro ao cliente dele).
        if (in_array(ConsultaLote::whereKey($pedido->consulta_lote_id)->value('origem'), [ConsultaLote::ORIGEM_RELATORIO, ConsultaLote::ORIGEM_PARCEIRO], true)) {
            return;
        }

        // Repasse de cartório (matrícula/certidão de inteiro teor) congela o preço REAL cobrado em
        // `alvo_contexto.preco.total` — emolumento do cartório específico + margem do TIER de quem
        // pagou (`MargemOnrResolver`). Recomputar via `precoDe($pedido->tipo)` sem alvo cairia no
        // piso de vitrine (`precoReferencia()`), que não bate com o que saiu do saldo do cliente.
        // Fontes de preço estático (TJMS/TJRJ/...) nunca gravam esse campo — caem no fallback igual
        // a sempre.
        $valor = ((array) ($pedido->alvo_contexto ?? []))['preco']['total']
            ?? app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe($pedido->tipo);

        if ($valor <= 0) {
            return;
        }

        $user = $pedido->user;
        if ($user === null) {
            Log::warning('Estorno de certidão sem usuário', ['pedido_id' => $pedido->getKey()]);

            return;
        }

        app(\App\Services\SaldoService::class)->add(
            $user,
            $valor,
            type: 'consulta_refund',
            description: 'Estorno de R$ '.number_format($valor, 2, ',', '.')
                .", certidão não emitida ({$pedido->tipo}, pedido #{$pedido->getKey()})",
            source: $pedido,
        );

        Log::info('Certidão de 2 etapas estornada', [
            'pedido_id' => $pedido->getKey(),
            'tipo' => $pedido->tipo,
            'valor' => $valor,
            'motivo' => $motivo,
        ]);
    }

    /**
     * Devolve a UNIDADE da cota da franquia reservada para esta célula, quando o pedido morre sem
     * certidão (fix #2, 2026-09-30). Sem isto, uma célula coberta (vendida a R$ 0) prendia a cota
     * para sempre: não há dinheiro para o `estornar()` devolver, então nada marcava a reserva como
     * encerrada e o cliente continuava "gastando" a franquia por um documento que nunca chegou.
     *
     * Idempotente por si (`whereNull('estornado_em')`) — chamar de novo não tem efeito.
     *
     * A chave gravada no ledger (`franquia_consumos.fonte_chave`) é sempre a VENDIDA; `pedido->tipo`
     * pode ter sido gravado pelo caminho DIRETO quando o `CaminhoDiretoResolver` trocou de porta
     * no meio do pedido — `EntregaPendencia::chaveDoProduto()` volta pelo mesmo par (mesma regra do
     * estorno de pendência, #9).
     */
    private function liberarCotaDaFranquia(CertidaoPedido $pedido): void
    {
        if (! $pedido->consulta_lote_id) {
            return;
        }

        $alvoId = $pedido->cliente_id ?? $pedido->participante_id;
        if ($alvoId === null) {
            return;
        }

        FranquiaConsumoRegistro::query()
            ->where('consulta_lote_id', $pedido->consulta_lote_id)
            ->where('alvo_chave', "{$pedido->alvo_tipo}:{$alvoId}")
            ->where('fonte_chave', EntregaPendencia::chaveDoProduto((string) $pedido->tipo))
            ->whereNull('estornado_em')
            ->update(['estornado_em' => now()]);
    }

    /**
     * Pedido morto com PROTOCOLO VIVO: o documento continua sendo emitido do outro lado.
     *
     * 🔴 É o pior desfecho que sobra no subsistema, e ele é silencioso. O cliente é estornado (certo)
     * mas o ato registral já aconteceu: o emolumento saiu do NOSSO saldo no portal, o cartório não
     * devolve, e a certidão fica pronta horas depois sem ninguém buscar. Não existe rota de listagem
     * (`certid/lista` não existe) — sem o número, o documento é irrecuperável até por login humano.
     *
     * Por isso o protocolo vai para o log em nível `error`, com o emolumento pago: é a única chance
     * de alguém entrar no portal e baixar o que já foi comprado. Sem isto o número só existia dentro
     * de uma coluna `jsonb` de um pedido marcado como falho, que ninguém consulta.
     */
    private function avisarProtocoloOrfao(CertidaoPedido $pedido, string $erro): void
    {
        // `numero_pedido` é o protocolo das fontes de 2 etapas; `protocolo` é o que a trilha
        // ASSISTIDA grava quando o operador protocola na origem (SEI do IEF). Ler só o primeiro
        // deixava o pior caso do atendimento assistido mudo: pedido expirado e estornado, com um
        // requerimento VIVO no órgão e a DAE já paga do nosso bolso — e o número só dentro de um
        // jsonb que ninguém abre.
        $correlacao = is_array($pedido->correlacao) ? $pedido->correlacao : [];
        $protocolo = $correlacao['numero_pedido'] ?? ($correlacao['protocolo'] ?? null);

        if ($protocolo === null || $protocolo === '') {
            return;
        }

        Log::error('CertidaoPedido morto com protocolo VIVO na origem: documento pago e não buscado', [
            'pedido' => $pedido->id,
            'user' => $pedido->user_id,
            'tipo' => $pedido->tipo,
            'protocolo' => $protocolo,
            'emolumento' => ((array) ($pedido->alvo_contexto ?? []))['preco']['emolumento'] ?? null,
            'motivo' => $erro,
        ]);
    }

    /**
     * Valor já devolvido ao cliente por ESTE pedido, ou null se nunca houve estorno.
     *
     * Lê a mesma trilha que torna o estorno idempotente (`source_type`+`source_id`+`type`), então
     * não depende de nenhum estado novo no pedido: vale inclusive para pedido que morreu, foi
     * estornado e depois voltou à vida — que é exatamente o caso que existe.
     */
    private function valorEstornado(CertidaoPedido $pedido): ?float
    {
        $valor = \App\Models\SaldoTransacao::where('source_type', CertidaoPedido::class)
            ->where('source_id', $pedido->getKey())
            ->where('type', 'consulta_refund')
            ->sum('amount');

        return $valor > 0 ? (float) $valor : null;
    }

    /** A linha do lote que mostra o card deste pedido, ou `null` quando o pedido não veio de lote. */
    private function resultadoDoLote(CertidaoPedido $pedido): ?ConsultaResultado
    {
        if (! $pedido->consulta_lote_id) {
            return null;
        }

        $query = ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id);
        $pedido->alvo_tipo === 'cliente'
            ? $query->where('cliente_id', $pedido->cliente_id)
            : $query->where('participante_id', $pedido->participante_id);

        return $query->first();
    }

    /** Mescla o bloco final no resultado_dados do lote original (a tela do lote passa a mostrá-lo). */
    private function atualizarResultadoLote(CertidaoPedido $pedido, string $chave, array $bloco): void
    {
        $resultado = $this->resultadoDoLote($pedido);
        if (! $resultado) {
            return;
        }

        $dados = (array) ($resultado->resultado_dados ?? []);
        // A etapa 1 arquivou o recibo do portal; esta etapa traz o DOCUMENTO e substitui o bloco
        // inteiro. Sem preservar, o recibo ficava no disco sem ponteiro — foi o que aconteceu no
        // lote 355 (recibo do RI de 106 KB, depois a matrícula de 46 MB).
        $bloco = ComprovanteArquivador::preservarComprovanteAnterior(
            is_array($dados[$chave] ?? null) ? $dados[$chave] : [],
            $bloco,
        );
        $dados[$chave] = $bloco;
        // A etapa 1 própria fica na chave direta. Atualizar só a vendida deixava o histórico
        // em emissão mesmo após a entrega. Sincroniza apenas o mesmo protocolo já registrado.
        $direta = CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null;
        $protocolo = $pedido->correlacao['numero_pedido'] ?? null;
        if ($direta !== null && filled($protocolo)
            && ($dados[$direta]['status_consulta'] ?? null) === 'EM_EMISSAO'
            && ($dados[$direta]['identificadores']['numero_pedido'] ?? null) === $protocolo) {
            $dados[$direta] = ComprovanteArquivador::preservarComprovanteAnterior($dados[$direta], $bloco);
        }
        $resultado->resultado_dados = $dados;
        $resultado->save();
    }

    /**
     * Aviso "certidão pronta" ao usuário — resultado assíncrono ficou disponível. ENTREGA o
     * documento: o PDF vai anexo (quando cabe no e-mail) e o botão leva ao Meus Arquivos, onde o
     * sistema arquivou a via oficial.
     * Chamado ao concluir, DEPOIS do update do pedido (commit) e em try/catch próprio — nunca derruba
     * a finalização (regra da casa, [[project-emails-transacionais]]).
     */
    /**
     * Aviso ao cliente que integrou por API — o gêmeo do `notificarPronta()`, que avisa a PESSOA.
     *
     * 🔴 **Este é o caso que justifica o webhook existir.** A certidão de inteiro teor leva ~4 h
     * ÚTEIS: o lote fechou faz horas (em `EM_EMISSAO`), o `FecharLoteService` já disparou o que
     * tinha para disparar, e é AQUI que o documento realmente fica pronto. Sem esta linha, a única
     * fonte de duas etapas vendida por API seria justamente a que o webhook não cobre — e o cliente
     * teria de fazer polling a tarde inteira.
     *
     * `notificarConclusao()` é best-effort por dentro (e filtra lote que não é de API), mas o
     * try/catch fica aqui também: este método roda DENTRO do `try` do `concluir()`, e uma exceção
     * daqui faria o pedido cair no ramo de "falha ao concluir" — reabrindo, para o sweep, um
     * documento que já foi entregue.
     */
    private function notificarWebhookApi(CertidaoPedido $pedido): void
    {
        try {
            if ($pedido->consulta_lote_id === null) {
                return;
            }

            app(\App\Services\Api\WebhookApiService::class)
                ->notificarConclusao(\App\Models\ConsultaLote::find($pedido->consulta_lote_id));
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar webhook da API sobre certidão pronta', [
                'pedido' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Decide entre avisar NA HORA (caso comum: 1 pedido por lote) ou esperar o LOTE inteiro
     * fechar. Sem isto, um pedido de N certidões do mesmo CNPJ virava N e-mails — cada
     * `CertidaoPedido` avisa assim que A SUA etapa 2 emite, sem saber dos irmãos do mesmo lote
     * (foi o caso do lote 713, 2026-09-22: 4 certidões do TJMS, 4 e-mails em 3 segundos).
     *
     * Lock por lote porque dois pedidos podem terminar a poucos segundos um do outro em WORKERS
     * diferentes — sem ele, os dois veem "nenhum aberto" ao mesmo tempo e mandam 2 e-mails
     * agrupados iguais.
     */
    private function notificarLoteSeCompleto(CertidaoPedido $pedido): void
    {
        // API entrega pelo acompanhamento/download, inclusive quando a certidão fica pronta
        // depois do fechamento. Não enfileirar e-mail nem WhatsApp, individual ou agrupado.
        if ($pedido->consulta_lote_id !== null && ConsultaLote::whereKey($pedido->consulta_lote_id)
            ->where('origem', ConsultaLote::ORIGEM_API)->exists()) {
            return;
        }

        // Renovação automática não avisa certidão a certidão: a conclusão vira `certidao_renovada`
        // (pelo CertidaoRegistro) e sai no resumo do dia, num e-mail só.
        if (\App\Support\Monitoramento\RenovacaoCertidao::loteEhRenovacao($pedido->consulta_lote_id)) {
            return;
        }

        $loteId = $pedido->consulta_lote_id;

        if ($loteId === null || CertidaoPedido::where('consulta_lote_id', $loteId)->count() <= 1) {
            $this->notificarPronta($pedido);

            return;
        }

        try {
            Cache::lock("certidao-lote-notificar:{$loteId}", 30)->block(5, function () use ($loteId) {
                $marcador = "certidao-lote-notificado:{$loteId}";
                if (Cache::has($marcador)) {
                    return;
                }

                $aindaAbertos = CertidaoPedido::where('consulta_lote_id', $loteId)
                    ->whereIn('estado', CertidaoPedido::ABERTOS)
                    ->exists();

                if ($aindaAbertos) {
                    // Outro pedido do mesmo lote ainda não terminou — quem fechar por último notifica.
                    return;
                }

                $prontos = CertidaoPedido::where('consulta_lote_id', $loteId)
                    ->where('estado', CertidaoPedido::BAIXADA)
                    ->orderBy('id')
                    ->get();

                if ($prontos->isEmpty()) {
                    // Lote fechou sem nenhuma certidão entregue (tudo falhou/foi estornado) — nada a avisar.
                    return;
                }

                Cache::put($marcador, true, now()->addDays(7));

                Log::info('CertidaoPedido lote pronto', [
                    'lote' => $loteId, 'pedidos' => $prontos->pluck('id')->all(),
                ]);

                $primeiro = $prontos->first();
                // Quem pediu, não o dono da conta: num assento os dois são pessoas diferentes.
                \App\Support\Mail\DestinatarioConsulta::doLote($loteId, $primeiro->user)
                    ?->notify(new \App\Notifications\CertidaoLoteProntoNotification($prontos, $loteId));
            });
        } catch (\Throwable $e) {
            // nunca derruba a finalização
            Log::warning('Falha ao notificar lote de certidões pronto', [
                'lote' => $loteId, 'pedido' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
        }
    }

    private function notificarPronta(CertidaoPedido $pedido): void
    {
        try {
            Log::info('CertidaoPedido pronta', [
                'pedido' => $pedido->id, 'user' => $pedido->user_id, 'tipo' => $pedido->tipo,
                'documento' => $pedido->alvo_documento, 'status' => $pedido->status_certidao,
            ]);

            // Quem pediu, não o dono da conta: num assento os dois são pessoas diferentes.
            \App\Support\Mail\DestinatarioConsulta::doLote($pedido->consulta_lote_id, $pedido->user)
                ?->notify(new \App\Notifications\CertidaoProntaNotification(
                    $pedido->tipo,
                    $pedido->alvo_documento,
                    $pedido->status_certidao,
                    $pedido->arquivo_path,
                    $pedido->certidao_codigo,
                    $pedido->consulta_lote_id,
                    $this->contextoDoAlvo($pedido),
                    $pedido->solicitado_em?->toIso8601String(),
                    $pedido->concluido_em?->toIso8601String() ?? now()->toIso8601String(),
                ));
        } catch (\Throwable $e) {
            // nunca derruba a finalização
            Log::warning('Falha ao notificar certidão pronta', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * Contexto de negócio pro aviso: razão social, se o alvo é Cliente ou Participante (e, sendo
     * participante, de qual cliente é contraparte) e a movimentação (12m + total) com ele — das
     * fontes canônicas (MovimentoClienteUnificadoQuery / ParticipanteMovimentacaoService). Tudo
     * best-effort: qualquer falha devolve o que montou (o aviso nunca depende disto).
     *
     * @return array<string,mixed>
     */
    private function contextoDoAlvo(CertidaoPedido $pedido): array
    {
        try {
            $desde12m = now()->subMonths(12)->format('Y-m-d');

            if ($pedido->alvo_tipo === 'cliente' && $pedido->cliente) {
                $c = $pedido->cliente;
                $id = (int) $c->id;

                return [
                    'razao_social' => $c->razao_social ?: $c->nome,
                    'tipo_label' => 'Cliente',
                    'mov_12m' => \App\Services\Clientes\MovimentoClienteUnificadoQuery::totalCliente($pedido->user_id, $id, $desde12m),
                    'mov_total' => \App\Services\Clientes\MovimentoClienteUnificadoQuery::totalCliente($pedido->user_id, $id),
                ];
            }

            if ($pedido->alvo_tipo === 'participante' && $pedido->participante) {
                $p = $pedido->participante;
                $dono = $p->cliente?->razao_social ?: $p->cliente?->nome;
                $svc = app(\App\Services\Participantes\ParticipanteMovimentacaoService::class);

                return [
                    'razao_social' => $p->razao_social ?: $p->nome_fantasia,
                    'tipo_label' => $dono ? 'Participante · contraparte de '.$dono : 'Participante',
                    'mov_12m' => $svc->totalEmJanela($p, $desde12m),
                    'mov_total' => $svc->totalEmJanela($p),
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao montar contexto do aviso de certidão', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);
        }

        return [];
    }
}
