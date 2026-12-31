@php
    use App\Services\Relatorios\Conhecer\AchadosConhecer;
    use App\Services\Relatorios\Conhecer\DesenhoConhecer;
    use App\Services\Relatorios\Conhecer\PdfConhecer;
    use App\Support\Pdf\QrPontos;
    use App\Support\Pdf\TextoComprovante;

    $cor = ['ok' => '#1a4fd0', 'conferir' => '#7a4b00', 'sem' => '#45536a', 'parar' => '#ffffff'];
    $etiqueta = fn (string $tom, string $texto) => '<span class="etiqueta et-'.$tom.'"><img src="'.DesenhoConhecer::sinal($tom, $cor[$tom]).'" alt="">'.e($texto).'</span>';
    // Página da prova: o registro é folha nossa; os originais vêm juntos no fim, na ordem do índice.
    $prova = function (string $chave) use ($provas, $paginaDe) {
        $p = $provas[$chave] ?? null;

        return match (true) {
            $p === null => 'Sem Comprovante',
            isset($p['registro'], $p['depois']) => 'Comprovante '.($paginaDe['anexos'] + $p['depois']).', Registro '.$paginaDe['registro'],
            isset($p['registro']) => 'Registro, Pág. '.$paginaDe['registro'],
            default => 'Comprovante, Pág. '.($paginaDe['anexos'] + $p['depois']),
        };
    };
@endphp

@if ($tipo !== 'capa')
    <div class="cabeca">
        <table><tr>
            <td style="width: 520px"><b>{{ $titulo }}</b>, {{ DesenhoConhecer::cabe($nome, 370, 14.67) }}</td>
            <td style="text-align: right"><img src="{{ $logoOficial }}" alt="OficialData" height="22"></td>
        </tr></table>
    </div>
@endif

