---
status: em-andamento
atualizado: 2026-12-09
owner: Felipe
tags: [provedor, consultei, catalogo, preco, veicular]
---

> **Contrato técnico (auth, execução, códigos): [`README.md`](README.md).** Campos de resposta de
> cada consulta: [`respostas.md`](respostas.md). Este arquivo serve para *localizar* a consulta e
> saber o **preço**. **Nunca inferir contrato daqui.** Ledger do que já foi provado pago:
> [`smokes.md`](smokes.md).

# Consultei: catálogo e preços do painel

Raspado em 2026-12-09 do painel `https://app.iconsultei.com.br` (conta "Aivra", perfil
Cliente/Administrador), lendo a ficha de cada consulta **sem executar nenhuma**. São **65
consultas em 5 grupos**. O painel é white-label da Credintegra (`credintegra.com.br`, versão 2.3.3).

- **Código** é o `HfCodigoProduto` da ficha e é o mesmo `CodigoProduto` da API (confirmado na
  documentação em 2026-12-09).
- **Preço** é o que o painel mostra para esta conta, pré-pago, por consulta executada. **A
  documentação da API não publica preço** e a resposta não diz o valor cobrado: o preço da API se
  presume igual ao do painel (mesma conta, mesmo saldo) e se confirma pela diferença de saldo na 1ª
  chamada paga (README §6). Também não se sabe ainda se resposta vazia ("nada consta") cobra.
- **Entrada** é o campo do formulário da tela; "(opcional)" é como o painel marca, mesmo quando o
  campo é o único da consulta.
- A coluna da direita é o texto da ficha, copiado como está. Várias fichas não têm texto.

