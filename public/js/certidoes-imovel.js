// Certidões do imóvel (RI Digital por tipo): preço ao vivo no cartório (R$ 0), confirmação com débito único.
// Contrato: docs/provedores/onr/produtos-novos.md.
(function () {
    'use strict';
    window.initCertidoesImovel = function () {
        var raiz = document.getElementById('certidoes-imovel');
        if (!raiz || raiz._ci) return;
        raiz._ci = true;
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var catalogo = {};
        try { catalogo = JSON.parse(raiz.dataset.catalogo || '{}'); } catch (e) { catalogo = {}; }
        var form = raiz.querySelector('#ci-form');
        var painel = raiz.querySelector('#ci-cotacao');
        var aviso = raiz.querySelector('#ci-aviso');
        var timer = null;
        var vivo = true;
        var geracao = 0;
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
        function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML.replace(/"/g, '&quot;'); }
        function mostrar(html) { if (!painel) return; painel.hidden = false; painel.innerHTML = html; }

        // Cada acompanhamento tem sua geração: um preço antigo nunca pinta por cima do novo.
        function acompanhar(url) {
            clearTimeout(timer);
            var minha = ++geracao;
            var falhas = 0;
            mostrar('<p>Consultando o preço no cartório, leva uns 20 segundos…</p>');
            if (painel) painel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            (function volta() {
                if (!vivo || minha !== geracao) return;
                pedir(url).then(function (d) {
                    if (!vivo || minha !== geracao) return;
                    falhas = 0;
                    if (d.estado === 'ctipo_cotando') { timer = setTimeout(volta, 3000); return; }
                    if (d.estado === 'ctipo_cotada') { cotacao(d); return; }
                    mostrar('<p><strong>' + esc(d.rotulo) + '</strong></p>' + (d.erro ? '<p class="tjgo-muted">' + esc(d.erro) + '</p>' : ''));
                }).catch(function (e) {
                    if (!vivo || minha !== geracao) return;
                    if (++falhas < 3) { timer = setTimeout(volta, 3000); return; }
                    mostrar('<p>' + esc(e.message) + '</p>');
                });
            })();
        }

        function cotacao(d) {
            if (d.vencida) { mostrar('<p><strong>Preço vencido, peça de novo.</strong></p>'); return; }
            mostrar('<h2>' + esc(d.nome) + '</h2><table><tbody>'
                + '<tr><td>Valor do cartório</td><td>' + brl(d.preco.emolumento) + '</td></tr>'
                + '<tr><td>Taxa OficialData</td><td>' + brl(d.preco.taxa_servico) + '</td></tr>'
                + '<tr class="ci-total"><td>Total</td><td>' + brl(d.preco.total) + '</td></tr></tbody></table>'
                + '<p class="tjgo-muted">O cartório entrega ' + esc(d.prazo) + '.</p>'
                + '<label><input type="checkbox" id="ci-aceite"> Entendo que o valor pago ao cartório não volta depois do envio.</label>'
                + '<button type="button" id="ci-confirmar" disabled>Confirmar e pagar ' + brl(d.preco.total) + '</button> '
                + '<button type="button" id="ci-cancelar" class="tjgo-secondary">Cancelar</button>'
                + '<p class="tjgo-muted" id="ci-msg" role="status"></p>');
            var aceite = painel.querySelector('#ci-aceite');
            var confirmar = painel.querySelector('#ci-confirmar');
            var msg = painel.querySelector('#ci-msg');
            aceite.addEventListener('change', function () { confirmar.disabled = !aceite.checked; });
            confirmar.addEventListener('click', function () {
                confirmar.disabled = true;
                pedir(d.confirmar_url, { versao: d.versao, aceite: 1 })
                    .then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; confirmar.disabled = !aceite.checked; });
            });
            painel.querySelector('#ci-cancelar').addEventListener('click', function () {
                pedir(d.cancelar_url, {}).then(function (r) { window.location.assign(r.redirect_url); })
                    .catch(function (e) { msg.textContent = e.message; });
            });
        }

        if (form) {
            var produto = form.querySelector('[name=produto]');
            var pedidoPor = form.querySelector('[name=pedido_por]');
            var uf = form.querySelector('[name=uf]');
            var cidade = form.querySelector('[name=municipio]');
            var cartorio = form.querySelector('[name=cartorio]');
            var caixaCampos = form.querySelector('#ci-campos');

            var caixasAnexo = JSON.parse(raiz.dataset.caixas || '{}');
            var anexos = {};

            // Usucapião: cada documento sobe na hora (PDF ou JPG) e vira um token; a cotação leva só os tokens.
            function enviarAnexo(input) {
                var caixa = input.getAttribute('data-caixa');
                var estado = caixaCampos.querySelector('[data-anexo-estado="' + caixa + '"]');
                delete anexos[caixa];
                if (!input.files || !input.files[0]) { estado.textContent = ''; return; }
                var corpo = new FormData();
                corpo.append('arquivo', input.files[0]);
                estado.textContent = 'Enviando...';
                fetch(raiz.dataset.urlAnexo, { method: 'POST', body: corpo,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf } })
                    .then(function (r) {
                        return r.json().catch(function () { return {}; }).then(function (d) {
                            if (!r.ok) {
                                var msg = d.message || 'Não foi possível enviar o documento.';
                                if (d.errors) msg = d.errors[Object.keys(d.errors)[0]][0];
                                throw new Error(msg);
                            }
                            return d;
                        });
                    })
                    .then(function (d) { anexos[caixa] = d.token; estado.textContent = 'Enviado: ' + d.nome; })
                    .catch(function (e) { input.value = ''; estado.textContent = e.message; });
            }

            function desenharCampos() {
                var p = catalogo[produto.value];
                var par = p && p.pedidos[pedidoPor.value];
                anexos = {};
                caixaCampos.innerHTML = !par ? '' : par.campos.map(function (c) {
                    if (c.campo === 'anexos') {
                        return '<fieldset style="grid-column:1/-1;border:0;padding:0;margin:0"><legend style="font-weight:600">' + esc(c.rotulo) + '</legend>'
                            + '<p class="tjgo-muted">Envie pelo menos o requerimento. Quanto mais documentos, mais completa a busca do cartório. Até 20 MB cada.</p>'
                            + '<div class="tjgo-grid">' + Object.keys(caixasAnexo).map(function (k) {
                                return '<label>' + esc(caixasAnexo[k]) + ' <input type="file" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" data-caixa="' + esc(k) + '">'
                                    + '<span class="tjgo-muted" data-anexo-estado="' + esc(k) + '" role="status" aria-live="polite"></span></label>';
                            }).join('') + '</div></fieldset>';
                    }
                    if (c.campo === 'tipo_pessoa') {
                        return '<label>' + esc(c.rotulo) + ' <select data-campo="tipo_pessoa"><option value="PF">Pessoa física</option><option value="PJ">Pessoa jurídica</option></select></label>';
                    }
                    if (c.campo === 'quesitos') {
                        return '<label style="grid-column:1/-1">' + esc(c.rotulo) + ' <textarea data-campo="quesitos" required minlength="10" maxlength="1500" rows="4"'
                            + ' placeholder="Ex.: Constam ônus reais ou ações reipersecutórias sobre o imóvel?"></textarea></label>';
                    }
                    return '<label>' + esc(c.rotulo) + ' <input data-campo="' + esc(c.campo) + '"' + (c.obrigatorio ? ' required' : '') + ' maxlength="150" autocomplete="off"></label>';
                }).join('');
            }

            caixaCampos.addEventListener('change', function (ev) { if (ev.target.matches('[data-caixa]')) enviarAnexo(ev.target); });

            produto.addEventListener('change', function () {
                var p = catalogo[produto.value];
                pedidoPor.innerHTML = !p ? '<option value="">Escolha a certidão primeiro</option>'
                    : Object.keys(p.pedidos).map(function (pp) { return '<option value="' + esc(pp) + '">' + esc(p.pedidos[pp].rotulo) + '</option>'; }).join('');
                pedidoPor.disabled = !p;
                desenharCampos();
            });
            pedidoPor.addEventListener('change', desenharCampos);

            uf.addEventListener('change', function () {
                cidade.disabled = true;
                cartorio.disabled = true;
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
                var campos = {};
                Array.prototype.forEach.call(caixaCampos.querySelectorAll('[data-campo]'), function (i) { campos[i.getAttribute('data-campo')] = i.value; });
                if (caixaCampos.querySelector('[data-caixa]')) {
                    if (!Object.keys(anexos).length) { aviso.textContent = 'Envie pelo menos um documento.'; return; }
                    campos.anexos = anexos;
                }
                if (!produto.value || !pedidoPor.value || !uf.value || !cidade.value || !cartorio.value) {
                    aviso.textContent = 'Escolha a certidão, como pedir, a UF, a cidade e o cartório.';
                    return;
                }
                aviso.textContent = '';
                var botao = form.querySelector('button[type=submit]');
                botao.disabled = true;
                pedir(raiz.dataset.urlCotar, { produto: produto.value, pedido_por: pedidoPor.value, uf: uf.value, municipio: cidade.value,
                    cartorio: Number(cartorio.value), finalidade: form.querySelector('[name=finalidade]').value, campos: campos })
                    .then(function (r) { acompanhar(r.estado_url); })
                    .catch(function (e) { aviso.textContent = e.message; })
                    .then(function () { botao.disabled = false; });
            });
        }

        raiz.addEventListener('click', function (ev) {
            var alvo = ev.target.closest('[data-ci-estado]');
            if (alvo) acompanhar(alvo.getAttribute('data-ci-estado'));
        });

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.certidoesImovel = function () {
            vivo = false;
            clearTimeout(timer);
        };
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initCertidoesImovel);
    else window.initCertidoesImovel();
})();
