/* Processando de uma certidão avulsa (tribunal, Receita, protesto, prefeitura): a máquina espera a resposta e imprime
 * quando ela chega. O papel traz o que sabemos do pedido, e o carimbo é o resultado da certidão. Com `consulta` (localizar
 * pessoa), a base responde um dado e não emite certidão: os textos são os dela (`PedidoTela::TEXTOS_LOCALIZAR`). */
(function () {
    'use strict';
    var F = window.FichaTela;
    var CARIMBOS = { nada: ['NADA CONSTA', '#16A34A', '#14532D'], consta: ['CONSTA', '#DC2626', '#7F1D1D'], naosaiu: ['NÃO SAIU', '#7B8A82', '#33443B'], pronta: ['EMITIDA', '#16A34A', '#14532D'],
        achou: ['ENCONTRADO', '#2563EB', '#1E3A8A'] };

    F.definir('processando-certidao', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 500; this.passosDaChegada = 11; }
        valores() {
            var d = this.dados, chegou = Boolean(d.final), pronta = this.acabou(), r = this.state.r, t = this.state.t, orgaos = d.tribunais || [];
            var fechados = orgaos.filter(function (o) { return ['agora', 'fila'].indexOf(o.estado) < 0; }).length;
            var etapa = pronta ? 4 : chegou ? 3 : fechados || orgaos.some(function (o) { return o.estado === 'agora'; }) || t > 8 ? 2 : t > 3 ? 1 : 0;
            var L = function (txt, corpo, peso, lado) { return { t: txt, corpo: corpo || '15px', peso: peso || 400, lado: lado || 'left' }; };
            var visivel = chegou ? Math.min(580, r * 58) : 0, v = d.veredito === 'vazio' && d.consulta ? [d.consulta.carimbo, '#7B8A82', '#33443B'] : CARIMBOS[d.veredito] || CARIMBOS.pronta, nome = String(d.ficha).toUpperCase(), curta = nome.length > 34;
            return {
                pronta: pronta, andando: !pronta, abrir: this.abrir(), prazo: this.prazo(),
                logo: d.consulta?.logo, botao: d.consulta ? 'Ver o resultado' : 'Abrir a certidão', guardada: d.consulta ? 'o resultado fica nesta mesma página' : 'a certidão fica neste mesmo endereço',
                titulo: d.consulta ? (pronta ? d.consulta[d.veredito === 'achou' ? 'achou' : 'vazio'] : d.consulta.procurando) : pronta ? { nada: 'Certidão recebida: nada consta', consta: 'Certidão recebida: consta', naosaiu: 'O órgão não emitiu a certidão' }[d.veredito] || 'Certidão recebida' : 'Emitindo: ' + String(d.ficha).toLowerCase().replace(/^./, function (x) { return x; }),
                sub: [d.nome || d.titulo, orgaos.length > 1 ? fechados + ' de ' + orgaos.length + ' órgãos responderam' : d.orgao].filter(Boolean).join(' · '),
                saida: 'translateY(' + (590 - visivel) + 'px)', classeMaquina: etapa === 3 ? 'treme' : '', classeLed: pronta ? '' : 'pisca', led: pronta ? '#22C55E' : '#F59E0B',
                visor: (d.consulta ? ['Abrindo a base', 'Informando os dados', 'Esperando a resposta', 'Recebendo o resultado', 'Guardado no seu pedido'] : ['Abrindo o site do órgão', 'Informando os dados', 'Esperando a resposta', 'Recebendo a certidão', 'Guardada no seu pedido'])[etapa],
                etapas: [d.consulta ? 'Abrir a base' : 'Abrir o site do órgão', 'Informar os dados', 'Esperar a resposta', 'Receber e guardar o PDF'].map(function (n, i) { return { nome: n, tinta: i <= etapa ? '#FAFDFA' : '#8FA99B', bola: i < etapa ? '#86EFAC' : i === etapa ? '#E2EC6E' : '#2F6148' }; }),
                carimbo: { texto: v[0], borda: v[1], tinta: v[2] },
                texto: [L(String(d.orgao || '').toUpperCase().slice(0, 40), '15px', 700, 'center'), L(nome.slice(0, curta ? 38 : 34), curta ? '15px' : '18px', 700, 'center'), L(''),
                    L(d.nome ? 'Nome: ' + d.nome.toUpperCase().slice(0, 34) : d.titulo), L('Pedido: ' + new Date(d.inicio).toLocaleDateString('pt-BR', { timeZone: 'America/Sao_Paulo' }) + ', ' + F.hora(d.inicio)), L((d.consulta ? 'Resposta: ' : 'Recebida: ') + (chegou ? F.hora(Date.now()) : '')), L(''),
                    L(d.consulta ? 'O resultado completo' : 'O documento original do órgão'), L('está no PDF deste pedido.'), L('')]
            };
        }
    });
})();
