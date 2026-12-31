/** Uma intenção AM, um desafio e um POST; recuperação só de bytes locais. */
import { readFile, open, unlink, rm } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { join } from 'node:path';
import { log } from '../log.js';
import { ENTRADA_AM, vigiarAm } from './medicao.mjs';
import { identificarHtmlCertidaoAm } from './documento.mjs';
import { conferirIntencaoAm, abrirIntencaoAm, gravarPrivadoAm, registradorPrivadoAm } from './arquivos.mjs';
import { imprimirHtmlAm, TIPO_HTML_AM, BRASAO_AM } from './impressao.mjs';
const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
class FalhaAm extends Error {}

const hash = bytes => createHash('sha256').update(bytes).digest('hex');
async function concluirArquivos(dir, html, pdf) {
  await gravarPrivadoAm(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', posts: 1,
    formato_original: 'HTML', html_content_type: TIPO_HTML_AM, pdf_tipo: 'IMPRESSAO_DERIVADA',
    html_sha256: hash(html), sha256: hash(pdf), concluido_em: new Date().toISOString(), custo_externo_reais: 0 }));
}

export async function entregaAm(dir, plano) {
  const r = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
  const html = await readFile(join(dir, 'original.html')), pdf = await readFile(join(dir, 'impressao.pdf'));
  const dados = identificarHtmlCertidaoAm(html, TIPO_HTML_AM, plano.documento);
  if (!dados || r.html_sha256 !== hash(html) || r.sha256 !== hash(pdf) || pdf.subarray(0, 5).toString() !== '%PDF-') throw Error('ARQUIVO_AM_DIVERGENTE');
  return { ...r, documento: dados, html_base64: html.toString('base64'), pdf_base64: pdf.toString('base64') };
}

