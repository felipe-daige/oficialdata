/* Ficha do Imóvel: formulário da certidão por tipo. Estado → cidade → cartório (rol do ONR que vem do servidor da
 * Ficha) e certidão → forma de pedir → campos (catálogo embutido na página). Quem valida é sempre o servidor. */
(function () {
    'use strict';
    var caixa = document.getElementById('ficha-certidao');
    var form = document.getElementById('ficha-form');
    if (!caixa || !form) return;

    var catalogo = JSON.parse(caixa.dataset.catalogo || '{}');
    var campo = function (nome) { return form.querySelector('[name="certidao[' + nome + ']"]'); };
    var uf = campo('uf'), cidade = campo('municipio'), cartorio = campo('cartorio');
    var chave = campo('chave'), pedidoPor = campo('pedido_por'), caixaCampos = document.getElementById('certidao-campos');
    var rol = { municipios: [] };

    var opcoes = function (sel, lista, vazio) {
        sel.textContent = '';
        var primeira = document.createElement('option');
        primeira.value = '';
        primeira.textContent = vazio;
        sel.appendChild(primeira);
        lista.forEach(function (par) {
            var o = document.createElement('option');
            o.value = par[0];
            o.textContent = par[1];
            sel.appendChild(o);
        });
        sel.disabled = lista.length === 0;
    };
    // Mudança feita pelo código também invalida o valor exato já mostrado (ficha-compra.js ouve `input`).
    var avisar = function (el) { el.dispatchEvent(new Event('input', { bubbles: true })); };

    var carregarCidades = function () {
        opcoes(cidade, [], uf.value ? 'Carregando as cidades...' : 'Escolha o estado primeiro');
        opcoes(cartorio, [], 'Escolha a cidade primeiro');
        if (!uf.value) return;
        fetch(caixa.dataset.cartorios + encodeURIComponent(uf.value), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : { municipios: [] }; })
            .then(function (j) {
                rol = j;
                var lista = (j.municipios || []).map(function (m) { return [m.municipio, m.municipio]; });
                opcoes(cidade, lista, lista.length ? 'Escolha a cidade' : 'Nenhum cartório atendido neste estado');
            })
            .catch(function () { opcoes(cidade, [], 'Não deu para carregar as cidades. Tente de novo.'); });
    };

    var carregarCartorios = function () {
        var m = (rol.municipios || []).filter(function (x) { return x.municipio === cidade.value; })[0];
        var lista = m ? m.cartorios.map(function (c) { return [String(c.numero), c.rotulo]; }) : [];
        opcoes(cartorio, lista, lista.length ? 'Escolha o cartório' : 'Escolha a cidade primeiro');
        if (lista.length === 1) { cartorio.value = lista[0][0]; avisar(cartorio); }
    };

    var mascaras = new Map([
        ['matricula', 'matricula'], ['documento', 'documento'], ['conjuge1_cpf', 'documento'],
        ['conjuge2_cpf', 'documento'], ['nome', 'nome'], ['conjuge1_nome', 'nome'],
        ['conjuge2_nome', 'nome'], ['condominio', 'nome'], ['safra', 'safra'],
    ]);

    var desenharCampos = function () {
        var c = catalogo[chave.value];
        var p = c && c.pedidos[pedidoPor.value];
        caixaCampos.textContent = '';
        (p ? p.campos : []).forEach(function (f) {
            var rotulo = document.createElement('label');
            rotulo.className = 'a-campo';
            rotulo.appendChild(document.createTextNode(f.rotulo));
            var entrada;
            if (f.campo === 'tipo_pessoa') {
                entrada = document.createElement('select');
                [['PF', 'Pessoa física'], ['PJ', 'Empresa']].forEach(function (par) {
                    var o = document.createElement('option');
                    o.value = par[0];
                    o.textContent = par[1];
                    entrada.appendChild(o);
                });
            } else {
                entrada = document.createElement('input');
                if (f.campo === 'data' || f.campo === 'data_casamento') {
                    var hoje = new Date();
                    entrada.type = 'date';
                    entrada.max = [hoje.getFullYear(), hoje.getMonth() + 1, hoje.getDate()]
                        .map(function (parte) { return String(parte).padStart(2, '0'); }).join('-');
                }
                if (mascaras.has(f.campo)) entrada.dataset.mascara = mascaras.get(f.campo);
                if (f.campo === 'conjuge1_cpf' || f.campo === 'conjuge2_cpf') entrada.dataset.aceita = 'cpf';
            }
            entrada.name = 'certidao[campos][' + f.campo + ']';
            entrada.required = !!f.obrigatorio;
            rotulo.appendChild(entrada);
            caixaCampos.appendChild(rotulo);
        });
    };

    var desenharPedidos = function () {
        var c = catalogo[chave.value];
        var lista = c ? Object.keys(c.pedidos).map(function (pp) { return [pp, c.pedidos[pp].rotulo]; }) : [];
        opcoes(pedidoPor, lista, c ? 'Escolha' : 'Escolha a certidão primeiro');
        if (lista.length) pedidoPor.value = lista[0][0];
        desenharCampos();
        avisar(pedidoPor);
    };

    uf.addEventListener('change', carregarCidades);
    cidade.addEventListener('change', carregarCartorios);
    pedidoPor.addEventListener('change', desenharCampos);
    if (chave.tagName === 'SELECT') chave.addEventListener('change', desenharPedidos);
    if (chave.value) desenharCampos();
    if (uf.value) carregarCidades();
})();
