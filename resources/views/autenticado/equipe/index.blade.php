@php
    $roleLabels = array_merge(['owner' => 'Dono'], $roles);
    $roleHex = ['owner' => '#0b1f3a', 'admin' => '#1e4679', 'operador' => '#0f766e', 'leitura' => '#6b7280'];
    $available = max(0, $seatsIncluded - $seatsUsed);
    $inviteRole = old('papel', 'operador');
    if (!array_key_exists($inviteRole, $roles)) {
        $inviteRole = 'operador';
    }
    $invitePermissions = old('permissoes', $rolePresets[$inviteRole] ?? []);
    $repassado = collect($usoPorMembro)->sum(fn ($u) => $u['cota']['teto'] ?? 0);
@endphp

<style>
.team-page{color:var(--ui-text);background:var(--ui-canvas);font-family:var(--font-sans)}
.team-header{display:flex;align-items:center;justify-content:space-between;gap:24px;margin:28px 0 24px}
.team-header h2{font-size:24px;line-height:1.3;font-weight:600;margin:0 0 8px}
.team-header p{font-size:14px;color:var(--ui-text-muted);margin:0;line-height:1.6}
.team-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.team-link{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:10px 14px;border:1px solid var(--ui-border);border-radius:8px;background:var(--ui-surface);color:var(--ui-text);font-size:14px;line-height:1.4;font-weight:600;text-decoration:none;transition:background-color .15s,border-color .15s}
.team-link:hover{background:var(--ui-surface-muted);border-color:var(--ui-action)}
.team-link svg{width:18px;height:18px;flex-shrink:0;color:var(--ui-action)}
.team-primary{border:0;border-radius:8px;padding:12px 18px;min-height:44px;background:var(--ui-action-solido);color:white;font-size:16px;font-weight:600;cursor:pointer}
.team-layout{display:grid;grid-template-columns:minmax(0,1fr);gap:20px}
.team-page section,.team-panel{background:var(--ui-surface);border:1px solid var(--ui-border);border-radius:12px;overflow:hidden}
.team-page section>div:first-child{background:var(--ui-surface);padding:18px 24px;border-color:var(--ui-border)}
.team-page section .divide-y>div{padding:20px 24px}
.team-page .text-gray-900,.team-page .text-gray-700{color:var(--ui-text)}
.team-page .text-gray-600,.team-page .text-gray-500{color:var(--ui-text-muted)}
.team-page .border-gray-200,.team-page .border-gray-100,.team-page .divide-y>div{border-color:var(--ui-border)}
.team-page input:not([type=checkbox]):not([type=hidden]),.team-page select{background:var(--ui-surface);color:var(--ui-text);border-color:var(--ui-border);min-height:44px;font-size:16px}
.team-member-details{margin-top:12px}
.team-member-details>summary{color:var(--ui-action);font-size:14px;font-weight:500;cursor:pointer;padding:6px 0;min-height:32px}
.team-member-body{padding-top:12px;display:flow-root}
.team-member-body>form{float:right;margin-bottom:12px}
.team-member-body details{background:var(--ui-surface)}
.team-panel>summary{padding:18px 24px;cursor:pointer;font-size:16px;font-weight:500;color:var(--ui-text)}
.team-panel>summary span{font-size:14px;font-weight:400;color:var(--ui-text-muted);margin-left:12px}
.team-panel>form,.team-panel>div{border-top:1px solid var(--ui-border);padding:24px}
.team-invite-permissions>summary{font-size:14px;color:var(--ui-action);cursor:pointer;padding:8px 0}
.team-page summary:focus-visible,.team-page a:focus-visible,.team-page button:focus-visible{outline:2px solid var(--ui-action);outline-offset:4px}
@media(min-width:1024px){.team-layout>div:last-child{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;align-items:start}.team-layout>div:last-child>*{margin:0}}
@media(max-width:640px){.team-header{align-items:flex-start;flex-direction:column;gap:16px;margin:20px 0}.team-actions{gap:10px;width:100%}.team-link{flex:1 1 auto}.team-primary{width:100%}.team-page section .divide-y>div{padding:18px 16px}.team-panel>summary{padding:18px 16px}.team-panel>summary span{display:block;margin:8px 0 0 18px}.team-page section>div:first-child{padding:18px 16px}.team-panel>form,.team-panel>div{padding:16px}}
</style>

