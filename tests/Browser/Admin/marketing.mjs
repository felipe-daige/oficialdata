import { evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {login} from './auth.mjs';
const out=evidenciasAdmin(process.env.ADMIN_E2E_OUTPUT);
const base=process.env.ADMIN_E2E_URL;
if(!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base||''))throw Error('Ambiente isolado obrigatório');
const credentials=JSON.parse(await readFile(out+'/credentials.json','utf8'));
const fixture=JSON.parse(await readFile(out+'/fixture-manifest.json','utf8'));
await mkdir(out,{recursive:true});
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
const results=[];
for(const theme of ['light','dark'])for(const width of [320,390,768,1024,1440,1920]){
 const ctx=await browser.newContext({viewport:{width,height:width<600?844:1000},colorScheme:theme,isMobile:width<600,hasTouch:width<600});
 await ctx.route('**/*',r=>new URL(r.request().url()).origin===base||/^(data:|blob:)/.test(r.request().url())?r.continue():r.abort());
 const page=await ctx.newPage(), errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 const result={width,theme,passed:false,captures:[]};
 try{
  await login(page,credentials,base,'marketing');
  for(const [name,path] of [['marketing','/app/marketing'],['marketing-pessoa','/app/marketing?lead='+fixture.titular]]){
   const response=await page.goto(base+path);assert.equal(response.status(),200);await page.locator('#mkt-page').waitFor();await page.evaluate(()=>document.fonts.ready);await page.mouse.move(width-8,350);
   const metrics=await page.evaluate(()=>({overflow:document.body.scrollWidth>innerWidth+1,theme:document.documentElement.dataset.theme,small:[...document.querySelectorAll('#mkt-page p,#mkt-page a,#mkt-page button,#mkt-page label')].filter(e=>e.checkVisibility()&&parseFloat(getComputedStyle(e).fontSize)<14).map(e=>e.textContent.trim().slice(0,60))}));
   assert.equal(metrics.overflow,false,'Rolagem horizontal');assert.equal(metrics.theme,theme);assert.deepEqual(metrics.small,[],'Texto abaixo de 14 px');
   const capture=`${name}-${width}-${theme}.png`;await page.screenshot({path:out+'/'+capture,fullPage:true,animations:'disabled'});result.captures.push(capture);
  }
  if([390,1440].includes(width)){
   await page.goto(base+'/app/marketing?q=Sintético&dias=0');await page.locator('#mkt-fila [data-mkt-lead]').first().waitFor();
   const links=page.locator('#mkt-fila [data-mkt-lead]');assert.ok(await links.count()>1);
   const target=await links.nth(1).getAttribute('data-mkt-lead');
   await links.first().click();
   if(width<1024)await page.locator('[data-mkt-voltar]').click();
   await links.nth(1).click();await page.locator(`#mkt-painel form[action$="/ficha/${target}/contatos"]`).waitFor({state:'attached'});assert.equal(new URL(page.url()).searchParams.get('lead'),target);
   if(width>=1024){
    await links.first().click({noWaitAfter:true});await links.nth(1).click({noWaitAfter:true});await page.locator(`#mkt-painel form[action$="/ficha/${target}/contatos"]`).waitFor({state:'attached'});
   }
   await page.locator('#mkt-painel details').filter({has:page.locator('summary', {hasText:'Atualizar a situação'})}).locator('summary').click();
   const form=page.locator(`#mkt-painel form[action$="/ficha/${target}/contatos"]`);
   const note=`Contato sintético ${width}-${theme} ${Date.now()}`;
   await form.locator('[name=canal]').selectOption('email');await form.locator('[name=resultado]').selectOption('respondeu');await form.locator('[name=retorno_dias]').selectOption('1');await form.locator('[name=anotacao]').fill(note);
   await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.url().endsWith(`/ficha/${target}/contatos`)),form.getByRole('button',{name:'Registrar contato'}).click()]);
   await page.waitForLoadState('domcontentloaded');assert.equal(new URL(page.url()).searchParams.get('q'),'Sintético');
   await page.locator('#mkt-painel').getByText('Histórico de contatos',{exact:false}).click();await page.locator('#mkt-painel').getByText(note,{exact:true}).waitFor();
   await page.reload();await page.locator('#mkt-painel').getByText('Histórico de contatos',{exact:false}).click();await page.locator('#mkt-painel').getByText(note,{exact:true}).waitFor();
   const csv=await ctx.request.get(base+'/app/marketing/exportar.csv?q=Sintético&dias=0');assert.equal(csv.status(),200);assert.match(csv.headers()['content-type'],/csv/);assert.ok(!(await csv.text()).includes('420,00'));
   result.contact={target,note,persisted:true};
  }
  assert.deepEqual(errors,[]);result.passed=true;
 }catch(e){result.error=e.message;await page.screenshot({path:out+`/failure-marketing-${width}-${theme}.png`,fullPage:true}).catch(()=>{});}
 results.push(result);await writeFile(out+'/marketing.json',JSON.stringify(results,null,2));console.log(JSON.stringify(result));await ctx.close();
}
await browser.close();if(results.some(r=>!r.passed))process.exitCode=1;
