import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';
import {runInNewContext} from 'node:vm';

const captura = readFileSync(new URL('../../public/js/ficha-origem.js', import.meta.url), 'utf8');
const formulario = readFileSync(new URL('../../public/js/ficha-origem-form.js', import.meta.url), 'utf8');
const chave = 'ficha_origem';
const dia = 24 * 60 * 60 * 1000;
const agora = Date.parse('2026-12-15T12:00:00Z');
const chaves = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'referrer', 'landing'];

class DataCongelada extends Date {
    static now() {
        return agora;
    }
}

function navegar(url, referrer = '', storage = new Map()) {
    const document = {currentScript: {dataset: {chaves: JSON.stringify(chaves)}}, referrer};
    const localStorage = {getItem: (k) => storage.get(k), setItem: (k, v) => storage.set(k, v)};
    runInNewContext(captura, {document, localStorage, location: new URL(url), URL, URLSearchParams, Date: DataCongelada});
    return storage;
}

test('preserva o primeiro toque por 30 dias com landing local e referrer sem parâmetros', () => {
    const storage = navegar('https://fichadoimovel.test/documentos?utm_source=google&gclid=clique&outro=valor', 'https://ads.example.test/conta?codigo=privado');
    const esperado = {utm_source: 'google', gclid: 'clique', referrer: 'https://ads.example.test', landing: '/documentos', em: new Date(agora).toISOString()};
    assert.deepEqual(JSON.parse(storage.get(chave)), esperado);
    navegar('https://fichadoimovel.test/planos?utm_source=instagram', '', storage);
    assert.deepEqual(JSON.parse(storage.get(chave)), esperado);
    storage.set(chave, JSON.stringify({...esperado, em: new Date(agora - 30 * dia).toISOString()}));
    navegar('https://fichadoimovel.test/planos?fbclid=segundo', '', storage);
    assert.deepEqual(JSON.parse(storage.get(chave)), {fbclid: 'segundo', landing: '/planos', em: new Date(agora).toISOString()});
});

test('ignora tráfego direto, referrer interno e entradas de storage sem origem', () => {
    const storage = navegar('https://fichadoimovel.test/criar-conta?uf=MS', 'https://www.fichadoimovel.test/');
    assert.equal(storage.has(chave), false);
    storage.set(chave, JSON.stringify({em: new Date(agora).toISOString()}));
    navegar('https://fichadoimovel.test/', 'https://indicacao.example.test/privado?a=1', storage);
    assert.equal(JSON.parse(storage.get(chave)).referrer, 'https://indicacao.example.test');
});

function preencher(salvo, temCampo = true) {
    const campos = new Map();
    const target = {querySelector: () => temCampo ? {} : null};
    const document = {addEventListener(nome, fn, captura) {
        assert.equal(nome, 'formdata');
        assert.equal(captura, true);
        fn({target, formData: campos});
    }};
    runInNewContext(formulario, {document, localStorage: {getItem: () => salvo}, Date: DataCongelada});
    return campos.get('origem_utm');
}

test('envia a origem válida apenas nos formulários participantes', () => {
    const toque = JSON.stringify({utm_source: 'newsletter', em: new Date(agora - dia).toISOString()});
    assert.equal(preencher(toque), toque);
    assert.equal(preencher(toque, false), undefined);
});

test('mantém o campo opcional para origem ausente, ilegível ou antiga', () => {
    for (const salvo of [null, '{inválido', '{}', JSON.stringify({utm_source: 'google', em: new Date(agora - 31 * dia).toISOString()})]) {
        assert.equal(preencher(salvo), undefined);
    }
});
