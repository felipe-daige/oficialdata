@php
    use App\Models\ConsultaPendencia;
    use App\Support\Dinheiro;

    $corStatus = [
        ConsultaPendencia::STATUS_AGUARDANDO => '#b45309',
        ConsultaPendencia::STATUS_ENTREGUE => '#047857',
        ConsultaPendencia::STATUS_ESTORNADA => '#b91c1c',
        ConsultaPendencia::STATUS_CANCELADA => '#6b7280',
    ];
    $nomeFonte = fn (string $f) => config("consultas.fonte_nome.{$f}", $f);
    $totalGeral = (int) $contagemStatus->sum();
    $filtrado = $filtroStatus !== ConsultaPendencia::STATUS_AGUARDANDO || $filtroFonte !== '';
    $url = fn (array $q) => route('app.admin.pendencias-fontes.index', array_filter(
        array_merge(['status' => $filtroStatus, 'fonte' => $filtroFonte], $q),
        fn ($v) => $v !== '' && $v !== null,
    ));
@endphp

{{-- CSS inline e com prefixo `pf-`: regra nova em folha do Tailwind só existe depois do build, e
     classe ausente falha em silêncio. Cor vem de token (`--ui-*`) para o dark mode seguir junto. --}}
<style>
    .pf { max-width: 72rem; }
    .pf-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px; background: var(--ui-border); border: 1px solid var(--ui-border); border-radius: 6px; overflow: hidden; }
    .pf-kpi { background: var(--ui-surface); padding: 12px 16px; }
    .pf-kpi dt { font-size: 14px; color: var(--ui-text-muted); }
    .pf-kpi dd { font-size: 20px; font-weight: 700; color: var(--ui-text); font-variant-numeric: tabular-nums; margin-top: 2px; }
    .pf-kpi--alerta dd { color: #b45309; }
    @media (min-width: 768px) { .pf-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }

    /* Chips de status: uma linha, rola na horizontal quando não cabe (filtros-mobile.md). */
    .pf-chips { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; -webkit-overflow-scrolling: touch; padding-bottom: 2px; }
    .pf-chips::-webkit-scrollbar { display: none; }
    .pf-chip { flex-shrink: 0; display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 14px; border-radius: 999px; border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text-soft); font-size: 14px; font-weight: 500; white-space: nowrap; }
    .pf-chip:hover { background: var(--ui-surface-muted); }
    .pf-chip span { color: var(--ui-text-muted); font-variant-numeric: tabular-nums; }
    .pf-chip[aria-current="true"] { background: #dbeafe; color: #1d4ed8; border-color: #93c5fd; }
    .pf-chip[aria-current="true"] span { color: #1d4ed8; }
    .pf-select { width: 100%; min-height: 44px; font-size: 16px; padding: 0 12px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text); }
    @media (min-width: 768px) { .pf-chips { flex: 1; min-width: 0; } .pf-chip { min-height: 36px; } .pf-select { width: 16rem; min-height: 40px; font-size: 14px; } }

    /* Lista: MESMO markup no celular e no desktop (regra do DS) — ficha empilhada que vira grade. */
    .pf-lista { border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); overflow: hidden; }
    .pf-item { display: grid; gap: 10px; padding: 14px 16px; border-top: 1px solid var(--ui-border); grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "fonte status" "alvo alvo" "ritmo ritmo" "acoes acoes"; }
    .pf-item:first-child { border-top: 0; }
    .pf-fonte { grid-area: fonte; min-width: 0; }
    .pf-status { grid-area: status; justify-self: end; }
    .pf-alvo { grid-area: alvo; }
    .pf-ritmo { grid-area: ritmo; }
    .pf-acoes { grid-area: acoes; display: flex; gap: 8px; }
    .pf-rotulo { display: block; font-size: 14px; color: var(--ui-text-muted); }
    .pf-valor { font-size: 14px; color: var(--ui-text); }
    .pf-mono { font-variant-numeric: tabular-nums; }
    .pf-cabeca { display: none; }
    @media (min-width: 1024px) {
        .pf-item, .pf-cabeca { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1.2fr) minmax(0, 1.1fr) 7.5rem 16.5rem; grid-template-areas: "fonte alvo ritmo status acoes"; align-items: center; column-gap: 20px; }
        .pf-cabeca { display: grid; padding: 10px 16px; background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border); font-size: 14px; font-weight: 600; color: var(--ui-text-muted); }
        .pf-status { justify-self: start; }
        .pf-acoes { justify-content: flex-end; }
        .pf-item .pf-rotulo[data-so-mobile] { display: none; }
    }

    .pf-selo { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 4px; color: #fff; font-size: 14px; font-weight: 600; white-space: nowrap; }
    .pf-barra { display: flex; gap: 3px; margin-top: 6px; max-width: 8rem; }
    .pf-barra i { flex: 1; height: 4px; border-radius: 2px; background: var(--ui-surface-strong); }
    .pf-barra i[data-on] { background: #b45309; }

    .pf-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 0 14px; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer; border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text-soft); }
    .pf-btn:hover { background: var(--ui-surface-muted); }
    .pf-btn--texto { border-color: transparent; background: transparent; color: var(--ui-text-muted); font-weight: 500; }
    .pf-btn--perigo { color: #b91c1c; }
    .pf-acoes .pf-btn:first-child { flex: 1; }
    @media (min-width: 1024px) { .pf-btn { min-height: 36px; } .pf-acoes .pf-btn:first-child { flex: none; } }

    .pf-massa { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 12px 16px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface-muted); }
