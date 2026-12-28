/**
 * Leitura da matrícula por IA — botão de compra e polling do card.
 *
 * Spec: docs/produtos/leitura-matricula.md §6.
 *
 * Global (carregado no layout) porque o card da fonte chega também por HTML via AJAX (perfil,
 * detalhe expansível), onde `<script>` da view não roda. O botão chama `window.lerMatricula(this)`
 * por `onclick` inline e o polling é um único `setInterval` que procura `[data-leitura-polling]`
 * no DOM — não há listener por card para vazar entre navegações do SPA.
 *
 * Polling simples: a cada 5 s, até 3 min por card. Sem SSE novo.
 */
(function () {
    'use strict';

    if (window.lerMatricula) return;

    var INTERVALO = 5000;
    var TETO_MS = 360000; // 6 min: leitura com novas tentativas do provedor passa de 3 min

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function trocar(card, html) {
        var tmp = document.createElement('div');
        tmp.innerHTML = html.trim();
        var novo = tmp.firstElementChild;
        if (novo && card.parentNode) card.parentNode.replaceChild(novo, card);
        return novo;
    }

    function erro(card, texto) {
        var el = card.querySelector('[data-leitura-erro]');
        if (el) {
            el.textContent = texto;
            el.classList.remove('hidden');
        } else if (window.showToast) {
            window.showToast(texto, 'error');
        }
    }

    window.lerMatricula = function (botao) {
        var card = botao.closest('[data-leitura-matricula]');
        if (!card || botao.disabled) return;
        botao.disabled = true;
        var rotulo = botao.textContent;
        botao.textContent = 'Lendo a matrícula…';

        fetch(botao.getAttribute('data-leitura-pedir'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf()
            },
            body: JSON.stringify({ consulta_resultado_id: Number(botao.getAttribute('data-resultado-id')) })
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (corpo) { return { r: r, corpo: corpo }; });
        }).then(function (res) {
            if (res.r.ok && res.corpo.html) {
                trocar(card, res.corpo.html);
                return;
            }
            botao.disabled = false;
            botao.textContent = rotulo;
            var msg = res.corpo.message || 'Não foi possível pedir a leitura agora.';
            erro(card, msg);
            if (res.r.status === 402 && res.corpo.recarga_url) {
                window.confirmarAcao('Recarregar o saldo agora? ' + msg, 'Recarregar').then(function (sim) {
                    if (sim) window.location.href = res.corpo.recarga_url;
                });
            }
        }).catch(function () {
            botao.disabled = false;
            botao.textContent = rotulo;
            erro(card, 'Falha de conexão. Tente de novo.');
        });
    };

    function consultar(card) {
        var cartao = card.querySelector('[data-progresso-card]');
        if (cartao && window.ProgressoCard && !cartao._progresso) cartao._progresso = window.ProgressoCard.ligar(cartao);
        var inicio = Number(card.getAttribute('data-leitura-inicio') || 0);
        if (!inicio) {
            inicio = Date.now();
            card.setAttribute('data-leitura-inicio', String(inicio));
        }
        if (card.getAttribute('data-leitura-buscando') === '1') return;
        if (Date.now() - inicio > TETO_MS) {
            card.removeAttribute('data-leitura-polling');
            return;
        }
        card.setAttribute('data-leitura-buscando', '1');
        fetch(card.getAttribute('data-leitura-url'), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.ok ? r.json() : null; }).then(function (corpo) {
            card.removeAttribute('data-leitura-buscando');
            if (corpo && corpo.leitura && !corpo.leitura.em_andamento && corpo.html) {
                trocar(card, corpo.html);
                return;
            }
            // Ainda lendo: atualiza a etapa e o texto no cartão de espera padrão.
            var l = corpo && corpo.leitura;
            var cartao = card.querySelector('[data-progresso-card]');
            if (l && cartao && window.ProgressoCard) {
                if (!cartao._progresso) cartao._progresso = window.ProgressoCard.ligar(cartao);
                cartao._progresso.atualizar({ frase: l.frase, detalhe: l.detalhe, fracao: null });
            }
        }).catch(function () {
            card.removeAttribute('data-leitura-buscando');
        });
    }

    setInterval(function () {
        document.querySelectorAll('[data-leitura-polling]').forEach(consultar);
    }, INTERVALO);
})();
