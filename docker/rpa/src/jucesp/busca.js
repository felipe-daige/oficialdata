import { randomUUID } from 'node:crypto';

import { config } from '../config.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { logar } from './sessao.js';

const PESQUISA = 'https://www.jucesponline.sp.gov.br/Pesquisa.aspx?IDProduto=13';

const CAMPO_DOCUMENTO = '#ctl00_cphContent_frmBuscaAvancada_txtDocumentoSocio';
const LINK_AVANCADA = '#ctl00_cphContent_frmBuscaSimples_lnkPesquisa_Avancada';
const BOTAO_BUSCAR = '#ctl00_cphContent_frmBuscaAvancada_btPesquisar';
const CHECK_SOMENTE_ATIVAS = '#ctl00_cphContent_frmBuscaAvancada_chkAtivas';
const CAMPO_CAPTCHA = 'input[name="ctl00$cphContent$gdvResultadoBusca$CaptchaControl1"]';
const BOTAO_CAPTCHA = '#ctl00_cphContent_gdvResultadoBusca_btEntrar';
const IMG_CAPTCHA = 'img[src*="CaptchaImage.aspx"]';

/**
 * Máscara de CPF/CNPJ. **Não é cosmética — é a diferença entre achar e não achar.**
 *
 * 🔴 Medido em 2026-09-09 neste mesmo campo, logado, mesmo alvo e mesmo minuto:
 *
 *     23004658844     → "Resultados 0 - 0 de 0"
 *     230.046.588-44  → "Resultados 1 - 4 de 4"
 *
 * `txtDocumentoSocio` é campo de BUSCA TEXTUAL (`maxlength=100`), não um documento normalizado pelo
 * servidor: o que não casar como texto não casa. Foi o defeito que manteve a `jucesp_nire_socio`
 * paga fora da vitrine por 6 semanas, com 5 `612` billable sobre alvos que TINHAM resposta.
 */
export const mascarar = (documento) => {
  const d = String(documento || '').replace(/\D/g, '');

  if (d.length === 11) {
    return `${d.slice(0, 3)}.${d.slice(3, 6)}.${d.slice(6, 9)}-${d.slice(9)}`;
  }

  if (d.length === 14) {
    return `${d.slice(0, 2)}.${d.slice(2, 5)}.${d.slice(5, 8)}/${d.slice(8, 12)}-${d.slice(12)}`;
  }

  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'Documento do sócio precisa ter 11 (CPF) ou 14 (CNPJ) dígitos.', {
    recuperavel: false,
  });
};

/** Preenche por atribuição, nunca por `type()` — mesma razão do ONR: `maxlength` é do usuário. */
const preencher = async (page, css, valor) => {
  const escreveu = await page.evaluate(
    (seletor, v) => {
      const campo = document.querySelector(seletor);

      if (!campo) return null;

      campo.focus();
      campo.value = v;
      campo.dispatchEvent(new Event('input', { bubbles: true }));
      campo.dispatchEvent(new Event('change', { bubbles: true }));

      return campo.value;
    },
    css,
    valor,
  );

  if (escreveu !== valor) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `o campo ${css} não aceitou o valor`, { recuperavel: true });
  }
};

/**
 * O que a página de resultados diz. Três desfechos, e distingui-los é a regra central desta fonte.
 *
 * 🔴 **Lista vazia só é resposta quando a ORIGEM afirmou que é.** O portal escreve "Sua pesquisa não
 * encontrou nenhuma empresa correspondente" no negativo legítimo. Qualquer outro caminho para zero
 * linha — captcha, sessão perdida, layout novo — é FALHA, nunca "nada consta": vazio por captcha é
 * indistinguível de "não é sócio de nada", e numa busca patrimonial isso inocenta quem tem bens.
 */
