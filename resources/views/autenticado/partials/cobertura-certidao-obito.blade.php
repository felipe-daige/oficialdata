{{-- Painel de COBERTURA da Certidão de Óbito (CRC / ON-RCPN).

     Irmão do `cobertura-previa-imoveis.blade.php`, e pela mesma razão: a pergunta que traz o comprador
     ao chip não é "quantos estados?", é **"quanto vai me custar o meu?"**. O emolumento é do
     cartório e varia ~10x entre as pontas (R$ 18,60 em Alagoas, R$ 182,65 no Pará) — número que,
     escondido atrás de um tooltip, só aparece no checkout.

     🔴 Aqui NÃO há lista de cartórios, e a ausência é medida, não preguiça: a certidão sai da base
     nacional da CRC, que localiza o assento a partir de nome + UF + janela de data. Emprestar aqui
     o rol de serventias de outro serviço anunciaria uma cobertura que ESTE não provou ter — a
     mesma classe de erro do falso "nada consta".

     Fonte dos números: `config('crc.emolumentos_uf')`, medido no endpoint público de preço do
     portal em 2026-09-01, sem sessão e sem custo. Autossuficiente — quem inclui não prepara
     variável nenhuma.

     🔴 Tamanhos por classe de ESCALA, com PISO de 14px: apoio/rótulo/nota em `text-sm`,
     valor e nome em `text-base`. Tamanho arbitrário (`text-[NNpx]`) está
     proibido aqui — some do bundle sem `npm run build` e desrespeita o piso de legibilidade
     de `docs/plataforma/design-system/README.md`.

     27 linhas montadas no HTML mesmo, sem fetch. z-index e max-height INLINE, cor em hex: Tailwind
     v4 não emite classe arbitrária ausente do source no build, e compila cor para `oklch()`. --}}
@php
    $obUfs = collect(\App\Support\Consultas\EmolumentoCrc::ufsDisponiveis())
        ->map(fn (string $uf) => [
            'uf' => $uf,
            'nome' => \App\Support\Uf::nome($uf),
            'emolumento' => \App\Support\Consultas\EmolumentoCrc::paraUf($uf),
            // O que o visitante SEM PLANO paga: custo de origem + a margem mais cara da escada,
            // respeitando o piso em reais. É o número honesto de vitrine — quem tem assinatura
            // paga menos, e o card mostra o preço real depois de escolhida a UF.
            'preco' => (new \App\Services\Consultas\Fontes\Advocacia\CertidaoObitoFonte)
                ->precoPara(['uf' => $uf]),
        ])
        ->filter(fn ($x) => $x['emolumento'] !== null)
        ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)
        ->values();

    $obBusca = (float) config('crc.busca_reais', 0);
    $obMedidoEm = (string) config('crc.emolumentos_medidos_em', '');
    // 🔴 `Carbon::parse('')` devolve HOJE. Data ausente aparece como ausente — tabela de preço sem
    // data é afirmação sem prazo de validade, e é justamente isso que o campo existe para impedir.
    $obMedidoEmFmt = $obMedidoEm !== '' ? \Illuminate\Support\Carbon::parse($obMedidoEm)->format('d/m/Y') : '—';
@endphp
{{-- Chrome canônico (`x-modal-painel`): faixa navy, folha no celular, corpo rolável, rodapé fixo.

     🔴 `:fundo="false"` + `onclick` PRÓPRIO: este painel abre POR CIMA de outro modal (a vitrine e
     o card da fonte), e sem `stopPropagation` no nó raiz um clique aqui dentro fecharia os dois —
     no card da fonte ele ainda MARCARIA a consulta, porque o clique nasce dentro do `<label>`. --}}
