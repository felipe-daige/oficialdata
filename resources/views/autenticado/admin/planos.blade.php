@php
    use App\Services\PricingCatalogService;
    $precos = app(PricingCatalogService::class);
    $fmtStorage = function ($p) {
        $caps = $p->capabilities ?? [];
        $mb = array_key_exists('armazenamento_mb', $caps)
            ? $caps['armazenamento_mb']
            : config("arquivos.quota_por_plano_mb.{$p->codigo}", config('arquivos.quota_padrao_mb', 250));

        return $mb === null ? 'Ilimitado' : ($mb >= 1024 ? number_format($mb / 1024, 0, ',', '.').' GB' : $mb.' MB');
    };
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Planos</h1>
            <p class="text-sm text-gray-500 mt-0.5">Os cinco planos da oferta atual estão abaixo. Registros internos e históricos aparecem separados, sem edição nesta tela.</p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'planos'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-600" style="border-left-color: var(--ui-tint-amber-text)">
            <strong>Atenção:</strong> mudar o preço aqui afeta telas e gating, mas <strong>não</strong> sincroniza a cobrança recorrente no Mercado Pago — o valor cobrado segue o <code>preapproval_plan</code> do MP. Ajuste o plano no painel do MP e atualize o <code>mp_preapproval_plan_id</code> na edição.
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div>
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="text-left px-3 py-2">Plano</th>
                            <th class="text-right px-3 py-2">Mensal</th>
                            <th class="text-right px-3 py-2">Anual</th>
                            <th class="text-right px-3 py-2">Consultas/mês</th>
                            <th class="text-right px-3 py-2">Certidões/mês</th>
                            <th class="text-right px-3 py-2">Processos</th>
                            <th class="text-right px-3 py-2">Acessos</th>
                            <th class="text-right px-3 py-2">Assento extra</th>
                            <th class="text-right px-3 py-2">Arquivos</th>
                            <th class="text-center px-3 py-2">Ativo</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($planos as $p)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5" data-label="Plano">
                                    <span class="font-semibold text-gray-900">{{ $p->nome }}</span>
                                    <span class="block text-sm text-gray-500">{{ $p->codigo }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Mensal">{{ $p->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO ? 'Por acordo' : ($p->preco_mensal_centavos > 0 ? 'R$ '.number_format($p->preco_mensal_centavos / 100, 2, ',', '.') : '—') }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Anual">{{ $p->preco_anual_centavos > 0 ? 'R$ '.number_format($p->preco_anual_centavos / 100, 2, ',', '.') : '—' }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Consultas/mês">{{ $p->capability('consultas_inclusas_mes') ?? '—' }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Certidões/mês">{{ $p->capability('certidoes_inclusas_mes') ?? '—' }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Processos">{{ $p->capability('processos_monitorados_inclusos') ?? '—' }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Acessos">{{ $p->assentos_inclusos >= 9999 ? 'Sob medida' : number_format((int) $p->assentos_inclusos, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Assento extra">{{ $p->preco_assento_extra_centavos > 0 ? 'R$ '.number_format($p->preco_assento_extra_centavos / 100, 2, ',', '.') : '—' }}</td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Arquivos">{{ $fmtStorage($p) }}</td>
                                <td class="px-3 py-2.5 text-center" data-label="Ativo">
                                    @if($p->is_active)
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color: #047857">Ativo</span>
                                    @else
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color: #6b7280">Inativo</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-right" data-label="Ações">
                                    <a href="{{ route('app.admin.planos.edit', $p->id) }}" data-link
                                        class="admin-action w-full sm:w-auto inline-flex items-center justify-center px-3 py-1.5 rounded text-sm font-semibold text-white hover:opacity-90" style="background-color: #0b1f3a">Editar</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($planosInternos->isNotEmpty())
            <div class="mt-5 rounded border border-gray-300 bg-white p-4">
                <h2 class="text-base font-semibold text-gray-900">Registros fora da oferta atual</h2>
                <p class="mt-1 text-sm text-gray-600">Mantidos para trial, acordos e histórico de assinaturas. Não são planos para vender ou editar nesta tela.</p>
                <ul class="mt-3 space-y-2 text-sm text-gray-700">
                    @foreach($planosInternos as $p)
                        <li><strong>{{ $p->nome }}</strong> <code>{{ $p->codigo }}</code> · {{ $p->is_active ? 'ativo no banco; revisar' : 'inativo' }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

    </div>
</div>
