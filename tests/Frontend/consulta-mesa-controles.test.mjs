import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
// Banco isolado e transação revertida; a fixture recusa execução em produção.
const fixture=JSON.parse(execFileSync('docker',['exec','-i','-e','APP_ENV=testing','-e','DB_DATABASE=oficialdata_test','-e','CACHE_STORE=array','-e','QUEUE_CONNECTION=sync','-e','SESSION_DRIVER=array','oficialdata-app-test-1','php'],{input:readFileSync(new URL('./fixtures/consulta-mesa.php',import.meta.url)),maxBuffer:16*1024*1024}));
const root='/var/www/html/oficialdata/public';
const out='/tmp/consulta-mesa-controles';mkdirSync(out,{recursive:true});
const browser=await chromium.launch({args:['--no-sandbox']});
async function open(width,theme,key='editorial',query='') {
 const page=await browser.newPage({viewport:{width,height:1000},reducedMotion:'reduce'});const errors=[];const calls=[];page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(theme=>localStorage.setItem('oficialdata-theme',theme),theme);
 await page.route('**/*',route=>{const url=new URL(route.request().url());const path=url.pathname;calls.push([route.request().method(),path,url.search]);
 if(url.searchParams.has('miniatura'))return route.fulfill(path.includes('/99003/')?{status:404,body:''}:{body:Buffer.from(fixture.miniatura,'base64'),contentType:'image/jpeg'});
 if(/^\/(build|js|css|images|binary_files)\//.test(path)){try {return route.fulfill({body:readFileSync(root+path),contentType:path.endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.woff2')?'font/woff2':path.endsWith('.png')?'image/png':path.endsWith('.webp')?'image/webp':path.endsWith('.jpg')?'image/jpeg':'image/svg+xml'});}catch{return route.fulfill({status:404,body:''});}}
 if(path==='/app/consulta/lote/1')return route.fulfill({body:fixture[key],contentType:'text/html'});
 return route.fulfill({body:'{}',contentType:'application/json'});
 });
 await page.goto('https://mesa.test/app/consulta/lote/1'+query);await page.locator(key.startsWith('relatorios_')?'[data-export-menu]':key==='historico_estados'?'.hc-resultado':'.consulta-mesa').first().waitFor({state:key.startsWith('relatorios_')?'attached':'visible'});await page.evaluate(()=>scrollTo(0,0));await page.evaluate(()=>document.fonts.ready);await page.mouse.move(width-50,150);await page.waitForTimeout(250);
 return {page,errors,calls};
}
try {
for (const key of ['estados','multiplos','editorial']) for (const width of [1440,390]) for (const theme of ['light','dark']) {
 const {page,errors}=await open(width,theme,key);
 const mesas=page.locator('.consulta-mesa');
 for(let i=0;i<await mesas.count();i++) {
 const mesa=mesas.nth(i);
 const search=mesa.locator('.consulta-mesa__search input');
 await mesa.getByRole('tab',{name:'Panorama',exact:true}).click();
 const total=await mesa.locator('[data-fonte-chave]').count();
 assert.equal(await mesa.locator('[data-fonte-chave]:visible').count(),total,`${key}/${width}/${theme}/mesa ${i}: Panorama deve mostrar todas as fontes`);
 await search.fill('zzzzfonteinexistente');
 assert.equal(await mesa.locator('[data-fonte-chave]:visible').count(),0,'Busca deve filtrar a mesa');
 await search.fill('');
 assert.ok(await mesa.locator('[data-fonte-chave]:visible').count()>0);
 await mesa.getByRole('tab',{name:'Mesa de análise',exact:true}).click();
 assert.equal(await mesa.locator('[data-fonte-chave]:visible').count(),1);
 }
 // O checkbox de senha não pode alterar o filtro nem receber o listener da busca.
 await page.getByRole('button',{name:'Gerar relatório',exact:true}).click();
 await page.locator('#modal-export-lote input[type=checkbox]').check();
 await page.locator('#modal-export-lote input[type=checkbox]').dispatchEvent('input');
 await page.locator('#modal-export-lote').evaluate(e=>e.classList.add('hidden'));
 const first=page.locator('.consulta-mesa').first();
 await first.getByRole('tab',{name:'Panorama',exact:true}).click();
 assert.equal(await first.locator('[data-fonte-chave]:visible').count(),await first.locator('[data-fonte-chave]').count());
 // Snapshot SPA preserva os controles sem duplicar ações ou toolbars.
 await first.evaluate(e=>{const f=e.closest('.consulta-ficha');f.replaceWith(f.cloneNode(true));});
 await page.waitForTimeout(100);
 assert.equal(await page.locator('.consulta-mesa__toolbar').count(),1);
 assert.equal(await page.getByRole('button',{name:'Gerar relatório',exact:true}).count(),1);
 await page.locator('.consulta-mesa').first().getByRole('tab',{name:'Mesa de análise',exact:true}).click();
 assert.equal(await page.locator('.consulta-mesa').first().locator('[data-fonte-chave]:visible').count(),1);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 const themeBefore=await page.locator('html').getAttribute('data-theme');
 await page.locator('[data-theme-toggle]:visible').first().click();
 assert.notEqual(await page.locator('html').getAttribute('data-theme'),themeBefore);
 await page.locator('[data-theme-toggle]:visible').first().click();
 await page.evaluate(()=>scrollTo(0,0));
 await page.screenshot({path:`${out}/${key}-${width}-${theme}.png`,fullPage:true});
 assert.deepEqual(errors,[]);console.log(`OK ${key} ${width} ${theme}`);await page.close();
}
} finally {await browser.close();}
