---
status: concluido
atualizado: 2026-12-09
owner: OficialData
tags: [provedor, sefaz-se, cnd-estadual, robo-proprio]
---

# SE — catálogo operacional

[Contrato](README.md) · [Ledger](smokes.md)

09/12/2026 — **aberta para CNPJ e CPF.** Robô próprio no nó CJF (porta 3028), login com o A1 da
casa, sem captcha, R$ 0. Provas: CPF do dono 795055/2026 (teste decisivo de terceiro), CNPJ da casa
795128/2026 e CPF do dono 795131/2026 pelo caminho do sistema. As entradas de 05/11 abaixo são do
piloto antigo, cujo código saiu do repositório.

05/11,20h35 — recuperação real pelojob/API25 comum comprovada:401→A1→contexto204/refresh200→
report719570/arquivo/download200; isolamento404/replay/ledger e datas conferidos. Emissão nova721856/
API21 anterior preservada, nenhuma nova nesta rodada. Repetição de GETdocument idêntico e favicon
foram distinguidos/corrigidos; API23/24 falhas não apagadas. Noite ainda futura06/11,06h10, release
corrigida/credencial19h08 preservada; conta teve autenticações até20h31. Geral/volume seguem fechados.
Detalhes/evidências no[README](README.md).

05/11,19h15 — nova emissão721856/API21 relida e confirmada (201/umPOST/umGET), sem repetir.
Recuperação719570 após reinício completoSE chegou ao original19h08 por401→A1→contexto204→
refresh200→GET200, semhumano. PFX legado corrigido/verificado offline; reentradaSSO falha anterior
preservada, causa aberta. Noite06/11,06h10 única programada/semkeepalive; ainda futura.
31Node passaram,0emissão nova/solver/gasto; geral/API contínua/capacidade não homologados.
Detalhes e critérios atuais no[README](README.md).

05/11,18h50 — SE concluiu recuperação real após401 por A1/contexto204/refresh200/GETreport
719570→API22/arquivo privado/download; zero emissão nova/humano/solver. Bytes do report
regenerados com apenas rodapé/data de impressão diferentes; certidão/identidade/datas fiscais
preservadas. SP auditou contexto/pareamento: falha antes do certificado;400 é final da cadeia,
não comprovadamente direto do POST. Captura futura preparada, rascunho de suporte não enviado.
100Node/23arquivos passaram; custo externoR$0. Gates fechados/abertura conjunta, sem fallback;
perfis SP/PE e demais UFs preservados. [SP](../sefaz-sp/README.md), [SE](../sefaz-se/README.md).

05/11,17h58 — report719570 recusou credencial anunciada vencida com401. Recuperação A1
integrada como opção fechada/testada; prova real autenticou mas não disparou POSTcontexto,
sem GET adicional/PDF/reeemissão. Não altera a prova integral721856/API21 nem a disponibilidade;
recuperação após expiração segue pendente. Detalhes noREADME/ledger, gasto incrementalR$0.
Atualização05/11,16h52: novo job nominalA1→contexto→formulário→emissão721856/2026→API21
privada integral comprovado, semhumano/solver; umPOST/umGET, original212057bytes, replay local
emprocesso novo e isolamento404. Não é reuso da719570/API20. Gates/runtime geral permanecem
fechados; expiração/report/noite/restart autenticado/capacidade/equivalência seguem pendentes.

| Chave | Origem institucional | Executor vigente | Caminho próprio |
|---|---|---|---|
| cnd_estadual,uf=SE | SEFAZ-SE/ServiçosOnline/SicEmissao | `sefaz_se_certidao` (robô próprio, `rpa-cjf:3028`) | Aberta 09/12/2026, CNPJ e CPF; gate `cnd_estadual_direta_se`; login A1 da casa, emite para qualquer documento. Modelos vistos: PJ não inscrita e PF, ambos negativos. Positiva, contribuinte com IE e recusa ainda não vistos |

WrapperSharePoint não é o contrato do emissor. Não altera fonte vendida ou abertura conjunta;
sem fallback pago. HTTP200/login não homologa emissão.
