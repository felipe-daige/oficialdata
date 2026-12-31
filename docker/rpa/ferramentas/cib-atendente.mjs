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
 *   status.json         batimento a cada 30 s: {ts, sessao, atendidos, logins_hoje, consultas_hora, ecib}
 * `ecib` é a última sonda do PDF oficial (e-CIB): {ts, ok, status, bytes?, mensagem?}. A amostra que vier fica em
 * `/estado/cib-atendente/ecib-amostra.pdf`.
 * `status`: sucesso · nao_encontrado · cidade_sem_cib · indisponivel · erro.
 * `sessao`: ATIVA · EXPIRADA · SEM_CONEXAO. EXPIRADA é o repouso: o login só acontece quando chega pedido.
 *
 * Segunda fila, na MESMA sessão (22/12/2026): certidões de regularidade fiscal da Receita (CND de PJ e PF, obra,
 * imóvel rural), por `rfb-certidoes.mjs`, numa aba própria (`aba-certidoes.json`). A porta da tela de certidões
 * recusa Chrome limpo com `023` e aceita este Chrome logado no portal; por isso mora aqui, onde a sessão já é
 * mantida viva e relogada. Raiz `/dados/app/private/rpa/rfb-certidoes/` (o Laravel é
 * `App\Services\Consultas\Rfb\CertidoesFila`):
 *   pedidos/<id>.json   {id, tipo: PJ|PF|OBRA|ITR, ni, nascimento?, afericao?, criado_em}
 *   respostas/<id>.json {id, estado: SUCESSO|FALHA, pdf?, via?, nome?, certidao?, codigo?, mensagem?, tentativas, consultado_em}
 *   status.json         o mesmo batimento.
 */

