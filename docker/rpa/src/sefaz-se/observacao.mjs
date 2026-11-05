/** Prova limitada de recuperação; jamais autoriza emissão ou mantém sessão por tráfego. */
import { join } from 'node:path';
import { mkdir, readFile } from 'node:fs/promises';
import { abrirSe, gravarSe, lerCapturaSe, registrarSe, shaSe } from './arquivos.mjs';
import { conferirIntencaoSe } from './contrato.mjs';

export function conferirObservacaoSe(c, agora = Date.now()) {
  const p = conferirIntencaoSe(c?.intencao);
  if (!/^\/[\w/-]+$/.test(c.origem ?? '') || !c.origem.startsWith('/estado/sefaz-se-api/')
    || !/^[a-f0-9]{64}$/.test(c.origem.split('/').at(-1))
    || !/^\/(?:estado\/sefaz-se-api\/observacoes)\/[a-z0-9-]{8,80}$/.test(c.base ?? '')
    || !['CHECKPOINT_PRE_EMISSAO', 'CHECKPOINT_DOWNLOAD_REAUTENTICADO'].includes(c.credencial)
    || !Number.isFinite(Date.parse(c.nao_antes)) || !Number.isFinite(Date.parse(c.ate))
    || Date.parse(c.ate) - Date.parse(c.nao_antes) > 30 * 60000
    || agora < Date.parse(c.nao_antes) || agora > Date.parse(c.ate)
    || !Number.isSafeInteger(c.min_ocioso_ms) || c.min_ocioso_ms < 0
    || c.min_ocioso_ms > 24 * 3600000) throw Error('OBSERVACAO_SE_FORA_ESCOPO');
  return { ...c, intencao: p };
}

export async function observarRecuperacaoSe(config, { token, criarAtendimento, agora = Date.now() }) {
  const c = conferirObservacaoSe(config, agora), p = c.intencao;
  await abrirSe(c.origem.slice(0, c.origem.lastIndexOf('/')), p);
  if (!c.origem.endsWith('/' + shaSe('SE:' + p.pedido_id))) throw Error('OBSERVACAO_SE_ORIGEM_DIVERGENTE');
  const emissao = await lerCapturaSe(c.origem, token, 'EMISSAO_RETORNO');
  const retorno = JSON.parse(Buffer.from(emissao.bytes_base64, 'base64'));
  if (![200, 201].includes(emissao.http) || String(retorno?.dados?.nrCertidao) !== '719570'
    || String(retorno?.dados?.anoCertidao) !== '2026') throw Error('OBSERVACAO_SE_DOCUMENTO_DIVERGENTE');
  const credencial = await lerCapturaSe(c.origem, token, c.credencial);
  if (c.min_ocioso_ms) {
    const meta = JSON.parse(await readFile(join(c.origem, 'resultado.json'), 'utf8'));
    if (!Number.isFinite(Date.parse(meta.concluido_em)) || agora - Date.parse(meta.concluido_em) < c.min_ocioso_ms)
      throw Error('OBSERVACAO_SE_SEM_INTERVALO_OCIOSO');
  }
  // A pasta exclusiva é a reserva do experimento, persistente mesmo após queda/reinício.
  await mkdir(c.base, { mode: 0o700 });
  await gravarSe(c.base, 'observacao-reservada.json', JSON.stringify({ ...c, iniciado_em: new Date(agora).toISOString(),
    max_report_get: 2, max_a1_get: 1, max_emissoes: 0, tentativas_automaticas: 1 }));
  const { dir } = await abrirSe(c.base, p, true), registrar = registrarSe(dir, token);
  await gravarSe(dir, 'emissao.json', JSON.stringify({ ...p, documento_existente: '719570/2026', max_post: 0 }));
  await registrar('PROVENIENCIA_RECUPERACAO', { origem: c.origem, credencial: c.credencial,
    emissao_nesta_execucao: false, min_ocioso_ms: c.min_ocioso_ms });
  await registrar('EMISSAO_RETORNO', emissao);
  await registrar('CHECKPOINT_PRE_EMISSAO', credencial);
  const atendimento = await criarAtendimento({ base: c.base, token, emitir: false, recuperarSessaoReport: true });
  const r = await atendimento.recuperar(p), { pdf_base64, ...resumo } = r;
  await gravarSe(c.base, 'resultado-observacao.json', JSON.stringify({ ...resumo, documento_existente: '719570/2026',
    concluido_em: new Date().toISOString(), emissao_nova: false, fonte: c.origem }));
  return resumo;
}
