---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, trf2]
---

# TRF2 — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-01 — revisão local da relação documental por revenda

Classe `Trf2ProcessosFonte` conferida: slug `tribunal/trf2/processo-eproc`, `processos_lista`
como relação; documento como entrada, sem contrato `FonteProcessual`. Não é smoke. A prova
positiva CNPJ não foi localizada nos ledgers examinados nesta rodada; não afirmar que nunca
foi testada. Próximo passo: localizar artefato já pago ou preparar operação/alvo/orçamento
antes de novo smoke autorizado. Sem consulta/gasto; gate não alterado.

## 2026-11-01 — pesquisa de controle CNPJ público, não é smoke

[Edital JFRJ/eproc](https://www.trf2.jus.br/sites/default/publico/jfrj/edital/2025-08/__%20510016823039%20-%20eproc%20-%20__.pdf)
identifica Caixa `00.360.305/0001-04` e CNJ `5087667-95.2022.4.02.5101`. O documento prova
essa ocorrência de primeiro grau, sem consulta por alvo ao provider. A [página do serviço](https://infosimples.com/consultas/tribunal-trf2-processo-eproc/)
declara lista e primeiro detalhamento, com origem no eproc/TRF2; não demonstra inclusão desse
controle ou abrangência da JFRJ. Não promove o alvo a controle positivo do segundo grau.
Somente leitura de publicações públicas, sem chamada paga, cadastro, solver ou alteração de gate.

## 2026-11-16 — formulário das três instalações (GET, R$ 0,00) e fontes construídas desligadas

Hosts finais `eproc-consulta.jfrj|jfes|trf2.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`:
`200` do datacenter, ~43 KB, latin-1, Turnstile (sitekey `0x4AAAAAABgp8GRc7hqQ66pE`) + `txtInfraCaptcha`. Os
nomes dos campos continuam sorteados; todo campo de busca tem `<label for>` com o rótulo estável (Nº Processo,
Chave do processo, Chave Documento, Nome da Parte, Pesquisa fonética, OAB, Pessoa Física/Jurídica, CPF).
Formulários reais em `tests/Fixtures/EprocTrf2/`. `CamposSorteados` casa os oito pelo rótulo nos três.

Construído e desligado: `trf2_eproc_rj_primeiro_grau` (origem `51…`), `trf2_eproc_es_primeiro_grau` (`50…`),
`trf2_eproc_segundo_grau`; portal `eproc.portais.trf2` com `habilitado: false` e fora de
`fontes_publicas_liberadas`. Nenhum captcha comprado, nenhuma busca enviada. Falta a Fase 1 paga.

## 2026-11-16 — Fase 1 paga (Turnstile CapSolver, ~R$ 0,01 por busca; total ~R$ 0,08 de R$ 1,50 autorizados)

Do egresso de produção, datacenter direto, pelo `EprocProvider` com `campos_sorteados` (nomes casados pelo
rótulo na mesma carga). Turnstile sozinho bastou nas três instalações; nenhuma recusa de validação.

| hora (SP) | instalação | consulta | resultado | tempo |
|---|---|---|---|---|
| 01:10 | JFRJ 1º | CNPJ Caixa (matriz) | `sucesso`, 14 processos (eproc `5…` e migrado `0…`); 1ª ficha com 139 eventos | 5,5 s |
| 01:11 | JFRJ 1º | nº `5087667-95.2022.4.02.5101` (edital) | `sucesso`, 148 eventos, vara, juíza, valor da causa | 4,8 s |
| 01:11 | JFES 1º | CNPJ Caixa | `nao_encontrado` | 3,8 s |
| 01:12 | JFES 1º | CNPJ INSS | `nao_encontrado` | 4,2 s |
| 01:12 | JFES 1º | CNPJ Petrobras | `nao_encontrado` | 4,0 s |
| 01:13 | JFES 1º | nº `5040530-24.2025.4.02.5001` (DJEN) | `sucesso`, 41 eventos, 4ª VF Cível de Vitória | 4,2 s |
| 01:14 | TRF2 2º | CNPJ Caixa | `nao_encontrado` | 3,8 s |
| 01:14 | TRF2 2º | nº `5029779-46.2023.4.02.5001` (DJEN) | `sucesso`, apelação, 44 eventos, relatora | 4,7 s |

Leituras: (1) o processo do edital — Caixa é exequente — **não** veio na busca pelo CNPJ da matriz: a busca
casa o CNPJ cadastrado no processo, e ente grande figura como entidade ou por filial (mesmo efeito do INSS
no TRF4/PR). (2) Os zeros da JFES e do 2º grau são de três entes; sem uma empresa comum com CNPJ conhecido,
não há positivo por documento ali. (3) A ficha **mascara** o documento das partes (`00.3****…`), então CPF
em laço fechado não é possível. **Decisão:** as três no motor por número; só a JFRJ na vitrine e na
varredura, só para CNPJ, com o aviso "CNPJ exato; entes públicos podem faltar".

## 2026-11-16 (madrugada) — positivo por CNPJ na JFES e no 2º grau (~R$ 0,02)

Controle privado com CNPJ conferido de graça na Minha Receita (Vale S.A., `33.592.510/0001-54`, ativa):

| hora (SP) | instalação | consulta | resultado | tempo |
|---|---|---|---|---|
| 01:46 | JFES 1º | CNPJ Vale | `sucesso`, 401 processos (execução fiscal 2007 a ações de 2019) | 5,7 s |
| 01:46 | TRF2 2º | CNPJ Vale | `sucesso`, 579 processos (agravos e apelações contra a Fazenda) | 6,3 s |

Confirma a leitura anterior: os zeros de Caixa/INSS/Petrobras eram de ente como entidade, não de busca
quebrada. **JFES e 2º grau passam a buscar por CNPJ** (vitrine e varredura, só PJ). Total do TRF2: ~R$ 0,10.
O DJEN do JFES não serviu de fonte de CNPJ: 509 publicações em 12 dias, nenhuma com CNPJ no texto.
