---
status: em-andamento
atualizado: 2026-09-23
owner: OficialData
tags: [advocacia, certidoes, tjsp, infosimples, duas-etapas, sp, caminho-direto]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tjsp/README.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões de distribuição do TJSP — 5 documentos por uma família de endpoints

> ✅ **CONCLUÍDO em 2026-08-30: as 5 certidões estão NO AR e vendendo.** Os 5 pedidos foram
> protocolados e BAIXADOS na primeira conferência (certidões 4276280/4276284/4276313/4276314/
> 4276315), com o PDF de cada um conferido contra o `modelo` pedido. Custo total do smoke:
> **~R$ 2,92**, e ele derrubou 3 declarações do painel — o
> ledger está em [`../../provedores/infosimples/smokes.md`](../../provedores/infosimples/smokes.md).
> Este doc é o plano; o contrato canônico dos endpoints mora em
> [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) §4.6 — **ler de
> lá antes de codar**, não daqui.
>
> Consome: [`certidoes.md`](certidoes.md) fase 4 (máquina de 2 etapas, `certidao_pedidos`,
> `CertidaoPedidoService`) · [`README.md`](README.md) (rito de plugar fonte) ·
> [`fontes.md`](fontes.md).

> 🟢 **2026-09-11 — a CONFERÊNCIA saiu da revenda.** O motor baixa a certidão por
> `esaj.tjsp.jus.br/sco/realizarDownload.do`, R$ 0,00, em todo pedido desta família — inclusive os que a
> InfoSimples protocolou. O PROTOCOLO segue na revenda até o smoke do caminho direto. Ver §5.

## 0. Por que isto existe

