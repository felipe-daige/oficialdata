import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, afterEach, before, test } from 'node:test';
import { chromium } from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';

// O campo de arquivo (Ficha e OficialData: "Já tenho a matrícula", e-Protocolo, anexos da usucapião): escolher ou soltar o arquivo, ver o
// nome, trocar, e saber o que deu errado. O arquivo sobe na hora; o formulário leva só o código que volta.
const html = `<!doctype html><meta charset="utf-8"><meta name="csrf-token" content="t">
<form id="ficha-form">
    <div data-campo-pdf data-estado="vazio" data-url="/subir" data-chave="anexo" data-limite-mb="1">
        <span class="arquivo-andamento" data-modo="enviar"></span>
        <label><input type="file" accept="application/pdf,.pdf" aria-label="O PDF da matrícula" required>
        <strong data-pdf-titulo>Escolher o PDF</strong><span data-pdf-detalhe>Até 1 MB</span></label>
        <p data-pdf-aviso role="status"></p>
        <input type="hidden" name="leitura[anexo]" data-pdf-codigo value=""><input type="hidden" name="leitura[nome]" data-pdf-nome value="">
    </div>
</form>
<template data-campo-arquivo-modelo>
    <div data-campo-pdf data-estado="vazio" data-url="" data-chave="" data-limite-mb="20">
        <p data-pdf-rotulo></p>
        <span class="arquivo-andamento" data-modo="enviar"></span>
        <label><input type="file" required><strong data-pdf-titulo>Escolher o PDF</strong><span data-pdf-detalhe>Até 20 MB</span></label>
        <p data-pdf-aviso role="status"></p>
        <input type="hidden" data-pdf-codigo value=""><input type="hidden" data-pdf-nome value="">
    </div>
</template>
<div id="montar-aqui"></div>
<script src="/campo-arquivo.js"></script>`;

let servidor, navegador, pagina, base, responder;
before(async () => {
    servidor = createServer((req, res) => {
        if (req.url === '/subir') { req.resume(); req.on('end', () => responder(res)); return; }
        const js = req.url.startsWith('/campo-arquivo.js');
        res.writeHead(200, { 'Content-Type': js ? 'application/javascript' : 'text/html; charset=utf-8' });
        res.end(js ? readFileSync(new URL('../../public/js/campo-arquivo.js', import.meta.url)) : html);
    });
    await new Promise(pronto => servidor.listen(0, '127.0.0.1', pronto));
    base = `http://127.0.0.1:${servidor.address().port}/`;
    navegador = await chromium.launch();
});
afterEach(() => pagina?.close());
after(async () => { await navegador?.close(); servidor?.close(); });

const json = (status, corpo) => res => { res.writeHead(status, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(corpo)); };
const pdf = (nome, bytes = 2048) => ({ name: nome, mimeType: 'application/pdf', buffer: Buffer.alloc(bytes, 'x') });
async function abrir() {
    pagina = await navegador.newPage();
    await pagina.goto(base);
    return {
        escolher: arquivo => pagina.setInputFiles('#ficha-form input[type=file]', arquivo),
        estado: valor => pagina.waitForSelector(`#ficha-form [data-campo-pdf][data-estado="${valor}"]`, { timeout: 3000 }),
        texto: alvo => pagina.locator(`#ficha-form [data-pdf-${alvo}]`).textContent(),
        codigo: () => pagina.inputValue('[name="leitura[anexo]"]'),
        pronto: () => pagina.evaluate(() => window.CampoArquivo.pronto(document.getElementById('ficha-form'))),
    };
}

test('escolheu: mostra que está enviando, depois o nome do arquivo, e guarda o código', async () => {
    let soltar;
    responder = res => { soltar = () => json(200, { anexo: 'cod-1', nome: 'matricula 48213.pdf' })(res); };
    const c = await abrir();
    await c.escolher(pdf('matricula 48213.pdf'));
    await c.estado('enviando');
    assert.equal(await c.texto('titulo'), 'matricula 48213.pdf');
    while (!soltar) await new Promise(r => setTimeout(r, 20));
    // Subiu tudo e o servidor ainda confere: a animação passa de enviar para ler, e o texto conta a verdade.
    await pagina.waitForSelector('.arquivo-andamento[data-modo="ler"]', { state: 'attached', timeout: 3000 });
    assert.equal(await c.texto('detalhe'), 'Conferindo o PDF...');
    // Pedir o preço agora não deixa, e diz que está conferindo (o envio já acabou).
    assert.equal(await c.pronto(), false, 'não deixa pedir o preço com o arquivo sendo conferido');
    assert.equal(await c.texto('detalhe'), 'Ainda conferindo o arquivo. Espere só um pouco.');
    assert.equal(await pagina.evaluate(() => document.querySelector('[data-campo-pdf]').style.getPropertyValue('--aa-progresso')), '1');
    soltar();
    await c.estado('pronto');
    assert.equal(await c.texto('titulo'), 'matricula 48213.pdf');
    assert.equal(await c.codigo(), 'cod-1');
    assert.equal(await pagina.inputValue('[name="leitura[nome]"]'), 'matricula 48213.pdf');
    assert.equal(await c.pronto(), true);
});

