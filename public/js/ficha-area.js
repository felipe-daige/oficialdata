/* Ficha do Imóvel, área logada: o carimbo e a lista do "antes de assinar" da ficha simples, a espera da leitura e a régua
 * do crédito. Sem JavaScript tudo continua a funcionar por links. */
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

    ligarFicha();

    // Matrícula sendo explicada: pergunta de 20 em 20 segundos e só recarrega quando a leitura chegou (o servidor para em
    // 30 minutos). Recarregar a cada vez faria a animação piscar do começo.
    setInterval(function () {
        if (!document.querySelector('[data-lendo]') || document.querySelector('#ficha-tela[data-andamento]') || document.visibilityState !== 'visible') return;
        fetch(window.location.href, { headers: { Accept: 'text/html' } })
            .then(function (r) { return r.ok ? r.text() : 'data-lendo'; })
            .then(function (html) { if (html.indexOf('data-lendo') === -1) window.location.reload(); })
            .catch(function () { /* sem rede: tenta na próxima */ });
    }, 20000);

    // Régua do crédito: um pedaço por ficha; o clique destaca a linha dela no extrato.
    var regua = document.querySelector('.a-regua__barra');
    if (regua) {
        regua.querySelectorAll('button[data-mov]').forEach(function (b) {
            b.addEventListener('click', function () {
                var ligar = b.getAttribute('aria-pressed') !== 'true';
                regua.querySelectorAll('button[data-mov]').forEach(function (o) { o.setAttribute('aria-pressed', 'false'); });
                document.querySelectorAll('.a-extrato li[data-mov]').forEach(function (tr) { tr.dataset.sel = 'false'; });
                if (!ligar) return;
                b.setAttribute('aria-pressed', 'true');
                var tr = document.querySelector('.a-extrato li[data-mov="' + b.dataset.mov + '"]');
                if (tr) { tr.dataset.sel = 'true'; tr.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
            });
        });
    }
})();
