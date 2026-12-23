/**
 * Certidões de Regularidade Fiscal da Receita Federal (CND de PJ e PF, obra e imóvel rural) pela tela
 * `servicos.receitafederal.gov.br/servico/certidoes/`, numa aba PRÓPRIA do Chrome do CIB (display :98).
 *
 * Por que aqui (medido em 22/12/2026, docs/provedores/receita-federal/cnd-federal.md):
 * - Com Chrome limpo, o robô antigo (`src/cnd-federal/emissao.js`) ainda leva `023` na porta
 *   (`validar-contribuinte`), como desde 09/2026.
 * - No Chrome do CIB, logado no portal da Receita com o e-CNPJ, a mesma porta devolve `200 Sucesso` com
 *   `idConsulta`, sem desafio de imagem e sem solver: 3 de 3, nosso CNPJ, PDF oficial em 21 s.
 * Logo a certidão depende da sessão do portal que o atendente do CIB já mantém viva (e reloga sozinho).
 * Este módulo só sabe emitir; quem garante a sessão é o atendente (`cib-atendente.mjs`).
 *
 * O fluxo da tela, lido no bundle em 22/12/2026:
 *   POST api/consulta/validar-contribuinte  (X-Captcha-Token)  → idConsulta. A tela faz, pelo botão.
 *   POST api/consulta {ni, tipoContribuinte, tipoContribuinteEnum, tipoPesquisa, periodoInicio, periodoFim, idConsulta}
 *   GET  api/consulta/seg-via/{idCertidao}                     → {pdf} em base64
 *   POST api/Emissao/verificar (X-Captcha-Token), depois POST api/Emissao a cada 5 s enquanto
 *        `EmProcessamento` (a tela desiste em 15 s). A tela faz, pelo botão "Emitir Certidão".
 * Consulta e 2ª via vão por `fetch` de dentro da aba (sem captcha, com o cookie da porta). As duas portas
 * com captcha vão SEMPRE pelo botão da tela, com mouse e teclado de verdade: nunca chamamos endpoint
 * protegido sem o captcha que a própria tela resolve.
 *
 * 🔴 Consultar ANTES de emitir: a emissão pode recusar (`SemDireitoCertidao`) quem tem certidão válida
 * publicada (medido no CNPJ da Petrobras em 09/2026). Emitir primeiro perderia o documento que existe.
 * 🔴 `SemDireitoCertidao` e os outros estados definitivos NÃO são veredito de dívida. Quem chama traduz.
 */

export const BASE = 'https://servicos.receitafederal.gov.br/servico/certidoes/';

/**
 * As quatro portas da mesma tela. `sigla` e `enumNi` vão juntos nos corpos (`tipoContribuinte` e
 * `tipoContribuinteEnum`), com grafias diferentes; vêm do bundle (`yA` em main-*.js de 22/12/2026).
 * `desde`: piso do acervo declarado pela própria tela.
 */
export const TIPOS = Object.freeze({
  PJ: { rota: 'cnpj', sigla: 'PJ', enumNi: 'CNPJ', desde: null },
  PF: { rota: 'cpf', sigla: 'PF', enumNi: 'CPF', desde: null },
  OBRA: { rota: 'cno', sigla: 'OBRA', enumNi: 'CNO', desde: '2021-06-01' },
  ITR: { rota: 'cib', sigla: 'ITR', enumNi: 'CIB', desde: '2018-01-22' },
});

/** `statusEmissao` que são resposta definitiva da origem sobre o ALVO. Nenhum é veredito de dívida. */
export const STATUS_DEFINITIVOS = Object.freeze([
  'SemDireitoCertidao', 'NaoCadastrado', 'AfericaoCancelada', 'SituacaoCadastralImpeditiva', 'DataNascimentoDiferente',
]);

const dataValida = (iso) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso ?? ''));
  if (!m) return false;
  const d = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])));
  return d.getUTCFullYear() === Number(m[1]) && d.getUTCMonth() === Number(m[2]) - 1 && d.getUTCDate() === Number(m[3]);
};

/**
 * Pedido que não passa daqui nunca chega à origem. Devolve `{id, tipo, ni, nascimento?, afericao?}` ou `{erro}`.
 * CNPJ aceita letras (CNPJ alfanumérico; a tela diz "letras e/ou números"); os dois últimos são dígitos.
 */
