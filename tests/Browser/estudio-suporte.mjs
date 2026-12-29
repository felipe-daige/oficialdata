import { larguras, temas } from "./cenarios.mjs";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { readFileSync, mkdirSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";

const pasta = ".trabalho/prints";
mkdirSync(pasta, { recursive: true });
const studio = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "teste").replace('data-respondemos="teste"', 'data-respondemos="1"');
const [admin, todos] = execFileSync("scripts/agente/container", ["php", "-r", String.raw`require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\DB::beginTransaction();
try {
    $usuario = \App\Models\User::factory()->create(["is_admin" => true]);
    \App\Models\SuporteAtendimento::create(["user_id" => $usuario->id, "titular_id" => $usuario->id,
        "categoria" => "duvida", "assunto" => "Matrícula de Campinas", "status" => "em_andamento"]);
    \Illuminate\Support\Facades\Auth::setUser($usuario);
    $request = \Illuminate\Http\Request::create("http://estudio.test/app/admin?fila=atendimentos");
    $resposta = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
    if ($resposta->getStatusCode() !== 200) throw new \RuntimeException("Hoje HTTP ".$resposta->getStatusCode());
    echo $resposta->getContent(), "<!--todos-->";
    $lista = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle(
        \Illuminate\Http\Request::create("http://estudio.test/app/admin/atendimentos?situacao=todos"));
    if ($lista->getStatusCode() !== 200) throw new \RuntimeException("Lista HTTP ".$lista->getStatusCode());
    echo $lista->getContent();
} finally {
    \Illuminate\Support\Facades\DB::rollBack();
}`], { encoding:"utf8" }).split("<!--todos-->");
const ticket = {
    id:1047, assunto:"Matrícula de Campinas veio sem a última página", data:"23/12/2026", status:"respondemos",
    tipo:"Problema", aberto:"hoje às 10:12", conta:"Marina Costa", espera:"Esperando há 1 h",
    mensagens:[
        {equipe:false, autor:"Marina Costa", texto:"A matrícula veio sem a última página.", hora:"hoje às 10:12"},
        {equipe:true, autor:"Felipe", texto:"Pode enviar o arquivo que recebeu?", hora:"hoje às 10:30"},
    ],
};
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([1440, 390])) {
        const p = await browser.newPage({ viewport:{width,height:width === 390 ? 844 : 900} });
        p.setDefaultTimeout(10000);
        p.setDefaultNavigationTimeout(30000);
        const erros = [];
        let enviado;
        p.on("pageerror", e => erros.push(e.message));
        let estado;
        const item = () => ({...ticket, status:estado, espera:estado === "em_andamento" ? ticket.espera : null,
            resolvido_por:estado === "resolvido" ? "Felipe" : null, resolvido_em:estado === "resolvido" ? "hoje às 11:20" : null});
        await p.route("**/*", route => {
            const url = new URL(route.request().url());
            const path = url.pathname;
            if (/^\/(css|js|images|build|binary_files)\//.test(path)) return route.fulfill({path:"public"+path});
            if (path.endsWith("/estudio")) return route.fulfill({contentType:"text/html",body:studio});
            if (path === "/app/admin") return route.fulfill({contentType:"text/html",body:admin});
            if (path === "/app/admin/atendimentos" && route.request().resourceType() === "document")
                return route.fulfill({contentType:"text/html",body:todos});
            if (/\/atendimentos$/.test(path)) {
                if (route.request().method() === "POST") {
                    enviado = route.request().postData();
                    estado = "em_andamento";
                    return route.fulfill({status:201,json:{...item(),mensagens:[]}});
                }
                const visivel = url.searchParams.has("esperando") ? estado === "em_andamento"
                    : (url.searchParams.get("resolvidos") === "1") === (estado === "resolvido");
                return route.fulfill({json:{
                    itens:visivel ? [item()] : [], total:Number(visivel),
                    pagina:1,ultima:1,respondemos:Number(estado === "respondemos"),
                    email:"suporte@oficialdata.com.br", whatsapp:"https://wa.me/551151042175", telefone:"(11) 5104-2175",
                }});
            }
            if (path.endsWith("/resolver")) estado = "resolvido";
            if (path.endsWith("/respostas")) estado = path.includes("/admin/") ? "respondemos" : "em_andamento";
            if (/\/atendimentos\/\d+/.test(path)) return route.fulfill({json:{
                ...item(),consulta:1702,
                // O cliente não recebe o nome de quem escreveu; só a equipe.
                mensagens:path.includes("/admin/") ? ticket.mensagens : ticket.mensagens.map(({autor, ...m}) => m),
                conta:path.includes("/admin/") ? "Marina Costa" : null, plano:"Escritório",
                ficha:path.includes("/admin/") ? "/app/admin/clientes/7" : null,
                consulta_url:path.includes("/admin/") ? "/app/admin/consultas?lote=1702" : null,
            }});
            return route.fulfill({status:404,json:{}});
        });
        const foto = async (nome, tema) => {
            await p.evaluate(() => document.fonts.ready);
            // Espera a entrada da gaveta terminar antes do print.
            await p.evaluate(() => Promise.all(document.getAnimations()
                .filter(a => a.effect?.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
            assert.equal(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await p.screenshot({path:pasta+"/"+nome+"-"+width+"-"+tema+".png",animations:"disabled"});
        };
        for (const tema of temas(["claro", "escuro"])) {
            estado = "respondemos";
            await p.goto("http://estudio.test/app/investigacao/estudio#conta/suporte");
            await p.evaluate(escuro => { if (document.body.classList.contains("dark") !== escuro) document.querySelector("#theme").click(); }, tema === "escuro");
            await p.getByText(ticket.assunto, {exact:true}).waitFor();
            assert.equal(await p.locator("#studioSuporte").isVisible(), false);
            await foto("suporte", tema);
            const fechar = async () => {
                await p.keyboard.press("Escape");
                await p.locator("dialog[open]").waitFor({state:"hidden"});
            };
            const gaveta = p.locator("dialog[open]");
            await p.getByRole("button",{name:"Abrir Atendimento",exact:true}).click();
            await gaveta.getByLabel("Em Uma Frase").waitFor();
            assert.equal(await gaveta.locator("select").count(), 0);
            assert.equal(await gaveta.locator("input[type=file]").isVisible(), false);
            await gaveta.getByRole("button",{name:"Problema",exact:true}).click();
            await gaveta.locator("input[type=file]").setInputFiles({name:"print.png",mimeType:"image/png",buffer:Buffer.from("x")});
            await gaveta.getByText("print.png").waitFor();
            await gaveta.getByRole("button",{name:"Tirar Arquivo"}).click();
            assert.equal(await gaveta.getByText("print.png").isVisible(), false);
            await gaveta.getByLabel("Em Uma Frase").fill("Certidão estadual de SP não chegou");
            await gaveta.getByLabel("O Que Aconteceu").fill("Ainda aparece Consultando.");
            await foto("suporte-abrir", tema);
            await gaveta.getByRole("button",{name:"Enviar",exact:true}).click();
            await gaveta.getByRole("button",{name:"Responder",exact:true}).waitFor();
            assert.match(enviado, /problema_tecnico/);
            await fechar();
            estado = "respondemos";
            await p.getByRole("button",{name:/Ver Atendimento/}).click();
            await gaveta.getByRole("button",{name:"Responder",exact:true}).waitFor();
            await foto("suporte-conversa", tema);
            await gaveta.getByRole("button",{name:"Marcar Resolvido"}).click();
            await gaveta.getByText("Resolvido",{exact:true}).waitFor();
            await fechar();
            await p.getByRole("button",{name:"Resolvidos",exact:true}).click();
            await p.locator("#suporteLista").getByText("Resolvido",{exact:true}).waitFor();
            await foto("suporte-resolvidos", tema);

            estado = "em_andamento";
            await p.goto("http://estudio.test/app/admin");
            await p.evaluate(escuro => {
                if (document.body.classList.contains("dark") !== escuro) document.querySelector("[data-tema]").click();
            }, tema === "escuro");
            await foto("admin-hoje", tema);
            await p.getByRole("link",{name:"Responder",exact:true}).click();
            await gaveta.getByRole("heading",{name:"1 Atendimento Esperando Resposta"}).waitFor();
            await gaveta.getByText("Esperando há 1 h").waitFor();
            await foto("admin-lista", tema);
            await gaveta.getByRole("button",{name:/Ver Atendimento/}).click();
            await gaveta.getByRole("link",{name:"Abrir Ficha da Conta"}).waitFor();
            assert.equal(await gaveta.getByRole("link",{name:"Ver a Consulta nº 1.702"}).count(), 1);
            assert.equal(await p.locator(".mp-rolar:visible").count(), 0);
            await foto("admin-atendimento", tema);
            await gaveta.getByRole("button",{name:"Voltar"}).click();
            await gaveta.getByRole("button",{name:/Ver Atendimento/}).click();
            await gaveta.getByLabel("Sua Resposta").fill("Confira o documento anexado.");
            await gaveta.getByRole("button",{name:"Responder",exact:true}).click();
            await gaveta.getByText("Respondemos, Falta o Cliente",{exact:true}).waitFor();
            await gaveta.getByText("Resposta Enviada").waitFor();
            await foto("admin-respondido", tema);
            estado = "resolvido";
            await gaveta.getByRole("button",{name:"Voltar"}).click();
            await gaveta.getByRole("heading",{name:"Ninguém Esperando Resposta"}).waitFor();
            estado = "em_andamento";
            await p.goto("http://estudio.test/app/admin?fila=atendimentos");
            await gaveta.getByRole("button",{name:/Ver Atendimento/}).click();
            await gaveta.getByRole("button",{name:"Marcar como Resolvido"}).click();
            await gaveta.getByText("Resolvido por Felipe, hoje às 11:20").waitFor();
            await foto("admin-resolvido", tema);
            estado = "em_andamento";
            await p.goto("http://estudio.test/app/admin");
            await p.locator("a[data-admin-atendimentos]").click();
            await p.getByRole("button",{name:/^Abrir Atendimento \d/}).first().waitFor();
            await foto("admin-todos", tema);
            await p.getByRole("button",{name:/^Abrir Atendimento \d/}).first().click();
            await gaveta.getByRole("link",{name:"Abrir Ficha da Conta"}).waitFor();
            await foto("admin-todos-gaveta", tema);
        }
        // O Suporte antigo e o portal da API não carregam as peças do Estúdio.
        const antigo = await browser.newPage({ viewport:{width,height:900} });
        antigo.on("pageerror", e => erros.push(e.message));
        let falhar = false;
        await antigo.route("**/*", route => {
            const { pathname } = new URL(route.request().url());
            if (pathname === "/suporte") return route.fulfill({contentType:"text/html; charset=utf-8",
                body:'<meta name="csrf-token" content="teste"><main data-sup-legado data-base="/suporte/atendimentos"></main><script defer src="/js/suporte-atendimentos.js"></script>'});
            if (pathname === "/suporte/atendimentos") return falhar
                ? route.fulfill({status:500,json:{message:"Lista fora do ar"}})
                : route.fulfill({json:{itens:[],total:0,pagina:1,ultima:1,respondemos:0}});
            return pathname.startsWith("/js/") ? route.fulfill({path:"public"+pathname}) : route.abort();
        });
        await antigo.goto("http://estudio.test/suporte");
        await antigo.getByText("Nenhum atendimento nesta vista.").waitFor();
        falhar = true;
        await antigo.reload();
        await antigo.getByText("Lista fora do ar").waitFor();
        await antigo.close();
        assert.deepEqual(erros, []);
        await p.close();
    }
} finally {
    await browser.close();
}