@switch($tipo)
@case('capa')
    <div class="bloco" style="top: 0; height: {{ $capa['yFaixa'] }}px">
        <table><tr>
            <td style="width: 460px">
                <div style="font-size: {{ $capa['px'] }}px; line-height: {{ $capa['entre'] }}px; font-weight: 700">{{ $capa['nome'] }}</div>
                <div class="mono sub" style="font-size: 14px; line-height: 18px">{{ $capa['documento'] }}</div>
            </td>
            <td style="text-align: right"><img src="{{ $logoOficial }}" alt="OficialData" height="34"></td>
        </tr></table>
    </div>

    @php
        [$fundo, $letra] = ['ok' => ['#1a4fd0', '#ffffff'], 'conferir' => ['#ffc62e', '#0e1a2b'], 'sem' => ['#41526e', '#ffffff'], 'parar' => ['#c9362a', '#ffffff']][$capa['visual']];
    @endphp
    <div class="bloco" style="top: {{ $capa['yFaixa'] }}px; height: {{ $capa['faixa'] }}px; border-radius: 18px; background-color: {{ $fundo }}; color: {{ $letra }}">
        <img src="{{ DesenhoConhecer::bola($capa['visual'], '#ffffff', $capa['visual'] === 'conferir' ? '#0e1a2b' : $fundo, $capa['visual'] === 'conferir' ? 'lupa' : null) }}" alt="" width="70" height="70" style="position: absolute; left: 24px; top: {{ ($capa['faixa'] - 70) / 2 }}px">
        <div style="position: absolute; left: 116px; top: 18px; width: 540px">
            <div style="font-size: 15px; line-height: 20px; font-weight: 600">{{ $capa['pergunta'] }}</div>
            <div style="font-size: 36px; line-height: 40px; font-weight: 700">{{ $capa['resposta']['rotulo'] }}</div>
            <div style="font-size: 16px; line-height: 21px">{{ $capa['resposta']['frase'] }}</div>
        </div>
    </div>

    <div class="bloco" style="top: {{ $capa['yFigura'] }}px; height: {{ $capa['alturaFigura'] }}px">
        <img src="{{ $capa['figura'] }}" alt="" style="position: absolute; left: 0; top: 0; width: {{ $capa['larguraFigura'] }}px; height: {{ $capa['alturaFigura'] }}px">
        @foreach ($capa['perguntas'] as $p)
            <div style="position: absolute; left: {{ $capa['larguraFigura'] * .85 }}px; top: {{ $p['meio'] - 1 }}px; width: {{ 230 - $capa['larguraFigura'] * .85 }}px; height: 2px; background-color: #c9d5ea"></div>
            <div style="position: absolute; left: 240px; top: {{ $p['meio'] - ($p['px'] === 18 ? 20 : 17) }}px; width: 340px">
                <div class="sub" style="font-size: {{ $p['px'] === 18 ? 14 : 13 }}px; line-height: {{ $p['px'] === 18 ? 17 : 15 }}px">{{ $p['pergunta'] }}</div>
                <div style="font-size: {{ $p['px'] }}px; line-height: {{ $p['px'] === 18 ? 22 : 18 }}px; font-weight: 700">{{ $p['resposta'] }}</div>
            </div>
            <img src="{{ DesenhoConhecer::bola($p['tom']) }}" alt="" width="28" height="28" style="position: absolute; left: 594px; top: {{ $p['meio'] - 14 }}px">
            <div class="p12 sub" style="position: absolute; left: 632px; top: {{ $p['meio'] - 7 }}px; width: 50px; text-align: right">Pág. {{ $p['pagina'] }}</div>
        @endforeach
    </div>

    @if ($capa['tarefas'])
        <div class="bloco" style="top: {{ $capa['yLista'] }}px; height: {{ 32 + $capa['linha'] * count($capa['tarefas']) }}px">
            <h2 style="height: 31px">Próximos Passos</h2>
            <table class="linhado">
                @foreach ($capa['tarefas'] as $t)
                    <tr>
                        <td style="width: 54px; height: {{ $capa['linha'] - 1 }}px"><img src="{{ DesenhoConhecer::categoria($t['parte']) }}" alt="" width="40" height="42"></td>
                        <td><div style="font-size: 16px; line-height: 19px; font-weight: 700">{{ $t['titulo'] }}</div><div class="{{ $capa['linha'] < 60 ? 'p12' : 'p13' }} sub">{{ PdfConhecer::passo($t, $paginaDe, $capa['linha'] < 60 ? 12 : 13) }}</div></td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    @if ($capa['certos'])
        <div class="bloco" style="top: {{ $capa['yCertos'] }}px; height: {{ 32 + 46 * ceil(count($capa['certos']) / 2) }}px">
            <h2 style="height: 31px">O Que Já Está Certo</h2>
            <table class="linhado">
                @foreach (array_chunk($capa['certos'], 2) as $par)
                    <tr>
                        @foreach ([$par[0], $par[1] ?? null] as $c)
                            <td style="width: 34px; height: 45px">@if ($c)<img src="{{ DesenhoConhecer::bola('ok') }}" alt="" width="24" height="24">@endif</td>
                            <td style="width: 307px">@if ($c)<div style="font-size: 14.67px; line-height: 17px; font-weight: 600">{{ $c['titulo'] }}</div><div class="p12 sub">{{ $c['texto'] }}</div>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="bloco painel" style="top: {{ $capa['yRodape'] }}px; height: 100px">
        <div style="position: absolute; left: 14px; top: 10px; width: 80px; height: 80px; border-radius: 8px; background-color: #ffffff"><img src="data:image/svg+xml;base64,{{ base64_encode(QrPontos::svg($capa['url'])) }}" alt="Código QR para conferir este PDF" width="72" height="72" style="margin: 4px"></div>
        <div style="position: absolute; left: 112px; top: 24px; width: 330px">
            <div style="font-size: 15px; font-weight: 700">Confira Este PDF</div>
            <a href="{{ $capa['url'] }}" class="mono" style="font-size: 12px; line-height: 16px">{{ preg_replace('#^https?://#', '', $capa['url']) }}</a>
        </div>
        <div style="position: absolute; left: 452px; top: 38px; width: 212px; text-align: right; line-height: 24px"><b style="font-size: 20px">{{ $capa['totais']['responderam'] }} de {{ $capa['totais']['total'] }}</b> fontes responderam</div>
    </div>
    @break

@case('credito-reunido')
    <div style="position: absolute; left: 0; width: 682px; top: 58px">
        @include('reports.relatorio._credito-reunido', ['reunido' => $reunido, 'totalCredores' => $totalCredores, 'continua' => $continua])
    </div>
    @break
