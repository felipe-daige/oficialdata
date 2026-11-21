{{--
    Aviso com prazo + modal de confirmação do WhatsApp (docs/plataforma/verificacao-celular.md).

    Mora no LAYOUT, não no perfil: o SPA troca só o #app, então o modal e o script sobrevivem à
    navegação e qualquer tela abre o mesmo modal por `[data-abrir-confirmar-whatsapp]` (o botão do
    perfil e o do aviso). Só aparece para quem tem celular válido e ainda não confirmou — quem está
    sem número ou já obrigado cai na tela de trava antes de chegar aqui. Impersonação não vê.
--}}
@php
    $vcAtor = app()->bound(\App\Support\AccountContext::class)
        ? app(\App\Support\AccountContext::class)->actor()
        : auth()->user();
    $vcMostrar = $vcAtor instanceof \App\Models\User
        && $vcAtor->telefone_verificado_em === null
        && ! session()->has('impersonator_id')
        && \App\Support\TelefoneBr::ehCelular($vcAtor->telefone);
@endphp
@if($vcMostrar)
    <div id="aviso-confirmar-whatsapp" role="status"
          class="px-4 py-1 text-sm flex items-center justify-between gap-3"
         style="background-color: var(--ui-tint-amber-bg); border-bottom: 1px solid var(--ui-tint-amber-border); color: var(--ui-text)"
         title="Depois dessa data a confirmação passa a ser obrigatória para usar a plataforma.">
        <span class="min-w-0">Confirme seu WhatsApp até {{ \App\Support\Auth\VerificacaoExigida::prazo()->format('d/m/Y') }}.<span class="hidden sm:inline"> Depois disso ela passa a ser obrigatória.</span></span>
        <button type="button" data-abrir-confirmar-whatsapp class="cursor-pointer shrink-0 min-h-[44px] font-semibold underline">Confirmar agora</button>
    </div>

    @php($vcTelefone = \App\Support\TelefoneBr::formatar($vcAtor->telefone))
    <x-modal id="modal-confirmar-whatsapp" titulo="Confirmar WhatsApp">
        <div data-vc-modal data-enviar="{{ route('app.verificar-contato.enviar') }}" data-conferir="{{ route('app.verificar-contato.conferir') }}" class="text-center">

            {{-- Etapa 1: confirmar o número antes de gastar um envio. --}}
            <div data-vc-etapa="numero">
                <span class="mx-auto flex items-center justify-center w-14 h-14 rounded-full" style="background-color: #25d366" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="#fff"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.6 2 1.1 1 2 1.3 2.3 1.4.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.8-.1 1.4Z"/></svg>
                </span>
                <p class="text-base text-gray-600 mt-3">Vamos enviar um código de 6 dígitos para o WhatsApp</p>
                <p class="text-2xl font-bold text-gray-900 tabular-nums mt-1">{{ $vcTelefone }}</p>
                <a href="/app/perfil" data-link data-vc-alterar class="inline-flex items-center min-h-[44px] text-sm hover:underline" style="color: var(--ui-tint-action-text)">Não é esse número? Alterar no perfil</a>
                <button type="button" data-vc-enviar
                        class="cursor-pointer mt-2 w-full px-4 rounded text-base font-semibold text-white hover:opacity-90 disabled:opacity-50 disabled:cursor-wait"
                        style="background-color: var(--ui-action-solido); min-height: 48px">Enviar código</button>
            </div>

            {{-- Etapa 2: as seis caixas. Completar a sexta já confirma; não há botão a caçar. --}}
            <div data-vc-etapa="codigo" class="hidden">
                <p class="text-base text-gray-600">Digite o código enviado para</p>
                <p class="text-lg font-bold text-gray-900 tabular-nums">{{ $vcTelefone }}</p>
                <div class="mt-4">@include('autenticado.partials.otp-caixas', ['id' => 'vc-modal-otp'])</div>
                <p data-vc-mensagem class="text-sm mt-3" style="min-height: 20px" role="status" aria-live="polite"></p>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-x-4">
                    <button type="button" data-vc-reenviar class="vc-reenviar cursor-pointer min-h-[44px] text-sm font-semibold hover:underline" style="color: var(--ui-tint-action-text)">Reenviar código</button>
                    <a href="/app/perfil" data-link data-vc-alterar class="inline-flex items-center min-h-[44px] text-sm text-gray-500 hover:underline">Alterar número</a>
                </div>
                <p class="text-sm text-gray-500">O código vale por 10 minutos.</p>
            </div>

            {{-- Etapa 3: confirmado. Fecha sozinho em seguida. --}}
            <div data-vc-etapa="ok" class="hidden py-2">
                <span class="mx-auto flex items-center justify-center w-14 h-14 rounded-full" style="background-color: #047857" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                </span>
                <p class="text-lg font-bold text-gray-900 mt-3">WhatsApp confirmado</p>
                <p class="text-base text-gray-600 mt-1">Obrigado. Você não precisa fazer mais nada.</p>
            </div>

            <p data-vc-erro-envio class="hidden text-sm mt-3" role="alert" style="color: var(--ui-tint-red-text)"></p>
        </div>
    </x-modal>

    <script src="{{ asset('js/verificacao-contato.js') }}?v={{ filemtime(public_path('js/verificacao-contato.js')) }}"></script>
    <script>
    (function () {
        if (window.__confirmarWhatsappLigado) return;
        window.__confirmarWhatsappLigado = true;

        var modal = document.getElementById('modal-confirmar-whatsapp');
        var raiz = modal && modal.querySelector('[data-vc-modal]');
        if (!raiz || !window.VerificacaoContato) return;

        var etapas = {};
        raiz.querySelectorAll('[data-vc-etapa]').forEach(function (el) { etapas[el.dataset.vcEtapa] = el; });
        var btnEnviar = raiz.querySelector('[data-vc-enviar]');
        var btnReenviar = raiz.querySelector('[data-vc-reenviar]');
        var msg = raiz.querySelector('[data-vc-mensagem]');
        var erroEnvio = raiz.querySelector('[data-vc-erro-envio]');
        var relogio = null;
        var conferindo = false;

        function ir(nome) {
            Object.keys(etapas).forEach(function (k) { etapas[k].classList.toggle('hidden', k !== nome); });
            erroEnvio.classList.add('hidden');
        }
        function mensagem(texto, tipo) {
            msg.textContent = texto || '';
            msg.style.color = tipo === 'erro' ? 'var(--ui-tint-red-text)' : (tipo === 'ok' ? 'var(--ui-tint-green-text, #047857)' : 'var(--ui-text-soft, #556275)');
        }
        function csrf() {
            var m = document.querySelector('meta[name="csrf-token"]');
            return m ? m.getAttribute('content') : '';
        }
        function post(url, corpo) {
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify(corpo || {})
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) { d.__ok = r.ok; return d; });
            });
        }
        function contar(segundos) {
            clearInterval(relogio);
            var resta = segundos;
            btnReenviar.disabled = true;
            btnReenviar.textContent = 'Reenviar em ' + resta + 's';
            relogio = setInterval(function () {
                resta -= 1;
                if (resta <= 0) { clearInterval(relogio); btnReenviar.disabled = false; btnReenviar.textContent = 'Reenviar código'; return; }
                btnReenviar.textContent = 'Reenviar em ' + resta + 's';
            }, 1000);
        }

        var otp = window.VerificacaoContato.caixasCodigo(raiz.querySelector('[data-otp]'), conferir);

        function enviar(botao) {
            botao.disabled = true;
            var rotulo = botao.textContent;
            botao.textContent = 'Enviando…';
            return post(raiz.dataset.enviar).then(function (d) {
                botao.textContent = rotulo;
                if (!d.__ok || !d.success) {
                    botao.disabled = false;
                    if (etapas.codigo.classList.contains('hidden')) {
                        erroEnvio.textContent = d.message || 'Não foi possível enviar agora. Tente em alguns minutos.';
                        erroEnvio.classList.remove('hidden');
                    } else {
                        mensagem(d.message || 'Não foi possível reenviar agora.', 'erro');
                    }
                    return;
                }
                botao.disabled = false;
                ir('codigo');
                mensagem('Código enviado. Confira o seu WhatsApp.', 'ok');
                otp.limpar();
                contar(d.reenvio_em || 60);
            }).catch(function () {
                botao.disabled = false;
                botao.textContent = rotulo;
                erroEnvio.textContent = 'Falha de conexão. Tente de novo.';
                erroEnvio.classList.remove('hidden');
            });
        }

        function conferir(codigo) {
            if (conferindo) return;
            conferindo = true;
            otp.erro(false);
            otp.travar(true);
            mensagem('Confirmando…');
            // Só dígitos vão ao servidor, sempre.
            post(raiz.dataset.conferir, { codigo: window.VerificacaoContato.digitos(codigo) }).then(function (d) {
                conferindo = false;
                otp.travar(false);
                if (!d.__ok || !d.success) {
                    otp.erro(true);
                    mensagem(d.message || 'Código incorreto.', 'erro');
                    setTimeout(function () { otp.erro(false); otp.limpar(); }, 350);
                    return;
                }
                clearInterval(relogio);
                ir('ok');
                var aviso = document.getElementById('aviso-confirmar-whatsapp');
                if (aviso) aviso.remove();
                document.querySelectorAll('[data-whatsapp-status]').forEach(function (el) { el.textContent = 'Confirmado agora.'; });
                document.querySelectorAll('[data-whatsapp-selo]').forEach(function (el) { el.textContent = 'Confirmado'; el.style.backgroundColor = '#047857'; });
                document.querySelectorAll('[data-whatsapp-acao]').forEach(function (el) { el.remove(); });
                setTimeout(function () { modal.classList.add('hidden'); }, 1600);
            }).catch(function () {
                conferindo = false;
                otp.travar(false);
                mensagem('Falha de conexão. Tente de novo.', 'erro');
            });
        }

        document.addEventListener('click', function (e) {
            if (!e.target.closest('[data-abrir-confirmar-whatsapp]')) return;
            e.preventDefault();
            modal.classList.remove('hidden');
            if (!etapas.codigo.classList.contains('hidden')) otp.focar();
            else btnEnviar.focus();
        });
        raiz.querySelectorAll('[data-vc-alterar]').forEach(function (a) {
            a.addEventListener('click', function () { modal.classList.add('hidden'); });
        });
        btnEnviar.addEventListener('click', function () { enviar(btnEnviar); });
        btnReenviar.addEventListener('click', function () { enviar(btnReenviar); });
    })();
    </script>
@endif
