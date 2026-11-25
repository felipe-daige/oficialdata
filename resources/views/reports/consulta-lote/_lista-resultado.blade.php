{{-- Uma lista do resultado ($lista): tabela quando os campos cabem em colunas, ficha por registro
     quando não, linha simples quando o texto não tem rótulos. Ver ListaEstruturadaPdf. --}}
        @php
            $estrutura = \App\Support\Reports\ListaEstruturadaPdf::de($lista['linhas'] ?? []);
            $ehDocumento = fn (string $rotulo) => (bool) preg_match('/^(CPF|CNPJ|CPF\s*\/\s*CNPJ)\b/iu', $rotulo);
            // Restrição, gravame ou impedimento é o que o leitor procura primeiro: ganha destaque.
            $alerta = (bool) preg_match('/restri|gravame|impedimento|bloqueio/iu', (string) $lista['titulo']) && count($lista['linhas'] ?? []);
        @endphp
        <div class="resultado-lista-titulo" @if($alerta) style="color:#b91c1c;" @endif>{{ $lista['titulo'] }} <span class="resultado-lista-qtd">{{ count($lista['linhas'] ?? []) }}</span></div>
        @if($estrutura['forma'] === 'tabela')
            <table class="lista-tabela">
                <thead><tr>@foreach($estrutura['colunas'] as $coluna)<th>{{ $coluna }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach($estrutura['registros'] as $registro)
                    <tr>
                        @foreach($estrutura['colunas'] as $coluna)
                            <td @if($loop->first) class="semi" @endif @if($ehDocumento($coluna)) style="white-space:nowrap;" @endif>{{ $registro[$coluna] ?? '-' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        @elseif($estrutura['forma'] === 'fichas')
            @foreach($estrutura['registros'] as $registro)
                @php
                    $rotuloTopo = array_key_first($registro);
                    $curtos = [];
                    $longos = [];
                    foreach (array_slice($registro, 1, null, true) as $rotuloCampo => $valorCampo) {
                        if (mb_strlen($valorCampo) > 58) { $longos[$rotuloCampo] = $valorCampo; } else { $curtos[$rotuloCampo] = $valorCampo; }
                    }
                @endphp
                <div class="lista-ficha">
                    <div class="lista-ficha-topo"><span class="lista-ficha-ordem">{{ $loop->iteration }}</span> <span class="lista-ficha-k">{{ $rotuloTopo }}</span> <span class="semi">{{ $registro[$rotuloTopo] }}</span></div>
                    @if($curtos)
                        <table class="lista-ficha-campos">
                            @foreach(array_chunk($curtos, 3, true) as $trio)
                                <tr>
                                    @foreach($trio as $rotuloCampo => $valorCampo)
                                        <td><div class="k">{{ $rotuloCampo }}</div><div class="v">{{ $valorCampo }}</div></td>
                                    @endforeach
                                    @for($vazio = count($trio); $vazio < 3; $vazio++)<td></td>@endfor
                                </tr>
                            @endforeach
                        </table>
                    @endif
                    @foreach($longos as $rotuloCampo => $valorCampo)
                        <div class="lista-ficha-longo"><div class="k">{{ $rotuloCampo }}</div><div class="v">{{ $valorCampo }}</div></div>
                    @endforeach
                </div>
            @endforeach
        @else
            @foreach($estrutura['linhas'] as $linha)
                <div class="resultado-lista-item" @if($alerta) style="border-left:3pt solid #dc2626; background-color:#fef2f2; font-family:'InterSemi','Inter',sans-serif;" @endif>{{ $linha }}</div>
            @endforeach
        @endif