@case('blocos')
    @foreach ($blocos as $bloco)
        @php $d = $bloco['d']; @endphp
        <div class="bloco{{ $bloco['tipo'] === 'resumo' ? ' painel' : '' }}" style="top: {{ $bloco['topo'] }}px; height: {{ $bloco['altura'] }}px">
        @switch($bloco['tipo'])
        @case('resumo')
            @foreach ($d['campos'] as $rotulo => $valor)
                <div style="position: absolute; left: {{ 18 + 164 * $loop->index }}px; top: 13px; width: 156px">
                    <div class="p13 sub">{{ $rotulo }}</div>
                    <div style="font-size: 15px; line-height: 22px; font-weight: 700">{{ $valor }}</div>
                </div>
            @endforeach
            @break

        @case('cadeia')
            <h2>{{ $d['titulo'] }}@if ($d['cortou'])<span class="p12 sub" style="font-weight: 400">, Relação Completa na Pág. {{ $paginaDe['pessoas'] }}</span>@endif</h2>
            @if ($d['vazio'])
                <div class="sub" style="margin-top: 6px">{{ $d['vazio'] }}</div>
            @else
                <img src="{{ $d['desenho']['linhas'] }}" alt="" style="position: absolute; left: 0; top: 30px; width: 682px; height: {{ $d['alturaDesenho'] }}px">
                @foreach ($d['desenho']['nos'] as $no)
                    <div class="sigla{{ $no['tipo'] === 'mais' ? ' mais' : ($no['atencao'] ? ' atencao' : '') }}" style="position: absolute; left: {{ $no['x'] - 20 }}px; top: {{ 30 + $no['y'] - 20 }}px; width: 40px; height: 40px; line-height: 35px; font-size: 14px; border-radius: {{ $no['tipo'] === 'PJ' ? 11 : 20 }}px">{{ $no['sigla'] }}</div>
                    <div style="position: absolute; left: {{ $no['x'] - $no['largura'] / 2 + 4 }}px; top: {{ 30 + $no['y'] + 23 }}px; width: {{ $no['largura'] - 8 }}px; text-align: center">
                        @if ($no['nome'])<div style="font-size: 13.33px; line-height: 15px; font-weight: 600">{{ $no['nome'] }}</div>@endif
                        <div class="p12" style="color: {{ $no['atencao'] ? '#7a4b00; font-weight: 600' : '#45536a' }}">{{ $no['papel'] ?? 'Ver Relação, Pág. '.$paginaDe['pessoas'] }}</div>
                        @if ($no['documento'])<div class="mono sub p12">{{ $no['documento'] }}</div>@endif
                    </div>
                @endforeach
            @endif
            <div class="p13 sub" style="position: absolute; left: 0; top: {{ 34 + $d['alturaDesenho'] }}px; width: 682px">
                @foreach ($d['avisos'] as $aviso)<div style="line-height: 17px">{{ $aviso }}</div>@endforeach
            </div>
            @break

        @case('quadro')
            <h2>{{ $d['titulo'] }}@if ($d['fora'] > 0)<span class="p12 sub" style="font-weight: 400">, e Mais {{ $d['fora'] }} {{ $d['fora'] === 1 ? 'Nome' : 'Nomes' }} nos Registros</span>@endif @if ($d['resto'])<span class="p12 sub" style="font-weight: 400">, Mais {{ count($d['resto']) }} Para Confirmar na Pág. {{ $paginaDe['quadro'] }}</span>@endif</h2>
            <table class="linhado">
                <tr>
                    <td style="width: 196px; height: 62px; border: 0"></td>
                    @foreach ($d['colunas'] as $coluna => $chave)
                        <td style="width: 54px; border: 0; text-align: center"><div class="logo" style="margin: 0 auto 3px"><img src="{{ DesenhoConhecer::logo($chave) }}" alt=""></div><div class="p12" style="font-weight: 600">{{ $coluna }}</div></td>
                    @endforeach
                </tr>
                @foreach ($d['linhas'] as $l)
                    <tr>
                        <td style="height: 39px">
                            <table><tr>
                                <td style="border: 0; width: 38px"><div class="sigla{{ $l['atencao'] ? ' atencao' : '' }}" style="width: 28px; height: 28px; line-height: 25px; font-size: 12px; border-radius: {{ $l['tipo'] === 'PJ' ? 8 : 14 }}px">{{ $l['sigla'] }}</div></td>
                                <td style="border: 0"><div style="font-size: 13.33px; line-height: 16px; font-weight: 600">{{ $l['nome'] }}</div><div class="p12 sub">{{ $l['papel'] }}</div></td>
                            </tr></table>
                        </td>
                        @foreach ($l['celulas'] as $tom)
                            <td>@if ($tom)<div class="et-{{ $tom }}" style="margin: 0 auto; width: 26px; height: 26px; border-radius: 7px; text-align: center"><img src="{{ DesenhoConhecer::sinal($tom, $cor[$tom]) }}" alt="" width="15" height="15" style="margin-top: 5px"></div>@else<div style="margin: 0 auto; width: 12px; height: 2px; background-color: #aab6c6"></div>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
            <div class="p12 sub" style="position: absolute; left: 0; top: {{ $bloco['altura'] - 24 }}px; width: 682px; line-height: 20px">
                @foreach (['ok' => 'Não Consta', 'conferir' => 'Confirmar', 'parar' => 'Consta', 'sem' => 'Sem Resposta'] as $tom => $legenda)
                    <img src="{{ DesenhoConhecer::sinal($tom, $tom === 'parar' ? '#c9362a' : $cor[$tom]) }}" alt="" width="12" height="12" style="vertical-align: -2px"> {{ $legenda }}&nbsp;&nbsp;&nbsp;
                @endforeach
                Traço: Não Se Aplica ou Não Procurado
            </div>
            @break

        @case('confirmar')
            <h2>{{ $d['titulo'] }}@if ($d['mais'] > 0)<span class="p12 sub" style="font-weight: 400">, e Mais {{ $d['mais'] }} na Pág. {{ $paginaDe[$d['proximo']] ?? $paginaDe['detalhe'] }}</span>@endif</h2>
            @foreach ([[0, '#e8effd', $d['esquerda']], [380, '#fff0c2', $d['direita']]] as [$x, $fundo, $lado])
                <div style="position: absolute; left: {{ $x }}px; top: 32px; width: 270px; height: 92px; padding: 8px 16px; border-radius: 14px; background-color: {{ $fundo }}">
                    <div class="p13 sub" style="font-weight: 600">{{ $lado['rotulo'] }}</div>
                    <div style="font-size: 16px; line-height: 23px; font-weight: 700">{{ $lado['nome'] }}</div>
                    @if ($lado['documento'] ?? null)<div class="mono" style="font-size: 13.33px; line-height: 20px">{{ $lado['documento'] }}</div>@endif
                    <div style="font-size: 14px; line-height: 19px">{{ $lado['texto'] }}</div>
                    @if ($lado['outro'] ?? null)<div style="font-size: 14px; line-height: 19px">{{ $lado['outro'] }}</div>@endif
                </div>
            @endforeach
            <img src="{{ DesenhoConhecer::bola('conferir') }}" alt="" width="38" height="38" style="position: absolute; left: 322px; top: 54px">
            <div class="p12" style="position: absolute; left: 302px; top: 97px; width: 78px; text-align: center; font-weight: 600; color: #7a4b00">Confirmar</div>
            @break

        @case('tempo')
            <h2>{{ $d['titulo'] }}@if ($d['cortou'])<span class="p12 sub" style="font-weight: 400">, o Início e os 5 Anos Mais Recentes</span>@endif</h2>
            <div style="position: absolute; left: 0; top: 89px; width: 682px; height: 6px; border-radius: 3px; background-color: #ccd6e4"></div>
            @php $passo = 682 / count($d['pontos']); @endphp
            @foreach ($d['pontos'] as $ponto)
                <table style="position: absolute; left: {{ $passo * $loop->index }}px; top: 30px; width: {{ $passo }}px"><tr><td style="height: 48px; vertical-align: bottom; text-align: center; font-size: 13.33px; line-height: 16px; font-weight: 600">{{ $ponto['texto'] }}</td></tr></table>
                <div style="position: absolute; left: {{ $passo * ($loop->index + .5) - 11 }}px; top: 81px; width: 16px; height: 16px; border: 3px solid #ffffff; border-radius: 11px; background-color: {{ $ponto['atencao'] ? '#ffc62e' : '#1a4fd0' }}"></div>
                <div class="p13 sub" style="position: absolute; left: {{ $passo * $loop->index }}px; top: 107px; width: {{ $passo }}px; text-align: center">{{ $ponto['ano'] }}</div>
            @endforeach
            @break

        @case('credito')
            @if ($d['entregue'])
                <h2>Score de Crédito</h2>
                <div class="painel" style="position: absolute; left: 0; top: 30px; width: 682px; height: 76px">
                    <div style="position: absolute; left: 18px; top: 12px; width: 190px">
                        <div><b style="font-size: 28px; line-height: 30px">{{ $d['score'] ?? 'Sem Score' }}</b>@if ($d['score'] !== null)<span class="sub"> de 1.000</span>@endif</div>
                        @if ($d['score'] !== null)
                            <div style="margin-top: 5px; width: 170px; height: 8px; border-radius: 4px; background-color: #c9d5ea"><div style="width: {{ max(8, min(170, (int) round(170 * $d['score'] / 1000))) }}px; height: 8px; border-radius: 4px; background-color: #1a4fd0"></div></div>
                        @endif
                    </div>
                    @foreach (array_filter(['Faixa' => $d['faixa'], 'Negativações' => $d['negativacoes'], 'Valor' => $d['valor'], 'Renda Presumida' => $d['renda']]) as $rotulo => $valor)
                        <div style="position: absolute; left: {{ 216 + 116 * $loop->index }}px; top: 16px; width: 112px"><div class="p12 sub">{{ $rotulo }}</div><div style="font-size: 14px; line-height: 17px; font-weight: 700">{{ DesenhoConhecer::cabe($valor, 108, 14, 'Bold', 2) }}</div></div>
                    @endforeach
                </div>
                <div class="p12 sub" style="position: absolute; left: 0; top: 110px; width: 682px">Base privada, só informativa. Consultado em {{ $d['em'] ?? 'data não informada' }}.</div>
            @else
                <h2>O Crédito Não Foi Entregue</h2>
                <div style="margin-top: 4px">A base de crédito não respondeu. Sem essa resposta, não dá para dizer que o nome está limpo.@if ($d['devolvido']) <b>{{ $d['devolvido'] }} voltou para o seu saldo pelo que não foi entregue.</b>@endif</div>
            @endif
            @break

        @case('processos')
            <h2>{{ $d['titulo'] }}</h2>
            @if ($d['processos'] === [])
                <div class="sub" style="margin-top: 6px">{{ $d['texto'] }}</div>
            @else
                @php $corLado = ['cobrada' => '#ffc62e', 'autora' => '#4f83f5', 'outro' => '#a3afc0']; @endphp
                @foreach ($d['barras'] as $ano => $barra)
                    @php $base = 142; @endphp
                    <div class="p13 sub" style="position: absolute; left: {{ 46 * $loop->index }}px; top: 148px; width: 36px; text-align: center">{{ $ano }}</div>
                    @if ($barra['total'] === 0)
                        <div style="position: absolute; left: {{ 46 * $loop->index }}px; top: {{ $base - 4 }}px; width: 36px; height: 4px; border-radius: 2px; background-color: #ccd6e4"></div>
                    @else
                        @foreach ($barra['pedacos'] as $lado => $h)
                            @php $base -= $h; @endphp
                            <div style="position: absolute; left: {{ 46 * $loop->parent->index }}px; top: {{ $base }}px; width: 36px; height: {{ $h }}px; border-radius: 5px; background-color: {{ $corLado[$lado] }}"></div>
                        @endforeach
                        <div class="p12" style="position: absolute; left: {{ 46 * $loop->index }}px; top: {{ $base - 16 }}px; width: 36px; text-align: center; font-weight: 600">{{ $barra['total'] }}</div>
                    @endif
                @endforeach
                <table class="linhado" style="position: absolute; left: 248px; top: 30px; width: 434px">
                    @foreach ($d['processos'] as $p)
                        <tr>
                            <td style="width: 18px; height: 43px"><div style="width: 7px; height: 28px; border-radius: 3px; background-color: {{ $corLado[$p['lado'] ?? 'outro'] }}"></div></td>
                            <td style="width: 224px"><div style="font-size: 14px; line-height: 17px; font-weight: 600">{{ $p['titulo'] }}</div><div class="mono sub p12">{{ $p['numero'] }}</div></td>
                            <td class="p13" style="width: 82px; text-align: right">{{ $p['inicio'] }}</td>
                            <td class="p13" style="text-align: right; font-weight: 700">{{ $p['valor'] }}</td>
                        </tr>
                    @endforeach
                </table>
                @if ($d['foraDosAnos'] > 0)<div class="p12 sub" style="position: absolute; left: 0; top: 169px; width: 244px">Mais {{ number_format($d['foraDosAnos'], 0, ',', '.') }} {{ $d['barras'] ? 'de Outros Anos ou Sem Data' : 'Sem Data' }}</div>@endif
                <div class="p13 sub" style="position: absolute; left: 248px; top: 167px; width: 434px; text-align: right">Detalhe na Pág. {{ $paginaDe[$d['primeiro']] }}</div>
                @if ($d['fatias'])
                    @php $x = 0; @endphp
                    @foreach ($d['fatias'] as $lado => $fatia)
                        @php $larg = (int) round(682 * $fatia['parte'] / 100); @endphp
                        <div style="position: absolute; left: {{ $x }}px; top: 192px; width: {{ $larg - 12 }}px; height: 30px; padding-left: 12px; line-height: 29px; background-color: {{ $corLado[$lado] }}; font-size: 14px; font-weight: 700">{{ $lado === 'cobrada' ? 'Ré' : 'Autora' }}, {{ $fatia['valor'] }}</div>
                        @php $x += $larg; @endphp
                    @endforeach
                @endif
            @endif
            @break

        @case('fontes')
            <h2 style="height: 33px">{{ $d['titulo'] }}</h2>
            {{-- Posição fixa, não tabela: um rótulo comprido não pode espremer o nome das outras fontes. --}}
            @foreach (array_chunk($d['fontes'], (int) ceil(count($d['fontes']) / 2)) as $coluna)
                @foreach ($coluna as $f)
                    @php
                        $larg = (int) ceil(DesenhoConhecer::largura($f['rotulo'], 13.33, 'SemiBold')) + 38;
                    @endphp
                    <div style="position: absolute; left: {{ 351 * $loop->parent->index }}px; top: {{ 33 + 38 * $loop->index }}px; width: 331px; height: 37px; border-top: 1px solid #dce2ea">
                        <div class="logo" style="position: absolute; left: 0; top: 4px"><img src="{{ DesenhoConhecer::logo($f['chave']) }}" alt=""></div>
                        <div style="position: absolute; left: 38px; top: 3px; width: {{ 293 - $larg }}px; white-space: nowrap"><div style="font-size: 13.33px; line-height: 16px; font-weight: 600">{{ DesenhoConhecer::cabe($f['nome'], 291 - $larg, 13.33, 'SemiBold') }}</div><div class="p12 sub">{{ $prova($f['chave']) }}</div></div>
                        <div style="position: absolute; right: 0; top: 7px; width: {{ $larg + 4 }}px; text-align: right">{!! $etiqueta($f['visual'], $f['rotulo']) !!}</div>
                    </div>
                @endforeach
            @endforeach
            @break

        @case('tribunais')
            <h2 style="height: 30px">{{ $d['titulo'] }}</h2>
            @foreach ($d['lista'] as $t)
                <div class="et-{{ $t['tom'] }}" style="position: absolute; left: {{ 86 * ($loop->index % 8) }}px; top: {{ 30 + 26 * intdiv($loop->index, 8) }}px; width: 80px; height: 22px; border-radius: 6px; text-align: center; font-size: 12px; line-height: 21px; font-weight: 600"><img src="{{ DesenhoConhecer::sinal($t['tom'], $cor[$t['tom']]) }}" alt="" width="10" height="10" style="vertical-align: -1px"> {{ $t['sigla'] }}</div>
            @endforeach
            <div class="p12 sub" style="position: absolute; left: 0; top: {{ $bloco['altura'] - 24 }}px; width: 682px; line-height: 20px">
                @foreach (['ok' => 'Nenhum Processo Encontrado', 'conferir' => 'Há Processo', 'sem' => 'Não Respondeu por Completo'] as $tom => $legenda)
                    <img src="{{ DesenhoConhecer::sinal($tom, $cor[$tom]) }}" alt="" width="12" height="12" style="vertical-align: -2px"> {{ $legenda }}&nbsp;&nbsp;&nbsp;
                @endforeach
            </div>
            @break

        @case('fora')
            <h2 style="height: 30px">O Que Esta Busca Não Alcança</h2>
            @foreach ($d['textos'] as $texto)<div class="p13 sub" style="line-height: 17px; margin-bottom: 7px">{{ $texto }}</div>@endforeach
            @break

        @case('avisos')
            <h2 style="height: 29px">{{ $d['titulo'] }}</h2>
            <table class="linhado">
                @foreach ($d['avisos'] as $a)
                    <tr><td class="p13" style="width: 306px; height: 37px; padding-right: 16px; font-weight: 600">{{ $a['nome'] }}</td><td class="p13 sub">{{ $a['texto'] }}</td></tr>
                @endforeach
            </table>
            @break

        @endswitch
        </div>
    @endforeach
    @break

