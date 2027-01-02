import { abrirCategoriaFicha } from "./estudio-componentes.mjs";
import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { abrirFamilia, componentes, conferirCaixa, conferirCor, justificar } from "./estudio-componentes.mjs";
import { amostras, porPessoa } from "./estudio-amostras.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/data-marcas-credito="[^"]*"/, `data-marcas-credito="${JSON.stringify({ protestos: { nome: "Cenprot", logo: "images/orgaos/cenprot.png" } }).replaceAll('"', "&quot;")}"`)
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const prints = process.env.ESTUDIO_CAPTURAS;
const familias = {
    credito: { titulo: "Crédito e Renda", simbolo: "report", cena: ".buscaCredito", espera: ".cursorRenda" },
    vinculos: { titulo: "Vínculos", simbolo: "rede", cena: ".teiaVinculos", espera: ".noTeia.raiz" },
    bens: { titulo: "Bens", simbolo: "home", cena: ".mapaBens", espera: ".varreduraBens" },
    dividas: { titulo: "Dívidas e Protestos", simbolo: "wallet", cena: ".impressora", espera: ".fenda span" },
    certidoes: { titulo: "Certidões", simbolo: "certificate", cena: ".folhasCertidoes", espera: ".esperando .papelCertidao i" },
};

const principais = { credito: /^credito_score/, vinculos: /^participacao/, bens: /^pesquisa/, dividas: /^protestos/, certidoes: /^cnd_federal/ };
const fonteDaFamilia = (familia, lote) => lote.final.rede.alvos[0].fontes.map(f => f.chave).find(c => principais[familia].test(c));

