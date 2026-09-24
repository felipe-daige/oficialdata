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
<div class="grid grid-cols-3 gap-3 mb-4">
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
           class="bg-white rounded border p-3 block hover:border-gray-400 {{ $ativoKpi ? 'border-gray-800' : 'border-gray-300' }}"
           @if($ativoKpi) aria-current="page" @endif>
            <p class="text-sm font-semibold text-gray-600">{{ $rotuloKpi }}</p>
            <p class="text-2xl font-bold mt-1 tabular-nums" style="color:{{ $valorKpi > 0 ? $corKpi : '#9ca3af' }}">{{ $fmtKpi($valorKpi) }}</p>
        </a>
    @endforeach
</div>
