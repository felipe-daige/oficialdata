import { mkdir, writeFile } from 'node:fs/promises';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { redigir } from './redigir.js';
import { mesmaCidade } from './certidao-formulario.js';
const PASTA_PEDIDO = 'app/private/rpa/ridigital/pedido-vm';
const normal = s => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toUpperCase().replace(/\s+/g,' ').trim();
const erro = m => { throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `LAYOUT_DESCONHECIDO: ${m}`); };
// Numeração do PORTAL, medida: 3 = Amazonas e 4 = Amapá (ordem dos nomes, não das siglas), a mesma do
// assistente da certidão (UFS_CERTIDAO). Até 25/11/2026 AP vinha antes de AM e os dois abriam trocados.
const ufs = ['AC','AL','AM','AP','BA','CE','DF','ES','GO','MA','MG','MS','MT','PA','PB','PE','PI','PR','RJ','RN','RO','RR','RS','SC','SE','SP','TO'];
export function urlFormularioVm(uf) {
 const id=ufs.indexOf(String(uf).toUpperCase())+1; if(!id) erro('UF inválida');
 return `https://ridigital.org.br/VisualizarMatricula/frmSolicitacaoMatricula.aspx?UF=${id}`;
}
export function cartoriosVm(texto) {
 // AjaxPro devolve arrays com aspas simples; aceitar apenas os três campos medidos, sem eval.
 if(!/^\[\s*\[(?:[\s\S]*)\]\s*\]$/.test(texto)) erro('cascata de cartórios');
 const linhas=[...texto.matchAll(/\['(\d*)','([^'\\]*)','(True|False)'\]/g)];
 const resto=texto.replace(/\['(\d*)','([^'\\]*)','(True|False)'\]/g,'').replace(/[\[\],\s]/g,'');
 if(resto || !linhas.length) erro('cascata de cartórios');
 return linhas.map(m=>m.slice(1));
}
export function validarConfirmacaoVm(t,alvo) {
 const numero=s=>Number(String(s).replace(/[.]/g,'').replace(',','.'));
 // Nomeia os campos e devolve o que a TELA mostrou (lote #1151, 20/11/2026: "imóvel divergente" sozinho
 // não dizia qual). Só dado do imóvel no contexto, nunca o pedido — o pedido pode trazer CPF.
 const divergentes=[
  !mesmaCidade(t.cidade,alvo.municipio) && 'município',
  Number(String(t.cartorio).match(/^\s*(\d+)/)?.[1])!==Number(alvo.cartorio) && 'cartório',
  String(t.matricula).replace(/\D/g,'').replace(/^0+/,'')!==String(alvo.matricula).replace(/\D/g,'').replace(/^0+/,'') && 'matrícula',
 ].filter(Boolean);
 if(divergentes.length) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `LAYOUT_DESCONHECIDO: imóvel divergente (${divergentes.join(', ')})`,
  {contexto:{divergentes,tela:{cidade:String(t.cidade??''),cartorio:String(t.cartorio??''),matricula:String(t.matricula??'')},
   ...(t.motivo!==undefined ? {motivo_origem:t.motivo,arquivo:t.arquivo??null} : {})}});
 if(t.botao!=='btnConcluir' || !['1','2','3'].includes(String(alvo.finalidade)) || !t.finalidades.includes(String(alvo.finalidade))) erro('ato/finalidade divergente');
 const saldo=numero(t.saldo),emolumento=numero(t.emolumento);
 if(!String(t.saldo).match(/^\d[\d.]*,\d{2}$/) || !String(t.emolumento).match(/^\d[\d.]*,\d{2}$/) || !Number.isFinite(saldo) || !Number.isFinite(emolumento) || emolumento<=0) erro('valores ilegíveis');
 return {saldo,emolumento,captcha:t.captcha||null};
}

