@extends('ficha.layout')
@php
    use App\Models\FichaPedido;
    use App\Support\Ficha\MarcaFicha;
    $base = MarcaFicha::url('/pedidos/'.$pedido->token);
    $temPdf = filled($pedido->relatorio?->arquivo_path);
    $expiraEm = data_get($pedido->relatorio?->composicao, 'retencao.expira_em');
    $expiraEm = $expiraEm ? \Carbon\CarbonImmutable::parse($expiraEm)->timezone('America/Sao_Paulo')->format('d/m/Y') : null;
    [$tituloPedido, $texto] = match ($pedido->status) {
        FichaPedido::AGUARDANDO_PAGAMENTO => ['Pague no Pix', 'Assim que o pagamento cair, o relatório começa sozinho. Enviamos este link para o seu e-mail.'],
        FichaPedido::EM_PRODUCAO => ['Estamos montando o relatório', 'O pagamento caiu. Pode fechar esta página: avisamos por e-mail quando ficar pronto.'],
        FichaPedido::PRONTO => $temPdf
            ? ['O relatório está pronto', 'Baixe o PDF e guarde uma cópia.'.($expiraEm ? ' Ele fica disponível até '.$expiraEm.'.' : '')]
            : ['Este relatório foi apagado', 'O PDF fica disponível por 6 meses. O prazo acabou e ele foi apagado.'],
        FichaPedido::EXPIRADO => ['Este pedido expirou', 'O Pix vale por 24 horas e não foi pago. Para seguir, faça um novo pedido.'],
        default => ['Seu pedido precisa de atenção', 'Recebemos o pagamento, mas o relatório parou. Nossa equipe já foi avisada e vai responder no seu e-mail.'],
    };
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha">Pedido {{ $pedido->id }}</p>
            <h1>{{ $tituloPedido }}</h1>
            <p class="fi-produto__pergunta">{{ $texto }}</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto" id="ficha-pedido" data-status="{{ $pedido->status }}" data-situacao="{{ $base }}/situacao">
            <dl class="fi-preco">
                <div><dt>{{ \App\Support\Ficha\ProdutosFicha::buscar($pedido->produto)['nome'] ?? 'Pedido' }}</dt><dd>{{ $pedido->descricao() }}</dd></div>
                <div class="fi-preco__total"><dt>Total</dt><dd>R$ {{ number_format($pedido->valor, 2, ',', '.') }}</dd></div>
                @if ($pedido->pagamento && round((float) $pedido->pagamento->valor, 2) !== round($pedido->valor, 2))
                    <div><dt>No Pix</dt><dd>R$ {{ number_format((float) $pedido->pagamento->valor, 2, ',', '.') }}</dd></div>
                @elseif (! $pedido->pagamento_id)
                    <div><dt>Pago com</dt><dd>Crédito do plano e saldo da conta</dd></div>
                @endif
            </dl>
            @if ($pix !== [])
                @if (! empty($pix['encodedImage']))<img class="fi-pix" src="data:image/png;base64,{{ $pix['encodedImage'] }}" alt="QR Code do Pix" width="240" height="240">@endif
                <label class="fi-form__copia">Pix copia e cola<textarea id="ficha-pix" rows="3" readonly>{{ $pix['payload'] ?? '' }}</textarea></label>
                <button class="fi-botao" type="button" id="ficha-copiar">Copiar o código</button>
            @elseif ($pedido->status === FichaPedido::AGUARDANDO_PAGAMENTO)
                <p>Não conseguimos mostrar o Pix agora. Escreva para {{ MarcaFicha::emailContato() }} e informe o pedido {{ $pedido->id }}.</p>
            @elseif ($pedido->status === FichaPedido::EXPIRADO)
                <a class="fi-botao" href="{{ MarcaFicha::url('/produtos/'.$pedido->produto.'/pedir') }}">Fazer um novo pedido</a>
            @elseif ($pedido->status === FichaPedido::PRONTO && $temPdf)
                <a class="fi-botao" href="{{ $base }}/documento">Baixar o PDF</a>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
@endpush
