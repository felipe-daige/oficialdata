import { arquivar } from '../comprovante.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { log } from '../log.js';
import { garantirProxyLocal } from '../proxy-local.js';
import { classificarDesfecho, lerResultado } from './pagina.js';
import { resolverDesafioNaAba } from './desafio.js';

/**
 * Situação cadastral de CPF direto na Receita, por robô próprio — R$ 0 de provedor.
 *
 * One-shot, como CND/CRF: uma chamada abre o Chrome honesto, preenche o formulário ASP, resolve o
 * hCaptcha na própria aba (`desafio.js`), envia e lê a página de resultado (`pagina.js`). O veredito
 * e a cobrança são do Laravel (`RpaCadastroPfProvider`). Sem fallback pago — captcha esgotado devolve
 * `CAPTCHA_FALHOU` e o Laravel trata como INDETERMINADO sem cobrar.
 *
 * Contrato: docs/provedores/receita-federal/cadastro-pf.md
 */
const URL = 'https://servicos.receita.fazenda.gov.br/Servicos/CPF/ConsultaSituacao/ConsultaPublica.asp';

// Egresso ISP (IPRoyal estático), o mesmo do CRF FGTS: medido no 1º smoke (2026-09-30), o token
// resolvido a partir do IP de DATACENTER é recusado no siteverify da Receita ("Anti-Robô não foi
// preenchido corretamente"), mesmo com o desafio passado na aba. O ISP nasce com reputação humana.
// `--proxy-server` não aceita credencial na URL (o chromium descarta o userinfo) → senha por
// `page.authenticate`. O residencial geo.iproyal exigiria a ponte local; o ISP não.
const egressoIsp = () => {
  const host = (process.env.RPA_CADASTRO_PF_PROXY_SERVIDOR ?? '').trim();
  const usuario = (process.env.RPA_CADASTRO_PF_PROXY_USUARIO ?? '').trim();
  const senha = (process.env.RPA_CADASTRO_PF_PROXY_SENHA ?? '').trim();

  return host ? { host, usuario, senha } : null;
};

export const consultarCadastroPf = async ({ cpf, nascimento } = {}) => {
  const doc = String(cpf ?? '').replace(/\D/g, '');
  const nasc = String(nascimento ?? '').replace(/\D/g, '');

  if (doc.length !== 11 || nasc.length !== 8) {
    return { estado: 'ORIGEM_INDISPONIVEL', codigo: 'ENTRADA_INVALIDA', mensagem: 'CPF e data de nascimento (ddmmaaaa) são obrigatórios.' };
  }

  // Preferir a ponte RESIDENCIAL (RPA_PROXY_* → config.proxy) quando ligada; senão o ISP direto.
  const bridge = await garantirProxyLocal().catch(() => null);
  const isp = bridge ? null : egressoIsp();
  const proxyServer = bridge ?? isp?.host ?? null;
  const args = proxyServer ? [`--proxy-server=${proxyServer}`, '--proxy-bypass-list=<-loopback>'] : [];

  return comChromeHonesto('cadastro-pf', async (page) => {
    // A ponte injeta a credencial; só o ISP direto precisa de `page.authenticate`.
    if (isp?.usuario) {
      await page.authenticate({ username: isp.usuario, password: isp.senha });
    }

    await page.goto(URL, { waitUntil: 'networkidle2' });

    // Esperar o campo VISÍVEL antes de interagir: pelo proxy o `networkidle2` resolve num estado de
    // render em que `page.click` ainda acha o campo "not clickable" (medido 2026-09-30).
    await page.waitForSelector('#txtCPF', { visible: true, timeout: 20000 });
    await page.click('#txtCPF');
    await page.keyboard.type(`${doc.slice(0, 3)}.${doc.slice(3, 6)}.${doc.slice(6, 9)}-${doc.slice(9)}`, { delay: 60 });
    await page.waitForSelector('#txtDataNascimento', { visible: true, timeout: 5000 });
    await page.click('#txtDataNascimento');
    await page.keyboard.type(nasc, { delay: 60 });

    const token = await resolverDesafioNaAba(page);

    if (!token) {
      return { estado: 'CAPTCHA_FALHOU', codigo: 'CAPTCHA', mensagem: 'Não foi possível passar pela verificação da Receita.' };
    }

    // 🔴 `recaptchaCallback` da página é `undefined` (medido 2026-09-30), então o flag
    // `idCheckedReCaptcha` — que o callback deveria pôr em "true" quando o hCaptcha passa — fica em
    // "false", e a Receita responde "O Anti-Robô não foi preenchido corretamente" ignorando o token.
    // Replicamos aqui o efeito do callback: com o token na aba, marcar o flag que o servidor lê.
    await page.evaluate(() => {
      const el = document.getElementsByName('idCheckedReCaptcha')[0];

      if (el) {
        el.value = 'true';
      }
    });

    const submit = await page.$('#id_submit');
    const b = await submit.boundingBox();
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 45000 }).catch(() => null),
      page.mouse.click(b.x + b.width / 2, b.y + b.height / 2),
    ]);

    const texto = await page.evaluate(() => document.body.innerText);
    const desfecho = classificarDesfecho(texto);

    if (desfecho === 'NAO_ENCONTRADO') {
      return { estado: 'NAO_ENCONTRADO', mensagem: texto.replace(/\s+/g, ' ').slice(0, 200) };
    }

    if (desfecho !== 'SUCESSO') {
      return { estado: 'ORIGEM_INDISPONIVEL', codigo: 'FORMA_INESPERADA', mensagem: texto.replace(/\s+/g, ' ').slice(0, 200) };
    }

    const campos = lerResultado(texto);
    const comprovante = await arquivar(page, { conta: 'cadastro-pf', rotulo: doc }).catch(() => null);

    return {
      estado: 'SUCESSO',
      situacao: campos.situacao,
      nome: campos.nome,
      cpf: campos.cpf,
      data_nascimento: campos.dataNascimento,
      data_inscricao: campos.dataInscricao,
      ano_obito: campos.anoObito,
      codigo_controle: campos.codigoControle,
      arquivo: comprovante?.html ?? comprovante?.imagem ?? null,
    };
  }, args).catch((e) => {
    log.aviso('cadastro-pf: falha no fluxo', { erro: String(e?.message ?? e) });

    return { estado: 'NAVEGADOR', codigo: 'NAVEGADOR', mensagem: 'O robô da situação cadastral não concluiu.' };
  });
};
