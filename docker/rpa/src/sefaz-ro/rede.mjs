/** Cabeçalhos físicos CDP só no registrador PRIVADO da tentativa. Nunca no resumo. */
export async function capturarRedeRo(cdp, resultado, registrarPrivado) {
  const ids = new Set(), antecipados = new Map(), ouvintes = [];
  let fila = Promise.resolve(), falhou = false, pedido = false, extraPedido = false, extraResposta = false;
  const salvar = (tipo, evento) => {
    fila = fila.then(() => registrarPrivado(tipo, evento)).catch(() => { falhou = true; });
  };
  const ouvir = (nome, f) => { cdp.on(nome, f);ouvintes.push([nome, f]); };
  ouvir('Network.requestWillBeSent', e => {
    const inicial = e.request?.method === 'POST' && e.request?.url === resultado;
    if (!inicial && !ids.has(e.requestId)) return;
    ids.add(e.requestId);pedido = true;salvar('REDE_PEDIDO', e);
    for (const [tipo, extra] of antecipados.get(e.requestId) ?? []) {
      salvar(tipo, extra);
      if (tipo === 'REDE_HEADERS_PEDIDO') extraPedido = true;else extraResposta = true;
    }
    antecipados.delete(e.requestId);
  });
  for (const [nome, tipo] of [['Network.requestWillBeSentExtraInfo', 'REDE_HEADERS_PEDIDO'],
    ['Network.responseReceivedExtraInfo', 'REDE_HEADERS_RESPOSTA']]) {
    ouvir(nome, e => {
      if (ids.has(e.requestId)) {
        salvar(tipo, e);if (tipo === 'REDE_HEADERS_PEDIDO') extraPedido = true;else extraResposta = true;
      } else {
        // ExtraInfo pode chegar antes do evento normal. Limitar memória; descartar terceiros.
        if (!antecipados.has(e.requestId) && antecipados.size >= 32) antecipados.delete(antecipados.keys().next().value);
        const lista = antecipados.get(e.requestId) ?? [];
        if (lista.length < 8) lista.push([tipo, e]);
        antecipados.set(e.requestId, lista);
      }
    });
  }
  await cdp.send('Network.enable');
  return {
    resumo: () => ({ pedido_observado: pedido, headers_pedido_observados: extraPedido,
      headers_resposta_observados: extraResposta, falha_persistencia: falhou }),
    async drenar() { await fila;if (falhou) throw Error('PERSISTENCIA_REDE_RO_FALHOU'); },
    async fechar() {
      for (const [nome, f] of ouvintes) cdp.off(nome, f);
      await fila;antecipados.clear();await cdp.send('Network.disable');
    },
  };
}
