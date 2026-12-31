import { evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
const credentials=JSON.parse(await readFile(process.env.ADMIN_E2E_CREDENTIALS||evidenciasAdmin() + '/credentials.json','utf8'));
import { chromium } from './playwright.mjs';
import { mkdir, writeFile, readFile } from 'node:fs/promises';
import {login} from './auth.mjs';
const baseURL = process.env.ADMIN_E2E_URL;
if (!baseURL || !/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(baseURL)) throw Error('URL exclusiva de teste obrigatória');
const out=evidenciasAdmin(process.env.ADMIN_E2E_OUTPUT);
await mkdir(out,{recursive:true});
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
const entries=[['central','/app/admin'],['contas','/app/admin/usuarios'],['operacao','/app/admin/operacao'],['comercial','/app/admin/qualificacoes'],['fontes','/app/admin/fontes'],['comunicacao','/app/whatsapp'],['sistema','/app/admin/sistema']];
const sizes=process.env.ADMIN_E2E_QUICK?[[1440,900],[390,844]]:[[320,740],[390,844],[768,1024],[1024,768],[1440,900],[1920,1080]];
const results=[];
for(const theme of ['light','dark']) for(const [width,height] of sizes){
  if(process.env.ADMIN_E2E_CASE&&process.env.ADMIN_E2E_CASE!==`${width}-${theme}`)continue;
  const context=await browser.newContext({viewport:{width,height},colorScheme:theme,isMobile:width<600,hasTouch:width<600});
  const page=await context.newPage();
  const errors=[],failed=[],responses=[],blocked=[];
  page.on('pageerror',e=>errors.push(e.message));
  page.on('requestfailed',r=>{if(new URL(r.url()).origin===baseURL && !r.url().includes('/stream')) failed.push({url:r.url(),error:r.failure()?.errorText});});
  page.on('response',r=>{if(r.status()>=400 && new URL(r.url()).origin===baseURL) responses.push({url:r.url(),status:r.status()});});
  await context.route('**/*',r=>{if(new URL(r.request().url()).origin===baseURL || /^(data:|blob:)/.test(r.request().url())) return r.continue();blocked.push(r.request().url());return r.abort();});
  await login(page,credentials,baseURL);
  let paths=entries;
  if(process.env.ADMIN_E2E_INTERNAL){
    const inventory=JSON.parse(await readFile(out+'/inventory.json','utf8'));
    paths=inventory.filter(r=>r.method.includes('GET') && r.kind!=='download' && !r.path.includes('{') && !/\/(lista|stream|busca|contexto|contatos|tempos\/dados)$/.test(r.path)).map((r,i)=>['interna-'+i,r.path]);
    const fixture=JSON.parse(await readFile(out+'/fixture-manifest.json','utf8'));
    paths.push(['interna-ficha',`/app/admin/usuarios/${fixture.titular}`],['interna-editar-pessoa',`/app/admin/usuarios/${fixture.titular}/editar`],['interna-editar-plano',`/app/admin/planos/${fixture.plano}/editar`],['interna-editar-acordo',`/app/admin/acordos/${fixture.acordo}/editar`],['interna-editar-kit',`/app/admin/kits/${fixture.kit}/editar`],['interna-ficha-marketing',`/app/marketing/ficha/${fixture.titular}`]);
  }
  for(const [name,path] of paths){
    if(process.env.ADMIN_E2E_PAGE&&process.env.ADMIN_E2E_PAGE!==name)continue;
    errors.length=failed.length=responses.length=blocked.length=0;
    const record={name,path,theme,width,height};
    try{
      const response=await page.goto(baseURL+path,{waitUntil:'domcontentloaded',timeout:30000});
      record.status=response.status();
      record.url=page.url();
      const expected=path==='/app/admin/integracoes'?'/app/admin/fontes':new URL(baseURL+path).pathname;
      if (new URL(page.url()).pathname !== expected) throw Error('Redirecionamento inesperado: '+new URL(page.url()).pathname);
      if(response.status()!==200) throw Error('HTTP '+response.status());
      await page.locator('#app h1').first().waitFor({timeout:10000});
      await page.evaluate(()=>document.fonts.ready);
      await page.locator('.motion-progresso').evaluateAll(elements=>elements.forEach(e=>e.style.display='none'));
      record.metrics=await page.evaluate(()=>({body:document.body.scrollWidth,viewport:innerWidth,theme:document.documentElement.dataset.theme,font:getComputedStyle(document.querySelector('#app h1')).fontFamily,hover:matchMedia('(hover:hover)').matches,pointer:matchMedia('(pointer:fine)').matches,small:[...document.querySelectorAll('#app p,#app a,#app button,#app label,#app td,#app input')].filter(el=>el.checkVisibility() && parseFloat(getComputedStyle(el).fontSize)<14).map(el=>({tag:el.tagName,text:el.innerText?.slice(0,70),size:getComputedStyle(el).fontSize})).slice(0,30)}));
      record.capture=`${name}-${width}-${theme}.png`;
      await page.screenshot({path:out+'/'+record.capture,fullPage:true,animations:'disabled'});
      if(record.metrics.body>width+1) record.problem='overflow';
      if(record.metrics.small.length) record.problem=(record.problem||'')+' font-size';
    }catch(error){record.error=error.message;await page.screenshot({path:out+`/failure-${name}-${width}-${theme}.png`,fullPage:true,animations:'disabled'}).catch(()=>{});}
    Object.assign(record,{errors:[...errors],failed:[...failed],responses:[...responses],blockedExternal:[...new Set(blocked)]});
    results.push(record);await writeFile(out+`/${process.env.ADMIN_E2E_INTERNAL?'internal':'matrix'}.json`,JSON.stringify(results,null,2));
    console.log(JSON.stringify({name,width,theme,status:record.status,problem:record.problem,error:record.error,js:record.errors.length,http:record.responses.length}));
  }
  await context.close();
}
await browser.close();
const bad=results.filter(r=>r.error||r.problem||r.errors.length||r.responses.length);
console.log(JSON.stringify({total:results.length,failed:bad.length}));
if(bad.length)process.exitCode=1;
