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
 * `Default.aspx`, o `Formulario*.aspx` que ela carrega num iframe (`#framePage`, medido em 2026-10-13)
 * e formulários `frm*.aspx`, sem verbo de ação no nome, com no máximo uma consulta da
 * lista medida: `UF=<n>` ou a do link do menu (`from=menu&digital=1` — sem ela o portal volta para
 * `Default.aspx`, medido em 2026-10-13).
 */
export const BASE_PEDIDO_CERTIDAO = 'https://ridigital.org.br/CertidaoDigital/';

export const urlDoFormulario = (formulario) => {
  const [nome, consulta = null, ...resto] = String(formulario ?? '').split('?');
  if (resto.length || !/^(?:Default|Formulario[A-Za-z0-9]{0,20}|frm[A-Za-z]{3,40})\.aspx$/.test(nome)
    || /cancel|exclu|pag|confirm|conclu|estorn|devol|remov|apag/i.test(nome)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `tela de pedido fora do mapa: ${JSON.stringify(String(formulario ?? '').slice(0, 64))}`);
  }
  if (consulta !== null && !/^(?:UF=\d{1,2}|from=menu&digital=1)$/.test(consulta)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `consulta da tela de pedido fora da lista: ${JSON.stringify(consulta.slice(0, 32))}`);
  }
  return `${BASE_PEDIDO_CERTIDAO}${nome}${consulta === null ? '' : `?${consulta}`}`;
};

/** O portal manda para o login quando a sessão caiu — e devolve 200, então só a URL denuncia. */
export const caiuNoLogin = (url) => /\/(Acesso|LoginGeral)\.aspx/i.test(String(url ?? ''));
