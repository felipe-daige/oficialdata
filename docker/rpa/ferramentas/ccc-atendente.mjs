/**
 * Atendente do CCC (Cadastro Centralizado de Contribuinte, SVRS) — IE de qualquer UF por CNPJ/CPF.
 *
 * Por que existe (2026-09-24, docs/provedores/sefaz-rs/sintegra.md): o CCC só abre logado no gov.br, e a
 * sessão vive no Chrome do login humano (`login-humano-vnc.sh`, rótulo `govbr`), aberta pelo
 * `encadear --alvos ccc` e mantida pelo `manter`. O cookie NUNCA sai desse Chrome: o Laravel deixa um
 * pedido em arquivo no storage compartilhado, este processo consulta NA PRÓPRIA ABA logada e devolve
 * só o resultado (IE, situação, UF). Nada de cookie, URL com `code`/`state` ou HTML vai para o disco.
 *
 * Roda DENTRO do `rpa-1` sem estar na imagem, como o `manter`: o `login-humano-vnc.sh atendente` o
 * copia para `/estado/ccc-atendente/` por STDIN e o sobe com `docker exec -d`. Nenhum rebuild nem
 * restart do `rpa-1` — que derrubaria a sessão de 1 h do eproc.
 *
 * Contrato de arquivo (o Laravel é o outro lado, `App\Services\Consultas\Ccc\CccConsultaService`):
 *   pedidos/<id>.json   {id, uf: "SP", documento: "só dígitos", criado_em}  (escrita atômica: tmp + rename)
 *   respostas/<id>.json {id, status, registros, mensagem, consultado_em}    (idem)
 *   status.json         batimento a cada 30 s: {ts, sessao, atendidos} (também em /estado/ccc-atendente)
 * `status`: sucesso · nao_encontrado · sessao_expirada · erro.
 */

import { mkdir, readdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

export const UFS = Object.freeze({
  AC: '12', AL: '27', AM: '13', AP: '16', BA: '29', CE: '23', DF: '53', ES: '32', GO: '52', MA: '21',
  MG: '31', MS: '50', MT: '51', PA: '15', PB: '25', PE: '26', PI: '22', PR: '41', RJ: '33', RN: '24',
  RO: '11', RR: '14', RS: '43', SC: '42', SE: '28', SP: '35', TO: '17',
});

/** Pedido que não passa daqui nunca chega à origem. Devolve o pedido normalizado ou `{erro}`. */
export const validarPedido = (p) => {
  const uf = String(p?.uf ?? '').toUpperCase();
  const documento = String(p?.documento ?? '').replace(/\D/g, '');
  if (!/^[A-Za-z0-9-]{8,64}$/.test(String(p?.id ?? ''))) return { erro: 'id inválido' };
  if (!UFS[uf]) return { erro: 'UF inválida' };
  if (documento.length !== 14 && documento.length !== 11) return { erro: 'documento deve ser CNPJ ou CPF' };
  return { id: String(p.id), uf, documento, tipo: documento.length === 14 ? '1' : '2' };
};

const NAO_LOCALIZADO = /Contribuinte n[aã]o localizado no Cadastro Centralizado/i;

/**
 * Lê o que a página devolveu. `linhas` = linhas da tabela "Relação de Contribuintes", na ordem do
 * cabeçalho: UF · CNPJ · IE · Tipo IE · Situação IE · Situação CNPJ · UF Endereço · DFe Habilitados.
 */
export const interpretar = ({ caminho, linhas = [], texto = '' }) => {
  if (!/^\/nfe\/ccc\/?$/i.test(caminho)) return { status: 'sessao_expirada', registros: [], mensagem: 'Sessão do CCC não está ativa.' };
  if (NAO_LOCALIZADO.test(texto)) return { status: 'nao_encontrado', registros: [], mensagem: 'Contribuinte não localizado no CCC.' };
  if (!Array.isArray(linhas) || linhas.some((l) => !Array.isArray(l) || l.length !== 8
    || l.some((c) => typeof c !== 'string') || !UFS[l[0].replace(/\s*-\s*\d+$/, '').trim()]
    || ![11, 14].includes(l[1].replace(/\D/g, '').length) || !l[2].trim())) {
    return { status: 'erro', registros: [], mensagem: 'Estrutura da tabela do CCC não reconhecida.' };
  }

  const registros = linhas
    .filter((l) => l.length >= 5)
    .map((l) => ({
      uf: (l[0] ?? '').replace(/\s*-\s*\d+$/, '').trim(),
      documento: (l[1] ?? '').replace(/\D/g, ''),
      ie: (l[2] ?? '').replace(/\s/g, ''),
      tipo_ie: (l[3] ?? '').trim(),
      situacao_ie: (l[4] ?? '').trim(),
      situacao_documento: (l[5] ?? '').trim(),
      uf_endereco: (l[6] ?? '').trim(),
      dfe_habilitados: (l[7] ?? '').trim(),
    }))
    .filter((r) => r.ie !== '');

  if (registros.length === 0) return { status: 'erro', registros: [], mensagem: 'Resposta do CCC sem tabela de contribuintes.' };
  return { status: 'sucesso', registros, mensagem: null };
};

const argumento = (argv, nome, padrao = null) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
};
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const comTeto = (promessa, ms, reserva) => Promise.race([promessa, new Promise((r) => { setTimeout(() => r(reserva), ms).unref?.(); })]);
const gravarAtomico = async (arquivo, dados) => {
  await writeFile(`${arquivo}.tmp`, JSON.stringify(dados), { mode: 0o640 });
  await rename(`${arquivo}.tmp`, arquivo);
};

