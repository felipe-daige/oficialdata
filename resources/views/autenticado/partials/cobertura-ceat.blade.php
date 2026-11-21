{{-- Painel de COBERTURA da CEAT (TRT da sede). Partial porque DUAS telas precisam da mesma
     resposta: a vitrine (`/app/consultas`, antes de pagar) e o status (`/app/status`, quando a
     consulta não roda). Autossuficiente de propósito — quem inclui não precisa preparar variável.

     Fonte única: CeatTrtFonte::coberturaPorTrt(), a mesma que decide se a consulta roda. O painel
     mostra os três estados dela: atendido, fora do ar AGORA (volta sozinho) e sem CEAT (o
     tribunal nunca publicou o serviço).

     z-index e max-height INLINE: `z-[80]`/`max-h-*` são classes arbitrárias que o Tailwind v4 não
     emite se não existiam no source no build, e sem elas o painel nasce ATRÁS do #modal-consultas
     e cresce sem limite de altura. Cor em hex pelo mesmo motivo (v4 compila cor em oklch). --}}
@php
    // Exceção primeiro: no fim da lista ela nasce abaixo da dobra do painel, justo o item que o
    // usuário veio conferir. Sem CEAT (permanente) antes de fora do ar (temporário).
    $ordemEstado = ['sem_ceat' => 0, 'fora_do_ar' => 1, 'disponivel' => 2];
    $coberturaCeat = collect(\App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte::coberturaPorTrt())
        ->sortBy(fn ($dados, $trt) => [$ordemEstado[$dados['estado']] ?? 9, $trt])
        ->all();
    $resumoCeat = \App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte::resumoCobertura();

    // Paleta por estado, em tokens `--ui-*` (trocam no tema escuro; hex fixo ficava claro no escuro). `ponto` só existe na exceção: 24 bolinhas iguais não informam nada.
    $estiloCeat = [
        'disponivel' => ['bg' => 'var(--ui-surface-muted)', 'fg' => 'var(--ui-text-soft)', 'br' => 'var(--ui-border-soft)', 'ponto' => null, 'tarja' => null],
        'fora_do_ar' => ['bg' => 'var(--ui-tint-amber-bg)', 'fg' => 'var(--ui-tint-amber-text)', 'br' => 'var(--ui-tint-amber-border)', 'ponto' => '#f59e0b', 'tarja' => 'indisponível no momento'],
        'sem_ceat' => ['bg' => 'var(--ui-tint-red-bg)', 'fg' => 'var(--ui-tint-red-text)', 'br' => 'var(--ui-tint-red-border)', 'ponto' => '#dc2626', 'tarja' => 'não emite CEAT'],
    ];
@endphp
{{-- Chrome canônico (`x-modal-painel`): faixa navy, folha no celular, corpo rolável e rodapé fixo.
     O contador do cabeçalho acompanha o FILTRO (some com a busca), então conta o que está listado;
     a cobertura real fica no texto ao lado.

     🔴 `:fundo="false"` + `onclick` PRÓPRIO: na vitrine este painel abre POR CIMA do
     `#modal-consultas`, cujo backdrop fecha a qualquer clique fora do `.modal-panel`. Sem o
     `stopPropagation` no nó raiz, um clique aqui dentro fecharia os dois e levaria junto a seleção
     de consultas que o usuário montava. --}}
