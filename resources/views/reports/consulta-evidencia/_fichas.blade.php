{{-- Seções de rótulo/valor. Campos curtos em grade de três; texto longo em linha própria; a
     ressalva de cada campo vira nota numerada ao pé da seção (colada no meio, ela separava os
     campos e empurrava metade da ficha para a página seguinte); restrição sobe, em destaque. --}}
@foreach($fichas as $ficha)
    @php
        $itens = collect($ficha['itens'] ?? [])->filter(fn ($i) => trim((string) ($i['valor'] ?? '')) !== '')->values();
        $listas = collect($ficha['listas'] ?? [])->filter(fn ($l) => ! empty($l['linhas']));
        $notas = [];
        $alertas = [];
        $curtos = [];
        $longos = [];
        foreach ($itens as $item) {
            $nota = trim((string) ($item['nota'] ?? ''));
            if ($nota !== '') {
                $posicao = array_search($nota, $notas, true);
                if ($posicao === false) {
                    $notas[] = $nota;
                    $posicao = count($notas) - 1;
                }
                $item['marca'] = $posicao + 1;
            }
            $valor = (string) $item['valor'];
            if (preg_match('/restri|gravame|impedimento|bloqueio/iu', (string) $item['rotulo'])) {
                $alertas[] = $item;
            } elseif (mb_strlen($valor) > 44 || str_contains($valor, "\n")) {
                $longos[] = $item;
            } else {
                $curtos[] = $item;
            }
        }
    @endphp
    @if($itens->isNotEmpty() || $listas->isNotEmpty())
        <div class="secao">
            <div class="secao-header">
                {{ $ficha['titulo'] ?? 'Resultado' }}
                @if(trim((string) ($ficha['meta'] ?? '')) !== '')
                    <div class="evidencia-subtitulo">{{ $ficha['meta'] }}</div>
                @endif
            </div>
            <div class="secao-body">
                @foreach($alertas as $item)
                    @php $semAlerta = (bool) preg_match('/^(nenhum|sem |não h)/iu', trim((string) $item['valor'])); @endphp
                    <div class="evidencia-alerta" style="border-left-color: {{ $semAlerta ? '#047857' : '#dc2626' }}; background-color: {{ $semAlerta ? '#f0fdf4' : '#fef2f2' }};">
                        <div class="evidencia-legenda" style="color: {{ $semAlerta ? '#047857' : '#b91c1c' }};">{{ $item['rotulo'] }}@if(!empty($item['marca']))<sup class="evidencia-marca">{{ $item['marca'] }}</sup>@endif</div>
                        <div class="evidencia-alerta-valor">{{ $item['valor'] }}</div>
                    </div>
                @endforeach
                @if($curtos)
                    <table class="evidencia-campos">
                        @foreach(array_chunk($curtos, 3) as $trio)
                            <tr>
                                @foreach($trio as $item)
                                    <td>@include('reports.consulta-evidencia._campo', ['item' => $item])</td>
                                @endforeach
                                @for($vazioCampo = count($trio); $vazioCampo < 3; $vazioCampo++)<td></td>@endfor
                            </tr>
                        @endforeach
                    </table>
                @endif
                @foreach($longos as $item)
                    <div class="evidencia-campo-longo">
                        @include('reports.consulta-evidencia._campo', ['item' => $item])
                    </div>
                @endforeach
                @foreach($listas as $lista)
                    @php $estrutura = \App\Support\Reports\ListaEstruturadaPdf::de($lista['linhas']); @endphp
                    <div class="evidencia-lista-titulo">{{ $lista['titulo'] }} <span class="evidencia-qtd">{{ count($lista['linhas']) }}</span></div>
                    @if($estrutura['forma'] === 'tabela')
                        <table class="table evidencia-tabela">
                            <thead><tr>@foreach($estrutura['colunas'] as $coluna)<th>{{ $coluna }}</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach($estrutura['registros'] as $registro)
                                <tr>@foreach($estrutura['colunas'] as $coluna)<td>{{ $registro[$coluna] ?? '-' }}</td>@endforeach</tr>
                            @endforeach
                            </tbody>
                        </table>
                    @elseif($estrutura['forma'] === 'fichas')
                        @foreach($estrutura['registros'] as $registro)
                            <div class="evidencia-registro">
                                <div class="evidencia-registro-titulo">{{ $loop->iteration }} · {{ array_key_first($registro) }}: {{ reset($registro) }}</div>
                                @include('reports.consulta-evidencia._grade', ['pares' => array_slice($registro, 1, null, true)])
                            </div>
                        @endforeach
                    @else
                        @foreach($lista['linhas'] as $linha)
                            <div class="evidencia-lista-item">{{ $linha }}</div>
                        @endforeach
                    @endif
                @endforeach
                @if($notas)
                    <div class="evidencia-notas">
                        <div class="evidencia-notas-titulo">Como ler estes dados</div>
                        @foreach($notas as $nota)
                            <div><sup class="evidencia-marca">{{ $loop->iteration }}</sup> {{ $nota }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif
@endforeach
