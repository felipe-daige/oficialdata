/**
 * Relogin do gov.br pelo e-CNPJ, com o desafio resolvido na própria aba — FERRAMENTA DE TESTE,
 * invocada à mão. Nada no sistema a chama.
 *
 * ## Por que existe, e o que ela NÃO é
 *
 * `govbr-relogar.mjs` continua recusando tudo (`AGUARDANDO_INTERVENCAO_HUMANA`) e é ele que o
 * `govbr-manter.mjs` conhece. Este arquivo é separado de propósito: o caminho automático de
 * produção segue fechado, e nenhum import liga os dois. Quem roda isto digita o comando.
 *
 * Autorização: Felipe liberou o teste em 05/11/2026 ("vai"), revisando a política de 20/10/2026
 * que proibia terceirizar desafio de autenticação do gov.br. A revisão é explícita e datada para
 * que a próxima sessão não leia o docblock antigo de `govbr-relogar.mjs` e desfaça isto achando que
 * corrige um desvio. O que mudou de fato desde 20/10: medimos que o teto é FIXO e conta do login
 * (4 medições em 05/11), logo não existe truque de atividade que evite o relogin.
 *
 * ## A tese: o solver não autentica, ele só OLHA
 *
 * O 2Captcha recebe a imagem da grade e devolve quais ladrilhos clicar (`GridTask`). **Quem clica e
 * quem recebe o token é esta aba**, no Chrome real, com mouse de verdade (`Input.dispatchMouseEvent`).
 * Nenhuma credencial sai da máquina: o certificado é escolhido pelo próprio Chrome, pela política
 * `AutoSelectCertificateForUrls` (`/etc/opt/chrome/policies/managed/oficialdata-a1.json`, filtro
 * `ISSUER CN = Autoridade Certificadora SERPRORFBv5`). É a mesma tese do navegador honesto que fez a
 * CND Federal passar onde o stealth falhava.
 *
 * Medido na versão anterior (05/10/2026): o Login Único **aceitou em 2 e em 4 rodadas**, ~R$ 0,02 de
 * grade cada — R$ 0,04 a R$ 0,08 por relogin. Em agosto o mesmo desafio era recusado
 * (`ERL0033800`); a diferença foi o navegador honesto, não a técnica.
 *
 * ## 🔴 O que mudou e obrigou o porte
 *
 * A versão de outubro achava o iframe do desafio por `GET http://127.0.0.1:PORTA/json/list`. Essa
 * API **só existe com `--remote-debugging-port`**, e os Chromes que o gov.br aceita logar não têm a
 * flag (medido em 04/11: com a flag o login humano é recusado com `ERL0000900`). Aqui a listagem vem
 * de `alvos()` e a sessão do iframe de `sessaoDeIframe()`, as duas pela conexão consentida que já
 * está aberta — cada conexão nova custaria um clique humano em "Permitir".
 *
 * ## Uso
 *
 *   TWOCAPTCHA_KEY=... node govbr-relogar-certificado.mjs \
 *     --perfil /estado/chromes/govbr-recuperacao/perfil --alvo jucees --autorizado
 *
 * Sem `--autorizado` não gasta nada: faz a vistoria (navegador, perfil, alvo, certificado) e sai.
 * Saída: uma linha JSON `{ ok, alvo, rodadas, custoEstimadoBrl, onde, motivo }`. Fecha a aba que abriu.
 */
import { mkdir, writeFile } from 'node:fs/promises';
import { conectarPorPerfil } from './cdp-browser-ws.mjs';

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (m) => console.log(`[relogar-cert] ${new Date().toISOString()} ${m}`);
const arg = (n, d = null) => { const i = process.argv.indexOf(`--${n}`); return i > 0 ? process.argv[i + 1] : d; };
const tem = (n) => process.argv.includes(`--${n}`);

/** Entradas que caem no Login Único quando a sessão morre. `jucees`/`jucese` são as medidas em
 *  05/10/2026. `mte` entra porque é o ÚNICO destes com fonte consumidora em produção
 *  (`mte_certidao_debitos`, sem fallback) — e foi ele que exigiu login humano em 05/11/2026. */
