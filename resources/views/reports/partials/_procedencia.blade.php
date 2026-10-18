<div class="pdf-procedencia">
    <strong>Fonte:</strong> {{ $fonteResultado }}.
    <strong>{{ $rotuloDataResultado ?? 'Data/base' }}:</strong> {{ $dataResultado ?: 'não informada no registro' }}.
    @if(!empty($procedenciaResultado))<br><strong>Procedência:</strong> {{ $procedenciaResultado }}.@endif
</div>
