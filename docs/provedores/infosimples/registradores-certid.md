---
status: em-andamento
atualizado: 2026-10-13
owner: Claude
tags: [provedor, infosimples, registradores, certidao, contrato]
---

# Contrato — `registradores/certid/*` (Certidão Digital, RI Digital do ONR)

> 🔴 **Em substituição por robô próprio** (sem fallback para cá): spec em
> [`onr/robos-matricula-certidao.md`](../onr/robos-matricula-certidao.md). Este contrato segue valendo
> até a F5 de lá.
>
> **Conferência já substituída (desde 10/10/2026):** com `registradores_certidao_direta` liberada, a
> conferência e o download do inteiro teor saem pelo robô próprio (`rpa_ridigital_certidao`, nó
> `rpa-onr`), que lê todos os anexos do pedido e escolhe a certidão pela prova; o `certid/download`
> sai do fluxo. O **pedido** continua aqui (`certid/pedido`) até a F4.

> **Origem:** páginas do painel autenticado da InfoSimples, coladas pelo Felipe em **2026-08-12**.
> Autoridade sobre parâmetro — o catálogo bruto ([`catalogo.md`](catalogo.md):749-751)
> serve só para localizar slug.
> **Estado:** contrato de REQUISIÇÃO colado + **domínio de `tipo_certidao` medido no portal em
> 2026-08-12** (navegação logada, zero emolumento). **Shape de resposta ainda não documentado** — o
> painel não trouxe exemplo de `data[0]` para nenhum dos três slugs. Nenhum smoke pago rodado.
> **Irmão mais velho:** [`registradores-matric.md`](registradores-matric.md) — a visualização, em
> produção. Muito do encanamento se herda de lá, mas **os params divergem** (ver §Divergências).
> **Produto:** [`../../verticais/advocacia/certidoes.md`](../../verticais/advocacia/certidoes.md).

Origem no portal, por slug — **são módulos diferentes do RI Digital**:

| Slug | Página do portal |
|---|---|
| `certid/pedido` | `ridigital.org.br/CertidaoDigital/Default.aspx` |
| `certid/download` | `ridigital.org.br/CertidaoDigital/lstPedidos.aspx` |
| `certid/recibo` | `ridigital.org.br/CertidaoDigital/lstPedidos.aspx` |
| (irmão) `matric/pedido` | `ridigital.org.br/VisualizarMatricula/MapaMatriculaOnline.aspx` |

Notação do painel: `*` = obrigatório · `**` = condicional (credencial alternativa, ou default).

## `registradores/certid/pedido`

`POST https://api.infosimples.com/api/v2/consultas/registradores/certid/pedido`,
corpo `application/x-www-form-urlencoded`.

| Parâmetro | Obrigatório | Valor |
|---|---|---|
| `token` | sim | chave da API |
| `email` | credencial | login do portal |
| `senha` | credencial | senha do portal |
| `pkcs12_cert` / `pkcs12_pass` | credencial | só no login por certificado A1 |
| `tipo_login` | não | **`saec`** (conta padrão, default) ou **`corporativo`** (área restrita) |
| `uf` | sim | UF do cartório da matrícula |
| `municipio` | sim | nome do município **do cartório** |
| `cartorio` | sim | **número inteiro** do cartório (1 = 1º RI) |
| `tipo_certidao` | sim | **rótulo em texto, SEM ACENTO** — ex. `Matricula - Inteiro Teor`. Ver abaixo |
| `matricula` | sim | número da matrícula **ou CNM** |

### ✅ `tipo_certidao` — é TEXTO SEM ACENTO, não o inteiro do portal

🔴 **A grafia foi medida na própria API em 2026-08-12, e desmente a leitura óbvia do portal.** O
`<option value>` do wizard é um inteiro (1-22), mas **não é isso que o param aceita**:

```
607  "O parâmetro 'tipo_certidao' deve ter uma palavra completa."      ← enviado 99
608  "O tipo de certidão 'zzprobezz' não está disponível no site do Registradores.
      Apenas os tipos de certidão Matricula - Inteiro Teor, Transcricao, Vintenaria,
      Cadeia Dominial (Filiacao ate origem), Positiva/Negativa de Propriedade,
      Documento Arquivado, Pacto Antenupcial, Convencao de Condominio,
      Livro 3 - Garantias, Outros Registros Livro 3 - Auxiliar,
      Certidao Agronegocio estão disponíveis."
```

