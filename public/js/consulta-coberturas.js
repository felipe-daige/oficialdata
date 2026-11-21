(function () {
    'use strict';

    window.initConsultaCoberturas = function () {
        var host = document.getElementById('consulta-coberturas');
        if (!host || host._coberturasInicializadas) return;
        host._coberturasInicializadas = true;
        var status = host.querySelector('[role="status"]');
        Array.from(host.children).forEach(function (filho) { if (filho !== status) filho.remove(); });
        status.hidden = true;
        var pendentes = {};
        var carregados = {};
        var ultimoPedido = 0;
        var paineis = {
            abrirCoberturaCndMunicipal: 'municipal', abrirCoberturaTrf: 'trf',
            abrirCoberturaCeat: 'ceat', abrirCoberturaOnr: 'onr',
            abrirCoberturaPrevia: 'previa', abrirCoberturaObito: 'obito',
            abrirCoberturaNacional: 'nacional'
        };
        Object.keys(paineis).forEach(function (nome) {
            var abrir = null;
            var solicitar = function () {
                var args = Array.prototype.slice.call(arguments);
                var pedido = ++ultimoPedido;
                if (carregados[nome]) { status.hidden = true; return abrir.apply(window, args); }
                status.textContent = 'Carregando cobertura…';
                status.hidden = false;
                if (!pendentes[nome]) {
                    pendentes[nome] = fetch(host.dataset.url + '/' + paineis[nome], {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
                    }).then(function (resposta) {
                        if (!resposta.ok || resposta.redirected) throw new Error('Cobertura indisponível');
                        return resposta.text();
                    }).then(function (html) {
                        if (!host.isConnected) return;
                        var fragmento = document.createElement('template');
                        fragmento.innerHTML = html;
                        var scripts = Array.from(fragmento.content.querySelectorAll('script:not([type="application/json"])'));
                        scripts.forEach(function (script) { script.remove(); });
                        host.appendChild(fragmento.content);
                        scripts.forEach(function (script) {
                            var executavel = document.createElement('script');
                            executavel.textContent = script.textContent;
                            host.appendChild(executavel);
                            executavel.remove();
                        });
                        abrir = window[nome];
                        window[nome] = solicitar;
                        carregados[nome] = true;
                    }).finally(function () { delete pendentes[nome]; });
                }
                return pendentes[nome].then(function () {
                    if (!host.isConnected || pedido !== ultimoPedido) return;
                    status.hidden = true;
                    abrir.apply(window, args);
                }).catch(function () {
                    if (!host.isConnected || pedido !== ultimoPedido) return;
                    status.textContent = 'Não foi possível carregar a cobertura. Clique novamente para tentar.';
                    status.hidden = false;
                });
            };
            window[nome] = solicitar;
        });
    };
    window.initConsultaCoberturas();
})();
