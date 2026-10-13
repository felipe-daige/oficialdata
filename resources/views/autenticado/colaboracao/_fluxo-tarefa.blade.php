<nav class="colab-workflow" aria-label="Etapas da tarefa">
    <ol>@foreach($fases as $chave => [$titulo, $apoio])
        <li @if($chave === $assunto->status) aria-current="step" @endif class="{{ $faseAtual !== false && $loop->index < $faseAtual ? 'is-done' : '' }}">
            <span class="colab-step-number" aria-hidden="true">{{ $faseAtual !== false && $loop->index < $faseAtual ? '✓' : $loop->iteration }}</span><span><strong>{{ $titulo }}</strong><small>{{ $apoio }}</small></span>
        </li>
    @endforeach</ol>
    @if($assunto->status === 'cancelada')<p class="colab-muted">Tarefa cancelada. O trabalho registrado foi preservado.</p>@endif
</nav>
