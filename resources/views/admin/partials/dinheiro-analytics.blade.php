@use('App\Support\Dinheiro')

@component('admin.partials.gaveta', ['id' => 'analytics', 'parametros' => ['periodo', 'agrupar'], 'titulo' => 'Analytics Executivo', 'icone' => 'carteira', 'larga' => true])
    <nav class="adm-acoes" aria-label="Período do analytics">
        @foreach ([7, 30, 90] as $dias)
            <a class="{{ $analytics['dias'] === $dias ? 'odBotao principal' : 'odBotao' }}" href="{{ route('app.admin.dinheiro', ['periodo' => $dias, 'gaveta' => 'analytics']) }}">{{ $dias }} dias</a>
        @endforeach
    </nav>
    <section class="bloco">
        <div class="bt"><h2>Margem Bruta de Hoje</h2></div>
        <div class="nums">
            @foreach (['consumo' => 'Consumo Pago', 'custo' => 'Custos Medidos', 'margem' => 'Margem'] as $campo => $titulo)
                <div><span class="rt">{{ $titulo }}</span><span class="dd">{{ Dinheiro::brl($analytics['hoje']['total'][$campo]) }}</span></div>
            @endforeach
        </div>
        @if ($analytics['hoje']['total']['pendencias'])
            <p class="adm-aviso at">Resultado parcial. {{ $analytics['hoje']['total']['pendencias'] }} medições pendentes.</p>
        @endif
        @foreach ($analytics['hoje']['linhas'] as $produto => $linha)
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $produto }}</span>
                    <span class="rt">Consumo de {{ Dinheiro::brl($linha['consumo']) }}, Custo de {{ Dinheiro::brl($linha['custo']) }}</span>
                </div>
                <div><span class="rt">Margem</span><strong>{{ Dinheiro::brl($linha['margem']) }}</strong></div>
            </div>
        @endforeach
    </section>
    @foreach ($analytics['periodos'] as $indice => $periodo)
        <section class="bloco adm-item">
            <h3>{{ $indice === 0 ? 'Período Escolhido' : 'Período Anterior' }}</h3>
            <p class="rt">{{ $periodo['intervalo'] }}</p>
            <div class="nums">
                <div><span class="rt">Receita Aprovada</span><strong>{{ Dinheiro::brl($periodo['receita']) }}</strong></div>
                <div><span class="rt">Compradores</span><strong>{{ $periodo['compradores'] }}</strong></div>
                <div><span class="rt">Receita por Comprador</span><strong>{{ $periodo['compradores'] ? Dinheiro::brl($periodo['receita'] / $periodo['compradores']) : 'Sem compras' }}</strong></div>
                <div><span class="rt">Novos Titulares</span><strong>{{ $periodo['cadastros'] }}</strong></div>
            </div>
        </section>
    @endforeach
    <section class="bloco">
        <div class="bt"><h2>Receita e Cadastros</h2></div>
        <div class="ln">
            @foreach ($analytics['agrupamentos'] as $grupo)
                <a class="{{ $analytics['agrupar'] === $grupo ? 'odBotao principal' : 'odBotao' }}" href="{{ route('app.admin.dinheiro', ['periodo' => $analytics['dias'], 'agrupar' => $grupo, 'gaveta' => 'analytics']) }}">Por {{ ucfirst($grupo) }}</a>
            @endforeach
        </div>
    </section>
    @include('admin.partials.graficos-executivos')
@endcomponent
