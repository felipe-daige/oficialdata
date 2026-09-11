import { config } from '../config.js';
import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from './../log.js';

/** Página de qualquer produto serve de porta: o login é do PORTAL, não do produto. */
const PORTA = 'https://www.jucesponline.sp.gov.br/Pesquisa.aspx?IDProduto=13';

/**
 * Login no JUCESP Online pelo CERTIFICADO A1, sem passar pelo GOV.BR.
 *
 * 🔴 **A escolha do certificado não é preferência, é a única porta aberta.** Medidos os três
 * caminhos em 2026-09-09, com a credencial real:
 *
 *   usuário + senha        → o portal não oferece mais; caiu no "acesso unificado com o govBR"
 *   GOV.BR (CPF + senha)   → **hCaptcha INVISÍVEL** (`size=invisible`, sitekey 93b08d40-…) já na
 *                            tela do CPF: a senha nem chega a ser digitada
 *   certificado A1 direto  → `Olá, F D D SERVICOS LTDA` no primeiro acesso
 *
 * O botão é `#ctl00_frmLogin_lbtAcessoCertificado`, e ele NÃO passa pelo `sso.acesso.gov.br` — vai
 * direto ao `Default.aspx` autenticado. É por isso que esta origem escapa da parede que trancou a
 * JUCER: quem faz o mTLS é o próprio portal do estado.
 *
 * 🔴 **Exige a política `AutoSelectCertificateForUrls` cobrindo `jucesponline.sp.gov.br`** (escrita
 * na IMAGEM, ver docker/rpa/Dockerfile). Sem ela o chromium abre o SELETOR de certificado — modal
 * nativo, invisível ao puppeteer — e o clique trava a corrida com `Runtime.callFunctionOn timed
 * out`, que não se parece nem um pouco com "falta de certificado". Foi assim que ele apareceu na
 * primeira medição.
 *
 * A conta é provisionada no 1º acesso (o portal criou `Usuário desde: 09/09/2026` sozinho), então
 * não há cadastro prévio a fazer — o certificado É o cadastro.
 */
export const logar = async (page) => {
  await page.goto(PORTA, { waitUntil: 'networkidle2' });

  const botao = await page.$('#ctl00_frmLogin_lbtAcessoCertificado');

  if (!botao) {
    // Já logado (o formulário some) ou o portal mudou. `quem()` separa os dois.
    const jaLogado = await quem(page);

    if (jaLogado) {
      return jaLogado;
    }

    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      'O botão de acesso por certificado não está na página de login do JUCESP Online.',
      { recuperavel: false },
    );
  }

  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: config.navegador.timeoutMs }).catch(() => null),
    botao.click(),
  ]);

  const titular = await quem(page);

  if (!titular) {
    // Nada de adivinhação: sem o "Olá, <titular>" não há sessão, e seguir para a busca produziria
    // um "nenhuma empresa" que é falta de login disfarçada de resposta — o pior desfecho possível
    // numa busca patrimonial.
    throw new FalhaRpa(
      CODIGO.SESSAO_EXPIRADA,
      'O certificado A1 não autenticou no JUCESP Online.',
      { recuperavel: true },
    );
  }

  log.info('jucesp: sessão aberta por certificado', { titular });

  return titular;
};

/** O titular logado, lido do cabeçalho — `null` quando anônimo. É a prova de sessão do portal. */
export const quem = async (page) =>
  page.evaluate(() => {
    const m = document.body.innerText.match(/Olá,\s*([^\n|]{3,80})/i);

    return m ? m[1].trim() : null;
  });
