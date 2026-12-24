/**
 * Monitoramento de movimentações processuais — tela /app/processos.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
(function () {
    'use strict';

    var paginaAtiva = null;
    var leituraAbort = null;
    var timersLeitura = new Set();
    function paginaViva() { return !paginaAtiva || paginaAtiva.isConnected !== false; }
    function agendarLeitura(fn, ms) {
        if (!paginaViva()) return;
        var dono = paginaAtiva;
        var id = setTimeout(function () { timersLeitura.delete(id); if (paginaViva() && dono === paginaAtiva) fn(); }, ms);
        timersLeitura.add(id);
        return id;
    }

    function csrf() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function post(url, body, method) {
        return fetch(url, {
            method: method || 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: body ? JSON.stringify(body) : undefined,
            signal: /verificar-cobertura|alvo\/prefill|fontes\/calcular-custo/.test(url) || (url.endsWith('alvo/resolver') && !body?.associacao) ? leituraAbort?.signal : undefined,
        });
    }

    // Navegação pelo SPA quando ele existe. `location.reload()` aqui seria full-page load: perde o
    // scroll, devolve o topo da lista e joga fora o estado da tela — e o usuário acabou de agir.
    function irPara(url) {
        if (typeof window.navigateTo === 'function') {
            window.navigateTo(url);
            return;
        }
        window.location.href = url;
    }

    /**
     * Abre/fecha um dos painéis-modais desta tela.
     *
     * Delega ao `window.modalPainel` do componente canônico (`x-modal-painel`), que trava o scroll
     * do corpo, centraliza sobre a área de conteúdo em vez da janela (a sidebar desloca 256px) e
     * só destrava quando nenhum outro painel continua aberto — a cobertura abre POR DENTRO do
     * modal de busca. O fallback existe para a tela que renderize um modal sem o componente.
     */
    function painel(id, abrir) {
        var elemento = document.getElementById(id);
        if (elemento && abrir) elemento.__processosFoco = document.activeElement;
        if (typeof window.modalPainel === 'function') {
            window.modalPainel(id, abrir);
            if (!abrir && elemento?.__processosFoco?.isConnected) {
                var retorno = elemento.__processosFoco;
                if (retorno.getClientRects && !retorno.getClientRects().length) retorno = document.getElementById('btn-buscar-processos') || document.getElementById('btn-continuar-buscar-processos');
                retorno?.focus();
            }
            return;
        }

        var caixa = document.getElementById(id);

        if (!caixa) return;

        caixa.classList.toggle('hidden', !abrir);
        caixa.classList.toggle('flex', abrir);
    }

    /** Devolve o scroll do corpo, respeitando os painéis que continuam abertos. */
    function devolverScrollDoCorpo() {
        if (typeof window.modalPainelScroll === 'function') {
            window.modalPainelScroll();
            return;
        }

        var aberto = document.querySelector('[data-cobertura-modal]:not(.hidden), [data-trava-scroll]:not(.hidden)') !== null;

        document.body.style.overflow = aberto ? 'hidden' : '';
    }

    function brl(v) {
        return 'R$ ' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    // Máscara CNJ — NNNNNNN-DD.AAAA.J.TR.OOOO (20 dígitos). O número é longo e o usuário digita
    // olhando o papel: sem os separadores no lugar certo, ele perde a conta e erra o dígito
    // verificador, o que só apareceria como "tribunal não atendido" na verificação de cobertura.
    var GRUPOS_CNJ = [[0, 7, ''], [7, 9, '-'], [9, 13, '.'], [13, 14, '.'], [14, 16, '.'], [16, 20, '.']];
    var GRUPOS_CPF = [[0, 3, ''], [3, 6, '.'], [6, 9, '.'], [9, 11, '-']];
    var GRUPOS_CNPJ = [[0, 2, ''], [2, 5, '.'], [5, 8, '.'], [8, 12, '/'], [12, 14, '-']];

    function formatarPorGrupos(digitos, grupos) {
        var out = '';

        for (var i = 0; i < grupos.length; i++) {
            var trecho = digitos.slice(grupos[i][0], grupos[i][1]);
            if (!trecho) break;
            out += grupos[i][2] + trecho;
        }
        return out;
    }

    function mascaraCnj(digitos) {
        return formatarPorGrupos(digitos.slice(0, 20), GRUPOS_CNJ);
    }

    // CPF e CNPJ compartilham o campo: o usuário não deve ter de dizer de antemão qual está
    // digitando. O 12º dígito é o que decide — até lá, formatar como CPF é o palpite certo.
    function mascaraDocumento(digitos) {
        var d = digitos.slice(0, 14);

        return formatarPorGrupos(d, d.length <= 11 ? GRUPOS_CPF : GRUPOS_CNPJ);
    }

    // Caret é reposicionado por CONTAGEM DE DÍGITOS, não por offset de string: o reformatador
    // insere/remove separadores e um offset cru jogaria o cursor para o fim a cada tecla.
    function posicaoAposDigitos(texto, quantos) {
        if (quantos <= 0) return 0;

        for (var i = 0, contados = 0; i < texto.length; i++) {
            if (/\d/.test(texto[i]) && ++contados === quantos) return i + 1;
        }
        return texto.length;
    }

    function aplicarMascara(campo, formatador) {
        var caret = campo.selectionStart || 0;
        var digitosAntes = (campo.value.slice(0, caret).match(/\d/g) || []).length;
        var formatado = (formatador || mascaraCnj)(campo.value.replace(/\D/g, ''));

        if (formatado === campo.value) return;

        campo.value = formatado;
        var pos = posicaoAposDigitos(formatado, digitosAntes);
        campo.setSelectionRange(pos, pos);
    }

    /**
     * Backspace em cima de separador precisa comer o DÍGITO anterior. Sem isto o reformatador
     * recoloca o separador na hora e a tecla parece morta.
     *
     * `quando` é o gate opcional de quem tem campo HÍBRIDO: o da busca por parte aceita nome
     * OU documento, e com nome no campo esta regra apagava a letra anterior e ainda reformatava
     * o resto pelos dígitos — digitar "VIVO SA" e corrigir uma letra destruía a palavra.
     */
    function ligarBackspaceDeMascara(campo, formatador, quando) {
        campo.addEventListener('keydown', function (e) {
            if (e.key !== 'Backspace') return;
            if (quando && !quando()) return;

            var pos = campo.selectionStart;
            if (pos === null || pos !== campo.selectionEnd || pos === 0) return;
            if (/\d/.test(campo.value[pos - 1])) return;

            var alvo = pos;
            while (alvo > 0 && !/\d/.test(campo.value[alvo - 1])) alvo--;
            if (alvo === 0) return;

            e.preventDefault();
            campo.value = campo.value.slice(0, alvo - 1) + campo.value.slice(pos);
            campo.setSelectionRange(alvo - 1, alvo - 1);
            aplicarMascara(campo, formatador);
            campo.dispatchEvent(new Event('input'));
        });
    }

    window.initProcessosPage = function () {
        var page = document.getElementById('processos-page');
        if (!page || page.__processosBound) return;
        page.__processosBound = true;
        page.dataset.bound = '1';
        if (window.__processosDispose) window.__processosDispose();
        paginaAtiva = page;
        cartao = null;
        leituraAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var observador = typeof MutationObserver !== 'undefined' ? new MutationObserver(function () {
            if (!paginaViva()) window.__processosDispose();
        }) : null;
        window.__processosDispose = function () {
            leituraAbort?.abort();
            page.querySelectorAll('[data-grupo-corpo]').forEach(function (corpo) { corpo._acervoRequest?.abort(); });
            timersLeitura.forEach(function (id) { clearTimeout(id); });
            timersLeitura.clear();
            observador?.disconnect();
            if (document.body?.style) devolverScrollDoCorpo();
        };
        observador?.observe(document.body, { childList: true, subtree: true });
        var fontesToggle = page.querySelector('[data-processos-fontes-toggle]');
        fontesToggle?.addEventListener('click', function () {
            var timeline = fontesToggle.closest('[data-processos-timeline]');
            var expandido = timeline.dataset.fontesExpandido !== 'true';
            timeline.dataset.fontesExpandido = String(expandido);
            fontesToggle.setAttribute('aria-expanded', String(expandido));
            fontesToggle.textContent = expandido ? 'Recolher fontes ↑' : 'Ver todas as fontes (' + timeline.querySelectorAll('[data-processos-fonte]').length + ') ↓';
        });
        page.querySelectorAll?.('[data-processos-ancora]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                var destino = document.getElementById(a.getAttribute('href').slice(1));
                if (!destino) return;
                e.preventDefault();
                destino.setAttribute('tabindex', '-1');
                destino.focus({ preventScroll: true });
                destino.scrollIntoView({ block: 'start' });
            });
        });

        var modal = document.getElementById('modal-novo-processo');
        var input = document.getElementById('input-numero-processo');
        var feedback = document.getElementById('feedback-cobertura');
        var confirmar = document.getElementById('btn-confirmar-processo');
        var selectCliente = document.getElementById('select-cliente-processo');
        var selectPeriodo = document.getElementById('select-periodo-processo');
        var avisoPeriodo = document.getElementById('aviso-periodo');

        // Risco MEDIDO por período (corpus de 147 processos): a fonte devolve só as 5 últimas
        // movimentações, e quanto maior o intervalo, maior a chance de a janela estourar entre
        // duas verificações. O número precisa estar visível na hora da escolha.
        function mostrarRiscoPeriodo() {
            var opt = selectPeriodo.options[selectPeriodo.selectedIndex];
            var risco = opt ? parseInt(opt.dataset.risco || '0', 10) : 0;

            if (!risco || risco <= 1) {
                avisoPeriodo.classList.add('hidden');
                return;
            }

            avisoPeriodo.classList.remove('hidden');
            avisoPeriodo.textContent =
                'Neste intervalo, cerca de ' + risco + '% dos processos podem ter movimentação ' +
                'que não conseguiremos listar, o tribunal devolve apenas as 5 últimas por consulta.';
            avisoPeriodo.style.color = risco >= 11 ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)';
        }

        selectPeriodo?.addEventListener('change', mostrarRiscoPeriodo);

        // O botão "Monitorar processo" nasce desabilitado. Sem uma linha de estado sempre visível,
        // não há como o usuário saber que ele destrava ao digitar um número de tribunal atendido —
        // por isso o feedback nunca é escondido, só troca de texto e de cor.
        function feedbackNeutro() {
            feedback.textContent = 'Conferimos o tribunal antes de cobrar qualquer coisa.';
            feedback.style.color = 'var(--ui-text-muted)';
        }

        function abrirModal() {
            if (confirmar && confirmar.textContent === 'Ativando…') return;
            painel('modal-novo-processo', true);
            input.value = '';
            feedbackNeutro();
            confirmar.disabled = true;
            input.focus();
        }

        function fecharModal() {
            coberturaSeq++;
            clearTimeout(timer);
            painel('modal-novo-processo', false);
        }

        document.getElementById('btn-novo-processo')?.addEventListener('click', abrirModal);
        document.getElementById('btn-cancelar-processo')?.addEventListener('click', fecharModal);
        document.getElementById('btn-fechar-processo')?.addEventListener('click', fecharModal);

        // Esc fecha. O listener mora em `document` (a tecla não chega ao modal), então precisa de
        // flag GLOBAL: `page.dataset.bound` só protege o nó atual, e cada navegação SPA traz um nó
        // novo — sem a flag, empilharia um listener por visita à tela.
        if (!window.__processosEscBound) {
            window.__processosEscBound = true;
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Tab') {
                    var drawer = Array.from(document.querySelectorAll('[data-processos-drawer]:not(.hidden)')).pop();
                    if (!drawer || document.querySelector('[data-cobertura-modal]:not(.hidden)')) return;
                    var campos = Array.from(drawer.querySelectorAll('button:not(:disabled),input:not(:disabled),select:not(:disabled),a[href],[tabindex="0"]')).filter(function (el) { return el.getClientRects().length > 0; });
                    var primeiro = campos[0], ultimo = campos[campos.length - 1];
                    if (e.shiftKey && (document.activeElement === primeiro || !drawer.contains(document.activeElement))) { e.preventDefault(); ultimo?.focus(); }
                    else if (!e.shiftKey && (document.activeElement === ultimo || !drawer.contains(document.activeElement))) { e.preventDefault(); primeiro?.focus(); }
                    return;
                }
                if (e.key !== 'Escape') return;

                // Um modal desta tela abre POR DENTRO de outro (a cobertura, z-60, sobre a busca,
                // z-50). O Esc que fecha o de cima não pode levar o de baixo junto — o usuário
                // perderia o documento já digitado. As marcas cobrem as duas ordens possíveis de
                // listener: o handler do componente correu antes (deixou a marca no evento) ou vai
                // correr depois (o modal ainda está aberto agora).
                if (e.__coberturaFechou || e.__painelFechou) return;
                if (document.querySelector('[data-cobertura-modal]:not(.hidden)')) return;

                var abertos = ['modal-novo-processo', 'modal-busca-documento', 'modal-parar-monitoramento', 'modal-chave-eproc', 'modal-excluir-processos']
                    .map(function (id) { return document.getElementById(id); })
                    .filter(function (m) { return m && !m.classList.contains('hidden'); });

                abertos.forEach(function (m) { painel(m.id, false); });

                // Painel fechado por aqui passa por fora do `fecharModal` de cada tela; sem isto a
                // página ficaria presa com a trava de scroll ligada.
                devolverScrollDoCorpo();
            });
        }
        modal?.addEventListener('click', function (e) {
            if (e.target === modal) fecharModal();
        });

        // Cobertura ANTES de cobrar. A cobertura NÃO é nacional (7 de 27 tribunais estaduais), e
        // deixar o usuário assinar um tribunal não atendido seria vender silêncio — ele só
        // descobriria ao perder um prazo.
        if (input) ligarBackspaceDeMascara(input, mascaraCnj);

        var timer = null;
        var coberturaSeq = 0;
        input?.addEventListener('input', function () {
            var seq = ++coberturaSeq;
            aplicarMascara(input);
            clearTimeout(timer);
            confirmar.disabled = true;

            var numero = input.value.replace(/\D/g, '');
            if (numero.length < 20) {
                // Progresso explícito enquanto o número está incompleto: 20 dígitos é longo, e
                // "faltam N" evita que o usuário ache que o campo travou.
                if (numero.length === 0) {
                    feedbackNeutro();
                } else {
                    var faltam = 20 - numero.length;
                    feedback.textContent = faltam === 1 ? 'Falta 1 dígito.' : 'Faltam ' + faltam + ' dígitos.';
                    feedback.style.color = 'var(--ui-text-muted)';
                }
                return;
            }

            feedback.textContent = 'Verificando o tribunal…';
            feedback.style.color = 'var(--ui-text-muted)';

            timer = agendarLeitura(function () {
                post('/app/processos/verificar-cobertura', { numero: numero })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (seq !== coberturaSeq || !paginaViva() || modal.classList.contains('hidden')) return;
                        if (d.coberto) {
                            feedback.textContent = d.numero_formatado + ', tribunal atendido.';
                            feedback.style.color = 'var(--ui-tint-green-text)';
                            confirmar.disabled = false;
                        } else {
                            feedback.textContent = d.motivo;
                            feedback.style.color = 'var(--ui-tint-amber-text)';
                            confirmar.disabled = true;
                            if (d.portal_oficial_url && /^https:\/\//.test(d.portal_oficial_url)) {
                                var portal = document.createElement('a');
                                portal.href = d.portal_oficial_url;
                                portal.target = '_blank';
                                portal.rel = 'noopener noreferrer';
                                portal.className = 'underline';
                                portal.textContent = 'Consultar no portal oficial';
                                feedback.appendChild(document.createTextNode(' '));
                                feedback.appendChild(portal);
                            }
                        }
                    })
                    .catch(function () {
                        if (seq !== coberturaSeq || !paginaViva()) return;
                        feedback.textContent = 'Não foi possível verificar agora. Tente de novo.';
                        feedback.style.color = 'var(--ui-tint-amber-text)';
                    });
            }, 350);
        });

        confirmar?.addEventListener('click', function () {
            if (confirmar.disabled) return;
            // O cliente é opcional desde 2026-10-21 (decisão do Felipe; era obrigatório desde
            // 2026-09-16). Sem ele o processo nasce sem pasta e o usuário vincula pelo acervo.

            // Rótulo de progresso no próprio botão: a requisição cobra saldo, e um botão que só
            // apaga deixa dúvida se o clique pegou — dúvida que leva a clicar de novo. O texto
            // original volta em caso de erro.
            var rotulo = confirmar.textContent;
            confirmar.disabled = true;
            confirmar.textContent = 'Ativando…';

            post('/app/processos/monitorar', {
                numero: input.value,
                cliente_id: selectCliente.value || null,
                periodo: selectPeriodo.value || null,
            })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) {
                        feedback.textContent = res.d.erro || 'Não foi possível monitorar este processo.';
                        feedback.style.color = 'var(--ui-tint-amber-text)';
                        confirmar.disabled = false;
                        confirmar.textContent = rotulo;
                        return;
                    }

                    // O modal decidiu; a espera é da tela de destino. O detalhe é onde a linha de
                    // base vai aparecer, então é para lá que o usuário vai — e o banner de lá
                    // explica a timeline vazia em vez de deixá-la parecer defeito.
                    fecharModal();
                    irPara('/app/processos/' + res.d.processo_id);
                })
                .catch(function () {
                    confirmar.disabled = false;
                    confirmar.textContent = rotulo;
                });
        });

        // Troca de período direto no detalhe do processo.
        page.addEventListener('change', function (e) {
            var sel = e.target.closest('[data-periodo-processo]');
            if (!sel) return;

            post('/app/processos/' + sel.dataset.periodoProcesso + '/periodo', { periodo: sel.value })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.ok) return;

                    // A opção "Automático" leva a frequência em vigor entre parênteses — o servidor
                    // recalcula ao voltar para o automático, então o rótulo é refeito com a resposta.
                    var dias = d.frequencia_dias;
                    var nomes = { 1: 'diário', 7: 'semanal' };
                    var opcaoAuto = sel.querySelector('option[value=""]');
                    if (opcaoAuto) {
                        opcaoAuto.textContent = d.automatico && dias
                            ? 'Automático (' + (nomes[dias] || ('a cada ' + dias + ' dias')) + ')'
                            : 'Automático';
                    }

                    var hint = document.getElementById('hint-periodo');
                    if (!hint) return;

                    hint.textContent = d.automatico
                        ? 'Automático, começa diário e afrouxa se o processo ficar parado.'
                        : 'Verificando a cada ' + dias + (dias === 1 ? ' dia.' : ' dias.');
                });
        });

        var iniciarMonitoramento = ligarConfirmacaoMonitoramento(page);
        var pararMonitoramento = ligarPararMonitoramento();
        ligarExcluirProcessos(page);
        var vincularParte = ligarVincularParte();
        ligarChaveEproc(page);

        page.addEventListener('click', function (e) {
            var copiar = e.target.closest('[data-copiar-cnj]');
            if (copiar) {
                e.preventDefault();
                // Botão de ícone (tabela do acervo) troca só o rótulo e marca `data-copiado`, que o
                // CSS usa para trocar o ícone; o botão de texto (cartão) troca o próprio texto.
                var rotulo = copiar.querySelector('[data-copiar-rotulo]') || copiar;
                if (!navigator.clipboard?.writeText) {
                    rotulo.textContent = 'Selecione o número para copiar';
                    return;
                }
                navigator.clipboard.writeText(copiar.dataset.copiarCnj).then(function () {
                    rotulo.textContent = 'Copiado';
                    copiar.dataset.copiado = '1';
                    setTimeout(function () { rotulo.textContent = 'Copiar'; delete copiar.dataset.copiado; }, 2000);
                }).catch(function () {
                    rotulo.textContent = 'Selecione o número para copiar';
                });
                return;
            }
            var parar = e.target.closest('[data-desmonitorar]');
            if (parar) {
                pararMonitoramento(parar.dataset.desmonitorar);
                return;
            }

            var vincular = e.target.closest('[data-vincular-parte]');
            if (vincular) {
                e.preventDefault();
                vincularParte(vincular.dataset.vincularParte);
                return;
            }

            // O recorte inteiro de um grupo sem cliente: a busca/filtros que o servidor renderizou
            // no botão, todas as páginas. Quem conta e aplica é o servidor.
            var recorte = e.target.closest('[data-vincular-recorte]');
            if (recorte) {
                e.preventDefault();
                var filtros = {};
                try { filtros = JSON.parse(recorte.dataset.vincularRecorte || '{}'); } catch (_) { return; }
                vincularParte(null, { recorte: filtros, total: parseInt(recorte.dataset.vincularTotal || '0', 10) || 0 });
                return;
            }

            var monitorarUm = e.target.closest('[data-monitorar]');
            if (monitorarUm) {
                iniciarMonitoramento(monitorarUm);
            }
        });

        ligarSelecaoEmLote(page, vincularParte);
        ligarBuscaPorDocumento(page);
        ligarGruposClientes(page);
        // Desfecho guardado tem precedência sobre a espera: quem acabou de ativar quer ler o que
        // aconteceu, não "coletando…". Se houver espera em curso, o próprio poll repinta.
        ligarBannerProgresso(mostrarAvisoGuardado());
    };

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Parar de monitorar.
    //
    // Era um `confirm()` nativo — e num produto de PRAZO ele errava as três coisas que decidem o
    // clique: não dizia QUAL processo (numa lista de 25 linhas, "este processo" é indistinguível
    // entre a linha certa e a de cima), não dizia que o que se perde é a movimentação FUTURA (a
    // frase "o histórico continua disponível" responde o medo errado) e não dizia o que acontece
    // com o dinheiro.
    //
    // Os números vêm todos do servidor (`/desmonitorar/previa`, leitura de banco, sem custo): o
    // ritmo de verificação e o gasto estimado deste processo não existem no DOM da linha clicada.
    // As duas perguntas antigas — faixa de volume perdida e ciclo já pago — saíram em 2026-08-18
    // com o preço por verificação: não há escada de volume nem mês adiantado.
    // ─────────────────────────────────────────────────────────────────────────────────────────

    /** Desliga de fato e deixa o recibo atravessar a recarga. */
    function desmonitorarProcesso(id, previa) {
        return post('/app/processos/' + id + '/monitorar', null, 'DELETE')
            .then(function () {
                guardarAviso({
                    titulo: 'Monitoramento parado.',
                    detalhe: 'O acervo deste processo continua na sua conta e a cobrança para '
                        + 'agora. Você pode voltar a monitorar quando quiser.',
                });
                irPara(window.location.pathname + window.location.search);
            });
    }

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Excluir do acervo — barra de seleção do acervo e ficha do processo (2026-10-20).
    //
    // Mesmo modal para as duas portas. Na ficha a identidade vem do botão (`data-excluir-*`); no
    // acervo, da seleção — que só marca processo NÃO monitorado, então o aviso de monitoramento
    // aparece apenas na ficha. Quem decide o que some é o servidor (`ExcluirProcessos`).
    // ─────────────────────────────────────────────────────────────────────────────────────────

    function ligarExcluirProcessos(page) {
        var modal = document.getElementById('modal-excluir-processos');
        if (!modal) return;

        var confirmar = document.getElementById('btn-confirmar-excluir');
        var erro = document.getElementById('excluir-erro');
        var alvo = null;

        function texto(id, valor) {
            var el = document.getElementById(id);
            if (el) el.textContent = valor;
        }

        function fechar() {
            painel('modal-excluir-processos', false);
        }

        function abrir(pedido) {
            alvo = pedido;
            texto('excluir-identidade', pedido.identidade);
            texto('excluir-detalhe', pedido.detalhe);
            document.getElementById('excluir-monitorado')?.classList.toggle('hidden', !pedido.monitorado);
            if (erro) erro.textContent = '';
            confirmar.disabled = false;
            confirmar.textContent = 'Excluir';
            painel('modal-excluir-processos', true);
            // Foco no botão SEGURO: Enter logo depois de abrir não pode excluir sem leitura.
            document.getElementById('btn-cancelar-excluir')?.focus();
        }

        document.getElementById('btn-fechar-excluir')?.addEventListener('click', fechar);
        document.getElementById('btn-cancelar-excluir')?.addEventListener('click', fechar);

        confirmar?.addEventListener('click', function () {
            if (!alvo) return;

            confirmar.disabled = true;
            confirmar.textContent = 'Excluindo…';

            post('/app/processos/excluir', { ids: alvo.ids })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) throw new Error();

                    var n = res.d.excluidos;
                    guardarAviso({
                        titulo: n === 1 ? 'Processo excluído do acervo.' : n + ' processos excluídos do acervo.',
                        detalhe: 'O histórico já coletado fica guardado. Para recuperar, monitore pelo número do processo.',
                    });
                    fechar();
                    irPara(alvo.destino);
                })
                .catch(function () {
                    if (erro) erro.textContent = 'Não foi possível excluir agora. Tente de novo.';
                    confirmar.disabled = false;
                    confirmar.textContent = 'Excluir';
                });
        });

        page.addEventListener('click', function (e) {
            var botao = e.target.closest('[data-excluir-processo]');
            if (!botao) return;

            abrir({
                ids: [parseInt(botao.dataset.excluirProcesso, 10)],
                identidade: botao.dataset.excluirNumero || '',
                detalhe: botao.dataset.excluirClasse || '',
                monitorado: botao.dataset.excluirMonitorado === '1',
                // Da ficha, a página do processo deixa de existir no acervo: volta para ele.
                destino: '/app/processos/acervo',
            });
        });

        document.getElementById('barra-lote-excluir')?.addEventListener('click', function () {
            var ids = Array.prototype.slice
                .call(page.querySelectorAll('[data-selecionar-processo]:checked'))
                .map(function (cb) { return parseInt(cb.dataset.processoId, 10); })
                .filter(function (id) { return id > 0; });
            if (!ids.length) return;

            abrir({
                ids: ids,
                identidade: ids.length === 1 ? '1 processo selecionado' : ids.length + ' processos selecionados',
                detalhe: 'Saem do acervo com o histórico guardado.',
                monitorado: false,
                destino: window.location.pathname + window.location.search,
            });
        });
    }

    /** A prévia lê preço e acervo locais; só a confirmação ativa a consulta paga. */
    function ligarConfirmacaoMonitoramento(page) {
        var confirmar = document.getElementById('confirmar-monitoramento');
        var cancelar = document.getElementById('cancelar-monitoramento');
        var erro = document.getElementById('confirmar-monitoramento-erro');
        var pendente = null;
        var enviando = false;

        function texto(id, valor) {
            var el = document.getElementById(id);
            if (el) el.textContent = valor;
        }

        function mostrar(previa, numero, parte) {
            if (!confirmar) throw new Error('Não foi possível abrir a confirmação. Recarregue a página.');
            pendente = { numero: numero, preco: previa.preco_verificacao, parte: parte };
            texto('confirmar-monitoramento-numero', previa.numero_formatado);
            texto('confirmar-monitoramento-inicial', brl(previa.preco_inicial));
            texto('confirmar-monitoramento-preco', brl(previa.preco_verificacao));
            texto('confirmar-monitoramento-historico', previa.consulta_inicial
                ? 'Consultamos o tribunal assim que você confirmar.'
                : 'O histórico já está no acervo. Não cobramos uma nova consulta agora.');
            erro.textContent = '';
            confirmar.disabled = false;
            confirmar.textContent = 'Confirmar e monitorar';
            painel('modal-confirmar-monitoramento', true);
            cancelar?.focus();
        }

        async function ativar(numero, preco, parte) {
            var corpo = { numero: numero, preco_confirmado: preco };
            // A pasta da LINHA quando ela existe. Sem isso o servidor ainda resolve (herda do
            // processo principal, ou cai na empresa própria), mas mandar o que a tela já sabe
            // evita depender da dedução no caso comum.
            if (parte && parte.tipo && parte.id) corpo[parte.tipo + '_id'] = parte.id;

            var resposta = await post('/app/processos/monitorar', corpo);
            var dados = await resposta.json();
            if (!resposta.ok) {
                if (dados.codigo === 'sem_parte') {
                    throw new Error((dados.erro || 'Escolha a pasta do processo.')
                        + ' Cadastre um cliente em Cadastros › Clientes.');
                }
                throw new Error(dados.erro || 'Não foi possível monitorar este processo.');
            }
            if (dados.abatido > 0) {
                guardarAviso({
                    titulo: 'Devolvemos ' + brl(dados.abatido) + ' da busca ao seu saldo.',
                    detalhe: 'A busca que encontrou este processo é abatida na primeira assinatura da parte.',
                });
            }
            painel('modal-confirmar-monitoramento', false);
            irPara('/app/processos/' + dados.processo_id);
        }

        cancelar?.addEventListener('click', function () {
            pendente = null;
            painel('modal-confirmar-monitoramento', false);
        });
        confirmar?.addEventListener('click', async function () {
            if (!pendente || enviando) return;
            enviando = true;
            confirmar.disabled = true;
            confirmar.textContent = 'Ativando…';
            try {
                await ativar(pendente.numero, pendente.preco, pendente.parte);
            } catch (e) {
                erro.textContent = e.message || 'Não foi possível confirmar. Tente novamente.';
            } finally {
                enviando = false;
                confirmar.disabled = false;
                confirmar.textContent = 'Confirmar e monitorar';
            }
        });

        return async function (botao) {
            if (botao.disabled || enviando) return;
            var rotulo = botao.textContent;
            botao.disabled = true;
            botao.textContent = 'Conferindo…';
            try {
                var resposta = await post('/app/processos/verificar-cobertura', { numero: botao.dataset.monitorar });
                var previa = await resposta.json();
                if (!document.body.contains(page)) return;
                if (!resposta.ok || !previa.coberto) throw new Error(previa.motivo || 'Não foi possível verificar o monitoramento.');
                if (previa.ja_monitorado) {
                    irPara('/app/processos/' + previa.processo_id);
                    return;
                }
                if (!Number.isFinite(previa.preco_verificacao) || !Number.isFinite(previa.preco_inicial)) {
                    throw new Error('Não foi possível conferir o preço. Tente novamente.');
                }
                if (previa.preco_verificacao === 0 && previa.preco_inicial === 0) {
                    botao.textContent = 'Ativando grátis…';
                    await ativar(botao.dataset.monitorar, 0);
                } else {
                    // A parte mora no checkbox da MESMA linha (`_linha-processo.blade.php`).
                    // No card de apensos não há checkbox: ali o servidor herda a pasta do
                    // processo principal, que é de onde o botão "Monitorar também" nasce.
                    var caixa = botao.closest('article')?.querySelector('[data-parte-tipo]');
                    mostrar(previa, botao.dataset.monitorar, caixa ? {
                        tipo: caixa.dataset.parteTipo,
                        id: caixa.dataset.parteId,
                    } : null);
                }
            } catch (e) {
                banner('Monitoramento não ativado.', e.message || 'Tente novamente.',
                    { parado: true, tom: 'atencao', rotulo: 'Não concluído' });
            } finally {
                botao.disabled = false;
                botao.textContent = rotulo;
            }
        };
    }

    /**
     * Chave de acesso do eproc — o processo INTEIRO, autorizado pelo cliente. BETA.
     *
     * 🔴 O salvamento TESTA a chave na hora e mostra o desfecho. É de propósito: o caminho de
     * sucesso nunca foi medido (sem chave válida o eproc devolve o formulário com `200`,
     * indistinguível de campo faltando), então a primeira chave real de um cliente é o nosso
     * smoke — e ela só vira medição se alguém vir o resultado no instante em que cola.
     *
     * ⚠️ O input é limpo ao abrir e NUNCA pré-preenchido com a chave guardada: credencial que
     * volta no HTML vaza para cache de navegador e para quem olhar a tela por cima do ombro. A
     * tela diz que existe uma chave; qual é, só o banco sabe.
     */
    /**
     * Vincular um processo órfão a uma pasta.
     *
     * Órfão é legado: a porta que os criava fechou em 2026-09-16 (`ParteDoProcesso` no servidor).
     * O que resta é o conserto, e ele é do humano — a sugestão vem pronta, mas o clique é dele.
     *
     * Também abre em LOTE (`lote = {ids}` da seleção ou `{recorte, total}` de um grupo sem
     * cliente): sem sugestão nem polos, que são de UM processo; cliente existente ou cadastro novo.
     *
     * @returns {(id: ?string, lote?: {ids?: string[], recorte?: Object, total?: number}) => void}
     */
    function ligarVincularParte() {
        var modal = document.getElementById('modal-vincular-parte');
        if (!modal) return function () {};

        var numero = document.getElementById('vincular-numero');
        var sugestaoCaixa = document.getElementById('vincular-sugestao');
        var sugestaoNumero = document.getElementById('vincular-sugestao-numero');
        var sugestaoNome = document.getElementById('vincular-sugestao-nome');
        var btnSugestao = document.getElementById('btn-vincular-sugestao');
        var seletor = document.getElementById('vincular-cliente');
        var polo = document.getElementById('vincular-criar-polo');
        var criarNome = document.getElementById('vincular-criar-nome');
        var criarDoc = document.getElementById('vincular-criar-documento');
        var erro = document.getElementById('vincular-erro');
        var confirmar = document.getElementById('btn-confirmar-vincular');
        var cancelar = document.getElementById('btn-cancelar-vincular');
        var alvo = null;
        var lote = null;
        var sugestao = null;
        var enviando = false;

        function fechar() {
            painel('modal-vincular-parte', false);
        }

        function enviar(corpo) {
            if ((!alvo && !lote) || enviando) return;
            enviando = true;
            confirmar.disabled = true;
            erro.textContent = '';

            if (lote) {
                if (lote.ids) corpo.ids = lote.ids;
                else corpo.recorte = lote.recorte;
            }

            post(lote ? '/app/processos/vincular-parte' : '/app/processos/' + alvo + '/vincular-parte', corpo)
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok) {
                        erro.textContent = res.d.erro || 'Não foi possível vincular.';
                        return;
                    }

                    if (lote) {
                        var n = res.d.vinculados || 0;
                        guardarAviso({
                            titulo: n + (n === 1 ? ' processo vinculado' : ' processos vinculados')
                                + (res.d.parte && res.d.parte.nome ? ' a ' + res.d.parte.nome : '') + '.',
                            detalhe: res.d.ignorados > 0
                                ? res.d.ignorados + (res.d.ignorados === 1 ? ' já estava' : ' já estavam')
                                  + ' em uma pasta e não foi alterado.'
                                : 'Agora eles aparecem na pasta desse cliente no acervo.',
                        });
                        fechar();
                        irPara(window.location.pathname + window.location.search);
                        return;
                    }

                    guardarAviso({
                        titulo: 'Processo vinculado a ' + res.d.parte.nome + '.',
                        detalhe: res.d.agrupado_com > 0
                            ? 'Passa a ser consultado junto com outros ' + res.d.agrupado_com
                              + ' processo(s) desta parte, numa cobrança só.'
                            : 'Agora ele aparece na pasta dessa parte no acervo.',
                    });
                    fechar();
                    irPara(window.location.pathname + window.location.search);
                })
                .catch(function () {
                    erro.textContent = 'Não foi possível vincular agora. Tente de novo.';
                })
                .finally(function () {
                    enviando = false;
                    confirmar.disabled = false;
                });
        }

        btnSugestao?.addEventListener('click', function () {
            if (!sugestao) return;
            var corpo = {};
            corpo[sugestao.tipo + '_id'] = sugestao.id;
            enviar(corpo);
        });

        // O nome escolhido entre os polos preenche o campo, mas não o substitui: o usuário pode
        // aparar "Ltda Me" ou corrigir grafia antes de gravar.
        polo?.addEventListener('change', function () {
            if (polo.value) criarNome.value = polo.value;
        });

        confirmar?.addEventListener('click', function () {
            if (seletor.value) {
                enviar({ cliente_id: seletor.value });
                return;
            }
            if (criarDoc.value.trim()) {
                enviar({ criar_nome: criarNome.value, criar_documento: criarDoc.value });
                return;
            }
            erro.textContent = 'Escolha um cliente ou cadastre o cliente deste processo.';
        });

        cancelar?.addEventListener('click', fechar);
        document.getElementById('btn-fechar-vincular')?.addEventListener('click', fechar);

        return function (id, emLote) {
            alvo = id;
            lote = emLote || null;
            sugestao = null;
            erro.textContent = '';
            numero.textContent = '…';
            sugestaoCaixa.hidden = true;
            confirmar.disabled = false;
            seletor.innerHTML = '<option value="" disabled selected>Selecione o cliente</option>';
            polo.innerHTML = '<option value="">Usar um nome do processo…</option>';
            // Os polos são de UM processo: no lote o cadastro novo é só nome + documento.
            polo.style.display = lote ? 'none' : '';
            modal.querySelectorAll('[data-vincular-texto]').forEach(function (el) {
                if (el.dataset.individual === undefined) el.dataset.individual = el.textContent.trim();
                el.textContent = lote ? el.dataset.lote : el.dataset.individual;
            });
            var subtitulo = modal.querySelector('.mc-subtitulo');
            if (subtitulo) subtitulo.textContent = lote ? 'De quem são estes processos.' : 'De quem é este processo.';
            criarNome.value = '';
            criarDoc.value = '';
            painel('modal-vincular-parte', true);

            if (lote) {
                var total = lote.ids ? lote.ids.length : (lote.total || 0);
                numero.textContent = total + (total === 1 ? ' processo sem cliente' : ' processos sem cliente');

                fetch('/app/processos/vincular-parte', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        (d.clientes || []).forEach(function (c) {
                            var op = document.createElement('option');
                            op.value = c.id;
                            op.textContent = c.propria ? c.nome + ' (minha empresa)' : c.nome;
                            seletor.appendChild(op);
                        });
                    })
                    .catch(function () {
                        erro.textContent = 'Não foi possível carregar os clientes. Tente abrir novamente.';
                    });
                return;
            }

            fetch('/app/processos/' + id + '/vincular-parte', {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    numero.textContent = d.numero_formatado;

                    if (d.ja_tem_pasta) {
                        erro.textContent = 'Este processo já está vinculado a um cliente ou participante.';
                        confirmar.disabled = true;
                        return;
                    }

                    if (d.sugestao) {
                        sugestao = d.sugestao;
                        sugestaoNumero.textContent = d.sugestao.de_numero;
                        sugestaoNome.textContent = d.sugestao.nome;
                        sugestaoCaixa.hidden = false;
                    }

                    (d.clientes || []).forEach(function (c) {
                        var op = document.createElement('option');
                        op.value = c.id;
                        op.textContent = c.propria ? c.nome + ' (minha empresa)' : c.nome;
                        seletor.appendChild(op);
                    });

                    (d.polos || []).forEach(function (nome) {
                        var op = document.createElement('option');
                        op.value = nome;
                        op.textContent = nome;
                        polo.appendChild(op);
                    });
                })
                .catch(function () {
                    erro.textContent = 'Não foi possível carregar os clientes. Tente abrir novamente.';
                });
        };
    }

    function ligarChaveEproc(page) {
        var modal = document.getElementById('modal-chave-eproc');
        if (!modal) return;

        var input = document.getElementById('input-chave-eproc');
        var salvar = document.getElementById('btn-salvar-chave');
        var resultado = document.getElementById('chave-resultado');
        var alvo = null;

        function fechar() {
            painel('modal-chave-eproc', false);
        }

        function mostrarResultado(texto, abriu) {
            resultado.textContent = texto;
            resultado.classList.remove('hidden');
            // Verde/âmbar do design system: "não abriu" é AVISO, não erro — a consulta pública
            // segue funcionando e o usuário não perdeu nada.
            resultado.style.cssText = abriu
                ? 'background-color:#ecfdf5;border:1px solid #a7f3d0;color:#065f46'
                : 'background-color:#fffbeb;border:1px solid #fde68a;color:#92400e';
        }

        page.addEventListener('click', function (e) {
            var botao = e.target.closest('[data-chave-eproc]');
            if (botao) {
                alvo = botao.dataset.chaveEproc;
                document.getElementById('chave-numero').textContent = botao.dataset.numero || '';
                var avisoChave = document.getElementById('chave-existente');
                if (avisoChave) avisoChave.classList.toggle('hidden', botao.dataset.temChave !== '1');
                input.value = '';
                resultado.classList.add('hidden');
                salvar.disabled = false;
                salvar.textContent = 'Salvar e testar';
                painel('modal-chave-eproc', true);
                input.focus();
                return;
            }

            if (e.target.closest('#btn-fechar-chave') || e.target.closest('#btn-cancelar-chave')) fechar();
        });

        salvar.addEventListener('click', function () {
            if (!alvo) return;

            // A consulta ao tribunal leva alguns segundos e resolve um captcha do nosso lado.
            // Botão sem estado de espera faria o usuário clicar de novo e pagar dois.
            salvar.disabled = true;
            salvar.textContent = 'Testando no tribunal…';
            resultado.classList.add('hidden');

            post('/app/processos/' + alvo + '/chave-eproc', { chave: input.value })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    salvar.disabled = false;
                    salvar.textContent = 'Salvar e testar';

                    if (!d.ok) {
                        mostrarResultado('Não foi possível salvar agora. Tente de novo.', false);
                        return;
                    }

                    if (!d.tem_chave) {
                        fechar();
                        irPara(window.location.pathname);
                        return;
                    }

                    mostrarResultado(d.mensagem || '', !!d.abriu);

                    // Só recarrega quando ABRIU: a trilha muda (o horizonte some, os atos antigos
                    // aparecem). Se não abriu, recarregar apagaria a explicação que o usuário
                    // acabou de receber.
                    if (d.abriu) setTimeout(function () { irPara(window.location.pathname); }, 1800);
                })
                .catch(function () {
                    salvar.disabled = false;
                    salvar.textContent = 'Salvar e testar';
                    mostrarResultado('Não foi possível falar com o tribunal agora. Tente de novo.', false);
                });
        });
    }

    /**
     * @return {function(string): void}  abre o modal para um id de processo
     */
    function ligarPararMonitoramento() {
        var modal = document.getElementById('modal-parar-monitoramento');

        // Botão morto é pior que diálogo feio: tela que renderize a linha do acervo sem o partial
        // do modal continua desligando pelo caminho antigo.
        function semModal(id) {
            // O mês já pago não volta (não há proration). Dizer isso no confirm é o que evita o
                // cancelamento feito na expectativa de estorno.
                if (!confirm('Parar de monitorar este processo? O histórico já coletado continua '
                    + 'disponível, e o mês já pago não é devolvido.')) return;
            desmonitorarProcesso(id, null);
        }

        if (!modal) return semModal;

        var confirmar = document.getElementById('btn-confirmar-parar');
        var alvo = null;
        var previaAtual = null;

        function fechar() {
            painel('modal-parar-monitoramento', false);
        }

        function texto(id, valor) {
            var el = document.getElementById(id);
            if (el) el.textContent = valor;
        }

        function preencher(d) {
            texto('parar-numero', d.numero);
            texto('parar-classe', [d.classe || 'Classe não informada', d.tribunal].filter(Boolean).join(' · '));

            var fica = d.movimentacoes === 1
                ? 'A movimentação já coletada, a linha do tempo e os cálculos deste processo continuam na sua conta.'
                : 'As ' + d.movimentacoes + ' movimentações já coletadas, a linha do tempo e os '
                  + 'cálculos deste processo continuam na sua conta.';

            // Prazo já detectado não desaparece da agenda — e dizer isso separado do resto é o que
            // impede o usuário de achar que parar apaga o compromisso que ele já anotou.
            if (d.prazos_futuros > 0) {
                fica += ' Os ' + d.prazos_futuros + ' prazo' + (d.prazos_futuros > 1 ? 's já marcados seguem' : ' já marcado segue')
                    + ' na agenda.';
            }
            texto('parar-fica', fica);

            // O bloco de FAIXA morreu em 2026-08-18 junto com a escada de volume: tirar um
            // processo não encarece mais os outros, porque o preço nunca dependeu da carteira.
            // O elemento continua no blade escondido para não quebrar quem tiver HTML em cache.
            document.getElementById('parar-faixa')?.classList.add('hidden');

            var vig = document.getElementById('parar-vigilancia');
            if (vig) {
                vig.classList.toggle('hidden', !d.vigilancia_parte);
                if (d.vigilancia_parte) {
                    vig.textContent = 'A vigilância de ' + d.vigilancia_parte + ' continua ativa e é '
                        + 'cobrada à parte: ela procura processos NOVOS contra essa parte, não '
                        + 'movimentação neste.';
                }
            }

            // Sem resíduo de ciclo: paga-se por verificação, então parar interrompe a cobrança
            // na hora e não há mês pago sobrando para "aproveitar até dia tal".
            var ritmo = d.frequencia_dias === 1
                ? 'verificado todo dia'
                : 'verificado a cada ' + d.frequencia_dias + ' dias';

            // Gratuito (2026-10-08): mensalidade por processo — o mês pago segue pago, e parar só
            // evita a próxima.
            texto('parar-cobranca', d.unidade_varredura === 'mês'
                ? 'Este processo é cobrado a ' + brl(d.preco_varredura) + ' por mês. Parar evita a '
                    + 'próxima cobrança; o mês já pago não é devolvido.'
                : 'Este processo vinha sendo ' + ritmo + ' a '
                + brl(d.preco_varredura) + ' por verificação (cerca de ' + brl(d.mensal_estimado)
                + '/mês). A cobrança para agora, não há ciclo pago a perder, e voltar a monitorar '
                + 'depois só cobra a partir da próxima verificação.');
        }

        document.getElementById('btn-fechar-parar')?.addEventListener('click', fechar);
        document.getElementById('btn-cancelar-parar')?.addEventListener('click', fechar);
        modal.addEventListener('click', function (e) { if (e.target === modal) fechar(); });

        confirmar?.addEventListener('click', function () {
            if (!alvo) return;

            // Rótulo de progresso no próprio botão: um botão que só apaga deixa dúvida se o clique
            // pegou — e clicar de novo aqui é pedir uma segunda requisição de desligamento.
            var rotulo = confirmar.textContent;
            confirmar.disabled = true;
            confirmar.textContent = 'Parando…';

            desmonitorarProcesso(alvo, previaAtual)
                .then(fechar)
                .catch(function () {
                    confirmar.disabled = false;
                    confirmar.textContent = rotulo;
                });
        });

        return function abrir(id) {
            alvo = id;
            previaAtual = null;

            pedirJson('/app/processos/' + id + '/desmonitorar/previa')
                .then(function (d) {
                    previaAtual = d;
                    preencher(d);
                    confirmar.disabled = false;
                    confirmar.textContent = 'Parar de monitorar';
                    painel('modal-parar-monitoramento', true);
                    // Foco no botão SEGURO: Enter logo depois de abrir não pode desligar
                    // monitoramento sem o usuário ter lido uma linha.
                    document.getElementById('btn-cancelar-parar')?.focus();
                })
                // Prévia é conveniência, não requisito: se ela falhar, o usuário ainda precisa
                // conseguir parar de pagar por um processo que não quer mais.
                .catch(function () { semModal(id); });
        };
    }

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Acervo por cliente — o grupo abre sob demanda.
    //
    // Renderizar os processos de todos os clientes já na primeira carga seria trazer o acervo
    // inteiro para mostrar 25 linhas. Abrir um grupo é leitura de banco (`/app/processos/grupo`),
    // NUNCA consulta paga: quem paga é o botão de páginas restantes, que tem modal próprio.
    // ─────────────────────────────────────────────────────────────────────────────────────────

    function ligarGruposClientes(page) {
        var painel = page.querySelector('.acervo-clientes');
        if (!painel) return;
        // A entrada sempre pede uma escolha. Filtros e página são retomados ao selecionar o cliente.
        var memoriaChave = 'acervo:navegacao:' + (page.dataset.acervoFiltros || '');
        var memoria = { ativo: '', urls: {} };
        try {
            var anterior = JSON.parse(sessionStorage.getItem(memoriaChave));
            if (anterior && typeof anterior.ativo === 'string' && anterior.urls && typeof anterior.urls === 'object') memoria = anterior;
        } catch (_) { /* Armazenamento indisponível: a navegação continua funcionando. */ }
        function salvarMemoria() {
            try { sessionStorage.setItem(memoriaChave, JSON.stringify(memoria)); } catch (_) { /* Sem persistência. */ }
        }

        function limparSelecao() {
            page.querySelectorAll('[data-selecionar-processo]:checked, [data-grupo-selecionar-pagina]:checked').forEach(function (cb) {
                cb.checked = false;
            });
            page.dispatchEvent(new CustomEvent('acervo:selecao-atualizada'));
        }

        function carregar(corpo, url, focar) {
            var slot = corpo.querySelector('[data-grupo-slot]');
            if (corpo._acervoRequest) corpo._acervoRequest.abort();
            var controller = new AbortController();
            corpo._acervoRequest = controller;
            slot.setAttribute('aria-busy', 'true');
            corpo.dataset.ultimaUrl = url;
            memoria.urls[corpo.dataset.grupo] = url;
            salvarMemoria();
            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin', signal: controller.signal,
            }).then(function (r) {
                return r.ok ? r.text() : Promise.reject(new Error(r.status));
            }).then(function (html) {
                if (!page.isConnected || corpo._acervoRequest !== controller) return;
                if (!corpo.classList.contains('hidden')) limparSelecao();
                slot.innerHTML = html;
                corpo.dataset.carregado = '1';
                if (focar && !corpo.classList.contains('hidden')) {
                    slot.focus({ preventScroll: true });
                    corpo.querySelector('[data-grupo-filtros]').scrollIntoView({ block: 'start', behavior: 'auto' });
                }
            }).catch(function (erro) {
                if (erro.name === 'AbortError' || !page.isConnected) return;
                if (!corpo.classList.contains('hidden')) limparSelecao();
                corpo.dataset.carregado = '';
                slot.innerHTML = '<div class="acervo-grupo__estado" role="alert">'
                    + '<p>Não foi possível carregar os processos deste cliente.</p>'
                    + '<button type="button" class="acervo-botao" data-grupo-retentar>Tentar novamente</button></div>';
            }).finally(function () {
                if (corpo._acervoRequest === controller) slot.setAttribute('aria-busy', 'false');
            });
        }

        function urlDoForm(form) {
            return form.action + '?' + new URLSearchParams(new FormData(form)).toString();
        }

        var ultimoCliente = null;

        function abrir(botao) {
            var corpo = document.getElementById(botao.dataset.grupoAlvo);
            if (!corpo) return;
            ultimoCliente = botao;
            painel.classList.remove('acervo-clientes--escolha');
            limparSelecao();
            memoria.ativo = botao.dataset.abrirGrupo;
            salvarMemoria();
            painel.querySelectorAll('[data-grupo-corpo]').forEach(function (outro) {
                outro.classList.toggle('hidden', outro !== corpo);
            });
            painel.querySelectorAll('[data-abrir-grupo]').forEach(function (outro) {
                outro.setAttribute('aria-expanded', outro.dataset.abrirGrupo === botao.dataset.abrirGrupo ? 'true' : 'false');
            });
            var titulo = corpo.querySelector('h2');
            titulo.focus({ preventScroll: true });
            corpo.scrollIntoView({ block: 'start', behavior: 'auto' });
            if (corpo.dataset.carregado !== '1') {
                var form = corpo.querySelector('[data-grupo-filtros]');
                var url = urlDoForm(form);
                try {
                    var salva = new URL(memoria.urls[corpo.dataset.grupo]);
                    var original = new URL(url);
                    // Estado salvo só pode ler o mesmo endpoint, a mesma parte e a mesma pasta desta
                    // tela: a pasta é escolhida fora do formulário do grupo, e uma página guardada de
                    // outra pasta (ou de nenhuma) mostraria — e vincularia — o recorte errado.
                    if (salva.origin === original.origin && salva.pathname === original.pathname
                        && salva.searchParams.get('alvo') === original.searchParams.get('alvo')
                        && salva.searchParams.get('grupo') === original.searchParams.get('grupo')
                        && salva.searchParams.get('pasta') === original.searchParams.get('pasta')) {
                        url = salva.href;
                        ['busca', 'grau', 'filtro', 'ordem', 'tribunal'].forEach(function (nome) {
                            form.elements[nome].value = salva.searchParams.get(nome) || '';
                        });
                    }
                } catch (_) { /* URL ausente ou inválida: começa na primeira página. */ }
                carregar(corpo, url, false);
            }
        }

        page.addEventListener('click', function (e) {
            if (e.target.closest('[data-voltar-clientes]')) {
                limparSelecao();
                memoria.ativo = '';
                salvarMemoria();
                painel.classList.add('acervo-clientes--escolha');
                painel.querySelectorAll('[data-grupo-corpo]').forEach(function (corpo) {
                    corpo.classList.add('hidden');
                });
                painel.querySelectorAll('[data-abrir-grupo]').forEach(function (botao) {
                    botao.setAttribute('aria-expanded', 'false');
                });
                if (ultimoCliente) ultimoCliente.focus({ preventScroll: true });
                painel.scrollIntoView({ block: 'start', behavior: 'auto' });
                return;
            }
            var botao = e.target.closest('[data-abrir-grupo]');
            if (botao) { abrir(botao); return; }
            var link = e.target.closest('[data-grupo-pagina]');
            var retentar = e.target.closest('[data-grupo-retentar]');
            if (!link && !retentar) return;
            e.preventDefault();
            var corpo = e.target.closest('[data-grupo-corpo]');
            carregar(corpo, link ? link.href : corpo.dataset.ultimaUrl, true);
        });
        page.addEventListener('submit', function (e) {
            if (!e.target.matches('[data-grupo-filtros], [data-grupo-ir-pagina]')) return;
            e.preventDefault();
            carregar(e.target.closest('[data-grupo-corpo]'), urlDoForm(e.target), true);
        });
        page.addEventListener('change', function (e) {
            if (e.target.matches('[data-grupo-selecionar-pagina]')) {
                e.target.closest('[data-grupo-slot]').querySelectorAll('[data-selecionar-processo]').forEach(function (cb) {
                    cb.checked = e.target.checked;
                });
                page.dispatchEvent(new CustomEvent('acervo:selecao-atualizada'));
            }
        });
        // Nenhum grupo é aberto nem consultado antes da escolha explícita do usuário.
    }

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Banner de progresso — a espera que saiu do modal.
    //
    // Duas esperas, um elemento: a busca por documento rodando na fila (listagem, `data-lote`) e a
    // linha de base do processo recém-assinado (detalhe, `data-ids`). Ambas perguntam a mesma
    // coisa ao servidor — "já chegou?" — e nenhuma das duas rotas custa dinheiro: leem o que já
    // está persistido.
    // ─────────────────────────────────────────────────────────────────────────────────────────

    // 1,5s nas duas esperas porque as duas movem uma STRIP, não um spinner: a 2,5s uma etapa que
    // dura 3s piscaria direto de "aguardando" para "pronto". É leitura de banco + cache, sem
    // chamada externa.
    var BANNER_INTERVALO_MS = 1500;
    var BUSCA_INTERVALO_MS = 1500;

    // A varredura emperrou sem desfecho (worker derrubado no meio, fila parada): o banner para de
    // girar e passa a dizer a verdade. A idade vem do SERVIDOR — relógio de navegador não serve
    // de árbitro. Não cancela nada: a assinatura segue e a varredura volta no próximo ciclo.
    var LINHA_BASE_IDADE_MAX_S = 240;

    // Frase do desfecho da ação (abatimento devolvido, quantos ficaram de fora) que sobrevive aos
    // repintes do poll. Não é estado da espera — é o recibo do que o usuário acabou de fazer.
    var avisoFixado = null;

    // O cartão de espera é do design system desde 2026-09-07 (`<x-progresso-card>`). Este arquivo
    // não conhece mais os ids: pede o handle ao módulo compartilhado e fala pela API dele.
    // Spec: docs/plataforma/design-system/progresso-card.md
    var cartao = null;

    function bannerCartao() {
        if (cartao && cartao.nos && document.body.contains(cartao.nos.card)) return cartao;
        cartao = window.ProgressoCard
            ? window.ProgressoCard.ligar('[data-progresso-card]')
            : null;

        return cartao;
    }

    /**
     * Guarda um desfecho para depois da recarga.
     *
     * Ativar processo obriga a recarregar a lista (a linha precisa aparecer monitorada), e a
     * recarga levaria junto qualquer aviso pintado agora. O que o usuário precisa CONFERIR —
     * o abatimento devolvido, os processos que falharam — atravessa no sessionStorage.
     */
    function guardarAviso(aviso) {
        try {
            sessionStorage.setItem('proc-aviso', JSON.stringify(aviso));
        } catch (e) { /* modo privado: perder o aviso não pode quebrar a ativação */ }
    }

    function mostrarAvisoGuardado() {
        var bruto;

        try {
            bruto = sessionStorage.getItem('proc-aviso');
            sessionStorage.removeItem('proc-aviso');
        } catch (e) { return false; }

        if (!bruto) return false;

        try {
            var aviso = JSON.parse(bruto);

            // O que o usuário precisa CONFERIR fica grudado: o poll repinta o banner quando o
            // estado da espera muda, e sem isto o "Devolvemos R$ 15,00" seria substituído por
            // "Buscando as movimentações…" antes de alguém ler. Dinheiro devolvido em silêncio é
            // promessa não cumprida do ponto de vista de quem pagou.
            avisoFixado = aviso.detalhe || null;
            banner(aviso.titulo, aviso.detalhe, { parado: true, linhas: aviso.linhas || [] });

            return true;
        } catch (e) { return false; }
    }

    /**
     * Mostra o banner. `opcoes.parado` desliga o spinner — banner girando depois de pronto é o
     * mesmo defeito do modal, só que na página.
     *
     * `opcoes.rotulo` e `opcoes.tom` ('ok' | 'atencao') mudam a tarja do topo: espera concluída
     * anunciando "EM ANDAMENTO" logo acima do texto que diz que acabou é a mesma mentira do
     * spinner que não para.
     *
     * `opcoes.acoes` só é honrado com `opcoes.parado` — `atualizar()` (o ramo em curso) não tem
     * onde pendurar ações; nenhum chamador hoje pede link de ação numa espera ainda rodando.
     */
    function banner(titulo, detalhe, opcoes) {
        var c = bannerCartao();
        if (!c || !c.nos) return;

        opcoes = opcoes || {};
        c.nos.card.classList.remove('hidden');

        // O recibo da ação é concatenado, não substituído: o repinte descreve a espera, e a espera
        // não apaga o que já aconteceu ("Devolvemos R$ 15,00" tem de sobreviver ao próximo tique).
        var texto = detalhe || '';
        if (avisoFixado && texto.indexOf(avisoFixado) === -1) {
            texto = texto ? avisoFixado + ' ' + texto : avisoFixado;
        }

        var dados = {
            frase: titulo,
            detalhe: texto,
            achados: opcoes.achados || '',
            linhas: opcoes.linhas || [],
        };

        if (opcoes.parado) {
            if (opcoes.tom === 'atencao') {
                c.falhar({ estado: opcoes.rotulo || 'Concluído', frase: titulo, detalhe: texto,
                           linhas: opcoes.linhas || [], acoes: opcoes.acoes || [] });
            } else {
                c.concluir({ estado: opcoes.rotulo || 'Concluído', frase: titulo, detalhe: texto,
                             achados: opcoes.achados, acoes: opcoes.acoes || [] });
            }

            return;
        }

        dados.estado = opcoes.rotulo || 'Em andamento';
        c.atualizar(dados);
    }

    function pedirJson(url) {
        return fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: leituraAbort?.signal,
        }).then(function (r) {
            if (r.ok === false) { var erro = new Error('HTTP ' + r.status); erro.status = r.status; throw erro; }
            return r.json();
        });
    }

    /**
     * Tira o `(6 de 17)` da frase do job.
     *
     * A posição agora mora na tarja, e o job continua emitindo a mensagem com ela no fim —
     * "Consultando TJAM — Processos do 1º grau (Amazonas) (6 de 17)" com "6 de 17" repetido duas
     * linhas acima lê como defeito de render. A contagem sai da FRASE, não do job: quem emite o
     * progresso também alimenta a tela de consulta, que não tem tarja onde pôr o número.
     */
    function semContagem(texto) {
        return String(texto || '').replace(/\s*\(\d+\s+de\s+\d+\)\s*$/, '');
    }

    /**
     * Desenha a strip de progresso: contador, barra rotulada e um chip por passo.
     *
     * Existe porque spinner sozinho não distingue "no 2º de 3" de "travado" — o usuário fica
     * olhando uma animação sem saber se algo acontece, e cada passo pode levar dezenas de segundos.
     * Estado por posição: o que já passou está pronto, o da vez está em curso, o resto espera.
     *
     * Uma função para as DUAS esperas: na busca cada chip é um tribunal cobrado (`fonte_indice` do
     * job); na linha de base é uma etapa da varredura (`etapa` do `ProgressoVarredura`). O índice
     * vem sempre do backend — nunca é adivinhado aqui.
     *
     * 🔴 **O chip mostra a SIGLA, não o nome por extenso.** O lote #585 marcou 17 tribunais e a
     * versão anterior desenhava "TJAL — Processos do 2º grau (Alagoas)" dezessete vezes: seis
     * fileiras de texto quase idêntico, mais altas que o resto do card, com o tribunal da vez
     * indistinguível dos outros. O nome completo continua no `title`/`aria-label`.
     *
     * 🔴 **Quem está em curso é a CHAVE, não a posição.** A strip lista `fontes_selecionadas` (o
     * que foi cobrado) e o job conta a lista DELE, que não é a mesma: em alvo PJ o `cadastro`
     * grátis entra na frente (`CatalogoFontesAvulsas::fontesExecutaveisPara`), a lista é
     * reordenada por etapa e o que está fora do ar é filtrado antes do laço. Enquanto a posição
     * mandava, o job emitindo "2 de 3" (o 1º tribunal, com a chamada ainda no ar) pintava esse
     * mesmo tribunal de ✓ **consultado** e acendia o seguinte — a strip anunciava como entregue
     * uma chamada PAGA que nem tinha respondido. `opcoes.chave` vem de `fonte_chave`, e sem ela
     * (cache escrito por worker anterior a este contrato) o índice segue valendo.
     *
     * Chave que não está na strip — o `cadastro` injetado — não acende chip nenhum: nenhum
     * tribunal começou, e dizer o contrário seria a mesma mentira, um item adiantada.
     *
     * @param  {Array}   itens  [{chave?, nome, curto?}] na ordem
     * @param  {number}  atual  posição 1-based em curso (0 = nada começou)
     * @param  {number}  pct    barra; null cai na fração de itens concluídos
     * @param  {Object}  opcoes `decorrido` (segundos, medidos no SERVIDOR) para estimar o que
     *                          falta; `chave` da fonte em curso, quando o job a nomeia
     */
    function renderStrip(itens, atual, pct, opcoes) {
        var c = bannerCartao();
        if (!c || !c.nos) return;

        opcoes = opcoes || {};
        atual = parseInt(atual || 0, 10);

        if (!itens || !itens.length) {
            c.atualizar({ unidades: null, contador: null });

            return;
        }

        if (opcoes.chave) {
            var posicao = 0;
            for (var k = 0; k < itens.length; k++) {
                if (itens[k].chave && itens[k].chave === opcoes.chave) { posicao = k + 1; break; }
            }
            atual = posicao;
        }

        var unidades = itens.map(function (f, i) {
            var pos = i + 1;

            return {
                sigla: f.curto || f.nome,
                nome: f.nome,
                estado: atual === 0 ? 'espera' : (pos < atual ? 'pronto' : (pos === atual ? 'agora' : 'espera')),
            };
        });

        // Sem número do job, cai na fração de itens concluídos — nunca volta para trás, porque a UI
        // não tem trava anti-retrocesso.
        var fracao = pct !== null && pct !== undefined
            ? Math.max(0, Math.min(100, parseInt(pct, 10))) / 100
            : Math.max(0, atual - 1) / itens.length;

        var emCurso = atual >= 1 && atual <= itens.length;

        c.atualizar({
            ...(c.nos.card.dataset.ids && c.nos.card.dataset.processosAcompanhamento !== undefined ? {} : { unidades: unidades }),
            fracao: fracao,
            contador: emCurso
                ? { feitos: Math.max(0, atual - 1), total: itens.length,
                    decorrido: parseInt(opcoes.decorrido || 0, 10) }
                : null,
        });
    }

    /** Chips da busca: um por tribunal cobrado, marcado pela CHAVE que o job emitiu. */
    function renderEtapasBusca(fontes, p, decorrido) {
        p = p || {};
        renderStrip(
            fontes,
            p.fonte_indice,
            p.pct === null || p.pct === undefined ? null : p.pct,
            { decorrido: decorrido, chave: p.fonte_chave || null },
        );
    }

    /**
     * Recarrega UMA vez por resultado da espera.
     *
     * A tela foi renderizada antes de o job persistir, então a recarga é inevitável; sem a marca,
     * o poll recarregaria a cada passada seguinte.
     */
    function recarregarUmaVez(marca, processos) {
        // O mesmo processo pode ser consultado novamente nesta aba. Uma marca fixa em '1'
        // bloquearia todas as próximas atualizações até o usuário fechar a sessão.
        var versao = JSON.stringify(processos.map(function (p) {
            return [p.id, p.progresso?.atualizado_em, p.verificado_em, p.movimentacoes];
        }));
        try {
            if (sessionStorage.getItem(marca) === versao) return;
            sessionStorage.setItem(marca, versao);
        } catch (e) { /* modo privado: recarregar mesmo assim é melhor que tela parada */ }

        window.location.reload();
    }

    /** Snapshot por chave e fragmento versionado; somente leituras, inclusive no estado terminal. */
    function acompanharBuscaParcial(loteId, alvo, tab) {
        var page = paginaAtiva;
        var card = document.querySelector('[data-processos-timeline]');
        var corpo = document.getElementById('processos-resultados-corpo');
        var versao = null;
        var falhas = 0;
        var qs = new URLSearchParams(window.location.search || '');
        if (alvo) qs.set('alvo', alvo);
        if (tab) qs.set('tab', tab);
        qs.delete('fragmento');
        var base = '/app/processos/busca/' + loteId;

        function escrever(d) {
            var fontes = d.fontes || [];
            var encerradas = fontes.filter(function (f) { return ['concluida', 'vazio', 'parcial', 'erro', 'indisponivel', 'sem_atualizacao'].includes(f.estado); }).length;
            var sucessos = fontes.filter(function (f) { return ['concluida', 'vazio', 'parcial'].includes(f.estado); }).length;
            var semResposta = fontes.filter(function (f) { return ['erro', 'indisponivel', 'sem_atualizacao'].includes(f.estado); }).length;
            var rede = window.ProcessosAcompanhamento.ligar(card);
            rede.atualizar({
                titulo: d.concluido ? 'Resultados prontos para sua revisão.' : 'A busca avança. Os processos aparecem.',
                estado: d.concluido ? 'Busca encerrada' : 'Consultando tribunais',
                final: !!d.concluido, atencao: !!d.erro || semResposta > 0 || fontes.some(function (f) { return f.estado === 'parcial'; }),
                detalhe: d.concluido
                    ? (d.erro ? 'A busca foi interrompida. Confira o comprovante e as opções de nova tentativa.' : 'Busca encerrada. Confira os estados de cada fonte; uma falha não comprova ausência de processos.')
                    : (d.progresso?.aviso_lento || (d.decorrido_segundos > 240 ? 'A busca continua em segundo plano. Você pode retomar esta página nas buscas recentes.' : 'Você pode abrir os processos disponíveis enquanto a busca continua.')),
                fontes: fontes,
                contador: { feitos: encerradas, total: fontes.length, unidade: 'fontes/graus encerrados', decorrido: d.decorrido_segundos },
                fracao: fontes.length ? encerradas / fontes.length : null,
                resumo: d.encontrados + (d.encontrados === 1 ? ' processo disponível' : ' processos disponíveis') + ' · ' + sucessos + (sucessos === 1 ? ' fonte respondeu' : ' fontes responderam')
                    + (semResposta ? ' · ' + semResposta + ' sem resposta' : '') + (d.vinculo_exato ? '' : ' · recorte pela janela da consulta'),
            });
        }

        async function atualizarLista(d) {
            if (!corpo || !d.versao_resultados || d.versao_resultados === versao) return;
            var dados = new URLSearchParams(qs); dados.set('fragmento', 'processos');
            var resposta = await pedirJson(base + '?' + dados);
            if (!paginaViva() || page !== paginaAtiva) return;
            // O fragmento é só a relação; preservar seleção, foco e posição entre os ticks.
            var selecionados = Array.from(corpo.querySelectorAll('[data-selecionar-processo]:checked')).map(function (c) { return c.dataset.selecionarProcesso; });
            var ativo = document.activeElement;
            var focoId = corpo.contains(ativo) ? ativo.id : null;
            var focoNumero = corpo.contains(ativo) ? ativo.dataset?.selecionarProcesso : null;
            var artigo = corpo.contains(ativo) ? ativo.closest('article') : null;
            var rotuloArtigo = artigo?.getAttribute('aria-label');
            var indiceFoco = artigo ? Array.from(artigo.querySelectorAll('a,button,input,select,summary')).indexOf(ativo) : -1;
            var y = window.scrollY;
            corpo.innerHTML = resposta.html;
            corpo.querySelectorAll('[data-selecionar-processo]').forEach(function (c) { c.checked = selecionados.includes(c.dataset.selecionarProcesso); });
            if (focoId) document.getElementById(focoId)?.focus({ preventScroll: true });
            else if (focoNumero) Array.from(corpo.querySelectorAll('[data-selecionar-processo]')).find(function (c) { return c.dataset.selecionarProcesso === focoNumero; })?.focus({ preventScroll: true });
            else if (rotuloArtigo && indiceFoco >= 0) Array.from(corpo.querySelectorAll('article')).find(function (a) { return a.getAttribute('aria-label') === rotuloArtigo; })?.querySelectorAll('a,button,input,select,summary')[indiceFoco]?.focus({ preventScroll: true });
            window.scrollTo(window.scrollX, y);
            page.dispatchEvent(new Event('acervo:selecao-atualizada'));
            versao = d.versao_resultados;
        }

        async function tick() {
            if (!paginaViva() || page !== paginaAtiva) return;
            try {
                var d = await pedirJson(base + '/status?' + qs);
                if (!paginaViva() || page !== paginaAtiva) return;
                escrever(d);
                await atualizarLista(d);
                falhas = 0;
                if (d.concluido) {
                    var titulo = page.querySelector('header h1'); if (titulo) titulo.textContent = 'Resultados da busca';
                    return;
                }
            } catch (e) {
                if (e.name === 'AbortError' || !paginaViva() || page !== paginaAtiva) return;
                falhas++;
                var mensagem = e.status === 401 ? 'Sua sessão expirou. Entre novamente para retomar esta busca.'
                    : [403, 404].includes(e.status) ? 'Esta busca não está disponível para sua conta.'
                        : 'Sem conexão com o andamento. Seus resultados permanecem salvos. Recarregue a página para retomar.';
                card.toggleAttribute('data-sessao-expirada', e.status === 401);
                window.ProcessosAcompanhamento.ligar(card).falhar({ estado: 'Sem atualização', detalhe: mensagem });
                if ([401, 403, 404].includes(e.status) || falhas >= 5) return;
            }
            agendarLeitura(tick, BUSCA_INTERVALO_MS);
        }
        tick();
    }

    /** Espera da busca por documento nos consumidores anteriores à tela de resultados. */
    function acompanharBusca(loteId, alvo, tab) {
        var paginaDoPoll = paginaAtiva;
        if (document.querySelector('[data-processos-timeline]')) return acompanharBuscaParcial(loteId, alvo, tab);
        // Quanto o acervo desta parte JÁ tinha quando a espera começou. `encontrados` é a contagem
        // total, não o que a busca trouxe: anunciar "1219 processos até agora" enquanto o primeiro
        // tribunal responde seria creditar à consulta um acervo que já estava lá. O que se mostra
        // é a DIFERENÇA, e só quando ela existe.
        var acervoNoInicio = null;

        function achadosAgora(d) {
            var total = parseInt(d.encontrados || 0, 10);

            if (acervoNoInicio === null) {
                acervoNoInicio = total;
                return '';
            }

            var novos = total - acervoNoInicio;

            return novos > 0
                ? '+' + novos + (novos === 1 ? ' processo encontrado' : ' processos encontrados') + ' até agora'
                : '';
        }

        var qs = [];
        if (alvo) qs.push('alvo=' + encodeURIComponent(alvo));
        if (tab) qs.push('tab=' + encodeURIComponent(tab));
        // `/status` explícito: a URI raiz (`/app/processos/busca/{lote}`) é a TELA desde
        // 2026-09-06. Negociar por `Accept` no mesmo endereço não serviria — o SPA busca página
        // com `X-Requested-With: XMLHttpRequest`, exatamente como este poll.
        var url = '/app/processos/busca/' + loteId + '/status' + (qs.length ? '?' + qs.join('&') : '');

        function tick() {
            if (!paginaViva() || paginaDoPoll !== paginaAtiva) return;
            pedirJson(url)
                .then(function (d) {
                    if (!paginaViva() || paginaDoPoll !== paginaAtiva) return;
                    if (!d.concluido) {
                        var achados = achadosAgora(d);

                        renderEtapasBusca(d.fontes, d.progresso, d.decorrido_segundos);

                        // A frase da vez vem do job ("Consultando TJSP 1º Grau (1 de 2)"), e o
                        // aviso de origem lenta junto: dizer que a demora é do órgão é o que evita
                        // o usuário fechar a página achando que travou.
                        if (d.progresso && d.progresso.mensagem) {
                            banner(
                                semContagem(d.progresso.mensagem),
                                d.progresso.aviso_lento || 'Pode deixar esta página aberta, ela se atualiza sozinha.',
                                { achados: achados },
                            );
                        }

                        agendarLeitura(tick, BUSCA_INTERVALO_MS);
                        return;
                    }

                    if (d.erro) {
                        // 🔴 A strip NÃO vira tudo-✓ aqui. Até 2026-09-05 o "todos prontos" era
                        // pintado antes deste ramo, e o desfecho fatal saía com os 17 tribunais
                        // verdes e a barra cheia logo abaixo de "A consulta ao tribunal falhou" —
                        // a mesma mentira do spinner que não parava, e ainda por cima sobre
                        // chamada PAGA. Ela para onde parou; sem progresso no cache, some.
                        if (d.progresso && d.progresso.fonte_indice) {
                            renderEtapasBusca(d.fontes, d.progresso, d.decorrido_segundos);
                        } else {
                            var cErro = bannerCartao();
                            if (cErro) cErro.semMedida();
                        }

                        banner(
                            'A consulta ao tribunal falhou.',
                            'Confira o desfecho e as opções de nova tentativa no comprovante da consulta.',
                            {
                                parado: true,
                                tom: 'atencao',
                                rotulo: 'Sem resposta',
                                acoes: [{ rotulo: 'Ver a consulta', href: '/app/consulta/lote/' + loteId }],
                            },
                        );
                        return;
                    }

                    // Fechou BEM: todos os tribunais viram "pronto" antes de sumir. Deixar a strip
                    // no penúltimo estado sugeriria que a última chamada não terminou.
                    renderEtapasBusca(d.fontes, { fonte_indice: (d.fontes || []).length + 1, pct: 100 }, null);

                    // A tabela foi renderizada ANTES de o job persistir a relação, então uma
                    // recarga é inevitável. Uma só: a marca no sessionStorage é o que impede o
                    // poll de recarregar de novo a cada passada depois que o lote fechou.
                    var marca = 'proc-busca-' + loteId;

                    if (!sessionStorage.getItem(marca)) {
                        sessionStorage.setItem(marca, '1');
                        window.location.reload();
                        return;
                    }

                    // Consulta encerrada: a strip descrevia a espera e não tem mais o que dizer.
                    var cFim = bannerCartao();
                    if (cFim) cFim.semMedida();

                    // `tem_mais_paginas` é o aviso que mais vale: carteira com mais de 25
                    // processos no mesmo tribunal é justamente a que o escritório quer inteira, e
                    // sem esta linha ela desce da tela parecendo completa. Cada página é chamada
                    // PAGA, então continuar é decisão explícita — nunca fan-out automático.
                    banner(
                        d.encontrados + (d.encontrados === 1 ? ' processo encontrado.' : ' processos encontrados.'),
                        d.tem_mais_paginas
                            ? 'O tribunal indicou que há mais processos além desta primeira página, '
                              + 'buscar o restante é uma nova consulta cobrada.'
                            : 'Selecione os que quer acompanhar e confirme no rodapé.',
                        { parado: true, acoes: [{ rotulo: 'Ver a consulta', href: '/app/consulta/lote/' + loteId }] },
                    );
                })
                .catch(function () {
                    if (!paginaViva() || paginaDoPoll !== paginaAtiva) return; agendarLeitura(tick, BUSCA_INTERVALO_MS); });
        }

        tick();
    }

    /**
     * Espera da linha de base: `VarrerProcessosJob` traz as movimentações do processo assinado.
     *
     * É a espera que o usuário encara logo DEPOIS de pagar, então ela mostra as mesmas etapas da
     * busca (assinatura → consultando o tribunal → registrando) e termina por DESFECHO EXPLÍCITO
     * do job, nunca por dedução. Antes a tela inferia "acabou" da contagem de movimentações: uma
     * varredura que voltava sem movimentação nova — desfecho legítimo — deixava o spinner girando
     * até o teto do poll, e o usuário precisava dar F5 para a tela dizer a verdade.
     */
    function acompanharLinhaDeBase(ids) {
        var paginaDoPoll = paginaAtiva;
        var semSinal = 0;

        function etapasDe(d) {
            return (d.etapas || []).map(function (nome) { return { nome: nome }; });
        }

        /**
         * O processo cuja espera vale mostrar: o primeiro que ainda não coletou. Com vários ids
         * (lote), mostrar o mais atrasado é o que impede a strip de dizer "pronto" enquanto ainda
         * falta processo.
         */
        function progressoDaVez(lista) {
            var pendente = lista.find(function (p) { return !p.coletado && p.progresso; });

            return (pendente || lista.find(function (p) { return p.progresso; }) || {}).progresso || null;
        }

        /**
         * Fecha a espera. `opcoes.atual` controla a strip: ausente marca TUDO pronto (desfecho
         * bem-sucedido), um número para a strip na etapa em que a varredura morreu, e `null` não
         * mexe nela. Marcar ✓ numa etapa que não aconteceu — tribunal fora do ar — seria a tela
         * mentindo do mesmo jeito que o spinner eterno mentia.
         */
        function encerrar(etapas, titulo, detalhe, opcoes) {
            opcoes = opcoes || {};
            var ate = opcoes.atual === undefined ? etapas.length + 1 : opcoes.atual;

            if (ate !== null) renderStrip(etapas, ate, opcoes.pct === undefined ? 100 : opcoes.pct);

            banner(titulo, detalhe, Object.assign({ parado: true }, opcoes));

            // Espera encerrada SEM recarga (tribunal fora do ar, interrompida): o "Consultar agora"
            // que a tela desenhou travado (`data-em-andamento`) volta a valer.
            document.querySelectorAll('[data-consultar-agora][data-em-andamento]').forEach(function (b) {
                b.removeAttribute('data-em-andamento');
                b.removeAttribute('aria-disabled');
                b.disabled = false;
                b.classList.remove('cursor-wait');
                b.title = 'Lê a ficha e as movimentações no tribunal agora. Se o tribunal não responder, o valor volta ao saldo.';
                b.textContent = b.dataset.rotulo || 'Consultar Agora';
            });
        }

        function tick() {
            if (!paginaViva() || paginaDoPoll !== paginaAtiva) return;
            pedirJson('/app/processos/status?ids=' + encodeURIComponent(ids))
                .then(function (d) {
                    if (!paginaViva() || paginaDoPoll !== paginaAtiva) return;
                    var lista = d.processos || [];
                    var etapas = etapasDe(d);
                    var p = progressoDaVez(lista);
                    var faltam = lista.filter(function (x) { return !x.coletado; });
                    var rede = bannerCartao();
                    if (rede && rede.mapa) rede.atualizar({ fontes: lista.map(function (x) {
                        var progresso = x.progresso || {};
                        return { chave: String(x.id || x.numero_formatado), curto: x.tribunal_rotulo || 'CNJ',
                            nome: x.tribunal_rotulo || x.numero_formatado || 'Tribunal do processo',
                            estado: x.pausado_motivo === 'cobertura' ? 'indisponivel'
                                : progresso.estado === 'concluido' ? 'concluida'
                                    : progresso.concluido ? 'erro' : progresso.etapa ? 'consultando' : 'aguardando',
                            rotulo: progresso.etapa_label || 'Aguardando a primeira leitura' };
                    }) });

                    if (p) {
                        semSinal = 0;
                        // `idade_segundos` é o decorrido medido no SERVIDOR — o mesmo número que
                        // decide se a varredura emperrou. Serve de ritmo para a estimativa sem
                        // precisar de um segundo relógio.
                        renderStrip(etapas, p.etapa, p.pct, { decorrido: p.idade_segundos });
                    }

                    // Movimentação no banco é o melhor desfecho possível: a tela precisa reaparecer
                    // com a timeline preenchida, e isso só acontece com uma recarga.
                    if (lista.length > 0 && faltam.length === 0 && p?.concluido && p.estado === 'concluido') {
                        renderStrip(etapas, etapas.length + 1, 100);
                        banner('Movimentações coletadas.', 'Atualizando a tela…', { parado: true });
                        recarregarUmaVez('proc-base-' + ids, lista);
                        return;
                    }

                    var pausado = lista.find(function (x) { return x.pausado_motivo === 'cobertura'; });
                    if (pausado) {
                        encerrar(
                            etapas,
                            'O tribunal está fora do ar no momento.',
                            'O monitoramento segue ativo e tentamos de novo automaticamente. '
                                + 'Nada foi cobrado por esta tentativa.',
                            { tom: 'atencao', rotulo: 'Sem resposta', atual: null },
                        );
                        return;
                    }

                    // Desfecho declarado pelo job. `concluido` sem movimentação nova NÃO é falha —
                    // é processo sem publicação no período, e a espera precisa parar do mesmo
                    // jeito que pararia com dez movimentações.
                    if (p && p.concluido) {
                        var ok = p.estado === 'concluido';

                        // A ficha (partes, classe, vara etc.) também é resultado. Zero
                        // movimentações não dispensa atualizar o HTML renderizado antes do job.
                        if (ok) {
                            encerrar(etapas, 'Consulta ao tribunal concluída.', 'Atualizando a tela…');
                            recarregarUmaVez('proc-base-' + ids, lista);
                            return;
                        }

                        encerrar(
                            etapas,
                            ok
                                ? 'Consulta ao tribunal concluída.'
                                : (p.estado === 'indisponivel'
                                    ? 'O tribunal está fora do ar no momento.'
                                    // O tribunal respondeu sem o número: não é "sem resposta".
                                    : (p.estado === 'nao_localizado'
                                        ? 'O tribunal não localizou este processo.'
                                        // Respondeu, mas o número não abriu (outro sistema, em geral).
                                        : (p.estado === 'sem_leitura'
                                            ? 'O tribunal não abriu este processo.'
                                            : 'A consulta ao tribunal foi interrompida.'))),
                            p.mensagem || '',
                            ok
                                ? {}
                                : { tom: 'atencao', rotulo: p.estado === 'nao_localizado' ? 'Não localizado'
                                    : (p.estado === 'sem_leitura' ? 'Não aberto' : 'Sem resposta'), atual: p.etapa, pct: p.pct },
                        );
                        return;
                    }

                    if (p) {
                        // A frase da vez vem do job ("Consultando TJSP · 1º grau…"): dizer que a
                        // demora é do órgão é o que evita o usuário fechar a página achando que
                        // travou — ou clicar de novo achando que o pagamento não pegou.
                        banner(
                            p.etapa_label || 'Consultando o tribunal…',
                            p.mensagem || 'Pode deixar esta página aberta, ela se atualiza sozinha.',
                        );

                        // Varredura emperrada sem desfecho: o worker caiu no meio ou a fila parou.
                        // Continuar girando seria mentir; a página inteira segue utilizável.
                        if ((p.idade_segundos || 0) > LINHA_BASE_IDADE_MAX_S) {
                            encerrar(
                                etapas,
                                'Ainda buscando no tribunal.',
                                'Pode fechar esta página: as movimentações aparecem aqui quando '
                                    + 'você voltar. Nada foi cobrado a mais por esta espera.',
                                { tom: 'atencao', rotulo: 'Continua em segundo plano',
                                    atual: p.etapa, pct: p.pct },
                            );
                            return;
                        }
                    } else if (++semSinal > 40) {
                        // Sem progresso nenhum (cache vencido, varredura antiga): não há o que
                        // acompanhar. Desistir de PERGUNTAR não tira nada do usuário.
                        encerrar(
                            etapas,
                            'Ainda buscando no tribunal.',
                            'Pode fechar esta página, as movimentações aparecem aqui quando você voltar.',
                            { tom: 'atencao', rotulo: 'Continua em segundo plano', atual: null },
                        );
                        return;
                    }

                    agendarLeitura(tick, BANNER_INTERVALO_MS);
                })
                .catch(function (erro) {
                    if (!paginaViva() || paginaDoPoll !== paginaAtiva) return;
                    // Endpoint falhando não pode virar spinner eterno: sem este teto, um 500 no
                    // status deixava a tela girando para sempre.
                    if ([401, 403, 404].includes(erro.status)) {
                        banner('Acompanhamento indisponível.', erro.status === 401
                            ? 'Sua sessão expirou. Entre novamente para retomar o processo.'
                            : 'Este processo não está disponível para sua conta.',
                        { parado: true, tom: 'atencao', rotulo: 'Sem atualização' });
                        return;
                    }
                    if (++semSinal > 40) {
                        banner(
                            'Não foi possível acompanhar a coleta agora.',
                            'O monitoramento segue ativo. Recarregue a página para ver o que já chegou.',
                            { parado: true, tom: 'atencao', rotulo: 'Sem resposta' },
                        );
                        return;
                    }

                    agendarLeitura(tick, BANNER_INTERVALO_MS);
                });
        }

        tick();
    }

    /**
     * @param  {boolean}  houveAviso  o usuário acabou de agir sobre a relação (monitorou em lote).
     */
    function ligarBannerProgresso(houveAviso) {
        // O cartão de espera é do design system: já não tem o id fixo `banner-progresso` — quem
        // o identifica agora é o atributo que o componente sempre carrega no raiz.
        var el = document.querySelector('[data-progresso-card]');
        if (!el || el.__processosProgressoLigado) return;
        el.__processosProgressoLigado = true;
        el.dataset.ligado = '1';

        // Ter um aviso guardado significa que a relação da busca já foi USADA. Reabrir o
        // acompanhamento do lote repintaria "N processos encontrados. Selecione os que quer
        // acompanhar" por cima de "N processos monitorados" — instrução vencida por cima do
        // recibo, mandando o usuário refazer o que ele acabou de fazer.
        if (houveAviso && el.dataset.lote) return;

        if (el.dataset.lote) {
            acompanharBusca(el.dataset.lote, el.dataset.alvo || '', el.dataset.tab || '');
        } else if (el.dataset.ids) {
            acompanharLinhaDeBase(el.dataset.ids);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Seleção em lote — o desfecho da busca por documento.
    // ─────────────────────────────────────────────────────────────────────────────────────────

    function ligarSelecaoEmLote(page, vincularParte) {
        var barra = document.getElementById('barra-lote');
        if (!barra) return;

        var resumo = document.getElementById('barra-lote-resumo');
        var detalhe = document.getElementById('barra-lote-detalhe');
        var confirmar = document.getElementById('barra-lote-confirmar');
        var vincular = document.getElementById('barra-lote-vincular');

        /** Ids dos marcados quando TODOS estão sem cliente; senão null (lote nunca move pasta). */
        function semClienteMarcados() {
            var marcados = Array.prototype.slice.call(page.querySelectorAll('[data-selecionar-processo]:checked'));
            if (!marcados.length || marcados.some(function (cb) { return cb.dataset.parteTipo || !cb.dataset.processoId; })) return null;
            return marcados.map(function (cb) { return cb.dataset.processoId; });
        }

        vincular?.addEventListener('click', function () {
            var ids = semClienteMarcados();
            if (ids && vincularParte) vincularParte(null, { ids: ids });
        });

        // Preço ÚNICO por verificação (2026-08-18). Antes havia uma escada de volume aqui, com o
        // JS repetindo o `unitario()` do servidor para achar a faixa resultante; hoje o unitário
        // não depende da carteira e o total é uma multiplicação. Quem cobra continua sendo o
        // servidor — isto só informa.
        var precoVarredura = Number(barra.dataset.precoVarredura || '0') || 0;
        var varredurasMes = parseInt(barra.dataset.varredurasMes || '30', 10) || 30;
        var jaMonitorados = parseInt(barra.dataset.monitorados || '0', 10) || 0;

        function selecionados() {
            return Array.prototype.slice
                .call(page.querySelectorAll('[data-selecionar-processo]:checked'))
                .map(function (cb) { return cb.dataset.selecionarProcesso; });
        }

        // Sem pasta (27/10/2026): a seleção inclui monitorados (para pôr na pasta), então o preço e
        // o "Monitorar" contam só os marcados SEM monitoramento (`data-monitorado` vazio).
        var organizar = barra.dataset.organizar === '1';

        function paraMonitorar() {
            return Array.prototype.slice
                .call(page.querySelectorAll('[data-selecionar-processo]:checked'))
                .filter(function (cb) { return cb.dataset.monitorado !== '1'; })
                .map(function (cb) { return cb.dataset.selecionarProcesso; });
        }

        function atualizarOrganizar(sel) {
            var n = paraMonitorar().length;
            var custo = n * precoVarredura;
            resumo.textContent = sel.length + (sel.length === 1 ? ' processo selecionado' : ' processos selecionados');
            detalhe.textContent = n === 0
                ? (sel.length === 1 ? 'Já está monitorado.' : 'Todos já estão monitorados.')
                : n + ' sem monitoramento: monitorar sai ' + brl(custo) + ' agora ('
                    + brl(precoVarredura) + ' por verificação, debitado do saldo).';
            if (confirmar && confirmar.dataset.enviando !== '1') {
                confirmar.disabled = n === 0;
                confirmar.textContent = n === 0 ? 'Monitorar' : 'Monitorar ' + n + ' · ' + brl(custo);
            }
        }

        function atualizar() {
            var sel = selecionados();

            if (vincular) vincular.style.display = semClienteMarcados() ? '' : 'none';

            if (!sel.length) {
                barra.classList.add('hidden');
                page.style.paddingBottom = '';
                return;
            }

            barra.classList.remove('hidden');
            // A barra é fixa no rodapé e cobriria a última linha da lista.
            page.style.paddingBottom = ((barra.getBoundingClientRect ? barra.getBoundingClientRect().height : 80) + 16) + 'px';

            if (organizar) { atualizarOrganizar(sel); return; }

            // O número anunciado é o que sai do saldo AGORA — uma verificação por processo. A
            // projeção mensal vem depois e marcada como estimativa: processo novo nasce diário,
            // mas a cadência afrouxa sozinha e a conta real fica abaixo disto.
            var imediato = sel.length * precoVarredura;
            var mensal = imediato * varredurasMes;

            resumo.textContent = sel.length + (sel.length === 1 ? ' processo selecionado' : ' processos selecionados')
                + ' - ' + brl(imediato) + ' agora';

            detalhe.textContent = brl(precoVarredura) + ' por verificação, debitado do saldo. '
                + 'Verificando todo dia dá cerca de ' + brl(mensal) + '/mês; processo parado é '
                + 'verificado menos vezes e custa menos. Você pode parar quando quiser.';
        }

        page.addEventListener('change', function (e) {
            if (e.target.matches('[data-selecionar-processo]')) atualizar();
        });

        page.addEventListener('acervo:selecao-atualizada', atualizar);

        page.addEventListener('change', function (e) {
            if (e.target.id !== 'check-todos-processos') return;
            page.querySelectorAll('[data-selecionar-processo]').forEach(function (cb) {
                cb.checked = e.target.checked;
            });
            atualizar();
        });

        /**
         * Pré-marca os processos que movimentaram sem acompanhamento.
         *
         * Roda quando a lista chega pelo recorte `?filtro=travados` — o banner de oferta manda para
         * lá e o usuário espera achar a seleção pronta. Marcar é TUDO que isto faz: a barra do
         * rodapé aparece com o total e ele desmarca antes de confirmar. Assinar direto daqui seria
         * dois cliques virando centenas de reais por mês, que é a receita do estorno.
         *
         * `data-travadas` já viaja em cada checkbox (contado na mesma query da linha), então a
         * regra de "quem movimentou" não é reimplementada aqui — o servidor continua sendo a fonte.
         */
        function marcarTravados() {
            var marcou = false;

            page.querySelectorAll('[data-selecionar-processo]').forEach(function (cb) {
                if ((parseInt(cb.dataset.travadas || '0', 10) || 0) > 0) {
                    cb.checked = true;
                    marcou = true;
                }
            });

            if (marcou) atualizar();
        }

        // O recorte vem do SERVIDOR (`data-filtro` no container), não de `window.location.search`:
        // na navegação SPA o init da página pode rodar antes do `pushState`, e aí a URL ainda é a
        // anterior — a seleção chegaria vazia exatamente na vez em que o usuário clicou na oferta.
        if (page.dataset.filtro === 'travados') {
            marcarTravados();
        }

        document.getElementById('barra-lote-limpar')?.addEventListener('click', function () {
            page.querySelectorAll('[data-selecionar-processo]').forEach(function (cb) { cb.checked = false; });
            var todos = document.getElementById('check-todos-processos');
            if (todos) todos.checked = false;
            atualizar();
        });

        /**
         * A parte a vincular no lote. Sai do recorte `?alvo=` quando existe; caso contrário é
         * DEDUZIDA da seleção, porque na visão por cliente o usuário pode marcar processos de
         * grupos diferentes — e aí não há uma parte só a afirmar.
         *
         * Seleção mista ou com processo sem vínculo devolve null: mandar o cliente do primeiro
         * marcado vincularia os outros à parte errada, e vínculo errado num produto de prazo é o
         * defeito que faz o aviso chegar ao advogado errado. O servidor só preenche vínculo vazio
         * (`??=`), então null nunca desfaz o que já existe.
         */
        function alvoDaSelecao() {
            if (barra.dataset.alvoTipo) {
                return { tipo: barra.dataset.alvoTipo, id: barra.dataset.alvoId };
            }

            var marcados = Array.prototype.slice.call(
                page.querySelectorAll('[data-selecionar-processo]:checked'),
            );
            var alvo = null;

            for (var i = 0; i < marcados.length; i++) {
                var tipo = marcados[i].dataset.parteTipo || '';
                var id = marcados[i].dataset.parteId || '';

                if (!tipo || !id) return null;
                if (alvo === null) { alvo = { tipo: tipo, id: id }; continue; }
                if (alvo.tipo !== tipo || alvo.id !== id) return null;
            }

            return alvo;
        }

        confirmar?.addEventListener('click', function () {
            var numeros = organizar ? paraMonitorar() : selecionados();
            if (!numeros.length) return;

            var rotulo = confirmar.textContent;
            confirmar.disabled = true;
            confirmar.dataset.enviando = '1';
            confirmar.textContent = 'Ativando…';

            var alvo = alvoDaSelecao();

            post('/app/processos/monitorar-lote', {
                numeros: numeros,
                periodo: document.getElementById('barra-lote-periodo').value || null,
                cliente_id: alvo && alvo.tipo === 'cliente' ? alvo.id : null,
                participante_id: alvo && alvo.tipo === 'participante' ? alvo.id : null,
            })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok || !res.d.ok) {
                        banner(
                            'Não foi possível monitorar os processos selecionados.',
                            res.d.erro || '',
                            { parado: true, tom: 'atencao', rotulo: 'Não concluído' },
                        );
                        confirmar.disabled = false;
                        confirmar.textContent = rotulo;
                        delete confirmar.dataset.enviando;
                        return;
                    }

                    // Falha individual não aborta o lote — mas o usuário precisa saber QUAL ficou
                    // de fora, senão sai da tela achando que assinou todos. E o abatimento da
                    // busca precisa ser VISTO: promessa de devolução que ninguém confere não vale
                    // como promessa. Os dois atravessam a recarga (a lista precisa reaparecer com
                    // as linhas monitoradas) em vez de morrer num `alert()`.
                    var titulo = res.d.ativados
                        + (res.d.ativados === 1 ? ' processo monitorado.' : ' processos monitorados.');
                    var detalhe = res.d.abatido > 0
                        ? 'Devolvemos ' + brl(res.d.abatido) + ' da busca ao seu saldo.'
                        : '';
                    var linhas = (res.d.falhas || []).map(function (f) {
                        return f.numero + ' - ' + f.erro;
                    });

                    if (linhas.length) {
                        detalhe = (detalhe ? detalhe + ' ' : '') + 'Não foi possível monitorar:';
                    }

                    guardarAviso({ titulo: titulo, detalhe: detalhe, linhas: linhas });
                    irPara(window.location.pathname + window.location.search);
                })
                .catch(function () {
                    confirmar.disabled = false;
                    confirmar.textContent = rotulo;
                    delete confirmar.dataset.enviando;
                });
        });

        atualizar();
    }

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Busca por CPF/CNPJ.
    //
    // A consulta em si NÃO tem endpoint próprio: é o motor à la carte do painel de consulta
    // (`/app/consulta/nova/alvo/resolver` + `/app/consulta/nova/fontes/executar`), porque é
    // chamada paga ao provedor e um segundo caminho de cobrança seria a pior duplicação possível.
    // Daqui saem só o alvo, a espera e a aterrissagem na listagem filtrada pela parte.
    // ─────────────────────────────────────────────────────────────────────────────────────────

    function ligarBuscaPorDocumento(page) {
        var modal = document.getElementById('modal-busca-documento');
        if (!modal) return;

        var tabId = null;
        var pedidoBusca = null;

        var abrir = document.getElementById('btn-buscar-documento');
        var campo = document.getElementById('input-documento-busca');
        var feedback = document.getElementById('feedback-documento');
        var confirmar = document.getElementById('btn-confirmar-busca');
        var custo = document.getElementById('custo-busca');
        var cota = document.getElementById('cota-busca');
        var recalcular = document.getElementById('recalcular-custo-busca');
        var cotacaoChave = null, cotacao = null, cotacaoErro = '', cotacaoSeq = 0, cotacaoTimer;
        var blocoAssoc = document.getElementById('bloco-associacao-busca');
        var selAssoc = document.getElementById('select-associacao-busca');
        var selCliente = document.getElementById('select-cliente-busca');
        var inputNome = document.getElementById('input-nome-busca');
        var blocoFinalidade = document.getElementById('bloco-finalidade-busca');
        var inputFinalidade = document.getElementById('input-finalidade-busca');
        var statusNomeEl = document.getElementById('status-nome-busca');
        var checkTodas = document.getElementById('check-todas-fontes');
        var contagem = document.getElementById('contagem-fontes');
        var resumoFontes = document.getElementById('resumo-fontes-busca');
        var filtroTribunais = document.getElementById('filtro-tribunais-busca');
        var somenteSelecionados = document.getElementById('somente-selecionados-busca');
        var statusFiltroTribunais = document.getElementById('status-filtro-tribunais');
        var vazioFiltroTribunais = document.getElementById('vazio-filtro-tribunais');
        var cardIdent = document.getElementById('identidade-busca');
        var identMarca = document.getElementById('identidade-marca');
        var identNome = document.getElementById('identidade-nome');
        var identOrigem = document.getElementById('identidade-origem');
        var identSelo = document.getElementById('identidade-selo');
        var caixaAlvos = document.getElementById('alvos-busca');

        // Enquanto false, a seleção padrão (todos os tribunais) se reimpõe a cada filtro por tipo
        // de pessoa. Vira true no primeiro clique em checkbox de fonte (ou no "todos"), e também
        // ao restaurar uma escolha guardada — restaurar É a escolha do usuário.
        var fontesTocadas = false;

        // Enquanto a busca está em voo o rótulo do botão é "Buscando…"; `atualizar()` não pode
        // sobrescrevê-lo (a identificação em voo chama `atualizar` depois do clique).
        var enviando = false;
        var rotuloConfirmar = 'Buscar processos';

        /**
         * Onde a escolha de tribunais sobrevive entre aberturas do modal.
         *
         * 🔴 Guarda as EXCLUSÕES, não a seleção. O padrão do produto é o acervo INTEIRO da parte
         * (uma relação parcial que parece completa é o pior desfecho de uma busca), então tribunal
         * novo no catálogo tem de entrar marcado — com a lista de marcados ele ficaria de fora em
         * silêncio por não constar de uma escolha antiga.
         *
         * Existe porque o reset a cada abertura custou dinheiro: no lote #591 (2026-09-06) o
         * usuário desmarcou 15 tribunais numa abertura, navegou pelo SPA, reabriu o modal e a
         * seleção voltou aos 17 sem aviso — a busca saiu nos 17. A lista rola (272px de caixa para
         * 765px de conteúdo, 3 linhas visíveis com o bloco de associação aberto), então o que foi
         * remarcado embaixo da dobra não está na tela na hora do clique.
         */
        var TRIBUNAIS_FORA = 'processos:busca:tribunais-fora';

        function exclusoesGuardadas() {
            try {
                var cru = JSON.parse(localStorage.getItem(TRIBUNAIS_FORA) || 'null');

                return Array.isArray(cru) ? cru.filter(function (c) { return typeof c === 'string'; }) : null;
            } catch (e) {
                // Modo privado, storage bloqueado ou lixo gravado: a escolha só não sobrevive à
                // reabertura. Nunca derruba o modal.
                return null;
            }
        }

        /** Grava exclusões entre fontes compatíveis, inclusive as ocultas pelo filtro visual.
         * Fontes incompatíveis foram desmarcadas pelo tipo de pessoa, não pelo usuário. */
        function guardarExclusoes() {
            try {
                localStorage.setItem(TRIBUNAIS_FORA, JSON.stringify(
                    linhasDeFonte()
                        .filter(function (l) { return !l.classList.contains('hidden'); })
                        .filter(function (l) { return !l.querySelector('[data-fonte-busca]').checked; })
                        .map(function (l) { return l.dataset.fonteLinha; })
                ));
            } catch (e) { /* idem: guardar é conveniência, não pode quebrar a busca */ }
        }

        // Identificação da parte enquanto se digita. `identSeq` invalida resposta em voo — o
        // documento muda a cada tecla e a resposta do 13º dígito chega depois da do 14º.
        var identSeq = 0;
        var identTimer = null;
        var identDoc = null;
        var identEstado = null;

        function digitos() {
            return campo.value.replace(/\D/g, '');
        }

        function documentoCompleto() {
            var d = digitos().length;
            return d === 11 || d === 14;
        }

        function linhasDeFonte() {
            return Array.prototype.slice.call(modal.querySelectorAll('[data-fonte-linha]'));
        }

        // A classe .hidden é reservada à compatibilidade PF/PJ. O atributo hidden
        // só filtra a apresentação: não entra no custo, envio ou persistência da seleção.
        function filtrarTribunais() {
            var termo = dobrarTexto(filtroTribunais ? filtroTribunais.value : '').trim();
            var soMarcadas = somenteSelecionados && somenteSelecionados.checked;
            var exibidas = 0;
            var selecionadasFora = 0;

            linhasDeFonte().forEach(function (linha) {
                var compativel = !linha.classList.contains('hidden');
                var marcada = linha.querySelector('[data-fonte-busca]').checked;
                var corresponde = dobrarTexto(linha.dataset.nomeTribunal || '').indexOf(termo) !== -1;
                linha.hidden = !corresponde || (soMarcadas && !marcada);
                if (compativel && !linha.hidden) exibidas++;
                if (compativel && linha.hidden && marcada) selecionadasFora++;
            });

            if (statusFiltroTribunais) {
                statusFiltroTribunais.textContent = exibidas + (exibidas === 1 ? ' fonte/grau exibida' : ' fontes/graus exibidos')
                    + (selecionadasFora ? ' · ' + selecionadasFora
                        + (selecionadasFora === 1 ? ' selecionado fora do filtro, incluído no total'
                            : ' selecionados fora do filtro, incluídos no total') : '');
            }
            if (vazioFiltroTribunais) vazioFiltroTribunais.classList.toggle('hidden', exibidas > 0);
        }

        function fontesMarcadas() {
            return linhasDeFonte()
                .filter(function (l) { return !l.classList.contains('hidden'); })
                .map(function (l) { return l.querySelector('[data-fonte-busca]'); })
                .filter(function (cb) { return cb && cb.checked; });
        }

        // Fonte que não atende o tipo de pessoa digitado some da lista em vez de recusar depois do
        // clique: consultar PF numa fonte só-PJ gastaria a chamada para devolver nada.
        //
        // A seleção padrão é TUDO marcado (a blade já nasce assim). Como esconder uma linha a
        // desmarca, sem religar ao reaparecer a troca CPF→CNPJ deixava a lista inteira em branco:
        // o usuário via "escolha ao menos um tribunal" logo depois de não ter escolhido nada.
        // `fontesTocadas` é a fronteira — assim que o usuário mexe num checkbox, a escolha é dele
        // e o padrão para de se reimpor.
        function filtrarPorTipoPessoa() {
            var tipo = digitos().length === 11 ? 'PF' : (digitos().length === 14 ? 'PJ' : null);

            linhasDeFonte().forEach(function (linha) {
                var aceita = (linha.dataset.tiposPessoa || '').split(',');
                var serve = tipo === null || aceita.indexOf(tipo) !== -1;
                var cb = linha.querySelector('[data-fonte-busca]');

                linha.classList.toggle('hidden', !serve);

                // Linha escondida NUNCA vai marcada: `fontesMarcadas()` já a ignora, mas deixá-la
                // marcada faria o custo do rodapé cobrar um tribunal que não será consultado.
                if (!serve) cb.checked = false;
                else if (!fontesTocadas) cb.checked = true;
            });
        }

        // Tons da ficha da parte. Cor por VALOR de token, nunca por classe Tailwind de cor: o
        // v4 compila cor de classe em `oklch()` e ela não pinta em todo browser (regra dura do
        // design system).
        var TONS_FICHA = {
            carregando: { bg: 'var(--ui-surface-muted)', borda: 'var(--ui-border-soft)', marca: 'var(--ui-text-faint)', texto: 'var(--ui-text-muted)' },
            existente: { bg: 'var(--ui-tint-green-bg)', borda: 'var(--ui-tint-green-border)', marca: 'var(--ui-tint-green-text)', texto: 'var(--ui-text)' },
            novo: { bg: 'var(--ui-tint-action-bg)', borda: 'var(--ui-tint-action-border)', marca: 'var(--ui-action)', texto: 'var(--ui-text)' },
            aviso: { bg: 'var(--ui-tint-amber-bg)', borda: 'var(--ui-tint-amber-border)', marca: 'var(--ui-tint-amber-text)', texto: 'var(--ui-tint-amber-text)' },
        };

        /** Pinta a ficha da parte. `estado` nulo esconde a caixa inteira. */
        function ficha(estado, nome, origem, selo) {
            if (!cardIdent) return;

            identEstado = estado;

            if (!estado) {
                cardIdent.classList.add('hidden');
                return;
            }

            var t = TONS_FICHA[estado] || TONS_FICHA.carregando;

            cardIdent.classList.remove('hidden');
            cardIdent.style.border = '1px solid ' + t.borda;
            cardIdent.style.backgroundColor = t.bg;
            identMarca.style.backgroundColor = t.marca;
            identNome.textContent = nome || '';
            identNome.style.color = t.texto;
            identOrigem.textContent = origem || '';
            identOrigem.classList.toggle('hidden', !origem);
            identSelo.textContent = selo || '';
            identSelo.classList.toggle('hidden', !selo);

            if (selo) {
                identSelo.style.backgroundColor = 'var(--ui-surface)';
                identSelo.style.border = '1px solid ' + t.borda;
                identSelo.style.color = t.marca;
            }
        }

        /** Linha de estado do campo de nome, dentro do bloco de arquivamento. */
        function statusNome(texto, tom) {
            if (!statusNomeEl) return;

            statusNomeEl.textContent = texto || '';
            statusNomeEl.style.color = tom === 'ok' ? 'var(--ui-tint-green-text)'
                : (tom === 'aviso' ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)');
            statusNomeEl.classList.toggle('hidden', !texto);
        }

        // Usa o MESMO preview do checkout: aplica franquia por fonte × alvo sem reservar cota
        // nem executar fontes. Respostas de seleção/documento anteriores nunca liberam o CTA.
        function cotar(chave, fontes, documento, seq) {
            post('/app/consulta/nova/fontes/calcular-custo', {
                fontes: fontes, quantidade: 1,
                dados_pf: [{ documento: documento, tipo_pessoa: documento.length === 11 ? 'PF' : 'PJ' }],
            }).then(function (r) {
                return r.json().then(function (d) {
                    if (!r.ok || !d.success || typeof d.custo_total_reais !== 'number' || !Number.isFinite(d.custo_total_reais) || d.custo_total_reais < 0 || d.preco_estimado) {
                        throw new Error(d.error || 'Não foi possível confirmar o valor da busca.');
                    }
                    return d;
                });
            }).then(function (d) {
                if (seq !== cotacaoSeq || chave !== cotacaoChave || !paginaViva() || page !== paginaAtiva) return;
                cotacao = d;
                atualizar();
            }).catch(function (e) {
                if (seq !== cotacaoSeq || !paginaViva() || page !== paginaAtiva) return;
                cotacaoErro = e.name === 'AbortError' ? '' : e.message || 'Não foi possível confirmar o valor da busca.';
                atualizar();
            });
        }

        recalcular?.addEventListener('click', function () { cotacaoChave = null; atualizar(); });

        function atualizar() {
            filtrarPorTipoPessoa();

            var servem = linhasDeFonte().filter(function (l) { return !l.classList.contains('hidden'); });
            var marcadas = fontesMarcadas();
            var fontes = marcadas.map(function (cb) { return cb.dataset.fonteBusca; });
            var chave = documentoCompleto() && fontes.length ? JSON.stringify([digitos(), fontes]) : '';
            if (chave !== cotacaoChave) {
                cotacaoChave = chave;
                cotacao = null;
                cotacaoErro = '';
                clearTimeout(cotacaoTimer);
                var seq = ++cotacaoSeq;
                if (chave) cotacaoTimer = agendarLeitura(function () { cotar(chave, fontes, JSON.parse(chave)[0], seq); }, 180);
            }
            var total = cotacao ? cotacao.custo_total_reais : 0;
            custo.textContent = cotacao ? brl(total) : (chave ? '-' : brl(0));
            confirmar.disabled = !chave || !cotacao || enviando;
            var cobertas = cotacao?.franquia_celulas_cobertas || 0;
            // Preço único: 1 da cota a cada 5 tribunais do alvo (16/12/2026; antes a busca inteira gastava 1).
            var unidadesCota = cotacao?.franquia_unidades ?? null;
            var textoCota = unidadesCota !== null
                ? 'Usa ' + unidadesCota + ' da cota do plano. '
                : cobertas + (cobertas === 1 ? ' fonte coberta' : ' fontes cobertas') + ' pela cota. ';
            if (cota) cota.textContent = cotacaoErro || (cotacao
                ? (cobertas > 0 ? textoCota : 'Seleção fora da cota disponível. ') + (total > 0 ? 'Valor restante debitado do saldo.' : 'Sem débito de saldo nesta busca.')
                    + (cotacao.piso_busca_aplicado ? ' Inclui o valor mínimo por busca de processos.' : '')
                : (chave ? 'Aplicando as condições e a cota do seu plano…' : 'Informe o documento para calcular com a cota do seu plano.'));
            recalcular?.classList.toggle('hidden', !cotacaoErro);

            // O botão diz o COMPROMISSO, não a categoria: "Buscar processos" saía idêntico com 2 e
            // com 17 tribunais marcados. Como a lista rola e o rodapé fica abaixo da dobra em
            // modal alto (documento novo abre o bloco de associação), o número no próprio botão é
            // a última chance de ver o tamanho do que se está comprando.
            rotuloConfirmar = marcadas.length
                ? 'Buscar em ' + marcadas.length + (marcadas.length === 1 ? ' fonte/grau' : ' fontes/graus')
                    + (total > 0 ? ' · ' + brl(total) : '')
                : 'Buscar processos';

            if (! enviando) confirmar.textContent = rotuloConfirmar;

            // O "todos" é ESPELHO da lista, nunca um estado próprio: quem desmarca o último
            // tribunal na mão precisa ver o mestre desmarcar junto, senão clicar nele não faz
            // nada visível (ele já estava "marcado") e a lista fica sem volta.
            if (checkTodas) {
                checkTodas.checked = servem.length > 0 && marcadas.length === servem.length;
                checkTodas.indeterminate = marcadas.length > 0 && marcadas.length < servem.length;
                checkTodas.disabled = servem.length === 0;
            }

            if (contagem) {
                contagem.textContent = servem.length
                    ? marcadas.length + ' de ' + servem.length
                    : 'nenhum disponível';
            }

            // No rodapé o número acompanha o dinheiro: "R$ 2,00" sozinho não diz se são dois
            // tribunais a R$ 1,00 ou um a R$ 2,00.
            if (resumoFontes) {
                resumoFontes.textContent = marcadas.length
                    ? ' · ' + marcadas.length + (marcadas.length === 1 ? ' fonte/grau' : ' fontes/graus')
                    : '';
            }

            // Estado sempre visível: sem isto, o botão desabilitado não explica o que falta.
            // Campo com NOME escrito não conta dígitos: "Loja 24" diria "faltam 9 dígitos" para
            // quem está usando a lista e não digitou documento nenhum.
            if (!digitos().length || !pareceDocumento(campo.value)) {
                feedback.textContent = 'O tribunal devolve os processos em que esse documento figura como parte.';
                feedback.style.color = 'var(--ui-text-muted)';
            } else if (!documentoCompleto()) {
                var faltam = (digitos().length < 11 ? 11 : 14) - digitos().length;
                feedback.textContent = 'Faltam ' + faltam + ' dígito' + (faltam === 1 ? '' : 's') + '.';
                feedback.style.color = 'var(--ui-text-muted)';
            } else if (!servem.length) {
                // Nenhuma fonte atende este TIPO de pessoa (o gate de PF é por fonte, e uma origem
                // pode ser pausada a qualquer momento). Mandar "escolha um tribunal" quando não há
                // nenhum para escolher culpa o usuário por um limite nosso.
                feedback.textContent = digitos().length === 11
                    ? 'Ainda não buscamos por CPF nos tribunais que atendemos, só por CNPJ.'
                    : 'Nenhum tribunal disponível para este documento no momento.';
                feedback.style.color = 'var(--ui-tint-amber-text)';
            } else if (!marcadas.length) {
                feedback.textContent = 'Escolha ao menos um tribunal onde procurar.';
                feedback.style.color = 'var(--ui-tint-amber-text)';
            } else if (identDoc === digitos() && (identEstado === 'existente' || identEstado === 'novo')) {
                // A ficha logo acima já mostra o NOME da parte; repetir "CNPJ válido para busca"
                // embaixo dela é dizer duas vezes a mesma coisa, e a segunda diz menos.
                feedback.textContent = '';
                feedback.style.color = 'var(--ui-text-muted)';
            } else {
                feedback.textContent = digitos().length === 11 ? 'CPF válido para busca.' : 'CNPJ válido para busca.';
                feedback.style.color = 'var(--ui-tint-green-text)';
            }

            filtrarTribunais();

            // Finalidade só é exigida ao CRIAR cadastro de pessoa física (LGPD art. 11, II, d).
            blocoFinalidade.classList.toggle('hidden', digitos().length !== 11);
        }

        // ─────────────────────────────────────────────────────────────────────────────────────
        // Identificar a parte ENQUANTO se digita (mesmo prefill de /app/consultas).
        //
        // São duas perguntas, e as duas eram respondidas tarde demais:
        //
        //  1. **De quem é este documento?** A busca é chamada PAGA ao tribunal, e saía sabendo
        //     apenas 14 dígitos. Um dígito trocado só aparecia na tela de resultado vazia — com o
        //     dinheiro já gasto num CNPJ que o usuário nem queria.
        //  2. **Ele já está na base?** Descobrir que não exigia clicar em "Buscar", tomar o erro
        //     "escolha onde arquivar e busque de novo" e clicar outra vez.
        //
        // As duas chamadas são de LEITURA e não custam nada: `resolverAlvo` sem `associacao` é
        // peek (o servidor devolve `requer_associacao` e não cria nada — comentário no
        // `ConsultaController`), e o prefill de PJ lê a razão social de graça pela Minha Receita.
        // Para PF ele só devolve o que a conta JÁ conhece; a descoberta paga de CPF não é
        // oferecida aqui — quem quer aquilo passa pelo painel de consulta, que cobra explicitamente.
        // ─────────────────────────────────────────────────────────────────────────────────────

        /** Traz o nome de graça e joga no campo de cadastro (sem sobrescrever o que foi digitado). */
        function preencherNome(doc, seq) {
            var ehPf = doc.length === 11;

            // Sem nome, a ficha não pode ficar em "Buscando a razão social…" para sempre — esse
            // título é estado de espera, e espera que não termina lê como travamento.
            function semNome() {
                ficha('novo', 'Documento ainda não cadastrado',
                    'Ainda não está na sua base, diga abaixo onde arquivar.', 'Novo');
            }

            statusNome(ehPf
                ? 'Verificando dados já conhecidos nesta conta…'
                : 'Buscando a razão social gratuitamente…');

            post('/app/consulta/nova/alvo/prefill', { documento: doc })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (seq !== identSeq) return;

                    if (!res.ok || !res.d.success) {
                        semNome();
                        statusNome('Não foi possível preencher agora. Informe o nome manualmente.', 'aviso');
                        return;
                    }

                    if (res.d.status === 'preenchido' && res.d.nome) {
                        // Nunca sobrescreve o que o usuário já digitou: o nome fantasia que ele
                        // escolheu vale mais que a razão social da Receita.
                        if (!inputNome.value.trim()) inputNome.value = res.d.nome;
                        statusNome(res.d.origem || 'Nome preenchido automaticamente.', 'ok');
                        ficha('novo', res.d.nome, 'Ainda não está na sua base, diga abaixo onde arquivar.', 'Novo');
                        return;
                    }

                    semNome();
                    statusNome(ehPf
                        ? 'Nome ainda não conhecido nesta conta. Informe manualmente.'
                        : 'Razão social não localizada agora. Informe manualmente.', 'aviso');
                })
                .catch(function () {
                    if (seq !== identSeq) return;
                    semNome();
                    statusNome('Não foi possível preencher agora. Informe o nome manualmente.', 'aviso');
                });
        }

        function identificar(doc) {
            var seq = ++identSeq;

            ficha('carregando', 'Identificando a parte…', 'Consulta gratuita, nada é cobrado até você clicar em buscar.');

            post('/app/consulta/nova/alvo/resolver', { documento: doc })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (seq !== identSeq) return;
                    identDoc = doc;

                    if (!res.ok || !res.d.success) {
                        // Identificar é conveniência: falha aqui não pode travar a busca, que é o
                        // que o usuário veio fazer. O servidor recusa de novo na hora do clique.
                        ficha('aviso', 'Não foi possível identificar agora.',
                            res.d.error || 'Você pode buscar assim mesmo.');
                        return;
                    }

                    if (res.d.status === 'existente') {
                        alvosSeq++;
                        fecharAlvos();
                        blocoAssoc.classList.add('hidden');
                        statusNome('');
                        ficha('existente', res.d.nome || mascaraDocumento(doc),
                            res.d.tipo === 'cliente'
                                ? 'Cliente da sua carteira.'
                                : 'Participante já cadastrado nesta conta.',
                            'Na sua base');
                        atualizar();
                        return;
                    }

                    blocoAssoc.classList.remove('hidden');
                    // O documento já está no campo logo acima: repeti-lo aqui não informa nada. O
                    // título é o ESTADO enquanto o nome não chega, e vira o nome quando chega.
                    ficha('novo', doc.length === 14 ? 'Buscando a razão social…' : 'Documento ainda não cadastrado',
                        'Ainda não está na sua base, diga abaixo onde arquivar.', 'Novo');
                    atualizar();
                    preencherNome(doc, seq);
                })
                .catch(function () {
                    if (seq !== identSeq) return;
                    ficha('aviso', 'Não foi possível identificar agora.', 'Você pode buscar assim mesmo.');
                });
        }

        /** Agenda a identificação do que está no campo. Debounce porque o campo é digitado. */
        function agendarIdentificacao() {
            clearTimeout(identTimer);

            var doc = digitos();

            // Documento diferente do que a ficha descreve: o que foi resolvido antes (inclusive o
            // nome já preenchido) pertence a OUTRA parte e não pode sobreviver à troca.
            if (doc !== identDoc) {
                identSeq++;
                identDoc = null;
                blocoAssoc.classList.add('hidden');
                inputNome.value = '';
                statusNome('');
            }

            if (!documentoCompleto()) {
                ficha(null);
                return;
            }

            identTimer = agendarLeitura(function () { identificar(doc); }, 350);
        }

        // ─────────────────────────────────────────────────────────────────────────────────────
        // Seletor de alvos da base (passo 1).
        //
        // A busca nasceu como campo CEGO: 14 dígitos e nada mais. Só que o caso comum não é um
        // CNPJ solto — é "os processos do meu cliente", e para endereçá-lo o usuário tinha de sair
        // daqui, abrir /app/clientes e copiar o documento de alguém que já está cadastrado nesta
        // conta. O campo passou a aceitar NOME e a filtrar a base enquanto se digita; o caminho do
        // documento de fora segue idêntico, inclusive o bloco de arquivamento e a finalidade LGPD.
        //
        // 🔴 Os dados vêm dos endpoints do PAINEL DE CONSULTA, não de uma rota nova — mesma razão
        // pela qual a busca paga reusa `alvo/resolver` + `fontes/executar`: uma segunda listagem
        // de alvos divergiria da primeira no dia em que uma das duas ganhasse um filtro. O
        // acoplamento está trancado por `tests/Feature/Monitoramento/BuscaAlvosDaBaseTest.php`,
        // porque um gate novo naquele grupo de rotas deixaria esta lista vazia SEM erro visível.
        // ─────────────────────────────────────────────────────────────────────────────────────

        var ALVOS_MAX = 30;
        var alvosTimer = null;
        var alvosSeq = 0;
        var alvosAberto = false;
        var alvosLinhas = [];
        var alvosMarcado = -1;
        // Primeira página (sem termo), para a lista abrir no foco sem ir à rede de novo. Zerado a
        // cada abertura do modal: a carteira pode ter crescido desde a busca anterior.
        var alvosBase = null;

        function get(url) {
            return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .catch(function () { return null; });
        }

        /** O que está escrito é documento (dígitos e pontuação de máscara) ou nome? */
        function pareceDocumento(texto) {
            return /^[\d.\-/\s]*$/.test(texto || '');
        }

        /** Monoespaçada só para documento: razão social em mono fica larga demais para os 300px
         *  da coluna e quebra em três linhas. */
        function aplicarFonteDoCampo() {
            var doc = pareceDocumento(campo.value) && /\d/.test(campo.value);

            campo.classList.toggle('font-mono', doc);
            campo.classList.toggle('tracking-wide', doc);
        }

        // Minúsculas SEM acento preservando o COMPRIMENTO (1 char vira 1 char): o realce marca
        // posições da string original, então normalizar encurtando desalinharia as marcas.
        function dobrarTexto(v) {
            return String(v == null ? '' : v).toLowerCase()
                .replace(/[áàâãäå]/g, 'a').replace(/[éèêë]/g, 'e').replace(/[íìîï]/g, 'i')
                .replace(/[óòôõö]/g, 'o').replace(/[úùûü]/g, 'u')
                .replace(/[ç]/g, 'c').replace(/[ñ]/g, 'n');
        }

        /**
         * Escreve `texto` em `destino` marcando o que casa com `termo`.
         *
         * Por nós de DOM, nunca por innerHTML: razão social é conteúdo que o próprio usuário
         * cadastrou (ou que veio de nota fiscal de terceiro) e não passa por escape em lugar
         * nenhum deste caminho.
         */
        function escreverComRealce(destino, texto, termo) {
            destino.textContent = '';

            var original = String(texto || '');
            var termos = String(termo || '').trim().split(/[\s,;]+/)
                .filter(function (t) { return t.length >= 2; });

            if (!original) return;

            if (!termos.length) {
                destino.textContent = original;
                return;
            }

            var base = dobrarTexto(original);
            var faixas = [];

            termos.forEach(function (t) {
                var alvo = dobrarTexto(t);
                var de = base.indexOf(alvo);

                while (de !== -1) {
                    faixas.push([de, de + alvo.length]);
                    de = base.indexOf(alvo, de + alvo.length);
                }
            });

            if (!faixas.length) {
                destino.textContent = original;
                return;
            }

            faixas.sort(function (a, b) { return a[0] - b[0]; });

            var unidas = [faixas[0]];

            faixas.slice(1).forEach(function (f) {
                var ultima = unidas[unidas.length - 1];

                if (f[0] <= ultima[1]) ultima[1] = Math.max(ultima[1], f[1]);
                else unidas.push(f);
            });

            var cursor = 0;

            unidas.forEach(function (f) {
                if (f[0] > cursor) destino.appendChild(document.createTextNode(original.slice(cursor, f[0])));

                var marca = document.createElement('mark');

                marca.textContent = original.slice(f[0], f[1]);
                destino.appendChild(marca);
                cursor = f[1];
            });

            if (cursor < original.length) destino.appendChild(document.createTextNode(original.slice(cursor)));
        }

        /** As duas respostas viram UMA lista. Ordem: empresa própria, clientes, participantes. */
        function normalizarAlvos(clientes, participantes) {
            var linhasCliente = (clientes || []).map(function (c) {
                return {
                    tipo: 'cliente',
                    propria: c.is_empresa_propria === true,
                    nome: c.razao_social || c.nome || c.nome_fantasia || '',
                    documento: String(c.documento || '').replace(/\D/g, ''),
                    // A empresa própria É o dono da conta (mesmo `user_id`, cadastro separado só
                    // para carregar CNPJ/IE): chamá-la de "Cliente" faz o usuário procurar quem
                    // seria esse cliente. Mesmo rótulo do seletor de /app/consultas.
                    rotulo: c.is_empresa_propria ? 'Sua empresa' : 'Cliente',
                    vinculo: '',
                    vinculoPropria: false,
                };
            });

            // O endpoint ordena por razão social, então a empresa própria cairia no meio do
            // alfabeto — e ela é o alvo mais provável de quem busca processo do próprio escritório.
            linhasCliente.sort(function (a, b) { return (b.propria ? 1 : 0) - (a.propria ? 1 : 0); });

            var linhasParticipante = (participantes || []).map(function (pa) {
                return {
                    tipo: 'participante',
                    propria: false,
                    nome: pa.razao_social || pa.nome_fantasia || '',
                    documento: String(pa.documento || '').replace(/\D/g, ''),
                    rotulo: 'Participante',
                    // A quem ele pertence: numa carteira inteira pendurada na própria empresa, dois
                    // "COMERCIO DE PECAS LTDA" de clientes diferentes são indistinguíveis sem isto.
                    vinculo: (pa.cliente && (pa.cliente.label || pa.cliente.razao_social)) || '',
                    vinculoPropria: !!(pa.cliente && pa.cliente.is_empresa_propria),
                };
            });

            // Documento repetido entre as duas listas (o mesmo CNPJ cadastrado como cliente E como
            // participante) vira UMA linha: são dois cadastros, mas uma parte só — e a busca é
            // endereçada pelo DOCUMENTO, então a segunda linha dispararia a consulta paga idêntica.
            // O cliente vence porque é o cadastro mais forte (e é o que `identificar` vai achar).
            var vistos = {};

            return linhasCliente.concat(linhasParticipante).filter(function (a) {
                if (!a.documento || vistos[a.documento]) return false;

                vistos[a.documento] = true;

                return true;
            }).slice(0, ALVOS_MAX);
        }

        function fecharAlvos() {
            if (!caixaAlvos) return;

            alvosAberto = false;
            alvosMarcado = -1;
            alvosLinhas = [];
            caixaAlvos.classList.add('hidden');
            campo.setAttribute('aria-expanded', 'false');
        }

        function linhaDeAviso(texto) {
            var p = document.createElement('p');

            p.className = 'odf-alvos-vazio';
            p.textContent = texto;

            return p;
        }

        function mostrarAlvos(no) {
            if (!caixaAlvos) return;

            caixaAlvos.textContent = '';
            caixaAlvos.appendChild(no);
            caixaAlvos.classList.remove('hidden');
            alvosAberto = true;
            alvosLinhas = [];
            alvosMarcado = -1;
            campo.setAttribute('aria-expanded', 'true');
        }

        function pintarAlvos(lista, termo) {
            if (!caixaAlvos) return;

            if (!lista.length) {
                // Documento completo fora da base NÃO é um beco: é o outro caminho do mesmo campo,
                // e o bloco de arquivamento logo abaixo já está abrindo. Sem esta linha a lista
                // vazia lê como "não achei, desista" — bem em cima do fluxo que continua.
                mostrarAlvos(linhaDeAviso(
                    documentoCompleto()
                        ? 'Não está na sua base. Diga abaixo onde arquivar, a busca segue normalmente.'
                        : (termo
                            ? 'Nenhum cliente ou participante com esse nome.'
                            : 'Sua base ainda não tem clientes nem participantes.')
                ));

                return;
            }

            caixaAlvos.textContent = '';
            alvosLinhas = [];
            alvosMarcado = -1;

            lista.forEach(function (alvo) {
                var linha = document.createElement('button');

                linha.type = 'button';
                linha.className = 'odf-alvo';
                linha.setAttribute('role', 'option');
                linha.setAttribute('aria-selected', 'false');

                var nome = document.createElement('span');

                nome.className = 'odf-alvo-nome';
                escreverComRealce(nome, alvo.nome || mascaraDocumento(alvo.documento), termo);

                // Linha enxuta, DUAS alturas: quem é, e o resto numa linha de apoio. O seletor de
                // /app/consultas carrega risco, movimentação fiscal e selo de investigação porque
                // lá a decisão é o que consultar; aqui a parte já está escolhida e o que se decide
                // é o tribunal — os badges só disputariam espaço com o nome em 300px.
                var meta = document.createElement('span');

                meta.className = 'odf-alvo-meta';
                meta.textContent = [
                    mascaraDocumento(alvo.documento),
                    alvo.rotulo,
                    alvo.vinculo ? (alvo.vinculoPropria ? 'Sua empresa: ' : 'Cliente: ') + alvo.vinculo : '',
                ].filter(Boolean).join(' · ');

                linha.appendChild(nome);
                linha.appendChild(meta);
                linha.addEventListener('click', function () { escolherAlvo(alvo); });

                caixaAlvos.appendChild(linha);
                alvosLinhas.push(linha);
            });

            caixaAlvos.classList.remove('hidden');
            alvosAberto = true;
            campo.setAttribute('aria-expanded', 'true');
        }

        /** Escolher da lista é escrever o documento no campo — daí em diante o fluxo é o mesmo de
         *  quem digitou, inclusive a identificação que pinta a ficha "Na sua base". */
        function escolherAlvo(alvo) {
            campo.value = mascaraDocumento(alvo.documento);
            aplicarFonteDoCampo();
            fecharAlvos();
            atualizar();
            agendarIdentificacao();
            campo.focus();
        }

        function carregarAlvos(termo) {
            var qs = termo ? 'busca=' + encodeURIComponent(termo) : '';

            return Promise.all([
                get('/app/consulta/nova/clientes' + (qs ? '?' + qs : '')),
                get('/app/consulta/nova/participantes?per_page=20' + (qs ? '&' + qs : '')),
            ]).then(function (res) {
                return normalizarAlvos(
                    (res[0] && res[0].data) || [],
                    (res[1] && res[1].data) || []
                );
            });
        }

        function abrirAlvos() {
            // Sem o painel na blade (view compilada velha), o campo degrada para o que era antes:
            // só documento. Derrubar `ligarBuscaPorDocumento` aqui levaria junto a busca inteira.
            if (!caixaAlvos) return;

            var texto = campo.value.trim();
            var ehDoc = pareceDocumento(texto);
            // O cadastro guarda o documento SEM pontuação: mandar "02.558.157/0001-62" no filtro
            // não casaria com nada e a lista diria que o cliente não existe.
            var termo = ehDoc ? texto.replace(/\D/g, '') : texto;
            var realce = ehDoc ? '' : texto;
            var seq = ++alvosSeq;

            if (!termo && alvosBase) {
                pintarAlvos(alvosBase, '');

                return;
            }

            mostrarAlvos(linhaDeAviso('Procurando na sua base…'));

            carregarAlvos(termo).then(function (lista) {
                // Resposta em voo de um termo antigo: o campo é digitado e a resposta do 3º
                // caractere chega depois da do 5º.
                if (seq !== alvosSeq) return;

                if (!termo) alvosBase = lista;

                pintarAlvos(lista, realce);
            });
        }

        function agendarAlvos() {
            if (!caixaAlvos) return;

            clearTimeout(alvosTimer);
            alvosTimer = agendarLeitura(abrirAlvos, 250);
        }

        /** Navegação por seta. O destaque é o MESMO do hover (`data-marcado`) — seta que move uma
         *  seleção invisível é seta que não funciona. */
        function marcarAlvo(delta) {
            if (!alvosLinhas.length) return;

            alvosMarcado = (alvosMarcado + delta + alvosLinhas.length) % alvosLinhas.length;

            alvosLinhas.forEach(function (linha, i) {
                var ativo = i === alvosMarcado;

                linha.dataset.marcado = ativo ? '1' : '0';
                linha.setAttribute('aria-selected', ativo ? 'true' : 'false');

                if (ativo) linha.scrollIntoView({ block: 'nearest' });
            });
        }

        function abrirModal() {
            if (enviando) return;
            painel('modal-busca-documento', true);
            if (filtroTribunais) filtroTribunais.value = '';
            if (somenteSelecionados) somenteSelecionados.checked = false;
            campo.value = '';
            blocoAssoc.classList.add('hidden');
            selCliente.classList.add('hidden');
            // Vínculo volta ao PADRÃO a cada abertura (a opção que o blade marcou `selected`, vinda
            // de `VinculoParticipante::padrao()`), não à escolha da busca anterior.
            Array.prototype.forEach.call(selAssoc.options, function (o) { o.selected = o.defaultSelected; });
            inputNome.value = '';
            inputFinalidade.value = '';
            if (window.campoMotivo) window.campoMotivo.atualizar(inputFinalidade);
            enviando = false;

            // Modal reaberto RESTAURA a última escolha de tribunais (§ `TRIBUNAIS_FORA`). Até
            // 2026-09-06 ele voltava ao padrão "todos" a cada abertura, com o argumento de que o
            // desmarque da busca anterior não era escolha desta — mas o efeito medido foi o
            // contrário: a escolha sumia em silêncio e a busca paga saía no máximo. Quem nunca
            // desmarcou nada (`null`, não `[]`) continua abrindo com tudo marcado.
            var fora = exclusoesGuardadas();

            fontesTocadas = fora !== null;

            if (fora !== null) {
                linhasDeFonte().forEach(function (linha) {
                    linha.querySelector('[data-fonte-busca]').checked = fora.indexOf(linha.dataset.fonteLinha) === -1;
                });
            }
            // A parte da busca anterior não é a desta: ficha, nome e resposta em voo saem juntos.
            clearTimeout(identTimer);
            identSeq++;
            identDoc = null;
            ficha(null);
            statusNome('');

            // A base pode ter crescido desde a busca anterior (cliente cadastrado no meio do
            // caminho): a primeira página é relida, nunca reaproveitada entre aberturas.
            clearTimeout(alvosTimer);
            alvosSeq++;
            alvosBase = null;
            fecharAlvos();
            aplicarFonteDoCampo();

            atualizar();
            // O foco abre a lista (§ `abrirAlvos`): o modal nasce mostrando a carteira, que é de
            // onde sai a parte na maioria das buscas.
            campo.focus();
        }

        function fecharModal() {
            clearTimeout(cotacaoTimer);
            cotacaoSeq++;
            cotacaoChave = null;
            cotacao = null;
            clearTimeout(alvosTimer);
            clearTimeout(identTimer);
            identSeq++;
            alvosSeq++;
            fecharAlvos();
            painel('modal-busca-documento', false);
        }

        abrir?.addEventListener('click', abrirModal);
        document.getElementById('btn-cancelar-busca')?.addEventListener('click', fecharModal);
        document.getElementById('btn-fechar-busca')?.addEventListener('click', fecharModal);
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                fecharModal();

                return;
            }

            // Ao passar à seleção de tribunais, recolhe as sugestões da parte para liberar espaço.
            if (alvosAberto && e.target !== campo && !caixaAlvos.contains(e.target)) fecharAlvos();
        });

        ligarBackspaceDeMascara(campo, mascaraDocumento, function () { return pareceDocumento(campo.value); });
        campo.addEventListener('input', function () {
            // Máscara só quando é documento: `aplicarMascara` reformata a partir dos DÍGITOS do
            // campo, então rodá-la sobre um nome digitado apagaria as letras.
            if (pareceDocumento(campo.value)) aplicarMascara(campo, mascaraDocumento);

            aplicarFonteDoCampo();
            atualizar();
            agendarIdentificacao();
            agendarAlvos();
        });

        campo.addEventListener('focus', abrirAlvos);

        // A busca iniciada no Estúdio só preenche o formulário. Nunca dispara a confirmação.
        if (campo.dataset.estudioBusca) {
            abrirModal();
            campo.value = campo.dataset.estudioBusca;
            delete campo.dataset.estudioBusca;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        }

        campo.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();

                if (!alvosAberto) abrirAlvos();
                else marcarAlvo(e.key === 'ArrowDown' ? 1 : -1);

                return;
            }

            if (e.key === 'Enter' && alvosAberto && alvosMarcado >= 0) {
                e.preventDefault();
                alvosLinhas[alvosMarcado].click();

                return;
            }

            // Esc com a lista aberta fecha SÓ a lista. O listener mora no campo (descendente do
            // modal), então `stopPropagation` impede os handlers de `document` — o desta tela e o
            // do `x-modal-painel` — de fecharem o modal inteiro e jogarem fora o que foi digitado.
            if (e.key === 'Escape' && alvosAberto) {
                e.stopPropagation();
                fecharAlvos();
            }
        });

        if (filtroTribunais) filtroTribunais.addEventListener('input', filtrarTribunais);
        if (somenteSelecionados) somenteSelecionados.addEventListener('change', filtrarTribunais);

        var botaoKitJudicial = modal.querySelector('#selecionar-kit-judicial');
        if (botaoKitJudicial) botaoKitJudicial.addEventListener('click', function () {
            var estadoKit = modal.querySelector('#estado-kit-judicial');
            if (!documentoCompleto()) {
                if (estadoKit) estadoKit.textContent = 'Informe o CPF ou CNPJ completo antes de selecionar o kit.';
                campo.focus();
                return;
            }
            var tipoKit = digitos().length === 11 ? 'PF' : 'PJ';
            if ((botaoKitJudicial.dataset.pessoasLancamento || 'PJ').split(',').indexOf(tipoKit) === -1) {
                if (estadoKit) estadoKit.textContent = 'A Varredura Judicial está sendo preparada primeiro para CNPJ. A seleção atual foi preservada.';
                return;
            }
            fontesTocadas = true;
            linhasDeFonte().forEach(function (linha) {
                var comprovadas = (linha.dataset.kitPessoas || '').split(',');
                linha.querySelector('[data-fonte-busca]').checked = comprovadas.indexOf(tipoKit) !== -1
                    && !linha.classList.contains('hidden');
            });
            atualizar();
            guardarExclusoes();
            var quantidadeKit = fontesMarcadas().length;
            if (estadoKit) estadoKit.textContent = quantidadeKit
                + (quantidadeKit === 1 ? ' fonte selecionada.' : ' fontes selecionadas.')
                + ' Confira a cobertura e o orçamento antes de confirmar.';
        });

        modal.addEventListener('change', function (e) {
            if (e.target.matches('[data-fonte-busca]')) {
                fontesTocadas = true;
                atualizar();
                guardarExclusoes();
            }
            // Marcar/desmarcar todos inclui resultados fora do filtro visual. .hidden é fonte que
            // não atende o tipo de pessoa digitado, e marcá-la faria o rodapé cobrar um tribunal
            // que nunca seria consultado.
            if (e.target === checkTodas) {
                fontesTocadas = true;
                var ligar = checkTodas.checked;

                linhasDeFonte().forEach(function (linha) {
                    if (linha.classList.contains('hidden')) return;
                    var cb = linha.querySelector('[data-fonte-busca]');
                    if (cb) cb.checked = ligar;
                });

                atualizar();
                guardarExclusoes();
            }
            if (e.target === selAssoc) selCliente.classList.toggle('hidden', selAssoc.value !== 'cliente');
        });

        function erro(mensagem) {
            feedback.textContent = mensagem;
            feedback.style.color = 'var(--ui-tint-amber-text)';
            confirmar.disabled = !cotacao;
            enviando = false;
            // Volta ao rótulo com o NÚMERO, não ao genérico: quem vai clicar de novo precisa
            // reler quantos tribunais estão em jogo.
            confirmar.textContent = rotuloConfirmar;
        }

        /** Resolve o documento em alvo (participante/cliente), pedindo a associação se for novo. */
        function resolverAlvo() {
            var corpo = { documento: digitos() };

            if (!blocoAssoc.classList.contains('hidden')) {
                corpo.associacao = selAssoc.value;
                // A porta é a resposta: o alvo criado aqui vira parte de um processo em seguida.
                // O backend valida contra o enum e reaplica o padrão se vier lixo.
                corpo.papel = 'parte_processual';
                corpo.nome = inputNome.value || null;
                corpo.finalidade = inputFinalidade.value || null;
                if (selAssoc.value === 'cliente') corpo.cliente_id = selCliente.value || null;
            }

            return post('/app/consulta/nova/alvo/resolver', corpo)
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); });
        }

        confirmar?.addEventListener('click', function () {
            // Desde 2026-09-17 o select NÃO tem opção vazia: por decisão de produto toda tela que
            // pergunta o vínculo nasce com "Salvar como Cliente" marcado (`VinculoParticipante::padrao()`).
            // A guarda fica para o caso de o DOM chegar sem opção escolhida; o backend
            // (`resolverAlvo`) também recusa vazio — defesa em profundidade.
            if (enviando || confirmar.disabled || !cotacao) return;
            var chaveConfirmada = cotacaoChave;
            if (!blocoAssoc.classList.contains('hidden') && !selAssoc.value) {
                erro('Escolha onde arquivar este documento.');
                return;
            }

            // Nome obrigatório na criação, como no modal de /app/consultas. Sem ele o alvo nasce
            // anônimo e reaparece como "Sem razão social" na lista, no PDF e no e-mail de alerta.
            // O backend recusa igual — defesa em profundidade, e aqui evita a ida ao servidor.
            if (!blocoAssoc.classList.contains('hidden') && !(inputNome.value || '').trim()) {
                erro('Informe o nome ou a razão social desta parte.');
                inputNome.focus();
                return;
            }

            enviando = true;
            confirmar.disabled = true;
            confirmar.textContent = 'Buscando…';
            feedback.textContent = 'Identificando a parte…';
            feedback.style.color = 'var(--ui-text-muted)';

            resolverAlvo()
                .then(function (res) {
                    if (page.isConnected === false) return null;
                    if (!res.ok || !res.d.success) {
                        erro(res.d.error || 'Não foi possível usar este documento.');
                        return null;
                    }

                    // Documento novo: o cadastro precisa de dono antes de virar consulta. Revela o
                    // bloco e devolve o controle — o próximo clique já leva a escolha junto.
                    if (res.d.requer_associacao) {
                        blocoAssoc.classList.remove('hidden');
                        erro('Este documento ainda não está cadastrado. Escolha onde arquivar e busque de novo.');
                        return null;
                    }

                    if (chaveConfirmada !== cotacaoChave || !cotacao) {
                        erro('A seleção mudou. Confira o valor atualizado antes de confirmar.');
                        atualizar();
                        return null;
                    }

                    feedback.textContent = 'Iniciando a consulta…';
                    feedback.style.color = 'var(--ui-text-muted)';

                    // O tab_id é o canal do progresso vivo (`progresso:{user}:{tab}` no cache, que
                    // o ProcessarConsultaJob alimenta). Guardado fora do corpo porque precisa
                    // viajar na URL da aterrissagem — sem ele a tela recebe "está consultando" mas
                    // não sabe QUAL tribunal, e a espera volta a ser um spinner cego.
                    var corpo = {
                        fontes: fontesMarcadas().map(function (cb) { return cb.dataset.fonteBusca; }),
                    };
                    corpo[res.d.tipo === 'cliente' ? 'cliente_ids' : 'participante_ids'] = [res.d.id];
                    var assinaturaPedido = JSON.stringify(corpo);
                    var chavePedido = 'processos-pedido:' + (modal.dataset.pedidoUsuario || '') + ':' + assinaturaPedido;
                    // Só referências internas e fontes, nunca CPF/CNPJ, nome ou resultado.
                    // Sem expiração automática: uma resposta perdida não autoriza nova cobrança.
                    if (!pedidoBusca || pedidoBusca.assinatura !== assinaturaPedido) {
                        try {
                            var salvo = JSON.parse(localStorage.getItem(chavePedido) || 'null');
                            if (salvo && salvo.assinatura === assinaturaPedido && /^[0-9a-f-]{36}$/i.test(salvo.id)) pedidoBusca = salvo;
                        } catch (_) {}
                    }
                    if (!pedidoBusca || pedidoBusca.assinatura !== assinaturaPedido) {
                        pedidoBusca = {
                            assinatura: assinaturaPedido,
                            id: 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
                                var r = Math.floor(Math.random() * 16);
                                return (c === 'x' ? r : ((r & 3) | 8)).toString(16);
                            }),
                        };
                    }
                    // Falha de rede conserva o identificador: repetir recupera o lote, não cobra outro.
                    tabId = pedidoBusca.id;
                    corpo.tab_id = tabId;
                    corpo.pedido_busca = tabId;
                    corpo.total_confirmado = cotacao.custo_total_reais;
                    try { localStorage.setItem(chavePedido, JSON.stringify(pedidoBusca)); } catch (_) {}

                    return post('/app/consulta/nova/fontes/executar', corpo)
                        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d, alvo: res.d, chavePedido: chavePedido }; }); });
                })
                .then(function (res) {
                    if (!res) return;

                    if (!res.ok || !res.d.success) {
                        erro(res.d.error || 'Não foi possível iniciar a consulta.');
                        return;
                    }

                    try { localStorage.removeItem(res.chavePedido); } catch (_) {}
                    pedidoBusca = null;

                    // O modal decidiu e sai de cena. A espera vira estado da TELA DA BUSCA, que
                    // é o destino reservado dela desde 2026-09-06: com o lote no endereço ela
                    // sobrevive a reload, ao voltar do SPA e à aba fechada, e o processamento roda
                    // em cima do próprio resultado — como em toda outra consulta paga do produto.
                    // Aterrissar no ACERVO espremia a espera entre a oferta de monitoramento e uma
                    // lista que já tinha centenas de linhas antes de o usuário clicar em nada.
                    fecharModal();
                    window.location.href = '/app/processos/busca/' + res.d.consulta_lote_id
                        + '?alvo=' + encodeURIComponent(res.alvo.tipo + ':' + res.alvo.id)
                        + '&tab=' + encodeURIComponent(tabId);
                })
                .catch(function () {
                    erro('Não foi possível concluir agora. Tente de novo.');
                });
        });
    }

    // ─────────────────────────────────────────────────────────────────────────────────────────
    // Linha da tabela e card inteiros abrem o processo (27/10/2026). Clique em área livre segue o
    // link da classe (o SPA navega); controles, texto selecionado e o próprio link fazem o de
    // sempre. Ctrl/Cmd/Shift ou botão do meio abrem em nova aba; teclado continua no link da
    // classe. Clique na coluna do checkbox marca o checkbox (alvo maior que os 18 px dele).
    // Não é link esticado por CSS: a camada por cima mataria as dicas (title) dos textos cortados
    // e a seleção do número.
    // ─────────────────────────────────────────────────────────────────────────────────────────
    function linkDaLinha(e) {
        if (e.defaultPrevented || !e.target.closest) return null;
        var linha = e.target.closest('.acervo-linha, .processo-previa, .painel-linha');
        if (!linha) return null;
        if (e.target.closest('a, button, input, select, textarea, label, details, [contenteditable], [role="button"], [data-sem-clique-linha]')) return null;
        var selecao = window.getSelection ? window.getSelection() : null;
        if (selecao && !selecao.isCollapsed && linha.contains(selecao.anchorNode)) return null;
        return linha.querySelector('.acervo-linha__classe[href], .processo-previa__numero a[href], .painel-linha__proc a[href]');
    }

    if (!window.__acervoLinhaClicavel) {
        window.__acervoLinhaClicavel = true;
        document.addEventListener('click', function (e) {
            if (e.button !== 0 || e.defaultPrevented || !e.target.closest) return;
            var celula = e.target.closest('.acervo-linha__sel');
            if (celula && !e.target.closest('input')) {
                celula.querySelector('input[type="checkbox"]')?.click();
                return;
            }
            var link = linkDaLinha(e);
            if (!link) return;
            if (e.ctrlKey || e.metaKey || e.shiftKey) { window.open(link.href, '_blank', 'noopener'); return; }
            link.click();
        });
        document.addEventListener('auxclick', function (e) {
            if (e.button !== 1) return;
            var link = linkDaLinha(e);
            if (link) { e.preventDefault(); window.open(link.href, '_blank', 'noopener'); }
        });
    }

    // Snapshots atualizados não conservam os scripts removidos pelo SPA. O evento também
    // religa o módulo nesses retornos; a guarda no nó impede duplicar listeners/polling.
    document.addEventListener('spa:navegou', window.initProcessosPage);

    // Primeira carga (hit direto na URL E primeira navegação SPA da sessão): o mapa
    // `_spaScriptInitializers` do spa.js só reexecuta o init quando o arquivo JÁ está em
    // `_scriptsCarregados` — na carga inicial ele apenas injeta o <script> e não chama nada.
    // Sem esta auto-invocação, nenhum botão desta tela responderia na primeira visita.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initProcessosPage);
    } else {
        window.initProcessosPage();
    }
})();
