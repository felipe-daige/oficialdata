/** Experimento manual limitado. Não é provider; sem confirmação sequer abre navegador. */
import { mkdir, writeFile } from 'node:fs/promises';
import { ENTRADA_PB, FORMULARIO_PB, conferirContratoPb, lerContratoPb } from './formulario.mjs';
import { planoPb, vigiarAtoPb, desafioVisivelPb } from './ato.mjs';

const doc = process.argv.find(x => x.startsWith('--cnpj='))?.slice(7);
const plano = planoPb(doc);
console.log(JSON.stringify({ ...plano, confirmado: process.argv.includes('--confirmo') }));
if (process.argv.includes('--confirmo')) {
  const dir = process.env.RPA_SEFAZ_PB_ATO_DIR;
  if (!dir?.startsWith('/estado/sefaz-estaduais/evidencias/')) throw Error('SAIDA_PRIVADA_OBRIGATORIA');
  await mkdir(dir, { recursive: true, mode: 0o700 });
  const salvar = async (nome, dados) => writeFile(dir + '/' + nome,
    JSON.stringify(dados, null, 2), { mode: 0o600 });
  const { abrirChromeHonesto } = await import('../navegador-honesto.js');
  // O marker precede abrir Chrome: não repetir o mesmo experimento após queda.
  await writeFile(dir + '/experimento-reservado.json', JSON.stringify({ ...plano,
    instante: new Date().toISOString() }), { flag: 'wx', mode: 0o600 });
  const { navegador, fechar } = await abrirChromeHonesto('sefaz-pb-piloto');
  let guarda, encerrando = false;
  const encerrar = async () => {
    if (encerrando) return;encerrando = true;
    await guarda?.fechar();await navegador.disconnect().catch(() => {});await fechar();
  };
  process.once('SIGTERM', () => { encerrar().finally(() => process.exit(0)); });
  try {
    const page = (await navegador.pages())[0] ?? await navegador.newPage();
    const inicio = Date.now();
    guarda = await vigiarAtoPb(page, { marcarPost: dados => writeFile(dir + '/post-iniciado.json',
      JSON.stringify({ ...plano, ...dados }), { flag: 'wx', mode: 0o600 }) });
    await page.goto(ENTRADA_PB, { waitUntil: 'domcontentloaded', timeout: 30000 });
    const frame = await page.waitForFrame(f => f.url().split('?')[0] === FORMULARIO_PB, { timeout: 15000 });
    await frame.waitForSelector('[name="g-recaptcha-response"]', { timeout: 15000 });
    conferirContratoPb(await lerContratoPb(frame));
    await frame.$eval('[name="rdbTpDocumento"][value="2"]', e => e.click());
    const preenchido = await frame.$eval('[name="edtNrDocumento"]', (e, documento) => {
      if (e.value) throw Error('CAMPO_PREENCHIDO');
      e.value = documento.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
      e.dispatchEvent(new Event('input', { bubbles: true }));e.dispatchEvent(new Event('change', { bubbles: true }));
      return e.value.replace(/\D/g, '');
    }, plano.documento);
    if (preenchido !== plano.documento) throw Error('DOCUMENTO_NAO_CONFERE');
    const dialogos = [];
    page.on('dialog', async d => {
      dialogos.push(d.message().replace(/https?:\/\/\S+/g, '[URL]').slice(0, 500));await d.dismiss();
    });
    await page.bringToFront();
    await writeFile(dir + '/clique-iniciado.json', JSON.stringify({ ...plano,
      instante: new Date().toISOString() }), { flag: 'wx', mode: 0o600 });
    await frame.$eval('button.g-recaptcha,input.g-recaptcha', e => e.click());
    const limite = Date.now() + 600000;
    let desafioAvisado = false;
    while (Date.now() < limite && !encerrando) {
      await new Promise(r => setTimeout(r, 1000));
      const { resposta, ...contagem } = guarda.estado();
      const desafio = await desafioVisivelPb(page);
      const estado = { instante: new Date().toISOString(), ...contagem,
        desafio_interativo_visivel: desafio, dialogos, custo_externo_reais: 0,
        segundos_desde_abertura: (Date.now() - inicio) / 1000, gate_aberto: false };
      await salvar('estado.json', estado);
      if (desafio && !desafioAvisado) {
        desafioAvisado = true;console.log(JSON.stringify({ ...estado, intervencao: 'RESOLVER_CAPTCHA_NATIVO_NO_VNC',
          limite: 'Não clicar Submeter novamente. Há um só clique e teto de um POST ATF.' }));
      }
      if (resposta) {
        if (resposta.pdf) await writeFile(dir + '/documento-original.pdf', resposta.bytes, { flag: 'wx', mode: 0o600 });
        const r = { ...estado, resposta: { estado: resposta.estado, http: resposta.http,
          pdf: resposta.pdf, sha256: resposta.sha256, bytes: resposta.bytes?.length ?? 0 },
        veredito: 'NAO_CLASSIFICADO', sem_repeticao: true };
        await salvar('resultado.json', r);console.log(JSON.stringify(r));break;
      }
      if (dialogos.length) break;
    }
    // Apenas texto público do app PB; não ler HTML/valores do captcha ou de cookies.
    const paginas = [];
    for (const f of page.frames()) {
      if (!f.url().startsWith('https://www4.sefaz.pb.gov.br/atf/')) continue;
      try { paginas.push(await f.evaluate(() => ({ url: location.origin + location.pathname.replace(/;[^/]*/g, ''),
        texto: (document.body?.innerText ?? '').replace(/https?:\/\/\S+/g, '[URL]').slice(0, 12000),
        links: [...document.querySelectorAll('a[href]')].map(e => ({ texto: e.innerText.slice(0, 100),
          caminho: new URL(e.href, location.href).pathname.replace(/;[^/]*/g, '') })).slice(0, 30) }))); } catch {}
    }
    await salvar('retorno-publico.json', { paginas, emissao_nova_solicitada: false });
    if (!guarda.estado().resposta) console.log(JSON.stringify({ estado: 'SEM_DOCUMENTO_SEM_REPETICAO',
      posts_atf: guarda.estado().posts, desafio_interativo_observado: desafioAvisado, gate_aberto: false }));
  } finally { await encerrar(); }
}
