import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
const fx = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'TRILHA_TELA=1', '-e', 'TRILHA_ACHADOS=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], { input: readFileSync('/var/www/html/oficialdata/tests/Frontend/fixtures/relatorios-trilha.php'), maxBuffer: 16*1024*1024 }));
const out='/var/www/html/oficialdata/storage/app/evidencias-frontend/relatorios-achados-20261014';mkdirSync(out,{recursive:true});
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
try {
 for(const width of [1440,390]) for(const theme of ['light','dark']) {
  const page=await browser.newPage({viewport:{width,height:1000}});const errors=[];page.on('pageerror', e=>errors.push(e.message));
  await page.addInitScript(t=>{localStorage.setItem('oficialdata_theme',t);localStorage.setItem('oficialdata-theme',t)},theme);
  await page.route('**/*',async r=>{
   const u=new URL(r.request().url());
   if(/^\/(build|css|js|images)\//.test(u.pathname)) {try{return await r.fulfill({path:'/var/www/html/oficialdata/public'+u.pathname})}catch{return r.fulfill({status:404,body:''})}}
   if(u.pathname==='/app/relatorios')return r.fulfill({contentType:'text/html',body:fx.layout});
   if(u.pathname===`/app/relatorios/${fx.pedido.id}`)return r.fulfill({json:{success:true,pedido:fx.pedidoComTrilha}});
   if(r.request().resourceType()==='script')return r.fulfill({contentType:'application/javascript',body:''});
   return r.fulfill({json:{success:true,data:[],total:0}});
  });
  await page.goto(`https://oficialdata.com.br/app/relatorios?pedido=${fx.pedido.id}`);
  await page.evaluate(t=>{document.documentElement.dataset.theme=t;document.documentElement.classList.toggle('dark',t==='dark')},theme);
  await page.waitForSelector('.rel-achado');
  const achado=page.locator('.rel-achado'); assert.match(await achado.innerText(),/R\$ 6\.011,53/);assert.match(await achado.innerText(),/1322400449884/);
  assert.equal(await page.locator('[data-trilha-pendencias]').isVisible(),true);
  assert.ok(await achado.evaluate(e=>e.getBoundingClientRect().bottom) < await page.locator('.rel-trilha__mapa').evaluate(e=>e.getBoundingClientRect().top));
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Overflow');
  await page.locator('#rel-andamento').evaluate(e=>e.scrollIntoView({block:'start'}));
  await page.screenshot({path:`${out}/tela-${width}-${theme}.png`});
  await page.locator('[data-trilha-ver]').focus();await page.keyboard.press('Enter');
  assert.equal(await page.locator('[data-origem$=":cadin_nacional"]').evaluate(e=>e===document.activeElement),true);
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('relatorios-achados-tela: ok, quatro cenários');
} finally {await browser.close()}
