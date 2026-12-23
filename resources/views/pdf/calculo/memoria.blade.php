@php
    // As remissões ("Pág. 3") só se conhecem depois de medir as partes: o Documento devolve onde cada uma começa.
    $inicioLista = ($paginaDe['continuacao'] ?? 2) + ($blocos[0]['pagina'] ?? 0);
    $trocaCalculo = fn (string $texto, int $paginaBloco = 0) => preg_replace_callback(
        '/\{(continuacao|bens|pagina[+-]1|anexo:(\d+)(?:-(\d+))?)\}/',
        fn ($m) => match (true) {
            $m[1] === 'continuacao' => (string) $inicioLista,
            $m[1] === 'bens' => (string) ($paginaDe['bens'] ?? 3),
            $m[1] === 'pagina+1' => (string) ($paginaBloco + 1),
            $m[1] === 'pagina-1' => (string) ($paginaBloco - 1),
            default => (function () use ($m, $paginaDe) {
                $de = ($paginaDe['anexos'] ?? 4) + (int) $m[2];
                $ate = isset($m[3]) ? ($paginaDe['anexos'] ?? 4) + (int) $m[3] : $de;

                return $ate === $de ? (string) $de : ($ate === $de + 1 ? "$de e $ate" : "$de a $ate");
            })(),
        },
        $texto,
    );
    $comSoma ??= false;
    $ressalvasNaP1 ??= 3;
    $partesNaP1 ??= true;
@endphp
@if ($folha === 'p1')
    @include('pdf._topo')
    <div class="caixa inteiro">
        <table>
            <tr>
                <td>
                    @include('pdf._pilula', ['texto' => $especie['pilula']])
                    <div class="apoio" style="margin-top: 8px">Processo</div>
                    <div class="numero-processo">{{ $caixa['numero'] ?? 'Não Informado' }}</div>
                    @if ($caixa['orgao'] && count($caixa['partes']) < 3)
                        <div class="orgao">{{ $caixa['orgao'] }}</div>
                    @endif
                </td>
                @if ($caixa['orgao'] && count($caixa['partes']) >= 3)
                    {{-- Com as partes em tabela, a vara ocupa o lado da caixa. --}}
                    <td class="lado orgao" style="vertical-align: middle; border-left: 0">{{ $caixa['orgao'] }}</td>
                @elseif ($caixa['partes'] && count($caixa['partes']) < 3)
                    <td class="lado">
                        @foreach ($caixa['partes'] as $pessoa)
                            <div style="{{ $loop->first ? '' : 'margin-top: 12px' }}">
                                <div class="apoio">{{ $pessoa['papel'] }}</div>
                                <div class="nome-parte">{{ $pessoa['nome'] }}</div>
                                @if ($pessoa['documento'])
                                    <div class="doc">{{ $pessoa['documento'] }}</div>
                                @endif
                            </div>
                        @endforeach
                    </td>
                @endif
            </tr>
        </table>
    </div>
    @if (count($caixa['partes']) >= 3 && ! $partesNaP1)
        <div class="apoio" style="margin-top: 8px">{{ count($caixa['partes']) }} Partes, Lista Completa na Página {{ $paginaDe['continuacao'] ?? 2 }}</div>
    @elseif (count($caixa['partes']) >= 3)
        <table class="demo partes" style="margin-top: 12px">
            <thead><tr><th style="width: 76px">Polo</th><th>Nome</th><th style="width: 174px">CPF ou CNPJ</th></tr></thead>
            <tbody>
                @foreach (array_slice($caixa['partes'], 0, 6) as $pessoa)
                    <tr>
                        <td class="cinza">{{ $pessoa['papel'] }}</td>
                        <td style="font-weight: 600">{{ $pessoa['nome'] }}</td>
                        <td><span class="m">{{ $pessoa['documento'] ?? '-' }}</span></td>
                    </tr>
                @endforeach
                @if (count($caixa['partes']) > 6)
                    <tr><td></td><td colspan="2" class="cinza">Mais {{ count($caixa['partes']) - 6 }} Partes na Página {{ $paginaDe['continuacao'] ?? 2 }}</td></tr>
                @endif
            </tbody>
        </table>
    @endif
    @include('pdf.calculo._total')
    @foreach (array_slice($ressalvas, 0, $ressalvasNaP1) as $ressalva)
        @include('pdf._ressalva', ['texto' => $ressalva['texto'], 'rotuloRessalva' => $ressalva['rotulo']])
    @endforeach
