/* Resultado do Kit da escritura: a pasta e até quando cada certidão vale. Só o inteiro teor e a trabalhista têm prazo com regra
 * conhecida; nas outras a barra diz "veja na certidão" em vez de prometer um prazo. */
(function () {
    'use strict';
    var F = window.FichaTela, DIAS = 60, DIA = 864e5;
    var MESES = 'janeiro fevereiro março abril maio junho julho agosto setembro outubro novembro dezembro'.split(' '), SEMANA = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    var escrito = function (d) { return (d.getDate() === 1 ? '1º' : d.getDate()) + ' de ' + MESES[d.getMonth()]; };
    var hoje = new Date(); hoje.setHours(12, 0, 0, 0);

    F.definir('resultado-kit', class extends F.Resultado {
        constructor(dados, pagina) { super(dados, pagina); this.state.dia = Math.min(14, DIAS); }
        valores() {
            var eu = this, d = this.dados, dia = Number(this.state.dia), data = new Date(hoje.getTime() + dia * DIA);
            var docs = d.documentos.filter(function (x) { return x.emitida; }).map(function (x) {
                // Validade contada da emissão; sem data de emissão na certidão, não há conta a fazer.
                var fim = x.dias && x.emissao ? new Date(new Date(x.emissao + 'T12:00:00').getTime() + x.dias * DIA) : null;
                return Object.assign({ fim: fim, resta: fim ? Math.round((fim - hoje) / DIA) : null }, x);
            }).sort(function (a, b) { return (a.resta === null ? 999 : a.resta) - (b.resta === null ? 999 : b.resta); });
            var faltam = d.documentos.filter(function (x) { return !x.emitida; }), fora = docs.filter(function (x) { return x.resta !== null && x.resta < dia; });
            var n = docs.length, as = n === 1 ? 'a certidão' : 'as ' + n + ' certidões', quem = escrito(data), curto = function (x) { return x.documento.replace(/^Certidão (da |de |do )?/i, '').replace(/^./, function (c) { return c.toUpperCase(); }).split(/[(,]/)[0].trim() + (d.pessoas.length > 1 && x.pessoa ? ', ' + x.pessoa.split(' ')[0] : ''); };
            var marcas = [{ classe: 'some', l: '0', t: '0', nome: 'hoje' }];
            for (var i = 12; i <= DIAS; i++) { var m = new Date(hoje.getTime() + i * DIA); if (m.getDate() === 1) marcas.push({ classe: '', l: i / DIAS * 100 + '%', t: i > 52 ? '-100%' : '-50%', nome: escrito(m) }); }
            return Object.assign(this.doEnvio(), {
                pdf: d.pdf, sub: [d.titulo, d.onde, d.nota].filter(Boolean).join(' · '), dia: dia, altura: 54 + n * 49 + 'px',
                titulo: dia === 0 ? 'Assinando hoje, ' + as + (n === 1 ? ' vale' : ' valem') : !fora.length ? 'Em ' + quem + ', ' + as + (n === 1 ? ' ainda vale' : ' ainda valem') : 'Em ' + quem + ', ' + (fora.length === 1 ? '1 certidão já terá vencido' : fora.length + ' certidões já terão vencido'),
                venceu: fora.length > 0, vale: !fora.length, refazer: 'Pedir o kit de novo', refazerUrl: d.pedirDeNovo,
                arrastar: function (e) { eu.setState({ dia: Number(e.target.value) }); }, x: 'calc(' + dia / DIAS * 100 + '% + ' + (13 - dia / DIAS * 26) + 'px)', data: dia === 0 ? 'hoje' : SEMANA[data.getDay()] + ', ' + quem, marcas: marcas,
                barras: docs.map(function (x) {
                    var v = x.resta !== null && x.resta < dia, livre = x.resta === null, w = livre ? DIAS : Math.max(1, Math.min(x.resta, DIAS));
                    return { nome: curto(x), ate: livre ? 'veja na certidão' : 'até ' + escrito(x.fim), peso: v ? 800 : 500, tinta: v ? '#FCD34D' : '#B8C9BD', w: 'calc(13px + ' + w / DIAS + ' * (100% - 26px)' + (livre || x.resta > DIAS ? ' + 13px' : '') + ')', canto: livre || x.resta > DIAS ? '8px 0 0 8px' : '8px', cor: v ? '#FCD34D' : livre ? 'repeating-linear-gradient(135deg, #3F8C66 0 10px, #2F7A58 10px 20px)' : '#86CFA6' };
                }),
                papeis: docs.map(function (x) {
                    var v = x.resta !== null && x.resta < dia, ruim = /positiva(?! com efeito)|consta\b/i.test(x.resultado) && !/nada consta|negativa/i.test(x.resultado);
                    return { nome: x.documento + (x.pessoa ? ', ' + x.pessoa : ''), orgao: x.orgao, res: (x.resultado || 'Emitida').toUpperCase(), carimbo: ruim ? 'var(--t-vermelho-p)' : v ? 'var(--t-amarelo-p)' : 'var(--t-verde-p)', tinta: ruim ? 'var(--t-vermelho)' : v ? 'var(--t-amarelo)' : 'var(--t-verde)', borda: v ? 'var(--t-amarelo-b)' : 'var(--t-pauta)',
                        prazo: x.fim ? (v ? 'Vence antes, em ' : 'Vale até ') + escrito(x.fim) : x.porque, corPrazo: v ? 'var(--t-amarelo)' : 'var(--t-suave)', peso: v ? 800 : 500, abrir: function () { F.verPdf(); } };
                }),
                faltam: faltam.map(function (x) { return { a: x.documento + (x.pessoa ? ', ' + x.pessoa : '') + ': não saiu', b: x.orientacao || 'Peça direto no órgão' }; })
                    .concat([['RG, CPF e comprovante de endereço', 'De quem vende e de quem compra'], ['Certidão de casamento atualizada', 'De quem vende e de quem compra'], ['Guia do ITBI paga', 'Quem compra, na prefeitura'], ['Declaração do condomínio', 'Com o síndico, se houver']].map(function (x) { return { a: x[0], b: x[1] }; }))
            });
        }
    });
})();
