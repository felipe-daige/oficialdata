@include('autenticado.consulta.partials._tjgo-atendimento-estilos')
<style>
#eprotocolo table{width:100%;border-collapse:collapse;margin:8px 0;font-size:15px}
#eprotocolo td{padding:8px 0;border-bottom:1px solid var(--ui-border)}
#eprotocolo td:last-child{text-align:right;white-space:nowrap}
#eprotocolo tr.ep-total td{font-weight:700;border-bottom:0}
#eprotocolo fieldset{border:0;padding:0;margin:16px 0 0}
#eprotocolo legend{font-size:15px;font-weight:700;margin-bottom:8px}
#eprotocolo .ep-parte{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr) auto;gap:10px;align-items:end;margin-bottom:8px}
#eprotocolo .ep-parte button{margin-top:0}
#eprotocolo button[disabled]{opacity:.55;cursor:not-allowed}
@media(max-width:640px){#eprotocolo .ep-parte{grid-template-columns:1fr}}
</style>
<div class="tjgo-atendimento" id="eprotocolo"
     data-url-cartorios="{{ route('app.consulta.eprotocolo.cartorios', '__UF__') }}"
     data-url-titulo="{{ route('app.consulta.eprotocolo.titulo') }}"
     data-url-cotar="{{ route('app.consulta.eprotocolo.cotar') }}">
    <a href="{{ route('app.consulta.nova') }}" data-link>Voltar ao catálogo</a>
    <h1>Protocolo eletrônico</h1>
    <p>Envie um título (escritura, instrumento particular, ordem judicial e outros) ao cartório de registro de imóveis, para registro ou só para exame e cálculo. O cartório prenota, analisa e pode pedir exigências ou o pagamento do registro: nós acompanhamos e avisamos. {{ \App\Support\RegistroImoveisApresentacao::PRAZO_PROTOCOLO }}</p>
    <p class="tjgo-muted">O valor da prenotação vem do ONR antes de você confirmar. Nada é cobrado até lá.</p>
    @if(session('status'))<div class="tjgo-box" role="status">{{ session('status') }}</div>@endif

    @if($podeAgir)
        <form class="tjgo-box" id="ep-form" novalidate>
            <h2>Novo protocolo</h2>
            <div class="tjgo-grid">
                <label>UF
                    <select name="uf" required>
                        <option value="">Escolha</option>
                        @foreach($ufs as $uf)
                            <option value="{{ $uf }}">{{ $uf }} · {{ \App\Support\Uf::nome($uf) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Cidade <select name="municipio" required disabled><option value="">Escolha a UF primeiro</option></select></label>
                <label>Cartório <select name="cartorio" required disabled><option value="">Escolha a cidade primeiro</option></select></label>
                <label>Serviço
                    <select name="servico" required>
                        @foreach(\App\Services\Consultas\Cartorio\EProtocolo::SERVICOS as $v => $r)<option value="{{ $v }}">{{ $r }}</option>@endforeach
                    </select>
                </label>
                <label>Tipo do título
                    <select name="tipo_documento" required>
                        <option value="">Escolha</option>
                        @foreach(\App\Services\Consultas\Cartorio\EProtocolo::TIPOS_DOC as $v => $r)<option value="{{ $v }}">{{ $r }}</option>@endforeach
                    </select>
                </label>
                <label>Data do título <input name="data_titulo" required maxlength="10" placeholder="dd/mm/aaaa" inputmode="numeric" autocomplete="off"></label>
                <label>Livro (opcional) <input name="livro" maxlength="20" autocomplete="off"></label>
                <label>Folhas (opcional) <input name="folhas" maxlength="20" autocomplete="off" placeholder="Ex.: 10-12"></label>
                <label style="grid-column:1/-1">Título em PDF (até {{ \App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB }} MB)
                    <input type="file" accept=".pdf,application/pdf" data-ep-titulo>
                    <span class="tjgo-muted" data-ep-titulo-estado role="status" aria-live="polite"></span>
                </label>
            </div>
            @foreach(['outorgantes' => 'Outorgantes (quem vende ou transmite)', 'outorgados' => 'Outorgados (quem compra ou recebe)'] as $chave => $rotulo)
                <fieldset data-ep-partes="{{ $chave }}">
                    <legend>{{ $rotulo }}</legend>
                    <p class="tjgo-muted">Obrigatório na escritura pública.</p>
                    <div data-ep-lista></div>
                    <button type="button" class="tjgo-secondary" data-ep-adicionar>Adicionar</button>
                </fieldset>
            @endforeach
            <fieldset data-ep-tabeliao hidden>
                <legend>Tabelionato da escritura</legend>
                <div class="tjgo-grid">
                    <label>Data da lavratura <input data-tab="data_lavratura" maxlength="10" placeholder="dd/mm/aaaa" inputmode="numeric"></label>
                    <label>Nome ou número do tabelionato <input data-tab="nome" maxlength="100"></label>
                    <label>Estado
                        <select data-tab="uf"><option value="">Escolha</option>@foreach(\App\Support\Uf::TODAS as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach</select>
                    </label>
                    <label>Cidade (opcional) <input data-tab="cidade" maxlength="100"></label>
                    <label>Comarca (opcional) <input data-tab="comarca" maxlength="100"></label>
                    <label>CNS do tabelião (opcional) <input data-tab="cns" maxlength="8" inputmode="numeric"></label>
                    <label>Livro (opcional) <input data-tab="livro" maxlength="20"></label>
                    <label>Folha (opcional) <input data-tab="folha" maxlength="20"></label>
                </div>
            </fieldset>
            <button type="submit">Ver preço</button>
            <p class="tjgo-muted" id="ep-aviso" role="status" aria-live="polite"></p>
        </form>
        <section class="tjgo-box" id="ep-cotacao" hidden aria-live="polite"></section>
    @endif

    <h2>Seus protocolos</h2>
    @forelse($pedidos as $pedido)
        @php
            $ctx = (array) $pedido->alvo_contexto;
            $cotadaValida = $pedido->estado === \App\Services\Consultas\Cartorio\EProtocolo::COTADA
                && ! app(\App\Services\Consultas\Cartorio\EProtocolo::class)->vencida($pedido);
        @endphp
        <article class="tjgo-box">
            <h2>#{{ $pedido->id }} · {{ \App\Services\Consultas\Cartorio\EProtocolo::TIPOS_DOC[$ctx['tipo_documento'] ?? ''] ?? 'Título' }}</h2>
            <p>{{ $ctx['cartorio'] ?? '' }}º RI de {{ $ctx['municipio'] ?? '' }}/{{ $ctx['uf'] ?? '' }} · título de {{ $ctx['data_titulo'] ?? '' }}@if(isset($ctx['preco']['total'])) · R$ {{ number_format((float) $ctx['preco']['total'], 2, ',', '.') }}@endif</p>
            <p><strong>{{ \App\Services\Consultas\Cartorio\EProtocolo::rotulo($pedido) }}</strong>@if(isset($pedido->correlacao['numero_pedido'])) · protocolo {{ $pedido->correlacao['numero_pedido'] }}@endif</p>
            @if($pedido->estado === \App\Models\CertidaoPedido::FALHOU && $pedido->erro)<p class="tjgo-muted">{{ $pedido->erro }}</p>@endif
            @if($podeAgir && ($cotadaValida || $pedido->estado === \App\Services\Consultas\Cartorio\EProtocolo::COTANDO))
                <button type="button" class="tjgo-secondary" data-ep-estado="{{ route('app.consulta.eprotocolo.estado', $pedido) }}">Ver preço e confirmar</button>
            @endif
        </article>
    @empty
        <p class="tjgo-muted">Nenhum protocolo ainda.</p>
    @endforelse
    {{ $pedidos->links() }}
</div>
<script src="{{ asset('js/eprotocolo.js') }}?v={{ filemtime(public_path('js/eprotocolo.js')) }}" data-spa-init="initEProtocolo"></script>
