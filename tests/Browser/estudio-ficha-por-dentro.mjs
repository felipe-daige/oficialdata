import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")).replace(/{{.*?}}/g, "test");
const pf = { id: 3, nome: "Marina Prado", documento: "52998224725", tipo_pessoa: "PF" };
const pj = { id: 4, nome: "Prado Comércio", documento: "11222333000181", tipo_pessoa: "PJ" };
const linha = (chave, origem, i, estado = "nao_encontrado", label = "Nada Consta") => ({
    chave, origem, estado: "Consultado", indicador: { estado, label }, detalhes_url: `/app/consulta/lote/${i}?fonte=${chave}`,
});
const historico = [
    linha("cadastro_pf", "Receita Federal", 1, "regular", "Regular"), linha("pgfn_devedores", "Dívida Ativa", 2, "irregular", "R$ 18.940,12"),
    linha("tjsp_primeiro_grau", "TJSP", 3, "irregular", "2 Processos"), linha("cnd_federal", "CND Federal", 4, "irregular", "Positiva"),
    linha("ceis", "CEIS", 5),
];
const fonte = (chave, sigla, nome, i) => ({ chave, sigla, nome, data: "30/12/2026", autor: null, url: `/app/consulta/lote/${i}?fonte=${chave}`, pdf: null });
const processo = { total: 2, re: 2, autora: 0, ativos: 1 };
const leitura = {
    respostas: { resumo: "R$ 18.940,12 em dívidas registradas.", identidade: "Situação do CPF, regular.", dividas: "R$ 18.940,12 em dívidas registradas.",
        processos: "É parte ré em 2 de 2 processos.", certidoes: "1 certidão pede atenção.", integridade: "Nada consta nas listas consultadas." },
menu: { resumo: { texto: "R$ 18.940,12" }, identidade: { texto: "1 Dado Diverge", atencao: true }, localizar: { texto: "2 Telefones e 1 Endereço" }, vinculos: { texto: "4 Pessoas e Empresas" }, bens: { texto: "2 Imóveis" }, dividas: { texto: "R$ 18.940,12", atencao: true },
        credito: { texto: "Score 412, Regular", atencao: true }, processos: { texto: "Ré em 2 Processos", atencao: true }, certidoes: { texto: "1 Positiva", atencao: true }, integridade: { texto: "Nada Consta" } },
    situacao_cpf: { estado: "ok", rotulo: "CPF Regular", em: "30/12/2026", url: "/app/consulta/lote/1?fonte=cadastro_pf" }, obito: null,
    perguntas: { quem: { valor: "Marina Prado", apoio: "41 anos" }, deve: { valor: "R$ 18.940,12", apoio: "À União" } },
    passos: [{ categoria: "dividas", titulo: "Ver Dívidas", apoio: "Dívida ativa", acao: { tipo: "categoria", chave: "dividas" } }],
    identidade: { grupos: [{ titulo: "Registro", campos: [{ chave: "nome", rotulo: "Nome", valor: "Marina Prado", diverge: false, consultar: null,
        valores: [{ valor: "Marina Prado", fontes: [fonte("cadastro_pf", "RFB", "Receita Federal", 1)] }] }] }] },
    vinculos: { nos: { filho: { motivo: "Filho, pelo cadastro" }, loja: { percentual: 60, desde: "03/2019", situacao: "Ativa", motivo: "Sócia, pelo quadro da Receita" },
        obra: { percentual: 10, situacao: "Baixada", motivo: "Sócia, pelo quadro da Receita" }, socio: { motivo: "Sócio na mesma empresa" } },
        ligados: [{ de: "socio", para: "loja", motivo: "Os dois são sócios da mesma empresa" }] },
    bens: { 71: { etapa: "dona", valor: 512000, ano: 2019, penhora: false, onus: [], lida_em: "02/12/2026" }, 72: { etapa: "achado", onus: [] } },
    credito: { score: 412, maximo: 1000, faixa: "Regular", atencao: true, biro: "Boa Vista", renda: 8200, renda_origem: "Renda Presumida", negativacoes: 2, negativado: 3180.5, desde: "08/2025", divida_uniao: 18940.12,
        zona: "medio", scores: [{ base: "boavista", nome: "Boa Vista", fonte: "credito_score_pf", valor: 412, minimo: 0, maximo: 1000,
            faixa: "Regular", motivo: null, zona: "medio", data: "30/12/2026", url: "/app/consulta/lote/3?fonte=credito_score_pf" }],
        bases: [{ base: "boavista", nome: "Boa Vista", fonte: "credito_score_pf", estado: "respondeu", url: "/app/consulta/lote/3?fonte=credito_score_pf" }],
        itens: [{ id: "neg-0", credor: "Banco Modelo", valor: 1840.2, data: "12/08/2025", sai_em: "12/08/2030", bases: ["boavista"], processos: 0 }], protestos: "respondeu" },
    dividas: { total: 18940.12, uniao: 18940.12, efeitos: [{ bom: false, texto: "A CND Federal pode sair positiva enquanto a dívida estiver aberta.", categoria: "certidoes" }],
        itens: [12400, 6540.12].map((valor, i) => ({ id: "d" + i, titulo: "Imposto de Renda", origem: "Dívida Ativa",
        valor, data: `202${i + 2}-03`, situacao: "Ativa", soma: true, fora: null, url: "/app/consulta/lote/2?fonte=pgfn_devedores" }))
            .concat({ id: "d9", titulo: "Protesto da Fazenda Nacional", origem: "1º Tabelionato", valor: 1320, data: "2024-06", situacao: null, soma: false, fora: "repetido", url: null })
            .concat([["12/06/2026", "2026-06"], ["10/03/2026", "2026-03"], ["11/12/2025", "2025-12"]].map(([dia, data], i) => ({ id: "p" + i, titulo: "Protestos Nacionais, com a data de cada protesto",
                sem_nome: true, fonte: "protestos", origem: "Protestos Nacionais", valor: 870, dia, data, lugar: "Campinas, SP", situacao: null, soma: false, fora: null, consultado_em: "30/12/2026", url: "/app/consulta/lote/2?fonte=protestos" })),
                [793.18, 210].map((valor, i) => ({ id: "c" + i, titulo: "Dívida ativa da União (PGFN)", sem_nome: false, fonte: "cadin_nacional", origem: "CADIN Nacional",
                valor, dia: `0${i + 1}/04/2026`, data: "2026-04", lugar: null, situacao: null, soma: false, fora: null, consultado_em: "30/12/2026", url: "/app/consulta/lote/2?fonte=cadin_nacional" }))) },
    processos: { ...processo, valor_re_ativos: null, sem_uf: [], ufs: { SP: { estado: "tem", consultado_em: "30/12/2026", ...processo,
        tribunais: [{ nome: "TJSP", url: "/app/consulta/lote/3?fonte=tjsp_primeiro_grau", ...processo }] },
        MG: { estado: "nada", consultado_em: "30/12/2026", total: 0, re: 0, autora: 0, ativos: 0, tribunais: [] },
        RJ: { estado: "sem", consultado_em: "30/12/2026", total: 0, re: 0, autora: 0, ativos: 0, tribunais: [] } } },
    certidoes: [{ chave: "cnd_federal", titulo: "CND Federal", orgao: "Receita Federal", estado: "at", rotulo: "Positiva", emitida_em: "30/12/2026" },
        { chave: "cndt", titulo: "Débitos Trabalhistas", orgao: "TST", estado: "ok", rotulo: "Negativa", emitida_em: "20/12/2026", valida_ate: "18/06/2027", dias: 169, prazo: 180, pdf: "/app/arquivos/1" },
        { chave: "certidao_tjsp_civel", titulo: "Certidão Cível do TJSP", orgao: "TJSP", estado: "nao", rotulo: "Sem Resposta" }],
    integridade: { listas: [{ nome: "CEIS", orgao: "CGU", estado: "ok", rotulo: "Nada Consta", data: "30/12/2026", url: "/app/consulta/lote/2?fonte=ceis" },
        { nome: "CNEP", orgao: "CGU", estado: "ok", rotulo: "Nada Consta", data: "30/12/2026", url: "/app/consulta/lote/2?fonte=cnep" }, { nome: "Inidôneos", orgao: "TCU", estado: "ok", rotulo: "Nada Consta", data: "30/12/2026", url: "/app/consulta/lote/2?fonte=certidao_tcu" }],
        empresas: [{ nome: "Prado Comércio", documento: "11222333000181", verificada: false, perfil: 4 }] },
    historico: [
        { tipo: "consulta", icone: "doc", titulo: "Dívida Ativa", apoio: "R$ 18.940,12", autor: null, em: "30/12/2026", url: "/app/consulta/lote/2?fonte=pgfn_devedores" },
        { tipo: "descoberta", icone: "rede", titulo: "Vínculo Encontrado", apoio: "João Silva", autor: null, em: "10/11/2026", url: null },
    ],
    fontes: { identidade: [fonte("cadastro_pf", "RFB", "Receita Federal", 1)], dividas: [fonte("pgfn_devedores", "PGFN", "Dívida Ativa da União", 2)] },
};
const vazia = { respostas: {}, menu: {}, perguntas: {}, passos: [], identidade: null, vinculos: null, bens: null, dividas: null, credito: null,
    processos: null, certidoes: null, integridade: null, historico: null, fontes: null };
