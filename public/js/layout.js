// JavaScript do layout (menu mobile, sidebar BEM, etc.)

/**
 * Carrega uma biblioteca pesada UMA vez, fora do caminho crítico.
 *
 * Existe porque `<script src>` no corpo da view bloqueia o parser na primeira carga: o
 * ApexCharts sozinho são 509 KB antes do primeiro pixel, em quatro telas. Injetado, o HTML
 * pinta primeiro e a biblioteca chega enquanto a pessoa já está lendo.
 *
 * Mora no layout.js (global, já em cache) para que o SPA reaproveite a mesma promessa entre
 * telas: a segunda visita a um painel não rebaixa nem re-parseia nada.
 *
 * Quem consome espera a promessa OU continua com o próprio retry — `bi.js`, `dashboard.js`,
 * `notas/dashboard` e `alertas/central` já tinham guarda de "ApexCharts ainda não chegou",
 * porque na navegação por SPA esses scripts sempre foram assíncronos.
 *
 * Medições e o que mais saiu do head: docs/plataforma/carregamento.md
 */
window._bibliotecasEmCarga = window._bibliotecasEmCarga || {};
window.carregarBiblioteca = function (src) {
    // Chave sem o `?v=`: a mesma biblioteca com versão nova em outra tela não baixa de novo
    // dentro da mesma sessão de SPA.
    const chave = String(src).split('?')[0];
    if (window._bibliotecasEmCarga[chave]) return window._bibliotecasEmCarga[chave];

    const promessa = new Promise((resolve, reject) => {
        // Tag igual já no DOM (view que ainda carrega à moda antiga): não duplicar o download.
        const existente = document.querySelector(`script[src^="${chave}"]`);
        if (existente) {
            if (existente.dataset.carregada === '1') { resolve(); return; }
            existente.addEventListener('load', () => resolve(), { once: true });
            existente.addEventListener('error', () => reject(new Error(chave)), { once: true });
            return;
        }

        const tag = document.createElement('script');
        tag.src = src;
        tag.async = true;
        tag.addEventListener('load', () => { tag.dataset.carregada = '1'; resolve(); }, { once: true });
        tag.addEventListener('error', () => {
            // Falha não fica em cache: a tela seguinte tenta de novo em vez de herdar o erro.
            delete window._bibliotecasEmCarga[chave];
            reject(new Error(chave));
        }, { once: true });
        document.head.appendChild(tag);
    });

    window._bibliotecasEmCarga[chave] = promessa;
    return promessa;
};

let _layoutInitialized = false;
let _mobileMenuHandler = null;
let _dropdownClickHandler = null;
let _dropdownHoverHandlers = [];
let _sidebarOpenHandler = null;
let _sidebarCloseHandler = null;
let _sidebarOverlayHandler = null;
let _sidebarLinkClickHandler = null;
let _sidebarSummaryClickHandler = null;
let _sidebarFocoHandlers = null;
let _sidebarNavScrollHandler = null;
// Um par de handlers POR formulário de visão — o seletor vive em duas posições (faixa da sidebar
// e header do dashboard) e um par único só conseguia desvincular o primeiro.
let _visaoFormsVinculados = [];
// Último chip de visão clicado. O `submit` sabe QUAL botão foi só por `e.submitter` (Safari
// < 15.4 não tem) ou por `:focus` — e o Safari não foca <button> no clique. Sem este registro,
// nesses casos o handler desistia e caía no POST nativo: a troca virava um reload de página
// inteira, que é justamente o "demora pra carregar" que a interceptação existe pra evitar.
let _sidebarVisaoUltimoClique = null;
let _sidebarGroupHandlers = [];
let _sidebarUserHandler = null;
let _mobileMenuLinkHandler = null;
let _mobileMenuForaHandler = null;
let _mobileMenuEscHandler = null;
let _mobileMenuDesktopMql = null;
let _mobileMenuDesktopHandler = null;
const _dropdownOpenTimers = new WeakMap();
const _dropdownCloseTimers = new WeakMap();
const DROPDOWN_DELAY_MS = 100;

