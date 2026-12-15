<?php

namespace App\Services\Consultas;

use App\Jobs\CompletarPeriodosJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjbaPjeFonteBase;
use App\Services\SaldoService;
use App\Support\Consultas\BuscaProcessual;
use Illuminate\Support\Facades\DB;

/**
 * Botão "Completar" (Felipe, 24/11/2026: "permitimos ele repetir a consulta naquele tribunal",
 * na tela de Consultas): a lista de um tribunal veio incompleta por período de autuação, e o cliente
 * paga para buscar SÓ os períodos que faltaram; o resultado entra no MESMO card.
 *
 * Molde do {@see ExpansaoPaginasService}: preço exato antes do clique, débito, lote próprio
 * (`modo: complemento_periodos`), job na fila `expansao` e estorno se a origem não pesquisar nada.
 *
 * Preço = {@see BuscaProcessual::piso()} da fonte: o custo MÁXIMO dela mais a margem de uma busca, com
 * impostos (R$ 2,00 no PJe do TJBA). O mesmo valor vira o orçamento da chamada
 * ({@see \App\Support\Consultas\OrcamentoCustoConsulta}), então o custo nunca passa do que foi pago.
 *
 * Só fonte que pesquisa por janelas de autuação (`periodos` no provider) e grava as janelas no bloco:
 * hoje os dois graus do PJe do TJBA, em `consultas.complemento_periodos.fontes`.
 *
 * Spec: docs/plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md §"Completar a lista".
 */
class ComplementoPeriodosService
{
    /** O provider recusa mais de 50 janelas numa chamada; o resto fica para o próximo clique. */
    public const MAX_JANELAS = 50;

    public const MODO = 'complemento_periodos';

    public function __construct(
        private readonly FonteRegistry $registry,
        private readonly SaldoService $saldo,
    ) {}

    /** @return list<string> */
    public static function fontes(): array
    {
        return array_values((array) config('consultas.complemento_periodos.fontes', []));
    }

    /**
     * O que seria buscado e quanto custa, ou null quando não há o que completar.
     *
     * @return array{janelas: list<array{de: string, ate: string}>, total_janelas: int, preco: float, desde: string, ate: string}|null
     */
    public function orcamento(ConsultaResultado $resultado, string $chave): ?array
    {
        if (! in_array($chave, self::fontes(), true) || ! $this->registry->get($chave) instanceof TjbaPjeFonteBase) {
            return null;
        }

        $bloco = (array) (((array) $resultado->resultado_dados)[$chave] ?? []);
        $janelas = [];
        foreach ((array) ($bloco['periodos_pendentes'] ?? []) as $fatia) {
            if (! is_array($fatia)) {
                continue;
            }
            $de = (string) ($fatia['de'] ?? $fatia[0] ?? '');
            $ate = (string) ($fatia['ate'] ?? $fatia[1] ?? '');
            // Um dia cortado não se divide. Uma falha transitória ao paginar esse dia ainda admite nova leitura.
            if ($de === $ate && isset($fatia['declarados']) && ($fatia['motivo'] ?? 'contado') !== 'falhou') {
                continue;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) && $de <= $ate) {
                $janelas[$de.'|'.$ate] = ['de' => $de, 'ate' => $ate];
            }
        }
        if ($janelas === []) {
            return null;
        }

        // As mais recentes primeiro: são as que mais interessam a quem consulta, e o corte de 50
        // deixa as antigas para um segundo clique.
        $janelas = array_values($janelas);
        usort($janelas, fn (array $a, array $b) => strcmp($b['ate'], $a['ate']));
        $limites = array_merge(array_column($janelas, 'de'), array_column($janelas, 'ate'));