const chaves = ["cadastro_pf", "cadastro", "protestos", "pgfn_devedores", "cnd_federal", "cndt", "busca_processual_nacional", "participacao_societaria",
    "credito_score_pf", "credito_score_pj", "renda_presumida", "investigativa_cpf", "improbidade", "ceis", "cnep"];
const logos = { pgfn_devedores: "pgfn.png", protestos: "cenprot.png", cadastro_pf: "receita-federal.svg", cadastro_quod: "quod-estudio.png", inpi_marcas: "inpi.svg", credito_score_pf: "boavista.svg", credito_score_pj: "boavista.svg", ceis: "govbr.png", cnep: "govbr.png", certidao_tcu: "tcu.png", tjsp_primeiro_grau: "tjsp.png",
    cnd_federal: "receita-federal.svg", cndt: "tst.png", certidao_tjsp_civel: "tjsp.png", certidao_tjba_falencia: "tjba.png" };
const marcas = Object.fromEntries(Object.entries(logos).map(([chave, logo]) => [chave, { nome: chave, logo: "/images/orgaos/" + logo }]));
const catalogo = chaves.map(chave => ({ chave, nome: chave, ...(logos[chave] && { marca: { nome: chave, logo: "/images/orgaos/" + logos[chave] } }), estado: chave === "renda_presumida" ? "restrita" : "disponivel", valor: 3, preco_label: "R$ 3,00" }));
const categorias = ["identidade", "localizar", "vinculos", "bens", "dividas", "credito", "processos", "certidoes", "integridade"];
const informados = [
    { campo: "nome_mae", label: "Mãe", valor: "Lúcia-Prado" },
    { campo: "rg", label: "RG", valor: "00123456" },
    { campo: "orgao_expedidor", label: "Órgão expedidor", valor: "SSP <b>SP</b>" },
    { campo: "estado_civil", label: "Estado civil", valor: "Casada" },
];
const dadosPessoais = { titulo: "Dados Pessoais", campos: [
    { chave: "mae", rotulo: "Mãe", valor: "LUCIA PRADO" },
    { chave: "estado_civil", rotulo: "Estado Civil", valor: "Solteira" },
].map(campo => ({ ...campo, diverge: false, valores: [{ valor: campo.valor, fontes: [fonte("investigativa_cpf", "CPF", "Consulta CPF", 6)] }] })) };
const cenas = {
    pessoa: [pf, historico, { ...leitura, identidade: { grupos: [...leitura.identidade.grupos, dadosPessoais] } }, informados],
    empresa: [pj, historico.map(h => h.chave === "cadastro_pf" ? { ...h, chave: "cadastro" } : h), leitura],
    informada: [pf, [], vazia, informados],
    vazia: [pf, [], vazia],
    semLeitura: [pf, historico, undefined],
};

const no = (id, rotulo, extra) => ({ id, rotulo, ...extra });
const nos = [
    no("fone", "(11) 98888-1111", { tipo_informacao: "telefone" }), no("fone2", "(11) 3333-2222", { tipo_informacao: "telefone" }),
    no("mail", "marina.prado@exemplo.com", { tipo_informacao: "email" }),
    no("casa", "Rua das Acácias, 120, Bloco B Ap 22, Vila Nova · São Paulo/SP · 01409000", { tipo_informacao: "localizacao", logradouro: "Rua das Acácias", numero: "120", complemento: "Bloco B Ap 22", bairro: "Vila Nova", cidade: "São Paulo", uf: "SP", cep: "01409000" }),
    no("filho", "Caio Prado", { tipo_pessoa: "PF", vinculo: "parente" }), no("loja", "Prado Comércio de Papéis Ltda", { tipo_pessoa: "PJ", vinculo: "socio" }),
    no("obra", "Obra Prima Engenharia Ltda", { tipo_pessoa: "PJ", vinculo: "socio" }), no("socio", "Paulo Neri", { tipo_pessoa: "PF", vinculo: "indicio" }),
];
nos[3].previa = { token: "a".repeat(40), dados: null };
const seq = (n, f) => Array.from({ length: n }, (_, i) => f(i));
const dois = n => String(n).padStart(2, "0");
const nomes = ["Ana Lemos", "Bruno Sales", "Carla Nunes", "Davi Rocha", "Elisa Prado", "Fabio Teles", "Gilda Moura", "Heitor Luz"];
const muitosNos = [...seq(14, i => no("t" + i, `(67) 9${8100 + i}-10${dois(i)}`, { tipo_informacao: "telefone" })), ...seq(5, i => no("m" + i, `contato${i}@exemplo.com`, { tipo_informacao: "email" })),
    ...seq(9, i => no("e" + i, `Rua Modelo ${i + 1}, ${100 + i}, Centro, Dourados/MS`, { tipo_informacao: "localizacao" })),
    ...seq(6, i => no("pf_0000000000" + i, nomes[i], { tipo_pessoa: "PF", vinculo: "parente" })), ...seq(18, i => no("pj_000000000001" + dois(i), `Empresa Modelo ${i + 1} Participações Ltda`, { tipo_pessoa: "PJ", vinculo: "socio" })),
    ...seq(14, i => no("masc_" + i, nomes[i % 8] + " de Souza", { tipo_pessoa: "PF", vinculo: "indicio" }))];
