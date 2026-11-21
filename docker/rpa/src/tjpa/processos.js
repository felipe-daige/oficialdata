/**
 * TJPA — consulta processual pública (Consulta Unificada de Processos), por robô nosso.
 *
 * Contrato medido em 15/11/2026 (docs/provedores/tjpa/processos.md). A SPA Angular em
 * `consulta-processual-unificada-prd.tjpa.jus.br` fala a API `consilium-rest`:
 *
 *   · `GET /consilium-rest/processobycnj/{numero}`           → ficha de um processo (partes inline);
 *   · `GET /consilium-rest/processobycnpj/{cnpj}/{pag}/{tam}` → página da relação de um CNPJ;
 *   · `GET /consilium-rest/processobycpf/{cpf}/{pag}/{tam}`   → idem, por CPF.
 *
 * 🔴 **Três camadas de proteção, e só navegador REAL passa — não é HTTP cru:**
 *   1. F5 TSPD/Shape no carregamento: cookies minerados pelo JS da página num Chrome honesto;
 *   2. reCAPTCHA v2 invisível: trava só a UI inicial. O XHR NÃO leva recaptcha;
 *   3. header `Token` (TOTP+AES gerado pelo próprio bundle, sincronizado por `getServerTime`):
 *      anexado por um interceptor do Angular a cada chamada da `consilium-rest`.
 *
 * 🔴 **O deep-link pula o reCAPTCHA de vez — custo de provedor R$ 0.** O componente da rota
 * `#/consulta/resultado` lê o argumento de `sessionStorage` (`consultarPagina(1,10)` no `ngOnInit`),
 * liga `capthaValido` sozinho e dispara a busca pelo serviço do Angular — com o interceptor, logo
 * com o `Token`. Nós só gravamos o argumento e navegamos; o JS da página faz o resto, sem
 * adulteração (injetar recaptcha na mão foi o que fazia o F5 devolver "Request Rejected").
 *
 * 🔴 **O F5 Shape clampa o IP: ~1/3 dos IPs residenciais passam no primeiro hit; o resto leva
 * "Request Rejected".** Por isso cada tentativa abre uma PONTE NOVA (IP residencial fresco) e o laço
 * repete até um 200 limpo. `Request Rejected` é retry — nunca "nada consta", nunca cobra.
 *
 * 🔴 **Uma busca por IP.** O clamp também aperta chamadas repetidas no mesmo IP, então por documento
 * trazemos só a 1ª página (10) e DECLARAMOS `qtdRegistrosTotal` — relação parcial, não ausência.
 * Por número é uma chamada só (`processobycnj`): robusto.
 *
 * Mapeamento fica no Laravel (`TjpaProcessosProvider`); aqui devolvemos o payload bruto da origem +
 * metadados da passagem, como os outros robôs de nó.
 */
import { comChromeHonesto } from '../navegador-honesto.js';
import { abrirPonte } from '../tjes/ponte.mjs';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { randomBytes } from 'node:crypto';

const BASE = () => process.env.RPA_TJPA_PORTAL ?? 'https://consulta-processual-unificada-prd.tjpa.jus.br/';
const V_ARGUMENTO = 'ASDKSYAS654ASDQ'; // chave de sessionStorage do bundle Angular
const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Proxy residencial do PA, uma SESSÃO NOVA por chamada = IP fresco (o clamp do F5 Shape é por IP).
 * Mesma família IPRoyal da ponte do TJES; variáveis próprias para o nó dedicado não herdar o TTL
 * do TJES. Cai no `RPA_TJES_PROXY_*` só para o banco de recon; o nó de produção define o próprio.
 */
const proxyTjpa = () => {
  const host = (process.env.RPA_TJPA_PROXY_HOST ?? process.env.RPA_TJES_PROXY_HOST ?? '').trim();
  const porta = Number(process.env.RPA_TJPA_PROXY_PORTA ?? process.env.RPA_TJES_PROXY_PORTA ?? 0);
  const usuario = (process.env.RPA_TJPA_PROXY_USUARIO ?? process.env.RPA_TJES_PROXY_USUARIO ?? '').trim();
  const base = (process.env.RPA_TJPA_PROXY_SENHA ?? process.env.RPA_TJES_PROXY_SENHA ?? '').trim();
  if (!host || !porta || !usuario || !base) {
    throw new FalhaRpa(CODIGO.CREDENCIAL_AUSENTE,
      'Sem saída residencial para o TJPA (RPA_TJPA_PROXY_*) — o F5 Shape recusa o IP do contêiner.');
  }
  const sufixos = [
    (process.env.RPA_TJPA_PROXY_PAIS ?? 'country-br').trim(),
    `session-tjpa${randomBytes(4).toString('hex')}`,
    (process.env.RPA_TJPA_PROXY_SESSAO_TTL ?? 'lifetime-30m').trim(),
  ].filter(Boolean);
  return { host, porta, usuario, senha: [base, ...sufixos].join('_') };
};

