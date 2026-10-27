// Pré-compressão dos assets do Vite (`public/build/`).
//
// O nginx serve `arquivo.gz` quando ele existe (`gzip_static on` no location /build/), em vez
// de comprimir o mesmo app.css de 354 KB a cada request. A compressão sai do caminho quente —
// que importa com o teto de CPU da VPS — e sobe de nível: aqui é zlib 9, contra o `gzip_comp_level 6`
// do servidor.
//
// Só `public/build/`: o nome do arquivo carrega o hash do conteúdo, então um `.gz` defasado é
// impossível. `public/js` e `public/css` são editados direto na produção por bind-mount, e lá um
// `.gz` velho serviria código antigo sem avisar ninguém.
//
// Roda no fim do `npm run build`. Medições: docs/plataforma/carregamento.md

import { gzipSync } from 'node:zlib';
import { readdirSync, readFileSync, statSync, writeFileSync, rmSync } from 'node:fs';
import { join, extname } from 'node:path';

const RAIZ = 'public/build';
const EXTENSOES = new Set(['.js', '.css', '.json', '.svg', '.map']);
const MINIMO_BYTES = 1024;

function arquivos(dir) {
    const achados = [];
    for (const nome of readdirSync(dir)) {
        const caminho = join(dir, nome);
        if (statSync(caminho).isDirectory()) {
            achados.push(...arquivos(caminho));
        } else {
            achados.push(caminho);
        }
    }
    return achados;
}

let comprimidos = 0;
let bytesAntes = 0;
let bytesDepois = 0;

for (const caminho of arquivos(RAIZ)) {
    if (caminho.endsWith('.gz')) {
        // Sobra de um build anterior cujo arquivo-fonte já não existe (nome com hash novo).
        if (!arquivos(RAIZ).includes(caminho.slice(0, -3))) rmSync(caminho);
        continue;
    }
    if (!EXTENSOES.has(extname(caminho))) continue;

    const conteudo = readFileSync(caminho);
    if (conteudo.length < MINIMO_BYTES) continue;

    const comprimido = gzipSync(conteudo, { level: 9 });
    // `.gz` maior que o original (já comprimido na origem) só gastaria disco e banda.
    if (comprimido.length >= conteudo.length) continue;

    writeFileSync(`${caminho}.gz`, comprimido);
    comprimidos += 1;
    bytesAntes += conteudo.length;
    bytesDepois += comprimido.length;
}

const kb = (n) => `${(n / 1024).toFixed(1)} KB`;
console.log(
    `[build] ${comprimidos} arquivo(s) pré-comprimidos: ${kb(bytesAntes)} → ${kb(bytesDepois)}`
    + (bytesAntes ? ` (${Math.round((1 - bytesDepois / bytesAntes) * 100)}% menor)` : '')
);
