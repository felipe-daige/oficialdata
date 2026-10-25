/**
 * Tela /app/oab — máscara do campo, cadastro/remoção de OAB e o modal "Estados e tribunais".
 * Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
 *
 * O modal é UM só para a tela; o botão de cada OAB carrega os dados dela em `data-*` (estados,
 * sugeridos, processos por UF) e o modal é repintado ao abrir.
 */
(function () {
    /** `sp117177` → `SP 117.177`. UF sempre na frente (é a grafia que o cliente reconhece). */
    function mascararOab(bruto) {
        var texto = String(bruto || '').toUpperCase().replace(/^\s*OAB[\s\/.-]*/, '');
        var compacto = texto.replace(/[\s.\/-]+/g, '');
        var m = compacto.match(/^(?:([A-Z]{0,2})(\d{0,7})([A-Z]?)|(\d{1,7})([A-Z]?)([A-Z]{2}))$/);
        // Não apagar letra desconhecida ou cortar número: o backend deve recusar a entrada
        // inteira, sem transformá-la silenciosamente em outra inscrição válida.
        if (!m) return texto.trim();
        var prefixo = m[4] === undefined;
        var uf = prefixo ? m[1] : m[6];
        var numero = prefixo ? m[2] : m[4];
        var complemento = prefixo ? (m[3] || '') : (m[5] || '');
        var agrupado = numero.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return (uf + (uf.length === 2 && agrupado ? ' ' : '') + agrupado + complemento).trim();
    }

    function $(id) { return document.getElementById(id); }

    function token() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    }

    function enviar(metodo, url, corpo) {
        return fetch(url, {
            method: metodo,
            headers: { 'X-CSRF-TOKEN': token(), 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: corpo ? JSON.stringify(corpo) : undefined,
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
    }

    function recarregar(destino) {
        if (typeof window.navigateTo === 'function') window.navigateTo(destino || '/app/oab');
        else if (window.location) window.location.href = destino || '/app/oab';
    }

    function lerJson(texto, padrao) {
        try { return JSON.parse(texto || ''); } catch (e) { return padrao; }
    }

    /**
     * Cartão de espera de cada OAB que ainda trabalha (`<x-progresso-card>`, padrão único): consulta
     * `/app/oab/{id}/progresso` a cada 3 s e repassa o `cartao` — os números vêm prontos do servidor
     * (`App\Services\Djen\ProgressoOab`). No desfecho conclui e recarrega a lista.
     */
    function acompanharProgresso() {
        var alvos = Array.prototype.slice.call(document.querySelectorAll('[data-oab-progresso]'));
        if (!alvos.length || !window.ProgressoCard) return;

        var timers = [], vivo = true;
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.oabProgresso = function () {
            vivo = false;
            timers.forEach(function (t) { clearTimeout(t); });
        };

        alvos.forEach(function (alvo) {
            var id = alvo.dataset.oabProgresso;
            var card = window.ProgressoCard.ligar('oab-' + id + '-card');
            if (!card) return;
            var falhas = 0;

            function tick() {
                if (!vivo) return;
                return fetch('/app/oab/' + id + '/progresso', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) {
                        if (r.ok === false) { var erro = new Error('HTTP ' + r.status); erro.status = r.status; throw erro; }
                        return r.json();
                    })
                    .then(function (p) {
                        if (!vivo || !p) return;
                        falhas = 0;
                        if (card.mapa) card.atualizar({ centro: { fonte: p.fase === 'historico' ? 'DJEN' : 'Tribunais' } });
                        if (p.parcial) {
                            card.falhar(p.cartao);
                            return;
                        }
                        if (p.concluido) {
                            card.concluir(p.cartao);
                            timers.push(setTimeout(recarregarQuandoLivre, 1500));
                            return;
                        }
                        card.atualizar(p.cartao);
                        timers.push(setTimeout(tick, 3000));
                    })
                    .catch(function (erro) {
                        if (!vivo) return;
                        if ([401, 403, 404, 419].indexOf(erro.status) !== -1 || ++falhas >= 5) {
                            card.falhar({ estado: 'Sem atualização', frase: 'Não foi possível acompanhar a busca agora.',
                                detalhe: [401, 419].indexOf(erro.status) !== -1 ? 'Sua sessão expirou. Entre novamente para retomar.'
                                    : 'Os dados recebidos permanecem salvos. Recarregue a página para retomar o andamento.' });
                            return;
                        }
                        timers.push(setTimeout(tick, 3000));
                    });
            }

            timers.push(setTimeout(tick, 0));
        });

        // Recarregar com o modal de estados aberto jogaria fora a escolha em andamento (numa OAB
        // pequena o histórico acaba em ~30 s — bem no meio dela). Espera o modal fechar.
        function recarregarQuandoLivre() {
            if (!vivo) return;
            var modal = $('modal-estados-oab');
            var remocao = $('modal-remover-oab');
            if ((modal && !modal.classList.contains('hidden')) || (remocao && !remocao.classList.contains('hidden'))) {
                timers.push(setTimeout(recarregarQuandoLivre, 3000));
                return;
            }
            recarregar();
        }
    }

    function plural(n, um, varios) { return n + ' ' + (n === 1 ? um : varios); }

    /** Modal "Parar de acompanhar a OAB": preenchido com os números do botão de cada OAB. */
    function ligarRemocao() {
        var modal = $('modal-remover-oab');
        var confirmar = $('btn-confirmar-remover-oab');
        var manter = $('btn-manter-oab');
        if (!modal || !confirmar) return;
        var alvo = null;
        var pararProcessos = $('remover-oab-parar-processos');
        var manterProcessos = $('remover-oab-manter-processos');
        var opcoesProcessos = $('remover-oab-opcoes-processos');

        function texto(id, valor) { var e = $(id); if (e) e.textContent = valor; }

        Array.prototype.slice.call(document.querySelectorAll('[data-remover-oab]')).forEach(function (botao) {
            botao.addEventListener('click', function () {
                var d = botao.dataset;
                var processos = parseInt(d.processos || '0', 10);
                var publicacoes = parseInt(d.publicacoes || '0', 10);
                var acompanhados = parseInt(d.acompanhados || '0', 10);
                alvo = d.removerOab;
                if (pararProcessos) { pararProcessos.checked = false; pararProcessos.disabled = acompanhados === 0; }
                if (manterProcessos) manterProcessos.checked = true;
                if (opcoesProcessos) opcoesProcessos.hidden = acompanhados === 0;

                texto('remover-oab-rotulo', 'OAB ' + (d.rotulo || ''));
                texto('remover-oab-titular', d.titular || '');
                texto('remover-oab-some', publicacoes
                    ? 'O feed desta OAB sai da tela: ' + plural(publicacoes, 'publicação registrada', 'publicações registradas') + '.'
                    : '');
                texto('remover-oab-fica', processos === 0 ? 'Nenhum processo foi encontrado para esta OAB ainda.'
                    : processos === 1 ? 'O processo encontrado fica no seu acervo, com as publicações já registradas na linha do tempo.'
                        : 'Os ' + processos + ' processos encontrados ficam no seu acervo, com as publicações já registradas na linha do tempo de cada um.');
                var linha = $('remover-oab-acompanhados');
                if (linha) {
                    linha.hidden = acompanhados === 0;
                    linha.textContent = acompanhados === 0 ? ''
                        : acompanhados === 1 ? '1 processo associado está em acompanhamento completo. Escolha abaixo se deseja mantê-lo.'
                            : acompanhados + ' processos associados estão em acompanhamento completo. Escolha abaixo se deseja mantê-los.';
                }
                texto('remover-oab-erro', '');
                confirmar.disabled = false;
                if (typeof window.modalPainel === 'function') window.modalPainel('modal-remover-oab', true);
                if (manter && manter.focus) manter.focus();
            });
        });

        if (manter) manter.addEventListener('click', function () {
            alvo = null;
            if (typeof window.modalPainel === 'function') window.modalPainel('modal-remover-oab', false);
        });

        confirmar.addEventListener('click', function () {
            if (!alvo || confirmar.disabled) return;
            confirmar.disabled = true;
            return enviar('DELETE', '/app/oab/' + alvo, { parar_processos: !!(pararProcessos && !pararProcessos.disabled && pararProcessos.checked) }).then(function (r) {
                if (!r.ok) throw new Error('falha');
                if (typeof window.modalPainel === 'function') window.modalPainel('modal-remover-oab', false);
                recarregar();
            }).catch(function () {
                confirmar.disabled = false;
                texto('remover-oab-erro', 'Não foi possível parar de acompanhar agora. Tente de novo.');
            });
        });
    }

    function ligarConsultaProcesso(raiz) {
        Array.prototype.slice.call((raiz || document).querySelectorAll('[data-verificar-processo-oab]')).forEach(function (botao) {
            // A paginação religa só a lista trocada; a marca impede listener duplo num botão que ficou.
            if (botao.dataset.oabLigado) return;
            botao.dataset.oabLigado = '1';
            botao.addEventListener('click', function () {
                if (botao.disabled) return;
                var feedback = $(botao.dataset.feedback);
                if (!feedback) return;
                botao.disabled = true;
                feedback.textContent = 'Verificando a cobertura do tribunal…';
                function link(texto, url, externo) {
                    var a = document.createElement('a');
                    a.textContent = texto;
                    a.href = url;
                    a.className = 'block font-semibold underline mt-2';
                    if (externo) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
                    else a.setAttribute('data-link', '');
                    feedback.appendChild(a);
                }
                var processo = /^\d+$/.test(botao.dataset.processo || '') ? botao.dataset.processo : null;
                function reais(v) { return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }

                // 1) Cobertura (grátis). 2) Atendido → consulta ÚNICA já (decisão do Felipe, 2026-09-30:
                // "se o tribunal for atendido já faça a consulta") e vai à tela do processo, onde o
                // cartão de espera acompanha até o desfecho. Sem monitoramento recorrente.
                return enviar('POST', '/app/processos/verificar-cobertura', { numero: botao.dataset.numero })
                    .then(function (r) {
                        if (!r.ok || typeof r.j.coberto !== 'boolean') throw new Error('falha');
                        var d = r.j;
                        if (!d.coberto || !processo) {
                            feedback.textContent = d.motivo || 'A consulta a este tribunal não está disponível agora.';
                            feedback.textContent += ' Nada foi cobrado.';
                            if (processo) link('Ver informações do processo', '/app/processos/' + processo, false);
                            if (/^https:\/\//i.test(d.portal_oficial_url || '')) {
                                link('Consultar no portal oficial', d.portal_oficial_url, true);
                            }
                            return;
                        }

                        feedback.textContent = 'Tribunal atendido. Consultando o processo'
                            + (Number.isFinite(d.preco_verificacao) ? ' — uma verificação de ' + reais(d.preco_verificacao) : '') + '…';

                        return enviar('POST', '/app/processos/' + processo + '/consultar').then(function (c) {
                            if (c.ok && c.j && c.j.ok) {
                                recarregar('/app/processos/' + processo);
                                return;
                            }
                            feedback.textContent = (c.j && c.j.erro) || 'Não foi possível consultar agora. Tente novamente.';
                            if (/saldo/i.test(feedback.textContent)) link('Recarregar saldo', '/app/saldo', false);
                        });
                    })
                    .catch(function () { feedback.textContent = 'Não foi possível consultar agora. Tente novamente.'; })
                    .finally(function () { botao.disabled = false; });
            });
        });
    }

    function iniciarTelaOab() {
        acompanharProgresso();
        ligarConsultaProcesso();

        // ── Campo de adicionar, com máscara ──
        var campo = $('oab-nova');
        if (campo) {
            campo.addEventListener('input', function () { campo.value = mascararOab(campo.value); });
        }

        function brlOab(v) {
            return 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',');
        }

        // Oferta da OAB extra ao lado do erro de teto. DOM montado à mão: o texto do servidor
        // nunca vira HTML.
        function ofertaExtra(alvo, extra) {
            var botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'ml-2 px-3 py-1.5 rounded text-sm font-semibold text-white';
            botao.style.backgroundColor = 'var(--ui-action)';
            botao.textContent = 'Adicionar OAB extra · ' + brlOab(extra.preco) + '/mês';
            var nota = document.createElement('span');
            nota.className = 'block text-sm text-gray-600 mt-1';
            nota.textContent = 'Hoje sai ' + brlOab(extra.hoje) + ' (proporcional ao ciclo), debitado do saldo. Renova junto com o plano.';
            botao.addEventListener('click', function () {
                botao.disabled = true;
                enviar('POST', '/app/oab/extra', {}).then(function (r) {
                    if (r.ok && r.j.ok) window.oabAdicionar();
                    else { alvo.textContent = r.j.erro || 'Não foi possível contratar a OAB extra.'; }
                }).catch(function () { alvo.textContent = 'Falha de conexão. Tente de novo.'; });
            });
            alvo.appendChild(botao);
            alvo.appendChild(nota);
        }

        window.oabAdicionar = function () {
            var erro = $('oab-erro');
            if (erro) erro.textContent = '';
            return enviar('POST', '/app/oab', { oab: campo ? campo.value : '' }).then(function (r) {
                // Volta para a tela JÁ com o modal de estados desta OAB aberto: escolher onde buscar a
                // carteira é o passo seguinte do cadastro, não uma ida opcional a outro botão.
                if (r.ok && r.j.ok) recarregar('/app/oab?estados=' + r.j.id);
                else if (erro) {
                    erro.textContent = r.j.erro || 'Não foi possível adicionar.';
                    // No teto do plano pago: oferece a OAB extra ali mesmo (add-on mensal, 2026-10-08).
                    if (r.j.extra && r.j.extra.disponivel) ofertaExtra(erro, r.j.extra);
                }
            }).catch(function () { if (erro) erro.textContent = 'Falha de conexão. Tente de novo.'; });
        };

        ligarRemocao();

        // ── Modal "Estados e tribunais" ──
        var modal = $('modal-estados-oab');
        if (!modal) return;

        var cards = Array.prototype.slice.call(modal.querySelectorAll('[data-uf-card]'));
        var contagens = Array.prototype.slice.call(modal.querySelectorAll('[data-processos-uf]'));
        var salvar = $('btn-salvar-estados-oab');
        var contador = $('contador-estados-oab');
        var titulo = $('titulo-estados-oab');
        var atual = { id: null, sugeridos: [] };

        function marcar(card, on) {
            card.setAttribute('aria-checked', on ? 'true' : 'false');
            card.classList.toggle('oab-uf--marcado', on);
        }

        function selecionados() {
            return cards.filter(function (c) { return c.getAttribute('aria-checked') === 'true'; })
                .map(function (c) { return c.dataset.ufCard; });
        }

        function atualizarContador() {
            var n = selecionados().length;
            if (contador) contador.textContent = n === 0 ? 'Nenhum estado selecionado' : n + (n === 1 ? ' estado selecionado' : ' estados selecionados');
            if (salvar) salvar.disabled = n === 0;
        }

        cards.forEach(function (card) {
            card.addEventListener('click', function () {
                marcar(card, card.getAttribute('aria-checked') !== 'true');
                atualizarContador();
            });
        });

        var aviso = $('aviso-historico-oab');
        var botoes = Array.prototype.slice.call(document.querySelectorAll('[data-estados-oab]'));

        botoes.forEach(function (botao) {
            botao.addEventListener('click', function () { abrirModalDe(botao); });
        });

        function abrirModalDe(botao) {
            var estados = lerJson(botao.dataset.estados, []);
            var porUf = lerJson(botao.dataset.processosPorUf, {});
            var cobertura = lerJson(botao.dataset.coberturaOab, {});
            atual = { id: botao.dataset.estadosOab, sugeridos: lerJson(botao.dataset.sugeridos, []) };

            cards.forEach(function (c) {
                var nivel = cobertura[c.dataset.ufCard] || 'intimacoes';
                c.dataset.nivel = nivel;
                var selo = c.querySelector('[data-cobertura-label]');
                if (selo) {
                    selo.textContent = nivel === 'completa' ? 'carteira pelo tribunal' : (nivel === 'parcial' ? 'carteira parcial' : 'só intimações');
                    var cor = nivel === 'completa' ? 'green' : 'amber';
                    selo.style.backgroundColor = 'var(--ui-tint-' + cor + '-bg)';
                    selo.style.color = 'var(--ui-tint-' + cor + '-text)';
                }
                marcar(c, estados.indexOf(c.dataset.ufCard) !== -1);
                c.classList.toggle('oab-uf--sugerido', atual.sugeridos.indexOf(c.dataset.ufCard) !== -1);
            });
            contagens.forEach(function (c) {
                var n = porUf[c.dataset.processosUf] || 0;
                c.textContent = n ? n + (n === 1 ? ' processo' : ' processos') : '';
            });
            if (titulo) titulo.textContent = 'OAB ' + (botao.dataset.rotulo || '');
            // Histórico ainda carregando = ainda não há sugestão; dizer isso evita o modal parecer vazio.
            if (aviso) aviso.hidden = botao.dataset.historico !== 'carregando';
            atualizarContador();
            if (typeof window.modalPainel === 'function') window.modalPainel('modal-estados-oab', true);
        }

        // `?estados=ID`: acabou de cadastrar (aqui ou pelo "Buscar processos") — abre o modal da OAB nova.
        var pedida = ((window.location && window.location.search) || '').match(/[?&]estados=(\d+)/);
        if (pedida) {
            var alvo = botoes.filter(function (b) { return b.dataset.estadosOab === pedida[1]; })[0];
            if (alvo) abrirModalDe(alvo);
        }

        var sugeridos = $('btn-sugeridos-estados-oab');
        if (sugeridos) sugeridos.addEventListener('click', function () {
            cards.forEach(function (c) { marcar(c, atual.sugeridos.indexOf(c.dataset.ufCard) !== -1); });
            atualizarContador();
        });

        var completos = $('btn-completos-estados-oab');
        if (completos) completos.addEventListener('click', function () {
            cards.forEach(function (c) { if (c.dataset.nivel === 'completa' || c.dataset.nivel === 'parcial') marcar(c, true); });
            atualizarContador();
        });

        var limpar = $('btn-limpar-estados-oab');
        if (limpar) limpar.addEventListener('click', function () {
            cards.forEach(function (c) { marcar(c, false); });
            atualizarContador();
        });

        if (salvar) salvar.addEventListener('click', function () {
            if (!atual.id || salvar.disabled) return;
            salvar.disabled = true;
            return enviar('PATCH', '/app/oab/' + atual.id + '/estados', { estados: selecionados() }).then(function () {
                if (typeof window.modalPainel === 'function') window.modalPainel('modal-estados-oab', false);
                recarregar();
            }).catch(function () { salvar.disabled = false; });
        });
    }

    window.mascararOab = mascararOab;
    window.iniciarTelaOab = iniciarTelaOab;
    // A paginação (inline em oab.blade.php) religa os botões da lista trocada.
    window.oabLigarConsultaProcesso = ligarConsultaProcesso;
    iniciarTelaOab();
})();
