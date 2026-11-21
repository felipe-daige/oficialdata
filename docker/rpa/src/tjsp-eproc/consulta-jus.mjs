/** Orquestração documental desativada por padrão; seletores pertencem ao adaptador homologado. */
import { classificar } from '../../ferramentas/eproc-jus-manter.mjs';
export function validarConsulta({ documento, base = 'SP', incluirBaixados = false, limitePaginas = 1 }) {
  if (typeof documento !== 'string' || !/^[\d.\/-]+$/.test(documento)) throw Error('Documento inválido');
  const d = documento.replace(/\D/g, '');
  if (![11, 14].includes(d.length) || /^(\d)\1+$/.test(d)) throw Error('Documento inválido');
  // Dois verificadores, CPF e CNPJ numéricos; alfanumérico requer contrato próprio.
  const pesos = d.length === 11 ? [10, 11] : [5, 6];
  for (let passo = 0; passo < 2; passo++) {
    const n = d.length - 2 + passo;
    let peso = pesos[passo], soma = 0;
    for (let i = 0; i < n; i++) {
      soma += Number(d[i]) * peso--;
      if (d.length === 14 && peso < 2) peso = 9;
    }
    const resto = soma % 11, digito = resto < 2 ? 0 : 11 - resto;
    if (digito !== Number(d[n])) throw Error('Documento inválido');
  }
  if (base !== 'SP') throw Error('Base sem pesquisa documental homologada');
  if (typeof incluirBaixados !== 'boolean' || !Number.isInteger(limitePaginas) || limitePaginas < 1 || limitePaginas > 20) throw Error('Escopo inválido');
  return { documento: d, base, incluirBaixados, limitePaginas };
}

export async function consultarJus(pedido, { habilitado = false, porta }) {
  if (!habilitado) return { status: 'DESATIVADA', registros: [], completa: false };
  const p = validarConsulta(pedido);
  try {
    return await porta.exclusivo(async () => {
      const sessao = classificar(await porta.lerSessao());
      if (sessao !== 'VIVA') return { status: ['SSO', 'ENCERRADA'].includes(sessao)
        ? 'AGUARDANDO_INTERVENCAO_HUMANA' : 'INDETERMINADA', registros: [], completa: false };
      const registros = [], vistos = new Set(), paginas = new Set();
      let total = null;
      for (let numero = 1; numero <= p.limitePaginas; numero++) {
        const r = numero === 1 ? await porta.pesquisar(p) : await porta.proximaPagina();
        // Nunca transformar tela vazia, desafio ou sessão expirada em negativa.
        if (r.estado !== 'RESULTADOS' || !Number.isSafeInteger(r.total) || r.total < 0
          || !Array.isArray(r.registros) || typeof r.paginaId !== 'string'
          || !r.paginaId || paginas.has(r.paginaId) || typeof r.temProxima !== 'boolean'
          || (total !== null && total !== r.total)) return { status: 'INDETERMINADA', registros: [], completa: false };
        paginas.add(r.paginaId); total = r.total;
        for (const item of r.registros) {
          if (!/^\d{7}-\d{2}\.\d{4}\.8\.26\.\d{4}$/.test(item.numero ?? '')) return { status: 'INDETERMINADA', registros: [], completa: false };
          if (!vistos.has(item.numero)) {
            vistos.add(item.numero);
            registros.push({ numero: item.numero }); // Sem nomes/documentos/links assinados no DTO inicial.
          }
        }
        if (!r.temProxima) {
          if (registros.length !== total || (total === 0 && r.vazioExplicito !== true)) return { status: 'INDETERMINADA', registros: [], completa: false };
          return { status: total ? 'ENCONTRADOS' : 'SEM_RESULTADOS_NO_ESCOPO', registros,
            completa: true, total, escopo: { base: 'SP', incluirBaixados: p.incluirBaixados } };
        }
      }
      return { status: 'PARCIAL', registros, completa: false, total,
        escopo: { base: 'SP', incluirBaixados: p.incluirBaixados } };
    });
  } catch { return { status: 'FALHA_TECNICA', registros: [], completa: false }; }
}
