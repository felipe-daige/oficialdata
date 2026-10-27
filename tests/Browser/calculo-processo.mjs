import {chromium} from './Admin/playwright.mjs';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync('/tmp/calculo-processo-preview.json','utf8'));
const manifest=JSON.parse(readFileSync('public/build/manifest.json','utf8'));
const out='/tmp/calculo-processo-visual';mkdirSync(out,{recursive:true});
const browser=await chromium.launch({args:['--no-sandbox']});
const report=[];
try{
for(const width of [390,1440])for(const theme of ['light','dark'])for(const fluxo of ['atualizacao','sentenca','custo','memoria']){
 const page=await browser.newPage({viewport:{width,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async route=>{const path=new URL(route.request().url()).pathname;
 if(/^\/(build|css|js|images)\//.test(path)){try{return await route.fulfill({body:readFileSync('public'+path),contentType:path.split('?')[0].endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.woff2')?'font/woff2':'image/svg+xml'});}catch{return route.fulfill({status:404,body:''});}}
 return route.fulfill({body:`<!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${manifest['resources/css/app.css'].file}"></head><body>${fixture[fluxo]}</body></html>`,contentType:'text/html'});
 });
 await page.goto('https://calculo.test/app/'+(fluxo==='custo'?'custo-processo':'atualizacao-judicial')+'/novo?fluxo='+fluxo);
 await page.waitForTimeout(250);
 const root=page.locator(fluxo==='custo'?'#custo-processo':fluxo==='memoria'?'#calculo-memoria-registrada':'#calc-assistente');await root.waitFor();
 if(fluxo==='atualizacao'){assert.equal(await root.locator('[data-r=valor_cents]').inputValue(),'1.000,00');assert.equal(await root.locator('[data-r=data_base]').inputValue(),'2024-01-15');}
 const link=root.locator('[data-calculo-retorno]').first();assert.match(await link.textContent(),/Voltar ao processo/);
 assert.ok(await link.isVisible());
 const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth);assert.equal(overflow,false);
 assert.deepEqual(errors,[]);
 await link.focus();await page.screenshot({path:`${out}/${fluxo}-${width}-${theme}.png`,fullPage:true});
 await page.evaluate(()=>document.documentElement.dataset.theme=document.documentElement.dataset.theme==='dark'?'light':'dark');
 assert.ok(await link.isVisible());report.push({fluxo,width,theme,overflow,errors});await page.close();
}
writeFileSync(out+'/report.json',JSON.stringify(report,null,2));console.log(JSON.stringify({passed:report.length,out}));
}finally{await browser.close();}
