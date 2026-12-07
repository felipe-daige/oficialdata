/* Ficha do Imóvel, área logada: busca e filtro da lista, ficha aberta sem recarregar, lista do
 * "antes de assinar" e a régua do crédito. Sem JavaScript tudo continua a funcionar por links. */
(function () {
    'use strict';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    // A ficha aberta: o carimbo bate e a lista marcável fica guardada no pedido.
    var ligarFicha = function () {
        var f = document.getElementById('ficha-pedido');
        if (!f) return;
        var carimbo = f.querySelector('.a-carimbo');
        if (carimbo) carimbo.dataset.anim = 'a';
        f.querySelectorAll('.a-fazer input[data-item]').forEach(function (i) {
            i.addEventListener('change', function () {
                fetch(f.dataset.feito, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ item: Number(i.dataset.item), feito: i.checked })
                }).then(function (r) { if (!r.ok) throw new Error(); }).catch(function () { i.checked = !i.checked; });
            });
        });
    };

    var fichario = document.getElementById('a-fichario');
    if (fichario) {
        fichario.dataset.caminho = location.pathname;
        fichario.querySelectorAll('[data-js]').forEach(function (e) { e.hidden = false; });
        var busca = document.getElementById('a-busca'), meus = false;
        var seg = fichario.querySelectorAll('[data-meus]');
        var filtrar = function () {
            var q = (busca.value || '').trim().toLowerCase(), algum = false;
            fichario.querySelectorAll('.a-urgente, .a-lista li[data-busca]').forEach(function (e) {
                var ok = (!meus || e.dataset.meu === '1') && (!q || e.dataset.busca.indexOf(q) !== -1);
                e.hidden = !ok;
                if (ok) algum = true;
            });
            fichario.querySelectorAll('[data-grupo]').forEach(function (g) {
                var n = g.querySelectorAll('li:not([hidden])').length;
                g.hidden = n === 0;
                g.querySelector('[data-conta]').textContent = n;
            });
            fichario.querySelector('.a-nada').hidden = algum;
        };
        var escolher = function (valor) {
            meus = valor;
            seg.forEach(function (b) { b.setAttribute('aria-pressed', String((b.dataset.meus === '1') === meus)); });
            filtrar();
        };
        busca.addEventListener('input', filtrar);
        seg.forEach(function (b) { b.addEventListener('click', function () { escolher(b.dataset.meus === '1'); }); });
        fichario.querySelector('[data-limpar]').addEventListener('click', function () { busca.value = ''; escolher(false); busca.focus(); });

        var painel = document.createElement('dialog');
        painel.className = 'pedido-painel pedido-painel--detalhe';
        painel.setAttribute('aria-label', 'Detalhes do pedido');
        if (painel.showModal) {
            fichario.append(painel);
            fichario.classList.add('a-fichario--painel');
            painel.append(document.getElementById('a-detalhe'));
            if (fichario.dataset.aberto === 'true') painel.showModal();
            painel.addEventListener('cancel', function (event) {
                event.preventDefault();
                if (history.state && history.state.ficha) history.back();
                else window.location.assign(painel.querySelector('.a-voltar').href);
            });
        }
        // Abrir um pedido troca só a ficha; o endereço muda para o do pedido (o mesmo link do e-mail).
        var abrir = function (url, empilhar) {
            fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html'), novo = doc.getElementById('a-detalhe');
                    if (!novo) { window.location.assign(url); return; }
                    document.getElementById('a-detalhe').replaceWith(document.adoptNode(novo));
                    fichario.dataset.aberto = 'true';
                    if (painel.showModal && !painel.open) painel.showModal();
                    fichario.querySelectorAll('[data-item]').forEach(function (a) {
                        if (a.href === url) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
                    });
                    fichario.dataset.caminho = new URL(url).pathname;
                    if (empilhar) history.pushState({ ficha: url }, '', url);
                    document.title = doc.title;
                    ligarFicha();
                    if (window.FichaPedido) window.FichaPedido.iniciar();
                    if (!fichario.querySelector('.a-lista').getClientRects().length) window.scrollTo(0, 0);
                })
                .catch(function () { window.location.assign(url); });
        };
        fichario.addEventListener('click', function (e) {
            var a = e.target.closest('a[data-item]');
            if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
            e.preventDefault();
            abrir(a.href, true);
        });
        window.addEventListener('popstate', function () { if (location.pathname !== fichario.dataset.caminho) window.location.reload(); });
    }
    ligarFicha();

    // Régua do crédito: um pedaço por ficha; o clique destaca a linha dela no extrato.
    var regua = document.querySelector('.a-regua__barra');
    if (regua) {
        regua.querySelectorAll('button[data-mov]').forEach(function (b) {
            b.addEventListener('click', function () {
                var ligar = b.getAttribute('aria-pressed') !== 'true';
                regua.querySelectorAll('button[data-mov]').forEach(function (o) { o.setAttribute('aria-pressed', 'false'); });
                document.querySelectorAll('.a-tabela tr[data-mov]').forEach(function (tr) { tr.dataset.sel = 'false'; });
                if (!ligar) return;
                b.setAttribute('aria-pressed', 'true');
                var tr = document.querySelector('.a-tabela tr[data-mov="' + b.dataset.mov + '"]');
                if (tr) { tr.dataset.sel = 'true'; tr.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
            });
        });
    }
})();
