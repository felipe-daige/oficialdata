// 🔴 Init NOMEADO, não IIFE anônimo: o SPA carrega cada script UMA vez (dedup por path em
// `_scriptsCarregados`) e, no segundo render da mesma view, religa pelo `data-spa-init` do <script>.
// Como IIFE, abrir uma conversa pela gaveta trocava o `#app` sem rodar JS nenhum: a conversa aparecia
// VAZIA (quem pinta o histórico é este arquivo, a partir da ilha `data-historico`), ☰ e ⋯ mortos, e o
// form sem `action` fazia submit nativo em GET, perdendo o pedido. Medido em 09/11/2026.
window.initAssistente = () => {
    const root = document.querySelector('[data-assistente]');
    if (!root) return;
    if (root.dataset.ready) {
        // A MESMA raiz ja ligada: segunda chamada do mesmo carregamento (a carga tambem religa por `data-spa-init`).
        if (window._assistenteRaiz === root) return;
        // 🔴 Raiz NOVA com a marca velha = snapshot do historico do SPA (voltar/avancar, 20/11/2026). O `#app`
        // volta como HTML: sem listeners, com os cartoes congelados e com a ilha `data-historico` da carga
        // ANTIGA, que nao tem as mensagens enviadas depois. Religar em cima disso perderia conversa; a tela
        // e pedida de novo ao servidor (a mesma URL em XHR devolve so a tela) e religada do zero.
        renovarAssistente(root);
        return;
    }
    root.dataset.ready = '1';
    window._assistenteRaiz = root;
    const log = root.querySelector('[data-conversa]');
    // No celular a conversa e o UNICO bloco com rolagem (ver `assistente.css`), entao quem puxa para o
    // fim e ela, nunca a janela. So puxa quem JA estava no fim: quem subiu para reler nao tem a leitura
    // arrancada a cada pedaco de texto do stream. Medir ANTES de inserir — depois o calculo ja mudou.
    const noFim = () => log.scrollHeight - log.scrollTop - log.clientHeight < 80;
    const form = root.querySelector('[data-form]');
    const input = form.querySelector('textarea');
    const botaoEnviar = form.querySelector('button[type="submit"]');
    const contador = form.querySelector('[data-contador]');
    // A caixa cresce com o texto e volta ao tamanho de uma linha ao enviar; o teto está no CSS (`max-height`).
    function ajustarAltura() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 200) + 'px';
        if (botaoEnviar) botaoEnviar.disabled = busy || input.value.trim() === '';
        // O contador só aparece perto do teto: antes disso é ruído numa caixa que quer parecer vazia.
        if (contador) { const n = input.value.length; contador.hidden = n < 2600; contador.textContent = `${n}/3000`; }
    }
    const status = root.querySelector('[data-estado]');
    const intro = root.querySelector('[data-intro]');
    const tituloAtual = root.querySelector('[data-titulo-atual]');
    const anteriores = root.querySelector('[data-anteriores]');
    // Altura real da topbar do app para a barra da conversa grudar logo abaixo dela. Medida, não cravada:
    // a faixa tem alturas diferentes no celular e no desktop, e muda quando o app muda.
    function medirTopo() {
        // Duas faixas diferentes: `.topbar` no desktop e `.mobile-auth-topbar` no celular. Medir só a primeira
        // dava 0 no celular, e a barra da conversa grudava em 0 — por baixo do cabeçalho do app (z-index 30
        // contra 20), em vez de rente a ele.
        const altura = ['.topbar', '.mobile-auth-topbar'].reduce((maior, sel) => {
            const e = document.querySelector(sel);
            if (!e || getComputedStyle(e).position !== 'sticky') return maior;
            return Math.max(maior, Math.round(e.getBoundingClientRect().height));
        }, 0);
        root.style.setProperty('--assistente-topo', altura + 'px');
    }

    /**
     * Nem iOS nem Android encolhem o viewport de LAYOUT quando o teclado abre: eles rolam o viewport
     * VISUAL dentro dele. Por isso a tela não usa `sticky` no celular — usa uma coluna com a altura
     * visível real. `visualViewport.height` é essa altura; `100dvh` não serve, porque não desconta o
     * teclado. A medida antiga (`innerHeight - vv.height`) era um palpite que também contava a barra
     * de endereço do navegador, e sobrava um vão embaixo da caixa de envio.
     */
    const vv = window.visualViewport;
    function medirViewport() {
        const altura = Math.round(vv ? vv.height : window.innerHeight);
        // `offsetTop` é o tanto que o navegador deslocou a área visível dentro do viewport de layout
        // para revelar o campo. Sem compensar, a seção fica desenhada ACIMA da área visível e a tela
        // aparece inteira preta (medido em 09/11/2026, print do Felipe) — `fixed` ancora no layout.
        const desloc = Math.max(0, Math.round(vv ? vv.offsetTop : 0));
        root.style.setProperty('--assistente-vv', altura + 'px');
        root.style.setProperty('--assistente-vv-top', desloc + 'px');
    }
    medirTopo();
    medirViewport();
    window.addEventListener('resize', medirTopo);
    window.addEventListener('resize', medirViewport);
    vv?.addEventListener('resize', medirViewport);
    vv?.addEventListener('scroll', medirViewport);
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.assistenteTopo = () => {
        window.removeEventListener('resize', medirTopo);
        window.removeEventListener('resize', medirViewport);
        vv?.removeEventListener('resize', medirViewport);
        vv?.removeEventListener('scroll', medirViewport);
    };
    let busy = false;
    let conversaId = root.dataset.conversaId ? Number(root.dataset.conversaId) : null;
    input.addEventListener('input', ajustarAltura);
    // Enter envia, Shift+Enter quebra linha: é o que a pessoa espera de um campo de conversa.
    input.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) { ev.preventDefault(); form.requestSubmit(); }
    });
    const el = (tag, text, cls) => { const node = document.createElement(tag); if (text != null) node.textContent = text; if (cls) node.className = cls; return node; };
    const money = cents => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(cents / 100);
    // Datas vêm do servidor como Y-M-D puro. `new Date('2026-11-03')` seria lido como UTC e, no fuso
    // de São Paulo, imprimiria 2 de novembro — um dia a menos exatamente no dado que a tela afirma.
    const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    const ymd = valor => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(valor || '')); return m ? { a: +m[1], m: +m[2], d: +m[3] } : null; };
    const dia = valor => { const p = ymd(valor); return p ? `${p.d} de ${MESES[p.m - 1]}` : '-'; };
    const diaAno = valor => { const p = ymd(valor); return p ? `${dia(valor)} de ${p.a}` : '-'; };
    function janelaRotulo(de, ate) {
        const a = ymd(de), b = ymd(ate);
        if (!a || !b) return 'período informado';
        if (a.a !== b.a) return `${diaAno(de)} a ${diaAno(ate)}`;
        if (a.m !== b.m) return `${dia(de)} a ${diaAno(ate)}`;
        return `${a.d} a ${b.d} de ${MESES[b.m - 1]} de ${b.a}`;
    }
    const plural = (n, um, muitos) => `${n} ${Number(n) === 1 ? um : muitos}`;
    // Preco de fonte vem em REAIS (float), nao em centavos como o do calculo de custo.
    const brl = v => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(v) || 0);
    // Requisito vem com o nome TECNICO do campo (`birthdate`, `nome_mae`): o usuario nao fala assim.
    // Chave desconhecida degrada para o proprio nome com espacos, nunca some.
    const EXIGE = { nome: 'nome completo', nome_mae: 'nome da mãe', nome_pai: 'nome do pai',
        birthdate: 'data de nascimento', data_nascimento: 'data de nascimento', uf: 'UF',
        uf_nascimento: 'UF de nascimento', municipio: 'município', comarca: 'comarca', rg: 'RG',
        rg_digito: 'dígito do RG', rg_expedicao: 'expedição do RG', uf_rg: 'UF do RG',
        orgao_expedidor: 'órgão expedidor', cin_expedicao: 'expedição da CIN', genero: 'gênero',
        titulo_eleitoral: 'título de eleitor', email: 'e-mail', telefone: 'telefone',
        nacionalidade: 'nacionalidade', estado_civil: 'estado civil', ano: 'ano',
        sql: 'SQL do imóvel', cno: 'CNO da obra', placa: 'placa',
        data_inicio_atividade: 'data de abertura da empresa', cnd_estadual_ufs: 'UFs da certidão' };
    const exigeRotulo = k => EXIGE[k] || String(k).replace(/_/g, ' ');
    const ESTADOS = { disponivel: 'Entrega agora', indisponivel: 'Origem fora do ar', manutencao: 'Fora de venda', em_breve: 'Sem integração', orcamento: 'Sob consulta' };
    // O alvo achado por `buscar_alvo` vale para os paineis de fonte do mesmo turno: sem ele o atalho
    // levaria as fontes e perderia o alvo, que e justamente o trabalho que o atalho poupa.
    let alvoEscolhido = null; const cestas = new Set();
    function definirAlvo(alvo) { alvoEscolhido = alvo; cestas.forEach(fn => { try { fn(); } catch (e) { /* cartao removido */ } }); }
    // Classe processual vem do tribunal em caixa alta e com o código do CNJ atrás
    // ("APELAÇÃO CÍVEL (198)"). Palavra que já tem minúscula fica como está — nunca reescrever nome próprio.
    const MENORES = new Set(['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'no', 'na', 'nos', 'nas', 'a', 'o', 'ao', 'aos', 'à', 'às', 'por', 'para', 'com', 'sem', 'sob']);
    function tituloCaso(texto) {
        return String(texto || '').replace(/\s+/g, ' ').trim().replace(/\s*\(\d+\)$/, '')
            .replace(/[\p{L}][\p{L}'’]*/gu, (palavra, i) => {
                const baixa = palavra.toLocaleLowerCase('pt-BR');
                if (/\p{Ll}/u.test(palavra)) return palavra;
                if (i > 0 && MENORES.has(baixa)) return baixa;
                return palavra.charAt(0) + baixa.slice(1);
            });
    }
    // Rodapé de cartão ("Nada foi consultado nem cobrado.", "Leitura gratuita.") só vale a primeira
    // vez: a mesma frase em quatro cartões seguidos é ruído, e era parte da resposta gigante de
    // 09/11/2026. Compara com a ÚLTIMA nota pintada, não com um histórico — a frase volta a aparecer
    // quando outra a separa, que é justamente quando ela informa algo.
    // Janela curta, não histórico inteiro: a frase volta a aparecer quando o assunto já andou, que é
    // quando ela informa algo. Comparar só com a ÚLTIMA não bastava — duas notas alternadas (o rodapé
    // do cartão e o "N fontes não couberam") reviviam uma à outra e a tela ficava com cinco.
    const notasRecentes = [];
    function nota(box, texto, classe = 'assistente__nota') {
        const limpo = String(texto || '').trim();
        if (limpo === '' || notasRecentes.includes(limpo)) return;
        notasRecentes.push(limpo);
        if (notasRecentes.length > 4) notasRecentes.shift();
        box.append(el('p', limpo, classe));
    }
    async function post(path, data) {
        const response = await fetch('/app/assistente/' + path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify(data) });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) { const erro = new Error(payload.message || 'Não foi possível concluir. Atualize a página e tente novamente.'); erro.corpo = payload; throw erro; }
        return payload;
    }
    function link(box, url, label, classe = null) {
        // Destinos são produzidos pelo servidor. Defesa extra: nunca navegar URL externa/HTML da IA.
        // `,` e `:` entram porque o atalho da tela usa `?fonte=a,b` e `?alvo=participante:12`.
        // Segue ancorado em /app/ e sem `.`, `%`, espaco ou `<`: nada de protocolo nem travessia.
        if (typeof url !== 'string' || !/^\/app\/[a-z0-9/?=&_,:-]+$/i.test(url)) return;
        const a = el('a', label, classe); a.href = url; a.dataset.link = ''; box.append(a);
    }
    function turn(label, text, user = false) {
        const perto = noFim();
        const box = el('article', null, 'assistente__turno' + (user ? ' assistente__turno--usuario' : ''));
        box.append(el('strong', label), el('div', text, 'assistente__texto')); log.append(box);
        // O próprio pedido da pessoa sempre puxa para o fim: ela acabou de enviar, é o que quer ver.
        if (perto || user) log.scrollTop = log.scrollHeight;
        return box;
    }
    // Turno em andamento: bolha do assistente com lista de etapas e texto que cresce por textContent.
    // Enquanto não chega texto, a bolha mostra três pontos animados; quando chega, um cursor piscando
    // no fim da linha. Os dois são decoração: quem anuncia o estado para leitor de tela é `[data-estado]`.
    // SVGs fixos (nunca dado do servidor), por isso podem entrar por innerHTML.
    // Duas estrelas em caminhos separados: a grande gira, a pequena cintila fora de fase.
    const SVG_ORBE = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path class="assistente__orbe-a" d="M12 2.5 13.9 8 19.5 9.9 13.9 11.8 12 17.3 10.1 11.8 4.5 9.9 10.1 8z"/><path class="assistente__orbe-b" d="M18 15l.9 2.6 2.6.9-2.6.9L18 22l-.9-2.6-2.6-.9 2.6-.9z"/></svg>';
    const SVG_CHECK = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>';
    const SVG_SETA = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3.5 10.5 8 6 12.5"/></svg>';
    // Ícone de cada roteiro, pela CHAVE da pauta. O pool de pautas cresce no banco sem deploy: pauta sem
    // ícone aqui cai na lupa, nunca num botão sem desenho.
    const svgPauta = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
    const ICONES_PAUTA = {
        socio_futuro: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        execucao: '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        locatario: '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
        vendedor_imovel: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        fornecedor_licitacao: '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><path d="M2 13h20"/>',
        imovel_rural: '<path d="M7 20h10"/><path d="M10 20c5.5-2.5.8-6.4 3-10"/><path d="M9.5 9.4c1.1.8 1.8 2.2 2.3 3.7-2 .4-3.5.4-4.8-.3-1.2-.6-2.3-1.9-3-4.2 2.8-.5 4.4 0 5.5.8z"/><path d="M14.1 6a7 7 0 0 0-1.1 4c1.9-.1 3.3-.6 4.3-1.4 1-1 1.6-2.3 1.7-4.6-2.7.1-4 1-4.9 2z"/>',
        localizar_pessoa: '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
        processos_do_alvo: '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
    };
    const ICONE_PAUTA_PADRAO = '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>';
    // A "atividade" fica no topo da bolha: etapas concluídas (uma por linha, com o visto) e, por
    // último, a linha do que está acontecendo agora — a marca pulsando e o rótulo com brilho.
    function turnoAoVivo() {
        const box = turn('Clara', '');
        const texto = box.querySelector('.assistente__texto');
        const atividade = el('div', null, 'assistente__atividade');
        const janela = el('div', null, 'assistente__etapas-janela');
        const etapas = el('ul', null, 'assistente__etapas'); etapas.setAttribute('aria-label', 'Etapas do turno'); etapas.hidden = true;
        const pensando = el('div', null, 'assistente__pensando'); pensando.setAttribute('aria-hidden', 'true');
        const orbe = el('span', null, 'assistente__orbe'); orbe.innerHTML = SVG_ORBE;
        // Rótulo = frase + reticências próprias (três pontos que acendem em onda). A frase troca
        // rolando: a antiga sobe e some, a nova entra por baixo — ver `rotular`.
        const rotulo = el('span', null, 'assistente__pensando-rotulo');
        const frase = el('span', 'Pensando no seu pedido');
        const pontos = el('span', null, 'assistente__reticencias'); for (let i = 0; i < 3; i++) pontos.append(el('i', '.'));
        rotulo.append(frase, pontos);
        pensando.append(orbe, rotulo); janela.append(etapas); atividade.append(janela, pensando);
        box.insertBefore(atividade, texto);
        texto.classList.add('assistente__texto--vivo');
        return { box, atividade, etapas, texto, pensando, rotulo, frase, proxima: 0, escrevendo: false, troca: null, fase: null };
    }
    function rotular(vivo, texto) {
        if (vivo.frase.textContent === texto || !vivo.pensando.isConnected) return;
        clearTimeout(vivo.troca);
        vivo.rotulo.classList.remove('assistente__pensando-rotulo--entra'); vivo.rotulo.classList.add('assistente__pensando-rotulo--sai');
        vivo.troca = setTimeout(() => {
            vivo.frase.textContent = texto;
            vivo.rotulo.classList.remove('assistente__pensando-rotulo--sai'); vivo.rotulo.classList.add('assistente__pensando-rotulo--entra');
        }, 160);
    }
    function etapaPintada(vivo, d) {
        const perto = noFim();
        const li = el('li', null, 'assistente__etapa' + (d.estado === 'ok' ? ' assistente__etapa--ok' : ''));
        const marca = el('span', null, 'assistente__etapa-marca'); marca.setAttribute('aria-hidden', 'true');
        if (d.estado === 'ok') marca.innerHTML = SVG_CHECK;
        li.append(marca, el('span', d.rotulo));
        // Etapas que chegam na mesma leitura do stream entram em cascata (110 ms entre uma e outra).
        const agora = performance.now(); vivo.proxima = Math.max(agora, vivo.proxima);
        li.style.setProperty('--atraso', Math.round(vivo.proxima - agora) + 'ms'); vivo.proxima += 110;
        vivo.etapas.hidden = false; vivo.etapas.append(li);
        // Depois da última ferramenta o modelo lê o que voltou e começa a escrever: a frase acompanha,
        // para a espera não parecer travada numa linha só. Cada etapa nova reinicia a contagem.
        rotular(vivo, 'Analisando os resultados'); clearTimeout(vivo.fase);
        vivo.fase = setTimeout(() => rotular(vivo, 'Preparando a resposta'), 2800);
        if (perto) log.scrollTop = log.scrollHeight;
    }
    function semPensando(vivo) {
        if (!vivo.pensando.isConnected || vivo.pensando.classList.contains('assistente__pensando--saindo')) return;
        clearTimeout(vivo.fase); clearTimeout(vivo.troca);
        vivo.pensando.classList.add('assistente__pensando--saindo');
        setTimeout(() => vivo.pensando.remove(), 260);
    }
    // Sai a linha de "pensando" e entra o cursor. Idempotente: cada pedaço de texto chama.
    function escrevendo(vivo) { if (vivo.escrevendo) return; vivo.escrevendo = true; semPensando(vivo); status.textContent = 'Escrevendo a resposta…'; }
    function paradoDeEscrever(vivo) {
        semPensando(vivo); vivo.texto.classList.remove('assistente__texto--vivo');
        // Com 3+ etapas a lista recolhe para uma linha que reabre: depois que a resposta chegou, o
        // caminho até ela é detalhe, não conteúdo.
        const n = vivo.etapas.children.length;
        if (n < 3 || vivo.atividade.querySelector('.assistente__etapas-resumo')) return;
        const id = 'assistente-etapas-' + Math.random().toString(36).slice(2, 9); vivo.etapas.id = id;
        const resumo = el('button', null, 'assistente__etapas-resumo'); resumo.type = 'button';
        resumo.innerHTML = SVG_SETA; resumo.append(el('span', `${n} etapas concluídas`));
        resumo.setAttribute('aria-expanded', 'false'); resumo.setAttribute('aria-controls', id);
        resumo.addEventListener('click', () => {
            const aberta = vivo.atividade.classList.toggle('assistente__atividade--aberta');
            resumo.setAttribute('aria-expanded', aberta ? 'true' : 'false'); vivo.etapas.inert = !aberta;
        });
        vivo.etapas.inert = true;
        vivo.atividade.prepend(resumo); vivo.atividade.classList.add('assistente__atividade--recolhida');
    }
    // Um único stream vivo por tela: abrir outro (ou navegar pelo SPA) fecha o anterior e cancela o retry.
    let ativo = null;
    function parar() { if (ativo) { clearTimeout(ativo.timer); clearTimeout(ativo.gota); ativo.origem?.close(); ativo = null; } }
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.assistente = parar;
    function acompanhar(turnoId, vivo) {
        parar();
        return new Promise((resolve, reject) => {
            let offset = 0, falhas = 0, fim = false; const vistas = new Set(); const estado = ativo = { origem: null, timer: null, gota: null };
            // Conta-gotas: o servidor entrega o texto em rajadas (o stream le o canal a cada ~400 ms) e,
            // pintado como chega, ele aparece em blocos. A fila solta poucas letras por quadro, no ritmo
            // de quem digita; quanto maior o atraso, mais rapido, para nunca ficar segundos atras do
            // modelo. Aba em segundo plano ou "reduzir movimento": despeja de uma vez.
            const semMovimento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            let fila = '', aoEsvaziar = null, ultimo = 0, sobra = 0, vel = 70;
            // Cada gota entra num <span> que acende em ~0,45 s: as ultimas letras ficam em degrade e o texto
            // escorre em vez de pipocar (pedido de 12/11/2026). Acesa, a gota vira texto puro — o DOM nao
            // acumula um span por quadro. Sem movimento ou aba escondida: texto direto, sem span.
            const pintarTexto = pedaco => {
                const perto = noFim();
                if (semMovimento || document.hidden) vivo.texto.append(pedaco);
                else {
                    const gota = el('span', pedaco, 'assistente__gota');
                    gota.addEventListener('animationend', () => gota.replaceWith(gota.textContent), { once: true });
                    vivo.texto.append(gota);
                }
                if (perto) log.scrollTop = log.scrollHeight;
            };
            const pingar = () => {
                estado.gota = null;
                if (ativo !== estado && !aoEsvaziar) return;
                if (fila) {
                    const agora = performance.now(); const dt = Math.min(120, agora - (ultimo || agora - 16)); ultimo = agora;
                    // 70 letras/s de base; a fila inteira sai em ~1,2 s quando acumula (e em ~0,6 s depois do fim).
                    // A velocidade PERSEGUE esse alvo em ~0,3 s em vez de saltar a cada rajada do servidor:
                    // o texto acelera e freia macio, sem tranco quando chega um bloco novo.
                    const alvo = Math.max(70, fila.length / (aoEsvaziar ? 0.6 : 1.2));
                    vel += (alvo - vel) * Math.min(1, dt / 300);
                    sobra += vel * dt / 1000;
                    let n = (semMovimento || document.hidden) ? fila.length : Math.floor(sobra);
                    if (n > 0) {
                        sobra -= Math.floor(sobra);
                        // Nunca cortar um par substituto (emoji) nem deixar a palavra pela metade por 1 letra.
                        if (n < fila.length && /[\uD800-\uDBFF]/.test(fila[n - 1])) n++;
                        pintarTexto(fila.slice(0, n)); fila = fila.slice(n);
                    }
                }
                if (fila) { estado.gota = setTimeout(pingar, 16); return; }
                ultimo = 0; sobra = 0; vel = 70;
                if (aoEsvaziar) { const fn = aoEsvaziar; aoEsvaziar = null; fn(); }
            };
            const gotejar = pedaco => { fila += pedaco; if (!estado.gota) estado.gota = setTimeout(pingar, 0); };
            const abrir = () => {
                if (ativo !== estado) return;
                const origem = estado.origem = new EventSource(`/app/assistente/stream/${conversaId}/${encodeURIComponent(turnoId)}?offset=${offset}`);
                const encerrar = () => { fim = true; parar(); };
                origem.addEventListener('open', () => { falhas = 0; });
                origem.addEventListener('texto', ev => { const d = JSON.parse(ev.data); if (d.offset <= offset) return; offset = d.offset; escrevendo(vivo); gotejar(d.pedaco); });
                origem.addEventListener('etapa', ev => {
                    const d = JSON.parse(ev.data); if (vistas.has(d.indice)) return; vistas.add(d.indice);
                    etapaPintada(vivo, d);
                    if (!vivo.texto.textContent) status.textContent = 'Lendo os dados e redigindo a resposta…';
                });
                origem.addEventListener('fim', ev => {
                    const d = JSON.parse(ev.data); fim = true; origem.close(); clearTimeout(estado.timer);
                    // A mensagem final e a verdade. Se ela CONTINUA o que ja esta na tela (ou nada foi
                    // transmitido), o resto entra pela fila, digitado; se diverge, substitui de uma vez.
                    // Os cartoes so nascem depois da ultima letra: texto primeiro, painel depois.
                    const visto = vivo.texto.textContent + fila;
                    if (d.mensagem && d.mensagem !== visto) {
                        if (d.mensagem.startsWith(visto)) { escrevendo(vivo); fila += d.mensagem.slice(visto.length); }
                        else if (d.mensagem.startsWith(vivo.texto.textContent)) { escrevendo(vivo); fila = d.mensagem.slice(vivo.texto.textContent.length); }
                        else { fila = ''; vivo.texto.textContent = d.mensagem; }
                    }
                    aoEsvaziar = () => {
                        if (ativo === estado) ativo = null;
                        paradoDeEscrever(vivo);
                        semTropecos(d.resultados).forEach(r => result(r.resultado));
                        if (d.incompleta) vivo.box.classList.add('assistente__turno--incompleto');
                        resolve();
                    };
                    clearTimeout(estado.gota); estado.gota = setTimeout(pingar, 0);
                });
                origem.addEventListener('erro', ev => { encerrar(); if (fila) { vivo.texto.textContent += fila; fila = ''; } paradoDeEscrever(vivo); reject(new Error(JSON.parse(ev.data).mensagem)); });
                origem.onerror = () => {
                    if (fim || ativo !== estado) return; origem.close();
                    if (++falhas > 5) { fim = true; paradoDeEscrever(vivo); reject(new Error('A conexão com o assistente caiu. Atualize a página para ver a conversa.')); return; }
                    estado.timer = setTimeout(abrir, 1000 * falhas);
                };
            };
            abrir();
        });
    }
    // `destino` existe para o cartao INLINE: o grupo aberto a partir do panorama nasce DENTRO da
    // linha clicada, nao no fim do log (reclamacao de 09/11/2026 — o cartao aparecia longe do clique).
    // Chaves de tribunal com o token `{uf}`: o rotulo legivel mora aqui, o contrato da ferramenta nao muda.
    const UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];
    const ROTULOS_PENDENTES = { 'processos_{uf}': 'Processos no tribunal do estado', 'certidoes_{uf}_civel': 'Certidão cível do estado', 'certidoes_{uf}_criminal': 'Certidão criminal do estado' };
    // O modelo as vezes erra a pauta na 1a chamada e acerta na 2a: o cartao do erro e bastidor, nao
    // resposta. So aparece quando o turno NAO trouxe roteiro nenhum (ai ele e a unica pista do cliente).
    function semTropecos(resultados) {
        const lista = resultados || [];
        const acertou = lista.some(r => r.resultado && r.resultado.tipo === 'roteiro_consulta' && r.resultado.pauta);
        return acertou ? lista.filter(r => !(r.resultado && r.resultado.tipo === 'roteiro_consulta' && (r.resultado.erro || r.resultado.pautas))) : lista;
    }
    // Marca do orgao ao lado do nome da fonte. O mapa vem da pagina (`MarcasFonteTela`), nao da
    // ferramenta. A sigla fica ATRAS da imagem: logo que nao carrega ainda deixa a fonte identificavel,
    // e fonte sem marca (multi-origem, registro de imoveis) mostra so a sigla.
    const MARCAS = (() => {
        try { return JSON.parse(root.querySelector('[data-marcas]').textContent) || {}; } catch (e) { return {}; }
    })();
    const SEM_PESO = new Set(['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'a', 'o']);
    function siglaFonte(chave, nome) {
        const curada = (MARCAS.s || {})[chave]; if (curada) return curada;
        const texto = String(nome || chave || '').trim();
        const sigla = texto.match(/^([A-ZÇÃÕÁÉÍÓÚÂÊÔ]{2,})(?![\p{L}])/u);
        if (sigla) return sigla[1].slice(0, 4);
        return texto.split(/[\s\-—/]+/).filter(p => p && !SEM_PESO.has(p.toLocaleLowerCase('pt-BR')))
            .map(p => p.replace(/^[^\p{L}\p{N}]+/u, '')).filter(Boolean).slice(0, 3).map(p => p.charAt(0).toLocaleUpperCase('pt-BR')).join('');
    }
    // Fonte recusada chega so com o NOME (`fora`): a chave vem das linhas que a conversa ja desenhou.
    const chavePorNome = new Map();
    function iconeFonte(chave, nome) {
        if (chave && nome) chavePorNome.set(nome, chave); else if (!chave) chave = chavePorNome.get(nome) || '';
        const placa = el('span', siglaFonte(chave, nome), 'assistente__fonte-logo'); placa.setAttribute('aria-hidden', 'true');
        if (placa.textContent.length >= 4) placa.classList.add('assistente__fonte-logo--longa');
        const marca = (MARCAS.m || {})[(MARCAS.f || {})[chave]];
        if (marca && marca[0]) {
            placa.classList.add('assistente__fonte-logo--marca');
            const img = el('img'); img.alt = ''; img.loading = 'lazy'; img.decoding = 'async'; img.src = marca[0];
            if (marca[1]) { placa.style.backgroundColor = marca[1]; img.style.backgroundColor = marca[1]; }
            img.addEventListener('error', () => { img.remove(); placa.classList.remove('assistente__fonte-logo--marca'); placa.style.backgroundColor = ''; });
            placa.append(img);
        }
        return placa;
    }
    // CPF ou CNPJ digitado no cartao: mascara enquanto digita e confere os digitos verificadores aqui,
    // para o erro aparecer no campo e nao depois de uma ida ao servidor (que confere de novo).
    // CNPJ aceita letra nas 12 primeiras posicoes (alfanumerico da Receita); os dois DVs sao numeros.
    const docLimpo = v => String(v || '').toUpperCase().replace(/[^0-9A-Z]/g, '');
    function docTipo(limpo) { return /[A-Z]/.test(limpo) || limpo.length > 11 ? 'CNPJ' : 'CPF'; }
    function docMascara(limpo) {
        if (docTipo(limpo) === 'CPF') {
            const d = limpo.slice(0, 11);
            return d.replace(/^(\d{3})(\d)/, '$1.$2').replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3').replace(/\.(\d{3})(\d)/, '.$1-$2');
        }
        const c = limpo.slice(0, 14);
        return [c.slice(0, 2), c.slice(2, 5), c.slice(5, 8)].filter(Boolean).join('.')
            + (c.length > 8 ? '/' + c.slice(8, 12) : '') + (c.length > 12 ? '-' + c.slice(12, 14) : '');
    }
    function docValido(limpo) {
        if (/^\d{11}$/.test(limpo)) {
            if (/^(\d)\1{10}$/.test(limpo)) return false;
            const dv = n => { let s = 0; for (let i = 0; i < n; i++) s += Number(limpo[i]) * (n + 1 - i); const r = (s * 10) % 11; return r === 10 ? 0 : r; };
            return dv(9) === Number(limpo[9]) && dv(10) === Number(limpo[10]);
        }
        if (/^[0-9A-Z]{12}\d{2}$/.test(limpo)) {
            if (/^(.)\1{13}$/.test(limpo)) return false;
            const dv = n => { let s = 0, peso = 2; for (let i = n - 1; i >= 0; i--) { s += (limpo.charCodeAt(i) - 48) * peso; peso = peso === 9 ? 2 : peso + 1; } const r = s % 11; return r < 2 ? 0 : 11 - r; };
            return dv(12) === Number(limpo[12]) && dv(13) === Number(limpo[13]);
        }
        return false;
    }
    // Campo + botao na mesma linha, com a leitura do que foi digitado logo abaixo. `enviar(doc, botao)`.
    function campoDocumento(box, enviar) {
        const bloco = el('div', null, 'assistente__doc');
        const id = 'assistente-doc-' + Math.random().toString(36).slice(2, 8);
        const rotulo = el('label', 'CPF ou CNPJ', 'assistente__doc-rotulo'); rotulo.htmlFor = id;
        const linha = el('div', null, 'assistente__doc-linha');
        const doc = el('input'); doc.id = id; doc.type = 'text'; doc.inputMode = 'text'; doc.autocomplete = 'off'; doc.spellcheck = false;
        doc.maxLength = 18; doc.placeholder = '000.000.000-00 ou 00.000.000/0000-00'; doc.setAttribute('autocapitalize', 'characters');
        const botao = el('button', 'Continuar'); botao.type = 'button'; botao.className = 'assistente__cesta-cta'; botao.disabled = true;
        const dica = el('p', '', 'assistente__doc-dica'); dica.id = id + '-dica'; dica.setAttribute('role', 'status'); doc.setAttribute('aria-describedby', dica.id);
        const pintar = () => {
            const limpo = docLimpo(doc.value); const tipo = docTipo(limpo); const cheio = limpo.length === (tipo === 'CPF' ? 11 : 14);
            const ok = cheio && docValido(limpo);
            let estado = '', texto = 'Se já estiver no seu cadastro, uso os dados de lá.';
            if (ok) { estado = 'ok'; texto = tipo === 'CPF' ? 'CPF válido · pessoa física' : 'CNPJ válido · pessoa jurídica'; }
            else if (cheio) { estado = 'erro'; texto = `${tipo} inválido: confira os dígitos.`; }
            else if (limpo.length) texto = tipo === 'CPF' ? `${limpo.length} de 11 dígitos do CPF (ou 14 do CNPJ)` : `${limpo.length} de 14 caracteres do CNPJ`;
            bloco.dataset.estado = estado; dica.textContent = texto;
            doc.setAttribute('aria-invalid', estado === 'erro' ? 'true' : 'false');
            botao.disabled = !ok;
            return ok;
        };
        doc.addEventListener('input', () => {
            // O cursor volta para depois do mesmo caractere util: corrigir um digito no meio nao joga para o fim.
            const antes = docLimpo(doc.value.slice(0, doc.selectionStart || 0)).length;
            const mascarado = docMascara(docLimpo(doc.value)); doc.value = mascarado;
            let pos = 0, vistos = 0;
            while (pos < mascarado.length && vistos < antes) { if (/[0-9A-Z]/.test(mascarado[pos])) vistos++; pos++; }
            try { doc.setSelectionRange(pos, pos); } catch (e) { /* campo sem selecao */ }
            pintar();
        });
        const ir = () => { if (pintar() && !botao.dataset.enviando) enviar(docLimpo(doc.value), botao); };
        doc.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ir(); } });
        botao.addEventListener('click', ir);
        linha.append(doc, botao); bloco.append(rotulo, linha, dica); box.append(bloco); pintar();
        // Teclado fisico: o campo ja nasce com o cursor. No toque nao — abriria o teclado sobre o cartao.
        if (!window.matchMedia('(pointer: coarse)').matches) requestAnimationFrame(() => { if (doc.isConnected) doc.focus({ preventScroll: true }); });
        return doc;
    }
    // Linha de UMA fonte: nome, preco desta conta, selos, exigencias e a caixa de marcar. Mora fora dos
    // ramos porque o cartao do catalogo e o do roteiro desenham a MESMA linha — duas copias divergem.
    function linhaFonte(f, caixas) {
        const livre = f.estado === 'disponivel';
        // `destaque` = fonte que a pessoa pediu pelo nome: primeira da lista, com faixa e selo.
        const linha = el('label', null, 'assistente__fonte' + (livre ? '' : ' assistente__fonte--off') + (f.destaque ? ' assistente__fonte--destaque' : ''));
        const check = el('input'); check.type = 'checkbox'; check.value = f.chave || '';
        check.disabled = !livre; if (livre) caixas.push(check);
        const corpo = el('div', null, 'assistente__fonte-corpo');
        const topo = el('div', null, 'assistente__fonte-topo');
        // Nome e selo de finalidade andam JUNTOS, num so filho do topo: com tres filhos o
        // `space-between` jogaria o selo para o meio e o preco deixaria de alinhar a direita.
        const titulo = el('span', null, 'assistente__fonte-nome');
        titulo.append(document.createTextNode(f.nome || f.chave));
        if (f.sensivel) {
            const selo = el('span', 'Exige finalidade (LGPD)', 'assistente__selo');
            selo.style.marginLeft = '8px'; selo.style.verticalAlign = 'middle'; selo.style.display = 'inline-block';
            titulo.append(selo);
        }
        topo.append(titulo);
        // Preco na cota segue a convencao da vitrine (`_catalogo-fontes`): risca o que a
        // pessoa pagaria avulso e destaca o R$ 0,00 que a cota paga, NO LUGAR DO PRECO. O selo
        // "Na cota" na fila de chips dizia o beneficio longe do numero — ao lado do nome — e o
        // R$ 0,60 do card continuava parecendo cobranca (reclamacao de 10/11/2026).
        // `preco_cheio` (tabela) so chega quando o plano baixou o preco: e ele que se risca, nos TRES
        // casos — na cota, incluso no plano e fora da cota com desconto. Riscar so o da cota deixava a
        // linha paga parecendo preco cheio ao lado de uma com vantagem (12/11/2026).
        const cheio = Number(f.preco_cheio) > Number(f.preco) ? Number(f.preco_cheio) : 0;
        const preco = el('span', null, 'assistente__fonte-preco');
        if (f.cota_cartorio) {
            preco.append(el('span', f.cota_cartorio.rotulo, 'assistente__fonte-preco-nota'));
        } else if (f.preco === 'sob consulta') {
            preco.textContent = 'Sob consulta';
        } else if (f.cota) {
            // Contador da cota no lugar do preco, gemeo de `components/consultas/contador-cota.blade.php`
            // (16/12/2026): `12/75 hoje` com vaga; cota usada, `75/75 • R$ 0,50`. Mudou la, mude aqui.
            const c = f.cota;
            const quando = (c.eixo === 'especiais' ? 'especiais ' : '') + (c.quando || (c.diaria ? 'hoje' : 'no mês'));
            if (c.teto_trial) {
                preco.append(el('span', 'Limite do teste', 'assistente__fonte-preco-riscado'));
                preco.append(el('span', '•', 'assistente__fonte-preco-nota'));
                preco.append(el('strong', brl(c.valor)));
                preco.title = `Você chegou ao limite de consultas especiais do teste. Cada consulta a mais custa ${brl(c.valor)}.`;
            } else if (c.cheia) {
                const falta = c.restante > 0 && c.restante < c.peso;
                preco.append(el('span', `${c.usado}/${c.limite}` + (falta ? ` · exige ${c.peso}` : ''), 'assistente__fonte-preco-riscado'));
                preco.append(el('span', '•', 'assistente__fonte-preco-nota'));
                preco.append(el('strong', brl(c.valor)));
                preco.title = falta ? `Esta fonte exige ${c.peso} unidades por alvo. Unidades disponíveis: ${c.restante}.` : (c.diaria
                    ? `As ${c.limite} consultas de hoje já foram usadas. Até a meia-noite, cada consulta custa ${brl(c.valor)}.`
                    : `As ${c.limite} consultas do ciclo já foram usadas. Até ${c.volta_em}, cada consulta custa ${brl(c.valor)}.`);
            } else {
                preco.append(el('strong', `${c.usado}/${c.limite}`, 'assistente__fonte-preco-cota'));
                preco.append(el('span', quando, 'assistente__fonte-preco-nota'));
                preco.title = `Você usou ${c.usado} de ${c.limite} consultas ${c.diaria ? 'hoje. A cota volta à meia-noite.' : 'neste ciclo. A cota volta em ' + c.volta_em + '.'}`
                    + ` Quando acabar, cada consulta custa ${brl(c.valor)}.`;
            }
            if (c.tribunais_por_consulta) preco.title += ` Até ${c.tribunais_por_consulta} tribunais do mesmo documento contam 1 consulta.`;
        } else if (f.incluso_na_cota && Number(f.preco) > 0) {
            preco.append(el('s', brl(cheio || f.preco), 'assistente__fonte-preco-riscado'));
            preco.append(el('strong', brl(0), 'assistente__fonte-preco-cota'));
            preco.append(el('span', 'na cota', 'assistente__fonte-preco-nota'));
            // A cota e por ALVO e acaba: a tela reconfere antes de cobrar, e o cartao do chat
            // nao pode prometer gratuidade sem esse limite escrito.
            preco.title = 'Incluso na cota do seu plano enquanto houver cota. Fora dela, '
                + brl(f.preco) + ' por alvo. O total e confirmado na tela antes de consultar.';
        } else if (f.a_partir_de || f.preco_uf) {
            // Cartorio: sem a UF o numero e o PISO do emolumento, e seco parecia o custo da chamada.
            if (f.a_partir_de) preco.append(el('span', 'a partir de', 'assistente__fonte-preco-nota'));
            preco.append(el('strong', brl(f.preco)));
            if (f.preco_uf) preco.append(el('span', 'em ' + f.preco_uf, 'assistente__fonte-preco-nota'));
            preco.title = f.preco_uf
                ? `Emolumento de ${f.preco_uf} mais a taxa do serviço. O valor é confirmado na cotação, antes de cobrar.`
                : 'Menor emolumento do país mais a taxa do serviço. O valor muda conforme o estado ou o cartório e é fechado na cotação, antes de cobrar.';
        } else if (cheio) {
            preco.append(el('s', brl(cheio), 'assistente__fonte-preco-riscado'));
            if (f.incluso_no_plano && !Number(f.preco)) {
                preco.append(el('strong', 'Incluso', 'assistente__fonte-preco-cota'));
                preco.title = `Preço de tabela ${brl(cheio)}. Seu plano inclui esta consulta sem cobrança por alvo.`;
            } else {
                preco.append(el('strong', brl(f.preco), 'assistente__fonte-preco-cota'));
                preco.append(el('span', 'no seu plano', 'assistente__fonte-preco-nota'));
                preco.title = `Preço de tabela ${brl(cheio)}, com ${Math.round((1 - f.preco / cheio) * 100)}% de desconto do seu plano.`;
            }
        } else {
            preco.textContent = brl(f.preco);
        }
        topo.append(preco);
        corpo.append(topo);
        const chips = el('div', null, 'assistente__fonte-chips');
        if (f.destaque) chips.append(el('span', 'Você pediu', 'assistente__selo assistente__selo--destaque'));
        if (!livre) chips.append(el('span', f.estado_label || ESTADOS[f.estado] || f.estado, 'assistente__selo'));
        // Fonte com recorte de estado diz QUAIS: sem isto, 42 tribunais de outros estados
        // pareciam servir para o alvo. Fonte nacional nao ganha selo — ausencia ja e o normal.
        if (Array.isArray(f.uf_escopo) && f.uf_escopo.length) {
            const ufs = f.uf_escopo.slice(0, 3).join('/') + (f.uf_escopo.length > 3 ? ` +${f.uf_escopo.length - 3}` : '');
            chips.append(el('span', `Só ${ufs}`, 'assistente__selo'));
        }
        // Prazo e a diferenca entre "sai agora" e "volta em dias": merece chip, nao rodape.
        (f.especificidades || []).forEach(e => {
            if (/chega em|etapas/i.test(e.rotulo || '')) chips.append(el('span', e.rotulo, 'assistente__selo'));
        });
        if (chips.childNodes.length) corpo.append(chips);
        const exige = [].concat(f.requisitos_alvo || [], f.requisitos_pf || [])
            .filter(x => typeof x === 'string').map(exigeRotulo);
        if (exige.length) corpo.append(el('p', 'Precisa do alvo: ' + [...new Set(exige)].join(', '), 'assistente__fonte-exige'));
        if (!livre && f.motivo_manutencao) corpo.append(el('p', f.motivo_manutencao, 'assistente__fonte-exige'));
        // Roteiro (padrao da pergunta) e catalogo (fonte pedida pelo nome): `marcada` vem da ferramenta.
        if (livre && f.marcada) check.checked = true;
        linha.append(check, iconeFonte(f.chave, f.nome), corpo);
        return linha;
    }
    // Rodape da cesta: soma o que esta marcado e leva para a TELA, que reconfere e cobra. O chat nao cobra.
    function cesta(box, caixas, fontes) {
        if (!caixas.length) return;
        // A cesta e o ponto de decisao do cartao, entao ela e uma BARRA, nao uma linha de rodape: o total
        // em numero grande, a contagem embaixo, o botao que consulta com a quantidade escrita nele e os
        // dois caminhos secundarios como links discretos. Em 11/11/2026 tudo isso era uma frase de 14 px
        // ("12 fontes · R$ 7,14 · 4 na cota") ao lado de tres controles do mesmo peso.
        const rodape = el('footer', null, 'assistente__cesta');
        const soma = el('div', null, 'assistente__cesta-soma');
        const valor = el('strong', null, 'assistente__cesta-valor');
        const resumo = el('span', null, 'assistente__cesta-resumo');
        const rotuloTotal = el('span', 'Total das marcadas', 'assistente__cesta-rotulo');
        soma.append(rotuloTotal, valor, resumo);
        const acoes = el('div', null, 'assistente__cesta-acoes');
        const todas = el('button', 'Marcar todas'); todas.type = 'button'; todas.className = 'assistente__cesta-todas';
        const cta = el('button', 'Consultar selecionadas'); cta.type = 'button'; cta.className = 'assistente__cesta-cta';
        const naTela = el('a', 'Abrir na tela de Consultas', 'assistente__cesta-tela'); naTela.dataset.link = '';
        const extras = el('div', null, 'assistente__cesta-extras'); extras.append(todas, naTela);
        acoes.append(cta, extras);
        const pintar = () => {
            const marcadas = caixas.filter(c => c.checked);
            // A mesma unidade não pode zerar duas escolhas. Cartões antigos podem vir sem eixo.
            const selecao = marcadas.map(c => fontes.find(x => x.chave === c.value) || {});
            const estimativa = window.estimarCotaConsultas(selecao.map(f => {
                const c = f.cota || f.cota_cartorio;
                const bloco = c?.tribunais_por_consulta;
                const valor = typeof f.preco === 'number' ? Math.round(100 * f.preco) : null;
                return {
                    alvo: 0, valor,
                    cota: c ? {
                        ...c, eixo: c.eixo || 'consultas', restante: c.restante ?? c.limite - c.usado,
                        por_bloco: !!bloco, tamanho_bloco: bloco || 1,
                    } : f.incluso_na_cota ? { eixo: 'inclusas', restante: Infinity } : null,
                };
            }));
            const naCota = estimativa.unidades;
            const alvo = alvoEscolhido ? ` · alvo ${alvoEscolhido.nome}` : '';
            // Ato de cartorio marcado sem preco fechado: o total e piso, e o rotulo diz isso.
            rotuloTotal.textContent = !estimativa.aCotar && selecao.some(f => f.a_partir_de) ? 'Total das marcadas, a partir de' : 'Total das marcadas';
            valor.textContent = !marcadas.length ? '-' : estimativa.aCotar ? 'Sob consulta' : brl(estimativa.total / 100);
            resumo.textContent = marcadas.length
                ? `${plural(marcadas.length, 'fonte marcada', 'fontes marcadas')} de ${caixas.length}`
                    + (naCota ? ` · ${naCota} na cota do plano` : '') + alvo
                : 'Marque as fontes que quer consultar';
            cta.textContent = marcadas.length ? `Consultar ${plural(marcadas.length, 'fonte', 'fontes')}` : 'Consultar selecionadas';
            rodape.classList.toggle('assistente__cesta--vazia', !marcadas.length);
            todas.textContent = marcadas.length === caixas.length ? 'Desmarcar todas' : 'Marcar todas';
            cta.setAttribute('aria-disabled', marcadas.length ? 'false' : 'true');
            naTela.hidden = !marcadas.length;
            if (!marcadas.length) { naTela.removeAttribute('href'); return; }
            // Caminho secundario: a tela de Consultas ja aberta com as mesmas fontes e o mesmo alvo.
            let url = '/app/consultas?fonte=' + marcadas.map(c => encodeURIComponent(c.value)).join(',');
            if (alvoEscolhido) url += `&alvo=${alvoEscolhido.tipo}:${alvoEscolhido.id}`;
            naTela.href = url;
        };
        caixas.forEach(c => c.addEventListener('change', pintar));
        todas.addEventListener('click', () => { const ligar = caixas.some(c => !c.checked); caixas.forEach(c => { c.checked = ligar; }); pintar(); });
        // O clique PREPARA o pedido aqui mesmo (R$ 0, sem turno de IA): nasce o cartao que confere alvo e
        // dado faltando e, pronto, mostra o preco e o botao que de fato consulta.
        // `result` pinta no FIM do log: com respostas depois do catalogo, o cartao nascia longe do clique e
        // parecia que o botao nao fazia nada; cada clique empilhava mais um (20/11/2026). O cartao vem para
        // logo abaixo do catalogo, e clicar de novo TROCA o anterior enquanto ele nao virou consulta.
        let preparado = null;
        cta.addEventListener('click', async () => {
            if (cta.getAttribute('aria-disabled') === 'true' || cta.disabled) return;
            cta.disabled = true;
            try {
                result(await post('consulta/preparar', { conversa_id: conversaId, fontes: caixas.filter(c => c.checked).map(c => c.value),
                    alvo_tipo: alvoEscolhido ? alvoEscolhido.tipo : 'documento', alvo_id: alvoEscolhido ? alvoEscolhido.id : 0 }));
                const novo = log.lastElementChild;
                let topo = box;
                while (topo.parentElement && topo.parentElement !== log) topo = topo.parentElement;
                if (preparado && preparado.isConnected && !preparado.querySelector('[data-tempo]')) preparado.replaceWith(novo);
                else if (novo !== topo) topo.after(novo);
                preparado = novo;
                novo.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            } catch (e) { status.textContent = e.message; }
            finally { cta.disabled = false; }
        });
        rodape.append(soma, acoes, el('p', 'O clique não cobra: você confere alvo e preço antes de confirmar.', 'assistente__cesta-garantia'));
        box.append(rodape);
        cestas.add(pintar); pintar();
    }
    // ---- Consulta pelo chat -----------------------------------------------------------------------
    // Lotes abertos por esta tela que ainda estao rodando: timers de busca e do relogio, todos limpos ao
    // sair (`clearTimeout` tambem encerra `setInterval`: os dois dividem os mesmos ids).
    const vigias = new Set();
    window._cleanupFunctions.assistenteConsultas = () => { vigias.forEach(clearTimeout); vigias.clear(); };
    function campo(box, rotulo, tipo = 'input') {
        const linha = el('label', null, 'assistente__campo');
        linha.append(el('span', rotulo));
        const entrada = el(tipo); linha.append(entrada); box.append(linha);
        return entrada;
    }
    // ---- Linha do tempo da consulta (20/11/2026, ideia A aprovada) ----------------------------------
    // O estado de cada fonte vem do servidor POR CHAVE gravada (`CestaConsulta::situacao`, que le o
    // `RedeOficialPresenter` da tela do lote), nunca pela posicao na lista do job. Falha e "nao concluida":
    // nada aqui promete estorno. PDF so do comprovante arquivado, que o servidor ja filtrou.
    const FONTE_ESTADO = { espera: 'Na fila', processando: 'Consultando', recebida: 'Concluída', em_emissao: 'Aguardando emissão', aguardando_retorno: 'Nova tentativa', falha: 'Não concluída' };
    const FINAIS = ['recebida', 'em_emissao', 'falha'];
    const MARCO = {
        recebida: '<path d="m5 12 5 5 9-10"/>', processando: '<path d="M21 12a9 9 0 1 1-6.2-8.6"/>', falha: '<path d="M18 6 6 18M6 6l12 12"/>',
        em_emissao: '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l2 2"/>', aguardando_retorno: '<path d="M20 12a8 8 0 1 1-2.3-5.7"/><path d="M20 4v5h-5"/>',
        espera: '<circle cx="12" cy="12" r="3" fill="currentColor"/>',
    };
    const relogio = ms => {
        const t = Math.max(0, Math.floor(ms / 1000)); const h = Math.floor(t / 3600), m = Math.floor(t % 3600 / 60), s = String(t % 60).padStart(2, '0');
        return h ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
    };
    // O orgao responde em caixa alta ("NEGATIVA"); no selo, so a primeira maiuscula.
    const leituraCurta = t => (t && t.length > 3 && t === t.toUpperCase()) ? t.charAt(0) + t.slice(1).toLowerCase() : (t || '');
    // Selo na cor do veredito (DS: cor por `background-color` inline); texto escuro so no fundo claro (o neutro).
    const textoSobre = hex => { const n = parseInt(String(hex).replace('#', ''), 16); const [r, g, b] = [n >> 16 & 255, n >> 8 & 255, n & 255]; return (0.299 * r + 0.587 * g + 0.114 * b) > 150 ? '#111827' : '#ffffff'; };
    function secaoTempo(box) {
        let sec = box.querySelector('[data-tempo]');
        if (sec) return sec;
        sec = el('section', null, 'assistente__tempo'); sec.dataset.tempo = '';
        const topo = el('div', null, 'assistente__tempo-topo');
        const resumo = el('p', 'Iniciando a consulta…', 'assistente__tempo-resumo'); resumo.setAttribute('role', 'status');
        const barra = el('div', null, 'assistente__tempo-barra'); barra.setAttribute('aria-hidden', 'true'); barra.append(el('span'));
        topo.append(resumo, el('span', '', 'assistente__tempo-relogio'));
        sec.append(topo, barra, el('ol', null, 'assistente__tempo-lista'), el('p', 'Pode sair desta conversa: o resultado fica salvo.', 'assistente__tempo-pe'));
        box.append(sec);
        return sec;
    }
    function linhaTempo(f, inicio) {
        const li = el('li', null, 'assistente__tempo-fonte'); li.dataset.estado = f.estado || 'espera';
        const marco = el('span', null, 'assistente__tempo-marco'); marco.setAttribute('aria-hidden', 'true');
        marco.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">${MARCO[f.estado] || MARCO.espera}</svg>`;
        const corpo = el('div', null, 'assistente__tempo-corpo');
        const linha = el('div', null, 'assistente__tempo-linha'); const acoes = el('div', null, 'assistente__tempo-acoes');
        linha.append(el('span', f.nome || f.chave, 'assistente__tempo-nome'), acoes);
        if (f.estado === 'recebida' && f.selo && /^#[0-9a-f]{6}$/i.test(f.selo.hex || '')) {
            const selo = el('span', leituraCurta(f.leitura) || f.selo.label, 'assistente__tempo-selo');
            selo.style.backgroundColor = f.selo.hex; selo.style.color = textoSobre(f.selo.hex); acoes.append(selo);
        } else {
            acoes.append(el('span', f.estado === 'recebida' ? (leituraCurta(f.leitura) || 'Concluída') : (FONTE_ESTADO[f.estado] || 'Na fila'), 'assistente__tempo-chip'));
        }
        if (typeof f.pdf_url === 'string' && /^\/app\/consulta\/resultado\/\d+\/comprovante\/[a-z0-9_]+$/.test(f.pdf_url)) {
            const pdf = el('a', 'Baixar PDF', 'assistente__tempo-pdf'); pdf.href = f.pdf_url; pdf.target = '_blank'; pdf.rel = 'noopener'; acoes.append(pdf);
        }
        const sub = {
            recebida: f.em && inicio ? `Respondeu em ${relogio(Date.parse(f.em) - inicio)}` : 'Respondeu',
            processando: 'Consultando agora…', espera: 'Aguardando a vez.', falha: 'A fonte não entregou desta vez.',
            em_emissao: 'O órgão emite o documento depois; ele aparece na tela de Consultas.', aguardando_retorno: 'O sistema tenta de novo sozinho.',
        }[f.estado] || '';
        corpo.append(linha);
        // Fonte ASSINCRONA esperando o orgao: painel proprio com o texto da vitrine (`espera`, do catalogo),
        // no lugar da frase generica. Sem texto do catalogo, fica a frase.
        const aguarda = ['em_emissao', 'aguardando_retorno'].includes(f.estado) && f.espera && f.espera.texto;
        if (sub && !aguarda) corpo.append(el('p', sub, 'assistente__tempo-sub'));
        if (aguarda) {
            const painel = el('div', null, 'assistente__tempo-espera');
            const icone = el('span', null, 'assistente__tempo-espera-icone'); icone.setAttribute('aria-hidden', 'true');
            icone.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
            const texto = el('div');
            texto.append(el('strong', f.estado === 'em_emissao' ? 'Aguardando o órgão emitir' : 'Nova tentativa agendada'));
            if (f.espera.rotulo) texto.append(el('span', ' · ' + f.espera.rotulo, 'assistente__tempo-espera-rotulo'));
            texto.append(el('p', f.espera.texto));
            painel.append(icone, texto); corpo.append(painel);
        }
        if (f.aviso && ['processando', 'espera'].includes(f.estado)) corpo.append(el('p', f.aviso, 'assistente__tempo-aviso'));
        const previa = f.estado === 'recebida' ? previaFonte(f) : null;
        if (previa) corpo.append(previa);
        li.append(marco, corpo);
        return li;
    }
    // Previa do RESULTADO (20/11/2026): o recorte que o servidor tira dos blocos da tela do lote (mensagem,
    // ate 6 campos, tamanho das listas) e a capa do documento, que abre o visualizador compartilhado
    // (`x-preview-arquivo`: modal no desktop, aba nativa no celular). O completo segue em "Ver resultado completo".
    const RE_PDF = /^\/app\/consulta\/resultado\/\d+\/comprovante\/[a-z0-9_]+$/;
    function previaFonte(f) {
        const p = f.previa || null;
        const temDoc = typeof f.pdf_url === 'string' && RE_PDF.test(f.pdf_url);
        if (!p && !temDoc) return null;
        const caixa = el('div', null, 'assistente__tempo-previa');
        if (temDoc) {
            const doc = el('a', null, 'assistente__tempo-doc');
            doc.href = f.pdf_url + '?preview=1'; doc.target = '_blank'; doc.rel = 'noopener';
            doc.dataset.previewUrl = f.pdf_url + '?preview=1'; doc.dataset.downloadUrl = f.pdf_url; doc.dataset.previewNome = f.nome || f.chave;
            doc.setAttribute('aria-label', `Ver documento: ${f.nome || f.chave}`);
            const capa = el('img'); capa.alt = ''; capa.loading = 'lazy'; capa.decoding = 'async'; capa.src = f.pdf_url + '?miniatura=1';
            // Sem previa no servidor (formato sem capa): fica o rotulo "PDF" desenhado pelo CSS.
            capa.addEventListener('error', () => { capa.remove(); doc.classList.add('assistente__tempo-doc--sem-capa'); }, { once: true });
            doc.append(capa, el('span', 'Ver documento', 'assistente__tempo-doc-rotulo'));
            doc.addEventListener('click', e => { if (typeof window.abrirPreviewArquivo === 'function') window.abrirPreviewArquivo(e, doc); });
            caixa.append(doc);
        }
        const dados = el('div', null, 'assistente__tempo-dados');
        if (p && p.mensagem) dados.append(el('p', p.mensagem, 'assistente__tempo-msg'));
        // O campo que so repete o selo ("Situacao informada: Negativa") sai: o selo ja esta na linha de cima.
        const repetida = String(f.leitura || '').trim().toLowerCase();
        const itens = ((p && p.itens) || []).filter(i => i && i.valor && String(i.valor).trim().toLowerCase() !== repetida);
        if (itens.length) {
            const campos = el('dl', null, 'assistente__tempo-campos');
            itens.forEach(i => {
                const par = el('div'); const valor = el('dd');
                if (/^https:\/\/[^\s"'<>]+$/i.test(i.valor)) {
                    const a = el('a', new URL(i.valor).hostname); a.href = i.valor; a.target = '_blank'; a.rel = 'noopener noreferrer'; valor.append(a);
                } else valor.textContent = i.valor;
                par.append(el('dt', i.label), valor); campos.append(par);
            });
            dados.append(campos);
        }
        ((p && p.listas) || []).forEach(l => {
            const bloco = el('div', null, 'assistente__tempo-lista-previa');
            bloco.append(el('p', `${l.titulo} · ${plural(l.total, 'registro', 'registros')}`));
            if ((l.amostra || []).length) { const ul = el('ul'); l.amostra.forEach(x => ul.append(el('li', x))); bloco.append(ul); }
            dados.append(bloco);
        });
        if (dados.childNodes.length) caixa.append(dados);
        return caixa.childNodes.length ? caixa : null;
    }
    function pintarTempo(box, est) {
        const s = est.s || {}; const sec = secaoTempo(box);
        const fontes = s.fontes || [];
        const prontas = fontes.filter(f => FINAIS.includes(f.estado)).length;
        const aberta = !s.lote_id || !!s.em_andamento;
        const emissao = fontes.some(f => f.estado === 'em_emissao');
        // Ainda sem resposta do job (so o esqueleto do clique): "iniciando", nunca "0 de 4" seco.
        const iniciando = !s.lote_id || (!s.iniciado_em && fontes.every(f => f.estado === 'espera'));
        const aCaminho = fontes.filter(f => f.estado === 'em_emissao').length;
        const titulo = box.querySelector('.assistente__rhead strong');
        if (titulo && s.lote_id) titulo.textContent = `Consulta #${s.lote_id} ` + (aberta ? 'em andamento' : (emissao ? 'aguardando emissão' : 'concluída'));
        sec.querySelector('.assistente__tempo-resumo').textContent = iniciando ? 'Iniciando a consulta…'
            : !fontes.length ? (aberta ? 'Consultando as fontes…' : 'Consulta encerrada.')
            : aberta ? `${prontas} de ${plural(fontes.length, 'fonte', 'fontes')} ${fontes.length === 1 ? 'concluída' : 'concluídas'}`
            : aCaminho ? `${plural(aCaminho, 'documento a caminho', 'documentos a caminho')} · ${fontes.filter(f => f.estado === 'recebida').length} de ${fontes.length} prontas`
            : plural(fontes.length, 'fonte consultada', 'fontes consultadas');
        sec.querySelector('.assistente__tempo-barra span').style.width = !aberta ? '100%'
            : (!iniciando && fontes.length ? Math.max(4, Math.round(prontas / fontes.length * 100)) : 4) + '%';
        sec.classList.toggle('assistente__tempo--iniciando', iniciando);
        // Barra indeterminada ate a 1a fonte concluir. O servidor SEMPRE manda `iniciado_em` (antes do job,
        // cai no `updated_at` do lote), entao "iniciando" acabava na 1a busca e a barra caia para 4%, parada
        // ate a fonte responder: numa consulta de 1 fonte, do clique ao fim ("anda e depois zera", 20/11/2026).
        sec.classList.toggle('assistente__tempo--indeterminada', aberta && prontas === 0);
        // Linha que nao mudou e a MESMA: refazer tudo a cada busca recarregava a capa do documento (piscava).
        const lista = sec.querySelector('.assistente__tempo-lista');
        const atuais = new Map([...lista.children].map(li => [li.dataset.chave, li]));
        lista.replaceChildren(...fontes.map(f => {
            const assinatura = JSON.stringify([f.estado, f.leitura, f.selo, f.pdf_url, f.previa, f.em, f.aviso, est.inicio]);
            const velha = atuais.get(f.chave);
            if (velha && velha.dataset.assinatura === assinatura) return velha;
            const li = linhaTempo(f, est.inicio); li.dataset.chave = f.chave; li.dataset.assinatura = assinatura;
            return li;
        }));
        refazerTempo(sec, s, aberta);
        // Com documento a caminho o rodape EXPLICA a espera, em vez de sumir com a consulta "fechada".
        const pe = sec.querySelector('.assistente__tempo-pe');
        pe.hidden = !aberta && !aCaminho;
        pe.textContent = aCaminho && !aberta
            ? 'O documento a caminho aparece aqui assim que o órgão emitir. Pode fechar a conversa: o resultado fica salvo.'
            : 'Pode sair desta conversa: o resultado fica salvo.';
    }
    // Fonte que NAO concluiu (lote #1155, 20/11/2026: o chat nao tinha saida nenhuma). `refazer` vem do
    // servidor so para falha NOSSA ja estornada: o clique PREPARA um pedido novo (R$ 0) e o cartao novo
    // pede o Confirmar, como qualquer pedido do chat. Reconsulta com desconto mora na tela do lote.
    function refazerTempo(sec, s, aberta) {
        let caixa = sec.querySelector('[data-refazer]');
        const temRefazer = !!(s.refazer && Array.isArray(s.refazer.fontes) && s.refazer.fontes.length);
        const temDesconto = !!s.reconsulta_desconto && /^\/app\/consulta\/lote\/\d+$/.test(s.url || '');
        if (aberta || (!temRefazer && !temDesconto)) { if (caixa) caixa.remove(); return; }
        if (caixa) return;
        caixa = el('div', null, 'assistente__tempo-refazer'); caixa.dataset.refazer = '';
        if (temRefazer) {
            const n = s.refazer.fontes.length;
            const botao = el('button', n === 1 ? 'Tentar de novo' : `Tentar de novo as ${n}`, 'assistente__cesta-cta'); botao.type = 'button';
            const msg = el('p', 'A falha foi do nosso lado e o valor já voltou. O pedido é preparado de novo para você conferir e confirmar.', 'assistente__tempo-sub');
            msg.setAttribute('role', 'status');
            botao.addEventListener('click', async () => {
                botao.disabled = true; botao.textContent = 'Preparando…';
                try {
                    result(await post('consulta/preparar', Object.assign({ conversa_id: conversaId }, s.refazer)));
                    botao.textContent = 'Pedido preparado abaixo';
                } catch (e) {
                    msg.textContent = /indispon/i.test(e.message)
                        ? 'Esta conversa foi encerrada. Peça a consulta numa conversa nova ou use "Tentar novamente" na tela do resultado.'
                        : e.message;
                    botao.disabled = false; botao.textContent = n === 1 ? 'Tentar de novo' : `Tentar de novo as ${n}`;
                }
            });
            caixa.append(botao, msg);
        }
        if (temDesconto) link(caixa, s.url, 'Reconsultar com desconto na tela do resultado', 'assistente__tempo-pdf');
        sec.querySelector('.assistente__tempo-pe').before(caixa);
    }
    // Acompanha o lote ate ele sair de "em andamento". Leitura local: nao cobra e nao toca origem.
    // O relogio anda por segundo entre as buscas, pelo relogio do SERVIDOR (`agora`), nao do aparelho.
    function acompanharLote(box, pedido, inicial, vigiarAgora, esqueleto = null) {
        const est = { s: null, offset: 0, inicio: null, fim: null };
        let ponteiro = null;
        const parar = () => { if (ponteiro) { clearInterval(ponteiro); vigias.delete(ponteiro); ponteiro = null; } };
        const tick = () => {
            const r = box.querySelector('.assistente__tempo-relogio');
            if (r) r.textContent = est.inicio ? relogio((est.fim || (Date.now() + est.offset)) - est.inicio) : '';
        };
        const absorver = s => {
            // O servidor ainda nao achou o lote: o esqueleto do clique fica (nao some para "vazio").
            if (!s.lote_id && est.s && (est.s.fontes || []).length) return;
            est.s = s;
            if (s.agora) est.offset = Date.parse(s.agora) - Date.now();
            est.inicio = s.iniciado_em ? Date.parse(s.iniciado_em) : null;
            est.fim = s.encerrado_em ? Date.parse(s.encerrado_em) : null;
            pintarTempo(box, est); tick();
        };
        const proximo = (tentativa, lenta = false) => {
            // 4 s nos primeiros 2 minutos, depois 15 s; para em 20 minutos (certidao longa segue na tela do lote).
            // Lote FECHADO com documento a caminho (duas etapas): 60 s, por ate 2 h com a aba aberta.
            if (tentativa >= (lenta ? 120 : 90)) { parar(); return; }
            const timer = setTimeout(() => { vigias.delete(timer); passo(tentativa + 1, lenta); }, lenta ? 60000 : (tentativa < 30 ? 4000 : 15000));
            vigias.add(timer);
        };
        const aCaminho = s => (s.fontes || []).some(f => f.estado === 'em_emissao');
        const passo = async (tentativa, lenta = false) => {
            if (!box.isConnected) { parar(); return; }
            try {
                const r = await fetch('/app/assistente/consulta/pedido/' + encodeURIComponent(pedido), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const s = await r.json();
                if (r.ok) {
                    absorver(s);
                    if (s.lote_id && !s.em_andamento) {
                        parar(); // relogio parado: a duracao do lote e fixa daqui em diante
                        if (aCaminho(s)) proximo(lenta ? tentativa : 0, true);
                        return;
                    }
                }
            } catch (e) { /* rede caiu: tenta de novo no proximo passo */ }
            proximo(tentativa, lenta);
        };
        if (inicial) absorver(inicial);
        else { est.s = esqueleto; pintarTempo(box, est); }
        if (!vigiarAgora) return;
        if (inicial && !inicial.em_andamento && aCaminho(inicial)) { proximo(0, true); return; }
        ponteiro = setInterval(tick, 1000); vigias.add(ponteiro);
        // Recem-confirmado: a primeira busca e imediata. Conversa reaberta ja trouxe a situacao: espera o passo.
        if (inicial) proximo(0); else passo(0);
    }
    function lotePintado(box, s, vigiarAgora) {
        // A linha do tempo SUBSTITUI a lista estatica do pedido (as fontes apareciam duas vezes); a lista do
        // que ficou de fora (`--off`, com o motivo) continua, porque ela nao entra na linha do tempo.
        box.querySelectorAll('.assistente__fonte--fixa:not(.assistente__fonte--off)').forEach(n => n.remove());
        acompanharLote(box, s.pedido, Array.isArray(s.fontes) ? s : null, vigiarAgora, s.esqueleto || null);
        link(box, s.url, 'Ver resultado completo');
    }
    // Pacote do roteiro (kit ou relatorio): painel proprio, com chamada, nome, o que cobre, preco e botao.
    function oferta(olho, nome, texto, precosBrutos, url, cta) {
        const caixa = el('aside', null, 'assistente__oferta assistente__oferta--solta');
        const corpo = el('div', null, 'assistente__oferta-corpo');
        corpo.append(el('span', olho, 'assistente__oferta-olho'), el('strong', nome, 'assistente__oferta-nome'));
        if (texto) corpo.append(el('p', texto, 'assistente__oferta-texto'));
        const precos = (precosBrutos || []).filter(x => typeof x.preco === 'number' && x.preco > 0);
        if (precos.length) {
            const faixa = el('div', null, 'assistente__oferta-precos');
            precos.forEach(x => {
                const p = el('span', null, 'assistente__oferta-preco');
                p.append(el('span', x.nome), el('strong', brl(x.preco)));
                faixa.append(p);
            });
            corpo.append(faixa);
        }
        const pe = el('div', null, 'assistente__oferta-pe');
        link(pe, url, cta, 'assistente__oferta-cta');
        if (precos.length) pe.append(el('span', 'Preço de tabela; o da sua conta aparece antes de confirmar.', 'assistente__oferta-nota'));
        caixa.append(corpo, pe);
        return caixa;
    }
    // Busca do CPF pelo nome (conversa 49, 26/11/2026). Pronta: preço, finalidade (LGPD) e Confirmar; o clique
    // busca e o resultado entra na conversa como fala da Clara, igual ao que o histórico guarda. Concluída: o CPF
    // e "Seguir com este CPF", que manda o próximo pedido pelo mesmo caminho do botão de enviar.
    function cartaoDescoberta(box, data, anterior) {
        box.classList.add('assistente__resultado--fontes', 'assistente__resultado--descoberta');
        const achados = data.candidatos || [];
        // Conferencia (conversa 51): o CPF veio inteiro e a busca diz se ele e desta pessoa.
        const conferir = !!data.cpf_informado;
        const titulos = { pronta: conferir ? 'Conferir o CPF pelo nome' : 'Descobrir o CPF',
            concluida: conferir ? (data.confere ? 'CPF confere' : 'CPF não confere') : (achados.length === 1 ? 'CPF encontrado' : 'Busca do CPF concluída'),
            falta_nome: 'Falta o nome completo', indisponivel: 'Busca do CPF indisponível' };
        const head = el('header', null, 'assistente__rhead');
        head.append(el('strong', titulos[data.estado] || 'Descobrir o CPF'));
        const cpfDito = data.cpf_informado || data.mascara;
        const sub = [data.nome, cpfDito ? 'CPF ' + cpfDito : null].filter(Boolean).join(' · ');
        if (sub) head.append(el('span', sub, 'assistente__rsub'));
        box.append(head);
        if (data.estado === 'concluida') {
            achados.forEach(c => {
                const linha = el('div', null, 'assistente__fonte assistente__fonte--fixa'); const corpo = el('div', null, 'assistente__fonte-corpo');
                const topo = el('div', null, 'assistente__fonte-topo'); topo.append(el('span', c.documento_formatado, 'assistente__fonte-nome'));
                corpo.append(topo, el('p', [c.nome, c.nascimento ? 'nascimento ' + c.nascimento : null].filter(Boolean).join(' · '), 'assistente__fonte-exige'));
                const seguir = el('button', 'Seguir com este CPF'); seguir.type = 'button'; seguir.className = 'assistente__cesta-cta'; seguir.dataset.seguirCpf = '';
                seguir.addEventListener('click', () => {
                    if (busy) return;
                    input.value = `Quero consultar a pessoa do CPF ${c.documento_formatado} (${c.nome || data.nome}).`;
                    ajustarAltura(); form.requestSubmit();
                });
                corpo.append(seguir); linha.append(corpo); box.append(linha);
            });
            if (!achados.length) box.append(el('p', data.texto || 'Nenhum CPF encontrado para este nome.', 'assistente__nota'));
            box.append(el('p', data.na_cota ? 'Busca incluída na cota do plano' : `Cobrado: ${brl(data.cobrado)}`, 'assistente__nota'));
            if (data.cota && !anterior) {
                box.append(el('p', data.cota.rotulo, 'assistente__nota'));
                window.atualizarSaldoCota?.(data.cota);
            }
            return;
        }
        if (data.estado === 'falta_nome') {
            const nome = campo(box, 'Nome civil completo');
            nome.autocomplete = 'off';
            nome.maxLength = 200;
            const continuar = el('button', 'Preparar busca do CPF', 'assistente__cesta-cta');
            continuar.type = 'button';
            continuar.disabled = true;
            nome.addEventListener('input', () => { continuar.disabled = nome.value.trim().split(/\s+/).length < 2; });
            continuar.addEventListener('click', () => {
                if (busy) return;
                input.value = 'Localizar CPF pelo nome: ' + nome.value.trim() + (cpfDito ? '\nCPF informado: ' + cpfDito : '');
                ajustarAltura(); form.requestSubmit();
            });
            box.append(continuar);
            return;
        }
        if (data.estado !== 'pronta') { nota(box, data.erro || data.observacao); return; }
        // Reaberto (recarga, gaveta): o histórico não guarda o token. Se a busca saiu, o resultado está logo abaixo.
        if (anterior || !data.confirmacao) {
            box.append(el('p', 'Busca preparada nesta conversa. Se foi confirmada, o resultado está logo abaixo; se não, peça de novo.', 'assistente__nota'));
            return;
        }
        box.append(el('p', data.cota?.rotulo || `Preço desta conta: ${brl(data.preco)}`, 'assistente__cesta-preco'));
        const finalidade = campo(box, 'Motivo da consulta', 'textarea'); finalidade.rows = 2;
        finalidade.dataset.finalidadeMin = String(data.finalidade_min || 10); // contador e atalhos globais do motivo
        finalidade.placeholder = 'Escreva ou use um atalho abaixo';
        const rodape = el('footer', null, 'assistente__cesta');
        const rotuloBotao = (data.na_cota ? 'Usar cota e ' : 'Confirmar e ') + (conferir ? 'conferir o CPF' : 'buscar o CPF');
        const botao = el('button', rotuloBotao); botao.type = 'button'; botao.className = 'assistente__cesta-cta';
        botao.dataset.confirmarDescoberta = ''; botao.disabled = true;
        const aviso = el('p', '', 'assistente__nota'); aviso.setAttribute('role', 'alert');
        rodape.append(botao); box.append(rodape, aviso);
        nota(box, data.observacao);
        const pronto = () => finalidade.value.trim().length >= (data.finalidade_min || 10);
        finalidade.addEventListener('input', () => { botao.disabled = !pronto(); });
        botao.addEventListener('click', async () => {
            if (!pronto()) return;
            botao.disabled = true; botao.textContent = conferir ? 'Conferindo o CPF…' : 'Buscando o CPF…'; aviso.textContent = '';
            try {
                const r = await post('descoberta/confirmar', { confirmacao: data.confirmacao, finalidade: finalidade.value.trim(), conversa_id: conversaId });
                finalidade.closest('label').remove(); rodape.remove();
                box.append(el('p', 'Busca confirmada. O resultado está logo abaixo.', 'assistente__nota'));
                turn('Clara', r.texto || '', false); result(r);
                log.scrollTop = log.scrollHeight;
            } catch (e) {
                // Recusa (finalidade, teto, origem) não queima o pedido: o mesmo botão volta a valer até expirar.
                aviso.textContent = e.message; botao.textContent = rotuloBotao; botao.disabled = !pronto();
            }
        });
    }
    function cartaoCesta(box, data, anterior) {
        box.classList.add('assistente__resultado--fontes', 'assistente__resultado--cesta');
        const head = el('header', null, 'assistente__rhead');
        const titulos = { pronta: 'Consulta pronta para confirmar', falta_alvo: 'Quem será consultado?', falta_dado: 'Falta informação para consultar', nada_aplicavel: 'Nada a consultar neste alvo' };
        head.append(el('strong', titulos[data.estado] || 'Consulta'));
        const a = data.alvo;
        if (a) head.append(el('span', [a.nome || 'Sem nome no cadastro', a.documento, a.novo ? 'cadastro novo' : (a.tipo === 'cliente' ? 'Cliente' : 'Participante')].filter(Boolean).join(' · '), 'assistente__rsub'));
        box.append(head);
        // Sem alvo, o campo vem ANTES da lista: com doze fontes escolhidas ele ficava uma tela abaixo
        // da pergunta que o titulo faz. `section` (e nao `div`) para a primeira linha de fonte seguir
        // sendo a primeira `div` do cartao, que e como o CSS tira a borda dela.
        const pedeAlvo = data.estado === 'falta_alvo' && data.para_tela && data.para_tela.reenvio && !anterior;
        const entrada = el('section', null, 'assistente__cesta-entrada');
        if (pedeAlvo) {
            const n = (data.fontes || []).length;
            head.append(el('span', `Informe o documento para preparar ${n === 1 ? 'a consulta' : 'as ' + n + ' consultas'}. Nada é cobrado nesta etapa.`, 'assistente__rsub'));
            box.append(entrada);
            if (n) box.append(el('p', n === 1 ? 'Consulta escolhida' : `${n} consultas escolhidas`, 'assistente__cesta-lista'));
        }
        (data.fontes || []).forEach(f => {
            const linha = el('div', null, 'assistente__fonte assistente__fonte--fixa'); const corpo = el('div', null, 'assistente__fonte-corpo');
            const topo = el('div', null, 'assistente__fonte-topo'); topo.append(el('span', f.nome || f.chave, 'assistente__fonte-nome'));
            if (f.sensivel) topo.append(el('span', 'Exige finalidade (LGPD)', 'assistente__selo'));
            corpo.append(topo); linha.append(iconeFonte(f.chave, f.nome), corpo); box.append(linha);
        });
        (data.fora || []).forEach(f => {
            const linha = el('div', null, 'assistente__fonte assistente__fonte--off assistente__fonte--fixa'); const corpo = el('div', null, 'assistente__fonte-corpo');
            corpo.append(el('span', f.fonte, 'assistente__fonte-nome'), el('p', 'Não entra: ' + f.motivo, 'assistente__fonte-exige'));
            linha.append(iconeFonte('', f.fonte), corpo); box.append(linha);
        });
        if ((data.dados || []).length) box.append(el('p', data.dados.map(d => `${d.rotulo}: ${d.valor}`).join(' · '), 'assistente__nota'));
        const reenvio = data.para_tela && data.para_tela.reenvio;
        // Refaz o preparo com o que a pessoa digitou no proprio cartao; o cartao novo substitui este.
        const refazer = async (botao, extra) => {
            botao.disabled = true;
            try {
                const novo = await post('consulta/preparar', Object.assign({ conversa_id: conversaId }, reenvio, extra));
                // `result` pinta no fim do log; o cartao novo volta para o lugar do antigo.
                result(novo); box.replaceWith(log.lastElementChild);
            } catch (e) { aviso.textContent = e.message; botao.disabled = false; }
        };
        const aviso = el('p', '', 'assistente__nota'); aviso.setAttribute('role', 'alert');
        if (pedeAlvo) {
            campoDocumento(entrada, (documento, botao) => refazer(botao, { alvo_tipo: 'documento', alvo_id: 0, documento }));
            aviso.className = 'assistente__doc-dica assistente__doc-erro'; entrada.append(aviso);
        } else if (data.estado === 'falta_dado' && reenvio && !anterior) {
            const entradas = (data.faltando || []).map(f => { const i = campo(box, f.rotulo); i.autocomplete = 'off'; i.dataset.campo = f.campo; return i; });
            const botao = el('button', 'Continuar'); botao.type = 'button'; botao.className = 'assistente__cesta-cta';
            botao.addEventListener('click', () => {
                const dados = Object.assign({}, reenvio.dados || {});
                entradas.forEach(i => { if (i.value.trim()) dados[i.dataset.campo] = i.value.trim(); });
                refazer(botao, { dados });
            });
            const pe = el('footer', null, 'assistente__cesta'); pe.append(botao);
            if ((data.fontes || []).length) {
                const so = el('button', data.fontes.length === 1 ? 'Consultar só a que já está pronta' : `Consultar só as ${data.fontes.length} já prontas`); so.type = 'button'; so.className = 'assistente__cesta-todas';
                so.addEventListener('click', () => refazer(so, { fontes: data.fontes.map(f => f.chave) }));
                pe.append(so);
            }
            box.append(pe, aviso);
        } else if (data.estado === 'pronta') {
            if (data.bloqueio) { box.append(el('p', data.bloqueio, 'assistente__nota')); link(box, data.url_tela, 'Abrir na tela de Consultas'); }
            else if (anterior || !data.confirmacao) {
                // Cartao REPINTADO (recarga, gaveta, voltar do navegador): o historico nao guarda o token. O pedido
                // diz se virou lote; se ainda vale e e DESTA conversa, o servidor devolve o token e o botao volta
                // (antes ficava "nao foi confirmado" sem botao nenhum, 20/11/2026). Expirado: o caminho da tela.
                const linha = el('p', 'Conferindo este pedido…', 'assistente__nota'); box.append(linha);
                fetch('/app/assistente/consulta/pedido/' + encodeURIComponent(data.pedido || ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                    .then(r => r.json()).then(s => {
                        linha.remove();
                        if (s && s.lote_id) lotePintado(box, Object.assign({ pedido: data.pedido }, s), s.em_andamento || (s.fontes || []).some(f => f.estado === 'em_emissao'));
                        else if (s && typeof s.confirmacao === 'string' && s.confirmacao.length === 48 && conversaId && Number(s.conversa_id) === Number(conversaId)) {
                            cestaPronta(box, Object.assign({}, data, { confirmacao: s.confirmacao }), aviso);
                        } else {
                            box.append(el('p', 'Este pedido expirou sem confirmação. Peça de novo aqui ou abra na tela de Consultas.', 'assistente__nota'));
                            link(box, data.url_tela, 'Abrir na tela de Consultas', 'assistente__cesta-tela');
                        }
                    }).catch(() => { linha.textContent = 'Não foi possível conferir este pedido agora.'; });
            } else cestaPronta(box, data, aviso);
        }
        if (data.estado !== 'pronta') nota(box, data.observacao);
    }
    // Pedido pronto e vivo: preco desta conta (o mesmo da tela), o que so a pessoa pode declarar e o botao.
    function cestaPronta(box, data, aviso) {
        const preco = el('p', 'Calculando o preço desta conta…', 'assistente__cesta-preco'); box.append(preco);
        let nome = null, guardar = null, finalidade = null, aceite = null, cotado = false, saldoOk = true;
        if (data.alvo.novo) {
            nome = campo(box, data.alvo.tipo_pessoa === 'PF' ? 'Nome completo do alvo' : 'Razão social do alvo'); nome.value = data.alvo.nome || ''; nome.autocomplete = 'off';
            guardar = campo(box, 'Guardar este cadastro como', 'select');
            [['propria', 'Participante da minha empresa'], ['novo_cliente', 'Cliente']].forEach(([v, t]) => { const o = el('option', t); o.value = v; guardar.append(o); });
        }
        if (data.exige_finalidade) {
            finalidade = campo(box, 'Motivo da consulta', 'textarea'); finalidade.rows = 2;
            finalidade.dataset.finalidadeMin = String(data.finalidade_min || 10); // contador e atalhos globais do motivo
            finalidade.placeholder = 'Escreva ou use um atalho abaixo';
        }
        if (data.faixa >= 3) {
            const rotulo = el('label', null, 'assistente__confirmacao'); aceite = el('input'); aceite.type = 'checkbox';
            rotulo.append(aceite, document.createTextNode('Autorizo este ato de cartório e o débito do valor acima, que inclui emolumento.')); box.append(rotulo);
        }
        const rodape = el('footer', null, 'assistente__cesta');
        const botao = el('button', 'Confirmar e consultar'); botao.type = 'button'; botao.className = 'assistente__cesta-cta'; botao.dataset.confirmarConsulta = ''; botao.disabled = true;
        const naTela = el('a', 'Abrir na tela de Consultas', 'assistente__cesta-tela'); naTela.dataset.link = '';
        if (typeof data.url_tela === 'string' && /^\/app\/consultas\?[a-z0-9=&_,:-]+$/i.test(data.url_tela)) naTela.href = data.url_tela; else naTela.hidden = true;
        rodape.append(botao, naTela); box.append(rodape, aviso);
        const pronto = () => cotado && saldoOk && (!nome || nome.value.trim().length >= 2)
            && (!finalidade || finalidade.value.trim().length >= (data.finalidade_min || 10)) && (!aceite || aceite.checked);
        const pintar = () => { botao.disabled = !pronto(); };
        [nome, finalidade, aceite].forEach(c => c && c.addEventListener(c.type === 'checkbox' ? 'change' : 'input', pintar));
        let totalConfirmado = null;
        const cotar = () => post('consulta/cotar', { confirmacao: data.confirmacao, conversa_id: conversaId }).then(c => {
            cotado = true; saldoOk = !!c.saldo_suficiente;
            totalConfirmado = c.preco_estimado ? null : c.custo_total_reais;
            const partes = [`${c.preco_estimado ? 'A partir de' : 'Total'}: ${brl(c.custo_total_reais)}`];
            const cotas = Object.entries(c.franquia_por_eixo || {}).map(([eixo, n]) => window.unidadesCotaTexto(eixo, n));
            if (cotas.length) partes.push(cotas.join(' · ') + ' na cota do plano');
            else if (c.na_cota) partes.push(`${plural(c.na_cota, 'consulta', 'consultas')} na cota do plano`);
            partes.push(`saldo ${brl(c.saldo_disponivel_reais)}`);
            preco.textContent = partes.join(' · ');
            (c.fontes || []).filter(f => !f.roda && f.detalhe).forEach(f => box.insertBefore(el('p', f.detalhe, 'assistente__nota'), rodape));
            if (!saldoOk) aviso.textContent = 'Saldo insuficiente para este pedido. Recarregue e peça de novo.';
            pintar();
        }).catch(e => { preco.textContent = e.message; });
        cotar();
        botao.addEventListener('click', async () => {
            if (!pronto()) return;
            botao.disabled = true; botao.textContent = 'Iniciando…'; aviso.textContent = '';
            try {
                const r = await post('consulta/confirmar', { confirmacao: data.confirmacao, confirmado: true, conversa_id: conversaId,
                    total_confirmado: totalConfirmado,
                    nome: nome ? nome.value.trim() : null, associacao: guardar ? guardar.value : null,
                    finalidade: finalidade ? finalidade.value.trim() : null, aceite_cartorio: aceite ? aceite.checked : false });
                document.dispatchEvent(new Event('consultas:iniciadas'));
                [nome, guardar, finalidade].forEach(c => c && c.closest('label').remove());
                if (aceite) aceite.closest('label').remove();
                rodape.remove();
                preco.textContent = `Cobrado: ${brl(r.valor_cobrado_reais)}` + (r.novo_saldo_reais != null ? ` · saldo ${brl(r.novo_saldo_reais)}` : '');
                // Esqueleto na hora do clique: as fontes ja aparecem "na fila", antes da 1a resposta do job.
                lotePintado(box, { lote_id: r.lote_id, url: r.url, pedido: r.pedido, status: 'processando',
                    esqueleto: { lote_id: r.lote_id, em_andamento: true, fontes: (data.fontes || []).map(f => ({ chave: f.chave, nome: f.nome || f.chave, estado: 'espera' })) } }, true);
            } catch (e) {
                // Recusa nao queima o pedido: saldo, finalidade ou nome se corrigem e o mesmo botao volta a valer.
                aviso.textContent = e.message; botao.textContent = 'Confirmar e consultar';
                cotado = false;
                pintar();
                cotar();
            }
        });
    }
    // Escolha de roteiro por CLIQUE (12/11/2026): cada pauta é um botão que vira o pedido da conversa —
    // o mesmo texto que a pessoa digitaria — e a IA segue para a próxima resposta. Digitar continua
    // valendo. O modelo não lê resultado de ferramenta de turno anterior, então a frase carrega o nome
    // do roteiro e o tipo de alvo: é com eles que ele chama `roteiro_consulta` de novo.
    function opcoesRoteiro(box, pautas, tipoPessoa) {
        const grade = el('div', null, 'assistente__opcoes');
        grade.setAttribute('role', 'group');
        grade.setAttribute('aria-label', 'Roteiros de consulta');
        const alvo = tipoPessoa === 'PF' ? 'uma pessoa física' : (tipoPessoa === 'PJ' ? 'uma empresa' : null);
        pautas.forEach(p => {
            const rotulo = p.rotulo || p.chave;
            const b = el('button', null, 'assistente__opcao');
            b.type = 'button';
            const icone = el('span', null, 'assistente__opcao-icone');
            icone.innerHTML = svgPauta(ICONES_PAUTA[p.chave] || ICONE_PAUTA_PADRAO);
            const corpo = el('span', null, 'assistente__opcao-corpo');
            corpo.append(el('strong', rotulo, 'assistente__opcao-nome'));
            // Descrição corta em 2 linhas para todos os botões terem a MESMA altura; o texto inteiro fica no title.
            if (p.texto) { corpo.append(el('span', p.texto, 'assistente__opcao-texto')); b.title = p.texto; }
            const seta = el('span', null, 'assistente__opcao-seta');
            seta.innerHTML = SVG_SETA;
            b.append(icone, corpo, seta);
            b.addEventListener('click', () => {
                if (busy || grade.classList.contains('assistente__opcoes--decidido')) return;
                // Depois da escolha o cartão encolhe para ela: 8 botões parados no histórico pesam a conversa.
                grade.classList.add('assistente__opcoes--decidido');
                b.classList.add('assistente__opcao--escolhida');
                b.setAttribute('aria-pressed', 'true');
                seta.innerHTML = SVG_CHECK;
                grade.querySelectorAll('button').forEach(x => { if (x !== b) x.disabled = true; });
                if (pautas.length > 1) outros.hidden = false;
                input.value = `Quero seguir o roteiro "${rotulo}"${alvo ? ` para ${alvo}` : ''}.`;
                form.requestSubmit();
            });
            grade.append(b);
        });
        const dica = el('p', 'Não achou o seu caso? Descreva com suas palavras na caixa abaixo.', 'assistente__opcoes-dica');
        const outros = el('button', `Ver os outros ${pautas.length - 1} roteiros`, 'assistente__opcoes-outros');
        outros.type = 'button'; outros.hidden = true; outros.setAttribute('aria-expanded', 'false');
        outros.addEventListener('click', () => {
            const todos = grade.classList.toggle('assistente__opcoes--todos');
            outros.setAttribute('aria-expanded', todos ? 'true' : 'false');
            outros.textContent = todos ? 'Mostrar só o escolhido' : `Ver os outros ${pautas.length - 1} roteiros`;
        });
        box.append(grade, dica, outros);
    }
    // Cartao ao vivo entra como o texto: acende subindo e as linhas descem em cascata (pedido de
    // 12/11/2026 — catalogo, roteiro e demais paineis so "surgiam"). Varios cartoes no mesmo turno
    // entram em fila. A classe sai por RELOGIO depois do fim: linha que reaparece depois (display:none
    // -> visivel) nao reprisa a entrada, e a cesta sticky nao fica sob transform.
    let proximoSurge = 0;
    function surgir(no) {
        if (!no || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
        const agora = performance.now(); proximoSurge = Math.max(agora, proximoSurge);
        const atraso = Math.round(proximoSurge - agora);
        const filhos = Array.from(no.children); const PASSO = 45, TETO = 10;
        filhos.forEach((f, i) => f.style.setProperty('--surge-cascata', Math.min(i, TETO) * PASSO + 'ms'));
        no.style.setProperty('--surge-atraso', atraso + 'ms');
        no.classList.add('assistente__surge');
        proximoSurge += 160 + Math.min(filhos.length, TETO) * 25;
        setTimeout(() => no.classList.remove('assistente__surge'), atraso + Math.min(filhos.length, TETO) * PASSO + 600);
    }
    function cartaoCalculadora(box, data) {
        box.classList.add('assistente__calculadora');
        if (data.opcoes) {
            box.append(el('strong', 'Qual cálculo você quer fazer?'));
            Object.entries(data.opcoes).forEach(([tipo, nome]) => {
                const b = el('button', nome); b.type = 'button';
                b.addEventListener('click', async () => {
                    b.disabled = true;
                    try { result(await post('calculos/preparar', { conversa_id: conversaId, calculadora: tipo })); }
                    catch (e) { status.textContent = e.message; }
                    finally { b.disabled = false; }
                }); box.append(b);
            });
            return;
        }
        box.dataset.calculadora = data.calculadora;
        const header = el('header', null, 'assistente__calc-topo');
        header.append(el('strong', data.titulo));
        const ampliar = el('button', 'Ampliar cálculo'); ampliar.type = 'button';
        const fechar = el('button', 'Voltar à conversa'); fechar.type = 'button'; fechar.hidden = true;
        header.append(ampliar, fechar); box.append(header);
        const frame = document.createElement('iframe'); frame.title = data.titulo;
        // URL vem do contrato local; conteúdo e formulários continuam no mesmo domínio autenticado.
        const url = new URL(data.url, location.origin);
        if (url.origin !== location.origin || !url.pathname.startsWith('/app/assistente/calculos/')) return;
        frame.src = url.pathname + '?v=' + Number(data.revisao || 0);
        frame.dataset.calcFrame = ''; box.append(frame);
        let inertes = [];
        const toggle = aberto => {
            if (aberto && !box.classList.contains('assistente__calculadora--ampliada')) {
                for (let caminho = box; caminho && caminho !== document.body; caminho = caminho.parentElement) {
                    [...(caminho.parentElement?.children || [])].filter(e => e !== caminho && !e.inert).forEach(e => { e.inert = true; inertes.push(e); });
                }
            } else if (!aberto) {
                inertes.forEach(e => { e.inert = false; }); inertes = [];
            }
            box.classList.toggle('assistente__calculadora--ampliada', aberto);
            ampliar.hidden = aberto; fechar.hidden = !aberto;
            if (aberto) { box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', data.titulo); fechar.focus(); }
            else { box.removeAttribute('role'); box.removeAttribute('aria-modal'); ampliar.focus(); }
        };
        ampliar.addEventListener('click', () => toggle(true));
        fechar.addEventListener('click', () => toggle(false));
        frame.addEventListener('load', () => {
            try {
                frame.contentDocument.addEventListener('keydown', e => {
                    if (e.key === 'Escape' && box.classList.contains('assistente__calculadora--ampliada')) toggle(false);
                    if (e.key === 'Tab' && box.classList.contains('assistente__calculadora--ampliada')) {
                        const campos = [...frame.contentDocument.querySelectorAll('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),a[href]')].filter(n => n.getClientRects().length && n.tabIndex >= 0);
                        const limite = e.shiftKey ? campos[0] : campos[campos.length - 1];
                        if (e.target === limite) { e.preventDefault(); fechar.focus(); }
                    }
                });
            } catch (_) { /* Sessão expirada: o navegador continua mostrando o destino autenticado. */ }
        });
        box.addEventListener('keydown', e => { if (e.key === 'Escape') toggle(false); });
    }
    function result(data, anterior = false, destino = null) {
        const perto = noFim();
        const inline = destino !== null;
        // Bloco que nasce como mensagem PROPRIA, logo depois do cartao (hoje: a oferta do relatorio).
        let depois = null;
        const box = el('article', null, 'assistente__resultado' + (inline ? ' assistente__resultado--inline' : ''));
        if (data.tipo === 'calculadora') {
            const existente = data.calculadora && [...log.querySelectorAll('[data-calculadora]')].find(e => e.dataset.calculadora === data.calculadora);
            // Uma calculadora por conversa; reabrir histórico também lê o rascunho mais recente.
            if (existente) {
                const frame = existente.querySelector('iframe');
                if (!anterior && frame) frame.src = data.url + '?v=' + Number(data.revisao || 0);
                return;
            }
            cartaoCalculadora(box, data);
        } else if (data.tipo === 'roteiro_consulta' && data.pauta === 'localizar_pessoa'
            && (data.perguntas || []).some(q => q.pergunta === 'achar_cpf' && q.fontes?.some(f => f.chave === 'busca_cpf_por_nome'))) {
            cartaoDescoberta(box, { estado: 'falta_nome' }, anterior);
        } else if (data.tipo === 'descoberta_cpf') {
            cartaoDescoberta(box, data, anterior);
        } else if (data.tipo === 'cesta_consulta' && data.estado === 'falta_alvo'
            && data.fontes?.length === 1 && data.fontes[0].chave === 'busca_cpf_por_nome') {
            cartaoDescoberta(box, { estado: 'falta_nome' }, anterior);
        } else if (data.tipo === 'cesta_consulta') {
            cartaoCesta(box, data, anterior);
        } else if (data.tipo === 'pastas_processos') {
            // Pastas do acervo: a lista de pastas (cada uma abre a tela ja filtrada) ou os processos de uma.
            box.classList.add('assistente__resultado--fontes');
            const head = el('header', null, 'assistente__rhead');
            if (data.pastas) {
                head.append(el('strong', `Pastas de processos · ${data.pastas.length}`));
                head.append(el('span', `${plural(data.processos_no_acervo || 0, 'processo', 'processos')} no acervo · ${data.sem_pasta || 0} sem pasta`, 'assistente__rsub'));
                box.append(head);
                const linhaPasta = (nome, quantos, url) => {
                    const linha = el('div', null, 'assistente__fonte'); const corpo = el('div', null, 'assistente__fonte-corpo');
                    const topo = el('div', null, 'assistente__fonte-topo');
                    topo.append(el('span', nome, 'assistente__fonte-nome'), el('span', plural(quantos, 'processo', 'processos'), 'assistente__fonte-preco'));
                    corpo.append(topo); link(corpo, url, 'Abrir pasta'); linha.append(corpo); box.append(linha);
                };
                data.pastas.forEach(p => linhaPasta(p.nome, p.processos, p.url));
                if (data.sem_pasta) linhaPasta('Sem pasta', data.sem_pasta, data.url_sem_pasta);
                if (!data.pastas.length) box.append(el('p', 'Nenhuma pasta criada ainda. Peça para criar uma e diga quais processos entram.', 'assistente__nota'));
                if (data.pastas_omitidas) box.append(el('p', 'Há mais pastas do que cabem aqui: a tela de Processos lista todas.', 'assistente__nota'));
            } else {
                head.append(el('strong', `Pasta · ${data.pasta}`));
                head.append(el('span', plural(data.processos_na_pasta || 0, 'processo', 'processos'), 'assistente__rsub'));
                box.append(head);
                (data.processos || []).forEach(p => {
                    const linha = el('article', null, 'assistente__mov'); const topo = el('div', null, 'assistente__mov-topo');
                    topo.append(el('span', p.numero, 'assistente__mov-num'));
                    topo.append(el('span', p.monitorado ? 'Monitorado' : 'Sem monitoramento', 'assistente__selo' + (p.monitorado ? ' assistente__selo--on' : '')));
                    linha.append(topo);
                    linha.append(el('p', [tituloCaso(p.classe) || 'Classe não informada', p.tribunal].filter(Boolean).join(' · '), 'assistente__mov-meta'));
                    link(linha, p.url, 'Abrir processo'); box.append(linha);
                });
                if ((data.processos_na_pasta || 0) > (data.processos || []).length) box.append(el('p', `Mostrando ${data.processos.length} de ${data.processos_na_pasta}.`, 'assistente__nota'));
                link(box, data.url, 'Abrir a pasta na tela de Processos');
            }
            nota(box, data.observacao);
        } else if (data.tipo === 'organizacao_pastas') {
            // Proposta de organizacao: nada foi gravado. So o clique aplica, e o token vale uma vez.
            box.classList.add('assistente__resultado--fontes');
            const head = el('header', null, 'assistente__rhead');
            head.append(el('strong', 'Mudança nas pastas'), el('span', data.resumo, 'assistente__rsub'));
            box.append(head);
            (data.processos || []).forEach(p => box.append(el('p', [p.numero, tituloCaso(p.classe)].filter(Boolean).join(' · '), 'assistente__mov-meta')));
            if ((data.processos_total || 0) > (data.processos || []).length) box.append(el('p', `e mais ${data.processos_total - data.processos.length}.`, 'assistente__nota'));
            if ((data.nao_encontrados || []).length) box.append(el('p', 'Não são processos desta conta e ficam de fora: ' + data.nao_encontrados.join(', '), 'assistente__nota'));
            if (anterior || !data.confirmacao) { box.append(el('p', 'Proposta de conversa reaberta: peça de novo para aplicar.', 'assistente__nota')); }
            else {
                const pe = el('footer', null, 'assistente__cesta');
                const botao = el('button', data.irreversivel ? 'Confirmar e excluir pasta' : 'Confirmar'); botao.type = 'button'; botao.className = 'assistente__cesta-cta'; botao.dataset.confirmarPastas = '';
                const aviso = el('p', '', 'assistente__nota'); aviso.setAttribute('role', 'status');
                botao.addEventListener('click', async () => {
                    botao.disabled = true;
                    try { const r = await post('pastas/confirmar', { confirmacao: data.confirmacao, confirmado: true, conversa_id: conversaId }); pe.remove(); aviso.textContent = r.mensagem; link(box, r.url, 'Abrir na tela de Processos'); }
                    catch (e) { aviso.textContent = e.message; botao.textContent = 'Proposta encerrada'; }
                });
                pe.append(botao); box.append(pe, aviso);
                nota(box, data.observacao);
            }
        } else if (data.tipo === 'calculo_custo') {
            box.append(el('strong', data.dados.titulo));
            box.append(el('p', `Custo total: ${money(data.memoria.total_cents)} · Custo líquido: ${money(data.memoria.custo_liquido_cents)} · ${data.memoria.duracao_meses} meses`));
            const details = el('details'); details.open = true; details.append(el('summary', 'Conferir premissas e memória'));
            details.append(el('p', `${data.memoria.dias_uteis_mes} dias úteis/mês; ${data.memoria.semanas_mes} semanas/mês.`));
            data.memoria.linhas.forEach(l => details.append(el('pre', `${l.descricao} · ${l.categoria_label} · ${l.tipo_label}\n${l.detalhe}\nInício: mês ${l.mes_inicio} · Duração aplicada: ${l.meses_efetivos} ${l.meses_efetivos === 1 ? 'mês' : 'meses'} · Alocação: ${l.alocacao_pct}%\nTotal da linha: ${money(l.total_cents)} · ${l.reembolsavel ? 'Reembolsável' : 'Não reembolsável'}`)));
            data.memoria.avisos.forEach(a => details.append(el('p', a))); box.append(details);
            if (anterior) { box.append(el('p', 'Prévia de conversa reaberta: peça uma nova prévia para salvar.')); log.append(box); if (perto) log.scrollTop = log.scrollHeight; return; }
            box.append(el('p', 'Prévia não salva. A confirmação expira em 10 minutos. Salvar não cobra saldo.'));
            const label = el('label', null, 'assistente__confirmacao'); const check = el('input'); check.type = 'checkbox';
            label.append(check, document.createTextNode('Conferi as premissas e autorizo salvar este cálculo na minha conta.')); box.append(label);
            const button = el('button', 'Confirmar e salvar cálculo'); button.type = 'button'; button.dataset.confirmar = ''; button.disabled = true;
            check.addEventListener('change', () => { button.disabled = !check.checked; });
            button.addEventListener('click', async () => {
                button.disabled = true; check.disabled = true;
                try { const saved = await post('confirmar', { confirmacao: data.confirmacao, confirmado: true, conversa_id: conversaId }); box.append(el('p', saved.mensagem)); link(box, saved.url, 'Abrir cálculo salvo'); button.remove(); }
                catch (e) { box.append(el('p', e.message + ' Peça uma nova prévia para tentar salvar novamente.')); button.textContent = 'Confirmação encerrada'; }
            }); box.append(button);
        } else if (data.tipo === 'processos_movimentados') {
            // O texto do modelo já diz a conclusão em prosa; o cartão não a repete — ele é a tabela.
            box.classList.add('assistente__resultado--mov');
            const j = data.janela || {};
            const head = el('header', null, 'assistente__rhead');
            head.append(el('strong', `Movimentações · ${janelaRotulo(j.de, j.ate)}`));
            head.append(el('span', data.processos_movimentados
                ? `${plural(data.processos_movimentados, 'processo', 'processos')} · ${plural(data.movimentacoes, 'movimentação', 'movimentações')}`
                : 'Nenhum processo se movimentou nesta janela.', 'assistente__rsub'));
            box.append(head);
            const textos = {}; (data.para_tela || []).forEach(t => { textos[t.url] = t.texto; });
            (data.processos || []).forEach(p => {
                const linha = el('article', null, 'assistente__mov');
                const topo = el('div', null, 'assistente__mov-topo');
                topo.append(el('span', p.numero, 'assistente__mov-num'));
                topo.append(el('span', p.monitorado ? 'Monitorado' : 'Sem monitoramento', 'assistente__selo' + (p.monitorado ? ' assistente__selo--on' : '')));
                linha.append(topo);
                const meta = [tituloCaso(p.classe) || 'Classe não informada', p.tribunal].filter(Boolean).join(' · ');
                linha.append(el('p', meta, 'assistente__mov-meta'));
                linha.append(el('p', `${plural(p.movimentacoes, 'movimentação', 'movimentações')} · última em ${dia(p.ultima_movimentacao_em)}`, 'assistente__mov-contagem'));
                if (textos[p.url]) linha.append(el('blockquote', textos[p.url], 'assistente__mov-texto'));
                link(linha, p.url, 'Abrir processo');
                box.append(linha);
            });
            if (data.limitado) box.append(el('p', `Mostrando os ${data.limite} de movimentação mais recente, dos ${data.processos_movimentados} com andamento na janela.`, 'assistente__nota'));
            nota(box, data.observacao);
        } else if (data.tipo === 'roteiro_consulta' && data.erro) {
            // Pauta inexistente para o tipo de alvo: o resultado e {erro, pautas_validas} e nao tem
            // lista nenhuma, entao caia no else final e pintava um cartao vazio.
            box.classList.add('assistente__resultado--fontes');
            const head = el('header', null, 'assistente__rhead');
            head.append(el('strong', 'Roteiros disponíveis para este alvo'));
            head.append(el('span', data.erro, 'assistente__rsub'));
            box.append(head);
            opcoesRoteiro(box, data.pautas_sugeridas || (data.pautas_validas || []).map(c => ({ chave: c, rotulo: c })), data.tipo_pessoa);
            nota(box, data.observacao);
        } else if (data.tipo === 'roteiro_consulta' && (data.pautas || data.pauta)) {
            // Roteiro por intencao: reaproveita o cabecalho e as linhas do cartao de fontes (mesmas classes,
            // sem CSS novo). Quatro blocos DISTINTOS, porque "nao entrega agora", "nao se aplica a este alvo"
            // e "depende do estado" sao tres verdades diferentes e nao podem virar um "nao temos" so.
            box.classList.add('assistente__resultado--fontes');
            const head = el('header', null, 'assistente__rhead');
            if (data.pautas) {
                head.append(el('strong', 'Qual destes casos é o seu?'));
                head.append(el('span', `Roteiros de consulta${data.tipo_pessoa ? ` para ${data.tipo_pessoa === 'PF' ? 'pessoa física' : 'pessoa jurídica'}` : ''}`, 'assistente__rsub'));
                box.append(head);
                opcoesRoteiro(box, data.pautas, data.tipo_pessoa);
            } else {
                const lista = (titulo, itens, mensagem, apagada) => {
                    if (!itens || !itens.length) return;
                    box.append(el('p', `${titulo} · ${itens.length}`, 'assistente__rsub'));
                    itens.forEach(q => {
                        const linha = el('div', null, 'assistente__fonte' + (apagada ? ' assistente__fonte--off' : ''));
                        const corpo = el('div', null, 'assistente__fonte-corpo');
                        const topo = el('div', null, 'assistente__fonte-topo');
                        topo.append(el('span', q.rotulo || q.pergunta || q, 'assistente__fonte-nome'));
                        // Conta so o que ENTREGA para este alvo: "16 fontes" com 13 entregando e promessa.
                        if (q.fontes_entregam) topo.append(el('span', plural(q.fontes_entregam, 'fonte entrega', 'fontes entregam'), 'assistente__fonte-preco'));
                        corpo.append(topo);
                        const detalhe = mensagem(q);
                        if (detalhe) corpo.append(el('p', detalhe, 'assistente__fonte-exige'));
                        linha.append(corpo); box.append(linha);
                    });
                };
                head.append(el('strong', `${data.rotulo || 'Roteiro'} · ${data.tipo_pessoa === 'PF' ? 'pessoa física' : 'pessoa jurídica'}`));
                head.append(el('span', `${plural((data.perguntas || []).length, 'pergunta', 'perguntas')}${data.uf ? ` · ${data.uf}` : ''} · as fontes do padrão já vêm marcadas, ajuste e consulte`, 'assistente__rsub'));
                box.append(head);
                // Cada pergunta abre com o que ela responde e traz, logo abaixo, as fontes que a respondem
                // PELO NOME, com preco, caixa e as do padrao ja marcadas. Em 10/11/2026 este cartao saiu so
                // com rotulo e contagem ("5 fontes entregam") e o dono do produto o leu como fraco: o que
                // vende e o nome da fonte, e ele estava escondido atras de um numero, sem botao nenhum.
                const caixas = [];
                const todasFontes = [];
                (data.perguntas || []).forEach(q => {
                    const cab = el('div', null, 'assistente__fonte');
                    const corpo = el('div', null, 'assistente__fonte-corpo');
                    const topo = el('div', null, 'assistente__fonte-topo');
                    topo.append(el('strong', q.rotulo || q.pergunta, 'assistente__fonte-nome'));
                    corpo.append(topo);
                    if (q.texto) corpo.append(el('p', q.texto, 'assistente__fonte-exige'));
                    const fontes = q.fontes || [];
                    const resto = (q.fontes_entregam || 0) - fontes.length - (q.ja_acima || 0);
                    if (!fontes.length && q.ja_acima) corpo.append(el('p', 'Respondida pelas fontes já listadas acima.', 'assistente__fonte-exige'));
                    cab.append(corpo); box.append(cab);
                    fontes.forEach(f => { todasFontes.push(f); box.append(linhaFonte(f, caixas)); });
                    if (resto > 0) box.append(el('p', `Mais ${plural(resto, 'fonte responde', 'fontes respondem')} esta pergunta: estão na tela de Consultas.`, 'assistente__nota'));
                });
                cesta(box, caixas, todasFontes);
                // Segundo caminho: o relatorio varre a intencao num pedido so. O texto vem do servidor e diz o
                // que o relatorio cobre DE FATO — a composicao dele nao e igual a lista acima.
                // OFERTA, nao linha de lista: o relatorio e o segundo produto do roteiro e saia como mais
                // uma linha de fonte com um link solto ("muito fraco", 11/11/2026). Agora e um painel
                // proprio — chamada, nome, o que cobre, preco e botao — e nasce FORA do cartao de fontes,
                // logo abaixo dele: consultas numa bolha, pacotes na seguinte. O KIT da vitrine de Consultas
                // e o terceiro caminho (conversa 51, 27/11/2026: "consulta, kit ou relatorio mais adequado").
                const ofertas = [];
                if (data.kit) ofertas.push(oferta('Prefere o pacote pronto?', data.kit.nome, data.kit.texto,
                    [{nome: plural(data.kit.fontes, 'fonte', 'fontes'), preco: data.kit.preco}], data.kit.url, 'Usar o kit'));
                if (data.relatorio) ofertas.push(oferta('Prefere tudo num pedido só?', data.relatorio.rotulo, data.relatorio.texto,
                    data.relatorio.precos, data.relatorio.url, 'Pedir relatório'));
                if (ofertas.length === 1) depois = ofertas[0];
                else if (ofertas.length) { depois = el('div', null, 'assistente__ofertas'); depois.append(...ofertas); }
                lista('Existem e não entregam agora', data.sem_entrega, q => q.resposta || q.texto, true);
                lista('Não se aplicam a este alvo', data.nao_se_aplica, q => `${q.texto || ''} Serve a outro tipo de alvo, não a este.`.trim(), true);
                // Pergunta pendente de UF vem como chave crua com o token `{uf}`: o rotulo legivel e o proprio texto da chave.
                // Um bloco so, com o seletor que RESOLVE: antes eram N linhas apagadas repetindo "Informe o
                // estado do alvo para ver esta pergunta." e nenhum lugar para informar.
                const pendentes = [...new Set((data.pendente_de_uf || []).map(c => ROTULOS_PENDENTES[c] || 'Pergunta do estado do alvo'))];
                if (pendentes.length) {
                    const bloco = el('div', null, 'assistente__uf');
                    const txt = el('div', null, 'assistente__uf-texto');
                    txt.append(el('strong', `Faltam ${plural(pendentes.length, 'pergunta que depende', 'perguntas que dependem')} do estado`));
                    txt.append(el('span', pendentes.join(' · ')));
                    const sel = el('select'); sel.setAttribute('aria-label', 'Estado do alvo');
                    const vazio = el('option', 'Estado do alvo'); vazio.value = ''; sel.append(vazio);
                    UFS.forEach(u => { const o = el('option', u); o.value = u; sel.append(o); });
                    const ir = el('button', 'Incluir'); ir.type = 'button'; ir.disabled = true;
                    sel.addEventListener('change', () => { ir.disabled = !sel.value; });
                    // Vira um pedido normal da conversa (o mesmo que a pessoa digitaria): o roteiro volta com o estado.
                    ir.addEventListener('click', () => {
                        if (!sel.value || busy) return;
                        input.value = `O alvo é de ${sel.value}. Refaça o roteiro "${data.rotulo || 'de consulta'}" com esse estado.`;
                        form.requestSubmit();
                    });
                    const campos = el('div', null, 'assistente__uf-campos'); campos.append(sel, ir);
                    bloco.append(txt, campos); box.append(bloco);
                }
                if (data.omitidas) box.append(el('p', 'Algumas perguntas não couberam neste cartão.', 'assistente__nota'));
            }
            // Com pauta o cartao tem cesta, e o rodape dela ja diz que o clique nao cobra.
            if (data.pautas) nota(box, data.observacao);
        } else if (data.tipo === 'catalogo_apis' && data.erro) {
            box.append(el('p', data.erro, 'assistente__nota'));
        } else if (data.tipo === 'catalogo_apis' && (data.grupos || data.api)) {
            // Canal API: panorama (grupos → APIs) ou detalhe de uma API. Precos ja vem prontos do servidor
            // (faixas de volume do mes e o desta conta, desde 07/12/2026); aqui so se pinta. Doc publica abre em nova aba: rota fora
            // de /app/ nao pode levar data-link (o SPA faria full reload e jogaria na landing).
            const brl = v => 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',');
            const docLink = (url, rotulo = 'Documentação') => {
                if (typeof url !== 'string' || !/^\/apis(\/[a-z0-9_-]+)?$/i.test(url)) return null;
                const a = el('a', rotulo, 'assistente__api-doc'); a.href = url; a.target = '_blank'; a.rel = 'noopener'; return a;
            };
            const precoDe = a => {
                const p = el('span', null, 'assistente__fonte-preco');
                if (a.cartorio) p.append(el('span', 'emolumento + ', 'assistente__fonte-preco-nota'));
                p.append(el('span', brl(a.preco_avulso)), el('span', ' · '), el('span', `até ${brl(a.preco_atacado)} por volume`, 'assistente__fonte-preco-cota'));
                return p;
            };
            const conta = data.conta || {};
            const fraseConta = {
                liberada: conta.token_ativo ? 'Sua conta está liberada e já tem token ativo.' : 'Sua conta está liberada para a API: falta criar o token.',
                pendente: 'Sua conta ainda não foi liberada para a API. A liberação é manual, pela nossa operação; dá para pedir por aqui.',
                pedido_registrado: `Pedido de liberação registrado${conta.pedido_em ? ' em ' + new Date(conta.pedido_em).toLocaleDateString('pt-BR') : ''}. A operação libera a conta e avisa você.`,
                nao_responsavel: 'A liberação e o token ficam com o responsável pela conta.',
                sem_conta: 'Esta conta não tem um titular para responder pela API. Fale com o suporte.',
            }[conta.acesso] || '';
            // Barra da conta no TOPO do cartao (pedido de 13/11/2026: os botoes ficavam no pe de uma lista
            // longa). Estado em uma linha, acao principal solida, secundaria contornada, doc como link.
            const barraConta = () => {
                const r = el('div', null, 'assistente__api-barra');
                const estado = el('div', null, 'assistente__api-estado');
                const marca = el('span', null, 'assistente__api-ponto assistente__api-ponto--' + (conta.acesso === 'liberada' ? 'ok' : conta.acesso === 'pedido_registrado' ? 'espera' : 'off'));
                const nomeFaixa = { padrao: 'Padrão', volume: 'Volume', atacado: 'Atacado' };
                const vm = conta.volume_mensal || {};
                const fraseVolume = vm.cartorio && vm.consultas
                    ? ` Neste mês: ${vm.cartorio.no_mes} ${vm.cartorio.no_mes === 1 ? 'ato' : 'atos'} de cartório (faixa ${nomeFaixa[vm.cartorio.faixa] || vm.cartorio.faixa}) e ${vm.consultas.no_mes} ${vm.consultas.no_mes === 1 ? 'consulta' : 'consultas'} (faixa ${nomeFaixa[vm.consultas.faixa] || vm.consultas.faixa}).`
                    : '';
                estado.append(marca, el('span', fraseConta + (conta.plano_integrador ? ' Você assina o Integrador: valem os preços do plano.' : '') + fraseVolume));
                r.append(estado);
                const acoes = el('div', null, 'assistente__api-acoes');
                if (conta.acesso === 'liberada') link(acoes, data.tokens_url || '/app/apis/tokens', conta.token_ativo ? 'Gerenciar tokens' : 'Criar token', 'assistente__api-btn assistente__api-btn--primario');
                if (conta.acesso === 'pendente') {
                    const b = el('button', 'Pedir liberação da conta'); b.type = 'button'; b.className = 'assistente__api-btn assistente__api-btn--primario';
                    b.addEventListener('click', () => { input.value = 'Quero pedir a liberação da API para esta conta.'; form.requestSubmit(); });
                    acoes.append(b);
                }
                if (typeof data.precos_url === 'string' && /^https:\/\//.test(data.precos_url)) {
                    const pr = el('a', 'Preços por volume ↗', 'assistente__api-doc'); pr.href = data.precos_url; pr.target = '_blank'; pr.rel = 'noopener'; acoes.append(pr);
                }
                const d = docLink(data.api ? data.api.doc_url : data.doc_url, data.api ? 'Documentação desta API ↗' : 'Documentação pública ↗');
                if (d) { d.className = 'assistente__api-doc'; acoes.append(d); }
                if (acoes.childNodes.length) r.append(acoes);
                return r;
            };
            if (data.api) {
                const a = data.api;
                const head = el('header', null, 'assistente__rhead');
                head.append(el('strong', `${a.nome} · API`));
                head.append(el('span', a.resumo || '', 'assistente__rsub'));
                box.append(head, barraConta());
                box.append(el('pre', `${a.metodo} ${a.caminho}`));
                box.append(precoDe(a));
                if (a.cartorio && a.cartorio.nota) box.append(el('p', `Taxa ${a.cartorio.nota}.`, 'assistente__fonte-exige'));
                if (a.preco_conta !== undefined && !a.cartorio) box.append(el('p', `Nesta conta: ${brl(a.preco_conta)} por consulta.`, 'assistente__fonte-exige'));
                if (a.cartorio && a.preco_conta !== undefined) box.append(el('p', `Nesta conta: emolumento + ${brl(a.preco_conta)}.`, 'assistente__fonte-exige'));
                if ((a.parametros || []).length) {
                    const det = el('details'); det.open = true; det.append(el('summary', `Parâmetros (${a.parametros.length})`));
                    a.parametros.forEach(pr => det.append(el('p', `${pr.nome}${pr.obrigatorio ? ' (obrigatório)' : ' (opcional)'}, ${pr.descricao || ''}`, 'assistente__fonte-exige')));
                    box.append(det);
                }
                box.append(el('p', a.latencia_p95_s ? `Tempo medido: p50 ${a.latencia_p50_s}s · p95 ${a.latencia_p95_s}s.` : 'Tempo de resposta ainda não medido para esta API.', 'assistente__fonte-exige'));
                if (a.variantes_por_uf) box.append(el('p', `${a.variantes_por_uf} endpoints desta família (um por UF, mais o unificado).`, 'assistente__fonte-exige'));
            } else {
                const head = el('header', null, 'assistente__rhead');
                head.append(el('strong', `APIs de integração · ${plural(data.total || 0, 'API aberta', 'APIs abertas')}`));
                head.append(el('span', 'Preço por consulta: avulso e no plano Integrador.', 'assistente__rsub'));
                box.append(head, barraConta());
                (data.grupos || []).forEach(g => {
                    box.append(el('p', g.label, 'assistente__api-grupo'));
                    (g.apis || []).forEach(a => {
                        const linha = el('div', null, 'assistente__fonte');
                        const corpo = el('div', null, 'assistente__fonte-corpo');
                        const topo = el('div', null, 'assistente__fonte-topo');
                        const nome = el('span', null, 'assistente__fonte-nome'); nome.append(document.createTextNode(a.nome));
                        const slug = el('code', a.slug); slug.style.marginLeft = '8px'; slug.style.fontSize = '12px'; nome.append(slug);
                        topo.append(nome, precoDe(a)); corpo.append(topo);
                        if (a.variantes_por_uf) corpo.append(el('p', `${a.variantes_por_uf} endpoints (por UF e unificado).`, 'assistente__fonte-exige'));
                        const d = docLink(a.doc_url, 'Ver documentação'); if (d) { d.classList.add('assistente__fonte-exige'); corpo.append(d); }
                        linha.append(corpo); box.append(linha);
                    });
                });
            }
            nota(box, data.observacao);
        } else if (data.tipo === 'pedido_acesso_api') {
            box.append(el('strong', 'Liberação da API'));
            box.append(el('p', data.mensagem || ''));
            if (!data.confirmacao) { nota(box, data.observacao); }
            else if (anterior) { box.append(el('p', 'Prévia de conversa reaberta: peça de novo para registrar.', 'assistente__nota')); }
            else {
                box.append(el('p', data.observacao || '', 'assistente__nota'));
                const label = el('label', null, 'assistente__confirmacao'); const check = el('input'); check.type = 'checkbox';
                label.append(check, document.createTextNode('Autorizo registrar o pedido de liberação da API para esta conta.')); box.append(label);
                const button = el('button', 'Confirmar pedido'); button.type = 'button'; button.className = 'assistente__cesta-cta'; button.disabled = true;
                check.addEventListener('change', () => { button.disabled = !check.checked; });
                button.addEventListener('click', async () => {
                    button.disabled = true; check.disabled = true;
                    try { const r = await post('api/confirmar', { confirmacao: data.confirmacao, confirmado: true, conversa_id: conversaId }); box.append(el('p', r.mensagem)); link(box, r.url, 'Abrir APIs'); button.remove(); }
                    catch (e) { box.append(el('p', e.message + ' Peça de novo para tentar registrar.')); button.textContent = 'Confirmação encerrada'; }
                }); box.append(button);
            }
        } else if (data.tipo === 'catalogo_fontes' && data.fontes) {
            box.classList.add('assistente__resultado--fontes');
            const disponiveis = (data.fontes || []).filter(f => f.estado === 'disponivel');
            const head = el('header', null, 'assistente__rhead');
            // Inline, a linha clicada ja diz o nome do grupo: repetir o titulo e so ruido.
            if (!inline) head.append(el('strong', `${data.label || 'Fontes'} · ${plural(data.fontes_no_grupo || data.fontes.length, 'fonte', 'fontes')}`));
            head.append(el('span', disponiveis.length
                ? `${plural(disponiveis.length, 'fonte entrega', 'fontes entregam')} agora${data.uf ? ` em ${data.uf}` : ''} · marque o que quer consultar`
                : `Nenhuma fonte deste grupo entrega agora${data.uf ? ` em ${data.uf}` : ' nesta conta'}.`, 'assistente__rsub'));
            box.append(head);
            const caixas = [];
            // 40 linhas de uma vez nao se bate o olho: as primeiras ficam a vista e o resto espera o clique.
            // O `Marcar todas` continua valendo para a lista INTEIRA, aberta ou fechada.
            const VISIVEIS = 5;
            const extras = (data.fontes || []).length > VISIVEIS + 2
                ? el('details', null, 'assistente__fonte-extras') : null;
            (data.fontes || []).forEach((f, indice) => {
                const linha = linhaFonte(f, caixas);
                (extras && indice >= VISIVEIS ? extras : box).append(linha);
            });
            if (extras && extras.childNodes.length) {
                const quantas = extras.childNodes.length;
                extras.prepend(el('summary', `Ver as outras ${plural(quantas, 'fonte', 'fontes')} deste grupo`));
                box.append(extras);
            }
            if (data.depende_da_uf) nota(box, `${plural(data.depende_da_uf, 'fonte vale', 'fontes valem')} só para certos estados. Diga em que estado o alvo mora, trabalha ou tem bens para filtrar.`);
            if (data.outros_estados) nota(box, `${plural(data.outros_estados, 'fonte', 'fontes')} deste grupo são de outros estados e ficaram fora do recorte ${data.uf}.`);
            if (data.omitidas) nota(box, `${plural(data.omitidas, 'fonte', 'fontes')} deste grupo não couberam aqui. Peça a lista inteira se precisar.`);
            // Fontes que partem de um dado que a pessoa nao citou (placa, matricula...) ficam fora da
            // recomendacao (conversa 37, 20/11/2026); esta linha diz que existem e como traze-las.
            const objetos = data.por_identificador || [];
            if (objetos.length) {
                const rotulos = objetos.map(o => o.rotulo);
                const lista = rotulos.length > 1 ? `${rotulos.slice(0, -1).join(', ')} ou ${rotulos[rotulos.length - 1]}` : rotulos[0];
                const n = objetos.reduce((s, o) => s + (o.fontes || 0), 0);
                nota(box, `Tem ${lista}? ${plural(n, 'consulta parte', 'consultas partem')} desse dado: informe-o na conversa.`);
            }
            // O rodape da cesta ja garante que o clique nao cobra: o "Nada foi consultado" embaixo era o
            // segundo aviso igual no mesmo cartao.
            cesta(box, caixas, data.fontes || []);
        } else if (data.tipo === 'catalogo_fontes' && data.erro) {
            // Erro de recorte nao e panorama: sem `totais`/`grupos`, o ramo abaixo pintava "0 fontes
            // entregam agora" e a pessoa lia catalogo vazio (20/11/2026).
            box.append(el('p', `${data.erro} Abra o catálogo de novo e escolha um grupo.`, 'assistente__nota'));
        } else if (data.tipo === 'catalogo_fontes') {
            box.classList.add('assistente__resultado--panorama');
            const t = data.totais || {};
            const head = el('header', null, 'assistente__rhead');
            head.append(el('strong', `Catálogo de fontes · ${data.tipo_pessoa === 'PF' ? 'pessoa física' : 'pessoa jurídica'}`));
            // O panorama virou o caminho para o catálogo inteiro (um detalhe de grupo por turno), então
            // ele precisa DIZER que se clica nele: linha sem convite ninguém toca.
            head.append(el('span', `${plural(t.disponivel || 0, 'fonte entrega', 'fontes entregam')} agora${data.uf ? ` em ${data.uf}` : ''} · ${t.sem_entregar_agora || 0} fora do ar ou sem venda · toque num grupo para ver as fontes`, 'assistente__rsub'));
            box.append(head);
            (data.grupos || []).forEach(g => {
                // 🔴 O grupo é BOTÃO, e os nomes de exemplo saíram da tela: 13 grupos × 5 nomes davam 70
                // nomes num cartão só, e o turno ainda abria quatro cartões de detalhe por cima (reclamação
                // de 09/11/2026). Os exemplos continuam indo ao MODELO, que é quem precisa deles para
                // escolher o grupo; a pessoa abre o detalhe clicando, por rota própria — sem turno de IA,
                // sem consumir mensagem do teto diário e sem custo.
                const linha = el('button', null, 'assistente__panorama-item');
                linha.type = 'button';
                const topo = el('div', null, 'assistente__fonte-topo');
                topo.append(el('span', g.label || g.grupo, 'assistente__fonte-nome'));
                topo.append(el('span', `${g.disponivel || 0} agora`, 'assistente__fonte-preco'));
                linha.append(topo);
                // Grupo que não entrega nada nesta conta não é clique: abriria um cartão sem uma linha viva.
                if (!g.disponivel) { linha.disabled = true; box.append(linha); return; }
                // Seta só no que abre: é o sinal de "tem mais atrás disto", e `aria-hidden` porque o
                // próprio <button> já se anuncia ao leitor de tela.
                const seta = el('span', '›', 'assistente__panorama-seta');
                seta.setAttribute('aria-hidden', 'true');
                topo.append(seta);
                // O detalhe abre INLINE, logo abaixo da linha clicada, e o segundo clique fecha sem
                // nova chamada: o cartao ja carregado fica no DOM. Antes ele era empurrado para o fim
                // do log, longe do clique e embaixo da resposta seguinte.
                // Abre DESLIZANDO: `hidden` e display:none, que nao anima. A vaga e um grid de uma linha que
                // vai de 0fr a 1fr (altura real do conteudo, sem medir em JS) e o miolo corta o excesso
                // durante a transicao. Fechada, `inert` tira as caixas do Tab e do leitor de tela — o que
                // o `hidden` fazia de graca.
                const vaga = el('div', null, 'assistente__panorama-corpo');
                const miolo = el('div', null, 'assistente__panorama-miolo');
                vaga.append(miolo);
                vaga.inert = true;
                linha.setAttribute('aria-expanded', 'false');
                const ABERTA = 'assistente__panorama-corpo--aberto';
                // 🔴 Assentada = transicao acabou: so entao o corte sai. Com `overflow:hidden` de pe, a cesta
                // (`position:sticky`) deixa de grudar no rodape e o contorno de foco das bordas some.
                // Relogio, nao `transitionend`: sem animacao (movimento reduzido, navegador que nao anima
                // grid) o evento nunca chega e a cesta ficaria presa no corte para sempre.
                const ASSENTADA = 'assistente__panorama-corpo--assentado';
                let assentar = 0;
                const abrir = aberto => {
                    clearTimeout(assentar);
                    vaga.classList.remove(ASSENTADA);
                    vaga.classList.toggle(ABERTA, aberto);
                    vaga.inert = !aberto;
                    linha.setAttribute('aria-expanded', aberto ? 'true' : 'false');
                    if (aberto) assentar = setTimeout(() => vaga.classList.add(ASSENTADA), 320);
                };
                linha.addEventListener('click', async () => {
                    if (miolo.childNodes.length) { abrir(!vaga.classList.contains(ABERTA)); return; }
                    linha.disabled = true; linha.setAttribute('aria-busy', 'true');
                    // A UF do cartao viaja com o clique: o recorte de estado da conversa vale para o
                    // grupo aberto a mao, senao o clique devolveria as fontes dos outros 26 estados.
                    try { result(await post('catalogo', { tipo_pessoa: data.tipo_pessoa, grupo: g.grupo, uf: data.uf || '' }), false, miolo); }
                    catch (e) { miolo.append(el('p', e.message, 'assistente__nota')); }
                    finally { linha.disabled = false; linha.removeAttribute('aria-busy'); }
                    // Le a altura uma vez com o 0fr ainda valendo: sem isso o navegador junta conteudo e
                    // classe no mesmo quadro e a vaga pula aberta, sem transicao.
                    void vaga.offsetHeight;
                    abrir(true);
                });
                box.append(linha, vaga);
            });
            nota(box, data.observacao);
        } else if (data.tipo === 'alvos') {
            box.classList.add('assistente__resultado--alvos');
            const head = el('header', null, 'assistente__rhead');
            head.append(el('strong', 'Alvos no seu acervo'));
            head.append(el('span', (data.alvos || []).length ? 'Escolha quem será consultado.' : 'Nenhum cadastro casou com a busca.', 'assistente__rsub'));
            box.append(head);
            const grupo = 'alvo-' + Math.random().toString(36).slice(2, 9);
            (data.alvos || []).forEach((a, i) => {
                const linha = el('label', null, 'assistente__fonte');
                const radio = el('input'); radio.type = 'radio'; radio.name = grupo;
                const corpo = el('div', null, 'assistente__fonte-corpo');
                const topo = el('div', null, 'assistente__fonte-topo');
                topo.append(el('span', a.nome || a.documento, 'assistente__fonte-nome'));
                topo.append(el('span', a.tipo_pessoa || '', 'assistente__fonte-preco'));
                corpo.append(topo);
                corpo.append(el('p', [a.documento, a.tipo === 'cliente' ? 'Cliente' : 'Participante', a.municipio, a.uf].filter(Boolean).join(' · '), 'assistente__fonte-exige'));
                radio.addEventListener('change', () => definirAlvo({ tipo: a.tipo, id: a.id, nome: a.nome || a.documento }));
                // Um alvo so: ja vem escolhido, para o atalho nascer completo.
                if ((data.alvos || []).length === 1) { radio.checked = true; definirAlvo({ tipo: a.tipo, id: a.id, nome: a.nome || a.documento }); }
                linha.append(radio, corpo); box.append(linha);
            });
            nota(box, data.observacao);
        } else {
            if (data.processos !== undefined && !Array.isArray(data.processos)) box.append(el('p', `Processos: ${data.processos} · Monitorados: ${data.processos_monitorados} · Clientes: ${data.clientes}`));
            (Array.isArray(data.processos) ? data.processos : []).forEach(p => { box.append(el('p', `${p.numero} · ${p.classe || 'Classe não informada'} · ${p.tribunal || ''} · ${p.monitorado ? 'Monitorado' : 'Sem monitoramento'}`)); link(box, p.url, 'Abrir processo'); });
            (data.calculos_custo_recentes || []).forEach(c => link(box, c.url, `${c.titulo} · ${money(c.total_cents)}`));
            if (data.url) link(box, data.url, data.rotulo || 'Abrir tela');
            nota(box, data.observacao, null);
            if (Array.isArray(data.processos) && !data.processos.length) box.append(el('p', 'Nenhum processo encontrado neste recorte.'));
        }
        // Historico reaberto nao anima: a conversa inteira piscando ao abrir seria ruido.
        if (!anterior) { surgir(box); surgir(depois); }
        (destino || log).append(box);
        if (depois) (destino || log).append(depois);
        if (perto && !inline) log.scrollTop = log.scrollHeight;
    }
    form.addEventListener('submit', async event => {
        event.preventDefault(); if (busy || !input.value.trim()) return;
        const message = input.value.trim(); busy = true; root.classList.add('assistente--ocupado'); if (botaoEnviar) botaoEnviar.disabled = true;
        // A conversa começa AQUI, não quando o POST volta: a intro some e a pílula desce para o pé junto
        // com a bolha "Você" (estado `assistente--vazia`, desenho do estado vazio centralizado no desktop).
        // A classe cai ANTES de `ajustarAltura()`: o `min-height` de duas linhas do estado vazio entra no
        // `scrollHeight`, e a pílula desceria com a altura velha gravada no `style`.
        root.classList.remove('assistente--vazia'); if (intro) intro.hidden = true;
        input.value = ''; ajustarAltura();
        turn('Você', message, true); status.textContent = 'Pensando no seu pedido…';
        // A bolha do assistente nasce JUNTO com o envio, já "pensando": esperar o POST voltar deixava
        // a tela parada justamente no instante em que a pessoa quer ver que foi ouvida.
        const vivo = turnoAoVivo(); let aceito = false;
        try {
            log.querySelectorAll('[data-calc-frame]').forEach(f => { f.inert = true; });
            await Promise.all([...log.querySelectorAll('[data-calc-frame]')].map(f => f.contentWindow?.AssistenteCalculo?.flush()));
            const data = await post('mensagem', { mensagem: message, conversa_id: conversaId }); conversaId = data.conversa_id; aceito = true;
            // O título vem do servidor, nunca recortado aqui: duas regras de corte divergiriam na primeira frase torta.
            if (data.titulo && tituloAtual) tituloAtual.textContent = data.titulo;
            // A gaveta é outro script: avisa já, com o turno ainda rodando, para a conversa entrar no topo
            // da lista marcada como aberta (antes só aparecia depois de recarregar a página, 20/11/2026).
            root.dispatchEvent(new CustomEvent('assistente:conversa', { detail: { id: conversaId, titulo: data.titulo || '', atualizada_em: new Date().toISOString() } }));
            if (intro) intro.hidden = true;
            await acompanhar(data.turno_id, vivo); status.textContent = '';
        }
        catch (e) { status.textContent = e.message; paradoDeEscrever(vivo); if (!aceito) input.value = message; if (!aceito || !vivo.texto.textContent) vivo.box.remove(); }
        finally { log.querySelectorAll('[data-calc-frame]').forEach(f => { f.inert = false; }); busy = false; root.classList.remove('assistente--ocupado'); ajustarAltura(); input.focus(); }
    });
    // Histórico: o servidor manda as 60 últimas. `menorId` é a âncora de "carregar anteriores".
    const PAGINA = 60;
    let menorId = null;
    function pintarHistorico(m) {
        const box = turn(m.papel === 'usuario' ? 'Você' : 'Clara', m.texto, m.papel === 'usuario');
        if (m.incompleta) box.classList.add('assistente__turno--incompleto');
        semTropecos(m.resultados).forEach(r => result(r.resultado, true));
    }
    try {
        const historico = JSON.parse(root.querySelector('[data-historico]')?.textContent || '[]');
        historico.forEach(pintarHistorico);
        menorId = historico.length ? historico[0].id : null;
        if (anteriores) anteriores.hidden = !(menorId && historico.length >= PAGINA);
        log.scrollTop = log.scrollHeight;
    } catch (e) { /* histórico ilegível: a tela abre vazia, a conversa segue no servidor */ }
    anteriores?.addEventListener('click', async () => {
        if (!menorId || !conversaId) return;
        anteriores.disabled = true;
        try {
            const r = await fetch(`/app/assistente/conversas/${conversaId}/mensagens?antes_de=${menorId}`, {
                credentials: 'same-origin', headers: { Accept: 'application/json' },
            });
            const corpo = await r.json();
            if (!r.ok) throw new Error(corpo.message || 'Não foi possível carregar o histórico.');
            // Render acontece no fim do log; os nós recém-criados vão para o topo, na mesma ordem.
            const antigos = Array.from(log.children);
            corpo.itens.forEach(pintarHistorico);
            Array.from(log.children).filter(n => !antigos.includes(n)).forEach(n => log.insertBefore(n, antigos[0] || null));
            if (corpo.itens.length) menorId = corpo.itens[0].id;
            anteriores.hidden = !corpo.tem_mais;
        } catch (e) { status.textContent = e.message; }
        finally { anteriores.disabled = false; }
    });
    root.querySelectorAll('[data-exemplo]').forEach(button => button.addEventListener('click', () => { input.value = button.dataset.exemplo; ajustarAltura(); input.focus(); }));
    ajustarAltura();
    root.querySelector('[data-reiniciar]').addEventListener('click', async () => {
        if (busy) return;
        try {
            await post('reiniciar', {}); log.replaceChildren(); conversaId = null;
            root.dispatchEvent(new CustomEvent('assistente:conversa', { detail: { id: null } }));
            if (intro) intro.hidden = false; root.classList.add('assistente--vazia');
            if (tituloAtual) tituloAtual.textContent = 'Nova conversa';
            if (anteriores) anteriores.hidden = true;
            status.textContent = 'Conversa reiniciada. Confirmações anteriores foram canceladas.';
        } catch(e) { status.textContent = e.message; }
    });
    // Pedido da home (26/11/2026): o servidor abriu conversa nova e marcou a tela. Envia UMA vez, pelo mesmo
    // caminho do botão (freios e bolhas iguais). A marca sai antes do envio: o snapshot do SPA e um segundo
    // init não a encontram, e recarregar a página não reenvia (o flash da sessão já foi consumido).
    if (root.hasAttribute('data-enviar-ao-abrir')) {
        root.removeAttribute('data-enviar-ao-abrir');
        if (input.value.trim()) form.requestSubmit();
    }
};
// Troca a raiz restaurada do snapshot pela tela atual do servidor e religa os dois scripts. Leitura local
// (a mesma do `index`), sem turno de IA. Falhou a busca: recarrega a pagina, que e sempre correta.
function renovarAssistente(velha) {
    if (velha.dataset.renovando) return;
    velha.dataset.renovando = '1';
    velha.setAttribute('aria-busy', 'true');
    fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } })
        .then(r => (r.ok ? r.text() : Promise.reject(new Error(String(r.status)))))
        .then(html => {
            const nova = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-assistente]');
            if (!nova) throw new Error('tela sem raiz');
            if (!velha.isConnected) return;
            velha.replaceWith(document.importNode(nova, true));
            window.initAssistente();
            if (typeof window.initAssistenteGaveta === 'function') window.initAssistenteGaveta();
        })
        .catch(() => { if (velha.isConnected) window.location.reload(); });
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', window.initAssistente);
} else {
    window.initAssistente();
}
