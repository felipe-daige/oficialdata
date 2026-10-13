/** O canvas de seleção usa também “Selecione”, não somente “Clique” (SIGEF, 2026-10-06). */
export function tipoDesafio(geo) {
  const retangulo = r => r && ['x', 'y', 'width', 'height'].every(k => Number.isFinite(r[k]))
    && r.width > 0 && r.height > 0;
  if (!geo?.instrucao || !retangulo(geo.grade) || !retangulo(geo.submit)
    || !Array.isArray(geo.tiles)) return null;
  // Não interpretar arrastar, desenhar ou girar como cliques independentes.
  if (/arrast|drag|slide|desliz|desenh|draw|gir[ae]|rotat/i.test(geo.instrucao)) return null;
  if (geo.tiles.length === 9 && geo.tiles.every(retangulo)) return 'GridTask';
  if (geo.tiles.length === 0 && /\b(clique|click|selecione|select|toque|tap|choose|encontre|find)\b/i.test(geo.instrucao)) {
    return 'CoordinatesTask';
  }
  return null;
}

/** captureBeyondViewport reposicionava o popup hCaptcha durante a própria captura. */
export async function capturarZona(zona, {lerQuadro, cmd}) {
  for (let tentativa = 0; tentativa < 2; tentativa++) {
    const antes = await lerQuadro();
    const x = antes.x + zona.x, y = antes.y + zona.y;
    if (x < 0 || y < 0 || x + zona.width > antes.largura || y + zona.height > antes.altura) {
      throw Error('DESAFIO_FORA_DA_TELA');
    }
    const r = await cmd('Page.captureScreenshot', {format:'png',
      clip:{x:x + antes.sx,y:y + antes.sy,width:zona.width,height:zona.height,scale:1},
      captureBeyondViewport:false});
    const depois = await lerQuadro();
    if (['x','y','sx','sy','largura','altura'].every(k => antes[k] === depois[k])) return r.data;
  }
  throw Error('DESAFIO_MOVEU');
}

/** Cada clique relê a posição: a imagem foi classificada muitos segundos antes. */
export async function clicarNoQuadro(ponto, {lerQuadro, clicar}) {
  const quadro = await lerQuadro();
  const x = quadro.x + ponto.x, y = quadro.y + ponto.y;
  if (!Number.isFinite(x) || !Number.isFinite(y) || x < 0 || y < 0
    || x >= quadro.largura || y >= quadro.altura) throw Error('DESAFIO_FORA_DA_TELA');
  await clicar(x, y);
}

/** Alguns desafios conservam .image-wrapper invisível de uma etapa anterior. */
export async function capturarReferencia(referencia, capturar) {
  if (!referencia || !Number.isFinite(referencia.width) || !Number.isFinite(referencia.height)
    || referencia.width <= 0 || referencia.height <= 0) return null;
  return capturar(referencia);
}
