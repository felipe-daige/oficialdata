import "./cenarios.mjs";
import assert from "node:assert/strict";
import { chromium } from "./Admin/playwright.mjs";

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const unix = data => Date.parse(data + "-03:00") / 1000;

async function conferir(trial) {
  const pagina = await browser.newPage({ timezoneId: "Asia/Tokyo" });
  const erros = [];
  pagina.on("pageerror", erro => erros.push(erro.message));
  const relogio = {
    agora: unix("2026-12-23T19:47:39"),
    diaria: unix("2026-12-24T00:00:00"),
    ciclo: unix(trial ? "2026-12-25T18:00:00" : "2027-01-01T00:00:00"),
    trial,
  };
  await pagina.route("**/*", route => {
    const { pathname } = new URL(route.request().url());
    if (pathname === "/") return route.fulfill({ contentType: "text/html", body: `<!doctype html><html lang="pt-BR">
      <meta charset="utf-8"><script data-relogio-cota='${JSON.stringify(relogio)}' src="/js/estudio-relogio-cota.js"></script>
      <script src="/js/estudio-identidade.js"></script><script src="/js/estudio-rodape-preco.js"></script><script src="/js/estudio-pedido.js"></script>
      <script src="/js/estudio-gaveta.js"></script><body data-saldo="10"></body></html>` });
    if (pathname.startsWith("/js/estudio-")) return route.fulfill({ path: "public" + pathname });
    return route.abort();
  });
  // Data do sistema e fuso de propósito distantes do servidor.
  await pagina.clock.install({ time: new Date("2011-01-01T03:00:00Z") });
  await pagina.clock.pauseAt(new Date("2011-01-01T03:01:00Z"));
  await pagina.goto("http://localhost/");
  const abrir = diaria => pagina.evaluate(({ diaria, trial }) => {
    const cota = { limite: 8, restante: 0, cheia: true, diaria, trial: !diaria && trial };
    const pe = rodapePedidoEstudio({ botao: document.createElement("button"), custo: 490, cota });
    EstudioGaveta.abrir({ titulo: "Consultar", corpo: "Teste", pe });
  }, { diaria, trial });
  const detalhe = () => pagina.locator("od-relogio-cota").textContent();
  await abrir(false);
  assert.equal(await detalhe(), trial ? "Fim do Teste em 2 Dias (25/12)" : "Volta em 9 Dias (01/01)");
  await pagina.clock.fastForward(3000);
  // A SPA pode restaurar a mesma página ou um snapshot de navegação mais antigo.
  await pagina.evaluate(ref => {
    relogioCotaEstudio.sincronizar(ref);
    relogioCotaEstudio.sincronizar({ ...ref, agora: ref.agora - 100 });
  }, relogio);
  assert.equal(await detalhe(), trial ? "Fim do Teste em 2 Dias (25/12)" : "Volta em 9 Dias (01/01)");
  if (!trial) {
    await abrir(true);
    assert.equal(await detalhe(), "Volta em 04:12:18 (00:00)");
    await pagina.clock.setSystemTime(new Date("2045-02-25T23:59:59Z"));
    await pagina.clock.fastForward(1000);
    assert.equal(await detalhe(), "Volta em 04:12:17 (00:00)");
    await pagina.emulateMedia({ reducedMotion: "reduce" });
    await pagina.waitForFunction(() => document.querySelector("od-relogio-cota").textContent.includes(" min"), null, { polling: 20 });
    assert.equal(await detalhe(), "Volta em 4 h 12 min (00:00)");
    await pagina.clock.fastForward(59000);
    assert.equal(await detalhe(), "Volta em 4 h 12 min (00:00)");
    await pagina.clock.fastForward(1000);
    assert.equal(await detalhe(), "Volta em 4 h 11 min (00:00)");
    const antigo = await pagina.locator("od-relogio-cota").elementHandle();
    await pagina.evaluate(() => EstudioGaveta.dispensar());
    await pagina.emulateMedia({ reducedMotion: "no-preference" });
    await pagina.clock.fastForward(90000);
    assert.equal(await antigo.textContent(), "Volta em 4 h 11 min (00:00)");
    await abrir(true);
    assert.equal(await detalhe(), "Volta em 04:09:47 (00:00)");
    await pagina.clock.fastForward(14987000);
    assert.equal(await detalhe(), "Confira a Cota Novamente");
    await pagina.evaluate(ref => relogioCotaEstudio.sincronizar(ref),
      { ...relogio, agora: relogio.diaria + 1, diaria: relogio.diaria + 86400 });
    assert.equal(await detalhe(), "Volta em 23:59:59 (00:00)");
  } else {
    await pagina.clock.fastForward(24 * 60 * 60 * 1000);
    assert.equal(await detalhe(), "Fim do Teste em 1 Dia (25/12)");
  }
  assert.deepEqual(erros, []);
  await pagina.close();
}

try {
  await conferir(false);
  await conferir(true);
  console.log("Relógio do servidor, cota diária, ciclo, teste, movimento reduzido e encerramento OK");
} finally {
  await browser.close();
}
