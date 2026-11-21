/**
 * Keep-alive da sessão logada do PJe TJES, e relato dela para o painel de sessões.
 *
 * 🔴 A sessão do PJe (Seam) cai por INATIVIDADE (~30 min), e o login é por certificado — não tem o
 * teto de janela do gov.br. Então manter é barato: basta tocar uma página logada de vez em quando.
 *
 * Fala pela ponte CDP (`cdp-ponte.mjs`): conexão WebSocket nova ao Chrome exige o clique de
 * "Permitir a depuração remota?", e a ponte já segura a conexão consentida.
 *
 * 🔴 O toque é NAVEGAÇÃO, não `fetch`: medido em 08/11/2026, XHR para `.seam` na sessão logada
 * devolve `404`/`405` — o CloudFront do TJES recusa requisição que não é navegação de página, e a
 * de `ConsultaProcesso` ainda redireciona para `login.seam`. Só a navegação da aba prova sessão.
 *
 * 🔴 Relata no mesmo canal das outras sessões (`POST /api/rpa/juntas/sessao`, sinal `pjetjes`), e é
 * isso que põe o ES no painel `/app/admin/sessoes` e dispara o aviso ao operador. Sem relato, a
 * queda é silenciosa — e no ES a queda significa não responder processo nenhum, porque o acervo
 * daquele tribunal só existe logado.
 */
import { writeFileSync, renameSync } from 'node:fs';
import { cdp, aval, reatar, dorme } from '/estado/pje-cdp.mjs';

const ESTADO = '/estado/pje-tjes-sessao.json';
const INTERVALO_MS = Number(process.env.INTERVALO_MIN ?? 8) * 60 * 1000;
const ALVO = 'https://pje.tjes.jus.br/pje/Painel/painel_usuario/listView.seam';
const RELATO_URL = process.env.RELATO_URL ?? 'http://app/api/rpa/juntas/sessao';
const RPA_TOKEN = process.env.RPA_TOKEN ?? '';

const gravar = (dados) => {
  const corpo = JSON.stringify({ ...dados, em: new Date().toISOString() }, null, 1);
  writeFileSync(ESTADO + '.tmp', corpo);
  renameSync(ESTADO + '.tmp', ESTADO);
  console.log(corpo.replace(/\s+/g, ' '));
};

/** Estado local → vocabulário do `JuntasSessaoVigia::ESTADOS`. */
const SINAL = { VIVO: 'VIVO', CAIU: 'CAIU', REATADO: 'INDEFINIDO', FALHA: 'ERRO_REDE', SEM_PONTE: 'SEM_CHROME' };

const relatar = async (estadoLocal) => {
  if (!RPA_TOKEN) return;
  try {
    const r = await fetch(RELATO_URL, {
      method: 'POST',
      headers: { 'content-type': 'application/json', authorization: 'Bearer ' + RPA_TOKEN },
      body: JSON.stringify({ alvos: { pjetjes: { estado: SINAL[estadoLocal] ?? 'INDEFINIDO' } } }),
      signal: AbortSignal.timeout(20000),
    });
    if (!r.ok) console.log('relato recusado:', r.status, (await r.text()).slice(0, 120));
  } catch (e) {
    console.log('relato falhou:', e.message.slice(0, 100));
  }
};

const vivoDesde = new Date().toISOString();

const ciclo = async () => {
  let estadoLocal = 'FALHA';
  try {
    await cdp('Page.navigate', { url: ALVO });
    await dorme(8000);
    // 🔴 "Processo Judicial Eletrônico" aparece TAMBÉM na página 404 do PJe, que é estilizada
    // igual à inicial — em 08/11/2026 isso fez o keep-alive declarar VIVO por 30 min com a sessão
    // inexistente. Prova de sessão = ter o "Sair" do sistema E não estar no 404 nem no WAF.
    const bruto = await aval(`JSON.stringify({
      url: location.href,
      texto404: [...document.forms].some((f) => /404\\.seam/.test(f.getAttribute('action') || '')),
      sair: /\\bSair\\b/.test(document.body ? document.body.innerText : ''),
      waf: /confirmar que você é humano|Human Verification/i.test(document.body ? document.body.innerText : ''),
      login: /login\\.seam/.test(location.href)
    })`);
    const lido = JSON.parse(String(bruto ?? '{}'));
    const vivo = lido.sair === true && !lido.texto404 && !lido.waf && !lido.login;
    estadoLocal = vivo ? 'VIVO' : 'CAIU';
    gravar({ estado: estadoLocal, vivoDesde, url: lido.url, sair: lido.sair, pagina404: lido.texto404, waf: lido.waf, login: lido.login });
  } catch (e) {
    const msg = e.message.slice(0, 120);
    if (/context|detached|Target|session/i.test(msg)) {
      try {
        await reatar();
        estadoLocal = 'REATADO';
        gravar({ estado: estadoLocal, vivoDesde });
        await relatar(estadoLocal);
        return;
      } catch { /* cai abaixo */ }
    }
    // Ponte fora do ar é outra coisa: o Chrome pode estar logado e ninguém consegue perguntar.
    estadoLocal = /fetch failed|ECONNREFUSED|ws fechado/i.test(msg) ? 'SEM_PONTE' : 'FALHA';
    gravar({ estado: estadoLocal === 'SEM_PONTE' ? 'SEM_PONTE' : 'FALHA', motivo: msg, vivoDesde });
  }
  await relatar(estadoLocal);
};

for (;;) { await ciclo(); await dorme(INTERVALO_MS); }
