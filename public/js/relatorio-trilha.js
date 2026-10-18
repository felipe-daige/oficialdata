/**
 * Trilha do passo 4 de /app/relatorios: mapa do Brasil + origens por etapa + achados + agora.
 * Spec: docs/produtos/relatorios/trilha-processamento.md
 *
 * Só pinta o que o servidor mandou em `pedido.trilha` (App\Services\Relatorios\TrilhaRelatorio).
 * Repinta por diferença: a origem que não mudou não é recriada, então o giro do indicador, a etapa
 * aberta, o filtro de UF e os detalhes abertos sobrevivem ao polling de 4 s.
 *
 * O resumo é o cartão de espera único (`ProgressoCard`, modo denso, carregado pelo layout), sem
 * estimativa de tempo: a barra fica indeterminada porque o total cresce quando Processos abre.
 */
(function () {
    'use strict';

    var SITUACAO = { positiva: 'voltou positiva', indeterminada: 'ficou indeterminada', nao_respondeu: 'não respondeu', nao_consultada: 'não foi consultada' };
    var DESTAQUE = { positiva: 'Com registros ou apontamentos', indeterminada: 'Resultado inconclusivo' };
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
            return aberto ? 'Aguardando retorno da origem para concluir o relatório' : 'Não entrou no relatório';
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
        var estado = { filtro: null, etapaAtual: null, fechouNoFim: false };
        var nos = {};
        var origensPorEtapa = {};
        var card = null;
        var montado = false;

        function montar() {
            raiz.setAttribute('aria-live', 'off');
            raiz.innerHTML =
                '<div class="rel-trilha__corpo">' +
                    '<section class="rel-achados" data-painel="achados"><h3>O que exige atenção <span data-trilha-conta-achados></span></h3>' +
                        '<ul data-trilha-achados></ul></section>' +
                    '<section class="rel-pendencias" hidden data-trilha-pendencias><h3>O que ficou sem confirmação</h3><ul></ul></section>' +
                    '<div class="rel-trilha__topo"><div data-trilha-card></div><div class="rel-trilha__mapa-caixa" data-trilha-mapa></div></div>' +
                    '<div class="rel-trilha__chips" role="group" aria-label="Filtrar fontes por estado" data-trilha-chips></div>' +
                    '<div class="rel-trilha__detalhes">' +
                        '<details class="rel-trilha__painel" data-painel="agora"><summary>Últimas respostas <span data-trilha-conta-agora></span></summary>' +
                            '<p>As respostas mais recentes das fontes, com horário de recebimento.</p><ul data-trilha-agora></ul></details>' +
                    '</div>' +
                    '<h3 class="rel-trilha__titulo">Fontes por etapa</h3>' +
                    '<ol class="rel-trilha__etapas" data-trilha-etapas></ol>' +
                '</div>' +
                '<p class="rel-trilha__anuncio" aria-live="polite" data-trilha-anuncio></p>';
            ['mapa', 'card', 'chips', 'etapas', 'achados', 'agora', 'conta-achados', 'conta-agora', 'anuncio', 'pendencias'].forEach(function (k) {
                nos[k] = raiz.querySelector('[data-trilha-' + k + ']');
            });
            nos.avisoMapa = document.createElement('div');
            nos.avisoMapa.className = 'rel-trilha__aviso-mapa';
            nos.avisoMapa.hidden = true;
            nos.avisoMapa.innerHTML = '<strong></strong><p></p>';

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

            nos.mapa.appendChild(nos.avisoMapa);

            card = window.ProgressoCard ? window.ProgressoCard.montar(nos.card, { denso: true, prefixo: 'rel-trilha-card' }) : null;
            raiz.addEventListener('click', aoClicar);
            raiz.addEventListener('keydown', aoTeclar);
            montado = true;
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
            var ver = ev.target.closest('[data-trilha-ver]');
            if (ver && raiz.contains(ver)) {
                estado.filtro = null;
                aplicarFiltro();
                var origem = Array.prototype.find.call(raiz.querySelectorAll('[data-origem]'), function (el) { return el.getAttribute('data-origem') === ver.getAttribute('data-trilha-ver'); });
                if (origem) {
                    origem.closest('details').open = true;
                    origem.setAttribute('tabindex', '-1');
                    origem.focus({ preventScroll: true });
                    origem.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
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

        function pintarMapaEChips(trilha, pedido) {
            var ufs = trilha.ufs && !Array.isArray(trilha.ufs) ? trilha.ufs : {};
            var semUfs = Object.keys(ufs).length === 0;
            nos.avisoMapa.hidden = !semUfs;
            nos.avisoMapa.querySelector('strong').textContent = pedido.tipo === 'bens'
                ? 'Cartórios não incluídos' : 'Pesquisa sem recorte por estado';
            nos.avisoMapa.querySelector('p').textContent = pedido.tipo === 'bens'
                ? 'Nenhum estado foi selecionado para pesquisa em cartórios. Acompanhe as fontes nacionais abaixo.'
                : 'Este pedido não tem fontes por estado. Acompanhe as fontes nacionais abaixo.';
            if (estado.filtro && estado.filtro !== 'BR' && !ufs[estado.filtro]) estado.filtro = null;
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
            if (!card) return;
            if (pedido.status === 'falhou') {
                card.falhar({ estado: 'Não concluído', linhas: [tempo] });
                card.semMedida();
                return;
            }
            if (pedido.status === 'pronto') {
                var partes = [(t.origens || 0) + ' origens consultadas'];
                if (t.atencao) partes.push(t.atencao + ' com apontamento');
                if (t.problemas) partes.push(t.problemas + (t.problemas > 1 ? ' não concluídas' : ' não concluída'));
                card.concluir({ estado: 'Concluído', frase: partes.join(' · '), detalhe: tempo });
                card.semMedida();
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

        function pintar(trilha, pedido) {
            if (!montado) montar();
            pintarMapaEChips(trilha, pedido);
            pintarEtapas(trilha, pedido);
            var achados = (trilha.achados || []).filter(function (a) { return a.situacao !== 'indeterminada'; });
            nos['conta-achados'].textContent = String(achados.length);
            nos['conta-agora'].textContent = String((trilha.agora || []).length);
            pintarLista(nos.achados, achados.map(function (a) {
                var d = a.detalhe || {};
                return '<li class="rel-achado"><p class="rel-achado__fonte">' + esc(a.nome) + (a.uf ? ' · ' + esc(a.uf) : '') + '</p>' +
                    '<h4>' + esc(d.titulo || DESTAQUE[a.situacao] || SITUACAO[a.situacao] || a.situacao) + '</h4>' +
                    (d.valor ? '<p class="rel-achado__valor">' + esc(d.valor) + '</p>' : '') +
                    (d.mensagem ? '<p>' + esc(d.mensagem) + '</p>' : '') +
                    (d.fatos || []).slice(0, 3).map(function (f) { return '<p>' + esc(f) + '</p>'; }).join('') +
                    (d.origem ? '<p class="rel-achado__origem">' + esc(d.origem) + '</p>' : '') +
                    (a.lote ? '<div class="rel-achado__acoes"><button type="button" class="rel-btn rel-btn--secundario" data-trilha-ver="' + esc(a.lote + ':' + a.chave) + '">Localizar fonte</button>' +
                        '<a class="rel-btn rel-btn--secundario" href="/app/consulta/lote/' + Number(a.lote) + '" data-link>Ver resultado completo</a></div>' : '') + '</li>';
            }), pedido.status === 'pronto' ? 'Nenhum apontamento encontrado nas fontes que responderam. Confira abaixo o que ficou sem confirmação.' : 'Nenhum apontamento encontrado até agora. A pesquisa ainda está em andamento.');
            var pendencias = trilha.pendencias || (trilha.achados || []).filter(function (a) { return a.situacao === 'indeterminada'; });
            nos.pendencias.hidden = !pendencias.length;
            pintarLista(nos.pendencias.querySelector('ul'), pendencias.map(function (a) {
                return '<li><strong>' + esc(a.nome) + '</strong> — ' + esc(a.mensagem || (a.situacao === 'indeterminada' ? 'Resultado inconclusivo' : a.rotulo)) + '</li>';
            }), '');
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
            nos = {};
            origensPorEtapa = {};
            card = null;
            montado = false;
        }

        return { pintar: pintar, destruir: destruir };
    }

    window.RelatorioTrilha = { criar: criar };
})();