const muitasArestas = muitosNos.map(({ id, vinculo = "contato" }) => ({ de: "alvo", para: id, vinculo, hipotese: vinculo === "indicio", rotulo: { parente: "Irmão", socio: "Sócio", indicio: "Mesmo Endereço" }[vinculo] || "Contato", fonte: "cadastro_quod", fonte_rotulo: "Quod", visto_em: "11/2026" }));
muitosNos[19].previa = { token: "a".repeat(40), dados: null };
const ladoCheio = { total: 3200, re: 47, autora: 21, sem_lado: 3132, ativos: 31 };
const cheia = { ...leitura, obito: { estado: "ok", rotulo: "Sem Óbito Registrado", em: "30/12/2026", url: "/app/consulta/lote/9?fonte=obito" },
    menu: { ...leitura.menu, identidade: { texto: "2 Dados Divergem", atencao: true }, bens: { texto: "18 Imóveis" }, dividas: { texto: "R$ 2.138.917,85", atencao: true }, credito: { texto: "Score 187, Baixo", atencao: true }, processos: { texto: "Réu em 47 Processos", atencao: true }, certidoes: { texto: "6 Positivas, 71 Vencidas", atencao: true }, integridade: { texto: "1 Registro no CEIS", atencao: true } },
    identidade: { grupos: [{ titulo: "Registro", campos: [["nome", "Nome", "Roberto de Almeida Vasconcelos"], ["nascimento", "Nascimento", "03/07/1961"], ["mae", "Mãe", "Helena de Almeida", "Helena A. Vasconcelos"], ["rg", "RG", "22.111.333-4"], ["estado_civil", "Estado Civil", "Divorciado", "Casado"], ["profissao", "Profissão", "Empresário"], ["escolaridade", "Escolaridade", "Superior"]].map(([chave, rotulo, valor, outro]) => ({ chave, rotulo, valor, diverge: !!outro, conferir: !!outro, escolhido: null, consultar: null,
        valores: [{ valor, fontes: [fonte("cadastro_pf", "RFB", "Receita Federal", 1)] }, ...(outro ? [{ valor: outro, fontes: [fonte("investigativa_cpf", "CPF", "Consulta CPF", 6)] }] : [])] })) }] },
    outros_bens: [{ tipo: "marca", total: 20, rotulo: "20 Marcas", itens: seq(20, i => ({ id: "marca" + i, titulo: "Marca Modelo " + (i + 1), apoio: "Registro em Vigor", em: "12/2026", url: null })) }],
    bens: Object.fromEntries(seq(18, i => [200 + i, i % 3 ? { etapa: "achado", onus: [] } : { etapa: "dona", valor: 200000 + i * 1000, ano: 2010, penhora: i % 2 === 0, onus: i ? [] : ["Penhora", "Alienação fiduciária"], divida: i ? null : "R$ 90.000,00", lida_em: i ? new Date().toLocaleDateString("pt-BR") : "15/09/2026" }])),
    credito: { ...leitura.credito, score: 187, faixa: "Baixo", zona: "baixo", renda: 31400, negativacoes: 9,
        scores: [{ ...leitura.credito.scores[0], valor: 187, faixa: "Baixo", zona: "baixo" }] },
    dividas: { ...leitura.dividas, total: 2138917.85, uniao: 2138917.85, itens: [...seq(23, i => ({ id: "u" + i, titulo: "Imposto de Renda", fonte: "pgfn_devedores", origem: "Dívida Ativa", valor: 92996.43, data: `20${10 + i % 14}-03`, situacao: "Ativa", soma: true, fora: null, url: "/app/consulta/lote/2?fonte=pgfn_devedores" })), ...seq(11, i => ({ id: "p" + i, titulo: `Protesto ${i + 1}`, fonte: "protestos", origem: "1º Tabelionato", valor: 1320, data: "2024-06", situacao: null, soma: false, fora: null, url: null }))] },
    processos: { ...ladoCheio, valor_re_ativos: 312000, sem_uf: [], ufs: { MS: { estado: "tem", consultado_em: "30/12/2026", ...ladoCheio, tribunais: [{ chave: "tjms", nome: "TJMS", url: "/app/consulta/lote/3?fonte=tjms", ...ladoCheio }] }, MT: { estado: "tem", consultado_em: "30/12/2026", total: 113956, re: 0, autora: 0, ativos: 0, tribunais: [{ chave: "tjmt", nome: "TJMT", url: null, total: 113956, re: 0, autora: 0, ativos: 0 }] }, SP: { estado: "nada", consultado_em: "30/12/2026", total: 0, re: 0, autora: 0, ativos: 0, tribunais: [{ chave: "trf3", nome: "TRF3", total: 0, re: 0, autora: 0, ativos: 0 }] } } },
    certidoes: [{ ...leitura.certidoes[0], situacao: "positiva" }, { chave: "certidao_tjba_falencia", titulo: "Certidão de Recuperação Judicial, Falência e Concordata (TJBA)", orgao: "TJBA", estado: "at", situacao: "positiva", rotulo: "Positiva", emitida_em: "30/12/2026" },
        ...seq(4, i => ({ chave: "cp" + i, titulo: `Certidão Estadual ${i + 1}`, orgao: "Sefaz", estado: "at", situacao: "positiva", rotulo: "Positiva", emitida_em: "30/12/2026" })), ...seq(38, i => ({ chave: "ce" + i, titulo: `Certidão Cível ${i + 1}`, orgao: "Tribunal", estado: "ok", situacao: "em_dia", rotulo: "Negativa", emitida_em: "20/12/2026", valida_ate: "18/06/2027", dias: 169, pdf: "/app/arquivos/1" })), ...seq(71, i => ({ chave: "cv" + i, titulo: `Certidão Fiscal ${i + 1}`, orgao: "Tribunal", estado: "ok", situacao: "vencida", rotulo: "Negativa", emitida_em: "20/05/2026", valida_ate: "18/08/2026", dias: -130, pdf: "/app/arquivos/1" })), ...seq(5, i => ({ chave: "cs" + i, titulo: `Certidão ${i + 1}`, orgao: "Tribunal", estado: "nao", situacao: "sem_resposta", rotulo: "Sem Resposta" }))],
    integridade: { ...leitura.integridade, listas: [{ nome: "CEIS", orgao: "CGU", estado: "at", rotulo: "Consta", data: "30/12/2026", url: "/app/consulta/lote/2?fonte=ceis" }, ...leitura.integridade.listas.slice(1)] },
    historico: seq(247, i => ({ tipo: i % 3 ? "consulta" : "descoberta", icone: i % 3 ? "doc" : "rede", titulo: i % 3 ? "Dívida Ativa" : "Vínculo Encontrado", apoio: "Modelo " + i, autor: null, em: `${dois(1 + i % 28)}/${dois(12 - Math.floor(i / 62))}/2026`, url: i % 3 ? "/app/consulta/lote/2?fonte=pgfn_devedores" : null })) };
