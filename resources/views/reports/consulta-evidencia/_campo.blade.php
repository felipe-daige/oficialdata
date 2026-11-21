@php
    $ehDocumentoCampo = (bool) preg_match('/\b(CPF|CNPJ)\b/u', (string) $item['rotulo'])
        && (bool) preg_match('/^\D*(\d\D*){11}$|^\D*(\d\D*){14}$/', (string) $item['valor']);
    $valorCampo = (string) $item['valor'];
    if (preg_match('/telefone|celular/iu', (string) $item['rotulo']) && preg_match('/^\d{10,11}$/', $valorCampo)) {
        $valorCampo = sprintf('(%s) %s-%s', substr($valorCampo, 0, 2), substr($valorCampo, 2, -4), substr($valorCampo, -4));
    }
@endphp
<div class="evidencia-legenda">{{ $item['rotulo'] }}@if(!empty($item['marca']))<sup class="evidencia-marca">{{ $item['marca'] }}</sup>@endif</div>
<div class="evidencia-valor {{ !empty($item['mono']) && !$ehDocumentoCampo ? 'mono' : '' }}">@if($ehDocumentoCampo)<x-documento-pdf :valor="$item['valor']" />@else{{ $valorCampo }}@endif</div>
@if(empty($item['marca']) && trim((string) ($item['nota'] ?? '')) !== '')
    <div class="evidencia-nota">{{ $item['nota'] }}</div>
@endif
