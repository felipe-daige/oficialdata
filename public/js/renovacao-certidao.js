/**
 * Renovação automática de certidão: modal de confirmação e liga/desliga.
 *
 * Spec: docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
 *
 * Global (carregado no layout) pelo mesmo motivo do `monitorar-do-card.js`: o card de resultado
 * chega por HTML via AJAX, onde `<script>` da view não roda. Os botões chamam por `onclick`
 * inline, então não há listener para vazar entre navegações do SPA.
 *
 * 🔴 Nada aqui decide preço nem data: tudo vem da prévia do servidor.
 */
(function () {
    'use strict';

    var ID = 'modal-renovacao-certidao';

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function esc(texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    function pedir(url, metodo, corpo) {
        return fetch(url, {
            method: metodo,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: corpo ? JSON.stringify(corpo) : undefined,
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { j.__status = r.status; return j; });
        }).catch(function () {
            return { success: false, error: 'Sem conexão. Tente de novo em instantes.' };
        });
    }

    function injetarCss() {
        if (document.getElementById(ID + '-css')) return;
        var s = document.createElement('style');
        s.id = ID + '-css';
        s.textContent =
            '#' + ID + '{position:fixed;inset:0;z-index:60;display:flex;align-items:flex-end;justify-content:center;background:var(--ui-overlay,rgba(15,23,42,.55))}' +
            '#' + ID + ' .rnc-painel{background:var(--ui-surface,#fff);color:var(--ui-text,#111827);width:100%;max-width:520px;max-height:92dvh;display:flex;flex-direction:column;border-radius:16px 16px 0 0;box-shadow:0 -10px 40px rgba(15,23,42,.3);overflow:hidden}' +
            '@media (min-width:640px){#' + ID + '{align-items:center}#' + ID + ' .rnc-painel{border-radius:12px}}' +
            '#' + ID + ' .rnc-topo{flex-shrink:0;background:var(--ui-action-solido,#1e4679);color:#fff;padding:16px}' +
            '#' + ID + ' .rnc-topo h2{margin:0;font-size:18px;font-weight:700;color:#fff}' +
            '#' + ID + ' .rnc-corpo{padding:16px;display:flex;flex-direction:column;gap:12px;font-size:16px;line-height:1.5;overflow-y:auto}' +
            '#' + ID + ' .rnc-ficha{display:grid;grid-template-columns:1fr;border:1px solid var(--ui-border-soft,#e5e7eb);border-radius:10px;overflow:hidden;margin:0}' +
            '#' + ID + ' .rnc-ficha>div{padding:10px 12px;border-bottom:1px solid var(--ui-border-soft,#e5e7eb);background:var(--ui-surface,#fff)}' +
            '#' + ID + ' .rnc-ficha>div:last-child{border-bottom:0}' +
            '#' + ID + ' .rnc-ficha dt{font-size:14px;font-weight:600;color:var(--ui-text-muted,#6b7280)}' +
            '#' + ID + ' .rnc-ficha dd{margin:2px 0 0;font-size:16px;font-weight:500;color:var(--ui-text,#111827)}' +
            '#' + ID + ' .rnc-nota{margin:0;font-size:14px;color:var(--ui-text-soft,#374151)}' +
            '#' + ID + ' .rnc-erro{margin:0;font-size:14px;color:var(--ui-tint-red-text,#b91c1c)}' +
            '#' + ID + ' .rnc-rodape{flex-shrink:0;border-top:1px solid var(--ui-border-soft,#e5e7eb);background:var(--ui-surface-muted,#f9fafb);padding:12px 16px;padding-bottom:calc(12px + env(safe-area-inset-bottom,0px));display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap}' +
            '#' + ID + ' button{min-height:44px;padding:10px 16px;border-radius:8px;font-size:16px;font-weight:600;border:1px solid transparent;cursor:pointer}' +
            '#' + ID + ' .rnc-primario{background:var(--ui-action-solido,#1e4679);color:#fff}' +
            '#' + ID + ' .rnc-primario:hover{background:var(--ui-action-hover,#285990)}' +
            '#' + ID + ' .rnc-primario[disabled]{opacity:.6;cursor:wait}' +
            '#' + ID + ' .rnc-secundario{background:var(--ui-surface,#fff);border-color:var(--ui-border,#d1d5db);color:var(--ui-text,#111827)}';
        document.head.appendChild(s);
    }

    function fechar() {
        var m = document.getElementById(ID);
        if (m) m.remove();
        document.removeEventListener('keydown', aoTeclar);
    }

    function aoTeclar(e) {
        if (e.key === 'Escape') fechar();
    }

    function trocarControle(ref, html) {
        document.querySelectorAll('[data-renovacao-controle="' + ref + '"]').forEach(function (el) {
            el.outerHTML = html;
        });
    }

    /**
     * `ref` = id da certidão, ou "resultado:chave" quando a origem não emitiu e ainda não há
     * certidão (acompanhar até emitir). Devolve os parâmetros dos endpoints para cada caso.
     */
    function alvoDe(botao, ref) {
        var texto = String(ref);
        var i = texto.indexOf(':');
        var params = i > 0
            ? { resultado_id: texto.slice(0, i), chave: texto.slice(i + 1) }
            : { certidao_id: texto };
        var raiz = botao && botao.closest ? botao.closest('[data-renovacao-controle]') : null;
        if (raiz && raiz.getAttribute('data-compacto') === '1') params.compacto = 1;
        return params;
    }

    function query(params) {
        return Object.keys(params).map(function (k) {
            return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
        }).join('&');
    }

    function abrir(botao, ref) {
        injetarCss();
        fechar();
        botao.disabled = true;
        var params = alvoDe(botao, ref);

        pedir('/app/consultas/renovacao/previa?' + query(params), 'GET').then(function (j) {
            botao.disabled = false;
            if (!j.success) {
                window.alert(j.error || 'Não foi possível carregar a renovação agora.');
                return;
            }
            var p = j.previa;
            // Com apontamento não se espera o vencimento: consulta a cada N dias até regularizar.
            // Sem emissão (a origem não emitiu): tenta de novo a cada N dias até emitir.
            var acompanha = !!p.acompanhamento;
            var emissao = !!p.emissao;
            var titulo = emissao ? 'Acompanhar até emitir' : (acompanha ? 'Acompanhar até regularizar' : 'Renovar automaticamente');
            var linhaValidade = p.valida_ate
                ? '<div><dt>A atual vale até</dt><dd>' + esc(p.valida_ate) + '</dd></div>'
                : '';
            var diasAntecedencia = Math.abs(p.antecedencia);
            var prazoRenovacao = diasAntecedencia + (diasAntecedencia === 1 ? ' dia útil ' : ' dias úteis ') +
                (p.antecedencia < 0 ? 'após o vencimento' : 'antes de vencer');
            var linhaProxima = emissao
                ? '<div><dt>Situação hoje</dt><dd>' + esc(p.status) + '</dd></div>' +
                  '<div><dt>Próxima tentativa</dt><dd>' + esc(p.data_prevista) + ', e a cada ' + esc(p.intervalo_dias) + ' dias até emitir (até ' + esc(p.max_tentativas) + ' tentativas)</dd></div>'
                : acompanha
                ? '<div><dt>Situação hoje</dt><dd>' + esc(p.status) + '</dd></div>' +
                  '<div><dt>Próxima consulta</dt><dd>' + esc(p.data_prevista) + ', e a cada ' + esc(p.intervalo_dias) + ' dias enquanto houver apontamento</dd></div>'
                : '<div><dt>Próxima emissão</dt><dd>' + esc(p.data_prevista) + ', ' + esc(prazoRenovacao) + '</dd></div>';
            var nota = emissao
                ? 'Tentamos emitir a cada ' + esc(p.intervalo_dias) + ' dias. Se sair, passamos à renovação automática. Cada tentativa entra no resumo por e-mail e WhatsApp. Ligar não cobra agora.'
                : acompanha
                ? 'Consultamos até regularizar; depois, renovamos pelo prazo do órgão. Cada consulta entra no resumo por e-mail e WhatsApp. Ligar não cobra agora.'
                : 'Você recebe a previsão e o resultado no resumo por e-mail e WhatsApp. Se a origem não emitir, explicamos a próxima ação. Ligar não cobra agora.';
            var caixa = document.createElement('div');
            caixa.id = ID;
            caixa.setAttribute('role', 'dialog');
            caixa.setAttribute('aria-modal', 'true');
            caixa.setAttribute('aria-labelledby', ID + '-titulo');
            caixa.innerHTML =
                '<div class="rnc-painel">' +
                    '<div class="rnc-topo"><h2 id="' + ID + '-titulo">' + esc(titulo) + '</h2></div>' +
                    '<div class="rnc-corpo">' +
                        '<dl class="rnc-ficha">' +
                            '<div><dt>Certidão</dt><dd>' + esc(p.fonte) + '</dd></div>' +
                            '<div><dt>De</dt><dd>' + esc(p.alvo) + '</dd></div>' +
                            linhaValidade +
                            linhaProxima +
                            '<div><dt>Custo</dt><dd>' + esc(p.custo_label) + '</dd></div>' +
                        '</dl>' +
                        '<p class="rnc-nota">' + esc(nota) + '</p>' +
                        '<p class="rnc-erro" data-rnc-erro hidden></p>' +
                    '</div>' +
                    '<div class="rnc-rodape">' +
                        '<button type="button" class="rnc-secundario" data-rnc-cancelar>Cancelar</button>' +
                        '<button type="button" class="rnc-primario" data-rnc-confirmar>' + (acompanha ? 'Ligar acompanhamento' : 'Ligar renovação') + '</button>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(caixa);
            document.addEventListener('keydown', aoTeclar);

            caixa.addEventListener('click', function (e) {
                if (e.target === caixa || e.target.hasAttribute('data-rnc-cancelar')) fechar();
            });
            var confirmar = caixa.querySelector('[data-rnc-confirmar]');
            confirmar.focus();
            confirmar.addEventListener('click', function () {
                confirmar.disabled = true;
                pedir('/app/consultas/renovacao', 'POST', params).then(function (r) {
                    if (!r.success) {
                        confirmar.disabled = false;
                        var erro = caixa.querySelector('[data-rnc-erro]');
                        erro.textContent = r.error || 'Não foi possível ligar a renovação agora.';
                        erro.hidden = false;
                        return;
                    }
                    // O servidor devolve o controle pronto, do mesmo partial da tela.
                    trocarControle(ref, r.html || '');
                    fechar();
                });
            });
        });
    }

    async function desligar(botao, assinaturaId, ref) {
        if (!await window.confirmarAcao('Desligar o acompanhamento desta certidão?', 'Desligar')) return;
        botao.disabled = true;
        var params = alvoDe(botao, ref);
        delete params.certidao_id;
        pedir('/app/consultas/renovacao/' + encodeURIComponent(assinaturaId) + '?' + query(params), 'DELETE').then(function (j) {
            if (!j.success) {
                botao.disabled = false;
                window.alert(j.error || 'Não foi possível desligar agora.');
                return;
            }
            trocarControle(ref, j.html || '');
        });
    }

    window.renovacaoCertidao = { abrir: abrir, desligar: desligar };
})();
