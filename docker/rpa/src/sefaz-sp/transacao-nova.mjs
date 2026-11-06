/** Limites de uma comparação pareada; não habilita serviço nem repetição de login. */
import { preflightCaptchaCertificadoSp } from './captura-certificado.mjs';
import { pedidoPermitidoNaSonda } from './sonda.mjs';
import { createHash } from 'node:crypto';
import { metadadosPedidoCaptchaSp, compararContinuidadeGovSp } from './diagnostico-captcha.mjs';
/** Somente dados já disponíveis: nunca consulta DOM/CDP com a navegação pausada. */
export function observarFormularioNativoSp(url, corpo, snapshot) {
  const pedido = metadadosPedidoCaptchaSp(corpo);
  const op = typeof corpo === 'string' ? new URLSearchParams(corpo).get('operation') : null;
  return { url, pedido, corpo_disponivel: typeof corpo === 'string',
    operacao_nativa: ['enter-account-id', 'enter-password', 'login-certificate', 'qrcode-login'].includes(op) ? op : 'AUSENTE_OU_OUTRA_OMITIDA', instante: Date.now(), snapshot,
    ...compararContinuidadeGovSp(snapshot, pedido, {}), sem_consulta_dom_no_interceptor: true };
}
export function autorizarEtapaTransacaoSp(janelaEmissor, somenteGovbr = false) {
  return { autenticar: janelaEmissor || somenteGovbr, conferirSideb: janelaEmissor };
}
export function padroesIntercepcaoPassivaSp() {
  return [
    { urlPattern: 'https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/*', requestStage: 'Request' },
    { urlPattern: 'https://certificado.sso.acesso.gov.br/*', requestStage: 'Request' },
  ];
}
export function cookiesTransacaoSp(associados = []) {
  return associados.map(c => ({ nome: c.cookie.name, dominio: c.cookie.domain, caminho: c.cookie.path,
    secure: c.cookie.secure, httpOnly: c.cookie.httpOnly, sameSite: c.cookie.sameSite,
    expires: c.cookie.expires, enviado: Array.isArray(c.blockedReasons) ? c.blockedReasons.length === 0 : null,
    bloqueios: c.blockedReasons ?? [], valor_sha256: createHash('sha256').update(c.cookie.value).digest('hex') }));
}
/** Só presença de conexão TCP; não presume autenticação VNC nem grava endereços. */
export function operadorVncConectadoSp(tabela, porta = 5912) {
  return String(tabela).split('\n').some(l => {
    const c = l.trim().split(/\s+/);return c[3] === '01' && Number.parseInt(c[1]?.split(':')[1] ?? '', 16) === porta;
  });
}
export function criarLimitesTransacaoSp() {
  let identificacoes = 0, certificados = 0, confirmacoes = 0;
  return {
    permitir(url, metodo, corpo, headers = {}) {
      const u = new URL(url);
      if (u.hostname === 'sso.acesso.gov.br' && u.pathname === '/login' && metodo === 'POST') {
        const p = new URLSearchParams(corpo);
        if (p.get('operation') !== 'enter-account-id' || ++identificacoes > 1) throw Error('IDENTIFICACAO_SP_LIMITE_OU_OPERACAO');
      }
      if (u.hostname === 'certificado.sso.acesso.gov.br') {
        if (metodo !== 'POST' || ++certificados > 1) throw Error('CERTIFICADO_SP_LIMITE');
        return 'CERTIFICADO';
      }
      if (['api.hcaptcha.com', 'hcaptcha.com'].includes(u.hostname) && u.pathname.startsWith('/checkcaptcha/') && metodo === 'POST') {
        if (++confirmacoes > 1) throw Error('CAPTCHA_SP_SEM_REPETICAO');
      }
      const hcaptcha = ['api.hcaptcha.com', 'hcaptcha.com'].includes(u.hostname);
      return pedidoPermitidoNaSonda(url, metodo) || hcaptcha && metodo === 'POST'
        || preflightCaptchaCertificadoSp({ url, metodo, headers }) ? 'CONTINUAR' : 'BLOQUEAR';
    },
    estado: () => ({ identificacoes, certificados, confirmacoes }),
  };
}
