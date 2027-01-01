import { CODIGO, FalhaRpa } from '../erros.js';

// Um campo já preenchido mostra o valor no lugar do placeholder. Localizar pelo controle
// ou pelo rótulo associado, nunca pelo valor que se espera encontrar.
const campoDeOrigem = async (page, nome) => {
  const alvo = await page.evaluateHandle((chave) => {
    const controles = [...document.querySelectorAll('p-dropdown, p-select, input[formcontrolname], select[formcontrolname]')];
    const achados = controles.filter((el) => {
      if (!el.getClientRects().length) { return false; }
      const controle = (el.getAttribute('formcontrolname') || '').toLowerCase();
      if (controle.replace(/^id/, '').replace(/^uf/, '') === chave) { return true; }
      const id = el.getAttribute('inputid') || el.id;
      const label = (id && document.querySelector(`label[for="${CSS.escape(id)}"]`))
        || el.closest('.p-float-label, p-floatlabel, .p-floatlabel')?.querySelector('label');
      return label?.innerText.replace(/[*:]/g, '').trim().toLowerCase() === chave;
    });
    return achados.length === 1 ? achados[0] : null;
  }, nome);
  const campo = alvo.asElement();
  if (!campo) {
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `o TJPA não identificou o campo de ${nome} na conferência`);
  }

  return campo;
};

const conferirOrigem = async (campo, nome, esperado) => {
  const valor = await campo.evaluate((el) => {
    if (!el.isConnected || !el.getClientRects().length) { return ''; }
    if (el.matches('input')) { return el.value; }
    if (el.matches('select')) { return el.selectedOptions[0]?.textContent || ''; }
    const label = el.querySelector('.p-dropdown-label, .p-select-label');
    return label?.getClientRects().length ? label.innerText : '';
  });
  if (valor.trim().toUpperCase() !== esperado.toUpperCase()) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `o TJPA não confirmou a ${nome} informada`);
  }
};

export const conferirOrigemPf = async (page, naturalidade, nacionalidade, escolherNoDropdown) => {
  if (!naturalidade.trim() || nacionalidade !== 'BRASIL') {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'origem de nascimento ausente ou sem suporte no TJPA');
  }

  const nascimento = await campoDeOrigem(page, 'naturalidade');
  await escolherNoDropdown(page, 'Naturalidade', naturalidade, 'Naturalidade', { exato: true, campo: nascimento });
  await conferirOrigem(nascimento, 'naturalidade', naturalidade);
  const pais = await campoDeOrigem(page, 'nacionalidade');
  await conferirOrigem(pais, 'nacionalidade', nacionalidade);
};
