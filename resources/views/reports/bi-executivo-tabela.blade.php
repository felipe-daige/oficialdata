@if(count($sec['colunas']) > 5 && !empty($sec['linhas']))
    @foreach($sec['linhas'] as $linha)
        @php
            $valoresLinha = array_values($linha);
        @endphp
        <div class="secao-header" style="font-size:11pt; margin:10px 0 6px;">Linha {{ $loop->iteration }} · {{ $sec['colunas'][0] }}: {{ $valoresLinha[0] ?? '—' }}</div>
        <table class="table">
            <thead><tr><th style="width:48%;">Indicador</th><th>Resultado</th></tr></thead>
            <tbody>
                @foreach($sec['colunas'] as $indiceColuna => $col)
                    @if($indiceColuna > 0)<tr><td>{{ $col }}</td><td>{{ $valoresLinha[$indiceColuna] ?? '—' }}</td></tr>@endif
                @endforeach
            </tbody>
        </table>
    @endforeach
@else
<table class="table">
    <thead>
        <tr>
            @foreach ($sec['colunas'] as $col)
                <th>{{ $col }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($sec['linhas'] as $linha)
            <tr>
                @foreach (array_values($linha) as $cel)
                    <td>{{ $cel }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ max(1, count($sec['colunas'])) }}" class="muted center">Sem dados no período</td></tr>
        @endforelse
    </tbody>
</table>
@endif
