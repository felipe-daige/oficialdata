@php
    $roleLabels = array_merge(['owner' => 'Dono'], $roles);
    $roleHex = ['owner' => '#0b1f3a', 'admin' => '#1e4679', 'operador' => '#0f766e', 'leitura' => '#6b7280'];
    $janelaLabel = [1 => 'hoje', 7 => 'nos últimos 7 dias', 30 => 'nos últimos 30 dias', 90 => 'nos últimos 90 dias'][$filtros['janela']] ?? '';
    $usuario = $membership->user;
@endphp

<div class="min-h-screen bg-gray-100 pb-24">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-5 sm:py-8">
        <a href="{{ route('app.equipe.index') }}" data-link class="inline-flex items-center gap-1 text-xs font-semibold mb-3 hover:underline" style="color:var(--ui-action)">← Equipe e acessos</a>

        @if(session('status'))
            <div class="mb-4 bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 bg-white border border-gray-300 border-l-4 rounded p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">
                <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- Hero da pessoa: identidade + as três respostas que se procura numa ficha de equipe
             (papel, quanto gastou, quanto ainda pode gastar). --}}
        <section class="bg-white border border-gray-300 rounded overflow-hidden mb-5">
            <div class="p-5 flex items-start gap-4 flex-wrap">
                <x-avatar-usuario :user="$usuario" tamanho="lg" class="shrink-0" />
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-lg sm:text-xl font-bold text-gray-900">{{ $usuario->name }} {{ $usuario->sobrenome }}</h1>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color:{{ $roleHex[$membership->papel] ?? '#6b7280' }}">{{ $roleLabels[$membership->papel] ?? $membership->papel }}</span>
                        @if($membership->isReadOnly())
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-gray-600 bg-gray-200">Somente leitura</span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 mt-1">{{ $usuario->email }}</p>
                    <p class="text-[11px] text-gray-400 mt-0.5">
                        {{ $membership->entrou_em ? 'Entrou em '.$membership->entrou_em->format('d/m/Y') : 'Data de entrada não registrada' }}
                        @if($membership->inviter) · convidado por {{ $membership->inviter->name }} @endif
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200 border-t border-gray-200">
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Registros</p>
                    <p class="text-lg font-bold text-gray-900 tabular-nums">{{ $eventos->total() }}</p>
                    <p class="text-[11px] text-gray-500 mt-0.5">{{ $janelaLabel }}</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Consumo de saldo</p>
                    <p class="text-lg font-bold text-gray-900 tabular-nums">R$ {{ number_format($gastoJanela, 2, ',', '.') }}</p>
                    <p class="text-[11px] text-gray-500 mt-0.5">{{ $janelaLabel }}</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tentativas barradas</p>
                    <p class="text-lg font-bold tabular-nums" style="color:{{ $negados > 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">{{ $negados }}</p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Papel sem o módulo pedido</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Teto de gasto</p>
                    @if($membership->isOwner())
                        <p class="text-lg font-bold text-gray-900">Caixa</p>
                        <p class="text-[11px] text-gray-500 mt-0.5">O dono não tem teto</p>
                    @elseif($cota['teto'] === null)
                        <p class="text-lg font-bold text-gray-900">Sem teto</p>
                        <p class="text-[11px] text-gray-500 mt-0.5">Gasta o caixa livre da conta</p>
                    @else
                        <p class="text-lg font-bold tabular-nums" style="color:{{ $cota['esgotada'] ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">R$ {{ number_format($cota['disponivel'], 2, ',', '.') }}</p>
                        <div class="mt-1.5 h-1.5 rounded-full overflow-hidden" style="background-color:var(--ui-surface-strong)">
                            <div class="h-full" style="width:{{ $cota['percentual'] }}%;background-color:{{ $cota['esgotada'] ? '#b91c1c' : ($cota['percentual'] >= 80 ? '#b45309' : '#047857') }}"></div>
                        </div>
                        <p class="text-[11px] text-gray-500 mt-1">Consumiu R$ {{ number_format($cota['consumido'], 2, ',', '.') }} de R$ {{ number_format($cota['teto'], 2, ',', '.') }}</p>
                    @endif
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-start">
            <div class="lg:col-span-1 space-y-5">
                @include('autenticado.equipe._filtros-trilha', [
                    'acao' => route('app.equipe.membro', $membership->id),
                    'filtros' => $filtros,
                    'resumoGrupos' => $resumoGrupos,
                    'membros' => null,
                ])

                @if($context->isOwner() && ! $membership->isOwner())
                    <section class="bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                            <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Teto de gasto</h2>
                        </div>
                        <div class="p-4">
                            @include('autenticado.equipe._cota-form', ['membership' => $membership, 'cota' => $cota, 'caixaDaConta' => $caixaDaConta])
                        </div>
                        <div class="px-4 py-3 border-t border-gray-200 bg-gray-50">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-gray-500">Caixa da conta</span>
                                <strong class="text-gray-700 tabular-nums">R$ {{ number_format($caixaDaConta, 2, ',', '.') }}</strong>
                            </div>
                        </div>
                    </section>
                @endif

                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Módulos liberados</h2>
                    </div>
                    @if($podeGerenciar)
                        <form method="POST" action="{{ route('app.equipe.membros.atualizar', $membership->id) }}" class="p-4 space-y-3" data-team-permissions-form>
                            @csrf @method('PATCH')
                            <select name="papel" class="w-full text-sm border border-gray-300 rounded px-3 py-2" data-team-role>
                                @foreach($roles as $value => $label)
                                    <option value="{{ $value }}" @selected($membership->papel === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-gray-500" data-team-role-help>Ao trocar o papel, os módulos recebem o preset correspondente.</p>
                            <div class="space-y-2" data-team-permissions>
                                @foreach($modules as $key => $label)
                                    <label class="flex items-center gap-2 text-xs text-gray-700">
                                        <input type="hidden" name="permissoes[{{ $key }}]" value="0">
                                        <input type="checkbox" name="permissoes[{{ $key }}]" value="1" data-team-permission="{{ $key }}" @checked((bool) data_get($membership->permissoes, $key)) @disabled($membership->papel === 'admin')>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            <button class="w-full px-3 py-2.5 rounded text-sm font-bold text-white" style="background-color:var(--ui-action)">Salvar permissões</button>
                        </form>
                    @else
                        <ul class="p-4 space-y-1.5">
                            @foreach($modules as $key => $label)
                                <li class="flex items-center gap-2 text-xs {{ $membership->permits($key) ? 'text-gray-700' : 'text-gray-300 line-through' }}">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color:{{ $membership->permits($key) ? '#047857' : 'var(--ui-surface-strong)' }}"></span>
                                    {{ $label }}
                                </li>
                            @endforeach
                        </ul>
                        <p class="px-4 pb-4 text-[11px] text-gray-400">
                            {{ $membership->isOwner() ? 'O dono alcança tudo por definição.' : 'Seu papel não permite alterar este acesso.' }}
                        </p>
                    @endif
                </section>
            </div>

            <div class="lg:col-span-3">
                <section class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Trilha de {{ $usuario->name }}</h2>
                        <div class="flex items-center gap-2">
                            @include('autenticado.equipe._exportar-trilha', [
                                'filtros' => $filtros,
                                'context' => $context,
                                'membroUserId' => $membership->user_id,
                                'overlay' => 'download-overlay-trilha',
                            ])
                            <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded tabular-nums">{{ $eventos->total() }}</span>
                        </div>
                    </div>

                    @include('autenticado.equipe._trilha', [
                        'eventos' => $eventos,
                        'mostrarPessoa' => false,
                        'vazio' => $usuario->name.' não registrou atividade '.$janelaLabel.'.',
                    ])

                    @if($eventos->hasPages())
                        <div class="border-t border-gray-300 px-4 py-3">{{ $eventos->onEachSide(1)->links() }}</div>
                    @endif
                </section>
            </div>
        </div>
    </div>
</div>

<x-download-overlay id="download-overlay-trilha" texto="Gerando arquivo…" />

<script type="application/json" id="team-role-presets">@json($rolePresets)</script>
<script src="{{ asset('js/equipe.js') }}?v={{ is_file(public_path('js/equipe.js')) ? filemtime(public_path('js/equipe.js')) : 1 }}"></script>
