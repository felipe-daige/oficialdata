/**
 * Certidão Cível e Criminal do **MPSP** — pedido no Atendimento ao Cidadão, sem login.
 *
 * 🔴 **Por que RPA e não HTTP:** o portal fica atrás de Cloudflare. Medido em 2026-09-09: `curl`
 * leva `403` e o `--dump-dom` do chromium fica preso no "Verificação de segurança"; o navegador
 * HEADFUL sob Xvfb — a mesma receita que vence o hCaptcha da Receita na CND Federal — passa. Não é
 * escolha de gosto: é a única porta que abre.
 *
 * 🔴 **O token do reCAPTCHA vem PRONTO do Laravel**, como no TJMG. A sitekey é fixa
 * (`6LcvVqcUAAAAAPEDFST6zv6VZGc1-8eHBWDniWx8`, v2 CAIXINHA — `size=normal` no iframe do anchor,
 * sem badge), então quem resolve é a corrida de solvers que já existe lá. Manter um segundo
 * CapSolver aqui em Node duplicaria a máquina e as cópias divergiriam no primeiro reajuste de preço.
 *
 * 🔴 **Estado medido em 2026-09-09: CÍVEL entrega, CRIMINAL não.** O cível devolveu PDF real
 * (49.791 bytes, `%PDF-1.4`, 1 página) para PJ. O criminal percorre o MESMO fluxo — formulário,
 * passo 2 de termos, botão "Emitir Certidão" — e a origem responde **`Erro 400 · Requisição
 * inválida`** no endpoint do relatório. Medido 3 vezes: PJ duas, PF uma. Como os dois caminhos
 * chamam o MESMO endpoint (`GerarRelatorioCertidaoCriminalCivel`) e só muda o `TipoCertidao` do
 * payload, o defeito é do servidor deles, não da automação. Vale reconferir antes de publicar a
 * fonte criminal — pode ser instabilidade do dia.
 *
 * 🔴 **`content-type` não prova nada aqui:** esse erro chega com `200` e
 * `content-type: application/pdf`, e o corpo é HTML. Por isso o guard de assinatura `%PDF` — sem
 * ele, o Laravel arquivaria a página de erro como se fosse a certidão do cliente.
 *
 * ⚠️ **O `<select>` de tipo de pessoa NÃO se opera por `value`.** A página usa binding de objeto e
 * todas as opções valem literalmente `"[object Object]"` — `page.select()` não casa nada e o
 * formulário fica em Pessoa Física calado, devolvendo certidão do documento errado. Aqui a escolha
 * é por `selectedIndex` + `change`, e o resultado é CONFERIDO lendo os campos que a página troca
 * (`txtRazaoSocial`/`txtCnpj` só existem depois de escolher PJ).
 */
import { execFileSync } from 'node:child_process';
import { writeFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { comPagina } from '../navegador.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

const BASE = 'https://sis.mpsp.mp.br/atendimentocidadao/Ouvidoria/Manifestacao/Certidao';

/** Frases do desafio do Cloudflare. Enquanto uma delas estiver na tela, a página não é a nossa. */
const DESAFIO = /Verifica..o de seguran|Um momento|Checando se a conex|Just a moment/i;

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Abre a página e espera o Cloudflare sair de cena, RECARREGANDO entre as tentativas.
 *
 * ⚠️ O desafio é INTERMITENTE — medido em 2026-09-09: passou em 4 execuções e travou em 1. Só
 * esperar não resolve a que trava; recarregar resolve. Por isso a navegação está aqui dentro.
 */
const passarPeloDesafio = async (page, url, tentativas = 3) => {
  for (let volta = 0; volta < tentativas; volta++) {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 90000 });

    for (let i = 0; i < 40; i++) {
      const texto = await page.evaluate(() => document.body?.innerText ?? '');
      if (texto && !DESAFIO.test(texto)) return texto;
      await dorme(2000);
    }
  }

  // `DESAFIO_ANTIBOT` e não captcha: o Cloudflare aqui é desafio de BORDA, que o navegador resolve
  // sozinho com JavaScript. É recuperável, e repetir normalmente passa — tratar como captcha
  // mandaria parar o produto por algo que se resolve na próxima tentativa.
  throw new FalhaRpa(
    CODIGO.DESAFIO_ANTIBOT,
    'O portal do MPSP não liberou a verificação de segurança dentro do tempo.',
    { recuperavel: true },
  );
};

