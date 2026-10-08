/**
 * Perfil humano — a camada de disfarce que roda ANTES de qualquer script da página.
 *
 * Existe porque `puppeteer-extra-plugin-stealth` cobre os vetores clássicos (webdriver, plugins,
 * `window.chrome`, permissões) e **não** cobre o que uma auditoria encontra ainda aberto num
 * contêiner. Todos os itens abaixo são do mesmo tipo: coisas que existem em toda máquina de gente e
 * **não existem** num contêiner sem hardware — ou pior, valores que se contradizem entre si.
 *
 * Método, que vale mais que a lista: não perguntar "que valor forjar?", e sim **auditar o próprio
 * navegador e perguntar de cada resposta se uma máquina de verdade responderia aquilo**. Foi assim
 * que apareceram o WebGL nulo (o de maior peso, corrigido por flag em `navegador.js`) e todos os
 * demais. A sonda da auditoria vive fora do git; o retrato que ela produz está em
 * docs/provedores/receita-federal/cnd-federal.md.
 *
 * 🔴 A REGRA que governa este arquivo: **coerência vence disfarce.** Um Chrome de Linux com
 * SwiftShader é um navegador que EXISTE (VM, VPS, servidor sem GPU) e passa. Um "Windows sem Segoe
 * UI, com fontes do Debian, janela maior que o monitor e tela em retrato" não existe em lugar
 * nenhum — e é exatamente o que este contêiner anunciava antes de 2026-09-01. Toda vez que houver
 * escolha entre mentir melhor e parar de mentir, **pare de mentir**.
 *
 * ⚠️ Isto NÃO é para enganar controle de acesso, contornar autenticação nem burlar cobrança. É para
 * que uma origem PÚBLICA e GRATUITA, que declara aceitar acesso robotizado (a Receita publica 500
 * req/s no login do e-CAC), não recuse o nosso navegador por ele parecer inexistente. Origem que
 * pede credencial, cobra emolumento ou proíbe automação continua fora — ali o caminho é convênio.
 */

/** Dispositivos de mídia plausíveis para um desktop Linux comum. */
const DISPOSITIVOS = [
  { deviceId: 'default', kind: 'audioinput', label: '', groupId: 'g1' },
  { deviceId: 'comm', kind: 'audioinput', label: '', groupId: 'g1' },
  { deviceId: 'default', kind: 'audiooutput', label: '', groupId: 'g1' },
];

/**
 * Altura do cromo do Chrome no Linux (barra de abas + barra de endereço), sem barra de favoritos.
 * Só é usada quando a janela real não tem cromo nenhum — ver o item 6.
 */
const CROMO_PX = 87;

/**
 * @param {import('puppeteer-core').Page} page
 * @param {{ ipLocal?: string, barraTarefasPx?: number, idiomas?: string[], forcarCromo?: boolean }} opcoes
 */
