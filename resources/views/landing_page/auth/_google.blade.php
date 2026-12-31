@if (\App\Services\Auth\LoginGoogle::ativo())
    @php($pendenteGoogle = \App\Services\Auth\LoginGoogle::pendente())
    <style>
        .od-google { margin-top: 20px; font-size: 15px; line-height: 1.45; }
        .od-google button { display: flex; width: 100%; align-items: center; justify-content: center; gap: 10px; padding: 11px 12px;
            border: 1px solid #747775; border-radius: 8px; background: #fff; color: #1f1f1f; font-weight: 500; cursor: pointer; }
        .od-google button:hover { box-shadow: inset 0 0 0 1px #3562ac; }
        .od-google :focus-visible { outline: 3px solid #437fdb; outline-offset: 3px; }
        .od-google label { display: flex; align-items: baseline; gap: 10px; overflow-wrap: anywhere; }
        .od-google input { accent-color: #1d56b9; flex-shrink: 0; width: 16px; height: 16px; }
        .od-google small { display: block; font-size: 14px; margin-top: 6px; }
        .od-google .alternativa { text-align: center; font-size: 14px; margin: 14px 0 -12px; color: #475569; }
        [data-tema-escuro] .od-google label, [data-tema-escuro] .od-google .alternativa { color: #e2e8f0; }
    </style>
    <div class="od-google">
        @if ($pendenteGoogle)
            <label>
                <input type="checkbox" name="vincular_google" value="{{ $pendenteGoogle['confirmacao'] }}">
                <span>Vincular minha conta Google <strong>{{ $pendenteGoogle['email'] }}</strong>
                    <small>{{ $cadastroGoogle ? 'Complete o cadastro com esse e-mail para usar o Google nos próximos acessos.' : 'Entre com a senha da OficialData e esse e-mail para confirmar o vínculo.' }}</small>
                </span>
            </label>
        @else
            <button type="submit" form="iniciar-google">
                <img src="{{ asset('images/google-login.svg') }}" width="20" height="20" alt="">
                Continuar com Google
            </button>
            <div class="alternativa">ou use seu e-mail</div>
        @endif
    </div>
@endif
