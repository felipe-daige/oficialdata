/** Smoke manual do portal novo; não é provider comercial nem homologa escopo/desfechos. */
import { createHash } from 'node:crypto';
export const CNPJ_PILOTO = '63112970000107';

export function planoPe(documento) {
  const cnpj = String(documento ?? '').replace(/[.\/-]/g, '');
  if (![CNPJ_PILOTO, '44230464000160'].includes(cnpj)) throw Error('Este piloto está limitado aos dois CNPJs autorizados.');
  return { uf: 'PE', documento: cnpj, alvo: cnpj === CNPJ_PILOTO ? 'OficialData/F D D' : 'BRASIL SALOMAO E MATTHES ADVOCACIA',
    operacao: 'Portal de Atendimento → CNPJ → Pesquisar uma vez → capturar PDF original',
    servico_observado: 'IntegracaoSefazCertidao', execute: 'certidaoNegativa',
    tipo: '2', maximo_cliques_pesquisar: 1, custo_externo_previsto_reais: 0,
    solver: false, proxy_pago: false, fallback_pago: false, gate_aberto: false };
}

/** Expressão fixa no browser: usa a sessão existente e nunca retorna credenciais. */
export function portalPe(acao, documento, confirmo = false, raiz = window) {
  if (!['preflight', 'preencher', 'conferir', 'submeter', 'resultado', 'liberar'].includes(acao)) throw Error('ACAO_INVALIDA');
  if (acao !== 'preflight' && (confirmo !== true || !['63112970000107', '44230464000160'].includes(documento)))
    throw Error('AUTORIZACAO_ESPECIFICA_AUSENTE');
  let alvo;
  function achar(w, nivel = 0) {
    if (nivel > 5 || alvo) return;
    try {
      if (w.location.hostname !== 'atendimento.sefaz.pe.gov.br') return;
      if (['resultado', 'liberar'].includes(acao) && w.__oficialdataPeAtoManual?.scope) {
        alvo = { w, scope: w.__oficialdataPeAtoManual.scope }; return;
      }
      const b = w.document.querySelector('button[ng-click="filtrar()"]');
      const scope = b && w.angular?.element(b)?.scope?.();
      const inputs = [...w.document.querySelectorAll('input[ng-model="filtro"]')];
      const input = inputs.find(e => e.getClientRects().length && w.getComputedStyle(e).visibility !== 'hidden');
      if (b?.getClientRects().length && input && typeof scope?.certidaoNegativa === 'function' &&
        /IntegracaoSefazCertidao/.test(Function.prototype.toString.call(scope.certidaoNegativa)) &&
        /certidaoNegativa\s*\(/.test(Function.prototype.toString.call(scope.filtrar))) {
        alvo = { w, b, scope, input }; return;
      }
      for (const f of w.document.querySelectorAll('iframe,frame')) achar(f.contentWindow, nivel + 1);
    } catch { /* Outro frame não autoriza mudar de sessão. */ }
  }
  achar(raiz);
  if (!alvo) throw Error('FORMULARIO_PE_NAO_CONFERIDO');
  const { w, b, scope, input } = alvo;
  if (acao === 'liberar') { if (w.__oficialdataPeAtoManual) w.__oficialdataPeAtoManual.scope = null; return true; }
  const normal = s => String(s ?? '').replace(/[.\/-]/g, '');
  const captcha = [...w.document.querySelectorAll('iframe[src*="captcha" i],input[name*="captcha" i]')]
    .some(e => e.getClientRects().length);
  if (acao === 'preflight') return { tipo_cnpj: String(scope.selectedOption) === '2',
    campo_vazio: !input.value && !scope.filtro, botao_tipo: b.type,
    captcha_ativo: captcha, resultado_anterior: !!scope.result?.base64,
    ato_anterior: !!w.__oficialdataPeAtoManual };
  if (acao === 'resultado') return {
    base64: typeof scope.result?.base64 === 'string' ? scope.result.base64 : null,
    resposta_sem_pdf: scope.showResponse === true && !scope.result?.base64,
    campos_resposta: scope.result && typeof scope.result === 'object' ? Object.keys(scope.result).slice(0, 30) : [],
  };
  if (String(scope.selectedOption) !== '2' || b.type !== 'button' || captcha || b.disabled ||
    scope.result?.base64 || w.__oficialdataPeAtoManual) throw Error('CONTRATO_PE_MUDOU_OU_ATO_ANTERIOR');
  if (acao === 'preencher') {
    if (input.value || scope.filtro) throw Error('CAMPO_JA_PREENCHIDO');
    input.value = documento.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
    input.dispatchEvent(new w.Event('input', { bubbles: true }));
    input.dispatchEvent(new w.Event('change', { bubbles: true }));
    return { preenchido: normal(input.value) === documento };
  }
  const confere = normal(input.value) === documento && normal(scope.filtro) === documento && scope.isValid === true;
  if (!confere) throw Error('DOCUMENTO_OU_VALIDACAO_PE_NAO_CONFERE');
  if (acao === 'conferir') return { conferido: true };
  // Marker fica no browser antes do único clique; ambiguidade não autoriza repetição.
  w.__oficialdataPeAtoManual = { scope };
  b.click();
  return { cliques_pesquisar: 1 };
}

export const expressaoAtoPe = (acao, cnpj, confirmo) =>
  `(${portalPe.toString()})(${JSON.stringify(acao)},${JSON.stringify(cnpj)},${confirmo === true})`;

export function bytesPdfPe(base64) {
  if (typeof base64 !== 'string') throw Error('SEM_PDF_ORIGINAL');
  const texto = base64.replace(/^data:application\/pdf;base64,/i, '').replace(/\s/g, '');
  if (texto.length > 14000000 || !/^[A-Za-z0-9+/]+={0,2}$/.test(texto)) throw Error('PDF_BASE64_INVALIDO');
  const bytes = Buffer.from(texto, 'base64');
  if (bytes.toString('base64').replace(/=+$/, '') !== texto.replace(/=+$/, '') ||
    bytes.subarray(0, 5).toString() !== '%PDF-') throw Error('RESPOSTA_NAO_E_PDF');
  return { bytes, sha256: createHash('sha256').update(bytes).digest('hex') };
}

export async function capturarAtoPe(page, documento, { confirmo = false, marcarInicio,
  timeout = 120000, esperar = ms => new Promise(r => setTimeout(r, ms)) } = {}) {
  if (confirmo !== true) throw Error('Emissão PE exige autorização específica e confirmo=true.');
  const plano = planoPe(documento);
  const avaliar = acao => page.avaliar(expressaoAtoPe(acao, plano.documento, confirmo));
  const preflight = await avaliar('preflight');
  if (!preflight?.tipo_cnpj || !preflight.campo_vazio || preflight.botao_tipo !== 'button' ||
    preflight.captcha_ativo || preflight.resultado_anterior || preflight.ato_anterior)
    throw Error('PREFLIGHT_PE_NAO_CONFERIDO');
  if (!(await avaliar('preencher'))?.preenchido) throw Error('PREENCHIMENTO_PE_NAO_CONFIRMADO');
  await esperar(300);
  if (!(await avaliar('conferir'))?.conferido) throw Error('VALIDACAO_PE_NAO_CONFIRMADA');
  if (typeof marcarInicio !== 'function') throw Error('MARCADOR_EXCLUSIVO_OBRIGATORIO');
  await marcarInicio({ ...plano, instante: new Date().toISOString() });
  try {
    await avaliar('submeter'); // Uma única chamada; erro após início é ambíguo e não repete.
    const limite = Date.now() + timeout;
    do {
      const r = await avaliar('resultado');
      if (r?.base64) return { ...bytesPdfPe(r.base64), cliques_pesquisar: 1,
        campos_resposta: r.campos_resposta, veredito: 'NAO_CLASSIFICADO', gate_aberto: false };
      if (r?.resposta_sem_pdf) throw Error('RESPOSTA_PE_SEM_PDF_SEM_REPETICAO');
      await esperar(1000);
    } while (Date.now() < limite);
    throw Error('RESULTADO_PE_INDETERMINADO_SEM_REPETICAO');
  } finally { await avaliar('liberar').catch(() => undefined); }
}
