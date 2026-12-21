import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import { reconhecer, reconhecerLista } from "../../public/js/estudio-alvo.js";

const casos = JSON.parse(readFileSync(new URL("../fixtures/reconhecer-alvo.json", import.meta.url), "utf8"));

for (const [texto, esperado] of casos.avulsos) {
    test("alvo " + JSON.stringify(texto), () => assert.deepEqual(reconhecer(texto), esperado));
}

for (const [texto, esperado] of casos.listas) {
    test("lista " + JSON.stringify(texto), () => assert.deepEqual(reconhecerLista(texto), esperado));
}

for (const [texto, esperado] of casos.lotes) {
    test("lote " + JSON.stringify(texto), () => assert.deepEqual(reconhecerLista(texto, { lote: true }), esperado));
}
