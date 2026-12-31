{{--
    Login na MESMA tela do cadastro (2026-08-19). Antes era um cartão cinza de 24rem dentro do
    site público (header, menu de soluções, rodapé), enquanto /cadastro já era split-screen com
    o vocabulário `.campo`/`.btn-principal` — as duas portas de entrada da plataforma pareciam
    dois produtos. Aqui reusa `layouts/auth`, o parcial de estilos e o painel da marca.

    O JS (`public/js/login.js`) não mudou: continua achando `#login-form`, `#login-submit-btn`,
    `#login-alert` e `.senha-toggle[data-target]`. Trocar o desenho não podia trocar o contrato.

    Mobile: o painel da direita não é renderizado e a coluna do formulário ocupa a tela, com a
    marca no topo — igual ao cadastro.
--}}

{{-- Também chega como fragmento AJAX (sessão expirada), sem passar pelo <head> do layout: o
     @once de dentro do parcial resolve a duplicata no carregamento normal. --}}
@include('landing_page.partials.auth-estilos')
@php
    $loginApi = $loginApi ?? false;
    $conviteFicha = ! $loginApi && \App\Support\ConviteFicha::veioDaFicha(session('url.intended'));
@endphp

<section id="login" class="min-h-dvh grid grid-cols-1 lg:grid-cols-2 bg-white {{ $loginApi ? 'api-login' : '' }}">

    {{-- ─────────────────────────── Coluna do formulário ─────────────────────────── --}}
    <div class="flex flex-col justify-center px-5 sm:px-8 lg:px-12 xl:px-20 py-8 sm:py-12">
        <div class="w-full max-w-[27rem] mx-auto">

            {{-- No mobile esta é a única marca da tela. --}}
            <div class="lg:hidden mb-8 flex justify-center">
                <x-brand-lockup :href="$loginApi ? \App\Support\Marca::urlApi('/docs') : '/'" size="md" :tagline="$loginApi ? 'API · Desenvolvedores' : null" />
            </div>

            @if($loginApi)
                <div class="api-login__label"><x-icone-api /> Espaço API</div>
            @endif
            <h1 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">
                {{ $conviteFicha ? 'Continue na OficialData' : ($loginApi ? 'Entre para conectar.' : 'Bem-vindo de volta') }}
            </h1>
            <p class="mt-2 text-[15px] text-gray-500">
                @if ($conviteFicha)
                    Entre ou crie uma conta para solicitar {{ (int) config('trial.validade_dias') }} dias do plano {{ \App\Support\TrialOferta::plano() }}, sujeitos à aprovação.
                    Sua conta da Ficha do Imóvel continua separada.
                @else
                    {{ $loginApi ? 'Use sua conta OficialData para acessar o painel das suas integrações.' : (\App\Services\Auth\LoginGoogle::ativo() ? 'Escolha como acessar sua conta OficialData.' : 'Entre com o e-mail e a senha da sua conta para abrir o painel.') }}
                @endif
            </p>

            {{-- Aviso de sucesso vindo de fluxo público (ex.: verificação/troca de e-mail
                 confirmada com o usuário deslogado — o link cai aqui, não no /app/perfil). --}}
            @if (session('status'))
                <div class="mt-5 rounded-lg border p-3 text-sm {{ session('status_ok', true) ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800' }}">
                    <p>{{ session('status') }}</p>
                </div>
            @endif

            {{-- Erro de credencial (genérico, anti-enumeração) aparece neste alerta inline.
                 É o mesmo elemento que o `login.js` preenche via `showAlert()`. --}}
            <div id="login-alert" class="mt-5 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>

            @if ($errors->any())
                @php
                    $primeiroErro = (string) $errors->first();
                    $erroNormalizado = mb_strtolower($primeiroErro);
                    $mostrarSuporte = str_contains($erroNormalizado, 'suspensa')
                        || str_contains($erroNormalizado, 'suporte')
                        || str_contains($erroNormalizado, 'sessão');
                @endphp
                <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
                    <p>{{ $primeiroErro }}</p>
                    @if($mostrarSuporte)
                        <a
                            href="{{ config('support.comercial_whatsapp_url') }}"
                            target="_blank"
                            rel="noopener"
                            class="mt-3 inline-flex items-center justify-center rounded-md text-white text-sm font-semibold px-3 py-2 hover:opacity-90"
                            style="background-color:#047857"
                        >
                            Falar no WhatsApp
                        </a>
                    @endif
                </div>
            @endif

            @if (\App\Services\Auth\LoginGoogle::ativo())
                <form id="iniciar-google" method="POST" action="{{ route('login.google') }}">@csrf</form>
            @endif
            <form id="login-form" class="mt-7" method="POST" action="/login">
                @csrf
                @include('landing_page.auth._google', ['cadastroGoogle' => false])

                <div class="space-y-5 {{ \App\Services\Auth\LoginGoogle::ativo() ? 'mt-7' : '' }}">
                    <div>
                        <label for="email" class="rotulo">E-mail de acesso</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="{{ old('email') }}"
                            required
                            autocomplete="email"
                            inputmode="email"
                            oninvalid="this.setCustomValidity('Inclua um @ e insira um e-mail válido.')"
                            oninput="this.setCustomValidity('')"
                            class="campo"
                            placeholder="seuemail@empresa.com.br"
                        >
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <label for="password" class="rotulo">Senha</label>
                            <a href="/esqueci-senha" class="login-text-link mb-1.5 text-sm font-medium" style="color: {{ $loginApi ? 'var(--accent)' : '#0b1f3a' }}">
                                Esqueceu a senha?
                            </a>
                        </div>
                        <div class="relative">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                class="campo"
                                style="padding-right: 3rem"
                                placeholder="Sua senha"
                            >
                            <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-500 hover:text-gray-600" data-target="password" aria-label="Mostrar senha" tabindex="-1">
                                <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                            </button>
                        </div>
                    </div>

                    <label for="remember" class="flex items-center gap-2.5 text-[14px] text-gray-600">
                        <input
                            type="checkbox"
                            id="remember"
                            name="remember"
                            class="h-4 w-4 shrink-0 rounded accent-[#0b1f3a]"
                        >
                        <span>Manter conectado neste dispositivo</span>
                    </label>
                </div>

                <button type="submit" id="login-submit-btn" class="btn-principal mt-7">
                    {{ $loginApi ? 'Entrar no espaço API' : 'Entrar no painel' }}
                </button>
            </form>

            {{-- Separador + porta do cadastro. Quem chega aqui sem conta precisa desta saída;
                 negar isso não vira login, vira abandono. --}}
            <div class="relative" style="margin-top:1.75rem;margin-bottom:1.75rem">
                <div class="absolute inset-0 flex items-center" aria-hidden="true">
                    <div class="w-full border-t border-gray-200"></div>
                </div>
                <div class="relative flex justify-center">
                    <span class="bg-white px-3 text-sm text-gray-500">Ainda não tem conta?</span>
                </div>
            </div>

            <a
                href="/cadastro"
                class="flex w-full items-center justify-center gap-2 border border-gray-200 bg-white px-6 py-3.5 text-[15px] font-semibold text-slate-900 hover:border-gray-300 hover:bg-gray-50 transition-colors"
                style="min-height: 52px; border-radius: .625rem"
            >
                Criar conta grátis
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                </svg>
            </a>

            <div class="mt-8 space-y-1.5 text-center text-[14px]">
                <p class="text-gray-500">
                    Precisa de ajuda?
                    <a href="{{ route('agendar') }}" class="login-text-link font-semibold" style="color: {{ $loginApi ? 'var(--accent)' : '#0b1f3a' }}">Fale com nosso time</a>
                </p>
                <p class="text-gray-500">
                    <a href="{{ $loginApi ? \App\Support\Marca::urlApi('/docs') : '/' }}" class="login-text-link font-semibold" style="color: {{ $loginApi ? 'var(--accent)' : '#0b1f3a' }}">{{ $loginApi ? 'Ver documentação da API' : 'Voltar ao site' }}</a>
                </p>
            </div>
        </div>
    </div>

    {{-- Painéis próprios para cada espaço; formulário e autenticação compartilhados. --}}
    @if($loginApi)
        @include('landing_page.partials.auth-aside-api')
    @else
        @include('landing_page.partials.auth-aside-plataforma')
    @endif
</section>
