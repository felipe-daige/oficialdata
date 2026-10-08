/** Sonda de homologação, não atendente de produção. Reusa somente aba SIGEF já aberta.
 * Nunca fecha o Chrome nem transfere cookies; CAPTURE_ONLY é gratuito.
 * SIGEF_SMOKE_REGISTRADO=1 exige preparação prévia no ledger e limita a quatro tarefas. */
import {readFileSync,writeFileSync,appendFileSync} from 'node:fs';
import {conectar} from './cdp-cru.mjs';
if(process.env.SIGEF_CAPTURE_ONLY!=='1'&&process.env.SIGEF_SMOKE_REGISTRADO!=='1')throw Error('Registrar preparação e teto em docs/provedores/incra/sigef-smokes.md antes do gasto');
const port=Number(readFileSync('/tmp/login-humano-tjsp-eproc-processos/perfil/DevToolsActivePort','utf8').split('\n')[0]);
const note=d=>{appendFileSync('/tmp/sigef-smoke.jsonl',JSON.stringify({ts:new Date().toISOString(),...d})+'\n',{mode:0o600});console.log(JSON.stringify(d));};
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const open=async url=>{const ws=new WebSocket(url);let id=0;const pend=new Map();await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j});ws.onmessage=e=>{const d=JSON.parse(e.data);const p=pend.get(d.id);if(p){pend.delete(d.id);clearTimeout(p.timer);d.error?p.j(d.error):p.r(d.result)}};const cmd=(method,params={})=>new Promise((r,j)=>{const n=++id;const timer=setTimeout(()=>{pend.delete(n);j(Error('teto '+method))},20000);pend.set(n,{r,j,timer});ws.send(JSON.stringify({id:n,method,params}));});return {ws,cmd,eval:async expression=>(await cmd('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true})).result?.value};};
const post=async(rota,data)=>(await fetch('https://api.2captcha.com/'+rota,{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({clientKey:process.env.TWOCAPTCHA_KEY,...data}),signal:AbortSignal.timeout(20000)})).json();
const nav=await conectar({porta:port});
try{
const page=(await nav.pages()).find(p=>p.url().startsWith('https://sigef.incra.gov.br/'));const s=page.sessao;page.avaliar=async(expression)=>{const r=await s.cmd('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(r.exceptionDetails.exception?.description??r.exceptionDetails.text);return r.result?.value;};await page.bringToFront();await s.cmd('Emulation.clearDeviceMetricsOverride');await s.cmd('Emulation.setFocusEmulationEnabled',{enabled:true});
if(!await page.avaliar(`Boolean(document.getElementById('pesquisaForm'))`))throw Error('FORMULARIO_AUSENTE');
for(let n=0;n<30;n++){if(await page.avaliar(`Boolean(window.hcaptcha && document.querySelector('iframe[src*="frame=checkbox"]'))`))break;await sleep(500);}

await page.avaliar(`(()=>{const l=[...document.querySelectorAll('label')].find(l=>/^CPF\\/CNPJ do\\(a\\) Detentor/i.test(l.innerText.trim()));if(!l)throw Error('campo ausente');const i=document.getElementById(l.htmlFor);i.scrollIntoView({block:'center'});})()`);
const docBox=await page.avaliar(`(()=>{const l=[...document.querySelectorAll('label')].find(l=>/^CPF\\/CNPJ do\\(a\\) Detentor/i.test(l.innerText.trim()));const r=document.getElementById(l.htmlFor).getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2};})()`);
const click=async(x,y)=>{await s.cmd('Input.dispatchMouseEvent',{type:'mouseMoved',x,y});await sleep(100);await s.cmd('Input.dispatchMouseEvent',{type:'mousePressed',x,y,button:'left',clickCount:1});await sleep(70);await s.cmd('Input.dispatchMouseEvent',{type:'mouseReleased',x,y,button:'left',clickCount:1});};
await click(docBox.x,docBox.y);await page.avaliar(`(()=>{const l=[...document.querySelectorAll('label')].find(l=>l.innerText.trim().startsWith('CPF/CNPJ do(a) Detentor'));document.getElementById(l.htmlFor).select();})()`);
for(const key of '52998224725'){await s.cmd('Input.dispatchKeyEvent',{type:'keyDown',key,text:key,unmodifiedText:key,windowsVirtualKeyCode:48+Number(key)});await s.cmd('Input.dispatchKeyEvent',{type:'keyUp',key,windowsVirtualKeyCode:48+Number(key)});await sleep(60);}
const conferido=await page.avaliar(`(()=>{const l=[...document.querySelectorAll('label')].find(l=>l.innerText.trim().startsWith('CPF/CNPJ do(a) Detentor'));return document.getElementById(l.htmlFor).value==='52998224725';})()`);note({evento:'alvo-conferido',conferido});if(!conferido)throw Error('ALVO_NAO_PREENCHIDO');
await page.avaliar(`document.querySelector('iframe[src*="frame=checkbox"]').scrollIntoView({block:'center'})`);
const box=await page.avaliar(`(()=>{const r=document.querySelector('iframe[src*="frame=checkbox"]').getBoundingClientRect();return {x:r.x+28,y:r.y+r.height/2};})()`);
await page.avaliar(`(()=>{const form=document.getElementById('pesquisaForm');const original=form.submit.bind(form);form.submit=()=>{for(const el of form.querySelectorAll('[name="g-recaptcha-response"],[name="h-captcha-response"]'))el.disabled=true;original();};return true;})()`);
await s.cmd('Network.enable');
s.ws.addEventListener('message',async e=>{const d=JSON.parse(e.data);if(d.method==='Network.requestWillBeSent'){const r=d.params.request;const u=new URL(r.url);if(u.host==='sigef.incra.gov.br')note({evento:'request',metodo:r.method,path:u.pathname,campos:[...u.searchParams.keys()],postCampos:r.postData?[...new URLSearchParams(r.postData).keys()]:[]});}if(d.method==='Network.responseReceived'){const r=d.params.response;const u=new URL(r.url);if(u.host==='sigef.incra.gov.br'&&(/recaptcha|consultar/.test(u.pathname)))note({evento:'response',path:u.pathname,http:r.status,mime:r.mimeType});}});
await click(box.x,box.y);note({evento:'checkbox-cru',box});
for(let rodada=1;rodada<=4;rodada++){
let f=null,off=null,geo=null;
try {
for(let n=0;n<25;n++){
 if(await page.avaliar('Boolean(window.hcaptcha?.getResponse(window.recaptchaWidgetId))'))break;
 off=await page.avaliar(`(()=>{const el=[...document.querySelectorAll('iframe')].find(f=>f.src.includes('frame=challenge'));if(!el)return null;const r=el.getBoundingClientRect();const cs=getComputedStyle(el.parentElement);return cs.visibility==='hidden'||r.width<100?null:{url:el.src,x:r.x,y:r.y,sx:scrollX,sy:scrollY};})()`);
 if(off){const targets=await(await fetch(`http://127.0.0.1:${port}/json/list`)).json();const target=targets.find(t=>t.type==='iframe'&&t.url.includes('frame=challenge')&&new URLSearchParams(new URL(t.url).hash.slice(1)).get('id')===new URLSearchParams(new URL(off.url).hash.slice(1)).get('id')&&t.webSocketDebuggerUrl);if(target){f=await open(target.webSocketDebuggerUrl);geo=await f.eval(`(()=>{const R=e=>{if(!e)return null;const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height}};const tiles=[...document.querySelectorAll('.task-image')];return {instrucao:document.querySelector('.prompt-text')?.innerText,grade:R(document.querySelector('.task-grid')??document.querySelector('.challenge-view canvas')),tiles:tiles.map(R),submit:R(document.querySelector('.button-submit')),ref:R(document.querySelector('.challenge-example .image-wrapper'))};})()`);if(geo?.grade&&geo.instrucao&&(geo.tiles.length===9||geo.tiles.length===0))break;f.ws.close();f=null;}}
 await sleep(800);
}
if(await page.avaliar('Boolean(window.hcaptcha?.getResponse(window.recaptchaWidgetId))'))break;
if(!f||!geo?.grade)throw Error('desafio sem formato reconhecido');
const rect=geo.grade;const clip={x:off.x+off.sx+rect.x,y:off.y+off.sy+rect.y,width:rect.width,height:rect.height,scale:1};
const png=(await s.cmd('Page.captureScreenshot',{format:'png',clip,captureBeyondViewport:true})).data;
let imgInstructions;if(geo.ref){const r=geo.ref;imgInstructions=(await s.cmd('Page.captureScreenshot',{format:'png',clip:{x:off.x+off.sx+r.x,y:off.y+off.sy+r.y,width:r.width,height:r.height,scale:1},captureBeyondViewport:true})).data;note({evento:'referencia-capturada',bytes:Buffer.from(imgInstructions,'base64').length});}
writeFileSync('/tmp/sigef-grade-smoke.png',Buffer.from(png,'base64'),{mode:0o600});note({evento:'grade-capturada',rodada,bytes:Buffer.from(png,'base64').length,tipo:geo.tiles.length===9?'GridTask':'CoordinatesTask'});
if(process.env.SIGEF_CAPTURE_ONLY==='1')break;
if(geo.tiles.length!==9)throw Error('FORMATO_NAO_HOMOLOGADO');const type='GridTask';const t=await post('createTask',{task:{type,body:png,comment:geo.instrucao,...(imgInstructions?{imgInstructions}:{}),...(type==='GridTask'?{rows:3,columns:3}:{})}});note({evento:'criada',rodada,taskId:t.taskId,errorId:t.errorId,errorCode:t.errorCode});if(t.errorId||!t.taskId)break;
let result;
for(let n=0;n<35;n++){await sleep(2000);result=await post('getTaskResult',{taskId:t.taskId});if(result.status==='ready'||result.errorId)break;}
note({evento:'classificada',rodada,taskId:t.taskId,status:result.status,errorId:result.errorId,cost:result.cost??null,solution:result.solution??null});if(result.status!=='ready')break;
for(const index of result.solution.click??[]){const tile=geo.tiles[index-1];if(!tile)throw Error('tile inválido');await click(off.x+tile.x+tile.width/2,off.y+tile.y+tile.height/2);await sleep(200);}
for(const c of result.solution.coordinates??[]){if(!Number.isFinite(c.x)||!Number.isFinite(c.y)||c.x<0||c.y<0||c.x>=rect.width||c.y>=rect.height)throw Error('coordenada inválida');await click(off.x+rect.x+c.x,off.y+rect.y+c.y);await sleep(200);}
await click(off.x+geo.submit.x+geo.submit.width/2,off.y+geo.submit.y+geo.submit.height/2);await sleep(3000);note({evento:'respondida',rodada,token:await page.avaliar('Boolean(window.hcaptcha?.getResponse(window.recaptchaWidgetId))')});
}finally{f?.ws.close();}
}
const token=await page.avaliar('Boolean(window.hcaptcha?.getResponse(window.recaptchaWidgetId))');note({evento:'fim-captcha',token});
if(token){const box=await page.avaliar(`(()=>{const b=[...document.querySelectorAll('button')].find(b=>b.innerText.trim()==='Pesquisar');b.scrollIntoView({block:'center'});const r=b.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`);await click(box.x,box.y);for(let n=0;n<75;n++){await sleep(1000);const text=await page.avaliar('document.body.innerText');if(/Resultados:\s*\d+|Request Rejected|requested URL was rejected/.test(text)){writeFileSync('/tmp/sigef-resultado.html',await page.content(),{mode:0o600});note({evento:'resultado',url:(await page.lerUrl()).split('?')[0],text:text.slice(-6000)});break;}}}
}catch(e){note({evento:'erro',mensagem:e.message??String(e)});process.exitCode=1;}finally{await nav.disconnect();}
