/* Ficha do Imóvel: as telas do pedido (processando e resultado).
 *
 * Cada tela é um molde HTML (resources/views/ficha/telas) com {{valor}}, <sc-for list="{{xs}}" as="x"> e
 * <sc-if value="{{x}}">, e uma classe que transforma os dados do pedido nos valores do molde (js/ficha-telas). O molde é
 * redesenhado por diferença: só muda o que mudou, então animação e transição continuam de onde estavam.
 * Todo valor entra como texto ou atributo, nunca como HTML.
 *
 * Por baixo fica a ficha simples que o servidor desenhou: sem JavaScript, ou se algo aqui falhar, é ela que aparece. */
(function () {
    'use strict';
    var telas = {};
    var caixa = document.getElementById('ficha-tela');
    var identificacoes = caixa && caixa.querySelector('.t-simples [data-identificacoes]');

    class Tela {
        constructor(dados, pagina) { this.dados = dados; this.pagina = pagina; this.state = {}; }
        setState(novo) { Object.assign(this.state, typeof novo === 'function' ? novo(this.state) : novo); this.pinta(); }
        // Chamada quando o andamento muda. Quem precisa animar a chegada do resultado sobrescreve.
        recebe(dados) { this.dados = dados; this.pinta(); }
        aoMontar() {}
        valores() { return {}; }
    }

    var ler = function (caminho, escopo) {
        return caminho.trim().split('.').reduce(function (v, k) { return v == null ? v : v[k]; }, escopo);
    };
    var resolver = function (texto, escopo) {
        var so = texto.match(/^\{\{([^}]+)\}\}$/);
        if (so) return ler(so[1], escopo);
        return texto.indexOf('{{') === -1 ? texto : texto.replace(/\{\{([^}]+)\}\}/g, function (_, c) { var v = ler(c, escopo); return v == null ? '' : v; });
    };
    // Endereço só da própria Ficha ou âncora: dado de fora nunca vira "javascript:".
    var enderecoBom = function (v) { return /^(https?:\/\/|\/|#|mailto:)/.test(String(v)); };

    function gerar(no, escopo, saida) {
        if (no.nodeType === 3) { saida.push(document.createTextNode(String(resolver(no.data, escopo) == null ? '' : resolver(no.data, escopo)))); return; }
        if (no.nodeType !== 1) return;
        var nome = no.localName;
        // O Blade já escapou os nomes. Não os interpretar como expressões do molde.
        if (nome === 'sc-fichas') {
            if (identificacoes) saida.push(identificacoes.cloneNode(true));
            else no.childNodes.forEach(function (f) { gerar(f, escopo, saida); });
            return;
        }
        if (nome === 'sc-if') {
            if (resolver(no.getAttribute('value'), escopo)) no.childNodes.forEach(function (f) { gerar(f, escopo, saida); });
            return;
        }
        if (nome === 'sc-for') {
            (resolver(no.getAttribute('list'), escopo) || []).forEach(function (item, i) {
                var dentro = Object.create(escopo);
                dentro[no.getAttribute('as')] = item;
                dentro.$i = i;
                no.childNodes.forEach(function (f) { gerar(f, dentro, saida); });
            });
            return;
        }
        var el = document.createElementNS(no.namespaceURI, nome);
        el.__ev = {};
        Array.prototype.forEach.call(no.attributes, function (a) {
            var v = resolver(a.value, escopo);
            if (a.name.indexOf('on') === 0) { el.__ev[a.name] = typeof v === 'function' ? v : null; return; }
            if (v === false || v == null) return;
            if ((a.name === 'href' || a.name === 'src') && !enderecoBom(v)) return;
            el.setAttribute(a.name, v === true ? '' : v);
        });
        Object.keys(el.__ev).forEach(function (k) { el[k] = el.__ev[k]; });
        no.childNodes.forEach(function (f) { var s = []; gerar(f, escopo, s); s.forEach(function (x) { el.appendChild(x); }); });
        saida.push(el);
    }

    function casar(velho, novo) {
        if (velho.nodeType !== novo.nodeType || velho.nodeName !== novo.nodeName) { velho.replaceWith(novo); return; }
        if (velho.nodeType === 3) { if (velho.data !== novo.data) velho.data = novo.data; return; }
        Array.from(novo.attributes).forEach(function (a) { if (velho.getAttribute(a.name) !== a.value) velho.setAttribute(a.name, a.value); });
        Array.from(velho.attributes).forEach(function (a) { if (!novo.hasAttribute(a.name)) velho.removeAttribute(a.name); });
        Object.keys(novo.__ev || {}).forEach(function (k) { velho[k] = novo.__ev[k]; });
        if (velho.nodeName === 'INPUT') {
            if (velho.type === 'checkbox' || velho.type === 'radio') velho.checked = novo.hasAttribute('checked');
            else if (document.activeElement !== velho || velho.type === 'range') velho.value = novo.getAttribute('value') || '';
        }
        var a = Array.from(velho.childNodes), b = Array.from(novo.childNodes);
        b.forEach(function (f, i) { if (a[i]) casar(a[i], f); else velho.appendChild(f); });
        a.slice(b.length).forEach(function (f) { f.remove(); });
    }

    // Qualquer erro devolve a ficha simples, com o acompanhamento dela (js/ficha-compra.js).
    var caiu = false;
    function falhou(erro) {
        if (caiu || !caixa) return;
        caiu = true;
        caixa.dataset.tela = 'simples';
        caixa.removeAttribute('data-andamento');
        if (window.FichaPedido) window.FichaPedido.iniciar();
        if (window.console) console.error('ficha: a tela não abriu', erro);
    }

    var viva = null;
    function iniciar() {
        if (!caixa) return;
        try {
            var nome = caixa.dataset.nome, molde = document.getElementById('ficha-molde'), json = document.getElementById('ficha-dados');
            if (!nome || !telas[nome] || !molde || !json) throw new Error('sem molde: ' + nome);
            var palco = caixa.querySelector('[data-palco]');
            viva = new telas[nome](JSON.parse(json.textContent), caixa.dataset);
            viva.temFichas = !!identificacoes;
            viva.pinta = function () {
                if (caiu) return;
                try {
                    var escopo = viva.valores(), saida = [];
                    molde.content.childNodes.forEach(function (n) { gerar(n, escopo, saida); });
                    var novo = palco.cloneNode(false);
                    saida.forEach(function (n) { novo.appendChild(n); });
                    casar(palco, novo);
                } catch (e) { falhou(e); }
            };
            viva.pinta();
            if (caiu) return;
            caixa.dataset.tela = 'viva';
            viva.aoMontar();
            acompanhar();
        } catch (e) { falhou(e); }
    }

    /* Processando: pergunta o andamento de 4 em 4 segundos com a aba à vista. Pronto, a tela mostra a chegada do resultado
     * e troca sozinha; o endereço é o mesmo. */
    var espera = 4000;
    function acompanhar() {
        if (!caixa.dataset.andamento || caiu) return;
        // Na página já pronta só falta a leitura da matrícula: quando ela chega, a página abre a explicação.
        var status = caixa.dataset.status, pronta = status.indexOf('pronto') === 0;
        var perguntar = function () {
            if (caiu) return;
            if (document.hidden) { setTimeout(perguntar, espera); return; }
            fetch(caixa.dataset.andamento, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (j) {
                    espera = 4000;
                    if (j.status !== status && (pronta || !j.final)) { location.reload(); return; }
                    if (pronta) { setTimeout(perguntar, espera * 2); return; }
                    if (j.tela) viva.recebe(j.tela);
                    if (!j.final) setTimeout(perguntar, espera);
                })
                .catch(function () { espera = Math.min(espera * 2, 60000); setTimeout(perguntar, espera); });
        };
        // A primeira pergunta é logo: a página abre sem esperar a OficialData.
        setTimeout(perguntar, 500);
    }

    /* Processando: o que é igual em todas. `t` anda com o relógio da tela; quando o resultado chega (`dados.final`), `r` conta
     * os passos da chegada, e no fim dela a página troca sozinha. */
    class Processando extends Tela {
        constructor(dados, pagina) { super(dados, pagina); this.state = { t: 0, r: 0 }; this.passo = 850; this.passosDaChegada = 6; }
        aoMontar() {
            var eu = this;
            setInterval(function () { if (!document.hidden) eu.anda(); }, this.passo);
        }
        anda() {
            var chegou = Boolean(this.dados.final);
            this.setState({ t: this.state.t + 1, r: chegou ? this.state.r + 1 : 0 });
            // Uns segundos com o fim à vista, e o resultado abre neste mesmo endereço.
            if (chegou && this.state.r === this.passosDaChegada + Math.ceil(7000 / this.passo)) abrirResultado();
        }
        recebe(dados) { if (!this.dados.final) { this.dados = dados; this.pinta(); } }
        acabou() { return Boolean(this.dados.final) && this.state.r >= this.passosDaChegada; }
        prazo() { return this.dados.prazo || 'Avisamos quando terminar.'; }
        abrir() { return function (e) { e.preventDefault(); abrirResultado(); }; }
    }

    // O papel branco das telas escuras não muda com o tema: estas cores são dele.
    var PAPEL = {
        verde: { fundo: '#E7F6EC', tinta: '#14532D', ponto: '#16A34A' },
        amarelo: { fundo: '#FEF3C7', tinta: '#78350F', ponto: '#D97706' },
        vermelho: { fundo: '#FDE8E8', tinta: '#7F1D1D', ponto: '#DC2626' },
        consta: { fundo: '#FDE8E8', tinta: '#7F1D1D', ponto: '#DC2626' },
        info: { fundo: '#EAF1FE', tinta: '#1E3A8A', ponto: '#2563EB' },
        cinza: { fundo: '#EEF2EF', tinta: '#33443B', ponto: '#7B8A82' },
        limao: { fundo: '#E2EC6E', tinta: '#092518', ponto: '#092518' }
    };

    // O corpo do resultado segue o tema da página (variáveis em css/ficha-tela.css).
    var TOM = {};
    [['verde', 'verde'], ['amarelo', 'amarelo'], ['vermelho', 'vermelho'], ['consta', 'vermelho'], ['info', 'info']].forEach(function (c) {
        TOM[c[0]] = { fundo: 'var(--t-' + c[1] + '-f)', tinta: 'var(--t-' + c[1] + ')', ponto: 'var(--t-' + c[1] + '-p)', borda: 'var(--t-' + c[1] + '-b)' };
    });
    TOM.cinza = { fundo: 'var(--t-cinza)', tinta: 'var(--t-texto)', ponto: '#7B8A82', borda: 'var(--t-pauta)' };

    /* Resultado: a lista marcável fica guardada no pedido, para a equipe toda ver. O número do item vem da tela. */
    class Resultado extends Tela {
        constructor(dados, pagina) { super(dados, pagina); this.state = { feitos: {}, enviar: '' }; (dados.feitos || []).forEach(function (n) { this.state.feitos[n] = true; }, this); }
        marcar(item) {
            var eu = this, feitos = Object.assign({}, this.state.feitos), valor = !feitos[item];
            feitos[item] = valor;
            this.setState({ feitos: feitos });
            fetch(this.dados.feito, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content || '' }, credentials: 'same-origin', body: JSON.stringify({ item: item, feito: valor }) })
                .then(function (r) { if (!r.ok) throw new Error(); })
                .catch(function () { var volta = Object.assign({}, eu.state.feitos); volta[item] = !valor; eu.setState({ feitos: volta }); });
        }
        // No celular abre o menu de enviar (WhatsApp, e-mail) com o PDF; onde não dá, baixa.
        enviar() {
            var eu = this, pdf = this.dados.pdf;
            if (!navigator.canShare || !window.File) { location.href = pdf; return; }
            this.setState({ enviar: 'Preparando o PDF' });
            fetch(pdf, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(); return r.blob(); }).then(function (b) {
                var arquivo = new File([b], 'ficha-do-imovel.pdf', { type: 'application/pdf' });
                if (!navigator.canShare({ files: [arquivo] })) throw new Error();
                eu.setState({ enviar: '' });
                return navigator.share({ files: [arquivo] });
            }).catch(function (e) { eu.setState({ enviar: '' }); if (!e || e.name !== 'AbortError') location.href = pdf; });
        }
        // Enviar o PDF e, ao lado, "Gerar com a minha marca" (16/12/2026): o PDF da Ficha de novo, com a marca da empresa.
        doEnvio() {
            var eu = this, m = this.dados.marcaPdf || null;
            return { enviar: function () { eu.enviar(); }, rotuloEnviar: this.state.enviar || (navigator.canShare ? 'Enviar o PDF' : 'Baixar o PDF'),
                marca: m ? { pronto: m.pronto || false, gerar: !m.pronto, sub: m.gratis ? 'Sua logo no topo, sem custo' : 'Sua logo no topo, por ' + m.preco } : { pronto: false, gerar: false },
                comMarca: function () { if (window.FichaVisor && window.FichaVisor.marca) window.FichaVisor.marca(); } };
        }
    }

    function abrirResultado() { location.reload(); }

    window.FichaTela = {
        Tela: Tela,
        Processando: Processando,
        Resultado: Resultado,
        PAPEL: PAPEL,
        TOM: TOM,
        hora: function (quando) { return new Date(quando).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo' }); },
        iniciais: function (nome) { var p = String(nome || '?').split(/\s+/).filter(function (x) { return x.length > 2; }); return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase(); },
        definir: function (nome, classe) { telas[nome] = classe; },
        iniciar: iniciar,
        calmo: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        // Troca para o resultado, que mora neste mesmo endereço.
        abrirResultado: abrirResultado
    };
    document.addEventListener('DOMContentLoaded', iniciar);
})();

