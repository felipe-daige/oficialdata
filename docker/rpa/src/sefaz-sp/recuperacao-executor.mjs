/** Cookie persistente é diagnóstico, nunca autorização para atender ou prova de login. */
export function planoRecuperacaoExecutorSp({ anterior, chrome, cookieGovbrPresente, servidorConfirmado = false }) {
  const reiniciado = !!anterior?.chrome && (anterior.chrome.pid !== chrome.pid || anterior.chrome.inicio !== chrome.inicio);
  const cookiePerdido = anterior?.cookie_govbr_presente === true && cookieGovbrPresente === false;
  const pendente = anterior?.recuperacao_pendente === true;
  const precisa = reiniciado || cookiePerdido || pendente || !servidorConfirmado;
  return { chrome: { pid: chrome.pid, inicio: chrome.inicio }, cookie_govbr_presente: cookieGovbrPresente,
    reinicio_observado: reiniciado, perda_cookie_observada: cookiePerdido, recuperacao_pendente: pendente,
    estado: reiniciado || cookiePerdido || pendente ? 'RECUPERACAO_OFICIAL_NECESSARIA' : servidorConfirmado ? 'SERVIDOR_CONFIRMADO_REVALIDAR_FRESCOR' : 'AUTENTICACAO_NAO_COMPROVADA',
    admissao: false, revalidar_servidor: precisa, autenticar_automaticamente: false,
    proximo_passo: 'REENTRADA_OFICIAL_UNICA; SE_LOGIN_REQUERIDO_USAR_AUTENTICADOR_OFICIAL_HOMOLOGADO',
    autenticador_autonomo_homologado: false, reinjetar_cookies_antigos: false, repetir_login: false,
    limite: 'Não depende de sessão permanente; recuperação automática só pode ser ativada após prova do autenticador oficial. Cookie presente não prova validade.' };
}
export async function recuperarExecutorOficialSp({ plano, janela, reservar, verificar }) {
  if (!plano.reinicio_observado && !plano.perda_cookie_observada && !plano.recuperacao_pendente) return null;
  if (!janela) return { estado: 'AGUARDANDO_JANELA_PARA_RECUPERACAO', admissao: false, rede_nesta_rodada: false };
  try { await reservar(); }
  catch (e) { if (e.code === 'EEXIST') return { estado: 'RECUPERACAO_JA_TENTADA_SEM_LOOP', admissao: false, rede_nesta_rodada: false };throw e; }
  return verificar(); // GET/reentrada oficial limitada; nunca login, captcha ou emissão.
}
