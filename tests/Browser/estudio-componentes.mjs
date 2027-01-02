import { readFileSync, readdirSync } from "node:fs";
import { pathToFileURL } from "node:url";
import assert from "node:assert/strict";
import { saidaPhp } from "../Frontend/support/saida-php.mjs";

// Resolva a cor no próprio componente, inclusive na árvore isolada de Consultas.
export async function conferirCor(elemento, referencia, propriedade = "color") {
    const [atual, esperada] = await elemento.evaluate(async (el, [cor, campo]) => {
        // Botões podem estar no meio da transição de tema ou de foco.
        for (let atual = el; atual; atual = atual.parentElement) {
            await Promise.allSettled(atual.getAnimations()
                .filter(a => a.transitionProperty?.includes("color"))
                .map(a => a.finished));
        }
        const amostra = document.createElement("span");
        amostra.style.color = cor;
        el.parentElement.append(amostra);
        const valor = getComputedStyle(amostra).color;
        amostra.remove();
        return [getComputedStyle(el)[campo], valor];
    }, [referencia, propriedade]);
    assert.equal(atual, esperada, `${elemento} deve usar ${referencia} em ${propriedade}`);
}

// O destaque é da linha: vale com o ponteiro no link principal e na ação vizinha.
export async function conferirDestaque(linha, principal, vizinho) {
    for (const alvo of [principal, vizinho]) {
        await linha.locator(alvo).hover();
        await conferirCor(linha, "var(--icone-fundo)", "backgroundColor");
        await conferirCor(linha.locator(principal), "transparent", "backgroundColor");
    }
}

