@props([
    // Código de `config('orgaos.sistemas')` (pje, eproc, esaj, projudi...). Desconhecido não renderiza.
    'codigo' => null,
    // Texto curto depois do nome, como as instâncias ("1ª e 2ª instância").
    'detalhe' => null,
    // Linha de tabela: moldura e selo menores, sem esticar na coluna flex.
    'compacto' => false,
    // Só a moldura com o logo, para quem monta o próprio rótulo (filtro do modal de cobertura).
    'somenteMarca' => false,
])
@php
    $sistema = \App\Support\Monitoramento\SistemaProcessual::info($codigo);
@endphp
@once
<style>
    /* Selo do sistema do tribunal. Uniforme por construção (2026-10-25): toda marca ocupa a MESMA
       moldura branca de 48×24, com o logo contido nela; sem logo, o ícone neutro de tribunal. O nome
       tem largura mínima para que as instâncias de selos empilhados comecem na mesma coluna.
       A moldura pinta pela classe, nunca por `style=` inline: o retrofit do tema escuro troca
       `background:#fff` inline por cinza. */
    .sistema-selo { display: inline-flex; align-items: center; gap: 8px; min-height: 30px; padding: 2px 10px 2px 2px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text); font-size: 14px; line-height: 1.3; white-space: nowrap; max-width: 100%; }
    .sistema-marca { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; box-sizing: border-box; width: 48px; height: 24px; padding: 2px 4px; border: 1px solid var(--ui-border-soft, var(--ui-border)); border-radius: 4px; background: #ffffff; color: #475569; }
    .sistema-marca img { display: block; max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; }
    .sistema-marca svg { width: 16px; height: 16px; }
    .sistema-selo__nome { min-width: 3.6em; font-weight: 600; }
    .sistema-selo__detalhe { color: var(--ui-text-soft); white-space: normal; }
    .sistema-selo--compacto { align-self: flex-start; min-height: 24px; gap: 6px; padding: 1px 8px 1px 1px; }
    .sistema-selo--compacto .sistema-marca { width: 40px; height: 20px; padding: 2px 3px; }
    .sistema-selo--compacto .sistema-selo__nome { min-width: 0; }
    [data-theme="dark"] [data-logo-sistema] { border-color: transparent; box-shadow: 0 1px 3px var(--ui-shadow), inset 0 1px 0 rgba(255, 255, 255, .55); }
</style>
@endonce
@if($sistema)
    @php
        // Decorativa: o nome ao lado identifica o sistema.
        $marca = '<span class="sistema-marca" data-logo-sistema aria-hidden="true">'
            .($sistema['logo']
                // `?v=` pela data do arquivo: o servidor manda imagem com cache de 1 ano
                // `immutable`, e a troca do PJe/e-SAJ branco pela versão colorida ficou presa no
                // navegador (só o "e" laranja aparecia na moldura branca).
                ? '<img src="'.e(asset($sistema['logo']).'?v='.@filemtime(public_path($sistema['logo']))).'" alt="" decoding="async">'
                : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h18M12 3l9 5H3l9-5ZM5 10v8m4.67-8v8m4.66-8v8M19 10v8M3 21h18"/></svg>')
            .'</span>';
    @endphp
    @if($somenteMarca)
        {!! $marca !!}
    @else
        <span {{ $attributes->class(['sistema-selo', 'sistema-selo--compacto' => $compacto]) }}
              data-sistema="{{ $sistema['codigo'] }}" title="{{ $sistema['nome'] }}">
            {!! $marca !!}
            <span class="sistema-selo__nome">{{ $sistema['rotulo'] }}</span>
            @if($detalhe)<span class="sistema-selo__detalhe">{{ $detalhe }}</span>@endif
        </span>
    @endif
@endif
