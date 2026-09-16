---
status: pendente
atualizado: 2026-09-16
owner: OficialData
tags: [advocacia, certidoes, tjpr, pr, distribuicao, rpa, custas, pix]
---

# Certidões de distribuição do Paraná — duas origens, e as duas cobram

> 📋 **Esta é uma SPEC, não um relatório de entrega. Nada aqui está construído.** O que existe é a
> medição de **2026-09-15/16** — GET + Chrome headless, **nada enviado, nada pago, R$ 0** — que
> fecha o gap *"PR — 1º grau ainda não verificado"* do levantamento nacional.
>
> Contexto e ordem das 27 UFs: [`certidoes-distribuicao-nacional.md`](certidoes-distribuicao-nacional.md) ·
> Padrão das famílias já entregues: [`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md) e
> [`certidoes-distribuicao-tjal.md`](certidoes-distribuicao-tjal.md) ·
> A perna de pagamento, que nasce aqui e serve BA e CE: [`../../plataforma/pagamento-de-custas.md`](../../plataforma/pagamento-de-custas.md)

## 1. O achado que reescreve o levantamento

**O Paraná não tem "a" certidão de distribuição. Tem duas origens, com donos diferentes.** O
levantamento de 2026-09-14 classificou o PR como "1º grau não verificado, granularidade por
comarca, esforço alto". Estava certo no rótulo e incompleto no motivo:

| Grau | Quem emite | Granularidade |
|---|---|---|
| **2º grau** | o **TJPR**, num formulário único no portal | **estadual** — cobre os 399 municípios |
| **1º grau** | o **Ofício do Distribuidor da comarca**, cartório delegado, com site e catálogo próprios | **por comarca** — ~160 delas, e o TJPR lista **6 com site** |

🔴 **E a lista de tipos que o cliente pede — cível, falência, inventário, família — mora quase toda
no 1º grau.** O 2º grau só divide **Cível × Criminal**. Não existe "falência", "inventário" nem
"especial" (essa última é do DF) em 2º grau no PR.

## 2. 2º grau — TJPR, estadual, um formulário só

Portlet Liferay `br.jus.tjpr.portlet.certidaoProcessosJudiciais.CertidaoProcessosJudiciaisPortlet`,
em `www.tjpr.jus.br/certidao-de-2-grau-para-pessoa-juridica` (e `-pessoa-fisica`).

### 2.1 O que o formulário declara

| Campo | Valores medidos |
|---|---|
| `codTipoSolicitante` | `0` pela pessoa/PJ a ser certificada · `1` por procuração · **`2` por terceiro interessado** |
| `materia` (PJ) | `CIVEL` · `CRIMINAL` |
| `materia` (PF) | `CIVEL` · `CRIMINAL` · `CRIMINAL_MILITAR` |
| do solicitante | `nome`, `cpf`, `email` + `emailRepetido`, `telefone` — todos obrigatórios |
| do alvo PJ | `razaoSocial`, `cnpj` |
| pagamento | **`codigoBoleto`**, obrigatório |
| anexo | `tipoDocumento` (`DOCUMENTO`/`BOLETO_BANCARIO`/`COMPROVANTE`/`PROCURACAO`) + 1 `input[type=file]` |
| captcha | `answer`, servido por `/o/captcha/v1.0/captcha/challenge` |

`materia` é **escalar**: uma chamada e um PDF por matéria. Logo **duas fontes comerciais**, pela
mesma regra já aplicada em `CertidaoTrfFonteBase` (`tipo`) e `TcuCniFonteBase` (`tipo_relacao`) —
vender as duas numa fonte só cobraria uma chamada e entregaria metade do documento.

### 2.2 🟢 "Terceiro interessado" é porta oficial, e dispensa declarar vínculo

Medido no DOM renderizado, não deduzido do HTML: ao escolher `codTipoSolicitante = 2`, o checkbox
`declaroPessoaVinculada` — *"Declaro, sob as penas da Lei, que possuo vinculação com a Pessoa
Jurídica indicada abaixo"* — fica **`oculto` e `disabled`**. Com `0` ele volta a `visivel`.

Isso importa porque o validador da página lista esse campo como `required`, e ler só o HTML levaria
à conclusão errada de que a única porta exige uma declaração que seria **falsa para nós**. A origem
tem a porta certa, e ela é explícita.

### 2.3 🔴 `codigoBoleto` é obrigatório nos três modos

O campo continua `visivel` com `0`, `1` e `2`. O portal explica por quê, citando o
**Provimento Conjunto nº 331/2024**:

- **art. 2º, §8º** — sem custas para a certidão **de fins pessoais**, *"uma vez que se destina à
  defesa de direitos e ao esclarecimento de situações de interesse pessoal (inciso XXXIV do art. 5º
  da CF), sendo essa finalidade presumida quando solicitada em nome próprio"*;
- **art. 2º, §10** — *"não se aplica gratuidade às certidões expedidas à pessoa jurídica e certidões
  emitidas para terceiros"*.

**As duas portas que nos servem — PJ e terceiro — são exatamente as duas que pagam.** A gratuidade
que o STF garantiu nas **ADIs 2.259/DF e 3.278/SC** (citadas pelo próprio TJPR na página do 1º grau)
é a do §8º: vale em nome próprio, não para quem consulta a parte contrária.

### 2.4 O resto do protocolo

- **Captcha é o do próprio Liferay** (imagem de texto, `challenge`/`response`) — o mais fraco que
  existe, e resolvido pelo CapSolver como qualquer image-to-text.
- **Protocolo consultável** na aba *Protocolo*, e **código validador** impresso na lateral de cada
  página, conferível na aba *Validar certidão* — a mesma dupla que o `CertidaoRegistro` já guarda.
- **Homônimo cai em análise humana** e volta por e-mail: *"A certidão pode não ser gerada
  automaticamente. Em casos de homônimos, o sistema irá solicitar a anexação de uma cópia
  digitalizada do documento oficial (…) a certidão passará por avaliação e será enviada por e-mail."*
  → a fonte é `FonteDuasEtapas` **e** `FonteEntregaEmail`, não uma coisa ou outra.
- ⚠️ **O nginx do TJPR devolve `403` para o UA `HeadlessChrome`.** Com UA real a mesma página
  responde `200`, e respondeu **de dentro do `oficialdata-rpa-1`** — não há cerca de IP nem WAF de
  puzzle. É o oposto do CNC da CGU ([[project-cnc-cgu-waf-puzzle]]) e custa uma linha.

### 2.5 De quem é o CPF que assina o pedido

O formulário exige **`nome` e `cpf` do solicitante** — e não é o do alvo, é o de quem pede. Como
terceiro interessado, quem aparece somos nós, e **a certidão imprime quem a requereu**.

É a mesma pergunta que trava as 4 certidões atrás do GOV.BR
([`certidoes-govbr-eproc.md`](certidoes-govbr-eproc.md)): *de quem é a conta?* Só que aqui ela é
mais barata, porque não há credencial nem login — é só um par nome/CPF declarado no pedido. Ainda
assim é **decisão, não detalhe**: precisa ser uma pessoa da casa, sempre a mesma, registrada em
config como o `email_solicitante` já é. Nunca o CPF do cliente, que não pediu nada à origem.

### 2.6 🔴 O ramo PF do 2º grau está fora

Exige `nomeMae` (obrigatório) **e** o anexo do documento de identidade **da pessoa a ser
certificada**. Numa investigação de terceiro não temos nenhum dos dois, e inventar não é opção. A
certidão **eleitoral** de 2º grau é grátis e automática e cobriria cível + criminal + foro por
prerrogativa, mas é PF e exige declarar finalidade eleitoral — declarar finalidade falsa à origem
não é caminho ([[feedback-construir-nunca-pedir-liberacao]] vale para o inverso também).

## 3. 1º grau — o Ofício do Distribuidor, por comarca

O TJPR é explícito: *"o interessado poderá entrar em contato diretamente com os **Ofícios do
Distribuidor da respectiva Comarca** (…), não havendo necessidade de geração prévia da guia de
recolhimento para estes casos"*. E lista **6 unidades com sítio eletrônico**. Medidas:

| Origem | Catálogo medido | Fluxo | Serve terceiro? |
|---|---|---|---|
| **Curitiba — 1º Distribuidor** | 18 tipos: `04` feitos ajuizados (cível + 1ª a 5ª Fazenda + **falência** + concordata + família + exec. fiscal do Estado e do Município), `06` **falência/concordata/RJ/RE**, `15` **inventário**, `05`/`09` família, `02` criminal + JECrim, `08`/`13` JEC, `10`/`11` fazenda por autor, `16`/`17` outorgante/outorgado (extrajudicial), `14` criminal eleitoral, `19` estrangeiro, `20` aeroportuária, `21` PRONASCI, `80` PSS, `90` fins pessoais **grátis** | pedido → **guia por e-mail em ~2 h** → pagamento → **24 h após a compensação** → download | sim, sem procuração declarada |
| **Curitiba — 2º Distribuidor** | cível · antecedentes criminais para efeitos civis · cível por autor | guia → compensação no dia seguinte → PDF assinado ICP-Brasil | sim |
| **Curitiba — 3º Distribuidor** | **protestos** (unificada dos 6 tabelionatos de Curitiba) · **VEP** (execuções penais) | 24 h após o pagamento | exige **cadastro/login** |
| **Londrina** | 9 tipos: cível, criminal, cível+criminal, **falência/concordata/RJ**, execução fiscal, interdição/tutela/curatela, **inventário**, autor, prática jurídica | guia + comprovante anexados no pedido | 🔴 **não** — *"para certidões de terceiros é obrigatória a procuração"*, mais anexo de OAB e RG/CNH |
| **Maringá** | — | **site fora do ar** em 2026-09-15 (não resolve) | — |
| **São Miguel do Iguaçu** | — | SPA; exige render para medir | — |

**O que isso significa de cobertura:** fora dessas, a certidão de 1º grau do PR é **presencial, no
balcão do Ofício**. Vender "certidão de 1º grau do Paraná" seria falso; o que se pode vender é
**Curitiba** (e, medidas, Londrina e SMI) — declarado na vitrine pela sede do alvo, como
`TjmsPedidoFonte::comarca()` já faz.

## 4. A trava comum: custas pagas ANTES, e o PIX que salva o desenho

Toda porta útil do PR cobra, e cobra **antecipado**: o pedido só existe depois do pagamento
compensado. É o molde "pagos" da spec nacional (§6), o mesmo de BA e CE.

🟢 **E a guia do TJPR aceita PIX** — o próprio campo do sistema de guias diz *"Para pagamento via
PIX não será aceito valor a maior"*. Isso muda a natureza do problema: **PIX liquida em segundos e é
pagável por API**; boleto de convênio seria compensação de 1 a 24 h e nenhum trilho automatizável.

A guia do 2º grau sai do Funjus (`portal.tjpr.jus.br/fundos`, *Sistema Uniformizado*), já amarrada:
comarca **TRIBUNAL DE JUSTIÇA DO ESTADO DO PARANÁ**, unidade **SECRETARIA JUDICIÁRIA**, receita
**24.1 — Ato do Secretário do Tribunal de Justiça · Certidões · Tab. II, item I-a**
(`receitaId=549&unidadeId=25007245`).

**Como se paga isso é assunto de plataforma, não deste tribunal** — está em
[`../../plataforma/pagamento-de-custas.md`](../../plataforma/pagamento-de-custas.md), porque BA e CE
vão pedir o mesmo mecanismo.

## 5. As fontes propostas

### Onda 1 — 2º grau estadual (1 robô, 399 municípios)

| Chave | Matéria | Classe |
|---|---|---|
| `certidao_tjpr_civel` | `CIVEL` | `CertidaoTjprCivelFonte` |
| `certidao_tjpr_criminal` | `CRIMINAL` | `CertidaoTjprCriminalFonte` |

Sobre `CertidaoTjpr2GrauFonteBase`, PJ, como **terceiro interessado**. Robô novo em
`docker/rpa/src/tjpr/`, com UA real. `FonteDuasEtapas` + `FonteEntregaEmail` (homônimo),
`FontePrecoDinamico` (repasse das custas + margem; cortesia degrada para custo em
`AcordoComercial::regra()`, que já cobre fonte de repasse nova por construção).

🔴 **Não entram em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`**: não há revenda a substituir —
`tribunal/tjpr/processo` existe no catálogo da InfoSimples, mas é **pesquisa processual, não
certidão**. É venda nova, como o TJAL, e se precifica pela própria chave.

### Onda 2 — 1º grau de Curitiba

É onde estão **falência/concordata/RJ, inventário, família, fazenda e execução fiscal**. Uma
subclasse fina por ofício (1º e 2º Distribuidor), com o tipo do catálogo como parâmetro. Declara
**comarca = Curitiba** na cobertura, e recusa alvo de outra sede **antes do débito**
(`FonteCoberturaAlvo::foraDeCobertura()`).

### Fora do corte, por ora

**Londrina** (procuração obrigatória para terceiro — decisão jurídica, não técnica), **3º
Distribuidor** (cadastro/login), **PF de 2º grau** (§2.6), **Maringá** (site fora do ar), e as ~155
comarcas sem canal online.

## 6. Gaps — o que falta aferir antes da primeira linha

| # | Gap | Como se fecha | Onde morde |
|---|---|---|---|
| 1 | **Quanto custa** a guia do 2º grau (Tab. II, item I-a) | avançar o formulário do Funjus, o que **gera uma guia não paga em nome do nosso CNPJ** — ato externo, pede seu aval | preço de venda |
| 2 | O **PIX da guia** é BR Code dinâmico com copia-e-cola? | mesma medição do #1 | decide se a perna de pagamento é API ou app |
| 3 | O **anexo é mesmo obrigatório** para terceiro, e qual tipo basta (`COMPROVANTE`?) | primeiro envio real | etapa 1 do robô |
| 4 | **Recusa-por-processo × recusa-por-erro** são distinguíveis? | smoke de 3 alvos (limpo, com processo, inexistente) — §5 da spec nacional | libera ou mata o nível B |
| 5 | **Polo**: a certidão do TJPR cobre autor e réu, ou só passivo? | ler o PDF emitido | texto da vitrine |
| 6 | **Recorte temporal** (o 1º grau de Curitiba fala em *"busca até 20 anos"*) | ler o PDF | texto da vitrine |
| 7 | **Maringá** voltou ao ar? | reconferir | cobertura da onda 2 |
| 8 | **Qual pessoa da casa assina** o pedido como solicitante (§2.5) | decisão sua, uma vez, e vai para config | o nome impresso na certidão |

## 7. Log de progresso

- **2026-09-16** — Spec aberta. Medição de 2026-09-15/16 (GET + Chrome headless, nada enviado,
  R$ 0) estabeleceu: 2º grau estadual com matéria escalar e porta de terceiro interessado sem
  declaração de vínculo; `codigoBoleto` obrigatório nos três modos; captcha Liferay; `403` por UA
  `HeadlessChrome`; PF fora por exigir nome da mãe e documento do certificando; 1º grau é dos
  Ofícios do Distribuidor, com 4 catálogos medidos e ~155 comarcas sem canal online; guia do TJPR
  **aceita PIX**. Nada construído.
