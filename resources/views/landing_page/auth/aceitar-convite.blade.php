{{--
    Aceite de convite de equipe na MESMA tela do login e do cadastro (2026-08-19): `layouts/auth`,
    split-screen, vocabulário `.campo`/`.btn-principal`. Antes era um cartão de 32rem com faixa
    navy dentro do site público — terceiro desenho de porta de entrada.

    Contrato do `public/js/convite.js` preservado inteiro: `#convite-form`, os ids
    `convite-{name,sobrenome,telefone,password,password-confirmation}`, `data-mascara`,
    `data-senha-forca`, `data-senha-painel` (com `data-forca-barra`, `data-forca-rotulo`,
    `data-senha-requisitos`, `data-req`/`data-req-marca`), `data-senha-confirmacao`,
    `data-senha-match` e `.senha-toggle[data-target]`. Máscara é conveniência de teclado; quem
    valida é o backend (`App\Rules\TelefoneBr`).
--}}

@include('landing_page.partials.auth-estilos')

<section id="aceitar-convite" class="min-h-dvh grid grid-cols-1 lg:grid-cols-2 bg-white">

    <div class="flex flex-col justify-center px-5 sm:px-8 lg:px-12 xl:px-20 py-8 sm:py-12">
        <div class="w-full max-w-[27rem] mx-auto">

            <div class="lg:hidden mb-8 flex justify-center">
                <x-brand-lockup href="/inicio" size="md" />
            </div>

            <h1 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">
                Entrar em <span style="color: #0b1f3a">{{ $invitation->account->nome }}</span>
            </h1>
            <p class="mt-2 text-[15px] text-gray-500">
                Seu acesso é individual — login e senha seus. O saldo e as consultas são da conta que convidou você.
            </p>

            @if($errors->any())
                <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            @if($loggedUser && !$emailMatches)
                {{-- Convite é nominal: não dá para aceitar logado como outra pessoa, senão o
                     acesso nasceria no nome errado. --}}
                <div class="mt-6 rounded-lg border border-gray-200 p-4 text-[14px] text-gray-600">
                    <p>
                        Este convite foi enviado para <strong class="text-slate-900">{{ $invitation->email }}</strong>,
                        mas você está conectado como <strong class="text-slate-900">{{ $loggedUser->email }}</strong>.
                    </p>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="mt-5">
                    @csrf
                    <button type="submit" class="btn-principal">Sair para trocar de conta</button>
                </form>
            @else
                <form method="POST" action="{{ route('equipe.convite.confirmar', ['token' => $token]) }}" id="convite-form" class="mt-7">
                    @csrf

                    <div class="space-y-5">
                        <div>
                            <label for="convite-email" class="rotulo">E-mail convidado</label>
                            <input id="convite-email" value="{{ $invitation->email }}" disabled class="campo" style="background-color:#f8fafc; color:#64748b">
                            <p class="ajuda">É por este e-mail que o acesso é criado — ele não pode ser trocado aqui.</p>
                        </div>

                        @if(!$loggedUser)
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="convite-name" class="rotulo">Nome</label>
                                    <input id="convite-name" name="name" value="{{ old('name') }}" required maxlength="255"
                                           autocomplete="given-name" data-mascara="nome" placeholder="Maria" class="campo">
                                    <p class="erro empty:hidden">@error('name'){{ $message }}@enderror</p>
                                </div>
                                <div>
                                    <label for="convite-sobrenome" class="rotulo">Sobrenome</label>
                                    <input id="convite-sobrenome" name="sobrenome" value="{{ old('sobrenome') }}" required maxlength="255"
                                           autocomplete="family-name" data-mascara="nome" placeholder="Silva" class="campo">
                                    <p class="erro empty:hidden">@error('sobrenome'){{ $message }}@enderror</p>
                                </div>
                            </div>

                            <div>
                                <label for="convite-telefone" class="rotulo">Telefone</label>
                                <input id="convite-telefone" name="telefone" value="{{ old('telefone') }}" required
                                       inputmode="tel" autocomplete="tel" maxlength="15" data-mascara="telefone"
                                       placeholder="(67) 99984-4366" class="campo">
                                <p class="erro empty:hidden">@error('telefone'){{ $message }}@enderror</p>
                            </div>

                            <div>
                                <label for="convite-password" class="rotulo">Senha de acesso</label>
                                <div class="relative">
                                    <input type="password" id="convite-password" name="password" required minlength="8"
                                           autocomplete="new-password" data-senha-forca placeholder="Senha segura"
                                           class="campo" style="padding-right: 3rem">
                                    <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-400 hover:text-gray-600"
                                            data-target="convite-password" aria-label="Mostrar senha" tabindex="-1">
                                        <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                        <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                                    </button>
                                </div>

                                {{-- Requisitos visíveis ANTES de errar: cada item marca enquanto a
                                     pessoa digita, em vez de virar 422 depois do submit. A régua
                                     espelha a validação do backend. --}}
                                <div class="mt-2.5 rounded-lg border border-gray-200 p-3" data-senha-painel>
                                    <div class="flex items-center gap-2">
                                        <div class="h-1 grow rounded-full overflow-hidden bg-gray-200">
                                            <div data-forca-barra style="height:100%;width:0;background-color:#dc2626;transition:width .2s ease,background-color .2s ease"></div>
                                        </div>
                                        <span class="text-[12px] font-semibold" data-forca-rotulo style="color:#64748b">—</span>
                                    </div>
                                    <ul class="mt-2 space-y-1" data-senha-requisitos>
                                        <li class="flex items-center gap-2 text-[12px]" data-req="tamanho" style="color:#64748b">
                                            <span data-req-marca aria-hidden="true">○</span><span>Pelo menos 8 caracteres</span>
                                        </li>
                                        <li class="flex items-center gap-2 text-[12px]" data-req="letra" style="color:#64748b">
                                            <span data-req-marca aria-hidden="true">○</span><span>Pelo menos uma letra</span>
                                        </li>
                                        <li class="flex items-center gap-2 text-[12px]" data-req="numero" style="color:#64748b">
                                            <span data-req-marca aria-hidden="true">○</span><span>Pelo menos um número</span>
                                        </li>
                                        <li class="flex items-center gap-2 text-[12px]" data-req="extra" style="color:#64748b">
                                            <span data-req-marca aria-hidden="true">○</span><span>Recomendado: maiúscula e símbolo</span>
                                        </li>
                                    </ul>
                                </div>
                                <p class="erro empty:hidden">@error('password'){{ $message }}@enderror</p>
                            </div>

                            <div>
                                <label for="convite-password-confirmation" class="rotulo">Confirmar senha</label>
                                <div class="relative">
                                    <input type="password" id="convite-password-confirmation" name="password_confirmation" required minlength="8"
                                           autocomplete="new-password" data-senha-confirmacao placeholder="Repita a senha"
                                           class="campo" style="padding-right: 3rem">
                                    <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-400 hover:text-gray-600"
                                            data-target="convite-password-confirmation" aria-label="Mostrar senha" tabindex="-1">
                                        <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                        <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                                    </button>
                                </div>
                                <p class="mt-1.5 text-[12px] empty:hidden" data-senha-match></p>
                                <p class="erro empty:hidden">@error('password_confirmation'){{ $message }}@enderror</p>
                            </div>

                            <label for="convite-terms" class="flex items-start gap-2.5 text-[13px] text-gray-600">
                                <input type="checkbox" id="convite-terms" name="terms_aceitos" value="1" required class="mt-0.5 h-4 w-4 shrink-0 rounded accent-[#0b1f3a]">
                                <span>Li e aceito os <a href="/termos" target="_blank" rel="noopener" class="font-semibold" style="color: #0b1f3a">Termos de Uso</a> e a <a href="/privacidade" target="_blank" rel="noopener" class="font-semibold" style="color: #0b1f3a">Política de Privacidade</a>.</span>
                            </label>
                        @endif
                    </div>

                    <button type="submit" class="btn-principal mt-7">Aceitar convite</button>
                </form>
            @endif

            <div class="mt-8 text-center text-[14px]">
                <p class="text-gray-500">
                    Não esperava este convite?
                    <a href="{{ route('agendar') }}" class="font-semibold" style="color: #0b1f3a">Fale com nosso time</a>
                </p>
            </div>
        </div>
    </div>

    @include('landing_page.partials.auth-aside', [
        'titulo' => 'Um acesso seu,<br><span style="color: #0b1f3a">dentro da conta do time.</span>',
        'texto' => 'Login e senha individuais, com registro de quem consultou o quê. O saldo, os clientes e o histórico continuam sendo da conta que convidou você.',
        'selo' => 'Cada consulta fica registrada no nome de quem executou',
    ])
</section>
