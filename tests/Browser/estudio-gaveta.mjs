import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="100"');
const chave = "consulta-alvos:test:test:pedido-especifico";
const pessoa = { id: 33, nome: "Pessoa Sintética", documento: "52998224725", historico: [] };
const cota = { eixo: "consultas", limite: 20, usado: 17, restante: 3, peso: 1, por_bloco: true, tamanho_bloco: 3 };
const fontes = [
    { chave: "titular_telefone", nome: "Telefone" },
    { chave: "confirmacao_veicular", nome: "Placa" },
    { chave: "busca_cpf_por_nome", nome: "CPF pelo Nome" },
    { chave: "tjsp_esaj_primeiro_grau", nome: "Processos do 1º Grau", cota },
    { chave: "tribunal", nome: "Processos do 2º Grau", pf: ["birthdate", "genero"], cota },
].map(x => ({ grupo: "Pesquisa", marca: { nome: "Origem" }, valor: 3.9, preco: "R$ 3,90", tipos: ["PF"],
    disponivel: true, estado: "disponivel", ...x }));
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const erros = [];
try {
    const p = await browser.newPage({ reducedMotion: "reduce", viewport: { width: 1440, height: 900 } });
    p.setDefaultTimeout(6000);
    p.on("pageerror", e => erros.push(e.message));
    let cotar, executar, status;
    const pedidos = [], cotacoes = [], consultas = [];
    const lote = id => ({ success: true, redirect_url: "/app/consulta/lote/" + id, consulta_lote_id: id });
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = (obj, code = 200) => route.fulfill({ json: obj, status: code });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === base + "/consultas") return json({ itens: fontes, minimo: 10, precoNome: 2.5, referencia: "cliente:4" });
        if (pathname === base + "/consultas/fichas") return json({ pessoas: [pessoa], paginas: 1 });
        if (pathname === base + "/consultas/historico") return json({ itens: [], paginas: 1, indice: fontes });
        if (pathname === base + "/lista") return json({ casos: [], pessoas: [] });
        if (pathname === "/app/consulta/nova/alvo/resolver-lote")
            return json({ encontrados: [{ tipo: "cliente", id: 8, tipo_pessoa: "PF", documento: pessoa.documento }] });
        if (pathname === "/app/consultas/alvos/cotar" || pathname === "/app/consulta/nova/fontes/calcular-custo") {
            cotacoes.push(req.postDataJSON());
            return cotar(json, cotacoes.at(-1));
        }
        if (["/app/consultas/alvos/executar", "/app/consultas/alvos/descobrir-nome", "/app/consulta/nova/fontes/executar"].includes(pathname)) {
            pedidos.push(req.postDataJSON());
            return executar(json, route);
        }
        if (/^\/app\/consulta\/lote\/\d+\/status$/.test(pathname)) {
            consultas.push({ url: pathname, instante: Date.now() });
            return status(json);
        }
        if (/^\/app\/consulta\/lote\/\d+$/.test(pathname)) return route.fulfill({ body: "Lote" });
        erros.push(pathname + searchParams);
        return route.abort();
    });
    const abrir = () => p.goto("http://localhost" + base + "#consultas");
    const painel = p.locator("dialog.gaveta[open]");
    const enviar = p.locator("#sendOrder");
    const atual = () => painel.locator('[aria-current="step"]').innerText();
    const fechar = async () => {
        await p.keyboard.press("Escape");
        await painel.waitFor({ state: "hidden" });
    };
    const visivel = flag => p.evaluate(flag => {
        Object.defineProperty(document, "hidden", { value: !flag, configurable: true });
        document.dispatchEvent(new Event("visibilitychange"));
    }, flag);
    const telefone = async () => {
        await p.click('[data-a="special:2"]');
        await p.fill("#sp", "11987654321");
    };
    const confirmar = async () => {
        await p.waitForSelector("#sendOrder:enabled");
        await enviar.evaluate(b => { b.click(); b.click(); });
    };
    const salvo = key => p.evaluate(key => sessionStorage.getItem(key), key);
    await abrir();
    await p.waitForSelector("#list .svc");

    // Só o molde local é HTML. Uma falha de uma família também pode ocorrer na atualização.
    const molde = await p.evaluate(() => {
        const { definir, montar, Processando } = EstudioTela;
        class Exemplo extends Processando {
            static molde = '<sc-for list="{{fontes}}" as="f"><sc-if value="{{f.ativa}}"><b>{{f.nome}}</b></sc-if></sc-for>';
            valores() {
                if (this.dados.falhar) throw Error();
                return this.dados;
            }
        }
        definir("exemplo", Exemplo);
        const dados = { fontes: [{ ativa: true, nome: "<img src=x onerror=alert(1)>" }, { nome: "Oculta" }] };
        const t = montar("exemplo", dados);
        const antes = t.el.firstChild;
        t.recebe(dados);
        const seguro = t.el.firstChild === antes && !t.el.querySelector("img") && t.el.innerText === dados.fontes[0].nome;
        t.recebe({ ...dados, falhar: true });
        return { seguro, simples: !!t.el.querySelector(".fontes .spin") };
    });
    assert.deepEqual(molde, { seguro: true, simples: true });

    // O modo preso reserva espaço e mantém a área adjacente interativa.
    const preso = await p.evaluate(async () => {
        const container = document.createElement("div");
        const vizinho = document.createElement("button");
        container.append(vizinho);
        document.body.append(container);
        const antes = vizinho.offsetWidth;
        const g = EstudioGaveta.criar();
        g.abrir({ titulo: "Exemplo", modo: "preso", aoLado: container, etapa: null });
        vizinho.focus();
        const ok = !g.el.matches(":modal") && document.activeElement === vizinho &&
            !g.el.querySelector(".etapas").offsetWidth && !g.el.querySelector(".pe").offsetHeight &&
            vizinho.offsetWidth < container.offsetWidth && vizinho.getBoundingClientRect().right <= g.el.getBoundingClientRect().left;
        const fim = new Promise(resolve => container.addEventListener("gaveta:fechada", resolve, { once: true }));
        g.fechar();
        await fim;
        const restaurado = !container.classList.contains("comGaveta") && vizinho.offsetWidth === antes;
        container.remove();
        return ok && restaurado;
    });
    assert.ok(preso);

    // Resposta atrasada não habilita outra cotação. "Outro" segue a regra de tamanho.
    const primeira = Promise.withResolvers();
    cotar = async (json, body) => {
        if (body.finalidade_sensivel === "Análise de Risco") {
            await primeira.promise;
            return json({ custo_total_reais: 30, cotacao_token: "antiga" });
        }
        return json({ custo_total_reais: 7, saldo_disponivel_reais: 100, cotacao_token: "atual" });
    };
    await p.click('[data-a="special:2"]');
    await painel.locator("#sp").waitFor();
    assert.equal(await atual(), "Escolher");
    assert.equal(await painel.evaluate(el => el.matches(":modal") && document.activeElement === el.querySelector("h2")), true);
    assert.equal(await painel.evaluate(el => el.getAnimations({ subtree: true }).length), 0);
    await p.fill("#sp", "11987654321");
    assert.ok(await enviar.isDisabled());
    await p.getByRole("button", { name: "Outro", exact: true }).click();
    await p.fill("#why", "curto");
    assert.ok(await enviar.isDisabled());
    await p.click(".mt button:nth-child(3)");
    await p.waitForTimeout(420);
    assert.equal(cotacoes.length, 1);
    await p.click(".mt button:last-child");
    await p.fill("#why", "Conferir contrato em aberto");
    await p.waitForSelector("#sendOrder:enabled");
    primeira.resolve();
    await p.waitForTimeout(100);
    assert.equal(cotacoes.at(-1).finalidade_sensivel, "Conferir contrato em aberto");
    assert.deepEqual(cotacoes.at(-1).dados, { telefone: "11987654321" });
    assert.match(await enviar.innerText(), /Consultar, R\$\s7,00/);
    assert.match(await p.innerText("#saldo"), /Saldo depois R\$\s93,00/);

    // Um envio incerto sobrevive à recarga. A recuperação aceita o retorno só com URL.
    executar = (json, route) => route.abort();
    await confirmar();
    await enviar.filter({ hasText: "Recuperar Pedido" }).waitFor();
    assert.deepEqual(pedidos, [{ cotacao_token: "atual" }]);
    assert.equal(await salvo(chave), "atual");
    await p.reload();
    await p.click('[data-a="special:2"]');
    await enviar.filter({ hasText: "Recuperar Pedido" }).waitFor();
    executar = json => json({ success: true, redirect_url: lote(42).redirect_url });
    status = json => json({ status: "concluido", total_resultados: 2 });
    const inicio = Date.now();
    await confirmar();
    await p.waitForSelector(".gaveta .fontes");
    assert.equal(await atual(), "Consultando");
    assert.equal(await salvo(chave), null);
    assert.deepEqual(pedidos, [{ cotacao_token: "atual" }, { cotacao_token: "atual" }]);
    await p.waitForSelector(".gaveta .resumo");
    assert.ok(Date.now() - inicio >= 1200);
    assert.match(await painel.innerText(), /Achou 2/);
    assert.equal(await painel.locator(".pe a").getAttribute("href"), "/app/consulta/lote/42");
    await fechar();
    assert.equal(await p.locator('[data-a="special:2"]:focus').count(), 1);
    assert.equal(await salvo("estudio:lote:test:42"), null);

    // Catálogo, cota por bloco, requisitos que entram e saem com a seleção e dois alvos
    // no retrato da rede com apenas uma linha por fonte.
    cotar = json => json({ custo_total_reais: 0, franquia_unidades: 1, franquia_por_eixo: { consultas: 1 } });
    await p.click("#people .person");
    await p.click('#list .service[aria-label*="Processos em São Paulo"]');
    await p.click('#list .service[aria-label*="Processos do 2º Grau"]');
    await p.click('#bottom [data-a="review"]');
    await p.click(".mt button:first-child");
    assert.ok(await enviar.isDisabled());
    await p.click(".op:nth-child(2)");
    assert.ok(!(await p.locator("#alvo-0-birthdate").isVisible()));
    await p.waitForSelector("#sendOrder:enabled");
    assert.equal(cotacoes.at(-1).dados_pf[0].birthdate, undefined);
    await p.click(".op:nth-child(2)");
    await p.fill("#alvo-0-birthdate", "1985-10-10");
    await p.selectOption("#alvo-0-genero", "FEMININO");
    await p.waitForSelector("#sendOrder:enabled");
    assert.equal(await p.innerText("#marcadas"), "2 consultas marcadas");
    assert.equal(await p.innerText("#saldo"), "Usa 1 da sua cota (3 livres)");
    assert.match(await enviar.innerText(), /Consultar, R\$\s0,00/);
    executar = json => json(lote(43));
    const rede = estado => ({ fontes: [
        { chave: "a", nome: "1º Grau", estado, quantidade: 2 },
        { chave: "b", nome: "2º Grau", estado: "recebida", quantidade: 0 },
    ] });
    status = json => json({ status: "concluido", rede: { status: "processando", alvos: [rede("processando"), rede("espera")] } });
    await confirmar();
    await p.waitForSelector(".gaveta .spin");
    assert.equal(await atual(), "Consultando");
    assert.equal(await painel.locator(".fontes li").count(), 2);
    assert.match(await painel.innerText(), /Nada encontrado/);
    assert.equal(pedidos.length, 3);
    assert.deepEqual(pedidos.at(-1), { ...cotacoes.at(-1), total_confirmado: 0 });
    assert.equal(pedidos.at(-1).dados_pf[0].birthdate, "1985-10-10");
    assert.equal(pedidos.at(-1).pedido_busca, pedidos.at(-1).tab_id);
    assert.deepEqual(pedidos.at(-1).fontes, ["tjsp_esaj_primeiro_grau", "tribunal"]);
    await visivel(false);
    const qtd = consultas.length;
    await p.waitForTimeout(1700);
    assert.equal(consultas.length, qtd);
    await fechar();
    await p.waitForSelector(".pil .barq");
    assert.equal(await p.locator(".pil").getAttribute("aria-label"), "Processos, consultando");
    assert.doesNotMatch(await salvo("estudio:lote:test:43"), /52998224725|1985|FEMININO|Dívida|Pessoa Sintética/);
    await p.evaluate(() => { location.hash = "#consultas/historico"; });
    await p.waitForSelector("#archive:visible");
    await p.click(".pil");
    assert.equal(await atual(), "Consultando");
    await fechar();
    await visivel(true);
    await p.waitForTimeout(150);
    assert.equal(consultas.length, qtd + 1);
    await p.reload();
    await p.waitForSelector(".pil .barq");
    status = json => json({ status: "finalizado", total_resultados: 2, rede: { alvos: [rede("recebida"), rede("recebida")] } });
    await p.waitForSelector('.pil[data-final="true"]');
    const fim = consultas.length;
    await p.click(".pil");
    assert.equal(await atual(), "Resultado");
    assert.match(await painel.innerText(), /Achou 4/);
    assert.match(await painel.innerText(), /2 resultados/);
    assert.equal(await painel.locator(".pe a").innerText(), "Ver o Resultado Completo");
    await p.waitForTimeout(1600);
    assert.equal(consultas.length, fim);
    await fechar();
    assert.equal(await p.locator(".pil").count(), 0);
    assert.equal(await salvo("estudio:lote:test:43"), null);

    // Recusa explícita libera uma nova cotação. Uma falha do lote termina o polling
    // e explica como conferir o pedido sem executar outra consulta.
    await abrir();
    cotar = json => json({ custo_total_reais: 8, cotacao_token: "outro" });
    executar = json => json({ success: false, pedido_recusado_sem_execucao: true, message: "O valor mudou." }, 422);
    await telefone();
    await p.click(".mt button:first-child");
    await confirmar();
    await p.waitForSelector("#erroPedido:visible");
    assert.equal(await salvo(chave), null);
    assert.equal(await enviar.innerText(), "Conferir Valor Novamente");
    cotar = json => json({ custo_total_reais: 8.5, cotacao_token: "novo" });
    await enviar.click();
    executar = json => json(lote(44));
    status = json => json({ status: "erro", mensagem: "A fonte não respondeu.", total_resultados: 0 });
    await confirmar();
    await p.waitForSelector(".gaveta .resumo.aviso");
    assert.deepEqual(pedidos.at(-1), { cotacao_token: "novo" });
    assert.match(await painel.innerText(), /A fonte não respondeu/);
    assert.match(await painel.innerText(), /antes de tentar novamente/);
    await fechar();

    // A descoberta por nome responde diretamente, fora dos lotes.
    await p.click('[data-a="special:3"]');
    await p.fill("#sp", "Pessoa Sintética");
    assert.match(await enviar.innerText(), /2,50/);
    await p.click(".mt button:nth-child(2)");
    executar = json => json({ success: true, candidatos: [{ nome: "<em>Teste</em>", documento: pessoa.documento }] });
    await confirmar();
    await p.waitForSelector("#concluir");
    assert.equal(pedidos.at(-1).preco_confirmado, 2.5);
    assert.equal(await painel.locator("em").count(), 0);
    await fechar();

    // Se o status falhar, o endereço original continua disponível. Vários lotes
    // vão direto à página completa, sem iniciar outro acompanhamento.
    for (const id of [45, 46]) {
        await abrir();
        await telefone();
        await p.click(".mt button:first-child");
        executar = json => json({ ...lote(id), redirect_url: lote(id).redirect_url + "?origem=teste",
            lote_ids: id === 46 ? [46, 47] : [45] });
        status = json => json({}, 503);
        await confirmar();
        await p.waitForURL("**/lote/" + id + "?origem=teste");
        assert.equal(await salvo("estudio:lote:test:" + id), null);
    }
    assert.equal(consultas.at(-1).url, "/app/consulta/lote/45/status");
    assert.deepEqual(erros, []);
    console.log("Gaveta do Estúdio, cotação, recuperação, acompanhamento e resultados OK");
} finally {
    await browser.close();
}
