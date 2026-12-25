{{--
    Motivo obrigatório de toda ação da ficha (3 a 500 caracteres; vai para a trilha do admin).
    Recebe $gaveta (id da gaveta, para o texto digitado voltar só nela depois de um erro) e,
    opcional, $dica (o texto de exemplo do campo).
--}}
<label>Motivo
    <textarea name="motivo" rows="3" required minlength="3" maxlength="500" placeholder="{{ $dica ?? 'Por que, em uma frase. Fica na trilha do admin.' }}">{{ $velho($gaveta, 'motivo') }}</textarea>
</label>
