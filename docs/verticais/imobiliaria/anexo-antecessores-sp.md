---
status: em-andamento
atualizado: 2026-09-10
owner: Felipe
tags: [verticais, imobiliaria, advocacia, due-diligence, antecessores, sao-paulo]
---

# Anexo III — DO(S) ANTECESSOR(ES): o checklist do cliente, linha a linha

> **O que é:** a planilha `Lista Padrão Antecessor(es) SP.xlsx`, mandada pelo mesmo cliente da
> [`anexo-imovel-sp.md`](anexo-imovel-sp.md). Onde aquela pergunta pelo IMÓVEL, esta pergunta pelo
> **vendedor** — e pelos donos anteriores dele. Este doc rastreia **cada linha contra o que a
> plataforma entrega**, e é a lista de trabalho da frente.
> **Contrato das origens:** [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md).
> **Rito de plugar fonte:** [`../advocacia/README.md`](../advocacia/README.md).
> **Irmã:** [`anexo-imovel-sp.md`](anexo-imovel-sp.md) (Anexo I — do imóvel).

## Placar

**74 das 86 linhas** entregam hoje. As 14 restantes não são todas iguais, e a diferença decide o
que fazer com cada uma:

| | Linhas | O que significa |
|---|---|---|
| ✅ entregam | **74** | vendendo na vitrine hoje — **A52/A118 entraram em 2026-09-10**, provadas ponta a ponta |
| 🔨 construída, aguardando a 1ª entrega | **2** | **A50/A116** — falta o TJSP aceitar o requerimento; nasce em JANELA DE ADMIN. Ver §eproc |
| 🟠 caminho achado, falta construir | 4 | A9/A74 (JUCESP), A10/A75 (Central ONRTDPJ) |
| 🟡 parcial | 2 | A70/A77 (comprovante oficial do CNPJ) |
| 🔒 credencial de terceiro | 2 | A29/A95 (login SEMIL) |
| ❌ sem caminho | **0** | — o recon de 2026-09-10 zerou esta linha |
| ⛔ impossível por desenho | 2 | A20/A86 — CADIN Federal sobre terceiro não existe como serviço |

✅ **A64/A130 fecharam em 2026-09-09** com a `ceat_trt_digital` (smoke pago, vendendo em PJ).
🔎 **O recon de 2026-09-09 não fechou linha nenhuma, mas moveu 10** de "nunca medido" para um
estado que diz o que fazer — inclusive **descobrindo que 6 delas têm caminho conhecido**.