**Valor a enviar = o rótulo, sem acento nenhum.** Inteiro teor é literalmente
**`Matricula - Inteiro Teor`** — sem acento em "Matricula", hífen cercado de espaço. Idem
`Transcricao`, `Vintenaria`, `Convencao de Condominio`, `Certidao Agronegocio`,
`Cadeia Dominial (Filiacao ate origem)`. `Positiva/Negativa de Propriedade` leva a barra.

⚠️ Mandar a grafia acentuada do portal ("Matrícula - Inteiro Teor") é `608` faturado. Normalizar
para ASCII antes de enviar, e **nunca** montar o valor a partir do texto que a tela do portal
mostra.

### 💡 O `608` é o oráculo de disponibilidade por cartório — R$ 0,28, zero emolumento

A lista que o erro devolve **não é o catálogo global**: são exatamente os 11 tipos ativos em
Taquaritinga 1º RI, ou seja a API resolveu `uf`/`municipio`/`cartorio` antes de validar o tipo.
Mandar um tipo-lixo é, portanto, a forma barata de descobrir **o que aquele cartório atende**, sem
login e sem emolumento. Vale como plano B da `ConsultaTaxas` (que é de graça e ainda dá preço e
prazo).

O `608` também traz *"Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR
nesta operação."* — a mesma frase que dispara `FonteBloqueioReembolsavel`. Como `608` classifica
como `erro_participante`, o estorno automático já construído na matrícula **cobre este caso de
graça**. Nada a fazer, mas confirmar quando a fonte existir.

**Domínio do portal (união de 25 estados varridos) — os inteiros servem só para ler a tela, NÃO
para a API:**

| value | rótulo literal |
|---|---|
| 1 | Positiva/Negativa de Propriedade |
| 2 | Vintenária |
| **3** | **Matrícula - Inteiro Teor** ← o produto |
| 4 | Transcrição |
| 5 | Pacto Antenupcial |
| 6 | Ônus e Alienações |
| 7 | Documento Arquivado |
| 8 | Convenção de Condomínio |
| 9 | Livro 3 - Garantias |
| 10 | Outros Registros Livro 3 - Auxiliar |
| 12 | Inteiro Teor, Ônus e Ações |
| 13 | Por Quesitos |
| 14 | Negativa de Penhor |
| 15 | Ônus Reais e Ações Reipersecutórias |
| 16 | Usucapião |
| 17 | Propriedade, Ônus e Alienações |
| 18 | Cadeia Dominial (Filiação até origem) |
| 19 | Ações Reipersecutórias |
| 20 | Ônus Reais |
| 21 | Certidão da Situação Jurídica Atualizada do Imóvel |
| 22 | Certidão Agronegócio |

**Os 11 valores confirmados pela própria API** (Taquaritinga 1º RI) — copiar destes, não da tabela
acima, que está com a acentuação da tela:

```
Matricula - Inteiro Teor
Transcricao
Vintenaria
Cadeia Dominial (Filiacao ate origem)
Positiva/Negativa de Propriedade
Documento Arquivado
Pacto Antenupcial
Convencao de Condominio
Livro 3 - Garantias
Outros Registros Livro 3 - Auxiliar
Certidao Agronegocio
```

`11` não aparece em nenhum dos 25 estados — código aposentado, não usar.

🔴 **O domínio é POR CARTÓRIO, não global.** Nenhum cartório expõe os 21. Taquaritinga/SP 1º RI
expõe 11; Bahia chega a 17; Pernambuco só 5. Um `tipo_certidao` válido no catálogo pode ser
inexistente no cartório escolhido. **A vitrine não pode oferecer lista fixa** — ou se descobre o
que aquele cartório aceita antes de vender, ou a venda vira recusa faturada.

Lista confirmada em **Taquaritinga/SP, 1º RI** (a do smoke da visualização): 1, 2, 3, 4, 5, 7, 8, 9,
10, 18, 22.

### 🔴 `Pedido Por` — campo obrigatório da tela SEM param na API

Ao lado do tipo existe um segundo `<select>`, `TipoCertidao_ddlPedidoPor`, **obrigatório**, que só
popula depois do tipo escolhido e cujo domínio **muda a cada tipo**. É a chave de busca do
documento. Códigos observados:

`4` Nº de Matrícula/CNM · `5` Nº de Transcrição · `6` Nome da Pessoa Física ou Jurídica ·
`7` Nº de Registro · `8` Nome dos Pactuantes · `9` Endereço · `10` Nº do Protocolo ·
`11` Nº do Registro do Livro 3 · `12` Nome do Condomínio · `15` Busca de Garantias

