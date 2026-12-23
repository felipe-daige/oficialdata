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
import { appendFile, mkdir, readFile, writeFile } from 'node:fs/promises';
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
  // Segunda sessão PDPJ (Chrome :97, perfil pdpj-reserva), 19/11/2026.
  pdpjprocessos: 'https://portaldeservicos.pdpj.jus.br/',
};
const MAXIMO_RODADAS = 6;
const CUSTO_RODADA_BRL = 0.02; // GridTask de hCaptcha, preço medido em 05/10/2026.
const EVIDENCIA = '/estado/govbr-manter/relogin';

export const RELOGAVEIS = Object.freeze(Object.keys(ENTRADAS));

/**
 * Resposta do 2Captcha que não é JSON (página de erro HTML, medida em 07/12/2026 no relogin do CCC e do JUCEMG): vira
 * `ERROR_RESPOSTA_INVALIDA`, que a rodada trata como "não resolveu" e pede outro desafio, em vez do erro de leitura cru
 * derrubar o login inteiro.
 */
const lerResposta = async (resposta) => {
  try { return await resposta.json(); } catch { throw new Error(`2captcha ERROR_RESPOSTA_INVALIDA (HTTP ${resposta?.status ?? '?'})`); }
};

/** Falha do solver que pede outro desafio em vez de encerrar o relogin. */
export const solverPodeTentarDeNovo = (erro) => /UNSOLVABLE|RESPOSTA_INVALIDA/.test(String(erro?.message ?? ''));

/** O 2Captcha só CLASSIFICA a grade: devolve os índices 1..9 a clicar. Não recebe credencial,
 *  não vê o certificado e não toca no token — quem clica é a aba. */
export const classificar = async (chave2c, gradeB64, instrucao, referenciaB64, buscar = fetch) => {
  const task = { type: 'GridTask', body: gradeB64, rows: 3, columns: 3, comment: instrucao };
  if (referenciaB64) task.imgInstructions = referenciaB64;
  const r = await lerResposta(await buscar('https://api.2captcha.com/createTask', {
    method: 'POST', headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ clientKey: chave2c, task }), signal: AbortSignal.timeout(30000),
  }));
  if (r.errorId) throw new Error(`2captcha createTask ${r.errorCode}`);
  const limite = Date.now() + 90000;
  while (Date.now() < limite) {
    await dormir(2000);
    // Uma consulta ilegível no meio da espera não perde a tarefa já paga: a próxima consulta tenta de novo.
    const s = await lerResposta(await buscar('https://api.2captcha.com/getTaskResult', {
      method: 'POST', headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ clientKey: chave2c, taskId: r.taskId }), signal: AbortSignal.timeout(30000),
    })).catch((e) => (solverPodeTentarDeNovo(e) ? { status: 'processing' } : Promise.reject(e)));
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
  try {
    log(`abrindo ${vistoria.entrada}`);
    await page.goto(vistoria.entrada).catch(() => undefined);
    // Esperar a cadeia cair no Login Único (ou já voltar autenticada, se o gov.br estiver vivo).
    let url = '';
    for (let i = 0; i < 30; i++) {
      await dormir(2000);
      url = await page.lerUrl().catch(() => url);
      if (/sso\.acesso\.gov\.br\/login/.test(url)) break;
      if (/^https:\/\//.test(url) && !/acesso\.gov\.br|\/login/.test(url)) {
        resultado.ok = true; resultado.motivo = 'gov.br ainda vivo — SSO fechou sem desafio'; break;
      }
    }
    if (resultado.ok) return resultado;
    return Object.assign(resultado, await entrarPeloCertificado({ page, nav, chave2c }));
  } finally {
    resultado.onde ??= (page.url() ?? '').replace(/\?.*$/, '');
    await page.close().catch(() => undefined);
    await nav.disconnect().catch(() => undefined);
  }
};

/**
 * O relogin em si, numa aba que JÁ ESTÁ na tela do Login Único: clica "Seu certificado digital"
 * (o Chrome escolhe o e-CNPJ pela política managed), resolve as rodadas do desafio na própria aba
 * e espera a cadeia sair do gov.br. Não abre conexão nem aba: quem chama é dono das duas.
 *
 * Separado de `relogar()` em 17/11/2026 para o keep-alive poder chamá-lo DENTRO da lease dele,
 * pela conexão que já tem — é o que tira o humano do relogin (pedido do Felipe naquele dia).
 *
 * `page` precisa de `clicarPonto`, `foto` e `avaliar` (ou `avaliarTolerante`, da lease);
 * `nav` de `alvos` e `sessaoDeIframe` — na lease a própria `page` traz os dois.
 */
