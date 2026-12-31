<?php

namespace App\Services\Rpa;

use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * O consumo da Pesquisa Prévia pelo Laravel, em DOIS passos separados por decisão de dinheiro.
 *
 * 🔴 Por que dois passos e não um: `criar` é grátis e `pagar` debita sem estorno. Numa chamada só,
 * um erro no pagamento leva junto os ids do pedido que ficou no portal — foi assim que dois pedidos
 * (R$ 15,24) saíram do saldo em 2026-08-19 sem nada do nosso lado saber que existiam. Criando
 * primeiro e gravando, o pior caso vira um pendente que a varredura resolve ou deixa vencer.
 *
 * A regra que este serviço protege: **o cliente só é cobrado depois do parse do resultado**, nunca
 * no pedido. A origem já mostrou tirar dinheiro e não entregar.
 */
class PesquisaPreviaService
{
    /**
     * Chamada que não voltou (timeout, container inalcançável, pendura da origem): não se sabe o que
     * o robô fez. No `pagar`, o dinheiro pode ter saído — diferente de recusa (`SALDO`,
     * `FORMA_INESPERADA` com saldo intacto), que prova que NÃO pagou. No resultado, o robô pode
     * seguir baixando.
     */
    private const SEM_RESPOSTA = ['TIMEOUT', 'RPA_INALCANCAVEL', 'RESPOSTA_ILEGIVEL'];

    public function __construct(
        private RpaClient $rpa,
        private RpaDisponibilidade $disponibilidade,
        private SaldoOnr $saldo,
        private ReconciliacaoPesquisaPrevia $reconciliacao,
    ) {}

    /**
     * Passo 0 — ACEITA o pedido e devolve na hora. Nada acontece no portal aqui.
     *
     * 🔴 Este é o ponto da arquitetura que o Felipe cravou: **sempre uma fila entre o Laravel e o
     * RPA**. A sessão do portal é única por conta; dois pedidos em paralelo se atropelam no meio de
     * um ato PAGO. Enfileirando, o worker do motor devolve em milissegundos e a conta do ONR
     * executa um pedido por vez — e é assim que 1 pedido ou 300 têm o mesmo desenho.
     *
     * A idempotência mora aqui: pedido repetido devolve a MESMA linha em vez de um segundo
     * emolumento. Retry de worker e clique duplo colidem numa UNIQUE, não no saldo.
     */
    public function enfileirar(
        User $user,
        PesquisaPreviaConsulta $consulta,
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
        ?int $consultaLoteId = null,
    ): PesquisaPreviaPedido {
        $documento = Documento::normalizar($consulta->cpfCnpj) ?? '';
        $chave = PesquisaPreviaPedido::chaveIdempotencia($user->id, $documento, $consulta->uf, $referenciaTipo, $referenciaId);

        // 🔴 Reaproveita só pedido EM ANDAMENTO — é contra clique duplo e retry que a trava existe.
        // Até 2026-10-08 devolvia o pedido antigo em qualquer estado, para sempre: o pedido 18 (falha
        // por conta sem saldo) fazia toda nova consulta do Marvin para o mesmo CNPJ falhar e estornar.
        // Falha, ou resultado mais velho que a janela → a consulta nova é pedido novo, com resultado
        // atual; a chave ganha sufixo porque `idempotency_key` é UNIQUE.
        // Divergente sempre volta (dinheiro fora sem serviço é caso de chamado, nunca de pagar outro);
        // resultado recente também, por `rpa.onr.reuso_resultado_horas`.
        $existente = PesquisaPreviaPedido::query()
            ->where(fn ($q) => $q->where('idempotency_key', $chave)->orWhere('idempotency_key', 'like', $chave.':%'))
            ->where(fn ($q) => $q
                ->whereIn('estado', [
                    PesquisaPreviaPedido::ENFILEIRADO, PesquisaPreviaPedido::CRIADO,
                    PesquisaPreviaPedido::PAGO, PesquisaPreviaPedido::DIVERGENTE,
                ])
                ->orWhere(fn ($q) => $q
                    ->whereIn('estado', [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO])
                    ->where('updated_at', '>=', now()->subHours((int) config('rpa.onr.reuso_resultado_horas', 24)))))
            ->latest('id')
            ->first();
        if ($existente !== null) {
            return $existente;
        }

        if (PesquisaPreviaPedido::where('idempotency_key', $chave)->exists()) {
            $chave .= ':'.strtolower((string) \Illuminate\Support\Str::ulid());
        }

        $pedido = $this->novaLinha($user, $consulta, $referenciaTipo, $referenciaId, [
            'estado' => PesquisaPreviaPedido::ENFILEIRADO,
            'idempotency_key' => $chave,
            'conta' => $this->conta(),
            'valor_orcado' => $this->emolumento($consulta->uf),
            'enfileirado_em' => now(),
            'consulta_lote_id' => $consultaLoteId,
        ]);

        ProcessarPesquisaPreviaRpaJob::dispatch($pedido->id)->onQueue($pedido->fila());

        return $pedido;
    }