import { appendFile, mkdir, readdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

const URL_SERVICO_ATENDENTE = 'https://servicos.receitafederal.gov.br/servico/consultar-gerir-imoveis/';
const BASE_API = `${URL_SERVICO_ATENDENTE}api/`;
/** Sair do portal: a sessão cai (tempoSessaoRestante 0) e o próximo login é o pago, com captcha (medido em 23/12/2026). */
const URL_SAIR_PORTAL = 'https://servicos.receitafederal.gov.br/login/logout';
/**
 * Portal vivo e a tela sem token por mais que isto: sai e entra de novo. Em 22/12/2026 a tela ficou sem token uma vez e
 * voltou sozinha no ciclo seguinte; em 23/12/2026 o Sinter passou a dar 403 com o portal vivo e só voltou com saída e
 * login pago (R$ 0,06). Cinco minutos separam um caso do outro sem gastar login à toa.
 */
export const PRESO_RELOGAR_MS = 5 * 60_000;
/** Preso desde `presoDesde` há tempo bastante para sair e entrar de novo. */
export const deveRelogar = (presoDesde, agora) => presoDesde !== null && agora - presoDesde >= PRESO_RELOGAR_MS;
/** Rota protegida que faz a tela chamar a própria API com o token (a `#/meus-imoveis` não existe e voltava ao login). */
const ROTA_TOKEN = '#/gerenciar-credenciais';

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

// O job informa o prazo absoluto da fila. Chamadas síncronas antigas continuam esperando 150 s.
export const pedidoCibExpirado = (pedido, modificado, agora = Date.now()) => {
  const prazo = Date.parse(pedido?.expira_em);
  return Number.isFinite(prazo) ? agora >= prazo : agora - modificado > 145_000;
};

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

/**
 * Imóvel rural (25/12/2026): o CIB unificou o NIRF, e `cib/{cib}` traz o `cdIncra` (código do imóvel no SNCR, o
 * número do CCIR). O cadastro vem de `imovel/rural/cib/{cib}`, a mesma rota que a tela usa (`getImovelRuralByCnir`):
 * Receita e Incra juntos, sem o dono. Sai no envelope `imovel`, marcado `tipoCadastro: 'rural'`.
 */
export const interpretarRural = (json, cib) => {
  if (!json || typeof json !== 'object' || !json.incra) return null;
  const num = (v) => (v === null || v === undefined || v === '' || Number.isNaN(Number(v)) ? null : Number(v));
  const municipios = (Array.isArray(json.municipios) ? json.municipios : []).map((m) => ({ ibge: m?.ibge ?? null, descricao: String(m?.descricao ?? ''), sede: m?.sede === true }));
  const sede = municipios.find((m) => m.sede) ?? municipios[0] ?? null;
  const [nomeSede, ufSede] = String(sede?.descricao ?? '').split(/-(?=[A-Z]{2}$)/);
  const snci = json.snci && typeof json.snci === 'object' ? json.snci : null;
  return {
    situacao: String(json.situacao ?? ''),
    imovel: {
      tipoCadastro: 'rural', cib: normalizarCib(cib), codigoIncra: String(json.incra), denominacao: json.denominacao ?? null,
      localizacao: json.localizacao ?? null, areaTotalHa: num(json.areaTotal), situacaoCadastral: json.situacao ?? null,
      municipio: nomeSede || null, uf: ufSede || null, ibge: sede?.ibge ?? null, municipios,
      parcelas: Array.isArray(json.parcelas) ? json.parcelas.length : 0, temGeo: json.temGeo === true,
      certificacao: snci ? { status: snci.status ?? null, dataAprovacao: snci.dataAprovacao ?? null, areaHa: num(snci.area) } : null,
    },
  };
};

/** `true` quando ainda cabe uma consulta na última hora. */
export const freioConsultas = (livro, agora, { porHora = 120 } = {}) =>
  (Array.isArray(livro) ? livro : []).filter((t) => agora - t < 3_600_000).length < porHora;

/** 401/403, ou a aba sem os cabeçalhos da tela: a sessão do portal (ou o Bearer da aba) caiu. */
export class SessaoCaiu extends Error {}

/**
 * Espião instalado em todo documento novo da NOSSA aba (`aoAbrirDocumento`), antes dos scripts da tela:
 * guarda em `window.__cibCab` os três cabeçalhos que a tela manda à própria API. O Bearer fica na aba;
 * o atendente só pergunta se ele existe e usa a aba para chamar.
 */
export const JS_ESPIAO = `(()=>{if(window.__cibEspiao)return;window.__cibEspiao=1;const nomes={"authorization":"Authorization","x-client-host":"X-Client-Host","x-id-client-name":"X-ID-CLIENT-NAME"};const guardar=(u,k,v)=>{const n=nomes[String(k).toLowerCase()];if(!n||String(u).indexOf("/consultar-gerir-imoveis/api/")<0)return;window.__cibCab=Object.assign(window.__cibCab||{},{[n]:v});};const o=XMLHttpRequest.prototype.open,s=XMLHttpRequest.prototype.setRequestHeader;XMLHttpRequest.prototype.open=function(m,u){this.__cibUrl=u;return o.apply(this,arguments)};XMLHttpRequest.prototype.setRequestHeader=function(k,v){try{guardar(this.__cibUrl,k,v)}catch(e){}return s.apply(this,arguments)};const f=window.fetch;if(f)window.fetch=function(i,init){try{const u=typeof i==="string"?i:(i&&i.url);new Headers((init&&init.headers)||(i&&i.headers)||{}).forEach((v,k)=>guardar(u,k,v))}catch(e){}return f.apply(this,arguments)};})()`;

/**
 * Os três cabeçalhos já vistos nesta aba, com o Bearer valendo por mais `margemSeg`? O Bearer é um JWT de 1 h
 * emitido no login interno (medido em 22/12/2026); vencido, a API recusa. Só a resposta sim/não sai do navegador.
 */
export const jsTemCabecalhos = (margemSeg = 120) => `(()=>{const c=window.__cibCab;if(!(c&&c.Authorization&&c["X-Client-Host"]&&c["X-ID-CLIENT-NAME"]))return false;try{const p=String(c.Authorization).replace(/^Bearer\\s+/i,"").split(".")[1];const exp=JSON.parse(atob(p.replace(/-/g,"+").replace(/_/g,"/"))).exp;if(exp&&exp*1000-Date.now()<${Number(margemSeg)}*1000)return false}catch(e){}return true})()`;
export const JS_TEM_CABECALHOS = jsTemCabecalhos(120);

/** GET na API da tela, dentro da aba, com os cabeçalhos dela. Devolve status e corpo, nunca o cabeçalho. */
// A primeira chamada depois de um tempo parado levou 22 s (medido em 22/12/2026; as seguintes, 0,2 s): o fetch
// desiste em 45 s, abaixo do teto CDP do atendente (60 s), e volta como `TEMPO_ESGOTADO`.
export const ESPERA_API_MS = 45_000;
export const jsChamar = (caminho) => `(async()=>{const c=window.__cibCab||{};if(!c.Authorization)return {status:0,corpo:"SEM_CABECALHOS"};const a=new AbortController();const t=setTimeout(()=>a.abort(),${ESPERA_API_MS});try{const r=await fetch(${JSON.stringify(BASE_API + caminho)},{credentials:"include",signal:a.signal,headers:Object.assign({Accept:"application/json, text/plain, */*"},c)});return {status:r.status,corpo:await r.text()}}catch(e){return {status:0,corpo:"TEMPO_ESGOTADO"}}finally{clearTimeout(t)}})()`;

/** 500 com a mensagem que a própria tela trata como sessão inválida (interceptor `isSessaoInvalida` do app). */
export const sessaoInvalida = (r) => r?.status >= 500 && /Required request header 'Authorization'|Acesso Inv.lido|Token/i.test(String(r?.corpo ?? ''));
const semResposta = (r) => r?.status >= 500 || r?.corpo === 'TEMPO_ESGOTADO';

const lerJson = (r) => { try { return JSON.parse(String(r?.corpo ?? '')); } catch { return null; } };
const enc = (s) => encodeURIComponent(String(s));

/**
 * Uma consulta: CIB direto (`cib/{cib}` e `imovel/urbano/{cib}`) ou cidade + inscrição (`urbano/municipio`,
 * `urbano/inscricao`, `imovel/urbano`). `intervaloMs` entre chamadas, uma repetição em 5xx.
 * Lança `SessaoCaiu`; o resto vira resposta do contrato.
 */
export const consultar = async ({ chamar, pedido, dormir = (ms) => new Promise((r) => setTimeout(r, ms)), intervaloMs = 2000 }) => {
  let primeira = true;
  const pedir = async (caminho) => {
    for (let tentativa = 1; ; tentativa++) {
      if (!primeira) await dormir(intervaloMs);
      primeira = false;
      const r = await chamar(caminho);
      if ([401, 403].includes(r?.status) || r?.corpo === 'SEM_CABECALHOS' || sessaoInvalida(r)) throw new SessaoCaiu(`HTTP ${r?.status} em ${caminho.split('/')[0]}`);
      if (semResposta(r) && tentativa < 2) continue;
      return r;
    }
  };
  const erro5xx = (r) => ({ status: 'erro', mensagem: r.corpo === 'TEMPO_ESGOTADO' ? 'A Receita não respondeu a tempo.' : `A Receita respondeu erro (HTTP ${r.status}).` });
  const vazio = (j) => j === null || (Array.isArray(j) && j.length === 0) || (typeof j === 'object' && Object.keys(j).length === 0);

  const lerImovel = async (cib, extra = {}) => {
    const r = await pedir(`imovel/urbano/${cib}`);
    if (semResposta(r)) return erro5xx(r);
    const lido = r.status === 200 ? interpretarImovel(lerJson(r)) : null;
    if (!lido) return { status: 'nao_encontrado', mensagem: 'O CIB existe, mas a Receita não devolveu cadastro de imóvel urbano para ele.', ...extra };
    return { status: 'sucesso', imovel: lido.imovel, mensagem: null, ...extra };
  };

  if (pedido.cib) {
    const r = await pedir(`cib/${pedido.cib}`);
    if (semResposta(r)) return erro5xx(r);
    const achado = lerJson(r);
    if (r.status !== 200 || vazio(achado)) return { status: 'nao_encontrado', mensagem: 'A Receita não tem imóvel com este CIB.' };
    if (achado?.cdIncra) {
      const rr = await pedir(`imovel/rural/cib/${pedido.cib}`);
      if (semResposta(rr)) return erro5xx(rr);
      const lido = rr.status === 200 ? interpretarRural(lerJson(rr), pedido.cib) : null;
      if (!lido) return { status: 'nao_encontrado', mensagem: 'O CIB é de imóvel rural, mas a Receita não devolveu o cadastro dele.' };
      return { status: 'sucesso', imovel: lido.imovel, mensagem: null };
    }
    return lerImovel(pedido.cib);
  }

  const rm = await pedir(`urbano/municipio/${enc(pedido.municipio)}`);
  if (semResposta(rm)) return erro5xx(rm);
  const jm = lerJson(rm);
  const municipio = escolherMunicipio(Array.isArray(jm) ? jm : jm?.list, pedido.municipio, pedido.uf);
  if (!municipio) return { status: 'cidade_sem_cib', mensagem: `A prefeitura de ${pedido.municipio}/${pedido.uf} ainda não enviou imóveis ao CIB.` };

  const ri = await pedir(`urbano/inscricao/${municipio.codigoIbge}/${enc(normalizarInscricao(pedido.inscricao))}`);
  if (semResposta(ri)) return erro5xx(ri);
  const ji = lerJson(ri);
  const achada = escolherInscricao(Array.isArray(ji) ? ji : ji?.list, pedido.inscricao);
  if (!achada) {
    return { status: 'nao_encontrado', municipio_ibge: municipio.codigoIbge,
      mensagem: 'Não há CIB para esta inscrição. A prefeitura pode ainda não ter enviado o imóvel, ou a inscrição está diferente da do carnê.' };
  }
  return lerImovel(normalizarCib(achada.cib), { municipio_ibge: municipio.codigoIbge });
};

/**
 * Um pedido do começo ao fim: freio por hora, sessão garantida (`garantir(forcar)` loga se preciso),
 * consulta e, se a sessão cair no meio, UM relogin forçado e uma repetição. Nunca devolve "não encontrado"
 * por falta de sessão: isso é `indisponivel`, sem cobrança do lado do Laravel.
 */
export const atender = async ({ pedido, garantir, chamar, livro, agora = () => Date.now(), porHora = 120, dormir, intervaloMs }) => {
  const fora = (mensagem) => ({ status: 'indisponivel', mensagem });
  if (!freioConsultas(livro, agora(), { porHora })) return fora('O limite de consultas do CIB por hora foi atingido.');
  livro.push(agora());
  for (let volta = 1; volta <= 2; volta++) {
    const g = await garantir(volta > 1);
    if (!g?.ok) return fora(`Sem sessão na Receita (${g?.mensagem ?? 'login recusado'}).`);
    try { return await consultar({ chamar, pedido, dormir, intervaloMs }); } catch (e) {
      if (!(e instanceof SessaoCaiu)) throw e;
    }
  }
  return fora('A sessão da Receita caiu de novo durante a consulta.');
};

/** Chamada leve da API da tela que renova a sessão do portal (de ~3475 s para 3600 s, medido em 22/12/2026). */
export const CAMINHO_MANTER = 'urbano/municipio/Dourados';
/** Intervalo do mantém-viva: a sessão do portal dura 1 h sem atividade. */
export const MANTER_MS = 15 * 60_000;
/** O Bearer é renovado (login interno, de graça) quando falta menos que isto para vencer. */
export const MANTER_MARGEM_TOKEN_SEG = 20 * 60;

/**
 * Mantém a sessão viva entre pedidos (Felipe, 22/12/2026: "não deixa a conexão cair e, se cair, relogin automático").
 * Bearer perto de vencer ou ausente: `garantir(true)` (documento novo e login interno, de graça; login pago só se o
 * portal caiu, e sob o freio de 10 min, 12/dia e R$ 20/mês). Bearer bom: uma chamada leve renova o portal; se ela
 * disser sessão caída, mesmo `garantir(true)`. Sem resposta a tempo não reloga: é a Receita lenta, não a sessão.
 */
export const manterViva = async ({ page, temCom, chamar, garantir }) => {
  if (!await temCom(page, MANTER_MARGEM_TOKEN_SEG)) {
    const g = await garantir(true);
    return { ok: Boolean(g?.ok), acao: 'token', ...(g?.mensagem ? { mensagem: g.mensagem } : {}) };
  }
  const r = await chamar(CAMINHO_MANTER);
  if (r?.status === 200) return { ok: true, acao: 'renovou' };
  if (r?.corpo === 'TEMPO_ESGOTADO') return { ok: false, acao: 'sem_resposta', mensagem: 'a Receita não respondeu a tempo' };
  const g = await garantir(true);
  return { ok: Boolean(g?.ok), acao: 'relogin', ...(g?.mensagem ? { mensagem: g.mensagem } : { mensagem: `HTTP ${r?.status}` }) };
};

/**
 * e-CIB, o PDF oficial do CIB (`cib/ecib_urbano/{cib}`). Em 22/12/2026 a Receita devolvia 500 "Ocorreu um erro
 * inesperado!" mesmo com todos os cabeçalhos da tela. Uma sonda por dia diz quando voltar, para a Ficha e a API
 * entregarem o PDF da fonte (Felipe: "sempre quis entregar o PDF oficial da fonte"). Só roda logo depois de um
 * mantém-viva bom e nunca pede login: sem sessão, a sonda espera o dia seguinte.
 */
export const SONDA_ECIB_MS = 24 * 3_600_000;
/** CIB já provado (Rio de Janeiro, 22/12/2026); `CIB_SONDA_ECIB` troca sem deploy. */
export const CIB_SONDA_ECIB = 'VQ9GCFQ1';
/** Teto da amostra: PDF maior que isto não volta do navegador (o e-CIB esperado tem poucas páginas). */
export const ECIB_MAX_BYTES = 4 * 1024 * 1024;

/** Baixa o e-CIB dentro da aba logada. Devolve o começo do corpo quando não é PDF; o token nunca sai do Chrome. */
export const jsBaixarEcib = (cib) => `(async()=>{const c=window.__cibCab||{};if(!c.Authorization)return {status:0,corpo:"SEM_CABECALHOS"};const a=new AbortController();const t=setTimeout(()=>a.abort(),${ESPERA_API_MS});try{const r=await fetch(${JSON.stringify(`${BASE_API}cib/ecib_urbano/`)}+encodeURIComponent(${JSON.stringify(String(cib))}),{credentials:"include",signal:a.signal,headers:Object.assign({},c,{Accept:"application/pdf, application/json, */*"})});const b=new Uint8Array(await r.arrayBuffer());const pdf=b.length>4&&String.fromCharCode(b[0],b[1],b[2],b[3],b[4])==="%PDF-";let base64=null;if(pdf&&b.length<=${ECIB_MAX_BYTES}){let s="";for(let i=0;i<b.length;i+=32768)s+=String.fromCharCode.apply(null,b.subarray(i,i+32768));base64=btoa(s)}return {status:r.status,tipo:r.headers.get("content-type")||"",bytes:b.length,pdf:pdf,base64:base64,corpo:pdf?"":new TextDecoder().decode(b.subarray(0,300))}}catch(e){return {status:0,corpo:"TEMPO_ESGOTADO"}}finally{clearTimeout(t)}})()`;

/**
 * Uma sonda: `baixar()` roda `jsBaixarEcib` na aba; PDF bom vai para `guardarAmostra(base64)`. Devolve o que entra no
 * batimento (sem o PDF): ok só com corpo que começa por `%PDF-`, nunca pelo status sozinho.
 */
export const sondarEcib = async ({ baixar, guardarAmostra = async () => {}, agora = () => Date.now() }) => {
  const ts = new Date(agora()).toISOString();
  let r;
  try { r = await baixar(); } catch (e) { return { ts, ok: false, status: 0, mensagem: `sem resposta (${String(e?.message ?? e).slice(0, 80)})` }; }
  if (r?.pdf && r.status === 200) {
    if (r.base64) await guardarAmostra(r.base64).catch(() => undefined);
    return { ts, ok: true, status: 200, bytes: Number(r.bytes) || 0 };
  }
  const texto = String(r?.corpo ?? '').replace(/\s+/g, ' ').trim();
  const mensagem = texto === 'SEM_CABECALHOS' ? 'sem sessão na aba' : texto === 'TEMPO_ESGOTADO' ? 'a Receita não respondeu a tempo' : texto.slice(0, 160);
  return { ts, ok: false, status: Number(r?.status) || 0, ...(mensagem ? { mensagem } : {}) };
};

/** Hora da próxima sonda: a de ontem guardada em arquivo vale também depois de o atendente reiniciar. */
export const sondaEcibVencida = (ultima, agora = Date.now()) => {
  const t = Date.parse(String(ultima?.ts ?? ''));
  return !Number.isFinite(t) || agora - t >= SONDA_ECIB_MS;
};

const argumento = (argv, nome, padrao = null) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
};
const dormirReal = (ms) => new Promise((r) => setTimeout(r, ms));
const comTeto = (promessa, ms, reserva) => Promise.race([promessa, new Promise((r) => { setTimeout(() => r(reserva), ms).unref?.(); })]);
const gravarAtomico = async (arquivo, dados) => {
  await writeFile(`${arquivo}.tmp`, JSON.stringify(dados), { mode: 0o640 });
  await rename(`${arquivo}.tmp`, arquivo);
};
const registro = (m) => console.log(`[cib] ${new Date().toISOString()} ${m}`);

