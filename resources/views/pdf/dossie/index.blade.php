@php
    $pag = fn (?int $p) => $p ? '<span class="pag">Pág. '.$p.'</span>' : '<span class="sem-anexo">Sem Anexo</span>';
    $docDe = fn (string $d) => (strlen($d) === 11 ? 'CPF ' : 'CNPJ ').\App\Support\Documento::formatar($d);
    $ico = fn (string $nome) => \App\Support\Reports\IconePdf::uri($nome, '#7e8b9d', '1.8');
    $citacao = fn (array $paginas) => $paginas ? '<span class="citacao">(Pág. '.implode(' e ', $paginas).')</span>' : '';
@endphp
@include('pdf._topo')
@switch($parte)
    @case('capa')
        <div class="caso inteiro">
            <table>
                <tr>
                    <td style="padding-right: 24px">
                        @include('pdf._pilula', ['texto' => $caso['motivo']])
                        <div class="nome-caso">{{ \Illuminate\Support\Str::limit($caso['nome'], 34) }}</div>
                        <div class="devedor">
                            {{ $raiz['papel'] }}: <strong style="color: #0e1a2b">{{ \Illuminate\Support\Str::limit($raiz['nome'], 34) }}</strong>, <span class="mono" style="white-space: nowrap">{{ $docDe($raiz['documento']) }}</span>
                        </div>
                        @if ($caso['motivo_livre'])
                            <div class="apoio" style="margin-top: 4px">{{ $caso['motivo_livre'] }}</div>
                        @endif
                    </td>
                    <td class="grade">
                        <table>
                            <tr>
                                <td>Aberto em<div class="valor">{{ $caso['aberto_em'] ?? 'Não Informado' }}</div></td>
                                <td>Última Consulta<div class="valor">{{ $caso['ultima_consulta'] ?? 'Nenhuma' }}</div></td>
                            </tr>
                            <tr>
                                <td style="padding-bottom: 0">Pessoas e Empresas<div class="valor">{{ number_format(count($pessoas), 0, ',', '.') }}</div></td>
                                <td style="padding-bottom: 0">Consultas<div class="valor">{{ number_format($caso['consultas'], 0, ',', '.') }}</div></td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>
        @if ($recorte)
            @include('pdf._ressalva', ['rotuloRessalva' => 'Recortado', 'texto' => 'Anexamos '.number_format($recorte['exibidos'], 0, ',', '.').' de '.number_format($recorte['total'], 0, ',', '.').' comprovantes. Os demais ficam nas consultas, na plataforma.'])
        @endif
        @include('pdf._secao', ['titulo' => 'Respostas do Caso', 'icone' => 'alvo', 'notaSecao' => $respostas
            ? number_format($perguntas, 0, ',', '.').($perguntas === 1 ? ' Pergunta' : ' Perguntas').($caso['motivo'] === 'Cobrança de Dívida' ? ' da Cobrança' : ' do Caso')
            : 'Sem Consulta no Caso'])
        @if ($respostas)
            <table class="respostas">
                @foreach (array_chunk($respostas, 2) as $par)
                    <tr>
                        @foreach ($par as $r)
                            <td class="celula" style="{{ $loop->first ? 'padding-right: 6px' : 'padding-left: 6px' }}">
                                <div class="resposta">
                                    <table>
                                        <tr>
                                            <td style="width: 24px"><img src="{{ $ico($r['icone']) }}" width="16" height="16" alt=""></td>
                                            <td><span class="familia">{{ $r['titulo'] }}</span>@if ($r['comercial'])<span class="apoio" style="margin-left: 6px">Base Comercial</span>@endif</td>
                                            <td style="text-align: right">@include('pdf._selo', ['estado' => $r['selo'], 'tom' => $r['tom']])</td>
                                        </tr>
                                    </table>
                                    <div class="apoio">{{ $r['pergunta'] }}</div>
                                    <div class="fato">{{ $r['fato'] }}</div>
                                    <table>
                                        <tr>
                                            <td><div class="apoio detalhe" style="width: 220px">{{ \Illuminate\Support\Str::limit($r['detalhe'], 36) }}</div></td>
                                            <td style="width: 64px; text-align: right">{!! $pag($r['pagina']) !!}</td>
                                        </tr>
                                    </table>
                                </div>
                            </td>
                        @endforeach
                        @if (count($par) === 1)
                            <td class="celula" style="padding-left: 6px"></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        @else
            <div class="apoio">O caso ainda não tem consulta para {{ $raiz['nome'] }}. As lacunas estão na página {{ $paginaLacunas }}.</div>
        @endif
        @if ($comSintese)
            @include('pdf._secao', ['titulo' => 'Síntese do Caso', 'icone' => 'livro', 'notaSecao' => 'Escrita com IA'.($leitura['revisada'] ? '' : ', Não Revisada')])
            <div class="quadro-ia inteiro">
                <div class="texto">
                    @foreach ($sintese as $frase)
                        {{ $frase['texto'] }} {!! $citacao($frase['paginas']) !!}
                    @endforeach
                </div>
                <div class="apoio" style="margin-top: 8px">
                    @if ($leitura['revisada'])
                        Revisada por {{ $leitura['revisada']['por'] }} em {{ $leitura['revisada']['em'] }}.
                    @else
                        <strong style="color: #8a5a00">Não Revisada.</strong> Ninguém conferiu este texto antes da exportação.
                    @endif
                    {{ match ($leitura['conferidos']) { 0 => 'O texto não cita números.', 1 => 'O número do texto foi conferido contra o dossiê.', default => 'Os '.number_format($leitura['conferidos'], 0, ',', '.').' números do texto foram conferidos contra o dossiê.' } }}
                </div>
            </div>
        @else
            @include('pdf.dossie._atencao', ['limiteAtencao' => $recorte ? 2 : 3])
        @endif
        <div class="neste">
            <div style="font-weight: 700; margin-bottom: 8px">Neste Dossiê</div>
            @foreach ($neste as [$rotuloNeste, $paginaNeste])
                <span class="pilula">{{ $rotuloNeste }}<span class="mono">Pág. {{ $paginaNeste }}</span></span>
            @endforeach
        </div>
        @break

    @case('pessoas')
        @if ($comSintese)
            @include('pdf.dossie._atencao', ['limiteAtencao' => 3])
        @endif
        @php
            $capPessoas = $comSintese ? 3 : 6;
            $mostradas = count($pessoas) > $capPessoas ? array_slice($pessoas, 0, $capPessoas - 1) : $pessoas;
            $pf = count(array_filter($pessoas, fn ($p) => $p['tipo'] === 'PF'));
            $pj = count($pessoas) - $pf;
        @endphp
        @include('pdf._secao', ['titulo' => 'Quem Está no Caso', 'icone' => 'pessoas', 'notaSecao' => implode(' e ', array_filter([
            $pf ? $pf.($pf === 1 ? ' Pessoa' : ' Pessoas') : null, $pj ? $pj.($pj === 1 ? ' Empresa' : ' Empresas') : null]))])
        <table class="lista-dossie">
            <thead>
                <tr><th class="icone"></th><th>Nome</th><th style="width: 150px; text-align: center">No Caso</th><th style="width: 170px">O Que Achamos</th><th style="width: 64px; text-align: right">Ficha</th></tr>
            </thead>
            @foreach ($mostradas as $i => $p)
                <tr class="inteiro">
                    <td class="icone"><img src="{{ $ico($p['tipo'] === 'PF' ? 'perfil' : 'predio') }}" width="16" height="16" alt="" style="margin-top: 2px"></td>
                    <td><div class="titulo-linha" style="white-space: nowrap; overflow: hidden; width: 196px">{{ \Illuminate\Support\Str::limit($p['nome'], 24) }}</div><div class="doc">{{ $docDe($p['documento']) }}</div></td>
                    <td style="text-align: center">@include('pdf._pilula', ['texto' => \Illuminate\Support\Str::limit($p['papel'], 20, preserveWords: true)])</td>
                    <td><div style="font-weight: 600; white-space: nowrap; overflow: hidden; width: 170px">{{ \Illuminate\Support\Str::limit($p['achado'], 22) }}</div><div class="apoio" style="white-space: nowrap; overflow: hidden; width: 170px">{{ \Illuminate\Support\Str::limit($p['achado_detalhe'], 27) }}</div></td>
                    <td style="text-align: right">{!! $pag($p['pagina']) !!}</td>
                </tr>
            @endforeach
        </table>
        @if (count($mostradas) < count($pessoas))
            <div class="apoio" style="margin-top: 4px">Mais {{ number_format(count($pessoas) - count($mostradas), 0, ',', '.') }} no caso. Os comprovantes de cada uma estão nos anexos.</div>
        @endif
        @include('pdf._secao', ['titulo' => 'A Rede do Caso', 'icone' => 'equipe', 'notaSecao' => 'Como Eles Se Ligam'])
        @if ($rede['vazia'])
            <div class="apoio">Nenhum vínculo entre as pessoas do caso nas consultas feitas até aqui.</div>
        @else
            <div class="rede" style="height: {{ $rede['altura'] }}px">
                <img src="{{ $rede['svg'] }}" width="682" height="{{ $rede['altura'] }}" alt="" style="position: absolute; left: 0; top: 0">
                @foreach ($rede['linhas'] as $l)
                    @if ($l['rotulo'] !== '')
                        <div class="rotulo-linha{{ $l['atencao'] ? ' atencao' : '' }}" style="left: {{ $l['x'] }}px; top: {{ $l['y'] }}px"><span>{{ $l['rotulo'] }}</span></div>
                    @endif
                @endforeach
                @foreach ($rede['caixas'] as $c)
                    <div class="no{{ $c['atencao'] ? ' atencao' : '' }}" style="left: {{ $c['x'] }}px; top: {{ $c['y'] }}px">
                        <div class="nome-no">{{ \Illuminate\Support\Str::limit($c['nome'], 22) }}</div>
                        <div class="apoio" style="white-space: nowrap; overflow: hidden">{{ $c['sub'] }}</div>
                    </div>
                @endforeach
            </div>
            <div class="legenda">
                <span class="traco" style="margin-left: 0; border-top: 2px solid #7e8b9d"></span>Registro Oficial
                <span class="traco" style="border-top: 2px dashed #7e8b9d"></span>Base Comercial, Indício
                <span class="traco" style="border-top: 2px solid #c48a00"></span>Pede Atenção
            </div>
        @endif
        @break

    @case('patrimonio')
        @include('pdf._secao', ['titulo' => 'Patrimônio no Caso', 'icone' => 'dinheiro'])
        <div class="patrimonio inteiro">
            <table>
                <tr>
                    @foreach ($patrimonio as $item)
                        <td style="width: 33%">
                            <table>
                                <tr>
                                    <td style="width: 52px"><div class="quadradinho"><img src="{{ $ico($item['icone']) }}" width="20" height="20" alt="" style="margin-top: 10px"></div></td>
                                    <td>
                                        <div class="apoio" style="font-weight: 600">{{ $item['rotulo'] }}</div>
                                        <div class="total">{{ number_format($item['total'], 0, ',', '.') }}</div>
                                        <div class="apoio">{{ $item['detalhe'] }}</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    @endforeach
                </tr>
            </table>
        </div>
        @php($listaBens = array_slice($bens['lista'], 0, 5))
        @php($de = $raiz['papel'] === 'Parte' ? 'da ' : 'do ')
        @include('pdf._secao', ['titulo' => collect($bens['lista'])->contains('grupo', 'saiu') ? 'Bens '.$de.$raiz['papel'].' e os Que Saíram do Nome Dele' : 'Bens em Nome '.$de.$raiz['papel'], 'icone' => 'predio', 'notaSecao' => $bens['lista']
            ? (count($bens['lista']) > 5 ? '5 de '.number_format(count($bens['lista']), 0, ',', '.').' Bens' : count($bens['lista']).(count($bens['lista']) === 1 ? ' Bem' : ' Bens')).', o Que Pede Atenção Primeiro'
            : 'Nenhum Bem Encontrado'])
        @if ($listaBens)
            <table class="lista-dossie">
                <thead><tr><th class="icone"></th><th>Bem</th><th style="width: 200px">Onde</th><th style="width: 144px; text-align: center">Situação</th><th style="width: 72px; text-align: right">Página</th></tr></thead>
                @foreach ($listaBens as $b)
                    <tr class="inteiro">
                        <td class="icone"><img src="{{ $ico($b['tipo'] === 'veiculo' ? 'chave' : 'casa') }}" width="16" height="16" alt="" style="margin-top: 2px"></td>
                        <td>
                            @if ($b['placa'])<span class="placa">{{ $b['bem'] }}</span>@else<div class="titulo-linha">{{ $b['bem'] }}</div>@endif
                            @if ($b['descricao'] !== '')<div class="apoio">{{ $b['descricao'] }}</div>@endif
                        </td>
                        <td><div style="font-weight: 600">{{ $b['onde'] }}</div><div class="apoio">{{ $b['onde_detalhe'] }}</div></td>
                        <td style="text-align: center">@include('pdf._selo', ['estado' => $b['situacao'], 'tom' => $b['tom']])</td>
                        <td style="text-align: right">{!! $pag($b['pagina']) !!}</td>
                    </tr>
                @endforeach
            </table>
        @else
            <div class="apoio">As consultas do caso não acharam imóvel nem veículo em nome de {{ $raiz['nome'] }}. Isso não prova que ele não tenha bens: veja as lacunas na página {{ $paginaLacunas }}.</div>
        @endif
        @include('pdf._secao', ['titulo' => 'Linha do Tempo do Caso', 'icone' => 'relogio', 'notaSecao' => 'Só a Data do Fato, Nunca a da Consulta'])
        @if ($linha)
            <table class="tempo">
                @foreach ($linha as $e)
                    @php($corPonto = ['neutro' => '#7e8b9d', 'info' => '#1a4fd0', 'alerta' => '#c48a00', 'restricao' => '#a8251b'][$e['cor']])
                    <tr class="inteiro">
                        <td class="quando">{{ $e['data'] }}</td>
                        <td class="trilho"><div class="ponto" style="background-color: {{ $corPonto }}"></div></td>
                        <td>
                            <div class="titulo-linha">{{ $e['titulo'] }}</div>
                            <div class="apoio">{{ $e['detalhe'] }}</div>
                            @if ($e['marca'])
                                <div class="marca-tempo">@include('pdf._selo', ['estado' => $e['marca'], 'tom' => 'alerta'])</div>
                            @endif
                        </td>
                        <td style="width: 64px; text-align: right">{!! $e['pagina'] ? $pag($e['pagina']) : '' !!}</td>
                    </tr>
                @endforeach
            </table>
        @else
            <div class="apoio">As consultas do caso não trouxeram datas de fatos: abertura, sociedade, processo, transferência ou protesto.</div>
        @endif
        @break

    @case('leitura')
        <div class="faixa-ia inteiro">
            <table>
                <tr>
                    <td style="width: 28px"><img src="{{ $ico('livro') }}" width="16" height="16" alt="" style="margin-top: 2px"></td>
                    <td>
                        <div style="font-weight: 700">Esta página foi escrita com IA a partir deste dossiê.</div>
                        <div class="apoio">Não consultou nenhuma outra fonte e não é prova. Cada hipótese diz em que página se apoia e o que ela não afirma.
                            @if ($leitura['revisada']) Revisada por {{ $leitura['revisada']['por'] }} em {{ $leitura['revisada']['em'] }}. @else <strong style="color: #8a5a00">Não Revisada.</strong> @endif
                        </div>
                    </td>
                </tr>
            </table>
        </div>
        @if ($leitura['hipoteses'])
            @include('pdf._secao', ['titulo' => 'Hipóteses de Trabalho', 'icone' => 'olho', 'notaSecao' => count($leitura['hipoteses']).(count($leitura['hipoteses']) === 1 ? ' Hipótese' : ' Hipóteses').', Escrita com IA'])
            <table class="lista-dossie">
                @foreach ($leitura['hipoteses'] as $h)
                    <tr class="inteiro">
                        <td style="width: 24px; font-weight: 700">{{ $loop->iteration }}</td>
                        <td>
                            <div class="titulo-linha">{{ \Illuminate\Support\Str::limit($h['hipotese'], 110) }}</div>
                            <table class="hipotese" style="margin-top: 4px">
                                <tr><td class="rotulo-h">Base</td><td>{{ \Illuminate\Support\Str::limit($h['base'], 160) }} {!! $citacao($h['paginas']) !!}</td></tr>
                                <tr><td class="rotulo-h">Não Afirma</td><td class="apoio">{{ \Illuminate\Support\Str::limit($h['nao_afirma'], 140) }}</td></tr>
                            </table>
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif
        @if ($leitura['passos'])
            @include('pdf._secao', ['titulo' => 'Próximos Passos Sugeridos', 'icone' => 'seta', 'notaSecao' => 'Para Confirmar ou Descartar, Escrita com IA'])
            <table class="lista-dossie">
                @foreach ($leitura['passos'] as $passo)
                    <tr class="inteiro">
                        <td class="icone"><img src="{{ $ico('seta') }}" width="16" height="16" alt="" style="margin-top: 2px"></td>
                        <td style="width: 220px; font-weight: 600">{{ \Illuminate\Support\Str::limit($passo['passo'], 60) }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($passo['motivo'], 110) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        @break

    @case('lacunas')
        @if ($demaisRespostas)
            @include('pdf._secao', ['titulo' => 'Outras Respostas do Caso', 'icone' => 'alvo'])
            @foreach ($demaisRespostas as $r)
                <p><strong>{{ $r['titulo'] }}, {{ $r['fato'] }}</strong> {{ $r['detalhe'] }} {!! $pag($r['pagina']) !!}</p>
            @endforeach
        @endif
        @php($listaLacunas = array_slice($lacunas, 0, 4))
        @include('pdf._secao', ['titulo' => 'O Que Este Dossiê Não Cobre', 'icone' => 'lupa', 'notaSecao' => '"Não Procuramos" Não É "Não Achamos"'])
        @if ($listaLacunas)
            <table class="lista-dossie">
                <thead><tr><th class="icone"></th><th>O Que Ficou de Fora</th><th style="width: 220px">Para Cobrir</th></tr></thead>
                @foreach ($listaLacunas as $l)
                    <tr class="inteiro">
                        <td class="icone"><img src="{{ $ico($l['icone']) }}" width="16" height="16" alt="" style="margin-top: 2px"></td>
                        <td><div class="titulo-linha">{{ $l['titulo'] }}</div><div class="apoio">{{ \Illuminate\Support\Str::limit($l['detalhe'], 80) }}</div></td>
                        <td style="font-weight: 600"><img src="{{ $ico('seta') }}" width="12" height="12" alt="" style="margin-right: 4px">{{ $l['cobrir'] }}</td>
                    </tr>
                @endforeach
            </table>
            @if (count($lacunas) > 4)
                <div class="apoio" style="margin-top: 4px">Mais {{ count($lacunas) - 4 }} na plataforma, na tela do caso.</div>
            @endif
        @else
            <div class="apoio">Todas as perguntas do motivo tiveram consulta e nenhuma fonte deixou resposta pendente.</div>
        @endif
        @include('pdf._secao', ['titulo' => 'Anexos', 'icone' => 'documento', 'notaSecao' => $totalAnexos
            ? number_format($totalAnexos, 0, ',', '.').($totalAnexos === 1 ? ' Comprovante' : ' Comprovantes')
            : 'Nenhum Comprovante Arquivado'])
        @if ($grupos)
            <table class="lista-dossie">
                <thead><tr><th style="width: 24px">Nº</th><th>Documento</th><th style="width: 96px">Páginas</th><th style="width: 160px">SHA-256, Início</th></tr></thead>
                @foreach ($grupos as $g)
                    <tr class="inteiro">
                        <td>{{ $loop->iteration }}</td>
                        <td><div class="titulo-linha">{{ \Illuminate\Support\Str::limit($g['titulo'], 52) }}</div><div class="apoio">{{ $g['detalhe'] }}</div></td>
                        <td class="mono" style="font-size: 12px; white-space: nowrap">{{ $g['paginas'] }}</td>
                        <td>@if ($g['sha'])<span class="mono" style="font-size: 12px">{{ $g['sha'] }}</span>@else<span class="apoio">Um por Comprovante</span>@endif</td>
                    </tr>
                @endforeach
            </table>
            @if ($recorte)
                <div class="apoio inteiro" style="margin-top: 4px"><strong>Fim do Recorte, {{ number_format($recorte['exibidos'], 0, ',', '.') }} de {{ number_format($recorte['total'], 0, ',', '.') }}.</strong> Os demais comprovantes ficam nas consultas, na plataforma.</div>
            @endif
            <div class="apoio" style="margin-top: 8px">O ZIP traz os arquivos originais e um manifesto com os mesmos SHA-256, para conferir sem abrir o PDF.</div>
        @else
            <div class="apoio">As consultas do caso não têm comprovante em PDF arquivado nesta conta.</div>
        @endif
        @include('pdf._procedencia', [
            'consultadoEm' => $emitidoEm, 'resposta' => 'PDF e ZIP com os Originais',
            'camposProcedencia' => ['Montado em' => \App\Support\HoraBr::de($emitidoEm, 'd/m/Y \à\s H:i') ?? 'Não informado', 'Pacote' => 'PDF e ZIP com os Originais'],
            'sha256' => $impressao, 'rotuloSha' => 'Impressão Digital do Dossiê', 'tipo' => 'caso', 'hashDocumento' => $hashDoc,
        ])
        @break
@endswitch
