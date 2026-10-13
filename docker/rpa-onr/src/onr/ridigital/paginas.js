import { CODIGO, FalhaRpa } from '../../erros.js';

/**
 * As duas telas "Meus pedidos" do RI Digital que os robôs de matrícula e certidão leem. Nada além
 * delas é navegado por este módulo. docs/provedores/onr/robos-matricula-certidao.md
 */
export const PAGINAS = Object.freeze({
  vm: 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx',
  certidao: 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx',
});

/**
 * DETALHE de um pedido: é ali, e não na listagem, que ficam os anexos (recibo do cartório ×
 * certidão). A listagem da certidão tem uma linha por PEDIDO e o abre com `fncDetalhes(IDPedido)`
 * (F0, 2026-10-09). Só a certidão tem essa tela mapeada.
 */
export const DETALHES = Object.freeze({
  certidao: 'https://ridigital.org.br/CertidaoDigital/lstConsultaPedidos.aspx',
});

// Chave PRÓPRIA do mapa: `PAGINAS['constructor']` existe (é herdado de Object) e não é tela nenhuma.
export const urlDaPagina = (servico) => {
  if (!Object.hasOwn(PAGINAS, servico)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `serviço desconhecido: ${String(servico)}`);
  }
  return PAGINAS[servico];
};

/** O IDPedido entra na URL: só dígitos, nada que acrescente parâmetro ou caminho. */
export const urlDoDetalhe = (servico, idPedido) => {
  if (!Object.hasOwn(DETALHES, servico)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `serviço sem tela de detalhe: ${String(servico)}`);
  }
  const id = String(idPedido ?? '');
  if (!/^\d{6,10}$/.test(id)) {
    throw new FalhaRpa(
      CODIGO.FORMA_INESPERADA,
      `IDPedido inválido (só dígitos, de 6 a 10): ${JSON.stringify(id.slice(0, 24))}`,
    );
  }
  return `${DETALHES[servico]}?IDPedido=${id}`;
};

/**
 * Telas do PEDIDO de certidão, lidas por GET para medir campos e cascatas antes do pedido próprio
 * (F4, 2026-10-13). GET de página WebForms não pede nada: o ato exige POST com o botão da tela. Só
 * `Default.aspx` e formulários `frm*.aspx`, com no máximo `?UF=` numérico — tela de ação (cancelar,
 * pagar, imprimir) não cabe no padrão.
 */
export const BASE_PEDIDO_CERTIDAO = 'https://ridigital.org.br/CertidaoDigital/';

export const urlDoFormulario = (pagina, uf = null) => {
  const nome = String(pagina ?? '');
  if (!/^(?:Default|frm[A-Za-z]{3,40})\.aspx$/.test(nome)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `tela de pedido fora do mapa: ${JSON.stringify(nome.slice(0, 48))}`);
  }
  if (uf !== null && !/^\d{1,2}$/.test(String(uf))) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `UF da tela de pedido inválida: ${JSON.stringify(String(uf).slice(0, 8))}`);
  }
  return `${BASE_PEDIDO_CERTIDAO}${nome}${uf === null ? '' : `?UF=${uf}`}`;
};

/** O portal manda para o login quando a sessão caiu — e devolve 200, então só a URL denuncia. */
export const caiuNoLogin = (url) => /\/(Acesso|LoginGeral)\.aspx/i.test(String(url ?? ''));
