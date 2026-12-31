/**
 * API → sessões descartáveis → original. Um POST emissor por pedido, nunca dois: `emissao.json` é
 * criado com `wx` antes de transmitir, e reserva existente nunca abre outro navegador.
 *
 * Desde 09/12/2026 (abertura): qualquer CPF ou CNPJ; captcha que não fecha numa sessão abre outra
 * (até 3, nenhuma começa depois de 150 s; uma sessão medida leva ~90 s), enquanto NENHUM POST emissor
 * saiu e o orçamento de classificação do pedido (4 tarefas) não acabou. O Laravel espera 280 s. Recusa da origem ao POST emissor fica gravada e volta igual nos replays.
 */
import { readFile } from 'node:fs/promises';
import { join, dirname } from 'node:path';
import { createHash } from 'node:crypto';
import { conferirIntencaoAl } from './entrega.mjs';
import { abrirAl, gravarAl, registrarAl, retornoCapturadoAl } from './arquivos.mjs';
import { vigiarAl, planoAl, extrairPdfAl, mensagemRecusaAl } from './medicao.mjs';
import { prepararFormularioAl, resolverDesafioAl, submeterAl } from './navegacao.mjs';
import { adquirirTravaAl } from './trava.mjs';
const falha = (codigo, extra = {}) => ({ estado: 'FALHA', codigo, recuperavel: false, ...extra });
const sha = b => createHash('sha256').update(b).digest('hex');
// 21/12/2026: o 2Captcha errou 2 de 2 respostas do enunciado das rodas; 4 tarefas não fechavam uma sessão.
const MAX_TAREFAS_AL = 6;
async function esperar(p, ms) {
  let t;try { return await Promise.race([p, new Promise(r => { t = setTimeout(() => r(falha('AL_TEMPO_ESGOTADO_SEM_REPETICAO')), ms); })]); }
  finally { clearTimeout(t); }
}
async function existe(dir, nome) {
  try { await readFile(join(dir, nome));return true; } catch (e) { if (e.code === 'ENOENT') return false;throw e; }
}
const recusaGravada = r => falha('AL_NAO_EMITIU', { origem_respondeu: true, http: r.http ?? null, mensagem_origem: r.mensagem_origem ?? null });
export function criarAtendimentoAl({ base, token, comChrome, emitir = false, autorizacao = null, classificar,
  preparar = prepararFormularioAl, resolver = resolverDesafioAl, submeter = submeterAl, vigiar = vigiarAl, limiteEsperaMs = 45000,
  maxSessoes = 3, prazoNovaSessaoMs = 150000, agora = Date.now } = {}) {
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
      if (await existe(dir, 'recusa.json')) return recusaGravada(JSON.parse(await readFile(join(dir, 'recusa.json'), 'utf8')));
      return await finalizar(dir, p, true);
    } catch { return falha('AL_CHECKPOINT_INDISPONIVEL_OU_INDETERMINADO_SEM_REEMISSAO'); }
    finally { await liberar?.(); }
  };
  // Uma sessão de navegador: reserva → desafio → validação → (no máximo) um POST emissor.
  const sessao = async ({ dir, p, plano, privado, numero, restantes, gasto }) => comChrome('sefaz-al-api', async page => {
    let etapa = 'PREPARAR_FORMULARIO';
    const guarda = await vigiar(page, plano, {
      reservar: async () => { await gravarAl(dir, `desafio-${numero}.json`, JSON.stringify({ iniciado_em: new Date().toISOString() }));await privado('SESSAO_ANTES', { sessao: numero, cookies: await page.browserContext().cookies() }); },
      marcarValidacao: d => gravarAl(dir, `validacao-${numero}.json`, JSON.stringify(d)),
      marcarEmissao: async d => {
        // Checkpoint íntegro e cifrado ANTES de continuar o POST à origem; `wx` impede segundo POST no pedido.
        await privado('CHECKPOINT_PRE_EMISSAO', { ...p, sessao: numero, cookies: await page.browserContext().cookies(), reservado_em: new Date().toISOString() });
        await gravarAl(dir, 'emissao.json', JSON.stringify({ ...d, pedido_id: p.pedido_id, responsavel_id: p.responsavel_id, sessao: numero }));
      }, privado,
    });
    try {
      await preparar(page, p);
      let custo = { estado: 'NAO_INICIADO', tarefas: 0, custo_usd: 0 };
      etapa = 'DESAFIO';await guarda.iniciarDesafio(async () => {
        custo = await resolver(page, { classificar: imagem => classificar(imagem, privado), registrar: privado, limite: restantes });
        await privado('CLASSIFICACAO_SESSAO', { sessao: numero, ...custo });
      });
      if (custo.estado !== 'TOKEN_NATIVO') return { repetir: 'AL_CAPTCHA_NAO_CONCLUIDO_SEM_EMISSAO', custo };
      etapa = 'VALIDACAO';const callback = await esperar(guarda.validacao, limiteEsperaMs);
      await privado('CALLBACK_CONFERIDO', callback);
      if (callback.ok !== true) return { repetir: typeof callback.http === 'number'
        ? 'AL_VALIDACAO_RECUSADA_SEM_EMISSAO' : 'AL_VALIDACAO_INDETERMINADA_SEM_EMISSAO', custo };
      // Soma das sessões gravada antes do POST: o resultado do ato carrega o custo do captcha.
      await gravarAl(dir, 'classificacao.json', JSON.stringify({ estado: 'TOKEN_NATIVO', sessoes: numero,
        tarefas: gasto.tarefas + (custo.tarefas ?? 0), custo_usd: gasto.conhecido && typeof custo.custo_usd === 'number' ? gasto.usd + custo.custo_usd : null,
        custo_parcial_usd: gasto.usd + (custo.custo_parcial_usd ?? 0) }));
      etapa = 'EMITIR';await guarda.emitir(() => submeter(page));
      const r = await esperar(guarda.resultado, limiteEsperaMs);
      if (typeof r.http !== 'number' || !r.bytes) return { fim: falha('AL_EMISSAO_INDETERMINADA_SEM_REPETICAO') };
      if (r.http !== 200 || !extrairPdfAl(r.bytes)) {
        // A origem respondeu ao único POST sem certidão (ex.: débito): veredito dela, não repetimos.
        const recusa = { http: r.http, mensagem_origem: mensagemRecusaAl(r.bytes), registrado_em: new Date().toISOString() };
        await gravarAl(dir, 'recusa.json', JSON.stringify(recusa));return { fim: recusaGravada(recusa) };
      }
      etapa = 'ARQUIVAR';return { fim: await finalizar(dir, p) };
    } catch (erro) {
      await privado('FALHA_TECNICA', { sessao: numero, etapa, nome: erro.name, mensagem: erro.message, pilha: erro.stack }).catch(() => {});
      return { erro };
    } finally { await guarda.fechar(); }
  });
  return { recuperar, async consultar(corpo) {
    let p, dir, liberar, liberarBrowser, privado;
    try { p = conferirIntencaoAl(corpo); }
    catch { return falha('INTENCAO_AL_INVALIDA'); }
    try { await abrirAl(base, p);return await recuperar(p); }
    catch (e) { if (e.code !== 'ENOENT') return falha('INTENCAO_AL_CONFLITANTE'); }
    if (!emitir) return falha('EMISSAO_AL_EM_MANUTENCAO');
    // Autorização paga por pedido: objeto nominal (prova manual) ou função autônoma com teto mensal.
    const aut = typeof autorizacao === 'function' ? await autorizacao(p) : autorizacao;
    if (typeof autorizacao === 'function' && !aut) return falha('AL_TETO_MENSAL_CAPTCHA_SEM_EMISSAO');
    if (!aut || aut.pedido_id !== p.pedido_id || aut.responsavel_id !== p.responsavel_id
      || aut.documento !== p.documento || !Number.isInteger(aut.maximo_tarefas)
      || aut.maximo_tarefas < 1 || aut.maximo_tarefas > MAX_TAREFAS_AL || typeof classificar !== 'function')
      return falha('AL_AUTORIZACAO_CLASSIFICACAO_AUSENTE');
    const inicio = agora();
    try {
      ({ dir } = await abrirAl(base, p, true));
      liberar = await adquirirTravaAl(join(dir, 'operacao.lock'));
      liberarBrowser = await adquirirTravaAl(join(base, 'navegador.lock'));
      privado = registrarAl(dir, token);const plano = planoAl(p.documento);
      await gravarAl(dir, 'autorizacao.json', JSON.stringify(aut));
      const gasto = { tarefas: 0, usd: 0, conhecido: true };let ultimo = 'AL_CAPTCHA_NAO_CONCLUIDO_SEM_EMISSAO';
      for (let numero = 1; numero <= maxSessoes; numero++) {
        const restantes = aut.maximo_tarefas - gasto.tarefas;
        if (restantes < 1 || (numero > 1 && agora() - inicio > prazoNovaSessaoMs)) break;
        const r = await sessao({ dir, p, plano, privado, numero, restantes, gasto });
        if (r.fim) return r.fim;
        // Exceção depois de reservar o POST emissor: o ato pode ter saído; nunca repetir.
        if (r.erro || await existe(dir, 'emissao.json')) return falha('AL_ATO_INDETERMINADO_CONFERIR_CHECKPOINT_SEM_REEMISSAO');
        gasto.tarefas += r.custo?.tarefas ?? 0;gasto.usd += r.custo?.custo_parcial_usd ?? 0;
        if (typeof r.custo?.custo_usd !== 'number') gasto.conhecido = false;
        ultimo = r.repetir;
      }
      return falha(ultimo, { tarefas: gasto.tarefas, custo_parcial_usd: gasto.usd });
    } catch (erro) {
      await privado?.('FALHA_TECNICA', { etapa: 'PEDIDO', nome: erro.name, mensagem: erro.message, pilha: erro.stack }).catch(() => {});
      return falha('AL_ATO_INDETERMINADO_CONFERIR_CHECKPOINT_SEM_REEMISSAO');
    }
    finally {
      await liberarBrowser?.();await liberar?.();
    }
  } };
}
/**
 * Modo autônomo (09/12/2026): cada pedido ganha a própria autorização (até 6 tarefas) se o livro
 * do mês couber no teto `RPA_SEFAZ_AL_TETO_USD_MES` (padrão US$ 5). A reserva conta o pior caso
 * (6 × US$ 0,006 medidos) e fica no livro mesmo que o processo caia: gasto nunca é subcontado.
 * Mesmo desenho do SC (`criarAutorizacaoAutonomaSc`).
 */