/** Só dígitos. */
const limpo = (s) => String(s ?? '').replace(/\D/g, '');

/** Tipo de argumento que o bundle reconhece, pela forma do que foi pedido. */
const tipoDe = ({ numero, documento }) => {
  if (numero) return { campo: 'numero', tipo: 'Numero do CNJ', valor: limpo(numero), xhr: /processobycnj/ };
  const d = limpo(documento);
  return d.length === 11
    ? { campo: 'documento', tipo: 'Numero do CPF', valor: d, xhr: /processobycpf/ }
    : { campo: 'documento', tipo: 'Numero do CNPJ', valor: d, xhr: /processobycnpj/ };
};

/**
 * Uma passagem num IP novo: carrega a SPA, grava o argumento, navega para o resultado e captura a
 * primeira resposta da `consilium-rest`. Devolve `{ status, corpo }` ou `null` se nada veio.
 */
const umaPassagem = (alvo) => {
  const ponte = proxyTjpa();
  return abrirPonte(ponte).then((p) =>
    comChromeHonesto('tjpa-proc', async (page) => {
      let status = 0;
      let corpo = null;
      page.on('response', async (res) => {
        if (alvo.xhr.test(res.url()) && corpo === null) {
          status = res.status();
          try { corpo = await res.text(); } catch { corpo = ''; }
        }
      });
      await page.goto(BASE(), { waitUntil: 'domcontentloaded', timeout: 60000 });
      await page.waitForSelector('input[formcontrolname="parametro"]', { timeout: 45000 });
      await dorme(4000); // F5 TSPD assentar + getServerTime sincronizar o TOTP
      await page.evaluate((chave, arg) => {
        sessionStorage.setItem(chave, JSON.stringify(arg));
      }, V_ARGUMENTO, { parametro: alvo.valor, parametroFormatado: alvo.valor, tipoParametro: alvo.tipo });
      await page.goto(BASE() + '#/consulta/resultado', { waitUntil: 'domcontentloaded', timeout: 60000 });
      for (let i = 0; i < 15 && corpo === null; i++) await dorme(2000);
      return { status, corpo };
    }, [`--proxy-server=${p.url}`, '--proxy-bypass-list=<-loopback>'])
      .finally(() => p.fechar()),
  );
};

const foiRejeitado = (corpo) => typeof corpo === 'string' && /Request Rejected/.test(corpo);

/**
 * Consulta por número ou por documento, com retry de IP até um 200 limpo.
 *
 * @param {{numero?: string, documento?: string, maxTentativas?: number}} pedido
 * @returns {Promise<{achou: boolean, tentativas: number, tipo: string, bruto: object|null}>}
 */
export const consultarProcessosTjpa = async (pedido) => {
  const alvo = tipoDe(pedido);
  if (!alvo.valor) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'Informe o número do processo ou o CPF/CNPJ.');
  }
  const max = Math.max(1, Number(pedido.maxTentativas ?? process.env.RPA_TJPA_MAX_TENTATIVAS ?? 6));
  let tentativas = 0;
  for (let t = 1; t <= max; t++) {
    tentativas = t;
    let r;
    try {
      r = await umaPassagem(alvo);
    } catch (e) {
      log.aviso('tjpa: passagem falhou, IP novo', { tentativa: t, erro: e?.message });
      continue;
    }
    if (!r || r.corpo === null) continue;        // nada veio: IP novo
    if (foiRejeitado(r.corpo)) continue;         // F5 clampou o IP: IP novo
    let bruto = null;
    try { bruto = JSON.parse(r.corpo); } catch { bruto = null; }
    if (bruto === null) continue;
    return { achou: true, tentativas, tipo: alvo.campo, bruto };
  }
  return { achou: false, tentativas, tipo: alvo.campo, bruto: null };
};

/** Entrada da rota do servidor. Devolve o estado/código no padrão dos outros robôs. */
export const rotaProcessosTjpa = async (corpo) => {
  const saida = await consultarProcessosTjpa({
    numero: corpo?.numero ?? corpo?.processo ?? '',
    documento: corpo?.documento ?? corpo?.cpf_cnpj ?? corpo?.cpfCnpj ?? '',
    maxTentativas: corpo?.max_tentativas,
  });
  if (!saida.achou) {
    // F5 recusou todo IP tentado: é indisponibilidade da passagem, não ausência — não cobra.
    return { estado: ESTADO.FALHA, codigo: 'TJPA_F5_RECUSOU', tentativas: saida.tentativas };
  }
  return { estado: ESTADO.SUCESSO, tipo: saida.tipo, tentativas: saida.tentativas, bruto: saida.bruto };
};
