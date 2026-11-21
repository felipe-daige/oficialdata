{{-- Painéis de COBERTURA que os chips do catálogo abrem (CND Municipal, TRF, CEAT, ONR).

     Vive fora da tela de consulta porque o catálogo virou partial compartilhado: sem estes
     handlers globais (`window.abrirCoberturaTrf` e afins) o chip continua desenhado e não abre
     nada — clique morto, que é pior que chip ausente. Quem inclui `_catalogo-fontes` inclui este
     também.

     Autossuficiente de propósito: calcula a própria cobertura (só config, sem banco) em vez de
     depender de variável do controller. É o que permite a tela de monitoramento incluir os dois
     partials sem carregar dado que ela não usa para mais nada. --}}
@php
    // Cobertura da certidão unificada da Justiça Federal. "Unificada" não é "nacional": a 6ª Região
    // (MG) não entra, e o usuário procura a UF DELE — por isso lista pesquisável, não só tooltip.
    // Região NÃO coberta vem primeiro: no fim da lista ela nascia abaixo da dobra do painel
    // (altura travada em 560px) e o usuário precisava rolar justamente para achar a exceção.
    $coberturaTrf = collect(\App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte::coberturaPorRegiao())
        ->sortBy(fn ($dados) => $dados['coberta'] ? 1 : 0)
        ->all();
    $trfUfsCobertas = collect($coberturaTrf)->where('coberta', true)->sum(fn ($r) => count($r['ufs']));
    $trfUfsTotal = collect($coberturaTrf)->sum(fn ($r) => count($r['ufs']));

@endphp
{{-- Cobertura da CND Municipal: painel PRÓPRIO, num partial só dele. Os dois que viviam aqui —
     um por caminho de execução (provedor e prefeitura direta) — viraram um, porque para quem
     compra existe UMA CND Municipal e a pergunta é uma só: "a minha cidade entra?". Ver
     `autenticado.partials.cobertura-cnd-municipal`. --}}
@unless($somenteTrf ?? false)
    @include('autenticado.partials.cobertura-cnd-municipal')
@endunless

{{-- Modal de COBERTURA da certidão unificada da Justiça Federal. Mesmo problema da CND Municipal:
     o nome promete o país ("unificada"), a cobertura real é parcial (a 6ª Região / MG não entra) e
     o usuário só descobriria depois de pagar. Fonte única: CertidaoTrfFonte::coberturaPorRegiao().
     z-index e max-height INLINE pelo mesmo motivo do modal municipal: `z-[80]`/`max-h-*` são
     classes arbitrárias que o Tailwind v4 não emite se não existiam no source no build. --}}
{{-- Chrome canônico (`x-modal-painel`), igual aos demais painéis de cobertura. O `onclick` próprio
     com `stopPropagation` fica porque este painel abre a partir do card da fonte: sem parar o
     evento, o clique que fecha a cobertura MARCARIA a consulta (ele nasce dentro do `<label>`). --}}
