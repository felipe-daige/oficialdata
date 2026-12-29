import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import vm from "node:vm";

const moldes = new Map();
class Tela {
    constructor(dados) { this.dados = dados; }
}
const contexto = vm.createContext({
    EstudioTela: { Processando: Tela, Resultado: Tela, definir: (nome, classe) => moldes.set(nome, classe) },
});
for (const arquivo of ["estudio-titulos", "estudio-estados"]) {
    vm.runInContext(readFileSync(new URL("../../public/js/" + arquivo + ".js", import.meta.url), "utf8"), contexto);
}
const valores = (nome, dados) => new (moldes.get(nome))(dados).valores();

test("a lista distingue zero real, percentual ausente, falha e pendência depois de finalizar", () => {
    const itens = [
        { progresso: 0 }, { progresso: null }, { final: true, erro: true },
        { tela: "parcial", progresso: 100 }, { final: true, erro: false },
    ].map((dados, id) => ({ id, dados, titulo: "Processos", apoio: "Para Ana" }));
    const { linhas } = valores("andamento", { itens });
    assert.equal(linhas[0].progresso, 0);
    assert.equal(linhas[0].barra, true);
    assert.equal(linhas[1].barra, undefined);
    assert.deepEqual(Array.from(linhas.slice(1), l => l.rotulo), ["Consultando", "Sem Resposta", "Na Fila", "Pronta"]);
    assert.equal(linhas[0].nome, "Ana");
});

test("a próxima conferência e o prazo de outra fonte não viram data de entrega", () => {
    const dados = {
        tela: "emissao",
        fontes: [{ nome: "Matrícula", estado: "em_emissao", chave: "registradores_matricula" }],
        documentos: [
            { chave: "registradores_matricula", proxima: "25/12/2026 às 13h00", previsao_iso: null },
            { chave: "registradores_certidao", previsao_iso: "2026-12-25T16:00:00Z" },
        ],
    };
    const [pedido] = valores("emissao", dados).pedidos;
    assert.equal(pedido.ate, "");
    assert.equal(pedido.faltam, "");
    assert.equal(valores("andamento", { itens: [{ dados }] }).linhas[0].rotulo, "Em Emissão");
});

test("uma fila com mais de uma fonte do mesmo tribunal apresenta cada grau e um único aviso", () => {
    const fontes = [1, 2].map(grau => ({
        nome: "TJSP / e-SAJ: Processos do " + grau + "º Grau", sigla: "TJSP", estado: "aguardando_retorno",
    }));
    const andamento = valores("fila", { tela: "fila", processos: true, fontes });
    assert.equal(andamento.busca, "Procurando em 2 Fontes");
    const parcial = valores("parcial", { tela: "parcial", processos: true, fontes });
    assert.equal(parcial.placar, "0 de 2 Responderam");
    assert.equal(parcial.pendentes.length, 1);
    assert.deepEqual(Array.from(parcial.linhas, f => f.nome), ["TJSP 1º Grau", "TJSP 2º Grau"]);
    assert.ok(parcial.linhas.every(f => f.texto === "Nova Tentativa Automática"));
});
