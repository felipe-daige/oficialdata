import { mkdir, writeFile } from 'node:fs/promises';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { redigir } from './redigir.js';
const PASTA_PEDIDO = 'app/private/rpa/ridigital/pedido-vm';
const normal = s => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toUpperCase().replace(/\s+/g,' ').trim();
const erro = m => { throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `LAYOUT_DESCONHECIDO: ${m}`); };
const ufs = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MG','MS','MT','PA','PB','PE','PI','PR','RJ','RN','RO','RR','RS','SC','SE','SP','TO'];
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
 if(normal(t.cidade)!==normal(alvo.municipio) || Number(t.cartorio.match(/^\s*(\d+)/)?.[1])!==Number(alvo.cartorio)
   || String(t.matricula).replace(/\D/g,'').replace(/^0+/,'')!==String(alvo.matricula).replace(/\D/g,'').replace(/^0+/,'')) erro('imóvel divergente');
 if(t.botao!=='btnConcluir' || !['1','2','3'].includes(String(alvo.finalidade)) || !t.finalidades.includes(String(alvo.finalidade))) erro('ato/finalidade divergente');
 const saldo=numero(t.saldo),emolumento=numero(t.emolumento);
 if(!String(t.saldo).match(/^\d[\d.]*,\d{2}$/) || !String(t.emolumento).match(/^\d[\d.]*,\d{2}$/) || !Number.isFinite(saldo) || !Number.isFinite(emolumento) || emolumento<=0) erro('valores ilegíveis');
 return {saldo,emolumento,captcha:t.captcha||null};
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
  const cidades=[...new Map([...t.doc.querySelectorAll('#dpdCidade option')]
    .filter(o=>n(o.textContent)===n(municipio)).map(o=>[o.value,o])).values()];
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
  return {url:t.url,campos:Object.fromEntries(campos(t.doc)),cidade:texto('#lblCidade'),cartorio:texto('#lblCartorio'),matricula:texto('#lblMatricula'),saldo:texto('#lblCreditos'),emolumento:texto('#lblValorTotal'),
   finalidades:[...t.doc.querySelectorAll('#dpdFinalidade option')].map(o=>o.value),botao:t.doc.querySelector('#btnConcluir')?.id,
   captcha:/var\s+_usuarioTeste\s*=\s*true\s*;/.test(t.doc.documentElement.innerHTML)?null:t.doc.querySelector('.g-recaptcha')?.getAttribute('data-sitekey')};
 },{url,municipio:alvo.municipio,cartorio:alvo.cartorio,matricula:alvo.matricula});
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
