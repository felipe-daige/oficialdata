// Gera o logo "Pingo" da Ficha do Imóvel em vetor (texto em curvas), a partir da Bricolage Grotesque (OFL).
// Saída: ficha-logo.svg (do imóvel em currentColor), ficha-logo-claro/escuro.svg, ficha-simbolo-*.svg, favicon.txt.
// Pré-requisitos (fora do repositório, numa pasta temporária):
//   npm install fontkit@2
//   curl -L -o Bricolage.ttf "https://github.com/google/fonts/raw/main/ofl/bricolagegrotesque/BricolageGrotesque%5Bopsz,wdth,wght%5D.ttf"
// Uso: NODE_PATH=<pasta>/node_modules node scripts/marca/gerar-logo-ficha.cjs Bricolage.ttf <saida>
// Depois: o miolo de ficha-logo.svg vai para resources/views/ficha/partials/logo.blade.php (o grupo do "ficha" em
// logo-ficha-grupo.blade.php, que a faixa final do início também usa) e os mestres para public/binary_files/logo/.
// Reproduz a geometria do canvas: marca-texto limão com padding 2/14/8 px sobre 58 px,
// raios 4/16/6/14 px, rotação -1,5°, pingo do ı trocado por telhado (0,3em x 0,2em,
// topo a 0,15em da linha de ascendente), "do imóvel" a 30/58 do tamanho, 12 px de vão.
const fk = require('fontkit');
const fs = require('fs');
const path = require('path');

const [, , fonteArq, saida] = process.argv;
const fonte = fk.openSync(fonteArq);
const UPM = fonte.unitsPerEm;
const ASC = 930 / UPM; // em
const DESC = 270 / UPM;
const LIMAO = '#E2EC6E';
const TINTA = '#092518';

const r = (n) => (Math.round(n * 10) / 10).toString();
function pathSvg(p) {
    // fontkit Path.toSVG com números arredondados
    return p.toSVG().replace(/-?\d+(\.\d+)?(e-?\d+)?/g, (m) => r(parseFloat(m)));
}

// Texto em curvas: devolve {d, avanco, glyphs:[{x, glyph}]}; tamanho em unidades do SVG, baseline y=0.
function texto(str, tam, eixos, espacoEm, x0 = 0) {
    const v = fonte.getVariation(eixos);
    const run = v.layout(str);
    const s = tam / UPM;
    let x = x0;
    let d = '';
    const glifos = [];
    run.glyphs.forEach((g, i) => {
        const pos = run.positions[i];
        const gx = x + pos.xOffset * s;
        const gy = -pos.yOffset * s;
        const p = g.path.scale(s, -s).translate(gx, gy);
        d += pathSvg(p);
        glifos.push({ x: gx, glyph: g, s });
        x += pos.xAdvance * s + espacoEm * tam;
    });
    return { d, avanco: x - x0, fim: x, glifos };
}

function telhado(cx, tam) {
    const w = 0.28 * tam, h = 0.2 * tam;
    const topo = -(ASC - 0.15) * tam; // ascendente - 0,15em
    const base = topo + h;
    return `M${r(cx - w / 2)} ${r(base)}L${r(cx)} ${r(topo)}L${r(cx + w / 2)} ${r(base)}Z`;
}

function centroDotless(glifo) {
    const b = glifo.glyph.bbox;
    return glifo.x + ((b.minX + b.maxX) / 2) * glifo.s;
}

function retArredondado(x, y, w, h, [tl, tr, br, bl]) {
    return `M${r(x + tl)} ${r(y)}H${r(x + w - tr)}A${r(tr)} ${r(tr)} 0 0 1 ${r(x + w)} ${r(y + tr)}`
        + `V${r(y + h - br)}A${r(br)} ${r(br)} 0 0 1 ${r(x + w - br)} ${r(y + h)}`
        + `H${r(x + bl)}A${r(bl)} ${r(bl)} 0 0 1 ${r(x)} ${r(y + h - bl)}`
        + `V${r(y + tl)}A${r(tl)} ${r(tl)} 0 0 1 ${r(x + tl)} ${r(y)}Z`;
}

// ---------- Lockup ----------
const F = 100; // "ficha" em 100 unidades (58 px no canvas)
const px = F / 58;
const pad = { t: 2 * px, lr: 14 * px, b: 8 * px };
const ficha = texto('fıcha', F, { wght: 800, opsz: 58, wdth: 100 }, -0.03, pad.lr);
const cxI = centroDotless(ficha.glifos[1]);
const roof = telhado(cxI, F);
// Caixa inline-block, line-height 1: baseline a (0,5 - (asc+desc)/2 + asc) em do topo do conteúdo.
const baselineNoConteudo = (1 - (ASC + DESC)) / 2 * F + ASC * F; // 83
const caixa = {
    x: 0,
    y: -(baselineNoConteudo + pad.t),
    w: pad.lr + ficha.avanco + pad.lr,
    h: pad.t + F + pad.b,
};
const raios = [4, 16, 6, 14].map((v) => v * px);
const cx = caixa.x + caixa.w / 2, cy = caixa.y + caixa.h / 2;
const rot = -1.5;