<x-modal-painel id="cobertura-trf-modal" titulo="Cobertura da Justiça Federal" largura="42rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaTrf && window.fecharCoberturaTrf()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaTrf && window.fecharCoberturaTrf() }">
    <x-slot:subtitulo><span id="cobertura-trf-contador" class="font-semibold">{{ $trfUfsTotal }}</span>
        <span id="cobertura-trf-contador-rotulo">UFs listadas</span> · {{ $trfUfsCobertas }} cobertas (TRF1 a TRF5)</x-slot:subtitulo>

    <x-slot:corpo>

            {{-- Busca + legenda: fora da área rolável, para não sumir ao descer a lista --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/>
                    </svg>
                    <input type="search" id="cobertura-trf-busca" autocomplete="off"
                           placeholder="Buscar estado, UF ou região (ex.: SP, Bahia, TRF4)…"
                           oninput="window.filtrarCoberturaTrf&&window.filtrarCoberturaTrf(this.value)"
                           class="w-full rounded border border-gray-300 py-1.5 pl-8 pr-3 text-sm text-gray-800 placeholder-gray-400"
                           style="outline:none">
                </div>
                <p class="mt-2 flex items-center gap-1.5 text-sm text-gray-500">
                    <span class="inline-block h-2 w-2 flex-shrink-0 rounded-full" style="background-color:#f59e0b"></span>
                    Minas Gerais (TRF6) não entra na certidão unificada — nada é certificado lá.
                </p>
            </div>

            {{-- Lista: chips de UF agrupados por região (mesma forma do modal municipal). --}}
            <div class="flex-1 overflow-y-auto px-4 py-3" style="min-height:0">
                @foreach($coberturaTrf as $regiao => $dados)
                    <div class="cobertura-trf-regiao mb-3" data-regiao="{{ $regiao }}">
                        <p class="mb-1.5 flex items-center gap-1.5">
                            <x-logo-tribunal :sigla="$regiao" />
                            <span class="text-sm font-bold {{ $dados['coberta'] ? 'text-gray-700' : 'text-amber-700' }}">{{ $regiao }}</span>
                            <span class="cobertura-trf-contagem text-sm text-gray-500">{{ count($dados['ufs']) }}</span>
                            @unless($dados['coberta'])
                                <span class="text-sm font-semibold" style="color:var(--ui-tint-amber-text)">fora da certidão</span>
                            @endunless
                        </p>
                        @if($dados['nota'] !== '')
                            <p class="mb-1.5 text-sm leading-snug text-gray-500">{{ $dados['nota'] }}</p>
                        @endif
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($dados['ufs'] as $uf)
                                {{-- Cor inline por token `--ui-*` (nunca classe Tailwind de cor — regra do
                                     design system): o token troca no tema escuro, o hex fixo não. --}}
                                @php
                                    $estilo = $dados['coberta']
                                        ? ['bg' => 'var(--ui-surface-muted)', 'fg' => 'var(--ui-text-soft)', 'br' => 'var(--ui-border-soft)', 'ponto' => null]
                                        : ['bg' => 'var(--ui-tint-amber-bg)', 'fg' => 'var(--ui-tint-amber-text)', 'br' => 'var(--ui-tint-amber-border)', 'ponto' => '#f59e0b'];
                                @endphp
                                <span class="cobertura-trf-uf inline-flex items-center gap-1 rounded border px-2 py-1 text-sm leading-none"
                                      data-busca="{{ \Illuminate\Support\Str::ascii(mb_strtolower($uf['sigla'].' '.$uf['nome'].' '.$regiao)) }}"
                                      style="background-color:{{ $estilo['bg'] }};color:{{ $estilo['fg'] }};border-color:{{ $estilo['br'] }}"
                                      @unless($dados['coberta']) title="{{ $dados['nota'] }}" @endunless>
                                    @if($estilo['ponto'])
                                        <span class="inline-block h-1.5 w-1.5 flex-shrink-0 rounded-full" style="background-color:{{ $estilo['ponto'] }}"></span>
                                    @endif
                                    <span class="font-semibold">{{ $uf['sigla'] }}</span>
                                    <span class="text-gray-500">·</span>
                                    {{ $uf['nome'] }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <p id="cobertura-trf-vazio" class="hidden py-6 text-center text-sm text-gray-500">
                    Nenhum estado encontrado.<br>
                    <span class="text-sm">A certidão cobre {{ $trfUfsCobertas }} das {{ $trfUfsTotal }} UFs; Minas Gerais fica de fora.</span>
                </p>
            </div>

            {{-- Rodapé --}}
    </x-slot:corpo>

    <x-slot:rodape>
        <p class="text-sm leading-snug text-gray-500">Só processos cíveis. Região que não responder na hora da emissão fica de fora — as consultadas constam no PDF.</p>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaTrf && window.fecharCoberturaTrf()"
                       rotulo-cancelar="Fechar" class="justify-end mt-2" />
    </x-slot:rodape>
</x-modal-painel>
<script>
    // Handlers globais (onclick inline no chip): mesmo padrão cache-robusto do modal municipal —
    // funcionam sem o JS da página e sobrevivem à re-navegação SPA sem religar listener.
    window.abrirCoberturaTrf = function () {
        var m = document.getElementById('cobertura-trf-modal');
        if (! m) return;
        window.modalPainel('cobertura-trf-modal', true);
        var busca = document.getElementById('cobertura-trf-busca');
        if (busca) { busca.value = ''; window.filtrarCoberturaTrf(''); busca.focus(); }
    };
    window.fecharCoberturaTrf = function () {
        var m = document.getElementById('cobertura-trf-modal');
        if (! m) return;
        window.modalPainel('cobertura-trf-modal', false);
    };
    /**
     * Filtro da lista. Compara contra `data-busca`, que já vem SEM ACENTO do servidor (Str::ascii):
     * digitar "sao paulo" tem de achar "São Paulo"; "trf4" acha a região inteira. Região sem
     * nenhum match some inteira, para a lista não virar um monte de cabeçalho vazio.
     */
    window.filtrarCoberturaTrf = function (termo) {
        var alvo = String(termo || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        var visiveis = 0;
        document.querySelectorAll('#cobertura-trf-modal .cobertura-trf-regiao').forEach(function (grupo) {
            var n = 0;
            grupo.querySelectorAll('.cobertura-trf-uf').forEach(function (chip) {
                var bate = alvo === '' || (chip.getAttribute('data-busca') || '').indexOf(alvo) !== -1;
                // display INLINE, não a classe `hidden`: o chip é `inline-flex`, que vem DEPOIS de
                // `.hidden` no CSS buildado e vencia por ordem.
                chip.style.display = bate ? '' : 'none';
                if (bate) n++;
            });
            grupo.style.display = n === 0 ? 'none' : '';
            var cont = grupo.querySelector('.cobertura-trf-contagem');
            if (cont) cont.textContent = n;
            visiveis += n;
        });
        var contador = document.getElementById('cobertura-trf-contador');
        if (contador) contador.textContent = visiveis;
        // "1 UFs listadas" saltava aos olhos justamente na busca por uma UF, que é o uso normal.
        var rotulo = document.getElementById('cobertura-trf-contador-rotulo');
        if (rotulo) rotulo.textContent = visiveis === 1 ? 'UF listada' : 'UFs listadas';
        var vazio = document.getElementById('cobertura-trf-vazio');
        if (vazio) vazio.style.display = visiveis > 0 ? 'none' : 'block';
    };
    if (! window.__coberturaTrfEsc) {
        window.__coberturaTrfEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var m = document.getElementById('cobertura-trf-modal');
            if (m && ! m.classList.contains('hidden')) window.fecharCoberturaTrf();
        });
    }
</script>

{{-- Cobertura da CEAT: já nasceu como PARTIAL porque o /app/status mostra o mesmo painel — o TRT
     fora do ar é exatamente o que se procura naquela tela. Os painéis da CND e do TRF ainda vivem
     inline aqui em cima; migrar os dois é o próximo passo do mesmo caminho. --}}
@unless($somenteTrf ?? false)
@include('autenticado.partials.cobertura-ceat')

{{-- Cobertura do ONR: as duas fontes de cartório dividem o MESMO painel, que abre na aba do
     documento clicado — as coberturas são diferentes e o painel deixa comparar. --}}
@include('autenticado.partials.cobertura-onr')

{{-- Cobertura da PESQUISA PRÉVIA. Painel separado do de municípios de propósito: a prévia se pede
     por ESTADO e o documento por MUNICÍPIO — juntar os dois faria o cliente ler a cobertura de um
     serviço como se fosse a do outro.

     Virou partial pelo mesmo critério dos outros: passou a ter DOIS consumidores (`/app/bens` e
     esta vitrine). Enquanto tinha um, ficava inline na tela que o usava. --}}
@include('autenticado.partials.cobertura-previa-onr')

{{-- Cobertura da CERTIDÃO DE ÓBITO. Painel próprio pela mesma razão do da prévia: a granularidade
     é o ESTADO e o que muda por estado é o PREÇO — o emolumento do cartório varia ~10x entre AL e
     PA. Sem o painel, esse número só apareceria no checkout. --}}
@include('autenticado.partials.cobertura-certidao-obito')
@endunless
