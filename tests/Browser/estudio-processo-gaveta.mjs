import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")).replace(/{{.*?}}/g, "test");
const p = { id: 4, nome: "Prado Comércio", documento: "11222333000181", tipo_pessoa: "PJ" };
const dia = atras => new Date(Date.now() - atras * 86400000).toISOString().slice(0, 10);
const cnj = i => String(5000000 + i) + "0020258130024";
const processos = Array.from({ length: 30 }, (_, i) => {
    const cheio = i < 20;
    return { id: cnj(i), cnj: i === 29 ? null : cnj(i), numero: `${5000000 + i}-00.2025.8.13.0024`, fonte: "tjmg_eproc_primeiro_grau", tribunal: "TJMG", lado: i % 3 ? "re" : "autora",
        detalhado: cheio, classe: cheio ? (i % 2 ? "Execução de Título Extrajudicial" : "PROCEDIMENTO COMUM CÍVEL") : null, assunto: cheio ? "Rescisão do contrato e devolução do dinheiro" : null,
        vara: cheio ? "3ª Vara Cível de Belo Horizonte" : null, juiz: cheio && i % 2 ? "Helena Modelo" : null, contra: i % 4 ? "Construtora Modelo de Empreendimentos Imobiliários Ltda" : "Ana Lemos",
        contrapartes: [i % 4 ? "Construtora Modelo de Empreendimentos Imobiliários Ltda" : "Ana Lemos"], partes: null, valor: cheio && i !== 1 ? 900000.55 - i * 1000 : null, distribuido_em: cheio ? dia(800 + i) : null, ato_em: cheio ? dia(i < 5 ? 3 : 400) : null,
        ato: cheio ? "Decorrido o prazo da parte autora para manifestação" : null, ativo: cheio ? i % 5 !== 0 : null,
        url: "/app/consulta/lote/3?fonte=tjmg_eproc_primeiro_grau", carteira: i === 2 ? { id: 77, monitorado: true, lido: true } : null };
});
const grupos = { ativos: x => x.ativo, recentes: x => x.ato_em >= dia(30), parados: x => x.ativo && x.ato_em && x.ato_em <= dia(365), mesmo_nome: x => x.contra !== "Ana Lemos" };
function responder(pedido) {
    const dentro = processos.filter(x => !pedido.lado || x.lado === pedido.lado), n = f => dentro.filter(f).length;
    const lista = dentro.filter(x => (!pedido.filtro || grupos[pedido.filtro](x)) && (!pedido.filtro_lado || x.lado === pedido.filtro_lado)
        && (!pedido.busca || JSON.stringify(x).toLowerCase().includes(pedido.busca.toLowerCase())));
    lista.sort((a, b) => b.detalhado - a.detalhado || (b.valor ?? -1) - (a.valor ?? -1));
    const fim = Math.max(pedido.inicio + 12, 12 * Math.ceil((lista.findIndex(x => x.cnj && x.cnj === pedido.ate) + 1) / 12));
    return { total: dentro.length, publicado: pedido.lado ? null : 42, achados: lista.length, detalhados: lista.filter(x => x.detalhado).length,
        contagens: { ativos: n(x => x.ativo), re: n(x => x.lado === "re"), autora: n(x => x.lado === "autora"), sem_lado: 0, tribunais: [{ nome: "TJMG", n: dentro.length }] },
        resumo: { recentes: n(grupos.recentes), parados: n(grupos.parados), mesmo_nome: { nome: "Construtora Modelo", n: n(grupos.mesmo_nome) }, detalhados: n(x => x.detalhado) },
        inicio: pedido.inicio, itens: lista.slice(pedido.inicio, fim) };
}
const lado = { total: 30, re: 20, autora: 10, sem_lado: 0, ativos: 16 };
const leitura = { respostas: { processos: "É parte ré em 20 de 30 processos." }, menu: { processos: { texto: "Ré em 20 Processos", atencao: true } }, perguntas: {}, passos: [], identidade: null, vinculos: null, bens: null,
    dividas: null, credito: null, certidoes: null, integridade: null, historico: null, fontes: null,
    processos: { ...lado, valor_re_ativos: null, sem_uf: [], ufs: { MG: { estado: "tem", consultado_em: "30/12/2026", ...lado,
        tribunais: [{ chave: "tjmg_eproc_primeiro_grau", nome: "TJMG", url: "/app/consulta/lote/3?fonte=tjmg_eproc_primeiro_grau", ...lado }] } } } };
