/* Ficha do Imóvel: formulário do monitor da matrícula. Estado → cidade → cartório (rol do ONR que vem do servidor
 * da Ficha). O valor exato é cotado pelo robô (ficha-compra.js). Quem valida é sempre o servidor. */
(function () {
    'use strict';
    // Serve ao monitor e ao e-Protocolo: o prefixo dos campos vem de `data-cascata` (09/12/2026).
    var caixa = document.querySelector('[data-cascata]');
    var form = document.getElementById('ficha-form');
    if (!caixa || !form) return;

    var prefixo = caixa.dataset.cascata || 'monitor';
    var campo = function (nome) { return form.querySelector('[name="' + prefixo + '[' + nome + ']"]'); };
    var uf = campo('uf'), cidade = campo('municipio'), cartorio = campo('cartorio');
    var rol = { municipios: [] };
    var normal = function (t) { return String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().trim(); };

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
                // Vindo do Vigia: a cidade e o cartório do imóvel, se estiverem na lista (sem acento e caixa).
                var quer = normal(caixa.dataset.municipio || '');
                var achada = quer ? lista.filter(function (par) { return normal(par[0]) === quer; })[0] : null;
                if (achada) {
                    cidade.value = achada[0];
                    carregarCartorios();
                    if (caixa.dataset.cartorio && cartorio.querySelector('option[value="' + caixa.dataset.cartorio + '"]')) { cartorio.value = caixa.dataset.cartorio; avisar(cartorio); }
                    delete caixa.dataset.municipio;
                }
            })
            .catch(function () { opcoes(cidade, [], 'Não deu para carregar as cidades. Tente de novo.'); });
    };

    var carregarCartorios = function () {
        var m = (rol.municipios || []).filter(function (x) { return x.municipio === cidade.value; })[0];
        var lista = m ? m.cartorios.map(function (c) { return [String(c.numero), c.rotulo]; }) : [];
        opcoes(cartorio, lista, lista.length ? 'Escolha o cartório' : 'Escolha a cidade primeiro');
        if (lista.length === 1) { cartorio.value = lista[0][0]; avisar(cartorio); }
    };

    uf.addEventListener('change', carregarCidades);
    cidade.addEventListener('change', carregarCartorios);
    if (uf.value) carregarCidades();
})();
