(() => {
    if (window.__colaboracaoInicializada) return;
    window.__colaboracaoInicializada = true;
    let buscando = false;
    async function atualizarAvisos() {
        const link = document.querySelector('[data-colaboracao-avisos]');
        if (!link || document.hidden || buscando) return;
        buscando = true;
        try {
            const resposta = await fetch('/app/tarefas/resumo', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!resposta.ok || !resposta.headers.get('Content-Type')?.includes('application/json')) return;
            const dados = await resposta.json();
            const numero = Number(dados.nao_lidos);
            if (!Number.isFinite(numero)) return;
            const badge = link.querySelector('[data-colaboracao-badge]');
            badge.textContent = numero > 99 ? '99+' : String(numero);
            badge.hidden = numero === 0;
            link.setAttribute('aria-label', numero ? `Avisos da equipe: ${numero} não lidos` : 'Avisos da equipe');
        } catch (_) { /* A navegação continua disponível quando a conexão oscila. */ }
        finally { buscando = false; }
    }
    setInterval(atualizarAvisos, 45000);
    document.addEventListener('visibilitychange', atualizarAvisos);
    document.addEventListener('click', (event) => {
        if (event.target.closest('a[href*="/app/tarefas"]')) setTimeout(atualizarAvisos, 1500);
    });
    const relogios = new WeakMap();
    function atualizarCronometros() {
        document.querySelectorAll('[data-tarefa-cronometro]').forEach(el => {
            if (!relogios.has(el)) relogios.set(el, { inicio: performance.now(), segundos: Number(el.dataset.segundos) || 0 });
            const base = relogios.get(el);
            const segundos = base.segundos + (el.dataset.rodando === '1' ? Math.floor((performance.now() - base.inicio) / 1000) : 0);
            el.textContent = [Math.floor(segundos / 3600), Math.floor(segundos % 3600 / 60), segundos % 60].map(n => String(n).padStart(2, '0')).join(':');
            const root = el.closest('[data-colaboracao-assunto]');
            const estimativa = root.querySelector('[data-tarefa-estimativa]');
            if (estimativa) {
                const limite = Number(estimativa.dataset.tarefaEstimativa) * 60;
                estimativa.textContent = segundos >= limite ? 'Estimativa atingida' : 'Dentro da estimativa';
                root.querySelector('[data-tarefa-esforco]').value = Math.min(segundos, limite);
            }
        });
    }
    setInterval(atualizarCronometros, 1000);
    document.addEventListener('spa:conteudo-atualizado', atualizarCronometros);
    document.addEventListener('visibilitychange', atualizarCronometros);
    atualizarCronometros();
    const rascunhosModal = new Map();
    let urlModal = '', versaoLista = 0, buscaLista;
    function capturarCampos(form) {
        return [...form.elements].filter(el => el.name && !['hidden', 'submit', 'button'].includes(el.type))
            .map(el => ({ name: el.name, type: el.type, value: el.value, checked: el.checked,
                files: el.type === 'file' ? [...el.files] : null }));
    }
    function restaurarCampos(form, campos) {
        if (!form || !campos) return;
        const indices = new Map();
        for (const campo of campos) {
            const camposNome = [...form.elements].filter(el => el.name === campo.name);
            const indice = indices.get(campo.name) || 0;
            indices.set(campo.name, indice + 1);
            const el = (campo.type === 'checkbox' || campo.type === 'radio') ? camposNome.find(e => e.value === campo.value) : camposNome[indice]; if (!el) continue;
            if (campo.type === 'checkbox' || campo.type === 'radio') el.checked = campo.checked;
            else if (campo.type === 'file' && typeof DataTransfer !== 'undefined') {
                const lista = new DataTransfer(); campo.files.forEach(f => lista.items.add(f)); el.files = lista.files;
            } else if (campo.type !== 'file') el.value = campo.value;
        }
    }
    function valorOriginal(el) {
        if (el.type === 'checkbox' || el.type === 'radio') return el.defaultChecked;
        if (el.tagName === 'SELECT') return [...el.options].find(o => o.defaultSelected)?.value ?? el.options[0]?.value ?? '';
        return el.defaultValue ?? el.value;
    }
    function formularioAlterado(form) {
        return [...form.elements].some(el => el.name && !['hidden', 'submit', 'button'].includes(el.type) &&
            (el.type === 'file' ? el.files.length > 0 :
                (el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value) !== valorOriginal(el)));
    }
    const assinaturaFormulario = form => JSON.stringify([...form.elements].filter(el => el.name && el.type !== 'hidden')
        .map(el => [el.name, el.type, valorOriginal(el)]));
    function avisoLocal(root, mensagem, falha = false) {
        if (!root?.isConnected) return;
        let aviso = root.querySelector('[data-colaboracao-status]');
        if (!aviso) { aviso = document.createElement('div'); aviso.dataset.colaboracaoStatus = ''; aviso.tabIndex = -1; root.prepend(aviso); }
        aviso.className = 'colab-notice' + (falha ? ' colab-errors' : '');
        aviso.setAttribute('role', falha ? 'alert' : 'status'); aviso.textContent = mensagem;
        if (falha) aviso.focus();
    }
    async function atualizarLista(url = location.href, isCurrent = () => true) {
        const root = document.querySelector('[data-colaboracao-lista]');
        const regiao = root?.querySelector('[data-colaboracao-listagem]');
        if (!regiao) return false;
        const token = ++versaoLista; buscaLista?.abort();
        const controle = new AbortController(); buscaLista = controle;
        regiao.setAttribute('aria-busy', 'true');
        try {
            const resposta = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, signal: controle.signal, cache: 'no-store' });
            if (controle.signal.aborted || token !== versaoLista) return false;
            if (!resposta.ok || resposta.redirected) throw new Error('Não foi possível atualizar as tarefas. Tente novamente.');
            const doc = new DOMParser().parseFromString(await resposta.text(), 'text/html');
            const nova = doc.querySelector('[data-colaboracao-listagem]');
            if (!nova) throw new Error('Não foi possível atualizar as tarefas. Tente novamente.');
            if (!root.isConnected || token !== versaoLista || !isCurrent()) return false;
            const foco = document.activeElement;
            const focoId = regiao.contains(foco) ? foco.id : null;
            const focoHref = regiao.contains(foco) && foco.tagName === 'A' ? foco.href : null;
            const cabecalho = root.querySelector('[data-colaboracao-cabecalho]');
            const novoCabecalho = doc.querySelector('[data-colaboracao-cabecalho]');
            if (cabecalho && novoCabecalho && cabecalho.innerHTML !== novoCabecalho.innerHTML) cabecalho.replaceChildren(...novoCabecalho.childNodes);
            regiao.replaceChildren(...nova.childNodes);
            if (focoId) {
                const campo = document.getElementById(focoId); campo?.focus({ preventScroll: true });
                if (campo?.type === 'search' || campo?.type === 'text') campo.setSelectionRange(campo.value.length, campo.value.length);
            } else if (focoHref) { [...regiao.querySelectorAll('a[href]')].find(a => a.href === focoHref)?.focus({ preventScroll: true }); }
            return true;
        } catch (falha) {
            if (falha.name !== 'AbortError' && token === versaoLista && isCurrent()) avisoLocal(root, falha.message, true);
            return false;
        } finally { if (token === versaoLista) regiao.removeAttribute('aria-busy'); }
    }
    document.addEventListener('spa:navegacao-local', evento => {
        const alvo = new URL(evento.detail.url, location.origin);
        if (alvo.origin !== location.origin || alvo.pathname !== '/app/tarefas' || !document.querySelector('[data-colaboracao-lista]')) return;
        evento.preventDefault(); evento.detail.render = () => atualizarLista(alvo, evento.detail.isCurrent);
    });
    function aplicarDetalhe(root, nova, form = null, mensagem = '') {
        const rascunhos = [...root.querySelectorAll('[data-colaboracao-acao]')].filter(f => f !== form && formularioAlterado(f))
            .map(f => ({ action: f.action, tarefaAcao: f.dataset.tarefaAcao, campos: capturarCampos(f), assinatura: assinaturaFormulario(f), versao: f.querySelector('[name=versao]')?.value, conflito: f.dataset.colaboracaoConflito === '1' }));
        const abertos = [...root.querySelectorAll('details[open]')].map(d => d.querySelector('form')?.action);
        const topo = window.scrollY;
        const foco = root.contains(document.activeElement) ? document.activeElement : null;
        const focoId = foco?.id, selecaoInicio = foco?.selectionStart, selecaoFim = foco?.selectionEnd;
        root.replaceChildren(...nova.childNodes);
        for (const rascunho of rascunhos) {
            const destino = [...root.querySelectorAll('form')].find(f => f.action === rascunho.action && f.dataset.tarefaAcao === rascunho.tarefaAcao);
            if (!destino) continue;
            // Preserve a trava de concorrência se os dados editáveis mudaram enquanto
            // outro formulário era enviado. Um rascunho não pode adotar uma versão nova.
            const alterado = assinaturaFormulario(destino) !== rascunho.assinatura ||
                (rascunho.tarefaAcao === 'planejar' && nova.dataset.colaboracaoVersao !== rascunho.versao);
            restaurarCampos(destino, rascunho.campos);
            const versao = destino.querySelector('[name=versao]');
            if ((alterado || rascunho.conflito) && versao && rascunho.versao) {
                versao.value = rascunho.versao; destino.dataset.colaboracaoConflito = '1';
            }
        }
        root.querySelectorAll('details').forEach(d => { if (abertos.includes(d.querySelector('form')?.action)) d.open = true; });
        root.dataset.colaboracaoVersao = nova.dataset.colaboracaoVersao;
        if (nova.dataset.tarefaStatus) root.dataset.tarefaStatus = nova.dataset.tarefaStatus;
        if (mensagem) avisoLocal(root, mensagem);
        document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo: '/app/tarefas' } }));
        window.scrollTo(0, topo); atualizarAvisos(); atualizarCronometros();
        if (!form && focoId) {
            const destino = document.getElementById(focoId); destino?.focus({ preventScroll: true });
            if (destino?.setSelectionRange && typeof selecaoInicio === 'number') destino.setSelectionRange(selecaoInicio, selecaoFim);
        }
        if (form?.dataset.tarefaAcao) [...root.querySelectorAll('[data-tarefa-acao]')].find(f => f.dataset.tarefaAcao === form.dataset.tarefaAcao)?.querySelector('button')?.focus({ preventScroll: true });
    }
    let sincronizandoTarefa = false;
    async function sincronizarTarefa() {
        const root = document.querySelector('[data-colaboracao-assunto]');
        if (!root?.querySelector('[data-tarefa-cronometro]') || document.hidden || root.dataset.salvando === '1' || sincronizandoTarefa) return;
        sincronizandoTarefa = true;
        const versao = root.dataset.colaboracaoVersao;
        try {
            const resposta = await fetch(`/app/tarefas/${root.dataset.colaboracaoAssunto}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-SPA-Prefetch': '1', Accept: 'text/html' }, cache: 'no-store', signal: AbortSignal.timeout(15000)
            });
            if (!resposta.ok || resposta.redirected) return;
            const nova = new DOMParser().parseFromString(await resposta.text(), 'text/html').querySelector('[data-colaboracao-assunto]');
            if (!nova || !root.isConnected || root.dataset.salvando === '1' || root.dataset.colaboracaoVersao !== versao) return;
            if (nova.dataset.colaboracaoVersao !== versao) aplicarDetalhe(root, nova);
            else {
                const atual = root.querySelector('[data-tarefa-cronometro]'), novo = nova.querySelector('[data-tarefa-cronometro]');
                if (atual && novo) {
                    atual.dataset.segundos = novo.dataset.segundos; atual.dataset.rodando = novo.dataset.rodando;
                    relogios.delete(atual); atualizarCronometros();
                }
            }
        } catch (_) { /* A próxima sincronização retoma após uma falha de conexão. */ }
        finally { sincronizandoTarefa = false; }
    }
    setInterval(sincronizarTarefa, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) sincronizarTarefa(); });
    document.addEventListener('submit', async evento => {
        const form = evento.target;
        if (form.matches('[data-colaboracao-filtro]')) {
            evento.preventDefault();
            const url = new URL(form.action, location.origin); url.search = new URLSearchParams(new FormData(form));
            if (window.navigateTo) window.navigateTo(url.toString()); else location.assign(url);
            return;
        }
        if (!form.matches('[data-colaboracao-acao]')) return;
        evento.preventDefault();
        const root = form.closest('[data-colaboracao-assunto]');
        if (!root || root.dataset.salvando === '1') return;
        root.dataset.salvando = '1'; form.setAttribute('aria-busy', 'true');
        const dadosForm = new FormData(form);
        if (evento.submitter?.name) dadosForm.append(evento.submitter.name, evento.submitter.value);
        const botoes = [...root.querySelectorAll('button[type=submit]')];
        const estados = botoes.map(b => b.disabled); botoes.forEach(b => b.disabled = true);
        try {
            const resposta = await fetch(form.action, { method: 'POST', body: dadosForm, signal: AbortSignal.timeout(30000), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (resposta.redirected || !resposta.headers.get('Content-Type')?.includes('application/json')) throw new Error('Não foi possível confirmar a alteração. Confira o histórico antes de tentar novamente.');
            const dados = await resposta.json();
            if (!resposta.ok) throw new Error(Object.values(dados.errors || {}).flat().join(' ') || dados.message || 'Não foi possível salvar.');
            if (!root.isConnected) return;
            const nova = new DOMParser().parseFromString(dados.html || '', 'text/html').querySelector('[data-colaboracao-assunto]');
            if (!nova || nova.dataset.colaboracaoAssunto !== root.dataset.colaboracaoAssunto) throw new Error('Alteração salva. Abra novamente a tarefa para conferir o histórico atualizado.');
            aplicarDetalhe(root, nova, form, dados.mensagem);
        } catch (falha) { avisoLocal(root, falha.name === 'TimeoutError' ? 'A confirmação demorou. Seus campos foram preservados; confira o histórico antes de tentar novamente.' : (falha.message || 'Não foi possível salvar. Seus campos foram preservados.'), true); }
        finally { root.dataset.salvando = '0'; form.removeAttribute('aria-busy'); botoes.forEach((b, i) => b.disabled = estados[i]); }
    }, true);
    const modal = document.getElementById('modal-colaboracao');
    const corpo = document.getElementById('colaboracao-modal-corpo');
    const salvar = document.getElementById('colaboracao-modal-salvar');
    let gatilho, carregamento, enviando = false;
    const navegar = (url) => window.navigateTo ? window.navigateTo(url) : window.location.assign(url);
    window.fecharColaboracao = () => {
        if (enviando) return;
        const form = corpo.querySelector('[data-colaboracao-form]');
        if (form && urlModal) rascunhosModal.set(urlModal, capturarCampos(form));
        carregamento?.abort();
        window.modalPainel(modal.id, false);
        gatilho?.focus();
    };
    function erro(mensagem) {
        let aviso = corpo.querySelector('[data-colaboracao-erro]');
        if (!aviso) {
            aviso = document.createElement('div');
            aviso.dataset.colaboracaoErro = '';
            aviso.className = 'colab-notice colab-errors';
            aviso.setAttribute('role', 'alert');
            aviso.tabIndex = -1;
            corpo.prepend(aviso);
        }
        aviso.textContent = mensagem;
        aviso.focus();
    }
    async function abrir(url, link) {
        if (enviando) return;
        gatilho = link || document.activeElement;
        const anterior = corpo.querySelector('[data-colaboracao-form]');
        if (anterior && urlModal) rascunhosModal.set(urlModal, capturarCampos(anterior));
        urlModal = new URL(url, location.origin).toString();
        carregamento?.abort();
        const controle = new AbortController();
        carregamento = controle;
        const conversa = new URL(url, location.origin).searchParams.get('tipo') === 'conversa';
        modal.querySelector('#modal-colaboracao-titulo').textContent = conversa ? 'Conversar com a equipe' : 'Criar tarefa';
        salvar.textContent = conversa ? 'Iniciar conversa' : 'Criar tarefa';
        salvar.disabled = true;
        salvar.hidden = false;
        modal.querySelector('.mp-rodape button').textContent = 'Cancelar';
        corpo.textContent = 'Carregando formulário…';
        window.modalPainel(modal.id, true);
        modal.querySelector('button').focus();
        try {
            const resposta = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Colaboracao-Modal': '1', Accept: 'text/html' }, signal: controle.signal });
            if (controle.signal.aborted || carregamento !== controle) return;
            if (!resposta.ok || resposta.redirected) throw new Error('Não foi possível abrir o formulário. Atualize a página e tente novamente.');
            if (resposta.headers.get('Content-Type')?.includes('application/json')) {
                const dados = await resposta.json();
                window.fecharColaboracao();
                navegar(dados.url);
                return;
            }
            const html = await resposta.text();
            if (controle.signal.aborted || carregamento !== controle) return;
            corpo.innerHTML = html;
            restaurarCampos(corpo.querySelector('[data-colaboracao-form]'), rascunhosModal.get(urlModal));
            if (!corpo.querySelector('[data-colaboracao-form]')) throw new Error('Formulário indisponível. Atualize a página e tente novamente.');
            salvar.disabled = false;
            corpo.querySelector('[name=titulo]').focus();
        } catch (falha) {
            if (falha.name !== 'AbortError') { corpo.textContent = ''; erro(falha.message); }
        }
    }
    document.addEventListener('click', (evento) => {
        const link = evento.target.closest('a[href]');
        if (!link || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey || link.target === '_blank') return;
        const url = new URL(link.href, location.origin);
        if (url.origin !== location.origin || url.pathname !== '/app/tarefas/nova') return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        abrir(url.href, link);
    }, true);
    salvar.addEventListener('click', () => corpo.querySelector('form')?.requestSubmit());
    corpo.addEventListener('submit', async (evento) => {
        const form = evento.target.closest('[data-colaboracao-form]');
        if (!form) return;
        evento.preventDefault();
        if (enviando) return;
        enviando = true;
        salvar.disabled = true;
        corpo.querySelector('[data-colaboracao-erro]')?.remove();
        try {
            const resposta = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const dados = await resposta.json();
            if (!resposta.ok) {
                erro(Object.values(dados.errors || {}).flat().join(' ') || 'Não foi possível salvar. Revise os dados e tente novamente.');
                return;
            }
            rascunhosModal.delete(urlModal);
            // Confirmação sem mudar a página ou perder o contexto da origem.
            corpo.textContent = '';
            const confirmacao = document.createElement('div');
            confirmacao.className = 'colab colab-modal-form';
            const mensagem = document.createElement('p');
            mensagem.textContent = dados.mensagem;
            const link = document.createElement('a');
            link.href = dados.url;
            link.className = 'colab-btn colab-btn-primary';
            link.textContent = dados.tipo === 'tarefa' ? 'Abrir tarefa' : 'Abrir conversa';
            link.addEventListener('click', (e) => { e.preventDefault(); window.fecharColaboracao(); navegar(dados.url); });
            confirmacao.append(mensagem, link);
            corpo.append(confirmacao);
            salvar.hidden = true;
            modal.querySelector('.mp-rodape button').textContent = 'Fechar';
            link.focus();
            atualizarAvisos();
            document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo: '/app/tarefas' } }));
            if (document.querySelector('[data-colaboracao-lista]')) {
                // A criação direta responde em /nova; a lista se atualiza pela rota canônica.
                const url = new URL(location.href);
                if (url.pathname === '/app/tarefas/nova') url.pathname = '/app/tarefas';
                void atualizarLista(url).then(ok => { if (ok) document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo: '/app/tarefas' } })); });
            }
        } catch (_) { erro('Não foi possível confirmar o salvamento. Confira Tarefas e equipe antes de tentar novamente.'); }
        finally { enviando = false; salvar.disabled = false; }
    });
    document.addEventListener('keydown', (evento) => {
        if (modal.classList.contains('hidden')) return;
        if (evento.key === 'Escape') { evento.preventDefault(); window.fecharColaboracao(); }
        if (evento.key === 'Tab') {
            const focaveis = [...modal.querySelectorAll('a[href],button,input,select,textarea,[tabindex="0"]')].filter(el => !el.disabled && el.getClientRects().length);
            const primeiro = focaveis[0], ultimo = focaveis.at(-1);
            if (evento.shiftKey && document.activeElement === primeiro) { evento.preventDefault(); ultimo?.focus(); }
            else if (!evento.shiftKey && document.activeElement === ultimo) { evento.preventDefault(); primeiro?.focus(); }
        }
    });
    function abrirInicial() {
        const marcador = document.querySelector('[data-colaboracao-abrir]');
        if (!marcador) return;
        const url = marcador.dataset.colaboracaoAbrir;
        marcador.remove();
        abrir(url);
    }
    document.addEventListener('spa:navegou', () => { window.fecharColaboracao(); abrirInicial(); });
    abrirInicial();
})();
