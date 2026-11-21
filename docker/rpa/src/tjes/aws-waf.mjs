/**
 * Token do AWS WAF (`aws-waf-token`) para um portal atrás do desafio SILENCIOSO — o JavaScript que o
 * navegador resolve sozinho, sem imagem. Medido no TRT12 em 13/11/2026.
 *
 * ## Por que o token sai daqui e é usado por OUTRO cliente
 *
 * A consulta do PJe do TRT12 é HTTP puro no Laravel (`PjeConsultaApiProvider`), mas a API leva `403`
 * do CloudFront em todo cliente que não apresenta o cookie — inclusive pelo IP residencial. O Chrome
 * honesto ganha o cookie em ~10 s ao abrir a página.
 *
 * 🔴 **O token é preso ao IP de saída.** Medido: token tirado pelo Chrome na sessão residencial X
 * passa no `curl` do Laravel pela MESMA sessão X (`propriedades` 200, `dadosbasicos` 400 "número
 * inválido") e leva `403` em qualquer outra sessão ou direto. Por isso quem pede diz a `sessao` — o
 * sufixo `session-<id>` do IPRoyal —, e o Laravel usa a mesma sessão em todas as chamadas.
 *
 * ## O que NÃO faz
 *
 * CAPTCHA de imagem (`captcha.js` + `captcha-container`, a ação CAPTCHA do WAF — é o caso do TRT3) não
 * se resolve com navegador honesto: o token sai, mas a API continua `405`. Aí devolve
 * `CAPTCHA_VISIVEL`, não recuperável — repetir não muda o veredito e só aproxima bloqueio.
 */
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { abrirPonte, proxyResidencial } from './ponte.mjs';

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

/** Só `https://*.jus.br/...` — este nó não navega para endereço arbitrário a pedido de ninguém. */
export const validarPedidoWaf = (corpo) => {
  const sessao = String(corpo?.sessao ?? '').trim();
  let url = null;

  try { url = new URL(String(corpo?.url ?? '')); } catch { return null; }

  if (url.protocol !== 'https:' || !/(^|\.)jus\.br$/i.test(url.hostname)) return null;
  if (!/^[a-z0-9]{6,40}$/i.test(sessao)) return null;

  return { url: url.href, sessao };
};

/** A página do desafio é de CAPTCHA (imagem), não só do desafio silencioso? */
export const ehCaptchaDeImagem = (html) => /captcha-container|captcha\.awswaf\.com|CaptchaScript/i.test(String(html ?? ''));

export const obterTokenAwsWaf = async ({ url, sessao }, { esperaMs = 30000 } = {}) => {
  const t0 = Date.now();
  const proxy = proxyResidencial(sessao);
  const ponte = await abrirPonte(proxy);

  try {
    return await comChromeHonesto('awswaf', async (page) => {
      const resp = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
      const primeira = resp ? await resp.text().catch(() => '') : '';

      if (ehCaptchaDeImagem(primeira)) {
        throw new FalhaRpa(CODIGO.CAPTCHA_VISIVEL,
          'A borda pede CAPTCHA de imagem do AWS WAF — o navegador honesto não resolve.',
          { recuperavel: false, contexto: { http: resp?.status() ?? null } });
      }

      // O token aparece quando o `challenge.js` termina; a página recarrega já com o título do app.
      for (let gasto = 0; gasto < esperaMs; gasto += 1000) {
        const token = (await page.cookies()).find((c) => c.name === 'aws-waf-token');
        const titulo = await page.title().catch(() => '');

        if (token && titulo !== '' && !/Human Verification/i.test(titulo)) {
          return {
            estado: ESTADO.SUCESSO,
            token: token.value,
            expira_em: Math.round(token.expires) || null,
            sessao,
            segundos: Math.round((Date.now() - t0) / 100) / 10,
            kb_proxy: Math.round(ponte.bytes() / 1024),
          };
        }

        await dorme(1000);
      }

      throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT,
        `O desafio do AWS WAF não entregou o token em ${Math.round(esperaMs / 1000)} s.`,
        { recuperavel: true });
    }, [`--proxy-server=${ponte.url}`, '--proxy-bypass-list=<-loopback>']);
  } catch (e) {
    if (ponte.semSaldo()) {
      throw new FalhaRpa(CODIGO.CREDENCIAL_RECUSADA,
        'O proxy residencial recusou por falta de saldo (402 do IPRoyal).', { recuperavel: true });
    }
    throw e;
  } finally {
    await ponte.fechar();
  }
};
