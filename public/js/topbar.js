/**
 * Topbar autenticada: trilha que acompanha a navegação SPA + painel de novidades.
 *
 * A faixa mora FORA do `#app`, então ela sobrevive ao swap do SPA: sem este arquivo a trilha
 * mostraria para sempre a tela da primeira carga. O `spa.js` emite `spa:navegou` a cada render.
 *
 * O algoritmo da trilha é o mesmo de `App\Support\Breadcrumb` (que faz o primeiro render, para
 * a faixa não nascer vazia): casamento por prefixo de SEGMENTO, o mais longo vence, e caminho
 * sem destino registrado cai na humanização dos segmentos. Mudou a regra num lado, mude no
 * outro — `tests/Feature/Layout/TopbarTest.php` guarda o lado servidor.
 */
(function () {
    'use strict';

    // Reserva o topo realmente ocupado, inclusive quando o aviso de cadastro muda no SPA.
    // Não altera o scroll-padding-bottom usado pelos rodapés de contratação.
    var topoMovel = document.querySelector('.mobile-auth-topbar');
    if (topoMovel) {
        var documento = document.documentElement;
        var recuoAnterior = documento.style.scrollPaddingTop;
        var atualizarRecuo = function () {
            var altura = topoMovel.getBoundingClientRect().height;
            documento.style.scrollPaddingTop = altura > 0 ? Math.ceil(altura + 12) + 'px' : recuoAnterior;
        };
        new ResizeObserver(atualizarRecuo).observe(topoMovel);
        atualizarRecuo();

        // Faixa móvel some ao rolar para baixo e volta ao subir (2026-10-26). Ela é sticky em
        // toda tela, e no celular cada pixel do topo é leitura que falta. O sentido conta por
        // ACUMULADO: rolagem lenta dispara eventos de 1 a 3 px, que um limiar por evento nunca
        // pegaria. Não some com painel de novidades aberto, com o menu aberto, nem perto do topo.
        var RECOLHIDA = 'mobile-auth-topbar--recolhida';
        var celular = window.matchMedia('(max-width: 767px)');
        var ultimoY = window.scrollY;
        var acumulado = 0;
        var agendado = false;
        var mostrarFaixa = function () { topoMovel.classList.remove(RECOLHIDA); acumulado = 0; };
        var avaliarRolagem = function () {
            agendado = false;
            var y = window.scrollY;
            var delta = y - ultimoY;
            ultimoY = y;

            var ocupada = document.querySelector('[data-topbar-novidades-btn][aria-expanded="true"]')
                || document.querySelector('.sidebar.sidebar--open')
                || topoMovel.contains(document.activeElement);
            if (!celular.matches || ocupada || y <= topoMovel.offsetHeight) {
                mostrarFaixa();
                return;
            }

            // Trocou de sentido: começa a contar de novo.
            acumulado = (delta > 0) === (acumulado > 0) ? acumulado + delta : delta;
            if (acumulado > 24) topoMovel.classList.add(RECOLHIDA);
            else if (acumulado < -24) mostrarFaixa();
        };
        window.addEventListener('scroll', function () {
            if (agendado) return;
            agendado = true;
            window.requestAnimationFrame(avaliarRolagem);
        }, { passive: true });
        // Tela nova começa com a faixa à vista; foco de teclado nela também a traz de volta.
        document.addEventListener('spa:navegou', mostrarFaixa);
        topoMovel.addEventListener('focusin', mostrarFaixa);
    }

    var ROTULOS = {
        bi: 'BI', cnpj: 'CNPJ', cpf: 'CPF', efd: 'EFD', xml: 'XML', nfe: 'NF-e', cte: 'CT-e',
        historico: 'Histórico', relatorio: 'Relatório', relatorios: 'Relatórios',
        calculos: 'Cálculos', novo: 'Novo', editar: 'Editar', lote: 'Lote', nota: 'Nota',
        notas: 'Notas', resultado: 'Resultado', importacao: 'Importação',
        configuracoes: 'Configurações', servicos: 'Serviços', usuarios: 'Usuários',
        pendencias: 'Pendências', 'certidoes-quarentena': 'Certidões por e-mail',
        'pendencias-fontes': 'Consultas penduradas', 'movimentacao-rotulos': 'Rótulos processuais',
        'bloqueios-cartorio': 'Bloqueios de cartório', 'fila-credito': 'Fila de crédito',
        armazenamento: 'Armazenamento', auditoria: 'Auditoria', admin: 'Admin',
        marketing: 'Marketing', ficha: 'Ficha do cliente'
    };

    function normalizar(valor) {
        if (!valor) return '';
        return String(valor).replace(/[?#].*$/, '').replace(/\/+$/, '');
    }

    function ehIdentificador(seg) {
        return !seg || /^\d+$/.test(seg) || seg.length > 24 || /^[0-9a-f]{8}-[0-9a-f]{4}/i.test(seg);
    }

    function humanizar(seg) {
        if (ROTULOS[seg]) return ROTULOS[seg];
        return seg.replace(/-/g, ' ').replace(/(^|\s)\S/g, function (c) { return c.toUpperCase(); });
    }

    /* "Admin — Novidades" logo depois do crumb "Admin" vira "Admin › Admin — Novidades". O
       rótulo do catálogo carrega o grupo porque no Ctrl+K ele aparece solto; aqui o grupo já é o
       crumb anterior. Gêmeo de Breadcrumb::semPrefixoDoGrupo(). */
    function semPrefixoDoGrupo(label, grupo) {
        var prefixos = [grupo + ': ', grupo + ' — ', grupo + ' - '];
        for (var i = 0; i < prefixos.length; i++) {
            if (label.indexOf(prefixos[i]) === 0) return label.slice(prefixos[i].length);
        }
        return label;
    }

    function melhorDestino(caminho) {
        var registro = window.topbarRegistro || [];
        var melhor = null;

        for (var i = 0; i < registro.length; i++) {
            var href = normalizar(registro[i].href);
            if (caminho !== href && caminho.indexOf(href + '/') !== 0) continue;
            if (!melhor || href.length > normalizar(melhor.href).length) melhor = registro[i];
        }

        return melhor;
    }

    /* Grupo ("Consultas", "Cadastros") é seção da sidebar, não rota: para o crumb ser clicável
       como o resto da trilha, aponta para o PRIMEIRO destino do grupo que este acesso abre.
       Null quando esse destino é a tela atual — clique que não sai do lugar. Gêmeo de
       Breadcrumb::hrefDoGrupo(). */
    function hrefDoGrupo(grupo, caminhoAtual) {
        var registro = window.topbarRegistro || [];

        for (var i = 0; i < registro.length; i++) {
            if (registro[i].grupo !== grupo) continue;
            var href = normalizar(registro[i].href);

            return href === caminhoAtual ? null : href;
        }

        return null;
    }

    /* Console admin: `Home > Admin > <tela>`, igual ao Breadcrumb do servidor. Os rótulos vêm de
       `window.topbarConsole` (App\Support\Admin\MenuAdmin) — sem isso o JS precisaria de uma cópia da
       árvore do console, e ela divergiria na primeira tela nova. Pelo catálogo comum o crumb do
       meio saía "Visão Geral" em toda tela do console, porque o prefixo que casa é `/app/admin`. */
    function trilhaDoConsole(caminho) {
        var itens = [
            { rotulo: 'Home', href: window.topbarHome || '/app/dashboard' },
            { rotulo: 'Admin', href: '/app/admin' }
        ];
        var telas = window.topbarConsole || {};
        var rotulo = null;

        /* Chaves já vêm do mais longo para o mais curto: o primeiro que casa é o mais específico. */
        for (var href in telas) {
            if (!Object.prototype.hasOwnProperty.call(telas, href)) continue;
            if (caminho === href || caminho.indexOf(href + '/') === 0) { rotulo = telas[href]; break; }
        }

        if (!rotulo) {
            var segs = caminho.split('/').filter(Boolean).slice(2); /* 'app', 'admin' */
            for (var k = segs.length - 1; k >= 0; k--) {
                if (!ehIdentificador(segs[k])) { rotulo = humanizar(segs[k]); break; }
            }
        }

        itens.push({ rotulo: rotulo || 'Admin', href: null });

        return itens;
    }

    /* Detalhe do lote de consulta: prefixo que não é destino do catálogo. Gêmeo de
       Breadcrumb::LOTE_DE_CONSULTA. */
    var LOTE_DE_CONSULTA = '/app/consulta/lote';

    /* Href só quando o destino está no registro (que já vem gateado do servidor): link para rota
       que este acesso não abre é rota anunciada. Gêmeo de Breadcrumb::hrefRegistrado(). */
    function hrefRegistrado(href) {
        var registro = window.topbarRegistro || [];

        for (var i = 0; i < registro.length; i++) {
            if (normalizar(registro[i].href) === href) return href;
        }

        return null;
    }

    /* `Home > Consulta > Histórico > Lote {id}`: os dois crumbs do meio são rota de verdade
       (painel e lista), então clicam — ao contrário do fallback por segmentos, onde o link daria
       404. O id entra no último crumb porque "Lote" sozinho nomeia toda tela de resultado do
       produto. Gêmeo de Breadcrumb::trilhaDoLoteDeConsulta(). */
    function trilhaDoLoteDeConsulta(caminho) {
        var id = caminho.slice(LOTE_DE_CONSULTA.length).split('/').filter(Boolean)[0];

        return [
            { rotulo: 'Home', href: window.topbarHome || '/app/dashboard' },
            { rotulo: humanizar('historico'), href: hrefRegistrado('/app/consulta/historico') },
            { rotulo: /^\d+$/.test(id || '') ? 'Lote ' + id : 'Lote', href: null }
        ];
    }

    function trilha(caminho) {
        var parametros = new URL(caminho, window.location.origin).searchParams;
        caminho = normalizar(caminho);

        if (/^\/app\/(calculos|atualizacao-judicial|custo-processo)(\/|$)/.test(caminho)) {
            var registroCalculos = window.topbarRegistro || [];
            var destinoCalculos = registroCalculos.find(function (item) { return item.href === '/app/calculos'; });
            var calculos = [
                { rotulo: 'Home', href: window.topbarHome || '/app/dashboard' },
                { rotulo: destinoCalculos ? destinoCalculos.label : 'Cálculos', href: hrefRegistrado('/app/calculos') }
            ];
            if (caminho === '/app/calculos') {
                calculos[1].href = null;
                return calculos;
            }
            var rotuloCalculo = caminho.indexOf('/app/custo-processo') === 0 ? 'Custo do processo' : 'Atualização judicial';
            var destinoCalculo = registroCalculos.find(function (item) {
                return item.href === caminho && (item.fluxo || null) === parametros.get('fluxo');
            });
            calculos.push({ rotulo: destinoCalculo ? destinoCalculo.label : rotuloCalculo, href: null });
            return calculos;
        }

        if (caminho.indexOf('/app/admin') === 0) {
            return trilhaDoConsole(caminho);
        }

        var home = window.topbarHome || '/app/dashboard';

        /* Resultado de consulta: nenhum prefixo do catálogo casa `/app/consulta/lote/{id}`
           (o painel é `/app/consultas`, a lista é `/app/consulta/historico`), e o fallback por
           segmentos entregava "Consulta › Lote", mudo e sem volta para a lista. */
        if (caminho === LOTE_DE_CONSULTA || caminho.indexOf(LOTE_DE_CONSULTA + '/') === 0) {
            return trilhaDoLoteDeConsulta(caminho);
        }

        /* Tela que É a rota inicial deste acesso: `Home > <tela>`, sem o grupo no meio. Gêmeo do
           mesmo atalho no Breadcrumb do servidor — sem ele, o primeiro render dizia
           "Home > Clientes novos" e a primeira navegação SPA reescrevia para
           "Home > Marketing > Clientes novos". O rótulo perde o prefixo do grupo pela mesma razão
           de sempre: "Marketing — Clientes novos" é o nome solto do Ctrl+K, não o da trilha. */
        if (caminho === normalizar(home)) {
            var registro = window.topbarRegistro || [];
            var exato = null;

            for (var n = 0; n < registro.length; n++) {
                if (normalizar(registro[n].href) === caminho) { exato = registro[n]; break; }
            }

            return [
                { rotulo: 'Home', href: home },
                { rotulo: exato ? semPrefixoDoGrupo(exato.label, exato.grupo) : 'Dashboard', href: null }
            ];
        }

        var itens = [{ rotulo: 'Home', href: home }];
        var melhor = melhorDestino(caminho);

        if (melhor) {
            itens.push({ rotulo: melhor.grupo, href: hrefDoGrupo(melhor.grupo, caminho) });
            itens.push({ rotulo: semPrefixoDoGrupo(melhor.label, melhor.grupo), href: normalizar(melhor.href) });

            var resto = caminho.slice(normalizar(melhor.href).length).split('/').filter(Boolean);
            for (var i = 0; i < resto.length; i++) {
                if (!ehIdentificador(resto[i])) { itens.push({ rotulo: humanizar(resto[i]), href: null }); break; }
            }
        } else {
            var segs = caminho.split('/').filter(Boolean);
            segs.shift(); // 'app'
            var postos = 0;
            for (var j = 0; j < segs.length && postos < 2; j++) {
                if (ehIdentificador(segs[j])) continue;
                itens.push({ rotulo: humanizar(segs[j]), href: null });
                postos++;
            }
            if (itens.length === 1) itens.push({ rotulo: 'Painel', href: null });
        }

        itens[itens.length - 1].href = null;

        return itens;
    }

    function escapar(texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : texto;
        return div.innerHTML;
    }

    function pintarTrilha(caminho) {
        var alvo = document.querySelector('[data-topbar-trilha]');
        if (!alvo) return;

        var html = trilha(caminho).map(function (item, indice, lista) {
            var sep = indice > 0 ? '<span class="topbar__trilha-sep" aria-hidden="true">›</span>' : '';
            var atual = indice === lista.length - 1;

            if (item.href) {
                return sep + '<a href="' + escapar(item.href) + '" data-link data-no-active class="topbar__trilha-link">'
                    + escapar(item.rotulo) + '</a>';
            }

            if (atual) {
                return sep + '<span class="topbar__trilha-atual" aria-current="page">'
                    + escapar(item.rotulo) + '</span>';
            }

            /* Crumb do meio sem rota: texto normal. Negrito é só a tela atual. */
            return sep + '<span class="topbar__trilha-texto">' + escapar(item.rotulo) + '</span>';
        }).join('');

        alvo.innerHTML = html;
    }

    /* ── Painel de novidades ─────────────────────────────────────────────────────────────
       O conteúdo é buscado ao ABRIR (não no full load) porque a faixa sobrevive ao SPA: markup
       renderizado no boot ficaria velho na tela durante a sessão inteira.

       Tudo aqui é escopado pelo wrapper `[data-topbar-novidades]` porque a página tem DUAS
       cópias das ações (a faixa mobile e a topbar do desktop): com `querySelector` global, o
       clique no foguete do desktop abria o painel escondido da cópia mobile. */
    function renderizarNovidades(lista, itens) {
        if (!lista) return;

        if (!itens || !itens.length) {
            lista.innerHTML = '<p class="topbar__painel-vazio">Nada novo por aqui ainda.</p>';
            return;
        }

        lista.innerHTML = itens.map(function (n) {
            var link = '';
            if (n.url) {
                var externo = /^https?:\/\//i.test(n.url);
                link = '<a href="' + escapar(n.url) + '" class="topbar__novidade-link"'
                    + (externo ? ' target="_blank" rel="noopener"' : ' data-link data-no-active')
                    + '>Saiba mais</a>';
            }

            return '<div class="topbar__novidade' + (n.nao_lida ? ' topbar__novidade--nova' : '') + '">'
                + '<div class="topbar__novidade-topo">'
                + '<span class="topbar__novidade-tipo" style="background-color: ' + escapar(n.cor) + '">'
                + escapar(n.tipo_rotulo) + '</span>'
                + '<span class="topbar__novidade-data">' + escapar(n.data) + '</span>'
                + '</div>'
                + '<span class="topbar__novidade-titulo">' + escapar(n.titulo) + '</span>'
                + '<span class="topbar__novidade-resumo">' + escapar(n.resumo) + '</span>'
                + (n.conteudo ? '<span class="topbar__novidade-conteudo">' + escapar(n.conteudo) + '</span>' : '')
                + link
                + '</div>';
        }).join('');
    }

    function carregarNovidades(raiz) {
        var lista = raiz.querySelector('[data-topbar-novidades-lista]');
        if (!lista) return;

        fetch('/app/novidades', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            credentials: 'same-origin'
        })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
            .then(function (dados) {
                raiz.dataset.carregado = '1';
                renderizarNovidades(lista, dados.itens);
                marcarLidas();
            })
            .catch(function () {
                lista.innerHTML = '<p class="topbar__painel-vazio">Não foi possível carregar as novidades.</p>';
            });
    }

    /** Zera o badge das DUAS cópias — o contador é um só, ainda que o botão apareça dois. */
    function marcarLidas() {
        var badges = document.querySelectorAll('[data-topbar-novidades-badge]');
        var pendente = false;

        badges.forEach(function (b) { if (!b.hasAttribute('hidden')) pendente = true; });
        if (!pendente) return;

        var token = document.querySelector('meta[name="csrf-token"]');

        fetch('/app/novidades/lidas', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                Accept: 'application/json'
            },
            credentials: 'same-origin'
        }).then(function () {
            badges.forEach(function (b) {
                b.textContent = '0';
                b.setAttribute('hidden', '');
            });
        }).catch(function () { /* badge continua: melhor sobrar aviso do que sumir sem ter lido */ });
    }

    function fecharPainel() {
        document.querySelectorAll('[data-topbar-novidades]').forEach(function (raiz) {
            var painel = raiz.querySelector('[data-topbar-novidades-painel]');
            var botao = raiz.querySelector('[data-topbar-novidades-btn]');
            if (painel) painel.setAttribute('hidden', '');
            if (botao) botao.setAttribute('aria-expanded', 'false');
        });
    }

    function atualizarAvisoCadastro(pendencias) {
        var campos = Object.values(pendencias || {}).join(', ');
        document.querySelectorAll('[data-aviso-cadastro]').forEach(function (aviso) {
            aviso.hidden = !campos;
            aviso.querySelector('[data-cadastro-campos]').textContent = campos;
        });
    }

    document.addEventListener('cadastro:atualizado', function (evento) {
        // Invalida o resumo iniciado antes de salvar o perfil.
        atualizarPlano.sequencia++;
        atualizarAvisoCadastro(evento.detail.pendencias);
    });

    function atualizarPlano() {
        var resumos = document.querySelectorAll('[data-topbar-plano-resumo]');
        if (!resumos.length) return;
        var sequencia = ++atualizarPlano.sequencia;
        fetch(resumos[0].dataset.url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin', cache: 'no-store'
        }).then(function (resposta) {
            return resposta.ok && !resposta.redirected ? resposta.text() : Promise.reject(resposta.status);
        }).then(function (html) {
            if (sequencia !== atualizarPlano.sequencia) return;
            resumos.forEach(function (resumo) { resumo.outerHTML = html; });
            var resumoAtual = document.querySelector('[data-topbar-plano-resumo]');
            if (resumoAtual) atualizarAvisoCadastro(JSON.parse(resumoAtual.dataset.cadastroPendencias || '{}'));
        }).catch(function () { /* Preserva a última leitura até a próxima navegação. */ });
    }
    atualizarPlano.sequencia = 0;
    document.addEventListener('consultas:iniciadas', atualizarPlano);
    window.addEventListener('pageshow', function (evento) {
        if (evento.persisted) atualizarPlano();
    });

    function alternarPainel(botao) {
        var raiz = botao.closest('[data-topbar-novidades]');
        if (!raiz) return;

        var painel = raiz.querySelector('[data-topbar-novidades-painel]');
        if (!painel) return;

        var abrindo = painel.hasAttribute('hidden');
        fecharPainel();
        if (!abrindo) return;

        var mobile = raiz.closest('.mobile-auth-topbar');
        if (mobile) {
            var topoPainel = mobile.getBoundingClientRect().bottom + 8;
            painel.style.top = topoPainel + 'px';
            painel.style.setProperty('--topbar-painel-top', topoPainel + 'px');
        } else {
            painel.style.removeProperty('top');
        }
        painel.removeAttribute('hidden');
        botao.setAttribute('aria-expanded', 'true');

        if (raiz.dataset.carregado === '1') marcarLidas(); else carregarNovidades(raiz);
    }

    // Delegação no documento: os botões vivem fora do `#app`, e a faixa mobile tem a sua própria
    // cópia das ações.
    document.addEventListener('click', function (evento) {
        if (!evento.target.closest) return;

        var botao = evento.target.closest('[data-topbar-novidades-btn]');
        if (botao) {
            evento.preventDefault();
            alternarPainel(botao);
            return;
        }

        // Tour guiado: abre a caixa do "em desenvolvimento" (`#modal-tour-breve`, no
        // `layouts/app`), que já oferece o suporte. O toast que ficava aqui até 2026-09-02 sumia
        // sozinho em segundos — quem clicou no tour quer ser ensinado e precisa de um caminho
        // clicável, não de um aviso que evapora. O toast fica de reserva para a página que
        // porventura não trouxer o modal.
        var tour = evento.target.closest('[data-topbar-tour]');
        if (tour) {
            evento.preventDefault();
            if (typeof window.modalPainel === 'function' && document.getElementById('modal-tour-breve')) {
                window.modalPainel('modal-tour-breve', true);
            } else if (typeof window.showToast === 'function') {
                window.showToast('O tour guiado ainda está em desenvolvimento. Fale com o suporte em /app/suporte.', 'info');
            }
            return;
        }

        if (!evento.target.closest('[data-topbar-novidades]')) {
            fecharPainel();
        }
    });

    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            var ativo = document.querySelector('[data-topbar-novidades-btn][aria-expanded="true"]');
            fecharPainel();
            if (ativo) ativo.focus();
        }
    });

    document.addEventListener('spa:navegou', function (evento) {
        var caminho = (evento.detail && evento.detail.path) || window.location.pathname;
        // O SPA emite apenas pathname; o histórico já contém a query da tela atual.
        if (caminho.indexOf('?') === -1 && caminho === window.location.pathname) caminho += window.location.search;
        pintarTrilha(caminho);
        fecharPainel();
        atualizarPlano();
        // Lista buscada de novo na próxima abertura: entre uma tela e outra o operador pode ter
        // publicado alguma coisa.
        document.querySelectorAll('[data-topbar-novidades]').forEach(function (raiz) {
            delete raiz.dataset.carregado;
        });
    });
})();
