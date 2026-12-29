import "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import vm from "node:vm";

// A regra de caixa do Estúdio: siglas em maiúsculas, o resto em Capital Case.
const contexto = {};
vm.runInNewContext(readFileSync("public/js/estudio-titulos.js", "utf8"), { globalThis: contexto });
const { tituloEstudio } = contexto;

const casos = [
    ["certidão negativa de débitos trabalhistas", "Certidão Negativa de Débitos Trabalhistas"],
    ["consulta no ri de campinas", "Consulta no RI de Campinas"],
    ["lista ofac e onu", "Lista OFAC e ONU"],
    ["processo no tjsp e no trf3", "Processo no TJSP e no TRF3"],
    ["situação da ie", "Situação da IE"],
    ["ceat do trt2", "CEAT do TRT2"],
    ["conpresp, condephaat e iphan", "CONPRESP, CONDEPHAAT e IPHAN"],
    ["licença da cetesb", "Licença da CETESB"],
    ["avcb do imóvel", "AVCB do Imóvel"],
    ["pep e sanções", "PEP e Sanções"],
    ["imóvel da spu (rip)", "Imóvel da SPU (RIP)"],
    ["valores a receber no bcb", "Valores a Receber no BCB"],
    ["jucesp e mpt", "JUCESP e MPT"],
    ["scpc e icij", "SCPC e ICIJ"],
    ["eSocial da OficialData", "eSocial da OficialData"],
    ["e-mail do titular", "E-mail do Titular"],
    ["2 e-mails", "2 E-mails"],
    ["telefones e e-mails", "Telefones e E-mails"],
    ["consulta no e-SAJ", "Consulta no e-SAJ"],
    ["3 PDFs disponíveis", "3 PDFs Disponíveis"],
    ["mas sem CPFs nas UFs", "Mas sem CPFs nas UFs"],
    ["número do SQL", "Número do SQL"],
    ["sítio boa vista 24,3 ha", "Sítio Boa Vista 24,3 ha"],
    ["área de 312 m²", "Área de 312 m²"],
    ["processos no PJe", "Processos no PJe"],
    ["NF-e e CT-e habilitados", "NF-e e CT-e Habilitados"],
    ["emissor SSP-SP", "Emissor SSP-SP"],
    ["certidão negativa (e-CRDA)", "Certidão Negativa (e-CRDA)"],
    ["regularidade florestal (ief-mg)", "Regularidade Florestal (IEF-MG)"],
    ["cível (mpsp) e cível (tjdft)", "Cível (MPSP) e Cível (TJDFT)"],
    ["inelegibilidade, lc 135, por e-mail ao depro", "Inelegibilidade, LC 135, por E-mail ao DEPRO"],
    ["processos do tjmmg", "Processos do TJMMG"],
];
for (const [entrada, esperado] of casos) assert.equal(tituloEstudio(entrada), esperado, entrada);
console.log("estudio-titulos OK", casos.length);

const { nomeEstudio } = contexto;
assert.equal(nomeEstudio(" ANA  DA SILVA ", "529.982.247-25"), "Ana da Silva");
assert.equal(nomeEstudio(" OFICIALDATA  TECNOLOGIA LTDA ", "12.ABC.345/01DE-35"), "OFICIALDATA TECNOLOGIA LTDA");
assert.equal(nomeEstudio("Empresa EXEMPLO S.A.", "pj_04252011000110"), "Empresa EXEMPLO S.A.");
assert.equal(nomeEstudio("COMÉRCIO DO BRASIL S.A.", "PJ"), "COMÉRCIO DO BRASIL S.A.");
