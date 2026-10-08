/**
 * Parsers puros da página de resultado da consulta pública de situação cadastral de CPF
 * (`ConsultaPublicaExibir.asp`). Só extraem/classificam texto — o veredito e a cobrança são do
 * Laravel (`RpaCadastroPfProvider`). Contrato: docs/provedores/receita-federal/cadastro-pf.md
 *
 * A entrada é o `innerText` da página. A Receita devolve `Ano do óbito` só quando a situação é
 * "Titular Falecido"; vivo não traz o rótulo (`anoObito = 0`), e o `> 0` a jusante decide `falecido`.
 */
// O `:` é OBRIGATÓRIO: o cabeçalho "Comprovante de Situação Cadastral no CPF" não tem dois-pontos
// e, sem essa trava, casava antes do campo real "Situação Cadastral: REGULAR". Todos os rótulos do
// comprovante trazem o `:`.
const pega = (texto, rotulo) => {
  const m = String(texto ?? '').match(new RegExp(rotulo + '\\s*:\\s*([^\\n]+)', 'i'));

  return m ? m[1].trim() : null;
};

export const lerResultado = (texto) => {
  const t = String(texto ?? '');
  const anoObitoTxt = pega(t, 'Ano do óbito');

  return {
    situacao: pega(t, 'Situação Cadastral'),
    nome: pega(t, 'Nome'),
    cpf: pega(t, 'CPF'),
    dataNascimento: pega(t, 'Data de Nascimento'),
    dataInscricao: pega(t, 'Data de Inscrição'),
    anoObito: anoObitoTxt ? Number(anoObitoTxt.replace(/\D/g, '')) || 0 : 0,
    codigoControle: pega(t, 'Código de controle do comprovante'),
  };
};

export const classificarDesfecho = (texto) => {
  const t = String(texto ?? '');

  // 🔴 O form re-exibido carrega o MESMO cabeçalho "Comprovante de Situação Cadastral no CPF" do
  // comprovante, então "Situação Cadastral" não distingue sucesso de falha. O que só o form tem:
  // "Preencha os campos", "Anti-Robô ... preenchido corretamente", "envie novamente". Isso vem antes
  // de tudo — captcha recusado ou re-exibição não são veredito sobre o titular.
  if (/preencha os campos|anti-?robô|preenchido corretamente|envie novamente/i.test(t)) {
    return 'INDETERMINADO';
  }

  if (/não existe no cadastro|não encontrad|inscrição informada|divergente/i.test(t)) {
    return 'NAO_ENCONTRADO';
  }

  // Sucesso de verdade traz o VALOR da situação (REGULAR/SUSPENSA/TITULAR FALECIDO/…), não só o
  // rótulo do cabeçalho.
  if (/Situação Cadastral\s*:?\s*(REGULAR|SUSPENSA|PENDENTE|CANCELAD|TITULAR FALECIDO|NULA|BAIXAD)/i.test(t)) {
    return 'SUCESSO';
  }

  return 'INDETERMINADO';
};