🔴 **Busca de veículos por CPF/CNPJ = código 1027, R$ 25,20.** É 14 vezes o custo da Direct Data
(`HistoricoVeiculosNacional`, R$ 1,80, base anual), e a da Sollos (#139, R$ 4,90) voltou vazia em 4
alvos com veículo conhecido (`../sollos/smokes.md`, 07/10/2026). O que justificaria pagar mais é
base atual (dono de hoje); só um smoke mostra. O 1333 "CONSULTEI CAR CPF/CNPJ" (R$ 24,90) é a mesma
lista de veículos sem o pacote cadastral que o 1027 traz junto ("CAR" = carro; ver `respostas.md`).

## Veicular (26)

| Código | Consulta | Entrada | Preço | O que o painel diz que traz |
|---:|---|---|---:|---|
| 1025 | AGREGADO | Placa | R$ 8,00 | AGREGADOS · LOCALIZAÇÃO - ENDEREÇO E TELEFONE · ALERTA VEICULARES · ANÁLISE QUILOMETRAGEM |
| 1020 | BIN ESTADUAL | Placa | R$ 11,70 | BIN ESTADUAL |
| 1019 | BIN NACIONAL | Placa | R$ 11,70 | BIN NACIONAL |
| 1328 | CHECK LIST VEICULAR | Placa | R$ 19,90 | - |
| 1329 | CÓD SEGURANÇA CRV | Placa | R$ 24,90 | - |
| 1752 | COMUNICADO DE VENDA | Placa | R$ 19,90 | DETALHE COMUNICAO DE VENDA |
| 1018 | DADOS NACIONAIS DESMONTE MOTOR | Placa | R$ 18,00 | BASE NACIONAL · LOCALIZAÇÃO - ENDEREÇO E TELEFONE · ALERTA VEICULARES · ANÁLISE QUILOMETRAGEM |
| 1027 | **DADOS VEÍCULO CPF/CNPJ** | CPF/CNPJ | R$ 25,20 | - |
| 1327 | FICHA TÉCNICA VEICULAR | Placa | R$ 19,90 | TUDO QUE O VEICULO POSSUI |
| 1325 | FOTO LEILÃO | Placa | R$ 9,90 | - |
| 1040 | GRAVAME DETALHAMENTO | Placa | R$ 14,40 | GRAVAME DETALHAMENTO |
| 1750 | HISTÓRICO DE PROPRIETARIOS | Placa | R$ 24,90 | HISTORICO DE PROPRIETARIOS |
| 1022 | HISTÓRICO DE ROUBO E FURTO | Placa | R$ 11,70 | HISTÓRICO DE ROUBO E FURTO · REGISTRO RELACIONADOS DE ROUBO E FURTO · INFORMAÇÕES DO B.O · LOCAL DA OCORRÊNCIA DO ROUBO · RECUPERAÇÃO DO VEICULO E DEVOLUÇÃO |
| 1751 | HISTÓRICO DE TRANSFERENCIA VEICULAR | Placa | R$ 22,90 | HISTÓRICO DE TRANSFERENCIA VEICULAR |
| 1039 | LAUDO CSV PRIME | Placa | R$ 17,91 | PROPRIETARIO ATUAL · BIN NACIONAL · RENAINF · CSV · ALERTAS VEICULARES · ANALISE DE QUILOMETRAGEM · ALERTA DE INDICIO |
| 1017 | LEILÃO BASE 01 SCORE VEICULAR | Placa | R$ 19,80 | Passagem por leilão |
| 1026 | LEILÃO SCORE + PARECER TÉCNICO + PT | Placa | R$ 22,50 | - |
| 1330 | LICENCIAMENTO ANO ANTERIOR | Placa | R$ 19,90 | ANO 2023 |
| 1015 | PRECIFICAÇÃO - VEICULAR | Placa | R$ 8,00 | TABELA FIPE |
| 1028 | PROPRIETÁRIO PLACA | Placa | R$ 8,00 | - |
| 1016 | RECALL | Placa | R$ 10,80 | RECALL |
| 1024 | RENAINF | Placa | R$ 15,30 | DEBITOS DE MULTAS FORA DO ESTADO |
| 1023 | RENAJUD | Placa | R$ 15,30 | RENAJUD BLOQUEIO JUDICIAL |
| 1021 | SINISTRO INDICADO | Placa | R$ 19,80 | INDICIO DE SINISTRO |
| 1767 | VALIDAÇÃO DE SEGURO | Placa | R$ 19,90 | - |
| 1143 | VIP CAR | Placa (opcional) | R$ 35,90 | BIN ESTADUAL, PROPRIETARIO ATUAL, LEILAO SIMPLES + LEILAO COMPLETAO COM SCORE, CSV INMETRO + RENAINF SIMPLES + RESTRIÇÕES |

## Emissão de CRLV-e (13)

| Código | Consulta | Entrada | Preço | O que o painel diz que traz |
|---:|---|---|---:|---|
| 1029 | CRLVe | Placa | R$ 20,00 | Emissão do documento do veiculo CRLVe · DOCUMENTO OBRIGATORIO · MG, MT, SP, PA, PR, AP, TO, GO, MA |
| 1345 | CRLVe - AP | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1335 | CRLVe - DF | Placa | R$ 49,90 | Emissão do CRLV-e pelo Detran da UF |
| 1347 | CRLVe - GO | Placa | R$ 25,00 | Emissão do CRLV-e pelo Detran da UF |
| 1338 | CRLVe - MA | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1337 | CRLVe - MG | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1339 | CRLVe - MS | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1342 | CRLVe - MT | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1344 | CRLVe - PA | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1341 | CRLVe - PI | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1346 | CRLVe - PR | Placa; UF (opcional) | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |
| 1348 | CRLVe - SP | Placa | R$ 25,00 | Emissão do CRLV-e pelo Detran da UF |
| 1349 | CRLVe - TO | Placa | R$ 20,00 | Emissão do CRLV-e pelo Detran da UF |

## Cadastral (12)

| Código | Consulta | Entrada | Preço | O que o painel diz que traz |
|---:|---|---|---:|---|
| 1769 | FATURAMENTO PRESUMIDO QD | CNPJ | R$ 6,99 | - |
| 1768 | RENDA PRESUMIDA QD | CPF | R$ 6,99 | - |
| 1333 | CONSULTEI CAR CPF/CNPJ | CPF/CNPJ (opcional) | R$ 24,90 | - |
| 1319 | CONSULTEI CEP | CEP | R$ 3,00 | ENDEREÇO |
| 1324 | CONSULTEI CNH CPF | CPF | R$ 14,90 | DADOS CNH COMPLETO |
| 1309 | CONSULTEI CPF/CNPJ | CPF/CNPJ | R$ 3,00 | LOCALIZAÇÃO - ENDEREÇO E TELEFONE · NOME DA MÃE, DATA DE NASCIMENTO · RG,TITULO DE ELEITOR · PARTICIPAÇÃO SOCIETÁRIA DO CPF/CNPJ · E-MAIL · ÓBITO |
| 1311 | CONSULTEI NOME | Nome Completo (opcional); UF | R$ 3,00 | Nome · CPF · Nascimento · Cidade |
| 1310 | CONSULTEI TELEFONE | Telefone; UF | R$ 3,00 | DADOS CADASTRAIS POR TELEFONE · ENDEREÇO · DADOS |
| 1331 | CONSULTEI LOCALIZAÇÃO POR PLACA | Placa | R$ 14,90 | - |
| 1413 | QD CADASTRAL CNPJ | CNPJ | R$ 3,50 | QUOD CADASTRAL CNPJ |
| 1412 | QD CADASTRAL CPF | CPF | R$ 3,50 | QUOD CADASTRAL CPF |
| 1360 | SCORE CPF/CNPJ | CPF/CNPJ (opcional) | R$ 2,50 | SCORE CPF/CNPJ |

## Crédito (10)

| Código | Consulta | Entrada | Preço | O que o painel diz que traz |
|---:|---|---|---:|---|
| 1453 | BOA VISTA + CENPROT + SCORE CNPJ | CNPJ | R$ 5,90 | Apresenta dados cadastrais do CNPJ, score de crédito, ações cíveis, cheques devolvidos, probabilidade de inadimplência, histórico de compromissos financeiros e pagamentos, passagens comerciais, pendências financeiras e protestos. · · Fonte: Base III e Cenprot |
| 1452 | BOA VISTA + CENPROT + SCORE CPF | CPF | R$ 5,90 | Apresenta dados cadastrais do CPF, score de crédito, ações cíveis, cheques devolvidos, renda presumida, pendências financeiras, passagens comerciais e protestos. · · Fonte: Base III e Cenprot |
| 943 | BOA VISTA + SCORE CNPJ | CNPJ | R$ 4,90 | Apresenta dados cadastrais do CNPJ, score de crédito, ações cíveis, cheques devolvidos, probabilidade de inadimplência, situação cadastral do CNPJ, pendências financeiras e protestos. · · Fonte: Base III |
| 944 | BOA VISTA + SCORE CPF | CPF/CNPJ | R$ 4,90 | Apresenta dados cadastrais do CPF, score de crédito, ações cíveis, cheques devolvidos, probabilidade de inadimplência, situação cadastral do CPF, pendências financeiras e protestos. · · Fonte: Base III |
| 921 | CADIN PGFN CPF/CNPJ | CPF/CNPJ (opcional) | R$ 5,00 | Apresenta dados cadastrais do CPF ou CNPJ e CADIN (dívidas com a União: FGTS, tributárias previdenciárias, demais débitos tributários, não tributários, multas trabalhistas, eleitorais, criminais e demais débitos). · · Fonte: PGFN |
| 994 | CCF CPF/CNPJ | CPF/CNPJ | R$ 2,50 | - |
| 1760 | PROTESTO NACIONAL 2.0 CPF/CNPJ | CPF/CNPJ | R$ 1,90 | PROTESTO NACIONAL 2.0 CPF/CNPJ |
| 1264 | QD CNPJ | CNPJ | R$ 4,99 | Apresenta dados cadastrais do CNPJ, pendências financeiras, ações cíveis, cheques devolvidos e protestos. · · Fonte: Base IV |
| 1263 | QD CPF | CPF | R$ 4,99 | Apresenta dados cadastrais do CPF, pendências financeiras, ações cíveis, cheques devolvidos e protestos. · · Fonte: Base IV |
| 935 | SCR + SCORE CPF/CNPJ | CPF/CNPJ | R$ 29,90 | Apresenta dados cadastrais do CPF ou CNPJ, score de crédito, relatórios do Bacen (SCR), histórico de operações de crédito, instituições envolvidas, limites concedidos e valores a vencer/carteira ativa. · · Fonte: Bacen |

## Jurídico (4)

| Código | Consulta | Entrada | Preço | O que o painel diz que traz |
|---:|---|---|---:|---|
| 1035 | AÇÕES E PROCESSOS JUDICIAIS CNPJ | CNPJ | R$ 7,00 | AÇÕES E PROCESSOS JUDICIAIS CNPJ |
| 1034 | AÇÕES E PROCESSOS JUDICIAIS CPF | CPF | R$ 7,00 | AÇÕES E PROCESSOS JUDICIAS CPF |
| 1322 | CERTIDÃO NEGATIVA DÉBITO TRABALHISTA CPF/CNPJ | CPF/CNPJ | R$ 9,90 | Detalhes, expedição, validade,emissão, mensagem, quantidade de processo · codigo da certidão, doc, nome. |
| 1323 | DOSSIÊ JURÍDICO CPF/CNPJ | CPF/CNPJ (opcional) | R$ 9,90 | DOSSIÊ JURÍDICO CPF/CNPJ |

## Comparação rápida com o que já temos

| Assunto | Consultei | Já existe |
|---|---|---|
| Veículos por CPF/CNPJ | 1027, R$ 25,20 (com cadastral) · 1333, R$ 24,90 (só veículos) | Direct Data `historico_veicular`, R$ 1,80, base ANUAL sem data do retrato, provada em 27/08/2026 (`../directdata/README.md` §6); `pronta()` = false em 09/12/2026. Sollos #139 R$ 4,90, reprovada (vazia) |
| Veículo por placa | 1028 proprietário R$ 8,00 · 1025 agregado R$ 8,00 · BIN R$ 11,70 | Direct Data (`ConsultaVeicular`, ver `../directdata/README.md`) |
| Protesto nacional | 1760, R$ 1,90 | Sollos #217 no ar (`protestos`) |
| CNDT | 1322, R$ 9,90 | Robô próprio `rpa_cndt` (R$ 0 de provedor) |
| Processos por CPF/CNPJ | 1034/1035 R$ 7,00 · dossiê 1323 R$ 9,90 | Portas próprias por tribunal + DataJud |
| CADIN/PGFN | 921, R$ 5,00 | `pgfn_devedores`, base própria |
| Crédito (Boa Vista, Quod, SCR) | R$ 4,90 a R$ 29,90 | Sollos tem equivalentes mais baratos (`../sollos/catalogo.md`) |

Leitura: fora o veicular e o CRLV-e, a Consultei é mais cara que o que já está contratado. O
interesse está no grupo veicular, a começar pelo 1027.