    /**
     * O pedido pode SAIR agora? Responde antes de qualquer efeito, e diz por que não.
     *
     * Ordem deliberada: disjuntor primeiro (origem fora não é problema de saldo), saldo depois. O
     * saldo considera o que já está prometido a outros pedidos — dez pedidos lendo o mesmo "R$ 99"
     * é como se estoura um caixa pré-pago.
     *
     * @return array{pode: bool, motivo: ?string, codigo: ?string}
     */
    public function podeProtocolar(PesquisaPreviaPedido $pedido): array
    {
        if (! config('rpa.onr.permitir_protocolo', false)) {
            return ['pode' => false, 'codigo' => 'TRAVA_FECHADA', 'motivo' => 'A trava de protocolo está fechada.'];
        }

        if (! $this->disponibilidade->disponivel()) {
            return [
                'pode' => false, 'codigo' => 'FONTE_EM_MANUTENCAO',
                'motivo' => 'Portal do ONR indisponível; nova tentativa em '.$this->disponibilidade->esperaSegundos().'s.',
            ];
        }

        $valor = (float) ($pedido->valor_orcado ?? 0);
        $disponivel = $this->saldo->disponivel($pedido->conta, $pedido);

        // Saldo que não deu para LER (sessão do ONR caída, portal fora) não é falta de crédito: até
        // 13/12/2026 virava SEM_SALDO e disparava "recarregue o ONR" com R$ 255 na conta e a sessão morta.
        if ($disponivel === null) {
            return [
                'pode' => false, 'codigo' => 'SALDO_ILEGIVEL',
                'motivo' => 'Não foi possível ler o saldo do ONR (sessão caída ou portal fora do ar).',
            ];
        }
        if ($disponivel < $valor) {
            return [
                'pode' => false, 'codigo' => 'SEM_SALDO',
                'motivo' => 'Saldo pré-pago do ONR insuficiente para o emolumento deste pedido.',
            ];
        }

        // 🔴 A TRAVA ANTI-DUPLICATA CONTRA A ORIGEM, e ela vem por ÚLTIMO de propósito: é a única
        // pergunta que sai da nossa casa, e não vale gastar uma leitura no portal para um pedido
        // que a trava, o disjuntor ou o saldo já recusariam.
        //
        // A idempotência de `enfileirar()` é LOCAL e cobre o caso comum (clique duplo, retry de
        // worker). Ela não cobre o caro: nossa linha ter sumido, ou o pedido ter saído por outro
        // caminho. Chave que não existe no banco não bate com nada, e o protocolo sairia de novo —
        // pagando o emolumento uma segunda vez, sem estorno. É a regra que
        // `docs/produtos/busca-de-bens/estado-atual.md` §10 chama de "reconciliar antes de criar".
        //
        // O pedido em curso pode já estar na origem (fluxo `criar` → `pagar`): o protocolo dele não
        // conta contra si mesmo.
        $duplicata = $this->reconciliacao->duplicataNaOrigem(
            (string) $pedido->documento,
            (string) $pedido->uf,
            (int) config('rpa.onr.janela_duplicata_dias', 5),
        );

        if ($duplicata !== null && ($duplicata['protocolo'] ?? null) !== $pedido->protocolo) {
            return [
                'pode' => false, 'codigo' => 'DUPLICATA_NA_ORIGEM',
                'motivo' => 'Já existe pedido para este documento no portal do ONR '
                    .'(protocolo '.($duplicata['protocolo'] ?? '-').', '.($duplicata['status'] ?? 'em aberto')
                    .'). Protocolar de novo pagaria o emolumento outra vez, e ele não estorna.',
            ];
        }

        return ['pode' => true, 'codigo' => null, 'motivo' => null];
    }