const lerResultado = (page) =>
  page.evaluate(() => {
    const texto = document.body.innerText;
    const contagem = texto.match(/Resultados?\s+\d+\s*-\s*\d+\s+de\s+(\d+)/i);

    return {
      pediuCaptcha: /digite o código da imagem/i.test(texto),
      negativoDaOrigem: /não encontrou nenhuma empresa correspondente/i.test(texto),
      total: contagem ? Number(contagem[1]) : null,
      // A relação vive numa TABELA (`NIRE | Empresa | Município | DETALHES`), não em links: o
      // "DETALHES" é postback do ASP.NET, sem href navegável. Medido em 2026-09-09 — a primeira
      // versão caçava `IDNire=` no href e colhia ZERO linha de uma busca com 4 resultados.
      empresas: [...document.querySelectorAll('#ctl00_cphContent_gdvResultadoBusca_gdvContent tr')]
        .map((tr) => [...tr.querySelectorAll('td')].map((td) => (td.innerText || '').replace(/\s+/g, ' ').trim()))
        .filter((c) => c.length >= 3 && /^\d{8,}$/.test(c[0]))
        .map((c) => ({ nire: c[0], empresa: c[1], municipio: c[2] })),
    };
  });

const colher = (lido, mascarado) => {
  if (lido.total === null && !lido.negativoDaOrigem) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'a página não trouxe contagem nem o negativo da origem', {
      recuperavel: true,
    });
  }

  // 🔴 A origem CONTOU empresas e nós lemos zero: isso é o parser quebrado, não ausência de
  // vínculo. A falha da LEITURA é muda — devolver VAZIO aqui produziria um "não é sócio de nada"
  // perfeitamente plausível sobre alguém com 7 empresas, que é o pior desfecho desta fonte.
  if ((lido.total ?? 0) > 0 && lido.empresas.length === 0) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `a origem contou ${lido.total} empresa(s) e a leitura não extraiu nenhuma linha`,
      { recuperavel: true },
    );
  }

  return {
    // VAZIO é o negativo que a ORIGEM afirmou, e só ele — todo outro caminho para zero linha já
    // virou FalhaRpa. O Laravel narra e precifica os dois de formas opostas.
    estado: lido.empresas.length > 0 ? ESTADO.SUCESSO : ESTADO.VAZIO,
    documento: mascarado,
    total: lido.total ?? 0,
    empresas: lido.empresas,
  };
};

/**
 * Sessões abertas entre as duas chamadas.
 *
 * São DUAS porque o captcha da JUCESP é de IMAGEM e quem o resolve é o Laravel (é lá que mora a
 * chave do CapSolver, e `CapSolver::resolverImagem` já existe). O `guid` da imagem é efêmero e
 * amarrado ao ViewState da aba: reabrir a página para responder gera um desafio novo e invalida o
 * que já foi pago. Mesmo desenho do login da JUCER e da certidão do TJMG, pelo mesmo motivo.
 */
const sessoes = new Map();
const TETO_MS = 3 * 60 * 1000;
const MAXIMO = 3;

const encerrar = async (sessao) => {
  await sessao.page.close().catch(() => null);
  await sessao.contexto.close().catch(() => null);
};

/** Varre o que venceu: aba que ninguém fecha é vazamento de chromium dentro de 1 g de VPS. */
export const varrerSessoesJucesp = async () => {
  for (const [id, sessao] of sessoes) {
    if (sessao.expiraEm <= Date.now()) {
      sessoes.delete(id);
      await encerrar(sessao);
      log.aviso('jucesp: sessão de busca vencida e descartada', { sessao: id });
    }
  }
};

export const sessoesJucespEstado = () => ({ abertas: sessoes.size, maximo: MAXIMO, tetoMs: TETO_MS });

/**
 * Empresas em que o documento consta como sócio ou administrador, lidas do portal da JUCESP.
 *
 * Gêmea GRATUITA da `jucesp_nire_socio` (InfoSimples, R$ 0,28) — mesmo dado, mesma origem, sem
 * provedor no meio. O pareamento vive em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`.
 *
 * Devolve `CAPTCHA_PENDENTE` quando a origem pede o código da imagem: a aba fica VIVA e o Laravel
 * responde por `/jucesp/socio-empresas/captcha`. O portal passou a pedir já na primeira busca do
 * dia depois de ~10 consultas da mesma conta, então este é o caminho normal, não a exceção.
 */
