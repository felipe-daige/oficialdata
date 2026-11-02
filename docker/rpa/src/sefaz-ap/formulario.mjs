/**
 * SEFAZ-AP / ATF DIA_060. Contrato CNPJ/PDF medido; E2E implantado em02/11/2026,gate fechado.
 * docs/provedores/sefaz-ap/certidao-debitos.md
 * O HTML legado associa controles a form.elements apesar do outerHTML vazio do form.
 * Nenhuma tentativa automática, solver, troca de identidade ou fallback pago.
 */
export const ENTRADA = 'https://www.sefaz.ap.gov.br/sate/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060';
export const EMISSAO = 'https://www.sefaz.ap.gov.br/sate/dia/DIAf_EmitirCertidaoDebito.do';

export function planoDoAto(documento) {
  const cnpj = String(documento ?? '').replace(/[.\/-]/g, '');
  if (!/^\d{14}$/.test(cnpj)) throw Error('A descoberta AP cobre CNPJ numérico; CPF exige RG, órgão e UF ainda não homologados.');
  return { uf: 'AP', documento: cnpj, metodo: 'POST', url: EMISSAO,
    operacao: 'Submeter', maximo_submissoes: 1, custo_solver: 0, gate_aberto: false };
}

export function conferirContrato(contrato) {
  const campos = contrato?.campos ?? [];
  const tem = (nome, valor) => campos.some(c => c.nome === nome && (valor === undefined || c.valor === valor));
  if (contrato?.action !== EMISSAO || contrato?.method !== 'post' || contrato?.target !== 'blank'
    || !tem('hidAcao', 'gerar') || !tem('hidHistorico', '-1') || !tem('hidLimpar', '')
    || !tem('rdbTpDocumento', '2') || !tem('edtNrDocumento', '') || !tem('btnAvancar', 'Submeter')
    || contrato.captcha || contrato.camposAdicionais) {
    throw Error('Contrato AP mudou; medir novamente antes de emitir.');
  }
  return contrato;
}

export async function abrirFormulario(page, { timeout = 25000 } = {}) {
  // Um timeout não autoriza outro GET: examinar o frame desta mesma navegação.
  await page.goto(ENTRADA, { waitUntil: 'domcontentloaded', timeout }).catch(e => {
    if (e.name !== 'TimeoutError') throw e;
  });
  const frame = await page.waitForFrame(f => f.name() === 'contents'
    && f.url().split('?')[0] === EMISSAO, { timeout });
  await frame.waitForSelector('input[name="btnAvancar"]', { timeout });
  return frame;
}

export async function lerContrato(frame) {
  return frame.evaluate(() => {
    const f = document.forms[0];
    return { action: f?.action, method: f?.method, target: f?.target,
      campos: [...(f?.elements ?? [])].map(x => ({ nome: x.name, tipo: x.type, valor: x.value })),
      captcha: !!document.querySelector('[name*="captcha" i],iframe[src*="captcha" i],script[src*="captcha" i]'),
      camposAdicionais: [...document.querySelectorAll('input,select,textarea')].some(x => ![
        'hidAcao', 'hidHistorico', 'hidLimpar', 'rdbTpDocumento', 'edtNrDocumento', 'btnAvancar',
      ].includes(x.name)),
    };
  });
}

/** Adapter/smoke autorizado: um submit nativo; não repetir após resultado ambíguo. */
export async function submeterUmaVez(frame, documento, { confirmo = false } = {}) {
  if (confirmo !== true) throw Error('Emissão AP exige autorização específica e confirmo=true.');
  const plano = planoDoAto(documento);
  conferirContrato(await lerContrato(frame));
  const selecionado = await frame.$eval('input[name="rdbTpDocumento"][value="2"]', radio => {
    radio.click();
    return radio.checked;
  });
  if (!selecionado) throw Error('O formulário AP não selecionou CNPJ; nada submetido.');
  const preenchido = await frame.$eval('input[name="edtNrDocumento"]', (input, documento) => {
    // A máscara keypress legada altera texto durante a digitação. Preencher o valor
    // canônico mantém a validação/DV do onsubmit intactos, sem manipular campo oculto.
    input.value = documento.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    return input.value.replace(/\D/g, '');
  }, plano.documento);
  if (preenchido !== plano.documento) throw Error('A máscara AP alterou o documento; nada submetido.');
  // Validação e onclick NATIVOS, inclusive hidLimpar=true. Nunca form.submit().
  // Falha após este clique é pedido ambíguo: o chamador não deve repetir.
  await frame.$eval('input[name="btnAvancar"][value="Submeter"]', botao => botao.click());
  return plano;
}