    /**
     * Retira da fila o pedido cujo cliente vai ser devolvido. Só sai quem não tocou o portal, e a
     * condição vai no próprio UPDATE: entre ler e gravar, o job pode ter protocolado.
     *
     * 🔴 Pedido de relatório (`consulta_lote`) fica: o relatório espera por ele além do lote e devolve
     * por `RelatorioPedidoService::estornarUf`.
     */
    public function desistir(PesquisaPreviaPedido $pedido): bool
    {
        return PesquisaPreviaPedido::whereKey($pedido->id)
            ->where('estado', PesquisaPreviaPedido::ENFILEIRADO)
            ->whereNull('protocolo')
            ->whereRaw("coalesce(referencia_tipo, '') <> 'consulta_lote'")
            ->update([
                'estado' => PesquisaPreviaPedido::FALHA,
                'erro' => json_encode([
                    'codigo' => 'DESISTENCIA',
                    'mensagem' => 'O tempo de espera acabou sem pedido no portal; o valor voltou ao cliente.',
                    'anterior' => $pedido->erro,
                ]),
            ]) === 1;
    }

    /**
     * Encerra como FALHA o pedido que não pode sair, sem ter tocado o portal. A condição vai no
     * próprio UPDATE, como em `desistir()`: entre ler e gravar, ninguém pode ter protocolado.
     */
    public function encerrar(PesquisaPreviaPedido $pedido, string $codigo, string $motivo): bool
    {
        return PesquisaPreviaPedido::whereKey($pedido->id)
            ->where('estado', PesquisaPreviaPedido::ENFILEIRADO)
            ->whereNull('protocolo')
            ->update([
                'estado' => PesquisaPreviaPedido::FALHA,
                'erro' => json_encode(['codigo' => $codigo, 'mensagem' => $motivo]),
            ]) === 1;
    }

    /**
     * Grava o que o robô criou no portal. Se o cliente foi devolvido enquanto ele criava, guarda os
     * números e mantém a falha: criar é grátis, pagar não.
     *
     * @param  array<string, mixed>  $dados
     */
    private function gravarCriacao(PesquisaPreviaPedido $pedido, array $dados): PesquisaPreviaPedido
    {
        DB::transaction(function () use ($pedido, $dados) {
            $linha = PesquisaPreviaPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if ($linha->estado === PesquisaPreviaPedido::FALHA) {
                unset($dados['estado'], $dados['erro']);
                Log::warning('Pesquisa Prévia criada no portal depois da devolução: não será paga', [
                    'pedido' => $linha->id, 'protocolo' => $dados['protocolo'] ?? null,
                ]);
            }
            $linha->update($dados);
        });

        return $pedido->refresh();
    }

    /** Emolumento medido da UF (o custo, não o preço de venda). */
    public function emolumento(string $uf): ?float
    {
        $valor = (float) (config('rpa.onr.cobertura_por_uf.'.strtoupper($uf).'.valor') ?? 0);

        return $valor > 0 ? $valor : null;
    }

