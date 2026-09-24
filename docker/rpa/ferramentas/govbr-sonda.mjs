/**
 * Sonda da sessão do GOV.BR — mede quanto tempo o login humano sobrevive, e se o uso a renova.
 *
 * Por que existe (2026-09-23): o encadeamento (`govbr-encadear.mjs`) só reabre um site sem senha
 * enquanto a sessão do gov.br estiver viva. Para operar 24/7 precisamos de dois números que ninguém
 * mediu: se a sessão do gov.br se renova com uso, e se ela tem TETO absoluto. Sem eles não dá para
 * dizer quantas vezes por dia/semana um humano precisa relogar.
 *
 * O que faz: a cada `--intervalo` minutos abre uma aba NOVA no Chrome do login humano e visita
 * `contas.acesso.gov.br` (a página da própria conta, que é um cliente do Login Único). Sessão viva
 * fica na conta; sessão morta cai em `sso.acesso.gov.br/login` — medido com Chrome anônimo em
 * 2026-09-23. Grava 1 linha JSON por leitura e fecha a aba.
 *
 * O que NÃO faz: tocar tribunal ou junta (não disputa nem renova a sessão de produção do eproc),
 * digitar qualquer coisa no gov.br, imprimir valor de cookie. Dos cookies do gov.br grava só nome,
 * domínio e validade — é a validade que mostra se o uso empurra o prazo.
 *
 * ⚠️ A própria sonda é USO. Com intervalo de 10 min ela mede o TETO sob uso contínuo; para medir o
 * tempo ocioso, rodar de novo com intervalo maior.
 *
 * Roda no `rpa-1` a partir de `/estado/govbr-sonda/` (volume, sobrevive a restart; o Chrome não).
 * Normalmente via `login-humano-vnc.sh sonda`. Uso direto:
 *   node /estado/govbr-sonda/sonda.mjs --executar --porta PORTA_CDP [--intervalo 10] [--saida DIR]
 *   node /estado/govbr-sonda/sonda.mjs --resumo [--saida DIR]
 */
import { appendFile, mkdir, readFile } from 'node:fs/promises';
import { join } from 'node:path';

const CONTA = 'https://contas.acesso.gov.br/';

/** VIVO (ficou na conta) · MORTO (tela de identificação) · INDEFINIDO (qualquer outra coisa). */
export const classificarSonda = (url) => {
  let u;
  try {
    u = new URL(url);
  } catch {
    return 'INDEFINIDO';
  }
  // Logado, a conta redireciona para a área de serviços (medido 2026-09-23 com login real:
  // "Olá, <nome> · SUA CONTA GOV.BR É NÍVEL OURO"). A sonda parte SEMPRE de `contas`, então chegar
  // em `servicos` só acontece autenticado — anônimo cai em `sso/login` antes.
  if (u.hostname === 'contas.acesso.gov.br' || u.hostname === 'servicos.acesso.gov.br') return 'VIVO';
  if (u.hostname === 'sso.acesso.gov.br' && /^\/login\/?$/.test(u.pathname)) return 'MORTO';
  return 'INDEFINIDO';
};

/** Só os cookies do gov.br, sem valor. `expires = -1` é cookie de sessão do navegador. */
export const cookiesSemValor = (cookies) => (cookies ?? [])
  .filter((c) => typeof c?.domain === 'string' && /(^|\.)acesso\.gov\.br$/.test(c.domain.replace(/^\./, '')))
  .map((c) => ({
    nome: c.name,
    dominio: c.domain,
    expira: Number.isFinite(c.expires) && c.expires > 0 ? new Date(c.expires * 1000).toISOString() : 'sessao',
  }));

/**
 * Quanto a sessão viveu. Morte só com DUAS leituras MORTO seguidas — uma isolada pode ser
 * instabilidade do gov.br. `viveuMinutos` vai da primeira à última leitura VIVO (o instante exato
 * da morte está entre a última boa e a primeira ruim; a precisão é o intervalo).
 */
export const resumir = (medicoes) => {
  const vivas = medicoes.filter((m) => m.estado === 'VIVO');
  let morteConfirmada = null;
  for (let i = 1; i < medicoes.length; i++) {
    if (medicoes[i - 1].estado === 'MORTO' && medicoes[i].estado === 'MORTO') {
      morteConfirmada = medicoes[i - 1].ts;
      break;
    }
  }
  const primeira = vivas[0]?.ts ?? null;
  const ultimaAntes = morteConfirmada ? vivas.filter((m) => m.ts < morteConfirmada).at(-1)?.ts ?? null : vivas.at(-1)?.ts ?? null;
  return {
    leituras: medicoes.length,
    estado: medicoes.length === 0 ? 'SEM_DADOS' : (morteConfirmada ? 'MORTO' : (medicoes.at(-1).estado)),
    primeiraVivo: primeira,
    ultimaVivo: ultimaAntes,
    morteConfirmada,
    viveuMinutos: primeira && ultimaAntes ? Math.round((Date.parse(ultimaAntes) - Date.parse(primeira)) / 60000) : null,
  };
};

