<div class="identificacao quadro inteiro">
    <table>
        <tr>
            <td style="vertical-align: middle; padding-right: 24px">
                <div class="nome">{{ $f['nome'] }}</div>
                <div class="mono junto" style="margin-top: 8px">{{ $f['identificador'] }}</div>
            </td>
            <td class="dados">
                <table>
                    @foreach (array_chunk($f['identidade'], 2) as $parIdentidade)
                        <tr>
                            @foreach ($parIdentidade as $campo)
                                <td style="width: 50%; padding-right: 8px">
                                    <div class="apoio">{{ $campo['rotulo'] }}</div>
                                    <div class="valor">
                                        @if ($campo['tom'])
                                            @include('pdf._selo', ['estado' => $campo['valor'], 'tom' => $campo['tom']])
                                        @else
                                            {{ $campo['valor'] }}
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
</div>

@if ($f['vazia'])
    <div class="faixa conclusao inteiro">
        <div style="font-size: 16px; font-weight: 700">Nenhuma Fonte Consultada</div>
        <div class="apoio" style="margin-top: 4px">Esta ficha ainda não tem resposta de fonte. Faltam: {{ implode(', ', $f['faltam']) }}.</div>
    </div>
@else
    {{-- Montada por regra a partir dos estados do resumo, nunca por texto livre. --}}
    <div class="faixa conclusao inteiro">
        <table>
            <tr>
                @foreach ($f['conclusao'] as $parteConclusao)
                    @php
                        [$corConclusao, $fundoConclusao, $bordaConclusao] = $tons[$parteConclusao['tom']];
                    @endphp
                    <td style="width: 33%; padding-right: {{ $loop->last ? 0 : 12 }}px">
                        <table>
                            <tr>
                                <td style="width: 32px">
                                    <div class="circulo" style="background-color: {{ $fundoConclusao }}; border-color: {{ $bordaConclusao }}"><img src="{{ $icone($parteConclusao['icone'], $corConclusao) }}" width="14" height="14" alt=""></div>
                                </td>
                                <td>{{ $parteConclusao['texto'] }}</td>
                            </tr>
                        </table>
                    </td>
                @endforeach
            </tr>
        </table>
    </div>
@endif

@include('pdf._secao', ['titulo' => 'Resumo da Ficha', 'icone' => 'lista', 'notaSecao' => count($f['assuntos']).' Assuntos'])
@if ($f['contagem'])
    <div style="position: relative; height: 0">
        <div style="position: absolute; right: 0; top: -34px">
            @foreach ($f['contagem'] as $contagem)@include('pdf._selo', ['estado' => $contagem['texto'], 'tom' => $contagem['tom']])@unless ($loop->last)&nbsp;@endunless @endforeach
        </div>
    </div>
@endif
<table class="tabela">
    @foreach ($f['assuntos'] as $assunto)
        @php
            $paginaAssunto = $assunto['anexo'] !== null ? $paginaDoAnexo($assunto['anexo'])
                : $paginaDaParte($assunto['interna'] ?? ($assunto['fonte'] ? 'fontes' : null));
        @endphp
        <tr>
            <td style="width: 20px"><img src="{{ $icone($assunto['icone']) }}" width="16" height="16" class="icone" alt=""></td>
            <td style="width: 140px" class="forte">{{ $assunto['titulo'] }}@if ($assunto['comercial'] && $assunto['consultado'])<img src="{{ $icone('base') }}" width="12" height="12" class="icone" style="margin-left: 6px" alt="">@endif</td>
            <td style="width: 290px">
                @if ($assunto['fato'] !== '')
                    <strong>{{ $assunto['fato'] }}</strong>@if ($assunto['detalhe'] !== ''), {{ $assunto['detalhe'] }}@endif
                @else
                    <span class="apoio">Não Consultado</span>
                @endif
            </td>
            <td style="width: 136px">
                @if ($assunto['selo'])
                    @include('pdf._selo', ['estado' => $assunto['selo'], 'tom' => $assunto['tom']])
                @endif
            </td>
            <td style="width: 56px" class="pagina-ref">@if ($paginaAssunto !== null)Pág. {{ $paginaAssunto }}@endif</td>
        </tr>
    @endforeach
</table>
@if (! empty($f['assuntos']['processos']['homonimos']))
    @include('pdf._ressalva', ['rotuloRessalva' => 'Possível Homônimo', 'texto' => number_format($f['assuntos']['processos']['homonimos'], 0, ',', '.').' dos processos podem ser de outra pessoa com o mesmo nome. Confira as partes no comprovante.'])
@endif

@unless ($f['vazia'])
    @include('pdf._secao', ['titulo' => 'Pedem Atenção', 'icone' => 'triangulo', 'notaSecao' => 'O Mais Grave Primeiro'])
    @if ($f['atencao'])
        <table class="tabela">
            @foreach ($f['atencao'] as $atencao)
                @php
                    $paginaAtencao = $atencao['anexo'] !== null ? $paginaDoAnexo($atencao['anexo'])
                        : $paginaDaParte($atencao['interna'] ?? ($atencao['fonte'] ? 'fontes' : null));
                @endphp
                <tr>
                    <td style="width: 20px"><img src="{{ $icone($atencao['icone']) }}" width="16" height="16" class="icone" alt=""></td>
                    <td style="width: 430px">
                        <div class="forte">{{ $atencao['titulo'] }}: {{ $atencao['fato'] }}@if ($atencao['detalhe'] !== ''), {{ $atencao['detalhe'] }}@endif</div>
                        @if (filled($atencao['origem'] ?? null))
                            <div class="sub">{{ $atencao['origem'] }}</div>
                        @endif
                    </td>
                    <td style="width: 136px; text-align: center">@include('pdf._selo', ['estado' => $atencao['selo'], 'tom' => $atencao['tom']])</td>
                    <td style="width: 56px" class="pagina-ref">@if ($paginaAtencao !== null)Pág. {{ $paginaAtencao }}@endif</td>
                </tr>
            @endforeach
        </table>
    @else
        <div class="apoio">Nenhum Apontamento nas Fontes Consultadas.</div>
    @endif
@endunless

@if ($f['termos'])
    <div class="faixa termos inteiro">
        <div class="apoio" style="font-weight: 600">Como Ler Esta Ficha</div>
        <table>
            @foreach (array_chunk($f['termos'], 2, true) as $parTermos)
                <tr>
                    @foreach ($parTermos as $termo => $explicacao)
                        <td>@if ($termo === 'Comercial')<img src="{{ $icone('base') }}" width="12" height="12" class="icone" style="margin-right: 4px" alt="">@endif<strong>{{ $termo }}</strong>: {{ $explicacao }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
@endif