    /** Conta do ONR que vai protocolar. Uma hoje; o campo existe para somar contas sem migração. */
    public function conta(): string
    {
        return (string) config('rpa.onr.conta', 'principal');
    }

    /**
     * Passo 1 — cria no portal e grava. NÃO gasta.
     *
     * A linha nasce mesmo quando a criação falha? Não: sem `protocolo` não há nada no portal para
     * reconciliar, e uma linha vazia só polui a varredura. O erro sobe para quem chamou.
     */
    public function criar(
        User $user,
        PesquisaPreviaConsulta $consulta,
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
    ): PesquisaPreviaPedido {
        $r = $this->rpa->criarPedido($consulta);

        if (EstadoLeitura::de($r['estado'] ?? 'FALHA') === EstadoLeitura::FALHA) {
            // 🔴 Se o portal criou o pedido e quebrou depois (na cobrança), o container manda os ids
            // no contexto. Gravar é obrigatório: é um pendente REAL no portal.
            $ctx = (array) ($r['contexto'] ?? []);
            if (($ctx['protocolo'] ?? null) !== null) {
                $this->novaLinha($user, $consulta, $referenciaTipo, $referenciaId, [
                    'protocolo' => $ctx['protocolo'],
                    'pesquisa_slug' => $ctx['slug'] ?? null,
                    'erro' => ['codigo' => $r['codigo'] ?? null, 'mensagem' => $r['mensagem'] ?? null],
                ]);
            }

            throw new \RuntimeException('Pesquisa Prévia não pôde ser criada: '.($r['mensagem'] ?? 'erro desconhecido'));
        }

        return $this->novaLinha($user, $consulta, $referenciaTipo, $referenciaId, [
            'protocolo' => $r['protocolo'] ?? null,
            'pesquisa_slug' => $r['slug'] ?? null,
            'cobranca_uuid' => $r['cobrancaId'] ?? null,
            'valor_orcado' => $r['total'] ?? null,
            'saldo_antes' => $r['saldo'] ?? null,
        ]);
    }

    /**
     * Passo 1 — cria no portal a partir de uma linha JÁ enfileirada. Grátis.
     *
     * Recebe o pedido em vez do DTO porque a linha é a memória: ela guarda alvo, UF e conta, e é
     * ela que o job reencontra depois de qualquer queda. Falhou? O erro fica gravado nela — e se o
     * portal chegou a criar (erro só na cobrança), o protocolo é gravado do mesmo jeito: pendente
     * conhecido se resolve, pendente invisível vira dinheiro perdido.
     */
    public function protocolar(PesquisaPreviaPedido $pedido): PesquisaPreviaPedido
    {
        $consulta = new PesquisaPreviaConsulta(
            cpfCnpj: (string) $pedido->documento,
            uf: (string) $pedido->uf,
            nomePessoa: $pedido->nome,
            finalidade: (int) $pedido->finalidade,
        );

        $r = $this->rpa->paraContaOnr($pedido->conta)->criarPedido($consulta);

        if (EstadoLeitura::de($r['estado'] ?? 'FALHA') === EstadoLeitura::FALHA) {
            $ctx = (array) ($r['contexto'] ?? []);

            return $this->gravarCriacao($pedido, [
                'protocolo' => $ctx['protocolo'] ?? $pedido->protocolo,
                'pesquisa_slug' => $ctx['slug'] ?? $pedido->pesquisa_slug,
                'estado' => ($ctx['protocolo'] ?? null) !== null ? PesquisaPreviaPedido::CRIADO : $pedido->estado,
                'erro' => ['codigo' => $r['codigo'] ?? null, 'mensagem' => $r['mensagem'] ?? null, 'contexto' => $ctx],
            ]);
        }

        return $this->gravarCriacao($pedido, [
            'estado' => PesquisaPreviaPedido::CRIADO,
            'protocolo' => $r['protocolo'] ?? null,
            'pesquisa_slug' => $r['slug'] ?? null,
            'cobranca_uuid' => $r['cobrancaId'] ?? null,
            'valor_orcado' => $r['total'] ?? $pedido->valor_orcado,
            'saldo_antes' => $r['saldo'] ?? $pedido->saldo_antes,
            'erro' => null,
        ]);
    }

