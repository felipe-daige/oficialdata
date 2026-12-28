import { componentes, conferirCor, paginaCasos, conferirGaveta, escaparGaveta, leituraMinima } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";
import { amostras } from "./estudio-amostras.mjs";

const exemplos = amostras();
const agora = new Date(process.env.ESTUDIO_AGORA ?? "2026-12-22T14:00:00-03:00");
const root = {
    id: "pf_demo",
    documento: "52998224725",
    rotulo: "Marina Teles Andrade",
    tipo_pessoa: "PF",
    estado: "raiz",
    nivel: 0,
};
const rede = { raiz: root.id, nos: [root], arestas: [] };
const caso = {
    id: 1,
    nome: root.rotulo,
    alvo_tipo: "documento",
    alvo_documento: root.documento,
};
function add(node, role, extra = {}) {
    const id = "info_" + rede.nos.length;
    rede.nos.push({ id, nivel: 1, ...node });
    rede.arestas.push({
        id: "edge_" + id,
        de: root.id,
        para: id,
        rotulo: role,
        fonte: "investigativa_cpf",
        ...extra,
    });
}
for (const [tipo, total] of [
    ["telefone", 7],
    ["email", 3],
    ["localizacao", 17],
]) {
    for (let i = 1; i <= total; i++) {
        const sub =
            tipo === "telefone"
                ? "(11) 90000-000" + i
                : tipo === "email"
                  ? "teste" + i + "@example.org"
                  : "Rua das Flores, " + i;
        add(
            {
                tipo_informacao: tipo,
                estado: "informacao",
                rotulo: tipo === "telefone" ? "Telefone" : tipo,
                sub,
            },
            tipo,
            i === total
                ? { fonte: "cadastro_quod", visto_em: "19/12/2026" }
                : {},
        );
    }
}
add({ tipo_pessoa: "PF", rotulo: "Helena Teles", sub: "Mãe" }, "Mãe", {
    vinculo: "parente_possivel",
    confianca_rotulo: "Indício",
});
add({ tipo_pessoa: "PJ", documento: "04252011000110", rotulo: "Atlas Comércio" }, "Presidente", {
    fonte: "cadastro",
});
add(
    { estado: "bem", rotulo: "ABC1D23", bem: { tipo_rotulo: "Veículo" } },
    "Proprietário",
);
add(
    {
        estado: "processo",
        rotulo: "Execução",
        meta: { Assunto: "Contrato", "Valor da causa": "R$ 100,00" },
    },
    "Autora",
);
rede.arestas.push({
    id: "compartilhado",
    de: "info_28",
    para: "info_7",
    rotulo: "Telefone",
    fonte: "investigativa_cpf",
});
const brand = {
    nome: "Receita Federal",
    logo: "/images/orgaos/receita-federal.svg",
};
const longAddress =
    "Rua das Flores, 17, Apto. 104, Jardim das Palmeiras · Campinas/SP · 13000-000";
Object.assign(rede.nos.find(n => n.sub === "Rua das Flores, 17"), {
    sub: longAddress, logradouro: "Rua das Flores", numero: "17", complemento: "Apto. 104",
    bairro: "Jardim das Palmeiras", cidade: "Campinas", uf: "SP", cep: "13000000",
});
const responses = {
    catalogo: [
        {
            chave: "cadastro_pf",
            nome: "Situação do CPF",
            grupo: "Cadastro",
            esfera: "Federal",
            marca: brand,
            url: "/consulta",
        },
        {
            chave: "cadastro_quod",
            preco_label: "27/150 especiais usadas no mês",
            valor: 9.90, cota: { eixo: "especiais", usado: 27, limite: 150, restante: 123, quando: "no mês", cheia: false },
            nome: "Endereços e telefones",
            grupo: "Contatos",
            esfera: "Privada",
            marca: { nome: "Quod", logo: "/images/orgaos/quod-estudio.png" },
            url: "/quod",
        },
        {
            chave: "protestos",
            preco_label: "12/175 usadas hoje, exige 2 por alvo",
            cota: { usado: 12, limite: 175, quando: "hoje", cheia: false, peso: 2 },
            nome: "Protestos",
            grupo: "Dívidas",
            esfera: "Nacional",
            marca: { nome: "Cenprot", logo: "/images/orgaos/cenprot.png" },
            url: "/protestos",
        },
        {
            chave: "pgfn",
            preco_label: "A partir de R$ 125,00",
            nome: "Dívida ativa",
            grupo: "Dívidas",
            esfera: "Federal",
            marca: { nome: "PGFN", logo: "/images/orgaos/mini/pgfn.webp" },
            url: "/pgfn",
        },
        {
            chave: "tjsp",
            nome: "Processos estaduais",
            grupo: "Justiça",
            esfera: "Estadual",
            marca: { nome: "TJSP", logo: "/images/orgaos/tjsp.png" },
            url: "/tjsp",
        },
    ],

    lista: {
        casos: [
            { ...caso, ficha_id: 1, nome: "Cobrança", nome_ficha: root.rotulo, tarefa: "Revisar documentos" },
            { id: 42, nome: "Busca por placa", alvo_tipo: "placa", placa: "ABC1D23" },
            { id: 43, nome: "Busca por nome", alvo_tipo: "nome", alvo_nome: "LETÍCIA ALMEIDA DE OLIVEIRA NASCIMENTO", alvo_documento: null },
            { id: 44, nome: "Fornecedor", alvo_tipo: "documento", alvo_nome: "companhia BRASILEIRA DE serviços e comércio ltda", alvo_documento: "04252011000110" },
            { id: 45, nome: "Empresa", alvo_tipo: "razao_social", alvo_nome: "Comércio e Indústria Ltda", alvo_documento: null },
            { ...caso, id: 46, alvo_documento: "12345678909", telefone: "11987654321" },
        ],
    },
    emolumentos: {
        SP: {
            previa: 7.62,
            medido_em: "2026-09-25",
            municipios: { CAMPINAS: { visualizacao: 23.39, certidao: 78.01 } },
        },
    },
    caso: {
        ...caso,
        rede,
        pessoas: { pf_demo: 1, info_28: 2 },
        layout: {},
        pistas: [
            {
                meio: "info_7",
                pessoas: ["pf_demo", "info_28"],
                outros_casos: [
                    { id: 42, nome: "Caso Horizonte", observado: "2026-12-18" },
                ],
            },
        ],
        historico: [
            {
                data: "2026-12-15",
                registro: {
                    de: "Pessoa exemplo",
                    rotulo: "Telefone",
                    para: "(11) 90000-0000",
                },
            },
        ],
    },
    ficha: {
        p: { nome: root.rotulo, documento: root.documento },
        dados: {
            situacao: "Regular",
            obito: "Sem registro de óbito",
            identidade: [{ label: "Nascimento", valor: "01/01/1980" }],
            renda: "R$ 100",
            historico: [
                {
                    chave: "cadastro_pf",
                    origem: "Certidão federal",
                    consultado_em: "17/12/2026",
                    estado: "Consultado",
                    resultado_rotulo: "Consulta negativa",
                    detalhes_url: "/app/consulta/lote/21?fonte=cadastro_pf",
                    comprovante_url: "/pdf",
                },
            ],
        },
        marcas: { cadastro_pf: brand },
        origens: [
            {
                nome: "Caso de exemplo",
                investigacao_id: 1,
                fonte: "Busca direta",
                papel: "Alvo",
                created_at: "2026-12-18",
            },
            {
                lote: 21,
                fonte: "cadastro_pf",
                papel: "Consultado",
                created_at: "2026-12-17",
            },
            {
                nome: "Caso Horizonte",
                investigacao_id: 42,
                partida: "Empresa exemplo",
                partida_doc: "123",
                fonte: "investigativa_cpf",
                papel: "Vínculo",
                created_at: "2026-12-15",
            },
        ],
    },
};
for (const item of responses.lista.casos) item.updated_at = "2026-12-19T15:00:00Z";
responses.ficha.p.id = 1;
responses.ficha.dados.resumo = { idade: 42 };
responses.lista.paginas = 3;
responses.lista.pessoas = [
    { ...responses.ficha.p, papel: "Alvo", fonte: "Busca direta", origens: 3 },
    { id: 2, documento: "04252011000110", nome: "EMPRESA exemplo LTDA", papel: "Alvo", fonte: "Consulta 2" },
    { id: 3, documento: "11144477735", nome: "Bia Teste", papel: "Proprietário", fonte: "confirmacao_veicular" },
    { id: 4, documento: "12345678909", nome: "Caio Teste", papel: "Titular indicado", fonte: "titular_telefone" },
];
// Alinha o catálogo do Pest à conta simulada no menu e no catálogo do perfil.
const { cota: cotaQuod, preco_label: precoQuod } = responses.catalogo.find(fonte => fonte.chave === "cadastro_quod");
const catalogoFicha = exemplos.catalogoFicha.map(fonte => fonte.chave === "cadastro_quod"
    ? { ...fonte, cota: cotaQuod, preco_label: precoQuod }
    : fonte);