/**
 * Resposta do captcha recusada pelo gov.br ("Captcha. Tente novamente", FERL0010000) não encerra o
 * relogin: a tela volta ao Login Único com o botão do certificado, e uma nova volta usa as rodadas que
 * sobraram da MESMA reserva do freio (20/11/2026: o solver errou e o MTE esperaria 30 min à toa).
 */
export const RECUSA_DO_CAPTCHA = /Captcha\. Tente novamente|FERL0010000/i;
export const entrarPeloCertificado = async ({ rodadasMax = MAXIMO_RODADAS, entrarUmaVez = entrarPeloCertificadoUmaVez, ...resto }) => {
  let total = { ok: false, rodadas: 0, custoEstimadoBrl: 0, onde: null, motivo: null };
  for (let volta = 1; volta <= 3; volta++) {
    const restantes = rodadasMax - total.rodadas;
    if (restantes < 1) break;
    const r = await entrarUmaVez({ ...resto, rodadasMax: restantes });
    total = { ...r, rodadas: total.rodadas + r.rodadas,
      custoEstimadoBrl: Number((total.custoEstimadoBrl + (r.custoEstimadoBrl ?? 0)).toFixed(2)) };
    if (r.ok || !RECUSA_DO_CAPTCHA.test(r.motivo ?? '')) break;
    log(`gov.br recusou a resposta do captcha (volta ${volta}); tentando de novo com ${rodadasMax - total.rodadas} rodadas`);
  }
  return total;
};