/**
 * Deixa a aba do atendente pronta para chamar a API: cabeçalhos da tela capturados pelo espião. Abre documento
 * novo no serviço, espera a tela ASSENTAR (lida cedo, a URL ainda diz "serviço" e só depois o Angular manda ao
 * login interno `#/login`; prova real de 22/12/2026) e entra pelo login interno, de graça, sempre que a sessão do
 * portal estiver viva. Só cai no `login` pago (captcha) quando o portal pede. `onde`, `JS` e `entrarNoServico`
 * vêm do `cib-login.mjs`, injetados (o módulo é carregado sob demanda).
 *
 * Portal vivo e a tela sem token: devolve `preso`. Com `relogar` (preso há `PRESO_RELOGAR_MS`), sai do portal e faz
 * o login pago: foi o que tirou o Sinter do 403 em 23/12/2026, quando reiniciar o atendente não bastava.
 */
export const prepararSessao = async ({ page: p, forcar, tem, login, onde, JS, entrarNoServico, relogar = false, dormir = dormirReal, esperaMs = 1000, registro = () => {} }) => {
  const url = async () => String(await p.avaliar(JS.url).catch(() => ''));
  const esperarCabecalhos = async (vezes) => {
    for (let i = 0; i < vezes; i++) { if (await tem(p)) return true; await dormir(esperaMs); }
    return tem(p);
  };
  const assentar = async (vezes) => {
    for (let i = 0; i < vezes; i++) {
      const o = onde(await url());
      if (o === 'login_servico' || o === 'login_portal' || o === 'govbr') return o;
      if (o === 'servico' && await tem(p)) return o;
      await dormir(esperaMs);
    }
    return onde(await url());
  };
  const portalVivo = async () => Number(await p.avaliar(JS.tempoSessao).catch(() => 0)) > 0;
  const interno = async () => {
    if (!await portalVivo()) return;
    const s = await entrarNoServico({ page: p, dormir, esperaMs });
    registro(`login interno ${s.ok ? 'ok' : s.detalhe}`);
  };

  // O início (`#/inicio`, mapa) é público e não chama a API com o token; `#/gerenciar-credenciais` é protegida e
  // chama (medido em 22/12/2026). Logado, os três cabeçalhos aparecem; sem o login interno, a tela manda a `#/login`.
  // Até 30 leituras: depois de parada, a Receita levou 22 s para responder (medido em 22/12/2026), e é nessa
  // resposta que a tela ganha o token. `assentar` sai cedo quando o token chega.
  const rotaDoToken = async () => { await p.avaliar(`location.hash='${ROTA_TOKEN}'`).catch(() => undefined); return assentar(30); };
  const completar = async (lugar) => {
    if (lugar === 'servico' && !await tem(p)) lugar = await rotaDoToken();
    if (lugar === 'login_servico') { await interno(); lugar = await rotaDoToken(); }
    return lugar;
  };

  if (!forcar && await tem(p)) return { ok: true };
  if (forcar) await p.avaliar('window.__cibCab=null').catch(() => undefined);
  // Documento novo: o espião só entra em documento aberto depois de instalado, e o Bearer da tela some no reload.
  await p.goto(URL_SERVICO_ATENDENTE).catch(() => undefined);
  let lugar = await completar(await assentar(15));
  if ((lugar !== 'servico' || !await tem(p)) && await portalVivo()) {
    // Portal vivo e tela sem token (em 22/12/2026 ficou em branco depois da troca de rota): outra recarga, de graça.
    registro('sessão: tela sem token com o portal vivo, recarregando');
    await p.goto(URL_SERVICO_ATENDENTE).catch(() => undefined);
    lugar = await completar(await assentar(15));
  }
  if (lugar !== 'servico' || !await tem(p)) {
    // Com o portal vivo o login pago não ajuda (entra sem captcha e cai na mesma tela) e gasta o freio do dia. Preso
    // há tempo (`relogar`), sai do portal primeiro: aí o login pago entra de verdade.
    if (await portalVivo()) {
      if (!relogar) return { ok: false, preso: true, mensagem: 'a tela do serviço não entregou o token com o portal vivo' };
      registro('sessão: portal vivo sem token há mais de 5 min, saindo do portal para entrar de novo');
      await p.goto(URL_SAIR_PORTAL).catch(() => undefined);
      let vivo = true;
      for (let i = 0; i < 10 && vivo; i++) { vivo = await portalVivo(); if (vivo) await dormir(esperaMs); }
      if (vivo) return { ok: false, preso: true, mensagem: 'a saída do portal não confirmou' };
    }
    const r = await login(p);
    registro(`login ${JSON.stringify({ ok: r.ok, motivo: r.motivo, detalhe: r.detalhe, rodadas: r.rodadas, custo: r.custoEstimadoBrl })}`);
    if (!r.ok) return { ok: false, loginFalhou: true, mensagem: r.motivo === 'freio' ? `freio do login (${r.detalhe})` : `login: ${r.motivo}` };
    lugar = await completar(await assentar(15));
  }
  if (!await esperarCabecalhos(10)) return { ok: false, mensagem: 'a tela não mostrou os cabeçalhos da API' };
  return { ok: true };
};

