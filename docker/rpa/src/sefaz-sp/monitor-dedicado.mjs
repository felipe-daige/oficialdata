/** Monitor do dedicado: mantém só por GET nativo, recusa sessão inválida/velha e não repete login. */
import { janelaExperimentoSp } from './experimento.mjs';
export function admissaoMonitorDedicadoSp(estado, agora = new Date()) {
  const idade = agora.getTime() - Date.parse(estado?.verificado_em);
  return janelaExperimentoSp(agora) && estado?.estado === 'APLICACAO_ATIVA' && estado?.pausado === false
    && estado?.servidor_confirmado === true && Number.isFinite(idade) && idade >= 0 && idade <= 360000;
}
export async function rodadaMonitorDedicadoSp({ anterior, agora = new Date(), verificar }) {
  if (!janelaExperimentoSp(agora)) return { ...anterior, estado: 'AGUARDANDO_JANELA_BRT', admissao: false, rede_nesta_rodada: false };
  if (anterior?.pausado) return { ...anterior, admissao: false, rede_nesta_rodada: false };
  let r;
  try { r = await verificar(); }
  catch { r = { estado: 'VERIFICACAO_INDETERMINADA', causa_tecnica: 'FALHA_NA_VERIFICACAO' }; }
  const ativo = r.estado === 'APLICACAO_ATIVA' && r.conteudo_autenticado?.mesma_rota === true
    && r.conteudo_autenticado?.formulario === true && r.conteudo_autenticado?.sair === true
    && r.conteudo_autenticado?.erro === false;
  const estado = { ...r, servidor_confirmado: ativo, pausado: !ativo, verificado_em: agora.toISOString(),
    rede_nesta_rodada: true, emissao: false, login_automatico: false };
  return { ...estado, admissao: admissaoMonitorDedicadoSp(estado, agora) };
}