export const empresasDoSocio = async ({ documento }, abrirContexto) => {
  const mascarado = mascarar(documento);

  await varrerSessoesJucesp();

  if (sessoes.size >= MAXIMO) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `já há ${sessoes.size} buscas aguardando captcha (teto ${MAXIMO})`, {
      recuperavel: true,
    });
  }

  const { contexto, page } = await abrirContexto();

  try {
    await logar(page);

    await page.goto(PESQUISA, { waitUntil: 'networkidle2' });
    await page.click(LINK_AVANCADA);
    await page.waitForSelector(CAMPO_DOCUMENTO, { timeout: config.navegador.timeoutMs });
    await preencher(page, CAMPO_DOCUMENTO, mascarado);

    // 🔴 Incluir as INATIVAS, senão o caminho grátis entrega MENOS que o pago — em silêncio.
    // Medido em 2026-09-09 no mesmo alvo: o portal no padrão devolve 4 empresas, e a
    // `jucesp_nire_socio` paga (que manda `inclui_inativas=1`) devolve 7. Numa diligência de
    // patrimônio a empresa que o alvo DEIXOU é justamente o que interessa, e uma troca de caminho
    // que perde 3 das 7 seria uma regressão invisível de cobertura.
    await page.evaluate((css) => {
      const chk = document.querySelector(css);

      if (chk && chk.checked) {
        chk.click();
      }
    }, CHECK_SOMENTE_ATIVAS);

    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: config.navegador.timeoutMs }).catch(() => null),
      page.click(BOTAO_BUSCAR),
    ]);

    const lido = await lerResultado(page);

    if (!lido.pediuCaptcha) {
      const saida = colher(lido, mascarado);
      await encerrar({ page, contexto });
      log.info('jucesp: busca por sócio sem captcha', { total: saida.total });

      return saida;
    }

    // 🔴 O desafio é RECORTADO DA TELA, nunca baixado pela URL: `CaptchaImage.aspx?guid=…` é
    // one-shot e servir a imagem de novo ROTACIONA o desafio — o código lido deixaria de valer
    // para o ViewState que está na aba. Mesma lição do recorte de referência do hCaptcha da JUCER.
    const alvo = await page.$(IMG_CAPTCHA);

    if (!alvo) {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'o portal pediu o código da imagem mas a imagem não está no DOM', {
        recuperavel: true,
      });
    }

    const imagemBase64 = await alvo.screenshot({ encoding: 'base64' });
    const id = randomUUID();
    sessoes.set(id, { contexto, page, documento: mascarado, expiraEm: Date.now() + TETO_MS });
    log.info('jucesp: captcha de imagem pendente', { sessao: id });

    return {
      estado: 'CAPTCHA_PENDENTE',
      sessao: id,
      documento: mascarado,
      imagemBase64,
      // O campo declara `maxlength=5`: vai para o resolvedor como dica de comprimento.
      tamanhoEsperado: 5,
      expiraEmMs: TETO_MS,
    };
  } catch (e) {
    await encerrar({ page, contexto });
    throw e;
  }
};

/** Responde o código lido pelo resolvedor, NA MESMA ABA, e colhe a relação. */
export const responderCaptchaBusca = async ({ sessao: id, resposta }) => {
  const sessao = sessoes.get(id);

  if (!sessao || sessao.expiraEm <= Date.now()) {
    if (sessao) {
      sessoes.delete(id);
      await encerrar(sessao);
    }

    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'busca inexistente ou já vencida — refaça a consulta', {
      recuperavel: true,
    });
  }

  sessoes.delete(id);
  const { page, contexto, documento } = sessao;

  try {
    await preencher(page, CAMPO_CAPTCHA, String(resposta || '').trim());

    // 🔴 `domcontentloaded`, nunca `networkidle2`: o postback recarrega a página, mas o chat do
    // portal (`juh.assistentevirtual.sp.gov.br`) faz polling sem parar e a rede nunca fica ociosa —
    // cada resposta esperava o timeout inteiro (45 s) antes de ler um resultado que já estava na
    // tela. Com 3 tentativas eram ~2,5 min, rente ao teto de 3 min da sessão (medido 2026-09-24).
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: config.navegador.timeoutMs }).catch(() => null),
      page.click(BOTAO_CAPTCHA),
    ]);

    const lido = await lerResultado(page);

    // Ainda pedindo o código = o OCR errou. É recuperável e tem código próprio: repetir com um
    // desafio novo costuma passar, ao contrário do CAPTCHA_VISIVEL, que pede humano.
    if (lido.pediuCaptcha) {
      throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, 'a JUCESP recusou o código da imagem', { recuperavel: true });
    }

    const saida = colher(lido, documento);
    log.info('jucesp: busca por sócio concluída após captcha', { total: saida.total });

    return saida;
  } finally {
    await encerrar({ page, contexto });
  }
};
