/* Processando dos relatórios: o sinal (Posso comprar? e Pronto para anunciar), a pasta do tabelião (Kit) e as duas pessoas
 * (Posso alugar?). As perguntas e as consultas vêm do servidor; aqui só se desenha. A resposta de cada pergunta aparece na
 * chegada, uma a uma, e o sinal acende por último. */
(function () {
    'use strict';
    var F = window.FichaTela, P = F.PAPEL;

    class Montagem extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 700; this.passosDaChegada = (dados.perguntas || []).length; }
        recebe(dados) { super.recebe(dados); this.passosDaChegada = (this.dados.perguntas || []).length; }
        comum() {
            var d = this.dados, r = this.state.r, perguntas = d.perguntas || [], fim = this.acabou(), fita = d.fita || [];
            // Na chegada a pergunta espera a vez dela.
            var vez = function (n) { return d.final ? n < r : perguntas[n].estado === 'respondida'; };
            var final = Object.assign({}, P[(d.final || {}).tom] || P.info, { frase: (d.final || {}).frase, botao: (d.final || {}).botao });
            return {
                fim: fim, andando: !fim, abrir: this.abrir(), final: final, vez: vez,
                linhas: perguntas.map(function (q, n) {
                    var ok = vez(n);
                    return Object.assign({ pergunta: q.pergunta, onde: d.final ? 'chegou, abrindo' : q.onde, resposta: q.resposta, respondida: ok, correndo: !ok, tintaPergunta: ok ? '#1C2A22' : '#56625B',
                        risco: n === perguntas.length - 1 ? '0' : '1px dashed #DADFDB' }, P[q.cor] || P.cinza);
                }),
                fita: (fita.length ? fita : Array.from({ length: 24 }, function () { return { e: d.final ? 'feita' : 'fila' }; }))
                    .map(function (c) { return { cor: c.e === 'feita' ? (c.a ? '#F59E0B' : '#E2EC6E') : c.e === 'agora' ? '#3F8C66' : c.e === 'falhou' ? '#5E6963' : '#1E4433' }; })
            };
        }
        quantas(unidade) {
            var d = this.dados;
            return d.final ? 'Chegou tudo.' : d.total ? d.respondidas + ' de ' + d.total + ' ' + unidade + '.' : 'Pedido recebido.';
        }
    }

    F.definir('processando-relatorio', class extends Montagem {
        valores() {
            var d = this.dados, c = this.comum(), tom = (d.final || {}).tom, qual = { vermelho: 0, amarelo: 1, consta: 1, info: 1, verde: 2 }[tom];
            return Object.assign(c, {
                titulo: { anunciar: 'Este imóvel está pronto para anunciar?', vigia: 'Fazendo a primeira consulta da vigia' }[d.modo] || 'Posso comprar este imóvel?',
                sub: [d.titulo, d.onde].filter(Boolean).join(' · '), aba: String(d.ficha).toUpperCase(),
                responderam: this.quantas('consultas responderam'), espera: !d.final && d.perguntas.some(function (q) { return /cartório/.test(q.onde); }) ? 'A matrícula depende do cartório.' : '',
                legenda: c.fim ? ['Acendeu: pare e confira.', 'Acendeu: atenção.', 'Acendeu: sem apontamentos.'][qual] : 'O sinal só acende quando a última resposta chegar.',
                luzes: ['#EF4444', '#F59E0B', '#22C55E'].map(function (cor, n) {
                    var acesa = c.fim && n === qual;
                    return { cor: cor, classe: c.fim ? '' : 'espia', atraso: n * 0.9 + 's', forca: c.fim ? (acesa ? 1 : 0.1) : 0.16, brilho: acesa ? '0 0 70px 14px ' + cor + '88' : 'none' };
                })
            });
        }
    });

    var CURTOS = [[/inteiro teor|matr[ií]cula/i, 'MATRÍCULA'], [/iptu/i, 'IPTU'], [/trabalh|cndt/i, 'TRABALHISTA'], [/c[ií]vel/i, 'CÍVEL'], [/fal[eê]ncia/i, 'FALÊNCIA'], [/criminal/i, 'CRIMINAL'],
        [/federal|trf/i, 'FEDERAL'], [/protesto/i, 'PROTESTOS'], [/estadual|sefaz/i, 'ESTADUAL'], [/fgts/i, 'FGTS']];
    F.definir('processando-kit', class extends Montagem {
        valores() {
            var d = this.dados, c = this.comum(), n = c.linhas.length;
            var emitida = function (i) { var q = d.perguntas[i]; return c.vez(i) && q.cor === 'verde'; };
            return Object.assign(c, {
                titulo: c.fim ? 'A pasta do tabelião está pronta' : 'Juntando a pasta do tabelião', sub: [d.titulo, d.onde].filter(Boolean).join(' · '), aba: String(d.ficha).toUpperCase(), pasta: d.titulo,
                responderam: this.quantas('certidões responderam'), espera: d.final || c.vez(0) ? '' : 'O inteiro teor costuma sair em até 1 dia útil.', quantos: n,
                naPasta: c.linhas.filter(function (_, i) { return emitida(i); }).length,
                papeis: c.linhas.slice(0, 7).map(function (l, i) {
                    var curto = CURTOS.find(function (x) { return x[0].test(l.pergunta); }), ok = emitida(i);
                    return { nome: curto ? curto[1] : 'CERTIDÃO', x: 10 + i * 22 + 'px', visivel: ok ? 1 : 0,
                        lugar: ok ? 'translateY(' + [-16, -4, -22, -8, -18, -2, -12][i] + 'px) rotate(' + [-5, 3, -2, 4, -3, 5, -1][i] + 'deg)' : 'translateY(-190px) rotate(14deg)' };
                })
            });
        }
    });

    F.definir('processando-locacao', class extends Montagem {
        valores() {
            var d = this.dados, c = this.comum(), primeiro = (d.nome || '').split(' ')[0];
            var pessoas = [{ nome: d.nome || 'Quem vai alugar', papel: 'Inquilino', dono: 'inquilino' }].concat(d.fiador ? [{ nome: d.fiador, papel: 'Fiador', dono: 'fiador' }] : []);
            return Object.assign(c, {
                titulo: primeiro ? 'Posso alugar para ' + primeiro + '?' : 'Posso alugar para esta pessoa?', sub: d.fiador ? 'Fiador: ' + d.fiador : d.titulo, aba: String(d.ficha).toUpperCase(),
                responderam: this.quantas('consultas responderam'), espera: d.final || !d.fiador ? '' : 'A matrícula do fiador depende do cartório.',
                dupla: pessoas.map(function (p) {
                    var minhas = d.perguntas.map(function (q, i) { return q.dono === p.dono ? i : -1; }).filter(function (i) { return i >= 0; });
                    var ok = minhas.filter(c.vez).length, tudo = ok === minhas.length;
                    return { ini: F.iniciais(p.nome), nome: p.nome, papel: p.papel + (tudo ? ', tudo conferido' : ', ' + ok + ' de ' + minhas.length), alt: p.nome + ', ' + ok + ' de ' + minhas.length + ' respostas',
                        cor: tudo ? '#86EFAC' : '#E2EC6E', arco: (minhas.length ? ok / minhas.length * 527.8 : 0).toFixed(1) + ' 527.8' };
                })
            });
        }
    });
})();