function initLayout() {
    initVisaoPopover();
    initSidebarFlyouts();
    // Mobile menu toggle
    const mobileMenuBtn = document.getElementById('mobile-menu-btn');
    const mobileMenu = document.getElementById('mobile-menu');

    if (mobileMenuBtn && mobileMenu) {
        // Abrir o menu PRENDE a rolagem do body (`overflow-hidden`). Isso faz de um menu aberto
        // sem que a pessoa perceba uma página CONGELADA: o dedo arrasta e nada acontece, e só o
        // F5 devolve a rolagem. Por isso todo caminho de saída passa por `fecharMenuMobile()`, e
        // são quatro: o próprio botão, link de dentro, toque fora (é assim que o celular espera
        // dispensar um menu) e cruzar para o desktop, onde o menu é `lg:hidden` e sumiria da
        // tela deixando a trava para trás.
        const fecharMenuMobile = function () {
            if (mobileMenu.classList.contains('hidden')) return;
            mobileMenu.classList.add('hidden');
            mobileMenu.classList.remove('flex');
            mobileMenuBtn.setAttribute('aria-expanded', 'false');
            mobileMenuBtn.setAttribute('aria-label', 'Abrir menu');
            document.body.classList.remove('overflow-hidden');
            document.querySelectorAll('[data-lp-menu-inert]').forEach(element => {
                element.inert = false;
                element.removeAttribute('data-lp-menu-inert');
            });
        };

        const abrirMenuMobile = function () {
            mobileMenu.classList.remove('hidden');
            mobileMenu.classList.add('flex');
            mobileMenuBtn.setAttribute('aria-expanded', 'true');
            mobileMenuBtn.setAttribute('aria-label', 'Fechar menu');
            document.body.classList.add('overflow-hidden');
            const scrollArea = mobileMenu.querySelector('.lp-header-mobile-scroll');
            if (scrollArea) scrollArea.scrollTop = 0;
            document.querySelectorAll('main#app, body > footer').forEach(element => {
                if (!element.inert) {
                    element.setAttribute('data-lp-menu-inert', '');
                    element.inert = true;
                }
            });
            mobileMenu.querySelector('a')?.focus({ preventScroll: true });
        };

        if (_mobileMenuHandler) {
            mobileMenuBtn.removeEventListener('click', _mobileMenuHandler);
            _mobileMenuHandler = null;
        }

        _mobileMenuHandler = function() {
            if (mobileMenu.classList.contains('hidden')) {
                abrirMenuMobile();
            } else {
                fecharMenuMobile();
                mobileMenuBtn.focus({ preventScroll: true });
            }
        };

        mobileMenuBtn.addEventListener('click', _mobileMenuHandler);

        // Close mobile-menu on link click (landing page)
        if (_mobileMenuLinkHandler) {
            mobileMenu.removeEventListener('click', _mobileMenuLinkHandler);
            _mobileMenuLinkHandler = null;
        }
        _mobileMenuLinkHandler = function(e) {
            if (e.target.closest('a')) {
                fecharMenuMobile();
            }
        };
        mobileMenu.addEventListener('click', _mobileMenuLinkHandler);

        // Toque fora. Sem `capture` e sem `preventDefault`: o toque que fecha o menu continua
        // valendo para quem está embaixo (um atalho do dossiê fecha o menu E navega), senão a
        // pessoa precisaria tocar duas vezes no mesmo lugar.
        if (_mobileMenuForaHandler) {
            document.removeEventListener('click', _mobileMenuForaHandler);
            _mobileMenuForaHandler = null;
        }
        _mobileMenuForaHandler = function (e) {
            if (mobileMenu.classList.contains('hidden')) return;
            if (mobileMenu.contains(e.target) || mobileMenuBtn.contains(e.target)) return;
            fecharMenuMobile();
        };
        document.addEventListener('click', _mobileMenuForaHandler);

        if (_mobileMenuEscHandler) {
            document.removeEventListener('keydown', _mobileMenuEscHandler);
            _mobileMenuEscHandler = null;
        }
        _mobileMenuEscHandler = function (e) {
            if (mobileMenu.classList.contains('hidden')) return;
            if (e.key === 'Escape') {
                fecharMenuMobile();
                mobileMenuBtn.focus({ preventScroll: true });
            } else if (e.key === 'Tab') {
                const controls = Array.from(mobileMenu.closest('header').querySelectorAll('a, button, summary'))
                    .filter(element => element.getClientRects().length && !element.closest('details:not([open]) > :not(summary)'));
                const first = controls[0];
                const last = controls[controls.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last?.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first?.focus();
                }
            }
        };
        document.addEventListener('keydown', _mobileMenuEscHandler);

        // Girar o telefone ou arrastar a janela até >= 1024px esconde o menu por CSS
        // (`lg:hidden`), mas a trava do body sobreviveria: página inteira sem rolagem e sem nada
        // na tela explicando por quê.
        if (_mobileMenuDesktopMql && _mobileMenuDesktopHandler) {
            if (typeof _mobileMenuDesktopMql.removeEventListener === 'function') {
                _mobileMenuDesktopMql.removeEventListener('change', _mobileMenuDesktopHandler);
            }
            _mobileMenuDesktopMql = null;
            _mobileMenuDesktopHandler = null;
        }
        _mobileMenuDesktopMql = window.matchMedia('(min-width: 1024px)');
        _mobileMenuDesktopHandler = function (e) {
            if (e.matches) {
                const hadFocus = mobileMenu.contains(document.activeElement) || mobileMenuBtn === document.activeElement;
                fecharMenuMobile();
                if (hadFocus) document.querySelector('#solutions-menu summary')?.focus({ preventScroll: true });
            }
        };
        if (typeof _mobileMenuDesktopMql.addEventListener === 'function') {
            _mobileMenuDesktopMql.addEventListener('change', _mobileMenuDesktopHandler);
        }
        if (_mobileMenuDesktopMql.matches) fecharMenuMobile();
    }

    // Sidebar (authenticated area) - drawer on mobile, always expanded on desktop
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebar-overlay');
    const sidebarOpenBtn = document.getElementById('sidebar-open-btn');
    const sidebarCloseBtn = document.getElementById('sidebar-close-btn');

    const isDesktop = () => window.matchMedia('(min-width: 768px)').matches;

    const openSidebarDrawer = () => {
        if (!sidebar || !sidebarOverlay) return;
        sidebar.classList.add('sidebar--open');
        sidebarOverlay.classList.add('sidebar__overlay--visible');
        sidebarOverlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        sidebarOpenBtn?.setAttribute('aria-expanded', 'true');
        sidebarCloseBtn?.focus({ preventScroll: true });
    };

    const closeSidebarDrawer = () => {
        if (!sidebar || !sidebarOverlay) return;
        sidebar.classList.remove('sidebar--open');
        sidebarOverlay.classList.remove('sidebar__overlay--visible');
        sidebarOverlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        sidebarOpenBtn?.setAttribute('aria-expanded', 'false');
        if (sidebar.contains(document.activeElement)) sidebarOpenBtn?.focus({ preventScroll: true });
    };

    // Expose globally for SPA navigation
    window.closeSidebarDrawer = closeSidebarDrawer;
    // Telas que escondem a topbar (assistente de IA em tela cheia) perdem o `#sidebar-open-btn` e
    // precisam abrir a gaveta por conta própria. Mesma função do botão, para não haver dois caminhos.
    window.openSidebarDrawer = openSidebarDrawer;

    // Open (mobile)
    if (sidebarOpenBtn && sidebar) {
        if (_sidebarOpenHandler) {
            sidebarOpenBtn.removeEventListener('click', _sidebarOpenHandler);
            _sidebarOpenHandler = null;
        }
        _sidebarOpenHandler = function () {
            openSidebarDrawer();
        };
        sidebarOpenBtn.addEventListener('click', _sidebarOpenHandler);
    }

    // Close (mobile)
    if (sidebarCloseBtn && sidebar) {
        if (_sidebarCloseHandler) {
            sidebarCloseBtn.removeEventListener('click', _sidebarCloseHandler);
            _sidebarCloseHandler = null;
        }
        _sidebarCloseHandler = function () {
            closeSidebarDrawer();
        };
        sidebarCloseBtn.addEventListener('click', _sidebarCloseHandler);
    }

    // Overlay click (mobile)
    if (sidebarOverlay) {
        if (_sidebarOverlayHandler) {
            sidebarOverlay.removeEventListener('click', _sidebarOverlayHandler);
            _sidebarOverlayHandler = null;
        }
        _sidebarOverlayHandler = function () {
            closeSidebarDrawer();
        };
        sidebarOverlay.addEventListener('click', _sidebarOverlayHandler);
    }

    // Close drawer on link click (mobile)
    if (sidebar) {
        if (_sidebarLinkClickHandler) {
            sidebar.removeEventListener('click', _sidebarLinkClickHandler);
            _sidebarLinkClickHandler = null;
        }
        _sidebarLinkClickHandler = function (e) {
            const link = e.target && e.target.closest ? e.target.closest('[data-link]') : null;
            if (!link) return;
            if (isDesktop()) return;
            closeSidebarDrawer();
        };
        sidebar.addEventListener('click', _sidebarLinkClickHandler);
    }

    // Rail: expandir por TECLADO. O CSS não consegue fazer isso sozinho — `:focus-within`
    // (a primeira versão) travava a sidebar aberta, porque clicar num item deixa o foco nele e
    // foco não se perde quando o mouse vai embora: depois do primeiro clique no menu, o rail
    // parava de retrair. Quem deve expandir é o foco vindo do teclado, e `:focus-visible-within`
    // não existe. `:has(:focus-visible)` resolveria, mas na mesma regra do `:hover` ele leva a
    // regra inteira junto onde não houver suporte — e aí nem o mouse abriria o menu.
    // Sem JS, sobra o hover, que é o caminho principal. docs/plataforma/sidebar.md
    if (sidebar) {
        if (_sidebarFocoHandlers) {
            sidebar.removeEventListener('focusin', _sidebarFocoHandlers.entrar);
            sidebar.removeEventListener('focusout', _sidebarFocoHandlers.sair);
            _sidebarFocoHandlers = null;
        }
        _sidebarFocoHandlers = {
            entrar: function (e) {
                // `:focus-visible` é o próprio critério do navegador para "foco que merece ser
                // mostrado" — clique de mouse num link não casa, Tab casa. Em navegador sem
                // suporte, `matches` lança e a gente cai no comportamento antigo (abre sempre).
                let teclado = true;
                try {
                    teclado = e.target.matches(':focus-visible');
                } catch (err) {
                    teclado = true;
                }
                sidebar.classList.toggle('sidebar--teclado', teclado);
            },
            sair: function (e) {
                // `relatedTarget` = quem VAI receber o foco. Se ainda é da sidebar, o Tab só
                // andou de item e a expansão continua valendo.
                const proximo = e.relatedTarget;
                if (proximo && sidebar.contains(proximo)) return;
                sidebar.classList.remove('sidebar--teclado');
            },
        };
        sidebar.addEventListener('focusin', _sidebarFocoHandlers.entrar);
        sidebar.addEventListener('focusout', _sidebarFocoHandlers.sair);
    }

    // Abrir/fechar grupo NA MÃO tira ele do controle da rota: o setActiveLink só fecha
    // <details> com data-auto-open, então a partir daqui o estado é do usuário.
    if (sidebar) {
        if (_sidebarSummaryClickHandler) {
            sidebar.removeEventListener('click', _sidebarSummaryClickHandler);
            _sidebarSummaryClickHandler = null;
        }
        _sidebarSummaryClickHandler = function (e) {
            const summary = e.target && e.target.closest ? e.target.closest('summary') : null;
            if (!summary) return;
            const details = summary.closest('details');
            if (details) details.removeAttribute('data-auto-open');
        };
        sidebar.addEventListener('click', _sidebarSummaryClickHandler);
    }

    // Faixa de visão (contador/advogado/imobiliária): troca sem recarregar. O <form> continua
    // real — sem JS ele posta e a página volta com o menu já reorganizado. Aqui a gente só
    // evita perder a tela aberta (filtros, scroll, resultado de consulta) numa preferência que
    // mexe apenas em qual seção nasce aberta. docs/plataforma/sidebar.md
    //
    // querySelectorALL e não querySelector: desde 2026-08-12 o mesmo seletor aparece em duas
    // posições (faixa da sidebar + header do dashboard, ambos `x-visao-chips`). Vincular só o
    // primeiro deixaria o outro caindo no POST nativo — que funciona, mas recarrega a página
    // inteira e desfaz justamente o que este handler existe para preservar.
    _visaoFormsVinculados.forEach(({ form, submit, click }) => {
        form.removeEventListener('submit', submit);
        form.removeEventListener('click', click);
    });
    _visaoFormsVinculados = [];

    document.querySelectorAll('[data-sidebar-visao]').forEach((visaoForm) => {
        const onClick = function (e) {
            const alvo = e.target.closest ? e.target.closest('button[data-visao]') : null;
            _sidebarVisaoUltimoClique = alvo && visaoForm.contains(alvo) ? alvo : null;
        };
        visaoForm.addEventListener('click', onClick);

        const onSubmit = function (e) {
            const botao =
                e.submitter ||
                visaoForm.querySelector('button[name="visao"]:focus') ||
                (_sidebarVisaoUltimoClique && visaoForm.contains(_sidebarVisaoUltimoClique)
                    ? _sidebarVisaoUltimoClique
                    : null);
            if (!botao) return; // origem do submit desconhecida: deixa o POST nativo acontecer
            _sidebarVisaoUltimoClique = null; // consumido: submit posterior não herda este chip

            e.preventDefault();

            const escolhida = botao.value;
            if (visaoForm.dataset.saving) return;
            if (botao.getAttribute('aria-pressed') === 'true') { fecharVisaoPopover(true); return; }
            visaoForm.dataset.saving = 'true';
            const erro = visaoForm.querySelector('[data-vision-error]');
            if (erro) erro.textContent = '';

            // Chip ativo ANTES de pintar: se o POST falhar, a faixa volta pro que o servidor
            // ainda tem gravado em vez de ficar mentindo até o reload.
            const anterior = visaoForm.querySelector('[data-visao][aria-pressed="true"]');

            // Esta tela é montada pela visão (o dashboard é), então repintar o menu não basta:
            // o conteúdo tem de ser buscado de novo. Lido ANTES do fetch porque a re-navegação
            // troca o nó do formulário.
            const recarregar = visaoForm.hasAttribute('data-visao-recarrega')
                || window.location.pathname.replace(/\/$/, '') === '/app/dashboard';

            // Pinta na hora, sem esperar o roundtrip. Antes o chip e as seções só mudavam
            // quando o POST voltava: um clique numa preferência de MENU ficava com cara de
            // travada, porque a troca custava boot do Laravel + save + rede (relatado em
            // 2026-08-11). O empacotamento não vem de uma cópia de VISOES_SEM_* aqui — vem do
            // `data-secoes` que o blade estampa em cada chip (User::secoesAbertasPara), a mesma
            // fonte que a resposta do POST usa.
            const otimista = lerSecoesDoChip(botao);
            aplicarVisao(escolhida, otimista);

            const dados = new FormData(visaoForm);
            dados.set('visao', escolhida);

            fetch(visaoForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: dados,
                credentials: 'same-origin',
            })
                .then((r) => (r.ok ? r.json() : Promise.reject(r)))
                .then((json) => {
                    if (!json || !json.success) return Promise.reject(json);

                    // Reconcilia só quando o servidor discorda do que já foi pintado (ou quando
                    // o chip veio de um blade antigo, sem `data-secoes`). Reaplicar sempre
                    // fecharia uma seção que o usuário abriu à mão durante o voo.
                    fecharVisaoPopover(true);
                    const efetiva = json.visao || escolhida;
                    if (efetiva !== escolhida || !Object.keys(otimista).length) {
                        aplicarVisao(efetiva, json.secoes || {});
                    }

                    // Recarregar somente depois da confirmação do save, para que o
                    // servidor renderize a visão já persistida.
                    if (recarregar) {
                        // A visão também muda o HTML da rede e da sidebar. Buscar a página
                        // inteira evita snapshots/prefetch de outra visão no SPA.
                        window.location.reload();
                    }
                })
                // Falha: desfaz o otimismo e permite tentar novamente sem perder a tela.
                .catch(() => {
                    if (anterior) aplicarVisao(anterior.value, lerSecoesDoChip(anterior));
                    if (erro) erro.textContent = 'Não foi possível salvar. Tente novamente.';
                    else window.showToast?.('Não foi possível salvar a visão.', 'error');
                })
                .finally(() => { delete visaoForm.dataset.saving; });
        };

        visaoForm.addEventListener('submit', onSubmit);
        _visaoFormsVinculados.push({ form: visaoForm, submit: onSubmit, click: onClick });
    });

    // Scroll fade do nav — pista visual de que a navegação rola
    const navWrap = document.querySelector('.sidebar__nav-wrap');
    const navScroller = navWrap ? navWrap.querySelector('.sidebar__nav') : null;
    if (navScroller) {
        const atualizarNavFades = function () {
            navWrap.classList.toggle('sidebar__nav-wrap--up', navScroller.scrollTop > 4);
            navWrap.classList.toggle(
                'sidebar__nav-wrap--down',
                navScroller.scrollTop + navScroller.clientHeight < navScroller.scrollHeight - 4
            );
        };
        if (_sidebarNavScrollHandler) {
            navScroller.removeEventListener('scroll', _sidebarNavScrollHandler);
        }
        _sidebarNavScrollHandler = atualizarNavFades;
        navScroller.addEventListener('scroll', _sidebarNavScrollHandler, { passive: true });
        atualizarNavFades();
    }

    // O botão de fixar/retrair saiu em 2026-08-16: o rail deixou de ser preferência e virou O modo
    // do desktop. A antiga chave de preferência no localStorage ficou órfã e nunca mais é lida
    // — quem pinta o estado é a classe `sidebar-rail`, escrita incondicionalmente antes da primeira
    // pintura pelo script inline do `app.blade.php`. docs/plataforma/sidebar.md

    // Dropdown menu - close on outside click
    if (_dropdownClickHandler) {
        document.removeEventListener('click', _dropdownClickHandler);
        _dropdownClickHandler = null;
    }

    _dropdownClickHandler = function(e) {
        const dropdownGroups = document.querySelectorAll('.relative.group');
        dropdownGroups.forEach(group => {
            const dropdownMenu = group.querySelector('.dropdown-menu');
            if (dropdownMenu && !group.contains(e.target)) {
                if (!dropdownMenu.classList.contains('opacity-0')) {
                    dropdownMenu.classList.add('opacity-0', 'invisible');
                    dropdownMenu.classList.remove('opacity-100', 'visible');
                }
            }
        });
    };

    document.addEventListener('click', _dropdownClickHandler);

    // Dropdown with hover delay (Solucoes menu)
    if (_dropdownHoverHandlers.length) {
        _dropdownHoverHandlers.forEach(({ element, enterHandler, leaveHandler }) => {
            element.removeEventListener('mouseenter', enterHandler);
            element.removeEventListener('mouseleave', leaveHandler);
        });
        _dropdownHoverHandlers = [];
    }

    const dropdownGroups = document.querySelectorAll('.nav-dropdown-buffer');

    const showPanel = (panel) => {
        panel.classList.remove('opacity-0', 'invisible', 'pointer-events-none', 'translate-y-2');
        panel.classList.add('opacity-100', 'visible', 'pointer-events-auto', 'translate-y-0');
    };

    const hidePanel = (panel) => {
        panel.classList.add('opacity-0', 'invisible', 'pointer-events-none', 'translate-y-2');
        panel.classList.remove('opacity-100', 'visible', 'pointer-events-auto', 'translate-y-0');
    };

    dropdownGroups.forEach(group => {
        const panel = group.querySelector('.nav-dropdown-panel');
        if (!panel) return;

        panel.classList.remove('group-hover:translate-y-0', 'group-hover:visible', 'group-hover:opacity-100', 'group-hover:pointer-events-auto');

        const enterHandler = () => {
            const closeTimer = _dropdownCloseTimers.get(group);
            if (closeTimer) {
                clearTimeout(closeTimer);
                _dropdownCloseTimers.delete(group);
            }
            const openTimer = setTimeout(() => {
                showPanel(panel);
            }, DROPDOWN_DELAY_MS);
            _dropdownOpenTimers.set(group, openTimer);
        };

        const leaveHandler = () => {
            const openTimer = _dropdownOpenTimers.get(group);
            if (openTimer) {
                clearTimeout(openTimer);
                _dropdownOpenTimers.delete(group);
            }
            const closeTimer = setTimeout(() => {
                hidePanel(panel);
            }, DROPDOWN_DELAY_MS);
            _dropdownCloseTimers.set(group, closeTimer);
        };

        hidePanel(panel);

        group.addEventListener('mouseenter', enterHandler);
        group.addEventListener('mouseleave', leaveHandler);

        _dropdownHoverHandlers.push({ element: group, panel, enterHandler, leaveHandler });
    });

    // Update year
    const currentYearElement = document.getElementById('current-year');
    if (currentYearElement) {
        currentYearElement.textContent = new Date().getFullYear();
    }

    // Active link
    updateActiveLink();

    // Native HTML5 <details> handles sidebar groups and user menu interactively.

    _layoutInitialized = true;
}

