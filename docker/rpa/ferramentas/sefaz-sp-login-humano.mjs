/** Login completo explicitamente autorizado; observa a aba existente, sem emitir nem automatizar identidade. */
import { readFile, open } from 'node:fs/promises';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { createRequire } from 'node:module';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { pedidoPermitidoNaSonda, sondarBrowserSp } from '../src/sefaz-sp/sonda.mjs';
import { criarCapturaCertificadoSp } from '../src/sefaz-sp/captura-certificado.mjs';
const base = process.argv[2], prefixo = 'login-humano-20261105';
if (!process.argv.includes('--login-humano-autorizado') || !process.env.RPA_TOKEN) throw Error('LOGIN_HUMANO_SP_NAO_AUTORIZADO');
const chave = createHash('sha256').update('sefaz-sp-a1-v1:' + base + ':' + process.env.RPA_TOKEN).digest();let seq = 0;
async function salvar(nome, dados) {
  const f = await open(base + '/' + nome, 'wx', 0o600);
  try { await f.writeFile(JSON.stringify(dados));await f.sync(); } finally { await f.close(); }
}
async function privado(tipo, dados) {
  const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', chave, iv), bytes = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);
  await salvar(prefixo + '-' + (++seq) + '-' + tipo + '.enc', { iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: bytes.toString('base64') });
}
await comChromeDedicadoSp({ base,
  conectar: browserURL => createRequire('/app/package.json')('puppeteer-core').connect({ browserURL, defaultViewport: null, protocolTimeout: 30000 }),
  executar: async browser => {
    const interrupcao = JSON.parse(await readFile(base + '/certificado-vnc-20261105-interrupcao.json', 'utf8'));
    if (interrupcao.post_reservado !== false) throw Error('EXPERIMENTO_ANTERIOR_SP_INDETERMINADO');
    await salvar(prefixo + '-reserva.json', { iniciado_em: new Date().toISOString(), login_humano_completo_autorizado: true,
      novas_entradas_automaticas: 0, max_emissoes: 0, solver_pago: 0 });
    const paginas = (await browser.pages()).filter(p => /^(https:\/\/(sso\.acesso\.gov\.br|idp\.sp\.gov\.br|www4\.fazenda\.sp\.gov\.br))\//.test(p.url()));
    if (paginas.length !== 1) throw Error('ABA_LOGIN_SP_AMBIGUA');
    const page = paginas[0], tarefas = new Set();let falhasCaptura = 0;
    const guardar = p => { tarefas.add(p);p.catch(() => { falhasCaptura++; }).finally(() => tarefas.delete(p)); };
    const captura = criarCapturaCertificadoSp({ registrar: privado, limite: 2000 });
    const pedido = q => {
      guardar(captura.pedido(q));
      // O navegador executa o login normal. Somente a origem emissora continua sob guarda.
      const permitido = new URL(q.url()).origin !== 'https://www4.fazenda.sp.gov.br' || pedidoPermitidoNaSonda(q.url(), q.method());
      guardar((async () => { if (permitido) await q.continue();else { await captura.bloqueio(q);await q.abort(); } })());
    };
    const resposta = r => guardar(captura.resposta(r));
    const falhou = q => guardar(captura.falha(q));
    await page.setRequestInterception(true);page.on('request', pedido);page.on('response', resposta);page.on('requestfailed', falhou);
    await page.bringToFront();const fim = Date.now() + 15 * 60 * 1000;
    const resultado = { estado: 'LOGIN_HUMANO_NAO_CONCLUIDO', emissao: false, login_automatico: false };
    try {
      console.log('SP_LOGIN_NORMAL_LIBERADO_NA_ABA_EXISTENTE');
      while (Date.now() < fim) {
        await new Promise(r => setTimeout(r, 1000));
        const valido = await page.evaluate(() => location.hostname === 'www4.fazenda.sp.gov.br'
          && !!document.querySelector('#formEmitir #tipoDocumento')
          && [...document.querySelectorAll('button')].some(b => b.textContent.trim() === 'Sair')
          && !/HTTP ERROR 500|Problema \(20\)|Failed to resume the session/i.test(document.body?.textContent ?? '')).catch(() => false);
        if (!valido) continue;
        await privado('SIDEB_APOS_LOGIN', { url: page.url(), html: await page.content(), cookies: await browser.defaultBrowserContext().cookies() });
        const sonda = await sondarBrowserSp(browser);
        resultado.sonda_servidor = sonda;resultado.estado = sonda.estado === 'FORMULARIO_AUTENTICADO'
          ? 'LOGIN_HUMANO_E_SERVIDOR_CONFIRMADOS' : 'LOGIN_HUMANO_SEM_CONFIRMACAO_SERVIDOR';
        console.log(resultado.estado);break;
      }
    } finally {
      page.off('request', pedido);page.off('response', resposta);page.off('requestfailed', falhou);
      await page.setRequestInterception(false);await Promise.allSettled([...tarefas]);
      await privado('ESTADO_FINAL', { url: page.url(), html: await page.content().catch(() => null), cookies: await browser.defaultBrowserContext().cookies() });
      await salvar(prefixo + '-resultado.json', { ...resultado, rede: captura.resumo(), falhas_captura: falhasCaptura, concluido_em: new Date().toISOString() });
    }
  } });
