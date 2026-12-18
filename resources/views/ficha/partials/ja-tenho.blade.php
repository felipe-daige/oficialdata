{{-- "Já tenho a matrícula": o cliente envia o PDF e a Ficha explica. Abre na gaveta; o <strong> é o título dela (js/ficha-painel.js). --}}
@if ($jaTenho = \App\Support\Ficha\DocumentosFicha::urlJaTenho())
    <a class="a-btn a-btn--leve vt-ja" href="{{ $jaTenho }}" data-relatorio>@include('ficha.partials.icone', ['nome' => 'subir'])<strong>Já tenho a matrícula</strong></a>
@endif