responses.sincronizar = { mais: false };
responses.perfil = {
    marcas: {
        cadastro_quod: { nome: "Quod", logo: "/images/orgaos/quod-estudio.png" },
    },
    rede: {
        ...rede,
        // Compartilhar um telefone não estabelece parentesco.
        nos: [...rede.nos.map(n => {
            if (n.id === "info_1") return { ...n, sub: "(11) 3000-1111" };
            if (n.id === "info_2") return { ...n, sub: "(11) 9****-0002" };
            return n;
        }), { id: "bia", tipo_pessoa: "PF", rotulo: "Bia Nunes" }],
        arestas: [...rede.arestas, { de: "bia", para: "info_1", rotulo: "Telefone", fonte: "investigativa_cpf" }],
    },
    pessoas: responses.caso.pessoas,
    estado: {},
    revisao: 0,
    caso: 1,
};
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
});
try {
    for (const width of [320, 390, 820, 1440]) {
        const p = await browser.newPage({
            viewport: { width, height: width === 320 ? 690 : width === 390 ? 844 : 900 },
            hasTouch: width <= 820,
            timezoneId: "America/Sao_Paulo",
        });
        await p.clock.setFixedTime(agora);
        p.setDefaultTimeout(12000);
        const errors = [];
        p.on("pageerror", (err) => errors.push(err.message));
        let stored;
        const log = [];
        const registrations = [];
        await p.route("**/*", (route) => {
            const { pathname: path, searchParams } = new URL(route.request().url());
            if (/^\/(css|js|images|binary_files)\//.test(path))
                return route.fulfill({ path: "public" + path });
            if (path.endsWith("estudio"))
                return route.fulfill({
                    contentType: "text/html",
                    body: componentes(readFileSync(
                        "resources/views/autenticado/investigacao/estudio.blade.php",
                        "utf8",
                    ))
                        .replace(/{{.*?}}/g, "test"),
                });
            if (
                path.endsWith("/perfil/1") &&
                route.request().method() === "PUT"
            ) {
                stored = route.request().postDataJSON();
                if (stored.desfazer) log.shift();
                if (stored.tentativa)
                    log.unshift({
                        contato: stored.tentativa,
                        antes: log[0]?.estado || null,
                        estado: stored.marcas[stored.tentativa],
                        em: "2026-12-19T14:00:00Z",
                    });
                return route.fulfill({
                    json: { revisao: stored.revisao + 1, tentativas: log },
                });
            }
            if (path.endsWith("/caso/42") || path.endsWith("/resumo/42") || path.endsWith("/resumo/42/ligacoes")) {
                const seed = { id: "placa_demo", rotulo: "ABC1D23", estado: "incompleto", nivel: 0, raiz_provisoria: true, documento: null, tipo_pessoa: "PF", sub: "Placa sem titular conhecido" };
                return route.fulfill({ json: {
                    ...responses.lista.casos[1], rede: { raiz: seed.id, nos: [seed], arestas: [] },
                    pessoas: [], fichas: [], pistas: [], historico: [], layout: {}, revisao: 0,
                } });
            }
            if (path.endsWith("/lista") && searchParams.get("modo") === "lista" && searchParams.get("q") === "529.982.247-25")
                return route.fulfill({ json: { pessoas: [], paginas: 1 } });
            if (path.endsWith("/lista") && searchParams.get("modo") === "seletor" && searchParams.get("q") === root.documento)
                return route.fulfill({ json: { pessoas: [], paginas: 1 } });
            // Prévia da gaveta única sem busca paga disponível: o nome fica para digitar.
            if (path === "/app/investigacao/estudio/alvos/previa")
                return route.fulfill({ json: { existente: null, identidade: { disponivel: false }, empresa: null, busca: { disponivel: false } } });
            if (path === "/app/investigacao/estudio/alvos" && route.request().method() === "POST") {
                const data = route.request().postDataJSON();
                registrations.push(data);
                if (data.nome === "Inválido")
                    return route.fulfill({ status: 422, json: { errors: { documento: ["Confira o documento."] } } });
                return route.fulfill({ status: 201, json: { id: 1, criada: true } });
            }
            if (path === "/app/investigacao/estudio/consultas/alvos" && route.request().method() === "POST") {
                const { previa } = route.request().postDataJSON();
                return route.fulfill({ json: previa ? exemplos.alvos : exemplos.confirmada });
            }
            if (path.endsWith("/catalogo/1") && searchParams.has("familias"))
                return route.fulfill({ json: p.url().includes("#perfil/") ? responses.catalogo : catalogoFicha });
            if (path.endsWith("/consultas") && searchParams.get("modo") === "familias")
                return route.fulfill({ json: exemplos.catalogo[searchParams.get("tipo_pessoa")] });
            if (path.endsWith("/consultas"))
                return route.fulfill({ json: { itens: Array.from({ length: 16 }, (_, i) => ({
                    chave: "fonte_" + i, nome: "Consulta " + i, grupo: "Cadastro",
                    estado: "disponivel", marca: { nome: "Exemplo" }, valor: 2,
                    tipos: ["PF", "PJ"], pf: [], requisitos: [],
                })) } });
            if (path.endsWith("/consultas/fichas"))
                return route.fulfill({ json: { pessoas: [{ id: 1, nome: root.rotulo, documento: root.documento, historico: [] }] } });
            if (path.endsWith("/consultas/historico"))
                return route.fulfill({ json: { itens: [], paginas: 1 } });
            if (path.endsWith("/lista") && searchParams.get("modo") === "casos")
                return route.fulfill({ json: paginaCasos(responses.lista.casos, searchParams) });
            if (path.endsWith("/resumo/1"))
                return route.fulfill({ json: { id: 1, nome: caso.nome, layout: {}, revisao: 0, fichas: [responses.ficha.p],
                    leitura: leituraMinima(responses.ficha.p) } });
            if (path.endsWith("/resumo/1/ligacoes"))
                return route.fulfill({ json: { ...responses.caso, fichas: [responses.ficha.p] } });
            if (path.endsWith("/estudio/inicio")) {
                const recentes = responses.lista.casos.slice(0, 3).map(c => ({ ...c, estado: "Em Andamento" }));
                return route.fulfill({ json: { casos: recentes, voltar: recentes, mudancas: [], atalhos: {} } });
            }
            const data = responses[path.split("/")[4]];
            return data ? route.fulfill({ json: data }) : route.abort();
        });
        await p.addInitScript(() =>
            Object.defineProperty(navigator, "clipboard", {
                value: {
                    writeText: async (text) => {
                        window.lastCopy = text;
                    },
                },
            }),
        );
        await p.goto("http://localhost/app/investigacao/estudio");
        await p.waitForSelector(".goals");
        // No celular o Início mostra a busca, os atalhos e o que mudou, sem Continuar de Onde Parou.
        const resumos = width > 760;
        const recentes = () => p.locator("#recent a").first().waitFor({ state: resumos ? "visible" : "attached" });
        const plan = p.locator("#rail .studioPlan");
        assert.equal(await plan.locator(".studioTotal").textContent(), "228 de 333");
        const act = (key) => p.click('[data-act="' + key + '"]');
        const linhasCasos = p.locator("tr[data-caso]");
        const buscarCaso = async q => {
            const resposta = p.waitForResponse(r => {
                const url = new URL(r.url());
                return url.pathname.endsWith("/lista") && url.searchParams.get("modo") === "casos" &&
                    url.searchParams.get("q") === q;
            });
            await p.fill("#caseSearch", q);
            await resposta;
            await p.waitForSelector("#results:not([aria-busy]) .casoNome");
        };
        // Os destinos da linha ficam na prévia do ⋯.
        const previaDe = id => p.locator(`tr[data-previa="${id}"]`);
        const abrirPrevia = async id => {
            if (!await previaDe(id).count()) await p.click(`tr[data-caso="${id}"] .casoMais`);
        };
        const verQuadro = async id => {
            await abrirPrevia(id);
            await previaDe(id).locator(".casoQuadro").click();
        };
        const fecharGaveta = async () => {
            await p.click('dialog.gaveta[open] [data-a="close"]');
            await p.waitForSelector("dialog.gaveta[open]", { state: "detached" });
        };
        const navigateRail = async (destination, trigger = "#menu") => {
            const link = '#routes a[href="#' + destination + '"]';
            if (width <= 820) {
                await p.tap(trigger);
                await p.waitForSelector("#rail strong");
                // Um toque pode tirar o foco do link anterior antes de ativar o próximo.
                await p.evaluate(() => document.activeElement.blur());
                assert.ok(await p.isVisible(link));
                await p.tap(link);
            } else {
                await p.hover("#rail #brand");
                await p.click(link);
                await p.mouse.move(540, 50);
            }
            await p.waitForURL("**/estudio#" + destination);
            await p.waitForSelector("#rail strong", { state: "hidden" });
            await p.waitForSelector(link + ".selected", { state: "attached" });
            assert.equal(await p.getAttribute("#routes .selected", "href"), "#" + destination);
        };
        const capture = async (name) => {
            await p.evaluate(() => document.fonts.ready);
            assert(
                await p.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
                name,
            );
            if (process.env.ESTUDIO_CAPTURAS)
                await p.screenshot({
                    path:
                        process.env.ESTUDIO_CAPTURAS +
                        "/" +
                        name +
                        "-" +
                        width +
                        ".png",
                    fullPage: true,
                });
        };
        const avatar = async (container, type) => {
            const el = p.locator(container + " .odAvatar");
            assert.equal(await el.getAttribute("data-avatar"), type, container);
            assert.equal(await el.getAttribute("aria-hidden"), "true", container);
            assert.equal(await el.textContent(), "", container);
            assert.ok(await el.locator(`svg[data-icone-ficha="${type}"]`).isVisible(), container);
        };
        const profileIcons = async (type) => {
            const avatar = p.locator(".vHero .vAvatar");
            assert.equal(await avatar.getAttribute("aria-hidden"), "true");
            assert.equal(await avatar.innerText(), type === "PF" ? "MT" : "");
            assert.equal(await avatar.locator('svg[data-icone-ficha="PJ"]').count(), type === "PJ" ? 1 : 0);
            assert.equal(await avatar.locator('svg[data-icone-ficha="PF"]').count(), 0);
            const copy = p.locator(".vDocument button");
            assert.equal(await copy.getAttribute("aria-label"), type === "PJ" ? "Copiar CNPJ" : "Copiar CPF");
            assert.equal(await copy.innerText(), "");
            assert.equal(await p.locator(".vTags svg").count(), await p.locator(".vTags [data-falta]").count());
            await conferirCor(avatar, "var(--icone-bloco)");
            await conferirCor(avatar, "var(--icone-bloco-fundo)", "backgroundColor");
            await conferirCor(p.locator(".vDocument b"), "var(--tinta, var(--t))");
            await conferirCor(p.locator(".odAbas .on svg"), "var(--blue)");
            await conferirCor(p.locator(".odAbas button:not(.on) svg").first(), "var(--icone)");
            await conferirCor(p.locator(".pfLabel .symbol svg").first(), "var(--icone-bloco)");
            await conferirCor(p.locator(".pfIndex button:not([aria-current]) svg").first(), "var(--icone)");
            await conferirCor(p.locator(".pfIndex button[aria-current] svg"), "var(--icone-bloco)");
            await conferirCor(p.locator("#pfCompletar"), "var(--acao)", "backgroundColor");
            if (type === "PF") {
                const hint = p.locator(".pfContact .pfHint").first();
                await conferirCor(hint, "var(--pingo-texto, var(--gold))");
                await conferirCor(hint, "var(--pingo-fundo, var(--sand))", "backgroundColor");
                await conferirCor(p.locator(".pfIndex .pfComplete").first(), "var(--ok, var(--green))");
                assert.equal(await hint.innerText(), "Mesmo Número de Helena Teles");
                assert.ok(await hint.locator("svg").isVisible());
            }
            const title = type === "PJ" ? "Cadastro da Empresa" : "Identidade e Dados Pessoais";
            const link = p.locator(".pfIndex button").filter({ hasText: title });
            assert.equal(await link.locator(`svg[data-icone-ficha="${type}"]`).count(), 1);
            const indice = p.locator("[data-index]");
            if (await indice.isVisible()) {
                await indice.click();
                const painel = await conferirGaveta(p, "Nesta Ficha");
                assert.equal(await painel.locator(".jumpTo").filter({ hasText: title })
                    .locator(`svg[data-icone-ficha="${type}"]`).count(), 1);
                await escaparGaveta(p, indice);
            } else assert.ok(await link.isVisible());
        };
        // A tabela fica em memória depois da primeira resposta bem-sucedida.
        if (resumos) await p.route("**/estudio/emolumentos", route => route.fulfill({ status: 503, json: {} }), { times: 1 });
        for (const theme of ["light", "dark"]) {
            await recentes();
            assert.equal(await p.innerText("#studioHeading"), "Início");
            assert.equal(await p.locator("#studioHeading a").count(), 0);
            assert.ok(await p.isVisible("#studioHeader #theme"));
            const oneLine = (el) => el.scrollWidth <= el.clientWidth + 1 &&
                el.getBoundingClientRect().height < parseFloat(getComputedStyle(el).fontSize) * 2;
            if (resumos) assert.ok(await p.locator("#recent .inicioTexto span").last().evaluate(oneLine));
            else assert.equal(await p.locator(".inicioContinuar").isVisible(), false);
            await conferirCor(p.locator("#odstudio .inicioIcone svg").first(), "var(--icone-bloco)");
            await capture("inicio-" + theme);
            await act("goal:1");
            // A 820 px a gaveta abre sobre o atalho clicado: o ponteiro ficaria sobre a 1ª linha.
            await p.mouse.move(0, 0);
            await p.waitForSelector("#pickList button");
            await avatar('#pickList .linhaFicha:nth-child(1)', "PF");
            await avatar('#pickList .linhaFicha:nth-child(2)', "PJ");
            await conferirCor(p.locator("#pickList .linhaFicha > svg").first(), "var(--icone)");
            await conferirCor(p.locator("#pickList .odAvatar").last(), "var(--icone-bloco)");
            await capture("lista-" + theme);
            const chooser = p.locator(".dpages select");
            await chooser.selectOption("3");
            await p.waitForSelector('.dpages od-paginacao[pagina="3"]');
            assert.ok(await p.locator('.dpages [aria-label="Próxima página"]').isDisabled());
            await p.click('#pickList [data-pick-id="1"]');
            await p.waitForSelector(".pessoaEscolhida");
            assert.equal(await plan.locator(".studioTotal").textContent(), "231 de 333", `${width}px, ${theme}`);
            await avatar(".pessoaEscolhida", "PF");
            await capture("consulta-" + theme);
            await p.click("#trocarPessoa");
            await p.waitForSelector("#pickList button");
            await fecharGaveta();
            if (resumos) {
                await act("fees:0");
                if (theme === "light") {
                    const painel = await conferirGaveta(p, "Pesquisa Prévia");
                    const tentar = painel.getByRole("button", { name: "Tentar novamente", exact: true });
                    await tentar.waitFor();
                    assert.ok(await painel.getByRole("alert").isVisible());
                    await tentar.click();
                }
                await p.waitForSelector("#uf");
                const taxas = await conferirGaveta(p, "Pesquisa Prévia");
                assert.match(await taxas.locator(".fees").innerText(), /7,62/);
                await act("property");
                await p.waitForSelector("#pickList [data-pick-id]");
                assert.equal(await p.locator("dialog[open]").count(), 1);
                await p.click('dialog[open] [data-a="back"]');
                await p.waitForSelector("#uf");
                await escaparGaveta(p, p.locator('[data-act="fees:0"]'));
                await p.click("#recent a");
            } else {
                const resumo = await p.locator("#recent a").first().getAttribute("href");
                await p.evaluate(h => { location.hash = h; }, resumo);
            }
            await p.waitForSelector("#rsmTitulo");
            await p.click('[data-rsm="pessoas"]');
            assert.ok(await p.locator(".paths .stack .sub").first().evaluate(oneLine));
            // No celular as três últimas seções começam dobradas.
            const dobradas = p.locator('.rsmDobrar[aria-expanded="false"]');
            while (await dobradas.count()) await dobradas.first().click();
            await capture("resumo-" + theme);
            await act("clue:0");
            await conferirGaveta(p, "Comparar Fontes");
            await escaparGaveta(p, p.locator('[data-act="clue:0"]'));
            await act("attach");
            await p.waitForSelector("#pickList [data-pick-id]");
            await conferirGaveta(p, "Adicionar ao Caso");
            await p.fill("#findPerson", "Marina");
            await escaparGaveta(p, p.locator("[data-act=attach]"));
            const edicoes = [];
            const salvarCaso = route => {
                assert.equal(route.request().method(), "PUT");
                edicoes.push(route.request().postDataJSON());
                return route.fulfill({ json: { revisao: edicoes.length } });
            };
            await p.route("**/estudio/caso/1", salvarCaso);
            for (const [modo, titulo, texto] of [["note", "Anotações", "Conferi as fontes"], ["task", "Próxima Ação", "Ligar novamente"]]) {
                const origem = p.locator(`[data-act="${modo}"]`);
                await origem.click();
                const registro = await conferirGaveta(p, titulo, "Salvar no Caso");
                assert.equal(await registro.locator(".kick").innerText(), "Registrar");
                assert.deepEqual(await registro.locator("dt").allInnerTexts(), ["Quando", "Caso"]);
                assert.equal(await registro.locator("dd").last().innerText(), await p.innerText("#rsmTitulo"));
                assert.equal(await registro.locator("#memo").getAttribute("maxlength"), modo === "note" ? "10000" : "140");
                await escaparGaveta(p, origem);
                await origem.click();
                await p.fill("#memo", texto);
                if (modo === "task") await registro.locator('[data-state="concluido"]').click();
                await registro.locator("[data-act=commit]").click();
                await p.waitForSelector(`[data-act="${modo}"]:focus`);
                assert.equal(await p.locator("dialog[open]").count(), 0);
                assert.deepEqual(edicoes.at(-1), { resumo: true, revisao: edicoes.length - 1,
                    layout: modo === "note" ? { nota: texto } : { tarefa: texto, situacao: "concluido" } });
                await origem.click();
                assert.equal(await p.inputValue("#memo"), texto);
                if (modo === "task") assert.ok(await registro.locator('[data-state="concluido"][aria-pressed="true"]').isVisible());
                await escaparGaveta(p, origem);
            }
            await p.unroute("**/estudio/caso/1", salvarCaso);
            await navigateRail("casos");
            await linhasCasos.first().waitFor();
            assert.equal(await p.innerText("#studioHeading h1"), "Casos");
            const newCase = p.locator("#studioActions [data-act=new]");
            await newCase.click();
            // No celular o teclado só abre quando a pessoa toca no campo.
            if (width > 760) await p.waitForSelector(".gaveta #alvoValor:focus");
            const inicio = await conferirGaveta(p, "Novo Caso", "Digite ou Cole o Dado", "medio");
            const buscaInicial = inicio.locator("#alvoValor");
            assert.equal(await inicio.locator("input:visible").count(), 1);
            await buscaInicial.fill("111.111.111-11");
            assert.ok(await inicio.locator(".pe button").isDisabled());
            assert.match(await inicio.locator(".rec").innerText(), /dígito final do CPF/);
            await buscaInicial.fill("Marina Teles");
            await inicio.locator(".motivo").waitFor();
            // O caso nasce com o nome do alvo: sem nome de caso, tarefa nem seletor de caso.
            assert.equal(await inicio.locator("#casoDestino, [name=nome], [name=tarefa]").count(), 0);
            assert.equal(await inicio.locator(".pe .alvoPrincipal").innerText(), "Guardar Só o Nome e Abrir Caso");
            await conferirGaveta(p, "Novo Caso", null, "medio");
            await escaparGaveta(p, newCase);
            await newCase.blur();
            await p.mouse.move(width - 1, 140);
            const busca = await p.locator(".listaCasos .field").boundingBox();
            assert.ok(busca.y <= (width <= 820 ? 100 : 125));
            const inicioLista = await linhasCasos.first().boundingBox();
            const opcoes = await p.locator(".casosOpcoes").boundingBox();
            assert.ok(inicioLista.y - opcoes.y - opcoes.height <= (width <= 760 ? 20 : 70));
            assert.equal(await p.locator('#routes [href="/app/investigacao"]').count(), 0);
            assert.equal(await linhasCasos.count(), responses.lista.casos.length);
            for (const c of responses.lista.casos) {
                const linha = p.locator(`tr[data-caso="${c.id}"]`);
                const ficha = c.ficha_id ? "#perfil/" + c.ficha_id : null;
                assert.equal(await linha.locator(".casoPessoa").getAttribute("href"), ficha);
                assert.equal(await linha.locator(":disabled, .casoMenu, .casoPasso").count(), 0);
                await abrirPrevia(c.id);
                const previa = previaDe(c.id);
                assert.equal(await previa.locator(".casoVerResumo").getAttribute("href"), "#resumo/" + c.id);
                assert.equal(await previa.locator(".casoVerFicha").getAttribute("href"), ficha);
                assert.equal(await previa.locator(".casoVerFicha").getAttribute("aria-disabled"), ficha ? null : "true");
                assert.equal(await previa.locator(".casoQuadro").getAttribute("href"), "#caso/" + c.id);
                await linha.locator(".casoMais").click();
            }
            const colunas = await p.locator(".casosTabela tr").evaluateAll(linhas =>
                linhas.map(linha => [...linha.cells].map(celula => {
                    const { x, width } = celula.getBoundingClientRect();
                    return [x, width];
                })));
            assert.equal(colunas[0].length, 5);
            if (width > 760) for (const linha of colunas) assert.deepEqual(linha, colunas[0]);
            const controles = await p.locator(".casoMais").evaluateAll(botoes => botoes.map(item => {
                const { x, width, height } = item.getBoundingClientRect();
                if (height < 44 || width < 44 || !item.querySelector("svg")?.clientWidth)
                    throw new Error("Botão sem espaço ou sem ícone");
                return [x, width, height];
            }));
            for (const linha of controles) assert.deepEqual(linha, controles[0]);
            assert.deepEqual(await p.locator(".casoAvatar").evaluateAll(itens => itens.map(el => el.dataset.tipo)),
                ["PF", "veiculo", "PF", "PJ", "PJ", "telefone"]);
            assert.deepEqual(await p.locator(".casoEtiqueta").allTextContents(), ["Cobrança", "Busca por Nome", "Fornecedor", "Empresa"]);
            assert.deepEqual(await p.locator(".casoNome").allTextContents(), [
                root.rotulo, "ABC1D23", "Letícia Almeida de Oliveira Nascimento",
                "Companhia Brasileira de Serviços e Comércio LTDA", "Comércio e Indústria LTDA", "(11) 98765-4321",
            ]);
            assert.deepEqual(await p.locator(".casoDocumento").allTextContents(), [
                "CPF 529.982.247-25", "Placa do Veículo", "CPF a identificar",
                "CNPJ 04.252.011/0001-10", "CNPJ a identificar", "Telefone",
            ]);
            const companyName = p.locator(".casoNome").nth(3);
            assert.equal(await companyName.getAttribute("title"), await companyName.textContent());
            assert.ok(await companyName.evaluate(el => {
                const name = el.textContent;
                el.textContent = name.padEnd(120, "W");
                const style = getComputedStyle(el);
                const clipped = el.scrollHeight > el.clientHeight && el.clientHeight <= 2 * parseFloat(style.lineHeight) + 1
                    && style.webkitLineClamp === "2" && style.overflow === "hidden" && style.textOverflow === "ellipsis";
                el.textContent = name;
                return clipped;
            }));
            await p.evaluate(() => window.scrollTo(0, 0));
            await capture("casos-" + theme);
            for (const [q, id] of [["leticia", 43], ["comercio ltda", 44], ["ABC-1D23", 42],
                ["(11) 98765-4321", 46], ["04.252.011/0001-10", 44], ["#45", 45]]) {
                await buscarCaso(q);
                assert.equal(await linhasCasos.count(), 1);
                assert.equal(await linhasCasos.first().getAttribute("data-caso"), String(id));
            }
            await buscarCaso("");
            assert.equal(await linhasCasos.count(), responses.lista.casos.length);
            if (width <= 820) await p.click("#menu");
            else await p.hover("#rail #brand");
            await p.waitForSelector("#routes .selected");
            assert.equal(await p.getAttribute("#routes .selected", "href"), "#casos");
            assert.equal(await plan.locator(".studioPlanLink").getAttribute("href"), "/app/investigacao/estudio#conta/saldo");
            assert.equal(await plan.locator(".studioAvailable").innerText(), "Livres no Plano");
            // A gaveta de consulta já leu o catálogo, que informa 123 especiais livres. O selo leva as usadas.
            assert.deepEqual(await plan.locator(".studioQuota .seloApoio").allTextContents(), ["70/175", "5/8", "27/150"], `${width}px, ${theme}`);
            assert.equal(await plan.locator(".studioTotal").innerText(), "231 de 333");
            assert.ok(await plan.locator(".studioPlanName").evaluate((title) => {
                const name = title.textContent;
                title.textContent = "Plano Investigação 50";
                const fits = title.clientHeight <= 22 && title.scrollWidth <= title.clientWidth;
                title.textContent = name;
                return fits;
            }));
            await plan.locator("#studioTypes").click();
            assert.ok(await plan.evaluate((el) => {
                const quotas = [...el.querySelectorAll(".studioQuota")];
                return el.scrollWidth <= el.clientWidth && quotas.length === 3 && quotas.every((quota) => {
                    const [label, selo] = [...quota.children].map(child => child.getBoundingClientRect());
                    return label.height <= 22 && label.bottom <= selo.top && selo.width > 0 && selo.right <= el.getBoundingClientRect().right;
                });
            }));
            await p.keyboard.press("Escape");
            await p.evaluate(() => window.atualizarSaldoCota({ eixo: "especiais", restante: 30, limite: 150 }));
            assert.deepEqual(await plan.locator(".studioQuota .seloApoio").allTextContents(), ["70/175", "5/8", "120/150"]);
            assert.equal(await plan.locator('[data-franquia="especiais"] .seloConsumo.seloFim').count(), 1);
            assert.equal(await plan.locator(".studioQuotaLow").getAttribute("data-franquia"), "especiais");
            // Repõe o valor do catálogo para a próxima jornada, que pode reutilizar a leitura.
            await p.evaluate(() => window.atualizarSaldoCota({ eixo: "especiais", restante: 123, limite: 150 }));
            assert.equal(await plan.locator(".studioQuotaLow").count(), 0);
            assert.equal(await plan.locator(".studioTotal").innerText(), "231 de 333");
            if (width === 390 || width === 1440) {
                if (width === 1440) {
                    // O ponteiro ficou em Ver por Tipo, no rodapé. A 720 px ele sairia do trilho e o fecharia.
                    await p.hover("#rail #brand");
                    await p.setViewportSize({ width: 1280, height: 720 });
                }
                assert.ok(await p.evaluate(() => document.body.classList.contains("expanded")), `${width}px, ${theme}`);
                const links = p.locator("#rail .studioLinks");
                assert.ok(await links.evaluate(el => el.scrollHeight <= el.clientHeight && el.scrollWidth <= el.clientWidth));
                if (width === 390) {
                    assert.ok(await links.locator("a").evaluateAll(itens => itens.every(a => a.clientHeight >= 44)));
                }
                assert.ok(await p.locator("#rail footer").evaluate(el => el.scrollHeight <= el.clientHeight));
                if (width === 1440) await p.setViewportSize({ width, height: 900 });
            }
            if (width === 390) {
                await p.setViewportSize({ width: 667, height: 320 });
                await plan.locator("#studioTypes").click();
                // O selo mais longo, o do teste que acabou, também cabe no rodapé baixo.
                assert.ok(await plan.evaluate((el) => {
                    const linha = el.querySelector('[data-franquia="especiais"]');
                    const antes = linha.innerHTML;
                    linha.querySelector(".seloConsumo").outerHTML = window.seloConsumo({ tipo: "cota", usado: 150, limite: 150, trial: true });
                    const selo = linha.querySelector(".seloConsumo");
                    const footer = el.closest("footer");
                    const bounds = footer.getBoundingClientRect();
                    const fits = selo.textContent === "Cota do Teste Acabou" && el.getBoundingClientRect().top >= bounds.top
                        && selo.getBoundingClientRect().bottom <= footer.querySelector("form").getBoundingClientRect().top
                        && selo.getBoundingClientRect().right <= el.getBoundingClientRect().right
                        && footer.scrollHeight <= footer.clientHeight;
                    linha.innerHTML = antes;
                    return fits;
                }));
                await p.keyboard.press("Escape");
                await p.setViewportSize({ width, height: 844 });
            }
            await capture("menu-" + theme);
            // A 1440 o menu só abre com o ponteiro em cima; fechado, o rótulo "Sair" fica oculto.
            if (width === 1440) await p.hover("#rail #brand");
            const footer = p.locator("#rail footer");
            const profile = footer.getByRole("link", { name: "Meu perfil" });
            const logout = footer.getByRole("button", { name: "Sair da conta" });
            assert.equal(await profile.getAttribute("href"), "/app/investigacao/estudio#conta");
            assert.equal(await logout.innerText(), "Sair");
            const left = await profile.boundingBox();
            const right = await logout.boundingBox();
            assert.ok(left.height >= 44 && right.height >= 44 && Math.abs(left.y - right.y) < 1);
            assert.ok(right.x - left.x - left.width >= 12);
            await plan.locator("#studioTypes").focus();
            await p.keyboard.press("Tab");
            assert.ok(await profile.evaluate(el => el.matches(":focus-visible")));
            await p.keyboard.press("Tab");
            assert.ok(await logout.evaluate(el => el.matches(":focus-visible") && el.form.method === "post"));
            if (width <= 820) await p.keyboard.press("Escape");
            else await p.mouse.move(540, 50);
            await p.waitForSelector("#rail strong", { state: "hidden" });
            if (width <= 760) {
                await p.click("[data-filtro=concluido]");
                await p.click("[data-limpar]");
                assert.equal(await p.getAttribute("[data-filtro=todos]", "aria-pressed"), "true");
                await linhasCasos.first().waitFor();
                assert.equal(await linhasCasos.count(), responses.lista.casos.length);
            }
            await abrirPrevia(1);
            await previaDe(1).locator(".casoVerFicha").click();
            await p.waitForSelector(".pfIdentity");
            assert.equal(await p.evaluate(() => history.state?.caso), 1);
            await profileIcons("PF");
            assert.equal(await p.locator('main a[href="#pessoas"], #pfReturn').count(), 0);
            assert.equal(await p.getAttribute("#studioHeading .studioBack", "href"), "#pessoas");
            assert.equal(await p.innerText('#studioHeading [aria-current="page"]'), "Ficha");
            assert.equal(await p.locator("#studioActions #pfConsult").count(), 0);
            assert.ok(await p.isVisible("#pfCompletar"));
            assert.equal(await p.locator("#caseTools").isVisible(), false);
            assert.ok(await p.locator('#pfV4 summary[aria-label="Mais Ações"]').isVisible());
            assert.equal(await p.getAttribute("#routes .selected", "href"), "#pessoas");
            await p.goBack();
            // O Resumo saiu da lista: abre pelo endereço, como o Quadro faz.
            await p.evaluate(() => { location.hash = "#resumo/42"; });
            await p.waitForSelector("#rsmTitulo");
            assert.equal(await p.locator(".qPerson.root").count(), 0);
            assert.equal(await p.innerText("#studioHeading .studioTitle"), "Caso 42");
            assert.equal(await p.getAttribute('.rsmAbas a:not([aria-current])', "href"), "#caso/42");
            await p.click('#studioHeading [href="#casos"]');
            await verQuadro(42);
            await p.waitForSelector(".qPerson.root");
            assert.match(await p.innerText(".qPerson.root"), /ABC1D23/);
            assert.equal(await p.locator(".qPerson.root .odAvatar").count(), 0);
            assert.equal(await p.locator(".rsmAbas:visible a:not([aria-current])").getAttribute("href"), "#resumo/42");
            assert.ok(await p.locator(".qFilters [data-filter]").evaluateAll(items =>
                items.length >= 2 && items.every(item => item.scrollWidth <= item.clientWidth)));
            await capture("quadro-" + theme);
            await p.click(".qPerson.root");
            await p.waitForSelector('#sheet a[href="/app/investigacao/42"]');
            await fecharGaveta();
            await navigateRail("casos", "#menu");
            await verQuadro(1);
            await p.waitForSelector(".root");
            await navigateRail("pessoas", "#menu");
            await p.waitForSelector("[data-row]");
            assert.equal(await p.innerText("#studioHeading h1"), "Pessoas");
            assert.equal(await p.getAttribute("#studioHeading .studioHome", "href"), "#inicio");
            assert.ok(await p.isVisible("#studioHeading .studioHome"));
            assert.ok(await p.locator("#studioHeading h1").evaluate(el =>
                parseFloat(getComputedStyle(el).fontSize) <= 16 && el.scrollWidth <= el.clientWidth));
            const createPerson = p.locator('#studioActions [aria-label="Adicionar Alvo"]');
            assert.ok(await createPerson.isVisible());
            const previews = await p.locator("[data-row] .stack").allTextContents();
            assert.deepEqual(previews, [
                root.rotulo + "CPF 529.982.247-25",
                "Empresa Exemplo LTDACNPJ 04.252.011/0001-10",
                "Bia TesteCPF 111.444.777-35",
                "Caio TesteCPF 123.456.789-09",
            ]);
            const origemPessoa = p.locator('[data-row="4"] .place').first();
            assert.equal(await origemPessoa.textContent(), "Titular Indicado, Titular do Telefone");
            assert.equal(await origemPessoa.getAttribute("title"), "Titular Indicado, Titular do Telefone");
            await avatar('[data-row="1"]', "PF");
            await avatar('[data-row="2"]', "PJ");
            await capture("pessoas-" + theme);
            const beforeRegistration = registrations.length;
            await createPerson.click();
            const doc = p.locator(".gaveta #alvoValor");
            const name = p.locator('.gaveta [data-campo="nome"]');
            const add = p.locator(".gaveta .alvoPrincipal");
            assert.ok(await doc.evaluate(el => document.activeElement === el));
            await p.locator(".gaveta[open]").evaluate(el => Promise.all(el.getAnimations().map(a => a.finished)));
            // O CPF dispara a prévia, que redesenha os campos. O nome é medido depois dela.
            const previa = p.waitForResponse(r => new URL(r.url()).pathname === "/app/investigacao/estudio/alvos/previa");
            await doc.fill(root.documento);
            await previa;
            await p.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
            await name.focus();
            await capture("nova-pessoa-" + theme);
            if (width === 390) {
                // O teclado pode encurtar só o viewport visual e deslocar a página para cima.
                assert.ok(await name.evaluate(field => {
                    const vv = window.visualViewport;
                    const drawer = field.closest("dialog");
                    const rect = selector => drawer.querySelector(selector).getBoundingClientRect();
                    try {
                        Object.defineProperties(vv, {
                            height: { configurable: true, value: 275 },
                            offsetTop: { configurable: true, value: 28 },
                        });
                        vv.dispatchEvent(new Event("resize"));
                        const body = rect(".corpo");
                        const input = field.getBoundingClientRect();
                        const save = rect(".alvoPrincipal");
                        return drawer.getBoundingClientRect().top === 28 && input.top >= body.top && input.bottom <= body.bottom
                            && save.bottom <= 303 && save.height >= 44 && rect(".gt .round:not([hidden])").width >= 44;
                    } finally {
                        delete vv.height;
                        delete vv.offsetTop;
                        vv.dispatchEvent(new Event("resize"));
                    }
                }));
                await p.setViewportSize({ width: 667, height: 320 });
                await p.waitForFunction(() => document.querySelector(".alvoPrincipal").getBoundingClientRect().bottom <= innerHeight);
                await capture("nova-pessoa-horizontal-" + theme);
                await p.setViewportSize({ width, height: 844 });
                await p.waitForFunction(() => document.querySelector(".gaveta[open]").getBoundingClientRect().bottom === innerHeight);
            }
            await doc.fill("11111111111");
            assert.equal(await doc.getAttribute("aria-invalid"), "true");
            assert.ok(await add.isDisabled());
            assert.equal(registrations.length, beforeRegistration);
            await doc.fill("04252011000110");
            await doc.blur();
            assert.equal(await doc.inputValue(), "04.252.011/0001-10");
            assert.equal(await name.count(), 0);
            await doc.fill(root.documento);
            await name.fill("Inválido");
            await add.click();
            await p.waitForSelector(".alvoErros:has-text('Confira o documento.')");
            assert.equal(await name.inputValue(), "Inválido");
            assert.ok(await add.isEnabled());
            await p.keyboard.press("Escape");
            await doc.waitFor({ state: "hidden" });
            assert.ok(await createPerson.evaluate(el => document.activeElement === el));
            await p.locator("#results od-paginacao select").selectOption("2");
            await p.waitForSelector('#results od-paginacao[pagina="2"]');
            const row = p.locator('[data-row="3"]');
            assert.equal(await p.locator(".pessoaLinha").filter({ has: row }).locator(".pessoaSemCaso").innerText(), "Sem caso");
            for (const field of [row.locator("b"), row.locator(".place")]) {
                if (!(await field.isVisible())) continue;
                assert.ok(await field.evaluate((el) => {
                    const original = el.textContent;
                    el.textContent = original.repeat(30);
                    const style = getComputedStyle(el);
                    const clipped = el.scrollWidth > el.clientWidth && style.textOverflow === "ellipsis"
                        && style.whiteSpace === "nowrap" && style.overflow === "hidden";
                    el.textContent = original;
                    return clipped;
                }));
            }
            if (width < 756) {
                await p.selectOption("#mobileFilter", "PF");
                await p.waitForSelector("[data-row]");
                assert.ok(await p.locator("#mobileFilter").evaluate(select => {
                    const available = select.clientWidth;
                    select.style.maxWidth = "none";
                    const needed = select.clientWidth;
                    select.style.removeProperty("max-width");
                    return needed <= available && parseFloat(getComputedStyle(select).fontSize) >= 16;
                }));
                if (width === 320) {
                    await p.fill("#search", "Bia");
                    await p.setViewportSize({ width: 667, height: 320 });
                    await p.waitForSelector('#search[placeholder="Buscar pessoas"]');
                    await p.setViewportSize({ width, height: 690 });
                    await p.waitForSelector('#search[placeholder="Buscar"]');
                    assert.equal(await p.inputValue("#mobileFilter"), "PF");
                    assert.equal(await p.inputValue("#search"), "Bia");
                    await p.fill("#search", "");
                }
                await p.selectOption("#mobileFilter", "");
                await p.waitForSelector("[data-row]");
            }
            await p.fill("#search", root.documento);
            await p.click("#results [data-act=newPerson]");
            assert.equal(await doc.inputValue(), "529.982.247-25");
            await p.waitForSelector('.gaveta [data-campo="nome"]:focus');
            await p.click('.gaveta [data-a="close"]');
            await p.waitForSelector("#results [data-act=newPerson]:focus");
            await p.keyboard.press("Enter");
            await p.waitForSelector('.gaveta [data-campo="nome"]:focus');
            await name.fill(root.rotulo);
            await p.waitForSelector(".alvoPrincipal:enabled");
            await name.press("Enter");
            await p.getByRole("button", { name: "Abrir a Ficha", exact: true }).click();
            await p.waitForSelector(".pfIdentity");
            assert.ok(p.url().endsWith("#perfil/1"));
            assert.equal(registrations.length, beforeRegistration + 2);
            assert.deepEqual(registrations.at(-1), { valor: root.documento, tipo: "cpf", nome: root.rotulo });
            await p.click('#studioHeading [href="#pessoas"]');
            assert.equal(await p.inputValue("#search"), "529.982.247-25");
            await p.fill("#search", "");
            await p.waitForSelector("[data-row]");
            await p.click("#studioHeading .studioHome");
            await recentes();
            assert.equal(await p.innerText("#studioHeading"), "Início");
            await navigateRail("consultas");
            const service = p.locator('#list [data-a="s:7"]');
            await service.click();
            const original = await service.elementHandle();
            const scroll = await p.evaluate(() => scrollY);
            assert.equal(await p.innerText("#studioActions #history"), "Histórico");
            await p.click("#studioActions #history");
            await p.waitForSelector("#archiveEnd .empty");
            assert.equal(await p.innerText("#studioHeading h1"), "Histórico");
            assert.equal(await p.evaluate(() => scrollY), 0);
            if (await p.isVisible("#menu")) {
                const menu = await p.locator("#menu").boundingBox();
                const back = await p.locator("#studioHeading .studioBack").boundingBox();
                assert.ok(back.x >= menu.x + menu.width, "O botão de voltar invade a área de toque do menu");
            }
            await capture("historico-" + theme);
            await p.click('#studioHeading [href="#consultas"]');
            await p.waitForSelector("#studioActions #history:focus");
            assert.ok(await original.evaluate(el => el.isConnected && el.getAttribute("aria-pressed") === "true"));
            assert.equal(await p.evaluate(() => scrollY), scroll);
            await capture("consultas-" + theme);
            await navigateRail("inicio");
            await p.click("#theme");
            await p.evaluate(async () => {
                await Promise.all(
                    document
                        .getAnimations()
                        .filter((a) => a instanceof CSSTransition)
                        .map((a) => a.finished.catch(() => {})),
                );
            });
        }
        for (const [key, kind] of [
            ["localizar", "telefone"],
            ["dividas", "processo"],
            ["bens", "home"],
            ["vinculos", "rede"],
            ["processos", "processo"],
            ["certidoes", "doc"],
        ]) {
            if (key === "dividas") await p.fill("#quick input", root.documento);
            await p.click(`.goals [data-goal="${key}"]`);
            await p.waitForSelector("#pickList button");
            assert.equal(await p.locator(".dperson").count(), 0);
            await p.click('#pickList [data-pick-id="1"]');
            await p.waitForSelector(".pessoaEscolhida");
            assert.ok(p.url().endsWith("#inicio"));
            await fecharGaveta();
            // As URLs de objetivo do quadro continuam acessíveis diretamente.
            await p.evaluate(key => { location.hash = "#caso/1/" + key; }, key);
            await p.waitForSelector(`.board .gaveta[open] [data-objective="${key}"]`);
            assert.equal(await p.locator(".board [data-objective]").count(), 1);
            assert.equal(await p.locator("#sheet [data-goal-kind]").getAttribute("data-goal-kind"), kind);
            if (key === "localizar") {
                assert.match(await p.innerText("#sheet .qRow:first-child"), /Endereços/);
                await p.click('[data-objective="localizar"]');
                await p.waitForSelector("#goalFilter");
                assert.equal(
                    await p.locator("#list [data-fonte=cadastro_quod]").count(),
                    1,
                );
            }
            if (key === "dividas") {
                await p.click('[data-objective="dividas"]');
                await p.waitForSelector("#goalFilter");
                assert.equal(await p.textContent("#match"), "2 fontes");
                await p.click("#goalFilter");
                assert.equal(await p.textContent("#match"), "5 fontes");
            }
            await p.goBack();
            await p.waitForSelector(".goals");
        }
        await p.fill("#quick input", "04252011000110");
        await p.click("#quick button");
        const termoOriginal = await p.inputValue("#findPerson");
        await p.click("#novoCaso");
        const comecar = await conferirGaveta(p, "Novo Caso", null, "medio");
        await comecar.locator('[data-a="back"]').click();
        assert.equal(await p.inputValue("#findPerson"), termoOriginal);
        await p.click("#novoCaso");
        assert.equal(await p.inputValue(".gaveta #alvoValor"), "04.252.011/0001-10");
        const novos = [];
        await p.route("**/estudio/novo", route => {
            assert.equal(route.request().method(), "POST");
            novos.push(route.request().postDataJSON());
            return route.fulfill({ json: responses.caso });
        }, { times: 2 });
        // A gaveta cria a ficha, abre o caso e, em Abrir o Caso, mostra o caso que nasceu.
        const motivo = "Cobrança extrajudicial do contrato de locação";
        await comecar.locator(".pe .alvoPrincipal:enabled").click();
        await comecar.locator(".ondeAparece").waitFor();
        assert.deepEqual(novos[0], { documento: "04252011000110", finalidade: motivo });
        await comecar.getByRole("button", { name: "Abrir o Caso", exact: true }).click();
        await p.waitForFunction(() => /^#caso\/1(\/|$)/.test(location.hash));
        await p.goBack();
        await p.waitForSelector(".goals");
        // O Novo Caso do Início é um atalho. No celular ele está nos quatro de Ver Mais.
        if (width <= 760) await p.click("[data-mais]");
        await p.click('.inicioAtalho[data-act="new"]');
        await p.fill(".gaveta #alvoValor", root.documento);
        await p.fill('.gaveta [data-campo="nome"]', "Marina Teles Andrade");
        await comecar.locator(".pe .alvoPrincipal:enabled").click();
        await comecar.getByRole("button", { name: "Abrir o Caso", exact: true }).click();
        await p.waitForFunction(() => /^#caso\/1(\/|$)/.test(location.hash));
        assert.deepEqual(novos[1], { documento: "52998224725", nome_pessoa: "Marina Teles Andrade", finalidade: motivo });
        await p.goBack();
        await p.waitForSelector(".goals");
        await navigateRail("casos");
        await buscarCaso("529.982");
        assert.equal(await linhasCasos.count(), 1);
        await verQuadro(1);
        assert.equal(await p.locator(".qPerson.root .nodeDoc").textContent(), "CPF 529.982.247-25");
        assert.equal(await p.locator(".qPerson.root .qInitials").textContent(), "MT");
        assert.equal(await p.locator('[data-person="info_28"] .qInitials').textContent(), "HT");
        assert.match(await p.innerText('[data-topic="empresas"]'), /Atlas Comércio[\s\S]*Presidente/);
        if (width <= 760) {
            assert.equal(await p.locator("#viewport").evaluate(el => getComputedStyle(el).touchAction), "auto");
            assert.ok(await p.locator("#viewport").evaluate(el => el.scrollHeight > el.clientHeight));
        } else if (width <= 820) {
            await p.waitForSelector(".root");
            const client = await p.context().newCDPSession(p);
            const touch = (type, xs) =>
                client.send("Input.dispatchTouchEvent", {
                    type,
                    touchPoints: xs.map((x, id) => ({ x, y: 300, id })),
                });
            const scale = () =>
                p.locator("#scale").evaluate((el) => parseInt(el.textContent));
            const zoom = await scale();
            await touch("touchStart", [80, 190]);
            await touch("touchMove", [45, 230]);
            await touch("touchEnd", []);
            await p.waitForFunction(z => parseInt(document.querySelector("#scale").textContent) > z, zoom);
            assert.ok((await scale()) > zoom, "Zoom por pinça");
            await p.click("#fit");
        }
        await p.click("#browseNodes");
        await avatar('[data-pick="pf_demo"]', "PF");
        await avatar('[data-pick="info_28"]', "PF");
        await avatar('[data-pick="info_29"]', "PJ");
        assert.equal(await p.locator("#nodeResults .odAvatar").count(), 3);
        assert.equal(await p.locator('[data-pick="info_29"] .nodeDoc').textContent(), "04.252.011/0001-10");
        for (const q of ["11900000001", "mae", "presidente", "ABC1D23", "contrato", "nascimento", "renda presumida", "consulta negativa"]) {
            await p.fill("#nodePicker input", q);
            await p.waitForFunction(() => document.querySelectorAll("#nodeResults > button,#nodeResults > .outcome").length === 1);
            assert.equal(await p.locator("#nodeResults > button:visible,#nodeResults > .outcome:visible").count(), 1, q);
        }
        assert.equal(await p.locator('[href="/pdf"]:visible').count(), 1);
        await p.fill("#nodePicker input", "flores 12");
        assert.equal(await p.locator("[data-pick]").count(), 1);
        await p.click("[data-pick]");
        const found = p.locator('#sheet .qRecord.qFound');
        assert.match(await found.innerText(), /Rua das Flores, 12/);
        await found.locator("[data-register]").click();
        assert.equal(await found.locator("[data-mark]:visible").count(), 2);
        await fecharGaveta();
        // Um resumo por assunto. O detalhe mostra toda a lista do novo ao antigo.
        for (const [key, size] of [["telefones", 7], ["emails", 3], ["enderecos", 17]]) {
            const card = p.locator(`[data-topic="${key}"]`);
            assert.equal(await card.locator(".qPreview strong").count(), 1);
            assert.equal(await card.locator(".qCount").textContent(), String(size));
            await card.locator(".qMore").click();
            assert.equal(await p.locator("#sheet .qRecord").count(), size);
            assert.match(await p.locator("#sheet .qRecord").first().innerText(), /Quod[\s\S]*19\/12\/2026/);
            await fecharGaveta();
        }
        await p.locator('[data-topic="familia"] .qOpen').click();
        assert.match(await p.innerText(".qRecord .qLabel"), /Possível Parentesco/);
        assert.doesNotMatch(await p.innerText(".qRecord"), /Mãe/);
        await fecharGaveta();
        assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        const boardPanel = async selector => {
            await p.click(".root");
            await p.click("#sheet " + selector);
            const ready = { "[data-catalog]": ".sourceRow", "#hits": ".qShared", "[data-sources]": "#originFind" };
            await p.waitForSelector(ready[selector]);
            assert.equal(await p.locator(".board [data-tab], .board [role=tab]").count(), 0);
        };
        async function check(name) {
            await p.mouse.move(0, 0);
            assert.equal(
                await p
                    .locator("#sheet")
                    .evaluate((el) => el.scrollWidth <= el.clientWidth),
                true,
                name,
            );
            await p
                .locator("#sheet img:visible")
                .evaluateAll((imgs) =>
                    Promise.all(
                        imgs
                            .filter(
                                (im) =>
                                    im.getBoundingClientRect().y < innerHeight,
                            )
                            .map((im) => im.decode()),
                    ),
                );
            if (process.env.ESTUDIO_CAPTURAS)
                await p.locator(".board .gaveta").screenshot({
                    path: `${process.env.ESTUDIO_CAPTURAS}/aba-${width}-${name}.png`,
                });
        }
        await boardPanel("[data-catalog]");
        await check("consultas");
        // O selo da plataforma: a palavra e as usadas sobre o total, o período no nome acessível.
        const quota = p.locator('#list [data-fonte=cadastro_quod] .seloConsumo');
        assert.equal(await quota.textContent(), "Na Cota27/150no Mês");
        assert.equal(await quota.getAttribute("aria-label"), "Na Cota, 27 de 150 Usadas no Mês");
        assert.equal(await p.locator('#list [data-fonte=protestos] .seloConsumo .seloApoio').textContent(), "12/175");
        assert.equal(await p.locator("#list .stamp img:visible").count(), 5);
        await p.fill("#find", "receita situacao");
        assert.equal(await p.locator(".sourceRow").count(), 1);
        await p.click("[data-star=cadastro_pf]");
        await p.click("#reset");
        await p.click("[data-mode=fav]");
        assert.equal(await p.locator(".sourceRow").count(), 1);
        await p.click("[data-mode=past]");
        assert.equal(await p.locator(".sourceOpen").getAttribute("data-fonte"), "cadastro_pf");
        await p.click("#reset");
        await p.click("#refine");
        await p.selectOption("#category", "Dívidas");
        await p.selectOption("#scope", "Federal");
        assert.equal(await p.locator(".sourceOpen").getAttribute("data-fonte"), "pgfn");
        await p.click("#reset");
        await p.selectOption("#state", "board");
        assert.equal(await p.locator(".sourceOpen").getAttribute("data-fonte"), "cadastro_quod");
        await fecharGaveta();
        await boardPanel("#hits");
        await check("pista");
        assert.equal(await p.locator('.qRow[data-person="info_28"] .qInitials').textContent(), "HT");
        assert.equal(await p.locator(".qRows [href='#caso/42']").count(), 1);
        await p.click("#notes");
        await p.click(".changes summary");
        await p.waitForSelector(".change");
        await p.click(".newLink summary");
        await p.waitForSelector("#rel input");
        await fecharGaveta();
        await boardPanel("[data-sources]");
        await check("fontes");
        await p.fill("#originFind", "horizonte");
        assert.equal(await p.locator(".trail:visible").count(), 1);
        await p.fill("#originFind", "");
        await p.click("[data-mode=records]");
        assert.equal(await p.locator("[href='/pdf']:visible").count(), 1);
        await fecharGaveta();
        await p.click("#theme");
        for (const [selector, name] of [["[data-catalog]", "consultas"], ["#hits", "pista"], ["[data-sources]", "fontes"]]) {
            await boardPanel(selector);
            await check(name + "-dark");
            if (selector === "[data-catalog]") assert.equal(await p.locator(".star[aria-pressed=true]").count(), 1);
            await fecharGaveta();
        }
        if (width === 390) {
            // Simula a saída da página para que o próximo clique faça nova leitura da ficha.
            await p.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pagehide", { persisted: true })));
            // Um retorno para outro documento não pode trocar a identificação do nó.
            await p.route("**/estudio/ficha/1", r => r.fulfill({ json: {
                ...responses.ficha, p: { id: 1, nome: "Outra Empresa", documento: "04252011000110" },
            } }), { times: 1 });
            await p.click(".root");
            await p.locator("#sheet").getByText("Documento divergente. Reabra o caso.").waitFor();
            assert.equal(await p.locator(".board .gaveta .selo").textContent(), "MT");
            assert.doesNotMatch(await p.innerText(".board .gaveta .gt"), /Outra Empresa/);
            await fecharGaveta();
        }
        await p.route("**/estudio/caso/1", (r) =>
            r.fulfill({
                json: {
                    ...responses.caso,
                    // O CPF da ficha prevalece sobre um tipo desatualizado no nó.
                    rede: { ...rede, nos: rede.nos.map(n => n === root ? { ...n, tipo_pessoa: "PJ" } : n) },
                    pistas: ["info_7", "info_9", "info_12"].map((meio) => ({
                        ...responses.caso.pistas[0],
                        meio,
                    })),
                },
            }),
        );
        await p.reload();
        await p.waitForSelector(".root");
        await p.click(".root");
        assert.equal(await p.locator(".board .gaveta .selo").textContent(), "MT");
        assert.match(await p.innerText("#sub"), /^CPF 529\.982\.247-25/);
        await p.click("#hits");
        await p.selectOption("#leadKind", "home");
        assert.equal(await p.locator(".qRow[data-contact]:visible").count(), 1);
        await p.fill("#leadFind", "ausente");
        await p.waitForSelector("#leadEmpty");
        await p.click('.board [data-a="back"]');
        await p.click(".profileLink");
        await p.waitForSelector(".profile");
        const shot = async (theme) => {
            await p.mouse.move(width - 3, 5);
            assert.ok(
                await p.evaluate(
                    () =>
                        document.querySelector("#content").scrollWidth <=
                        document.querySelector("#content").clientWidth,
                ),
            );
            if (process.env.ESTUDIO_CAPTURAS)
                await p.screenshot({
                    path: `${process.env.ESTUDIO_CAPTURAS}/perfil-${width}-${theme}.png`,
                });
        };
        assert.match(await p.locator(".vDocument").textContent(), /CPF 529\.982\.247-25/);
        await p.click(".vDocument button");
        assert.equal(await p.evaluate(() => window.lastCopy), root.documento);
        await shot("dark");
        if (width <= 820) await p.click("#menu");
        else await p.hover("#rail #brand");
        await p.waitForSelector("#rail strong");
        if (width <= 820) await p.keyboard.press("Escape");
        else await p.mouse.move(540, 50);
        await p.waitForSelector("#rail strong", { state: "hidden" });
        await p.click("#theme");
        await navigateRail("pessoas", "#menu");
        await p.click('[data-row="1"]');
        await p.waitForSelector(".profile");
        await shot("light");
        await p.click("[data-view='1']");
        await p.waitForSelector(".vGraph .vShared");
        await avatar(".vGraph .center", "PF");
        await avatar(".vGraph .vShared + .vNode", "PF");
        await avatar(".vGraph .branches > div:last-child .vNode", "PJ");
        await p.click("[data-evidence='0']");
        await p.waitForSelector("#pfSources");
        await p.waitForFunction(() =>
            Array.from(
                document.querySelectorAll("#pfSources .evidence img"),
            ).some((img) => img.naturalWidth > 0),
        );
        assert.equal(
            await p
                .locator("#pfSources .evidence .grow")
                .first()
                .evaluate((el) => getComputedStyle(el).fontWeight),
            "400",
        );
        await p.click("[data-view='0']");
        assert.ok(await p.locator(".pfIndex button").count());

        const first = p.locator(".pfContact").first();
        const actions = first.locator(".pfTools button");
        const fields = (id) => p.locator(`.pfContact[data-contact-id="info_${id}"] .pfFields > div`)
            .evaluateAll(items => items.map(field => [field.querySelector("dt").textContent, field.querySelector("dd").textContent]));
        assert.deepEqual(await fields(27), [
            ["Logradouro", "Rua das Flores, 17"], ["Complemento", "Apto. 104"], ["Bairro", "Jardim das Palmeiras"],
            ["Cidade", "Campinas/SP"], ["CEP", "13000-000"],
        ]);
        assert.deepEqual(await fields(11), [["Endereço", "Rua das Flores, 1"]]);
        assert.deepEqual(await fields(7), [["Número", "(11) 90000-0007"], ["Tipo", "Celular"]]);
        assert.deepEqual(await fields(1), [["Número", "(11) 3000-1111"], ["Tipo", "Fixo"]]);
        assert.deepEqual(await fields(2), [["Número", "(11) 9****-0002"]]);
        assert.deepEqual(await fields(10), [["E-mail", "teste3@example.org"]]);
        assert.equal(await first.locator(".seenDate").innerText(), "Visto em 19/12/2026");
        assert.equal(await p.locator('[data-contact-id="info_1"] .seenDate').textContent(), "Sem Data");
        assert.equal(await p.locator('[data-contact-id="info_1"] .pfHint').textContent(), "Mesmo Número de Bia Nunes");
        assert.equal(await p.locator(".pfRow[data-kind=home] .pfMore").first().innerText(), "Ver Mais 16");
        assert.equal(await p.locator(".pfProgress").textContent(), "Consultas feitas por seção.");
        assert.doesNotMatch(await p.locator("#pfV4").innerText(), /—| · /);
        await conferirCor(first.locator(".pfTools [data-register] svg"), "var(--icone)");
        assert.equal(
            await first
                .locator(".seenDate")
                .evaluate((el) => getComputedStyle(el).fontSize),
            "14px",
        );
        const dims = await actions.evaluateAll((els) =>
            els.map((el) => el.getBoundingClientRect().toJSON()),
        );
        assert.equal(dims.length, 2);
        assert.equal(dims[0].y, dims[1].y);
        assert.ok(dims[0].height >= (width <= 820 ? 44 : 32));
        assert.ok(dims[1].height >= (width <= 820 ? 44 : 36));
        await actions.first().click();
        assert.equal(await p.evaluate(() => window.lastCopy), longAddress);
        if (width <= 820) {
            await p.click("[data-index]");
            await p.click(".jumpTo:has-text('Telefones')");
            assert.ok(
                await p
                    .locator(".pfRow[data-kind=telefone]")
                    .evaluate(
                        (el) =>
                            el.getBoundingClientRect().top >=
                            document
                                .querySelector("#pfNav")
                                .getBoundingClientRect().bottom -
                                1,
                    ),
            );
            const addresses = p.locator(
                ".pfRow[data-kind=home]:has(.pfContact)",
            );
            assert.equal(await addresses.locator(".pfItem:visible").count(), 1);
            await addresses.locator(".pfMore").click();
            assert.equal(
                await addresses.locator(".pfItem:visible").count(),
                17,
            );
            await addresses.locator(".pfMore").click();
            if (width === 390) {
                await p.setViewportSize({ width: 844, height: 390 });
                await p.waitForFunction(
                    () =>
                        document.querySelectorAll(
                            ".pfRow[data-kind=home]:has(.pfContact) .pfItem:not([hidden])",
                        ).length === 1,
                );
                await p.setViewportSize({ width: 390, height: 900 });
                await p.waitForFunction(
                    () =>
                        document.querySelectorAll(
                            ".pfRow[data-kind=home]:has(.pfContact) .pfItem:not([hidden])",
                        ).length === 1,
                );
            }
            await p.click("[data-view='3']");
            assert.ok(
                await p
                    .locator("#pfNote")
                    .evaluate((el) => el === document.activeElement),
            );
        }
        await p.click("[data-view='0']");
        await p.fill("#pfFind", "Helena Teles");
        await p.locator('.pfContact a[href="#perfil/2"]').first().click();
        assert.equal(await p.getAttribute("#pfReturn", "aria-label"), "Voltar para Ficha Anterior");
        await p.click("#pfReturn");
        await p.waitForSelector("#pfReturn", { state: "detached" });
        await p.waitForSelector("#pfFind");
        assert.equal(await p.inputValue("#pfFind"), "Helena Teles");
        await p.fill("#pfFind", "Rua das Flores, 12");
        await p.waitForSelector(".pfContact:has-text('Rua das Flores, 12')");
        await p.fill("#pfFind", "");
        await p.click("[data-mode=new]");
        const atalho = p.locator("[data-check=quod] .seloConsumo");
        assert.equal(await atalho.textContent(), "Na Cota27/150no Mês");
        assert.ok(await atalho.evaluate(el => el.getBoundingClientRect().right <= innerWidth));
        await p.click("[data-check=quod]");
        assert.match(await p.locator('.gaveta .op[data-fonte=cadastro_quod] .pr').textContent(), /^Na Cota\d+\/150(no Mês)?$/);
        await fecharGaveta();
        await p.waitForSelector('.offerLine button[data-consultar=protestos]');
        assert.match(await p.locator('.offerLine button[data-consultar=protestos] .seloConsumo').getAttribute("title"), /\. Conta 2 por Alvo$/);
        const assertPrices = async (selector) => {
            const amounts = await p.locator(selector).evaluateAll((items) =>
                items.map((item) => {
                    const badge = item.querySelector(".seloConsumo");
                    const r = document.createRange();
                    r.selectNodeContents(badge || item.lastChild);
                    return (
                        // O selo de consumo tem 32 px de altura e não quebra linha.
                        (badge ? badge.offsetHeight <= 32 && badge.scrollWidth <= badge.clientWidth + 1 : r.getClientRects().length === 1) &&
                        item.scrollWidth <= item.clientWidth + 1 &&
                        item.getBoundingClientRect().right <= innerWidth
                    );
                }),
            );
            assert.ok(
                amounts.length && amounts.every(Boolean),
                selector + " @ " + width + " " + JSON.stringify(amounts),
            );
        };
        await assertPrices(
            ".offerLine .offerPrice:visible, .pfOffer .offerAmount:visible",
        );
        assert.equal(await p.locator(".pfContact:visible").count(), 0);
        await p.click("[data-mode=results]");
        assert.equal(await p.locator(".pfOffers:visible").count(), 0);
        await p.click("[data-mode=all]");
        const registrar = actions.last();
        await registrar.click();
        const registro = await conferirGaveta(p, "Registrar Tentativa", "Salvar no Caso");
        assert.ok(await registro.locator(".pe button").isDisabled());
        assert.match(await registro.locator(".modoDados").innerText(), /Caso de Exemplo/);
        await registro.locator("textarea").fill("Descartar rascunho");
        await escaparGaveta(p, registrar);
        assert.equal(await p.inputValue("#pfNote"), "");
        const tentativa = async escolha => {
            await registrar.click();
            await registro.locator(`[data-choice="${escolha}"]`).click();
            if (escolha === "sem_resposta") await registro.locator("textarea").fill("Caixa postal");
            assert.equal(await registro.locator("[aria-pressed=true]").count(), 1);
            const gravacao = p.waitForRequest(r => r.method() === "PUT" && r.url().endsWith("/estudio/perfil/1"));
            await registro.locator(".pe button").click();
            const dados = (await gravacao).postDataJSON();
            assert.equal(dados.nota, "Caixa postal");
            assert.equal(dados.marcas[dados.tentativa], escolha);
            await registro.waitFor({ state: "detached" });
        };
        await tentativa("sem_resposta");
        await p.waitForSelector(".pfContact[data-status=sem_resposta]");
        await tentativa("descartado");
        await p.waitForSelector(".pfContact[data-status=descartado]");
        await first.locator(".pfUndo").click();
        await p.waitForSelector(".pfContact[data-status=descartado]", {
            state: "detached",
        });
        assert.equal(await first.getAttribute("data-status"), "sem_resposta");
        await tentativa("confirmado");
        await p.waitForSelector(".pfState .badge");
        await p.click("[data-view='3']");
        assert.equal(await p.innerText("#studioActions #pfConsult"), "Consultar");
        assert.ok(await p.isHidden("#pfSummaryConsult"));
        await p.fill("#pfNote", "Nota de teste");
        await p.click("#saveNote");
        await p.getByText("Salvo", { exact: true }).waitFor();
        assert.equal(stored.nota, "Nota de teste");
        assert.equal(Object.values(stored.marcas)[0], "confirmado");
        await p.click(".vOptions summary");
        assert.ok(await p.isVisible(".vOptions #pfPrint"));
        await p.keyboard.press("Escape");
        assert.ok(await p.isVisible(".vOptions summary:focus"));
        // O PDF vem do servidor, com os comprovantes; a tela não imprime mais a si mesma.
        await p.route("**/estudio/ficha/1/pdf", (r) => r.fulfill({ body: "%PDF-1.4 teste", headers: {
            "Content-Type": "application/pdf", "Content-Disposition": 'attachment; filename="ficha-pessoa-52998224725.pdf"',
        } }), { times: 1 });
        await p.click(".vOptions summary");
        const [baixado] = await Promise.all([p.waitForEvent("download"), p.click(".vOptions #pfPrint")]);
        assert.equal(baixado.suggestedFilename(), "ficha-pessoa-52998224725.pdf");
        assert.equal(await p.evaluate(() => document.querySelector(".vOptions").open), false);
        assert.equal(await p.isDisabled(".vOptions #pfPrint"), false);
        await p.click("#pfConsult");
        await p.waitForSelector(".gaveta .objetivos");
        await fecharGaveta();
        await p.click('[data-view="0"]');
        await p.click("#allSources");
        await p.waitForSelector(".sourceRow");
        await conferirGaveta(p, "Todas as Fontes", null, "largo");
        await assertPrices(".gaveta #sheet .offerAmount:visible");
        await escaparGaveta(p, p.locator("#allSources"));
        await p.click("[data-view='1']");
        await p.click("#toBoard");
        await p.waitForSelector(".root");
        // Sem vínculos, a sugestão de empresas usa a base nacional mesmo com JUCESP disponível.
        const catalog = [
            ...responses.catalogo.filter((c) => c.chave !== "cadastro_pf"),
            { chave: "investigativa_cpf", nome: "Fonte privada", preco_label: "27/150 especiais usadas no mês", valor: 9.90, cota: { eixo: "especiais", usado: 27, limite: 150, restante: 123, quando: "no mês", cheia: false }, url: "/atualizar-contatos" },
            { chave: "cnd_estadual", nome: "CND Estadual", preco_label: "12/175 usadas hoje", cota: { usado: 12, limite: 175, quando: "hoje", cheia: false }, url: "/estadual?fonte=cnd_estadual" },
            { chave: "cnd_municipal", nome: "CND Municipal", url: "/municipal?fonte=cnd_municipal" },
            { chave: "car_imovel", nome: "CAR", url: "/car" },
            { chave: "car_demonstrativo", nome: "Demonstrativo do CAR", url: "/demonstrativo" },
            { chave: "ofac_sancoes", nome: "OFAC", grupo: "Integridade e sanções", url: "/ofac", preco_label: "175/175 usadas hoje, R$ 0,50", cota: { eixo: "consultas", usado: 175, limite: 175, diaria: true, quando: "hoje", cheia: true, valor: 0.50 } },
            ...Array.from({ length: 7 }, (_, i) => ({ chave: "ambiental_" + i, nome: "Consulta ambiental " + i, grupo: "Ambiental", url: "/ambiental/" + i })),
            { chave: "jucesp_nire_socio", nome: "JUCESP", url: "/jucesp" },
            { chave: "participacao_societaria", marca: brand, nome: "Participação societária (Receita Federal, base nacional)", url: "/rfb", preco_label: "Grátis" },
            { chave: "tjsp_eproc_distribuicao_primeiro_grau", nome: "TJSP · 1º grau", url: "/distribuicao" },
        ];
        await p.route("**/estudio/catalogo/1", (r) => r.fulfill({ json: catalog }));
        await p.route("**/estudio/catalogo/1?familias=1", (r) => r.fulfill({ json: catalog }));
        await p.route("**/estudio/perfil/1", (r) => r.fulfill({ json: {
            ...responses.perfil, locais: [{ chave: "cnd_estadual", uf: "SP" }, { chave: "cnd_municipal", uf: "SP", municipio: "São Paulo" }], rede: { ...rede,
                arestas: [
                    ...rede.arestas.map((e) => e.rotulo === "Mãe" ? { ...e, vinculo: "mae_informada" } : e),
                    { ...rede.arestas[26], id: "outra_fonte", fonte: "investigativa_cpf", visto_em: null },
                    { ...rede.arestas[26], id: "mesma_fonte" },
                    { ...rede.arestas[6], id: "telefone_duplo", fontes: ["cadastro_quod", "investigativa_cpf"] },
                    { ...rede.arestas[9], id: "email_repetido" },
                ],
                nos: [
                { ...root, meta: {
                    situacao_cadastral: "Regular", nascimento: "01/01/1980", idade: "42",
                    profissao: "SEM DESCRIÇÃO.", estado_civil: "CASADA",
                } },
                ...rede.nos.filter((n) => n !== root && n.tipo_pessoa !== "PJ"),
            ] },
        } }));
        await p.route("**/estudio/ficha/1", (r) => r.fulfill({ json: {
            ...responses.ficha, dados: {
                ...responses.ficha.dados, situacao: null, obito: null,
                identidade: [
                    { label: "Nome", valor: "MARINA  TELES ANDRADE", fontes: [
                        { chave: "investigativa_cpf", origem: "Fonte privada", consultado_em: "18/12/2026 14:50", detalhes_url: "/nome-privado" },
                        { chave: "cadastro_quod", origem: "Quod", consultado_em: "18/12/2026 11:00", detalhes_url: "/nome-quod" },
                    ] },
                    { label: "Nascimento", valor: "01/01/1980", fontes: [
                        { chave: "cadastro_pf", origem: "Receita Federal", consultado_em: "10/12/2026 10:00", detalhes_url: "/app/consulta/lote/21?fonte=cadastro_pf" },
                        { chave: "cadastro_quod", origem: "Quod", consultado_em: "12/12/2026 14:00", detalhes_url: "/origem-quod" },
                    ] },
                    { label: "Fonte de renda", valor: "Salário", fontes: [
                        { chave: "renda_presumida", origem: "Sollos", consultado_em: "12/12/2026", detalhes_url: "/renda" },
                    ] },
                    { label: "Mãe", valor: "HELENA TELES", fontes: [
                        { chave: "cadastro_pf", origem: "Receita Federal", detalhes_url: "/app/consulta/lote/21?fonte=cadastro_pf" },
                        { chave: "investigativa_cpf", origem: "Fonte privada", consultado_em: "18/12/2026 14:50", detalhes_url: "/app/consulta/lote/22?fonte=investigativa_cpf" },
                    ] },
                    { label: "Profissão", valor: "SEM DESCRIÇÃO." },
                    { label: "Estado civil", valor: "Casada" },
                    { label: "Nascimento", valor: "02/01/1980", fontes: [
                        { chave: "investigativa_cpf", origem: "Fonte privada", consultado_em: "15/12/2026", detalhes_url: "/app/consulta/lote/22?fonte=investigativa_cpf" },
                    ] },
                ],
                historico: [
                    { ...responses.ficha.dados.historico[0], estado: "Consulta indisponível", resultado_rotulo: null },
                    ...responses.ficha.dados.historico,
                    { chave: "protestos", origem: "Protestos", estado: "Consulta indisponível", detalhes_url: "/erro", indicador: { estado: "atencao", hex: "#b45309", label: "Consulta indisponível" } },
                    { chave: "pgfn_devedores", origem: "Dívida ativa da União", estado: "Consultado", consultado_em: "19/12/2026 15:30", detalhes_url: "/pgfn-anterior", indicador: { estado: "irregular", hex: "#dc2626", label: "Irregular" } },
                    { chave: "cadin_nacional", origem: "CADIN Nacional", estado: "Consultado", consultado_em: "20/12/2026 15:30", detalhes_url: "/cadin", indicador: { estado: "irregular", hex: "#dc2626", label: "Irregular" } },
                    { chave: "investigativa_cpf", origem: "Fonte privada", estado: "Consultado", consultado_em: "18/12/2026 14:50", detalhes_url: "/app/consulta/lote/22?fonte=investigativa_cpf", indicador: { estado: "informativo", hex: "#64748b", label: "Consulta concluída" } },
                    { chave: "cadastro_quod", origem: "Quod", estado: "Consulta em andamento", detalhes_url: "/pendente" },
                ],
            },
        } }));
        await p.goto("http://localhost/app/investigacao/estudio#perfil/1");
        // A próxima massa tem histórico próprio. O hash só navega dentro do documento
        // atual e a gaveta pode reaproveitar as leituras anteriores por dois minutos.
        await p.reload();
        const company = p.locator('.offerLine[data-kind="empresa"]');
        // O catálogo só é solicitado quando as ofertas se aproximam da área visível.
        await company.first().scrollIntoViewIfNeeded();
        await company.locator('button[data-consultar=participacao_societaria]').waitFor();
        await p.locator(".vHero").scrollIntoViewIfNeeded();
        const progress = () => p.locator(".pfIndex button span").allTextContents();
        assert.equal(await p.locator('[data-preset=jucesp_nire_socio], #pfOptions button[data-consultar=jucesp_nire_socio]').count(), 0);
        assert.equal(await p.locator('[data-preset=car_imovel], #pfOptions button[data-consultar=car_imovel], #pfOptions button[data-consultar=car_demonstrativo]').count(), 0);
        const ofac = p.locator('#pfOptions button[data-consultar=ofac_sancoes]');
        assert.equal(await ofac.count(), 1);
        // Cota cheia: o selo cinza diz que acabou e o preço que a fonte passa a custar vai ao lado.
        assert.match(await ofac.locator(".seloAcabou").textContent(), /^Cota (do Dia )?Acabou$/);
        assert.equal(await ofac.locator(".seloAcabou").getAttribute("title"), "175 de 175 Usadas Hoje");
        assert.match(await ofac.locator(".seloPago").textContent(), /R\$\s0,50/);
        const order = (key) => p.locator(`[data-preset="${key}"]`).locator("..").locator("[data-preset]").evaluateAll((rows) => rows.map((r) => r.dataset.preset));
        assert.deepEqual(await order("sigef_parcelas"), ["sigef_parcelas", "inpi_marcas_titular", "pesquisa_previa_bens"]);
        assert.deepEqual(await order("cnd_federal"), ["cnd_federal", "cndt", "mte_certidao_debitos", "cnd_estadual", "cnd_municipal"]);
        const expected = ["0/1", "1/1", "1/1", "0/1", "0/3", "0/1", "2/4", "0/5", "0/1", "0/4"];
        for (const [key, href] of [["pgfn_devedores", "/pgfn-anterior"], ["cadin_nacional", "/cadin"]]) {
            const signal = p.locator(`.pfSignal[data-source="${key}"]`);
            assert.equal(await signal.getAttribute("href"), href);
            assert.match(await signal.locator(".sourceStatus").innerText(), /^(PGFN|CADIN) Irregular$/);
            assert.equal(await signal.locator("i").getAttribute("style"), "background-color:#dc2626");
        }
        assert.match(await p.locator('.pfSignal[data-source="cadin_nacional"]').getAttribute("title"), /20\/12\/2026/);
        assert.equal(await p.locator(".pfSignal").count(), 2);
        assert.equal(await p.locator('.pfSignal[data-source="protestos"]').count(), 0);
        assert.ok(await p.locator('[data-judicial="1"]').isDisabled());
        assert.equal(await p.locator(".pfMeter b").innerText(), "4 de 22");
        assert.equal(await p.locator('#pfPlaces [data-consultar=cnd_estadual][data-uf=SP] .seloConsumo .seloApoio').textContent(), "12/175");
        assert.equal(await p.locator('#pfPlaces [data-consultar=cnd_municipal][data-uf=SP][data-municipio="São Paulo"]').count(), 1);
        assert.deepEqual(await progress(), expected);
        for (const [href, state, hex] of [
            ["/cadin", "irregular", "#dc2626"],
            ["/pgfn-anterior", "irregular", "#dc2626"],
            ["/erro", "atencao", "#b45309"],
        ]) {
            const result = p.locator(`.pfResult[href="${href}"] .sourceStatus`);
            assert.equal(await result.getAttribute("data-estado-visual"), state);
            assert.equal(await result.locator("i").getAttribute("style"), "background-color:" + hex);
        }
        const federal = p.locator("[data-preset=cnd_federal]");
        const disabled = federal.getByRole("button", { name: "Indisponível" });
        assert.ok(await disabled.isDisabled());
        await disabled.locator("svg").waitFor();
        assert.equal(await disabled.evaluate((b) => getComputedStyle(b).cursor), "not-allowed");
        const personal = p.locator(".pfRow").filter({ has: p.getByText("Dados Pessoais", { exact: true }) });
        assert.doesNotMatch(await p.locator(".vDocument").innerText(), /anos/);
        const nameSources = p.locator(".pfIdentity #pfNameSources");
        assert.equal(await nameSources.innerText(), "2 Fontes");
        assert.equal(await nameSources.getAttribute("data-tone"), "gray");
        assert.equal(await personal.getByText(/^Nome( da ficha)?$/).count(), 0);
        await nameSources.focus();
        await p.keyboard.press("Enter");
        await conferirGaveta(p, "Fontes do Nome");
        assert.equal(await p.locator('.gaveta[open] a[href="/nome-privado"]').innerText(), "Fonte Privada, 18/12/2026");
        assert.equal(await p.locator('.gaveta[open] a[href="/nome-quod"]').innerText(), "Quod, 18/12/2026");
        await escaparGaveta(p, nameSources);
        assert.equal(await personal.locator(".pfItem").count(), 4);
        assert.equal(await personal.getByText("Divergência").count(), 2);
        assert.equal(await personal.getByText("2 fontes").count(), 1);
        assert.equal(await personal.getByText("Estimativa Sollos").count(), 1);
        assert.match(await personal.locator('a[href="/origem-quod"]').innerText(), /Quod, 12.12.2026/);
        const where = p.locator('.pfSection[data-kind=pin]');
        assert.equal(await where.locator(".pfRow").count(), 3);
        assert.equal(await where.locator('[data-contact-id="info_7"] .pfHint').innerText(), "Mesmo Número da Mãe, Helena Teles");
        assert.equal(await where.locator(".pfRow[data-kind=home] .pfContact").count(), 17);
        assert.equal(await where.locator(".pfRow[data-kind=telefone] .pfContact").count(), 7);
        for (const kind of ["home", "telefone", "email"]) {
            const contact = where.locator(`.pfRow[data-kind=${kind}] .pfContact`).first();
            assert.equal(await contact.locator('.stamp img[src$="quod-estudio.png"]').count(), 1);
            assert.ok(await contact.evaluate((el) => {
                const logo = el.querySelector(".stamp").getBoundingClientRect();
                const value = el.querySelector(".pfValue").getBoundingClientRect();
                return logo.width === 34 && logo.height === 24 && logo.top > value.bottom;
            }));
        }
        assert.equal(await personal.locator('a[href="/origem-quod"] > .stamp img').count(), 1);
        assert.equal(await where.locator(".pfRow[data-kind=email] .pfAgreement").count(), 0);
        assert.deepEqual(await where.locator(".pfAgreement").allTextContents(), ["2 fontes", "2 fontes"]);
        const family = p.locator(".pfSection[data-kind=users]");
        assert.equal(await family.locator(".pfAgreement").innerText(), "2 fontes");
        const kin = await family.innerText();
        assert.equal(kin.match(/Mãe/g)?.length, 1);
        assert.equal(kin.match(/Fonte Privada/g)?.length, 1);
        assert.match(kin, /Indício/);
        assert.doesNotMatch(kin, /Consulta concluída|19,90/);
        await family.locator("[data-check=parentes]").click();
        await p.locator(".gaveta [data-resultado=investigativa_cpf]").waitFor();
        const consultarDeNovo = p.locator(".gaveta .op[data-fonte=investigativa_cpf]");
        assert.equal(await consultarDeNovo.getAttribute("aria-pressed"), "true");
        assert.match(await consultarDeNovo.locator(".pr").textContent(), /^Na Cota\d+\/\d+(no Mês|Hoje)?$/);
        await fecharGaveta();
        assert.equal(await p.locator('.pfRow[data-kind=home] [data-preset=cadastro_quod]').count(), 1);
        await p.click('[data-check=quod]');
        assert.equal(await p.locator(".gaveta .op:disabled .pr").innerText(), "Em andamento");
        await fecharGaveta();
        await p.click('[data-check=complemento]');
        await p.locator(".gaveta .op").getByText("Sollos (Estimativa)").waitFor();
        assert.doesNotMatch(await p.locator(".gaveta #options").innerText(), /Nascimento|Estado Civil|Mãe/i);
        await fecharGaveta();
        assert.equal(await personal.locator("xpath=preceding-sibling::*[1]").getAttribute("data-preset"), "cadastro_pf");
        const details = await personal.locator("..").textContent();
        for (const value of ["01/01/1980", "02/01/1980", "Casada"])
            assert.equal(details.toLowerCase().split(value.toLowerCase()).length, 2);
        assert.equal(await p.locator(".pfRelation").getByText("Helena Teles", { exact: true }).count(), 1);
        assert.doesNotMatch(details, /SEM DESCRIÇÃO/i);
        assert.equal(await federal.locator("a").count(), 0);
        await p.locator('[data-preset=cadastro_pf] a[href="/app/consulta/lote/21?fonte=cadastro_pf"]').waitFor();
        assert.match(await p.locator("[data-preset=cadastro_pf]").innerText(), /Indisponível/);
        assert.equal(await p.locator("[data-preset=cadastro_quod] a").count(), 0);
        // Fonte fora do ar vai para o bloco fechado, sem ação de compra.
        await p.locator('.pfOffline [data-preset=protestos] .pfAvailability:text("Fora do Ar")').waitFor({ state: "attached" });
        await p.locator('[data-preset=tjsp_eproc_distribuicao_primeiro_grau] button[data-consultar=tjsp_eproc_distribuicao_primeiro_grau]').waitFor();
        assert.deepEqual(await p.locator(".vTags [data-falta]").evaluateAll(bs => bs.map(b => [b.innerText.trim(), b.ariaLabel])), [
            ["Situação do CPF", "Situação Não Consultada. Consultar Situação do CPF"], ["Óbito", "Óbito Não Informado. Consultar Óbito"]]);
        assert.equal(await p.locator(".pfSummary .vTags button[data-check]").count(), 2);
        assert.equal(await p.locator(".vTags svg").count(), 2);
        await p.click('[data-check="cadastro"]');
        await p.locator(".gaveta [data-resultado=cadastro_pf]").waitFor();
        await p.locator(".gaveta .op:disabled").waitFor();
        await fecharGaveta();
        await p.click('[data-check="obito"]');
        await p.locator(".gaveta #direct").waitFor();
        assert.equal(await p.locator(".gaveta .op:disabled").count(), 2);
        await fecharGaveta();
        const explore = p.locator("#pfExplore");
        await explore.fill("sancoes");
        await p.locator('#pfOptions button[data-consultar=ofac_sancoes]').waitFor();
        await explore.fill("inexistente");
        await p.waitForSelector("#pfExtraEmpty");
        await explore.fill("");
        const group = p.locator(".pfTopic").filter({ hasText: "Ambiental" });
        await group.locator("summary").click();
        assert.equal(await group.locator(".pfOffer:visible").count(), 5);
        await group.locator("button.plain").click();
        assert.equal(await group.locator(".pfOffer:visible").count(), 7);
        await group.locator("summary").click();
        await p.fill("#pfFind", "ofac");
        await p.locator('#pfOptions button[data-consultar=ofac_sancoes]').waitFor();
        await p.fill("#pfFind", "");
        assert.doesNotMatch(await personal.locator("..").innerText(), /\bRegular\b/i);
        for (const theme of ["light", "dark"]) {
            const sizes = await p.locator(".pfPaper .offerPrice:visible").evaluateAll((buttons) =>
                buttons.map((b) => [b.offsetHeight, b.offsetWidth, b.scrollWidth <= b.clientWidth + 1]));
            assert.ok(sizes.every(([h, w, fits]) => h === (width <= 720 ? 48 : 44) && w === sizes[0][1] && fits), JSON.stringify(sizes));
            const x = (await p.locator(".pfData:visible").first().boundingBox()).x;
            for (const source of await p.locator(".offerInfo:visible").all())
                assert.ok(Math.abs((await source.boundingBox()).x - x) < 1);
            await company.locator("button.offerPrice").focus();
            await company.locator("button.offerPrice").hover();
            if (process.env.ESTUDIO_CAPTURAS)
                await company.locator("..").screenshot({
                    path: `${process.env.ESTUDIO_CAPTURAS}/empresas-${width}-${theme}.png`,
                });
            await p.click("#theme");
        }
        // A ação continua acessível ao chegar ao final da ficha.
        await p.locator("#allSources").scrollIntoViewIfNeeded();
        const mobile = await p.locator(".odBarraCelular").count();
        if (mobile) await p.click(".vOptions summary");
        const action = p.locator("#pfSummaryConsult");
        assert.equal(await action.innerText(), "Nova Consulta");
        if (!mobile) assert.ok(await action.evaluate((button) => {
            const rect = button.getBoundingClientRect();
            const search = document.querySelector("#pfFind").getBoundingClientRect();
            return rect.top >= 0 && rect.bottom <= innerHeight && rect.right <= innerWidth &&
                rect.left >= search.right && rect.top < search.bottom && rect.bottom > search.top &&
                button.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
        }));
        await action.click();
        await p.locator(".gaveta .motivos").waitFor();
        assert.equal(await p.locator(".gaveta [data-motivo]").count(), 4);
        await p.locator(".gaveta").getByRole("button", { name: /^Outro/ }).click();
        await p.locator(".gaveta .objetivos").waitFor();
        assert.deepEqual(await p.locator(".gaveta [data-goal]").evaluateAll(botoes => botoes.map(b => b.dataset.goal)),
            ["localizar", "bens", "dividas", "vinculos", "processos", "certidoes", "rural"]);
        await fecharGaveta();
        await p.click("#allSources");
        await p.locator(".sourceOpen[data-fonte=jucesp_nire_socio]").waitFor();
        await p.locator(".sourceOpen[data-fonte=car_imovel]").waitFor();
        await p.waitForSelector("#find");
        await escaparGaveta(p, p.locator("#allSources"));
        await p.click('[data-judicial="0"]');
        await p.waitForSelector(".gaveta .op[data-fonte=tjsp_eproc_distribuicao_primeiro_grau]");
        assert.equal(await p.locator(".gaveta .op[aria-pressed=true]").count(), 2);
        await fecharGaveta();
        catalog.push({ chave: "renda_presumida", nome: "Renda presumida", valor: 0.5, preco_label: "R$ 0,50", url: "/nova-renda" });
        catalog.push(responses.catalogo[0]);
        catalog.push({ chave: "obito_registro", nome: "Registro de óbito", url: "/registro", preco_label: "R$ 8,00" });
        catalog.push({ chave: "cnd_federal", nome: "Certidão federal", url: "/federal", preco_label: "R$ 3,00" });
        await p.reload();
        await federal.scrollIntoViewIfNeeded();
        await federal.locator('button[data-consultar=cnd_federal]').waitFor();
        assert.equal(await disabled.count(), 0);
        await p.click("[data-check=complemento]");
        assert.match(await p.locator('.gaveta .op[data-fonte=renda_presumida] .pr').innerText(), /R\$\s0,50/);
        await fecharGaveta();
        await p.click('[data-check="cadastro"]');
        await p.locator(".gaveta .op[data-fonte=cadastro_pf]:enabled").waitFor();
        await fecharGaveta();
        await p.click('[data-check="obito"]');
        await p.locator(".gaveta .op[data-fonte=obito_registro]:enabled").waitFor();
        await fecharGaveta();
        await p.locator('[data-preset=cadastro_pf] button[data-consultar=cadastro_pf]').waitFor();
        await p.locator('[data-preset=cadastro_pf] a[href="/app/consulta/lote/21?fonte=cadastro_pf"]').waitFor();
        assert.match(await federal.innerText(), /R\$ 3,00/);
        assert.deepEqual(await progress(), expected);
        assert.equal(await p.locator('#pfOptions button[data-consultar=cnd_federal]').count(), 0);
        await p.route("**/estudio/catalogo/1", (r) => r.abort());
        await p.reload();
        await federal.scrollIntoViewIfNeeded();
        await federal.getByText("Catálogo não carregado").waitFor();
        assert.deepEqual(await progress(), expected);
        await p.route("**/estudio/catalogo/1", (r) => r.fulfill({ json: catalog }), { times: 1 });
        await p.locator("#pfOptions").getByRole("button", { name: "Tentar Novamente" }).click();
        await federal.locator('button[data-consultar=cnd_federal]').waitFor();
        assert.deepEqual(await progress(), expected);
        const alert = (chave, estado = "irregular") => ({
            chave, origem: chave, estado: "Consultado", detalhes_url: "/app/consulta/lote/23?fonte=" + chave,
            indicador: { estado, hex: "#dc2626", label: estado },
        });
        const withHistory = async (historico, identidade = []) => {
            await p.route("**/estudio/ficha/1", (r) => r.fulfill({ json: {
                ...responses.ficha, dados: { ...responses.ficha.dados, historico, identidade },
            } }));
            await p.reload();
            await p.waitForSelector(".pfIdentity");
        };
        const privateName = { chave: "investigativa_cpf", origem: "Fonte privada", detalhes_url: "/nome-unico" };
        await withHistory([], [{ label: "Nome", valor: root.rotulo, fontes: [privateName, privateName] }]);
        assert.equal(await nameSources.innerText(), "1 Fonte");
        assert.equal(await nameSources.getAttribute("data-tone"), "gray");
        await nameSources.click();
        assert.equal(await p.locator('.gaveta[open] a[href="/nome-unico"]').count(), 1);
        await escaparGaveta(p, nameSources);
        await withHistory([], [{ label: "Nome", valor: "Marina Andrade", fontes: [privateName] }]);
        assert.equal(await nameSources.count(), 0);
        const divergent = personal.locator(".pfFact").filter({ hasText: "Marina Andrade" });
        assert.match(await divergent.innerText(), /Divergência/);
        assert.equal(await divergent.locator('a[href="/nome-unico"]').count(), 1);
        await withHistory([alert("cadastro_quod", "regular")]);
        assert.equal(await nameSources.count(), 0);
        await p.click("[data-check=quod]");
        await p.locator(".gaveta [data-resultado=cadastro_quod]").waitFor();
        await fecharGaveta();
        assert.equal((await progress())[0], "1/1");
        await withHistory([alert("protestos", "regular"), alert("protestos"),
            { ...alert("pgfn_devedores"), estado: "Consulta em andamento" }, alert("pgfn_devedores"),
            alert("cadin_nacional", "regular")]);
        assert.equal(await p.locator(".pfSignals .pfSignal").count(), 0);
        await withHistory(["protestos", "cnd_federal", "cndt", "cnd_estadual"].map((key) => alert(key)));
        assert.equal(await p.locator(".pfSignal:visible").count(), 3);
        await p.click(".pfSignals summary");
        assert.equal(await p.locator(".pfSignal:visible").count(), 4);
        await p.unroute("**/estudio/ficha/1");
        await p.route("**/estudio/ficha/1", (r) => r.fulfill({ json: {
            ...responses.ficha, p: { ...responses.ficha.p, documento: "04252011000110" },
            dados: { ...responses.ficha.dados, historico: [] },
        } }));
        await p.route("**/estudio/catalogo/1", (r) => r.fulfill({ json: [] }));
        await p.route("**/estudio/perfil/1", (r) => r.fulfill({ json: {
            ...responses.perfil, rede: { ...rede, nos: [root], arestas: [] },
        } }));
        await p.reload();
        await p.locator("[data-preset=cadastro]").first().scrollIntoViewIfNeeded();
        await p.locator("[data-preset=cadastro]").getByText("Indisponível").waitFor();
        await profileIcons("PJ");
        assert.ok(await p.locator(".vDocument button").evaluate(el => el.getBoundingClientRect().right <= innerWidth));
        assert.equal(await p.locator("[data-check=obito], [data-check=complemento]").count(), 0);
        assert.equal(await p.locator(".pfSection[data-kind=pin] .pfRow").count(), 1);
        assert.ok(await p.locator("[data-check=quod]").isDisabled());
        await p.waitForSelector("#pfExtraEmpty");
        assert.equal(await p.locator(".pfMeter b").innerText(), "0 de 20");
        assert.deepEqual(await progress(), ["0/1","0/1","0/1","0/3","0/4","0/5","0/1","0/4"]);
        assert.equal(await p.locator("[data-preset=cadastro_pf], [data-preset=investigativa_cpf], [data-preset=renda_presumida]").count(), 0);
        assert.deepEqual(errors, []);
        await p.close();
        console.log(width, "ok");
    }
} finally {
    await browser.close();
}
