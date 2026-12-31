import { readFileSync } from "node:fs";
import { saidaPhp } from "../Frontend/support/saida-php.mjs";

// O Pest cria a massa fictícia e usa os controllers da própria worktree. Para
// compartilhar a mesma rodada entre suítes, ESTUDIO_AMOSTRAS aceita o JSON exportado.
export function amostras() {
    if (process.env.ESTUDIO_AMOSTRAS) return JSON.parse(readFileSync(process.env.ESTUDIO_AMOSTRAS, "utf8"));
    return JSON.parse(saidaPhp([
        "env", "ESTUDIO_EXEMPLOS=1", "./vendor/bin/pest", "tests/Feature/Investigacao/EstudioLoteTest.php",
        "--filter=exemplos", "--compact",
    ], log => log.match(/^ESTUDIO_JSON (.*)$/m)[1]));
}
