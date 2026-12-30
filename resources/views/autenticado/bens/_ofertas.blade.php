@php
    /**
     * O próximo passo VENDÁVEL a partir de um bem — uma LINHA por oferta.
     *
     * 🔴 Por que existe (2026-09-05). O dossiê desenhava a oferta como botões cinza de contorno
     * enfileirados — "CCIR — o cadastro do imóvel no INCRA R$ 1,00", "Ver a matrícula 4528 assim
     * mesmo a partir de R$ 12,84" —, com o preço em cinza menor depois do rótulo e a explicação
     * escondida no `title`. Contorno cinza sobre branco é o vocabulário do "cancelar", não o do
     * "comprar"; e o rótulo não era um botão, era o TÍTULO do produto, apesar de
     * `OfertasPatrimonio` já publicar um `botao` ("Cotar certidão") que a tela nunca leu.
     *
     * ⚠️ A primeira correção passou do ponto: virou um CARD por oferta, com brasão de 34px,
     * parágrafo inteiro de explicação e bloco de preço em duas linhas. Três ofertas empilhadas
     * davam ~430px por bem no desktop e ~600px no celular — dentro de uma gaveta que existe
     * justamente para a linha do bem caber em UMA linha. Ficou grande, empilhado e pesado.
     *
     * O formato final é a mesma decisão em uma linha: nome à esquerda, preço e ação à direita.
     * O que saiu, e por quê:
     *
     * - **Brasão do órgão** — identifica, mas não decide. Quem abriu a gaveta de uma matrícula já
     *   sabe que matrícula sai de cartório. Foi para o `title`.
     * - **Parágrafo de explicação** — é descrição de CATÁLOGO, escrita para a vitrine de
     *   `/app/consultas`, onde o usuário está escolhendo a fonte. Aqui ele já escolheu o bem e
     *   quer o preço. Vai no `title`, e a tela de destino — que é quem cobra — repete tudo antes
     *   do débito.
     *
     * 🔴 O que NÃO saiu: `alerta` e `ressalva`. Os dois dizem que o clique pode queimar emolumento
     * que não estorna, e aviso de dinheiro não vira tooltip — `title` não existe em toque.
     * Continuam em texto, em âmbar, na linha de baixo.
     *
     * ⚠️ Nada aqui cobra. Toda oferta é link para `/app/consultas` com fonte e campos preenchidos
     * (`OfertasPatrimonio::url`); quem cota, checa saldo e debita é o painel à la carte. Texto,
     * preço, ressalva e rótulo do botão vêm TODOS do serviço — as duas telas que vendem a mesma
     * oferta precisam dizer a mesma coisa, e regra copiada é regra que diverge.
     *
     * Espera: $ofertas (list de `OfertasPatrimonio::paraBem`).
     */
    use App\Support\Dinheiro;

    $ofertas = $ofertas ?? [];

    /**
     * O verbo do botão. `Cotar` quando o preço é emolumento e só fecha no cartório escolhido;
     * `Pedir` quando o valor já é firme — a distinção que separa expectativa cumprida de
     * reclamação, e que "Consultar" sozinho apagaria.
     *
     * ⚠️ O `botao` estático do catálogo ("Cotar visualização", "Cotar certidão") NÃO manda aqui:
     * numa linha em que o nome do produto está a dois dedos do botão, ele é o mesmo verbo com o
     * nome repetido. O canvas continua usando o rótulo longo porque lá o botão fica em bloco
     * próprio, longe do título.
     *
     * 🔴 A exceção é o `botao` que o SERVIÇO reescreveu para ESTE bem — hoje só o "Cotar assim
     * mesmo" de quando o INCRA não confirma o registro. Ali o rótulo não repete o nome: ele
     * carrega a advertência, e a regra é que quem age lê o botão. `alerta` é o que marca esse
     * caso (`OfertasPatrimonio`), e é por ele que se pergunta.
     */
    $ofBotao = fn (array $o) => ($o['alerta'] ?? null) && ($o['botao'] ?? null)
        ? $o['botao']
        : ($o['preco_variavel'] ? 'Cotar' : 'Pedir');
@endphp

@if($ofertas !== [])
    {{-- Largura travada: a oferta é uma unidade de DECISÃO, não uma tabela. Solta num container de
         1440px, o nome ficava a 1.400px do botão — o olho atravessa a tela para juntar "o que é"
         com "quanto custa". --}}
    <h3 class="mt-5 text-base font-semibold text-gray-900">Aprofundar este bem</h3>
    <div class="mt-4 rounded border overflow-hidden max-w-3xl" style="border-color: var(--ui-border-soft)">
        @foreach($ofertas as $iOferta => $oferta)
            @php
                $ofTitulo = $oferta['rotulo'] ?? $oferta['titulo'];
                // Órgão + explicação no mesmo `title`: saem da linha e continuam a um hover de
                // distância.
                $ofDica = trim(implode(' - ', array_filter([
                    $oferta['orgao_nome'] ?? null,
                    $oferta['explicacao'] ?? null,
                ])));
            @endphp
            <div class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-4 {{ $iOferta > 0 ? 'border-t' : '' }}"
                 style="border-color: var(--ui-border-soft)">

                <span class="min-w-0 basis-full sm:basis-0 sm:flex-1 text-base font-semibold break-words"
                      style="color: var(--ui-text)" title="{{ $ofDica }}">{{ $ofTitulo }}</span>

                @if(($oferta['estado'] ?? null) === 'restrita')
                    <x-acesso-restrito :nome="$oferta['nome']" :oferta="$oferta" />
                @else
                    @if($oferta['sensivel'] ?? false)
                        <span class="shrink-0 px-1.5 py-0.5 rounded text-sm font-semibold"
                              style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)"
                              title="Fonte sensível: o painel pede a finalidade declarada antes de executar.">
                            Exige finalidade
                        </span>
                    @endif

                    @if (isset($oferta['cota']['rotulo']))
                        <x-selo-consumo :cota="$oferta['cota']" />
                    @else
                        <span class="shrink-0 text-sm tabular-nums" style="color: var(--ui-text-soft)">@if($oferta['preco_variavel'])<span class="text-sm" style="color: var(--ui-text-muted)">a partir de </span>@endif<span class="font-semibold" style="color: var(--ui-text)">{{ Dinheiro::brl($oferta['preco']) }}</span></span>
                    @endif

                    {{-- `data-no-active` obrigatório: o `setActiveLink` do `layout.js` varre todo
                         `[data-link]` que não seja `btn-*`, tira o `font-semibold` e pinta de cinza —
                         o rótulo branco deste botão azul nasceria cinza e sem peso.
                         Tailwind v4 não dá `cursor:pointer` a link-botão — vai explícito. --}}
                    <a href="{{ $oferta['url'] }}" data-link data-no-active
                       class="shrink-0 inline-flex items-center rounded px-4 py-2 text-sm font-semibold text-white cursor-pointer"
                       style="background-color: var(--ui-action-solido)" title="{{ $ofDica }}">
                        {{ $ofBotao($oferta) }}
                    </a>

                    {{-- 🔴 Aviso de dinheiro em TEXTO, largura total, embaixo da linha que ele governa.
                         Quem só lê depois de clicar já gastou. --}}
                    @if(($oferta['alerta'] ?? null) || ($oferta['ressalva'] ?? null))
                        <p class="w-full text-sm leading-relaxed" style="color: var(--ui-tint-amber-text)">@if($oferta['alerta'] ?? null)<strong>{{ $oferta['alerta'] }}.</strong> @endif{{ $oferta['ressalva'] }}</p>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
@endif
