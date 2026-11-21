---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [judicial, nacional, fontes]
---

# Fontes nacionais e compartilhadas

[Estados](estados.md) · [Tribunais](README.md)

CNJ, DataJud, SEEU, CJF e CEAT não são um tribunal estadual. Sua existência não prova cobertura
de todos os tribunais atendidos pelo índice. Uma certidão tampouco substitui relação ou movimentos.

| Fonte / implementação | Provider | `pronta()` em 07/10 |
|---|---|---|
| [certidao_trf](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfFonte.php) | `infosimples` | sim |
| [certidao_trf_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfCriminalFonte.php) | `infosimples` | sim |
| [certidao_trf_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfCivelDiretaFonte.php) | `rpa_cjf` | sim |
| [certidao_trf_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfCriminalDiretaFonte.php) | `rpa_cjf` | sim |
| [certidao_trf_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfEleitoralFonte.php) | `rpa_cjf` | sim |
| [ceat_trt](../../../app/Services/Consultas/Fontes/Advocacia/CeatTrtFonte.php) | `infosimples` | sim |
| [ceat_trt_digital](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtFonte.php) | `infosimples` | sim |
| [ceat_trt_digital_direta](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtDiretaFonte.php) | `pje_certidoes` | sim |
| [ceat_trt_direta](../../../app/Services/Consultas/Fontes/Advocacia/CeatTrtDiretaFonte.php) | `ceat_direta` | sim |
| [cnj_seeu_processos](../../../app/Services/Consultas/Fontes/Advocacia/CnjSeeuProcessosFonte.php) | `infosimples` | não |
| [datajud_historico](../../../app/Services/Consultas/Fontes/Advocacia/DataJudHistoricoFonte.php) | `datajud` | sim |
| [trt_processos](../../../app/Services/Consultas/Fontes/Advocacia/TrtProcessosFonte.php) | `infosimples` | sim |

SEEU/TJTO permanece pendente por WAF; não ativar a fonte nacional como promessa de todo o TJTO.
CJF/TRF sem número regional na chave deve ter a abrangência confirmada no contrato, não inferida
a partir do nome. CEAT pode exigir regional/comarca; consultar seus parâmetros reais.

## CNJ — índices adicionais

| Fonte / implementação | Provider | `pronta()` em 07/10 |
|---|---|---|
| [improbidade](../../../app/Services/Consultas/Fontes/Advocacia/ImprobidadeFonte.php) | `cnj_improbidade` | sim |
| [mandado_prisao](../../../app/Services/Consultas/Fontes/Advocacia/MandadoPrisaoFonte.php) | `infosimples` | sim |

Contrato próprio: [CNJ improbidade](../cnj/improbidade.md). BNMP/mandados e improbidade
não são carteira processual integral. Banco de falências foi associado ao [TST](../tst/README.md) pela
classe/slug; quitação eleitoral ao [TSE](../tse/README.md), não a cada TRE por inferência.

## Ministério Público — fontes correlatas, não tribunais

Estas fontes também entram na revisão de certidões da UF quando fizerem parte da oferta.
MPF, MPT e MPSP não são Poder Judiciário; listá-los aqui evita atribuir suas certidões a um TJ.

| Fonte / implementação | Provider | `pronta()` em 07/10 |
|---|---|---|
| [certidao_mpt](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMptFonte.php) | `infosimples` | sim |
| [certidao_mpt_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMptDiretaFonte.php) | `mpt_certidoes` | sim |
| [certidao_mpf](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpfFonte.php) | `infosimples` | sim |
| [certidao_mpf_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpfDiretaFonte.php) | `rpa_mpf` | sim |
| [certidao_mpsp_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpspCivelFonte.php) | `rpa_mpsp` | sim |
| [certidao_mpsp_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpspCriminalFonte.php) | `rpa_mpsp` | sim |
| [mp_sp_inquerito_civil](../../../app/Services/Consultas/Fontes/Advocacia/MpSpInqueritoCivilFonte.php) | `infosimples` | sim |

## Limite do inventário

### Revisão local para o kit CNPJ — 01/11/2026

O censo de 192 abaixo é histórico de 07/10. Nova extração dos índices estaduais, superiores
e desta lista, cruzada com todas as implementações `FonteProcessual`, encontrou **204 chaves
registradas**: 104 processuais (52 declaram descoberta documental, incluindo fontes nominais
e indisponíveis), 89 com nome de certidão/CEAT, quatro relações documentais fora do roteador e
sete correlatas. As categorias são triagem local,
não homologação de cada contrato. Há 96 selecionáveis no catálogo PJ sem conta; caminhos próprios
condicionais podem executar pela chave comercial e não precisam ser cards selecionáveis separados.

Artefatos privados: `assets-privados/varredura-judicial-auditoria/inventario-20261101.json` e
`pendencias-20261101.csv`, sem documentos pessoais, respostas ou credenciais. Incluem referência
à ficha, implementação, modalidades declaradas, catálogo PJ e motivo/ação pendente. Extração
inicial não leu a tabela diferente do TRF1; cruzamento pelo registry recuperou a fonte já
documentada em `trf1/fontes.md`. Não houve ausência real no código ou na documentação.

Distinções verificadas para o produto:

