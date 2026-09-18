import { config } from '../config.js';
import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

/**
 * Freio de ritmo do DUC. Existe porque o gatilho do WAF é CADÊNCIA, não identidade.
 *
 * 🔴 Medido em 2026-09-14: ~6 logins em ~20 minutos do mesmo IP e o portal parou de servir tela,
 * passando a devolver desafio de imagem da Prodam-SP (F5 BIG-IP). As chamadas anteriores tinham
 * passado limpas. E não há rota de fuga por proxy: `.gov.br` é categoria restrita no mercado
 * inteiro — IPRoyal devolve 403 do próprio proxy, Webshare e Decodo exigem KYC
 * (docs/verticais/imobiliaria/anexo-imovel-sp.md §"Nada a comprar").
 *
 * Como não dá para trocar de IP, resta não abusar do que temos. Dois freios, e eles são diferentes:
 *
 *  - **espaçamento** entre acessos: protege contra rajada, que foi o que nos derrubou;
 *  - **teto de logins por dia**: o login é o ato caro e o que mais chama atenção (redirect ao STS,
 *    handshake mTLS, duas telas). Com o cookie jar de 2 h, um dia inteiro precisa de poucos.
 *
 * O teto NÃO cobre leitura: consultar imóvel com sessão viva é barato e não foi o que irritou o WAF.
 */
const HOJE = () => new Date().toISOString().slice(0, 10);

let ultimoAcessoMs = 0;
let loginsHoje = { dia: HOJE(), n: 0 };

const dormir = (ms) => new Promise((ok) => setTimeout(ok, ms));

/** Espaça qualquer ida ao portal. Chamar ANTES de navegar. */
export const espacar = async (rotulo) => {
  const minimo = config.duc.espacoMinimoMs;
  if (minimo <= 0) return;

  const desde = Date.now() - ultimoAcessoMs;

  if (ultimoAcessoMs > 0 && desde < minimo) {
    const esperar = minimo - desde;
    log.info('freando o ritmo no DUC', { rotulo, esperarMs: esperar });
    await dormir(esperar);
  }

  ultimoAcessoMs = Date.now();
};

/**
 * Conta e limita LOGIN, que é o ato caro. Estoura como falha explícita, não como espera infinita:
 * quem chamou precisa saber que o teto foi atingido, não ficar pendurado.
 */
export const contarLogin = () => {
  const dia = HOJE();
  if (loginsHoje.dia !== dia) loginsHoje = { dia, n: 0 };

  if (loginsHoje.n >= config.duc.tetoLoginsDia) {
    throw new FalhaRpa(
      CODIGO.FONTE_EM_MANUTENCAO,
      `teto de ${config.duc.tetoLoginsDia} logins/dia no DUC atingido (${loginsHoje.n}). ` +
        'O gatilho do WAF é cadência e não há proxy possível para .gov.br — o freio é nosso ou não existe.',
      { recuperavel: true },
    );
  }

  loginsHoje.n += 1;
  log.info('login no DUC contabilizado', { dia, n: loginsHoje.n, teto: config.duc.tetoLoginsDia });

  return loginsHoje.n;
};

export const estadoRitmo = () => ({
  loginsHoje: loginsHoje.dia === HOJE() ? loginsHoje.n : 0,
  tetoLoginsDia: config.duc.tetoLoginsDia,
  espacoMinimoMs: config.duc.espacoMinimoMs,
  ultimoAcessoHaSegundos: ultimoAcessoMs ? Math.round((Date.now() - ultimoAcessoMs) / 1000) : null,
});
