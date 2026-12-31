/**
 * Catálogo de consultas — filtro, paginação, chips e "selecionar todas".
 *
 * COMPORTAMENTO ÚNICO da grade de fontes, hoje numa tela só: `/app/consultas`
 * (`consulta-fontes.js`), que desde a F2 de 2026-08-17 também contrata o monitoramento na etapa 3.
 * A vitrine paralela `/app/monitoramento/contratar` foi o motivo de este módulo existir — e o
 * motivo de ela ter morrido.
 *
 * O markup já era um só — o partial `autenticado/consulta/partials/_catalogo-fontes.blade.php`,
 * com os ids que este arquivo dirige (`#fontes-grid`, `label.fonte-opt`, `#consulta-filtro-*`,
 * `.cat-chip`, `#catalogo-paginacao*`, `#toggle-todas`). O COMPORTAMENTO era dois, e foi por aí
 * que quebrou: em 2026-08-16 a régua de paginação do monitoramento nunca aparecia (`display = ''`
 * não vence a classe `hidden` do Tailwind), o catálogo ficava preso na página 1 e das 85 consultas
 * o usuário alcançava 12. O `consulta-fontes.js` já acertava. Duas cópias do mesmo comportamento
 * significam que cada correção precisa ser descoberta duas vezes.
 *
 * A implementação canônica é a da consulta avulsa — era a superset: busca multi-termo, contagem
 * por categoria e esfera nos chips, além do cleanup do listener de viewport. A cópia do
 * monitoramento não tinha esses comportamentos.
 *
 * O que NÃO mora aqui: seleção, preço, kits/presets e etapas. Cada tela faz uma coisa diferente
 * com a seleção (a consulta cobra na hora, o monitoramento assina), e é por isso que são duas.
 * Este módulo só governa QUAIS cards estão à vista.
 *
 * Mora no layout autenticado, não na view: em navegação SPA o `executarScripts` anexa
 * `<script src>` como tag async, então a ordem entre dois scripts de view não é determinística —
 * dependência compartilhada tem que estar carregada antes de qualquer um deles. Mesmo motivo de
 * `progresso-card.js` e `status-carregando.js`.
 */