async function testar(width, tema, familia, variante) {
    const altura = width === 390 ? 844 : 900;
    const reduzido = ["Vazio", "Muitos", "Cpf", "SoScore", "SoRenda", "SemRenda", "SemRegistro", "Negativado", "NoveCredores", "NadaConsta", "SoProtestos", "EmpresaSemFaixa"].includes(variante);
    const extra = familia === "credito" && ["NoveCredores", "NadaConsta", "SoProtestos", "EmpresaSemFaixa"].includes(variante);
    const noveDividas = familia === "dividas" && variante === "NoveCredores";
    const lote = extra ? structuredClone(dados.lotes.creditoSoScore) : structuredClone(dados.lotes[noveDividas ? "dividas" : familia + variante]);
    if (extra) {
        const score = { valor: 138, faixa: "Baixo" };
        const neg = { nada: false, total: 11, valor: 450.09, protestos: 0, registros: Array.from({ length: 9 }, (_, i) => ({
            credor: "CREDORA FICTÍCIA " + (i + 1) + " LTDA", valor: i === 8 ? null : (9 - i) * 10 + .01,
            debito: "2025-11-13", inclusao: "2026-12-12", base: "Bureau Exemplo", uf: "SP",
        })) };
        if (variante === "NadaConsta") Object.assign(neg, { nada: true, total: 0, valor: 0, registros: [] });
        if (variante === "SoProtestos") Object.assign(neg, { total: 0, valor: null, registros: [], protestos: 3 });
        if (variante === "EmpresaSemFaixa") {
            score.faixa = null;
            const alvo = lote.final.rede.alvos[0];
            alvo.nome = "HORIZONTE SERVIÇOS Ltda";
            alvo.documento = "19131243000197";
            alvo.tipo_pessoa = "PJ";
            for (const f of alvo.fontes) {
                if (f.chave === "credito_score_pf") f.chave = "credito_score_pj";
                if (f.documento === "credito_score_pf") f.documento = "credito_score_pj";
            }
            lote.resultado.vinculos.tipo_pessoa = "PJ";
        }
        lote.resultado.credito = { score, negativacoes: neg, renda: null, cpf_situacao: null, obito: null,
            destaque: variante === "NadaConsta" ? "Nada Consta" : variante === "SoProtestos" ? "3 Protestos Informados" : "R$ 450,09",
            apoio: "Score 138" };
    }
    if (variante === "Negativado") {
        const neg = lote.resultado.credito.negativacoes;
        const nomes = ["BANCO EXEMPLO S.A.", "FORNECEDOR MODELO LTDA", "LOJA DE FERRAMENTAS", "BANCO EXEMPLO S.A."];
        neg.registros.forEach((r, i) => { r.credor = nomes[i]; });
    }
    assert.ok(lote, "Amostra ausente para " + familia + variante);
    if (variante === "SoScore") Object.assign(lote.resultado.credito, { negativacoes: null, destaque: "Não Informado" });
    const id = lote.final.consulta_lote_id;
    const empresa = lote.resultado.vinculos.tipo_pessoa === "PJ";
    const pessoaId = empresa ? dados.lista.pessoas.find(p => p.documento === "19131243000197").id : dados.busca.pessoas[0].id;
    lote.porPessoa.pessoas[0].pessoa_id = pessoaId;
    const ficha = noveDividas ? structuredClone(dados.comProtestos) : dados.comProtestos;
    if (noveDividas) {
        assert.equal(ficha.p.documento.replace(/\D/g, ""), lote.final.rede.alvos[0].documento.replace(/\D/g, ""));
        const cartorio = lote.resultado.dividas.find(d => d.fonte === "protestos" && !d.nada);
        const pge = lote.resultado.dividas.find(d => d.fonte === "pge_sp_divida_ativa");
        const protestos = [{ ...cartorio, valor: 10.01 }, { ...cartorio, valor: 20.02, desde: "25/08/2025" }];
        const credores = Array.from({ length: 9 }, (_, i) => ({
            ...pge, credor: "Credora Exemplo " + (i + 1) + " Ltda.", desde: "03/03/2021",
            valor: i === 8 ? null : (9 - i) * 10 + .01,
        }));
        lote.resultado.dividas = [...protestos, ...credores, ...lote.resultado.dividas.filter(d => d.nada)];
        Object.assign(lote.resultado.resumo, { dividas: 11, credores: 10, total_aberto: 470.11 });
        ficha.dados.historico = [
            { chave: "protestos", estado: "Consultado", origem: "Protestos em Cartório", resumo: "R$ 30,03",
                divida: { nada: false, total: 2, valor: 30.03, registros: protestos } },
            { chave: "pge_sp_divida_ativa", estado: "Consultado", origem: "Dívida Ativa de SP", resumo: "11 Registros",
                divida: { nada: false, total: 11, valor: null, registros: credores } },
            { chave: "pgfn_devedores", estado: "Consultado", origem: "Dívida Ativa da União", resumo: "Nada Consta", divida: null },
        ].map(h => ({ ...h, consultado_em: "21/12/2026", detalhes_url: lote.pagina + "?fonte=" + h.chave }));
    }
    const p = await browser.newPage({
        viewport: { width, height: altura }, hasTouch: width === 390, reducedMotion: reduzido ? "reduce" : "no-preference",
    });
    const erros = [], chamadas = [];
    p.setDefaultTimeout(20000);
    p.on("pageerror", e => erros.push(e.message));
    const { titulo, simbolo, cena, espera } = familias[familia];
    const fontes = lote.emCurso.rede.alvos[0].fontes.map(f => f.nome);
    // Retoma o mesmo registro que a pílula conserva ao recarregar a página.
    await p.addInitScript(info => {
        sessionStorage.setItem("estudio:lote:test:" + info.id, JSON.stringify({ ...info, inicio: Date.now() }));
    }, { id, titulo, simbolo, familia, fontes, pessoaId, fixa: true });
    // A navegação termina na troca de rota. A ficha completa tem sua própria suíte.
    if (familia === "vinculos") await p.addInitScript(() => {
        addEventListener("hashchange", e => {
            if (location.hash.startsWith("#perfil/")) e.stopImmediatePropagation();
        }, true);
    });
    let abrirFicha;
    const cadastro = new Promise(resolve => { abrirFicha = resolve; });
    let liberar;
    const pronta = new Promise(resolve => { liberar = resolve; });
    let final = reduzido;
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        chamadas.push(pathname);
        if (pathname === base + "/pessoas" && req.method() === "POST") {
            const { documento } = req.postDataJSON();
            if (dados.vinculadas[documento]) {
                await cadastro;
                return json(dados.vinculadas[documento]);
            }
            erros.push("Cadastro inesperado");
            return route.abort();
        }
        if (pathname === base + "/lista") return json(dados.lista);
        if (pathname === base + "/ficha/" + pessoaId) return json(ficha);
        if (pathname === base + "/catalogo/" + pessoaId) return json(dados.catalogoFicha);
        if (pathname === base + "/perfil/" + pessoaId && req.postDataJSON()?.somente_locais) return json(dados.comEndereco);
        if (noveDividas && pathname === base + "/perfil/" + pessoaId) return json(dados.perfil[pessoaId]);
        if (pathname === base + "/consultas/alvos") return json(req.postDataJSON().previa ? dados.alvos : dados.confirmada);
        if (pathname === "/app/consulta/nova/fontes/calcular-custo") {
            const fontes = req.postDataJSON().fontes.join(",");
            const cotacao = [dados.precos.protestos, dados.precos.busca_processual_nacional, dados.pacotes.certidoes, dados.pacotes.dividas]
                .find(c => c && Object.keys(c.precos_por_fonte_reais).join(",") === fontes);
            if (cotacao) return json(cotacao);
            if (fontes === "protestos") return json({ custo_total_reais: 9.90, saldo_suficiente: true,
                saldo_disponivel_reais: 150, precos_por_fonte_reais: { protestos: 9.90 } });
        }
        if (pathname === dados.lotes.semProtestos.pagina + "/status") return json(dados.lotes.semProtestos.final);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(dados.atalhos);
        if (pathname.startsWith("/app/consulta/nova/fontes/") && pathname.endsWith("-cartorio")) {
            const uf = searchParams.get("uf");
            const tipo = pathname.split("/").at(-1).split("-")[0];
            if (searchParams.get("fonte") !== "registradores_matricula") erros.push("Serviço incorreto");
            if (tipo === "preco" && searchParams.get("cartorio") !== (uf === "SP" ? "2" : "1")) erros.push("Cartório incorreto");
            return json(dados.onr[uf][tipo]);
        }
        if (pathname === "/app/consultas/alvos/cotar") {
            const pedido = req.postDataJSON();
            const uf = pedido.dados.imovel_uf;
            if (pedido.fonte !== "registradores_matricula" || pedido.alvo_ref !== dados.atalhos.referencia ||
                pedido.dados.imovel_matricula !== (uf === "SP" ? "002548" : "13851") ||
                pedido.dados.imovel_cartorio !== (uf === "SP" ? "2" : "1")) erros.push("Dados incorretos na cotação");
            return json(dados.onr[uf].cotacao);
        }
        if (pathname === lote.pagina + "/status") {
            await pronta;
            return json(final ? lote.final : lote.emCurso);
        }
        const daPessoa = porPessoa(pathname, lote, lote.resultado) || porPessoa(pathname, dados.lotes.semProtestos);
        if (daPessoa) return json(daPessoa);
        if (pathname === base + "/consultas/lote/" + id) return json(final ? lote.resultado : lote.andamento);
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname)) return json({ falta: [] });
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const corpo = g.locator(".corpo");
    const resultado = g.locator(".resultadoFamilia");
    const aguardarEntrada = () => g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
        .filter(a => Number.isFinite(a.effect.getTiming().iterations)).map(a => a.finished)));
    const conferir = async etapa => {
        await aguardarEntrada();
        const texto = await g.innerText();
        assert.doesNotMatch(texto, / — | · |undefined|null|NaN|\[object Object\]/iu);
        assert.ok(await g.evaluate(d => {
            const painel = d.querySelector(".corpo");
            return painel.scrollWidth <= painel.clientWidth + 1 && d.scrollWidth <= d.clientWidth + 1 &&
                d.getBoundingClientRect().bottom <= innerHeight + 1 &&
                [...painel.querySelectorAll("h3, h4, dd, b, button")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzido) {
            assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
        }
        if (prints && (!variante || ["credito", "dividas"].includes(familia) || variante === "Vazio")) {
            await p.evaluate(() => document.fonts.ready);
            const animations = etapa === "consultando" ? "allow" : "disabled";
            await p.screenshot({ path: `${prints}/${familia}${["credito", "dividas"].includes(familia) ? variante : ""}-${etapa}-${width}x${altura}-${tema}.png`, animations });
        }
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await p.locator(".pilulas .pil").click();
        if (!reduzido) {
            await g.locator(cena).waitFor();
            assert.equal(await g.locator(".carimbo, .negativa, .positiva, .comImovel, .itemCupom").count(), 0);
            assert.ok(await g.locator(espera).first().evaluate(el => el.getAnimations().some(a => a.playState === "running")));
            assert.equal(await g.locator(".pessoaTeia, .empresaTeia, .pistaVinculos").count(), 0);
            if (familia === "credito") {
                assert.equal(await g.locator(".comFaixa, .selecionada, .situacaoCredito").count(), 0);
                assert.match(await g.locator(".cenaConta").innerText(), /Consultando/);
                assert.ok(await g.locator(".cursorRenda").evaluate(el => el.getAnimations().some(a => a.playState === "running")));
            }
            liberar();
            if (familia === "credito") {
                assert.equal(lote.emCurso.rede.alvos[0].fontes.filter(f => f.estado === "recebida").length, 1);
                if (variante === "Escala") {
                    assert.equal(fontes.length, 3);
                    await g.locator(".creditoLinhaBase", { hasText: "Score 637" }).waitFor();
                    // O ponteiro tem mola: assenta no ângulo do score.
                    await p.waitForFunction(() => Math.abs(parseFloat(document.querySelector(".cenaMedidor .agulha").style.transform.slice(7)) - 24.66) < .1);
                    assert.equal(await g.locator(".mostrador.buscando, .selecionada").count(), 0);
                    assert.equal(await g.locator(".reguaRenda.buscando").count(), 1);
                } else if (variante === "Classe") {
                    assert.equal(fontes.length, 3);
                    await g.locator(".reguaRenda .selecionada").waitFor();
                    assert.equal(await g.locator(".selecionada").innerText(), "B");
                    assert.equal(await g.locator(".mostrador.buscando").count(), 1);
                    assert.equal(await g.locator(".cenaMedidor .comFaixa, .reguaRenda.buscando").count(), 0);
                } else {
                    await g.locator(".situacaoCredito.regular").waitFor();
                    assert.equal(await g.locator(".cenaMedidor .comFaixa, .selecionada").count(), 0);
                    assert.equal(await g.locator(".mostrador.buscando, .reguaRenda.buscando").count(), 2);
                    assert.deepEqual(await g.locator(".situacaoCredito .seloCredito").allInnerTexts(), ["Regular", "Aguardando"]);
                }
            }
            if (familia === "vinculos") {
                assert.equal(fontes.length, 3);
                assert.equal(lote.emCurso.rede.alvos[0].fontes.filter(f => f.estado === "recebida").length, 1);
                await g.locator(".pessoaTeia").first().waitFor();
                assert.equal(await g.locator(".pessoaTeia").count(), 2);
                assert.equal(await g.locator(".fioTeia").count(), 2);
                assert.equal(await g.locator(".empresaTeia, .pistaVinculos, .comum").count(), 0);
                assert.match(await g.locator(".andamentoFamilia").innerText(), /Participação Societária/);
            }
            if (familia === "certidoes") {
                await g.locator(".folhaConsulta.positiva").waitFor();
                assert.equal(await g.locator(".folhaConsulta").count(), 3);
                assert.equal(await g.locator(".carimbo").count(), 1);
                assert.equal(await g.locator(".pontosCertidoes .positiva").count(), 1);
                assert.equal(await g.locator(".alertaCertidao").count(), 1);
                assert.match(await g.locator(".alertaCertidao").innerText(), /Débito trabalhista/);
                assert.ok(await g.locator(".alertaCertidao").evaluate(el => el.getAnimations().some(a => a.animationName === "fonte-pulsa")));
                await conferirCor(g.locator(".carimbo"), "var(--alerta-fonte)");
            }
            if (familia === "dividas") {
                await g.locator(".itemCupom b").waitFor();
                assert.equal(await g.locator(".itemCupom").count(), 1);
                assert.match(await g.locator(".itemCupom").innerText(), /1\.647,06/);
                await g.locator("[data-tempo]", { hasText: /[1-9]/ }).waitFor();
                assert.equal(await g.locator(".totalCupom").count(), 0);
                assert.match(await g.locator(".contagemFontes").innerText(), /Fontes Respondidas\s*1 de 3[\s\S]*Tempo\s*\d+:\d\d/);
            }
            if (variante === "Veiculos") {
                assert.equal(fontes.length, 3);
                await g.locator(".empresaEncontrada").first().waitFor();
                assert.equal(await g.locator(".empresaEncontrada").count(), 2);
                assert.match(await g.locator(".empresaEncontrada").first().innerText(), /40%/);
                assert.equal(await g.locator(".comImovel, .manutencaoBens").count(), 0);
                assert.deepEqual(await g.locator(".parciaisBens b").allInnerTexts(), ["2"]);
            } else if (familia === "bens") {
                await g.locator(".ufMapa.comImovel").first().waitFor();
                assert.equal(await g.locator(".ufMapa").count(), 27);
                assert.deepEqual(await g.locator(".ufMapa.comImovel").allTextContents(), ["PR1", "SP1"]);
                assert.deepEqual(await g.locator(".parciaisBens b").allInnerTexts(), ["2"]);
                assert.equal(await g.locator(".empresaEncontrada").count(), 0);
                assert.equal(await g.locator(".manutencaoBens .odSelo[data-estado=pausada]").innerText(), "Pausada");
            }
            await conferir("consultando");
            await p.emulateMedia({ reducedMotion: "reduce" });
            assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
            await p.emulateMedia({ reducedMotion: "no-preference" });
            // A última parcial dura 900 ms. Ler a cena no navegador evita que ela
            // desapareça entre duas chamadas do Playwright em máquinas ocupadas.
            const marcadores = {
                credito: [".cenaMedidor .comFaixa", ".buscaRenda .selecionada"],
                vinculos: [".noTeia.comum"],
                dividas: [".totalCupom"],
            }[familia];
            if (marcadores) await g.evaluate((d, seletores) => {
                const observar = new MutationObserver(() => {
                    const texto = s => d.querySelector(s)?.innerText;
                    const quantidade = s => d.querySelectorAll(s).length;
                    if (!seletores.every(s => d.querySelector(s)?.getClientRects().length)) return;
                    d.ultimaParcial = {
                        score: texto(".creditoLinhaBase"), classe: texto(".buscaRenda .selecionada"),
                        buscando: quantidade(".buscaCredito .buscando"),
                        empresas: quantidade(".empresaTeia"), fios: quantidade(".fioTeia.comum"), pista: texto(".pistaVinculos"),
                        itens: quantidade(".itemCupom"), total: texto(".totalCupom"), rolo: texto(".rolo"),
                    };
                    observar.disconnect();
                });
                observar.observe(d, { childList: true, subtree: true, attributes: true, characterData: true });
            }, marcadores);
            final = true;
        } else liberar();
        await abrirFamilia(p, g, id, fonteDaFamilia(familia, lote));
        if (!reduzido) {
            const cena = await g.evaluate(d => d.ultimaParcial);
            if (familia === "credito") {
                assert.match(cena.score, /637/);
                assert.equal(cena.classe, "B");
                assert.equal(cena.buscando, 0);
            }
            if (familia === "vinculos") {
                assert.equal(cena.empresas, 3);
                assert.equal(cena.fios, 2);
                assert.match(cena.pista, /1 Pista/);
            }
            if (familia === "dividas") {
                assert.equal(cena.itens, 3);
                assert.match(cena.total, /2\.492,86/);
                assert.match(cena.rolo, /PGFN\s*Nada/);
            }
        }
        if (!reduzido) await aguardarEntrada();
        assert.deepEqual(await conferirCaixa(g), [], familia + variante);
        if (familia === "credito") {
            const { score, renda } = lote.resultado.credito;
            const texto = (await resultado.innerText()).replace(/\u00a0/g, " ");
            await g.getByRole("link", { name: "Abrir na Ficha" }).waitFor();
            assert.equal(await resultado.locator(".cartaoCredito").count(), 0);
            const peca = resultado.locator(".creditoPeca");
            if (score) {
                await p.waitForFunction(valor => document.querySelector("[data-score-valor]")?.textContent === String(valor), score.valor);
                assert.equal(await resultado.locator(".mostrador .agulha").count(), 1);
                assert.deepEqual(await resultado.locator(".creditoNumero small").allInnerTexts(), score.faixa ? [score.faixa] : []);
                assert.doesNotMatch(texto, /Escala de/);
            } else assert.equal(await resultado.locator(".mostrador, .dadosScore b").count(), 0);
            if (renda) {
                assert.match(texto, /R\$ 7\.350,00/);
                assert.equal(await resultado.locator(".dadosRenda .selecionada").innerText(), "B");
                assert.equal(await resultado.locator(".dadosRenda .seloCredito").innerText(), "Classe B2");
            } else assert.equal(await resultado.locator(".reguaRenda, .dadosRenda b").count(), 0);
            if (!variante) {
                assert.match(texto, /Viva e com CPF Regular/);
                assert.deepEqual(await resultado.locator(".situacaoCredito .seloCredito").allInnerTexts(), ["Regular", "Sem Registro"]);
                await resultado.locator('[data-orgao="cadastro_pf"] img').waitFor();
            } else if (variante === "SemRegistro") {
                assert.match(texto, /CPF Regular e sem Registro de Óbito/);
                assert.doesNotMatch(texto, /Viva/);
            } else {
                assert.doesNotMatch(texto, /Viva|Registro de Óbito/);
                assert.equal(await resultado.locator(".situacaoCredito").count(), Number(["Escala", "Classe"].includes(variante)));
            }
            const limpo = t => t.replace(/\u00a0/g, " ");
            if (variante === "Negativado") {
                assert.equal(limpo(await peca.locator(".creditoTotal strong").innerText()), "R$ 63.031,94");
                assert.equal(await peca.locator(".creditoTotal p").innerText(), "4 Registros em 3 Credores");
                const itens = peca.locator(".creditoAbrirCredor:visible");
                assert.equal(await itens.count(), 3);
                const primeiro = itens.first();
                assert.match(limpo(await primeiro.innerText()), /BANCO EXEMPLO S\.A\.[\s\S]*2 Registros, até 11\/2025[\s\S]*R\$ 51.091,86/);
                await primeiro.click();
                assert.equal(await primeiro.getAttribute("aria-expanded"), "true");
                assert.deepEqual((await peca.locator(".creditoRegistros:visible dl dd:first-of-type").allInnerTexts()).map(limpo)
                    .filter(x => x.startsWith("R$")), ["R$ 50.207,46", "R$ 884,40"]);
                await primeiro.click();
                assert.equal(await primeiro.getAttribute("aria-expanded"), "false");
            }
            if (variante === "NoveCredores") {
                assert.equal(await peca.locator(".creditoAbrirCredor:visible").count(), 4);
                assert.match(await peca.innerText(), /informou 11 registros e detalhou 9/);
                await peca.getByRole("button", { name: "Ver os 9 Credores" }).click();
                assert.equal(await peca.locator(".creditoAbrirCredor:visible").count(), 9);
                assert.match(await peca.locator(".creditoAbrirCredor").last().innerText(), /Não Informado/);
            }
            if (variante === "NadaConsta") {
                assert.equal(limpo(await peca.locator(".creditoTotal strong").innerText()), "R$ 0,00");
                assert.match(await peca.innerText(), /Nada Consta[\s\S]*Nenhum Registro/);
                assert.equal(await peca.locator(".creditoCredor").count(), 0);
            }
            if (variante === "SoProtestos") {
                assert.equal(await peca.locator(".creditoTotal strong").innerText(), "3 Protestos Informados");
                assert.equal(await peca.locator(".creditoCredor").count(), 0);
            }
            if (variante === "SoScore") {
                assert.equal(await peca.locator(".creditoTotal strong").innerText(), "Não Informado");
                assert.match(await peca.innerText(), /Sem Resposta[\s\S]*Isso não quer dizer que está sem dívida/);
            }
            if (variante === "EmpresaSemFaixa") {
                assert.equal(await peca.locator(".creditoNumero small").count(), 0);
                assert.ok(Math.abs(Number(await peca.locator(".agulha").getAttribute("data-angulo")) + 65.16) < .001);
            }
        } else if (variante === "Vazio") {
            if (familia === "dividas") assert.match(await resultado.locator(".creditoTotal").innerText(), /Nada Consta/);
            else assert.equal(await resultado.locator("h3").innerText(), "Nada Consta");
            assert.equal(await resultado.locator(".semResultados .linhaFonte").count(), fontes.length);
            for (const linha of await resultado.locator(".semResultados .linhaFonte").all()) {
                assert.ok((await linha.locator("b").innerText()).trim());
                assert.equal(await linha.locator(".seloData").innerText(), "21/12/2026");
            }
            if (familia === "bens") {
                assert.equal(await g.locator("[data-pedir], .proximoPasso button:has-text('Pedir')").count(), 0);
                assert.match(await g.locator(".pe").innerText(), /Abrir na Ficha/);
            }
        } else if (familia === "vinculos") {
            const muitos = variante === "Muitos";
            assert.equal(await resultado.locator(".socios article").count(), empresa ? (muitos ? 15 : 2) : 0);
            assert.equal(await resultado.locator(".empresas article").count(), empresa ? (muitos ? 25 : 3) : 2);
            assert.equal(await resultado.locator(".parentes article").count(), empresa ? 0 : 10);
            assert.equal(await resultado.locator(".pistaVinculos").count(), Number(!variante));
            assert.equal(await resultado.locator(".empresaAlvo").count(), Number(empresa));
            if (!variante) {
                assert.equal(await resultado.locator("h3").innerText(), "2 Sócios e 3 Outras Empresas");
                assert.match(await resultado.locator(".empresaAlvo").innerText(), /Ativa[\s\S]*27\/03\/2018[\s\S]*182\.000,00[\s\S]*Campinas/);
                assert.equal(await resultado.locator(".socios .abrirVinculo").count(), 1);
                assert.equal(await resultado.locator(".empresas .abrirVinculo").count(), 3);
                assert.match(await resultado.locator(".socios").innerText(), /\*\*\*\.982\.247-\*\*/);
                assert.doesNotMatch(await resultado.locator(".socios").innerText(), /%/);
                assert.match(await resultado.locator(".pistaVinculos").innerText(), /Marina Teles Andrade e Pedro Lima.*PONTE PROJETOS LTDA/);
                await resultado.locator(".socios .marcaFonte img").waitFor();
            } else if (muitos) {
                assert.equal(await resultado.locator(".socios .destaque").count(), 15);
            } else {
                assert.equal(await resultado.locator("h3").innerText(), "2 Empresas e 10 Parentes");
                assert.equal(await resultado.locator(".parentes .abrirVinculo").count(), 0);
            }
        } else if (familia === "bens") {
            const n = variante === "Muitos" ? 20 : 2;
            if (variante === "Veiculos") {
                assert.match(await resultado.locator(".listaVeiculos").innerText(), /Modelo[\s\S]*ABC1D23/);
                assert.equal(await resultado.locator(".manutencaoBens").count(), 0);
            }
            assert.equal(await resultado.locator("h3").innerText(), n + " Imóveis e 2 Empresas");
            assert.equal(await resultado.locator(".ufMapa").count(), 27);
            assert.equal(await resultado.locator(".comImovel").count(), 2);
            assert.equal(await resultado.locator(".listaImoveis [data-pedir]").count(), n);
            assert.equal(await resultado.locator(".listaEmpresas article").count(), 2);
            assert.equal(await resultado.locator(".listaEmpresas dt", { hasText: "Participação" }).count(), 1);
            assert.match(await resultado.locator(".listaEmpresas").innerText(), /19\.131\.243\/0001-97[\s\S]*40%/);
            assert.equal(await g.locator(".proximoPasso b").innerText(), "Pedir as " + n + " Matrículas");
        } else if (familia === "dividas") {
            const peca = resultado.locator(".creditoCompleta");
            const cartorios = peca.getByRole("list", { name: "Cartórios" });
            const credores = peca.getByRole("list", { name: "Credores", exact: true });
            assert.equal(await peca.locator(".creditoScore").count(), 0);
            assert.match(await peca.locator(".creditoTotal").innerText(), /Total em Aberto[\s\S]*Consta/);
            assert.deepEqual(await peca.locator(".creditoOrigem b").allInnerTexts(), ["Protestos em Cartório", "Dívida Ativa de SP"]);
            assert.match(await resultado.locator(".semResultados").innerText(), /Dívida Ativa da União[\s\S]*Nada em Aberto/);
            assert.match(await g.locator(".pe").innerText(), /Nova Consulta\s+Abrir na Ficha/);
            // O nome da fonte é maior que o das linhas dela.
            const letra = alvo => alvo.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
            assert.ok(await letra(peca.locator(".creditoOrigem b").first()) > await letra(peca.locator(".creditoNomeCredor b").first()));
            if (noveDividas) {
                const primeiro = cartorios.locator(".creditoAbrirCredor").first();
                await primeiro.click();
                assert.equal(await cartorios.locator(".creditoItens:visible li").count(), 2);
                assert.match(await primeiro.innerText(), /2 Protestos, até 08\/2025[\s\S]*30,03/);
                assert.match(await peca.locator(".creditoTotal strong").innerText(), /R\$\s*470,11/);
                assert.equal(await credores.locator(".creditoCredor:visible").count(), 4);
                await peca.getByRole("button", { name: "Ver Mais 5" }).click();
                assert.equal(await credores.locator(".creditoCredor:visible").count(), 9);
                assert.match(await credores.locator(".creditoCredor").last().innerText(), /Desde 03\/03\/2021[\s\S]*Sem Valor/);
                await primeiro.click();
            } else {
                assert.equal(await peca.locator(".creditoCredor").count(), 3);
                if (!variante) assert.match(await cartorios.innerText(), /Protesto de 20\/08\/2025[\s\S]*Campinas/);
                if (variante) {
                    await cartorios.locator(".creditoAbrirCredor").first().click();
                    assert.match(await cartorios.locator(".creditoItens:visible").innerText(), /20\/08\/2025[\s\S]*Campinas/);
                    assert.equal(await peca.locator(".creditoItens li, .creditoLinha").count(), 15);
                } else {
                    assert.match(await peca.locator(".creditoTotal strong").innerText(), /R\$\s*2\.492,86/);
                }
            }
            if (variante) assert.match(await peca.innerText(), /A soma considera apenas os valores informados\./);
        } else if (familia === "certidoes") {
            const muitas = variante === "Muitos";
            assert.match(await resultado.locator("h3").innerText(), muitas ? /10 Negativas e 1 Positiva/ : /2 Negativas e 1 Positiva/);
            assert.equal(await resultado.locator(".folhaConsulta").count(), muitas ? 12 : 3);
            assert.equal(await resultado.locator(".listaCertidoes .linhaFonte").count(), muitas ? 11 : 2);
            assert.equal(await resultado.locator(".listaCertidoes .indeterminada").count(), Number(muitas));
            assert.equal(await resultado.locator(".cartaoResultado").first().getAttribute("class"), "cartaoResultado certidaoPositiva");
            assert.match(await resultado.locator(".certidaoPositiva").innerText(), /Débito trabalhista[\s\S]*0000421-31.2025.5.15.0001[\s\S]*2.450,90/);
            assert.equal(await resultado.locator(".abrirPDF").count(), 3);
            for (const a of await resultado.locator(".abrirPDF").all()) {
                assert.match(await a.getAttribute("href"), /^\/app\/consulta\/resultado\/\d+\/comprovante\/\w+\?preview=1$/);
            }
            await resultado.locator(".certidaoPositiva .marcaFonte img").waitFor();
            assert.match(await resultado.innerText(), /Validade 19\/03\/2027/);
            assert.match(await g.locator(".pe .acoesResultado").innerText(), /Nova Consulta\s+Abrir na Ficha/);
        }
        if (!["credito", "dividas"].includes(familia)) {
            // O desenho vem do módulo e conserva o espaço durante a leitura.
            await g.locator("[data-arte] > svg").first().waitFor();
            assert.equal(await g.locator("[data-arte] > svg").count(), await g.locator("[data-arte]").count());
            assert.equal(await g.locator("svg.ilustraFamilia").count(), 0);
            assert.deepEqual(await g.locator(".arteResultado > .arteFamilia").evaluate(el => [el.offsetWidth, el.offsetHeight]), [50, 42]);
        }
        assert.equal(await g.locator(".passo[data-tela]").getAttribute("data-tela"), "resultado:" + familia);
        await conferir(variante === "Vazio" ? "vazio" : "resultado");
        if (noveDividas) {
            await g.getByRole("link", { name: "Abrir na Ficha" }).click();
            const categoria = await abrirCategoriaFicha(p, "dividas");
            const media = categoria.locator(".creditoMedia");
            await media.first().waitFor();
            assert.equal(await media.count(), 2);
            assert.match(await media.nth(0).locator(".creditoTotal").innerText(), /^Protestos em Cartório\s+R\$\s*30,03/);
            assert.deepEqual(await categoria.locator(".pfLinha[data-estado-linha=at] .odSelo").allTextContents(), ["2 Protestos", "11 Registros"]);
            assert.equal(await media.nth(0).locator(".creditoCredor").count(), 1);
            assert.equal(await media.nth(1).locator(".creditoCredor").count(), 2);
            const ver = media.nth(1).getByRole("link", { name: "Ver os 9 Credores" });
            assert.equal(await ver.getAttribute("href"), lote.pagina + "?fonte=pge_sp_divida_ativa");
            if (prints) {
                await media.nth(1).scrollIntoViewIfNeeded();
                await p.screenshot({ path: `${prints}/dividasNoveCredores-ficha-${width}x${altura}-${tema}.png`, animations: "disabled" });
            }
            await ver.click();
            await g.locator(".rpPessoa .creditoCompleta").waitFor();
        }
        if (familia === "vinculos") {
            assert.equal(await g.locator(".pe a").innerText(), empresa ? "Abrir Ficha da Empresa" : "Abrir na Ficha");
            assert.equal(await g.locator(".pe a").getAttribute("href"), "#perfil/" + pessoaId);
            assert.equal(await g.locator(".pe button").innerText(), "Nova Consulta");
            assert.ok(!chamadas.includes(base + "/pessoas"));
            if (!variante) {
                const doc = tema === "claro" ? "12345678909" : "11222333000181";
                const botao = resultado.locator(`[data-abrir-ficha="${doc}"]`);
                await botao.hover();
                await botao.focus();
                await conferirCor(botao, "var(--link, var(--blue))");
                await botao.click();
                assert.ok(await botao.isDisabled());
                await conferirCor(botao, "var(--tinta-suave, var(--sub))");
                abrirFicha();
                await p.waitForURL("**#perfil/" + dados.vinculadas[doc].id);
                assert.equal(chamadas.filter(path => path === base + "/pessoas").length, 1);
            }
        }
        const abrir = g.locator(".resultadoFamilia [data-abrir]").first();
        if (await abrir.count()) {
            const desenho = await g.locator("[data-arte] > svg").first().elementHandle();
            await abrir.click();
            assert.ok(await desenho.evaluate(el => el.isConnected), "o redesenho não troca o desenho");
        }
        if (variante === "SoProtestos") {
            const passo = g.locator("[data-credito-protestos]");
            await passo.getByText("Ver os 3 Protestos").waitFor();
            // Diz quem avisou e qual fonte será consultada.
            assert.match(await passo.innerText(), /A consulta de crédito avisou que há protestos, sem dizer o cartório nem o valor\. Busca na CENPROT/);
            await passo.locator(".iconeProximo img").evaluate(img => img.decode());
            // O botão fica abaixo do texto, que não pode virar uma coluna estreita.
            assert.ok(await passo.evaluate(el => {
                const texto = el.querySelector(".apoio").getBoundingClientRect();
                return texto.bottom <= el.querySelector(":scope > button").getBoundingClientRect().top && texto.width > el.clientWidth * .6;
            }));
            if (prints) await p.screenshot({ path: `${prints}/passo-protestos-${width}-${tema}.png`, animations: "disabled" });
            await passo.getByRole("button", { name: "Consultar" }).click();
            await g.locator("#direct").waitFor();
            assert.equal(await g.locator('.op[aria-pressed="true"]').getAttribute("data-fonte"), "protestos");
            assert.match(await g.locator("#direct").innerText(), /R\$\s*[\d.,]+/);
            assert.ok(!chamadas.some(path => path.endsWith("/executar")));
        }
        if (variante === "Muitos" || variante === "Cpf") {
            await corpo.locator(".resultadoCompleto").scrollIntoViewIfNeeded();
            assert.ok(await corpo.evaluate(d => d.scrollTop > 0));
        }
        if (variante === "Vazio" && ["vinculos", "credito"].includes(familia) && width === 1440 && tema === "claro") {
            const nova = g.getByRole("button", { name: "Nova Consulta" });
            if (familia === "vinculos" || await nova.count()) {
                await nova.click();
                await g.getByText(familia === "credito" ? "O que consultar?" : "Que vínculos procurar?", { exact: true }).waitFor();
                assert.equal(await g.locator('[aria-current="step"]').innerText(), "Escolher");
            }
        }
        if (variante === "Vazio" && familia === "dividas" && width === 1440 && tema === "claro") {
            // O que já tem resposta aparece com o link da fonte e não cria um novo pedido.
            await g.getByRole("button", { name: "Nova Consulta" }).click();
            const salvo = g.getByRole("link", { name: "Ver Grátis" });
            await salvo.waitFor();
            assert.match(await salvo.getAttribute("href"), /fonte=protestos/);
            assert.equal(await p.locator(".pil").count(), 0);
            assert.ok(!chamadas.some(path => path.endsWith("/cotar")));
        }
        if (!variante && familia === "certidoes") {
            const pdf = resultado.locator(".abrirPDF").first();
            await pdf.hover();
            await pdf.focus();
            await conferirCor(pdf, "var(--icone-fundo)", "backgroundColor");
        }
        if (!variante && familia === "bens") {
            const todas = tema === "escuro";
            const botao = todas ? g.locator(".proximoPasso .odBotao") : resultado.locator("[data-pedir]").first();
            await botao.focus();
            await botao.click();
            const preco = valor => valor.toLocaleString("pt-BR", { style: "currency", currency: "BRL" }).replace(/\s/g, "");
            const conferirEscolha = async (uf, cidade, registro, matricula) => {
                await g.locator(".precoDados", { hasText: /R\$/ }).waitFor();
                assert.equal(await g.locator('[aria-current="step"]').innerText(), "Escolher");
                for (const [campo, valor] of Object.entries({ sp: matricula, region: uf, town: cidade, registry: registro })) {
                    assert.equal(await g.locator("#" + campo).inputValue(), valor);
                }
                assert.equal(await g.locator(".previaMatricula").count(), 0);
                assert.ok((await g.locator(".precoDados").innerText()).replace(/\s/g, "").endsWith(preco(dados.onr[uf].preco.preco.total)));
                await justificar(g, "Análise de Risco");
                await g.locator("#sendOrder:enabled").waitFor();
                assert.equal((await g.locator("#sendOrder").innerText()).replace(/\s/g, ""), "Consultar," + preco(dados.onr[uf].cotacao.custo_total_reais));
            };
            await conferirEscolha("SP", "CAMPINAS", "2", "002548");
            assert.equal(await g.locator("#matriculaLote option").count(), todas ? 2 : 0);
            if (todas) {
                await g.locator("#editarPedido").click();
                await g.locator("#matriculaLote").selectOption("1");
                await conferirEscolha("PR", "Curitiba", "1", "13851");
            }
            assert.equal(chamadas.filter(path => path.endsWith("/cotar")).length, todas ? 2 : 1);
        }
        assert.ok(!chamadas.some(path => path.endsWith("/executar")));
        assert.deepEqual(erros, []);
        console.log(familia, variante || "consultando e resultado", width, tema, "OK");
    } catch (e) {
        console.error(familia, variante, width, tema, erros, chamadas.slice(-8), await g.evaluateAll(ds =>
            ds.flatMap(d => [d, ...d.querySelectorAll(".corpo, h3, h4, dd, b, button")].map(e => [e.className, e.clientWidth, e.scrollWidth, e.getBoundingClientRect().bottom]))));
        if (prints) await p.screenshot({ path: prints + "/falha.png" });
        throw e;
    } finally {
        abrirFicha();
        liberar();
        await p.close();
    }
}

try {
    for (const familia of process.argv.length > 2 ? process.argv.slice(2) : Object.keys(familias)) {
        if (familia === "credito") {
            for (const width of larguras([1440, 390]))
                for (const tema of temas(["claro", "escuro"])) await testar(width, tema, familia, "Negativado");
            for (const variante of ["Escala", "Classe", "SoScore", "SemRenda", "SoRenda", "SemRegistro", "NoveCredores", "NadaConsta", "SoProtestos", "EmpresaSemFaixa"])
                await testar(390, "escuro", familia, variante);
            await testar(1440, "claro", familia, "SoProtestos");
        }
        if (familia === "bens") await testar(390, "claro", familia, "Veiculos");
        if (familia === "vinculos") await testar(390, "escuro", familia, "Cpf");
        for (const width of larguras([1440, 390]))
            for (const tema of temas(["claro", "escuro"]))
                for (const variante of familia === "credito" ? ["", "Vazio"] : familia === "dividas" ? ["", "Vazio", "Muitos", "NoveCredores"] : ["", "Vazio", "Muitos"])
                    await testar(width, tema, familia, variante);
    }
} finally {
    await browser.close();
}
