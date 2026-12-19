import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

const root = {
    id: "pf_demo",
    documento: "52998224725",
    rotulo: "Pessoa exemplo",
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
            { tipo_informacao: tipo, estado: "informacao", rotulo: tipo, sub },
            tipo,
            i === total
                ? { fonte: "cadastro_quod", visto_em: "19/12/2026" }
                : {},
        );
    }
}
add({ tipo_pessoa: "PF", rotulo: "Familiar exemplo" }, "Mãe", {
    vinculo: "parente_possivel",
    confianca_rotulo: "Indício",
});
add({ tipo_pessoa: "PJ", rotulo: "Empresa exemplo" }, "Presidente", {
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
const responses = {
    lista: { casos: [caso] },
    caso: {
        ...caso,
        rede,
        pessoas: { pf_demo: 1 },
        layout: {},
        pistas: [],
        historico: [],
    },
    ficha: {
        p: { nome: root.rotulo, documento: root.documento },
        dados: {
            identidade: [{ label: "Nascimento", valor: "01/01/1980" }],
            renda: "R$ 100",
            historico: [
                {
                    origem: "Certidão",
                    resultado_rotulo: "Consulta negativa",
                    detalhes_url: "/detalhe",
                    comprovante_url: "/pdf",
                },
            ],
        },
        origens: [],
    },
};
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
});
try {
    for (const width of [390, 1440]) {
        const p = await browser.newPage({ viewport: { width, height: 900 } });
        p.setDefaultTimeout(4500);
        await p.route("**/*", (route) => {
            const path = new URL(route.request().url()).pathname;
            if (/^\/(css|js|binary_files)\//.test(path))
                return route.fulfill({ path: "public" + path });
            if (path.endsWith("estudio"))
                return route.fulfill({
                    contentType: "text/html",
                    body: readFileSync(
                        "resources/views/autenticado/investigacao/estudio.blade.php",
                        "utf8",
                    ).replace(/{{.*?}}/g, "test"),
                });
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
        await p.close();
        console.log(width, "ok");
    }
} finally {
    await browser.close();
}