O `certid/pedido` da InfoSimples **não tem param correspondente** — só aceita `matricula`. A leitura
mais provável é que ela fixe `PedidoPor = 4` (Matrícula/CNM) por ser o único que casa com o param
que expõe. **Confirmar na primeira resposta real.**

#### Consequência dura: só 4 dos 11 tipos são pedíveis por matrícula

Mapa de `Pedido Por` por tipo, medido em Taquaritinga 1º RI:

| tipo | Pedido Por aceitos | Aceita matrícula? |
|---|---|---|
| **3** Matrícula - Inteiro Teor | 4, 9 | ✅ |
| **2** Vintenária | 4, 5, 9 | ✅ |
| **18** Cadeia Dominial | 4, 5 | ✅ |
| **7** Documento Arquivado | 4, 10, 11 | ✅ |
| 4 Transcrição | 5, 9 | ❌ nº de transcrição |
| 1 Positiva/Negativa de Propriedade | 6, 9 | ❌ nome ou endereço |
| 5 Pacto Antenupcial | 7, 8 | ❌ |
| 8 Convenção de Condomínio | 9, 11, 12 | ❌ |
| 9 Livro 3 - Garantias | 6, 11 | ❌ |
| 10 Outros Registros Livro 3 | 6, 11 | ❌ |
| 22 Certidão Agronegócio | 11, 15 | ❌ |

Os 7 tipos com ❌ pedem uma chave de busca que **o endpoint não tem como enviar**. Mandar
`matricula` neles é, na melhor hipótese, `606`; na pior, a InfoSimples empurra a matrícula num campo
de outro significado. **Não colocar esses tipos na vitrine sem prova.**

Dos 4 que aceitam matrícula, **`2` e `18` voltam "CÁLCULO CARTÓRIO"** (sem preço antecipado, ver
abaixo). Sobra, para venda a **preço fechado por matrícula**: **`3` (Inteiro Teor)** e
**`7` (Documento Arquivado)**.

### 💰 `ConsultaTaxas` — preço, PRAZO e disponibilidade numa página pública

`ridigital.org.br/ConsultaTaxas/frmConsultaTaxas.aspx` — **não exige login**. Cascata
Serviço → Estado → Cidade → Cartório → `btnConsultar` (postback completo; AJAX perde o ViewState).
Devolve uma tabela **`Tipo de Certidão` × `Pedido Por` × `Prazo de Resposta` × `Valor`**, ou seja as
três incógnitas de venda de uma vez, de graça. É o análogo da `CotacaoRiDigital` da visualização, e
deve ser a fonte da cotação da certidão.

Medido em **Taquaritinga/SP, 1º RI, 2026-08-12** (49 linhas). Recorte do que interessa:

| Tipo | Pedido Por | Prazo | Valor |
|---|---|---|---|
| **Matrícula - Inteiro Teor** | **Matrícula** | **4 h úteis** | **R$ 76,98** |
| Matrícula - Inteiro Teor | Endereço | 5 dias úteis | R$ 76,98 |
| Documento Arquivado | Matrícula | 5 dias úteis | R$ 76,98 |
| Vintenária | Matrícula | 5 dias úteis | **CÁLCULO CARTÓRIO** |
| Cadeia Dominial | Matrícula | 5 dias úteis | **CÁLCULO CARTÓRIO** |
| Certidão Agronegócio | Nº Registro Livro 3 | 5 dias úteis | **CÁLCULO CARTÓRIO** |
| 10 tipos (6, 12, 13, 14, 15, 16, 17, 19, 20, 21) | — | — | **INATIVO P/ ESSE CARTÓRIO** |

Três leituras que mudam o produto:

1. 🔴 **O prazo é do `Pedido Por`, não do tipo.** Inteiro teor por **matrícula** = 4 h úteis; o
   **mesmo tipo** por endereço = 5 dias úteis, **pelo mesmo preço**. Como a API só manda `matricula`,
   o produto cai sempre no caminho de 4 h. Isso encerra a dúvida "4 h e 5 dias são dois produtos?":
   é um produto, e a API só alcança a via rápida.
2. **`7` (Documento Arquivado) por matrícula é 5 dias úteis**, não 4 h. Os dois tipos vendáveis por
   matrícula têm SLA diferente — não prometer o mesmo prazo para os dois.
3. **A própria tabela diz o que o cartório não faz** (`INATIVO P/ ESSE CARTÓRIO`). É a fonte da
   disponibilidade por cartório, sem chamada paga e sem login.

