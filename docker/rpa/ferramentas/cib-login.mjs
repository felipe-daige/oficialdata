/**
 * Login no portal da Receita "Consultar e Gerir Imóveis" (CIB), numa aba que JÁ é do atendente do CIB.
 *
 * O que a medição de 22/12/2026 mostrou (docs/provedores/receita-federal/cib.md):
 * - Sem sessão, o serviço cai em `https://servicos.receitafederal.gov.br/login/` ("Autenticação", botão
 *   "Entrar com GovBR"). O clique abre um hCaptcha de GRADE 3x3 (`.task-image`), mesmo com o gov.br vivo.
 * - Resolvido o desafio, a cadeia passa pelo gov.br. Com o gov.br vivo no perfil volta sozinha; sem ele,
 *   é o Login Único com o certificado e-CNPJ (o mesmo `entrarPeloCertificado` dos outros relogins).
 * - De volta ao serviço, a tela pode parar no login INTERNO (`#/login`, "Entrar com gov.br"), que entra
 *   sem captcha enquanto a sessão do portal (1 h, `/login/api/Usuario/tempoSessaoRestante`) estiver viva.
 *
 * O laço de rodadas do desafio repete o de `govbr-relogar-certificado.mjs` de propósito: lá ele está
 * amarrado às URLs do gov.br e serve MTE, SP, PE e PDPJ em produção. Aqui ele é do CIB e de mais ninguém.
 * O Felipe autorizou o 2Captcha neste login em 22/12/2026; o gasto tem livro e teto próprios.
 */
import { mkdir, writeFile } from 'node:fs/promises';
import { classificar, criarReloginComFreio, entrarPeloCertificado, solverPodeTentarDeNovo } from './govbr-relogar-certificado.mjs';

export const ORIGEM = 'https://servicos.receitafederal.gov.br';
export const URL_SERVICO = `${ORIGEM}/servico/consultar-gerir-imoveis/`;
const RODADAS = 6;
/** Desafios fora da grade 3x3 (clique no objeto, arrastar) que o login troca por outro, de graça, antes de desistir. */
const TROCAS = 4;
const CUSTO_RODADA_BRL = 0.02; // GridTask, o mesmo preço medido no gov.br.
const EVIDENCIA = '/estado/cib-atendente/evidencia';
/** Quantas leituras (de `esperaMs`) o botão do portal tem para aparecer depois que a URL do login chega. */
const ESPERA_BOTAO_VEZES = 20;
const dormirReal = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (m) => console.log(`[cib-login] ${new Date().toISOString()} ${m}`);

/** Expressões que vão ao navegador. Exportadas para o teste conferir que compilam e para a página falsa. */
export const JS = Object.freeze({
  url: 'location.href',
  // Mesma origem, cookie da sessão do portal. 0 quando caiu ou quando a aba não está na Receita.
  tempoSessao: "fetch('/login/api/Usuario/tempoSessaoRestante',{credentials:'include',headers:{Accept:'application/json'}}).then(r=>r.ok?r.text():'0').then(t=>Number(t)||0).catch(()=>0)",
  // O botão do portal ("Entrar com GovBR") e o do login interno ("Entrar com gov.br"): mesmo texto, caixa diferente.
  // O do portal é `<input type="submit" value="Entrar com GovBR">` (medido em 22/12/2026): sem innerText, o texto
  // está no `value`.
  botaoEntrar: '(()=>{const b=[...document.querySelectorAll("button,a,input[type=submit],input[type=button]")].find(e=>/entrar\\s+com\\s+gov\\.?br/i.test(e.innerText||e.value||"")&&e.getBoundingClientRect().width>0);if(!b)return null;b.scrollIntoView({block:"center",behavior:"instant"});const r=b.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()',
  // O iframe do desafio existe escondido desde o início; só conta VISÍVEL.
  desafio: '(()=>{const f=[...document.querySelectorAll("iframe")].find(f=>/frame=challenge/.test(f.src));if(!f)return null;const r=f.getBoundingClientRect();const p=f.closest("div");const cs=getComputedStyle(p||f);return r.width>100&&r.height>100&&cs.visibility!=="hidden"&&cs.opacity!=="0"?{x:r.x,y:r.y,w:r.width,h:r.height,src:f.src}:null})()',
});

