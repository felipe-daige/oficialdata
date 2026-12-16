/* Processando da leitura da matrícula ("Já tenho a matrícula"). Enquanto a leitura roda não sabemos o texto: a folha passa
 * com linhas cinza e a fala diz o que está sendo procurado. Quando a leitura chega, a folha mostra os atos de verdade, um por
 * vez, e o dono, a dívida e as pessoas vão mudando como mudaram na matrícula. */
(function () {
    'use strict';
    var F = window.FichaTela, LARGURA = 44, POR_FOLHA = 10;
    var PROCURANDO = ['Abrindo o seu PDF.', 'Procurando quem é o dono hoje.', 'Procurando quem já foi dono.', 'Procurando dívida e garantia.', 'Conferindo o que já foi cancelado.', 'Conferindo cada nome com o texto do cartório.'];
    var simples = function (t) { return String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase(); };

    // O texto do ato em linhas de máquina de escrever, com a palavra que importa marcada.
    function linhasDe(texto, chaves) {
        var linhas = [], atual = '';
        String(texto).split(/\s+/).forEach(function (p) {
            if ((atual + ' ' + p).trim().length > LARGURA) { linhas.push(atual); atual = p; } else atual = (atual + ' ' + p).trim();
        });
        if (atual) linhas.push(atual);
        var marcado = false;
        return linhas.slice(0, POR_FOLHA).map(function (l) {
            var alvo = marcado ? null : chaves.map(function (c) { return { i: simples(l).indexOf(simples(c)), n: c.length }; }).find(function (x) { return x.i >= 0; });
            if (!alvo || simples(l).length !== l.length) return { antes: l, chave: '', depois: '' };
            marcado = true;
            return { antes: l.slice(0, alvo.i), chave: l.slice(alvo.i, alvo.i + alvo.n), depois: l.slice(alvo.i + alvo.n) };
        });
    }

    F.definir('processando-leitura', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 340; this.filme = null; }
        recebe(dados) {
            super.recebe(dados);
            if (this.dados.final && !this.filme) { this.filme = this.montar(this.dados.leitura || {}); this.passosDaChegada = this.filme.length - 1; }
        }
        montar(leitura) {
            var filme = [], mente = { dono: -1, divida: null, fala: 'Li tudo. Olha o que está escrito.', vez: 0, pessoas: [] }, donos = [], abertas = {};
            // Cada quadro guarda a lista dele: quem aparece só depois não pode surgir antes.
            var conhecidas = [], conhecer = function (nomes) { conhecidas = conhecidas.concat(nomes.filter(function (n) { return conhecidas.indexOf(n) < 0; })); return conhecidas; };
            var ponto = function (t) { return t.replace(/\.$/, '') + '.'; };
            var atos = leitura.atos || [];
            atos.forEach(function (a) { if (a.tipo === 'transmissao') donos.push({ nome: (a.para || []).join(' e ') || 'Novo dono', ano: String(a.data || '').slice(-4) }); });
            var primeira = atos.find(function (a) { return a.tipo === 'transmissao'; });
            if (primeira && (primeira.de || []).length) { donos.unshift({ nome: primeira.de.join(' e '), ano: '' }); mente.dono = 0; mente.pessoas = conhecer(primeira.de); }
            var n = (primeira && (primeira.de || []).length) ? 0 : -1;
            atos.forEach(function (a) {
                var chaves = (a.para || []).concat(a.credor ? [a.credor] : []).map(function (x) { return x.split(' ')[0]; }).concat([a.titulo.split(' ')[0]]).filter(function (x) { return x.length > 3; });
                var folha = linhasDe((a.ato ? a.ato + '. ' : '') + (a.trecho || [a.titulo, a.credor, a.valor, a.data].filter(Boolean).join(', ') + '.').replace(/^\s*(R|AV)[.\s-]*\d+[^:]*:\s*/i, ''), chaves);
                var muda = {};
                if (a.tipo === 'transmissao') { n += 1; muda = { dono: n, fala: (a.ato ? a.ato + ': ' : '') + (a.de && a.de.length ? a.de[0].split(' ')[0] + ' sai, ' : '') + (a.para || ['novo dono'])[0] + ' entra.', pessoas: conhecer((a.de || []).concat(a.para || [])) }; }
                if (a.tipo === 'onus') { if (a.vigente !== false || a.baixa_em || a.baixa_ato) abertas[a.ato] = a; muda = { fala: (a.ato ? a.ato + ': ' : '') + ponto(a.titulo.toLowerCase() + (a.credor ? ', para ' + a.credor : '')) }; }
                if (a.tipo === 'baixa') { delete abertas[a.baixa_de]; muda = { fala: (a.ato ? a.ato + ': ' : '') + 'cancelado. Risco da lista.' }; }
                // A mudança de dono também encerra o que o próprio ato diz que encerrou.
                Object.keys(abertas).forEach(function (k) { if (abertas[k].baixa_ato && abertas[k].baixa_ato === a.ato) delete abertas[k]; });
                var ultima = Object.keys(abertas).map(function (k) { return abertas[k]; }).pop();
                muda.divida = ultima ? [ultima.titulo, ultima.credor ? 'para ' + ultima.credor : null].filter(Boolean).join(' ') : null;
                filme.push({ virando: true, folha: [], linha: -1, mente: mente });
                var marca = Math.max(folha.findIndex(function (l) { return l.chave; }), 0);
                folha.forEach(function (_, i) {
                    var agora = i === marca;
                    if (agora) mente = Object.assign({}, mente, muda, { vez: mente.vez + 1 });
                    filme.push({ folha: folha, linha: i, mente: mente, captura: agora ? folha[i].chave || a.titulo : '', ato: a.ato });
                    if (agora) filme.push({ folha: folha, linha: i, mente: mente, captura: folha[i].chave || a.titulo, ato: a.ato });
                });
            });
            this.donos = donos;
            this.alerta = (leitura.alertas || []).find(function (a) { return a.codigo === 'consolidacao_fiduciaria'; }) || (leitura.alertas || []).find(function (a) { return a.nivel === 'vermelho'; });
            filme.push({ folha: filme.length ? filme[filme.length - 1].folha : [], linha: 99, mente: Object.assign({}, mente, { fala: 'Pronto. ' + (atos.length === 1 ? 'Um ato lido.' : atos.length + ' atos lidos.') }) });
            // Matrícula comprida não vira espera: o filme cabe em uns 25 segundos.
            while (filme.length > 80) filme = filme.filter(function (p, i) { return p.captura || p.virando || p.linha === 99 || i % 3 !== 1; }).filter(function (p, i, t) { return t.length <= 80 || p.captura || p.linha === 99 || i % 2; });
            return filme;
        }
        valores() {
            var t = this.state.t, filme = this.filme, p = filme ? filme[Math.min(this.state.r, filme.length - 1)] : null, fim = filme !== null && this.acabou(), eu = this;
            if (!p) {
                var linha = t % 12;
                return {
                    titulo: 'Lendo a sua matrícula', fala: PROCURANDO[Math.floor(t / 9) % PROCURANDO.length], linhas: [], virando: linha >= 10, capturou: false,
                    barras: Array.from({ length: POR_FOLHA }, function (_, i) { return { w: [72, 94, 88, 61, 97, 83, 90, 55, 92, 78][(i + Math.floor(t / 12) * 3) % 10] + '%', cor: i <= linha ? '#B9C7BE' : '#E6ECE8' }; }),
                    feixe: Math.min(linha, 9) * 50 + 48 + 'px', brilho: linha < 10 ? 1 : 0, folhas: [0, 1, 2].map(function (i) { return { w: i === Math.floor(t / 12) % 3 ? Math.min(100, (linha + 1) * 10) + '%' : '0%' }; }),
                    onde: 'O PDF que você enviou', dono: 'Ainda não sei', corDono: '#FAFDFA', classeDono: 'troca-0', donos: [{ nome: '', ano: '', peso: 1, cor: '#1E4433', tinta: '#B8C9BD' }],
                    divida: 'Procurando', corDivida: '#B8C9BD', classeDivida: 'troca-0', pessoas: [], alerta: false, semAlerta: true
                };
            }
            var m = p.mente, par = m.vez % 2, topo = Math.min(Math.max(p.linha, 0), 9) * 50 + 60, tomada = this.alerta && this.alerta.codigo === 'consolidacao_fiduciaria';
            return {
                titulo: fim ? 'Li a matrícula inteira' : 'Lendo a sua matrícula', barras: [],
                linhas: p.folha.map(function (l, n) { return { antes: l.antes, chave: l.chave, depois: l.depois, cor: n <= p.linha ? '#1C2A22' : '#A3AEA7', fundo: l.chave && n <= p.linha ? '#E2EC6E' : 'transparent' }; }),
                virando: Boolean(p.virando), feixe: topo + 'px', brilho: p.linha === 99 || p.virando ? 0 : 1,
                capturou: Boolean(p.captura), captura: p.captura || '', classeVoo: 'voa-' + par, topoVoo: topo + 'px',
                folhas: [0, 1, 2].map(function (i) { var parte = eu.state.r / Math.max(1, filme.length - 1) * 3; return { w: Math.max(0, Math.min(1, parte - i)) * 100 + '%' }; }),
                onde: p.ato ? 'Ato ' + p.ato : 'O PDF que você enviou', fala: m.fala,
                dono: m.dono < 0 ? 'Ainda não sei' : (this.donos[m.dono] || {}).nome, corDono: tomada && m.dono === this.donos.length - 1 ? '#FCA5A5' : '#FAFDFA', classeDono: 'troca-' + (Math.max(m.dono, 0) % 2),
                donos: this.donos.map(function (d, i) { return { nome: i <= m.dono ? d.nome : '', ano: i <= m.dono ? d.ano : '', peso: 1, cor: i > m.dono ? '#1E4433' : i === m.dono ? '#E2EC6E' : '#4E8A6B', tinta: i === m.dono ? '#FAFDFA' : '#B8C9BD' }; }),
                divida: m.divida || 'Nada até aqui', corDivida: m.divida ? '#FCD34D' : '#FAFDFA', classeDivida: 'troca-' + par,
                pessoas: m.pessoas.slice(-6).map(function (n) { return { nome: n, ini: F.iniciais(n) }; }),
                alerta: fim, semAlerta: !fim, abrir: this.abrir(),
                fim: this.alerta ? Object.assign({ titulo: tomada ? 'O credor tomou este imóvel' : 'Atenção nesta matrícula', texto: this.alerta.texto }, F.PAPEL[this.alerta.nivel === 'vermelho' ? 'vermelho' : 'amarelo'])
                    : Object.assign({ titulo: 'Pronto. Veja a história do imóvel', texto: 'Ato por ato, em português simples.' }, F.PAPEL.limao)
            };
        }
    });
})();
