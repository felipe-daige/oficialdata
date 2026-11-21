/** Serviço local de abas. Não inicia Chrome, não autentica e não encerra navegador. */
import { readFile, mkdir, realpath, writeFile, unlink, access } from 'node:fs/promises';
import { join } from 'node:path';
import { spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { executar } from './cli.mjs';
import { validarCatalogo } from './contrato.mjs';
import { conectarPorPerfil } from '../ferramentas/cdp-browser-ws.mjs';

// Trava de tarefa mantida pelo kernel até EOF/crash; não expira uma consulta lenta.
export async function travarAba(path) {
  const env = { ...process.env };
  delete env.NODE_TEST_CONTEXT;
  const filho = spawn('flock', ['-n', path, process.execPath, '-e',
    'process.stdout.write("OK\\n");process.stdin.resume();process.stdin.on("end",()=>process.exit(0))'],
  { stdio: ['pipe', 'pipe', 'pipe'], env });
  let diagnostico = '';
  filho.stderr.on('data', d => { diagnostico = (diagnostico + d).slice(0, 500); });
  const terminou = new Promise(resolve => filho.once('exit', resolve));
  await new Promise((resolve, reject) => {
    filho.once('error', reject);
    filho.once('exit', code => reject(Error(code === 1 ? 'ABA_EM_USO' : `TRAVA_FALHOU: ${diagnostico}`)));
    filho.stdout.once('data', () => resolve());
  });
  return async () => { filho.stdin.end(); await terminou; };
}

export async function criarServicoSessoes({ catalogo, consumidor, tetoMs = 20000, consentimentoMs = tetoMs,
  conectar = conectarPorPerfil, comandar = executar, travar = travarAba }) {
  if (!/^[a-z0-9][a-z0-9-]{0,63}$/.test(consumidor ?? '')) throw Error('Consumidor inválido');
  if (!Number.isInteger(tetoMs) || tetoMs < 10 || tetoMs > 120000) throw Error('Teto inválido');
  if (!Number.isInteger(consentimentoMs) || consentimentoMs < 10 || consentimentoMs > 180000) throw Error('Teto de consentimento inválido');
  const config = JSON.parse(await readFile(catalogo, 'utf8'));
  const manifestos = validarCatalogo(config.instancias);
  const conexoes = new Map(), ocupadas = new Set();
  let encerrado = false;
  const comando = (id, acao, lease = '') => comandar([catalogo, id, acao, lease, '', String(process.pid)]);
  // A pausa existe para não abrir um diálogo novo a cada rodada na cara do humano que vai clicar.
  // Com o clique dado pela máquina (17/11/2026) não há humano a poupar: a próxima rodada reconecta
  // sozinha, e se o clique falhar o estado segue saindo como CONSENTIMENTO_PENDENTE, com alerta.
  const pausarParaHumano = (id) => (process.env.RPA_CONSENTIMENTO_AUTOMATICO === '1' ? undefined : comando(id, 'pausar-humano'));
  async function invalidar(id) {
    const b = conexoes.get(id); conexoes.delete(id);
    if (b) await b.disconnect().catch(() => undefined);
  }
  return {
    async comLease(instancia, callback) {
      if (encerrado) throw Error('SERVICO_ENCERRADO');
      const m = manifestos.find(x => x.id === instancia && x.no === config.no);
      // Externo permanece somente observável até adoção explícita pelo operador.
      // Adoção de abas não transfere o ciclo de vida: nunca inicia/encerra esse Chrome.
      const externoAdotado = m?.modo === 'externo' && m.adocao_abas === true && m.cdp === 'consentido';
      if (!m || (!externoAdotado && (m.modo === 'externo' || m.cdp !== 'loopback'))) throw Error('INSTANCIA_NAO_ADOTADA');
      if (ocupadas.has(instancia)) throw Error('ABA_EM_USO');
      ocupadas.add(instancia);
      let destravar, lease, page, marcador, preparada = false, ativa = true, falha = null;
      const operacoes = new Set();
      try {
        // CLI valida diretórios e serializa leases com o mesmo lock do ciclo de vida.
        lease = (await comando(instancia, 'adquirir')).lease;
        const estado = join(config.estado, instancia);
        await mkdir(estado, { recursive: true, mode: 0o700 });
        if (await realpath(estado) !== estado) throw Error('Estado inválido');
        destravar = await travar(join(estado, 'aba.lock'));
        let browser = conexoes.get(instancia);
        if (!browser?.isConnected()) {
          await invalidar(instancia);
          try {
            browser = await conectar({ perfil: m.perfil, tetoMs, consentimentoMs });
          } catch (e) {
            // Falha de consentimento não autoriza novas janelas a cada rodada.
            if (externoAdotado) await pausarParaHumano(instancia);
            throw e;
          }
          conexoes.set(instancia, browser);
        }
        // Um targetId antigo nunca adota uma aba de outra geração do Chrome.
        const geracao = createHash('sha256').update(await readFile(join(m.perfil, 'DevToolsActivePort'))).digest('hex').slice(0, 24);
        const registro = join(estado, `aba-${consumidor}-${geracao}.json`);
        marcador = `${registro}.em-uso`;
        const interrompida = await access(marcador).then(() => true, e => {
          if (e.code === 'ENOENT') return false;
          throw e;
        });
        page = await browser.ownedPage(registro);
        if (interrompida) {
          // Crash do consumidor não cancela JavaScript no renderer. A aba própria antiga
          // pode continuar executando; nunca repetir a tarefa ou adotá-la como ociosa.
          await page.close();
          // closeTarget confirma o pedido antes de o target desaparecer da listagem.
          // Esquecer seu registro impede readotar a aba que está sendo destruída.
          // Se close falhar, manter registro e marcador para não perder a recuperação.
          await unlink(registro).catch(e => { if (e.code !== 'ENOENT') throw e; });
          page = await browser.ownedPage(registro);
        }
        await writeFile(marcador, JSON.stringify({ pid: process.pid, inicio: new Date().toISOString() }), { mode: 0o600 });
        preparada = true;
        const protegida = {};
        for (const metodo of ['goto', 'content', 'lerUrl', 'avaliar', 'existe', 'bringToFront', 'clicar', 'clicarPonto', 'foto']) {
          protegida[metodo] = (...args) => {
            if (!ativa) return Promise.reject(Error('LEASE_INATIVA'));
            if (falha) return Promise.reject(falha);
            let timer;
            const op = Promise.race([
              Promise.resolve().then(() => page[metodo](...args)),
              new Promise((_, reject) => { timer = setTimeout(() => reject(Object.assign(Error('CDP_TIMEOUT'), { code: 'CDP_TIMEOUT', operacao: metodo })), tetoMs); }),
            ]).catch(e => { falha = e; throw e; }).finally(() => { clearTimeout(timer); operacoes.delete(op); });
            operacoes.add(op);
            // Operação esquecida pelo consumidor ainda é drenada e reportada no finally.
            op.catch(() => undefined);
            return op;
          };
        }
        protegida.url = () => { if (!ativa) throw Error('LEASE_INATIVA'); return page.url(); };
        // Relogin pelo certificado (17/11/2026) roda DENTRO da lease, pela conexão já consentida.
        // Leitura durante redirecionamento falha por natureza ("contexto destruído"); isso não é
        // operação de resultado desconhecido, então só o estouro de teto envenena a lease.
        protegida.avaliarTolerante = (expressao) => {
          if (!ativa) return Promise.reject(Error('LEASE_INATIVA'));
          if (falha) return Promise.reject(falha);
          let timer;
          const op = Promise.race([
            Promise.resolve().then(() => page.avaliar(expressao)),
            new Promise((_, reject) => { timer = setTimeout(() => { falha = Object.assign(Error('CDP_TIMEOUT'), { code: 'CDP_TIMEOUT', operacao: 'avaliar' }); reject(falha); }, tetoMs); }),
          ]).catch(e => { if (e.code === 'CDP_TIMEOUT') falha = e; throw e; }).finally(() => { clearTimeout(timer); operacoes.delete(op); });
          operacoes.add(op);
          op.catch(() => undefined);
          return op;
        };
        // Nível browser, sem attach em aba: listar alvos e abrir sessão SÓ em iframe (a guarda de
        // `sessaoDeIframe` recusa qualquer `page`). É o caminho até o desafio do Login Único.
        protegida.alvos = async () => { if (!ativa) throw Error('LEASE_INATIVA'); return browser.alvos(); };
        protegida.sessaoDeIframe = async (targetId) => { if (!ativa) throw Error('LEASE_INATIVA'); return browser.sessaoDeIframe(targetId); };
        // Contagem de abas por origem, pela conexão JÁ aberta: nível browser
        // (Target.getTargets), sem attach em aba alheia. Existe para enxergar
        // proliferação de aba sem abrir conexão nova — cada conexão consentida
        // custa um clique humano, então medir não pode cobrar esse preço.
        protegida.resumoAbas = async () => {
          if (!ativa) throw Error('LEASE_INATIVA');
          return browser.resumoAbas ? browser.resumoAbas() : null;
        };
        const resultado = await callback(Object.freeze(protegida));
        await Promise.allSettled([...operacoes]);
        if (falha) throw falha;
        return resultado;
      } finally {
        ativa = false;
        await Promise.allSettled([...operacoes]);
        try {
          // Mantém a aba e storage no navegador; só solta o attachment CDP.
          // Page.navigate respondeu com errorText: navegação falhou, mas o CDP
          // concluiu o comando. Preservar a conexão consentida para a próxima rodada.
          // Timeout/erro de protocolo continua exigindo descarte e intervenção.
          const invalidarConexao = falha && falha.code !== 'CDP_NAVEGACAO';
          if (invalidarConexao) {
            // Invalidar CDP consentido exige intervenção antes de qualquer reconexão.
            if (externoAdotado) await pausarParaHumano(instancia);
            // Um comando que excedeu o teto pode continuar no renderer. Encerrar apenas
            // nossa aba evita reutilizar uma operação de resultado desconhecido.
            if (page?.close) await page.close().catch(() => undefined);
            await invalidar(instancia);
          }
          else if (page) await page.soltar().catch(() => invalidar(instancia));
          // Se cleanup técnico falhou, mantém evidência para descartar a aba no próximo lease.
          if (preparada && !invalidarConexao) await unlink(marcador).catch(e => { if (e.code !== 'ENOENT') throw e; });
        } finally {
          try { if (lease) await comando(instancia, 'liberar', lease); }
          finally { if (destravar) await destravar(); ocupadas.delete(instancia); }
        }
      }
    },
    async encerrar() {
      if (ocupadas.size) throw Error('TAREFAS_EM_ANDAMENTO');
      encerrado = true;
      await Promise.all([...conexoes.keys()].map(invalidar));
    },
  };
}
