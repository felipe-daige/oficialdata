/** Executar somente após analisar a sonda SIDEB. Um login nativo por A1, sem emissão. */
import { readFile, open } from 'node:fs/promises';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { createRequire } from 'node:module';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { janelaExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
import { pedidoPermitidoNaSonda } from '../src/sefaz-sp/sonda.mjs';
import { criarClienteCertificadoGovbrSp } from '../src/sefaz-sp/certificado-govbr.mjs';
import { lerCertificadoPublicoSe } from '../src/sefaz-se/certificado.mjs';

const base = process.argv[2];
if (!process.argv.includes('--executar-uma-vez')) throw Error('EXPERIMENTO_SP_EXIGE_EXECUCAO_EXPLICITA');
if (!janelaExperimentoSp()) throw Error('FORA_JANELA_SP');
if (!process.env.RPA_TOKEN || !process.env.RPA_A1_PFX || !process.env.RPA_A1_SENHA) throw Error('A1_SP_NAO_PROVISIONADO');
const anterior = JSON.parse(await readFile(base + '/diagnostico-resultado.json', 'utf8'));
if (anterior.estado !== 'AGUARDANDO_HUMANO') throw Error('DIAGNOSTICO_SP_EXIGE_ANALISE_ANTES_LOGIN');
const certificado = await lerCertificadoPublicoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, { legado: true });
const k = createHash('sha256').update('sefaz-sp-a1-v1:' + base + ':' + process.env.RPA_TOKEN).digest();let seq = 0;
const salvar = async (nome, bytes) => { const f = await open(base + '/' + nome, 'wx', 0o600);try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); } };
const privado = async (tipo, dados) => {
  const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', k, iv), b = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
  await salvar('certificado-' + (++seq) + '-' + tipo + '.enc', JSON.stringify({ iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: b.toString('base64') }));
};
await salvar('certificado-experimento-reserva.json', JSON.stringify({ iniciado_em: new Date().toISOString(),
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
        else await q.abort();
      } catch (e) { r.estado = 'FALHA_CERTIFICADO_SEM_REPETICAO';await privado('FALHA', { nome: e.name, mensagem: e.message });await q.abort().catch(() => {}); }
    };
    await page.setRequestInterception(true);page.on('request', q => {
      const t = tratar(q);tarefas.add(t);t.catch(() => {}).finally(() => tarefas.delete(t));
    });
    try {
      await page.goto('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND', { waitUntil: 'networkidle2', timeout: 40000 });
      const u = new URL(page.url());
      if (u.hostname !== 'sso.acesso.gov.br' || u.pathname !== '/login') throw Error('LOGIN_NATIVO_NAO_ENCONTRADO');
      await privado('LOGIN_ANTES', { url: page.url(), cookies: await browser.defaultBrowserContext().cookies(), html: await page.content() });
      // Uma ação normal. Não preenche captcha, senha, consentimento ou segundo fator.
      void page.click('#login-certificate').catch(() => {});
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
    } catch (e) { await privado('ERRO_EXPERIMENTO', { nome: e.name, mensagem: e.message }); }
    finally { await Promise.allSettled([...tarefas]);await page.close().catch(() => {}); }
  } });
await salvar('certificado-experimento-resultado.json', JSON.stringify(r, null, 2));
console.log(JSON.stringify(r));
