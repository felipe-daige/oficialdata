{{-- Buscas da mesma empresa (matriz e filiais), 25/11/2026. Dados de `EmpresaBuscaNacional::montar()`.
     docs/produtos/consulta-cnpj/filiais.md --}}
@if ($empresa)
    @once
        <style>
            .bne { display:flex; flex-direction:column; gap:10px; margin-top:12px; padding:14px 16px; background:var(--ui-surface); border:1px solid var(--ui-border); border-radius:12px; }
            .bne__titulo { font-size:16px; font-weight:700; color:var(--ui-text); }
            .bne__resumo { font-size:15px; color:var(--ui-text-soft); }
            .bne__lista { display:flex; flex-wrap:wrap; gap:8px; margin:0; padding:0; list-style:none; }
            .bne__item { display:inline-flex; flex-wrap:wrap; align-items:center; column-gap:8px; row-gap:2px; min-height:44px; padding:6px 12px; border:1px solid var(--ui-border); border-radius:8px; font-size:14px; color:var(--ui-text); text-decoration:none; background:var(--ui-surface-muted); }
            .bne__item:hover { border-color:var(--ui-border-strong); }
            .bne__item[aria-current="page"] { border-color:var(--ui-action-solido); background:var(--ui-tint-action-bg); color:var(--ui-tint-action-text); font-weight:600; }
            .bne__doc { font-variant-numeric:tabular-nums; white-space:nowrap; }
            .bne__n { color:var(--ui-text-muted); }
        </style>
    @endonce
    @php $n = fn (int $v): string => number_format($v, 0, ',', '.'); @endphp
    <section class="bne" aria-label="Buscas da mesma empresa">
        <p class="bne__titulo">{{ count($empresa['estabelecimentos']) }} estabelecimentos desta empresa buscados</p>
        <p class="bne__resumo">
            @if ($empresa['unicos'] !== null)
                {{ $n($empresa['unicos']) }} {{ $empresa['unicos'] === 1 ? 'processo diferente' : 'processos diferentes' }} somando todos, cada um contado uma vez.@if ($empresa['nao_listados'] > 0) Mais {{ $n($empresa['nao_listados']) }} que os tribunais só contaram, sem listar.@endif
            @else
                O total da empresa aparece quando todas as buscas terminarem.
            @endif
        </p>
        <ul class="bne__lista">
            @foreach ($empresa['estabelecimentos'] as $e)
                <li>
                    <a class="bne__item" href="{{ route('app.consulta.lote.show', ['id' => $e['lote_id']]) }}" data-link data-no-active @if ($e['atual']) aria-current="page" @endif>
                        <span class="bne__doc">{{ $e['documento'] }}</span>
                        <span class="bne__n">{{ $e['matriz'] ? 'matriz · ' : '' }}{{ $e['pronto'] ? ($e['total'] === 1 ? '1 processo' : $n((int) $e['total']).' processos') : 'em andamento' }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