const historico = [{ chave: "tjmg_eproc_primeiro_grau", origem: "TJMG", estado: "Consultado", indicador: { estado: "irregular", label: "30 Processos" }, detalhes_url: "/app/consulta/lote/3?fonte=tjmg_eproc_primeiro_grau" }];
const semProcesso = [["trf3_pje_primeiro_grau", "TRF3, 1º Grau"], ["trf3_pje_segundo_grau", "TRF3, 2º Grau"], ["trf6_eproc_processos", "TRF6, 1º Grau"]];
for (const [chave, origem] of semProcesso) historico.push({ chave, origem, estado: "Consultado", consultado_em: "30/12/2026 10:00", indicador: { estado: "nao_encontrado", label: "Nada Consta" }, detalhes_url: "/app/consulta/lote/4?fonte=" + chave });
const nada = { total: 0, re: 0, autora: 0, sem_lado: 0, ativos: 0 };
leitura.processos.sem_uf.push({ chave: "trf3_pje_primeiro_grau", nome: "TRF3", url: "/app/consulta/lote/4?fonte=trf3_pje_primeiro_grau", ...nada }, { chave: "trf6_eproc_processos", nome: "TRF6", url: "/app/consulta/lote/4?fonte=trf6_eproc_processos", ...nada });
const marcas = { tjmg_eproc_primeiro_grau: { nome: "TJMG", logo: "/images/orgaos/tjmg.png" } };

