/* Compra de imóvel: formulário reinicializável sem repetir orçamento. */
(function () {
'use strict';

window.initRelatorioImovel = function () {
    var form = document.getElementById('rel-imovel-form');
    // O histórico restaura HTML sem listeners; a marca não pode ser serializada nele.
    if (!form || form._relatorioImovelLigado) return;
    form._relatorioImovelLigado = true;
    var raiz = form.closest('#relatorios-container');
    var transporte = new AbortController();
    var encerrado = false;
    var orcamentoImovel = null, versao = 0;
    var painel = document.getElementById('rel-imovel-pedido');
    var lista = document.getElementById('rel-imovel-vendedores');
    var tpl = document.getElementById('rel-imovel-vendedor-tpl');
    var maxVend = Number(form.dataset.maxVendedores) || 4;
    var $ = function (id) { return raiz.querySelector('#' + CSS.escape(id)); };
    var acervo = $('rel-imovel-acervo');

    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    var noEstudio = !!raiz.querySelector('[data-estudio-alvos]');
    function atualizarRodape() {
        var botao = $('rel-imovel-pagar');
        botao.disabled = !orcamentoImovel;
        if (noEstudio) window.rodapeRelatorioEstudio(botao, 'Gerar Relatório', orcamentoImovel?.total);
    }
    function mostrarCredito() {
        var linha = $('rel-imovel-preco-credito');
        if (!linha) return;
        var valor = orcamentoImovel?.credito;
        linha.hidden = valor == null;
        $('rel-imovel-adicional-credito').textContent = valor == null ? '' : valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }
    function invalidar() {
        versao++;
        orcamentoImovel = null;
        var linha = $('rel-imovel-preco-credito');
        if (linha) linha.hidden = true;
        atualizarRodape();
        $('rel-imovel-preco').textContent = '-'; $('rel-imovel-preco-det').textContent = '';
    }
    function addVendedor() {
        if (lista.children.length >= maxVend) return;
        var no = tpl.content.firstElementChild.cloneNode(true);
        no.querySelector('[data-remover]').hidden = lista.children.length === 0;
        lista.appendChild(no);
        $('rel-imovel-add').disabled = lista.children.length >= maxVend;
        invalidar();
    }
    function uf() { var o = acervo && acervo.value ? acervo.selectedOptions[0] : null; return o ? o.getAttribute('data-uf') : $('rel-imovel-uf').value; }
    function payload(confirmar = false) {
        var vend = Array.prototype.map.call(lista.children, function (f) {
            var v = {}; f.querySelectorAll('[data-v]').forEach(function (i) { if (i.value) v[i.getAttribute('data-v')] = i.value.trim(); }); return v;
        });
        var d = { vendedores: vend, sql: $('rel-imovel-sql').value || null, aceite: $('rel-imovel-aceite').checked ? 1 : 0 };
        if ($('rel-imovel-credito-completo')?.checked) {
            d.credito_completo = true;
            if (confirmar) d.preco_confirmado = orcamentoImovel?.total;
        }
        // Certidão de IPTU: só sai com cidade escolhida na lista (as abertas).
        var iptuCidade = $('rel-imovel-iptu-cidade');
        if (iptuCidade && iptuCidade.value) { d.iptu_prefeitura = iptuCidade.value; d.iptu_inscricao = $('rel-imovel-iptu-inscricao').value.trim(); }
        if (acervo && acervo.value) { d.acervo_resultado_id = Number(acervo.value); }
        else { d.imovel = { matricula: $('rel-imovel-matricula').value.trim(), cartorio: $('rel-imovel-cartorio').value.trim(), municipio: $('rel-imovel-municipio').value.trim(), uf: $('rel-imovel-uf').value }; }
        return d;
    }
    function enviar(url, corpo) {
        return fetch(url, { method: 'POST', credentials: 'same-origin', signal: transporte.signal, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(corpo) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
                if (encerrado || !raiz.isConnected) throw new DOMException('Tela encerrada', 'AbortError');
                return { ok: r.ok, j: j };
            }); });
    }
    function erro(texto) { var e = $('rel-imovel-erro'); e.textContent = texto || ''; e.hidden = !texto; }
    function mensagemDe(j) { if (j.error) return j.error; if (j.errors) { var k = Object.keys(j.errors)[0]; return j.errors[k][0]; } return j.message || 'Não foi possível concluir agora.'; }
    function sincronizar() {
        var doAcervo = !!(acervo && acervo.value);
        $('rel-imovel-campos-matricula').hidden = doAcervo;
        $('rel-imovel-sql-campo').hidden = uf() !== 'SP';
        var iptuCidade = $('rel-imovel-iptu-cidade');
        if (iptuCidade) $('rel-imovel-iptu-inscricao-campo').hidden = !iptuCidade.value;
        invalidar();
    }

    if (raiz.querySelector('[data-estudio-alvos]')) {
        var adicionar = $('rel-imovel-adicionar');
        $('rel-imovel-alvo').hidden = false;
        adicionar.addEventListener('click', function () {
            if (!window.EstudioAlvos) return erro('Não foi possível abrir Adicionar Alvo. Tente novamente.');
            window.EstudioAlvos.abrir({
                tipo: 'imovel', valor: $('rel-imovel-matricula').value, origem: adicionar,
                aoUsar: function (alvo) {
                    if (encerrado || !raiz.isConnected) return;
                    if (acervo) acervo.value = '';
                    $('rel-imovel-matricula').value = alvo.valor;
                    $('rel-imovel-cartorio').value = alvo.cartorio;
                    $('rel-imovel-municipio').value = alvo.municipio;
                    $('rel-imovel-uf').value = alvo.uf;
                    erro('');
                    sincronizar();
                },
            });
        });
    }

    $('rel-imovel-add').addEventListener('click', addVendedor);
    lista.addEventListener('click', function (e) { var b = e.target.closest('[data-remover]'); if (b) { b.closest('fieldset').remove(); $('rel-imovel-add').disabled = false; invalidar(); } });
    form.addEventListener('input', function (e) { if (e.target.id !== 'rel-imovel-aceite') invalidar(); });
    if (acervo) acervo.addEventListener('change', sincronizar);
    $('rel-imovel-uf').addEventListener('change', sincronizar);
    if ($('rel-imovel-iptu-cidade')) $('rel-imovel-iptu-cidade').addEventListener('change', sincronizar);

    $('rel-imovel-cotar').addEventListener('click', function () {
        erro(''); var b = this, atual = versao; b.disabled = true; b.textContent = 'Cotando…';
        enviar(form.dataset.orcamentoUrl, payload()).then(function (r) {
            b.disabled = false; b.textContent = 'Calcular preço';
            if (atual !== versao) return;
            if (!r.ok) { erro(mensagemDe(r.j)); return; }
            $('rel-imovel-preco').textContent = r.j.preco_label;
            $('rel-imovel-preco-det').textContent = 'Relatório ' + r.j.nosso_label + (r.j.emolumento_label ? ' + emolumento do cartório ' + r.j.emolumento_label + ' (repasse)' : ' · matrícula do acervo, sem emolumento') + (r.j.prefeitura ? ' · prefeitura de São Paulo inclusa' : '');
            $('rel-imovel-preco-det').textContent += ' · Blocos previstos: ' + ((r.j.cobertura_prometida || {}).blocos || []).map(function (bloco) { return bloco.rotulo; }).join(' · ');
            if (noEstudio) {
                var descricao = $('rel-imovel-preco-det');
                var detalhes = descricao.textContent.replaceAll(' · ', ', ');
                if (!r.j.emolumento_label) detalhes = detalhes.replace('Relatório ' + r.j.nosso_label + ', matrícula', 'Matrícula');
                descricao.textContent = detalhes;
            }
            orcamentoImovel = { preco: $('rel-imovel-preco').textContent, detalhes: $('rel-imovel-preco-det').textContent };
            orcamentoImovel.total = r.j.preco?.total;
            orcamentoImovel.credito = r.j.preco?.credito_completo;
            mostrarCredito();
            atualizarRodape();
            raiz.dispatchEvent(new Event('relatorios:estado'));
        }).catch(function () { if (!encerrado) { b.disabled = false; b.textContent = 'Calcular preço'; erro('Falha de conexão. Tente de novo.'); } });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault(); erro('');
        if (noEstudio && (!orcamentoImovel || $('rel-imovel-pagar').disabled || $('rel-imovel-pagar').hidden)) return;
        if (!$('rel-imovel-aceite').checked) { erro('Confirme o legítimo interesse na compra deste imóvel.'); return; }
        var b = $('rel-imovel-pagar'), rotulo = b.textContent; b.disabled = true; b.textContent = 'Gerando…';
        enviar(form.dataset.storeUrl, payload(true)).then(function (r) {
            b.textContent = rotulo;
            if (!r.ok) {
                b.disabled = false;
                if (r.j.recalcular) $('rel-imovel-cotar').click();
                erro(mensagemDe(r.j));
                return;
            }
            var ok = $('rel-imovel-ok'); ok.hidden = false;
            ok.textContent = 'Pedido #' + r.j.pedido.id + ' recebido. A matrícula costuma chegar em minutos; o relatório aparece em "Seus relatórios" e em Meus Arquivos.';
            var url = '/app/relatorios?pedido=' + Number(r.j.pedido.id);
            if (window.navigateTo) window.navigateTo(url);
            else window.location.assign(url);
        }).catch(function () { if (!encerrado) { b.disabled = false; b.textContent = rotulo; erro('Falha de conexão. Tente de novo.'); } });
    });

    function abrir(restaurar) {
        var modelos = $('rel-modelos'); if (modelos) modelos.hidden = true;
        raiz.querySelectorAll('[data-rel-inicial], .rel-como, #rel-pedido, #rel-andamento').forEach(function (el) { el.hidden = true; });
        painel.hidden = false;
        if (!lista.children.length) addVendedor();
        sincronizar();
        raiz.dispatchEvent(new CustomEvent('relatorios:imovel', { detail: { aberto: true } }));
        if (restaurar !== true) {
            var topoVisivel = 0;
            document.querySelectorAll('.topbar, .mobile-auth-topbar').forEach(function (el) {
                if (el.getClientRects().length) topoVisivel = Math.max(topoVisivel, el.getBoundingClientRect().bottom);
            });
            painel.style.scrollMarginTop = Math.max(0, topoVisivel) + 12 + 'px';
            painel.scrollIntoView({ behavior: 'instant', block: 'start' });
        }
    }
    var botao = $('rel-novo-imovel'); if (botao) botao.addEventListener('click', abrir);
    $('rel-imovel-fechar').addEventListener('click', function () {
        painel.hidden = true;
        var m = $('rel-modelos'); if (m) m.hidden = false;
        raiz.querySelectorAll('[data-rel-inicial]').forEach(function (el) { el.hidden = false; });
        raiz.dispatchEvent(new CustomEvent('relatorios:imovel', { detail: { aberto: false } }));
    });
    form._relatorioImovel = {
        capturar: function () {
            var campos = {};
            form.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) { campos[el.id] = { valor: el.value, marcado: el.checked }; });
            var vendedores = Array.from(lista.children).map(function (f) {
                var v = {}; f.querySelectorAll('[data-v]').forEach(function (el) { v[el.dataset.v] = el.value; }); return v;
            });
            return { campos: campos, vendedores: vendedores, orcamento: orcamentoImovel };
        },
        restaurar: function (estado) {
            estado = estado || {};
            lista.replaceChildren();
            (estado.vendedores || []).slice(0, maxVend).forEach(function (v) {
                addVendedor(); lista.lastElementChild.querySelectorAll('[data-v]').forEach(function (el) { el.value = v[el.dataset.v] || ''; });
            });
            form.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
                var c = (estado.campos || {})[el.id]; if (!c) return;
                if (el.tagName === 'SELECT' && !Array.from(el.options).some(function (o) { return o.value === c.valor; })) return;
                el.value = c.valor; if (typeof c.marcado === 'boolean') el.checked = c.marcado;
            });
            abrir(true);
            if (estado.orcamento) {
                orcamentoImovel = estado.orcamento;
                $('rel-imovel-preco').textContent = orcamentoImovel.preco;
                $('rel-imovel-preco-det').textContent = orcamentoImovel.detalhes;
                mostrarCredito();
                atualizarRodape();
            }
        },
        encerrar: function () { encerrado = true; transporte.abort(); },
    };
};

window.initRelatorioImovel();
})();
