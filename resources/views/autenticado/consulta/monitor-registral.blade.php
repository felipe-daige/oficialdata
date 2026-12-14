@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<style>
#monitor-registral table{width:100%;border-collapse:collapse;margin:8px 0;font-size:15px}
#monitor-registral td{padding:8px 0;border-bottom:1px solid var(--ui-border)}
#monitor-registral td:last-child{text-align:right;white-space:nowrap}
#monitor-registral tr.mr-total td{font-weight:700;border-bottom:0}
#monitor-registral button[disabled]{opacity:.55;cursor:not-allowed}
</style>
<div class="tjgo-atendimento" id="monitor-registral"
     data-url-cartorios="{{ route('app.consulta.monitor-registral.cartorios', '__UF__') }}"
     data-url-cotar="{{ route('app.consulta.monitor-registral.cotar') }}">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Monitor registral</h1>
    <p>O cartório vigia uma matrícula por 30 dias corridos, incluindo fins de semana, e avisa na primeira mudança registrada nela (registro ou averbação). Bom para acompanhar um imóvel entre a negociação e a escritura.</p>
    <p class="tjgo-muted">O valor do cartório vem na hora. Nada é cobrado até você confirmar.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif

    @if($podeAgir)
        <form class="tjgo-box" id="mr-form" novalidate>
            <h2>Novo monitoramento</h2>
            <div class="tjgo-grid">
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
                <label>Matrícula <input name="matricula" required maxlength="20" inputmode="numeric" autocomplete="off" placeholder="Ex.: 12345"></label>
            </div>
            <button type="submit">Ver preço</button>
            <p class="tjgo-muted" id="mr-aviso" role="status" aria-live="polite"></p>
        </form>
        <section class="tjgo-box" id="mr-cotacao" hidden aria-live="polite"></section>
    @endif

    <h2>Seus monitoramentos</h2>
    @forelse($pedidos as $pedido)
        @php
            $ctx = (array) $pedido->alvo_contexto;
            $cotadaValida = $pedido->estado === \App\Services\Consultas\Cartorio\MonitorRegistral::COTADA
                && ! app(\App\Services\Consultas\Cartorio\MonitorRegistral::class)->vencida($pedido);
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · matrícula {{ $ctx['matricula'] ?? '' }}</h2>
            <p>{{ $ctx['cartorio'] ?? '' }}º RI de {{ $ctx['municipio'] ?? '' }}/{{ $ctx['uf'] ?? '' }}@if(isset($ctx['preco']['total'])) · R$ {{ number_format((float) $ctx['preco']['total'], 2, ',', '.') }}@endif @if(isset($ctx['cotacao']['termino'])) · até {{ $ctx['cotacao']['termino'] }}@endif</p>
            <p><strong>{{ \App\Services\Consultas\Cartorio\MonitorRegistral::rotulo($pedido) }}</strong>@if(isset($pedido->correlacao['numero_pedido'])) · protocolo {{ $pedido->correlacao['numero_pedido'] }}@endif</p>
            @if($pedido->estado === \App\Models\CertidaoPedido::FALHOU && $pedido->erro)<p class="tjgo-muted">{{ $pedido->erro }}</p>@endif
            @if($podeAgir && ($cotadaValida || $pedido->estado === \App\Services\Consultas\Cartorio\MonitorRegistral::COTANDO))
                <button type="button" class="tjgo-secondary" data-mr-estado="{{ route('app.consulta.monitor-registral.estado', $pedido) }}">Ver preço e confirmar</button>
            @endif
        </article>
    @empty
        <p class="tjgo-muted">Nenhum monitoramento ainda.</p>
    @endforelse
    {{ $pedidos->links() }}
</div>
<script src="{{ asset('js/monitor-registral.js') }}?v={{ filemtime(public_path('js/monitor-registral.js')) }}" data-spa-init="initMonitorRegistral"></script>
