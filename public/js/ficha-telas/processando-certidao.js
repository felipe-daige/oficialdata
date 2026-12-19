/* Processando de uma certidão avulsa (tribunal, Receita, protesto, prefeitura) e do CPF pelo nome: a lista do órgão corre
 * em ordem, a faixa com o nome procura o lugar dele e, quando a resposta chega, as linhas se abrem e o veredito aparece
 * ali. As linhas são barras: nenhum nome de terceiro aparece. Os textos de cada lista são os de `PedidoTela::LISTAS`; no
 * CPF pelo nome, os de `TEXTOS_CONSULTA`. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var LARGA = [46, 61, 38, 55, 43, 66, 50, 35, 58, 41], CURTA = [18, 12, 22, 15, 20, 10, 17], ALTURA = 44, SOBRA = 9;
    // [na faixa, embaixo do veredito, cor da faixa, cor da letra]
    var VEREDITOS = {
        nada: ['Nada consta', 'O nome não está na lista', '#A7E3BF', '#092518'], consta: ['Consta', 'O nome está na lista', '#F9C6C0', '#6B1410'],
        naosaiu: ['Não emitida', 'O órgão não deu resposta certa', '#D8E1DB', '#092518'], pronta: ['Emitida', 'O documento chegou', '#A7E3BF', '#092518'],
        achou: ['Encontrado', 'A base tem este nome', '#A7E3BF', '#092518'], vazio: ['Ninguém', 'A base não tem este nome', '#D8E1DB', '#092518']
    };

    F.definir('processando-certidao', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 720; this.passosDaChegada = 3; }
        valores() {
            var d = this.dados, quem = d.quem || {}, lista = d.lista || {}, nome = String(quem.nome || d.titulo || d.ficha || ''), t = this.state.t;
            var chegou = Boolean(d.final), pronta = this.acabou(), imovel = quem.rotulo === 'Inscrição do IPTU';
            // A inscrição do IPTU é número: a lista dela vai de 0 a 9.
            var abc = imovel ? '0123456789' : 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', fim = abc.length - 1;
            var inicial = nome.normalize('NFD').toUpperCase().replace(/[^A-Z0-9]/g, '').charAt(0), alvo = abc.indexOf(inicial) < 0 ? Math.floor(abc.length / 2) : abc.indexOf(inicial);
            // Vai e volta pela lista enquanto a resposta não vem, sem parar no lugar do nome.
            var volta = (t * (imovel ? 1 : 3) + 1) % (fim * 2), letra = chegou || F.calmo ? alvo : volta > fim ? fim * 2 - volta : volta;
            var corte = letra * 3 + (chegou ? 2 : 1), meia = pronta ? 72 : 37, alta = pronta ? 132 : 62, linhas = [];
            for (var i = -SOBRA; i < abc.length * 3 + SOBRA; i++) {
                var l = Math.floor(i / 3), perto = l === letra, k = i + SOBRA;
                linhas.push({ letra: abc[l] || '', a: LARGA[(k * 7) % 10] + '%', b: CURTA[(k * 5) % 7] + '%', tinta: perto ? '#10422E' : '#7C8C83', barra: perto ? '#B9C9BF' : '#D5DFD8', abre: (i < corte ? -meia : meia) + 'px' });
            }
            var v = VEREDITOS[d.veredito] || VEREDITOS.pronta, orgaos = d.tribunais || [], par = imovel ? 1 : 2;
            var responderam = orgaos.filter(function (o) { return o.estado === 'nada' || o.estado === 'achou'; }).length;
            var faixa = d.consulta && lista[d.veredito];
            var fimTitulo = d.consulta ? d.consulta[d.veredito === 'achou' ? 'achou' : 'vazio'] : { nada: lista.nada, consta: lista.consta, naosaiu: 'O órgão não emitiu a certidão' }[d.veredito] || 'O documento chegou';
            return {
                logo: d.consulta && d.consulta.logo, pronta: pronta, andando: !pronta, abrir: this.abrir(), prazo: this.prazo(), linhas: linhas, veredito: faixa || v[0], regua: pronta ? v[2] : '#E2EC6E', escrita: pronta ? v[3] : '#092518',
                subir: (-(corte + SOBRA) * ALTURA) + 'px', tempo: chegou ? '1.2s' : '.55s', alta: alta + 'px', meio: (-alta / 2) + 'px',
                abas: Array.from({ length: abc.length / par }, function (_, n) { var a = Math.floor(letra / par) === n; return { nome: abc.substr(n * par, par), larga: a ? '40px' : '32px', fundo: a ? '#E2EC6E' : '#1C4D38', tinta: a ? '#092518' : '#B8C9BD' }; }),
                naRegua: !pronta ? nome : faixa ? lista.onde : d.veredito === 'nada' && responderam < orgaos.length ? 'Nas listas que responderam' : imovel ? v[1].replace('O nome', 'A inscrição') : v[1], corpo: pronta || nome.length > 28 ? '16px' : nome.length > 18 ? '19px' : '22px',
                titulo: pronta ? fimTitulo : chegou ? 'A resposta chegou' : d.consulta ? d.consulta.procurando : imovel ? 'Procurando a inscrição na lista' : 'Procurando o nome na lista',
                botao: d.consulta || d.veredito === 'naosaiu' ? 'Ver o resultado' : lista.botao || 'Abrir a certidão',
                dados: [{ rotulo: quem.rotulo || 'Pedido', valor: nome }, { rotulo: d.consulta ? 'Onde procuramos' : 'Lista', valor: lista.onde || d.orgao }]
                    .concat(orgaos.length > 1 ? [{ rotulo: 'Responderam', valor: responderam + ' de ' + orgaos.length + ' listas' }] : []).filter(function (x) { return x.valor; })
            };
        }
    });
})();
