// Pesquisa qualificada: cotação ao vivo no ONR (R$ 0), confirmação com débito único.
// Contrato: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
(function () {
    'use strict';
    window.initPesquisaQualificada = function () {
        var raiz = document.getElementById('pesquisa-qualificada');
        if (!raiz || raiz._pq) return;
        raiz._pq = true;
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var form = raiz.querySelector('#pq-form');
        var painel = raiz.querySelector('#pq-cotacao');
        var aviso = raiz.querySelector('#pq-aviso');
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
            mostrar('<p>Cotando no ONR, leva uns 20 segundos…</p>');
            if (painel) painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            (function volta() {
                if (!vivo) return;
                pedir(url).then(function (d) {
                    if (!vivo) return;
                    if (d.estado === 'qualif_cotando') { timer = setTimeout(volta, 3000); return; }
                    if (d.estado === 'qualif_cotada') { cotacao(d); return; }
                    mostrar('<p><strong>' + esc(d.rotulo) + '</strong></p>' + (d.erro ? '<p class="tjgo-muted">' + esc(d.erro) + '</p>' : ''));
                }).catch(function (e) { mostrar('<p>' + esc(e.message) + '</p>'); });
            })();
        }

        function cotacao(d) {
            if (d.vencida) { mostrar('<p><strong>Preço vencido, peça de novo.</strong></p>'); return; }
            var linhas = (d.cartorios || []).map(function (c) {
                return '<tr><td>' + esc(c.nome || (c.numero + 'º Cartório')) + '</td><td>' + brl(c.total) + '</td></tr>';
            }).join('');
            mostrar('<h2>Preço</h2><table><tbody>' + linhas
                + '<tr><td>Taxa OficialData</td><td>' + brl(d.preco.taxa_servico) + '</td></tr>'
                + '<tr class="pq-total"><td>Total</td><td>' + brl(d.preco.total) + '</td></tr></tbody></table>'
                + '<label><input type="checkbox" id="pq-aceite"> Entendo que o valor pago ao cartório não volta depois do envio.</label>'
                + '<button type="button" id="pq-confirmar" disabled>Confirmar e pagar ' + brl(d.preco.total) + '</button> '
                + '<button type="button" id="pq-cancelar" class="tjgo-secondary">Cancelar</button>'
                + '<p class="tjgo-muted" id="pq-msg" role="status"></p>');
            var aceite = painel.querySelector('#pq-aceite');
            var confirmar = painel.querySelector('#pq-confirmar');
            var msg = painel.querySelector('#pq-msg');
            aceite.addEventListener('change', function () { confirmar.disabled = !aceite.checked; });
            confirmar.addEventListener('click', function () {
                confirmar.disabled = true;
                pedir(d.confirmar_url, { versao: d.versao, aceite: 1 })
                    .then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; confirmar.disabled = !aceite.checked; });
            });
            painel.querySelector('#pq-cancelar').addEventListener('click', function () {
                pedir(d.cancelar_url, {}).then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; });
            });
        }

        if (form) {
            var uf = form.querySelector('[name=uf]');
            var cidade = form.querySelector('[name=municipio]');
            var caixa = form.querySelector('#pq-cartorios');
            var lista = caixa.querySelector('.pq-lista');

            uf.addEventListener('change', function () {
                cidade.disabled = true;
                caixa.hidden = true;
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
                var cartorios = cidades[cidade.value] || [];
                lista.innerHTML = cartorios.map(function (c) {
                    return '<label><input type="checkbox" name="cartorios" value="' + c.numero + '" checked> ' + esc(c.numero + 'º cartório') + '</label>';
                }).join('');
                caixa.hidden = cartorios.length === 0;
            });

            form.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var marcados = Array.prototype.map.call(form.querySelectorAll('[name=cartorios]:checked'), function (i) { return Number(i.value); });
                if (!form.documento.value.trim() || !uf.value || !cidade.value || marcados.length === 0) {
                    aviso.textContent = 'Preencha o CPF ou CNPJ, a UF, a cidade e marque ao menos um cartório.';
                    return;
                }
                aviso.textContent = '';
                var botao = form.querySelector('button[type=submit]');
                botao.disabled = true;
                pedir(raiz.dataset.urlCotar, { documento: form.documento.value, uf: uf.value, municipio: cidade.value, cartorios: marcados })
                    .then(function (r) { acompanhar(r.estado_url); })
                    .catch(function (e) { aviso.textContent = e.message; })
                    .then(function () { botao.disabled = false; });
            });
        }

        raiz.addEventListener('click', function (ev) {
            var alvo = ev.target.closest('[data-pq-estado]');
            if (alvo) acompanhar(alvo.getAttribute('data-pq-estado'));
        });

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.pesquisaQualificada = function () {
            vivo = false;
            clearTimeout(timer);
        };
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initPesquisaQualificada);
    else window.initPesquisaQualificada();
})();
