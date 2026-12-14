/** Job SC: Buscar e emissão separados; recuperação nunca abre Chrome nem reenvia formulário. */
import { readFile } from 'node:fs/promises';
import { get } from 'node:https';
import { join, dirname } from 'node:path';
import { abrirSc, gravarSc, registrarSc, lerCapturaSc, existeSc, shaSc } from './arquivos.mjs';
import { conferirIntencaoSc, recuperarEntregaSc } from './entrega.mjs';
import { vigiarSc, ENTRADA_SC } from './medicao.mjs';
import { extrairDownloadSc, conferirDownloadSc } from './documento.mjs';
import { prepararFormularioSc, submeterSc } from './navegacao.mjs';
import { resolverNativoSc } from './captcha.mjs';
// Exclusão do kernel compartilhada, não autenticação nem contrato AL.
import { adquirirTravaAl as adquirirTrava } from '../sefaz-al/trava.mjs';
const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
export function cookiesDownloadSc(cookies, headers, url) {
  const u = new URL(conferirDownloadSc(url)), valores = new Map();
  for (const c of cookies ?? []) {
    const dominio = c.domain?.replace(/^\./, '');
    if (!dominio || !(u.hostname === dominio || (c.domain.startsWith('.') && u.hostname.endsWith('.' + dominio)))) continue;
    const caminho = c.path ?? '/';
    if (!(u.pathname === caminho || u.pathname.startsWith(caminho.endsWith('/') ? caminho : caminho + '/'))) continue;
    if (c.expires > 0 && c.expires * 1000 < Date.now()) continue;
    valores.set(c.name, c.value);
  }
  // Set-Cookie da mesma resposta/host pode renovar a sessão antes do GET capturado.
  for (const h of headers ?? []) if (h.name.toLowerCase() === 'set-cookie') {
    const partes = h.value.split(';'), i = partes[0].indexOf('=');if (i < 1) continue;
    const atributos = new Map(partes.slice(1).map(p => { const [k, ...v] = p.trim().split('=');return [k.toLowerCase(), v.join('=')]; }));
    const dominio = atributos.get('domain')?.replace(/^\./, '');
    const caminho = atributos.get('path') ?? new URL(ENTRADA_SC).pathname.replace(/[^/]+$/, '');
    if (dominio && !(u.hostname === dominio || u.hostname.endsWith('.' + dominio))) continue;
    if (!(u.pathname === caminho || u.pathname.startsWith(caminho.endsWith('/') ? caminho : caminho + '/'))) continue;
    if (atributos.get('max-age') === '0' || (atributos.has('expires') && Date.parse(atributos.get('expires')) < Date.now())) valores.delete(partes[0].slice(0, i));
    else valores.set(partes[0].slice(0, i), partes[0].slice(i + 1));
  }
  return [...valores].map(([k, v]) => k + '=' + v).join('; ');
}
export async function baixarOriginalSc(url, cookie) {
  conferirDownloadSc(url);
  return new Promise((resolve, reject) => {
    const req = get(url, { rejectUnauthorized: true, timeout: 20000,
      headers: { Cookie: cookie, Referer: ENTRADA_SC, Accept: 'application/pdf' } }, res => {
      let n = 0;const partes = [];
      res.on('data', b => { n += b.length;if (n > 5 * 1024 * 1024) res.destroy(Error('PDF_SC_EXCESSIVO'));else partes.push(b); });
      res.on('error', reject);res.on('end', () => resolve({ http: res.statusCode, headers: res.headers, bytes: Buffer.concat(partes) }));
    });
    req.on('timeout', () => req.destroy(Error('DOWNLOAD_SC_TEMPO')));req.on('error', reject);
  });
}
export function criarAtendimentoSc({ base, token, emitir = false, autorizacao: autorizacaoBase, comChrome, resolver = resolverNativoSc,
  classificar, preparar = prepararFormularioSc, submeter = submeterSc, vigiar = vigiarSc,
  baixar = baixarOriginalSc, limiteEsperaMs = 45000, submeterNova = async page => {
    await page.waitForSelector('#Body_Main_Main_ctnResultado_btnGerarCnd', { visible: true, timeout: 10000 });
    await page.click('#Body_Main_Main_ctnResultado_btnGerarCnd');
  } } = {}) {
  const finalizar = async (dir, p, recuperacao) => {
    const privado = registrarSc(dir, token);
    if (!await existeSc(dir, 'resultado.json')) {
      const consulta = JSON.parse(await readFile(join(dir, 'consulta.json'), 'utf8'));
      if (consulta.documento !== p.documento) throw Error('CONSULTA_SC_DIVERGENTE');
      const segunda = await existeSc(dir, 'emissao.json');
      const post = await lerCapturaSc(dir, token, segunda ? 'EMISSAO_RETORNO' : 'CONSULTA_RETORNO');
      if (post.http !== 200) throw Error('CONSULTA_SC_SEM_SUCESSO');
      const url = extrairDownloadSc(Buffer.from(post.bytes_base64, 'base64'));
      let download;
      try { download = await lerCapturaSc(dir, token, 'DOWNLOAD_RETORNO'); }
      catch {
        // Reserva GET anterior sem resposta: indeterminado; não repetir nem GET automaticamente.
        if (await existeSc(dir, 'download.json')) throw Error('DOWNLOAD_SC_INDETERMINADO');
        const checkpoint = await lerCapturaSc(dir, token, segunda ? 'CHECKPOINT_PRE_EMISSAO' : 'CHECKPOINT_PRE_CONSULTA');
        const cookie = cookiesDownloadSc(checkpoint.cookies, post.headers, url);
        await privado('CHECKPOINT_PRE_DOWNLOAD', { ...p, url, cookie });
        await gravarSc(dir, 'download.json', JSON.stringify({ ...p, url_sha256: shaSc(url), iniciado_em: new Date().toISOString(), max_get: 1 }));
        const r = await baixar(url, cookie);await privado('DOWNLOAD_RETORNO', r);
        download = { ...r, bytes_base64: r.bytes.toString('base64') };
      }
      const pdf = Buffer.from(download.bytes_base64, 'base64');
      if (download.http !== 200 || pdf.subarray(0, 5).toString() !== '%PDF-' || pdf.length > 5 * 1024 * 1024) throw Error('PDF_SC_INVALIDO');
      if (await existeSc(dir, 'original.pdf')) {
        if (!pdf.equals(await readFile(join(dir, 'original.pdf')))) throw Error('PDF_SC_DIVERGENTE');
      } else await gravarSc(dir, 'original.pdf', pdf);
      const captcha = await existeSc(dir, 'captcha.json') ? JSON.parse(await readFile(join(dir, 'captcha.json'), 'utf8')) : {};
      await gravarSc(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', sha256: shaSc(pdf), proveniencia: 'POST_E_GET_ORIGEM_DA_INTENCAO',
        custo_externo_reais: Object.hasOwn(captcha, 'custo_externo_reais') ? captcha.custo_externo_reais : 0,
        custo_captcha_usd: captcha.custo_usd ?? null, custo_captcha_parcial_usd: captcha.custo_parcial_usd ?? null,
        identidade_e_escopo: 'CONFERENCIA_OBRIGATORIA_NO_PROVIDER', concluido_em: new Date().toISOString() }));
    }
    const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8')), pdf = await readFile(join(dir, 'original.pdf'));
    if (pdf.length > 5 * 1024 * 1024 || pdf.subarray(0, 5).toString() !== '%PDF-' || shaSc(pdf) !== meta.sha256) throw Error('PDF_SC_DIVERGENTE');
    return { ...meta, estado: 'SUCESSO', pdf_base64: pdf.toString('base64'), emissao_nova: !recuperacao,
      recuperacao: recuperacao ? 'CHECKPOINT_SEM_REEMISSAO' : null };
  };
  const recuperar = async corpo => {
    let soltar;
    try {
      const { p, dir } = await abrirSc(base, corpo);soltar = await adquirirTrava(join(dir, 'operacao.lock'));
      const reserva = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
      if (!reserva.formato) return recuperarEntregaSc(base, p);
      return await finalizar(dir, p, true);
    } catch { return falha('SC_CHECKPOINT_INDETERMINADO_SEM_REEMISSAO'); }
    finally { await soltar?.(); }
  };
  return { recuperar, async consultar(corpo) {
    let p, dir, privado, soltar, soltarBrowser, etapa = 'RESERVAR';
    try { p = conferirIntencaoSc(corpo); } catch { return falha('INTENCAO_SC_INVALIDA'); }
    try { await abrirSc(base, p);return await recuperar(p); }
    catch (e) { if (e.code !== 'ENOENT') return falha('INTENCAO_SC_CONFLITANTE'); }
    const pago = classificar?.pago === true;
    // Autorização fixa (piloto) ou por pedido (autônomo, com teto mensal): a função devolve null sem orçamento.
    const autorizacao = typeof autorizacaoBase === 'function' ? await autorizacaoBase(p) : autorizacaoBase;
    if (!emitir || !autorizacao || ['pedido_id', 'responsavel_id', 'documento'].some(k => autorizacao[k] !== p[k])
      || ![1, 2].includes(autorizacao.max_posts)
      || (pago ? autorizacao.solver_pago !== true || autorizacao.emissao !== true
        || ![1, 2].includes(autorizacao.maximo_tarefas) || autorizacao.maximo_tarefas !== classificar.limite
        : autorizacao.solver_pago !== false)) return falha('SC_EMISSAO_SEM_AUTORIZACAO_NOMINAL');
    try {
      ({ dir } = await abrirSc(base, p, true));soltar = await adquirirTrava(join(dir, 'operacao.lock'));
      soltarBrowser = await adquirirTrava(join(base, 'navegador.lock'));privado = registrarSc(dir, token);
      await gravarSc(dir, 'autorizacao.json', JSON.stringify(autorizacao));
      return await comChrome('sefaz-sc-api', async page => {
        const g = await vigiar(page, p.documento, { privado, permitirNova: autorizacao.max_posts === 2,
          marcarEmissao: d => gravarSc(dir, 'emissao.json', JSON.stringify({ ...d, ...p })),
          reservar: () => gravarSc(dir, 'desafio.json', JSON.stringify({ iniciado_em: new Date().toISOString() })),
          marcarConsulta: d => gravarSc(dir, 'consulta.json', JSON.stringify({ ...d, ...p })) });
        try {
          etapa = 'FORMULARIO';await preparar(page, p.documento);let captcha;
          etapa = 'DESAFIO';await g.iniciar(async () => { captcha = await resolver(page,
            { registrar: privado, classificar: classificar ? d => classificar(d, privado) : null,
              limiteRodadas: pago ? autorizacao.maximo_tarefas : 2 }); });
          await gravarSc(dir, 'captcha.json', JSON.stringify(captcha));
          if (captcha.estado !== 'TOKEN_NATIVO') return falha('SC_DESAFIO_NAO_CONCLUIDO_SEM_SUBMISSAO');
          if (typeof page.evaluate === 'function') await privado('ANTES_BUSCAR', await page.evaluate(() => {
            const e = document.querySelector('#Body_Main_Main_sepBusca_btnBuscar'), r = e?.getBoundingClientRect();
            const alvo = r && document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
            return { alvo_no_ponto: alvo?.tagName, alvo_id: alvo?.id, clicavel: !!e && (alvo === e || e.contains(alvo)), token_presente: (document.querySelector('[name="g-recaptcha-response"]')?.value.length ?? 0) > 20 };
          }));
          etapa = 'BUSCAR';if (g.estado().consultas === 0) await submeter(page);
          let t, r;try { r = await Promise.race([g.resultado, new Promise(resolve => { t = setTimeout(() => resolve({}), limiteEsperaMs); })]); }
          finally { clearTimeout(t); }
          if (r.estado === 'LISTA_EXISTENTE_SEM_NOVA_EMISSAO') {
            etapa = 'SOLICITAR_NOVA';await g.emitir(() => submeterNova(page));
            try { r = await Promise.race([g.resultadoEmissao, new Promise(resolve => { t = setTimeout(() => resolve({}), limiteEsperaMs); })]); }
            finally { clearTimeout(t); }
          }
          if (r.http !== 200) {
            await privado('SEM_RETORNO', { guarda: g.estado(), codigo: r.codigo, tela: typeof page.screenshot === 'function' ? Buffer.from(await page.screenshot()).toString('base64') : null });
            return falha('SC_CONSULTA_INDETERMINADA_SEM_REEMISSAO');
          }
          etapa = 'DOWNLOAD';return await finalizar(dir, p, false);
        } catch (erro) {
          await privado('TELA_FALHA', { etapa, tela: Buffer.from(await page.screenshot()).toString('base64'),
            quadros: await Promise.all(page.frames().map(async f => ({
              host: new URL(f.url() || 'about:blank').hostname,
              texto: await f.evaluate(() => document.body?.innerText.slice(0, 2500) ?? '').catch(() => 'QUADRO_INACESSIVEL') }))) }).catch(() => {});
          throw erro;
        } finally { await g.fechar(); }
      });
    } catch (e) {
      await privado?.('FALHA_TECNICA', { etapa, nome: e.name, mensagem: e.message }).catch(() => {});
      return falha('SC_ATO_INDETERMINADO_CONFERIR_CHECKPOINT');
    } finally { await soltarBrowser?.();await soltar?.(); }
  } };
}
let atendimento;
/**
 * Modo autônomo (09/12/2026): cada pedido ganha a própria autorização (até 2 tarefas GridTask, até 2 POSTs)
 * se o livro do mês couber no teto `RPA_SEFAZ_SC_TETO_USD_MES` (padrão US$ 5, ~400 emissões). A reserva
 * conta o pior caso (2 × US$ 0,006) e fica no livro mesmo que o processo caia: gasto nunca é subcontado.
 */
