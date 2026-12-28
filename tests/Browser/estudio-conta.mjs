import assert from "node:assert/strict";
import { readFileSync, mkdirSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";

const pasta = ".trabalho/prints";
mkdirSync(pasta, { recursive:true });
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php","utf8")).replace(/{{.*?}}/g,"teste");
const perfil = {
    name:"Marina", sobrenome:"Costa", desde:"03/09/2026", email:"marina@example.org", verificado:true,
    cpf:"52998224725", telefone:"(19) 99812-4410", celular_confirmado:true, empresa:"Costa & Lima Advogados Associados",
    cnpj:"11.222.333/0001-81", whatsapp:true, aparelhos:[{ atual:true, navegador:"Chrome Windows" },{ navegador:"Safari iPhone", atividade:1798362345 }],
    plano:"Profissional", saldo:182.40, cota:{ limite:25, usado:7, diaria:true }, total:12,
    equipe:[{nome:"Marina Costa",papel:"Titular"},{nome:"Pedro Lima",papel:"Gestor"},{nome:"Ana Souza",papel:"Operador"},{nome:"Rui Dias",papel:"Operador"}],
};
const browser = await chromium.launch({ executablePath:process.env.CHROMIUM_PATH });
try {
    for (const width of [1440,390]) {
        const p = await browser.newPage({ viewport:{width,height:width===390 ? 844 : 900} });
        p.setDefaultTimeout(4000);
        const erros = [];
        p.on("pageerror", e => erros.push(e.message));
        await p.route("**/*", route => {
            const path = new URL(route.request().url()).pathname;
            if (/^\/(css|js|images|build|binary_files)\//.test(path)) return route.fulfill({path:"public"+path});
            if (path.endsWith("/estudio")) return route.fulfill({contentType:"text/html",body:html});
            if (path.endsWith("/estudio/conta/saldo")) return route.fulfill({json:{
                ...perfil, mensalidade:109, minimo:1, documento:false, cartao:"Visa •••• 4821",
                extrato:[{data:"23/12/2026",valor:200,descricao:"Depósito por Pix",pix:true}],
            }});
            if (path === "/app/pagamento/asaas") {
                assert.deepEqual(route.request().postDataJSON(), {amount:100,forma:"pix"});
                return route.fulfill({json:{saldo_liberado:false, point_of_interaction:{transaction_data:{qr_code:"pix-teste"}}}});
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
        assert.equal(await p.locator(".contaSelos .odChip").count(),2);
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
        for (const tema of ["escuro","claro"]) {
            if (tema==="claro") await p.click("#theme");
            const foto = async nome => {
                // Espera a troca de tema e a entrada da folha e da gaveta terminarem.
                await p.evaluate(() => Promise.allSettled(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished)));
                await p.screenshot({path:pasta+"/"+nome+"-"+width+"-"+tema+".png"});
            };
            await foto("saldo");
            if (width === 390) {
                await p.getByRole("button",{name:"Mais Ações"}).click();
                await foto("saldo-mais");
                await p.locator("dialog.odFolha h2", {hasText:"Mais Ações"}).waitFor();
                assert.equal(await p.locator(".odFolha").getByText("Fechar").count(),0);
                await p.mouse.click(10, 10);
                await p.locator("dialog[open]").waitFor({state:"hidden"});
            }
            await p.getByRole("button",{name:"Entradas"}).click();
            assert.equal(await p.getByRole("button",{name:"Entradas"}).getAttribute("aria-pressed"),"true");
            await foto("saldo-entradas");
            await p.getByRole("button",{name:"R$ 100",exact:true}).click();
            assert.equal(await p.locator("dialog input[name=amount]").inputValue(),"100");
            await p.getByRole("button",{name:"Continuar",exact:true}).click();
            await p.getByRole("radio",{name:"Pix",exact:true}).waitFor();
            assert.equal(await p.locator("dialog[open] .gt h2").innerText(),"Depositar");
            await p.getByText("Etapa 2 de 3, Pagamento").waitFor();
            const radio = await p.getByRole("radio",{name:"Pix",exact:true}).boundingBox();
            assert.ok(radio.x - (await p.locator("dialog[open]").boundingBox()).x >= 16, "Gaveta sem respiro lateral");
            await foto("saldo-pagamento");
            await p.getByRole("button",{name:"Gerar Pagamento",exact:true}).click();
            await p.getByText("Pix Copia e Cola").waitFor();
            await foto("saldo-pronto");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({state:"hidden"});
        }
        assert.deepEqual(erros,[]);
        await p.close();
    }
} finally {
    await browser.close();
}