</style>

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="pf mx-auto space-y-4">
            <header data-admin-intro>
                <h1 class="sr-only" data-admin-title>Consultas penduradas</h1>
<x-admin.ajuda>
A origem não entregou e o valor fica retido enquanto o sistema tenta de novo.
                    Se entregar, a cobrança fica. Se desistir, o valor volta ao cliente.
</x-admin.ajuda>
            </header>

            @include('autenticado.admin.partials.nav', ['tab' => 'pendencias-fontes'])

            @if(session('ok'))
                <div role="status" class="rounded text-sm px-4 py-3"
                     style="background-color:#ecfdf5;color:#065f46;border:1px solid #a7f3d0">{{ session('ok') }}</div>
            @endif

            {{-- Dinheiro de cliente parado é o primeiro número da tela. --}}
            <dl class="pf-kpis">
                <div class="pf-kpi"><dt>Valor retido</dt><dd>{{ Dinheiro::brl($resumo['total_retido']) }}</dd></div>
                <div class="pf-kpi"><dt>Aguardando</dt><dd>{{ $resumo['aguardando'] }}</dd></div>
                <div class="pf-kpi"><dt>Fontes afetadas</dt><dd>{{ $resumo['fontes_afetadas'] }}</dd></div>
                <div @class(['pf-kpi', 'pf-kpi--alerta' => $resumo['perto_do_teto'] > 0])>
                    <dt>Estornam em até 6 h</dt><dd>{{ $resumo['perto_do_teto'] }}</dd>
                </div>
            </dl>

            {{-- Filtros: status em chips (1 toque), fonte em select que aplica ao trocar. --}}
            <form method="GET" action="{{ route('app.admin.pendencias-fontes.index') }}"
                  class="flex flex-col md:flex-row md:items-center gap-3" aria-label="Filtros">
                <nav class="pf-chips" aria-label="Status">
                    @foreach(array_merge(['todas' => 'Todas'], $statusLabels) as $valor => $rotulo)
                        <a href="{{ $url(['status' => $valor]) }}" data-link class="pf-chip"
                           aria-current="{{ $filtroStatus === $valor ? 'true' : 'false' }}">
                            {{ $rotulo }}
                            <span>{{ $valor === 'todas' ? $totalGeral : (int) ($contagemStatus[$valor] ?? 0) }}</span>
                        </a>
                    @endforeach
                </nav>
                <input type="hidden" name="status" value="{{ $filtroStatus }}">
                <label class="sr-only" for="pf-fonte">Fonte</label>
                <select id="pf-fonte" name="fonte" class="pf-select" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                    <option value="">Todas as fontes</option>
                    @foreach($fontesComPendencia as $f)
                        <option value="{{ $f }}" @selected($filtroFonte === $f)>{{ $nomeFonte($f) }}</option>
                    @endforeach
                </select>
                <noscript><button data-admin-button="secondary" class="pf-btn">Filtrar</button></noscript>
                @if($filtrado)
                    <a href="{{ route('app.admin.pendencias-fontes.index') }}" data-link class="pf-btn pf-btn--texto">Limpar filtros</a>
                @endif
            </form>

            @if($filtroFonte !== '' && $resumo['aguardando'] > 0)
                {{-- Origem que morre de vez deixa dezenas de pendências; tratar uma a uma não é opção. --}}
                <div class="pf-massa">
                    <span class="text-sm text-gray-600 flex-1" style="min-width: 12rem">
                        Todas as pendências de <strong class="text-gray-900">{{ $nomeFonte($filtroFonte) }}</strong>
                    </span>
                    <form method="POST" action="{{ route('app.admin.pendencias-fontes.massa') }}">
                        @csrf
                        <input type="hidden" name="fonte" value="{{ $filtroFonte }}">
                        <input type="hidden" name="acao" value="retestar">
                        <button data-admin-button="secondary" class="pf-btn">Retestar agora</button>
                    </form>
                    <button data-admin-button="danger" type="button" class="pf-btn pf-btn--perigo"
                            onclick="modalPainel('pf-modal-massa', true)">Estornar todas</button>
                </div>
            @endif

            <section class="pf-lista" aria-label="Pendências">
                @if($pendencias->isEmpty())
                    <div class="px-4 py-10 text-center">
                        <p class="text-sm text-gray-700">Nenhuma pendência com estes filtros.</p>
                        @if($filtrado)
                            <a href="{{ route('app.admin.pendencias-fontes.index') }}" data-link
                               class="inline-block mt-2 text-sm font-semibold" style="color: var(--ui-action)">Ver as que aguardam</a>
                        @endif
                    </div>
                @else
                    <div class="pf-cabeca" aria-hidden="true">
                        <span>Fonte</span><span>Alvo</span><span>Reteste</span><span>Status</span><span class="text-right">Ações</span>
                    </div>

                    @foreach($pendencias as $p)
                        @php
                            $aberta = ! $p->encerrada();
                            $perto = $aberta && $p->expira_em && $p->expira_em->isBefore(now()->addHours(6));
                            $valor = Dinheiro::brl((float) $p->valor_retido);
                            $descricao = $nomeFonte($p->fonte).($p->alvo_documento ? ' de '.$p->alvo_documento : '');
                        @endphp
                        <article class="pf-item">
                            <div class="pf-fonte">
                                <div class="pf-valor font-semibold">{{ $nomeFonte($p->fonte) }}</div>
                                <div class="text-sm text-gray-500 pf-mono">
                                    {{ implode(', ', array_filter([
                                        (float) $p->valor_retido > 0 ? $valor.' retido' : null,
                                        $p->ultimo_codigo ? 'código '.$p->ultimo_codigo : null,
                                    ])) }}
                                </div>
                            </div>

                            <div class="pf-alvo">
                                <span class="pf-rotulo" data-so-mobile>Alvo</span>
                                <div class="pf-valor pf-mono">{{ $p->alvo_documento ?? '—' }}</div>
                                <div class="text-sm text-gray-500 truncate">{{ $p->user?->name ?? '—' }}</div>
                            </div>

                            <div class="pf-ritmo">
                                @if($aberta)
                                    <span class="pf-rotulo" data-so-mobile>Reteste</span>
                                    <div class="pf-valor">{{ $p->proximo_reteste_em?->locale('pt_BR')->diffForHumans() ?? '—' }}</div>
                                    <div class="pf-barra" title="Tentativa {{ $p->tentativas }} de 8" aria-label="Tentativa {{ $p->tentativas }} de 8">
                                        @for($i = 1; $i <= 8; $i++)<i @if($i <= $p->tentativas) data-on @endif></i>@endfor
                                    </div>
                                    @if($perto)
                                        <div class="text-sm font-semibold mt-1" style="color:#b45309">Estorna {{ $p->expira_em->locale('pt_BR')->diffForHumans() }}</div>
                                    @endif
                                @else
                                    <span class="pf-rotulo" data-so-mobile>Encerrada</span>
                                    <div class="pf-valor">{{ $p->encerrada_em?->format('d/m H:i') ?? '—' }}</div>
                                @endif
                            </div>

                            <div class="pf-status">
                                <span class="pf-selo" style="background-color: {{ $corStatus[$p->status] ?? '#6b7280' }}">
                                    {{ $statusLabels[$p->status] ?? $p->status }}
                                </span>
                            </div>

                            @if($aberta)
                                <div class="pf-acoes">
                                    <form method="POST" action="{{ route('app.admin.pendencias-fontes.retestar', $p) }}" style="display: contents">
                                        @csrf
                                        <button data-admin-button="secondary" class="pf-btn">Retestar</button>
                                    </form>
                                    <button data-admin-button="quiet" type="button" class="pf-btn pf-btn--texto"
                                            data-acao="{{ route('app.admin.pendencias-fontes.liberar', $p) }}"
                                            data-descricao="{{ $descricao }}"
                                            onclick="pfConfirmar(this, 'pf-modal-liberar')">Encerrar</button>
                                    <button data-admin-button="danger" type="button" class="pf-btn pf-btn--texto pf-btn--perigo"
                                            data-acao="{{ route('app.admin.pendencias-fontes.estornar', $p) }}"
                                            data-descricao="{{ $descricao }}"
                                            data-efeito="{{ (float) $p->valor_retido > 0
                                                ? $valor.' volta ao saldo de '.($p->user?->name ?? 'o cliente').'.'
                                                : 'Não há valor retido para devolver.' }}"
                                            onclick="pfConfirmar(this, 'pf-modal-estornar')">Estornar</button>
                                </div>
                            @endif
                        </article>
                    @endforeach
                @endif
            </section>

            @if($pendencias->count() >= 300)
                <p class="text-sm text-gray-500">Mostrando as 300 primeiras. Filtre por fonte para ver o resto.</p>
            @endif
        </div>
    </div>
