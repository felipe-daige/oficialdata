---
status: concluido
atualizado: 2026-08-30
owner: OficialData
tags: [advocacia, certidoes, tjsp, infosimples, duas-etapas, sp]
---

# Certidões de distribuição do TJSP — 5 documentos por uma família de endpoints

> ✅ **CONCLUÍDO em 2026-08-30: as 5 certidões estão NO AR e vendendo.** Os 5 pedidos foram
> protocolados e BAIXADOS na primeira conferência (certidões 4276280/4276284/4276313/4276314/
> 4276315), com o PDF de cada um conferido contra o `modelo` pedido. A `certidao_tjsp` velha saiu
> da vitrine (F4). Custo total do smoke: **~R$ 2,92**, e ele derrubou 3 declarações do painel — o
> ledger está em [`../../provedores/infosimples/smokes.md`](../../provedores/infosimples/smokes.md).
> Este doc é o plano; o contrato canônico dos endpoints mora em
> [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) §4.6 — **ler de
> lá antes de codar**, não daqui.
>
> Consome: [`certidoes.md`](certidoes.md) fase 4 (máquina de 2 etapas, `certidao_pedidos`,
> `CertidaoPedidoService`) · [`README.md`](README.md) (rito de plugar fonte) ·
> [`fontes.md`](fontes.md).

## 0. Por que isto existe

`certidao_tjsp` está **desligado desde 2026-07-31** e aparece na vitrine "em manutenção". O motivo é
real e caro: a etapa 2 que ele usa, `tribunal/tjsp/obter-cert-1grau`, está **INDISPONÍVEL na
origem** — o TJSP aceita e cobra o pedido, e o download nunca entrega. Foi o que matou o pedido 2 do
lote 267.

🟢 **Existe uma segunda família, inteira, saudável, e nós não a usamos.** Medida no painel em
2026-08-29:

```
pedido-certidao  ──▶ obter-certidao     🟢 100% / 19,5s e 1,0s   ← a que vamos usar
pedido-civel     ──▶ obter-cert-1grau   🔴 download INDISPONÍVEL ← a que usamos hoje
pedido-criminal  ──▶ obter-cert-1grau   🔴 idem
```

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
| `6` | CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS | `certidao_tjsp_criminal` | PF | 🔴 `rg`/`cin` + `genero` + `nome_mae` + `birthdate` |
| `7` | CERTIDÃO DE EXECUÇÃO CRIMINAL | `certidao_tjsp_execucao_penal` | PF | 🔴 `rg`/`cin` + `genero` + `nome_mae` |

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
R$ 0,20. **Sem credencial.**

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
   abrir o PDF e conferir**, nunca confiar no payload.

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
      `assets-privados/smokes/2026-08-30-tjsp-distribuicao/`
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

## 5. Log

| Data | O que aconteceu |
|---|---|
| 2026-08-29 | Família `pedido-certidao` → `obter-certidao` descoberta no painel e contratos colados (R$ 0,00). 5 modelos, sem GOV.BR, etapa 2 saudável. Catch-all do domínio ligado e **testado** (6/6 endereços entregues); `+` provado inviável. Nenhuma linha de código escrita |
| 2026-08-30 | **Certidão negativa era anunciada como "nada encontrado" — bug de PRODUTO, achado ao pôr os 5 no histórico.** `ConsultaResultado::temRespostaSemResultado()` lia `nada_consta = true` como "a fonte não localizou correspondências", mas em CERTIDÃO esse `true` é **Negativa**: o documento limpo que o cliente comprou. E bastava UMA fonte vazia para o alvo inteiro ser carimbado assim — o lote **#432** (TJMG cível e criminal, pagas e entregues) exibia *"a fonte não localizou correspondências"* porque o CADIN da SEFAZ-MG, corretamente, não tinha o CNPJ. Agora o desfecho sai do DADO (`certidao_codigo` = documento emitido) e exige que TODAS as fontes avaliáveis estejam vazias. Novo comando `certidoes:vincular-orfaos` dá lote (sem cobrança) a pedido concluído que ficou sem nenhum — é o caso de todo smoke de 2 etapas |
| 2026-08-30 | **Terceiro vazamento do mesmo padrão: o BADGE de progresso.** O SSE exibia `certidao_tjsp_criminal` durante a consulta — `ProcessarConsultaJob::etapaParaFonte()` passava a CHAVE como fallback do `etapa_label` quando o grupo da fonte não estava nas etapas do lote. Agora o fallback é `NomeFonte::de()`, com teste-guarda. Aposentar a `certidao_tjsp` também exigiu trocar o exemplo de dois testes que a usavam como cobaia (`StatusPaginaTest`, `CanvasInvestigacaoTest`) |
| 2026-08-30 | **Dois defeitos de EXIBIÇÃO achados ao conferir o resultado na conta do dono.** (1) A aba de certidões do alvo lia só o LOTE: certidão emitida sem lote sumia, e com lote de outra data era carimbada **"Não consultada"** por cima de documento pago e vigente — `ResultadoDetalhePresenter::detalheDoRegistro()`/`complementarComRegistro()` passam a preencher pelo registro canônico o que o lote não tem. (2) O e-mail "Certidão emitida" imprimiu `certidao_tjsp_falencias` no campo Certidão: 36 pontos do código faziam `config('consultas.fonte_nome.X', $chave)` — com a CHAVE CRUA como fallback. Fonte única nova `App\Support\NomeFonte`, que humaniza em vez de vazar identificador |
| 2026-08-30 | **CONCLUÍDO — F3 e F4.** Os 5 pedidos protocolados e baixados na 1ª conferência, PDFs conferidos um a um, as 5 liberadas e a `certidao_tjsp` velha fora da vitrine. ~R$ 2,92. O smoke desmentiu 3 declarações do painel (`rg`/`cin`, `genero` e `nome_mae` são exigidos muito além do que ele diz) e expôs 2 defeitos NOSSOS: o alvo da etapa 2 era `['cnpj' => …]` cravado (todo pedido PF falhava depois de pago) e o worker de fila precisa de `queue:restart` a cada fonte nova |
| 2026-08-30 | **F1 e F2 entregues.** `EmailPedidoCertidao` (endereço único por pedido, gravado na correlação e nunca recalculado), filtro do catch-all no ingestor de e-mail, `TjspDistribuicaoFonteBase` + as 5 fontes registradas e gated, preço/rótulo/esfera/marca/presenter/vitrine, bloco `advocacia.tjsp_distribuicao`. 22 testes novos. R$ 0,00 gastos — nenhuma chamada à origem |
