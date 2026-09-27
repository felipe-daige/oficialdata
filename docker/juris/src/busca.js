/**
 * Contrato de `POST /buscar`. Devolve { consulta } normalizada ou { erro } legível — nunca lança,
 * porque entrada de cliente ruim é 400, não 500.
 */
const DATA = /^\d{4}-\d{2}-\d{2}$/;
const SLUG = /^[a-z][a-z0-9]{1,11}$/;
const TEXTO_MAX = 20000;

const ehObjeto = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);

export const validarBusca = (corpo) => {
  if (!ehObjeto(corpo)) return { erro: 'corpo deve ser objeto JSON' };

  const texto = corpo.texto ?? '';
  if (typeof texto !== 'string' || texto.length > TEXTO_MAX) {
    return { erro: `texto deve ser string de até ${TEXTO_MAX} caracteres` };
  }

  const filtros = corpo.filtros ?? {};
  if (!ehObjeto(filtros)) return { erro: 'filtros deve ser objeto' };

  const tribunais = filtros.tribunais ?? [];
  if (!Array.isArray(tribunais) || !tribunais.every((t) => typeof t === 'string' && SLUG.test(t))) {
    return { erro: 'filtros.tribunais deve ser lista de slugs (ex.: ["stj","tjsp"])' };
  }

  for (const campo of ['de', 'ate']) {
    const valor = filtros[campo];
    if (valor !== undefined && !(typeof valor === 'string' && DATA.test(valor))) {
      return { erro: `filtros.${campo} deve ser AAAA-MM-DD` };
    }
  }
  if (filtros.de && filtros.ate && filtros.de > filtros.ate) {
    return { erro: 'filtros.de maior que filtros.ate' };
  }

  const julgouMerito = filtros.julgou_merito ?? true;
  if (typeof julgouMerito !== 'boolean') return { erro: 'filtros.julgou_merito deve ser booleano' };

  const limite = corpo.limite ?? 20;
  if (!Number.isInteger(limite) || limite < 1 || limite > 50) {
    return { erro: 'limite deve ser inteiro de 1 a 50' };
  }

  return {
    consulta: {
      texto: texto.trim(),
      tribunais,
      de: filtros.de ?? null,
      ate: filtros.ate ?? null,
      julgouMerito,
      limite,
    },
  };
};
