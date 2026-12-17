/* Resultado dos processos de uma pessoa (17/12/2026). O título responde quantos tribunais responderam e o que acharam; os que
 * não responderam vêm nomeados, com o valor que voltou para a conta; os processos ficam em "Cobranças" e "Outros", com o lado
 * da pessoa só quando o tribunal diz; "Onde procuramos" mostra cada justiça. A lateral troca o que pedir para comprar, alugar
 * ou aceitar como fiador, e empresa não recebe pedido de certidão de casamento. Pedido antigo, sem as chaves novas, abre igual. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var JUSTICAS = [['estadual', 'Justiça estadual', 'tribunal', 'tribunais'], ['federal', 'Justiça Federal', 'região', 'regiões'], ['trabalhista', 'Justiça do Trabalho', 'região', 'regiões'], ['superior', 'Superiores e militar', 'tribunal', 'tribunais']];
    var PREFIXO = { estadual: '', federal: 'Federal: ', trabalhista: 'Trabalho: ', superior: 'Superiores: ' };
    var COBRANCA = /despejo|execu|cobran|monit|busca e apre|cumprimento/i;
    var LADO = { cobrado: ['É quem está sendo cobrado', 'vermelho'], processado: ['É quem está sendo processado', 'amarelo'], autor: ['É quem entrou com a ação', 'info'] };
    var brl = function (n) { return 'R$ ' + n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var plural = function (n, um, varios) { return n + ' ' + (n === 1 ? um : varios); };
    var juntar = function (xs) { return xs.length > 1 ? xs.slice(0, -1).join(', ') + ' e ' + xs[xs.length - 1] : (xs[0] || ''); };
    var semResposta = function (t) { return t.estado === 'falhou' || t.estado === 'conferir'; };
    var comProcesso = function (t) { return !semResposta(t) && (t.estado === 'achou' || t.n > 0); };
    var nadaConsta = function (t) { return t.estado === 'nada' && !(t.n > 0); };
    var curta = function (t) { var ufs = t.ufs || []; return t.esfera === 'estadual' && ufs.length === 1 ? ufs[0] : /^TR[FT](\d+)$/.test(t.sigla) ? t.sigla.slice(3) + 'ª' : String(t.sigla || '').replace(/^TJM/, 'M '); };
    var marca = function (icone) { var i = {}; i[icone] = true; return i; };
    var tom = function (cor) { return F.TOM[cor]; };
    var CHIP = {
        com: ['Com processo', 'vermelho-f', 'vermelho', '2px solid var(--t-vermelho-p)'],
        sem: ['Não respondeu', 'amarelo-f', 'amarelo', '2px solid var(--t-amarelo-p)'],
        nada: ['Nada consta', 'verde-f', 'verde', '1px solid var(--t-verde-b)'],
        outro: ['Sem resultado', 'cinza', 'texto', '1px solid var(--t-pauta)']
    };
    var tipoChip = function (t) { return comProcesso(t) ? 'com' : semResposta(t) ? 'sem' : nadaConsta(t) ? 'nada' : 'outro'; };

    F.definir('resultado-pessoa', class extends F.Resultado {
        constructor(dados, pagina) { super(dados, pagina); this.state.papel = 0; this.state.ver = 8; this.state.chips = false; }
        async reconsultar() {
            if (this.state.enviando) return;
            var chave = this.state.cotacao?.confirmacao;
            this.setState({ enviando: true, erro: '' });
            try {
                var resposta = await fetch(this.dados.reconsultar, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: JSON.stringify(chave ? { confirmacao: chave, aceite_termos: true } : {})
                });
                var dados = await resposta.json();
                if (dados.url) { location.assign(dados.url); return; }
                if (!resposta.ok || !dados.confirmacao) throw new Error(dados.erro || 'Não conseguimos conferir o pedido. Atualize a página.');
                this.setState({ cotacao: dados, enviando: false });
            } catch (e) {
                this.setState({ cotacao: null, enviando: false, erro: e instanceof SyntaxError || e instanceof TypeError ? 'Confira sua conexão e tente novamente.' : e.message });
            }
        }
        valores() {
            var eu = this, d = this.dados, s = this.state, pessoa = d.pessoa || {}, pj = Boolean(pessoa.pj), proc = d.processos || [], n = proc.length, trib = d.tribunais || [];
            var nome = pessoa.nome || d.nome || 'Nome não informado', primeiro = d.curto || nome.split(' ')[0], quem = pj ? 'a empresa' : primeiro;
            var c = d.contagem || { total: trib.length, sem: trib.filter(semResposta).length, com: trib.filter(comProcesso).length, nada: trib.filter(function (t) { return !semResposta(t) && !comProcesso(t) && t.estado === 'nada'; }).length };
            var faltaram = d.faltaram || trib.filter(semResposta).map(function (t) { return { sigla: t.sigla, nome: t.sigla }; });
            var devolvido = Number(d.devolvido) || 0;

            // Processos: cobranças primeiro; o lado só quando o tribunal diz.
            var todos = proc.map(function (p) { return { p: p, cob: p.cobranca != null ? Boolean(p.cobranca) : COBRANCA.test(p.classe || '') }; });
            var cobrancas = todos.filter(function (x) { return x.cob; }), despejo = proc.filter(function (p) { return /despejo/i.test(p.classe || ''); }).length;
            var somaCob = cobrancas.reduce(function (t, x) { return t + (x.p.n || 0); }, 0), soma = proc.reduce(function (t, p) { return t + (p.n || 0); }, 0), comValor = proc.filter(function (p) { return p.n > 0; }).length;
            var siglasCom = trib.filter(comProcesso).map(function (t) { return t.sigla; }), daLista = proc.map(function (p) { return p.tribunal; }).filter(function (t, i, xs) { return t && xs.indexOf(t) === i; });
            var com = c.com || daLista.length, so = com === 1 ? (siglasCom[0] || daLista[0] || null) : null;

            var titulo, apoio = '';
            if (n) {
                titulo = so ? (n === 1 ? '1 processo, no ' + so : n + ' processos, todos no ' + so) : plural(n, 'processo', 'processos') + (com > 1 ? ' em ' + com + ' tribunais' : '');
                var cob = cobrancas.length;
                apoio = (cob ? (cob === n ? (n === 1 ? 'É cobrança' : 'Os ' + n + ' são cobrança') : (cob === 1 ? '1 é cobrança' : cob + ' são cobrança')) + (somaCob ? (cob === 1 ? ', de ' : ' e somam ') + brl(somaCob) : '') + '. '
                    : comValor ? (comValor === n ? (n === 1 ? 'Valor de ' : 'Somam ') : comValor + ' deles somam ') + brl(soma) + '. ' : 'Os tribunais não informaram valores. ')
                    + (despejo ? 'Há ação de despejo na lista.' : 'Nenhuma ação de despejo.');
            } else if (!c.total) {
                titulo = 'Nenhum processo encontrado';
                apoio = 'Procuramos pelo ' + (pj ? 'CNPJ' : 'CPF') + ' nos tribunais.';
            } else if (!c.nada && !c.com) {
                titulo = 'Nenhum tribunal respondeu';
                apoio = 'Isso não quer dizer que há processo, só que não deu para ver.';
            } else if (!c.sem) {
                titulo = c.total === 1 ? 'Nenhum processo no ' + trib[0].sigla : 'Nenhum processo nos ' + c.total + ' tribunais';
                apoio = 'Procuramos pelo ' + (pj ? 'CNPJ' : 'CPF') + ' e todos responderam.';
            } else {
                titulo = 'Nenhum processo em ' + c.nada + ' de ' + c.total + ' tribunais';
                apoio = (c.sem === 1 ? 'O outro não respondeu.' : 'Os outros ' + c.sem + ' não responderam.') + ' Isso não quer dizer que há processo, só que não deu para ver.';
            }
            var nenhumRespondeu = !n && c.total > 0 && !c.nada && !c.com;

            var etiqueta = function (texto, cor, icone) { var t = cor ? tom(cor) : null; return { t: texto, fundo: t ? t.fundo : 'var(--t-folha)', borda: t ? t.borda : 'var(--t-pauta)', tinta: t ? t.tinta : 'var(--t-tinta)', i: marca(icone) }; };
            var etiquetas = [
                c.total ? etiqueta(plural(c.total, 'tribunal consultado', 'tribunais consultados'), null, 'balanca') : null,
                n ? etiqueta(so ? plural(n, 'processo', 'processos') + ' no ' + so : com > 1 ? com + ' tribunais com processo' : plural(n, 'processo encontrado', 'processos encontrados'), 'vermelho', 'triangulo') : null,
                c.nada ? etiqueta(c.nada + ' nada consta', 'verde', 'certo') : null,
                c.sem ? etiqueta(c.sem + ' sem resposta', 'amarelo', 'alerta') : null,
                devolvido > 0 ? etiqueta(brl(devolvido) + ' devolvidos', null, 'dinheiro') : null
            ].filter(Boolean);

            // Os que não responderam, em linguagem de gente: estados por extenso, depois federal, trabalho e superiores.
            var esferaDe = {};
            trib.forEach(function (t) { esferaDe[t.sigla] = t.esfera; });
            var porEsfera = { estadual: [], federal: [], trabalhista: [], superior: [] };
            faltaram.forEach(function (f) { (porEsfera[esferaDe[f.sigla]] || porEsfera.superior).push(f.nome || f.sigla); });
            var sem = c.sem || faltaram.length;
            var naConta = location.pathname.startsWith('/app/pedido/');
            var repetir = naConta && d.reconsultar && !d.novoPedido;
            var cotacao = s.cotacao, custo = '';
            if (cotacao) {
                custo = 'Novo pedido só das fontes disponíveis que falharam. Total de ' + cotacao.total + '. ';
                if (!cotacao.pix) custo += 'O valor sairá da sua conta.';
                else if (cotacao.da_conta) custo += cotacao.da_conta + ' da conta. ';
                if (cotacao.pix) custo += 'Pix de ' + cotacao.pix + '.' + (cotacao.minimo ? ' O excedente fica no saldo.' : '');
            }
            var aviso = faltaram.length ? {
                titulo: sem === 1 ? '1 tribunal não respondeu' : sem + ' tribunais não responderam',
                frases: Object.keys(porEsfera).filter(function (e) { return porEsfera[e].length; }).map(function (e) { return PREFIXO[e] + juntar(porEsfera[e]) + '.'; }),
                devolvido: devolvido > 0 ? brl(devolvido) + (sem === 1 ? ' desse tribunal voltou para a sua conta.' : ' desses tribunais voltaram para a sua conta.') : ''
            } : devolvido && (repetir || d.novoPedido) ? { titulo: 'Consulta parcial', frases: ['Algumas fontes ficaram sem resposta.'], devolvido: brl(devolvido) + ' devolvidos à sua conta.' } : null;

            var ordem = cobrancas.concat(todos.filter(function (x) { return !x.cob; })), vistos = ordem.slice(0, s.ver);
            var cartao = function (x) {
                var p = x.p, lado = LADO[p.lado] || ['Lado não informado', 'cinza'], tl = tom(lado[1]), aberto = p.distribuicao || p.ano;
                return { titulo: p.fala || p.classe || 'Processo', classe: p.fala && p.classe && p.fala !== p.classe ? p.classe : '',
                    valor: p.valor || 'Valor não informado', valorTam: p.valor ? '19px' : '15px', valorPeso: p.valor ? '800' : '600', valorCor: p.valor ? 'var(--t-tinta)' : 'var(--t-suave)',
                    lado: lado[0], ladoFundo: tl.fundo, ladoTinta: tl.tinta, onde: [p.tribunal, p.local].filter(Boolean).join(' · '), aberto: aberto ? 'Aberto em ' + aberto : '', numero: p.numero || '',
                    iconeFundo: x.cob ? 'var(--t-vermelho-f)' : 'var(--t-cinza)', iconeTinta: x.cob ? 'var(--t-vermelho)' : 'var(--t-texto)' };
            };
            var grupos = [[true, 'Cobranças', 'vermelho'], [false, cobrancas.length ? 'Outros' : 'Processos', 'cinza']].map(function (g) {
                return { nome: g[1], n: todos.filter(function (x) { return x.cob === g[0]; }).length, fundo: tom(g[2]).fundo, tinta: tom(g[2]).tinta, itens: vistos.filter(function (x) { return x.cob === g[0]; }).map(cartao) };
            }).filter(function (g) { return g.itens.length; });

            // Onde procuramos: uma linha por justiça. Sem processo, as siglas ficam à vista; com processo, atrás de um botão.
            var chips = !n || s.chips;
            var pilula = function (texto, cor) { return { t: texto, fundo: tom(cor).fundo, tinta: tom(cor).tinta }; };
            var justicas = JUSTICAS.map(function (j) {
                var ts = trib.filter(function (t) { return (JUSTICAS.some(function (x) { return x[0] === t.esfera; }) ? t.esfera : 'superior') === j[0]; })
                    .sort(function (x, y) { return (parseInt(curta(x), 10) || 0) - (parseInt(curta(y), 10) || 0) || String(x.sigla).localeCompare(String(y.sigla)); });
                if (!ts.length) return null;
                var um = function (t) { return j[0] === 'estadual' ? curta(t) : t.sigla; };
                var achou = ts.filter(comProcesso), faltou = ts.filter(semResposta), nada = ts.filter(function (t) { return tipoChip(t) === 'nada'; });
                return { nome: j[1], total: plural(ts.length, j[2], j[3]),
                    pilulas: [achou.length ? pilula((achou.length === 1 ? um(achou[0]) : achou.length) + ' com processo', 'vermelho') : null, nada.length ? pilula(nada.length + ' nada consta', 'verde') : null,
                        faltou.length ? pilula((faltou.length === 1 ? um(faltou[0]) : faltou.length) + ' sem resposta', 'amarelo') : null].filter(Boolean),
                    chips: ts.map(function (t) { var k = CHIP[tipoChip(t)]; return { s: curta(t), dica: t.sigla + ': ' + k[0].toLowerCase(), leitor: ', ' + t.sigla + ', ' + k[0].toLowerCase(), fundo: 'var(--t-' + k[1] + ')', tinta: 'var(--t-' + k[2] + ')', borda: k[3] }; }) };
            }).filter(Boolean);
            var legenda = [['com', c.com], ['nada', c.nada], ['sem', c.sem]].filter(function (x) { return x[1] > 0; }).map(function (x) { var k = CHIP[x[0]]; return { t: k[0], fundo: 'var(--t-' + k[1] + ')', borda: k[3] }; });

            // E agora? Os textos de antes; empresa troca casamento e cônjuge por contrato social e quem assina.
            var quantos = n === 1 ? 'do processo' : 'dos ' + n + ' processos', certidao = 'Certidão de objeto e pé ' + quantos + ': diz quem cobra, quanto falta e se há penhora.';
            var onde = c.sem ? 'nos tribunais que responderam' : 'nos tribunais consultados', semVer = 'Os tribunais não responderam: ainda não dá para dizer se há processo.';
            var garantia = 'Uma garantia só: fiador, seguro-fiança ou caução.', renda = pj ? 'Faturamento ou balanço recente.' : 'Comprovante de renda dos últimos 3 meses.';
            var contrato = 'Contrato social e a última alteração.', assina = 'Documento de quem assina pela empresa.', imovel = 'Matrícula atualizada do imóvel que ' + quem + ' vende.';
            var papeis = n ? [
                ['Comprar', 'Se algum processo for cobrança contra ' + quem + ', o credor pode pedir a penhora do imóvel à venda. Descubra antes de pagar o sinal.', [certidao, imovel, pj ? contrato : 'Comprovante de acordo, se a dívida já foi negociada.']],
                ['Alugar', despejo ? 'Atenção: há ' + (despejo === 1 ? 'uma ação' : despejo + ' ações') + ' de despejo na lista. Veja se ' + quem + (pj ? ' era inquilina.' : ' era inquilino.') : 'Não achamos ação de despejo na lista. Com processo em aberto, peça garantia.', [renda, garantia, certidao]],
                ['Fiador', 'Processo de cobrança contra o fiador disputa os mesmos bens que garantiriam o aluguel.' + (pj ? ' Confira se o contrato social permite a fiança.' : ''), pj ? ['Contrato social que autorize a fiança.', certidao, assina] : ['Matrícula do imóvel oferecido na fiança.', certidao, 'Assinatura do cônjuge, se for casado.']]
            ] : [
                ['Comprar', (nenhumRespondeu ? semVer : 'Nenhum processo ' + onde + '.') + ' Falta olhar a matrícula do imóvel.', pj ? [imovel, contrato, assina] : [imovel, 'Certidão de casamento, se for casado.']],
                ['Alugar', (nenhumRespondeu ? semVer : 'Nenhum processo ' + onde + ', nem ação de despejo.') + (pj ? ' Falta conferir o faturamento.' : ' Falta conferir a renda.'), pj ? [renda, garantia, contrato] : [renda, garantia]],
                ['Fiador', (nenhumRespondeu ? semVer : 'Nenhum processo ' + onde + '.') + (pj ? ' Empresa como fiadora: confira se o contrato social permite.' : ' Falta ver se o imóvel oferecido é mesmo da pessoa.'), pj ? ['Contrato social que autorize a fiança.', 'Matrícula do imóvel oferecido na fiança.', assina] : ['Matrícula do imóvel oferecido na fiança.', 'Assinatura do cônjuge, se for casado.']]
            ];
            var atual = papeis[s.papel] || papeis[0], base = location.pathname.indexOf('/app/') === 0 ? '/app/certidoes/' : '/documentos/';
            var data = (String(d.pronta || '').match(/\d{2}\/\d{2}\/\d{4}/) || [])[0];

            return {
                pessoa: { iniciais: pessoa.iniciais || F.iniciais(nome), nome: nome, linha: [pj ? 'Empresa' : 'Pessoa', pessoa.mascara, data].filter(Boolean).join(' · ') },
                titulo: titulo, apoio: apoio, etiquetas: etiquetas, aviso: aviso,
                novoPedido: naConta && d.novoPedido, repetir: repetir, custo: custo, erro: s.erro || '',
                acao: s.enviando ? 'Aguarde…' : cotacao ? 'Confirmar ' + cotacao.total.replace(' ', '\u00a0') : 'Consultar de novo só as falhas',
                termos: d.termos, privacidade: d.privacidade, bloquear: !!s.enviando,
                consultar: function (e) { e.preventDefault(); if (!cotacao || e.currentTarget.elements.aceite_termos.checked) eu.reconsultar(); }, cancelar: cotacao && !s.enviando,
                desistir: function () { eu.setState({ cotacao: null }); }, ocupado: s.enviando ? 'true' : 'false',
                grupos: grupos, mais: n > s.ver ? 'Ver mais ' + Math.min(20, n - s.ver) + ' de ' + n : '', verMais: function () { eu.setState({ ver: s.ver + 20 }); },
                ondeMargem: n ? '10px' : '0', busca: n ? '' : 'busca pelo ' + (pj ? 'CNPJ' : 'CPF'),
                verTribunais: n > 0 && justicas.length > 0, tribunaisAbertos: s.chips ? 'true' : 'false', rotuloTribunais: s.chips ? 'Esconder tribunal por tribunal' : 'Ver tribunal por tribunal', giroTribunais: s.chips ? 'rotate(180deg)' : 'none',
                alternarTribunais: function () { eu.setState({ chips: !s.chips }); },
                justicas: justicas, chips: chips, legenda: legenda,
                papeis: papeis.map(function (x, i) { return { nome: x[0], atual: s.papel === i ? 'true' : 'false', escolher: function () { eu.setState({ papel: i, copiado: false }); } }; }),
                leitura: atual[1], pedir: atual[2], pecaA: pj ? 'Peça à empresa:' : 'Peça a ' + primeiro + ':', rotuloCopiar: s.copiado ? 'Copiado' : 'Copiar como mensagem',
                copiar: function () {
                    var texto = (pj ? 'Olá! Para seguir com o negócio, preciso destes documentos da empresa:\n' : 'Olá, ' + primeiro + '! Para seguir com o negócio, preciso destes documentos:\n')
                        + atual[2].map(function (x) { return '• ' + x.replace(/: diz .*$/, '').replace(/\.$/, ''); }).join('\n');
                    if (navigator.clipboard) navigator.clipboard.writeText(texto).then(function () { eu.setState({ copiado: true }); });
                },
                ofertas: [['Protestos em cartório', 'protestos', 'Costuma sair em minutos', 'recibo'], ['Certidão trabalhista', 'certidao-trabalhista', 'Do Tribunal Superior do Trabalho', 'certificado'],
                    ['Débitos com a Receita', 'debitos-federais', 'Receita Federal e dívida ativa', 'dinheiro'], ['Imóveis em um estado', 'pesquisa-previa', 'Em quais cartórios o ' + (pj ? 'CNPJ' : 'CPF') + ' aparece', 'casa']]
                    .map(function (x) { return { nome: x[0], url: base + x[1] + '/pedir', dica: x[2], i: marca(x[3]) }; })
            };
        }
    });
})();
