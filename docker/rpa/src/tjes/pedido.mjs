/**
 * Contrato do pedido de certidão do TJES e leitura do que a origem devolve.
 *
 * Tudo aqui é PURO: nenhuma rede, nenhum navegador. É o que permite travar por teste a parte que
 * mais erra na mão — o par natureza × instância, que a origem não valida de forma legível (ela
 * aceita e emite OUTRA certidão).
 *
 * Contrato medido em 2026-11-05 (`docs/provedores/tjes/README.md`):
 * - `rbPessoa` radio (`F`/`J`), `edCpf`/`edPrimeiroNome`/`edMae`/`edPai` para PF,
 *   `edCnpj`/`edRazaoSocial` para PJ;
 * - `cbInstancia` = `1` (Fóruns) ou `2` (Tribunal);
 * - 🔴 o POST leva os HIDDEN `cbNatureza` + `cbNaturezaAux`. Os selects visíveis
 *   (`#cbNatureza1`/`#cbNatureza2`) só têm `id` e vivem em `div` com `display:none`.
 */

/** 1ª instância (Fóruns). `99` é o que cobre cinco naturezas numa emissão só. */
export const NATUREZAS_1G = Object.freeze({
  99: 'Todas exceto família',
  1: 'Cível',
  5: 'Criminal',
  6: 'Auditoria Militar',
  98: 'Execuções Fiscais',
  3: 'Família',
  11: 'Recuperação Judicial e Extrajudicial',
});

/** 2ª instância (Tribunal). Não existe "todas" aqui — são duas emissões. */
export const NATUREZAS_2G = Object.freeze({ 1: 'Cível', 5: 'Criminal' });

const soDigitos = (v) => String(v ?? '').replace(/\D/g, '');

/**
 * Normaliza e recusa o que a origem recusaria, antes de abrir navegador e gastar banda.
 * Devolve `null` em pedido inválido — quem responde `422` é o servidor.
 */
export const validarPedido = (p) => {
  if (!p || typeof p !== 'object') return null;

  const instancia = String(p.instancia ?? '1');
  if (instancia !== '1' && instancia !== '2') return null;

  const tabela = instancia === '1' ? NATUREZAS_1G : NATUREZAS_2G;
  const natureza = String(soDigitos(p.natureza));
  if (!natureza || !(natureza in tabela)) return null;

  const pessoa = String(p.pessoa ?? '').toUpperCase() === 'PF' ? 'PF' : 'PJ';
  const documento = soDigitos(p.documento);
  if (pessoa === 'PF' ? documento.length !== 11 : documento.length !== 14) return null;

  const nome = String(p.nome ?? '').trim().replace(/\s+/g, ' ');
  if (nome === '') return null;

  if (pessoa === 'PJ') {
    return { pessoa, documento, razaoSocial: nome, instancia, natureza, naturezaAux: tabela[natureza] };
  }

  // 🔴 O campo da origem é "Primeiro Nome", não o nome completo: mandar tudo faz a origem recusar
  // por divergência de cadastro. O nome da mãe é OBRIGATÓRIO lá; o do pai, não.
  const mae = String(p.nome_mae ?? '').trim().replace(/\s+/g, ' ');
  if (mae === '') return null;

  return {
    pessoa,
    documento,
    primeiroNome: nome.split(' ')[0],
    nome,
    mae,
    pai: String(p.nome_pai ?? '').trim().replace(/\s+/g, ' ') || null,
    instancia,
    natureza,
    naturezaAux: tabela[natureza],
  };
};

/**
 * Lê o que importa do texto da certidão.
 *
 * 🔴 Veredito aqui é só o que ESTÁ ESCRITO. Ausência de "NADA CONSTA" não vira "consta": devolve
 * `null` e o Laravel resolve para INDETERMINADO — mesma regra do MPSP e das certidões de tribunal.
 */
export const extrairCertidao = (texto) => {
  const t = String(texto ?? '').replace(/\s+/g, ' ').trim();

  const numero = (t.match(/N[ºo°]?\s*da\s*Certid[ãa]o\s*\*?\s*(\d{6,})/i) ?? [])[1] ?? null;
  const emissao = (t.match(/Data de Expedi[çc][ãa]o\s*(\d{2}\/\d{2}\/\d{4})/i) ?? [])[1] ?? null;
  const validadeDias = Number((t.match(/Validade\s*(\d{1,3})\s*DIAS/i) ?? [])[1] ?? 0) || null;
  const validadeAte = (t.match(/V[áa]lida at[ée]\s*(\d{2}\/\d{2}\/\d{4})/i) ?? [])[1] ?? null;

  return {
    numero,
    nada_consta: /NADA CONSTA/i.test(t) ? true : null,
    emitida_em: emissao ? emissao.split('/').reverse().join('-') : null,
    validade_dias: validadeDias,
    validade_ate: validadeAte ? validadeAte.split('/').reverse().join('-') : null,
  };
};

/**
 * O TJES **confere os dados contra o cadastro** antes de emitir, e devolve o próprio formulário com
 * a frase do motivo. Medido em 2026-11-05 com o CPF do dono: *"O nome da mãe informado não
 * corresponde ao cadastro. Verifique a grafia e tente novamente."*
 *
 * 🔴 Isso NÃO é instabilidade: repetir com o mesmo dado falha para sempre. Devolver `retry` aqui
 * faria o motor insistir numa recusa definitiva e esconderia do cliente o que ele precisa corrigir.
 *
 * @returns {{codigo: string, mensagem: string}|null} `null` quando a tela não traz recusa conhecida.
 */
export const classificarRecusa = (texto) => {
  const t = String(texto ?? '').replace(/\s+/g, ' ').trim();

  const frase = (t.match(/(O (?:nome|CPF|CNPJ)[^.]{0,120}n[ãa]o (?:corresponde|confere|foi encontrado)[^.]{0,120}\.)/i) ?? [])[1] ?? null;
  if (frase) {
    return { codigo: 'CADASTRO_DIVERGENTE', mensagem: frase };
  }

  if (/preencha|obrigat[óo]ri[ao]|inv[áa]lid[ao]/i.test(t)) {
    return { codigo: 'ENTRADA_RECUSADA', mensagem: 'O TJES recusou os dados informados no formulário.' };
  }

  return null;
};