/* Resultado: "Explicado" e "PDF" na mesma página. O PDF só carrega quando alguém pede. Na certidão o documento fica ao lado
 * (js/ficha-visor.js) e "ver o PDF" abre a tela cheia. */
(function () {
    'use strict';
    var pdf = document.querySelector('[data-visor]:not(.t-visor--lado), [data-pdf]'), tela = document.getElementById('ficha-tela');
    var botoes = Array.from(document.querySelectorAll('[data-ver]'));
    var ver = function (qual) {
        if (!pdf || !tela) return;
        var abrir = qual === 'pdf', quadro = pdf.querySelector('iframe');
        if (abrir && quadro && !quadro.src) quadro.src = quadro.dataset.src;
        pdf.hidden = !abrir;
        tela.hidden = abrir;
        botoes.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.ver === qual)); });
    };
    botoes.forEach(function (b) { b.addEventListener('click', function () { ver(b.dataset.ver); window.scrollTo(0, 0); }); });
    window.FichaTela.verPdf = function (aba) {
        if (document.querySelector('.t-visor--lado') && window.FichaVisor && window.FichaVisor.abrir) { window.FichaVisor.abrir(aba || 'original'); return; }
        if (window.FichaVisor && window.FichaVisor.escolher && aba) window.FichaVisor.escolher(aba);
        ver('pdf');
        window.scrollTo(0, 0);
    };
})();
