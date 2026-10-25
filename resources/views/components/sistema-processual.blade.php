@props([
    // Código de `config('orgaos.sistemas')` (pje, eproc, esaj, projudi...). Desconhecido não renderiza.
    'codigo' => null,
    // Texto curto depois do nome, como as instâncias ("1ª e 2ª instância").
    'detalhe' => null,
    // Linha de tabela: placa e selo menores, sem esticar na coluna flex.
    'compacto' => false,
])
@php
    $sistema = \App\Support\Monitoramento\SistemaProcessual::info($codigo);
@endphp
@once
<style>
    /* Selo do sistema do tribunal: placa do logo + nome. A placa pinta por `--logo-fundo` (nunca
       `background:#fff` literal no style, que o retrofit do tema escuro troca por cinza). */
    .sistema-selo { display: inline-flex; align-items: center; gap: 6px; min-height: 28px; padding: 2px 8px 2px 2px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text); font-size: 14px; line-height: 1.3; white-space: nowrap; max-width: 100%; }
    .sistema-selo--sem-logo { padding-left: 8px; }
    .sistema-selo__logo { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; height: 24px; padding: 2px 4px; border-radius: 4px; background: var(--logo-fundo); }
    .sistema-selo__logo img { display: block; height: 20px; width: auto; }
    .sistema-selo__nome { font-weight: 600; }
    .sistema-selo__detalhe { color: var(--ui-text-soft); white-space: normal; }
    .sistema-selo--compacto { align-self: flex-start; min-height: 24px; gap: 5px; padding: 1px 7px 1px 1px; }
    .sistema-selo--compacto.sistema-selo--sem-logo { padding-left: 7px; }
    .sistema-selo--compacto .sistema-selo__logo { height: 20px; padding: 2px 3px; }
    .sistema-selo--compacto .sistema-selo__logo img { height: 16px; }
    [data-theme="dark"] [data-logo-sistema] { box-shadow: 0 1px 3px var(--ui-shadow), inset 0 1px 0 rgba(255, 255, 255, .55); }
</style>
@endonce
@if($sistema)
    <span {{ $attributes->class(['sistema-selo', 'sistema-selo--sem-logo' => ! $sistema['logo'], 'sistema-selo--compacto' => $compacto]) }}
          data-sistema="{{ $sistema['codigo'] }}" title="{{ $sistema['nome'] }}">
        @if($sistema['logo'])
            {{-- Decorativo: o nome ao lado identifica o sistema. --}}
            <span class="sistema-selo__logo" data-logo-sistema aria-hidden="true" style="--logo-fundo: {{ $sistema['fundo'] }}">
                <img src="{{ asset($sistema['logo']) }}" alt="" height="20" @if($sistema['largura']) width="{{ $sistema['largura'] }}" @endif decoding="async">
            </span>
        @endif
        <span class="sistema-selo__nome">{{ $sistema['rotulo'] }}</span>
        @if($detalhe)<span class="sistema-selo__detalhe">{{ $detalhe }}</span>@endif
    </span>
@endif
