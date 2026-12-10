{{-- "Continuar com Google" nas telas de conta (docs/produtos/ficha-do-imovel.md). Só existe com
     FICHA_GOOGLE_CLIENT_ID. O botão é o oficial do Google (vem num iframe dele); o token volta para a
     função abaixo e sai num POST normal para /entrar/google, com o CSRF nosso. Sem JavaScript, o
     botão não aparece e o formulário de e-mail continua embaixo. --}}
@php
    use App\Services\Ficha\GoogleFicha;
    use App\Support\Ficha\MarcaFicha;
@endphp
@if (GoogleFicha::ligado())
    <div class="fi-google">
        <div class="fi-google__botao" data-client-id="{{ GoogleFicha::clientId() }}"></div>
        <form class="fi-google__form" method="POST" action="{{ MarcaFicha::url('/entrar/google') }}" hidden>
            @csrf
            <input type="hidden" name="credential" value="">
        </form>
        @error('google')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
        <p class="fi-google__termos">Ao continuar com o Google, você aceita os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</p>
    </div>
    <p class="fi-tela__ou"><span>ou com e-mail</span></p>
    @push('scripts')
        <script>
            window.fichaGoogle = function () {
                var caixa = document.querySelector('.fi-google__botao'), form = document.querySelector('.fi-google__form');
                if (!caixa || !form || !window.google || !google.accounts || !google.accounts.id) { return; }
                google.accounts.id.initialize({
                    client_id: caixa.getAttribute('data-client-id'),
                    ux_mode: 'popup',
                    callback: function (r) {
                        if (!r || !r.credential) { return; }
                        form.elements.credential.value = r.credential;
                        form.submit();
                    }
                });
                google.accounts.id.renderButton(caixa, {
                    theme: 'outline', size: 'large', shape: 'rectangular', text: 'continue_with',
                    logo_alignment: 'center', locale: 'pt-BR', width: Math.min(400, caixa.clientWidth || 400)
                });
            };
        </script>
        <script src="https://accounts.google.com/gsi/client" async onload="window.fichaGoogle()"></script>
    @endpush
@endif