// Dentro do iframe do hCaptcha: os 9 ladrilhos pintados e a geometria. Iguais aos do relogin do gov.br.
const JS_LADRILHOS_PRONTOS = '(async()=>{for(let k=0;k<50;k++){const t=[...document.querySelectorAll(".task-image")];const u=t.map(e=>(getComputedStyle(e.querySelector(".image")||e).backgroundImage.match(/url\\("?([^")]+)"?\\)/)||[])[1]);if(t.length===9&&u.every(x=>x&&/^https?:/.test(x))){await Promise.all(u.map(x=>{const i=new Image();i.src=x;return i.decode().catch(()=>0)}));await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));return true}await new Promise(r=>setTimeout(r,300))}return false})()';
export const JS_GEO = '(()=>{const R=e=>{if(!e)return null;const r=e.getBoundingClientRect();if(!(r.width>=1&&r.height>=1))return null;return {x:r.x,y:r.y,w:r.width,h:r.height}};return {instrucao:(document.querySelector(".prompt-text")||{}).innerText||"",grade:R(document.querySelector(".task-grid")),ref:R(document.querySelector(".challenge-example .image-wrapper")),tiles:[...document.querySelectorAll(".task-image")].map(R),avancar:R(document.querySelector(".button-submit")),novo:R(document.querySelector(".refresh.button,.refresh")),assin:[...document.querySelectorAll(".task-image .image")].map(e=>{const b=getComputedStyle(e).backgroundImage||"";return (b.match(/hcaptcha\\.com\\/([\\w-]{8,})/)||[])[1]||b.slice(-80)}).join("|")}})()';

