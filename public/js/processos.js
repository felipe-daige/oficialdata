/**
 * Monitoramento de movimentações processuais — tela /app/processos.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
(function () {
    'use strict';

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
        if (typeof window.modalPainel === 'function') {
            window.modalPainel(id, abrir);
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
     */
    function ligarBackspaceDeMascara(campo, formatador) {
        campo.addEventListener('keydown', function (e) {
            if (e.key !== 'Backspace') return;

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
        if (!page || page.dataset.bound === '1') return;
        page.dataset.bound = '1';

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
                'que não conseguiremos listar — o tribunal devolve apenas as 5 últimas por consulta.';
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
            painel('modal-novo-processo', true);
            input.value = '';
            feedbackNeutro();
            confirmar.disabled = true;
            input.focus();
        }

        function fecharModal() {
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
                if (e.key !== 'Escape') return;

                // Um modal desta tela abre POR DENTRO de outro (a cobertura, z-60, sobre a busca,
                // z-50). O Esc que fecha o de cima não pode levar o de baixo junto — o usuário
                // perderia o documento já digitado. As marcas cobrem as duas ordens possíveis de
                // listener: o handler do componente correu antes (deixou a marca no evento) ou vai
                // correr depois (o modal ainda está aberto agora).
                if (e.__coberturaFechou || e.__painelFechou) return;
                if (document.querySelector('[data-cobertura-modal]:not(.hidden)')) return;

                var abertos = ['modal-novo-processo', 'modal-busca-documento', 'modal-parar-monitoramento', 'modal-chave-eproc']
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
        input?.addEventListener('input', function () {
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

            timer = setTimeout(function () {
                post('/app/processos/verificar-cobertura', { numero: numero })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d.coberto) {
                            feedback.textContent = d.numero_formatado + ' — tribunal atendido.';
                            feedback.style.color = 'var(--ui-tint-green-text)';
                            confirmar.disabled = false;
                        } else {
                            feedback.textContent = d.motivo;
                            feedback.style.color = 'var(--ui-tint-amber-text)';
                            confirmar.disabled = true;
                        }
                    })
                    .catch(function () {
                        feedback.textContent = 'Não foi possível verificar agora. Tente de novo.';
                        feedback.style.color = 'var(--ui-tint-amber-text)';
                    });
            }, 350);
        });

        confirmar?.addEventListener('click', function () {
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
                    var hint = document.getElementById('hint-periodo');
                    if (!hint || !d.ok) return;

                    hint.textContent = d.automatico
                        ? 'Automático — verificamos diariamente e afrouxamos se o processo ficar parado.'
                        : 'Verificando a cada ' + d.frequencia_dias +
                          (d.frequencia_dias === 1 ? ' dia.' : ' dias.');
                });
        });

        var iniciarMonitoramento = ligarConfirmacaoMonitoramento(page);
        var pararMonitoramento = ligarPararMonitoramento();
        ligarChaveEproc();

        page.addEventListener('click', function (e) {
            var parar = e.target.closest('[data-desmonitorar]');
            if (parar) {
                pararMonitoramento(parar.dataset.desmonitorar);
                return;
            }

            var monitorarUm = e.target.closest('[data-monitorar]');
            if (monitorarUm) {
                iniciarMonitoramento(monitorarUm);
            }
        });

        ligarSelecaoEmLote(page);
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

        function mostrar(previa, numero) {
            if (!confirmar) throw new Error('Não foi possível abrir a confirmação. Recarregue a página.');
            pendente = { numero: numero, preco: previa.preco_verificacao };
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

        async function ativar(numero, preco) {
            var resposta = await post('/app/processos/monitorar', { numero: numero, preco_confirmado: preco });
            var dados = await resposta.json();
            if (!resposta.ok) throw new Error(dados.erro || 'Não foi possível monitorar este processo.');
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
                await ativar(pendente.numero, pendente.preco);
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
                    mostrar(previa, botao.dataset.monitorar);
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
    function ligarChaveEproc() {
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

        document.addEventListener('click', function (e) {
            var botao = e.target.closest('[data-chave-eproc]');
            if (botao) {
                alvo = botao.dataset.chaveEproc;
                document.getElementById('chave-numero').textContent = botao.dataset.numero || '';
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

            texto('parar-cobranca', 'Este processo vinha sendo ' + ritmo + ' a '
                + brl(d.preco_varredura) + ' por verificação (cerca de ' + brl(d.mensal_estimado)
                + '/mês). A cobrança para agora — não há ciclo pago a perder, e voltar a monitorar '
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
                outro.setAttribute('aria-expanded', outro === botao ? 'true' : 'false');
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
                    // Estado salvo só pode ler o mesmo endpoint e a mesma parte desta tela.
                    if (salva.origin === original.origin && salva.pathname === original.pathname
                        && salva.searchParams.get('alvo') === original.searchParams.get('alvo')
                        && salva.searchParams.get('grupo') === original.searchParams.get('grupo')) {
                        url = salva.href;
                        ['busca', 'grau', 'filtro', 'ordem'].forEach(function (nome) {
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
        }).then(function (r) { return r.json(); });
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
     * @param  {Array}   itens  [{nome, curto?}] na ordem
     * @param  {number}  atual  posição 1-based em curso (0 = nada começou)
     * @param  {number}  pct    barra; null cai na fração de itens concluídos
     * @param  {Object}  opcoes `decorrido` (segundos, medidos no SERVIDOR) para estimar o que falta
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
            unidades: unidades,
            fracao: fracao,
            contador: emCurso
                ? { feitos: Math.max(0, atual - 1), total: itens.length,
                    decorrido: parseInt(opcoes.decorrido || 0, 10) }
                : null,
        });
    }

    /** Chips da busca: um por tribunal cobrado, com o índice que o job emitiu. */
    function renderEtapasBusca(fontes, p, decorrido) {
        p = p || {};
        renderStrip(
            fontes,
            p.fonte_indice,
            p.pct === null || p.pct === undefined ? null : p.pct,
            { decorrido: decorrido },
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

    /** Espera da busca por documento: o lote roda na fila e a listagem recarrega quando fecha. */
    function acompanharBusca(loteId, alvo, tab) {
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
            pedirJson(url)
                .then(function (d) {
                    if (!d.concluido) {
                        var achados = achadosAgora(d);

                        renderEtapasBusca(d.fontes, d.progresso, d.decorrido_segundos);

                        // A frase da vez vem do job ("Consultando TJSP 1º Grau (1 de 2)"), e o
                        // aviso de origem lenta junto: dizer que a demora é do órgão é o que evita
                        // o usuário fechar a página achando que travou.
                        if (d.progresso && d.progresso.mensagem) {
                            banner(
                                semContagem(d.progresso.mensagem),
                                d.progresso.aviso_lento || 'Pode deixar esta página aberta — ela se atualiza sozinha.',
                                { achados: achados },
                            );
                        }

                        setTimeout(tick, BUSCA_INTERVALO_MS);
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
                            'Nada foi cobrado por esta tentativa. Você pode buscar de novo.',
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
                            ? 'O tribunal indicou que há mais processos além desta primeira página — '
                              + 'buscar o restante é uma nova consulta cobrada.'
                            : 'Selecione os que quer acompanhar e confirme no rodapé.',
                        { parado: true, acoes: [{ rotulo: 'Ver a consulta', href: '/app/consulta/lote/' + loteId }] },
                    );
                })
                .catch(function () { setTimeout(tick, BUSCA_INTERVALO_MS); });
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
        }

        function tick() {
            pedirJson('/app/processos/status?ids=' + encodeURIComponent(ids))
                .then(function (d) {
                    var lista = d.processos || [];
                    var etapas = etapasDe(d);
                    var p = progressoDaVez(lista);
                    var faltam = lista.filter(function (x) { return !x.coletado; });

                    if (p) {
                        semSinal = 0;
                        // `idade_segundos` é o decorrido medido no SERVIDOR — o mesmo número que
                        // decide se a varredura emperrou. Serve de ritmo para a estimativa sem
                        // precisar de um segundo relógio.
                        renderStrip(etapas, p.etapa, p.pct, { decorrido: p.idade_segundos });
                    }

                    // Movimentação no banco é o melhor desfecho possível: a tela precisa reaparecer
                    // com a timeline preenchida, e isso só acontece com uma recarga.
                    if (lista.length > 0 && faltam.length === 0 && (!p || (p.concluido && p.estado === 'concluido'))) {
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
                                    : 'A consulta ao tribunal foi interrompida.'),
                            p.mensagem || '',
                            ok
                                ? {}
                                : { tom: 'atencao', rotulo: 'Sem resposta', atual: p.etapa, pct: p.pct },
                        );
                        return;
                    }

                    if (p) {
                        // A frase da vez vem do job ("Consultando TJSP · 1º grau…"): dizer que a
                        // demora é do órgão é o que evita o usuário fechar a página achando que
                        // travou — ou clicar de novo achando que o pagamento não pegou.
                        banner(
                            p.etapa_label || 'Consultando o tribunal…',
                            p.mensagem || 'Pode deixar esta página aberta — ela se atualiza sozinha.',
                        );

                        // Varredura emperrada sem desfecho: o worker caiu no meio ou a fila parou.
                        // Continuar girando seria mentir; a página inteira segue utilizável.
                        if ((p.idade_segundos || 0) > LINHA_BASE_IDADE_MAX_S) {
                            encerrar(
                                etapas,
                                'Ainda buscando no tribunal.',
                                'Pode fechar esta página — as movimentações aparecem aqui quando '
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
                            'Pode fechar esta página — as movimentações aparecem aqui quando você voltar.',
                            { tom: 'atencao', rotulo: 'Continua em segundo plano', atual: null },
                        );
                        return;
                    }

                    setTimeout(tick, BANNER_INTERVALO_MS);
                })
                .catch(function () {
                    // Endpoint falhando não pode virar spinner eterno: sem este teto, um 500 no
                    // status deixava a tela girando para sempre.
                    if (++semSinal > 40) {
                        banner(
                            'Não foi possível acompanhar a coleta agora.',
                            'O monitoramento segue ativo. Recarregue a página para ver o que já chegou.',
                            { parado: true, tom: 'atencao', rotulo: 'Sem resposta' },
                        );
                        return;
                    }

                    setTimeout(tick, BANNER_INTERVALO_MS);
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
        if (!el || el.dataset.ligado === '1') return;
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

    function ligarSelecaoEmLote(page) {
        var barra = document.getElementById('barra-lote');
        if (!barra) return;

        var resumo = document.getElementById('barra-lote-resumo');
        var detalhe = document.getElementById('barra-lote-detalhe');
        var confirmar = document.getElementById('barra-lote-confirmar');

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

        function atualizar() {
            var sel = selecionados();

            if (!sel.length) {
                barra.classList.add('hidden');
                page.style.paddingBottom = '';
                return;
            }

            barra.classList.remove('hidden');
            // A barra é fixa no rodapé e cobriria a última linha da lista.
            page.style.paddingBottom = '96px';

            // O número anunciado é o que sai do saldo AGORA — uma verificação por processo. A
            // projeção mensal vem depois e marcada como estimativa: processo novo nasce diário,
            // mas a cadência afrouxa sozinha e a conta real fica abaixo disto.
            var imediato = sel.length * precoVarredura;
            var mensal = imediato * varredurasMes;

            resumo.textContent = sel.length + (sel.length === 1 ? ' processo selecionado' : ' processos selecionados')
                + ' — ' + brl(imediato) + ' agora';

            detalhe.textContent = brl(precoVarredura) + ' por verificação, debitado do saldo. '
                + 'Verificando todo dia dá cerca de ' + brl(mensal) + '/mês; processo parado é '
                + 'verificado menos vezes e custa menos. Você pode parar quando quiser.';
        }

        page.addEventListener('change', function (e) {
            if (e.target.matches('[data-selecionar-processo]')) atualizar();
        });

        page.addEventListener('acervo:selecao-atualizada', atualizar);

        document.getElementById('check-todos-processos')?.addEventListener('change', function (e) {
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
            var numeros = selecionados();
            if (!numeros.length) return;

            var rotulo = confirmar.textContent;
            confirmar.disabled = true;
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
                        return f.numero + ' — ' + f.erro;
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

        var abrir = document.getElementById('btn-buscar-documento');
        var campo = document.getElementById('input-documento-busca');
        var feedback = document.getElementById('feedback-documento');
        var confirmar = document.getElementById('btn-confirmar-busca');
        var custo = document.getElementById('custo-busca');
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
        var caixaFontes = document.getElementById('caixa-fontes-busca');
        var listaFontes = caixaFontes && caixaFontes.querySelector('.odf-fontes-lista');
        var cardIdent = document.getElementById('identidade-busca');
        var identMarca = document.getElementById('identidade-marca');
        var identNome = document.getElementById('identidade-nome');
        var identOrigem = document.getElementById('identidade-origem');
        var identSelo = document.getElementById('identidade-selo');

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

        /** Grava as exclusões atuais. Só o que está VISÍVEL conta — linha escondida foi desmarcada
         *  pelo filtro de tipo de pessoa, não pelo usuário, e guardá-la excluiria um tribunal que
         *  ele nunca recusou. */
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

        function atualizar() {
            filtrarPorTipoPessoa();

            var servem = linhasDeFonte().filter(function (l) { return !l.classList.contains('hidden'); });
            var marcadas = fontesMarcadas();
            var total = marcadas.reduce(function (s, cb) { return s + parseFloat(cb.dataset.preco || '0'); }, 0);

            custo.textContent = brl(total);
            confirmar.disabled = !documentoCompleto() || marcadas.length === 0;

            // O botão diz o COMPROMISSO, não a categoria: "Buscar processos" saía idêntico com 2 e
            // com 17 tribunais marcados. Como a lista rola e o rodapé fica abaixo da dobra em
            // modal alto (documento novo abre o bloco de associação), o número no próprio botão é
            // a última chance de ver o tamanho do que se está comprando.
            rotuloConfirmar = marcadas.length
                ? 'Buscar em ' + marcadas.length + (marcadas.length === 1 ? ' tribunal' : ' tribunais')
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
                    ? ' · ' + marcadas.length + (marcadas.length === 1 ? ' tribunal' : ' tribunais')
                    : '';
            }

            // Estado sempre visível: sem isto, o botão desabilitado não explica o que falta.
            if (!digitos().length) {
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
                    ? 'Ainda não buscamos por CPF nos tribunais que atendemos — só por CNPJ.'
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

            // Faixa de esmaecimento só quando a lista TRANSBORDA de fato — em plano com poucas
            // fontes ela anunciaria conteúdo que não existe.
            if (caixaFontes && listaFontes) {
                caixaFontes.classList.toggle(
                    'odf-fontes--rola',
                    listaFontes.scrollHeight - listaFontes.clientHeight > 4
                );
            }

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
                    'Ainda não está na sua base — diga abaixo onde arquivar.', 'Novo');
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
                        ficha('novo', res.d.nome, 'Ainda não está na sua base — diga abaixo onde arquivar.', 'Novo');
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

            ficha('carregando', 'Identificando a parte…', 'Consulta gratuita — nada é cobrado até você clicar em buscar.');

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
                        'Ainda não está na sua base — diga abaixo onde arquivar.', 'Novo');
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

            identTimer = setTimeout(function () { identificar(doc); }, 350);
        }

        function abrirModal() {
            painel('modal-busca-documento', true);
            campo.value = '';
            blocoAssoc.classList.add('hidden');
            selCliente.classList.add('hidden');
            inputNome.value = '';
            inputFinalidade.value = '';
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
            atualizar();
            campo.focus();
        }

        function fecharModal() {
            painel('modal-busca-documento', false);
        }

        abrir?.addEventListener('click', abrirModal);
        document.getElementById('btn-cancelar-busca')?.addEventListener('click', fecharModal);
        document.getElementById('btn-fechar-busca')?.addEventListener('click', fecharModal);
        modal.addEventListener('click', function (e) { if (e.target === modal) fecharModal(); });

        ligarBackspaceDeMascara(campo, mascaraDocumento);
        campo.addEventListener('input', function () {
            aplicarMascara(campo, mascaraDocumento);
            atualizar();
            agendarIdentificacao();
        });

        modal.addEventListener('change', function (e) {
            if (e.target.matches('[data-fonte-busca]')) {
                fontesTocadas = true;
                atualizar();
                guardarExclusoes();
            }
            // Marcar/desmarcar todos age só sobre o que está VISÍVEL: linha escondida é fonte que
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
            confirmar.disabled = false;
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
            // Select sem opção vazia pré-seleciona a primeira — que hoje é "propria". Com a opção
            // vazia à frente (obrigatória), um clique sem escolher chega aqui com `value === ''`;
            // recusar ANTES da chamada evita arquivar documento pago na associação errada por
            // omissão silenciosa. O backend (`resolverAlvo`) também recusa — defesa em profundidade.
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

                    feedback.textContent = 'Iniciando a consulta…';
                    feedback.style.color = 'var(--ui-text-muted)';

                    // O tab_id é o canal do progresso vivo (`progresso:{user}:{tab}` no cache, que
                    // o ProcessarConsultaJob alimenta). Guardado fora do corpo porque precisa
                    // viajar na URL da aterrissagem — sem ele a tela recebe "está consultando" mas
                    // não sabe QUAL tribunal, e a espera volta a ser um spinner cego.
                    tabId = 'proc-' + Math.random().toString(36).slice(2, 12);

                    var corpo = {
                        fontes: fontesMarcadas().map(function (cb) { return cb.dataset.fonteBusca; }),
                        tab_id: tabId,
                    };
                    corpo[res.d.tipo === 'cliente' ? 'cliente_ids' : 'participante_ids'] = [res.d.id];

                    return post('/app/consulta/nova/fontes/executar', corpo)
                        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d, alvo: res.d }; }); });
                })
                .then(function (res) {
                    if (!res) return;

                    if (!res.ok || !res.d.success) {
                        erro(res.d.error || 'Não foi possível iniciar a consulta.');
                        return;
                    }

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
