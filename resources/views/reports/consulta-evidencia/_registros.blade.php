    @if($registros->isNotEmpty() && $colunasUsadas !== [])
        <div class="secao">
            <div class="secao-header">Registros retornados pela origem ({{ $registros->count() }})</div>
            <div class="secao-body">
                @if(count($colunasUsadas) > 5)
                    {{-- Muitas colunas em A4 ficam ilegíveis: manter cada registro como ficha. --}}
                    @foreach($registros as $registro)
                        <div class="evidencia-registro">
                            <div class="evidencia-registro-titulo">Registro {{ $loop->iteration }}</div>
                            @include('reports.consulta-evidencia._grade', ['pares' => collect($colunasUsadas)->mapWithKeys(fn ($rotulo, $campo) => [$rotulo => $registro[$campo] ?? ''])->all()])
                        </div>
                    @endforeach
                @else
                <table class="table evidencia-tabela">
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
                    
                    <p class="muted" style="font-size:9pt; margin-top:4px;">
                        Exibindo {{ $registros->count() }} de {{ $totalRegistros }} registros retornados pela origem.
                    </p>
                @endif
            </div>
        </div>
    @endif