export const validarPedidoCertidao = (p) => {
  const id = String(p?.id ?? '');
  if (!/^[A-Za-z0-9-]{8,64}$/.test(id)) return { erro: 'id inválido' };
  const tipo = String(p?.tipo ?? '').toUpperCase();
  if (!TIPOS[tipo]) return { erro: 'tipo de certidão desconhecido' };
  const ni = String(p?.ni ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  if (tipo === 'PJ' && !/^[A-Z0-9]{12}\d{2}$/.test(ni)) return { erro: 'CNPJ precisa de 14 caracteres' };
  if (tipo === 'PF' && !/^\d{11}$/.test(ni)) return { erro: 'CPF precisa de 11 dígitos' };
  if (tipo === 'OBRA' && !/^\d{12}$/.test(ni)) return { erro: 'CNO precisa de 12 dígitos' };
  if (tipo === 'ITR' && !/^[A-Z0-9]{8}$/.test(ni)) return { erro: 'CIB precisa de 8 caracteres' };
  const pedido = { id, tipo, ni };
  if (tipo === 'PF') {
    if (!dataValida(p?.nascimento)) return { erro: 'CPF exige a data de nascimento (AAAA-MM-DD)' };
    pedido.nascimento = String(p.nascimento);
  }
  if (tipo === 'OBRA') {
    const a = String(p?.afericao ?? '').replace(/\D/g, '');
    if (a.length > 3) return { erro: 'aferição tem 3 dígitos' };
    pedido.afericao = a.padStart(3, '0');
  }
  return pedido;
};

/** `AAAA-MM-DD` → as teclas do campo da tela (`DD/MM/AAAA`, a máscara põe as barras). */
export const nascimentoParaTeclas = (iso) => {
  const [a, m, d] = String(iso).split('-');
  return `${d}${m}${a}`;
};

/**
 * Espião instalado em todo documento novo da aba (antes dos scripts da tela): guarda em `window.__rfbCert` as
 * respostas das duas portas com captcha (`validar-contribuinte`, `Emissao/verificar`) e da emissão (`Emissao`).
 * A tela usa `fetch` com URL RELATIVA (`api/consulta/...`, medido em 22/12/2026); o XHR fica coberto para o dia em que trocar.
 */
export const JS_ESPIAO = `(()=>{if(window.__rfbCertEspiao)return;window.__rfbCertEspiao=1;window.__rfbCert=[];const alvo=u=>/(^|\\/)api\\/(consulta\\/validar-contribuinte|Emissao)(\\/verificar)?([?#]|$)/i.test(String(u));const guardar=o=>{try{window.__rfbCert.push(Object.assign({ts:Date.now()},o))}catch(e){}};const f=window.fetch;if(f)window.fetch=function(i,init){const u=String((i&&i.url)||i);return f.apply(this,arguments).then(r=>{if(alvo(u))r.clone().text().then(t=>guardar({u,s:r.status,t})).catch(()=>guardar({u,s:r.status,t:""}));return r})};const O=XMLHttpRequest.prototype.open,S=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.open=function(m,u){this.__rfbU=String(u);return O.apply(this,arguments)};XMLHttpRequest.prototype.send=function(){if(alvo(this.__rfbU)){const x=this;x.addEventListener("loadend",()=>{let t="";try{t=typeof x.response==="string"?x.response:JSON.stringify(x.response)}catch(e){}guardar({u:x.__rfbU,s:x.status,t:String(t||"")})})}return S.apply(this,arguments)}})()`;

/** Resumo do que o espião viu, sem o corpo (o PDF da emissão pesa ~100 KB). */
export const JS_RESUMO_ESPIAO = '(window.__rfbCert||[]).map((r,i)=>({i,u:String(r.u).replace(/^(.*\\/)?api\\//,""),s:r.s,n:String(r.t||"").length}))';
export const jsCorpoEspiao = (i) => `String(((window.__rfbCert||[])[${Number(i)}]||{}).t||"")`;
export const JS_LIMPAR_ESPIAO = 'window.__rfbCert=[]';

/** O desafio de imagem do hCaptcha está VISÍVEL? O iframe existe escondido desde o início; só conta aberto. */
/**
 * Estado do captcha quando a tela fica em "Carregando" sem chamar a porta (23/12/2026: travou de vez,
 * 35 min, com os dois cliques pela tela). Frames do hCaptcha com posição, tamanho e visibilidade,
 * foco e visibilidade da aba. Nenhum dado do contribuinte.
 */
export const JS_ESTADO_CAPTCHA = `(()=>{const fr=[...document.querySelectorAll("iframe")].filter(f=>/hcaptcha/.test(f.src||"")).map(f=>{const r=f.getBoundingClientRect();const c=getComputedStyle(f);const p=f.parentElement?getComputedStyle(f.parentElement):null;return((f.src.match(/frame=(\\w+)/)||[])[1]||"?")+"@"+Math.round(r.x)+","+Math.round(r.y)+"/"+Math.round(r.width)+"x"+Math.round(r.height)+"/"+c.visibility+(p?"/"+p.visibility+"/"+p.opacity+"/"+p.display:"")});return "frames="+(fr.join(" ")||"nenhum")+" hcaptcha="+(typeof window.hcaptcha)+" vis="+document.visibilityState+" foco="+document.hasFocus()+" carregando="+!!document.body.innerText.match(/Carregando/)})()`;

/** Onde a área da página começa na TELA (X11): posição da janela mais as barras do Chrome. */
export const JS_ORIGEM_VIEWPORT = '(()=>{const b=Math.max(0,(window.outerWidth-window.innerWidth)/2);return{x:window.screenX+b,y:window.screenY+window.outerHeight-window.innerHeight-b,r:window.devicePixelRatio||1}})()';
/**
 * O ponteiro da TELA está mesmo sobre o ponto (x,y) da página? `:hover` só acompanha o mouse de verdade.
 * O elemento do ponto tem de estar ENTRE os `:hover`, não ser o último deles: sobre um `<label>` o
 * navegador também marca o campo do rótulo, que vem depois no documento (medido em 23/12/2026:
 * ponto=LABEL, último hover=INPUT, ponteiro certo e conferência recusando).
 */
export const jsSobPonteiro = (x, y) => `(()=>{const e=document.elementFromPoint(${Number(x)},${Number(y)});return!!e&&[...document.querySelectorAll(":hover")].includes(e)})()`;

/** Diagnóstico quando o `:hover` não confere: o que está no ponto e o que a página acha que está sob o ponteiro (sem dado do contribuinte). */
export const jsDiagnosticoPonteiro = (x, y) => `(()=>{const d=e=>e?(e.tagName+(e.id?"#"+e.id:"")+(typeof e.className==="string"&&e.className?"."+e.className.trim().split(/\\s+/).slice(0,2).join("."):"")).slice(0,60):"-";const h=[...document.querySelectorAll(":hover")];return "ponto="+d(document.elementFromPoint(${Number(x)},${Number(y)}))+" hover="+d(h[h.length-1])+" n="+h.length+" vp="+innerWidth+"x"+innerHeight+" scr="+screenX+","+screenY+" out="+outerWidth+"x"+outerHeight})()`;

/** Trajeto de mão até `para`: curva com tremor, 15 a 30 pontos inteiros, o último exatamente no destino. Puro. */
export const trajeto = (de, para, aleatorio = Math.random) => {
  const meio = { x: (de.x + para.x) / 2 + (aleatorio() - 0.5) * 160, y: (de.y + para.y) / 2 + (aleatorio() - 0.5) * 120 };
  const passos = 15 + Math.floor(aleatorio() * 16);
  const pontos = [];
  for (let i = 1; i <= passos; i++) {
    const s = i / passos, u = 1 - s, tremor = i < passos ? 3 : 0;
    pontos.push({
      x: Math.max(0, Math.round(u * u * de.x + 2 * u * s * meio.x + s * s * para.x + (aleatorio() - 0.5) * tremor)),
      y: Math.max(0, Math.round(u * u * de.y + 2 * u * s * meio.y + s * s * para.y + (aleatorio() - 0.5) * tremor)),
    });
  }
  pontos[pontos.length - 1] = { x: para.x, y: para.y };
  return pontos;
};

export const JS_DESAFIO_VISIVEL = '[...document.querySelectorAll("iframe")].some(f=>{if(!/hcaptcha/.test(f.src||"")||!/frame=challenge/.test(f.src))return false;const r=f.getBoundingClientRect();const cs=getComputedStyle(f.closest("div")||f);return r.width>100&&r.height>100&&cs.visibility!=="hidden"&&cs.opacity!=="0"})';

/** Centro do campo pelo `name`, depois de rolar sem animação; `null` quando não há. */
export const jsCampo = (nome) => `(()=>{const e=document.querySelector(${JSON.stringify(`input[name=${nome}]`)});if(!e||e.disabled)return null;e.scrollIntoView({block:"center",behavior:"instant"});const r=e.getBoundingClientRect();if(!r.width||!r.height)return null;return {x:r.x+r.width/2,y:r.y+r.height/2}})()`;
export const jsFocarELimpar = (nome) => `(()=>{const e=document.querySelector(${JSON.stringify(`input[name=${nome}]`)});if(!e)return false;e.focus();e.select&&e.select();return document.activeElement===e})()`;
export const jsValorCampo = (nome) => `String((document.querySelector(${JSON.stringify(`input[name=${nome}]`)})||{}).value||"")`;
/** Botão pelo texto ("Consultar Certidão" / "Emitir Certidão"), centro depois de rolar sem animação. */
export const jsBotao = (rotulo) => `(()=>{const b=[...document.querySelectorAll("button")].find(b=>${JSON.stringify(rotulo)}===b.innerText.trim().replace(/\\s+/g," ")&&b.getBoundingClientRect().width>0);if(!b||b.disabled)return null;b.scrollIntoView({block:"center",behavior:"instant"});const r=b.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`;

const iso = (d) => d.toISOString().slice(0, 10);

/** Janela de 12 meses (padrão da tela), sem passar do piso do acervo daquele tipo. */
export const periodoConsulta = (tipo, hoje = new Date()) => {
  const doze = new Date(Date.UTC(hoje.getUTCFullYear() - 1, hoje.getUTCMonth(), hoje.getUTCDate()));
  const desde = TIPOS[tipo].desde;
  const inicio = desde && iso(doze) < desde ? desde : iso(doze);
  return { periodoInicio: inicio, periodoFim: iso(hoje) };
};

/**
 * Lista as certidões do período e baixa a 2ª via da válida mais recente, dentro da aba. Devolve só o que serve:
 * `{http, status, codigo, mensagem, nome, certidoes:[meta], escolhida?, pdf?, viaHttp?}`. `idCertidao` é token
 * opaco da origem: repassa-se como veio, nunca se constrói.
 */
export const jsConsultar = ({ pedido, idConsulta, hoje = new Date() }) => {
  const t = TIPOS[pedido.tipo];
  const corpo = {
    ni: pedido.ni, tipoContribuinte: t.sigla, tipoContribuinteEnum: t.enumNi,
    ...(pedido.tipo === 'OBRA' ? { identificadorAfericao: pedido.afericao } : {}),
    tipoPesquisa: 'DATA_EMISSAO', ...periodoConsulta(pedido.tipo, hoje), idConsulta,
  };
  return `(async()=>{const pedir=(u,o)=>fetch(u,Object.assign({credentials:"include"},o)).then(async x=>({http:x.status,json:await x.json().catch(()=>({}))})).catch(()=>({http:0,json:{}}));
const l=await pedir(${JSON.stringify(`${BASE}api/consulta`)},{method:"POST",headers:{"Content-Type":"application/json"},body:${JSON.stringify(JSON.stringify(corpo))}});
const j=l.json||{};const certs=Array.isArray(j.certidoes)?j.certidoes:[];
const meta=certs.map(c=>({idCertidao:c.idCertidao,numeroControle:c.numeroControle,tipoCertidao:c.tipoCertidao,dataEmissao:c.dataEmissao,dataValidade:c.dataValidade,situacao:c.situacao,hasSegundaVia:c.hasSegundaVia}));
const validas=meta.filter(c=>c.situacao==="Válida").sort((a,b)=>String(b.dataEmissao).localeCompare(String(a.dataEmissao)));
const out={http:l.http,status:j.statusConsulta||null,codigo:j.codigo||null,mensagem:(j.mensagem&&j.mensagem.texto)||"",nome:j.nome||null,certidoes:meta.map(({idCertidao,...m})=>m)};
if(!validas.length)return out;const e=validas[0];out.escolhida=Object.assign({},e,{idCertidao:undefined});
const v=await pedir(${JSON.stringify(`${BASE}api/consulta/seg-via/`)}+encodeURIComponent(e.idCertidao));
out.viaHttp=v.http;out.pdf=(v.json&&v.json.pdf)||null;if(!out.pdf){out.codigo=(v.json&&v.json.codigo)||out.codigo;out.mensagem=(v.json&&v.json.mensagem&&v.json.mensagem.texto)||out.mensagem}return out})()`;
};

/** A resposta da porta (`validar-contribuinte` / `Emissao/verificar`): `{ok, idConsulta?}` ou `{ok:false, codigo, mensagem}`. */
export const interpretarPorta = (r) => {
  let j = null;
  try { j = JSON.parse(String(r?.t ?? '')); } catch { /* corpo não é JSON */ }
  if (Number(r?.s) === 200 && (j?.status === 'Sucesso' || j?.idConsulta)) return { ok: true, idConsulta: j?.idConsulta ?? null };
  const codigo = String(j?.codigo ?? (Number(r?.s) >= 500 ? 'HTTP_5XX' : `HTTP_${Number(r?.s) || 0}`));
  return { ok: false, codigo, mensagem: String(j?.mensagem?.texto ?? j?.message ?? '').slice(0, 300) };
};

/** "Não existe certidão emitida para os dados consultados" é 200 sem `Sucesso`, e NÃO é erro: é quando se emite. */
export const semCertidaoNoPeriodo = (consulta) => /n[ãa]o existe certid[ãa]o/i.test(String(consulta?.mensagem ?? ''));

/** A resposta de `POST api/Emissao`: `{pdf}`, `{definitivo, statusEmissao, mensagem}`, `{processando}` ou `{erro, codigo}`. */
export const interpretarEmissao = (r) => {
  let j = null;
  try { j = JSON.parse(String(r?.t ?? '')); } catch { /* corpo não é JSON */ }
  if (j?.pdf) return { pdf: j.pdf, statusEmissao: j.statusEmissao ?? null, mensagem: String(j?.mensagem?.texto ?? '') };
  const st = j?.statusEmissao ?? null;
  if (st === 'EmProcessamento') return { processando: true };
  if (st && STATUS_DEFINITIVOS.includes(st)) return { definitivo: true, statusEmissao: st, mensagem: String(j?.mensagem?.texto ?? '').slice(0, 300) };
  return { erro: true, codigo: String(st ?? j?.codigo ?? `HTTP_${Number(r?.s) || 0}`), mensagem: String(j?.mensagem?.texto ?? '').slice(0, 300) };
};

const lerJson = (s) => { try { return JSON.parse(String(s ?? '')); } catch { return null; } };
const falha = (codigo, mensagem, extra = {}) => ({ estado: 'FALHA', pdf: null, codigo, mensagem: mensagem ?? '', ...extra });

/**
 * Uma certidão, do formulário ao PDF. `page` é a aba PRÓPRIA (cdp-browser-ws: goto, avaliar, clicarPonto,
 * digitarTexto, bringToFront, foto). Devolve o contrato do robô antigo, que o `RfbCertidoesProvider` já lê:
 *   {estado:'SUCESSO', pdf, via:'segunda-via'|'emissao', nome, certidao:{tipoCertidao,numeroControle,dataEmissao,dataValidade,situacao}}
 *   {estado:'FALHA', codigo, mensagem, via?}
 * `codigo` é o da origem (`023`, `105`, `032`...), um `statusEmissao` definitivo, ou um nosso:
 * `DESAFIO` (desafio de imagem aberto), `SEM_RESPOSTA`, `SELETOR_AUSENTE`, `FORMA_INESPERADA`.
 * `emitirSempre` é só da ferramenta de prova (emite mesmo com certidão válida, no alvo da casa); o atendente nunca liga.
 * `tela` (x11-toque: mover, clicar, rolar, em coordenada da TELA) põe o mouse da máquina no lugar do clique do Chrome.
 */
export const emitirCertidao = async ({ page, pedido, dormir = (ms) => new Promise((r) => setTimeout(r, ms)), esperaMs = 500, hoje = () => new Date(), evidencia = async () => {}, registro = () => {}, emitirSempre = false, tela = null }) => {
  const t = TIPOS[pedido.tipo];
  const ler = (expr) => page.avaliar(expr);
  const foto = async () => { try { return page.foto ? await page.foto(null) : null; } catch { return null; } };

  /** Posição que parou de mexer (a tela rola com animação; medido: clique lido no meio da rolagem caiu no rodapé). */
  const parado = async (expr) => {
    let antes = null;
    for (let i = 0; i < 20; i++) {
      const p = await ler(expr).catch(() => null);
      if (p && antes && Math.round(p.x) === Math.round(antes.x) && Math.round(p.y) === Math.round(antes.y)) return p;
      antes = p;
      await dormir(300);
    }
    return antes;
  };

  /**
   * Mão de gente (23/12/2026): o hCaptcha passivo da porta pontua o movimento do mouse. Com o ponteiro
   * saltando direto para o botão a Receita devolveu `023` seis vezes seguidas; uma pessoa no mesmo Chrome,
   * rolando a página e levando o mouse ao botão, passou na hora. Por isso cada clique é precedido do trajeto
   * (`moverPara`) e o formulário é rolado antes de preenchido. Aba sem esses métodos clica como antes.
   */
  /**
   * Mouse da TELA (23/12/2026). Só o trajeto pelo Chrome não bastou: a tela ficou em "Carregando" sem chamar a
   * porta. O clique da pessoa entrou pelo X11 (XTEST, o caminho do x11vnc), e o do robô, pelo CDP, que o captcha
   * distingue. Com `tela`, trajeto, rodinha e clique saem pelo X11. Antes de clicar, o `:hover` da página confirma
   * que o ponteiro está no ponto; se não estiver, ou se o X11 falhar, o clique volta a ser o do Chrome.
   */
  let ponteiro = null;
  const levar = async (alvo) => {
    for (const p of trajeto(ponteiro ?? { x: alvo.x + Math.round((Math.random() - 0.5) * 600), y: alvo.y + 150 + Math.round(Math.random() * 200) }, alvo)) {
      await tela.mover(p.x, p.y);
      await dormir(10 + Math.random() * 35);
    }
    ponteiro = alvo;
  };
  const origem = async () => {
    const o = await ler(JS_ORIGEM_VIEWPORT);
    if (!o || !Number.isFinite(o.x) || !Number.isFinite(o.y)) throw new Error('origem da página ilegível');
    return { x: o.x, y: o.y, r: Number(o.r) || 1 };
  };
  const naTela = async (x, y) => {
    const o = await origem();
    const alvo = { x: Math.round((o.x + x) * o.r), y: Math.round((o.y + y) * o.r) };
    await levar(alvo);
    await dormir(150 + Math.random() * 250);
    // A página pode ainda não ter processado o último movimento (renderer atrasado com a máquina
    // carregada: o log de 23/12 mostrou o :hover no título enquanto o ponto era o campo). Insiste até
    // ~2 s, com um micro-movimento de 1 px a cada volta para gerar evento novo, e volta ao ponto exato.
    let sob = await ler(jsSobPonteiro(x, y)).catch(() => false);
    for (let i = 0; i < 6 && !sob; i++) {
      await tela.mover(alvo.x + (i % 2 ? -1 : 1), alvo.y);
      await dormir(60);
      await tela.mover(alvo.x, alvo.y);
      await dormir(250);
      sob = await ler(jsSobPonteiro(x, y)).catch(() => false);
    }
    if (!sob) {
      const diag = await ler(jsDiagnosticoPonteiro(x, y)).catch(() => '');
      registro(`certidões: ponteiro da tela fora do ponto (${alvo.x},${alvo.y}) [${String(diag).slice(0, 220)}]; clique pelo Chrome`);
      return false;
    }
    await tela.clicar(alvo.x, alvo.y);
    return true;
  };
  const mao = async (x, y) => {
    if (tela) {
      try { if (await naTela(x, y)) return; } catch (e) { registro(`certidões: mouse da tela falhou (${String(e?.message ?? e).slice(0, 80)}); clique pelo Chrome`); }
    }
    if (page.moverPara) { await page.moverPara(x, y); await dormir(150 + Math.random() * 250); }
    await page.clicarPonto(x, y);
  };
  const passear = async () => {
    if (tela) {
      try {
        const o = await origem();
        const ponto = () => ({ x: Math.round((o.x + 300 + Math.random() * 700) * o.r), y: Math.round((o.y + 150 + Math.random() * 400) * o.r) });
        await levar(ponto());
        for (let i = 0; i < 3; i++) { await tela.rolar(1); await dormir(150 + Math.random() * 250); }
        await levar(ponto());
        await tela.rolar(-2);
        await dormir(400 + Math.random() * 400);
        return;
      } catch (e) { registro(`certidões: rolagem pela tela falhou (${String(e?.message ?? e).slice(0, 80)})`); }
    }
    if (!page.moverPara || !page.rolar) return;
    await page.moverPara(300 + Math.random() * 700, 200 + Math.random() * 400);
    for (let i = 0; i < 3; i++) { await page.rolar(80 + Math.random() * 120); await dormir(150 + Math.random() * 250); }
    await page.moverPara(300 + Math.random() * 700, 150 + Math.random() * 400);
    await page.rolar(-(150 + Math.random() * 150));
    await dormir(400 + Math.random() * 400);
  };

  const preencher = async (nome, teclas) => {
    const p = await parado(jsCampo(nome));
    if (!p) return false;
    await mao(p.x, p.y);
    await dormir(300);
    await ler(jsFocarELimpar(nome)).catch(() => false);
    await page.digitarTexto(teclas);
    await dormir(400);
    return String(await ler(jsValorCampo(nome)).catch(() => '')).toUpperCase().replace(/[^A-Z0-9]/g, '') === teclas.toUpperCase();
  };

  /** Documento novo (o espião só entra em documento novo) e o formulário do tipo preenchido. */
  const abrirFormulario = async () => {
    await page.goto('about:blank').catch(() => undefined);
    await page.goto(`${BASE}#/home/${t.rota}`);
    let pronto = false;
    for (let i = 0; i < Math.ceil(60_000 / esperaMs) && !pronto; i++) {
      pronto = Boolean(await ler(jsCampo('niContribuinte')).catch(() => null));
      if (!pronto) await dormir(esperaMs);
    }
    if (!pronto) return falha('SELETOR_AUSENTE', 'o formulário da Receita não apareceu');
    await dormir(1500 + Math.random() * 1000);
    await page.bringToFront?.().catch(() => undefined);
    await passear();
    await ler(JS_LIMPAR_ESPIAO).catch(() => undefined);
    if (!await preencher('niContribuinte', pedido.ni)) return falha('FORMA_INESPERADA', 'o campo do documento não aceitou o valor');
    if (pedido.tipo === 'PF' && !await preencher('dataNascimento', nascimentoParaTeclas(pedido.nascimento))) {
      return falha('FORMA_INESPERADA', 'o campo de nascimento não aceitou o valor');
    }
    if (pedido.tipo === 'OBRA' && !await preencher('afericao', pedido.afericao)) return falha('FORMA_INESPERADA', 'o campo de aferição não aceitou o valor');
    await dormir(600 + Math.random() * 600);
    return null;
  };

  const clicarBotao = async (rotulo) => {
    const b = await parado(jsBotao(rotulo));
    if (!b) return false;
    await mao(b.x, b.y);
    return true;
  };

  /** Espera no espião uma resposta cujo caminho casa `padrao`. Desafio aberto encerra (sem solver aqui). */
  const esperarResposta = async (padrao, ms, { aceitar = () => true } = {}) => {
    const limite = Date.now() + ms;
    while (Date.now() < limite) {
      const resumo = await ler(JS_RESUMO_ESPIAO).catch(() => []);
      const achada = [...(Array.isArray(resumo) ? resumo : [])].reverse().find((r) => padrao.test(r.u));
      if (achada) {
        const r = { s: achada.s, t: await ler(jsCorpoEspiao(achada.i)).catch(() => '') };
        if (aceitar(r)) return r;
      }
      if (await ler(JS_DESAFIO_VISIVEL).catch(() => false)) {
        await evidencia('desafio', await foto());
        return { desafio: true };
      }
      await dormir(esperaMs);
    }
    return null;
  };

  // 1. A porta, pelo botão da tela.
  const f1 = await abrirFormulario();
  if (f1) return f1;
  if (!await clicarBotao('Consultar Certidão')) return falha('SELETOR_AUSENTE', 'o botão Consultar Certidão não está na tela');
  const porta = await esperarResposta(/^consulta\/validar-contribuinte/, 30_000);
  if (porta?.desafio) return falha('DESAFIO', 'a Receita abriu desafio de imagem na consulta');
  if (!porta) {
    registro(`certidões: porta sem resposta [${String(await ler(JS_ESTADO_CAPTCHA).catch(() => '')).slice(0, 400)}]`);
    await evidencia('sem-resposta', await foto());
    return falha('SEM_RESPOSTA', 'a tela não chamou a Receita');
  }
  const p1 = interpretarPorta(porta);
  if (!p1.ok || !p1.idConsulta) return falha(p1.codigo ?? 'SEM_ID', p1.mensagem, { via: 'consulta' });

  // 2. Consulta e 2ª via, por fetch da aba.
  const c = await ler(jsConsultar({ pedido, idConsulta: p1.idConsulta, hoje: hoje() }));
  registro(`certidões ${pedido.tipo}: consulta ${c?.http} ${c?.status ?? c?.codigo ?? ''} (${(c?.certidoes ?? []).length} no período)`);
  if (c?.pdf && !emitirSempre) {
    return { estado: 'SUCESSO', pdf: c.pdf, via: 'segunda-via', nome: c.nome ?? null, certidao: c.escolhida ?? null, codigo: null };
  }
  if (c?.escolhida && !emitirSempre) return falha(c.codigo ?? 'SEG_VIA', c.mensagem || 'a 2ª via da certidão válida não veio', { via: 'seg-via' });
  if (!emitirSempre && c?.status !== 'Sucesso' && !semCertidaoNoPeriodo(c)) return falha(c?.codigo ?? `HTTP_${c?.http ?? 0}`, c?.mensagem, { via: 'consulta' });

  // 3. Nenhuma válida no período: emissão nova, pelo botão da tela (que resolve o captcha do `verificar`).
  const f2 = await abrirFormulario();
  if (f2) return { ...f2, via: 'emissao' };
  if (!await clicarBotao('Emitir Certidão')) return falha('SELETOR_AUSENTE', 'o botão Emitir Certidão não está na tela', { via: 'emissao' });
  const verif = await esperarResposta(/^Emissao\/verificar/, 30_000);
  if (verif?.desafio) return falha('DESAFIO', 'a Receita abriu desafio de imagem na emissão', { via: 'emissao' });
  if (!verif) return falha('SEM_RESPOSTA', 'a tela não chamou a verificação da emissão', { via: 'emissao' });
  // `verificar` 200 sem código segue para a emissão. `{"status":"Emitida"}` (medido em 22/12/2026) é a tela
  // dizendo "Certidão Válida Encontrada": como só se chega aqui quando a consulta não listou válida, é divergência
  // da origem, e vale nova tentativa. A ferramenta de prova clica "Emitir Nova Certidão".
  const v = lerJson(verif.t);
  if (Number(verif.s) !== 200 || v?.codigo) { const p2 = interpretarPorta(verif); return falha(p2.codigo, p2.mensagem, { via: 'emissao' }); }
  if (v?.status === 'Emitida') {
    if (!emitirSempre) return falha('EMITIDA', 'a Receita diz que há certidão válida, mas a consulta não a listou', { via: 'emissao' });
    await dormir(800);
    if (!await clicarBotao('Emitir Nova Certidão')) return falha('SELETOR_AUSENTE', 'o botão Emitir Nova Certidão não está na tela', { via: 'emissao' });
  }

  // A tela repete `POST api/Emissao` a cada 5 s por 15 s; a montagem leva ~5 s (medido em 09/2026). 60 s de teto.
  const fim = await esperarResposta(/^Emissao$/, 60_000, { aceitar: (r) => !interpretarEmissao(r).processando });
  if (!fim || fim.desafio) return falha('EmProcessamento', 'a Receita não concluiu a emissão a tempo', { via: 'emissao' });
  const e = interpretarEmissao(fim);
  if (e.definitivo) return falha(e.statusEmissao, e.mensagem, { via: 'emissao', nome: c?.nome ?? null });
  if (!e.pdf) return falha(e.codigo, e.mensagem, { via: 'emissao' });

  // Tipo, número e validade da certidão recém-emitida: a resposta da emissão não diz; a consulta, sim.
  let certidao = null;
  const depois = await ler(jsConsultar({ pedido, idConsulta: p1.idConsulta, hoje: hoje() })).catch(() => null);
  if (depois?.escolhida) certidao = depois.escolhida;
  return { estado: 'SUCESSO', pdf: e.pdf, via: 'emissao', nome: c?.nome ?? depois?.nome ?? null, certidao, codigo: null };
};

/** `true` quando ainda cabe uma certidão na última hora (a origem tem limite de cadência, o `105`). */
export const freioCertidoes = (livro, agora, { porHora = 30 } = {}) =>
  (Array.isArray(livro) ? livro : []).filter((t) => agora - t < 3_600_000).length < porHora;

/** Códigos que, com a sessão do portal viva, não aparecem: sinal de sessão caída. Valem UM relogin e uma repetição. */
export const CODIGOS_DE_SESSAO = Object.freeze(['023', 'DESAFIO']);

/**
 * Um pedido do começo ao fim: freio, sessão do portal garantida (`garantir(forcar)`, a mesma do CIB) e emissão.
 * `023` ou desafio com a sessão "viva" valem um relogin forçado e UMA repetição. Nunca inventa veredito.
 */
export const atenderCertidao = async ({ pedido, garantir, emitir, livro, agora = () => Date.now(), porHora = 30 }) => {
  if (!freioCertidoes(livro, agora(), { porHora })) return falha('FREIO', 'o limite de certidões por hora foi atingido');
  livro.push(agora());
  let r = null;
  for (let volta = 1; volta <= 2; volta++) {
    const g = await garantir(volta > 1);
    if (!g?.ok) return falha('SEM_SESSAO', `sem sessão na Receita (${g?.mensagem ?? 'login recusado'})`);
    r = await emitir(pedido);
    if (r?.estado === 'SUCESSO' || !CODIGOS_DE_SESSAO.includes(r?.codigo)) return { ...r, tentativas: volta };
  }
  return { ...r, tentativas: 2 };
};