</div>

{{-- ═══ Confirmações ═══
     `x-modal-painel` no lugar do `confirm()` nativo: faixa navy, folha no celular, fundo que NÃO
     fecha (sair sem responder é ambíguo) e peso visual no botão que PRESERVA. Um modal por tipo de
     ação, preenchido pelo gatilho da linha — N linhas não viram N modais no DOM. --}}
<x-modal-painel id="pf-modal-estornar" titulo="Estornar pendência" largura="28rem" :fundo="false">
    <p class="text-sm text-gray-700">
        <strong data-pf="efeito"></strong>
        A consulta <span data-pf="descricao"></span> não será mais tentada.
    </p>
    <form id="pf-form-estornar" method="POST" action="">@csrf</form>
    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <x-botao-modal variante="perigo-saida" tipo="submit" form="pf-form-estornar">Estornar</x-botao-modal>
            <x-botao-modal onclick="modalPainel('pf-modal-estornar', false)">Manter pendência</x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>

<x-modal-painel id="pf-modal-liberar" titulo="Encerrar sem estornar" largura="28rem" :fundo="false">
    <p class="text-sm text-gray-700">
        A consulta <span data-pf="descricao"></span> deixa de ser tentada e a cobrança é mantida.
        Use só quando o resultado já chegou ao cliente por outro caminho.
    </p>
    <form id="pf-form-liberar" method="POST" action="">@csrf</form>
    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <x-botao-modal variante="perigo-saida" tipo="submit" form="pf-form-liberar">Encerrar e manter cobrança</x-botao-modal>
            <x-botao-modal onclick="modalPainel('pf-modal-liberar', false)">Voltar</x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>