<div class="team-page min-h-screen pb-24">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-5 sm:py-8">
        <x-abas-pagina class="mb-5" familia="conta" atual="equipe"
            :descricao="'Cada pessoa usa um login próprio e trabalha nos dados compartilhados de '.$account->nome.'.'" />

        @if(session('status'))
            <div class="mb-4 bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">
                <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <header class="team-header">
            <div><h2>Equipe e acessos</h2><p>{{ $members->count() }} pessoa(s) · {{ $invitations->count() }} convite(s) pendente(s) · {{ $available }} assento(s) livre(s)</p></div>
            <div class="team-actions">
                @if($context->permits('tarefas'))
                    <a href="/app/mensagens?abrir=1" data-link data-no-active class="team-link">Mensagens da equipe</a>
                    <a href="/app/tarefas" data-link data-no-active class="team-link">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 10h8M8 14h5M7 20l-4 1V5a2 2 0 012-2h14a2 2 0 012 2v12a2 2 0 01-2 2H9l-2 1z"/></svg>
                        <span>Tarefas e conversas</span>
                    </a>
                @endif
                <a href="{{ route('app.equipe.atividade') }}" data-link data-no-active class="team-link">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12a9 9 0 109-9 9 9 0 00-6.4 2.6L3 8m0-5v5h5m4-1v5l3 2"/></svg>
                    <span>Atividade</span>
                </a>
                <button type="button" class="team-primary" onclick="document.getElementById('team-invite').open = true; document.getElementById('team-invite').scrollIntoView({behavior:'smooth',block:'center'}); document.getElementById('team-invite-email').focus();">Convidar pessoa</button>
            </div>
        </header>

        <div class="team-layout">
            <div class="space-y-5">
                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-base font-semibold text-gray-900">Pessoas e convites</h2>
                        <span class="text-sm font-semibold text-gray-500 px-2 py-0.5 rounded" style="background-color:var(--ui-surface-strong)">{{ $members->count() + $invitations->count() }}</span>
                    </div>
                    <div class="divide-y divide-gray-200">
                        @foreach($members as $member)
                            @php
                                $uso = $usoPorMembro[$member->id] ?? ['ultima' => null, 'eventos' => 0, 'gasto' => 0.0, 'cota' => null];
                                $cota = $uso['cota'];
                                $canManageMember = !$member->isOwner()
                                    && $member->user_id !== $context->actor()->id
                                    && ($context->isOwner() || $member->papel !== 'admin');
                                $modulosLiberados = collect($modules)->filter(fn ($label, $key) => $member->permits($key));
                            @endphp
                            <div class="p-4">
                                <div class="flex items-start gap-3">
                                    <x-avatar-usuario :user="$member->user" tamanho="md" class="shrink-0 mt-0.5" />

                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <a href="{{ route('app.equipe.membro', $member->id) }}" data-link
                                                       class="text-base font-semibold text-gray-900 hover:underline break-words">{{ $member->user->name }} {{ $member->user->sobrenome }}</a>
                                                    <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                                                          style="background-color:{{ $roleHex[$member->papel] ?? '#6b7280' }}">{{ $roleLabels[$member->papel] ?? $member->papel }}</span>
                                                    @if($member->user_id === $context->actor()->id)
                                                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-gray-600" style="background-color:var(--ui-surface-strong)">Você</span>
                                                    @endif
                                                </div>
                                                <p class="text-sm text-gray-500 mt-0.5 truncate">{{ $member->user->email }}</p>
                                            </div>

                                        </div>

                                        @if($context->permits('tarefas') && $member->permits('tarefas') && $member->user_id !== $context->actor()->id && !$member->user->bloqueado_em && !$member->user->anonimizado_em)
                                            <a href="/app/mensagens?pessoa={{ $member->user_id }}&abrir=1" data-link data-no-active class="team-link">Conversar</a>
                                        @endif

                                        <details class="team-member-details">
                                            <summary>Ver acesso e opções</summary>
                                            <div class="team-member-body">
                                            @if($canManageMember)
                                                <form method="POST" action="{{ route('app.equipe.membros.remover', $member->id) }}" class="shrink-0"
                                                      data-confirmar-acao="Remover Acesso" data-confirmar="Remover este acesso? Os dados da conta serão preservados.">
                                                    @csrf @method('DELETE')
                                                    <button class="text-sm font-medium hover:underline" style="color:var(--ui-tint-red-text)">Remover</button>
                                                </form>
                                            @endif
                                        {{-- Módulos como chips: a lista de checkbox só aparece quando alguém vai
                                             MEXER. Fechada, a pergunta é "o que essa pessoa alcança?", e seis
                                             caixinhas marcadas respondem isso pior que três chips. --}}
                                        <div class="flex items-center gap-1 flex-wrap mt-2">
                                            @forelse($modulosLiberados as $key => $label)
                                                <span class="px-2 py-0.5 rounded text-sm font-medium"
                                                      style="background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border:1px solid var(--ui-tint-action-border)">{{ \Illuminate\Support\Str::before($label, ',') }}</span>
                                            @empty
                                                <span class="px-2 py-0.5 rounded text-sm font-medium text-gray-500 bg-gray-100 border border-gray-200">Nenhum módulo liberado</span>
                                            @endforelse
                                        </div>

                                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mt-3 pt-3 border-t border-gray-100">
                                            <div>
                                                <p class="text-sm font-semibold text-gray-600">Última atividade</p>
                                                <p class="text-sm text-gray-700 mt-0.5">
                                                    {{ $uso['ultima'] ? $uso['ultima']->locale('pt_BR')->diffForHumans() : 'Nunca apareceu' }}
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm font-semibold text-gray-600">Gasto em {{ $janelaDias }}d</p>
                                                <p class="text-sm text-gray-700 mt-0.5 tabular-nums">R$ {{ number_format($uso['gasto'], 2, ',', '.') }}</p>
                                            </div>
                                            <div class="col-span-2 sm:col-span-1">
                                                <p class="text-sm font-semibold text-gray-600">Teto de gasto</p>
                                                @if($cota === null)
                                                    <p class="text-sm text-gray-500 mt-0.5">Caixa da conta (dono)</p>
                                                @elseif($cota['teto'] === null)
                                                    <p class="text-sm text-gray-500 mt-0.5">Sem teto</p>
                                                @else
                                                    <p class="text-sm text-gray-700 mt-0.5 tabular-nums">
                                                        R$ {{ number_format($cota['disponivel'], 2, ',', '.') }}
                                                        <span class="text-gray-500">de {{ number_format($cota['teto'], 2, ',', '.') }}</span>
                                                    </p>
                                                    <div class="mt-1 h-1.5 rounded-full overflow-hidden" style="background-color:var(--ui-surface-strong)">
                                                        <div class="h-full" style="width:{{ $cota['percentual'] }}%;background-color:{{ $cota['esgotada'] ? '#b91c1c' : ($cota['percentual'] >= 80 ? '#b45309' : '#047857') }}"></div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-3 flex-wrap mt-3">
                                            <a href="{{ route('app.equipe.membro', $member->id) }}" data-link
                                               class="text-sm font-semibold hover:underline" style="color:var(--ui-action)">Ver trilha e acesso →</a>

                                            @if($canManageMember)
                                                <details class="w-full mt-1 border border-gray-200 rounded">
                                                    <summary class="px-3 py-2 text-sm font-medium text-gray-600 cursor-pointer">Editar papel e módulos</summary>
                                                    <form method="POST" action="{{ route('app.equipe.membros.atualizar', $member->id) }}" class="p-3 border-t border-gray-200 space-y-3" data-team-permissions-form>
                                                        @csrf @method('PATCH')
                                                        <select name="papel" class="w-full text-sm border border-gray-300 rounded px-3 py-2" data-team-role>
                                                            @foreach($roles as $value => $label)
                                                                <option value="{{ $value }}" @selected($member->papel === $value)>{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                        <p class="text-sm text-gray-500" data-team-role-help>Ao trocar o papel, os módulos recebem o preset correspondente.</p>
                                                        <div class="grid sm:grid-cols-2 gap-2" data-team-permissions>
                                                            @foreach($modules as $key => $label)
                                                                <label class="flex items-center gap-2 text-sm text-gray-700">
                                                                    <input type="hidden" name="permissoes[{{ $key }}]" value="0">
                                                                    <input type="checkbox" name="permissoes[{{ $key }}]" value="1" data-team-permission="{{ $key }}" @checked((bool) data_get($member->permissoes, $key)) @disabled($member->papel === 'admin')>
                                                                    {{ $label }}
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                        <button class="px-3 py-2 rounded text-sm font-bold text-white" style="background-color:var(--ui-action)">Salvar permissões</button>
                                                    </form>
                                                </details>

                                                @if($context->isOwner())
                                                    <details class="w-full border border-gray-200 rounded" data-cota-bloco>
                                                        <summary class="px-3 py-2 text-sm font-medium text-gray-600 cursor-pointer">
                                                            Teto de gasto · {{ $cota && $cota['teto'] !== null ? 'R$ '.number_format($cota['teto'], 2, ',', '.') : 'sem teto' }}
                                                        </summary>
                                                        <div class="p-3 border-t border-gray-200">
                                                            @include('autenticado.equipe._cota-form', ['membership' => $member, 'cota' => $cota, 'caixaDaConta' => $caixaDaConta])
                                                        </div>
                                                    </details>
                                                @endif
                                            @endif
                                        </div>
                                            </div>
                                        </details>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                            @foreach($invitations as $invite)
                                <div data-team-pending-invitation class="p-4 flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap"><p class="text-sm font-bold text-gray-900 break-all">{{ $invite->email }}</p><span class="px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#b45309">Pendente</span></div>
                                        <p class="text-sm text-gray-500">
                                            Aguardando aceite · {{ $roleLabels[$invite->papel] ?? $invite->papel }} · expira {{ $invite->expira_em->locale('pt_BR')->diffForHumans() }}
                                        </p>
                                        <div class="flex items-center gap-1 flex-wrap mt-2">
                                            @foreach($modules as $key => $label)
                                                @if((bool) data_get($invite->permissoes, $key))
                                                    <span class="px-2 py-0.5 rounded text-sm font-medium" style="background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border:1px solid var(--ui-tint-action-border)">{{ \Illuminate\Support\Str::before($label, ',') }}</span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                    <form method="POST" action="{{ route('app.equipe.convites.revogar', $invite->id) }}">
                                        @csrf @method('DELETE')
                                        <button class="text-sm font-medium hover:underline" style="color:var(--ui-tint-red-text)">Revogar</button>
                                    </form>
                                </div>
                            @endforeach
                    </div>
                </section>

            </div>

            <div class="space-y-5">
                @if($assentoAddon['is_owner'])
                    <details class="team-panel">
                        <summary>Capacidade e assentos extras <span>{{ $seatsUsed }} / {{ $seatsIncluded }} ocupados</span></summary>
                        @if(!$assentoAddon['tem_assinatura'])
                            <div class="p-4 text-sm text-gray-500 leading-relaxed">
                                Assentos extras exigem um plano de assinatura ativo.
                                <a href="{{ route('app.planos') }}" data-link class="font-medium" style="color:var(--ui-action)">Ver planos →</a>
                            </div>
                        @else
                            <div class="p-4 space-y-3">
                                <p class="text-sm text-gray-500">R$ {{ number_format($assentoAddon['preco_mensal'], 2, ',', '.') }}/mês por assento, cobrado do saldo.</p>
                                <div class="flex items-center justify-between text-sm">
                                    <span class="text-gray-600">Assentos extras contratados</span>
                                    <strong class="text-gray-900 tabular-nums">{{ $assentoAddon['extras'] }}</strong>
                                </div>
                                <div class="flex items-center gap-2">
                                    <label class="text-sm font-medium text-gray-500" for="assentos-alvo">Novo total de extras</label>
                                    <input type="number" min="0" max="99" id="assentos-alvo" value="{{ $assentoAddon['extras'] }}"
                                        class="w-20 text-sm border border-gray-300 rounded px-2 py-1.5 text-center"
                                        data-preco="{{ $assentoAddon['preco_mensal'] }}"
                                        data-fracao="{{ $assentoAddon['fracao'] }}"
                                        data-extras="{{ $assentoAddon['extras'] }}"
                                        data-saldo="{{ $assentoAddon['saldo'] }}">
                                </div>
                                <button type="button" onclick="abrirModalAssentos()"
                                    class="w-full px-3 py-2.5 rounded text-sm font-bold text-white" style="background-color:var(--ui-action)">Revisar cobrança</button>
                                <p class="text-sm text-gray-500 leading-relaxed">Reduzir remove capacidade no ato, sem reembolso da fração já paga. Renova mensalmente junto do plano.</p>
                            </div>
                        @endif
                    </details>
                @endif

                <details id="team-invite" class="team-panel" @if(request()->boolean('convidar') || $errors->any() || old('email')) open @endif>
                    <summary>Convidar pessoa <span>{{ $available }} assento(s) livre(s)</span></summary>
                    <form method="POST" action="{{ route('app.equipe.convites.criar') }}" class="p-4 space-y-3" data-team-permissions-form>
                        @csrf
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">E-mail</label>
                            <input type="email" id="team-invite-email" name="email" value="{{ old('email') }}" required @if(request()->boolean('convidar')) autofocus @endif class="w-full text-sm border border-gray-300 rounded px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400" placeholder="pessoa@empresa.com">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Papel</label>
                            <select name="papel" class="w-full text-sm border border-gray-300 rounded px-3 py-2" data-team-role>
                                @foreach($roles as $value => $label)<option value="{{ $value }}" @selected($inviteRole === $value)>{{ $label }}</option>@endforeach
                            </select>
                            <p class="text-sm text-gray-500 mt-1" data-team-role-help>O papel aplica um preset; você pode ajustar os módulos permitidos.</p>
                        </div>
                        <details class="team-invite-permissions"><summary>Personalizar módulos liberados</summary><div class="space-y-2 mt-3" data-team-permissions>
                            <p class="text-sm font-semibold text-gray-600">Módulos liberados</p>
                            @foreach($modules as $key => $label)
                                <label class="flex items-center gap-2 text-sm text-gray-700">
                                    <input type="hidden" name="permissoes[{{ $key }}]" value="0">
                                    <input type="checkbox" name="permissoes[{{ $key }}]" value="1" data-team-permission="{{ $key }}" @checked((bool) data_get($invitePermissions, $key)) @disabled($inviteRole === 'admin')>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        </details>
                        <button @disabled($available < 1) class="w-full px-3 py-2.5 rounded text-sm font-bold text-white disabled:opacity-50" style="background-color:var(--ui-action)">Enviar convite</button>
                    </form>
                </details>


            </div>
        </div>
    </div>
</div>

@if($assentoAddon['is_owner'] && $assentoAddon['tem_assinatura'])
    <x-modal-painel id="modal-assentos" titulo="Confirmar contratação" tamanho="pequena"
                    fechar="fecharModalAssentos()">
        <div class="space-y-3 text-sm">
            <div class="flex items-center justify-between">
                <span class="text-gray-600">Assentos extras</span>
                <strong id="modal-assentos-qtd" class="text-gray-900"></strong>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-gray-600">Cobrança de hoje (pró-rata)</span>
                <strong id="modal-assentos-hoje" class="text-gray-900"></strong>
            </div>
            <p id="modal-assentos-explica" class="text-sm text-gray-500 leading-relaxed"></p>
            <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                <span class="text-gray-600">A partir do próximo ciclo</span>
                <strong id="modal-assentos-mensal" class="text-gray-900"></strong>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-gray-600">Seu saldo</span>
                <strong id="modal-assentos-saldo" class="text-gray-900"></strong>
            </div>
            <p id="modal-assentos-erro" class="hidden text-sm leading-relaxed rounded px-2 py-1.5" style="color:var(--ui-tint-red-text);background-color:var(--ui-tint-red-bg)"></p>
        </div>

        <x-slot:rodape>
            {{-- O formulário vive no rodapé porque é só o `submit` — e o botão de recarga aparece
                 no lugar do confirmar quando falta saldo (quem troca é o JS). --}}
            <form id="modal-assentos-form" method="POST" action="{{ route('app.equipe.assentos') }}" class="flex items-center gap-2">
                @csrf
                <input type="hidden" name="assentos_extras" id="modal-assentos-input">
                <x-botao-modal variante="saida" onclick="fecharModalAssentos()">Cancelar</x-botao-modal>
                <x-botao-modal :href="route('app.saldo')" id="modal-assentos-recarga"
                               style="background-color:#b45309; display:none">Adicionar saldo</x-botao-modal>
                <x-botao-modal tipo="submit" id="modal-assentos-confirmar">Confirmar</x-botao-modal>
            </form>
        </x-slot:rodape>
    </x-modal-painel>

    <script>
        function brl(v) { return 'R$ ' + v.toFixed(2).replace('.', ','); }
        function abrirModalAssentos() {
            var el = document.getElementById('assentos-alvo');
            var alvo = Math.max(0, parseInt(el.value || '0', 10));
            var atual = parseInt(el.dataset.extras, 10);
            var preco = parseFloat(el.dataset.preco);
            var fracao = parseFloat(el.dataset.fracao);
            var saldo = parseFloat(el.dataset.saldo);
            var delta = alvo - atual;

            document.getElementById('modal-assentos-qtd').textContent = atual + ' → ' + alvo;
            document.getElementById('modal-assentos-mensal').textContent = brl(alvo * preco) + '/mês';
            document.getElementById('modal-assentos-saldo').textContent = brl(saldo);
            document.getElementById('modal-assentos-input').value = alvo;

            var hoje = document.getElementById('modal-assentos-hoje');
            var explica = document.getElementById('modal-assentos-explica');
            var erro = document.getElementById('modal-assentos-erro');
            var recarga = document.getElementById('modal-assentos-recarga');
            var confirmar = document.getElementById('modal-assentos-confirmar');
            function mostrar(el, on) { el.style.display = on ? '' : 'none'; }
            // ⚠️ Botão do rodapé esconde por `style.display`, não pela classe `hidden`: o
            // `x-botao-modal` declara `inline-flex`, e no CSS buildado o `.inline-flex` vem DEPOIS
            // do `.hidden` — a classe sozinha não escondia nada.
            erro.classList.add('hidden'); mostrar(recarga, false); mostrar(confirmar, true);

            if (delta > 0) {
                var cobranca = Math.round(delta * preco * fracao * 100) / 100;
                hoje.textContent = brl(cobranca);
                explica.textContent = 'Proporcional aos dias restantes até a próxima renovação. As renovações seguintes cobram o valor mensal cheio.';
                if (cobranca > saldo) {
                    erro.textContent = 'Saldo insuficiente para esta contratação. Adicione saldo e tente de novo.';
                    erro.classList.remove('hidden');
                    mostrar(recarga, true);
                    mostrar(confirmar, false);
                }
            } else if (delta < 0) {
                hoje.textContent = brl(0);
                explica.textContent = 'Redução aplicada no ato. Sem reembolso da fração já paga; o novo valor mensal vale a partir do próximo ciclo.';
            } else {
                hoje.textContent = brl(0);
                explica.textContent = 'Nenhuma mudança.';
                mostrar(confirmar, false);
            }

            window.modalPainel('modal-assentos', true);
        }
        function fecharModalAssentos() {
            window.modalPainel('modal-assentos', false);
        }
    </script>
@endif

<script type="application/json" id="team-role-presets">@json($rolePresets)</script>
<script src="{{ asset('js/equipe.js') }}?v={{ is_file(public_path('js/equipe.js')) ? filemtime(public_path('js/equipe.js')) : 1 }}"></script>
