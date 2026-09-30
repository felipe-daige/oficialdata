import { arquivar } from '../comprovante.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { log } from '../log.js';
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
 * Contrato: docs/plataforma/rpa/cadastro-pf.md
 */
const URL = 'https://servicos.receita.fazenda.gov.br/Servicos/CPF/ConsultaSituacao/ConsultaPublica.asp';

export const consultarCadastroPf = async ({ cpf, nascimento } = {}) => {
  const doc = String(cpf ?? '').replace(/\D/g, '');
  const nasc = String(nascimento ?? '').replace(/\D/g, '');

  if (doc.length !== 11 || nasc.length !== 8) {
    return { estado: 'ORIGEM_INDISPONIVEL', codigo: 'ENTRADA_INVALIDA', mensagem: 'CPF e data de nascimento (ddmmaaaa) são obrigatórios.' };
  }

  return comChromeHonesto('cadastro-pf', async (page) => {
    await page.goto(URL, { waitUntil: 'networkidle2' });

    await page.click('#txtCPF');
    await page.keyboard.type(`${doc.slice(0, 3)}.${doc.slice(3, 6)}.${doc.slice(6, 9)}-${doc.slice(9)}`, { delay: 60 });
    await page.click('#txtDataNascimento');
    await page.keyboard.type(nasc, { delay: 60 });

    const token = await resolverDesafioNaAba(page);

    if (!token) {
      return { estado: 'CAPTCHA_FALHOU', codigo: 'CAPTCHA', mensagem: 'Não foi possível passar pela verificação da Receita.' };
    }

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
  }).catch((e) => {
    log.aviso('cadastro-pf: falha no fluxo', { erro: String(e?.message ?? e) });

    return { estado: 'NAVEGADOR', codigo: 'NAVEGADOR', mensagem: 'O robô da situação cadastral não concluiu.' };
  });
};
