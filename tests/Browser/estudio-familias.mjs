import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { conferirTamanhoFixo, abrirFamilia, componentes, conferirCaixa, conferirCor, justificar, usarAlvo } from "./estudio-componentes.mjs";
import { amostras, porPessoa } from "./estudio-amostras.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const nacional = "busca_processual_nacional", quod = "cadastro_quod", tribunal = "tjsp_esaj_primeiro_grau";
const marina = dados.busca.pessoas[0];
const pj = dados.lista.pessoas.find(p => p.documento.length === 14);
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
    // A ordem de dia e mês no campo nativo também depende do idioma do processo do Chrome.
    env: { ...process.env, LANG: "pt_BR.UTF-8", LC_ALL: "pt_BR.UTF-8", LANGUAGE: "pt_BR" },
});
const erros = [];

// ContadorCota::de. A franquia usada vem de calcular-custo, os limites do catálogo.
const diaria = {
    eixo: "consultas", restante: 105, cartorio: false, tamanho_bloco: 1, usado: 70, limite: 175,
    diaria: true, trial: false, quando: "hoje", cheia: false, teto_trial: false, valor: 9.9,
    por_bloco: false, peso: 1, volta_em: null, rotulo: "70/175 usadas hoje", curto: "70/175 usadas hoje",
};
const mensal = {
    ...diaria, eixo: "especiais", diaria: false, quando: "no mês", volta_em: "05/01", valor: 19.9,
    usado: 27, limite: 150, restante: 123, rotulo: "27/150 especiais usadas no mês", curto: "27/150 especiais/mês",
};
const privada = "investigativa_cpf";

