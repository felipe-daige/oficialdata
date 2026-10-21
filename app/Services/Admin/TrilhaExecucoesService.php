<?php

namespace App\Services\Admin;

use App\Support\NomeFonte;
use App\Support\Trilha\AutoriaMonitoramento;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Toda execução que chamou um fornecedor, uma linha por chamada (`provedor_custos`), com QUEM pediu.
 *
 * Os outros blocos da trilha partem do pedido (lote) ou da verificação de monitoramento; os dois
 * só enxergam o que nasceu num deles. Esta lista parte do ledger, que recebe toda chamada paga ou
 * gratuita: tela, API, investigação, monitoramento, canário, smoke, agente na linha de comando — e o
 * gasto no ONR que o `onr:vigiar-caixa` achou sem dono. Chamada sem lote nem conta não some: vira
 * **sem cliente**, em vermelho (20/10/2026: três pedidos pagos no ONR feitos pela suíte de testes).
 */
class TrilhaExecucoesService
{
    public const PAGINA = 'pagina_execucoes';

    public const CLIENTE = 'cliente';

    public const INTERNO = 'interno';

    public const SEM_CONTA = 'sem_conta';

    public const SEM_CLIENTE = 'sem_cliente';

    /**
     * Rodam sozinhos e são nossos: o titular é a própria OficialData. `cli:<comando>` é a chamada
     * feita por artisan (smoke, probe, tinker de agente) — ver `RegistroCustoProvedor`.
     */
    private const ORIGENS_INTERNAS = ['smoke', 'canario', 'manual', 'backfill', 'teste', 'interno_legado'];

    /** Canal de cliente cuja chamada, sem lote, não guardou a conta. Não é órfã — só não diz de quem. */
    private const ORIGENS_DE_CLIENTE = ['consulta', 'monitoramento', 'vigilancia_parte', 'investigacao', 'mapa_imoveis', 'clearance', 'certidao'];

    /** A varredura de processo e a vigilância de parte: a aba de monitoramento já as mostra. */
    private const ORIGENS_DE_MONITORAMENTO = ['monitoramento', 'vigilancia_parte'];

    /** Lote, resultado e código são do pedido; aqui só o lote recorta (as chamadas dele). */
    public function aplicavel(array $filtros): bool
    {
        return ! filled($filtros['status'] ?? null) && ! filled($filtros['codigo'] ?? null);
    }

    /** @param  array<string, mixed>  $filtros  user, fonte, lote, de, ate e execucao (`sem_cliente`) */
    public function execucoes(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        $pagina = $this->base($filtros)
            ->select('pc.*', 'cl.origem as lote_origem', 'u.id as quem_id', 'u.name as quem_nome',
                'u.email as quem_email', 'u.is_admin as quem_admin')
            // Quem da conta estava agindo quando a chamada saiu (21/10/2026): a conta não diz se foi o
            // dono ou um membro.
            ->selectRaw(AutoriaMonitoramento::atorDaChamadaSql('pc.account_id', 'pc.created_at').' AS ator_id')
            ->orderByDesc('pc.created_at')->orderByDesc('pc.id')
            ->paginate($porPagina, ['*'], self::PAGINA);
        AutoriaMonitoramento::anexarNomes($pagina->items(), 'quem_id');

        return $pagina->through(fn (object $r) => $this->montar($r));
    }

