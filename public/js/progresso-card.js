// public/js/progresso-card.js
// Cartão de espera ÚNICO — o comportamento, em uma cópia só.
//
// O desenho é `resources/views/components/progresso-card.blade.php` (<x-progresso-card>). Este
// módulo NÃO monta markup: escreve nos ids derivados do `prefixo` do cartão, e quando um cartão
// precisa nascer em runtime ele CLONA o molde de `progresso-card-molde.blade.php`.
//
// Carregado pelo LAYOUT autenticado, como `status-carregando.js` e `trilha-etapas.js`: é
// dependência de script de view, e o SPA anexa <script src> como tag async — dependência
// compartilhada declarada na view carrega em ordem não determinística.
//
// Uso:
//   var p = window.ProgressoCard.ligar('processos-card');       // o cartão já está na página
//   var p = window.ProgressoCard.montar(alvo, { denso: true }); // clona o molde dentro de `alvo`
//   p.atualizar({ estado, contador, frase, detalhe, fracao, unidades, achados, linhas }); // Tasks 3-4
//   p.concluir({ estado: 'Concluído', acoes: [{ rotulo, href }] });                        // Tasks 3-4
//   p.falhar({ estado: 'Falhou', linhas: ['2 tribunais não responderam'] });                // Tasks 3-4
//   p.desligar();
//
// `ligar()` devolve `null` quando não acha cartão nenhum — quem chama decide o que fazer (ex.:
// tentar um segundo id). Só `montar()` devolve o shim no-op, porque ali a ausência é sempre a
// mesma causa (layout em cache sem este arquivo/molde) e o chamador não tem como se defender
// sozinho — ver Constraints da Task 2.
(function () {
    'use strict';

    /** Resolve id, seletor CSS ou elemento; sem argumento, o primeiro cartão da página. */
    function resolver(ref) {
        if (!ref) return document.querySelector('[data-progresso-card]');
        if (typeof ref === 'string') {
            var porId = document.getElementById(ref);
            if (porId) return porId;
            try {
                // Seletor malformado (id digitado errado, começa com dígito, `:`/`.` solto) tem
                // que degradar para "não achei" — nunca para exceção. Quem chama encadeia
                // `ligar(a) || ligar(b)` (Task 9); um `throw` aqui quebraria o encadeamento em vez
                // de cair pro segundo operando.
                return document.querySelector(ref);
            } catch (e) {
                return null;
            }
        }
        return ref;
    }

    function nos(card) {
        var p = card.getAttribute('data-prefixo') || 'progresso';
        var id = function (sufixo) { return document.getElementById(p + '-' + sufixo); };

        return {
            card: card,
            denso: card.getAttribute('data-denso') === '1',
            tarja: id('tarja'), estado: id('estado'), contador: id('contador'),
            spinner: id('spinner'), titulo: id('titulo'), detalhe: id('detalhe'),
            pct: id('pct'), linhas: id('linhas'), barra: id('barra'),
            chips: id('chips'), rodape: id('rodape'), achados: id('achados'), acoes: id('acoes'),
        };
    }

    /** Cartão já presente na página (renderizado pelo servidor). `null` se não achar. */
    function ligar(ref) {
        var card = resolver(ref);
        if (!card) return null;

        return criarHandle(nos(card));
    }

    /**
     * Clona o molde dentro de `alvo`. NUNCA montar markup aqui: markup em duas fontes divergiria,
     * e o primeiro a divergir seria justamente um id de que este módulo depende.
     */
    function montar(alvo, opcoes) {
        opcoes = opcoes || {};
        var molde = document.querySelector('[data-progresso-molde]');
        if (!molde || !alvo) return shim();

        var copia = molde.content.cloneNode(true);
        var card = copia.querySelector('[data-progresso-card]');
        if (!card) return shim();

        if (opcoes.prefixo) {
            // Renomeia os ids do clone: dois cartões na mesma página (o drawer abre sobre o canvas,
            // que já tem um) colidiriam no getElementById e o segundo pintaria no primeiro.
            var de = card.getAttribute('data-prefixo') || 'progresso';
            card.setAttribute('data-prefixo', opcoes.prefixo);
            Array.prototype.forEach.call(copia.querySelectorAll('[id]'), function (el) {
                if (el.id.indexOf(de + '-') === 0) {
                    el.id = opcoes.prefixo + el.id.slice(de.length);
                }
            });
        }
        if (opcoes.denso) card.setAttribute('data-denso', '1');

        alvo.appendChild(copia);

        return criarHandle(nos(card));
    }

    // `atualizar`, `concluir` e `falhar` entram nas Tasks 3 e 4 — a fábrica já guarda `timer` para
    // os pollers delas, e `nos` fica exposto no handle para as duas escreverem nos elementos.
    function criarHandle(n) {
        var timer = null;

        return {
            nos: n,
            desligar: function () {
                if (timer) { window.clearInterval(timer); timer = null; }
            },
            _timer: function (t) { timer = t; },
            _lerTimer: function () { return timer; },
        };
    }

    /** Nada quebra se o módulo não achou molde/alvo: todo método existe e não faz nada. */
    function shim() {
        var vazio = function () { return vazio; };

        return {
            nos: null, atualizar: vazio, concluir: vazio, falhar: vazio, desligar: vazio,
            _timer: vazio, _lerTimer: function () { return null; },
        };
    }

    window.ProgressoCard = { ligar: ligar, montar: montar, _nos: nos };
}());