export function criarAutorizacaoAutonomaAl({ livro, tetoUsd = 5, reservaUsd = 0.036, agora = () => Date.now(), ler = readFile, anexar }) {
  return async p => {
    const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
    const linhas = (await ler(livro, 'utf8').catch(() => '')).split('\n').filter(Boolean).map(l => { try { return JSON.parse(l); } catch { return {}; } });
    const gasto = linhas.filter(l => l.mes === mes).reduce((t, l) => t + (Number(l.reserva_usd) || 0), 0);
    if (gasto + reservaUsd > tetoUsd + 1e-9) return null;
    await anexar(livro, JSON.stringify({ mes, ts: new Date(agora()).toISOString(), pedido_id: p.pedido_id, reserva_usd: reservaUsd }) + '\n');
    return { pedido_id: p.pedido_id, responsavel_id: p.responsavel_id, documento: p.documento, maximo_tarefas: MAX_TAREFAS_AL, autonomo: true };
  };
}
let atendimento;
async function atual() {
  if (!atendimento) {
    const [{ config }, { comChromeHonesto }, { criarClassificadorAl }] = await Promise.all([import('../config.js'), import('../navegador-honesto.js'), import('./classificador.mjs')]);
    const chave = process.env.RPA_SEFAZ_AL_CLASSIFICADOR_CHAVE;
    const base = process.env.RPA_SEFAZ_AL_ATOS_DIR ?? '/estado/sefaz-al-api/atos';
    let autorizacao = null;
    if (process.env.RPA_SEFAZ_AL_AUTONOMO === '1' && typeof chave === 'string' && chave.length >= 16) {
      const { appendFile } = await import('node:fs/promises');
      autorizacao = criarAutorizacaoAutonomaAl({ livro: join(dirname(base), 'autonomo-livro.jsonl'),
        tetoUsd: Number(process.env.RPA_SEFAZ_AL_TETO_USD_MES) || 5, anexar: appendFile });
    } else if (process.env.RPA_SEFAZ_AL_AUTORIZACAO) autorizacao = JSON.parse(await readFile(process.env.RPA_SEFAZ_AL_AUTORIZACAO, 'utf8'));
    atendimento = criarAtendimentoAl({ base, token: config.token,
      comChrome: comChromeHonesto, emitir: process.env.RPA_SEFAZ_AL_EMITIR === 'true', autorizacao,
      classificar: chave ? criarClassificadorAl({ chave }) : null });
  }
  return atendimento;
}
export async function pedirCertidaoAl(corpo) { return (await atual()).consultar(corpo); }
export async function recuperarCertidaoAl(corpo) { return (await atual()).recuperar(corpo); }
