import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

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

// Fixtures sem sessão. O Pest valida permissões, cotas reais, rotas e CSRF.
export function componentes(html) {
    const view = (name) => readFileSync("resources/views/components/estudio/" + name + ".blade.php", "utf8");
    const sidebar = view("sidebar")
        .replace(/@if .*|@endif|@csrf/g, "")
        .replace(/{{ .*NomePlano.* }}/, "Comercial")
        .replace(/<x-franquia-consumo .*\/>/, `
            <svg class="studioMeter" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M8 15v-3m4 3V8m4 7v-5"/></svg>
            <span class="studioAvailable">Livres</span>
            <span class="studioQuota" data-franquia="consultas">
                <span>Consultas <span class="studioPeriod">hoje</span></span>
                <span class="studioAmount"><b>105</b><span class="studioOf"> de </span>175</span>
            </span>
            <span class="studioQuota" data-franquia="cartorio">
                <span>Cartório sem taxa <span class="studioPeriod">hoje</span></span>
                <span class="studioAmount"><b>3</b><span class="studioOf"> de </span>8</span>
            </span>
            <span class="studioQuota" data-franquia="especiais">
                <span>Especiais <span class="studioPeriod">no mês</span></span>
                <span class="studioAmount"><b>120</b><span class="studioOf"> de </span>150</span>
            </span>`);
    return html.replace("<x-estudio.sidebar />", sidebar)
        .replace("<x-estudio.header />", view("header").replace(/{{ .*? }}/g, ""));
}

// Simula a resposta paginada da API, incluindo as contagens antes do filtro.
export function paginaCasos(casos, parametros) {
    const normalizar = s => String(s ?? "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
    const busca = normalizar(parametros.get("q"));
    const chave = busca.replace(/[.()/\s-]/g, "");
    const encontrados = casos.filter(c => !busca || (busca.startsWith("#")
        ? String(c.id) === busca.slice(1)
        : [c.nome, c.nome_ficha, c.alvo_nome].some(v => normalizar(v).includes(busca)) ||
            chave && [c.alvo_documento, c.placa, c.telefone].some(v => normalizar(v).includes(chave))));
    const contagens = { todos: encontrados.length, novidade: 0, consultando: 0, parado: 0, concluido: 0 };
    for (const c of encontrados) if (Object.hasOwn(contagens, c.situacao)) contagens[c.situacao]++;
    const filtro = parametros.get("situacao") || "todos";
    const lista = encontrados.filter(c => filtro === "todos" || c.situacao === filtro);
    if (parametros.get("ordem") === "recentes") lista.sort((a, b) =>
        Date.parse(b.ultima_atividade || b.updated_at) - Date.parse(a.ultima_atividade || a.updated_at));
    const inicio = (Number(parametros.get("page") || 1) - 1) * 20;
    return {
        casos: lista.slice(inicio, inicio + 20), paginas: Math.ceil(lista.length / 20) || 1,
        total: lista.length, contagens,
    };
}

// As três telas curtas não têm etapas. Em todas, o pé fica fora da área rolável.
export async function conferirGaveta(page, titulo, acao, tamanho = "menor") {
    const painel = page.locator("dialog.gaveta[open]");
    await painel.locator("h2").first().waitFor();
    assert.equal(await page.locator("dialog[open]").count(), 1);
    assert.equal(await painel.getAttribute("data-tamanho"), tamanho);
    assert.equal(await painel.locator(".gt h2").innerText(), titulo);
    assert.equal(await painel.getAttribute("aria-labelledby"), await painel.locator(".gt h2").getAttribute("id"));
    assert.equal(await painel.locator(".etapas").isVisible(), tamanho === "largo");
    if (acao) assert.equal(await painel.locator(".pe").innerText(), acao);
    const medidas = await painel.evaluate(async el => {
        await Promise.allSettled(el.getAnimations().map(a => a.finished));
        const corpo = el.querySelector(".corpo"), pe = el.querySelector(".pe");
        const rect = el.getBoundingClientRect();
        return {
            largura: Math.round(rect.width), fim: Math.round(rect.bottom),
            excesso: corpo.scrollWidth - corpo.clientWidth,
            fixo: pe.hidden || Math.abs(pe.getBoundingClientRect().bottom - rect.bottom) <= 2,
        };
    });
    const { width, height } = page.viewportSize();
    assert.ok(medidas.excesso <= 1 && medidas.fixo, JSON.stringify({ titulo, width, medidas }));
    if (width <= 760) {
        assert.equal(medidas.fim, height);
        assert.equal(medidas.largura, width);
        assert.ok(await painel.locator(".alca").isVisible());
    } else if (await painel.getAttribute("data-modo") === "flutuante") {
        assert.equal(medidas.largura, tamanho === "menor" ? 420 : 560);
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
