/**
 * Certidão Negativa de Nada Consta do **TJES**, por robô próprio — R$ 0 de provedor, sem captcha.
 *
 * Contrato e provas: `docs/provedores/tjes/README.md` e `docs/provedores/tjes/smokes.md`.
 *
 * 🔴 **Três coisas que a medição de 2026-11-05 ensinou, e que o código depende:**
 * 1. O par que abre é **Chrome honesto + saída residencial**. Cada metade sozinha leva `403`.
 * 2. O POST leva os HIDDEN `cbNatureza`/`cbNaturezaAux`; os selects visíveis só têm `id`.
 * 3. A origem **não serve PDF** — o botão é `window.print()`. O papel é nosso (`page.pdf`), e por
 *    isso o veredito sai do TEXTO DA PÁGINA, não de `pdftotext` de um PDF que nós mesmos geramos.
 *
 * Tempo medido: 1ª instância 40–45 s (a primeira da janela paga o aquecimento), 2ª instância ~12 s.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { comPonte } from './ponte.mjs';
import { classificarRecusa, extrairCertidao } from './pedido.mjs';

const FORMULARIO = 'https://sistemas.tjes.jus.br/certidao-negativa/emitir';
const RESULTADO = /\/certidao-negativa\/resultado$/;

/**
 * Flags que tiram o tráfego de fundo do Chrome do túnel pago. O filtro da ponte já desvia o que
 * escapa; estas evitam a requisição inteira.
 */
const FLAGS_SEM_FUNDO = [
  '--disable-component-update', '--disable-background-networking', '--disable-sync',
  '--disable-domain-reliability', '--no-pings', '--disable-client-side-phishing-detection',
  '--safebrowsing-disable-auto-update',
  '--disable-features=OptimizationHints,OptimizationGuideModelDownloading,Translate,MediaRouter',
];

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

/** Preenche o formulário na página. Roda DENTRO do navegador: nada de closure externa aqui. */
const preencher = (p) => {
  const disp = (el, ev) => el.dispatchEvent(new Event(ev, { bubbles: true }));
  const porValor = (valor, indice) => {
    const radios = [...document.querySelectorAll('input[name=rbPessoa]')];
    return radios.find((r) => (r.value || '').toUpperCase() === valor) ?? radios[indice];
  };
  const escrever = (id, valor) => {
    const el = document.querySelector(id);
    if (!el) throw new Error(`campo ausente: ${id}`);
    el.value = valor ?? '';
    disp(el, 'input');
    disp(el, 'change');
  };

  (p.pessoa === 'PF' ? porValor('F', 0) : porValor('J', 1)).click();

  if (p.pessoa === 'PF') {
    escrever('#edCpf', p.documento);
    escrever('#edPrimeiroNome', p.primeiroNome);
    escrever('#edMae', p.mae);
    if (p.pai) escrever('#edPai', p.pai);
  } else {
    escrever('#edCnpj', p.documento);
    escrever('#edRazaoSocial', p.razaoSocial);
  }

  const inst = document.querySelector('#cbInstancia');
  inst.value = p.instancia;
  disp(inst, 'change');
};

/** Natureza: mexe no select que a página mostra e GARANTE os hidden, que são o que o POST leva. */
const escolherNatureza = (p) => {
  const disp = (el, ev) => el.dispatchEvent(new Event(ev, { bubbles: true }));
  const sel = document.querySelector(p.instancia === '1' ? '#cbNatureza1' : '#cbNatureza2');
  if (sel) {
    sel.value = p.natureza;
    disp(sel, 'change');
  }

  const h = document.querySelector('#cbNatureza');
  const ha = document.querySelector('#cbNaturezaAux');
  if (!h || !ha) throw new Error('campo oculto de natureza ausente');
  if (h.value !== p.natureza) {
    h.value = p.natureza;
    ha.value = p.naturezaAux;
  }

  return { natureza: h.value, aux: ha.value };
};

/**
 * Emite UMA certidão e devolve o papel + o texto cru.
 *
 * @param {object} pedido já validado por `validarPedido`
 */