const argumento = (argv, nome, padrao = null) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
};
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
export const comTeto = (promessa, ms, reserva) => Promise.race([
  promessa,
  new Promise((r) => { setTimeout(() => r(reserva), ms).unref?.(); }),
]);
const arquivoDe = (dir) => join(dir, 'medicoes.jsonl');

const lerMedicoes = async (dir) => {
  try {
    return (await readFile(arquivoDe(dir), 'utf8')).split('\n').filter(Boolean).map((l) => JSON.parse(l));
  } catch {
    return [];
  }
};

// Fora da imagem (/estado), o bare import não acha o node_modules — resolve pelo /app.
const carregarPuppeteer = async () => {
  const { createRequire } = await import('node:module');
  const { pathToFileURL } = await import('node:url');
  const caminho = createRequire('/app/package.json').resolve('puppeteer-core');
  return (await import(pathToFileURL(caminho).href)).default;
};

const ler = async (browser) => {
  const page = await browser.newPage();
  try {
    await page.goto(CONTA, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
    // SPA: decide no cliente para onde vai. Espera assentar em VIVO/MORTO por até 30 s.
    let estado = 'INDEFINIDO';
    for (let i = 0; i < 15 && estado === 'INDEFINIDO'; i++) {
      await dormir(2000);
      estado = classificarSonda(page.url());
    }
    const u = new URL(page.url());
    const client = await page.createCDPSession();
    const { cookies } = await client.send('Storage.getCookies');
    await client.detach().catch(() => undefined);
    return { estado, onde: u.protocol.startsWith('http') ? `${u.hostname}${u.pathname}` : u.protocol, cookies: cookiesSemValor(cookies) };
  } finally {
    // Fechar aba presa em hCaptcha também pode não voltar: não esperar indefinidamente.
    await comTeto(page.close().catch(() => undefined), 10000, undefined);
  }
};

export const executar = async (argv) => {
  const porta = Number(argumento(argv, 'porta'));
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535) throw new Error('--porta CDP inválida');
  const intervaloMs = Math.max(2, Math.min(240, Number(argumento(argv, 'intervalo', 10)) || 10)) * 60000;
  const dir = argumento(argv, 'saida', '/estado/govbr-sonda');
  await mkdir(dir, { recursive: true });
  const puppeteer = await carregarPuppeteer();
  let seguidasMorto = 0;

  for (;;) {
    let linha;
    let browser;
    try {
      browser = await puppeteer.connect({ browserURL: `http://127.0.0.1:${porta}`, defaultViewport: null, protocolTimeout: 60000 });
      // 🔴 Teto por leitura (2026-09-23): a sonda travou 7 h numa chamada ao CDP quando o gov.br
      // morreu e a aba parou na tela de login com hCaptcha. Uma leitura que não volta em 2 min é
      // registrada como TRAVADA e o laço segue.
      linha = { ts: new Date().toISOString(), ...(await comTeto(ler(browser), 120000, { estado: 'TRAVADA' })) };
    } catch {
      // Chrome do login morreu (restart do rpa-1, fechar): não há mais o que medir.
      linha = { ts: new Date().toISOString(), estado: 'SEM_CHROME' };
    } finally {
      // Desconecta — NUNCA fecha o Chrome do humano.
      await comTeto(Promise.resolve(browser?.disconnect()).catch(() => undefined), 10000, undefined);
    }
    await appendFile(arquivoDe(dir), `${JSON.stringify(linha)}\n`);
    console.log(`[sonda] ${linha.ts} ${linha.estado}`);

    if (linha.estado === 'SEM_CHROME') return 3;
    seguidasMorto = linha.estado === 'MORTO' ? seguidasMorto + 1 : 0;
    if (seguidasMorto >= 2) {
      console.log(`[sonda] sessão do gov.br MORTA: ${JSON.stringify(resumir(await lerMedicoes(dir)))}`);
      return 0;
    }
    await dormir(intervaloMs);
  }
};

if (process.argv.includes('--executar')) {
  executar(process.argv).then((c) => { process.exitCode = c; }, (e) => {
    console.error(`[sonda] ${e.message}`);
    process.exitCode = 2;
  });
} else if (process.argv.includes('--resumo')) {
  lerMedicoes(argumento(process.argv, 'saida', '/estado/govbr-sonda'))
    .then((m) => console.log(JSON.stringify(resumir(m), null, 2)));
}
