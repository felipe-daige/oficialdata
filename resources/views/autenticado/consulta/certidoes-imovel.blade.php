@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<style>
#certidoes-imovel table{width:100%;border-collapse:collapse;margin:8px 0;font-size:15px}
#certidoes-imovel td{padding:8px 0;border-bottom:1px solid var(--ui-border)}
#certidoes-imovel td:last-child{text-align:right;white-space:nowrap}
#certidoes-imovel tr.ci-total td{font-weight:700;border-bottom:0}
#certidoes-imovel button[disabled]{opacity:.55;cursor:not-allowed}
</style>
<div class="tjgo-atendimento" id="certidoes-imovel"
     data-url-cartorios="{{ route('app.consulta.certidoes-imovel.cartorios', '__UF__') }}"
     data-url-cotar="{{ route('app.consulta.certidoes-imovel.cotar') }}"
     data-url-anexo="{{ route('app.consulta.certidoes-imovel.anexo') }}"
     data-caixas="{{ json_encode(\App\Support\Onr\AnexosOnr::CAIXAS, JSON_UNESCAPED_UNICODE) }}"
     data-catalogo="{{ json_encode($catalogo, JSON_UNESCAPED_UNICODE) }}">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Certidões do imóvel</h1>
    <p>Ônus, vintenária, transcrição, documento arquivado, propriedade, pacto antenupcial, condomínio, Livro 3, situação jurídica e agronegócio, direto no cartório de registro de imóveis.</p>
    <p class="tjgo-muted">O valor do cartório vem na hora. Nada é cobrado até você confirmar.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif

    @if($podeAgir)
        <form class="tjgo-box" id="ci-form" novalidate>
            <h2>Nova certidão</h2>
            <div class="tjgo-grid">
                <label>Certidão
                    <select name="produto" required>
                        <option value="">Escolha</option>
                        @foreach($catalogo as $chave => $produto)
                            <option value="{{ $chave }}">{{ $produto['nome'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Como pedir
                    <select name="pedido_por" required disabled><option value="">Escolha a certidão primeiro</option></select>
                </label>
                <label>UF
                    <select name="uf" required>
                        <option value="">Escolha</option>
                        @foreach($ufs as $uf)
                            <option value="{{ $uf }}">{{ $uf }} · {{ \App\Support\Uf::nome($uf) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Cidade
                    <select name="municipio" required disabled><option value="">Escolha a UF primeiro</option></select>
                </label>
                <label>Cartório
                    <select name="cartorio" required disabled><option value="">Escolha a cidade primeiro</option></select>
                </label>
                <label>Finalidade declarada ao cartório
                    <select name="finalidade">
                        <option value="2" selected>Investigação jurídica sobre o imóvel</option>
                        <option value="1">Avaliação de crédito ou solvência</option>
                        <option value="3">Instrução de processo</option>
                        <option value="4">Sou titular de direito real sobre o imóvel</option>
                        <option value="5">Não declarar</option>
                    </select>
                </label>
            </div>
            <div class="tjgo-grid" id="ci-campos"></div>
            <button type="submit">Ver preço</button>
            <p class="tjgo-muted" id="ci-aviso" role="status" aria-live="polite"></p>
        </form>
        <section class="tjgo-box" id="ci-cotacao" hidden aria-live="polite"></section>
    @endif

    <h2>Seus pedidos</h2>
    @forelse($pedidos as $pedido)
        @php
            $ctx = (array) $pedido->alvo_contexto;
            $cotadaValida = $pedido->estado === \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::COTADA
                && ! app(\App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::class)->vencida($pedido);
            $resumo = \App\Http\Controllers\Dashboard\CertidoesImovelController::resumo($pedido);
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · {{ \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::nome($pedido) }}</h2>
            <p>{{ $ctx['cartorio'] ?? '' }}º RI de {{ $ctx['municipio'] ?? '' }}/{{ $ctx['uf'] ?? '' }}@if($resumo !== '') · {{ $resumo }}@endif @if(isset($ctx['preco']['total'])) · R$ {{ number_format((float) $ctx['preco']['total'], 2, ',', '.') }}@endif</p>
            <p><strong>{{ \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::rotulo($pedido) }}</strong>@if(isset($pedido->correlacao['numero_pedido'])) · protocolo {{ $pedido->correlacao['numero_pedido'] }}@endif</p>
            @if($pedido->estado === \App\Models\CertidaoPedido::FALHOU && $pedido->erro)<p class="tjgo-muted">{{ $pedido->erro }}</p>@endif
            @if($podeAgir && ($cotadaValida || $pedido->estado === \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::COTANDO))
                <button type="button" class="tjgo-secondary" data-ci-estado="{{ route('app.consulta.certidoes-imovel.estado', $pedido) }}">Ver preço e confirmar</button>
            @endif
        </article>
    @empty
        <p class="tjgo-muted">Nenhuma certidão ainda.</p>
    @endforelse
    {{ $pedidos->links() }}
</div>
<script src="{{ asset('js/certidoes-imovel.js') }}?v={{ filemtime(public_path('js/certidoes-imovel.js')) }}" data-spa-init="initCertidoesImovel"></script>