export const emitirCertidao = async (pedido) => comPonte((argsProxy) =>
  comChromeHonesto('tjes-certidao', async (page) => {
    // Sub-recurso de enfeite não entra no túnel pago: a home do TJES tem 5,9 MB de imagem e CSS.
    await page.setRequestInterception(true);
    page.on('request', (r) => (['image', 'font', 'media', 'stylesheet'].includes(r.resourceType()) ? r.abort() : r.continue()));

    const entrada = await page.goto(FORMULARIO, { waitUntil: 'networkidle2', timeout: 90000 });
    if (!entrada || entrada.status() >= 400) {
      // 403 aqui é o balanceador recusando o transporte — a prova é a saída, não o formulário.
      throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT,
        `O TJES recusou o acesso ao formulário (HTTP ${entrada?.status() ?? 'sem resposta'}).`,
        { recuperavel: true, contexto: { url: FORMULARIO } });
    }

    await page.evaluate(preencher, pedido);
    await dorme(900);
    const escolhida = await page.evaluate(escolherNatureza, pedido);
    if (escolhida.natureza !== pedido.natureza) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O formulário do TJES não aceitou a natureza pedida.',
        { recuperavel: false, contexto: escolhida });
    }

    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 120000 }).catch(() => {}),
      page.evaluate(() => {
        const b = [...document.querySelectorAll('button,input[type=submit],a')]
          .find((x) => /emitir certid/i.test(x.textContent || x.value || ''));
        if (!b) throw new Error('botão de emissão ausente');
        b.click();
      }),
    ]);
    await dorme(1500);

    const url = page.url();
    const texto = (await page.evaluate(() => document.body?.innerText ?? '')).replace(/\s+/g, ' ').trim();

    if (!RESULTADO.test(url)) {
      /*
       * A recusa volta no MESMO formulário, com a frase do motivo. Classificar antes de culpar o
       * transporte é o que separa "o tribunal está instável" (repetir resolve) de "o dado do alvo
       * não bate com o cadastro" (repetir nunca resolve, e o cliente precisa saber o quê corrigir).
       */
      const recusa = classificarRecusa(texto);
      if (recusa) {
        throw new FalhaRpa(recusa.codigo, recusa.mensagem,
          { recuperavel: false, contexto: { url, amostra: texto.slice(0, 400) } });
      }

      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O TJES não chegou à tela de resultado.',
        { recuperavel: true, contexto: { url, amostra: texto.slice(0, 400) } });
    }

    const lido = extrairCertidao(texto);
    if (!lido.numero) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'A tela de resultado do TJES veio sem número de certidão.',
        { recuperavel: true, contexto: { amostra: texto.slice(0, 400) } });
    }

    /*
     * ⚠️ Caminho RELATIVO a `storage/app`: o volume é o mesmo nos dois contêineres, mas o RPA o
     * monta em `/dados` e o Laravel em `storage/`. Absoluto daqui gera `arquivo_path` que não abre
     * em tela nenhuma (defeito que as certidões do TJMG já pagaram).
     */
    const relativo = join('rpa', 'tjes');
    mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
    const nome = `tjes-${pedido.instancia}g-${pedido.natureza}-${pedido.documento}-${Date.now()}.pdf`;
    await page.pdf({ path: caminhoSeguro(join('app', relativo, nome)), format: 'A4', printBackground: true });

    let bytes = 0;
    try {
      bytes = Number(execFileSync('stat', ['-c', '%s', caminhoSeguro(join('app', relativo, nome))], { encoding: 'utf8' }).trim());
    } catch { /* tamanho é diagnóstico, não requisito */ }

    log.info('tjes: certidão emitida', { numero: lido.numero, instancia: pedido.instancia, natureza: pedido.natureza, bytes });

    return {
      estado: ESTADO.SUCESSO,
      ...lido,
      instancia: pedido.instancia,
      natureza: pedido.natureza,
      natureza_rotulo: pedido.naturezaAux,
      documento: pedido.documento,
      nome: pedido.pessoa === 'PJ' ? pedido.razaoSocial : pedido.nome,
      arquivo: join(relativo, nome),
      bytes,
      // Cru. Quem decide "Negativa/Positiva/INDETERMINADO" é o Laravel — o robô não conhece regra
      // de negócio, pela mesma razão do MPSP.
      texto: texto.slice(0, 8000),
    };
  }, [...argsProxy, ...FLAGS_SEM_FUNDO]));
