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
//   p.atualizar({ estado, contador, frase, detalhe, fracao, unidades, achados, linhas });
//   p.concluir({ estado: 'Concluído', acoes: [{ rotulo, href }] });                        // Task 4
//   p.falhar({ estado: 'Falhou', linhas: ['2 tribunais não responderam'] });                // Task 4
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

    // `concluir` e `falhar` entram na Task 4 — a fábrica já guarda `timer` para os pollers delas,
    // e `nos` fica exposto no handle para as duas escreverem nos elementos.
    var CORES_CHIP = {
        pronto: ['#ecfdf5', '#047857', '✓'],
        agora:  ['#fffbeb', '#b45309', '•'],
        espera: ['#f3f4f6', '#6b7280', ''],
    };

    /** Segundos → "40s" / "2min". O número sozinho não diz a unidade. */
    function tempoCurto(seg) {
        seg = Math.max(0, Math.round(seg));

        return seg < 90 ? seg + 's' : Math.round(seg / 60) + 'min';
    }

    function escreverChips(n, unidades) {
        if (!n.chips) return;
        if (unidades === null || !unidades || !unidades.length) {
            n.chips.style.display = 'none';
            n.chips.innerHTML = '';

            return;
        }

        n.chips.innerHTML = '';
        n.chips.style.display = 'flex';

        // No drawer (320 px) 17 chips quebram em seis fileiras mais altas que o cartão. Denso
        // mostra o da vez e resume o resto — a pergunta ali é "está andando?", não "quais são".
        var lista = unidades;
        var resto = 0;
        if (n.denso && unidades.length > 3) {
            var iAgora = unidades.findIndex(function (u) { return u.estado === 'agora'; });
            var corte = Math.max(0, Math.min(iAgora, unidades.length - 3));
            lista = unidades.slice(corte, corte + 3);
            resto = unidades.length - lista.length;
        }

        lista.forEach(function (u) {
            var cor = CORES_CHIP[u.estado] || CORES_CHIP.espera;
            var el = document.createElement('span');
            el.className = 'inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-xs font-semibold';
            // Hex inline: badge com classe Tailwind de cor não renderiza em todo browser (v4 → oklch).
            el.style.backgroundColor = cor[0];
            el.style.color = cor[1];
            // Só o da vez ganha contorno: entre 17 chips do mesmo tamanho, cor sozinha não fixa o
            // olho — e "quem está rodando agora" é justamente o que a espera precisa responder.
            el.style.border = '1px solid ' + (u.estado === 'agora' ? cor[1] : 'transparent');
            el.title = u.nome || u.sigla;
            el.setAttribute('aria-label', u.nome || u.sigla);
            el.textContent = (cor[2] ? cor[2] + ' ' : '') + (u.sigla || u.nome);
            n.chips.appendChild(el);
        });

        if (resto > 0) {
            var mais = document.createElement('span');
            mais.className = 'text-xs font-semibold text-gray-500';
            mais.textContent = '+' + resto;
            n.chips.appendChild(mais);
        }
    }

    function escreverContador(n, c, parado) {
        if (!n.contador) return;
        // Desfecho não tem posição: "6 de 17" ao lado de "Concluído" é a mesma mentira do spinner
        // que não para.
        if (parado || c === null || !c || !c.total) {
            n.contador.style.display = 'none';

            return;
        }

        var texto = c.feitos + ' de ' + c.total + (c.unidade ? ' ' + c.unidade : '');

        // "restam": o número sozinho não diz se é o tempo gasto ou o que falta, e as duas leituras
        // levam a decisões opostas sobre fechar a aba. Só com 2 concluídos — com um só, a primeira
        // origem lenta faria a tela prometer meia hora. No denso não cabe.
        if (!n.denso && c.feitos >= 2 && c.decorrido > 0) {
            texto += ' · restam ' + tempoCurto((c.decorrido / c.feitos) * (c.total - c.feitos));
        }

        n.contador.textContent = texto;
        n.contador.style.display = '';
    }

    function pintarTarja(n, parado, tom) {
        var ok = parado && tom !== 'atencao';
        // Âmbar cobre "rodando" e "acabou sem resposta" — os dois pedem atenção, nenhum é erro do
        // usuário. Verde é só fim bem-sucedido. Token inline: `bg-*` da v4 compila oklch.
        var bg = ok ? 'var(--ui-tint-green-bg)' : 'var(--ui-tint-amber-bg)';
        var fg = ok ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-amber-text)';
        if (n.tarja) n.tarja.style.backgroundColor = bg;
        if (n.estado) n.estado.style.color = fg;
        // O contador vive DENTRO da tarja: sem isto fica tinta âmbar sobre fundo verde.
        if (n.contador) n.contador.style.color = fg;
    }

    function criarHandle(n) {
        var timer = null;
        var iniciadoEm = Date.now();

        function atualizar(d, opcoes) {
            d = d || {};
            opcoes = opcoes || {};
            var parado = Boolean(opcoes.parado);

            if (d.estado !== undefined && n.estado) n.estado.textContent = d.estado;
            if (d.frase !== undefined && n.titulo) n.titulo.textContent = d.frase;
            if (d.detalhe !== undefined && n.detalhe) n.detalhe.textContent = d.detalhe;

            pintarTarja(n, parado, opcoes.tom);

            // `style.display`, NUNCA classList.toggle('hidden'): no CSS compilado `.hidden` vem
            // antes de `.inline-block` com a mesma especificidade, a classe perde, e era isto que
            // deixava o anel girando depois de pronto.
            if (n.spinner) n.spinner.style.display = parado ? 'none' : '';

            if (d.contador !== undefined) escreverContador(n, d.contador, parado);
            if (d.unidades !== undefined) escreverChips(n, d.unidades);

            // `fracao` omitido não mexe nem na barra nem no pct: duas chamadas diferentes escrevem
            // no mesmo cartão (uma manda frase/detalhe sem saber a fração, outra manda
            // fracao/unidades sem saber a frase) e quem não sabe a fração não pode apagar o que a
            // outra acabou de desenhar — senão o % some enquanto a barra continua andando.
            if (d.fracao !== undefined) {
                if (n.barra && window.Motion && window.Motion.barra) {
                    // `null` = indeterminado. Barra que anda sozinha até 90% e trava é pior que
                    // assumir a incerteza: a pessoa aprende em dois usos que o número mente.
                    window.Motion.barra(n.barra, d.fracao);
                }

                if (n.pct) {
                    // Desfecho não tem posição: mesma razão do contador acima, `parado` apaga o
                    // pct mesmo quando um número válido foi passado.
                    var temPct = !parado && d.fracao !== null;
                    n.pct.textContent = temPct ? Math.round(d.fracao * 100) + '%' : '';
                    n.pct.style.display = temPct ? '' : 'none';
                }
            }

            if (d.linhas !== undefined && n.linhas) {
                n.linhas.innerHTML = '';
                var linhas = d.linhas || [];
                n.linhas.style.display = linhas.length ? '' : 'none';
                linhas.forEach(function (texto) {
                    var li = document.createElement('li');
                    li.className = 'text-sm text-gray-500';
                    li.textContent = '• ' + texto;
                    n.linhas.appendChild(li);
                });
            }

            if (d.achados !== undefined && n.achados) n.achados.textContent = d.achados || '';

            // Rodapé só existe quando tem o que dizer: divisória sobre espaço vazio lê como defeito
            // de render. `display` e não `hidden` — a caixa é flex.
            if (n.rodape) {
                var tem = Boolean(n.achados && n.achados.textContent)
                    || Boolean(n.acoes && n.acoes.childNodes.length);
                n.rodape.style.display = tem ? 'flex' : 'none';
            }

            return this;
        }

        return {
            nos: n,
            atualizar: atualizar,
            desligar: function () {
                if (timer) { window.clearInterval(timer); timer = null; }

                return this;
            },
            _iniciadoEm: function () { return iniciadoEm; },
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
