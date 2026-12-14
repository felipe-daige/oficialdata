import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

// Página pública sem JS próprio não pode cair no fallback `/js/{pagina}.js` do SPA: o arquivo não
// existe e toda visita leva um 404 de script (foi o caso de /advocacia e irmãs, 10/12/2026).
const fonte = readFileSync(new URL('../../resources/js/spa.js', import.meta.url), 'utf8');

function bloco(marcador) {
    const inicio = fonte.indexOf(marcador);
    assert.notEqual(inicio, -1, `marcador ausente no spa.js: ${marcador}`);
    let i = fonte.indexOf('{', inicio + marcador.length - 1);
    let nivel = 0;
    for (; i < fonte.length; i++) {
        if (fonte[i] === '{') nivel++;
        if (fonte[i] === '}' && --nivel === 0) break;
    }
    return fonte.slice(inicio, i + 1);
}

const contexto = {};
vm.createContext(contexto);
vm.runInContext(`${bloco('const _spaScriptOverrides = {')};
${bloco('function slugToCamel(slug) {')}
${bloco('function obterInfoPagina(caminho) {')}
this.obterInfoPagina = obterInfoPagina;`, contexto);

const slugs = [...readFileSync(new URL('../../app/Support/Landing/PaginasPublico.php', import.meta.url), 'utf8')
    .match(/const SLUGS = \[([^\]]+)\]/)[1]
    .matchAll(/'([^']+)'/g)].map(m => m[1]);
assert.deepEqual(slugs, ['advocacia', 'imobiliarias', 'credito-e-cobranca', 'empresas']);

// /termos, /privacidade e /apis (incluindo /apis/{chave}) também não têm JS próprio (10/12/2026).
for (const caminho of [...slugs.map(s => `/${s}`), '/sobre', '/termos', '/privacidade', '/apis', '/apis/cnd_federal']) {
    assert.equal(contexto.obterInfoPagina(caminho).scriptPath, null, `${caminho} pede script que não existe`);
}

// O fallback segue valendo para quem tem arquivo próprio.
assert.equal(contexto.obterInfoPagina('/precos').scriptPath, '/js/precos.js');
assert.equal(contexto.obterInfoPagina('/cadastro').scriptPath, '/js/criar-conta.js');

console.log('ok: páginas públicas sem JS próprio não pedem /js/{pagina}.js');
