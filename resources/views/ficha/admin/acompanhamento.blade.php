@php
    use App\Services\Ficha\AdminPedidosFicha as AdminPedidos;
    $motor = (array) data_get($pedido->dados, 'motor');
    $vigia = $motor['vigia'] ?? null;
    $paineis = [
        'monitor' => ['Monitor registral', ['protocolo_onr' => 'Protocolo no cartório', 'inicio' => 'Início', 'termino' => 'Término', 'encerramento' => 'Encerramento', 'status_onr' => 'Situação no cartório']],
        'protocolo' => ['e-Protocolo', ['protocolo_onr' => 'Protocolo no cartório', 'situacao' => 'Situação', 'status_cartorio' => 'Status informado pelo cartório']],
    ];
    $dataLocal = static function ($data) {
        if (! is_string($data) || $data === '') {
            return null;
        }

        return rescue(fn () => \Carbon\CarbonImmutable::parse($data, AdminPedidos::FUSO)->timezone(AdminPedidos::FUSO)
            ->format(strlen($data) > 10 ? 'd/m/Y H:i' : 'd/m/Y'), $data, report: false);
    };
@endphp

@if (is_array($vigia) || $pedido->produto === 'vigia-ate-a-escritura')
    <section class="a-admin-caixa a-admin-acompanhamento">
        <h2>Vigia até a escritura</h2>
        <dl>
            @foreach (['escritura_em' => 'Escritura', 'proxima_rodada' => 'Próxima consulta', 'vespera_em' => 'Véspera', 'encerrado_em' => 'Encerrado em'] as $campo => $rotulo)
                @if ($data = $dataLocal(data_get($vigia, $campo, data_get($pedido->dados, $campo))))
                    <div><dt>{{ $rotulo }}</dt><dd>{{ $data }}</dd></div>
                @endif
            @endforeach
        </dl>
        @if (! empty($vigia['rodadas']))
            <h3>Rodadas</h3>
            <ol class="a-admin-acompanhamento-lista">
                @foreach ($vigia['rodadas'] as $rodada)
                    <li>
                        <strong>{{ $dataLocal($rodada['data'] ?? null) }}</strong>
                        {{ AdminPedidos::mascarar(\Illuminate\Support\Str::headline($rodada['situacao'] ?? '')) }}
                        @if (! empty($rodada['nao_conferidas']))
                            <p class="a-fina">Sem resposta de {{ AdminPedidos::mascarar(implode(', ', $rodada['nao_conferidas'])) }}.</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if (! empty($vigia['alertas']))
            <h3>Avisos</h3>
            <ul class="a-admin-acompanhamento-lista">
                @foreach ($vigia['alertas'] as $aviso)
                    <li><strong>{{ $dataLocal($aviso['data'] ?? null) }}</strong> {{ AdminPedidos::mascarar($aviso['texto'] ?? '') }}</li>
                @endforeach
            </ul>
        @endif
        @if ($pedido->protocolo_oficialdata)
            <p class="a-admin-comando">Para cancelar, rodar na OficialData <code>relatorios:vigia {{ $pedido->protocolo_oficialdata }} --cancelar</code></p>
        @endif
    </section>
@endif

@foreach ($paineis as $chave => [$tituloPainel, $campos])
    @if (is_array($painel = $motor[$chave] ?? null))
        <section class="a-admin-caixa a-admin-acompanhamento">
            <h2>{{ $tituloPainel }}</h2>
            <dl>
                @foreach ($campos as $campo => $rotulo)
                    @if (is_scalar($valor = $painel[$campo] ?? null) && filled($valor))
                        <div>
                            <dt>{{ $rotulo }}</dt>
                            <dd>{{ in_array($campo, ['inicio', 'termino'], true) ? $dataLocal((string) $valor) : ($campo === 'protocolo_onr' ? $valor : AdminPedidos::mascarar((string) $valor)) }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </section>
    @endif
@endforeach
