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
    {{-- A sigla adjacente identifica o tribunal; imagem decorativa evita leitura duplicada. --}}
    <span aria-hidden="true" data-logo-tribunal="{{ strtoupper($codigo) }}"
          style="display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;width:64px;height:40px;padding:4px;border-radius:4px;background:{{ $marca['fundo'] ?? '#ffffff' }}">
        <img src="{{ asset($marca['logo']) }}" alt="" width="56" height="32" decoding="async"
             style="display:block;width:56px;height:32px;object-fit:contain">
    </span>
@endif
