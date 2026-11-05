/**
 * Coletor de telas vistas. O SPA troca só o #app, então o servidor não enxerga mudança de tela:
 * o evento nasce aqui e vai para POST /app/eventos-uso (EventoUsoController).
 *
 * Carregado UMA vez pelo layout autenticado (sobrevive às navegações do SPA, como topbar.js).
 * 🔴 NÃO registrar em window._cleanupFunctions: o spa.js executa e ZERA esse mapa a cada
 * navegação, o que removeria este listener na primeira troca de tela e o coletor morreria.
 * A proteção contra contagem em dobro é o flag `__analistaEventos` (script carregado 2x).
 *
 * LACUNAS DELIBERADAS (não são bug):
 *  - Tela vista por menos de 300 ms (MIN_MS) não é enviada: é redirecionamento, não leitura.
 *  - Só o PATHNAME vai: query e hash ficam de fora porque carregam busca com CPF/CNPJ.
 *  - Navegação para o mesmo path (paginação, filtro) não abre tela nova; o tempo segue somando.
 * ONDE OLHAR PRIMEIRO se `eventos_uso` ficar sem linhas de tela_vista: o sendBeacon não enxerga a
 * resposta, então um 419 (token CSRF no corpo, `_token`, quebrou) ou um 422 passam em silêncio.
 */
(function () {
    if (window.__analistaEventos) return;
    window.__analistaEventos = true;

    var URL_ENVIO = '/app/eventos-uso';
    var MAX_LOTE = 20;
    var MAX_MS = 3600000;
    var MIN_MS = 300; // abaixo disso é redirecionamento, não tela vista

    var sessaoId = null;
    try {
        sessaoId = sessionStorage.getItem('analista_sessao');
        if (!sessaoId) {
            sessaoId = 'aba-' + Math.random().toString(36).slice(2, 12);
            sessionStorage.setItem('analista_sessao', sessaoId);
        }
    } catch (e) {
        sessaoId = 'aba-' + Math.random().toString(36).slice(2, 12);
    }

    var telaAtual = location.pathname;
    var entrada = Date.now();
    var fila = [];

    function token() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function fecharTela() {
        if (entrada === null) return;
        var ms = Math.min(Date.now() - entrada, MAX_MS);
        entrada = null;
        if (ms >= MIN_MS && telaAtual.indexOf('/app') === 0) {
            fila.push({ tela: telaAtual.slice(0, 120), duracao_ms: ms, sessao_id: sessaoId });
        }
    }

    function soPath(valor) {
        return String(valor || '').split('#')[0].split('?')[0];
    }

    // Um lote por chamada, SEM recursão: falha persistente (419, offline) devolve o lote à fila e
    // só tenta de novo no próximo evento, nunca em laço.
    function enviar() {
        if (!fila.length) return;
        var lote = fila.splice(0, MAX_LOTE);
        // sendBeacon não leva cabeçalho: o token CSRF vai no corpo (_token).
        var corpo = new Blob([JSON.stringify({ _token: token(), eventos: lote })], { type: 'application/json' });
        try {
            if (!(navigator.sendBeacon && navigator.sendBeacon(URL_ENVIO, corpo))) {
                fila = lote.concat(fila).slice(0, MAX_LOTE * 5);
            }
        } catch (e) { /* telemetria nunca atrapalha a tela */ }
    }

    document.addEventListener('spa:navegou', function (evento) {
        var d = evento.detail || {};
        // O SPA ora manda path, ora url completa; em ambos só o pathname interessa.
        var destino = soPath(d.url ? String(d.url).replace(location.origin, '') : (d.path || location.pathname));
        if (destino === telaAtual && entrada !== null) return; // paginação/filtro: mesma tela
        fecharTela();
        enviar();
        telaAtual = destino;
        entrada = Date.now();
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            fecharTela();
            enviar();
        } else if (entrada === null) {
            entrada = Date.now(); // voltou à aba: o tempo escondido não conta
        }
    });
})();
