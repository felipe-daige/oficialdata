// Monitor registral: cotação ao vivo no ONR (R$ 0), confirmação com débito único.
// Contrato: docs/provedores/onr/produtos-novos.md.
(function () {
    'use strict';
    window.initMonitorRegistral = function () {
        var raiz = document.getElementById('monitor-registral');
        if (!raiz || raiz._mr) return;
        raiz._mr = true;
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var form = raiz.querySelector('#mr-form');
        var painel = raiz.querySelector('#mr-cotacao');
        var aviso = raiz.querySelector('#mr-aviso');
        var timer = null;
        var vivo = true;
        var cidades = {};

        function pedir(url, corpo) {
            var opts = { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
            if (corpo !== undefined) {
                opts.method = 'POST';
                opts.headers['Content-Type'] = 'application/json';
                opts.headers['X-CSRF-TOKEN'] = csrf;
                opts.body = JSON.stringify(corpo);
            }
            return fetch(url, opts).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) {
                    if (!r.ok) {
                        var msg = d.message || 'Não foi possível concluir agora. Tente de novo.';
                        if (d.errors) msg = d.errors[Object.keys(d.errors)[0]][0];
                        throw new Error(msg);
                    }
                    return d;
                });
            });
        }
        function brl(v) { return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
        function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
        function mostrar(html) { if (!painel) return; painel.hidden = false; painel.innerHTML = html; }

        function acompanhar(url) {
            clearTimeout(timer);
            mostrar('<p>Consultando o valor no cartório, leva até 1 minuto…</p>');
            if (painel) painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            (function volta() {
                if (!vivo) return;
                pedir(url).then(function (d) {
                    if (!vivo) return;
                    if (d.estado === 'mr_cotando') { timer = setTimeout(volta, 3000); return; }
                    if (d.estado === 'mr_cotada') { cotacao(d); return; }
                    mostrar('<p><strong>' + esc(d.rotulo) + '</strong></p>' + (d.erro ? '<p class="tjgo-muted">' + esc(d.erro) + '</p>' : ''));
                }).catch(function (e) { mostrar('<p>' + esc(e.message) + '</p>'); });
            })();
        }

        function cotacao(d) {
            if (d.vencida) { mostrar('<p><strong>Preço vencido, peça de novo.</strong></p>'); return; }
            var periodo = d.cotacao && d.cotacao.inicio ? '<p>Período: ' + esc(d.cotacao.inicio) + ' a ' + esc(d.cotacao.termino) + ', ou até a primeira mudança na matrícula.</p>' : '';
            mostrar('<h2>Preço</h2>' + periodo + '<table><tbody>'
                + '<tr><td>Cartório (emolumentos e ISS)</td><td>' + brl(d.preco.emolumento) + '</td></tr>'
                + '<tr><td>Taxa OficialData</td><td>' + brl(d.preco.total - d.preco.emolumento) + '</td></tr>'
                + '<tr class="mr-total"><td>Total</td><td>' + brl(d.preco.total) + '</td></tr></tbody></table>'
                + '<label><input type="checkbox" id="mr-aceite"> Entendo que o valor pago ao cartório não volta depois do envio.</label>'
                + '<button type="button" id="mr-confirmar" disabled>Confirmar e pagar ' + brl(d.preco.total) + '</button> '
                + '<button type="button" id="mr-cancelar" class="tjgo-secondary">Cancelar</button>'
                + '<p class="tjgo-muted" id="mr-msg" role="status"></p>');
            var aceite = painel.querySelector('#mr-aceite');
            var confirmar = painel.querySelector('#mr-confirmar');
            var msg = painel.querySelector('#mr-msg');
            aceite.addEventListener('change', function () { confirmar.disabled = !aceite.checked; });
            confirmar.addEventListener('click', function () {
                confirmar.disabled = true;
                pedir(d.confirmar_url, { versao: d.versao, aceite: 1 })
                    .then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; confirmar.disabled = !aceite.checked; });
            });
            painel.querySelector('#mr-cancelar').addEventListener('click', function () {
                pedir(d.cancelar_url, {}).then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; });
            });
        }

        if (form) {
            var uf = form.querySelector('[name=uf]');
            var cidade = form.querySelector('[name=municipio]');
            var cartorio = form.querySelector('[name=cartorio]');

            uf.addEventListener('change', function () {
                cidade.disabled = true;
                cartorio.disabled = true;
                cartorio.innerHTML = '<option value="">Escolha a cidade primeiro</option>';
                cidade.innerHTML = '<option value="">Carregando…</option>';
                if (!uf.value) { cidade.innerHTML = '<option value="">Escolha a UF primeiro</option>'; return; }
                pedir(raiz.dataset.urlCartorios.replace('__UF__', uf.value)).then(function (d) {
                    cidades = {};
                    var opcoes = ['<option value="">Escolha</option>'];
                    d.municipios.forEach(function (m) {
                        cidades[m.municipio] = m.cartorios;
                        opcoes.push('<option value="' + esc(m.municipio) + '">' + esc(m.municipio) + '</option>');
                    });
                    cidade.innerHTML = opcoes.join('');
                    cidade.disabled = false;
                }).catch(function (e) { cidade.innerHTML = '<option value="">' + esc(e.message) + '</option>'; });
            });

            cidade.addEventListener('change', function () {
                var lista = cidades[cidade.value] || [];
                cartorio.innerHTML = lista.map(function (c) { return '<option value="' + c.numero + '">' + esc(c.numero + 'º cartório') + '</option>'; }).join('');
                cartorio.disabled = lista.length === 0;
            });

            form.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var matricula = form.querySelector('[name=matricula]').value.trim();
                if (!uf.value || !cidade.value || !cartorio.value || !matricula) {
                    aviso.textContent = 'Escolha a UF, a cidade, o cartório e informe a matrícula.';
                    return;
                }
                aviso.textContent = '';
                var botao = form.querySelector('button[type=submit]');
                botao.disabled = true;
                pedir(raiz.dataset.urlCotar, { uf: uf.value, municipio: cidade.value, cartorio: Number(cartorio.value), matricula: matricula })
                    .then(function (r) { acompanhar(r.estado_url); })
                    .catch(function (e) { aviso.textContent = e.message; })
                    .then(function () { botao.disabled = false; });
            });
        }

        raiz.addEventListener('click', function (ev) {
            var alvo = ev.target.closest('[data-mr-estado]');
            if (alvo) acompanhar(alvo.getAttribute('data-mr-estado'));
        });

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.monitorRegistral = function () {
            vivo = false;
            clearTimeout(timer);
        };
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initMonitorRegistral);
    else window.initMonitorRegistral();
})();
