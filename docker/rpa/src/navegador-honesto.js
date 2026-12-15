/**
 * Chrome HONESTO por tarefa — a receita que passa onde o navegador compartilhado é recusado.
 *
 * `spawn` do binário + `puppeteer.connect`: sem `puppeteer.launch` (que injeta
 * `--enable-automation`), sem stealth, sem perfil vestido — a identidade é a da versão real.
 * Medido em 2026-09-28 no Turnstile do MPF: o navegador de `navegador.js` (stealth + `aplicarPerfil`)
 * não recebeu token em 3 de 3; o Chrome cru recebeu em ~1 s, sem desafio de imagem. É a mesma lição
 * do hCaptcha da Receita (`cnd-federal/emissao.js`) e da ShieldSquare da CAIXA
 * (`crf-fgts/consulta.js`), que carregam cópias próprias desta função porque vivem em imagens
 * delta diferentes. Alvo novo usa ESTA.
 *
 * Porta 0 + `DevToolsActivePort` dentro do perfil descartável; `detached` para matar o grupo
 * inteiro no fim — as duas lições de órfão que a CND já pagou.
 */
import { spawn } from 'node:child_process';
import { readFileSync, rmSync } from 'node:fs';
import puppeteer from 'puppeteer-core';

import { CODIGO, FalhaRpa } from './erros.js';

const dorme = (ms) => new Promise((r) => setTimeout(r, ms));

const lerPortaDevTools = (perfil) => {
  try {
    const porta = Number(readFileSync(`${perfil}/DevToolsActivePort`, 'utf8').split('\n')[0]);
    return Number.isInteger(porta) && porta > 0 ? porta : null;
  } catch {
    return null;
  }
};

const abrir = async (rotulo, argsExtras = [], { preservarAutomacao = false } = {}) => {
  // O sufixo aleatório é o que deixa dois Chromes do mesmo rótulo subirem no mesmo milissegundo
  // (o TRF3 abre um por tipo, em paralelo) — `Date.now()` + pid sozinhos colidiam no perfil.
  const perfil = `/tmp/${rotulo}-perfil-${Date.now()}-${process.pid}-${Math.random().toString(36).slice(2, 8)}`;
  const executavel = (process.env.RPA_CHROMIUM ?? '').trim() || '/usr/bin/google-chrome';

  const processo = spawn(executavel, [
    '--remote-debugging-port=0',
    `--user-data-dir=${perfil}`,
    '--no-sandbox',
    '--disable-setuid-sandbox',
    '--use-gl=angle',
    '--use-angle=swiftshader',
    '--enable-unsafe-swiftshader',
    '--window-size=1920,1040',
    '--lang=pt-BR',
    // Sem esta, `navigator.webdriver` sai true com a porta de depuração aberta, e o Turnstile do MPF
    // fica em "Verificando..." para sempre (medido 2026-09-28). É a mesma flag do login humano.
    ...(preservarAutomacao ? [] : ['--disable-blink-features=AutomationControlled']),
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-crash-reporter',
    '--disable-breakpad',
    ...argsExtras,
    'about:blank',
  ], { detached: true, stdio: 'ignore' });

  const fechar = async () => {
    try { process.kill(-processo.pid, 'SIGKILL'); } catch { /* grupo já morto */ }
    try { processo.kill('SIGKILL'); } catch { /* pai já morto */ }
    await dorme(300);
    try { rmSync(perfil, { recursive: true, force: true }); } catch { /* /tmp é efêmero */ }
  };

  for (let i = 0; i < 150; i++) {
    try {
      const porta = lerPortaDevTools(perfil);
      const r = porta === null ? null : await fetch(`http://127.0.0.1:${porta}/json/version`);
      if (r?.ok) {
        const navegador = await puppeteer.connect({
          browserURL: `http://127.0.0.1:${porta}`,
          defaultViewport: null,
          protocolTimeout: 90000,
        });
        return { navegador, fechar };
      }
    } catch { /* ainda subindo */ }
    await dorme(200);
  }

  await fechar();
  throw new FalhaRpa(CODIGO.NAVEGADOR, 'o chrome não abriu a porta de depuração', { recuperavel: true });
};

/**
 * Roda `tarefa(page, navegador)` num Chrome honesto novo e mata o Chrome no fim, com ou sem erro.
 * `argsExtras` entra na linha de comando (ex.: `--proxy-server` apontando para uma ponte local).
 */
export const comChromeHonesto = async (rotulo, tarefa, argsExtras = [], opcoes) => {
  const { navegador, fechar } = await abrir(rotulo, argsExtras, opcoes);
  try {
    const page = (await navegador.pages())[0] ?? await navegador.newPage();
    page.setDefaultTimeout(45000);
    page.setDefaultNavigationTimeout(45000);
    return await tarefa(page, navegador);
  } finally {
    try { navegador.disconnect(); } catch { /* já solto */ }
    await fechar();
  }
};

/** Sessão descartável para o atendente eproc; ele é responsável pelo fechamento. */
export const abrirChromeHonesto = abrir;
