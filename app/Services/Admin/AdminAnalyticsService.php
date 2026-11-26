<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;

/**
 * Métricas agregadas do negócio para o console admin (read-only, escopo global).
 * Tudo derivado das tabelas existentes; ciente de período (?periodo=30|90|365|tudo).
 */
class AdminAnalyticsService
{
    public function __construct(private AuditoriaReceitaService $auditoria = new AuditoriaReceitaService) {}

    public function executivo(int $dias): array
    {
        $fim = now('America/Sao_Paulo')->startOfDay();
        $inicio = $fim->copy()->subDays($dias);
        $periodos = [];
        foreach ([$inicio, $inicio->copy()->subDays($dias)] as $de) {
            $ate = $de->copy()->addDays($dias);
            $deUtc = $de->copy()->utc();
            $ateUtc = $ate->copy()->utc();
            $vendas = $this->auditoria->pagamentosAprovados()
                ->where('p.created_at', '>=', $deUtc)->where('p.created_at', '<', $ateUtc)
                ->selectRaw('coalesce(sum(p.valor), 0) as receita, count(distinct p.user_id) as compradores')
                ->first();
            $periodos[] = [
                'intervalo' => $de->format('d/m/Y').' – '.$ate->copy()->subDay()->format('d/m/Y'),
                'receita' => (float) $vendas->receita,
                'compradores' => (int) $vendas->compradores,
                'cadastros' => $this->auditoria->titularesClientes()
                    ->whereNotIn('titular.id', $this->auditoria->usuariosInternos())
                    ->where('titular.created_at', '>=', $deUtc)->where('titular.created_at', '<', $ateUtc)->count(),
            ];
        }

        $mrr = $this->auditoria->mrr();

        return ['dias' => $dias, 'periodos' => $periodos, 'mrr' => $mrr['total'], 'pagantes' => $mrr['contagem_pagante']];
    }

    /**
     * @param  array{periodo?:string}  $filtros
     */
    public function resumo(array $filtros = []): array
    {
        $periodo = in_array($filtros['periodo'] ?? '', ['30', '90', '365', 'tudo'], true) ? $filtros['periodo'] : '30';
        $desde = $periodo === 'tudo' ? null : now()->subDays((int) $periodo)->toDateTimeString();
        $ativosDesde = now()->subDays(30)->timestamp;

        // 🔴 A regra do MRR mora SÓ no AuditoriaReceitaService: o card e o modal de detalhe leem a
        // mesma estrutura, então não existe como o número grande divergir da lista que o explica.
        // Somar aqui "toda assinatura ativa × preço de tabela" fazia o card contar as contas de
        // operador, a conta de demonstração e a assinatura vencida como receita de cliente.
        $mrr = $this->auditoria->mrr();
        $pagamentos = $this->auditoria->pagamentosAprovados();
        $titulares = $this->auditoria->titularesClientes();

        $trialsUsados = DB::table('users')->where('is_admin', false)->where('trial_used', true)->count();
        $trialsConvertidos = DB::table('users')->where('is_admin', false)->where('trial_used', true)
            ->whereIn('id', (clone $pagamentos)->select('p.user_id'))
            ->count();

        return [
            'periodo' => $periodo,
            // O recorte já resolvido, para quem precisa aplicar o MESMO período a um detalhamento
            // (o modal de auditoria da receita aprovada). Sem isso o card e o modal calculariam
            // "desde quando" cada um por sua conta, e divergiriam no dia em que a regra mudasse.
            'desde' => $desde,
            'crescimento' => [
                'total_usuarios' => DB::table('users')->count(),
                'novos' => DB::table('users')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'ativos' => DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', $ativosDesde)->distinct()->count('user_id'),
            ],
            'trial' => [
                'total' => $trialsUsados,
                'em_curso' => DB::table('users')->where('is_admin', false)->where('trial_used', true)->where('trial_expires_at', '>=', now())->count(),
                'expirados' => DB::table('users')->where('is_admin', false)->where('trial_used', true)->where('trial_expires_at', '<', now())->count(),
                'convertidos' => $trialsConvertidos,
                'taxa_conversao' => $trialsUsados > 0 ? round(($trialsConvertidos / $trialsUsados) * 100, 1) : 0.0,
            ],
            'receita' => [
                'aprovada_total' => (float) (clone $pagamentos)->sum('p.valor'),
                'aprovada_periodo' => (float) (clone $pagamentos)
                    ->when($desde, fn ($q) => $q->where('p.created_at', '>=', $desde))->sum('p.valor'),
                'assinaturas_ativas' => $mrr['contagem'],
                'mrr' => $mrr['total'],
                'mrr_contagem' => $mrr['contagem'],
                'recargas_ativas' => DB::table('recarga_automaticas')->where('status', 'ativa')->count(),
                'ultima_compra_em' => (clone $pagamentos)->max('p.created_at'),
            ],
            'creditos' => [
                'vendidos' => (float) (clone $pagamentos)->whereIn('p.tipo', ['avulso', 'recarga', 'auto_topup'])->sum('p.valor'),
                'consumidos' => abs((float) DB::table('credit_transactions')->whereIn('user_id', (clone $titulares)->select('titular.id'))->where('amount', '<', 0)->sum('amount')),
                // trial_credits_remaining é subconjunto de credits (grantTrial soma no credits) — não somar
                'saldo_base' => (float) (clone $titulares)->sum('titular.credits'),
            ],
            'uso' => [
                'consultas' => DB::table('consulta_lotes')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'importacoes' => DB::table('efd_importacoes')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count()
                    + DB::table('xml_importacoes')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'clearance' => DB::table('nfe_consultas')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count()
                    + DB::table('cte_consultas')->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))->count(),
                'monitoramentos_ativos' => DB::table('monitoramento_assinaturas')->where('status', 'ativo')->count(),
            ],
        ];
    }
}
