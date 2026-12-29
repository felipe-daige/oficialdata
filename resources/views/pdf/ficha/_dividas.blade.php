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
            <div class="apoio" style="margin-top: 4px">Base privada de crédito, não é certidão.</div>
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