⚠️ **R$ 76,98 conflita com o que os docs de produto usavam (R$ 76,54, SP capital, medido 11/08).**
Não é só o centavo: pela relação conhecida (visualização = 30% da certidão) Taquaritinga deveria dar
≈ R$ 75,57, já que a visualização ali é R$ 22,67 contra R$ 22,95 da capital. Ou seja, Taquaritinga
sai **mais cara** que a capital na certidão e **mais barata** na visualização — inversão que nenhuma
das duas explicações óbvias cobre. **Não fechar preço de venda antes de reconciliar.** Precedente:
na visualização o cobrado (R$ 23,08) também não bateu com a tabela (R$ 22,67).

### ⚠️ `finalidade` NÃO existe aqui

O `matric/pedido` exige `finalidade` (1/2/3 — declaração jurídica), e ausente devolve `606`
faturado. O `certid/pedido` **não lista o parâmetro**. Não enviar por analogia: param desconhecido
é `606` faturado do mesmo jeito. Se algum dia o portal passar a exigir a declaração, ela virá pelo
erro — registrar aqui quando acontecer.

⚠️ **Incógnita conhecida:** a `finalidade` não aparece na etapa de escolha do tipo, mas a etapa
seguinte do wizard (dados do pedido) **não foi aberta** na varredura de 2026-08-12 — o botão dali
leva à tela de confirmação e não havia como garantir que não protocola. Pode ser que a declaração
apareça lá. Se aparecer e a API não expuser o param, a InfoSimples está declarando finalidade **em
nome do nosso cliente sem nos consultar** — o que é problema jurídico, não técnico.

### ⚠️ Pedido POR ENDEREÇO existe no portal, e não nesta API

O desenho do produto previa dois regimes de prazo — **4 h úteis** por matrícula e **5 dias úteis**
por endereço — e tratava "são dois produtos?" como decisão em aberto. **Fechado:** no portal o
inteiro teor (`tipo_certidao=3`) aceita `Pedido Por = 9` (Endereço), então o modo existe de verdade;
mas o `certid/pedido` **não expõe `PedidoPor` nem campo de logradouro/número/bairro/CEP**, só
`matricula`. Logo o modo por endereço **não é alcançável por este endpoint**. Um produto só, entrada
por matrícula ou CNM. Oferecer por endereço seria automação de portal, não parâmetro.

### ✅ Resposta real do `200` — pedido `P26080439871D`, 2026-08-12

Primeiro pedido de verdade: `Matricula - Inteiro Teor`, matrícula 10000, Taquaritinga 1º RI.

```
data[0].numero_pedido      "P26080439871D"
data[0].informacoes_conta  {convenio, creditos, departamento, ecpf, nome,
                            normalizado_creditos, ultimo_acesso, normalizado_ultimo_acesso}
data[0].site_receipt       URL (comprovante da chamada, não a certidão)
site_receipts              1
elapsed_time_in_milliseconds  8038
```

**Shape idêntico ao `matric/pedido`** — o encanamento da visualização serve sem mudança.

1. 🔴 **O protocolo tem outro formato:** `P26080439871D` contra `VM030158741` da visualização.
   Qualquer validação ou parsing que presuma o prefixo `VM` quebra aqui.
2. 💰 **Cobrou exatamente R$ 76,98** — saldo do portal foi de R$ 153,84 para R$ 76,86,
   conferido no próprio `informacoes_conta.creditos` da resposta. **O preço da `ConsultaTaxas`
   bateu ao centavo**, ao contrário da visualização (tabela R$ 22,67 × cobrado R$ 23,08). Isso
   promove a página pública de palpite a **fonte de cotação confiável** para a certidão.
3. ⏱️ **8 s de resposta**, contra 155 s+ do `matric/pedido`. O `pedido` só enfileira — a certidão
   sai em 4 h úteis. Os 540 s de `timeout_por_slug` são folga, não necessidade.

## `registradores/certid/download`

Params: `token` + credencial (+ `tipo_login`) + `numero_pedido`.

### 🔴 O PENDENTE volta `612` — e `612` é `nao_encontrado`, um estado TERMINAL

Medido em 2026-08-12, 8 min depois de protocolar `P26080439871D`:

```
code 612 | status nao_encontrado | billable: true | price 0.20 | elapsed 14 s
code_message  "A consulta não retornou dados no site ou aplicativo de origem..."
errors        ["O pedido ainda está com o status 'Em Aberto'."]
data          []
```

**Esta é a armadilha mais cara do produto.** A certidão leva 4 h úteis, e durante toda a espera o
`download` responde `612`. O `ClassificadorCodigo` traduz `612` para `nao_encontrado` — que a
pipeline lê como "a origem não tem esse dado", ou seja **fim de linha**. Se a fonte da certidão
usar a classificação crua, ela vai:

1. encerrar como falha um pedido que está simplesmente **em fila no cartório**;
2. possivelmente estornar o cliente, **enquanto o emolumento de R$ 76,98 já saiu e o cartório não
   devolve** — prejuízo direto, não bug de tela;
3. jogar fora o `numero_pedido`, e **não existe `certid/lista`** para reencontrá-lo.

**A regra:** `612` + `"Em Aberto"` significa **PENDENTE, repetir depois** — nunca ausente. A
distinção sai da mensagem, não do código, exatamente como já acontece no `620` (saldo × cartório
fora do ar) da visualização.

⚠️ Cada verificação custa **R$ 0,20** e não gasta emolumento, então repetir é seguro para o
emolumento e não para a conta da InfoSimples: agendar em horário útil, não em laço curto.

### 🔴 `200` NÃO prova que o PDF é a certidão (2026-10-08, pedido #85)

O cartório pode anexar ao pedido o **próprio recibo** antes da certidão. No 1º RI de
Dourados/MS (`P26100250427D`), 31 min depois do protocolo, o `certid/download` deixou de responder
`612 Em Aberto` e passou a responder `200` com o `site_receipt` apontando para um PDF de **1 página**
gerado pelo sistema do cartório (iText): "Pedido de Certidão", código e senha de acompanhamento no
site do cartório, nenhum link do validador. Duas chamadas de conferência ainda depois (R$ 0,40)
devolveram o mesmo recibo. A forma da resposta é **idêntica** à do pronto abaixo — nada no JSON
distingue um do outro.

🔴 **E o recibo NÃO sai do lugar quando a certidão é emitida.** O acompanhamento público do
cartório (`1ridourados-ms.sistemaasgard.com.br/api/public/site/acompanhamento/CERTIDAO/NORMAL/{código}/{senha}`,
código/senha impressos no recibo) dizia `FINALIZADO` — "Certidão emitida pelo Processamento
Automático - ONR", NF enviada às 13:15 (Brasília) — e o `certid/download` seguia devolvendo o
MESMO recibo às 13:30, 14:01, 14:32 e 14:39. Com o protocolo externo que o cartório mostra
(`S26100270024D`) o `200` também traz o mesmo recibo.

✅ **Causa provada (17h32, download manual no portal):** o pedido tem **dois anexos desde 11h37**
na tela "Meus pedidos" — `S26100270024D_52444573.pdf` (o recibo, 1 página) e
`S26100270024D_52444574.pdf` (a certidão: 2 páginas, "CERTIDÃO DE INTEIRO TEOR… Matrícula 19.097",
validador `86X33-P6XAX-ADGT5-VLF95` nas duas). A certidão foi criada 11h37:19, **antes** do recibo.
O `certid/download` devolve só o **primeiro** anexo da linha — não era atraso de ninguém. Chamado
aberto na InfoSimples; até a correção, cartório que anexa recibo exige `certidoes:entregar-manual`
(o 2º aviso do motor, no prazo vencido, diz quando). Desde 10/10/2026 a conferência própria (aviso
no topo) cobre esse caso sem depender da correção; `entregar-manual` fica para quando nem o robô
prova qual anexo é a certidão.

**A regra:** só é certidão o PDF que traz o link `assinador-web.onr.org.br/docs/{código}` (a
certidão verdadeira o traz em todas as páginas; o recibo não). Sem ele, `200` = **ainda em
emissão**. No código: `FonteExigeCodigoNoPdf` — o `CertidaoPedidoService` retém o PDF em
`retidos/{pedido}/`, segue conferindo e avisa a equipe — na primeira retenção e, de novo, quando o
prazo do cartório vence ainda só com o provisório.

**Saída quando o automático não alcança:** baixar a certidão no RI Digital (conta PJ → Meus pedidos)
e rodar `php artisan certidoes:entregar-manual {pedido} {pdf}` — mesmo caminho da entrega automática
(card, Meus Arquivos, registro, e-mail, WhatsApp, webhook), mesma exigência do link do validador;
`--sem-codigo` só depois de abrir o PDF e conferir.

### ✅ O PRONTO: `200`, e o PDF é o próprio `site_receipt` — quando traz o link do validador

Mesmo pedido, 6 h 18 min depois (11h34 BRT):

```
code 200 | billable: true | price 0.20 | elapsed 24 s
data[0].informacoes_conta  {...}
data[0].site_receipt       URL → PDF de 938 KB
```

