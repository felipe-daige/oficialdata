import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mkdtemp, writeFile, readFile, rm, stat } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { consentirPerfil } from '../ferramentas/cdp-consentir-perfil.mjs';

const semProcessos = async () => [];

test('grava a pref de depuração remota preservando o resto do Local State', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'consentir-'));
  try {
    await writeFile(join(perfil, 'Local State'), JSON.stringify({
      os_crypt: { encrypted_key: 'nao-perder' },
      devtools: { adb_key: 'manter' },
      profile: { info_cache: { Default: {} } },
    }));
    const r = await consentirPerfil({ perfil, processosDoPerfil: semProcessos });
    assert.equal(r.alterado, true);
    const d = JSON.parse(await readFile(join(perfil, 'Local State'), 'utf8'));
    assert.equal(d.devtools.remote_debugging['user-enabled'], true);
    assert.equal(d.devtools.adb_key, 'manter', 'não pode apagar irmãs de devtools');
    assert.equal(d.os_crypt.encrypted_key, 'nao-perder', 'não pode apagar a chave de cripto do perfil');
    assert.deepEqual(d.profile, { info_cache: { Default: {} } });
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('é idempotente: segunda passada não reescreve', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'consentir-'));
  try {
    await writeFile(join(perfil, 'Local State'), JSON.stringify({ devtools: { remote_debugging: { 'user-enabled': true } } }));
    const r = await consentirPerfil({ perfil, processosDoPerfil: semProcessos });
    assert.equal(r.alterado, false);
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('cria o Local State quando o perfil ainda não tem', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'consentir-'));
  try {
    const r = await consentirPerfil({ perfil, processosDoPerfil: semProcessos });
    assert.equal(r.alterado, true);
    const d = JSON.parse(await readFile(join(perfil, 'Local State'), 'utf8'));
    assert.equal(d.devtools.remote_debugging['user-enabled'], true);
    assert.equal((await stat(join(perfil, 'Local State'))).mode & 0o777, 0o600);
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('recusa com Chrome vivo no perfil: ele reescreve o Local State ao sair', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'consentir-'));
  try {
    await writeFile(join(perfil, 'Local State'), '{}');
    await assert.rejects(
      consentirPerfil({ perfil, processosDoPerfil: async () => [{ pid: 4242 }] }),
      /CHROME_VIVO/,
    );
    assert.equal(await readFile(join(perfil, 'Local State'), 'utf8'), '{}');
  } finally { await rm(perfil, { recursive: true, force: true }); }
});

test('Local State corrompido não é sobrescrito às cegas', async () => {
  const perfil = await mkdtemp(join(tmpdir(), 'consentir-'));
  try {
    await writeFile(join(perfil, 'Local State'), '{nao-e-json');
    await assert.rejects(consentirPerfil({ perfil, processosDoPerfil: semProcessos }), /LOCAL_STATE_ILEGIVEL/);
    assert.equal(await readFile(join(perfil, 'Local State'), 'utf8'), '{nao-e-json');
  } finally { await rm(perfil, { recursive: true, force: true }); }
});