const roberto = { id: 5, nome: "Roberto de Almeida Vasconcelos", documento: "11144477735", tipo_pessoa: "PF" };
const falecida = { ...leitura, obito: { estado: "at", rotulo: "Óbito em 14/03/2024", em: "30/12/2026", url: "/app/consulta/lote/9?fonte=obito" }, situacao_cpf: { estado: "at", rotulo: "CPF Titular Falecido", em: "30/12/2026", url: null } };
cenas.cheia = [roberto, historico, cheia];
cenas.obito = [{ ...pf, id: 6, nome: "Zulmira Prado" }, historico, falecida];
const bensCheios = seq(18, i => ({ bem_id: 200 + i, titulo: i % 2 ? `Apartamento ${20 + i}` : `Casa, matrícula ${9000 + i}`, tipo: "imovel_matriculado", situacao: i % 3 ? "falta" : "confirmado", matricula: String(9000 + i), endereco: `Rua Ipê, ${100 + i}`,
    desenho: i % 3 ? "pista" : i % 2 ? "apartamento" : "casa", linhas: [{ rotulo: "Cidade", valor: "Campo Grande/MS" }, { rotulo: "Matrícula", valor: String(9000 + i) }],
    uniao: i === 5,
    atalho: i % 3 && ![2, 5, 7].includes(i) ? { titulo: "Consultar Matrícula", chave: "protestos", campos: {} } : null }));
// O imóvel que veio do IPTU ainda não tem matrícula: o passo é achá-la.
for (const i of [8, 10]) Object.assign(bensCheios[i], { titulo: "Imóvel no IPTU", tipo: "imovel_iptu", matricula: null, achar: true, atalho: null, desenho: "casa", endereco: "Rua Rio Amazonas, 17",
    linhas: Object.entries({ "Endereço": "Rua Rio Amazonas, 17", Complemento: "Quadra R", Bairro: "Conjunto Res. Geniparana", Cidade: "São Luís/MA", CEP: "65058-762", "Inscrição do IPTU": "00000000000001234" }).map(([rotulo, valor]) => ({ rotulo, valor })) });
const satelite = { preview: "/satelite.svg" };
const previa = { ponto: { precisao: "exata" }, satelite, fachada: null, fachada_ausente: null };
const comFachada = { ...previa, fachada: { preview: "/satelite.svg", capturada_em_rotulo: "03/2024" } };
const arestas = nos.map(({ id, vinculo = "contato" }) => ({ de: "alvo", para: id, vinculo, rotulo: { parente: "Filho", socio: "Sócia", indicio: "Indício" }[vinculo] || "Contato",
    fonte: "cadastro_quod", fonte_rotulo: "Quod", visto_em: "11/2026" }));
// Divide o telefone com a Marina, sem ligação direta.
nos.push(no("rita", "Rita Lopes", { tipo_pessoa: "PF" }));
arestas.push({ de: "rita", para: "fone2", vinculo: "contato", rotulo: "Contato", fonte: "cadastro_quod" });
const bens = [{ bem_id: 71, titulo: "Apartamento 82", tipo: "apartamento", situacao: "confirmado", matricula: "45.120", endereco: "Rua das Acácias, 120" },
    { bem_id: 72, titulo: "Matrícula 9.881", tipo: "imovel", situacao: "possivel", matricula: "9.881" }];

