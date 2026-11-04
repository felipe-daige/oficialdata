/** Uma leitura por disparo do timer; nunca navega, prepara login ou emite. */
import { readFile, mkdir, writeFile, rename, appendFile } from 'node:fs/promises';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { amostrar } from './monitor.mjs';

export function avaliarBatimento(anterior, agoraMs, tetoMs = 900000) {
  const instante = Date.parse(anterior?.observado_em ?? '');
  if (!Number.isFinite(instante)) return 'SEM_BATIMENTO';
  if (instante > agoraMs + 60000) return 'RELOGIO_A_CONFERIR';
  return agoraMs - instante > tetoMs ? 'ATRASADO' : 'RECENTE';
}

export function ponteEDomObservados(medido) {
  const dom = medido.pe?.dom ?? [];
  // O erro de logout pertence a outra rota/aba. Formulário reconhecido não o apaga,
  // mas impede tratar esse erro antigo como prova de que todo o portal está deslogado.
  const formulario = dom.some(e => ['FORMULARIO_PORTAL_NEGATIVA', 'FORMULARIO_GPF'].includes(e));
  const intervencao = dom.some(e => ['AGUARDANDO_LOGIN_HUMANO', 'AGUARDANDO_CADASTRO_HUMANO',
    'ERRO_APLICACAO', 'ERRO_RETORNO_LOGOUT', 'ERRO_AUTENTICACAO'].includes(e)
      && !(e === 'ERRO_RETORNO_LOGOUT' && formulario));
  return medido.sp?.conexao === 'CONEXAO_EXISTENTE' && medido.pe?.conexao === 'CONEXAO_EXISTENTE'
    && dom.length > 0 && !intervencao;
}

export async function sondarPassivamente({ token, diretorio, coleta = amostrar, agora = () => Date.now() }) {
  if (!/^\/estado\/sefaz-estaduais\/monitor-passivo(?:-[a-z0-9-]+)?$/.test(diretorio ?? '')) throw Error('DIRETORIO_INVALIDO');
  await mkdir(diretorio, { recursive: true, mode: 0o700 });
  const destino = join(diretorio, 'estado.json');
  let anterior;
  try { anterior = JSON.parse(await readFile(destino, 'utf8')); } catch {}
  const agoraMs = agora();
  const medido = await coleta({ token });
  const ok = ponteEDomObservados(medido);
  const avisosOrigens = ['df', 'ma', 'ce'].flatMap(uf => {
    const o = medido.origens?.[uf];
    if (!o) return [`${uf.toUpperCase()}:SEM_COLETA`];
    return [...(['df', 'ce'].includes(uf) && o.processo?.estado !== 'ATENDENTE_RESPONDE' ? [`${uf.toUpperCase()}:ATENDENTE_SEM_RESPOSTA`] : []),
      ...(uf === 'ce' && o.funcional?.estado !== 'ENTREGAS_ARQUIVADAS_CONFERIDAS' ? ['CE:ENTREGA_NAO_CONFERIDA'] : []),
      ...(o.origem?.estado !== 'HTTP_ACESSIVEL' ? [`${uf.toUpperCase()}:ORIGEM_SEM_GET_2XX`] : [])];
  });
  const estado = { ...medido, batimento_anterior: avaliarBatimento(anterior, agoraMs),
    avisos_manutencao_sp: medido.sp?.manutencao_aplicacao?.autenticacao_atual === 'GET_AUTENTICADO_OBSERVADO'
      ? [] : ['SP:MANUTENCAO_SEM_PROVA_ATUAL'],
    avisos_origens: avisosOrigens,
    avisos_dom_pe: [...new Set((medido.pe?.dom ?? []).filter(e => e === 'ERRO_RETORNO_LOGOUT'))],
    saude_tecnica: ok ? 'PONTE_E_DOM_OBSERVADOS' : 'INTERVENCAO_OU_DIAGNOSTICO',
    falhas_consecutivas: ok ? 0 : Math.min(1000000, (Number(anterior?.falhas_consecutivas) || 0) + 1),
    autenticacao_servidor: 'NAO_MEDIDA', disponibilidade_funcional: 'NAO_MEDIDA',
    login_automatico: false, emissao: false, navegacao_solicitada: false, gate_aberto: false };
  const tmp = join(diretorio, `estado-${process.pid}.tmp`);
  await writeFile(tmp, JSON.stringify(estado), { mode: 0o600 });
  await rename(tmp, destino);
  await appendFile(join(diretorio, `observacoes-${new Date(agoraMs).toISOString().slice(0, 7)}.jsonl`), JSON.stringify(estado) + '\n', { mode: 0o600 });
  return estado;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const { config } = await import('../config.js');
  sondarPassivamente({ token: config.token, diretorio: process.env.RPA_ESTADUAIS_MONITOR_DIR })
    .then(r => console.log(JSON.stringify({ evento: 'ESTADUAIS_MONITOR_PASSIVO', saude_tecnica: r.saude_tecnica,
      batimento_anterior: r.batimento_anterior, falhas_consecutivas: r.falhas_consecutivas,
      avisos_dom_pe: r.avisos_dom_pe,
      manutencao_sp: r.sp?.manutencao_aplicacao,
      avisos_manutencao_sp: r.avisos_manutencao_sp,
      origens: r.origens,
      avisos_origens: r.avisos_origens,
      observado_em: r.observado_em, emissao: false })))
    .catch(() => { console.error('ESTADUAIS_MONITOR_PASSIVO_FALHOU');process.exitCode = 2; });
}
