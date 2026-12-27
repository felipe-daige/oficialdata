import './bootstrap';
import Motion from './motion';

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('app');
    if (!app) return;

    const isAuthenticatedPath = (path) => path === '/consultas' || path.startsWith('/app/');
    const caminhoAdmin = (path) => /^\/app\/admin(?:\/|$)/.test(path);
    const linkNavegavel = (link, event = null) => {
        if (!link?.href || (event && (event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey))) return false;
        if (link.hasAttribute('download') || (link.target && link.target.toLowerCase() !== '_self')) return false;
        const url = new URL(link.href, window.location.origin);
        return url.origin === window.location.origin && isAuthenticatedPath(url.pathname);
    };
    const encontrarAncora = (hash) => {
        const bruto = hash.slice(1);
        let id = bruto;
        try { id = decodeURIComponent(bruto); } catch { /* fragmento literal */ }
        return document.getElementById(id) || document.getElementById(bruto);
    };

    const _SPA_STATE_KEY = '__oficialdataSpa';
    const _HISTORY_CACHE_LIMIT = 24;
    const _historyCache = new Map();
    const _newHistoryKey = () => `spa-${Date.now()}-${Math.random().toString(36).slice(2)}`;
    const _browserUrl = (url = window.location.href) => {
        const parsed = new URL(url, window.location.origin);
        return `${parsed.pathname}${parsed.search}${parsed.hash}`;
    };
    const _spaState = (state = history.state) => (
        state && typeof state === 'object' && state[_SPA_STATE_KEY]
            ? state[_SPA_STATE_KEY]
            : null
    );
    const _stateWithSpa = (key, url) => ({
        ...(history.state && typeof history.state === 'object' ? history.state : {}),
        [_SPA_STATE_KEY]: { key, url },
    });
    const _storeHistoryEntry = (key, html, url, scrollY = 0) => {
        if (!key || typeof html !== 'string') return;

        _historyCache.delete(key);
        _historyCache.set(key, { html, url, scrollY: Math.max(0, Number(scrollY) || 0) });

        while (_historyCache.size > _HISTORY_CACHE_LIMIT) {
            _historyCache.delete(_historyCache.keys().next().value);
        }
    };

    // O HTML inicial precisa ser capturado antes de qualquer processamento dos scripts.
    // Ele vira o snapshot restaurável da primeira entrada do histórico desta aba.
    const _initialHistoryMeta = _spaState();
    let _renderedHistoryKey = _initialHistoryMeta?.key || _newHistoryKey();
    if (!_initialHistoryMeta?.key) {
        history.replaceState(_stateWithSpa(_renderedHistoryKey, _browserUrl()), '', window.location.href);
    }
    _storeHistoryEntry(_renderedHistoryKey, app.innerHTML, _browserUrl(), window.scrollY);

    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    // `manual` acima é o que deixa a navegação do SPA colocar o scroll no lugar certo — mas ele
    // desliga junto a restauração nativa do F5, e o cache de scroll do SPA (`_historyCache`) vive
    // em memória, que o reload zera. Resultado: recarregar jogava para o topo, sempre. A chave da
    // entrada mora em `history.state`, que SOBREVIVE ao reload, então dá para persistir a posição
    // por chave e devolver só no reload.
    const _SCROLL_PREFIXO = 'od-scroll:';
    const _chaveScroll = () => `${_SCROLL_PREFIXO}${_renderedHistoryKey}`;

    // Só a gravação. `sessionStorage.setItem` é síncrono e roda na thread principal: pendurar isso
    // em todo frame de rolagem trava a barra em página longa (o dossiê de 212 sócios mede 8.391px
    // no celular). Um write a cada 200ms basta — o `pagehide` fecha a conta antes de sair.
    let _ultimaGravacao = 0;
    const _persistirScroll = (forcar = false) => {
        const agora = Date.now();
        if (!forcar && agora - _ultimaGravacao < 200) return;
        _ultimaGravacao = agora;

        try {
            sessionStorage.setItem(_chaveScroll(), String(Math.max(0, Math.round(window.scrollY) || 0)));
        } catch (e) {
            // Modo privado ou cota estourada: perder a posição é aceitável, quebrar a página não.
        }
    };

    // A varredura do keyspace é O(n) e não pode acompanhar a rolagem — roda uma vez, na saída.
    // Uma navegação longa criaria uma chave por entrada do histórico; a poda mantém as mais
    // recentes e descarta o rabo. Ordena pelo timestamp que a própria chave carrega
    // (`spa-<epoch>-<rand>`), porque apagar tudo menos a atual quebraria o segundo Back seguido:
    // a entrada anterior ainda vai ser visitada e a posição dela precisa existir.
    const _LIMITE_SCROLLS = 20;
    const _limparScrollsAntigos = () => {
        try {
            const atual = _chaveScroll();
            const sobrando = [];
            for (let i = 0; i < sessionStorage.length; i += 1) {
                const chave = sessionStorage.key(i);
                if (chave && chave.startsWith(_SCROLL_PREFIXO) && chave !== atual) sobrando.push(chave);
            }
            if (sobrando.length <= _LIMITE_SCROLLS) return;

            // Tira o prefixo ANTES de partir: `od-scroll:` também tem hífen, então
            // `chave.split('-')[1]` devolveria `"scroll:spa"` e a ordenação viraria arbitrária.
            // O que sobra é `spa-<epoch>-<rand>`, e o epoch é o índice 1.
            const idade = (chave) => Number(chave.slice(_SCROLL_PREFIXO.length).split('-')[1]) || 0;
            sobrando.sort((a, b) => idade(b) - idade(a));
            sobrando.slice(_LIMITE_SCROLLS).forEach((chave) => sessionStorage.removeItem(chave));
        } catch (e) {
            // idem
        }
    };

    window.addEventListener('scroll', () => _persistirScroll(), { passive: true });
    window.addEventListener('pagehide', () => {
        _persistirScroll(true);
        _limparScrollsAntigos();
    });

    // Reload e volta/avança. Abrir por link ou digitando a URL continua começando no topo.
    //
    // `back_forward` entra aqui porque página pública nunca passa pelo `navegar()` — o handler de
    // clique ignora caminho fora de `/app/`, então voltar para uma landing longa que perdeu o
    // bfcache re-executa este arquivo com `_historyCache` vazio, e o `manual` da linha 45 já matou
    // a restauração nativa. A posição certa está no sessionStorage sob a chave desta entrada, que
    // `history.state` preserva.
    const _navegacao = performance.getEntriesByType?.('navigation')?.[0];
    if (_navegacao?.type === 'reload' || _navegacao?.type === 'back_forward') {
        let _alvoScroll = 0;
        try {
            _alvoScroll = Number(sessionStorage.getItem(_chaveScroll())) || 0;
        } catch (e) {
            _alvoScroll = 0;
        }

        if (_alvoScroll > 0) {
            // Vale mesmo com `#ancora` na URL: quem deu F5 pode ter rolado para longe dela, e o
            // pedido é voltar para onde a pessoa estava, não para onde o fragmento aponta.
            const _restaurar = () => window.scrollTo(0, _alvoScroll);
            window.addEventListener('load', () => {
                if (document.querySelector('.od-home')) {
                    const suave = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    requestAnimationFrame(() => window.scrollTo({
                        top: _alvoScroll,
                        behavior: suave ? 'smooth' : 'auto',
                    }));
                    return;
                }
                _restaurar();
                // Fonte web e imagem sem dimensão declarada mudam a altura DEPOIS do `load`; uma
                // segunda passada no frame seguinte evita parar algumas centenas de px acima.
                requestAnimationFrame(_restaurar);
            });
        } else if (window.location.hash) {
            // Sem posição guardada e com fragmento: `scrollRestoration = 'manual'` cancela também
            // o salto nativo para a âncora no reload, e o F5 caía no topo. Reaplica à mão.
            // `decodeURIComponent` lança `URIError` em fragmento com `%` solto (`#desconto-50%`),
            // e aqui isso derrubaria o resto do `DOMContentLoaded` inteiro — interceptação de
            // link, popstate, boot dos scripts de página. O bruto é o fallback.
            const _bruto = window.location.hash.slice(1);
            let _id = _bruto;
            try {
                _id = decodeURIComponent(_bruto);
            } catch (e) {
                _id = _bruto;
            }

            const _ancora = document.getElementById(_id) || document.getElementById(_bruto);
            if (_ancora) {
                window.addEventListener('load', () => {
                    _ancora.scrollIntoView();
                    requestAnimationFrame(() => _ancora.scrollIntoView());
                });
            }
        }
    }

    function salvarEntradaRenderizada() {
        const entry = _historyCache.get(_renderedHistoryKey);
        if (entry) {
            entry.scrollY = Math.max(0, Number(window.scrollY) || 0);
        }
    }

    // Sistema de gerenciamento de recursos globais
    window._spaResources = {
        intervals: [],
        swipers: [],
        listeners: []
    };

    // Registro de scripts externos já carregados, por PATH normalizado (sem querystring).
    // Evita double-load quando a view versiona o src com ?v=filemtime (cache-busting): sem
    // isso o dedup por src exato tratava `/js/bi.js?v=1` e `/js/bi.js` como scripts distintos,
    // e o tag do load inicial (fora do <head>) não era encontrado na re-navegação → recarga +
    // listeners/gráficos duplicados. Semeado no boot com todo <script src> já presente.
    const _scriptsCarregados = new Set();
    // Scripts de view são carregados uma única vez, mas precisam reinicializar seus
    // bindings quando o HTML volta ao #app. A chave é o PATH normalizado do src.
    const _spaScriptInitializers = {
        '/js/dashboard.js': 'initDashboard',
        '/js/bi.js': 'initBi',
        '/js/equipe.js': 'initEquipe',
        '/js/risk-score.js': 'initRiskScore',
        '/js/clearance.js': 'initValidacao',
        '/js/clearance-resultado.js': 'initClearanceResultado',
        '/js/clearance-notas.js': 'initClearanceNotas',
        '/js/clearance-buscar.js': 'initClearanceBuscar',
        '/js/consulta-lote.js': 'initConsultaLote',
        '/js/consulta-lote-detalhe.js': 'initConsultaLoteDetalhe',
        '/js/consulta-fontes.js': 'initConsultaFontes',
        '/js/calculo-assistente.js': 'initCalculoAssistente',
        '/js/custo-processo.js': 'initCustoProcesso',
        '/js/regimes-tributarios.js': 'initSimuladorRegimesTributarios',
        '/js/novo-calculo-modal.js': 'initNovoCalculoModal',
        '/js/processos.js': 'initProcessosPage',
        '/js/acervo-hibrido.js': 'initAcervoHibrido',
        '/js/recarga.js': 'initRecarga',
        '/js/assinatura.js': 'initPlanos',
        '/js/efd-importacao-progresso.js': 'initEfdImportacaoProgresso',
        '/js/xml-importacao-progresso.js': 'initXmlImportacaoProgresso',
    };
    const _normalizarScriptSrc = (src) => {
        try {
            const url = new URL(src, window.location.origin);
            return url.origin === window.location.origin ? url.pathname : url.origin + url.pathname;
        } catch (e) {
            return String(src).split('?')[0];
        }
    };
    document.querySelectorAll('script[src]').forEach((s) => {
        _scriptsCarregados.add(_normalizarScriptSrc(s.getAttribute('src')));
    });

    // Funcao para atualizar CSRF token apos navegacao SPA
    async function atualizarCsrfToken() {
        try {
            const response = await fetch('/api/csrf-token', {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (response.ok) {
                const data = await response.json();
                if (data.csrf_token) {
                    const meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta) {
                        meta.setAttribute('content', data.csrf_token);
                        console.log('[SPA] CSRF token atualizado');
                    }
                }
            }
        } catch (e) {
            console.error('[SPA] Erro ao atualizar CSRF token:', e);
        }
    }

    // Configuração de mapeamento para páginas com nomes de arquivo diferentes
    const _spaScriptOverrides = {
        monitoramento: null, // Código inline na view
        importacaoEfd: null, // Código inline na view
        importacao: null, // Código inline na view (importação XML)
        monitoramentoAvulso: null, // Código inline na view
        consultasAvulso: null, // Código inline na view (mesma view do monitoramentoAvulso)
        monitoramentoHistorico: null, // Código inline na view
        monitoramentoParticipante: null, // Código inline na view
        // `/app/consultas` é o PAINEL de consulta desde 2026-08-01 (era /app/consulta/painel), e
        // `/app/consultas/*` segue sendo prefixo legado (routes/web.php). Nenhum dos dois tem init
        // derivado do slug: o painel traz `<script src="/js/consulta-fontes.js">` na própria view e
        // religa por `_spaScriptInitializers` → initConsultaFontes. Apontar pro bundle aqui fazia o
        // SPA baixar consulta-lote.js à toa em /consultas/{historico,planos} e depois girar
        // `tentarExecutarFuncao` 15×200ms (3s) atrás de um `initConsultas` que não existe.
        consultas: null,
        // `/consulta` e `/consulta/{cnpj}` são públicas e têm o JS inline na própria view. Sem
        // esta entrada o boot deriva `/js/consulta.js`, que não existe, e toda visita ao dossiê
        // dispara um 404 de script.
        consulta: null,
        // `/criar-conta` virou `/cadastro`, mas o arquivo continua `criar-conta.js`. Sem o
        // apelido o fallback busca `/js/cadastro.js` e recebe 404 — e nesse caminho o init do
        // formulário de cadastro não roda.
        cadastro: '/js/criar-conta.js',
        // Páginas por público (`PaginasPublico::SLUGS`) e /sobre: sem JS próprio, usam o
        // home-ao-vivo.js do layout. Sem isto o fallback pede `/js/{pagina}.js` e leva 404.
        advocacia: null,
        imobiliarias: null,
        creditoECobranca: null,
        empresas: null,
        sobre: null,
        // /termos, /privacidade e /apis (e /apis/{chave}) também não têm JS próprio (10/12/2026).
        termos: null,
        privacidade: null,
        apis: null,
        consultaLote: null,
        bi: null, // Script carregado como tag externa na view — nao tentar recarregar no SPA
        notas: null, // Código inline na view
        alertas: null, // Código inline na view
        clearance: null, // Código inline/script externo por view de clearance
        cliente: null, // Código inline na view
        clientes: null, // Código inline na view
        perfil: '/js/perfil.js',
        configuracoes: null, // Código inline na view (sem isso o SPA busca /js/configuracoes.js → 404)
        arquivos: null, // Página usa formulários/downloads nativos; não há bundle JS dedicado
    };

    // Converte slug (com hífen/underscore) para camelCase
    function slugToCamel(slug) {
        return slug
            .split(/[-_]+/)
            .filter(Boolean)
            .map((parte, index) => index === 0 
                ? parte.toLowerCase() 
                : parte.charAt(0).toUpperCase() + parte.slice(1).toLowerCase()
            )
            .join('');
    }

    // Resolve nome da página, função init e caminho do script a partir da URL
    function obterInfoPagina(caminho) {
        const segmentos = caminho.split('/').filter(Boolean);

        let baseSlug = 'inicio';
        if (segmentos.length > 0) {
            if (segmentos[0] === 'app') {
                // Rotas autenticadas
                if (segmentos[1] === 'participante') {
                    // Rota de participante específico: /app/participante/{id}.
                    // Precisa ser um SLUG (com hífen): `slugToCamel` faz `.toLowerCase()`
                    // no primeiro pedaço, então 'monitoramentoParticipante' virava
                    // 'monitoramentoparticipante' — o init procurado ficava com o `p`
                    // minúsculo e a chave de `_spaScriptOverrides` era inalcançável.
                    baseSlug = 'monitoramento-participante';
                } else {
                    baseSlug = segmentos[1] || 'dashboard';
                }
            } else {
                baseSlug = segmentos[0];
            }
        }

        const paginaCamel = slugToCamel(baseSlug);
        const nomePagina = paginaCamel || 'inicio';
        const nomeFuncao = nomePagina === 'cliente'
            ? null
            : `init${nomePagina.charAt(0).toUpperCase() + nomePagina.slice(1)}`;
        const autenticada = segmentos[0] === 'app';
        const scriptPath = Object.prototype.hasOwnProperty.call(_spaScriptOverrides, nomePagina)
            ? _spaScriptOverrides[nomePagina]
            : (autenticada ? null : `/js/${nomePagina}.js`);

        return { nomePagina, scriptPath, nomeFuncao };
    }

    // Mapeamento específico para views
    const funcoesEspecificas = {
        '/': 'initInicio',
        '/inicio': 'initInicio',
        '/login': 'initLogin',
        '/cadastro': 'initCriarConta',
        '/agendar': 'initAgendar',
        '/solucoes': 'initSolucoes',
        '/app/importacao/efd': null, // IIFE inline na view (initImportacaoEfd nunca existiu)
        '/app/consultas/avulso': null, // IIFE inline na view (initMonitoramentoAvulso nunca existiu)
        '/app/consulta/avulso': null, // idem
        '/app/novo-participante': 'initNovoParticipante',
        '/app/novo-cliente': null, // IIFE inline na view (initNovoCliente nunca existiu)
        '/app/monitoramento/historico': 'initMonitoramentoHistorico',
        // Nota: /app/participante/{id} é tratada dinamicamente em obterInfoPagina()
        '/app/importacao/xml': 'initMonitoramentoXml',
        // Painel de consulta: o bundle vem como <script src> na própria view e religa por
        // `_spaScriptInitializers` → initConsultaFontes. Mapear `null` aqui é o que impede o
        // SPA de caçar um `initConsultas` derivado do slug. /app/consulta/{nova,painel} e
        // /app/consultas/nova são 301 pra cá — o navegar() reconcilia e resolve por esta chave.
        '/app/consultas': null,
        '/consultas': null,
        '/app/perfil': 'initPerfil',
        '/app/bi/dashboard': 'initBi',
        '/app/dashboard': 'initDashboard',
        '/app/notas': null, // IIFE inline na view, sem init function
        '/app/notas/dashboard': null, // IIFE inline na view
        '/app/alertas': null, // IIFE inline na view
        '/app/alertas/historico': null, // página estática (filtros via GET form)
        '/app/clearance/dashboard': null, // Clearance dashboard — IIFE inline
        '/app/clearance/notas': 'initClearanceNotas', // Clearance notas — reinicializa via initClearanceNotas no SPA
        '/app/clearance/buscar': 'initClearanceBuscar', // Clearance busca avulsa — reinicializa via initClearanceBuscar no SPA
    };
    
    // 0. LIMPAR RECURSOS ANTES DE NAVEGAR
    function limparRecursos() {
        // Resetar flags de inicialização ANTES de limpar recursos
        // Isso garante que as páginas possam ser reinicializadas após navegação
        
        // Resetar layout
        if (window.resetLayout && typeof window.resetLayout === 'function') {
            try {
                window.resetLayout();
            } catch (error) {
                console.error('Erro ao resetar layout:', error);
            }
        }
        
        // Resetar flags globais de inicialização se existirem
        if (typeof window._layoutInitialized !== 'undefined') {
            window._layoutInitialized = false;
        }
        if (typeof window._inicioInitialized !== 'undefined') {
            window._inicioInitialized = false;
        }
        if (typeof window._precosInitialized !== 'undefined') {
            window._precosInitialized = false;
        }
        if (typeof window._solucoesInitialized !== 'undefined') {
            window._solucoesInitialized = false;
        }
        if (typeof window._duvidasInitialized !== 'undefined') {
            window._duvidasInitialized = false;
        }
        if (typeof window._impactosInitialized !== 'undefined') {
            window._impactosInitialized = false;
        }
        if (typeof window._consultaLoteLastInit !== 'undefined') {
            window._consultaLoteLastInit = 0;
        }
        if (typeof window._consultaLoteModuleLoaded !== 'undefined') {
            window._consultaLoteModuleLoaded = false;
        }

        // Limpar todos os intervalos
        window._spaResources.intervals.forEach(intervalId => {
            clearInterval(intervalId);
        });
        window._spaResources.intervals = [];
        
        // Destruir todas as instâncias Swiper
        window._spaResources.swipers.forEach(swiper => {
            try {
                if (swiper && typeof swiper.destroy === 'function') {
                    swiper.destroy(true, true);
                }
            } catch (error) {
                // Ignorar erros ao destruir Swiper
            }
        });
        window._spaResources.swipers = [];
        
        // Remover listeners específicos (se necessário)
        window._spaResources.listeners.forEach(({ element, event, handler }) => {
            try {
                if (element && handler) {
                    element.removeEventListener(event, handler);
                }
            } catch (error) {
                // Ignorar erros ao remover listeners
            }
        });
        window._spaResources.listeners = [];
        
        // Limpar recursos de funções init específicas se existirem
        if (window._cleanupFunctions) {
            Object.values(window._cleanupFunctions).forEach(cleanup => {
                try {
                    if (typeof cleanup === 'function') {
                        cleanup();
                    }
                } catch (error) {
                    // Ignorar erros de cleanup
                }
            });
            window._cleanupFunctions = {};
        }
        
        // Destruir instâncias ApexCharts e resetar estado do módulo BI
        try {
            if (typeof window.cleanupBi === 'function') {
                window.cleanupBi();
            }
        } catch (error) {
            // Ignorar erro se cleanupBi não estiver definida (BI não foi carregado)
        }

        // Limpar alerta de erro inline ao navegar entre páginas
        try {
            if (typeof window.hideErrorAlert === 'function') {
                window.hideErrorAlert();
            } else {
                const errBox = document.getElementById('error-alert-container');
                if (errBox) errBox.innerHTML = '';
            }
        } catch (error) {
            // Ignorar
        }

        // 🔴 Modais "portados" pro <body> (`data-spa-portal`) sobrevivem ao swap, porque o swap
        // troca só o `#app`. Ao voltar para a mesma tela o HTML novo traz OUTRA cópia com o MESMO
        // id: o clique achava a cópia nova (primeira na ordem do documento), movia ela pro FIM do
        // body — atrás do órfão — e a partir daí `getElementById` do iframe/título devolvia o
        // ÓRFÃO. O modal abria em branco e só um F5 resolvia. O HTML da página sempre repõe o
        // modal, então remover o órfão aqui é seguro.
        try {
            document.querySelectorAll('body > [data-spa-portal]').forEach((el) => {
                // Órfão VISÍVEL levou o `overflow-hidden` do body junto; sem devolver, a página
                // de destino nasce sem rolagem.
                if (!el.classList.contains('hidden')) {
                    document.body.classList.remove('overflow-hidden');
                }
                el.remove();
            });
        } catch (error) {
            // Ignorar
        }
    }
    
    // 1. INTERCEPTAR CLIQUES EM LINKS
    document.body.addEventListener('click', async (e) => {
        const link = e.target.closest?.('a[data-link][href]');
        if (linkNavegavel(link, e)) {
            const linkUrl = new URL(link.href, window.location.origin);

            // O browser já sabe navegar dentro do documento sem reconstruir a view.
            if (linkUrl.hash && linkUrl.pathname + linkUrl.search === _urlRenderizada) return;

            // Paginação dentro de [data-spa-list] é tratada pelo navegarLista (swap parcial
            // do container), não pelo swap completo do #app. Deixar o handler dedicado pegar.
            if (linkUrl.searchParams.has('page') && link.closest('[data-spa-list]')?.id
                && linkUrl.pathname === _caminhoRenderizado) {
                return;
            }

            // Ignorar navegação SPA para rotas que NÃO começam com /app/
            const linkPath = linkUrl.pathname;
            if (!isAuthenticatedPath(linkPath)) {
                return; // Deixar o browser fazer navegação normal (full page reload)
            }

            // Guarda a tela que iniciou a recarga no próprio fluxo desta aba.
            if (linkUrl.origin === window.location.origin
                && (linkUrl.pathname === '/app/saldo' || linkUrl.pathname.startsWith('/app/checkout/'))
                && !linkUrl.searchParams.has('return_to')) {
                const origem = new URL(window.location.href);
                if (isAuthenticatedPath(origem.pathname)
                    && !/^\/app\/(saldo|checkout|pagamento)(\/|$)/.test(origem.pathname)) {
                    linkUrl.searchParams.set('return_to', origem.pathname + origem.search + origem.hash);
                    link.href = linkUrl.pathname + linkUrl.search;
                }
            }
            e.preventDefault(); // Não recarregar página
            e.stopPropagation(); // Evitar propagação
            console.log('[SPA] Link clicado:', link.href, 'Target:', e.target);
            try {
                await navegar(link.href); // Navegar via JavaScript
            } catch (error) {
                console.error('[SPA] Erro ao navegar:', error);
                // Fallback: recarregar página completa
                window.location.href = link.href;
            }
        }
    });

    // 1.0.1. INTERCEPTAR LINKS DE PAGINAÇÃO DENTRO DE [data-spa-list]
    document.body.addEventListener('click', (e) => {
        const link = e.target.closest?.('[data-spa-list] a[href]');
        if (!linkNavegavel(link, e)) return;

        const url = new URL(link.href, window.location.origin);

        // Só links de paginação (têm ?page=) de rotas autenticadas
        if (!url.searchParams.has('page')) return;
        if (!isAuthenticatedPath(url.pathname)) return;
        if (url.pathname !== _caminhoRenderizado) return;

        const container = link.closest('[data-spa-list]');
        if (!container || !container.id) return;

        e.preventDefault();
        e.stopPropagation();
        navegarLista(link, container).catch((error) => {
            console.error('[SPA] Falha em navegarLista:', error);
            window.location.href = link.href;
        });
    });

    // 1.1. INTERCEPTAR FORMULÁRIO DE LOGOUT
    document.body.addEventListener('submit', async (e) => {
        const form = e.target;
        if (form && (form.id === 'logout-form' || form.id === 'logout-form-header' || form.id === 'logout-form-mobile')) {
            e.preventDefault(); // Não recarregar página
            
            try {
                const formData = new FormData(form);
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': formData.get('_token')
                    },
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success && data.redirect) {
                    // Limpar recursos antes de navegar
                    limparRecursos();
                    // Recarregar página completa para trocar o header (layout muda entre autenticado/não autenticado)
                    window.location.href = data.redirect;
                } else {
                    // Fallback: recarregar página se não for JSON
                    window.location.href = data.redirect || '/inicio';
                }
            } catch (error) {
                console.error('Erro ao fazer logout:', error);
                // Fallback: recarregar página em caso de erro
                window.location.href = '/inicio';
            }
        }
    });
    
    // 1.2. PREFETCH + CACHE DE PÁGINAS (esconde o ping BR→servidor)
    // Guarda o HTML de views /app/* buscadas no hover. TTL curto porque views
    // podem embutir dados; dashboards buscam via AJAX próprio, então o shell é seguro.
    const _prefetchCache = new Map();       // urlAbs -> { html, ts }
    const _prefetchInFlight = new Map();    // urlAbs -> Promise (dedup)
    const _PREFETCH_TTL = 20000;            // 20s
    let _prefetchVersao = 0;

    function _cacheGet(urlAbs) {
        const hit = _prefetchCache.get(urlAbs);
        if (!hit) return null;
        if (Date.now() - hit.ts > _PREFETCH_TTL) {
            _prefetchCache.delete(urlAbs);
            return null;
        }
        return hit.html;
    }

    // Estilos da VIEW chegam dentro do HTML trocado: 34 views trazem o próprio `<link rel=stylesheet>`
    // no corpo (acervo-tabela, processos-painel, radar-distribuicao, consulta-alvos...). O swap é
    // `app.innerHTML = htmlNovo`, e `<link>` injetado por innerHTML não segura pintura nenhuma: o
    // markup aparece imediatamente e o CSS chega depois. Medido em Chrome 2026-10-27 com o CSS a
    // 600ms: um `<svg>` sem `width`/`height` nasce com **884×884px** — o ícone gigante que piscava
    // — e só então encolhe para os 16px da regra.
    //
    // Aquecer = pedir o arquivo por `rel="preload"` assim que o HTML chega, ANTES do swap. O
    // `<link>` real continua exatamente onde a view o pôs, então a ORDEM DA CASCATA não muda (mover
    // para o `<head>` inverteria a precedência entre o CSS da view e o do layout); o que muda é só
    // o tempo de resposta dele, que passa a vir do cache do browser.
    //
    // A dimensão intrínseca nos SVGs é a outra metade e continua sendo a rede: sem CSS nenhum o
    // ícone nasce no tamanho certo. Ver `components/admin/icone.blade.php`.
    const _estilosAquecidos = new Set();
    function _aquecerEstilos(html) {
        if (typeof html !== 'string' || html.indexOf('stylesheet') === -1) return;
        const re = /<link\b[^>]*rel=["']stylesheet["'][^>]*>/gi;
        let achado;
        while ((achado = re.exec(html)) !== null) {
            const href = /href=["']([^"']+)["']/i.exec(achado[0]);
            if (!href) continue;
            const url = href[1].replace(/&amp;/g, '&');
            if (_estilosAquecidos.has(url)) continue;
            _estilosAquecidos.add(url);
            const tag = document.createElement('link');
            tag.rel = 'preload';
            tag.as = 'style';
            tag.href = url;
            document.head.appendChild(tag);
        }
    }

    async function prefetch(href) {
        let abs;
        try {
            abs = new URL(href, window.location.origin);
        } catch (e) {
            return;
        }
        if (abs.origin !== window.location.origin || !isAuthenticatedPath(abs.pathname) || caminhoAdmin(abs.pathname)) return;
        // Abrir um assunto marca os avisos como lidos: buscar no clique, sem cache de hover.
        if (abs.pathname === '/app/mensagens' || abs.pathname.startsWith('/app/mensagens/')) return;
        if (abs.pathname === '/app/tarefas' || abs.pathname.startsWith('/app/tarefas/')) return;
        const key = abs.toString();
        if (_cacheGet(key) || _prefetchInFlight.has(key)) return;
        const versao = _prefetchVersao;

        const p = (async () => {
            try {
                const resposta = await fetch(key, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        // Marca o prefetch como prefetch. Sem este header ele é indistinguível
                        // de uma navegação real no servidor, e a trilha da conta
                        // (RegistrarAtividadeConta) registraria como "abriu a página" todo link
                        // por onde o mouse passou — acusando o colaborador de visitas que ele
                        // nunca fez.
                        'X-SPA-Prefetch': '1',
                        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
                    },
                    credentials: 'same-origin'
                });
                if (!resposta.ok) return;
                // 301/302 seguido pelo fetch: o HTML é de OUTRA URL. Cachear sob a URL pedida
                // faria o clique renderizar o destino com a URL de origem na barra (o cache
                // hit pula a reconciliação de redirect que existe no navegar()).
                if (resposta.redirected) return;
                const ct = resposta.headers.get('content-type') || '';
                if (ct.includes('application/json')) return; // redirect/erro — não cachear
                const html = await resposta.text();
                if (versao !== _prefetchVersao) return;
                _prefetchCache.set(key, { html, ts: Date.now() });
                _aquecerEstilos(html);
                while (_prefetchCache.size > _HISTORY_CACHE_LIMIT) {
                    _prefetchCache.delete(_prefetchCache.keys().next().value);
                }
            } catch (e) {
                // best-effort — silencioso
            } finally {
                _prefetchInFlight.delete(key);
            }
        })();
        _prefetchInFlight.set(key, p);
    }

    // Dispara prefetch no hover/foco do link. mouseover borbulha (mouseenter não);
    // prefetch é idempotente (cache + inFlight), então a repetição é barata.
    function _talvezPrefetch(e) {
        const alvo = e.target;
        if (!alvo || !alvo.closest) return;
        const link = alvo.closest('[data-link]');
        if (!linkNavegavel(link)) return;
        const url = new URL(link.href, window.location.origin);
        if (!isAuthenticatedPath(url.pathname)) return;
        if (url.hash && url.pathname + url.search === _urlRenderizada) return;
        // Paginação de lista usa swap parcial (navegarLista) — não cachear a página inteira
        if (url.searchParams.has('page') && link.closest('[data-spa-list]')) return;
        prefetch(link.href);
    }
    document.body.addEventListener('mouseover', _talvezPrefetch);
    document.body.addEventListener('focusin', _talvezPrefetch);

    // 2. FUNÇÃO PRINCIPAL DE NAVEGAÇÃO
    // Token de sequência: com ping alto (BR→servidor), o usuário clica um 2º link
    // enquanto o 1º ainda busca. Sem guard, as duas navegações renderizam por cima
    // uma da outra (DOM/URL/scripts errados). Cada navegar() captura seu token; ao
    // voltar de um await, se o token mudou, uma navegação mais nova assumiu → aborta.
    let _navToken = 0;
    let _navEmTransito = null;
    // Caminho do que está RENDERIZADO no #app. Não usar window.location.pathname pra
    // comparar contexto: no popstate o location já mudou pro destino antes do handler,
    // então a comparação daria sempre igual e o reload de troca de layout nunca ocorreria.
    let _caminhoRenderizado = window.location.pathname;
    // Path+search do que está renderizado. O `popstate` compara com o destino para saber se a
    // volta mexeu só no FRAGMENTO (#secao) — mesmo documento, nada a refazer.
    let _urlRenderizada = `${window.location.pathname}${window.location.search}`;
    async function navegar(url, options = {}) {
        const meuToken = ++_navToken;
        _navEmTransito = meuToken;
        // `let` porque um 301/302 (rota renomeada, ex.: /app/consulta/painel → /app/consultas)
        // é seguido pelo fetch: o destino real só se conhece DEPOIS da resposta e precisa
        // sobrescrever a URL da history, o pathname de contexto e o alvo do init.
        let targetUrl = new URL(url, window.location.origin);
        if (targetUrl.origin !== window.location.origin) {
            window.location.href = targetUrl.toString();
            return;
        }
        // O admin tem documento e assets próprios.
        if (caminhoAdmin(targetUrl.pathname)) {
            window.location.href = targetUrl.toString();
            return;
        }
        let browserUrl = `${targetUrl.pathname}${targetUrl.search}${targetUrl.hash}`;

        try {
            const {
                updateHistory = true,
                historyKey = null,
                historyHtml = null,
                restoreScroll = null,
            } = options;

            // Fechar sidebar drawer no mobile antes de navegar
            if (window.closeSidebarDrawer) {
                window.closeSidebarDrawer();
            }

            // Verificar se há mudança de contexto (autenticado <-> não autenticado)
            // URLs autenticadas: /dashboard, /app/*
            // URLs não autenticadas: /inicio, /login, etc.
            let urlPath = targetUrl.pathname;
            const currentPath = _caminhoRenderizado;
            
            // Detectar se estamos navegando para/da área autenticada
            const isDashboardArea = (path) => isAuthenticatedPath(path);
            
            const currentIsDashboard = isDashboardArea(currentPath);
            const targetIsDashboard = isDashboardArea(urlPath);
            
            // Se há mudança entre área autenticada e não autenticada, recarregar página completa
            // para garantir que o header seja trocado corretamente
            if (currentIsDashboard !== targetIsDashboard) {
                window.location.href = targetUrl.toString();
                return;
            }

            // A sidebar fica fora de #app. Entre áreas com menus distintos, carregue
            // o layout inteiro para atualizar a navegação.
            // As permissões continuam sendo verificadas nas rotas.
            const cascaDoCaminho = (path) => /^\/app\/(marketing|whatsapp)(?:\/|$)/.test(path)
                ? 'console' : 'cliente';
            const mesmaCasca = (origem, destino) => cascaDoCaminho(origem) === cascaDoCaminho(destino);

            if (!mesmaCasca(currentPath, urlPath)) {
                window.location.href = targetUrl.toString();
                return;
            }
            
            // Views persistentes podem consumir a navegação (inclusive Back/Forward) sem
            // substituir #app. O núcleo continua sendo dono da URL, tokens e histórico.
            const local = new CustomEvent('spa:navegacao-local', {
                cancelable: true,
                detail: { url: targetUrl.toString(), render: null, isCurrent: () => meuToken === _navToken },
            });
            document.dispatchEvent(local);
            if (local.defaultPrevented && typeof local.detail.render === 'function') {
                const anterior = _historyCache.get(_renderedHistoryKey);
                _storeHistoryEntry(_renderedHistoryKey, app.innerHTML, anterior?.url || _urlRenderizada, window.scrollY);
                const pronta = await local.detail.render();
                if (meuToken !== _navToken) return;
                if (pronta === false) {
                    if (!updateHistory && anterior?.url) history.replaceState(_stateWithSpa(_renderedHistoryKey, anterior.url), '', anterior.url);
                    return;
                }
                let entryKey = historyKey;
                if (updateHistory) {
                    entryKey = _newHistoryKey();
                    history.pushState(_stateWithSpa(entryKey, browserUrl), '', browserUrl);
                } else if (!entryKey) {
                    entryKey = _spaState()?.key || _newHistoryKey();
                    history.replaceState(_stateWithSpa(entryKey, browserUrl), '', browserUrl);
                }
                _renderedHistoryKey = entryKey;
                _caminhoRenderizado = targetUrl.pathname;
                _urlRenderizada = `${targetUrl.pathname}${targetUrl.search}`;
                _storeHistoryEntry(entryKey, app.innerHTML, browserUrl, window.scrollY);
                destacarLinkAtivo(targetUrl.toString());
                document.dispatchEvent(new CustomEvent('spa:navegou', {
                    detail: { path: targetUrl.pathname, url: browserUrl, local: true },
                }));
                return;
            }

            // Dois sinais para duas faixas de tempo: a barra de topo cobre a navegação curta
            // (aparece na hora), o esqueleto entra só depois de ~180ms e cobre a longa. Sem a
            // barra, todo clique resolvido em 120ms acontecia sem retorno nenhum na tela.
            Motion.progresso.iniciar();

            // Esqueleto da tela de destino (só aparece se a navegação passar de ~180ms).
            mostrarLoading(urlPath);

            // No popstate, o snapshot da entrada deixa URL e DOM coerentes no mesmo
            // instante, sem manter a página antiga já desmontada durante um novo fetch.
            if (typeof historyHtml === 'string') {
                renderizar(historyHtml);
                return;
            }

            // Cache hit de prefetch → renderiza instantâneo, sem round-trip ao servidor.
            // Só HTML puro (200, não-JSON) é cacheado; consome ao usar pra não servir velho.
            const chaveCache = targetUrl.toString();
            const htmlCacheado = _cacheGet(chaveCache);
            if (htmlCacheado !== null) {
                _prefetchCache.delete(chaveCache);
                renderizar(htmlCacheado);
                return;
            }

            // Prefetch dessa URL ainda em voo (hover → clique rápido)? Aproveita em vez
            // de disparar um 2º fetch idêntico ao servidor.
            if (_prefetchInFlight.has(chaveCache)) {
                try { await _prefetchInFlight.get(chaveCache); } catch (e) { /* segue pro fetch normal */ }
                if (meuToken !== _navToken) return;
                const htmlPre = _cacheGet(chaveCache);
                if (htmlPre !== null) {
                    _prefetchCache.delete(chaveCache);
                    renderizar(htmlPre);
                    return;
                }
            }

            // Buscar conteúdo da nova página
            const resposta = await fetch(targetUrl.toString(), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
                },
                credentials: 'same-origin'
            });

            // Navegação mais nova assumiu enquanto buscávamos → descarta esta resposta.
            if (meuToken !== _navToken) return;

            console.log('[SPA] Resposta recebida:', {
                url,
                status: resposta.status,
                ok: resposta.ok,
                contentType: resposta.headers.get('content-type'),
                redirected: resposta.redirected
            });
            
            // O admin pode recusar o GET AJAX mesmo quando o redirect é válido.
            if (resposta.redirected && resposta.url) {
                const destino = new URL(resposta.url);
                if (destino.origin === window.location.origin && caminhoAdmin(destino.pathname)) {
                    destino.hash ||= targetUrl.hash;
                    window.location.href = destino.toString();
                    return;
                }
            }

            // Verificar se é erro de autenticação (sessão expirada)
            if (resposta.status === 401 || resposta.status === 419) {
                // A página já pode estar indo embora (F5, clique num link): redirecionar daqui
                // cancelaria a navegação do usuário e o jogaria em /login — que, com sessão
                // válida, devolve 302 para /app/dashboard. Ver `resources/js/bootstrap.js`.
                if (window.__odPaginaSaindo === true) return;
                console.warn('[SPA] Erro de autenticação, redirecionando para login');
                window.location.href = '/login?motivo=spa-navegar-' + resposta.status;
                return;
            }
            
            if (!resposta.ok) {
                console.error('[SPA] Resposta não OK:', resposta.status, resposta.statusText);
                window.location.href = targetUrl.toString();
                return;
            }
            
            // Verificar se é JSON (erro de autenticação, etc.)
            const contentType = resposta.headers.get('content-type');
            if (contentType && contentType.includes('application/json')) {
                const data = await resposta.json();
                if (meuToken !== _navToken) return;

                // Só processar redirects se:
                // 1. A URL solicitada não for uma rota de API (/api/*)
                // 2. A resposta contém redirect E indica explicitamente que é um redirect de navegação
                const isApiRoute = urlPath.startsWith('/api/');
                
                if (data.redirect && !isApiRoute) {
                    // Uma rota com fragmento precisa chegar inteira ao roteador da página.
                    if (data.redirect.includes('#')) {
                        window.location.href = data.redirect;
                        return;
                    }
                    // Se a mensagem indica mudança de contexto (login/logout), recarregar página completa
                    // para garantir que o header seja trocado corretamente
                    if (data.message && (data.message.includes('logado') || data.message.includes('logout') || data.message.includes('não está logado'))) {
                        window.location.href = data.redirect;
                        return;
                    }
                    // Navegar via SPA em vez de recarregar página
                    await navegar(data.redirect, { updateHistory, historyKey, restoreScroll });
                    return;
                }
                
                // Se for JSON mas não tem redirect ou é uma rota de API, tratar como erro de navegação
                // (requisições de API não devem ser processadas pela função navegar)
                if (isApiRoute) {
                    throw new Error('Resposta JSON de API recebida em requisição de navegação');
                }
                
                throw new Error('Resposta JSON inesperada');
            }
            
            // Reconciliar redirect do servidor ANTES de renderizar. Sem isto, um 301
            // (/app/consulta/painel → /app/consultas, /app/clearance → /app/clearance/dashboard)
            // renderizava o destino mas empurrava a URL DE ORIGEM na history: a barra de
            // endereço mentia, `executarFuncoesEspecificas` resolvia o init pelo caminho antigo
            // (rodava initConsultaLote no DOM do painel) e o link ativo da sidebar ficava errado.
            if (resposta.redirected && resposta.url) {
                try {
                    const urlFinal = new URL(resposta.url, window.location.origin);
                    // Redirect que sai da área /app/* muda o layout — só o reload troca o header.
                    if (urlFinal.origin !== window.location.origin
                        || isDashboardArea(urlFinal.pathname) !== targetIsDashboard
                        || !mesmaCasca(urlFinal.pathname, currentPath)) {
                        window.location.href = urlFinal.toString();
                        return;
                    }
                    // `resposta.url` nunca traz fragmento (o browser não manda #hash pro
                    // servidor), então o deep-link do clique original é preservado à mão.
                    const hashPreservado = urlFinal.hash || targetUrl.hash;
                    urlFinal.hash = hashPreservado;
                    targetUrl = urlFinal;
                    urlPath = urlFinal.pathname;
                    browserUrl = `${urlFinal.pathname}${urlFinal.search}${hashPreservado}`;
                } catch (e) {
                    // URL inválida na resposta — segue com a pedida.
                }
            }

            // Pegar HTML da resposta e renderizar
            const html = await resposta.text();
            if (meuToken !== _navToken) return;
            _aquecerEstilos(html);
            renderizar(html);

            // Renderiza o HTML no #app + pós-processamento (scripts, layout, scroll).
            // Usado tanto pelo fetch normal quanto pelo cache de prefetch (função
            // declarada = hoisted, então a chamada do cache-check acima também a acha).
            function renderizar(htmlNovo) {
                if (meuToken !== _navToken) return;

                // `#app` volta a ser visível ANTES do swap: os inits que rodam logo abaixo medem o
                // próprio container, e medir com `hidden` dá 0×0. O esqueleto cumpre o resto do
                // piso de tempo flutuando por cima.
                _entregarEsqueleto();

                // Mesma página (paginação/filtros/ordenação) → preserva a posição de
                // scroll em vez de jogar ao topo. Captura ANTES de trocar o conteúdo.
                const mesmaPagina = urlPath === currentPath;
                const scrollAnterior = window.scrollY;

                // A view atual continua funcional enquanto a próxima está em trânsito.
                // O cleanup só acontece quando a resposta vencedora vai de fato trocar o DOM.
                salvarEntradaRenderizada();
                limparRecursos();
                app.innerHTML = htmlNovo;

                // Nas áreas de uso frequente, fade curto; o histórico aparece imediatamente.
                // As demais telas conservam o movimento de entrada já existente.
                const suave = /^\/app\/(processos|prazos|vigilancia|relatorios|mensagens)(\/|$)/.test(urlPath);
                app.dataset.spaMotion = suave ? 'suave' : '';
                if (suave && typeof historyHtml === 'string') app.classList.remove('motion-pagina-entrando');
                else Motion.animarEntradaPagina(app);

                // DOM novo: religa mídia adiada, reveal, blocos adiados e colapsos. Idempotente —
                // o que já foi processado carrega marca em `data-*`.
                Motion.iniciar(app);

                // Guarda de init gravada em `data-*` precisa cair DEPOIS do swap, não no
                // `limparRecursos()`: o atributo mora dentro do `#app` e viaja no snapshot de HTML
                // que o histórico guarda, então limpar antes é limpar o DOM que vai ser jogado
                // fora — o snapshot repõe a marca em seguida. Com ela de pé o init da página
                // desiste na hora e nada que dependia dele acontece: na home, 28 elementos
                // `.od-reveal` ficam presos em `opacity: 0` (o `html.od-js` continua valendo),
                // ou seja, página em branco depois de clicar numa âncora e voltar. Por seletor
                // para não precisar saber qual página usa qual atributo.
                app.querySelectorAll('[data-inicio-ready], [data-deck-ready]').forEach((el) => {
                    delete el.dataset.inicioReady;
                    delete el.dataset.deckReady;
                });

                // O swap troca só o `#app`; o `<head>` continua sendo o da primeira carga. Sem
                // isto, ir de /consulta/A para /consulta/B e voltar deixava a aba e o canonical
                // com o CNPJ errado — o que pesa numa página feita para ser compartilhada com
                // título por CNPJ. A view manda os dois num elemento oculto quando responde XHR.
                const meta = app.querySelector('[data-spa-meta]');
                if (meta) {
                    const titulo = meta.getAttribute('data-titulo');
                    if (titulo) document.title = titulo;

                    const canonical = meta.getAttribute('data-canonical');
                    if (canonical) {
                        let tag = document.querySelector('link[rel="canonical"]');
                        if (!tag) {
                            tag = document.createElement('link');
                            tag.setAttribute('rel', 'canonical');
                            document.head.appendChild(tag);
                        }
                        tag.setAttribute('href', canonical);
                    }

                    meta.remove();
                }

                let entryKey = historyKey;
                if (updateHistory) {
                    entryKey = _newHistoryKey();
                    history.pushState(_stateWithSpa(entryKey, browserUrl), '', browserUrl);
                } else if (!entryKey) {
                    entryKey = _spaState()?.key || _newHistoryKey();
                    history.replaceState(_stateWithSpa(entryKey, browserUrl), '', browserUrl);
                }
                if (!updateHistory && _browserUrl() !== browserUrl) {
                    history.replaceState(_stateWithSpa(entryKey, browserUrl), '', browserUrl);
                }

                const scrollDestino = restoreScroll !== null && Number.isFinite(Number(restoreScroll))
                    ? Math.max(0, Number(restoreScroll))
                    : (mesmaPagina ? scrollAnterior : 0);
                _renderedHistoryKey = entryKey;
                _storeHistoryEntry(entryKey, htmlNovo, browserUrl, scrollDestino);

                // Marca o que está de fato renderizado antes de qualquer init da view.
                _caminhoRenderizado = urlPath;
                _urlRenderizada = `${urlPath}${targetUrl.search}`;
                _navEmTransito = null;

                // A topbar mora FORA do `#app` e sobrevive ao swap, então ela não descobre
                // sozinha que a página mudou — a trilha ficaria congelada na tela da primeira
                // carga. Evento, e não chamada direta: quem escuta é opcional e o SPA não passa
                // a depender do topbar.js.
                document.dispatchEvent(new CustomEvent('spa:navegou', { detail: { path: urlPath } }));

                // Atualizar CSRF token após navegação SPA
                atualizarCsrfToken();
                // Destacar link ativo
                destacarLinkAtivo(targetUrl.toString());
                // Executar scripts da nova página
                executarScripts(meuToken);

                // Inicializar layout (menu mobile, etc.)
                if (window.initLayout && typeof window.initLayout === 'function') {
                    try {
                        window.initLayout();
                    } catch (error) {
                        console.error('Erro ao inicializar layout:', error);
                    }
                }

                window.scrollTo(0, scrollDestino);

                // Deep-link por âncora (#id) após render SPA — ex.: banner do clearance
                // apontando pro cadastro de certificado em /app/minha-empresa#certificado-digital.
                if (targetUrl.hash && restoreScroll === null) {
                    const alvoAncora = encontrarAncora(targetUrl.hash);
                    if (alvoAncora) {
                        alvoAncora.scrollIntoView({ block: 'start' });
                    }
                }

            }

        } catch (erro) {
            // Log do erro para debug
            console.error('[SPA] Erro ao navegar:', {
                url,
                error: erro.message,
                stack: erro.stack
            });
            
            if (meuToken !== _navToken) return;

            // Inclusive em falha de rede: no popstate a URL já mudou, então deixar o DOM
            // anterior seria uma inconsistência permanente. O reload é o fallback seguro.
            // Some sem chegar aos 100%: fechar a barra anunciaria um sucesso que não houve.
            Motion.progresso.cancelar();

            console.warn('[SPA] Erro na navegação SPA, recarregando página completa:', url);
            window.location.href = targetUrl.toString();
            return;
        } finally {
            // Navegação mais nova já assumiu (clique em dois links seguidos): o esqueleto na tela
            // é DELA, e derrubá-lo aqui deixaria a tela antiga à mostra durante o fetch que ainda
            // está em voo.
            if (meuToken === _navToken) {
                _navEmTransito = null;
                esconderLoading();
                Motion.progresso.completar();
            }
        }
    }

    document.addEventListener('spa:conteudo-atualizado', (event) => {
        const prefixo = event.detail?.prefixo;
        if (typeof prefixo !== 'string' || !prefixo.startsWith('/app/')) return;
        // Prefetch anterior à escrita não pode recolocar dados velhos depois da invalidação.
        ++_prefetchVersao;
        // Uma escrita invalida outras entradas da feature; voltar à lista deve buscar
        // o estado salvo, não restaurar cartões/versões anteriores à alteração.
        for (const [key, entry] of _historyCache) {
            const path = new URL(entry.url, location.origin).pathname;
            if (key !== _renderedHistoryKey && (path === prefixo || path.startsWith(prefixo + '/'))) _historyCache.delete(key);
        }
        for (const key of _prefetchCache.keys()) {
            const path = new URL(key).pathname;
            if (path === prefixo || path.startsWith(prefixo + '/')) _prefetchCache.delete(key);
        }
        const atual = _historyCache.get(_renderedHistoryKey);
        _storeHistoryEntry(_renderedHistoryKey, app.innerHTML, atual?.url || _urlRenderizada, window.scrollY);
    });

    window.navigateTo = function(url, options = {}) {
        return navegar(url, options);
    };

    // 2.1. NAVEGAÇÃO PARCIAL DE LISTA PAGINADA (troca só o container, preserva scroll)
    async function navegarLista(link, container) {
        const meuToken = ++_navToken;
        _navEmTransito = meuToken;
        esconderLoading();
        Motion.progresso.cancelar();
        const url = link.href;
        const targetUrl = new URL(url, window.location.origin);
        const browserUrl = `${targetUrl.pathname}${targetUrl.search}${targetUrl.hash}`;
        const containerId = container.id;

        // Mostrar loading localizado (overlay esmaecido sobre a lista)
        container.setAttribute('data-spa-loading', String(meuToken));

        try {
            const resposta = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
                },
                credentials: 'same-origin'
            });

            if (meuToken !== _navToken) return;

            // Redirect de sessão/rota pode mudar o layout; o núcleo faz a reconciliação.
            if (resposta.redirected || (resposta.headers.get('content-type') || '').includes('application/json')) {
                await navegar(url);
                return;
            }

            // Sessão expirada → login (igual ao navegar())
            if (resposta.status === 401 || resposta.status === 419) {
                if (window.__odPaginaSaindo === true) return;
                window.location.href = '/login?motivo=spa-lista-' + resposta.status;
                return;
            }

            if (!resposta.ok) {
                // Fallback: deixar o browser carregar a página inteira
                window.location.href = url;
                return;
            }

            const html = await resposta.text();
            if (meuToken !== _navToken) return;

            const doc = new DOMParser().parseFromString(html, 'text/html');
            const novo = doc.getElementById(containerId);

            if (!novo) {
                // Estrutura inesperada → fallback full reload
                window.location.href = url;
                return;
            }

            // Trocar SÓ o miolo da lista — não tocar no scroll
            salvarEntradaRenderizada();
            const snapshot = new DOMParser().parseFromString(
                _historyCache.get(_renderedHistoryKey)?.html || app.innerHTML, 'text/html');
            const listaSnapshot = snapshot.getElementById(containerId);
            if (listaSnapshot) listaSnapshot.innerHTML = novo.innerHTML;
            container.innerHTML = novo.innerHTML;

            // Sem animação de entrada aqui, de propósito: paginar/filtrar/ordenar é dos gestos
            // mais repetidos do produto, e movimento em gesto de alta frequência vira atrito. O
            // esmaecimento do `data-spa-loading` já é o retorno. Só religa o runtime no DOM novo.
            Motion.iniciar(container);

            // Atualizar URL (back/forward e F5 mantêm a página)
            const entryKey = _newHistoryKey();
            history.pushState(_stateWithSpa(entryKey, browserUrl), '', browserUrl);
            _renderedHistoryKey = entryKey;
            _caminhoRenderizado = targetUrl.pathname;
            _urlRenderizada = `${targetUrl.pathname}${targetUrl.search}`;
            _storeHistoryEntry(entryKey, snapshot.body.innerHTML, browserUrl, window.scrollY);

            // Avisar quem precisa reagir ao swap (estado derivado, badges, etc.)
            document.dispatchEvent(new CustomEvent('spa:list-updated', {
                detail: { container, url }
            }));
            document.dispatchEvent(new CustomEvent('spa:navegou', { detail: { path: targetUrl.pathname, url: browserUrl } }));
        } catch (erro) {
            if (meuToken !== _navToken) return;
            console.error('[SPA] Erro ao paginar lista, recarregando página:', erro);
            window.location.href = url;
        } finally {
            if (meuToken === _navToken) _navEmTransito = null;
            if (container.getAttribute('data-spa-loading') === String(meuToken)) container.removeAttribute('data-spa-loading');
        }
    }

    // 3. DESTACAR LINK ATIVO
    function destacarLinkAtivo(url) {
        // Usar a função do layout.js se disponível
        if (window.setActiveLink) {
            const caminhoAtual = new URL(url).pathname;
            window.setActiveLink(caminhoAtual);
            return;
        }
        
        // Fallback: remover destaque de todos
        document.querySelectorAll('[data-link]').forEach(link => {
            const isButton = link.dataset.button !== undefined;
            
            if (isButton) {
                // Para botões, remover indicadores visuais de ativo
                link.classList.remove('ring-2', 'ring-blue-500', 'ring-offset-2');
            } else {
                // Para links normais, remover classes de texto ativo
                link.classList.remove('text-blue-500', 'font-semibold');
                link.classList.add('text-gray-600');
            }
        });
        
        // Destacar link atual
        const caminhoAtual = new URL(url).pathname;
        const linkAtivo = document.querySelector(`[data-link][href="${caminhoAtual}"]`);
        if (linkAtivo) {
            const isButton = linkAtivo.dataset.button !== undefined;
            
            if (isButton) {
                // Para botões, usar ring como indicador visual sem alterar o peso da fonte
                linkAtivo.classList.add('ring-2', 'ring-blue-500', 'ring-offset-2');
            } else {
                // Para links normais, usar classes de texto ativo
                linkAtivo.classList.remove('text-gray-600');
                linkAtivo.classList.add('text-blue-500', 'font-semibold');
            }
        }
    }
    
    // 4. EXECUTAR SCRIPTS
    const _scriptsEmCarga = new Map();
    async function carregarScript(src, tipo = '') {
        const path = _normalizarScriptSrc(src);
        if (_scriptsEmCarga.has(path)) return _scriptsEmCarga.get(path);
        if (_scriptsCarregados.has(path)) return true;
        const script = document.createElement('script');
        script.src = src;
        script.async = false;
        if (tipo) script.type = tipo;
        const promise = new Promise((resolve) => {
            script.onload = () => { _scriptsCarregados.add(path); resolve(true); };
            script.onerror = () => { script.remove(); resolve(false); };
        });
        _scriptsEmCarga.set(path, promise);
        document.head.appendChild(script);
        try { return await promise; }
        finally { _scriptsEmCarga.delete(path); }
    }

    async function executarScripts(navigationToken = _navToken) {
        document.head.querySelectorAll('script[data-spa-inline]').forEach((s) => s.remove());
        const scripts = Array.from(app.querySelectorAll('script'));
        // O snapshot atualizado mantém a raiz da view e as ilhas JSON, mas já não tem
        // scripts executáveis. A raiz declara o init para religar esses retornos.
        const initializersToReplay = new Set(Array.from(app.querySelectorAll('[data-spa-init]:not(script)'))
            .map(element => element.dataset.spaInit).filter(Boolean));

        // Mantém a ordem declarada: um inline pode consumir a biblioteca do src anterior.
        // Cada await é seguido da guarda para não executar scripts de uma view abandonada.
        for (const script of scripts) {
            if (navigationToken !== _navToken) return;
            const tipo = (script.getAttribute('type') || '').toLowerCase();
            if (tipo && !['text/javascript', 'application/javascript', 'module'].includes(tipo)) continue;
            if (script.src) {
                const src = script.getAttribute('src');
                const path = _normalizarScriptSrc(src);
                const initializer = script.dataset.spaInit || _spaScriptInitializers[path];
                const jaCarregado = _scriptsCarregados.has(path) || _scriptsEmCarga.has(path);
                const carregou = await carregarScript(src, tipo);
                if (navigationToken !== _navToken) return;
                if (carregou && jaCarregado && initializer) initializersToReplay.add(initializer);
                script.remove();
            } else {
                const novo = document.createElement('script');
                if (tipo) novo.type = tipo;
                if (script.nonce) novo.nonce = script.nonce;
                novo.textContent = script.textContent;
                novo.setAttribute('data-spa-inline', '1');
                if (script.textContent.trim()) {
                    if (tipo === 'module') {
                        await new Promise((resolve) => {
                            novo.onload = resolve;
                            novo.onerror = resolve;
                            document.head.appendChild(novo);
                        });
                    } else document.head.appendChild(novo);
                }
                script.remove();
            }
        }
        if (navigationToken !== _navToken) return;
        initializersToReplay.forEach((initializer) => {
            if (typeof window[initializer] !== 'function') return;
            try { window[initializer](); }
            catch (error) { console.error(`Erro ao reinicializar ${initializer}:`, error); }
        });
        executarFuncoesEspecificas(navigationToken, initializersToReplay);
    }

    // 4.1. EXECUTAR FUNÇÕES ESPECÍFICAS
    function executarFuncoesEspecificas(navigationToken = _navToken, funcoesJaExecutadas = new Set()) {
        if (navigationToken !== _navToken) return;

        const caminho = window.location.pathname;
        const infoPagina = obterInfoPagina(caminho);
        const funcaoAlvo = Object.prototype.hasOwnProperty.call(funcoesEspecificas, caminho)
            ? funcoesEspecificas[caminho]
            : infoPagina.nomeFuncao;

        if (!funcaoAlvo || funcoesJaExecutadas.has(funcaoAlvo)) {
            return;
        }

        if (window[funcaoAlvo] && typeof window[funcaoAlvo] === 'function') {
            try {
                window[funcaoAlvo]();
            } catch (error) {
                console.error(`Erro ao executar função ${funcaoAlvo}:`, error);
            }
            return;
        }

        carregarJavaScriptEspecifico(caminho, navigationToken, funcaoAlvo);
    }
    
    // 4.2. CARREGAR JAVASCRIPT ESPECÍFICO (SISTEMA DINÂMICO)
    function carregarJavaScriptEspecifico(caminho, navigationToken = _navToken, nomeFuncao = null) {
        if (navigationToken !== _navToken) return;

        const infoPagina = obterInfoPagina(caminho);
        const funcaoAlvo = nomeFuncao || (Object.prototype.hasOwnProperty.call(funcoesEspecificas, caminho)
            ? funcoesEspecificas[caminho]
            : infoPagina.nomeFuncao);
        const scriptPath = infoPagina.scriptPath;

        if (!funcaoAlvo || !scriptPath) return;

        const normalizedPath = _normalizarScriptSrc(scriptPath);
        if (_scriptsCarregados.has(normalizedPath)) {
            tentarExecutarFuncao(funcaoAlvo, 0, navigationToken);
            return;
        }

        carregarScript(scriptPath).then((carregou) => {
            if (carregou) tentarExecutarFuncao(funcaoAlvo, 0, navigationToken);
            else console.warn(`[SPA] Script de página não encontrado: ${scriptPath}`);
        });
    }
    
    // 4.3. EXECUTAR FUNÇÃO ESPECÍFICA (SISTEMA DINÂMICO)
    function executarFuncaoEspecifica(caminho, navigationToken = _navToken) {
        if (navigationToken !== _navToken) return;

        // Sistema dinâmico: gera nome da função automaticamente
        // /contato → initContato
        // /sobre → initSobre
        // /dashboard → initDashboard
        const infoPagina = obterInfoPagina(caminho);
        const nomeFuncao = Object.prototype.hasOwnProperty.call(funcoesEspecificas, caminho)
            ? funcoesEspecificas[caminho]
            : infoPagina.nomeFuncao;

        if (nomeFuncao && infoPagina.nomePagina !== '') {
            // Tentar executar a função com retry
            tentarExecutarFuncao(nomeFuncao, 0, navigationToken);
        }
    }
    
    // 4.4. TENTAR EXECUTAR FUNÇÃO COM RETRY
    function tentarExecutarFuncao(nomeFuncao, tentativas, navigationToken = _navToken) {
        if (navigationToken !== _navToken) return;

        if (window[nomeFuncao] && typeof window[nomeFuncao] === 'function') {
            try {
                window[nomeFuncao]();
            } catch (error) {
                console.error(`Erro ao executar função ${nomeFuncao}:`, error);
            }
        } else if (tentativas < 15) {
            // Função ainda não está disponível, tentar novamente
            setTimeout(() => {
                tentarExecutarFuncao(nomeFuncao, tentativas + 1, navigationToken);
            }, 200);
        } else {
            console.warn(`Função ${nomeFuncao} não encontrada após ${tentativas} tentativas`);
        }
    }
    
    // 5. LOADING — esqueleto da tela de destino
    //
    // O swap do SPA é síncrono: até a resposta chegar, a tela ANTERIOR continua na frente do
    // usuário, sem nenhum sinal de que o clique foi ouvido. Em rota rápida ninguém nota; numa
    // rota que demora (fonte externa lenta, relatório grande) a tela fica parada e o usuário
    // clica de novo — foi assim que a queda do IPEADATA virou "não abre" em vez de "está
    // demorando".
    //
    // Esqueleto e não spinner porque ele responde a outra pergunta: um spinner diz "espere", o
    // esqueleto diz "espere ISTO" — a forma no lugar já é o começo da resposta, e a tela não
    // salta quando o conteúdo real chega.
    const _SKELETON_ESPERA_MS = 180;   // abaixo disto a navegação já terminou: piscar seria pior
    const _SKELETON_MINIMO_MS = 320;   // uma vez visível, fica tempo de ser lido como carregamento
    let _skeletonTimer = null;
    let _skeletonNo = null;
    let _skeletonDesde = 0;
    let _skeletonRemocao = null;

    /**
     * Qual forma desenhar. Três famílias cobrem o app inteiro; errar a família custa um layout
     * levemente diferente por 300ms, e não vale um mapa de rotas que envelheceria sozinho.
     */
    function _formaDoEsqueleto(caminho) {
        const path = String(caminho || '');

        // Detalhe: o id numérico no fim (ou seguido de subrota) é o que distingue "um processo"
        // de "os processos" — /app/processos/212 vs /app/processos/acervo.
        if (/\/\d+(\/|$)/.test(path)) return 'detalhe';

        if (/^\/app\/(dashboard|processos|bi\/dashboard|notas\/dashboard|clearance\/dashboard)$/.test(path)) {
            return 'painel';
        }

        return 'lista';
    }

    function _htmlDoEsqueleto(forma) {
        const barra = (largura) => `<span class="spa-skel__barra" style="width:${largura}"></span>`;
        const linhas = (n) => Array.from({ length: n }, () => (
            `<div class="spa-skel__linha">
                <span class="spa-skel__bolha"></span>
                <div class="spa-skel__linha-texto">${barra('62%')}${barra('34%')}</div>
                <span class="spa-skel__selo"></span>
            </div>`
        )).join('');

        const cabecalho = `<div class="spa-skel__cabecalho">${barra('220px')}${barra('340px')}</div>`;

        if (forma === 'painel') {
            return `${cabecalho}
                <div class="spa-skel__tiles">
                    ${Array.from({ length: 4 }, () => '<div class="spa-skel__tile"></div>').join('')}
                </div>
                <div class="spa-skel__bloco">${linhas(4)}</div>`;
        }

        if (forma === 'detalhe') {
            return `${cabecalho}
                <div class="spa-skel__colunas">
                    <div class="spa-skel__bloco">${linhas(5)}</div>
                    <div class="spa-skel__lateral">
                        <div class="spa-skel__tile"></div>
                        <div class="spa-skel__tile"></div>
                    </div>
                </div>`;
        }

        return `${cabecalho}
            <div class="spa-skel__filtros">
                ${Array.from({ length: 4 }, () => '<span class="spa-skel__pilula"></span>').join('')}
            </div>
            <div class="spa-skel__bloco">${linhas(7)}</div>`;
    }

    function mostrarLoading(caminho) {
        // Remoção pendente de uma navegação anterior não pode apagar o esqueleto desta.
        if (_skeletonRemocao) {
            // O timer remove um nó antigo já desacoplado de _skeletonNo.
            // Cancelá-lo deixaria esse overlay para sempre na tela.
            _skeletonRemocao = null;
        }
        if (_skeletonTimer) clearTimeout(_skeletonTimer);

        // Já visível (navegação encadeada, ex.: redirect do servidor): mantém o que está na tela
        // em vez de piscar um esqueleto novo por baixo do mesmo carregamento.
        if (_skeletonNo) return;

        _skeletonTimer = setTimeout(() => {
            _skeletonTimer = null;
            if (_skeletonNo) return;

            // `#app` fica no DOM, só oculto: `salvarEntradaRenderizada()` lê `app.innerHTML` para
            // o snapshot do histórico, e um esqueleto DENTRO do `#app` viraria o snapshot da
            // página anterior — o botão Voltar devolveria a tela cinza, para sempre.
            const alturaAnterior = app.offsetHeight;

            const no = document.createElement('div');
            no.id = 'spa-skeleton';
            // Herda as classes do `#app` para nascer na mesma caixa do flex do layout; sem elas o
            // esqueleto encolhe e a página inteira sobe.
            no.className = `${app.className} spa-skel`;
            no.setAttribute('aria-hidden', 'true');
            // Altura mínima do que saiu de cena: sem isso o documento encurta, o navegador grampeia
            // o scroll e a navegação de filtro (que preserva a posição) voltava para o topo.
            if (alturaAnterior > 0) no.style.minHeight = `${alturaAnterior}px`;
            no.innerHTML = _htmlDoEsqueleto(_formaDoEsqueleto(caminho));

            app.hidden = true;
            app.setAttribute('aria-busy', 'true');
            app.insertAdjacentElement('afterend', no);
            _skeletonNo = no;
            _skeletonDesde = Date.now();
        }, _SKELETON_ESPERA_MS);
    }

    /**
     * Handoff: devolve o `#app` à tela ANTES do swap, e o que sobra do piso de tempo o esqueleto
     * cumpre flutuando por cima.
     *
     * Sem isto o `#app` continuaria com `hidden` durante `executarScripts()`, e todo init que mede
     * o próprio container mediria 0×0 — ApexCharts nos painéis e o Leaflet do endereço nascem
     * vazios e não se recuperam sozinhos. O piso de tempo existe para não piscar; não pode custar
     * a montagem da tela que ele está anunciando.
     */
    function _entregarEsqueleto() {
        app.hidden = false;
        app.removeAttribute('aria-busy');
        _flutuar(_skeletonNo);
    }

    /**
     * Tira o esqueleto do fluxo, congelado no retângulo que ele já ocupava.
     *
     * `fixed` e não `absolute`: dispensa um pai posicionado (o `#app` não é) e a rolagem que possa
     * acontecer nos ~300ms restantes não paga um reflow. Idempotente — a entrega e o descarte
     * chamam os dois.
     */
    function _flutuar(no) {
        if (!no || no.dataset.saindo === '1') return;

        const r = no.getBoundingClientRect();
        no.dataset.saindo = '1';
        no.style.position = 'fixed';
        no.style.top = `${r.top}px`;
        no.style.left = `${r.left}px`;
        no.style.width = `${r.width}px`;
        no.style.height = `${r.height}px`;
        no.style.minHeight = '0';
        no.style.pointerEvents = 'none';
        no.style.overflow = 'hidden';
    }

    function esconderLoading() {
        if (_skeletonTimer) {
            clearTimeout(_skeletonTimer);
            _skeletonTimer = null;
        }

        if (!_skeletonNo) {
            app.hidden = false;
            app.removeAttribute('aria-busy');
            return;
        }

        // Piso de tempo visível: resposta que chega 20ms depois do esqueleto aparecer produzia um
        // lampejo cinza — pior que não ter sinal nenhum.
        const restante = Math.max(0, _SKELETON_MINIMO_MS - (Date.now() - _skeletonDesde));
        const no = _skeletonNo;
        _skeletonNo = null;

        // Caminho que NÃO renderizou (erro, redirect, 401): o `#app` volta aqui, porque ninguém
        // chamou a entrega. Quando o render aconteceu, isto é no-op.
        app.hidden = false;
        app.removeAttribute('aria-busy');

        if (restante === 0) {
            no.remove();
            return;
        }

        // Sem render (erro, redirect) ninguém chamou a entrega — o esqueleto flutua a partir daqui.
        _flutuar(no);
        no.classList.add('spa-skel--saindo');
        _skeletonRemocao = setTimeout(() => {
            _skeletonRemocao = null;
            no.remove();
        }, restante);
    }

    // 6. BOTÕES VOLTAR/AVANÇAR
    window.addEventListener('popstate', (event) => {
        // Cruzou a fronteira autenticado (/app/*) ↔ público? O layout/header muda, então
        // recarrega a página inteira (o location já é o destino) em vez de fazer swap SPA.
        const alvoIsApp = isAuthenticatedPath(location.pathname);
        const renderIsApp = isAuthenticatedPath(_caminhoRenderizado);
        if (alvoIsApp !== renderIsApp) {
            window.location.reload();
            return;
        }

        // Fragmento (#secao) é navegação NO MESMO documento, e o navegador dispara `popstate`
        // junto com `hashchange`. Sem esta guarda, tocar num atalho de âncora fazia o SPA refazer
        // fetch + swap do `#app` INTEIRO: na /consulta são ~200KB de HTML rebaixados e todos os
        // scripts inline reexecutados, no meio da rolagem que o próprio atalho acabou de
        // disparar — no celular a página fica sem responder ao dedo até o swap terminar, e o
        // toque seguinte paga tudo de novo. Vale inclusive para página PÚBLICA, que o SPA nem
        // gerencia (o handler de clique ignora caminho fora de `/app/`).
        if (`${window.location.pathname}${window.location.search}` === _urlRenderizada) {
            // Back durante um fetch retorna à view que ainda está montada. Também precisa
            // invalidar o fetch; caso contrário ele renderiza depois e desfaz o Back.
            if (_navEmTransito !== null) {
                ++_navToken;
                _navEmTransito = null;
            }
            esconderLoading();
            Motion.progresso.cancelar();
            const metaFragmento = _spaState(event.state);
            if (metaFragmento?.key) _renderedHistoryKey = metaFragmento.key;

            const bruto = window.location.hash.slice(1);
            let alvoFragmento = null;
            if (bruto) {
                // `decodeURIComponent` lança `URIError` em fragmento com `%` solto; o bruto é o
                // fallback, como no bloco de restauração de scroll lá em cima.
                let idFragmento = bruto;
                try {
                    idFragmento = decodeURIComponent(bruto);
                } catch (e) {
                    idFragmento = bruto;
                }
                alvoFragmento = document.getElementById(idFragmento) || document.getElementById(bruto);
            }

            if (alvoFragmento) {
                alvoFragmento.scrollIntoView({ block: 'start' });
            } else {
                // Voltar de `#secao` para a URL sem fragmento: `scrollRestoration = 'manual'`
                // desligou a restauração nativa, então a posição vem do cache desta entrada.
                const cacheFragmento = metaFragmento?.key ? _historyCache.get(metaFragmento.key) : null;
                if (cacheFragmento && Number.isFinite(Number(cacheFragmento.scrollY))) {
                    window.scrollTo(0, Math.max(0, Number(cacheFragmento.scrollY)));
                }
            }
            return;
        }

        salvarEntradaRenderizada();
        const meta = _spaState(event.state);
        const cached = meta?.key ? _historyCache.get(meta.key) : null;

        navegar(window.location.href, {
            updateHistory: false,
            historyKey: meta?.key || null,
            historyHtml: cached?.url === _browserUrl() ? cached.html : null,
            restoreScroll: cached?.scrollY ?? null,
        });
    });
    
    // 7. INICIALIZAR
    destacarLinkAtivo(window.location.href);
    
    // 8. CARREGAR JAVASCRIPT NA PRIMEIRA CARGA
    function carregarJavaScriptInicial() {
        const initialToken = _navToken;
        // Scripts presentes no HTML inicial já foram executados pelo parser. Recriá-los aqui
        // executava cada IIFE duas vezes e deixava listeners órfãos após a primeira navegação.
        // Só chamamos o init de página (ou carregamos o bundle convencional, se explícito).
        setTimeout(() => {
            try {
                executarFuncoesEspecificas(initialToken);
            } catch (error) {
                console.error('Erro ao executar funções específicas na primeira carga:', error);
            }
        }, 150);
    }
    
    // 9. CARREGAR JAVASCRIPT NA PRIMEIRA CARGA
    carregarJavaScriptInicial();

});
