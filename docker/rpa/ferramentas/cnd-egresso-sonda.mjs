/**
 * Mede o `023` da CND Federal saindo pelo ISP BR, com o codigo de PRODUCAO e sem tocar no rpa-1.
 *
 * - egresso: ponte local (src/proxy-local.js) na frente do proxy autenticado; credencial lida do
 *   `environment` do proprio conteiner (RPA_CRF_PROXY_*), nunca da linha de comando.
 * - controle neutro: node:https com `agent` pela MESMA ponte (undici/fetch ignora `agent` calado).
 * - navegador: Google Chrome real; RPA_CHROMIUM forcado porque o default do config.js e chromium.
 * - alvo: nosso CNPJ. R$ 0 de provedor.
 */
import https from 'node:https';
import { HttpsProxyAgent } from 'https-proxy-agent';

const ISP = {
  servidor: (process.env.RPA_CRF_PROXY_SERVIDOR ?? '').trim(),
  usuario: (process.env.RPA_CRF_PROXY_USUARIO ?? '').trim(),
  senha: (process.env.RPA_CRF_PROXY_SENHA ?? '').trim(),
};
const MODO = (process.argv[2] ?? 'isp').toLowerCase(); // isp | direto
const NI = process.argv[3] ?? '63112970000107';
const TETO = Number(process.argv[4] ?? 2);

if (MODO === 'isp' && !ISP.servidor) {
  console.error('RPA_CRF_PROXY_SERVIDOR vazio neste conteiner — sem egresso ISP para medir.');
  process.exit(2);
}

process.env.RPA_CHROMIUM = '/usr/bin/google-chrome';

let ponte = null;
if (MODO === 'isp') {
  process.env.RPA_PROXY_ATIVO = 'true';
  process.env.RPA_PROXY_SERVIDOR = ISP.servidor;
  process.env.RPA_PROXY_USUARIO = ISP.usuario;
  process.env.RPA_PROXY_SENHA = ISP.senha;
  const { garantirProxyLocal } = await import('./proxy-local.js');
  ponte = await garantirProxyLocal();
  if (!ponte) { console.error('a ponte local nao subiu'); process.exit(3); }
  process.env.RPA_CND_PROXY = ponte;
}

/** Controle de egresso ANTES de tocar a origem: por node:https + agent, nunca por fetch. */
const egresso = () => new Promise((ok, falha) => {
  const opcoes = { host: 'api.ipify.org', path: '/', timeout: 20000 };
  if (ponte) opcoes.agent = new HttpsProxyAgent(ponte);
  https.get(opcoes, (r) => { let c = ''; r.on('data', (d) => { c += d; }); r.on('end', () => ok(c.trim())); })
    .on('error', falha).on('timeout', function () { this.destroy(new Error('timeout')); });
});

const ip = await egresso();
console.log(JSON.stringify({ modo: MODO, ponte, egresso_visto: ip }));

const { emitirCndFederal } = await import('./cnd-federal/emissao.js');
const comecou = Date.now();
try {
  const r = await emitirCndFederal(null, { ni: NI, tipo: 'PJ', teto: TETO });
  console.log(JSON.stringify({ veredito: r.estado, codigo: r.codigo, tentativas: r.tentativas, pdf: r.pdf ? r.pdf.length : 0, ms: Date.now() - comecou }));
} catch (e) {
  console.log(JSON.stringify({ erro: e.codigo ?? e.name, msg: String(e.message).slice(0, 300), ms: Date.now() - comecou }));
}
process.exit(0);
