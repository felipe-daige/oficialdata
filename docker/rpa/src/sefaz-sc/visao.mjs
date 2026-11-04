/** Inferência CPU local, sem rede. Modelo/runtime são provisionados fora do job e conferidos. */
import { createRequire } from 'node:module';
import { readFile } from 'node:fs/promises';
import { isAbsolute, join } from 'node:path';
import { createHash } from 'node:crypto';
export const MODELO_SC_SHA256 = '427cc366d34e27ff7a03e2899b5e3671425c262ea2291f88bb942bc1cc70b0f7';
const sha = b => createHash('sha256').update(b).digest('hex');
export function classeSc(instrucao) {
  const s = instrucao.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
  const classes = [[9, /semaforos?|traffic lights?/], [3, /motocicletas?|motos?\b|motorcycles?/],
    [1, /bicicletas?|bicycles?/], [5, /onibus|buses?\b/], [2, /carros?|automoveis|cars?\b/],
    [7, /caminhoes|caminhao|trucks?/], [10, /hidrantes?|fire hydrants?/]];
  const achadas = classes.filter(([, re]) => re.test(s));
  return achadas.length === 1 ? achadas[0][0] : null;
}
export function celulasSc({ deteccoes, largura, altura, n, classe, limiar = 0.45 }) {
  if (![9, 16].includes(n) || ![largura, altura].every(v => Number.isFinite(v) && v > 0) || classe === null) return [];
  const lado = Math.sqrt(n), indices = new Set();
  for (const d of deteccoes) {
    if (d.classe !== classe || d.score < limiar || !Array.isArray(d.caixa) || d.caixa.length !== 4 || !d.caixa.every(Number.isFinite)) continue;
    const [x1, y1, x2, y2] = d.caixa;
    for (let l = 0; l < lado; l++) for (let c = 0; c < lado; c++) {
      const dx = Math.min(x2, (c + 1) * largura / lado) - Math.max(x1, c * largura / lado);
      const dy = Math.min(y2, (l + 1) * altura / lado) - Math.max(y1, l * altura / lado);
      if (dx >= 2 && dy >= 2) indices.add(l * lado + c + 1);
    }
  }
  return [...indices].sort((a, b) => a - b);
}
export function decodificarSc(dados, ratio) {
  const candidatos = [];let i = 0;
  for (const stride of [8, 16, 32]) for (let y = 0; y < 416 / stride; y++) for (let x = 0; x < 416 / stride; x++, i++) {
    const o = i * 85;let classe = 0;
    for (let c = 1; c < 80; c++) if (dados[o + 5 + c] > dados[o + 5 + classe]) classe = c;
    const score = dados[o + 4] * dados[o + 5 + classe];if (score < 0.2) continue;
    const cx = (dados[o] + x) * stride / ratio, cy = (dados[o + 1] + y) * stride / ratio;
    const w = Math.exp(dados[o + 2]) * stride / ratio, h = Math.exp(dados[o + 3]) * stride / ratio;
    candidatos.push({ classe, score, caixa: [cx - w / 2, cy - h / 2, cx + w / 2, cy + h / 2] });
  }
  const escolhidos = [];
  for (const d of candidatos.sort((a, b) => b.score - a.score)) {
    const a = d.caixa;
    if (escolhidos.some(e => {
      if (e.classe !== d.classe) return false;
      const b = e.caixa, inter = Math.max(0, Math.min(a[2], b[2]) - Math.max(a[0], b[0])) * Math.max(0, Math.min(a[3], b[3]) - Math.max(a[1], b[1]));
      const uniao = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - inter;
      return uniao > 0 && inter / uniao > 0.45;
    })) continue;
    escolhidos.push(d);
  }
  return escolhidos;
}
export async function criarVisaoSc({ diretorio, executar } = {}) {
  if (executar) return classificador(executar);
  if (!isAbsolute(diretorio ?? '')) throw Error('VISAO_SC_NAO_CONFIGURADA');
  const modelo = await readFile(join(diretorio, 'yolox_tiny.onnx'));
  if (sha(modelo) !== MODELO_SC_SHA256) throw Error('MODELO_SC_DIVERGENTE');
  const require = createRequire(join(diretorio, 'package.json'));
  const ort = require('onnxruntime-node'), sharp = require('sharp');
  const sessao = await ort.InferenceSession.create(modelo, { executionProviders: ['cpu'], intraOpNumThreads: 1, interOpNumThreads: 1 });
  let ocupado = false;
  return classificador(async imagem => {
    if (ocupado) throw Error('VISAO_SC_OCUPADA');ocupado = true;
    try {
      const meta = await sharp(imagem, { limitInputPixels: 1024 * 1024 }).metadata(), { width: largura, height: altura } = meta;
      if (meta.format !== 'png' || !largura || !altura || largura > 1000 || altura > 1000) throw Error('IMAGEM_SC_INVALIDA');
      const ratio = Math.min(416 / largura, 416 / altura), w = Math.floor(largura * ratio), h = Math.floor(altura * ratio);
      const rgb = await sharp(imagem).removeAlpha().resize(w, h, { kernel: 'linear' }).raw().toBuffer();
      const entrada = new Float32Array(3 * 416 * 416).fill(114);
      for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) for (let c = 0; c < 3; c++) entrada[c * 416 * 416 + y * 416 + x] = rgb[(y * w + x) * 3 + 2 - c];
      const resultado = await sessao.run({ [sessao.inputNames[0]]: new ort.Tensor('float32', entrada, [1, 3, 416, 416]) });
      const saida = resultado[sessao.outputNames[0]];
      if (saida.data.length !== 3549 * 85) throw Error('MODELO_SC_SAIDA_DIVERGENTE');
      return { largura, altura, deteccoes: decodificarSc(saida.data, ratio) };
    } finally { ocupado = false; }
  });
}
function classificador(executar) {
  const f = async ({ imagem, instrucao, n }) => {
    if (typeof instrucao !== 'string' || instrucao.length > 2000 || typeof imagem !== 'string' || imagem.length > 900000 || ![9, 16].includes(n)) throw Error('DESAFIO_SC_INVALIDO');
    const classe = classeSc(instrucao), bytes = Buffer.from(imagem, 'base64');
    if (classe === null) return { estado: 'CATEGORIA_NAO_SUPORTADA', indices: [], modo: 'MODELO_LOCAL_AUTOMATICO' };
    const inicio = Date.now(), resultado = await executar(bytes);
    return { estado: 'CLASSIFICADO', modo: 'MODELO_LOCAL_AUTOMATICO', modelo: 'YOLOX-Tiny-0.1.1rc0', modelo_sha256: MODELO_SC_SHA256,
      imagem_sha256: sha(bytes), classe, indices: celulasSc({ ...resultado, classe, n }), duracao_ms: Date.now() - inicio, custo_externo_reais: 0 };
  };
  return f;
}
