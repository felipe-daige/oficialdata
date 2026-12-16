/* Resultado da matrícula explicada: a casa muda com a régua do tempo (dono, garantia, leilão), os atos viram frases e o texto do
 * cartório fica ao lado. Tudo sai de `leitura.atos`; época sem registro não aparece. */
(function () {
    'use strict';
    var F = window.FichaTela, T = F.TOM;
    var MESES = 'janeiro fevereiro março abril maio junho julho agosto setembro outubro novembro dezembro'.split(' ');
    var CORES = [['#DCE6DF', '#1C2A22', '#0F3324'], ['#A9CDB8', '#092518', '#174A34'], ['#5FA883', '#092518', '#1B5A3F'], ['#86CFA6', '#092518', '#1F5A40']], TOMADO = ['#F87171', '#3B0A0A', '#4A1414'];
    var GRAVES = ['penhora', 'arresto', 'sequestro', 'indisponibilidade', 'acao_averbada'];
    var dia = function (t) { var m = /(\d{1,2})\/(\d{1,2})\/(\d{4})/.exec(t || ''); return m ? new Date(Number(m[3]), Number(m[2]) - 1, Number(m[1])).getTime() : null; };
    var extenso = function (ms) { var d = new Date(ms); return MESES[d.getMonth()] + ' de ' + d.getFullYear(); };
    var juntar = function (nomes) { return nomes.length > 2 ? nomes[0] + ' e mais ' + (nomes.length - 1) : nomes.join(' e '); };
    var codigo = function (a) { return String(a || '').split('/')[0].replace(/\.?-/, '.').replace(/^AV\.?/i, 'AV.'); };

    F.definir('resultado-matricula', class extends F.Resultado {
        constructor(dados, pagina) {
            super(dados, pagina);
            var l = dados.leitura, atos = l.atos, hoje = Date.now(), ultima = null;
            atos.forEach(function (a) { ultima = dia(a.data) || ultima; a.ms = ultima; });
            var primeiro = (atos.find(function (a) { return a.ms; }) || {}).ms || hoje;
            atos.forEach(function (a) { a.ms = a.ms || primeiro; });
            // Épocas: cada mudança de dono abre uma. Antes da primeira, quem vendeu.
            var epocas = [], trocas = atos.filter(function (a) { return a.tipo === 'transmissao'; });
            if (trocas.length && trocas[0].de.length) epocas.push({ nome: juntar(trocas[0].de), nomes: trocas[0].de, de: null, como: 'Quem vendeu na primeira venda registrada' });
            trocas.forEach(function (a) { epocas.push({ nome: juntar(a.para) || 'Novo dono', nomes: a.para, de: a.ms, ato: a, como: a.titulo + (a.valor ? ' por ' + a.valor : '') }); });
            if (!epocas.length) epocas.push({ nome: juntar(l.donos.map(function (d) { return d.nome; })) || 'Dono não identificado', nomes: l.donos.map(function (d) { return d.nome; }), de: null, como: 'Dono atual, pela matrícula' });
            this.tomado = l.alertas.some(function (a) { return a.codigo === 'consolidacao_fiduciaria'; });
            // A régua dá o mesmo chão mínimo a cada época, para a curta não sumir; o resto é proporcional ao tempo.
            var marcos = epocas.map(function (e) { return e.de || primeiro - 300 * 864e5; }), fim = Math.max(hoje, marcos[marcos.length - 1] + 1), minimo = Math.min(14, 100 / epocas.length), livre = 100 - minimo * epocas.length, total = fim - marcos[0], x = 0;
            epocas.forEach(function (e, i) { e.ini = marcos[i]; e.fim = marcos[i + 1] || fim; e.l = x; e.w = minimo + livre * Math.max(0, e.fim - e.ini) / total; x += e.w; });
            epocas[epocas.length - 1].w = 100 - epocas[epocas.length - 1].l;
            this.epocas = epocas;
            this.state.p = 100; this.state.ato = Math.max(0, atos.length - 1);
        }
        // Posição na régua <-> data, dentro de cada época.
        quando(p) { var e = this.epoca(p); return e.ini + (p - e.l) / Math.max(0.01, e.w) * (e.fim - e.ini); }
        epoca(p) { return this.epocas.filter(function (e) { return p >= e.l - 0.001; }).pop() || this.epocas[0]; }
        onde(ms) { var e = this.epocas.filter(function (x) { return ms >= x.ini; }).pop() || this.epocas[0]; return Math.min(100, e.l + (ms - e.ini) / Math.max(1, e.fim - e.ini) * e.w); }
        garantia(ms) { return this.dados.leitura.atos.filter(function (a) { return a.tipo === 'onus' && a.ms <= ms && (a.vigente || (dia(a.baixa_em) || Infinity) > ms); }); }
        frase(a) {
            if (a.tipo === 'transmissao' && this.tomado && a === this.epocas[this.epocas.length - 1].ato) return juntar(a.para) + ' ficou com o imóvel';
            if (a.tipo === 'transmissao') return a.de.length ? juntar(a.de) + ' passou o imóvel para ' + juntar(a.para) : juntar(a.para) + ' virou dono';
            if (a.tipo === 'baixa') return 'Cancelado: ' + a.titulo.replace(/^Baixa: /, '');
            return a.titulo + (a.credor ? ' a favor de ' + a.credor : '');
        }
        explica(a) {
            if (a.tipo === 'transmissao') return this.tomado && a === this.epocas[this.epocas.length - 1].ato ? 'A dívida não foi paga e o credor virou dono. A lei manda oferecer o imóvel em leilão.' : 'A partir daqui, quem pode vender é ' + (juntar(a.para) || 'o novo dono') + '.' + (a.valor ? ' Valor registrado: ' + a.valor + '.' : '');
            if (a.tipo === 'baixa') return 'O registro anterior deixou de valer' + (a.baixa_de ? ' (' + codigo(a.baixa_de) + ')' : '') + '. Não há nada pendente dele.';
            if (a.vigente === false) return 'Já não vale: foi encerrado' + (a.baixa_em ? ' em ' + a.baixa_em : '') + (a.baixa_ato ? ', pelo ato ' + codigo(a.baixa_ato) : '') + '.';
            return (GRAVES.indexOf(a.onus) >= 0 ? 'Em vigor. Pode impedir ou desfazer a venda: mostre a um advogado.' : 'Em vigor. Acompanha o imóvel até ser cancelado no cartório.') + (a.observacao ? ' ' + a.observacao : '');
        }
        valores() {
            var eu = this, d = this.dados, l = d.leitura, p = Number(this.state.p), ms = p >= 100 ? Date.now() : this.quando(p), e = this.epoca(p), ultima = e === this.epocas[this.epocas.length - 1], n = this.epocas.indexOf(e);
            var leilao = this.tomado && ultima, onus = this.garantia(ms), grave = onus.find(function (o) { return GRAVES.indexOf(o.onus) >= 0; }), cor = leilao ? TOMADO : CORES[n % CORES.length];
            var financiada = onus.length > 0, atual = l.atos[this.state.ato] || {}, vigentes = l.atos.filter(function (a) { return a.tipo === 'onus' && a.vigente; });
            var graveHoje = vigentes.find(function (o) { return GRAVES.indexOf(o.onus) >= 0; }), donoHoje = this.epocas[this.epocas.length - 1], alerta = l.alertas.find(function (a) { return a.nivel === 'vermelho'; }) || l.alertas[0];
            var titulo = this.tomado ? 'O credor ficou com este imóvel. A venda é por leilão.' : graveHoje ? 'Há ' + graveHoje.titulo.toLowerCase() + ' em vigor neste imóvel.' : vigentes.length ? 'O imóvel é de ' + donoHoje.nome + ', com ' + vigentes[0].titulo.toLowerCase() + ' em vigor.' : 'O imóvel é de ' + donoHoje.nome + '.';
            var tomMuda = this.tomado || graveHoje ? 'vermelho' : vigentes.length || alerta ? 'amarelo' : 'verde';
            var muda = this.tomado ? ['A última dívida não foi paga e o credor virou dono. A lei manda oferecer o imóvel em leilão público.', 'Peça os editais e as atas dos leilões, e confira se alguém ainda mora no imóvel. Antes de dar lance, peça a matrícula de novo.']
                : vigentes.length ? [vigentes.map(function (v) { return v.titulo + (v.credor ? ' a favor de ' + v.credor : ''); }).join('. ') + '.', graveHoje ? 'Mostre a um advogado antes de pagar qualquer valor.' : 'Combine com quem vende a baixa no cartório antes da escritura.']
                : alerta ? [alerta.texto, 'Confira esse ponto no PDF do cartório antes de fechar negócio.'] : [l.semOnus, 'Antes de assinar, peça a matrícula de novo: ela pode mudar.'];
            var visto = {}, pessoas = [];
            l.donos.forEach(function (x) { visto[x.nome] = 1; pessoas.push({ nome: x.nome, papel: ['Dono hoje', x.fracao && !/total/i.test(x.fracao) ? x.fracao : null, x.conjuge ? 'casado com ' + x.conjuge : x.estado_civil].filter(Boolean).join(', '), hoje: true }); if (x.conjuge && !visto[x.conjuge]) { visto[x.conjuge] = 1; pessoas.push({ nome: x.conjuge, papel: 'Cônjuge de ' + x.nome.split(' ')[0] }); } });
            this.epocas.slice().reverse().forEach(function (x) { x.nomes.forEach(function (nome) { if (visto[nome]) return; visto[nome] = 1; pessoas.push({ nome: nome, papel: x.de ? 'Teve o imóvel de ' + new Date(x.ini).getFullYear() + ' a ' + new Date(x.fim).getFullYear() : 'Teve o imóvel até ' + new Date(x.fim).getFullYear() }); }); });
            var naArea = location.pathname.indexOf('/app/') === 0, base = naArea ? '/app/certidoes/processos/pedir' : '/documentos/processos/pedir';
            return {
                titulo: titulo, sub: ['Matrícula ' + (l.imovel.matricula || ''), l.imovel.area, l.imovel.endereco, l.imovel.cartorio].filter(Boolean).map(function (t) { return t.replace(/[.\s]+$/, ''); }).join(' · '),
                p: p, andar: function (ev) { var v = Number(ev.target.value), m = v >= 100 ? Date.now() : eu.quando(v), k = 0; l.atos.forEach(function (a, i) { if (a.ms <= m + 864e5) k = i; }); eu.setState({ p: v, ato: k }); },
                quando: p >= 99.5 ? 'Hoje' : 'Em ' + extenso(ms), dono: (ultima ? 'O dono é ' : 'Era de ') + e.nome, como: leilao ? 'Ficou com o imóvel por falta de pagamento' : e.como, parede: cor[2],
                divida: financiada && !leilao, leilao: leilao, textoDivida: leilao ? 'Só pode ser vendido em leilão' : onus.length ? onus[onus.length - 1].titulo + (onus[onus.length - 1].credor ? ': ' + onus[onus.length - 1].credor : '') : 'Sem dívida registrada',
                fundoDivida: leilao || grave ? '#F87171' : financiada ? '#FCD34D' : '#1E4433', tintaDivida: leilao || grave ? '#3B0A0A' : financiada ? '#3D2A0E' : '#86EFAC',
                cena: 'Casa de ' + e.nome + (leilao ? ', com placa de leilão' : financiada ? ', com cadeado: ' + onus[onus.length - 1].titulo : ''),
                faixas: this.epocas.map(function (x, i) { var c = eu.tomado && i === eu.epocas.length - 1 ? TOMADO : CORES[i % CORES.length]; return { nome: x.nome, l: x.l + '%', w: 'calc(' + x.w + '% - 4px)', cor: x === e ? c[0] : '#1E4433', tinta: x === e ? c[1] : '#B8C9BD' }; }),
                marcas: this.epocas.filter(function (x) { return x.l < 92; }).map(function (x, i) { return { nome: x.de ? new Date(x.ini).getFullYear() : 'antes', l: x.l + '%', classe: i % 2 ? 'some' : '' }; }),
                atos: l.atos.map(function (a, i) { var ativo = eu.state.ato === i; return { cod: codigo(a.ato), titulo: eu.frase(a), quando: a.data || 'Sem data no texto', atual: ativo, ver: function () { eu.setState({ ato: i, p: i === l.atos.length - 1 ? 100 : Math.min(99, eu.onde(a.ms + 864e5)) }); }, risco: i ? '1px solid var(--t-pauta)' : '0', fundo: ativo ? '#10422E' : 'transparent', tinta: ativo ? '#FFFFFF' : 'var(--t-tinta)' }; }),
                atual: { inteiro: atual.ato || '', a: atual.trecho || 'A leitura não copiou o texto deste ato. Veja no PDF.', b: '', c: '', texto: l.atos.length ? this.explica(atual) : '' },
                muda: Object.assign({ texto: muda[0], fazer: muda[1] }, T[tomMuda]),
                pessoas: pessoas.slice(0, 12).map(function (x) { return { ini: F.iniciais(x.nome), nome: x.nome, papel: x.papel, fundo: x.hoje ? '#10422E' : 'var(--t-faixa)', tinta: x.hoje ? '#E2EC6E' : 'var(--t-titulo)', pesquisar: base }; }),
                ressalva: (naArea ? 'Quem tem CPF ou CNPJ na matrícula já está na sua página Pessoas. ' : '') + l.ressalva, verPdf: function () { F.verPdf(); }
            };
        }
    });
})();
