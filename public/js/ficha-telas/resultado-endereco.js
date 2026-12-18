/* Resultado de localizar pessoa (endereço, contatos e CPF pelo nome): os textos vêm prontos do servidor (os mesmos do PDF, App\Support\Reports\LaudoPessoa);
 * aqui só a cor do selo, as listas e os botões de copiar. */
(function () {
    'use strict';
    var F = window.FichaTela;
    var SELO = { info: ['#E2EC6E', '#092518'], amarelo: ['#FCD34D', '#3B2503'], cinza: ['#B8C9BD', '#092518'] };
    // O CEP vai à parte para não quebrar no hífen.
    var visto = function (x) { var i = x.valor.lastIndexOf('CEP '), c = i < 0 ? x.valor.length : i; return { valor: x.valor.slice(0, c), cep: x.valor.slice(c), visto: /^\d/.test(x.visto) ? 'Visto em ' + x.visto : x.visto || '' }; };

    F.definir('resultado-endereco', class extends F.Resultado {
        // `qual`: qual botão mostra o aviso (o do endereço ou o CPF de uma das pessoas).
        copiar(texto, qual, pronto) {
            var eu = this, dizer = function (t) { eu.setState({ copiou: t, qual: qual }); setTimeout(function () { eu.setState({ copiou: '' }); }, 2500); };
            if (!navigator.clipboard) { dizer('Selecione o texto para copiar'); return; }
            navigator.clipboard.writeText(texto).then(function () { dizer(pronto); }, function () { dizer('Selecione o texto para copiar'); });
        }
        valores() {
            var eu = this, d = this.dados, s = SELO[d.sinal.cor] || SELO.cinza, listas = [];
            var rua = d.campos.find(function (c) { return c.rotulo === 'Rua e número'; }), resto = d.campos.filter(function (c) { return c !== rua; });
            if (d.outros.length) listas.push({ titulo: d.tituloOutros, linhas: d.outros.map(visto) });
            if (d.telefones.length) listas.push({ titulo: 'Telefones', linhas: d.telefones.map(visto) });
            if (d.emails.length) listas.push({ titulo: 'E-mails', linhas: d.emails.map(visto) });
            var rotulo = function (qual, normal) { return eu.state.copiou && eu.state.qual === qual ? eu.state.copiou : normal; };
            return Object.assign(this.doEnvio(), {
                selo: { texto: d.sinal.rotulo, fundo: s[0], tinta: s[1] }, titulo: rua ? rua.valor : d.sinal.titulo, frase: d.sinal.frase, consulta: d.ficha.toUpperCase(),
                candidatos: d.candidatos.map(function (p, i) { return { criar: p.criar, csrf: document.querySelector('meta[name="csrf-token"]')?.content, nome: p.nome, campos: p.campos, rotulo: rotulo(i, 'Copiar o CPF'), copiar: function () { eu.copiar(p.cpf, i, 'CPF copiado'); } }; }),
                campos: resto.length ? resto : false,
                avisos: d.avisos, listas: listas, limite: d.limite,
                podeCopiar: Boolean(d.copiar), rotuloCopiar: rotulo('endereco', 'Copiar o endereço'), copiar: function () { eu.copiar(d.copiar, 'endereco', 'Endereço copiado'); }
            });
        }
    });
})();