export async function criarAtendimentoAm({ base, token, comChrome, registrarFalha = log.aviso }) {
  return {
    async recuperar(corpo) {
      let fd, lock;
      try { const p = conferirIntencaoAm(corpo), dir = await abrirIntencaoAm(base, p);
        lock = join(dir, 'recuperacao.lock');fd = await open(lock, 'wx', 0o600);
        let resultadoExiste = false;
        try { await readFile(join(dir, 'resultado.json'));resultadoExiste = true; }
        catch (e) { if (e.code !== 'ENOENT') throw e; }
        if (!resultadoExiste) {
          const html = await readFile(join(dir, 'original.html'));
          const post = JSON.parse(await readFile(join(dir, 'post.json'), 'utf8'));
          if (post.documento !== p.documento || !identificarHtmlCertidaoAm(html, TIPO_HTML_AM, p.documento)) throw Error('ORIGINAL_AM_NAO_CONFERIDO');
          let pdf;
          try { pdf = await readFile(join(dir, 'impressao.pdf')); }
          catch (e) {
            if (e.code !== 'ENOENT') throw e;
            const brasao = await readFile(join(dir, 'brasao.jpg'));
            pdf = await comChrome('sefaz-am-recuperacao-offline', page => imprimirHtmlAm(page, html, brasao, p.documento));
            await gravarPrivadoAm(dir, 'impressao.pdf', pdf);
          }
          await concluirArquivos(dir, html, pdf);
        }
        return { ...await entregaAm(dir, p), recuperacao: 'ARQUIVO_LOCAL_SEM_ORIGEM' };
      } catch { return falha('DOCUMENTO_AM_LOCAL_NAO_DISPONIVEL_SEM_REEMISSAO'); }
      finally { if (fd) { await fd.close();await unlink(lock); } }
    },
    async consultar(corpo) {
      let etapa = 'reserva', guarda;
      const falhaConsulta = (codigo, codigoRetorno = codigo) => {
        registrarFalha('falha na CND estadual AM', {
          evento: 'SEFAZ_AM_FALHA', etapa, codigo, posts: guarda?.estado().posts ?? 0,
        });
        return falha(codigoRetorno);
      };

      let plano, dir;
      try {
        plano = conferirIntencaoAm(corpo);
        dir = await abrirIntencaoAm(base, plano, true);
      } catch {
        return falhaConsulta('INTENCAO_AM_INVALIDA_OU_JA_RESERVADA');
      }

      try {
        etapa = 'registro_privado';
        const privado = registradorPrivadoAm(dir, token);
        etapa = 'navegador';
        return await comChrome('sefaz-am-api', async (page, browser) => {
          etapa = 'guarda';
          guarda = await vigiarAm(page, plano, {
            reservarDesafio: async d => {
              await gravarPrivadoAm(dir, 'desafio.json', JSON.stringify(d));
              await privado('SESSAO_ANTES_DESAFIO', { cookies: await browser.cookies() });
            }, marcarPost: d => gravarPrivadoAm(dir, 'post.json', JSON.stringify(d)),
            registrarPrivado: async (tipo, d) => {
              await privado(tipo, d);
              if (tipo === 'CORPO' && d.url === BRASAO_AM) await gravarPrivadoAm(dir, 'brasao.jpg', d.bytes);
            },
          });
          let timer;
          try {
            etapa = 'entrada';
            await page.goto(ENTRADA_AM, { waitUntil: 'networkidle2', timeout: 35000 });

            etapa = 'formulario';
            if (await page.$eval('#csCompleto', e => e.checked)) throw new FalhaAm('CND_COMPLETA_AM_NAO_MEDIDA');
            // A origem aplica a máscara pela classe. Remover pelo ID deixa ativo o observador
            // do plugin, que pode remontar a máscara enquanto o Chrome digita.
            await page.evaluate(() => window.jQuery('.mascara-cpfcnpj').unmask());
            await page.type('#nrDocumento', plano.documento, { delay: 45 });
            if (await page.$eval('#nrDocumento', e => e.value.replace(/\D/g, '')) !== plano.documento) {
              throw new FalhaAm('PREENCHIMENTO_AM_DIVERGENTE');
            }

            etapa = 'captcha';
            const f = page.frames().find(f => f.url() === 'https://sistemas.sefaz.am.gov.br/GAE/html/recaptcha-script.html');
            if (!f) throw new FalhaAm('CAPTCHA_AM_AUSENTE');
            await f.waitForFunction(() => typeof grecaptcha !== 'undefined'
              && Object.keys(window.___grecaptcha_cfg?.clients ?? {}).length === 1
              && [...document.querySelectorAll('iframe')].some(e => e.title === 'reCAPTCHA'), { timeout: 15000 });

            etapa = 'reserva_desafio';
            await guarda.iniciarDesafio(() => {
              etapa = 'acionamento_desafio';
              return f.click('input.g-recaptcha');
            });

            etapa = 'resposta';
            const r = await Promise.race([guarda.resultado, new Promise(resolve => {
              timer = setTimeout(() => resolve(falha('RESULTADO_AM_NAO_CONFERIDO_SEM_REPETICAO')), 45000);
            })]);
            if (r.estado !== 'HTML_OFICIAL_CAPTURADO_NAO_HOMOLOGADO') {
              const codigo = r.codigo ?? 'FORMATO_AM_NAO_HOMOLOGADO';
              if (guarda.estado().posts === 0) throw new FalhaAm(codigo);
              return falhaConsulta(codigo);
            }

            etapa = 'original';
            await gravarPrivadoAm(dir, 'original.html', r.bytes);
            // A guarda da aba emissora permanece ativa. A nova aba imprime só respostas locais.
            await page.waitForNetworkIdle({ idleTime: 500, timeout: 5000 }).catch(() => {});
            await guarda.drenar();

            etapa = 'impressao';
            const brasao = await readFile(join(dir, 'brasao.jpg')), p = await browser.newPage();
            let pdf;
            try { pdf = await imprimirHtmlAm(p, r.bytes, brasao, plano.documento); } finally { await p.close(); }
            await gravarPrivadoAm(dir, 'impressao.pdf', pdf);

            etapa = 'entrega';
            await concluirArquivos(dir, r.bytes, pdf);
            return await entregaAm(dir, plano);
          } finally {
            clearTimeout(timer);
            // O callback do captcha pode chegar durante o encerramento. Bloqueie-o e
            // mantenha a interceptação até fechar a aba emissora.
            await guarda.parar();
            await page.close();
          }
        });
      } catch (e) {
        let codigo = 'ERRO_AM_NA_ETAPA';
        if (e instanceof FalhaAm) codigo = e.message;
        else if (e?.name === 'TimeoutError') codigo = 'TEMPO_LIMITE_AM';
        if ((guarda?.estado().posts ?? 0) === 0) {
          try {
            await rm(dir, { recursive: true });
            const pai = await open(base, 'r');
            try { await pai.sync(); } finally { await pai.close(); }
          } catch {
            return falhaConsulta('RESERVA_AM_NAO_LIBERADA', 'ATO_AM_A_CONFERIR_SEM_REPETICAO');
          }
          return { ...falhaConsulta(codigo, 'AM_NADA_ENVIADO'), posts: 0, recuperavel: true };
        }
        return falhaConsulta(codigo, 'ATO_AM_A_CONFERIR_SEM_REPETICAO');
      }
    },
  };
}

let atendimento;
async function atual() {
  if (!atendimento) {
    const [{ config }, { comChromeHonesto }] = await Promise.all([import('../config.js'), import('../navegador-honesto.js')]);
    atendimento = criarAtendimentoAm({ base: process.env.RPA_SEFAZ_AM_ATOS_DIR ?? '/estado/sefaz-am-api/atos',
      token: config.token, comChrome: comChromeHonesto });
  }
  return atendimento;
}
export async function pedirCertidaoAm(corpo) { return (await atual()).consultar(corpo); }
export async function recuperarCertidaoAm(corpo) { return (await atual()).recuperar(corpo); }
