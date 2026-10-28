<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\SaldoService;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Cobra antes de liberar uma varredura paga.
 *
 * **Duas unidades diferentes convivem aqui, de propósito:**
 *  - `cobrarProcesso` cobra **por varredura** (R$ 0,60, desde 2026-08-18): a unidade vendida é a
 *    leitura de um processo conhecido, e é assim que o mercado precifica.
 *  - Novas vigilâncias cobram o preço avulso do tribunal a CADA verificação, sem mês pré-pago.
 *  - Contratos anteriores de `cobrarVigilancia` conservam a cobrança **mensal** por CADÊNCIA (R$ 7 diário,
 *    R$ 3 a cada 3 dias, R$ 2 semanal, R$ 1 mensal — reprecificado em 2026-08-18): ali o cliente
 *    compra a promessa de varrer o universo atrás de processo que ainda não existe, então a
 *    unidade cobrada é o mês, mas o ritmo que ele escolheu é o que define o preço.
 *
 * 🔴 **A vigilância NÃO leva desconto de plano.** A margem é de ~R$ 1,00/mês por assinatura e os
 * 25% do tier de topo a tornariam negativa (R$ 5,25 contra custo de R$ 6,00). Mesma exceção da
 * fonte de repasse — ver `EntitlementService::descontoPercentual` e o cabeçalho de
 * `config/monitoramento_processos.php`. O monitoramento de PROCESSO (desde 2026-08-22) NÃO
 * desconta mais — migrou para preço FIXO por plano (`EntitlementService::precoVarreduraProcesso`).
 *
 * `cobrado_ate` governa a vigilância e, desde 2026-10-08, o mês pago do processo no plano de
 * mensalidade (Gratuito). No processo, quem reserva a VARREDURA continua sendo
 * `proxima_varredura_em`: gravá-la no futuro ANTES de debitar é o que mantém job × scheduler
 * idempotentes — o concorrente encontra a reserva e devolve `AGENDADA` em vez de cobrar de novo.
 * No plano por verificação, `processos.cobrado_ate` não é lida nem escrita.
 *
 * Cobertura é conferida sem chamada externa, pelo gate da fonte. Enquanto o tribunal estiver fora
 * do ar nada é cobrado — a tentativa que não consulta não gera débito, o que substitui a devolução
 * de dias que o modelo mensal precisava fazer à mão.
 *
 * ⚠️ **O `deduct()` roda FORA da transação, depois da reserva.** `SaldoService::deduct` dispara
 * efeitos que assumem estar depois do commit — dispatch do auto top-up, alerta na Central e o
 * marcador de cache `saldo_baixo:{user}:{degrau}` (7 dias). Cache não faz rollback: com o débito
 * dentro de uma transação externa, um erro posterior desfazia o débito e o alerta, mas o marcador
 * ficava — e o usuário perdia o aviso de saldo baixo por uma semana. Todo o resto do produto
 * (clearance, expansão de páginas, retry) também chama `deduct` fora de transação.
 *
 * A idempotência não depende do débito estar sob lock: quem reserva grava a data no futuro antes
 * de debitar, então o concorrente vê a reserva e vai embora. Se o débito falhar, a reserva é
 * desfeita. O único desfecho de uma queda entre reserva e débito é uma varredura de graça — a
 * favor do cliente, e preferível a cobrar duas vezes.
 */
class CobrancaMonitoramento
{
    public const COBRADO = 'cobrado';

    /** Ciclo legado vigente ou combinação incluída no plano. */
    public const VIGENTE = 'vigente';

    /**
     * A varredura deste processo já está reservada por outro executor (ou ainda não venceu).
     *
     * Diferente de `VIGENTE`: ali havia um mês pago e consultar de novo era grátis, então o
     * chamador seguia em frente. Aqui NINGUÉM deve consultar — quem detém a reserva é quem pagou,
     * e é ele que vai chamar o tribunal.
     */
    public const AGENDADA = 'agendada';

    public const SEM_SALDO = 'sem_saldo';

    public const SEM_COBERTURA = 'sem_cobertura';