export const aplicarPerfilHumano = async (page, {
  ipLocal = '192.168.0.17',
  barraTarefasPx = 40,
  idiomas = ['pt-BR', 'pt', 'en-US', 'en'],
  forcarCromo = false,
} = {}) => {
  await page.evaluateOnNewDocument((cfg) => {
    const { dispositivos, ipLocal, barraTarefasPx, idiomas, cromoPx, forcarCromo } = cfg;
    const fixar = (alvo, prop, valor) =>
      Object.defineProperty(alvo, prop, { get: () => valor, configurable: true });

    // 1. 🔴 `enumerateDevices()` devolvia LISTA VAZIA. Toda máquina de gente tem ao menos uma saída
    //    de áudio; zero dispositivos é assinatura de contêiner e custa uma chamada para detectar.
    //    Os `label` ficam vazios de propósito: sem permissão concedida, é isso que um navegador
    //    real devolve — preencher rótulo seria criar uma contradição no lugar de apagar outra.
    if (navigator.mediaDevices) {
      const original = navigator.mediaDevices.enumerateDevices.bind(navigator.mediaDevices);
      navigator.mediaDevices.enumerateDevices = async () => {
        const reais = await original().catch(() => []);
        return reais.length ? reais : dispositivos.map((d) => ({
          ...d,
          toJSON() { return d; },
        }));
      };
    }

    // 2. 🔴 O WebRTC anunciava só o IP PÚBLICO, sem nenhum candidato local. Máquina atrás de
    //    roteador sempre expõe um endereço RFC1918 — a ausência dele diz "isto está num
    //    datacenter" com mais clareza do que o próprio IP.
    const PC = window.RTCPeerConnection;
    if (PC) {
      const patch = (candidato) => {
        if (!candidato?.candidate) return candidato;
        // Troca apenas endereço de host local; candidatos srflx/relay seguem intactos, senão a
        // negociação real quebraria — e sessão de vídeo quebrada também é sinal.
        if (!/ typ host /.test(candidato.candidate)) return candidato;
        const trocado = candidato.candidate.replace(/([0-9]{1,3}\.){3}[0-9]{1,3}/, ipLocal);
        try {
          return new RTCIceCandidate({ ...candidato.toJSON(), candidate: trocado });
        } catch { return candidato; }
      };

      window.RTCPeerConnection = new Proxy(PC, {
        construct(alvo, args) {
          const pc = new alvo(...args);
          const originalOn = Object.getOwnPropertyDescriptor(RTCPeerConnection.prototype, 'onicecandidate');

          pc.addEventListener('icecandidate', () => {}, true);
          Object.defineProperty(pc, 'onicecandidate', {
            set(fn) {
              originalOn?.set?.call(pc, fn ? (e) => fn({ ...e, candidate: patch(e.candidate) }) : fn);
            },
            get() { return originalOn?.get?.call(pc); },
            configurable: true,
          });
          return pc;
        },
      });
    }

    // 3. A área ÚTIL da tela era idêntica à tela inteira. Desktop real tem barra de tarefas ou
    //    dock, então `availHeight` fica alguns pixels abaixo de `height` — e `availTop` acompanha.
    fixar(screen, 'availHeight', screen.height - barraTarefasPx);
    fixar(screen, 'availWidth', screen.width);

    // 4. 🔴 `screen.orientation` dizia **portrait-primary** numa tela 1920×1080. O Xvfb não fala
    //    RandR, então o chromium cai no padrão — e "tela deitada em modo retrato" é uma contradição
    //    que nenhuma máquina real produz. O ângulo acompanha: retrato com ângulo 0 é a mesma
    //    contradição escrita de outro jeito.
    if (screen.orientation) {
      const deitada = screen.width >= screen.height;
      fixar(screen.orientation, 'type', deitada ? 'landscape-primary' : 'portrait-primary');
      fixar(screen.orientation, 'angle', 0);
    }

    // 5. 🔴 `navigator.language` seguia **en-US** enquanto `navigator.languages[0]` dizia `pt-BR`.
    //    No Chrome real os dois saem da MESMA preferência e nunca divergem — e quem lê os dois lê
    //    de graça. `--lang=pt-BR` sozinho não resolve: ele mexe na UI, não neste par.
    fixar(navigator, 'languages', idiomas);
    fixar(navigator, 'language', idiomas[0]);

    // 6. 🔴 A janela era MAIOR que o monitor (`outerHeight` 1165 numa tela de 1080) e a área de
    //    conteúdo ocupava a tela inteira — isto é, um Chrome sem barra de abas nem barra de
    //    endereço. As duas coisas vêm da emulação de viewport do puppeteer; a correção de verdade é
    //    lançar com `defaultViewport: null` e uma janela que caiba na área útil (ver navegador.js).
    //    O ajuste abaixo é a rede de segurança para quem esquecer: sem cromo nenhum, inventa o
    //    cromo; nunca deixa a janela ultrapassar o monitor.
    if (forcarCromo || window.outerHeight <= window.innerHeight) {
      fixar(window, 'outerHeight', Math.min(window.innerHeight + cromoPx, screen.height - barraTarefasPx));
      fixar(window, 'outerWidth', window.innerWidth);
    }

    // 7. `navigator.connection.rtt` vinha **0**. O Chrome real publica o RTT arredondado em
    //    múltiplos de 25 ms justamente para não virar identificador fino, e zero não é um valor que
    //    ele emita numa conexão em uso.
    // Só o RTT: `downlink` e `effectiveType` o Chrome MEDE e publica já quantizados (1.75 Mbps,
    // '4g'), e sobrescrever medição boa por número redondo é trocar um valor plausível por um
    // inventado.
    // 🔴 O getter é PREGUIÇOSO de propósito: no instante em que este script roda (início do
    // documento) o Chrome ainda não mediu a rede, então testar `rtt === 0` aqui decide com o valor
    // errado — foi assim que a primeira versão deixou `rtt: 0` passar. Quem lê depois recebe a
    // medição real quando ela existe, e 50 ms só quando ela é zero.
    const conexao = navigator.connection;
    if (conexao) {
      const real = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(conexao), 'rtt')?.get;
      if (real) Object.defineProperty(conexao, 'rtt', {
        get() { const v = real.call(conexao); return v === 0 ? 50 : v; }, configurable: true,
      });
    }
  }, { dispositivos: DISPOSITIVOS, ipLocal, barraTarefasPx, idiomas, cromoPx: CROMO_PX, forcarCromo });
};
