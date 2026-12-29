import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, renameSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { raiz } from './caminhos.mjs';

const git = (...args) => execFileSync('git', ['-C', raiz, ...args], { encoding: 'utf8', maxBuffer: 256 * 1024 * 1024 });
const fontes = ['app', 'bootstrap', 'config', 'database', 'resources', 'routes', ':(glob)tests/**/*.php', 'scripts/agente/container', 'composer.lock', 'phpunit.xml', 'docker-compose.yml'];

// Muda com o commit, com qualquer edição ainda não commitada (inclusive arquivo novo) e com o .env.
function chave(args) {
    const h = createHash('sha256').update(JSON.stringify(args));
    h.update(git('ls-files', '-s', '--', ...fontes)).update(git('diff', '--binary', '--', ...fontes));
    for (const arquivo of git('ls-files', '-z', '--others', '--exclude-standard', '--', ...fontes).split('\0').filter(Boolean)) {
        h.update(arquivo).update(readFileSync(join(raiz, arquivo)));
    }
    h.update(String(statSync('/var/www/html/oficialdata/.env', { throwIfNoEntry: false })?.mtimeMs));
    return h.digest('hex').slice(0, 24);
}

// Dado de exemplo que o PHP gera e vários testes de tela leem igual. Gerar custa um contêiner, um Pest e
// um banco por teste. Vale 20 minutos, porque os exemplos trazem datas relativas ao momento em que nasceram.
// SEM_CACHE_PHP=1 gera de novo.
export function saidaPhp(args, extrair) {
    const pasta = join(raiz, '.trabalho', 'saida-php');
    const arquivo = join(pasta, chave(args));
    const idade = Date.now() - (statSync(arquivo, { throwIfNoEntry: false })?.mtimeMs ?? 0);
    if (!process.env.SEM_CACHE_PHP && idade < 20 * 60 * 1000) return readFileSync(arquivo, 'utf8');
    // Se a extração falhar, estoura aqui e nada é guardado.
    const saida = extrair(execFileSync(join(raiz, 'scripts/agente/container'), args,
        { cwd: raiz, encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 }));
    mkdirSync(pasta, { recursive: true });
    writeFileSync(`${arquivo}.${process.pid}`, saida);
    renameSync(`${arquivo}.${process.pid}`, arquivo);
    return saida;
}
