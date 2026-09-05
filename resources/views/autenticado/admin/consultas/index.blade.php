@php
    use App\Support\Dinheiro;
    use App\Support\Documento;

    // Tom pelo DESFECHO, não pela família do código: sucesso verde, recusa da origem sobre o alvo
    // âmbar (não é defeito nosso), falha nossa/transitória vermelha.
    $_tom = function (?string $status): array {
        return match ($status) {
            'sucesso' => ['#047857', '#ecfdf5'],
            'nao_encontrado', 'indeterminado' => ['#1d4ed8', '#eff6ff'],
            'erro_participante' => ['#b45309', '#fffbeb'],
            'retry' => ['#b45309', '#fffbeb'],
            'fatal' => ['#dc2626', '#fef2f2'],
            default => ['#6b7280', '#f9fafb'],
        };
    };
    $_rotulo = [
        'sucesso' => 'sucesso',
        'nao_encontrado' => 'nada consta',
        'indeterminado' => 'indeterminado',
        'erro_participante' => 'recusa da origem',
        'retry' => 'falha temporária',
        'fatal' => 'falha permanente',
    ];
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Trilha de consultas</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Uma linha por fonte consultada, de todos os usuários, com o código que o provedor
                devolveu. Leitura apenas — nada aqui reexecuta ou cobra consulta.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'trilha-consultas'])

        @if(filled($filtros['lote'] ?? null))
            <div class="mb-3 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-mono" style="color:var(--ui-tint-action-text);background-color:var(--ui-tint-action-bg)">lote #{{ $filtros['lote'] }}</span>
                <a href="{{ route('app.admin.consultas', array_filter(array_merge($filtros, ['lote' => null]))) }}" class="text-[11px] text-gray-500 hover:text-gray-900">soltar o lote</a>
            </div>
        @endif

        <form method="GET" action="{{ route('app.admin.consultas') }}" class="flex flex-wrap items-end gap-3 mb-4">
            <input type="hidden" name="lote" value="{{ $filtros['lote'] ?? '' }}">
            <label class="block" style="flex:1 1 16rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Usuário</span>
                <select name="user" style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    @foreach($usuarios as $u)
                        <option value="{{ $u->id }}" @selected((string) ($filtros['user'] ?? '') === (string) $u->id)>
                            {{ $u->name }} — {{ $u->email }} ({{ $u->lotes }})
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="block" style="flex:1 1 14rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Fonte</span>
                <select name="fonte" style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm">
                    <option value="">Todas</option>
                    @foreach($fontes as $chave => $nome)
                        <option value="{{ $chave }}" @selected(($filtros['fonte'] ?? '') === $chave)>{{ $nome }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block" style="flex:0 0 10rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Resultado</span>
                <select name="status" style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    @foreach($_rotulo as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected(($filtros['status'] ?? '') === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block" style="flex:0 0 6rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Código</span>
                <input type="text" name="codigo" value="{{ $filtros['codigo'] ?? '' }}" placeholder="620"
                       style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:0 0 9rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">De</span>
                <input type="date" name="de" value="{{ $filtros['de'] ?? '' }}"
                       style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:0 0 9rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Até</span>
                <input type="date" name="ate" value="{{ $filtros['ate'] ?? '' }}"
                       style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:1 1 14rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Alvo ou e-mail</span>
                <input type="text" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="CNPJ, razão social ou e-mail"
                       style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm px-2">
            </label>
            <button type="submit" style="height:2.25rem" class="px-4 rounded bg-gray-900 text-white text-sm font-semibold">Filtrar</button>
            <a href="{{ route('app.admin.consultas') }}" style="height:2.25rem;line-height:2.25rem" class="px-3 text-sm text-gray-500 hover:text-gray-900">Limpar</a>
        </form>

        @if($emAndamento->isNotEmpty())
            <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Em andamento — crédito já debitado, linhas ainda nascendo</span>
                    <div class="text-[11px] text-gray-400 mt-0.5">
                        O saldo sai no pedido; cada linha da trilha só aparece quando o alvo termina. Um lote de 15 alvos leva minutos com a tabela de baixo vazia.
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-400">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Pedido</th>
                            <th class="px-3 py-2.5 text-left">Usuário</th>
                            <th class="px-3 py-2.5 text-left">Alvos prontos</th>
                            <th class="px-3 py-2.5 text-left">Fontes</th>
                            <th class="px-3 py-2.5 text-right">Cobrado</th>
                            <th class="px-3 py-2.5 text-left">Pedido há</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @foreach($emAndamento as $voo)
                        @php($_lento = $voo->minutos >= 30)
                        <tr>
                            <td class="px-3 py-2 font-mono text-[12px]" data-label="Pedido">
                                <a href="{{ route('app.admin.consultas', ['lote' => $voo->id]) }}" class="text-gray-900 hover:underline">#{{ $voo->id }}</a>
                                <div class="text-[10px] text-gray-400">{{ $voo->status }}</div>
                            </td>
                            <td class="px-3 py-2" data-label="Usuário">
                                <a href="{{ route('app.admin.consultas', ['user' => $voo->user_id]) }}" class="text-gray-900 hover:underline">{{ $voo->user_nome }}</a>
                                <div class="text-[11px] text-gray-400">{{ $voo->user_email }}</div>
                            </td>
                            <td class="px-3 py-2 text-[12px] text-gray-700" data-label="Alvos prontos">
                                {{ $voo->concluidos }} de {{ $voo->total }}
                                <div style="height:4px;width:7rem;background-color:var(--ui-surface-strong);border-radius:9999px;margin-top:4px">
                                    <div style="height:4px;width:{{ $voo->percentual }}%;background-color:{{ $_lento ? '#b45309' : '#047857' }};border-radius:9999px"></div>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-[12px] text-gray-600" data-label="Fontes">{{ $voo->fontes }}</td>
                            <td class="px-3 py-2 text-right text-[12px] text-gray-900 whitespace-nowrap" data-label="Cobrado">{{ Dinheiro::brl($voo->cobrado) }}</td>
                            <td class="px-3 py-2 text-[12px] whitespace-nowrap" data-label="Pedido há"
                                style="color:{{ $_lento ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                                {{ $voo->minutos }} min
                                <div class="text-[11px] text-gray-400">{{ $voo->criado_em->format('d/m H:i') }}</div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        @endif

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                    {{ number_format($linhas->total(), 0, ',', '.') }} consulta(s) de fonte ·
                    {{ number_format($resumo->alvos, 0, ',', '.') }} alvo(s) em {{ number_format($resumo->lotes, 0, ',', '.') }} lote(s)
                </span>
                {{-- Os dois lados do dinheiro na mesma faixa: o cobrado é do LOTE inteiro, o custo é
                     das linhas filtradas. Filtro de fonte aberto encolhe o custo e não o cobrado. --}}
                <span class="text-[11px] text-gray-500"
                      title="Custo: só das linhas com _fontes_meta (a partir de 30/08/2026) — histórico anterior entra como zero e infla a margem. Cobrado: o débito do lote inteiro, não das linhas filtradas.">
                    custo provedor <strong class="text-gray-900">{{ Dinheiro::brl($resumo->custo) }}</strong>
                    · cobrado nos lotes <strong class="text-gray-900">{{ Dinheiro::brl($resumo->cobrado) }}</strong>
                    · margem <strong style="color:{{ $resumo->margem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ Dinheiro::brl($resumo->margem) }}</strong>
                </span>
            </div>
            <div class="overflow-x-auto">
            <table class="w-full text-sm tabela-cards">
                <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-400">
                    <tr>
                        <th class="px-3 py-2.5 text-left">Data</th>
                        <th class="px-3 py-2.5 text-left">Usuário</th>
                        <th class="px-3 py-2.5 text-left">Alvo</th>
                        <th class="px-3 py-2.5 text-left">Fonte</th>
                        <th class="px-3 py-2.5 text-left">Resultado</th>
                        <th class="px-3 py-2.5 text-left">Código</th>
                        <th class="px-3 py-2.5 text-right" title="O que a OficialData pagou ao provedor nesta chamada — não é o que o cliente foi cobrado.">Custo provedor</th>
                        <th class="px-3 py-2.5 text-left">Lote</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($linhas as $linha)
                    @php([$_cor, $_fundo] = $_tom($linha->status))
                    <tr>
                        <td class="px-3 py-2 text-[12px] text-gray-500 whitespace-nowrap" data-label="Data">
                            {{ optional($linha->consultado_em)->format('d/m/Y H:i') ?: '—' }}
                        </td>
                        <td class="px-3 py-2" data-label="Usuário">
                            <a href="{{ route('app.admin.consultas', ['user' => $linha->user_id]) }}" class="text-gray-900 hover:underline">{{ $linha->user_nome }}</a>
                            <div class="text-[11px] text-gray-400">{{ $linha->user_email }}</div>
                        </td>
                        <td class="px-3 py-2" data-label="Alvo">
                            <div class="text-gray-900">{{ $linha->alvo_nome ?: '—' }}</div>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $linha->alvo_documento ? Documento::formatar($linha->alvo_documento) : '' }}</div>
                        </td>
                        <td class="px-3 py-2 text-gray-700" data-label="Fonte">
                            {{ $linha->fonte_nome }}
                            <div class="text-[11px] text-gray-400 font-mono">{{ $linha->fonte_chave }}</div>
                        </td>
                        <td class="px-3 py-2" data-label="Resultado">
                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide"
                                  style="color:{{ $_cor }};background-color:{{ $_fundo }}">
                                {{ $_rotulo[$linha->status] ?? ($linha->status ?: 'sem registro') }}
                            </span>
                            @if($linha->error_message)
                                <div class="text-[11px] text-gray-500 mt-0.5">{{ $linha->error_message }}</div>
                            @endif
                            @if($linha->tentativas)
                                <div class="text-[11px] text-gray-400 mt-0.5">{{ $linha->tentativas }} tentativa(s)</div>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-[12px]" data-label="Código">
                            <span style="color:{{ $_cor }}">{{ $linha->codigo ?? '—' }}</span>
                            {{-- Um número inferido citado à InfoSimples como se tivesse sido lido é
                                 uma discussão perdida: a linha diz quando não viu o código. --}}
                            @if($linha->codigo_derivado)
                                <div class="text-[10px] text-gray-400" title="Resultado anterior ao registro do código; inferido do desfecho.">derivado</div>
                            @elseif($linha->billable === false)
                                <div class="text-[10px] text-gray-400" title="A origem não faturou esta chamada.">não faturada</div>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right text-[12px] text-gray-600 whitespace-nowrap" data-label="Custo provedor">
                            {{ $linha->custo === null ? '—' : Dinheiro::brl($linha->custo) }}
                        </td>
                        <td class="px-3 py-2 text-[12px] font-mono" data-label="Lote">
                            <a href="{{ route('app.admin.consultas', ['lote' => $linha->lote_id]) }}" class="text-gray-400 hover:text-gray-900 hover:underline">#{{ $linha->lote_id }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-gray-400 text-sm">Nenhuma consulta com esses filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>

        <div class="mt-4">{{ $linhas->links() }}</div>
    </div>
</div>
