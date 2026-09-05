<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Atualizamos nossos termos | {{ \App\Support\Marca::nome() }}</title>
    <link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="auth-ui bg-gray-100">
<x-theme-toggle class="theme-toggle--floating" />
@php
    $NAVY = '#0b1f3a';
    $VERDE = '#047857';
    $AMBAR = '#b45309';
    $total = count($pendentes);
@endphp

<div class="min-h-screen flex flex-col items-center justify-center px-4 py-6">

    {{-- Marca acima do card: página standalone (sem sidebar); sem isto parece erro de navegador. --}}
    <x-brand-lockup href="/inicio" size="xs" class="mb-2.5" />

    <div class="w-full bg-white rounded-lg border border-gray-300 overflow-hidden" style="max-width: 38rem; border-top: 3px solid {{ $NAVY }}; box-shadow: 0 4px 16px rgba(11,31,58,0.08);">

        <div class="px-4 sm:px-5 pt-4 pb-3 border-b border-gray-200">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-base font-bold text-gray-900 leading-tight">Atualizamos nossos termos</h1>
                    <p class="text-[12px] text-gray-500 mt-0.5">
                        Leia {{ $total > 1 ? 'os documentos' : 'o documento' }} aqui mesmo — abrem nesta página.
                    </p>
                </div>
                {{-- Contador no topo: o botão final nasce travado e sem isso não dá pra saber
                     quanto falta pra destravar. --}}
                <span id="reaceite-contador" aria-live="polite"
                      class="shrink-0 px-2 py-0.5 rounded text-[11px] font-bold tabular-nums text-gray-600"
                      style="background-color: var(--ui-canvas)">0/{{ $total }}</span>
            </div>
            <div class="mt-2 h-1 rounded-full overflow-hidden" style="background-color: var(--ui-surface-strong)">
                <div id="reaceite-barra" class="h-full transition-all" style="width: 0%; background-color: {{ $VERDE }}"></div>
            </div>
        </div>

        <form method="POST" action="{{ route('app.reaceite.aceitar') }}" id="form-reaceite">
            @csrf

            <div class="p-3 sm:p-4 space-y-2">
                @foreach($pendentes as $slug)
                    @php
                        $doc_titulo = \App\Support\DocumentoLegal::titulo($slug);
                        $doc_versao = \App\Support\DocumentoLegal::versao($slug);
                        $doc_aceita = \App\Support\DocumentoLegal::versaoAceita($user, $slug);
                        $doc_novidades = \App\Support\DocumentoLegal::novidades($slug);
                    @endphp

                    {{-- O CARD INTEIRO é o gatilho: clicar em qualquer ponto abre o leitor no modo
                         de aceite. Antes só o botãozinho da ponta abria, e o alvo óbvio do clique
                         (o nome do documento) não respondia a nada. --}}
                    <div id="reaceite-card-{{ $slug }}"
                         data-legal-abrir="{{ $slug }}"
                         data-legal-modo="marcar"
                         data-legal-alvo="#reaceite-{{ $slug }}"
                         role="button" tabindex="0"
                         aria-label="Ler e aceitar {{ $doc_titulo }}, versão {{ $doc_versao }}"
                         class="cursor-pointer block w-full text-left border border-gray-300 rounded-lg px-3 py-2.5 transition hover:border-gray-400 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-1"
                         style="--tw-ring-color: {{ $NAVY }}">

                        <div class="flex items-center gap-2.5">
                            <span id="reaceite-marca-{{ $slug }}"
                                  class="shrink-0 w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center text-white text-[11px] font-bold leading-none"></span>

                            <div class="min-w-0 flex-1">
                                <p class="text-[13px] font-bold text-gray-900 leading-tight truncate">
                                    {{ $doc_titulo }}
                                    <span class="font-semibold text-gray-400">v{{ $doc_versao }}</span>
                                </p>
                                <p class="text-[11px] text-gray-500 leading-tight">
                                    @if($doc_aceita)Você aceitou a v{{ $doc_aceita }}@else Primeiro aceite @endif
                                </p>
                            </div>

                            <span id="reaceite-acao-{{ $slug }}"
                                  class="shrink-0 px-2.5 py-1 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                  style="background-color: {{ $NAVY }}">Ler</span>
                        </div>

                        @if($doc_novidades)
                            {{-- borda à esquerda em vez de fundo próprio: o card fica verde quando
                                 aceito, e um bloco cinza viraria mancha em cima do verde --}}
                            <div class="mt-2 ml-7 pl-2" style="border-left: 2px solid {{ $AMBAR }}">
                                {{-- sem o rótulo, os bullets ficam ambíguos: parecem resumo do
                                     documento, não a lista do que mudou nesta versão --}}
                                <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: {{ $AMBAR }}">O que mudou</p>
                                <ul class="space-y-0.5">
                                    @foreach($doc_novidades as $novidade)
                                        <li class="text-[11px] text-gray-600 leading-snug">{{ $novidade }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>

                    {{-- Carga do POST. Escondido de propósito: quem confirma é o botão dentro do
                         leitor (que exige percorrer o texto), não uma caixinha solta. --}}
                    <input type="checkbox" name="documentos[]" value="{{ $slug }}"
                           id="reaceite-{{ $slug }}" disabled class="hidden" data-reaceite-doc>
                @endforeach
            </div>
        </form>

        @if($errors->any())
            <div class="mx-3 sm:mx-4 mb-2 rounded border border-gray-300 border-l-4 p-2.5 text-[12px] text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="px-4 sm:px-5 py-3 border-t border-gray-200" style="background-color: var(--ui-surface-muted)">
            <button type="submit" form="form-reaceite" id="reaceite-enviar" disabled
                    class="cursor-pointer w-full px-4 py-2.5 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: {{ $NAVY }}">
                Aceitar e continuar
            </button>

            {{-- Botão travado sem explicação vira beco: o texto diz o que falta pra destravar. --}}
            <p id="reaceite-motivo" class="text-[11px] text-center text-gray-500 mt-1.5">
                Abra {{ $total > 1 ? 'os '.$total.' documentos' : 'o documento' }} para liberar o aceite.
            </p>

            <div class="mt-2.5 pt-2.5 border-t border-gray-200 flex items-center justify-between gap-3">
                <p class="text-[10px] text-gray-400 leading-tight">
                    Registramos data, versão, IP e navegador — trilha no Centro de Privacidade.
                </p>
                <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="cursor-pointer text-[11px] text-gray-500 hover:underline">Sair</button>
                </form>
            </div>
        </div>
    </div>

    <p class="text-[10px] text-gray-400 mt-2.5">
        Dúvida? <a href="mailto:{{ \App\Support\Marca::emailContato() }}" class="hover:underline" style="color: var(--ui-tint-action-text)">{{ \App\Support\Marca::emailContato() }}</a>
    </p>
</div>

<x-legal-leitor />

<script>
    // Estado visual de cada card + progresso + destrave do envio. Fonte da verdade é o
    // checkbox escondido, que o leitor em modal marca ao confirmar a leitura.
    (function () {
        const form = document.getElementById('form-reaceite');
        const enviar = document.getElementById('reaceite-enviar');
        const motivo = document.getElementById('reaceite-motivo');
        const contador = document.getElementById('reaceite-contador');
        const barra = document.getElementById('reaceite-barra');
        const caixas = Array.from(form.querySelectorAll('[data-reaceite-doc]'));
        const VERDE = '#047857';
        const NAVY = '#0b1f3a';

        function pintarCard(caixa) {
            const card = document.getElementById('reaceite-card-' + caixa.value);
            const marca = document.getElementById('reaceite-marca-' + caixa.value);
            const acao = document.getElementById('reaceite-acao-' + caixa.value);
            if (!card) return;

            if (caixa.checked) {
                card.style.borderColor = VERDE;
                card.style.backgroundColor = 'var(--ui-tint-green-bg)';
                marca.style.backgroundColor = VERDE;
                marca.style.borderColor = VERDE;
                marca.textContent = '✓';
                acao.textContent = 'Aceito';
                acao.style.backgroundColor = VERDE;
                card.setAttribute('aria-label', 'Aceito. Reabrir para reler.');
            } else {
                card.style.borderColor = '';
                card.style.backgroundColor = '';
                marca.style.backgroundColor = '';
                marca.style.borderColor = '';
                marca.textContent = '';
                acao.textContent = 'Ler';
                acao.style.backgroundColor = NAVY;
            }
        }

        function revisar() {
            const lidos = caixas.filter((c) => c.checked).length;
            const total = caixas.length;

            caixas.forEach(pintarCard);
            contador.textContent = lidos + '/' + total;
            barra.style.width = (total ? Math.round((lidos / total) * 100) : 100) + '%';

            const faltam = total - lidos;
            enviar.disabled = faltam > 0;
            motivo.textContent = faltam > 0
                ? (faltam > 1 ? 'Faltam ' + faltam + ' documentos para liberar o aceite.' : 'Falta 1 documento para liberar o aceite.')
                : 'Tudo lido. Ao continuar, seu aceite é registrado na trilha.';
        }

        caixas.forEach((c) => c.addEventListener('change', revisar));
        revisar();
    })();
</script>
</body>
</html>
