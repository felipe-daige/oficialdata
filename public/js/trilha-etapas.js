/**
 * Trilha de etapas — o pincel do partial `autenticado/consulta/partials/_trilha-etapas.blade.php`.
 *
 * Carregado pelo LAYOUT (`autenticado/layouts/app.blade.php`), como o `catalogo-fontes.js`: é
 * dependência de script de view (`consulta-fontes.js`) e a navegação SPA anexa `<script src>` como
 * tag async — dependência compartilhada declarada na view carregaria em ordem não determinística.
 *
 * Pinta tudo o que a trilha mostra a partir de um número de etapa: título, "Etapa N de M", barra,
 * `aria-valuenow`, linha de ajuda, e cada passo (cor do número, do rótulo e da borda, o resumo, o
 * `aria-current` e o cursor de quem ainda não é alcançável).
 *
 * 🔴 Existe porque as duas telas tinham CÓPIAS disso, e a do monitoramento era a empobrecida:
 * pintava só a bolinha do número. Sem `aria-current`, sem "Etapa N de 3", sem cursor `not-allowed`
 * no passo bloqueado e sem esconder o resumo vazio (que ficava com um travessão solto). Trilha se
 * corrige num lugar só.
 *
 * Contrato: os ids/classes são derivados do `prefixo` — `#<p>-progresso-titulo`, `#<p>-progresso-
 * atual`, `#<p>-progresso-barra`, `#<p>-progresso-trilho`, `#<p>-progresso-ajuda`, `.<p>-passo`
 * (com `.<p>-passo-numero`, `.<p>-passo-rotulo`, `.<p>-passo-resumo`). Mesmo `prefixo` do partial.
 */
(function () {
    'use strict';

    var COR_ACAO = 'var(--ui-action)';
    var COR_OK = '#047857';
    var CINZA = 'var(--ui-surface-strong)';

    function texto(id, valor) {
        var el = document.getElementById(id);
        if (el) { el.textContent = valor; }
    }

    /**
     * @param {Object} o
     * @param {string} o.prefixo   Prefixo de ids/classes (o mesmo passado ao partial).
     * @param {number} o.etapa     Etapa atual (1-based).
     * @param {number} [o.total]   Total de etapas — default: quantos `.<p>-passo` existem.
     * @param {Object} [o.titulos] `numero => título` do cartão.
     * @param {Object} [o.ajudas]  `numero => linha de ajuda`.
     * @param {Object} [o.resumos] `numero => resumo do passo` ('' esconde a linha).
     * @param {Function} [o.alcancavel] `numero => bool`. Passo à frente do gate não é clicável —
     *        o clique morto ensina menos que o cursor. Default: só o passado e o atual.
     */
    function pintar(o) {
        var p = o.prefixo;
        var etapa = o.etapa;
        var passos = Array.prototype.slice.call(document.querySelectorAll('.' + p + '-passo'));
        var total = o.total || passos.length || 1;
        var titulos = o.titulos || {};
        var ajudas = o.ajudas || {};
        var resumos = o.resumos || {};
        var alcancavel = o.alcancavel || function (n) { return n <= etapa; };

        if (titulos[etapa] !== undefined) { texto(p + '-progresso-titulo', titulos[etapa]); }
        if (ajudas[etapa] !== undefined) { texto(p + '-progresso-ajuda', ajudas[etapa]); }
        texto(p + '-progresso-atual', String(etapa));

        var barra = document.getElementById(p + '-progresso-barra');
        if (barra) { barra.style.width = ((etapa / total) * 100).toFixed(3) + '%'; }
        var trilho = document.getElementById(p + '-progresso-trilho');
        if (trilho) { trilho.setAttribute('aria-valuenow', String(etapa)); }

        passos.forEach(function (passo) {
            var n = parseInt(passo.dataset.irEtapa, 10);
            var atual = n === etapa;
            var concluido = n < etapa;

            // Hex inline: `bg-*` do Tailwind v4 compila oklch e some em browser antigo.
            var numero = passo.querySelector('.' + p + '-passo-numero');
            if (numero) {
                numero.style.backgroundColor = atual ? COR_ACAO : (concluido ? COR_OK : CINZA);
                numero.style.color = (atual || concluido) ? '#ffffff' : 'var(--ui-text-muted)';
                numero.textContent = concluido ? '✓' : String(n);
            }

            var rotulo = passo.querySelector('.' + p + '-passo-rotulo');
            if (rotulo) { rotulo.style.color = atual ? 'var(--ui-text)' : (concluido ? 'var(--ui-text-soft)' : 'var(--ui-text-muted)'); }

            // `display` inline e não a classe `hidden`: o span nasce `hidden lg:inline` (some no
            // mobile de propósito), e tirar `hidden` o faria aparecer justamente onde não cabe.
            var resumo = passo.querySelector('.' + p + '-passo-resumo');
            if (resumo) {
                var valor = resumos[n] || '';
                resumo.textContent = valor;
                resumo.style.display = valor ? '' : 'none';
            }

            passo.style.borderColor = atual ? COR_ACAO : 'var(--ui-border)';
            passo.style.backgroundColor = atual ? 'var(--ui-surface-muted)' : 'var(--ui-surface)';
            if (atual) { passo.setAttribute('aria-current', 'step'); } else { passo.removeAttribute('aria-current'); }

            var livre = alcancavel(n);
            passo.style.cursor = livre ? 'pointer' : 'not-allowed';
            passo.style.opacity = livre ? '1' : '0.6';
            passo.setAttribute('aria-disabled', livre ? 'false' : 'true');
        });
    }

    window.TrilhaEtapas = { pintar: pintar };
})();
