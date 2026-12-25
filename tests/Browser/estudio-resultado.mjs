import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, separadoresVisiveis } from "./estudio-componentes.mjs";

// Tela de resultado por pessoa na gaveta. O formato das respostas segue ResultadoPorPessoa e LoteEstudio.
const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
// Capturas só com ESTUDIO_CAPTURAS=<pasta>, como em estudio-familias-telas.mjs.
const capturas = process.env.ESTUDIO_CAPTURAS;
if (capturas) mkdirSync(capturas, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

const fonte = (chave, nome, orgao, logo, estado, tom, fato, extra = {}) => ({
    chave, nome, orgao, logo, estado, tom, fato, frase: "Nenhuma ocorrência no recorte consultado.", data: "2026-12-24",
    comprovante_url: null, resultado_id: 9001, linhas: [], itens: [], ...extra,
});
const cndFederal = fonte("cnd_federal", "Certidão de Débitos Federais", "Receita Federal e PGFN", "images/orgaos/receita-federal.svg",
    "Nada Consta", "ok", "Nada Consta", { comprovante_url: "/app/consulta/resultado/9001/comprovante/cnd_federal",
        linhas: [{ icone: "certificado", rotulo: "Certidão", valor: "Negativa" }, { icone: "relogio", rotulo: "Válida até", valor: "22/06/2027" }] });
const cndt = fonte("cndt", "Certidão Negativa de Débitos Trabalhistas", "Tribunal Superior do Trabalho", "images/orgaos/tst.png",
    "Nada Consta", "ok", "Nada Consta");
const civel = fonte("certidao_tjsp_civel", "Certidão Cível do TJSP", "Tribunal de Justiça de São Paulo", "images/orgaos/tjsp.png",
    "Nada Consta", "ok", "Nada Consta");
const pgfnLimpa = fonte("pgfn_devedores", "Lista de Devedores da PGFN", "Procuradoria-Geral da Fazenda Nacional", "images/orgaos/pgfn.png",
    "Nada Consta", "ok", "Nada Consta");
const protestoLimpo = fonte("protestos", "Protestos em Cartório", "Cartórios de Protesto (CENPROT)", "images/orgaos/cenprot.png",
    "Nada Consta", "ok", "Nada Consta");
const processosTjsp = (estado, tom, fato, itens = []) => fonte("tjsp_esaj_primeiro_grau", "Processos no TJSP, 1º grau",
    "Tribunal de Justiça de São Paulo", "images/orgaos/tjsp.png", estado, tom, fato, { itens });

const mariana = {
    chave: "p:501", pessoa_id: 501, documento: "39053344705", pj: false, nome: "Mariana Costa Ribeiro", rotulo: null,
    nivel: "restricao", veredito: "Protesto de R$ 4.320,00, em 14/08/2026 e parte ré em 2 processos",
    achados: [
        { chave: "protestos", assunto: "protestos", titulo: "Protesto de R$ 4.320,00, em 14/08/2026", frase: "1 protesto, o Mais Recente em 14/08/2026.",
            selo: "Consta", tom: "restricao", nome: "Protestos em Cartório", orgao: "Cartórios de Protesto (CENPROT)",
            logo: "images/orgaos/cenprot.png", data: "2026-12-24", ref: null, resultado_id: 9001 },
        { chave: "tjsp_esaj_primeiro_grau", assunto: "processos", titulo: "Cobrança", frase: "TJSP, 2ª Vara Cível de Campinas",
            selo: "Parte ré", tom: "alerta", nome: "Processos no TJSP, 1º grau", orgao: "Tribunal de Justiça de São Paulo",
            logo: "images/orgaos/tjsp.png", data: "12/03/2025", ref: "1000123-45.2025.8.26.0114", resultado_id: 9001 },
        { chave: "tjsp_esaj_primeiro_grau", assunto: "processos", titulo: "Despejo por Falta de Pagamento",
            frase: "TJSP, 5ª Vara Cível do Foro Central", selo: "Parte ré", tom: "alerta", nome: "Processos no TJSP, 1º grau",
            orgao: "Tribunal de Justiça de São Paulo", logo: "images/orgaos/tjsp.png", data: "03/11/2024",
            ref: "1004567-89.2024.8.26.0100", resultado_id: 9001 },
    ],
    assuntos: [
        { chave: "imoveis", titulo: "Imóveis", fontes: [
            fonte("pesquisa_previa_bens", "Pesquisa Prévia de Imóveis", "Registro de Imóveis do Brasil (ONR)", "images/orgaos/onr.svg",
                "Encontrado", "info", "1 Imóvel", { linhas: [{ icone: "casa", rotulo: "Matrículas", valor: "1" }],
                    itens: ["SP, Campinas, 2º Registro de Imóveis, Matrícula 45.210"] }),
            fonte("registradores_matricula", "Matrícula do Imóvel", "Registro de Imóveis do Brasil (ONR)", "images/orgaos/onr.svg",
                "Em Andamento", "info", "Em Andamento", { frase: "A fonte recebeu o pedido e ainda prepara a resposta." }),
        ] },
        { chave: "dividas", titulo: "Dívidas", fontes: [pgfnLimpa] },
        { chave: "protestos", titulo: "Protestos", fontes: [fonte("protestos", "Protestos em Cartório", "Cartórios de Protesto (CENPROT)",
            "images/orgaos/cenprot.png", "Consta", "restricao", "Protesto de R$ 4.320,00, em 14/08/2026", {
                frase: "1 protesto, o Mais Recente em 14/08/2026.",
                comprovante_url: "/app/consulta/resultado/9001/comprovante/protestos",
                linhas: [{ icone: "lista", rotulo: "Protestos", valor: "1" }, { icone: "dinheiro", rotulo: "Valor Somado", valor: "R$ 4.320,00" }],
                itens: ["1º Tabelionato de Campinas, R$ 4.320,00, 14/08/2026"] })] },
        { chave: "certidoes", titulo: "Certidões", fontes: [cndFederal, cndt, civel] },
        { chave: "processos", titulo: "Processos", fontes: [
            processosTjsp("Encontrado", "info", "2 Processos", ["Cobrança, 1000123-45.2025.8.26.0114", "Despejo, 1004567-89.2024.8.26.0100"]),
            fonte("tjmg_eproc_primeiro_grau", "Processos no TJMG, 1º grau", "Tribunal de Justiça de Minas Gerais", "images/orgaos/tjmg.png",
                "Fora do Ar", "neutro", "Fora do Ar", { frase: "A fonte estava indisponível no momento da consulta." }),
        ] },
    ],
    contagem: { fontes: 9, achados: 3, sem_resposta: 2 },
};
const empresa = {
    chave: "p:502", pessoa_id: 502, documento: "11222333000181", pj: true, nome: "Ribeiro Lima Comércio Ltda", rotulo: null,
    nivel: "restricao", veredito: "Há Dívida Ativa",
    achados: [{ chave: "pgfn_devedores", assunto: "dividas", titulo: "Há Dívida Ativa", frase: "Dívidas com a União em cobrança pela PGFN.",
        selo: "Consta", tom: "restricao", nome: "Lista de Devedores da PGFN", orgao: "Procuradoria-Geral da Fazenda Nacional",
        logo: "images/orgaos/pgfn.png", data: "2026-12-24", ref: null, resultado_id: 9002 }],
    assuntos: [
        { chave: "familia", titulo: "Sócios", fontes: [fonte("cadastro", "Cadastro Nacional da Pessoa Jurídica", "Receita Federal",
            "images/orgaos/receita-federal.svg", "Encontrado", "info", "Empresa Ativa")] },
        { chave: "dividas", titulo: "Dívidas", fontes: [fonte("pgfn_devedores", "Lista de Devedores da PGFN",
            "Procuradoria-Geral da Fazenda Nacional", "images/orgaos/pgfn.png", "Consta", "restricao", "Há Dívida Ativa")] },
        { chave: "protestos", titulo: "Protestos", fontes: [protestoLimpo] },
        { chave: "certidoes", titulo: "Certidões", fontes: [fonte("cnd_federal", "Certidão de Débitos Federais", "Receita Federal e PGFN",
            "images/orgaos/receita-federal.svg", "Sem Emissão", "alerta", "Sem Emissão"), cndt] },
    ],
    contagem: { fontes: 5, achados: 1, sem_resposta: 1 },
};
const rafael = {
    chave: "p:503", pessoa_id: 503, documento: "11144477735", pj: false, nome: "Rafael Ribeiro Lima", rotulo: null,
    nivel: "limpo", veredito: "Nada de atenção nas 6 fontes", achados: [],
    assuntos: [
        { chave: "dividas", titulo: "Dívidas", fontes: [pgfnLimpa] },
        { chave: "protestos", titulo: "Protestos", fontes: [protestoLimpo] },
        { chave: "certidoes", titulo: "Certidões", fontes: [cndFederal, cndt, { ...civel, estado: "Fora do Ar", tom: "neutro", fato: "Fora do Ar" }] },
        { chave: "processos", titulo: "Processos", fontes: [processosTjsp("Não Encontrado", "neutro", "Não Encontrado")] },
    ],
    contagem: { fontes: 6, achados: 0, sem_resposta: 1 },
};
const lote = (id, pessoas, manchete) => {
    const fontes = pessoas.reduce((n, p) => n + p.contagem.fontes, 0);
    const numero = id.toLocaleString("pt-BR");
    return { lote: { id, numero, criado_em: "2026-12-24T15:00:00-03:00", final: true, pessoas: pessoas.length, fontes,
        achados: pessoas.reduce((n, p) => n + p.contagem.achados, 0), manchete, falhas: 0,
        apoio: `Consulta nº ${numero}, ${pessoas.length} ${pessoas.length === 1 ? "pessoa" : "pessoas"}, ${fontes} ${fontes === 1 ? "fonte" : "fontes"}` },
    pessoas };
};
const nomes = [["Carla Mendes", "restricao"], ["João Pereira", "alerta"], ["Bruno Alves", "limpo"], ["Diego Rocha", "limpo"],
    ["Elisa Prado", "limpo"], ["Fábio Nunes", "limpo"], ["Gisele Ramos", "limpo"], ["Ana Souza", "limpo"]];
const documentos = ["87516233004", "73282366043", "34871234055", "65930844017", "21467985002", "90812276031", "45678912306", "52998224725"];
const oito = nomes.map(([nome, nivel], i) => ({
    ...rafael, chave: "p:" + (600 + i), pessoa_id: 600 + i, documento: documentos[i], nome, nivel,
    veredito: nivel === "limpo" ? "Nada de atenção nas 6 fontes" : "Parte ré em 1 processo",
    achados: nivel === "limpo" ? [] : [mariana.achados[1]], contagem: { ...rafael.contagem, achados: Number(nivel !== "limpo") },
}));
const placa = {
    chave: "r:7001", pessoa_id: null, documento: null, pj: false, nome: null, rotulo: "Placa ABC1D23", nivel: "limpo",
    veredito: "Nada de atenção na 1 fonte", achados: [],
    assuntos: [{ chave: "veiculos", titulo: "Veículos", fontes: [fonte("veicular_buskar_total", "Dados do Veículo", "Base Comercial", null,
        "Encontrado", "info", "1 Veículo", { itens: ["ABC1D23, Fiat Argo, 2021"] })] }],
    contagem: { fontes: 1, achados: 0, sem_resposta: 0 },
};
// Base Privada sozinha é Vínculos; com o Cadastro Quod vazio, Onde Encontrar veio vazio.
const privada = fonte("investigativa_cpf", "Base Privada", "Base Comercial", null, "Encontrado", "info", "2 Contatos");
const quodVazio = fonte("cadastro_quod", "Cadastro Quod", "Base Comercial", null, "Não Encontrado", "neutro", "Não Encontrado");
const contatosPrivada = [{ tipo: "telefone", valor: "11987654321", fonte: "investigativa_cpf" },
    { tipo: "email", valor: "paulo@example.com", fonte: "investigativa_cpf" }];
const alvoContatos = (id, nome, fontes) => ({
    chave: "p:" + id, pessoa_id: id, documento: id === 520 ? "86288366757" : "24843803483", pj: false, nome, rotulo: null,
    nivel: "limpo", veredito: "Nada de atenção nas " + fontes.length + " fontes", achados: [],
    assuntos: [{ chave: "onde", titulo: "Onde Encontrar", fontes }], contagem: { fontes: fontes.length, achados: 0, sem_resposta: 0 },
});
const paulo = alvoContatos(520, "Paulo Henrique Dias", [privada]);
const lucia = alvoContatos(521, "Lúcia Tavares", [quodVazio, privada]);
const lotes = {
    1284: lote(1284, [mariana, empresa, rafael], "4 pontos de atenção"),
    1300: lote(1300, oito, "2 pontos de atenção"),
    1310: lote(1310, [placa], "Nada de atenção"),
    1320: lote(1320, [paulo, lucia], "Nada de atenção"),
};

// O recorte de LoteEstudio para uma pessoa: o que o próximo passo lê.
const detalhe = (extra = {}) => ({
    contatos: [], processos: [], motivo: "Cobrança extrajudicial do contrato de locação",
    resumo: { consultado_em: "2026-12-24T18:00:00+00:00", enderecos: 0, telefones: 0, emails: 0, processos: 0, previstas: 0, feitas: 0,
        tribunais_com_processo: 0, tribunais: [], falhas: [], inconclusivos: [], certidoes: 0, negativas: 0, positivas: 0,
        indeterminadas: 0, dividas: 0, credores: 0, total_aberto: null, imoveis: 0, empresas: 0, veiculos: 0, socios: 0,
        empresas_vinculos: 0, parentes: 0, pistas: 0, sem_resultados: [] },
    certidoes: [], dividas: [], bens: { imoveis: [], empresas: [], veiculos: [], veiculos_manutencao: false },
    vinculos: { socios: [], empresas: [], parentes: [], pistas: [] },
    credito: { score: null, renda: null, cpf_situacao: null, obito: null }, ...extra,
});
const detalhes = {
    "p:501": detalhe({
        processos: [
            { numero: "1000123-45.2025.8.26.0114", classe: "Cobrança", papel: "Réu", tribunal: "TJSP", fonte: "tjsp_esaj_primeiro_grau" },
            { numero: "1004567-89.2024.8.26.0100", classe: "Despejo", papel: "Réu", tribunal: "TJSP", fonte: "tjsp_esaj_primeiro_grau" },
        ],
        certidoes: [{ chave: "cnd_federal", estado: "negativa" }, { chave: "cndt", estado: "negativa" }],
        dividas: [{ fonte: "protestos", credor: "1º Tabelionato de Campinas", valor: 4320 }, { fonte: "pgfn_devedores", nada: true }],
    }),
    "p:502": detalhe({ dividas: [{ fonte: "pgfn_devedores", credor: "PGFN", valor: 18900 }] }),
    "p:503": detalhe({ certidoes: [{ chave: "cnd_federal", estado: "negativa" }] }),
    "p:520": detalhe({ contatos: contatosPrivada }),
    "p:521": detalhe({ contatos: contatosPrivada }),
};
// Uma busca de tribunal inconclusiva impede o "processos veio vazio" de Rafael.
detalhes["p:503"].resumo = { ...detalhes["p:503"].resumo, previstas: 1, feitas: 1,
    inconclusivos: [{ fonte: "busca_processual_nacional", sigla: "TJBA", grau: 1 }] };
for (const p of oito) detalhes[p.chave] = detalhe();
const fichas = Object.fromEntries([mariana, empresa, rafael, ...oito, paulo, lucia].map(p => [p.pessoa_id, { p: { id: p.pessoa_id, documento: p.documento, nome: p.nome } }]));

async function testar(width, tema) {
    const height = width === 390 ? 844 : 900, celular = width === 390, nome = `${width}x${height}-${tema}`;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: "reduce", locale: "pt-BR" });
    const erros = [], downloads = { lote: 0, ficha: 0 };
    p.setDefaultTimeout(15000);
    p.on("pageerror", e => erros.push(e.message));
    await p.route("**/*", route => {
        const req = route.request();
        const { hostname, pathname, searchParams } = new URL(req.url());
        const json = body => route.fulfill({ json: body });
        if (hostname !== "localhost") { erros.push("Acesso externo " + hostname); return route.abort(); }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(dados.atalhos);
        const resultado = pathname.match(/^\/app\/investigacao\/estudio\/consultas\/lote\/(\d+)\/resultado$/);
        if (resultado) return lotes[resultado[1]] ? json(lotes[resultado[1]]) : route.fulfill({ status: 404, json: { message: "Não encontrado" } });
        const pessoa = pathname.match(/^\/app\/investigacao\/estudio\/consultas\/lote\/\d+\/pessoa\/([pdr]:\w+)$/);
        if (pessoa && detalhes[pessoa[1]]) return json(detalhes[pessoa[1]]);
        const pdf = (nome) => route.fulfill({ status: 200, body: "%PDF-1.4 teste", headers: {
            "Content-Type": "application/pdf", "Content-Disposition": `attachment; filename="${nome}"` } });
        if (pathname === "/app/consulta/lote/1284/baixar") {
            const vez = downloads.lote++;
            if (vez === 0) return pdf("resultado_lote_1284.pdf");
            if (vez === 1) return route.fulfill({ status: 202, contentType: "text/html",
                body: "<p data-aviso-download>O PDF deste lote está sendo montado. Ele fica em Meus Arquivos em alguns minutos.</p>" });
            return route.fulfill({ status: 429, json: { message: "Too Many Attempts." } });
        }
        if (pathname === base + "/ficha/501/pdf")
            return downloads.ficha++ ? route.fulfill({ status: 429, json: { message: "Too Many Attempts." } }) : pdf("ficha-pessoa-39053344705.pdf");
        const ficha = pathname.match(/^\/app\/investigacao\/estudio\/ficha\/(\d+)$/);
        if (ficha && fichas[ficha[1]]) return json(fichas[ficha[1]]);
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const fotografar = async etapa => {
        if (!capturas) return;
        await p.evaluate(() => document.fonts.ready);
        await p.screenshot({ path: `${capturas}/${etapa}-${nome}.png`, animations: "disabled" });
    };
    const conferirTela = async etapa => {
        const separadores = await separadoresVisiveis(p, etapa);
        assert.deepEqual(separadores, [], "Separadores visíveis");
        const texto = await g.innerText();
        assert.doesNotMatch(texto, /undefined|null|NaN|\[object Object\]/u, etapa);
        const medidas = await g.evaluate(d => {
            const corpo = d.querySelector(".corpo");
            const pequenos = [...d.querySelectorAll(":is(.corpo, .pe) :is(button, a, input, [role=button])")]
                .filter(el => el.checkVisibility())
                .map(el => [el.textContent.trim() || el.getAttribute("aria-label"), el.getBoundingClientRect()])
                .filter(([, r]) => r.width < 44 || r.height < 44).map(([t, r]) => `${t} ${Math.round(r.width)}x${Math.round(r.height)}`);
            const letras = [...d.querySelectorAll(":is(.corpo, .pe) *")].filter(el => el.checkVisibility() &&
                [...el.childNodes].some(n => n.nodeType === 3 && n.data.trim()) && parseFloat(getComputedStyle(el).fontSize) < 14)
                .map(el => el.textContent.trim().slice(0, 40));
            return { excesso: corpo.scrollWidth - corpo.clientWidth, pequenos, letras };
        });
        assert.ok(medidas.excesso <= 1, etapa + " rola na horizontal");
        if (celular) assert.deepEqual(medidas.pequenos, [], etapa + ": alvos menores que 44 px");
        assert.deepEqual(medidas.letras, [], etapa + ": texto abaixo de 14 px");
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded", timeout: 90000 });
        await p.locator(".goals").waitFor();
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await p.evaluate(() => {
            const icone = chave => {
                const t = document.createElement("template");
                t.innerHTML = window.iconeEstudio(chave);
                return t.content.firstElementChild;
            };
            const api = async path => {
                const r = await fetch("/app/investigacao/estudio" + path, { headers: { Accept: "application/json" } });
                if (!r.ok) throw Error("HTTP " + r.status);
                return r.json();
            };
            window.chamadas = { proximo: [], fonte: [], nova: [], avisos: [] };
            const familias = window.estudioFamilias({ api, gaveta: window.EstudioGaveta, icone, icon: window.iconeEstudio,
                esc: s => s, fmt: s => s });
            window.resultadoEstudio = window.estudioResultado({
                gaveta: window.EstudioGaveta, icone, api, familias, toast: msg => window.chamadas.avisos.push(msg),
                novaConsulta: pessoa => window.chamadas.nova.push(pessoa.chave),
                abrirFonte: info => {
                    window.chamadas.fonte.push({ id: info.id, pessoa: info.pessoa, fonte: info.fonte, unicaPessoa: info.unicaPessoa });
                    info.folha();
                },
                async proximoPasso(o) {
                    const vazia = r => r.dados.fontes.length > 0 && r.dados.fontes.every(f => f.texto === "Nada Encontrado");
                    const registro = { familias: o.resultados.map(r => r.familia).sort(), motivo: o.motivo, limite: o.limite,
                        vazias: o.resultados.filter(r => r.dados.final && !r.dados.erro && vazia(r)).map(r => r.familia).sort(),
                        processos: o.resultados.find(r => r.familia === "processos")?.dados.detalhe.processos.length,
                        contatos: o.resultados.find(r => r.familia === "localizar")?.dados.detalhe.contatos.length };
                    window.chamadas.proximo.push(registro);
                    const ficha = await o.ficha();
                    registro.ficha = ficha?.p.id ?? null;
                    registro.caso = ficha?.p.casoId ?? null;
                    registro.outra = (await o.ficha(999999)) ?? null;
                    if (!o.atual()) return;
                    const card = document.createElement("aside");
                    card.className = "proximoPasso";
                    card.innerHTML = `<span class="iconeProximo"></span><div><span class="rotuloProximo">Próximo Passo</span>
                        <b>Pedir a Matrícula</b><span class="apoio">Confira a titularidade e os ônus do imóvel.</span></div>
                        <button type="button">Pedir</button>`;
                    card.querySelector(".iconeProximo").append(icone("registro"));
                    o.acoes.before(card);
                },
            });
        });
        const chamadas = () => p.evaluate(() => structuredClone(window.chamadas));

        // Lote de 3 pessoas: abre na mais grave.
        await p.evaluate(() => window.resultadoEstudio.abrir(1284));
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "4 pontos de atenção");
        assert.equal(await g.locator(".kick").innerText(), "Consulta nº 1.284, 3 pessoas, 20 fontes");
        const fichinhas = g.locator(".rpFicha");
        assert.equal(await fichinhas.count(), 3);
        assert.deepEqual(await fichinhas.evaluateAll(b => b.map(x => x.getAttribute("aria-pressed"))), ["true", "false", "false"]);
        const cabecalho = g.locator(".rpCabecalho");
        assert.equal(await cabecalho.locator("h3").innerText(), "Mariana Costa Ribeiro");
        assert.equal(await cabecalho.locator(".rpDoc").innerText(), "CPF 390.533.447-05");
        assert.equal(await cabecalho.locator(".rpVeredito").innerText(), mariana.veredito);
        const achados = g.locator(".rpAchado");
        assert.equal(await achados.count(), 3);
        assert.equal((await g.locator(".rpAchados h4").innerText()).replace(/\s+/g, " "), "O que achamos 3");
        assert.equal(await achados.first().locator(".rpSelo").innerText(), "Consta");
        assert.match(await achados.nth(1).innerText(), /Parte ré\s+Cobrança\s+TJSP, 2ª Vara Cível de Campinas\s+Distribuído em 12\/03\/2025/u);
        assert.equal(await achados.first().locator("img").getAttribute("src"), "/images/orgaos/cenprot.png");
        // O próximo passo fica entre o que achamos e as fontes, uma vez por pessoa.
        await g.locator(".proximoPasso").waitFor();
        assert.ok(await g.evaluate(d => {
            const [a, c, f] = [".rpAchados", ".proximoPasso", ".rpFontes"].map(s => d.querySelector(s));
            return !!(a.compareDocumentPosition(c) & 4) && !!(c.compareDocumentPosition(f) & 4);
        }));
        let registro = (await chamadas()).proximo;
        assert.equal(registro.length, 1);
        // Famílias das fontes da própria pessoa. A matrícula em andamento conta, mas não decide.
        assert.deepEqual(registro[0].familias, ["bens", "certidoes", "dividas", "matricula", "processos"]);
        assert.deepEqual(registro[0].vazias, ["certidoes"]);
        assert.equal(registro[0].caso, null, "Sem caso, o passo não leva caso");
        assert.equal(registro[0].processos, 2);
        assert.equal(registro[0].ficha, 501);
        assert.equal(registro[0].outra, null);
        assert.equal(registro[0].motivo, "Cobrança extrajudicial do contrato de locação");
        assert.equal(registro[0].limite, 1, "Um próximo passo por pessoa");

        // Fontes recolhidas por padrão; abertas, agrupadas por assunto.
        const alternar = g.locator(".rpAbrirFontes");
        assert.equal(await alternar.innerText(), "Ver as 9 fontes consultadas");
        assert.equal(await alternar.getAttribute("aria-expanded"), "false");
        assert.equal(await g.locator(".rpGrupos").isVisible(), false);
        await alternar.click();
        assert.equal(await alternar.getAttribute("aria-expanded"), "true");
        assert.equal(await alternar.innerText(), "Esconder as 9 fontes consultadas");
        assert.deepEqual(await g.locator(".rpAssunto").allInnerTexts(),
            ["Imóveis", "Dívidas", "Protestos", "Certidões", "Processos"].map(t => t.toUpperCase()));
        assert.equal(await g.locator(".rpFonte").count(), 9);
        assert.equal(await g.locator('.rpFonte[data-fonte="tjsp_esaj_primeiro_grau"] .rpSelo').innerText(), "2 Processos");
        assert.equal(await g.locator('.rpFonte[data-fonte="cndt"] .rpEstado').innerText(), "Nada Consta");
        assert.equal(await g.locator('.rpFonte[data-fonte="registradores_matricula"] .rpEstado').innerText(), "Em Andamento");
        await conferirTela("resultado " + nome);
        await alternar.evaluate(el => el.scrollIntoView({ block: "start" }));
        await p.mouse.move(0, 0);
        await fotografar("resultado-fontes");
        await g.locator(".corpo").evaluate(c => { c.scrollTop = 0; });
        await fotografar("resultado");

        // Rodapé: ficha da pessoa e menu de ações.
        const rodape = g.locator(".pe");
        assert.equal(await rodape.getByRole("button", { name: "Nova Consulta" }).count(), 1);
        assert.equal(await rodape.getByRole("link", { name: "Abrir na Ficha" }).getAttribute("href"), "#perfil/501");
        const mais = rodape.locator(".rpMais");
        assert.equal(await mais.getAttribute("aria-expanded"), "false");
        await mais.click();
        assert.equal(await mais.getAttribute("aria-expanded"), "true");
        const menu = rodape.locator(".rpMenu");
        assert.equal(await menu.getByRole("link", { name: "Gerar relatório" }).getAttribute("href"), base + "/ficha/501/pdf");
        assert.equal(await menu.getByRole("link", { name: "Baixar comprovantes" }).getAttribute("href"), "/app/consulta/lote/1284/baixar");
        assert.equal(await menu.getByRole("link", { name: "Abrir página antiga" }).getAttribute("href"), "/app/consulta/lote/1284?antiga=1");
        await conferirTela("menu " + nome);
        await fotografar("menu");
        // Os PDFs saem por download e a gaveta fica aberta: pronto, na fila (202) ou limite (429).
        const endereco = p.url();
        const baixarComprovantes = async () => {
            if (!(await menu.isVisible())) await mais.click();
            await menu.getByRole("link", { name: "Baixar comprovantes" }).click();
        };
        let [arquivo] = await Promise.all([p.waitForEvent("download"), baixarComprovantes()]);
        assert.equal(arquivo.suggestedFilename(), "resultado_lote_1284.pdf");
        assert.equal(await menu.isVisible(), false, "O menu fecha depois da escolha");
        await baixarComprovantes();
        await p.waitForFunction(() => window.chamadas.avisos.some(a => a.includes("sendo montado")));
        await baixarComprovantes();
        await p.waitForFunction(() => window.chamadas.avisos.includes("Muitos pedidos seguidos. Aguarde um minuto e tente novamente."));
        await mais.click();
        [arquivo] = await Promise.all([p.waitForEvent("download"), menu.getByRole("link", { name: "Gerar relatório" }).click()]);
        assert.equal(arquivo.suggestedFilename(), "ficha-pessoa-39053344705.pdf");
        await mais.click();
        await menu.getByRole("link", { name: "Gerar relatório" }).click();
        await p.waitForFunction(() => window.chamadas.avisos.filter(a => a.startsWith("Muitos pedidos")).length === 2);
        assert.deepEqual(downloads, { lote: 3, ficha: 2 });
        assert.equal(p.url(), endereco, "Nenhum download troca a página");
        assert.equal(await g.locator(".rpPessoa").count(), 1, "A gaveta continua com o resultado");
        assert.ok((await chamadas()).avisos.includes("Gerando o relatório."));
        assert.equal(await menu.isVisible(), false);
        await rodape.getByRole("button", { name: "Nova Consulta" }).click();
        assert.deepEqual((await chamadas()).nova, ["p:501"]);

        // Troca de pessoa.
        await fichinhas.nth(1).click();
        assert.deepEqual(await fichinhas.evaluateAll(b => b.map(x => x.getAttribute("aria-pressed"))), ["false", "true", "false"]);
        assert.equal(await cabecalho.locator("h3").innerText(), "Ribeiro Lima Comércio Ltda");
        assert.equal(await cabecalho.locator(".rpDoc").innerText(), "CNPJ 11.222.333/0001-81");
        assert.equal(await cabecalho.locator(".rpVeredito").innerText(), "Há Dívida Ativa");
        assert.equal(await g.locator(".rpAbrirFontes").innerText(), "Ver as 5 fontes consultadas");
        assert.equal(await g.locator(".rpAbrirFontes").getAttribute("aria-expanded"), "false");
        assert.equal(await rodape.getByRole("link", { name: "Abrir na Ficha" }).getAttribute("href"), "#perfil/502");
        await fichinhas.nth(2).click();
        assert.equal(await cabecalho.locator("h3").innerText(), "Rafael Ribeiro Lima");
        assert.equal(await g.locator(".rpLimpo").innerText(), "Nada de atenção nas fontes consultadas");
        assert.equal(await g.locator(".rpAchado").count(), 0);
        await conferirTela("sem achados " + nome);
        await fotografar("sem-achados");
        await p.waitForFunction(() => window.chamadas.proximo.length === 3 && window.chamadas.proximo.every(r => "outra" in r));
        await fichinhas.nth(0).click();
        await g.locator(".proximoPasso").waitFor();
        registro = (await chamadas()).proximo;
        assert.equal(registro.length, 3, "Uma chamada por pessoa aberta");
        assert.deepEqual(registro.map(r => r.ficha), [501, 502, 503]);
        // Sem Emissão na CND Federal da empresa e certidão fora do ar de Rafael impedem o "veio vazio".
        assert.deepEqual(registro[1].familias, ["certidoes", "dividas", "vinculos"]);
        assert.deepEqual(registro[1].vazias, []);
        assert.deepEqual(registro[2].familias, ["certidoes", "dividas", "processos"]);
        assert.deepEqual(registro[2].vazias, ["dividas"], "Fonte fora do ar e tribunal inconclusivo não são vazio");

        // Achado e fonte abrem o detalhe; o Voltar devolve a mesma pessoa.
        await g.locator(".rpAchado").first().click();
        assert.deepEqual((await chamadas()).fonte[0], { id: 1284, pessoa: "p:501", fonte: "protestos", unicaPessoa: false });
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "Protestos em Cartório");
        assert.equal(await g.locator(".kick").innerText(), "Mariana Costa Ribeiro");
        const folha = g.locator(".rpFolha");
        assert.match(await folha.innerText(), /1 protesto, o Mais Recente em 14\/08\/2026\./u);
        assert.deepEqual(await folha.locator(".rpCampos dt").allInnerTexts(), ["Consultado em", "Protestos", "Valor Somado"]);
        assert.deepEqual(await folha.locator(".rpCampos dd").allInnerTexts(), ["24/12/2026", "1", "R$ 4.320,00"]);
        assert.deepEqual(await folha.locator(".rpItens li").allInnerTexts(), ["1º Tabelionato de Campinas, R$ 4.320,00, 14/08/2026"]);
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir comprovante em PDF" }).getAttribute("href"),
            "/app/consulta/resultado/9001/comprovante/protestos?preview=1");
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Ver na ficha" }).getAttribute("href"), "#perfil/501");
        await conferirTela("folha " + nome);
        await fotografar("folha");
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "4 pontos de atenção");
        assert.equal(await cabecalho.locator("h3").innerText(), "Mariana Costa Ribeiro");
        await g.locator(".rpAbrirFontes").click();
        await g.locator('.rpFonte[data-fonte="cndt"]').click();
        assert.deepEqual((await chamadas()).fonte[1], { id: 1284, pessoa: "p:501", fonte: "cndt", unicaPessoa: false });
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir comprovante em PDF" }).count(), 0);
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".rpAbrirFontes").getAttribute("aria-expanded"), "true", "O Voltar mantém as fontes abertas");
        assert.equal((await chamadas()).proximo.length, 3);

        // Lote de 8 pessoas: lista com busca no lugar das fichinhas.
        await p.evaluate(() => window.resultadoEstudio.abrir(1300));
        await g.locator(".rpSeletor").waitFor();
        assert.equal(await g.locator(".rpFicha").count(), 0);
        const atual = g.locator(".rpAtual");
        assert.match(await atual.innerText(), /Carla Mendes/u);
        assert.equal(await atual.getAttribute("aria-expanded"), "false");
        await atual.click();
        assert.equal(await atual.getAttribute("aria-expanded"), "true");
        const busca = g.getByRole("searchbox");
        const visiveis = () => g.locator(".rpOpcao:visible .rpOpcaoNome").allInnerTexts();
        assert.equal((await visiveis()).length, 8);
        await busca.fill("joão");
        assert.deepEqual(await visiveis(), ["João Pereira"]);
        await busca.fill("529.982");
        assert.deepEqual(await visiveis(), ["Ana Souza"]);
        await conferirTela("lista " + nome);
        await fotografar("lista");
        await g.locator(".rpOpcao:visible").click();
        assert.equal(await cabecalho.locator("h3").innerText(), "Ana Souza");
        assert.equal(await cabecalho.locator(".rpDoc").innerText(), "CPF 529.982.247-25");
        assert.equal(await atual.getAttribute("aria-expanded"), "false");
        assert.match(await atual.innerText(), /Ana Souza/u);

        // Alvo sem pessoa (placa): rótulo no cabeçalho, sem Ficha nem relatório.
        const antes = (await chamadas()).proximo.length;
        await p.evaluate(() => window.resultadoEstudio.abrir(1310));
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "Nada de atenção");
        assert.equal(await g.locator(".rpFicha, .rpSeletor").count(), 0);
        assert.equal(await cabecalho.locator("h3").innerText(), "Placa ABC1D23");
        assert.equal(await cabecalho.locator(".rpDoc").count(), 0);
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir na Ficha" }).count(), 0);
        await g.locator(".rpMais").click();
        assert.equal(await g.locator(".rpMenu").getByRole("link", { name: "Gerar relatório" }).count(), 0);
        assert.equal(await g.locator(".rpMenu").getByRole("link", { name: "Baixar comprovantes" }).count(), 1);
        await g.locator(".rpAbrirFontes").click();
        assert.equal(await g.locator(".rpAbrirFontes").innerText(), "Esconder a 1 fonte consultada");
        await conferirTela("placa " + nome);
        await fotografar("placa");
        await g.locator(".rpFonte").click();
        assert.deepEqual((await chamadas()).fonte.at(-1), { id: 1310, pessoa: "r:7001", fonte: "veicular_buskar_total", unicaPessoa: true });
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Ver na ficha" }).count(), 0);
        assert.equal((await chamadas()).proximo.length, antes, "Sem ficha não há próximo passo");

        // Base Privada é Vínculos: sem Onde Encontrar para Paulo. Lúcia tem o Quod vazio e os contatos
        // da Base Privada não contam nele. O caso de origem segue no passo.
        const jaFeitas = (await chamadas()).proximo.length;
        await p.evaluate(() => window.resultadoEstudio.abrir(1320, { casoId: 77 }));
        await g.locator(".rpPessoa").waitFor();
        await p.waitForFunction(n => window.chamadas.proximo.length === n + 1 && "caso" in window.chamadas.proximo.at(-1), jaFeitas);
        await g.locator(".rpFicha").nth(1).click();
        await p.waitForFunction(n => window.chamadas.proximo.length === n + 2 && "caso" in window.chamadas.proximo.at(-1), jaFeitas);
        const [doPaulo, daLucia] = (await chamadas()).proximo.slice(jaFeitas);
        assert.deepEqual(doPaulo.familias, ["vinculos"]);
        assert.equal(doPaulo.contatos, undefined);
        assert.deepEqual(daLucia.familias, ["localizar", "vinculos"]);
        assert.deepEqual(daLucia.vazias, ["localizar"]);
        assert.equal(daLucia.contatos, 0, "Contatos da Base Privada ficam fora de Onde Encontrar");
        assert.deepEqual([doPaulo.caso, daLucia.caso], [77, 77]);

        // Lote inexistente ou de outra conta.
        await p.evaluate(() => window.resultadoEstudio.abrir(999));
        await g.getByText("Não foi possível abrir o resultado desta consulta.").waitFor();
        assert.equal(await g.locator(".pe").getByRole("button", { name: "Tentar Novamente" }).count(), 1);

        assert.deepEqual(erros, []);
        console.log("Resultado na gaveta", nome, "OK");
    } finally {
        await p.close();
    }
}

try {
    for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) await testar(width, tema);
} finally {
    await browser.close();
}