@if($filtroFonte !== '' && $resumo['aguardando'] > 0)
    <x-modal-painel id="pf-modal-massa" titulo="Estornar todas" :subtitulo="$nomeFonte($filtroFonte)" largura="28rem" :fundo="false">
        <p class="text-sm text-gray-700">
            Todas as pendências desta fonte que ainda aguardam serão encerradas, e o valor retido volta
            ao saldo de cada cliente. Nenhuma delas será tentada de novo.
        </p>
        <form id="pf-form-massa" method="POST" action="{{ route('app.admin.pendencias-fontes.massa') }}">
            @csrf
            <input type="hidden" name="fonte" value="{{ $filtroFonte }}">
            <input type="hidden" name="acao" value="estornar">
        </form>
        <x-slot:rodape>
            <div class="flex items-center gap-2">
                <x-botao-modal variante="perigo-saida" tipo="submit" form="pf-form-massa">Estornar todas</x-botao-modal>
                <x-botao-modal onclick="modalPainel('pf-modal-massa', false)">Manter pendências</x-botao-modal>
            </div>
        </x-slot:rodape>
    </x-modal-painel>
@endif

<script>
    // Inline (não em JS-file): arquivo em /js tem cache de 1h no nginx, e o botão ficaria mudo em
    // prod até expirar. Atribuição idempotente — o SPA reinjeta a view a cada visita.
    window.pfConfirmar = function (gatilho, modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        modal.querySelector('form').action = gatilho.dataset.acao;
        modal.querySelectorAll('[data-pf]').forEach(function (el) {
            el.textContent = gatilho.dataset[el.dataset.pf] || '';
        });
        modalPainel(modalId, true);
    };
</script>