🔴 **`data[0]` NÃO tem campo de documento.** Não existe `certidao`, `pdf`, `url_documento` nem
`conteudo` — o `site_receipt` **é** a certidão. Quem procurar uma chave de conteúdo acha `null` e
conclui "veio vazio": foi exatamente o bug que fez o card da matrícula nascer sem nada. O
`certid/download` tem a mesma forma pobre do `matric/download`.

**O documento** (`storage/app/private/probes/certidao-P26080439871D.pdf`, arquivado):

- **4 páginas, 7 imagens, 938 KB.** Conteúdo é imagem escaneada — matrícula, cartório, proprietário
  e validade **não** saem sem OCR, igual à visualização.
- ✅ **A prova de fé pública SAI na camada de texto**, sem OCR:
  `https://assinador-web.onr.org.br/docs/JEYHQ-AM7UC-JC75G-9VYYL`. É um código de 4 grupos que
  valida a assinatura no ONR. **Extraível por regex** — dá para gravar, indexar e mostrar ao cliente
  sem projeto de OCR. É o identificador mais valioso do documento e o mais barato de obter.

### ⏱️ Prazo real: entre 4 h e 6 h 18 min — o pior caso publicado não se confirmou

| Momento (BRT) | Estado |
|---|---|
| 05h16 | pedido protocolado (fora do expediente) |
| 05h22 | `612` — `Em Aberto` |
| 11h34 | `200` — pronto |

A `ConsultaTaxas` promete **4 h úteis**. Se o relógio só andasse em expediente (abertura ~09h), o
documento sairia às **13h** — e às 11h34 ele já estava pronto. Ou seja: **o prazo de expediente
estrito está descartado**; o comportamento é compatível com ~4 h de relógio corrido (sairia 09h16).

⚠️ Isto é **um limite superior de 6 h 18 min**, não uma medição do instante exato — ninguém olhou
entre 05h22 e 11h34. Para prometer SLA ao cliente, usar as 4 h úteis da tabela como piso conservador
até haver um pedido cronometrado dentro do expediente.

`numero_pedido` está marcado `**` e descrito como "número do pedido obtido na consulta
Registradores (ARISP) / Certidão / Novo Pedido de Certidão Digital" — ou seja, o `numero_pedido`
devolvido pelo `certid/pedido`. Tratar como **obrigatório na prática**.

### ❌ TESTADO: não há lista escondida. `numero_pedido` é obrigatório

A hipótese era que, como o slug raspa `CertidaoDigital/lstPedidos.aspx` (a tela de **lista**) e o
painel marca `numero_pedido` como condicional (`**`), chamar sem o filtro devolvesse tudo — o
`certid/lista` que falta no catálogo. **Não devolve.** Medido em 2026-08-12:

```
606 | elapsed_ms: 2 | "O parâmetro 'numero_pedido' deve estar preenchido."
```

Os 2 ms provam que a recusa é da validação da própria InfoSimples: a chamada nem chegou ao portal.

⚠️ **O `**` do painel não significa opcional.** Ele marca "condicional" num sentido frouxo — em
`email`/`senha` é porque existe a alternativa do certificado A1; em `numero_pedido` é simplesmente
impreciso. Não inferir obrigatoriedade da notação.

### 🔴 Consequência: perder o `numero_pedido` é perder R$ 76,98

Com as duas rotas fechadas — `matric/lista` não cobre `certid/*`, e `certid/download` exige o
protocolo — **não existe nenhuma forma pela API de descobrir o que já foi pedido**. O
`numero_pedido` é a única chave para um documento que já custou emolumento não estornável, e se ele
se perder o único resgate é login humano em `CertidaoDigital/lstPedidos.aspx`.

Isto é requisito de gravação, não de tela: **persistir o `numero_pedido` de forma durável antes de
qualquer outra coisa poder falhar** — antes de arquivar PDF, antes de notificar, antes de fechar
lote. A visualização já faz isso em `CertidaoPedidoService::criar()`; aqui o mesmo cuidado vale 3,3×
mais caro, e sem rede de reconciliação.

## `registradores/certid/recibo`

Params idênticos ao `download`: `token` + credencial (+ `tipo_login`) + `numero_pedido`.

Medido em 2026-08-12 no pedido concluído `P26080439871D`: `200`, 9 s, R$ 0,20, **shape idêntico ao
`download`** — `data[0]` só com `informacoes_conta` + `site_receipt`, e o PDF é o `site_receipt`.

