@use('App\Support\Dinheiro')
@use('App\Support\HoraBr')

@component('admin.partials.gaveta', ['id' => 'custos', 'titulo' => 'Custos e margens', 'icone' => 'carteira', 'larga' => true])
    <form class="adm-form" method="GET" action="{{ route('app.admin.dinheiro') }}">
        <input type="hidden" name="gaveta" value="custos">
        <div class="adm-campos">
            <label>Período em dias
                <input type="number" name="dias" min="1" max="365" required value="{{ $caixa['dias'] }}">
            </label>
            <button class="odBotao principal" type="submit">Aplicar</button>

        </div>
    </form>
    <section class="bloco">
        <div class="bt"><h2>Gastos por provedor</h2></div>
        @forelse ($caixa['gastosPorProvedor'] as $linha)
            <div class="ln">
                <div class="tx"><span class="dd">{{ $linha['rotulo'] }}</span><span class="rt">{{ $linha['chamadas'] }} lançamentos</span></div>
                <strong>{{ Dinheiro::brl($linha['total']) }}</strong>
            </div>
        @empty
            <p class="vazio">Sem lançamentos no período.</p>
        @endforelse
    </section>
    <section class="bloco">
        <div class="bt"><h2>Margem por fonte</h2></div>
        @forelse ($caixa['margens'] as $linha)
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $linha['rotulo'] }}</span>
                    <span class="rt">{{ $linha['chamadas'] }} chamadas, Receita de {{ Dinheiro::brl($linha['receita']) }}, {{ $linha['custo_medido'] ? 'Custo de '.Dinheiro::brl($linha['custo']) : 'Custo sem medição' }}</span>
                </div>
                <div><span class="rt">Margem</span><strong>{{ $linha['margem'] === null ? 'Sem medição' : Dinheiro::brl($linha['margem']) }}</strong></div>
            </div>
        @empty
            <p class="vazio">Sem chamadas no período.</p>
        @endforelse
    </section>
    <details class="bloco adm-item">
        <summary>Maiores gastos</summary>
        @foreach ($caixa['maioresGastos'] as $linha)
            <div class="ln"><div class="tx"><span class="dd">{{ $linha['slug'] }}</span><span class="rt">{{ $linha['provedor'] }}, {{ $linha['chamadas'] }} chamadas</span></div><strong>{{ Dinheiro::brl($linha['total']) }}</strong></div>
        @endforeach
    </details>
    <details class="bloco adm-item">
        <summary>Últimos custos</summary>
        @foreach ($caixa['ultimosCustos'] as $linha)
            <div class="ln"><div class="tx"><span class="dd">{{ $linha['rotulo'] }}, {{ $linha['slug'] }}</span><span class="rt">{{ HoraBr::de($linha['created_at']) }}</span></div><strong>{{ Dinheiro::brl($linha['custo_reais']) }}</strong></div>
        @endforeach
    </details>
    <details class="bloco adm-item">
        <summary>Gastos por dia</summary>
        @foreach ($caixa['gastoPorDia'] as $linha)
            <div class="ln"><div class="tx">{{ $linha['dia'] }}</div><strong>{{ Dinheiro::brl($linha['total']) }}</strong></div>
        @endforeach
    </details>
    @php($rotulosCeat = ['direto' => 'Caminho próprio', 'revenda' => 'Revenda', 'nenhum' => 'Não emite'])
    <details class="bloco adm-item">
        <summary>Caminhos da CEAT por tribunal</summary>
        @foreach ($caixa['caminhosCeat'] as $linha)
            <div class="ln">
                <div class="tx">
                    <span class="dd">TRT{{ $linha['trt'] }}, {{ implode(', ', $linha['ufs']) }}</span>
                    @foreach (['fisica' => 'Física', 'digital' => 'Digital'] as $lado => $rotulo)
                        <span class="rt">{{ $rotulo }}, {{ $rotulosCeat[$linha[$lado]['caminho']] }}, {{ $linha[$lado]['nota'] }}</span>
                    @endforeach
                </div>
            </div>
        @endforeach
    </details>
@endcomponent
