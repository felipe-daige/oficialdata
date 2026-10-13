/**
 * Trilha do passo 4 de /app/relatorios: mapa do Brasil + origens por etapa + achados + agora.
 * Spec: docs/produtos/relatorios/trilha-processamento.md
 *
 * Só pinta o que o servidor mandou em `pedido.trilha` (App\Services\Relatorios\TrilhaRelatorio).
 * Repinta por diferença: a origem que não mudou não é recriada, então o giro do indicador, a etapa
 * aberta, o filtro de UF e a aba escolhida sobrevivem ao polling de 4 s.
 *
 * O resumo é o cartão de espera único (`ProgressoCard`, modo denso, carregado pelo layout), sem
 * estimativa de tempo: a barra fica indeterminada porque o total cresce quando Processos abre.
 */
(function () {
    'use strict';

    var SITUACAO = { positiva: 'voltou positiva', indeterminada: 'ficou indeterminada', nao_respondeu: 'não respondeu', nao_consultada: 'não foi consultada' };
    var ESTADO_UF = { consultando: 'consultando', ok: 'sem apontamento', atencao: 'com apontamento', problema: 'origem com falha', aguardando: 'aguardando' };
    var ESTADO_ETAPA = { feita: 'Concluída', atual: 'Em andamento', pendente: 'Aguardando' };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function hora(iso) {
        if (!iso) return '';
        var d = new Date(iso);
        return isNaN(d.getTime()) ? '' : d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    }

    function minutos(de, ate) {
        var a = new Date(de), b = ate ? new Date(ate) : new Date();
        if (isNaN(a.getTime()) || isNaN(b.getTime())) return null;
        return Math.max(0, Math.round((b - a) / 60000));
    }

    function rotuloOrigem(o, aberto) {
        if (o.passou_do_prazo) {
            return aberto ? 'Passou do prazo da etapa; entra no relatório se terminar antes da montagem' : 'Não entrou no relatório';
        }
        // "Com apontamento" é a régua do PDF, decidida no servidor (`apontamento`): base privada,
        // identificação e crédito respondem "positiva" sem ser apontamento.
        if (o.apontamento) return o.rotulo + (o.situacao === 'indeterminada' ? ' · indeterminada' : ' · com apontamento');
        if (o.estado === 'recebida' && o.situacao === 'negativa') return o.rotulo + ' · nada consta';
        return o.rotulo;
    }

    function fraseMotivo(m, nomes) {
        function sit(i) { return SITUACAO[(m.situacoes || [])[i]] || 'não saiu negativa'; }
        switch (m.tipo) {
            case 'certidao':
                return m.uf + ': processos consultados porque ' + (m.fontes || []).map(function (f, i) {
                    return (nomes[f] || f) + ' ' + sit(i);
                }).join('; ') + '.';
            case 'sem_certidao': return m.uf + ': sem certidão do tribunal neste relatório; a pesquisa de processos é a evidência.';
            case 'federal': return 'Processos nos TRFs consultados porque a certidão do CJF ' + sit(0) + '.';
            case 'protestos': return 'Datas dos protestos buscadas porque o resumo de protestos voltou positivo.';
            case 'sempre': return m.uf + ': processos consultados, como em toda UF do pedido.';
            default: return '';
        }
    }

    function criar(raiz) {
        var estado = { filtro: null, aba: null, etapaAtual: null, fechouNoFim: false };
        var nos = {};
        var origensPorEtapa = {};
        var card = null;
        var montado = false;

        function botaoAba(alvo, rotulo) {
            return '<button type="button" class="rel-trilha__aba" data-aba-alvo="' + alvo + '" aria-pressed="false">' + rotulo + '</button>';
        }

        function montar() {
            raiz.setAttribute('aria-live', 'off');
            raiz.innerHTML =
                '<div class="rel-trilha__barra">' +
                    '<p class="rel-trilha__barra-info" data-trilha-info></p>' +
                    '<div class="rel-trilha__abas" role="group" aria-label="O que ver">' +
                        botaoAba('trilha', 'Trilha') + botaoAba('achados', 'Achados') + botaoAba('agora', 'Agora') +
                    '</div>' +
                '</div>' +
                '<div class="rel-trilha__corpo">' +
                    '<div class="rel-trilha__principal">' +
                        '<div class="rel-trilha__topo"><div class="rel-trilha__mapa-caixa" data-trilha-mapa></div><div data-trilha-card></div></div>' +
                        '<div class="rel-trilha__chips" role="group" aria-label="Filtrar por estado" data-trilha-chips></div>' +
                        '<ol class="rel-trilha__etapas" data-trilha-etapas></ol>' +
                    '</div>' +
                    '<div class="rel-trilha__lado">' +
                        '<section class="rel-trilha__painel" data-painel="achados" aria-label="Achados"><h3>Achados até agora</h3><ul data-trilha-achados></ul></section>' +
                        '<section class="rel-trilha__painel" data-painel="agora" aria-label="Últimas respostas"><h3>Últimas respostas</h3><ul data-trilha-agora></ul></section>' +
                    '</div>' +
                '</div>' +
                '<p class="rel-trilha__anuncio" aria-live="polite" data-trilha-anuncio></p>';
            ['info', 'mapa', 'card', 'chips', 'etapas', 'achados', 'agora', 'anuncio'].forEach(function (k) {
                nos[k] = raiz.querySelector('[data-trilha-' + k + ']');
            });

            // Contornos IBGE do passo 3, clonados sem a semântica de seleção de lá.
            var base = document.querySelector('svg.rel-mapa');
            if (base) {
                var svg = base.cloneNode(true);
                svg.removeAttribute('id');
                svg.setAttribute('class', 'rel-trilha__mapa');
                svg.setAttribute('role', 'group');
                svg.setAttribute('aria-label', 'Andamento por estado');
                Array.prototype.forEach.call(svg.querySelectorAll('[data-mapa-uf]'), function (g) {
                    g.setAttribute('class', 'rel-trilha__uf-g');
                    g.removeAttribute('role');
                    g.removeAttribute('aria-checked');
                    g.setAttribute('tabindex', '-1');
                    Array.prototype.forEach.call(g.querySelectorAll('path'), function (p) { p.setAttribute('class', 'rel-trilha__contorno'); });
                });
                // A sigla é desenhada por cima do polígono e captura o toque: vira alvo do filtro nas
                // UFs do pedido. O clone também traz o estado de seleção do passo 3, que sai aqui.
                Array.prototype.forEach.call(svg.querySelectorAll('[data-mapa-rotulo]'), function (r) {
                    r.setAttribute('class', 'rel-mapa__rotulo rel-trilha__rotulo');
                });
                nos.mapa.appendChild(svg);
                nos.svg = svg;
            }

            card = window.ProgressoCard ? window.ProgressoCard.montar(nos.card, { denso: true, prefixo: 'rel-trilha-card' }) : null;
            raiz.addEventListener('click', aoClicar);
            raiz.addEventListener('keydown', aoTeclar);
            montado = true;
        }

        function aplicarAba() {
            raiz.setAttribute('data-aba', estado.aba);
            Array.prototype.forEach.call(raiz.querySelectorAll('[data-aba-alvo]'), function (b) {
                b.setAttribute('aria-pressed', String(b.getAttribute('data-aba-alvo') === estado.aba));
            });
        }

        function alternarFiltro(uf) {
            estado.filtro = estado.filtro === uf ? null : uf;
            aplicarFiltro();
        }

        function aplicarFiltro() {
            Array.prototype.forEach.call(raiz.querySelectorAll('[data-filtro]'), function (el) {
                el.setAttribute('aria-pressed', String(el.getAttribute('data-filtro') === estado.filtro));
            });
            Array.prototype.forEach.call(raiz.querySelectorAll('.rel-trilha__origem'), function (li) {
                li.hidden = estado.filtro !== null && (estado.filtro === 'BR' ? li.getAttribute('data-nacional') !== '1' : li.getAttribute('data-uf') !== estado.filtro);
            });
        }

        function aoClicar(ev) {
            var aba = ev.target.closest('[data-aba-alvo]');
            if (aba) {
                estado.aba = aba.getAttribute('data-aba-alvo');
                aplicarAba();
                return;
            }
            var filtro = ev.target.closest('[data-filtro]');
            if (filtro && raiz.contains(filtro)) alternarFiltro(filtro.getAttribute('data-filtro'));
        }

        function aoTeclar(ev) {
            if (ev.key !== 'Enter' && ev.key !== ' ') return;
            var g = ev.target.closest('g[data-filtro]');
            if (!g) return;
            ev.preventDefault();
            alternarFiltro(g.getAttribute('data-filtro'));
        }

        function chip(filtro, rotulo, a) {
            return '<button type="button" class="rel-trilha__chip" data-filtro="' + esc(filtro) + '" data-estado="' + esc(a.estado) + '" aria-pressed="false"' +
                ' aria-label="' + esc(rotulo + ': ' + a.respondidas + ' de ' + a.total + ', ' + ESTADO_UF[a.estado]) + '">' +
                '<span class="rel-trilha__ponto" aria-hidden="true"></span>' + esc(rotulo) + ' · ' + a.respondidas + '/' + a.total + '</button>';
        }

        function pintarMapaEChips(trilha) {
            var ufs = trilha.ufs && !Array.isArray(trilha.ufs) ? trilha.ufs : {};
            if (nos.svg) {
                Array.prototype.forEach.call(nos.svg.querySelectorAll('[data-mapa-rotulo]'), function (r) {
                    var uf = r.getAttribute('data-mapa-rotulo');
                    if (ufs[uf]) r.setAttribute('data-filtro', uf); else r.removeAttribute('data-filtro');
                });
                Array.prototype.forEach.call(nos.svg.querySelectorAll('[data-mapa-uf]'), function (g) {
                    var uf = g.getAttribute('data-mapa-uf'), a = ufs[uf];
                    var titulo = g.querySelector('title');
                    if (titulo) titulo.textContent = a ? uf + ': ' + a.respondidas + ' de ' + a.total + ', ' + ESTADO_UF[a.estado] : uf;
                    if (a) {
                        g.setAttribute('data-estado', a.estado);
                        g.setAttribute('data-filtro', uf);
                        g.setAttribute('tabindex', '0');
                        g.setAttribute('role', 'button');
                        g.setAttribute('aria-label', uf + ': ' + a.respondidas + ' de ' + a.total + ', ' + ESTADO_UF[a.estado]);
                    } else {
                        ['data-estado', 'data-filtro', 'role', 'aria-label', 'aria-pressed'].forEach(function (at) { g.removeAttribute(at); });
                        g.setAttribute('tabindex', '-1');
                    }
                });
            }
            var html = Object.keys(ufs).sort().map(function (uf) { return chip(uf, uf, ufs[uf]); }).join('') +
                (trilha.nacional && trilha.nacional.total ? chip('BR', 'Nacional', trilha.nacional) : '');
            if (nos.chips.getAttribute('data-html') !== html) {
                nos.chips.innerHTML = html;
                nos.chips.setAttribute('data-html', html);
            }
        }

        function motivoDe(e, ativas, nomes) {
            if (!Array.isArray(e.motivo)) return '';
            // Motivo vazio diz só que nada abriu. Não afirma "certidões negativas": uma positiva pode
            // não ter abrido nada porque a UF não tem pesquisa de processos ou a fonte está fora do ar.
            if (e.motivo.length === 0) return e.estado === 'feita' ? 'Nenhuma pesquisa de processos foi aberta.' : '';
            var frases = e.motivo.map(function (m) { return fraseMotivo(m, nomes); }).filter(Boolean).join(' ');
            return (ativas ? '+' + ativas + ' origens. ' : '') + frases;
        }

        function pintarOrigens(ul, chaveEtapa, lista, pedido) {
            var nosOrigem = origensPorEtapa[chaveEtapa] = origensPorEtapa[chaveEtapa] || {};
            var vistos = {};
            lista.forEach(function (o, i) {
                var id = o.lote + ':' + o.chave;
                vistos[id] = true;
                var assinatura = [o.estado, o.situacao, o.apontamento, o.em, o.passou_do_prazo, o.uf, o.nome, pedido.aberto].join('|');
                var li = nosOrigem[id];
                if (!li) {
                    li = document.createElement('li');
                    li.className = 'rel-trilha__origem';
                    li.setAttribute('data-origem', id);
                    nosOrigem[id] = li;
                }
                if (li.getAttribute('data-assinatura') !== assinatura) {
                    li.setAttribute('data-assinatura', assinatura);
                    li.setAttribute('data-estado', o.estado);
                    li.setAttribute('data-situacao', o.situacao || '');
                    li.setAttribute('data-apontamento', o.apontamento ? '1' : '');
                    li.setAttribute('data-uf', o.uf || '');
                    li.setAttribute('data-nacional', o.nacional ? '1' : '');
                    li.innerHTML = '<span class="rel-trilha__marca" aria-hidden="true"></span>' +
                        '<span class="rel-trilha__origem-nome">' + esc(o.nome) + (o.uf ? ' <span class="rel-trilha__origem-uf">' + esc(o.uf) + '</span>' : '') + '</span>' +
                        '<time class="rel-trilha__origem-hora"' + (o.em ? ' datetime="' + esc(o.em) + '"' : '') + '>' + esc(hora(o.em)) + '</time>' +
                        '<span class="rel-trilha__origem-rotulo">' + esc(rotuloOrigem(o, pedido.aberto)) + '</span>';
                }
                if (ul.children[i] !== li) ul.insertBefore(li, ul.children[i] || null);
            });
            Object.keys(nosOrigem).forEach(function (id) {
                if (!vistos[id]) { nosOrigem[id].remove(); delete nosOrigem[id]; }
            });
        }

        function pintarEtapas(trilha, pedido) {
            var nomes = {};
            trilha.etapas.forEach(function (e) { e.origens.forEach(function (o) { nomes[o.chave] = o.nome; }); });
            trilha.etapas.forEach(function (e, i) {
                var det = nos.etapas.querySelector('[data-etapa="' + e.chave + '"]');
                if (!det) {
                    var li = document.createElement('li');
                    li.innerHTML = '<details class="rel-trilha__etapa" data-etapa="' + esc(e.chave) + '">' +
                        '<summary><span class="rel-trilha__etapa-nome"></span><span class="rel-trilha__etapa-conta"></span></summary>' +
                        '<p class="rel-trilha__motivo" hidden></p>' +
                        '<p class="rel-trilha__erro" hidden>Não foi possível carregar o andamento desta etapa.</p>' +
                        '<ul class="rel-trilha__origens"></ul></details>';
                    nos.etapas.appendChild(li);
                    det = li.firstChild;
                }
                // Abre sozinha só quando VIRA a atual; depois disso, quem manda é a pessoa.
                if (e.estado === 'atual' && det.getAttribute('data-estado') !== 'atual') det.open = true;
                if (e.estado === 'atual' && estado.etapaAtual !== e.chave) {
                    if (estado.etapaAtual !== null) nos.anuncio.textContent = 'Etapa ' + e.rotulo + ' em andamento.';
                    estado.etapaAtual = e.chave;
                }
                det.setAttribute('data-estado', e.estado);
                var ativas = e.origens.filter(function (o) { return o.estado !== 'nao_aplicada'; });
                var feitas = ativas.filter(function (o) { return o.estado === 'recebida'; }).length;
                det.querySelector('.rel-trilha__etapa-nome').textContent = (i + 1) + '. ' + e.rotulo;
                det.querySelector('.rel-trilha__etapa-conta').textContent = (ativas.length ? feitas + ' de ' + ativas.length + ' · ' : '') + ESTADO_ETAPA[e.estado];
                var frase = motivoDe(e, ativas.length, nomes);
                var motivo = det.querySelector('.rel-trilha__motivo');
                motivo.hidden = !frase;
                motivo.textContent = frase;
                det.querySelector('.rel-trilha__erro').hidden = !e.erro;
                pintarOrigens(det.querySelector('.rel-trilha__origens'), e.chave, e.origens, pedido);
            });
            // Pelo STATUS, não por `pronto`: `pronto` exige o arquivo, e o PDF expirado (retenção) o
            // apaga — o pedido continua terminado.
            if (pedido.status === 'pronto' && !estado.fechouNoFim) {
                Array.prototype.forEach.call(nos.etapas.querySelectorAll('details'), function (d) { d.open = false; });
                estado.fechouNoFim = true;
            }
        }

        function pintarLista(ul, itens, vazio) {
            var html = itens.length ? itens.join('') : '<li class="rel-trilha__vazio">' + esc(vazio) + '</li>';
            if (ul.getAttribute('data-html') !== html) {
                ul.innerHTML = html;
                ul.setAttribute('data-html', html);
            }
        }

        function pintarCard(trilha, pedido) {
            var t = trilha.totais || {};
            var atual = trilha.etapas.filter(function (e) { return e.estado === 'atual'; })[0];
            var min = minutos(trilha.iniciado_em, pedido.aberto ? null : trilha.concluido_em);
            var tempo = trilha.iniciado_em
                ? 'Iniciado às ' + hora(trilha.iniciado_em) + (min !== null ? (pedido.aberto ? ' · há ' : ' · levou ') + min + ' min' : '')
                : '';
            nos.info.textContent = (atual ? atual.rotulo + ' · ' : '') + (t.respondidas || 0) + ' de ' + (t.origens || 0) + ' origens';
            if (!card) return;
            if (pedido.status === 'falhou') {
                card.falhar({ estado: 'Não concluído', linhas: [tempo] });
                return;
            }
            if (pedido.status === 'pronto') {
                var partes = [(t.origens || 0) + ' origens consultadas'];
                if (t.atencao) partes.push(t.atencao + ' com apontamento');
                if (t.problemas) partes.push(t.problemas + (t.problemas > 1 ? ' não concluídas' : ' não concluída'));
                card.concluir({ estado: 'Concluído', frase: partes.join(' · '), detalhe: tempo });
                return;
            }
            card.atualizar({
                estado: atual ? atual.rotulo : 'Na fila',
                contador: { feitos: t.respondidas || 0, total: t.origens || 0, unidade: 'origens' },
                frase: atual ? 'Etapa ' + (trilha.etapas.indexOf(atual) + 1) + ' de ' + trilha.etapas.length : 'Aguardando início',
                detalhe: tempo,
                fracao: null,
            });
        }

        // No celular a barra da trilha prende logo abaixo da topbar móvel do layout (também presa no
        // topo); no desktop essa topbar não aparece e a altura medida é 0.
        function ajustarTopo() {
            var topbar = document.querySelector('.mobile-auth-topbar');
            var altura = topbar ? topbar.getBoundingClientRect().height : 0;
            raiz.style.setProperty('--rel-trilha-topo', Math.round(altura) + 'px');
        }

        function pintar(trilha, pedido) {
            if (!montado) montar();
            ajustarTopo();
            // Desktop começa com Achados na lateral; celular, na Trilha. Decidido na primeira pintura
            // com largura real: o passo 4 ainda pode estar escondido quando a trilha nasce.
            if (estado.aba === null && raiz.clientWidth > 0) {
                estado.aba = raiz.clientWidth > 560 ? 'achados' : 'trilha';
                aplicarAba();
            }
            pintarMapaEChips(trilha);
            pintarEtapas(trilha, pedido);
            pintarLista(nos.achados, (trilha.achados || []).map(function (a) {
                return '<li class="rel-trilha__achado"><strong>' + esc(a.nome) + '</strong>' + (a.uf ? ' · ' + esc(a.uf) : '') + ' — ' + esc(SITUACAO[a.situacao] || a.situacao) + '</li>';
            }), 'Nenhum apontamento até agora.');
            pintarLista(nos.agora, (trilha.agora || []).map(function (a) {
                return '<li><time datetime="' + esc(a.em) + '">' + esc(hora(a.em)) + '</time> ' + esc(a.nome) + (a.uf ? ' · ' + esc(a.uf) : '') + ' — ' + esc(a.rotulo) + '</li>';
            }), 'Nenhuma resposta ainda.');
            pintarCard(trilha, pedido);
            aplicarFiltro();
        }

        function destruir() {
            raiz.removeEventListener('click', aoClicar);
            raiz.removeEventListener('keydown', aoTeclar);
            if (card && card.desligar) card.desligar();
            raiz.innerHTML = '';
            raiz.removeAttribute('data-aba');
            nos = {};
            origensPorEtapa = {};
            card = null;
            montado = false;
        }

        return { pintar: pintar, destruir: destruir };
    }

    window.RelatorioTrilha = { criar: criar };
})();
