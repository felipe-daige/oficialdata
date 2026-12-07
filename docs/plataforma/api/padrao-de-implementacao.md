---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [api, padrao, implementacao, invariantes, contrato, checklist]
---

# Padrão de implementação de API

> 🟢 **A API VENDE, e agora RESPONDE EM PRODUÇÃO.** Fase 1 (a porta) desde 2026-08-21; §3.1, §3.2 e
> Fase 7 desde 2026-08-22; o **endpoint que cobra** (`POST /v1/consultas/{slug}`) e o acompanhamento
> (`GET /v1/consultas/{protocolo}`) desde 2026-08-28. Em 2026-08-31 abriram as **três APIs do
> registro de imóveis** e a **entrega do documento**, e no mesmo dia o contrato PUBLICADO passou
> a ser o contrato ENTREGUE (§2.1, §4.2 e Fase 5 abaixo) — 123 testes.
>
> ## 🔴 O 500 que ficou 3 dias no ar — `bootstrap/app.php` não era bind-mount
>
> De 2026-08-28 a 2026-08-31 **toda** rota `/v1/*` respondeu `500` em produção, e o `route:list`
> mostrava as rotas normalmente. A causa:
>
> ```
> production.ERROR: Target class [api.log] does not exist.
> ```
>
> `app/` e `routes/` são bind-mount, `bootstrap/` não era. O código dos middlewares novos
> (`api.log`, `api.idempotencia`) entrou em prod ao salvar; o **alias** deles, que mora no
> `bootstrap/app.php`, ficou congelado na versão da imagem — a da Fase 1, que só conhecia
> `api.token` e `api.escopo`. O roteador achava a rota e morria montando o middleware.
>
> **Corrigido montando só o ARQUIVO** (`/var/www/html/bootstrap/app.php:ro`) em `app`, `worker` e
> `scheduler`, como o `app-test` já fazia. Nunca montar o diretório `bootstrap/` — arrasta
> `bootstrap/cache`. É bind de ARQUIVO: save atômico troca o inode, então depois de editar exige
> `docker compose up -d --force-recreate app worker scheduler`.
>
> **A lição é maior que o bug:** middleware novo mexe em DOIS arquivos, e só um deles é montado. O
> smoke de deploy da API não pode ser `route:list` — tem que ser um `curl` que espere `401`.
>
> 🟡 **Fase 9 parcial desde 2026-10-14:** fila `api` com worker próprio, teto de consultas em
> andamento, balde por conta e sonda da fila — ver o quadro no início da Fase 9. O texto abaixo é o
> retrato de 2026-09-03.
>
> 🔴 **Fase 9 (escala e disponibilidade) está ESCRITA e NÃO implementada** — 2026-09-03. Ela não
> trata de uma chamada estar certa, e sim da milésima da mesma hora: fila e cache no mesmo Postgres
> que guarda o saldo, nenhuma fila `api` (os 3 workers consomem `rpa,telegram,default`), rate limit
> por TOKEN e não por conta, e um pool de FPM autorizado a 3,6 GB numa máquina com 2 GB livres —
> onde saturar vira OOM em vez de `429`. Cada item tem critério de saída medido; o primeiro deles é
> atravessar a cadeia UMA vez em produção, porque `consulta_lotes.origem = 'api'` continua em zero.
>
> 🟢 **Preço do canal por FAIXA desde 2026-11-08** — `api.preco_consulta` **não existe mais**, e no
> lugar dela estão três chaves com nome honesto: `api.faixa_propria` (**R$ 0,19**, chamada que roda
> por nossa conta), `api.preco_revenda` (**R$ 0,39**, chamada que sai por provedor que fatura) e
> `api.piso_taxa_cartorio` (**R$ 0,30**, piso da NOSSA parte no ato de cartório — não acompanhou a
> queda, de propósito). Quem decide a faixa é o PROVIDER declarado da fonte, em
> {@see \App\Support\Api\FaixaPrecoApi}, e provider não classificado **estoura** em vez de herdar a
> faixa barata. Documento oficial da origem é parâmetro e custa **+R$ 0,10**
> (`api.preco_documento_oficial`); sem ele nada é arquivado. Fonte pode ter preço próprio acima
> (`api.precos_por_fonte`: protestos R$ 1,49 e R$ 4,49; o CAR saiu de lá e caiu na faixa própria).
> Toda chamada continua pagando a operação uma vez — ou gasta 1 da cota (cartório na cota sai só
> pelo emolumento), ou paga ao menos a faixa. Racional e medições do mercado:
> [`precos-por-faixa-e-protestos.md`](precos-por-faixa-e-protestos.md). O parágrafo abaixo é de antes.
>
> ⚠️ **Falta exercer a escada de R$ 1,00 → R$ 0,40 por API.** As três publicadas são repasse de
> emolumento de cartório (preço dinâmico, cotado na origem). O caminho de preço de tabela está
> pronto e ainda sem fonte que o use.
>
> O resto continua sendo o padrão que o **primeiro** endpoint de consulta tem de cumprir, escrito
> antes de existir código — pelo mesmo motivo do
> [`../rpa/contrato-fonte-comercial.md`](../rpa/contrato-fonte-comercial.md): retrofitar depois é o
> trabalho caro.
>
> Este documento responde **"como se implementa um endpoint"**. Ele NÃO responde "o que uma fonte
> declara" (isso é o contrato comercial) nem "como se constrói um RPA" (isso é o
> [`playbook`](../rpa/playbook-rpa-novo.md)). Os três se encaixam:

```
playbook-rpa-novo.md        como o RPA raspa a origem      (Fases 0-9)
contrato-fonte-comercial.md o que a FONTE declara          (manifesto, DTO, marcadores)
padrao-de-implementacao.md  como o ENDPOINT se comporta    ← este
```

## As sete invariantes

Valem para todo endpoint, sem exceção e sem "só desta vez".

1. **A porta nunca fala com a origem.** Controller valida, orça e enfileira. Quem fala com portal ou
   provedor é job. Web que chama origem morre no timeout do PHP-FPM e deixa pedido órfão pago.
2. **HTTP 200 é transporte; o resultado está em `code`.** Só erro de TRANSPORTE (401, 403, 404 de
   rota, 422 de payload malformado, 429) usa status HTTP.
3. **Cobrar é ato único e explícito.** Criar ≠ pagar. O passo que debita é separado, e ele é o
   último.
4. **Toda resposta declara se foi faturada.** `header.billable` e `header.price`, sempre, inclusive
   em falha.
5. **Um pedido aceito não deve executar duas vezes por retry interno.** Lote, protocolo e
   intenção do robô protegem esse processamento. Desde18/10, header externo é opcional: sem ele,
   cada POST inicia nova consulta, mesmo com dados iguais; GET acompanha o pedido existente.
6. **Versão viaja na resposta.** `header.api_version` em toda chamada, sem exceção.
7. **O que não foi medido não é publicado.** Latência, teto, disponibilidade: número não medido é
   `null`, e a doc escreve "não medido". ✅ **Desde 2026-08-31 a latência se mede sozinha**
   ({@see LatenciaFonteService}): p50/p95 do `POST` aceito até o lote fechar, só de lote
   `origem = api`, janela de 30 dias e **mínimo de 20 amostras** — abaixo disso volta a `null`,
   porque percentil de três execuções é SLA inventado com cara de medição. A medida é a que o
   CLIENTE sente (inclui fila, throttle e retry), não o tempo de resposta da origem.

## Fase 1 — A porta

### 1.1 Autenticação — ✅ IMPLEMENTADO em 2026-08-21

**DECIDIDO em 2026-08-21.** E a decisão tem duas camadas que não devem ser confundidas:

| Camada | O que é | Pode mudar? |
|---|---|---|
| **Contrato** — `Authorization: Bearer <token>` + escopo restrito | Padrão de mercado (RFC 6750; Stripe restricted keys, GitHub fine-grained PAT) | **Não.** É o que o cliente integra |
| **Implementação** — Laravel Sanctum | Pacote. Escolhido por ser o caminho nativo que já suporta escopo | Pode trocar sem o cliente perceber |

🔴 Sanctum **não é padrão de mercado** — é um pacote. O padrão é Bearer + escopo. Registrar assim
importa: trocar o pacote um dia não pode ser tratado como quebra de contrato.

- `Authorization: Bearer <token>`, e só. Token em query string vaza em log de proxy.
- **Escopo por fonte**, não por conta inteira: `consultas:pesquisa-previa-bens`. Cliente que integra
  uma coisa não ganha acesso às outras 87 por tabela.
- Token pertence à CONTA, não ao usuário. Pessoa sai da empresa e a integração não pode cair.
- **Emissão, gestão e uso exigem só a liberação manual da conta** (desde 2026-10-16; antes era plano
  Profissional+, R$ 500 depositados ou piloto). Cancelar a assinatura não derruba o token — o plano
  pesa no preço (cota), não no acesso. Retirar a liberação deixa o token dormente (`403`), sem apagá-lo.
- Revogação imediata, e a lista mostra **prefixo + últimos 4**. Desde 2026-10-15 o dono pode **ver
  e copiar o token de novo**, confirmando a senha (15 min), com a visualização na trilha da conta e
  o texto sumindo em 30 s: o banco guarda o hash (que autentica) e uma cópia **cifrada** com a
  `APP_KEY` (`token_cifrado`, que só serve para ver). Dump + `.env` passa a bastar para ler os
  tokens — o custo aceito. Token emitido antes disso só tem hash e não pode ser mostrado.
  [`tela-tokens.md`](tela-tokens.md).
- **O token entregue é `od_<51 chars>` e nada mais** — sem o `{id}|` que o `createToken()` do
  Sanctum prepende. O `findToken()` do pacote aceita as duas formas (com barra busca pela chave
  primária, sem barra casa o SHA-256 na coluna única `token`), então **token emitido antes de
  2026-08-31 continua autenticando** e ninguém precisa reemitir. Tirar a barra devolve três coisas:
  o id da linha para de viajar em texto claro dentro da credencial, o `|` deixa de exigir aspas em
  shell e YAML, e o prefixo do scanner de segredo passa a ser o **começo** da string — que é onde a
  âncora do gitleaks/GitHub casa.

🔴 **Fonte sensível pode ser exposta por API**, e o controle é a **liberação por conta**
(`advocacia.fontes_liberacao_por_conta` + `FonteSensivel::liberadaPara`): `403` antes de qualquer
efeito financeiro. A trava saiu da ausência de escopo em 2026-08-29 e passou para o contrato do
endpoint, onde foi `finalidade` declarada em cada chamada **até 09/11/2026** — naquele dia o campo
foi retirado da API inteira por decisão do Felipe. Restou controle de QUEM chama, não de por quê.

**Como ficou no código:**

