@extends('ficha.layout')
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    // Hipóteses internas de preço, crédito e presentes por trimestre.
    $trimestre = ['ficha_entrada' => [99, 119, 0], 'ficha_corretor' => [189, 199, 1], 'ficha_imobiliaria' => [399, 429, 2], 'ficha_rede' => [899, 999, 4]];
    $presentes = ['ficha_entrada' => 1, 'ficha_corretor' => 2, 'ficha_imobiliaria' => 5, 'ficha_rede' => 12];
@endphp
@section('conteudo')
    <header class="a-cab">
        <h1>Margens dos planos</h1>
        <a class="a-link" href="{{ route('ficha.admin.dinheiro') }}">Voltar a Dinheiro</a>
    </header>
    <p>Simule o que sobra da mensalidade depois de impostos, taxas, serviços e presentes. As mudanças ficam só nesta tela.</p>
    <noscript>Ative o JavaScript para calcular as margens.</noscript>
    <form class="mf" id="margens-ficha" autocomplete="off">
        <section class="a-admin-bloco a-admin-caixa">
            <h2>Premissas mensais</h2>
            <div class="mf-campos">
                @foreach ([
                    ['taxa', 'Impostos e taxas (%)', config('advocacia.custo_impostos_taxas_pct', 15), 100],
                    ['uso', 'Crédito usado na base (%)', 80, 100],
                    ['custo', 'Custo na base (%)', 15, 500],
                    ['bonus', 'Custo por bônus na base (R$)', 8.70, 10000],
                    ['pesado', 'Custo no estresse (%)', 30, 500],
                    ['maximo', 'Custo por bônus no estresse (R$)', 21.67, 10000],
                ] as [$chave, $rotulo, $valor, $max])
                    <label class="a-campo">{{ $rotulo }}
                        <input name="{{ $chave }}" type="number" min="0" max="{{ $max }}" step="0.01" required value="{{ $valor }}">
                    </label>
                @endforeach
            </div>
            <p class="a-fina">O custo percentual incide sobre o valor avulso dos serviços pagos com crédito. O estresse usa 100% do crédito. A base distribui o custo dos bônus pelo período. O estresse concentra todos os resgates em um mês.</p>
            <label class="a-campo">A cada quantos meses o cliente ganha os relatórios?
                <select name="intervalo">
                    <option value="1">Todo mês</option>
                    <option value="3">A cada 3 mensalidades pagas</option>
                </select>
            </label>
            <label class="a-campo">Quando aplicar o desconto do plano?
                <select name="regra">
                    <option value="depois">Após consumir o crédito (proposta)</option>
                    <option value="sempre">Desde o primeiro pedido (regra atual)</option>
                </select>
            </label>
            <div class="mf-acoes">
                <button type="reset" class="a-btn">Proposta mensal</button>
                <button type="button" class="a-btn a-btn--linha" data-trimestral>Testar bônus trimestral</button>
                <button type="button" class="a-btn a-btn--linha" data-atual>Oferta atual</button>
            </div>
            <div>
                <button type="button" class="a-link" data-concentrar>Testar concentração em consultas caras</button>
                <p class="a-fina">Muda apenas o custo no estresse para 73,76%. Simula o crédito usado em Posso alugar? de pessoa física na Bahia, com reserva de R$ 21,39 por R$ 29 de serviço. É uma hipótese de paginação máxima.</p>
            </div>
        </section>
        <section class="a-admin-bloco">
            <h2>Contribuição por assinatura</h2>
            <p data-resumo aria-live="polite"></p>
            <p class="a-fina">Meta de 70% na base e piso de 40% no estresse. A referência de segurança é 50%. Custos fixos, estornos, cartório e crédito de ciclos anteriores ficam fora.</p>
            <div class="mf-planos">
                @forelse ($planos as $plano)
                    @php($historico = $recebimentos->get($plano->codigo))
                    <section class="a-admin-caixa" data-plano data-trimestre="{{ json_encode($trimestre[$plano->codigo] ?? []) }}">
                        <h3>{{ $plano->nome }}</h3>
                        <div class="mf-campos">
                            @foreach ([
                                ['preco', 'Mensalidade (R$)', $plano->preco_mensal_centavos / 100, 0.01, 100000],
                                ['credito', 'Crédito (R$)', (float) $plano->creditos_inclusos, 0, 100000],
                                ['quantidade', 'Bônus por período', $presentes[$plano->codigo] ?? 0, 0, 1000],
                                ['desconto', 'Desconto (%)', $plano->margemRelatorios()['valor'] ?? 0, 0, 99],
                            ] as [$campo, $texto, $numero, $min, $max])
                                <label class="a-campo">{{ $texto }}
                                    <input data-valor="{{ $campo }}" type="number" min="{{ $min }}" max="{{ $max }}" step="{{ $campo === 'quantidade' ? 1 : 0.01 }}" required value="{{ $numero }}">
                                </label>
                            @endforeach
                        </div>
                        <div data-resultado aria-live="polite"></div>
                        <p class="a-fina">Histórico de mensalidades creditadas · {{ $historico ? AreaFicha::brl($historico->recebido).' recebidos no total' : 'Nenhuma cobrança' }}</p>
                    </section>
                @empty
                    <p>Nenhum plano ativo.</p>
                @endforelse
            </div>
        </section>
        <details class="a-admin-caixa a-admin-bloco">
            <summary>De onde vêm os custos?</summary>
            <p>Estudo de 19/12/2026. Base e estresse são hipóteses. O histórico de cobranças não mede o custo real de cada assinatura.</p>
            <p>Para um vendedor e uma UF, a reserva de fontes de Pronto para anunciar em SP foi de R$ 8,70. Em Posso alugar? na Bahia, a reserva para PJ com paginação chegou a R$ 21,67. Esses valores não garantem um teto.</p>
            <p>Em Posso comprar?, a amostra da Bahia chegou a R$ 18,34. Imóveis da pessoa teve duas emissões históricas com R$ 0,49 em fontes fora do cartório. Kit e Vigia ficaram fora da proposta por estarem restritos ao admin.</p>
            <p>Inclua IA e processamento nas premissas se conhecer os custos. O desconto após o crédito não afeta a conta porque a simulação não inclui compras excedentes. O preço mínimo mantém o pacote simulado e aplica os pisos de 70% e 40%.</p>
        </details>
    </form>
@endsection
@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-margens.js') }}?v={{ filemtime(public_path('js/ficha-margens.js')) }}" defer></script>
@endpush