const carregarPuppeteer = async () => {
  const { createRequire } = await import('node:module');
  const { pathToFileURL } = await import('node:url');
  return (await import(pathToFileURL(createRequire('/app/package.json').resolve('puppeteer-core')).href)).default;
};

const ENTRADA = 'https://dfe-portal.svrs.rs.gov.br/NFE/CCC';

/** Executada no navegador: detalhes e histórico são tabelas aninhadas, não novos contribuintes. */
export const lerPaginaCcc = () => {
  const tabela = document.querySelector('table#ListaContribuintes');
  const cabecalho = tabela ? [...tabela.querySelectorAll('th')]
    .filter((th) => th.closest('table') === tabela).map((th) => th.innerText.trim()) : [];
  const esperado = ['UF', 'CNPJ', 'IE', 'Tipo IE', 'Situação IE', 'Situação CNPJ', 'UF Endereço', 'DFe Habilitados'];
  const reconhecida = esperado.every((nome, i) => cabecalho[i] === nome) && cabecalho.length === esperado.length;
  const linhas = reconhecida ? [...tabela.rows]
    .filter((tr) => tr.closest('table') === tabela && tr.cells.length === 8
      && [...tr.cells].every((td) => td.tagName === 'TD' && td.colSpan === 1 && !td.querySelector('table')))
    .map((tr) => [...tr.cells].map((td) => td.innerText.trim())) : [];
  return { linhas, texto: document.body.innerText.slice(0, 5000) };
};

/** Sinal por fonte do keep-alive existente; nunca um batimento global ou anterior à consulta. */
export const sessaoDoMonitor = (monitor, agora = Date.now(), ultimaConsulta = 0) => {
  const ccc = monitor?.ccc;
  const leitura = Date.parse(ccc?.ultimaLeitura ?? '');
  if (!Number.isFinite(leitura) || leitura > agora || agora - leitura > 10 * 60000 || leitura <= ultimaConsulta) return null;
  if (ccc.estado === 'VIVO') return 'VIVA';
  if (['CAIU', 'ACESSO_RECUSADO'].includes(ccc.estado)) return 'EXPIRADA';
  if (['INDEFINIDO', 'SEM_CHROME', 'AGUARDANDO_INTERVENCAO_HUMANA'].includes(ccc.estado)) return 'SEM_CONEXAO';
  return null;
};

/** Uma consulta na aba dedicada. Clique por `page.click` (mouse real), nunca `element.click()`. */
const consultar = async (page, pedido) => {
  await page.goto(ENTRADA, { waitUntil: 'networkidle2', timeout: 45000 });
  const caminhoEntrada = new URL(page.url()).pathname;
  if (!/^\/nfe\/ccc\/?$/i.test(caminhoEntrada)) return interpretar({ caminho: caminhoEntrada });

  await page.select('select[name=CodUf]', UFS[pedido.uf]);
  await page.select('select[name=Ambiente]', '1');
  await page.select('select[name=TipoInscrMf]', pedido.tipo);
  await page.$eval('input[name=CodInscrMf]', (e) => { e.value = ''; });
  await page.type('input[name=CodInscrMf]', pedido.documento);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 30000 }).catch(() => null),
    page.click('#BtnPesquisarCodInscrMf'),
  ]);

  const lido = await page.evaluate(lerPaginaCcc);
  return interpretar({ caminho: new URL(page.url()).pathname, ...lido });
};

