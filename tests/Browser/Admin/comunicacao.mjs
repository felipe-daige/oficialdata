import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {login} from './auth.mjs';
import {readFile,writeFile,mkdir} from 'node:fs/promises';
import assert from 'node:assert/strict';
const base=process.env.ADMIN_E2E_URL;
if(!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base||''))throw Error('Ambiente isolado obrigatório');
const source=evidenciasAdmin();
const credentials=JSON.parse(await readFile(source+'/credentials.json','utf8'));
const fixture=JSON.parse(await readFile(source+'/fixture-manifest.json','utf8'));
const out=evidencias('comunicacao-20261019', process.env.COMUNICACAO_OUTPUT);await mkdir(out,{recursive:true});
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});const results=[];
function contrast() {
    const canvas = document.createElement('canvas'), context = canvas.getContext('2d', {willReadFrequently: true});
    canvas.width = canvas.height = 1;
    const rgb = color => {
        context.clearRect(0, 0, 1, 1); context.fillStyle = color; context.fillRect(0, 0, 1, 1);
        return [...context.getImageData(0, 0, 1, 1).data].map((value, index) => index === 3 ? value / 255 : value);
    };
    const blend = (a, b) => [0, 1, 2].map(i => a[i] * a[3] + b[i] * (1 - a[3])).concat(1);
    const luminance = value => value.slice(0, 3).map(x => {
        x /= 255; return x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4;
    }).reduce((sum, x, i) => sum + x * [.2126, .7152, .0722][i], 0);
    const walker = document.createTreeWalker(document.querySelector('.comunicacao-page'), NodeFilter.SHOW_TEXT);
    const bad = []; let checked = 0, node;
    while (node = walker.nextNode()) {
        const el = node.parentElement, text = node.textContent.trim();
        if (!text || !el.checkVisibility({checkOpacity: true, checkVisibilityCSS: true}) || el.closest('script,style,[disabled],[aria-hidden=true]')) continue;
        const style = getComputedStyle(el); if (parseFloat(style.opacity) < 1) continue;
        let bg = [255, 255, 255, 1], chain = [];
        for (let p = el; p; p = p.parentElement) chain.push(p);
        for (const p of chain.reverse()) bg = blend(rgb(getComputedStyle(p).backgroundColor), bg);
        const fg = blend(rgb(style.color), bg), ratio = (Math.max(luminance(fg), luminance(bg)) + .05) / (Math.min(luminance(fg), luminance(bg)) + .05);
        const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && parseInt(style.fontWeight) >= 700);
        checked++; if (ratio + .03 < (large ? 3 : 4.5)) bad.push({text: text.slice(0, 80), ratio});
    }
    return {checked, bad};
}


