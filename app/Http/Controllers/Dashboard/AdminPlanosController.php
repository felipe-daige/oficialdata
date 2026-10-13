<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AdminActionLog;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Painel admin de edição dos planos de assinatura (subscription_plans) — somente operador
 * OficialData (middleware EnsureAdmin na rota). Edita limites, capabilities e preço direto no
 * catálogo do backend, que é a fonte de verdade dos entitlements (EntitlementService lê daqui).
 *
 * Preço é editável, mas o `mp_preapproval_plan_id_*` (id do plano de cobrança no Mercado Pago)
 * NÃO é sincronizado automaticamente — mudar o valor aqui só afeta telas/gating; a cobrança
 * recorrente continua pelo valor do preapproval_plan do MP. A UI avisa isso.
 */
class AdminPlanosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Profundidades válidas do auto-monitor (rank cadastral → due_diligence). */
    private const PROFUNDIDADES = ['cadastral', 'validacao', 'licitacao', 'compliance', 'due_diligence'];

    /** Formatos de export possíveis (capability `export`). */
    private const EXPORT_FORMATS = ['csv', 'excel', 'api'];

    public function index(Request $request)
    {
        $view = 'autenticado.admin.planos';
        $data = [
            'planos' => SubscriptionPlan::whereIn('codigo', SubscriptionPlan::CODIGOS_VITRINE)->orderBy('ordem')->get(),
            'planosInternos' => SubscriptionPlan::whereNotIn('codigo', SubscriptionPlan::CODIGOS_VITRINE)->orderBy('ordem')->get(),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function edit(Request $request, int $id)
    {
        $plano = SubscriptionPlan::findOrFail($id);
        abort_unless(in_array($plano->codigo, SubscriptionPlan::CODIGOS_VITRINE, true), 404);
        $view = 'autenticado.admin.planos-editar';
        $data = [
            'plano' => $plano,
            'profundidades' => self::PROFUNDIDADES,
            'exportFormats' => self::EXPORT_FORMATS,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function update(Request $request, int $id)
    {
        $plano = SubscriptionPlan::findOrFail($id);
        abort_unless(in_array($plano->codigo, SubscriptionPlan::CODIGOS_VITRINE, true), 404);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            // Preços em R$ (padrão de exibição do projeto) — convertidos pra centavos ao salvar.
            'preco_mensal_reais' => ['required', 'numeric', 'min:0'],
            'preco_anual_reais' => ['required', 'numeric', 'min:0'],
            // Saldo incluso digitado em R$ — convertido pra unidade interna do ledger ao salvar.
            'saldo_incluso_reais' => ['required', 'numeric', 'min:0'],
            'faixa_slug' => ['required', 'string', 'max:20'],
            'limite_clientes' => ['nullable', 'integer', 'min:0'],
            'limite_cnpjs_monitorados' => ['nullable', 'integer', 'min:0'],
            'frequencia_padrao_dias' => ['required', 'integer', 'min:1'],
            'profundidade_auto_monitor' => ['required', 'in:'.implode(',', self::PROFUNDIDADES)],
            'assentos_inclusos' => ['required', 'integer', 'min:1'],
            'preco_assento_extra_reais' => ['nullable', 'numeric', 'min:0'],
            'rollover_cap_multiplicador' => ['required', 'numeric', 'min:0'],
            'ordem' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'mp_preapproval_plan_id_mensal' => ['nullable', 'string', 'max:120'],
            'mp_preapproval_plan_id_anual' => ['nullable', 'string', 'max:120'],
            // Capabilities
            'cap_bi' => ['required', 'in:basico,completo'],
            'cap_export' => ['nullable', 'array'],
            'cap_export.*' => ['in:'.implode(',', self::EXPORT_FORMATS)],
            'cap_pdf_executivo' => ['nullable', 'boolean'],
            'cap_api_tokens' => ['nullable', 'boolean'],
            'cap_clearance_lote' => ['nullable', 'boolean'],
            'cap_clearance_full' => ['nullable', 'boolean'],
            'cap_score_historico' => ['nullable', 'boolean'],
            'cap_retencao_meses' => ['nullable', 'integer', 'min:1'],
            'cap_frequencia_minima_dias' => ['required', 'integer', 'min:1'],
            'cap_armazenamento_mb' => ['nullable', 'integer', 'min:1', 'max:1048576'],
            'cap_agenda_ics' => ['nullable', 'boolean'],
            // Cotas da oferta atual. Campo vazio remove a cota; campo ausente preserva o valor.
            'cap_consultas_inclusas_mes' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'cap_certidoes_inclusas_mes' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'cap_protesto_divida_inclusas_mes' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'cap_processos_monitorados_inclusos' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cap_partes_inclusas' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cap_relatorios_essencial_inclusos_mes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cap_relatorios_completo_inclusos_mes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cap_desconto_relatorios_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'cap_oabs_monitoradas' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // Desconto comercial do tier sobre consultas avulsas e mensalidades de monitoramento.
            // Teto de 50%: acima disso a fonte de R$ 1,00 (custo R$ 0,26) sai com margem menor que
            // a do repasse, e o desconto vira prejuízo por engano de digitação.
            'cap_desconto_pct' => ['nullable', 'numeric', 'min:0', 'max:50'],
            // Margem % sobre repasse ONR (emolumento de cartório/pesquisa prévia + custo de API) —
            // eixo PRÓPRIO, nunca confundir com `cap_desconto_pct` (aquele nunca incide em fonte de
            // repasse). Sem teto superior a 50 aqui: diferente do desconto, um número alto não é
            // erro de digitação óbvio — é só margem larga.
            'cap_margem_onr_pct' => ['nullable', 'numeric', 'min:0', 'max:200'],
            // Preço FIXO por plano das fontes avulsas InfoSimples (2026-08-22) — eixo PRÓPRIO,
            // substitui `cap_desconto_pct` só nessa categoria (ver `PrecoAvulsaInfosimplesResolver`).
            // Teto de custo medido no catálogo é R$0,30; min:0,30 barra plano vendendo abaixo do
            // custo por erro de digitação.
            'cap_preco_avulsa_infosimples' => ['nullable', 'numeric', 'min:0.30', 'max:10'],
            // Preço FIXO por plano da varredura de monitoramento processual (2026-08-22) — eixo
            // PRÓPRIO, substitui `cap_desconto_pct` só nessa cobrança (ver `PrecoMonitoramento`).
            // Custo real é R$0,20/varredura; min:0,25 é o menor valor que ainda dá alguma margem.
            'cap_preco_varredura_processo' => ['nullable', 'numeric', 'min:0.25', 'max:10'],
        ]);

        $anterior = $plano->only([
            'nome', 'preco_mensal_centavos', 'preco_anual_centavos', 'creditos_inclusos',
            'faixa_slug', 'limite_clientes', 'limite_cnpjs_monitorados', 'frequencia_padrao_dias',
            'profundidade_auto_monitor', 'assentos_inclusos', 'preco_assento_extra_centavos', 'rollover_cap_multiplicador',
            'ordem', 'is_active', 'capabilities', 'mp_preapproval_plan_id_mensal', 'mp_preapproval_plan_id_anual',
        ]);

        // Export: lista sem duplicatas, na ordem canônica.
        $export = array_values(array_intersect(self::EXPORT_FORMATS, $dados['cap_export'] ?? []));

        // Preserva capabilities futuras/desconhecidas quando o formulário edita só
        // este subconjunto. Evita que uma edição comercial apague um entitlement novo.
        $capabilities = array_merge($plano->capabilities ?? [], [
            'bi' => $dados['cap_bi'],
            'export' => $export,
            'pdf_executivo' => (bool) ($dados['cap_pdf_executivo'] ?? false),
            'api_tokens' => (bool) ($dados['cap_api_tokens'] ?? false),
            'clearance_lote' => (bool) ($dados['cap_clearance_lote'] ?? false),
            'clearance_full' => (bool) ($dados['cap_clearance_full'] ?? false),
            'score_historico' => (bool) ($dados['cap_score_historico'] ?? false),
            // retenção: vazio = ilimitado (null), espelha o seeder.
            'retencao_meses' => $dados['cap_retencao_meses'] ?? null,
            'frequencia_minima_dias' => (int) $dados['cap_frequencia_minima_dias'],
            'armazenamento_mb' => array_key_exists('cap_armazenamento_mb', $dados)
                ? ($dados['cap_armazenamento_mb'] ?? null)
                : $plano->capability('armazenamento_mb', null),
            'agenda_ics' => (bool) ($dados['cap_agenda_ics'] ?? false),
            'desconto_pct' => round((float) ($dados['cap_desconto_pct'] ?? 0), 2),
            'margem_onr_pct' => round(
                (float) ($dados['cap_margem_onr_pct'] ?? \App\Support\Consultas\MargemOnrResolver::PADRAO_PCT),
                2,
            ),
            'preco_avulsa_infosimples' => round(
                (float) ($dados['cap_preco_avulsa_infosimples'] ?? \App\Support\Consultas\PrecoAvulsaInfosimplesResolver::PADRAO),
                2,
            ),
            'preco_varredura_processo' => round(
                (float) ($dados['cap_preco_varredura_processo'] ?? 1.00),
                2,
            ),
            'consultas_inclusas_mes' => array_key_exists('cap_consultas_inclusas_mes', $dados)
                ? $dados['cap_consultas_inclusas_mes'] : ($plano->capabilities['consultas_inclusas_mes'] ?? null),
            'certidoes_inclusas_mes' => array_key_exists('cap_certidoes_inclusas_mes', $dados)
                ? $dados['cap_certidoes_inclusas_mes'] : ($plano->capabilities['certidoes_inclusas_mes'] ?? null),
            'protesto_divida_inclusas_mes' => array_key_exists('cap_protesto_divida_inclusas_mes', $dados)
                ? $dados['cap_protesto_divida_inclusas_mes'] : ($plano->capabilities['protesto_divida_inclusas_mes'] ?? null),
            'processos_monitorados_inclusos' => array_key_exists('cap_processos_monitorados_inclusos', $dados)
                ? $dados['cap_processos_monitorados_inclusos'] : ($plano->capabilities['processos_monitorados_inclusos'] ?? null),
            'oabs_monitoradas' => array_key_exists('cap_oabs_monitoradas', $dados)
                ? $dados['cap_oabs_monitoradas'] : ($plano->capabilities['oabs_monitoradas'] ?? null),
        ]);

        foreach (['partes_inclusas', 'relatorios_essencial_inclusos_mes', 'relatorios_completo_inclusos_mes', 'desconto_relatorios_pct'] as $chave) {
            if (array_key_exists('cap_'.$chave, $dados)) {
                $capabilities[$chave] = (int) ($dados['cap_'.$chave] ?? 0);
            }
        }

        $plano->update([
            'nome' => $dados['nome'],
            'preco_mensal_centavos' => (int) round($dados['preco_mensal_reais'] * 100),
            'preco_anual_centavos' => (int) round($dados['preco_anual_reais'] * 100),
            'creditos_inclusos' => round((float) $dados['saldo_incluso_reais'], 2),
            'faixa_slug' => $dados['faixa_slug'],
            // vazio = ilimitado (null)
            'limite_clientes' => $dados['limite_clientes'] ?? null,
            'limite_cnpjs_monitorados' => $dados['limite_cnpjs_monitorados'] ?? null,
            'frequencia_padrao_dias' => (int) $dados['frequencia_padrao_dias'],
            'profundidade_auto_monitor' => $dados['profundidade_auto_monitor'],
            'assentos_inclusos' => (int) $dados['assentos_inclusos'],
            'preco_assento_extra_centavos' => array_key_exists('preco_assento_extra_reais', $dados)
                ? (int) round((($dados['preco_assento_extra_reais'] ?? 0)) * 100)
                : (int) $plano->preco_assento_extra_centavos,
            'rollover_cap_multiplicador' => (float) $dados['rollover_cap_multiplicador'],
            'ordem' => (int) $dados['ordem'],
            'is_active' => $plano->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO ? false : (bool) ($dados['is_active'] ?? false),
            'capabilities' => $capabilities,
            'mp_preapproval_plan_id_mensal' => $dados['mp_preapproval_plan_id_mensal'] ?? null,
            'mp_preapproval_plan_id_anual' => $dados['mp_preapproval_plan_id_anual'] ?? null,
        ]);

        AdminActionLog::create([
            'admin_user_id' => (int) Auth::id(),
            'target_user_id' => null,
            'acao' => 'plano_editar',
            'motivo' => "Edição do plano {$plano->codigo}",
            'detalhe' => ['plano_id' => $plano->id, 'antes' => $anterior, 'depois' => $plano->fresh()->only(array_keys($anterior))],
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return redirect()->route('app.admin.planos.index')->with('status', "Plano \"{$plano->nome}\" atualizado.");
    }
}
