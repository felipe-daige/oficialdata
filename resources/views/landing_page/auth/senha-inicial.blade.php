<section class="min-h-dvh grid grid-cols-1 lg:grid-cols-2 bg-white">
    <div class="flex flex-col justify-center px-5 sm:px-8 lg:px-12 xl:px-20 py-8 sm:py-12">
        <div class="w-full max-w-[27rem] mx-auto">
            <h1 class="text-2xl font-bold text-slate-900">Defina sua senha</h1>
            <p class="mt-2 text-base text-gray-500">Antes de continuar, substitua a senha inicial por uma senha só sua. Use pelo menos 8 caracteres, com uma letra e um número.</p>
            @if ($errors->any())
                <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
            @endif
            <form class="mt-7" method="POST" action="{{ route('password.initial.update') }}">
                @csrf
                <div class="space-y-5">
                    <div>
                        <label for="current_password" class="rotulo">Senha inicial</label>
                        <input id="current_password" name="current_password" type="password" autocomplete="current-password" class="campo" required autofocus>
                    </div>
                    <div>
                        <label for="password" class="rotulo">Nova senha</label>
                        <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" class="campo" required>
                    </div>
                    <div>
                        <label for="password_confirmation" class="rotulo">Confirme a nova senha</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" class="campo" required>
                    </div>
                </div>
                <button type="submit" class="btn-principal mt-7">Salvar senha e continuar</button>
            </form>
            <form method="POST" action="{{ route('logout') }}" class="mt-8 text-center">
                @csrf
                <button type="submit" class="text-sm font-semibold text-gray-600">Sair</button>
            </form>
        </div>
    </div>
    @include('landing_page.partials.auth-aside', [
        'titulo' => 'Seu acesso,<br>sua senha.',
        'texto' => 'Escolha uma senha diferente da inicial. Depois de salvar, você poderá continuar para sua conta.',
        'selo' => 'Primeiro acesso',
    ])
</section>