    /**
     * Passo 2 — PAGA. Debita emolumento do nosso saldo pré-pago.
     *
     * 🔴 Nunca chame isto em retry automático. A prova de débito é a QUEDA DE SALDO, não o status
     * que o portal devolve: em 2026-08-19 um `422 "Falha ao atualizar saldo"` veio COM o débito
     * feito. Quando isso acontece a linha vira `divergente`, que é caso de chamado, não de repetir.
     */
    public function pagar(PesquisaPreviaPedido $pedido): PesquisaPreviaPedido
    {
        if ($pedido->estado !== PesquisaPreviaPedido::CRIADO) {
            throw new \RuntimeException("Pedido {$pedido->protocolo} não está pendente (estado: {$pedido->estado}).");
        }

        if (! config('rpa.onr.permitir_protocolo', false)) {
            throw new \RuntimeException('Pagamento bloqueado: `rpa.onr.permitir_protocolo` está desligado.');
        }

        // Sem autorização da produção o robô recusa o pagamento — ver AutorizacaoAtoPago (20/10/2026).
        if (! app(AutorizacaoAtoPago::class)->autorizar('pnb-pagar', (string) $pedido->cobranca_uuid, $pedido->consulta_lote_id, (float) $pedido->valor_orcado)) {
            throw new \RuntimeException('Pagamento bloqueado: o pedido não tem autorização de um usuário.');
        }

        $r = $this->rpa->paraContaOnr($pedido->conta)->pagarPendente((string) $pedido->pesquisa_slug, (string) $pedido->cobranca_uuid);

        // Toda tentativa de pagamento pode ter mexido no saldo — inclusive as que falharam (medido).
        $this->saldo->esquecer();

        if (EstadoLeitura::de($r['estado'] ?? 'FALHA') === EstadoLeitura::FALHA) {
            $ctx = (array) ($r['contexto'] ?? []);
            $debitou = (bool) ($ctx['debitouMesmoComErro'] ?? false);

            // 🔴 Sem resposta não é recusa. Lote 889: o débito levou segundos e a chamada seguiu
            // esperando e baixando o resultado até o Laravel desistir; voltar para CRIADO convidava
            // o próximo run do job a pagar de novo. PAGO sem confirmação sai da trilha de pagamento,
            // e `buscarResultado`/`conferir` confirmam pelo status da origem.
            if (! $debitou && in_array($r['codigo'] ?? null, self::SEM_RESPOSTA, true)) {
                $pedido->update([
                    'estado' => PesquisaPreviaPedido::PAGO,
                    'erro' => [
                        'codigo' => PesquisaPreviaPedido::ERRO_PAGAMENTO_SEM_CONFIRMACAO,
                        'mensagem' => 'O robô não respondeu ao pagamento; confirmar pela origem antes de qualquer nova tentativa.',
                        'contexto' => ['codigo_original' => $r['codigo'] ?? null, 'mensagem_original' => $r['mensagem'] ?? null],
                    ],
                ]);

                Log::warning('Pesquisa Prévia: pagamento sem confirmação, tratado como pago', [
                    'pedido' => $pedido->id, 'protocolo' => $pedido->protocolo, 'codigo' => $r['codigo'] ?? null,
                ]);

                return $pedido->refresh();
            }

            $pedido->update([
                'estado' => $debitou ? PesquisaPreviaPedido::DIVERGENTE : PesquisaPreviaPedido::CRIADO,
                'saldo_antes' => $ctx['saldoAntes'] ?? $pedido->saldo_antes,
                'saldo_depois' => $ctx['saldoDepois'] ?? null,
                'erro' => ['codigo' => $r['codigo'] ?? null, 'mensagem' => $r['mensagem'] ?? null, 'contexto' => $ctx],
            ]);

            if ($debitou) {
                // O dinheiro saiu, com ou sem confirmação: no ledger vale a QUEDA DE SALDO, que é a
                // prova de débito desta tela inteira.
                $this->registrarEmolumento(
                    $pedido,
                    (float) ($ctx['saldoAntes'] ?? 0) - (float) ($ctx['saldoDepois'] ?? 0),
                );

                Log::error('Pesquisa Prévia: DINHEIRO FORA sem confirmação da origem', [
                    'protocolo' => $pedido->protocolo,
                    'cobranca' => $pedido->cobranca_uuid,
                    'saldo' => [$ctx['saldoAntes'] ?? null, $ctx['saldoDepois'] ?? null],
                ]);
            }

            return $pedido->refresh();
        }

        $pagamento = (array) ($r['pagamento'] ?? []);
        $pedido->update([
            // Saldo dos dois lados também no sucesso: é a prova de débito que não depende do status
            // que a origem devolveu — e é o que a reconciliação lê para nunca repagar.
            'saldo_antes' => $pagamento['saldoAntes'] ?? $pedido->saldo_antes,
            'saldo_depois' => $pagamento['saldoDepois'] ?? $pedido->saldo_depois,
            'estado' => $this->estadoPorStatus((string) ($r['status'] ?? '')),
            'status_pagamento' => $pagamento['status'] ?? null,
            'valor_pago' => $pagamento['valor'] ?? $pedido->valor_orcado,
            'status_pesquisa' => $r['status'] ?? null,
            'resultado' => $r['resultado'] ?? null,
            'pago_em' => now(),
            'respondido_em' => ($r['respondido'] ?? false) ? now() : null,
        ]);

        $this->registrarEmolumento($pedido, (float) ($pedido->valor_pago ?? 0));

        return $pedido->refresh();
    }

