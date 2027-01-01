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

// A consulta termina na tela por pessoa. Estas são as duas leituras dela, da mesma amostra do lote.
export function porPessoa(pathname, lote, detalhe = lote.pessoa) {
    const [, id, resto] = pathname.match(/\/consultas\/lote\/(\d+)\/(resultado|pessoa\/.+)$/) || [];
    if (Number(id) !== lote.final.consulta_lote_id) return;
    return resto === "resultado" ? lote.porPessoa : detalhe;
}