for (const [width, height] of larguras([[1440, 900], [390, 844], [320, 700]])) for (const tema of temas(["claro", "escuro"])) {
    const browser = await chromium.launch();
    try {
        const contexto = await browser.newContext({ viewport: { width, height }, hasTouch: width < 600, reducedMotion: "reduce" });
        const page = await contexto.newPage(), onde = `${width} ${tema}`, erros = [], pedidos = [], cobrancas = [], consultas = [], lotes = [], vigilancias = [], dispensas = [];
        const desfechos = ["espera", "indisponivel", "espera", "concluido"];
        processos.forEach((x, i) => Object.assign(x, { carteira: i === 2 ? { id: 77, monitorado: true, lido: true } : null }, i === 20 && { detalhado: false, classe: null, valor: null, ativo: null }));
        page.setDefaultTimeout(10000);
        page.on("pageerror", e => erros.push(e.message));
        let recusar = false;
        await page.route("**/*", route => {
            const pedido = route.request(), { pathname, hostname } = new URL(pedido.url());
            if (hostname !== "localhost") return route.abort();
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
            if (pathname === `${base}/ficha/${p.id}`) return route.fulfill({ json: { p, marcas, origens: [], casos: [], dados: { situacao: "Regular", historico, leitura, informados: [], bens: [] } } });
            if (pathname === `${base}/perfil/${p.id}`) return route.fulfill({ json: { rede: { raiz: "alvo", nos: [{ ...p, id: "alvo", rotulo: p.nome, estado: "raiz" }], arestas: [] }, estado: {}, revisao: 0 } });
            if (pathname === `${base}/perfil/${p.id}/processos`) {
                pedidos.push(pedido.postDataJSON());
                return recusar ? route.fulfill({ status: 500, json: {} }) : route.fulfill({ json: responder(pedidos.at(-1)) });
            }
            if (pathname === "/app/processos/verificar-cobertura") return route.fulfill({ json: pedido.postDataJSON().numero === cnj(4)
                ? { coberto: false, motivo: "Ainda não acompanhamos este tribunal." }
                : { coberto: true, preco_verificacao: .4, preco_inicial: .4, monitoramento: { preco: .9, unidade: "mês" }, ja_monitorado: false, processo_id: null } });
            if (pathname === "/app/processos/consultar-numero") {
                consultas.push(pedido.postDataJSON());
                return route.fulfill({ json: { ok: true, processo_id: 91, preco: .4 } });
            }
            if (pathname === "/app/processos/status") {
                const passo = desfechos.shift(), x = processos[20];
                if (passo === "concluido") Object.assign(x, { detalhado: true, classe: "MONITÓRIA", valor: 1500, ativo: true, carteira: { id: 91, monitorado: false, lido: true } });
                return route.fulfill({ json: { etapas: ["Assinatura confirmada", "Consultando o tribunal", "Registrando movimentações"], processos: [{ id: 91, progresso: passo === "espera"
                    ? { etapa: 2, etapa_label: "Consultando o TJMG", concluido: false } : { etapa: 3, estado: passo, concluido: true, mensagem: passo === "concluido" ? null : "O TJMG não respondeu. O valor voltou ao seu saldo." } }] } });
            }
            if (pathname === "/app/processos/lote-cnj/conferir") {
                const numeros = pedido.postDataJSON().texto.split("\n");
                return route.fulfill({ json: { ok: true, itens: numeros.map(n => ({ numero: n, numero_formatado: n, grupo: n === cnj(4) ? "sem_cobertura" : "buscar", motivo: n === cnj(4) ? "Tribunal ainda não acompanhado" : null })),
                    custo_agora: numeros.length * .4, custo_mensal_estimado: numeros.length * .9, saldo_suficiente: true } });
            }
            if (pathname === "/app/processos/lote-cnj") {
                lotes.push(pedido.postDataJSON());
                const numeros = lotes.at(-1).texto.split("\n");
                for (const x of processos) if (numeros.includes(x.cnj)) x.carteira = { id: 100, monitorado: true, lido: false };
                return route.fulfill({ json: { ok: true, processo_ids: numeros.map((_, i) => 100 + i), falhas: [], pausados_saldo: 0, acompanhamento_url: "/app/processos/listas/5" } });
            }
            if (pathname === "/app/vigilancia/opcoes-acervo") return route.fulfill({ json: { habilitada: true, padrao: 7, cadencias: [{ dias: 7, rotulo: "toda semana" }, { dias: 30, rotulo: "todo mês" }],
                destinos: ["TJMG", "TJSP", "TRF6"].flatMap((sigla, i) => [1, 2].map(grau => ({ chave: ["8.13", "8.26", "4.06"][i] + "|" + grau, rotulo: `${sigla} · ${grau}º grau` }))) } });
            if (pathname === `${base}/consultas/alvos`) return route.fulfill({ json: { encontrados: [{ tipo: "participante", id: 12 }] } });
            if (pathname === "/app/vigilancia/previa") return route.fulfill({ json: { novas: 1, token: "previa", cadencia: "toda semana", primeiro_ciclo: 1.2, mensal_novo: 4.8, por_verificacao: true, saldo: 150,
                linhas: pedido.postDataJSON().destinos.map(destino => ({ destino, alvo: "participante:12", rotulo: "TJMG · 1º grau", estado: "nova", mensal: 4.8, por_verificacao: true })) } });
            if (pathname === "/app/vigilancia/lote") {
                vigilancias.push(pedido.postDataJSON());
                return route.fulfill({ json: { criadas: 1, ja_ativas: 0, falhas: [] } });
            }
            if (pathname === "/app/eventos-uso") {
                dispensas.push(...pedido.postDataJSON().eventos.filter(e => e.tipo === "sugestao_dispensada"));
                return route.fulfill({ json: {} });
            }
            if (pathname === base + "/alertas") return route.fulfill({ json: { total: 2, page: 1, pages: 1, contagens: { tudo: 2, processos: 2 }, rows: [2, 5].map(i => ({ id: i, familia: "processos", grupo: "hoje",
                titulo: "Andamento Novo " + i, apoio: "TJMG", icone: "processo", novo: true, acao: { rotulo: "Ver Trilha", href: "/app/processos/studio#trilha/" + (70 + i), processo: 70 + i } })) } });
            const direto = pathname.match(/^\/app\/processos\/studio\/(\d+)\/gaveta$/);
            if (direto) return route.fulfill({ json: { item: { ...processos[direto[1] - 70], url: null, carteira: { id: +direto[1], monitorado: true, lido: true } },
                acompanhamento: { prazo: { titulo: "Responder Intimação", data: dia(-5), hora: null }, responsavel: "Marina Modelo", anotacao: null, novidades: 1 } } });
            if (pathname === "/app/processos/monitorar") {
                cobrancas.push(pedido.postDataJSON());
                return route.fulfill({ json: { ok: true, processo_id: 88 } });
            }
            return route.fulfill({ json: pathname.startsWith(base + "/catalogo/")
                ? [{ chave: "busca_processual_nacional", nome: "Busca Nacional", estado: "disponivel", valor: 3, preco_label: "R$ 3,00" }] : {} });
        });
        await page.goto(`http://localhost${base}#perfil/${p.id}`);
        await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        if (tema === "escuro") await page.locator("#theme").evaluate(b => b.click());
        await page.locator('.pfMenu [data-pf-ir="processos"]').click();

        const g = page.getByRole("dialog"), linhas = g.locator(".pgLinha"), apoio = t => g.getByText(t, { exact: true }).first().waitFor();
        const foto = nome => process.env.FOTOS && page.screenshot({ path: `${process.env.FOTOS}/${nome}-${width}-${tema}.png` });
        const cabe = async parte => assert.deepEqual(await g.evaluate(el => [...el.querySelectorAll("*")].filter(n => n.checkVisibility() && !n.closest("svg, .odPilulas, .fqLeitor")
            && (n.getBoundingClientRect().right > el.getBoundingClientRect().right + 1 || n.getBoundingClientRect().left < el.getBoundingClientRect().left - 1)).map(n => n.className || n.tagName)), [], `${onde} ${parte}`);
        // Justiça consultada e sem processo também abre: a lista dos tribunais, a resposta de cada um e a volta.
        await page.locator('.pfSection[data-categoria="processos"] .fqLinha', { hasText: "Justiça Federal" }).click();
        await apoio("3 itens");
        assert.equal(await g.locator("[data-fq-indice]").count(), 3, `${onde}: um por tribunal e grau`);
        await cabe("justiça sem processo");
        await foto("justica");
        await g.locator("[data-fq-indice]").nth(2).click();
        await g.getByText("Esta fonte não apontou registro na data da consulta.").waitFor();
        await g.getByText("30/12/2026", { exact: true }).waitFor();
        await foto("justica-fonte");
        await g.getByRole("button", { name: "Voltar" }).click();
        await apoio("3 itens");
        await page.keyboard.press("Escape");
        await g.waitFor({ state: "hidden" });

        await page.locator('[data-fq-abre="lado-re"]').click();
        await linhas.first().waitFor();
        assert.deepEqual([pedidos[0].lado, pedidos[0].inicio, await linhas.count()], ["re", 0, 12], onde);
        assert.equal(await g.locator(".selo svg, .selo img").count() > 0, true, `${onde}: ícone no topo`);
        await apoio("20 Processos");
        assert.match(await linhas.first().innerText(), /^Procedimento Comum Cível/, `${onde}: sem maiúsculas do tribunal`);
        await cabe("lista");
        await foto("lista");
        const falta = g.locator("[data-fq-falta]");
        assert.equal(await falta.count(), 0, `${onde}: Falta Consultar só no fim da lista`);
        const alturas = await linhas.evaluateAll(els => els.map(el => Math.round(el.getBoundingClientRect().height)));
        assert.deepEqual([...new Set(alturas)], [84], `${onde}: linhas iguais`);

        // Resumo filtra e o segundo toque solta.
        const parados = g.getByRole("button", { name: /Parados Há 1 Ano/ });
        await parados.click();
        await page.waitForFunction(() => document.querySelector(".gaveta .pgLinha") && / de /.test(document.querySelector('.pgLista .fqLeitor').textContent));
        assert.equal(pedidos.at(-1).filtro, "parados");
        await parados.click();
        await apoio("20 Processos");
        assert.equal(pedidos.at(-1).filtro, undefined);
        await g.getByRole("searchbox").fill("nada disso");
        await g.getByText("Nenhum Processo Encontrado").waitFor();
        await g.getByRole("button", { name: "Limpar Filtros" }).click();
        await linhas.first().waitFor();

        // Andar, passar da página carregada e voltar ao mesmo lugar.
        await linhas.first().click();
        await apoio("Processo 1 de 20");
        await g.locator(".selo img").waitFor();
        await g.getByRole("button", { name: /Acompanhar Processo|Abrir/ }).or(g.getByRole("link", { name: "Abrir Processo" })).first().waitFor();
        await cabe("processo");
        await foto("processo");
        assert.equal(await g.getByRole("link", { name: "Abrir Processo" }).getAttribute("href"), "/app/processos/studio#trilha/77");
        await page.keyboard.press("ArrowRight");
        await apoio("Processo 2 de 20");
        await g.getByText("Ainda não acompanhamos este tribunal.").waitFor();
        for (let i = 3; i <= 14; i++) { await g.getByRole("button", { name: "Próximo" }).click(); await apoio(`Processo ${i} de 20`); }
        assert.equal(pedidos.at(-1).inicio, 12);
        await g.getByText("Detalhes Não Consultados").waitFor();
        await foto("sem-detalhes");
        await g.locator('[data-a="back"]').click();
        await linhas.first().waitFor();
        assert.equal(await linhas.count(), 20);

        // No fim da lista inteira, o que falta consultar. O toque abre a escolha, sem cobrar, e a volta traz a lista.
        await falta.scrollIntoViewIfNeeded();
        assert.match(await falta.innerText(), /Falta Consultar 1[\s\S]*Busca Nacional/);
        await cabe("falta consultar");
        await foto("falta");
        await falta.click();
        await linhas.first().waitFor({ state: "detached" });
        await foto("falta-escolha");
        await g.getByRole("button", { name: "Voltar" }).click();
        await linhas.first().waitFor();
        assert.deepEqual([await linhas.count(), cobrancas], [20, []]);

        // Só o segundo toque contrata, com o preço que o servidor mostrou.
        await linhas.nth(2).click();
        await g.getByRole("button", { name: /Acompanhar Processo/ }).click();
        assert.deepEqual(cobrancas, []);
        await cabe("confirmar");
        await foto("confirmar");
        await g.getByRole("button", { name: "Confirmar Acompanhamento" }).click();
        await g.getByText("Avisar de Processo Novo").waitFor();
        await cabe("próximo passo");
        await foto("proximo-passo");
        assert.deepEqual(cobrancas, [{ numero: cnj(5), preco_confirmado: .4, preco_monitoramento_confirmado: .9 }]);

        // Vigilância: o tribunal do processo já vem marcado e nada é contratado antes do aceite.
        await g.getByRole("button", { name: "Avisar de Processo Novo" }).click();
        await g.getByRole("button", { name: "TJMG · 1º grau" }).waitFor();
        assert.deepEqual(await g.locator('[data-pg-destino][aria-pressed="true"]').evaluateAll(els => els.map(el => el.dataset.pgDestino)), ["8.13|1"], onde);
        await cabe("onde vigiar");
        await foto("vigilancia");
        await g.getByRole("button", { name: "Conferir Valores" }).click();
        const ativar = g.getByRole("button", { name: "Ativar Vigilância" });
        await ativar.waitFor();
        assert.equal(await ativar.isDisabled(), true, `${onde}: sem aceite não ativa`);
        await cabe("conferir vigilância");
        await foto("vigilancia-conferir");
        await g.getByRole("checkbox").check();
        assert.deepEqual(vigilancias, []);
        await ativar.click();
        await g.getByText("Vigilância ativada.", { exact: false }).waitFor();
        assert.deepEqual(vigilancias, [{ alvos: ["participante:12"], destinos: ["8.13|1"], frequencia_dias: 7, previa_token: "previa", aceite: true }]);
        await g.locator('[data-a="back"]').click();
        await g.getByRole("button", { name: "Agora Não" }).click();
        await g.getByText("Avisar de Processo Novo").waitFor({ state: "detached" });
        assert.deepEqual(dispensas.map(d => [d.sugestao, d.alvo]), [["processos:avisar_processo_novo", "p:4"]]);
        await g.locator('[data-a="back"]').click();

        // Contra Quem leva o nome para Adicionar Alvo; quem escolhe a ficha é a pessoa.
        const contra = g.locator("[data-pg-contra]");
        assert.ok((await contra.boundingBox()).height >= 44, `${onde}: toque em Contra Quem`);
        const nome = (await contra.innerText()).trim();
        await contra.click();
        await page.waitForFunction(n => document.querySelector("#alvoValor")?.value === n, nome);
        // Com o motivo lembrado, o nome preenchido avança sozinho até Conferir: um Voltar leva a Quem, o outro ao processo.
        await g.locator('.etapas [aria-current="step"]', { hasText: "Conferir" }).waitFor();
        await foto("contra-quem");
        await g.locator('[data-a="back"]').click();
        await g.locator('.etapas [aria-current="step"]', { hasText: "Quem" }).waitFor();
        await g.locator('[data-a="back"]').click();
        await contra.waitFor();
        await g.getByRole("button", { name: "Fechar" }).click();

        // Só número e partes: a consulta avulsa falha com o valor de volta, repete e traz os detalhes.
        await page.locator('[data-fq-abre="lado-re"]').click();
        await linhas.first().waitFor();
        await g.getByRole("button", { name: "Ver Mais" }).click();
        await g.locator('[data-pg-item="13"]').click();
        await g.getByRole("button", { name: /Consultar Agora/ }).waitFor();
        await cabe("consultar");
        await foto("consultar");
        await g.getByRole("button", { name: /Consultar Agora/ }).click();
        await g.getByText("o valor volta ao saldo", { exact: false }).waitFor();
        assert.deepEqual(consultas, []);
        await g.getByRole("button", { name: "Confirmar Consulta" }).click();
        await g.getByText("Consultando o TJMG", { exact: false }).first().waitFor();
        await foto("espera");
        await g.getByText("O valor voltou ao seu saldo.", { exact: false }).waitFor();
        await foto("sem-resposta");
        await g.getByRole("button", { name: "Tentar de Novo" }).click();
        await g.getByRole("button", { name: "Confirmar Consulta" }).click();
        await g.getByRole("heading", { name: "Monitória" }).waitFor();
        assert.deepEqual(consultas, Array(2).fill({ numero: cnj(20), preco_confirmado: .4 }));
        await g.getByRole("link", { name: "Abrir Processo" }).waitFor();
        await g.getByRole("button", { name: /Acompanhar Processo/ }).waitFor();
        await cabe("consultado");
        await foto("consultado");

        // Vários: quem não tem cobertura fica fora e só o segundo toque contrata.
        await g.locator('[data-a="back"]').click();
        await g.getByRole("button", { name: "Escolher Vários" }).click();
        await g.getByText("Sem Cobertura").first().waitFor();
        assert.deepEqual([...new Set(await linhas.evaluateAll(els => els.map(el => Math.round(el.getBoundingClientRect().height))))], [84], `${onde}: linhas iguais na escolha`);
        await linhas.nth(2).click();
        await linhas.nth(3).click();
        await g.getByRole("button", { name: "Acompanhar 2" }).waitFor();
        await cabe("escolha");
        await foto("escolha");
        await g.getByRole("button", { name: "Acompanhar 2" }).click();
        await g.getByText("2 processos entram", { exact: false }).waitFor();
        assert.deepEqual(lotes, []);
        await foto("lote");
        await g.getByRole("button", { name: "Confirmar Acompanhamento" }).click();
        await g.getByRole("link", { name: "Ver Acompanhamento" }).waitFor();
        assert.equal(lotes.length, 1);
        await page.waitForFunction(() => getComputedStyle(document.querySelector(".gaveta .pgPe a")).opacity === "1" && !document.querySelector(".gaveta").getAnimations({ subtree: true }).some(a => a.playState === "running"));
        assert.notEqual(await g.getByRole("link", { name: "Ver Acompanhamento" }).evaluate(a => getComputedStyle(a).backgroundColor), "rgb(237, 241, 246)", `${onde}: botão em link não apaga com o mouse`);
        assert.match(lotes[0].pasta_nome, /^Processos de Prado/);
        await cabe("lote pronto");
        await foto("lote-pronto");
        await g.locator('[data-a="back"]').click();
        await linhas.first().waitFor();
        await g.getByRole("button", { name: "Fechar" }).click();

        recusar = true;
        await page.locator('[data-fq-abre="lado-autora"]').click();
        await g.getByRole("button", { name: "Tentar de Novo" }).waitFor();
        recusar = false;
        await g.getByRole("button", { name: "Tentar de Novo" }).click();
        await linhas.first().waitFor();
        await g.getByRole("button", { name: "Fechar" }).click();

        // Alertas: a mesma gaveta, andando só pelos processos da página.
        await page.evaluate(() => { location.hash = "#alertas"; });
        const alerta = page.locator("[data-alerta-processo]");
        await alerta.first().waitFor();
        assert.match(await alerta.first().textContent(), /Ver Processo/);
        await foto("alertas");
        await alerta.first().click();
        await g.getByText("Seu Acompanhamento").waitFor();
        await apoio("Processo 1 de 2");
        await g.getByText("em 5 dias", { exact: false }).waitFor();
        await cabe("alerta");
        await foto("alerta");
        await g.getByRole("button", { name: "Próximo" }).click();
        await apoio("Processo 2 de 2");
        assert.equal(await g.getByRole("link", { name: "Abrir Processo" }).getAttribute("href"), "/app/processos/studio#trilha/75");
        await g.getByRole("button", { name: "Fechar" }).click();
        assert.deepEqual(erros, [], onde);
        console.log("Gaveta de processo", onde, "OK");
    } finally { await browser.close(); }
}
