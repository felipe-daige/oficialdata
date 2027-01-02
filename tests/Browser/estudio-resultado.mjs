import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, separadoresVisiveis } from "./estudio-componentes.mjs";

// Tela de resultado por pessoa na gaveta. O formato das respostas segue ResultadoPorPessoa e LoteEstudio.
const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
// Capturas só com ESTUDIO_CAPTURAS=<pasta>, como em estudio-familias-telas.mjs.
const capturas = process.env.ESTUDIO_CAPTURAS;
if (capturas) mkdirSync(capturas, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

const fonte = (chave, nome, orgao, logo, estado, tom, fato, extra = {}) => ({
    chave, nome, orgao, logo, estado, tom, fato, frase: "Nenhuma ocorrência no recorte consultado.", data: "2026-12-24",
    comprovante_url: null, resultado_id: 9001, linhas: [], itens: [], ...extra,
});
const cndFederal = fonte("cnd_federal", "Certidão de Débitos Federais", "Receita Federal e PGFN", "images/orgaos/receita-federal.svg",
    "Nada Consta", "ok", "Nada Consta", { comprovante_url: "/app/consulta/resultado/9001/comprovante/cnd_federal",
        pdf: "/app/consulta/resultado/9001/comprovante/cnd_federal", emissao: "24/12/2026",
        linhas: [{ icone: "certificado", rotulo: "Certidão", valor: "Negativa" }, { icone: "relogio", rotulo: "Válida até", valor: "22/06/2027" }] });
const cndt = fonte("cndt", "Certidão Negativa de Débitos Trabalhistas", "Tribunal Superior do Trabalho", "images/orgaos/tst.png",
    "Nada Consta", "ok", "Nada Consta");
const civel = fonte("certidao_tjsp_civel", "Certidão Cível do TJSP", "Tribunal de Justiça de São Paulo", "images/orgaos/tjsp.png",
    "Nada Consta", "ok", "Nada Consta");
const pgfnLimpa = fonte("pgfn_devedores", "Lista de Devedores da PGFN", "Procuradoria-Geral da Fazenda Nacional", "images/orgaos/pgfn.png",
    "Nada Consta", "ok", "Nada Consta");
const protestoLimpo = fonte("protestos", "Protestos em Cartório", "Cartórios de Protesto (CENPROT)", "images/orgaos/cenprot.png",
    "Nada Consta", "ok", "Nada Consta");
const processosTjsp = (estado, tom, fato, itens = []) => fonte("tjsp_esaj_primeiro_grau", "Processos no TJSP, 1º grau",
    "Tribunal de Justiça de São Paulo", "images/orgaos/tjsp.png", estado, tom, fato, { itens });

const mariana = {
    chave: "p:501", pessoa_id: 501, documento: "39053344705", pj: false, nome: "Mariana Costa Ribeiro", rotulo: null,
    processos: { "10001234520258260114": { papel: "cobrada", ativo: true }, "10045678920248260100": { papel: "cobrada" } },
    nivel: "restricao", veredito: "Protesto de R$ 4.320,00, em 14/08/2026 e parte ré em 2 processos",
    achados: [
        { chave: "protestos", assunto: "protestos", titulo: "Protesto de R$ 4.320,00, em 14/08/2026", frase: "1 protesto, o Mais Recente em 14/08/2026.",
            selo: "Consta", tom: "restricao", nome: "Protestos em Cartório", orgao: "Cartórios de Protesto (CENPROT)",
            logo: "images/orgaos/cenprot.png", data: "2026-12-24", onde: "1º Tabelionato de Campinas", quando: "14/08/2026", ref: null, resultado_id: 9001 },
        { chave: "tjsp_esaj_primeiro_grau", assunto: "processos", titulo: "Cobrança", frase: "TJSP, 2ª Vara Cível de Campinas",
            selo: "Parte ré", tom: "alerta", nome: "Processos no TJSP, 1º grau", orgao: "Tribunal de Justiça de São Paulo",
            logo: "images/orgaos/tjsp.png", data: "12/03/2025", ref: "1000123-45.2025.8.26.0114", resultado_id: 9001 },
        { chave: "tjsp_esaj_primeiro_grau", assunto: "processos", titulo: "Despejo por Falta de Pagamento",
            frase: "TJSP, 5ª Vara Cível do Foro Central", selo: "Parte ré", tom: "alerta", nome: "Processos no TJSP, 1º grau",
            orgao: "Tribunal de Justiça de São Paulo", logo: "images/orgaos/tjsp.png", data: "03/11/2024",
            ref: "1004567-89.2024.8.26.0100", resultado_id: 9001 },
    ],
    assuntos: [
        { chave: "imoveis", titulo: "Imóveis", fontes: [
            fonte("pesquisa_previa_bens", "Pesquisa Prévia de Imóveis", "Registro de Imóveis do Brasil (ONR)", "images/orgaos/onr.svg",
                "Encontrado", "info", "1 Imóvel", { linhas: [{ icone: "casa", rotulo: "Matrículas", valor: "1" }],
                    itens: ["SP, Campinas, 2º Registro de Imóveis, Matrícula 45.210"] }),
            fonte("registradores_matricula", "Matrícula do Imóvel", "Registro de Imóveis do Brasil (ONR)", "images/orgaos/onr.svg",
                "Em Andamento", "info", "Em Andamento", { frase: "A fonte recebeu o pedido e ainda prepara a resposta." }),
        ] },
        { chave: "dividas", titulo: "Dívidas", fontes: [pgfnLimpa] },
        { chave: "protestos", titulo: "Protestos", fontes: [fonte("protestos", "Protestos em Cartório", "Cartórios de Protesto (CENPROT)",
            "images/orgaos/cenprot.png", "Consta", "restricao", "Protesto de R$ 4.320,00, em 14/08/2026", {
                frase: "1 protesto, o Mais Recente em 14/08/2026.",
                comprovante_url: "/app/consulta/resultado/9001/comprovante/protestos",
                linhas: [{ icone: "lista", rotulo: "Protestos", valor: "1" }, { icone: "dinheiro", rotulo: "Valor Somado", valor: "R$ 4.320,00" }],
                itens: ["1º Tabelionato de Campinas, R$ 4.320,00, 14/08/2026"] })] },
        { chave: "certidoes", titulo: "Certidões", fontes: [cndFederal, cndt, civel] },
        { chave: "processos", titulo: "Processos", fontes: [
            processosTjsp("Encontrado", "info", "2 Processos", ["Cobrança, 1000123-45.2025.8.26.0114", "Despejo, 1004567-89.2024.8.26.0100"]),
            fonte("tjmg_eproc_primeiro_grau", "Processos no TJMG, 1º grau", "Tribunal de Justiça de Minas Gerais", "images/orgaos/tjmg.png",
                "Fora do Ar", "neutro", "Sem Resposta", { frase: "A fonte não respondeu no momento da consulta." }),
        ] },
    ],
    contagem: { fontes: 9, achados: 3, sem_resposta: 2 },
};
const empresa = {
    chave: "p:502", pessoa_id: 502, documento: "11222333000181", pj: true, nome: "Ribeiro Lima Comércio Ltda", rotulo: null,
    nivel: "restricao", veredito: "Há Dívida Ativa",
    achados: [{ chave: "pgfn_devedores", assunto: "dividas", titulo: "Há Dívida Ativa", frase: "Dívidas com a União em cobrança pela PGFN.",
        selo: "Consta", tom: "restricao", nome: "Lista de Devedores da PGFN", orgao: "Procuradoria-Geral da Fazenda Nacional",
        logo: "images/orgaos/pgfn.png", data: "2026-12-24", ref: null, resultado_id: 9002 }],
    assuntos: [
        { chave: "familia", titulo: "Sócios", fontes: [fonte("cadastro", "Cadastro Nacional da Pessoa Jurídica", "Receita Federal",
            "images/orgaos/receita-federal.svg", "Encontrado", "info", "Empresa Ativa")] },
        { chave: "dividas", titulo: "Dívidas", fontes: [fonte("pgfn_devedores", "Lista de Devedores da PGFN",
            "Procuradoria-Geral da Fazenda Nacional", "images/orgaos/pgfn.png", "Consta", "restricao", "Há Dívida Ativa")] },
        { chave: "protestos", titulo: "Protestos", fontes: [protestoLimpo] },
        { chave: "certidoes", titulo: "Certidões", fontes: [fonte("cnd_federal", "Certidão de Débitos Federais", "Receita Federal e PGFN",
            "images/orgaos/receita-federal.svg", "Sem Emissão", "alerta", "Sem Emissão"), cndt] },
    ],
    contagem: { fontes: 5, achados: 1, sem_resposta: 1 },
};
const rafael = {
    chave: "p:503", pessoa_id: 503, documento: "11144477735", pj: false, nome: "Rafael Ribeiro Lima", rotulo: null,
    nivel: "limpo", veredito: "Nada de atenção nas 6 fontes", achados: [],
    assuntos: [
        { chave: "dividas", titulo: "Dívidas", fontes: [pgfnLimpa] },
        { chave: "protestos", titulo: "Protestos", fontes: [protestoLimpo] },
        { chave: "certidoes", titulo: "Certidões", fontes: [cndFederal, cndt, { ...civel, estado: "Fora do Ar", tom: "neutro", fato: "Sem Resposta" }] },
        { chave: "processos", titulo: "Processos", fontes: [processosTjsp("Não Encontrado", "neutro", "Não Encontrado")] },
    ],
    contagem: { fontes: 6, achados: 0, sem_resposta: 1 },
};
const lote = (id, pessoas, manchete) => {
    const pessoas_atencao = pessoas.filter(p => p.achados.length).length;
    if (pessoas.length > 1 && pessoas_atencao) manchete = pessoas_atencao + " de " + pessoas.length + " Pessoas Pedem Cuidado";
    const fontes = pessoas.reduce((n, p) => n + p.contagem.fontes, 0);
    const numero = id.toLocaleString("pt-BR");
    const achados = pessoas.reduce((n, p) => n + p.contagem.achados, 0);
    return { lote: { id, numero, criado_em: "2026-12-24T15:00:00-03:00", final: true, pessoas: pessoas.length, fontes,
        achados, manchete, pessoas_atencao, falhas: 0,
        apoio: "Consulta nº " + numero + ", " + fontes + " fontes, " + achados + " pontos de atenção" },
    pessoas };
};
const nomes = [["Carla Mendes", "restricao"], ["João Pereira", "alerta"], ["Bruno Alves", "limpo"], ["Diego Rocha", "limpo"],
    ["Elisa Prado", "limpo"], ["Fábio Nunes", "limpo"], ["Gisele Ramos", "limpo"], ["Ana Souza", "limpo"]];
const documentos = ["87516233004", "73282366043", "34871234055", "65930844017", "21467985002", "90812276031", "45678912306", "52998224725"];
for (let i = 9; i <= 18; i++) {
    nomes.push(["Pessoa Exemplo " + i, "limpo"]);
    documentos.push(String(10000000000 + i));
}
const dezoito = nomes.map(([nome, nivel], i) => ({
    ...rafael, chave: "p:" + (600 + i), pessoa_id: 600 + i, documento: documentos[i], nome, nivel,
    veredito: nivel === "limpo" ? "Nada de atenção nas 6 fontes" : "Parte ré em 1 processo",
    achados: nivel === "limpo" ? [] : [mariana.achados[1]], contagem: { ...rafael.contagem, achados: Number(nivel !== "limpo") },
}));
const placa = {
    chave: "r:7001", pessoa_id: null, documento: null, pj: false, nome: null, rotulo: "Placa ABC1D23", nivel: "limpo",
    veredito: "Nada de atenção na 1 fonte", achados: [],
    assuntos: [{ chave: "veiculos", titulo: "Veículos", fontes: [fonte("veicular_buskar_total", "Dados do Veículo", "Base Comercial", null,
        "Encontrado", "info", "1 Veículo", { itens: ["ABC1D23, Fiat Argo, 2021"] })] }],
    inventario: { quantidade: 1, imoveis: 0, veiculos: 1 }, contagem: { fontes: 1, achados: 0, sem_resposta: 0 },
};
// Base Privada sozinha é Vínculos; com o Cadastro Quod vazio, Contatos veio vazio.
const privada = fonte("investigativa_cpf", "Base Privada", "Base Comercial", null, "Encontrado", "info", "2 Contatos");
const quodVazio = fonte("cadastro_quod", "Cadastro Quod", "Base Comercial", null, "Não Encontrado", "neutro", "Não Encontrado");
const contatosPrivada = [{ tipo: "telefone", valor: "11987654321", fonte: "investigativa_cpf" },
    { tipo: "email", valor: "paulo@example.com", fonte: "investigativa_cpf" }];
const alvoContatos = (id, nome, fontes) => ({
    chave: "p:" + id, pessoa_id: id, documento: id === 520 ? "86288366757" : "24843803483", pj: false, nome, rotulo: null,
    nivel: "limpo", veredito: "Nada de atenção nas " + fontes.length + " fontes", achados: [],
    assuntos: [{ chave: "onde", titulo: "Onde Encontrar", fontes }], contagem: { fontes: fontes.length, achados: 0, sem_resposta: 0 },
});
const paulo = alvoContatos(520, "Paulo Henrique Dias", [privada]);
const lucia = alvoContatos(521, "Lúcia Tavares", [quodVazio, privada]);
mariana.dividas = { quantidade: 1, centavos: 432000, origens: ["CENPROT"], buscou: true, respondeu: true };
mariana.inventario = { quantidade: 1, imoveis: 1, veiculos: 0, locais: ["Campinas/SP"], buscou: true, respondeu: true };
mariana.bens = [{ ...mariana.assuntos[0].fontes[0], titulo: "Matrícula 45.210", frase: "Campinas/SP", ref: "45.210",
    tom: "info", selo: "Encontrado" }];
cndFederal.validade = "22/06/2027";
// O recorte de LoteEstudio para uma pessoa: o que o próximo passo lê.
const detalhe = (extra = {}) => ({
    contatos: [], processos: [], motivo: "Cobrança extrajudicial do contrato de locação",
    resumo: { consultado_em: "2026-12-24T18:00:00+00:00", enderecos: 0, telefones: 0, emails: 0, processos: 0, previstas: 0, feitas: 0,
        tribunais_com_processo: 0, tribunais: [], falhas: [], inconclusivos: [], certidoes: 0, negativas: 0, positivas: 0,
        indeterminadas: 0, dividas: 0, credores: 0, total_aberto: null, imoveis: 0, empresas: 0, veiculos: 0, socios: 0,
        empresas_vinculos: 0, parentes: 0, pistas: 0, sem_resultados: [] },
    certidoes: [], dividas: [], bens: { imoveis: [], empresas: [], veiculos: [], veiculos_manutencao: false },
    vinculos: { socios: [], empresas: [], parentes: [], pistas: [] },
    credito: { score: null, renda: null, cpf_situacao: null, obito: null }, ...extra,
});
const detalhes = {
    "p:501": detalhe({
        processos: [
            { numero: "1000123-45.2025.8.26.0114", classe: "Cobrança", tribunal: "TJSP", fonte: "tjsp_esaj_primeiro_grau" },
            { numero: "1004567-89.2024.8.26.0100", classe: "Despejo", tribunal: "TJSP", fonte: "tjsp_esaj_primeiro_grau" },
        ],
        certidoes: [{ chave: "cnd_federal", estado: "negativa" }, { chave: "cndt", estado: "negativa" }],
        dividas: [{ fonte: "protestos", credor: "1º Tabelionato de Campinas", valor: 4320 }, { fonte: "pgfn_devedores", nada: true }],
    }),
    "p:502": detalhe({ dividas: [{ fonte: "pgfn_devedores", credor: "PGFN", valor: 18900 }] }),
    "p:503": detalhe({ certidoes: [{ chave: "cnd_federal", estado: "negativa" }] }),
    "r:7001": detalhe(),
    "p:530": detalhe({
        contatos: [{ tipo: "endereco", valor: "Rua das Flores, 10, Campinas/SP", fonte: "cadastro_quod", rua: "Rua das Flores, 10", bairro: "Jardim Botânico", complemento: "Apto 31", cep: "13000-000", cidade: "Campinas", uf: "SP", visto_em: "2026-11-02" }],
        processos: Array.from({ length: 1017 }, (_, i) => ({ numero: String(i).padStart(7, "0") + "-45.2025.8.26.0100", classe: i % 2 ? "Execução Fiscal" : "Procedimento Comum Cível",
            tribunal: i % 3 ? "TJSP" : "TJMG", fonte: i % 3 ? "tjsp_esaj_primeiro_grau" : "tjmg_eproc_primeiro_grau" })),
        vinculos: { socios: [], parentes: [], pistas: [], empresas: Array.from({ length: 24 }, (_, i) => ({ cnpj: String(11222333000100 + i),
            razao_social: i === 3 ? "Comércio de Materiais de Construção Nova Esperança do Vale do Paraíba e Região Metropolitana Ltda" : "Empresa Exemplo " + (i + 1) + " Ltda",
            situacao: i > 18 ? "Baixada" : "Ativa", fonte: "participacao_societaria", socios: i === 7 ? ["PEDRO EXEMPLO"] : [] })) },
        credito: { score: { valor: 412, faixa: null }, negativacoes: null, destaque: "Não Informado", apoio: "Score 412", renda: null, obito: null, cpf_situacao: { fonte: "cadastro_pf", situacao: "REGULAR" } },
    }),
    "p:520": detalhe({ contatos: contatosPrivada }),
    "p:521": detalhe({ contatos: contatosPrivada }),
};
Object.assign(detalhes["p:501"].resumo, { processos: 2, previstas: 2, feitas: 2, tribunais: [{ sigla: "TJSP", n: 2 }],
    falhas: [{ fonte: "tjmg_eproc_primeiro_grau", sigla: "TJMG", grau: 1 }] });
Object.assign(detalhes["p:530"].resumo, { processos: 1017, previstas: 2, feitas: 2, pesquisas: [{ fonte: "tjsp_esaj_primeiro_grau", limitada: true }] });
// Uma busca de tribunal inconclusiva impede o "processos veio vazio" de Rafael.
detalhes["p:503"].resumo = { ...detalhes["p:503"].resumo, previstas: 1, feitas: 1,
    inconclusivos: [{ fonte: "busca_processual_nacional", sigla: "TJBA", grau: 1 }] };
// Todas as categorias, com números no limite, e uma fonte que saiu do registro.
const cheia = {
    sexo: "f",
    processos: Object.fromEntries(detalhes["p:530"].processos.slice(1).map((x, i) => [
        x.numero.replace(/\D/g, ""), { papel: i === 699 ? "cobrada" : "autora", ativo: i === 699 },
    ])),
    chave: "p:530", pessoa_id: 530, documento: "15350946056", pj: false, rotulo: null, nivel: "restricao", veredito: "", achados: [
        { ...mariana.bens[0], titulo: "Matrícula 99", ref: "99", bem_id: "matricula:99", frase: "Salvador/BA", selo: "Penhora", tom: "alerta" }],
    nome: "Maria Aparecida dos Santos Albuquerque de Oliveira Figueiredo Cavalcanti de Vasconcelos Montenegro Neta Exemplo",
    bens: Array.from({ length: 37 }, (_, i) => ({ ...mariana.bens[0], titulo: "Matrícula " + (100 + i), ref: String(100 + i), bem_id: "matricula:" + (100 + i),
        frase: i % 5 ? "Campinas/SP" : "Salvador/BA" })),
    inventario: { quantidade: 20608, imoveis: 20608, veiculos: 0, locais: ["Campinas/SP"], buscou: true, respondeu: true },
    dividas: { quantidade: 9, centavos: 1284567890, origens: ["CENPROT"], buscou: true, respondeu: true },
    assuntos: [{ chave: "outras", titulo: "Outras", fontes: [
        fonte("cadastro_pf", "Situação do CPF", "Receita Federal", null, "Encontrado", "info", "Encontrado"),
        fonte("cadastro_quod", "Cadastro Quod", "Base Comercial", null, "Encontrado", "info", "Encontrado"),
        fonte("participacao_societaria", "Participação Societária", "Receita Federal", null, "Encontrado", "info", "24 Participações"),
        { ...mariana.assuntos[0].fontes[0], fato: "20.608 Imóveis" },
        fonte("protestos", "Protestos em Cartório", "CENPROT", null, "Consta", "restricao", "Protesto de R$ 12.845.678,90"),
        fonte("credito_score_pf", "Score de Crédito", "Base Comercial", null, "Encontrado", "info", "Encontrado"),
        processosTjsp("Encontrado", "info", "678 Processos"),
        fonte("tjmg_eproc_primeiro_grau", "Processos no TJMG, 1º grau", "Tribunal de Justiça de Minas Gerais", null, "Encontrado", "info", "339 Processos"),
        ...Array.from({ length: 27 }, (_, i) => fonte("cnd_estadual:" + "ACALAMAPBACEDFESGOMAMGMSMTPAPBPEPIPRRJRNRORRRSSCSESPTO".slice(i * 2, i * 2 + 2), "Certidão Estadual " + i, "Secretaria da Fazenda", null,
            i < 3 ? "Consta" : "Nada Consta", i < 3 ? "restricao" : "ok", i < 3 ? "Consta" : "Nada Consta")),
        fonte("ofac_sancoes", "Lista da OFAC", "Tesouro dos Estados Unidos", null, "Não Encontrado", "neutro", "Não Encontrado"),
        fonte("fonte_que_saiu", "Fonte Antiga", "Órgão Antigo", null, "Encontrado", "info", "1 Registro"),
    ] }], contagem: { fontes: 37, achados: 5, sem_resposta: 0 },
};
// Ninguém respondeu, e nada encontrado: os dois nunca se confundem.
const muda = { ...rafael, chave: "p:531", pessoa_id: 531, assuntos: rafael.assuntos.map(a => ({ ...a,
    fontes: a.fontes.map(f => ({ ...f, estado: "Fora do Ar", tom: "neutro", fato: "Sem Resposta" })) })) };
const vazia = { ...rafael, chave: "p:532", pessoa_id: 532, assuntos: [
    { chave: "imoveis", titulo: "Imóveis", fontes: [fonte("pesquisa_previa_bens", "Pesquisa Prévia de Imóveis", "ONR", null, "Não Encontrado", "neutro", "Nenhuma matrícula localizada")] },
    ...rafael.assuntos.map(a => ({ ...a, fontes: a.fontes.map(f => f.estado === "Fora do Ar" ? civel : f) }))] };
detalhes["p:531"] = detalhe();
detalhes["p:532"] = detalhe();
const lotes = {
    1340: lote(1340, [cheia], "5 Pontos de Atenção"),
    1350: lote(1350, [muda], "Nada de Atenção"),
    1360: lote(1360, [vazia], "Nada de Atenção"),
    1284: lote(1284, [mariana, empresa, rafael], "4 pontos de atenção"),
    1300: lote(1300, dezoito, "2 pontos de atenção"),
    1310: lote(1310, [placa], "Nada de Atenção"),
    1320: lote(1320, [paulo, lucia], "Nada de atenção"),
    1330: lote(1330, [mariana], "3 Pontos de Atenção"),
};

for (const p of dezoito) detalhes[p.chave] = detalhe();
const fichas = Object.fromEntries([mariana, empresa, rafael, ...dezoito, paulo, lucia, cheia, muda, vazia].map(p => [p.pessoa_id, { p: { id: p.pessoa_id, documento: p.documento, nome: p.nome } }]));

async function testar(width, tema) {
    const height = width < 720 ? 844 : 900, celular = width < 720, nome = `${width}x${height}-${tema}`;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: tema === "escuro" ? "reduce" : "no-preference", locale: "pt-BR" });
    const erros = [], downloads = { lote: 0, ficha: 0 };
    p.setDefaultTimeout(15000);
    p.on("pageerror", e => { erros.push(e.message); console.error(e.stack); });
    await p.route("**/*", route => {
        const req = route.request();
        const { hostname, pathname, searchParams } = new URL(req.url());
        const json = body => route.fulfill({ json: body });
        if (hostname !== "localhost") { erros.push("Acesso externo " + hostname); return route.abort(); }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(dados.atalhos);
        if (pathname === "/app/consulta/lote/1284/status") return json({ rede: { alvos: [{ fontes: [
            { chave: "registradores_matricula", estado: "sucesso" }] }] } });
        const resultado = pathname.match(/^\/app\/investigacao\/estudio\/consultas\/lote\/(\d+)\/resultado$/);
        if (resultado) return lotes[resultado[1]] ? json(lotes[resultado[1]]) : route.fulfill({ status: 404, json: { message: "Não encontrado" } });
        const pessoa = pathname.match(/^\/app\/investigacao\/estudio\/consultas\/lote\/\d+\/pessoa\/([pdr]:\w+)$/);
        if (pessoa && detalhes[pessoa[1]]) return json(detalhes[pessoa[1]]);
        if (pathname.endsWith("/processos")) {
            const item = { id: "10001234520258260114", cnj: "10001234520258260114", numero: "1000123-45.2025.8.26.0114", fonte: "tjsp_esaj_primeiro_grau",
                tribunal: "TJSP", lado: "re", detalhado: true, classe: "Procedimento Comum Cível", ativo: true, carteira: { id: 7, monitorado: true } };
            return json({ total: 1, publicado: null, achados: 1, detalhados: 1, contagens: { ativos: 1, re: 1, autora: 0, sem_lado: 0, tribunais: [{ nome: "TJSP", n: 1 }] },
                resumo: { recentes: 0, parados: 0, mesmo_nome: null, detalhados: 1 }, inicio: 0, itens: [item] });
        }
        const pdf = (nome) => route.fulfill({ status: 200, body: "%PDF-1.4 teste", headers: {
            "Content-Type": "application/pdf", "Content-Disposition": `attachment; filename="${nome}"` } });
        if (pathname === "/app/consulta/lote/1284/baixar") {
            const vez = downloads.lote++;
            if (vez === 0) return pdf("resultado_lote_1284.pdf");
            if (vez === 1) return route.fulfill({ status: 202, contentType: "text/html",
                body: "<p data-aviso-download>O PDF deste lote está sendo montado. Ele fica em Meus Arquivos em alguns minutos.</p>" });
            return route.fulfill({ status: 429, json: { message: "Too Many Attempts." } });
        }
        if (pathname === base + "/ficha/501/pdf")
            return downloads.ficha++ ? route.fulfill({ status: 429, json: { message: "Too Many Attempts." } }) : pdf("ficha-pessoa-39053344705.pdf");
        const ficha = pathname.match(/^\/app\/investigacao\/estudio\/ficha\/(\d+)$/);
        if (ficha && fichas[ficha[1]]) return json(fichas[ficha[1]]);
        // Na página, o próximo passo é o de verdade. Sem estas amostras ele não sugere nada.
        if (/\/(catalogo\/\d+|consultas\/alvos)$/.test(pathname)) return route.fulfill({ status: 404, json: { message: "Sem amostra" } });
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const fotografar = async etapa => {
        if (!capturas) return;
        await p.evaluate(() => document.fonts.ready);
        await p.screenshot({ path: `${capturas}/${etapa}-${nome}.png`, animations: "disabled" });
    };
    const conferirTela = async etapa => {
        const separadores = await separadoresVisiveis(p, etapa);
        assert.deepEqual(separadores, [], "Separadores visíveis");
        const texto = await g.innerText();
        assert.doesNotMatch(texto, /undefined|null|NaN|\[object Object\]/u, etapa);
        await g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
            // Animação de um menu já fechado fica parada e nunca termina.
            .filter(a => Number.isFinite(a.effect.getComputedTiming().endTime) && a.effect.target.checkVisibility()).map(a => a.finished)));
        const medidas = await g.evaluate(d => {
            const corpo = d.querySelector(".corpo");
            const pequenos = [...d.querySelectorAll(":is(.corpo, .pe) :is(button, a, input, [role=button])")]
                .filter(el => el.checkVisibility())
                .map(el => [el.textContent.trim() || el.getAttribute("aria-label"), el.getBoundingClientRect()])
                .filter(([, r]) => r.width < 44 || r.height < 44).map(([t, r]) => `${t} ${Math.round(r.width)}x${Math.round(r.height)}`);
            const letras = [...d.querySelectorAll(":is(.corpo, .pe) *")].filter(el => el.checkVisibility() &&
                [...el.childNodes].some(n => n.nodeType === 3 && n.data.trim()) && parseFloat(getComputedStyle(el).fontSize) < 14)
                .map(el => el.textContent.trim().slice(0, 40));
            return { excesso: corpo.scrollWidth - corpo.clientWidth, pequenos, letras };
        });
        assert.ok(medidas.excesso <= 1, etapa + " rola na horizontal");
        if (celular) assert.deepEqual(medidas.pequenos, [], etapa + ": alvos menores que 44 px");
        assert.deepEqual(medidas.letras, [], etapa + ": texto abaixo de 14 px");
    };
    // O mesmo resultado em página própria (#resultado/{id}).
    async function emPagina() {
        const pg = p.locator(".rpPagina");
        const ir = async (id, hash = "#resultado/" + id) => {
            await p.evaluate(h => { location.hash = h; }, hash);
            await pg.locator(".rpPaginaTopo h2", { hasText: lotes[id].lote.manchete }).waitFor();
        };
        const pronta = () => p.waitForFunction(() => document.querySelector(".rpPagina .rpPessoa") && !document.querySelector(".rpPagina .rpEspera"));
        const abertas = () => pg.locator(".odCat[data-aberta]").evaluateAll(l => l.map(x => x.dataset.categoria));
        const abrirCategoria = chave => pg.locator(`.odCat[data-categoria="${chave}"] .odCatAbre`).click();
        const conferir = async etapa => {
            assert.doesNotMatch(await pg.innerText(), /undefined|null|NaN|\[object Object\]/u, etapa);
            assert.deepEqual(await separadoresVisiveis(p, etapa), []);
            const m = await p.evaluate(celular => {
                const tela = document.querySelector("#content"), vistos = [...tela.querySelectorAll("*")].filter(el => el.checkVisibility());
                return { excesso: tela.scrollWidth - tela.clientWidth,
                    letras: vistos.filter(el => [...el.childNodes].some(n => n.nodeType === 3 && n.data.trim()) &&
                        parseFloat(getComputedStyle(el).fontSize) < 14).map(el => el.textContent.trim().slice(0, 40)),
                    pequenos: celular ? vistos.filter(el => el.matches("button, a, input")).map(el => [el.textContent.trim(), el.getBoundingClientRect()])
                        .filter(([, r]) => r.width < 44 || r.height < 44).map(([t, r]) => t + " " + r.width + "x" + r.height) : [] };
            }, celular);
            assert.ok(m.excesso <= 1, etapa + " rola na horizontal");
            assert.deepEqual(m.letras, [], etapa + ": texto abaixo de 14 px");
            assert.deepEqual(m.pequenos, [], etapa + ": alvos menores que 44 px");
        };

        await ir(1284);
        await pronta();
        assert.equal(await p.locator('#routes a[aria-current="page"]').getAttribute("href"), "#consultas");
        assert.equal(await p.locator("#studioHeading h1").innerText(), "Resultado");
        assert.ok(await p.locator("#studioHeading h1").evaluate(h => h.getBoundingClientRect().height < 30), "O título fica em uma linha");
        assert.equal(await pg.locator(".rpFicha").count(), 3);
        assert.equal(await g.count(), 0, "A página não abre a gaveta");
        // No computador, abre na primeira categoria que pede atenção. No celular, tudo fechado.
        assert.deepEqual(await abertas(), celular ? [] : ["dividas"]);
        await conferir("página");
        await fotografar("pagina");
        // Os efeitos são os do Estúdio e valem também na página.
        if (tema === "claro") assert.deepEqual(await pg.locator("[data-cascata]").first().evaluate(el => {
            const s = getComputedStyle(el);
            return [s.animationName, s.animationDuration];
        }), [celular ? "gaveta-surge" : "gaveta-veu", "0.28s"]);
        const acoes = pg.locator(".odAcoes");
        await acoes.locator("summary").click();
        await acoes.locator(".odAcoesLista").waitFor();
        assert.deepEqual(await acoes.locator(".odAcao b").allInnerTexts(), ["Nova Consulta", "Gerar PDF da Ficha"]);
        await acoes.locator(".odAcoesLista").evaluate(l => Promise.all(l.getAnimations().map(a => a.finished)));
        assert.ok(await acoes.locator(".odAcoesLista").evaluate(l => {
            const r = l.getBoundingClientRect();
            return r.top >= 0 && r.bottom <= innerHeight + 1 && l.contains(document.elementFromPoint(r.x + r.width / 2, r.bottom - 30));
        }), "O menu da página cabe na tela e fica por cima");
        await fotografar("pagina-menu");
        await p.keyboard.press("Escape");
        if (!celular) {
            const alturas = await pg.locator(".odCat").evaluateAll(l => l.map(x => Math.round(x.getBoundingClientRect().height)));
            assert.ok(alturas.every(h => h <= 60), "Linhas da lista com a mesma altura: " + alturas);
        }
        await abrirCategoria("certidoes");
        assert.deepEqual(await abertas(), ["certidoes"]);
        if (!celular) {
            await abrirCategoria("certidoes");
            assert.deepEqual(await abertas(), ["certidoes"], "Há sempre uma categoria aberta ao lado");
        }
        // A fonte abre na gaveta, e fechar devolve a página como estava.
        await pg.locator('.odCat[data-aberta] .rpFonte').first().click();
        await g.locator(".rpFolha").waitFor();
        assert.match(await p.evaluate(() => location.hash), /^#consulta\/1284\//);
        await pg.evaluate(el => { el.dataset.fundo = "mantido"; });
        await g.locator('[data-a="back"]').click();
        await p.waitForFunction(() => location.hash === "#resultado/1284" && !document.querySelector("dialog.gaveta[open]"));
        await p.waitForTimeout(100);
        assert.equal(await pg.getAttribute("data-fundo"), "mantido", "Fechar a fonte não remonta a página");
        assert.deepEqual(await abertas(), ["certidoes"]);
        // Trocar de pessoa.
        await pg.locator(".rpFicha").nth(2).click();
        await pronta();
        assert.equal(await pg.locator(".rpCabecalho h3").innerText(), "Rafael Ribeiro Lima");
        // Muitas fontes: a lista de categorias não cresce, e a categoria ganha busca e filtros.
        await ir(1340);
        await pronta();
        const cheias = await pg.locator(".odCat").evaluateAll(l => l.map(x => [x.dataset.categoria, x.querySelectorAll(".rpFonte").length, !!x.querySelector(".rpBusca")]));
        assert.ok(cheias.length <= 10 && cheias.every(([, n, busca]) => busca === (n >= (celular ? 6 : 7)) || n === 6), JSON.stringify(cheias));
        const [chave] = cheias.find(([, , busca]) => busca);
        await abrirCategoria(chave);
        const aberta = pg.locator(`.odCat[data-categoria="${chave}"]`);
        await conferir("página cheia");
        await fotografar("pagina-cheia");
        if (!celular) {
            const [lista, painel, tela] = await aberta.evaluate(x => [x.parentElement.getBoundingClientRect().bottom,
                x.querySelector(".odCatCorpo").getBoundingClientRect().bottom, document.querySelector("#content").getBoundingClientRect().bottom]);
            assert.ok(painel <= lista + 1 && painel <= tela + 1, "O painel rola por dentro e não passa da tela");
        }
        await aberta.locator(".rpBusca").fill("zzz");
        await aberta.getByText("Nenhuma fonte com essa busca.").waitFor();
        await aberta.locator(".rpBusca").fill("");
        const filtro = aberta.locator(".odPilula").nth(1);
        if (await filtro.count()) {
            const n = Number((await filtro.locator(".num").innerText()).replace(/\D/g, ""));
            await filtro.click();
            assert.equal(await aberta.locator(".rpFonte").count(), n);
        }
        // Muitas pessoas começam pela lista.
        await ir(1300);
        assert.equal(await pg.locator(".rpOpcao").count(), 18);
        await conferir("página com muitas pessoas");
        await fotografar("pagina-pessoas");
        await pg.locator(".rpOpcao").first().click();
        await pronta();
        // Consulta inexistente.
        await p.evaluate(() => { location.hash = "#resultado/999"; });
        await pg.getByText("Não Foi Possível Carregar").waitFor();
        // Da gaveta, Abrir em Tela Cheia leva à página na mesma pessoa.
        await p.evaluate(() => { location.hash = "#consulta/1284"; });
        await g.locator(".rpFicha").nth(1).click();
        await g.locator(".odAcoes > summary").click();
        await g.getByRole("link", { name: "Abrir em Tela Cheia" }).click();
        await pg.locator(".rpCabecalho h3", { hasText: "Ribeiro Lima" }).waitFor();
        assert.match(await p.evaluate(() => location.hash), /^#resultado\/1284\/p:/);
        await p.waitForFunction(() => !document.querySelector("dialog.gaveta[open]"));
        await p.evaluate(() => { location.hash = "#inicio"; });
        await p.locator(".goals").waitFor();
        console.log("Resultado em página própria", nome, "OK");
    }
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded", timeout: 90000 });
        await p.locator(".goals").waitFor();
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await emPagina();
        await p.evaluate(() => {
            const icone = chave => {
                const t = document.createElement("template");
                t.innerHTML = window.iconeEstudio(chave);
                return t.content.firstElementChild;
            };
            const api = async path => {
                const r = await fetch("/app/investigacao/estudio" + path, { headers: { Accept: "application/json" } });
                if (!r.ok) throw Error("HTTP " + r.status);
                return r.json();
            };
            window.chamadas = { proximo: [], fonte: [], nova: [], avisos: [] };
            const familias = window.estudioFamilias({ api, gaveta: window.EstudioGaveta, icone, icon: window.iconeEstudio,
                esc: s => s, fmt: s => s });
            window.resultadoEstudio = window.estudioResultado({
                gaveta: window.EstudioGaveta, icone, api, familias, toast: msg => window.chamadas.avisos.push(msg),
                lerStatus: (id, signal) => window.recusa !== undefined ? (window.recusa++, Promise.reject(Error("Status indisponível")))
                    : window.chegou && id === 1284 ? fetch("/app/consulta/lote/" + id + "/status", { signal }).then(r => r.json()) : null,
                novaConsulta: pessoa => window.chamadas.nova.push(pessoa.chave),
                abrirFonte: info => {
                    window.chamadas.fonte.push({ id: info.id, pessoa: info.pessoa, fonte: info.fonte, unicaPessoa: info.unicaPessoa });
                    info.folha();
                },
                async proximoPasso(o) {
                    const vazia = r => r.dados.fontes.length > 0 && r.dados.fontes.every(f => f.texto === "Nada Consta");
                    const registro = { familias: o.resultados.map(r => r.familia).sort(), motivo: o.motivo,
                        vazias: o.resultados.filter(r => r.dados.final && !r.dados.erro && vazia(r)).map(r => r.familia).sort(),
                        processos: o.resultados.find(r => r.familia === "processos")?.dados.detalhe.processos.length,
                        contatos: o.resultados.find(r => r.familia === "localizar")?.dados.detalhe.contatos.length };
                    window.chamadas.proximo.push(registro);
                    const ficha = await o.ficha();
                    registro.ficha = ficha?.p.id ?? null;
                    registro.caso = ficha?.p.casoId ?? null;
                    registro.outra = (await o.ficha(999999)) ?? null;
                    if (!o.atual()) return;
                    const card = document.createElement("aside");
                    card.className = "proximoPasso";
                    card.dataset.origem = "bens";
                    card.innerHTML = `<span class="iconeProximo"></span><div><span class="rotuloProximo">Próximo Passo</span>
                        <b>Pedir a Matrícula</b><span class="apoio">Confira a titularidade e os ônus do imóvel.</span></div>
                        <button type="button">Pedir</button>`;
                    card.querySelector(".iconeProximo").append(icone("registro"));
                    o.colocar(card);
                },
            });
        });
        const chamadas = () => p.evaluate(() => structuredClone(window.chamadas));

        // Lote de 3 pessoas: abre na mais grave.
        await p.evaluate(() => window.resultadoEstudio.abrir(1284));
        await g.locator(".rpPessoa").waitFor();
        await p.waitForFunction(() => document.querySelector(".gt h2").textContent === "2 de 3 Pessoas Pedem Cuidado");
        assert.equal(await g.locator(".kick").innerText(), "Consulta nº 1.284, 20 fontes, 4 pontos de atenção");
        const fichinhas = g.locator(".rpFicha");
        assert.equal(await fichinhas.count(), 3);
        assert.deepEqual(await fichinhas.evaluateAll(b => b.map(x => x.getAttribute("aria-pressed"))), ["true", "false", "false"]);
        const cabecalho = g.locator(".rpCabecalho");
        assert.equal(await cabecalho.locator("h3").innerText(), "Mariana Costa Ribeiro");
        assert.equal(await cabecalho.locator(".rpDoc").innerText(), "CPF 390.533.447-05");
        // Uma linha por categoria consultada, fechada, na ordem da ficha.
        const categoria = chave => g.locator(`.odCat[data-categoria="${chave}"]`);
        const valores = () => g.locator(".odCat").evaluateAll(l => l.map(x => [x.querySelector(".odCatNome").textContent,
            x.querySelector(".odCatValor").textContent.replace(/\s/g, " "), x.querySelector(".odCatValor").dataset.tom]));
        const prontas = () => p.waitForFunction(() => !document.querySelector(".rpEspera") && document.querySelector(".odCatValor"));
        const abrir = async chave => {
            await categoria(chave).locator(".odCatAbre").click();
            await p.waitForFunction(c => {
                const x = document.querySelector(`.odCat[data-categoria="${c}"]`);
                return x.hasAttribute("data-aberta") && !x.querySelector(".odCatCorpo").getAnimations().length;
            }, chave);
        };
        const alturas = async () => new Set(await g.locator(".odCatAbre").evaluateAll(l => l.map(x => Math.round(x.getBoundingClientRect().height))));
        await prontas();
        assert.deepEqual(await valores(), [["Bens", "1 Imóvel", "achou"], ["Dívidas e Protestos", "R$ 4.320,00", "at"],
            ["Processos", "2 Processos", "achou"], ["Certidões", "3 Negativas", "ok"]]);
        assert.deepEqual([...await alturas()], [celular ? 66 : 72]);
        assert.equal(await g.locator(".odCat[data-aberta]").count(), 0);
        // Toda linha usa o selo único do Estúdio, no mesmo tamanho.
        assert.deepEqual(await g.locator(".odCatValor").evaluateAll(l => l.map(x => x.querySelector(".odSelo")?.dataset.estado || "")),
            ["achou", "at", "achou", "ok"]);
        assert.equal(await g.locator(".rpPe").innerText(), "1 fonte sem resposta, 1 fonte em andamento");
        assert.equal(await g.locator(".rpFaixas, .rpCobertura, .rpAchados, .rpVeredito").count(), 0);
        await conferirTela("fechado " + nome);
        await fotografar("resultado");

        // O próximo passo mora na categoria de onde saiu, uma vez por pessoa.
        await abrir("bens");
        await categoria("bens").locator(".proximoPasso").waitFor();
        assert.equal(await g.locator(".proximoPasso").count(), 1);
        assert.equal(await categoria("bens").locator(".ufMapa.comImovel").innerText(), "SP\n1");
        await fotografar("bens");
        let registro = (await chamadas()).proximo;
        assert.equal(registro.length, 1);
        // Famílias das fontes da própria pessoa. A matrícula em andamento conta, mas não decide.
        assert.deepEqual(registro[0].familias, ["bens", "certidoes", "dividas", "matricula", "processos"]);
        assert.deepEqual(registro[0].vazias, ["certidoes"]);
        assert.equal(registro[0].caso, null, "Sem caso, o passo não leva caso");
        assert.equal(registro[0].processos, 2);
        assert.equal(registro[0].ficha, 501);
        assert.equal(registro[0].outra, null);
        assert.equal(registro[0].motivo, "Cobrança extrajudicial do contrato de locação");

        // Abrir uma linha não fecha a outra. Só a certidão arquivada ganha o PDF na linha.
        await abrir("dividas");
        const pecaDividas = categoria("dividas").locator(".creditoCompleta");
        assert.match(await pecaDividas.locator(".creditoTotal").innerText(), /Total em Aberto[\s\S]*4\.320,00[\s\S]*1 Registro em 1 Cartório/);
        assert.equal(await pecaDividas.locator(".creditoScore").count(), 0);
        assert.match(await pecaDividas.locator(".creditoCredor").innerText(), /^1º Tabelionato de Campinas\s+R\$\s*4\.320,00$/);
        assert.equal(await pecaDividas.locator(".creditoAbrirCredor").count(), 0);
        await abrir("processos");
        await abrir("certidoes");
        assert.equal(await g.locator(".odCat[data-aberta]").count(), 4);
        assert.equal(await g.locator(".rpFonte").count(), 9);
        const linhaFonte = chave => g.locator(`.rpFonte[data-fonte="${chave}"]`);
        assert.equal(await linhaFonte("tjsp_esaj_primeiro_grau").locator(".apoio").innerText(), "2 Processos");
        assert.equal(await linhaFonte("cndt").locator(".rpSelo").innerText(), "Nada Consta");
        assert.equal(await linhaFonte("tjmg_eproc_primeiro_grau").locator(".rpSelo").innerText(), "Sem Resposta");
        assert.equal(await linhaFonte("registradores_matricula").locator(".rpSelo").innerText(), "Consultando");
        assert.match(await linhaFonte("registradores_matricula").innerText(), /Te avisamos quando chegar/);
        assert.equal(await linhaFonte("cnd_federal").locator(".apoio").innerText(), "Emitida em 24/12/2026, Válida até 22/06/2027");
        const pdfNaLinha = categoria("certidoes").getByRole("link", { name: "PDF de Certidão de Débitos Federais" });
        assert.equal(await pdfNaLinha.getAttribute("href"), "/app/consulta/resultado/9001/comprovante/cnd_federal?preview=1");
        assert.equal(await pdfNaLinha.getAttribute("target"), "_blank");
        assert.equal(await categoria("certidoes").locator(".rpPdf").count(), 1);
        assert.equal(await categoria("processos").locator(".rpTodos").innerText(), "Ver os 2 Processos");
        if (tema === "escuro") assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true })
            .filter(a => a.playState === "running").map(a => a.animationName)), []);
        await conferirTela("aberto " + nome);
        await categoria("processos").evaluate(el => el.scrollIntoView({ block: "start" }));
        await p.mouse.move(0, 0);
        await fotografar("resultado-aberto");
        await g.locator(".corpo").evaluate(c => { c.scrollTop = 0; });

        // Rodapé: ficha da pessoa e menu de ações.
        const rodape = g.locator(".pe");
        assert.equal(await rodape.getByRole("link", { name: "2 Comprovantes" }).count(), 1);
        assert.equal(await rodape.getByRole("link", { name: "Abrir na Ficha" }).getAttribute("href"), "#perfil/501");
        // O menu de três pontos é a peça comum: caixa para cima no computador, folha no celular.
        const mais = rodape.locator(".odAcoes > summary"), menu = rodape.locator(".odAcoesLista");
        assert.equal(await menu.isVisible(), false);
        await mais.click();
        await menu.waitFor();
        assert.deepEqual(await menu.locator(".odAcao b").allInnerTexts(),
            ["Abrir em Tela Cheia", "Nova Consulta", "Gerar PDF da Ficha"]);
        await menu.evaluate(l => Promise.all(l.getAnimations().map(a => a.finished)));
        const caixa = await menu.evaluate(l => ({ ...l.getBoundingClientRect().toJSON(), folha: getComputedStyle(l).position === "fixed" }));
        assert.equal(caixa.folha, celular);
        assert.ok(caixa.top >= 0 && caixa.bottom <= height + 1 && caixa.left >= 0 && caixa.right <= width + 1, "O menu cabe na tela");
        assert.equal(await menu.locator(".odAcao").first().evaluate(b => {
            const r = b.getBoundingClientRect();
            return b.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
        }), true, "O menu fica por cima do conteúdo");
        await p.keyboard.press("Escape");
        assert.equal(await rodape.locator(".odAcoes[open]").count(), 0);
        assert.equal(await g.count(), 1, "O Esc fecha só o menu, a gaveta continua");
        await mais.click();
        assert.equal(await menu.getByRole("link", { name: "Gerar PDF da Ficha" }).getAttribute("href"), base + "/ficha/501/pdf");
        assert.equal(await rodape.getByRole("link", { name: "2 Comprovantes" }).getAttribute("href"), "/app/consulta/lote/1284/baixar?pessoa=p%3A501");
        await conferirTela("menu " + nome);
        await fotografar("menu");
        await p.keyboard.press("Escape");
        // Os PDFs saem por download e a gaveta fica aberta: pronto, na fila (202) ou limite (429).
        const endereco = p.url();
        const baixarComprovantes = async () => {
            await rodape.getByRole("link", { name: "2 Comprovantes" }).click();
        };
        let [arquivo] = await Promise.all([p.waitForEvent("download"), baixarComprovantes()]);
        assert.equal(arquivo.suggestedFilename(), "resultado_lote_1284.pdf");
        await menu.waitFor({ state: "hidden" }); // O menu fecha depois da escolha.
        await baixarComprovantes();
        await p.waitForFunction(() => window.chamadas.avisos.some(a => a.includes("sendo montado")));
        await baixarComprovantes();
        await p.waitForFunction(() => window.chamadas.avisos.includes("Muitos pedidos seguidos. Aguarde um minuto e tente novamente."));
        await mais.click();
        [arquivo] = await Promise.all([p.waitForEvent("download"), menu.getByRole("link", { name: "Gerar PDF da Ficha" }).click()]);
        assert.equal(arquivo.suggestedFilename(), "ficha-pessoa-39053344705.pdf");
        await mais.click();
        await menu.getByRole("link", { name: "Gerar PDF da Ficha" }).click();
        await p.waitForFunction(() => window.chamadas.avisos.filter(a => a.startsWith("Muitos pedidos")).length === 2);
        assert.deepEqual(downloads, { lote: 3, ficha: 2 });
        assert.equal(p.url(), endereco, "Nenhum download troca a página");
        assert.equal(await g.locator(".rpPessoa").count(), 1, "A gaveta continua com o resultado");
        assert.ok((await chamadas()).avisos.includes("Gerando o PDF da ficha."));
        await menu.waitFor({ state: "hidden" });
        await mais.click();
        await menu.getByRole("button", { name: "Nova Consulta" }).click();
        assert.deepEqual((await chamadas()).nova, ["p:501"]);

        // Troca de pessoa.
        await fichinhas.nth(1).click();
        assert.deepEqual(await fichinhas.evaluateAll(b => b.map(x => x.getAttribute("aria-pressed"))), ["false", "true", "false"]);
        assert.equal(await cabecalho.locator("h3").innerText(), "Ribeiro Lima Comércio Ltda");
        assert.equal(await cabecalho.locator(".rpDoc").innerText(), "CNPJ 11.222.333/0001-81");
        assert.equal(await rodape.getByRole("link", { name: "Abrir na Ficha" }).getAttribute("href"), "#perfil/502");
        await fichinhas.nth(2).click();
        assert.equal(await cabecalho.locator("h3").innerText(), "Rafael Ribeiro Lima");
        await prontas();
        // Tribunal inconclusivo e certidão fora do ar nunca viram "Nenhum" nem "Nada Consta".
        assert.deepEqual(await valores(), [["Dívidas e Protestos", "Nada Consta", "ok"], ["Processos", "Sem Resposta", "nao"],
            ["Certidões", "2 de 3", "nao"]]);
        assert.equal(await g.locator(".rpPe").innerText(), "1 fonte sem resposta");
        await conferirTela("sem achados " + nome);
        await fotografar("sem-achados");
        await p.waitForFunction(() => window.chamadas.proximo.length === 3 && window.chamadas.proximo.every(r => "outra" in r));
        await fichinhas.nth(0).click();
        await g.locator(".proximoPasso").waitFor();
        registro = (await chamadas()).proximo;
        assert.equal(registro.length, 3, "Uma chamada por pessoa aberta");
        assert.deepEqual(registro.map(r => r.ficha), [501, 502, 503]);
        // Sem Emissão na CND Federal da empresa e certidão fora do ar de Rafael impedem o "veio vazio".
        assert.deepEqual(registro[1].familias, ["certidoes", "dividas", "vinculos"]);
        assert.deepEqual(registro[1].vazias, []);
        assert.deepEqual(registro[2].familias, ["certidoes", "dividas", "processos"]);
        assert.deepEqual(registro[2].vazias, ["dividas"], "Fonte fora do ar e tribunal inconclusivo não são vazio");

        // Achado e fonte abrem o detalhe; o Voltar devolve a mesma pessoa.
        assert.equal(await g.locator(".odCat[data-aberta]").count(), 4, "As linhas abertas são de cada pessoa");
        await linhaFonte("protestos").click();
        assert.deepEqual((await chamadas()).fonte[0], { id: 1284, pessoa: "p:501", fonte: "protestos", unicaPessoa: false });
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".rpRetorno").innerText(), "Voltar para Mariana");
        assert.equal(await g.locator(".gt h2").innerText(), "Protestos em Cartório");
        assert.equal(await g.locator(".kick").innerText(), "Mariana Costa Ribeiro");
        const folha = g.locator(".rpFolha");
        assert.match(await folha.innerText(), /1 protesto, o Mais Recente em 14\/08\/2026\./u);
        assert.deepEqual(await folha.locator(".rpCampos dt").allInnerTexts(), ["Consultado em", "Protestos", "Valor Somado"]);
        assert.deepEqual(await folha.locator(".rpCampos dd").allInnerTexts(), ["24/12/2026", "1", "R$ 4.320,00"]);
        assert.deepEqual(await folha.locator(".rpItens li").allInnerTexts(), ["1º Tabelionato de Campinas, R$ 4.320,00, 14/08/2026"]);
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir Comprovante em PDF" }).getAttribute("href"),
            "/app/consulta/resultado/9001/comprovante/protestos?preview=1");
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir na Ficha" }).getAttribute("href"), "#perfil/501");
        await conferirTela("folha " + nome);
        await fotografar("folha");
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        await p.waitForFunction(() => document.querySelector(".gt h2").textContent === "2 de 3 Pessoas Pedem Cuidado");
        assert.equal(await cabecalho.locator("h3").innerText(), "Mariana Costa Ribeiro");
        await g.locator('.rpFonte[data-fonte="cndt"]').click();
        assert.deepEqual((await chamadas()).fonte[1], { id: 1284, pessoa: "p:501", fonte: "cndt", unicaPessoa: false });
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir Comprovante em PDF" }).count(), 0);
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal((await chamadas()).proximo.length, 3);

        // O imóvel abre com o que se sabe dele; o Voltar devolve a linha aberta.
        await categoria("bens").locator(".rpItem").click();
        await g.locator(".rpFolha").waitFor();
        assert.deepEqual((await g.locator(".rpCampos dd").allInnerTexts()).slice(0, 1), ["45.210"]);
        await g.locator('[data-a="back"]').click();
        await categoria("bens").locator(".rpItem").waitFor();

        // Lote de 18 pessoas: lista com busca no lugar das fichinhas.
        await g.locator(".rpVerLote").click();
        await g.locator(".rpListaPessoas").waitFor();
        assert.equal(await g.locator(".rpOpcao").count(), 3);
        assert.equal(await g.locator(".rpBotoes a").first().getAttribute("href"), "/app/consulta/lote/1284/baixar");
        await fotografar("lote-pequeno");
        await g.locator(".rpOpcao").first().click();
        await g.locator(".rpPessoa").waitFor();
        await p.evaluate(() => window.resultadoEstudio.abrir(1300));
        await g.locator(".rpListaPessoas").waitFor();
        assert.equal(await g.locator(".rpFicha").count(), 0);
        assert.equal(await g.locator(".rpPessoa").count(), 0);
        assert.equal(await g.locator(".rpOpcaoNome").first().innerText(), "Carla Mendes");
        assert.ok(await g.locator(".rpSinais [aria-label]").count() >= 8);
        await fotografar("lote");
        const busca = g.getByRole("searchbox");
        const visiveis = () => g.locator(".rpOpcao:visible .rpOpcaoNome").allInnerTexts();
        assert.equal((await visiveis()).length, 18);
        await busca.fill("joão");
        assert.deepEqual(await visiveis(), ["João Pereira"]);
        await busca.fill("529.982");
        assert.deepEqual(await visiveis(), ["Ana Souza"]);
        await conferirTela("lista " + nome);
        await fotografar("lista");
        await g.locator(".rpOpcao:visible").click();
        assert.equal(await cabecalho.locator("h3").innerText(), "Ana Souza");
        assert.equal(await cabecalho.locator(".rpDoc").innerText(), "CPF 529.982.247-25");
        await g.locator(".rpVerLote").click();
        assert.equal(await g.locator(".rpBusca").inputValue(), "529.982");


        // Alvo sem pessoa (placa): rótulo no cabeçalho, sem Ficha nem relatório.
        const antes = (await chamadas()).proximo.length;
        await p.evaluate(() => window.resultadoEstudio.abrir(1310));
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "Nada de Atenção");
        assert.equal(await g.locator(".rpFicha, .rpSeletor").count(), 0);
        assert.equal(await cabecalho.locator("h3").innerText(), "Placa ABC1D23");
        assert.equal(await cabecalho.locator(".rpDoc").count(), 0);
        // Uma categoria só já vem aberta.
        await prontas();
        assert.deepEqual(await valores(), [["Bens", "1 Veículo", "achou"]]);
        assert.equal(await g.locator(".odCat[data-aberta]").count(), 1);
        assert.equal(await g.locator(".rpPe").innerText(), "A fonte respondeu");
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir na Ficha" }).count(), 0);
        await g.locator(".odAcoes > summary").click();
        assert.equal(await g.locator(".odAcoesLista").getByRole("link", { name: "Gerar PDF da Ficha" }).count(), 0);
        assert.equal(await g.locator(".rpBotoes button:disabled").innerText(), "0 Comprovantes");
        await p.keyboard.press("Escape");
        await g.locator(".odAcoesLista").waitFor({ state: "hidden" });
        await conferirTela("placa " + nome);
        await fotografar("placa");
        await g.locator(".rpFonte").click();
        assert.deepEqual((await chamadas()).fonte.at(-1), { id: 1310, pessoa: "r:7001", fonte: "veicular_buskar_total", unicaPessoa: true });
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".pe").getByRole("link", { name: "Abrir na Ficha" }).count(), 0);
        assert.equal((await chamadas()).proximo.length, antes, "Sem ficha não há próximo passo");

        // Base Privada é Vínculos: sem Contatos para Paulo. Lúcia tem o Quod vazio e os contatos
        // da Base Privada não contam nele. O caso de origem segue no passo.
        const jaFeitas = (await chamadas()).proximo.length;
        await p.evaluate(() => window.resultadoEstudio.abrir(1320, { casoId: 77 }));
        await g.locator(".rpPessoa").waitFor();
        await p.waitForFunction(n => window.chamadas.proximo.length === n + 1 && "caso" in window.chamadas.proximo.at(-1), jaFeitas);
        await g.locator(".rpFicha").nth(1).click();
        await p.waitForFunction(n => window.chamadas.proximo.length === n + 2 && "caso" in window.chamadas.proximo.at(-1), jaFeitas);
        const [doPaulo, daLucia] = (await chamadas()).proximo.slice(jaFeitas);
        assert.deepEqual(doPaulo.familias, ["vinculos"]);
        assert.equal(doPaulo.contatos, undefined);
        assert.deepEqual(daLucia.familias, ["localizar", "vinculos"]);
        assert.deepEqual(daLucia.vazias, ["localizar"]);
        assert.equal(daLucia.contatos, 0, "Contatos da Base Privada ficam fora de Contatos");
        assert.deepEqual([doPaulo.caso, daLucia.caso], [77, 77]);

        // A resposta chega via GET, mesmo depois do fim do lote, sem remontar o cartão.
        await p.evaluate(() => window.resultadoEstudio.abrir(1284));
        await prontas();
        await abrir("bens");
        await g.locator(".rpPessoa .proximoPasso").waitFor();
        const cartao = await g.locator(".proximoPasso").elementHandle();
        const chegada = structuredClone(lotes[1284]);
        const pessoaAtual = chegada.pessoas[0];
        pessoaAtual.assuntos[0].fontes[1].estado = "Encontrado";
        Object.assign(pessoaAtual.inventario, { quantidade: 2, imoveis: 2 });
        pessoaAtual.bens.push({ ...pessoaAtual.bens[0], chave: "registradores_matricula", titulo: "Matrícula 529", ref: "529" });
        lotes[1284] = chegada;
        await p.evaluate(() => { window.chegou = true; });
        await g.locator(".rpLinhaFonte[data-novo] .rpSelo").waitFor();
        assert.equal(await categoria("bens").locator(".odCatValor").innerText(), "2 Imóveis");
        assert.equal(await categoria("bens").locator(".rpItem").count(), 2);
        assert.equal(await categoria("bens").getAttribute("data-aberta"), "", "A linha aberta continua aberta");
        assert.equal(await categoria("dividas").getAttribute("data-aberta"), null);
        assert.equal(await g.locator(".rpPe").innerText(), "1 fonte sem resposta");
        assert.equal(await cartao.evaluate(el => el.isConnected), true);
        await fotografar("chegada");
        lotes[1284] = lote(1284, [mariana, empresa, rafael], "");

        await p.evaluate(() => window.resultadoEstudio.abrir(1330));
        await g.locator(".rpPessoa").waitFor();
        await p.waitForFunction(() => document.querySelector(".gt h2").textContent === "3 Pontos de Atenção");
        assert.equal(await g.locator(".rpTopo").count(), 0);
        await conferirTela("uma pessoa " + nome);
        await fotografar("uma-pessoa");

        // Todas as categorias no limite: mesma altura, valor abreviado na linha e inteiro dentro.
        await p.evaluate(() => window.resultadoEstudio.abrir(1340));
        await g.locator(".rpPessoa").waitFor();
        await prontas();
        assert.deepEqual(await valores(), [["Identidade", "Regular", "ok"], ["Contatos", "1 Endereço", "achou"], ["Vínculos", "24 Empresas", "achou"],
            ["Bens", "20.608 Imóveis", "at"], ["Dívidas e Protestos", "R$ 12,8 milhões", "at"], ["Crédito e Renda", "Não Informado", "nao"],
            ["Processos", "1.017+ Processos", "achou"], ["Certidões", "3 de 27 Positivas", "at"], ["Integridade", "Nada Consta", "ok"],
            ["Outras Consultas", "1 Registro", "achou"]]);
        assert.deepEqual([...await alturas()], [celular ? 66 : 72]);
        assert.equal(await g.locator(".rpPe").innerText(), "37 fontes responderam");
        await conferirTela("limite " + nome);
        await fotografar("limite");
        await abrir("dividas");
        assert.equal((await categoria("dividas").locator(".creditoTotal strong").innerText()).replace(/\s/g, " "), "R$ 12.845.678,90");
        await abrir("credito");
        const credito = categoria("credito").locator(".creditoPeca");
        assert.match(await credito.innerText(), /Não Informado[\s\S]*Score de Crédito/);
        assert.match(await credito.locator(".creditoNota").innerText(), /Consulta de 24\/12\/2026/);
        await abrir("bens");
        assert.match(await categoria("bens").locator(".rpItem").first().innerText(), /Matrícula 99\s+Salvador\/BA\s+Penhora/u);
        await abrir("certidoes");
        assert.equal(await categoria("certidoes").locator(".rpFonte").count(), 6);
        await categoria("certidoes").getByRole("button", { name: "Ver as 27 Fontes" }).click();
        assert.equal(await categoria("certidoes").locator(".rpFonte").count(), 27);
        await abrir("vinculos");
        assert.equal(await categoria("vinculos").locator(".rpItem").count(), 2);
        assert.match(await categoria("vinculos").locator(".rpItem").first().innerText(), /Empresa Exemplo 8[\s\S]*Em Comum: Pedro Exemplo/u);
        assert.equal(await categoria("vinculos").locator(".rpMaisItens").innerText(), "Mais 22 Empresas");
        await conferirTela("limite aberto " + nome);
        await categoria("vinculos").evaluate(el => el.scrollIntoView({ block: "start" }));
        await fotografar("vinculos");

        // Ver todos: busca, filtros e a mesma altura em toda linha, até no nome longo.
        await categoria("vinculos").getByRole("button", { name: "Ver as 24 Empresas" }).click();
        const todos = g.locator(".rpTodosItens");
        await todos.waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "24 Empresas");
        assert.deepEqual((await todos.locator(".odPilula").allInnerTexts()).map(t => t.replace(/\s+/g, " ")), ["Tudo 24", "Em Comum 1", "Baixadas 5"]);
        assert.equal(new Set(await todos.locator(".rpItem").evaluateAll(l => l.map(x => x.offsetHeight))).size, 1);
        await conferirTela("ver todos " + nome);
        await fotografar("ver-todos");
        await todos.getByRole("button", { name: /Baixadas/ }).click();
        assert.equal(await todos.locator(".rpItem").count(), 5);
        await todos.locator(".rpBusca").fill("exemplo 24");
        assert.equal(await todos.locator(".rpItem").count(), 1);
        assert.equal(await todos.locator(".rpPe").innerText(), "1 de 24 Empresas");
        await fotografar("ver-todos-busca");
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await categoria("vinculos").getAttribute("data-aberta"), "");
        await abrir("processos");
        assert.deepEqual(await categoria("processos").locator(".rpSelosProcessos .rpSelo").allInnerTexts(),
            ["Ré em 1", "Autora em 1.015", "1 Em Andamento", "1 Lado Não Informado"]);
        await categoria("processos").getByRole("button", { name: "Ver os 1.017 Processos" }).click();
        await g.locator(".pgLinha").waitFor();
        assert.equal(await g.locator(".pgLinha").count(), 1);
        await conferirTela("lista de processos " + nome);
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        await categoria("processos").locator(".rpItem").first().click();
        await g.locator(".pgLinha").click();
        await g.locator(".pgDetalhe").waitFor();
        await conferirTela("processo " + nome);

        // Sem resposta e nada encontrado são coisas diferentes.
        lotes[1350].lote.devolvido_centavos = 230;
        await p.evaluate(() => window.resultadoEstudio.abrir(1350));
        await g.locator(".rpPessoa").waitFor();
        await prontas();
        assert.deepEqual((await valores()).map(v => v[1]), ["Sem Resposta", "Sem Resposta", "Sem Resposta"]);
        assert.equal((await g.locator(".rpPe").innerText()).replace(/\s/g, " "), "Nenhuma fonte respondeu, R$ 2,30 devolvidos");
        await fotografar("sem-resposta");
        if (await categoria("dividas").getAttribute("data-aberta") === null) await abrir("dividas");
        const dividasSemResposta = categoria("dividas").locator(".creditoTotal");
        assert.equal(await dividasSemResposta.locator("strong").innerText(), "Nenhuma Até Agora");
        assert.match(await dividasSemResposta.innerText(), /Sem Resposta/);
        await p.evaluate(() => window.resultadoEstudio.abrir(1360));
        await g.locator(".rpPessoa").waitFor();
        await prontas();
        assert.deepEqual((await valores()).map(v => v[1]), ["Nenhum", "Nada Consta", "Nenhum", "3 Negativas"]);
        assert.equal(await g.locator(".rpPe").innerText(), "Todas as fontes responderam");
        await fotografar("nada-encontrado");

        // Lote inexistente ou de outra conta.
        await p.evaluate(() => window.resultadoEstudio.abrir(999));
        await g.getByText("Não foi possível abrir o resultado desta consulta.").waitFor();
        assert.equal(await g.locator(".pe").getByRole("button", { name: "Tentar de Novo" }).count(), 1);

        // Recusa do servidor (404, 419) não se repete para sempre: três seguidas e a gaveta para de acompanhar.
        assert.ok(JSON.stringify(lotes[1284]).includes('"Em Andamento"'));
        await p.evaluate(() => { window.recusa = 0; window.resultadoEstudio.abrir(1284); });
        await p.waitForFunction(() => window.recusa >= 3);
        await p.waitForTimeout(3500);
        assert.equal(await p.evaluate(() => window.recusa), 3);
        await p.evaluate(() => { delete window.recusa; });

        assert.deepEqual(erros, []);
        console.log("Resultado na gaveta", nome, "OK");
    } finally {
        await p.close();
    }
}

try {
    for (const width of larguras([1440, 390, 320])) for (const tema of temas(["claro", "escuro"])) await testar(width, tema);
} finally {
    await browser.close();
}