function resetLayout() {
    // Ensure no scroll lock from drawer/overlays after navigation
    document.body.classList.remove('overflow-hidden');
    document.querySelectorAll('[data-lp-menu-inert]').forEach(element => {
        element.inert = false;
        element.removeAttribute('data-lp-menu-inert');
    });

    // Close mobile-menu (landing page safety net)
    const mobileMenu = document.getElementById('mobile-menu');
    if (mobileMenu) {
        mobileMenu.classList.add('hidden');
        mobileMenu.classList.remove('flex');
    }
    const publicMenuBtn = document.getElementById('mobile-menu-btn');
    if (publicMenuBtn) {
        publicMenuBtn.setAttribute('aria-expanded', 'false');
        publicMenuBtn.setAttribute('aria-label', 'Abrir menu');
    }

    // Close sidebar drawer on mobile (safety net)
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebar-overlay');
    if (sidebar) {
        sidebar.classList.remove('sidebar--open');
    }
    if (sidebarOverlay) {
        sidebarOverlay.classList.remove('sidebar__overlay--visible');
        sidebarOverlay.classList.add('hidden');
    }

    if (_mobileMenuHandler) {
        const mobileMenuBtn = document.getElementById('mobile-menu-btn');
        if (mobileMenuBtn) {
            mobileMenuBtn.removeEventListener('click', _mobileMenuHandler);
        }
        _mobileMenuHandler = null;
    }
    if (_mobileMenuLinkHandler) {
        const mobileMenu = document.getElementById('mobile-menu');
        if (mobileMenu) {
            mobileMenu.removeEventListener('click', _mobileMenuLinkHandler);
        }
        _mobileMenuLinkHandler = null;
    }
    if (_sidebarOpenHandler) {
        const sidebarOpenBtn = document.getElementById('sidebar-open-btn');
        if (sidebarOpenBtn) {
            sidebarOpenBtn.removeEventListener('click', _sidebarOpenHandler);
        }
        _sidebarOpenHandler = null;
    }
    if (_sidebarCloseHandler) {
        const sidebarCloseBtn = document.getElementById('sidebar-close-btn');
        if (sidebarCloseBtn) {
            sidebarCloseBtn.removeEventListener('click', _sidebarCloseHandler);
        }
        _sidebarCloseHandler = null;
    }
    if (_sidebarOverlayHandler) {
        const sidebarOverlay = document.getElementById('sidebar-overlay');
        if (sidebarOverlay) {
            sidebarOverlay.removeEventListener('click', _sidebarOverlayHandler);
        }
        _sidebarOverlayHandler = null;
    }
    if (_sidebarLinkClickHandler) {
        const sidebar = document.getElementById('sidebar');
        if (sidebar) {
            sidebar.removeEventListener('click', _sidebarLinkClickHandler);
        }
        _sidebarLinkClickHandler = null;
    }
    if (_dropdownClickHandler) {
        document.removeEventListener('click', _dropdownClickHandler);
        _dropdownClickHandler = null;
    }

    if (_dropdownHoverHandlers.length) {
        _dropdownHoverHandlers.forEach(({ element, panel, enterHandler, leaveHandler }) => {
            try {
                element.removeEventListener('mouseenter', enterHandler);
                element.removeEventListener('mouseleave', leaveHandler);
                if (panel) {
                    panel.classList.add('opacity-0', 'invisible', 'pointer-events-none', 'translate-y-2');
                    panel.classList.remove('opacity-100', 'visible', 'pointer-events-auto', 'translate-y-0');
                }
                const openTimer = _dropdownOpenTimers.get(element);
                if (openTimer) {
                    clearTimeout(openTimer);
                    _dropdownOpenTimers.delete(element);
                }
                const closeTimer = _dropdownCloseTimers.get(element);
                if (closeTimer) {
                    clearTimeout(closeTimer);
                    _dropdownCloseTimers.delete(element);
                }
            } catch (e) {
                // ignore
            }
        });
        _dropdownHoverHandlers = [];
    }
    if (_sidebarGroupHandlers.length) {
        _sidebarGroupHandlers.forEach(({ element, handler }) => {
            if (element && handler) {
                element.removeEventListener('click', handler);
            }
        });
        _sidebarGroupHandlers = [];
    }
    if (_sidebarUserHandler) {
        const userTrigger = document.querySelector('.sidebar__user-trigger');
        if (userTrigger) {
            userTrigger.removeEventListener('click', _sidebarUserHandler);
        }
        _sidebarUserHandler = null;
    }
    _layoutInitialized = false;
}

