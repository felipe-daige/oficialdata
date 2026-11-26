/*
 * Tour guiado — holofote sobre a tela real, com passos de LER e passos de FAZER.
 *
 * Mora no layout (não na view) porque um tour atravessa telas pela navegação SPA: o da consulta
 * pelo alvo começa em /consultas e termina em /app/consultas?fluxo=alvos. O passo atual
 * fica em sessionStorage e é retomado a cada `spa:navegou`.
 *
 * - Passo `ver`: bloqueia cliques fora do balão, avança no Próximo.
 * - Passo `fazer`: libera a tela e avança SOZINHO quando `feito()` fica verdadeiro (checado a cada
 *   300 ms — mais robusto que depender dos eventos internos de cada tela). Tem "Próximo passo" para seguir sem fazer.
 *   Só entra como `fazer` ação SEGURA: nada que crie cadastro ou cobre. O tour nunca clica em
 *   "Consultar agora".
 * - Abre sozinho na 1ª visita de CADA TELA do tour (`window.toursVistos`, do ATOR) e sempre pelo
 *   `?` da topbar. "Visto" é por tela (`chaveVisto`): quem fechou o tour na etapa 1 — ou saiu
 *   para outra tela no meio — ainda recebe a parte da etapa 2 ao chegar nela pela 1ª vez.
 *
 * O `?` da topbar é interceptado AQUI, na fase de captura: em tela com tour, este listener
 * responde e para a propagação; em tela sem tour, o topbar.js segue mostrando o "em breve".
 *
 * docs/plataforma/tour-guiado.md
 */
