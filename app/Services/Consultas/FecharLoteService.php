<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\FranquiaConsumoRegistro;
use App\Services\Patrimonio\PatrimonioService;
use App\Services\PrivCpfDataService;
use App\Services\RiskScoreService;
use App\Services\SaldoService;
use App\Support\DataInformada;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FecharLoteService
{
    /**
     * Campos de identidade PF que cada fonte devolve DO PRÓPRIO ALVO — o mapa que faz uma consulta
     * paga ensinar o perfil durável do CPF (`priv_cpf_cadastro`) em vez de morrer no
     * `resultado_dados`.
     *
     * 🔴 O motivo é dinheiro. `investigativa_cpf` devolve nascimento, filiação e título eleitoral,
     * e nada disso era colhido: o usuário pagava a ficha, via a data na tela, e a fonte seguinte
     * ainda perguntava "informe a data de nascimento" — ou pior, o card do canvas insistia num
     * campo cuja resposta já estava no acervo dele.
     *
     * ⚠️ Só entra o que é do ALVO. `ObitoParentescosFonte` devolve `data_nascimento` de cada
     * PARENTE dentro de `registros`; aqui vai só a chave da raiz, que é a do titular. Confundir os
     * dois gravaria a data da mãe no perfil do filho.
     *
     * ⚠️ `nome` fica FORA de propósito. `nome_oficial` é da Receita e já é escrito pelo
     * `ProcessarConsultaJob` via `registrarNomeOficial()`; deixar uma origem sem fé pública mexer
     * no nome faria o antecedentes criminais tomar `608` FATURADO por nome divergente.
     *
     * @var array<string, array<string, string>> chave da fonte → (campo do perfil → chave do bloco)
     */
    private const IDENTIDADE_PF_POR_FONTE = [
        'investigativa_cpf' => [
            'birthdate' => 'nascimento',
            'nome_mae' => 'mae',
            'nome_pai' => 'pai',
            'titulo_eleitoral' => 'titulo_eleitoral',
        ],
        'obito_parentescos' => [
            'birthdate' => 'data_nascimento',
        ],
    ];

    /** O que cada fonte devolve do próprio alvo para a ficha da conta. A Receita primeiro. */
    private const IDENTIFICACAO_POR_FONTE = [
        'cadastro_pf' => ['nome_mae' => 'nome_mae', 'nome_pai' => 'nome_pai'],
        'investigativa_cpf' => ['nome_mae' => 'mae', 'nome_pai' => 'pai', 'genero' => 'sexo', 'estado_civil' => 'estado_civil',
            'nacionalidade' => 'nacionalidade', 'titulo_eleitoral' => 'titulo_eleitoral'],
    ];

    public function __construct(
        private SaldoService $saldoService,
        private RiskScoreService $riskScoreService,
        private AtualizarFichaCadastralService $fichaCadastral,
        private PatrimonioService $patrimonio,
        private PrivCpfDataService $identidadesPf,
    ) {}

    public function fechar(int $loteId, array $resumo = []): void
    {
        // Estorno preciso: soma o total por alvo (participante OU cliente) acumulado pelos
        // jobs (cache, overwrite por alvo → idempotente). Só fontes em falha estornável contam.
        $alvos = ConsultaResultado::where('consulta_lote_id', $loteId)
            ->get(['participante_id', 'cliente_id']);

        // 🔴 Rede de segurança do lote que cobrou e não entregou NADA.
        //
        // O estorno acima é preciso e depende do JOB ter registrado a falha no cache. Isso cobre a
        // fonte que rodou e falhou — e só ela. Quando o job não chega a rodar fonte nenhuma, não há
        // o que somar: o lote fecha `concluido`, o resultado fica `pendente` para sempre e o
        // dinheiro simplesmente some.
        //
        // Aconteceu no lote #423 (2026-08-27): três fontes novas foram registradas no
        // `AppServiceProvider` DEPOIS do último restart dos workers. O worker é processo longo e
        // carrega o registry na memória ao subir, então `fontesDe(['titular_telefone'])` devolveu
        // vazio, o batch fechou em 0 segundo e o cliente pagou R$ 1,00 por uma tela em branco. A
        // causa foi um deploy sem `queue:restart`, mas a CLASSE do defeito é maior: qualquer lote
        // cujo job morra antes da primeira fonte tem exatamente esse desfecho.
        //
        // Aqui a pergunta é a única que importa para o cliente: SAIU alguma coisa? Se nada saiu,
        // devolve tudo, seja qual for o motivo.
        $nadaEntregue = $alvos->isNotEmpty() && ! ConsultaResultado::where('consulta_lote_id', $loteId)
            ->whereNotNull('consultado_em')
            ->exists();

        DB::transaction(function () use ($loteId, $alvos, $resumo, $nadaEntregue) {
            /** @var ConsultaLote $lote */
            $lote = ConsultaLote::lockForUpdate()->findOrFail($loteId);

            // ⚠️ Lido ANTES do save: é o que impede o estorno total de rodar duas vezes se o
            // fechamento for reexecutado (batch reprocessado, comando manual de reconciliação).
            //
            // ERRO conta como fechado: `consultas:expirar-travados` fecha (estornando) e SÓ ENTÃO
            // marca o lote como erro. Sem ERRO nesta lista, um `finally` de batch que chegasse
            // atrasado veria "ainda não fechado" e devolveria o valor uma segunda vez.
            $jaFechado = in_array($lote->status, [
                ConsultaLote::STATUS_CONCLUIDO,
                ConsultaLote::STATUS_ERRO,
            ], true);

            // 🔴 Lote 1167 (23/11/2026): a fila quebrada não deixou o job gravar nem a linha do alvo, e a
            // exigência de linha acima tirava da rede justamente o caso em que NADA saiu.
            $nadaEntregue = $nadaEntregue || ($alvos->isEmpty() && $this->nemComecou($lote));

            // Consumir o cache somente com o lote travado: outro fechamento não pode levar
            // o crédito antes de quem efetivamente fecha. Job tardio não autoriza novo estorno.
            $creditosFalhos = 0.0;
            // Busca nacional (11/11/2026): o alvo roda em CADEIA de fatias, cada uma com chave de
            // estorno própria ({@see \App\Support\Consultas\ChavesEstornoLote}); lote comum só tem a
            // chave sem fatia, como sempre.
            $fatias = \App\Support\Consultas\ChavesEstornoLote::fatiasDoResumo($lote->resultado_resumo);
            $fontesFalhasDoLote = [];
            $fatiasLiquidadas = [];
            foreach ($alvos as $alvo) {
                [$tipo, $id] = $alvo->cliente_id
                    ? ['cliente', $alvo->cliente_id]
                    : ['participante', $alvo->participante_id];
                $valor = 0.0;
                $fontesFalhas = [];
                foreach ($fatias as $fatia) {
                    // Fatia LIQUIDADA = o job dela chegou ao fim e escreveu a chave. Fatia sem chave
                    // morreu no meio: o fechamento da busca estorna o que ela não entregou.
                    if ($fatia !== null && (Cache::has(\App\Support\Consultas\ChavesEstornoLote::valor($loteId, $tipo, (int) $id, $fatia))
                        || Cache::has(\App\Support\Consultas\ChavesEstornoLote::fontes($loteId, $tipo, (int) $id, $fatia)))) {
                        $fatiasLiquidadas[$fatia] = true;
                    }
                    $valor += (float) Cache::pull(\App\Support\Consultas\ChavesEstornoLote::valor($loteId, $tipo, (int) $id, $fatia), 0);
                    $fontesFalhas = array_merge($fontesFalhas, (array) Cache::pull(\App\Support\Consultas\ChavesEstornoLote::fontes($loteId, $tipo, (int) $id, $fatia), []));
                }
                $fontesFalhas = array_values(array_unique($fontesFalhas));
                if ($jaFechado) {
                    continue;
                }
                $fontesFalhasDoLote = array_merge($fontesFalhasDoLote, $fontesFalhas);

                $creditosFalhos += $valor;
                // Preço zero também devolve a unidade de cota, pela chave vendida.
                if ($fontesFalhas !== []) {
                    // Busca processual: a unidade é do grupo e só volta se a busca inteira falhou.
                    app(\App\Services\Consultas\FranquiaCota::class)->estornarFontes(
                        FranquiaConsumoRegistro::query()
                            ->where('consulta_lote_id', $loteId)
                            ->where('alvo_chave', "{$tipo}:{$id}"),
                        array_values($fontesFalhas),
                    );
                }
            }

            // Busca nacional: devolve o tribunal que nunca rodou (fatia morta, worker reiniciado) e,
            // se nada entregou, a unidade de cota. Mesmo `! $jaFechado` do estorno acima.
            if (! $jaFechado && isset($lote->resultado_resumo['busca_nacional'])) {
                $ajuste = app(\App\Services\Api\BuscaNacional\FechamentoBuscaNacional::class)
                    ->ajustar($lote, array_values(array_unique($fontesFalhasDoLote)), array_keys($fatiasLiquidadas));
                $creditosFalhos += $ajuste['estorno_extra'];
                if ($ajuste['devolver_cota']) {
                    app(\App\Services\Consultas\FranquiaCota::class)
                        ->estornarRegistro($lote->resultado_resumo['busca_nacional']['cota_registro_id'] ?? null);
                }
            }

            $lote->status = ConsultaLote::STATUS_CONCLUIDO;
            // Marca da API e plano da busca nacional sobrevivem ao fechamento: o acompanhamento,
            // o consumo e o webhook leem `api_slug` depois daqui.
            // `documento_parceiro`: referência e preço do documento do parceiro isento (`DocumentosApi`).
            // `gratis_no_dia`: alvos do lote misto que contam nas grátis do dia (`ConsultaLote::ALVOS_GRATIS`).
            foreach (['api_slug', 'busca_nacional', 'reaproveitado_de', 'documento_parceiro', 'relatorio_parceiro', 'kyc', 'gratis_no_dia'] as $chavePreservada) {
                if (isset($lote->resultado_resumo[$chavePreservada])) {
                    $resumo[$chavePreservada] = $lote->resultado_resumo[$chavePreservada];
                }
            }
            // Quantos tribunais entregaram: o reaproveitamento de 24 h só vale busca que entregou.
            if (isset($ajuste['entregues'], $resumo['busca_nacional'])) {
                $resumo['busca_nacional']['entregues'] = $ajuste['entregues'];
            }
            if (isset($lote->resultado_resumo['cnd_multiuf'])) {
                $resumo['cnd_multiuf'] = $lote->resultado_resumo['cnd_multiuf'];
            }
            if ($lote->resultado_resumo['telefone_direto'] ?? false) {
                $resumo['telefone_direto'] = true;
            }
            if (isset($lote->resultado_resumo['pedido_busca'])) {
                $resumo['pedido_busca'] = $lote->resultado_resumo['pedido_busca'];
            }
            $lote->resultado_resumo = $resumo;
            $lote->processado_em = now();
            $lote->save();

            if ($creditosFalhos > 0) {
                $this->saldoService->add(
                    $lote->user,
                    $creditosFalhos,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($creditosFalhos, 2, ',', '.').", fontes com falha no lote #{$lote->id}",
                    source: $lote,
                );
            }

            $cobrado = (float) ($lote->creditos_cobrados ?? 0);
            // O estorno por fonte já cobriu o lote inteiro: somar de novo devolveria em dobro.
            $sobra = round($cobrado - $creditosFalhos, 2);

            // A cota segue a mesma pergunta — nada saiu, nada consumiu — e fora do `$sobra > 0`:
            // o lote 100% coberto pela franquia cobrou R$ 0 e ainda assim reservou cota.
            if (! $jaFechado && $nadaEntregue) {
                FranquiaConsumoRegistro::query()
                    ->where('consulta_lote_id', $lote->id)
                    ->whereNull('estornado_em')
                    ->update(['estornado_em' => now()]);
            }

            if (! $jaFechado && $nadaEntregue && $sobra > 0) {
                Log::warning('consulta: lote cobrou e não entregou nenhuma fonte: estorno total', [
                    'consulta_lote_id' => $lote->id,
                    'user_id' => $lote->user_id,
                    'cobrado' => $cobrado,
                    'estornado_por_fonte' => $creditosFalhos,
                    'estorno_total' => $sobra,
                    // O suspeito nº 1, e o mais barato de conferir: fonte registrada depois do
                    // último restart do worker não existe para o processo que consome a fila.
                    'fontes_selecionadas' => $lote->fontes_selecionadas,
                ]);

                $this->saldoService->add(
                    $lote->user,
                    $sobra,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($sobra, 2, ',', '.')
                        .", o lote #{$lote->id} não entregou nenhuma consulta",
                    source: $lote,
                );
            }
        });

        // Score de Risco: recalcula/persiste o score de cada participante consultado a partir
        // do resultado_dados. Fora da transação monetária — falha aqui nunca desfaz o estorno.
        $this->persistirScores($loteId);
        app(ConcluirTelefoneDireto::class)->execute($loteId);

        // Aviso ao cliente que integrou por API. DEPOIS de tudo, e best-effort por dentro: o
        // servidor DELE estar fora não pode virar falha nossa num lote já pago e já fechado.
        //
        // ⚠️ Fonte de DUAS ETAPAS não termina aqui. A certidão de inteiro teor fecha o lote em
        // `EM_EMISSAO` e só entrega horas depois — quem avisa naquele caso é o
        // `CertidaoPedidoService::concluir()`, pelo mesmo serviço. Este ponto cobre a consulta
        // que acaba na hora.
        $lote = ConsultaLote::find($loteId);

        app(\App\Services\Api\WebhookApiService::class)->notificarConclusao($lote);

        // Aviso à PESSOA — o gêmeo do webhook, e a entrega que faltava. As fontes que acabam na
        // hora emitem um PDF cada (o lote 516 fechou com onze) e nenhum deles chegava à caixa de
        // entrada: as assíncronas avisavam, a consulta que entregou tudo na hora não. O serviço é
        // best-effort por dentro e conhece as regras de não mandar (API, usuário que desligou,
        // lote sem desfecho).
        app(\App\Services\Consultas\AvisoConsultaConcluidaService::class)->avisar($lote);

        // Franquia acabando (2026-09-14). Aqui e não no débito: é o fechamento do lote que muda o
        // consumo contado em `provedor_custos`, e avisar por chamada num lote de 40 geraria 40
        // avaliações para um único aviso. O notificador tem marcador próprio por ciclo, então
        // chamar a mais é barato — chamar de menos é o cliente descobrindo pela cobrança.
        if ($lote?->user !== null) {
            app(\App\Services\FranquiaNotifier::class)->verificar($lote->user);
        }

        // Renovação de certidão que terminou sem certidão nova também avisa, no resumo das 18h.
        // Best-effort: o lote já está fechado e pago.
        try {
            app(\App\Support\Monitoramento\AvisosRenovacao::class)->avisarDesfecho($loteId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Nenhum job do lote chegou a gravar o alvo (a linha nasce antes da primeira fonte).
     *
     * Só vale para lote que grava resultado nele mesmo. Clearance entrega em `nfe_consultas` e
     * `cte_consultas`; página adicional e ficha da JUCESP entregam no resultado de ORIGEM. Os três têm
     * estorno próprio, e a falta de linha ali não diz nada sobre a entrega.
     */
    private function nemComecou(ConsultaLote $lote): bool
    {
        if (! ($lote->plano_id !== null || $lote->ehAvulsoPorFontes()) || isset($lote->resultado_resumo['resultado_origem_id'])) {
            return false;
        }

        return ! ConsultaResultado::where('consulta_lote_id', $lote->id)->exists();
    }

    /**
     * Calcula e persiste o Score de Regularidade por alvo consultado no lote —
     * participantes (contrapartes) E clientes (empresas geridas/própria).
     *
     * Público para reuso pelo FecharRetryService (settlement da reconsulta) — DRY.
     */
    public function persistirScores(int $loteId): void
    {
        $resultados = ConsultaResultado::query()
            ->where('consulta_lote_id', $loteId)
            ->whereNotNull('resultado_dados')
            ->with(['participante', 'cliente'])
            ->get();

        foreach ($resultados as $resultado) {
            $dados = (array) $resultado->resultado_dados;

            try {
                if ($resultado->participante) {
                    $this->riskScoreService->atualizarScore($resultado->participante, $dados);
                    $this->fichaCadastral->aplicar($resultado->participante, $dados);
                } elseif ($resultado->cliente) {
                    $this->riskScoreService->atualizarScoreCliente($resultado->cliente, $dados);
                    $this->fichaCadastral->aplicar($resultado->cliente, $dados);
                }
            } catch (\Throwable $e) {
                Log::warning('Falha ao persistir score do alvo da consulta', [
                    'lote_id' => $loteId,
                    'participante_id' => $resultado->participante_id,
                    'cliente_id' => $resultado->cliente_id,
                    'erro' => $e->getMessage(),
                ]);
            }

            // Busca de Bens: projeta o resultado POR FONTE em linhas POR BEM. Try/catch próprio e
            // fora da transação monetária pela mesma razão do score — a tela patrimonial é
            // derivada, e falhar aqui não pode desfazer estorno nem perder o payload cru, que
            // continua em `consulta_resultados` e permite reprocessar.
            try {
                $this->patrimonio->persistir($resultado);

                // O resultado da prévia abre com o preço REAL de visualização e inteiro teor de cada
                // matrícula; a cotação é da tabela pública do RI Digital e vai para a fila.
                if (data_get($resultado->resultado_dados, 'pesquisa_previa_bens.imoveis')) {
                    \App\Jobs\CotarMatriculasPreviaJob::dispatch((int) $resultado->getKey());
                }
            } catch (\Throwable $e) {
                Log::warning('Falha ao projetar os bens do alvo da consulta', [
                    'lote_id' => $loteId,
                    'participante_id' => $resultado->participante_id,
                    'cliente_id' => $resultado->cliente_id,
                    'erro' => $e->getMessage(),
                ]);
            }

            // Identidade PF colhida do que a consulta JÁ trouxe. Try/catch e posição pelo mesmo
            // motivo dos dois de cima: é derivada, e falhar aqui não pode desfazer estorno nem
            // perder o payload cru.
            try {
                $this->lembrarIdentidadePf($resultado, $dados);
            } catch (\Throwable $e) {
                Log::warning('Falha ao lembrar a identidade PF do alvo da consulta', [
                    'lote_id' => $loteId,
                    'participante_id' => $resultado->participante_id,
                    'cliente_id' => $resultado->cliente_id,
                    'erro' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Ensina o perfil durável do CPF com o que as fontes deste resultado devolveram.
     *
     * 🔴 **Só preenche buraco — nunca sobrescreve.** `lembrarIdentidade()` é "novo vence" por
     * decisão, e a decisão foi tomada quando os dois únicos chamadores eram input do usuário. Aqui
     * quem fala é a origem, e parte delas não tem fé pública: deixar `investigativa_cpf` derrubar
     * um `nome_mae` que o usuário corrigiu na mão devolveria exatamente o `608` FATURADO que a
     * correção existia para evitar. Por isso o que já está guardado é lido antes e vence.
     *
     * @param  array<string, mixed>  $dados  o `resultado_dados` inteiro, um bloco por fonte
     */
    private function lembrarIdentidadePf(ConsultaResultado $resultado, array $dados): void
    {
        $documento = Documento::normalizar((string) (
            $resultado->participante?->documento
            ?? $resultado->cliente?->documento
            ?? $resultado->alvoContexto()['documento']
            ?? ''
        )) ?? '';

        // PJ não tem identidade PF, e alvo sem documento (avulso não resolvido) não tem onde gravar.
        if (strlen($documento) !== 11) {
            return;
        }

        // Na ficha da conta: o que a fonte devolveu fica no grupo dela e nunca passa por cima do digitado.
        $daFonte = [];
        foreach (self::IDENTIFICACAO_POR_FONTE as $chaveFonte => $mapa) {
            foreach ($mapa as $campo => $chaveBloco) {
                $daFonte[$campo] ??= $dados[$chaveFonte][$chaveBloco] ?? null;
            }
        }
        if (array_filter($daFonte) !== [] && ($dono = \App\Models\User::find($resultado->lote?->user_id)) !== null) {
            app(\App\Services\Investigacao\IdentificacaoDaPessoa::class)->aprender((int) $dono->accountOwner()->id, $documento, $daFonte);
        }

        $conhecida = $this->identidadesPf->identidadeConhecida($documento);
        $novos = [];

        foreach (self::IDENTIDADE_PF_POR_FONTE as $chaveFonte => $mapa) {
            $bloco = $dados[$chaveFonte] ?? null;

            if (! is_array($bloco)) {
                continue;
            }

            foreach ($mapa as $campoPerfil => $chaveBloco) {
                // Já sabido (pelo usuário ou por uma fonte anterior deste mesmo laço) manda.
                if (trim((string) ($conhecida[$campoPerfil] ?? '')) !== ''
                    || trim((string) ($novos[$campoPerfil] ?? '')) !== '') {
                    continue;
                }

                $valor = trim((string) ($bloco[$chaveBloco] ?? ''));

                if ($valor === '') {
                    continue;
                }

                // A origem escreve a data em `d/m/Y`; `DataInformada` é o parse canônico e já
                // recusa data inexistente e fora da janela civil — dado podre aqui viraria `608`
                // FATURADO na próxima fonte que o reusasse.
                if ($campoPerfil === 'birthdate') {
                    $valor = (string) DataInformada::normalizar($valor);

                    if ($valor === '') {
                        continue;
                    }
                }

                $novos[$campoPerfil] = $valor;
            }
        }

        if ($novos !== []) {
            $this->identidadesPf->lembrarIdentidade($documento, $novos);
        }
    }
}
