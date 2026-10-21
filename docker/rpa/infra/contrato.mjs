/** Contrato comum sem lógica de portal, solver ou credenciais. */
import { isAbsolute, normalize, relative } from 'node:path';
const id = x => typeof x === 'string' && /^[a-z][a-z0-9_-]{1,63}$/.test(x);
const exigir = (ok, erro) => { if (!ok) throw Error(erro); };
export const dentro = (raiz, caminho) => {
  if (!isAbsolute(raiz) || !isAbsolute(caminho) || normalize(caminho) !== caminho) return false;
  const rel = relative(raiz, caminho);
  return rel !== '' && rel !== '..' && !rel.startsWith('../') && !isAbsolute(rel);
};
export function validarManifesto(m) {
  exigir(m?.versao === 1 && id(m.id) && id(m.no) && id(m.identidade), 'Identificação inválida');
  exigir(['persistente', 'descartavel', 'externo'].includes(m.modo), 'Modo inválido');
  exigir(['humana', 'servico', 'sem_login'].includes(m.sessao), 'Sessão inválida');
  exigir(typeof m.perfil === 'string' && isAbsolute(m.perfil) && normalize(m.perfil) === m.perfil, 'Perfil inválido');
  exigir(Number.isInteger(m.limite_tarefas) && m.limite_tarefas > 0 && m.limite_tarefas <= 8, 'Limite inválido');
  exigir(m.sandbox === undefined || ['chrome', 'container'].includes(m.sandbox), 'Isolamento inválido');
  if (m.modo !== 'externo') {
    exigir(dentro(m.raiz_perfis ?? '', m.perfil), 'Perfil fora do volume autorizado');
    exigir(isAbsolute(m.executavel ?? '') && /^:\d{1,3}$/.test(m.display ?? ''), 'Executável/display inválido');
    exigir(m.cdp === 'loopback', 'CDP deve ser loopback');
  } else exigir(['loopback', 'consentido'].includes(m.cdp), 'CDP externo inválido');
  exigir(typeof m.reinicio_automatico === 'boolean', 'Política de reinício ausente');
  exigir(m.adocao_abas === undefined || typeof m.adocao_abas === 'boolean', 'Adoção de abas inválida');
  exigir(!m.adocao_abas || (m.modo === 'externo' && m.cdp === 'consentido' && m.sessao === 'humana'), 'Adoção exige Chrome humano consentido');
  exigir(!(m.modo === 'externo' && m.reinicio_automatico), 'Chrome externo não pode ser reiniciado');
  return structuredClone(m);
}
export function validarCatalogo(manifestos) {
  const ids = new Set(), perfis = new Set();
  for (const bruto of manifestos) {
    const m = validarManifesto(bruto), chave = `${m.no}/${m.id}`, perfil = `${m.no}/${m.perfil}`;
    exigir(!ids.has(chave) && !perfis.has(perfil), 'Instância ou perfil compartilhado indevidamente');
    ids.add(chave); perfis.add(perfil);
  }
  return manifestos.map(validarManifesto);
}
export function decidirRecuperacao(m, s, agora = Date.now()) {
  validarManifesto(m);
  if (s.duplicado || s.processo === 'duplicado') return 'CONFLITO_DE_PERFIL';
  if (!['vivo', 'ausente', 'duplicado'].includes(s.processo)) return 'ESTADO_DESCONHECIDO';
  if (s.ocupado || s.leases > 0) return 'EM_USO';
  if (['expirada', 'aguardando_humano'].includes(s.sessao)) return 'AGUARDANDO_INTERVENCAO_HUMANA';
  if (s.processo === 'vivo' && m.cdp === 'consentido' && s.cdp === 'desconhecido') return 'OBSERVACAO_RESTRITA';
  if (s.processo === 'vivo') return s.cdp === 'ok' ? 'OBSERVAR_PROVA_FUNCIONAL' : 'FALHA_CDP';
  if (m.modo === 'externo' || !m.reinicio_automatico) return 'INTERVENCAO_OPERACIONAL';
  if (s.pausa_ate > agora) return 'PAUSADO';
  const falhas = Math.max(0, Math.min(6, s.falhas ?? 0));
  const espera = falhas >= 6 ? 21600000 : Math.min(3600000, 600000 * 2 ** Math.max(0, falhas - 1));
  if (s.ultima_tentativa && agora - s.ultima_tentativa < espera) return 'COOLDOWN';
  return 'INICIAR';
}
export function sinalPublico(m, estado, prova, agora = Date.now()) {
  validarManifesto(m);
  const medida = Date.parse(prova?.aferido_em), validade = Date.parse(prova?.valido_ate);
  const valida = Number.isFinite(medida) && medida <= agora && validade > agora
    && ['formulario', 'consulta'].includes(prova?.nivel) && ['ok', 'falha'].includes(prova?.estado);
  return {
    versao: 1, instancia: m.id, no: m.no, observado_em: new Date(agora).toISOString(),
    processo: ['vivo', 'ausente', 'duplicado'].includes(estado.processo) ? estado.processo : 'desconhecido',
    cdp: ['ok', 'falha', 'aguardando_humano'].includes(estado.cdp) ? estado.cdp : 'desconhecido',
    sessao: ['nao_aplicavel', 'desconhecida', 'ativa', 'expirada', 'aguardando_humano'].includes(estado.sessao)
      ? estado.sessao : 'desconhecida',
    funcional: valida
      ? { nivel: prova.nivel, estado: prova.estado, aferido_em: prova.aferido_em, valido_ate: prova.valido_ate }
      : { nivel: 'nenhum', estado: 'desconhecido', aferido_em: null, valido_ate: null },
    motivo: decidirRecuperacao(m, estado, agora), proxima_tentativa_em: null,
  };
}
