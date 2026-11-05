/** Executar somente após analisar a sonda SIDEB. Um login nativo por A1, sem emissão. */
import { readFile, open, readdir } from 'node:fs/promises';
import { createHash, createCipheriv, createDecipheriv, randomBytes } from 'node:crypto';
import { createRequire } from 'node:module';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { janelaExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
import { pedidoPermitidoNaSonda } from '../src/sefaz-sp/sonda.mjs';
import { criarClienteCertificadoGovbrSp, retomarAntesDoCertificadoSp, intervencaoCaptchaCertificadoSp, lerDesafioCertificadoSp } from '../src/sefaz-sp/certificado-govbr.mjs';
import { rotaPublicaSp } from '../src/sefaz-sp/rede-manutencao.mjs';
import { lerCertificadoPublicoSe } from '../src/sefaz-se/certificado.mjs';

const base = process.argv[2];
if (!process.argv.includes('--executar-uma-vez')) throw Error('EXPERIMENTO_SP_EXIGE_EXECUCAO_EXPLICITA');
if (!janelaExperimentoSp()) throw Error('FORA_JANELA_SP');
if (!process.env.RPA_TOKEN || !process.env.RPA_A1_PFX || !process.env.RPA_A1_SENHA) throw Error('A1_SP_NAO_PROVISIONADO');
const anterior = JSON.parse(await readFile(base + '/diagnostico-resultado.json', 'utf8'));
if (anterior.estado !== 'AGUARDANDO_HUMANO') throw Error('DIAGNOSTICO_SP_EXIGE_ANALISE_ANTES_LOGIN');
const certificado = await lerCertificadoPublicoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, { legado: true });
const k = createHash('sha256').update('sefaz-sp-a1-v1:' + base + ':' + process.env.RPA_TOKEN).digest();let seq = 0;
const retomada = process.argv.includes('--retomar-pre-post'), humano = process.argv.includes('--aguardar-desafio-humano');
if (retomada && humano) throw Error('ESCOPO_CERTIFICADO_SP_CONFLITANTE');
const prefixo = humano ? 'certificado-humano' : retomada ? 'certificado-retomada' : 'certificado';
if (retomada) {
  const res = JSON.parse(await readFile(base + '/certificado-experimento-resultado.json', 'utf8'));
  const nomes = (await readdir(base)).filter(n => /^certificado-\d+-.*\.enc$/.test(n));
  const tipos = nomes.map(n => n.match(/^certificado-\d+-(.+)\.enc$/)[1]);let codigo;
  if (nomes.length === 1) {
    const j = JSON.parse(await readFile(base + '/' + nomes[0], 'utf8')), d = createDecipheriv('aes-256-gcm', k, Buffer.from(j.iv, 'base64'));
    d.setAuthTag(Buffer.from(j.tag, 'base64'));codigo = JSON.parse(Buffer.concat([d.update(Buffer.from(j.bytes, 'base64')), d.final()])).mensagem;
  }
  if (!retomarAntesDoCertificadoSp(res, tipos, codigo)) throw Error('RETOMADA_SP_RECUSADA');
}
if (humano) {
  const res = JSON.parse(await readFile(base + '/certificado-retomada-experimento-resultado.json', 'utf8'));
  const reservado = (await readdir(base)).some(n => /-CERTIFICADO_POST_RESERVADO\.enc$/.test(n) || n === 'certificado-post-unico-reserva.json');
  if (!intervencaoCaptchaCertificadoSp(res, reservado)) throw Error('INTERVENCAO_CERTIFICADO_SP_RECUSADA');
}
const salvar = async (nome, bytes) => { const f = await open(base + '/' + nome, 'wx', 0o600);try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); } };
const privado = async (tipo, dados) => {
  if (tipo === 'CERTIFICADO_POST_RESERVADO') await salvar('certificado-post-unico-reserva.json', JSON.stringify({ iniciado_em: new Date().toISOString(), max_post: 1 }));
  const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', k, iv), b = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
  await salvar(prefixo + '-' + (++seq) + '-' + tipo + '.enc', JSON.stringify({ iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: b.toString('base64') }));
};
await salvar(prefixo + '-experimento-reserva.json', JSON.stringify({ iniciado_em: new Date().toISOString(), retomada_pre_post: retomada, intervencao_captcha: humano,
  hipotese: 'e-CNPJ do representante pode autenticar oficialmente gov.br no cliente SIDEB; observar 2FA/recusa e retorno sem emitir',
  max_post_certificado: 1, max_entradas_sideb: 1, max_emissoes: 0 }));
