import { accessSync, constants, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

export const raiz = resolve(fileURLToPath(new URL('../../../', import.meta.url)));
const pastaPublica = join(raiz, 'public');
export const pastaFixtures = process.env.FRONTEND_FIXTURES || tmpdir();

// O app-test compartilhado monta storage/logs-test do host. Não deixe as
// renderizações de exemplo escreverem ali, inclusive em caso de erro.
export const phpTeste = ['-e', 'LOG_CHANNEL=stderr', process.env.FRONTEND_APP_TEST || 'oficialdata-app-test-1', 'php'];

// Também resolve links nos diretórios que já existem quando a saída ainda é nova.
function caminhoReal(caminho) {
    const alvo = resolve(caminho);
    let pai = alvo;
    while (!existsSync(pai)) pai = dirname(pai);
    return join(realpathSync(pai), relative(pai, alvo));
}

// Algumas rotas usam fulfill({ path }) para conservar o MIME detectado pelo Playwright.
export function caminhoPublico(path) {
    const arquivo = caminhoReal(join(pastaPublica, path));
    if (arquivo !== pastaPublica && !arquivo.startsWith(pastaPublica + sep)) {
        throw new Error('Arquivo fora do public deste checkout.');
    }
    return arquivo;
}

export function publico(path, opcoes) {
    return readFileSync(caminhoPublico(path), opcoes);
}

function saidaSegura(pasta) {
    const caminho = caminhoReal(pasta);
    // A worktree tem um link assets-privados para a produção.
    if (/(^|\/)(assets-privados|oficialdata\/storage)(\/|$)/.test(caminho)) {
        throw new Error('Pasta de evidências protegida: ' + caminho);
    }
    return caminho;
}

// /tmp aqui é memória (tmpfs), então o print vai para o disco. O sandbox do Codex só escreve em /tmp.
function temporaria() {
    if (process.env.TMPDIR) return process.env.TMPDIR;
    try { accessSync('/var/tmp', constants.W_OK); return '/var/tmp'; } catch { return tmpdir(); }
}

// EVIDENCIAS_DIR agrupa uma rodada. As variáveis antigas indicam a pasta final.
export function evidencias(nome, personalizada) {
    if (!nome || nome.split(sep).includes('..')) throw new Error('Nome de evidência inválido.');
    const base = process.env.EVIDENCIAS_DIR;
    const pasta = base ? join(base, nome) : personalizada ||
        join(mkdtempSync(join(saidaSegura(temporaria()), 'oficialdata-')), nome);
    const destino = saidaSegura(pasta);
    mkdirSync(destino, { recursive: true, mode: 0o700 });
    return destino;
}

// O start do Admin e cada jornada rodam em processos separados.
export function evidenciasAdmin(personalizada) {
    const registro = join(raiz, '.trabalho', 'admin-e2e-dir');
    const anterior = !process.env.EVIDENCIAS_DIR && !personalizada && readFileSync(registro, 'utf8').trim();
    return evidencias('admin-redesign-validacao/20261018', personalizada || anterior);
}