// Expose globally
window.resetLayout = resetLayout;
window.initLayout = initLayout;

// Update active link
function updateActiveLink() {
    // Full-load passa pelo MESMO caminho da navegação SPA. Antes havia uma cópia quase
    // idêntica aqui, que já divergia (sem aria-current, sem expansão do grupo pai): o menu
    // ficava num estado diferente conforme você chegasse por reload ou por link interno.
    setActiveLink(window.location.pathname);
}

// Empacotamento da visão como o servidor mandou no chip (`data-secoes`, de
// User::secoesAbertasPara). Chip de blade antigo/cacheado não tem o atributo: devolve `{}`, e
// quem chama cai de volta em aplicar o `secoes` da resposta do POST.
function lerSecoesDoChip(botao) {
    try {
        return JSON.parse(botao.getAttribute('data-secoes') || '{}') || {};
    } catch (_) {
        return {};
    }
}

// Aplica a visão sem reload: marca a opção ativa e oculta seções fora da visão. `secoes` vem sempre
// do servidor — no clique via `data-secoes` do chip, na confirmação via corpo do POST. Quem
// decide o empacotamento é o User::secoesAbertasPara, não uma cópia da lista aqui.
function aplicarVisao(visao, secoes) {
    submenusAbertos().forEach(menu => menu.hidePopover());
    document.querySelectorAll('[data-sidebar-visao] [data-visao]').forEach((btn) => {
        const ativa = btn.getAttribute('data-visao') === visao;
        // 🔴 O chip tem DUAS variantes e cada uma tem a sua classe de ativo: `sidebar__visao-btn`
        // na faixa da sidebar, `visao-chip` no header do dashboard (x-visao-chips variante
        // "header"). Enquanto só a primeira era alternada aqui, clicar no seletor do DASHBOARD
        // não movia a pílula azul — e no celular, onde a sidebar é gaveta e esse é o único
        // seletor à vista, a troca parecia simplesmente não funcionar até o painel voltar do
        // servidor. O `aria-pressed` já ia certo, então nem o leitor de tela batia com a tela.
        btn.classList.toggle('sidebar__visao-btn--ativa', ativa && btn.classList.contains('sidebar__visao-btn'));
        btn.classList.toggle('visao-chip--ativa', ativa && btn.classList.contains('visao-chip'));
        btn.setAttribute('aria-pressed', ativa ? 'true' : 'false');
    });

    document.querySelectorAll('[data-vision-current]').forEach((chip) => {
        const opcao = document.querySelector('.sidebar__vision-popover [data-visao="' + visao + '"]');
        if (!opcao) return;
        chip.querySelector('[data-vision-label]').textContent = opcao.dataset.visionLabel;
        chip.querySelector('path').setAttribute('d', opcao.querySelector('path').getAttribute('d'));
        chip.title = 'Visão ' + opcao.dataset.visionLabel;
    });
    document.querySelectorAll('[data-sidebar-visoes]').forEach((item) => {
        item.hidden = !item.dataset.sidebarVisoes.split(' ').includes(visao);
    });
    Object.keys(secoes).forEach((chave) => {
        const secao = document.querySelector('[data-visao-secao="' + chave + '"]');
        if (secao) secao.hidden = !secoes[chave];
    });

    // Abrir/fechar <details> muda o scrollHeight sem gerar scroll — sem isto os fades do nav
    // mentem sobre haver conteúdo fora da vista.
    const nav = document.querySelector('.sidebar__nav');
    if (nav) nav.dispatchEvent(new Event('scroll'));
}