export const executar = async (argv) => {
  const perfil = argumento(argv, 'browser-ws-perfil');
  if (!perfil) throw new Error('--browser-ws-perfil ausente: o Chrome do CIB só aceita conexão consentida pelo perfil');
  const chave2c = process.env.TWOCAPTCHA_KEY;
  if (!chave2c) throw new Error('TWOCAPTCHA_KEY ausente: o login do portal do CIB tem hCaptcha');
  const fila = argumento(argv, 'fila', '/dados/app/private/rpa/cib');
  const dirEstado = argumento(argv, 'saida', '/estado/cib-atendente');
  const porHora = Number(process.env.CIB_CONSULTAS_HORA) || 120;
  const pedidos = join(fila, 'pedidos');
  const respostas = join(fila, 'respostas');
  const filaCert = argumento(argv, 'fila-certidoes', '/dados/app/private/rpa/rfb-certidoes');
  const pedidosCert = join(filaCert, 'pedidos');
  const respostasCert = join(filaCert, 'respostas');
  const certPorHora = Number(process.env.CERTIDOES_HORA) || 30;
  for (const d of [pedidos, respostas, dirEstado, pedidosCert, respostasCert, join(dirEstado, 'evidencia')]) await mkdir(d, { recursive: true });

  const { conectar } = await import('./cdp-cru.mjs');
  const { criarLoginCib, entrarNoServico, onde, JS } = await import('./cib-login.mjs');
  const { validarPedidoCertidao, emitirCertidao, atenderCertidao } = await import('./rfb-certidoes.mjs');
  const login = criarLoginCib({ dir: dirEstado, chave2c, porDia: Number(process.env.CIB_LOGINS_DIA) || 12, tetoBrl: Number(process.env.CIB_RELOGIN_TETO_BRL) || 20 });

  // Uma conexão, uma aba própria registrada em arquivo (nunca adotar aba alheia por URL), espião instalado uma vez.
  let browser = null, page = null, espiao = false, pageCert = null;
  const pagina = async () => {
    if (browser?.isConnected && !browser.isConnected()) { browser = null; page = null; espiao = false; pageCert = null; }
    // 60 s: acima da espera do fetch da API (45 s), que na primeira chamada depois de parado levou 22 s.
    if (!browser) { browser = await conectar({ browserWsPerfil: perfil, tetoMs: 60000 }); if (sessao === 'SEM_CONEXAO') sessao = 'EXPIRADA'; }
    if (!page) { page = await browser.ownedPage(join(dirEstado, 'aba-propria.json')); espiao = false; }
    if (!espiao) { await page.aoAbrirDocumento(JS_ESPIAO); espiao = true; }
    return page;
  };
  const soltar = async () => { try { await browser?.disconnect?.(); } catch {} browser = null; page = null; espiao = false; pageCert = null; };
  /** A aba das certidões: outra aba própria, na mesma conexão; nunca a do CIB (o espião e o Bearer dela ficam intactos). */
  const paginaCert = async () => {
    await pagina();
    // Sem espião injetado (23/12/2026): as respostas da Receita são lidas pelo Chrome (`observarRespostas`).
    if (!pageCert) pageCert = await browser.ownedPage(join(dirEstado, 'aba-certidoes.json'));
    return pageCert;
  };
  /** Mouse da TELA do Chrome do CIB (XTEST, o caminho do x11vnc), aberto por pedido de certidão; ver `rfb-certidoes.mjs`. */
  const abrirTela = async () => {
    try {
      const { conectarX11, displayDoPerfil } = await import('./x11-toque.mjs');
      const d = await displayDoPerfil(perfil);
      return d ? await conectarX11(d) : null;
    } catch (e) { registro(`certidões: sem mouse da tela (${String(e?.message ?? e).slice(0, 80)})`); return null; }
  };
  const guardarEvidencia = async (nome, b64) => {
    if (b64) await writeFile(join(dirEstado, 'evidencia', `certidoes-${nome}-${Date.now()}.png`), Buffer.from(b64, 'base64'), { mode: 0o640 }).catch(() => undefined);
  };
  const temCom = async (p, margemSeg) => Boolean(await p.avaliar(jsTemCabecalhos(margemSeg)).catch(() => false));
  const tem = (p) => temCom(p, 120);

  let ultimaSessaoOk = 0, sessao = 'EXPIRADA', atendidos = 0, ocupado = false, ultimaManutencao = 0, manutencaoFalhou = false;
  const livro = [];
  const livroCert = [];
  const arquivoEcib = join(dirEstado, 'ecib-sonda.json');
  let ecib = JSON.parse(await readFile(arquivoEcib, 'utf8').catch(() => 'null'));
  const cibSonda = normalizarCib(process.env.CIB_SONDA_ECIB || CIB_SONDA_ECIB) ?? CIB_SONDA_ECIB;

  // Batimento por timer, independente do laço: um login com seis rodadas de captcha leva minutos, e o
  // religador não pode achar que o atendente morreu no meio dele (`ocupado` diz que há pedido em curso).
  const bater = async () => {
    const hoje = (await readFile(join(dirEstado, 'relogin-livro.jsonl'), 'utf8').catch(() => '')).split('\n').filter(Boolean)
      .map((l) => { try { return JSON.parse(l); } catch { return null; } })
      .filter((l) => l?.fase === 'inicio' && Date.now() - Date.parse(l.ts) < 86_400_000).length;
    // EXPIRADA é o repouso (o login só acontece quando chega pedido); a sessão do portal dura 1 h.
    const estado = sessao === 'SEM_CONEXAO' ? 'SEM_CONEXAO' : (Date.now() - ultimaSessaoOk < 50 * 60_000 ? 'ATIVA' : 'EXPIRADA');
    const batimento = { ts: new Date().toISOString(), sessao: estado, ocupado, atendidos, logins_hoje: hoje,
      consultas_hora: livro.filter((t) => Date.now() - t < 3_600_000).length,
      certidoes_hora: livroCert.filter((t) => Date.now() - t < 3_600_000).length, ecib };
    await gravarAtomico(join(dirEstado, 'status.json'), batimento).catch(() => undefined);
    // Cópia na fila: é por ela que o Laravel sabe se há atendente vivo antes de deixar pedido.
    await gravarAtomico(join(fila, 'status.json'), batimento).catch(() => undefined);
    await gravarAtomico(join(filaCert, 'status.json'), batimento).catch(() => undefined);
    // O job do CIB pode estar esperando a vez de voltar ao worker. A certidão com PDF continua em 10 min.
    for (const dir of [respostas, respostasCert]) {
      for (const n of await readdir(dir).catch(() => [])) {
        const f = join(dir, n);
        if (Date.now() - ((await stat(f).catch(() => null))?.mtimeMs ?? Date.now()) > (dir === respostas ? 3_600_000 : 600_000)) await rm(f, { force: true });
      }
    }
  };
  await bater();
  setInterval(() => { bater().catch(() => undefined); }, 30_000);

  /** Sessão pronta para chamar a API: cabeçalhos na aba; senão documento novo (espião) e, se preciso, login. */
  // Desde quando o portal está vivo e a tela sem token; preso por `PRESO_RELOGAR_MS`, a próxima garantia sai e entra.
  let presoDesde = null;
  const garantir = async (forcar) => {
    const p = await pagina();
    const r = await prepararSessao({ page: p, forcar, tem, login: (pg) => login(pg, browser), onde, JS, entrarNoServico, registro,
      relogar: deveRelogar(presoDesde, Date.now()) });
    if (r.preso) presoDesde ??= Date.now();
    else if (r.ok) presoDesde = null;
    if (r.loginFalhou) sessao = 'EXPIRADA';
    return { ok: r.ok, ...(r.mensagem ? { mensagem: r.mensagem } : {}) };
  };

  for (;;) {
    const nomes = (await readdir(pedidos).catch(() => [])).filter((n) => n.endsWith('.json')).sort();
    const nomesCert = (await readdir(pedidosCert).catch(() => [])).filter((n) => n.endsWith('.json')).sort();
    if (nomes.length === 0 && nomesCert.length === 0) {
      // Parado: mantém a sessão viva (já na subida, que é quando o relogin automático mais importa).
      if (Date.now() - ultimaManutencao >= MANTER_MS) {
        ultimaManutencao = Date.now();
        ocupado = true;
        try {
          const m = await comTeto(manterViva({ page: await pagina(), temCom, garantir, chamar: async (c) => (await pagina()).avaliar(jsChamar(c)) }),
            200_000, { ok: false, acao: 'travou', mensagem: 'o mantém-viva travou' });
          if (m.ok) { ultimaSessaoOk = Date.now(); sessao = 'ATIVA'; }
          // Renovação silenciosa não vai ao log; troca de token, relogin e falha vão.
          if (m.acao !== 'renovou' || manutencaoFalhou !== !m.ok) registro(`manter ${m.acao} ${m.ok ? 'ok' : (m.mensagem ?? 'falhou')}`);
          manutencaoFalhou = !m.ok;
          if (m.ok && sondaEcibVencida(ecib)) {
            // Sessão recém-conferida: a sonda só usa o token que a aba já tem.
            const antes = ecib?.ok;
            ecib = await comTeto(sondarEcib({
              baixar: async () => (await pagina()).avaliar(jsBaixarEcib(cibSonda)),
              guardarAmostra: (b64) => writeFile(join(dirEstado, 'ecib-amostra.pdf'), Buffer.from(b64, 'base64'), { mode: 0o640 }),
            }), 60_000, { ts: new Date().toISOString(), ok: false, status: 0, mensagem: 'a sonda travou' });
            await gravarAtomico(arquivoEcib, ecib).catch(() => undefined);
            await appendFile(join(dirEstado, 'ecib.jsonl'), `${JSON.stringify(ecib)}\n`, { mode: 0o640 }).catch(() => undefined);
            registro(`ecib ${ecib.ok ? `PDF ${ecib.bytes} bytes${antes === false ? ' (VOLTOU)' : ''}` : `HTTP ${ecib.status} ${ecib.mensagem ?? ''}`.trim()}`);
          }
        } catch (e) {
          registro(`manter: Chrome do CIB indisponível (${String(e.message).slice(0, 80)})`);
          await soltar();
          sessao = 'SEM_CONEXAO';
          manutencaoFalhou = true;
        }
        ocupado = false;
        continue;
      }
      await dormirReal(500);
      continue;
    }

    for (const nome of nomes) {
      const arquivo = join(pedidos, nome);
      const emAtendimento = `${arquivo}.atendendo`;
      try { await rename(arquivo, emAtendimento); } catch { continue; }
      let bruto = null;
      try { bruto = JSON.parse(await readFile(emAtendimento, 'utf8')); } catch { /* pedido ilegível */ }
      const pedido = validarPedido(bruto);
      const id = pedido.id ?? String(bruto?.id ?? nome.replace(/\.json$/, '')).replace(/[^A-Za-z0-9-]/g, '');
      const modificado = (await stat(emAtendimento).catch(() => null))?.mtimeMs ?? Date.now();
      let resultado;
      if (pedido.erro) {
        resultado = { status: 'erro', mensagem: pedido.erro };
      } else if (pedidoCibExpirado(bruto, modificado)) {
        resultado = { status: bruto?.expira_em ? 'expirado' : 'erro', mensagem: 'pedido expirado antes do atendimento' };
      } else {
        ocupado = true;
        try {
          resultado = await comTeto(atender({
            pedido, livro, porHora, garantir,
            chamar: async (caminho) => (await pagina()).avaliar(jsChamar(caminho)),
          }), 240_000, { status: 'erro', mensagem: 'a consulta travou' });
          if (['sucesso', 'nao_encontrado', 'cidade_sem_cib'].includes(resultado.status)) { ultimaSessaoOk = Date.now(); sessao = 'ATIVA'; }
        } catch (e) {
          resultado = { status: 'erro', mensagem: `Chrome do CIB indisponível (${String(e.message).slice(0, 80)})` };
          await soltar();
          sessao = 'SEM_CONEXAO';
        }
        atendidos += 1;
        ocupado = false;
      }
      if (id) await gravarAtomico(join(respostas, `${id}.json`), { id, ...resultado, consultado_em: new Date().toISOString() }).catch(() => undefined);
      await rm(emAtendimento, { force: true });
      registro(`${pedido.cib ? 'cib' : 'cidade'} → ${resultado.status}${resultado.status === 'sucesso' ? '' : ` (${resultado.mensagem ?? ''})`}`);
      await appendFile(join(dirEstado, 'consultas.jsonl'), `${JSON.stringify({ ts: new Date().toISOString(), via: pedido.cib ? 'cib' : 'cidade', status: resultado.status })}\n`, { mode: 0o640 }).catch(() => undefined);
    }

    for (const nome of nomesCert) {
      const arquivo = join(pedidosCert, nome);
      const emAtendimento = `${arquivo}.atendendo`;
      try { await rename(arquivo, emAtendimento); } catch { continue; }
      let bruto = null;
      try { bruto = JSON.parse(await readFile(emAtendimento, 'utf8')); } catch { /* pedido ilegível */ }
      const pedido = validarPedidoCertidao(bruto);
      const id = pedido.id ?? String(bruto?.id ?? nome.replace(/\.json$/, '')).replace(/[^A-Za-z0-9-]/g, '');
      // O Laravel espera 170 s (cabe um login com captcha e a emissão) e apaga o pedido ao desistir.
      const idade = Date.now() - ((await stat(emAtendimento).catch(() => null))?.mtimeMs ?? Date.now());
      let resultado;
      if (pedido.erro) {
        resultado = { estado: 'FALHA', codigo: 'FORMA_INESPERADA', mensagem: pedido.erro };
      } else if (idade > 160_000) {
        resultado = { estado: 'FALHA', codigo: 'EXPIRADO', mensagem: 'pedido expirado antes do atendimento' };
      } else {
        ocupado = true;
        try {
          resultado = await comTeto(atenderCertidao({
            pedido, livro: livroCert, porHora: certPorHora, garantir,
            emitir: async (p) => {
              const tela = await abrirTela();
              try { return await emitirCertidao({ page: await paginaCert(), pedido: p, registro, evidencia: guardarEvidencia, tela }); }
              finally {
                try { await tela?.fechar(); } catch {}
                // Aba parada em "Carregando" gira a animação sem parar, e o Chrome desenha por software
                // (SwiftShader): CPU gasta à toa, que faltou ao captcha em 23/12/2026. Estaciona em branco.
                await pageCert?.goto('about:blank').catch(() => undefined);
              }
            },
          }), 200_000, { estado: 'FALHA', codigo: 'TIMEOUT', mensagem: 'a certidão travou' });
          if (resultado.estado === 'SUCESSO') { ultimaSessaoOk = Date.now(); sessao = 'ATIVA'; }
        } catch (e) {
          resultado = { estado: 'FALHA', codigo: 'SEM_CONEXAO', mensagem: `Chrome do CIB indisponível (${String(e.message).slice(0, 80)})` };
          await soltar();
          sessao = 'SEM_CONEXAO';
        }
        atendidos += 1;
        ocupado = false;
      }
      if (id) await gravarAtomico(join(respostasCert, `${id}.json`), { id, ...resultado, consultado_em: new Date().toISOString() }).catch(() => undefined);
      await rm(emAtendimento, { force: true });
      // Nunca o documento no log: é dado pessoal.
      registro(`certidão ${pedido.tipo ?? '?'} → ${resultado.estado}${resultado.estado === 'SUCESSO' ? ` (${resultado.via})` : ` ${resultado.codigo ?? ''} ${resultado.mensagem ?? ''}`.trimEnd()}`);
      await appendFile(join(dirEstado, 'certidoes.jsonl'), `${JSON.stringify({ ts: new Date().toISOString(), tipo: pedido.tipo ?? null, estado: resultado.estado, via: resultado.via ?? null, codigo: resultado.codigo ?? null })}\n`, { mode: 0o640 }).catch(() => undefined);
    }
  }
};

// Flag PRÓPRIA: o teste importa este módulo e não pode entrar no laço.
if (process.argv.includes('--atender')) {
  executar(process.argv).catch((e) => { console.error(`[cib] parou: ${e.message}`); process.exit(1); });
}