| Fonte | Papel no dossiê CNPJ | Limite / próximo passo |
|---|---|---|
| DataJud histórico | Aprofundamento por CNJ conhecido | Sem CPF/CNPJ/partes para descoberta; atraso da base e movimentos não equivalem a acompanhamento atual. |
| BNMP/mandados | Fora desta etapa | Implementação aceita apenas PF e exige finalidade/gate próprios; não consultar CPF nesta frente. |
| SEEU | Execução penal específica | Público próprio por CNJ e revenda são contratos diferentes; não significam descoberta nacional CNPJ nem certidão de antecedentes. Ver ficha CNJ. |
| Improbidade | Cadastro correlato | Conferir documento/vínculo e veredito do contrato; não converter certidão/lista em carteira processual. |
| CJF cível/criminal | Certidão complementar independente | Preservar resultado por região e parcialidade; TRF6 e regiões não emitidas não são cobertos por inferência. |
| CJF eleitoral | Fora da etapa CNPJ | Contrato medido recusa CNPJ; não tratar indisponibilidade como negativa. |
| CEAT física/digital | Certidão por regional/acervo | Regional, comarca/município e requerente podem ser obrigatórios; as duas modalidades têm acervos diferentes. |
| TRT processos | Leitura por número conhecido | Capacidade por número não comprova descoberta por documento. |
| STJ | Certidão específica | Fonte de certidão não representa busca processual completa; verificar prova PJ e caminho direto antes de recomendação automática. |
| TSE/PJe | Relação documental fora do roteador, excluída | 603 histórico na revenda; decisão permanente de não solicitar habilitação. Eventual caminho nativo exige contrato e prova próprios na ficha TSE. |
| CNDT | Certidão trabalhista independente | Veredito de débitos; não é lista de todas as ações da parte nem condiciona a descoberta processual. |
| Banco de falências TST | Cadastro complementar em pausa | 615 histórico da revenda; não substitui as certidões de falência dos tribunais nem comprova carteira completa. |
| MPF/MPT/MPSP | Certidões e procedimentos correlatos | Ministério Público não é tribunal; recomendar separadamente conforme contrato e prova PJ. |

As 89 entradas com nome de certidão/CEAT ainda exigem revisão individual de provas, tipo PJ,
finalidade e abrangência. O inventário não as promove à seleção automática nem anuncia saúde
externa. Custo desta revisão R$ 0; nenhuma emissão ou consulta de alvo realizada.

Continuação 01/11: revisão de limites das famílias SAJ (AL/MS/SP), TJBA, RUPE/TJMG e
TRF3/TRF6 acrescentou 31 entradas PJ (inclui pares comerciais e próprios). Provas por modelo
mantêm pendências próprias: revisão de contrato não equivale a protocolo/entrega atual de
todos os tipos. Testes de provider/documento/RPA simulado: 66 aprovados, 255 asserções.
Matriz agora tem 56 limites revisados, 14 contratos PJ ainda pendentes e 19 entradas fora da etapa CNPJ.

Fechamento contratual local de 01/11: as 14 restantes (eproc/requerimento TJSP, pedido TJSC e
MPF/MPT/MPSP) tiveram classes, limites e testes conferidos. **70 entradas PJ com limites
revisados e 19 fora da etapa CNPJ.** São chaves comerciais/caminhos, não 70 acervos ou 70
serviços homologados integralmente. Dependências de protocolo/entrega por modelo, credencial,
regional e prova atual permanecem em cada ficha e na matriz. Mais 96 testes/355 asserções
passaram com rede/RPA/solver simulados; nenhum requerimento, mensagem ou emissão externa.

**Avanço da revisão CNPJ em 01/11:** 19 das 89 entradas não aceitam PJ e ficam para CPF.
Das 70 restantes, 25 tiveram limites contratuais revisados nas famílias STJ, CJF, CEAT,
TJDFT, TJRS e TJRJ (inclui chaves comerciais e caminhos próprios, não 25 acervos distintos).
45 seguem pendentes de revisão individual. A matriz privada registra `revisao_contrato`,
referência, limite, ação e dependência; `limites_revisados` não significa nova homologação
externa. Regiões/tipos/comarcas sem prova continuam pendentes mesmo quando a família tem testes.

Revisão por contrato: `trf2_processos`, `trf5_processos` e `tjmg_processos` foram inicialmente
agrupadas nas 11 correlatas por não implementarem `FonteProcessual`. São relações por documento,
com integração de descoberta ainda pendente; matriz corrigida e composição lista essas pendências.
Ausência da interface de roteamento/monitoramento não prova ausência de capacidade documental.

Fechamento da revisão das correlatas em 01/11: `tse_processos` também declara relação documental,
embora fora de `FonteProcessual`; censo corrigido para quatro relações e sete correlatas.
Contrato e decisão permanente no [TSE](../tse/README.md), 603 no ledger InfoSimples de 10/09.
CNDT, falências, DataJud, improbidade, mandados, quitação eleitoral e procedimentos MP-SP
foram classificados por seus contratos, mantendo PF adiada. Custos configurados das 204 chaves
registrados na matriz privada com `Fonte::custoCreditos` e `CustoFonte::de/tabela` separados;
divergências/ausência sinalizadas, sem inferir nova fatura ou tarifa vigente. Sem emissão paga.

Foram revisadas também todas as chaves do registry para localizar fontes judiciais sem sigla
no nome. O conjunto final contém **192 fontes judiciais e correlatas** distribuídas sem
repetição. `pge_sp_cndt` pertence à PGE-SP fiscal, não ao TST/TJ; tribunais de contas, CARF,
CADE e cadastros/protestos são outras frentes e não foram convertidos em tribunais judiciais.