@case('detalhe')
    @php
        $campos = fn (array $lista, array $fora = []) => array_chunk(array_values(array_filter($lista, fn (array $c) => $c[1] !== AchadosConhecer::VAZIO && ! in_array($c[0], $fora, true))), 3);
        // Relação de partes com dezenas de nomes tomaria a página; o inteiro está no comprovante.
        $corta = fn (string $t) => mb_strlen($t) > 420 ? rtrim(mb_substr($t, 0, 420)).'…' : $t;
    @endphp
    @if ($outros)
        <h2 style="height: 30px">O Que Foi Encontrado</h2>
        @foreach ($outros as $a)
            <div class="cartao" data-parte="achado:{{ $a['chave'] }}">
                <table><tr>
                    <td><h3>{{ $a['titulo'] }}</h3><div class="p13 sub">{{ $corta($a['detalhe']) }}</div></td>
                    <td style="width: 170px; text-align: right">{!! $etiqueta($a['tom'] === 'restricao' ? 'parar' : 'conferir', $a['tom'] === 'restricao' ? 'Consta' : 'Conferir') !!}</td>
                </tr></table>
                <table class="campos">
                    @foreach ($campos($a['campos']) as $linha)
                        <tr>@foreach ([0, 1, 2] as $i)<td>@isset($linha[$i])<div class="p12 sub">{{ $linha[$i][0] }}</div><div class="p13">{{ $corta($linha[$i][1]) }}</div>@endisset</td>@endforeach</tr>
                    @endforeach
                </table>
            </div>
        @endforeach
        @if ($totalOutros > count($outros))<p class="sub">Mostramos {{ count($outros) }} de {{ $totalOutros }} registros. Os outros estão nos comprovantes.</p>@endif
    @endif

    @if ($registrosCredito)
        <h2 style="height: 30px; margin-top: 18px">Registros do Crédito<span class="p12 sub" style="font-weight: 400">, {{ $totalCredito > count($registrosCredito) ? count($registrosCredito).' de '.$totalCredito.', ' : '' }}Base Privada, Só Informativa</span></h2>
        <table class="relacao">
            <thead><tr><th>Informante</th><th style="width: 110px">Data</th><th style="width: 150px">Local</th><th style="width: 110px; text-align: right">Valor</th></tr></thead>
            @foreach ($registrosCredito as $c)
                <tr>
                    <td>{{ $c['informante'] ?? 'Não Informado' }}</td>
                    <td>{{ TextoComprovante::data($c['data_debito'] ?? $c['data_disponibilizacao'] ?? null) ?? 'Não Informada' }}</td>
                    <td>{{ implode(', ', array_filter([$c['praca'] ?? null, $c['uf'] ?? null])) ?: 'Não Informado' }}</td>
                    <td style="text-align: right; font-weight: 700">{{ TextoComprovante::reais($c['valor'] ?? null) ?? 'Não Informado' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($processos)
        <h2 style="height: 30px; margin-top: {{ $outros || $registrosCredito ? 18 : 0 }}px">{{ $totalProcessos === 1 ? 'O Processo' : 'Os Processos' }}</h2>
        @if ($totalProcessos > count($processos))<p class="sub" style="margin: 0 0 10px">Mostramos {{ count($processos) }} de {{ number_format($totalProcessos, 0, ',', '.') }} processos lidos, primeiro os que são contra {{ str_contains($titulo, 'Empresa') ? 'a empresa' : 'a pessoa' }}. Ficaram de fora {{ number_format($totalProcessos - count($processos), 0, ',', '.') }}.</p>@endif
        @foreach ($processos as $p)
            <div class="cartao" data-parte="achado:{{ $p['chave'] }}">
                <table><tr>
                    <td><h3>{{ $p['mapa']['Classe'] !== AchadosConhecer::VAZIO ? $corta($p['mapa']['Classe']) : 'Processo' }}</h3><div class="mono sub p13">{{ $p['mapa']['Número'] !== AchadosConhecer::VAZIO ? $p['mapa']['Número'] : 'Número Não Informado' }}</div></td>
                    <td style="width: 210px; text-align: right">{!! $etiqueta($p['lado'] === 'autora' ? 'ok' : ($p['lado'] === null ? 'sem' : 'conferir'), $p['titulo']) !!}</td>
                </tr></table>
                <table class="campos">
                    @foreach ($campos($p['campos'], ['Número', 'Classe', 'Partes', 'Última Movimentação']) as $linha)
                        <tr>@foreach ([0, 1, 2] as $i)<td>@isset($linha[$i])<div class="p12 sub">{{ $linha[$i][0] }}</div><div class="p13">{{ $corta($linha[$i][1]) }}</div>@endisset</td>@endforeach</tr>
                    @endforeach
                </table>
                @foreach (['Partes', 'Última Movimentação'] as $campo)
                    @if ($p['mapa'][$campo] !== AchadosConhecer::VAZIO)<div class="p13" style="margin-top: 4px"><span class="sub">{{ $campo }}:</span> {{ $corta($p['mapa'][$campo]) }}</div>@endif
                @endforeach
            </div>
        @endforeach
    @endif
    @break

@case('pessoas')
    <h2 style="height: 30px">{{ $cadeia ? 'Todas as Pessoas e Empresas da Cadeia' : 'Todas as Empresas Desta Pessoa' }}</h2>
    <table class="relacao">
        <thead><tr><th style="width: 196px">Nome</th><th style="width: 142px">{{ $cadeia ? 'CPF ou CNPJ' : 'CNPJ' }}</th><th style="width: 124px">Papel</th><th style="width: 76px">Entrada</th><th>{{ $cadeia ? 'Por Meio de' : 'Situação' }}</th></tr></thead>
        @foreach ($cadeia['pessoas'] ?? [] as $p)
            <tr>
                <td style="font-weight: 600">{{ TextoComprovante::nome($p['nome']) }}</td><td class="mono">{{ $p['mascara'] ?? 'Não Informado' }}</td><td>{{ $p['qualificacao'] ?? 'Sócio' }}</td><td>{{ $p['entrada'] ?? 'Sem Data' }}</td>
                <td>{{ implode(' > ', array_map(TextoComprovante::nome(...), array_slice((array) ($p['caminho'] ?? []), 1))) ?: 'Direto' }}</td>
            </tr>
        @endforeach
        @foreach ($cadeia['empresas'] ?? [] as $e)
            <tr><td style="font-weight: 600">{{ TextoComprovante::nome($e['nome']) }}</td><td class="mono">{{ $e['cnpj'] }}</td><td>Empresa Sócia{{ filled($e['situacao'] ?? null) ? ', '.TextoComprovante::nome((string) $e['situacao']) : '' }}</td><td>Sem Data</td><td>{{ $vias[$e['nome']] }}</td></tr>
        @endforeach
        @foreach ($empresas as $e)
            <tr><td style="font-weight: 600">{{ TextoComprovante::nome($e['nome']) }}</td><td class="mono">{{ $e['cnpj'] ?: 'Não Informado' }}</td><td>{{ $e['qualificacao'] ?? 'Sócio' }}</td><td>{{ $e['entrada'] ?? 'Sem Data' }}</td>
                <td>{{ $e['encerrada'] ? 'Encerrada' : (TextoComprovante::nome((string) ($e['situacao'] ?? '')) ?: 'Não Informada') }}</td></tr>
        @endforeach
    </table>
    @break

@case('registro')
    <h2 style="height: 28px">Registro da Busca</h2>
    <div style="margin-bottom: 14px">Estas fontes publicam uma lista, não uma certidão. Este é o registro da nossa busca no arquivo oficial de cada uma.</div>
    {{-- São no máximo sete listas: a tabela inteira cabe nesta primeira página, que é a que o índice aponta. --}}
    <table class="registro">
        <tr><th style="width: 38px"></th><th style="width: 178px">Lista e Quem Publica</th><th style="width: 104px">Arquivo Oficial</th><th style="width: 72px">Versão</th><th style="width: 114px">Consulta</th><th style="text-align: right">Resultado</th></tr>
        @foreach ($registros as $chave => $l)
            <tr>
                <td rowspan="2" style="vertical-align: middle"><div class="logo"><img src="{{ DesenhoConhecer::logo($chave) }}" alt=""></div></td>
                <td><b>{{ $l['nome'] }}</b><div class="p12 sub">{{ $l['publica'] }}</div></td>
                <td class="p12">{{ $l['arquivos'] }}</td>
                <td>{{ $l['versao'] }}</td>
                <td class="p12">{{ $l['em'] }}@if ($l['emSocios'])<br>Sócios {{ $l['emSocios'] }}@endif</td>
                <td style="text-align: right">{!! $etiqueta($l['visual'], $l['resultado']) !!}</td>
            </tr>
            <tr><td colspan="5" class="p12" style="border: 0; padding-top: 0"><a href="{{ $l['site'] }}">{{ $l['site'] }}</a></td></tr>
        @endforeach
    </table>

    {{-- Poucos nomes ficam juntos; muitos começam em página nova, para o cabeçalho não ficar sozinho no pé desta. --}}
    <div style="{{ count($nomes) > 6 ? 'page-break-before: always' : 'page-break-inside: avoid; margin-top: 20px' }}">
    <h2 style="height: 26px">Nomes Procurados</h2>
    <div class="p12 sub" style="margin-bottom: 6px"><img src="{{ DesenhoConhecer::sinal('ok', $cor['ok']) }}" alt="" width="12" height="12" style="vertical-align: -1px"> Não Está na Lista&nbsp;&nbsp;&nbsp; Traço: Fora da Nossa Busca Nesta Lista</div>
    <table class="relacao quem">
        <thead><tr><th>Nome</th>@foreach ($registros as $l)<th style="width: 65px; text-align: center">{{ $l['coluna'] }}</th>@endforeach</tr></thead>
        @foreach ($nomes as $i => $n)
            @if (array_filter($registros, fn (array $l) => isset($l['nomes'][$i])))
                <tr>
                    <td><div style="font-weight: 600">{{ $n['nome'] }}</div>@if ($n['documento'])<div class="mono sub">{{ $n['documento'] }}</div>@endif</td>
                    @foreach ($registros as $l)
                        <td class="p12" style="text-align: center; font-weight: 600">
                            @if (! isset($l['nomes'][$i]))<div style="margin: 7px auto 0; width: 12px; height: 2px; background-color: #aab6c6"></div>
                            @elseif ($l['nomes'][$i]['visual'] === 'ok')<img src="{{ DesenhoConhecer::sinal('ok', $cor['ok']) }}" alt="Não Está na Lista" width="16" height="16">
                            @else<div class="et-{{ $l['nomes'][$i]['visual'] }}" style="margin: 0 1px; border-radius: 6px; padding: 2px 0">{{ $l['nomes'][$i]['visual'] === 'conferir' ? 'Confirmar' : $l['nomes'][$i]['rotulo'] }}</div>@endif
                        </td>
                    @endforeach
                </tr>
            @endif
        @endforeach
    </table>
    </div>
    @break
@endswitch
