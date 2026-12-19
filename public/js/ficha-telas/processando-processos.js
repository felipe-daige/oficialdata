/* Processando dos processos da pessoa: cada tribunal é uma gaveta. A que está sendo consultada abre, a conferida ganha
 * etiqueta verde, e a que achou mostra quantos. Os tribunais são os que o pedido consulta de verdade.
 *
 * O molde tem duas telas com os mesmos dados (18/12/2026): os armários, no computador, e a do celular, com uma gaveta
 * grande por vez, uma casa pequena por tribunal e a bandeja do que foi achado no pé. O CSS escolhe qual aparece. */
(function () {
    'use strict';
    var F = window.FichaTela;
    // [esfera, nome, colunas no computador, colunas no celular, largura e crescimento no celular, nome curto]
    var ARMARIOS = [['estadual', 'Justiça estadual', 9, 9, '100%', 1, 'Justiça estadual'], ['federal', 'Justiça Federal', 2, 6, '190px', 2, 'Justiça Federal'], ['trabalhista', 'Justiça do Trabalho', 8, 9, '100%', 1, 'Justiça do Trabalho'], ['superior', 'Superiores e militar', 2, 3, '110px', 1, 'Outros']];
    var ESTADOS = { AC: 'do Acre', AL: 'de Alagoas', AM: 'do Amazonas', AP: 'do Amapá', BA: 'da Bahia', CE: 'do Ceará', DF: 'do Distrito Federal', ES: 'do Espírito Santo', GO: 'de Goiás', MA: 'do Maranhão', MG: 'de Minas Gerais', MS: 'de Mato Grosso do Sul', MT: 'de Mato Grosso', PA: 'do Pará', PB: 'da Paraíba', PE: 'de Pernambuco', PI: 'do Piauí', PR: 'do Paraná', RJ: 'do Rio de Janeiro', RN: 'do Rio Grande do Norte', RO: 'de Rondônia', RR: 'de Roraima', RS: 'do Rio Grande do Sul', SC: 'de Santa Catarina', SE: 'de Sergipe', SP: 'de São Paulo', TO: 'do Tocantins' };
    var SUPERIORES = { STF: 'Supremo Tribunal Federal', STJ: 'Superior Tribunal de Justiça', TST: 'Tribunal Superior do Trabalho', TSE: 'Tribunal Superior Eleitoral', STM: 'Superior Tribunal Militar' };
    var numero = function (s) { var n = /(\d+)/.exec(s); return n ? Number(n[1]) : 0; };
    // "TJSP" vira "SP" na casa e "Tribunal de Justiça de São Paulo" na gaveta da vez.
    var lerTribunal = function (x) {
        var uf = /^TJ(M)?([A-Z]{2})/.exec(x.sigla), n = numero(x.sigla);
        if (uf && ESTADOS[uf[2]]) return [uf[2], (uf[1] && x.sigla.length === 5 ? 'Justiça Militar ' : 'Tribunal de Justiça ') + ESTADOS[uf[2]]];
        if (n && x.esfera === 'trabalhista') return [String(n), 'Tribunal do Trabalho da ' + n + 'ª Região'];
        if (n && x.esfera === 'federal') return [String(n), 'Tribunal Regional Federal da ' + n + 'ª Região'];
        return [x.sigla.slice(0, 4), SUPERIORES[x.sigla] || ''];
    };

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
                    casa: lerTribunal(x)[0], salta: aberta ? 'translateY(-3px) scale(1.16)' : 'none', z: aberta ? 2 : 1,
                    casaFundo: aberta ? '#E2EC6E' : x.n ? '#F87171' : sem ? '#F3D489' : feita ? '#A7E3BF' : '#1F5440', casaTinta: aberta || feita ? '#092518' : '#CFE0D6',
                    sigla: x.sigla, aberta: aberta, achou: x.n && !aberta ? x.n : 0,
                    fundo: aberta ? '#3F8C66' : feita ? '#1C4D38' : '#1A4231', puxada: aberta ? 'translateY(9px) scale(1.07)' : 'none', sombra: aberta ? '0 16px 26px rgba(0,0,0,0.45)' : 'none',
                    etiqueta: x.n && !aberta ? '#FECACA' : aberta ? '#E2EC6E' : sem ? '#F3D489' : feita ? '#A7E3BF' : '#D8E1DB', tinta: '#092518', puxador: aberta ? '#E2EC6E' : '#5F8A75'
                };
            };
            var lista = chegou && (d.processos || []).length
                ? d.processos.slice(0, Math.min(4, Math.max(1, r))).map(function (p) { return { polo: p.tribunal, cor: '#B91C1C', onde: p.ano ? 'de ' + p.ano : '', nome: p.fala || p.classe, valor: p.valor || 'Valor não informado' }; })
                : achou.slice(0, 5).map(function (x) { return { polo: x.sigla, cor: '#B91C1C', onde: '', nome: x.n === 1 ? '1 processo com este documento' : x.n + ' processos com este documento', valor: 'Os detalhes vêm no fim' }; });
            // Celular: a gaveta da vez passa por todas as que estão abertas, e a bandeja abre sozinha no fim.
            var vez = abertas.length ? Math.floor(t / 2) % abertas.length : 0, focada = !chegou && abertas[vez], mudos = todos.filter(function (x) { return x.estado === 'falhou' || x.estado === 'conferir'; }).length;
            var aberta = total > 0 && (this.state.aberta == null ? fim : this.state.aberta), eu = this;
            var achados = chegou && (d.processos || []).length
                ? d.processos.map(function (p) { return { sigla: p.tribunal, nome: p.fala || p.classe, apoio: [p.ano ? 'Desde ' + p.ano : '', p.valor || 'Valor não informado'].filter(Boolean).join(', ') }; })
                : achou.map(function (x) { return { sigla: x.sigla, nome: x.n === 1 ? '1 processo com este documento' : x.n + ' processos com este documento', apoio: 'Os detalhes vêm no fim' }; });
            var nomes = abertas.slice(0, 4).map(function (x) { return x.sigla; });
            return {
                titulo: fim ? 'Todos os arquivos conferidos' : 'Abrindo o arquivo de cada tribunal',
                fala: chegou ? (total ? (total === 1 ? '1 processo encontrado.' : total + ' processos encontrados.') : 'Nenhum processo encontrado nos tribunais consultados.')
                    : nomes.length ? 'Procurando em ' + nomes.join(', ') + '...'.slice(0, t % 4) : 'Preparando a lista de tribunais.',
                feitos: chegou ? todos.length : feitos, deQuantos: 'de ' + (todos.length || '...') + ' tribunais conferidos',
                armarios: ARMARIOS.map(function (a) {
                    var dele = todos.filter(function (x) { return x.esfera === a[0]; }).sort(function (x, y) { return numero(x.sigla) - numero(y.sigla) || x.sigla.localeCompare(y.sigla); });
                    return { nome: a[1], cols: a[2], curto: a[6], colsCel: Math.max(1, a[0] === 'superior' ? Math.min(dele.length, a[3]) : a[3]), base: a[4], cresce: a[5], gavetas: dele.map(gaveta) };
                }).filter(function (a) { return a.gavetas.length; }),
                processos: lista, mesa: total === 0 ? 'Encontrados' : total === 1 ? '1 processo encontrado' : total + ' processos encontrados',
                vazia: !lista.length, fim: fim, correndo: !chegou, prazo: this.prazo(), abrir: this.abrir(),
                tituloCurto: fim ? 'Tudo conferido' : chegou ? 'A resposta chegou' : 'Abrindo cada tribunal', quantos: todos.length || '...', andou: (todos.length ? (chegou ? 100 : feitos / todos.length * 100) : 0) + '%',
                foco: focada ? { sigla: focada.sigla, nome: lerTribunal(focada)[1] } : chegou ? { sigla: todos.length, nome: 'tribunais conferidos' + (mudos ? ', ' + (mudos === 1 ? '1 não respondeu' : mudos + ' não responderam') : '') } : { sigla: '...', nome: 'Preparando a lista de tribunais' },
                folheia: chegou ? '' : 'folheia-cel', puxa: vez % 2 ? 'puxa-a' : 'puxa-b', frente: chegou ? '#1C4D38' : '#2F7A58',
                total: total, selo: total ? '#FDE8E8' : '#EEF2EF', seloTinta: total ? '#7F1D1D' : '#56625B', bate: total ? (total % 2 ? 'bate-a' : 'bate-b') : '',
                mesaCurta: !total ? (chegou ? 'Nenhum processo encontrado' : 'Nada encontrado até agora') : total === 1 ? 'processo encontrado' : 'processos encontrados', verbo: !total ? '' : aberta ? 'Fechar' : 'Ver',
                achados: achados, aberta: aberta, expandida: String(aberta), bandeja: aberta ? (fim ? 174 + Math.min(3, achados.length) * 88 : 84 + Math.min(3, achados.length) * 76) + 'px' : fim ? '156px' : '72px',
                alternar: function () { if (total) eu.setState({ aberta: !aberta }); },
                legenda: 'Etiqueta verde: conferido, nada encontrado. Amarela: o tribunal não respondeu com certeza.'
            };
        }
    });
})();
