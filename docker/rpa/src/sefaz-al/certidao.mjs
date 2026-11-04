/** API → uma sessão descartável → original. Existência da reserva impede qualquer reemissão. */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { conferirIntencaoAl } from './entrega.mjs';
import { abrirAl, gravarAl, registrarAl, retornoCapturadoAl } from './arquivos.mjs';
import { vigiarAl, planoAl, extrairPdfAl } from './medicao.mjs';
import { prepararFormularioAl, resolverDesafioAl, submeterAl } from './navegacao.mjs';
import { adquirirTravaAl } from './trava.mjs';
const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
const sha = b => createHash('sha256').update(b).digest('hex');
async function esperar(p, ms) {
  let t;try { return await Promise.race([p, new Promise(r => { t = setTimeout(() => r(falha('AL_TEMPO_ESGOTADO_SEM_REPETICAO')), ms); })]); }
  finally { clearTimeout(t); }
}
async function existe(dir, nome) {
  try { await readFile(join(dir, nome));return true; } catch (e) { if (e.code === 'ENOENT') return false;throw e; }
}
export function criarAtendimentoAl({ base, token, comChrome, emitir = false, autorizacao = null, classificar,
  preparar = prepararFormularioAl, resolver = resolverDesafioAl, submeter = submeterAl, vigiar = vigiarAl, limiteEsperaMs = 45000 } = {}) {
  const finalizar = async (dir, p, recuperacao = false) => {
    if (!await existe(dir, 'resultado.json')) {
      const post = JSON.parse(await readFile(join(dir, 'emissao.json'), 'utf8'));
      const r = await retornoCapturadoAl(dir, token);
      if (post.documento !== p.documento || r.http !== 200) throw Error('RETORNO_AL_NAO_CONFERIDO');
      const pdf = extrairPdfAl(Buffer.from(r.bytes_base64, 'base64'));if (!pdf) throw Error('PDF_AL_AUSENTE');
      if (await existe(dir, 'original.pdf')) {
        if (!pdf.equals(await readFile(join(dir, 'original.pdf')))) throw Error('ORIGINAL_AL_DIVERGENTE');
      } else await gravarAl(dir, 'original.pdf', pdf);
      let custo = { custo_usd: null, motivo: 'CLASSIFICACAO_INDETERMINADA_CONFERIR_LEDGER' };
      if (await existe(dir, 'classificacao.json')) custo = JSON.parse(await readFile(join(dir, 'classificacao.json'), 'utf8'));
      await gravarAl(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', sha256: sha(pdf),
        proveniencia: 'RETORNO_ORIGEM_DA_INTENCAO', emissao_nova: true, custo,
        concluido_em: new Date().toISOString(), identidade_e_escopo: 'CONFERENCIA_OBRIGATORIA_NO_PROVIDER' }));
    }
    const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
    const pdf = await readFile(join(dir, 'original.pdf'));
    if (pdf.length > 5 * 1024 * 1024 || pdf.subarray(0, 5).toString() !== '%PDF-' || meta.sha256 !== sha(pdf)) throw Error('ORIGINAL_AL_DIVERGENTE');
    return { ...meta, estado: 'SUCESSO', pdf_base64: pdf.toString('base64'), recuperacao: recuperacao ? 'CHECKPOINT_LOCAL_SEM_ORIGEM' : null, emissao_nova: !recuperacao };
  };
  const recuperar = async corpo => {
    let liberar;
    try {
      const { dir, p } = await abrirAl(base, corpo);liberar = await adquirirTravaAl(join(dir, 'operacao.lock'));
      return await finalizar(dir, p, true);
    } catch { return falha('AL_CHECKPOINT_INDISPONIVEL_OU_INDETERMINADO_SEM_REEMISSAO'); }
    finally { await liberar?.(); }
  };
  return { recuperar, async consultar(corpo) {
    let p, dir, liberar, liberarBrowser, privado, etapa = 'RESERVAR';
    try { p = conferirIntencaoAl(corpo); }
    catch { return falha('INTENCAO_AL_INVALIDA'); }
    try { await abrirAl(base, p);return await recuperar(p); }
    catch (e) { if (e.code !== 'ENOENT') return falha('INTENCAO_AL_CONFLITANTE'); }
    if (!emitir) return falha('EMISSAO_AL_EM_MANUTENCAO');
    // A autorização paga é nominal, limitada e vinculada a uma intenção; nunca um limite global renovável.
    if (!autorizacao || autorizacao.pedido_id !== p.pedido_id || autorizacao.responsavel_id !== p.responsavel_id
      || autorizacao.documento !== p.documento || !Number.isInteger(autorizacao.maximo_tarefas)
      || autorizacao.maximo_tarefas < 1 || autorizacao.maximo_tarefas > 2 || typeof classificar !== 'function')
      return falha('AL_AUTORIZACAO_CLASSIFICACAO_AUSENTE');
    try {
      ({ dir } = await abrirAl(base, p, true));
      liberar = await adquirirTravaAl(join(dir, 'operacao.lock'));
      liberarBrowser = await adquirirTravaAl(join(base, 'navegador.lock'));
      privado = registrarAl(dir, token);const plano = planoAl(p.documento);
      await gravarAl(dir, 'autorizacao.json', JSON.stringify(autorizacao));
      return await comChrome('sefaz-al-api', async page => {
        const guarda = await vigiar(page, plano, {
          reservar: async () => { await gravarAl(dir, 'desafio.json', JSON.stringify({ iniciado_em: new Date().toISOString() }));await privado('SESSAO_ANTES', { cookies: await page.browserContext().cookies() }); },
          marcarValidacao: d => gravarAl(dir, 'validacao.json', JSON.stringify(d)),
          marcarEmissao: async d => {
            // Checkpoint íntegro e cifrado ANTES de continuar o POST à origem.
            await privado('CHECKPOINT_PRE_EMISSAO', { ...p, cookies: await page.browserContext().cookies(), reservado_em: new Date().toISOString() });
            await gravarAl(dir, 'emissao.json', JSON.stringify({ ...d, pedido_id: p.pedido_id, responsavel_id: p.responsavel_id }));
          }, privado,
        });
        try {
          etapa = 'PREPARAR_FORMULARIO';await preparar(page, p);
          let custo;
          etapa = 'DESAFIO';await guarda.iniciarDesafio(async () => {
            custo = await resolver(page, { classificar: imagem => classificar(imagem, privado), registrar: privado, limite: autorizacao.maximo_tarefas });
            await gravarAl(dir, 'classificacao.json', JSON.stringify(custo));
          });
          if (custo.estado !== 'TOKEN_NATIVO') return falha('AL_DESAFIO_NAO_CONCLUIDO_SEM_REPETICAO');
          const callback = await esperar(guarda.validacao, limiteEsperaMs);
          await privado('CALLBACK_CONFERIDO', callback);
          if (callback.ok !== true) return falha(callback.success_backend === false
            ? 'AL_VALIDACAO_RECUSADA_SEM_EMISSAO' : 'AL_VALIDACAO_INDETERMINADA_SEM_REPETICAO');
          etapa = 'EMITIR';await guarda.emitir(() => submeter(page));
          const r = await esperar(guarda.resultado, limiteEsperaMs);
          if (r.http !== 200 || !r.bytes) return falha('AL_EMISSAO_INDETERMINADA_SEM_REPETICAO');
          etapa = 'ARQUIVAR';return await finalizar(dir, p);
        } finally { await guarda.fechar(); }
      });
    } catch (erro) {
      await privado?.('FALHA_TECNICA', { etapa, nome: erro.name, mensagem: erro.message, pilha: erro.stack }).catch(() => {});
      return falha('AL_ATO_INDETERMINADO_CONFERIR_CHECKPOINT_SEM_REEMISSAO');
    }
    finally {
      await liberarBrowser?.();await liberar?.();
    }
  } };
}
let atendimento;
async function atual() {
  if (!atendimento) {
    const [{ config }, { comChromeHonesto }, { criarClassificadorAl }] = await Promise.all([import('../config.js'), import('../navegador-honesto.js'), import('./classificador.mjs')]);
    // Nenhuma autorização paga implícita em variáveis de ambiente; arquivo nominal explícito.
    let autorizacao = null;
    if (process.env.RPA_SEFAZ_AL_AUTORIZACAO) autorizacao = JSON.parse(await readFile(process.env.RPA_SEFAZ_AL_AUTORIZACAO, 'utf8'));
    const chave = process.env.RPA_SEFAZ_AL_CLASSIFICADOR_CHAVE;
    atendimento = criarAtendimentoAl({ base: process.env.RPA_SEFAZ_AL_ATOS_DIR ?? '/estado/sefaz-al-api/atos', token: config.token,
      comChrome: comChromeHonesto, emitir: process.env.RPA_SEFAZ_AL_EMITIR === 'true', autorizacao,
      classificar: chave ? criarClassificadorAl({ chave }) : null });
  }
  return atendimento;
}
export async function pedirCertidaoAl(corpo) { return (await atual()).consultar(corpo); }
export async function recuperarCertidaoAl(corpo) { return (await atual()).recuperar(corpo); }