@elseif ($folha === 'continuacao')
    <div class="cabecalho-repetido">@include('pdf._topo', ['paginaAtual' => max(2, $paginaAtual)])</div>
    @if ($partesNaContinuacao)
        @include('pdf._secao', ['titulo' => 'Partes do Processo', 'icone' => 'pessoas'])
        <table class="demo partes">
            <thead><tr><th style="width: 76px">Polo</th><th>Nome</th><th style="width: 174px">CPF ou CNPJ</th></tr></thead>
            <tbody>
                @foreach ($caixa['partes'] as $pessoa)
                    <tr>
                        <td class="cinza">{{ $pessoa['papel'] }}</td>
                        <td style="font-weight: 600">{{ $pessoa['nome'] }}</td>
                        <td><span class="m">{{ $pessoa['documento'] ?? '-' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif
@if ($folha === 'p1' ? $comCriterios : ($folha === 'continuacao' && ! $criteriosNaP1))
    @include('pdf._secao', ['titulo' => 'Critérios do Cálculo', 'icone' => 'lista', 'notaSecao' => $criterios['nota']])
    <table class="criterios inteiro">
        @foreach (array_chunk($criterios['itens'], 3) as $trioCriterios)
            <tr>
                @foreach ($trioCriterios as $criterio)
                    <td>
                        <div class="apoio">{{ $criterio['rotulo'] }}@if ($criterio['inciso'])<span class="inciso">{{ $criterio['inciso'] }}</span>@endif</div>
                        <div class="valor">{{ $trocaCalculo($criterio['valor']) }}</div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endif
@if ($folha === 'p1')
    @include('pdf._secao', ['titulo' => 'Demonstrativo do Débito', 'icone' => 'recibo', 'notaSecao' => $trocaCalculo($demonstrativo['nota'] ?? '')])
    @include('pdf.calculo._tabela', ['tabelaCalculo' => $demonstrativo])
    @include('pdf._procedencia', $prova)
@endif
@if ($folha === 'continuacao')
    @if (count($ressalvas) > $ressalvasNaP1)
        @include('pdf._secao', ['titulo' => 'Ressalvas', 'icone' => 'alerta'])
        @foreach (array_slice($ressalvas, $ressalvasNaP1) as $ressalva)
            @include('pdf._ressalva', ['texto' => $ressalva['texto'], 'rotuloRessalva' => $ressalva['rotulo']])
        @endforeach
    @endif
    @if ($linhaIndices)
        <div class="inteiro">
            @include('pdf._secao', ['titulo' => 'Linha dos Índices', 'icone' => 'historico', 'notaSecao' => 'Qual Regra Vale em Cada Período'])
            <table>
                @foreach (['Correção' => 'correcao', 'Juros' => 'juros'] as $rotuloFaixa => $chaveFaixa)
                    <tr>
                        <td style="width: 90px; height: 32px; font-size: 13px; font-weight: 600; vertical-align: middle">{{ $rotuloFaixa }}</td>
                        <td>
                            <div style="position: relative; height: 26px; width: 560px">
                                @foreach ($linhaIndices[$chaveFaixa] as $faixa)
                                    <div class="faixa" style="left: {{ $faixa['esquerda'] }}px; width: {{ max(0, $faixa['largura'] - 8) }}px; background-color: {{ $faixa['escura'] ? '#45536a' : '#7e8b9d' }}">{{ $faixa['cabe'] ? $faixa['rotulo'] : '' }}</div>
                                @endforeach
                                @if ($chaveFaixa === 'correcao' && $linhaIndices['hachura'])
                                    <img src="{{ $linhaIndices['hachura']['svg'] }}" alt="" style="position: absolute; top: 0; left: {{ $linhaIndices['hachura']['esquerda'] }}px; width: {{ $linhaIndices['hachura']['largura'] }}px; height: 24px">
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                <tr>
                    <td></td>
                    <td>
                        <div style="position: relative; height: 24px; width: 560px">
                            @foreach ($linhaIndices['anos'] as $ano)
                                <div class="ano" style="left: {{ $ano['esquerda'] }}px">{{ $ano['ano'] }}</div>
                            @endforeach
                        </div>
                    </td>
                </tr>
            </table>
            @foreach (array_merge($linhaIndices['correcao'], $linhaIndices['juros']) as $faixa)
                @unless ($faixa['cabe'])
                    <div class="apoio">{{ $faixa['rotulo'] }}</div>
                @endunless
            @endforeach
            <div class="apoio" style="margin-top: 8px">
                @if ($linhaIndices['hachura'])
                    <img src="{{ $linhaIndices['hachura']['amostra'] }}" alt="" width="16" height="12" style="vertical-align: middle; margin-right: 4px">Mês Sem Índice Publicado
                @endif
                @if ($linhaIndices['legenda'])
                    <span style="margin-left: {{ $linhaIndices['hachura'] ? 16 : 0 }}px">{{ $linhaIndices['legenda'] }}</span>
                @endif
            </div>
        </div>
    @endif
    @foreach ($blocos as $blocoLista)
        @if ($blocoLista['primeiro'])
            <div style="{{ $blocoLista['novaPagina'] ? 'page-break-before: always' : '' }}">
                @include('pdf._secao', ['titulo' => 'Demonstrativo Completo', 'icone' => 'recibo', 'notaSecao' => number_format($quantidade, 0, ',', '.').' Lançamentos, '.$blocoLista['de'].' a '.$blocoLista['ate'].' Nesta Página'])
            </div>
        @endif
        @include('pdf.calculo._tabela', [
            'tabelaCalculo' => ['novaPagina' => ! $blocoLista['primeiro']] + $blocoLista,
            'trocaCalculo' => fn (string $texto) => $trocaCalculo($texto, $inicioLista + $loop->index),
        ])
        @if ($loop->last && $recorte)
            <div class="apoio" style="margin-top: 8px"><strong>Fim do Recorte, {{ number_format($recorte['exibidos'], 0, ',', '.') }} de {{ number_format($recorte['total'], 0, ',', '.') }}.</strong> O total conta todos os lançamentos.</div>
        @endif
    @endforeach
    @if ($datas)
        <div class="inteiro">
            @include('pdf._secao', ['titulo' => 'Datas do Processo', 'icone' => 'relogio', 'notaSecao' => 'Cada Uma Começa uma Conta'])
            @foreach (array_chunk($datas, 6) as $fileira)
                <table style="margin-top: {{ $loop->first ? 0 : 12 }}px">
                    <tr>
                        @foreach ($fileira as $marco)
                            <td class="marco" style="width: 113px">
                                <img src="{{ $pontos[$marco['andamento'] ? 'cheio' : 'vazado'][$loop->last ? 1 : 0] }}" alt="" width="113" height="14" style="display: block">
                                <div class="m" style="margin-top: 6px; font: 600 12px/16px IBMPlexMono">{{ $marco['data'] }}</div>
                                <div style="font-size: 13px; line-height: 16px; font-weight: 600; margin-top: 2px">{{ $marco['rotulo'] }}</div>
                                <div class="comeca">Começa: {{ implode('; ', $marco['comeca']) }}</div>
                            </td>
                        @endforeach
                        @for ($vazio = count($fileira); $vazio < 6; $vazio++)
                            <td style="width: 113px"></td>
                        @endfor
                    </tr>
                </table>
            @endforeach
            <div class="apoio" style="margin-top: 12px">
                <img src="{{ $pontos['cheio'][2] }}" alt="" width="14" height="14" style="vertical-align: middle"> Lida dos Andamentos
                <img src="{{ $pontos['vazado'][2] }}" alt="" width="14" height="14" style="vertical-align: middle; margin-left: 16px"> Informada no Cálculo
            </div>
        </div>
    @endif
    @if ($contas)
        @include('pdf._secao', ['titulo' => 'Como Cada Valor Foi Calculado', 'icone' => 'dinheiro', 'notaSecao' => 'Para o Perito Refazer a Conta'])
        @foreach ($contas as $conta)
            <div class="conta inteiro">
                <table>
                    <tr class="topo-conta">
                        <td colspan="2"><span class="cinza" style="margin-right: 6px">{{ $conta['n'] }}</span><strong>{{ $conta['nome'] }}</strong><span class="apoio" style="margin-left: 8px">{{ $conta['cabecalho'] }}</span></td>
                        <td style="width: 200px; text-align: right"><span class="apoio" style="margin-right: 6px">Atualizado</span><span class="m">{{ $conta['atualizado'] }}</span></td>
                    </tr>
                    @foreach (['Correção' => 'correcao', 'Juros' => 'juros'] as $rotuloConta => $chaveConta)
                        <tr class="linha-conta">
                            <td class="apoio" style="width: 76px; font-weight: 600">{{ $rotuloConta }}</td>
                            <td>
                                <div style="font-weight: 600">{{ $conta[$chaveConta]['conta'] }}</div>
                                @if ($conta[$chaveConta]['como'])
                                    <div class="apoio">{{ $conta[$chaveConta]['como'] }}</div>
                                @endif
                            </td>
                            <td style="text-align: right"><span class="m">{{ $conta[$chaveConta]['valor'] }}</span></td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endforeach
        @if ($recorteContas)
            <div class="apoio" style="margin-top: 8px"><strong>Fim do Recorte, {{ number_format($recorteContas['exibidos'], 0, ',', '.') }} de {{ number_format($recorteContas['total'], 0, ',', '.') }}.</strong> Os demais lançamentos seguem a mesma regra, e o total conta todos.</div>
        @endif
    @endif
    @if ($regras)
        <div class="inteiro">
            @include('pdf._secao', ['titulo' => 'A Regra de Cada Coluna', 'icone' => 'lista'])
            <div class="regras">
                @foreach ($regras as $rotuloRegra => $textoRegra)
                    <div><strong>{{ $rotuloRegra }}</strong> {{ $textoRegra }}</div>
                @endforeach
            </div>
        </div>
    @endif
    @if ($indices)
        <div class="inteiro">
            @include('pdf._secao', ['titulo' => 'De Onde Vêm os Índices', 'icone' => 'livro'])
            <table class="lista-fontes">
                @foreach ($indices as $fonteIndice)
                    <tr><td><div style="font-weight: 600">{{ $fonteIndice['titulo'] }}</div><div class="apoio">{{ $fonteIndice['detalhe'] }}</div></td></tr>
                @endforeach
            </table>
        </div>
    @endif
    @if ($contas && $baseLegal !== '')
        <div class="inteiro">
            @include('pdf._secao', ['titulo' => 'Base Legal', 'icone' => 'balanca'])
            <div style="font-size: 13px; line-height: 18px">{{ $baseLegal }}</div>
        </div>
    @endif
@elseif ($folha === 'bens')
    <div class="cabecalho-repetido">@include('pdf._topo', ['paginaAtual' => max(2, $paginaAtual)])</div>
    @include('pdf._secao', ['titulo' => 'Bens Passíveis de Penhora', 'icone' => 'casa', 'notaSecao' => $especie['chave'] === 'cumprimento' ? 'Art. 524, VII, do CPC' : 'Art. 798, II, c, do CPC'])
    <div class="apoio" style="font-size: 13px">Levantados no caso {{ $bens['caso'] }}{{ $bens['desde'] ? ', aberto em '.$bens['desde'] : '' }}. Aqui só os fatos: a conclusão é do advogado.</div>
    @foreach ($bens['tabelas'] as $tabelaBens)
        <div class="subtitulo">{{ $trocaCalculo($tabelaBens['titulo']) }}</div>
        @include('pdf.calculo._tabela', ['tabelaCalculo' => $tabelaBens])
        @if ($tabelaBens['rodape'] ?? null)
            <div class="apoio" style="margin-top: 8px">{{ $tabelaBens['rodape'] }}</div>
        @endif
    @endforeach
@endif