test('mostra quanto já subiu e recomeça do zero no envio seguinte', async () => {
    responder = () => {};
    const c = await abrir();
    // O progresso real vem do navegador; aqui ele é ditado para o teste não depender da rede.
    await pagina.evaluate(() => {
        window.envios = [];
        const enviar = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function () { window.envios.push(this); void enviar; };
    });
    const subir = (i, parte) => pagina.evaluate(([n, p]) => window.envios[n].upload.dispatchEvent(new ProgressEvent('progress', { lengthComputable: true, loaded: p, total: 100 })), [i, parte]);
    await c.escolher(pdf('a.pdf'));
    await subir(0, 45);
    assert.equal(await c.texto('detalhe'), 'Enviando, 45%');
    assert.equal(await c.pronto(), false, 'não deixa pedir o preço com o envio no meio');
    assert.equal(await c.texto('detalhe'), 'Ainda enviando. Espere só um pouco.');
    await c.escolher(pdf('b.pdf'));
    assert.equal(await c.texto('detalhe'), 'Enviando...');
    await subir(0, 90); // sobra do primeiro envio não mexe no segundo
    assert.equal(await c.texto('detalhe'), 'Enviando...');
});

test('não é PDF ou passa do limite: avisa na hora, sem enviar', async () => {
    let envios = 0;
    responder = res => { envios++; json(200, { anexo: 'x' })(res); };
    const c = await abrir();
    await c.escolher({ name: 'foto.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('x') });
    await c.estado('erro');
    assert.match(await c.texto('aviso'), /PDF/);
    await c.escolher(pdf('grande.pdf', 1024 * 1024 + 1));
    await c.estado('erro');
    assert.match(await c.texto('aviso'), /até 1 MB/);
    assert.equal(envios, 0);
});

test('o servidor recusou: mostra o motivo dele e deixa escolher de novo o mesmo arquivo', async () => {
    responder = json(422, { erro: 'O PDF está protegido por senha.' });
    const c = await abrir();
    await c.escolher(pdf('a.pdf'));
    await c.estado('erro');
    assert.equal(await c.texto('aviso'), 'O PDF está protegido por senha.');
    assert.equal(await c.codigo(), '');
    responder = json(200, { anexo: 'cod-2', nome: 'a.pdf' });
    await c.escolher(pdf('a.pdf'));
    await c.estado('pronto');
    assert.equal(await c.codigo(), 'cod-2');
});

test('trocou o arquivo no meio do envio: vale o último, mesmo que o primeiro responda depois', async () => {
    const fila = [];
    responder = res => fila.push(res);
    const c = await abrir();
    await c.escolher(pdf('primeiro.pdf'));
    while (fila.length < 1) await new Promise(r => setTimeout(r, 20));
    await c.escolher(pdf('segundo.pdf'));
    while (fila.length < 2) await new Promise(r => setTimeout(r, 20));
    json(200, { anexo: 'cod-segundo', nome: 'segundo.pdf' })(fila[1]);
    await c.estado('pronto');
    try { json(200, { anexo: 'cod-primeiro', nome: 'primeiro.pdf' })(fila[0]); } catch { /* envio já cancelado */ }
    await new Promise(r => setTimeout(r, 200));
    assert.equal(await c.codigo(), 'cod-segundo');
    assert.equal(await c.texto('titulo'), 'segundo.pdf');
});

test('pedir o preço sem arquivo: o campo diz o que falta', async () => {
    const c = await abrir();
    assert.equal(await c.pronto(), false);
    await c.estado('erro');
    assert.equal(await c.texto('aviso'), 'Escolha o PDF para continuar.');
});

test('montar: as telas da OficialData criam o campo pelo modelo, com JPG quando pedem, e ficam sabendo do código', async () => {
    responder = json(200, { token: 'tok-1', nome: 'planta.jpg' });
    const c = await abrir();
    await pagina.evaluate(() => {
        window.recebidos = [];
        window.CampoArquivo.montar(document.getElementById('montar-aqui'), { rotulo: 'Planta', url: '/subir', chave: 'token', aceita: 'pdf,jpg',
            limiteMb: 1, aoMudar: (codigo, nome) => window.recebidos.push([codigo, nome]) });
    });
    const campo = '#montar-aqui [data-campo-pdf]';
    assert.equal(await pagina.locator(campo + ' [data-pdf-rotulo]').textContent(), 'Planta');
    assert.equal(await pagina.getAttribute(campo + ' input[type=file]', 'aria-label'), 'Planta');
    assert.equal(await pagina.locator(campo + ' [data-pdf-titulo]').textContent(), 'Escolher o arquivo');
    assert.match(await pagina.locator(campo + ' [data-pdf-detalhe]').textContent(), /PDF ou JPG, até 1 MB$/);
    await pagina.setInputFiles(campo + ' input[type=file]', { name: 'planta.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('x') });
    await pagina.waitForSelector(campo + '[data-estado="pronto"]', { timeout: 3000 });
    assert.deepEqual(await pagina.evaluate(() => window.recebidos), [['', ''], ['tok-1', 'planta.jpg']]);
    assert.equal(await c.pronto(), false, 'o campo da Ficha, vazio, continua pedindo o PDF');
    assert.equal(await pagina.evaluate(() => window.CampoArquivo.pronto(document.getElementById('montar-aqui'))), true);
    // Só PDF: a foto é recusada na hora.
    await pagina.evaluate(() => window.CampoArquivo.montar(document.getElementById('montar-aqui'), { rotulo: 'Título', url: '/subir', chave: 'token' }));
    await pagina.setInputFiles('#montar-aqui [data-campo-pdf]:last-child input[type=file]', { name: 'f.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('x') });
    await pagina.waitForSelector('#montar-aqui [data-campo-pdf]:last-child[data-estado="erro"]', { timeout: 3000 });
});

