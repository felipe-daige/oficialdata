@props(['sigla' => '', 'chave' => ''])
@php
    $codigo = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $sigla));
    if ($codigo === '' && preg_match('/^((?:tj[a-z]{2,3}|tr[ft]\d{1,2}|stj|stf|tst))(?:_|$)/i', $chave, $match)) {
        $codigo = strtolower($match[1]);
    }
    $marca = config('orgaos.tribunais.'.$codigo) ?: config('orgaos.marcas.'.$codigo);
    if (! $marca && preg_match('/^trt\d{1,2}$/', $codigo)) {
        $marca = config('orgaos.tribunais.justica_trabalho');
    }
    if (! $marca && preg_match('/^trf[1-6]$/', $codigo)) {
        $marca = config('orgaos.marcas.cjf');
    }
@endphp
@if(! empty($marca['logo']))
    {{-- A sigla adjacente identifica o tribunal; imagem decorativa evita leitura duplicada.
         Fundo pela variável `--logo-fundo`, NUNCA `background:#fff` literal: o retrofit do tema escuro
         casa substring de `style=` e trocava a placa por cinza escuro, deixando o canvas branco do
         raster como retângulo cru. A placa branca é deliberada, como no catálogo de fontes
         (`.fonte-opt-logo`); o relevo dela no escuro mora no `dark-theme.css`. --}}
    <span aria-hidden="true" data-logo-tribunal="{{ strtoupper($codigo) }}"
          style="display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;width:40px;height:40px;padding:4px;border-radius:4px;--logo-fundo:{{ $marca['fundo'] ?? '#ffffff' }};background:var(--logo-fundo)">
        @if(isset($marca['simbolo_largura']))
            {{-- Janela definida por marca: exibe o símbolo sem achatar a assinatura horizontal. --}}
            <span style="display:block;flex-shrink:0;width:{{ $marca['simbolo_largura'] }}px;height:32px;overflow:hidden">
                <img src="{{ asset($marca['logo']) }}" alt="" height="32" decoding="async"
                     style="display:block;width:auto;max-width:none;height:32px">
            </span>
        @else
            <img src="{{ asset($marca['logo']) }}" alt="" width="32" height="32" decoding="async"
                 style="display:block;width:32px;height:32px;object-fit:contain">
        @endif
    </span>
@endif
