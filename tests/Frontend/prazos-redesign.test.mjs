import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync, writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture = JSON.parse(readFileSync(process.env.PRAZOS_FIXTURE || '/tmp/prazos-fixture.json'));
const out = process.env.PRAZOS_CAPTURAS || '/var/www/html/oficialdata/assets-privados/prazos-redesign-20261015';
mkdirSync(out, {recursive:true});
const browser = await chromium.launch({args:['--no-sandbox']});
const report = [];
async function open(width, theme, key='page') {
    const page = await browser.newPage({viewport:{width,height:width<768?844:1000}, reducedMotion:'reduce'});
    await page.context().grantPermissions(['clipboard-read','clipboard-write'],{origin:'https://prazos.test'});
    const errors=[], calls=[]; let token=0;
    await page.addInitScript(theme => {localStorage.setItem('oficialdata-theme',theme);localStorage.removeItem('od_prazos_visao');},theme);
    page.on('pageerror', e=>errors.push(e.message));
    page.on('dialog', d=>{errors.push('Diálogo nativo: '+d.message()); d.dismiss();});
    await page.route('**/*', async route=>{
        const req=route.request(), u=new URL(req.url()), path=u.pathname;
        calls.push({method:req.method(),path,payload:req.postDataJSON?.()});
        if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
            try { return route.fulfill({body:readFileSync('/var/www/html/oficialdata/public'+path),contentType:path.endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.woff2')?'font/woff2':path.endsWith('.png')?'image/png':'image/svg+xml'}); }
            catch { return route.fulfill({status:404,body:''}); }
        }
        if(path==='/app/prazos/token') {
            token++;
            return route.fulfill({json:req.method()==='DELETE'?{revogado:true}:{url:'https://prazos.test/agenda/'+String(token).repeat(48)+'.ics',gerado_em:'15/10/2026 09:00'}});
        }
        if(path==='/app/processos/verificar-cobertura') return route.fulfill({json:{coberto:true,preco_verificacao:0.2,preco_inicial:0,consulta_inicial:false,ja_monitorado:false,monitoramento:{preco:0.2,unidade:'verificação',frequencia_minima_dias:1}}});
        if(path==='/app/processos/monitorar') return route.fulfill({status:409,json:{erro:'O preço mudou. Confira o valor atualizado antes de confirmar.'}});
        if(path==='/app/prazos') return route.fulfill({body:req.headers()['x-requested-with']?fixture.fragment:fixture[key],contentType:'text/html'});
        if(path==='/app/processos') return route.fulfill({body:'<div id="processos-volta"><a href="/app/prazos" data-link>Agenda</a></div>',contentType:'text/html'});
        return route.fulfill({json:{}});
    });
    await page.goto('https://prazos.test/app/prazos');
    await page.locator('#pz-todos').waitFor(); await page.evaluate(()=>document.fonts.ready); await page.mouse.move(width-20,120); await page.waitForTimeout(300);
    return {page,errors,calls};
}
function sent(calls,path,method='POST'){return calls.filter(c=>c.path===path&&c.method===method);}
async function capture(page,name){const painel=await page.locator('#pz-detalhes:visible, #pz-conexao-fundo:visible').count();await page.screenshot({path:out+'/'+name+'.png',fullPage:!painel});}
async function overflow(page){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'overflow horizontal');}
try {
for(const width of (process.env.PRAZOS_LARGURAS?.split(',').map(Number)||[1536,1440,1024,390,320])) for(const theme of ['light','dark']) {
    const {page,errors,calls}=await open(width,theme);
    assert.equal(await page.locator('#pz-lista').isVisible(),true);
    assert.equal(await page.locator('#pz-visao-lista').getAttribute('aria-pressed'),'true');
    assert.equal(await page.locator('#pz-pagina').evaluate(e=>getComputedStyle(e).fontFamily.includes('Inter')),true);
    await overflow(page); await capture(page,`agenda-${width}-${theme}`);
    const copiar=page.locator('.pz-copiar-linha:visible').first();await copiar.click();
    assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),await copiar.getAttribute('data-copiar'));
    assert.equal(await page.locator('#pz-detalhes').isVisible(),false,'copiar não abre detalhes');
    assert.equal(await copiar.getAttribute('title'),'Copiado');
    assert.equal(await page.locator('#pz-copia-retorno').innerText(),'Número do processo copiado.');
    if(width<768){
        assert.equal(await page.locator('#pz-abas-avancar').isVisible(),true);
        await page.locator('#pz-abas-avancar').click();
        assert.equal(await page.locator('#pz-anteriores').evaluate(e=>e===document.activeElement),true);
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('#pz-em-curso').getAttribute('open'),'');
        await page.locator('#pz-abas-voltar').click();
        assert.equal(await page.locator('#pz-todos').evaluate(e=>e===document.activeElement),true);
        await page.locator('#pz-todos').click();
    }
    await page.locator('#pz-acoes-secundarias summary').focus();await page.keyboard.press('Enter');
    assert.equal(await page.locator('#pz-imprimir').isVisible(),true);
    await page.keyboard.press('Tab');assert.equal(await page.locator('#pz-imprimir').evaluate(e=>e===document.activeElement),true);
    await page.keyboard.press('Escape');assert.equal(await page.locator('#pz-imprimir').isVisible(),false);
    const first=page.locator('[data-pz-item][data-tipo=prazo] .pz-linha-selecao:visible').first();
    await first.focus(); await page.keyboard.press('Enter');
    await page.locator('#pz-detalhes').waitFor({state:'visible'});
    assert.ok((await page.locator('#pz-detalhes').innerText()).includes('início do prazo'));
    assert.ok((await page.locator('#pz-detalhes').innerText()).includes('Publicação no DJE'));
    assert.equal(await first.getAttribute('aria-expanded'),'true');
    assert.equal(sent(calls,'/app/processos/monitorar').length,0);
    await overflow(page); await capture(page,`detalhes-${width}-${theme}`);
    const rodape=await page.locator('#pz-detalhes .pz-painel-rodape').boundingBox();
    assert.ok(rodape.y+rodape.height<=(width<768?844:1000), 'rodapé dos detalhes visível');
    const corpo=page.locator('#pz-detalhes-corpo');
    await corpo.evaluate(e=>{e.scrollTop=e.scrollHeight;});
    assert.ok(await corpo.evaluate(e=>e.scrollHeight<=e.clientHeight||e.scrollTop>0),'corpo do painel rola');
    await capture(page,`acompanhamento-${width}-${theme}`);
    await corpo.evaluate(e=>{e.scrollTop=0;});
    if(width>=768){
        await page.evaluate(()=>scrollTo(0,300));await page.waitForTimeout(60);
        const fixo=await page.locator('#pz-detalhes .pz-painel-rodape').boundingBox();
        assert.ok(fixo.y+fixo.height<=1000,'rodapé continua visível com rolagem da página');
        await page.evaluate(()=>scrollTo(0,0));await page.waitForTimeout(60);
    }
    if(width<768){
        const box=await page.locator('#pz-detalhes').boundingBox();assert.equal(box.x,0);assert.equal(box.width,width);assert.equal(box.height,844);
        await page.locator('#pz-detalhes [data-pz-fechar]').first().focus();await page.keyboard.press('Shift+Tab');assert.equal(await page.locator('#pz-monitorar').evaluate(e=>e===document.activeElement),true);
        assert.equal(await page.locator('#pz-agenda').evaluate(e=>e.inert),true);
    }
    await page.locator('#pz-monitorar').click();await page.locator('#pz-monitoramento-periodo').waitFor();
    assert.equal(sent(calls,'/app/processos/monitorar').length,0);
    assert.match(await page.locator('#pz-monitoramento-preco').innerText(), /R\$\s0,20 por verificação/);
    await page.locator('#pz-monitoramento-periodo').selectOption('2');await capture(page,`monitoramento-${width}-${theme}`);
    assert.equal(await page.locator('#pz-detalhes-titulo').innerText(),'Confirmar monitoramento');
    await page.locator('#pz-voltar-detalhes').click();
    assert.equal(await page.locator('#pz-detalhes-titulo').innerText(),'Detalhes do compromisso');
    assert.equal(await first.getAttribute('aria-expanded'),'true');
    await page.locator('#pz-monitorar').click();
    assert.equal(await page.locator('#pz-monitoramento-periodo').inputValue(),'2');
    assert.equal(sent(calls,'/app/processos/monitorar').length,0);
    assert.equal(sent(calls,'/app/processos/verificar-cobertura').length,1);
    await page.locator('#pz-monitorar').click();await page.getByText('Confira os valores novamente antes de confirmar.',{exact:false}).waitFor();
    const payload=sent(calls,'/app/processos/monitorar')[0].payload;
    assert.equal(payload.periodo,'2');assert.equal(payload.preco_confirmado,0.2);assert.equal(payload.preco_monitoramento_confirmado,0.2);assert.ok(payload.cliente_id);
    assert.equal(await page.locator('#pz-monitorar').innerText(),'Recalcular monitoramento');
    await page.locator('#pz-monitorar').click();
    await page.getByRole('button',{name:'Confirmar e ativar',exact:true}).waitFor();
    assert.equal(await page.locator('#pz-monitoramento-periodo').inputValue(),'2','recalcular preserva frequência');
    await page.keyboard.press('Escape');assert.equal(await page.locator('#pz-detalhes').isVisible(),false);assert.equal(await first.evaluate(e=>e===document.activeElement),true);
    await page.locator('#pz-anteriores').click();assert.equal(await page.locator('#pz-em-curso').getAttribute('open'),'');
    assert.equal(await page.locator('#pz-em-curso .pz-linha-selecao:visible').count(),3);
    assert.equal(await page.locator('.pz-linha-selecao:visible').count(),3);await capture(page,`anteriores-${width}-${theme}`);
    await page.locator('#pz-todos').click();await page.locator('#pz-busca').fill('Lucas');await page.waitForTimeout(230);
    assert.equal(await page.locator('.pz-linha-cliente:visible').filter({hasText:'Marina'}).count(),0);
    await page.locator('#pz-busca').fill('sem coincidência');await page.waitForTimeout(230);assert.equal(await page.locator('#pz-lista-vazia').isVisible(),true);
    await page.locator('#pz-limpar').click();await page.locator('.pz-abas [data-tipo=audiencia]').click();
    assert.equal(await page.locator('[data-pz-item][data-tipo=prazo]:visible').count(),0);
    await page.locator('#pz-todos').click();await page.locator('#pz-proximo').click();assert.ok((await page.locator('#pz-mes').innerText()).startsWith('Novembro'));
    assert.equal(await page.locator('[data-pz-item]:visible').count(),3);
    await page.locator('#pz-hoje-btn').click();await page.locator('#pz-visao-calendario').click();
    await page.locator('.pz-dia.pz-com').first().focus();await page.keyboard.press('ArrowRight');assert.equal(await page.evaluate(()=>document.activeElement.classList.contains('pz-dia')),true);
    await page.locator('.pz-dia.pz-com').first().click();await page.locator('.pz-evento-calendario').first().click();assert.equal(await page.locator('#pz-detalhes').isVisible(),true);
    await page.keyboard.press('Escape');await capture(page,`calendario-${width}-${theme}`);await page.locator('#pz-visao-lista').click();
    await page.locator('#pz-conectar').click();assert.equal(await page.locator('[data-pz-app]:visible').count(),4);await capture(page,`calendario-aplicativos-${width}-${theme}`);
    await page.locator('[data-pz-app=google]').click();assert.equal(sent(calls,'/app/prazos/token').length,0);
    await page.locator('#agenda-gerar').click();await page.locator('#agenda-feed').waitFor({state:'visible'});
    assert.ok((await page.locator('#agenda-abrir-app').getAttribute('href')).includes('calendar.google.com'));
    await page.locator('#agenda-copiar').click();await capture(page,`calendario-conexao-${width}-${theme}`);
    await page.locator('#agenda-substituir').click();assert.equal(sent(calls,'/app/prazos/token').length,1);await capture(page,`calendario-confirmacao-${width}-${theme}`);
    await page.locator('#pz-token-cancelar').click();assert.equal(sent(calls,'/app/prazos/token').length,1);
    await page.locator('#agenda-substituir').click();await page.locator('#pz-token-confirmar').click();await page.waitForTimeout(100);assert.equal(sent(calls,'/app/prazos/token').length,2);
    await page.locator('#agenda-revogar').click();assert.equal(sent(calls,'/app/prazos/token','DELETE').length,0);await page.locator('#pz-token-confirmar').click();await page.waitForTimeout(100);assert.equal(sent(calls,'/app/prazos/token','DELETE').length,1);assert.equal(await page.locator('#agenda-feed').isVisible(),false);
    await page.locator('#pz-conexao [data-pz-fechar-conexao]').first().focus();await page.keyboard.press('Shift+Tab');assert.equal(await page.locator('#pz-conexao [data-pz-fechar-conexao]').last().evaluate(e=>e===document.activeElement),true);
    await page.keyboard.press('Escape');assert.equal(await page.locator('#pz-conectar').evaluate(e=>e===document.activeElement),true);assert.equal(await page.locator('#pz-agenda').evaluate(e=>e.inert),false);
    const themeToggle=page.locator('[data-theme-toggle]:visible').first();if(await themeToggle.count()){await themeToggle.click();assert.equal(await page.evaluate(()=>document.documentElement.dataset.theme),theme==='light'?'dark':'light');await themeToggle.click();}
    await overflow(page); assert.deepEqual(errors,[]);
    report.push({width,theme,checks:'lista/dias, detalhe responsivo, foco/Tab/Escape/inert, monitoramento explícito/409/frequência, busca/tipos/vazio, período/janela, calendário/setas, conexão/rotação/revogação/cópia, tema, sem overflow ou diálogo nativo'});
    await page.close();
}
for(const width of [1440,390]) for(const theme of ['light','dark']) {
    const t=await open(width,theme,'token'); const {page,calls,errors}=t;
    await page.locator('#pz-conectar').click();
    for(const app of ['google','outlook','apple','outro']) {
        await page.locator('[data-pz-app='+app+']').click();
        assert.equal(await page.locator('#pz-app-passos li').count(),2);
        assert.equal(await page.locator('#agenda-abrir-app').isVisible(),app!=='outro');
        if(app==='apple')assert.ok((await page.locator('#agenda-abrir-app').getAttribute('href')).startsWith('webcal:'));
        await page.locator('#pz-voltar-app').click();
    }
    assert.equal(sent(calls,'/app/prazos/token').length,0);
    await page.locator('[data-pz-app=google]').click(); const antigo=await page.locator('#agenda-feed-url').inputValue();
    await page.route('**/app/prazos/token',r=>r.fulfill({status:503,json:{erro:'Conexão indisponível. Tente novamente.'}}));
    await page.locator('#agenda-substituir').click();await page.locator('#pz-token-confirmar').click();
    await page.getByText('Conexão indisponível. Tente novamente.',{exact:true}).waitFor();
    assert.equal(await page.locator('#agenda-feed-url').inputValue(),antigo);
    assert.equal(await page.locator('#pz-token-confirmar').isEnabled(),true);
    await capture(page,`falha-conexao-${width}-${theme}`);await page.keyboard.press('Escape');
    await page.route('**/verificar-cobertura',r=>r.fulfill({json:{coberto:true,preco_verificacao:0.8,preco_inicial:0,consulta_inicial:false,ja_monitorado:false,monitoramento:{preco:4.9,unidade:'mês',frequencia_minima_dias:4}}}));
    await page.locator('[data-pz-item][data-tipo=prazo] .pz-linha-selecao:visible').first().click();
    await page.locator('#pz-monitorar').click();await page.locator('.pz-configuracao').waitFor();
    assert.match(await page.locator('#pz-monitoramento-preco').innerText(),/R\$\s4,90 por mês/);
    assert.equal(await page.locator('#pz-monitoramento-periodo').isDisabled(),true);
    assert.ok((await page.locator('#pz-monitoramento-frequencia').innerText()).includes('4 dias'));
    assert.equal(sent(calls,'/app/processos/monitorar').length,0);await capture(page,`monitoramento-mensal-${width}-${theme}`);
    await page.evaluate(()=>{window.navigateTo=url=>{window.__destinoPrazos=url;};});
    let confirmado;
    await page.route('**/app/processos/monitorar',r=>{confirmado=r.request().postDataJSON();return r.fulfill({json:{ok:true,processo_id:123,abatido:0}});});
    await page.locator('#pz-monitorar').click();await page.waitForFunction(()=>window.__destinoPrazos==='/app/processos/123');
    assert.equal(confirmado.preco_monitoramento_confirmado,4.9);assert.equal(confirmado.preco_confirmado,0.8);assert.equal(confirmado.periodo,null);
    await page.keyboard.press('Escape');
    await page.route('**/verificar-cobertura',r=>r.fulfill({json:{coberto:true,preco_verificacao:0,preco_inicial:0,consulta_inicial:false,ja_monitorado:false,monitoramento:{preco:0,unidade:'verificação',frequencia_minima_dias:1}}}));
    await page.locator('[data-pz-item][data-tipo=prazo] .pz-linha-selecao:visible').first().click();
    await page.locator('#pz-monitorar').click();await page.locator('.pz-configuracao').waitFor();
    assert.match(await page.locator('#pz-monitoramento-preco').innerText(),/R\$\s0,00/);
    assert.equal(await page.locator('#pz-monitorar').innerText(),'Confirmar e ativar');
    await page.keyboard.press('Escape');
    await page.route('**/verificar-cobertura',r=>r.fulfill({status:401,json:{message:'Unauthenticated'}}));
    await page.locator('[data-pz-item][data-tipo=prazo] .pz-linha-selecao:visible').first().click();
    await page.locator('#pz-monitorar').click();await page.getByText('Sua sessão expirou.',{exact:false}).waitFor();
    assert.equal(await page.locator('.pz-configuracao').count(),0);await capture(page,`sessao-expirada-${width}-${theme}`);
    await page.keyboard.press('Escape');assert.deepEqual(errors,[]);await page.close();
    report.push({width,theme,scene:'condições e falhas',checks:'quatro aplicativos, endereço existente e falha de rotação preservam URL, mensalidade/piso do serviço, sucesso envia aceite e navega, gratuito também pede aceite, sessão expirada bloqueia'});
}
for(const theme of ['light','dark']) {
    const {page,errors,calls}=await open(390,theme,'blocked');await page.locator('#pz-conectar').click();assert.equal(await page.locator('#pz-conexao').getAttribute('data-liberado'),'0');assert.equal(await page.locator('[data-pz-app]').count(),0);assert.equal(sent(calls,'/app/prazos/token').length,0);await capture(page,`permissao-390-${theme}`);await page.close();
    const empty=await open(390,theme,'empty');assert.equal(await empty.page.locator('.pz-vazio').isVisible(),true);await capture(empty.page,`vazio-390-${theme}`);assert.deepEqual(empty.errors,[]);await empty.page.close();
}
const spa=await open(1440,'dark');
await spa.page.locator('.pz-linha-selecao:visible').first().click();await spa.page.evaluate(()=>window.navigateTo('/app/processos'));await spa.page.locator('#processos-volta').waitFor();
assert.equal(await spa.page.evaluate(()=>document.body.style.overflow),'');
await spa.page.locator('#processos-volta a').click();await spa.page.locator('#pz-todos').waitFor();await spa.page.locator('.pz-linha-selecao:visible').first().click();assert.equal(await spa.page.locator('#pz-detalhes').isVisible(),true);await spa.page.keyboard.press('Escape');assert.deepEqual(spa.errors,[]);
await spa.page.emulateMedia({media:'print'});assert.equal(await spa.page.locator('#pz-lista').isVisible(),true);assert.equal(await spa.page.locator('#pz-conectar').isVisible(),false);await spa.page.pdf({path:out+'/pauta.pdf',format:'A4',printBackground:true});await spa.page.close();
report.push({scene:'permissões/vazio/SPA/impressão',checks:'assinatura respeita plano, sem token exposto antes de geração, vazio, saída/reentrada limpa, pauta em PDF'});
writeFileSync(out+'/validacao.json',JSON.stringify(report,null,2));console.log(JSON.stringify(report,null,2));
} finally {await browser.close();}
