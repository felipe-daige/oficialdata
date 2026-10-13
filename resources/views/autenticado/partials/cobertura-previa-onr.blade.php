{{-- Painel de COBERTURA da Pesquisa Prévia do ONR (achar o imóvel pelo CPF/CNPJ).

     Irmão do `cobertura-registro-imoveis.blade.php`, e de propósito SEPARADO dele: são coberturas de granularidade
     diferente. O documento (matrícula/inteiro teor) se pede por MUNICÍPIO, e por isso aquele painel
     lista município. A prévia se pede por ESTADO — `IDEstado`, uma chamada e uma cobrança por UF —
     e varre todos os cartórios integrados dali.

     🔴 Por que aqui NÃO há lista de municípios: a origem não publica uma. Medido em 2026-08-19 na
     página pública de taxas (`ConsultaTaxas`): no serviço 6 (Pesquisa Prévia) o formulário troca o
     `ddlEstado` por `ddlEstadoPP` e **a cascata para no estado** — não existe `ddlCidade`, ao
     contrário dos serviços 1 e 3. Emprestar aqui a lista de municípios daqueles serviços seria
     anunciar cobertura que ESTE serviço não provou ter — a mesma classe de erro do falso "nada
     consta". Enquanto a origem não expuser o rol de cartórios com município, o painel responde o
     que é medido: UF, cartórios integrados, indisponíveis e emolumento.

     Fonte: `config('rpa.onr.cobertura_por_uf')`, medido no PNB (`RpaClient::cobertura()`, grátis).
     Autossuficiente — quem inclui não prepara variável nenhuma.

     São 27 linhas: montadas no HTML mesmo, sem o JSON+DOM do painel de municípios (que tinha 3.347
     entradas). z-index e max-height INLINE, cor em hex: Tailwind v4 não emite classe arbitrária que
     não existia no source no build, e compila cor para `oklch()`. --}}
@php
    $ppUfs = collect((array) config('rpa.onr.cobertura_por_uf', []))
        ->map(fn ($dado, $uf) => [
            'uf' => (string) $uf,
            'nome' => \App\Support\Uf::nome((string) $uf),
            'cartorios' => (int) ($dado['cartorios'] ?? 0),
            'indisponiveis' => (int) ($dado['indisponiveis'] ?? 0),
            // Valor 0 na origem (o MA veio assim) é DESCONHECIDO, nunca grátis.
            'valor' => (float) ($dado['valor'] ?? 0) > 0 ? (float) $dado['valor'] : null,
        ])
        ->filter(fn ($x) => $x['cartorios'] > 0)
        ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)
        ->values();

    $ppTotalCartorios = $ppUfs->sum('cartorios');
    $ppIndisponiveis = $ppUfs->sum('indisponiveis');
    $ppSemPreco = $ppUfs->whereNull('valor')->count();
    $ppComPreco = $ppUfs->whereNotNull('valor');
    $ppMedidoEm = (string) config('rpa.onr.cobertura_medida_em', '');
    $ppRegistroMinimo = (string) config('rpa.onr.registro_minimo', '1976-01-01');
    $ppNumero = fn (int $n) => number_format($n, 0, ',', '.');

    // Totais do rol nominal por UF, só para a linha dizer se aquele estado JÁ foi varrido. A lista
    // em si não vem no HTML — é buscada por UF quando alguém abre (`/app/bens/cartorios/{uf}`).
    $ppRol = collect(\App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDados()['ufs'])
        ->map(fn ($dado) => [
            'municipios' => count((array) ($dado['municipios'] ?? [])),
            'cartorios' => array_sum(array_map('count', (array) ($dado['municipios'] ?? []))),
        ]);

    // 🔴 `Carbon::parse('')` devolve HOJE. Data ausente tem de aparecer como ausente ("—"), nunca
    // como medição de hoje — é exatamente a promessa sem lastro que o `medido_em` existe para
    // impedir. Vale para as duas datas.
    $ppMedidoEmFmt = $ppMedidoEm !== '' ? \Illuminate\Support\Carbon::parse($ppMedidoEm)->format('d/m/Y') : '—';
    $ppRegistroMinimoFmt = $ppRegistroMinimo !== '' ? \Illuminate\Support\Carbon::parse($ppRegistroMinimo)->format('d/m/Y') : '—';

    $ppRodape = 'Só alcança registro a partir de '.$ppRegistroMinimoFmt
        .' (antes disso é transcrição, e fica fora)'
        .($ppIndisponiveis > 0 ? ', e '.$ppNumero($ppIndisponiveis).' cartórios estavam indisponíveis na medição' : '')
        .'.';
