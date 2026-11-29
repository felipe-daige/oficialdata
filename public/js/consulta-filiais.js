// Matriz e filiais de uma empresa, na etapa Alvos (25/11/2026). Lista grátis pelo radical do CNPJ;
// quem marca escolhe o que vira alvo. Só monta a relação: cadastro e cobrança ficam no servidor.
// docs/produtos/consulta-cnpj/filiais.md
(function () {
    'use strict';

    /**
     * @param {HTMLElement} raiz  #consulta-alvos
     * @param {{req: Function, esc: Function, badge: Function, erroDe: Function, fmtDoc: Function, naRelacao: Function,
     *          livres: Function, adicionarVarios: Function, itemDeResposta: Function}} api
     */
    window.criarConsultaFiliais = function (raiz, api) {
        var modal = raiz.querySelector('#ca-filiais-modal');
        if (!modal) return { abrir: function () {} };
        var $ = function (s) { return modal.querySelector(s); };
        var lista = $('#ca-fil-lista');
        var status = $('#ca-fil-status');
        var botaoAdd = $('#ca-fil-adicionar');
        var mais = $('#ca-fil-mais');
        var MARCAR_TODAS_ATE = 10;
        var LOTE = parseInt(modal.dataset.lote, 10) || 20;
        var estado = null;
        var seq = 0;
        var foco = null;

        function esc(s) { return api.esc(s); }
        // Selo da própria tela: cor clara inline (regra do DS) e `data-tom` para o tema escuro.
        function badge(tom, texto) { return api.badge(tom, texto); }
        function plural(n, um, varios) { return n + ' ' + (n === 1 ? um : varios); }

        function linha(i) {
            var na = (i.ref && api.naRelacao(i.ref)) || api.docNaRelacao(i.documento);
            var situ = i.situacao ? i.situacao.charAt(0) + i.situacao.slice(1).toLowerCase() : 'Situação não informada';
            var tom = i.ativa === true ? 'ok' : (i.ativa === false ? 'bad' : 'mute');
            return '<li><label class="ca-fil-item' + (na ? ' is-dentro' : '') + '">'
                + '<input type="checkbox" value="' + esc(i.documento) + '"' + (na ? ' checked disabled' : '') + ' data-ativa="' + (i.ativa === false ? '0' : '1') + '" data-matriz="' + (i.matriz ? '1' : '0') + '" data-carteira="' + (i.ref ? '1' : '0') + '">'
                + '<span class="ca-fil-id"><span class="ca-mono ca-fil-doc">' + esc(i.formatado) + '</span>'
                + '<span class="ca-sub">' + esc([i.municipio, i.uf].filter(Boolean).join('/') || 'Endereço não informado') + '</span></span>'
                + '<span class="ca-fil-selos">' + (i.matriz ? badge('info', 'Matriz') : '') + badge(tom, situ)
                + (na ? badge('ok', 'Já selecionado') : (i.ref ? badge('mute', 'Na carteira') : '')) + '</span>'
                + '</label></li>';
        }

        function marcadas() {
            return Array.prototype.slice.call(lista.querySelectorAll('input:checked:not(:disabled)')).map(function (c) { return c.value; });
        }

        function atualizarRodape() {
            var n = marcadas().length;
            var livres = api.livres();
            var excede = n > livres;
            botaoAdd.disabled = n === 0 || excede;
            // "Usar na consulta", não "Adicionar": quem já está na carteira só entra nos selecionados (28/11/2026).
            botaoAdd.textContent = n ? 'Usar ' + plural(n, 'CNPJ', 'CNPJs') + ' na consulta' : 'Marque quem consultar';
            $('#ca-fil-limite').hidden = !excede;
            $('#ca-fil-limite').textContent = excede ? 'Cabem mais ' + plural(livres, 'alvo', 'alvos') + ' nesta consulta. Desmarque ' + (n - livres) + '.' : '';
        }

        function pintar(itens, acrescentar) {
            var html = itens.map(linha).join('');
            if (acrescentar) lista.insertAdjacentHTML('beforeend', html); else lista.innerHTML = html;
            mais.hidden = !estado.tem_mais;
            atualizarRodape();
        }

        function carregar(documento, pagina) {
            var minha = ++seq;
            status.textContent = pagina > 1 ? 'Carregando mais estabelecimentos…' : 'Procurando matriz e filiais na Receita…';
            if (pagina === 1) { lista.innerHTML = ''; $('#ca-fil-resumo').textContent = ''; $('#ca-fil-aviso').hidden = true; mais.hidden = true; }
            return api.req(modal.dataset.url + '?documento=' + encodeURIComponent(documento) + '&pagina=' + pagina).then(function (j) {
                if (minha !== seq) return;
                if (!j.success) { status.textContent = api.erroDe(j, 'Não deu para listar as filiais agora.'); return; }
                estado = j;
                estado.documento = documento;
                status.textContent = '';
                $('#ca-fil-resumo').textContent = (j.empresa ? j.empresa + ' · ' : '') + plural(j.total, 'estabelecimento', 'estabelecimentos')
                    + (j.total === 1 ? '. Nenhuma filial encontrada.' : '');
                $('#ca-fil-aviso').hidden = j.completa;
                pintar(j.itens, pagina > 1);
                if (pagina === 1) {
                    // Até 10 vêm todos marcados; acima, só a matriz. Quem já está na carteira não vem
                    // marcado (28/11/2026): a janela sugere o que é novo, e o cartão da carteira é que
                    // põe a empresa na relação. Dá para marcar à mão.
                    lista.querySelectorAll('input:not(:disabled)').forEach(function (c) {
                        c.checked = c.dataset.carteira !== '1' && (j.total <= MARCAR_TODAS_ATE || c.dataset.matriz === '1');
                    });
                    atualizarRodape();
                }
            });
        }

        function marcar(filtro) {
            lista.querySelectorAll('input:not(:disabled)').forEach(function (c) {
                c.checked = filtro === 'todas' || (filtro === 'ativas' && c.dataset.ativa === '1') || (filtro === 'matriz' && c.dataset.matriz === '1');
            });
            atualizarRodape();
        }

        function adicionar() {
            var docs = marcadas();
            if (!docs.length) return;
            botaoAdd.disabled = true;
            var resultados = [];
            var i = 0;
            function proximo() {
                if (i >= docs.length) return Promise.resolve();
                var lote = docs.slice(i, i + LOTE);
                status.textContent = 'Guardando ' + Math.min(i + lote.length, docs.length) + ' de ' + docs.length + '…';
                return api.req(modal.dataset.urlGuardar, { method: 'POST', body: { documentos: lote } }).then(function (j) {
                    resultados = resultados.concat((j.success && j.resultados) || lote.map(function (d) {
                        return { documento: d, status: 'indisponivel', motivo: api.erroDe(j, 'Não deu para guardar agora.') };
                    }));
                    i += lote.length;
                    return proximo();
                });
            }
            proximo().then(function () {
                var itens = resultados.filter(function (r) { return r.item; }).map(function (r) { return api.itemDeResposta(Object.assign({ success: true }, r.item)); });
                var falhas = resultados.filter(function (r) { return !r.item; });
                api.adicionarVarios(itens);
                if (!falhas.length) { modal.close(); return; }
                status.textContent = plural(itens.length, 'CNPJ entrou', 'CNPJs entraram') + ' na consulta. '
                    + falhas.map(function (f) { return api.fmtDoc(f.documento) + ': ' + (f.motivo || 'não entrou'); }).join(' ');
                carregar(estado.documento, 1);
            });
        }

        $('[data-fil-fechar]').addEventListener('click', function () { modal.close(); });
        modal.addEventListener('close', function () { seq++; if (foco && foco.focus) foco.focus(); });
        modal.addEventListener('click', function (e) {
            if (e.target === modal) { modal.close(); return; }
            var m = e.target.closest('[data-fil-marcar]');
            if (m) { marcar(m.dataset.filMarcar); return; }
            if (e.target.closest('#ca-fil-mais')) carregar(estado.documento, estado.pagina + 1);
        });
        lista.addEventListener('change', atualizarRodape);
        botaoAdd.addEventListener('click', adicionar);

        return {
            abrir: function (documento) {
                foco = document.activeElement;
                if (!modal.open) modal.showModal();
                carregar(documento, 1);
            },
        };
    };
})();