const T = 30 / 58 * F;
const vao = 12 * px;
const resto = texto('do imóvel', T, { wght: 700, opsz: 30, wdth: 100 }, -0.02, caixa.w + vao);

// Limites: cantos da caixa girada + "do imóvel"
const rad = rot * Math.PI / 180;
const cantos = [[caixa.x, caixa.y], [caixa.x + caixa.w, caixa.y], [caixa.x + caixa.w, caixa.y + caixa.h], [caixa.x, caixa.y + caixa.h]]
    .map(([x, y]) => [cx + (x - cx) * Math.cos(rad) - (y - cy) * Math.sin(rad), cy + (x - cx) * Math.sin(rad) + (y - cy) * Math.cos(rad)]);
const xs = cantos.map((c) => c[0]), ys = cantos.map((c) => c[1]);
const vResto = fonte.getVariation({ wght: 700, opsz: 30, wdth: 100 });
const topoResto = -Math.max(...[...'dóil'].map((c) => vResto.glyphForCodePoint(c.codePointAt(0)).bbox.maxY)) * T / UPM;
const minX = Math.min(...xs), maxX = Math.max(...xs, resto.fim);
const minY = Math.min(...ys, topoResto), maxY = Math.max(...ys);
const m = 1;
const vb = [minX - m, minY - m, maxX - minX + 2 * m, maxY - minY + 2 * m].map(r).join(' ');

// O telhado leva um contorno da cor do fundo (paint-order stroke): abre o vão onde a ponta do f encostaria.
const recorte = (fundo, tam) => `stroke="${fundo}" stroke-width="${r(0.06 * tam)}" stroke-linejoin="round" paint-order="stroke"`;
const grupoFicha = `<g transform="rotate(${rot} ${r(cx)} ${r(cy)})"><path fill="${LIMAO}" d="${retArredondado(caixa.x, caixa.y, caixa.w, caixa.h, raios)}"/><path fill="${TINTA}" d="${ficha.d}"/><path fill="${TINTA}" ${recorte(LIMAO, F)} d="${roof}"/></g>`;
const grupoResto = `<path fill="currentColor" d="${resto.d}"/>`;

const lockup = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb}">${grupoFicha}${grupoResto}</svg>`;

// ---------- Símbolo (quadrado com "fı" + telhado) ----------
function simbolo(fundo, letra, raio = 11) {
    const L = 48;
    const tam = 39;
    const t = texto('fı', tam, { wght: 800, opsz: 36, wdth: 100 }, -0.03, 0);
    const cxi = centroDotless(t.glifos[1]);
    const telh = telhado(cxi, tam);
    // limites do desenho: f (bbox) até o telhado
    const f0 = t.glifos[0];
    const bx0 = f0.x + f0.glyph.bbox.minX * f0.s;
    const bx1 = Math.max(cxi + 0.15 * tam, t.glifos[1].x + t.glifos[1].glyph.bbox.maxX * t.glifos[1].s);
    const by0 = -(ASC - 0.15) * tam;
    const by1 = 0;
    const dx = (L - (bx1 - bx0)) / 2 - bx0;
    const dy = (L - (by1 - by0)) / 2 - by0;
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><rect width="48" height="48" rx="${raio}" fill="${fundo}"/><g fill="${letra}" transform="translate(${r(dx)} ${r(dy)})"><path d="${t.d}"/><path ${recorte(fundo, tam)} d="${telh}"/></g></svg>`;
}

fs.mkdirSync(saida, { recursive: true });
fs.writeFileSync(path.join(saida, 'ficha-logo.svg'), lockup);
fs.writeFileSync(path.join(saida, 'ficha-simbolo-limao.svg'), simbolo(LIMAO, TINTA));
fs.writeFileSync(path.join(saida, 'ficha-simbolo-escuro.svg'), simbolo(TINTA, LIMAO));
// Mestres com cor fixa (fora da página não há currentColor) e o favicon em data URI.
fs.writeFileSync(path.join(saida, 'ficha-logo-claro.svg'), lockup.replace('fill="currentColor"', 'fill="#10422E"'));
fs.writeFileSync(path.join(saida, 'ficha-logo-escuro.svg'), lockup.replace('fill="currentColor"', 'fill="#FAFDFA"'));
fs.writeFileSync(path.join(saida, 'favicon.txt'), 'data:image/svg+xml,' + simbolo(TINTA, LIMAO).replace(/"/g, "'").replace(/#/g, '%23').replace(/</g, '%3C').replace(/>/g, '%3E'));
fs.writeFileSync(path.join(saida, 'lockup-partes.json'), JSON.stringify({ viewBox: vb, ficha: grupoFicha, resto: grupoResto }));
console.log('viewBox', vb, 'proporcao', r((maxX - minX + 2) / (maxY - minY + 2)), 'bytes', lockup.length);
