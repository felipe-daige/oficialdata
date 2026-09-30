/**
 * Tela /app/oab — máscara do campo, cadastro/remoção de OAB e o modal "Estados e tribunais".
 * Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
 *
 * O modal é UM só para a tela; o botão de cada OAB carrega os dados dela em `data-*` (estados,
 * sugeridos, processos por UF) e o modal é repintado ao abrir.
 */
(function () {
    /** `sp117177` → `SP 117.177`. UF sempre na frente (é a grafia que o cliente reconhece). */
    function mascararOab(bruto) {
        var texto = String(bruto || '').toUpperCase().replace(/^\s*OAB[\s\/.-]*/, '');
        var uf = (texto.match(/[A-Z]/g) || []).slice(0, 2).join('');
        var numero = (texto.match(/\d/g) || []).slice(0, 7).join('');
        var agrupado = numero.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

        return (uf + (uf.length === 2 && agrupado ? ' ' + agrupado : (uf.length < 2 ? agrupado : ''))).trim();
    }

    function $(id) { return document.getElementById(id); }

    function token() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    }

    function enviar(metodo, url, corpo) {
        return fetch(url, {
            method: metodo,
            headers: { 'X-CSRF-TOKEN': token(), 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: corpo ? JSON.stringify(corpo) : undefined,
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
    }

    function recarregar() {
        if (typeof window.navigateTo === 'function') window.navigateTo('/app/oab');
        else if (window.location) window.location.reload();
    }

    function lerJson(texto, padrao) {
        try { return JSON.parse(texto || ''); } catch (e) { return padrao; }
    }

    function iniciarTelaOab() {
        // ── Campo de adicionar, com máscara ──
        var campo = $('oab-nova');
        if (campo) {
            campo.addEventListener('input', function () { campo.value = mascararOab(campo.value); });
        }

        window.oabAdicionar = function () {
            var erro = $('oab-erro');
            if (erro) erro.textContent = '';
            enviar('POST', '/app/oab', { oab: campo ? campo.value : '' }).then(function (r) {
                if (r.ok && r.j.ok) recarregar();
                else if (erro) erro.textContent = r.j.erro || 'Não foi possível adicionar.';
            }).catch(function () { if (erro) erro.textContent = 'Falha de conexão. Tente de novo.'; });
        };

        window.oabRemover = function (id) {
            if (!window.confirm || !window.confirm('Parar de acompanhar esta OAB? Os processos encontrados continuam no seu acervo.')) return;
            enviar('DELETE', '/app/oab/' + id).then(recarregar);
        };

        // ── Modal "Estados e tribunais" ──
        var modal = $('modal-estados-oab');
        if (!modal) return;

        var cards = Array.prototype.slice.call(modal.querySelectorAll('[data-uf-card]'));
        var contagens = Array.prototype.slice.call(modal.querySelectorAll('[data-processos-uf]'));
        var salvar = $('btn-salvar-estados-oab');
        var contador = $('contador-estados-oab');
        var titulo = $('titulo-estados-oab');
        var atual = { id: null, sugeridos: [] };

        function marcar(card, on) {
            card.setAttribute('aria-checked', on ? 'true' : 'false');
            card.classList.toggle('oab-uf--marcado', on);
        }

        function selecionados() {
            return cards.filter(function (c) { return c.getAttribute('aria-checked') === 'true'; })
                .map(function (c) { return c.dataset.ufCard; });
        }

        function atualizarContador() {
            var n = selecionados().length;
            if (contador) contador.textContent = n === 0 ? 'Nenhum estado selecionado' : n + (n === 1 ? ' estado selecionado' : ' estados selecionados');
            if (salvar) salvar.disabled = n === 0;
        }

        cards.forEach(function (card) {
            card.addEventListener('click', function () {
                marcar(card, card.getAttribute('aria-checked') !== 'true');
                atualizarContador();
            });
        });

        Array.prototype.slice.call(document.querySelectorAll('[data-estados-oab]')).forEach(function (botao) {
            botao.addEventListener('click', function () {
                var estados = lerJson(botao.dataset.estados, []);
                var porUf = lerJson(botao.dataset.processosPorUf, {});
                atual = { id: botao.dataset.estadosOab, sugeridos: lerJson(botao.dataset.sugeridos, []) };

                cards.forEach(function (c) {
                    marcar(c, estados.indexOf(c.dataset.ufCard) !== -1);
                    c.classList.toggle('oab-uf--sugerido', atual.sugeridos.indexOf(c.dataset.ufCard) !== -1);
                });
                contagens.forEach(function (c) {
                    var n = porUf[c.dataset.processosUf] || 0;
                    c.textContent = n ? n + (n === 1 ? ' processo' : ' processos') : '';
                });
                if (titulo) titulo.textContent = 'OAB ' + (botao.dataset.rotulo || '');
                atualizarContador();
                if (typeof window.modalPainel === 'function') window.modalPainel('modal-estados-oab', true);
            });
        });

        var sugeridos = $('btn-sugeridos-estados-oab');
        if (sugeridos) sugeridos.addEventListener('click', function () {
            cards.forEach(function (c) { marcar(c, atual.sugeridos.indexOf(c.dataset.ufCard) !== -1); });
            atualizarContador();
        });

        var completos = $('btn-completos-estados-oab');
        if (completos) completos.addEventListener('click', function () {
            cards.forEach(function (c) { if (c.dataset.nivel === 'completa') marcar(c, true); });
            atualizarContador();
        });

        var limpar = $('btn-limpar-estados-oab');
        if (limpar) limpar.addEventListener('click', function () {
            cards.forEach(function (c) { marcar(c, false); });
            atualizarContador();
        });

        if (salvar) salvar.addEventListener('click', function () {
            if (!atual.id || salvar.disabled) return;
            salvar.disabled = true;
            return enviar('PATCH', '/app/oab/' + atual.id + '/estados', { estados: selecionados() }).then(function () {
                if (typeof window.modalPainel === 'function') window.modalPainel('modal-estados-oab', false);
                recarregar();
            }).catch(function () { salvar.disabled = false; });
        });
    }

    window.mascararOab = mascararOab;
    window.iniciarTelaOab = iniciarTelaOab;
    iniciarTelaOab();
})();
