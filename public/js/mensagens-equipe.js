(() => {
    if (window.__mensagensEquipe) return;
    window.__mensagensEquipe = true;
    const citacoes = new Map();
    let topoHistorico = null, contextoDaBusca = false;
    let pesquisaControle, pesquisaVersao = 0, termoBusca = '', antesBusca = null, buscando = false;
    const rascunhos = new Map(), arquivosRascunho = new Map(), conversas = new Map(), envios = new Map();
    let filtro = 'pendentes', assinaturaContatos = null, cursor = null, timer, intervalo = 3000, contatosEm = 0;
    function agendar(atraso = intervalo) {
        clearTimeout(timer);
        if (raiz?.isConnected && !document.hidden) timer = setTimeout(() => atualizar(), atraso);
    }
    let raiz, contatos = [], registros = new Map(), pessoa = '', carregando = false, enviando = false, controle, versao = 0;
    const elemento = (tag, classe, texto) => { const e = document.createElement(tag); if (classe) e.className = classe; if (texto !== undefined) e.textContent = texto; return e; };
    const iniciais = nome => nome.split(/\s+/).filter(Boolean).slice(0, 2).map(p => p[0]).join('').toUpperCase();
    const erro = texto => { if (!raiz?.isConnected) return; raiz.querySelectorAll('[data-msg-erro], [data-msg-inicio-erro]').forEach(e => { e.textContent = texto; e.hidden = !texto; }); };
    function mostrarCitacao() {
        const area = raiz?.querySelector('[data-msg-citacao]');
        if (!area) return;
        const citacao = citacoes.get(pessoa);
        area.hidden = !citacao;
        area.querySelector('[data-msg-citacao-texto]').textContent = citacao ? `${citacao.autor}: ${citacao.texto.slice(0, 240)}` : '';
    }
    function citar(r) {
        if (!raiz.querySelector('[data-msg-form]')) return;
        citacoes.set(pessoa, { id:r.id, autor:r.autor, texto:r.texto }); mostrarCitacao();
        raiz.querySelector('textarea').focus();
    }
    function acoesMensagem(bolha, r) {
        if (r.citacao) {
            const citacao = elemento('button', 'msg-citacao', `${r.citacao.autor}: ${r.citacao.texto}`);
            citacao.type = 'button'; citacao.addEventListener('click', () => localizar(r.citacao.id));
            bolha.append(citacao);
        }
        if (raiz.querySelector('[data-msg-form]')) {
            const responder = elemento('button', 'msg-responder', 'Responder'); responder.type = 'button';
            responder.addEventListener('click', () => citar(r)); bolha.append(responder);
        }
    }
    function abrirPesquisa() {
        const historico = raiz.querySelector('[data-msg-historico]');
        if (!historico.hidden) topoHistorico = historico.scrollTop;
        controle?.abort(); versao++; carregando = false;
        historico.hidden = true; agendar();
    }
    function fecharPesquisa() {
        pesquisaControle?.abort(); pesquisaVersao++; buscando = false;
        raiz.querySelector('[data-msg-pesquisa]').hidden = true;
        raiz.querySelector('[data-msg-contexto]').hidden = true;
        const historico = raiz.querySelector('[data-msg-historico]'); historico.hidden = false; desenhar();
        if (topoHistorico !== null) historico.scrollTop = topoHistorico;
        topoHistorico = null; agendar(0);
    }
    async function consultarHistorico(params) {
        const atual = raiz, destino = pessoa;
        pesquisaControle?.abort(); const controller = new AbortController(); pesquisaControle = controller;
        const timeout = setTimeout(() => controller.abort(), 15000);
        if (pessoa) params.set('pessoa', pessoa);
        try {
            const resposta = await fetch('/app/mensagens/dados?' + params, { headers:{Accept:'application/json'}, signal:controller.signal, cache:'no-store' });
            if (controller.signal.aborted || raiz !== atual || pessoa !== destino || !atual.isConnected) throw new DOMException('Consulta cancelada', 'AbortError');
            if (resposta.status === 403 || resposta.status === 404) { registros.clear(); conversas.delete(pessoa); citacoes.delete(pessoa); mostrarCitacao(); raiz.querySelector('[data-msg-lista]').replaceChildren(); raiz.querySelector('[data-msg-resultados]').replaceChildren(); raiz.querySelector('[data-msg-contexto-lista]').replaceChildren(); }
            if (!resposta.ok || resposta.redirected) throw new Error('Não foi possível consultar esta conversa. Tente novamente.');
            return await resposta.json();
        } finally { clearTimeout(timeout); }
    }
    function destacar(texto, termo) {
        const p = elemento('p', 'msg-texto');
        // Índices vêm do próprio texto; nenhum trecho é interpretado como HTML.
        const baixo = texto.toLocaleLowerCase('pt-BR'), busca = termo.toLocaleLowerCase('pt-BR');
        let inicio = 0, indice;
        while (busca && (indice = baixo.indexOf(busca, inicio)) !== -1) {
            p.append(document.createTextNode(texto.slice(inicio, indice)), elemento('mark', '', texto.slice(indice, indice + termo.length)));
            inicio = indice + termo.length;
        }
        p.append(document.createTextNode(texto.slice(inicio))); return p;
    }
    async function buscarHistorico(mais = false) {
        const termo = raiz.querySelector('#msg-termo').value.trim();
        if (mais && (buscando || termo !== termoBusca)) return;
        const token = ++pesquisaVersao, atual = raiz;
        pesquisaControle?.abort(); buscando = true;
        const lista = atual.querySelector('[data-msg-resultados]'), status = atual.querySelector('[data-msg-busca-status]');
        if (!mais) { lista.replaceChildren(); antesBusca = null; termoBusca = termo; }
        atual.querySelector('[data-msg-busca-mais]').hidden = true;
        if (!termo) { status.textContent = 'Digite um termo para buscar no histórico completo.'; buscando = false; return; }
        status.textContent = 'Buscando…';
        const params = new URLSearchParams({busca:termo}); if (mais && antesBusca) params.set('antes', antesBusca);
        try {
            const dados = await consultarHistorico(params);
            if (token !== pesquisaVersao || atual !== raiz || !atual.isConnected) return;
            for (const r of dados.registros) {
                const b = elemento('button', 'msg-resultado'); b.type = 'button';
                b.append(elemento('strong', '', r.autor), destacar(r.texto, termo), elemento('time', '', new Date(r.quando).toLocaleString('pt-BR')));
                b.addEventListener('click', () => localizar(r.id)); lista.append(b);
            }
            antesBusca = dados.registros.at(-1)?.id ?? antesBusca;
            status.textContent = lista.children.length ? `${lista.children.length} mensagens encontradas` : 'Nenhuma mensagem encontrada.';
            atual.querySelector('[data-msg-busca-mais]').hidden = !dados.mais;
        } catch (e) {
            if (token === pesquisaVersao && atual === raiz) { status.textContent = e.name === 'AbortError' ? 'A busca demorou. Tente novamente.' : e.message; atual.querySelector('[data-msg-busca-mais]').hidden = !mais; }
        } finally { if (token === pesquisaVersao) buscando = false; }
    }
    async function localizar(id) {
        const atual = raiz, token = ++pesquisaVersao; buscando = false;
        if (atual.querySelector('[data-msg-contexto]').hidden) contextoDaBusca = !atual.querySelector('[data-msg-pesquisa]').hidden;
        atual.querySelector('[data-msg-fechar-contexto]').textContent = contextoDaBusca ? 'Voltar à busca' : 'Voltar ao histórico';
        abrirPesquisa();
        atual.querySelector('[data-msg-contexto]').hidden = false;
        atual.querySelector('[data-msg-historico]').hidden = true;
        atual.querySelector('[data-msg-pesquisa]').hidden = true;
        const lista = atual.querySelector('[data-msg-contexto-lista]'), status = atual.querySelector('[data-msg-contexto-status]');
        lista.replaceChildren(); status.textContent = 'Localizando mensagem…';
        try {
            const dados = await consultarHistorico(new URLSearchParams({localizar:id}));
            if (token !== pesquisaVersao || atual !== raiz || !atual.isConnected) return;
            for (const r of dados.registros) {
                const bolha = elemento('article', 'msg-bubble' + (r.propria ? ' msg-propria' : ''));
                bolha.append(elemento('strong', 'msg-autor', r.autor)); acoesMensagem(bolha, r);
                bolha.append(elemento('p', 'msg-texto', r.texto), elemento('time', 'msg-quando', new Date(r.quando).toLocaleString('pt-BR')));
                for (const anexo of r.anexos) { const a = elemento('a', 'msg-arquivo', anexo.nome); a.href = anexo.url; bolha.append(a); }
                if (r.id === Number(id)) { bolha.dataset.msgAlvo = ''; bolha.tabIndex = -1; }
                lista.append(bolha);
            }
            status.textContent = 'Mensagem no contexto original';
            const alvo = lista.querySelector('[data-msg-alvo]'); alvo?.scrollIntoView({block:'center'}); alvo?.focus({preventScroll:true});
        } catch (e) { if (token === pesquisaVersao && atual === raiz) status.textContent = e.name === 'AbortError' ? 'A localização demorou. Tente novamente.' : e.message; }
    }
    function listarContatos() {
        if (!raiz?.isConnected) return;
        const busca = raiz.querySelector('#msg-busca').value.toLocaleLowerCase('pt-BR');
        const assinatura = JSON.stringify([contatos, busca, pessoa, filtro, raiz.dataset.aberta]);
        if (assinatura === assinaturaContatos) return;
        assinaturaContatos = assinatura;
        const nav = raiz.querySelector('[data-msg-contatos]'); nav.replaceChildren();
        for (const c of contatos.filter(c => c.geral || c.nome.toLocaleLowerCase('pt-BR').includes(busca))) {
            const link = elemento('a', 'msg-contact');
            link.href = '/app/mensagens?' + new URLSearchParams(c.pessoa ? { pessoa: c.pessoa, abrir: '1' } : { abrir: '1' });
            link.dataset.msgPessoa = c.pessoa || '';
            if (String(c.pessoa || '') === pessoa && raiz.dataset.aberta === '1') link.setAttribute('aria-current', 'page');
            if (c.nao_lidas) link.classList.add('msg-contact-pendente');
            link.append(elemento('span', 'msg-avatar', c.geral ? 'G' : iniciais(c.nome)));
            const body = elemento('span', 'msg-contact-body'); body.append(elemento('strong', '', c.nome), elemento('span', 'msg-preview', c.ultima)); link.append(body);
            const meta = elemento('span', 'msg-contact-meta');
            if (c.quando) meta.append(elemento('time', '', new Date(c.quando).toLocaleDateString('pt-BR', { day:'2-digit', month:'2-digit' })));
            else meta.append(elemento('span', 'msg-contact-tipo', c.geral ? 'Equipe' : 'Individual'));
            if (c.nao_lidas) { const badge = elemento('span', 'msg-count', String(c.nao_lidas)); badge.setAttribute('aria-label', `${c.nao_lidas} mensagens não lidas`); meta.append(badge); }
            link.append(meta);
            nav.append(link);
        }
        if (!nav.children.length) nav.append(elemento('p', 'msg-state', 'Nenhuma pessoa encontrada.'));
        const inicio = raiz.querySelector('[data-msg-pendentes]'); inicio.replaceChildren();
        raiz.querySelector('[data-msg-total]').textContent = String(contatos.filter(c => c.nao_lidas).length);
        raiz.querySelectorAll('[data-msg-filtro]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.msgFiltro === filtro)));
        const encontrados = contatos.filter(c => c.nome.toLocaleLowerCase('pt-BR').includes(busca) && (filtro === 'todas' || c.nao_lidas));
        for (const c of encontrados) {
            const cartao = elemento('a', 'msg-card' + (c.nao_lidas ? ' msg-card-pendente' : ''));
            cartao.href = '/app/mensagens?' + new URLSearchParams(c.pessoa ? { pessoa:c.pessoa, abrir:'1' } : { abrir:'1' }); cartao.dataset.msgPessoa = c.pessoa || '';
            const topo = elemento('div', 'msg-card-topo'); topo.append(elemento('span', 'msg-avatar', c.geral ? 'G' : iniciais(c.nome)));
            const titulo = elemento('div', 'msg-card-titulo'); titulo.append(elemento('strong', '', c.nome), elemento('span', 'colab-muted', c.geral ? 'Conversa da equipe' : 'Conversa individual')); topo.append(titulo);
            cartao.append(topo, elemento('p', 'msg-card-preview', c.ultima));
            const rodape = elemento('div', 'msg-card-rodape');
            rodape.append(elemento('span', c.nao_lidas ? 'msg-card-status' : 'colab-muted', c.nao_lidas ? `${c.nao_lidas} ${c.nao_lidas === 1 ? 'mensagem não lida' : 'mensagens não lidas'}` : 'Nenhuma mensagem pendente'), elemento('span', 'msg-card-abrir', 'Abrir conversa ↗')); cartao.append(rodape); inicio.append(cartao);
        }
        if (!encontrados.length) {
            const vazio = elemento('div', 'msg-inicio-vazio'); vazio.append(elemento('span', 'msg-avatar', '✓'), elemento('h3', '', busca ? 'Nenhuma conversa encontrada' : 'Tudo em dia'), elemento('p', 'colab-muted', busca ? 'Tente outro nome na busca.' : 'Você leu todas as mensagens. Escolha Todas as conversas para falar com alguém.')); inicio.append(vazio);
        }
    }
    function desenhar(anteriores = false) {
        const historico = raiz.querySelector('[data-msg-historico]');
        if (historico.hidden) return;
        const altura = historico.scrollHeight, topo = historico.scrollTop;
        const embaixo = altura - topo - historico.clientHeight < 100;
        const lista = raiz.querySelector('[data-msg-lista]');
        const primeira = !lista.querySelector('[data-msg-registro]');
        if (registros.size) lista.querySelectorAll('.msg-state').forEach(e => e.remove());
        const existentes = new Map([...lista.querySelectorAll('[data-msg-registro]')].map(e => [Number(e.dataset.msgRegistro), e]));
        let posicao = 0;
        for (const r of [...registros.values()].sort((a,b) => a.id - b.id)) {
            const existente = existentes.get(r.id);
            if (existente && r.propria) {
                const recibo = existente.querySelector('[data-msg-confirmacao]');
                if (recibo) { recibo.textContent = r.lida ? '✓✓ Lida' : '✓ Enviada'; recibo.classList.toggle('msg-lida', !!r.lida); }
            }
            if (existente) { if (lista.children[posicao] !== existente) lista.insertBefore(existente, lista.children[posicao] || null); posicao++; continue; }
            const bolha = elemento('article', `msg-bubble${r.propria ? ' msg-propria' : ''}`);
            bolha.append(elemento('p', 'msg-autor', r.propria ? 'Você' : r.autor));
            acoesMensagem(bolha, r); bolha.append(elemento('p', 'msg-texto', r.texto));
            for (const anexo of r.anexos) { const a = elemento('a', 'msg-arquivo', anexo.nome); a.href = anexo.url; bolha.append(a); }
            const data = new Date(r.quando); const horario = elemento('time', 'msg-quando', data.toLocaleString('pt-BR', { day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit' })); horario.dateTime = r.quando; bolha.append(horario);
            if (r.propria) { const recibo = elemento('span', 'msg-confirmacao' + (r.lida ? ' msg-lida' : ''), r.lida ? '✓✓ Lida' : '✓ Enviada'); recibo.dataset.msgConfirmacao = ''; recibo.title = r.lida ? 'Leitura confirmada pelos destinatários' : 'Mensagem confirmada pelo servidor'; bolha.append(recibo); }
            bolha.dataset.msgRegistro = r.id;
            lista.insertBefore(bolha, lista.children[posicao] || null); posicao++;
        }
        if (!registros.size) { lista.replaceChildren(); lista.append(elemento('p', 'msg-state', pessoa ? 'Comece a conversa. Só vocês dois poderão ler.' : 'Este é o espaço de toda a equipe. Envie a primeira mensagem.')); }
        if (anteriores) historico.scrollTop = topo + historico.scrollHeight - altura;
        else if (embaixo || primeira) historico.scrollTop = historico.scrollHeight;
    }
    async function atualizar(anteriores = false) {
        if (!raiz?.isConnected || document.hidden || carregando) return;
        carregando = true;
        const atual = raiz, token = versao, destino = pessoa;
        clearTimeout(timer);
        controle = new AbortController();
        const requisicao = controle;
        const timeout = setTimeout(() => requisicao.abort(), 30000);
        let proxima = null;
        try {
            const params = new URLSearchParams(); if (destino) params.set('pessoa', destino);
            if (anteriores && registros.size) params.set('antes', Math.min(...registros.keys()));
            else if (cursor !== null) params.set('depois', cursor);
            if (contatos.length && Date.now() - contatosEm < 30000) params.set('contatos', '0');
            [...registros.values()].filter(r => r.propria && !r.lida).slice(-50).forEach(r => params.append('confirmar[]', r.id));
            const headers = { Accept:'application/json' };
            const historico = atual.querySelector('[data-msg-historico]');
            // Só marcar leitura com a conversa visível e no fim, sem consumir avisos ao buscar a lista.
            if (atual.dataset.aberta === '1' && !historico.hidden && historico.scrollHeight - historico.scrollTop - historico.clientHeight < 100) {
                headers['X-Mensagens-Leitura'] = '1';
                // Uma conversa já carregada também precisa confirmar leitura ao reabrir.
                [...registros.keys()].sort((a,b) => a - b).slice(-50).forEach(id => params.append('lidos[]', id));
            }
            const response = await fetch('/app/mensagens/dados?' + params, { headers, signal: controle.signal, cache:'no-store' });
            if ((response.status === 403 || response.status === 404) && token === versao && raiz === atual) { registros.clear(); conversas.delete(destino); citacoes.delete(destino); mostrarCitacao(); pesquisaControle?.abort(); pesquisaVersao++; atual.querySelector('[data-msg-resultados]').replaceChildren(); atual.querySelector('[data-msg-contexto-lista]').replaceChildren(); atual.querySelector('[data-msg-lista]').replaceChildren(); }
            if (!response.ok || response.redirected) throw new Error(response.status === 403 || response.status === 404 ? 'Esta conversa não está disponível para seu acesso. Atualize a página.' : 'Não foi possível atualizar as mensagens. Tentaremos novamente.');
            const dados = await response.json();
            if (raiz !== atual || token !== versao || !atual.isConnected) return;
            if (dados.contatos) {
                contatos = dados.contatos; contatosEm = Date.now(); listarContatos();
            }
            if (dados.titulo) {
                atual.querySelector('[data-msg-titulo]').textContent = dados.titulo;
                atual.querySelector('[data-msg-subtitulo]').textContent = dados.subtitulo;
                atual.querySelector('[data-msg-avatar]').textContent = destino ? iniciais(dados.titulo) : 'G';
                atual.querySelector('[data-msg-geral]').hidden = !!destino;
            }
            const mudou = dados.registros.some(r => !registros.has(r.id));
            dados.registros.forEach(r => registros.set(r.id, r));
            // Só a leitura sequencial avança o cursor. POST pode confirmar um ID além de mensagens ainda não recebidas.
            if (!anteriores) {
                cursor = Math.max(cursor || 0, ...dados.registros.map(r => r.id));
                intervalo = dados.registros.length ? 3000 : Math.min(10000, intervalo * 1.5);
                if (params.has('depois') && dados.mais) proxima = 0;
            }
            const confirmou = (dados.confirmacoes || []).some(c => registros.has(c.id) && registros.get(c.id).lida !== c.lida);
            (dados.confirmacoes || []).forEach(c => { if (registros.has(c.id)) registros.get(c.id).lida = c.lida; });
            if (mudou || confirmou || !registros.size) desenhar(anteriores);
            if (!params.has('depois')) atual.querySelector('[data-msg-antigas]').hidden = !dados.mais;
            if (!enviando) erro('');
        } catch (e) {
            if (raiz === atual && token === versao) {
                intervalo = Math.min(30000, Math.max(3000, intervalo * 2));
                erro(e.name === 'AbortError' ? 'A atualização demorou. Tentaremos novamente.' : e.message);
            }
        } finally {
            clearTimeout(timeout);
            if (token === versao) { carregando = false; agendar(proxima ?? intervalo); }
        }
    }
    function guardarConversa() {
        if (!raiz) return;
        const campo = raiz.querySelector('textarea'), arquivo = raiz.querySelector('[type=file]');
        if (campo) rascunhos.set(pessoa, campo.value);
        if (arquivo) arquivosRascunho.set(pessoa, [...arquivo.files]);
        conversas.set(pessoa, { registros, cursor, mais: !raiz.querySelector('[data-msg-antigas]').hidden,
            topo: topoHistorico ?? raiz.querySelector('[data-msg-historico]').scrollTop });
        // Limita memória sem apagar rascunhos que ainda não foram enviados.
        if (conversas.size > 20) conversas.delete(conversas.keys().next().value);
    }
    function restaurarRascunho() {
        mostrarCitacao();
        const campo = raiz.querySelector('textarea'), arquivo = raiz.querySelector('[type=file]');
        if (campo) campo.value = rascunhos.get(pessoa) || '';
        if (arquivo) {
            arquivo.value = '';
            if (typeof DataTransfer !== 'undefined') {
                const transferencia = new DataTransfer();
                (arquivosRascunho.get(pessoa) || []).forEach(f => transferencia.items.add(f));
                arquivo.files = transferencia.files;
            }
        }
    }
    function selecionar(url) {
        const alvo = new URL(url, location.origin);
        const destino = alvo.searchParams.get('pessoa') || '';
        const aberta = alvo.searchParams.has('abrir') ? alvo.searchParams.get('abrir') === '1' : !!destino;
        if (!aberta) fecharPesquisa();
        if (destino === pessoa) {
            raiz.dataset.aberta = aberta ? '1' : '0';
            listarContatos(); atualizar();
            return true;
        }
        fecharPesquisa(); guardarConversa(); controle?.abort(); versao++; carregando = false;
        termoBusca = ''; antesBusca = null; raiz.querySelector('#msg-termo').value = ''; raiz.querySelector('[data-msg-resultados]').replaceChildren(); raiz.querySelector('[data-msg-busca-status]').textContent = ''; raiz.querySelector('[data-msg-busca-mais]').hidden = true;
        pessoa = destino; raiz.dataset.pessoa = destino; raiz.dataset.aberta = aberta ? '1' : '0';
        const campoPessoa = raiz.querySelector('[name=pessoa]'); if (campoPessoa) campoPessoa.value = pessoa;
        const anterior = conversas.get(pessoa);
        registros = anterior?.registros || new Map(); cursor = anterior?.cursor ?? null; intervalo = 3000; contatosEm = 0;
        restaurarRascunho(); erro('');
        const contato = contatos.find(c => String(c.pessoa || '') === pessoa);
        raiz.querySelector('[data-msg-titulo]').textContent = contato?.nome || (pessoa ? 'Conversa individual' : 'Geral da equipe');
        raiz.querySelector('[data-msg-subtitulo]').textContent = pessoa ? 'Conversa individual · somente vocês dois' : 'Todos os membros ativos da equipe';
        raiz.querySelector('[data-msg-avatar]').textContent = pessoa ? iniciais(contato?.nome || 'Conversa') : 'G';
        raiz.querySelector('[data-msg-geral]').hidden = !!pessoa;
        raiz.querySelector('[data-msg-antigas]').hidden = !anterior?.mais;
        raiz.querySelector('[data-msg-lista]').replaceChildren();
        if (anterior) { desenhar(); raiz.querySelector('[data-msg-historico]').scrollTop = anterior.topo; }
        else raiz.querySelector('[data-msg-lista]').append(elemento('p', 'msg-state', 'Carregando mensagens…'));
        listarContatos(); atualizar();
        return true;
    }
    document.addEventListener('spa:navegacao-local', evento => {
        const alvo = new URL(evento.detail.url, location.origin);
        if (!raiz?.isConnected || alvo.origin !== location.origin || alvo.pathname !== '/app/mensagens' || location.pathname !== '/app/mensagens') return;
        evento.preventDefault();
        evento.detail.render = () => !enviando && selecionar(alvo);
    });
    function descobrir() {
        const nova = document.querySelector('[data-mensagens]');
        if (nova === raiz) return;
        pesquisaControle?.abort(); pesquisaVersao++; buscando = false;
        guardarConversa(); topoHistorico = null; controle?.abort(); versao++; raiz = nova; carregando = false; registros = new Map(); cursor = null; intervalo = 3000; contatosEm = 0; contatos = []; assinaturaContatos = null; clearTimeout(timer);
        if (!raiz) return;
        pessoa = raiz.dataset.pessoa || '';
        const anterior = conversas.get(pessoa);
        registros = anterior?.registros || new Map();
        cursor = anterior?.cursor ?? null;
        // Snapshots conservam bolhas, mas não os listeners de responder/citação.
        // Recriar a partir da memória também evita o lampejo vazio na reentrada.
        raiz.querySelector('[data-msg-lista]').replaceChildren();
        restaurarRascunho();
        if (anterior) {
            desenhar();
            raiz.querySelector('[data-msg-historico]').scrollTop = anterior.topo;
            raiz.querySelector('[data-msg-antigas]').hidden = !anterior.mais;
        }
        atualizar();
    }
    document.addEventListener('click', event => {
        if (event.target.closest('[data-msg-cancelar-citacao]')) { citacoes.delete(pessoa); mostrarCitacao(); }
        if (event.target.closest('[data-msg-buscar]')) { abrirPesquisa(); raiz.querySelector('[data-msg-contexto]').hidden = true; raiz.querySelector('[data-msg-historico]').hidden = true; raiz.querySelector('[data-msg-pesquisa]').hidden = false; raiz.querySelector('#msg-termo').focus(); }
        if (event.target.closest('[data-msg-fechar-busca]')) { fecharPesquisa(); raiz.querySelector('[data-msg-buscar]').focus(); }
        if (event.target.closest('[data-msg-fechar-contexto]')) { pesquisaControle?.abort(); pesquisaVersao++; if (contextoDaBusca) { raiz.querySelector('[data-msg-contexto]').hidden = true; raiz.querySelector('[data-msg-pesquisa]').hidden = false; raiz.querySelector('#msg-termo').focus(); } else { fecharPesquisa(); raiz.querySelector('[data-msg-buscar]').focus(); } }
        if (event.target.closest('[data-msg-busca-mais]')) buscarHistorico(true);
        const botaoFiltro = event.target.closest('[data-msg-filtro]');
        if (botaoFiltro) { filtro = botaoFiltro.dataset.msgFiltro; listarContatos(); }
        const link = event.target.closest('[data-msg-pessoa]');
        if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            if (enviando) { event.preventDefault(); return; }
            event.preventDefault();
            if (window.navigateTo) window.navigateTo(link.href); else location.assign(link.href);
        }
        if (event.target.closest('[data-msg-voltar]')) {
            if (enviando) return;
            const url = '/app/mensagens' + (pessoa ? '?pessoa=' + encodeURIComponent(pessoa) + '&abrir=0' : '');
            if (window.navigateTo) window.navigateTo(url); else { raiz.dataset.aberta = '0'; listarContatos(); }
        }
        if (event.target.closest('[data-msg-antigas]')) atualizar(true);
    });
    document.addEventListener('input', event => { if (event.target.id === 'msg-termo') { pesquisaControle?.abort(); pesquisaVersao++; buscando = false; raiz.querySelector('[data-msg-busca-mais]').hidden = true; raiz.querySelector('[data-msg-busca-status]').textContent = 'Pressione Buscar para consultar o histórico.'; raiz.querySelector('[data-msg-resultados]').replaceChildren(); } if (event.target.id === 'msg-busca' || event.target.id === 'msg-inicio-busca') { const valor = event.target.value; raiz.querySelector('#msg-busca').value = valor; raiz.querySelector('#msg-inicio-busca').value = valor; listarContatos(); } if (event.target.id === 'msg-texto') rascunhos.set(pessoa, event.target.value); });
    document.addEventListener('keydown', event => {
        if (event.target.id === 'msg-texto' && event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); if (!enviando) event.target.form.requestSubmit(); }
    });
    document.addEventListener('submit', async event => {
        if (event.target.matches('[data-msg-busca-form]')) { event.preventDefault(); buscarHistorico(); return; }
        const form = event.target.closest('[data-msg-form]'); if (!form) return;
        event.preventDefault(); if (enviando) return;
        const files = form.querySelector('[type=file]').files;
        if (files.length > 3 || [...files].some(f => f.size > 10 * 1024 * 1024)) { erro('Selecione até 3 arquivos de no máximo 10 MB cada.'); return; }
        if (!form.querySelector('textarea').value.trim()) { erro('Escreva uma mensagem.'); return; }
        const atual = raiz, destino = pessoa, registrosEnvio = registros;
        const textoEnviado = form.querySelector('textarea').value;
        const citacaoEnviada = citacoes.get(destino);
        const assinatura = JSON.stringify([textoEnviado, citacaoEnviada?.id, [...files].map(f => [f.name, f.size, f.lastModified])]);
        let envio = envios.get(destino);
        if (!envio || envio.assinatura !== assinatura) {
            const bytes = crypto.getRandomValues(new Uint8Array(16)); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
            const hex = [...bytes].map(b => b.toString(16).padStart(2, '0')).join('');
            envio = { assinatura, id: `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}` };
            envios.set(destino, envio);
        }
        const corpo = new FormData(form); corpo.set('envio_id', envio.id); if (citacaoEnviada) corpo.set('resposta_id', citacaoEnviada.id);
        enviando = true; const botao = form.querySelector('[type=submit]'); botao.disabled = true; botao.textContent = 'Enviando…'; erro('');
        const envioControle = new AbortController();
        const envioTimeout = setTimeout(() => envioControle.abort(), 30000);
        try {
            const response = await fetch(form.action, { method:'POST', body:corpo, signal:envioControle.signal, headers:{Accept:'application/json'} });
            const dados = await response.json();
            if (!response.ok || response.redirected) throw new Error(Object.values(dados.errors || {}).flat().join(' ') || dados.message || 'Não foi possível enviar. Tente novamente.');
            envios.delete(destino);
            if (citacoes.get(destino) === citacaoEnviada) citacoes.delete(destino);
            if (raiz === atual && pessoa === destino) mostrarCitacao();
            registrosEnvio.set(dados.registro.id, dados.registro);
            if (rascunhos.get(destino) === textoEnviado) rascunhos.delete(destino);
            arquivosRascunho.delete(destino);
            if (raiz === atual && atual.isConnected && pessoa === destino) {
                if (rascunhos.get(destino) === textoEnviado) rascunhos.delete(destino);
                if (form.querySelector('textarea').value === textoEnviado) form.querySelector('textarea').value = '';
                arquivosRascunho.delete(destino); form.querySelector('[type=file]').value = '';
                const hist = atual.querySelector('[data-msg-historico]'); hist.scrollTop = hist.scrollHeight;
                registros.set(dados.registro.id, dados.registro);
                desenhar();
                intervalo = 3000; contatosEm = 0;
                agendar(0);
                form.querySelector('textarea').focus();
            }
        } catch (e) { if (raiz === atual) erro(e.name === 'AbortError' ? 'O envio demorou. Tente novamente; sua mensagem foi preservada.' : (e.message || 'Falha de conexão. Sua mensagem foi preservada.')); }
        finally { clearTimeout(envioTimeout); enviando = false; botao.disabled = false; botao.textContent = 'Enviar ↗'; }
    });
    new MutationObserver(descobrir).observe(document.getElementById('app') || document.body, { childList:true, subtree:true });
    document.addEventListener('visibilitychange', () => { clearTimeout(timer); if (!document.hidden) { intervalo = 3000; contatosEm = 0; atualizar(); } });
    window.addEventListener('online', () => { intervalo = 3000; atualizar(); });
    descobrir();
})();