// ── <details> da sidebar: aberto pela ROTA × aberto pelo USUÁRIO ────────────────────────
// `data-auto-open` marca quem abriu por causa da rota (o blade no full-load, estas funções na
// navegação SPA). Só esses fecham quando o item ativo sai de dentro deles — antes o menu só
// abria e nunca fechava, então os grupos iam acumulando abertos durante a sessão e a sidebar
// voltava a estourar a altura da tela. Clicar no <summary> remove o atributo: a partir daí o
// grupo é do usuário e o JS não encosta. docs/plataforma/sidebar.md
function abrirDetailsAncestrais(el) {
    if (!el) {
        return;
    }
    let d = el.closest('details');
    while (d && d.closest('.sidebar__nav')) {
        if (!d.open) {
            d.open = true;
            d.setAttribute('data-auto-open', '');
        }
        d = d.parentElement ? d.parentElement.closest('details') : null;
    }
}

function fecharDetailsAutoAbertos(ativo) {
    document.querySelectorAll('.sidebar__nav details[data-auto-open]').forEach((d) => {
        if (ativo && d.contains(ativo)) {
            return;
        }
        d.open = false;
        d.removeAttribute('data-auto-open');
    });
}

// Rola SÓ o .sidebar__nav até o item ativo. Element.scrollIntoView() rolaria também os
// ancestrais e a página — chegando por Ctrl+K num destino da metade de baixo, o destaque
// ficava fora da área visível do menu.
function garantirItemVisivel(el) {
    const nav = document.querySelector('.sidebar__nav');
    if (!nav) {
        return;
    }

    // `nav.contains` é obrigatório: o botão de Alertas mora no brand (fora do nav) e também é
    // data-sidebar-link — sem o guard, virar ativo lá em cima mandaria o nav rolar à toa.
    if (el && nav.contains(el) && nav.scrollHeight > nav.clientHeight) {
        const navBox = nav.getBoundingClientRect();
        const elBox = el.getBoundingClientRect();
        const margem = 8;

        if (elBox.top < navBox.top + margem) {
            nav.scrollTop -= (navBox.top + margem) - elBox.top;
        } else if (elBox.bottom > navBox.bottom - margem) {
            nav.scrollTop += elBox.bottom - (navBox.bottom - margem);
        }
    }

    // Abrir/fechar <details> muda o scrollHeight sem gerar evento de scroll — sem isto o
    // fade de topo/rodapé mente sobre haver conteúdo fora da vista.
    nav.dispatchEvent(new Event('scroll'));
}

