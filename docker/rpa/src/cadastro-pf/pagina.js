/**
 * Parsers puros da página de resultado da consulta pública de situação cadastral de CPF
 * (`ConsultaPublicaExibir.asp`). Só extraem/classificam texto — o veredito e a cobrança são do
 * Laravel (`RpaCadastroPfProvider`). Contrato: docs/plataforma/rpa/cadastro-pf.md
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

  if (/não existe no cadastro|não encontrad|inscrição informada|divergente/i.test(t)) {
    return 'NAO_ENCONTRADO';
  }

  if (/Situação Cadastral/i.test(t)) {
    return 'SUCESSO';
  }

  return 'INDETERMINADO';
};
