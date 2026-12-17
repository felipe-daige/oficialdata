/**
 * Leituras puras da certidão de IPTU de SP (sem navegador), testadas em `testes/sp-iptu.test.js`.
 * Ficam fora de `certidao.js` para o teste não arrastar o puppeteer.
 */
import { CODIGO, FalhaRpa } from '../erros.js';

/** O campo do SQL recebe só os 11 dígitos e põe a máscara sozinho (medido em 27/11/2026). */
export const sqlDigitos = (sql) => {
  const digitos = String(sql ?? '').replace(/\D/g, '');
  if (digitos.length !== 11) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'O SQL do imóvel tem 11 dígitos (setor, quadra, lote e dígito).');
  }
  return digitos;
};

/**
 * Diálogo `alert()` que o formulário abre depois do Emitir. O do captcha errado é recuperável na
 * mesma aba (a página volta com imagem nova); qualquer outro vai cru para o Laravel decidir.
 */
export const classificarDialogo = (mensagem) =>
  /c[óo]digo da imagem inv[áa]lido/i.test(String(mensagem ?? '')) ? 'CAPTCHA_FORM' : 'OUTRO';

/**
 * O Laravel manda `prazo` (epoch em ms) até quando ainda espera a resposta. Pedido que ficou na
 * fila serial do robô além disso não deve abrir Chrome nem responder captcha: ninguém vai ler o
 * resultado, e a aba aberta ocuparia a única vaga de SP.
 */
export const prazoVencido = (prazo, agora = Date.now()) => {
  const limite = Number(prazo);
  return Number.isFinite(limite) && limite > 0 && agora > limite;
};

/** Trecho curto da tela para o erro e o log, quando o desfecho não é reconhecido. */
export const resumoTela = (texto, limite = 300) => String(texto ?? '').replace(/\s+/g, ' ').trim().slice(0, limite);

/**
 * Recusa por débito (medida em 28/11/2026): depois do captcha e da F5, a aba vai para
 * `frmListaInconsistenciasImob.aspx` com "Não foi possivel emitir a certidão para SQL informado. O
 * débito pode estar no SQL informado ou no SQL ascendente.", sem PDF nem diálogo. SP não emite
 * certidão positiva pela internet: esta tela É a resposta. Devolve a frase da prefeitura, ou `null`.
 */
export const recusaPorDebito = (url, texto) => {
  const tela = String(texto ?? '').replace(/\s+/g, ' ');
  const frase = tela.match(/N[ãa]o foi poss[íi]vel emitir a certid[ãa]o[^.]*\.(?:\s*O d[ée]bito[^.]*\.)?/i);

  if (frase) {
    return frase[0].replace(/\s+\./g, '.').trim();
  }

  if (/frmListaInconsistenciasImob/i.test(String(url ?? ''))) {
    return resumoTela(tela) || 'A Prefeitura de São Paulo não emitiu a certidão por pendência no SQL.';
  }

  return null;
};

export function alvoMobiliario(documento) {
  if (!/^(?:\d{11}|\d{14})$/.test(String(documento ?? ''))) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'Informe CPF ou CNPJ em dígitos.');
  }
  const tipo = String(documento).length === 11 ? 'CPF' : 'CNPJ';
  return { tipo, campo: '#ctl00_ConteudoPrincipal_txt' + tipo, documento: String(documento) };
}

export async function preencherMobiliaria(page, alvo) {
  const seletor = '#ctl00_ConteudoPrincipal_ddlTipoDocumento';
  await page.waitForSelector(seletor);
  if (await page.$eval(seletor, el => el.value) !== alvo.tipo) {
    await page.select(seletor, alvo.tipo);
  }
  await page.waitForSelector(alvo.campo, { visible: true });
  await page.click(alvo.campo, { clickCount: 3 });
  await page.keyboard.press('Backspace');
  await page.keyboard.type(alvo.documento, { delay: 60 });
}

export async function conferirDocumento(page, alvo) {
  const valor = await page.$eval(alvo.campo, el => el.value);
  if (valor.replace(/\D/g, '') !== alvo.documento) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'Documento divergente no formulário da prefeitura.');
  }
}

// Executada no navegador. Só a frase e as contagens saem da página.
export function lerTelaMobiliaria(documento, pagina = document) {
  const texto = (pagina.body?.innerText ?? '').replace(/\s+/g, ' ');
  const frase = texto.match(/Não foi poss[ií]vel emitir a certidão para o CNPJ informado\.(?: Para solicitar a certidão, o contribuinte deverá verificar eventuais pendências)?/i);
  if (!frase) {
    const aviso = /solicita[çc][ãa]o de an[áa]lise de d[ée]bitos aberta|contribuinte (?:sem cadastro|n[ãa]o cadastrado)/i;
    const mensagem = texto.match(aviso)?.[0];
    return mensagem ? { mensagem } : null;
  }

  const raizes = [...texto.matchAll(/CNPJ raiz:\s*([0-9./-]+)/gi)];
  const raiz = raizes[0]?.[1].replace(/\D/g, '');
  if (documento.length !== 14 || raizes.length !== 1 || raiz !== documento.slice(0, 8)) {
    return { motivo: 'TITULAR_NAO_CONFIRMADO', mensagem: 'Não foi possível confirmar a raiz do CNPJ na recusa.' };
  }

  const contagens = { ccm_pendentes: 0, debitos_pendentes: 0 };
  for (const tabela of pagina.querySelectorAll('table')) {
    let coluna = -1;
    let ccm = false;
    for (const linha of tabela.rows) {
      const celulas = Array.from(linha.cells, c => c.innerText.trim());
      const indice = celulas.findIndex(c => /^(pendências|pendentes)$/i.test(c));
      if (indice >= 0) {
        coluna = indice;
        ccm = /^pendências$/i.test(celulas[indice]);
        continue;
      }
      const valor = celulas[coluna];
      if (!valor) continue;
      if (ccm) {
        if (/^S$/i.test(valor)) contagens.ccm_pendentes++;
      } else {
        contagens.debitos_pendentes++;
      }
    }
  }
  return { motivo: 'RECUSA_CTM', mensagem: frase[0], contagens };
}
