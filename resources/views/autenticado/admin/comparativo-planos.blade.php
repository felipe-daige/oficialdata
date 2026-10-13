{{--
    Admin — prévia do comparativo de economia por plano (2026-10-08). Bancada para ajustar o card
    antes de ele ir para o cliente: lista quem mais economizaria assinando, com o uso REAL do
    período, e mostra o card exatamente como o cliente o veria. Ver App\Services\Planos\ComparativoEconomia.
--}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $sel = $selecionado;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Comparativo de planos (prévia)</h1>
            <p class="text-sm text-gray-500 mt-1">
                Quanto cada cliente pagaria em cada plano pelas consultas que ele realmente fez, com os preços de hoje.
                O card abaixo é o que o cliente veria. Só admin enxerga esta tela.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'comparativo-planos'])

        <div class="flex flex-wrap items-center gap-2 mb-4 text-sm" role="group" aria-label="Período">
            <span class="text-gray-500">Período:</span>
            @foreach($periodos as $p)
                <a href="/app/admin/comparativo-planos?dias={{ $p }}" data-link data-no-active
                   @if($p === $dias) aria-current="page" @endif
                   class="min-h-9 px-3 py-1.5 rounded inline-flex items-center {{ $p === $dias ? 'bg-gray-900 text-white font-semibold' : 'text-gray-600 hover:bg-gray-200' }}">{{ $p }} dias</a>
            @endforeach
        </div>

        @if($sel)
            @php
                $r = $sel['r'];
                $m = $r['melhor'];
            @endphp
            <section class="mb-6">
                <h2 class="text-base font-semibold text-gray-900 mb-1">Como o cliente veria</h2>
                <p class="text-sm text-gray-500 mb-3">
                    {{ $sel['user']->name }} · plano atual: {{ $r['plano_atual'] }} ·
                    @if($sel['mostraria'])
                        <span class="font-semibold" style="color:#047857">o card apareceria para ele</span>
                    @else
                        <span class="font-semibold" style="color:#b45309">o card NÃO apareceria</span>
                        (só aparece para quem não assina e economiza ao menos {{ $brl($minimoReais) }} e {{ (int) $minimoPct }}%)
                    @endif
                </p>

                <div class="bg-white rounded border border-gray-200 p-5 max-w-2xl" style="border-left:4px solid #047857">
                    @if($m)
                        <p class="text-sm text-gray-500">Nos últimos {{ $r['dias'] }} dias você fez <strong class="text-gray-900">{{ $r['consultas'] }} consultas</strong>.</p>
                        <p class="text-lg text-gray-900 mt-2">
                            No plano <strong>Gratuito</strong>, elas custam <strong>{{ $brl($r['gasto_gratuito']) }}</strong>.
                            No plano <strong>{{ $m['nome'] }}</strong>, você pagaria <strong>{{ $brl($m['total']) }}</strong>, já com a mensalidade.
                        </p>
                        <p class="text-2xl font-bold mt-3" style="color:#047857">Economia de {{ $brl($m['economia']) }}</p>

                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="text-gray-500 text-left">
                                        <th class="py-1.5 pr-3 font-medium">Plano</th>
                                        <th class="py-1.5 pr-3 font-medium text-right">Mensalidade</th>
                                        <th class="py-1.5 pr-3 font-medium text-right">Consultas além da cota</th>
                                        <th class="py-1.5 font-medium text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-t border-gray-200">
                                        <td class="py-1.5 pr-3">Gratuito (hoje)</td>
                                        <td class="py-1.5 pr-3 text-right">{{ $brl(0) }}</td>
                                        <td class="py-1.5 pr-3 text-right">{{ $brl($r['gasto_gratuito']) }}</td>
                                        <td class="py-1.5 text-right">{{ $brl($r['gasto_gratuito']) }}</td>
                                    </tr>
                                    @foreach($r['planos'] as $p)
                                        <tr class="border-t border-gray-200 {{ $p['codigo'] === $m['codigo'] ? 'font-semibold' : '' }}" @if($p['codigo'] === $m['codigo']) style="background-color:#ecfdf5" @endif>
                                            <td class="py-1.5 pr-3">{{ $p['nome'] }}@if($p['codigo'] === $m['codigo']) <span class="text-white text-sm rounded px-1.5 ml-1" style="background-color:#047857">mais barato</span>@endif</td>
                                            <td class="py-1.5 pr-3 text-right">{{ $brl($p['mensalidade']) }}</td>
                                            <td class="py-1.5 pr-3 text-right">{{ $brl($p['consultas']) }}</td>
                                            <td class="py-1.5 text-right">{{ $brl($p['total']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <a href="/app/planos" data-link class="inline-flex items-center mt-4 px-4 py-2 rounded text-white font-semibold" style="background-color:#047857">Conhecer o plano {{ $m['nome'] }}</a>
                    @else
                        <p class="text-sm text-gray-700">Para o uso deste cliente, continuar no plano atual é o mais barato. Nenhum card seria mostrado.</p>
                    @endif
                </div>
                <p class="text-sm text-gray-500 mt-2">
                    Ele pagou de fato {{ $brl($r['pago_no_periodo']) }} no período (preços antigos, saldo de bônus incluso).
                    A conta acima usa os preços de hoje e deixa de fora certidões de cartório.
                </p>
            </section>
        @endif

        <section class="bg-white rounded border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-base font-semibold text-gray-900">Clientes por economia possível</h2>
                <p class="text-sm text-gray-500 mt-0.5">Clique em um cliente para ver o card dele.</p>
            </div>
            @if($clientes === [])
                <p class="px-4 py-6 text-sm text-gray-500">Nenhum cliente fez consultas nos últimos {{ $dias }} dias.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-gray-500 text-left border-b border-gray-200">
                                <th class="px-4 py-2 font-medium">Cliente</th>
                                <th class="px-4 py-2 font-medium">Plano atual</th>
                                <th class="px-4 py-2 font-medium text-right">Consultas</th>
                                <th class="px-4 py-2 font-medium text-right">No Gratuito</th>
                                <th class="px-4 py-2 font-medium">Plano mais barato</th>
                                <th class="px-4 py-2 font-medium text-right">Economia</th>
                                <th class="px-4 py-2 font-medium">Card</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($clientes as $c)
                                @php($mm = $c['r']['melhor'])
                                <tr class="border-b border-gray-100 {{ $sel && $sel['user']->id === $c['user']->id ? 'font-semibold' : '' }}">
                                    <td class="px-4 py-2">
                                        <a href="/app/admin/comparativo-planos?dias={{ $dias }}&user={{ $c['user']->id }}" data-link data-no-active class="text-blue-700 hover:underline">{{ $c['user']->name }}</a>
                                        <span class="text-gray-400">#{{ $c['user']->id }}</span>
                                    </td>
                                    <td class="px-4 py-2">{{ $c['r']['plano_atual'] }}</td>
                                    <td class="px-4 py-2 text-right">{{ $c['r']['consultas'] }}</td>
                                    <td class="px-4 py-2 text-right">{{ $brl($c['r']['gasto_gratuito']) }}</td>
                                    <td class="px-4 py-2">{{ $mm['nome'] ?? '—' }}</td>
                                    <td class="px-4 py-2 text-right">{{ $mm ? $brl($mm['economia']) : '—' }}</td>
                                    <td class="px-4 py-2">
                                        @if($c['mostraria'])
                                            <span class="text-white text-sm rounded px-1.5" style="background-color:#047857">apareceria</span>
                                        @else
                                            <span class="text-white text-sm rounded px-1.5" style="background-color:#6b7280">não</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>
