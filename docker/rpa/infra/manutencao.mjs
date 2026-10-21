/** Ponte para manutenção legada: mantém regras do portal e centraliza a propriedade da aba. */
import { createHash } from 'node:crypto';
import { criarServicoSessoes } from './sessoes.mjs';
export function criarPonteManutencao({ catalogo, instancia, agruparPorOrigem = false, consentimentoMs = 20000, criar = criarServicoSessoes }) {
  const servicos = new Map();
  return {
    async comPagina(alvo, url, visitar) {
      // Identidade estável por aplicação e página de manutenção; não contém documento/token.
      const u = new URL(url);
      if (u.protocol !== 'https:' || u.hostname !== alvo.host) throw Error('Origem de manutenção inválida');
      const chave = createHash('sha256').update(agruparPorOrigem ? u.origin : u.origin + u.pathname).digest('hex').slice(0, 24);
      if (!servicos.has(chave)) servicos.set(chave, criar({ catalogo, consumidor: `manter-${chave}`, tetoMs: 20000, consentimentoMs }));
      const s = await servicos.get(chave);
      return s.comLease(instancia, page => visitar(Object.freeze({ ...page, close: async () => {} })));
    },
    // O loop legado desconecta a cada rodada. A ponte mantém conexões/abas até encerrar.
    async disconnect() {},
    async encerrar() {
      for (const s of servicos.values()) await (await s).encerrar();
      servicos.clear();
    },
  };
}
