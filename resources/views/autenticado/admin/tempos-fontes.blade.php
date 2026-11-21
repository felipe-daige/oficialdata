{{--
    Admin — Tempo por fonte (2026-09-25). Duas esperas diferentes, duas tabelas:
    a CHAMADA (ida e volta à origem, `fonte_chamadas`) e a ENTREGA das fontes de duas etapas (do
    pedido ao documento). Mediana primeiro: um timeout de 9 min dobra a média de uma fonte de 2 min.
    Ver docs/plataforma/camada-consultas/tempo-por-fonte.md.
--}}
@php
    use App\Support\Duracao;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Tempo por fonte</h1>
<x-admin.ajuda>
Quanto cada consulta demora na origem. A mediana é o "normalmente leva"; o p95 é o caso
                lento que ainda acontece. Falhas (timeout, erro de transporte) ficam fora da mediana e
                aparecem na última coluna com o tempo que custaram.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'tempos-fontes'])

        <div class="flex flex-wrap items-center gap-2 mb-4 text-sm" role="group" aria-label="Período">
            <span class="text-gray-500">Período:</span>
            @foreach($periodos as $p)
                <a data-admin-button="primary" href="/app/admin/fontes/tempos?dias={{ $p }}" data-link data-no-active
                   @if($p === $dias) aria-current="page" @endif
                   class="min-h-9 px-3 py-1.5 rounded inline-flex items-center {{ $p === $dias ? 'bg-gray-900 text-white font-semibold' : 'text-gray-600 hover:bg-gray-200' }}">{{ $p }} dias</a>
            @endforeach
        </div>

        <section class="bg-white rounded border border-gray-200 mb-6">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-base font-semibold text-gray-900">Chamada à origem</h2>
                <p class="text-sm text-gray-500 mt-0.5">Uma ida e volta: é o que o cliente espera na tela de processamento. Medido desde 25/09/2026.</p>
            </div>
            @if($chamadas === [])
                <p class="px-4 py-6 text-sm text-gray-500">Nenhuma chamada medida nos últimos {{ $dias }} dias.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-gray-500 text-left">
                            <tr class="border-b border-gray-200">
                                <th class="px-3 py-2.5">Fonte</th>
                                <th class="px-3 py-2.5 text-right">Chamadas</th>
                                <th class="px-3 py-2.5 text-right">Mediana</th>
                                <th class="px-3 py-2.5 text-right">Média</th>
                                <th class="px-3 py-2.5 text-right">p95</th>
                                <th class="px-3 py-2.5 text-right">Máximo</th>
                                <th class="px-3 py-2.5 text-right">Falhas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($chamadas as $l)
                                <tr class="border-b border-gray-100">
                                    <td class="px-3 py-2.5">
                                        <div class="font-medium text-gray-900">{{ $l['rotulo'] }}</div>
                                        <div class="text-gray-500 font-mono">{{ $l['no_catalogo'] ? $l['fonte'] : 'fora do catálogo' }} · {{ $l['provedor'] }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ $l['chamadas'] }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap font-semibold text-gray-900">{{ Duracao::humana($l['mediana_ms']) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ Duracao::humana($l['media_ms']) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ Duracao::humana($l['p95_ms']) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ Duracao::humana($l['max_ms']) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">
                                        @if($l['falhas'] > 0)
                                            <span style="color:#b45309">{{ $l['falhas'] }}</span>
                                            <span class="text-gray-500">· {{ Duracao::humana($l['falhas_media_ms']) }}</span>
                                        @else
                                            <span class="text-gray-500">0</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="bg-white rounded border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-base font-semibold text-gray-900">Entrega do documento (duas etapas)</h2>
                <p class="text-sm text-gray-500 mt-0.5">Do pedido aceito ao documento na mão — matrícula, certidões por protocolo, pesquisa prévia. Conta só o que foi entregue no período.</p>
            </div>
            @if($entregas === [])
                <p class="px-4 py-6 text-sm text-gray-500">Nenhuma entrega de duas etapas nos últimos {{ $dias }} dias.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-gray-500 text-left">
                            <tr class="border-b border-gray-200">
                                <th class="px-3 py-2.5">Fonte</th>
                                <th class="px-3 py-2.5 text-right">Entregues</th>
                                <th class="px-3 py-2.5 text-right">Mediana</th>
                                <th class="px-3 py-2.5 text-right">Média</th>
                                <th class="px-3 py-2.5 text-right">p95</th>
                                <th class="px-3 py-2.5 text-right">Máximo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($entregas as $l)
                                <tr class="border-b border-gray-100">
                                    <td class="px-3 py-2.5">
                                        <div class="font-medium text-gray-900">{{ $l['rotulo'] }}</div>
                                        <div class="text-gray-500 font-mono">{{ $l['fonte'] }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ $l['entregues'] }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap font-semibold text-gray-900">{{ Duracao::humana($l['mediana_s'] === null ? null : $l['mediana_s'] * 1000) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ Duracao::humana($l['media_s'] === null ? null : $l['media_s'] * 1000) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ Duracao::humana($l['p95_s'] === null ? null : $l['p95_s'] * 1000) }}</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ Duracao::humana($l['max_s'] === null ? null : $l['max_s'] * 1000) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Matrículas por UF (2026-11-13): "quanto demora no estado X?" — histórico inteiro, não o período acima. --}}
        <section class="bg-white rounded border border-gray-200 mt-6">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-base font-semibold text-gray-900">Matrículas por UF</h2>
                <p class="text-sm text-gray-500 mt-0.5">Histórico inteiro, do pedido aceito ao documento entregue. Mediana · p90 · entregas e data da última entrega. Inteiro teor também em horas úteis (prazo do cartório: 4 h úteis).</p>
            </div>
            @if($matriculas_uf === [])
                <p class="px-4 py-6 text-sm text-gray-500">Nenhuma matrícula entregue ainda.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-gray-500 text-left">
                            <tr class="border-b border-gray-200">
                                <th class="px-3 py-2.5">UF</th>
                                @foreach($servicos_matricula as $rotuloServico)
                                    <th class="px-3 py-2.5">{{ $rotuloServico }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($matriculas_uf as $linha)
                                <tr class="border-b border-gray-100 align-top">
                                    <td class="px-3 py-2.5 font-semibold text-gray-900">{{ $linha['uf'] }}</td>
                                    @foreach(array_keys($servicos_matricula) as $servico)
                                        @php $s = $linha['servicos'][$servico]; @endphp
                                        <td class="px-3 py-2.5 tabular-nums whitespace-nowrap">
                                            @if($s === null)
                                                <span class="text-gray-400">—</span>
                                            @else
                                                <div class="font-semibold text-gray-900">{{ Duracao::humana($s['mediana_s'] * 1000) }}</div>
                                                @if($s['mediana_uteis_min'] !== null)
                                                    <div class="text-gray-700">{{ Duracao::humana($s['mediana_uteis_min'] * 60000) }} úteis</div>
                                                @endif
                                                <div class="text-gray-500">p90 {{ Duracao::humana($s['p90_s'] * 1000) }} · {{ $s['entregues'] }} {{ $s['entregues'] === 1 ? 'entrega' : 'entregas' }}</div>
                                                <div class="text-gray-500">última entrega {{ $s['ultimo_em']->setTimezone('America/Sao_Paulo')->format('d/m/Y') }}</div>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>