// Called by SPA when page changes
function setActiveLink(path) {
    const allLinks = document.querySelectorAll('[data-link]');
    const sidebarLinks = document.querySelectorAll('[data-sidebar-link]');
    const sidebarGroupItems = document.querySelectorAll('[data-sidebar-group-item]');
    const sidebarUserLinks = document.querySelectorAll('[data-sidebar-user-link]');
    const sidebarGroupTriggers = document.querySelectorAll('[data-sidebar-group-trigger]');
    const userTriggers = document.querySelectorAll('.sidebar__user-trigger');
    const isSidebarLink = (link) => link.matches('[data-sidebar-link], [data-sidebar-group-item], [data-sidebar-user-link]');
    const normalizePath = (value) => {
        if (!value) {
            return '';
        }

        try {
            const url = new URL(value, window.location.origin);
            return url.pathname.replace(/\/+$/, '') || '/';
        } catch (error) {
            return String(value).replace(/[?#].*$/, '').replace(/\/+$/, '') || '/';
        }
    };
    const matchesSidebarPath = (href, currentPath) => {
        const normalizedHref = normalizePath(href);
        const normalizedPath = normalizePath(currentPath);

        if (!normalizedHref || normalizedHref === '#') {
            return false;
        }

        return normalizedPath === normalizedHref || normalizedPath.startsWith(normalizedHref + '/');
    };
    const sidebarMatchLength = (link, currentPath) => {
        if (link.hasAttribute('data-lotes-historico') && /^\/app\/consulta\/\d+(?:\/|$)/.test(currentPath)) {
            return currentPath.length;
        }
        const paths = [
            link.getAttribute('href'),
            ...(link.dataset.activePaths || '').split(',').map(value => value.trim()).filter(Boolean),
        ];

        return paths.reduce((best, candidate) => {
            if (!matchesSidebarPath(candidate, currentPath)) {
                return best;
            }

            return Math.max(best, normalizePath(candidate).length);
        }, -1);
    };

    allLinks.forEach(link => {
        if (link.hasAttribute('data-no-active')) {
            return;
        }
        if (isSidebarLink(link)) {
            return;
        }
        const isButton = link.classList.contains('btn-accent') || link.classList.contains('btn-primary') || link.classList.contains('btn-secondary');
        // 🔴 Link estilizado como botão só com utilitárias soltas (`bg-gray-800 text-white...`,
        // sem nenhuma das 3 classes acima) caía no ramo "não é botão" e levava `text-gray-600`
        // por cima do `text-white` explícito — em dark mode o catcher de `text-gray-600` gera
        // uma cor clara-fraca que, sobre o fundo de ação vívido do botão, dá contraste ~2:1
        // ("Novo Cliente" em clientes/index.blade.php era o caso). Se já tem `text-white`, é
        // texto deliberadamente branco — não é candidato a virar cinza de link inativo.
        const jaTemCorPropria = link.classList.contains('text-white');

        if (isButton) {
            link.classList.remove('ring-2', 'ring-blue-500', 'ring-offset-2');
        } else if (!jaTemCorPropria) {
            link.classList.remove('text-blue-500', 'font-semibold');
            link.classList.add('text-gray-600');
        }
    });

    allLinks.forEach(link => {
        if (link.hasAttribute('data-no-active')) {
            return;
        }
        if (isSidebarLink(link)) {
            return;
        }
        const linkHref = link.getAttribute('href');
        if (linkHref && path.startsWith(linkHref)) {
            const isButton = link.classList.contains('btn-accent') || link.classList.contains('btn-primary') || link.classList.contains('btn-secondary');

            if (isButton) {
                link.classList.add('ring-2', 'ring-blue-500', 'ring-offset-2');
            } else {
                link.classList.remove('text-gray-600');
                link.classList.add('text-blue-500');
            }

            // If link is inside a submenu, expand the parent group
            const groupMenu = link.closest('.sidebar__group-menu');
            if (groupMenu) {
                const group = groupMenu.closest('.sidebar__group');
                if (group && group.tagName === 'DETAILS' && !group.open) {
                    group.open = true;
                }
            }

            // O menu do usuário NÃO se abre sozinho: desde que virou popover (app.css) ele fica
            // por cima do nav, e abrir por causa da rota cobriria o rodapé do menu de navegação em
            // toda tela de conta. Quem marca "você está aqui" é o `sidebar__user-trigger--active`.
        }
    });

    sidebarLinks.forEach(link => {
        link.classList.remove('sidebar__item--active');
        link.removeAttribute('aria-current');
    });
    let bestSpaLink = null;
    let bestSpaLinkLen = -1;
    sidebarLinks.forEach(link => {
        const len = sidebarMatchLength(link, path);
        if (len > bestSpaLinkLen) {
            bestSpaLinkLen = len;
            bestSpaLink = link;
        }
    });
    if (bestSpaLink) {
        bestSpaLink.classList.add('sidebar__item--active');
        bestSpaLink.setAttribute('aria-current', 'page');
    }

    // ATALHO no fim da linha (Histórico dentro de Consulta): a LINHA acende porque é o mesmo
    // produto — `data-active-paths="/app/consulta"` no item cobre painel, histórico e detalhe do
    // lote —, e o atalho ganha o seu próprio marcador para dizer QUAL das duas metades está
    // aberta. Sem este passo, `/app/consultas` e `/app/consulta/historico` pintariam idêntico.
    // Fora do laço dos itens de propósito: o atalho leva `data-no-active` e não é candidato a
    // `sidebar__item--active` (a faixa de borda a borda é da linha, não de um botão de 26px).
    document.querySelectorAll('[data-sidebar-atalho]').forEach((atalho) => {
        const ativo = sidebarMatchLength(atalho, path) >= 0;
        atalho.classList.toggle('sidebar__item-atalho--ativo', ativo);
        if (ativo) {
            atalho.setAttribute('aria-current', 'page');
            // `aria-current` é de UM alvo. A linha continua PINTADA (é o mesmo produto), mas quem
            // se anuncia como página atual passa a ser o atalho — dois "página atual" na mesma
            // linha mandam o leitor de tela a dois destinos diferentes.
            const item = atalho.parentElement
                ? atalho.parentElement.querySelector('[data-sidebar-link]')
                : null;
            if (item) {
                item.removeAttribute('aria-current');
            }
        } else {
            atalho.removeAttribute('aria-current');
        }
    });

    sidebarGroupItems.forEach(link => {
        link.classList.remove('sidebar__group-menu-item--active');
        link.removeAttribute('aria-current');
    });
    sidebarGroupTriggers.forEach(trigger => {
        trigger.classList.remove('sidebar__group-trigger--active');
    });
    let bestSpaGroupItem = null;
    let bestSpaGroupItemLen = -1;
    sidebarGroupItems.forEach(link => {
        if (link.dataset.navShortcut) return;
        const destino = new URL(link.href, window.location.origin);
        const busca = new URLSearchParams(window.location.search);
        if ([...destino.searchParams].some(([chave, valor]) => busca.get(chave) !== valor)) return;
        const tamanho = sidebarMatchLength(link, path);
        const len = tamanho < 0 ? -1 : tamanho + (destino.search ? 0.5 : 0);
        if (len > bestSpaGroupItemLen) {
            bestSpaGroupItemLen = len;
            bestSpaGroupItem = link;
        }
    });
    if (bestSpaGroupItem && bestSpaGroupItemLen >= bestSpaLinkLen) {
        bestSpaLink?.classList.remove('sidebar__item--active');
        bestSpaLink?.removeAttribute('aria-current');
        bestSpaGroupItem.classList.add('sidebar__group-menu-item--active');
        bestSpaGroupItem.setAttribute('aria-current', 'page');

        const group = bestSpaGroupItem.closest('[data-sidebar-group]');
        const trigger = group ? group.querySelector('[data-sidebar-group-trigger]') : null;
        if (trigger) {
            trigger.classList.add('sidebar__group-trigger--active');
        }
    }

    // Abre TODOS os <details> ancestrais do item ativo (seção + grupo, em qualquer
    // profundidade) — é isso que mantém a seção colapsada utilizável: quem chega em rota
    // fiscal pela palette ou por deep link vê o menu já aberto no lugar certo.
    const ativoNaNav = bestSpaGroupItem || bestSpaLink;
    abrirDetailsAncestrais(ativoNaNav);
    fecharDetailsAutoAbertos(ativoNaNav);
    garantirItemVisivel(bestSpaGroupItem?.closest('[data-sidebar-group]')?.querySelector('[data-sidebar-group-trigger]') || ativoNaNav);

    sidebarUserLinks.forEach(link => {
        link.classList.remove('sidebar__user-menu-item--active');
        link.removeAttribute('aria-current');
    });
    userTriggers.forEach(trigger => {
        trigger.classList.remove('sidebar__user-trigger--active');
    });
    sidebarUserLinks.forEach(link => {
        // `data-active-paths` vale aqui como já valia nos itens do nav (sidebarMatchLength): a
        // família "Assinatura e saldo" mora em TRÊS raízes (/app/saldo, /app/faixa-comercial,
        // /app/planos, as abas do AbasConta), e prefixo do href sozinho só acenderia numa delas.
        if (sidebarMatchLength(link, path) >= 0) {
            link.classList.add('sidebar__user-menu-item--active');
            link.setAttribute('aria-current', 'page');

            const userDetails = link.closest('details');
            const userTrigger = userDetails ? userDetails.querySelector('.sidebar__user-trigger') : null;
            // Sem `open` aqui: o popover ficaria aberto sobre o nav enquanto durasse a rota.
            if (userTrigger) {
                userTrigger.classList.add('sidebar__user-trigger--active');
            }
        }
    });
}

// Teclado do drawer compartilhado: fechar com Escape e manter o foco dentro enquanto aberto.
document.addEventListener('keydown', event => {
    const drawer = document.querySelector('.sidebar--open');
    if (!drawer || window.matchMedia('(min-width: 768px)').matches) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        // Uma camada por Esc: com um submenu aberto, fecha só ele. O preventDefault acima também
        // impede o popover de se fechar sozinho, e fechar a gaveta deixava o submenu solto na
        // top layer, por cima da tela.
        const [submenu] = submenusAbertos(drawer);
        if (submenu) {
            submenu.hidePopover();
            return;
        }
        window.closeSidebarDrawer?.();
    } else if (event.key === 'Tab') {
        const controls = [...drawer.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), summary, [tabindex="0"]')]
            .filter(el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
        const first = controls[0], last = controls[controls.length - 1];
        if (!first) return;
        if (event.shiftKey && (document.activeElement === first || !drawer.contains(document.activeElement))) {
            event.preventDefault(); last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !drawer.contains(document.activeElement))) {
            event.preventDefault(); first.focus();
        }
    }
});

window.matchMedia('(min-width: 768px)').addEventListener('change', () => window.closeSidebarDrawer?.());

// Initialize on first load
document.addEventListener('DOMContentLoaded', () => {
    try {
        initLayout();
    } catch (e) {
        // ignore
    }
});


// O menu da conta prende o rail aberto até uma ação explícita: nunca recortar seu popover.
function fecharMenuDaConta(devolverFoco = false) {
    const menu = document.querySelector('.sidebar__user-panel[open]');
    if (!menu) return;
    menu.open = false;
    menu.closest('.sidebar')?.classList.remove('sidebar--conta');
    if (devolverFoco) menu.querySelector('summary')?.focus();
}

document.addEventListener('toggle', (event) => {
    if (!event.target.matches?.('.sidebar__user-panel')) return;
    event.target.closest('.sidebar')?.classList.toggle('sidebar--conta', event.target.open);
}, true);

document.addEventListener('click', (event) => {
    const menu = document.querySelector('.sidebar__user-panel[open]');
    if (menu && (!menu.contains(event.target) || event.target.closest('a, button[type="submit"]'))) {
        fecharMenuDaConta();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') fecharMenuDaConta(true);
});


function fecharVisaoPopover(devolverFoco = false) {
    const controle = document.querySelector('.sidebar__vision-control');
    const menu = controle?.querySelector('[data-sidebar-visao]');
    if (!menu || menu.hidden) return;
    menu.hidden = true;
    controle.querySelector('[data-vision-toggle]').setAttribute('aria-expanded', 'false');
    const sidebar = controle.closest('.sidebar');
    if (!sidebar.querySelector('.sidebar__user-panel[open]')) sidebar.classList.remove('sidebar--conta');
    if (devolverFoco) controle.querySelector('[data-vision-toggle]').focus({ preventScroll: true });
}

let limparVisaoPopover;
function initVisaoPopover() {
    limparVisaoPopover?.();
    const controle = document.querySelector('.sidebar__vision-control');
    if (!controle) return;
    const gatilho = controle.querySelector('[data-vision-toggle]');
    const menu = controle.querySelector('[data-sidebar-visao]');
    const alternar = () => {
        if (!menu.hidden) return fecharVisaoPopover(true);
        menu.hidden = false;
        gatilho.setAttribute('aria-expanded', 'true');
        controle.closest('.sidebar').classList.add('sidebar--conta');
        menu.querySelector('[aria-pressed="true"]')?.focus();
    };
    const fora = (e) => { if (!controle.contains(e.target)) fecharVisaoPopover(); };
    const teclado = (e) => { if (e.key === 'Escape') fecharVisaoPopover(true); };
    const foco = (e) => {
        // Clique/toque pode tirar o foco sem anunciar um novo alvo (relatedTarget=null).
        // Fechar aqui remove o botão antes do click/submit. Nesse caso o handler de
        // clique fora decide; Tab para um elemento externo continua fechando o menu.
        if (e.relatedTarget && !controle.contains(e.relatedTarget)) fecharVisaoPopover();
    };
    gatilho.addEventListener('click', alternar);
    document.addEventListener('click', fora);
    document.addEventListener('keydown', teclado);
    controle.addEventListener('focusout', foco);
    const limpar = () => {
        fecharVisaoPopover();
        gatilho.removeEventListener('click', alternar);
        document.removeEventListener('click', fora);
        document.removeEventListener('keydown', teclado);
        controle.removeEventListener('focusout', foco);
    };
    limparVisaoPopover = limpar;
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.sidebarVisao = limpar;
}


// Popover API: Safari/iOS < 17, Chrome < 114 e Firefox < 125 não têm. Lá `:popover-open` em seletor
// é SyntaxError e derrubaria o handler inteiro, então todo acesso aos submenus abertos passa por
// aqui. O CSS (`@supports not selector(:popover-open)`) mostra os submenus como lista aberta.
const suportaPopover = typeof HTMLElement !== 'undefined' && Object.prototype.hasOwnProperty.call(HTMLElement.prototype, 'popover');
function submenusAbertos(raiz = document) {
    if (!suportaPopover) return [];
    return [...raiz.querySelectorAll('.sidebar__flyout')].filter(menu => menu.matches(':popover-open'));
}

let limparSidebarFlyouts;
function initSidebarFlyouts() {
    limparSidebarFlyouts?.();
    const sidebar = document.querySelector('.sidebar');
    if (!sidebar || !suportaPopover) return;
    const menus = [...sidebar.querySelectorAll('.sidebar__flyout')];
    const fechar = () => submenusAbertos(sidebar).forEach(menu => menu.hidePopover());
    const posicionar = (menu) => {
        const trigger = menu.closest('[data-sidebar-group]').querySelector('[data-sidebar-group-trigger]');
        const rect = trigger.getBoundingClientRect();
        const desktop = matchMedia('(min-width: 768px) and (hover: hover)').matches;
        const left = desktop ? sidebar.getBoundingClientRect().left + 264 : 12;
        menu.style.left = Math.min(left, window.innerWidth - menu.offsetWidth - 12) + 'px';
        menu.style.top = Math.max(12, Math.min(rect.top, window.innerHeight - menu.offsetHeight - 12)) + 'px';
    };
    const toggles = menus.map(menu => {
        const toggle = (e) => {
            const aberto = e.newState === 'open';
            menu.closest('[data-sidebar-group]').querySelector('[data-sidebar-group-trigger]').setAttribute('aria-expanded', String(aberto));
            const outroAberto = submenusAbertos(sidebar).some(outro => outro !== menu);
            sidebar.classList.toggle('sidebar--conta', aberto || outroAberto || !!sidebar.querySelector('.sidebar__user-panel[open]') || !!sidebar.querySelector('.sidebar__vision-popover:not([hidden])'));
            if (aberto) posicionar(menu);
        };
        menu.addEventListener('toggle', toggle);
        return { menu, toggle };
    });
    const navegar = e => { if (e.target.closest('.sidebar__flyout a')) fechar(); };
    sidebar.addEventListener('click', navegar);
    window.addEventListener('resize', fechar);
    const limpar = () => {
        fechar();
        toggles.forEach(({menu, toggle}) => menu.removeEventListener('toggle', toggle));
        sidebar.removeEventListener('click', navegar);
        window.removeEventListener('resize', fechar);
    };
    limparSidebarFlyouts = limpar;
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.sidebarFlyouts = limpar;
}
