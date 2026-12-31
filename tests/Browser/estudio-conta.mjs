import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync, mkdirSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";

const pasta = ".trabalho/prints";
mkdirSync(pasta, { recursive:true });
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php","utf8")).replace(/{{.*?}}/g,"teste");
const perfil = {
    name:"Marina", sobrenome:"Costa", desde:"03/09/2026", email:"marina@example.org", verificado:true,
    cpf:"52998224725", cpf_conferido:true, telefone:"(19) 99812-4410", celular_confirmado:true, empresa:"Costa & Lima Advogados Associados",
    cnpj:"11.222.333/0001-81", whatsapp:true, aparelhos:[{ atual:true, navegador:"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36" },
        { navegador:"Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Version/18.1 Mobile/15E148 Safari/604.1", atividade:1798362345 }],
    certificado:{ pode:true, titular:"COSTA E LIMA ADVOGADOS ASSOCIADOS", cnpj:"11.222.333/0001-81", validade:"14/01/2027", dias:15 },
    plano:"Profissional", saldo:182.40, cota:{ limite:25, usado:7, diaria:true }, total:12,
    equipe:[{nome:"Marina Costa",papel:"Titular"},{nome:"Pedro Lima",papel:"Gestor"},{nome:"Ana Souza",papel:"Operador"},{nome:"Rui Dias",papel:"Operador"}],
};
let pagamentos = 0;
const gravacoes = [], privados = { novidades:false, exclusao_em:null, papel:"titular", documentos:[
    {nome:"Termos de Uso", url:"/termos", aceito_em:"2026-10-12T15:00:00Z"}, {nome:"Política de Privacidade", url:"/privacidade", aceito_em:"2026-10-12T15:00:00Z"}] };