| Peça | Onde | O que garante |
|---|---|---|
| `laravel/sanctum ^4.0` | `composer.json` | Implementação. ⚠️ O vendor vem da IMAGEM e `app/` vem de bind-mount: pacote novo chega ao código vivo antes de existir no vendor — foi o que derrubou prod em 500 no dia. Por isso a chamada estática do Sanctum no `AppServiceProvider` fica atrás de `class_exists()` |
| `config/sanctum.php` | `guard => []` | 🔴 A linha mais importante. O default `['web']` faria uma sessão de browser autenticar a API **sem token**, e o `TransientToken` concede TODA habilidade — escopo por fonte deixaria de existir para quem estivesse logado |
| `personal_access_tokens` | migration própria | O Sanctum 4 só *publica* a dele (`publishesMigrations`); nada roda sozinho. `tokenable` = `Account`, mais `prefixo`/`ultimos4`/`criado_por_user_id` |
| `App\Support\Api\EscoposApi` | deriva de `CatalogoApisProprias` | Escopo emissível NÃO é lista mantida à mão: sai do mesmo catálogo do marketplace. Fonte sensível é filtrada ali — ausência, não gate |
| `TokenApiService` | único emissor | Exige capability `api_tokens` da assinatura ativa; `createToken()` do Sanctum grava `['*']` por padrão; chamar o trait direto de um controller reintroduziria o curinga. Escopo vazio é recusado, nunca vira curinga |
| `AutenticaTokenApi` (`api.token`) | 401/403 | Só `Bearer`; token em query string é **recusado explicitamente** (não ignorado); curinga morre na porta; conta suspensa ou sem Essencial ativo dá 403 |
| `ExigeEscopoApi` (`api.escopo:{slug}`) | 403 | Slug escrito na ROTA, nunca lido do payload — escopo derivado do que o cliente manda é escopo que o cliente escolhe |
| `GET /v1/token` | introspecção | Não cobra e não chama origem. Sem ele, a primeira prova de que token e escopo estão certos seria uma consulta **paga** |
| `/app/apis/tokens` | tela | Só `isOwner()` + assinatura ativa com `api_tokens`. O texto do token vem no HTML só no flash da emissão; depois, por `POST app/apis/tokens/{id}/revelar` com senha confirmada (`App\Support\ConfirmacaoSenha`, 15 min), `throttle:6,1,revelar-segredo`, trilha `api_token_visualizado`. O segredo do webhook tem a rota irmã. [`tela-tokens.md`](tela-tokens.md) |
| `x-segredo-revelavel` | componente | Hoje só para o segredo do webhook **recém-gerado** (flash); token e segredo existentes usam `apis/partials/campo-revelavel`, que nem traz o texto no HTML. O segredo nasce **mascarado** e o dono revela no olho, como campo de senha; o botão Copiar lê o `data-segredo-valor`, então copiar **não** exige revelar. O motivo é a tela, aberta em compartilhamento e em gravação de suporte. A máscara é servida pelo SERVIDOR: pintá-la no `DOMContentLoaded` deixaria o segredo visível no primeiro quadro, que é o quadro que a gravação pega. `<noscript>` traz o valor em claro — segredo de uma vez só que fica inalcançável é pior que exposto |

🔴 **As rotas `/v1` moram na RAIZ, não sob `/api`** — registradas em `routes/api_publica.php` pelo
`then:` do `bootstrap/app.php`. O `/api` já é do health check e dos webhooks do Mercado Pago, e
mover aquele prefixo para acomodar a API derrubaria os webhooks em produção.

⚠️ **Em produção a API ainda não responde**: `bootstrap/app.php` NÃO é bind-mount dos serviços de
prod, então o `then:` não existe lá e `/v1/*` não é registrado até a imagem ser rebuildada.

### 1.2 Caminho e versão

**DECIDIDO em 2026-08-21: um endpoint POR FONTE**, e não um `/v1/consultas` genérico com o catálogo
em parâmetro. É o que a InfoSimples faz e o que o cliente brasileiro de consulta já espera — mais
trabalho de doc, e mais claro para quem integra uma fonte só.

```
POST /v1/consultas/{slug}
```

- `v1` no caminho, e `header.api_version` na resposta. Os dois: o caminho roteia, o header audita.
- `slug` é kebab-case e **estável para sempre**. Slug é endereço público.
- 🔴 O prefixo `/api/*` do Laravel já existe (`routes/api.php`). A rota pública de catálogo por isso
  mora em `/apis`, não em `/api` — ver [`catalogo-publico.md`](catalogo-publico.md).

### 1.3 Validação antes de qualquer efeito

Ordem obrigatória, e ela não é estilo:

```
1. token válido e com escopo      → 401 / 403
2. payload bem-formado            → 422
3. fonte existe e está no ar      → code 6xx, sem cobrar
4. alvo é aplicável (UF, tipo)    → code 6xx, sem cobrar
5. ORÇAR: preço, teto, saldo      → code 6xx, sem cobrar
6. idempotência: já existe?       → devolve o anterior, sem cobrar
7. cria pendente                  → recuperável
8. executa e DEBITA               → o único passo que gasta
```

Parâmetro obrigatório que falta é recusado no passo 2. Nunca vira consulta paga que volta vazia.

**Como ficou no código (2026-08-28):** `ExecutarConsultaController` cumpre a ordem inteira e não
executa nada por conta própria — monta o alvo, roda a matriz e entrega ao
`ExecutarLoteAvulsoService`, que é o MESMO que a tela usa para cobrar.

| Passo | O que acontece | Resposta quando falha |
|---|---|---|
| 1 · token e escopo | `api.token` + `api.escopo:{slug}` | `401` / `403` |
| 2 · payload | documento válido, UF real | `422` |
| ~~2b · LGPD~~ | ~~cadastrar PF exige `finalidade`~~ — **passo REMOVIDO em 09/11/2026**: CPF novo nasce sem declaração de propósito, e `origem_ref.lgpd` não é mais gravado pela API | — |
| 2c · dono do alvo | `cliente_id` conferido contra a conta, ou a empresa própria | `422` |
| 3-4 · fonte roda neste alvo? | `AplicabilidadeMatriz`, `Modo::EXECUCAO` | **`code` 602 em HTTP 200**, sem cobrar e sem lote |
| 5 · orçar | `precificar()` — o mesmo da tela | — |
| 6 · idempotência | `api.idempotencia` | `409` / `422` |
| 7-8 · cria e DEBITA | `ExecutarLoteAvulsoService` | `402` sem saldo, **sem debitar e sem lote** |

🔴 **Nenhum caminho novo de dinheiro.** O núcleo (orçar, cap gratuito, saldo, débito, lote, jobs,
estorno) saiu de dentro do `ConsultaController::executarFontes` e virou serviço; a tela passou a
chamá-lo. A alternativa era um segundo caminho de débito, e dois caminhos de dinheiro divergem no
primeiro estorno novo — foi o lote 339, que cobrou R$ 27,04 por um caminho que nenhum teste olhava.

## Fase 2 — O envelope

**Compatível com a InfoSimples, campo a campo.** Não por admiração: 83 das 93 fontes já são deles e
o motor já implementa esse envelope (`InfoSimplesProvider.php:52`). Cliente que integra lá troca base
URL e token, e nada mais.

```json
{
  "code": 200,
  "code_message": "…",
  "header": { "billable": true, "price": 12.19, "api_version": "v1" },
  "data_count": 1,
  "data": [ { } ],
  "site_receipts": [ "…" ],
  "errors": []
}
```

| Campo | Regra |
|---|---|
| `code` | 6xx do catálogo. **Nunca** um número inventado por endpoint |
| `header.billable` | bool estrito. `null` só quando a resposta é malformada — e a camada de saúde lê `null` como NÃO faturado |
| `header.price` | o que foi debitado, não o de tabela |
| `data` | **sempre lista**, mesmo com um item só. Cliente que fez parser de objeto quebra quando vier o segundo |
| `site_receipts` | comprovante nos DOIS desfechos: achado e nada consta |
| `errors[]` | nomeia a causa exata. Sem isso, diagnosticar exige re-consulta paga |

🔴 **Nada dentro de `data` usa nome do envelope.** O campo da fonte que se chamava `estado` colidiu
com o `estado` do transporte e toda impressão bem-sucedida chegou marcada como falha
([playbook §3.1](../rpa/playbook-rpa-novo.md)).

### 2.1 Os campos da fonte vão na RAIZ de `data[0]` — ✅ CORRIGIDO em 2026-08-31

`camposResposta()` das 16 specs publica `status_consulta`, `identificadores.numero_pedido`,
`imoveis[]` na raiz de `data[0]`, e é isso que o integrador lê para escrever o cliente HTTP dele. O
acompanhamento devolvia **um nível abaixo**, sob a chave interna da fonte:

```
data[0].registradores_matricula.status_consulta   ← o que saía
data[0].status_consulta                            ← o que a doc publica, e o que sai hoje
```

Duas coisas erradas de uma vez: quem seguiu a doc lia `null` em todo campo, e a chave interna da
fonte (`registradores_matricula`) vazava como se fosse contrato — sendo que ela é nome de classe
nossa, não promessa a ninguém. Também quebrava a compatibilidade campo a campo com a InfoSimples,
que é a razão de o envelope ser este.

🔴 **O achatamento tem guarda, e ela não é decorativa.** Fonte que `fornece()` mais de uma chave, ou
cujo bloco traga chave com nome de envelope, continua ANINHADA e vai para o log. Com a raiz aberta,
a superfície de colisão passou a ser toda chave que a fonte devolve — e a colisão de `estado` já
custou uma release.

## Fase 3 — Dinheiro

Tudo aqui é lei. Herdado da Fase 4 do playbook, adaptado para a porta.

| Regra | Por quê |
|---|---|
| **Orçar ANTES**: preço, teto, saldo | Preço varia 16× entre UFs; sem orçar não há margem |
| **`tries = 1`** no job que protocola | Retry cego protocola de novo e paga de novo |
| **Criar ≠ pagar** | Crash no meio nunca deixa pago-órfão |
| **Prova de débito é a QUEDA DE SALDO** | O status da origem já mentiu duas vezes — 422 com o dinheiro debitado |
| **Valor 0 = DESCONHECIDO, nunca grátis** | MA veio R$ 0,00; vender a R$ 0,00 é prejuízo silencioso |
| **Falhar FECHADO** | Sem preço confiável a fonte não se oferece, em vez de virar surpresa na fatura |
| **`erro_participante` não estorna** | Única classe em que a origem respondeu, recusando |

### 3.1 Endpoint de orçamento é obrigatório — ✅ IMPLEMENTADO em 2026-08-22

```
POST /v1/orcamento/{slug}
```

Devolve preço e disponibilidade **sem executar e sem cobrar**. Sem ele, fonte de preço dinâmico é
invendável por API: o cliente não pode descobrir o custo só depois de pagar.

🔴 **O slug ficou na ROTA, e não no corpo** (o desenho original dizia `POST /v1/orcamento`). Uma
rota por fonte é gerada a partir do `CatalogoApisProprias`, e cada uma leva o seu
`api.escopo:{slug}` — com o slug no payload, o middleware de escopo teria de ler o que o cliente
mandou, que é escopo escolhido pelo cliente. O custo é que API nova exige `route:cache` no deploy.

| Peça | Onde | O que garante |
|---|---|---|
| `OrcamentoController` | `Api/V1` | Roda a MESMA `AplicabilidadeMatriz` (`Modo::EXECUCAO`) e o MESMO `CatalogoFontesAvulsas::precificar()` que debitam. Uma segunda conta aqui divergiria da fatura na primeira mudança de margem |
| `disponivel` + `motivo` | corpo | Fonte que não roda naquele alvo responde **200 com `disponivel: false`** — a pergunta foi respondida (invariante 2). `preco.total` vem `null`, nunca `0`: zero é "de graça", e o R$ 0,00 do MA significa DESCONHECIDO |
| `alvo.documento` | corpo | `***0197`. A resposta vai para log de cliente também |
| `limites` | corpo | Direto de `EspecificacaoApi::limites()` — `null` onde não foi medido (invariante 7) |

