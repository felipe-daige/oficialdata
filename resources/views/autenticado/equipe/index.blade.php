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

<div class="min-h-screen bg-gray-100 pb-24">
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

        {{-- Faixa de KPIs: as quatro perguntas que se faz ao abrir esta tela — cabe mais gente?
             quem está ativo? tem convite parado? e quanto dinheiro a equipe tem para gastar? --}}
        <div class="bg-white border border-gray-300 rounded overflow-hidden mb-5">
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Assentos</p>
                    <p class="text-lg font-bold text-gray-900 tabular-nums">{{ $seatsUsed }} <span class="text-gray-400 font-medium">/ {{ $seatsIncluded }}</span></p>
                    <div class="mt-1.5 h-1.5 rounded-full overflow-hidden" style="background-color:var(--ui-surface-strong)">
                        <div class="h-full" style="width:{{ min(100, $seatsIncluded > 0 ? ($seatsUsed / $seatsIncluded) * 100 : 100) }}%;background-color:{{ $available > 0 ? '#047857' : '#b45309' }}"></div>
                    </div>
                    <p class="text-[10px] text-gray-400 mt-1.5">{{ $available }} livre(s) · convite pendente ocupa assento</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Pessoas com acesso</p>
                    <p class="text-lg font-bold text-gray-900 tabular-nums">{{ $members->count() }}</p>
                    <p class="text-[11px] text-gray-500 mt-1.5">
                        {{ $members->where('papel', 'admin')->count() }} admin ·
                        {{ $members->where('papel', 'operador')->count() }} operador ·
                        {{ $members->where('papel', 'leitura')->count() }} leitura
                    </p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Convites pendentes</p>
                    <p class="text-lg font-bold text-gray-900 tabular-nums">{{ $invitations->count() }}</p>
                    <p class="text-[11px] text-gray-500 mt-1.5">
                        {{ $invitations->isEmpty() ? 'Ninguém esperando aceite' : 'Expiram em até 7 dias' }}
                    </p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Caixa da conta</p>
                    <p class="text-lg font-bold text-gray-900 tabular-nums">R$ {{ number_format($caixaDaConta, 2, ',', '.') }}</p>
                    <p class="text-[11px] text-gray-500 mt-1.5">
                        @if($repassado > 0)
                            R$ {{ number_format($repassado, 2, ',', '.') }} com teto por pessoa
                        @else
                            Sem teto por pessoa — todos gastam o caixa livre
                        @endif
                    </p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-5 items-start">
            <div class="lg:col-span-3 space-y-5">
                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Pessoas com acesso</h2>
                        <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">{{ $members->count() }}</span>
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
                                                       class="text-sm font-bold text-gray-900 hover:underline truncate">{{ $member->user->name }} {{ $member->user->sobrenome }}</a>
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                                          style="background-color:{{ $roleHex[$member->papel] ?? '#6b7280' }}">{{ $roleLabels[$member->papel] ?? $member->papel }}</span>
                                                    @if($member->user_id === $context->actor()->id)
                                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-gray-600 bg-gray-200">Você</span>
                                                    @endif
                                                </div>
                                                <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $member->user->email }}</p>
                                            </div>

                                            @if($canManageMember)
                                                <form method="POST" action="{{ route('app.equipe.membros.remover', $member->id) }}" class="shrink-0"
                                                      onsubmit="return confirm('Remover este acesso? Os dados da conta serão preservados.')">
                                                    @csrf @method('DELETE')
                                                    <button class="text-xs font-medium hover:underline" style="color:var(--ui-tint-red-text)">Remover</button>
                                                </form>
                                            @endif
                                        </div>

                                        {{-- Módulos como chips: a lista de checkbox só aparece quando alguém vai
                                             MEXER. Fechada, a pergunta é "o que essa pessoa alcança?", e seis
                                             caixinhas marcadas respondem isso pior que três chips. --}}
                                        <div class="flex items-center gap-1 flex-wrap mt-2">
                                            @forelse($modulosLiberados as $key => $label)
                                                <span class="px-2 py-0.5 rounded text-[10px] font-medium"
                                                      style="background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border:1px solid var(--ui-tint-action-border)">{{ \Illuminate\Support\Str::before($label, ',') }}</span>
                                            @empty
                                                <span class="px-2 py-0.5 rounded text-[10px] font-medium text-gray-500 bg-gray-100 border border-gray-200">Nenhum módulo liberado</span>
                                            @endforelse
                                        </div>

                                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mt-3 pt-3 border-t border-gray-100">
                                            <div>
                                                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Última atividade</p>
                                                <p class="text-xs text-gray-700 mt-0.5">
                                                    {{ $uso['ultima'] ? $uso['ultima']->locale('pt_BR')->diffForHumans() : 'Nunca apareceu' }}
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Gasto em {{ $janelaDias }}d</p>
                                                <p class="text-xs text-gray-700 mt-0.5 tabular-nums">R$ {{ number_format($uso['gasto'], 2, ',', '.') }}</p>
                                            </div>
                                            <div class="col-span-2 sm:col-span-1">
                                                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Teto de gasto</p>
                                                @if($cota === null)
                                                    <p class="text-xs text-gray-400 mt-0.5">Caixa da conta (dono)</p>
                                                @elseif($cota['teto'] === null)
                                                    <p class="text-xs text-gray-400 mt-0.5">Sem teto</p>
                                                @else
                                                    <p class="text-xs text-gray-700 mt-0.5 tabular-nums">
                                                        R$ {{ number_format($cota['disponivel'], 2, ',', '.') }}
                                                        <span class="text-gray-400">de {{ number_format($cota['teto'], 2, ',', '.') }}</span>
                                                    </p>
                                                    <div class="mt-1 h-1.5 rounded-full overflow-hidden" style="background-color:var(--ui-surface-strong)">
                                                        <div class="h-full" style="width:{{ $cota['percentual'] }}%;background-color:{{ $cota['esgotada'] ? '#b91c1c' : ($cota['percentual'] >= 80 ? '#b45309' : '#047857') }}"></div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-3 flex-wrap mt-3">
                                            <a href="{{ route('app.equipe.membro', $member->id) }}" data-link
                                               class="text-xs font-semibold hover:underline" style="color:var(--ui-action)">Ver trilha e acesso →</a>

                                            @if($canManageMember)
                                                <details class="w-full mt-1 border border-gray-200 rounded">
                                                    <summary class="px-3 py-2 text-xs font-medium text-gray-600 cursor-pointer">Editar papel e módulos</summary>
                                                    <form method="POST" action="{{ route('app.equipe.membros.atualizar', $member->id) }}" class="p-3 border-t border-gray-200 space-y-3" data-team-permissions-form>
                                                        @csrf @method('PATCH')
                                                        <select name="papel" class="w-full text-sm border border-gray-300 rounded px-3 py-2" data-team-role>
                                                            @foreach($roles as $value => $label)
                                                                <option value="{{ $value }}" @selected($member->papel === $value)>{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                        <p class="text-[11px] text-gray-500" data-team-role-help>Ao trocar o papel, os módulos recebem o preset correspondente.</p>
                                                        <div class="grid sm:grid-cols-2 gap-2" data-team-permissions>
                                                            @foreach($modules as $key => $label)
                                                                <label class="flex items-center gap-2 text-xs text-gray-700">
                                                                    <input type="hidden" name="permissoes[{{ $key }}]" value="0">
                                                                    <input type="checkbox" name="permissoes[{{ $key }}]" value="1" data-team-permission="{{ $key }}" @checked((bool) data_get($member->permissoes, $key)) @disabled($member->papel === 'admin')>
                                                                    {{ $label }}
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                        <button class="px-3 py-2 rounded text-xs font-bold text-white" style="background-color:var(--ui-action)">Salvar permissões</button>
                                                    </form>
                                                </details>

                                                @if($context->isOwner())
                                                    <details class="w-full border border-gray-200 rounded" data-cota-bloco>
                                                        <summary class="px-3 py-2 text-xs font-medium text-gray-600 cursor-pointer">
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
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Atividade recente</h2>
                        <a href="{{ route('app.equipe.atividade') }}" data-link data-no-active
                           class="text-[11px] font-semibold hover:underline" style="color:var(--ui-action)">Ver trilha completa →</a>
                    </div>
                    @include('autenticado.equipe._trilha', [
                        'eventos' => $trilhaRecente,
                        'mostrarPessoa' => true,
                        'vazio' => 'A equipe ainda não registrou atividade.',
                    ])
                </section>
            </div>

            <div class="lg:col-span-2 space-y-5">
                @if($assentoAddon['is_owner'])
                    <section class="bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                            <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Assentos extras</h2>
                        </div>
                        @if(!$assentoAddon['tem_assinatura'])
                            <div class="p-4 text-xs text-gray-500 leading-relaxed">
                                Assentos extras exigem um plano de assinatura ativo.
                                <a href="{{ route('app.planos') }}" data-link class="font-medium" style="color:var(--ui-action)">Ver planos →</a>
                            </div>
                        @else
                            <div class="p-4 space-y-3">
                                <p class="text-[11px] text-gray-400">R$ {{ number_format($assentoAddon['preco_mensal'], 2, ',', '.') }}/mês por assento, cobrado do saldo.</p>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-gray-600">Assentos extras contratados</span>
                                    <strong class="text-gray-900 tabular-nums">{{ $assentoAddon['extras'] }}</strong>
                                </div>
                                <div class="flex items-center gap-2">
                                    <label class="text-[11px] font-medium text-gray-500" for="assentos-alvo">Novo total de extras</label>
                                    <input type="number" min="0" max="99" id="assentos-alvo" value="{{ $assentoAddon['extras'] }}"
                                        class="w-20 text-sm border border-gray-300 rounded px-2 py-1.5 text-center"
                                        data-preco="{{ $assentoAddon['preco_mensal'] }}"
                                        data-fracao="{{ $assentoAddon['fracao'] }}"
                                        data-extras="{{ $assentoAddon['extras'] }}"
                                        data-saldo="{{ $assentoAddon['saldo'] }}">
                                </div>
                                <button type="button" onclick="abrirModalAssentos()"
                                    class="w-full px-3 py-2.5 rounded text-sm font-bold text-white" style="background-color:var(--ui-action)">Revisar cobrança</button>
                                <p class="text-[10px] text-gray-400 leading-relaxed">Reduzir remove capacidade no ato, sem reembolso da fração já paga. Renova mensalmente junto do plano.</p>
                            </div>
                        @endif
                    </section>
                @endif

                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Convidar pessoa</h2>
                        <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">{{ $available }} assento(s)</span>
                    </div>
                    <form method="POST" action="{{ route('app.equipe.convites.criar') }}" class="p-4 space-y-3" data-team-permissions-form>
                        @csrf
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">E-mail</label>
                            <input type="email" name="email" value="{{ old('email') }}" required class="w-full text-sm border border-gray-300 rounded px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400" placeholder="pessoa@empresa.com">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Papel</label>
                            <select name="papel" class="w-full text-sm border border-gray-300 rounded px-3 py-2" data-team-role>
                                @foreach($roles as $value => $label)<option value="{{ $value }}" @selected($inviteRole === $value)>{{ $label }}</option>@endforeach
                            </select>
                            <p class="text-[10px] text-gray-400 mt-1" data-team-role-help>O papel aplica um preset; você pode ajustar os módulos permitidos.</p>
                        </div>
                        <div class="space-y-2" data-team-permissions>
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Módulos liberados</p>
                            @foreach($modules as $key => $label)
                                <label class="flex items-center gap-2 text-xs text-gray-700">
                                    <input type="hidden" name="permissoes[{{ $key }}]" value="0">
                                    <input type="checkbox" name="permissoes[{{ $key }}]" value="1" data-team-permission="{{ $key }}" @checked((bool) data_get($invitePermissions, $key)) @disabled($inviteRole === 'admin')>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <button @disabled($available < 1) class="w-full px-3 py-2.5 rounded text-sm font-bold text-white disabled:opacity-50" style="background-color:var(--ui-action)">Enviar convite</button>
                    </form>
                </section>

                @if($invitations->isNotEmpty())
                    <section class="bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                            <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Convites pendentes</h2>
                        </div>
                        <div class="divide-y divide-gray-200">
                            @foreach($invitations as $invite)
                                <div class="p-3 flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium text-gray-800 truncate">{{ $invite->email }}</p>
                                        <p class="text-[10px] text-gray-400">
                                            {{ $roleLabels[$invite->papel] ?? $invite->papel }} · expira {{ $invite->expira_em->locale('pt_BR')->diffForHumans() }}
                                        </p>
                                    </div>
                                    <form method="POST" action="{{ route('app.equipe.convites.revogar', $invite->id) }}">
                                        @csrf @method('DELETE')
                                        <button class="text-[11px] font-medium hover:underline" style="color:var(--ui-tint-red-text)">Revogar</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Como funciona</h2>
                    </div>
                    <dl class="p-4 space-y-2.5 text-[11px] text-gray-500 leading-relaxed">
                        <div><dt class="font-semibold text-gray-700">Caixa único</dt><dd>Assinatura e saldo pertencem ao dono. Todo mundo gasta o mesmo caixa — o teto por pessoa limita quanto, não de onde.</dd></div>
                        <div><dt class="font-semibold text-gray-700">Trilha completa</dt><dd>Página aberta, arquivo baixado, alteração, consumo e tentativa barrada ficam registrados por pessoa.</dd></div>
                        <div><dt class="font-semibold text-gray-700">Nada de senha compartilhada</dt><dd>Cada convite cria um login próprio, com papel e módulos separados.</dd></div>
                    </dl>
                </section>
            </div>
        </div>
    </div>
</div>

@if($assentoAddon['is_owner'] && $assentoAddon['tem_assinatura'])
    <x-modal-painel id="modal-assentos" titulo="Confirmar contratação" largura="28rem" :fundo="false"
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
            <p id="modal-assentos-explica" class="text-[11px] text-gray-400 leading-relaxed"></p>
            <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                <span class="text-gray-600">A partir do próximo ciclo</span>
                <strong id="modal-assentos-mensal" class="text-gray-900"></strong>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-gray-600">Seu saldo</span>
                <strong id="modal-assentos-saldo" class="text-gray-900"></strong>
            </div>
            <p id="modal-assentos-erro" class="hidden text-[11px] leading-relaxed rounded px-2 py-1.5" style="color:var(--ui-tint-red-text);background-color:var(--ui-tint-red-bg)"></p>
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