const entrarPeloCertificadoUmaVez = async ({
  page, nav = page, chave2c, rodadasMax = MAXIMO_RODADAS, classificarGrade = classificar, evidencia = EVIDENCIA,
}) => {
  const resultado = { ok: false, rodadas: 0, custoEstimadoBrl: 0, onde: null, motivo: null };
  // Leitura durante redirecionamento falha por natureza; na lease, a variante tolerante não a envenena.
  const ler = (expressao) => (page.avaliarTolerante ?? page.avaliar).call(page, expressao);
  // 🔴 `page.url()` é cache do último `goto`: depois de um clique só `location.href` diz onde a aba está.
  let url = '';
  const urlAgora = async () => { url = String(await ler('location.href').catch(() => url)); return url; };
  const clicar = (x, y) => page.clicarPonto(x, y);
  const print = (clip) => page.foto(clip ?? null);
  await mkdir(evidencia, { recursive: true }).catch(() => undefined);
  const guardar = async (nome, b64) => writeFile(`${evidencia}/${Date.now()}-${nome}.png`, Buffer.from(b64, 'base64')).catch(() => undefined);
  const erroNaTela = () => ler('document.body.innerText.match(/ERL\\d+[^\\n]*|Captcha[^\\n]*/i)?.[0]||""').catch(() => '');

  try {
    await urlAgora();
    if (!/sso\.acesso\.gov\.br\/login/.test(url) || !await ler('!!document.querySelector("#login-certificate")').catch(() => false)) {
      resultado.motivo = `não está no Login Único com a opção de certificado (${url.slice(0, 90)})`;
      return resultado;
    }

    // 🔴 Aba em segundo plano não reage ao clique (17/11/2026: 5 tentativas no keep-alive, tela de
    // login intacta; a mesma função em aba nova do TJTO entrou). Trazer para frente e conferir.
    await page.bringToFront?.().catch(() => undefined);
    let visivel = '';
    for (let i = 0; i < 10 && visivel !== 'visible'; i++) {
      visivel = String(await ler('document.visibilityState').catch(() => ''));
      if (visivel !== 'visible') await dormir(300);
    }
    log(`aba ${visivel || 'sem leitura'} antes do clique`);

    // Clique REAL no botão do certificado. O Chrome escolhe o e-CNPJ pela política managed.
    const caixa = await ler('(()=>{const e=document.querySelector("#login-certificate");e.scrollIntoView({block:"center"});const r=e.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()');
    log(`clicando "Seu certificado digital" em ${Math.round(caixa.x)},${Math.round(caixa.y)}`);
    await clicar(caixa.x, caixa.y);

    let assinaturaAnterior = '';
    for (let rodada = 1; rodada <= rodadasMax; rodada++) {
      let frameAlvo = null;
      for (let i = 0; i < 20 && !frameAlvo; i++) {
        await dormir(1000);
        if (!/acesso\.gov\.br/.test(await urlAgora())) break;
        // O iframe existe desde o início, escondido; só conta se estiver VISÍVEL na NOSSA página.
        const vis = await ler('(()=>{const f=[...document.querySelectorAll("iframe")].find(f=>/frame=challenge/.test(f.src));if(!f)return null;const r=f.getBoundingClientRect();const p=f.closest("div");const cs=getComputedStyle(p||f);return r.width>100&&r.height>100&&cs.visibility!=="hidden"&&cs.opacity!=="0"?{x:r.x,y:r.y,w:r.width,h:r.height,src:f.src}:null})()').catch(() => null);
        if (vis) {
          // 🔴 Casar pelo `src` (o hCaptcha põe `id` único nele), nunca o primeiro `frame=challenge`
          // do navegador: no keep-alive (17/11/2026) outra aba parada no Login Único, em segundo
          // plano, tinha o seu — a avaliação lá nunca volta (rAF parado) e as 6 rodadas estouraram.
          const idDe = (u) => (String(u).match(/[#&?]id=([\w-]+)/) || [])[1] || null;
          const iframes = (await nav.alvos()).filter((t) => t.type === 'iframe' && /frame=challenge/.test(t.url));
          const candidato = iframes.find((t) => t.url === vis.src) ?? (idDe(vis.src) && iframes.find((t) => idDe(t.url) === idDe(vis.src)));
          if (candidato) frameAlvo = { ...candidato, rect: vis };
        }
      }
      if (!/acesso\.gov\.br/.test(url)) break;
      if (!frameAlvo) {
        const erro = await erroNaTela();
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
        // Elemento presente mas sem tamanho (a grade recarregando depois de "outro desafio") é nulo, não um retângulo de
        // largura 0, que derrubava o print ("Cannot take screenshot with 0 width", PDPJ em 07/12/2026). Relê até ~5 s.
        const lerGeo = () => f.avaliar(`(()=>{const R=e=>{if(!e)return null;const r=e.getBoundingClientRect();if(!(r.width>=1&&r.height>=1))return null;return {x:r.x,y:r.y,w:r.width,h:r.height}};return {instrucao:(document.querySelector(".prompt-text")||{}).innerText||"",grade:R(document.querySelector(".task-grid")),ref:R(document.querySelector(".challenge-example .image-wrapper")),tiles:[...document.querySelectorAll(".task-image")].map(R),avancar:R(document.querySelector(".button-submit")),novo:R(document.querySelector(".refresh.button,.refresh")),assin:[...document.querySelectorAll(".task-image .image")].map(e=>(getComputedStyle(e).backgroundImage.match(/imgs\\.hcaptcha\\.com\\/([\\w-]{8,})/)||[])[1]||"").join("|")}})()`);
        let geo = await lerGeo();
        for (let k = 0; k < 10 && !(geo?.grade && geo.tiles?.length === 9 && geo.tiles.every(Boolean)); k++) {
          await dormir(500);
          geo = await lerGeo();
        }
        if (!geo?.grade || geo.tiles?.length !== 9 || !geo.tiles.every(Boolean)) { resultado.motivo = `desafio de formato inesperado (${geo?.tiles?.length ?? 0} ladrilhos)`; await guardar('formato', await print()); return resultado; }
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
        // `ERROR_CAPTCHA_UNSOLVABLE` não é cobrado e não é fim (20/11/2026: derrubava o relogin do MTE na
        // 1ª rodada): pede outro desafio pelo botão de recarregar do hCaptcha e segue para a próxima rodada.
        let cliques;
        try { cliques = await classificarGrade(chave2c, grade, geo.instrucao.trim(), ref); } catch (e) {
          if (!solverPodeTentarDeNovo(e) || !geo.novo) throw e;
          log(`rodada ${rodada}: solver não resolveu (${e.message}); pedindo outro desafio`);
          await clicar(off.x + geo.novo.x + geo.novo.w / 2, off.y + geo.novo.y + geo.novo.h / 2);
          await dormir(2500);
          continue;
        }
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
        if (!/teto|ws|Cannot find context|Target closed|Execution context|Expressão CDP|ALVO_AUSENTE/i.test(e.message)) throw e;
        log(`rodada ${rodada}: a aba trocou de página no meio da leitura (${e.message})`);
        await dormir(3000);
        if (!/acesso\.gov\.br/.test(await urlAgora())) break;
      } finally {
        await f.soltar();
      }
    }

    // Desfecho: esperar a cadeia sair do gov.br.
    for (let i = 0; i < 20; i++) {
      if (!/acesso\.gov\.br/.test(await urlAgora())) break;
      await dormir(1500);
    }
    if (/acesso\.gov\.br/.test(url)) {
      const erro = await erroNaTela();
      resultado.motivo = `gov.br não liberou${erro ? `: ${erro}` : ''}`;
      await guardar('fim-govbr', await print().catch(() => ''));
    } else {
      resultado.ok = true;
      resultado.motivo = 'Login Único aceitou; cadeia saiu do gov.br';
    }
    return resultado;
  } finally {
    resultado.onde = url.replace(/\?.*$/, '') || null;
  }
};

/**
 * Freio do relogin automático. Puro. O livro é append-only: cada tentativa grava uma linha de
 * `inicio` com a RESERVA do pior caso e, ao terminar, uma de `fim` com o acerto — assim um processo
 * que morre no meio conta o gasto máximo, nunca zero.
 *
 * Teto de gasto: R$ 2,00 no total, autorizado pelo Felipe em 17/11/2026 para provar o relogin.
 * Passado o teto o keep-alive volta a esperar o humano; subir o teto é decisão dele.
 */
// Mês civil de São Paulo (UTC−3 fixo desde o fim do horário de verão, 2019): o teto vira no dia 1º.
const mesSp = (ms) => new Date(ms - 3 * 3600000).toISOString().slice(0, 7);

/**
 * Teto MENSAL de gasto, UM SÓ para todos os relogins (PDPJ, TJTO, MTE, SIGEF, certidões eproc...). Felipe, 07/12/2026:
 * R$ 40/mês (novembro gastou R$ 14,96 dos R$ 15 de 18/11/2026; antes, R$ 2 no total desde que ligou).
 * `RPA_RELOGIN_TETO_BRL` no processo ainda sobrepõe.
 */
export const TETO_MENSAL_BRL = 40;

export const freioRelogin = (livro, agora, { tetoBrl = TETO_MENSAL_BRL, intervaloMin = 30, porDia = 6, reservaBrl = MAXIMO_RODADAS * CUSTO_RODADA_BRL, grupo = null } = {}) => {
  const mes = mesSp(agora);
  const gasto = livro.filter((l) => mesSp(Date.parse(l.ts)) === mes).reduce((s, l) => s + (Number(l.custoBrl) || 0), 0);
  // O gasto é um só para todos; ritmo e limite diário contam por navegador (`grupo`), porque cada
  // Chrome tem a sua sessão do gov.br e um não pode segurar o relogin do outro.
  const inicios = livro.filter((l) => l.fase === 'inicio' && (l.grupo ?? null) === grupo);
  if (gasto + reservaBrl > tetoBrl + 1e-9) return { pode: false, motivo: 'TETO_DE_GASTO', gastoBrl: Number(gasto.toFixed(2)) };
  const ultima = inicios.at(-1);
  if (ultima && agora - Date.parse(ultima.ts) < intervaloMin * 60000) return { pode: false, motivo: 'INTERVALO_MINIMO', gastoBrl: Number(gasto.toFixed(2)) };
  if (inicios.filter((l) => agora - Date.parse(l.ts) < 86400000).length >= porDia) return { pode: false, motivo: 'LIMITE_DIARIO', gastoBrl: Number(gasto.toFixed(2)) };
  return { pode: true, motivo: null, gastoBrl: Number(gasto.toFixed(2)), reservaBrl };
};

/** Relogin com freio e livro, pronto para o keep-alive: `(page, rotulo) => resultado`. */
// `porDia` e `intervaloMin` (22/12/2026): o CIB reloga a sessão de 1 h do portal da Receita até 12 vezes por dia, num livro
// próprio. Os padrões são os do `freioRelogin`, então quem não passa nada segue igual.
export const criarReloginComFreio = ({ dir, chave2c, grupo = null, reservaBrl, tetoBrl = Number(process.env.RPA_RELOGIN_TETO_BRL) || TETO_MENSAL_BRL, agora = () => Date.now(), entrar = entrarPeloCertificado, porDia = 6, intervaloMin = 30 }) => {
  const arquivo = `${dir}/relogin-livro.jsonl`;
  const lerLivro = async () => (await readFile(arquivo, 'utf8').catch(() => '')).split('\n').filter(Boolean).map((l) => JSON.parse(l));
  const anotar = (linha) => appendFile(arquivo, `${JSON.stringify({ ts: new Date(agora()).toISOString(), ...linha })}\n`);
  return async (page, rotulo, nav = page) => {
    const freio = freioRelogin(await lerLivro(), agora(), { tetoBrl, grupo, reservaBrl, porDia, intervaloMin });
    if (!freio.pode) return { ok: false, rodadas: 0, custoEstimadoBrl: 0, motivo: `FREIO_${freio.motivo}` };
    await anotar({ fase: 'inicio', grupo, alvo: rotulo, custoBrl: freio.reservaBrl });
    let r = { ok: false, rodadas: 0, custoEstimadoBrl: 0, motivo: 'interrompido' };
    try { r = await entrar({ page, nav, chave2c }); }
    catch (e) { r = { ...r, motivo: String(e.message).slice(0, 160), custoEstimadoBrl: freio.reservaBrl }; }
    await anotar({ fase: 'fim', grupo, alvo: rotulo, ok: r.ok, rodadas: r.rodadas, custoBrl: Number((r.custoEstimadoBrl - freio.reservaBrl).toFixed(2)), motivo: r.motivo });
    return r;
  };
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
