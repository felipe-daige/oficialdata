import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";

// O Pest cria a massa fictícia e usa os controllers da própria worktree. Para
// compartilhar a mesma rodada entre suítes, ESTUDIO_AMOSTRAS aceita o JSON exportado.
export function amostras() {
    if (process.env.ESTUDIO_AMOSTRAS) return JSON.parse(readFileSync(process.env.ESTUDIO_AMOSTRAS, "utf8"));
    const log = execFileSync("scripts/agente/container", [
        "env", "ESTUDIO_EXEMPLOS=1", "./vendor/bin/pest", "tests/Feature/Investigacao/EstudioLoteTest.php",
        "--filter=exemplos", "--compact",
    ], { encoding: "utf8", maxBuffer: 8 * 1024 * 1024 });
    return JSON.parse(log.match(/^ESTUDIO_JSON (.*)$/m)[1]);
}