/** Onde a aba está, pela URL. A ordem importa: `#/login` é do serviço, mas não é o serviço logado. */
export const onde = (url) => {
  const u = String(url ?? '');
  // `certificado.sso.acesso.gov.br` é o mesmo gov.br (login pelo certificado).
  if (/^https:\/\/([a-z0-9-]+\.)*sso\.acesso\.gov\.br\//.test(u)) return 'govbr';
  if (u.startsWith(`${ORIGEM}/login/`)) return 'login_portal';
  if (u.startsWith(URL_SERVICO) && /#\/login\b/.test(u)) return 'login_servico';
  if (u.startsWith(URL_SERVICO)) return 'servico';
  return 'outro';
};

/**
 * Uma rodada do desafio em grade, no iframe já achado: espera os ladrilhos, fotografa, pergunta ao
 * 2Captcha quais clicar, clica e avança. `{parado}` encerra o login; `{}` segue para a próxima rodada.
 */
export const resolverRodadaGrade = async ({ page, nav, frameAlvo, chave2c, classificarGrade, rodada, anterior, guardar, dormir }) => {
  const clicar = (x, y) => page.clicarPonto(x, y);
  const f = await nav.sessaoDeIframe(frameAlvo.targetId);
  try {
    await f.avaliar(JS_LADRILHOS_PRONTOS);
    let geo = await f.avaliar(JS_GEO);
    for (let k = 0; k < 10 && !(geo?.grade && geo.tiles?.length === 9 && geo.tiles.every(Boolean)); k++) {
      await dormir(500);
      geo = await f.avaliar(JS_GEO);
    }
    if (!geo?.grade || geo.tiles?.length !== 9 || !geo.tiles.every(Boolean)) {
      await guardar('formato', await page.foto(null));
      // Outro tipo de desafio (prova real de 22/12/2026: "clique no objeto que quebra o padrão", imagem
      // única). O solver só sabe a grade: pede outro desafio pelo botão de recarregar, sem chamar o solver.
      if (geo?.novo) {
        log(`rodada ${rodada}: desafio fora da grade (${geo?.tiles?.length ?? 0} ladrilhos); pedindo outro`);
        await clicar(frameAlvo.rect.x + geo.novo.x + geo.novo.w / 2, frameAlvo.rect.y + geo.novo.y + geo.novo.h / 2);
        await dormir(2500);
        return { trocado: true };
      }
      return { parado: `desafio de formato inesperado (${geo?.tiles?.length ?? 0} ladrilhos)` };
    }
    // Assinatura vazia (imagem sem URL legível) não prova nada: só compara quando há o que comparar.
    // Na prova real de 22/12/2026 as imagens vinham de outro endereço, toda grade dava "||||||||" e a
    // segunda rodada, com imagens novas, parecia parada.
    if (geo.assin.replace(/\|/g, '') && geo.assin === anterior.assinatura) {
      await guardar('parado', await page.foto(null));
      return { parado: 'rodada não avançou' };
    }
    anterior.assinatura = geo.assin;
    // O iframe só assume o tamanho da grade quando os ladrilhos chegam (prova real de 22/12/2026: lido antes,
    // recorte e cliques saíram 60 px à esquerda). Relê a posição agora, com a grade pronta.
    const ler = page.avaliarTolerante ?? page.avaliar;
    const agora = ler ? await ler.call(page, JS.desafio).catch(() => null) : null;
    const off = agora ?? frameAlvo.rect;
    const absol = (r) => ({ x: Math.round(off.x + r.x), y: Math.round(off.y + r.y), width: Math.round(r.w), height: Math.round(r.h) });
    const grade = await page.foto(absol(geo.grade));
    const ref = geo.ref ? await page.foto(absol(geo.ref)) : null;
    await guardar(`r${rodada}-grade`, grade);
    log(`rodada ${rodada}: "${geo.instrucao.trim()}"`);
    let cliques;
    try { cliques = await classificarGrade(chave2c, grade, geo.instrucao.trim(), ref); } catch (e) {
      if (!solverPodeTentarDeNovo(e) || !geo.novo) throw e;
      log(`rodada ${rodada}: solver não resolveu (${e.message}); pedindo outro desafio`);
      await clicar(off.x + geo.novo.x + geo.novo.w / 2, off.y + geo.novo.y + geo.novo.h / 2);
      await dormir(2500);
      return {};
    }
    for (const n of cliques) {
      const t = geo.tiles[n - 1];
      await clicar(off.x + t.x + t.w / 2 + (Math.random() * 10 - 5), off.y + t.y + t.h / 2 + (Math.random() * 10 - 5));
      await dormir(250 + Math.random() * 300);
    }
    await dormir(400);
    await clicar(off.x + geo.avancar.x + geo.avancar.w / 2, off.y + geo.avancar.y + geo.avancar.h / 2);
    await dormir(2500);
    return {};
  } catch (e) {
    // A página trocou no meio da leitura: costuma ser o desafio aceito. Quem chama relê a URL.
    if (!/teto|ws|Cannot find context|Target closed|Execution context|Expressão CDP|ALVO_AUSENTE/i.test(e.message)) throw e;
    log(`rodada ${rodada}: a aba trocou de página no meio da leitura (${e.message})`);
    return {};
  } finally {
    await f.soltar?.();
  }
};

/**
 * Lê o botão "Entrar com gov.br" só quando a posição para: a página do serviço encolhe o cabeçalho ao rolar, e a
 * posição lida no meio disso mandava o clique para fora do botão (prova real de 22/12/2026, 406 → 377 px).
 */
export const lerBotaoParado = async ({ ler, dormir, esperaMs, vezes }) => {
  let anterior = null;
  for (let i = 0; i < vezes; i++) {
    const b = await ler(JS.botaoEntrar).catch(() => null);
    if (b && anterior && Math.round(b.x) === Math.round(anterior.x) && Math.round(b.y) === Math.round(anterior.y)) return b;
    anterior = b;
    if (i < vezes - 1) await dormir(esperaMs);
  }
  return null;
};

/**
 * Login INTERNO do serviço (`#/login`, "Entrar com gov.br"): sem captcha e sem custo enquanto a sessão do
 * portal vive. Fica fora do freio de propósito, para uma recarga da aba não gastar a vaga do login pago.
 */
export const entrarNoServico = async ({ page, dormir = dormirReal, esperaMs = 1000 }) => {
  const ler = (e) => (page.avaliarTolerante ?? page.avaliar).call(page, e);
  const botao = await lerBotaoParado({ ler, dormir, esperaMs, vezes: 12 });
  if (!botao) return { ok: false, motivo: 'portal', detalhe: 'login interno do serviço sem o botão "Entrar com gov.br"' };
  await page.clicarPonto(botao.x, botao.y);
  for (let i = 0; i < 20; i++) {
    if (onde(String(await ler(JS.url).catch(() => ''))) === 'servico') return { ok: true, motivo: null, detalhe: null };
    await dormir(esperaMs);
  }
  return { ok: false, motivo: 'portal', detalhe: 'o login interno do serviço não entrou' };
};

/**
 * Um login completo, sem freio (quem chama é `criarLoginCib`). Devolve
 * `{ok, motivo: null|'captcha'|'certificado'|'portal', detalhe, rodadas, custoEstimadoBrl}`.
 */
export const entrarNoPortalUmaVez = async ({
  page, nav = page, chave2c, classificarGrade = classificar, entrarGovbr = entrarPeloCertificado,
  resolverRodada = resolverRodadaGrade, dormir = dormirReal, esperaMs = 1000, evidencia = EVIDENCIA,
}) => {
  // `rodadas` conta só as que chamaram o solver (as que custam); `trocas`, os desafios trocados de graça.
  const r = { ok: false, motivo: null, detalhe: null, rodadas: 0, trocas: 0, custoEstimadoBrl: 0 };
  const ler = (e) => (page.avaliarTolerante ?? page.avaliar).call(page, e);
  let url = '';
  const urlAgora = async () => { url = String(await ler(JS.url).catch(() => url)); return url; };
  const esperar = async (cond, vezes) => {
    for (let i = 0; i < vezes; i++) { if (cond(onde(await urlAgora()))) return true; await dormir(esperaMs); }
    return cond(onde(await urlAgora()));
  };
  await mkdir(evidencia, { recursive: true }).catch(() => undefined);
  const guardar = async (nome, b64) => (b64 ? writeFile(`${evidencia}/${Date.now()}-${nome}.png`, Buffer.from(b64, 'base64')).catch(() => undefined) : undefined);
  const falha = (motivo, detalhe) => Object.assign(r, { ok: false, motivo, detalhe });
  const custo = (extra = 0) => { r.custoEstimadoBrl = Number((r.rodadas * CUSTO_RODADA_BRL + extra).toFixed(2)); };
  let custoGovbr = 0;

  if (onde(await urlAgora()) === 'outro') await page.goto(URL_SERVICO).catch(() => undefined);
  if (!await esperar((o) => o !== 'outro', 30)) return falha('portal', `a aba não chegou à Receita (${url.slice(0, 90)})`);

  if (onde(url) === 'login_portal') {
    // A URL do login chega antes da tela: o Angular desenha o botão segundos depois (prova real de
    // 22/12/2026, perfil novo: o robô leu cedo demais e desistiu com 0 rodadas).
    const botao = await lerBotaoParado({ ler, dormir, esperaMs, vezes: ESPERA_BOTAO_VEZES });
    if (!botao) {
      await guardar('sem-botao', await page.foto(null).catch(() => ''));
      return falha('portal', 'login do portal sem o botão "Entrar com GovBR"');
    }
    await page.bringToFront?.().catch(() => undefined);
    await page.clicarPonto(botao.x, botao.y);
    const anterior = { assinatura: '' };
    for (let rodada = 1; r.rodadas < RODADAS; rodada++) {
      let frameAlvo = null;
      for (let i = 0; i < 20 && !frameAlvo; i++) {
        if (onde(await urlAgora()) !== 'login_portal') break;
        let vis = await ler(JS.desafio).catch(() => null);
        // O iframe muda de tamanho quando o desafio troca (imagem única 520 px, grade 400 px; prova real de
        // 22/12/2026): posição lida no meio disso desloca o recorte e todos os cliques. Só vale se repetir.
        if (vis) {
          await dormir(esperaMs);
          const de_novo = await ler(JS.desafio).catch(() => null);
          if (!de_novo || ['x', 'y', 'w', 'h'].some((k) => Math.round(de_novo[k]) !== Math.round(vis[k]))) vis = null;
        }
        if (vis) {
          // Casar pelo `src` (o hCaptcha põe `id` único nele), nunca o primeiro iframe de desafio do navegador.
          const idDe = (u) => (String(u).match(/[#&?]id=([\w-]+)/) || [])[1] || null;
          const iframes = (await nav.alvos()).filter((t) => t.type === 'iframe' && /frame=challenge/.test(t.url));
          const candidato = iframes.find((t) => t.url === vis.src) ?? (idDe(vis.src) && iframes.find((t) => idDe(t.url) === idDe(vis.src)));
          if (candidato) frameAlvo = { ...candidato, rect: vis };
        }
        if (!frameAlvo) await dormir(esperaMs);
      }
      if (onde(url) !== 'login_portal') break;
      if (!frameAlvo) { await guardar('sem-desafio', await page.foto(null).catch(() => '')); return falha('captcha', 'nenhum desafio visível e ainda no login do portal'); }
      r.rodadas++;
      custo();
      const rodadaR = await resolverRodada({ page, nav, frameAlvo, chave2c, classificarGrade, rodada, anterior, guardar, dormir });
      if (rodadaR.trocado) {
        r.rodadas--;
        custo();
        if (++r.trocas > TROCAS) return falha('captcha', `só vieram desafios fora da grade (${r.trocas} trocas)`);
      }
      if (rodadaR.parado) return falha('captcha', rodadaR.parado);
    }
    if (!await esperar((o) => o !== 'login_portal', 20)) return falha('captcha', `o portal não liberou depois de ${r.rodadas} rodadas`);
  }

  // gov.br: vivo no perfil, volta sozinho; senão, Login Único pelo certificado.
  if (onde(url) === 'govbr' && !await esperar((o) => o !== 'govbr', 8)) {
    const g = await entrarGovbr({ page, nav, chave2c });
    custoGovbr = Number(g.custoEstimadoBrl) || 0;
    custo(custoGovbr);
    if (!g.ok) return falha('certificado', g.motivo ?? 'gov.br não liberou');
  }
  if (!await esperar((o) => o === 'servico' || o === 'login_servico', 30)) return falha('portal', `a cadeia não voltou ao serviço (${url.slice(0, 90)})`);

  if (onde(url) === 'login_servico') {
    const s = await entrarNoServico({ page, dormir, esperaMs });
    if (!s.ok) return falha(s.motivo, s.detalhe);
  }
  if (!(Number(await ler(JS.tempoSessao).catch(() => 0)) > 0)) return falha('portal', 'a sessão do portal não confirmou');
  custo(custoGovbr);
  return Object.assign(r, { ok: true, motivo: null, detalhe: null });
};

/**
 * Login com freio e livro PRÓPRIOS (`<dir>/relogin-livro.jsonl`, grupo `cib`): nunca o livro do gov.br,
 * cujo teto mensal é dividido por MTE, SP e PE. Devolve `(page, nav) => resultado`; freio vira `motivo: 'freio'`.
 */
export const criarLoginCib = ({
  dir, chave2c, porDia = 12, tetoBrl = 20, intervaloMin = 10, agora = () => Date.now(), entrarUmaVez = entrarNoPortalUmaVez, ...injetar
}) => {
  const relogin = criarReloginComFreio({
    dir, chave2c, grupo: 'cib', reservaBrl: 2 * RODADAS * CUSTO_RODADA_BRL, tetoBrl, porDia, intervaloMin, agora,
    entrar: (a) => entrarUmaVez({ ...a, ...injetar }),
  });
  return async (page, nav = page) => {
    const r = await relogin(page, 'cib', nav);
    return /^FREIO_/.test(String(r.motivo ?? '')) ? { ...r, motivo: 'freio', detalhe: r.motivo } : r;
  };
};