    /** Números do MESMO recorte da lista. */
    public function resumo(array $filtros): object
    {
        $semCliente = $this->condicaoSemCliente();

        return $this->base($filtros)->selectRaw("
            count(*) AS chamadas,
            coalesce(sum(pc.custo_reais), 0) AS custo,
            count(*) FILTER (WHERE {$semCliente}) AS sem_cliente,
            coalesce(sum(pc.custo_reais) FILTER (WHERE {$semCliente}), 0) AS custo_sem_cliente
        ")->first();
    }

    private function base(array $filtros): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('provedor_custos as pc')
            ->leftJoin('consulta_lotes as cl', 'cl.id', '=', 'pc.consulta_lote_id')
            ->leftJoin('accounts as ac', 'ac.id', '=', 'pc.account_id')
            ->leftJoin('users as u', 'u.id', '=', DB::raw('coalesce(cl.user_id, ac.owner_user_id)'));

        if (filled($filtros['user'] ?? null)) {
            // O custo é do CAIXA: o recorte é o dono da conta a que a pessoa pertence, como no
            // monitoramento. Chamada sem dono não pertence a ninguém e sai do recorte.
            $user = (int) $filtros['user'];
            $donos = DB::table('accounts as conta')
                ->join('account_members as vinculo', 'vinculo.account_id', '=', 'conta.id')
                ->where('vinculo.user_id', $user)
                ->select('conta.owner_user_id');
            $q->where(fn ($w) => $w->where('u.id', $user)->orWhereIn('u.id', $donos));
        }
        if (filled($filtros['fonte'] ?? null)) {
            $q->where('pc.fonte_chave', (string) $filtros['fonte']);
        }
        if (filled($filtros['lote'] ?? null)) {
            $q->where('pc.consulta_lote_id', (int) $filtros['lote']);
        }
        if (filled($filtros['de'] ?? null)) {
            $q->where('pc.created_at', '>=', $filtros['de'].' 00:00:00');
        }
        if (filled($filtros['ate'] ?? null)) {
            $q->where('pc.created_at', '<=', $filtros['ate'].' 23:59:59');
        }
        if (($filtros['execucao'] ?? null) === self::SEM_CLIENTE) {
            $q->whereRaw($this->condicaoSemCliente());
        }
        // Aba "Fora de pedido" (20/10/2026): só a chamada que nenhuma outra aba mostra — a do lote
        // está no pedido, a da varredura nas verificações. Repetidas, eram 77% da lista (7 dias até ali).
        if ($filtros['fora_de_pedido'] ?? false) {
            $q->whereNull('pc.consulta_lote_id')->where(fn ($w) => $w->whereNull('pc.origem')
                ->orWhereNotIn('pc.origem', self::ORIGENS_DE_MONITORAMENTO));
        }
        // O avesso, para o custo de provedor da aba de monitoramento de processos.
        if ($filtros['so_monitoramento'] ?? false) {
            $q->whereNull('pc.consulta_lote_id')->whereIn('pc.origem', self::ORIGENS_DE_MONITORAMENTO);
        }

        return $q;
    }

    /** A mesma regra do {@see categoria()}, em SQL, para o filtro e o resumo. */
    private function condicaoSemCliente(): string
    {
        $conhecidas = collect([...self::ORIGENS_INTERNAS, ...self::ORIGENS_DE_CLIENTE])
            ->map(fn (string $o) => "'{$o}'")->implode(', ');

        return "(u.id IS NULL AND coalesce(pc.origem, '') NOT IN ({$conhecidas}) AND coalesce(pc.origem, '') NOT LIKE 'cli:%')";
    }

    private function categoria(object $r): string
    {
        if ($r->quem_id !== null) {
            return $r->quem_admin ? self::INTERNO : self::CLIENTE;
        }
        if (in_array($r->origem, self::ORIGENS_INTERNAS, true) || str_starts_with((string) $r->origem, 'cli:')) {
            return self::INTERNO;
        }

        return in_array($r->origem, self::ORIGENS_DE_CLIENTE, true) ? self::SEM_CONTA : self::SEM_CLIENTE;
    }

    private function montar(object $r): object
    {
        $r->categoria = $this->categoria($r);
        $r->canal = $r->consulta_lote_id !== null ? $this->canalDoLote($r->lote_origem) : $this->canalDaOrigem($r->origem);
        $r->fonte_nome = $r->fonte_chave ? NomeFonte::de($r->fonte_chave) : $r->slug;
        $r->custo_reais = (float) $r->custo_reais;
        $r->preco_cliente_reais = $r->preco_cliente_reais !== null ? (float) $r->preco_cliente_reais : null;

        return $r;
    }

    private function canalDoLote(?string $origem): string
    {
        return match ($origem) {
            'api' => 'API',
            'investigacao' => 'Investigação',
            'relatorio' => 'Relatório',
            'monitoramento_auto' => 'Monitoramento de CNPJ',
            'renovacao_certidao' => 'Renovação de certidão',
            'suporte' => 'Suporte',
            'smoke' => 'Smoke',
            default => 'Tela de consulta',
        };
    }

    private function canalDaOrigem(?string $origem): string
    {
        if (str_starts_with((string) $origem, 'cli:')) {
            return 'Linha de comando: '.substr((string) $origem, 4);
        }

        return match ($origem) {
            'consulta' => 'Consulta',
            'monitoramento' => 'Monitoramento de processo',
            'vigilancia_parte' => 'Monitoramento de partes',
            'investigacao' => 'Investigação',
            'mapa_imoveis' => 'Mapa de imóveis',
            'backfill' => 'Reexecução interna',
            // Reconstituído em 20/10/2026: sem lote, sem processo e sem cliente ativo no momento.
            'interno_legado' => 'Interno (antes do registro de origem)',
            'clearance' => 'Clearance',
            'certidao' => 'Certidão',
            'canario' => 'Canário (saúde da fonte)',
            'smoke' => 'Smoke',
            'manual' => 'Manual',
            'teste' => 'Suíte de testes',
            'sem_cliente' => 'Gasto achado no caixa do fornecedor',
            default => 'Sem origem (agente ou linha de comando)',
        };
    }
}
