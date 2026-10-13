<div class="colab colab-modal-form">
    @include('autenticado.colaboracao._estilos')
    @if($origem)
        <div class="colab-notice colab-source"><span>Vinculado a <strong>{{ $origem['titulo'] }}</strong></span><a href="{{ $origem['url'] }}" target="_blank" rel="noopener" class="colab-btn">Ver origem</a></div>
    @endif
    <form action="{{ route('app.tarefas.store') }}" method="POST" data-colaboracao-form>
        @csrf
        <input type="hidden" name="tipo" value="{{ $tipo }}">
        @if($origem)<input type="hidden" name="origem_tipo" value="{{ $origem['tipo'] }}"><input type="hidden" name="origem_id" value="{{ $origem['id'] }}">@endif
        <div class="colab-field"><label for="colab-titulo">{{ $tipo === 'tarefa' ? 'O que precisa ser feito?' : 'Assunto' }}</label><input id="colab-titulo" name="titulo" maxlength="200" required value="{{ old('titulo', $tipo === 'conversa' ? ($origem['titulo'] ?? '') : '') }}" placeholder="{{ $tipo === 'tarefa' ? 'Ex.: analisar matrícula e possíveis ônus' : 'Ex.: dúvidas sobre este resultado' }}"></div>
        <div class="colab-field"><label for="colab-descricao">{{ $tipo === 'tarefa' ? 'Orientações e entrega esperada' : 'Mensagem' }}</label><textarea id="colab-descricao" name="descricao" maxlength="10000" rows="5">{{ old('descricao') }}</textarea></div>
        @if($tipo === 'tarefa')
            <div class="colab-fields">
                <div class="colab-field"><label for="colab-responsavel">Responsável</label><select id="colab-responsavel" name="responsavel_id" required><option value="">Selecione uma pessoa</option>@foreach($membros->reject(fn ($m) => $m->isReadOnly()) as $membro)<option value="{{ $membro->user_id }}" @selected(old('responsavel_id', $accountContext->actor()->id) == $membro->user_id)>{{ $membro->user->name }}{{ $membro->user_id === $accountContext->actor()->id ? ' (eu)' : '' }}</option>@endforeach</select></div>
                <div class="colab-field"><label for="colab-prazo">Data de entrega <span class="colab-muted">(opcional)</span></label><input type="date" id="colab-prazo" name="prazo" value="{{ old('prazo') }}"></div>
            </div>
            <div class="colab-field"><label for="colab-prioridade">Prioridade</label><select id="colab-prioridade" name="prioridade">@foreach(\App\Models\ColaboracaoAssunto::PRIORIDADES as $chave => $rotulo)<option value="{{ $chave }}" @selected(old('prioridade', 'normal') === $chave)>{{ $rotulo }}</option>@endforeach</select></div>
        @endif
        @include('autenticado.colaboracao._mencoes')
        @if($tipo === 'conversa')<p class="colab-muted mt-4">Esta conversa não cria uma tarefa.</p>@endif
    </form>
</div>
