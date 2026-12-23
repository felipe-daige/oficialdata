import { evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {login} from './auth.mjs';
import {readFile,writeFile} from 'node:fs/promises';
import assert from 'node:assert/strict';
const out=evidenciasAdmin(),base=process.env.ADMIN_E2E_URL;
assert.match(base||'',/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/);
const fixture=JSON.parse(await readFile(out+'/fixture-manifest.json')),credentials=JSON.parse(await readFile(out+'/credentials.json'));
const browser=await chromium.launch({args:['--no-sandbox']}),results=[];
for(const theme of ['light','dark'])for(const width of [1440,390]){
 const context=await browser.newContext({viewport:{width,height:900},colorScheme:theme,isMobile:width===390,hasTouch:width===390});
 await context.route('**/*',r=>r.request().url().startsWith(base)||/^(data:|blob:)/.test(r.request().url())?r.continue():r.abort());
 const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));await login(page,credentials,base);
 for(const [name,path]of [['conta',`/app/admin/usuarios?conta=${fixture.conta}`],['operacao',`/app/admin/operacao?fila=consulta&item=consulta:${fixture.cases[`${width}-${theme}`].retestar}`]]){
  const response=await page.goto(base+path);assert.equal(response.status(),200);await page.locator('.ac-context h2').waitFor();await page.evaluate(()=>document.fonts.ready);await page.evaluate(()=>scrollTo(0,0));await page.waitForFunction(()=>scrollY===0);
  assert.equal(await page.locator('.ac-list').isVisible(),width===1440);assert.deepEqual(errors,[]);
  const capture=`contexto-final-${name}-${width}-${theme}.png`;await page.screenshot({path:out+'/'+capture,fullPage:true,animations:'disabled'});results.push({name,width,theme,passed:true,capture});
 }
 await context.close();
}
await browser.close();await writeFile(out+'/contexts-final.json',JSON.stringify(results,null,2));console.log(JSON.stringify({total:results.length,passed:results.length}));
