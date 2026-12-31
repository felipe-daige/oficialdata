import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { abrirCategoriaFicha, componentes, usarAlvo } from "./estudio-componentes.mjs";
import { evidencias } from "../Frontend/support/caminhos.mjs";

const pasta = evidencias("estudio-imovel");

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const dono = (nome, chave, parte, extra = {}) => ({
    chave, nome, apoio: "Compra", documento: null, aquisicao: "Compra",
    parte: parte && { texto: parte[0], valor: parte[1] }, ...extra,
});
const ana = dono("Ana Ribeiro", "ana", ["50%", 50], { documento: "529.982.247-25", pessoa_id: 3, nova: true });
const paulo = dono("Paulo Ribeiro", "paulo", ["50%", 50], { documento: "111.444.777-35", pessoa_id: 4, consultas: 4 });
const garantia = { titulo: "Casa em Garantia no Banco Azul", texto: "Dívida registrada de R$ 320.000,00", ato: "R.3", trecho: "Texto do ato R.3" };
const registro = {
    leitura_id: 81, status: "concluida", preco: null, pdf: "/app/arquivos/matricula.pdf", pessoa_id: 3,
    imovel: { bem_id: 11, tipo: "casa", titulo: "Casa na Rua Ipê", matricula: "12.345", cartorio: "2º Registro de Imóveis",
        area: "180 m²", endereco: "Rua Ipê, 10", cidade: "Campinas/SP" },
    frase: "Ana e Paulo são os donos, mas a casa está em garantia no banco.",
    vendida: { texto: "Só se o banco liberar", tom: "at" }, assinam: "Ana, Paulo e o banco", divida: "R$ 320.000,00", data: "20/12/2026",
    desde: "14/06/2019", donos: [ana, paulo], garantias: [garantia], passos: [], alertas: [],
    outras: [{ chave: "x", nome: "Carlos Nogueira", papel: "Vendeu a casa em 2019", tem_documento: false }],
    historia: [
        { de: 2008, ate: 2019, nomes: "Carlos Nogueira", atos: [{ icone: "doc", titulo: "Comprou a Casa", data: "10/02/2008", trecho: garantia.trecho }] },
        { de: 2019, atual: true, nomes: "Ana e Paulo", atos: [{ icone: "cadeado", titulo: "Deram a Casa em Garantia", aberto: true }] },
    ],
};
const variantes = {
    1: registro,
    2: { ...registro, frase: "A empresa é dona do imóvel.", donos: [dono("Horizonte Logística", "h", ["100%", 100], { empresa: true, pessoa_id: 5 })], garantias: [] },
    3: { ...registro, frase: "Quatro donos receberam o imóvel por herança.", garantias: [],
        donos: [ana, ...["Rafael Martins", "Bruna Martins", "Tiago Martins"].map((nome, i) => dono(nome, "h" + i, ["1/6", 100 / 6]))] },
    4: { ...registro, donos: [ana, dono("Marta Souza", "m", null)], garantias: [] },
    5: { ...registro, status: null, preco: 14.9, leitura_id: null },
};
const bens = [
    { bem_id: 11, titulo: "Casa, 180 m²", endereco: "Rua Ipê, 10", desenho: "casa", situacao: "confirmado", linhas: [{ rotulo: "Parte de Ana", valor: "50%" }] },
    { bem_id: 12, titulo: "Apartamento", endereco: "Rua das Flores, 200", desenho: "pista", situacao: "falta", linhas: [] },
    { bem_id: 13, titulo: "Casa, 95 m²", endereco: "Rua do Sol, 45", desenho: "vendida", situacao: "foi", linhas: [] },
];
const pessoa = { id: 3, documento: "52998224725", nome: ana.nome };
const ficha = { p: pessoa, origens: [], dados: { resumo: {}, historico: [], bens } };
const perfil = { pessoa, rede: { raiz: "raiz", nos: [{ id: "raiz", rotulo: pessoa.nome, documento: pessoa.documento, tipo_pessoa: "PF", estado: "raiz" }], arestas: [] },
    estado: {}, pessoas: { raiz: 3 }, revisao: 1, caso: null };
