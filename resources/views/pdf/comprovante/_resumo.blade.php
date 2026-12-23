@if ($resumo)
    @include('pdf._secao', ['icone' => 'lista', 'titulo' => 'Resumo'])
    <table class="inteiro">
        <tr>
            @foreach ($resumo as $rotulo => $valores)
                <td style="width: 50%; padding-right: 16px">
                    <strong>{{ $rotulo }}</strong>
                    <table class="distribuicao">
                        @foreach ($valores as $nome => $n)
                            <tr>
                                <td style="width: 40%">{{ $nome }}</td>
                                <td><div class="barra"><div style="width: {{ 100 * $n / max($valores) }}%"></div></div></td>
                                <td style="width: 40px; text-align: right" class="mono">{{ $n }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @endforeach
        </tr>
    </table>
@endif
@if ($alertas)
    @include('pdf._secao', ['icone' => 'triangulo', 'titulo' => $tipo === 'processo' ? 'Pedem Atenção: Ativos Como Parte Ré' : 'Pedem Atenção'])
    <table class="lista">
        <thead>
            <tr>
                <th style="width: 28px">Nº</th>
                <th style="width: 188px">{{ match ($tipo) { 'processo' => 'Processo', 'imovel' => 'Matrícula', default => 'Placa' } }}</th>
                <th>{{ $tipo === 'processo' ? 'Tribunal, Vara e Classe' : 'Detalhe' }}</th>
                <th style="width: 142px">{{ $tipo === 'processo' ? 'Valor da Causa' : 'Ocorrência' }}</th>
            </tr>
        </thead>
        @foreach ($alertas as $alerta)
            <tr>
                <td class="ordem">{{ $alerta['n'] }}</td>
                <td class="codigo">{{ $alerta['id'] }}</td>
                <td>{{ $alerta['descricao'] }}</td>
                <td>@if ($tipo !== 'processo'){{ $alerta['motivo'] }}@endif
                    @if (isset($alerta['valor']))
                        <div class="mono apoio junto">{{ \App\Support\Pdf\TextoComprovante::reais($alerta['valor'] / 100) }}</div>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
@endif