async function conferirEscolher({ p, width, height, sim, gaveta, motivo, sair, conferir, pedidos, cotacoes }) {
    const enviados = pedidos.length;
    const enviar = gaveta.locator("#sendOrder");
    const abrir = async (fontes, familia = "localizar") => {
        // Cada abertura troca a cota simulada. A gaveta guarda o catálogo da pessoa,
        // então o acervo avisa a mudança, como faz depois de uma consulta.
        await p.evaluate(op => {
            window.estudioAcervo.alvos.alterou();
            window.estudioAcervo.alvos.consultarPessoa(op);
        }, { pessoaId: marina.id, fontes, familia });
        await gaveta.locator("#direct").waitFor();
    };
    const situacao = gaveta.locator(".rodapePreco");
    const resumo = () => situacao.locator(".precoDados > div").evaluateAll(itens =>
        itens.map(item => [...item.querySelectorAll("dt, dd")].map(el => el.textContent.replace(/\s/g, " "))));
    const registrar = async (tema, nome) => {
        await p.evaluate(() => document.fonts.ready);
        await conferir();
        const pe = gaveta.locator(".pe");
        assert.ok(await pe.evaluate(el => el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1));
        if (width === 390) assert.ok((await pe.boundingBox()).height <= height * .4);
        if (!process.env.EVIDENCIAS_DIR) return;
        const dir = `${process.env.EVIDENCIAS_DIR}/${width}x${height}-${tema}`;
        mkdirSync(dir, { recursive: true });
        await p.mouse.move(0, 0);
        await p.screenshot({ path: dir + "/" + nome + ".png", animations: "disabled" });
    };
    // Na estimativa, o eixo de Consultas prevalece mesmo quando não é o primeiro.
    sim.cotas = { [privada]: mensal, [quod]: diaria };
    await abrir([privada, quod]);
    // A barra fina da cota da escolha, com as usadas depois do pedido (24/12/2026).
    const nota = () => situacao.locator(".precoConsumoTopo").innerText();
    assert.deepEqual(await resumo(), [["Consultas", "2 Escolhidas"], ["Gasto Agora", "R$ 0,00"]]);
    assert.equal(await nota(), "Consultas Depois Desta\n71 de 175 Usadas");
    await gaveta.locator(`[data-fonte="${quod}"]`).click();
    assert.deepEqual(await resumo(), [["Gasto Agora", "R$ 0,00"]]);
    assert.equal(await nota(), "Especiais Depois Desta\n28 de 150 Usadas");
    await sair();

    // Mesma forma de ConsultaController::calcularCustoFontesComum, com uma fonte coberta.
    const dupla = {
        ...dados.precos[quod], preco_por_alvo_reais: 29.8, preco_bruto_por_alvo_reais: 29.8,
        fontes_resumo: [quod, privada].map(chave => ({
            chave, nome: dados.catalogoFicha.find(f => f.chave === chave).nome,
            aplicaveis: 1, total: 1, motivos: [], detalhes: [],
        })),
    };
    for (const tema of temas(["claro", "escuro"])) {
        if (tema === "escuro") await p.click("#theme");
        sim.cotas = { [quod]: diaria };
        sim.cotacao = {
            ...dupla, preco_por_alvo_reais: 19.9, custo_total_reais: 19.9, saldo_disponivel_reais: 48.2, franquia_unidades: 1,
            franquia_celulas_cobertas: 1, franquia_por_eixo: { consultas: 1 }, franquia_valor_coberto_reais: 9.9,
            franquia_por_fonte: [{ chave: quod, alvos: 1, onr: false }],
        };
        await abrir([quod, privada]);
        await motivo();
        await gaveta.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(await resumo(), [["Consultas", "2 Escolhidas"], ["Gasto Agora", "R$ 19,90"]]);
        assert.equal(await nota(), "Consultas Depois Desta\n71 de 175 Usadas");
        assert.match(await enviar.innerText(), /^Consultar as 2, R\$\s19,90$/);
        assert.equal((await situacao.innerText()).match(/R\$\s19,90/g).length, 2, "Gasto Agora e botão");
        // Justificar resume a escolha. Voltar preserva o motivo, os dados e a seleção.
        assert.deepEqual(await gaveta.locator(".etapas li").allInnerTexts(), ["Escolher", "Justificar", "Consultando", "Resultado"]);
        assert.equal(await gaveta.locator(".gavetaAviso").textContent(), "Etapa 2 de 4, Justificar");
        assert.equal(await gaveta.locator("#resumoPedido b").innerText(), "2 Consultas");
        assert.ok(await gaveta.locator("#options").isHidden());
        const alturas = await gaveta.locator(".motivosConsulta button").evaluateAll(bs => bs.map(b => b.offsetHeight));
        assert.equal(new Set(alturas).size, 1, "Motivos da mesma altura " + alturas);
        await registrar(tema, "07-pe-cota");
        const enviadas = cotacoes.length;
        await gaveta.locator('[data-a="back"]').click();
        assert.equal(await gaveta.locator('[aria-current="step"]').innerText(), "Escolher");
        assert.ok(await gaveta.locator("#justificar").isHidden());
        assert.equal(await gaveta.locator('.op[aria-pressed="true"]').count(), 2);
        assert.equal(await enviar.innerText(), "Continuar");
        await registrar(tema, "07-escolher");
        await enviar.click();
        assert.equal(await gaveta.locator('.motivosConsulta [aria-pressed="true"]').getAttribute("data-motivo"), "Cobrança de Dívida");
        await gaveta.locator("#sendOrder:enabled").waitFor();
        assert.equal(cotacoes.length, enviadas + 1);
        await gaveta.locator("#editarPedido").click();
        assert.equal(await enviar.innerText(), "Continuar");
        await sair();

        sim.cotas = { [nacional]: {
            ...diaria, usado: 175, restante: 0, cheia: true, valor: 3.9,
            rotulo: "175/175 usadas hoje, R$ 3,90", curto: "175/175, R$ 3,90",
        } };
        sim.cotacao = { ...dados.precos[nacional], saldo_disponivel_reais: 48.2 };
        await abrir([nacional], "processos");
        await enviar.click();
        assert.ok(await enviar.isDisabled(), "A cota cheia não dispensa o motivo");
        assert.equal(await enviar.innerText(), "Escolha o Motivo");
        await motivo();
        await gaveta.locator("#sendOrder:enabled").waitFor();
        assert.equal(await situacao.locator(".precoAviso strong").innerText(), "A cota de hoje acabou");
        assert.equal(await situacao.locator(".precoDados").count(), 0);
        assert.equal(await situacao.getByRole("link", { name: "Ver Planos com Cota Maior" }).getAttribute("href"),
            "/app/planos?estudio=1");
        assert.match(await enviar.innerText(), /^Consultar pelo Saldo, R\$\s3,90$/);
        assert.doesNotMatch(await gaveta.innerText(), /Tribunais Avulsos/);
        await registrar(tema, "08-cota-acabou");
        await sair();

        sim.cotas = {};
        sim.cotacao = { ...dupla, custo_total_reais: 29.8, saldo_suficiente: false, saldo_disponivel_reais: 15.2 };
        await abrir([quod, privada]);
        await motivo();
        const pix = gaveta.getByRole("link", { name: "Fazer um Depósito" });
        await pix.waitFor();
        assert.equal(await pix.getAttribute("href"), "/app/investigacao/estudio#conta/saldo/depositar");
        assert.match(await situacao.locator(".precoAviso").innerText(), /^Faltam R\$\s14,60\s+Seu saldo é R\$\s15,20$/);
        assert.doesNotMatch(await gaveta.innerText(), /Saldo Depois|Conferir Valor Novamente/);
        assert.ok(await enviar.isDisabled());
        await gaveta.locator("#direct").evaluate(form => form.requestSubmit());
        const tirar = situacao.getByRole("button", { name: /Tirar E-mails e Parentes e Consultar por R\$\s9,90/i });
        await tirar.waitFor();
        await registrar(tema, "09-saldo-nao-cobre");
        sim.cotacao = { ...dados.precos[quod], saldo_disponivel_reais: 15.2 };
        await tirar.click();
        await gaveta.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(cotacoes.at(-1).fontes, [quod]);
        assert.deepEqual(await resumo(), [["Gasto Agora", "R$ 9,90"]]);
        assert.ok(await pix.isHidden());
        await sair();

        const certidao = dados.catalogoFicha.find(f => f.chave === "certidao_tjgo_criminal_1g_pf");
        sim.identidade = { nome: marina.nome, nome_mae: "Helena Teles" };
        sim.cotacao = {
            ...dados.precos[quod], preco_por_alvo_reais: certidao.valor, preco_bruto_por_alvo_reais: certidao.valor,
            custo_total_reais: certidao.valor, fontes_resumo: [
                { ...dados.precos[quod].fontes_resumo[0], chave: certidao.chave, nome: certidao.nome },
            ],
        };
        const antes = cotacoes.length;
        await abrir([certidao.chave], "certidoes");
        const campos = gaveta.locator("[data-campos]");
        assert.equal(await campos.locator("h3").innerText(), "A Certidão Criminal: 1º Grau, PF (TJGO) pede 3 dados");
        assert.equal(await campos.locator("input").count(), 3);
        const mae = campos.locator("#alvo-0-nome_mae");
        assert.equal(await mae.inputValue(), "Helena Teles");
        assert.deepEqual(await campos.locator(".daFicha:visible").allTextContents(), ["Da Ficha", "Da Ficha"]);
        assert.match(await campos.innerText(), /Guardamos na ficha para a próxima vez\./);
        const data = campos.locator("#alvo-0-birthdate");
        await data.focus();
        assert.equal(await enviar.innerText(), "Preencha a Data para Continuar");
        assert.ok(await enviar.isDisabled());
        await gaveta.locator("#direct").evaluate(form => form.requestSubmit());
        await registrar(tema, "10-falta-dado");
        await mae.fill("Helena Andrade");
        assert.equal(await campos.locator(".daFicha:visible").count(), 1);
        await mae.fill("Helena Teles");
        assert.equal(await campos.locator(".daFicha:visible").count(), 2);
        assert.equal(cotacoes.length, antes);
        await data.fill("1985-10-10");
        await motivo();
        await gaveta.locator("#sendOrder:enabled").waitFor();
        assert.equal(cotacoes.at(-1).dados_pf[0].nome_mae, "Helena Teles");
        assert.equal(cotacoes.at(-1).dados_pf[0].birthdate, "1985-10-10");
        await gaveta.locator("#editarPedido").click();
        await data.fill("");
        assert.ok(await enviar.isDisabled());
        await sair();
        sim.identidade = null;
    }

    // Se as duas reduções couberem, ofereça tirar a fonte mais cara. Sem saída, só o Pix.
    for (const saldo of [21, 1]) {
        sim.cotacao = { ...dupla, custo_total_reais: 29.8, saldo_suficiente: false, saldo_disponivel_reais: saldo };
        await abrir([quod, privada]);
        await motivo();
        await gaveta.locator("#pixPedido").waitFor();
        const sugestao = situacao.getByRole("button", { name: /^Tirar/ });
        if (saldo === 21) assert.match(await sugestao.getAttribute("aria-label") || await sugestao.innerText(), /Tirar E-mails e Parentes e Consultar por R\$\s9,90/);
        else assert.equal(await sugestao.count(), 0);
        await sair();
    }

    // O SQL do imóvel é requisito do pedido e não é gravado como identidade na ficha.
    await abrir(["svma_certidao_ambiental"], "certidoes");
    await gaveta.locator("#alvo-0-sql").waitFor();
    assert.doesNotMatch(await gaveta.innerText(), /Guardamos na ficha|Da Ficha/);
    assert.ok(await enviar.isDisabled());
    await sair();
    assert.equal(pedidos.length, enviados);
}