const consulta = { chave: "matricula", icone: "matricula", titulo: "Matrícula Explicada", estado: "pronta", selo: "Pronta", abrir: "#matricula/1" };
function bem(id, codigo) {
    const rural = id === 13;
    const tipo = rural ? "rural" : id === 12 ? "apartamento" : "casa";
    return { id, tipo, titulo: rural ? "Sítio Boa Vista" : tipo === "apartamento" ? "Apartamento Aurora" : "Casa em Campinas",
        fatos: [{ rotulo: "Cidade", valor: "Campinas/SP" }, { rotulo: "Área", valor: "180 m²" }],
        situacao: [{ rotulo: "Situação", valor: "Em garantia", tom: "at" }, { rotulo: "Dívida Registrada", valor: "R$ 320.000,00" },
            { rotulo: "Última Conferência", valor: "20/12/2026" }, { rotulo: "IPTU", valor: "Não Consultado" }],
        consultas: [consulta, { chave: "ccir", icone: "ccir", titulo: "CCIR", apoio: "Certificado do Incra",
            estado: codigo ? "consultar" : "falta", selo: codigo ? "Usa Sua Cota" : "Falta o Código do Incra",
            falta: codigo ? null : { campo: "codigo_incra", rotulo: "Código do Incra" }, fontes: ["incra_ccir"], campos: { codigo_incra: codigo } }],
        feitas: 1, donos: [{ nome: ana.nome, parte: "50%", pessoa_id: 3 }], pessoa: { id: 3, nome: ana.nome },
    };
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([390, 1440])) for (const tema of temas(["light", "dark"])) {
        const page = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: "reduce" });
        page.setDefaultTimeout(9000);
        await page.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema);
        const erros = [], gravacoes = [];
        let codigo, falhas = 0;
        page.on("pageerror", erro => erros.push(erro.message));
        await page.route("**/*", route => {
            const req = route.request();
            const { origin, pathname } = new URL(req.url());
            const json = (body, status = 200) => route.fulfill({ json: body, status });
            if (origin !== "http://localhost") {
                erros.push("Origem inesperada " + origin);
                return route.abort();
            }
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
            if (pathname === "/favicon.ico") return route.abort();
            const caminho = pathname.slice(base.length);
            const alvo = caminho.match(/^\/(matricula|imovel)\/(\d+)$/);
            if (alvo && req.method() === "GET") {
                const n = Number(alvo[2]);
                if (n === 99 && !falhas++) return json({ message: "Falha" }, 500);
                if (alvo[1] === "imovel") return json(bem(n, codigo));
                const variante = variantes[n];
                return variante ? json({ ...variante, resultado_id: n }) : json({}, 404);
            }
            const dados = req.postData();
            if (caminho === "/alvos/previa") return json({ tipo: "cpf", existente: { id: 6, nome: "Carlos Nogueira", documento: "52998224725" } });
            if (caminho === "/matricula/1/pessoa" && req.method() === "POST") {
                gravacoes.push(req.postDataJSON());
                return json({ pessoa_id: 6, nome: "Carlos Nogueira", consultas: 0 });
            }
            if (caminho === "/imovel/13" && req.method() === "PATCH") {
                const corpo = req.postDataJSON();
                gravacoes.push(corpo);
                codigo = corpo.valor;
                return json(bem(13, codigo));
            }
            if (caminho === "/perfil/3") return json(perfil);
            if (caminho === "/ficha/3") return json(ficha);
            if (caminho === "/catalogo/3") return json([]);
            if (caminho === "/sincronizar") return json({ mais: false });
            if (caminho === "/consultas") return json({ itens: [], minimo: 10 });
            if (dados || /\/matricula\/leituras/.test(pathname)) erros.push("Pedido inesperado " + pathname);
            return json({ message: "Sem Amostra" }, 404);
        });
        const ir = rota => page.evaluate(rota => { location.hash = rota; }, rota);
        const corpo = page.locator(".imPagina");
        const gaveta = page.locator("dialog.gaveta[open]");
        const conferir = async nome => {
            await page.setViewportSize({ width, height: 1700 });
            await page.screenshot({ path: `${pasta}/${nome}-${width}-${tema}.png` });
            await page.setViewportSize({ width, height: 900 });
            assert.ok(await page.evaluate(() => [document.documentElement, document.querySelector("#content"), document.querySelector("dialog[open]")]
                .filter(Boolean).every(el => el.scrollWidth <= el.clientWidth + 1)));
        };
        await page.goto("http://localhost" + base + "#matricula/1");
        await corpo.getByText("Casa em Garantia no Banco Azul").waitFor();
        assert.equal(await page.locator("body").evaluate(el => el.classList.contains("dark")), tema === "dark");
        assert.equal(await corpo.locator(".imPartes > span").count(), 2);
        assert.equal(await page.getByRole("link", { name: "Baixar PDF" }).getAttribute("href"), registro.pdf);
        await corpo.getByRole("button", { name: "Ver o Texto do Cartório", exact: true }).click();
        await gaveta.getByText(garantia.trecho).waitFor();
        await conferir("matricula-texto");
        await gaveta.getByRole("button", { name: "Fechar Painel" }).click();
        await corpo.getByRole("button", { name: /2008 a 2019/ }).click();
        await corpo.getByText("Comprou a Casa").waitFor();
        await conferir("matricula");
        await corpo.getByRole("button", { name: "Informar CPF", exact: true }).click();
        await conferir("informar-cpf");
        await usarAlvo(page, "529.982.247-25", "Usar na Matrícula");
        await corpo.locator('a[href="#perfil/6"]').waitFor();
        for (const [n, seletor, total] of [[2, ".imTitular", 1], [3, ".imPartes > span", 4], [4, ".imPartes.hachurada", 1]]) {
            await ir("matricula/" + n);
            await corpo.locator(seletor).first().waitFor();
            assert.equal(await corpo.locator(seletor).count(), total);
            await conferir("matricula-" + n);
        }
        await ir("matricula/5");
        const pedir = corpo.getByRole("button", { name: /Ler a Matrícula.*14,90/ });
        await pedir.click();
        await corpo.getByRole("button", { name: /Confirmar/ }).waitFor();
        assert.equal(gravacoes.length, 1);
        for (const n of [11, 12, 13]) {
            await ir("imovel/" + n);
            await corpo.getByRole("heading", { name: bem(n).titulo }).waitFor();
            await corpo.getByText("1 de 2 feitas").waitFor();
            await conferir("imovel-" + n);
        }
        await corpo.getByRole("button", { name: "Informar Código do Incra" }).click();
        await gaveta.getByLabel("Código do Incra", { exact: true }).fill("1234567890123");
        await gaveta.getByRole("button", { name: "Salvar", exact: true }).click();
        await corpo.getByRole("button", { name: "Consultar" }).waitFor();
        await corpo.getByRole("link", { name: "Abrir Ficha" }).click();
        await abrirCategoriaFicha(page, "bens");
        await page.locator(".imBem").first().waitFor();
        assert.equal(await page.locator(".imBem").count(), 3);
        await page.getByText("Confirmado na Matrícula", { exact: true }).waitFor();
        await page.getByText("Falta Confirmar", { exact: true }).waitFor();
        await page.getByText("Já Foi Dono", { exact: true }).waitFor();
        await conferir("bens");
        await ir("imovel/99");
        await corpo.getByRole("button", { name: "Tentar de Novo" }).click();
        await corpo.getByRole("heading", { name: "Casa em Campinas" }).waitFor();
        assert.deepEqual(gravacoes, [{ chave: "x", documento: "52998224725" }, { campo: "codigo_incra", valor: "1234567890123" }]);
        assert.deepEqual(erros, []);
        await page.close();
    }
} finally {
    await browser.close();
}
