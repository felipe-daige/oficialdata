// Documento isolado: usa os editores oficiais sem sidebar, SPA ou salvamento automático de resultado.
(() => {
    'use strict';
    const config = JSON.parse(document.getElementById('editor-config').textContent);
    let revisao = config.revisao, estado = config.estado || {}, timer, pendente = Promise.resolve();
    let alterado = false, conflito = false;
    const status = text => {
        const el = document.getElementById('editor-estado');
        if (el) {
            el.textContent = text;
            if (conflito) {
                const b = document.createElement('button'); b.type = 'button'; b.textContent = 'Carregar versão atual';
                b.style.cssText = 'display:block;min-height:44px;padding:8px;color:var(--ui-action)';
                b.addEventListener('click', () => location.reload()); el.append(b);
            }
        }
    };
    const tema = () => {
        const escuro = parent.document.documentElement.dataset.theme === 'dark';
        document.documentElement.dataset.theme = escuro ? 'dark' : 'light';
        document.documentElement.toggleAttribute('data-tema-escuro', escuro); // ver resources/css/dark-theme.css
        document.documentElement.style.colorScheme = escuro ? 'dark' : 'light';
    };
    tema();
    const temaObserver = new MutationObserver(tema);
    temaObserver.observe(parent.document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    async function post(url, dados, method = 'POST') {
        const resp = await fetch(url, { method, keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify(dados) });
        const data = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            if (resp.status === 409) conflito = true;
            throw new Error(resp.status === 409 ? 'O cálculo mudou. Reabra o cartão antes de continuar.' : Object.values(data.errors || {}).flat().join(' ') || data.message || 'Não foi possível salvar. Tente novamente.');
        }
        return data;
    }
    function guardar() {
        clearTimeout(timer);
        pendente = pendente.catch(() => {}).then(async () => {
            if (conflito) throw new Error('Reabra o cartão para carregar a versão atual.');
            if (!alterado) return;
            const copia = JSON.stringify(estado);
            const data = await post(location.pathname, { estado: JSON.parse(copia), revisao });
            revisao = data.revisao;
            if (JSON.stringify(estado) === copia) alterado = false;
            status('Rascunho guardado nesta conversa.');
        });
        return pendente;
    }
    function changed(snapshot) {
        estado = { ...estado, ...snapshot }; alterado = true;
        status('Guardando rascunho…'); clearTimeout(timer);
        timer = setTimeout(() => guardar().catch(e => status(e.message)), 800);
    }
    window.AssistenteCalculo = {
        config,
        estado: () => estado,
        changed,
        flush: guardar,
        autosave(root, opcoes) {
            let validado = null, salvando = false;
            const snapshot = () => JSON.stringify(opcoes.snapshot());
            return {
                recuperado: estado.dados ? estado : null,
                snapshot,
                changed() { validado = null; changed(JSON.parse(snapshot())); },
                stage() { changed(JSON.parse(snapshot())); },
                valid(s) { if (s === snapshot()) validado = s; },
                async flush() {
                    if (salvando) return;
                    if (!validado || validado !== snapshot()) { status('Confira as etapas e aguarde um resultado válido antes de salvar.'); return; }
                    salvando = true;
                    const conferiu = await window.confirmarAcao('Salvar este cálculo na sua conta? Confira antes as premissas e a memória.', 'Salvar Cálculo');
                    salvando = false;
                    if (!conferiu) return;
                    salvando = true;
                    try {
                        const dados = JSON.parse(validado).dados;
                        const base = config.tipo === 'custo' ? '/app/custo-processo' : '/app/atualizacao-judicial';
                        const titulo = dados.titulo || opcoes.titulo();
                        // Repetir o clique sem edição não cria outro cálculo.
                        const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(validado));
                        const assinatura = [...new Uint8Array(digest)].map(n => n.toString(16).padStart(2, '0')).join('');
                        if (estado.salvoAssinatura !== assinatura) {
                            const salvo = await post(estado.salvoId ? base + '/' + estado.salvoId : base, { ...dados, titulo, automatico: true, revisao: estado.salvoRevisao || 0 }, estado.salvoId ? 'PUT' : 'POST');
                            estado.salvoId = salvo.id; estado.salvoRevisao = salvo.revisao; estado.salvoAssinatura = assinatura;
                            alterado = true; await guardar();
                        }
                        status('Cálculo salvo na sua conta.');
                    } catch (e) { status(e.message); }
                    finally { salvando = false; }
                },
            };
        },
    };
    // A implementação oficial de Downloads é compartilhada com o app, sem carregar o SPA.
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-acao="salvar"]').forEach(b => { b.textContent = 'Confirmar e salvar'; });
    });
    window.addEventListener('pagehide', () => { temaObserver.disconnect(); if (alterado) guardar().catch(() => {}); });
})();
