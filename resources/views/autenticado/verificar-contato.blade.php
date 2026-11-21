<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Confirme seu contato | {{ \App\Support\Marca::nome() }}</title>
    <link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="auth-ui bg-gray-100">
<x-theme-toggle class="theme-toggle--floating" />
@php
    $NAVY = '#0b1f3a';
    // Página standalone (sem sidebar), no molde do reaceite de termos. docs/plataforma/verificacao-celular.md
@endphp

<div class="min-h-screen flex flex-col items-center justify-center px-4 py-6">
    <x-brand-lockup href="/inicio" size="xs" class="mb-2.5" />

    <div class="w-full bg-white rounded-lg border border-gray-300 overflow-hidden" style="max-width: 30rem; border-top: 3px solid {{ $NAVY }}; box-shadow: 0 4px 16px rgba(11,31,58,0.08);">

        @if (session('status'))
            <div class="mx-4 sm:mx-5 mt-4 rounded border border-gray-300 border-l-4 p-2.5 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text, #047857)" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($precisaCelular || $precisaNumero)
            <div class="px-4 sm:px-5 pt-4 pb-4">
                @if ($precisaCelular)
                    <h1 class="text-lg font-bold text-gray-900 leading-tight">Confirme seu celular</h1>
                    <p class="text-base text-gray-600 mt-1">
                        Vamos enviar um código de 6 dígitos para o WhatsApp do número abaixo.
                    </p>
                @else
                    <h1 class="text-lg font-bold text-gray-900 leading-tight">Informe seu celular</h1>
                    <p class="text-base text-gray-600 mt-1">
                        Precisamos de um celular com WhatsApp na sua conta para avisos e para a sua segurança.
                    </p>
                @endif

                @if ($telefoneFormatado)
                <div class="mt-3 flex items-center justify-between gap-3 rounded border border-gray-300 px-3 py-2.5" style="background-color: var(--ui-surface-muted)">
                    <span class="text-base font-semibold text-gray-900 tabular-nums">{{ $telefoneFormatado ?: 'Nenhum número cadastrado' }}</span>
                    <button type="button" id="vc-trocar-abrir" class="cursor-pointer text-sm hover:underline" style="color: var(--ui-tint-action-text)">Trocar número</button>
                </div>
                @endif

                <form method="POST" action="{{ route('app.verificar-contato.telefone') }}" id="vc-trocar" class="mt-3 {{ $ehCelular && ! $errors->has('telefone') ? 'hidden' : '' }}">
                    @csrf
                    <label for="vc-telefone" class="block text-sm font-medium text-gray-700">Celular com WhatsApp</label>
                    <div class="mt-1 flex gap-2">
                        <input id="vc-telefone" name="telefone" type="tel" inputmode="numeric" autocomplete="tel" required data-mascara-telefone
                               placeholder="(00) 90000-0000" value="{{ old('telefone') }}"
                               class="flex-1 min-w-0 rounded border border-gray-300 px-3 py-2 text-base text-gray-900 bg-white">
                        <button type="submit" class="cursor-pointer shrink-0 px-4 py-2 rounded border border-gray-300 text-sm font-semibold text-gray-800 bg-white hover:bg-gray-50">Salvar</button>
                    </div>
                    @error('telefone')
                        <p class="text-sm mt-1" style="color: var(--ui-tint-red-text)">{{ $message }}</p>
                    @enderror
                </form>

                @if ($ehCelular && $precisaCelular)
                    <form method="POST" action="{{ route('app.verificar-contato.enviar') }}" class="mt-3">
                        @csrf
                        <button type="submit" id="vc-enviar" data-espera="{{ $segundosReenvio }}"
                                class="cursor-pointer w-full px-4 py-2.5 rounded text-base font-semibold text-white hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                                style="background-color: var(--ui-action-solido)">
                            {{ $codigoPendente ? 'Enviar outro código' : 'Enviar código pelo WhatsApp' }}
                        </button>
                    </form>
                    @error('envio')
                        <p class="text-sm mt-1.5" style="color: var(--ui-tint-red-text)" role="alert">{{ $message }}</p>
                    @enderror

                    @if ($codigoPendente || $errors->has('codigo'))
                        {{-- Seis caixas; completar a sexta envia o formulário com SÓ os dígitos. --}}
                        <form method="POST" action="{{ route('app.verificar-contato.conferir') }}" class="mt-5 text-center" id="vc-form-codigo">
                            @csrf
                            <input type="hidden" name="voltar" value="{{ $voltar }}">
                            <p class="text-sm font-medium text-gray-700 mb-2">Digite o código recebido</p>
                            @include('autenticado.partials.otp-caixas', ['id' => 'vc-otp', 'name' => 'codigo'])
                            @error('codigo')
                                <p class="text-sm mt-2" style="color: var(--ui-tint-red-text)" role="alert">{{ $message }}</p>
                            @enderror
                            <button type="submit" class="cursor-pointer mt-3 w-full px-4 py-2.5 rounded text-base font-semibold text-white hover:opacity-90" style="background-color: var(--ui-action-solido)">Confirmar</button>
                            <p class="text-sm text-gray-500 mt-1.5">O código vale por 10 minutos.</p>
                        </form>
                    @endif
                @endif
            </div>
        @endif

        @if ($precisaEmail)
            <div class="px-4 sm:px-5 py-4 {{ ($precisaCelular || $precisaNumero) ? 'border-t border-gray-200' : '' }}">
                <h2 class="text-lg font-bold text-gray-900 leading-tight">Confirme seu e-mail</h2>
                <p class="text-base text-gray-600 mt-1">
                    Enviamos um link para <strong class="text-gray-900">{{ $user->email }}</strong>. Abra o link e volte a esta página.
                </p>
                <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
                    @csrf
                    <button type="submit" class="cursor-pointer px-4 py-2 rounded border border-gray-300 text-sm font-semibold text-gray-800 bg-white hover:bg-gray-50">Reenviar link</button>
                </form>
            </div>
        @endif

        <div class="px-4 sm:px-5 py-3 border-t border-gray-200 flex items-center justify-between gap-3" style="background-color: var(--ui-surface-muted)">
            <p class="text-sm text-gray-500 leading-tight">
                Não recebeu? Escreva para <a href="mailto:{{ \App\Support\Marca::emailSuporte() }}" class="hover:underline" style="color: var(--ui-tint-action-text)">{{ \App\Support\Marca::emailSuporte() }}</a>
            </p>
            <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                @csrf
                <button type="submit" class="cursor-pointer text-sm text-gray-500 hover:underline">Sair</button>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('js/verificacao-contato.js') }}?v={{ filemtime(public_path('js/verificacao-contato.js')) }}"></script>
