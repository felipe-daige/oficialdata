/**
 * Pix da primeira consulta (20/11/2026) — janela compartilhada pela revisão da consulta
 * (`consulta-fontes.js`) e pelo modal de matrícula (`consulta-especifica.js`).
 *
 * Conta que nunca depositou paga no Pix o valor da consulta (piso R$ 5), em vez do depósito mínimo.
 * O QR é o depósito avulso do Asaas (`POST /app/pagamento/asaas` com `forma=pix` e
 * `primeira_consulta`); o servidor confere a elegibilidade e o piso. Quando o saldo entra, chama
 * `aoPagar` — quem abriu refaz a cotação. Fechar antes não perde nada: o pagamento vira saldo.
 * docs/produtos/payments.md#pix-da-primeira-consulta-2026-11-20
 */
(function () {
    'use strict';

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function brl(v) {
        return 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',');
    }

    function abrir(valor, aoPagar) {
        var antigo = document.getElementById('cfa-pix-modal');
        if (antigo) antigo.remove();
        var d = document.createElement('dialog');
        d.id = 'cfa-pix-modal';
        d.setAttribute('aria-labelledby', 'cfa-pix-titulo');
        // Centralização explícita: o reset global zera a margem do <dialog> e ele grudava no canto.
        d.style.cssText = 'position:fixed;inset:0;margin:auto;height:fit-content;max-height:calc(100vh - 2rem);overflow:auto;width:min(26rem,calc(100vw - 2rem));padding:0;border:1px solid var(--ui-border);border-radius:14px;background:var(--ui-surface);color:var(--ui-text);';
        d.innerHTML = '<div style="padding:1.25rem 1.25rem 1rem;">'
            + '<h2 id="cfa-pix-titulo" style="font-size:1.125rem;font-weight:700;margin:0;">Pagar ' + brl(valor) + ' no Pix</h2>'
            + '<p style="margin:.4rem 0 0;font-size:.875rem;color:var(--ui-text-soft);">Primeira consulta, sem depósito mínimo. Assim que o Pix cair, a consulta começa sozinha.</p>'
            + '<div data-pix-corpo style="margin-top:1rem;text-align:center;font-size:.9375rem;">Gerando o QR Code…</div>'
            + '<p data-pix-status role="status" aria-live="polite" style="margin:.75rem 0 0;font-size:.875rem;text-align:center;color:var(--ui-text-soft);"></p>'
            + '</div><div style="display:flex;justify-content:flex-end;padding:.75rem 1.25rem;border-top:1px solid var(--ui-border);">'
            + '<button type="button" data-pix-fechar style="min-height:44px;padding:.5rem 1rem;border:1px solid var(--ui-border);border-radius:8px;background:transparent;color:var(--ui-text);font-weight:600;cursor:pointer;">Fechar</button></div>';
        document.body.appendChild(d);
        var corpo = d.querySelector('[data-pix-corpo]');
        var status = d.querySelector('[data-pix-status]');
        var timer = null;
        var fim = Date.now() + 15 * 60 * 1000;
        function encerrar() { clearTimeout(timer); if (d.open) d.close(); d.remove(); }
        d.querySelector('[data-pix-fechar]').addEventListener('click', encerrar);
        d.addEventListener('cancel', function () { clearTimeout(timer); d.remove(); });
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaPixPrimeiraConsulta = function () { clearTimeout(timer); if (d.isConnected) d.remove(); };
        d.showModal();

        fetch('/app/pagamento/asaas', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: JSON.stringify({ amount: valor, forma: 'pix', primeira_consulta: true })
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }).then(function (res) {
            if (!res.ok) { corpo.textContent = res.j.error || res.j.message || 'Não foi possível gerar o Pix. Tente novamente.'; return; }
            var tx = (res.j.point_of_interaction || {}).transaction_data || {};
            corpo.replaceChildren();
            if (tx.qr_code_base64) {
                var img = document.createElement('img');
                img.src = 'data:image/png;base64,' + tx.qr_code_base64;
                img.alt = 'QR Code do Pix de ' + brl(valor);
                img.width = 200; img.height = 200;
                img.style.cssText = 'display:block;margin:0 auto;background:#fff;padding:8px;border-radius:8px;';
                corpo.appendChild(img);
            }
            if (tx.qr_code) {
                var copia = document.createElement('button');
                copia.type = 'button';
                copia.textContent = 'Copiar código Pix';
                copia.style.cssText = 'margin-top:.75rem;min-height:44px;padding:.5rem 1rem;border:0;border-radius:8px;background:var(--ui-action-solido, #1d4f91);color:#fff;font-weight:700;cursor:pointer;';
                copia.addEventListener('click', function () {
                    (navigator.clipboard ? navigator.clipboard.writeText(tx.qr_code) : Promise.reject()).then(function () {
                        copia.textContent = 'Código copiado';
                    }).catch(function () { window.prompt('Copie o código Pix:', tx.qr_code); });
                });
                corpo.appendChild(copia);
            }
            if (!tx.qr_code && !tx.qr_code_base64 && res.j.invoice_url) {
                var link = document.createElement('a');
                link.href = res.j.invoice_url; link.target = '_blank'; link.rel = 'noopener';
                link.textContent = 'Abrir a cobrança do Pix';
                corpo.appendChild(link);
            }
            status.textContent = 'Aguardando o pagamento…';
            (function conferir() {
                if (!d.isConnected) return;
                if (Date.now() > fim) { status.textContent = 'O QR Code expirou na tela. Se você pagou, o valor entra no saldo.'; return; }
                fetch(res.j.status_url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.json(); }).then(function (st) {
                        if (st.saldo_liberado) {
                            status.textContent = 'Pagamento confirmado. Iniciando a consulta…';
                            setTimeout(function () { encerrar(); if (typeof aoPagar === 'function') aoPagar(); }, 800);
                            return;
                        }
                        if (st.status === 'rejected' || st.status === 'cancelled') { status.textContent = 'O pagamento não foi concluído. Gere um novo Pix.'; return; }
                        timer = setTimeout(conferir, 4000);
                    }).catch(function () { timer = setTimeout(conferir, 6000); });
            })();
        }).catch(function () { corpo.textContent = 'Não foi possível gerar o Pix. Tente novamente.'; });
    }


    window.PixPrimeiraConsulta = { abrir: abrir };
})();
