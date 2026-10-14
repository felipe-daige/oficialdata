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

    function trocarControle(certidaoId, html) {
        document.querySelectorAll('[data-renovacao-controle="' + certidaoId + '"]').forEach(function (el) {
            el.outerHTML = html;
        });
    }

    function controleLigado(estado) {
        return '<div data-renovacao-controle="' + Number(estado.certidao_id) + '"><span class="inline-flex flex-wrap items-center gap-2 text-sm">' +
            '<span class="rounded px-2 py-0.5 font-semibold text-white" style="background-color: #047857">Ligada</span>' +
            '<span class="text-gray-700">próxima em ' + esc(estado.proxima) + '</span>' +
            '<button type="button" class="font-medium text-gray-600 underline hover:text-gray-900" ' +
            'onclick="window.renovacaoCertidao && window.renovacaoCertidao.desligar(this, ' + Number(estado.assinatura_id) + ', ' + Number(estado.certidao_id) + ')">Desligar</button>' +
            '</span></div>';
    }

    function controleDesligado(certidaoId) {
        return '<div data-renovacao-controle="' + Number(certidaoId) + '"><button type="button" ' +
            'class="inline-flex min-h-[44px] items-center rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-50" ' +
            'onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, ' + Number(certidaoId) + ')">Renovar automaticamente</button></div>';
    }

    function abrir(botao, certidaoId) {
        injetarCss();
        fechar();
        botao.disabled = true;

        pedir('/app/consultas/renovacao/previa?certidao_id=' + encodeURIComponent(certidaoId), 'GET').then(function (j) {
            botao.disabled = false;
            if (!j.success) {
                window.alert(j.error || 'Não foi possível carregar a renovação agora.');
                return;
            }
            var p = j.previa;
            var caixa = document.createElement('div');
            caixa.id = ID;
            caixa.setAttribute('role', 'dialog');
            caixa.setAttribute('aria-modal', 'true');
            caixa.setAttribute('aria-labelledby', ID + '-titulo');
            caixa.innerHTML =
                '<div class="rnc-painel">' +
                    '<div class="rnc-topo"><h2 id="' + ID + '-titulo">Renovar automaticamente</h2></div>' +
                    '<div class="rnc-corpo">' +
                        '<dl class="rnc-ficha">' +
                            '<div><dt>Certidão</dt><dd>' + esc(p.fonte) + '</dd></div>' +
                            '<div><dt>De</dt><dd>' + esc(p.alvo) + '</dd></div>' +
                            '<div><dt>A atual vale até</dt><dd>' + esc(p.valida_ate) + '</dd></div>' +
                            '<div><dt>Próxima emissão</dt><dd>' + esc(p.data_prevista) + ', ' + esc(p.antecedencia) + ' dias úteis antes de vencer</dd></div>' +
                            '<div><dt>Custo</dt><dd>' + esc(p.custo_label) + '</dd></div>' +
                        '</dl>' +
                        '<p class="rnc-nota">Avisamos só no dia da renovação, num resumo único por e-mail e WhatsApp, já com a certidão nova. Ligar não cobra nada agora.</p>' +
                        '<p class="rnc-erro" data-rnc-erro hidden></p>' +
                    '</div>' +
                    '<div class="rnc-rodape">' +
                        '<button type="button" class="rnc-secundario" data-rnc-cancelar>Cancelar</button>' +
                        '<button type="button" class="rnc-primario" data-rnc-confirmar>Ligar renovação</button>' +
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
                pedir('/app/consultas/renovacao', 'POST', { certidao_id: certidaoId }).then(function (r) {
                    if (!r.success) {
                        confirmar.disabled = false;
                        var erro = caixa.querySelector('[data-rnc-erro]');
                        erro.textContent = r.error || 'Não foi possível ligar a renovação agora.';
                        erro.hidden = false;
                        return;
                    }
                    trocarControle(certidaoId, controleLigado(r.estado));
                    fechar();
                });
            });
        });
    }

    function desligar(botao, assinaturaId, certidaoId) {
        if (!window.confirm('Desligar a renovação automática desta certidão?')) return;
        botao.disabled = true;
        pedir('/app/consultas/renovacao/' + encodeURIComponent(assinaturaId), 'DELETE').then(function (j) {
            if (!j.success) {
                botao.disabled = false;
                window.alert(j.error || 'Não foi possível desligar agora.');
                return;
            }
            trocarControle(certidaoId, controleDesligado(certidaoId));
        });
    }

    window.renovacaoCertidao = { abrir: abrir, desligar: desligar };
})();
