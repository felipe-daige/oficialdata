import { CODIGO, FalhaRpa } from '../../erros.js';

/**
 * As duas telas "Meus pedidos" do RI Digital que os robôs de matrícula e certidão leem. Nada além
 * delas é navegado por este módulo. docs/provedores/onr/robos-matricula-certidao.md
 */
export const PAGINAS = Object.freeze({
  vm: 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx',
  certidao: 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx',
});

export const urlDaPagina = (servico) => {
  const url = PAGINAS[servico];
  if (!url) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `serviço desconhecido: ${String(servico)}`);
  return url;
};

/** O portal manda para o login quando a sessão caiu — e devolve 200, então só a URL denuncia. */
export const caiuNoLogin = (url) => /\/(Acesso|LoginGeral)\.aspx/i.test(String(url ?? ''));
