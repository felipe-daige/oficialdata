{{-- Classe de valor arbitrário do Tailwind só existe no CSS se o build a tiver visto; esta tela
     é nova e o `public/build/` não está no git. Grid próprio em `<style>` evita depender de um
     `npm run build` para a página não sair como HTML cru. --}}
<style>
    .admin-mapas-grade { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; }
    @media (min-width: 1024px) {
        .admin-mapas-grade { grid-template-columns: minmax(0, 1fr) 320px; }
    }
</style>

@php
    // 🔴 Cor por VALOR de hex, nunca classe Tailwind de cor em background de badge (Tailwind v4
    // compila para oklch() e não renderiza em todos os browsers) — regra do design system.
    $corDe = function (float $pct) {
        if ($pct >= 90) { return '#991b1b'; }
        if ($pct >= 70) { return '#b45309'; }
        return '#166534';
    };
    $pctTeto = $teto > 0 ? min(100, round($custoMes / $teto * 100, 1)) : 0.0;
    $picoDia = collect($porDia)->max('chamadas') ?: 1;
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Mapas e geolocalização</h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    Gasto da OficialData na API do Google Maps. Custo NOSSO — não passa pelo saldo do cliente.
                </p>
            </div>
            <form method="GET" action="/app/admin/mapas" class="shrink-0">
                <label for="mes" class="sr-only">Mês</label>
                <select id="mes" name="mes" onchange="this.form.submit()"
                        class="text-xs border border-gray-300 rounded px-2 py-1.5 bg-white">
                    @foreach($meses as $chave => $rotulo)
                        <option value="{{ $chave }}" @selected($mes->format('Y-m') === $chave)>{{ ucfirst($rotulo) }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'mapas'])

        @if(session('status'))
            <div class="mb-4 rounded border px-4 py-3 text-sm" style="background-color:var(--ui-tint-green-bg); border-color:var(--ui-tint-green-border); color:var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        {{-- Estado do recurso: sem isto, "0 chamadas" é indistinguível de "está desligado". --}}
        @if(!$ativo || !$chaveWeb || !$chaveServidor || $tetoAtingido)
            <div class="mb-4 rounded border px-4 py-3 text-sm space-y-1"
                 style="background-color:var(--ui-tint-amber-bg); border-color:var(--ui-tint-amber-border); color:var(--ui-tint-amber-text)">
                @unless($ativo)
                    <p><strong>Prévia desligada</strong> (<code>MAPAS_ATIVO=false</code>). Nenhuma imagem é emitida.</p>
                @endunless
                @unless($chaveWeb)
                    <p><strong>Sem chave web.</strong> Nenhuma imagem pode ser servida.</p>
                @endunless
                @unless($chaveServidor)
                    <p>
                        <strong>Sem chave de servidor.</strong> A geocodificação cai só no BrasilAPI, cuja
                        precisão é sempre o centro do CEP — e nessa precisão <strong>nenhuma fachada aparece</strong>,
                        porque a foto seria de outro imóvel. Só o satélite funciona.
                    </p>
                @endunless
                @if($tetoAtingido)
                    <p><strong>Teto do mês atingido.</strong> A prévia parou de emitir imagem; o nó de localização voltou a ser texto.</p>
                @endif
            </div>
        @endif

        <section class="grid grid-cols-1 gap-4 mb-4 admin-mapas-grade">
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                    <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Consumo do mês por API</h2>
                </div>
                <div class="p-4 sm:p-5 space-y-4">
                    @foreach($resumo as $tipo => $linha)
                        <div>
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                                <span class="text-sm font-semibold text-gray-800">{{ $linha['rotulo'] }}</span>
                                <span class="text-xs text-gray-500">
                                    {{ number_format($linha['usadas'], 0, ',', '.') }}
                                    @if($linha['gratis'])
                                        chamadas · <span style="color:var(--ui-tint-green-text)">sem cobrança</span>
                                    @else
                                        / {{ number_format($linha['franquia'], 0, ',', '.') }} da franquia
                                        · <strong>R$ {{ number_format($linha['custo'], 2, ',', '.') }}</strong>
                                    @endif
                                </span>
                            </div>
                            @unless($linha['gratis'])
                                <div class="mt-1.5 h-2 rounded-full overflow-hidden" style="background-color:var(--ui-surface-strong)">
                                    <div class="h-full rounded-full" style="width:{{ $linha['percentual'] }}%; background-color:{{ $corDe($linha['percentual']) }}"></div>
                                </div>
                                <p class="mt-1 text-[11px] text-gray-500">
                                    {{ number_format($linha['restantes'], 0, ',', '.') }} restantes na franquia deste mês
                                    ({{ $linha['percentual'] }}% usada).
                                </p>
                            @endunless
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                    <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Teto de gasto mensal</h2>
                </div>
                <div class="p-4 sm:p-5">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Estimado neste mês</p>
                    <p class="mt-0.5 text-2xl font-bold text-gray-900">R$ {{ number_format($custoMes, 2, ',', '.') }}</p>

                    @if($teto > 0)
                        <div class="mt-2 h-2 rounded-full overflow-hidden" style="background-color:var(--ui-surface-strong)">
                            <div class="h-full rounded-full" style="width:{{ $pctTeto }}%; background-color:{{ $corDe($pctTeto) }}"></div>
                        </div>
                        <p class="mt-1 text-[11px] text-gray-500">{{ $pctTeto }}% de R$ {{ number_format($teto, 2, ',', '.') }}</p>
                    @else
                        <p class="mt-1 text-[11px]" style="color:var(--ui-tint-amber-text)">Sem teto: o gasto não tem freio.</p>
                    @endif

                    <form method="POST" action="/app/admin/mapas/teto" class="mt-4">
                        @csrf
                        <label for="teto_mensal_reais" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide">
                            Teto mensal (R$)
                        </label>
                        <input type="number" step="0.01" min="0" max="100000" id="teto_mensal_reais" name="teto_mensal_reais"
                               value="{{ old('teto_mensal_reais', $teto) }}"
                               class="mt-1 w-full text-sm border border-gray-300 rounded px-2 py-1.5">
                        @error('teto_mensal_reais')
                            <p class="mt-1 text-[11px]" style="color:var(--ui-tint-red-text)">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-[11px] text-gray-500">
                            Atingido o teto, a prévia para de emitir imagem e o nó de localização volta a ser
                            texto. <strong>0 desliga o freio.</strong>
                        </p>
                        <button type="submit"
                                class="mt-2 w-full text-xs font-semibold text-white rounded px-3 py-2 cursor-pointer"
                                style="background-color:var(--ui-action)">Salvar teto</button>
                    </form>
                </div>
            </div>
        </section>

        <section class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Curva do mês</h2>
            </div>
            <div class="p-4 sm:p-5 overflow-x-auto">
                @if($porDia === [])
                    <p class="text-sm text-gray-500">Nenhuma chamada registrada neste mês.</p>
                @else
                    {{-- Barras em CSS puro: o número acumulado esconde o que interessa (gasto que
                         dobra de um dia para o outro), e uma curva não justifica carregar biblioteca. --}}
                    <div class="flex items-end gap-1" style="height:120px; min-width:420px">
                        @foreach($porDia as $ponto)
                            <div class="flex-1 flex flex-col justify-end h-full"
                                 title="{{ \Carbon\Carbon::parse($ponto['dia'])->format('d/m') }} — {{ $ponto['chamadas'] }} chamadas · R$ {{ number_format($ponto['custo'], 2, ',', '.') }}">
                                <div class="rounded-t" style="height:{{ max(2, round($ponto['chamadas'] / $picoDia * 100)) }}%; background-color:var(--ui-action)"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-1 flex justify-between text-[10px] text-gray-400">
                        <span>{{ \Carbon\Carbon::parse($porDia[0]['dia'])->format('d/m') }}</span>
                        <span>{{ \Carbon\Carbon::parse(end($porDia)['dia'])->format('d/m') }}</span>
                    </div>
                @endif
            </div>
        </section>

        {{-- 🔴 A ressalva não é rodapé decorativo: um número que se apresenta como fatura, e não
             bate com ela, custa mais confiança do que número nenhum. --}}
        <section class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">O quanto este número vale</h2>
            </div>
            <div class="p-4 sm:p-5 text-sm text-gray-600 space-y-2">
                <p>
                    <strong>É estimativa, não fatura.</strong> O Google não declara preço na resposta — o valor
                    vem da tabela pública convertida a R$ {{ number_format($cambio, 2, ',', '.') }} por dólar.
                    A autoridade é o console de faturamento do Google.
                </p>
                <p>
                    <strong>A imagem é baixada pelo navegador.</strong> O servidor conta o que EMITE, não o que
                    foi baixado: uma prévia servida é pelo menos uma imagem paga, mas o preview do painel só
                    custa se alguém abriu o painel. O número é o teto do que pode ter sido cobrado.
                </p>
                <p>
                    <strong>Dentro da franquia, R$ 0,00 é fato.</strong> A franquia do Google é por API e por mês,
                    e aplicada em crédito — o que a torna a única parte deste cálculo que pode divergir para
                    mais na virada do mês.
                </p>
                <p class="text-[11px] text-gray-500">
                    Fachada {{ $fachadaAtiva ? 'ligada' : 'desligada' }} (<code>MAPAS_FACHADA_ATIVA</code>).
                    Ledger em <code>provedor_custos</code>, provedor <code>google_maps</code>.
                </p>
            </div>
        </section>
    </div>
</div>
