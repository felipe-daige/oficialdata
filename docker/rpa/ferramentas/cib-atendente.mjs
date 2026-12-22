/**
 * Atendente do CIB do imóvel (Cadastro Imobiliário Brasileiro, o "CPF do imóvel") pela tela da Receita
 * "Consultar e Gerir Imóveis" (Sinter), num Chrome só dele (display :98, e-CNPJ).
 *
 * Por que existe (22/12/2026, docs/provedores/receita-federal/cib.md): a API do Sinter (SERPRO) é só para
 * prefeitura e cartório conveniados, e nenhum revendedor tem o CIB urbano. A tela da Receita é gratuita,
 * exige gov.br Prata/Ouro (o e-CNPJ serve) e põe um hCaptcha no login do PORTAL, mesmo com o gov.br vivo.
 * Depois do login a própria tela chama uma API JSON da mesma origem com um Bearer que só vive na memória
 * da aba. Por isso a consulta acontece DENTRO da aba logada, com os cabeçalhos que a tela usa, e o token
 * nunca sai do Chrome.
 *
 * Roda DENTRO do `rpa-1` sem estar na imagem, como o atendente do MTE: `cib-atendente.sh` copia este
 * arquivo para `/estado/cib-atendente/atendente.mjs` e o sobe com `docker exec -d`.
 *
 * Contrato de arquivo (o Laravel é o outro lado, `App\Services\Consultas\Cib\CibConsultaService`), raiz
 * `/dados/app/private/rpa/cib/` (= `storage/app/private/rpa/cib/`), escrita atômica tmp + rename:
 *   pedidos/<id>.json   {id, cib?, municipio?, uf?, inscricao?, criado_em}
 *   respostas/<id>.json {id, status, imovel?, municipio_ibge?, mensagem, consultado_em}
 *   status.json         batimento a cada 30 s: {ts, sessao, atendidos, logins_hoje, consultas_hora}
 * `status`: sucesso · nao_encontrado · cidade_sem_cib · indisponivel · erro.
 * `sessao`: ATIVA · EXPIRADA · SEM_CONEXAO. EXPIRADA é o repouso: o login só acontece quando chega pedido.
 */

/** Chaves de `imovel/urbano/{cib}` que o Laravel recebe. O resto (lote, bice, flags internas) fica aqui. */
const CHAVES_IMOVEL = [
  'cib', 'ibge', 'inscricaoImobiliaria', 'situacaoCadastral', 'areaTerreno', 'areaConstruida', 'areaPrivativa',
  'areaComum', 'fracaoIdeal', 'tipoImovel', 'tipologiaArquitetonica', 'anoConstrucao', 'tipoLogradouro',
  'nomeLogradouro', 'numeroImovel', 'complementoEndereco', 'bairro', 'municipio', 'uf', 'cep',
];

/**
 * CIB sem máscara (7 alfanuméricos + dígito), ou `null`. O dígito NÃO é conferido aqui: o algoritmo não
 * é publicado, e quem diz se o CIB existe é a origem.
 */
export const normalizarCib = (s) => {
  const v = String(s ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  return v.length === 8 ? v : null;
};

export const formatarCib = (s) => {
  const v = normalizarCib(s);
  return v === null ? String(s ?? '') : `${v.slice(0, 7)}-${v.slice(7)}`;
};

/** O carnê traz `1721285-3`; a origem, `17212853`. Compara-se só letra e número. */
export const normalizarInscricao = (s) => String(s ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');

const semAcento = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();

/** Pedido que não passa daqui nunca chega à origem. Devolve o pedido normalizado ou `{erro}`. */
export const validarPedido = (p) => {
  const id = String(p?.id ?? '');
  if (!/^[A-Za-z0-9-]{8,64}$/.test(id)) return { erro: 'id inválido' };
  const cib = normalizarCib(p?.cib);
  if (cib !== null) return { id, cib };
  const municipio = String(p?.municipio ?? '').replace(/\s+/g, ' ').trim();
  const uf = String(p?.uf ?? '').trim().toUpperCase();
  const inscricao = normalizarInscricao(p?.inscricao);
  if (municipio === '' || !/^[A-Z]{2}$/.test(uf) || inscricao.length < 1 || inscricao.length > 40) {
    return { erro: 'informe o CIB ou a cidade, a UF e a inscrição do IPTU' };
  }
  return { id, municipio, uf, inscricao: String(p.inscricao).trim() };
};

/**
 * A cidade do pedido na lista de `urbano/municipio/{nome}`. Há nomes repetidos entre estados (Bom Jesus
 * existe em cinco): a UF decide, e o nome precisa ser IGUAL sem acento nem caixa, nunca "contém".
 */
export const escolherMunicipio = (lista, nome, uf) => {
  const alvo = semAcento(nome);
  const sigla = String(uf ?? '').trim().toUpperCase();
  return (Array.isArray(lista) ? lista : []).find((m) => String(m?.siglaUf ?? '').toUpperCase() === sigla && semAcento(m?.nome) === alvo) ?? null;
};

/**
 * A inscrição do pedido na lista de `urbano/inscricao/{ibge}/{prefixo}`. A lista é de autocompletar: `100`
 * devolve `1000` e `10001`. Só vale a inscrição igual, senão o cliente recebe o imóvel do vizinho.
 */
export const escolherInscricao = (lista, inscricao) => {
  const alvo = normalizarInscricao(inscricao);
  if (alvo === '') return null;
  return (Array.isArray(lista) ? lista : []).find((i) => normalizarInscricao(i?.inscricao) === alvo && normalizarCib(i?.cib) !== null) ?? null;
};

/** O cadastro de `imovel/urbano/{cib}` só com as chaves do contrato; `null` quando não veio cadastro. */
export const interpretarImovel = (json) => {
  if (!json || typeof json !== 'object' || normalizarCib(json.cib) === null) return null;
  const imovel = Object.fromEntries(CHAVES_IMOVEL.filter((k) => k in json).map((k) => [k, json[k]]));
  return { situacao: String(json.situacaoCadastral ?? ''), imovel };
};

/** `true` quando ainda cabe uma consulta na última hora. */
export const freioConsultas = (livro, agora, { porHora = 120 } = {}) =>
  (Array.isArray(livro) ? livro : []).filter((t) => agora - t < 3_600_000).length < porHora;
