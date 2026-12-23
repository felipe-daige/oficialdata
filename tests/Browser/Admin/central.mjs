import { evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {readFile,writeFile} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {login} from './auth.mjs';
const base=process.env.ADMIN_E2E_URL,out=evidenciasAdmin();
if(!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base||''))throw Error('Ambiente isolado obrigatório');
const credentials=JSON.parse(await readFile(out+'/credentials.json','utf8'));
const browser=await chromium.launch({headless:true,args:['--no-sandbox']}),results=[];
for(const theme of ['light','dark'])for(const width of [1440,390]){
 const ctx=await browser.newContext({viewport:{width,height:900},colorScheme:theme,isMobile:width<600,hasTouch:width<600});await ctx.route('**/*',r=>r.request().url().startsWith(base)||/^(data:|blob:)/.test(r.request().url())?r.continue():r.abort());
 const page=await ctx.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));const result={theme,width,passed:false};
 try{
  await login(page,credentials,base);
  const summary=page.locator('section[aria-labelledby="resumo-negocio-titulo"]');assert.equal(await summary.locator('.ac-kpi').count(),4);
  await summary.getByRole('link',{name:/Usuários/}).focus();await page.keyboard.press('Enter');await page.getByRole('heading',{name:'Contas e pessoas',exact:true}).waitFor();assert.equal(new URL(page.url()).searchParams.get('aba'),'pessoas');
  await page.goto(base+'/app/admin');await summary.getByRole('link',{name:/Saldo dos usuários/}).click();await page.getByRole('heading',{name:'Contas e pessoas',exact:true}).waitFor();assert.equal(new URL(page.url()).pathname,'/app/admin/usuarios');
  for(const [label,id] of [['Receita aprovada','modal-auditoria-receita'],['MRR de clientes','modal-auditoria-mrr']]){
   await page.goto(base+'/app/admin');await summary.getByRole('button',{name:new RegExp(label)}).focus();await page.keyboard.press('Enter');await page.locator('#'+id).waitFor({state:'visible'});await page.keyboard.press('Escape');await page.locator('#'+id).waitFor({state:'hidden'});
  }
  await page.goto(base+'/app/admin');assert.equal(await page.locator('.ac-shortcut').count(),6);await page.locator('.ac-shortcuts button').click();await page.getByRole('textbox',{name:'Buscar destino'}).waitFor();await page.keyboard.press('Escape');
  await page.locator('.ac-shortcut[href="/app/marketing"]').click();await page.locator('#mkt-fila').waitFor();assert.equal(new URL(page.url()).pathname,'/app/marketing');
  await page.goto(base+'/app/admin');await page.evaluate(()=>document.fonts.ready);await page.mouse.move(width-8,400);result.capture=`central-kpis-${width}-${theme}.png`;await page.screenshot({path:out+'/'+result.capture,fullPage:true,animations:'disabled'});assert.deepEqual(errors,[]);result.passed=true;
 }catch(e){result.error=e.message;await page.screenshot({path:out+`/failure-central-kpis-${width}-${theme}.png`,fullPage:true}).catch(()=>{});}
 results.push(result);console.log(JSON.stringify(result));await ctx.close();
}
await writeFile(out+'/central-kpis.json',JSON.stringify(results,null,2));await browser.close();if(results.some(r=>!r.passed))process.exitCode=1;
