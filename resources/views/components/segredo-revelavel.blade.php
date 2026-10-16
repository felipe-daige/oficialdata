{{--
    Um segredo que JÁ ESTÁ na página: hoje, o segredo do webhook recém-gerado (flash).

    ⚠️ O token da API e o segredo do webhook já existentes NÃO usam este componente desde
    2026-10-15: lá o texto nem vem no HTML, é pedido sob senha (`apis/partials/campo-revelavel`,
    docs/plataforma/api/tela-tokens.md).

    Nasce MASCARADO e o dono revela no olho, como campo de senha. O motivo é a tela: ela é aberta com gente olhando, em
    compartilhamento de tela e em gravação de suporte, e o segredo ficava em texto claro dentro do
    quadro sem ninguém ter pedido. Copiar não exige revelar: o botão lê o `data-segredo-valor`,
    então o caminho normal é copiar e colar sem que o segredo chegue a ser desenhado.

    🔴 O mascarado é servido pelo SERVIDOR, não pintado por JS depois. Mascarar no `DOMContentLoaded`
    deixa o segredo visível no primeiro quadro — que é exatamente o quadro que a gravação pega.
    Como o preço disso é depender de JS para ver o valor, o `<noscript>` traz o texto em claro:
    segredo de uma vez só que fica inalcançável é pior do que segredo exposto.

    @param string $id            id do <code> — é por ele que o rótulo e os testes acham o valor
    @param string $valor         o segredo em claro
    @param string $rotulo        o que ele é, para leitor de tela ("Token da API")
--}}
@props([
    'id',
    'valor',
    'rotulo' => 'Segredo',
])

@php
    // A máscara imita o COMPRIMENTO do segredo. É a única pista que sobra de que existe algo ali
    // do tamanho certo — um punhado fixo de bolinhas parece campo vazio.
    $mascara = str_repeat('•', max(12, mb_strlen((string) $valor)));
@endphp

<div class="flex items-stretch gap-2" data-segredo>
    <code id="{{ $id }}"
          data-segredo-valor="{{ $valor }}"
          data-segredo-mascara="{{ $mascara }}"
          data-oculto="1"
          role="textbox"
          aria-readonly="true"
          aria-label="{{ $rotulo }}"
          class="flex-1 min-w-0 select-all text-sm leading-relaxed bg-white border border-gray-300 rounded px-2 py-2 font-mono break-all"
          style="color: var(--ui-text-muted); letter-spacing: 0.14em;">{{ $mascara }}</code>

    <button type="button"
            data-segredo-acao="revelar"
            aria-pressed="false"
            aria-label="Revelar {{ $rotulo }}"
            title="Revelar"
            class="shrink-0 min-h-11 px-3 py-2 text-sm font-semibold rounded cursor-pointer bg-white border border-gray-300"
            style="color: var(--ui-text-soft);">
        {{-- Dois traçados, um visível por vez: trocar o `d` de um <path> só faria o olho piscar. --}}
        <svg data-segredo-icone="revelar" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
             class="w-4 h-4" aria-hidden="true">
            <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
        <svg data-segredo-icone="ocultar" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
             class="w-4 h-4" aria-hidden="true" style="display: none;">
            <path d="M9.9 5.8A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-3.2 4"/>
            <path d="M6.3 7.9A17 17 0 0 0 2.5 12S6 18.5 12 18.5c1.5 0 2.8-.4 4-1"/>
            <path d="M10 10a2.8 2.8 0 0 0 4 4"/>
            <path d="M3.5 3.5 20.5 20.5"/>
        </svg>
    </button>

    <button type="button"
            data-segredo-acao="copiar"
            aria-label="Copiar {{ $rotulo }}"
            class="shrink-0 min-h-11 px-3 py-2 text-sm font-semibold text-white rounded cursor-pointer"
            style="background-color: var(--ui-action);">Copiar</button>
</div>

<noscript>
    <p class="text-sm leading-relaxed mt-2" style="color: var(--ui-tint-red-text);">
        Os botões acima dependem de JavaScript. Como este segredo só aparece uma vez, ele vai aqui em
        claro — selecione e copie antes de sair da página.
    </p>
    <code class="block text-sm leading-relaxed bg-white border border-gray-300 rounded px-2 py-2 mt-1 font-mono break-all select-all">{{ $valor }}</code>
</noscript>