    /**
     * Documento da parte com dígito verificador que não fecha. Estado SEPARADO de
     * `SEM_COBERTURA` porque não volta sozinho: cobertura reabre por env, DV só reabre quando
     * alguém corrige o cadastro.
     */
    public const SEM_DOCUMENTO = 'sem_documento';

    public const INATIVO = 'inativo';

    public function __construct(
        private SaldoService $saldo,
        private PrecoMonitoramento $precos,
        private TribunalRouter $router,
    ) {}

    /**
     * Cobra UMA varredura deste processo e a reserva para quem chamou.
     *
     * Devolve `COBRADO` (pode consultar), ou um dos motivos para não consultar: `AGENDADA`,
     * `SEM_SALDO`, `SEM_COBERTURA`, `INATIVO`. **Só `COBRADO` autoriza chamar o tribunal** — no
     * modelo mensal `VIGENTE` também autorizava, porque a consulta já estava paga; aqui não existe
     * consulta paga adiantada.
     *
     * A exceção é o PRÉ-PAGO do lote colado (`processos.prepago_valor`): a verificação já foi
     * debitada na confirmação, e esta chamada a consome — `COBRADO` sem novo débito, uma vez só, sob
     * o mesmo lock. Por isso qualquer executor pode ler o processo pré-pago e nenhum cobra duas vezes.
     */
    public function cobrarProcesso(Processo $processo): string
    {
        // Fase 1 — decidir e RESERVAR a varredura sob lock.
        $decisao = DB::transaction(function () use ($processo): array {
            $atual = Processo::query()
                ->with('user')
                ->lockForUpdate()
                ->find($processo->id);

            if (! $atual instanceof Processo || ! $atual->monitorado) {
                return ['estado' => self::INATIVO];
            }

            if (! $this->router->cobre($atual->numero_cnj, $atual->grau)) {
                $atual->update([
                    'monitoramento_pausado_motivo' => 'cobertura',
                    'proxima_varredura_em' => now()->addDay(),
                ]);

                return ['estado' => self::SEM_COBERTURA];
            }

            // Verificação PRÉ-PAGA (lote colado de CNJ, 2026-10-21): a confirmação já debitou e
            // gravou o valor na linha. Quem chega primeiro (o job do lote, o scheduler ou o
            // `VarrerProcessosJob`) usa o que foi pago: zera sob este lock, reserva e lê sem debitar.
            // Vem ANTES do teste da reserva porque a própria confirmação deixou a reserva de 15 min
            // gravada — sem esta ordem o job do lote, que é quem deveria ler, receberia `AGENDADA`.
            // Fica DEPOIS de INATIVO e SEM_COBERTURA: desligado é devolvido por quem guardou o
            // pré-pago (`VarrerLoteMonitoradoJob`), e tribunal fora do ar conserva o pago para
            // quando a cobertura voltar.
            if ($atual->prepago_valor !== null) {
                $valor = (float) $atual->prepago_valor;
                $mensal = (bool) $atual->prepago_mensalidade;
                $atual->prepago_valor = null;
                $atual->prepago_mensalidade = null;
                $atual->monitoramento_pausado_motivo = null;
                $atual->proxima_varredura_em = now()->addMinutes(15);
                $atual->save();

                return ['estado' => 'prepago', 'processo' => $atual, 'valor' => $valor, 'mensal' => $mensal];
            }

            // Data no futuro = ou a varredura ainda não venceu, ou outro executor acabou de
            // reservá-la. Nos dois casos este chamador não paga e não consulta.
            if ($atual->proxima_varredura_em?->isFuture()) {
                return ['estado' => self::AGENDADA];
            }

            $user = $atual->user;

            if (! $user instanceof User) {
                return ['estado' => self::INATIVO];
            }

            // Reserva ANTES do débito: é ela que mantém job × scheduler idempotentes, e é o que
            // permite o `deduct()` acontecer fora desta transação (ver docblock da classe).
            //
            // 15 minutos é o teto de quanto uma varredura demora entre a cobrança e o
            // `agendarProxima`, que sobrescreve isto com a frequência real. Prazo curto demais
            // devolveria o processo ao scheduler no meio da consulta — e aí sim seriam duas
            // chamadas pagas pelo mesmo dado.
            $atual->monitoramento_pausado_motivo = null;
            $atual->proxima_varredura_em = now()->addMinutes(15);
            $atual->save();

            return ['estado' => 'reservado', 'processo' => $atual, 'user' => $user];
        });

        if ($decisao['estado'] === 'prepago') {
            // A trilha anota AGORA, logo antes da leitura: a anotação da confirmação expira em 60
            // min e o job do lote pode esperar mais que isso na fila.
            $atual = $decisao['processo'];
            RegistroExecucaoMonitoramento::anotarCobranca(
                RegistroExecucaoMonitoramento::TIPO_PROCESSO,
                $atual->id,
                $decisao['valor'],
                $atual->user instanceof User
                    ? $this->baseDaCobranca($atual->user, $atual, $decisao['valor'], $decisao['mensal'])
                    : RegistroExecucaoMonitoramento::COBRANCA_VERIFICACAO,
            );

            return self::COBRADO;
        }

        if ($decisao['estado'] !== 'reservado') {
            return $decisao['estado'];
        }

        /** @var Processo $atual */
        $atual = $decisao['processo'];
        /** @var User $user */
        $user = $decisao['user'];

        // Preço por plano E POR FONTE (2026-09-02). O `router` já resolveu a cobertura acima, então
        // a fonte que será consultada é conhecida aqui — e ela decide o preço: tribunal que lemos
        // com robô próprio custa R$ 0,00 do nosso caixa e tem escada própria (grátis no Corporativo);
        // tribunal via InfoSimples custa R$ 0,20 por chamada e segue no preço fixo do plano.
        // Cobrar o mesmo pelos dois é cobrar do cliente um custo que não existe.
        // O PROCESSO vai junto: a franquia é decidida por processo (os N mais antigos são os
        // inclusos), não pela conta inteira — ver `PrecoMonitoramento::dentroDaFranquia()`.
        //
        // Plano de MENSALIDADE (Gratuito, 2026-10-08): o mês inteiro na varredura que abre o
        // período, R$ 0 nas seguintes até `cobrado_ate` — `precoMonitoramentoDe()`.
        $mensal = $this->precos->mensalidadeProcessoDe($user);
        $valor = $this->precos->precoMonitoramentoDe(
            $user,
            $this->precos->chaveFonteDe($atual->numero_cnj, $atual->grau),
            $atual,
        );

        if (! $this->saldo->deduct(
            $user,
            $valor,
            'monitoramento_processo',
            $mensal !== null
                ? "Monitoramento do processo {$atual->numero_formatado} por 30 dias"
                : "Verificação do processo {$atual->numero_formatado}",
            $atual,
        )) {
            // Desfaz a reserva: varredura que ninguém pagou não pode seguir liberada. Volta em um
            // dia, quando o saldo pode ter sido recarregado — é o mesmo intervalo da pausa por
            // saldo do resto do produto.
            $atual->update([
                'monitoramento_pausado_motivo' => 'saldo',
                'proxima_varredura_em' => now()->addDay(),
            ]);

            return self::SEM_SALDO;
        }

        // O mês pago abre o período; as varreduras até `cobrado_ate` saem a R$ 0.
        if ($mensal !== null && $valor > 0) {
            $atual->update(['cobrado_ate' => now()->addDays(PrecoMonitoramento::DIAS_DO_MES)]);
        }

        // A trilha admin mostra o valor e o MOTIVO de cada verificação; R$ 0 não deixa linha no ledger.
        RegistroExecucaoMonitoramento::anotarCobranca(RegistroExecucaoMonitoramento::TIPO_PROCESSO, $atual->id, $valor,
            $this->baseDaCobranca($user, $atual, $valor, $mensal !== null));

        return self::COBRADO;
    }

