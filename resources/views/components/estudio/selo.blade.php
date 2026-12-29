{{-- O selo único nas telas montadas no servidor. No Estúdio usa `.odSelo`; no Admin, o `.chip`, que já tem o mesmo tamanho.
     Os traços são os de `seloResultado` (public/js/estudio-identidade.js). Vermelho (`rs`): falha no Admin e Restrição Encontrada nos Relatórios. --}}
@props(['estado' => 'nao', 'texto', 'numero' => null, 'admin' => false])
@php
    $tracos = ['check' => 'm5 12.5 4.5 4.5L19 7.5', 'olho' => 'M12 7.5V13M12 16.5h.01M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z',
        'nao' => 'M4 12a8 8 0 0 1 14-5l2 2M20 4v5h-5M20 12a8 8 0 0 1-14 5l-2-2M4 20v-5h5', 'vai' => 'M12 3a9 9 0 1 0 9 9', 'mais' => 'M12 5v14M5 12h14'];
    $icone = ['ok' => 'check', 'achou' => 'check', 'at' => 'olho', 'rs' => 'olho', 'vai' => 'vai', 'falta' => 'mais'][$estado] ?? 'nao';
    $classe = $admin ? 'chip '.(['achou' => 'az', 'nao' => 'ci'][$estado] ?? $estado) : 'odSelo';
@endphp
<span {{ $attributes->class($classe) }} data-estado="{{ $estado }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $tracos[$icone] }}"/></svg><span>@if($numero !== null)<b>{{ $numero }}</b> @endif{{ $texto }}</span></span>