> 📌 **QUADRO DO TJSP, reconferido em 2026-09-18** (`CaminhoDiretoResolver::efetiva()` com alvo real
> — não pela leitura do config):
>
> | Certidão | Caminho hoje | Custo de provedor |
> |---|---|---|
> | falências · cível · criminal · execução penal | **NOSSA** (`saj_certidoes`), em PJ **e** PF | R$ 0,00 |
> | inventários | **NOSSA** em PF — e PF é tudo que existe: o TJSP publica `tpPessoa: "F"` no modelo 54 | R$ 0,00 |
> | `certidao_tjsp` (1º grau **eproc**) · `certidao_tjsp_civel_2grau` · `certidao_tjsp_criminal_eproc` | **protocolo** na revenda · **conferência NOSSA** desde 2026-09-18 | R$ 0,28 por ciclo |
>
> 🟢 **As 5 certidões de distribuição do SAJ são NOSSAS ponta a ponta** — protocolo e conferência —,
> desde 2026-09-11. O TJSP **não depende da InfoSimples** para elas.
>
> 🔴 **As 3 que restam não são a mesma porta com outro nome: são o EPROC**, o outro sistema do
> tribunal. 🟢 **Em 2026-09-18 metade delas veio para casa** (pendência #38): a CONFERÊNCIA sai por
> `certidoes.tjsp.jus.br/certidao/download`, HTTP público, R$ 0,00 — e o ciclo caiu de R$ 0,52 para
> R$ 0,28. O que continua na revenda é só o PROTOCOLO, que exige conta **gov.br** prata/ouro a cada
> pedido; internalizá-lo é a mesma barreira de SC, TO e AC. Handoff:
> [`certidoes-govbr-eproc.md`](certidoes-govbr-eproc.md) §2.1.
>
> ⚠️ **`certidao_tjsp_inventarios` é PF-only por decisão da ORIGEM**, não nossa. A vitrine já
> declarava `['PF']`; em 2026-09-18 a trava passou também para `aplicavelPara()` na
> `TjspDistribuicaoFonteBase`, porque quem não passa pela vitrine (lote antigo, retry, API)
> protocolaria um pedido que o tribunal não emite — e o `606` da origem é BILLABLE.

> 🔴 **ESTA SEÇÃO ESTAVA DESATUALIZADA e foi corrigida em 2026-09-11 — o que ela afirmava era
> verdade em agosto e deixou de ser.** Ela dizia que a `certidao_tjsp` estava desligada e que
> `obter-cert-1grau` estava indisponível. **As duas coisas caíram**: o download voltou (medido
> `608` no lugar de `615` em 2026-09-08), a `certidao_tjsp` VOLTOU à vitrine em 2026-09-10 e o
> `pedido-criminal` entrou em 2026-09-10 como `certidao_tjsp_criminal_eproc`. O texto original fica
> abaixo como registro do que motivou esta família — não como estado da origem.

**O que motivou este plano (agosto de 2026):** `certidao_tjsp` estava desligado desde 2026-07-31
porque a etapa 2 que ele usa, `tribunal/tjsp/obter-cert-1grau`, estava **INDISPONÍVEL na origem** —
o TJSP aceitava e cobrava o pedido, e o download nunca entregava. Foi o que matou o pedido 2 do
lote 267. Existia uma segunda família, inteira, saudável, que não usávamos. Medida no painel em
2026-08-29:

```
pedido-certidao  ──▶ obter-certidao     🟢 100% / 19,5s e 1,0s
pedido-civel     ──▶ obter-cert-1grau   🔴 download INDISPONÍVEL  (voltou em 2026-09-08)
pedido-criminal  ──▶ obter-cert-1grau   🔴 idem                   (idem)
```

🔴 **HOJE AS DUAS FAMÍLIAS VENDEM, LADO A LADO, E ISSO É DE PROPÓSITO.** O acervo do TJSP está
partido em dois sistemas que não se enxergam, e cada família responde por um: `pedido-certidao` é
**SAJ**, `pedido-civel`/`pedido-criminal` é **eproc**. O próprio tribunal manda complementar um com
o outro, e a frase sai IMPRESSA nos PDFs — conferida no cível (certidão 2502822) e no criminal
(2515707). Tratar uma como substituta da outra entrega METADE do acervo, e foi o erro que custou 6
semanas de vitrine. Os 4 cards de 1º grau se apontam em `advocacia.catalogo_fontes`:

| Natureza | SAJ (esta família) | eproc |
|---|---|---|
| Cível | `certidao_tjsp_civel` (`modelo=4`) | `certidao_tjsp` (`pedido-civel`, `instancia=1`) |
| Criminal | `certidao_tjsp_criminal` (`modelo=6`) | `certidao_tjsp_criminal_eproc` (`pedido-criminal`) |

O par fecha sozinho: `pedido-certidao` devolve `pedido_data`, e `obter-certidao` **pede**
`pedido_data`. É encaixe explícito, não suposição.

**Três ganhos sobre o que temos:**

| | Família atual (`pedido-civel`) | Família nova (`pedido-certidao`) |
|---|---|---|
| Documentos | 1 (cível) | **5** (falências, inventários, cível, criminal, execução penal) |
| Credencial | ⛔ **exige GOV.BR ou A1** do solicitante | ✅ **nenhuma** |
| Etapa 2 | 🔴 indisponível | 🟢 100% |

O sumiço da credencial não é detalhe: o `TjspPedidoCertidaoFonte` roda hoje com a conta de sistema e
carrega a pendência escrita de "trocar pelo A1 do próprio usuário antes de liberar ao público". Essa
pendência **desaparece** — não há param de login nesta família.

## 1. Os 5 modelos

`modelo` é obrigatório e o painel oferece **cinco** valores. **3 e 5 não existem** — não inventar.

⚠️ **A coluna "Atrito" abaixo foi CORRIGIDA em 2026-08-30 pelo smoke.** O painel declarava
`rg`/`cin` como opcionais e amarrava `genero`/`nome_mae` ao modelo 6; a origem cobra `606` billable
dizendo outra coisa (§2.1).

| `modelo` | Nome na origem | Chave | Pessoa | Atrito REAL (medido) |
|---|---|---|---|---|
| `1` | CERT DIST — FALÊNCIAS, CONCORDATAS E RECUPERAÇÕES | `certidao_tjsp_falencias` | PJ + PF | PJ nenhum; PF exige `rg`/`cin` + `genero` |
| `2` | CERT DIST — INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS | `certidao_tjsp_inventarios` | PF | `rg`/`cin` + `genero` |
| `4` | CERTIDÃO DE DISTRIBUIÇÃO CÍVEL EM GERAL — SAJ SGC | `certidao_tjsp_civel` | PJ + PF | idem `1` |
| `6` | CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS | `certidao_tjsp_criminal` | PF + **PJ** | 🔴 `rg`/`cin` + `genero` + `nome_mae` + `birthdate`. ⚠️ Cobre só o **SAJ**: a irmã do eproc é `certidao_tjsp_criminal_eproc`, e o PDF manda somar as duas |
| `7` | CERTIDÃO DE EXECUÇÃO CRIMINAL | `certidao_tjsp_execucao_penal` | PF + **PJ** | 🔴 `rg`/`cin` + `genero` + `nome_mae` |

🔴 **A coluna "Pessoa" dizia `PF` no 6 e no 7, e isso era PRESUNÇÃO — corrigido em 2026-09-10.**
O que a origem exige só de PF é `rg`/`cin`, `genero`, `nome_mae` e `birthdate`; disso alguém
concluiu que os modelos criminais eram PF-only, e a conclusão virou `aceitaPessoa() = ['PF']` nas
duas classes. Medido com o CNPJ da nossa empresa (pedido 100242980, R$ 0,24): `modelo=6` + `cnpj` +
`razao_social` devolve `200` com `pessoa: "Jurídica"` e todo campo de PF nulo. ✅ **As duas VENDEM EM PJ desde 2026-09-10**, com a
etapa 2 colhida na primeira conferência e o PDF conferido: certidão **4557964** (AÇÕES CRIMINAIS) e
**4558014** (EXECUÇÕES CRIMINAIS), NADA CONSTAR contra o CNPJ. 🔴 A abertura da vitrine foi passo
SEPARADO da etapa 1 — `200` no pedido é aceite do requerimento, não emissão. Ver [`../imobiliaria/anexo-antecessores-sp.md`](../imobiliaria/anexo-antecessores-sp.md) §pendências.

🔥 **A `4` CONTÉM a `1` e a `2`** — lido no PDF real: ela pesquisa "AÇÕES CÍVEIS, FAMÍLIA E
SUCESSÕES, FALÊNCIAS, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E EXTRAJUDICIAIS, EXECUÇÕES FISCAIS E
JUIZADOS ESPECIAIS CÍVEIS". As específicas só valem à parte quando o destinatário as exige pelo
nome (licitação, cartório). A vitrine diz isso no card, senão o cliente compra três vezes o mesmo
alcance.

🔥 **A `1` é a que o mercado pede pelo nome, e não tínhamos equivalente para SP.** ⚠️ **Não confundir com a fonte
`falencias` que já vendemos** (`tribunal/tst/banco-falencias`): aquela é **lista de indício**, esta é
**certidão de distribuição** — documento autenticável. Coisas diferentes, e o cliente pede a segunda.

⚠️ **A `6` é a irmã judicial do `antecedentes_sp`, não a mesma coisa.** O `antecedentes_sp` é
atestado da **SSP-SP** e exige RG paulista (medido: RG de outro estado devolve `607` **cobrado**).
A `6` é certidão do **tribunal**; ela também pede RG, mas aceita RG de qualquer estado — o smoke
passou com um RG da SEJUSP/**MS**. Sem gênero, mãe ou nascimento no cadastro a fonte fica
**INDISPONÍVEL e não cobra** (`aplicavelPara` = false). A `7` dispensa só o nascimento — não é a
"porta sem atrito" que o painel sugeria.

### 2.1 🔴 As três exigências que o painel esconde (uma chamada paga cada)

| Erro `606` **billable** | Painel dizia | Regra real |
|---|---|---|
| *"O parâmetro 'rg' não pode ser vazio caso o parâmetro 'cpf' seja preenchido."* | opcional | **`rg` OU `cin` em toda PF** |
| *"O parâmetro 'genero' não pode ser vazio caso 'modelo' seja 1, 2, 4 ou 5 para PF."* | só modelo 6 | **toda PF** (disparou no modelo **7**, que a mensagem nem lista) |
| *"O parâmetro 'nome_mae' não pode ser vazio caso 'modelo' seja 6 ou 7."* | só modelo 6 | **modelos 6 e 7** |

`TjspDistribuicaoFonteBase::faltandoPf()` barra o alvo incompleto ANTES da chamada: sem isso todo
cliente PF sem RG no cadastro pagaria R$ 2,00 por uma recusa. O que o cadastro tiver de
`nome_mae`/`birthdate` vai junto em qualquer modelo — descobrir a próxima exigência custa R$ 0,24.

## 2. Contrato (resumo — o canônico é o §4.6 do doc do provedor)

**Etapa 1 · `tribunal/tjsp/pedido-certidao`** — site `esaj.tjsp.jus.br/sco/abrirCadastro.do`.
R$ 0,04 adicional (real ~R$ 0,20).

| Param | Obrig. | Nota |
|---|---|---|
| `modelo` | ✅ | 1 · 2 · 4 · 6 · 7 |
| `email_envio` | ✅ | 🔴 **1 uso a cada 30 min por endereço** — ver §3 |
| `nome_completo` + `cpf` | PF | |
| `razao_social` + `cnpj` | PJ | |
| `rg` / `cin` | PF, opcional | ⚠️ com `cin`, o RG sai como "DECLARA NÃO POSSUIR RG"; **pedido com RG preenchido pelo número do CPF NÃO é processado** |
| `genero` (`M`/`F`), `nome_mae`, `birthdate` (ISO) | modelo 6 | |
| `nome_pai` | — | |
| `naturalidade_municipio`, `naturalidade_uf` | modelos 6 e 7, PF | opcionais |

Saída: **`numero_pedido`**, **`pedido_data`**, `normalized_pedido_data`, `modelo` (por extenso),
`pessoa`, eco dos dados, `site_receipt`.

**Etapa 2 · `tribunal/tjsp/obter-certidao`** — site `esaj.tjsp.jus.br/sco/**realizarDownload.do**`.
R$ 0,20. **Sem credencial.** ⚠️ Desde 2026-09-11 a conferência não passa mais por aqui — §5.

Params: `numero_pedido`✅ + `cpf`/`cnpj` + **`pedido_data`** (ISO `aaaa-mm-dd`).
Saída: `certidao_codigo`, **`conseguiu_emitir_certidao_negativa`**, `emissao_data`, `mensagem`,
`numero_pedido`, `site_receipt`.

### 🔴 Quatro armadilhas do contrato

1. **`pedido_data` vai em ISO, não em `d/m/Y`.** O texto do painel exige zeros e recusa
   `1985-4-22`; o eco do `header` mostra `22/12/2021`, que é **renderização, não formato de
   entrada**. Mesma pegadinha do `data_pedido` do TJMS.
2. **Os nomes dos campos DIVERGEM do endpoint antigo.** `certidao_codigo` ≠ `numero_certidao`,
   `emissao_data` ≠ `data_emissao`, e o veredito é `conseguiu_emitir_certidao_negativa` em vez de
   `nada_consta`. Copiar o `mapearObter` do `TjspPedidoCertidaoFonte` **não funciona**.
3. **`conseguiu_emitir_certidao_negativa: false` NÃO é "Positiva"** — é falha de emissão →
   **INDETERMINADO**. Mesma regra do `pref/sp/sao-paulo/iptu`, do `PgeSpCndtFonte` e do
   `antecedentes_sp`. Ler esse `false` como "consta" acusaria o alvo numa fonte paga.
4. **A resposta NÃO traz `tipo_certidao` nem `instancia`** — some a forma de conferir, pelo payload,
   se voltou a certidão que foi pedida. É o buraco exato que fez o TJMG entregar uma **cível** para
   um pedido **criminal** em 2026-08-28 e obrigou a criar `RpaTjmgProvider::exigirNatureza`. Aqui a
   natureza é fixada na etapa 1 (o `modelo`), então o risco é menor — mas **o primeiro smoke tem de
   abrir o PDF e conferir**, nunca confiar no payload. ✅ No caminho direto (§5) a natureza e o
   documento são conferidos no texto do próprio PDF, a cada entrega.

## 3. 🔴 O `email_envio` — a restrição que molda o desenho

> "Deve-se usar um endereço de email apenas 1 vez a cada 30 minutos."

Um cliente pedindo as 5 certidões de um alvo = 5 pedidos. Com endereço fixo, isso é **2h30 de fila**.

✅ **Resolvido em 2026-08-29: o catch-all do domínio está LIGADO e testado.** Medido — 6 endereços
inventados (`certidoes01@`…`05@` e `certidoes-c2d4babc@`) chegaram todos na caixa `certidoes@` na
primeira tentativa, em segundos.

⚠️ **Sub-endereçamento com `+` NÃO funciona nesta hospedagem** (medido: `certidoes+xxx@` não chega,
`certidoes@` chega em 12 s). Usar `-`, nunca `+`.

**Desenho:** endereço único por pedido, `certidoes-<hash>@oficialdata.com.br`.

- 🔴 **O endereço é decidido no pedido e GRAVADO junto dele. Nunca recalculado depois.** Com pedido
  em voo, o tribunal responde no endereço que constava nele; recalcular perde a certidão. É a mesma
  razão pela qual a caixa só pôde ser trocada em 2026-08-12 **com a fila zerada** (ver `.env`).
- 🟢 **O endereço vira a chave de correlação**: o `To:` da mensagem que chegar já diz de qual pedido
  ela é. Isso apaga qualquer tabela de pool/rotação.
- 🔴 **O leitor precisa de filtro.** Catch-all faz o domínio aceitar e-mail para endereço
  inexistente, então spam passa a cair na caixa da máquina. `ImapInboxReader`/o ingestor só devem
  processar mensagem cujo `To:` case com `certidoes-<hash>@` de um pedido conhecido; o resto é
  **ignorado sem virar linha em `certidao_email_quarentenas`** — senão repete o problema de
  2026-08-12, em que resposta humana escondia a falha real.

## 4. Plano de implementação

A máquina de 2 etapas **já existe** e não precisa de nada novo: `FonteDuasEtapas` +
`CertidaoPedido` (`certidao_pedidos`, estados `solicitada → processando → disponivel → baixada`) +
`ProcessarConsultaJob` (detecta a interface e cria o pedido) + `VerificarCertidaoPedidoJob` +
`CertidaoPedidoService`. Isto aqui é **preencher um molde**, não obra nova.

### F1 · Endereço único por pedido — ✅ 2026-08-30
- [x] `App\Support\EmailPedidoCertidao` gera `certidoes-<hash>@` a partir de
      `Marca::emailSolicitante()` — deriva do domínio configurado, nunca literal. Separador `-`
      (o `+` foi medido e não chega). Gate `advocacia.catchall_pedidos` (`ADVOCACIA_CERTIDOES_CATCHALL`);
      desligado devolve a caixa fixa
- [x] Endereço gravado em `certidao_pedidos.correlacao.email_envio`, decidido na etapa 1: a fonte
      memoiza por documento entre `params()` e `extrairCorrelacao()`, e prefere o eco da origem
- [x] Filtro no leitor: `EmailRecebido::destinatarios` (To/Cc + `Delivered-To`/`X-Original-To`) e
      `CertidaoEmailIngestor` — sub-endereço sem pedido conhecido é **ignorado sem virar
      quarentena**, e pedido de PROTOCOLO não é finalizado pela cópia de cortesia do tribunal
- [x] Testes: `tests/Unit/Advocacia/EmailPedidoCertidaoTest.php` + 4 casos novos em
      `tests/Feature/Advocacia/CertidaoEmailIngestorTest.php` + persistência da correlação em
      `CertidaoPedido2EtapasTest`

### F2 · Base + as 5 fontes — ✅ 2026-08-30 (gated até o smoke)
- [x] `TjspDistribuicaoFonteBase` (extends `FonteCertidaoInfoSimples`, implements `FonteDuasEtapas`
      + `FonteEtapa2FalhaTransitoria`) — params, `slugObter`, `extrairCorrelacao`
      (`numero_pedido` + `pedido_data` + `email_envio`), `paramsObter` e `mapearObter` num lugar só
- [x] 5 filhas: `TjspFalenciasFonte` (1) · `TjspInventariosFonte` (2) ·
      `TjspCivelDistribuicaoFonte` (4) · `TjspCriminalFonte` (6) · `TjspExecucaoPenalFonte` (7)
- [x] Registradas no `AppServiceProvider` **depois** de instanciadas (o boot inteiro cai em 500 se
      a classe não fecha os contratos — memory `feedback-fonte-nova-derruba-boot`)
- [x] Preço R$ 2,00 em `config/consultas.php` e em `advocacia.precos_por_fonte` (2 etapas não cabe
      em R$ 1,00, mesma conta de TJMS/TJRJ/TJSC) + rótulo + esfera + marca do órgão + ORDEM/SIGLAS/
      ORGAO no `ResultadoDetalhePresenter` (sem os 4 registros a fonte **cobra e não aparece**)
- [x] No grupo `judicial` de `advocacia.grupos` e com `catalogo_fontes` próprio (descrição + chips)
      — a vitrine é o `CatalogoFontesAvulsas`, não o `FonteRegistry`
- [x] `advocacia.tjsp_distribuicao`: prazo inicial 60 min, backoff `[60, 240, 720, 1440]`, teto 5.
      Bloco PRÓPRIO — reaproveitar o `advocacia.tjsp` mandaria `finalidade`/`pais`/`instancia`, que
      a família nova não conhece (`607` billable)

### F3 · Smoke — ✅ 2026-08-30, as 5 provadas ponta a ponta (~R$ 2,92)
- [x] Começou pelo `modelo 1` (falências), PJ, CNPJ da casa — e só avançou com a anterior
      confirmada, porque cada modelo muda os params e param recusado é `606` **billable**
- [x] Saída salva em arquivo antes de cada chamada; evidência (8 saídas, 5 JSON crus, 5 PDFs) em
      `storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-08-30-tjsp-distribuicao/`
- [x] 🔴 **PDF aberto e natureza conferida nos 5** — é a única forma, já que a etapa 2 não devolve
      `tipo_certidao`. Falências → "PEDIDOS DE FALÊNCIA, CONCORDATAS…" · inventários →
      "INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS" · execução penal → "EXECUÇÕES CRIMINAIS" ·
      criminal → "AÇÕES CRIMINAIS" · cível → o superset. **Nenhuma trocada**
- [x] Etapa 2 fechou na PRIMEIRA conferência nas 5 (o TJSP emitiu em minutos, apesar de não
      declarar prazo). Certidões 4276280 · 4276284 · 4276313 · 4276314 · 4276315, todas NEGATIVAS
- [x] ⚠️ O órfão já tem remédio: `consulta:smoke-fonte --registrar-pedido --user=<id>` cria o
      `CertidaoPedido` da etapa 1 e o sweep colhe a etapa 2. **Usar sempre** — sem a flag o
      protocolo existe na origem e não no banco, e o tribunal recusa o retry por duplicidade
      (`620` billable), como aconteceu com TJSP (2026-07-31) e TJSC nº 7253495 (2026-08-02)
- [x] Registrado no `smokes.md` do provedor
- [x] As 5 em `advocacia.fontes_publicas_liberadas` — no ar e vendendo a R$ 2,00

Comando (o alvo precisa estar no cadastro do `--user`, e o CNPJ na allowlist de teste):

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan consulta:smoke-fonte certidao_tjsp_falencias \
    --cnpj=<cnpj-da-casa> --nome='<RAZÃO SOCIAL EXATA>' \
    --registrar-pedido --user=<id> --dump=/tmp/tjsp-falencias.json --force > smoke.txt 2>&1
```

### F4 · Aposentar o caminho velho — ✅ 2026-08-30
- [x] `certidao_tjsp` (o `TjspPedidoCertidaoFonte`, família quebrada) saiu do grupo `judicial` de
      `advocacia.grupos`: a `certidao_tjsp_civel` entrega o mesmo documento por um caminho que
      funciona e sem GOV.BR, e manter as duas lado a lado ofereceria ao comprador a que cobra o
      pedido e nunca entrega o download
- [x] A LEITURA do bloco antigo continua (ORDEM/SIGLAS/ORGAO do presenter intactos): resultado já
      comprado segue exibido, como a `jucesp_ficha` faz desde 2026-07-30
- [ ] ⚠️ A busca PROCESSUAL do TJSP (`tjsp_primeiro_grau`/`segundo_grau`) **não** foi tocada e não
      deve ser: a própria certidão de falências manda "complementar com a certidão Comarcas e
      Turmas Recursais (Primeiro Grau) Cível", que é outro documento

### F5 · Caminho direto — o SAJ lido por nós (pendência #21)

Ver §5. Conferência e protocolo (PJ) NO AR em 2026-09-11; o ramo PF está construído e desligado.

- [x] Medição da origem (captcha, sessão, fluxo, obrigatoriedade por modelo) — R$ 0,00
- [x] 1 protocolo real autorizado (pedido 100278979, modelo 58, CNPJ da casa) e PDF baixado por `curl`
- [x] `CertidaoSajPdf` + `SajCertidoesProvider` + 5 fontes `*_direta` + troca no resolver + PDF por
      bytes no motor — 35 testes novos
- [x] E2E da conferência em produção: pedido #30 gravado com slug e correlação da REVENDA → `baixada`,
      certidão 4593223, md5 idêntico ao do `curl`, 0,83 s, nenhuma chamada à InfoSimples
- [x] Conferência liberada para as 5 (default de `advocacia.fontes_publicas_liberadas`)
- [x] Protocolo: token do CapSolver ACEITO pelo TJSP — POST sem campos barrado nos campos, nada protocolado, US$ 0
- [x] Protocolo: smoke PJ pelo motor — pedido 100280308 (modelo 52, cível), `CertidaoPedido #31`
- [x] `SAJ_CERTIDOES_PROTOCOLO_DIRETO` LIGADO (default do config), por decisão do dono do repo — a
      prova que o sustenta é o TJMS ponta a ponta; o PDF do #31 ainda não saiu
- [ ] Abrir o PDF do #31 quando o TJSP liberar (é a única família do TJSP com protocolo nosso ainda sem PDF)
- [x] `IntegracaoStatusSeeder` rodado — as **6** chaves `*_direta` conferidas em `integracao_statuses`
- [x] PF pelo caminho direto CONSTRUÍDA e gated em `advocacia.fontes_pf_liberadas` — mapa por modelo
      (`camposPfDoModelo()`), RG recomposto de `rg`+`rg_digito`, CIN pela expressão do tribunal, 13 testes
- [x] PF: 2 protocolos reais pelo motor (2026-09-12, CPF do dono) — **100309713** modelo 6 com o conjunto
      COMPLETO e **100309714** modelo 52 com o MÍNIMO; `CertidaoPedido` #33 e #34
- [x] PF: os 2 PDFs abertos e conferidos — certidões **4624598** (criminal) e **4624600** (cível),
      Negativas, na 1ª conferência, no acervo como `certidoes` #204/#205
- [x] **PF LIGADA nas 5** (2026-09-12, decisão do dono) — a lista validada passou a viver em CÓDIGO
      (`$fontesPfValidadas` no `config/advocacia.php`), somada à env, com `config:cache` nos 5
      contêineres e `queue:restart`
- [x] TJMS: base comum `SajDistribuicaoDiretaFonteBase` e `certidao_tjms_direta` (cível, modelo 91) — download
      provado sem ato, 7 testes novos
- [x] TJMS: 1º protocolo real pelo motor — pedido 10678723 (modelo 91, cível), `CertidaoPedido #32`
- [x] TJMS: PDF aberto e conferido — certidão **596652**, NEGATIVA, reconferida pelo motor em produção e
      gravada em `certidoes` com validade até 11/10/2026
- [x] TJMS liberado: `certidao_tjms` **e** `certidao_tjms_direta` em `fontes_publicas_liberadas` — antes
      disto o TJMS nunca tinha vendido
- [x] TJSC medido: é eproc + GOV.BR ouro/prata, não SAJ — saiu desta fila e entrou na frente GOV.BR (§7, item 5)

## 5. Caminho direto — o SAJ lido por nós (pendência #21)

> Medido em 2026-09-11 do IP de produção, R$ 0,00, com UM protocolo real autorizado. Evidência (páginas,
> PDFs, sondas): `assets-privados/smokes/2026-09-11-tjsp-sco-direto/`. Código: `SajCertidoesProvider`,
> `SajCertidoes\CertidaoSajPdf`, `TjspDistribuicaoDiretaFonteBase` e as 5 filhas `*_direta`.

A revenda cobrava R$ 0,24 para protocolar e R$ 0,20 por conferência, em telas públicas que imprimem
*"Esta certidão é sem custas"*. **Não é produto novo:** as 5 chaves `*_direta` são CAMINHO de execução das
vendidas (`CaminhoDiretoResolver::CAMINHOS_DIRETOS`), com o mesmo preço, o mesmo nome e o mesmo card.

### O fluxo medido

| Etapa | Requisições | Captcha | O que se viu |
|---|---|---|---|
| Conferência | GET `abrirDownload.do` → POST `realizarDownload.do` (nº, data `d/m/Y`, `tpPessoa`, CPF/CNPJ formatado) | nenhum | `application/pdf`. Pedido protocolado pela REVENDA baixa igual, md5 idêntico. Data errada → *"Pedido não encontrado"* |
| Protocolo | GET `abrirCadastro.do` → POST `captchaControleAcesso.do` → POST `checarAvisosEnvio.do` → POST `salvarCadastro.do` → `302` para `abrirResultadoCadastro.do` | **reCAPTCHA v3**, ação `consulta` | o servidor confere o token ANTES dos campos. Chrome honesto passou 2/2, inclusive com o POST por HTTP puro; token falso recusado |

- 🔴 **`checarAvisosEnvio.do` é a trava contra ato duplicado, e é GRÁTIS.** Mesmo documento + modelo em
  24 h → `500` *"já existe outra solicitação com os mesmos dados. Aguarde 1 dia(s)"* — valeu também para o
  pedido que a revenda protocolou. O provider nunca envia sem passar por ela, e é isso que torna o
  `retry` da etapa 1 seguro.
- A tela de resultado imprime *"Prazo máximo para liberação da Certidão 05 dias"*. Na medição, a
  certidão saiu antes da primeira conferência (~12 min). A conferência direta é gratuita, então o ritmo
  (`advocacia.tjsp_distribuicao_direta`) é denso e cobre ~6,7 dias.
- Enquanto não libera, a conferência devolve o recado *"Certidão em processamento, tente novamente mais
  tarde."* (pedido 100280308); com número ou data errados, *"Pedido não encontrado…"*. Os dois viram nova
  conferência.
- 🟢 **O PDF diz a natureza** (*"pesquisando os registros de distribuições de PEDIDOS DE FALÊNCIA…"*), e a
  armadilha 4 do §2 deixa de existir neste caminho: a direta só dá veredito quando natureza E documento
  conferem. Divergência vira INDETERMINADO, com o PDF anexo e `Log::error`. Sem "NADA CONSTAR", também
  INDETERMINADO — nenhuma certidão positiva do SAJ foi vista.

### O que o tribunal declara, e a revenda escondia

`consultarCamposPorModeloSelecionado.do?cdModelo=N` devolve, sem captcha, a obrigatoriedade por modelo:

| Modelo no tribunal | Na revenda | Pessoa | PF exige, além de nome, CPF e RG | E-mail |
|---|---|---|---|---|
| `58` Falências | `1` | PF + PJ | — (gênero opcional) | obrigatório |
| `54` Inventários | `2` | só PF | — (gênero opcional) | obrigatório |
| `52` Cível | `4` | PF + PJ | — (gênero opcional) | obrigatório |
| `6` Criminal | `6` | PF + PJ | gênero, mãe, nascimento | opcional |
| `94` Execução criminal | `7` | PF + PJ | gênero, mãe, nascimento | opcional |
| `3` Fins eleitorais | — | só PF | gênero, mãe, nascimento | opcional |

⚠️ O `606` de "gênero em toda PF" (§2.1) é validação da REVENDA: o tribunal não o exige nos modelos
58/54/52. O `faltandoPf()` da vendida continua certo para ela. O modelo `3` não é vendido.

🔴 **Campo que o modelo não declara não é opcional: é PROIBIDO.** `validarDataNascimento.do` (grátis,
sem captcha, medido em 2026-09-11 — saída em `etapa1-validarDataNascimento-saida.txt`) devolve `500`
*"Nascidos antes de 01/01/1968 só poderão solicitar Certidão diretamente no Fórum."* quando
`dtNascimento` vai nos modelos **58, 54 e 52**, que não o declaram; os criminais **6 e 94**, que o
declaram, aceitam qualquer data. A tela nunca envia o campo nesses modelos porque ela o esconde — e a
revenda manda filiação e nascimento *"quando existem, em qualquer modelo"*. Copiar aquele hábito para
cá derrubaria a certidão cível de todo alvo nascido antes de 1968. Por isso o caminho direto envia
**só o que `camposPfDoModelo()` declara**.

🔴 **RG preenchido com o CPF não é processado**, diz a orientação da própria tela. Quem só tem CIN vai
com a expressão literal `DECLARA NÃO POSSUIR RG`. O cadastro guarda `rg` e `rg_digito` separados (é
como o atestado da SSP-SP os pede) e a tela do TJSP tem um campo só: os dois são recompostos como
`12345678-9`.

### TJMS — o mesmo SAJ, com três diferenças (2026-09-11)

`esaj.tjms.jus.br/sco` responde os MESMOS endpoints e nomes de campo do TJSP. Medido a R$ 0, sem ato;
evidência em `storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-09-11-tjms-sco-direto/`.

| | TJSP | TJMS |
|---|---|---|
| Chave do reCAPTCHA v3 | `6LcXJIAb…` | `6Ld7VI4a…` (ação `consulta` nos dois) |
| Modelos | 58 · 54 · 52 · 6 · 94 · 3 | 91 cível · 92 criminal · 93 falências · 94 crime militar · 95 inventários |
| Download pede | número, data, tipo de pessoa e documento | **só número e data** |
| Envio que não protocola | recado em `#mensagemRetorno` | **formulário de volta, sem recado** — o sinal é só o `302` |

- O provider passou a montar o corpo do download a partir dos campos que o **formulário declara**: vão os
  que sabemos preencher e os hidden/submit; campo de texto desconhecido fica de fora, como no `curl` medido.
  Provado nos dois tribunais contra a origem real.
- A revenda vende só o cível (`certidao_tjms`, MS-only e PJ-only), e a direta mantém esse recorte. O
  `comarca` que a revenda exigia é param DELA: o formulário do tribunal não o pede.
- ⚠️ `natureza()` fica `null` até o primeiro PDF do TJMS ser aberto — inventar a frase faria toda certidão
  de lá voltar INDETERMINADO.
- ⚠️ Não há medição de token do CapSolver sem ato no TJMS: como o envio recusado volta sem recado, só um
  protocolo real distingue captcha aceito de captcha recusado.
- ✅ **Protocolo real pelo motor (2026-09-11, autorizado):** pedido **10678723** de 11/09/2026 (modelo 91,
  CNPJ da casa, Dourados/MS), `CertidaoPedido #32`. O token do CapSolver passou (houve `302`) e o provider
  leu número e data da tela real do TJMS.
- A tela de resultado do TJMS imprime *"Prazo máximo para liberação da Certidão  dias."* com o número EM
  BRANCO: o tribunal não declara prazo. A mensagem do card era fixa (*"ao TJSP, que libera em até 5 dias"*)
  e passou a ser por tribunal (`prazoDeclaradoDias()`): o TJSP informa os 5 dias que imprime, o TJMS não
  promete prazo.
- 🔴 **O PDF do TJMS fala outra língua, e isso era BUG.** A certidão 596652 saiu com *"NADA CONSTAR"* e o
  leitor devolveu **INDETERMINADO**: o TJMS certifica em 1ª pessoa (*"verifiquei"*, radical `verifiqu`, não
  `verific`), escreve *"na base de dados… até a data de"* onde o TJSP escreve *"anteriores a"*, e a natureza
  dele é *"feitos cíveis"*. Conservadorismo funcionando — nenhum veredito inventado —, mas o cliente
  receberia "não deu para afirmar" sobre uma certidão limpa. Corrigido com o PDF real como fixture, e a
  reconferência em produção devolveu **Negativa**.
- ✅ **A validade sai do documento**, nunca de regra chutada: o TJMS imprime *"com validade de 30 dias"* e a
  certidão entrou em `certidoes` com `valida_ate` 11/10/2026 e origem `resposta`. O TJSP não declara
  validade, e ali o campo continua nulo.

### PF, provada em 2026-09-12 — e o que o próprio TJSP já tinha respondido de graça

> Evidência: `assets-privados/smokes/2026-09-12-tjsp-sco-pf/`. Custo R$ 0,02 (dois tokens do
> CapSolver), R$ 0 de provedor. Alvo: o CPF do dono — cada envio é ato em nome do consultado, mesmo
> critério do "CNPJ da casa" dos smokes de PJ.

🟢 **A certidão que já estava no acervo respondeu três perguntas antes de gastar um centavo.** A
4276315 (pedido 99947821, modelo 6, 30/08/2026, protocolada pela REVENDA) imprime *"FELIPE DEVECCHI
DAIGE, RG: 2410267, CPF: 084.036.521-78, nascido em 07/08/2002, filho de Samira Devecchi"* — ou seja,
qual das três grafias do nome é a boa, e que **o TJSP ACEITA RG de fora de São Paulo**. Esta última
importa: temos registrado que RG não-paulista é recusado, mas aquilo é do `antecedentes_sp`, onde a
SSP-SP valida contra o registro DELA. Aqui o campo é texto livre de 25 posições — tanto que a via de
quem não tem RG é escrever `DECLARA NÃO POSSUIR RG` dentro dele.

| Pedido | Modelo | O que provou | Eco da tela de resultado |
|---|---|---|---|
| **100309713** (#33) | 6 · criminal | conjunto **completo** de PF | nome · CPF · **2410267** · Masculino · Samira Devecchi · 07/08/2002 |
| **100309714** (#34) | 52 · cível | conjunto **mínimo** | nome · CPF · **2410267** · Masculino — **sem mãe e sem nascimento** |

✅ **Os dois entregaram na PRIMEIRA conferência**, ~30 min depois do protocolo: certidão **4624598**
(criminal) e **4624600** (cível), as duas **Negativas**, lidas pelo `CertidaoSajPdf` sem ajuste
nenhum — `registros` bateu com a `natureza()` de cada fonte, `documento` bateu com o consultado, e
`valida_ate` ficou nulo porque o TJSP não declara validade (o TJMS declara 30 dias). Entraram no
acervo como `certidoes` #204 e #205, com PDF arquivado.

🔎 **E o PDF mostrou a consequência de mandar só o que o modelo declara** — está na própria linha de
qualificação:

> **criminal:** *"verificou NADA CONSTAR **contra**: FELIPE DEVECCHI DAIGE, RG: 2410267, CPF:
> 084.036.521-78, **nascido em 07/08/2002, filho de Samira Devecchi**"*
>
> **cível:** *"verificou NADA CONSTAR **como réu/requerido/interessado em nome de**: FELIPE DEVECCHI
> DAIGE, RG: 2410267, CPF: 084.036.521-78"*

A cível sai **menos qualificada**, e o próprio TJSP avisa no rodapé que feitos de pessoa "NÃO
QUALIFICADA" podem se referir a HOMÔNIMOS. Não é defeito nosso nem coisa a corrigir: o modelo 52 não
declara `nmMae`, e `dtNascimento` ali é justamente o campo que derruba quem nasceu antes de 1968.
Quem qualifica é o tribunal, por modelo — vale saber ao ler o documento, não ao montar o pedido.

O segundo é o que fecha a regra do §5: o modelo 52 não declara `dtNascimento`, então ele **não foi
enviado**, e o tribunal aceitou. Fosse o hábito da revenda ("manda o que existe, em qualquer modelo"),
aquele pedido teria levado a data — e todo alvo nascido antes de 01/01/1968 voltaria `500`.

✅ **PF LIGADA nas 5, em 2026-09-12.** A lista validada passou a viver em CÓDIGO
(`$fontesPfValidadas`, unida à env em `fontes_pf_liberadas`) — é prova, não configuração de
ambiente, e quem lê a lista vê ao lado a certidão que a sustenta. Roteamento conferido em produção,
nos três eixos que importam:

| Vendida | PF com RG | PJ | PF **sem** RG |
|---|---|---|---|
| falências · cível · criminal · execução penal | → direta | → direta | **→ vendida** |
| inventários | → direta | **→ vendida** (modelo 54 é PF-only) | **→ vendida** |

A terceira coluna é a propriedade de segurança: o caminho direto **devolve** o alvo que não sabe
servir, em vez de engoli-lo. A vendida então aplica a regra dela e diz o que falta, sem cobrar.

⚠️ Só DUAS das cinco foram exercidas com pedido real (a forma completa pelo modelo 6, a mínima pelo
52). As outras três herdam a forma da irmã — é um código só, parametrizado por `camposPfDoModelo()`.
Se uma delas surpreender, o desfecho é `retry`/`fatal` sem veredito inventado, e a saída de
emergência é tirar a chave de `$fontesPfValidadas`.

### Gates — dois, porque as etapas não estão igualmente provadas

| Gate | Liga | Estado |
|---|---|---|
| chave `*_direta` em `advocacia.fontes_publicas_liberadas` (default do config) | **conferência** — `CertidaoPedidoService::verificar()` troca o conferente por `CaminhoDiretoResolver::conferenteDaEtapa2()` | ✅ no ar desde 2026-09-11, as 5 |
| `consultas.providers.saj_certidoes.protocolo_direto` (`SAJ_CERTIDOES_PROTOCOLO_DIRETO`) | **protocolo** PJ — `CaminhoDiretoResolver::efetiva()` troca a instância no job | ⛔ desligado |
| chave `*_direta` em `advocacia.fontes_pf_liberadas` (`$fontesPfValidadas` + `ADVOCACIA_FONTES_PF_LIBERADAS`) | **protocolo de PF** — `aceitaPessoa()` passa a devolver `PF` | ✅ ligado nas 5 (2026-09-12) |

Saída de emergência da conferência: tirar as 5 `*_direta` do default e rodar `config:cache` em app, nos 3
workers e no scheduler. Não há fallback pago por baixo (decisão de 2026-09-04).

## 7. Handoff — estado em 2026-09-11 e o que falta

> Escrito para quem retomar em sessão nova. O que está **no ar** já foi verificado em produção; o que
> está **pendente** está aqui porque exige decisão, medição ou trabalho ainda não feito.

### No ar (produção, verificado)

| Peça | Estado |
|---|---|
| Conferência das 5 do TJSP + TJMS pelo SAJ nosso | ✅ liberada (`advocacia.fontes_publicas_liberadas`, default do config) |
| Protocolo direto, PJ **e PF** | ✅ `protocolo_direto` = `true`; PF liberada nas 5 por `$fontesPfValidadas` (2026-09-12) |
| TJMS à venda | ✅ `certidao_tjms` + `certidao_tjms_direta` liberadas — antes disso o TJMS nunca vendeu |
| Linhas de saúde (breaker) | ✅ `IntegracaoStatusSeeder` rodado: as 6 chaves `*_direta` existem em `integracao_statuses` |

⚠️ **O `.env` NÃO tem as chaves `SAJ_CERTIDOES_*` nem as diretas em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`**:
tudo vive no DEFAULT do config, porque o `.env` é `root:www-data 640` e o usuário `claude` não escreve nele.
Se alguém acrescentar essas chaves ao `.env`, o `.env` VENCE o default — é o furo de
[[project-fonte-nasce-em-janela-de-admin]].
⚠️ Toda mudança em `config/` exige `config:cache` em **app + 3 workers + scheduler**, e mudança em `app/`
exige `queue:restart` (os workers carregam as classes na memória ao subir).

### Provas que sustentam o que está ligado

| O quê | Evidência |
|---|---|
| Conferência TJSP | pedido #30 (revenda) conferido pelo SAJ: certidão 4593223, md5 idêntico ao `curl` |
| Protocolo TJSP | pedido 100280308 (modelo 52), `CertidaoPedido #31` — **o PDF dele ainda não saiu** |
| TJMS ponta a ponta | pedido 10678723 → certidão **596652**, NEGATIVA, validade 11/10/2026, `certidoes` gravada |
| Token do CapSolver | aceito nos dois tribunais |

`assets-privados/smokes/2026-09-11-tjsp-sco-direto/` e `…-tjms-sco-direto/` guardam páginas, PDFs, sondas
e a saída de cada protocolo.

### Pendente

1. **PF no protocolo direto — CONSTRUÍDA em 2026-09-11, falta o 1º protocolo real.** O código está
   pronto e testado (24 testes na fonte, 14 no provider, 9 no caminho direto): `camposPfDoModelo()`
   traz, por modelo, o que o tribunal declara em `consultarCamposPorModeloSelecionado.do`; o RG sai
   de `rg`+`rg_digito` recompostos; quem só tem CIN vai com `DECLARA NÃO POSSUIR RG`; e nada que o
   modelo não declare é enviado. **Fica atrás de `advocacia.fontes_pf_liberadas`** (o gate do
   `pge_sp_divida_ativa`), então hoje o CPF continua saindo pela revenda, exatamente como antes.
   Para ligar: um CPF autorizado com RG (nos modelos 6 e 94, também mãe e nascimento), 1 protocolo,
   o PDF aberto, e a chave na lista.
   ⚠️ Ao ligar, olhar `advocacia.requisitos_pf`: ela é indexada pela chave VENDIDA e pede `genero`
   nas 5. Enquanto a revenda for o fallback isso está certo (ela exige mesmo), mas na cível pelo
   caminho direto passa a ser **pedido a mais** — o tribunal declara o gênero opcional nos modelos
   58/54/52.
2. **`certidao_tjsp_inventarios`** — o modelo 54 é PF-only no tribunal, e a direta dele já declara
   isso (`modeloAceitaPj() = false`). Com o gate de PF desligado, `aceitaPessoa()` fica VAZIA e a
   vendida segue protocolando. Fecha junto com o item 1.
3. **TJSC** (`certidao_tjsc`, R$ 0,66 — a mais cara) — ➡️ migrou para
   [`certidoes-govbr-eproc.md`](certidoes-govbr-eproc.md). ❌ **não é caminho SAJ, e a medição de
   2026-09-11 fecha a dúvida.** `esaj.tjsc.jus.br` é **NXDOMAIN**: não é bloqueio do nosso egresso,
   o host não existe — o TJSC saiu do e-SAJ para o **eproc** (`eproc1g.tjsc.jus.br`, atrás de SSO
   Keycloak). As certidões dele vivem em `certidoes.tjsc.jus.br` (responde `200` do nosso IP), e a
   própria tela diz: *"Para registrar um pedido de certidão é necessário entrar com suas credenciais
   no gov.br. IMPORTANTE: Seu nível no gov.br deve ser ouro ou prata."* Ou seja, **o TJSC pertence ao
   item 5**, não a esta família: nenhuma linha do `SajCertidoesProvider` serve ali. Enquanto o GOV.BR
   não for resolvido, o TJSC só sai pela revenda.
4. **TJRJ** (`certidao_tjrj`) — PAUSADA até na revenda: a origem não aceita pedido.
5. **A frente GOV.BR** — ➡️ **handoff próprio em
   [`certidoes-govbr-eproc.md`](certidoes-govbr-eproc.md)** (2026-09-12). As 3 do eproc do TJSP mais o
   TJSC do item 3. Medido: os dois portais são **o mesmo sistema**, com a mesma rota
   `/identificarSolicitante` — resolver o GOV.BR uma vez abre as 4. O TJSP fala OIDC direto com o
   `sso.acesso.gov.br` (scope `govbr_confiabilidades`, que é onde mora o "prata ou ouro"); o TJSC tem
   um Keycloak a mais. A primeira tarefa lá **não é código**: é decidir de quem é a conta.
6. **Commit** — nada desta frente foi commitado, por decisão do dono do repo: o código depende de
   arquivos de OUTRA sessão que ainda não estão no git (`Inbox/CertidaoPdf.php` e a família JUCESP
   direta). A base para separar só este trabalho está em
   `assets-privados/smokes/2026-09-11-tjsp-sco-direto/base-para-commit-cirurgico/`.

### Armadilhas medidas (não redescobrir)

- 🔴 **Cada tribunal escreve a MESMA certidão com outras palavras.** O TJMS certifica em 1ª pessoa
  (*"verifiquei"*, radical `verifiqu`) e data com *"até a data de"*; o TJSP usa *"verificou"* e
  *"anteriores a"*. Com o leitor do TJSP, um NADA CONSTAR do TJMS virou INDETERMINADO. **Tribunal novo:
  abrir o PDF real e virar fixture ANTES de liberar.**
- 🔴 **Mandar um campo a mais é tão grave quanto faltar um.** `dtNascimento` enviado nos modelos 58,
  54 e 52 faz o TJSP recusar todo alvo nascido antes de 01/01/1968 — e esses modelos sequer declaram
  o campo. O hábito da revenda ("manda o que existe, em qualquer modelo") não se copia para cá.
- Validade sai do que o documento ESCREVE (`validadeDias()`): TJMS 30 dias, TJSP nada.
- O TJMS devolve o formulário SEM recado quando não protocola — lá o sinal é só o `302`.
- `checarAvisosEnvio.do` é a trava grátis contra ato duplicado; nunca enviar sem ela.
- Vermelhos que NÃO são desta frente — `tests/Unit/Advocacia` + `tests/Feature/Advocacia` +
  `tests/Feature/Consultas`, medidos em 2026-09-11 e de novo em 2026-09-12: **10 falhas contra ~2.570
  verdes**, e nenhuma toca uma chave `*_direta` do SAJ. Dois grupos, e a diferença importa:
    - **Fixtures que envelheceram** (8, estáveis nas três corridas): `FontesSpPublicacaoTest`, os dois
      de `BuscaCatalogoTest`, `CertidaoPedido2EtapasTest > CertidaoTrf3Fonte`, `EsferaFonteTest`, os
      dois de `ExportacaoFontesAvulsasTest`, `GruposImoveisTest` e `ParametrosNoResultadoTest` — listas
      à mão que não acompanharam fontes de OUTRAS sessões (`sigef_detalhes_parcela`, `geosampa_*`, os
      PJe de TRT, `jucesp_nire_socio_direta`).
    - **Flakes de RELÓGIO** (trocam entre si de uma corrida para outra): `CertidaoInteiroTeorMotorTest`
      e `AtendimentoAssistidoFluxoTest`. O segundo falhou por UM dia (`05/10` × `06/10`) às 01:40 UTC —
      que são 22:40 em São Paulo: a fixture nasceu no dia 11 e o `now()` do teste já era 12. É a
      convenção da casa mordendo o teste (Laravel em UTC, operação em `America/Sao_Paulo`), não
      regressão. Passa de novo no horário comercial.
  ⚠️ A árvore de trabalho é COMPARTILHADA com outras sessões: a contagem total oscila entre corridas
  porque testes aparecem e somem sem que esta frente encoste neles.

## 6. Log

| Data | O que aconteceu |
|---|---|
| 2026-09-23 | **Todo card do TJSP diz o SISTEMA no nome** (pedido do dono, para vender à UTAM sem ambiguidade). As cinco do SAJ viraram `… — SAJ (TJSP)`, as duas do eproc `Certidão de Distribuição Cível/Criminal — eproc (TJSP)`, e os processos `TJSP/SAJ — Processos do 1º/2º grau`. Único tribunal com os dois sistemas lado a lado na vitrine; os demais saem por um sistema só. Efeito colateral corrigido: o inverso rótulo→chave do CSV (`ConsultaReportService::chaveDoRotuloFonte`) era `array_flip` e perdia a coluna quando caminho direto e pago dividem o rótulo |
| 2026-08-29 | Família `pedido-certidao` → `obter-certidao` descoberta no painel e contratos colados (R$ 0,00). 5 modelos, sem GOV.BR, etapa 2 saudável. Catch-all do domínio ligado e **testado** (6/6 endereços entregues); `+` provado inviável. Nenhuma linha de código escrita |
| 2026-08-30 | **Certidão negativa era anunciada como "nada encontrado" — bug de PRODUTO, achado ao pôr os 5 no histórico.** `ConsultaResultado::temRespostaSemResultado()` lia `nada_consta = true` como "a fonte não localizou correspondências", mas em CERTIDÃO esse `true` é **Negativa**: o documento limpo que o cliente comprou. E bastava UMA fonte vazia para o alvo inteiro ser carimbado assim — o lote **#432** (TJMG cível e criminal, pagas e entregues) exibia *"a fonte não localizou correspondências"* porque o CADIN da SEFAZ-MG, corretamente, não tinha o CNPJ. Agora o desfecho sai do DADO (`certidao_codigo` = documento emitido) e exige que TODAS as fontes avaliáveis estejam vazias. Novo comando `certidoes:vincular-orfaos` dá lote (sem cobrança) a pedido concluído que ficou sem nenhum — é o caso de todo smoke de 2 etapas |
| 2026-08-30 | **Terceiro vazamento do mesmo padrão: o BADGE de progresso.** O SSE exibia `certidao_tjsp_criminal` durante a consulta — `ProcessarConsultaJob::etapaParaFonte()` passava a CHAVE como fallback do `etapa_label` quando o grupo da fonte não estava nas etapas do lote. Agora o fallback é `NomeFonte::de()`, com teste-guarda. Aposentar a `certidao_tjsp` também exigiu trocar o exemplo de dois testes que a usavam como cobaia (`StatusPaginaTest`, `CanvasInvestigacaoTest`) |
| 2026-08-30 | **Dois defeitos de EXIBIÇÃO achados ao conferir o resultado na conta do dono.** (1) A aba de certidões do alvo lia só o LOTE: certidão emitida sem lote sumia, e com lote de outra data era carimbada **"Não consultada"** por cima de documento pago e vigente — `ResultadoDetalhePresenter::detalheDoRegistro()`/`complementarComRegistro()` passam a preencher pelo registro canônico o que o lote não tem. (2) O e-mail "Certidão emitida" imprimiu `certidao_tjsp_falencias` no campo Certidão: 36 pontos do código faziam `config('consultas.fonte_nome.X', $chave)` — com a CHAVE CRUA como fallback. Fonte única nova `App\Support\NomeFonte`, que humaniza em vez de vazar identificador |
| 2026-08-30 | **CONCLUÍDO — F3 e F4.** Os 5 pedidos protocolados e baixados na 1ª conferência, PDFs conferidos um a um, as 5 liberadas e a `certidao_tjsp` velha fora da vitrine. ~R$ 2,92. O smoke desmentiu 3 declarações do painel (`rg`/`cin`, `genero` e `nome_mae` são exigidos muito além do que ele diz) e expôs 2 defeitos NOSSOS: o alvo da etapa 2 era `['cnpj' => …]` cravado (todo pedido PF falhava depois de pago) e o worker de fila precisa de `queue:restart` a cada fonte nova |
| 2026-08-30 | **F1 e F2 entregues.** `EmailPedidoCertidao` (endereço único por pedido, gravado na correlação e nunca recalculado), filtro do catch-all no ingestor de e-mail, `TjspDistribuicaoFonteBase` + as 5 fontes registradas e gated, preço/rótulo/esfera/marca/presenter/vitrine, bloco `advocacia.tjsp_distribuicao`. 22 testes novos. R$ 0,00 gastos — nenhuma chamada à origem |
| 2026-09-11 | **A conferência saiu da revenda — pendência #21, fase SAJ.** Medido: a etapa 2 é HTTP puro, sem captcha; a etapa 1 tem reCAPTCHA v3, que o Chrome honesto passa. 1 protocolo real (100278979), baixado por `curl` em 12 min. Construídos `SajCertidoesProvider`, `CertidaoSajPdf` e as 5 `*_direta` (35 testes); o motor passou a arquivar PDF por bytes e a trocar o conferente pelo resolver. E2E em produção no pedido #30 (certidão 4593223) e conferência liberada para as 5. Protocolo direto construído e DESLIGADO até medir o token do CapSolver. R$ 0,00 |
| 2026-09-11 | **TJMS pelo mesmo SAJ.** Medido sem ato: mesmos endpoints, chave de captcha própria, download só com número e data, e envio recusado devolvido SEM recado. Base extraída para `SajDistribuicaoDiretaFonteBase`, `certidao_tjms_direta` criada e o provider passou a montar o download a partir do formulário — rebaixou a certidão 4593223 do TJSP e leu o "Pedido não encontrado" do TJMS. 7 testes novos. Nada liberado: falta o 1º protocolo real e decidir a venda. R$ 0,00 |
| 2026-09-11 | **Protocolos reais pelo motor, com o token do CapSolver.** TJSP: token aceito sem ato (US$ 0) e pedido 100280308 (cível, #31), que o tribunal segue respondendo "Certidão em processamento". TJMS: pedido 10678723 (cível, #32), número lido da tela real, que declara prazo EM BRANCO — a mensagem do card era fixa "ao TJSP… 5 dias" e passou a ser por tribunal, com teste. Protocolo direto segue DESLIGADO até os PDFs. |
| 2026-09-11 | **TJMS entregue ponta a ponta, e o PDF dele expôs um bug de leitura.** Certidão **596652** (pedido 10678723) emitida ~30 min após o protocolo, com NADA CONSTAR — mas o leitor devolveu INDETERMINADO, porque o TJMS certifica em 1ª pessoa e datou a pesquisa com outra preposição. Leitor corrigido com o PDF real como fixture, natureza do TJMS declarada, e a validade passou a sair do que o documento escreve (30 dias). A reconferência pelo sweep de produção fechou Negativa e gravou a certidão. R$ 0,00 |
| 2026-09-12 | **TJSP fechado no que é nosso; o resto virou handoff.** 7 das 10 fontes do TJSP saem por caminho próprio (5 certidões de distribuição pelo SAJ + os 2 graus do processual pelo e-SAJ), com ~R$ 0,01 de captcha no protocolo e R$ 0 na conferência, contra R$ 0,24 + R$ 0,20 da revenda. As 3 que sobram são de OUTRO portal (eproc, GOV.BR prata/ouro) e ganharam doc próprio — medido no mesmo dia que `certidoes.tjsp.jus.br` e `certidoes.tjsc.jus.br` são o MESMO sistema, então são 4 fontes atrás de uma porta só. ⚠️ Fica um fio solto: as 5 vendidas ainda dependem do token da InfoSimples para o CARD aparecer (o motor não), então cancelar o contrato hoje as tiraria do ar com a máquina funcionando atrás |
| 2026-09-12 | **PF LIGADA nas 5 do TJSP**, por decisão do dono. A lista de fontes com PF validada saiu de "só env" e passou a ter uma metade em CÓDIGO (`$fontesPfValidadas`), unida à env do jeito que `fontes_publicas_liberadas` já fazia: é prova, e prova se lê junto com a certidão que a sustenta. Roteamento conferido em produção — PF com RG vai pela direta nas 5, PJ vai em 4 (inventários é PF-only) e **PF sem RG volta para a vendida**, que é o que impede o caminho direto de engolir alvo que não sabe servir. `config:cache` nos 5 contêineres + `queue:restart`. Quatro testes caíram ao ligar, e estavam certos: codificavam "PF nasce desligada" — agora cada um declara o gate que quer, e um novo pina as 5 chaves na config versionada |
| 2026-09-12 | **PF entregue ponta a ponta.** As duas certidões saíram na 1ª conferência, ~30 min depois do protocolo: **4624598** (criminal) e **4624600** (cível), Negativas, lidas pelo `CertidaoSajPdf` sem nenhum ajuste — ao contrário do TJMS, o TJSP de PF fala a MESMA língua do TJSP de PJ. Acervo gravado (`certidoes` #204/#205). O PDF ainda mostrou o efeito de mandar só o que o modelo declara: a criminal qualifica o alvo com nascimento e filiação, a cível qualifica só com RG e CPF — e é o tribunal que decide isso, por modelo. Falta só a decisão de ligar |
| 2026-09-12 | **PF protocolada de verdade, nos dois extremos do contrato.** Antes de gastar, a certidão 4276315 que já estava no acervo (emitida pelo TJSP em 30/08) deu o nome canônico, o nascimento, a filiação — e provou que o tribunal aceita RG de MS, derrubando o medo herdado do `antecedentes_sp`. Então dois pedidos pelo motor, com o CPF do dono: **100309713** (modelo 6) levou o conjunto completo e **100309714** (modelo 52) levou o mínimo, sem mãe nem nascimento, porque o modelo não os declara — e o tribunal ecoou exatamente isso nas duas telas de resultado. R$ 0,02 de captcha, R$ 0 de provedor. PF segue DESLIGADA em produção até os PDFs |
| 2026-09-11 | **TJSC medido e reclassificado, de graça.** O doc mandava "medir de novo antes de desenhar" o `esaj.tjsc.jus.br`; ele é **NXDOMAIN** — não era egresso bloqueado, o host não existe. O TJSC trocou o e-SAJ pelo eproc, e as certidões dele estão em `certidoes.tjsc.jus.br`, que responde `200` do nosso IP e exige GOV.BR **ouro ou prata**. O TJSC saiu da fila do SAJ e entrou na frente GOV.BR, junto do eproc do TJSP |
| 2026-09-11 | **Ramo PF do protocolo direto construído, e o tribunal ensinou uma regra nova de graça.** `consultarCamposPorModeloSelecionado.do` já dizia o que cada modelo exige; `validarDataNascimento.do` mostrou o outro lado — mandar `dtNascimento` nos modelos 58/54/52, que não o declaram, faz o TJSP recusar `500` todo alvo nascido antes de 01/01/1968, enquanto os criminais 6 e 94 aceitam qualquer data. A direta passou a enviar **só o que o modelo declara** (`camposPfDoModelo()`), a exigir só o que ele obriga (a cível protocola PF sem gênero, que é exigência da REVENDA), a recompor o RG de `rg`+`rg_digito` e a usar `DECLARA NÃO POSSUIR RG` para quem só tem CIN — nunca o CPF, que o tribunal descarta. `motivoIndisponivel()` deixou de dizer "TJSP" no TJMS. PF nasce atrás de `advocacia.fontes_pf_liberadas`: nada mudou em produção. 13 testes novos, R$ 0,00 |
| 2026-09-11 | **Protocolo direto LIGADO e TJMS liberado**, por decisão do dono do repo. PJ passa a protocolar pelo portal em 4 das 5 famílias do TJSP (inventários é modelo só de PF) e no TJMS; PF segue na revenda. `IntegracaoStatusSeeder` rodado para as 6 chaves novas. Os testes do motor pela revenda foram fixados fora das diretas, que é a saída de emergência. Handoff em §7 |