    /**
     * O emolumento no ledger (`provedor_custos`, provedor `ridigital`), no instante do débito.
     *
     * 🔴 Até 2026-09-25 só a matrícula registrava (`CertidaoPedidoService`): os R$ 24,52 dos
     * pedidos #12/#13 saíram do portal sem linha nenhuma, e o saldo derivado do admin ficou esse
     * valor acima do real — o alerta de caixa baixo dispararia tarde. Valor zero ou negativo é
     * desconhecido, e o `registrarEmolumento()` recusa com log. O lote vem do PEDIDO: este passo
     * roda no job da fila `rpa`, onde o ledger não tem contexto de lote nenhum.
     */
    private function registrarEmolumento(PesquisaPreviaPedido $pedido, float $valor): void
    {
        app(\App\Services\Provedores\RegistroCustoProvedor::class)->registrarEmolumento(
            \App\Services\Provedores\SaldoProvedorService::RIDIGITAL,
            'pesquisa_previa_bens',
            round($valor, 2),
            $pedido->consulta_lote_id,
        );
    }

    /**
     * Etapa 2 — busca o resultado de um pedido já pago. Grátis, e é o que o poll do motor chama.
     *
     * Separado do pagamento de propósito: o pedido responde em ~1 min, e prender o worker que pagou
     * até lá é o desenho que não escala. Quem paga registra; quem confere é outro passo.
     */
    public function buscarResultado(PesquisaPreviaPedido $pedido): PesquisaPreviaPedido
    {
        if ($pedido->pesquisa_slug === null) {
            return $pedido;
        }

        // 🔴 Um download por pedido. O robô não cancela o que o Laravel abandona: no lote 889 cada
        // desistência aos 180 s deixou um download de ~10 min na fila serial, e a entrega pediu 16
        // vezes em 1 h. A trava só sai quando o robô RESPONDE; sem resposta ela fica até o TTL,
        // que cobre o tempo que o robô ainda pode estar baixando.
        $trava = 'pesquisa-previa:resultado:'.$pedido->id;
        if (! Cache::add($trava, now()->toIso8601String(), (int) config('rpa.onr.resultado_timeout', 540) + 300)) {
            return $pedido;
        }

        $r = $this->rpa->paraContaOnr($pedido->conta)->resultadoPesquisa((string) $pedido->pesquisa_slug);

        // Só segura a trava quando QUEM desistiu foi o Laravel: aí o robô pode seguir baixando. Se
        // o robô respondeu — mesmo com erro da origem (`TIMEOUT` do PNB) —, ele não está fazendo nada.
        if (($r['codigo'] ?? null) !== 'RPA_INALCANCAVEL') {
            Cache::forget($trava);
        }

        if (EstadoLeitura::de($r['estado'] ?? 'FALHA') === EstadoLeitura::FALHA) {
            return $pedido;
        }

        $status = (string) ($r['status'] ?? '');
        $estado = $status !== '' ? $this->estadoPorStatus($status) : $pedido->estado;

        // 🔴 Pago com prova nunca volta a CRIADO. Logo depois do débito o PNB ainda mostra "Aguardando
        // pagamento" por alguns segundos (pedido 27, 2026-10-08, com `pagar` sem esperar): a tradução
        // devolvia o pedido ao estado que o sistema PAGA, e o acompanhamento parava. Só o pagamento
        // SEM confirmação pode voltar — ali a origem é quem prova que o dinheiro não saiu.
        $pagoComProva = $pedido->pago_em !== null || $pedido->status_pagamento === 'Efetivado';
        if ($estado === PesquisaPreviaPedido::CRIADO && $pagoComProva) {
            $estado = $pedido->estado;
        }

        $pedido->update([
            'status_pesquisa' => $status !== '' ? $status : $pedido->status_pesquisa,
            'estado' => $estado,
            'resultado' => $r['resultado'] ?? $pedido->resultado,
            'respondido_em' => str_contains(mb_strtolower($status), 'respondido') ? now() : $pedido->respondido_em,
            'conferido_em' => now(),
        ]);

        return $this->confirmarPagamentoAmbiguo($pedido->refresh());
    }