const medidas = {};
for (const [width, height] of larguras([[1366, 768], [1024, 768], [390, 844], [320, 700]])) {
    const browser = await chromium.launch();
    try {
        for (const tema of temas(["claro", "escuro"])) for (const [cena, [p, linhas, lida, digitados = []]] of Object.entries(cenas).filter(([c]) => !process.env.CENAS || process.env.CENAS.split(',').includes(c))) {
            const page = await browser.newPage({ viewport: { width, height }, reducedMotion: "reduce" });
            page.setDefaultTimeout(10000);
            const mobile = width <= 860, onde = `${cena} ${width} ${tema}`;
            const erros = [], gravados = [];
            let revisao = 0;
            page.on("pageerror", e => erros.push(e.message));
            await page.route("**/*", route => {
                const pedido = route.request(), { pathname, hostname } = new URL(pedido.url());
                if (hostname !== "localhost") return route.abort();
                if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
                if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
                if (pathname === `${base}/ficha/${p.id}`)
                    return route.fulfill({ json: { p, marcas, origens: [], casos: [], dados: { situacao: "Regular", historico: linhas, leitura: lida, informados: digitados, bens: cena === "cheia" ? bensCheios : lida?.bens ? bens : [] } } });
                const imovel = Number(pathname.match(/\/imovel\/(\d+)$/)?.[1]);
                if (imovel) {
                    if (pedido.method() === "PATCH") gravados.push(pedido.postDataJSON());
                    const semCartorio = imovel === bensCheios[2].bem_id, cib = pedido.method() === "PATCH" && "ABCD1234";
                    if (bensCheios.find(b => b.bem_id === imovel).achar) return route.fulfill({ json: { id: imovel, consultas: [
                        { chave: "matricula", icone: "matricula", titulo: "Achar Matrícula", apoio: "Busca nos Cartórios do Estado", selo: "A Partir de R$ 53,18", fontes: ["protestos"], campos: { uf: "MA" },
                            ...(imovel === bensCheios[8].bem_id ? { estado: "consultar" } : { estado: "pronta", abrir: "#consulta/2/pesquisa_previa_bens" }) },
                        { chave: "iptu", icone: "iptu", titulo: "IPTU", apoio: "Situação Fiscal do Imóvel", estado: "consultar", selo: "R$ 2,99", fontes: ["protestos"], campos: {} },
                        { chave: "cib", icone: "cib", titulo: "Cadastro na Receita", apoio: "Cadastro Imobiliário Brasileiro", estado: "falta", selo: "R$ 0,50", falta: { campo: "cib", rotulo: "CIB" }, fontes: ["cib_imovel"], campos: {} },
                    ] } });
                    return route.fulfill({ json: { id: imovel, consultas: [
                        { chave: "matricula", icone: "matricula", titulo: "Matrícula Explicada", apoio: "Titulares", estado: semCartorio ? "falta" : "consultar", selo: "A Partir de R$ 11,35",
                            falta: semCartorio ? { campo: "imovel_cartorio", rotulo: "Cartório" } : null, fontes: ["protestos"], campos: {} },
                        { chave: "iptu", icone: "iptu", titulo: "IPTU", apoio: "Situação Fiscal do Imóvel", estado: "preparo", selo: "Cidade em Preparação", fontes: [], campos: {} },
                        { chave: "cib", icone: "cib", titulo: "Cadastro na Receita", apoio: "Cadastro Imobiliário Brasileiro", estado: cib ? "consultar" : "falta", selo: "R$ 0,50",
                            falta: cib ? null : { campo: "cib", rotulo: "CIB" }, fontes: ["cib_imovel"], campos: {} },
                        { chave: "riscos", icone: "mapa", titulo: "Riscos do Terreno", apoio: "Contaminação, Obras e Mais", estado: "consultar", selo: "R$ 2,50", fontes: ["protestos"], campos: {} },
                        { chave: "certidao", icone: "certidoes", titulo: "Certidão Oficial", apoio: "Direto do Cartório", estado: "consultar", selo: "A Partir de R$ 36,72", fontes: ["protestos"], campos: {} },
                    ].filter(c => imovel !== bensCheios[5].bem_id || !["matricula", "certidao"].includes(c.chave)) } });
                }
                if (pathname === "/satelite.svg") return route.fulfill({ contentType: "image/svg+xml", body: '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="320"><path fill="#5d7a52" d="M0 0h640v320H0z"/><path stroke="#c9c4b8" stroke-width="26" d="M0 210 640 120M230 0l70 320"/></svg>' });
                if (pathname.includes("/localizacao/")) return route.fulfill({ json: pedido.url().includes("fachada=1") ? comFachada : previa });
                if (pathname === `${base}/perfil/${p.id}` && pedido.method() === "PUT") {
                    gravados.push(pedido.postDataJSON());
                    return route.fulfill({ json: gravados.at(-1).visita ? {} : { revisao: ++revisao, tentativas: [] } });
                }
                if (pathname === `${base}/perfil/${p.id}`) return route.fulfill({ json: {
                    rede: { raiz: "alvo", nos: [{ ...p, id: "alvo", rotulo: p.nome, estado: "raiz" }, ...(cena === "vazia" ? [] : cena === "cheia" ? muitosNos : nos)], arestas: cena === "vazia" ? [] : cena === "cheia" ? muitasArestas : arestas }, pessoas: { alvo: p.id },
                    estado: { nota: "Texto antigo" }, visita: cena === "cheia" ? "2026-12-27T12:00:00Z" : "2026-12-01T12:00:00Z", revisao: 0 } });
                if (pathname.startsWith(base + "/catalogo/")) return route.fulfill({ json: catalogo });
                if (/\/(ficha|perfil|caso)\/9999$/.test(pathname)) return route.fulfill({ status: 404, json: { message: "Not found." } });
                return route.fulfill({ json: {} });
            });
            const modulos = [];
            page.on("request", pedido => {
                const url = new URL(pedido.url());
                if (/\/estudio-ficha-(pessoa|risco)\.js$/.test(url.pathname)) modulos.push(url);
            });
            await page.goto(`http://localhost${base}#perfil/${p.id}`);
            await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });

            assert.ok(modulos.every(url => url.searchParams.has("v")), `${onde}: os módulos importados têm versão`);
            await page.mouse.move(width / 2, height / 2);
            if (tema === "escuro") await page.locator("#theme").evaluate(b => b.click());
            const conteudo = page.locator("#content"), secao = chave => page.locator(`.pfSection[data-categoria="${chave}"]`), painel = page.getByRole("dialog");
            const abrir = async chave => {
                await page.locator(`.pfMenu [data-pf-ir="${chave}"]`).click();
                if (categorias.includes(chave)) await secao(chave).locator(".pfResposta").waitFor();
            };
            const voltar = async () => { if (mobile) { await page.locator("#studioHeading .studioBack").click(); await page.locator(".pfAssuntos").first().waitFor(); } };
            const fechar = async () => { await painel.getByRole("button", { name: "Fechar" }).click(); await painel.waitFor({ state: "hidden" }); };
            const cabe = async parte => {
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${onde} ${parte}: largura`);
                assert.deepEqual(await conteudo.evaluate(el => {
                    const { right } = el.getBoundingClientRect();
                    return [...el.querySelectorAll("#pfV4 *")].filter(n => n.checkVisibility() && !n.closest("svg, .odPilulas")
                        && n.getBoundingClientRect().right > right + 1).map(n => n.tagName + "." + n.className).slice(0, 5);
                }), [], `${onde} ${parte}: sobra`);
                assert.deepEqual(await conteudo.evaluate(el => [...el.querySelectorAll("#pfV4 *")].filter(n => n.checkVisibility() && !n.closest("svg, .pfPes") && !n.childElementCount
                    && n.textContent.trim() && parseFloat(getComputedStyle(n).fontSize) < 14).map(n => n.textContent.trim().slice(0, 30)).slice(0, 5)), [], `${onde} ${parte}: letra menor que 14`);
                if (!mobile) assert.ok(await conteudo.evaluate(el => el.scrollHeight <= el.clientHeight + 1), `${onde} ${parte}: a página rola`);
            };
            const foto = parte => process.env.ESTUDIO_CAPTURAS && page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/${cena}-${parte}-${width}-${tema}.png` });

            if (cena === "semLeitura") {
                assert.equal(await page.locator("#pfV4[data-leitura], .pfTela, .pfLista").count(), 0, onde);
                await page.locator(mobile ? '.pfSection[data-categoria="dividas"] .odCatAbre' : '.pfMenu [data-pf-ir="dividas"]').click();
                assert.ok(await page.locator('[data-linha="pgfn_devedores"]').first().isVisible(), onde);
                assert.deepEqual(erros, [], onde);
                await page.close();
                continue;
            }

            // A capa tem a mesma altura e as mesmas posições em toda ficha, com nome curto ou comprido.
            const medida = await page.evaluate(() => {
                const topo = document.querySelector(".vHero > .vFlex").getBoundingClientRect();
                return [".pfAnel", ".vDocument", ".pfSelos", ".pfActions"].map(s => Math.round(document.querySelector(s).getBoundingClientRect().top - topo.top)).concat(Math.round(topo.height));
            });
            medidas[`${width}`] ??= medida;
            assert.deepEqual(medida, medidas[`${width}`], `${onde}: a capa mudou de lugar`);
            assert.match(await page.locator("#pfConta").innerText(), /^\d+ de \d+ Consultas Feitas\s+Faltam \d+/, onde);
            // O resumo com cor leva sinal: a cor sozinha não diz se está limpo ou pede atenção.
            assert.deepEqual(await page.locator(".pfAssunto small[data-tom]").evaluateAll(els => els.filter(el => !el.querySelector("svg")).map(el => el.textContent)), [], onde);
            await foto("capa");
            await cabe("capa");

            if (lida === vazia) {
                assert.equal(await page.locator("[data-pf-objetivo]").count(), 4, onde);
                assert.equal(await page.locator(".pfSelos").innerText(), "", `${onde}: ficha sem consulta não tem aviso`);
                if (digitados.length) {
                    await abrir("identidade");
                    const campo = secao("identidade").locator("[data-fp-campo]").filter({ hasText: "Órgão Expedidor" });
                    assert.match(await campo.innerText(), /SSP <b>SP<\/b>/, `${onde}: o texto digitado não vira marcação`);
                    assert.match(await campo.innerText(), /Informado por Você/, onde);
                    await cabe("identidade");
                    await voltar();
                }
                if (mobile || !digitados.length) {
                    await page.locator('[data-pf-objetivo="0"]').click();
                    const gaveta = painel.filter({ hasText: "Alugar um Imóvel" });
                    await gaveta.waitFor();
                    assert.doesNotMatch(await gaveta.innerText(), /renda_presumida/, `${onde}: fonte restrita fora do objetivo`);
                }
                assert.deepEqual(erros, [], onde);
                await page.close();
                console.log("Ficha por dentro", cena, width, tema, "OK");
                continue;
            }

            // O topo tem um aviso só. Os valores ficam na lista e dentro dele.
            assert.match(await page.locator(".pfSelos").innerText(), cena === "obito" ? /^Óbito e Mais \d+$/ : /^\d+ Pontos de Atenção$/, onde);
            assert.equal(await page.locator(".pfSelos > *").count(), 1, onde);
            assert.ok(await page.locator(".pfSelo > span").evaluate(el => el.scrollWidth <= el.clientWidth), `${onde}: o aviso cabe inteiro`);
            await page.locator("[data-pf-atencao]").click();
            assert.match(await painel.innerText(), cena === "obito" ? /14\/03\/2024\s+Óbito Registrado/ : /R\$\s[\d.]+,\d{2}\s+Dívida com a União/, onde);
            await fechar();
            assert.ok(!await page.locator("#pfV4").getByText(/\bVivo\b/).count(), onde);
            if (!mobile) assert.ok(await page.locator(".pfPes").evaluate(el => el.getBoundingClientRect().bottom <= innerHeight), `${onde}: a lista cabe sem rolar`);

            for (const chave of categorias) {
                await abrir(chave);
                if (chave === "credito") assert.match(await secao(chave).locator(".pfResposta").innerText(), /^Score (Baixo|Médio), \d+ Negativações$/, onde);
                else if (chave !== "localizar" && chave !== "vinculos") assert.equal(await secao(chave).locator(".pfResposta").innerText(), lida.menu[chave].texto, onde);
                assert.ok(await secao(chave).evaluate(el => el.scrollHeight < 2600), `${onde} ${chave}: comprida demais`);
                // O selo é a peça canônica: mesma altura, canto e ícone, e a mesma palavra sempre no mesmo estado.
                assert.deepEqual(await secao(chave).locator(".odSelo:visible").evaluateAll(l => l.map(e => {
                    const c = getComputedStyle(e), certo = { "Nada Consta": "ok", "Efeito de Negativa": "ok", Positiva: "at", "Sem Resposta": "nao", "Não Consultado": "falta" }[e.innerText.trim()];
                    return e.offsetHeight === 28 && c.borderRadius === "8px" && e.querySelector("svg").getBoundingClientRect().width === 16
                        && e.innerText.trim() !== "Negativa" && (!certo || certo === e.dataset.estado) ? null : `${e.innerText} ${e.dataset.estado} ${e.offsetHeight} ${c.borderRadius} ${e.querySelector("svg").getBoundingClientRect().width}`;
                }).filter(Boolean)), [], `${onde} ${chave}: selo fora do padrão`);
                // Uma coluna só em qualquer largura: nenhum resultado divide a linha com outro.
                assert.ok(await secao(chave).locator(".fqQuadro .fqCaixa").evaluateAll(l => l.every(caixa =>
                    new Set([...caixa.querySelectorAll(".fqLinha")].map(e => Math.round(e.getBoundingClientRect().left))).size <= 1)), `${onde} ${chave}: lista em uma coluna`);
                // No pé, o anterior e o próximo, na ordem do menu. O primeiro assunto não tem anterior.
                const posicao = categorias.indexOf(chave), pe = secao(chave).locator(".pfVizinhos");
                assert.deepEqual(await pe.locator("button").evaluateAll(l => l.map(b => [b.querySelector("em").textContent, b.dataset.pfIr])),
                    [posicao && ["Anterior", categorias[posicao - 1]], categorias[posicao + 1] ? ["Próximo", categorias[posicao + 1]] : ["Voltar", "resumo"]].filter(Boolean), `${onde} ${chave}: vizinhos`);
                if (posicao) {
                    await pe.getByRole("button", { name: "Anterior" }).click();
                    const volta = secao(categorias[posicao - 1]).locator(".pfVizinhos");
                    await volta.getByRole("button", { name: "Próximo" }).click();
                    await pe.waitFor();
                    await page.locator(mobile ? "#content" : ".pfQuadro").evaluate(el => { el.scrollTop = el.scrollHeight; });
                    await foto(chave + "-pe");
                    await page.locator(mobile ? "#content" : ".pfQuadro").evaluate(el => { el.scrollTop = 0; });
                }
                await cabe(chave);
                await foto(chave);
                if (mobile) {
                    assert.match(await page.locator("#studioHeading .studioTitle").innerText(), /\d{3}\.\d{3}|\d{2}\.\d{3}/, `${onde}: o documento aparece no topo`);
                    const [conta, lupa] = await Promise.all(["#pfContaTopo", "#pfLupa"].map(s => page.locator(s).boundingBox()));
                    assert.equal(conta.height, lupa.height, `${onde}: contador e lupa da mesma altura`);
                }
                await voltar();
            }

            // O que falta no assunto é um botão só, à vista, e a escolha fica na gaveta. Nada de linha Não Consultado solta.
            await abrir("dividas");
            const falta = secao("dividas").locator("[data-fq-falta]");
            assert.match(await falta.innerText(), /^Falta Consultar \d+\s[^]*Protestos em Cartório[^]*Escolher$/, onde);
            assert.ok(await falta.evaluate(el => !el.closest("details") && el.getBoundingClientRect().bottom < innerHeight), `${onde}: à vista sem rolar`);
            assert.equal(await secao("dividas").locator("[data-fq-marca]").count(), 0, onde);
            assert.ok(await secao("dividas").locator('.fqQuadro .odLogo img[src*="pgfn"]').count(), `${onde}: a logo oficial na linha`);
            if (cena === "pessoa") {
                // Cada fonte abre o total, os registros em uma linha e o que fazer, sem repetir o nome da fonte.
                const quadro = secao("dividas").locator(".fqQuadro");
                await quadro.getByRole("button", { name: /Protestos em Cartório[^]*2\.610,00/ }).click();
                const aberto = painel.filter({ hasText: "Protestos em Cartório" });
                await aberto.getByText("3 Protestos, de 12/2025 a 06/2026").waitFor();
                await aberto.getByText("Todos de R$ 870,00. Podem ser parcelas da mesma dívida.").waitFor();
                assert.match(await aberto.locator(".frDebito").first().innerText(), /^Protesto de 12\/06\/2026\s+Campinas, SP\s+R\$\s*870,00$/, onde);
                assert.doesNotMatch(await aberto.innerText(), /Não Informada|com a data de cada protesto/, onde);
                await foto("divida-protestos");
                await fechar();
                await quadro.getByRole("button", { name: /Pendências Federais[^]*1\.003,18/ }).click();
                const cadin = painel.filter({ hasText: "Pendências Federais" });
                assert.match(await cadin.locator(".frDebito").last().innerText(), /^Pendência de 01\/04\/2026\s+Dívida ativa da União \(PGFN\)\s+R\$\s*793,18$/, onde);
                await cadin.getByText("Esta fonte não diz qual é o tributo.").waitFor();
                await cadin.getByRole("button", { name: /Consultar Devedores da União/ }).waitFor();
                await foto("divida-cadin");
                await fechar();
                // A curva fica à vista, na altura de uma linha, sem empurrar a lista das fontes.
                const curva = secao("dividas").locator(".frCurva");
                assert.match(await curva.innerText(), onde.includes(" 320 ") ? /^Como Cresceu$/ : /Como Cresceu\s+2 registros desde 03\/2022/, onde);
                assert.ok((await curva.boundingBox()).height <= 84, `${onde}: curva baixa`);
            }
            // O dado que diverge aparece uma vez só, no próprio campo, e vem primeiro no grupo.
            assert.equal(await secao("identidade").locator(".fqLinha", { hasText: "Diverge" }).count(), 0, onde);
            if (["cheia", "pessoa"].includes(cena)) assert.ok(await secao("identidade").locator("[data-fp-campo] .odSelo", { hasText: "Diverge" }).count(), onde);
            assert.ok(await secao("identidade").locator(".fpCampos").evaluateAll(l => l.every(g => {
                const d = [...g.children].map(c => c.textContent.includes("Diverge"));
                return d.lastIndexOf(true) === d.filter(Boolean).length - 1;
            })), `${onde}: divergência primeiro`);
            // O score aparece uma vez, com a faixa. O que falta vem depois do resultado, em toda categoria.
            assert.equal(await secao("credito").locator(".fcScore").count(), 1, onde);
            assert.equal(await secao("credito").locator(".fqLinha:not(.fcScore)", { hasText: /^Score/ }).count(), 0, onde);
            assert.equal(await page.locator(".pfTela .fqFalta").count(), 0, `${onde}: Falta Consultar antes do resultado`);
            assert.ok(await page.locator(".pfDepois > .fqFalta").count(), onde);
            // Toda linha de resultado da ficha tem a logo do órgão ou o ícone da categoria.
            assert.equal(await page.locator(".fqQuadro:not(.fcTela) .fqLinha").evaluateAll(l => l.filter(e => !e.querySelector(".odLogo, .odCategoria")).length), 0, `${onde}: linha sem figura`);
            for (const [chave, marca] of [["credito", "boavista"], ["integridade", "govbr"], ["integridade", "tcu"]])
                assert.ok(await secao(chave).locator(`.fqQuadro .odLogo img[src*="${marca}"]`).count(), `${onde}: falta a logo ${marca}`);
            assert.ok(await page.locator('#pfTempo .odLogo img[src*="pgfn"]').count(), `${onde}: histórico com a logo do órgão`);
            await falta.click();
            await painel.filter({ hasText: "Completar Dívidas e Protestos" }).waitFor();
            await foto("marcada");
            await fechar();
            await voltar();

            if (cena === "cheia") {
                // Muitos registros abrem em grupo, com filtro, doze por vez. Voltar mantém o filtro.
                await abrir("certidoes");
                const situacoes = secao("certidoes").locator(".fqQuadro > .fqGrupo");
                assert.deepEqual(await situacoes.locator("h3").allTextContents(), ["Positivas6", "Vencidas71", "Sem Resposta5", "Em Dia38"], onde);
                assert.deepEqual(await situacoes.evaluateAll(l => l.map(s => s.querySelectorAll(".fqLinha").length)), [6, 3, 3, 3], onde);
                const marca = await situacoes.locator(".fqLinha").evaluateAll(l => l.filter(e => !e.querySelector(".odLogo, .odCategoria")).length);
                assert.equal(marca, 0, `${onde}: toda certidão tem logo ou ícone`);
                await situacoes.nth(1).evaluate(e => e.scrollIntoView({ block: "center" }));
                await foto("vencidas");
                await situacoes.filter({ hasText: "Vencidas" }).getByRole("button", { name: "Ver Todas as 71" }).click();
                await painel.locator("input[type=search], .fqFiltro").first().waitFor();
                assert.equal(await painel.locator(".fqCaixa .fqLinha:visible").count(), 12, onde);
                await foto("grupo");
                await painel.locator(".fqFiltro").fill("fiscal 33");
                await painel.locator(".fqCaixa .fqLinha:visible").click();
                assert.equal(await painel.locator("dd .odSelo").innerText(), "Nada Consta", onde);
                await foto("item");
                await painel.locator('[data-a="back"]').click();
                assert.equal(await painel.locator(".fqFiltro").inputValue(), "fiscal 33", onde);
                await fechar();
                await voltar();
                // A escolha entre duas versões vai para o servidor.
                await abrir("identidade");
                await secao("identidade").locator("[data-fp-campo]").filter({ hasText: "Mãe" }).click();
                await painel.locator(".fpVariantes").waitFor();
                await foto("diverge");
                await painel.getByRole("button", { name: "Esta É a Certa" }).last().click();
                await painel.waitFor({ state: "hidden" });
                assert.deepEqual(gravados.find(g => g.campos_escolhidos)?.campos_escolhidos, { mae: "Helena A. Vasconcelos" }, onde);
                await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
                if (mobile && !await page.locator(".pfAssuntos").first().isVisible()) await voltar();
                await abrir("bens");
                // Cada imóvel é uma linha. As etapas ficam na gaveta.
                assert.equal(await secao("bens").locator(".fqGrupo .fqLinha:visible").count(), 6, onde);
                assert.equal(await secao("bens").locator(".fqPassos").count(), 0, onde);
                await secao("bens").locator(".fqGrupo .fqLinha").first().click();
                await painel.locator(".fqPassos").waitFor();
                assert.ok(await painel.locator(".fpMaquete svg").isVisible(), `${onde}: o desenho do imóvel`);
                assert.equal(await painel.locator(".odSelo", { hasText: /^Penhora$/ }).count(), 1, `${onde}: cada ônus uma vez`);
                await painel.locator("[data-fp-consulta]").first().waitFor();
                assert.match(await painel.innerText(), /Imóvel 1 de 18[\s\S]*mas está com penhora\.[\s\S]*Consulte de novo antes de fechar negócio[\s\S]*Ler Matrícula de Novo[\s\S]*Dívida Garantida\s+R\$ 90\.000,00/, onde);
                assert.match(await painel.innerText(), /Abrir Imóvel/, onde);
                assert.ok(await painel.locator(".fpBem").evaluate(el => [...el.querySelectorAll("*")]
                    .every(f => f.getBoundingClientRect().right <= el.getBoundingClientRect().right)), `${onde}: o cartão do imóvel não vaza`);
                await painel.locator("[data-fp-consulta]").first().waitFor();
                await foto("bem");
                assert.ok(await painel.getByRole("button", { name: "Imóvel Anterior" }).isDisabled(), onde);
                await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.getByText("Imóvel 2 de 18").waitFor();
                assert.match(await painel.locator(".fqPrincipal").innerText(), /Ler Matrícula\s+R\$/, onde);
                assert.ok((await painel.locator(".fqPrincipal").boundingBox()).height < 60, `${onde}: nome e preço na mesma linha`);
                // O preparo não aparece, e o que falta diz o dado. Informar o CIB guarda no imóvel e libera o preço.
                const oferta = nome => painel.locator("[data-fp-consulta]", { hasText: nome });
                await oferta("Riscos do Terreno").waitFor();
                assert.deepEqual(await painel.locator("[data-fp-consulta] b").allInnerTexts(), ["Riscos do Terreno", "Certidão Oficial", "Cadastro na Receita"], onde);
                assert.match(await oferta("Certidão Oficial").innerText(), /Desde R\$ 36,72/, onde);
                assert.ok(await painel.locator(".fqExtra").evaluate(el => [...el.querySelectorAll("*")]
                    .every(f => f.getBoundingClientRect().right <= el.getBoundingClientRect().right + 1)), `${onde}: as consultas do imóvel não vazam`);
                await foto("bem-falta");
                await oferta("Cadastro na Receita").click();
                await painel.getByLabel("CIB").fill("ABCD1234");
                await painel.getByRole("button", { name: "Salvar" }).click();
                await painel.getByText("Imóvel 2 de 18").waitFor();
                await oferta("Cadastro na Receita").getByText("R$ 0,50").waitFor();
                assert.deepEqual(gravados.at(-1), { campo: "cib", valor: "ABCD1234" }, onde);
                await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.getByText("Para ler a matrícula, informe: Cartório.").waitFor();
                assert.ok(await painel.getByRole("button", { name: "Ler Matrícula" }).isEnabled(), onde);
                await foto("bem-motivo");
                await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.getByText("e não tem penhora.").waitFor();
                assert.equal(await painel.locator(".fpAvisoBem").count(), 0, `${onde}: leitura recente não avisa`);
                await oferta("Riscos do Terreno").waitFor();
                await foto("bem-livre");
                for (let n = 0; n < 2; n++) await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.getByText("Imóvel da União, em uso no nome desta pessoa.").waitFor();
                assert.equal(await painel.locator(".fqPassos").count() + await painel.getByRole("button", { name: "Ler Matrícula" }).count(), 0, `${onde}: imóvel da União não pede matrícula`);
                for (let n = 0; n < 2; n++) await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.locator(".fqPrincipal").getByText("Desde R$ 11,35").waitFor();
                await foto("bem-preco");
                assert.ok(await painel.locator(".fqPrincipal").evaluate(b => b.scrollWidth <= b.clientWidth && [...b.children]
                    .every(f => f.getBoundingClientRect().right <= b.getBoundingClientRect().right)), `${onde}: o preço cabe no botão`);
                assert.ok(await painel.locator(".fqPreco").evaluateAll(l => l.every(p => p.getClientRects().length === 1 && p.clientHeight < 34)), `${onde}: o preço fica em uma linha`);
                assert.ok(await painel.locator(".fqPrincipal").evaluate(b => {
                    const nome = document.createRange();
                    nome.selectNodeContents(b.querySelector(".fqTexto b"));
                    return nome.getBoundingClientRect().right < b.querySelector(".fqPreco").getBoundingClientRect().left;
                }), `${onde}: o nome não encosta no preço`);
                await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.getByText("Quem confirma o dono é a matrícula.").waitFor();
                await painel.locator(".fqPrincipal").getByText("R$").waitFor();
                assert.match(await painel.locator(".fqPrincipal").innerText(), /Achar Matrícula/, onde);
                await oferta("Situação Fiscal do Imóvel").waitFor();
                await foto("bem-iptu");
                assert.equal(await painel.getByText("Rua Rio Amazonas, 17", { exact: true }).count(), 1, `${onde}: o endereço sai uma vez`);
                await painel.getByText("00000000000001234").scrollIntoViewIfNeeded();
                await foto("bem-iptu-endereco");
                // Busca no cartório já feita: o botão abre o resultado e não cobra outra.
                for (let n = 0; n < 2; n++) await painel.getByRole("button", { name: "Próximo Imóvel" }).click();
                await painel.getByRole("button", { name: "Ver Busca no Cartório" }).waitFor();
                assert.doesNotMatch(await painel.locator(".fqPrincipal").innerText(), /R\$/, onde);
                assert.ok(await painel.getByRole("button", { name: "Ver Busca no Cartório" }).isEnabled(), onde);
                await foto("bem-iptu-feita");
                await fechar();
                await secao("bens").getByRole("button", { name: "Ver Todos os 18" }).click();
                await painel.locator(".fqLinha").first().waitFor();
                assert.match(await painel.innerText(), /12 de 18|18/, onde);
                await fechar();
                await voltar();
                await abrir("historico");
                assert.equal(await page.locator("#pfTempo li").count(), 6, onde);
                assert.ok(await page.locator("#pfMeses .fqLinha").count() >= 2, `${onde}: o resto fica por mês`);
                await foto("historico");
                await cabe("historico");
                await page.locator("#pfMeses .fqLinha").first().click();
                await painel.locator(".fqFiltro").waitFor();
                await fechar();
                await voltar();
            }

            if (cena === "pessoa") {
                // Depois do toque em Ligar, um toque guarda como foi. No computador, Ligar fica na capa e no painel do contato.
                await abrir("localizar");
                const ligar = (width > 760 ? page.locator(".pfFalar") : secao("localizar")).locator('[data-fp-tipo="Ligação"]').first();
                assert.equal(await ligar.getAttribute("href"), "tel:+5511988881111", onde);
                assert.equal(await secao("localizar").locator('[data-fp-tipo="WhatsApp"]').first().getAttribute("href"), "https://wa.me/5511988881111", onde);
                await ligar.evaluate(a => { a.addEventListener("click", e => e.preventDefault(), { once: true }); a.click(); });
                const barra = page.locator(".ctPergunta");
                await barra.getByRole("button", { name: "Não Atendeu", exact: true }).waitFor();
                await foto("como-foi");
                await barra.getByRole("button", { name: "Não Atendeu", exact: true }).click();
                await page.waitForFunction(() => document.querySelector("#pfNote").value.includes("Não Atendeu"));
                assert.match(gravados.at(-1).nota, /Ligação, Não Atendeu: \(11\) 98888-1111$/, onde);
                await secao("localizar").locator(".ctAbre .odSelo", { hasText: "Sem Resposta" }).waitFor();
                await foto("contato-marcado");
                // O endereço abre com a rua no título e o resto em uma linha, sem repetir o texto colado.
                const casa = secao("localizar").locator('[data-ct-objetivo="encontrar"]');
                assert.match(await casa.innerText(), /Rua das Acácias, 120\s+Bloco B Ap 22, Vila Nova, São Paulo\/SP, 01409-000/, onde);
                await casa.getByRole("button", { name: "Detalhes" }).click();
                await painel.getByText("Bloco B Ap 22, Vila Nova, São Paulo/SP, 01409-000", { exact: true }).waitFor();
                await foto("endereco");
                await fechar();
                await voltar();
                await page.locator("[data-pf-anotar]:visible").first().click();
                assert.equal(await painel.getByRole("button", { name: /Atendeu/ }).count(), 0, `${onde}: Anotar é só escrever`);
                await painel.locator("textarea").fill("Pediu retorno na segunda");
                await foto("anotar");
                await painel.getByRole("button", { name: "Salvar" }).click();
                await painel.waitFor({ state: "hidden" });
                assert.match(gravados.at(-1).nota, /Pediu retorno na segunda$/, onde);
                // Uma busca só, na ficha e no que dá para consultar, sem ligar para acento.
                await page.locator("[data-pf-buscar]").click();
                await painel.locator("input").fill("divida uniao");
                await painel.getByText("Dívida", { exact: false }).first().waitFor();
                await foto("busca");
                await painel.locator("input").fill("protesto");
                await painel.getByText("Dá para Consultar").waitFor();
                await fechar();
                await page.locator("#pfNovas").click();
                await painel.getByText("O Que Mudou").waitFor();
                await foto("novidades");
                await fechar();
                assert.ok(!await page.locator("#pfNovas").isVisible(), `${onde}: vista, a novidade some`);
                assert.ok(gravados.some(g => g.visita), `${onde}: guarda a visita`);
            }
            if (cena === "pessoa") {
                // Ficha ou caso de outra conta: diz que não achou, sem culpar a sessão nem oferecer tentar de novo.
                for (const [rota, titulo, volta] of [["perfil", "Ficha Não Encontrada", "Ver Pessoas"], ["caso", "Caso Não Encontrado", "Ver Casos"]]) {
                    await page.evaluate(r => { location.hash = r; }, `#${rota}/9999`);
                    await conteudo.getByText(titulo).waitFor();
                    assert.ok(await conteudo.getByRole("link", { name: volta }).isVisible(), onde);
                    assert.equal(await conteudo.getByText(/sessão|Tentar de Novo/).count(), 0, `${onde}: ${titulo}`);
                    await foto("nao-encontrada-" + rota);
                }
            }
            assert.deepEqual(erros, [], onde);
            await page.close();
            console.log("Ficha por dentro", cena, width, tema, "OK");
        }
    } finally {
        await browser.close();
    }
}
