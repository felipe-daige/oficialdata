(function () {
    'use strict';

    let root = null;
    let raizAtiva = null;
    let versaoLista = 0;
    let urls = {};
    // Só memória da aba, isolada por ator e conversa; nunca localStorage ou servidor.
    const rascunhos = new Map();
    let versaoConversa = 0;
    let observadorTexto = null;
    function ajustarAlturaMensagem() {
        const texto = $('wa-texto');
        if (!texto || !texto.getClientRects().length) return;
        const limite = Math.max(96, Math.min(260, (window.visualViewport?.height || window.innerHeight) * 0.3));
        const estilo = getComputedStyle(texto);
        const bordas = parseFloat(estilo.borderTopWidth) + parseFloat(estilo.borderBottomWidth);
        texto.style.height = '0px';
        const altura = Math.max(64, texto.scrollHeight + bordas);
        texto.style.height = Math.min(altura, limite) + 'px';
        texto.style.overflowY = altura > limite ? 'auto' : 'hidden';
    }
    function chaveRascunho(id = state.conversaAtual) {
        return String(root?.dataset.atorId || '') + ':' + String(id || '');
    }
    function guardarRascunho() {
        const texto = $('wa-texto');
        if (texto && state.conversaAtual) rascunhos.set(chaveRascunho(), {texto: texto.value, em: Date.now()});
    }
    function restaurarRascunho() {
        const texto = $('wa-texto'), salvo = rascunhos.get(chaveRascunho());
        if (texto) texto.value = salvo && Date.now() - salvo.em < 30 * 60 * 1000 ? salvo.texto : '';
        ajustarAlturaMensagem();
    }
    let state = {
        filtro: 'todas',
        q: '',
        conversaAtual: null,
        eventSource: null,
        buscaTimer: null,
        // Debounce PRÓPRIO do modal de nova conversa: compartilhar `buscaTimer` com a busca da
        // lista faria um cancelar o outro enquanto os dois campos estivessem em uso.
        contatosTimer: null,
    };

    function $(id) {
        return document.getElementById(id);
    }

    function getCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function urlMensagens(id) {
        return urls.mensagens.replace('__ID__', id);
    }

    function urlPerfil(id) {
        return urls.perfil.replace('__ID__', id);
    }

    function urlEnviar(id) {
        return urls.enviar.replace('__ID__', id);
    }

    function fecharSse() {
        if (state.eventSource) {
            try { state.eventSource.close(); } catch (e) {}
            state.eventSource = null;
        }
    }

    function fetchLista() {
        const versao = ++versaoLista;
        const params = new URLSearchParams({ filtro: state.filtro, q: state.q });
        if (state.conversaAtual) params.set('conversa', state.conversaAtual);

        fetch(urls.lista + '?' + params.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => r.json())
            .then((data) => {
                if (versao !== versaoLista || !root?.isConnected) return;
                const lista = $('wa-lista');
                if (lista) lista.innerHTML = data.html || '';
                atualizarContagens(data.contagens);
            })
            .catch(() => {});
    }

    function lembrarContexto() {
        if (!root?.isConnected || location.pathname !== '/app/whatsapp') return;
        const url = new URL(location.href);
        if (state.conversaAtual) url.searchParams.set('conversa', state.conversaAtual);
        else url.searchParams.delete('conversa');
        if (state.filtro !== 'todas') url.searchParams.set('filtro', state.filtro);
        else url.searchParams.delete('filtro');
        if (state.q) url.searchParams.set('q', state.q);
        else url.searchParams.delete('q');
        root.dataset.conversaAtual = state.conversaAtual || '';
        // Lembrar o contexto na URL é conveniência: se o navegador recusar (limite de chamadas),
        // a tela segue funcionando.
        try {
            history.replaceState(history.state, '', url.pathname + url.search);
        } catch (e) { /* sem URL atualizada, sem quebra */ }
    }

    // As abas ficam FORA do #wa-lista (o campo de busca está entre elas e a lista, e recriá-lo
    // apagaria o que está sendo digitado), então o contador é atualizado à parte.
    function atualizarContagens(contagens) {
        if (!contagens) return;

        Object.keys(contagens).forEach((chave) => {
            const alvo = document.querySelector('[data-wa-contagem="' + chave + '"]');
            if (!alvo) return;

            alvo.textContent = contagens[chave];
            alvo.classList.toggle('invisible', !contagens[chave]);
        });
    }

    function escapeHtml(texto) {
        const div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    function formatarHora(iso) {
        try {
            const d = new Date(iso);
            return d.toLocaleString('pt-BR', {
                timeZone: 'America/Sao_Paulo',
                day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit',
            }).replace(',', '');
        } catch (e) {
            return '';
        }
    }

    function formatarTamanho(bytes) {
        if (!bytes) return '';
        const unidades = ['B', 'KB', 'MB', 'GB'];
        let valor = bytes;
        let i = 0;
        while (valor >= 1024 && i < unidades.length - 1) { valor /= 1024; i++; }
        return (i === 0 ? valor : valor.toFixed(1)).toString().replace('.', ',') + ' ' + unidades[i];
    }

    function formatarDuracao(segundos) {
        if (!segundos) return '';
        return Math.floor(segundos / 60) + ':' + String(segundos % 60).padStart(2, '0');
    }

    /**
     * GÊMEO de `resources/views/autenticado/whatsapp/partials/midia.blade.php` — a thread é
     * pintada no servidor no primeiro load e AQUI ao trocar de conversa ou ao chegar mensagem
     * pelo SSE. Mudou a marcação lá, mude aqui.
     *
     * Nada busca binário: a miniatura é o `jpegThumbnail` que veio no JSON, e a URL do anexo só é
     * chamada no clique (imagem/documento) ou no play (áudio).
     */
    function renderMidia(midia, minha) {
        const rotulo = escapeHtml(midia.nome || '');
        const secundario = minha ? 'text-white/70' : 'text-gray-500';
        const caixa = minha ? 'bg-white/15 text-white' : 'bg-white text-gray-900';
        const duracao = formatarDuracao(midia.duracao);

        if (midia.tipo === 'image' || midia.tipo === 'video' || midia.tipo === 'sticker') {
            const miolo = midia.miniatura
                ? '<img src="' + escapeHtml(midia.miniatura) + '" alt="' + rotulo + '" class="rounded max-h-48 w-auto">'
                : '<span class="flex items-center gap-2 rounded px-2 py-3 ' + (minha ? 'bg-white/15' : 'bg-white') + '">'
                  + '<span aria-hidden="true">' + (midia.tipo === 'video' ? '🎬' : '🖼️') + '</span>'
                  + '<span class="font-semibold">Abrir ' + (midia.tipo === 'video' ? 'vídeo' : 'imagem') + '</span></span>';

            let html = '<a href="' + escapeHtml(midia.url) + '" target="_blank" rel="noopener" class="block mb-1" title="Abrir ' + rotulo + '">' + miolo + '</a>';
            if (midia.tipo === 'video' && duracao) {
                html += '<p class="text-sm ' + secundario + ' mb-0.5">🎬 ' + duracao + '</p>';
            }
            return html;
        }

        if (midia.tipo === 'audio') {
            // Sem `src` de propósito — ver o comentário do partial: 26 áudios na conversa seriam
            // 26 downloads só pra pintar a thread.
            return '<div class="wa-audio mb-1" data-midia-url="' + escapeHtml(midia.url) + '">'
                + '<button type="button" class="wa-audio-play flex items-center gap-2 rounded px-2.5 py-1.5 font-semibold cursor-pointer border-0 ' + caixa + '">'
                + '<span aria-hidden="true">▶</span><span>Ouvir' + (duracao ? ' · ' + duracao : '') + '</span></button></div>';
        }

        const tamanho = formatarTamanho(midia.tamanho);

        return '<a href="' + escapeHtml(midia.url) + '" class="flex items-center gap-2 rounded px-2.5 py-2 mb-1 no-underline ' + caixa + '" title="Baixar ' + rotulo + '">'
            + '<span aria-hidden="true">📄</span><span class="min-w-0">'
            + '<span class="block font-semibold truncate">' + rotulo + '</span>'
            + (tamanho ? '<span class="block text-sm ' + secundario + '">' + tamanho + '</span>' : '')
            + '</span></a>';
    }

    function renderBolha(m) {
        const minha = m.direcao === 'enviada';
        const wrap = document.createElement('div');
        wrap.className = 'flex ' + (minha ? 'justify-end' : 'justify-start');

        const bolha = document.createElement('div');
        bolha.className = 'max-w-[75%] rounded-lg px-3 py-2 text-sm ' + (minha ? 'text-white' : 'bg-gray-100 text-gray-900');
        if (minha) bolha.style.backgroundColor = '#15803d';

        let html = '';
        if (m.midia) {
            html += renderMidia(m.midia, minha);
        } else if (m.tipo && m.tipo !== 'text') {
            html += '<p class="italic ' + (minha ? 'text-white/80' : 'text-gray-500') + ' text-sm mb-0.5">[' + escapeHtml(m.tipo) + ']</p>';
        }
        if (m.corpo || !m.midia) {
            html += '<p class="whitespace-pre-wrap break-words">' + escapeHtml(m.corpo || '—') + '</p>';
        }
        html += '<p class="text-sm mt-0.5 ' + (minha ? 'text-white/70' : 'text-gray-400') + '">' + formatarHora(m.criado_em) + '</p>';
        bolha.innerHTML = html;

        wrap.appendChild(bolha);
        return wrap;
    }

    /**
     * Play do áudio: troca o botão por um `<audio controls>` com o src preenchido AGORA. É o
     * único momento em que o binário é buscado — abrir a conversa não busca nada.
     *
     * Delegado no container das mensagens porque as bolhas são recriadas a cada troca de conversa
     * e a cada evento do SSE; listener por botão vazaria N× (ver `window._cleanupFunctions`).
     */
    function onMensagensClick(evento) {
        const botao = evento.target.closest('.wa-audio-play');
        if (!botao) return;

        const caixa = botao.closest('.wa-audio');
        const url = caixa && caixa.dataset.midiaUrl;
        if (!url) return;

        const player = document.createElement('audio');
        player.controls = true;
        player.autoplay = true;
        player.preload = 'none';
        player.className = 'max-w-full';
        player.src = url;
        // Áudio do WhatsApp é ogg/opus: Chrome, Firefox e Edge tocam; Safari não. Sem transcodificar
        // não há o que fazer além de dizer o que houve, em vez de um player mudo.
        player.addEventListener('error', () => {
            erroInline('Não consegui tocar este áudio. Se estiver no Safari, abra em outro navegador.');
        });

        caixa.replaceChildren(player);
    }

    function erroInline(mensagem, detalhe) {
        // eslint-disable-next-line no-console
        console.error('[whatsapp]', mensagem, detalhe || '');
        const container = $('wa-mensagens');
        if (container) {
            const aviso = document.createElement('p');
            aviso.className = 'text-sm text-center py-2';
            aviso.style.color = '#b91c1c';
            aviso.textContent = mensagem;
            container.appendChild(aviso);
        }
    }

    function atualizarCabecalho(conversa) {
        const nomeEl = document.querySelector('#wa-thread-nome');
        const telEl = document.querySelector('#wa-thread-telefone');
        // `rotulo` vem pronto do model (apelido > nome do WhatsApp > telefone) — não repetir a
        // regra aqui, que foi como o apelido ficou de fora do cabeçalho na primeira versão.
        if (nomeEl) nomeEl.textContent = conversa.rotulo || 'Contato sem nome';
        if (telEl) {
            telEl.textContent = conversa.telefone_e164
                ? conversa.telefone_e164
                : 'Sem telefone — contato com privacidade @lid ativada';
        }
    }

    /**
     * A ficha do lead acompanha a conversa. Sem isto o `<aside>` ficaria com o lead da conversa
     * ANTERIOR — e o `action` do formulário, que é assado no servidor, gravaria o contato na
     * pessoa errada enquanto a thread na tela é de outra.
     */
    /** Abaixo de `lg` os três painéis se revezam; em `lg+` cada um segue seu próprio breakpoint. */
    function noMobile() {
        return window.matchMedia('(max-width: 1023px)').matches;
    }

    /**
     * Qual dos três painéis ocupa a tela no MOBILE: lista, thread ou ficha.
     *
     * 🔴 A classe é `max-lg:hidden`, nunca `hidden` cru: `hidden` fecharia o painel em TODA
     * largura e derrubaria o split do desktop junto. Quem decide por largura é a variante do
     * Tailwind — sem listener de resize e sem a media query repetida aqui para layout.
     *
     * O `historico` empilha uma entrada só no mobile, senão clicar conversas no desktop encheria
     * o histórico do navegador com estados que não mudam nada na tela.
     */
    function irParaPainel(nome, historico) {
        const paineis = {
            lista: $('wa-pane-lista'),
            thread: $('wa-pane-thread'),
            ficha: $('wa-painel-lead'),
        };

        Object.keys(paineis).forEach(function (chave) {
            if (paineis[chave]) paineis[chave].classList.toggle('max-lg:hidden', chave !== nome);
        });

        if (root) root.dataset.waPane = nome;

        if (historico && noMobile()) {
            window.history.pushState({ waPane: nome }, '');
        }
    }

    /** Voltar do navegador recua um painel em vez de sair do inbox. */
    function onPopState(evento) {
        if (!noMobile() || location.pathname !== '/app/whatsapp') return;
        irParaPainel((evento.state && evento.state.waPane) || 'lista', false);
    }

    function onNavegarPainel(evento) {
        const voltar = evento.target.closest('[data-wa-voltar]');
        if (voltar) {
            irParaPainel(voltar.dataset.waVoltar, false);
            return;
        }

        const ir = evento.target.closest('[data-wa-ir]');
        if (ir) irParaPainel(ir.dataset.waIr, true);
    }

    function atualizarPainelLead(html) {
        const painel = $('wa-painel-lead');
        if (!painel) return;

        painel.innerHTML = html;
        // `style` inline e não classe: o `xl:block` do Tailwind venceria o atributo `hidden`.
        painel.style.display = html ? '' : 'none';
    }

    function mostrarErroPerfil(mensagem) {
        // Dentro do modal, não no erroInline: aquele escreve em #wa-mensagens, que fica ATRÁS
        // do overlay — falha de rede aparecia como "modal vazio", sem pista nenhuma.
        const erro = $('wa-perfil-erro');
        const nome = $('wa-perfil-nome');
        if (nome) nome.textContent = '—';
        if (erro) {
            erro.textContent = mensagem;
            erro.classList.remove('hidden');
        }
        // eslint-disable-next-line no-console
        console.error('[whatsapp] perfil:', mensagem);
    }

    function carregandoPerfil() {
        const erro = $('wa-perfil-erro');
        const nome = $('wa-perfil-nome');
        const telefone = $('wa-perfil-telefone');
        if (erro) erro.classList.add('hidden');
        if (nome) nome.textContent = 'Carregando…';
        if (telefone) telefone.textContent = '';
        ['wa-perfil-foto', 'wa-perfil-status', 'wa-perfil-badge-empresa', 'wa-perfil-link-cadastro', 'wa-perfil-comercial']
            .forEach((id) => {
                const el = $(id);
                if (el) el.classList.add('hidden');
            });
    }

    function preencherLinha(idLinha, idValor, valor, href) {
        const linha = $(idLinha);
        const alvo = $(idValor);
        if (!linha || !alvo) return false;

        if (!valor) {
            linha.classList.add('hidden');
            return false;
        }

        alvo.textContent = valor;
        if (href) alvo.href = href;
        linha.classList.remove('hidden');
        return true;
    }

    function preencherComercial(comercial) {
        const bloco = $('wa-perfil-comercial');
        if (!bloco) return;

        if (!comercial) {
            bloco.classList.add('hidden');
            return;
        }

        const horarios = (comercial.horarios || []).join(' · ');
        const preenchidas = [
            preencherLinha('wa-perfil-categoria-linha', 'wa-perfil-categoria', comercial.categoria),
            preencherLinha('wa-perfil-descricao-linha', 'wa-perfil-descricao', comercial.descricao),
            preencherLinha('wa-perfil-endereco-linha', 'wa-perfil-endereco', comercial.endereco),
            preencherLinha('wa-perfil-site-linha', 'wa-perfil-site', comercial.site, comercial.site),
            preencherLinha('wa-perfil-email-linha', 'wa-perfil-email', comercial.email, comercial.email ? 'mailto:' + comercial.email : null),
            preencherLinha('wa-perfil-horarios-linha', 'wa-perfil-horarios', horarios),
        ].some(Boolean);

        bloco.classList.toggle('hidden', !preenchidas);
    }

    function preencherModalPerfil(data) {
        const foto = $('wa-perfil-foto');
        const nome = $('wa-perfil-nome');
        const telefone = $('wa-perfil-telefone');
        const status = $('wa-perfil-status');
        const badge = $('wa-perfil-badge-empresa');
        const link = $('wa-perfil-link-cadastro');
        const erro = $('wa-perfil-erro');

        if (erro) erro.classList.add('hidden');
        if (nome) nome.textContent = data.nome || 'Contato sem nome';
        if (foto) {
            if (data.foto_url) {
                foto.src = data.foto_url;
                foto.classList.remove('hidden');
            } else {
                foto.removeAttribute('src');
                foto.classList.add('hidden');
            }
        }
        if (telefone) {
            telefone.textContent = data.telefone
                ? data.telefone
                : 'Sem telefone disponível — contato com privacidade @lid ativada';
        }
        if (status) {
            if (data.status) {
                status.textContent = data.status;
                status.classList.remove('hidden');
            } else {
                status.classList.add('hidden');
            }
        }
        if (badge) badge.classList.toggle('hidden', !data.is_business);
        preencherComercial(data.comercial);
        // A URL vem PRONTA do backend, que já checou se quem olha consegue abrir a ficha (o inbox
        // cruza tenants, a ficha não). Montar a URI aqui foi o que produziu o 404: o caminho é
        // `/app/cliente/{id}`, no singular.
        if (link) {
            if (data.cadastro) {
                link.href = data.cadastro.url;
                link.textContent = 'Ver cadastro: ' + data.cadastro.nome;
                link.classList.remove('hidden');
            } else {
                link.classList.add('hidden');
            }
        }
    }

    function preencherFicha(data) {
        const apelido = $('wa-ficha-apelido');
        const telefone = $('wa-ficha-telefone');
        const notas = $('wa-ficha-notas');
        const dica = $('wa-ficha-telefone-dica');

        if (apelido) apelido.value = data.apelido || '';
        if (telefone) telefone.value = data.telefone || '';
        if (notas) notas.value = data.notas || '';
        // A dica de "abra no aparelho" só faz sentido para quem não tem número nenhum.
        if (dica) dica.classList.toggle('hidden', !!data.telefone);
    }

    function avisoFicha(mensagem, erro) {
        const aviso = $('wa-ficha-aviso');
        if (!aviso) return;

        aviso.textContent = mensagem;
        aviso.style.color = erro ? '#b91c1c' : '#15803d';
        aviso.classList.toggle('hidden', !mensagem);
    }

    function salvarFicha() {
        if (!state.conversaAtual || !urls.ficha) return;

        const botao = $('wa-ficha-salvar');
        if (botao) botao.disabled = true;
        avisoFicha('', false);

        fetch(urls.ficha.replace('__ID__', state.conversaAtual), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                apelido: ($('wa-ficha-apelido') || {}).value || '',
                telefone: ($('wa-ficha-telefone') || {}).value || '',
                notas: ($('wa-ficha-notas') || {}).value || '',
            }),
        })
            .then((r) => r.json().then((body) => {
                // 422 traz os erros de validação do Laravel — mostrar o motivo, não "falhou".
                if (!r.ok) throw new Error(primeiroErro(body) || ('o servidor respondeu ' + r.status + '.'));
                return body;
            }))
            .then((data) => {
                preencherFicha(data);
                const nome = $('wa-perfil-nome');
                if (nome) nome.textContent = data.rotulo;
                const telefoneLinha = $('wa-perfil-telefone');
                if (telefoneLinha && data.telefone) telefoneLinha.textContent = data.telefone;

                const nomeThread = document.querySelector('#wa-thread-nome');
                if (nomeThread) nomeThread.textContent = data.rotulo;

                avisoFicha('Ficha salva.', false);
                fetchLista();
            })
            .catch((err) => avisoFicha('Não consegui salvar: ' + (err && err.message ? err.message : err), true))
            .finally(() => {
                if (botao) botao.disabled = false;
            });
    }

    function primeiroErro(body) {
        if (!body) return null;
        if (body.errors) {
            const chaves = Object.keys(body.errors);
            if (chaves.length && body.errors[chaves[0]].length) return body.errors[chaves[0]][0];
        }
        return body.message || null;
    }

    function abrirModalPerfil(id) {
        const modal = $('wa-modal-perfil');
        if (!modal || !id) return;

        carregandoPerfil();
        preencherFicha({});
        avisoFicha('', false);
        window.modalPainel('wa-modal-perfil', true);

        // `urls.perfil` vem do data-attribute da página. HTML antigo (aba aberta desde antes do
        // deploy, script novo reaproveitado pelo dedup do SPA) não tem o atributo — sem esta
        // guarda o replace estoura TypeError e o modal congela em "Carregando…".
        if (!urls.perfil) {
            mostrarErroPerfil('Página desatualizada nesta aba. Recarregue com Ctrl+F5.');
            return;
        }

        fetch(urlPerfil(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((r) => {
                const tipo = r.headers.get('content-type') || '';
                if (!r.ok) throw new Error('o servidor respondeu ' + r.status + '.');
                if (!tipo.includes('application/json')) {
                    // Sessão expirada devolve o HTML do login com 200 — sem esta checagem o
                    // r.json() estoura e a causa real (precisa relogar) some.
                    throw new Error('sessão expirada. Recarregue a página e entre de novo.');
                }
                return r.json();
            })
            .then((data) => {
                preencherModalPerfil(data);
                preencherFicha(data);
            })
            .catch((err) => mostrarErroPerfil('Não consegui carregar o perfil: ' + (err && err.message ? err.message : err)));
    }

    function onPerfilClick() {
        if (state.conversaAtual) abrirModalPerfil(state.conversaAtual);
    }

    function fecharModalPerfil() {
        window.modalPainel('wa-modal-perfil', false);
    }

    /**
     * Trava o botão do rascunho de abordagem no submit.
     *
     * O formulário é HTML puro (POST + redirect) e o envio leva ~1,4s falando com a Evolution —
     * tempo em que a tela não dá sinal nenhum e quem clicou acha que não foi. Foi assim que o
     * lead 582 recebeu a mesma boas-vindas duas vezes em 2026-09-24.
     *
     * 🔴 Isto é CONFORTO, não garantia: os dois POSTs daquele dia vieram com 2s de intervalo, com
     * o primeiro já concluído — nenhuma trava de botão pegaria. Quem impede o duplicado é a
     * guarda de estado no servidor (`IniciarConversaService::conversaJaExiste()`).
     */
    function onRascunhoSubmit(evento) {
        const botao = evento.target.querySelector('button[type="submit"]');
        if (!botao) return;

        botao.disabled = true;
        botao.textContent = 'Enviando…';
    }

    // ---------------------------------------------------------------------------------------
    // Nova conversa — achar a pessoa e mandar a primeira mensagem sem sair da aba.
    // ---------------------------------------------------------------------------------------

    function abrirModalNova() {
        ['wa-nova-busca', 'wa-nova-telefone', 'wa-nova-apelido', 'wa-nova-corpo'].forEach((id) => {
            const campo = $(id);
            if (campo) campo.value = '';
        });

        renderResultadosNova([]);
        erroNova('');

        window.modalPainel('wa-modal-nova', true);

        const busca = $('wa-nova-busca');
        if (busca) busca.focus();
    }

    function fecharModalNova() {
        clearTimeout(state.contatosTimer);
        window.modalPainel('wa-modal-nova', false);
    }

    // O erro mora DENTRO do modal: o `erroInline` escreve em #wa-mensagens, que fica ATRÁS do
    // overlay — falha de rede viraria modal mudo, como já aconteceu no de perfil.
    function erroNova(mensagem, erro) {
        if (erro) console.error('[whatsapp] nova conversa', erro);

        const alvo = $('wa-nova-erro');
        if (!alvo) return;

        alvo.textContent = mensagem || '';
        alvo.classList.toggle('hidden', !mensagem);
    }

    function renderResultadosNova(contatos) {
        const lista = $('wa-nova-resultados');
        const vazio = $('wa-nova-vazio');
        if (!lista) return;

        lista.innerHTML = '';
        lista.classList.toggle('hidden', contatos.length === 0);
        if (vazio) vazio.classList.add('hidden');

        contatos.forEach((contato) => {
            const item = document.createElement('li');
            const botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'w-full text-left px-2.5 py-1.5 hover:bg-gray-50';
            // Os dados de escolha viajam no próprio botão: a lista é recriada a cada tecla, e um
            // índice guardado à parte apontaria para o resultado da busca anterior.
            botao.dataset.waContato = '1';
            botao.dataset.telefone = contato.telefone || '';
            botao.dataset.nome = contato.nome || '';
            botao.dataset.conversaId = contato.conversa_id || '';
            botao.innerHTML =
                '<span class="block text-sm font-semibold text-gray-900 truncate">' + escapeHtml(contato.nome) + '</span>' +
                '<span class="block text-sm text-gray-500">' +
                escapeHtml(contato.telefone_formatado || 'sem telefone') +
                ' · ' + escapeHtml(contato.origem_label) +
                '</span>';
            item.appendChild(botao);
            lista.appendChild(item);
        });
    }

    function buscarContatos(termo) {
        if (!urls.contatos || termo.trim().length < 2) {
            renderResultadosNova([]);
            return;
        }

        fetch(urls.contatos + '?q=' + encodeURIComponent(termo), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then((r) => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then((data) => {
                const contatos = data.contatos || [];
                renderResultadosNova(contatos);

                // A dica de "digite o número" só aparece depois de uma busca que não achou nada —
                // antes disso ela seria um aviso sobre algo que ninguém tentou ainda.
                const vazio = $('wa-nova-vazio');
                if (vazio) vazio.classList.toggle('hidden', contatos.length > 0);
            })
            .catch((err) => erroNova('Não consegui buscar contatos agora.', err));
    }

    function onBuscaContatosInput(evento) {
        clearTimeout(state.contatosTimer);
        const termo = evento.target.value;
        state.contatosTimer = setTimeout(() => buscarContatos(termo), 300);
    }

    function onResultadoContatoClick(evento) {
        const botao = evento.target.closest('[data-wa-contato]');
        if (!botao) return;

        // Contato que JÁ tem conversa não vira primeira mensagem: abrir a thread existente
        // preserva o histórico, e uma "nova conversa" com ele seria a mesma thread com outro nome.
        if (botao.dataset.conversaId) {
            fecharModalNova();
            abrirConversa(botao.dataset.conversaId);
            return;
        }

        const telefone = $('wa-nova-telefone');
        const apelido = $('wa-nova-apelido');
        const corpo = $('wa-nova-corpo');

        if (telefone) telefone.value = botao.dataset.telefone || '';
        if (apelido && !apelido.value) apelido.value = botao.dataset.nome || '';

        renderResultadosNova([]);
        if (corpo) corpo.focus();
    }

    function enviarNovaConversa() {
        const telefone = ($('wa-nova-telefone') || {}).value || '';
        const corpo = ($('wa-nova-corpo') || {}).value || '';
        const apelido = ($('wa-nova-apelido') || {}).value || '';
        const botao = $('wa-nova-enviar');

        if (!telefone.trim() || !corpo.trim()) {
            erroNova('Preencha o telefone e a mensagem.');
            return;
        }

        erroNova('');
        if (botao) botao.disabled = true;

        fetch(urls.iniciar, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ telefone: telefone, corpo: corpo, apelido: apelido }),
        })
            .then((r) => {
                if (!r.ok) {
                    return r.json().then((body) => {
                        const primeiro = body.errors && Object.values(body.errors)[0];
                        throw new Error((primeiro && primeiro[0]) || body.message || ('HTTP ' + r.status));
                    });
                }
                return r.json();
            })
            .then((data) => {
                fecharModalNova();
                fetchLista();
                if (data.conversa_id) abrirConversa(data.conversa_id);
            })
            .catch((err) => erroNova(err && err.message ? err.message : 'Não consegui iniciar a conversa.'))
            .finally(() => { if (botao) botao.disabled = false; });
    }

    function abrirConversa(id) {
        guardarRascunho();
        const versao = ++versaoConversa;
        const container = $('wa-mensagens');
        if (container) container.dataset.conversaId = id;

        fetch(urlMensagens(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then((data) => {
                if (versao !== versaoConversa || !root?.isConnected) return;
                state.conversaAtual = id;
                lembrarContexto();
                restaurarRascunho();

                if (container) {
                    container.innerHTML = '';
                    (data.mensagens || []).forEach((m) => container.appendChild(renderBolha(m)));
                    container.scrollTop = container.scrollHeight;
                }
                if (data.conversa) atualizarCabecalho(data.conversa);
                atualizarPainelLead(data.painel_html || '');

                fetchLista();
            })
            .catch((err) => {
                if (versao === versaoConversa && root?.isConnected) erroInline('Não consegui abrir essa conversa. Recarregue a página.', err);
            });
    }

    /**
     * Envia texto, anexo, ou os dois. Sempre `FormData` — o arquivo não cabe em JSON, e mandar
     * texto por um caminho e anexo por outro duplicaria a regra do lado do servidor.
     *
     * Sem `Content-Type` à mão de propósito: o browser precisa montar o `boundary` do multipart.
     */
    function enviarMensagem(texto, arquivo) {
        if (!state.conversaAtual) {
            erroInline('Abra uma conversa antes de responder.');
            return;
        }
        if (!texto.trim() && !arquivo) return;

        const conversaEnvio = state.conversaAtual;
        const rascunhoEnvio = chaveRascunho(conversaEnvio);
        const corpo = new FormData();
        if (texto.trim()) corpo.append('corpo', texto);
        if (arquivo) corpo.append('arquivo', arquivo);

        const botao = document.querySelector('#wa-form-enviar button[type="submit"]');
        if (botao) botao.disabled = true;

        fetch(urlEnviar(state.conversaAtual), {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': getCsrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: corpo,
        })
            .then((r) => {
                if (!r.ok) {
                    return r.json().then((body) => {
                        // 422 do Laravel traz `errors`; `message` sozinho é genérico demais pra
                        // quem acabou de anexar um arquivo grande ou vazio.
                        const primeiro = body.errors && Object.values(body.errors)[0];
                        throw new Error((primeiro && primeiro[0]) || body.message || ('HTTP ' + r.status));
                    });
                }
                return r.json();
            })
            .then((data) => {
                if (rascunhos.get(rascunhoEnvio)?.texto === texto) rascunhos.delete(rascunhoEnvio);
                if (String(state.conversaAtual) !== String(conversaEnvio)) return;
                const campo = $('wa-texto');
                if (campo?.value === texto) campo.value = '';
                ajustarAlturaMensagem();
                const container = $('wa-mensagens');
                if (container && data.mensagem) {
                    container.appendChild(renderBolha(data.mensagem));
                    container.scrollTop = container.scrollHeight;
                }
                limparAnexo();
                fetchLista();
            })
            .catch((err) => erroInline(err && err.message ? err.message : 'Não consegui enviar a mensagem.', err))
            .finally(() => { if (botao) botao.disabled = false; });
    }

    function limparAnexo() {
        const input = $('wa-arquivo');
        const chip = $('wa-anexo-chip');
        if (input) input.value = '';
        if (chip) {
            chip.textContent = '';
            chip.hidden = true;
        }
    }

    function onArquivoChange() {
        const input = $('wa-arquivo');
        const chip = $('wa-anexo-chip');
        if (!input || !chip) return;

        const arquivo = input.files && input.files[0];
        chip.hidden = !arquivo;
        chip.textContent = arquivo ? ('📎 ' + arquivo.name + ' · ' + formatarTamanho(arquivo.size) + ' (clique para remover)') : '';
    }

    function montarRespostasRapidas() {
        const tpl = $('wa-respostas-rapidas-data');
        const select = $('wa-respostas-rapidas');
        if (!tpl || !select) return;

        let itens = [];
        try { itens = JSON.parse(tpl.textContent || '[]'); } catch (e) { itens = []; }

        select.innerHTML = '<option value="">Resposta rápida…</option>';
        itens.forEach((item, i) => {
            const opt = document.createElement('option');
            opt.value = String(i);
            opt.textContent = item.atalho;
            select.appendChild(opt);
        });

        select.onchange = () => {
            if (select.value === '') return;
            const item = itens[parseInt(select.value, 10)];
            const texto = $('wa-texto');
            if (item && texto) {
                texto.value = texto.value ? texto.value + '\n' + item.corpo : item.corpo;
                ajustarAlturaMensagem();
                texto.focus();
            }
            select.value = '';
        };
    }

    function onListaClick(evento) {
        const btn = evento.target.closest('[data-wa-abrir]');
        if (btn) {
            abrirConversa(btn.dataset.waAbrir);
            // No mobile a thread toma a tela: a lista tinha 256px fixos e a conversa ficava com o
            // resto, duas janelinhas em que não se lê nem se digita.
            irParaPainel('thread', true);
        }
    }

    function onFiltroClick(evento) {
        const btn = evento.target.closest('[data-wa-filtro]');
        if (!btn) return;
        state.filtro = btn.dataset.waFiltro;
        lembrarContexto();
        fetchLista();

        root.querySelectorAll('[data-wa-filtro]').forEach((b) => {
            const ativo = b.dataset.waFiltro === state.filtro;
            b.style.backgroundColor = ativo ? '#0b1f3a' : '';
            b.classList.toggle('text-white', ativo);
            b.classList.toggle('border-transparent', ativo);
            b.classList.toggle('bg-white', !ativo);
            b.classList.toggle('border-gray-300', !ativo);
            b.classList.toggle('text-gray-600', !ativo);

            // O contador vive DENTRO do chip: sem inverter junto, o número fica cinza sobre navy
            // (ilegível) na aba que acabou de ser escolhida.
            const contador = b.querySelector('[data-wa-contagem]');
            if (contador) {
                contador.classList.toggle('bg-white', ativo);
                contador.classList.toggle('bg-gray-100', !ativo);
                contador.style.color = ativo ? '#0b1f3a' : '#6b7280';
            }
        });
    }

    function onBuscaInput(evento) {
        state.q = evento.target.value;
        clearTimeout(state.buscaTimer);
        // A URL é atualizada junto com a busca, depois do intervalo: `replaceState` a cada tecla
        // estoura o limite do Safari (100 em 10 s), que lança erro e interrompia a busca.
        state.buscaTimer = setTimeout(() => {
            lembrarContexto();
            fetchLista();
        }, 350);
    }

    function onFormSubmit(evento) {
        evento.preventDefault();
        const texto = $('wa-texto');
        if (!texto) return;
        const input = $('wa-arquivo');
        enviarMensagem(texto.value, (input && input.files && input.files[0]) || null);
        guardarRascunho();
    }

    function conectarSse() {
        fecharSse();
        const es = new EventSource(urls.stream);
        state.eventSource = es;

        es.onmessage = (evento) => {
            let data;
            try { data = JSON.parse(evento.data); } catch (e) { return; }

            if (data.conversa_id && String(data.conversa_id) === String(state.conversaAtual)) {
                abrirConversa(state.conversaAtual);
            } else {
                fetchLista();
            }
        };

        es.onerror = () => {
            // EventSource reconecta sozinho; nada a fazer aqui além de não deixar erro subir.
        };
    }

    function initWhatsapp() {
        const proximaRaiz = $('wa-app');
        if (!proximaRaiz || proximaRaiz === raizAtiva) return;
        window._cleanupFunctions?.whatsappInbox?.();
        root = proximaRaiz;
        raizAtiva = root;

        fecharSse();

        urls = {
            stream: root.dataset.streamUrl,
            lista: root.dataset.listaUrl,
            mensagens: root.dataset.mensagensUrl,
            perfil: root.dataset.perfilUrl,
            ficha: root.dataset.fichaUrl,
            enviar: root.dataset.enviarUrl,
            contatos: root.dataset.contatosUrl,
            iniciar: root.dataset.iniciarUrl,
        };
        state.conversaAtual = root.dataset.conversaAtual || null;
        restaurarRascunho();
        state.filtro = root.querySelector('[data-wa-filtro].text-white')?.dataset.waFiltro || 'todas';
        state.q = $('wa-busca')?.value || '';

        const lista = $('wa-lista');
        if (lista) {
            lista.removeEventListener('click', onListaClick);
            lista.addEventListener('click', onListaClick);
        }

        root.removeEventListener('click', onFiltroClick);
        root.addEventListener('click', onFiltroClick);

        const busca = $('wa-busca');
        if (busca) {
            busca.removeEventListener('input', onBuscaInput);
            busca.addEventListener('input', onBuscaInput);
        }

        const form = $('wa-form-enviar');
        if (form) {
            form.removeEventListener('submit', onFormSubmit);
            form.addEventListener('submit', onFormSubmit);
        }

        const textoMensagem = $('wa-texto');
        observadorTexto?.disconnect();
        if (textoMensagem) {
            textoMensagem.removeEventListener('input', ajustarAlturaMensagem);
            textoMensagem.addEventListener('input', ajustarAlturaMensagem);
            let larguraAnterior = 0;
            observadorTexto = new ResizeObserver(([entrada]) => {
                if (entrada.contentRect.width === larguraAnterior) return;
                larguraAnterior = entrada.contentRect.width;
                ajustarAlturaMensagem();
            });
            observadorTexto.observe(textoMensagem);
        }
        window.removeEventListener('resize', ajustarAlturaMensagem);
        window.addEventListener('resize', ajustarAlturaMensagem);
        window.visualViewport?.removeEventListener('resize', ajustarAlturaMensagem);
        window.visualViewport?.addEventListener('resize', ajustarAlturaMensagem);

        // Play de áudio é delegado no container: as bolhas são recriadas a cada troca de conversa
        // e a cada evento do SSE, então listener por botão vazaria.
        const mensagens = $('wa-mensagens');
        if (mensagens) {
            mensagens.removeEventListener('click', onMensagensClick);
            mensagens.addEventListener('click', onMensagensClick);
        }

        const arquivo = $('wa-arquivo');
        if (arquivo) {
            arquivo.removeEventListener('change', onArquivoChange);
            arquivo.addEventListener('change', onArquivoChange);
        }

        const chip = $('wa-anexo-chip');
        if (chip) {
            chip.removeEventListener('click', limparAnexo);
            chip.addEventListener('click', limparAnexo);
        }

        const perfilBtn = $('wa-thread-perfil-btn');
        if (perfilBtn) {
            perfilBtn.removeEventListener('click', onPerfilClick);
            perfilBtn.addEventListener('click', onPerfilClick);
        }

        const salvarBtn = $('wa-ficha-salvar');
        if (salvarBtn) {
            salvarBtn.removeEventListener('click', salvarFicha);
            salvarBtn.addEventListener('click', salvarFicha);
        }

        const fecharBtn = $('wa-ficha-fechar');
        if (fecharBtn) {
            fecharBtn.removeEventListener('click', fecharModalPerfil);
            fecharBtn.addEventListener('click', fecharModalPerfil);
        }

        const rascunho = $('wa-form-rascunho');
        if (rascunho) {
            rascunho.removeEventListener('submit', onRascunhoSubmit);
            rascunho.addEventListener('submit', onRascunhoSubmit);
        }

        const novaBtn = $('wa-nova-btn');
        if (novaBtn) {
            novaBtn.removeEventListener('click', abrirModalNova);
            novaBtn.addEventListener('click', abrirModalNova);
        }

        const novaBusca = $('wa-nova-busca');
        if (novaBusca) {
            novaBusca.removeEventListener('input', onBuscaContatosInput);
            novaBusca.addEventListener('input', onBuscaContatosInput);
        }

        // Delegado no <ul>: os resultados são recriados a cada tecla, e listener por botão vazaria
        // um handler por busca — mesmo acordo do play de áudio nas bolhas.
        const novaResultados = $('wa-nova-resultados');
        if (novaResultados) {
            novaResultados.removeEventListener('click', onResultadoContatoClick);
            novaResultados.addEventListener('click', onResultadoContatoClick);
        }

        const novaEnviar = $('wa-nova-enviar');
        if (novaEnviar) {
            novaEnviar.removeEventListener('click', enviarNovaConversa);
            novaEnviar.addEventListener('click', enviarNovaConversa);
        }

        const novaFechar = $('wa-nova-fechar');
        if (novaFechar) {
            novaFechar.removeEventListener('click', fecharModalNova);
            novaFechar.addEventListener('click', fecharModalNova);
        }

        montarRespostasRapidas();
        conectarSse();

        // Delegado no root: o cabeçalho da thread e a ficha são REMONTADOS a cada troca de
        // conversa, então listener preso ao botão morreria no primeiro swap.
        root.removeEventListener('click', onNavegarPainel);
        root.addEventListener('click', onNavegarPainel);

        window.removeEventListener('popstate', onPopState);
        window.addEventListener('popstate', onPopState);

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.whatsappInbox = function () {
            observadorTexto?.disconnect();
            textoMensagem?.removeEventListener('input', ajustarAlturaMensagem);
            window.removeEventListener('resize', ajustarAlturaMensagem);
            window.visualViewport?.removeEventListener('resize', ajustarAlturaMensagem);
            guardarRascunho();
            versaoConversa++;
            versaoLista++;
            raizAtiva = null;
            fecharSse();
            clearTimeout(state.buscaTimer);
            clearTimeout(state.contatosTimer);
            // 🔴 `popstate` é do WINDOW e sobrevive à navegação do SPA: sem remover aqui, sair do
            // inbox e voltar acumula um handler por visita, e cada Voltar do navegador dispararia
            // todos eles mexendo em painéis de uma tela que já não está no DOM.
            window.removeEventListener('popstate', onPopState);
        };
    }

    window.initWhatsapp = initWhatsapp;
    document.addEventListener('spa:navegou', initWhatsapp);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initWhatsapp);
    } else {
        initWhatsapp();
    }
})();
