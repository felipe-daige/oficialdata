@php
    $user ??= Auth::user();
    $pendenciasPerfil = \App\Support\PendenciasCadastro::paraUsuario($user);
    $fullName = trim(($user->name ?? '') . ' ' . ($user->sobrenome ?? ''));
    $fullName = $fullName !== '' ? $fullName : ($user->email ?? 'Usuário');
    $memberSince = $user->created_at ? $user->created_at->format('d/m/Y') : '—';
@endphp

<style>
.perfil-pagina nav[aria-label="Minha conta"] { flex-wrap: nowrap; overflow-x: auto; padding: 3px 2px; }
.perfil-pagina nav[aria-label="Minha conta"] a { flex-shrink: 0; white-space: nowrap; min-height: 44px; display: inline-flex; align-items: center; }
.perfil-pagina input, .perfil-pagina button { min-height: 44px !important; }
.perfil-pagina input { font-size: 16px; }
.perfil-pagina :is(input, button, a, summary):focus-visible { outline: 2px solid var(--ui-action); outline-offset: 3px; }
.perfil-pagina button:disabled { opacity: .65; cursor: wait; }
.perfil-pagina [data-pendencia-campo] { color: var(--ui-tint-amber-text); font-size: 14px; margin-top: 6px; }
.perfil-pagina input[aria-invalid="true"] { border-color: var(--ui-tint-amber-text) !important; }
.perfil-pagina summary { cursor: pointer; padding: 16px; min-height: 44px; }
.perfil-pagina summary:hover { background: var(--ui-surface-hover, var(--ui-surface)); }
.perfil-pagina [hidden] { display: none; }
@media (max-width: 639px) { .perfil-pagina #form-perfil button[type="submit"] { width: 100%; justify-content: center; } }
</style>
<div class="perfil-pagina min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-5">

        <x-abas-pagina familia="conta" atual="perfil"
            descricao="Gerencie seus dados e acesso.">
            <x-slot:acoes>
                <x-theme-toggle class="theme-toggle--text" :label="true" />
            </x-slot:acoes>
        </x-abas-pagina>

        @if(session('success'))
            <div class="rounded px-3 py-2 text-sm" style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded px-3 py-2 text-sm" style="background-color: var(--ui-tint-red-bg); color: var(--ui-tint-red-text)">{{ session('error') }}</div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            {{-- ══ Coluna principal: quem eu sou e por onde entro ══════════════════ --}}
            <div class="lg:col-span-8 space-y-5">

                {{-- Dados pessoais --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-base font-semibold text-gray-900">Dados pessoais</span>
                    </div>
                    <form id="form-perfil" class="px-4 py-4 space-y-4">
                        <div id="msg-perfil" class="hidden text-sm rounded px-3 py-2" role="status"></div>
                        <p class="text-sm text-gray-500">Seus dados pessoais, inclusive quando você participa de uma equipe.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="perfil-name" class="text-sm font-semibold text-gray-500 block mb-1.5">Nome</label>
                                <input id="perfil-name" autocomplete="given-name" name="name" value="{{ $user->name ?? '' }}" class="auth-control w-full rounded border border-gray-300" required aria-describedby="pendencia-name" aria-invalid="{{ isset($pendenciasPerfil['name']) ? 'true' : 'false' }}">
                                <p id="pendencia-name" data-pendencia-campo="name" @if(!isset($pendenciasPerfil['name'])) hidden @endif>Preencha ou corrija este campo.</p>
                            </div>
                            <div>
                                <label for="perfil-sobrenome" class="text-sm font-semibold text-gray-500 block mb-1.5">Sobrenome</label>
                                <input id="perfil-sobrenome" autocomplete="family-name" name="sobrenome" value="{{ $user->sobrenome ?? '' }}" class="auth-control w-full rounded border border-gray-300" aria-describedby="pendencia-sobrenome" aria-invalid="{{ isset($pendenciasPerfil['sobrenome']) ? 'true' : 'false' }}">
                                <p id="pendencia-sobrenome" data-pendencia-campo="sobrenome" @if(!isset($pendenciasPerfil['sobrenome'])) hidden @endif>Preencha ou corrija este campo.</p>
                            </div>
                            <div>
                                <label for="perfil-telefone" class="text-sm font-semibold text-gray-500 block mb-1.5">Telefone</label>
                                <input id="perfil-telefone" autocomplete="tel" name="telefone" type="tel" inputmode="numeric" placeholder="(00) 90000-0000" data-mascara-telefone value="{{ $user->telefone ?? '' }}" class="auth-control w-full rounded border border-gray-300" aria-describedby="pendencia-telefone" aria-invalid="{{ isset($pendenciasPerfil['telefone']) ? 'true' : 'false' }}">
                                <p id="pendencia-telefone" data-pendencia-campo="telefone" @if(!isset($pendenciasPerfil['telefone'])) hidden @endif>Preencha ou corrija este campo.</p>
                            </div>
                            <div>
                                <label for="perfil-cpf" class="text-sm font-semibold text-gray-500 mb-1.5 flex items-center gap-1.5">Seu CPF
                                    @if($user->cpf)
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                        <span class="font-normal">bloqueado</span>
                                    @endif
                                </label>
                                @if($user->cpf)
                                    {{-- Travado depois de salvo; o name segue para o formulário mandar o mesmo valor. --}}
                                    <input id="perfil-cpf" name="cpf" value="{{ \App\Support\Cpf::formatar($user->cpf) }}" readonly data-cpf-travado aria-describedby="perfil-cpf-travado"
                                           class="auth-control w-full rounded border border-gray-300 cursor-not-allowed" style="background-color: var(--ui-surface-muted); color: var(--ui-text-soft)">
                                    <p id="perfil-cpf-travado" class="text-sm text-gray-500 mt-1.5">Para alterar o CPF, fale com o suporte.</p>
                                @else
                                <input id="perfil-cpf" autocomplete="off" name="cpf" value="" inputmode="numeric" placeholder="000.000.000-00" class="auth-control w-full rounded border border-gray-300" aria-describedby="pendencia-cpf" aria-invalid="{{ isset($pendenciasPerfil['cpf']) ? 'true' : 'false' }}">
                                @endif
                                <p id="pendencia-cpf" data-pendencia-campo="cpf" @if(!isset($pendenciasPerfil['cpf'])) hidden @endif>Preencha ou corrija este campo.</p>
                                <p class="text-sm text-gray-500 mt-1.5">Usado quando você solicita certidões judiciais.</p>
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="auth-control cursor-pointer inline-flex items-center rounded text-sm font-bold text-white hover:opacity-90" style="background-color: var(--ui-action-solido)">Salvar alterações</button>
                        </div>
                    </form>
                </div>

                {{-- WhatsApp: mesmo molde do bloco de e-mail, com selo de confirmado (docs/plataforma/verificacao-celular.md).
                     O botão abre o modal do layout; o href é a saída quando o modal não está na página. --}}
                @php($waCelular = \App\Support\TelefoneBr::ehCelular($user->telefone))
                <div class="bg-white rounded border border-gray-300 overflow-hidden" data-whatsapp-bloco>
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-base font-semibold text-gray-900">WhatsApp</span>
                        @if($user->telefone_verificado_em)
                            <span data-whatsapp-selo class="text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color: #047857">Confirmado</span>
                        @else
                            <span data-whatsapp-selo class="text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color: #b45309">Não confirmado</span>
                        @endif
                    </div>
                    <div class="px-4 py-4 flex items-center justify-between gap-3 flex-wrap">
                        <div class="min-w-0">
                            <p class="text-sm text-gray-900 font-medium tabular-nums">{{ \App\Support\TelefoneBr::formatar($user->telefone) ?: 'Nenhum celular cadastrado' }}</p>
                            <p class="text-sm text-gray-500 mt-0.5" data-whatsapp-status>
                                @if($user->telefone_verificado_em)
                                    Confirmado em {{ $user->telefone_verificado_em->timezone('America/Sao_Paulo')->format('d/m/Y') }}.
                                @elseif($waCelular)
                                    Confirme até {{ \App\Support\Auth\VerificacaoExigida::prazo()->format('d/m/Y') }} para receber avisos e manter sua conta segura.
                                @else
                                    Informe um celular com WhatsApp no campo Telefone acima e salve.
                                @endif
                            </p>
                        </div>
                        @if(! $user->telefone_verificado_em && $waCelular)
                            <a href="/app/verificar-contato?opcional=1&amp;voltar=/app/perfil" data-abrir-confirmar-whatsapp data-whatsapp-acao
                               class="auth-control cursor-pointer shrink-0 inline-flex items-center rounded text-sm font-bold text-white hover:opacity-90"
                               style="background-color: var(--ui-action-solido)">Confirmar WhatsApp</a>
                        @endif
                    </div>
                </div>

                {{-- E-mail de acesso --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-base font-semibold text-gray-900">E-mail de acesso</span>
                        @if($user->hasVerifiedEmail())
                            <span class="text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color: #047857">Verificado</span>
                        @else
                            <span class="text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color: #b45309">Não verificado</span>
                        @endif
                    </div>
                    <div class="px-4 py-4 space-y-4">
                        <div id="msg-email" class="hidden text-sm rounded px-3 py-2"></div>

                        <div class="flex items-center justify-between gap-3 flex-wrap">
                            <div class="min-w-0">
                                <p class="text-sm text-gray-900 font-medium break-all">{{ $user->email }}</p>
                                @unless($user->hasVerifiedEmail())
                                    <p class="text-sm text-gray-500 mt-0.5">Confirme seu e-mail para receber avisos de pagamento, alertas e monitoramento.</p>
                                @endunless
                            </div>
                            @unless($user->hasVerifiedEmail())
                                <button type="button" id="btn-reenviar-verificacao" class="auth-control cursor-pointer shrink-0 inline-flex items-center rounded border border-gray-300 text-sm font-bold text-gray-700 hover:bg-gray-50">Reenviar verificação</button>
                            @endunless
                        </div>

                        @if($user->pending_email)
                            <div class="rounded px-3 py-2.5 text-sm flex items-center justify-between gap-3 flex-wrap" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                                <span>Troca pendente para <strong>{{ $user->pending_email }}</strong> — confirme pelo link enviado a esse endereço. Até lá, o e-mail atual continua valendo.</span>
                                <button type="button" id="btn-cancelar-troca-email" class="cursor-pointer shrink-0 px-2 py-1 text-sm font-semibold border rounded" style="border-color: #92400e">Cancelar</button>
                            </div>
                        @endif

                        <form id="form-email" class="space-y-4 pt-3 border-t border-gray-100">
                            <p class="text-sm text-gray-500">Trocar o e-mail exige confirmação no endereço NOVO. Nada muda até você clicar no link que enviarmos para lá.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="text-sm font-semibold text-gray-500 block mb-1.5">Novo e-mail</label>
                                    <input type="email" name="email" class="auth-control w-full rounded border border-gray-300" required>
                                </div>
                                <div>
                                    <label class="text-sm font-semibold text-gray-500 block mb-1.5">Senha atual</label>
                                    <input type="password" name="current_password" class="auth-control w-full rounded border border-gray-300" required>
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="auth-control cursor-pointer inline-flex items-center rounded border border-gray-300 text-sm font-bold text-gray-700 hover:bg-gray-50">Enviar confirmação</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- ══ Coluna lateral: trocar senha e ver a conta ══════════════════════ --}}
            <div class="lg:col-span-4 space-y-5">

                <details class="bg-white rounded border border-gray-300 overflow-hidden">
                    <summary class="text-base font-semibold text-gray-900">Segurança · alterar senha</summary>
                    <form id="form-senha" class="px-4 py-4 space-y-4">
                        <div id="msg-senha" class="hidden text-sm rounded px-3 py-2"></div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 block mb-1.5">Senha atual</label>
                            <input type="password" name="current_password" class="auth-control w-full rounded border border-gray-300" required>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 block mb-1.5">Nova senha</label>
                            <input type="password" name="password" class="auth-control w-full rounded border border-gray-300" required>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 block mb-1.5">Confirmar nova senha</label>
                            <input type="password" name="password_confirmation" class="auth-control w-full rounded border border-gray-300" required>
                        </div>
                        <button type="submit" class="auth-control cursor-pointer w-full inline-flex items-center justify-center rounded text-sm font-bold text-white hover:opacity-90" style="background-color: var(--ui-action-solido)">Alterar senha</button>
                    </form>
                </details>

                <div class="bg-white rounded border border-gray-300 px-4 py-4 space-y-3">
                    <div class="flex items-center gap-3">
                        <x-avatar-usuario :user="$user" tamanho="lg" />
                        <div class="min-w-0">
                            <p data-perfil-nome class="text-base font-semibold text-gray-900 break-words">{{ $fullName }}</p>
                            <p class="text-sm text-gray-500 break-all">{{ $user->email }}</p>
                        </div>
                    </div>
                    <p class="text-sm text-gray-500">Membro desde {{ $memberSince }} · ID #{{ $user->id }}</p>
                    @if((! app()->bound(\App\Support\AccountContext::class) || app(\App\Support\AccountContext::class)->isOwner()))
                        <a href="/app/saldo" data-link class="text-sm font-semibold underline" style="color:var(--ui-tint-action-text)">Ver assinatura, consumo e saldo →</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Máscara do telefone: só números entram e só números vão ao servidor (docs/plataforma/verificacao-celular.md). --}}
<script src="{{ asset('js/verificacao-contato.js') }}?v={{ filemtime(public_path('js/verificacao-contato.js')) }}"></script>
<script>
(function () {
    // Antes dos listeners do formulário: o submit da máscara troca o valor por dígitos primeiro.
    if (window.VerificacaoContato) window.VerificacaoContato.mascaraTelefone(document.getElementById('perfil-telefone'));
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.getAttribute('content') : '';

    function showMsg(el, ok, text) {
        el.classList.remove('hidden');
        el.style.backgroundColor = ok ? 'var(--ui-tint-green-bg)' : 'var(--ui-tint-red-bg)';
        el.style.color = ok ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-red-text)';
        el.textContent = text;
        el.setAttribute('tabindex', '-1');
        el.focus();
    }

    function submitForm(form, url, method, msgEl, onOk) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var button = form.querySelector('button[type="submit"]');
            if (button.disabled) return;
            var label = button.textContent;
            button.disabled = true;
            button.textContent = 'Salvando…';
            form.setAttribute('aria-busy', 'true');
            msgEl.classList.add('hidden');
            var body = {};
            new FormData(form).forEach(function (v, k) { body[k] = v; });
            fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            }).then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            }).then(function (res) {
                if (res.ok && res.data.success) {
                    showMsg(msgEl, true, res.data.message || 'Alterações salvas.');
                    if (onOk) onOk(res.data);
                } else {
                    var first = res.data.errors ? Object.values(res.data.errors)[0][0] : (res.data.message || 'Erro ao salvar.');
                    showMsg(msgEl, false, first);
                    Object.entries(res.data.errors || {}).forEach(function ([name, errors]) {
                        var input = form.elements.namedItem(name);
                        if (!input) return;
                        input.setAttribute('aria-invalid', 'true');
                        var hint = form.querySelector('[data-pendencia-campo="' + name + '"]');
                        if (hint) { hint.hidden = false; hint.textContent = errors[0]; }
                    });
                    var invalid = Object.keys(res.data.errors || {})[0];
                    if (invalid) form.elements.namedItem(invalid)?.focus();
                }
            }).catch(function () {
                showMsg(msgEl, false, 'Falha de conexão. Seus dados foram mantidos. Tente novamente.');
            }).finally(function () {
                button.disabled = false;
                button.textContent = label;
                form.removeAttribute('aria-busy');
            });
        });
    }

    var formPerfil = document.getElementById('form-perfil');
    if (formPerfil) {
        submitForm(formPerfil, '/app/perfil', 'PATCH', document.getElementById('msg-perfil'), function (data) {
            var pendencias = data.pendencias_cadastro || {};
            formPerfil.querySelectorAll('[data-pendencia-campo]').forEach(function (hint) {
                var name = hint.dataset.pendenciaCampo;
                hint.hidden = !pendencias[name];
                hint.textContent = 'Preencha ou corrija este campo.';
                formPerfil.elements.namedItem(name).setAttribute('aria-invalid', pendencias[name] ? 'true' : 'false');
            });
            if (data.user && formPerfil.isConnected) document.querySelector('[data-perfil-nome]').textContent = [data.user.name, data.user.sobrenome].filter(Boolean).join(' ');
            document.dispatchEvent(new CustomEvent('cadastro:atualizado', { detail: { pendencias: pendencias } }));
        });
        if (new URLSearchParams(window.location.search).get('completar') === '1') {
            var primeiro = @json(array_key_first($pendenciasPerfil));
            var alvo = primeiro ? formPerfil.elements.namedItem(primeiro) : formPerfil;
            requestAnimationFrame(function () {
                alvo?.scrollIntoView({ block: 'center' });
                alvo?.focus({ preventScroll: true });
            });
        }
    }

    var formSenha = document.getElementById('form-senha');
    if (formSenha) submitForm(formSenha, '/app/perfil/senha', 'PUT', document.getElementById('msg-senha'), function () {
        formSenha.reset();
    });

    var msgEmail = document.getElementById('msg-email');

    var formEmail = document.getElementById('form-email');
    if (formEmail) submitForm(formEmail, '/app/perfil/email', 'PATCH', msgEmail, function () {
        formEmail.reset();
    });

    function acaoEmail(url, method) {
        fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
        }).then(function (res) {
            showMsg(msgEmail, res.ok && res.data.success, res.data.message || 'Erro na operação.');
        }).catch(function () {
            showMsg(msgEmail, false, 'Falha de conexão.');
        });
    }

    var btnReenviar = document.getElementById('btn-reenviar-verificacao');
    if (btnReenviar) btnReenviar.addEventListener('click', function () {
        acaoEmail('/app/perfil/email/reenviar', 'POST');
    });

    var btnCancelarTroca = document.getElementById('btn-cancelar-troca-email');
    if (btnCancelarTroca) btnCancelarTroca.addEventListener('click', function () {
        acaoEmail('/app/perfil/email', 'DELETE');
    });
})();
</script>
