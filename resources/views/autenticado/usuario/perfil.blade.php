@php
    $user ??= Auth::user();
    $fullName = trim(($user->name ?? '') . ' ' . ($user->sobrenome ?? ''));
    $fullName = $fullName !== '' ? $fullName : ($user->email ?? 'Usuário');
    $memberSince = $user->created_at ? $user->created_at->format('d/m/Y') : '—';
    $saldoReais ??= 0;
    $trialAtivo ??= false;
    $trialExpiraEm ??= null;
    $trialCreditosRestantes ??= null;
    $planoLabel = $trialAtivo ? 'Trial ativo' : 'Conta ativa';
    $planoHex = $trialAtivo ? '#2563eb' : '#047857';
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-5">

        <x-abas-pagina familia="conta" atual="perfil"
            descricao="Seus dados, senha, equipe, privacidade e notificações — tudo aqui.">
            <x-slot:acoes>
                <x-theme-toggle class="theme-toggle--text" :label="true" />
            </x-slot:acoes>
        </x-abas-pagina>

        @if(session('success'))
            <div class="rounded px-3 py-2 text-[12px]" style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded px-3 py-2 text-[12px]" style="background-color: var(--ui-tint-red-bg); color: var(--ui-tint-red-text)">{{ session('error') }}</div>
        @endif

        {{-- Identidade: quem é a conta + os 3 fatos que ela responde de relance. Os fatos moravam
             numa `<dl>` da coluna da direita, repetindo "Membro desde" que já estava no hero —
             mesma informação em dois cantos da mesma tela. `Marketing` saiu de vez: é consentimento,
             mora na aba Privacidade, e aqui aparecia como texto morto ("Não") sem ação nenhuma. --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="flex flex-col lg:flex-row lg:items-stretch">
                <div class="flex items-center gap-4 px-4 py-4 min-w-0 flex-1">
                    <x-avatar-usuario :user="$user" tamanho="lg" />
                    <div class="min-w-0">
                        <p class="text-base font-bold text-gray-900 truncate">{{ $fullName }}</p>
                        <p class="text-[12px] text-gray-500 truncate">{{ $user->email ?? '—' }}</p>
                        <span class="inline-block mt-1.5 whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $planoHex }}">{{ $planoLabel }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-3 border-t lg:border-t-0 lg:border-l border-gray-200 divide-x divide-gray-200 shrink-0">
                    @php
                        $__acessoOk = $user->hasVerifiedEmail();
                    @endphp
                    @foreach([
                        ['Membro desde', $memberSince, '#111827'],
                        ['ID do usuário', '#'.($user->id ?? '—'), '#111827'],
                        ['Acesso', $__acessoOk ? 'Verificado' : 'Pendente', $__acessoOk ? '#047857' : '#b45309'],
                    ] as [$__rotulo, $__valor, $__cor])
                        <div class="px-4 py-4 lg:min-w-[132px]">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">{{ $__rotulo }}</p>
                            {{-- Cor sempre inline: o ternário no `class` gerava DOIS atributos
                                 `class` no mesmo `<p>` quando não havia cor de estado. --}}
                            <p class="text-[13px] font-bold mt-1 tabular-nums" style="color: {{ $__cor }}">{{ $__valor }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            {{-- ══ Coluna principal: quem eu sou e por onde entro ══════════════════ --}}
            <div class="lg:col-span-8 space-y-5">

                {{-- Dados pessoais --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Dados pessoais</span>
                    </div>
                    <form id="form-perfil" class="px-4 py-4 space-y-4">
                        <div id="msg-perfil" class="hidden text-[12px] rounded px-3 py-2"></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Nome</label>
                                <input name="name" value="{{ $user->name ?? '' }}" class="auth-control w-full rounded border border-gray-300" required>
                            </div>
                            <div>
                                <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Sobrenome</label>
                                <input name="sobrenome" value="{{ $user->sobrenome ?? '' }}" class="auth-control w-full rounded border border-gray-300">
                            </div>
                            <div>
                                <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Telefone</label>
                                <input name="telefone" value="{{ $user->telefone ?? '' }}" class="auth-control w-full rounded border border-gray-300">
                            </div>
                            <div>
                                <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">CPF do responsável</label>
                                <input name="cpf" value="{{ $user->cpf ? \App\Support\Cpf::formatar($user->cpf) : '' }}" inputmode="numeric" placeholder="000.000.000-00" class="auth-control w-full rounded border border-gray-300">
                                <p class="text-[11px] text-gray-500 mt-1.5">Solicitante das certidões judiciais (CEAT e afins).</p>
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="auth-control cursor-pointer inline-flex items-center rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: var(--ui-action)">Salvar</button>
                        </div>
                    </form>
                </div>

                {{-- E-mail de acesso --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">E-mail de acesso</span>
                        @if($user->hasVerifiedEmail())
                            <span class="text-[10px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded text-white" style="background-color: #047857">Verificado</span>
                        @else
                            <span class="text-[10px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded text-white" style="background-color: #b45309">Não verificado</span>
                        @endif
                    </div>
                    <div class="px-4 py-4 space-y-4">
                        <div id="msg-email" class="hidden text-[12px] rounded px-3 py-2"></div>

                        <div class="flex items-center justify-between gap-3 flex-wrap">
                            <div class="min-w-0">
                                <p class="text-[13px] text-gray-900 font-medium break-all">{{ $user->email }}</p>
                                @unless($user->hasVerifiedEmail())
                                    <p class="text-[11px] text-gray-500 mt-0.5">Confirme seu e-mail para receber avisos de pagamento, alertas e monitoramento.</p>
                                @endunless
                            </div>
                            @unless($user->hasVerifiedEmail())
                                <button type="button" id="btn-reenviar-verificacao" class="auth-control cursor-pointer shrink-0 inline-flex items-center rounded border border-gray-300 text-[12px] font-bold uppercase tracking-wide text-gray-700 hover:bg-gray-50">Reenviar verificação</button>
                            @endunless
                        </div>

                        @if($user->pending_email)
                            <div class="rounded px-3 py-2.5 text-[12px] flex items-center justify-between gap-3 flex-wrap" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                                <span>Troca pendente para <strong>{{ $user->pending_email }}</strong> — confirme pelo link enviado a esse endereço. Até lá, o e-mail atual continua valendo.</span>
                                <button type="button" id="btn-cancelar-troca-email" class="cursor-pointer shrink-0 px-2 py-1 text-[11px] font-semibold border rounded" style="border-color: #92400e">Cancelar</button>
                            </div>
                        @endif

                        <form id="form-email" class="space-y-4 pt-3 border-t border-gray-100">
                            <p class="text-[11px] text-gray-500">Trocar o e-mail exige confirmação no endereço NOVO. Nada muda até você clicar no link que enviarmos para lá.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Novo e-mail</label>
                                    <input type="email" name="email" class="auth-control w-full rounded border border-gray-300" required>
                                </div>
                                <div>
                                    <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Senha atual</label>
                                    <input type="password" name="current_password" class="auth-control w-full rounded border border-gray-300" required>
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="auth-control cursor-pointer inline-flex items-center rounded border border-gray-300 text-[12px] font-bold uppercase tracking-wide text-gray-700 hover:bg-gray-50">Enviar confirmação</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- ══ Coluna lateral: trocar senha e ver a conta ══════════════════════ --}}
            <div class="lg:col-span-4 space-y-5">

                {{-- Segurança. Veio da coluna larga: com 3 campos lado a lado num grid de 8/12,
                     "Confirmar nova senha" cabia em 200px e o rótulo quebrava em duas linhas.
                     Empilhado na coluna estreita cada campo tem a largura inteira. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Segurança</span>
                    </div>
                    <form id="form-senha" class="px-4 py-4 space-y-4">
                        <div id="msg-senha" class="hidden text-[12px] rounded px-3 py-2"></div>
                        <div>
                            <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Senha atual</label>
                            <input type="password" name="current_password" class="auth-control w-full rounded border border-gray-300" required>
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Nova senha</label>
                            <input type="password" name="password" class="auth-control w-full rounded border border-gray-300" required>
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide block mb-1.5">Confirmar nova senha</label>
                            <input type="password" name="password_confirmation" class="auth-control w-full rounded border border-gray-300" required>
                        </div>
                        <button type="submit" class="auth-control cursor-pointer w-full inline-flex items-center justify-center rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: var(--ui-action)">Alterar senha</button>
                    </form>
                </div>

                {{-- Conta: leitura + porta. O saldo aparece aqui em UMA linha, não como número de
                     3xl com dois botões — quem gerencia dinheiro tem a aba "Assinatura e saldo" e o
                     chip da topbar. Repetir o painel financeiro inteiro numa tela de cadastro é o
                     mesmo excesso que foi tirado do rodapé da sidebar. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Conta</span>
                    </div>
                    <div class="px-4 py-4 space-y-3">
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="text-[12px] text-gray-500">Saldo disponível</span>
                            <strong class="text-xl font-bold text-gray-900 tabular-nums">@brl($saldoReais)</strong>
                        </div>
                        @if($trialAtivo)
                            <p class="text-[11px] text-gray-600 leading-relaxed rounded px-3 py-2" style="background-color: var(--ui-tint-action-bg)">
                                Trial ativo — @brl((($trialCreditosRestantes ?? 0))) em saldo promocional
                                @if($trialExpiraEm) · expira {{ $trialExpiraEm->format('d/m/Y') }} @endif
                            </p>
                        @endif
                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <a href="/app/saldo" data-link class="auth-control inline-flex items-center justify-center rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color: var(--ui-action)">Adicionar</a>
                            <a href="/app/planos" data-link class="auth-control inline-flex items-center justify-center rounded border border-gray-300 text-[12px] font-bold uppercase tracking-wide text-gray-700 hover:bg-gray-50">Ver planos</a>
                        </div>
                        {{-- Notificações e Privacidade não têm botão aqui: são ABAS desta mesma
                             tela, na faixa do topo. Repetir o destino a dois cliques de distância
                             um do outro é o que enchia o menu antigo. --}}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.getAttribute('content') : '';

    function showMsg(el, ok, text) {
        el.classList.remove('hidden');
        el.style.backgroundColor = ok ? 'var(--ui-tint-green-bg)' : 'var(--ui-tint-red-bg)';
        el.style.color = ok ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-red-text)';
        el.textContent = text;
    }

    function submitForm(form, url, method, msgEl, onOk) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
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
                    showMsg(msgEl, true, res.data.message || 'Salvo com sucesso.');
                    if (onOk) onOk();
                } else {
                    var first = res.data.errors ? Object.values(res.data.errors)[0][0] : (res.data.message || 'Erro ao salvar.');
                    showMsg(msgEl, false, first);
                }
            }).catch(function () {
                showMsg(msgEl, false, 'Falha de conexão.');
            });
        });
    }

    var formPerfil = document.getElementById('form-perfil');
    if (formPerfil) submitForm(formPerfil, '/app/perfil', 'PATCH', document.getElementById('msg-perfil'));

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
