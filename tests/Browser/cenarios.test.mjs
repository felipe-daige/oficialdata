import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import test from "node:test";

const modulo = new URL("./cenarios.mjs", import.meta.url);

// O filtro valida todas as listas na saída do processo, como no script de navegador.
function executar(largura = "", tema = "", codigo = `
    console.log(JSON.stringify([
        larguras([390, 1366]),
        larguras([[1440, 900], [390, 844]]),
        temas(["light", "dark"]),
        temas(larguras([[1366, "claro"], [390, "escuro"]])),
    ]));
`) {
    return spawnSync(process.execPath, ["--input-type=module", "-e", `import { larguras, temas } from "${modulo}";
${codigo}`], {
        encoding: "utf8",
        env: { ...process.env, ESTUDIO_LARGURA: largura, ESTUDIO_TEMA: tema },
    });
}

test("sem filtros mantém ordem, pares e grafia dos temas", () => {
    const resultado = executar();
    assert.equal(resultado.status, 0, resultado.stderr);
    assert.deepEqual(JSON.parse(resultado.stdout), [
        [390, 1366], [[1440, 900], [390, 844]], ["light", "dark"], [[1366, "claro"], [390, "escuro"]],
    ]);
});

test("filtra um valor, listas e sinônimos sem reordenar", () => {
    const unico = executar("390", "escuro");
    assert.equal(unico.status, 0, unico.stderr);
    assert.deepEqual(JSON.parse(unico.stdout), [[390], [[390, 844]], ["dark"], [[390, "escuro"]]]);

    const lista = executar("1440, 1366", "dark, claro");
    assert.equal(lista.status, 0, lista.stderr);
    assert.deepEqual(JSON.parse(lista.stdout), [[1366], [[1440, 900]], ["light", "dark"], [[1366, "claro"]]]);
});

test("uma lista pode ficar vazia se outra atende ao filtro", () => {
    const resultado = executar("1440");
    assert.equal(resultado.status, 0, resultado.stderr);
    assert.deepEqual(JSON.parse(resultado.stdout)[0], []);
});

test("falha com os valores disponíveis quando o arquivo não tem o cenário", () => {
    const largura = executar("999");
    assert.equal(largura.status, 1);
    assert.match(largura.stderr, /ESTUDIO_LARGURA=999.*390.*1366.*1440/);
    const par = executar("390", "light", 'temas(larguras([[1366, "claro"], [390, "escuro"]]));');
    assert.equal(par.status, 1);
    assert.match(par.stderr, /ESTUDIO_TEMA=light.*escuro/);
});

test("cenário fixo roda e avisa que ignorou o filtro", () => {
    const fixo = executar("390", "", 'console.log("rodou");');
    assert.equal(fixo.status, 0);
    assert.equal(fixo.stdout.trim(), "rodou");
    assert.match(fixo.stderr, /ESTUDIO_LARGURA ignorado/);
});