const cliente = criarClienteCertificadoGovbrSp({ certificado, pfx: process.env.RPA_A1_PFX, senha: process.env.RPA_A1_SENHA, registrar: privado });
const r = { estado: 'INDETERMINADO_SEM_REPETICAO', emissao: false, post_certificado: 0, gasto_externo_reais: 0 };
await comChromeDedicadoSp({ base,
  conectar: browserURL => createRequire('/app/package.json')('puppeteer-core').connect({ browserURL, protocolTimeout: 30000 }),
  executar: async browser => {
    const page = await browser.newPage();const tarefas = new Set();
    const tratar = async q => {
      try {
        const u = new URL(q.url());
        if (u.hostname === 'certificado.sso.acesso.gov.br') {
          if (r.post_certificado >= 1) throw Error('CERTIFICADO_SEM_REPETICAO');r.post_certificado++;
          const resp = await cliente({ url: q.url(), metodo: q.method(), corpo: q.postData(), headers: q.headers() });
          // O Chrome continua o redirect e seus controles usuais. Não segue em Node.
          await q.respond({ status: resp.http, headers: resp.headers, body: resp.bytes });return;
        }
        const captcha = ['api.hcaptcha.com', 'hcaptcha.com'].includes(u.hostname);
        if (pedidoPermitidoNaSonda(q.url(), q.method()) || captcha && q.method() === 'POST') await q.continue();
        else { await privado('REQUISICAO_BLOQUEADA', { url: q.url(), metodo: q.method() });await q.abort(); }
      } catch (e) { r.estado = 'FALHA_CERTIFICADO_SEM_REPETICAO';await privado('FALHA', { nome: e.name, mensagem: e.message });await q.abort().catch(() => {}); }
    };
    await page.setRequestInterception(true);page.on('request', q => {
      const t = tratar(q);tarefas.add(t);t.catch(() => {}).finally(() => tarefas.delete(t));
    });
    page.on('response', response => {
      const host = new URL(response.url()).hostname;
      const captcha = host === 'hcaptcha.com' || host.endsWith('.hcaptcha.com');
      if (!response.request().isNavigationRequest() && !captcha) return;
      const t = (async () => { const bytes = await response.buffer().catch(() => null);
        await privado(captcha ? 'CAPTCHA_RETORNO' : 'NAVEGACAO_RETORNO', { url: response.url(), http: response.status(), headers: response.headers(),
          bytes_base64: bytes?.length <= 2 * 1024 * 1024 ? bytes.toString('base64') : null });
      })();tarefas.add(t);t.catch(() => {}).finally(() => tarefas.delete(t));
    });
    try {
      await page.goto('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND', { waitUntil: 'domcontentloaded', timeout: 40000 });
      await page.waitForFunction(() => (location.hostname === 'sso.acesso.gov.br' && location.pathname === '/login' && document.querySelector('#login-certificate'))
        || document.querySelector('#formEmitir #tipoDocumento') || /Problema \(20\)|HTTP ERROR 500|Forbidden/i.test(document.body?.textContent ?? ''), { timeout: 15000 });
      const u = new URL(page.url());
      if (u.hostname !== 'sso.acesso.gov.br' || u.pathname !== '/login') throw Error('LOGIN_NATIVO_NAO_ENCONTRADO');
      await privado('LOGIN_ANTES', { url: page.url(), cookies: await browser.defaultBrowserContext().cookies(), html: await page.content() });
      // Uma ação normal. Não preenche captcha, senha, consentimento ou segundo fator.
      void page.click('#login-certificate').catch(() => {});
      if (humano) {
        await page.bringToFront();console.log('SP_AGUARDANDO_SOMENTE_DESAFIO_VISUAL_ZERO_POST_CERTIFICADO');
        const limite = Date.now() + 20 * 60 * 1000;let recusas = 0;
        while (Date.now() < limite && r.post_certificado === 0) {
          await new Promise(resolve => setTimeout(resolve, 1000));
          if (r.estado === 'FALHA_CERTIFICADO_SEM_REPETICAO') break;
          const visual = await lerDesafioCertificadoSp(page).catch(() => null);
          recusas = visual?.estado === 'RECUSA_VISUAL_SEM_IMAGEM' ? recusas + 1 : 0;
          if (recusas >= 3) { await privado('CAPTCHA_RECUSADO', visual);break; }
        }
      }
      await new Promise(resolve => setTimeout(resolve, 10000));
      const final = await page.evaluate(() => ({ host: location.hostname, path: location.pathname,
        formulario: !!document.querySelector('#formEmitir #tipoDocumento'), sair: [...document.querySelectorAll('button')].some(b => b.textContent.trim() === 'Sair'),
        segundo_fator: /verifica.{0,20}duas etapas|segundo fator|c[oó]digo de acesso/i.test(document.body.textContent),
        consentimento: !!document.querySelector('#confirmationFormId'),
        desafio_captcha_visivel: [...document.querySelectorAll('iframe')].some(f => /hcaptcha/i.test(f.src)
          && /challenge|desafio/i.test(f.title) && f.getBoundingClientRect().height > 120 && f.getBoundingClientRect().width > 120) }));
      await privado('FINAL', { url: page.url(), cookies: await browser.defaultBrowserContext().cookies(), html: await page.content() });
      r.final = final;r.estado = final.host === 'www4.fazenda.sp.gov.br' && final.formulario && final.sair
        ? 'RETORNO_SIDEB_REQUER_VALIDACAO_SERVIDOR' : final.segundo_fator ? 'INTERVENCAO_2FA_IDENTIFICADA'
          : final.consentimento ? 'INTERVENCAO_CONSENTIMENTO_IDENTIFICADA' : 'AUTENTICACAO_NAO_CONCLUIDA';
      if (final.desafio_captcha_visivel && !final.formulario) r.estado = 'DESAFIO_VISUAL_IDENTIFICADO_SEM_RESOLVER';
      r.desafio = await lerDesafioCertificadoSp(page).catch(() => ({ estado: 'NAO_CONFERIDO' }));
      if (r.desafio.estado === 'RECUSA_VISUAL_SEM_IMAGEM' && r.post_certificado === 0) r.estado = 'CAPTCHA_RECUSADO_SEM_POST_CERTIFICADO';
    } catch (e) {
      await privado('ERRO_EXPERIMENTO', { nome: e.name, mensagem: e.message });
      r.final_intermediario = rotaPublicaSp(page.url()) ?? { host: 'OUTRO_OMITIDO', rota: 'OMITIDA' };
      await privado('ESTADO_NA_FALHA', { url: page.url(), html: await page.content().catch(() => null), cookies: await browser.defaultBrowserContext().cookies() });
    }
    finally { await Promise.allSettled([...tarefas]);await page.close().catch(() => {}); }
  } });
await salvar(prefixo + '-experimento-resultado.json', JSON.stringify(r, null, 2));
console.log(JSON.stringify(r));
