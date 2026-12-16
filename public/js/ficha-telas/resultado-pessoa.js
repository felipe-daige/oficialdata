/* Resultado dos processos de uma pessoa: onde procuramos, o que isso muda para quem vai comprar, alugar ou aceitar como
 * fiador, e cada processo. A busca por documento não diz quem cobra e quem é cobrado: a tela não afirma, pergunta. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var ARMARIOS = [['estadual', 'Justiça estadual', 9], ['federal', 'Federal', 2], ['trabalhista', 'Justiça do Trabalho', 9], ['superior', 'Superiores e militar', 2]];
    var brl = function (n) { return 'R$ ' + n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var curta = function (t) { return t.esfera === 'estadual' && t.ufs.length === 1 ? t.ufs[0] : /^TR[FT](\d+)$/.test(t.sigla) ? t.sigla.slice(3) + 'ª' : t.sigla.replace(/^TJM/, 'M '); };

    F.definir('resultado-pessoa', class extends F.Resultado {
        constructor(dados, pagina) { super(dados, pagina); this.state.papel = 0; this.state.aberto = 0; this.state.ver = 8; }
        valores() {
            var eu = this, d = this.dados, s = this.state, proc = d.processos, n = proc.length, primeiro = d.curto || d.pessoa.nome.split(' ')[0], trib = d.tribunais || [];
            var soma = proc.reduce(function (t, p) { return t + p.n; }, 0), maior = proc.reduce(function (m, p) { return Math.max(m, p.n); }, 0), comValor = proc.filter(function (p) { return p.n > 0; }).length;
            var despejo = proc.filter(function (p) { return /despejo/i.test(p.classe); }).length, achou = trib.filter(function (t) { return t.n > 0; }), sem = trib.filter(function (t) { return t.estado === 'falhou' || t.estado === 'conferir'; }).length;
            var quantos = n === 1 ? 'do processo' : 'dos ' + n + ' processos', certidao = 'Certidão de objeto e pé ' + quantos + ': diz quem cobra, quanto falta e se há penhora.';
            var papeis = n ? [
                ['Comprar desta pessoa', 'Se algum processo for cobrança contra ' + primeiro + ', o credor pode pedir a penhora do imóvel à venda. Descubra antes de pagar o sinal.', [certidao, 'Matrícula atualizada do imóvel que ' + primeiro + ' vende.', 'Comprovante de acordo, se a dívida já foi negociada.']],
                ['Alugar para esta pessoa', despejo ? 'Atenção: há ' + (despejo === 1 ? 'uma ação' : despejo + ' ações') + ' de despejo na lista. Veja se ' + primeiro + ' era inquilino.' : 'Não achamos ação de despejo na lista. Com processo em aberto, peça garantia.', ['Comprovante de renda dos últimos 3 meses.', 'Uma garantia só: fiador, seguro-fiança ou caução.', certidao]],
                ['Aceitar como fiador', 'Processo de cobrança contra o fiador disputa os mesmos bens que garantiriam o aluguel.', ['Matrícula do imóvel oferecido na fiança.', certidao, 'Assinatura do cônjuge, se for casado.']]
            ] : [
                ['Comprar desta pessoa', 'Nenhum processo nos tribunais consultados. Falta olhar a matrícula do imóvel.', ['Matrícula atualizada do imóvel que ' + primeiro + ' vende.', 'Certidão de casamento, se for casado.']],
                ['Alugar para esta pessoa', 'Nenhum processo nos tribunais consultados, nem ação de despejo. Falta conferir a renda.', ['Comprovante de renda dos últimos 3 meses.', 'Uma garantia só: fiador, seguro-fiança ou caução.']],
                ['Aceitar como fiador', 'Nenhum processo nos tribunais consultados. Falta ver se o imóvel oferecido é mesmo da pessoa.', ['Matrícula do imóvel oferecido na fiança.', 'Assinatura do cônjuge, se for casado.']]
            ];
            var atual = papeis[s.papel], base = location.pathname.indexOf('/app/') === 0 ? '/app/certidoes/' : '/documentos/';
            var gaveta = function (t) { return { uf: curta(t), classe: t.n ? 'puxa' : '', z: t.n ? 2 : 1, fundo: t.n ? '#F87171' : t.estado === 'nada' ? '#A7E3BF' : '#F3D489', tinta: t.n ? '#3B0A0A' : '#092518' }; };
            return {
                primeiro: primeiro, nenhum: n === 0,
                titulo: n === 0 ? 'Nenhum processo com o nome de ' + primeiro : (n === 1 ? 'Há 1 processo' : 'Há ' + n + ' processos') + ' com o nome de ' + primeiro,
                apoio: n === 0 ? 'Procuramos pelo documento nos tribunais abaixo.' : (comValor ? (comValor === n ? 'Somam ' : comValor + ' deles somam ') + brl(soma) + '. ' : 'Os tribunais não informaram valores. ') + (despejo ? 'Há ação de despejo na lista.' : 'Não achamos ação de despejo.'),
                armarios: ARMARIOS.map(function (a) { return { nome: a[1], cols: a[2], gavetas: trib.filter(function (t) { return t.esfera === a[0]; }).sort(function (x, y) { return (parseInt(curta(x), 10) || 0) - (parseInt(curta(y), 10) || 0) || x.sigla.localeCompare(y.sigla); }).map(gaveta) }; }).filter(function (a) { return a.gavetas.length; }),
                onde: trib.length + ' tribunais, ' + (d.pronta || '') + '. ' + (achou.length ? 'Responderam com processo: ' + achou.slice(0, 5).map(function (t) { return t.sigla; }).join(', ') + '.' : 'Nenhum respondeu com processo.') + (sem ? ' Em amarelo, ' + (sem === 1 ? '1 tribunal que não respondeu' : sem + ' tribunais que não responderam') + ' com certeza.' : ''),
                ondeAlt: trib.length + ' tribunais consultados; com processo: ' + (achou.map(function (t) { return t.sigla; }).join(', ') || 'nenhum'),
                papeis: papeis.map(function (x, i) { var a = s.papel === i; return { nome: x[0], atual: a, escolher: function () { eu.setState({ papel: i, copiado: false }); }, fundo: a ? '#E2EC6E' : 'transparent', borda: a ? '#E2EC6E' : '#3B6B53', tinta: a ? '#092518' : '#FAFDFA' }; }),
                leitura: atual[1], pedir: atual[2], rotuloCopiar: s.copiado ? 'Copiado' : 'Copiar como mensagem',
                copiar: function () {
                    var texto = 'Olá, ' + primeiro + '! Para seguir com o negócio, preciso destes documentos:\n' + atual[2].map(function (x) { return '• ' + x.split(':')[0].replace(/\.$/, ''); }).join('\n');
                    if (navigator.clipboard) navigator.clipboard.writeText(texto).then(function () { eu.setState({ copiado: true }); });
                },
                tituloLista: n > 1 ? (comValor ? 'Os processos, do maior ao menor' : 'Os processos') : 'O que encontramos',
                processos: proc.slice(0, s.ver).map(function (p, i) {
                    var aberto = s.aberto === i;
                    return { polo: p.tribunal, aba: /despejo|execu|cobran|monit|busca e apre|cumprimento/i.test(p.classe) ? '#C2271F' : '#33443B', titulo: p.fala || p.classe, valor: p.valor || '', tamanho: p.n && maior ? Math.max(3, p.n / maior * 100) + '%' : '0%', resumo: [p.ano ? 'Aberto em ' + p.ano : null, p.tribunal, p.valor ? null : 'valor não informado'].filter(Boolean).join(', '),
                        dados: [['Tipo', p.classe], ['Número', p.numero], ['Aberto em', p.distribuicao || p.ano || 'Não informado'], ['Valor', p.valor || 'Não informado']].map(function (x) { return { a: x[0], b: x[1] }; }),
                        falta: 'A busca diz que o documento aparece no processo, não de que lado. A certidão de objeto e pé, pedida no fórum, diz quem cobra, quem é cobrado e em que pé está.',
                        aberto: aberto, abrir: function () { eu.setState({ aberto: aberto ? -1 : i }); } };
                }),
                mais: n > s.ver ? 'Ver mais ' + Math.min(20, n - s.ver) + ' de ' + n : '', verMais: function () { eu.setState({ ver: s.ver + 20 }); },
                faltam: [['Protestos em cartório', 'protestos'], ['Certidão trabalhista', 'certidao-trabalhista'], ['Débitos com a Receita', 'debitos-federais'], ['Imóveis em um estado', 'pesquisa-previa']].map(function (x) { return { nome: x[0], url: base + x[1] + '/pedir' }; })
            };
        }
    });
})();
