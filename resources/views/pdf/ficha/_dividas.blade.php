@php
    $creditoReunido = $creditoReunido ?? $f['credito_reunido'] ?? null;
    $reais = \App\Support\Dinheiro::brl(...);
@endphp
@if ($creditoReunido)
    @php
        // Só o nome das bases, como na tela. O logotipo de fornecedor segue fora do papel.
        $basesPdf = ['boavista' => 'Boa Vista', 'serasa' => 'Serasa', 'quod' => 'Quod'];
        $parcial = $creditoReunido['parcial'] || ($creditoReunido['consulta_protestos']['respondeu'] ?? true) === false
            || collect($creditoReunido['bases'])->contains(fn ($b) => $b['consultada'] && ! $b['respondeu']);
        $protestos = $creditoReunido['protestos'];
    @endphp
    @include('pdf._secao', ['titulo' => 'Crédito', 'icone' => 'cartao', 'notaSecao' => null])
    <div class="credito-pdf">
        <div class="inteiro">
            <div class="apoio">Total Negativado, sem Repetir</div>
            <div class="credito-pdf-linha"><strong class="credito-pdf-total">{{ $creditoReunido['total'] > 0 || $creditoReunido['nada'] ? $reais($creditoReunido['total']) : 'Valor Não Informado' }}</strong>
            @include('pdf._selo', ['estado' => $parcial ? 'Resultado Incompleto' : ($creditoReunido['nada'] ? 'Nada Consta' : 'Consta'), 'tom' => $parcial || ! $creditoReunido['nada'] ? 'alerta' : 'ok'])</div>
            <div class="apoio">{{ $creditoReunido['quantidade'] }} {{ $creditoReunido['quantidade'] === 1 ? 'Registro' : 'Registros' }} em {{ count($creditoReunido['credores']) }} {{ count($creditoReunido['credores']) === 1 ? 'Credor' : 'Credores' }}</div>
        </div>
        @if ($creditoReunido['credores'])
            <table class="credito-pdf-tabela">
                <thead><tr><th>Credor e Bases</th><th>Última Data</th><th>Valor</th></tr></thead>
                <tbody>
                @foreach ($creditoReunido['credores'] as $linha)
                    <tr>
                        <td><strong>{{ $linha['credor'] ?? 'Credor Não Informado' }}</strong>
                            <div class="apoio">{{ implode(', ', array_map(fn ($base) => $basesPdf[$base], $linha['bases'])) }}</div></td>
                        <td>{{ $linha['ultima_data'] ?? '-' }}</td>
                        <td>{{ $linha['valor'] === null ? 'Não Informado' : $reais($linha['valor']) }}
                            @if ($linha['valor'] > 0 && $creditoReunido['total'] > 0)
                                <div class="credito-pdf-barra"><i style="left: 0; width: {{ max(2, min(100, round($linha['valor'] / $creditoReunido['total'] * 100))) }}%"></i></div>
                            @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        @if ($protestos && ($protestos['quantidade'] > 0 || $protestos['valor'] > 0))
            <h3>Protestos em Cartório</h3>
            <div>{{ $protestos['quantidade'] }} {{ $protestos['quantidade'] === 1 ? 'Protesto' : 'Protestos' }}@if ($protestos['valor'] !== null), {{ $reais($protestos['valor']) }}@endif</div>
            <div class="apoio">Fora do Total Negativado{{ $protestos['fonte'] !== 'protestos' ? ', Informados pela Serasa' : '' }}</div>
            @if (! empty($protestos['registros']))
                <table class="credito-pdf-tabela">
                    <thead><tr><th>Cartório ou Local</th><th>Data</th><th>Valor</th></tr></thead>
                    <tbody>
                    @foreach ($protestos['registros'] as $linha)
                        <tr>
                            <td>{{ $linha['credor'] ?: (implode(', ', array_filter([$linha['cidade'], $linha['uf']])) ?: 'Não Informado') }}</td>
                            <td>{{ $linha['desde'] ?? '-' }}</td>
                            <td>{{ $linha['valor'] === null ? 'Não Informado' : $reais($linha['valor']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @elseif ($creditoReunido['consulta_protestos']['respondeu'] ?? false)
            <div>Protestos em Cartório, Nada Consta.</div>
        @endif
        <h3>Bases e Scores</h3>
        <table class="credito-pdf-tabela">
            <tbody>
            @foreach ($creditoReunido['bases'] as $base)
                <tr>
                    <td><strong>{{ $basesPdf[$base['chave']] }}</strong>
                        @if ($data = \App\Support\DataBr::formatar($base['data']))
                            <div class="apoio">{{ $data }}</div>
                        @endif
                    </td>
                    <td>
                        @if (! $base['consultada'])
                            Não Consultada
                        @elseif (! $base['respondeu'])
                            Sem Resposta sobre Negativações
                        @else
                            Consultada
                        @endif
                    </td>
                    <td>
                        @if ($base['score'] !== null)
                            <strong>Score {{ $base['score']['valor'] }}</strong>
                            @php($escala = ($base['score']['escala'] ?? null) ?: ['minimo' => 0, 'maximo' => 1000])
                            @if ($escala['maximo'] > $escala['minimo'])
                                <div class="credito-pdf-barra">
                                    <i style="left: 0; width: 32%; background: #b3261e"></i><i style="left: 34%; width: 32%"></i><i style="left: 68%; width: 32%; background: #14693a"></i>
                                    <b style="left: {{ max(0, min(100, round(($base['score']['valor'] - $escala['minimo']) / ($escala['maximo'] - $escala['minimo']) * 100))) }}%"></b>
                                </div>
                            @endif
                            @php($apoioScore = \App\Support\Pdf\OrigemComprovante::paraExibicao('serasa', ['texto' => $base['score']['motivo'] ?? $base['score']['faixa']], true)['texto'] ?? null)
                            @if ($apoioScore)
                                <div class="apoio">{{ $apoioScore }}</div>
                            @endif
                        @elseif ($base['consultada'] && $base['chave'] !== 'quod')
                            Score Não Informado
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($creditoReunido['consulta_protestos'] === null)
            <p class="apoio">Consulta de Protestos em Cartório Não Realizada.</p>
        @elseif (! $creditoReunido['consulta_protestos']['respondeu'])
            <p class="apoio">Consulta de Protestos em Cartório Sem Resposta.</p>
        @endif
        @if ($creditoReunido['parcial'])
            <p class="apoio">Uma base informou mais do que detalhou.</p>
        @endif
        <p class="apoio">Informação de bureau de crédito, não é certidão.</p>
    </div>
@endif

@if ($f['dividas'])
@include('pdf._secao', ['titulo' => 'Dívidas por Credor', 'icone' => 'dinheiro', 'notaSecao' => null])

@foreach ($f['dividas'] as $assunto => $divida)
    <div class="faixa cabeca-divida">
        <table>
            <tr>
                <td>
                    <div style="font-weight: 700; font-size: 16px">{{ $divida['rotulo'] }}</div>
                    <div class="apoio" style="margin-top: 4px">{{ $divida['contagem'] }}</div>
                </td>
                <td style="text-align: right; vertical-align: middle">
                    <div style="font-weight: 700; font-size: 18px; color: {{ $tons['restricao'][0] }}">
                        {{ $divida['valor'] === null ? 'Valor Não Informado' : \App\Support\Dinheiro::brl($divida['valor']) }}
                    </div>
                    @if ($divida['datas'])
                        <div class="apoio">Consulta em {{ implode(', ', $divida['datas']) }}</div>
                    @endif
                </td>
            </tr>
        </table>
        @if ($assunto === 'credito')
            @if ($divida['score'] !== null)
                <div class="apoio junto" style="margin-top: 6px">
                    <strong>Score {{ $divida['score']['valor'] }}@if ($divida['score']['faixa']), {{ $divida['score']['faixa'] }}@endif</strong>
                    &nbsp; Estimativa do bureau
                </div>
            @endif
            <div class="apoio" style="margin-top: 4px">Informação de bureau de crédito, não é certidão.</div>
        @endif
    </div>
    @if ($divida['linhas'])
        <table class="tabela tabela-dividas">
            <thead>
                <tr>
                    <th>{{ $divida['protestos'] ? 'Cartório' : 'Credor' }}</th>
                    <th style="width: 72px; text-align: right">Registros</th>
                    <th style="width: 88px; text-align: center">Última Data</th>
                    <th style="width: 178px; text-align: right">Valor</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($divida['linhas'] as $linha)
                    <tr>
                        <td class="forte">{{ $linha['credor'] ?? 'Não Informado' }}</td>
                        <td style="text-align: right">{{ number_format($linha['quantidade'], 0, ',', '.') }}</td>
                        <td style="text-align: center">{{ $linha['ultima_data'] ?? '-' }}</td>
                        <td>
                            <table class="valor-divida">
                                <tr>
                                    <td style="width: 55px">
                                        @if ($linha['valor'] > 0 && $divida['base'] > 0)
                                            <div style="background-color: {{ $tons['restricao'][2] }}; height: 4px; width: {{ min(100, round(100 * $linha['valor'] / $divida['base'], 2)) }}%"></div>
                                        @endif
                                    </td>
                                    <td class="junto" style="text-align: right">{{ $linha['valor'] === null ? '-' : \App\Support\Dinheiro::brl($linha['valor']) }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endforeach
                @if ($divida['restantes'])
                    <tr>
                        <td class="apoio" colspan="4">
                            Mais {{ number_format($divida['restantes'], 0, ',', '.') }}
                            {{ $divida['protestos'] ? ($divida['restantes'] === 1 ? 'cartório' : 'cartórios') : ($divida['restantes'] === 1 ? 'credor' : 'credores') }}@if ($divida['valorRestante'] !== null), somando {{ \App\Support\Dinheiro::brl($divida['valorRestante']) }}@endif
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    @else
        <div class="apoio" style="margin-top: 6px">Detalhes Não Informados.</div>
    @endif
@endforeach
@endif

@include('pdf.ficha._evolucao', ['evolucao' => $f['evolucao'] ?? []])