        return [
            'janelas' => array_slice($janelas, 0, self::MAX_JANELAS),
            'total_janelas' => count($janelas),
            'preco' => round(BuscaProcessual::piso([$chave]), 2),
            'desde' => min($limites),
            'ate' => max($limites),
        ];
    }

    /**
     * A oferta pronta para o card, ou null quando não há o que vender.
     *
     * @return array<string, mixed>|null
     */
    public function oferta(ConsultaResultado $resultado, string $chave): ?array
    {
        $orcamento = $this->orcamento($resultado, $chave);
        // Config recarregada antes do `route:cache`: sem a rota, nada de botão (e nada de página em 500).
        if ($orcamento === null || ! \Illuminate\Support\Facades\Route::has('app.consulta.complemento.iniciar')) {
            return null;
        }
        $data = fn (string $iso) => implode('/', array_reverse(explode('-', $iso)));

        return [
            'em_andamento' => $this->emAndamento($resultado, $chave),
            'fonte' => $chave,
            'fonte_nome' => \App\Support\NomeFonte::de($chave),
            'janelas' => $orcamento['total_janelas'],
            'nesta_vez' => count($orcamento['janelas']),
            'desde' => $data($orcamento['desde']),
            'ate' => $data($orcamento['ate']),
            'preco' => $orcamento['preco'],
            'preco_label' => 'R$ '.number_format($orcamento['preco'], 2, ',', '.'),
            'url' => route('app.consulta.complemento.iniciar', ['resultado' => $resultado->getKey(), 'fonte' => $chave]),
        ];
    }

    /**
     * Debita o valor exato e enfileira a busca. Devolve o lote do complemento.
     *
     * @throws \RuntimeException sem nada a completar, com complemento em curso ou sem saldo; nada é
     *                           cobrado nem chamado nesses casos.
     */
    public function iniciar(User $user, ConsultaResultado $resultado, string $chave): ConsultaLote
    {
        return DB::transaction(function () use ($user, $resultado, $chave) {
            // Trava pelo resultado de origem: o segundo clique enxerga o lote criado pelo primeiro.
            $atual = ConsultaResultado::whereKey($resultado->getKey())->lockForUpdate()->firstOrFail();

            $orcamento = $this->orcamento($atual, $chave);
            if ($orcamento === null) {
                throw new \RuntimeException('Esta lista não tem períodos para completar.');
            }
            if ($this->emAndamento($atual, $chave)) {
                throw new \RuntimeException('Já existe uma busca dos períodos que faltaram em andamento.');
            }
            if (! $this->saldo->hasEnough($user, $orcamento['preco'])) {
                throw new \RuntimeException('Saldo insuficiente para completar a lista.');
            }

            $debito = $this->saldo->debitar($user, $orcamento['preco'], 'consulta_lote',
                'Completar a lista: '.\App\Support\NomeFonte::de($chave).' ('.count($orcamento['janelas']).' período(s))');
            if ($debito === false) {
                throw new \RuntimeException('Falha ao debitar o saldo. Tente novamente.');
            }

            $lote = ConsultaLote::create([
                'user_id' => $user->id,
                'cliente_id' => $atual->lote?->cliente_id,
                'plano_id' => null,
                'status' => 'processando',
                'total_participantes' => 1,
                'creditos_cobrados' => $orcamento['preco'],
                'fontes_selecionadas' => [$chave],
                'resultado_resumo' => [
                    'modo' => self::MODO,
                    'engine' => 'laravel',
                    'resultado_origem_id' => $atual->getKey(),
                    'fonte' => $chave,
                    'janelas' => $orcamento['janelas'],
                ],
            ]);
            $this->saldo->vincularOrigem($debito, $lote);

            CompletarPeriodosJob::dispatch(
                loteId: (int) $lote->getKey(),
                resultadoId: (int) $atual->getKey(),
                chaveFonte: $chave,
                janelas: $orcamento['janelas'],
                userId: (int) $user->id,
                preco: $orcamento['preco'],
            );

            return $lote;
        });
    }

    /** Complemento vivo para o mesmo resultado e fonte: trava o clique duplo e o débito duplo. */
    public function emAndamento(ConsultaResultado $resultado, string $chave): bool
    {
        return ConsultaLote::query()
            ->where('status', 'processando')
            ->whereJsonContains('resultado_resumo->modo', self::MODO)
            ->whereJsonContains('resultado_resumo->resultado_origem_id', $resultado->getKey())
            ->whereJsonContains('resultado_resumo->fonte', $chave)
            ->exists();
    }
}
