{{-- Os três números da FILA, iguais nas duas abas — mesma ordem, mesmo destino, mesma peça.

     Antes eram três na lista (atrasado, hoje, cadastros hoje) e quatro no funil (atrasado, hoje,
     aguardando, sem contato): mesmo visual dizendo coisas diferentes, trocando de sentido embaixo
     de quem navega entre as abas. Aqui é fila de trabalho e só: "o que fazer agora". Número de
     PERÍODO (cobertura, taxa de resposta, conversão) vive dentro do funil, onde existe janela
     para dar sentido a ele.

     A borda de ativo só aparece na lista, que é quem tem filtro para casar; o funil recebe os
     mesmos cards como link de saída. --}}
@php
    $fmtKpi = fn ($v) => number_format((float) $v, 0, ',', '.');
    $filtrosAtuais = $filtros ?? null;
    $manterAtual = $manter ?? [];
@endphp
<div class="{{ ($compacto ?? false) ? 'flex flex-wrap gap-2 mb-4' : 'grid grid-cols-3 gap-3 mb-4' }}">
    @foreach([
        ['Retorno atrasado', $kpis['atrasado'], '#b91c1c', ['dias' => 0, 'situacao' => 'atrasado']],
        ['Retorno hoje', $kpis['retorno_hoje'], '#7c3aed', ['dias' => 0, 'situacao' => 'retorno_hoje']],
        ['Sem contato (30d)', $kpis['sem_contato'], '#b45309', ['dias' => 30, 'situacao' => 'sem_contato']],
    ] as [$rotuloKpi, $valorKpi, $corKpi, $destinoKpi])
        @php
            $ativoKpi = $filtrosAtuais !== null
                && $filtrosAtuais['situacao'] === $destinoKpi['situacao']
                && (int) $filtrosAtuais['dias'] === (int) $destinoKpi['dias'];
            $hrefKpi = '/app/marketing?'.http_build_query(array_merge(array_diff_key($manterAtual, ['dias' => 1]), $destinoKpi));
        @endphp
        <a href="{{ $hrefKpi }}" data-link
           class="bg-white rounded border {{ ($compacto ?? false) ? 'inline-flex items-center gap-2 px-3 py-2' : 'p-3 block' }} hover:border-gray-400 {{ $ativoKpi ? 'border-gray-800' : 'border-gray-300' }}"
           @if($ativoKpi) aria-current="page" @endif>
            @if($refinado ?? false)
                <span class="mkt-priority-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        @if($destinoKpi['situacao'] === 'atrasado')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                        @elseif($destinoKpi['situacao'] === 'retorno_hoje')<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18m-12 5h6"/>
                        @else<path d="M20 11v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h8m4-1v6m-3-3h6M3 15l5-4 5 4 4-3 3 2"/>
                        @endif
                    </svg>
                </span>
            @endif
            <p class="text-sm font-semibold text-gray-600">{{ $rotuloKpi }}</p>
            <p class="{{ ($compacto ?? false) ? 'text-sm text-gray-900' : 'text-2xl mt-1' }} font-bold tabular-nums" @if(! ($compacto ?? false)) style="color:{{ $valorKpi > 0 ? $corKpi : '#6b7280' }}" @endif>{{ $fmtKpi($valorKpi) }}</p>
        </a>
    @endforeach
</div>
