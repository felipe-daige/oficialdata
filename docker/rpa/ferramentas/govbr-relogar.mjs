/**
 * Relogin do gov.br — DESATIVADO desde 20/10/2026.
 *
 * Existiu de 05 a 20/10/2026: reabria o Login Único pelo e-CNPJ e resolvia o desafio de imagem com
 * o 2Captcha (pago). A política vigente não terceiriza desafio de autenticação do gov.br, então
 * `relogar()` só devolve `AGUARDANDO_INTERVENCAO_HUMANA`, sem CDP, rede, arquivo nem credencial.
 * A implementação antiga fica no histórico do git (antes de 26/10/2026), não no código entregue.
 *
 * `govbr-manter.mjs` e `login-humano-vnc.sh` recusam `--relogar`; a sessão volta por login humano.
 * Uso manual (mostra a recusa): node govbr-relogar.mjs --alvo jucees
 *
 * 🔴 ATUALIZAÇÃO 05/11/2026 — esta recusa CONTINUA VALENDO para o caminho automático, mas a
 * política de 20/10 foi revisada pelo Felipe para permitir TESTE à mão. Motivo da revisão: naquele
 * dia mediu-se que o teto da sessão é FIXO e conta do login (4 medições: JUCEMG 9h52/10h03,
 * PDPJ 11h54/11h26), logo não existe truque de atividade que evite o relogin — o custo da política
 * é um login humano por dia, de madrugada. A ferramenta de teste é
 * `govbr-relogar-certificado.mjs`, separada de propósito: nada a importa, ela exige `--autorizado`
 * para gastar e `TWOCAPTCHA_KEY` no ambiente da invocação. **Não apagar aquele arquivo achando que
 * corrige um desvio, e não ligar este `relogar()` a ele sem OK explícito do Felipe.**
 */
const arg = (n, d = null) => { const i = process.argv.indexOf(`--${n}`); return i > 0 ? process.argv[i + 1] : d; };

// Política vigente (20/10/2026): não terceirizar desafios de autenticação do gov.br.
// A autorização histórica de teste não é autorização individual de gasto nem de relogin.
// Bloqueia também os chamadores diretos, antes de CDP, rede, arquivos ou leitura de credenciais.
export const relogar = async ({ alvo = 'jucees' } = {}) => ({
  ok: false, alvo, rodadas: 0, custo: 0,
  estado: 'AGUARDANDO_INTERVENCAO_HUMANA',
  motivo: 'Autenticação gov.br exige intervenção humana; solver pago desativado neste fluxo.',
});

const direto = import.meta.url === `file://${process.argv[1]}`;
if (direto) relogar({ alvo: arg('alvo', 'jucees') })
  .then((r) => { console.log(JSON.stringify(r)); process.exit(r.ok ? 0 : 2); })
  .catch((e) => { console.log(JSON.stringify({ ok: false, motivo: e.message })); process.exit(1); });
