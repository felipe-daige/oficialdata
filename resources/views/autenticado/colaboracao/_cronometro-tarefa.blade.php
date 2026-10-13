<section class="colab-card colab-focus" aria-labelledby="colab-tempo-titulo" id="tarefa-tempo-{{ $assunto->id }}">
    <div class="colab-item-top"><div><p class="colab-eyebrow">Tempo de trabalho</p><h2 id="colab-tempo-titulo">{{ $rodando ? 'Trabalho em curso' : ($tempo > 0 ? 'Seu trabalho registrado' : 'Pronto para começar') }}</h2></div><span class="colab-badge" style="background-color:{{ $rodando ? '#047857' : '#374151' }};color:#fff">{{ $rodando ? 'Cronômetro ativo' : 'Cronômetro parado' }}</span></div>
    <div class="colab-timer-row">
        <div><output class="colab-timer" aria-label="Tempo total trabalhado" aria-live="off" data-tarefa-cronometro data-segundos="{{ $tempo }}" data-rodando="{{ $rodando ? '1' : '0' }}">{{ $formatarTempo($tempo) }}</output><p class="colab-muted">{{ $produtividade['sessoes'] }} {{ $produtividade['sessoes'] === 1 ? 'sessão de trabalho' : 'sessões de trabalho' }}@if($rodando && $executor) · Iniciado por {{ $executor }}@endif</p></div>
        @if($podeExecutar && $assunto->status === 'em_andamento')
            <form action="{{ route('app.tarefas.produtividade', $assunto->id) }}" method="POST" data-colaboracao-acao data-tarefa-acao="cronometro">
                @csrf<input type="hidden" name="versao" value="{{ $versao }}"><input type="hidden" name="acao" value="{{ $rodando ? 'pausar' : 'iniciar' }}">
                <button class="colab-btn {{ $rodando ? '' : 'colab-btn-primary' }}" type="submit">{{ $rodando ? 'Pausar cronômetro' : 'Retomar cronômetro' }}</button>
            </form>
        @endif
    </div>
    @if($produtividade['estimativa_minutos'])
        <div class="colab-effort"><div class="colab-item-top"><span>Estimativa: {{ $produtividade['estimativa_minutos'] }} min</span><span data-tarefa-estimativa="{{ $produtividade['estimativa_minutos'] }}">{{ $tempo >= $produtividade['estimativa_minutos'] * 60 ? 'Estimativa atingida' : 'Dentro da estimativa' }}</span></div><progress data-tarefa-esforco max="{{ $produtividade['estimativa_minutos'] * 60 }}" value="{{ min($tempo, $produtividade['estimativa_minutos'] * 60) }}" aria-label="Tempo trabalhado em relação à estimativa"></progress></div>
    @endif
    <details class="colab-timer-help"><summary>Como funciona o tempo</summary><p class="colab-muted colab-timer-note">O cronômetro continua ao sair da tela. Pause nas interrupções; entregar para revisão pausa automaticamente.</p></details>
</section>
