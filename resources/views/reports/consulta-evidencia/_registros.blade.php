    @if($registros->isNotEmpty() && $colunasUsadas !== [])
        <div class="secao">
            <div class="secao-header">Registros retornados pela origem ({{ $registros->count() }})</div>
            <div class="secao-body">
                @if(count($colunasUsadas) > 5)
                    {{-- Muitas colunas em A4 ficam ilegíveis: manter cada registro como ficha. --}}
                    @foreach($registros as $registro)
                        <div class="evidencia-lista-titulo">Registro {{ $loop->iteration }}</div>
                        @foreach($colunasUsadas as $campo => $rotulo)
                            <div class="evidencia-campo-longo">
                                @include('reports.consulta-evidencia._campo', ['item' => [
                                    'rotulo' => $rotulo,
                                    'valor' => trim((string) ($registro[$campo] ?? '')) !== '' ? $registro[$campo] : '—',
                                ]])
                            </div>
                        @endforeach
                    @endforeach
                @else
                <table class="table" style="font-size:7.5px;">
                    <thead>
                        <tr>
                            @foreach($colunasUsadas as $rotulo)
                                <th style="text-align:left;">{{ $rotulo }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($registros as $registro)
                            <tr>
                                @foreach($colunasUsadas as $campo => $rotulo)
                                    <td>{{ trim((string) ($registro[$campo] ?? '')) !== '' ? $registro[$campo] : '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @endif
                @if(($totalRegistros ?? $registros->count()) > $registros->count())
                    
                    <p class="muted" style="font-size:7.5px; margin-top:4px;">
                        Exibindo {{ $registros->count() }} de {{ $totalRegistros }} registros retornados pela origem.
                    </p>
                @endif
            </div>
        </div>
    @endif