    /**
     * O MOTIVO de uma verificação ter custado o que custou, para a trilha (`cobranca`). Um lugar só
     * porque três caminhos anotam: a cobrança normal, o consumo do pré-pago e a devolução do
     * pré-pago que nunca foi lido (`VarrerLoteMonitoradoJob`). A franquia só é consultada no R$ 0
     * fora da mensalidade, como antes.
     */
    public function baseDaCobranca(User $user, Processo $processo, float $valor, bool $mensalidade): string
    {
        return match (true) {
            $mensalidade => $valor > 0 ? RegistroExecucaoMonitoramento::COBRANCA_MENSALIDADE : RegistroExecucaoMonitoramento::COBRANCA_MENSALIDADE_VIGENTE,
            $valor > 0 => RegistroExecucaoMonitoramento::COBRANCA_VERIFICACAO,
            $this->precos->dentroDaFranquia($user, $processo) => RegistroExecucaoMonitoramento::COBRANCA_FRANQUIA,
            default => RegistroExecucaoMonitoramento::COBRANCA_SEM_CUSTO,
        };
    }

    /**
     * @param  bool  $reservarVarredura  afasta o scheduler enquanto o job imediato consulta
     */
    public function cobrarVigilancia(VigilanciaParte $vigilancia, bool $reservarVarredura = false): string
    {
        $decisao = DB::transaction(function () use ($vigilancia, $reservarVarredura): array {
            $atual = VigilanciaParte::query()
                ->with(['user', 'participante', 'cliente'])
                ->lockForUpdate()
                ->find($vigilancia->id);

            if (! $atual instanceof VigilanciaParte || $atual->status !== VigilanciaParte::STATUS_ATIVA) {
                return ['estado' => self::INATIVO];
            }

            if (! (str_starts_with($atual->tribunal, 'TRT')
                ? app(VigilanciaPartes::class)->cobreDestinoPorDocumento($atual->tribunal, $atual->grau)
                : $this->router->cobreDestinoPorDocumento($atual->tribunal, $atual->grau))) {
                $atual->update([
                    'pausada_motivo' => 'cobertura',
                    'proxima_varredura_em' => now()->addDay(),
                ]);

                return ['estado' => self::SEM_COBERTURA];
            }

            if (str_starts_with($atual->tribunal, 'TRT')) {
                try {
                    app(VigilanciaPartes::class)->validarParteDestino($atual->user, [
                        'tipo' => $atual->participante_id ? 'participante' : 'cliente',
                        'id' => $atual->participante_id ?? $atual->cliente_id,
                    ], $atual->tribunal, $atual->grau);
                } catch (\RuntimeException) {
                    $atual->update(['pausada_motivo' => 'cobertura', 'proxima_varredura_em' => now()->addDay()]);

                    return ['estado' => self::SEM_COBERTURA];
                }
            }

            // O par do guard de `VigilanciaPartes::varrerUma()`, e ele precisa estar AQUI e não
            // só lá: `liberarVigilancia()` zera o `pausada_motivo` nos dois desfechos de cobrança,
            // então sem este gate a mensalidade devolveria à varredura, todo mês, uma vigilância
            // que a origem só sabe recusar — e ainda cobraria o cliente por ela.
            $documento = $atual->documento();

            if ($documento !== null && ! Documento::valido($documento)) {
                $atual->update(['pausada_motivo' => 'documento']);

                return ['estado' => self::SEM_DOCUMENTO];
            }

            // No contrato por uso, job e scheduler disputam a mesma reserva. A cobrança de
            // uma leitura não abre um mês grátis, nem autoriza repetir a mesma leitura.
            if ($atual->cobranca_por_verificacao && $atual->proxima_varredura_em?->isFuture()) {
                return ['estado' => self::AGENDADA];
            }

            if ($atual->inclusa_plano) {
                if (! app(FranquiaPartes::class)->vigente($atual)) {
                    $atual->update(['pausada_motivo' => 'cota_plano', 'proxima_varredura_em' => null]);

                    return ['estado' => self::INATIVO];
                }
                $this->liberarVigilancia($atual, $reservarVarredura || $atual->cobranca_por_verificacao);

                return ['estado' => self::VIGENTE, 'base' => RegistroExecucaoMonitoramento::COBRANCA_COTA_PLANO];
            }

            if ($atual->cobranca_por_verificacao) {
                if (! $atual->user instanceof User) {
                    return ['estado' => self::INATIVO];
                }
                // Uma execução TJSP paginada pode continuar em outro job sem nova cobrança.
                $continuacao = VigilanciaTjmt::pendente($atual) || ($atual->tribunal === '8.26'
                    && config('monitoramento_processos.vigilancia_parte.tjsp.habilitado', false)
                    && \Illuminate\Support\Facades\Schema::hasTable('vigilancia_execucoes')
                    && \App\Models\VigilanciaExecucao::where('vigilancia_id', $atual->id)
                        ->where('documento', $documento)
                        ->where('iniciada_em', '>=', $atual->inicio_vigilancia_em ?? $atual->created_at)
                        ->whereNull('finalizada_em')->whereRaw("not jsonb_exists(acervos, 'somente_indice')")->exists());
                $valor = $continuacao ? 0.0 : app(VigilanciaPartes::class)->precoPorVerificacao(
                    $atual->user, $atual->tribunal, $atual->grau, $documento,
                );
                $this->liberarVigilancia($atual, true);

                return ['estado' => 'reservado', 'vigilancia' => $atual, 'user' => $atual->user,
                    'por_verificacao' => true, 'valor' => $valor, 'continuacao' => $continuacao];
            }

            if ($atual->cobrado_ate?->isFuture()) {
                $this->liberarVigilancia($atual, $reservarVarredura);

                return ['estado' => self::VIGENTE, 'base' => RegistroExecucaoMonitoramento::COBRANCA_MENSALIDADE_VIGENTE];
            }

            $user = $atual->user;

            if (! $user instanceof User) {
                return ['estado' => self::INATIVO];
            }

            $anterior = $atual->cobrado_ate;
            $atual->cobrado_ate = now()->addMonth();
            $this->liberarVigilancia($atual, $reservarVarredura);

            return ['estado' => 'reservado', 'vigilancia' => $atual, 'user' => $user, 'anterior' => $anterior];
        });

        if ($decisao['estado'] === self::VIGENTE) {
            RegistroExecucaoMonitoramento::anotarCobranca(RegistroExecucaoMonitoramento::TIPO_PARTE, $vigilancia->id, 0.0, $decisao['base'], sobrescrever: false);
        }

        if ($decisao['estado'] !== 'reservado') {
            return $decisao['estado'];
        }

        /** @var VigilanciaParte $atual */
        $atual = $decisao['vigilancia'];
        $valor = $decisao['valor'] ?? \App\Support\Consultas\ConsumoPlano::valor($decisao['user'], (float) $atual->preco_mensal);

        // `preco_mensal` é cravado na compra (`VigilanciaPartes::assinarUma`) e debitado LIMPO:
        // sem desconto de plano, porque a margem aqui é de ~R$ 1,00 e o desconto do tier de topo a
        // viraria prejuízo. Trocar de cadência (`alterarCadencia`) reescreve o valor da linha; o
        // ciclo já pago não é refeito.
        if (! $this->saldo->deduct(
            $decisao['user'],
            $valor,
            'vigilancia_parte',
            ($decisao['por_verificacao'] ?? false)
                ? 'Verificação de '.$atual->nomeDaParte().' · '.$atual->tribunal.' · '.$atual->grau.'º grau'
                : 'Vigilância de '.$atual->nomeDaParte(),
            $atual,
        )) {
            $atual->update([
                ...(($decisao['por_verificacao'] ?? false) ? [] : ['cobrado_ate' => $decisao['anterior']]),
                'pausada_motivo' => 'saldo',
                'proxima_varredura_em' => null,
            ]);

            return self::SEM_SALDO;
        }

        RegistroExecucaoMonitoramento::anotarCobranca(RegistroExecucaoMonitoramento::TIPO_PARTE, $atual->id, $valor, match (true) {
            ! ($decisao['por_verificacao'] ?? false) => RegistroExecucaoMonitoramento::COBRANCA_MENSALIDADE,
            $decisao['continuacao'] ?? false => RegistroExecucaoMonitoramento::COBRANCA_CONTINUACAO,
            default => RegistroExecucaoMonitoramento::COBRANCA_VERIFICACAO,
        });

        return self::COBRADO;
    }

    private function liberarVigilancia(VigilanciaParte $vigilancia, bool $reservarVarredura): void
    {
        $vigilancia->pausada_motivo = null;
        $vigilancia->proxima_varredura_em = $reservarVarredura
            ? now()->addMinutes(15)
            : ($vigilancia->proxima_varredura_em ?? now());
        $vigilancia->save();
    }
}
