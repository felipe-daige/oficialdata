{{--
    Recuperação de senha na MESMA tela do login e do cadastro (2026-08-19): `layouts/auth`,
    split-screen, vocabulário `.campo`/`.btn-principal`. Antes era o cartão cinza de 24rem dentro
    do site público — o usuário trocava de produto visual só por ter esquecido a senha.

    IDs preservados para o `public/js/esqueci-senha.js`: `#esqueci-senha-form`,
    `#esqueci-senha-submit-btn`, `#esqueci-senha-alert` e `#esqueci-senha-status`.
--}}

{{-- Também chega como fragmento AJAX, sem passar pelo <head>: o @once do parcial cobre os dois. --}}
@include('landing_page.partials.auth-estilos')

<section id="esqueci-senha" class="min-h-dvh grid grid-cols-1 lg:grid-cols-2 bg-white">

    <div class="flex flex-col justify-center px-5 sm:px-8 lg:px-12 xl:px-20 py-8 sm:py-12">
        <div class="w-full max-w-[27rem] mx-auto">

            <div class="lg:hidden mb-8 flex justify-center">
                <x-brand-lockup href="/inicio" size="md" />
            </div>

            <h1 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">
                Esqueceu a senha?
            </h1>
            <p class="mt-2 text-[15px] text-gray-500">
                Informe o e-mail da conta. Enviamos um link para você criar uma senha nova — ele vale por 60 minutos.
            </p>

            <div id="esqueci-senha-alert" class="mt-5 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>
            <div id="esqueci-senha-status" class="mt-5 hidden rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="status"></div>
            @if (session('status'))
                <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</div>
            @endif

            <form id="esqueci-senha-form" class="mt-7" method="POST" action="/esqueci-senha">
                @csrf

                <div>
                    <label for="email" class="rotulo">E-mail da conta</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="{{ old('email') }}"
                        required
                        autocomplete="email"
                        inputmode="email"
                        class="campo"
                        placeholder="seuemail@empresa.com.br"
                    >
                    {{-- Resposta é sempre a mesma, exista a conta ou não: a tela de recuperação
                         não pode virar oráculo de quem é cliente. --}}
                    <p class="ajuda">Se houver conta com esse e-mail, o link chega em alguns minutos. Confira também o spam.</p>
                </div>

                <button type="submit" id="esqueci-senha-submit-btn" class="btn-principal mt-7">
                    Enviar link de redefinição
                </button>
            </form>

            <div class="mt-8 space-y-1.5 text-center text-[14px]">
                <p class="text-gray-500">
                    Lembrou a senha?
                    <a href="{{ route('login') }}" class="font-semibold" style="color: #0b1f3a">Voltar para o login</a>
                </p>
                <p class="text-gray-500">
                    Sem acesso ao e-mail?
                    <a href="{{ route('agendar') }}" class="font-semibold" style="color: #0b1f3a">Fale com nosso time</a>
                </p>
            </div>
        </div>
    </div>

    @include('landing_page.partials.auth-aside', [
        'titulo' => 'Uma senha nova,<br><span style="color: #0b1f3a">e nada mais muda.</span>',
        'texto' => 'Consultas, monitoramentos, prazos e comprovantes continuam onde estavam — você só escolhe uma senha nova. Trocar a senha derruba os cookies de "lembrar-me" antigos.',
        'selo' => 'Link de uso único, válido por 60 minutos',
    ])
</section>
