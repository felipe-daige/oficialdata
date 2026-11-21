/**
 * Ponte de navegação eproc: cookies não saem do Chrome descartável.
 *
 * 🔴 Allowlist EXPLÍCITA de host, e ela é a trava de segurança desta ponte — quem chega aqui
 * pede navegação com Chrome real, então destino livre seria procuração em branco. Era só
 * `eproc2g.trf6.jus.br`; o TJAL entrou em 02/11/2026 para MEDIR se a borda do tribunal (403
 * em todo caminho, inclusive por saída residencial e nos dois nós do balanceador) aceita
 * navegador honesto. Caminho e ação continuam presos ao formulário de consulta pública.
 *
 * 🔴 **`eproc1g.trf6.jus.br` entrou em 09/11/2026, e a ausência dele era a causa de a fonte
 * `trf6_eproc_processos` nunca ter entregado uma linha.** O `config/consultas.php` já declarava
 * `navegador_honesto` para o 1º grau do TRF6 por causa do F5/Shape, mas esta allowlist recusava o
 * host: `NavegadorTransporte::requisitar()` devolvia `null`, `EprocProvider::formulario()` virava
 * `null` e a consulta morria em `retry` ("o eproc não respondeu ao formulário") — um desfecho que
 * parece origem fora do ar e é trava nossa. Declarar o transporte num lado e esquecer o outro é o
 * modo de falha desta ponte: host novo entra NOS DOIS no mesmo commit.
 */
import {mkdir,readdir,readFile,writeFile,rename,rm,stat} from 'node:fs/promises';
import {join} from 'node:path';
import {abrirChromeHonesto} from '../src/navegador-honesto.js';
export const HOSTS_PERMITIDOS = new Set(['eproc1g.trf6.jus.br', 'eproc2g.trf6.jus.br', 'eproc1g.tjal.jus.br', 'eproc2g.tjal.jus.br']);
export const validar = p => {
 if(!/^[a-f0-9-]{36}$/.test(p?.id??'') || !/^[a-zA-Z0-9]{10}$/.test(p?.sessao??'')) throw Error('pedido inválido');
 if(p.metodo==='FECHAR') return p;
 const u=new URL(p.url);
 const acao=u.searchParams.get('acao')||'';
 if(u.protocol!=='https:' || !HOSTS_PERMITIDOS.has(u.hostname) || u.port || u.username || u.password || u.pathname!=='/eproc/externo_controlador.php' || !['processo_consulta_publica','processo_seleciona_publica'].includes(acao) || !['GET','POST'].includes(p.metodo)) throw Error('destino recusado');
 if(p.metodo==='POST' && acao!=='processo_consulta_publica') throw Error('ação recusada');
 return p;
};
export const preencher = (form, campos) => {
 // O onclick do rádio LIMPA o documento: escolher o tipo antes de preencher.
 for (const [k,v] of Object.entries(campos)) {
  const radio = [...form.elements].find(e => e.name === k && e.type === 'radio' && e.value === String(v));
  if (radio) radio.click();
 }
 for (const [k,v] of Object.entries(campos)) {
  const el = [...form.elements].find(e => e.name === k && !['radio','checkbox','submit'].includes(e.type));
  if (el) el.value = String(v);
 }
 form.requestSubmit();
};
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
const atomico=async(p,d)=>{await writeFile(p+'.tmp',JSON.stringify(d),{mode:0o600});await rename(p+'.tmp',p);};
export async function executar(raiz='/dados/app/private/rpa/eproc-transporte') {
 const sessoes=new Map();
 for(const d of ['pedidos','respostas'])await mkdir(join(raiz,d),{recursive:true,mode:0o700});
 const limpar=async id=>{const s=sessoes.get(id);if(s){s.navegador.disconnect();await s.fechar();sessoes.delete(id);}};
 let batimento=0,encerrar=false;
 const parar=()=>{encerrar=true;};
 process.once('SIGTERM',parar);process.once('SIGINT',parar);
 try {while(!encerrar){
 if(Date.now()-batimento>10000){await atomico(join(raiz,'status.json'),{ts:new Date().toISOString(),sessoes:sessoes.size});batimento=Date.now();}
 for(const [id,s]of sessoes)if(Date.now()-s.usada>300000)await limpar(id);
 const nomes=(await readdir(join(raiz,'pedidos'))).filter(n=>n.endsWith('.json')).sort();
 for(const nome of nomes){
 let p;const arq=join(raiz,'pedidos',nome),em=arq+'.atendendo';
 try{await rename(arq,em);}catch{continue;}
 try{
 p=validar(JSON.parse(await readFile(em,'utf8')));
 if(p.id+'.json'!==nome || Math.abs(Date.now()/1000-p.criado_em)>90)throw Error('pedido vencido');
 if(p.metodo==='FECHAR'){await limpar(p.sessao);await atomico(join(raiz,'respostas',nome),{fechado:true});continue;}
 let s=sessoes.get(p.sessao);
 if(!s){if(sessoes.size>=2)throw Error('capacidade esgotada');const chrome=await abrirChromeHonesto('eproc-'+new URL(p.url).hostname.split('.')[1]);s={...chrome,page:(await chrome.navegador.pages())[0],usada:Date.now()};sessoes.set(p.sessao,s);}
 s.usada=Date.now();const page=s.page;let resposta;
 if(p.metodo==='GET'){
 resposta=await page.goto(p.url,{waitUntil:'domcontentloaded',timeout:45000});
 if(new URL(p.url).searchParams.get('acao')==='processo_consulta_publica')await page.waitForSelector('#frmProcessoLista',{timeout:20000});
 }else{
 if(new URL(page.url()).hostname!==new URL(p.url).hostname)throw Error('sessão fora da origem');
 resposta=await Promise.all([
 page.waitForNavigation({waitUntil:'domcontentloaded',timeout:45000}),
 page.$eval('#frmProcessoLista',preencher,p.campos||{}),
 ]).then(xs=>xs[0]);
 }
 if(!HOSTS_PERMITIDOS.has(new URL(page.url()).hostname))throw Error('redirecionamento fora da origem');
 await atomico(join(raiz,'respostas',nome),{http:resposta?.status()??200,html:await page.content()});s.usada=Date.now();
 }catch(e){let diag=null;try{const pg=sessoes.get(p?.sessao)?.page;if(pg)diag={urlAtual:pg.url(),titulo:await pg.title(),formularios:await pg.$$eval('form',fs=>fs.map(f=>f.id||f.name||'(sem id)')),campos:await pg.$$eval('input[name],select[name]',es=>es.map(e=>e.name).slice(0,25))};}catch{}console.error(JSON.stringify({ts:new Date().toISOString(),url:p?.url??null,causa:String(e?.message||e).slice(0,200),diag}));if(p?.sessao)await limpar(p.sessao);await atomico(join(raiz,'respostas',nome),{erro:'Navegador eproc indisponível ou origem não reconhecida.',causa:String(e?.message||e).slice(0,160)});}
 finally{await rm(em,{force:true});}
 }
 // Respostas de quem desistiu não guardam indefinidamente conteúdo processual.
 for(const nome of await readdir(join(raiz,'respostas'))){const arq=join(raiz,'respostas',nome);if(Date.now()-(await stat(arq)).mtimeMs>120000)await rm(arq,{force:true});}
 await dormir(200);
 }}finally{process.removeListener('SIGTERM',parar);process.removeListener('SIGINT',parar);for(const id of sessoes.keys())await limpar(id);await rm(join(raiz,'status.json'),{force:true});}
}
if(process.argv.includes('--executar'))await executar();