⚠️ **Não serve como fonte de dado.** O recibo é 1 página, 4 imagens, 75 KB, e **tudo está na camada
de imagem**: valor, protocolo, cartório e tipo não saem por regex. Diferente da certidão, que ao
menos entrega o código do validador em texto, o recibo não tem nenhum texto extraível.

**Para o repasse na nota, usar outra fonte do mesmo pedido:** o `certid/pedido` já devolve
`informacoes_conta.creditos` **depois** do débito, e a diferença contra o saldo anterior é o
emolumento exato (R$ 153,84 → R$ 76,86 = **R$ 76,98**, batendo ao centavo com a `ConsultaTaxas`).
Isso é machine-readable e corrobora por duas vias. O PDF do recibo fica como **evidência
documental** para o contador e para auditoria, não como origem do número.

## Divergências contra `matric/*` (não copiar params do irmão)

| | `matric/pedido` | `certid/pedido` |
|---|---|---|
| `finalidade` | **obrigatório** (1/2/3) | **não existe** |
| `tipo_certidao` | não existe | **obrigatório**, rótulo em texto sem acento (varia por cartório) |
| `uf` / `municipio` / `cartorio` / `matricula` | iguais | iguais |
| Campo da tela sem param | — | 🔴 `Pedido Por` (chave de busca) |
| Módulo do portal | `VisualizarMatricula/` | `CertidaoDigital/` |
| Slug de listagem | `matric/lista` | **não existe** |
| Emolumento medido (Taquaritinga 1º RI) | R$ 23,08 cobrado | R$ 76,98 de tabela |

`municipio` é o do **CARTÓRIO**, não o do imóvel — medido na prática no smoke da visualização (a
matrícula 21916 é de imóvel em Fernando Prestes, registrado em Taquaritinga).

## ✅ MEDIDO: `matric/lista` NÃO cobre `certid/*`

Fechado em 2026-08-12, e desta vez de forma **conclusiva**: com a certidão `P26080439871D`
protocolada e vigente na conta, `matric/lista` devolveu **só os dois pedidos de visualização**
(`VM030158741` e `VM030132758`). A certidão não aparece. Os módulos do portal
(`VisualizarMatricula/` × `CertidaoDigital/`) são estanques também na API.

Consequência para o desenho, agora sem hipótese: a idempotência da certidão **não** herda a
reconciliação da visualização. Se apoia em estado nosso — `cartorio_documentos_pedidos`, genérico
por `documento` desde o primeiro dia exatamente por isso — mais `certid/recibo`, e possivelmente no
`certid/download` sem filtro (acima, não testado).

### Forma real de `matric/lista` (colhida na mesma chamada)

🔴 A lista vem **aninhada**, não em `data[]`:

```
data[0].informacoes_conta  {...}
data[0].pedidos[]          {protocolo, data, matricula, cartorio, valor_total,
                            normalizado_valor_total}
data[0].site_receipt       URL
```

`cartorio` vem formatado como **`"01º - TAQUARITINGA - SP"`** — string de exibição, com zero à
esquerda e UF embutida. Reconciliar exige normalizar, não comparar cru.

`valor_total` traz o **emolumento realmente cobrado** (R$ 23,08 nos dois pedidos) — é a auditoria
barata do que o cartório debitou, sem depender do que a nossa tabela achava.

⚠️ `consulta:probe-registradores-lista` lia `data[]` direto até 2026-08-12 e por isso acusava
`AUSENTE` para tudo — veredito invertido num relatório que serve para decidir se um bloqueio pode
ser liberado. Corrigido. Com a leitura certa, os dois bloqueios de matrícula batem com o portal: o
gate está calibrado.

## O que ainda falta

1. ~~**Domínio de `tipo_certidao`**~~ ✅ medido 2026-08-12 (acima).
2. 🟡 **A InfoSimples fixa `PedidoPor = 4`?** — **em medição, de graça.** O pedido
   `P26080439871D` responde sozinho: se o documento ficar pronto em **4 h úteis**, ela mandou `4`
   (matrícula); se levar **5 dias úteis**, mandou `9` (endereço). Basta cronometrar o `download`.
   Não precisa mais da sonda arriscada que custaria uma cauda de R$ 76,98.
3. **Shape de `data[0]`** dos três slugs. Nenhum exemplo de resposta no painel.
4. **Preço da chamada e duração** do `certid/pedido`. O `matric/pedido` levou 155,3 s de média e
   precisou de 300 s em `timeout_por_slug`; a certidão é assíncrona (4 h úteis), então o `pedido`
   deve responder rápido — **medir, não presumir**.
