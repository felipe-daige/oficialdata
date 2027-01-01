---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjpa]
---

# TJPA — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PA**.

## Onde retomar

**31/12/2026.** A certidão cível do tipo 1 está registrada para PF e PJ, inclusive no Kit
da escritura do PA. As travas estão fechadas. Faltam prova real da negativa cível e medição
da retirada após análise. [Contrato e travas](certidoes.md#113--o-que-falta-para-ligar-e-o-custo-disso)

🟢 **02/11/2026 — o PA passou a ser o melhor candidato dos seis estados da frente de certidão.**
`portal-certidao.tjpa.jus.br` (SPA Angular, 200 em 0,37 s, sem login na entrada) tem rotas de
emissão para **PF e PJ** (`/emissao-certidao` e `/emissao-certidaoCnpj`), nas competências
**cível, criminal, eleitoral e infracional**, e — o que mais vale — uma rota
**`/certidao-positiva-e-negativa`**: a origem **emite a positiva**, não só a negativa.

🟢 **Medido em 03/11: o catálogo é largo e o formulário PJ é leve.** Quatro naturezas (cível,
criminal, eleitoral, atividade jurídica) e dez tipos por GET público — entre eles distribuição de
**interdição, inventário, falência e recuperação judicial e feitos de família**, mais criminal em
três variantes, FAC e eleitoral. Leque maior que o do TJBA.

**O PJ pede só CNPJ + razão social** (os dois saem da cadastral gratuita), contra o PF, que exige
nome da mãe, nascimento, naturalidade e estado civil — a mesma parede do TJPE.

🔴 **O fluxo tem DUAS telas, e o hCaptcha está na primeira.** A porta é `/solicitacao-certidao`
(documento + hCaptcha + Pesquisar); `/emissao-certidaoCnpj` é a tela de **conferência** e chega com
o documento **`disabled`**. Isso corrige a leitura da véspera: não havia captcha *nas telas de
emissão* porque ele é cobrado antes. Custo por certidão: **1 hCaptcha** (~R$ 0,02, 29 s pelo 2Captcha).

🟢 **O portão está provado (03/11):** a origem aceita o token do nosso solver —
`POST /api/portalcertidao/dadosusuario/validar-hcaptcha` com `{"token": …}` devolveu
`{"success":true,"hostname":"tjpa.jus.br"}`. É hCaptcha **clássico** (sem score) e **não exige
egresso residencial**: a validação partiu do datacenter e passou. ⚠️ O campo é `token`; mandar
`response` devolve 400 com `missing-input-response`, que engana.

⚠️ Ressalva da origem, para o card: divergência entre o cadastro do CPF/CNPJ e a base processual
derruba a emissão online e manda ao fórum — desfecho a distinguir de "tem processo".

Isso confirma, pela própria origem, que a revenda enxerga um pedaço pequeno: o
`tribunal/tjpa/cert-criminal` da InfoSimples é só criminal, só PF, e pede RG, órgão e UF emissora,
nome da mãe e endereço — campos que não derivam do documento. **O caminho é robô próprio.**

🎯 **03/11: o fluxo inteiro foi capturado sem emitir nada** — o POST de emissão foi abortado na
saída e entregou o corpo exato de `certidaoCivel`. Também apareceu a pré-checagem
`GET protocolo/validar-criacao` (grátis, sem captcha, sem auth), que é o equivalente do
`DUPLICATA_NA_ORIGEM`. E dois achados que mudam o desenho: a **pesquisa não faz chamada de rede**
(só navega com o documento no `history.state`) e o **PJ não consulta a Receita** — a razão social é
digitada pelo solicitante.

Contrato completo, catálogo, formulários e a receita de automação: [certidoes.md](certidoes.md).

🟢 **03/11 — emissão real feita, autorizada, em alvo nosso. Dois resultados que decidem o estado:**

1. **A emissão não exige captcha.** Cabeçalhos registrados: só `content-type`, `origin`, `referer`,
   `user-agent` e um **cookie de sessão**. O hCaptcha da etapa 1 é barreira de tela. **Custo por
   certidão: R$ 0,00** — sem provedor, sem solver e, pelo que a origem declara, sem custas.
2. **A origem DISTINGUE recusa-por-processo de recusa-por-erro** — devolveu `erro: 1.0` com a
   mensagem *"Processo(s) encontrado(s). A solicitação para este tipo de certidão passará por
   análise"* e prazo de **5 dias úteis**. É um desfecho **nomeado**, o oposto do `false` mudo de
   17 bytes do TJPE. Com isso o **nível B fica viável** aqui.

⚠️ Isso não prova que a casa tem processo no Pará: o tribunal não valida a razão social contra a
Receita, ela é digitada, e o casamento pode ser **nominal** — mesmo risco de homonímia do TJRS.

**Decisão de 03/11, do Felipe, conferida no painel da InfoSimples:** o PF exige **nome da mãe** e
**data de nascimento** (medido nos validadores, não nos asteriscos — naturalidade e nacionalidade
vêm por default e **não** são parede, ao contrário do que esta ficha dizia em 02/11). A revenda
exige os mesmos campos; é padrão de mercado para certidão criminal de PF, e **nossa fonte vai
exigir também**.

Requisitos de alvo da cível: **PJ** usa CNPJ numérico e razão social da cadastral gratuita.
**PF** exige CPF, nome, nome da mãe, nascimento, estado civil, nacionalidade brasileira e UF de nascimento.

Frente encerrada com **uma pergunta em aberto**: o **nível A** (PDF na hora) não foi provado,
porque o alvo usado caiu em "processo encontrado". Não é incerteza de viabilidade — é uma emissão
a mais, em alvo nosso sem histórico no Pará, que fecha nível A, ressalva e granularidade juntos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Certidões](certidoes.md): canal próprio medido — rotas, hCaptcha, o que falta.
- [Smokes](smokes.md): ledger das medições e da emissão real.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-31 — Cível PF exige nacionalidade brasileira e UF de nascimento declarada. Falta confirmar a seleção no portal.

- 2026-12-31 — Fonte cível do tipo 1 registrada com ativação separada da trava de emissão. Sem nova medição de origem.
- 2026-11-03 — Catálogo completo por GET público (4 naturezas, 10 tipos) e os dois formulários lidos campo a campo; PJ pede só CNPJ + razão social e nenhuma tela de emissão mostra captcha. Custo R$ 0,00.
- 2026-11-02 — Canal de certidões localizado; origem faz PF e PJ, quatro competências e emite a positiva. hCaptcha identificado. Custo R$ 0,00, sem emissão.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