const ENTRADAS = {
  jucees: 'https://www.simplifica.es.gov.br/certidao-online/login',
  jucese: 'https://www.agiliza.se.gov.br/certidao-online/login',
  mte: 'https://eprocesso.sit.trabalho.gov.br/Certidao/Emitir',
};
const MAXIMO_RODADAS = 6;
const CUSTO_RODADA_BRL = 0.02; // GridTask de hCaptcha, preço medido em 05/10/2026.
const EVIDENCIA = '/estado/govbr-manter/relogin';

export const RELOGAVEIS = Object.freeze(Object.keys(ENTRADAS));

/** O 2Captcha só CLASSIFICA a grade: devolve os índices 1..9 a clicar. Não recebe credencial,
 *  não vê o certificado e não toca no token — quem clica é a aba. */
export const classificar = async (chave2c, gradeB64, instrucao, referenciaB64, buscar = fetch) => {
  const task = { type: 'GridTask', body: gradeB64, rows: 3, columns: 3, comment: instrucao };
  if (referenciaB64) task.imgInstructions = referenciaB64;
  const r = await (await buscar('https://api.2captcha.com/createTask', {
    method: 'POST', headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ clientKey: chave2c, task }), signal: AbortSignal.timeout(30000),
  })).json();
  if (r.errorId) throw new Error(`2captcha createTask ${r.errorCode}`);
  const limite = Date.now() + 90000;
  while (Date.now() < limite) {
    await dormir(2000);
    const s = await (await buscar('https://api.2captcha.com/getTaskResult', {
      method: 'POST', headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ clientKey: chave2c, taskId: r.taskId }), signal: AbortSignal.timeout(30000),
    })).json();
    if (s.errorId) throw new Error(`2captcha ${s.errorCode}`);
    if (s.status === 'ready') return (s.solution?.click ?? []).map(Number).filter((n) => n >= 1 && n <= 9);
  }
  throw new Error('2captcha sem resposta em 90 s');
};

/** Vistoria sem gastar: diz se as condições do relogin estão de pé. Separada para poder rodar
 *  antes de autorizar gasto, e para ser testável sem Chrome nem rede. */
export const vistoriar = ({ alvo, perfil, chave2c }) => {
  const faltas = [];
  if (!ENTRADAS[alvo]) faltas.push(`alvo sem relogin: ${alvo} (há ${RELOGAVEIS.join(', ')})`);
  if (!perfil) faltas.push('--perfil ausente: a conexão é pelo DevToolsActivePort do perfil, nunca por porta');
  if (!chave2c) faltas.push('TWOCAPTCHA_KEY ausente');
  return { pronto: faltas.length === 0, faltas, entrada: ENTRADAS[alvo] ?? null };
};