    /**
     * Reconciliação: conferir na ORIGEM o que a nossa linha diz.
     *
     * Ordem importa — a cobrança responde "o dinheiro saiu?" e a listagem responde "o serviço
     * existe?". Foram justamente essas duas perguntas que, respondidas em separado, mostraram um
     * pedido pago que não existia no PNB.
     */
    public function conferir(PesquisaPreviaPedido $pedido): PesquisaPreviaPedido
    {
        $mudancas = ['conferido_em' => now()];

        if ($pedido->cobranca_uuid !== null) {
            $cobranca = $this->rpa->paraContaOnr($pedido->conta)->cobranca((string) $pedido->cobranca_uuid);
            if (EstadoLeitura::de($cobranca['estado'] ?? 'FALHA') !== EstadoLeitura::FALHA) {
                $mudancas['status_pagamento'] = $cobranca['status'] ?? null;
            }
        }

        $lista = $this->rpa->paraContaOnr($pedido->conta)->listagem(['texto' => $pedido->protocolo]);
        $linha = collect((array) ($lista['pedidos'] ?? []))
            ->first(fn (array $x) => ($x['protocolo'] ?? null) === $pedido->protocolo);

        if ($linha === null) {
            // 🔴 Pago e ausente da origem = o caso `PB260800065219`. Marcar e parar: repetir seria
            // pagar de novo por um serviço que já foi cobrado.
            if ($pedido->debitou() || ($mudancas['status_pagamento'] ?? null) === 'Efetivado') {
                $mudancas['estado'] = PesquisaPreviaPedido::DIVERGENTE;
            }

            $pedido->update($mudancas);

            return $pedido->refresh();
        }

        $mudancas['status_pesquisa'] = $linha['status'] ?? null;
        $mudancas['estado'] = $this->estadoPorStatus((string) ($linha['status'] ?? ''));

        // 🔴 Segundo tipo de divergência, e o mais traiçoeiro: o pedido ESTÁ na origem, mas o saldo
        // caiu e a cobrança não está quitada. Foi o `PB260800065245` (422 "Falha ao atualizar
        // saldo" com débito). Sem esta regra a linha voltaria a parecer um pendente comum — e um
        // pendente comum é candidato a pagar de novo, que é pagar duas vezes pelo mesmo pedido.
        $quitada = ($mudancas['status_pagamento'] ?? $pedido->status_pagamento) === 'Efetivado';
        if ($pedido->debitou() && ! $quitada) {
            $mudancas['estado'] = PesquisaPreviaPedido::DIVERGENTE;
        }
        if (($linha['valor'] ?? null) !== null) {
            $mudancas['valor_pago'] = $linha['valor'];
        }

        $pedido->update($mudancas);

        return $this->confirmarPagamentoAmbiguo($pedido->refresh());
    }

