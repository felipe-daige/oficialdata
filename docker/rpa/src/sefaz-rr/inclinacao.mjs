/** TrOCR local para o padrão inclinado medido; sem rede ou envio de imagem a terceiros. */
import { createRequire } from 'node:module';import { pathToFileURL } from 'node:url';
import { readFile } from 'node:fs/promises';import { join, isAbsolute } from 'node:path';import { createHash } from 'node:crypto';
const REVISAO = '56c1626ea0b4aab378f3228235be2e824d4256bd';
const ARQUIVOS = {
  'config.json': 'b36468b138f10b13bb220468753006805a2dcfe0457eaae795e107581fc1903a',
  'tokenizer.json': '68bcb5468c854362a615f3d2ff6a5e4091a85f4c8198993ed9a30afe0b143737',
  'tokenizer_config.json': 'ce50304582ca15b925982e96dfe56548ddbaba89b584e73176d6bb3a5a0b4713',
  'special_tokens_map.json': 'd5469a60db23249c7f8945013d78df30b44b6bf686c6bb4740f4223f77b1b535',
  'preprocessor_config.json': '70da3434c33eedb3b56caf4067851741dfeed02f67576dcc3c6407c2533bfaf0',
  'generation_config.json': 'cce308da91e0d656e07404c70d4b9c9f5839d426f679eff6fda6dcc0e727e3b6',
  'onnx/encoder_model_quantized.onnx': '860ea3477531f21904fdc6060872ecc4ea3e51714f3fa6a859f998f35941350b',
  'onnx/decoder_model_merged_quantized.onnx': 'f05fa0cb7db72c5c751c0d15a2dc53a61a43376b4af3567a85f0ed72280bcc2f',
};
export function consensoInclinacaoRr(leituras) {
  if (leituras.length !== 3) return null;
  const palavras = leituras.map(r => r.texto.trim().toLowerCase());
  return palavras.every(p => /^[a-z]{3,10}$/.test(p) && p === palavras[0]) ? palavras[0] : null;
}
export async function criarInclinacaoRr({ diretorio } = {}) {
  if (!isAbsolute(diretorio ?? '')) throw Error('INCLINACAO_RR_NAO_CONFIGURADA');
  const modelo = 'Xenova/trocr-small-printed';
  for (const [arquivo, sha] of Object.entries(ARQUIVOS)) {
    const b = await readFile(join(diretorio, 'modelos', modelo, arquivo));
    if (createHash('sha256').update(b).digest('hex') !== sha) throw Error('MODELO_INCLINACAO_RR_DIVERGENTE');
  }
  const require = createRequire(join(diretorio, 'package.json')), sharp = require('sharp');
  const { pipeline, env, RawImage } = await import(pathToFileURL(join(diretorio, 'node_modules/@huggingface/transformers/dist/transformers.node.mjs')).href);
  env.allowRemoteModels = false;env.localModelPath = join(diretorio, 'modelos') + '/';env.backends.onnx.wasm.numThreads = 1;
  const pipe = await pipeline('image-to-text', modelo, { dtype: 'q8', session_options: { intraOpNumThreads: 1, interOpNumThreads: 1 } });
  const ler = async imagem => {
    if (!Buffer.isBuffer(imagem) || imagem.length > 128 * 1024) throw Error('IMAGEM_INCLINACAO_RR_INVALIDA');
    const inicio = Date.now(), leituras = [];
    for (const inclinacao of [-1.4, -1, -0.6]) {
      const { data, info } = await sharp(imagem, { limitInputPixels: 100000 }).affine([1, inclinacao, 0, 1], { background: 'white' })
        .trim({ background: 'white', threshold: 30 }).removeAlpha().raw().toBuffer({ resolveWithObject: true });
      const r = await pipe(new RawImage(new Uint8ClampedArray(data), info.width, info.height, info.channels), { max_new_tokens: 16 });
      leituras.push({ inclinacao, texto: r[0]?.generated_text ?? '' });
    }
    return { texto: consensoInclinacaoRr(leituras), leituras, modelo, revisao: REVISAO,
      duracao_ms: Date.now() - inicio, memoria_rss_bytes: process.memoryUsage().rss, custo_externo_reais: 0 };
  };
  ler.fechar = () => pipe.dispose();return ler;
}