// Os mapas chave → família e chave → categoria são os do servidor, lidos uma vez por processo.
// ESTUDIO_FAMILIAS e ESTUDIO_CATEGORIAS aceitam o JSON exportado, para várias suítes dividirem a leitura.
const mapas = {};
function atributo(metodo, exportado) {
    mapas[metodo] ||= exportado ? readFileSync(exportado, "utf8") : saidaPhp(
        ["php", "artisan", "tinker",
            `--execute=echo 'MAPA '.json_encode(\\App\\Support\\Estudio\\FamiliaEstudio::${metodo}()).PHP_EOL;`],
        log => log.match(/^MAPA (.*)$/m)[1]);
    return mapas[metodo].trim().replace(/[&<>"']/g, c => "&#" + c.charCodeAt(0) + ";");
}
const atributoFamilias = () => atributo("mapa", process.env.ESTUDIO_FAMILIAS);
const atributoCategorias = () => atributo("categorias", process.env.ESTUDIO_CATEGORIAS);

// Para as páginas de teste montadas sem o Blade do Estúdio.
export const assetsConsultas = () => `<div id="consultasAssets" data-campos="" data-familias="${atributoFamilias()}" data-categorias="${atributoCategorias()}"></div>`;

// Fixtures sem sessão. O Pest valida permissões, cotas reais, rotas e CSRF.
export function componentes(html, consumo) {
    html = html.replace(/@include\('partials\.modulos-estudio'\)/, () => `<script type="importmap">${JSON.stringify({ imports: Object.fromEntries(
        readdirSync("public/js").filter(f => /^estudio.*\.js$/.test(f)).map(f => ["/js/" + f, "/js/" + f + "?v=1"])) })}</script>`);
    const view = (name) => readFileSync("resources/views/components/estudio/" + name + ".blade.php", "utf8");
    const sidebar = view("sidebar")
        .replace(/@if .*|@endif|@csrf/g, "")
        .replace(/<x-franquia-consumo .*\/>/, consumo ?? `
            <section class="studioPlan" data-saldo="150">
                <a class="studioPlanLink" href="/app/saldo">
                    <svg class="studioRing" viewBox="0 0 44 44"><circle cx="22" cy="22" r="19"/>
                        <circle class="studioRingValue" cx="22" cy="22" r="19" pathLength="100" transform="rotate(-90 22 22)"/>
                        <text x="22" y="22" text-anchor="middle" dominant-baseline="central"></text></svg>
                    <span class="studioPlanName">Plano Comercial</span><svg class="studioPlanArrow"></svg>
                </a>
                <div class="studioSummary">
                    <span class="studioAvailable">Livres no Plano</span>
                    <div class="studioTotal"><b></b> de <span></span></div><div class="studioTrack"><i></i></div>
                    <div class="studioLimit" hidden><span></span></div><div class="studioBalance">Saldo <b>R$ 150,00</b></div>
                </div>
                <button id="studioTypes" aria-expanded="false" aria-controls="studioDetails"><span>Ver por Tipo</span><svg></svg></button>
                <section id="studioDetails" hidden>
                    ${[["consultas", "Consultas Hoje", 105, 175], ["cartorio", "Cartório Hoje", 3, 8],
                        ["especiais", "Especiais no Mês", 120, 150]].map(([eixo, rotulo, livres, limite]) =>
                        `<div class="studioQuota" data-franquia="${eixo}" data-livres="${livres}" data-limite="${limite}" ${eixo === "especiais" ? "" : "data-diaria"}>
                            <span class="studioQuotaLabel">${rotulo}</span>
                            <span class="seloConsumo"><span class="seloPalavra">Na Cota</span><span class="seloDivisor"></span><span class="seloApoio">${limite - livres}/${limite}</span></span>
                        </div>`).join("")}
                    <a href="/app/saldo">Ver Plano e Saldo</a>
                </section>
            </section>`);
    const relogio = {
        agora: Date.parse("2026-12-22T19:47:39-03:00") / 1000,
        diaria: Date.parse("2026-12-23T00:00:00-03:00") / 1000,
        ciclo: Date.parse("2027-01-01T00:00:00-03:00") / 1000,
        trial: false,
    };
    // Os atalhos de motivo e o último motivo usado, como o partial do Blade os entrega.
    const motivos = { min: 10, ultimo: null, usado: "Cobrança extrajudicial do contrato de locação",
        atalhos: [{ rotulo: "Citação", texto: "Localização da parte para citação no processo nº " }] };
    // Alertas: a conta do teste tem Processos e pode criar tarefa.
    html = html.replace(/@if \(.*CarteiraEstudio::permitido\(\)\)\s*data-tribunais="{{.*?}}"\s*@unless.*@endunless\s*@endif/,
        `data-tribunais='{"TJMG":{"logo":"/images/orgaos/tjmg.png","fundo":"#fff"}}' data-tarefa-processo`);
    return html.replace("{{ json_encode(\\App\\Support\\Estudio\\FamiliaEstudio::mapa()) }}", atributoFamilias)
        .replace("{{ json_encode(\\App\\Support\\Estudio\\FamiliaEstudio::categorias()) }}", atributoCategorias)
        .replace("<x-estudio.sidebar />", sidebar)
        .replace("<x-estudio.fichas />", view("fichas"))
        .replace("@include('partials.motivo-atalhos')",
            `<script type="application/json" id="motivo-atalhos-dados">${JSON.stringify(motivos)}</script>`)
        .replace(/data-relogio-cota="{{.*?}}"/, `data-relogio-cota='${JSON.stringify(relogio)}'`)
        .replace("<x-estudio.header />", view("header").replace(/{{ .*? }}/g, ""));
}

// Simula a resposta paginada da API, incluindo as contagens antes do filtro. Como ListaCasosEstudio:
// a busca também acha pelo que foi achado (`achados_busca`), o arquivado só aparece em Arquivados e
// Meus Casos só existe quando os casos trazem Responsável (conta com outro membro; o titular é o 1).
export function paginaCasos(casos, parametros) {
    const normalizar = s => String(s ?? "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
    const busca = normalizar(parametros.get("q"));
    const chave = busca.replace(/[.()/\s-]/g, "");
    const casou = c => !busca || (busca.startsWith("#")
        ? String(c.id) === busca.slice(1)
        : [c.nome, c.nome_ficha, c.alvo_nome].some(v => normalizar(v).includes(busca)) ||
            chave && [c.alvo_documento, c.placa, c.telefone].some(v => normalizar(v).includes(chave)));
    const encontrados = casos.map(c => {
        if (casou(c)) return { ...c, achado_busca: null };
        const achado = busca.length >= 3 && (c.achados_busca || []).find(a => normalizar(a.valor).includes(busca));
        return achado ? { ...c, achado_busca: achado } : null;
    }).filter(Boolean);
    const equipe = casos.some(c => c.responsavel);
    const meu = c => !c.arquivado && c.responsavel?.id === 1;
    const contagens = { todos: 0, novidade: 0, consultando: 0, parado: 0, concluido: 0, arquivados: 0, ...(equipe ? { meus: 0 } : {}) };
    for (const c of encontrados) {
        contagens[c.arquivado ? "arquivados" : "todos"]++;
        if (!c.arquivado && Object.hasOwn(contagens, c.situacao)) contagens[c.situacao]++;
        if (equipe && meu(c)) contagens.meus++;
    }
    const filtro = parametros.get("situacao") || "todos";
    const lista = encontrados.filter(c => filtro === "arquivados" ? c.arquivado : filtro === "meus" ? meu(c) :
        !c.arquivado && (filtro === "todos" || c.situacao === filtro));
    if (parametros.get("ordem") === "recentes") lista.sort((a, b) =>
        Date.parse(b.ultima_atividade || b.updated_at) - Date.parse(a.ultima_atividade || a.updated_at));
    const inicio = (Number(parametros.get("page") || 1) - 1) * 20;
    return {
        casos: lista.slice(inicio, inicio + 20), paginas: Math.ceil(lista.length / 20) || 1,
        total: lista.length, contagens,
    };
}

// As telas curtas não têm etapas. Todas têm o mesmo tamanho, para a gaveta não
// encolher entre um passo e outro, e o pé fica fora da área rolável.
export async function conferirGaveta(page, titulo, acao, tamanho = "menor") {
    const painel = page.locator("dialog.gaveta[open]");
    await painel.locator("h2").first().waitFor();
    assert.equal(await page.locator("dialog[open]").count(), 1);
    assert.equal(await painel.getAttribute("data-tamanho"), tamanho);
    assert.equal(await painel.locator(".gt h2").innerText(), titulo);
    assert.equal(await painel.getAttribute("aria-labelledby"), await painel.locator(".gt h2").getAttribute("id"));
    // A gaveta média só mostra a barra quando a tela traz etapas próprias, como Quem, Justificar e Conferir.
    const etapas = painel.locator(".etapas");
    assert.equal(await etapas.isVisible(), tamanho === "largo" || await etapas.getAttribute("data-proprias") !== null);
    if (acao) assert.equal(await painel.locator(".pe").innerText(), acao);
    const medidas = await painel.evaluate(async el => {
        await Promise.allSettled(el.getAnimations().map(a => a.finished));
        const corpo = el.querySelector(".corpo"), pe = el.querySelector(".pe");
        const rect = el.getBoundingClientRect();
        return {
            largura: Math.round(rect.width), altura: Math.round(rect.height), fim: Math.round(rect.bottom),
            excesso: corpo.scrollWidth - corpo.clientWidth,
            fixo: pe.hidden || Math.abs(pe.getBoundingClientRect().bottom - rect.bottom) <= 2,
        };
    });
    const { width, height } = page.viewportSize();
    assert.ok(medidas.excesso <= 1 && medidas.fixo, JSON.stringify({ titulo, width, medidas }));
    if (width <= 760) {
        assert.equal(medidas.fim, height);
        assert.equal(medidas.largura, width);
        assert.equal(medidas.altura, Math.round(height * .92), JSON.stringify({ titulo, medidas }));
        assert.ok(await painel.locator(".alca").isVisible());
    } else if (await painel.getAttribute("data-modo") === "flutuante") {
        assert.equal(medidas.largura, Math.min(560, width - 24), JSON.stringify({ titulo, medidas }));
        assert.equal(medidas.altura, height - 24, JSON.stringify({ titulo, medidas }));
    }
    return painel;
}

export async function escaparGaveta(page, origem) {
    await page.keyboard.press("Escape");
    await page.locator("dialog[open]").waitFor({ state: "detached" });
    await origem.evaluate(el => {
        if (document.activeElement !== el) throw Error("A gaveta não devolveu o foco a " + el.outerHTML.slice(0, 120));
    });
}

// Com leitura, a lista de assuntos é a entrada. No celular ela e o assunto são telas separadas,
// e no computador o "resumo" é a própria lista, sempre à vista.
export async function irParaFicha(page, chave) {
    // O menu lateral aberto pelo ponteiro cobre a lista de categorias.
    if (page.viewportSize().width > 860) await page.mouse.move(page.viewportSize().width - 8, 8);
    const ficha = page.locator("#pfV4:not(.es-ficha)");
    await ficha.waitFor();
    if (await ficha.getAttribute("data-leitura") === null) return page.locator(`#pfMenu [data-pf-ir="${chave}"]`).click();
    const menu = page.locator("#pfMenu");
    if (!await menu.isVisible() && await ficha.getAttribute("data-vista") !== chave) {
        await page.getByRole("button", { name: "Voltar para Ficha", exact: true }).click();
        await menu.waitFor();
    }
    if (chave === "resumo" || await ficha.getAttribute("data-vista") === chave) return;
    await (chave === "falta" ? page.locator("#pfConta") : menu.locator(`[data-pf-ir="${chave}"]`)).click();
    await page.locator(`#pfV4[data-vista="${chave}"]`).waitFor();
}

// A lista compatível continua disponível em fichas sem leitura.
export async function abrirCategoriaFicha(page, chave, grupo) {
    await page.locator(".pfIdentity:not(.es-identidade)").waitFor({ state: "attached" });
    const voltarDasOfertas = page.locator(".pfOffers").getByRole("button", { name: "Voltar ao Resumo" });
    if (!await page.locator(".pfMenu").isVisible() && await voltarDasOfertas.isVisible()) await voltarDasOfertas.click();
    const secao = page.locator(`.pfSection[data-categoria="${chave}"]`);
    const abrir = secao.locator(".odCatAbre");
    if (await abrir.getAttribute("aria-expanded") !== "true") {
        // O menu lateral aberto pelo ponteiro cobre as categorias.
        if (page.viewportSize().width > 860) await page.mouse.move(page.viewportSize().width - 8, 8);
        if (await abrir.isVisible()) await abrir.click();
        else await irParaFicha(page, chave);
    }
    await secao.locator(".pfTituloCategoria, .odCatCorpo > div > :nth-child(2)").filter({ visible: true }).first().waitFor();
    // As linhas das consultas ficam guardadas: quem as abre é o menu Mais Ações.
    for (const todas of await secao.locator(`details:is([data-pf-grupo="${chave}-todas"], [data-pf-grupo="${chave}-justica"]):not([open])`).all())
        await todas.evaluate(el => { el.open = true; });
    if (grupo) {
        const detalhes = secao.locator(`details[data-pf-grupo="${chave}-${grupo}"]`);
        if (await detalhes.getAttribute("open") === null) await detalhes.locator("summary").click();
    }
    return secao;
}
// O que falta na categoria só se escolhe na gaveta. Abre por Falta Consultar e deixa marcadas só estas fontes.
export async function consultarNaCategoria(page, chave, fontes) {
    await abrirCategoriaFicha(page, chave);
    await page.locator(`.pfSection[data-categoria="${chave}"] [data-fq-falta]`).click();
    await marcarFontes(page, fontes);
}
export async function marcarFontes(page, fontes) {
    const opcoes = page.locator("dialog.gaveta[open] #options .op[data-fonte]");
    await opcoes.first().waitFor();
    for (const [fonte, marcada] of await opcoes.evaluateAll(ops => ops.map(o => [o.dataset.fonte, o.ariaPressed === "true"])))
        if (marcada !== fontes.includes(fonte)) await page.locator(`dialog.gaveta[open] .op[data-fonte="${fonte}"]`).click();
}
export async function abrirFaltasFicha(page) {
    const lista = page.locator("#pfFaltaCelular");
    if (await lista.isVisible()) await lista.click();
    else await irParaFicha(page, "falta");
    await page.locator(".pfFalta").waitFor();
}
// No celular, as ações da ficha com leitura ficam no topo da capa.
async function abrirCapaFicha(page) {
    if (await page.locator("#pfV4[data-leitura]").count() && page.viewportSize().width <= 860) await irParaFicha(page, "resumo");
}
export async function abrirNovaConsultaFicha(page) {
    const busca = page.locator("#pfSummaryConsult");
    if (await busca.isVisible()) return busca.click();
    await abrirCapaFicha(page);
    await page.locator(".odAcoes:has(#pfMenuConsulta) > summary").click();
    await page.locator("#pfMenuConsulta").click();
}
export async function abrirOfertasFicha(page) {
    await abrirCapaFicha(page);
    await page.locator(".odAcoes:has(#pfExtras) summary").click();
    await page.locator("#pfExtras").click();
    await page.locator(".pfOffers").waitFor();
}
// O innerText do body não cobre a shadow root de Consultas nem os separadores do CSS.
export async function separadoresVisiveis(page, tela) {
    const trechos = await page.locator("body, body *").evaluateAll(elementos => {
        const achados = new Set();
        const conferir = texto => {
            for (const linha of (texto || "").split("\n"))
                if (/[·—]|\s•\s/.test(linha)) achados.add(linha.trim());
        };
        conferir(document.title);
        for (const el of elementos) {
            if (!el.checkVisibility({ visibilityProperty: true, opacityProperty: true })) continue;
            if (el === document.body || el.parentNode instanceof ShadowRoot) conferir(el.innerText);
            conferir(el.getAttribute("title"));
            conferir(el.getAttribute("aria-label"));
            for (const pseudo of ["::before", "::after"])
                conferir(getComputedStyle(el, pseudo).content);
        }
        return [...achados].slice(0, 5);
    });
    return trechos.map(t => tela + " | " + t);
}

// Entrar por estas rotas testa o texto renderizado, sem confundir máscaras e
// dados de entrada das fontes com a pontuação que o Estúdio mostra.
async function testarTextos() {
    const { chromium } = await import("./Admin/playwright.mjs");
    const { amostras } = await import("./estudio-amostras.mjs");
    const { path, resource, summary } = await import("./estudio-processos-fixture.mjs");
    const dados = amostras(), pessoa = dados.busca.pessoas[0], lote = dados.lotes.bens;
    const base = "/app/investigacao/estudio", origem = "http://localhost";
    const html = nome => componentes(readFileSync("resources/views/autenticado/" + nome + "/estudio.blade.php", "utf8"))
        .replace(/{{.*?}}/g, "test");
    const raiz = { id: "alvo", rotulo: pessoa.nome, documento: pessoa.documento, tipo_pessoa: "PF", estado: "raiz" };
    const caso = {
        id: 1, nome: pessoa.nome, pessoas: { alvo: pessoa.id }, layout: {}, revisao: 0, historico: [], pistas: [],
        rede: { raiz: raiz.id, nos: [raiz, { id: "tel", rotulo: "Telefone", sub: "(11) 90000-0000", tipo_informacao: "telefone" }],
            arestas: [{ id: "e1", de: raiz.id, para: "tel", rotulo: "Telefone", vinculo: "telefone", fonte: "cadastro_quod" }] },
    };
    const respostas = {
        "/lista": dados.lista, "/sincronizar": dados.sincronizar, "/caso/1": caso,
        "/inicio": { casos: [], voltar: [], mudancas: [], atalhos: {} },
        ["/ficha/" + pessoa.id]: dados.ficha[pessoa.id], ["/catalogo/" + pessoa.id]: dados.catalogoFicha,
        ...Object.fromEntries(dados.lista.pessoas.map(p => ["/alvos/" + p.id + "/identidade", { falta: [], busca: null }])),
        ["/perfil/" + pessoa.id]: caso, "/consultas": { itens: dados.catalogo.PF, minimo: 10 },
        "/consultas/fichas": { pessoas: [{ ...pessoa, historico: [] }], paginas: 1 },
        ["/consultas/lote/" + lote.final.consulta_lote_id]: lote.resultado,
        ["/consultas/lote/" + lote.final.consulta_lote_id + "/pessoa/r:1"]: lote.resultado,
    };
    const navegador = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    try {
        const page = await navegador.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: "reduce" });
        const erros = [], encontrados = [];
        page.on("pageerror", e => erros.push(e.message));
        await page.route("**/*", r => {
            const req = r.request(), url = new URL(req.url()), p = url.pathname;
            if (url.origin !== origem || p === "/favicon.ico") return r.abort();
            if (p === "/images/orgaos/ausente.png") return r.fulfill({ status: 404 });
            if (/^\/(js|css|images|binary_files)\//.test(p)) return r.fulfill({ path: "public" + p });
            if (p === base) return r.fulfill({ contentType: "text/html", body: html("investigacao") });
            if (p === path) return r.fulfill({ contentType: "text/html", body: html("processos").replace(/{!!.*?!!}/, JSON.stringify(summary)) });
            if (p === lote.pagina + "/status") return r.fulfill({ json: lote.final });
            // A gaveta pode mostrar o preço da matrícula junto aos imóveis encontrados.
            if (p === "/app/consulta/nova/fontes/preco-cartorio" && url.searchParams.get("fonte") === "registradores_matricula") {
                const uf = url.searchParams.get("uf"), cartorio = url.searchParams.get("cartorio");
                if ((uf === "SP" && cartorio === "2") || (uf === "PR" && cartorio === "1"))
                    return r.fulfill({ json: dados.onr[uf].preco });
            }
            const json = p.startsWith(path + "/") ? resource(url, req)
                : url.searchParams.get("modo") === "atalhos" ? dados.atalhos
                : respostas[p.slice(base.length)];
            if (json) return r.fulfill({ json });
            erros.push(p);
            return r.abort();
        });
        const conferir = async (nome, seletor) => {
            await page.locator(seletor).first().waitFor();
            encontrados.push(...await separadoresVisiveis(page, nome));
            console.log(nome, "conferido");
        };
        for (const [nome, rota, seletor] of [
            ["Início", base + "#inicio", ".goals"],
            ["Pessoas", base + "#pessoas", "#results [data-row]"],
            ["Ficha", base + "#perfil/" + pessoa.id, ".pfIdentity"],
            ["Quadro", base + "#caso/1", "#world [data-person]"],
            ["Processos", path + "#processos", ".casePages .headlineBtn"],
            ["OAB e Alertas", path + "#alertas", ".sourceTable tbody tr"],
            ["Consultas", base + "#consultas", "#list .service"],
        ]) {
            await page.goto(origem + rota);
            await conferir(nome, seletor);
        }
        const empresa = dados.lista.pessoas.find(p => p.documento.length === 14);
        for (const alvo of [pessoa, empresa]) {
            const ficha = structuredClone(dados.ficha[alvo.id]);
            respostas["/ficha/" + alvo.id] = ficha;
            // A consulta termina na peça do Resultado, com a pessoa do pedido.
            respostas["/consultas/lote/" + lote.final.consulta_lote_id + "/resultado"] = {
                lote: { id: lote.final.consulta_lote_id, final: true, manchete: "Resultado da Consulta" },
                pessoas: [{ chave: "r:1", pessoa_id: alvo.id, nome: alvo.nome, documento: alvo.documento, pj: alvo.documento.length === 14, achados: [],
                    assuntos: [{ fontes: lote.final.rede.alvos[0].fontes.map(f => ({ chave: f.chave, nome: f.nome, estado: f.veredito, familia: f.familia })) }] }],
            };
            Object.assign(lote.final.rede.alvos[0], { documento: alvo.documento, nome: alvo.nome });
            await page.evaluate(info => sessionStorage.setItem("estudio:lote:test:" + info.id,
                JSON.stringify({ ...info, inicio: Date.now() - 2500 })), {
                id: lote.final.consulta_lote_id, pessoaId: alvo.id, familia: "bens", fixa: true,
                titulo: "Bens", simbolo: "home", fontes: lote.final.rede.alvos[0].fontes.map(f => f.nome),
            });
            await page.goto(origem + base + "?resultado=" + alvo.id + "#inicio");
            await page.locator(".pilulas .pil").click();
            await conferir("Gaveta de resultado", "dialog.gaveta[open] .odCatAbre");
            await page.locator('dialog.gaveta[open] .odCatAbre[aria-expanded="false"]').first().click();
            await conferir("Categoria aberta", 'dialog.gaveta[open] .odCatAbre[aria-expanded="true"]');
        }
        assert.deepEqual(erros, []);
        assert.deepEqual(encontrados, [], "Separadores visíveis no Estúdio");
    } finally {
        await navegador.close();
    }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) await testarTextos();

// Capital Case nas telas: títulos, rótulos, selos e botões. Frase com ponto final fica de fora.
// Devolve os textos visíveis que a regra do Estúdio (tituloEstudio) escreveria de outro jeito.
export async function conferirCaixa(raiz, seletor = "h3, h4, dt, button, [data-total], .estadoCertidao, .chip, .cabResultado .apoio") {
    return raiz.evaluate((el, alvo) => [...el.querySelectorAll(alvo)]
        // Razão social do credor fica como o bureau registrou.
        .filter(n => n.getClientRects().length && !n.matches(".creditoAbrirCredor"))
        .map(n => n.innerText.replace(/\s+/g, " ").trim())
        .filter(t => t && !t.endsWith(".") && globalThis.tituloEstudio(t) !== t), seletor);
}

// Escolher, Continuar e o motivo em Justificar. Quem já está em Justificar só troca o motivo.
/** Marcar e desmarcar não muda a altura de nenhuma linha, nem com o aviso de saldo ou cota no rodapé. */
export async function conferirTamanhoFixo(gaveta) {
    const linhas = gaveta.locator("#options .op:visible");
    const medir = () => linhas.evaluateAll(els => els.map(el => el.querySelector("b").textContent + " " + el.offsetWidth + "x" + el.offsetHeight));
    const antes = await medir();
    const fontes = gaveta.locator("#options button.op:enabled:visible");
    for (let i = 0; i < await fontes.count(); i++) for (let vez = 0; vez < 2; vez++) {
        await fontes.nth(i).click();
        await gaveta.page().waitForTimeout(250);
        assert.deepEqual(await medir(), antes, "marcar muda o tamanho das linhas");
    }
}

export async function justificar(gaveta, motivo = "Cobrança de Dívida") {
    if (!await gaveta.locator("#justificar").isVisible()) {
        const continuar = gaveta.locator("#sendOrder:enabled", { hasText: "Continuar" });
        await continuar.click();
    }
    assert.equal(await gaveta.locator('[aria-current="step"]').innerText(), "Justificar");
    await gaveta.locator(`.motivosConsulta [data-motivo="${motivo}"]`).click();
}

// A gaveta Adicionar Alvo, com uma ficha que a conta já tem: digitar, conferir o título e usar.
export async function usarAlvo(page, valor, botao) {
    const gaveta = page.locator("dialog.gaveta[open]:has(#alvoValor)");
    if (valor) await gaveta.locator("#alvoValor").fill(valor);
    await gaveta.getByRole("heading", { name: "Adicionar Alvo", exact: true }).waitFor();
    await gaveta.getByRole("button", { name: botao, exact: true }).click();
}

// A consulta termina na tela por pessoa. A tela da família abre pelo toque na fonte, aqui pelo endereço dela.
export async function abrirFamilia(p, g, id, fonte) {
    await g.locator(".rpPessoa").waitFor();
    await p.evaluate(hash => location.replace(hash), `#consulta/${id}/${fonte}`);
    await g.locator(".resultadoFamilia").waitFor();
}
