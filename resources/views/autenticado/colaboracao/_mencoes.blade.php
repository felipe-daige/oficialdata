<fieldset class="colab-field">
    <legend>Mencionar pessoas <span class="colab-muted">(opcional)</span></legend>
    <p class="colab-muted">Selecione quem deve receber um aviso sobre esta mensagem.</p>
    <div class="colab-mentions">
        @foreach($membros as $membro)
            @if($membro->user_id !== $accountContext->actor()->id)
                <label class="colab-mention"><input type="checkbox" name="mencoes[]" value="{{ $membro->user_id }}" @checked(in_array($membro->user_id, old('mencoes', [])))> <span>&#64;{{ $membro->user->name }}</span></label>
            @endif
        @endforeach
    </div>
</fieldset>