🔎 **O recon de 2026-09-10 (R$ 0,00) zerou o "sem caminho"** — as 8 linhas do TJSP que pareciam
mortas viraram 2 a conferir, 4 a construir e 2 provavelmente inexistentes. Ver [§eproc](#eproc).
🔴 **E achou um risco de vitrine:** o cível e o falências de 1º grau que vendemos hoje são **SAJ**, e
o TJSP exige complementá-los com a certidão **eproc** desde 31/03/2025 e 05/11/2025. Ver §riscos.

A planilha repete o mesmo checklist duas vezes: **41 linhas** no bloco do antecessor **PF** (A6–A66)
e **45** no bloco da **PJ** (A70–A132, que acrescenta 4 documentos societários). Por isso quase todo
buraco vale por 2 — fechar um item costuma fechar duas linhas.

⚠️ **A planilha repete A70 em A77** ("Comprovante de Inscrição no CNPJ" aparece duas vezes no bloco
societário da PJ). É erro de cópia do cliente, não dois documentos.

## O quadro — bloco PF (A6–A66)

| # | O que a planilha pede | Estado | Fonte / motivo |
|---|---|---|---|
| A6 | Situação Cadastral (CPF) | ✅ | `cadastro_pf` |
| A9 | Cert. de Participação Societária (JUCESP) | 🟠 | **o documento EXISTE** — JUCESP Online, *Certidão Específica … Participação Societária de PJ* (`IDProduto=13`). Recon 2026-09-09 |
| A10 | Cert. de Participação Societária (Cartório Civil de PJ–SP) | 🟡 | `cartorio_pj_certidao` **CONSTRUÍDA** (assistida, molde da CETESB) — falta só medir o emolumento na central |
| A11 | Consulta de Sócios (JUCESP) | ✅ | `jucesp_nire_socio` — positivo provado 2026-09-09 (7 empresas). O gate caiu quando o defeito da MÁSCARA foi corrigido |
| A14 | Ficha do CCM (Município de SP) | ✅ | `pref_sp_ccm` |
| A15 | CND da Receita Federal (RFB/PGFN) | ✅ | `cnd_federal` (+ caminho direto por robô próprio) |
| A16 | Cert. Fiscal Estadual da Dívida Ativa (SP) | ⚠️ | `pge_sp_cndt` (e-CRDA) — **vende sem nunca ter emitido**, ver §riscos |
| A17 | Cert. Fiscal Estadual de Débitos Não Inscritos (SP) | ✅ | `cnd_estadual` → `sefaz/sp/certidao-debitos` |
| A18 | CND de Débitos Municipais (SP) | ✅ | `cnd_municipal` → `pref/sp/sao-paulo/ctm` |
| A19 | CADIN Estadual (SP) | ✅ | `sefaz_sp_cadin` |
| A20 | CADIN Federal | ⛔ | **impossível sobre terceiro** — só o contribuinte ou representante legal, com gov.br Prata/Ouro dele. Medido 2026-09-09 |
| A21 | CRF FGTS (CEF) | ✅ | `crf_fgts` |
| A22 | Lista de Devedores da PGFN | ✅ | `pgfn_devedores` |
| A25 | Cert. de Regularidade (IBAMA) | ✅ | `ibama_regularidade` |
| A26 | CND (IBAMA) | ✅ | `ibama_debitos` |
| A27 | Cert. Negativa de Embargos (IBAMA) | ✅ | `ibama_embargos` |
| A28 | Certidão Negativa (CETESB/SP) | ✅ | `cetesb_cnd` — assistida, R$ 192,10, **operando desde 2026-09-09** |
| A29 | Multas de Auto de Infração Ambiental (AIASIGAM/SP) | 🔒 | Portal AIA existe (`sigam.ambiente.sp.gov.br/fiscalizacao/PortalAIA/`) e cai no **login SEMIL** |
| A30 | Autos de Infração e Denúncias (SVMA/SP) | ✅ | `svma_certidao_ambiental` — atendimento **assistido**, exige documento do imóvel |
| A33 | Protestos — CENPROT Nacional | ✅ | `protestos` (base nacional) |
| A34 | Certidão de Protestos (SP) | ✅ | `cenprot_sp_protestos` |
| A37 | Certidão Cível (MPSP) | ✅ | `certidao_mpsp_civel` (robô próprio) |
| A38 | Certidão Criminal (MPSP) | ✅ | `certidao_mpsp_criminal` (robô próprio) |
| A39 | Proc. Adm., Inquéritos Civis e Investig. Criminais (MPF) | ✅ | `certidao_mpf` |
| A40 | Cert. Negativa de Feitos (MPT 2ª Região) | ✅ | `certidao_mpt` (cobre PRT1–24 numa chamada) |
| A43 | Distribuição Cível 1º Grau — e-SAJ (TJSP) | ✅ | `certidao_tjsp_civel` (`modelo=4`) |
| A44 | Distribuição Cível 2º Grau — e-SAJ (TJSP) | ✅ | `certidao_tjsp_civel_2grau` (`instancia=2`) |
| A45 | Distribuição Cível 1º Grau — e-PROC (TJSP) | ✅ | `certidao_tjsp` **RELIGADA em 2026-09-10** (`pedido-civel` + `instancia=1`). §eproc |
| A46 | Distribuição Cível 2º Grau — e-PROC (TJSP) | ✅ | **já entregue** por `certidao_tjsp_civel_2grau` — o PDF da certidão 2488753 declara *"sistemas informatizados SAJ **e eproc**"*. Conferido 2026-09-10 |
| A49 | Distribuição Criminal 1º Grau — e-SAJ (TJSP) | ✅ | `certidao_tjsp_criminal` (`modelo=6`) |
| A50 | Distribuição Criminal 2º Grau — e-SAJ (TJSP) | 🔨 | **CONSTRUÍDA em 2026-09-10**: `certidao_tjsp_criminal_2grau`, requerimento em PDF enviado a `certidao2instancia@tjsp.jus.br` pelo `RequerimentoEmailProvider`, R$ 0 de origem. Em janela de admin até o 1º deferimento. §eproc |
| A51 | Execuções Criminais — e-SAJ (TJSP) | ✅ | `certidao_tjsp_execucao_penal` (`modelo=7`) |
| A52 | Distribuição Criminal 1º Grau — e-PROC (TJSP) | ✅ | `certidao_tjsp_criminal_eproc` **VENDENDO desde 2026-09-10** — certidão **2515707**, PDF conferido (*"AÇÕES CRIMINAIS no sistema eproc ... NADA CONSTAR"*). §eproc |
| A55 | Justiça Federal 1º Grau — Cível (SP) | ✅ | `certidao_trf` — o documento do CJF sai **unificado** por região |
| A56 | Justiça Federal 2º Grau — Cível (SP) | ✅ | idem A55 (mesma peça) |
| A59 | Justiça Federal 1º Grau — Criminal (SP) | ✅ | `certidao_trf_criminal` (`tipo=2`) |
| A60 | Justiça Federal 2º Grau — Criminal (SP) | ✅ | idem A59 |
| A63 | Trabalhista — Processos **Físicos** (TRT 2ª Região) | ✅ | `ceat_trt` → `tribunal/trt2/ceat` |
| A64 | Trabalhista — Processos **Eletrônicos** (TRT 2ª Região) | ✅ | `ceat_trt_digital` — smokes pagos em CNPJ e CPF, vendendo em **PF e PJ** |
| A65 | CND Trabalhista (TST) | ✅ | `cndt` (API JSON própria desde 2026-09-01) |
| A66 | Débitos e Autos de Infração Trabalhista (SIT/MTE) | ✅ | `mte_certidao_debitos` |

## O quadro — bloco PJ (A70–A132)

As linhas fiscais, ambientais, de protesto, MP, forenses cíveis e federais **repetem** o bloco PF e
têm o mesmo estado. Só o que muda está aqui.

| # | O que a planilha pede | Estado | Fonte / motivo |
|---|---|---|---|
| A70 · A77 | Comprovante de Inscrição no CNPJ | 🟡 | `cadastro` entrega os dados; o **papel oficial** é `receita-federal/cnpj`, decidido "não implementar" em 2026-08-20 |
| A71 | Certidão Simplificada (JUCESP) | ✅ | `jucesp_simplificada` |
| A72 | Ficha Cadastral Completa (JUCESP) | ✅ | `jucesp_completa` |
| A73 | Última Alteração e Consolidação do Contrato Social | ✅ | `jucesp_documentos` → `jucesp_documento` (relação de atos → inteiro teor) |
| A74 | Cert. de Participação Societária (JUCESP) | 🟠 | igual a A9 |
| A75 | Cert. de Participação Societária (Cartório Civil de PJ) | 🟡 | igual a A10 |
| A76 | Consulta de Sócios (JUCESP) | ✅ | igual a A11 |
| A86 | CADIN Federal | ⛔ | igual a A20 |
| A94 | Certidão Negativa (CETESB/SP) | ✅ | igual a A28 |
| A95 | AIASIGAM/SP | 🔒 | igual a A29 |
| A111 | Cível e-PROC 1º grau | ✅ | = A45: `certidao_tjsp` religada em 2026-09-10 |
| A112 | Cível e-PROC 2º grau | ✅ | = A46: **já entregue**, PDF da 2488753 conferido |
| A115 | Distribuição Criminal 1º Grau — e-SAJ | ✅ | `certidao_tjsp_criminal` **VENDENDO EM PJ desde 2026-09-10** — ponta a ponta: pedido 100242980 → certidão **4557964**, PDF conferido (*"distribuições de AÇÕES CRIMINAIS ... NADA CONSTAR"* contra o CNPJ) |
| **A116** | Distribuição Criminal 2º Grau — e-SAJ | 🔨 | = A50: `certidao_tjsp_criminal_2grau`, construída em 2026-09-10, aguardando o 1º deferimento. §eproc |
| A117 | Execuções Criminais — e-SAJ | ✅ | `certidao_tjsp_execucao_penal` **VENDENDO EM PJ desde 2026-09-10** — pedido 100243044 → certidão **4558014** (*"distribuições de EXECUÇÕES CRIMINAIS ... NADA CONSTAR"*) |
| A118 | Distribuição Criminal 1º Grau — e-PROC | ✅ | = A52: `certidao_tjsp_criminal_eproc`, provada e vendendo em 2026-09-10 |
| A130 | Trabalhista — Processos Eletrônicos (TRT2) | ✅ | igual a A64 |

✅ **Metade do bloco criminal da PJ passou a entregar em 2026-09-10.** A115 e A117 estavam barradas
por declaração NOSSA, não pela origem, e hoje vendem com PDF conferido. Restam bloqueadas por
terceiro só A116 (2º grau, a origem não expõe `instancia` no criminal) e A118 (e-PROC).

## O que falta — 16 linhas, 6 bloqueios

| Bloqueio | Linhas | O que é | Sai? |
|---|---|---|---|
| **Decisão, não engenharia** | A11, A76 | `jucesp_nire_socio` construída, smokada e fora da vitrine | ✅ 1 linha de config |
| **Decisão a revisar** | A70/A77, A9, A74 | Comprovante oficial do CNPJ e participação societária | ⚠️ decidido "não" em 2026-08-20; o cliente pede |
| **Caminho achado, falta construir** | A10/A75, A9/A74 | Cartório Civil de PJ (Central ONRTDPJ) e participação societária da JUCESP | ✅ os dois têm porta conhecida — §recon |
| **Credencial de terceiro** | A29/A95 | AIASIGAM — Portal AIA atrás do login SEMIL | ⚠️ como o bloco do DUC no Anexo I |
| **Impossível por desenho** | A20/A86 | CADIN Federal sobre terceiro | ⛔ não sai — §recon |
| ~~PF-only por declaração nossa~~ | ~~A115, A117~~ | Criminal e execução penal do TJSP para CNPJ | ✅ **FECHADO 2026-09-10** — era falso bloqueio; as duas vendem em PJ, PDF conferido |
| ~~Fila externa~~ | ~~A52, A118~~ | por onde sai a certidão criminal do eproc | ✅ **FECHADO 2026-09-10, R$ 0,52** — a pergunta era para o TJSP e a resposta estava no nosso catálogo: `tribunal/tjsp/pedido-criminal`. Certidão 2515707 emitida e PDF conferido; ver §eproc |

## Pendências, por dificuldade

**1. ~~CEAT digital (A64/A130)~~ — ✅ ENTREGUE em 2026-09-09.**
`CeatDigitalTrtFonte` (chave `ceat_trt_digital`), 12 testes verdes, vendendo em PJ. O smoke pago
(Itaú, TRT2, R$ 0,24) derrubou **três** declarações do doc do provedor, todas corrigidas lá:

- 💰 **custa R$ 0,24, não R$ 0,04** — o painel lista uma cifra e a chamada cobra outra, exatamente
  como no `tjsp/obter-cert-1grau`. O custo de provedor tinha nascido errado no `advocacia.php`.
- 📐 **o agrupamento vem em `grupos_processos` na RAIZ**, não aninhado como o doc dizia — é o shape
  PJe que a mãe já lia, então o código de adaptação que escrevi para o shape documentado **nunca
  disparou** (fica como defesa, marcado como não observado).
- 🔴 **`total_processos` da origem conta VARAS**: mandou `57` em dois campos sobre **76 processos
  distintos**. A fonte reconta pelo que a certidão lista — aceitar o número da origem poria
  "57 processos" ao lado de uma tabela com 76 e subdeclararia risco trabalhista.

⚠️ **Fica aberto, sem custo:** PF (o contrato publica `cpf`, o smoke foi CNPJ) e a hipótese de que
`processos_encontrados_cpf_cnpj` responda pelo documento exato enquanto `grupos_processos` responde
pela raiz — uma 2ª chamada comparando raiz e estabelecimento fecharia.

**2. `jucesp_nire_socio` (A11/A76) — falta config, não código.**
`pronta()` exige `validadaParaPublico()`, e a chave não está em `advocacia.fontes_publicas_liberadas`.
O motivo registrado é honesto: **positivo nunca observado** (os dois smokes deram `612`). Ligar
significa aceitar vender uma fonte cujo ramo positivo ninguém viu — decisão de produto, e a
alternativa é gastar 1 chamada com um cotista de LTDA paulista conhecido antes de liberar.

**3. Participação societária (A9/A74/A10/A75) — o documento não existe como pedido.**
Não há certidão de participações societárias na Receita, e nenhum fornecedor revende uma
([[project-comprovante-oficial-cnpj-receita]]). O que a JUCESP dá é a **busca inversa**
(`nire-socio`) e a ficha; o Cartório Civil de PJ de SP (RCPJ, sociedades simples e associações) não
tem caminho medido. Encaminhamento honesto: entregar `jucesp_nire_socio` + `participacao_societaria`
e **dizer na resposta** que não é certidão com fé pública.

**4. Recon das 4 nunca medidas — FEITO em 2026-09-09, custo R$ 0.** {#recon}

Rendeu mais do que fechar o quadro: **duas delas têm caminho** e uma terceira caiu junto por
tabela.

🔴 **A20/A86 — CADIN Federal NÃO SAI, e isso é definitivo.** O serviço gov.br "Consultar inclusão
no Cadin" atende *"Contribuinte ou seu representante legal"*, exige conta **Prata ou Ouro do
próprio consultado** e **não emite certidão** — só um relatório de tela. Não é dificuldade técnica
nem preço: consultar CADIN de terceiro não é um serviço que exista. O gestor é a PGFN
(`cadin.pgfn.gov.br`, SPA vazia sem consulta pública) e o acesso institucional é pelo SIAFI, que é
G2G ([[feedback-construir-nunca-pedir-liberacao]]). **Marcar ⛔, não ❌:** a diferença importa,
porque ❌ convida alguém a tentar de novo. O mais perto que a plataforma chega é o
`receita_situacao_fiscal` (e-CAC), que inclui CADIN e tem a MESMA trava de credencial.

✅ **A28/A94 — CETESB tem contrato, e ele é pago.** A CND de Débitos Financeiros sai do SIGAM
(`sigam.ambiente.sp.gov.br/sigam3/Default.aspx?idPagina=16623`), que é o mesmo sistema do Portal
AIA. Medido na página:
- **Custa 4 UFESP** por certidão — não é consulta grátis, é emolumento, e cai no modelo do
  `svma_certidao_ambiental`/`certidao_florestal_mg` (taxa + margem do tier).
- **O requerente tem de ser PESSOA FÍSICA**: *"não serão aceitas solicitações efetuadas por usuário
  pessoa jurídica"*. É o mesmo desenho do `cpf_solicitante` da CEAT.
- **A busca é pelo CNPJ BASE** e o positivo traz matriz e filiais juntas — a mesma pegada de raiz
  do `ceat_trt_digital`, e a mesma ressalva de grupo econômico na vitrine.
- A **verificação de autenticidade é pública** (`idPagina=16628`, campo `numCertidao`), o que dá o
  validador do comprovante de graça.
- Ressalva da própria origem, que precisa ir na resposta: a certidão **não considera incorporações,
  cisões nem passivos ambientais preexistentes**.

✅ **A10/A75 — o Cartório Civil de PJ tem central eletrônica.** É a **Central ONRTDPJ**
(`rtdbrasil.org.br`), que liga o solicitante aos cartórios de RTD e RCPJ do país, com cadastro PF
ou PJ e termo de adesão. *"Qualquer pessoa pode requerer, em seu próprio nome, certidão de qualquer
pessoa jurídica registrada"* — sem procuração. **É o mesmo desenho do ONR** que já operamos em
`registradores_matricula`/`registradores_certidao`: conta NOSSA no portal (⚠️ a PJ com e-CNPJ só entra na virada de §2.6; hoje é a pessoal), emolumento passando pelo nosso
saldo, intermediação. O caminho é conhecido porque já foi percorrido uma vez.

🔒 **A29/A95 — AIASIGAM existe e está atrás de login.** O *Portal do Auto de Infração Ambiental*
(`sigam.ambiente.sp.gov.br/fiscalizacao/PortalAIA/`) redireciona para o **SLU — Sistema de Login
Único SEMIL**. Fica na mesma categoria do bloco do DUC no Anexo I: credencial é obstáculo real,
não suposição. ⚠️ **Hipótese não medida:** como multa de AIA vira débito financeiro na CETESB, é
possível que a CND do A28 já responda o A29. Não assumir — são documentos com nomes diferentes na
planilha do cliente, e quem decide é o texto da certidão emitida.

🔴 **Correção do quadro anterior: A9/A74 estava classificada errada por minha causa.** Eu havia
escrito que "não existe certidão de participação societária"; a memória que sustentava isso
([[project-comprovante-oficial-cnpj-receita]]) fala da **RECEITA**, e vale para ela. Mas a **JUCESP
emite** — *Certidão Específica – Negativa PF/PJ ou Registro de Livros ou **Participação Societária
de PJ***, `jucesponline.sp.gov.br/Pesquisa.aspx?IDProduto=13`, com acesso por **certificado digital
ou gov.br**. É a mesma porta das fontes JUCESP que já rodam com a credencial de SISTEMA
(`jucesp_ficha` foi aceita sem `620`). 🔴 **`junta-comercial/sp/cli` foi DESCARTADO em 2026-09-09**, com a página colada: é
*Consulta Pública de Licenciamento* (Certificado de Licenciamento Integrado, Facilita SP), param
único `cnpj` — não tem nada de societário. **Nenhum slug da InfoSimples serve**, então o A9/A74 só
sai por robô próprio no JUCESP Online — e o login por certificado A1 JÁ FOI PROVADO (ver §recon).

**4b. CETESB (A28/A94) — CONSTRUÍDA em 2026-09-09, gateada por decisão de produto.**
`CetesbCndFonte` (chave `cetesb_cnd`), 10 testes verdes, no grupo **Ambiental** da vitrine.
Atendimento **assistido**, no molde exato da `certidao_florestal_mg` e da `svma_certidao_ambiental`
— etapa 1 aceita sem sair para a rede, etapa 2 é a trilha de e-mail que já existe.

- 💰 **R$ 192,10** ao cliente = emolumento de **4 UFESP (R$ 153,68)** + margem do tier, na mesma
  escada do ONR. O emolumento é REPASSE e por isso fica fora do desconto de assinatura.
- 🔴 **Guardado em UFESP, não em reais** — e o motivo está medido: a carta de serviço do estado
  exibe **R$ 138,00**, que é 4 × a UFESP de **2023**. Quem copiou reais uma vez ficou três anos
  vendendo pelo preço errado, calado. Um teste trava isso.
- ⚠️ **É CERTIDÃO, e as duas fontes CETESB que já existem são DADO.** `cetesb_licenciamento` e
  `cetesb_areas_contaminadas` espelham consulta pública, sem autenticidade nem validade. Nenhuma
  responde a linha do checklist; confundir as três é o erro fácil aqui.
- ⚠️ Ressalvas da origem que vão na vitrine: pesquisa pelo **CNPJ base** (matriz + filiais juntas) e
  **não considera** incorporações, cisões nem passivos ambientais preexistentes.
- ✅ A **verificação de autenticidade é pública** (`idPagina=16628`), então o validador do
  comprovante sai de graça quando alguém construí-lo.

✅ **LIBERADA em 2026-09-09**, por decisão do dono do produto. Liberar esta fonte não foi um gate de
código: significa que alguém, com cadastro de **pessoa física** no SIGAM, requer, paga o emolumento e
baixa o PDF a cada pedido — a origem recusa requerente PJ por escrito, então conta de sistema não
resolve. ⚠️ **O cadastro PF no SIGAM precisa existir antes do primeiro pedido**: sem ele o operador
recebe a fila e não tem por onde requerer.

**5. ~~Criminal do TJSP para PJ (A115/A117)~~ — ✅ ENTREGUE em 2026-09-10, R$ 0,96 no total.**
`TjspCriminalFonte` e `TjspExecucaoPenalFonte` declaravam `aceitaPessoa() = ['PF']` — e isso nunca
foi medido. A origem exige `nome_mae`, `genero` e `birthdate` **do ramo PF do formulário**, e alguém
leu como "o modelo é PF-only". Custou 2 linhas em branco no documento que o cliente monta justamente
para uma pessoa jurídica.

Provado ponta a ponta com o CNPJ da nossa própria empresa — o ato jurídico no tribunal sai em nome
próprio, não de terceiro:

| Modelo | Pedido | Certidão | O que o PDF diz |
|---|---|---|---|
| `6` ações criminais | 100242980 | **4557964** | *"registros de distribuições de **AÇÕES CRIMINAIS** … verificou NADA CONSTAR contra F. D. D. SERVICOS LTDA, CNPJ 63.112.970/0001-07"* |
| `7` execução criminal | 100243044 | **4558014** | *"registros de distribuições de **EXECUÇÕES CRIMINAIS** … NADA CONSTAR"*, mesmo CNPJ |

- 🔴 **A abertura é da FAMÍLIA, não de um modelo.** O `7` exige `nome_mae` igual ao `6` — era a
  exigência que mais parecia provar "PF-only" — e ainda assim aceitou CNPJ sem um campo de PF
  sequer. Quem declarar `aceitaPessoa()` mais estreito que a origem não gera erro nem log: a fonte
  simplesmente não aparece, e ninguém descobre. **Vale auditar toda fonte que declara um tipo só sem
  smoke que o justifique.**
- 🔴 **Abrir a venda foi um passo SEPARADO, depois da etapa 2.** `200` na etapa 1 é aceite do
  requerimento, não emissão — foi assim que o TJMS ficou vendável em 2026-07-31. Entre a etapa 1 e o
  PDF, `aceitaPessoa()` já dizia PJ e a vitrine ainda dizia PF.
- 🔴 **O PDF teve de ser ABERTO**: a etapa 2 não devolve `tipo_certidao`, e foi assim que o TJMG
  entregou cível no lugar de criminal. As duas naturezas conferidas contra o `modelo` pedido.
- ⚠️ **A hipótese de "vazio por construção" não se confirmou nem se refutou**: responsabilidade
  penal de PJ só existe em crime ambiental (Lei 9.605/98), e nosso alvo é limpo — as duas saíram
  NEGATIVAS. Só um positivo real diria se a base indexa PJ de verdade. Não vale gastar para
  descobrir: a certidão tem fé pública do mesmo jeito, que é o que o checklist pede.

**6. e-PROC do TJSP (A45/A46/A52 + A111/A112/A118) e o 2º grau criminal (A50/A116).** {#eproc}

🔎 **Recon de 2026-09-10, R$ 0,00** — nenhuma chamada paga, nenhum pedido protocolado. Ela não
gastou um centavo e mesmo assim **derrubou a premissa que segurava as 8 linhas**: o catálogo de
modelos do portal novo está mesmo atrás do gov.br, mas **não era preciso entrar** — o TJSP publica
o rol em página aberta, e o rol diz que quase tudo já tem caminho.

**O portal novo É o portal do eproc.** Medido por `curl` anônimo: `certidoes.tjsp.jus.br` é um
Laravel server-rendered (não SPA — `laravel-mix`, Blade), `/identificarSolicitante` redireciona para
`sso.acesso.gov.br?client_id=p-certidoes.tjsp.jus.br` (o Login Único, com o hCaptcha que recusa
token de farm — [[project-junta-comercial-ro-govbr-hcaptcha]]), e `/download` é **público**, guardado
por Cloudflare Turnstile, recebendo `numero` + `cpfcnpj` em `GET /certidao/download`.

- ✅ **A45/A111 (Cível 1º grau — e-PROC) FECHARAM em 2026-09-10 — a fonte foi RELIGADA.**
  `certidao_tjsp` voltou à vitrine como *"Certidão Cível TJSP — eproc (1º grau)"*, `pronta() = true`
  em produção. O que ela precisava não era código novo: a classe estava pronta desde julho. Mudou o
  gate (`fontes_publicas_liberadas`), o rótulo (era "Certidão Cível TJSP", indistinguível da irmã do
  SAJ — que virou *"— SAJ (TJSP)"*), e o `instancia=1`, que o ramo **PF omitia** e agora é explícito
  nos dois. O card ganhou a especificidade *"Complementa a do SAJ"*, que é o que impede o comprador
  de levar meia resposta achando que levou tudo. Testes: `TjspPedidoCertidaoFonteTest` (6, o arquivo
  estava VAZIO — 0 bytes desde o commit inicial).
  ✅ **PROVADA PONTA A PONTA no mesmo dia, smoke pago de R$ 0,52** (`pedido-civel` R$ 0,28 +
  `obter-cert-1grau` R$ 0,24, ambos `200`, alvo = nosso próprio CNPJ): pedido **2502822** →
  **certidão 2502822 NEGATIVA**, emitida no MESMO minuto, PDF baixado e conferido. O
  `CertidaoPedido #27` foi criado com `--registrar-pedido`, então o protocolo não ficou órfão.
  🔥 **E o documento fechou o diagnóstico sozinho.** A origem devolveu
  `tipo_certidao = "Comarcas e Turmas Recursais (Primeiro Grau) - Cível"` e o corpo do PDF diz
  *"pesquisando os registros … **no sistema eproc**"* — a inferência virou medição. Melhor ainda, o
  rodapé IMPRIME *"Necessário complementar com a certidão de distribuição Cível em Geral – SAJ
  SGC."*: a complementaridade que eu tinha lido numa página de portal está escrita **dentro da
  certidão que vendemos**.
  🔴 **Achado que muda o card:** esta certidão *"não aponta ordinariamente os processos em que a
  pessoa … figura como AUTOR"* — responde pelo que o alvo SOFRE. A irmã de 2º grau declara
  *"polo ativo ou passivo"*. Diferença material entre dois cards vizinhos; virou a especificidade
  *"Aponta o réu, não o autor"*. Ledger: [`../../provedores/infosimples/smokes.md`](../../provedores/infosimples/smokes.md).

- 🟢 **Por que ela estava desligada por ENGANO NOSSO.**
  A certidão do eproc de 1º grau chama-se, no TJSP, **"Comarcas e Turmas Recursais (Primeiro Grau) –
  Cível"**, e é pedida em `certidoes.tjsp.jus.br`. Isso é, palavra por palavra, o **`instancia=1`**
  do `tribunal/tjsp/pedido-civel` — o formulário conferido em 2026-07-31 rotula o valor `1` como
  *"Comarcas/Turmas Recursais"*. Três pontos convergem: **o nome, o portal e o param**.
  🔴 **Logo, `pedido-civel instancia=1` NÃO é duplicata do `pedido-certidao` modelo 4.** O modelo 4
  é **SAJ SGC**; este é **eproc**. São bases DIFERENTES, e a nota do
  [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) que dizia
  *"reativá-la para 1º grau seria vender de novo o que a família nova entrega melhor"* estava
  **errada** — corrigida no mesmo commit.
- 🔴 **Achado de raspão, e é o mais caro: o cível de 1º grau que vendemos hoje está INCOMPLETO pelo
  critério do próprio TJSP.** Desde **31/03/2025** a certidão cível do SAJ (nosso modelo 4,
  `certidao_tjsp_civel`) **exige complementação** com a certidão eproc; desde **05/11/2025** o mesmo
  vale para falências (modelo 1, `certidao_tjsp_falencias`). Duas fontes na vitrine entregam **meia
  resposta** e o cliente não tem como saber. Ver §riscos.
- ✅ **A46/A112 (Cível 2º grau — e-PROC) ESTÃO FECHADOS — conferido no PDF, R$ 0.** Abri a certidão
  **2488753** que já tínhamos emitido (`certidao_tjsp_civel_2grau`, 08/09/2026) e o rodapé diz, com
  todas as letras: *"São apontados os feitos em tramitação nos sistemas informatizados **SAJ e
  eproc**, referentes às Seções de Direito Privado, Direito Público, Câmara Especial e Órgão Especial
  de Segunda Instância"*. **Duas linhas fechadas sem construir nada e sem gastar um centavo** — o
  produto já entregava, e ninguém tinha lido o documento que ele produz.

  Três coisas mais que o mesmo PDF mostrou, e que não estavam em doc nenhum:
  - 🔴 **O nome e o CPF do FELIPE saem impressos na certidão do cliente**: *"Solicitado por: FELIPE
    DEVECCHI DAIGE - CPF ***.036.521-** **Prata**"*. É consequência direta da credencial de SISTEMA
    ([[project-consultas-govbr-credencial]]) — o requerente registrado é sempre o dono do login. O
    cliente recebe um documento com o nome de outra pessoa como solicitante, e o nível gov.br vai
    junto. Some quando a custódia do A1 por usuário existir; até lá, **é assim que o produto entrega**.
  - ⚠️ **A certidão é por NOME, e ela mesma avisa que não confere o par nome↔CNPJ**: *"Não há conexão
    com qualquer outra base de dados … que permita verificar a correspondência entre o NOME/RAZÃO
    SOCIAL e o CPF/CNPJ. A conferência … é de responsabilidade exclusiva do destinatário"*. E imprime
    só a **raiz** do CNPJ (`63.112.970`). Isto é a mesma classe de risco de
    [[project-fonte-sem-documento-casa-por-nome]], agora **dentro de uma fonte que tem documento**.
  - ⚠️ **Não abrange processo encerrado/baixado, arquivado administrativamente ou cancelado**, e a
    autenticidade só fica conferível por **90 dias** em `certidoes.tjsp.jus.br/download`.
- 🔨 **A50/A116 (Criminal 2º grau) FOI CONSTRUÍDA em 2026-09-10, R$ 0,00.** Requerimento em
  `.doc` — **com modelo PJ próprio** — enviado a **`certidao2instancia@tjsp.jus.br`**, prazo de
  **5 dias úteis**, **sem custas**.
  `Req-Certidao-Criminal-SegundaInstancia-{PF,PJ}.doc` em
  `www.tjsp.jus.br/Download/Portal/Certidoes/Certidoes/CertidoesSegundaInstancia/` — os dois
  medidos respondendo `200` (`application/msword`, ~176 KB). **Existe modelo PJ próprio**, e é isso
  que autoriza `aceitaPessoa() = ['PF','PJ']` por medição, não por presunção.
  ⚠️ Isto **não contradiz** o achado de 2026-09-09 (o `scosg` só tem o modelo eleitoral): o `scosg`
  é o portal, e este caminho não é portal nenhum.

  **O que foi construído:** `TjspCriminalSegundoGrauFonte` (chave `certidao_tjsp_criminal_2grau`)
  + `RequerimentoEmailProvider` — provider NOVO, o meio-termo entre o `assistido` (que espera um
  humano protocolar) e os que chamam API: aqui o protocolo é *mandar um e-mail com um anexo*, então
  ele protocola sozinho. O requerimento é uma Blade renderizada em PDF pelo `dompdf`
  (`RequerimentoTjspCriminal2g`), reprodução fiel do modelo do tribunal — o que a própria origem
  admite: *"Preencher de forma legível, com letra de forma ou **digitado**"*.

  🔴 **O campo "E-mail para entrega da certidão" é a chave de correlação, e sai IMPRESSO no PDF.**
  É o endereço único do pedido ([[project-catchall-endereco-por-pedido]]), memoizado por documento
  na fonte: `EmailPedidoCertidao::gerar()` sorteia a cada chamada, e um sorteio novo entre o
  requerimento e a gravação de `correlacao.email_envio` faria a certidão chegar num endereço que o
  `CertidaoEmailIngestor` não conhece — pedido expirado, cliente estornado e a certidão parada na
  caixa. O `Reply-To` do e-mail leva o mesmo endereço, porque a hospedagem só autentica
  `MAIL_USERNAME` como remetente e o tribunal pode responder ao remetente em vez de ler o campo.

  🟢 **`tjsp.jus.br` JÁ ESTAVA na allowlist do inbox** (`CERTIDOES_INBOX_REMETENTES` no `.env`, que
  é bem maior que o default do `config/consultas.php`) — o bloqueio que eu esperava encontrar não
  existia. Coberto por teste para não regredir.

  ✅ **E2E EXECUTADO em 2026-09-10, R$ 0,00 — o requerimento FOI ENVIADO.** Pedido real sobre o
  nosso próprio CNPJ (`63112970000107`), `consulta:smoke-fonte ... --com-cadastro
  --registrar-pedido --user=1`: e-mail aceito pelo SMTP, **`CertidaoPedido #28`** criado em
  `estado=solicitada`, `entrega=email`, `proxima_verificacao_em = 2026-09-22` (os 12 dias de folga
  sobre os 5 úteis). Endereço do pedido: `certidoes-cc987371@`. O `certidoes:ler-inbox` roda a cada
  5 min pelo scheduler e responde limpo. **Falta só a resposta do DEPRO** — até 5 dias úteis.

  🔴 **O e2e pegou um erro que nenhum teste pegaria: a razão social do CADASTRO estava DESATUALIZADA.**
  O `clientes#511` guardava *"F. DEVECCHI DAIGE E CIA LTDA"* e a RFB devolve **`F. D. D. SERVICOS
  LTDA`**. Como esta certidão é emitida **por NOME** (a de 2º grau cível avisa isso dentro do próprio
  PDF), mandar o nome do cadastro produziria certidão sobre uma razão social que não existe mais —
  paga, com fé pública, e sobre nada. **Por isso o `--com-cadastro` não é conveniência aqui, é
  correção**: ele busca a razão social viva na minhareceita (grátis para PJ) antes de montar o
  requerimento. Vale para toda fonte que casa por nome ([[project-fonte-sem-documento-casa-por-nome]]).

  🔴 **O e2e cobrou um segundo erro, e este chegou por e-mail ao dono da conta em minutos.** A fonte
  nasceu declarando `FonteAtendimentoAssistido` como "rede de segurança" (se o DEPRO recusar o PDF,
  um humano assume). O `CertidaoPedidoService::avisarEquipeAssistida` leu a interface como *"há
  trabalho manual PARADO"* e disparou o alerta da fila de operador **sobre um pedido que o robô já
  havia protocolado** — agir naquele alerta mandaria um SEGUNDO requerimento ao tribunal.
  ⚠️ E o alarme era invisível na tela: a fila filtra por `provider() === 'assistido'`
  (`AdminAtendimentoAssistidoController::chavesAssistidas`) e o alerta por `instanceof
  FonteAtendimentoAssistido` — a fonte satisfazia só o segundo, então avisava sobre trabalho que
  nunca aparecia em lugar nenhum. **A interface significa "a etapa 1 é HUMANA", e aqui ela não é.**
  Removida no mesmo dia, com dois testes de regressão. Se um dia o DEPRO recusar o PDF, o caminho é
  trocar o `provider()` para `assistido` — aí fila e alerta concordam —, nunca declarar as duas
  coisas ao mesmo tempo.

  ⏳ **Nasce em JANELA DE ADMIN** (`ADVOCACIA_FONTES_JANELA_ADMIN`), pelo mesmo motivo das duas de
  óbito: a ENTREGA nunca foi exercida. O caminho está medido, mas nenhum requerimento nosso foi
  aceito pelo DEPRO — e o tribunal publica `.doc` enquanto nós mandamos PDF digitado. Vender antes
  do primeiro deferimento é cobrar por entrega não provada. Sai da janela quando o smoke voltar com
  a certidão.

  ✅ **Signatário configurado** (`ADVOCACIA_REQUERIMENTO_SIGNATARIO_{NOME,CPF,PAPEL}` e
  `_TELEFONE`, 2026-09-10): FELIPE DEVECCHI DAIGE, CPF do cadastro (`users.id=1`, o mesmo do
  `CONSULTAS_GOVBR_LOGIN_CPF` — conferido). Sem essas chaves o montador LANÇA e a fonte devolve
  `retry` sem mandar nada, de propósito: o modelo fecha com *"O solicitante se responsabiliza pela
  veracidade das informações prestadas"*, e peça sem requerente identificado não é requerimento.
  Chave PRÓPRIA e não reaproveitada da credencial: trocar a conta de acesso não pode trocar o
  signatário de uma peça em silêncio.
  ⚠️ **Uma imperfeição conhecida, não bloqueante:** o telefone gravado é o MÓVEL do cadastro e o
  modelo pede fixo (campo *"caso seja necessário"*, não validado).
  ✅ **A segunda imperfeição era ALARME FALSO, e caiu em 2026-09-10 a custo zero.** Este doc dizia
  que o *"CPF ***.036.521-**"* impresso na certidão 2488753 **não batia** com o `084.036.521-78` do
  cadastro, e pedia reabrir aquele PDF. Não precisa: a certidão **2515707**, emitida pela MESMA
  credencial, imprime a mesma máscara — e ela bate. O padrão esconde os **3 primeiros** dígitos e os
  **2 do verificador**: `084`.036.521-`78` → `***`.036.521-`**`. Conferir máscara de olho é o erro,
  não o dado.
- ✅ **A52/A118 (Criminal 1º grau — e-PROC) FECHARAM em 2026-09-10, R$ 0,52.**
  `certidao_tjsp_criminal_eproc` (`TjspCriminalEprocFonte`): etapa 1 `tribunal/tjsp/pedido-criminal`
  **sem `instancia`** (R$ 0,28) → etapa 2 `obter-cert-1grau` (R$ 0,24). Pedido/certidão **2515707**,
  `CertidaoPedido #29`, colhida na PRIMEIRA conferência. **Vendendo.**

  🔴 **A pergunta que esta linha carregou por semanas — "por onde sai a certidão criminal do
  eproc?" — estava endereçada ao TJSP, e a resposta estava no CATÁLOGO DO PROVEDOR.** O slug
  `tribunal/tjsp/pedido-criminal` está listado ao lado do `pedido-civel` desde sempre, e o snapshot
  de status do painel (2026-08-29) já o media em **100% / 43 s**. O que faltava não era medição de
  origem nem resposta de tribunal: era ler o que já estava no repositório. Ver
  [[feedback-construir-nunca-pedir-liberacao]].

  🔴 **Só o PDF respondeu, e ele fecha a linha em letras.** O payload não diz o sistema em lugar
  nenhum — nem `tipo_certidao`, que nomeia a instância (*"Comarcas e Turmas Recursais (Primeiro
  Grau) - Criminal"*), não o acervo. O documento diz:

  > *"CERTIFICAMOS que, pesquisando os registros de distribuições de AÇÕES CRIMINAIS **no sistema
  > eproc**, verificamos NADA CONSTAR em nome de: F. D. D. SERVICOS LTDA"*
  >
  > *"**Necessário complementar com a Certidão de Distribuição de Ações Criminais SAJ SGC.**"*

  Ou seja: **não é duplicata** da `certidao_tjsp_criminal` (A115, `modelo=6`, SAJ) — é a outra
  metade do 1º grau criminal, e o tribunal manda somar as duas, igual ao par cível. Os dois cards
  agora apontam um para o outro (travado por teste), senão o comprador escolhe UM e leva metade do
  acervo achando que levou tudo.

  ⚠️ **A fonte nasceu em JANELA DE ADMIN e saiu no mesmo dia** — o ciclo completo que a janela
  existe para exigir. O ramo alternativo estava escrito antes de medir: *se o PDF repetisse o SAJ, o
  certo seria APAGAR a fonte, não abri-la, e A52/A118 continuariam abertas.* Foi descartado por
  medição, não por otimismo.

  ✅ **A inferência mais cara da classe se confirmou:** `obter-cert-1grau` serve o pedido CRIMINAL.
  O slug se chama "1º grau", não "cível", e já servia o `pedido-civel` nas duas instâncias — é o
  download do PORTAL, não do produto. Continua saindo por `advocacia.tjsp.slug_obter_criminal`
  porque esse mesmo endpoint já ficou `615` de 2026-08-01 a 2026-09-08.

  🔴 **Custo de fonte nova se MEDE, não se herda da irmã.** O `pedido-criminal` custa **R$ 0,28**,
  não os R$ 0,26 do cível: a simetria teria escrito R$ 0,46 em `custo_provedor_ciclo` contra R$ 0,52
  reais, e o piso do Corporativo (R$ 0,40) já fica abaixo dos dois.

  ✅ **Não é gated por UF, e agora está medido:** o alvo do smoke tem sede em **DOURADOS/MS** e a
  certidão saiu cobrindo *"todas as Comarcas/Foros Regionais e Distritais do Estado de São Paulo"*.
  ⚠️ O documento identifica a PJ por **nome + RAIZ do CNPJ** (*"Raiz do CNPJ: 63.112.970"*) e declara
  em caixa alta que **não vale para fins eleitorais** — as duas viraram especificidade do card.

  ℹ️ O que o recon achou continua valendo como contexto: o eproc de 1º grau é **três instâncias em
  hosts separados**, uma delas o criminal, e a consulta pública do criminal é **por número de
  processo, não por CPF/CNPJ** — restrição da CONSULTA, que nunca disse nada sobre a CERTIDÃO.

| Host | Competência | Consulta pública |
|---|---|---|
| `eproc1g.tjsp.jus.br` + `eproc-consulta.tjsp.jus.br/consulta_1g` | Cível | por CPF/CNPJ/nome/OAB |
| `eproc1g-crim.tjsp.jus.br` | **Criminal Comum e Juizado Especial** | só por nº de processo |
| `eproc1g-ef.tjsp.jus.br` | Execução Fiscal e Fazenda Pública | — |

🔎 **Dois serviços públicos do eproc que ninguém tinha visto**, ambos `200` sem login e ambos com
cara de fonte futura: **`certidaoexecucao/consultar`** (Consulta Certidão para Execuções) e
**`consulta_autenticidade_certidao_narratoria`** — a *certidão narratória*, que o próprio TJSP
descreve como tendo "a mesma validade da certidão de objeto e pé para todos os fins de direito".
- ⏳ **Os slugs `tribunal/tjsp/eproc-lista` e `eproc-unificada` seguem sendo relação processual, não
  certidão** — isso não mudou.

**Os TRÊS próximos passos desta seção FORAM EXECUTADOS em 2026-09-10**, todos a custo R$ 0: o PDF da
2488753 foi aberto (fechou A46/A112), a `certidao_tjsp` foi religada (fechou A45/A111) e a
**A50/A116 foi CONSTRUÍDA** (`certidao_tjsp_criminal_2grau` + `RequerimentoEmailProvider`, em janela
de admin até o 1º deferimento) e **A52/A118 foi CONSTRUÍDA E FECHADA no mesmo dia**
(`certidao_tjsp_criminal_eproc`, certidão 2515707, R$ 0,52). Sobra do TJSP **uma coisa só**: o DEPRO
responder ao requerimento da A50/A116 — e isso não depende de nós.

✅ **A pendência de prova FOI FECHADA no mesmo dia** (smoke pago R$ 0,52, certidão 2502822). Não
sobra dúvida sobre o par `instancia=1`.

⚠️ Nada disso autoriza protocolar em recon: cada pedido no TJSP é ato jurídico em nome do
consultado, e pedido órfão faz o tribunal recusar o próximo por duplicidade (`620` billable).

**Fila externa, em paralelo:** perguntado à InfoSimples se o `pedido-criminal` pode expor
`instancia`, e ao TJSP (`jmendescert@tjsp.jus.br`) se a certidão do portal cobre o eproc além do
SAJ. ~~**Somar agora:** perguntar se o eproc tem competência criminal em 1º grau (fecha o A52/A118).~~
✅ **As duas perguntas MORRERAM em 2026-09-10, e nenhuma foi respondida por quem foi perguntado.** A
certidão 2515707 respondeu as duas de uma vez: o eproc tem competência criminal em 1º grau, e o
portal cobre o eproc — o PDF diz *"no sistema eproc"* e manda complementar com o SAJ. A pergunta
sobre `instancia` no `pedido-criminal` continua de pé, mas agora só interessa ao **2º grau**
(A50/A116), que segue saindo por requerimento ao DEPRO.

⚠️ **A lição é sobre a fila, não sobre o TJSP:** três semanas de espera por um e-mail que o nosso
próprio `catalogo.md` já respondia. Antes de pôr linha em "fila externa", esgotar o que está no
repositório — [[feedback-construir-nunca-pedir-liberacao]].

## Riscos achados na conferência de 2026-09-09

🔴 **`certidao_tjsp_civel` e `certidao_tjsp_falencias` entregam MEIA resposta (achado 2026-09-10).**
As duas saem do `pedido-certidao` (modelos 4 e 1), que é **SAJ SGC**. O TJSP determina que a certidão
cível do SAJ seja **complementada pela certidão do eproc** desde **31/03/2025**, e a de falências
desde **05/11/2025** — porque o acervo se partiu em dois sistemas e nenhum dos dois vê o outro. Quem
compra hoje recebe um documento que o próprio tribunal considera parcial, e **não tem como saber**.
Não é bug de código: é escopo de produto vendido antes de a base se dividir.
✅ **METADE RESOLVIDA em 2026-09-10:** a `certidao_tjsp` (eproc) voltou à vitrine ao lado da do SAJ, e
o card diz que uma complementa a outra. O que **falta** é o lado do falências (modelo 1), que não tem
irmã de eproc própria — pelo texto do TJSP ele se complementa com a MESMA certidão cível do eproc,
o que precisa ser confirmado antes de escrever isso no card.

🔴 **`pge_sp_cndt` (A16/A82) está na vitrine e nunca emitiu.** `pronta()` devolve `true` e a chave
está em `fontes_publicas_liberadas`, mas o ledger `provedor_custos` (completo desde 2026-08-22, 933
linhas) **não tem uma execução dela**, e a última medição registrada foi `620` billable —
autorização manual pendente no GOV.BR/PGE-SP, que a do MTE **não** substitui. O README ainda a
lista como "já gated": código e doc divergem, e quem vende é o código. A `mte_certidao_debitos`
tinha o mesmo `620` e hoje soma 16 × `200` — o caminho é conhecido, falta executá-lo.

## Log de progresso

- **2026-09-10** — ✅ **A52/A118 FECHADAS no mesmo dia em que foram construídas, R$ 0,52.**
  `certidao_tjsp_criminal_eproc`: `pedido-criminal` **sem `instancia`** (R$ 0,28) → `obter-cert-1grau`
  (R$ 0,24), pedido/certidão **2515707**, colhida na 1ª conferência, `CertidaoPedido #29`. **Vendendo.**
  🔴 A pergunta que travava a linha por semanas — *"por onde sai a certidão criminal do eproc?"* —
  estava endereçada ao TJSP e a resposta estava no nosso `catalogo.md`, com o slug medido em
  100%/43 s desde 2026-08-29. O bloqueio era de leitura, não de origem.
  🔴 **Só o PDF respondeu:** *"AÇÕES CRIMINAIS **no sistema eproc**"* + *"Necessário complementar com
  a Certidão de Distribuição de Ações Criminais SAJ SGC"*. Não é duplicata da A115 (SAJ) — é a outra
  metade, e os dois cards passaram a apontar um para o outro.
  🔴 **Custo se mede:** o `pedido-criminal` custa R$ 0,28, não os R$ 0,26 do cível — a simetria teria
  subestimado o ciclo em R$ 0,06, abaixo do piso de R$ 0,40 do Corporativo.
  ⏳ Nasceu em janela de admin e saiu no mesmo dia — com o ramo alternativo escrito ANTES de medir
  (*PDF do SAJ ⇒ apagar a fonte*). 16 testes verdes.
  🔧 Colateral: hook `TjspPedidoCertidaoFonte::instancia()` (`null` = param ausente); a irmã de 2º
  grau declara `'2'` por ele em vez de montar `['instancia' => '2'] + parent`. E a marca do TJSP
  entrou em `orgaos.por_fonte` para as DUAS criminais novas — a de 2º grau estava sem.
- **2026-09-10** — ✅ **A115/A117 NO AR em PJ, PDF na mão.** Etapa 2 colheu as duas na primeira
  conferência: certidões **4557964** (AÇÕES CRIMINAIS) e **4558014** (EXECUÇÕES CRIMINAIS), ambas
  NADA CONSTAR contra o CNPJ, naturezas conferidas ABRINDO o arquivo. `tipos_pessoa` aberto para PJ
  nas duas, `config:cache` nos três containers + `queue:restart` (a vitrine vender enquanto o worker
  recusa é o modo de falha do lote #423). Placar **66 → 68 de 86**. Custo total: **R$ 0,96**
  (2 × R$ 0,24 de etapa 1 + 2 × R$ 0,20 de etapa 2).

- **2026-09-10** — ✅ **A117 medida também: a abertura é da FAMÍLIA, não de um modelo.** O
  `modelo=7` (execução penal) aceitou CNPJ nas mesmas condições do 6 (pedido 100243044, R$ 0,24) —
  e ele exige `nome_mae` igual ao 6. Ou seja, as exigências que fizeram alguém escrever
  `aceitaPessoa() = ['PF']` pendem do **ramo PF do formulário**, nunca do modelo. Custo total do
  destrave: **R$ 0,48** em duas chamadas.

- **2026-09-10** — 🟠 **A115/A117 destravadas na etapa 1: o bloqueio era declaração nossa.**
  As duas fontes criminais do TJSP nasceram `aceitaPessoa() = ['PF']` por PRESUNÇÃO — ninguém tinha
  mandado um CNPJ. A origem aceitou (`200`, pedido 100242980, R$ 0,24, `pessoa: "Jurídica"`), e os
  params do `modelo=6` em PJ são idênticos em forma aos do `modelo=4`, que já vendia em PJ há
  semanas. 🔴 **A lição não é sobre o TJSP:** `aceitaPessoa()` é contrato COMERCIAL escrito à mão, e
  quando ele é mais estreito que a origem ninguém descobre — não há erro, não há log, a fonte
  simplesmente não aparece. Vale auditar as outras fontes que declaram um tipo só sem smoke que o
  justifique. ⏳ Vitrine mantida fechada para PJ até a etapa 2 entregar o PDF.
  ⚠️ Corrigida também a contagem do placar: as ❌ são **6** e-PROC + 2 criminal 2º grau + 2 criminal
  PJ, não "5/2/3" (o total de 10 estava certo, a repartição não).

- **2026-09-09** — 🟡 **A10/A75 CONSTRUÍDA como assistida** (`cartorio_pj_certidao`), 6 testes.
  🔴 **A decisão que mudou o desenho: não era robô, era serviço.** As três portas da Central
  ONRTDPJ foram medidas e nenhuma serve a máquina — senha **descontinuada** (confirmado pelo
  suporte por escrito), gov.br com hCaptcha invisível, certificado exigindo **e-CPF** (o nosso A1
  é e-CNPJ). Mas o hCaptcha só barra ROBÔ: para uma pessoa é um clique, e a central publica que
  *"qualquer pessoa pode requerer, em seu próprio nome, certidão de qualquer pessoa jurídica"* —
  sem procuração. Fecha 2 linhas **sem comprar certificado nenhum**.
  ⚠️ **Eu tinha superdimensionado o e-CPF** dizendo que ele destravaria "a parede recorrente do
  gov.br". Conferido: **12 fontes** usam essa família de credencial e as que importam já rodam com
  o e-CNPJ atual (8 execuções `200` nas JUCESP). As duas que sobram — `receita_situacao_fiscal` e
  `pge_sp_cndt` — pedem AUTORIZAÇÃO MANUAL do titular no portal, que certificado nenhum resolve.
  O e-CPF resolveria o A10/A75 e mais nada; a R$ 130–250/ano, só compensa com volume.
  💰 **Nasce SEM PREÇO e invisível na vitrine**, de propósito: `taxa_reais = 0` → `pronta()` false.
  O emolumento não é público (medido, R$ 0: as páginas abertas da central não o publicam) e sai da
  tabela do estado do CARTÓRIO onde a PJ está registrada, não da sede do cliente. **Vender repasse
  sem saber o custo é apostar dinheiro nosso** — regra que a CETESB já tinha estabelecido.

- **2026-09-09** — ✅ **Robô próprio da busca inversa NO AR, R$ 0,00 de provedor.**
  `JucespNireSocioDiretaFonte` + `JucespProvider` + `docker/rpa/src/jucesp/`, plugados no
  `CaminhoDiretoResolver` (o cliente compra `jucesp_nire_socio`, o motor troca a instância).
  **Paridade MEDIDA, não presumida**: mesmo alvo, mesmo dia, as MESMAS 7 empresas que a paga
  devolve por R$ 0,28. Lote #614 em produção: `custo 0`, `billable false`, **zero linha no ledger**.
  🔴 Três coisas quase passaram em silêncio e viraram guard no código:
  **(1)** o portal filtra INATIVAS por padrão e devolvia 4 das 7 — trocar o caminho sem destravar
  isso perderia 3 empresas sem ninguém notar;
  **(2)** o parser caçava `IDNire=` em `href` e colhia ZERO de uma busca com 4 resultados, porque a
  relação vem numa TABELA e o "DETALHES" é postback — hoje `total > 0` com zero linha lida é FALHA,
  não "nada consta";
  **(3)** captcha de imagem (5 caracteres, resolvido pelo `CapSolver` em ~0,2 s) jamais vira lista
  vazia: só o texto "não encontrou nenhuma empresa correspondente" da própria origem produz VAZIO.
  ⚠️ Registrar a fonte no `FonteRegistry` exigiu os 4 registros do presenter (ORDEM, sigla, bucket,
  rótulo) — sem eles ela entrega e SOME da tela, que foi o buraco do lote 553.
- **2026-09-09** — 🔴 **A10/A75 travou num e-CPF.** O suporte do ONRTDPJ confirmou que o login por
  SENHA foi descontinuado: sobram gov.br (hCaptcha invisível, medido) e certificado de **pessoa
  física** — o nosso A1 é e-CNPJ. Um e-CPF destravaria também o **gov.br por certificado**, que é a
  parede recorrente da JUCER, do CADIN Federal e da `receita_situacao_fiscal`.

- **2026-09-09** — 🔴 **A11/A76 entregues, e a causa era NOSSA.** A `jucesp_nire_socio` passou 6
  semanas fora da vitrine marcada como "positivo nunca observado" porque mandávamos o documento em
  **dígitos crus** onde a origem lê **máscara** — ela repassa o valor a um campo de busca textual.
  Medido no portal logado com o nosso A1, mesmo alvo e mesmo minuto: `23004658844` → "Resultados
  0 - 0 de 0"; `230.046.588-44` → "1 - 4 de 4". Com o fix, `200` e **7 empresas**. Placar 64 → 66.
  ⚠️ **Eu declarei a fonte "quebrada" antes de checar a grafia do parâmetro** — 5 `612` billable
  (R$ 1,40) em alvos que tinham resposta, e uma retirada de vitrine que não precisava ter
  acontecido. O README do provedor avisa que descobrir param na marra custa dinheiro; o corolário é
  que **grafia de param é a PRIMEIRA hipótese quando uma busca devolve vazio**, não a última.
- **2026-09-09** — ✅ **Login por certificado A1 na JUCESP PROVADO** (`Olá, F D D SERVICOS LTDA`),
  e ele dispensa o gov.br: o SSO serve **hCaptcha invisível** já na tela do CPF e a senha nem chega
  a ser digitada, enquanto o botão "Acesso por certificado" entra direto. A política
  `AutoSelectCertificateForUrls` ganhou o host no `docker/rpa/Dockerfile` (sem ela o clique trava
  em `Runtime.callFunctionOn timed out`, que é o modal nativo). **Abre caminho para o A9/A74 por
  robô próprio** — e a Pesquisa Avançada tem `txtDocumentoSocio` e `txtSocios`, ou seja, a busca
  reversa existe no portal a R$ 0 de provedor. ⚠️ A JUCESP pede **captcha de imagem** depois de
  algumas buscas na mesma sessão (imagem, não hCaptcha), e a certidão do `IDProduto=13` custa
  **R$ 91,06** debitados de saldo de créditos da conta — que hoje está **zerado**.

- **2026-09-09** — **A28/A94 e a PF da CEAT digital ENTREGUES.** `cetesb_cnd` liberada (decisão do
  dono) e `ceat_trt_digital` provada em CPF (`200`, certidão negativa emitida). Placar **62 → 64**.
  🔴 A liberação expôs dois pontos de operação que valem para toda fonte nova: **worker e scheduler
  têm config CACHEADA** (a vitrine venderia e o worker recusaria — modo de falha do lote #423), e
  **PF tem DOIS interruptores** (`.env` para executar, `catalogo_fontes.tipos_pessoa` para aparecer).
- **2026-09-09** — **Recon R$ 0 das 4 nunca medidas.** CETESB (A28/A94) e Cartório Civil de PJ
  (A10/A75) TÊM caminho — 4 UFESP no SIGAM e a Central ONRTDPJ, que é o mesmo desenho do ONR.
  AIASIGAM (A29/A95) está atrás do login SEMIL. **CADIN Federal (A20/A86) não sai por desenho**:
  só o próprio contribuinte consulta, e não há certidão. De quebra, a A9/A74 foi RECLASSIFICADA —
  a JUCESP emite a certidão de participação societária, ao contrário do que eu tinha registrado.
- **2026-09-09** — **A64/A130 ENTREGUES**: `ceat_trt_digital` no ar (PJ), 12 testes, smoke pago de
  R$ 0,24. Placar 60 → **62 de 86**. O smoke corrigiu preço, shape e contagem no README do
  provedor, e o catálogo mostrou que o endpoint existe em 3 TRTs (2, 7 e 10), não em 2.
- **2026-09-09** — Conferência linha a linha da planilha contra a vitrine real
  (`CatalogoFontesAvulsas::grupos()` em PF e PJ). Placar inicial: 60 ✅ / 10 🟡 / 16 ❌. Achados:
  o bloco criminal da PJ não entrega nada, o CEAT eletrônico nunca foi implementado e o
  `pge_sp_cndt` vende sem prova de emissão.