**Contrato aditivo de20/10/2026:** `preco.motivo` identifica a regra efetivamente aplicada e
`preco.justificativa` explica o valor. `preco.piso_minimo_aplicado` informa o mínimo do canal,
inclusive quando permanece cobrado após cortesia ou condição ao custo. O objeto `cota` é uma
fotografia da franquia, com estado, eixo, limite, restante, unidades necessárias/previstas,
origem `plano`/`trial` e `reservada: false`. Não há reserva no orçamento; preço e cota são
revalidados no POST que executa. Sem disponibilidade, `total`, motivo/justificativa de preço e
`cota` são `null`; o motivo da recusa continua em `motivo_codigo`. Enums e exemplo no
[contrato vigente](README.md#justificativa-do-orçamento-e-situação-da-cota--20102026) e no schema
OpenAPI `Orcamento`. `header.price` continua zero porque esta requisição não cobra.

Documentação para integradores: `/guia#orcamento` e seção **Como interpretar o orçamento** de
`/docs/{slug}`; o portal autenticado usa o mesmo conteúdo em `/documentacao/*`.
O texto vem do partial `api_docs/partials/orcamento.blade.php`. Os exemplos do guia usam o preço
vigente da UF para a conta ilustrativa sem cota, sem executar consulta para renderizar a página.

⚠️ `Modo::EXECUCAO` **sai para a rede** em fonte de repasse (cotação de emolumento). É grátis, e é o
motivo do endpoint existir; quem segura rajada é o `throttle:api`.

### 3.2 Idempotência — ✅ IMPLEMENTADA em 2026-08-22

**Fora da documentação desde 27/10/2026 (decisão do Felipe):** nada que o cliente lê cita o header —
guia, página de cada API, OpenAPI, resposta do orçamento (o bloco `idempotencia` saiu) e mensagens de
`429`. A chamada documentada é `Authorization: Bearer` + corpo. O servidor continua ACEITANDO o header
de quem já manda (`ExigeIdempotencia` intacto); tirá-lo do código seria quebra de contrato. Trava:
`tests/Feature/Api/DocsSemIdempotencyKeyTest.php`.

**Vigente desde 18/10/2026, em todas as consultas:** `Idempotency-Key` não é obrigatória. Sem o header,
`ExigeIdempotencia` segue para o controller: cada POST inicia uma consulta nova, com protocolo e
cobrança próprios, mesmo com dados iguais. O HMAC automático por corpo foi retirado após o usuário
esclarecer que nova consulta não deve receber dados anteriores. Linhas `auto:` antigas não são lidas.
CPF/CNPJ e matrícula identificam o alvo; não identificam a intenção de consultar novamente.

O protocolo identifica o lote aceito; GET acompanha sem outra consulta/débito. `request_id` nasce
no servidor para rastrear a requisição HTTP, não é um identificador estável fornecido pelo cliente.
Travas e UUIDs internos protegem o processamento do pedido aceito, independentemente do header.
Sem identificador estável entre POSTs não é possível distinguir retry após resposta perdida de uma
consulta nova intencional; conferir histórico antes de reenviar. Exemplos não fazem retry automático.

Somente com header explícito há replay por `(conta, endpoint, chave)` na janela configurada de24 h,
inclusive falhas guardáveis; hash do corpo ordenado impede reutilizar a mesma chave com dados
diferentes. Vencimento tem claim atômico. O replay recupera o aceite original, não atualiza a origem.

**Comparação verificada em18/10, somente documentação pública:**

- [CNPJá](https://cnpja.com/api): guia de consulta exige autenticação no `Authorization` e
  parâmetros de consulta; oferece cache e políticas de atualização. Não publica nesse guia uma
  chave de idempotência obrigatória. Isso não comprova seu mecanismo interno de deduplicação.
- [AWS EC2](https://docs.aws.amazon.com/ec2/latest/devguide/ec2-api-idempotency.html): distingue
  operações idempotentes por padrão e ações com token opcional; não há uma regra universal.
- [Stripe](https://docs.stripe.com/api/idempotent_requests): suporta chave explícita nos POSTs,
  conservando resposta e conferindo parâmetros; não justifica impor o mesmo contrato às consultas.
- [Mercado Pago Orders](https://www.mercadopago.com.br/developers/en/docs/qr-code/resources/migrate-dynamic-qr-model-to-orders):
  exige chave em criação/cancelamento/reembolso. São operações financeiras; os headers exigidos
  por fornecedores de pagamentos permanecem nos adapters internos, sem mudar esta API de consultas.

Decisão do produto, não inferência sobre concorrentes: integração básica só com token e dados;
cada POST novo consulta novamente. Header explícito opcional preserva compatibilidade com reenvios.

**Histórico de 16/10/2026 (header opcional nas duas APIs desde 18/10):** o identificador é automático, sem geração/cópia manual.
`ExemplosIntegracaoApi` publica código executável Node.js e PHP/Laravel em todas as APIs abertas
e no guia. Os templates em `resources/integracao/api/` guardam UUID/dados antes do POST, usam
o ID interno do pedido do ERP, preservam a chave após timeout e acompanham por GET ao receber
protocolo. Bloqueiam concorrência, dados alterados e repetição após a janela sem protocolo;
persistência privada por conta (banco com unicidade/trava em múltiplos servidores). Não mudam
o header obrigatório, a cobrança ou a janela do middleware. Webhook continua desligado.

Postman: o pre-request guarda chave/dados em variável de coleção e usa
[`pm.execution.skipRequest()`](https://learning.postman.com/docs/tests-and-scripts/write-scripts/postman-sandbox-reference/pm-execution/)
para impedir envio se os dados mudaram ou o prazo venceu. Testado com `pm` simulado, sem requisição real.

**O modelo de hoje não serve para API.** Medido em 2026-08-21:

`PesquisaPreviaPedido::chaveIdempotencia($userId, $documento, $uf, $referenciaTipo, $referenciaId)`
é uma **chave natural derivada no servidor**, sem componente de tempo. `PesquisaPreviaService::enfileirar`
devolve o pedido existente sempre que ela bate.

Como guarda de dinheiro dentro de um lote, é correto e já evitou cobrança dupla. Como contrato de
API, quebra: **o mesmo cliente nunca consegue repesquisar o mesmo alvo na mesma UF**, nem seis meses
depois. Uma prévia de agosto e uma de dezembro são pedidos legítimos e diferentes.

**O padrão — DECIDIDO em 2026-08-21, seguindo o de mercado:**

Referência histórica: [Stripe](https://docs.stripe.com/api/idempotent_requests). Desde18/10,
a decisão desta plataforma é nova consulta por POST sem header, conforme o contrato vigente acima.

- Sem header, cada POST é uma nova consulta. Chave **fornecida pelo cliente** é opcional
  para identificar reenvios do mesmo pedido, não para liberar outra consulta ao mesmo alvo.
- **Travas internas** por lote/pedido permanecem; header externo é opcional em todas as consultas.
- **Janela de 24 h somente com header explícito.** Mesma chave devolve a MESMA resposta, sem novo protocolo e sem
  nova cobrança. Fora dela, é pedido novo.
  ⚠️ A Stripe v1 usa 24 h; a **v2 subiu para 30 dias**. Ficamos em 24 h por ser o mais difundido —
  mas o número é config, não constante no código, para subir sem deploy.
- 🔴 **Guarda-se o resultado da primeira chamada INCLUSIVE quando ela falha**, e a repetição devolve
  a mesma falha. Guardar só o sucesso faz o cliente que recebeu `500` retentar e protocolar de novo
  — exatamente o cenário que a idempotência existe para impedir.
- Escopo `(conta, endpoint, chave)`. Chave de um cliente nunca alcança pedido de outro.
- **Mesma chave com payload diferente é `422`**, não pedido novo. Silenciosamente atender o payload
  novo sob a chave velha é como um bug de retry vira cobrança errada.
- Limite de **255 caracteres**.
- 🔴 **Dado sensível nunca é chave.** O caminho natural do cliente é usar o próprio CPF/CNPJ — e aí
  documento pessoal passa a viajar em header e a ficar em log de acesso, fora do controle dele e do
  nosso. A doc precisa dizer isso de forma explícita: UUID, não documento.
- A chave natural **continua existindo**, como última rede contra duplo débito — mas ganha dimensão
  de tempo, ou passa a incluir a `Idempotency-Key`.

**Como ficou no código:**

| Peça | Onde | O que garante |
|---|---|---|
| `ExigeIdempotencia` (`api.idempotencia`) | middleware | Entra só em endpoint que COBRA. Ausente/`>255`/CPF-CNPJ = `422` antes de qualquer efeito |
| `api_idempotencias` | migration | UNIQUE `(account_id, endpoint, chave)`. A linha nasce ANTES da execução, com `corpo` nulo — é esse estado que distingue "em voo" (`409` + `Retry-After`) de "já respondida" (replay) |
| `corpo` é **TEXTO**, não `jsonb` | migration | `jsonb` normaliza número (`0.0` vira `0`) e reordena chaves: o replay deixaria de ser byte a byte, e o cliente que compara as duas respostas veria diferença sem execução nenhuma |
| `Idempotent-Replayed: true` | cabeçalho | Sem ele, "cobrou de novo?" só se responde olhando o extrato |
| `api.idempotencia.janela_horas` | `config/api.php` | 24 h em config, não em constante — a Stripe v2 já usa 30 dias |

🔴 A resposta guardada inclui a **falha**, e o teste que prova isso conta execuções: "devolveu a
mesma resposta" não vale nada se o pedido rodou duas vezes por baixo.

### 3.3 Sem saldo, o pedido represa

`FonteProvedorComFila`: quando o NOSSO caixa na origem acaba, o pedido do cliente está correto e
mesmo assim não sai. Falhar seria mentir sobre de quem é o problema, e o cliente refaria — gastando
outra chamada que também falharia. Represa, avisa o cliente e avisa o admin.

## Fase 4 — Tempo

### 4.1 Síncrono com orçamento de tempo declarado

É o que a InfoSimples faz e o que o mercado espera: parâmetro `timeout` na requisição, teto de 600 s,
`605` quando estoura (`InfoSimplesProvider.php:36-45`). Não é conexão pendurada às cegas — é contrato
de tempo negociado por chamada.

- Teto do endpoint = o que a fonte declara em `limites().timeout_maximo_s`.
- `timeout` acima do teto é **clampado**, não recusado — e o valor efetivo volta na resposta.

### 4.2 Quando não cabe: `202` e protocolo

Fonte que implementa `FonteEsperaCurta` ou `FonteEntregaEmHorasUteis` não cabe em chamada síncrona.
A escolha **não é de estilo**: é o marcador que a fonte declara.

```
202 Accepted → { "protocolo": "…", "estado": "processando", "consultar_em": "/v1/consultas/{id}",
                 "intervalo_consulta_segundos": 10, "escada_polling_s": [10, 10, 30, 60] }
```

✅ **IMPLEMENTADO em 2026-08-28.** `POST` responde `202` com protocolo (= id do lote) e a escada de
polling. A recomendação explícita em `limites().intervalo_consulta_segundos` tem precedência;
sem ela, o primeiro degrau usa a latência medida da fonte. As três APIs ONR recomendam 10 s
no aceite e no acompanhamento. `GET /v1/consultas/{protocolo}`
(`ConsultaProtocoloController`) devolve `202` enquanto roda e o resultado quando fecha — **sem
cobrar e sem falar com origem nenhuma**: polling que reexecuta é polling que cobra duas vezes.

| Regra | Por quê |
|---|---|
| `data` traz só as chaves que a fonte DECLARA (`Fonte::fornece()`) | O lote pode carregar o cadastro grátis junto; devolver o payload inteiro entregaria dado que o cliente não pediu nem pagou |
| Escopo é CONFERIDO contra a fonte do lote, não derivado da URL | O protocolo é um número: sem isso, um token de outra consulta leria este resultado |
| Protocolo de outra conta responde `404`, igual a inexistente | Distinguir os dois conta a quem procura que o número existe em algum lugar |
| `billable: true` desde o `202` | O saldo cai na ACEITAÇÃO, como na tela. `false` agora e `true` depois faria o cliente somar a mesma consulta duas vezes |
| `612` (nada consta) é FATURADO | Procurar e não achar é trabalho feito. `erro_participante` (608/619/620) idem — a origem respondeu, recusando |
| **`EM_EMISSAO` responde `202`, nunca `200`** | A fonte de DUAS ETAPAS fecha o lote antes de entregar |
| Bloco terminal `INDISPONIVEL` responde `615`, `billable: false` | O pedido morreu na origem e o `estornar()` já devolveu o valor |

🔴 **O `202` do acompanhamento não é o mesmo do POST, e foi o que faltou até 2026-08-31.** O
acompanhamento olhava só o status do LOTE — e a certidão de inteiro teor **sempre** fecha o lote em
`EM_EMISSAO`, porque o cartório entrega ~4 h ÚTEIS depois (a visualização cai lá em timeout e no
pedido represado; a Pesquisa Prévia, no acompanhamento do ONR). Resultado: o estado "pago, pedido,
ainda não entregue" saía como `200` de sucesso, com o bloco sem documento nenhum. Cliente que para
de fazer polling no primeiro `200` — que é o que esta própria doc manda fazer — nunca receberia o
documento. E a certidão é a ÚNICA fonte sem rota de reconciliação (`matric/lista` não cobre
`certid/*`): perder o pedido é perder o documento **e** ~R$ 77 de emolumento.

Em 16/10/2026, por decisão do usuário, as três APIs ONR usam `intervalo_consulta_segundos = 10`
também em `EM_EMISSAO`, tanto no acompanhamento quanto no download ainda pendente. É checagem
do banco local, sem nova consulta à origem ou cobrança. `previsao_entrega_em` continua sendo o
prazo do cartório e não define esse intervalo. Para fontes sem recomendação explícita, permanece
o fallback pela previsão, com piso de 5 min e teto de 1 h.

- `GET /v1/consultas/{id}` para polling, e ele é **barato**: status vem no envelope, não paginando o
  resultado inteiro ([playbook §5.1](../rpa/playbook-rpa-novo.md) — 2.564 ms viraram 800 ms).
- Polling em escada, e a doc publica a escada. Intervalo fixo faz o cliente martelar ou esperar à toa.
- Webhook é opcional e **nunca** substitui o polling: cliente sem endereço público precisa integrar
  do mesmo jeito.

🔴 **Job de leitura PODE ter retry.** A regra do `tries = 1` é sobre o ato que **cobra**, não sobre o
job. Reimprimir comprovante de pedido já pago é leitura.

### 4.3 O documento não pode ser a URL da origem — ✅ IMPLEMENTADO em 2026-08-31

Fonte que entrega ARQUIVO (`FonteDocumentoEntrega`) tem um problema que fonte de dado não tem: **o
link da origem morre.** O RI Digital assina a URL do PDF com validade de 7 dias (medido em
2026-08-11, pedido `VM030132758`). Devolver aquela URL como entrega faz todo documento pago virar
link morto na semana seguinte — e na certidão de inteiro teor isso é ~R$ 77 de emolumento sem rota
de reconciliação para recuperar.

```
GET /v1/consultas/{protocolo}/documento     → o arquivo, autenticado pelo mesmo Bearer
```

| Regra | Por quê |
|---|---|
| `documento_url` na resposta aponta para NÓS | O motor já arquiva os bytes na entrega (`ComprovanteArquivador`); esta rota é a porta deles |
| `comprovante_arquivo` **nunca** vai na resposta | É o path do disco (`comprovantes/{user_id}/…`): não serve ao cliente e revela o id interno do dono |
| A URL da origem fica em `site_receipts[]` | Auditoria e conferência — nunca a entrega |
| **Não cobra** (`billable: false`) | Baixar de novo o que já foi pago é leitura de disco, não uma segunda consulta |
| Escopo CONFERIDO contra a fonte do lote | Mesma regra do acompanhamento: o protocolo é um número na URL |
| Sem arquivo local, responde o link da origem **com o aviso de expiração** | Acontece quando o documento estoura o teto de bytes do arquivador. Melhor que `404` nos 7 dias em que a URL ainda abre |

### 4.4 Webhook de conclusão — Em breve; desativado em 16/10/2026

**Decisão vigente do usuário:** manter desabilitado, inclusive durante testes. Configuração
versionada `api.webhook.ativo = false`; `WebhookApiService::ativo()` bloqueia também o ambiente de
testes. Gate antes do despacho e dentro de `EnviarWebhookApiJob::handle()` (protege jobs antigos),
na configuração e revelação do segredo (`503`). Tela e guia exibem **Em breve**, sem formulário.
Nenhum teste desta entrega habilita o recurso; HTTP simulado comprova ausência de envio.
O acompanhamento continua pelo protocolo. O contrato abaixo descreve a implementação dormente.

A certidão de inteiro teor leva **~4 h úteis**. Sem webhook, o cliente pergunta
`GET /v1/consultas/{protocolo}` a tarde inteira para descobrir algo que nós soubemos no instante em
que aconteceu — e com o rate limit em 60 req/min ele escolhe entre martelar a porta e demorar a saber.

```
POST <url do cliente>
X-OficialData-Timestamp: 2026-08-31T17:04:12-03:00
X-OficialData-Assinatura: <hmac_sha256(timestamp + "." + corpo, segredo)>

{ "evento": "consulta.concluida", "protocolo": "4711", "consulta": "certidao-inteiro-teor",
  "estado": "concluido", "preco": 96.83,
  "consultar_em": "https://…/v1/consultas/4711",
  "documento_em": "https://…/v1/consultas/4711/documento" }
```

| Regra | Por quê |
|---|---|
| **Não substitui o polling** — é opcional | Cliente sem endereço público (firewall, ERP local) precisa integrar do mesmo jeito. O `GET` continua sendo a fonte da verdade |
| O corpo **nunca** carrega o resultado | Aviso perdido se recupera com uma consulta; dado perdido, não. E resultado no corpo obriga o cliente a confiar no que chegou pela rede sem poder reconferir |
| A assinatura cobre **timestamp + corpo** | Assinar só o corpo deixa um POST válido capturado ser reenviado para sempre |
| O segredo é gravado **em claro** | Ao contrário do token (que é hash): não autentica ninguém contra nós — é a chave com que NÓS assinamos. Protegido por `$hidden` no model, para não vazar num `toArray()` |
| `https` **obrigatório** na URL | O corpo carrega protocolo e endereço de documento de um cliente |
| Só dispara para lote de **`origem = api`** | A mesma fonte é vendida na tela; sem isso o ERP do cliente reagiria a um clique que uma pessoa deu no navegador. É por isso que `consulta_lotes.origem` existe |
| 4xx (≠408/429) **não** retenta | URL errada é contrato, não indisponibilidade. Insistir não conserta e atrasa a fila |
| 5xx e timeout retentam em escada (10s → 60s → 5min → 10min) | O destino é servidor de terceiro: ele reinicia e faz deploy como o nosso |
| Falhar **nunca** derruba a consulta | Job próprio, despachado depois do fechamento. O cliente pagou pelo documento; o servidor dele estar fora não é falha nossa |

🔴 **São DOIS pontos de disparo, e esquecer o segundo esvazia a feature.** `FecharLoteService::fechar()`
cobre a consulta que acaba na hora; a fonte de duas etapas fecha o lote em `EM_EMISSAO` e só entrega
horas depois, então quem avisa lá é `CertidaoPedidoService::concluir()`. A certidão de inteiro teor —
justamente a que motivou o webhook — passa só pelo segundo.

Configuração: `/app/apis/tokens`, gateada por `isOwner()` + `AcessoApi` (assinatura Profissional+, trial vigente ou R$ 500 depositados),
como o token. O segredo aparece **uma vez**.

## Fase 5 — Limites — ✅ IMPLEMENTADA

`RateLimiter::for('api')` (`app/Providers/AppServiceProvider.php`) limita **por token**, não por
IP — dez clientes atrás do mesmo NAT dividiriam um balde só. O `429` sai pelo `RespostaApi` com
os cabeçalhos que o `ThrottleRequests` montou (`Retry-After`, `X-RateLimit-*`): `429` mudo deixa
o cliente sem saber quando repetir, e a única saída dele passa a ser martelar. O teto por origem
é publicado em `EspecificacaoApi::limites()` (`teto_hora`), medido, não estimado.

| Limite | Regra |
|---|---|
| **Rate limit por token** | `throttle:` nomeado, como já se faz em `/consulta`. Devolve `429` com `Retry-After` |
| **Teto por origem** | O real, medido. Mutex por conta serializa: ~50 pedidos/hora na Pesquisa Prévia. **Não é cota comercial, é física** |
| **Concorrência por conta** | Declarada. Paralelizar do lado do cliente não aumenta throughput — só enche fila |
| **Cooldown por (fonte, alvo)** | Já existe (300 s). Par que acabou de falhar não re-chama o provedor |

🔴 **O teto por origem é publicado.** Descobrir com cliente pagando é o pior momento. Ou se abre pool
de contas na origem, ou se declara prazo no contrato — e a decisão é anterior à primeira venda.

✅ **Decidido em 2026-09-01: prazo declarado.** A Pesquisa Prévia publica ~50 pedidos/hora por conta
em `limites.teto_hora`, e lote maior entra em fila em vez de ser recusado. O pool de contas fica
para quando o volume o exigir — a fila é chaveada pela conta, então é troca de variável de
ambiente, não de código. Racional completo e gatilho de revisão em [Decidida em
2026-09-01](#decidida-em-2026-09-01).

## Fase 6 — Erros

Catálogo 6xx de `config('consultas.codigos')`, publicado **com a regra de dinheiro junto** — que é o
que falta na doc de quem só publica a lista.

| Classe | Códigos | Estorna | Retenta |
|---|---|---|---|
| `sucesso` | 200 | — | — |
| `nao_encontrado` | 612 | não | não |
| `indeterminado` | 611 | não | não |
| `erro_participante` | 608, 619, 620 | **não** | sim |
| `retry` | 600, 605, 609, 610, 613, 614, 615, 618 | sim | sim |
| `fatal` | 601, 602, 603, 604, 606, 607, 617, 621, 622 | sim | não |

- **Permanentes** (602, 603) não entram em escada de retentativa: falha conclusiva na hora.
- Fonte que reinterpreta um código declara `FonteComDiagnostico`. O `620` do gov.br é "autorize o
  serviço"; o `620` da Receita é "não tenho dados sobre este imóvel". Mesmo número, consertos
  diferentes.
- 🔴 **Pré-condição faltando NOSSA é `fatal`, nunca `erro_participante`** — senão é defeito nosso
  cobrado do cliente.
- **Pedido de duas etapas que morre na origem é `615`** (classe `retry`, que estorna), com
  `billable: false`: é o que `CertidaoPedidoService::marcarBlocoComoFalho()` escreve quando o
  sweep desiste, e o `estornar()` roda junto. Enquanto isso saía como `200`, a resposta anunciava
  um documento que nunca existiria.

## Fase 7 — Observabilidade — ✅ IMPLEMENTADA em 2026-08-22

`RegistraChamadaApi` (`api.log`), primeiro middleware da pilha `/v1` — ele mede a chamada inteira.
Uma linha `API pública · chamada` por requisição, com `request_id`, `conta_id`, `token_id`,
`endpoint`, `code`, `billable`, `price`, `duracao_ms`, `alvo` (4 últimos dígitos) e `replay`.

🔴 Achado do dia, e caro se tivesse ido para produção: o `AutenticaTokenApi` **sobrescrevia** o
`request_id` que o log já criara (`attributes->set()` direto em vez de `RespostaApi::requestId()`).
A resposta saía com um número que não estava em log nenhum — o cliente citaria no chamado um id
inexistente, que é o oposto exato do que a Fase 7 existe para dar.

Sem isto, todo suporte vira "reproduz aí que eu olho".

- **`request_id` em toda resposta**, e ele é o que o cliente cita no chamado.
- Log por chamada com `conta`, `endpoint`, `code`, `billable`, `price`, `duracao_ms`.
  🔴 Documento pessoal **nunca** inteiro no log — CPF entra pelos 4 últimos, como já se faz em
  `InfoSimplesProvider`.
- **`duracao_ms` gravado desde a primeira chamada.** É o que hoje não existe, e é por isso que a doc
  publica "p95 não medido". Sem gravar, nunca haverá p95.
- Diagnóstico viaja JUNTO da falha: sem URL final e resposta da origem, "não ficou pronta" é
  indistinguível de rota errada, sessão recusada e layout novo.

## Fase 8 — Testes que o endpoint não sobe sem

✅ **Os oito estão escritos** (`tests/Feature/Api/`, 123 testes) — e contam LOTE e SALDO, não só
status HTTP: "respondeu 202" não prova nada sobre dinheiro.

| Teste | Por quê |
|---|---|
| Token ausente / escopo errado | 401 e 403 são contrato, não detalhe |
| Payload inválido | 422 **antes** de qualquer efeito — o teste prova que não cobrou |
| Mesma `Idempotency-Key` duas vezes | Uma cobrança, uma resposta |
| Mesma chave, payload diferente | 422, não pedido novo |
| Saldo insuficiente | Represa ou recusa, e **não** debita |
| Origem devolvendo cada classe 6xx | Estorno e retentativa conferidos por classe |
| `202` + polling até fechar | O caminho assíncrono inteiro |
| **Pelo motor** (`ProcessarConsultaJob::dispatchSync`) | 🔴 O lote 339 cobrou R$ 27,04 e não rodou porque o teste chamava o provider direto |

🔴 **Exercitar o provider direto não basta.** O buraco do lote 339 estava entre o catálogo e o job,
onde nenhum teste olhava: a fonte existia em `get()` — catálogo listava, precificava e cobrava — e
era invisível para `fontesDe()`, que o job itera.

## Fase 9 — Escala e disponibilidade — 🟡 PARCIAL (escrita em 2026-09-03, isolamento em 2026-10-14)

> ✅ **2026-10-14 — o integrador não atrasa mais quem usa a tela.** Entregues 9.3, 9.4 e 9.5, mais o
> teto de TRABALHO em andamento que o plano não previa:
>
> | Trava | Onde | Valor |
> |---|---|---|
> | Fila `api` + serviço `worker-api` (só `--queue=api`) | `ExecutarLoteAvulsoService` (`modo = api`), `docker-compose.yml` | 1 worker |
> | Teto de consultas EM ANDAMENTO (`pendente`/`processando`, `origem = api`) | `ExecutarConsultaController::recusaPorCarga` | 5 por conta, 15 no total, janela 120 min |
> | Balde por CONTA além do por token | `RateLimiter::for('api')` | 120/min por conta, 60/min por token |
> | `429` não fica gravado na `Idempotency-Key` | `ExigeIdempotencia::guardavel` | — |
> | Sonda da fila | `api:sonda-fila`, a cada 5 min | job parado > 10 min → e-mail + Telegram, 1×/h |
>
> Tudo em `config('api.fila' | 'api.em_voo' | 'api.rate_limit' | 'api.sonda')`, com env de mesmo
> nome. O teto conta TRABALHO, não requisição: a Pesquisa Prévia e a matrícula viram pedido no robô
> do ONR que a tela também usa (~50/hora por conta), e 5 em andamento por conta é ≤ ~6 min de robô na
> frente de quem clicou. **Continuam abertos:** 9.2 (Redis) e 9.6 (FPM) — com os tetos acima a API
> não chega perto de saturar FPM nem Postgres, e mexer no pool exige reiniciar o `app`, o que derruba
> a sessão gov.br do eproc —, 9.7 (deploy sem janela) e o alerta da 9.5 disparado em teste real.

As oito fases anteriores fazem **uma** chamada estar certa: autenticada, orçada, cobrada uma vez só,
protocolada, registrada. Esta fase é sobre a **milésima chamada da mesma hora** — e ela não herda
nada das outras oito. Um endpoint que responde `202` impecável em teste devolve `502` mudo quando o
pool de FPM satura, e nenhum dos 147 testes vê isso, porque teste não tem vizinho.

> ⚠️ **O retrato abaixo é de 2026-09-03.** O que segue é medição daquele dia em produção, com o
> critério de saída de cada item. Item sem critério mensurável não entra nesta fase — "melhorar
> performance" é o tipo de tarefa que nunca termina.

### O retrato de 2026-09-03

Tudo abaixo foi lido da produção, não estimado:

| Medida | Valor hoje | Onde |
|---|---|---|
| Chamadas de API que atravessaram a cadeia | **0** (de 176 lotes) | `consulta_lotes.origem = 'api'` |
| Fila | `QUEUE_CONNECTION=database` | Postgres, tabela `jobs` |
| Cache, locks e throttle | `CACHE_STORE=database` — 2.114 linhas | Postgres, tabela `cache` |
| Sessão | `SESSION_DRIVER=database` — 214 linhas | Postgres, tabela `sessions` |
| Redis | `REDIS_HOST=redis` **apontando para host que não existe** | Não há container Redis nesta stack |
| Workers | **3**, todos `--queue=rpa,telegram,default` | `docker-compose.yml` — **não existe fila `api`** |
| PHP-FPM | `pm.max_children = 50`, `request_terminate_timeout = 3600s` | `zz-custom-pool.conf` redefine o pool `[www]` |
| Custo por filho FPM | **~72 MB** (9 filhos vivos = 650 MB RSS) | `/proc`, medido |
| Máquina | 4 vCPU, 7,7 GB, **~2 GB disponíveis** | `free` |
| Postgres | `max_connections = 100`, 10 em uso | `pg_stat_activity` |
| Rate limit | 60/min **por token**, até 20 tokens por conta | `config/api.php`, `AppServiceProvider` |
| Healthcheck do serviço `app` | **nenhum** (o `rpa` e o `telegram` têm) | `docker-compose.yml` |

Três desses números, juntos, são o problema inteiro: **50 filhos × 72 MB ≈ 3,6 GB de teto de FPM,
numa máquina com 2 GB livres.** O pool está autorizado a pedir mais memória do que existe. Saturação
não vira fila nem `429` — vira OOM killer, que escolhe a vítima por RSS e mata o Postgres ou um
worker no meio de um ato pago. **O limite de admissão precisa vir de um número que caiba na
máquina; hoje ele não vem.**

### 9.1 Antes de escalar, atravessar UMA vez — ✅ 2026-10-14 (lote 945)

`consulta_lotes` com `origem = 'api'` está em **zero**. Nenhuma chamada paga percorreu porta → job →
origem → débito → documento em produção. Otimizar vazão de um caminho que nunca entregou é otimizar
uma hipótese: o primeiro gargalo real pode não estar em nada desta lista.

🔴 **Esta é a única fase 9 que tem ordem obrigatória.** Os outros itens podem ir em qualquer
sequência; este vem primeiro.

**Critério de saída:** um lote `origem = 'api'` fechado em produção, com débito conferido no extrato
da conta, protocolo respondido pelo `GET /v1/consultas/{protocolo}` e documento baixado pelo
endpoint de documento — não pela URL da origem.

### 9.2 Tirar cache, locks e fila do Postgres

Cada chamada `/v1/*` hoje bate no Postgres **antes** de fazer qualquer trabalho: o `throttle:api`
lê e escreve a tabela `cache`, a idempotência lê e escreve, a sessão não é usada na API mas divide o
mesmo banco com a tela, e os 3 workers fazem polling na `jobs` com `FOR UPDATE SKIP LOCKED`. É o
mesmo Postgres que guarda lote, saldo e extrato — ou seja, **o throttle disputa lock com o
débito**.

Em volume baixo passa (10 conexões de 100). O que quebra a conta é o crescimento simultâneo: mais
FPM = mais conexões (uma por processo), mais chamadas = mais escrita em `cache`, e a tabela `cache`
já tem 2.114 linhas sem que a API tenha atendido ninguém.

`REDIS_HOST=redis` já está no ambiente e **não resolve para nada** — a variável foi herdada, não
provisionada. Subir Redis nesta stack é serviço novo no compose, não troca de `.env`.

⚠️ Ordem importa dentro do item: `cache` e `locks` primeiro (ganho imediato, risco baixo, perder
cache não perde dinheiro), `queue` depois e sozinha — job em voo durante a troca de driver fica
órfão nos dois lados. Fila migra com a `jobs` **vazia**, em janela declarada.

**Critério de saída:** `cache`, `cache_locks` e `queue` em Redis; a tabela `cache` do Postgres para
de crescer; conexões em pico abaixo de 60 de 100; e um `redis-cli ping` no healthcheck do serviço,
porque cache indisponível com driver Redis é `500` em toda chamada, não degradação.

### 9.3 Fila `api` própria, com worker próprio — ✅ 2026-10-14

Os 3 workers consomem `rpa,telegram,default`, nessa ordem de prioridade. Um lote de Due Diligence da
tela ocupa a `default` por minutos (~3 min por alvo, pelo próprio comentário do compose). O pedido
de um cliente que **pagou por API** entra na mesma fila desse lote, atrás dele, e o `202` já
prometeu uma escada de polling que começa na latência medida da fonte.

🔴 **Fila nova exige nomear a fila no `queue:work`** — a armadilha já documentada no compose: sem
`--queue=api,...`, os jobs de API ficam parados para sempre e o cliente faz polling em cima de um
protocolo que ninguém vai processar. O sintoma é indistinguível de origem lenta.

O worker de API é **separado**, não só uma fila a mais na lista dos 3 existentes: worker
compartilhado com `rpa` herda o serial por conta do RPA (`WithoutOverlapping("rpa:conta:{id}")`) sem
herdar o motivo dele.

**Critério de saída:** fila `api` existindo, com worker dedicado no compose; e a métrica que prova
o ponto — **idade do job mais velho na fila `api`**, publicada, com p95 abaixo do primeiro degrau da
escada de polling que o `202` promete. Escada que promete 72 s numa fila que espera 300 s é contrato
quebrado sem nenhum erro aparecer.

### 9.4 O balde tem que ser da CONTA, não só do token — ✅ 2026-10-14 (cota diária segue aberta)

`RateLimiter::for('api')` limita 60/min chaveado em `api-token:{id}`. Uma conta emite até 20 tokens
(`API_TOKENS_MAXIMO_POR_CONTA`). **1.200 requisições/min por conta**, dentro das regras, sem burlar
nada — e o cliente que fizer isso não está atacando: está paralelizando, que é exatamente o que a
doc de qualquer API ensina a fazer quando o retorno demora.

O balde por token continua existindo (é o que isola um token vazado ou um script bobo de um
cliente). O que falta é o balde de cima:

- **por conta**, por minuto — o teto real que a infra aguenta;
- **cota diária por conta**, que é outra coisa: protege o saldo e a origem, não a CPU. Origem com
  teto físico (Pesquisa Prévia, ~50 pedidos/hora por conta ONR) já publica `teto_hora`, mas ele hoje
  é número na doc, não trava no caminho.

**Critério de saída:** dois tokens da MESMA conta dividindo um balde só, provado por teste; `429`
com `Retry-After` (o `RespostaApi` já monta); e a cota diária respondendo com código do catálogo,
não com status HTTP inventado.

### 9.5 Sonda antes de trava — 🟡 sonda no ar em 2026-10-14; falta o alerta em teste real

Existe log por chamada (`api.log`, com `duracao_ms`) e p50/p95 medido depois do fato
(`LatenciaFonteService`, janela de 30 dias, mínimo de 20 amostras). Não existe nada que diga **agora**
que a fila cresceu, que a origem parou de responder ou que o worker morreu. O `failed_jobs` está em
zero, e ninguém é avisado quando deixar de estar.

O mínimo, e é pouco código: profundidade da fila `api`, idade do job mais velho, taxa de `429`, taxa
de código `fatal` por fonte, e worker vivo. Alerta por e-mail já tem caminho pronto na telemetria da
VPS.

🔴 **Sonda vem ANTES de disjuntor.** Breaker sem alguém autorizado a atravessar vira trava
permanente: a fonte cai, o breaker abre, e nada mais bate na porta para descobrir que a origem
voltou. Se a Fase 9 ganhar breaker por origem, ele nasce com sonda periódica e com o critério de
fechamento escrito junto.

**Critério de saída:** um alerta que dispara em teste real (derrubar o worker em janela combinada e
receber o e-mail), não um painel que alguém precisa lembrar de abrir.

### 9.6 Saturar tem que virar `429`, nunca OOM

É o número do retrato: FPM autorizado a 3,6 GB numa máquina com 2 GB livres, e
`request_terminate_timeout = 3600s` — herdado do processamento de SPED — significa que um request
pendurado segura um filho por **uma hora**.

A invariante nº 1 (a porta nunca fala com a origem) é o que impede isso de acontecer todo dia: como
o controller só valida, orça e enfileira, nenhuma chamada `/v1/*` deveria durar mais que centenas de
milissegundos. Mas a invariante é uma promessa do código; o pool é a rede embaixo dela, e essa rede
hoje está furada.

- `pm.max_children` derivado da RAM livre e do RSS medido (~72 MB), não do valor que veio do SPED;
- `request_terminate_timeout` **curto na porta da API**. O caminho longo do SPED é outro pool ou
  outro caminho — 3600 s vale para o upload de arquivo fiscal, nunca para `POST /v1/consultas`;
- e o teto de admissão declarado: chegando acima dele, `429` com `Retry-After`, que é resposta, em
  vez de `502` do Traefik, que é ausência de resposta.

**Critério de saída:** teste de carga simples (o dobro do teto declarado, por 60 s) que termine com
`429`/`503` **e o Postgres, os workers e o app todos vivos** ao final. Nenhum OOM no `dmesg`.

### 9.7 Publicar sem janela de queda

Hoje: um container `app`, sem healthcheck no compose (o `rpa` e o `telegram` têm), e o deploy custa
~15–20 s de `502` medidos. Com cliente de API integrado, esses 20 s não são "o site piscou": são
pedidos pagos perdidos no meio, e o retry deles é o cenário que a idempotência existe para segurar —
o que só funciona se o cliente mandou a chave.

Também é aqui que mora a armadilha que já custou **3 dias de `500` em produção**: `bootstrap/app.php`
é bind de ARQUIVO, `route:cache` e `config:cache` são por container, e o worker roda com
`validate_timestamps=Off`. **Commitar não é publicar.** O smoke de deploy da API é `curl` esperando
`401`, nunca `route:list`.

**Critério de saída:** healthcheck no serviço `app` (rota barata, que não toque no banco), Traefik
tirando o container do balanceamento antes da troca, e um deploy conferido com `curl` em laço:
zero `502` na janela. Segunda réplica do `app` só depois do 9.6 — replicar um pool que não cabe na
RAM é dobrar o problema.

### O que NÃO fazer nesta fase

| Não | Por quê |
|---|---|
| Subir `pm.max_children` para "aguentar mais" | O teto já é maior que a RAM. Subir troca `429` por OOM |
| Comprar segunda conta no ONR agora | Decisão de 2026-09-01: prazo declarado, não pool. O gatilho é lote acima de ~50 alvos/hora ou fila passando de 1 h em dia útil |
| Breaker por origem sem sonda | Vira trava permanente: ninguém bate na porta para descobrir que a origem voltou |
| Retentar do lado do servidor para "melhorar disponibilidade" | Retry em endpoint que cobra é bug de dinheiro. A classe `retry` do catálogo 6xx já diz quem retenta |
| Medir vazão em `dispatchSync` ou em teste | Fila, throttle e mutex são justamente o que o teste não tem. Número de carga sai de produção |
| Abrir `integravel()` das 13 specs restantes antes do 9.1 | Cada `integravel()` é uma porta que cobra. Abrir 13 antes de UMA atravessar é multiplicar um caminho não exercido |

## Fila, não recusa; chave com tudo o que muda o resultado (07/12/2026)

Lição do caso Caio (conta 681): pesquisa prévia de BA, SE, SP e RJ do mesmo CNPJ pela API; a BA
saiu e as outras três voltaram como erro. Duas falhas do mesmo tipo, e as duas viram regra:

1. **Toda trava de duplicidade ou reaproveitamento usa TODOS os parâmetros que mudam o resultado.**
   A da pesquisa prévia comparava só o documento e a 1ª UF barrava as outras por 5 dias. Antes de
   criar uma chave (idempotência local, reuso de certidão, "já existe pedido", cache), listar os
   parâmetros da spec que mudam a resposta (UF, município, comarca, cartório, matrícula, grau, tipo,
   período) e pôr cada um na chave. Teste obrigatório: **mesmo documento, parâmetro diferente, não
   colide**; e o mesmo parâmetro colide. Reuso de certidão vigente só aceita fonte federal sem
   parâmetro territorial (`CertidaoVigenteReuso::territorial`).
2. **Recurso ocupado é fila, não erro.** Pedido que só espera a vez (robô de uma vaga, sessão única
   por conta) espera: nó que recusa com `*_OCUPADO` antes de agir é repetido pelo `RpaClient`
   (`CODIGOS_OCUPADO`, guarda em `RpaClientTest` que varre `docker/`); pedido da pesquisa prévia que
   espera a vez na fila do ONR vira acompanhamento, não devolução aos 180 s (`na_fila`). Teto que
   devolve erro só existe com decisão escrita do Felipe e publicado na doc da API.

## Checklist de um endpoint novo

**Porta**
- [ ] Sanctum com escopo POR FONTE; token da conta, não do usuário
- [ ] Fonte sensível fora do escopo emissível (ausência de rota, não gate)
- [ ] `v1` no caminho **e** `header.api_version` na resposta
- [ ] Validação na ordem da §1.3, com orçamento antes do efeito

**Envelope**
- [ ] Campos exatos da §2; `data` sempre lista
- [ ] Campos da fonte na RAIZ de `data[0]`, como `camposResposta()` publica — a chave interna da
      fonte não é contrato de ninguém
- [ ] `header.billable` e `header.price` em toda resposta, falha inclusive
- [ ] Nenhum nome de envelope reusado dentro de `data`
- [ ] `site_receipts` nos dois desfechos

**Dinheiro**
- [ ] `POST /v1/orcamento` responde sem executar
- [x] `Idempotency-Key` opcional; sem header, nova consulta por POST. Com header, janela de 24 h em config e escopo `(conta, endpoint, chave)`
- [ ] Resposta da primeira chamada guardada **inclusive em falha**, e reproduzida
- [ ] Mesma chave + payload diferente = 422; chave acima de 255 chars = 422
- [ ] A doc diz, com todas as letras, que a chave é UUID e **nunca** CPF/CNPJ
- [ ] `tries = 1` no que protocola; criar ≠ pagar
- [ ] Sem saldo represa, não falha

**Tempo**
- [x] ~~`timeout` aceito e clampado no teto da fonte~~ — **não se aplica à cadeia atual**: nenhuma
      fonte vendida responde síncrono, então toda chamada sai `202`. Publicar um `timeout` que o
      endpoint não lê é contrato falso, e a Pesquisa Prévia publicou um até 2026-08-31
- [ ] `202` + protocolo quando a fonte declara marcador de espera
- [ ] Polling barato (status no envelope) e escada publicada

**Limites**
- [ ] Rate limit por token, `429` com `Retry-After`
- [ ] Teto real por origem **publicado**, não escondido

**Erros e observabilidade**
- [ ] Só códigos do catálogo 6xx
- [ ] Pré-condição nossa é `fatal`
- [ ] `request_id` na resposta; `duracao_ms` no log; documento pessoal truncado

**Testes**
- [ ] Os oito da Fase 8, e o do motor não é opcional
- [ ] Trava de duplicidade/reuso: mesmo documento com parâmetro diferente não colide (§ Fila, não recusa)
- [ ] Dois pedidos juntos do mesmo recurso: o segundo espera a vez, não volta erro

## O que NÃO fazer

| Não | Porque já deu errado, ou porque quebra o contrato |
|---|---|
| Inventar código de erro por endpoint | O catálogo é único; código novo é cliente com `switch` incompleto |
| Usar status HTTP para resultado de negócio | `404` de rota e "nada consta" viram a mesma coisa no cliente |
| `data` como objeto quando há um item | Quebra no dia do segundo item |
| Retry automático em endpoint que cobra | Bug de dinheiro, e o do cliente você não controla |
| Publicar latência não medida | SLA que ninguém verificou |
| Expor fonte que depende de sessão humana | Vender indisponibilidade — a Pesquisa Prévia depende de cola humana a cada 4 h até o certificado A1 |
| Chamar a origem no ciclo do request | Timeout de FPM deixa pedido órfão pago |
| Aceitar CPF/CNPJ como `Idempotency-Key` | Documento pessoal em header e em log de acesso, fora do controle dos dois lados |
| Guardar só o sucesso na idempotência | Cliente que tomou `500` retenta e protocola de novo — o cenário que ela existe para impedir |

## Decisões pendentes — bloqueiam o primeiro endpoint

### Decididas em 2026-08-21

| Decisão | O que ficou | Padrão de mercado? |
|---|---|---|
| Autenticação | `Authorization: Bearer` + **escopo por fonte**; Sanctum como implementação | **O contrato sim** (RFC 6750, Stripe restricted keys, GitHub fine-grained PAT). Sanctum é pacote, não padrão |
| Formato do endpoint | **Um por fonte** (`/v1/consultas/{slug}`) | Sim, no nicho: é o que a InfoSimples faz |
| Janela da idempotência | **24 h**, em config | Sim — Stripe v1. (v2 já usa 30 dias) |

### Decidida em 2026-08-22

**Preço de API = preço da tela, a MESMA escada por plano.** Consulta por API custa R$ 1,00 e desce
com o tier do assinante — Equipe R$ 0,80 · Escritório R$ 0,60 · Corporativo R$ 0,40 —, resolvido por
`PrecoAvulsaInfosimplesResolver` via `CatalogoFontesAvulsas::precificar()`, exatamente como o
carrinho de `/app/consultas`. Uma tabela de preço só para API divergiria da tela na primeira
promoção, e o cliente que usa os dois canais veria dois valores para a mesma consulta.

⚠️ **Fonte de repasse não entra nessa escada** (`FontePrecoDinamico`): o preço dela é emolumento do
cartório + margem do tier (`MargemOnrResolver`), e a Pesquisa Prévia varia de R$ 7,62 a R$ 122,39.
Vender a R$ 1,00 seria vender abaixo do custo — quem decide a elegibilidade é
`CatalogoFontesAvulsas::elegivelPrecoFixoPlano()`, e não o endpoint.

### Decidida em 2026-09-01

**Prazo declarado, não pool de contas** (Felipe). A Pesquisa Prévia processa ~50 pedidos/hora POR
CONTA, e o número é publicado — `limites.teto_hora`, visível no orçamento e no card, antes de
qualquer contrato. Lote maior entra em fila e é atendido em ordem; ninguém é recusado.

O teto é **físico, não comercial**: a sessão do portal do ONR é única por conta (é um navegador
logado), então dois pedidos simultâneos na mesma conta sobrescrevem o cookie um do outro **no meio
de um ato PAGO**. Daí a fila serial — `WithoutOverlapping("rpa:conta:{conta}")` no
`ProcessarPesquisaPreviaRpaJob`, mais o mutex do container. 3600 s ÷ 72 s medidos ≈ 50.

⚠️ **Só a Pesquisa Prévia tem esse teto.** As duas do RI Digital falam com a InfoSimples, não com o
nosso RPA: `teto_hora` delas é `null`, e o limite lá é o throttle do provedor.

**Por que não o pool agora**, sendo que ele é o caminho "melhor": comprar conta no ONR é cadastro
PJ novo + um segundo saldo pré-pago para administrar, e hoje o volume é ZERO — 50/hora são 1.200
por dia. A decisão é **reversível a custo de uma variável de ambiente**: a fila é chaveada pela
conta (`rpa.onr.conta`, `RPA_ONR_CONTA`), então somar contas vira paralelismo real **sem tocar em
código**. Gastar cadastro e caixa agora seria pagar por capacidade que ninguém pediu.

🔴 **O gatilho de revisão é o único número que importa aqui:** parceiro que declare lote acima de
~50 alvos/hora, ou fila do ONR passando de 1 h de espera em dia útil. Aí o pool deixa de ser
otimização e vira o caminho — e a mudança é `RPA_ONR_CONTA` mais a credencial nova.

### Ainda abertas

Nenhuma. As decisões que bloqueavam a primeira venda estão fechadas — o que falta para vender é
**exercício**, não decisão: nenhuma chamada real percorreu a cadeia em produção
(`consulta_lotes.origem = 'api'` = 0 em 2026-09-01), e o caminho que os consertos de 2026-08-31
tocaram é justamente o que só a origem real exercita.

## Log

- **2026-12-07 (fila, não recusa)** — trava da pesquisa prévia passou a olhar a UF (PR #228, provado
  pago em SP/ES/RR); robôs que recusam por ocupado passam a ser esperados no `RpaClient`; reuso de
  certidão recusa fonte territorial. Regra na seção "Fila, não recusa".

- **2026-11-11 (a primeira API com várias fontes)** — `POST /v1/consultas/busca-processual-nacional`:
  `chaveFonte() = null` + `EspecificacaoMultiFonte`, controllers próprios (o laço genérico pula a
  spec), lote marcado em `resultado_resumo.api_slug` e lido por `ApiDoLote` no acompanhamento, no
  documento, no consumo, no portal e no webhook — a dedução por fonte projetaria o lote como a API
  de um tribunal. Só admin até a medição. [Desenho](busca-processual-nacional.md).
- **2026-10-29 (o campo exigido que a tabela não publicava)** — `POST /v1/consultas/pesquisa-previa-bens`
  de cliente real (conta 101) com `imovel_finalidade: 2` correto levou `422` em 40 ms: o CPF era novo
  no cadastro da conta, e o passo **2b** desta tabela (`cadastrar PF exige finalidade`) nunca apareceu
  na tabela de parâmetros da spec — só em `notas()`. O orçamento do mesmo payload respondeu `200` um
  segundo antes, então o pedido parecia aceito. Nada cobrado. Conserto: `finalidade` publicada em
  `pesquisa-previa-bens`, `visualizacao-matricula`, `certidao-inteiro-teor` e `processos-tjgo` —
  as 6 APIs abertas a cliente agora a publicam (as 2 do CAR já publicavam), `obrigatorio = false`
  com a condição na `descricao`, como no `nome`. 🔴 **Regra que fica: gate de entrada que recusa
  `422` tem de ter parâmetro na tabela da spec.** Nota explicativa não é contrato — quem escreve
  cliente lê a tabela, e o OpenAPI é gerado dela. Vale para todo passo da §2 que leia campo do corpo.

- **2026-10-14 (isolamento da API e a 1ª matrícula pela API)** — Fila `api` + `worker-api`, teto de
  consultas em andamento (5/conta, 15 total), balde de 120/min por conta, `429` fora da idempotência
  e sonda `api:sonda-fila`; acesso por depósito pago ≥ R$ 500 (`api.deposito_minimo`) ao lado da
  assinatura. A primeira visualização de matrícula pela API (lote 944) revelou dois defeitos de
  produção, corrigidos no mesmo dia: a fonte própria chamava `finalidadeDe()` **privado** da mãe —
  `Error` em toda execução desde 2026-10-09, para a tela também — e exceção NOSSA numa fonte paga não
  entrava em estorno (`consultarFonte()` devolve `null`); de quebra, o carimbo INDISPONÍVEL + estorno
  da fonte fora do ar voltou a valer para lote à la carte (o guard perguntava `somenteFontes`, que
  todo lote avulso preenche, em vez de `retesteDePendencia`). E o acompanhamento e o download liam
  só a chave VENDIDA, mas o robô próprio grava sob a da DIRETA: pedido protocolado saía `612` "nada
  consta" faturado (lote 945). `App\Support\Api\ChavesDaFonte` lê a vendida e cai na direta. Prova
  paga ✅ (9.1): lote 945, matrícula 85.890 do 3º RI de Juiz de Fora/MG, emolumento R$ 9,81 no
  ledger, protocolo `VM031313300`, `200` no `GET /v1/consultas/945` e PDF baixado pelo
  `/documento`. 27 testes da API + 4 do motor.

- **2026-09-03 (a finalidade não chegava ao cartório)** — A Pesquisa Prévia publicava `finalidade`
  como *integer* (`1`/`2`/`3`, declaração AO CARTÓRIO), mas `finalidade` já é **nome próprio** do
  `ExecutarConsultaController`: a declaração de LGPD do cadastro de pessoa física, um texto de 10+
  caracteres. Duas consequências, as duas em produção: o exemplo publicado pela própria doc morria
  em `422` (*"The finalidade field must be a string"*), e enviado como texto o valor era lido como
  LGPD — `CamposDeAlvo::PROPRIOS` o exclui do alvo, a fonte não o lia e
  `pesquisa_previa_pedidos.finalidade` caía no `default(2)`. Quem declarasse `1` (avaliação de
  crédito) ou `3` (é o titular) tinha a declaração trocada em silêncio no ato pago.
  **É o mesmo defeito do `imovel_finalidade` corrigido em 2026-08-31 nas duas do RI Digital** — esta
  fonte ficou de fora porque o nome colidia, e a colisão escondia o sintoma. Corrigido no mesmo
  desenho: a spec publica `imovel_finalidade`, `PesquisaPreviaBensFonte::params()` normaliza
  (fora de 1..3 cai no padrão, e o `3` **só passa explícito** — o sistema não afirma titularidade
  em nome do cliente) e `RpaOnrProvider` passa o valor ao `PesquisaPreviaConsulta`, que é quem
  escreve a linha do pedido. 3 testes novos em `tests/Feature/Rpa/PesquisaPreviaFonteTest.php`,
  um deles comparando a lista publicada pela spec com a que o `CamposDeAlvo` aceita — a divergência
  que nenhum teste via porque nenhum comparava as duas listas.
  ⚠️ Renomear parâmetro publicado seria quebra de contrato (`V2`), mas aqui não há o que quebrar:
  `consulta_lotes.origem = 'api'` está em zero e o nome antigo **nunca funcionou** em nenhuma das
  duas formas. Depois do primeiro cliente, o mesmo conserto custaria uma versão nova.

- **2026-09-03 (Fase 9 escrita)** — A frente de escala virou seção, com o retrato da produção
  medido no dia e critério de saída por item: `origem='api'` em zero de 176 lotes, `QUEUE`/`CACHE`/
  `SESSION` todos em `database` (o `REDIS_HOST=redis` do ambiente aponta para host que não existe),
  3 workers sem fila `api`, balde de 60/min por token × até 20 tokens por conta = 1.200/min por
  conta, `pm.max_children=50` × ~72 MB medidos por filho ≈ 3,6 GB numa máquina com ~2 GB livres,
  `request_terminate_timeout=3600s` herdado do SPED, e nenhum healthcheck no serviço `app`. Nada
  implementado — a ordem obrigatória é §9.1 (atravessar a cadeia uma vez) antes de qualquer
  otimização, porque o primeiro gargalo real pode não estar em nada desta lista.

- **2026-09-01 (API é benefício de assinatura)** — Emissão, gestão e uso de tokens passaram a
  exigir assinatura ativa Essencial ou superior. `api_tokens=false` no Gratuito e `true` nos cinco
  tiers pagos; `EntitlementService::can()` mantém trial fora. A defesa está nas quatro superfícies:
  serviço emissor, controller de token/webhook/revogação, navegação e middleware `api.token`.
  Cancelamento/downgrade não apaga credencial do cliente: ela fica dormente e toda rota `/v1/*`
  responde `403` sem cobrança até regularização.

- **2026-09-01 (a última decisão que bloqueava a venda)** — **Prazo declarado, não pool de contas.**
  A Pesquisa Prévia roda ~50 pedidos/hora por conta porque a sessão do portal do ONR é única e o
  job serializa por ela; o número já saía em `limites.teto_hora`, mas era observação técnica sem
  promessa junto. Agora é promessa: nota própria na spec dizendo que lote maior entra em FILA e não
  é recusado, que cada pedido responde `202` na hora, e que ampliar capacidade é operacional nosso
  e não muda uma linha da integração do cliente. O pool fica para quando o volume exigir — a fila é
  chaveada pela conta (`RPA_ONR_CONTA`), então é variável de ambiente, não código, e comprar
  cadastro PJ + segundo saldo pré-pago agora seria pagar capacidade que ninguém pediu (volume de
  hoje: zero). Gatilho de revisão registrado: parceiro acima de ~50 alvos/hora, ou fila passando de
  1 h em dia útil.
  ⚠️ **Só a Pesquisa Prévia tem teto.** As duas do RI Digital vão pela InfoSimples, e `teto_hora`
  delas é `null` — o limite lá é o throttle do provedor, não a nossa sessão.

- **2026-08-31 (o contrato publicado virou o contrato entregue)** — Seis divergências entre a doc e
  o endpoint, achadas conferindo `camposResposta()` e `parametros()` das specs contra a resposta
  real. Duas travavam integração de verdade:
  🔴 **`EM_EMISSAO` saía como `200`.** O acompanhamento olhava só o status do LOTE, e a certidão de
  inteiro teor **sempre** fecha o lote em `EM_EMISSAO` — o cartório entrega ~4 h ÚTEIS depois. O
  estado "pago, protocolado, ainda não entregue" chegava ao cliente como sucesso, com o bloco sem
  documento nenhum; quem para de fazer polling no primeiro `200`, que é o que esta doc manda,
  nunca receberia o que pagou. Agora é `202` com `numero_pedido`, `previsao_entrega_em` e escada de
  polling em horas. O terminal `INDISPONIVEL` (pedido morto, já estornado) virou `615` com
  `billable: false` — antes anunciava documento que nunca existiria.
  🔴 **`data[0]` estava um nível fundo** (§2.1): as 16 specs publicam os campos na raiz e a resposta
  os aninhava sob a chave interna da fonte. Quem escreveu o cliente pela doc lia `null` em tudo.
  Achatado, com guarda de colisão e de fonte multi-chave.
  ⚠️ **A Pesquisa Prévia publicava dois parâmetros que não existiam:** `idempotency_key` no CORPO
  (o middleware lê o cabeçalho `Idempotency-Key` desde sempre — quem seguia a spec tomava `422`) e
  um `timeout` de resposta síncrona que o endpoint nunca leu, com `exemploResposta()` mostrando um
  `200` que nenhuma chamada produz. Os dois saíram; o exemplo virou o `202` real.
  ⚠️ **O orçamento montava um alvo menor que o da execução.** `camposDeAlvoDaSpec()` só existia no
  controller que cobra, então o parâmetro OPCIONAL publicado pela spec (o `imovel_finalidade` das
  duas do RI Digital) chegava ao executar e sumia no orçar. Virou `App\Support\Api\CamposDeAlvo`,
  fonte única dos dois — orçar num formato próprio é orçar outra coisa. 6 testes novos (123).
  ✅ Conferido no código, não na doc: Fase 5 já estava implementada (rate limit por token com
  `Retry-After` em `AppServiceProvider`, teto por origem em `limites()`), e o README do diretório
  ainda avisava que `/v1/*` não respondia em produção — responde, `curl` devolve `401`.

- **2026-08-31 (só API com endpoint recebe token)** — O catálogo devolvia as 16 specs e a tela só
  avisava, em letra pequena, que a API em construção "ainda não tem endpoint para chamar". O
  resultado era um token que autentica, passa no escopo e recebe `404` na primeira consulta — um
  defeito que só aparece depois de o cliente escrever o cliente HTTP dele. Agora `emissiveis()`
  marca `disponivel` (de `integravel()`), `chavesEmissiveis()` filtra por ele, e a mensagem de erro
  separa "ainda não abriu" de "não existe" — são ações diferentes para quem lê. O card CONTINUA na
  lista, desabilitado: é ele que anuncia o que vem. ⚠️ Token JÁ emitido segue válido (revogar
  credencial de cliente por regra nova quebraria integração alheia sem aviso), e por isso a defesa
  da ROTA continua testada. A Pesquisa Prévia virou `beta`: ficou `em-construcao` só porque `/v1/*`
  respondia 500 em produção, o que deixou de ser verdade hoje.
  🔴 **Layout: `lg:grid` não existia no CSS servido.** Tailwind v4 compila só a classe que encontra,
  e a que nunca foi usada não vira regra — o bloco continuava empilhado, sem erro nenhum. Conferir
  com `grep` no CSS servido antes de confiar numa classe inédita, ou rodar `npm run build`.
- **2026-08-31 (aba "API e consumo" em Minha conta)** — A tela de credenciais virou a 6ª aba de
  `/app/perfil` (`AbasConta` + `PaletteRegistry`, mesmo gate `isOwner()` do controller) e ganhou o
  **extrato da integração**: consultas, cobrado, estornado, líquido, quebra por API e as 10 últimas
  chamadas com protocolo. 🔴 O total é LÍQUIDO — `creditos_cobrados` é o débito da aceitação e fonte
  que falha é estornada no fechamento; mostrar só o bruto deixaria a tela acima do extrato de saldo,
  e o cliente estaria certo ao reclamar. Só conta lote `origem = api`: o consumo geral tem a sua
  tela em "Consumo e faixa". ⚠️ A URI seguiu em `/app/apis/tokens`, fora do prefixo `/app/perfil` —
  o endereço já existia, está no Ctrl+K e pode estar em favorito de integrador; a aba é NAVEGAÇÃO,
  não rota. 7 testes.
- **2026-08-31 (certificado A1 e latência medida)** — A credencial do RI Digital passou a aceitar
  `pkcs12_cert`/`pkcs12_pass` (conta PJ), com o trait virando fonte única: o `RiDigitalExecutor`
  tinha uma CÓPIA da montagem, e ela sobreviveria até o dia em que a fila de represados entrasse por
  e-mail e senha com as vendas entrando por certificado. O probe `consulta:probe-registradores-conta`
  passou a validar a credencial REAL em vez de uma montada à mão — probe que testa outro caminho
  aprova o que a produção não percorre. `limites()` deixou de ser `null` fixo e passa a publicar
  percentil medido. 11 testes novos.
  ⚠️ Conferido no código: o alerta de caixa baixo (`provedores:verificar-saldo`) **já existia** e não
  depende do `info-conta` — `SaldoProvedorService` lê o portal por RPA e cai no derivado. A conta
  corporativa custa a conferência de R$ 0,20, não o monitoramento.
  🔴 Dois bugs do operador `+` em array no mesmo dia (`parent::limites() + [...]` e
  `$vazio + ['amostras' => …]`): ele **não sobrescreve chave existente**, então o valor novo era
  descartado em silêncio — o `timeout_maximo_s` das duas do cartório saía `null` e a contagem de
  amostras saía sempre zero. Em array com as MESMAS chaves, `array_merge`.
- **2026-08-31 (webhook de conclusão)** — §4.4 no ar: `EnviarWebhookApiJob` (HMAC sobre
  timestamp+corpo, escada de retry, 4xx não retenta), `WebhookApiService` e configuração em
  `/app/apis/tokens`. Nasceram `accounts.webhook_url`/`webhook_segredo` e **`consulta_lotes.origem`**
  — sem esta última não havia como distinguir lote de API de lote da tela, e o ERP do cliente
  reagiria a um clique dado no navegador. 8 testes. O selo `Breve` do item APIs saiu da sidebar: com
  três endpoints cobrando, ele desmentia a própria porta.
- **2026-08-31 (as três do registro de imóveis, e o 500 de 3 dias)** — Publicadas
  `visualizacao-matricula` e `certidao-inteiro-teor`, que com a Pesquisa Prévia fecham a cadeia do
  imóvel: achar pelo CPF/CNPJ → ler a matrícula → certidão com fé pública. Nova rota
  `GET /v1/consultas/{protocolo}/documento` (§4.3). 75 testes.
  🔴 **O achado do dia foi de deploy, não de código:** `/v1/*` respondia `500` em produção desde
  2026-08-28 — `bootstrap/app.php` não era bind-mount, então os aliases `api.log`/`api.idempotencia`
  não existiam no container enquanto o código dos middlewares já estava lá. `route:list` mostrava
  as rotas o tempo todo. Corrigido montando o ARQUIVO em `app`/`worker`/`scheduler`.
  Dois defeitos que os testes acharam: o controller só lia campos de `advocacia.requisitos_alvo`
  (o que a fonte EXIGE), então parâmetro opcional documentado na spec — `imovel_finalidade`, que é
  declaração jurídica ao cartório — era descartado em silêncio e todo pedido saía no padrão; e o
  acompanhamento devolvia o path do disco como se fosse endereço.
- **2026-08-28 (o endpoint que cobra)** — `POST /v1/consultas/{slug}` e `GET /v1/consultas/{protocolo}`
  no ar, com o núcleo de dinheiro extraído do `ConsultaController::executarFontes` para o
  `ExecutarLoteAvulsoService` — tela e API cobram pelo MESMO caminho (129 testes da tela verdes
  depois da extração). Preço: o mesmo da tela, pela escada por plano. Três defeitos que os testes
  acharam antes de virarem cobrança: `participantes.cliente_id` é NOT NULL e o alvo criado por API
  nascia órfão; `consulta_lotes.tab_id` é `varchar(36)` e o prefixo `api-` estourava a coluna
  **depois do débito**; e o polling entregava o payload inteiro do lote, incluindo fonte que o
  cliente não pagou.
- **2026-08-22 (§3.1, §3.2 e Fase 7 no código)** — `POST /v1/orcamento/{slug}` (uma rota por fonte,
  slug na rota), middleware `api.idempotencia` (chave do cliente, janela de 24 h, `409` em voo,
  resposta guardada inclusive em falha, corpo em TEXTO para o replay ser byte a byte) e `api.log`
  com `duracao_ms`. 51 testes. Dois defeitos que os testes acharam: o `request_id` da resposta não
  batia com o do log (a porta sobrescrevia o id), e `header.price` alternava entre `0` e `0.0` no
  mesmo campo — `JSON_PRESERVE_ZERO_FRACTION` no envelope. A suíte da API roda em banco PRÓPRIO
  (`phpunit-api.xml`): duas sessões com `RefreshDatabase` no mesmo banco se atropelam no `drop table`.
- **2026-08-21 (Fase 1 no código)** — A porta saiu do papel: Sanctum 4.3.3, `personal_access_tokens`
  com `tokenable` = `Account`, escopo por fonte derivado do `CatalogoApisProprias`, middlewares
  `api.token`/`api.escopo`, `GET /v1/token`, tela `/app/apis/tokens` e 26 testes. Envelope
  (`RespostaApi`) nasceu junto porque 401/403 também precisam declarar `billable` e `api_version`.
  🔴 Duas lições caras do dia: (1) `sanctum.guard` default `['web']` teria feito cookie de sessão
  autenticar a API com escopo total; (2) adicionar dependência com `app/` em bind-mount e `vendor/`
  na imagem derruba **toda** requisição em 500 até o rebuild — a guarda `class_exists()` no
  provider existe por causa disso.
- **2026-08-21** — Documento criado, nada implementado. Divergência medida e registrada: a
  idempotência de hoje é chave NATURAL derivada no servidor
  (`PesquisaPreviaPedido::chaveIdempotencia`), sem componente de tempo — serve como guarda de
  dinheiro dentro de um lote e **impede repesquisa legítima** se virar contrato de API.
- **2026-08-21 (decisões)** — Fechadas as três que bloqueavam: Bearer + escopo por fonte (Sanctum como implementação, não como contrato), um endpoint por fonte, e janela de idempotência de 24 h em config. A janela e as regras de armazenamento seguem a Stripe, que é a referência que o mercado copiou — inclusive guardar a resposta de FALHA e proibir dado sensível como chave.
