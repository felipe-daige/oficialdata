/** OCR offline da imagem renderizada, sem ler respostas internas do controle GeneXus. */
import { createRequire } from 'node:module';
import { readFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { createHash } from 'node:crypto';
export const TREINO_RR_SHA256 = '7d4322bd2a7749724879683fc3912cb542f19906c83bcc1a52132556427170b2';
export function limparRuidoRr(pixels, largura, altura, limiar) {
  const vistos = new Uint8Array(pixels.length), saida = Buffer.alloc(pixels.length, 255);
  for (let i = 0; i < pixels.length; i++) {
    if (vistos[i] || pixels[i] >= limiar) continue;
    const fila = [i];vistos[i] = 1;let x1 = largura, y1 = altura, x2 = 0, y2 = 0;
    for (let j = 0; j < fila.length; j++) {
      const p = fila[j], x = p % largura, y = Math.floor(p / largura);x1 = Math.min(x1, x);x2 = Math.max(x2, x);y1 = Math.min(y1, y);y2 = Math.max(y2, y);
      for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) {
        const xx = x + dx, yy = y + dy, n = yy * largura + xx;
        if (xx < 0 || xx >= largura || yy < 0 || yy >= altura || vistos[n] || pixels[n] >= limiar) continue;
        vistos[n] = 1;fila.push(n);
      }
    }
    const w = x2 - x1 + 1, h = y2 - y1 + 1;
    // Na imagem ruidosa medida, os pontos isolados eram menores que os traços dos caracteres.
    // Não lê estado do widget nem pressupõe qual palavra será reconhecida.
    if (fila.length >= 20 && h >= 8 && h <= 25 && w >= 5 && w <= 30) for (const n of fila) saida[n] = 0;
  }return saida;
}
export function consensoRr(leituras) {
  const grupos = new Map();
  for (const r of leituras) {
    // A captura "same" virou SSn=/SSn&: retirar sinais criava falso consenso.
    // Exige palavra integral, sem reparar caracteres nem consultar dicionário.
    const texto = r.texto.trim().toLowerCase();
    if (!/^[a-z]{3,10}$/.test(texto)) continue;
    const g = grupos.get(texto) ?? [];g.push(r);grupos.set(texto, g);
  }
  const candidatos = [...grupos].filter(([, rs]) => rs.length >= 2 && Math.max(...rs.map(r => r.confianca)) >= 40);
  return candidatos.length === 1 ? candidatos[0][0] : null;
}
export async function criarOcrRr({ diretorio, inclinacao } = {}) {
  if (!isAbsolute(diretorio ?? '')) throw Error('OCR_RR_NAO_CONFIGURADO');
  const treino = await readFile(join(diretorio, 'tessdata/eng.traineddata'));
  if (createHash('sha256').update(treino).digest('hex') !== TREINO_RR_SHA256) throw Error('TREINO_RR_DIVERGENTE');
  const require = createRequire(join(diretorio, 'package.json'));
  const sharp = require('sharp'), { createWorker } = require('tesseract.js');
  return async imagem => {
    if (!Buffer.isBuffer(imagem) || imagem.length > 128 * 1024) throw Error('IMAGEM_OCR_RR_INVALIDA');
    const m = await sharp(imagem, { limitInputPixels: 100000 }).metadata();
    if (m.format !== 'png' || m.width !== 140 || m.height !== 39) throw Error('DIMENSAO_OCR_RR_DIVERGENTE');
    const inicio = Date.now(), leituras = [];
    const w = await createWorker('eng', 1, { langPath: join(diretorio, 'tessdata'), gzip: false, cacheMethod: 'none',
      logger: () => {}, errorHandler: () => {} });
    try {
      await w.setParameters({ tessedit_pageseg_mode: '7' });
      // A captura "wood" mostrou d lido como s no cinza e baixa confiança120/140;
      // limiar100 preservou o traço e deu consenso sem reduzir o piso de confiança.
      for (const limiar of [null, 100, 120, 140]) {
        // Mantém todos os traços; o recorte fixo não melhorou a captura "sheep".
        let im = sharp(imagem).grayscale();
        if (limiar) im = im.threshold(limiar);
        const b = await im.resize(560, 156).extend({ top: 20, bottom: 20, left: 20, right: 20, background: 'white' }).png().toBuffer();
        const { data } = await w.recognize(b);leituras.push({ limiar, texto: data.text, confianca: data.confidence });
      }
      // "sheep" produziu falso consenso "sheeo". Dois reamostramentos sem
      // interpolação preservaram p; leituras concorrentes invalidam o consenso.
      for (const escala of [2, 4]) {
        const b = await sharp(imagem).grayscale().threshold(160).resize(140 * escala, 39 * escala, { kernel: 'nearest' })
          .extend({ top: 30, bottom: 30, left: 30, right: 30, background: 'white' }).png().toBuffer();
        const { data } = await w.recognize(b);leituras.push({ limiar: 160, escala, tratamento: 'SEM_INTERPOLACAO', texto: data.text, confianca: data.confidence });
      }
      if (!consensoRr(leituras)) {
        const cinza = await sharp(imagem).grayscale().raw().toBuffer();
        for (const limiar of [90, 100]) {
          const limpo = limparRuidoRr(cinza, 140, 39, limiar);
          const b = await sharp(limpo, { raw: { width: 140, height: 39, channels: 1 } }).resize(700, 195, { kernel: 'nearest' })
            .extend({ top: 20, bottom: 20, left: 20, right: 20, background: 'white' }).png().toBuffer();
          const { data } = await w.recognize(b);leituras.push({ limiar, tratamento: 'COMPONENTES_CONEXOS', texto: data.text, confianca: data.confidence });
        }
      }
    } finally { await w.terminate(); }
    let texto = consensoRr(leituras), complementar;
    // Só após ausência de consenso: reconhecedor local de letras inclinadas, nunca serviço pago.
    if (!texto && inclinacao) { complementar = await inclinacao(imagem);texto = complementar.texto; }
    return { estado: texto ? 'LEITURA_AUTOMATICA' : 'OCR_SEM_CONSENSO', texto, leituras,
      ...(complementar ? { complementar } : {}),
      imagem_sha256: createHash('sha256').update(imagem).digest('hex'), motor: 'TESSERACT_LOCAL_6_0_1',
      treino_sha256: TREINO_RR_SHA256, duracao_ms: Date.now() - inicio, custo_externo_reais: 0 };
  };
}