const browser = await chromium.launch({ executablePath:process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([1440,390])) {
        const p = await browser.newPage({ viewport:{width,height:width===390 ? 844 : 900} });
        p.setDefaultTimeout(4000);
        const erros = [];
        p.on("pageerror", e => erros.push(e.message));
        await p.route("**/*", route => {
            const path = new URL(route.request().url()).pathname;
            if (/^\/(css|js|images|build|binary_files)\//.test(path)) return route.fulfill({path:"public"+path});
            if (path.endsWith("/estudio")) return route.fulfill({contentType:"text/html",body:html});
            if (path.endsWith("/estudio/conta/saldo")) return route.fulfill({json:{
                ...perfil, mensalidade:109, minimo:1, documento:false, cartao:{rotulo:"Visa •••• 4821", bandeira:"Visa", final:"4821"},
                fora_da_cota:"R$ 0,50 por consulta", renova_em:"09/01/2027",
                extrato:[
                    {data:"23/12/2026",valor:200,descricao:"Depósito por Pix",pix:true,meio:"pix"},
                    {data:"23/12/2026",valor:-42.8,descricao:"Matrícula 45.210, 2º RI de Campinas",logo:"/images/orgaos/onr.svg",orgao:"ONR"},
                    {data:"22/12/2026",valor:-3.9,descricao:"Busca Nacional de Processos, Rafael Duarte",logo:"/images/orgaos/cnj.svg",orgao:"CNJ"},
                    {data:"21/12/2026",valor:0,descricao:"Localizar, Rafael Duarte",cota:"Cota do Dia"},
                    {data:"18/12/2026",valor:100,descricao:"Depósito por Cartão",meio:"cartao"},
                ],
            }});
            if (path === "/app/pagamento/asaas") {
                assert.deepEqual(route.request().postDataJSON(), {amount:200,forma:"pix"});
                // Alterna: aguardando o Pix e, no pedido seguinte, já creditado (Asaas simulado).
                return route.fulfill({json:++pagamentos % 2 ? {saldo_liberado:false, point_of_interaction:{transaction_data:{qr_code:"pix-teste"}}}
                    : {saldo_liberado:true, comprovante:{saldo_adicionado:200, saldo_atual:382.4}}});
            }
            if (path === "/app/minha-empresa/certificado") {
                gravacoes.push(route.request().method() + " certificado");
                if (route.request().method() === "POST") {
                    assert.match(route.request().headers()["content-type"], /^multipart\/form-data/);
                    return route.fulfill({status:422, json:{message:"Não foi possível abrir o certificado: senha incorreta ou arquivo inválido."}});
                }
                perfil.certificado = { pode:true };
                return route.fulfill({json:{message:"Certificado removido."}});
            }
            if (path === "/app/perfil/privacidade") return route.fulfill({json:privados});
            if (path.startsWith("/app/privacidade/")) {
                gravacoes.push(path);
                if (path.includes("/marketing/")) privados.novidades = path.endsWith("/conceder");
                else privados.exclusao_em = path.endsWith("/cancelar") ? null : "2026-12-29T15:00:00Z";
                return route.fulfill({json:{message:"ok"}});
            }
            if (path.endsWith("/estudio/conta")) return route.fulfill({json:perfil});
            if (path === "/app/perfil" && route.request().method()==="PATCH") {
                perfil.name = route.request().postDataJSON().name;
                return route.fulfill({json:{success:true}});
            }
            return route.fulfill({status:404,json:{}});
        });
        await p.goto("http://estudio.test/app/investigacao/estudio#conta");
        await p.locator(".contaPessoa").waitFor().catch(async e => { throw Error([e.message,erros,await p.locator("#content").innerText()].join("\n")); });
        assert.equal(await p.locator(".contaSelos .odChip").count(),3);
        assert.equal(await p.locator(".contaSelos").innerText().then(t => t.replace(/\s+/g," ").trim()),
            "E-mail Verificado Celular Confirmado CPF Conferido na Receita");
        for (const [linha, texto] of [["CPF","Travado"],["Celular e WhatsApp","Confirmado"],["E-mail de Acesso","Verificado"]])
            await p.locator(".contaLinha", {hasText:linha}).locator(".odChip", {hasText:texto}).waitFor();
        await p.getByText("Este Chrome no Windows e um iPhone",{exact:true}).waitFor();
        assert.equal(await p.getByText(/Trocada em/).count(), 0, "Sem data gravada, a senha não diz quando mudou");
        const empresa = p.locator(".contaEmpresa strong").first();
        if (width === 390) {
            // No celular: nome da empresa em uma linha, com reticências se não couber, chip embaixo do dado e selos curtos.
            assert.ok(await empresa.evaluate(el => getComputedStyle(el).textOverflow === "ellipsis" && getComputedStyle(el).whiteSpace === "nowrap"));
            const dado = await p.locator(".contaLinha", {hasText:"Celular e WhatsApp"}).locator("strong").boundingBox();
            const chipCel = await p.locator(".contaLinha", {hasText:"Celular e WhatsApp"}).locator(".odChip").boundingBox();
            assert.ok(chipCel.y >= dado.y + dado.height - 1, "Chip embaixo do dado no celular");
            assert.equal(await p.locator(".contaSelos .odChip").first().evaluate(el => el.getBoundingClientRect().width < 100), true);
        } else assert.equal(await empresa.evaluate(el => el.scrollWidth <= el.clientWidth), true);
        assert.equal(await p.locator(".contaAvatares b").last().textContent(),"+8");
        await p.getByText("Ver as 12 Pessoas").waitFor();
        // Abas em uma linha só, com o ícone à esquerda.
        assert.ok(await p.locator(".odAba").first().evaluate(a => getComputedStyle(a).flexDirection !== "column"));
        for (const tema of ["claro","escuro"]) {
            if (tema==="escuro") await p.click("#theme");
            await p.evaluate(() => document.fonts.ready);
            const foto = async nome => {
                await p.evaluate(() => Promise.allSettled(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished)));
                assert.equal(await p.locator("#content").evaluate(el => el.scrollWidth <= el.clientWidth),true);
                await p.screenshot({path:pasta+"/"+nome+"-"+width+"-"+tema+".png"});
            };
            await foto("perfil");
            await p.locator(".contaLinha", {hasText:"Aparelhos Conectados"}).scrollIntoViewIfNeeded();
            await foto("perfil-acesso");
            await p.evaluate(() => document.querySelector("#content").scrollTop = 0);
            await p.click('[data-editar=nome]');
            await p.locator("dialog input[name=name]").waitFor();
            await foto("alterar");
            const campo = await p.locator("dialog input[name=name]").boundingBox();
            const gaveta = await p.locator("dialog[open]").boundingBox();
            assert.ok(campo.x - gaveta.x >= 16, "Gaveta sem respiro lateral");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({state:"hidden"});
            await p.click('[data-editar=aparelhos]');
            await p.getByText("Sair dos Outros").waitFor();
            await foto("aparelhos");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({state:"hidden"});
            await p.evaluate(() => document.querySelector("#content").scrollTop = 0);
        }
        await p.click('[data-editar=nome]');
        await p.fill("dialog input[name=name]", "Rosa");
        await p.getByText("Salvar",{exact:true}).click();
        await p.locator(".contaPessoa h2").filter({hasText:"Rosa Costa"}).waitFor();
        perfil.name = "Marina";
        await p.getByRole("link", {name:"Saldo",exact:true}).click();
        await p.locator(".saldoHero").waitFor();
        // Relógio da cota do Estúdio e as linhas do plano e do extrato do desenho.
        assert.match(await p.locator(".saldoHero od-relogio-cota").innerText(), /^Volta em \d{2}:\d{2}:\d{2} \(00:00\)$/);
        for (const [rotulo, valor] of [["Fora da Cota","R$ 0,50 por consulta"],["Renova em","09/01/2027"],["Mensalidade","R$ 109,00 por Mês"]])
            assert.equal((await p.locator(".contaPar", {hasText:rotulo}).locator("b").innerText()).replace(/\s/g," "), valor);
        assert.equal(await p.locator(".saldoTransacao").count(), 5);
        assert.equal(await p.locator(".saldoTransacao", {hasText:"Localizar"}).locator("b").innerText(), "Cota do Dia");
        assert.equal(await p.locator(".saldoCartao strong").innerText(), "Final 4821");
        assert.equal(await p.getByText(/Vence em/).count(), 0, "Sem validade: o Asaas não a devolve");
        for (const tema of ["escuro","claro"]) {
            if (tema==="claro") await p.click("#theme");
            const foto = async nome => {
                // Espera a troca de tema e a entrada da folha e da gaveta terminarem.
                await p.evaluate(() => Promise.allSettled(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished)));
                await p.screenshot({path:pasta+"/"+nome+"-"+width+"-"+tema+".png"});
            };
            await foto("saldo");
            if (width === 390) {
                await p.locator(".odAcoes summary").click();
                await foto("saldo-mais");
                await p.locator(".odAcoesLista .odAcao").first().waitFor();
                assert.deepEqual(await p.locator(".odAcoesLista .odAcao b").allInnerTexts(), ["Ver Tudo do Plano"]);
                await p.mouse.click(10, 10);
                await p.locator(".odAcoes[open]").waitFor({state:"detached"});
            }
            await p.getByRole("button",{name:"Entradas"}).click();
            assert.equal(await p.getByRole("button",{name:"Entradas"}).getAttribute("aria-pressed"),"true");
            await foto("saldo-entradas");
            await p.locator("#saldoExtrato").scrollIntoViewIfNeeded();
            await foto("saldo-extrato");
            await p.evaluate(() => document.querySelector("#content").scrollTop = 0);
            await p.getByRole("button",{name:"R$ 200",exact:true}).click();
            assert.equal(await p.locator("dialog input[name=amount]").inputValue(),"200");
            const passo = () => p.locator("dialog[open] .saldoPassos [aria-current=step]").innerText();
            const rodape = () => p.locator("dialog[open] .pe").innerText().then(t => t.replace(/\s+/g," ").trim());
            assert.equal(await passo(), "Valor");
            assert.equal(await rodape(), "Cancelar Continuar");
            assert.equal((await p.locator("dialog[open] .saldoDepois output").innerText()).replace(/\s/g," "), "R$ 382,40");
            await foto("saldo-valor");
            await p.getByRole("button",{name:"Continuar",exact:true}).click();
            await p.getByRole("radio",{name:"Pix",exact:true}).waitFor();
            assert.equal(await p.locator("dialog[open] .gt h2").innerText(),"Depositar");
            assert.equal(await passo(), "Pagamento");
            assert.equal(await p.locator("dialog[open] .saldoPassos .feito").count(), 2);
            assert.equal(await rodape(), "Voltar Pagar R$ 200,00");
            // Voltar leva à etapa do valor sem perder o que foi escolhido.
            await p.locator("dialog[open] .pe").getByRole("button",{name:"Voltar"}).click();
            assert.equal(await p.locator("dialog input[name=amount]").inputValue(),"200");
            await p.getByRole("button",{name:"Continuar",exact:true}).click();
            await p.getByRole("radio",{name:"Pix",exact:true}).waitFor();
            const radio = await p.getByRole("radio",{name:"Pix",exact:true}).boundingBox();
            assert.ok(radio.x - (await p.locator("dialog[open]").boundingBox()).x >= 16, "Gaveta sem respiro lateral");
            await foto("saldo-pagamento");
            await p.getByRole("button",{name:"Pagar R$ 200,00",exact:true}).click();
            await p.getByText("Pix Copia e Cola").waitFor();
            assert.equal(await rodape(), "Fechar");
            await foto("saldo-pronto");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({state:"hidden"});
            // Depósito confirmado: a terceira barra acende e o rodapé só fecha.
            await p.getByRole("button",{name:"R$ 200",exact:true}).click();
            await p.getByRole("button",{name:"Continuar",exact:true}).click();
            await p.getByRole("button",{name:"Pagar R$ 200,00",exact:true}).click();
            await p.locator("dialog[open] .saldoPronto h3").filter({hasText:"na Sua Conta"}).waitFor();
            assert.equal(await passo(), "Pronto");
            assert.equal(await p.locator("dialog[open] .saldoPassos .feito").count(), 3);
            assert.equal(await rodape(), "Fechar");
            await foto("saldo-concluido");
            await p.locator("dialog[open] .pe").getByRole("button",{name:"Fechar"}).click();
            await p.locator("dialog[open]").waitFor({state:"hidden"});
        }
        // Certificado Digital na gaveta: a recusa fica nela e a remoção pergunta antes.
        await p.goto("http://estudio.test/app/investigacao/estudio#conta");
        await p.reload();
        const linhaCertificado = p.locator(".contaLinha", {hasText:"Certificado Digital"}), certificado = p.locator("dialog.gaveta[open]");
        assert.match(await linhaCertificado.innerText(), /Válido até 14\/01\/2027[\s\S]*Vence em 15 Dias/);
        await linhaCertificado.getByRole("button", {name:"Ver"}).click();
        await certificado.locator("[name=certificado]").setInputFiles({name:"empresa.pfx", mimeType:"application/x-pkcs12", buffer:Buffer.from("x")});
        await certificado.locator("[name=senha]").fill("errada");
        await certificado.getByRole("button", {name:"Trocar Certificado"}).click();
        await certificado.getByRole("alert").filter({hasText:"senha incorreta"}).waitFor();
        assert.equal(await certificado.locator(".selo .odCategoria svg").count(), 1);
        for (const tema of ["claro","escuro"]) {
            if (tema === "escuro") await p.evaluate(() => document.querySelector("#theme").click());
            await p.waitForTimeout(400);
            await p.screenshot({path:pasta+"/perfil-certificado-"+width+"-"+tema+".png"});
        }
        await p.evaluate(() => document.querySelector("#theme").click());
        await certificado.getByRole("button", {name:"Remover"}).click();
        await p.getByRole("alertdialog").getByRole("button", {name:"Remover"}).click();
        await linhaCertificado.getByText("Nenhum Certificado").waitFor();
        perfil.certificado = { pode:true, titular:"COSTA E LIMA", cnpj:"11.222.333/0001-81", validade:"14/01/2027", dias:15 };
        // Seus Dados na gaveta: a chave grava na hora e a exclusão só vai depois da confirmação.
        await p.goto("http://estudio.test/app/investigacao/estudio#conta");
        await p.reload();
        await p.locator(".contaPessoa").waitFor();
        assert.equal(await p.locator('#content a[href="#alertas/avisos"]').count(), 1);
        gravacoes.length = 0;
        privados.novidades = false;
        const abrirDados = () => p.locator(".contaLinha", {hasText:"Seus Dados"}).getByRole("button").click();
        await abrirDados();
        const dados = p.locator("dialog[open]", {hasText:"Baixar Meus Dados"});
        await dados.getByText("Aceite em 12/10/2026").first().waitFor();
        await dados.getByRole("switch").click();
        await dados.locator(".odChave[aria-checked=true]").waitFor();
        for (const tema of ["claro","escuro"]) {
            if (tema === "escuro") await p.evaluate(() => document.querySelector("#theme").click());
            await p.waitForTimeout(400);
            await p.screenshot({path:pasta+"/perfil-dados-"+width+"-"+tema+".png"});
        }
        await p.evaluate(() => document.querySelector("#theme").click());
        await dados.getByRole("button", {name:"Pedir"}).click();
        await p.getByRole("button", {name:"Excluir Minha Conta"}).waitFor();
        assert.deepEqual(gravacoes, ["/app/privacidade/marketing/conceder"]);
        await p.getByRole("button", {name:"Excluir Minha Conta"}).click();
        await dados.getByRole("button", {name:"Cancelar Pedido"}).click();
        await dados.getByRole("button", {name:"Pedir"}).waitFor();
        assert.deepEqual(gravacoes.slice(1), ["/app/privacidade/exclusao", "/app/privacidade/exclusao/cancelar"]);
        await p.keyboard.press("Escape");
        // Membro: caixa da conta e o próprio limite; nada de depósito, cartão, recarga ou plano.
        Object.assign(perfil, { titular:false, limite_membro:{ teto:50, disponivel:32.5 } });
        await p.goto("http://estudio.test/app/investigacao/estudio#conta");
        await p.reload();
        await p.locator(".contaPessoa").waitFor();
        const limite = async () => assert.equal((await p.locator(".contaPar", {hasText:"Seu Limite de Gasto"}).locator("b").innerText())
            .replace(/\s/g," "), "R$ 32,50 livres de R$ 50,00");
        await limite();
        assert.equal(await p.getByRole("link", {name:/Depositar|Ver Cotas/}).count(), 0);
        await p.locator(".contaPessoa").getByText("Membro da conta desde").waitFor();
        // Quem não é titular nem gestor não vê o que o servidor recusa.
        await p.evaluate(() => { Object.assign(document.body.dataset, { titular:"0", gestor:"0" }); location.hash = "#conta/saldo"; });
        await p.locator(".saldoHero").waitFor();
        await p.evaluate(() => { location.hash = "#conta"; });
        await p.locator(".contaPessoa").waitFor();
        assert.deepEqual((await p.locator(".odAbas .odAba").allInnerTexts()).map(t => t.trim()), ["Perfil","Saldo","Suporte"]);
        assert.equal(await p.locator('#content a[href*="/app/planos"], #content a[href*="/app/perfil/equipe"], #content a[href="/app/minha-empresa"]').count(), 0);
        for (const tema of ["claro","escuro"]) {
            if (tema === "escuro") await p.click("#theme");
            await p.evaluate(() => Promise.allSettled(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished)));
            assert.equal(await p.locator("#content").evaluate(el => el.scrollWidth <= el.clientWidth),true);
            await p.screenshot({path:pasta+"/perfil-membro-"+width+"-"+tema+".png"});
        }
        await p.click("#theme");
        await p.goto("http://estudio.test/app/investigacao/estudio#conta/saldo/depositar");
        await p.locator(".saldoHero").waitFor();
        await limite();
        assert.equal(await p.locator("dialog[open]").count(), 0, "Membro não abre o depósito pelo endereço");
        assert.equal(await p.locator("[data-depositar], [data-valor], [data-cartao], [data-recarga], [data-chave], .odAcoes").count(), 0);
        assert.equal(await p.getByRole("link", {name:/Ver Extrato Completo|Ver Tudo do Plano/}).count(), 0);
        for (const tema of temas(["claro","escuro"])) {
            if (await p.evaluate(() => document.querySelector("#theme") !== null) && tema === "escuro") await p.click("#theme");
            await p.evaluate(() => Promise.allSettled(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished)));
            assert.equal(await p.locator("#content").evaluate(el => el.scrollWidth <= el.clientWidth),true);
            await p.screenshot({path:pasta+"/saldo-membro-"+width+"-"+tema+".png"});
        }
        delete perfil.titular;
        delete perfil.limite_membro;
        assert.deepEqual(erros,[]);
        await p.close();
    }
} finally {
    await browser.close();
}
