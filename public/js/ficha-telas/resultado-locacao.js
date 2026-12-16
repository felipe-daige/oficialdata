/* Resultado de "Posso alugar?": a garantia escolhida muda quem assina o contrato. Uma garantia só por contrato (Lei 8.245/91,
 * art. 37). O veredito, a renda e o parecer do fiador são os do relatório. */
(function () {
    'use strict';
    var F = window.FichaTela, T = F.TOM;
    var TRACOS = ['M4 30c14-30 22-26 20-4 10-20 22-22 20-2 10-14 22-12 24 2 14-18 30-14 32 2 20-10 40-12 96-6', 'M6 26c10-24 26-24 22 0 8-12 16-12 18 0 12-22 24-18 20 2 14-14 24-12 28 0 18-12 46-10 90-4', 'M4 12c14 26 16 22 26-2 8 24 14 26 26 0 6 18 14 20 26 4 16 14 30 12 104 4', 'M8 8c-4 26 4 26 22 16 10-12 18-8 18 2 14-14 22-12 26 0 16-14 32-10 100-6'];
    var brl = function (n) { return 'R$ ' + Number(n).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var vezes = function (n) { return String(Math.round(n * 10) / 10).replace('.', ','); };

    F.definir('resultado-locacao', class extends F.Resultado {
        constructor(dados, pagina) { super(dados, pagina); this.state.g = 0; }
        pessoa(p, conta, cor, nota, extra) {
            var proc = p.temas.processos, prot = p.temas.protestos, L = function (nome, c, res) { return { nome: nome, res: res, ponto: T[c].ponto, tinta: T[c].tinta }; };
            // Sem resposta dos tribunais, não dá para dizer que não há despejo.
            var itens = [L('Ação de despejo', conta.despejos ? 'consta' : proc[0] === 'cinza' ? 'cinza' : 'verde', conta.despejos ? String(conta.despejos) : proc[0] === 'cinza' ? proc[1] : 'Nada encontrado'), L('Processos', proc[0], proc[1]), L('Protestos', prot[0], prot[1])];
            if (conta.score !== null && conta.score !== undefined) itens.push(L('Score de crédito', 'info', conta.score + (conta.score_faixa ? ', ' + String(conta.score_faixa).toLowerCase() : '')));
            if (p.semResposta) itens.push(L('Consultas sem resposta', 'cinza', String(p.semResposta)));
            p.achados.slice(0, 3).forEach(function (a) { itens.push(L(a.rotulo, 'consta', 'Consta')); });
            return { ini: p.iniciais, nome: p.nome, papel: p.papel, nota: nota, fundoNota: T[cor] ? T[cor].fundo : T.cinza.fundo, tintaNota: T[cor] ? T[cor].tinta : T.cinza.tinta, forca: 1, itens: itens.concat(extra.map(function (x) { return L(x[0], x[1], x[2]); })) };
        }
        valores() {
            var eu = this, d = this.dados, s = this.state, cor = d.semaforo, nome = (d.nome || 'esta pessoa').split(' ')[0], f = d.parecerFiador, cf = d.contaFiador || {}, inq = d.inquilino || {}, nomeF = d.fiador;
            var caucao = d.aluguel ? ' de até ' + brl(d.aluguel * 3) : '', base = [['Você', 'Dono ou imobiliária', 0], [d.nome || 'Inquilino', 'Inquilino', 1]], opcoes = [];
            var motivos = d.motivos.map(function (m) { return m.texto.replace(/\.$/, ''); }).slice(0, 2).join('. ');
            if (f) {
                var assina = base.concat([[nomeF || 'Fiador', 'Fiador', 2]]);
                if (cf.conjuge_nome) assina.push([cf.conjuge_nome, 'Cônjuge do fiador, não esqueça', 3]);
                (cf.outros_donos || []).slice(0, 3).forEach(function (x) { assina.push([x, 'Também é dono do imóvel', 3]); });
                opcoes.push(['Com o fiador', f.cor === 'vermelho' ? 'Este fiador não serve como garantia' : (cor === 'vermelho' ? 'Alto risco: compare antes de aceitar o fiador' : 'Dá para alugar para ' + nome + ' com o fiador'),
                    (d.garantia || f.rotulo || '') + (cf.conjuge_nome ? ' O fiador é casado: sem a assinatura do cônjuge, a fiança pode cair.' : ''), 'fiança de ' + assina.slice(2).map(function (a) { return a[0]; }).join(' e '), assina]);
            }
            opcoes.push(['Seguro-fiança ou caução', cor === 'vermelho' ? 'Alto risco: só com garantia forte' : 'Dá para alugar para ' + nome + ' com seguro-fiança ou caução', (cor === 'verde' ? '' : motivos ? motivos + '. ' : '') + 'Na caução em dinheiro, o limite é de 3 aluguéis' + (d.aluguel ? ': ' + brl(d.aluguel * 3) : '') + '. No seguro, a seguradora analisa e emite a apólice.', 'seguro-fiança ou caução' + caucao, base]);
            opcoes.push(['Sem garantia', cor === 'verde' ? 'Dá para alugar para ' + nome + ' mesmo sem garantia' : 'Sem garantia, não recomendamos', cor === 'verde' ? 'Nada que desaconselhe nas bases consultadas. Sem garantia, o contrato pode prever o aluguel pago adiantado, até o sexto dia útil do mês.' : (motivos || d.rotulo || '') + '.', 'nenhuma, com pagamento adiantado', base]);
            var g = opcoes[Math.min(s.g, opcoes.length - 1)], cobre = Number(inq.cobre) || 0, nB = Math.min(6, Math.max(4, Math.ceil(cobre)));
            var comFiador = f && s.g === 0;
            var pessoas = d.pessoas.map(function (p) {
                var ehF = p.chave === 'fiador', conta = (ehF ? cf : inq) || {}, r = ehF ? { verde: 'Serve', amarelo: 'Com ressalva', vermelho: 'Não serve' }[(f || {}).cor] : { verde: 'Aprovado', amarelo: 'Com garantia', vermelho: 'Alto risco' }[cor];
                var extra = ehF ? (f.motivos || []).slice(0, 4).map(function (m) { return [m.texto, m.cor === 'vermelho' ? 'consta' : 'amarelo', 'Veja']; }).concat(cf.conjuge_nome ? [['Estado civil', 'amarelo', 'Casado com ' + cf.conjuge_nome]] : []) : [];
                var x = eu.pessoa(p, conta, ehF ? (f || {}).cor : cor, r || 'Conferido', extra);
                if (ehF) { x.forca = comFiador ? 1 : 0.5; x.papel = comFiador ? 'Fiador' : 'Fiador, fora desta opção'; }
                return x;
            });
            return {
                titulo: g[1], texto: g[2], clausula: g[3], aluguel: d.aluguel ? brl(d.aluguel) : 'valor combinado', quantos: 'Quem assina: ' + g[4].length + ' pessoas',
                garantias: opcoes.map(function (x, n) { var a = g === x; return { nome: x[0], atual: a, escolher: function () { eu.setState({ g: n }); }, fundo: a ? '#E2EC6E' : 'transparent', borda: a ? '#E2EC6E' : '#3B6B53', tinta: a ? '#092518' : '#FAFDFA' }; }),
                assinaturas: g[4].map(function (a) { return { nome: a[0], papel: a[1], traco: TRACOS[a[2]], cor: a[2] === 3 ? '#B45309' : '#56625B', peso: a[2] === 3 ? 800 : 500 }; }),
                temRenda: cobre > 0, rendaTitulo: 'A renda estimada paga ' + vezes(cobre) + (cobre >= 2 ? ' aluguéis' : ' aluguel'), rendaTexto: inq.renda_texto ? 'Renda estimada: ' + (/R\$/.test(inq.renda_texto) ? '' : 'R$ ') + inq.renda_texto + ' por mês' : '', rendaAlt: 'Renda de ' + vezes(cobre) + ' vezes o aluguel; o recomendado é 3',
                nBlocos: nB, minimo: 'calc(' + 3 / nB * 100 + '% - 4px)',
                blocos: Array.from({ length: nB }, function (_, i) { var w = Math.max(0, Math.min(1, cobre - i)) * 100; return { nome: i === 0 ? 'aluguel' : w > 45 ? 'sobra' : '', w: w + '%', cor: i === 0 ? '#10422E' : '#86CFA6', tinta: i === 0 ? '#E2EC6E' : '#092518' }; }),
                pessoas: pessoas, consultado: 'Consultado em ' + (d.pronta || '').replace(/^pront[ao] em /, '') + '.'
            };
        }
    });
})();
