/* Processando dos imóveis da pessoa (relatório, pesquisa prévia e pesquisa no Brasil inteiro): o mapa mostra os estados do
 * pedido, a lista mostra cada base, e a rua se enche quando o resultado chega. Casa tracejada: é indício, não é prova. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var DESENHO = { imovel_rural: 'sitio', credito: 'cofre', marca: 'cofre' };

    F.definir('processando-bens', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 750; this.passosDaChegada = 7; }
        valores() {
            var d = this.dados, chegou = Boolean(d.final), fim = this.acabou(), r = this.state.r, t = this.state.t, mapa = d.mapa || {}, primeiro = (d.nome || '').split(' ')[0] || 'essa pessoa';
            var pedidos = Object.keys(mapa).filter(function (u) { return mapa[u].estado !== 'fora'; }), bens = d.bens || [], porUf = {};
            if (chegou) bens.slice(0, Math.max(0, r) * 2).forEach(function (b) { if (b.uf) porUf[b.uf] = (porUf[b.uf] || 0) + 1; });
            var abertos = pedidos.filter(function (u) { return mapa[u].estado === 'agora' || mapa[u].estado === 'fila'; });
            // Sem saber qual estado está respondendo, o foco passeia pelos que faltam.
            var foco = chegou ? '' : pedidos.find(function (u) { return mapa[u].estado === 'agora'; }) || abertos[Math.floor(t / 4) % Math.max(1, abertos.length)] || '';
            var lotes = Array.from({ length: 6 }, function (_, i) {
                var b = chegou && i < r ? bens[i] : null, tipo = b ? DESENHO[b.tipo] || 'casa' : '';
                return { vazio: !b, casa: tipo === 'casa', sitio: tipo === 'sitio', cofre: tipo === 'cofre', nome: b ? (b.matricula ? 'Matrícula ' + b.matricula : b.rotulo) : '', lugar: b ? b.lugar || b.cartorio || b.fonte : '' };
            });
            return {
                titulo: fim ? (bens.length ? (bens.length === 1 ? 'Encontramos 1 pista' : 'Encontramos ' + bens.length + ' pistas') + ' de ' + primeiro : 'Nada localizado em nome de ' + primeiro) : 'Procurando o que está no nome de ' + primeiro,
                fala: fim ? (bens.length ? 'Agora é confirmar pela matrícula.' : 'A pesquisa terminou nos estados que você escolheu.') : chegou ? 'Chegou. Olha o que apareceu.' : foco ? 'Perguntando aos cartórios: ' + foco + '...'.slice(0, t % 4) : 'Conferindo as outras bases.',
                fontes: (d.fontes || []).map(function (f) {
                    var e = chegou ? 'feita' : f.estado;
                    return { nome: f.nome, onde: f.onde, espera: e === 'fila', rodando: e === 'agora', pronto: e === 'feita' || e === 'falhou',
                        estado: e === 'fila' ? '' : e === 'agora' ? 'Procurando' : e === 'falhou' ? 'Não respondeu' : f.achou ? 'Apareceu' : 'Conferido', cor: e === 'agora' ? '#D6E2DA' : f.achou ? '#E2EC6E' : '#86EFAC' };
                }),
                mapaAlt: 'Mapa do Brasil com os estados do pedido: ' + pedidos.join(', '),
                ufs: Object.keys(mapa).map(function (uf) {
                    var m = mapa[uf], no = m.estado !== 'fora', f = uf === foco, n = porUf[uf] || 0;
                    return { uf: uf, c: m.c, r: m.l, n: n, classe: f ? 'foco' : '', z: f ? 3 : n ? 2 : 1, escala: f ? 'scale(1.22)' : 'none',
                        fundo: n ? '#E2EC6E' : f ? '#3F8C66' : no ? (chegou || m.estado === 'feita' ? '#2B6A4C' : '#1F5A40') : '#12382A', tinta: n ? '#092518' : no ? '#FAFDFA' : '#8FA99B' };
                }),
                rua: !chegou ? 'A rua ainda está vazia' : bens.length ? 'O que já apareceu' : 'Nada apareceu nesta rua', lotes: lotes, fim: fim, correndo: !fim, abrir: this.abrir()
            };
        }
    });
})();