@endphp
{{-- Chrome canônico (`x-modal-painel`): faixa navy, folha no celular, corpo rolável, rodapé fixo.

     🔴 `:fundo="false"` + `onclick` PRÓPRIO: este painel abre POR CIMA de outro modal (a vitrine e
     o card da fonte), e sem `stopPropagation` no nó raiz um clique aqui dentro fecharia os dois —
     no card da fonte ele ainda MARCARIA a consulta, porque o clique nasce dentro do `<label>`. --}}
<x-modal-painel id="cobertura-previa-modal" titulo="Onde a busca prévia procura" largura="42rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaPrevia && window.fecharCoberturaPrevia()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaPrevia && window.fecharCoberturaPrevia() }">
    <x-slot:subtitulo><span class="font-semibold">{{ $ppComPreco->count() }}</span> UFs · {{ $ppNumero($ppComPreco->sum('cartorios')) }} cartórios integrados</x-slot:subtitulo>

    <x-slot:corpo>

            {{-- A pergunta que traz o usuário até aqui é "e o meu município?". A resposta vem ANTES
                 da lista, não em rodapé: a prévia não tem essa dimensão. --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">
                    <strong>A prévia é por estado, não por município.</strong> Escolha a UF e ela varre
                    <strong>todos os cartórios integrados</strong> dali. O município do imóvel não entra no pedido,
                    e a origem não publica quais serventias respondem por esse serviço.
                </p>
                <p class="mt-1.5 text-sm leading-relaxed text-gray-600">
                    Abra um estado para ver os <strong class="text-gray-800">cartórios de registro de imóveis por
                    município</strong>, medidos no portal do serviço de registro de imóveis. É a lista de quem atende o <strong>documento</strong>
                    (matrícula e inteiro teor) ali: referência do que existe no estado, não o rol da prévia.
                </p>
            </div>

            <div class="border-b border-gray-200 px-4 py-2.5">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/>
                    </svg>
                    <input type="search" id="cobertura-previa-busca" autocomplete="off"
                           placeholder="Buscar estado (ex.: Bahia, RJ)…"
                           oninput="window.filtrarCoberturaPrevia&&window.filtrarCoberturaPrevia(this.value)"
                           class="w-full rounded border border-gray-300 py-1.5 pl-8 pr-3 text-sm text-gray-800 placeholder-gray-400"
                           style="outline:none">
                </div>
                @if($ppComPreco->count() > 0)
                    <p class="mt-2 text-sm leading-relaxed text-gray-500">
                        Emolumento de {{ \App\Support\Dinheiro::brl($ppComPreco->min('valor')) }} a
                        {{ \App\Support\Dinheiro::brl($ppComPreco->max('valor')) }} por estado pesquisado —
                        <strong class="text-gray-700">cada UF é um pedido e uma cobrança</strong>.
                        @if($ppSemPreco > 0)
                            {{ $ppSemPreco }} {{ $ppSemPreco === 1 ? 'UF ainda não tem' : 'UFs ainda não têm' }}
                            preço confiável na origem.
                        @endif
                    </p>
                @endif
            </div>

            {{-- Lista --}}
            <div id="cobertura-previa-lista" class="flex-1 overflow-y-auto px-4 py-2" style="min-height:0">
                <ul class="divide-y divide-gray-200">
                    @foreach($ppUfs as $item)
                        <li class="cobertura-previa-linha py-1"
                            data-busca="{{ mb_strtolower($item['uf'].' '.$item['nome']) }}">
                            {{-- A linha inteira é o botão: alvo de clique de linha inteira acha quem
                                 procura no celular, e o chevron sozinho não anuncia que há mais. --}}
                            <button type="button" class="flex w-full items-center justify-between gap-3 py-1 text-left cursor-pointer"
                                    aria-expanded="false" aria-controls="cobertura-previa-uf-{{ $item['uf'] }}"
                                    onclick="event.stopPropagation();window.alternarCartoriosPrevia&&window.alternarCartoriosPrevia('{{ $item['uf'] }}')">
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="inline-flex h-7 w-10 flex-shrink-0 items-center justify-center rounded text-sm font-semibold"
                                          style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)">{{ $item['uf'] }}</span>
                                    <span class="min-w-0">
                                        <span class="block break-words text-base font-semibold text-gray-900">{{ $item['nome'] }}</span>
                                        <span class="block text-sm text-gray-500">
                                            {{ $ppNumero($item['cartorios']) }} cartórios integrados
                                            @if($item['indisponiveis'] > 0)
                                                · <span style="color: var(--ui-tint-amber-text)">{{ $item['indisponiveis'] }} fora do ar na medição</span>
                                            @endif
                                            @if(isset($ppRol[$item['uf']]))
                                                · <span class="text-gray-500">{{ $ppNumero($ppRol[$item['uf']]['cartorios']) }} no portal, em {{ $ppNumero($ppRol[$item['uf']]['municipios']) }} municípios</span>
                                            @else
                                                · <span class="text-gray-500">rol ainda não medido</span>
                                            @endif
                                        </span>
                                    </span>
                                </span>
                                <span class="flex flex-shrink-0 items-center gap-1.5">
                                    <span class="text-base tabular-nums {{ $item['valor'] === null ? 'text-gray-500' : 'font-semibold text-gray-800' }}">
                                        {{ $item['valor'] === null ? 'preço a confirmar' : \App\Support\Dinheiro::brl($item['valor']) }}
                                    </span>
                                    <svg class="cobertura-previa-chevron h-3.5 w-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </span>
                            </button>

                            {{-- Conteúdo buscado sob demanda (uma requisição por UF, guardada em
                                 memória): o rol nominal são ~3,5 mil serventias e não cabe no HTML
                                 de uma tela que a maioria abre sem expandir estado nenhum. --}}
                            <div id="cobertura-previa-uf-{{ $item['uf'] }}" class="hidden pb-2 pl-10 pr-1"></div>
                        </li>
                    @endforeach
                </ul>
                <p id="cobertura-previa-vazio" class="py-6 text-center text-sm text-gray-500" style="display:none">
                    Nenhum estado bate com a busca.
                </p>
            </div>

            {{-- Rodapé --}}
    </x-slot:corpo>

    <x-slot:rodape>
        <p class="text-sm leading-relaxed text-gray-500">
            {{ $ppRodape }} Medido na origem em {{ $ppMedidoEmFmt }}.
        </p>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaPrevia && window.fecharCoberturaPrevia()"
                       rotulo-cancelar="Fechar" class="justify-end mt-2" />
    </x-slot:rodape>
</x-modal-painel>
<script>
    // Handlers globais (onclick inline nos botões): mesmo padrão do painel de municípios — funcionam
    // sem o JS da página e sobrevivem à re-navegação SPA sem religar listener.
    (function () {
        window.abrirCoberturaPrevia = function () {
            var m = document.getElementById('cobertura-previa-modal');
            if (!m) { return; }
            window.modalPainel('cobertura-previa-modal', true);
            var busca = document.getElementById('cobertura-previa-busca');
            if (busca) { busca.focus(); }
        };

        window.fecharCoberturaPrevia = function () {
            var m = document.getElementById('cobertura-previa-modal');
            if (!m) { return; }
            window.modalPainel('cobertura-previa-modal', false);
        };

        // Cache em memória por UF: reabrir um estado não repete a requisição, e o painel é
        // reinjetado a cada navegação SPA — o objeto morre junto com a view, que é o certo (o
        // snapshot muda quando a varredura roda).
        var cartorios = {};

        var escapar = function (texto) {
            var d = document.createElement('div');
            d.textContent = texto == null ? '' : String(texto);
            return d.innerHTML;
        };

        var pintarCartorios = function (uf, dados) {
            var caixa = document.getElementById('cobertura-previa-uf-' + uf);
            if (!caixa) { return; }

            if (!dados || !dados.municipios || dados.municipios.length === 0) {
                // 🔴 "Não medido" e "não tem cartório" são respostas DIFERENTES. A varredura é por
                // UF e leva horas; dizer "nenhum cartório" para estado ainda não varrido seria
                // inventar ausência — o mesmo defeito do falso "nada consta".
                caixa.innerHTML = '<p class="text-sm text-gray-500">Esta UF ainda não foi medida no portal. '
                    + 'A busca prévia continua alcançando os cartórios integrados declarados acima.</p>';
                return;
            }

            var linhas = dados.municipios.map(function (m) {
                return '<div class="flex gap-2 py-1">'
                    + '<span class="w-40 flex-shrink-0 break-words text-sm font-semibold text-gray-700">' + escapar(m.municipio) + '</span>'
                    + '<span class="text-sm text-gray-500">' + m.cartorios.map(escapar).join(' · ') + '</span>'
                    + '</div>';
            }).join('');

            var medido = dados.medido_em
                ? new Date(dados.medido_em + 'T00:00:00').toLocaleDateString('pt-BR')
                : '—';

            caixa.innerHTML =
                '<p class="mb-1 text-sm leading-relaxed" style="color:var(--ui-tint-amber-text)">'
                + '<strong>' + dados.total_cartorios + ' cartórios em ' + dados.total_municipios + ' municípios</strong> — '
                + 'medidos na cascata do serviço de registro de imóveis (serviço de certidão), que é quem atende o DOCUMENTO no município. '
                + 'A prévia varre os cartórios integrados ao PNB, e a origem não publica esse rol: os números são '
                + 'próximos, mas são medições diferentes.</p>'
                + '<div class="max-h-56 overflow-y-auto rounded border border-gray-200 px-2 py-1">' + linhas + '</div>'
                + '<p class="mt-1 text-sm text-gray-500">Medido no portal em ' + medido + '.</p>';
        };

        window.alternarCartoriosPrevia = function (uf) {
            var caixa = document.getElementById('cobertura-previa-uf-' + uf);
            if (!caixa) { return; }

            var botao = caixa.parentElement ? caixa.parentElement.querySelector('button') : null;
            var chevron = botao ? botao.querySelector('.cobertura-previa-chevron') : null;

            if (!caixa.classList.contains('hidden')) {
                caixa.classList.add('hidden');
                if (botao) { botao.setAttribute('aria-expanded', 'false'); }
                if (chevron) { chevron.style.transform = ''; }
                return;
            }

            caixa.classList.remove('hidden');
            if (botao) { botao.setAttribute('aria-expanded', 'true'); }
            if (chevron) { chevron.style.transform = 'rotate(180deg)'; }

            if (cartorios[uf]) { pintarCartorios(uf, cartorios[uf]); return; }

            caixa.innerHTML = '<p class="text-sm text-gray-500">Carregando cartórios…</p>';

            fetch('/app/bens/cartorios/' + encodeURIComponent(uf), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (dados) {
                    if (dados) { cartorios[uf] = dados; }
                    pintarCartorios(uf, dados);
                })
                .catch(function () {
                    // Falha de rede não pode virar "não tem cartório" — diz o que é.
                    caixa.innerHTML = '<p class="text-sm" style="color:var(--ui-tint-amber-text)">Não consegui carregar a lista agora. Tente de novo.</p>';
                });
        };

        window.filtrarCoberturaPrevia = function (termo) {
            var alvo = (termo || '').toLowerCase().trim();
            var visiveis = 0;
            document.querySelectorAll('#cobertura-previa-lista .cobertura-previa-linha').forEach(function (linha) {
                var bate = alvo === '' || (linha.dataset.busca || '').indexOf(alvo) !== -1;
                // `style.display`, não o atributo `hidden`: em Tailwind v4 `[hidden]` perde a
                // especificidade para as classes de display e a linha continuaria visível.
                linha.style.display = bate ? '' : 'none';
                if (bate) { visiveis++; }
            });
            var vazio = document.getElementById('cobertura-previa-vazio');
            if (vazio) { vazio.style.display = visiveis === 0 ? '' : 'none'; }
        };

        // Uma vez só, no documento: o modal é reinjetado a cada navegação SPA e um listener por
        // render viraria N handlers para a mesma tecla.
        if (!window.__coberturaPreviaEsc) {
            window.__coberturaPreviaEsc = true;
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') { return; }
                var m = document.getElementById('cobertura-previa-modal');
                if (m && !m.classList.contains('hidden')) { window.fecharCoberturaPrevia(); }
            });
        }
    })();
</script>