/**
 * Escolhe PF ou PJ pelo ÍNDICE e confirma pela troca dos campos.
 *
 * O `dispatchEvent` de `change` é o que o framework da página escuta; sem ele o `selectedIndex`
 * muda na tela e o modelo por baixo não. E a conferência não é zelo: escolher errado aqui não dá
 * erro nenhum — dá uma certidão do tipo errado, paga.
 */
const escolherTipoPessoa = async (page, ehPj) => {
  await page.waitForSelector('select[name=tipoPessoa], #tipoPessoa', { timeout: 30000 });

  await page.evaluate((pj) => {
    const s = document.querySelector('select[name=tipoPessoa], #tipoPessoa');
    const alvo = [...s.options].findIndex((o) => (pj ? /jur/i : /f[ií]s/i).test(o.textContent));
    if (alvo < 0) return;
    s.selectedIndex = alvo;
    s.dispatchEvent(new Event('change', { bubbles: true }));
  }, ehPj);

  const campo = ehPj ? '#txtCnpj, [name=txtCnpj]' : '#txtCpf, [name=txtCpf]';
  await page.waitForSelector(campo, { timeout: 15000 }).catch(() => {
    throw new FalhaRpa(
      CODIGO.SELETOR_AUSENTE,
      `O formulário do MPSP não trocou para ${ehPj ? 'Pessoa Jurídica' : 'Pessoa Física'}.`,
    );
  });
};

/**
 * Escreve num input do jeito que o framework enxerga: o setter nativo do `value` mais os eventos.
 * Atribuir `.value` direto não notifica o binding, e o campo volta vazio na validação.
 */
const preencher = async (page, seletor, valor) => {
  if (!valor) return;
  await page.evaluate((sel, v) => {
    const e = document.querySelector(sel);
    if (!e) return;
    const setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
    setter.call(e, v);
    e.dispatchEvent(new Event('input', { bubbles: true }));
    e.dispatchEvent(new Event('change', { bubbles: true }));
  }, seletor, valor);
};

/** Injeta o token resolvido lá fora no textarea que o Google esconde (`display: none`). */
const injetarCaptcha = async (page, token) => {
  if (!token) return;
  await page.evaluate((t) => {
    const alvo = document.querySelector('[name="g-recaptcha-response"], #g-recaptcha-response');
    if (!alvo) return;
    alvo.value = t;
    alvo.dispatchEvent(new Event('change', { bubbles: true }));
  }, token);
};

/**
 * Pede a certidão e devolve o que a tela de resultado disser.
 *
 * @param {object} corpo
 * @param {'Civil'|'Criminal'} corpo.tipo_certidao
 * @param {'PF'|'PJ'} corpo.tipo_pessoa
 * @param {string} corpo.nome         nome completo ou razão social
 * @param {string} corpo.documento    CPF ou CNPJ, só dígitos
 * @param {string} [corpo.nascimento] dd/mm/aaaa — criminal PF
 * @param {string} [corpo.nome_mae]   criminal PF
 * @param {string} [corpo.captcha_token] token do reCAPTCHA v2, resolvido pelo Laravel
 */
