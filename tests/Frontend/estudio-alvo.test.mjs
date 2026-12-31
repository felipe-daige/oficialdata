import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import { mascarar, reconhecer, reconhecerLista } from "../../public/js/estudio-alvo.js";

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

// O tipo escolhido na grade aplica a máscara a cada tecla. O que não cabe nela fica como foi digitado.
for (const [tipo, texto, esperado] of [
    ["cpf", "529", "529"], ["cpf", "5299", "529.9"], ["cpf", "52998224725", "529.982.247-25"], ["cpf", "529982247251", "529982247251"],
    ["cpf", "Marina Teles", "Marina Teles"], ["cpf", "", ""],
    ["cnpj", "112", "11.2"], ["cnpj", "11222333000181", "11.222.333/0001-81"], ["cnpj", "12abc34501de35", "12.ABC.345/01DE-35"], ["cnpj", "Atlas Comércio", "Atlas Comércio"],
    ["cnpj", "Marina", "Marina"],
    ["telefone", "1", "1"], ["telefone", "119", "(11) 9"], ["telefone", "1123456789", "(11) 2345-6789"], ["telefone", "11912345678", "(11) 91234-5678"],
    ["telefone", "+5511912345678", "+5511912345678"],
    ["placa", "abc", "ABC"], ["placa", "abc12", "ABC-12"], ["placa", "abc1234", "ABC-1234"], ["placa", "abc1d23", "ABC1D23"], ["placa", "ABC-1D", "ABC1D"],
    ["placa", "Marina", "Marina"], ["email", "a@b.com", "a@b.com"], ["nome", "Marina", "Marina"], ["imovel", "12345", "12345"], [undefined, "529982", "529982"],
]) {
    test("máscara " + tipo + " " + JSON.stringify(texto), () => assert.equal(mascarar(tipo, texto), esperado));
}
