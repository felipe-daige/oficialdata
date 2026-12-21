/** Uma mensagem da origem pode repetir nomes e credenciais mesmo depois de ocultar os números. */
const campos = /^(?:mensage(?:m|ns)|messages?|msg|erros?|errors?|motivo|descri[cç][aã]o|detalhes?|details?|title|t[ií]tulo)$/iu;

// Apenas vocabulário fixo. Nenhum trecho livre do corpo ou nome de campo vai ao journal.
const motivos = [
  /\b(?:servi[cç]o|sistema|servidor|portal|site)(?: temporariamente)? (?:indispon[ií]vel|em manuten[cç][aã]o|fora do ar)\b/iu,
  /\b(?:erro|falha) (?:ao validar|ao verificar|na valida[cç][aã]o|na verifica[cç][aã]o)(?: (?:o |do )?(?:captcha|turnstile))?\b/iu,
  /\b(?:erro|falha) (?:ao gerar|ao emitir|na emiss[aã]o|no processamento)(?: (?:a |da |do )?(?:certid[aã]o|pedido))?\b/iu,
  /\bn[aã]o foi poss[ií]vel (?:emitir|gerar|validar|verificar|processar)(?: (?:a |o )?(?:certid[aã]o|pedido|requisi[cç][aã]o|solicita[cç][aã]o))?\b/iu,
  /\b(?:inv[aá]lid[oa] ou expirad[oa]|expirad[oa] ou inv[aá]lid[oa])\b/iu,
  /\b(?:acesso|pedido|requisi[cç][aã]o|solicita[cç][aã]o) (?:n[aã]o )?(?:autorizad[oa]|negad[oa]|permitid[oa]|recusad[oa]|bloquead[oa]|inv[aá]lid[oa])\b/iu,
  /\b(?:sess[aã]o|valida[cç][aã]o|verifica[cç][aã]o|captcha|turnstile) (?:inv[aá]lid[oa]|expirad[oa]|n[aã]o conclu[ií]d[oa]|falhou)\b/iu,
  /\b(?:par[aâ]metro|documento|certid[aã]o|contribuinte) (?:n[aã]o (?:encontrad[oa]|cadastrad[oa]|informad[oa])|inv[aá]lid[oa]|obrigat[oó]ri[oa])\b/iu,
  /\b(?:erro interno(?: do servidor)?|limite de (?:requisi[cç][oõ]es|tentativas) excedido|tempo limite excedido|tente novamente mais tarde)\b/iu,
  /\b(?:bad gateway|gateway time[ -]?out|service unavailable|internal server error|access denied|forbidden|unauthorized)\b/iu,
  /\b(?:bad request|too many requests|request blocked|one or more validation errors occurred)\b/iu,
];

function trecho(valor, nivel = 0) {
  if (nivel > 5) return null;
  if (typeof valor === 'string') {
    const texto = valor.replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/giu, ' ')
      .replace(/<[^<>]*>/gu, ' ').replace(/\s+/gu, ' ').trim();
    for (const motivo of motivos) {
      const encontrado = texto.match(motivo);
      if (encontrado) return encontrado[0].slice(0, 100);
    }
  } else if (valor && typeof valor === 'object') {
    for (const [campo, item] of Object.entries(valor)) {
      if (!Array.isArray(valor) && !campos.test(campo)) continue;
      const seguro = trecho(item, nivel + 1);
      if (seguro) return seguro;
    }
  }
  return null;
}

export function trechoRecusaDf({ body, base64Encoded }) {
  if (typeof body !== 'string' || body.length > 65536) return null;
  const texto = (base64Encoded ? Buffer.from(body, 'base64').toString('utf8') : body).trim();
  if (!texto || texto.startsWith('%PDF') || texto.includes('\0')) return null;
  if (!['{', '[', '"'].includes(texto[0])) return trecho(texto);
  try { return trecho(JSON.parse(texto)); } catch { return null; }
}
