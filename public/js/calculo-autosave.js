// Persistência compartilhada. Cada editor continua dono de suas entradas e da prévia PHP.
(function () {
    'use strict';
    window.criarAutosaveCalculo = function (root, opcoes) {
        if (window.AssistenteCalculo) return window.AssistenteCalculo.autosave(root, opcoes);
        const tipo = opcoes.tipo;
        const base = tipo === 'custo' ? '/app/custo-processo/' : '/app/atualizacao-judicial/';
        let id = Number(root.dataset.salvo) || null;
        let revisao = Number(root.dataset.revisao) || 0;
        let chave = new URL(location.href).searchParams.get('rascunho') || crypto.randomUUID();
        const prefixo = 'calculo-pendente:' + root.dataset.usuario + ':' + tipo + ':';
        let storageKey = prefixo + (id || chave);
        let pendente = null;
        try { pendente = JSON.parse(localStorage.getItem(storageKey) || 'null'); } catch (_) { /* opcional */ }
        if (pendente) { chave = pendente.chave; id = pendente.id || id; revisao = pendente.revisao; }
        let tocado = !!pendente || root.dataset.rascunho === '1';
        let versao = 0;
        let validado = null;
        let gravado = null;
        let concluido = null;
        let timer;
        let enviando = false;
        let conflito = false;
        let falhaSalvamento = false;
        const status = root.querySelector('[data-autosave-status]');
        const repetir = root.querySelector('[data-autosave-repetir]');
        const reabrir = root.querySelector('[data-autosave-reabrir]');
        const texto = (msg, erro = false) => {
            if (status) status.textContent = msg;
            if (repetir) repetir.hidden = !erro || conflito;
            if (reabrir) reabrir.hidden = !conflito;
        };
        function snapshot() { return JSON.stringify(opcoes.snapshot()); }
        function guardarLocal(dados) {
            try {
                localStorage.setItem(storageKey, JSON.stringify({ chave, id, revisao, dados: JSON.parse(dados) }));
            } catch (_) { /* A conta continua sendo o destino principal. */ }
        }
        function endereco() {
            if (!root.isConnected) return;
            const url = new URL(location.href);
            if (id) { url.pathname = base + id; url.searchParams.delete('rascunho'); }
            else url.searchParams.set('rascunho', chave);
            // Preserva metadados do histórico usados pelo SPA.
            history.replaceState({ ...history.state, url: url.pathname + url.search }, '', url.pathname + url.search);
        }
        async function enviar(url, dados, method = 'POST') {
            const resp = await fetch(url, {
                method, keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify(dados),
            }).catch(() => { throw new Error('Falha ao salvar na conta. Tente novamente.'); });
            const resposta = await resp.json().catch(() => ({}));
            if (!resp.ok) {
                if (resp.status === 409) conflito = true;
                throw new Error(resp.status === 409 ? 'A versão da conta mudou. Carregue-a para continuar.'
                    : resp.status === 419 || resp.status === 401 ? 'Sessão expirada. Entre novamente para salvar.'
                    : 'Falha ao salvar na conta. Tente novamente.');
            }
            return resposta;
        }
        function reconhecer(resposta) {
            id = resposta.id; revisao = resposta.revisao;
            root.dataset.salvo = id; root.dataset.revisao = revisao;
            const novaChave = prefixo + id;
            if (novaChave !== storageKey) {
                try { localStorage.removeItem(storageKey); } catch (_) { /* opcional */ }
                storageKey = novaChave;
            }
            endereco();
            const nome = root.querySelector('[data-m="titulo"], [data-campo="titulo"]');
            if (nome && resposta.titulo) nome.placeholder = resposta.titulo;
            opcoes.identificado?.(resposta);
        }
        async function flush() {
            clearTimeout(timer);
            if (!tocado || enviando || conflito) return;
            enviando = true;
            falhaSalvamento = false;
            const minha = versao;
            const dados = snapshot();
            let falhou = false;
            texto('Salvando…');
            try {
                if (gravado !== dados && concluido !== dados) {
                    const resposta = await enviar('/app/calculos/rascunho', {
                        tipo, id, chave, revisao, rascunho: JSON.parse(dados),
                    });
                    reconhecer(resposta);
                    gravado = dados;
                    guardarLocal(snapshot());
                }
                if (minha === versao && validado === dados && concluido !== dados) {
                    const corpo = JSON.parse(dados).dados;
                    corpo.titulo = (corpo.titulo || '').trim() || opcoes.titulo().slice(0, 255);
                    const resposta = await enviar(base + id, { ...corpo, automatico: true, revisao }, 'PUT');
                    reconhecer(resposta);
                    guardarLocal(snapshot());
                    concluido = dados;
                    root.dataset.rascunho = '0';
                }
                if (minha === versao) {
                    try { localStorage.removeItem(storageKey); } catch (_) { /* opcional */ }
                    texto(concluido === dados ? 'Salvo automaticamente na sua conta.' : 'Rascunho salvo. Aguardando resultado.');
                }
            } catch (erro) {
                falhou = true;
                falhaSalvamento = true;
                guardarLocal(snapshot());
                texto(erro.message, true);
            } finally {
                enviando = false;
                if (!falhou && (minha !== versao || (validado === snapshot() && concluido !== validado))) flush();
            }
        }
        const api = {
            recuperado: pendente?.dados || null,
            snapshot,
            changed() {
                tocado = true; versao++; validado = null;
                guardarLocal(snapshot()); endereco();
                if (conflito) { texto('A versão da conta mudou. Carregue-a para continuar.', true); return; }
                texto('Alterações pendentes. Salvando…');
                clearTimeout(timer); timer = setTimeout(flush, 600);
            },
            stage() { if (tocado) api.changed(); },
            valid(dados) {
                if (dados !== snapshot()) return;
                validado = dados;
                if (tocado) flush();
            },
            flush,
        };
        // Aguarda a persistência antes de voltar à ficha, inclusive uma gravação já em curso.
        root.addEventListener('click', async (event) => {
            const link = event.target.closest('[data-calculo-retorno]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();
            event.stopPropagation();
            if (link.dataset.salvando === '1') return;
            link.dataset.salvando = '1';
            try {
                while (enviando) await new Promise(resolve => setTimeout(resolve, 25));
                await flush();
                while (enviando) await new Promise(resolve => setTimeout(resolve, 25));
                if (conflito || falhaSalvamento || (tocado && gravado !== snapshot() && concluido !== snapshot())) return;
                if (link.dataset.calculoConcluir !== undefined && tocado && concluido !== snapshot()) {
                    texto('Aguarde o resultado e o salvamento antes de concluir.', true);
                    return;
                }
                if (window.spaNavigate) window.spaNavigate(link.href);
                else location.href = link.href;
            } finally { delete link.dataset.salvando; }
        });
        repetir?.addEventListener('click', flush);
        reabrir?.addEventListener('click', async () => {
            if (!await window.confirmarAcao('Carregar a versão da conta? As alterações ainda não salvas neste navegador serão descartadas.', 'Carregar Versão')) return;
            try { localStorage.removeItem(storageKey); } catch (_) { /* opcional */ }
            location.reload();
        });
        // Sai do SPA: dispara enquanto ainda temos a referência aos campos da página anterior.
        const observer = new MutationObserver(() => {
            if (!root.isConnected) { flush(); observer.disconnect(); window.removeEventListener('pagehide', sair); window.removeEventListener('online', online); }
        });
        observer.observe(document.body, { childList: true, subtree: true });
        function sair() { flush(); }
        function online() { if (root.isConnected) flush(); }
        window.addEventListener('pagehide', sair);
        window.addEventListener('online', online);
        texto(pendente ? 'Recuperamos alterações ainda não salvas na conta.' : root.dataset.rascunho === '1' ? 'Rascunho salvo na sua conta.' : id ? 'Salvo na sua conta.' : 'Salvamento automático ativado.');
        if (pendente) timer = setTimeout(flush, 600);
        return api;
    };
    window.dispatchEvent(new Event('calculo:autosave-pronto'));
})();
