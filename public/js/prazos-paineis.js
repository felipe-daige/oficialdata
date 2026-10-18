/* Detalhes e assinatura da agenda. Sem consultas externas: prévia e confirmação usam o motor vigente. */
(function () {
    'use strict';

    window.initPrazosPaineis = function () {
        const pagina = document.getElementById('pz-pagina');
        if (!pagina || pagina.__paineis) return;
        pagina.__paineis = true;
        const $ = id => document.getElementById(id);
        const eventos = JSON.parse($('pz-dados').textContent || '[]');
        const detalhes = $('pz-detalhes');
        const corpo = $('pz-detalhes-corpo');
        const conectar = $('pz-conexao');
        const fundo = $('pz-conexao-fundo');
        const botaoMonitorar = $('pz-monitorar');
        const mobile = matchMedia('(max-width: 767px)');
        const listeners = new AbortController();
        let leitura = null;
        let atual = null;
        let origem = null;
        let previa = null;
        let confirmando = false;
        let enviando = false;
        let vivo = true;
        let aplicativo = 'google';
        let acaoToken = null;
        let tokenPendente = false;
        let modalAtivo = null;
        let overflowAnterior = '';
        let inertes = [];
        let impressao = null;
        const esc = valor => String(valor ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[c]));
        const dinheiro = valor => Number(valor).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
        const data = iso => new Date(iso + 'T12:00:00');
        const ouvir = (el, tipo, fn) => el?.addEventListener(tipo, fn, {signal: listeners.signal});
        const texto = (id, valor) => { const el = $(id); if (el) el.textContent = valor; };

        const abas = $('pz-abas');
        function atualizarAbas() {
            $('pz-abas-avancar').hidden = abas.scrollWidth - abas.clientWidth - abas.scrollLeft < 3;
            $('pz-abas-voltar').hidden = abas.scrollLeft < 3;
        }
        ouvir(abas, 'scroll', atualizarAbas);
        ouvir($('pz-abas-avancar'), 'click', () => {
            $('pz-anteriores').focus({preventScroll: true});
            abas.scrollLeft = abas.scrollWidth;
        });
        ouvir($('pz-abas-voltar'), 'click', () => {
            $('pz-todos').focus({preventScroll: true});
            abas.scrollLeft = 0;
        });
        ouvir(abas, 'focusin', e => e.target.scrollIntoView({block: 'nearest', inline: 'nearest'}));
        const tamanhoAbas = new ResizeObserver(atualizarAbas);
        tamanhoAbas.observe(abas);
        atualizarAbas();
        const menu = $('pz-acoes-secundarias');
        ouvir(document, 'click', e => { if (!menu.contains(e.target)) menu.open = false; });
        ouvir(menu, 'keydown', e => {
            if (e.key === 'Escape') { menu.open = false; menu.querySelector('summary').focus(); e.stopPropagation(); }
        });
        ouvir($('pz-imprimir'), 'click', () => { menu.open = false; menu.querySelector('summary').focus(); });

        function mostrarConfirmacao(ativa) {
            confirmando = ativa;
            $('pz-detalhes-conteudo').hidden = ativa;
            const formulario = corpo.querySelector('.pz-configuracao');
            if (formulario) formulario.hidden = !ativa;
            texto('pz-detalhes-titulo', ativa ? 'Confirmar monitoramento' : 'Detalhes do compromisso');
            $('pz-voltar-detalhes').hidden = !ativa;
            detalhes.querySelector('.pz-painel-rodape [data-pz-fechar]').hidden = ativa;
            botaoMonitorar.textContent = ativa ? (previa ? 'Confirmar e ativar' : 'Recalcular monitoramento') : 'Configurar monitoramento';
            corpo.scrollTop = 0;
        }
        ouvir($('pz-voltar-detalhes'), 'click', () => {
            if (enviando) return;
            mostrarConfirmacao(false);
            botaoMonitorar.focus({preventScroll: true});
        });

        function travarModal(painel) {
            liberarModal();
            modalAtivo = painel;
            overflowAnterior = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            // Inert só os irmãos no caminho até o body, preservando o estado de outros painéis.
            for (let ramo = painel; ramo.parentElement; ramo = ramo.parentElement) {
                for (const irmao of ramo.parentElement.children) {
                    if (irmao !== ramo && !['SCRIPT', 'STYLE', 'LINK'].includes(irmao.tagName)) {
                        inertes.push([irmao, irmao.inert]); irmao.inert = true;
                    }
                }
                if (ramo.parentElement === document.body) break;
            }
        }
        function liberarModal() {
            if (!modalAtivo) return;
            inertes.forEach(([el, antes]) => { el.inert = antes; }); inertes = [];
            document.body.style.overflow = overflowAnterior;
            modalAtivo = null;
        }
        function sincronizarDetalhe() {
            if (detalhes.hidden) return;
            detalhes.setAttribute('role', mobile.matches ? 'dialog' : 'region');
            if (mobile.matches) { detalhes.setAttribute('aria-modal', 'true'); travarModal(detalhes); }
            else { detalhes.removeAttribute('aria-modal'); liberarModal(); }
            ajustarAltura();
        }
        function ajustarAltura() {
            if (!detalhes.hidden && !mobile.matches) {
                detalhes.style.setProperty('--pz-painel-topo', Math.max(88, detalhes.getBoundingClientRect().top) + 'px');
            }
        }
        function fecharDetalhe(devolver = true) {
            if (enviando) return;
            leitura?.abort(); previa = null; atual = null;
            detalhes.hidden = true;
            $('pz-layout').classList.remove('pz-com-detalhes');
            pagina.querySelectorAll('[data-pz-selecionar]').forEach(b => b.setAttribute('aria-expanded', 'false'));
            liberarModal();
            if (devolver && origem?.isConnected && origem.getClientRects().length) origem.focus({preventScroll: true});
        }
        function acompanhamento(i) {
            return '<section class="pz-secao"><h3>Acompanhamento</h3><div class="pz-informacao"><strong>'
                + (i.monitorado ? 'Monitoramento ativo' : 'Sem monitoramento') + '</strong><p>'
                + (i.monitorado ? 'Consulte a frequência e as verificações na ficha do processo.'
                    : 'Os dados são da última leitura' + (i.lido_em ? ', em ' + esc(i.lido_em) : '') + '. Novas movimentações e avisos de véspera dependem da ativação.')
                + '</p></div></section><p id="pz-monitoramento-erro" class="pz-nota" role="status"></p>';
        }
        function abrirDetalhe(i, botao) {
            if (enviando) return;
            leitura?.abort(); previa = null; atual = i; origem = botao;
            confirmando = false;
            texto('pz-detalhes-titulo', 'Detalhes do compromisso');
            $('pz-voltar-detalhes').hidden = true;
            detalhes.querySelector('.pz-painel-rodape [data-pz-fechar]').hidden = false;
            botaoMonitorar.disabled = false;
            botaoMonitorar.textContent = i.monitorado ? 'Gerenciar no processo' : 'Configurar monitoramento';
            const tipo = i.tipo === 'prazo' ? 'Início de prazo' : 'Audiência';
            const fundoTipo = i.tipo === 'prazo' ? '#fffbeb' : '#eef2ff';
            corpo.innerHTML = '<div id="pz-detalhes-conteudo"><span class="pz-tipo pz-tipo-' + esc(i.tipo) + '" style="background-color:' + fundoTipo + '"><i aria-hidden="true"></i>' + tipo + '</span>'
                + '<p class="pz-data-detalhe">' + esc(data(i.data).toLocaleDateString('pt-BR', {day:'numeric', month:'long', year:'numeric'})) + '</p>'
                + '<p class="pz-nota">' + esc(data(i.data).toLocaleDateString('pt-BR', {weekday:'long'})) + '</p>'
                + '<dl class="pz-ficha"><div><dt>Cliente</dt><dd>' + esc(i.parte) + '</dd></div><div><dt>Evento</dt><dd>' + esc(i.acao) + '</dd></div></dl>'
                + (i.tipo === 'prazo' ? '<p class="pz-informacao">Esta data indica o início do prazo. Não informa o vencimento.</p>' : '<p class="pz-nota">A fonte informa a data. Nenhum horário foi acrescentado.</p>')
                + '<section class="pz-secao"><h3>Processo</h3><dl class="pz-ficha"><div><dt>Número (CNJ)</dt><dd class="pz-campo-copia"><span>' + esc(i.processo) + '</span><button type="button" class="pz-botao" data-copiar="' + esc(i.processo) + '" aria-label="Copiar número do processo" title="Copiar CNJ">Copiar</button></dd></div>'
                + (i.classe ? '<div><dt>Classe</dt><dd>' + esc(i.classe) + '</dd></div>' : '')
                + (i.tipo === 'prazo' && i.detalhe && i.detalhe !== 'Intimação' ? '<div><dt>Origem da data</dt><dd>' + esc(i.detalhe) + '</dd></div>' : '')
                + '</dl><a href="' + esc(i.url) + '" data-link class="pz-link">Abrir processo <span aria-hidden="true"> ↗</span></a></section>' + acompanhamento(i) + '</div>';
            corpo.appendChild($('pz-monitoramento-erro'));
            detalhes.hidden = false;
            $('pz-layout').classList.add('pz-com-detalhes');
            pagina.querySelectorAll('[data-pz-selecionar]').forEach(b => b.setAttribute('aria-expanded', b.dataset.pzSelecionar === i.uid ? 'true' : 'false'));
            sincronizarDetalhe();
            corpo.scrollTop = 0;
            detalhes.querySelector('[data-pz-fechar]').focus({preventScroll: true});
        }
        async function requisitar(url, metodo, payload, signal) {
            const r = await fetch(url, {method: metodo, credentials: 'same-origin', signal,
                headers: {'Accept':'application/json', 'Content-Type':'application/json', 'X-Requested-With':'XMLHttpRequest', 'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body: payload === undefined ? undefined : JSON.stringify(payload)});
            const d = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error([401,419].includes(r.status) ? 'Sua sessão expirou. Recarregue a página para continuar.' : (d.erro || d.message || 'Não foi possível concluir. Tente novamente.'));
            return d;
        }
        function navegar(url) {
            if (window.navigateTo) window.navigateTo(url); else location.href = url;
        }
        ouvir(botaoMonitorar, 'click', async () => {
            if (!atual || enviando) return;
            if (atual.monitorado) { navegar(atual.url); return; }
            if (previa && !confirmando) {
                mostrarConfirmacao(true);
                $('pz-monitoramento-periodo').focus({preventScroll: true});
                return;
            }
            if (previa) {
                enviando = true; botaoMonitorar.disabled = true; botaoMonitorar.textContent = 'Ativando…';
                const i = atual;
                try {
                    const payload = {numero: i.processo, periodo: $('pz-monitoramento-periodo').value || null,
                        preco_confirmado: previa.preco_verificacao, preco_monitoramento_confirmado: previa.monitoramento.preco};
                    if (i.cliente_id) payload.cliente_id = i.cliente_id;
                    else if (i.participante_id) payload.participante_id = i.participante_id;
                    const r = await requisitar('/app/processos/monitorar', 'POST', payload);
                    if (!vivo) return;
                    if (r.abatido > 0) window.showToast?.('Abatimento de ' + dinheiro(r.abatido) + ' da busca devolvido ao saldo.', 'success');
                    navegar('/app/processos/' + r.processo_id);
                } catch (e) {
                    if (vivo) { previa = null; texto('pz-monitoramento-erro', e.message + ' Confira os valores novamente antes de confirmar.'); botaoMonitorar.textContent = 'Recalcular monitoramento'; }
                } finally { enviando = false; if (vivo) botaoMonitorar.disabled = false; }
                return;
            }
            leitura?.abort(); leitura = new AbortController(); const pedido = leitura; const uid = atual.uid;
            botaoMonitorar.disabled = true; botaoMonitorar.textContent = 'Conferindo condições…'; texto('pz-monitoramento-erro', '');
            try {
                const d = await requisitar('/app/processos/verificar-cobertura', 'POST', {numero: atual.processo}, pedido.signal);
                if (!vivo || atual?.uid !== uid || leitura !== pedido) return;
                if (d.ja_monitorado) { navegar(atual.url); return; }
                if (!d.coberto) throw new Error(d.motivo || 'Monitoramento indisponível para este processo.');
                if (!Number.isFinite(d.preco_verificacao) || !Number.isFinite(d.monitoramento?.preco) || !['mês','verificação'].includes(d.monitoramento?.unidade) || !Number.isFinite(d.monitoramento?.frequencia_minima_dias)) throw new Error('Não foi possível conferir as condições do monitoramento.');
                const periodoAnterior = $('pz-monitoramento-periodo')?.value || '';
                corpo.querySelector('.pz-configuracao')?.remove();
                corpo.appendChild($('pz-monitoramento-formulario').content.cloneNode(true));
                const resumo = document.createElement('div');
                resumo.className = 'pz-resumo-monitoramento';
                resumo.innerHTML = '<strong>' + esc(atual.parte) + '</strong><p class="pz-nota">CNJ ' + esc(atual.processo) + '</p>' + (atual.classe ? '<p class="pz-nota">' + esc(atual.classe) + '</p>' : '');
                corpo.querySelector('.pz-configuracao').prepend(resumo);
                const m = d.monitoramento;
                texto('pz-monitoramento-preco', dinheiro(m.preco) + ' por ' + m.unidade + '.');
                texto('pz-monitoramento-inicial', d.consulta_inicial ? 'A primeira verificação busca o histórico no tribunal e inicia a cobrança apresentada.' : 'O histórico já está no acervo. A ativação inicia a cobrança do monitoramento sem repetir a consulta do histórico.');
                const select = $('pz-monitoramento-periodo');
                select.value = periodoAnterior;
                // A unidade e o piso de frequência vêm do mesmo serviço usado pela cobrança.
                if (m.frequencia_minima_dias > 1) {
                    select.value = ''; select.disabled = true;
                    texto('pz-monitoramento-frequencia', 'Após a verificação inicial, o intervalo mínimo deste plano e fonte é de ' + m.frequencia_minima_dias + ' dias.');
                } else {
                    texto('pz-monitoramento-frequencia', 'No automático, o intervalo pode aumentar quando não há movimentações. Intervalos maiores podem atrasar a detecção.');
                }
                previa = d;
                mostrarConfirmacao(true);
                $('pz-voltar-detalhes').focus({preventScroll: true});
            } catch (e) {
                if (e.name !== 'AbortError' && vivo && atual?.uid === uid && leitura === pedido) { texto('pz-monitoramento-erro', e.message); botaoMonitorar.textContent = 'Tentar novamente'; }
            } finally { if (vivo && atual?.uid === uid && leitura === pedido) botaoMonitorar.disabled = false; }
        });

        ouvir(pagina, 'click', e => {
            const botao = e.target.closest('[data-pz-selecionar]');
            if (botao) { const i = eventos.find(i => i.uid === botao.dataset.pzSelecionar); if (i) abrirDetalhe(i, botao); }
            if (e.target.closest('[data-pz-fechar]')) fecharDetalhe();
        });
        ouvir(mobile, 'change', () => { if (fundo.hidden) sincronizarDetalhe(); });
        ouvir(window, 'scroll', ajustarAltura);
        ouvir(window, 'resize', ajustarAltura);
        ouvir(document, 'keydown', e => {
            const aberto = !fundo.hidden ? conectar : (!detalhes.hidden ? detalhes : null);
            if (!aberto) return;
            if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); if (!fundo.hidden) fecharConexao(); else fecharDetalhe(); }
            if (e.key === 'Tab' && modalAtivo) {
                const focaveis = Array.from(modalAtivo.querySelectorAll('button:not(:disabled),a[href],input:not(:disabled),select:not(:disabled),[tabindex="0"]')).filter(el => el.getClientRects().length);
                const primeiro = focaveis[0], ultimo = focaveis[focaveis.length - 1];
                if (e.shiftKey && (document.activeElement === primeiro || !modalAtivo.contains(document.activeElement))) { e.preventDefault(); ultimo?.focus(); }
                if (!e.shiftKey && (document.activeElement === ultimo || !modalAtivo.contains(document.activeElement))) { e.preventDefault(); primeiro?.focus(); }
            }
        });

        function abrirConexao() {
            fundo.hidden = false; travarModal(conectar);
            conectar.querySelector('[data-pz-fechar-conexao]').focus();
        }
        function fecharConexao() {
            if (tokenPendente) return;
            fundo.hidden = true; liberarModal();
            sincronizarDetalhe(); $('pz-conectar').focus();
        }
        ouvir($('pz-conectar'), 'click', abrirConexao);
        conectar.querySelectorAll('[data-pz-fechar-conexao]').forEach(b => ouvir(b, 'click', fecharConexao));
        ouvir(fundo, 'click', e => { if (e.target === fundo) fecharConexao(); });

        const apps = {
            google: {nome:'Google Agenda', passos:['No navegador de um computador, abra o Google Agenda e vá a Outros calendários → Adicionar → Do URL.', 'Cole o endereço abaixo e escolha Adicionar calendário.']},
            outlook: {nome:'Outlook', passos:['Abra o calendário do Outlook na Web e escolha Adicionar calendário → Assinar pela Web.', 'Cole o endereço abaixo, escolha um nome e confirme a assinatura.']},
            apple: {nome:'Calendário Apple', passos:['No Calendário do Mac, escolha Arquivo → Nova Assinatura de Calendário. No iPhone, use Adicionar calendário → Adicionar calendário de assinatura.', 'Cole o endereço abaixo e confirme a assinatura.']},
            outro: {nome:'Outro aplicativo', passos:['Procure a opção de assinar um calendário pela URL (ICS).', 'Cole o endereço abaixo. Use uma assinatura para receber atualizações; importar um arquivo cria apenas uma cópia.']},
        };
        function ligarEndereco() {
            const url = $('agenda-feed-url')?.value;
            if (!url) return;
            const link = $('agenda-abrir-app');
            const webcal = url.replace(/^https?:/, 'webcal:');
            link.hidden = aplicativo === 'outro';
            link.textContent = 'Abrir ' + apps[aplicativo].nome;
            link.href = aplicativo === 'google' ? 'https://calendar.google.com/calendar/r?cid=' + encodeURIComponent(webcal)
                : aplicativo === 'outlook' ? 'https://outlook.live.com/calendar/0/addcalendar' : webcal;
        }
        function escolherApp(app) {
            aplicativo = app; acaoToken = null;
            $('pz-escolher-app').hidden = true; $('pz-instrucoes').hidden = false; $('pz-confirmacao-token').hidden = true;
            $('pz-etapa-app').removeAttribute('aria-current'); $('pz-etapa-conectar').setAttribute('aria-current', 'step');
            texto('pz-app-titulo', apps[app].nome);
            $('pz-app-passos').innerHTML = apps[app].passos.map(p => '<li>' + esc(p) + '</li>').join('');
            ligarEndereco(); $('pz-app-titulo').focus();
        }
        conectar.querySelectorAll('[data-pz-app]').forEach(b => ouvir(b, 'click', () => escolherApp(b.dataset.pzApp)));
        ouvir($('pz-voltar-app'), 'click', () => {
            $('pz-escolher-app').hidden = false; $('pz-instrucoes').hidden = true;
            $('pz-etapa-conectar').removeAttribute('aria-current'); $('pz-etapa-app').setAttribute('aria-current', 'step');
            conectar.querySelector('[data-pz-app="' + aplicativo + '"]').focus();
        });
        ouvir($('agenda-feed-url'), 'click', e => e.target.select());
        ouvir($('agenda-copiar'), 'click', async () => {
            const ok = await window.copiarTexto($('agenda-feed-url').value);
            texto('pz-conexao-retorno', ok ? 'Endereço copiado.' : 'Selecione e copie o endereço no campo.');
        });
        function confirmarToken(acao) {
            acaoToken = acao; $('pz-instrucoes').hidden = true; $('pz-confirmacao-token').hidden = false;
            texto('pz-confirmacao-titulo', acao === 'DELETE' ? 'Revogar endereço?' : 'Substituir endereço?');
            texto('pz-confirmacao-texto', acao === 'DELETE'
                ? 'O endereço atual deixará de fornecer os compromissos. Cópias já salvas no aplicativo podem continuar visíveis.'
                : 'O endereço atual será invalidado. Você precisará conectar o novo endereço nos aplicativos que já usam a assinatura.');
            texto('pz-token-confirmar', acao === 'DELETE' ? 'Revogar endereço' : 'Substituir endereço');
            $('pz-token-cancelar').focus();
        }
        ouvir($('agenda-substituir'), 'click', () => confirmarToken('POST'));
        ouvir($('agenda-revogar'), 'click', () => confirmarToken('DELETE'));
        ouvir($('pz-token-cancelar'), 'click', () => {
            if (tokenPendente) return;
            $('pz-confirmacao-token').hidden = true; $('pz-instrucoes').hidden = false;
            $(acaoToken === 'DELETE' ? 'agenda-revogar' : 'agenda-substituir').focus(); acaoToken = null;
        });
        async function alterarToken(metodo, botao) {
            if (tokenPendente) return;
            tokenPendente = true; botao.disabled = true;
            texto('pz-conexao-retorno', metodo === 'DELETE' ? 'Revogando endereço…' : 'Gerando endereço…');
            try {
                const d = await requisitar(conectar.dataset.tokenUrl, metodo);
                if (!vivo) return;
                const tem = metodo !== 'DELETE';
                if (tem && !d.url || !tem && !d.revogado) throw new Error('Resposta inválida. Recarregue para conferir o endereço.');
                $('agenda-feed-url').value = tem ? d.url : '';
                $('agenda-feed').hidden = !tem; $('agenda-gerenciar').hidden = !tem; $('agenda-gerar').hidden = tem;
                texto('agenda-feed-data', tem ? 'Gerado em ' + d.gerado_em : '');
                $('pz-confirmacao-token').hidden = true; $('pz-instrucoes').hidden = false;
                ligarEndereco();
                texto('pz-conexao-retorno', tem ? 'Endereço pronto para conexão.' : 'Endereço revogado.');
                acaoToken = null;
                $(tem ? 'agenda-copiar' : 'agenda-gerar').focus();
            } catch (e) { if (vivo) texto('pz-conexao-retorno', e.message); }
            finally { tokenPendente = false; botao.disabled = false; }
        }
        ouvir($('agenda-gerar'), 'click', e => alterarToken('POST', e.currentTarget));
        ouvir($('pz-token-confirmar'), 'click', e => { if (acaoToken) alterarToken(acaoToken, e.currentTarget); });

        // Ctrl+P e botão imprimem o recorte atual, incluindo o conteúdo de Eventos anteriores.
        ouvir(window, 'beforeprint', () => {
            const anterior = $('pz-em-curso'); if (!anterior) return;
            impressao = anterior.open; anterior.open = true;
        });
        ouvir(window, 'afterprint', () => { if (impressao !== null && $('pz-em-curso')) $('pz-em-curso').open = impressao; impressao = null; });
        const api = {filtrar(uids) { if (atual && !uids.includes(atual.uid)) fecharDetalhe(false); }, cleanup() {
            vivo = false; leitura?.abort(); listeners.abort(); tamanhoAbas.disconnect(); liberarModal();
            if (window.prazosPaineis === api) delete window.prazosPaineis;
        }};
        window.prazosPaineis = api;
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.prazosPaineis = api.cleanup;
    };
})();