try {
 for(const theme of (process.env.COMUNICACAO_QUICK?['light']:['light','dark']))for(const width of (process.env.COMUNICACAO_WIDTH?[Number(process.env.COMUNICACAO_WIDTH)]:process.env.COMUNICACAO_QUICK?[390]:[320,390,1440])) {
  const context=await browser.newContext({viewport:{width,height:1000},colorScheme:theme,isMobile:width<600,hasTouch:width<600});
  await context.addInitScript(()=>{
   window.__streamsAtivos=0;
   window.EventSource=class {
    constructor(url){this.url=url;this.closed=false;window.__streamsAtivos++;}
    close(){if(!this.closed){this.closed=true;window.__streamsAtivos--;}}
   };
  });
  await context.route('**/*',r=>new URL(r.request().url()).origin===base||/^(data:|blob:)/.test(r.request().url())?r.continue():r.abort());
  const page=await context.newPage(),errors=[],result={width,theme,captures:[],contrast:[],passed:false};
  page.on('pageerror',e=>errors.push(e.message));
  page.on('console',m=>{if(m.type()==='error'&&/Erro ao reinicializar|Erro ao executar|TypeError|ReferenceError/.test(m.text()))errors.push(m.text());});
  try {
   await login(page,credentials,base,'admin');
   await page.goto(base+'/app/whatsapp?conversa='+fixture.conversa);
   await page.locator('#wa-texto').waitFor();
   await page.evaluate(()=>window.__comunicacaoDocument=String(Date.now())+Math.random());
   const token=await page.evaluate(()=>window.__comunicacaoDocument);
   const draft='Rascunho sintético '+width+' '+theme;await page.locator('#wa-texto').fill(draft);
   async function capture(tab) {
    await page.locator('[data-comunicacao-tab="'+tab+'"]').waitFor();
    await page.evaluate(()=>document.fonts.ready);await page.mouse.move(width-8,350);await page.waitForTimeout(300);
    assert.equal(await page.evaluate(()=>document.body.scrollWidth>innerWidth+1),false,'Overflow '+tab);
    assert.equal(await page.locator('.comunicacao-nav [aria-current=page]').getAttribute('data-comunicacao-destino'),tab);
    assert.equal(await page.locator('.comunicacao-heading').count(),0,'Cabeçalho removido');
    assert.equal(await page.locator('.comunicacao-eyebrow').count(),0,'Texto introdutório removido');
    assert.equal(await page.evaluate(()=>window.__comunicacaoDocument),token,'Reload '+tab);
    assert.equal(await page.evaluate(()=>window.__streamsAtivos),tab==='whatsapp'?1:0,'Ciclo de vida SSE '+tab);
    const c=await page.evaluate(contrast);result.contrast.push({tab,...c});assert.deepEqual(c.bad,[],'Contraste '+tab);
    const file=tab+'-'+width+'-'+theme+'.png';await page.screenshot({path:out+'/'+file,fullPage:false});result.captures.push(file);
   }
   async function tab(key){await page.locator('[data-comunicacao-destino="'+key+'"]').click();await page.locator('[data-comunicacao-tab="'+key+'"]').waitFor();}
   await capture('whatsapp');
   await tab('clientes');await capture('clientes');
   await page.locator('#mkt-q').fill('Sintético');await page.locator('#mkt-q').press('Enter');await page.waitForURL(u=>u.searchParams.get('q')==='Sintético');await page.locator('#mkt-fila').waitFor();
   await tab('funil');await capture('funil');
   await page.getByRole('link',{name:'90 dias',exact:true}).click();await page.waitForURL('**/app/marketing/funil?dias=90');
   await tab('novidades');await capture('novidades');
   await page.locator('.comunicacao-news-editor [name=titulo]').fill('Rascunho sintético não publicado');
   await tab('funil');assert.equal(new URL(page.url()).searchParams.get('dias'),'90');
   await tab('clientes');assert.equal(await page.locator('#mkt-q').inputValue(),'Sintético');
   await tab('whatsapp');await page.locator('#wa-texto').waitFor();assert.equal(await page.locator('#wa-texto').inputValue(),draft);
   await tab('novidades');await page.goBack();await page.locator('#wa-texto').waitFor();assert.equal(await page.locator('#wa-texto').inputValue(),draft);
   if(width<1024)await page.locator('[data-wa-voltar="lista"]').first().click();
   await page.waitForFunction(()=>window.__streamsAtivos===1);
   const termo='Contato '+Date.now();
   await Promise.all([page.waitForResponse(r=>r.url().includes('/app/whatsapp/lista?')&&new URL(r.url()).searchParams.get('q')===termo),page.locator('#wa-busca').fill(termo)]);
   await page.locator('[data-theme-toggle]:visible').first().click();assert.equal(await page.locator('html').getAttribute('data-theme'),theme==='light'?'dark':'light');
   await page.locator('[data-theme-toggle]:visible').first().click();
   await tab('clientes');
   await page.locator('[data-mkt-lead]').first().waitFor();
   const lead=await page.locator('[data-mkt-lead]').first().getAttribute('data-mkt-lead');
   await page.locator('[data-mkt-lead]').first().click();
   await page.locator('#mkt-painel form[action$="/ficha/'+lead+'/contatos"]').waitFor({state:'attached'});
   await tab('funil');await page.goBack();
   await page.locator('[data-comunicacao-tab="clientes"]').waitFor();
   if(width<1024&&await page.locator('[data-mkt-voltar]').isVisible())await page.locator('[data-mkt-voltar]').click();
   await page.locator('[data-mkt-disparo-lead]').first().check();
   await page.locator('[data-mkt-disparo-barra]').waitFor({state:'visible'});
   assert.equal(await page.locator('[data-mkt-disparo-conta]').innerText(),'1','Seleção funciona no snapshot');
   await page.goForward();await page.locator('[data-comunicacao-tab="funil"]').waitFor();
   await page.goBack();await page.locator('[data-comunicacao-tab="clientes"]').waitFor();
   if(width<1024&&await page.locator('[data-mkt-voltar]').isVisible())await page.locator('[data-mkt-voltar]').click();
   await page.locator('[data-mkt-disparo-limpar]').click();
   assert.equal(await page.locator('[data-mkt-disparo-barra]').isVisible(),false);
   assert.equal(await page.evaluate(()=>window.__comunicacaoDocument),token);
   assert.deepEqual(errors,[]);result.passed=true;
  }catch(error){result.error=error.stack;console.log(width,theme,error.stack);await page.screenshot({path:out+'/erro-'+width+'-'+theme+'.png',fullPage:true}).catch(()=>{});}
  results.push(result);await context.close();
 }
}finally{await browser.close();await writeFile(out+'/resultado.json',JSON.stringify(results,null,2));}
console.log(JSON.stringify(results.map(r=>({...r,contrast:r.contrast.map(c=>({tab:c.tab,checked:c.checked,bad:c.bad}))}))));
if(results.some(r=>!r.passed))process.exitCode=1;
