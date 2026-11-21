import { ENTRADA } from '../../ferramentas/eproc-jus-manter.mjs';

/** Ponte com a infraestrutura: nenhuma abertura/conexão/fechamento de Chrome.
 * infraestrutura.comLease(instancia, fn) entrega uma aba própria já consentida.
 * Seletores medidos entram por formulario; ausente = consulta recusada.
 */
export function criarPortaJus({ infraestrutura, instancia = 'eproc-tjsp-jus', formulario = null }) {
  let page = null;
  const ler = async () => ({ html: await page.content(), url: await page.lerUrl() });
  const conferir = async () => {
    const u = new URL(await page.lerUrl());
    if (u.origin !== new URL(ENTRADA).origin || !u.pathname.startsWith('/eproc/')) throw Error('Origem não autorizada');
  };
  return {
    async exclusivo(fn) {
      if (page) throw Error('Instância em uso');
      return infraestrutura.comLease(instancia, async propria => {
        if (page) throw Error('Instância em uso');
        page = propria;
        try { return await fn(); } finally { page = null; }
      });
    },
    async visitarEntrada() {
      if (!page) throw Error('Lease ausente');
      await page.goto(ENTRADA, { timeout: 20000 });
      return ler();
    },
    async lerSessao() { if (!page) throw Error('Lease ausente'); return ler(); },
    async pesquisar(pedido) {
      if (!page || !formulario) throw Error('Formulário não homologado');
      await conferir();
      return formulario.pesquisar(page, pedido);
    },
    async proximaPagina() {
      if (!page || !formulario) throw Error('Formulário não homologado');
      await conferir();
      return formulario.proximaPagina(page);
    },
  };
}