    /**
     * Pagamento que ficou sem confirmação e a origem agora prova: status de pedido pago
     * (processando/respondido) ou cobrança `Efetivado`. Só então o emolumento entra no ledger — uma
     * vez, porque o marcador sai junto.
     */
    private function confirmarPagamentoAmbiguo(PesquisaPreviaPedido $pedido): PesquisaPreviaPedido
    {
        if (! $pedido->pagamentoSemConfirmacao()) {
            return $pedido;
        }

        $provado = $pedido->status_pagamento === 'Efetivado'
            || in_array($pedido->estado, [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO], true)
            || str_contains(mb_strtolower((string) $pedido->status_pesquisa), 'processando');

        if (! $provado) {
            return $pedido;
        }

        $pedido->update([
            'erro' => null,
            'valor_pago' => $pedido->valor_pago ?? $pedido->valor_orcado,
            'pago_em' => $pedido->pago_em ?? now(),
        ]);
        $this->registrarEmolumento($pedido, (float) ($pedido->valor_pago ?? 0));

        return $pedido->refresh();
    }

    /**
     * Status da origem → nosso estado. "Respondido" com `gerou_ocorrencia = false` é VAZIO e não
     * falha — ausência na base é resposta legítima, e tratá-la como erro é o defeito caro do
     * produto inteiro.
     */
    private function estadoPorStatus(string $status): string
    {
        return match (true) {
            str_contains(mb_strtolower($status), 'respondido') => PesquisaPreviaPedido::RESPONDIDO,
            str_contains(mb_strtolower($status), 'aguardando pagamento') => PesquisaPreviaPedido::CRIADO,
            str_contains(mb_strtolower($status), 'processando') => PesquisaPreviaPedido::PAGO,
            $status === '' => PesquisaPreviaPedido::PAGO,
            default => PesquisaPreviaPedido::PAGO,
        };
    }

    /** @param array<string, mixed> $extra */
    private function novaLinha(
        User $user,
        PesquisaPreviaConsulta $consulta,
        ?string $referenciaTipo,
        ?int $referenciaId,
        array $extra,
    ): PesquisaPreviaPedido {
        return PesquisaPreviaPedido::create([
            'user_id' => $user->id,
            'referencia_tipo' => $referenciaTipo,
            'referencia_id' => $referenciaId,
            'documento' => Documento::normalizar($consulta->cpfCnpj),
            'nome' => $consulta->nomePessoa,
            'uf' => strtoupper($consulta->uf),
            'finalidade' => $consulta->finalidade,
            'estado' => PesquisaPreviaPedido::CRIADO,
            ...$extra,
        ]);
    }
}
