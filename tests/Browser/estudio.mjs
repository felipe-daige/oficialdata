import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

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
add({ tipo_pessoa: "PF", rotulo: "Helena Teles" }, "Mãe", {
    vinculo: "parente_possivel",
    confianca_rotulo: "Indício",
});
add({ tipo_pessoa: "PJ", rotulo: "Atlas Comércio" }, "Presidente", {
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
            nome: "Endereços e telefones",
            grupo: "Contatos",
            esfera: "Privada",
            marca: { nome: "Quod" },
            url: "/quod",
        },
        {
            chave: "protestos",
            nome: "Protestos",
            grupo: "Dívidas",
            esfera: "Nacional",
            marca: { nome: "Cenprot", logo: "/images/orgaos/cenprot.png" },
            url: "/protestos",
        },
        {
            chave: "pgfn",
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

    lista: { casos: [caso] },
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
                    detalhes_url: "/detalhe",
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
responses.ficha.p.id = 1;
responses.ficha.dados.resumo = { idade: 42 };
responses.lista.pessoas = [
    { ...responses.ficha.p, papel: "Alvo", fonte: "Busca direta", origens: 3 },
];
responses.sincronizar = { mais: false };
responses.perfil = {
    rede,
    pessoas: responses.caso.pessoas,
    estado: {},
    revisao: 0,
    caso: 1,
};
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
});
try {
    for (const width of [390, 1440]) {
        const p = await browser.newPage({ viewport: { width, height: 900 } });
        p.setDefaultTimeout(4500);
        const errors = [];
        p.on("pageerror", (err) => errors.push(err.message));
        let stored;
        await p.route("**/*", (route) => {
            const path = new URL(route.request().url()).pathname;
            if (/^\/(css|js|images|binary_files)\//.test(path))
                return route.fulfill({ path: "public" + path });
            if (path.endsWith("estudio"))
                return route.fulfill({
                    contentType: "text/html",
                    body: readFileSync(
                        "resources/views/autenticado/investigacao/estudio.blade.php",
                        "utf8",
                    ).replace(/{{.*?}}/g, "test"),
                });
            if (
                path.endsWith("/perfil/1") &&
                route.request().method() === "PUT"
            ) {
                stored = route.request().postDataJSON();
                return route.fulfill({ json: { revisao: stored.revisao + 1 } });
            }
            const data = responses[path.split("/")[4]];
            return data ? route.fulfill({ json: data }) : route.abort();
        });
        await p.goto("http://localhost/app/investigacao/estudio");
        await p.fill("#caseSearch", "529.982");
        await p.click(".case");
        if (width === 390) await p.click(".root");
        await p.waitForSelector(".subset");
        assert.equal(await p.locator(".record:visible").count(), 4);
        assert.deepEqual(
            await p
                .locator(".subset .records")
                .evaluateAll((els) =>
                    els.slice(0, 3).map((x) => x.children.length),
                ),
            [7, 3, 17],
        );
        assert.match(await p.locator(".record").first().innerText(), /Quod/);
        await p.locator(".more").first().click();
        assert.equal(await p.locator(".record:visible").count(), 9);
        for (const q of [
            "flores 12",
            "11900000001",
            "mae",
            "presidente",
            "ABC1D23",
            "contrato",
            "nascimento",
            "renda presumida",
            "consulta negativa",
        ]) {
            await p.fill("#find", q);
            assert.equal(
                await p.locator(".records>.item:visible").count(),
                1,
                q,
            );
        }
        assert.equal(await p.locator('[href="/pdf"]:visible').count(), 1);
        await p.fill("#find", "");
        await p.click("[data-kind=rede] summary");
        assert.equal(await p.locator("details[open]").count(), 1);
        assert.deepEqual(await p.locator(".role:visible").allTextContents(), [
            "Mãe",
            "Presidente",
        ]);
        assert.equal(
            await p.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
            true,
        );

        const tab = async (name) => {
            await p.click(`[data-tab="${name}"]`);
            await p.waitForSelector("#sheet > *");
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
                await p.locator("#drawer").screenshot({
                    path: `${process.env.ESTUDIO_CAPTURAS}/aba-${width}-${name}.png`,
                });
        }
        await tab("Consultas");
        await check("consultas");
        assert.equal(await p.locator("#list .stamp img:visible").count(), 4);
        await p.fill("#find", "receita situacao");
        assert.equal(await p.locator(".sourceRow").count(), 1);
        await p.click("[data-star=cadastro_pf]");
        await p.click("#reset");
        await p.click("[data-mode=fav]");
        assert.equal(await p.locator(".sourceRow").count(), 1);
        await p.click("[data-mode=past]");
        assert.equal(
            await p.locator(".sourceOpen").getAttribute("href"),
            "/detalhe",
        );
        await p.click("#reset");
        await p.click("#refine");
        await p.selectOption("#category", "Dívidas");
        await p.selectOption("#scope", "Federal");
        assert.equal(
            await p.locator(".sourceOpen").getAttribute("href"),
            "/pgfn",
        );
        await p.click("#reset");
        await p.selectOption("#state", "board");
        assert.equal(
            await p.locator(".sourceOpen").getAttribute("href"),
            "/quod",
        );
        await tab("Análise");
        await check("analise");
        assert.equal(await p.locator(".lead [href='#caso/42']").count(), 1);
        await p.click(".changes summary");
        await p.waitForSelector(".change");
        await p.click(".newLink summary");
        await p.waitForSelector("#rel input");
        await tab("Origens");
        await check("origens");
        await p.fill("#originFind", "horizonte");
        assert.equal(await p.locator(".trail:visible").count(), 1);
        await p.fill("#originFind", "");
        await p.click("[data-mode=records]");
        assert.equal(await p.locator("[href='/pdf']:visible").count(), 1);
        await p.click("#close");
        if (width === 390) await p.click("#menu");
        await p.click("#theme");
        await p.click(".root");
        for (const [key, name] of [
            ["Consultas", "consultas"],
            ["Análise", "analise"],
            ["Origens", "origens"],
        ]) {
            await tab(key);
            await check(name + "-dark");
            if (key === "Consultas")
                assert.equal(
                    await p.locator(".star[aria-pressed=true]").count(),
                    1,
                );
        }
        await p.click("#close");
        await p.route("**/estudio/caso/1", (r) =>
            r.fulfill({
                json: {
                    ...responses.caso,
                    pistas: ["info_7", "info_9", "info_12"].map((meio) => ({
                        ...responses.caso.pistas[0],
                        meio,
                    })),
                },
            }),
        );
        await p.reload();
        await p.waitForSelector(".root");
        if (width === 390) await p.click(".root");
        await tab("Análise");
        await p.selectOption("#leadKind", "home");
        assert.equal(await p.locator(".lead:visible").count(), 1);
        await p.fill("#leadFind", "ausente");
        await p.waitForSelector("#leadEmpty");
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
        await shot("dark");
        if (width === 390) await p.click("#menu");
        else {
            await p.hover("#rail #brand");
            await p.waitForSelector("#rail strong");
            await p.mouse.move(540, 50);
            await p.waitForSelector("#rail strong", { state: "hidden" });
            await p.hover("#rail #brand");
        }
        await p.click("#theme");
        await p.goto("http://localhost/app/investigacao/estudio#pessoas");
        await p.click("[data-row]");
        await p.waitForSelector(".profile");
        await shot("light");
        await p.locator("[data-choice=confirmado]").first().click();
        await p.waitForSelector(".pfState .badge");
        await p.fill("#pfNote", "Nota de teste");
        await p.click("#saveNote");
        await p.getByText("Salvo", { exact: true }).waitFor();
        assert.equal(stored.nota, "Nota de teste");
        assert.equal(Object.values(stored.marcas)[0], "confirmado");
        await p.click("#pfConsult");
        await p.waitForSelector(".sourceRow");
        await p.click("#closeSources");
        await p.click("#toBoard");
        await p.waitForSelector(".root");
        assert.deepEqual(errors, []);
        await p.close();
        console.log(width, "ok");
    }
} finally {
    await browser.close();
}
