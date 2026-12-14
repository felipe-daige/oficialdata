/* Ficha do Imóvel: formulário da pesquisa qualificada. Estado → cidade → cartórios (caixas, até 30), do rol do ONR
 * que vem do servidor da Ficha. Quem valida é sempre o servidor. */
(function () {
    'use strict';
    var caixa = document.getElementById('ficha-qualificada');
    var form = document.getElementById('ficha-form');
    if (!caixa || !form) return;

    var MAX = 30;
    var uf = form.querySelector('select[name="uf"]');
    var cidade = form.querySelector('[name="qualificada[municipio]"]');
    var grupo = document.getElementById('qualificada-cartorios');
    var lista = document.getElementById('qualificada-lista');
    var todos = document.getElementById('qualificada-todos');
    var rol = { municipios: [] };

    // Mudança feita pelo código também invalida o valor exato já mostrado (ficha-compra.js ouve `input`).
    var avisar = function (el) { el.dispatchEvent(new Event('input', { bubbles: true })); };

    var opcoesCidade = function (nomes, vazio) {
        cidade.textContent = '';
        var primeira = document.createElement('option');
        primeira.value = '';
        primeira.textContent = vazio;
        cidade.appendChild(primeira);
        nomes.forEach(function (n) {
            var o = document.createElement('option');
            o.value = n;
            o.textContent = n;
            cidade.appendChild(o);
        });
        cidade.disabled = nomes.length === 0;
    };

    var limparCartorios = function () {
        lista.textContent = '';
        grupo.hidden = true;
    };

    var marcadas = function () { return lista.querySelectorAll('input[type="checkbox"]:checked').length; };

    // No limite, as caixas ainda livres ficam travadas: o servidor recusaria o 31º de qualquer jeito.
    var travar = function () {
        var cheio = marcadas() >= MAX;
        lista.querySelectorAll('input[type="checkbox"]').forEach(function (c) { c.disabled = cheio && !c.checked; });
    };

    var carregarCidades = function () {
        opcoesCidade([], uf.value ? 'Carregando as cidades...' : 'Escolha o estado primeiro');
        limparCartorios();
        if (!uf.value) return;
        fetch(caixa.dataset.cartorios + encodeURIComponent(uf.value), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : { municipios: [] }; })
            .then(function (j) {
                rol = j;
                var nomes = (j.municipios || []).map(function (m) { return m.municipio; });
                opcoesCidade(nomes, nomes.length ? 'Escolha a cidade' : 'Nenhum cartório atendido neste estado');
            })
            .catch(function () { opcoesCidade([], 'Não deu para carregar as cidades. Tente de novo.'); });
    };

    var carregarCartorios = function () {
        limparCartorios();
        var m = (rol.municipios || []).filter(function (x) { return x.municipio === cidade.value; })[0];
        if (!m) return;
        m.cartorios.forEach(function (c) {
            var rotulo = document.createElement('label');
            var caixinha = document.createElement('input');
            caixinha.type = 'checkbox';
            caixinha.name = 'qualificada[cartorios][]';
            caixinha.value = String(c.numero);
            caixinha.checked = m.cartorios.length === 1;
            rotulo.appendChild(caixinha);
            rotulo.appendChild(document.createTextNode(' ' + c.rotulo));
            lista.appendChild(rotulo);
        });
        todos.hidden = m.cartorios.length < 2;
        grupo.hidden = false;
        travar();
        avisar(cidade);
    };

    uf.addEventListener('change', carregarCidades);
    cidade.addEventListener('change', carregarCartorios);
    lista.addEventListener('change', function () { travar(); avisar(lista); });
    todos.addEventListener('click', function () {
        var caixas = lista.querySelectorAll('input[type="checkbox"]');
        var marcar = marcadas() < Math.min(caixas.length, MAX);
        var n = 0;
        caixas.forEach(function (c) {
            c.checked = marcar && n < MAX;
            if (c.checked) n++;
        });
        travar();
        avisar(lista);
    });
    if (uf.value) carregarCidades();
})();
