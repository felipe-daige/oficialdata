import { seletores } from '../config.js';
import { CODIGO, ESTADO } from '../erros.js';
import { arquivar } from '../comprovante.js';
import { situacaoSessao } from './login.js';

const alvo = seletores.alvos.onr;

/**
 * Canário — valida a FORMA do retorno, nunca o valor.
 *
 * "Forma" aqui é: os campos que o fluxo depende continuam existindo, com o tipo/atributo que a
 * medição registrou. Nada de conferir se um CPF devolve tais matrículas — isso seria um pedido
 * pago, e um canário que gasta dinheiro não roda todo dia.
 *
 * Toda a checagem acontece na tela PÚBLICA de acesso: R$ 0, nenhum pedido protocolado, nenhum
 * emolumento. É de graça exatamente por isso que pode ser diário.
 *
 * Só dois estados aqui, e é de propósito: a forma bate (`SUCESSO`) ou não bate (`FALHA`). `VAZIO`
 * pertence à LEITURA DE RESULTADO, onde "nenhuma ocorrência" é uma resposta legítima do cartório —
 * um canário nunca tem esse caso, e inventá-lo abriria a porta para "quebrou" virar "vazio".
 */
export const canario = async (page, { conta }) => {
  const checagens = [];
  const registrar = (nome, ok, esperado, obtido, critico = true) =>
    checagens.push({ nome, ok, esperado, obtido, critico });

  const resposta = await page.goto(alvo.urls.login, { waitUntil: 'domcontentloaded' });
  registrar('http.login', resposta?.status() === 200, 200, resposta?.status() ?? null);

  const grupos = { login: alvo.login, erro: alvo.erro, autenticado: alvo.autenticado };
  for (const [prefixo, grupo] of Object.entries(grupos)) {
    for (const [nome, def] of Object.entries(grupo)) {
      if (!def?.critico) continue;
      const presente = (await page.$(def.css)) !== null;
      registrar(`seletor.${prefixo}.${nome}`, presente, def.css, presente ? 'presente' : 'AUSENTE');
    }
  }

  // O maxlength é FORMA, não valor: é ele que decide se a credencial cabe no campo. Se o portal
  // afrouxar o limite, o guard de credencial pode cair — e é aqui que a gente descobre.
  const maxlength = await page.evaluate((css) => {
    const campo = document.querySelector(css);
    const n = Number.parseInt(campo?.getAttribute('maxlength') ?? '', 10);
    return Number.isFinite(n) ? n : null;
  }, alvo.login.senha.css);
  registrar('atributo.senha.maxlength', maxlength === alvo.login.senha.maxlength, alvo.login.senha.maxlength, maxlength);

  const maxEmail = await page.evaluate((css) => {
    const campo = document.querySelector(css);
    const n = Number.parseInt(campo?.getAttribute('maxlength') ?? '', 10);
    return Number.isFinite(n) ? n : null;
  }, alvo.login.email.css);
  registrar('atributo.email.maxlength', maxEmail === alvo.login.email.maxlength, alvo.login.email.maxlength, maxEmail);

  // 🔴 Em `Acesso.aspx` o `#captcha` NÃO EXISTE na carga limpa — o próprio `hideShowDiv()` testa a
  // existência antes de tocar nele. Então AUSENTE é o estado normal, e exigir presença (como a
  // versão 2026-08-18.1 fazia, medindo a página errada) reprovaria a página sadia todo dia.
  // O que reprova é uma só coisa: presente E visível — aí o servidor está exigindo humano.
  const captcha = await page.evaluate((css) => {
    const div = document.querySelector(css);
    if (!div) return { presente: false, visivel: false };
    const estilo = window.getComputedStyle(div);
    const visivel = estilo.display !== 'none' && estilo.visibility !== 'hidden' && div.getClientRects().length > 0;
    return { presente: true, visivel };
  }, alvo.captcha.container.css);
  registrar('captcha.nao_exigido', !captcha.visivel, 'ausente ou oculto', captcha.visivel ? 'VISÍVEL' : (captcha.presente ? 'oculto' : 'ausente'));

  // O texto do modal de recusa é FORMA: é por ele que o login sabe distinguir "credencial recusada"
  // de "layout mudou". Se o texto mudar, o RPA para de reconhecer a recusa — e passa a insistir.
  const textoErro = await page.evaluate((css) => document.querySelector(css)?.textContent?.trim() ?? null, alvo.erro.credencial.css);
  const esperado = alvo.erro.credencial.textoEsperado;
  registrar('erro.texto_de_recusa', (textoErro ?? '').includes(esperado), `contém "${esperado}"`, textoErro ? textoErro.slice(0, 60) : '—');

  const sessao = await situacaoSessao();

  const quebradas = checagens.filter((c) => c.critico && !c.ok);
  const estado = quebradas.length === 0 ? ESTADO.SUCESSO : ESTADO.FALHA;

  // Comprovante do canário também: quando ele acusar quebra, a página que ele viu já saiu do ar.
  const comprovante = await arquivar(page, { conta, rotulo: `canario-${estado.toLowerCase()}` });

  return {
    estado,
    codigo: estado === ESTADO.SUCESSO ? null : (captcha.visivel ? CODIGO.CAPTCHA_VISIVEL : CODIGO.FORMA_INESPERADA),
    versaoSeletores: seletores.versao,
    medidoEm: seletores.medidoEm,
    checagens,
    quebradas: quebradas.map((c) => c.nome),
    sessao,
    comprovante,
    // 🔴 Custo declarado: o canário NÃO protocola pedido e NÃO faz login. R$ 0 por corrida.
    custo: { pedidos: 0, logins: 0, reais: 0 },
  };
};