<x-modal-painel id="cobertura-ceat-modal" titulo="Qual TRT responde pela sede" largura="42rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaCeat && window.fecharCoberturaCeat()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaCeat && window.fecharCoberturaCeat() }">
    <x-slot:subtitulo><span id="cobertura-ceat-contador" class="font-semibold">{{ $resumoCeat['ufs'] }}</span>
        <span id="cobertura-ceat-contador-rotulo">UFs listadas</span> · {{ $resumoCeat['disponiveis'] }} atendidas agora</x-slot:subtitulo>

    <x-slot:corpo>
            {{-- Busca + legenda: fora da área rolável, para não sumir ao descer a lista --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/>
                    </svg>
                    <input type="search" id="cobertura-ceat-busca" autocomplete="off"
                           placeholder="Buscar estado, UF, TRT ou município de SP (ex.: Santos, BA, TRT15)…"
                           oninput="window.filtrarCoberturaCeat&&window.filtrarCoberturaCeat(this.value)"
                           class="w-full rounded border border-gray-300 py-1.5 pl-8 pr-3 text-sm text-gray-800 placeholder-gray-400"
                           style="outline:none">
                </div>
                <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-500">
                    <span class="flex items-center gap-1.5">
                        <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#dc2626"></span>
                        Piauí não emite CEAT
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#f59e0b"></span>
                        {{-- "Indisponível no momento" é o vocabulário do /app/status, onde este mesmo
                             painel abre: "fora do ar" e "degradado" nunca chegam ao usuário. --}}
                        @if($resumoCeat['fora_do_ar'] > 0)
                            {{ $resumoCeat['fora_do_ar'] }} UF{{ $resumoCeat['fora_do_ar'] === 1 ? '' : 's' }} com o TRT indisponível no momento — sem cobrança
                        @else
                            Nenhum TRT indisponível no momento
                        @endif
                    </span>
                </p>
            </div>

            {{-- Lista: chips de UF agrupados por TRT (mesma forma dos painéis da CND e do TRF). --}}
            <div class="flex-1 overflow-y-auto px-4 py-3" style="min-height:0">
                {{-- A frase do estado sai UMA vez por estado, no primeiro grupo dele (a lista vem
                     agrupada por estado): repetida em cada um dos TRTs fora do ar, empurrava os
                     tribunais que funcionam para baixo da terceira rolagem. A tarja de cada grupo
                     continua marcando quem é quem. --}}
                @php $avisoMostrado = []; @endphp
                @foreach($coberturaCeat as $trt => $dados)
                    @php $e = $estiloCeat[$dados['estado']] ?? $estiloCeat['disponivel']; @endphp
                    <div class="cobertura-ceat-trt mb-3" data-trt="{{ $trt }}">
                        <p class="mb-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                            <x-logo-tribunal :sigla="'TRT'.$trt" />
                            <span class="text-sm font-bold" style="color:{{ $dados['coberta'] ? 'var(--ui-text-soft)' : $e['fg'] }}">{{ $dados['rotulo'] }}</span>
                            {{-- Contagem do grupo: onde há lista de municípios é ELA que informa (o TRT2
                                 tem 1 UF e 46 municípios — "1" ali não dizia nada). --}}
                            <span class="cobertura-ceat-contagem text-sm tabular-nums text-gray-500">{{ $dados['municipios'] !== [] ? count($dados['municipios']) : count($dados['ufs']) }}</span>
                            @if($e['tarja'])
                                <span class="text-sm font-semibold" style="color:{{ $e['fg'] }}">{{ $e['tarja'] }}</span>
                            @endif
                        </p>
                        @if($dados['nota'] !== '')
                            <p class="mb-1.5 text-sm leading-relaxed text-gray-500">{{ $dados['nota'] }}</p>
                        @endif
                        @if($dados['aviso'] !== '' && ! isset($avisoMostrado[$dados['estado']]))
                            <p class="mb-1.5 text-sm leading-relaxed" style="color:{{ $e['fg'] }}">{{ $dados['aviso'] }}</p>
                            @php $avisoMostrado[$dados['estado']] = true; @endphp
                        @endif
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($dados['ufs'] as $uf)
                                {{-- `data-uf` é o que impede o contador de somar SP duas vezes: o estado
                                     aparece no TRT2 e no TRT15, mas continua sendo uma UF só. --}}
                                <span class="cobertura-ceat-uf inline-flex items-center gap-1 rounded border px-2.5 py-1.5 text-sm leading-tight"
                                      data-uf="{{ $uf['sigla'] }}"
                                      data-busca="{{ \Illuminate\Support\Str::ascii(mb_strtolower($uf['sigla'].' '.$uf['nome'].' '.$dados['rotulo'].' trt '.$trt)) }}"
                                      style="background-color:{{ $e['bg'] }};color:{{ $e['fg'] }};border-color:{{ $e['br'] }}">
                                    @if($e['ponto'])
                                        <span class="inline-block h-1.5 w-1.5 flex-shrink-0 rounded-full" style="background-color:{{ $e['ponto'] }}"></span>
                                    @endif
                                    <span class="font-semibold">{{ $uf['sigla'] }}</span>
                                    <span class="text-gray-500">·</span>
                                    {{ $uf['nome'] }}
                                </span>
                            @endforeach
                        </div>
                        {{-- Os 46 municípios do TRT2 em bloco próprio: são a resposta que SP procura, e
                             misturá-los aos chips de UF faria o estado sumir no meio de 46 cidades.
                             Também entram na busca — quem digita "Santos" quer ver TRT2 e nada mais. --}}
                        @if($dados['municipios'] !== [])
                            <div class="mt-1.5 flex flex-wrap gap-1">
                                @foreach($dados['municipios'] as $municipio)
                                    <span class="cobertura-ceat-municipio inline-flex items-center rounded border px-2 py-1 text-sm leading-tight"
                                          data-busca="{{ \Illuminate\Support\Str::ascii(mb_strtolower($municipio.' sp sao paulo '.$dados['rotulo'].' trt '.$trt)) }}"
                                          style="background-color:var(--ui-surface);color:var(--ui-text-muted);border-color:var(--ui-border-soft)">{{ $municipio }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
                {{-- Vazio que RESPONDE em vez de só dizer "nada encontrado": o interior de SP são 599
                     municípios que não cabem em lista, e é exatamente quem cai aqui ao buscar a
                     cidade dele (Campinas, Bauru, Franca…). --}}
                <p id="cobertura-ceat-vazio" class="hidden py-6 text-center text-sm text-gray-500">
                    Nenhum estado ou município do TRT2 com esse nome.<br>
                    <span class="text-sm">Se o município for de São Paulo e não estiver na lista do TRT2, quem responde é o <strong class="font-semibold text-gray-700">TRT15</strong> (interior, Vale do Paraíba e litoral norte).</span>
                </p>
            </div>

    </x-slot:corpo>

    <x-slot:rodape>
        <p class="text-sm leading-relaxed text-gray-500 mb-2">CEAT lista ações em andamento na região da sede. Para débito trabalhista no país inteiro, a certidão é a CNDT.</p>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaCeat && window.fecharCoberturaCeat()"
                       rotulo-cancelar="Fechar" class="justify-end" />
    </x-slot:rodape>
</x-modal-painel>
<script>
    // Handlers globais (onclick inline no chip): mesmo padrão cache-robusto dos painéis da CND e do
    // TRF — funcionam sem o JS da página e sobrevivem à re-navegação SPA sem religar listener.
    window.abrirCoberturaCeat = function () {
        var m = document.getElementById('cobertura-ceat-modal');
        if (! m) return;
        window.modalPainel('cobertura-ceat-modal', true);
        var busca = document.getElementById('cobertura-ceat-busca');
        if (busca) { busca.value = ''; window.filtrarCoberturaCeat(''); busca.focus(); }
    };
    window.fecharCoberturaCeat = function () {
        var m = document.getElementById('cobertura-ceat-modal');
        if (! m) return;
        // O componente devolve o scroll do corpo só quando NENHUM outro painel continua aberto.
        window.modalPainel('cobertura-ceat-modal', false);
    };
    /**
     * Filtro da lista. Compara contra `data-busca`, que já vem SEM ACENTO do servidor (Str::ascii):
     * digitar "sao bernardo" tem de achar "São Bernardo do Campo"; "trt15" acha o grupo inteiro.
     * TRT sem nenhum match some inteiro, para a lista não virar um monte de cabeçalho vazio.
     */
    window.filtrarCoberturaCeat = function (termo) {
        var alvo = String(termo || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        // Mapa, não contador: SP aparece no TRT2 e no TRT15, e somado virava 28 de 27 UFs.
        var ufsVisiveis = {};
        var municipiosVisiveis = 0;
        document.querySelectorAll('#cobertura-ceat-modal .cobertura-ceat-trt').forEach(function (grupo) {
            var casa = function (el) {
                var bate = alvo === '' || (el.getAttribute('data-busca') || '').indexOf(alvo) !== -1;
                // display INLINE, não a classe `hidden`: o chip é `inline-flex`, que vem DEPOIS de
                // `.hidden` no CSS buildado e vencia por ordem.
                el.style.display = bate ? '' : 'none';
                return bate;
            };
            var ufs = 0;
            grupo.querySelectorAll('.cobertura-ceat-uf').forEach(function (chip) {
                if (casa(chip)) { ufs++; ufsVisiveis[chip.getAttribute('data-uf')] = true; }
            });
            var municipios = 0;
            var temMunicipios = false;
            grupo.querySelectorAll('.cobertura-ceat-municipio').forEach(function (chip) {
                temMunicipios = true;
                if (casa(chip)) { municipios++; municipiosVisiveis++; }
            });
            grupo.style.display = (ufs + municipios) === 0 ? 'none' : '';
            var cont = grupo.querySelector('.cobertura-ceat-contagem');
            if (cont) cont.textContent = temMunicipios ? municipios : ufs;
        });
        var total = Object.keys(ufsVisiveis).length;
        var contador = document.getElementById('cobertura-ceat-contador');
        var rotulo = document.getElementById('cobertura-ceat-contador-rotulo');
        // Buscar "Santos" acha um MUNICÍPIO e nenhuma UF: com um resultado na tela, "0 UFs listadas"
        // fazia o painel parecer quebrado. O cabeçalho conta o que está aparecendo.
        // "1 UFs listadas" também some — o plural errado salta justo na busca por uma UF, o uso normal.
        if (total === 0 && municipiosVisiveis > 0) {
            if (contador) contador.textContent = municipiosVisiveis;
            if (rotulo) rotulo.textContent = municipiosVisiveis === 1 ? 'município listado' : 'municípios listados';
        } else {
            if (contador) contador.textContent = total;
            if (rotulo) rotulo.textContent = total === 1 ? 'UF listada' : 'UFs listadas';
        }
        var vazio = document.getElementById('cobertura-ceat-vazio');
        if (vazio) vazio.style.display = (total + municipiosVisiveis) > 0 ? 'none' : 'block';
    };
    if (! window.__coberturaCeatEsc) {
        window.__coberturaCeatEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var m = document.getElementById('cobertura-ceat-modal');
            if (m && ! m.classList.contains('hidden')) window.fecharCoberturaCeat();
        });
    }
</script>