export function classificarFalhaCentral(erro) {
  // Lista fechada: exceções podem conter documentos, URLs ou credenciais.
  const reserva = ['INTERVENCAO_HUMANA', 'ABA_EM_USO', 'CAPACIDADE_ESGOTADA'];
  const consulta = ['FORMULARIO_CCC_INCOMPATIVEL', 'CCC_RESULTADO_NAO_CONFIRMADO', 'ELEMENTO_NAO_INTERAGIVEL'];
  const codigo = [...reserva, ...consulta].includes(erro?.message)
    ? erro.message : (['CDP_TIMEOUT', 'CDP_NAVEGACAO'].includes(erro?.code) ? erro.code : 'FALHA_TECNICA');
  return { codigo, mensagem: reserva.includes(codigo)
    ? 'Navegador reservado ou em intervenção humana'
    : 'Falha técnica ao consultar o CCC; resultado não confirmado' };
}

export const executar = async (argv) => {
  let porta = Number(argumento(argv, 'porta'));
  const perfil = argumento(argv, 'perfil');
  // Modo central (sessão pelo websocket consentido) dispensa a porta: os Chromes não a expõem mais (19/11/2026).
  if (process.env.CCC_SESSAO_CENTRAL !== '1' && (!Number.isInteger(porta) || porta < 1024 || porta > 65535)) throw new Error('--porta CDP inválida');
  const fila = argumento(argv, 'fila', '/dados/app/private/rpa/ccc');
  const dirEstado = argumento(argv, 'saida', '/estado/ccc-atendente');
  const monitor = argumento(argv, 'monitor', '/dados/app/private/rpa/govbr-manter/status.json');
  const pedidos = join(fila, 'pedidos');
  const respostas = join(fila, 'respostas');
  for (const d of [pedidos, respostas, dirEstado]) await mkdir(d, { recursive: true });
  const central = process.env.CCC_SESSAO_CENTRAL === '1';
  const puppeteer = central ? null : await carregarPuppeteer();
  const servico = central ? await (await import('../infra-sessoes/infra/sessoes.mjs')).criarServicoSessoes({
    catalogo: process.env.RPA_INFRA_CATALOGO, consumidor: 'ccc-consulta', consentimentoMs: 180000,
  }) : null;
  const instancia = process.env.RPA_INFRA_INSTANCIA || 'govbr-recuperacao';
  const consultaCentral = central ? (await import('./ccc-consulta-central.mjs')).consultarCccCentral : null;
  const comReserva = !central && process.env.RPA_INFRA_CATALOGO
    ? await (await import('../infra-sessoes/infra/reserva-legada.mjs')).criarReservaLegada({
      catalogo: process.env.RPA_INFRA_CATALOGO, instancia: 'govbr-recuperacao', perfil,
    }) : async callback => callback();

  let browser = null;
  let page = null;
  let sessao = 'DESCONHECIDA';
  let atendidos = 0;
  let ultimoBatimento = 0;
  let ultimaConsulta = 0;

  // Relogin único (20/11/2026): sessão gov.br do :90 caída → certificado sob o freio, grupo `ccc`.
  const relogin = central ? await (await import('./govbr-garantir-sessao.mjs')).reloginDoAmbiente('ccc') : null;
  const relogar = async () => {
    const { garantirSessao } = await import('./govbr-garantir-sessao.mjs');
    const { ALVOS } = await import('./govbr-encadear.mjs');
    const g = await servico.comLease(instancia, p => garantirSessao(p, { alvo: ALVOS.ccc, relogin, rotulo: 'CCC (SVRS)' }));
    console.log(`[ccc] ${new Date().toISOString()} relogin ${JSON.stringify(g)}`);
    return g.ok;
  };
  if (central) {
    // Consentimento antes de aceitar pedidos: nunca deixar o primeiro cliente esperar MFA.
    let validada = await servico.comLease(instancia, async p => {
      await p.goto(ENTRADA);
      const { ALVOS, classificar } = await import('./govbr-encadear.mjs');
      return classificar(ALVOS.ccc, { url: await p.lerUrl(), html: await p.content() }) === 'AUTENTICADO';
    });
    if (!validada && relogin) validada = await relogar();
    if (!validada) throw Error('CCC_SESSAO_NAO_VALIDADA');
    sessao = 'VIVA';
    ultimaConsulta = Date.now(); // A sonda inicial é mais recente que o monitor persistido.
  }

  for (;;) {
    if (Date.now() - ultimoBatimento > 30000) {
      // Sem isto, EXPIRADA bloqueia a fila no Laravel para sempre, mesmo após login humano.
      // Reaproveita o formulário já verificado pelo keep-alive; não faz outra consulta à origem.
      const sinal = await readFile(monitor, 'utf8').then(JSON.parse).catch(() => null);
      sessao = sessaoDoMonitor(sinal, Date.now(), ultimaConsulta) ?? sessao;
      const batimento = { ts: new Date().toISOString(), sessao, atendidos };
      await gravarAtomico(join(dirEstado, 'status.json'), batimento).catch(() => undefined);
      // Cópia na fila: é por ela que o Laravel sabe se há atendente vivo antes de deixar pedido.
      await gravarAtomico(join(fila, 'status.json'), batimento).catch(() => undefined);
      ultimoBatimento = Date.now();
    }

    const nomes = (await readdir(pedidos).catch(() => [])).filter((n) => n.endsWith('.json')).sort();
    if (nomes.length === 0) { await dormir(500); continue; }

    for (const nome of nomes) {
      const arquivo = join(pedidos, nome);
      const emAtendimento = `${arquivo}.atendendo`;
      try { await rename(arquivo, emAtendimento); } catch { continue; }

      let bruto = null;
      try { bruto = JSON.parse(await readFile(emAtendimento, 'utf8')); } catch { /* pedido ilegível */ }
      const pedido = validarPedido(bruto);
      const id = pedido.id ?? String(bruto?.id ?? nome.replace(/\.json$/, '')).replace(/[^A-Za-z0-9-]/g, '');

      // Pedido velho: o Laravel já desistiu de esperar. Não gasta a origem por ninguém.
      const idade = Date.now() - ((await stat(emAtendimento).catch(() => null))?.mtimeMs ?? Date.now());
      let resultado;
      if (pedido.erro) {
        resultado = { status: 'erro', registros: [], mensagem: pedido.erro };
      } else if (idade > 120000) {
        resultado = { status: 'erro', registros: [], mensagem: 'pedido expirado antes do atendimento' };
      } else {
        // 2026-10-02 (lote 817): a exceção era engolida e TODO erro virava "Chrome do login
        // indisponível" — com o Chrome de pé há 8 dias. Agora a causa vai ao log e há UMA nova
        // tentativa com conexão e aba novas (aba fechada/navegada por outro processo é o caso comum).
        try {
        if (central) {
          resultado = await servico.comLease(instancia, p => consultaCentral(p, pedido));
          // Sessão caiu no meio: reloga para os próximos (este pedido volta como expirado, sem repetir).
          if (resultado?.status === 'sessao_expirada' && relogin) await relogar().catch(() => false);
        } else { await comReserva(async () => {
        for (let tentativa = 1; tentativa <= 2; tentativa += 1) {
          try {
            if (!browser || !browser.connected) {
              // Porta efêmera muda após reboot; reler somente perfil configurado pelo operador.
              if (perfil) {
                porta = Number((await readFile(join(perfil, 'DevToolsActivePort'), 'utf8')).split('\n')[0]);
                if (!Number.isInteger(porta) || porta < 1024 || porta > 65535) throw Error('Porta do perfil inválida');
              }
              browser = await comTeto(puppeteer.connect({ browserURL: `http://127.0.0.1:${porta}`, defaultViewport: null, protocolTimeout: 60000 }), 30000, null);
              page = null;
            }
            if (!browser) throw new Error('sem chrome');
            if (!page || page.isClosed()) page = await browser.newPage();
            // Operações Puppeteer já têm teto; não soltar lease com consulta ainda viva.
            resultado = await consultar(page, pedido);
            break;
          } catch (e) {
            console.log(`[ccc] ${new Date().toISOString()} tentativa ${tentativa} falhou: ${String(e && e.message || e).slice(0, 200)}`);
            resultado = { status: 'erro', registros: [], mensagem: 'Falha passageira ao consultar o CCC' };
            browser = null;
            page = null;
          }
        }
        }); }
        } catch (e) {
          // Código fechado: nunca registrar URL, conteúdo, documento ou token da exceção.
          const { codigo, mensagem } = classificarFalhaCentral(e);
          console.log(`[ccc] falha central: ${codigo}`);
          sessao = 'SEM_CONEXAO';
          resultado = { status: 'erro', registros: [], mensagem };
        }
        sessao = resultado.status === 'sessao_expirada' ? 'EXPIRADA' : (resultado.status === 'erro' ? sessao : 'VIVA');
        ultimaConsulta = Date.now();
        atendidos += 1;
      }

      if (id) await gravarAtomico(join(respostas, `${id}.json`), { id, ...resultado, consultado_em: new Date().toISOString() }).catch(() => undefined);
      await rm(emAtendimento, { force: true });
      console.log(`[ccc] ${new Date().toISOString()} ${pedido.uf ?? '?'} → ${resultado.status}`);
    }
  }
};

// Flag PRÓPRIA: o teste importa este módulo e não pode entrar no laço.
if (process.argv.includes('--atender')) {
  executar(process.argv).catch((e) => { console.error(`[ccc] parou: ${e.message}`); process.exit(1); });
}
