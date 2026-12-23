/** Observações da sessão de AL. A forma descrita aqui nunca autoriza uma tarefa paga. */
export const pedeArrasteAl = texto => /\b(?:arraste|arrastar|arrasta|drag)\b/iu.test(texto);

// Em grade, null mantém a seleção padrão sem restrições adicionais.
export function regraGradeAl(texto) {
  if (/^selecione o item relacionado com desporto e jogos[.!?]?$/iu.test(texto)) return 'ITEM_UNICO';
  if (/^(?:toque nos itens|encontre todos os objetos|selecione os ve[íi]culos) com o mesmo n[úu]mero de rodas que o exemplo[.!?]?$/iu.test(texto)) {
    return 'EXIGE_EXEMPLO';
  }
  return null;
}

export function observarEnunciadoAl(forma, instrucao) {
  const t = typeof instrucao === 'string' ? instrucao.normalize('NFKC').replace(/\s+/gu, ' ').trim() : '';
  const superficie = ['canvas', 'grade'].includes(forma) ? forma : null;
  // Só o texto curto do widget. Não armazenar identificadores, URLs ou mensagens de erro.
  if (!t || t.length > 300 || !/^\p{L}[\p{L}\p{M}0-9 ,.!?()“”"'’…-]*$/u.test(t)
    || t.replace(/\D/g, '').length >= 5 || /[a-z0-9]{12}\d{2}/iu.test(t.replace(/[ .-]/g, ''))
    || /\b(?:cpf|cnpj|cookie|token|bearer|senha|https?|www)\b|[\p{L}0-9]{32}/iu.test(t)) {
    return { forma: superficie, texto: null };
  }
  return { forma: superficie, texto: t };
}

// Canvas é a superfície. Pode haver arraste, seleção de área ou outra interação.
export function formaEnunciadoAl({ forma, texto }) {
  if (pedeArrasteAl(texto)) return 'arrastar';
  if (forma === 'grade') return 'grade';
  if (forma !== 'canvas') return 'indeterminada';
  if (/\b(?:clique|toque|selecione|marque)\b.*(?:\barea|área|região|regiões)\b/iu.test(texto)) return 'área';
  return 'canvas indeterminado';
}

export function tabularRecusasAl(sessoes) {
  const grupos = new Map();
  let recusadas = 0, semRegistro = 0, semTexto = 0;
  for (const s of sessoes) {
    if (s.estado !== 'ENUNCIADO_NAO_TRATAVEL') continue;
    recusadas++;
    const itens = s.enunciados_recusados;
    if (!Array.isArray(itens) || itens.length === 0) {
      semRegistro++;
      continue;
    }
    const vistos = new Set();
    for (const [i, item] of itens.entries()) {
      const leitura = observarEnunciadoAl(item?.forma, item?.texto);
      const { texto } = leitura;
      const forma = formaEnunciadoAl(leitura);
      if (!texto) semTexto++;
      const chave = JSON.stringify([forma, texto]);
      const linha = grupos.get(chave) ?? { texto, forma, leituras: 0, sessoes: 0, finais: 0 };
      linha.leituras++;
      if (!vistos.has(chave)) linha.sessoes++;
      if (i === itens.length - 1) linha.finais++;
      grupos.set(chave, linha);
      vistos.add(chave);
    }
  }
  const linhas = [...grupos.values()].sort((a, b) => b.sessoes - a.sessoes || b.leituras - a.leituras
    || String(a.texto).localeCompare(String(b.texto), 'pt-BR') || a.forma.localeCompare(b.forma, 'pt-BR'));
  return { sessoes_recusadas: recusadas, sessoes_sem_registro: semRegistro, leituras_sem_texto: semTexto, linhas };
}
