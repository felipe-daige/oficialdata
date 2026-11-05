/** Monitor do dedicado: mantém só por GET nativo, recusa sessão inválida/velha e não repete login. */
import { janelaExperimentoSp } from './experimento.mjs';
/** Leitura local só da aba principal; não inicializa/aguarda iframes do hCaptcha. */
export async function lerAbaMonitorSp(cdp) {
  const { targetInfos } = await cdp.send('Target.getTargets');
  let formulario = false;const erros = new Set();
  for (const target of targetInfos) {
    if (target.type !== 'page') continue;
    let u;try { u = new URL(target.url); } catch { continue; }
    if (u.protocol !== 'https:' || !['sso.acesso.gov.br', 'www4.fazenda.sp.gov.br'].includes(u.hostname)) continue;
    let session;
    try {
      session = (await cdp.send('Target.attachToTarget', { targetId: target.targetId, flatten: true })).sessionId;
      const r = await cdp.send('Runtime.evaluate', { expression: `(()=>{const t=document.body?.textContent??'';return {
        formulario:location.hostname==='www4.fazenda.sp.gov.br'&&!!document.querySelector('#formEmitir #tipoDocumento')
          &&[...document.querySelectorAll('button')].some(b=>b.textContent.trim()==='Sair')
          &&!/HTTP ERROR 500|Problema \\(20\\)|Failed to resume the session/i.test(t),
        erros:location.hostname==='sso.acesso.gov.br'?[...new Set((document.body?.innerText??'').match(/ERL[0-9]{7}/g)??[])]:[]
      }})()`, returnByValue: true, timeout: 3000 }, session);
      if (r.exceptionDetails || typeof r.result?.value?.formulario !== 'boolean') throw Error('DOM_MONITOR_SP_INDETERMINADO');
      formulario ||= r.result.value.formulario;
      for (const erro of r.result.value.erros ?? []) if (/^ERL\d{7}$/.test(erro)) erros.add(erro);
    } finally {
      if (session) await cdp.send('Target.detachFromTarget', { sessionId: session }).catch(() => {});
    }
  }
  return { formulario, erros_govbr: [...erros] };
}
export function esperaLoginMonitorSp(aba, agora = new Date()) {
  return { estado: aba.erros_govbr?.length ? 'LOGIN_GOVBR_RECUSADO' : 'AGUARDANDO_LOGIN_COMPROVADO',
    erros_govbr: aba.erros_govbr ?? [], servidor_confirmado: false, admissao: false,
    rede_nesta_rodada: false, emissao: false, login_automatico: false, observado_em: agora.toISOString() };
}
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