(function () {
    'use strict';

    // Navy da ação da plataforma. Hex inline porque Tailwind v4 compila cor em `oklch()` e some
    // em browser antigo — regra dura do design system.
    var COR_ACAO = 'var(--ui-action)';
    var COR_CHIP_ATIVO_FUNDO = 'var(--ui-tint-action-bg)';
    var COR_CHIP_ATIVO_TEXTO = 'var(--ui-tint-action-text)';
    var COR_CHIP_ATIVO_BORDA = 'var(--ui-tint-action-border)';

    // No celular cada card ocupa a linha inteira: manter o número do desktop transformava uma
    // página em mais de dois metros de rolagem e espremia os controles de toque.
    var PAGINA_DESKTOP = 20;
    var PAGINA_MOBILE = 10;

    // `max-width: 640px` nas duas telas. Já esteve como `min-width: 640px` negado de um lado só,
    // e aí 640px exatos era desktop numa tela e celular na outra.
    var CONSULTA_MOBILE = '(max-width: 640px)';

    // `data-busca` do card é gerado com `Str::ascii` no Blade (já vem sem acento). O que o usuário
    // digita tem que passar pela MESMA dobra, senão procurar "sanções" não acha "sancoes".
    // Escape `\u0300-\u036f` e não os combining marks literais: colados no arquivo eles ficam
    // invisíveis no editor e qualquer normalização de encoding os come.
    function normalizar(valor) {
        return String(valor || '').toLowerCase().normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '').trim();
    }

    /**
     * Liga o catálogo presente no DOM e devolve o controle dele.
     *
     * @param {Object} opcoes
     * @param {Element}  [opcoes.container]        raiz da busca no DOM (padrão: document)
     * @param {Function} [opcoes.aoAplicarFiltro]  roda ao fim de cada passada do filtro
     * @param {Function} [opcoes.aoAlternarTodas]  roda depois do "selecionar todas" mexer nos checks
     * @param {String}   [opcoes.chaveCleanup]     nome do cleanup em `window._cleanupFunctions`
     */
    function montar(opcoes) {
        opcoes = opcoes || {};

        var container = opcoes.container || document;
        var aoAplicarFiltro = typeof opcoes.aoAplicarFiltro === 'function' ? opcoes.aoAplicarFiltro : function () {};
        var aoAlternarTodas = typeof opcoes.aoAlternarTodas === 'function' ? opcoes.aoAlternarTodas : function () {};
        var chaveCleanup = opcoes.chaveCleanup || 'catalogoFontesPaginacao';

        var busca = document.getElementById('consulta-filtro-busca');
        var grupo = document.getElementById('consulta-filtro-grupo');
        // Esfera do órgão emissor (federal/estadual/municipal/cartório/internacional). Igual à
        // categoria, é um `<input type="hidden">` cujo valor os chips escrevem — vira botão porque
        // um `<select>` esconde quantas fontes cada esfera tem, que é justamente o que o usuário
        // quer ver antes de escolher.
        var esferaOrgao = document.getElementById('consulta-filtro-esfera');
        var contagem = document.getElementById('consulta-filtro-contagem');
        var limpar = document.getElementById('consulta-filtro-limpar');
        var vazio = document.getElementById('consultas-filtro-vazio');

        var media = window.matchMedia(CONSULTA_MOBILE);
        // O fluxo por alvo tem duas ou três colunas: 18 fecha as linhas nos dois layouts.
        var tamanhoDesktop = container.dataset && container.dataset.fluxoAlvos === '1' ? 18 : PAGINA_DESKTOP;
        var tamanhoPagina = media.matches ? PAGINA_MOBILE : tamanhoDesktop;
        var paginaAtual = 1;

        // Modo da etapa 1: 'catalogo' (à la carte) ou 'kits'. Estado só de sessão — a etapa abre
        // sempre no catálogo, que é o produto; o kit é a alternativa de quem já sabe o que quer.
        var modoSelecao = 'catalogo';

        // Eixos de filtro (esfera + categoria) recolhidos: a etapa abre no CATÁLOGO, não nos
        // controles dele. Só de sessão — quem abriu os filtros para escolher uma categoria não
        // quer reabrir a cada volta, mas quem recarrega a tela quer ver as consultas de novo.
        var filtrosAbertos = false;

        // Abas da etapa 1: pinta a ativa e mostra o painel correspondente. Sem abas na tela
        // (usuário sem kit nem plano salvo) não há o que pintar e o catálogo fica sozinho.
        function pintarModo() {
            container.querySelectorAll('.modo-aba').forEach(function (aba) {
                var ativa = (aba.dataset.modo || 'catalogo') === modoSelecao;
                aba.style.backgroundColor = ativa ? COR_ACAO : '';
                aba.style.color = ativa ? '#ffffff' : 'var(--ui-text-soft)';
                aba.setAttribute('aria-pressed', ativa ? 'true' : 'false');
            });
            container.querySelectorAll('[data-modo-painel]').forEach(function (painel) {
                var visivel = painel.dataset.modoPainel === modoSelecao
                    || (painel.dataset.modoPainel === 'conjuntos' && modoSelecao !== 'catalogo');
                painel.style.display = visivel ? '' : 'none';
            });
        }

        // Quantos EIXOS estão ligados (esfera e categoria) — a busca não conta: ela tem campo
        // próprio à vista, e somá-la faria o badge acusar filtro que o usuário está enxergando.
        function eixosAtivos() {
            return (grupo && grupo.value ? 1 : 0) + (esferaOrgao && esferaOrgao.value ? 1 : 0);
        }

        function pintarBotaoFiltros() {
            var painel = document.getElementById('catalogo-eixos');
            var botao = document.getElementById('catalogo-filtros-toggle');
            if (!painel || !botao) return;
            painel.style.display = filtrosAbertos ? '' : 'none';
            botao.setAttribute('aria-expanded', filtrosAbertos ? 'true' : 'false');
            var seta = document.getElementById('catalogo-filtros-seta');
            if (seta) seta.style.transform = filtrosAbertos ? 'rotate(180deg)' : '';
            var badge = document.getElementById('catalogo-filtros-contagem');
            if (badge) {
                var n = eixosAtivos();
                badge.textContent = n ? String(n) : '';
                badge.classList.toggle('hidden', n === 0);
            }
        }

        function labels() {
            return Array.prototype.slice.call(container.querySelectorAll('#fontes-grid .fonte-opt'));
        }

        function filtrosAtivos() {
            return !!(
                normalizar(busca && busca.value)
                || (grupo && grupo.value)
                || (esferaOrgao && esferaOrgao.value)
            );
        }

        // Chips de categoria: o ativo é o valor do hidden `#consulta-filtro-grupo` (que é o que o
        // resto do filtro lê).
        function pintarChips(porCategoria, total) {
            var escolhido = grupo ? grupo.value : '';
            container.querySelectorAll('#catalogo-categorias .cat-chip').forEach(function (chip) {
                var ativo = (chip.dataset.grupo || '') === escolhido;
                chip.setAttribute('aria-pressed', String(ativo));
                chip.style.backgroundColor = ativo ? COR_CHIP_ATIVO_FUNDO : 'var(--ui-surface)';
                chip.style.color = ativo ? COR_CHIP_ATIVO_TEXTO : 'var(--ui-text-soft)';
                chip.style.borderColor = ativo ? COR_CHIP_ATIVO_BORDA : 'var(--ui-border)';
                var n = chip.querySelector('.cat-chip-contagem');
                if (n && porCategoria) {
                    n.textContent = String(chip.dataset.grupo ? (porCategoria[chip.dataset.grupo] || 0) : total);
                }
                // Categoria sem nada sob os filtros atuais continua clicável, mas apagada: sumir
                // com o chip faria a faixa dançar a cada tecla da busca.
                var semNada = !ativo && n && n.textContent === '0';
                chip.style.opacity = semNada ? '0.45' : '1';
            });
        }

        /**
         * Chips de esfera. Mesmo contrato dos de categoria: o ativo é o valor do hidden
         * `#consulta-filtro-esfera`, e a contagem ignora a PRÓPRIA esfera escolhida — senão todo
         * chip não-selecionado mostraria 0 e o usuário perderia a pista de onde ainda há resultado.
         */
        function pintarChipsEsfera(porEsfera, total) {
            var escolhida = esferaOrgao ? esferaOrgao.value : '';
            container.querySelectorAll('#catalogo-esferas .esfera-chip').forEach(function (chip) {
                var ativo = (chip.dataset.esfera || '') === escolhida;
                chip.style.backgroundColor = ativo ? COR_CHIP_ATIVO_FUNDO : 'var(--ui-surface)';
                chip.style.color = ativo ? COR_CHIP_ATIVO_TEXTO : 'var(--ui-text-soft)';
                chip.style.borderColor = ativo ? COR_CHIP_ATIVO_BORDA : 'var(--ui-border)';
                var n = chip.querySelector('.esfera-chip-contagem');
                if (n && porEsfera) {
                    n.textContent = String(chip.dataset.esfera ? (porEsfera[chip.dataset.esfera] || 0) : total);
                }
                var semNada = !ativo && n && n.textContent === '0';
                chip.style.opacity = semNada ? '0.45' : '1';
            });
        }

        /**
         * Distância de edição com CORTE: para de contar assim que passa do teto. Uma matriz
         * completa entre "protesto" e cada palavra de 96 cards seria trabalho jogado fora —
         * o que interessa é só "está a no máximo N erros daqui?".
         */
        function distancia(a, b, teto) {
            if (a === b) return 0;
            if (Math.abs(a.length - b.length) > teto) return teto + 1;

            var linha = [];
            for (var j = 0; j <= b.length; j++) linha[j] = j;

            for (var i = 1; i <= a.length; i++) {
                var anterior = linha[0];
                linha[0] = i;
                var melhorDaLinha = linha[0];

                for (var k = 1; k <= b.length; k++) {
                    var troca = anterior + (a.charAt(i - 1) === b.charAt(k - 1) ? 0 : 1);
                    anterior = linha[k];
                    linha[k] = Math.min(linha[k] + 1, linha[k - 1] + 1, troca);
                    if (linha[k] < melhorDaLinha) melhorDaLinha = linha[k];
                }

                // Nenhuma célula da linha inteira cabe no teto: nada abaixo dela vai caber.
                if (melhorDaLinha > teto) return teto + 1;
            }

            return linha[b.length];
        }

        function escapar(termo) {
            return termo.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        /**
         * Casador do termo EXATO: INÍCIO DE PALAVRA, nunca substring solta.
         *
         * O substring cru fazia o termo casar no MEIO das palavras, e o meio da palavra não é o que
         * ninguém procura: "ativa" respondia com 18 cards por causa de "negativa" e
         * "administrativa"; "sp" casava com "SPU", "responsável" e "despesa". Um terço do catálogo
         * como resposta é o mesmo que resposta nenhuma.
         *
         * Prefixo preserva o caso que importa — "trabalh" continua achando "trabalhista", "jucesp"
         * continua achando JUCESP — porque o que a pessoa digita é sempre o COMEÇO do nome, não um
         * pedaço do miolo.
         *
         * Sigla de até 2 letras exige a palavra INTEIRA: "sp" sozinho tem que ser a UF, não o
         * começo de "SPU", "sped" e "despesa".
         *
         * EXCEÇÃO, e é ela que faz a busca acompanhar quem digita: a ÚLTIMA palavra de uma busca
         * de vários termos está SENDO ESCRITA. Em "cnd f" o "f" não é sigla nenhuma — é o começo
         * de "federal", e exigir palavra inteira ali fazia a CND Federal sumir da tela justamente
         * na tecla seguinte a "cnd", que já tinha acertado. O primeiro termo já estreitou o
         * catálogo; o prefixo curto só termina de mirar dentro do que sobrou.
         *
         * @param {Boolean} [prefixoCurto] trata termo de 1–2 letras como começo de palavra
         */
        function casadorExato(termo, prefixoCurto) {
            if (termo.length > 2 || prefixoCurto) {
                var rePrefixo = new RegExp('(^|[^a-z0-9])' + escapar(termo));

                return function (texto) { return rePrefixo.test(texto); };
            }

            var re = new RegExp('(^|[^a-z0-9])' + escapar(termo) + '([^a-z0-9]|$)');

            return function (texto) { return re.test(texto); };
        }

        /** Erros tolerados: proporcional ao tamanho, e NENHUM em palavra curta. */
        function tetoDeErro(termo) {
            if (termo.length < 4) return 0;

            return termo.length <= 6 ? 1 : 2;
        }

        /**
         * O termo casa APROXIMADO com alguma palavra do card — "jucep" achando JUCESP, "florestral"
         * achando florestal, "cetesp" achando CETESB.
         *
         * 🔴 Só roda quando a busca exata não achou NADA (ver `aplicar`). Aproximar sempre encheria
         * o resultado de vizinhos de quem digitou certo: com 3 letras de diferença toleradas,
         * "civel" traz "cinvel", "nivel" e o que mais houver — e o card que a pessoa procurava
         * desceria no meio deles. Erro de digitação é exceção; tratá-lo como regra piora o caso
         * comum para melhorar o raro.
         */
        function casaAproximado(texto, termo) {
            var teto = tetoDeErro(termo);
            if (teto === 0) return false;

            var palavras = texto.split(/[^a-z0-9]+/);
            for (var i = 0; i < palavras.length; i++) {
                var palavra = palavras[i];
                if (palavra.length < 3) continue;
                // Prefixo já basta: quem digita "trabalhis" quer "trabalhista", sem erro nenhum.
                if (palavra.indexOf(termo) === 0) return true;
                if (distancia(palavra, termo, teto) <= teto) return true;
            }

            return false;
        }

        /**
         * Filtro local: não altera checkbox nem autoridade do backend. Decide QUEM passa
         * (`data-filtrado`); quem está NA TELA é a paginação. Separar os dois é o que mantém
         * "selecionar todas" valendo para o filtro inteiro, e não só para os 12 da página.
         */
        function aplicar() {
            if (!contagem) return;

            var termos = normalizar(busca && busca.value).split(/\s+/).filter(Boolean);
            // Compilado uma vez por busca, não uma vez por card: são ~240 cards por tecla digitada.
            // Dois jogos: o do degrau 'forte' solta a palavra curta só quando ela é a ÚLTIMA de
            // vários termos (o "f" de "cnd f", que está sendo digitado); os degraus de baixo
            // soltam também a busca de um termo só, para "cn" achar as CNDs quando "cn" exato não
            // achou nada — sem que "sp" sozinho volte a trazer SPU e "despesa" no primeiro passe.
            var ultimo = termos.length - 1;
            var casadores = termos.map(function (termo, i) {
                return casadorExato(termo, i === ultimo && termos.length > 1);
            });
            var casadoresSoltos = termos.map(function (termo, i) {
                return casadorExato(termo, i === ultimo);
            });
            var categoria = grupo ? grupo.value : '';
            var esfera = esferaOrgao ? esferaOrgao.value : '';
            var ativos = filtrosAtivos();
            var total = 0;
            var visiveis = 0;
            var visiveisRestritas = 0;

            // Contagem por categoria para os chips: conta o que passa nos OUTROS filtros, ignorando
            // a categoria escolhida — senão o chip não-selecionado sempre mostraria 0 e o usuário
            // perderia a única pista de onde ainda há resultado.
            var porCategoria = {};
            var totalSemGrupo = 0;
            // Mesma ideia para a esfera: conta quem passa nos OUTROS filtros, ignorando a esfera
            // escolhida. É o número que o chip exibe.
            var porEsfera = {};
            var totalSemEsfera = 0;
            var aproximou = false;
            var ampliou = false;

            /**
             * Uma passada pelo catálogo num dos três MODOS da escada de busca:
             *
             *   'forte'       só o índice de identidade (`data-busca`): nome, chave, órgão, UF,
             *                 sinônimos. É o que responde quase sempre.
             *   'amplo'       soma o índice de menção (`data-busca-extra`): descrição, categoria,
             *                 esfera e cobertura. Só quando 'forte' devolveu zero.
             *   'aproximado'  o mesmo alcance de 'amplo', tolerando erro de digitação.
             *
             * A escada existe porque os dois índices não valem o mesmo. "cadastro" no nome é a
             * fonte; "cadastro" na frase da descrição é acaso — e enquanto os dois moravam no mesmo
             * texto, o acaso entrava junto e enterrava o card certo no meio de mais 12.
             */
            function varrer(modo) {
                total = 0;
                visiveis = 0;
                visiveisRestritas = 0;
                porCategoria = {};
                totalSemGrupo = 0;
                porEsfera = {};
                totalSemEsfera = 0;

                labels().forEach(function (label) {
                    // `.hidden` no label é incompatibilidade com os alvos já escolhidos (a consulta
                    // avulsa marca assim quando a fonte não atende o tipo de pessoa do alvo). Onde não
                    // há alvo na etapa 1 — o monitoramento — isso nunca acontece.
                    var compativel = !label.classList.contains('hidden');
                    var restrita = label.dataset.estado === 'restrita';
                    if (compativel && !restrita) total++;

                    var texto = normalizar(label.dataset.busca || label.textContent);
                    // O índice de menção só entra a partir do modo 'amplo' — no 'forte' ele nem é
                    // lido, e é isso que faz a descrição parar de concorrer com o nome.
                    var extra = modo === 'forte' ? '' : normalizar(label.dataset.buscaExtra || '');
                    // O prefixo curto vale no índice de IDENTIDADE; contra o de menção o termo
                    // curto continua exigindo palavra inteira. Sem isso "cn" descia para o degrau
                    // amplo e pescava 38 cards por um "cn..." qualquer no meio da descrição.
                    var casa = modo === 'forte' ? casadores : casadoresSoltos;
                    var textoBate = termos.every(function (termo, i) {
                        if (casa[i](texto) || (extra && casadores[i](extra))) return true;

                        return modo === 'aproximado'
                            && (casaAproximado(texto, termo) || (extra && casaAproximado(extra, termo)));
                    });

                    // Fonte sem esfera mapeada (chave nova que ainda não entrou em
                    // `config('advocacia.esferas')`) some de QUALQUER recorte de esfera, em vez de
                    // aparecer no bucket errado: o filtro erra para menos, nunca mentindo a origem.
                    var esferaBate = !esfera || label.dataset.esfera === esfera;

                    var categoriaDoCard = label.dataset.grupo || '';
                    var esferaDoCard = label.dataset.esfera || '';
                    // Os dois eixos se COMBINAM: cada contagem despreza só o próprio filtro, nunca o
                    // do outro eixo — a esfera conta dentro da categoria escolhida, e vice-versa.
                    var bateSemGrupo = textoBate && esferaBate;
                    var bateSemEsfera = textoBate && (!categoria || categoriaDoCard === categoria);
                    var bate = (!categoria || categoriaDoCard === categoria) && bateSemGrupo;

                    label.dataset.filtrado = bate ? '1' : '0';
                    if (restrita) {
                        if (bate && compativel) visiveisRestritas++;
                        return;
                    }
                    if (bateSemGrupo && compativel) {
                        porCategoria[categoriaDoCard] = (porCategoria[categoriaDoCard] || 0) + 1;
                        totalSemGrupo++;
                    }
                    if (bateSemEsfera && compativel) {
                        porEsfera[esferaDoCard] = (porEsfera[esferaDoCard] || 0) + 1;
                        totalSemEsfera++;
                    }
                    if (bate && compativel) visiveis++;
                });
            }

            varrer('forte');

            // Zero pelo nome é a única licença para alargar. Cada degrau só existe porque o
            // anterior devolveu NADA — alargar sempre é o que fazia "cadastro" responder com 21
            // fontes, 12 delas por uma palavra solta na descrição ou no rótulo da categoria.
            if (visiveis + visiveisRestritas === 0 && termos.length) {
                varrer('amplo');
                ampliou = visiveis > 0;
            }

            // Último degrau: ou a pessoa errou uma letra, ou realmente não temos. O rótulo abaixo
            // diz em qual degrau a tela parou, para ninguém achar que a busca ignorou o que foi
            // digitado.
            if (visiveis + visiveisRestritas === 0 && termos.length) {
                varrer('aproximado');
                aproximou = visiveis > 0;
            }

            var digitado = busca ? busca.value.trim() : '';
            var avisoAprox = document.getElementById('consulta-filtro-aproximado');
            if (avisoAprox) {
                avisoAprox.textContent = aproximou
                    ? 'Nada exato para "' + digitado + '", mostrando o que mais se parece.'
                    : (ampliou ? 'Nenhuma consulta se chama "' + digitado + '", mostrando as que mencionam o termo.' : '');
                avisoAprox.classList.toggle('hidden', !aproximou && !ampliou);
            }

            pintarChips(porCategoria, totalSemGrupo);
            pintarChipsEsfera(porEsfera, totalSemEsfera);

            // Curto porque agora divide a linha com o título da grade ("Todas as consultas ·
            // 120 no catálogo"), não uma linha só sua.
            contagem.textContent = ativos
                ? '· ' + visiveis + ' de ' + total
                : '· ' + total + (container.dataset && container.dataset.fluxoAlvos === '1' && media.matches ? '' : ' no catálogo');
            if (container.dataset.fluxoAlvos === '1') {
                var selecionado = container.querySelector('#catalogo-categorias .cat-chip[aria-pressed="true"]');
                var titulo = categoria && selecionado ? selecionado.childNodes : null;
                var nomeCategoria = titulo ? Array.prototype.filter.call(titulo, function (no) { return no.nodeType === 3; })
                    .map(function (no) { return no.textContent; }).join('').trim() : 'Todas as fontes';
                container.querySelectorAll('.catalogo-titulo-longo,.catalogo-titulo-curto').forEach(function (el) {
                    el.textContent = nomeCategoria;
                });
                contagem.textContent = ' · ' + visiveis + (visiveis === 1 ? ' fonte' : ' fontes');
                var totalRecorte = labels().filter(function (label) {
                    return label.dataset.estado !== 'restrita' && (!categoria || label.dataset.grupo === categoria);
                }).length;
                var compativeisRecorte = labels().filter(function (label) {
                    return label.dataset.estado !== 'restrita' && (!categoria || label.dataset.grupo === categoria) && !label.classList.contains('hidden');
                }).length;
                var ajuda = document.getElementById('catalogo-contagem-ajuda');
                if (ajuda) ajuda.textContent = totalRecorte + ' no catálogo' + (categoria ? ' nesta categoria' : '')
                    + ' · ' + compativeisRecorte + ' compatíveis com os alvos'
                    + (ativos ? ' · ' + visiveis + ' correspondem aos filtros.' : '.');
                container.querySelectorAll('#catalogo-categorias .cat-chip').forEach(function (chip) {
                    chip.title = 'Fontes compatíveis com os alvos e com a busca/esfera atuais.';
                });
            }
            if (limpar) limpar.classList.toggle('hidden', !ativos);
            pintarBotaoFiltros();

            // 🔴 `display` inline COM valor, nunca string vazia: `#consultas-filtro-vazio` nasce com
            // a classe `hidden` do Tailwind e inline vazio não sobrescreve classe nenhuma.
            if (vazio) vazio.style.display = visiveis + visiveisRestritas > 0 ? 'none' : 'block';

            paginar();
            aoAplicarFiltro();
        }

        // Cards que sobreviveram ao filtro E são compatíveis com os alvos já escolhidos. É a lista
        // que a paginação fatia — a ordem é a do DOM, que é a ordem do catálogo no config.
        function cardsFiltrados() {
            return labels().filter(function (label) {
                return label.dataset.filtrado !== '0' && !label.classList.contains('hidden');
            });
        }

        /**
         * Checkboxes habilitados de TUDO que passa no filtro — não só do que está na página.
         * Filtrar por "certidão", ver 30 resultados e o "selecionar todas" marcar 12 é promessa
         * quebrada.
         */
        function checkboxesDoFiltro() {
            return cardsFiltrados()
                .map(function (label) { return label.querySelector('input[name="fontes[]"]:not(:disabled)'); })
                .filter(Boolean);
        }

        function paginar() {
            var cards = cardsFiltrados();
            var paginas = Math.max(1, Math.ceil(cards.length / tamanhoPagina));
            if (paginaAtual > paginas) paginaAtual = paginas;
            var inicio = (paginaAtual - 1) * tamanhoPagina;

            labels().forEach(function (label) { label.style.display = 'none'; });
            // `display` inline (e não `.hidden`): `.fonte-opt` é `flex`, que pode vencer o
            // `.hidden` pela ordem do CSS buildado.
            cards.slice(inicio, inicio + tamanhoPagina).forEach(function (label) { label.style.display = ''; });

            renderPaginacao(cards.length, paginas, inicio);
        }

        // Leva a paginação até a página onde aquele checkbox está. Usado por quem precisa APONTAR
        // para uma consulta (o atalho do cadastro grátis, por exemplo).
        function mostrarPaginaDoCard(cb) {
            var label = cb && cb.closest ? cb.closest('label.fonte-opt') : null;
            if (!label) return;
            var indice = cardsFiltrados().indexOf(label);
            if (indice === -1) return;
            var pagina = Math.floor(indice / tamanhoPagina) + 1;
            if (pagina === paginaAtual) return;
            paginaAtual = pagina;
            paginar();
        }

        function renderPaginacao(totalCards, paginas, inicio) {
            var caixa = document.getElementById('catalogo-paginacao');
            var info = document.getElementById('catalogo-paginacao-info');
            var botoes = document.getElementById('catalogo-paginacao-botoes');
            if (!caixa || !botoes) return;

            // 🔴 `flex` explícito: o container tem `flex-wrap`/`items-center` nas classes mas NÃO
            // tem `flex` — quem dá o display é este inline, que também é o que vence a classe
            // `hidden` com que ele nasce. Uma página só não tem navegação a oferecer.
            caixa.style.display = paginas > 1 ? 'flex' : 'none';
            if (paginas <= 1) return;

            if (info) {
                info.textContent = 'Mostrando ' + (inicio + 1) + '–' + Math.min(inicio + tamanhoPagina, totalCards)
                    + ' de ' + totalCards + (totalCards === 1 ? ' consulta' : ' consultas');
            }

            botoes.innerHTML = '';

            // Anatomia do design system (§ Piso de legibilidade): 14px (`text-sm`), ativo no
            // navy da ação, travado em cinza claro. No mobile só a LARGURA muda — o alvo cresce
            // para 88px; a letra não encolhe.
            function criar(rotulo, destino, ativo, travado) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'rounded border px-3 py-1.5 text-sm transition' + (ativo ? ' font-bold' : '');
                if (media.matches) {
                    b.style.minWidth = '88px';
                }
                b.style.backgroundColor = ativo ? COR_ACAO : (travado ? 'var(--ui-canvas)' : 'var(--ui-surface)');
                b.style.color = ativo ? '#ffffff' : (travado ? 'var(--ui-text-faint)' : 'var(--ui-text-soft)');
                b.style.borderColor = ativo ? COR_ACAO : (travado ? 'var(--ui-border-soft)' : 'var(--ui-border)');
                b.style.cursor = travado ? 'not-allowed' : 'pointer';
                b.textContent = rotulo;
                b.disabled = !!travado;
                if (ativo) b.setAttribute('aria-current', 'page');
                if (rotulo === '‹') b.setAttribute('aria-label', 'Página anterior');
                if (rotulo === '›') b.setAttribute('aria-label', 'Próxima página');
                if (!travado) {
                    b.addEventListener('click', function () {
                        paginaAtual = destino;
                        paginar();
                        // Volta ao topo da grade: paginar e continuar no meio da lista antiga faz
                        // parecer que nada mudou. `getBoundingClientRect` e não `offsetTop` — este
                        // é relativo ao offsetParent, então um `position:relative` em qualquer
                        // wrapper do shell jogaria o usuário num ponto arbitrário. A topbar
                        // `sticky` do mobile é medida, não chutada.
                        var grade = document.getElementById('fontes-grid');
                        if (!grade) return;
                        var topbar = document.querySelector('.mobile-auth-topbar');
                        var alturaTopbar = topbar && window.getComputedStyle(topbar).display !== 'none'
                            ? topbar.getBoundingClientRect().height
                            : 0;
                        var topoGrade = grade.getBoundingClientRect().top + window.scrollY;
                        window.scrollTo({ top: Math.max(0, topoGrade - alturaTopbar - 12), behavior: 'smooth' });
                    });
                }
                botoes.appendChild(b);
            }

            function reticencia() {
                var s = document.createElement('span');
                s.className = 'px-1 text-sm text-gray-400';
                s.textContent = '…';
                botoes.appendChild(s);
            }

            // No celular, três alvos grandes e inequívocos. A janela numérica do desktop chega a
            // nove itens com reticências — correta no mouse, ruim no dedo.
            if (media.matches) {
                criar('Anterior', paginaAtual - 1, false, paginaAtual === 1);
                var posicao = document.createElement('span');
                posicao.className = 'min-w-0 flex-1 text-center text-sm font-semibold text-gray-600';
                posicao.textContent = 'Página ' + paginaAtual + ' de ' + paginas;
                // SEM `aria-live` aqui: região viva precisa estar na árvore de acessibilidade ANTES
                // do texto mudar, e este span nasce já com o conteúdo dentro do mesmo tick (o
                // `botoes.innerHTML = ''` acima destrói o anterior) — nada seria anunciado. Quem
                // anuncia é o `#catalogo-paginacao-info`, persistente no blade.
                botoes.appendChild(posicao);
                criar('Próxima', paginaAtual + 1, false, paginaAtual === paginas);

                return;
            }

            criar('‹', paginaAtual - 1, false, paginaAtual === 1);
            // Janela de 5 números em volta da atual + reticências: com ~90 fontes e nenhum filtro,
            // a fila inteira de números encheria a linha.
            var de = Math.max(1, paginaAtual - 2);
            var ate = Math.min(paginas, de + 4);
            de = Math.max(1, ate - 4);
            if (de > 1) criar('1', 1, paginaAtual === 1, false);
            if (de > 2) reticencia();
            for (var n = de; n <= ate; n++) criar(String(n), n, n === paginaAtual, false);
            if (ate < paginas - 1) reticencia();
            if (ate < paginas) criar(String(paginas), paginas, paginaAtual === paginas, false);
            criar('›', paginaAtual + 1, false, paginaAtual === paginas);
        }

        // Mexer no FILTRO volta para a página 1; marcar uma consulta não. Sem essa separação, quem
        // marcasse um card na página 3 seria jogado de volta para a 1 a cada clique — as duas telas
        // reaplicam o filtro em toda mudança de seleção.
        function filtrarDoZero() {
            paginaAtual = 1;
            aplicar();
        }

        function limparFiltros() {
            [busca, grupo, esferaOrgao].forEach(function (campo) { if (campo) campo.value = ''; });
            filtrarDoZero();
            if (busca) busca.focus();
        }

        /**
         * Rotação do aparelho / redimensionamento mantém o primeiro item visível como âncora.
         *
         * 🔴 O cleanup vive em `window._cleanupFunctions`, que é o registro que o SPA varre A CADA
         * navegação (`resources/js/spa.js`). Um cleanup em global próprio só seria chamado pelo
         * PRÓXIMO init da mesma view — quem saísse da tela e não voltasse deixaria o listener
         * preso, e com ele o closure inteiro (o container e todas as refs de DOM). Girar o aparelho
         * numa tela qualquer depois disso dispararia `paginar()` contra um container destacado.
         * A vitrine do monitoramento fazia isso com `window.addEventListener('resize')` e nenhum
         * cleanup — um listener novo por visita.
         */
        if (!window._cleanupFunctions) window._cleanupFunctions = {};
        if (window._cleanupFunctions[chaveCleanup]) window._cleanupFunctions[chaveCleanup]();

        var aoMudarViewport = function (evento) {
            var primeiroIndice = (paginaAtual - 1) * tamanhoPagina;
            tamanhoPagina = evento.matches ? PAGINA_MOBILE : tamanhoDesktop;
            paginaAtual = Math.floor(primeiroIndice / tamanhoPagina) + 1;
            paginar();
        };

        if (typeof media.addEventListener === 'function') {
            media.addEventListener('change', aoMudarViewport);
            window._cleanupFunctions[chaveCleanup] = function () { media.removeEventListener('change', aoMudarViewport); };
        } else {
            media.addListener(aoMudarViewport);
            window._cleanupFunctions[chaveCleanup] = function () { media.removeListener(aoMudarViewport); };
        }

        /**
         * Liga os controles do próprio catálogo (busca, chips, limpar, faixa de atalhos e
         * "selecionar todas"). Kits e presets NÃO entram: cada tela faz uma coisa diferente com a
         * seleção que eles aplicam.
         *
         * @param {Object} [ligacao]
         * @param {Function} [ligacao.debounce] envolvedor do listener da busca (150ms na consulta)
         */
        function ligarControles(ligacao) {
            ligacao = ligacao || {};
            var envolver = typeof ligacao.debounce === 'function' ? ligacao.debounce : function (fn) { return fn; };

            if (busca) busca.addEventListener('input', envolver(filtrarDoZero, 150));

            if (limpar) limpar.addEventListener('click', limparFiltros);
            container.querySelectorAll('.consulta-filtro-limpar-inline').forEach(function (btn) {
                btn.addEventListener('click', limparFiltros);
            });

            // Chips escrevem no hidden que o filtro lê. Clicar no chip já ativo volta para "Todas"
            // — o caminho de saída do filtro sem procurar o botão.
            container.querySelectorAll('#catalogo-categorias .cat-chip').forEach(function (chip) {
                chip.addEventListener('click', function () {
                    if (!grupo) return;
                    var valor = chip.dataset.grupo || '';
                    grupo.value = grupo.value === valor ? '' : valor;
                    if (container.dataset.fluxoAlvos === '1') { modoSelecao = 'catalogo'; pintarModo(); }
                    filtrarDoZero();
                });
            });

            container.querySelectorAll('#catalogo-esferas .esfera-chip').forEach(function (chip) {
                chip.addEventListener('click', function () {
                    if (!esferaOrgao) return;
                    var valor = chip.dataset.esfera || '';
                    esferaOrgao.value = esferaOrgao.value === valor ? '' : valor;
                    filtrarDoZero();
                });
            });

            var filtrosToggle = document.getElementById('catalogo-filtros-toggle');
            if (filtrosToggle) filtrosToggle.addEventListener('click', function () {
                filtrosAbertos = !filtrosAbertos;
                pintarBotaoFiltros();
            });
            pintarBotaoFiltros();

            // Abas da etapa 1. `display` inline (nunca a classe `hidden`): os painéis usam
            // utilitários de display do Tailwind v4 na mesma camada, e quem ganha depende da ordem
            // do CSS buildado — é a mesma razão pela qual os cards do catálogo já usam inline.
            container.querySelectorAll('.modo-aba').forEach(function (aba) {
                aba.addEventListener('click', function () {
                    modoSelecao = aba.dataset.modo || 'catalogo';
                    pintarModo();
                });
            });
            pintarModo();

            // "Selecionar todas": marca tudo que passa no filtro atual (inclusive em outra página);
            // se já estiver tudo marcado, limpa.
            var todas = document.getElementById('toggle-todas');
            if (todas) todas.addEventListener('click', function () {
                var alvos = checkboxesDoFiltro();
                var faltam = alvos.some(function (cb) { return !cb.checked; });
                alvos.forEach(function (cb) { cb.checked = faltam; });
                aoAlternarTodas(faltam);
            });
        }

        return {
            aplicar: aplicar,
            mostrarModo: function (modo) { modoSelecao = modo || 'catalogo'; pintarModo(); },
            filtrarDoZero: filtrarDoZero,
            limpar: limparFiltros,
            paginar: paginar,
            cardsFiltrados: cardsFiltrados,
            checkboxesDoFiltro: checkboxesDoFiltro,
            mostrarPaginaDoCard: mostrarPaginaDoCard,
            ligarControles: ligarControles,
            filtrosAtivos: filtrosAtivos,
            normalizar: normalizar
        };
    }

    window.CatalogoFontes = { montar: montar, normalizar: normalizar };
})();