export const pedirCertidao = async (corpo) => {
  const tipo = corpo.tipo_certidao === 'Criminal' ? 'Criminal' : 'Civil';
  const ehPj = String(corpo.tipo_pessoa ?? '').toUpperCase() === 'PJ';
  const documento = String(corpo.documento ?? '').replace(/\D/g, '');
  const nome = String(corpo.nome ?? '').trim();

  if (documento === '' || nome === '') {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      'MPSP exige nome/razão social e o documento do consultado.',
    );
  }

  return comPagina(async (page) => {
    await passarPeloDesafio(page, `${BASE}?tipoCertidaoManifestacaoOuvidoria=${tipo}`);

    await escolherTipoPessoa(page, ehPj);
    await preencher(page, ehPj ? '#txtRazaoSocial, [name=txtRazaoSocial]' : '#txtNome, [name=txtNome]', nome);
    await preencher(page, ehPj ? '#txtCnpj, [name=txtCnpj]' : '#txtCpf, [name=txtCpf]', documento);

    // Criminal de PESSOA FÍSICA aceita dois caminhos, e o portal os escreve na própria tela:
    // nome + CPF, OU nome + nascimento + nome da mãe. Mandamos o que veio; o portal decide.
    if (tipo === 'Criminal' && !ehPj) {
      await preencher(page, '#txtDataNascimento, [name=txtDataNascimento]', corpo.nascimento);
      await preencher(page, '#txtNomeMae, [name=txtNomeMae]', corpo.nome_mae);
    }

    await injetarCaptcha(page, corpo.captcha_token);

    const conferencia = await page.evaluate((pj) => ({
      nome: document.querySelector(pj ? '#txtRazaoSocial,[name=txtRazaoSocial]' : '#txtNome,[name=txtNome]')?.value ?? '',
      documento: document.querySelector(pj ? '#txtCnpj,[name=txtCnpj]' : '#txtCpf,[name=txtCpf]')?.value ?? '',
    }), ehPj);

    // 🔴 Conferir ANTES de submeter. O portal aceita formulário meio preenchido e devolve certidão
    // de quem não foi pedido — e aí o erro já custou.
    if (conferencia.documento.replace(/\D/g, '') !== documento) {
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        'O documento não ficou no campo do MPSP — o formulário mudou de forma.',
      );
    }

    await (await page.evaluateHandle(() => [...document.querySelectorAll('button, input[type=submit]')]
      .find((b) => /pr[óo]ximo/i.test(b.textContent || b.value || '')))).asElement()?.click();
    await dorme(5000);

    // Passo 2 é uma tela de TERMOS com o botão "Emitir Certidão" — não é o resultado. Clicar nele
    // navega direto para o PDF; a tela nunca mostra "consta"/"nada consta".
    const ehPdf = (u) => /GerarRelatorioCertidao/i.test(u) && /[?&]q=/.test(u);

    /*
     * 🔴 Os bytes vêm do PROTOCOLO do navegador, pausando a resposta ANTES de o Chrome entregá-la
     * ao visualizador embutido. As outras duas formas foram medidas e falham:
     *
     *   - `fetch()` da mesma origem, com cookie: **403**. O Cloudflare separa XHR de navegação.
     *   - navegar e ler o corpo da resposta: **200 `application/pdf` com corpo vazio** (ou a casca
     *     HTML do visualizador, `<embed type="application/x-google-chrome-pdf">`). Os bytes já
     *     foram consumidos pelo plugin e o buffer da rede não os guarda.
     */
    const cdp = await page.target().createCDPSession();
    await cdp.send('Fetch.enable', {
      patterns: [{ urlPattern: '*GerarRelatorioCertidao*', requestStage: 'Response' }],
    });

    let arquivo = null;
    let urlDocumento = null;
    cdp.on('Fetch.requestPaused', async (e) => {
      try {
        if (ehPdf(e.request.url)) {
          urlDocumento = e.request.url;
          const corpo = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
          arquivo = {
            status: e.responseStatusCode ?? null,
            tipo: (e.responseHeaders ?? []).find((h) => /content-type/i.test(h.name))?.value ?? null,
            base64: corpo.base64Encoded ? corpo.body : Buffer.from(corpo.body, 'utf8').toString('base64'),
          };
        }
      } catch { /* segue: liberar a requisição importa mais que o corpo */ }
      try { await cdp.send('Fetch.continueRequest', { requestId: e.requestId }); } catch { /* já seguiu */ }
    });

    await page.evaluate(() => {
      const b = [...document.querySelectorAll('button, input[type=submit], a')]
        .find((x) => /emitir certid/i.test(x.textContent || x.value || ''));
      b?.click();
    });
    for (let i = 0; i < 60 && !arquivo; i++) await dorme(1000);
    await cdp.send('Fetch.disable').catch(() => {});

    if (!arquivo) {
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        'O MPSP não entregou o PDF da certidão depois de "Emitir Certidão".',
        { recuperavel: true },
      );
    }

    /*
     * 🔴 **`content-type` NÃO é prova.** Medido em 2026-09-09 no caminho CRIMINAL de PJ: a origem
     * responde `200` com `content-type: application/pdf` e o corpo é uma **página de erro HTML**
     * ("Erro 400 — Requisição inválida"). Sem esta checagem o módulo devolvia SUCESSO, e o Laravel
     * arquivaria a página de erro como se fosse a certidão do cliente.
     *
     * A prova é a assinatura do arquivo: todo PDF começa com `%PDF`.
     */
    const bytes = Buffer.from(arquivo.base64, 'base64');
    if (bytes.subarray(0, 4).toString('latin1') !== '%PDF') {
      const dica = bytes.subarray(0, 400).toString('utf8').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
      throw new FalhaRpa(
        CODIGO.FORMA_INESPERADA,
        `O MPSP respondeu no lugar do PDF: ${dica.slice(0, 160)}`,
        { recuperavel: true, contexto: { tipo_certidao: tipo, bytes: bytes.length } },
      );
    }

    /*
     * A URL do PDF carrega o pedido inteiro em base64 — inclusive o `HashValido`, que é o código
     * pelo qual a certidão se valida no portal. Devolvemos decodificado porque é dado ESTRUTURADO
     * de graça: o PDF em si é intraduzível (fonte CID com mapa de identidade), e a única palavra
     * legível dentro dele é justamente "ValidarCertidao".
     *
     * ⚠️ **O veredito NÃO está aqui nem sai do PDF.** Quem o afirma é a página de validação do
     * portal, alimentada pelo `HashValido`. Enquanto isso não estiver implementado, o Laravel tem
     * o documento e a procedência, e não deve inventar "consta"/"nada consta".
     */
    let pedido = null;
    try {
      const q = new URL(urlDocumento).searchParams.get('q');
      pedido = JSON.parse(Buffer.from(q, 'base64').toString('utf8'));
    } catch { /* sem metadados: o PDF ainda vale */ }

    /*
     * 🔴 O PDF vai para o VOLUME compartilhado, não no corpo da resposta. É a convenção da casa
     * (`cndt/emissao.js`, `tjmg/certidao.js`, `portal-transparencia.js`), e o motivo é o `arquivo_rpa`
     * que o `ProcessarConsultaJob` sabe adotar — devolver base64 obrigaria uma segunda forma de
     * entregar documento no motor, só para esta fonte.
     *
     * ⚠️ Caminho RELATIVO a `storage/app`. O volume é o mesmo nos dois contêineres, mas o RPA o
     * monta em `/dados` e o Laravel em `storage/`: devolver o absoluto daqui produz um
     * `arquivo_path` que não abre em tela nenhuma (foi o defeito das certidões do TJMG até
     * 2026-08-28).
     */
    const relativo = join('rpa', 'mpsp');
    mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
    const nomeArquivo = `mpsp-${tipo.toLowerCase()}-${documento}-${Date.now()}.pdf`;
    writeFileSync(caminhoSeguro(join('app', relativo, nomeArquivo)), bytes);

    /*
     * 🔴 O TEXTO sai por `pdftotext`, não por extração manual — e essa distinção custou meio dia.
     * Ler os literais do PDF à mão devolve substituição sequencial (`UVWXYZ[X\\]^_`) porque a fonte
     * é CID e o `ToUnicode` é identidade; a conclusão fácil ("o texto não é extraível") estava
     * ERRADA. O poppler implementa o mapeamento de verdade e devolve a frase inteira, inclusive o
     * "NADA CONSTA".
     *
     * Quem decide o veredito é o Laravel — o robô entrega o texto cru, pela mesma regra do
     * `/portal/buscar`: o contêiner não conhece regra de negócio.
     */
    let texto = '';
    try {
      texto = execFileSync('pdftotext', ['-layout', caminhoSeguro(join('app', relativo, nomeArquivo)), '-'], {
        encoding: 'utf8', timeout: 20000, maxBuffer: 4 * 1024 * 1024,
      });
    } catch (e) {
      // Sem texto o Laravel cai em INDETERMINADO e o documento segue entregue — melhor que
      // derrubar uma certidão que já foi emitida e paga.
      log.info('mpsp: pdftotext falhou', { erro: e.message });
    }

    return {
      estado: ESTADO.SUCESSO,
      tipo_certidao: tipo,
      url_documento: urlDocumento,
      arquivo: join(relativo, nomeArquivo),
      bytes: bytes.length,
      texto: texto.replace(/\s+/g, ' ').trim().slice(0, 8000),
      // Cru, como veio da origem. Quem interpreta é o Laravel — o robô não conhece regra de
      // negócio, pela mesma razão do `/portal/buscar`.
      pedido,
      codigo_validacao: pedido?.HashValido ?? null,
      emitida_em: pedido?.DataEmissao ?? null,
    };
  });
};
