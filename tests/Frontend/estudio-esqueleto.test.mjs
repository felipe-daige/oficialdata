import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import vm from "node:vm";
import { setImmediate } from "node:timers/promises";

const codigo = readFileSync(new URL("../../public/js/estudio-esqueleto.js", import.meta.url), "utf8");
function preparar(t) {
    t.mock.timers.enable({ apis: ["Date", "setTimeout"] });
    const contexto = { setTimeout, clearTimeout, Date, document: {
        createElement: () => ({
            setAttribute() {},
            remove() { if (alvo.aviso === this) alvo.aviso = null; },
        }),
    } };
    vm.runInNewContext(codigo, contexto);
    const { aguardar, barra, caixa, linha } = contexto.esqueletoEstudio;
    const attrs = new Map();
    const alvo = {
        isConnected: true, innerHTML: "",
        setAttribute: (k, v) => attrs.set(k, v),
        removeAttribute: k => attrs.delete(k),
        append(el) { this.aviso = el; },
    };
    const chamadas = [];
    function iniciar(atual) {
        const pedido = Promise.withResolvers();
        const fim = aguardar(alvo, pedido.promise, {
            nome: "Pessoas", atual,
            desenhar: () => linha(caixa(38) + barra("14em", 12)),
            pronto: nome => { chamadas.push(nome); alvo.innerHTML = nome; },
            erro: e => { alvo.innerHTML = e.message + " <button>Tentar novamente</button>"; },
        });
        return { ...pedido, fim };
    }
    return { iniciar, chamadas, alvo, attrs, passar: ms => t.mock.timers.tick(ms) };
}

test("em 100 ms anuncia Pessoas e exibe o resultado sem piscar", async t => {
    const { iniciar, attrs, alvo, passar } = preparar(t);
    const pedido = iniciar();
    assert.equal(attrs.get("aria-busy"), "true");
    assert.equal(alvo.aviso.textContent, "Carregando Pessoas");
    passar(100);
    assert.equal(alvo.innerHTML, "");
    pedido.resolve("Marina");
    await pedido.fim;
    passar(500);
    assert.equal(alvo.innerHTML, "Marina");
    assert.equal(alvo.aviso, null);
    assert.equal(attrs.size, 0);
});

test("em 400 ms mantém o desenho de 180 até 500 ms", async t => {
    const { iniciar, attrs, alvo, passar } = preparar(t);
    const pedido = iniciar();
    passar(179);
    assert.equal(alvo.innerHTML, "");
    passar(1);
    assert.match(alvo.innerHTML, /es-linha.*es-caixa.*es-barra/);
    assert.equal(alvo.innerHTML.match(/aria-hidden="true"/g).length, 3);
    passar(220);
    pedido.resolve("Ana");
    await setImmediate();
    passar(99);
    assert.equal(attrs.get("aria-busy"), "true");
    assert.match(alvo.innerHTML, /es-barra/);
    passar(1);
    await pedido.fim;
    assert.equal(alvo.innerHTML, "Ana");
    assert.equal(attrs.size, 0);
});

test("erro substitui as barras pelo aviso e encerra o estado ocupado", async t => {
    const { iniciar, attrs, alvo, passar } = preparar(t);
    const pedido = iniciar();
    passar(180);
    passar(470);
    assert.match(alvo.innerHTML, /es-barra/);
    pedido.reject(Error("Sem rede"));
    await pedido.fim;
    assert.equal(alvo.innerHTML, "Sem rede <button>Tentar novamente</button>");
    assert.equal(attrs.size, 0);
});

test("troca de filtro durante o mínimo não libera nem sobrescreve o pedido novo", async t => {
    const { iniciar, attrs, chamadas, passar } = preparar(t);
    const antigo = iniciar();
    passar(180);
    passar(70);
    antigo.resolve("Antigo");
    await setImmediate();
    const novo = iniciar();
    passar(180);
    passar(70);
    await antigo.fim;
    assert.equal(attrs.get("aria-busy"), "true");
    passar(250);
    novo.resolve("Atual");
    await novo.fim;
    assert.deepEqual(chamadas, ["Atual"]);
    assert.equal(attrs.size, 0);
});

test("uma tela abandonada não recebe desenho nem resultado tardio", async t => {
    const { iniciar, attrs, alvo, chamadas, passar } = preparar(t);
    let epoch = 1;
    const pedido = iniciar(() => epoch === 1);
    epoch++;
    passar(800);
    pedido.resolve("Antigo");
    await pedido.fim;
    assert.deepEqual(chamadas, []);
    assert.equal(alvo.innerHTML, "");
    assert.equal(attrs.size, 0);
});
