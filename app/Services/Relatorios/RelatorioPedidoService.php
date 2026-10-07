<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;
use Illuminate\Support\Facades\DB;

/**
 * Quem pode pedir o relatório, quanto custa, e o débito ÚNICO dele.
 *
 * 🔴 O pedido é a compra. Os lotes de consulta que o job abre nascem a R$ 0, e o estorno por
 * fonte do `FecharLoteService` devolve zero — não houve débito no lote. A política de estorno do
 * relatório mora aqui (§5.3): total só quando a identificação falha; fonte que não respondeu sai
 * no PDF como "não respondeu", sem estorno parcial.
 *
 * Preço (§2): Essencial R$ 39 com 1 UF + R$ 9,90 por UF extra no Gratuito; planos pagos levam o
 * MESMO percentual das consultas avulsas (`margem_avulsa`), o Corporativo assinado paga o custo, e
 * ninguém paga abaixo do custo estimado das fontes.
 */
class RelatorioPedidoService
{
    public const TIPO_LANCAMENTO = 'relatorio';

    public const TIPO_ESTORNO = 'relatorio_refund';

    public function __construct(
        private SaldoService $saldo,
        private EntitlementService $entitlements,
        private ComposicaoEssencial $composicao,
        private AlvoRelatorio $alvos,
    ) {}

    /** O ator pode PEDIR? Hoje só admin (`relatorios.liberado_para`). */
    public static function liberadoPara(?User $ator): bool
    {
        if ($ator === null) {
            return false;
        }

        return config('relatorios.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin;
    }

    /**
     * @param  list<string>  $ufs
     * @return array{bruto: float, total: float, desconto_pct: float|null, custo_estimado: float, regra: string, ufs: int}
     */
    public function precificar(User $owner, string $tipoPessoa, array $ufs, ?string $ufBase = null): array
    {
        $ufs = $this->composicao->normalizarUfs($ufs);
        $qtd = max(1, count($ufs));
        $bruto = round((float) config('relatorios.precos.essencial', 39.00)
            + (float) config('relatorios.precos.uf_extra', 9.90) * ($qtd - 1), 2);

        $fontes = $this->composicao->todasDoPedido($tipoPessoa, $ufBase ?? ($ufs[0] ?? 'SP'), $ufs ?: [$ufBase ?? 'SP']);
        $custo = round(array_sum(array_map(fn (string $f) => (float) (CustoFonte::de($f) ?? 0.0), $fontes)), 2);

        $regra = 'tabela';
        $descontoPct = null;
        $total = $bruto;

        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $regra = 'custo';
            $total = $custo;
        } elseif (($margem = $this->entitlements->margemAvulsa($owner)) !== null) {
            if ($margem['tipo'] === 'desconto') {
                $regra = 'desconto';
                $descontoPct = (float) $margem['valor'];
                $total = $bruto * (1 - $descontoPct / 100);
            } elseif ($margem['tipo'] === 'pct') {
                $regra = 'custo_mais';
                $total = min($bruto, $custo * (1 + (float) $margem['valor'] / 100));
            }
        }

        return [
            'bruto' => $bruto,
            'total' => round(max($total, $custo), 2),
            'desconto_pct' => $descontoPct,
            'custo_estimado' => $custo,
            'regra' => $regra,
            'ufs' => $qtd,
        ];
    }

