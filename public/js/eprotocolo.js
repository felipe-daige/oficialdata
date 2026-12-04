// e-Protocolo: título ao cartório. Cotação no ONR (R$ 0, leva alguns minutos), confirmação com débito único.
// Contrato: docs/provedores/onr/produtos-novos.md.
(function () {
    'use strict';
    window.initEProtocolo = function () {
        var raiz = document.getElementById('eprotocolo');
        if (!raiz || raiz._ep) return;
        raiz._ep = true;
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var form = raiz.querySelector('#ep-form');
        var painel = raiz.querySelector('#ep-cotacao');
        var aviso = raiz.querySelector('#ep-aviso');
        var timer = null;
        var vivo = true;
        var cidades = {};
        var tituloToken = null;

        function erroDe(r, d) {
            var msg = d.message || 'Não foi possível concluir agora. Tente de novo.';
            if (d.errors) msg = d.errors[Object.keys(d.errors)[0]][0];
            return new Error(msg);
        }
        function pedir(url, corpo) {
            var opts = { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
            if (corpo !== undefined) {
                opts.method = 'POST';
                opts.headers['Content-Type'] = 'application/json';
                opts.headers['X-CSRF-TOKEN'] = csrf;
                opts.body = JSON.stringify(corpo);
            }
            return fetch(url, opts).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) { if (!r.ok) throw erroDe(r, d); return d; });
            });
        }
        function brl(v) { return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
        function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
        function mostrar(html) { if (!painel) return; painel.hidden = false; painel.innerHTML = html; }

        function acompanhar(url) {
            clearTimeout(timer);
            mostrar('<p>Preparando o título no ONR. Pode levar alguns minutos; pode deixar a página aberta.</p>');
            if (painel) painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            (function volta() {
                if (!vivo) return;
                pedir(url).then(function (d) {
                    if (!vivo) return;
                    if (d.estado === 'ep_cotando') { timer = setTimeout(volta, 5000); return; }
                    if (d.estado === 'ep_cotada') { cotacao(d); return; }
                    mostrar('<p><strong>' + esc(d.rotulo) + '</strong></p>' + (d.erro ? '<p class="tjgo-muted">' + esc(d.erro) + '</p>' : ''));
                }).catch(function (e) { mostrar('<p>' + esc(e.message) + '</p>'); });
            })();
        }

        function cotacao(d) {
            if (d.vencida) { mostrar('<p><strong>Preço vencido, peça de novo.</strong></p>'); return; }
            mostrar('<h2>Preço</h2><table><tbody>'
                + '<tr><td>Prenotação no cartório</td><td>' + brl(d.preco.emolumento) + '</td></tr>'
                + '<tr><td>Taxa OficialData</td><td>' + brl(d.preco.total - d.preco.emolumento) + '</td></tr>'
                + '<tr class="ep-total"><td>Total</td><td>' + brl(d.preco.total) + '</td></tr></tbody></table>'
                + '<p class="tjgo-muted">O registro em si pode ter custas que o cartório calcula depois da análise. Avisamos antes de qualquer novo valor.</p>'
                + '<label><input type="checkbox" id="ep-aceite"> Entendo que o valor pago ao cartório não volta depois do envio.</label>'
                + '<button type="button" id="ep-confirmar" disabled>Confirmar e pagar ' + brl(d.preco.total) + '</button> '
                + '<button type="button" id="ep-cancelar" class="tjgo-secondary">Cancelar</button>'
                + '<p class="tjgo-muted" id="ep-msg" role="status"></p>');
            var aceite = painel.querySelector('#ep-aceite');
            var confirmar = painel.querySelector('#ep-confirmar');
            var msg = painel.querySelector('#ep-msg');
            aceite.addEventListener('change', function () { confirmar.disabled = !aceite.checked; });
            confirmar.addEventListener('click', function () {
                confirmar.disabled = true;
                pedir(d.confirmar_url, { versao: d.versao, aceite: 1 })
                    .then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; confirmar.disabled = !aceite.checked; });
            });
            painel.querySelector('#ep-cancelar').addEventListener('click', function () {
                pedir(d.cancelar_url, {}).then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; });
            });
        }

        function novaParte(lista) {
            var linha = document.createElement('div');
            linha.className = 'ep-parte';
            linha.innerHTML = '<label>CPF ou CNPJ <input data-parte="documento" maxlength="20" inputmode="numeric" autocomplete="off"></label>'
                + '<label>Nome <input data-parte="nome" maxlength="150" autocomplete="off"></label>'
                + '<button type="button" class="tjgo-secondary" data-ep-remover>Remover</button>';
            lista.appendChild(linha);
        }
        function partes(chave) {
            return Array.prototype.map.call(form.querySelectorAll('[data-ep-partes="' + chave + '"] .ep-parte'), function (l) {
                return { documento: l.querySelector('[data-parte=documento]').value.trim(), nome: l.querySelector('[data-parte=nome]').value.trim() };
            }).filter(function (p) { return p.documento || p.nome; });
        }

        if (form) {
            var uf = form.querySelector('[name=uf]');
            var cidade = form.querySelector('[name=municipio]');
            var cartorio = form.querySelector('[name=cartorio]');
            var tipo = form.querySelector('[name=tipo_documento]');
            var tabeliao = form.querySelector('[data-ep-tabeliao]');
            var titulo = form.querySelector('[data-ep-titulo]');
            var tituloEstado = form.querySelector('[data-ep-titulo-estado]');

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
            tipo.addEventListener('change', function () { tabeliao.hidden = tipo.value !== '1'; });

            Array.prototype.forEach.call(form.querySelectorAll('[data-ep-partes]'), function (grupo) {
                var lista = grupo.querySelector('[data-ep-lista]');
                novaParte(lista);
                grupo.querySelector('[data-ep-adicionar]').addEventListener('click', function () { novaParte(lista); });
                lista.addEventListener('click', function (ev) {
                    if (ev.target.matches('[data-ep-remover]')) ev.target.closest('.ep-parte').remove();
                });
            });

            titulo.addEventListener('change', function () {
                tituloToken = null;
                if (!titulo.files || !titulo.files[0]) { tituloEstado.textContent = ''; return; }
                var corpo = new FormData();
                corpo.append('arquivo', titulo.files[0]);
                tituloEstado.textContent = 'Enviando...';
                fetch(raiz.dataset.urlTitulo, { method: 'POST', body: corpo,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf } })
                    .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { if (!r.ok) throw erroDe(r, d); return d; }); })
                    .then(function (d) { tituloToken = d.token; tituloEstado.textContent = 'Enviado: ' + d.nome; })
                    .catch(function (e) { titulo.value = ''; tituloEstado.textContent = e.message; });
            });

            form.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var dados = {
                    uf: uf.value, municipio: cidade.value, cartorio: Number(cartorio.value), servico: form.querySelector('[name=servico]').value,
                    tipo_documento: tipo.value, data_titulo: form.querySelector('[name=data_titulo]').value.trim(),
                    livro: form.querySelector('[name=livro]').value.trim(), folhas: form.querySelector('[name=folhas]').value.trim(),
                    titulo: tituloToken, outorgantes: partes('outorgantes'), outorgados: partes('outorgados')
                };
                if (tipo.value === '1') {
                    dados.tabeliao = {};
                    Array.prototype.forEach.call(tabeliao.querySelectorAll('[data-tab]'), function (i) { dados.tabeliao[i.getAttribute('data-tab')] = i.value.trim(); });
                }
                if (!dados.uf || !dados.municipio || !dados.cartorio || !dados.tipo_documento || !dados.data_titulo) {
                    aviso.textContent = 'Preencha o cartório, o tipo e a data do título.';
                    return;
                }
                if (!tituloToken) { aviso.textContent = 'Envie o título em PDF.'; return; }
                aviso.textContent = '';
                var botao = form.querySelector('button[type=submit]');
                botao.disabled = true;
                pedir(raiz.dataset.urlCotar, dados)
                    .then(function (r) { acompanhar(r.estado_url); })
                    .catch(function (e) { aviso.textContent = e.message; })
                    .then(function () { botao.disabled = false; });
            });
        }

        raiz.addEventListener('click', function (ev) {
            var alvo = ev.target.closest('[data-ep-estado]');
            if (alvo) acompanhar(alvo.getAttribute('data-ep-estado'));
        });

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.eprotocolo = function () {
            vivo = false;
            clearTimeout(timer);
        };
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initEProtocolo);
    else window.initEProtocolo();
})();
