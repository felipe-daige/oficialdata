/* Ficha do Imóvel: o visor do PDF do pedido e a janela "Gerar com a minha marca" (16/12/2026).
 * As páginas chegam em imagem (App\Support\Ficha\PaginasPdf): abas para o documento original e o relatório FichaDoImovel, zoom,
 * contagem de páginas e tela cheia. No celular, ao lado do resultado, viram miniaturas que abrem em tela cheia.
 * A tela cheia entra no histórico: o voltar do celular fecha a janela, não a página. */
(function () {
    'use strict';
    var visor = document.querySelector('[data-visor]'), dialogo = document.querySelector('[data-visor-dialogo]');
    var marca = document.querySelector('[data-marca]');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var api = {};

    if (visor) {
        var ZOOM = [0.6, 0.8, 1, 1.25, 1.5, 2], zoom = 2;
        var palco = visor.querySelector('[data-visor-palco]'), conta = visor.querySelector('[data-visor-conta]');
        var folhas = Array.from(palco.querySelectorAll('.t-visor__folha'));
        var aba = visor.dataset.aba;
        var registros = palco.querySelector('[data-registros]');
        // O relatório é o PDF inteiro; o documento original, só as folhas do órgão.
        var daAba = function (a) { return a === 'ficha' ? folhas : folhas.filter(function (f) { return f.dataset.tipo === a; }); };
        var resumo = function (a) { return registros && a === 'original' ? registros.querySelectorAll('.t-registro').length + ' fontes' : ''; };
        var contar = function (n) {
            if (resumo(aba)) {
                conta.textContent = resumo(aba);
                conta.title = '';
                return;
            }
            var t = daAba(aba).length; conta.textContent = !t ? '' : t === 1 ? '1 página' : n + ' de ' + t; conta.title = t <= 1 ? '' : 'Página ' + n + ' de ' + t;
        };

        var escolher = function (a) {
            aba = a;
            if (registros) registros.hidden = a !== 'original';
            visor.dataset.aba = a;
            folhas.forEach(function (f) { f.toggleAttribute('data-fora', daAba(a).indexOf(f) < 0); });
            visor.querySelectorAll('[data-visor-aba]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.visorAba === a)); });
            palco.scrollTop = 0;
            palco.scrollLeft = 0;
            contar(1);
        };
        visor.querySelectorAll('[data-visor-aba]').forEach(function (b) { b.addEventListener('click', function () { escolher(b.dataset.visorAba); }); });

        // Ao voltar pelo histórico, o navegador pode restaurar a última aba e a rolagem.
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) escolher('ficha');
        });

        var menos = visor.querySelector('[data-visor-zoom="-1"]'), mais = visor.querySelector('[data-visor-zoom="1"]');
        [menos, mais].forEach(function (b) {
            b.addEventListener('click', function () {
                zoom = Math.max(0, Math.min(ZOOM.length - 1, zoom + Number(b.dataset.visorZoom)));
                palco.style.setProperty('--zoom', ZOOM[zoom]);
                menos.disabled = zoom === 0;
                mais.disabled = zoom === ZOOM.length - 1;
            });
        });

        // A página à vista é a que passa pelo meio do palco (ao lado do resultado ele rola sozinho; no "PDF" do topo, a página).
        if ('IntersectionObserver' in window) {
            var olho = new IntersectionObserver(function (es) {
                es.forEach(function (e) { if (e.isIntersecting && !e.target.hasAttribute('data-fora')) contar(daAba(aba).indexOf(e.target) + 1); });
            }, { root: visor.classList.contains('t-visor--lado') ? palco : null, rootMargin: '-45% 0px -45% 0px' });
            folhas.forEach(function (f) { olho.observe(f); });
        }
        contar(1);

        // No visor expandido só entram páginas do PDF. A lista de fontes fica no pedido.
        var cheia = dialogo.querySelector('[data-cheia-palco]');
        var contador = dialogo.querySelector('[data-cheia-conta]');
        var anterior = dialogo.querySelector('[data-passo="-1"]'), proxima = dialogo.querySelector('[data-passo="1"]');
        var pagina = 0, escala = 2, posicaoEscolhida = null;
        function atualizarPagina() {
            var total = cheia.children.length;
            if (!total) return;
            var atual = Math.min(pagina, total - 1);
            // Várias páginas podem caber juntas. Preserve a escolhida até a pessoa rolar.
            if (cheia.scrollTop !== posicaoEscolhida && cheia.scrollHeight > cheia.clientHeight) {
                posicaoEscolhida = null;
                // Em telas altas ou com zoom reduzido, o meio da tela pode já estar na folha seguinte.
                var limite = cheia.getBoundingClientRect().top + Math.min(cheia.clientHeight / 2, 100);
                while (atual > 0 && cheia.children[atual].getBoundingClientRect().top > limite) atual--;
                while (atual < total - 1 && cheia.children[atual + 1].getBoundingClientRect().top <= limite) atual++;
                if (cheia.scrollTop + cheia.clientHeight >= cheia.scrollHeight - 1) atual = total - 1;
            }
            pagina = atual;
            var texto = (atual + 1) + ' de ' + total;
            if (contador.textContent !== texto) contador.textContent = texto;
            anterior.disabled = atual === 0;
            proxima.disabled = atual === total - 1;
        }
        function ir(indice) {
            var folha = cheia.children[indice];
            if (!folha) return;
            pagina = indice;
            cheia.scrollTop = folha.offsetTop - cheia.firstElementChild.offsetTop;
            posicaoEscolhida = cheia.scrollTop;
            atualizarPagina();
        }
        cheia.addEventListener('scroll', atualizarPagina, { passive: true });
        window.addEventListener('resize', function () { if (dialogo.open) atualizarPagina(); });
        anterior.addEventListener('click', function () { ir(pagina - 1); });
        proxima.addEventListener('click', function () { ir(pagina + 1); });
        function ampliar(nivel) {
            var folha = cheia.children[pagina];
            var fracao = folha ? (cheia.scrollTop - folha.offsetTop) / folha.offsetHeight : 0;
            escala = nivel;
            cheia.style.setProperty('--escala', ZOOM[escala]);
            dialogo.querySelector('[data-escala="0"]').textContent = Math.round(ZOOM[escala] * 100) + '%';
            dialogo.querySelector('[data-escala="-1"]').disabled = escala === 0;
            dialogo.querySelector('[data-escala="1"]').disabled = escala === ZOOM.length - 1;
            if (folha) cheia.scrollTop = folha.offsetTop + fracao * folha.offsetHeight;
            posicaoEscolhida = cheia.scrollTop;
            cheia.scrollLeft = (cheia.scrollWidth - cheia.clientWidth) / 2;
            atualizarPagina();
        }
        dialogo.querySelectorAll('[data-escala]').forEach(function (b) {
            b.addEventListener('click', function () {
                var passo = Number(b.dataset.escala);
                ampliar(passo ? escala + passo : 2);
            });
        });
        function abrir(a, indice) {
            if (!daAba(a).length) a = 'ficha';
            if (!dialogo.open) {
                dialogo.showModal();
                history.pushState({ visor: true }, '');
            }
            dialogo.dataset.aba = a;
            dialogo.querySelectorAll('[data-cheia-aba]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.cheiaAba === a)); });
            cheia.replaceChildren();
            pagina = 0;
            ampliar(2);
            daAba(a).forEach(function (f) {
                var fig = document.createElement('figure'), img = f.querySelector('img').cloneNode();
                img.loading = 'lazy';
                fig.appendChild(img);
                cheia.appendChild(fig);
            });
            ir(indice || 0);
        }
        dialogo.querySelectorAll('[data-cheia-aba]').forEach(function (b) {
            b.addEventListener('click', function () { abrir(b.dataset.cheiaAba); });
        });
        dialogo.querySelector('[data-visor-fechar]').addEventListener('click', function () { dialogo.close(); });
        dialogo.addEventListener('close', function () { if (history.state && history.state.visor) history.back(); });
        window.addEventListener('popstate', function () { if (dialogo.open) dialogo.close(); });
        visor.querySelector('[data-visor-cheia]').addEventListener('click', function () { abrir(aba); });
        folhas.forEach(function (f) {
            f.querySelector('[data-visor-abrir]').addEventListener('click', function () { // A folha que está na aba aberta abre nela; a miniatura do celular, na aba dela.
                var a = daAba(aba).indexOf(f) >= 0 ? aba : f.dataset.tipo;
                abrir(a, daAba(a).indexOf(f));
            });
        });

        palco.addEventListener('click', function (e) {
            if (e.target.closest('[data-ver-anexo]')) abrir('original', 0);
        });

        // Enviar: no celular abre o menu de enviar (WhatsApp, e-mail) com o PDF; onde não dá, baixa.
        var enviar = dialogo.querySelector('[data-visor-enviar]'), textoEnviar = enviar.querySelector('span'), pdf = visor.dataset.pdf;
        enviar.addEventListener('click', function () {
            if (!navigator.canShare || !window.File) { location.href = pdf; return; }
            textoEnviar.textContent = 'Preparando';
            fetch(pdf, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(); return r.blob(); }).then(function (b) {
                var arquivo = new File([b], 'ficha-do-imovel.pdf', { type: 'application/pdf' });
                if (!navigator.canShare({ files: [arquivo] })) throw new Error();
                textoEnviar.textContent = 'Enviar';
                return navigator.share({ files: [arquivo] });
            }).catch(function (e) { textoEnviar.textContent = 'Enviar'; if (!e || e.name !== 'AbortError') location.href = pdf; });
        });

        api.abrir = function (a) { abrir(daAba(a).length ? a : aba, 0); };
        api.escolher = escolher;
    }

    if (marca) {
        var gerar = marca.querySelector('[data-marca-gerar]'), aviso = marca.querySelector('[data-marca-aviso]'), acoes = marca.querySelector('[data-marca-acoes]');
        var gerou = false;
        var link = function (texto, href, classe, novaAba) {
            var a = document.createElement('a');
            a.className = classe;
            a.href = href;
            a.textContent = texto;
            if (novaAba) { a.target = '_blank'; a.rel = 'noopener'; }
            return a;
        };
        api.marca = function () { if (dialogo && dialogo.open) dialogo.close(); marca.showModal(); };
        document.querySelectorAll('[data-marca-abrir]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); api.marca(); }); });
        // Voltou de salvar a marca: a janela abre de novo, pronta para gerar.
        if (location.hash === '#marca') {
            history.replaceState(history.state, '', location.pathname + location.search);
            marca.showModal();
        }
        if (gerar) {
            gerar.addEventListener('click', function () {
                gerar.disabled = true;
                gerar.textContent = 'Gerando o PDF';
                marca.setAttribute('aria-busy', 'true');
                aviso.replaceChildren();
                fetch(marca.dataset.gerar, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, credentials: 'same-origin' })
                    .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw j; return j; }); })
                    .then(function (j) {
                        gerou = true;
                        acoes.replaceChildren(link('Abrir o PDF com a minha marca', j.url, 'a-btn', true), link('Baixar', j.url + '?baixar=1', 'a-btn a-btn--linha', false));
                        aviso.textContent = 'Pronto. O PDF com a sua marca fica guardado neste pedido.';
                    })
                    .catch(function (j) {
                        gerar.disabled = false;
                        gerar.textContent = 'Gerar o PDF com a minha marca';
                        aviso.textContent = (j && j.erro) || 'Não conseguimos gerar agora. Nada foi cobrado. Tente de novo em alguns minutos.';
                        if (j && j.acao) { aviso.append(' '); aviso.appendChild(link(j.acao.rotulo, j.acao.url, 'a-link', false)); }
                    })
                    .then(function () { marca.removeAttribute('aria-busy'); });
            });
        }
        // Gerado: a tela troca o botão por "Abrir com a minha marca".
        marca.addEventListener('close', function () { if (gerou) location.reload(); });
    }

    window.FichaVisor = api;
})();