<script>
(function () {
    // Máscara no telefone e caixas do código; o servidor recebe sempre só dígitos.
    window.VerificacaoContato.mascaraTelefone(document.getElementById('vc-telefone'));
    var formCodigo = document.getElementById('vc-form-codigo');
    if (formCodigo) {
        var oculto = formCodigo.querySelector('[data-otp-valor]');
        var otp = window.VerificacaoContato.caixasCodigo(formCodigo.querySelector('[data-otp]'), function (codigo) {
            oculto.value = codigo;
            formCodigo.submit();
        });
        formCodigo.addEventListener('submit', function () { oculto.value = window.VerificacaoContato.digitos(otp.valor()); });
        @if ($errors->has('codigo')) otp.erro(true); @endif
        otp.focar();
    }

    var abrir = document.getElementById('vc-trocar-abrir');
    var form = document.getElementById('vc-trocar');
    if (abrir && form) {
        abrir.addEventListener('click', function () {
            form.classList.toggle('hidden');
            var campo = document.getElementById('vc-telefone');
            if (campo && !form.classList.contains('hidden')) campo.focus();
        });
    }

    // Contagem regressiva do reenvio: botão travado diz quanto falta, não fica mudo.
    var botao = document.getElementById('vc-enviar');
    if (!botao) return;
    var resta = parseInt(botao.dataset.espera || '0', 10);
    var rotulo = botao.textContent.trim();
    function tique() {
        if (resta <= 0) { botao.disabled = false; botao.textContent = rotulo; return; }
        botao.disabled = true;
        botao.textContent = 'Enviar outro código em ' + resta + 's';
        resta -= 1;
        setTimeout(tique, 1000);
    }
    tique();
})();
</script>
</body>
</html>
