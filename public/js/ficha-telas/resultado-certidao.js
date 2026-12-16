/* Resultado de uma certidão ou documento avulso: o que ela diz em uma frase, o que garante e o que não mostra. O original fica
 * ao lado, no visor da página (js/ficha-visor.js); "Abrir o relatório da Ficha" abre o PDF nosso em tela cheia e "Gerar com a
 * minha marca", a janela da marca (16/12/2026). */
(function () {
    'use strict';
    var F = window.FichaTela, T = F.TOM, P = F.PAPEL;
    var TEMAS = [
        [/trabalh/i, 'dívida na Justiça do Trabalho', 'Até a data da emissão, nenhuma dívida trabalhista com decisão final ficou sem pagar.', 'Processo trabalhista ainda em andamento. Para esse, peça a busca de processos.'],
        [/protesto/i, 'protesto em cartório', 'Nenhum título protestado nos cartórios consultados na data da busca.', 'Dívida que ninguém protestou e protesto já cancelado.'],
        [/receita|federais/i, 'débito com a Receita e a União', 'Até a data da emissão, nenhum débito federal que impeça a certidão.', 'Dívida com o estado, com a prefeitura e com pessoas.'],
        [/justi[cç]a federal/i, 'ação na Justiça Federal', 'Nenhuma ação na Justiça Federal com o documento informado, na data da emissão.', 'Ação na Justiça estadual e na do Trabalho.'],
        [/c[ií]vel/i, 'ação cível no estado', 'Nenhuma ação cível com o documento informado, no Tribunal de Justiça do estado, na data da emissão.', 'Ação em outro estado, na Justiça Federal e na do Trabalho.'],
        [/iptu/i, 'débito de IPTU', 'A prefeitura emitiu a certidão sem débitos do imóvel.', 'Dívida de condomínio, água e luz.']
    ];

    F.definir('resultado-certidao', class extends F.Resultado {
        valores() {
            var d = this.dados, v = d.veredito, tema = TEMAS.find(function (t) { return t[0].test(d.ficha); }), quem = d.curto || 'o imóvel', dia = (d.pronta || '').replace(/^pront[ao] em /, ''), oque = tema ? tema[1] : 'apontamento';
            var cartorio = v === 'pronta' && !d.nome, cor = { nada: 'verde', consta: 'consta', naosaiu: 'cinza', pronta: 'verde' }[v], sem = d.fontes.filter(function (f) { return f.situacao === 'naosaiu'; }).length;
            var titulo = { nada: d.nome ? 'Nada consta para ' + quem : 'Nada consta: sem ' + oque, consta: d.nome ? 'Consta ' + oque + ' para ' + quem : 'Consta ' + oque, naosaiu: 'O órgão não emitiu pela internet', pronta: d.comFe ? 'O documento chegou, com fé pública' : 'O documento chegou' }[v];
            var texto = { nada: 'O órgão respondeu e não achou ' + oque + '.' + (sem ? ' ' + (sem === 1 ? 'Uma fonte não respondeu' : sem + ' fontes não responderam') + ': veja abaixo.' : ''), consta: 'O órgão respondeu que existe. Abra o documento original para ver o número e o valor, e peça a explicação antes de fechar negócio.',
                naosaiu: 'Isso não quer dizer que há dívida. Quer dizer que falta um dado no cadastro, e quem resolve é a própria pessoa, no órgão.', pronta: d.lendo ? 'O PDF do cartório já está aqui. Estamos lendo a matrícula: em 1 ou 2 minutos esta página mostra a explicação.' : 'É o original do cartório, sem alteração. Guarde o PDF: ele fica neste endereço' + (d.ate ? ' até ' + d.ate : '') + '.' }[v];
            var blocos = { nada: [['O que ela garante', tema ? tema[2] : 'Nada encontrado nas bases consultadas, na data da emissão.'], ['O que ela não mostra', tema ? tema[3] : 'O que foi registrado depois da data da emissão.']],
                consta: [['O que pedir', 'O comprovante de pagamento ou do acordo, com o número do processo ou do título que aparece no documento.'], ['Depois de resolver', 'Peça a certidão de novo. Com acordo em dia, algumas saem positivas com efeito de negativa e servem para a escritura.']],
                naosaiu: [['O que pedir', 'Que a pessoa entre no portal do órgão com a conta gov.br, veja a pendência e emita a certidão por lá.'], ['Enquanto isso', 'Trate como "não sei", nunca como "deve".']],
                pronta: d.comFe ? [['Para que serve', 'Tem fé pública: vale para a escritura, o banco e o cartório de notas.'], ['Atenção à data', 'Para a escritura, o inteiro teor vale 30 dias. Deixe para pedir perto da data.']] : [['Para que serve', 'Para ler e conferir antes de fechar negócio.'], ['O que ele não faz', 'Não tem fé pública. Para a escritura, peça a certidão de inteiro teor.']] }[v];
            var devolvido = d.devolvido > 0, m = d.marcaPdf || null, so = d.fontes.length === 1 ? String(d.fontes[0].texto || '') : '';
            // Uma fonte só: o código, a emissão e a validade dela viram etiquetas; senão, o dia em que chegou.
            var chips = so.indexOf(' · ') > 0 ? so.split(' · ').map(function (c) { return c.charAt(0).toUpperCase() + c.slice(1); }) : (dia ? ['Recebida em ' + dia] : []);
            var selo = { nada: ['✓', '#E2EC6E', '#092518'], consta: ['!', '#F87171', '#3B0A0A'], naosaiu: ['?', '#B8C9BD', '#092518'], pronta: ['✓', '#E2EC6E', '#092518'] }[v];
            var abrir = function () { if (window.FichaVisor && window.FichaVisor.abrir) window.FichaVisor.abrir('ficha'); else F.verPdf(); };
            return Object.assign(this.doEnvio(), {
                eyebrow: String(d.ficha).toUpperCase(), titulo: titulo, simbolo: selo[0], cor: { fundoSelo: selo[1], tintaSelo: selo[2] },
                texto: texto,
                chips: chips.length ? chips : false,
                semPrazo: devolvido, aviso: { forte: 'O que não saiu não foi cobrado.', texto: 'R$ ' + d.devolvido.toFixed(2).replace('.', ',') + ' voltaram para a conta.' },
                subRelatorio: d.comVisor ? 'Nosso laudo e o documento original, num PDF só' : 'O PDF da Ficha',
                abrirRelatorio: abrir,
                marca: m ? { pronto: m.pronto || false, gerar: !m.pronto, sub: m.gratis ? 'Sua logo no topo, sem custo' : 'Sua logo no topo, por ' + m.preco } : { pronto: false, gerar: false },
                comMarca: function () { if (window.FichaVisor && window.FichaVisor.marca) window.FichaVisor.marca(); },
                blocos: blocos.map(function (b, i) { return { titulo: b[0], texto: b[1], risco: i ? '1px solid var(--t-pauta)' : '0' }; }),
                fontes: d.fontes.length > 1 ? d.fontes.map(function (f, i) { var c = { nada: 'verde', consta: 'consta', naosaiu: 'cinza' }[f.situacao]; return { nome: f.nome, res: { nada: 'Nada consta', consta: 'Consta', naosaiu: 'Sem resposta' }[f.situacao], ponto: T[c].ponto, tinta: T[c].tinta, risco: i ? '1px solid var(--t-pauta)' : '0' }; }) : false,
                deNovo: v === 'naosaiu' ? d.pedirDeNovo : false
            });
        }
    });
})();