export function criarAutorizacaoAutonomaSc({ livro, tetoUsd = 5, reservaUsd = 0.012, agora = () => Date.now(), ler = readFile, anexar }) {
  return async p => {
    const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
    const linhas = (await ler(livro, 'utf8').catch(() => '')).split('\n').filter(Boolean).map(l => { try { return JSON.parse(l); } catch { return {}; } });
    const gasto = linhas.filter(l => l.mes === mes).reduce((t, l) => t + (Number(l.reserva_usd) || 0), 0);
    if (gasto + reservaUsd > tetoUsd + 1e-9) return null;
    await anexar(livro, JSON.stringify({ mes, ts: new Date(agora()).toISOString(), pedido_id: p.pedido_id, reserva_usd: reservaUsd }) + '\n');
    return { pedido_id: p.pedido_id, responsavel_id: p.responsavel_id, documento: p.documento,
      max_posts: 2, solver_pago: true, emissao: true, maximo_tarefas: 2 };
  };
}
async function atual() {
  if (!atendimento) {
    const [{ config }, { comChromeHonesto }] = await Promise.all([import('../config.js'), import('../navegador-honesto.js')]);
    const chave = process.env.RPA_SEFAZ_SC_CLASSIFICADOR_CHAVE;
    const pago = process.env.RPA_SEFAZ_SC_CLASSIFICADOR === '2captcha';
    const autonomo = pago && process.env.RPA_SEFAZ_SC_AUTONOMO === '1' && typeof chave === 'string' && chave.length >= 16;
    const base = process.env.RPA_SEFAZ_SC_ATOS_DIR ?? '/estado/sefaz-sc-api/atos';
    let autorizacao = process.env.RPA_SEFAZ_SC_AUTORIZACAO ? JSON.parse(await readFile(process.env.RPA_SEFAZ_SC_AUTORIZACAO, 'utf8')) : null;
    if (autonomo) {
      const { appendFile } = await import('node:fs/promises');
      // Token custou US$ 0,0155 na 1ª medida (09/12/2026), acima das 2 GridTasks (US$ 0,012): a reserva
      // acompanha o modo para o teto nunca ser subcontado.
      autorizacao = criarAutorizacaoAutonomaSc({ livro: join(dirname(base), 'autonomo-livro.jsonl'),
        tetoUsd: Number(process.env.RPA_SEFAZ_SC_TETO_USD_MES) || 5, anexar: appendFile,
        reservaUsd: process.env.RPA_SEFAZ_SC_CAPTCHA === 'token' ? 0.02 : 0.012 });
    }
    // Recuperar um original não pode depender do modelo, runtime ou instalação do captcha.
    // Um classificador por pedido (chave = registro privado do pedido): o limite de 2 tarefas é por pedido.
    const motores = new WeakMap();
    let motorUnico;
    const classificar = pago || process.env.RPA_SEFAZ_SC_VISAO_DIR ? async (dados, registrar) => {
      if (!pago) { motorUnico ??= (await import('./visao.mjs')).criarVisaoSc({ diretorio: process.env.RPA_SEFAZ_SC_VISAO_DIR });return (await motorUnico)(dados, registrar); }
      if (!motores.has(registrar)) motores.set(registrar, (await import('./classificador.mjs')).criarClassificadorSc({
        chave, autorizado: autonomo || autorizacao?.solver_pago === true, maximo: autonomo ? 2 : autorizacao?.maximo_tarefas }));
      return motores.get(registrar)(dados, registrar);
    } : null;
    if (pago) { classificar.pago = true;classificar.limite = autonomo ? 2 : autorizacao?.maximo_tarefas; }
    // `RPA_SEFAZ_SC_CAPTCHA=token`: token do 2Captcha no lugar da grade por imagem (ver `resolverTokenSc`).
    const resolver = pago && process.env.RPA_SEFAZ_SC_CAPTCHA === 'token'
      ? async (page, { registrar }) => (await import('./captcha.mjs')).resolverTokenSc(page, { registrar, chave }) : undefined;
    atendimento = criarAtendimentoSc({ base, token: config.token,
      emitir: process.env.RPA_SEFAZ_SC_EMITIR === 'true', autorizacao, classificar, comChrome: comChromeHonesto, ...(resolver ? { resolver } : {}) });
  }
  return atendimento;
}
export async function pedirCertidaoSc(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoSc(c) { return (await atual()).recuperar(c); }
