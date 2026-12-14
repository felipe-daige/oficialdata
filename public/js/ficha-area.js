/* Ficha do Imóvel, área logada: busca e filtro da lista, ficha aberta sem recarregar, lista do
 * "antes de assinar" e a régua do crédito. Sem JavaScript tudo continua a funcionar por links. */
(function () {
    'use strict';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    var expansaoCpf = document.querySelector('.a-cpf-expansao');
    if (expansaoCpf) {
        var cartoes = document.getElementById(expansaoCpf.getAttribute('aria-controls'));
        var detalhesCpf = Array.from(cartoes.querySelectorAll('.fi-cpf'));
        if (detalhesCpf.length > 1) {
            var todosAbertos = () => detalhesCpf.every(detalhe => detalhe.open);
            var atualizarExpansao = function () {
                var abertos = todosAbertos();
                var rotulo = abertos ? 'Recolher todos' : 'Expandir todos';
                expansaoCpf.textContent = rotulo;
                expansaoCpf.setAttribute('aria-label', rotulo + ' os detalhes de CPF/CNPJ');
                expansaoCpf.setAttribute('aria-expanded', String(abertos));
                if (!detalhesCpf.some(detalhe => detalhe.open)) cartoes.removeAttribute('data-cpf-lista');
            };
            expansaoCpf.addEventListener('click', function () {
                var abrir = !todosAbertos();
                cartoes.toggleAttribute('data-cpf-lista', abrir);
                detalhesCpf.forEach(detalhe => { detalhe.open = abrir; });
                atualizarExpansao();
            });
            detalhesCpf.forEach(detalhe => detalhe.addEventListener('toggle', atualizarExpansao));
            atualizarExpansao();
            expansaoCpf.hidden = false;
        }
    }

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
        var busca = document.getElementById('a-busca'), meus = false, aba = 'todos';
        var seg = fichario.querySelectorAll('[data-meus]');
        var abas = fichario.querySelectorAll('[data-aba]');
        // Busca, "só os meus" e a aba da situação juntos. A faixa do Pix pendente fica em qualquer aba.
        var filtrar = function () {
            var q = (busca.value || '').trim().toLowerCase(), algum = false, todos = 0;
            fichario.querySelectorAll('.a-lista li[data-busca]').forEach(function (e) {
                var ok = (!meus || e.dataset.meu === '1') && (!q || e.dataset.busca.indexOf(q) !== -1);
                e.hidden = !ok;
            });
            fichario.querySelectorAll('[data-grupo]').forEach(function (g) {
                var n = g.querySelectorAll('li:not([hidden])').length, chave = g.dataset.grupo;
                var conta = g.querySelector('[data-conta]'), naAba = fichario.querySelector('[data-aba-conta="' + chave + '"]');
                if (conta) conta.textContent = n;
                if (naAba) naAba.textContent = n;
                if (chave !== 'espera') todos += n;
                g.hidden = n === 0 || (aba !== 'todos' && chave !== 'espera' && chave !== aba);
                if (!g.hidden) algum = true;
            });
            var conta = fichario.querySelector('[data-aba-conta="todos"]');
            if (conta) conta.textContent = todos;
            fichario.querySelector('.a-nada').hidden = algum;
        };
        abas.forEach(function (b) {
            b.addEventListener('click', function () {
                aba = b.dataset.aba;
                abas.forEach(function (o) { o.setAttribute('aria-pressed', String(o === b)); });
                filtrar();
            });
        });
        var escolher = function (valor) {
            meus = valor;
            seg.forEach(function (b) { b.setAttribute('aria-pressed', String((b.dataset.meus === '1') === meus)); });
            filtrar();
        };
        busca.addEventListener('input', filtrar);
        seg.forEach(function (b) { b.addEventListener('click', function () { escolher(b.dataset.meus === '1'); }); });
        fichario.querySelector('[data-limpar]').addEventListener('click', function () { busca.value = ''; aba = 'todos'; abas.forEach(function (o) { o.setAttribute('aria-pressed', String(o.dataset.aba === 'todos')); }); escolher(false); busca.focus(); });

        var listaUrl = fichario.querySelector('.a-voltar').pathname;
        var tituloLista = document.title;
        var retorno = null;
        var requisicao = 0;
        var carregamento = null;
        var marcar = function (selecionado) {
            fichario.querySelectorAll('a[data-item]').forEach(function (a) {
                if (a === selecionado) a.setAttribute('aria-current', 'true');
                else a.removeAttribute('aria-current');
            });
        };
        var limparCarregamento = function (restaurarSelecao) {
            if (!carregamento) return;
            clearTimeout(carregamento.relogio);
            if (carregamento.original) {
                carregamento.detalhe.replaceChildren(carregamento.original);
                carregamento.detalhe.removeAttribute('aria-busy');
                fichario.dataset.aberto = carregamento.aberto;
            }
            if (restaurarSelecao) marcar(carregamento.selecionado);
            carregamento = null;
        };
        // Abrir um pedido troca só a ficha e atualiza o endereço.
        var abrir = function (url, empilhar) {
            var versao = ++requisicao;
            limparCarregamento(true);
            var detalhe = document.getElementById('a-detalhe');
            var atual = {
                detalhe: detalhe,
                aberto: fichario.dataset.aberto,
                selecionado: fichario.querySelector('a[data-item][aria-current="true"]'),
            };
            carregamento = atual;
            marcar(Array.from(fichario.querySelectorAll('a[data-item]')).find(function (a) { return a.href === url; }));
            var esqueleto = window.FichaEsqueleto;
            var lista = fichario.querySelector('.a-lista');
            if (esqueleto) {
                atual.relogio = setTimeout(function () {
                    if (versao !== requisicao) return;
                    var desenho = esqueleto.clonar('ficha');
                    if (!desenho) return;

                    atual.original = document.createDocumentFragment();
                    atual.original.append(...detalhe.childNodes);
                    detalhe.replaceChildren(desenho);
                    detalhe.setAttribute('aria-busy', 'true');
                    fichario.dataset.aberto = 'true';
                    if (!lista.getClientRects().length) window.scrollTo(0, 0);
                }, esqueleto.ATRASO_MS);
            }

            fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
                .then(function (html) {
                    if (versao !== requisicao) return;
                    var doc = new DOMParser().parseFromString(html, 'text/html'), novo = doc.getElementById('a-detalhe');
                    if (!novo) throw new Error();
                    limparCarregamento(false);
                    detalhe.replaceWith(document.adoptNode(novo));
                    fichario.dataset.aberto = 'true';

                    fichario.dataset.caminho = new URL(url).pathname;
                    if (empilhar) history.pushState({ ficha: url }, '', url);
                    document.title = doc.title;
                    ligarFicha();
                    if (window.FichaPedido) window.FichaPedido.iniciar();
                    if (!lista.getClientRects().length) {
                        fichario.querySelector('.a-voltar').focus();
                        window.scrollTo(0, 0);
                    }
                })
                .catch(function () {
                    if (versao !== requisicao) return;
                    limparCarregamento(true);
                    window.location.assign(url);
                });
        };
        fichario.addEventListener('click', function (e) {
            if (e.target.closest('.a-voltar') && retorno && history.state?.ficha && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
                e.preventDefault();
                history.back();
                return;
            }
            var a = e.target.closest('a[data-item]');
            if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
            e.preventDefault();
            if (location.pathname === listaUrl) retorno = { link: a, y: window.scrollY };
            abrir(a.href, true);
        });
        window.addEventListener('pageshow', function (e) {
            if (e.persisted && carregamento) {
                ++requisicao;
                limparCarregamento(true);
            }
        });
        window.addEventListener('popstate', function () {
            ++requisicao;
            limparCarregamento(true);
            if (location.pathname === fichario.dataset.caminho) return;
            if (location.pathname === listaUrl && retorno) {
                fichario.dataset.aberto = 'false';
                fichario.dataset.caminho = listaUrl;
                document.title = tituloLista;
                retorno.link.focus({ preventScroll: true });
                window.scrollTo(0, retorno.y);
                retorno = null;
            } else {
                window.location.reload();
            }
        });
    }
    ligarFicha();

    // Histórico: busca e abas da situação na página aberta; o mês some quando nada dele sobra.
    var historico = document.getElementById('a-historico');
    if (historico) {
        document.querySelectorAll('[data-js]').forEach(function (e) { e.hidden = false; });
        var hBusca = document.getElementById('a-hist-busca'), hAba = 'todos';
        var hAbas = historico.querySelectorAll('[data-aba]');
        var hFiltrar = function () {
            var q = hBusca ? (hBusca.value || '').trim().toLowerCase() : '', algum = false;
            historico.querySelectorAll('li[data-busca]').forEach(function (e) {
                e.hidden = !((hAba === 'todos' || e.dataset.grupo === hAba) && (!q || e.dataset.busca.indexOf(q) !== -1));
            });
            historico.querySelectorAll('[data-mes]').forEach(function (m) {
                var n = m.querySelectorAll('li:not([hidden])').length;
                m.hidden = n === 0;
                m.querySelector('[data-conta]').textContent = n + (n === 1 ? ' pedido' : ' pedidos');
                if (n) algum = true;
            });
            var nada = historico.querySelector('.a-nada');
            if (nada) nada.hidden = algum;
        };
        if (hBusca) hBusca.addEventListener('input', hFiltrar);
        hAbas.forEach(function (b) {
            b.addEventListener('click', function () {
                hAba = b.dataset.aba;
                hAbas.forEach(function (o) { o.setAttribute('aria-pressed', String(o === b)); });
                hFiltrar();
            });
        });
    }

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
