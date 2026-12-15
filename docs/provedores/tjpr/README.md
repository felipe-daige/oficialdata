---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [judicial, tribunal, tjpr]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJPR — memória de cobertura

## Projudi fora de venda, PDPJ nos relatórios (15/12/2026)

`tjpr_projudi_primeiro_grau` e `tjpr_projudi_segundo_grau` estão em `advocacia.fontes_em_manutencao`. A origem
recusa todo token de robô desde 12/11 (reCAPTCHA por nota) e a frente por captcha foi encerrada em 16/11. As duas
paravam em `degradado`, estado que segue vendendo, e o canário só sonda fonte `fora`: nada as tirava da venda.

Os relatórios do Paraná consultam `pdpj_processos_tjpr_g1`, `pdpj_processos_tjpr_g2` e o eproc nos dois graus. O
monitoramento por número não muda: continua recusado, agora resolvido pelo PDPJ, que também não lê movimentações.
Dependência aceita: sem a sessão do PDPJ, o relatório declara que o acervo do Projudi não respondeu.
Voltar à venda só com porta nova (SCMPP com credencial ou outra).

## 🟢 eproc próprio por CNPJ — 21/11/2026

O TJPR migra do Projudi para o eproc. A consulta pública do eproc abre sem login; `tjpr_eproc_{primeiro,segundo}_grau`
entraram na varredura PJ e na busca nacional ao lado do PDPJ (que segue cobrindo o acervo do Projudi). CPF pendente.
[Contrato](eproc.md) · [ledger](eproc-smokes.md).

## 🟢 CNPJ de volta à busca nacional pelo PDPJ — 18/11/2026

`pdpj_processos_tjpr` (base nacional do CNJ filtrada pelo JTR 816, sessão gov.br do `:90`, R$ 0): controle
com 144.857 processos, nosso CNPJ negativo, pelo Laravel de produção. Capa e último ato, sem trilha. CPF liberado no mesmo dia (laço fechado 3/3).
O Projudi segue em `api.busca_nacional.fontes_fora` (reCAPTCHA por score), sem mudança.
[Ledger](../cnj/smokes.md#2026-11-18--pdpj-tjam-e-tjpr-pelo-laravel-de-produção).

## CPF liberado nos dois graus do Projudi — 02/11/2026

`tjpr_projudi_primeiro_grau` (46 declarados, 20 na página 1) e `tjpr_projudi_segundo_grau` (40 e 20)
passaram a atender **CPF**, cada grau com prova própria. Relação PF grande cai na mesma paginação
paga da de CNPJ. [Provas](scmpp-smokes.md#2026-11-02--positivo-por-cpf-nos-dois-graus-do-projudi).

## Revisão processual PF para o kit — 01/11/2026

Positivo medido no Projudi público usa CNPJ Copel; a frase de formulário CPF/CNPJ e o parser comum não são um positivo CPF. Nos dois graus, controle PF ainda deve ser localizado. SCMPP/MNI é por número, não descoberta. Paginação, captcha/residencial e ausência de movimentações permanecem limites próprios.

Referências: [contrato Projudi/SCMPP](scmpp.md) e seu ledger. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PR**.

## Onde retomar

SCMPP e Projudi são portas distintas. A presença de relações Projudi e gate pronto não comprova leitura de movimentações nem carteira integral. Certidões de 1º grau podem depender do distribuidor da comarca e custas; a spec não é emissão homologada.

**Kit CNPJ (01/11/2026):** as provas positivas da Copel nos dois graus, registradas no contrato
e referenciadas no ledger, sustentam a seleção de `tjpr_projudi_primeiro_grau` e
`tjpr_projudi_segundo_grau`. Ambas implementam `FonteSemMovimentacoes`: entregar relação não
equivale a entregar andamento. Paginação exige contratação explícita; captcha/canário podem
indisponibilizar a fonte. Sem nova validação externa nesta revisão; CPF fica para etapa posterior.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjpr-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [tjpr-scmpp — contrato](scmpp.md) · [smokes](scmpp-smokes.md)
- [certidoes-distribuicao-tjpr.md](../../verticais/advocacia/certidoes-distribuicao-tjpr.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-15: Projudi em manutenção nos dois graus; relatórios do PR passam ao PDPJ por grau, ao lado do eproc.
- 2026-12-02 — PDPJ vendido por grau na tela: `pdpj_processos_tjpr_g1` e `_g2` (a origem não filtra grau; a relação é varrida até 2.000 e ficam os do grau). A combinada `pdpj_processos_tjpr` saiu da vitrine e segue na busca nacional, numa chamada. [CNJ](../cnj/README.md#2026-12-02--pdpj-vendido-por-grau-na-vitrine).
- 2026-11-21 — **eproc do TJPR por CPF também**: laço fechado nos dois graus (2º: 1 auto, o mesmo; 1º: 2 autos, os mesmos); prefixo do sequencial eproc = `60`. Busca nacional por CPF 91 → 93. [Ledger](eproc-smokes.md).
- 2026-11-21 — **eproc do TJPR NO AR por CNPJ** (`tjpr_eproc_{primeiro,segundo}_grau`): consulta pública aberta, captcha de imagem do Infra; Estado do PR 1.000 (1º, teto) e 85 (2º), nosso CNPJ negativo, fichas com trilha. CPF pendente de laço. [Contrato](eproc.md) · [ledger](eproc-smokes.md).
- 2026-11-16 — Projudi: Chrome honesto + residencial e 2Captcha v3 (score 0,9) também recusados, a R$ 0; frente por captcha encerrada, revenda descartada pelo Felipe; saída própria = SCMPP (credencial) + DJEN ([smokes](scmpp-smokes.md#2026-11-16-tarde--navegador-honesto-e-2captcha-v3-também-não-passam-revenda-descartada)).
- 2026-11-16 — Projudi: 4 tokens recusados por score (residencial, mobile, v3 e `temCaptcha`); segue fora da busca nacional, decisão pendente ([smokes](scmpp-smokes.md#2026-11-16--projudi-recusa-todo-token-por-score-segue-fora-da-busca-nacional)).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