<x-modal-painel id="cobertura-obito-modal" titulo="Quanto custa a certidão em cada estado" largura="42rem" :z="80"
                :fundo="false" fechar="window.fecharCoberturaObito && window.fecharCoberturaObito()"
                onclick="event.stopPropagation(); if (event.target === event.currentTarget) { window.fecharCoberturaObito && window.fecharCoberturaObito() }">
    <x-slot:subtitulo><span class="font-semibold">{{ $obUfs->count() }}</span> estados · cobertura nacional</x-slot:subtitulo>

    <x-slot:corpo>

            {{-- A pergunta que traz o usuário até aqui vem ANTES da lista: qual UF escolher, e por
                 que o preço muda tanto. --}}
            <div class="border-b border-gray-200 px-4 py-2.5">
                <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">
                    <strong>A UF é a do óbito, não a do domicílio atual.</strong> O assento fica no cartório
                    do lugar do falecimento ou do último domicílio (art. 77 da Lei 6.015/73) — quem morreu
                    em outro estado tem a certidão registrada lá.
                </p>
                <p class="mt-1.5 text-sm leading-relaxed text-gray-600">
                    O <strong class="text-gray-800">emolumento é do cartório</strong> e é repasse: ele varia por
                    tabela de custas estadual, e é por isso que o preço muda de estado para estado. A busca
                    do assento ({{ \App\Support\Dinheiro::brl($obBusca) }}) entra em todos.
                </p>
            </div>

            <div class="border-b border-gray-200 px-4 py-2.5">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/>
                    </svg>
                    <input type="search" id="cobertura-obito-busca" autocomplete="off"
                           placeholder="Buscar estado (ex.: Bahia, RJ)…"
                           oninput="window.filtrarCoberturaObito&&window.filtrarCoberturaObito(this.value)"
                           class="w-full rounded border border-gray-300 py-1.5 pl-8 pr-3 text-sm text-gray-800 placeholder-gray-400"
                           style="outline:none">
                </div>
                @if($obUfs->count() > 0)
                    <p class="mt-2 text-sm leading-relaxed text-gray-500">
                        Emolumento de {{ \App\Support\Dinheiro::brl($obUfs->min('emolumento')) }} a
                        {{ \App\Support\Dinheiro::brl($obUfs->max('emolumento')) }} —
                        <strong class="text-gray-700">o valor ao lado já é o total que você paga</strong>,
                        sem plano. Com assinatura, menos.
                    </p>
                @endif
            </div>

            <div id="cobertura-obito-lista" class="flex-1 overflow-y-auto px-4 py-2" style="min-height:0">
                <ul class="divide-y divide-gray-200">
                    @foreach($obUfs as $item)
                        <li class="cobertura-obito-linha flex items-center justify-between gap-3 py-3"
                            data-busca="{{ mb_strtolower($item['uf'].' '.$item['nome']) }}">
                            <span class="flex min-w-0 items-center gap-2">
                                <span class="inline-flex h-7 w-10 flex-shrink-0 items-center justify-center rounded text-sm font-semibold"
                                      style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)">{{ $item['uf'] }}</span>
                                <span class="min-w-0">
                                    <span class="block break-words text-base font-semibold text-gray-900">{{ $item['nome'] }}</span>
                                    <span class="block text-sm text-gray-500">
                                        emolumento {{ \App\Support\Dinheiro::brl($item['emolumento']) }}
                                        · busca {{ \App\Support\Dinheiro::brl($obBusca) }}
                                    </span>
                                </span>
                            </span>
                            <span class="flex-shrink-0 text-base font-semibold tabular-nums text-gray-900">
                                {{ $item['preco'] === null ? '—' : \App\Support\Dinheiro::brl($item['preco']) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p id="cobertura-obito-vazio" class="py-6 text-center text-sm text-gray-500" style="display:none">
                    Nenhum estado bate com a busca.
                </p>
            </div>

    </x-slot:corpo>

    <x-slot:rodape>
        <p class="text-sm leading-relaxed text-gray-500">
            Acervo indexado declarado só por <strong class="text-gray-700">SP (desde 1940)</strong> e
            <strong class="text-gray-700">PE (1976)</strong>; nos demais, óbito antigo pode exigir busca no
            cartório de origem. Emolumentos medidos em {{ $obMedidoEmFmt }}.
        </p>
        <x-acoes-modal fechar="event.stopPropagation(); window.fecharCoberturaObito && window.fecharCoberturaObito()"
                       rotulo-cancelar="Fechar" class="justify-end mt-2" />
    </x-slot:rodape>
</x-modal-painel>
<script>
    // Handlers globais (onclick inline nos botões): mesmo padrão dos outros painéis de cobertura —
    // funcionam sem o JS da página e sobrevivem à re-navegação SPA sem religar listener.
    (function () {
        window.abrirCoberturaObito = function () {
            var m = document.getElementById('cobertura-obito-modal');
            if (!m) { return; }
            window.modalPainel('cobertura-obito-modal', true);
            var busca = document.getElementById('cobertura-obito-busca');
            if (busca) { busca.focus(); }
        };

        window.fecharCoberturaObito = function () {
            var m = document.getElementById('cobertura-obito-modal');
            if (!m) { return; }
            window.modalPainel('cobertura-obito-modal', false);
        };

        window.filtrarCoberturaObito = function (termo) {
            termo = (termo || '').toLowerCase().trim();
            var visiveis = 0;
            document.querySelectorAll('.cobertura-obito-linha').forEach(function (linha) {
                var bate = termo === '' || (linha.getAttribute('data-busca') || '').indexOf(termo) !== -1;
                // `style.display` e não a classe `hidden`: `.flex` da própria linha está na MESMA
                // camada do Tailwind v4 e ganharia de `[hidden]`, deixando a linha visível depois
                // de filtrada — o defeito de [[feedback-tailwind4-button-cursor-e-hidden]].
                linha.style.display = bate ? '' : 'none';
                if (bate) { visiveis++; }
            });
            var vazio = document.getElementById('cobertura-obito-vazio');
            if (vazio) { vazio.style.display = visiveis === 0 ? '' : 'none'; }
        };
    })();
</script>