export const relogar = async ({
  perfil, alvo = 'jucees', chave2c = process.env.TWOCAPTCHA_KEY, autorizado = false,
}) => {
  const vistoria = vistoriar({ alvo, perfil, chave2c });
  if (!vistoria.pronto) throw new Error(vistoria.faltas.join(' · '));
  // 🔴 Gasto é explícito. Sem a flag a ferramenta não chama o solver, porque a autorização de
  // 31/10/2026 (solver abaixo de ~R$ 0,24/ato) NÃO dispensa OK por chamada em ato real.
  if (!autorizado) return { ok: false, alvo, rodadas: 0, custoEstimadoBrl: 0, onde: null, motivo: 'SEM_AUTORIZACAO_DE_GASTO: rode com --autorizado' };
  await mkdir(EVIDENCIA, { recursive: true });

  const nav = await conectarPorPerfil({ perfil });
  const page = await nav.newPage();
  const resultado = { ok: false, alvo, rodadas: 0, custoEstimadoBrl: 0, onde: null, motivo: null };

  const clicar = (x, y) => page.clicarPonto(x, y);
  const print = (clip) => page.foto(clip ?? null);
  const guardar = async (nome, b64) => writeFile(`${EVIDENCIA}/${Date.now()}-${nome}.png`, Buffer.from(b64, 'base64')).catch(() => undefined);

  try {
    log(`abrindo ${vistoria.entrada}`);
    await page.goto(vistoria.entrada).catch(() => undefined);

    // 1) Esperar a cadeia cair no Login Único (ou já voltar autenticada, se o gov.br estiver vivo).
    let url = '';
    for (let i = 0; i < 30; i++) {
      await dormir(2000);
      url = page.url();
      if (/sso\.acesso\.gov\.br\/login/.test(url) && await page.avaliar('!!document.querySelector("#login-certificate")')) break;
      if (/^https:\/\//.test(url) && !/acesso\.gov\.br|\/login/.test(url)) {
        resultado.ok = true; resultado.motivo = 'gov.br ainda vivo — SSO fechou sem desafio'; break;
      }
    }
    if (resultado.ok) return resultado;
    if (!/sso\.acesso\.gov\.br\/login/.test(url)) { resultado.motivo = `não chegou ao Login Único (${url.slice(0, 90)})`; return resultado; }

    // 2) Clique REAL no botão do certificado. O Chrome escolhe o e-CNPJ pela política managed.
    const caixa = await page.avaliar('(()=>{const r=document.querySelector("#login-certificate").getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()');
    log(`clicando "Seu certificado digital" em ${Math.round(caixa.x)},${Math.round(caixa.y)}`);
    await clicar(caixa.x, caixa.y);

    // 3) Rodadas do desafio.
    let assinaturaAnterior = '';
    for (let rodada = 1; rodada <= MAXIMO_RODADAS; rodada++) {
      let frameAlvo = null;
      for (let i = 0; i < 20 && !frameAlvo; i++) {
        await dormir(1000);
        url = page.url();
        if (!/acesso\.gov\.br/.test(url)) break;
        // Era `/json/list`: 404 em Chrome sem a porta de automação. Agora pela conexão consentida.
        const candidato = (await nav.alvos()).find((t) => t.type === 'iframe' && /frame=challenge/.test(t.url));
        if (candidato) {
          // O iframe existe desde o início, escondido; só conta se estiver VISÍVEL na página.
          const vis = await page.avaliar('(()=>{const f=[...document.querySelectorAll("iframe")].find(f=>/frame=challenge/.test(f.src));if(!f)return null;const r=f.getBoundingClientRect();const p=f.closest("div");const cs=getComputedStyle(p||f);return r.width>100&&r.height>100&&cs.visibility!=="hidden"&&cs.opacity!=="0"?{x:r.x,y:r.y,w:r.width,h:r.height}:null})()').catch(() => null);
          if (vis) frameAlvo = { ...candidato, rect: vis };
        }
      }
      if (!/acesso\.gov\.br/.test(url)) break;
      if (!frameAlvo) {
        const erro = await page.avaliar('document.body.innerText.match(/ERL\\d+[^\\n]*|Captcha[^\\n]*/i)?.[0]||""').catch(() => '');
        resultado.motivo = `nenhum desafio visível e ainda no gov.br${erro ? `: ${erro}` : ''}`;
        await guardar('sem-desafio', await print());
        return resultado;
      }

      const f = await nav.sessaoDeIframe(frameAlvo.targetId);
      try {
        // 🔴 Depois do "Avançar" a página pode já estar navegando (login aceito): avaliar no iframe
        // morto estoura o teto. Isso é o desfecho FELIZ — sai do laço e lê onde a aba parou.
        // Esperar os 9 ladrilhos PINTADOS (decode), como em src/jucer/desafio.js.
        await f.avaliar(`(async()=>{for(let k=0;k<50;k++){const t=[...document.querySelectorAll(".task-image")];const u=t.map(e=>(getComputedStyle(e.querySelector(".image")||e).backgroundImage.match(/url\\("?([^")]+)"?\\)/)||[])[1]);if(t.length===9&&u.every(x=>x&&/^https?:/.test(x))){await Promise.all(u.map(x=>{const i=new Image();i.src=x;return i.decode().catch(()=>0)}));await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));return true}await new Promise(r=>setTimeout(r,300))}return false})()`);
        const geo = await f.avaliar(`(()=>{const R=e=>{if(!e)return null;const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height}};return {instrucao:(document.querySelector(".prompt-text")||{}).innerText||"",grade:R(document.querySelector(".task-grid")),ref:R(document.querySelector(".challenge-example .image-wrapper")),tiles:[...document.querySelectorAll(".task-image")].map(R),avancar:R(document.querySelector(".button-submit")),assin:[...document.querySelectorAll(".task-image .image")].map(e=>(getComputedStyle(e).backgroundImage.match(/imgs\\.hcaptcha\\.com\\/([\\w-]{8,})/)||[])[1]||"").join("|")}})()`);
        if (!geo?.grade || geo.tiles?.length !== 9) { resultado.motivo = `desafio de formato inesperado (${geo?.tiles?.length ?? 0} ladrilhos)`; await guardar('formato', await print()); return resultado; }
        if (geo.assin === assinaturaAnterior) { resultado.motivo = 'rodada não avançou'; await guardar('parado', await print()); return resultado; }
        assinaturaAnterior = geo.assin;
        resultado.rodadas = rodada;
        resultado.custoEstimadoBrl = Number((rodada * CUSTO_RODADA_BRL).toFixed(2));

        const off = frameAlvo.rect;
        const absol = (r) => ({ x: Math.round(off.x + r.x), y: Math.round(off.y + r.y), width: Math.round(r.w), height: Math.round(r.h) });
        const grade = await print(absol(geo.grade));
        const ref = geo.ref ? await print(absol(geo.ref)) : null;
        await guardar(`r${rodada}-grade`, grade);
        log(`rodada ${rodada}: "${geo.instrucao.trim()}" (grade ${Math.round(grade.length * 0.75 / 1024)} kB)`);
        const cliques = await classificar(chave2c, grade, geo.instrucao.trim(), ref);
        log(`rodada ${rodada}: clicar ${JSON.stringify(cliques)}`);
        for (const n of cliques) {
          const t = geo.tiles[n - 1];
          await clicar(off.x + t.x + t.w / 2 + (Math.random() * 10 - 5), off.y + t.y + t.h / 2 + (Math.random() * 10 - 5));
          await dormir(250 + Math.random() * 300);
        }
        await dormir(400);
        await clicar(off.x + geo.avancar.x + geo.avancar.w / 2, off.y + geo.avancar.y + geo.avancar.h / 2);
        await dormir(2500);
      } catch (e) {
        if (!/teto|ws|Cannot find context|Target closed|Execution context|Expressão CDP/.test(e.message)) throw e;
        log(`rodada ${rodada}: a aba trocou de página no meio da leitura (${e.message})`);
        await dormir(3000);
        url = page.url();
        if (!/acesso\.gov\.br/.test(url)) break;
      } finally {
        await f.soltar();
      }
    }

    // 4) Desfecho: esperar a cadeia voltar ao alvo.
    for (let i = 0; i < 20; i++) {
      url = page.url();
      if (!/acesso\.gov\.br/.test(url)) break;
      await dormir(1500);
    }
    resultado.onde = url.replace(/\?.*$/, '');
    if (/acesso\.gov\.br/.test(url)) {
      const erro = await page.avaliar('document.body.innerText.match(/ERL\\d+[^\\n]*|Captcha[^\\n]*/i)?.[0]||""').catch(() => '');
      resultado.motivo = `gov.br não liberou${erro ? `: ${erro}` : ''}`;
      await guardar('fim-govbr', await print());
    } else {
      resultado.ok = true;
      resultado.motivo = 'Login Único aceitou; cadeia voltou ao alvo';
    }
    return resultado;
  } finally {
    resultado.onde ??= (page.url() ?? '').replace(/\?.*$/, '');
    await page.close().catch(() => undefined);
    await nav.disconnect().catch(() => undefined);
  }
};

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto) {
  const perfil = arg('perfil');
  const alvo = arg('alvo', 'jucees');
  const autorizado = tem('autorizado');
  const vistoria = vistoriar({ alvo, perfil, chave2c: process.env.TWOCAPTCHA_KEY });
  if (!vistoria.pronto) {
    console.log(JSON.stringify({ ok: false, motivo: vistoria.faltas.join(' · ') }));
    process.exit(1);
  }
  relogar({ perfil, alvo, autorizado })
    .then((r) => { console.log(JSON.stringify(r)); process.exit(r.ok ? 0 : 2); })
    .catch((e) => { console.log(JSON.stringify({ ok: false, motivo: e.message })); process.exit(1); });
}
