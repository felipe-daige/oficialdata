@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<style>
#pesquisa-qualificada fieldset{border:0;padding:0;margin:16px 0 0}
#pesquisa-qualificada legend{font-size:14px;font-weight:600;margin-bottom:8px}
#pesquisa-qualificada .pq-lista{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px}
#pesquisa-qualificada .pq-lista label{padding:8px 10px;border:1px solid var(--ui-border);border-radius:6px}
#pesquisa-qualificada table{width:100%;border-collapse:collapse;margin:8px 0;font-size:15px}
#pesquisa-qualificada td{padding:8px 0;border-bottom:1px solid var(--ui-border)}
#pesquisa-qualificada td:last-child{text-align:right;white-space:nowrap}
#pesquisa-qualificada tr.pq-total td{font-weight:700;border-bottom:0}
#pesquisa-qualificada button[disabled]{opacity:.55;cursor:not-allowed}
</style>
<div class="tjgo-atendimento" id="pesquisa-qualificada"
     data-url-cartorios="{{ route('app.consulta.pesquisa-qualificada.cartorios', '__UF__') }}"
     data-url-cotar="{{ route('app.consulta.pesquisa-qualificada.cotar') }}">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Pesquisa qualificada de imóveis</h1>
    <p>Confirma, nos cartórios escolhidos, os imóveis em que o CPF ou CNPJ tem direito registrado. Sem ocorrência, a resposta é automática na origem. Se houver ocorrência, cada cartório tem até {{ \App\Services\Consultas\Cartorio\PesquisaQualificada::PRAZO_DIAS_UTEIS }} dias úteis para responder.</p>
    <p class="tjgo-muted">O preço de cada cartório vem do ONR na hora. Nada é cobrado até você confirmar.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif

    @if($podeAgir)
        <form class="tjgo-box" id="pq-form" novalidate>
            <h2>Nova pesquisa</h2>
            <div class="tjgo-grid">
                <label>CPF ou CNPJ <input name="documento" required maxlength="20" autocomplete="off" placeholder="000.000.000-00"></label>
                <label>UF
                    <select name="uf" required>
                        <option value="">Escolha</option>
                        @foreach($ufs as $uf)
                            <option value="{{ $uf }}">{{ $uf }} · {{ \App\Support\Uf::nome($uf) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Cidade
                    <select name="municipio" required disabled>
                        <option value="">Escolha a UF primeiro</option>
                    </select>
                </label>
            </div>
            <fieldset id="pq-cartorios" hidden>
                <legend>Cartórios (todos marcados; desmarque os que não quiser)</legend>
                <div class="pq-lista"></div>
            </fieldset>
            <button type="submit">Ver preço</button>
            <p class="tjgo-muted" id="pq-aviso" role="status" aria-live="polite"></p>
        </form>
        <section class="tjgo-box" id="pq-cotacao" hidden aria-live="polite"></section>
    @endif

    <h2>Seus pedidos</h2>
    @forelse($pedidos as $pedido)
        @php
            $ctx = (array) $pedido->alvo_contexto;
            $cotadaValida = $pedido->estado === \App\Services\Consultas\Cartorio\PesquisaQualificada::COTADA
                && ! app(\App\Services\Consultas\Cartorio\PesquisaQualificada::class)->vencida($pedido);
            $n = count((array) ($ctx['cartorios'] ?? []));
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · {{ \App\Support\Documento::formatar($pedido->alvo_documento) }}</h2>
            <p>{{ $ctx['municipio'] ?? '' }}/{{ $ctx['uf'] ?? '' }} · {{ $n }} {{ $n === 1 ? 'cartório' : 'cartórios' }}@if(isset($ctx['preco']['total'])) · R$ {{ number_format((float) $ctx['preco']['total'], 2, ',', '.') }}@endif</p>
            <p><strong>{{ \App\Services\Consultas\Cartorio\PesquisaQualificada::rotulo($pedido) }}</strong>@if(isset($pedido->correlacao['numero_pedido'])) · protocolo {{ $pedido->correlacao['numero_pedido'] }}@endif</p>
            @if($pedido->estado === \App\Models\CertidaoPedido::FALHOU && $pedido->erro)<p class="tjgo-muted">{{ $pedido->erro }}</p>@endif
            @if($podeAgir && ($cotadaValida || $pedido->estado === \App\Services\Consultas\Cartorio\PesquisaQualificada::COTANDO))
                <button type="button" class="tjgo-secondary" data-pq-estado="{{ route('app.consulta.pesquisa-qualificada.estado', $pedido) }}">Ver preço e confirmar</button>
            @endif
        </article>
    @empty
        <p class="tjgo-muted">Nenhuma pesquisa ainda.</p>
    @endforelse
    {{ $pedidos->links() }}
</div>
<script src="{{ asset('js/pesquisa-qualificada.js') }}?v={{ filemtime(public_path('js/pesquisa-qualificada.js')) }}" data-spa-init="initPesquisaQualificada"></script>