const ENTIDADES={nbsp:' ',amp:'&',quot:'"',lt:'<',gt:'>',apos:"'",ccedil:'ç',Ccedil:'Ç'};
for(const [l,a] of Object.entries({a:'áàâã',e:'éèê',i:'íìî',o:'óòôõ',u:'úùû'})) for(const [i,acento] of ['acute','grave','circ','tilde'].entries()) if(a[i]){ENTIDADES[l+acento]=a[i];ENTIDADES[l.toUpperCase()+acento]=a[i].toUpperCase();}
const deHtml=s=>String(s).replace(/<[^>]*>/g,' ').replace(/&#(\d+);/g,(_,n)=>String.fromCodePoint(Number(n)))
 .replace(/&#x([0-9a-f]+);/gi,(_,n)=>String.fromCodePoint(parseInt(n,16))).replace(/&([a-z]+);/gi,(m,n)=>ENTIDADES[n]??m).replace(/\s+/g,' ').trim();
const deJs=s=>String(s).replace(/\\u([0-9a-f]{4})/gi,(_,n)=>String.fromCharCode(parseInt(n,16)))
 .replace(/\\x([0-9a-f]{2})/gi,(_,n)=>String.fromCharCode(parseInt(n,16))).replace(/\\n/g,' ').replace(/\\(.)/g,'$1');

/**
 * `alert('…')` em profundidade ZERO de chaves — fora de qualquer função ou bloco. Varre o script
 * pulando strings (', ", `) e comentários, para que `'}'` ou `${x}` não desalinhem a contagem.
 * Erro de leitura aqui só pode ESCONDER um motivo (profundidade a mais), nunca inventar um a partir
 * dos alert() fixos — e os dois fixtures reais do formulário provam isso.
 */
function alertasSoltos(js) {
 const s=String(js), achados=[];
 let prof=0;
 for(let i=0;i<s.length;i++){
  const c=s[i];
  if(c==='/'&&s[i+1]==='/'){ const f=s.indexOf('\n',i); i=f<0?s.length:f; continue; }
  if(c==='/'&&s[i+1]==='*'){ const f=s.indexOf('*/',i+2); i=f<0?s.length:f+1; continue; }
  if(c==='"'||c==="'"||c==='`'){ for(i++;i<s.length&&s[i]!==c;i++) if(s[i]==='\\') i++; continue; }
  if(c==='{'){ prof++; continue; }
  if(c==='}'){ prof=Math.max(0,prof-1); continue; }
  if(prof===0&&s.startsWith('alert(',i)&&!/[\w$.]/.test(s[i-1]??'')){
   const m=s.slice(i).match(/^alert\(\s*(['"])((?:\\.|(?!\1).)*)\1\s*\)/);
   if(m){ achados.push(deJs(m[2])); i+=m[0].length-1; }
  }
 }
 return achados;
}

/**
 * Motivo que a ORIGEM deu ao devolver o formulário em vez da confirmação (21/11/2026, preparo do #1151:
 * CPF como matrícula → rótulos vazios → `alert('CNM inválido!')`). Puro, sobre o HTML — nada é executado.
 *
 * Duas formas, as do WebForms: `alert('…')` SOLTO (startup script do servidor, injetado no MESMO
 * script das funções, depois de `marcaMenu(...)`) e rótulo de mensagem. Os alert() fixos do
 * formulário moram dentro de funções e ficam de fora pela profundidade de chaves.
 */
export function motivoDaRecusaVm(html) {
 const h=String(html??'');
 const soltos=[...h.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/gi)].flatMap(m=>alertasSoltos(m[1]));
 const rotulos=[...h.matchAll(/<(span|div|p)[^>]*id=["'][^"']*(?:lblMensagem|lblErro|lblMsg|lblAviso|lblAlerta|ValidationSummary)[^"']*["'][^>]*>([\s\S]*?)<\/\1>/gi)].map(m=>m[2]);
 const motivos=[...new Set([...soltos,...rotulos].map(deHtml).filter(Boolean))];
 return motivos.length ? motivos.join(' ').slice(0,300) : null;
}

/** WebForms no navegador autenticado; scripts do HTML são lidos, nunca executados/eval. R$ 0. */
export async function prepararFormularioVm(page,alvo) {
 const url=urlFormularioVm(alvo.uf);
 const tela=await page.evaluate(async ({url,municipio,cartorio,matricula})=>{
  const ler=async (u,form=null)=>{
   let r;
   try { r=await fetch(u,{credentials:'include',cache:'no-store',signal:AbortSignal.timeout(20000),...(form?{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:form}: {})}); }
   catch { throw new Error(`TIMEOUT no preparo gratuito ${form?'POST':'GET'} ${new URL(u).pathname}`); }
   if(!r.ok || new URL(r.url).origin!=='https://ridigital.org.br' || /\/(Acesso|LoginGeral)\.aspx/i.test(r.url)) throw new Error('SESSAO_EXPIRADA ou formulário recusado');
   return {url:r.url,doc:new DOMParser().parseFromString(await r.text(),'text/html')};
  };
  const campos=doc=>{const p=new URLSearchParams(); for(const el of doc.querySelectorAll('input[type=hidden][name]')) p.set(el.name,el.value);return p;};
  let t=await ler(url);
  if(t.doc.querySelector('#chkConcordar')) {const p=campos(t.doc);p.set('chkConcordar','on');p.set('btnProsseguir','   Prosseguir   ');t=await ler(t.url,p);}
  const n=s=>String(s).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toUpperCase().trim();
  // Nome exato primeiro; sem ele, o mesmo nome com o sufixo " - CAPITAL" do portal (SP, 25/11/2026).
  const capital=s=>n(s).replace(/\s*-\s*CAPITAL$/,'');
  const opcoes=[...t.doc.querySelectorAll('#dpdCidade option')];
  const exatas=opcoes.filter(o=>n(o.textContent)===n(municipio));
  const cidades=[...new Map((exatas.length?exatas:opcoes.filter(o=>o.value&&capital(o.textContent)===capital(municipio))).map(o=>[o.value,o])).values()];
  if(cidades.length!==1 || !cidades[0].value || !t.doc.querySelector('#btnGerar')) throw new Error(`LAYOUT_DESCONHECIDO: cidade/formulário (matches=${cidades.length}, btnGerar=${!!t.doc.querySelector('#btnGerar')}, url=${t.url})`);
  const cidade=cidades[0];
  let r;
  try { r=await fetch('https://ridigital.org.br/ajax/sitearisp.frmSolicitacaoMatricula,sitearisp.ashx?_method=GetCartorios&_session=no', {method:'POST',credentials:'include',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({IDCidade:cidade.value}),signal:AbortSignal.timeout(20000)}); }
  catch { throw new Error('TIMEOUT no preparo gratuito GetCartorios'); }
  const bruto=await r.text();
  // Estrutura fechada medida no AjaxPro, sem interpretar JavaScript da origem.
  const rows=[...bruto.matchAll(/\['(\d*)','([^'\\]*)','(True|False)'\]/g)];
  if(!r.ok || bruto.replace(/\['(\d*)','([^'\\]*)','(True|False)'\]/g,'').replace(/[\[\],\s]/g,'')) throw new Error('LAYOUT_DESCONHECIDO: cartórios');
  const matches=rows.filter(m=>Number(m[2].match(/^(\d+)/)?.[1])===Number(cartorio));
  if(matches.length!==1 || !matches[0][1] || matches[0][3]!=='False') throw new Error('CARTORIO_INDISPONIVEL');
  const c=matches[0],p=campos(t.doc);
  for(const [k,v] of Object.entries({dpdCidade:cidade.value,dpdCartorio:c[1],txtMatricula:matricula,HdpdCartorio:c[1],HdpdCartorioTexto:c[2],HdpdCidadeTexto:cidade.textContent,btnGerar:'   Prosseguir   '}))p.set(k,v);
  t=await ler(t.url,p); // PRIMEIRO Prosseguir é gratuito; finalidade só aparece na confirmação.
  const texto=id=>t.doc.querySelector(id)?.textContent.trim()??'';
  // Sem os três rótulos a origem devolveu o FORMULÁRIO: a página vai inteira para o Node ler o
  // motivo e arquivar. Na confirmação normal não volta — é só para a recusa.
  const recusada=!texto('#lblCidade') && !texto('#lblCartorio') && !texto('#lblMatricula');
  return {url:t.url,html:recusada?t.doc.documentElement.outerHTML:null,campos:Object.fromEntries(campos(t.doc)),cidade:texto('#lblCidade'),cartorio:texto('#lblCartorio'),matricula:texto('#lblMatricula'),saldo:texto('#lblCreditos'),emolumento:texto('#lblValorTotal'),
   finalidades:[...t.doc.querySelectorAll('#dpdFinalidade option')].map(o=>o.value),botao:t.doc.querySelector('#btnConcluir')?.id,
   captcha:/var\s+_usuarioTeste\s*=\s*true\s*;/.test(t.doc.documentElement.innerHTML)?null:t.doc.querySelector('.g-recaptcha')?.getAttribute('data-sitekey')};
 },{url,municipio:alvo.municipio,cartorio:alvo.cartorio,matricula:alvo.matricula});
 if(tela.html!==null){
  tela.motivo=motivoDaRecusaVm(tela.html);
  // Arquivo REDIGIDO para conferir a leitura do motivo; falha de disco não muda o desfecho.
  tela.arquivo=`recusa-${new Date().toISOString().replace(/[:.]/g,'-')}.html`;
  try { await mkdir(`/dados/${PASTA_PEDIDO}`,{recursive:true}); await writeFile(`/dados/${PASTA_PEDIDO}/${tela.arquivo}`,redigir(tela.html)); }
  catch { tela.arquivo=null; }
 }
 delete tela.html;
 const valores=validarConfirmacaoVm(tela,alvo);
 return { ...valores, url, tela };
}

const texto = h => String(h ?? '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();

/**
 * Leitura da página que o ONR devolve ao "Concluir" (2026-10-15): protocolo, se o formulário de
 * confirmação voltou (= a origem NÃO processou o ato) e o aviso que ela mostrou (alert de script ou
 * rótulo de mensagem). Pura, sobre o HTML — sem DOM nem eval.
 */
export function lerRespostaVm(html) {
 const h = String(html ?? '');
 const protocolo = texto(h.match(/id=["']lblProtocolo2["'][^>]*>([\s\S]*?)<\/span>/i)?.[1]) || null;
 // `alert(...)` do HTML NÃO entra: a página traz dezenas fixos em funções (captcha, CNM, manutenção) e
 // eles viravam motivo falso. O aviso real de quem clica vem dos diálogos (`vm-clique.js`).
 const avisos = [
  ...[...h.matchAll(/<(span|div|p)[^>]*id=["'][^"']*(?:lblMensagem|lblErro|lblMsg|lblAviso|lblAlerta|ValidationSummary)[^"']*["'][^>]*>([\s\S]*?)<\/\1>/gi)].map(m => texto(m[2])),
 ].map(a => a.trim()).filter(Boolean);
 return { protocolo, formularioDeVolta: /id=["']btnConcluir["']/i.test(h), aviso: avisos.length ? [...new Set(avisos)].join(' ') : null };
}

/** ÚNICO POST pago, chamado somente após reservar intenção durável. Nunca retry. A página devolvida vai redigida ao disco. */
export async function protocolarFormularioVm(page,alvo,tela) {
 if(tela.url!==urlFormularioVm(alvo.uf)) erro('URL da confirmação divergente');
 validarConfirmacaoVm(tela,alvo);
 const html = await page.evaluate(async ({alvo,tela})=>{
  const p=new URLSearchParams(tela.campos);p.set('dpdFinalidade',String(alvo.finalidade));
  p.set('__EVENTTARGET','btnConcluir');p.set('__EVENTARGUMENT','');
  if(tela.captcha)p.set('g-recaptcha-response',alvo.captcha_token);
  const r=await fetch(tela.url,{method:'POST',credentials:'include',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:p,signal:AbortSignal.timeout(60000)});
  return await r.text();
 },{alvo,tela});
 try {
  await mkdir(`/dados/${PASTA_PEDIDO}`, { recursive: true });
  await writeFile(`/dados/${PASTA_PEDIDO}/${alvo.chave_idempotencia}.html`, redigir(html));
 } catch { /* diagnóstico; nunca derruba o ato já feito */ }
 return lerRespostaVm(html);
}
