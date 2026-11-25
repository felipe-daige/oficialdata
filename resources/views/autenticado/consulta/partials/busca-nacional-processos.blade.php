{{-- Processos de UMA pesquisa da busca nacional (página 1 da origem, no formato comum da API:
     processo, classe, assunto, órgão, distribuição). Quando a origem tem mais, avisa e aponta a
     visão completa do lote — buscar as outras páginas é chamada paga e fica fora daqui. --}}
<ul class="bnp-processos">
    @foreach ($q['registros'] as $r)
        <li>
            <span class="bnp-processos__numero">{{ $r['processo'] ?? 'Processo sem número' }}</span>
            @php $linha = implode(' · ', array_filter([$r['classe'] ?? null, $r['assunto'] ?? null])); @endphp
            @if ($linha !== '')<span>{{ $linha }}</span>@endif
            @php $onde = implode(' · ', array_filter([$r['orgao'] ?? null, $r['distribuicao'] ?? null])); @endphp
            @if ($onde !== '')<span class="bnp-linha__det">{{ $onde }}</span>@endif
        </li>
    @endforeach
</ul>
@if ($q['n'] > count($q['registros']))
    <p class="bnp-processos__mais">
        Mostrando {{ count($q['registros']) }} de {{ number_format($q['n'], 0, ',', '.') }}.
        <a href="{{ route('app.consulta.lote.show', ['id' => $lote->id, 'visao' => 'completa']) }}" data-link data-no-active>Ver na visão completa</a>
    </p>
@endif
@if (! empty($q['complemento']))
    @include('autenticado.consulta.partials._complemento-periodos-oferta', ['comp' => $q['complemento']])
@endif