5. **Reconciliar R$ 76,98 (Taquaritinga, 12/08) × R$ 76,54 (capital, 11/08).** A inversão contra a
   visualização não fecha com a relação de 30%. Enquanto não fechar, não publicar preço de venda.
6. **Validade da certidão** — para entrar em `certidoes` com alerta de vencimento. Não chutar 30
   dias por analogia com certidão federal.
7. **`620` de saldo insuficiente** casa por mensagem no `SaldoProvedorDetector` e deve valer igual
   aqui — confirmar na primeira resposta real, não presumir.
8. **`finalidade` na etapa 2 do wizard** — não verificado (ver acima).

## Erros medidos (todos em 2026-08-12)

| Situação | code | billable | O que devolve |
|---|---|---|---|
| `tipo_certidao` numérico (`99`) | `607` | **sim** R$ 0,28 | `O parâmetro 'tipo_certidao' deve ter uma palavra completa.` |
| `tipo_certidao` inexistente (`zzprobezz`) | `608` | **sim** R$ 0,28 | Enumera os tipos ativos **naquele cartório** + `Não ocorreu nenhum desconto de créditos` |
| Pedido válido de inteiro teor | `600` | **não** R$ 0,00 | `Um erro inesperado ocorreu e será analisado.` `data: []`, `site_receipts: []` |
| `download` de pedido ainda na fila do cartório | `612` | **sim** R$ 0,20 | `O pedido ainda está com o status 'Em Aberto'.` — 🔴 **pendente, não ausente** |

### ⚠️ O `600` do primeiro pedido real — falha da InfoSimples, sem ato registral

Primeiro `certid/pedido` de verdade (`Matricula - Inteiro Teor`, matrícula 10000, Taquaritinga 1º RI)
voltou `600`. **Não protocolou e não gastou emolumento** — provado por três sinais que se apoiam:

1. **`elapsed_time_in_milliseconds: 10085`.** O `matric/pedido` do mesmo portal leva 155 s+; 10 s não
   dá para logar, percorrer o wizard e protocolar.
2. `data: []` e `site_receipts: []` — nenhum `numero_pedido`, nenhum recibo.
3. **Saldo do portal inalterado** em R$ 28,84, conferido por `info-conta` logo depois.

`billable: false` — a InfoSimples também não cobrou a chamada. Repetir quando houver saldo; se
repetir, é caso de abrir com o suporte deles.

🔴 **`600` não pode ser tratado como `retry` automático neste slug.** O classificador hoje devolve
`retry`, e reexecutar um `pedido` às cegas é justamente o que protocola duas vezes. Como não existe
`certid/lista` para reconciliar, o retry precisa ser humano até haver prova de que o `600` nunca
protocola.

## Sonda: `consulta:probe-registradores-certid`

`app/Console/Commands/ProbeRegistradoresCertidCommand.php`. Sonda de **parâmetro**, não de venda.

```bash
docker exec oficialdata-app-1 php artisan consulta:probe-registradores-certid            # tipo-lixo, risco zero
docker exec oficialdata-app-1 php artisan consulta:probe-registradores-certid --tipo=...
```

🔴 Ao contrário dos outros probes desta família, `certid/pedido` **protocola ato registral** — um
`200` aqui é R$ 76,98 gastos, não sucesso. O comando **recusa** os 4 tipos que aceitam matrícula
como chave (`Matricula - Inteiro Teor`, `Vintenaria`, `Documento Arquivado`, `Cadeia Dominial`),
comparando com acento/caixa/espaço normalizados — quem digitar a grafia acentuada da tela cai no
guard do mesmo jeito.

## Procedência das medições de 2026-08-12

Chromium headless no servidor, conta de produção, **uma** sessão, encerrada por
`EncerrarSessao.aspx`. Nenhum pedido protocolado, nenhum emolumento gasto. Fontes:

- **Tipos e `Pedido Por`:** wizard logado de `CertidaoDigital`, `<select>` lidos do DOM.
- **Preços e prazos:** `ConsultaTaxas/frmConsultaTaxas.aspx` — **página pública, sem login**.
- **Grafia real de `tipo_certidao`:** 2 chamadas pagas de `certid/pedido` (`607` e `608`), R$ 0,56
  no total, **zero emolumento** — as duas com tipo inválido de propósito. Raw em
  `storage/app/private/probes/registradores-certid-*.json`.
- Dumps de HTML e 24 screenshots ficaram em scratchpad de sessão (efêmero). O que importa está
  transcrito aqui; **este doc é a autoridade**, não os arquivos.
