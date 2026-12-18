/* Resultado dos imóveis de uma pessoa: uma rua em que cada lote é um registro. Casa tracejada é pista, porque o documento
 * aparece na matrícula mas só ela diz quem é o dono. Vínculo só aparece quando a própria fonte informou. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var tipoDe = function (b) { return b.tipo === 'imovel_rural' ? 'sitio' : b.tipo === 'credito' || b.tipo === 'marca' ? 'cofre' : b.vinculo === 'proprietario' ? 'dona' : b.vinculo === 'ex_proprietario' ? 'vendida' : 'pista'; };
    var ESTADO = { pista: 'Falta confirmar', dona: 'Consta como dono', vendida: 'Já vendeu', sitio: 'Cadastro rural', cofre: 'Cadastro oficial' };

    F.definir('resultado-bens', class extends F.Resultado {
        constructor(dados, pagina) { super(dados, pagina); this.state.lote = 0; }
        valores() {
            var eu = this, d = this.dados, s = this.state, bens = d.bens, primeiro = d.curto || 'a pessoa', dia = (d.pronta || '').replace(/^pront[ao] em /, '');
            var pistas = bens.filter(function (b) { return tipoDe(b) === 'pista'; }), imoveis = bens.filter(function (b) { return ['cofre'].indexOf(tipoDe(b)) < 0; }), b = bens[s.lote], tipo = b && tipoDe(b);
            var porUf = {}; bens.forEach(function (x) { if (x.uf) porUf[x.uf] = (porUf[x.uf] || 0) + 1; });
            var nome = function (x) { return x.matricula ? 'Matrícula ' + x.matricula : x.tipo === 'imovel_rural' ? (x.identificador && x.identificador.length < 28 ? x.identificador : 'Imóvel rural') : x.rotulo; };
            var det = !b ? null : {
                titulo: [nome(b), b.lugar].filter(Boolean).join(', '),
                texto: { pista: 'O documento aparece nesta matrícula. A pessoa pode ser dona hoje, ter vendido ou ter sido só garantia de alguém. A matrícula responde.', dona: 'A fonte informa esta pessoa como dona. Para fechar negócio, confirme na matrícula atualizada.', vendida: 'A fonte informa que esta pessoa já foi dona. O nome ficou no histórico.',
                    sitio: 'Está no cadastro de imóveis rurais' + (b.area ? ', com ' + String(b.area).replace('.', ',') + ' hectares' : '') + '. É pista forte, não prova: quem prova é a matrícula.', cofre: b.tipo === 'credito' ? 'O Banco Central informa que existe valor a receber. O quanto só aparece para a própria pessoa.' : 'Marca registrada em nome da pessoa no INPI.' }[tipo],
                fonte: [b.cartorio, b.fonte, b.empresa ? 'em nome da empresa ' + b.empresa : null, b.de === 'antes' ? 'visto em pesquisa anterior' : null].filter(Boolean).join(' · '), pedir: tipo === 'pista' || tipo === 'dona' ? b.pedir : null
            };
            var cob = Object.keys(d.cobertura || {}), fontes = d.fontes.length ? d.fontes.map(function (f) { return { logo: f.logo, nome: f.nome, onde: f.uf || 'Todo o país', res: f.situacao === 'consta' ? 'Apareceu' : f.situacao === 'nada' ? 'Nada' : 'Não respondeu', f: f.situacao }; })
                : cob.map(function (u) { return { nome: 'Cartórios de ' + u, onde: d.cobertura[u].cartorios ? d.cobertura[u].cartorios + ' cartórios consultados' : 'Pesquisa pelo documento', res: porUf[u] ? porUf[u] + (porUf[u] === 1 ? ' registro' : ' registros') : 'Nada', f: porUf[u] ? 'consta' : 'nada' }; });
            var pesquisados = d.ufs.length ? d.ufs : cob;
            return {
                nada: !bens.length,
                titulo: bens.length ? 'O nome de ' + primeiro + ' aparece em ' + (imoveis.length === 1 ? '1 imóvel' : imoveis.length + ' imóveis') + (bens.length > imoveis.length ? ' e em outros cadastros' : '') + '.' : 'Nada localizado em nome de ' + primeiro + '.',
                sub: [d.nome, pesquisados.length ? 'procuramos em ' + pesquisados.join(', ') : null, dia].filter(Boolean).join(' · '),
                casas: Math.max(1, bens.length), larguraRua: Math.max(0, bens.length * 160) + 'px',
                lotes: bens.map(function (x, i) {
                    var t = tipoDe(x), a = s.lote === i;
                    return { nome: nome(x), estado: ESTADO[t], atual: a, ver: function () { eu.setState({ lote: i }); }, pista: t === 'pista', dona: t === 'dona', vendida: t === 'vendida', sitio: t === 'sitio', cofre: t === 'cofre',
                        ceu: a ? '#0F3324' : 'transparent', chao: a ? '#E2EC6E' : '#2F6148', tinta: t === 'dona' ? '#86EFAC' : t === 'pista' ? '#E2EC6E' : '#B8C9BD' };
                }),
                det: det,
                temFontes: fontes.length > 0,
                fontes: fontes.map(function (f, i) { return { logo: f.logo, nome: f.nome, onde: f.onde, res: f.res, tinta: f.f === 'consta' ? 'var(--t-titulo)' : 'var(--t-suave)', risco: i ? '1px solid var(--t-pauta)' : '0' }; }),
                falta: pistas.length > 0 && Boolean(pistas[0].pedir), primeira: pistas.length ? pistas[0].pedir : '#',
                faltaTexto: pistas.length === 1 ? 'Falta confirmar 1 matrícula para saber de quem é.' : 'Faltam ' + pistas.length + ' matrículas para saber o que é mesmo de ' + primeiro + '.',
                mapaAlt: 'Estados pesquisados: ' + pesquisados.map(function (u) { return u + (porUf[u] ? ' com ' + porUf[u] : ' sem nada'); }).join(', '),
                ufs: Object.keys(d.mapa).map(function (u) { var p = pesquisados.indexOf(u) >= 0, tem = porUf[u]; return { uf: u, c: d.mapa[u][0], r: d.mapa[u][1], fundo: tem ? '#10422E' : p ? 'var(--t-verde-f)' : 'var(--t-cinza)', tinta: tem ? '#E2EC6E' : p ? 'var(--t-verde)' : 'var(--t-suave)' }; }),
                maisEstados: (location.pathname.indexOf('/app/') === 0 ? '/app/certidoes/' : '/documentos/') + 'pesquisa-nacional/pedir'
            };
        }
    });
})();
