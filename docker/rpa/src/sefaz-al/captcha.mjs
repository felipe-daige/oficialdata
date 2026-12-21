/** Classificação de imagem na mesma aba; até 4 tarefas pagas por chamada, sem solver alternativo nem token comprado. */
import { observarEnunciadoAl, pedeArrasteAl, regraGradeAl } from './enunciados.mjs';

const MAXIMO_GIROS_AL = 8;

export async function resolverCaptchaAl(page, { classificar, registrar, limite = 4, driver } = {}) {
  if (typeof classificar !== 'function' || typeof registrar !== 'function' || !Number.isInteger(limite) || limite < 1 || limite > 4) throw Error('ORCAMENTO_AL_INVALIDO');
  const d = driver ?? await import('../hcaptcha-canvas.js');
  // Na troca de rodada da GRADE os ladrilhos entram aos poucos e a heurística de animação do driver
  // dispara (medido no AL em 09/12/2026: rodada 2 estática lida como animada). Relê antes de desistir.
  // Identidade da grade pelo DOM (endereços das 9 imagens): a foto do recorte muda sem o desafio mudar
  // (AL, 09/12/2026: 311 kB → 238 kB na mesma rodada; o SC mediu o mesmo). Vazio = não deu para ler, usa a foto.
  const domGrade = (frame, comExemplo) => typeof frame?.evaluate !== 'function' ? Promise.resolve('') : frame.evaluate(exigeExemplo => {
    const u = [...document.querySelectorAll('.task-grid .task-image')].map(t => getComputedStyle(t.querySelector('.image') ?? t).backgroundImage);
    if (u.length !== 9 || !u.every(x => /imgs\.hcaptcha\.com/.test(x))) return '';
    if (exigeExemplo) {
      // A referência é um recorte de uma tira. Só a URL não identifica a figura exibida.
      const ref = document.querySelector('.challenge-example .image-wrapper');
      if (!ref) return '';
      const estilo = getComputedStyle(ref.querySelector('.image') ?? ref);
      if (!/imgs\.hcaptcha\.com/.test(estilo.backgroundImage)) return '';
      u.push(estilo.backgroundImage, estilo.backgroundPosition, estilo.backgroundSize);
    }
    return u.join('|');
  }, comExemplo).catch(() => '');
  const lerEstavel = async frame => {
    let img = await d.lerRodada(page, frame);
    for (let i = 0; i < 3 && img?.animado === true && img.forma === 'grade'; i++) { await new Promise(r => setTimeout(r, 1500));img = await d.lerRodada(page, frame); }
    return img;
  };
  const tratavel = ({ forma, texto }, original, regra = regraGradeAl(texto)) => {
    if (!texto || pedeArrasteAl(texto)) return false;
    // Só o canvas exige enunciado conhecido. A grade pode ter restrições adicionais.
    if (forma === 'grade') return true;
    if (regra) return false;
    return forma === 'canvas' && Array.isArray(d.ENUNCIADOS_TRATAVEIS)
      && d.ENUNCIADOS_TRATAVEIS.some(e => e.re.test(original))
      && !(d.ENUNCIADO_ADVERSARIO instanceof RegExp && d.ENUNCIADO_ADVERSARIO.test(original));
  };
  let tarefas = 0, custoUsd = 0, custoConhecido = true;
  const resumo = estado => ({ estado, tarefas, custo_usd: custoConhecido ? custoUsd : null, custo_parcial_usd: custoUsd });
  // Quem chama deve reservar a intenção antes de entrar aqui: o callback nativo valida na origem.
  const token = await d.estadoToken(page);
  if (token.estado === 'pronto') return resumo('TOKEN_NATIVO');
  await d.armarCaixa(page);
  while (tarefas < limite) {
    if (tarefas > 0 && (await d.estadoToken(page)).estado !== 'pendente') return resumo('TOKEN_NATIVO');
    const frame = d.quadroDesafio(page);if (!frame) return resumo('DESAFIO_A_CONFERIR');
    // Girar é de graça, classificar é pago. Recarrega até cair em grade (validada antes da reserva)
    // ou num CANVAS do censo do driver (TJPA). Medido no AL em 09/12/2026: o recarregar alterna canvas e
    // grade, e o `girarAteTratavel` do driver, cujo censo é só de canvas, passava pela grade sem parar.
    // Esgotados os giros sem nada tratável, não paga: a próxima sessão sorteia outro desafio de graça.
    // Só a última sequência recusada vai para CLASSIFICACAO_SESSAO (cifrado).
    const recusas = [];
    const desistir = () => ({ ...resumo('ENUNCIADO_NAO_TRATAVEL'), enunciados_recusados: recusas });
    if (typeof d.formaDoDesafio === 'function' && typeof d.recarregarDesafio === 'function') {
      for (let giro = 0; ; giro++) {
        const forma = await d.formaDoDesafio(frame).catch(() => null);
        if (forma !== 'canvas') break;
        const texto = await d.enunciadoDe(frame).catch(() => '');
        const leitura = observarEnunciadoAl(forma, texto);
        if (tratavel(leitura, texto)) break;
        recusas.push(leitura);
        if (giro >= MAXIMO_GIROS_AL || !await d.recarregarDesafio(page, frame).catch(() => false)) return desistir();
      }
    }
    let imagem;
    try { imagem = await lerEstavel(frame); } catch (e) {
      // Canvas apagado depois de recusa é desafio fechado: rodada nova pelo recarregar do widget, sem custo.
      if ((await d.estadoToken(page)).estado !== 'pendente') return resumo('TOKEN_NATIVO');
      if (typeof d.recarregarDesafio !== 'function' || !await d.recarregarDesafio(page, frame)) throw e;
      imagem = await lerEstavel(frame);
    }
    const instrucao = await d.enunciadoDe(frame).catch(() => '');
    if (!['canvas', 'grade'].includes(imagem.forma)) return resumo('FORMA_NAO_HOMOLOGADA');
    if (imagem.animado === true) return resumo('IMAGEM_ANIMADA_NAO_HOMOLOGADA');
    // A imagem pode ter mudado desde o giro, inclusive na recuperação de uma leitura que falhou.
    const leitura = observarEnunciadoAl(imagem.forma, instrucao);
    const regra = regraGradeAl(leitura.texto);
    const exigeExemplo = regra === 'EXIGE_EXEMPLO';
    const temExemplo = typeof imagem.referencia === 'string' && imagem.referencia.trim().length > 0;
    if (!tratavel(leitura, instrucao, regra) || (exigeExemplo && !temExemplo)) {
      recusas.push(leitura);
      return desistir();
    }
    const domAntes = imagem.forma === 'grade' ? await domGrade(frame, exigeExemplo) : '';
    imagem.enunciado = instrucao;
    const maximoCliques = regra === 'ITEM_UNICO' || /[íi]cone que [ée] diferente/i.test(instrucao) ? 1 : null;
    // Reserva e imagem pareadas são persistidas antes da criação da tarefa paga.
    const numero = ++tarefas;await registrar('RESERVA_CLASSIFICACAO', { numero, forma: imagem.forma, instrucao, imagem: imagem.imagem, referencia: imagem.referencia ?? null, caixa: imagem.caixa ?? null, animado: imagem.animado === true, assinatura: imagem.assinatura, maximo_cliques: maximoCliques });
    const r = await classificar({ tipo: imagem.forma === 'grade' ? 'GridTask' : 'CoordinatesTask',
      imagem: imagem.imagem, instrucao, referencia: imagem.referencia ?? null, linhas: imagem.linhas, colunas: imagem.colunas, maximo_cliques: maximoCliques });
    await registrar('RETORNO_CLASSIFICACAO', { numero, ...r });
    if (typeof r?.custo_usd === 'string' && /^\d+(?:\.\d+)?$/.test(r.custo_usd)) custoUsd += Number(r.custo_usd);else custoConhecido = false;
    if (!Array.isArray(r?.resposta)) return resumo('CLASSIFICACAO_SEM_SOLUCAO');
    if (r.resposta.length < 1 || (maximoCliques && r.resposta.length > maximoCliques)) return resumo('CLASSIFICACAO_FORA_DO_ENUNCIADO');
    if (imagem.forma === 'grade') {
      // Validar o conjunto antes do primeiro clique evita respostas parciais ou duplicadas.
      const indices = r.resposta;
      if (indices.some(n => !['string', 'number'].includes(typeof n) || !/^[1-9]$/.test(n))
        || new Set(indices.map(Number)).size !== indices.length) return resumo('CLASSIFICACAO_FORA_DO_ENUNCIADO');
    }
    // O OCR/classificador pago não pode devolver pontos para outra imagem da mesma aba.
    let mudou, atual = null;const enunciadoAtual = await d.enunciadoDe(frame);
    if (domAntes) mudou = domAntes !== await domGrade(frame, exigeExemplo) || instrucao !== enunciadoAtual;
    else {
      atual = await lerEstavel(frame);
      mudou = imagem.assinatura !== atual.assinatura || imagem.imagem !== atual.imagem
        || imagem.forma !== atual.forma || JSON.stringify(imagem.caixa) !== JSON.stringify(atual.caixa)
        || (exigeExemplo && imagem.referencia !== atual.referencia)
        || instrucao !== enunciadoAtual || atual.animado === true;
    }
    await registrar('PAREAMENTO_ANTES_RESPOSTA', { numero, mudou, criterio: domAntes ? 'DOM_GRADE' : 'FOTO', assinatura_antes: imagem.assinatura,
      assinatura_depois: atual?.assinatura ?? null, caixa_antes: imagem.caixa, caixa_depois: atual?.caixa ?? null });
    if (mudou) return resumo('IMAGEM_MUDOU_SEM_RESPOSTA');
    const nativo = await d.responderDesafio(page, frame, imagem, r.resposta);
    const erroVisivel = nativo.estado !== 'TOKEN' && typeof frame.evaluate === 'function' ? await frame.evaluate(() => {
      const e = document.querySelector('.display-error');if (!e) return false;
      for (let a = e; a; a = a.parentElement) { const s = getComputedStyle(a);if (s.display === 'none' || s.visibility === 'hidden' || Number(s.opacity) <= 0.1) return false; }
      const r = e.getBoundingClientRect();return r.width > 0 && r.height > 0;
    }).catch(() => false) : false;
    await registrar('RETORNO_NATIVO', { numero, estado: nativo.estado, erro_visivel: erroVisivel,
      ...(nativo.estado === 'TOKEN' ? {} : { texto_desafio: typeof frame.evaluate === 'function' ? await frame.evaluate(() => document.body.innerText.slice(0, 2000)).catch(() => null) : null,
        tela: typeof page.screenshot === 'function' ? await page.screenshot().then(b => Buffer.from(b).toString('base64')).catch(() => null) : null }) });
    if (nativo.estado === 'TOKEN') return resumo('TOKEN_NATIVO');
    if (erroVisivel || nativo.estado === 'RECUSADO') {
      // Resposta errada: com orçamento sobrando, pede rodada nova de graça em vez de perder o portão.
      if (tarefas < limite && typeof d.recarregarDesafio === 'function' && await d.recarregarDesafio(page, frame)) continue;
      return resumo('DESAFIO_RECUSADO');
    }
    if (nativo.estado !== 'OUTRA_RODADA') return resumo('DESAFIO_RECUSADO_OU_INDETERMINADO');
  }
  return resumo('ORCAMENTO_ESGOTADO_SEM_REPETICAO');
}
