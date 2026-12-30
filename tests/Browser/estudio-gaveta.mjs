import "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, justificar } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

// Só o design system pode definir a paleta. As telas consomem os tokens com reserva.
for (const arquivo of ["estudio-gaveta", "estudio-consultas", "estudio-catalogo", "estudio-resultados"]) {
    const css = readFileSync("public/css/" + arquivo + ".css", "utf8");
    assert.doesNotMatch(css, /--(?:acao|acao-hover|acao-suave|on-acao|link|folha|fundo|tinta(?:-suave|-fraca)?|pauta(?:-forte)?|pingo-\w+|ilustra-\w+|ok(?:-fundo|-borda)?)\s*:/);
    assert.doesNotMatch(css, /(?:^|[;{])\s*color:\s*var\(--acao[,)]/m);
}

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="100"');
const chave = "consulta-alvos:test:test:pedido-especifico";
const pessoa = { id: 33, nome: "Pessoa Sintética", documento: "52998224725", historico: [] };
const cota = {
    eixo: "consultas", limite: 20, usado: 17, restante: 3, peso: 1, por_bloco: true, tamanho_bloco: 3,
    diaria: true, trial: false, quando: "hoje", cheia: false, teto_trial: false, valor: 3.9,
    volta_em: null, cartorio: false, rotulo: "17/20 usadas hoje", curto: "17/20 usadas hoje",
};
const fontes = [
    { chave: "titular_telefone", nome: "Telefone" },
    { chave: "confirmacao_veicular", nome: "Placa" },
    { chave: "busca_cpf_por_nome", nome: "CPF pelo Nome" },
    { chave: "tjsp_esaj_primeiro_grau", nome: "Processos do 1º Grau", cota },
    { chave: "tribunal", nome: "Processos do 2º Grau", pf: ["birthdate", "genero"], cota },
].map(x => ({ grupo: "Pesquisa", marca: { nome: "Origem" }, valor: 3.9, preco: "R$ 3,90", tipos: ["PF"],
    disponivel: true, estado: "disponivel", ...x }));
const { lotes, precos } = amostras();
// ConsultaEspecificaController::cotar conserva a resposta do cálculo comum e
// só acrescenta o token e o prazo quando há saldo para executar.
function cotacaoTelefone(total, token) {
    return {
        ...precos.cadastro_quod, preco_por_alvo_reais: total, preco_bruto_por_alvo_reais: total,
        custo_total_reais: total, saldo_disponivel_reais: 100, saldo_suficiente: true,
        fontes_resumo: [{ ...precos.cadastro_quod.fontes_resumo[0], chave: fontes[0].chave, nome: fontes[0].nome }],
        cotacao_token: token, prazo: null,
    };
}
// A rede só informa a quantidade quando a própria fonte a conhece.
function fonte({ chave, nome }, estado, veredito = null) {
    const [desfecho, label] = {
        recebida: ["sucesso", "Resposta Recebida"],
        falha: ["erro", "Não concluída"],
        processando: [null, "Em consulta"],
        espera: [null, "Aguardando execução"],
    }[estado];
    return { chave, nome, estado, desfecho, veredito, label, quantidade: null };
}
const ficha = (...fontes) => ({ nome: pessoa.nome, documento: "529.982.247-25", fontes });
const statusLote = (id, status, alvos, mensagem = null) => ({
    success: true, consulta_lote_id: id, status, mensagem, total_resultados: alvos.length,
    rede: { status, total_alvos: alvos.length, alvos },
});
// Tela por pessoa do lote dos graus, com duas pessoas (formato de ResultadoPorPessoa).
const fonteNoResultado = ({ chave, nome }) => ({ chave, nome, orgao: "Origem", logo: null, estado: "Nada Consta", tom: "ok",
    fato: "Nada Consta", frase: "", data: "2026-12-24", comprovante_url: null, resultado_id: 9001, linhas: [], itens: [] });
const alvoNoResultado = (chave, pessoa_id, documento, nome, lista) => ({ chave, pessoa_id, documento, pj: false, nome, rotulo: null,
    nivel: "limpo", veredito: "Nada de atenção", achados: [], contagem: { fontes: lista.length, achados: 0, sem_resposta: 0 },
    assuntos: [{ chave: "outras", titulo: "Outras", fontes: lista.map(fonteNoResultado) }] });
const porPessoa = (id, pessoas) => ({ pessoas, lote: { id, numero: String(id), criado_em: "2026-12-24T15:00:00-03:00", final: true,
    pessoas: pessoas.length, fontes: 1, achados: 0, manchete: "Nada de atenção", falhas: 0, apoio: "Consulta nº " + id } });
// Os lotes de somas (55 a 59) têm uma fonte sem tela de família ou duas fichas: tela por pessoa.
const fichasDe = { 55: 2, 56: 1, 57: 1, 58: 1, 59: 2 };
const resultados = {
    ...Object.fromEntries(Object.entries(fichasDe).map(([id, n]) => [id, porPessoa(Number(id), [
        alvoNoResultado("p:" + pessoa.id, pessoa.id, pessoa.documento, pessoa.nome, [fontes[3], fontes[4]]),
        alvoNoResultado("d:11144477735", null, "11144477735", "Rafael Ribeiro Lima", [fontes[3], fontes[4]]),
    ].slice(0, n))])),
    43: porPessoa(43, [alvoNoResultado("p:" + pessoa.id, pessoa.id, pessoa.documento, pessoa.nome, [fontes[3], fontes[4]]),
        alvoNoResultado("d:11144477735", null, "11144477735", "Rafael Ribeiro Lima", [fontes[3], fontes[4]])]),
};
const umaFonte = (id, veredito) => ({
    ...(veredito === "NAO_ENCONTRADO" ? lotes.semProtestos : lotes.semTotal).final,
    consulta_lote_id: id,
});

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
        if (pathname === base + "/consultas/alvos")
            return json({ nao_encontrados: [], encontrados: [{ tipo: "cliente", id: 8, pessoa_id: pessoa.id, tipo_pessoa: "PF", documento: pessoa.documento }] });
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
            return status(json, route);
        }
        if (/^\/app\/consulta\/lote\/\d+$/.test(pathname)) return route.fulfill({ body: "Lote" });
        // O telefone é de Contatos e Protestos é de Dívidas: uma pessoa e uma família abrem a tela dela.
        if (pathname === base + "/consultas/lote/42") return json(lotes.zero.resultado);
        if (pathname === base + "/consultas/lote/52") return json(lotes.semProtestos.resultado);
        if ([45, 53].some(id => pathname === base + "/consultas/lote/" + id)) return json(lotes.semTotal.resultado);
        const porLote = pathname.match(/^\/app\/investigacao\/estudio\/consultas\/lote\/(\d+)\/resultado$/);
        if (porLote && resultados[porLote[1]]) return json(resultados[porLote[1]]);
        // Sem resultado gravado, a página #resultado/{id} aberta pela falha responde não encontrado.
        if (porLote && [46, 47, 48, 49, 54].includes(Number(porLote[1]))) return json({}, 404);
        // O próximo passo da tela por pessoa fica fora deste roteiro.
        if (/^\/app\/investigacao\/estudio\/consultas\/lote\/\d+\/pessoa\//.test(pathname)) return json({}, 404);
        erros.push(pathname + searchParams);
        return route.abort();
    });
    const abrir = () => p.goto("http://localhost" + base + "#consultas");
    const painel = p.locator("dialog.gaveta[open]");
    const enviar = p.locator("#sendOrder");
    const subtitulo = () => painel.locator(".kick").textContent();
    const paraTelefone = "Para (11) 98765-4321";
    const atual = () => painel.locator('[aria-current="step"]').innerText();
    const fechar = async () => {
        await p.keyboard.press("Escape");
        // O dialog perde o atributo open antes de gaveta:fechada retirar o lote da sessão.
        // Aguarde a limpeza do conteúdo antes que o próximo cenário recarregue a página.
        await p.locator("dialog.gaveta .gt").waitFor({ state: "detached" });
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
            return json(cotacaoTelefone(30, "antiga"));
        }
        return json(cotacaoTelefone(7, "atual"));
    };
    await p.click('[data-a="special:2"]');
    await painel.locator("#sp").waitFor();
    assert.equal(await atual(), "Escolher");
    assert.equal(await subtitulo(), "");
    assert.equal(await painel.evaluate(el => el.matches(":modal") && document.activeElement === el.querySelector("h2")), true);
    assert.equal(await painel.evaluate(el => el.getAnimations({ subtree: true }).length), 0);
    await p.fill("#sp", "11987654321");
    assert.equal(await subtitulo(), paraTelefone);
    assert.equal(await enviar.innerText(), "Continuar");
    await justificar(painel, "Outro");
    await p.fill("#why", "curto");
    assert.ok(await enviar.isDisabled());
    await justificar(painel, "Análise de Risco");
    await p.waitForTimeout(420);
    assert.equal(cotacoes.length, 1);
    await justificar(painel, "Outro");
    await p.fill("#why", "Conferir contrato em aberto");
    await p.waitForSelector("#sendOrder:enabled");
    primeira.resolve();
    await p.waitForTimeout(100);
    assert.equal(cotacoes.at(-1).finalidade_sensivel, "Conferir contrato em aberto");
    assert.deepEqual(cotacoes.at(-1).dados, { telefone: "11987654321" });
    assert.match(await enviar.innerText(), /Consultar, R\$\s7,00/);
    assert.deepEqual(await painel.locator(".precoDados dt").allTextContents(), ["Gasto Agora"]);
    assert.deepEqual((await painel.locator(".precoDados dd").allTextContents()).map(t => t.replace(/\s/g, " ")), ["R$ 7,00"]);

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
    status = json => json(statusLote(42, "finalizado", [
        { ...ficha(fonte(fontes[0], "recebida", "NAO_ENCONTRADO")), nome: "Alvo da consulta" },
    ]));
    const inicio = Date.now();
    await confirmar();
    await p.waitForSelector(".gaveta .fontes");
    assert.equal(await atual(), "Consultando");
    assert.equal(await salvo(chave), null);
    assert.deepEqual(pedidos, [{ cotacao_token: "atual" }, { cotacao_token: "atual" }]);
    // Uma pessoa e uma família (o telefone é de Contatos): ao concluir, a tela da família, no endereço da fonte.
    await painel.locator(".resultadoCompleto").waitFor();
    assert.ok(Date.now() - inicio >= 1200);
    assert.equal(await subtitulo(), "Para 529.982.247-25");
    assert.equal(await p.evaluate(() => location.hash), "#consulta/42/titular_telefone");
    assert.equal(await painel.locator(".resultadoCompleto").getAttribute("href"), "#consulta/42");
    assert.doesNotMatch(await painel.innerText(), /Alvo da consulta/);
    await fechar();
    assert.equal(await p.locator('[data-a="special:2"]:focus').count(), 1);
    assert.equal(await salvo("estudio:lote:test:42"), null);

    // Catálogo, cota por bloco, requisitos que entram e saem com a seleção e dois alvos
    // no retrato da rede com apenas uma linha por fonte.
    cotar = (json, { fontes: chaves }) => json({
        ...precos.tjsp_esaj_primeiro_grau, custo_total_reais: 0, franquia_unidades: 1, franquia_por_eixo: { consultas: 1 },
        franquia_celulas_cobertas: chaves.length, franquia_valor_coberto_reais: 3.9,
        franquia_por_fonte: chaves.map(chave => ({ chave, alvos: 1, onr: false })),
        fontes_resumo: chaves.map(chave => ({
            chave, nome: fontes.find(f => f.chave === chave).nome, aplicaveis: 1, total: 1, motivos: [], detalhes: [],
        })),
    });
    await p.click("#people .person");
    await p.click('#list .service[aria-label*="Processos em São Paulo"]');
    await p.click('#list .service[aria-label*="Processos do 2º Grau"]');
    await p.click('#bottom [data-a="review"]');
    await painel.locator(".op").first().waitFor();
    assert.equal(await subtitulo(), "Para Pessoa Sintética");
    assert.ok(await enviar.isDisabled());
    await p.click(".op:nth-child(2)");
    assert.ok(!(await p.locator("#alvo-0-birthdate").isVisible()));
    await justificar(painel);
    await p.waitForSelector("#sendOrder:enabled");
    assert.equal(cotacoes.at(-1).dados_pf[0].birthdate, undefined);
    await p.click("#editarPedido");
    await p.click(".op:nth-child(2)");
    await p.fill("#alvo-0-birthdate", "1985-10-10");
    await p.selectOption("#alvo-0-genero", "FEMININO");
    await enviar.click();
    await p.waitForSelector("#sendOrder:enabled");
    assert.equal(await painel.locator("#marcadas").count(), 0);
    assert.deepEqual(await painel.locator(".precoDados dt").allTextContents(), ["Consultas", "Gasto Agora"]);
    assert.deepEqual((await painel.locator(".precoDados dd").allTextContents()).map(t => t.replace(/\s/g, " ")), ["2 Escolhidas", "R$ 0,00"]);
    assert.equal(await painel.locator(".precoConsumoTopo").innerText(), "Consultas Depois Desta\n18 de 20 Usadas");
    assert.equal(await enviar.innerText(), "Consultar as 2 pela Cota");
    executar = json => json(lote(43));
    const graus = estado => ficha(
        fonte(fontes[3], estado, estado === "recebida" ? "SUCESSO" : null),
        fonte(fontes[4], "recebida", "NAO_ENCONTRADO"),
    );
    const andamento = statusLote(43, "processando", [graus("processando"), graus("espera")]);
    status = json => json({ ...andamento, status: "concluido" });
    await confirmar();
    await p.waitForSelector(".gaveta .spin");
    assert.equal(await atual(), "Consultando");
    assert.equal(await subtitulo(), "Para Pessoa Sintética");
    assert.equal(await painel.locator(".fontes li").count(), 2);
    assert.match(await painel.innerText(), /Nada Consta/);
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
    assert.equal(await subtitulo(), "Para Pessoa Sintética");
    await fechar();
    await visivel(true);
    await p.waitForTimeout(150);
    assert.equal(consultas.length, qtd + 1);
    await p.reload();
    await p.waitForSelector(".pil .barq");
    status = json => json(statusLote(43, "finalizado", [graus("recebida"), graus("recebida")]));
    await p.waitForSelector('.pil[data-final="true"]');
    const fim = consultas.length;
    // Duas pessoas: a pílula do lote concluído abre a tela por pessoa, sem ler o status de novo.
    await p.click(".pil");
    await painel.locator(".rpPessoa").waitFor();
    assert.equal(await painel.locator(".rpFicha").count(), 2);
    assert.equal(await p.evaluate(() => location.hash), "#consulta/43");
    await p.waitForTimeout(1600);
    assert.equal(consultas.length, fim);
    await fechar();
    assert.equal(await p.locator(".pil").count(), 0);
    assert.equal(await salvo("estudio:lote:test:43"), null);

    // Recusa explícita libera uma nova cotação. Uma falha do lote termina o polling
    // e explica como conferir o pedido sem executar outra consulta.
    await abrir();
    cotar = json => json(cotacaoTelefone(8, "outro"));
    executar = json => json({ success: false, pedido_recusado_sem_execucao: true, message: "O valor mudou." }, 422);
    await telefone();
    await justificar(painel);
    await confirmar();
    await p.waitForSelector("#erroPedido:visible");
    assert.equal(await salvo(chave), null);
    assert.equal(await enviar.innerText(), "Conferir Valor Novamente");
    cotar = json => json(cotacaoTelefone(8.5, "novo"));
    await enviar.click();
    executar = json => json(lote(44));
    status = json => json(statusLote(44, "erro", [ficha(fonte(fontes[0], "falha"))], "A fonte não respondeu."));
    await confirmar();
    await p.waitForSelector(".gaveta .resumo.aviso");
    assert.deepEqual(pedidos.at(-1), { cotacao_token: "novo" });
    assert.equal(await subtitulo(), paraTelefone);
    assert.equal(await painel.locator(".resumo h3").innerText(), "A Consulta Falhou");
    assert.equal(await painel.locator(".resumo p").count(), 0);
    assert.doesNotMatch(await painel.innerText(), /\d+ [Rr]esultados?|Achou \d+/);
    assert.match(await painel.innerText(), /A fonte não respondeu/);
    assert.match(await painel.innerText(), /antes de tentar novamente/);
    await fechar();

    // A descoberta por nome responde diretamente, fora dos lotes.
    await p.click('[data-a="special:3"]');
    await p.fill("#sp", "Pessoa Sintética");
    assert.match(await painel.locator(".precoDados").innerText(), /2,50/);
    await justificar(painel, "Localizar Parte de Processo");
    await enviar.filter({ hasText: "2,50" }).waitFor();
    executar = json => json({ success: true, candidatos: [{ nome: "<em>Teste</em>", documento: pessoa.documento }] });
    await confirmar();
    await p.waitForSelector("#concluir");
    assert.equal(pedidos.at(-1).preco_confirmado, 2.5);
    assert.equal(await painel.locator("em").count(), 0);
    await fechar();

    // Controla o tempo da página sem esperar os 14 s de uma queda de rede.
    await p.clock.install({ time: new Date("2026-12-21T12:00:00Z") });
    await p.clock.pauseAt(new Date("2026-12-21T12:00:05Z"));
    const avancar = ms => p.clock.fastForward(ms);
    const iniciar = async (id, resposta, ids = [id]) => {
        await abrir();
        await telefone();
        await justificar(painel);
        await avancar(300);
        executar = json => json({ ...lote(id), redirect_url: lote(id).redirect_url + "?origem=teste", lote_ids: ids });
        status = resposta;
        await confirmar();
    };
    const reconectando = painel.locator('[role="status"]', { hasText: "Reconectando" });
    const tentativas = id => consultas.filter(c => c.url === "/app/consulta/lote/" + id + "/status").length;
    // Falha ao mostrar na gaveta abre a página própria do resultado, dentro do Estúdio.
    const verificarDestino = async (id, pagina = true) => {
        await p.waitForURL(pagina ? "**/app/investigacao/estudio#resultado/" + id : "**/lote/" + id + "?origem=teste");
        assert.equal(await salvo("estudio:lote:test:" + id), null);
    };
    // Uma desconexão não reenvia o pedido. SUCESSO sem quantidade não informa quantos achados houve.
    // Ao concluir vale a regra de entrada (Protestos é de Dívidas), sem ler o status outra vez; sem o
    // detalhe da família, a tela é o resumo das fontes.
    const envios = pedidos.length;
    await iniciar(45, (json, route) => tentativas(45) === 1 ? route.abort() : json(umaFonte(45, "SUCESSO")));
    await reconectando.waitFor();
    assert.equal(await atual(), "Consultando");
    assert.equal(await subtitulo(), paraTelefone);
    assert.doesNotMatch(await salvo("estudio:lote:test:45"), /98765/);
    await avancar(1999);
    assert.equal(tentativas(45), 1);
    await avancar(1);
    await painel.getByText("Ver o Resultado Completo").waitFor();
    assert.equal(await atual(), "Resultado");
    assert.equal(await p.evaluate(() => location.hash), "#consulta/45/protestos");
    assert.equal(await painel.locator(".fontes .ok").innerText(), "Resposta Recebida");
    assert.equal(await painel.locator(".resumo p").count(), 0);
    assert.equal(pedidos.length, envios + 1);
    assert.equal(tentativas(45), 2);
    await fechar();

    // A terceira falha consecutiva esgota as esperas e abre a URL original.
    await iniciar(46, json => json({}, 503));
    await reconectando.waitFor();
    for (const [i, espera] of [2000, 4000, 8000].entries()) {
        await avancar(espera - 1);
        assert.equal(tentativas(46), i + 1);
        assert.equal(await atual(), "Consultando");
        const proxima = i < 2 ? p.waitForResponse("**/lote/46/status") : null;
        await avancar(1);
        if (proxima) await (await proxima).finished();
    }
    await verificarDestino(46);
    assert.equal(tentativas(46), 3);

    // Falhas definitivas não esperam. Vários lotes nem iniciam o acompanhamento.
    for (const [id, resposta] of [
        [47, json => json({ success: false }, 404)],
        [48, json => json(statusLote(48, "desconhecido", []))],
        [54, (json, route) => route.fulfill({ contentType: "application/json", body: "{" })],
        [49, json => json(statusLote(999, "pendente", [ficha(fonte(fontes[0], "espera"))]))],
    ]) {
        await iniciar(id, resposta);
        await verificarDestino(id);
        assert.equal(tentativas(id), 1);
    }
    await iniciar(50, null, [50, 51]);
    await verificarDestino(50, false);
    assert.equal(tentativas(50), 0);

    // Após dois minutos, os próximos retornos pendentes ficam separados por 5 s.
    await abrir();
    await p.evaluate(() => sessionStorage.setItem("estudio:lote:test:52", JSON.stringify({
        id: 52, inicio: Date.now() - 120000, titulo: "Telefone", simbolo: "telefone", fontes: ["Telefone"],
    })));
    status = json => json(tentativas(52) === 1
        ? statusLote(52, "pendente", [ficha(fonte(fontes[0], "espera"))], "Na espera")
        : umaFonte(52, "NAO_ENCONTRADO"));
    await p.reload();
    await p.click(".pil");
    await painel.getByText("Na espera", { exact: true }).waitFor();
    assert.equal(await subtitulo(), "Para Pessoa Sintética");
    await avancar(4999);
    assert.equal(tentativas(52), 1);
    await avancar(1);
    await painel.getByText("Ver o Resultado Completo").waitFor();
    assert.equal(await p.evaluate(() => location.hash), "#consulta/52/protestos");
    assert.doesNotMatch(await painel.innerText(), /Achou 1|1 [Rr]esultado/);
    assert.equal(tentativas(52), 2);
    await fechar();
    // Uma resposta pendente zera as falhas. Ocultar e mostrar não adianta a próxima leitura.
    await iniciar(53, json => {
        switch (tentativas(53)) {
            case 1: case 3: return json({}, 502);
            case 2: return json(statusLote(53, "pendente", [ficha(fonte(fontes[0], "espera"))], "Ainda consultando"));
            default: return json(umaFonte(53, "SUCESSO"));
        }
    });
    await reconectando.waitFor();
    await avancar(2000);
    await painel.getByText("Ainda consultando", { exact: true }).waitFor();
    await avancar(1500);
    await reconectando.waitFor();
    await visivel(false);
    await avancar(1000);
    await visivel(true);
    await avancar(999);
    assert.equal(tentativas(53), 3);
    await avancar(1);
    await painel.getByText("Ver o Resultado Completo").waitFor();
    assert.equal(await p.evaluate(() => location.hash), "#consulta/53/protestos");
    assert.equal(await painel.locator(".fontes .ok").innerText(), "Resposta Recebida");
    assert.equal(tentativas(53), 4);
    await fechar();
    assert.equal(await salvo("estudio:lote:test:53"), null);

    // Pílula de lote concluído depois de recarregar: a regra de entrada. O "tribunal" não tem tela de
    // família e duas fichas são várias pessoas, então todos abrem a tela por pessoa. A falha mantém o aviso.
    const comQuantidade = (item, quantidade) => ({ ...fonte(item, "recebida", "SUCESSO"), quantidade });
    const resultado = async (id, alvos, situacao = "finalizado") => {
        await abrir();
        await p.evaluate(id => sessionStorage.setItem("estudio:lote:test:" + id, JSON.stringify({
            id, inicio: Date.now() - 2000, titulo: "Processos", simbolo: "processo", fontes: ["1º Grau", "2º Grau"],
        })), id);
        status = json => json(statusLote(id, situacao, alvos));
        await p.reload();
        await p.click('.pil[data-final="true"]');
        await painel.locator(situacao === "erro" ? ".resumo" : ".rpPessoa").waitFor();
        if (situacao === "erro") return;
        assert.equal(await p.evaluate(() => location.hash), "#consulta/" + id);
        assert.equal(await painel.locator(".rpFicha").count(), fichasDe[id] > 1 ? fichasDe[id] : 0);
    };
    await resultado(55, [
        ficha(comQuantidade(fontes[3], 2), comQuantidade(fontes[4], 1)),
        ficha(comQuantidade(fontes[3], 2), comQuantidade(fontes[4], 0)),
    ]);
    await fechar();
    for (const id of [56, 57, 58]) {
        await resultado(id, [ficha(comQuantidade(fontes[3], 0), comQuantidade(fontes[4], 0))]);
        await fechar();
    }
    await resultado(59, [
        ficha(comQuantidade(fontes[3], 0), comQuantidade(fontes[4], 2)),
        ficha(fonte(fontes[3], "recebida", "NAO_ENCONTRADO"), comQuantidade(fontes[4], 1)),
    ]);
    await fechar();

    await resultado(60, [ficha(comQuantidade(fontes[3], 2), comQuantidade(fontes[4], 1))], "erro");
    assert.equal(await painel.locator(".resumo h3").innerText(), "A Consulta Falhou");
    assert.equal(await painel.locator(".resumo p").count(), 0);
    assert.equal(await painel.locator(".pe a").getAttribute("href"), "#consulta/60");
    await fechar();

    assert.deepEqual(erros, []);
    console.log("Gaveta do Estúdio, cotação, recuperação, acompanhamento e resultados OK");
} finally {
    await browser.close();
}
