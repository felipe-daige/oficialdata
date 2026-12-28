@use('App\Support\Dinheiro')
@component('admin.partials.gaveta', ['id' => 'receita', 'parametros' => ['periodo'], 'titulo' => 'Auditoria de receita', 'icone' => 'carteira', 'larga' => true])
    <nav class="adm-acoes" aria-label="Período da receita">
        @foreach ([7, 30, 90] as $dias)
            <a class="{{ $periodoReceita === $dias ? 'odBotao principal' : 'odBotao' }}"
               href="{{ route('app.admin.dinheiro', ['gaveta' => 'receita', 'periodo' => $dias]) }}">{{ $dias }} dias</a>
        @endforeach
    </nav>
    <section class="bloco adm-item">
        <div class="bt"><h3>Receita aprovada, {{ Dinheiro::brl($receita['total']) }}</h3></div>
        @forelse ($receita['linhas'] as $linha)
            <div class="ln">
                <div class="tx">
                    @if ($linha['user_id'])
                        <a class="dd" href="{{ route('app.admin.cliente', $linha['user_id']) }}">{{ $linha['nome'] }}</a>
                    @else
                        <span class="dd">{{ $linha['nome'] }}</span>
                    @endif
                    <span class="rt">{{ $linha['data']?->format('d/m/Y H:i') }} · {{ $linha['tipo'] }} · {{ $linha['pacote'] }} · {{ $linha['metodo'] }}</span>
                    @if ($linha['mp_payment_id'])
                        <span class="rt">MP {{ $linha['mp_payment_id'] }}</span>
                    @endif
                </div>
                <strong>{{ Dinheiro::brl($linha['valor']) }}</strong>
            </div>
        @empty
            <p class="vazio">Nenhum pagamento aprovado no período.</p>
        @endforelse
    </section>
    <section class="bloco adm-item">
        <div class="bt"><h3>MRR confirmado, {{ Dinheiro::brl($mrr['total']) }}</h3></div>
        <p class="adm-nota">Pagamentos confirmados de assinaturas vigentes. Pagamentos anuais são divididos por 12.</p>
        @foreach ($mrr['grupos'] as $grupo)
            @continue($grupo['linhas'] === [])
            <h4 class="adm-nota">{{ $grupo['rotulo'] }} · {{ Dinheiro::brl($grupo['total']) }}</h4>
            @foreach ($grupo['linhas'] as $linha)
                <div class="ln">
                    <div class="tx">
                        <a class="dd" href="{{ route('app.admin.cliente', $linha['user_id']) }}">{{ $linha['nome'] }}</a>
                        <span class="rt">{{ $linha['plano'] }} · {{ $linha['ciclo'] }}</span>
                        @if ($linha['motivo'])
                            <span class="rt">{{ $linha['motivo'] }}</span>
                        @endif
                        @foreach ($linha['sinais'] as $sinal)
                            <span class="rt">{{ $sinal }}</span>
                        @endforeach
                    </div>
                    <span>{{ Dinheiro::brl($linha['valor']) }}</span>
                </div>
            @endforeach
        @endforeach
    </section>
@endcomponent
