/* Resultado de "Posso comprar?" (a estrada até a escritura, com uma cancela por problema) e de "Pronto para anunciar" (a placa
 * de venda, os dados conferidos e o texto do anúncio). As respostas, os pontos e a lista são os do laudo em PDF. */
(function () {
    'use strict';
    var F = window.FichaTela, T = F.TOM;
    // Números dos itens marcáveis no pedido: os pontos a resolver e a lista do que pedir.
    var PONTO = 20, LISTA = 40;
    var DA_PERGUNTA = { perfil: ['perfil', 'equipe'], documento: ['cadeado', 'alerta'], balanca: ['balanca'], historico: ['historico'], predio: ['predio'], 'lupa-lista': ['relogio'] };
    var VERDE = {
        perfil: 'O nome e o documento informados batem com o último registro da matrícula.', documento: 'Na matrícula não há penhora, hipoteca, financiamento nem bloqueio em vigor na data da consulta.',
        balanca: 'Nenhuma cobrança que possa chegar ao imóvel nas bases consultadas.', historico: 'Uma dívida antiga de quem já foi dono pode atingir a venda. Não achamos nenhuma.',
        predio: 'A prefeitura emitiu a certidão sem débitos do imóvel.', 'lupa-lista': 'Todas as fontes deram resultado.'
    };
    var NEUTRO = { historico: 'Sem dono anterior com documento para pesquisar, ou sem ação de antes da venda.', predio: 'A certidão de IPTU não entrou neste pedido.', documento: 'Sem a leitura, não sabemos se há registro no imóvel.' };
    var QUEM = ['vendedor', 'co_dono', 'conjuge'];

    class Laudo extends F.Resultado {
        constructor(dados, pagina) { super(dados, pagina); this.state.aberta = -1; var p = dados.laudo.perguntas.findIndex(function (q) { return q.cor !== 'verde'; }); if (p >= 0) this.state.aberta = p; }
        prova(icone, pontos) {
            var d = this.dados, linha = function (nome, cor, res, logo) { return { logo: logo, nome: nome, res: res, ponto: F.PAPEL[cor].ponto, tinta: F.PAPEL[cor].tinta }; };
            var daPessoa = function (p) { return linha(p.nome + ', ' + p.consultas + (p.consultas === 1 ? ' consulta' : ' consultas'), p.consta ? 'consta' : p.semResposta ? 'cinza' : 'verde', p.consta ? p.consta + (p.consta === 1 ? ' apontamento' : ' apontamentos') : p.semResposta ? 'Faltou resposta' : 'Nada consta'); };
            var lista = [], fonte = '';
            if (icone === 'balanca' || icone === 'historico') {
                var gente = d.pessoas.filter(function (p) { return p.consultada && (icone === 'balanca') === (QUEM.indexOf(p.chave) >= 0); });
                fonte = icone === 'balanca' ? 'O que consultamos de quem assina' : 'O que consultamos de quem já foi dono';
                gente.forEach(function (p) {
                    lista.push(daPessoa(p));
                    p.achados.slice(0, 4).forEach(function (a) { lista.push(linha(a.rotulo, 'consta', 'Consta', a.logo)); });
                    if (gente.length === 1) p.fontes.filter(function (f) { return f.situacao !== 'consta'; }).slice(0, 6).forEach(function (f) { lista.push(linha(f.nome, f.situacao === 'nada' ? 'verde' : 'cinza', f.situacao === 'nada' ? 'Nada consta' : 'Sem resposta', f.logo)); });
                });
            } else if (icone === 'documento') {
                fonte = 'O que a leitura da matrícula achou';
                lista = pontos.map(function (p) { return linha(p.titulo, p.cor === 'consta' || p.cor === 'vermelho' ? 'consta' : p.cor, p.detalhe[0] || 'Em vigor'); });
                d.processosOnus.forEach(function (p) { lista.push(linha('Processo ' + p.numero, 'info', p.situacao === 'arquivado' ? 'Encerrado' : p.situacao === 'suspenso' ? 'Suspenso' : 'Veja no PDF')); });
                if (!lista.length) lista = ['Penhora', 'Hipoteca ou financiamento', 'Bloqueio da Justiça'].map(function (n) { return linha(n, 'verde', 'Nada encontrado'); });
            } else if (icone === 'perfil') {
                fonte = 'Conferência com a matrícula';
                lista = d.pessoas.filter(function (p) { return QUEM.indexOf(p.chave) >= 0; }).map(function (p) { return linha(p.nome, 'info', p.papel); });
            } else if (icone === 'lupa-lista') {
                fonte = 'Quem não respondeu';
                lista = d.pessoas.filter(function (p) { return p.semResposta; }).map(function (p) { return linha(p.nome, 'cinza', p.semResposta + ' sem resposta'); });
                if (!lista.length) lista = [linha('Todas as consultas', 'verde', 'Responderam')];
            } else {
                fonte = 'Prefeitura';
                lista = pontos.map(function (p) { return linha(p.titulo, p.cor === 'info' ? 'info' : 'consta', p.detalhe[0] || 'Consta'); });
                if (!lista.length) lista = [linha('Certidão de IPTU', 'verde', 'Anexa no PDF')];
            }
            return { fonte: fonte, lista: lista };
        }
        perguntas() {
            var eu = this, l = this.dados.laudo, aberta = this.state.aberta;
            return l.perguntas.map(function (q, n) {
                var pontos = l.pontos.filter(function (p) { return (DA_PERGUNTA[q.icone] || []).indexOf(p.icone) >= 0 || (q.icone === 'documento' && p.icone === 'documento' && /matr/i.test(p.titulo)); });
                var ponto = pontos[0], prova = eu.prova(q.icone, pontos);
                return Object.assign({
                    pergunta: q.pergunta, resposta: q.resposta, fonte: prova.fonte, lista: prova.lista, trecho: false,
                    significa: ponto && ponto.significa ? ponto.significa : q.cor === 'verde' ? VERDE[q.icone] : NEUTRO[q.icone] || VERDE[q.icone],
                    fazer: ponto && ponto.fazer ? ponto.fazer : q.cor === 'verde' ? 'Nada por enquanto. Confira de novo na véspera.' : 'Veja os detalhes no PDF.',
                    aberta: aberta === n, abrir: function () { eu.setState({ aberta: eu.state.aberta === n ? -1 : n }); },
                    risco: n ? '1px solid var(--t-pauta)' : '0', fundoLinha: aberta === n ? 'var(--t-cinza)' : 'transparent', seta: aberta === n ? 'rotate(180deg)' : 'none'
                }, T[q.cor] || T.cinza);
            });
        }
        item(numero, nome, quem) {
            var eu = this, ok = Boolean(this.state.feitos[numero]);
            return { nome: nome, quem: quem, feito: ok, trocar: function () { eu.marcar(numero); }, risco: ok ? 'line-through' : 'none', tinta: ok ? 'var(--t-suave)' : 'var(--t-tinta)' };
        }
        resolver() { return this.dados.laudo.pontos.map(function (p, n) { return Object.assign({ n: n }, p); }).filter(function (p) { return ['vermelho', 'consta', 'amarelo'].indexOf(p.cor) >= 0; }); }
        dia() { return this.dados.pronta ? this.dados.pronta.replace(/^pront[ao] em /, '') : ''; }
    }

    F.definir('resultado-compra', class extends Laudo {
        valores() {
            var eu = this, d = this.dados, l = d.laudo, f = this.state.feitos, resolver = this.resolver(), cancelas = resolver.slice(0, 4), faltam = resolver.filter(function (p) { return !f[PONTO + p.n]; });
            var casas = { 0: [], 1: [42], 2: [31, 60], 3: [21, 43, 65], 4: [15, 33, 51, 69] }[cancelas.length], primeira = cancelas.findIndex(function (p) { return !f[PONTO + p.n]; });
            var parada = !cancelas.length ? 84 : primeira < 0 ? 84 : casas[primeira] - 7, cor = l.sinal.cor, lista = resolver.map(function (p) { return eu.item(PONTO + p.n, p.titulo, p.fazer || 'Veja no PDF'); })
                .concat(l.lista.map(function (i, n) { return eu.item(LISTA + n, i.titulo, i.quem ? 'Com: ' + i.quem.toLowerCase() : i.apoio); }));
            var quemVende = d.pessoas.filter(function (p) { return p.chave === 'vendedor'; }).map(function (p) { return p.nome; });
            return Object.assign(this.doEnvio(), {
                titulo: resolver.length && faltam.length < resolver.length ? (faltam.length ? (faltam.length === 1 ? 'Falta 1 ponto' : 'Faltam ' + faltam.length + ' pontos') + ' antes de assinar' : 'Pontos resolvidos. Confirme na véspera com a matrícula nova') : l.sinal.titulo,
                sub: [d.titulo, l.imovel.endereco || d.onde, quemVende.length ? 'quem vende: ' + quemVende.join(' e ') : null].filter(Boolean).join(' · '),
                sinalAlt: 'Sinal ' + cor + ': ' + l.sinal.rotulo,
                luzes: [['vermelho', '#EF4444'], ['amarelo', '#F59E0B'], ['verde', '#22C55E']].map(function (z) { var acesa = z[0] === cor; return { cor: z[1], classe: acesa ? 'acende' : '', forca: acesa ? 1 : 0.14, brilho: acesa ? '0 0 44px 8px ' + z[1] + '99' : 'none' }; }),
                cancelas: cancelas.map(function (p, i) {
                    var ok = Boolean(f[PONTO + p.n]);
                    return { x: casas[i] + '%', nome: p.titulo, livre: ok, trocar: function () { eu.marcar(PONTO + p.n); }, braco: ok ? 'rotate(-72deg)' : 'none', cor: ok ? '#22C55E' : p.cor === 'amarelo' ? '#F59E0B' : '#EF4444', estado: ok ? 'Resolvido, pode passar' : 'Falta resolver', tinta: ok ? '#86EFAC' : '#FCA5A5' };
                }),
                posicao: parada + '%', andado: 'calc(' + parada + '% - 12px)', perguntas: this.perguntas(),
                quantos: lista.filter(function (i) { return i.feito; }).length, total: lista.length, lista: lista,
                consultado: 'Consultado em ' + this.dia() + '. A matrícula muda: peça de novo na véspera da escritura.' + (resolver.length > 4 ? ' Os outros pontos estão na lista ao lado.' : '')
            });
        }
    });

    F.definir('resultado-anunciar', class extends Laudo {
        texto() {
            var l = this.dados.laudo, i = l.imovel, verde = l.sinal.cor === 'verde', iptu = l.perguntas.find(function (q) { return q.icone === 'predio'; });
            var onus = l.perguntas.find(function (q) { return q.icone === 'documento'; });
            return [i.descricao ? i.descricao.replace(/\s+/g, ' ').replace(/[.,;\s]+$/, '').slice(0, 220) + '.' : null, i.endereco ? i.endereco.replace(/[.\s]+$/, '') + '.' : null,
                'Documentação conferida em ' + this.dia() + ': matrícula ' + (i.matricula || '') + ' lida' + (onus && onus.cor === 'verde' ? ', sem penhora nem financiamento registrado' : '') + (iptu && iptu.cor === 'verde' ? ', e IPTU em dia' : '') + '.']
                .filter(Boolean).join(' ').replace(' .', '.') + (verde ? '' : '');
        }
        valores() {
            var eu = this, d = this.dados, l = d.laudo, i = l.imovel, cor = l.sinal.cor, donos = d.pessoas.filter(function (p) { return p.chave === 'vendedor'; }).map(function (p) { return p.nome; });
            var iptu = l.perguntas.find(function (q) { return q.icone === 'predio'; }), resolver = this.resolver(), texto = this.texto();
            var lista = resolver.map(function (p) { return eu.item(PONTO + p.n, p.titulo, p.fazer || 'Veja no PDF'); }).concat(l.lista.map(function (x, n) { return eu.item(LISTA + n, x.titulo, x.quem ? 'Com: ' + x.quem.toLowerCase() : x.apoio); }));
            var luz = { verde: ['#22C55E', 'rgba(34,197,94,0.55)'], amarelo: ['#F59E0B', 'rgba(245,158,11,0.55)'], vermelho: ['#EF4444', 'rgba(239,68,68,0.55)'] }[cor] || ['#F59E0B', 'rgba(245,158,11,0.55)'];
            return {
                luz: luz[0], brilho: luz[1], rotulo: l.sinal.rotulo, titulo: cor === 'verde' ? 'Pode preparar o anúncio: ' + d.titulo.toLowerCase() : l.sinal.titulo,
                sub: (cor === 'verde' ? l.sinal.frase : 'Resolva antes de anunciar: o comprador vai descobrir.') + ' Consultado em ' + this.dia() + '.',
                placa: cor === 'verde' ? 'VENDE-SE' : 'AINDA NÃO', placaApoio: cor === 'verde' ? 'conferido' : 'falta resolver', placaAlt: cor === 'verde' ? 'Casa com placa de vende-se' : 'Casa com placa dizendo ainda não',
                fatos: [['Imóvel', i.descricao ? i.descricao.slice(0, 160) : null, 'matrícula'], ['Área', i.area, 'matrícula'], ['Onde', i.endereco, 'matrícula'], ['Cartório', i.cartorio, 'matrícula'], ['Dono', donos.join(' e '), 'matrícula'], ['IPTU', iptu ? iptu.resposta : null, 'prefeitura']]
                    .filter(function (x) { return x[1]; }).map(function (x) { return { nome: x[0], valor: x[1], fonte: x[2] }; }),
                texto: texto, rotuloCopiar: this.state.copiado ? 'Copiado' : 'Copiar o texto',
                copiar: function () { if (navigator.clipboard) navigator.clipboard.writeText(texto).then(function () { eu.setState({ copiado: true }); setTimeout(function () { eu.setState({ copiado: false }); }, 2500); }); },
                perguntas: this.perguntas(), quantos: lista.filter(function (x) { return x.feito; }).length, total: lista.length, lista: lista
            };
        }
    });
})();