async function cenario(width) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: width < 760, locale: "pt-BR", reducedMotion: "reduce" });
    p.setDefaultTimeout(12000);
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(() => Object.defineProperty(navigator, "clipboard", {
        value: { writeText: async s => { window.copiado = s; } },
    }));
    const calls = [], pedidos = [], cotacoes = [];
    const sim = { uf: true, lote: "localizar", nacional: true };
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname: path, searchParams: params } = new URL(req.url());
        const json = (obj, status = 200) => route.fulfill({ json: obj, status });
        if (/^\/(js|css|images|binary_files)\//.test(path)) return route.fulfill({ path: "public" + path });
        if (path === base) return route.fulfill({ contentType: "text/html", body: html });
        if (path === "/favicon.ico") return route.abort();
        if (path === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        const body = req.postDataJSON();
        calls.push({ path, body });
        if (path === base + "/lista") {
            const q = params.get("q")?.replace(/\D/g, "");
            if (q && [11, 14].includes(q.length) && !dados.lista.pessoas.some(p => p.documento === q))
                return json(dados.vazia);
            return json(params.get("q") === "Marina" ? dados.busca : dados.lista);
        }
        if (path === base + "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
        const id = Number(path.split("/").at(-1));
        // A ficha que nasce em Adicionar Alvo, ainda sem nome.
        const novata = { id: 990, documento: dados.resolver.documento, nome: "" };
        if (path.startsWith(base + "/ficha/")) return json(sim.historico ? dados.jaTem : id === novata.id ? { p: novata } : dados.ficha[id]);
        if (path.startsWith(base + "/perfil/")) return json(id === novata.id ? {} : sim.uf ? dados.comEndereco : dados.perfil[id]);
        if (path.startsWith(base + "/catalogo/") || path === base + "/consultas") {
            const tipo = params.get("tipo_pessoa") || (id === pj.id ? "PJ" : "PF");
            const catalogo = id === marina.id ? dados.catalogoFicha : dados.catalogo[tipo];
            if (sim.cotas) return json(catalogo.map(f => ({ ...f, cota: sim.cotas[f.chave] ?? f.cota })));
            return json(sim.nacional ? catalogo : catalogo.filter(f => f.chave !== nacional));
        }
        if (path === base + "/consultas/alvos") {
            // A prévia da gaveta vai só com o id da ficha. A confirmação leva o documento.
            const [pedida] = body.pessoas;
            const documento = pedida.documento ??
                [...dados.busca.pessoas, ...dados.lista.pessoas].find(p => p.id === pedida.id)?.documento;
            if (!body.previa) {
                if (documento === dados.resolver.documento) return json(dados.confirmadaNova);
                return json(documento === pj.documento ? dados.confirmadaEmpresa : dados.confirmada);
            }
            if (sim.identidade) return json({
                ...dados.alvos, encontrados: [{ ...dados.alvos.encontrados[0], dados_pf: sim.identidade }],
            });
            return json(documento === marina.documento ? dados.alvos : documento === dados.resolver.documento ? dados.previaNova : dados.semAlvos);
        }
        if (path === base + "/alvos/previa") return json({ tipo: "cpf", existente: novata });
        if (path === base + "/pessoas") return json(dados.novo, 201);
        if (path.endsWith("/fontes/calcular-custo")) {
            cotacoes.push(body);
            const preco = sim.cotacao ?? dados.precos[body.fontes[0]];
            if (!preco) erros.push("Cotação sem amostra " + body.fontes);
            return json(preco, preco ? 200 : 422);
        }
        const lote = dados.lotes[sim.lote];
        if (path.endsWith("/fontes/executar")) {
            pedidos.push(body);
            if (sim.falhar) {
                sim.falhar = false;
                return route.abort();
            }
            // Nunca chamar o executor. A identificação vem do próprio status do lote semeado.
            const id = lote.final.consulta_lote_id;
            return json({ success: true, consulta_lote_id: id, redirect_url: lote.pagina,
                ...(body.fontes.includes(nacional) && { busca_nacional_lote_ids: [id], aviso: null }) });
        }
        if (path === lote.pagina + "/status") return json(sim.pendente ? lote.emCurso : lote.final);
        const daPessoa = porPessoa(path, lote);
        if (daPessoa) return json(daPessoa);
        if (path === base + "/consultas/lote/" + lote.final.consulta_lote_id) {
            if (sim.erroDetalhe) return route.abort();
            return json(sim.pendente ? lote.andamento : lote.resultado);
        }
        if (path === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + path);
        return route.abort();
    });
    const inicio = async () => {
        if (p.url().endsWith("#inicio")) await p.reload();
        else await p.goto("http://localhost" + base + "#inicio");
        await p.waitForSelector(".goals");
    };
    // A gaveta guarda a ficha e o catálogo da pessoa por 2 minutos. Quando a amostra
    // muda sem envio nem fim de lote, o acervo avisa a mudança.
    const mudou = () => p.evaluate(() => window.estudioAcervo.alvos.alterou());
    const gaveta = p.locator("dialog.gaveta[open]");
    const opcao = chave => gaveta.locator(`[data-fonte="${chave}"]`);
    const selecionadas = () => gaveta.locator('.op[aria-pressed="true"]').evaluateAll(ls => ls.map(b => b.dataset.fonte));
    const selecionar = async (botao, pessoa = marina) => {
        await p.click(`[data-act="${botao}"]`);
        await gaveta.locator(`[data-pick-id="${pessoa.id}"]`).click();
        await gaveta.locator("#direct").waitFor();
    };
    const sair = async () => {
        await gaveta.locator('[data-a="close"]').click();
        // close() retira [open] antes de limpar a gaveta e dar baixa no lote.
        // Recarregar nesse intervalo restaura em outra pílula o resultado já visto.
        await p.locator("dialog.gaveta .corpo").waitFor({ state: "detached" });
        assert.equal(await gaveta.count(), 0);
    };
    const motivo = () => justificar(gaveta);
    const conferir = async () => {
        assert.equal(await p.locator("dialog[open]").count(), 1);
        assert.equal(await gaveta.evaluate(d => d.scrollWidth <= d.clientWidth + 1 &&
            d.querySelector(".corpo").scrollWidth <= d.clientWidth + 1 && d.getBoundingClientRect().bottom <= innerHeight + 1), true,
            await gaveta.innerText());
        assert.doesNotMatch(await gaveta.innerText(), / — | · |Skynet|undefined|null|NaN/iu);
    };
    await inicio();
    // A família de cada fonte vem do mapa do servidor, a mesma regra para todas as telas.
    assert.deepEqual(await p.evaluate(() => [
        familiasEstudio.daFonte("certidao_tjsp_criminal"), familiasEstudio.daFonte("registradores_matricula"),
        familiasEstudio.daFonte("obito"), familiasEstudio.titulo("dividas"),
    ]), ["certidoes", "matricula", undefined, "Dívidas e Protestos"]);
    await p.fill("#target", "Marina");
    await p.click("#quick button");
    await gaveta.locator("#pickList button").waitFor();
    assert.equal(await gaveta.getAttribute("data-tamanho"), "menor");
    assert.equal(await gaveta.locator(".etapas").isVisible(), false);
    const r = await gaveta.boundingBox();
    // Mesmo tamanho da gaveta com etapas: a próxima tela não a faz crescer nem encolher.
    assert.equal(r.width, width === 390 ? 390 : 560);
    if (width === 390) assert.deepEqual([r.y + r.height, Math.round(r.height)], [height, Math.round(height * .92)]);
    else assert.deepEqual([r.x, r.y, r.height], [width - 572, 12, height - 24]);
    await conferir();
    await p.evaluate(() => EstudioGaveta.abrir({ titulo: "Outro Pedido", etapa: 0, corpo: "Outra consulta" }));
    assert.equal(await gaveta.getAttribute("data-tamanho"), "largo");
    assert.equal(await gaveta.locator("#findPerson").count(), 0);
    await conferir();
    await sair();
    await p.click('[data-goal="localizar"]');
    await gaveta.locator("#pickList button").waitFor();
    assert.equal(await gaveta.locator("#findPerson").inputValue(), "Marina");
    assert.equal(await gaveta.locator('[aria-current="step"]').innerText(), "Escolher");
    await sair();
    await p.fill("#target", "");
    const casos = [
        ["goal:0", "Contatos", [quod]], ["goal:1", "Bens", ["pesquisa_previa_bens", "participacao_societaria"]],
        ["goal:2", "Dívidas e Protestos", ["protestos", "pgfn_devedores", "pge_sp_divida_ativa"]],
        ["goal:3", "Vínculos", ["participacao_societaria", "investigativa_cpf"]],
        ["goal:4", "Processos", [nacional]], ["goal:5", "Certidões", ["cnd_federal", "cndt"]],
    ];
    for (const [botao, titulo, chaves] of casos) {
        await selecionar(botao);
        assert.equal(await gaveta.locator("h2").innerText(), titulo);
        assert.deepEqual(await selecionadas(), chaves, botao);
        // Nos Processos, marcar a Busca Nacional desmarca os tribunais: a ida e volta não é neutra.
        if (botao !== "goal:4") await conferirTamanhoFixo(gaveta);
        assert.deepEqual(await selecionadas(), chaves, botao);
        // Falta o motivo, não os dados: só a UF dos bens e o nascimento da Certidão Federal seguram o botão.
        assert.equal(await gaveta.locator("#sendOrder").innerText(), {
            "goal:1": "Preencha o Estado da Consulta para Continuar", "goal:5": "Preencha a Data para Continuar",
        }[botao] || "Continuar");
        assert.match(await gaveta.locator(".pessoaEscolhida").innerText(), /Marina Teles Andrade/);
        await conferir();
        if (botao === "goal:0") {
            await conferirCor(opcao("investigativa_cpf").locator(".marca svg"), "var(--icone)");
            assert.match(await gaveta.innerText(), /Base Privada/);
            assert.match(await opcao("investigativa_cpf").innerText(), /E-mails e Parentes/);
            await opcao("pesquisa_previa_bens").click();
            await gaveta.locator("#alvo-0-uf:visible").waitFor();
            await gaveta.locator("#trocarPessoa").click();
            await gaveta.locator("#findPerson").waitFor();
            await conferir();
        }
        if (botao === "goal:1") {
            assert.ok(await opcao("historico_veicular").isDisabled());
            assert.match(await opcao("historico_veicular").innerText(), /Pausada/);
        }
        if (botao === "goal:5") {
            assert.equal(await gaveta.locator(".op:visible").count(), 6);
            await gaveta.locator("#maisFontes").click();
            assert.ok(await gaveta.locator(".op:visible").count() > 6);
            assert.ok(await opcao("certidao_trf3").isVisible());
            assert.equal(await opcao("certidao_tjms").count(), 0);
        }
        if (botao === "goal:4") {
            assert.match(await gaveta.innerText(), /Tribunais de SP/);
            await opcao(tribunal).click();
            await opcao("tjsp_esaj_segundo_grau").click();
            assert.deepEqual(await selecionadas(), [tribunal, "tjsp_esaj_segundo_grau"]);
            await opcao(nacional).click();
            assert.deepEqual(await selecionadas(), [nacional]);
            await gaveta.locator("#trocarEstado").selectOption("PR");
            await gaveta.getByText("Tribunais de PR").waitFor();
            assert.equal(await opcao(tribunal).count(), 0);
        }
        await sair();
    }
    sim.historico = true;
    await inicio();
    await selecionar("goal:0");
    assert.deepEqual(await selecionadas(), []);
    assert.match(await opcao(quod).innerText(), /Consultado em 21\/12/);
    assert.match(await gaveta.locator(".jaTem a").getAttribute("href"), /^\/app\/consulta\/lote\/\d+\?fonte=cadastro_quod/);
    await sair();
    sim.historico = false;
    sim.nacional = false;
    await mudou();
    await selecionar("goal:4");
    assert.equal(await opcao(nacional).count(), 0);
    assert.deepEqual(await selecionadas(), []);
    await sair();
    sim.nacional = true;
    await mudou();
    assert.equal(cotacoes.length, 0);
    assert.equal(pedidos.length, 0);
    const gravacoes = () => calls.filter(c => c.path === base + "/pessoas" || (c.path === base + "/consultas/alvos" && !c.body.previa));
    await p.click('[data-goal="processos"]');
    await gaveta.locator("#findPerson").fill(dados.resolver.documento);
    await gaveta.getByText("Abrir com o dado informado.").click();
    await usarAlvo(p, "", "Usar na Consulta");
    await gaveta.locator("#nomeCadastro").fill("Ana Lima");
    await gaveta.locator("#manual").click();
    await gaveta.getByText("Tribunais Avulsos").waitFor();
    assert.equal(await gaveta.locator("#nomeCadastro").inputValue(), "Ana Lima");
    assert.deepEqual(await selecionadas(), []);
    await sair();
    await p.click('[data-goal="localizar"]');
    const campo = gaveta.locator("#findPerson");
    await campo.fill("11144477736");
    await gaveta.getByText("Confira os dígitos do documento.").waitFor();
    await campo.fill(dados.resolver.documento);
    await gaveta.getByText("Abrir com o dado informado.").click();
    await usarAlvo(p, "", "Usar na Consulta");
    await gaveta.locator("#nomeCadastro").fill("Ana Lima");
    // O motivo já veio de Adicionar Alvo ou do último pedido: dá para trocar antes de pagar.
    await gaveta.getByRole("button", { name: "Trocar", exact: true }).last().click();
    await motivo();
    await gaveta.locator("#sendOrder:enabled").waitFor();
    const cotacao = cotacoes.at(-1);
    assert.equal(gravacoes().length, 0);
    assert.deepEqual(cotacao.dados_pf, [{ tipo_pessoa: "PF", documento: dados.resolver.documento, nome: "Ana Lima" }]);
    sim.lote = "novo";
    sim.falhar = true;
    await gaveta.locator("#sendOrder").click();
    await gaveta.getByText("Recuperar Pedido").click();
    await gaveta.locator(".rpPessoa").waitFor();
    assert.equal(pedidos.length, 2);
    assert.deepEqual(pedidos[0], pedidos[1]);
    assert.deepEqual(pedidos[1].participante_ids, [dados.resolver.id]);
    assert.equal(pedidos[1].dados_pf[0].id, dados.resolver.id);
    assert.equal(pedidos[1].dados_pf[0].tipo, "participante");
    assert.deepEqual(gravacoes().map(c => c.body), [{
        previa: false, pessoas: [{ id: 990, documento: dados.resolver.documento, nome: "Ana Lima" }], finalidade: "Cobrança de Dívida",
    }]);
    await sair();

    sim.uf = false;
    await inicio();
    for (const lote of ["zero", "localizar"]) {
        await selecionar("goal:4");
        assert.match(await gaveta.locator("#rodapeDescoberta .rodapePreco #descobrir").innerText(), /9,90/);
        const antes = pedidos.length;
        // O preço novo aparece no botão de Justificar antes de qualquer envio.
        if (lote === "zero") sim.cotacao = { ...dados.precos[quod], custo_total_reais: 8.9 };
        await gaveta.locator("#descobrir").click();
        assert.equal(await gaveta.locator("#resumoPedido b").innerText(), "1 Consulta");
        await motivo();
        await gaveta.locator("#sendOrder:enabled").waitFor();
        assert.match(await gaveta.locator("#sendOrder").innerText(), lote === "zero" ? /^Descobrir o Estado, R\$\s8,90$/ : /^Descobrir o Estado, R\$\s9,90$/);
        assert.equal(pedidos.length, antes);
        sim.lote = lote;
        await gaveta.locator("#sendOrder").click();
        if (lote === "zero") {
            await gaveta.getByText("A Quod não trouxe um endereço com estado.").waitFor();
            await gaveta.locator("#manual").click();
            await gaveta.getByText("Tribunais Avulsos").waitFor();
            assert.equal(await gaveta.locator(".op:visible").count(), 6);
        } else {
            await gaveta.getByText("Tribunais de SP").waitFor();
            assert.ok(await opcao(tribunal).isVisible());
        }
        assert.deepEqual(pedidos.at(-1).fontes, [quod]);
        if (lote === "zero") assert.equal(pedidos.at(-1).total_confirmado, 8.9);
        delete sim.cotacao;
        assert.equal(pedidos.at(-1).finalidade_sensivel, "Cobrança de Dívida");
        assert.equal(await gaveta.locator("#motivoCaso").innerText(), "Motivo da Consulta\nCobrança de Dívida\nTrocar");
        assert.equal(await gaveta.locator(".etapas li").count(), 3);
        await conferir();
        await sair();
    }
    sim.uf = true;
    await inicio();
    const enviar = async () => {
        await motivo();
        await gaveta.locator("#sendOrder:enabled").click();
        await gaveta.locator('.etapas [aria-current="step"]:text("Consultando"), .rpPessoa, .resultadoFamilia, .resumo').first().waitFor();
    };
    const resultado = async () => {
        const lote = dados.lotes[sim.lote];
        await abrirFamilia(p, gaveta, lote.final.consulta_lote_id, lote.final.rede.alvos[0].fontes[0].chave);
        assert.equal(await gaveta.locator(".corpo .resultadoCompleto").getAttribute("href"), "#consulta/" + lote.pagina.match(/lote\/(\d+)/)[1]);
        assert.equal(await gaveta.locator(".pe a").getAttribute("href"), "#perfil/" + marina.id);
        assert.equal(await gaveta.locator(".pe a").innerText(), "Abrir na Ficha");
        // O Próximo Passo também fica no rodapé; a ação fixa continua sendo a Nova Consulta.
        assert.equal(await gaveta.locator(".pe button.grande").innerText(), "Nova Consulta");
        assert.equal(await gaveta.evaluate(d => d.getAnimations({ subtree: true }).length), 0);
        await conferir();
    };
    // A pílula retoma um lote já registrado, sem repetir a cotação nem o envio.
    const retomar = async (chave, familia = "processos") => {
        sim.lote = chave;
        const localizar = familia === "localizar";
        const lote = dados.lotes[chave].final;
        await p.evaluate(info => sessionStorage.setItem("estudio:lote:test:" + info.id, JSON.stringify({
            ...info, inicio: Date.now() - 20000,
        })), {
            id: lote.consulta_lote_id, titulo: localizar ? "Contatos" : "Processos",
            simbolo: localizar ? "pin" : "processo", pessoaId: marina.id, familia,
            nacional: chave === "zeroProcessos", fontes: lote.rede.alvos[0].fontes.map(f => f.nome),
        });
        await p.evaluate(() => history.replaceState(null, "", "#inicio"));
        await p.reload();
        await p.locator('.pil[data-final="true"]').click();
        // Sem nenhuma resposta, a tela completa diz isso e não conclui que está limpo.
        if (chave === "soFalhas") {
            await gaveta.locator(".rpPessoa").waitFor();
            const conteudo = await gaveta.innerText();
            assert.match(conteudo, /Sem Resposta/);
            assert.doesNotMatch(conteudo, /Nada de Atenção|Nada Consta|0 Processos/);
            return conferir();
        }
        await resultado();
    };
    const abrirTodos = async (nome, tipo, n) => {
        const artigos = gaveta.locator(`[data-grupo="${tipo}"] [data-item]`);
        assert.equal(await artigos.count(), 3);
        await gaveta.getByRole("button", { name: "Ver os " + n + " " + nome }).click();
        assert.equal(await artigos.count(), n);
        await conferir();
        return artigos;
    };

    // O Consultando da Quod não antecipa números, datas ou locais.
    sim.lote = "localizar";
    sim.pendente = true;
    await selecionar("goal:0");
    await enviar();
    await gaveta.locator(".mapaConsulta").waitFor();
    assert.doesNotMatch(await gaveta.locator(".corpo").innerText(), /\d|Campinas|Curitiba|Santos/);
    assert.equal(await gaveta.locator(".mapaConsulta .pino").count(), 0);
    assert.equal(await gaveta.evaluate(d => d.getAnimations({ subtree: true }).length), 0);
    await conferir();
    sim.pendente = false;
    await resultado();
    assert.match(await gaveta.locator(".cabResultado").innerText(), /4 Endereços e 4 Telefones/);
    assert.deepEqual(await conferirCaixa(gaveta), [], "localizar");
    const cidades = await gaveta.locator(".cidadesConsulta li").allInnerTexts();
    assert.equal(cidades.length, 3);
    assert.match(cidades.join(" "), /Curitiba[\s\S]*2018[\s\S]*Santos[\s\S]*2022[\s\S]*Campinas[\s\S]*2025 a 2026/);
    const primeiro = gaveta.locator(".contato").first();
    assert.match(await primeiro.innerText(), /Acácias[\s\S]*Visto em[\s\S]*18\/12\/2026/);
    await primeiro.getByRole("button", { name: "Copiar Endereço" }).click();
    assert.equal(await p.evaluate(() => window.copiado), dados.lotes.localizar.resultado.contatos[0].valor);
    if (process.env.ESTUDIO_CAPTURAS) { await primeiro.scrollIntoViewIfNeeded(); await p.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/resultado-endereco-${width}.png`, animations: "disabled" }); }
    await abrirTodos("Endereços", "endereco", 4);
    await abrirTodos("Telefones", "telefone", 4);
    sim.historico = true;
    await gaveta.getByText("Nova Consulta", { exact: true }).click();
    await gaveta.locator(".jaTem").waitFor();
    assert.match(await gaveta.locator(".pessoaEscolhida").innerText(), /Marina Teles Andrade/);
    assert.deepEqual(await selecionadas(), []);
    await sair();
    sim.historico = false;
    await retomar("muitos", "localizar");
    assert.match(await gaveta.locator(".cabResultado").innerText(), /40 Endereços e 4 Telefones/);
    const enderecos = await abrirTodos("Endereços", "endereco", 40);
    assert.match(await enderecos.last().innerText(), /Sem data[\s\S]*Base Privada/);
    assert.equal(await gaveta.locator(".cidadesConsulta li").count(), 3);
    assert.equal(await gaveta.locator('[data-grupo="email"] .contato').count(), 1);
    await sair();
    await retomar("zero", "localizar");
    assert.match(await gaveta.innerText(), /Nada Consta[\s\S]*Quod[\s\S]*21\/12\/2026/);
    assert.equal(await gaveta.locator(".cidadesConsulta, .cartaoResultado").count(), 0);
    await sair();

    sim.lote = "processos";
    sim.pendente = true;
    await selecionar("goal:4");
    await enviar();
    await gaveta.locator(".feitas b", { hasText: "3 de 6" }).waitFor();
    assert.equal(pedidos.at(-1).pedido_busca, undefined);
    assert.deepEqual(pedidos.at(-1).fontes, [nacional]);
    assert.equal(await gaveta.locator(".fontes").count(), 0);
    const cenaProcessos = gaveta.locator(".esperaTribunais");
    assert.equal(await cenaProcessos.getAttribute("aria-busy"), "false");
    assert.equal(await cenaProcessos.locator(".pilhaTribunais li").count(), 3);
    assert.equal(await cenaProcessos.locator('[data-estado="processo"]').count(), 2);
    assert.equal(await gaveta.locator(".totalTribunais b").innerText(),
        dados.lotes.processos.andamento.resumo.processos + " Processos");
    await conferir();
    await sair();
    await p.locator('.pil[data-final="false"]').click();
    await gaveta.locator(".feitas b", { hasText: "3 de 6" }).waitFor();
    sim.pendente = false;
    await resultado();
    const detalhe = base + "/consultas/lote/" + dados.lotes.processos.final.consulta_lote_id;
    // Duas no acompanhamento. A terceira é a tela da família, aberta pela fonte.
    assert.equal(calls.filter(c => c.path === detalhe).length, 3);
    // Mede os inícios no navegador. O interceptador do Playwright pode receber os pedidos com atrasos diferentes.
    const leituras = await p.evaluate(path => performance.getEntriesByName(new URL(path, location.href).href, "resource")
        .map(r => r.startTime), detalhe);
    assert.equal(leituras.length, 3);
    assert.ok(leituras[1] - leituras[0] >= 4950);
    assert.match(await gaveta.locator(".cabResultado").innerText(), /60 Processos[\s\S]*2 Tribunais com Processo/);
    assert.deepEqual(await conferirCaixa(gaveta), [], "processos");
    assert.match(await gaveta.locator(".notaResultado.aviso").innerText(), /1 consulta falhou[\s\S]*TJSP 2º Grau/);
    assert.doesNotMatch(await gaveta.innerText(), /Autora|Como ré|Movimentação|Nada Consta|Valor/);
    const processos = await abrirTodos("Processos", "processo", 60);
    assert.deepEqual(await processos.first().locator("dt").allInnerTexts(),
        ["Número do Processo", "Tribunal", "Grau", "Classe", "Assunto", "Órgão", "Distribuição"]);
    assert.equal(await processos.first().locator("dd").first().innerText(), dados.lotes.processos.resultado.processos[0].numero);
    await sair();

    sim.lote = "avulsos";
    sim.pendente = true;
    await selecionar("goal:4");
    await opcao(tribunal).click();
    await enviar();
    assert.ok(pedidos.at(-1).pedido_busca);
    assert.deepEqual(pedidos.at(-1).fontes, [tribunal]);
    const umTribunal = gaveta.locator('.passo[data-tela="processando:processos"]');
    await umTribunal.waitFor();
    assert.equal(await umTribunal.locator("h3").first().innerText(), "Processos");
    assert.equal(await gaveta.locator(".fontes").count(), 0);
    sim.pendente = false;
    await resultado();
    assert.match(await gaveta.locator(".cabResultado").innerText(), /5 Processos/);
    await sair();
    for (const chave of ["soFalhas", "inconclusivo", "zeroProcessos"]) {
        await retomar(chave);
        if (chave === "soFalhas") {
            await sair();
            continue;
        }
        const conteudo = await gaveta.locator(".resultadoFamilia").innerText();
        if (chave === "zeroProcessos") assert.match(conteudo, /Nada Consta[\s\S]*TJSP[\s\S]*21\/12\/2026/);
        else {
            assert.doesNotMatch(conteudo, /Nada Consta|0 Processos/);
            assert.match(conteudo, /sem conclusão/);
        }
        await sair();
    }
    sim.erroDetalhe = true;
    sim.lote = "localizar";
    await selecionar("goal:0");
    await enviar();
    // A falha no detalhe do lote não impede a tela por pessoa, que tem leitura própria.
    await gaveta.locator(".rpPessoa").waitFor();
    assert.equal(await gaveta.locator(".resultadoFamilia").count(), 0);
    assert.equal(await p.evaluate(() => location.hash), "#consulta/" + dados.lotes.localizar.pagina.match(/lote\/(\d+)/)[1]);
    await sair();
    await conferirEscolher({ p, width, height, sim, gaveta, motivo, sair, conferir, pedidos, cotacoes });
    assert.equal(calls.some(c => c.path.includes("identidade")), false);
    await p.close();
    console.log("Famílias do Início, documento novo, descoberta de estado e resultados do lote", width, "OK");
}
try {
    for (const width of larguras([1440, 390])) await cenario(width);
    assert.deepEqual(erros, []);
} finally {
    await browser.close();
}