    /**
     * Abre o pedido, cobra uma vez e despacha.
     *
     * @param  array{documento: string, tipo_pessoa: string, nome?: ?string, ufs: list<string>, finalidade: string, uf_base?: ?string, municipio_base?: ?string}  $dados
     *
     * @throws \RuntimeException('saldo_insuficiente'|'falha_debito')
     */
    public function abrir(User $owner, User $ator, array $dados): RelatorioPedido
    {
        $documento = (string) $dados['documento'];
        $ufs = $this->composicao->normalizarUfs((array) ($dados['ufs'] ?? []));

        // 🔴 Guarda de ESTADO, não lock: o segundo clique pode chegar depois do primeiro terminar.
        // Pedido aberto do mesmo documento na conta = o mesmo pedido, sem segunda cobrança.
        $aberto = RelatorioPedido::where('user_id', $owner->id)
            ->where('documento', $documento)
            ->whereIn('status', RelatorioPedido::ABERTOS)
            ->latest('id')
            ->first();
        if ($aberto !== null) {
            return $aberto;
        }

        $preco = $this->precificar($owner, (string) $dados['tipo_pessoa'], $ufs, $dados['uf_base'] ?? null);

        if (! $this->saldo->hasEnough($owner, $preco['total'])) {
            throw new \RuntimeException('saldo_insuficiente');
        }

        $pedido = DB::transaction(function () use ($owner, $ator, $dados, $documento, $ufs, $preco) {
            $pedido = RelatorioPedido::create([
                'user_id' => $owner->id,
                'account_id' => $owner->ownedAccount()->value('id'),
                'ator_user_id' => $ator->id,
                'tipo' => 'essencial',
                'documento' => $documento,
                'tipo_pessoa' => (string) $dados['tipo_pessoa'],
                'nome_informado' => filled($dados['nome'] ?? null) ? trim((string) $dados['nome']) : null,
                'ufs' => $ufs,
                'finalidade' => trim((string) $dados['finalidade']),
                'status' => RelatorioPedido::STATUS_FILA,
                'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
                'preco_cobrado' => $preco['total'],
                'dados_identificacao' => array_filter([
                    'uf' => $dados['uf_base'] ?? null,
                    'municipio' => $dados['municipio_base'] ?? null,
                    'nome' => filled($dados['nome'] ?? null) ? trim((string) $dados['nome']) : null,
                ]),
                'composicao' => ['preco' => $preco],
            ]);

            $debito = $this->saldo->debitar(
                $owner,
                $preco['total'],
                self::TIPO_LANCAMENTO,
                'Relatório Essencial · '.$pedido->documentoFormatado().' · '.count($ufs).' UF(s)',
            );

            if ($debito === false) {
                throw new \RuntimeException('falha_debito');
            }

            $this->saldo->vincularOrigem($debito, $pedido);

            $alvo = $this->alvos->resolver($owner, $documento, (string) $dados['tipo_pessoa'], $dados['nome'] ?? null, (string) $dados['finalidade']);

            $pedido->update([
                'saldo_transacao_id' => $debito instanceof \App\Models\SaldoTransacao ? $debito->id : null,
                'alvo_tipo' => $alvo['tipo'],
                'alvo_id' => $alvo['id'],
            ]);

            return $pedido;
        });

        GerarRelatorioJob::dispatch($pedido->id);

        return $pedido;
    }

    /** Devolve o valor inteiro, uma vez só (`estornado_em` é a trava). */
    public function estornarTotal(RelatorioPedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->first();
            if ($linha === null || $linha->estornado_em !== null) {
                return;
            }

            $valor = (float) $linha->preco_cobrado;
            if ($valor > 0 && ($owner = User::find($linha->user_id)) !== null) {
                $this->saldo->add(
                    $owner,
                    $valor,
                    type: self::TIPO_ESTORNO,
                    description: 'Estorno de R$ '.number_format($valor, 2, ',', '.').' — relatório #'.$linha->id.': '.$motivo,
                    source: $linha,
                );
            }

            $linha->update(['estornado_em' => now()]);
            $pedido->estornado_em = $linha->estornado_em;
        });
    }

    /** O que a tela mostra sobre um pedido — sem caminho de arquivo. */
    public function paraTela(RelatorioPedido $pedido): array
    {
        $etapas = [];
        $ordem = array_keys(RelatorioPedido::ETAPAS);
        $atual = array_search($pedido->etapa, $ordem, true);
        foreach (RelatorioPedido::ETAPAS as $chave => $rotulo) {
            $i = array_search($chave, $ordem, true);
            $etapas[] = [
                'chave' => $chave,
                'rotulo' => $rotulo,
                'estado' => $pedido->status === RelatorioPedido::STATUS_PRONTO || $i < $atual
                    ? 'feita' : ($i === $atual && $pedido->aberto() ? 'atual' : 'pendente'),
            ];
        }

        return [
            'id' => $pedido->id,
            'documento' => $pedido->documentoFormatado(),
            'nome' => (string) (($pedido->dados_identificacao ?? [])['nome'] ?? $pedido->nome_informado ?? ''),
            'tipo_pessoa' => $pedido->tipo_pessoa,
            'ufs' => $pedido->ufs ?? [],
            'status' => $pedido->status,
            'rotulo' => $pedido->rotuloStatus(),
            'etapa' => $pedido->etapa,
            'etapas' => $etapas,
            'aberto' => $pedido->aberto(),
            'pronto' => $pedido->pronto(),
            'aguardando_dados' => $pedido->status === RelatorioPedido::STATUS_AGUARDANDO_DADOS,
            'semaforo' => $pedido->semaforo,
            'semaforo_rotulo' => Semaforo::rotulo($pedido->semaforo),
            'semaforo_hex' => Semaforo::hex($pedido->semaforo),
            'preco' => (float) $pedido->preco_cobrado,
            'preco_label' => 'R$ '.number_format((float) $pedido->preco_cobrado, 2, ',', '.'),
            'estornado' => $pedido->estornado_em !== null,
            'erro' => $pedido->erro,
            'paginas' => $pedido->paginas,
            'pedido_em' => $pedido->created_at?->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'download_url' => $pedido->pronto() ? route('app.relatorios.baixar', ['id' => $pedido->id]) : null,
        ];
    }
}
