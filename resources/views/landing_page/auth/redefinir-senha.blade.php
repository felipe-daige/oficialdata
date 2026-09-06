{{--
    Nova senha na MESMA tela do login e do cadastro (2026-08-19): `layouts/auth`, split-screen,
    vocabulário `.campo`/`.btn-principal`.

    IDs preservados para o `public/js/redefinir-senha.js`: `#redefinir-senha-form`,
    `#redefinir-senha-submit-btn` e `#redefinir-senha-alert`. O olho de "ver senha" reusa a mesma
    classe `.senha-toggle[data-target]` do cadastro — quem liga o clique é o próprio script.

    As regras exibidas espelham a validação do servidor (`Password::min(8)->letters()->numbers()
    ->uncompromised()`): mínimo 8, uma letra, um número, e recusa de senha vista em vazamento.
--}}

@include('landing_page.partials.auth-estilos')

<section id="redefinir-senha" class="min-h-dvh grid grid-cols-1 lg:grid-cols-2 bg-white">

    <div class="flex flex-col justify-center px-5 sm:px-8 lg:px-12 xl:px-20 py-8 sm:py-12">
        <div class="w-full max-w-[27rem] mx-auto">

            <div class="lg:hidden mb-8 flex justify-center">
                <x-brand-lockup href="/inicio" size="md" />
            </div>

            <h1 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">
                Crie sua nova senha
            </h1>
            <p class="mt-2 text-[15px] text-gray-500">
                Mínimo de 8 caracteres, com uma letra e um número. Senha que já apareceu em vazamento público é recusada.
            </p>

            <div id="redefinir-senha-alert" class="mt-5 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>
            @if ($errors->any())
                <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
            @endif

            <form id="redefinir-senha-form" class="mt-7" method="POST" action="/redefinir-senha">
                @csrf
                <input type="hidden" name="token" value="{{ $token ?? '' }}">

                <div class="space-y-5">
                    <div>
                        <label for="email" class="rotulo">E-mail da conta</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="{{ $email ?? old('email') }}"
                            required
                            autocomplete="email"
                            inputmode="email"
                            class="campo"
                            placeholder="seuemail@empresa.com.br"
                        >
                    </div>

                    <div>
                        <label for="password" class="rotulo">Nova senha</label>
                        <div class="relative">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                required
                                autocomplete="new-password"
                                class="campo"
                                style="padding-right: 3rem"
                                placeholder="Senha segura"
                            >
                            <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-500 hover:text-gray-600" data-target="password" aria-label="Mostrar senha" tabindex="-1">
                                <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="password_confirmation" class="rotulo">Confirmar nova senha</label>
                        <div class="relative">
                            <input
                                type="password"
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autocomplete="new-password"
                                class="campo"
                                style="padding-right: 3rem"
                                placeholder="Repita a senha"
                            >
                            <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-500 hover:text-gray-600" data-target="password_confirmation" aria-label="Mostrar senha" tabindex="-1">
                                <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="submit" id="redefinir-senha-submit-btn" class="btn-principal mt-7">
                    Redefinir senha
                </button>
            </form>

            <div class="mt-8 text-center text-[14px]">
                <p class="text-gray-500">
                    Link expirado?
                    <a href="/esqueci-senha" class="font-semibold" style="color: #0b1f3a">Pedir outro</a>
                </p>
            </div>
        </div>
    </div>

    @include('landing_page.partials.auth-aside', [
        'titulo' => 'Escolha a senha,<br><span style="color: #0b1f3a">a conta segue inteira.</span>',
        'texto' => 'Nada do que você acompanha se perde na troca: consultas, monitoramentos, prazos e comprovantes continuam no mesmo lugar.',
        'selo' => 'Senha vista em vazamento público é recusada',
    ])
</section>