(function () {
    'use strict';

    if (window.TourGuiado) return;

    var CHAVE_ESTADO = 'tour-guiado:ativo';
    var TOPO_CELULAR = 68; // reserva, se a faixa do topo do celular (.mobile-auth-topbar) não existir
    var tours = {};
    var atual = null; // { tour, indice, ctx, timer }
    var ui = null;

    // ------------------------------------------------------------------ utilidades

    function q(sel) { return typeof sel === 'string' ? document.querySelector(sel) : sel; }

    function visivel(el) {
        if (!el) return false;
        var r = el.getBoundingClientRect();
        return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden';
    }

    function primeiroVisivel() {
        for (var i = 0; i < arguments.length; i++) {
            var el = q(arguments[i]);
            if (visivel(el)) return el;
        }
        return null;
    }

    function ler(k) { try { return JSON.parse(sessionStorage.getItem(k) || 'null'); } catch (e) { return null; } }
    function gravar(k, v) { try { v === null ? sessionStorage.removeItem(k) : sessionStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }

    function toast(msg) { if (typeof window.showToast === 'function') window.showToast(msg, 'info'); }

    // Fundo da faixa do topo no celular, MEDIDO: ela quebra em duas linhas (plano + ações) e ganha
    // o aviso de cadastro, então passa de 120 px. Fixo em 68, o alvo rolava para baixo dela.
    function topoCelular() {
        var t = document.querySelector('.mobile-auth-topbar');
        var r = t ? t.getBoundingClientRect() : null;
        return r && r.height > 0 ? Math.max(Math.round(r.bottom), 0) : TOPO_CELULAR;
    }

    function vistos() { return Array.isArray(window.toursVistos) ? window.toursVistos : []; }

    function marcarVisto(chave) {
        if (vistos().indexOf(chave) !== -1) return;
        window.toursVistos = vistos().concat([chave]);
        var meta = document.querySelector('meta[name="csrf-token"]');
        fetch('/app/tour/' + encodeURIComponent(chave) + '/visto', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': meta ? meta.content : '', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).catch(function () {});
    }

    function paginaAtual() {
        for (var chave in tours) {
            var p = tours[chave].pagina(window.location);
            if (p) return { chave: chave, pagina: p };
        }
        return null;
    }

    // 1ª tela do tour usa a chave pura; as seguintes, `chave:pagina` (ex.: `consulta-alvos:fontes`).
    function chaveVisto(tour, pagina) {
        return pagina === tour.passos[0].pagina ? tour.chave : tour.chave + ':' + pagina;
    }

    function primeiroPassoDa(tour, pagina) {
        for (var i = 0; i < tour.passos.length; i++) if (tour.passos[i].pagina === pagina) return i;
        return -1;
    }

    // ------------------------------------------------------------------ interface

    function montarUi() {
        if (ui && document.body.contains(ui.raiz)) return ui;
        var raiz = document.createElement('div');
        raiz.className = 'tg';
        raiz.innerHTML =
            '<div class="tg-bloqueio"></div>' +
            '<div class="tg-foco" aria-hidden="true"></div>' +
            '<div class="tg-balao" role="dialog" aria-live="polite" aria-labelledby="tg-titulo">' +
                '<div class="tg-topo"><span class="tg-progresso"></span>' +
                '<button type="button" class="tg-sair" aria-label="Sair do tour" title="Sair do tour">&times;</button></div>' +
                '<h2 class="tg-titulo" id="tg-titulo"></h2>' +
                '<p class="tg-texto"></p>' +
                '<p class="tg-dica" hidden></p>' +
                '<div class="tg-acoes"></div>' +
            '</div>';
        document.body.appendChild(raiz);
        ui = {
            raiz: raiz,
            bloqueio: raiz.querySelector('.tg-bloqueio'),
            foco: raiz.querySelector('.tg-foco'),
            balao: raiz.querySelector('.tg-balao'),
            progresso: raiz.querySelector('.tg-progresso'),
            titulo: raiz.querySelector('.tg-titulo'),
            texto: raiz.querySelector('.tg-texto'),
            dica: raiz.querySelector('.tg-dica'),
            acoes: raiz.querySelector('.tg-acoes')
        };
        raiz.querySelector('.tg-sair').addEventListener('click', function () { encerrar(true); });
        return ui;
    }

    function botao(rotulo, classe, acao) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'tg-btn ' + (classe || '');
        b.textContent = rotulo;
        b.addEventListener('click', acao);
        return b;
    }

    function posicionar() {
        if (!atual || !ui) return;
        var passo = atual.tour.passos[atual.indice];
        var alvo = passo.alvo ? passo.alvo(atual.ctx) : null;
        var vw = window.innerWidth, vh = window.innerHeight;
        var celular = vw < 640;

        if (!alvo || !visivel(alvo)) {
            ui.foco.hidden = true;
            ui.raiz.classList.add('tg--centro');
        } else {
            ui.raiz.classList.remove('tg--centro');
            ui.foco.hidden = false;
            var r = alvo.getBoundingClientRect(), pad = 6;
            var top = Math.max(r.top - pad, 4), left = Math.max(r.left - pad, 4);
            var bottom = Math.min(r.bottom + pad, vh - 4), right = Math.min(r.right + pad, vw - 4);
            ui.foco.style.top = top + 'px';
            ui.foco.style.left = left + 'px';
            ui.foco.style.width = Math.max(right - left, 0) + 'px';
            ui.foco.style.height = Math.max(bottom - top, 0) + 'px';
        }

        var b = ui.balao;
        // Celular: balão de largura cheia, no pé OU no alto — do lado oposto ao alvo. Fixo no pé
        // ele cobria justamente onde se toca (lista de sugestões, carteira, barra "Escolher
        // fontes", que é grudada no rodapé). Decide pelo espaço livre, reavaliado a cada tique.
        if (celular) {
            var noAlto = false, topo = topoCelular();
            ui.raiz.style.setProperty('--tg-topo', (topo + 8) + 'px');
            if (!ui.foco.hidden) {
                var fc = ui.foco.getBoundingClientRect(), altura = b.offsetHeight + 16;
                var livreAbaixo = vh - fc.bottom, livreAcima = fc.top - topo;
                noAlto = livreAbaixo < altura && livreAcima > livreAbaixo;
            }
            b.classList.toggle('tg-balao--base', !noAlto);
            b.classList.toggle('tg-balao--topo', noAlto);
            b.style.top = b.style.left = '';
            return;
        }
        b.classList.remove('tg-balao--base', 'tg-balao--topo');
        if (ui.foco.hidden) {
            b.style.top = b.style.left = '';
            return;
        }
        var fr = ui.foco.getBoundingClientRect();
        var bw = b.offsetWidth, bh = b.offsetHeight, gap = 12;
        var y;
        if (fr.bottom + gap + bh <= vh - 8) y = fr.bottom + gap;
        else if (fr.top - gap - bh >= 8) y = fr.top - gap - bh;
        else y = vh - bh - 16; // alvo maior que a tela: balão no pé, por cima
        var x = Math.min(Math.max(fr.left, 12), vw - bw - 12);
        b.style.top = y + 'px';
        b.style.left = x + 'px';
    }

    function agendarPosicao() { if (atual) window.requestAnimationFrame(posicionar); }

    // ------------------------------------------------------------------ ciclo de vida

    function mostrar(indice) {
        var tour = atual.tour;
        if (indice >= tour.passos.length) { concluir(); return; }
        atual.indice = indice;
        gravar(CHAVE_ESTADO, { chave: tour.chave, passo: indice });

        var passo = tour.passos[indice];
        marcarVisto(chaveVisto(tour, passo.pagina));
        if (passo.aoEntrar) passo.aoEntrar(atual.ctx);
        montarUi();
        ui.raiz.hidden = false;
        clearInterval(atual.timer);

        var fazer = passo.tipo === 'fazer';
        ui.raiz.classList.toggle('tg--fazer', fazer);
        var daTela = tour.passos.filter(function (p) { return p.pagina === passo.pagina; });
        ui.progresso.textContent = (tour.rotulos && tour.rotulos[passo.pagina] ? tour.rotulos[passo.pagina] + ' · ' : '')
            + 'passo ' + (daTela.indexOf(passo) + 1) + ' de ' + daTela.length;
        ui.titulo.textContent = passo.titulo;
        ui.texto.textContent = typeof passo.texto === 'function' ? passo.texto(atual.ctx) : passo.texto;
        ui.dica.hidden = !fazer;
        ui.dica.textContent = fazer ? 'Faça na tela, o tour segue sozinho.' : '';

        ui.acoes.innerHTML = '';
        if (passo.inicio) {
            ui.acoes.appendChild(botao('Agora não', 'tg-btn--sec', function () { encerrar(true); }));
            ui.acoes.appendChild(botao('Começar', 'tg-btn--pri', function () { mostrar(indice + 1); }));
        } else if (fazer) {
            // `semPular`: o passo É a navegação para a outra tela — pular cairia num passo de lá.
            if (!passo.semPular) ui.acoes.appendChild(botao('Próximo passo', 'tg-btn--sec', function () { mostrar(indice + 1); }));
        } else {
            var anterior = indice - 1;
            if (anterior >= 0 && tour.passos[anterior].pagina === passo.pagina && tour.passos[anterior].tipo === 'ver' && !tour.passos[anterior].inicio) {
                ui.acoes.appendChild(botao('Anterior', 'tg-btn--sec', function () { mostrar(anterior); }));
            }
            var ultimo = indice === tour.passos.length - 1;
            ui.acoes.appendChild(botao(ultimo ? 'Concluir' : 'Próximo', 'tg-btn--pri', function () { mostrar(indice + 1); }));
        }

        var alvo = passo.alvo ? passo.alvo(atual.ctx) : null;
        if (alvo && visivel(alvo)) {
            var r = alvo.getBoundingClientRect();
            if (window.innerWidth < 640) {
                // Celular: alvo logo abaixo da topbar, sobrando a metade de baixo para o balão e
                // para o que o alvo abre (lista de sugestões). Grudado (barra do rodapé) não rola.
                var pos = getComputedStyle(alvo).position, folga = topoCelular() + 12;
                if (pos !== 'fixed' && pos !== 'sticky' && Math.abs(r.top - folga) > 8) {
                    window.scrollBy({ top: r.top - folga, behavior: 'smooth' });
                }
            } else if (r.top < 70 || r.bottom > window.innerHeight - 20) {
                alvo.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }
        posicionar();
        setTimeout(posicionar, 350); // depois do scroll suave

        if (fazer) {
            if (passo.foco) { var f = q(passo.foco); if (f) try { f.focus({ preventScroll: true }); } catch (e) {} }
            atual.timer = setInterval(function () {
                if (!atual || atual.indice !== indice) return;
                ui.texto.textContent = typeof passo.texto === 'function' ? passo.texto(atual.ctx) : passo.texto;
                posicionar();
                if (passo.feito && passo.feito(atual.ctx)) { clearInterval(atual.timer); mostrar(indice + 1); }
            }, 300);
        } else {
            var pri = ui.acoes.querySelector('.tg-btn--pri');
            if (pri) try { pri.focus({ preventScroll: true }); } catch (e) {}
        }
    }

    function iniciar(chave, indice) {
        var tour = tours[chave];
        if (!tour) return;
        encerrar(false);
        atual = { tour: tour, indice: 0, ctx: {}, timer: null };
        mostrar(indice || 0);
    }

    function encerrar(avisar) {
        if (atual) clearInterval(atual.timer);
        var estava = !!atual;
        atual = null;
        gravar(CHAVE_ESTADO, null);
        if (ui && ui.raiz.parentNode) ui.raiz.parentNode.removeChild(ui.raiz);
        ui = null;
        if (avisar && estava) toast('Quando quiser rever, o tour fica no botão ? no topo da tela.');
    }

    function concluir() {
        encerrar(false);
        toast('Pronto! Para rever o tour, use o botão ? no topo da tela.');
    }

    // Chegou numa tela (full load ou SPA): retoma, pula para a etapa desta tela, ou abre na 1ª visita.
    function aoChegar() {
        atualizarBotaoTopbar();
        var aqui = paginaAtual();
        var salvo = ler(CHAVE_ESTADO);

        if (salvo && tours[salvo.chave]) {
            var tour = tours[salvo.chave];
            var pagina = tour.pagina(window.location);
            if (!pagina) { encerrar(false); return; }
            var indice = salvo.passo;
            var passo = tour.passos[indice];
            // A navegação era o próprio passo (ex.: "Escolher fontes"), ou o usuário pulou para a
            // outra tela no meio: segue do primeiro passo desta tela.
            if (!passo || passo.pagina !== pagina) indice = primeiroPassoDa(tour, pagina);
            if (indice < 0) { encerrar(false); return; }
            if (!atual || atual.tour !== tour) atual = { tour: tour, indice: indice, ctx: {}, timer: null };
            clearInterval(atual.timer);
            if (ui) ui.raiz.hidden = true; // não deixa o balão da tela anterior sobre a nova
            esperarTela(tour, pagina, function () { mostrar(indice); });
            return;
        }

        if (atual) encerrar(false);
        if (aqui && vistos().indexOf(chaveVisto(tours[aqui.chave], aqui.pagina)) === -1) {
            var t = tours[aqui.chave];
            var inicio = primeiroPassoDa(t, aqui.pagina);
            if (inicio >= 0) esperarTela(t, aqui.pagina, function () { if (!atual) iniciar(aqui.chave, inicio); });
        }
    }

    // A view chega por AJAX e o script dela monta a tela depois: espera o marco da página.
    function esperarTela(tour, pagina, cb) {
        var marco = tour.marcos && tour.marcos[pagina];
        var tentativas = 0;
        (function checar() {
            if (tour.pagina(window.location) !== pagina) return;
            if (!marco || q(marco)) {
                setTimeout(function () { if (tour.pagina(window.location) === pagina) cb(); }, 400);
                return;
            }
            if (++tentativas > 40) return;
            setTimeout(checar, 150);
        })();
    }

    // ------------------------------------------------------------------ botão ? da topbar

    function atualizarBotaoTopbar() {
        var temTour = !!paginaAtual();
        document.querySelectorAll('[data-topbar-tour]').forEach(function (b) {
            if (!b.dataset.tituloOriginal) b.dataset.tituloOriginal = b.getAttribute('title') || '';
            b.classList.toggle('topbar__icone--em-breve', !temTour);
            var selo = b.querySelector('.topbar__selo-em-breve');
            if (selo) selo.hidden = temTour;
            if (temTour) {
                b.removeAttribute('aria-disabled');
                b.setAttribute('title', 'Tour guiado desta tela');
                b.setAttribute('aria-label', 'Tour guiado desta tela');
            } else {
                b.setAttribute('aria-disabled', 'true');
                b.setAttribute('title', b.dataset.tituloOriginal);
                b.setAttribute('aria-label', b.dataset.tituloOriginal);
            }
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-topbar-tour]');
        if (!b) return;
        var aqui = paginaAtual();
        if (!aqui) return; // sem tour nesta tela: o topbar.js mostra o "em breve"
        e.preventDefault();
        e.stopImmediatePropagation();
        iniciar(aqui.chave, Math.max(primeiroPassoDa(tours[aqui.chave], aqui.pagina), 0));
    }, true);

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && atual) encerrar(true); });
    window.addEventListener('resize', agendarPosicao);
    window.addEventListener('scroll', agendarPosicao, true);
    document.addEventListener('spa:navegou', function () { setTimeout(aoChegar, 50); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', aoChegar);
    else setTimeout(aoChegar, 0);

    window.TourGuiado = {
        registrar: function (def) { tours[def.chave] = def; },
        iniciar: iniciar,
        encerrar: function () { encerrar(false); }
    };

    // ================================================================== tours

    // Consulta pelo alvo: Alvos → Fontes. Apresenta entradas alternativas e Colar lista,
    // mas pratica o caminho principal pela carteira existente: digitar e escolher.
    // Nenhum passo `fazer` cria cadastro ou cobra. docs/produtos/consulta-cnpj/fluxo-por-alvo.md
    function relCount() { return document.querySelectorAll('#ca-rel-lista > li').length; }
    function fontesMarcadas() { return document.querySelectorAll('input[name="fontes[]"]:checked').length; }
    function limiteRelacao() {
        var tela = q('#consulta-alvos'), n = tela ? parseInt(tela.dataset.limiteRelacao, 10) : 0;
        return n > 0 ? n : 50;
    }

    window.TourGuiado.registrar({
        chave: 'consulta-alvos',
        pagina: function (loc) {
            if (loc.pathname === '/consultas') return 'alvos';
            if (loc.pathname !== '/app/consultas') return null;
            if (new URLSearchParams(loc.search).get('fluxo') === 'alvos') return 'fontes';
            // Sem `fluxo=alvos` a rota desenha a etapa de alvos (26/11/2026), ou a tela antiga sem o gate.
            return document.getElementById('consulta-alvos') ? 'alvos' : null;
        },
        marcos: { alvos: '#ca-campo', fontes: '.cfa-contexto' },
        rotulos: { alvos: 'Alvos', fontes: 'Fontes' },
        passos: [
            {
                pagina: 'alvos', tipo: 'ver', inicio: true,
                titulo: 'Monte sua consulta',
                texto: 'Escolha quem será consultado e depois as fontes. Vamos conhecer a busca, a carteira e a revisão do valor. Você pode fechar pelo X ou pela tecla Esc e rever pelo ? no topo.'
            },
            {
                pagina: 'alvos', tipo: 'ver',
                alvo: function () { return primeiroVisivel('.ca-modos', '.ca-entradas'); },
                titulo: 'Pessoa ou empresa é o caminho principal',
                texto: 'Use Buscar ou adicionar para escolher uma pessoa ou empresa. Colar lista recebe vários documentos. Imóvel, CPF pelo nome, telefone e veículo têm formulários próprios em Outras formas de consultar.'
            },
            {
                pagina: 'alvos', tipo: 'fazer', foco: '#ca-campo',
                aoEntrar: function (ctx) { ctx.relInicial = relCount(); },
                alvo: function () { return primeiroVisivel(q('#ca-campo') && q('#ca-campo').closest('.ca-campo'), '.ca-modos'); },
                titulo: 'Busque quem você quer consultar',
                texto: 'Em Buscar ou adicionar, digite o nome ou parte do CPF/CNPJ de alguém já cadastrado. Se sua carteira estiver vazia, use Próximo passo para conhecer o restante.',
                feito: function (ctx) {
                    var sug = q('#ca-sug'), previa = q('#ca-previa');
                    return visivel(sug) || (previa && previa.textContent.trim() !== '') || relCount() > ctx.relInicial;
                }
            },
            {
                pagina: 'alvos', tipo: 'fazer',
                alvo: function () { return primeiroVisivel('#ca-sug .ca-sug-item', '#ca-campo', '.ca-modos'); },
                titulo: 'Adicione aos selecionados',
                texto: 'Nos resultados da carteira, clique em um nome ou use as setas e Enter. Ele entra em Selecionados. Para alguém novo, o cadastro pede como guardar; esse cadastro fica fora do tutorial.',
                feito: function (ctx) { return relCount() > (ctx.relInicial || 0); }
            },
            {
                pagina: 'alvos', tipo: 'ver',
                // Celular sem ninguém escolhido: a lista e a barra do rodapé ainda não existem, e o
                // contador sob o campo é o que está na tela.
                alvo: function () { return primeiroVisivel('#ca-mob-ver', '#ca-limite', '#ca-relacao'); },
                titulo: 'Seus selecionados',
                texto: function () {
                    var lim = limiteRelacao();
                    return relCount() === 0
                        ? 'Quem você escolher entra em Selecionados. A barra aparece após a primeira escolha: use Ver selecionados para revisar a lista. O limite é de ' + lim + ' por consulta.'
                        : 'A barra mostra a quantidade escolhida. Use Ver selecionados para revisar e o X para remover alguém. Repita a busca para adicionar mais, até ' + lim + ' por consulta.';
                }
            },
            {
                pagina: 'alvos', tipo: 'ver',
                alvo: function () { return primeiroVisivel('#ca-seg', '.ca-cart-bar'); },
                titulo: 'Ou marque direto da carteira',
                texto: 'A carteira fica abaixo da busca, em cartões. Alterne entre Clientes, Participantes e Grupos, filtre e marque quem deseja. Pedem atenção reúne os alertas disponíveis para sua conta.'
            },
            {
                pagina: 'alvos', tipo: 'fazer', semPular: true,
                alvo: function () { return primeiroVisivel('#ca-mob-continuar', '#ca-continuar'); },
                titulo: 'Agora escolha o que consultar',
                texto: function () {
                    return relCount() === 0
                        ? 'Adicione ao menos um alvo (pela busca ou pela carteira) e depois clique em Escolher fontes.'
                        : 'Clique em Escolher fontes. Nada é cobrado nesta etapa.';
                },
                feito: function () { return false; } // avança quando a tela de fontes abre
            },
            {
                pagina: 'fontes', tipo: 'ver',
                alvo: function () { return primeiroVisivel('#cfa-alvos-detalhes summary', '.cfa-contexto'); },
                titulo: 'Seus alvos vieram junto',
                texto: 'Ao lado de Escolha as fontes, clique no nome ou na quantidade para ver os documentos. Use Editar para mudar os alvos e depois retornar às fontes.'
            },
            {
                pagina: 'fontes', tipo: 'ver',
                alvo: function () { return primeiroVisivel('#modo-selecao', '#catalogo-categorias', '#consulta-filtro-busca'); },
                titulo: 'Explore o catálogo por categorias',
                texto: 'Em Todas as fontes, explore as categorias ou busque o serviço pelo nome. Kits prontos agrupam fontes; Meus planos reúne suas seleções salvas. Trocar de aba mantém as escolhas.'
            },
            {
                pagina: 'fontes', tipo: 'fazer',
                aoEntrar: function (ctx) { ctx.fontesInicial = fontesMarcadas(); },
                alvo: function () {
                    var busca = q('#consulta-filtro-busca');
                    return primeiroVisivel(busca, '#modo-selecao', '.modo-aba');
                },
                titulo: 'Marque o que quer consultar',
                texto: 'Em Todas as fontes, busque CND, protesto ou processos e marque um cartão disponível. Confira descrição, documentos aceitos e preço. Selecionar uma fonte não cobra nada.',
                feito: function (ctx) { return fontesMarcadas() > (ctx.fontesInicial || 0); }
            },
            {
                pagina: 'fontes', tipo: 'ver',
                alvo: function () { return primeiroVisivel('#etapas-barra-info', '#cfa-ver-selecao', '#cfa-vazio'); },
                titulo: 'Preço na hora',
                texto: 'A barra aparece quando há fontes selecionadas e recalcula o total. Use Selecionados para revisar as fontes e editar seus parâmetros, e Detalhes do valor para conferir a cobrança. Você também pode salvar a seleção em Meus planos.'
            },
            {
                pagina: 'fontes', tipo: 'ver',
                alvo: function () { return primeiroVisivel('#fontes-executar', '#cfa-vazio'); },
                titulo: 'Confirme e consulte',
                texto: 'Se faltar informação, Preencher dados abre os campos necessários. Confira o total antes de usar Consultar agora: esse clique confirma a execução e pode gerar cobrança. O tutorial termina sem executar a consulta.'
            }
        ]
    });
})();
