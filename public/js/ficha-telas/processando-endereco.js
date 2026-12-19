/* Processando de quem está sendo localizado (endereço mais recente, contatos, localização completa): o marcador anda por
 * uma cidade desenhada enquanto a base não responde. A cidade é inventada: o endereço só entra na placa depois que chega,
 * e nada na tela diz onde a pessoa mora antes disso. Sem cadastro, o mapa abre inteiro, com as paradas onde passou. */
(function () {
    'use strict';
    var F = window.FichaTela;
    // Onde o marcador para, a casa acesa do fim e o mapa aberto: posições de public/images/ficha/cidade.svg.
    var PARADAS = [[620, 420], [980, 640], [1500, 900], [1890, 470], [1400, 260], [830, 900]], CASA = [1265, 835], MEIO = [1200, 760];

    F.definir('processando-endereco', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 800; this.passosDaChegada = 3; }
        valores() {
            var d = this.dados, quem = d.quem || {}, t = this.state.t, chegou = Boolean(d.final), pronta = this.acabou(), achou = d.veredito === 'achou', vez = F.calmo ? 2 : Math.floor(t / 2) % PARADAS.length;
            var foco = !chegou ? PARADAS[vez] : achou ? CASA : MEIO, placa = pronta && achou ? d.placa || { titulo: 'A base respondeu', apoio: '' } : false;
            return {
                zoom: !chegou ? 0.95 : achou ? 2.5 : 0.46, cx: -foco[0] + 'px', cy: -foco[1] + 'px', tempo: chegou ? '1.5s' : '1.25s', acesa: chegou && achou ? 1 : 0,
                paradas: PARADAS.map(function (p, i) { return { x: p[0] + 'px', y: p[1] + 'px', ver: chegou ? (achou ? 0 : 1) : i < vez ? 1 : 0 }; }),
                vagando: !chegou, anda: t % 2 ? 'cai-a' : 'cai-b', placa: placa, corpoPlaca: placa && placa.titulo.length > 24 ? '19px' : '23px',
                pronta: pronta, andando: !pronta, prazo: this.prazo(), abrir: this.abrir(),
                titulo: pronta ? d.consulta[achou ? 'achou' : 'vazio'] : chegou ? 'A base respondeu' : d.consulta.procurando,
                dados: [{ rotulo: quem.rotulo || 'Pessoa', valor: quem.nome || d.titulo }, placa && placa.visto ? { rotulo: 'Visto na base em', valor: placa.visto } : { rotulo: 'Onde procuramos', valor: d.orgao }].filter(function (x) { return x.valor; })
            };
        }
    });
})();
