import "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import vm from "node:vm";
import { assetsConsultas } from "./estudio-componentes.mjs";

// Um mapa só de fonte do catálogo para tela de família: a Prévia e o pedido do catálogo leem dele.
const contexto = vm.createContext({});
const window = vm.runInContext("globalThis", contexto);
window.window = window;
const familias = assetsConsultas().match(/data-familias="([^"]*)"/)[1].replace(/&#(\d+);/g, (_, n) => String.fromCharCode(n));
const document = { getElementById: () => ({ dataset: { familias } }) };
window.document = document;
for (const arquivo of ["estudio-identidade", "estudio-familias"]) {
    vm.runInContext(readFileSync("public/js/" + arquivo + ".js", "utf8"), contexto);
}
const f = window.estudioFamilias({});

const casos = [
    ["cndt", "PF", "certidoes"],
    ["certidao_tjsp_civel", "PF", "certidoes"],
    ["protestos", "PJ", "dividas"],
    ["pgfn_devedores", "PF", "dividas"],
    ["pge_sp_divida_ativa", "PF", "dividas"],
    ["pesquisa_previa_bens", "PF", "bens"],
    ["historico_veicular", "PF", "bens"],
    ["participacao_societaria", "PF", "vinculos"],
    ["credito_score_pf", "PF", "credito"],
    ["credito_score_pj", "PJ", "credito"],
    ["cadastro_quod", "PF", "localizar"],
    ["sigef_parcelas", "PF", "rural"],
    ["registradores_matricula", "PF", "matricula"],
    ["registradores_matricula_direta", "PF", "matricula"],
    ["tjsp_esaj_primeiro_grau", "PF", "processos"],
    ["geosampa_tombamento", "PF", undefined],
];
for (const [chave, tipo, familia] of casos) assert.equal(f.familiaDoCatalogo(chave, tipo), familia, chave);
console.log("estudio-previa-familias OK", casos.length);
