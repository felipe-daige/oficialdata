{{-- Oferta de integração da home. Valores preparados por HomeAoVivo, sem tabela de preços local. --}}
<article class="od-home-integrador" data-home-plano="{{ $coluna['codigo'] }}">
    <div class="od-home-integrador__oferta">
        <div class="od-home-integrador__eyebrow">
            <span class="od-home-integrador__icone" aria-hidden="true">
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                    <rect x="3.5" y="5.5" width="25" height="21" rx="5" />
                    <path d="m11.5 12-4 4 4 4m9-8 4 4-4 4m-3-9-3 10" />
                </svg>
            </span>
            API PARA O SEU SISTEMA
        </div>
        <h4>{{ $coluna['nome'] }}</h4>
        <p class="od-home-integrador__resumo">Documentos de imóveis.<br>Dentro do seu sistema.</p>
        <p class="od-home-integrador__preco"><span>R$</span><strong>{{ number_format($coluna['preco_mes'], $coluna['preco_mes'] == floor($coluna['preco_mes']) ? 0 : 2, ',', '.') }}</strong><span>/mês</span></p>
        <p class="od-home-integrador__cobranca">Cobrança mensal · sem crédito de saldo</p>
        <a class="od-home-offer__cta" href="{{ route('signup', ['plano' => $coluna['codigo']]) }}">Assinar Integrador <span aria-hidden="true">→</span></a>
        <ul class="od-home-integrador__beneficios">
            <li><span aria-hidden="true">✓</span> A assinatura libera a API</li>
            <li><span aria-hidden="true">✓</span> Pedidos de cartório sem cota</li>
            <li><span aria-hidden="true">✓</span> {{ $coluna['valores']['assentos'] }} {{ $coluna['valores']['assentos'] === 1 ? 'usuário' : 'usuários' }}</li>
        </ul>
    </div>
    <div class="od-home-integrador__taxas">
        @if($cota = $coluna['cota_home'])
            <span class="od-home-integrador__economia" data-cota-mensal="{{ $cota['data'] }}" style="background-color: #e4f3e9;">{{ $cota['numero'] }} nas taxas de cartório</span>
        @endif
        <h5>Menos por pedido.<br>Mais margem para o seu negócio.</h5>
        <table class="od-home-integrador__tabela">
            <caption class="sr-only">Compare as taxas avulsas da API com o plano Integrador</caption>
            <thead><tr><th scope="col">Serviço</th><th scope="col">Avulso</th><th scope="col">Integrador</th></tr></thead>
            <tbody>
                @foreach($coluna['taxas_home'] as $taxa)
                    <tr>
                        <th scope="row">{{ $taxa['nome'] }}</th>
                        <td><s>{{ \App\Support\Dinheiro::brl($taxa['avulso']) }}</s></td>
                        <td>{{ \App\Support\Dinheiro::brl($taxa['plano']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="od-home-integrador__nota">Taxa por pedido, com execução incluída no plano.<br>O emolumento oficial do cartório é cobrado à parte.</p>
    </div>
</article>
