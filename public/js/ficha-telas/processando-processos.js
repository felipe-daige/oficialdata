/* Processando dos processos da pessoa: cada tribunal é uma gaveta. A que está sendo consultada abre, a conferida ganha
 * etiqueta verde, e a que achou mostra quantos. Os tribunais são os que o pedido consulta de verdade. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var ARMARIOS = [['estadual', 'Justiça estadual', 9], ['federal', 'Justiça Federal', 2], ['trabalhista', 'Justiça do Trabalho', 8], ['superior', 'Superiores e militar', 2]];
    var numero = function (s) { var n = /(\d+)/.exec(s); return n ? Number(n[1]) : 0; };

    F.definir('processando-processos', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 800; this.passosDaChegada = 5; }
        valores() {
            var d = this.dados, todos = d.tribunais || [], chegou = Boolean(d.final), fim = this.acabou(), t = this.state.t, r = this.state.r;
            var abertas = todos.filter(function (x) { return x.estado === 'agora'; }), fila = todos.filter(function (x) { return x.estado === 'fila'; }), feitos = todos.length - abertas.length - fila.length;
            // A busca pergunta a poucos tribunais por vez. Sem nenhum "agora" na leitura, o próximo da fila é o que está saindo.
            if (!chegou && !abertas.length && fila.length) abertas = [fila[0]];
            var achou = todos.filter(function (x) { return x.n > 0; }), total = achou.reduce(function (s, x) { return s + x.n; }, 0);
            var gaveta = function (x) {
                var aberta = !chegou && abertas.indexOf(x) >= 0, feita = ['nada', 'achou', 'conferir', 'falhou'].indexOf(x.estado) >= 0, sem = x.estado === 'falhou' || x.estado === 'conferir';
                return {
                    sigla: x.sigla, aberta: aberta, achou: x.n && !aberta ? x.n : 0,
                    fundo: aberta ? '#3F8C66' : feita ? '#1C4D38' : '#1A4231', puxada: aberta ? 'translateY(9px) scale(1.07)' : 'none', sombra: aberta ? '0 16px 26px rgba(0,0,0,0.45)' : 'none',
                    etiqueta: x.n && !aberta ? '#FECACA' : aberta ? '#E2EC6E' : sem ? '#F3D489' : feita ? '#A7E3BF' : '#D8E1DB', tinta: '#092518', puxador: aberta ? '#E2EC6E' : '#5F8A75'
                };
            };
            var lista = chegou && (d.processos || []).length
                ? d.processos.slice(0, Math.min(4, Math.max(1, r))).map(function (p) { return { polo: p.tribunal, cor: '#B91C1C', onde: p.ano ? 'de ' + p.ano : '', nome: p.fala || p.classe, valor: p.valor || 'Valor não informado' }; })
                : achou.slice(0, 5).map(function (x) { return { polo: x.sigla, cor: '#B91C1C', onde: '', nome: x.n === 1 ? '1 processo com este documento' : x.n + ' processos com este documento', valor: 'Os detalhes vêm no fim' }; });
            var nomes = abertas.slice(0, 4).map(function (x) { return x.sigla; });
            return {
                titulo: fim ? 'Todos os arquivos conferidos' : 'Abrindo o arquivo de cada tribunal',
                fala: chegou ? (total ? (total === 1 ? '1 processo encontrado.' : total + ' processos encontrados.') : 'Nenhum processo encontrado nos tribunais consultados.')
                    : nomes.length ? 'Procurando em ' + nomes.join(', ') + '...'.slice(0, t % 4) : 'Preparando a lista de tribunais.',
                feitos: chegou ? todos.length : feitos, deQuantos: 'de ' + (todos.length || '...') + ' tribunais conferidos',
                armarios: ARMARIOS.map(function (a) {
                    var dele = todos.filter(function (x) { return x.esfera === a[0]; }).sort(function (x, y) { return numero(x.sigla) - numero(y.sigla) || x.sigla.localeCompare(y.sigla); });
                    return { nome: a[1], cols: a[2], gavetas: dele.map(gaveta) };
                }).filter(function (a) { return a.gavetas.length; }),
                processos: lista, mesa: total === 0 ? 'Encontrados' : total === 1 ? '1 processo encontrado' : total + ' processos encontrados',
                vazia: !lista.length, fim: fim, correndo: !chegou, prazo: this.prazo(), abrir: this.abrir(),
                legenda: 'Etiqueta verde: conferido, nada encontrado. Amarela: o tribunal não respondeu com certeza.'
            };
        }
    });
})();
