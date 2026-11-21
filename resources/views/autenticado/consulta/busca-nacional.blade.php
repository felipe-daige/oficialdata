{{-- Tela da busca processual nacional (`/app/consulta/lote/{id}`), 20/11/2026.

     Desenho "A · mapa por estado", aprovado pelo Felipe no celular e no computador: a mesma grade de
     quadrados do catálogo e da documentação da API, com a cor dizendo onde achou processo, o que está
     rodando e o que está na fila. Com ~97 pesquisas, a tela genérica do lote virava ~97 cards.
     A tela de sempre continua em `?visao=completa` (reconsulta, exportação, cada bloco cru).

     O corpo vem de `partials/busca-nacional-corpo` e é trocado inteiro pelo polling a cada 5 s
     enquanto a busca roda; o estado escolhido e os `<details>` abertos sobrevivem à troca.
     Spec: docs/plataforma/api/busca-processual-nacional.md §12. --}}
@php
    $alvo = $painel['alvo'];
@endphp
<link rel="stylesheet" href="/css/busca-nacional-lote.css?v={{ filemtime(public_path('css/busca-nacional-lote.css')) }}">
<div class="bnp" data-bnp
     data-bnp-url="{{ route('app.consulta.lote.busca-nacional', ['id' => $lote->id]) }}"
     data-bnp-terminal="{{ $painel['terminal'] ? '1' : '0' }}">
    <header class="bnp-cab">
        {{-- `data-no-active`: sem ele o `setActiveLink` do layout pinta o link de cinza (e de claro no escuro). --}}
        <a href="{{ route('app.consulta.historico') }}" data-link data-no-active class="bnp-voltar">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
            Histórico de consultas
        </a>
        <p class="bnp-cab__tipo">Busca processual nacional · protocolo {{ $lote->id }}</p>
        <h1 class="bnp-cab__nome">{{ $alvo['nome'] ?: ($alvo['documento'] ?? 'Busca processual nacional') }}</h1>
        <p class="bnp-meta">
            {{-- Sem nome, o título já é o documento: não repetir. --}}
            @if ($alvo['nome'] && $alvo['documento']){{ $alvo['tipo'] }} {{ $alvo['documento'] }} · @endif{{ $painel['previstas'] }} pesquisas em {{ $painel['distintos'] }} tribunais
        </p>
        <a href="{{ route('app.consulta.lote.show', ['id' => $lote->id, 'visao' => 'completa']) }}" data-link data-no-active class="bnp-link">Ver cada pesquisa em detalhe</a>
    </header>

    @include('autenticado.consulta.partials.busca-nacional-corpo')
</div>
<script>
(function () {
    var raiz = document.querySelector('[data-bnp]');
    if (!raiz || raiz.dataset.bnpLigado === '1') return;
    raiz.dataset.bnpLigado = '1';
    var escolhido = '';
    var timer = null;

    // O estado escolhido vale para o quadrado (aria-pressed) e para o painel (hidden). A cor é do CSS.
    function aplicar() {
        raiz.querySelectorAll('[data-bnp-uf]').forEach(function (b) {
            b.setAttribute('aria-pressed', b.getAttribute('data-bnp-uf') === escolhido ? 'true' : 'false');
        });
        raiz.querySelectorAll('[data-bnp-painel]').forEach(function (p) {
            p.hidden = p.getAttribute('data-bnp-painel') !== escolhido;
        });
    }

    raiz.addEventListener('click', function (e) {
        var uf = e.target.closest('[data-bnp-uf]');
        if (uf) {
            var novo = uf.getAttribute('data-bnp-uf');
            escolhido = escolhido === novo ? '' : novo;
            aplicar();
            // Celular: o painel fica abaixo do mapa; leva o olho até ele.
            var painel = escolhido && raiz.querySelector('[data-bnp-painel="' + escolhido + '"]');
            if (painel && painel.getBoundingClientRect().top > window.innerHeight - 120) {
                painel.scrollIntoView({ block: 'nearest', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            }
            return;
        }
        if (e.target.closest('[data-bnp-fechar]')) {
            var anterior = escolhido;
            escolhido = '';
            aplicar();
            var quadrado = raiz.querySelector('[data-bnp-uf="' + anterior + '"]');
            if (quadrado) quadrado.focus({ preventScroll: true });
        }
    });

    // Polling: troca o corpo inteiro e devolve o estado escolhido e os <details> abertos.
    function atualizar() {
        var url = raiz.getAttribute('data-bnp-url');
        fetch(url, { headers: { 'Accept': 'text/html' }, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                var terminal = r.headers.get('X-Busca-Terminal') === '1';
                return r.text().then(function (html) { return { html: html, terminal: terminal }; });
            })
            .then(function (res) {
                if (!document.body.contains(raiz)) return parar();
                var abertos = Array.prototype.map.call(raiz.querySelectorAll('details[open][data-bnp-det]'), function (d) {
                    return d.getAttribute('data-bnp-det');
                });
                var atual = raiz.querySelector('[data-bnp-corpo]');
                var molde = document.createElement('div');
                molde.innerHTML = res.html.trim();
                var novo = molde.querySelector('[data-bnp-corpo]');
                if (atual && novo) {
                    atual.replaceWith(novo);
                    abertos.forEach(function (chave) {
                        var d = raiz.querySelector('details[data-bnp-det="' + chave + '"]');
                        if (d) d.open = true;
                    });
                    aplicar();
                }
                if (res.terminal) {
                    raiz.setAttribute('data-bnp-terminal', '1');
                    parar();
                }
            })
            .catch(function () { /* rede instável: tenta de novo no próximo ciclo */ });
    }
    function parar() {
        if (timer) { clearInterval(timer); timer = null; }
    }
    if (raiz.getAttribute('data-bnp-terminal') !== '1') {
        timer = setInterval(atualizar, 5000);
    }
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.buscaNacionalPainel = parar;
})();
</script>
