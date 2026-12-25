@use('App\Support\Dinheiro')

@component('admin.partials.gaveta', ['id' => 'analytics', 'titulo' => 'Analytics executivo', 'icone' => 'carteira', 'larga' => true])
    <nav class="adm-acoes" aria-label="Período do analytics">
        @foreach ([7, 30, 90] as $dias)
            <a class="{{ $analytics['dias'] === $dias ? 'bp' : 'ac' }}" href="{{ route('app.admin.dinheiro', ['periodo' => $dias, 'gaveta' => 'analytics']) }}">{{ $dias }} dias</a>
        @endforeach
    </nav>
    <section class="bloco">
        <div class="bt"><h2>Margem bruta de hoje</h2></div>
        <div class="nums">
            @foreach (['consumo' => 'Consumo pago', 'custo' => 'Custos medidos', 'margem' => 'Margem'] as $campo => $titulo)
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
            <h3>{{ $indice === 0 ? 'Período escolhido' : 'Período anterior' }}</h3>
            <p class="rt">{{ $periodo['intervalo'] }}</p>
            <div class="nums">
                <div><span class="rt">Receita aprovada</span><strong>{{ Dinheiro::brl($periodo['receita']) }}</strong></div>
                <div><span class="rt">Compradores</span><strong>{{ $periodo['compradores'] }}</strong></div>
                <div><span class="rt">Receita por comprador</span><strong>{{ $periodo['compradores'] ? Dinheiro::brl($periodo['receita'] / $periodo['compradores']) : 'Sem compras' }}</strong></div>
                <div><span class="rt">Novos titulares</span><strong>{{ $periodo['cadastros'] }}</strong></div>
            </div>
        </section>
    @endforeach
    <section class="bloco">
        <div class="bt"><h2>Receita e cadastros</h2></div>
        <div class="ln">
            @foreach ($analytics['agrupamentos'] as $grupo)
                <a class="{{ $analytics['agrupar'] === $grupo ? 'bp' : 'ac' }}" href="{{ route('app.admin.dinheiro', ['periodo' => $analytics['dias'], 'agrupar' => $grupo, 'gaveta' => 'analytics']) }}">Por {{ $grupo }}</a>
            @endforeach
        </div>
        @foreach ($analytics['serie']['baldes'] as $balde)
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $balde['rotulo_longo'] }}</span>
                    <span class="rt">{{ $balde['pagamentos'] }} pagamentos, {{ $balde['cadastros'] }} cadastros</span>
                </div>
                <div><span class="rt">Assinaturas</span><strong>{{ Dinheiro::brl($balde['assinaturas']) }}</strong></div>
                <div><span class="rt">Saldo pré-pago</span><strong>{{ Dinheiro::brl($balde['saldo']) }}</strong></div>
            </div>
        @endforeach
    </section>
    @slot('rodape')
        <a class="ac" href="{{ route('app.admin.analytics', ['periodo' => $analytics['dias'], 'agrupar' => $analytics['agrupar']]) }}">Ver gráficos</a>
    @endslot
@endcomponent
