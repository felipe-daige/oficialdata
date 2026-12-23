---
status: em-andamento
atualizado: 2026-12-21
owner: Claude
tags: [provedor, infosimples, contrato, pago]
---

- [x] 21/12/2026 — [Falta de saldo registrada em dezembro](smokes.md) e pausa operacional da InfoSimples. A estimativa interna não comprova o saldo do fornecedor.

Log 21/12/2026 — A OficialData retirou `cenprot-sp/protestos`. A proteção do provider recusa esse endereço mesmo após a retomada da InfoSimples. As medições antigas abaixo preservam o contrato observado. Para a consulta atual, veja [CENPROT](../cenprot/README.md).

- [x] 19/12/2026 — A chave `CONSULTAS_PROVEDOR_INFOSIMPLES_ATIVO=false` bloqueia também o uso direto de `InfoSimplesProvider::consultar`. A habilitação preexistente `CONSULTAS_INFOSIMPLES_ATIVO` continua controlando a prontidão das fontes que a usam. Ver [controle por provedor](../../plataforma/camada-consultas/README.md).

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# InfoSimples — contrato da integração

> **LEIA ISTO ANTES DE ABRIR O SITE OU O PAINEL DA INFOSIMPLES.** Este é o **único** documento de
> contrato da integração paga: params exatos (com grafia), shape de resposta, semântica de cada
> código, preço observado, restrições e gotchas. **Descobrir parâmetro na tentativa custa dinheiro**
> — `606`, `607`, `608`, `619` e `620` são BILLABLE (R$ 0,20–0,28 por erro).
>
> Se o endpoint que você procura **não está aqui**, o caminho é: doc pública → página do painel
> logado → smoke autorizado pelo Felipe. **Quando abrir o painel, cole a página aqui** para o
> próximo não pagar de novo.

**Consolidação de 2026-07-29.** Este arquivo absorveu e substituiu, sem perda de conteúdo:
`contrato-api.md`, `fontes-fiscaldock.md`, `tribunais-certidoes-judiciais.md`,
`endpoints-catalog.md`, `operacao-segura.md`, `smokes-2026-07-27-verticais-sp.md`,
`fontes/pref-sp-sao-paulo-ccm.md`, `especialista-skill.md` e os 8 arquivos de
`docs/compliance/infosimples/`. Todos foram apagados — não recriar documento paralelo de contrato.

**Arquivos irmãos** (o molde de provedor, ver [`../README.md`](../README.md)):

| Arquivo | Papel |
|---|---|
| [`catalogo.md`](catalogo.md) | Catálogo bruto: **810 slugs** + **flag de acesso** (🔒 restrito × aberto), colado do painel autenticado em 2026-07-29. Autoridade **nível 4** — serve para *localizar* slug e antecipar `603`, **nunca** para inferir parâmetro |
| [`smokes.md`](smokes.md) | Ledger append-only das chamadas pagas de descoberta (data, escopo, resultado, custo) |
| [`registradores-matric.md`](registradores-matric.md) · [`registradores-certid.md`](registradores-certid.md) | Contrato da família `registradores/*` (RI Digital do ONR), extraída por tamanho |

**Precedência em caso de divergência:**

1. contrato sanitizado mais recente colado pelo Felipe (registrado aqui + no docblock da classe);
2. este documento;
3. código executável da fonte e seus testes;
4. dump bruto do catálogo ([`catalogo.md`](catalogo.md)) — só para localizar slug.

Divergência entre doc e código deve ser registrada **nos dois lados**, nunca resolvida em silêncio.

---

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`contrato-nfe-cte.md`](contrato-nfe-cte.md) | Outputs reais de `receita-federal/nfe` e `receita-federal/cte` |

## Índice

| Preciso de… | Seção |
|---|---|
| Envelope, códigos, cobrança, comprovante | [§2 Contrato global](#2-contrato-global) |
| O que levantar antes de escrever a classe | [§3 Rito de intake](#3-rito-de-intake) |
| Params e shape de um endpoint específico | [§4 Endpoints com contrato](#4-endpoints-com-contrato) |
| Armadilha conhecida (grafia, formato, 2 etapas) | [§5 Gotchas que já custaram dinheiro](#5-gotchas-que-já-custaram-dinheiro) |
| Serviço restrito, pausado, gate | [§6 Operacional](#6-operacional) |
| **Está fora do ar? A origem está lenta?** | [§6 · Snapshot de status](#snapshot-de-status-da-origem--2026-07-29-janela-de-6-h) |
| Quanto já se gastou em smoke | [§7 Ledger de smokes pagos](#7-ledger-de-smokes-pagos) |
| **Total de endpoints e o que falta documentar** | [§8 Cobertura](#8-cobertura--total-e-o-que-falta) |
| Como plugar/ligar fonte no produto | [`../../verticais/advocacia/`](../../verticais/advocacia/README.md) |
| Entradas obrigatórias por fonte, do lado do produto | [`../../verticais/advocacia/fontes.md`](../../verticais/advocacia/fontes.md) |

---

## 2. Contrato global

### 2.1 Requisição

- **Método/URL:** `POST https://api.infosimples.com/api/v2/consultas/{slug}`
- **Corpo:** `application/x-www-form-urlencoded`
- **Retorno:** JSON

Parâmetros comuns a **todos** os serviços (o resto varia por slug):

| Param | Obrig. | Uso |
|---|---|---|
| `token` | ✅ | chave de autenticação (`INFOSIMPLES_TOKEN`). Nunca versionar o valor real |
| `timeout` | — | duração máxima em segundos. **Mínimo 15, máximo 600**; recomendado `300`. O timeout da lib HTTP local precisa ser maior que este, senão a requisição morre antes da API |
| `ignore_site_receipt` | — | `1` devolve `site_receipts` vazio. **Não usar** — o comprovante é a evidência da consulta paga |

No OficialData toda chamada passa por `InfoSimplesProvider` e por
`ThrottleProvider::aguardar('infosimples')` — **1 requisição por segundo**, herdado por construção
via `ProcessarConsultaJob::consultarProvider`.

### 2.2 Envelope de resposta

| Campo | Tipo | Uso |
|---|---|---|
| `code` | number | classificação do resultado; **o único sucesso é `200`** |
| `code_message` | string | mensagem geral do provedor |
| `errors[]` | array | mensagens específicas — **sempre preservar em falha** |
| `data[]` / `data_count` | array/number | payload do serviço; é **sempre** array |
| `site_receipts[]` | array | URLs de HTML/PDF emitidos pela origem ou gerados pela InfoSimples |
| `header.service` | string | slug efetivamente executado |
| `header.parameters` | object | params reconhecidos (sem o token) — **é o eco que revela a grafia real** |
| `header.billable` | bool | verdade sobre cobrança da tentativa |
| `header.price` | string | custo real informado pelo provedor |
| `header.requested_at` | string | instante da chamada |
| `header.elapsed_time_in_milliseconds` | number | duração |
| `header.signature` | string | assinatura de integridade |

**Nunca inferir cobrança pelo código.** Persistir e observar `header.billable` + `header.price` de
cada resposta. A tabela abaixo é orientação; o header é a verdade.

`header.price` observado na prática: **R$ 0,20 – 0,30**. Vendemos a R$ 1,00/fonte (default
`advocacia.preco_fonte_default`), então a margem é confortável mesmo com retry.

### 2.3 Códigos de resposta

O único sucesso é **`200`**. **Não existe sucesso `201`** — a aceitação legada de `201` foi removida
de `config/consultas.php` em 2026-07-27, e o teste do classificador assevera que `201` é fatal.
Erros ficam na faixa global `600–622`. O catálogo oficial arquivado **não publica o `616`**;
por isso ele cai no fallback conservador `fatal`, sem significado atribuído por inferência.

| code | Significado | Status OficialData | Billable? | Tratamento |
|---|---|---|---|---|
| **200** | processado com sucesso | `sucesso` | sim | normaliza e persiste |
| **600** | erro inesperado, enviado para análise | `retry` | não | auto-retry |
| **601** | token não autenticado | `fatal` | não | corrigir credencial; não repetir |
| **602** | serviço/slug inválido | `fatal` | não | corrigir integração; não repetir |
| **603** | token sem autorização — **serviço RESTRITO** | `fatal` | não | habilitar via formulário ([§6](#6-operacional)) |
| **604** | consulta não validada antes da origem | `fatal` | não | corrigir integração |
| **605** | timeout | `retry` | não | auto-retry in-job (grátis) |
| **606** | parâmetro obrigatório **ausente** | `fatal` | **SIM** ⚠️ | corrigir `params()` — custa a cada erro |
| **607** | parâmetro **inválido** (valor/grafia) | `fatal` | **SIM** ⚠️ | corrigir valor exato — custa a cada erro |
| **608** | parâmetros recusados pela origem | `erro_participante` | **sim** | corrigir dados do alvo; não repetir igual |
| **609** | tentativas contra a origem excedidas | `retry` | não | auto-retry com espera |
| **610** | falha ao resolver CAPTCHA | `retry` | não | auto-retry com espera |
| **611** | origem tem dados incompletos, não conseguiu retornar | `indeterminado` | **sim** | **INDETERMINADO, nunca irregular** |
| **612** | nenhum dado encontrado na origem | `nao_encontrado` — **salvo falha técnica no `errors[]`, aí `retry`** ([§2.4](#24-semânticas-obrigatórias-não-reabrir-sem-decisão-explícita)) | **sim** | certidão → NAO_ENCONTRADA; **lista → "nada consta" = Negativa** |
| **613** | bloqueio pela origem | `retry` | não | auto-retry com espera |
| **614** | erro inesperado na origem | `retry` | não | auto-retry |
| **615** | origem indisponível / API pausada | `retry` | não | esperar; se persistir → `CONSULTAS_FONTES_PAUSADAS` |
| **616** | **não publicado no catálogo arquivado** | fallback `fatal` | desconhecido | registrar payload e revisar contrato antes de repetir |
| **617** | sobrecarga do serviço; contatar prestador | `fatal` | não | escalar à InfoSimples; não repetir |
| **618** | origem sobrecarregada | `retry` | não | auto-retry com espera. ⚠️ **Na `cnd_federal` o `618` é a tradução do `023 CaptchaFalhaValidacao` da RFB** — a InfoSimples bate no mesmo hCaptcha que barra o nosso robô e repete até passar. Medido 2026-09-01: `618` às 18:20 UTC e `200` às 18:31 no mesmo CNPJ. Ver [`../../plataforma/rpa/cnd-federal.md`](../receita-federal/cnd-federal.md) |
| **619** | parâmetro mudou na origem | `erro_participante` | **sim** | revisar contrato/dado; não repetir igual |
| **620** | erro da origem provavelmente persistente | `erro_participante` | **sim** | preservar mensagem; não repetir em curto prazo |
| **621** | falha ao gerar arquivo de visualização | `fatal` | não | preservar resposta; revisar necessidade do comprovante |
| **622** | repetição excessiva da mesma consulta | `fatal` | não | bloquear loop e revisar integração |

Implementação: `App\Services\Consultas\ClassificadorCodigo` + grupos em `config/consultas.php`.
O `InfoSimplesProvider` loga `errors[]` + `code_message` em **toda** falha — diagnosticar 606/607
pelo log, sem re-consultar pagando.

⚠️ **Esta tabela é o sentido PADRÃO do código, não o sentido em toda origem.** O mesmo número
significa coisas diferentes em origens diferentes, e o produto traduz por fonte desde 2026-07-30
(`Contracts\FonteComDiagnostico` + `DiagnosticoFonteResolver`; spec:
[`../../plataforma/camada-consultas/diagnostico-por-fonte.md`](../../plataforma/camada-consultas/diagnostico-por-fonte.md)). Reinterpretações
já registradas em classe:

| Código | Fonte | O que significa ALI |
|---|---|---|
| `620` | `nirf_imovel` (`receita-federal/nirf`) | "a Receita não tem dados suficientes sobre o imóvel" — semântica do `611`, **não** há portal para autorizar (provado em smoke pago 2026-07-30) |
| `620` | fontes GOV.BR (`sigef_parcelas`, `receita_situacao_fiscal`, JUCESP) | autorização de primeira vez pendente no gov.br — **ação existe e resolve**; só vale quando a mensagem confirma |
| `620` | `crf_fgts` (`caixa/regularidade`) | Com a frase "Não foi possível verificar a regularidade junto à CAIXA" e **sem** situação da PGFN: não existe empregador inscrito no FGTS para aquele documento (medido em CPF: smoke 2026-08-24 e lote 748). **Estorna** via `CrfFgtsFonte::blocoDedupReembolsavel` (2026-09-24). O `620` que traz a situação lida na PGFN (lote 450) entregou dado e continua cobrado |
| `611` | `cnd_federal` (`receita-federal/pgfn`) | RFB não emitiu pela internet → INDETERMINADO, **nunca** irregular |
| `608` | `antecedentes_pf` | nome/nome da mãe/nascimento não batem com o cadastro do CPF |

Divergências conhecidas e **ainda não** declaradas em classe (falta evidência; nenhuma chamada paga
foi feita para confirmá-las): `620` da `cnd_federal` = "a certidão deve ser emitida para o CNPJ da
matriz"; `608` nas fontes GOV.BR pode ser a credencial do SOLICITANTE recusada, e não dado do alvo;
`612` em `pref_sp_ccm` = "cadastro não encontrado" (≠ certidão negativa) e em `jucesp_nire_socio` =
"nenhuma empresa", que é informação, não regularidade.

#### `code_message` oficial, verbatim

Útil para casar mensagem no log sem re-consultar. Colhido de respostas reais de
`receita-federal/pgfn`:

| code | `code_message` |
|---|---|
| 200 | `A requisição foi processada com sucesso.` |
| 600 | `Um erro inesperado ocorreu e será analisado.` |
| 601 | `Não foi possível se autenticar com o token informado.` |
| 602 | `O serviço informado na URL não é válido.` |
| 603 | `O token informado não tem autorização de acesso ao serviço. Verifique se ele continua ativo e se ele não possui algum limite de uso especificado.` |
| 604 | `A consulta não foi validada antes de pesquisar a fonte de origem.` |
| 605 | `A consulta não foi realizada dentro do tempo de limite de timeout especificado.` |
| 606 | `Parâmetros obrigatórios não foram enviados. Por favor, verifique a documentação de uso do serviço.` |
| 607 | `Parâmetro(s) inválido(s).` |
| 608 | `Os parâmetros foram recusados pelo site ou aplicativo de origem que processou esta consulta.` |
| 609 | `Tentativas de consultar o site ou aplicativo de origem excedidas.` |
| 610 | `Falha em resolver algum tipo de CAPTCHA.` |
| 611 | `Os dados estão incompletos no site ou aplicativo de origem e não puderam ser retornados.` |
| 612 | `A consulta não retornou dados no site ou aplicativo de origem no qual a automação foi executada.` |
| 613 | `A consulta foi bloqueada pelo servidor do site ou aplicativo de origem. Por favor, tente novamente.` |
| 614 | `Um erro inesperado com o site ou aplicativo de origem ocorreu. Por favor, tente novamente.` |
| 615 | `O site ou aplicativo de origem parece estar indisponível.` |
| 617 | `Contate o prestador de serviço. Há uma sobrecarga de uso do serviço.` |
| 618 | `O site ou aplicativo de origem está sobrecarregado. Tente novamente em alguns instantes.` |
| 619 | `O parâmetro enviado sofreu alterações no site ou aplicativo de origem. Verifique a alteração diretamente no site ou aplicativo de origem.` |
| 620 | `O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta. Leia-o para saber mais.` |
| 621 | `Houve um erro ao tentar gerar o arquivo de visualização desta requisição.` |
| 622 | `Parece que você está tentando realizar a mesma consulta diversas vezes seguidas. Por favor, verifique se há algum problema em sua integração.` |

Exemplos de `errors[]` reais: `604` → `["timeout não é um número"]`; `608` → `["Cnpj não é
válido"]`; `611` → `["As informações disponíveis na Receita Federal sobre o contribuinte
XX.XXX.XXX/XXXX-XX são insuficientes para emitir a certidão pela Internet."]`; `612` → `["Nenhum
registro foi localizado com os parâmetros informados"]`; `619` → `["O registro atualizou seus
valores de identificação e não pode mais ser consultado com os parâmetros informados"]`.

### 2.4 Semânticas obrigatórias (não reabrir sem decisão explícita)

- **`611` é INDETERMINADO, nunca irregularidade.** Significa que a *origem* não tinha dado
  suficiente para emitir. Preservar a mensagem de `errors[]` e exibi-la. Na CND Federal isso vira
  `cnd_federal.status = INDETERMINADO` com `motivo = DADOS_INSUFICIENTES_ORIGEM`.
- **`612` em fonte de LISTA é "nada consta" = Negativa.** É resposta boa, não neutro, não falha.
  Em fonte de **certidão** vira `NAO_ENCONTRADA`; em fonte de **dado** (ficha), `NAO_ENCONTRADO` —
  ausência de cadastro **não** é regularidade.
- 🔴 **Mas existe o `612` que MENTE: falha técnica da origem vestida de "nada consta"** (pendência
  #22, 2026-09-13). A origem devolve `612` **BILLABLE** quando a máquina DELA falhou no meio do
  caminho — e aí nada foi descoberto sobre o alvo, enquanto o badge escreve "Não encontrada", que
  numa certidão de ações trabalhistas se lê como *"não há ações"*. Medido no reteste da CEAT
  (`/tmp/ceat-smoke/`, 19 TRTs, 2026-09-11): o **TRT18/GO** deu `612` com
  `errors[] = "Erro ao pesquisar CPF/CNPJ na Receita Federal."`, enquanto o **TRT3/MG** deu `615`
  (já `retry`) com `"Falha no serviço de consulta de nomes por CPF/CNPJ"` — **a mesma avaria com
  dois códigos**. Desde 2026-09-13, `errors[]` que case com `consultas.falha_tecnica_612` vira
  `retry`: auto-retry e, se não entregar, estorno. Autoridade: `ClassificadorCodigo::classificarResposta()`.
  ⚠️ **A discriminação é pelo CONTEÚDO do `errors[]`, jamais pela presença dele** — todo `612`
  legítimo também traz `errors[]` ("Não foram encontrados valores a receber", "Não encontrou
  nenhuma empresa correspondente", "Não existe imóvel cadastrado para este responsável"), e 20
  fontes em produção dependem disso. A lista é **allowlist de falha**, nunca denylist de "nada
  consta": assinatura desconhecida mantém o comportamento de hoje, porque o erro simétrico —
  transformar resposta boa em estorno — é o caro.
- **`606`/`607` são cobrados** — nunca "tentar até acertar". Param sai de doc pública, painel colado
  ou smoke autorizado.
- **`608`, `619`, `620` são cobrados** e não entram em loop automático.
- **`615` com mensagem explícita de "API pausada"** exige pausa operacional da fonte, não retry
  curto. Mas **615 também é transitório**: o TJMS deu `615` numa tentativa e `200` na seguinte —
  antes de concluir que está pausado, tente de novo.
- **Código desconhecido é fatal por segurança** até o contrato ser confirmado.
- **Pré-condição de entrada faltando → `INDISPONIVEL` sem cobrar**, antes do provider. Nunca
  disparar chamada que se sabe que vai falhar (CEAT sem `cpf_solicitante`, CND Municipal em cidade
  fora do mapa, CCM sem inscrição).

### 2.5 Comprovantes (`site_receipt`)

- **Expiram em 7 dias corridos** a partir da consulta — é a própria doc oficial que diz. Guardar só
  a URL não é persistência. O `ComprovanteArquivador` baixa na hora para
  `comprovantes/{user_id}/...` (Meus Arquivos).
- Podem ser **`.html`, não só PDF** (`debitos-iptu` e TJSP processual devolvem HTML). O arquivador
  não pode assumir PDF.
- Ler o comprovante em **qualquer** `code`, não só `200`: no `612` a origem às vezes renderiza a
  página do "nada consta", e esse print é a única evidência da consulta paga.
- Aceitar as **duas formas**: `data[0].site_receipt` e `site_receipts[]` do topo. Nem sempre as duas
  vêm preenchidas.
- **Evidência sintética (2026-07-24):** quando a fonte respondeu billable mas não devolveu
  comprovante — típico de `612` em CEIS/CNEP/PGFN devedores/INPI/mandado — o motor gera PDF próprio
  (`reports.consulta-evidencia`, via `arquivarEvidenciaNadaConsta`) com fonte, alvo, data, veredito
  e mensagem original, marcado `comprovante_sintetico=true`. **Não é a certidão oficial** — é
  comprovante de que a consulta foi feita.

---

## 3. Rito de intake

### 3.1 Regras que impedem gastar à toa

1. Nunca chamar a InfoSimples para descobrir parâmetro ou shape.
2. Nunca inferir grafia, formato, autenticação, paginação ou semântica de vazio.
3. Fonte nova nasce `pronta() = false`, gateada por `validadaParaPublico()`.
4. Sem pré-condição obrigatória, a fonte fica indisponível **antes** do provider: não chama, não cobra.
5. Não ligar gate nem editar `.env` como parte da implementação — quem liga é o Felipe.
6. Comprovante arquivado imediatamente.
7. Uma descoberta só está concluída quando aparece **aqui**, no docblock da classe **e** no teste.
8. Smoke com alvo **escolhido**, nunca às cegas: alvo que se sabe positivo sai de graça do próprio
   banco. Smoke em CNPJ aleatório volta `612` e queima dinheiro sem fechar o contrato.

### 3.2 O que levantar antes de escrever a classe

```text
slug:              orgao/servico
URL/método:        POST /api/v2/consultas/{slug}
encoding:          application/x-www-form-urlencoded
site oficial:      URL, quando fornecida
entrada:           nomes exatos dos parâmetros e quais combinações são aceitas
autenticação:      pública | login GOV.BR | certificado A1 | credencial própria
code 200 shape:    chaves relevantes de data[0] e listas aninhadas
code vazio:        611 | 612 e o significado específico NESTE endpoint
outros exemplos:   códigos, errors[] e semântica relevante
header.billable:   true | false por exemplo
header.price:      preço observado e data da observação
site_receipts:     presente/ausente; HTML/PDF
paginação:         parâmetro, primeira página e estratégia de custo
observações:       pedido→obter, autorização prévia, lentidão, restrição etc.
```

Não copiar para cá dado real de autenticação, token, senha, certificado, CPF/CNPJ ou parte
processual. Exemplos sanitizados.

### 3.3 Ciclo de vida e checklist de gate

`catalogar → scaffold → contrato → impl → verde → no-ar`

- **catalogar** — metadados visíveis como "em manutenção"; nenhuma classe necessária.
- **scaffold** — classe gated, `pronta=false`, mapping TODO, teste de não-seleção/não-cobrança.
- **contrato** — intake sanitizado recebido e salvo nesta doc.
- **impl** — params e mapeamento, sem chamada externa.
- **verde** — Pest e Pint passam.
- **no-ar** — gate ligado **somente pelo Felipe**, fora do commit.

Antes do gate: contrato salvo · combinações de params e tipos de pessoa confirmados · `200`/`611`/
`612` mapeados · erros cobrados fora do retry · custo confirmado por `header.price` · comprovante
tratado · autenticação/custódia aprovadas · LGPD tratada quando houver dado sensível · testes de
manutenção/seleção/cobrança/mapping verdes · Felipe autoriza.

O **estado corrente** de cada fonte não vive em doc — sai do catálogo executável
(`CatalogoFontesAvulsas`; comando em [`../../verticais/advocacia/fontes.md`](../../verticais/advocacia/fontes.md)).

---

## 4. Endpoints com contrato

Convenção: ✅ = confirmado em smoke pago real · 📄 = contrato do painel/doc oficial, sem smoke ·
⛔ = bloqueado (restrito/pausado/credencial) · ⚠️ = armadilha registrada em [§5](#5-gotchas-que-já-custaram-dinheiro).

### 4.1 Escada fiscal do contador — 6 fontes, escopo FIXO

Não acrescentar fonte a esta escada. `data[0]` das certidões segue o padrão comum
(`tipo`, `certidao_codigo`, `emissao_data`, `validade_data`, `conseguiu_emitir_certidao_negativa`,
`mensagem`, `site_receipt`), com dialetos por origem.

| Fonte | Slug | Params | Contrato / gotcha | Preço |
|---|---|---|---|---|
| `cnd_federal` | `receita-federal/pgfn` | `cnpj` (da **matriz** — a CND é unificada por base) ou `cpf`+`birthdate`; `preferencia_emissao` (`1via`\|`2via`\|`nova`) | ✅ `data[0]`: `certidao`, `certidao_codigo`, `cnpj_situacao`, `comprovante_tipo`, `conseguiu_emitir_certidao_negativa`, `consulta_datahora`, `debitos_pgfn`, `debitos_rfb`, `emissao_data`, `mensagem`, `observacoes`, `razao_social`, `situacao`, **`tipo`**, `validade`, `validade_data`, `validade_prorrogada`. `tipo` ∈ {`Negativa`, `Positiva com efeitos de negativa`, `Positiva`} — **as duas primeiras são REGULARES**. `611` = INDETERMINADO | 0,24–0,26 |
| `cnd_estadual` | `sefaz/certidao-debitos` (+ `sefaz/{uf}/certidao-debitos`) | **`cnpj` \| `cpf` \| `ie`** + `uf`✅ (+ `cep` só MG · `cpf_emissao` e `preferencia_emissao` só SC · credencial GOV.BR MG/PE) | ✅ cobertura por UF; UF fora da cobertura é chamada cobrada à toa (`CONSULTA_CND_ESTADUAL_UFS` trima). **Contrato colado 2026-08-22: aceita CPF** — a classe passou a declarar PF pelo gate de env. 🔴 **CORRIGIDO 2026-08-28, lendo o código:** a classe NÃO consome a unificada — `CndEstadualFonte::slugPara()` devolve `sefaz/{uf}/certidao-debitos`, o STANDALONE, e a unificada é só o `slug()` de fallback quando a UF vem vazia. 🔴 **E MEDIDO no mesmo dia (lote 432, `07464960000151`, Piumhi/MG): em MG a credencial GOV.BR é OBRIGATÓRIA, não opcional** — `606` **billable R$ 0,28**, `errors: ["Um dos pares de parâmetros deve ser informado para login no gov.br: 'login_cpf'/'login_senha' OU 'pkcs12_cert'/'pkcs12_pass'."]`. A §4.11 dizia opcional; **estava errado**, e cada tentativa sem credencial custa R$ 0,28 sem certidão. Fechado em 2026-08-28: `consultas.cnd_estadual.ufs_govbr` (lista MEDIDA: `MG,PE`, PE confirmada no lote 1014; **`SP` entrou em 06/11/2026 e foi MEDIDA no mesmo dia, 06h04**: `200`, certidão negativa, `billable=true`, **`header.price="0.28"`**, `elapsed_time_in_milliseconds=30989` (32,85 s de parede), CNPJ próprio `63112970000107`. A credencial é do SOLICITANTE e a NOSSA foi aceita de primeira — sem `606` e **sem `620`**, isto é, SP não pediu a autorização manual do login no portal que MG exigiu. 🔴 Preço real do slug é **R$ 0,28**, não os ~R$ 0,24 da estimativa. Prova em `docs/provedores/sefaz-sp/smokes.md`) faz a classe injetar a credencial de sistema, e sem ela MG/PE ficam INDISPONÍVEIS em vez de queimar o `606`. **`cep` NÃO foi pedido** — essa parte da nota antiga era ruído do exemplo. ⚠️ Segue de pé o extra de **SC** (`cpf_emissao`, `preferencia_emissao`), que a classe não manda e que ninguém mediu | ~0,24 |
| `cnd_municipal` | `pref/{uf}/{cidade}/cnd` | `cnpj`; alguns exigem **`inscricao_municipal`** | ✅ slug **não é gerável do nome** — mapa de 78 endpoints em `config/consultas.php`. Dialetos coalescidos (`data_emissao`\|`emissao_data`, `numero_certidao`\|`codigo_controle_certidao`\|**`codigo_controle`** (RP), `validade_data`\|**`data_validade`** (BH)\|`validade`, `endereco.uf`) — os dois em negrito entraram em 2026-08-22 com os contratos de BH e Ribeirão Preto colados; antes disso BH gravava certidão **sem validade** e RP **sem número**. ⚠️ **RP não publica validade** — null lá é legítimo. Ribeirão Preto: **606 billable** sem IM ([§5.6](#56-inscrição-municipal-606-billable)) — **e o smoke pago de 2026-08-22 provou que vale para CPF TAMBÉM** (`44227304873` e `44230464000160`, R$ 0,24 cada, `errors: ["O parâmetro 'inscricao_municipal' é obrigatório."]`). A IM do alvo PF é digitada na ficha do alvo; IE segue PJ-only. **CPF é por MUNICÍPIO, não global**: contrato colado só em BH e Ribeirão Preto (2026-08-22) — whitelist `consultas.cnd_municipal.slugs_pf`; fora dela, alvo PF fica INDISPONÍVEL sem cobrar | ~0,24 |
| `crf_fgts` | `caixa/regularidade` | `cnpj` | ✅ não devolve a frase da certidão, só `situacao`. Validade curta (30 dias). **Fallback desde 2026-09-28**: produção usa o robô próprio na CAIXA (`CONSULTAS_CRF_FGTS_PROVIDER=rpa_crf_fgts`); este endpoint volta apagando a env ([`rpa/crf-fgts.md`](../caixa/crf-fgts.md)) | ~0,24 |
| `cndt` | `tribunal/tst/cndt` | `cnpj` | ✅ débitos trabalhistas (**≠ CEAT**, que é processo). Validade 180 dias. **Fallback desde 2026-09-01**: produção usa o RPA próprio `rpa_cndt`; este endpoint volta por `CONSULTAS_CNDT_PROVIDER=infosimples` | ~0,24 |
| `sintegra` | `sintegra/unificada` | Provedor aceita `cnpj` com `uf` opcional; o FiscalDock exige UF oficial válida antes da chamada. 🔴 **Em MG exige credencial GOV.BR** (`login_cpf`+`login_senha` ou `pkcs12_cert`+`pkcs12_pass`): medido em 2026-09-23 (lotes 734/735), `606` billable R$ 0,23. `consultas.sintegra.ufs_govbr` (hoje `MG`) faz a `SintegraFonte` injetar a credencial de sistema; sem ela MG fica INDISPONÍVEL | ✅ Sem UF ou para entidade domiciliada no exterior, `SintegraFonte::aplicavelPara()` pula sem chamar/cobrar. Muitas UFs usam CAPTCHA → `610` mais frequente aqui. ⚠️ `sintegra/es` está pausado | ~0,24 |

Cadastral **não é InfoSimples**: `minhareceita.org`, grátis, `MinhaReceitaProvider`.

### 4.2 Fontes PF — contratos confirmados por smoke pago

Smokes de 2026-07-23/24 com CPF real (`CONSULTAS_INFOSIMPLES_TESTE_CPFS`) e CNPJ real
(`_TESTE_CNPJS` + `--com-cadastro`). Params PJ vêm do alvo enriquecido pelo cadastro
(uf/município/abertura), igual ao lote real.

| Fonte | Slug | Params confirmados | Contrato real | Preço |
|---|---|---|---|---|
| `cadastro_pf` | `receita-federal/cpf` | `cpf` + `birthdate` (ISO `AAAA-MM-DD`) | ✅ `data[0]`: `nome`, `nome_civil`, `nome_social`, `situacao_cadastral`, `normalizado_data_nascimento`, `normalizado_data_inscricao`, `ano_obito` (**`0` = vivo**, não `null` — `filled()` dá falso-positivo), `site_receipt`. PF-only | 0,24 |
| `bcb_valores_receber` | `bcb/valores-receber` | PF: `cpf` + `data_nascimento` (ISO) · PJ: `cnpj` + `data_abertura_empresa` (ISO, = `data_inicio_atividade` do cadastro) | ✅ `data[0]`: `mensagem`, `possui_valores_receber`, `site_receipt`. **`612` = sem valores = Negativa** (billable), com `site_receipts`. 🔴 **O `200` com valores vem com `site_receipt: null` e `site_receipts: []`** (smoke 2026-09-13): o achado não tem documento da origem, e a fonte declara `FonteSemComprovanteDaOrigem` para sair com comprovante nosso. Só informa SE existem valores — não informa saldo, instituição nem resgate | 0,20 |
| `pgfn_devedores` | `receita-federal/pgfn/devedores` | `cpf`/`cnpj` | ✅ **`200` = o alvo ESTÁ na lista** (`data[0]`: `naturezas_debitos[]{descricao,total,debitos[]{inscricao,valor_divida}}`, `total_divida`, `total_tributario`, `total_nao_tributario`, `nome`, `municipio`, `uf`) · **`612` = não consta = Negativa** (billable). Medido no ledger em 2026-09-08: 19× `612` e 1× `200` (CPF com R$ 1.493,09 de Simples Nacional inscrito) — o `200` é do DEVEDOR, não do nada consta. ⚠️ no `612` a origem **não** entrega print e o `site_receipt` é o HTML *sintetizado* da InfoSimples — o comprovante arquivado diz "arquivo de visualização de consulta sintetizado", não é documento da PGFN | **0,30** (remedido 2026-09-02; era 0,26 com 5 chamadas) |
| `tcu_cnp` | `tcu/cnp` | `cpf`/`cnpj` | ✅ `data[0]`: `conseguiu_emitir_certidao_negativa`, `cpf_cnpj`, `data_emissao`, `data_validade`, `hora_emissao`, `codigo_controle`, `requerente`, `site_receipt` | 0,24 |
| `tcu_cni_inidoneo` | `tcu/cni` + **`tipo_relacao=1`** | `cpf` ou `cnpj` | ✅ `data[0]`: `codigo_controle`, `conseguiu_emitir_certidao_negativa`, `cpf_cnpj`, `data_emissao`, `data_validade`, `mensagem`, `nome`, `normalizado_cpf_cnpj`, `titulo`, `processos[]{processo,acordao,entrada_cadastro,saida_cadastro}`, `site_receipt` | 0,24 |
| `tcu_cni_inabilitado` | `tcu/cni` + **`tipo_relacao=2`** | **somente `cpf`** | ✅ mesmo shape. São **duas fontes** porque cada `tipo_relacao` é chamada paga e cobertura documental diferente | 0,24 |
| `inpi_marcas_titular` | `inpi/marcas-titular` | `cpf`/`cnpj`; `pagina` opcional (default 1) | ✅ `data[0]`: `processos[]{numero,prioridade,tipo,marca,registro,situacao,titular,classe}`, `processos_total`, `total_paginas`, `pagina_atual`. **`612` = sem marcas.** Consulta só a página 1 e persiste `total_paginas` — não varrer ([§5.7](#57-paginação-é-chamada-paga)) | 0,20 |
| `ibama_embargos` | `ibama/certidao-embargos` | `cpf`/`cnpj` | ✅ `data[0]`: `conseguiu_emitir_certidao_negativa`, `interessado`, `endereco`, `numero`, `emissao_data`, `validade_data`, `site_receipt` | 0,26 |
| `ibama_debitos` | `ibama/certidao-debitos` | `cpf`/`cnpj` (+ `nome` recomendado) | ✅ `data[0]`: `+mensagem_consta`, `interessado`, `numero` | 0,26 |
| `ibama_regularidade` | `ibama/certificado-regularidade` | `cpf`/`cnpj` | ✅ **`612` = SEM_REGISTRO** (alvo sem inscrição no CTF; billable). Status próprio — NUNCA "Regular" (pressupõe cadastro) nem "não encontrada" (não é falha) | 0,20 |
| `ibama_autuacoes` | `ibama/autuacoes` | `cpf`/`cnpj` + **`ano`** ✅ | ✅ `data[0]`: `infracoes[]{numero,tipo,data,bioma,estado,municipio,cpf_cnpj,nome_autuado,numero_auto,serie_auto,valor_multa,numero_processo,status_debito,sancoes}`, `total_infracoes`, `valor_infracoes`, `normalizado_valor_infracoes`. **Só a primeira página**, e **um ano por chamada** — não varrer anos | 0,26 |
| `antecedentes_pf` | `antecedentes-criminais/pf/emit` | `cpf`+`birthdate`+`nome`+`nome_mae`+`nome_pai`+`uf_nascimento` | ✅ `data[0]`: `certidao_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_datahora`, `normalizado_emissao_datahora`, `validade_data`. ⚠️ **`608` billable se nome/mãe/nascimento não baterem EXATO** com a base da PF → preflight auto-inclui `cadastro_pf` para colher o nome civil oficial (persistido em `priv_cpf_cadastro.nome_oficial`, 1×/CPF, reuso grátis). **SENSÍVEL:** `advocacia.fontes_sensiveis` + safeguard LGPD | 0,24 |
| `mandado_prisao` | `cnj/mandados-prisao` | `cpf` | ✅ `612` nada consta (billable). **SENSÍVEL:** gate + LGPD | 0,24 |
| `quitacao_eleitoral` | `tribunal/tse/certidao` | **obrigatórios `name`+`birthdate`**; `cpf`, `titulo_eleitoral`, `mother`, `father` **opcionais** (doc oficial v2.2.38, conferida 2026-08-16 — antes estava registrado aqui como `cpf`+`birthdate`+`name` obrigatórios, "não confirmados") | ⛔ **`603`: não habilitado na conta.** Formulário: `https://api.infosimples.com/habilitar/tribunal%2Ftse%2Fcertidao` — **barras encodadas como `%2F`** (slug de 3 níveis = 2 `%2F`), exige sessão logada. 📄 `data[0]`: `quite` (bool), `titulo_eleitoral`, `zona`, `secao`, `municipio`/`uf`, `data_domicilio`, `biometria_coletada`. Não billable enquanto gated | +0,10 adicional |

### 4.3 Fontes com credencial do solicitante

Exigem credencial de **quem pede**, em **cada** chamada — a origem autentica o requerente, não o
alvo. "Integração no painel" da InfoSimples só preenche o teste no painel; a API não dispensa.
Base `FonteGovBrInfoSimples` injeta de `config('consultas.govbr')` (credencial de sistema no
`.env` — migrar para certificado A1 por usuário).

| Fonte | Slug | Params | Contrato / gotcha | Preço |
|---|---|---|---|---|
| `mte_certidao_debitos` | `mte/certidao-debitos` | alvo `cpf`/`cnpj` + `login_cpf`+`login_senha`, **ou** `pkcs12_cert`+`pkcs12_pass` (A1) | 🟢 **Desde 2026-09-28 sai pelo caminho DIRETO** (`mte_certidao_debitos_direta`, eProcesso da SIT pela aba logada, R$ 0, sem fallback — [`../../plataforma/rpa/mte-certidao.md`](../mte/mte-certidao.md)); esta revenda só roda se a direta sair de `fontes_publicas_liberadas`. Quem emite é a **SIT/Secretaria do Trabalho** (`eprocesso.sit.trabalho.gov.br`): são **multas administrativas da fiscalização**, ≠ execuções trabalhistas da CNDT (TST). 📄 `data[0]`: `codigo_autenticidade`, `conseguiu_emitir_certidao_negativa`, `emissao_datahora`, `empregador`, documentos normalizados, `mensagem`. `611` = dados incompletos; `612` = nenhum registro. ⚠️ smoke deu **`620` billable**: o login precisa **autorizar manualmente** o serviço no GOV.BR/MTE antes | **0,28** no `620` |
| `pge_sp_cndt` | `pge/sp/cndt` | idem | ⚠️ **É a certidão da DÍVIDA ATIVA (e-CRDA)**, não de débitos não inscritos — o nome do endpoint engana (`cndt` aqui é *Débitos Tributários*, nada a ver com o TST). Origem: `dividaativa.pge.sp.gov.br/…/emitirCrda`. 📄 `data[0]`: `certidao_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_data`, `validade_data`, `mensagem`. ⚠️ **`620` billable** — autorização manual **própria** no GOV.BR/PGE-SP; a do MTE não substitui | **0,28** no `620` |
| `sigef_parcelas` | `incra/sigef/parcelas` | alvo `cpf`/`cnpj` + `login_cpf`+`login_senha`; `codigo_imovel` opcional; **`pagina` confirmado** | ✅ `612` = sem parcelas = Negativa (billable). **~96 s de resposta** (dentro do timeout 120 s). ⚠️ **`620` na 1ª vez** = autorizar manualmente em `sigef.incra.gov.br/consultar/parcelas` com o gov.br do login, **por usuário**. A UX detecta `620` e orienta (`AUTORIZACAO_PENDENTE`, âmbar). A página oficial limita a automação às **5 primeiras páginas** por instabilidade; expansão oferece somente 2–5 | 0,30 |
| `receita_situacao_fiscal` | `receita-federal/situacao` | ⚠️ o alvo vai em **`perfil_procurador_cnpj`/`perfil_procurador_cpf`** (NÃO `cnpj`/`cpf`) + credencial | 📄 exige o login ser **PROCURADOR do alvo no e-CAC** (ou o próprio titular). Com credencial de sistema só resolve os documentos que o login representa; "qualquer CNPJ" só com A1 por usuário. `data[0]`: `certidao_emitida{certidao_negativa,data_validade}`, `dados_cadastrais_pf{situacao}`/`dados_cadastrais_pj_matriz`, **`pendencias_procuradoria_geral[]`** + **`pendencias_receita_federal[]`** (veredito = há pendência?), `socios_e_administradores[]`, `tipo_documento`. ~0,5 s. ⚠️ consta **pausado** no painel | 0,28 |
| `protestos` | `ieptb/protestos` | alvo `cnpj` **ou** `cpf` + `login_cpf`+`login_senha`, **ou** `pkcs12_cert`+`pkcs12_pass` (A1) | Protestos de cartório em **base nacional** (`pesquisaprotesto.com.br`). `data[0].cartorios` é **MAPA por UF** → cada UF uma lista de cartórios `{codigo,obter_detalhes,nome,telefone,endereco,cidade_codigo,cidade_codigo_ibge,municipio,cidade,bairro,atualizacao_data,quantidade,periodo_pesquisa,protestos[]}`; cada protesto `{cpf_cnpj,data,data_protesto,data_vencimento,valor,valor_string,chave,nome_apresentante,nome_cedente,tem_anuencia}` + `consulta_data`, `consulta_datahora`, `documento_pesquisado`, `quantidade_titulos`, `site_receipt`. ⚠️ **cartório de SP não traz detalhe aqui** — exige encadear `ieptb/protestos/detalhes-sp` (2ª chamada paga, por cartório). ⚠️ **limite diário de requisições por login** e risco de bloqueio da conta na origem | 0,24 + **0,08 adicional** = **0,32** |
| `jucesp_simplificada` | `junta-comercial/sp/simplifica` | `cnpj` (ou `nire`) + credencial GOV.BR/A1 | ✅ **PROVADO em smoke pago 2026-09-08** (`60872504000123`, Itaú Unibanco Holding, `200`, R$ 0,28, **PDF** em `site_receipt`). É a CERTIDÃO da Junta, com código de autenticidade — ≠ `jucesp_completa`, que é ficha. 🔴 **O shape é PLANO**, ao contrário da ficha: `capital_social`, `objeto`, `tipo`, `razao_social`, `inscricao_estadual`, `nire`, `constituicao_data`, `inicio_atividade_data` e `endereco_*` ficam na RAIZ de `data[0]`, enquanto a ficha aninha os mesmos dados sob `empresa`/`endereco`/`capital`/`objeto_social`. Herdar o `mapearFicha()` da base ENTREGAVA — sem capital, sem objeto, sem filiais e sem autenticidade. Ainda: `filiais[]{nire,cnpj,endereco,numero,complemento,bairro,municipio,uf,cep}` (31 no alvo) e `participantes[]{nome,endereco,…,rg,cpf,cargo,quantidade_cotas}` (49) — **`cargo` e `quantidade_cotas` não existem na allowlist da ficha**. `certidao_emitida` (bool), `certidao_aviso`, `autenticidade`, `autenticidade_datahora` | 0,28 |
| `jucesp_documentos` | `junta-comercial/sp/lista-dcs` | 🔴 **`nire` OBRIGATÓRIO** + credencial | ✅ **PROVADO 2026-09-08** (NIRE `35300010230`, `200`, R$ 0,28, **1.826 atos**). 🔴 **Sem `nire` é `606` BILLABLE** — R$ 0,28 para receber `errors: ["NIRE deve ser informado"]`. Ao contrário da ficha e da simplificada, esta origem NÃO aceita CNPJ: endereça o arquivo da empresa pelo registro. O NIRE sai da `jucesp_simplificada`/`jucesp_completa` — é o encadeamento do produto, e `aplicavelPara()` recusa sem ele em vez de queimar a chamada. `data[0]`: **`resultados[]{sessao,registro,protocolo,descricao,digitalizacao}`** + `total`; `site_receipt: null` (a lista não gera PDF). ⚠️ A chave é `resultados` — supor `documentos`/`lista`/`dcs` fazia `temFicha()` dar falso e uma resposta com 1.826 atos caía em INDETERMINADO. `protocolo` é o que endereça o download | 0,28 |
| `ieptb/protestos/detalhes-sp` | idem | `obter_detalhes`✅ (vem da chamada acima) + credencial | 🚫 **decidido NÃO implementar** — `cenprot-sp/protestos` entrega o detalhe de SP em UMA chamada, sem login e sem preço adicional. `data[0]`: `consulta_data`, `consulta_datahora`, `protestos[]` (mesmos campos, + `data_protesto_string`/`data_vencimento_string`), `site_receipt` | 0,24 + 0,08 = 0,32 |
| `pref_sp_dados_imovel` | `pref/sp/sao-paulo/dados-imovel` | `cadastro_imovel`✅ + `ano_exercicio`✅ + (`login_cpf`\|`login_cnpj`) + `login_senha` | 📄 credencial **não é GOV.BR** — é login do portal `notcertiptu.prefeitura.sp.gov.br`. O painel ecoa `login_cpf_md5`/`login_senha_md5`. **Em aberto:** a credencial precisa ser do PROPRIETÁRIO? Isso decide se escala com credencial de sistema ou exige onboarding por cliente | 0,20 |

**Não custodiar senha GOV.BR em produção.** A credencial de sistema no `.env` é fase de validação e
abre INSS/Receita/CNH do titular. O caminho definitivo é **certificado A1 por usuário**
(`pkcs12_cert`/`pkcs12_pass`, com criptografia própria da InfoSimples).

🔴 **MEDIDO em 2026-08-28: `pkcs12_cert` NÃO é base64 puro do `.pfx`.** Com um e-CNPJ A1 real
(ICP-Brasil, SERPRORFBv5) e a senha certa, `sefaz/mg/certidao-debitos` devolveu:

```
code 604 · billable FALSE · price 0.0
errors: ["Não foi possível decriptar os parâmetros. Reveja sua integração."]
```

A frase "com criptografia própria da InfoSimples" desta seção não era enfeite: os parâmetros
sensíveis exigem o **esquema de cifra deles**, e mandar o `.pfx` em base64 cru é recusado antes de
tocar na origem. 🟢 **O `604` não é faturado**, então dá para iterar de graça — mas o contrato da
cifra **não está na doc pública** (conferido em `infosimples.com/consultas/*` e nas issues do
GitHub); só no painel autenticado ou com o suporte. **Colar aqui quando alguém abrir a página.**

⚠️ **Consequência grave, e ela já estava valendo:** o clearance manda `pkcs12_cert` desde 2026-07-13
com esse mesmo base64, e tem um **fallback silencioso** que reconsulta sem certificado quando a
assinada é recusada. Com zero certificados cadastrados o caminho nunca foi exercido — agora sabemos
que, exercido, ele **sempre teria caído na consulta pública**. Ver
[`../../produtos/clearance/certificado-a1.md`](../../produtos/clearance/certificado-a1.md).

### 4.4 Advocacia — certidões single-call

> **Documento aceito no produto ≠ capacidade declarada pela origem.** Várias destas aceitam CPF na
> doc oficial mas seguem **CNPJ-only** no OficialData até haver smoke PF. A autoridade executável é
> `Fonte::aceitaPessoa()`.

| Fonte | Slug | Params obrigatórios | Contrato / gotcha | Preço |
|---|---|---|---|---|
| `certidao_stj` | `tribunal/stj/certidao-negativa` | `cnpj` | `certidao_codigo`, `mensagem` | 0,20 |
| `certidao_trf` | `tribunal/trf/cert-unificada` | `cnpj`/`cpf` + **`tipo`** (1 cível · 2 criminal · 3 eleitoral) + **`email`** ✅; `nome_social` opcional | ⚠️ **ASSÍNCRONO** — [§5.1](#51-trf-unificada-entrega-só-por-e-mail) | 0,24 |
🔴 **TJSP 2º GRAU: o cível SAI, o criminal NÃO — e a diferença é um param que a origem só expõe
num lado.** Medido em 2026-09-08/09:

- **Cível:** `tribunal/tjsp/pedido-civel` aceita **`instancia=2`** (1 = Comarcas/Turmas Recursais ·
  2 = Tribunal de Justiça). Provado ponta a ponta — pedido 2488753, certidão emitida na hora, o
  comprovante diz *"Tipo de Certidão: Tribunal de Justiça (Segundo Grau) - Cível"*. É a
  `certidao_tjsp_civel_2grau`, vendendo.
- **Criminal:** `tribunal/tjsp/pedido-criminal` **não publica `instancia`** (§4.6). Não há como
  pedir o 2º grau criminal por este caminho — mas o **1º grau sai por ele**, e é a
  `certidao_tjsp_criminal_eproc` (linhas A52/A118 do checklist), construída em 2026-09-10. A
  ausência do param é justamente o que faz o 1º grau ser o ÚNICO produto deste slug.

⚠️ **O portal público também não resolve:** `esaj.tjsp.jus.br/scosg/abrirCadastro.do` (o sistema de
2º grau, irmão do `sco` de 1º grau) oferece **UM modelo só** — "Certidão Negativa para Fins
Eleitorais". Conferido no HTML em 2026-09-09. O portal NOVO `certidoes.tjsp.jus.br` cobre eproc 1G/2G
e SAJ, mas exige **gov.br nível ouro ou prata** — e é dele que o comprovante do nosso pedido saiu,
o que sugere que a InfoSimples já dirige esse portal por baixo.

**Fila:** perguntado à InfoSimples se o `pedido-criminal` pode expor `instancia`, e ao TJSP
(`jmendescert@tjsp.jus.br`) se a certidão do portal já cobre o eproc além do SAJ. Uma resposta
positiva do TJSP fecharia de uma vez os 3 itens e-PROC da lista do cliente.

| `certidao_trf_criminal` | `tribunal/trf/cert-unificada` | idem, com **`tipo=2`** | ✅ **PROVADO em smoke pago 2026-09-08** (`33000167000101`, R$ 0,24, `200`). `tipo` é ESCALAR → cível e criminal são DUAS chamadas, logo duas fontes (`CertidaoTrfFonteBase` + os 2 filhos, mesmo desenho do par TRF6). `data[0]`: `conseguiu_emitir`, `detalhes_certidao`, `emitiu_pdf`, `mensagem`, `site_receipt` — **shape idêntico ao da cível**, o `mapearSucesso()` é herdado sem uma linha própria. 🔴 **A resposta NÃO diz a natureza da certidão**: só o PDF diz. Conferido abrindo o arquivo — *"CERTIDÃO JUDICIAL CRIMINAL NEGATIVA Nº 4255129/2026 · PROCESSOS de classes CRIMINAIS contra: NÃO CONSTAM"*, uma folha por região (saíram TRF1 e TRF5). Saiu **SÍNCRONA**; o assíncrono da §5.1 é um estado possível do CJF, não a regra. **PF provada no mesmo dia** (certidão 4255613/2026, 5 regiões, todas "NÃO CONSTAM") — está em `ADVOCACIA_FONTES_PF_LIBERADAS` | 0,24 |
| `certidao_trf6` | `tribunal/trf6/certidao` | **`cpf` \| `cnpj`** + **`tipo_certidao`** (`CIVEL` · `CRIMINAL` · `ELEITORAL`) ✅; opcionais `orgao` (`MG` = Seção Judiciária de MG · `1_GRAU` · `2_GRAU` · `1_2_GRAU`, **default `1_2_GRAU`**) e `considera_filiais` (`0`/`1`, **default `1`**) | ✅ **NO AR 2026-08-24** (`certidao_trf6_civel` + `certidao_trf6_criminal`, `CertidaoTrf6FonteBase`). Cível e criminal da Justiça Federal da 6ª Região (**MG**), **SEM GOV.BR**, e aceita o documento direto (≠ `certidao_trf3`, que recusa documento junto com nome). Shape de `FonteCertidaoInfoSimples`: `data[0]` = `conseguiu_emitir_certidao_negativa`, `certidao_codigo`, `certidao_codigo_com_ano`, `codigo_validacao`, `cpf_cnpj`/`normalizado_cpf_cnpj`, `emissao_datahora` (`dd/mm/aaaa HH:MM:SS`), `nome`, `mensagem`, `site_receipt`. **Sem `data_validade`.** ⚠️ `tipo_certidao` é escalar → cível + criminal = **2 chamadas** (R$ 0,48). É o ÚNICO caminho para MG: a `certidao_trf` unificada **não cobre TRF6** — `detalhes_certidao.tribunais` só devolve `trf1..trf5`, e `CertidaoTrfFonte::coberturaPorRegiao()` já declara MG como região FORA na vitrine. 🟢 **Caminho direto NO AR desde 2026-09-29** (`certidao_trf6_civel_direta`/`_criminal_direta`, R$ 0) — e ele cobre MAIS: este slug consulta só o portal do PJe, e o TRF6 tem o eproc num portal à parte. Ver [`plataforma/rpa/trf3-trf6-certidao.md`](../../plataforma/rpa/trf3-trf6-certidao.md) | 0,24 |
| `ceat_trt` | `tribunal/trt{n}/ceat` | **`cnpj` \| `cpf`** + **`nome`** (razão social na PJ, nome da pessoa na PF — **menos** nos TRTs de identificador exclusivo) + **`cpf_solicitante`** | ⚠️ params **e shape de saída** variam por TRT — [§5.2](#52-ceat-params-variam-por-trt). 🔴 **14 TRTs recusam `nome` junto do documento (`607` billable) e o TRT18 pede `cpf_requerente` + `nome_requerente`** — tabela medida em §5.2 e devolve o positivo em `grupos_processos[]`. **Contratos colados 2026-08-22 (TRT1, TRT10, TRT11, TRT12): `cpf` aceito em todos** — a classe passou a declarar PF pelo gate de env. O acervo ELETRÔNICO é outro endpoint, outra cobrança e outra fonte — `ceat_trt_digital`, logo abaixo | 0,20–0,24 |
| `certidao_mpt` | `mpt/cnf/unificada` | `cnpj` + **`uf`** ✅ (valor especial `CAMPINAS` = PRT15) | 🟢 **Caminho direto NO AR desde 2026-09-28** (`certidao_mpt_direta`, site da PRT + reCAPTCHA comprado) — a revenda só roda se a direta sair de `advocacia.fontes_publicas_liberadas`; ver [`plataforma/camada-consultas/mpt-certidao-direta.md`](../../plataforma/camada-consultas/mpt-certidao-direta.md). Cobre PRT1–24 numa chamada. `data[0]`: `nada_consta`, `titulo`, `codigo`, `mensagem_sistema`, `procedimentos[]{ano_autuacao,classe (NF/PAJ/IC),numero,normalizado_numero,partes_polo_passivo[],situacao}`. Sem `data_validade`. `605` (timeout) é comum → auto-retry resolve | 0,24 |
| `certidao_mpf` | `mpf/certidao-negativa` | `cnpj` | 🟢 **Caminho direto NO AR desde 2026-09-28** (`certidao_mpf_direta`, robô próprio no portal do MPF, R$ 0) — a revenda só roda se a direta sair de `advocacia.fontes_publicas_liberadas`. Ver [`plataforma/rpa/mpf-certidao.md`](../mpf/mpf-certidao.md) | 0,26 |
| `certidao_tcu` | `tcu/consolidada-pj` | `cnpj` | Certidão CONSOLIDADA: `data[0].certidoes[]` lista as **4 bases** (TCU inidôneos, CNJ/CNIA, CEIS, CNEP) com `emissor`, `descricao`, `resultado_consulta`, `observacao`, `certidao_orgao_original_url`. ⚠️ **não é fonte de lista** — [§5.8](#58-certidão-consolidada-não-é-fonte-de-lista) | 0,20 |
| `improbidade` | `cnj/improbidade` | `cnpj` (PJ) ou `cpf` | lista de condenações por ato de improbidade + inelegibilidade. O CNJ indexa **primariamente CPF** — consulta por sócio multiplicaria custo e está fora do escopo atual. **Alternativa nativa** via `consultas.improbidade_provider=cnj_improbidade` (flip staged, default `infosimples`) — emite a Certidão oficial do CNJ. Contrato: [`../cnj-improbidade/README.md`](../cnj/improbidade.md). | 0,24 |
| `ceis` | `portal-transparencia/ceis` | `cnpj` | **`612` = nada consta = Negativa** | 0,24 |
| `cnep` | `portal-transparencia/cnep` | `cnpj` | idem CEIS | 0,24 |
| `sit_trabalho_escravo` | `sit/trabalho-escravo` | exatamente um de `cpf`/`cnpj` | ✅ cada item de `data[]` é um registro: `ano_acao`, `cnae`, `cnpj`, `cpf`, `decisao_data`, `estabelecimento`, `inclusao_data`, `lista_data`, `nome`, `site_origem`, `trabalhadores_envolvidos`, `uf`. Smoke `200` com CNPJ do cadastro oficial do MTE, PDF arquivado | 0,20 |
| `cgu_cnc` | `cgu/cnc-tipo1` | um de `cnpj`/`cpf` | 📄 **Certidão** correcional consolidada (ePAD+CGU-PJ+CEIS+CNEP+CEPIM). Implementada e **gated**; detalhe logo abaixo da tabela | ~0,24 a confirmar |
| ~~`protestos`~~ | `ieptb/protestos` | `cnpj` **ou** `cpf` + credencial GOV.BR/A1 | 🔴 **SAIU DA INFOSIMPLES EM 2026-08-27.** A chave `protestos` passou a ser servida pela **Direct Data** (`GET /api/ProtestosOnline`), que lê o MESMO IEPTB **sem login nenhum**. Motivo da troca: `615` na origem medido 2026-08-24 (smoke PF, não billable) + credencial GOV.BR do solicitante por chamada + limite de 80 req/dia por login + R$ 0,32 de custo. O slug segue documentado aqui como contrato do provedor, mas **nenhuma fonte do OficialData o chama**. Contrato novo: [`../directdata/README.md`](../directdata/README.md) §6 | 0,32 (fora de uso) |
| `falencias` | `tribunal/tst/banco-falencias` | `cnpj` | ⛔ **615 pausado na origem** | — |

#### `cgu/cnc-tipo1` — Certidão Negativa Correcional de entes privados 📄 (contrato do painel, 2026-07-29)

Consolida numa **única chamada** as bases correcionais que hoje vendemos separadas (ePAD, CGU-PJ,
CEIS, CNEP, CEPIM). **Não é fonte de lista: é CERTIDÃO** — tem `codigo_controle`, `data_validade` e
`conseguiu_emitir_certidao_negativa`, então usa `FonteCertidaoInfoSimples` e alimenta a tabela
`certidoes`, os alertas de vencimento e a re-emissão em 1 clique.

- **Site oficial:** `https://certidoes.cgu.gov.br/`
- **POST:** `https://api.infosimples.com/api/v2/consultas/cgu/cnc-tipo1`
- **Params:** `token` ✅ + **exatamente um** de `cnpj` / `cpf`. **Aceita PF** — apesar do rótulo
  "entes privados", a doc descreve `cpf` como "CPF do indivíduo a ser consultado". PF exige smoke
  próprio antes de liberar (`tiposPessoaComPfValidado()`).
- **`data[0]`** (`data_count = 1`): `bases_dados_consultas[]{nome, situacao, url_detalhes}`,
  `codigo_controle`, `conseguiu_emitir_certidao_negativa`, `consultado`, `cpf_cnpj`,
  `data_validade` (`dd/mm/aaaa`), `datahora_emissao` (`dd/mm/aaaa HH:ii:ss`), `mensagem`,
  `site_receipt` (também repetido em `site_receipts[]`).
- **Veredito = conjunção das bases**, igual ao TRF unificada: `situacao` observada no exemplo é
  `"Nada Consta"` em todas as 4 entradas. **Qualquer base com `situacao` ≠ "Nada Consta" torna a
  certidão Positiva** — e o normalizer deve dizer **qual** base acusou, senão o usuário recebe um
  vermelho sem causa. Não confiar em `conseguiu_emitir_certidao_negativa` sozinho: como no
  `pref/sp/sao-paulo/iptu`, `false` pode ser falha de emissão, não irregularidade — ler `mensagem`,
  na dúvida INDETERMINADO.
- **Preço: R$ 0,24 CONFIRMADO** em smoke pago (2026-07-29, `header.price = "0.24"`,
  `billable = true`). O `header.price = "0.00002"` do exemplo do painel é **lixo** — não usar
  exemplo para precificar, aqui e em nenhuma outra fonte.
- **Slug é `cgu/cnc-tipo1`, sem ambiguidade.** O exemplo do `200` ecoa `header.service` como
  `cgu/cnc-tipo-1` (com hífen), mas é exemplo **antigo** — `requested_at` de 2022-12-16, sem
  `api_version_full`. Os exemplos de `611`/`612`, gerados em 2026-07-29 sob `2.2.38`, ecoam
  `cgu/cnc-tipo1`. Não há armadilha de grafia; o hífen é resíduo de uma versão anterior da página.
- **🔴 `612` NÃO é "nada consta" nesta fonte.** O "nada consta" chega **dentro do `200`**, em
  `bases_dados_consultas[].situacao`. O `612` (`errors: ["Nenhum registro foi localizado com os
  parâmetros informados"]`) significa que a **origem não localizou o documento** — mapear como
  `NAO_ENCONTRADA`, nunca como Negativa. Aplicar aqui a analogia das fontes de lista entregaria
  certidão verde sobre alvo nunca verificado.
- **`611` = INDETERMINADO**, com `errors: ["Os dados não podem ser exibidos. Entre em contato."]`.
  Preservar a mensagem: ela é acionável (o titular precisa procurar a CGU), diferente do genérico.
- ⚠️ **`611` e `612` são `billable = true`** e vêm com `data_count = 0`, `data: []` **e
  `site_receipts[]` preenchido** — o comprovante existe mesmo sem certidão, e tem que ser arquivado
  na hora. `price` vem `null` nos dois exemplos porque são ilustrativos, não cobrança real.
- **Decisão comercial pendente:** publicar a consolidada canibaliza `ceis` + `cnep` (+ futuro
  `cepim`) a R$ 1,00 cada. Recomendação: são **produtos diferentes** — a CNC é documento oponível
  com validade, as outras são consulta. Vender a CNC como certidão premium (preço próprio) e manter
  as listas individuais.
- **Irmã:** `cgu/cnc-tipo2` (agentes públicos — ePAD, CGU-PAD, Banco de Sanções). Mesma família,
  contrato **ainda não colado**.

**✅ Smoke pago 2026-07-29** (1 chamada, R$ 0,24, CNPJ próprio do dono da conta). Confirmou o
contrato inteiro e acrescentou o que o exemplo do painel não mostrava:

- **São 5 bases**, nomeadas: `CEIS`, `CEPIM`, `CNEP`, `CGU-PJ`, `ePAD` — exatamente as cinco que a
  certidão consolida. `url_detalhes` vem **só nas três do Portal da Transparência**; `CGU-PJ` e
  `ePAD` trazem apenas `nome` + `situacao` (o normalizer já descarta chave vazia).
- **`situacao` limpa é literalmente `"Nada Consta"`** (Title case), como no exemplo.
- **Comprovante é PDF** (`.pdf` na URL do storage da InfoSimples) — reforça que é documento, não print.
- **Validade de 30 dias**: emissão `29/07/2026` → `data_validade` `28/08/2026`. Os alertas de
  vencimento 15/7/1 funcionam sem regra de órgão em `certidoes.validade_default_dias`.
- **`codigo_controle` é alfanumérico** (ex.: 20 caracteres com maiúsculas, minúsculas e dígitos),
  não numérico como sugeria o exemplo. Tratar como string opaca.
- **`consultado` é o nome na base da CGU e pode divergir da razão social do cadastro** (no smoke
  veio o nome de registro, diferente do que está em `clientes.razao_social`). Não usar para
  identificar nem para sobrescrever cadastro.
- **`mensagem` é a frase oficial da certidão** e cita as cinco bases — serve de resumo pronto na UI:
  *"Certifica-se que, em consulta aos sistemas ePAD e CGU-PJ e aos cadastros CEIS, CNEP e CEPIM,
  mantidos pela Corregedoria-Geral da União, NÃO CONSTAM registros de penalidades vigentes ou de
  procedimentos acusatórios em andamento, relativos ao CPF/CNPJ consultado."*

Ainda **não observado em resposta real:** a grafia de `situacao` quando HÁ apontamento. O
normalizer trata como apontamento tudo que não contenha "nada consta" — escolha conservadora (na
dúvida, acusa), mas o texto real da origem segue desconhecido. Um smoke com CNPJ sancionado
(lista pública do CEIS) fecharia isso.

#### `cgu/cnc-tipo2` — Certidão Negativa Correcional de agentes públicos 📄

Irmã PF da anterior: consolida **ePAD, CGU-PAD e Banco de Sanções**. Contrato do painel colado em
2026-07-29 (`200`, `611` e `612`), sem chamada paga.

- **Site oficial:** `https://certidoes.cgu.gov.br/` (o mesmo da tipo1)
- **POST:** `https://api.infosimples.com/api/v2/consultas/cgu/cnc-tipo2`
- **Params:** `token` ✅ + **`cpf` ✅ OBRIGATÓRIO**. ⚠️ Diferença relevante em relação à tipo1: aqui
  **não existe `cnpj`** e o `cpf` não é "um-de", é obrigatório — a fonte é **PF-only por contrato**,
  não por decisão nossa.
- **Shape idêntico ao da tipo1**: `bases_dados_consultas[]{nome,situacao,url_detalhes}`,
  `codigo_controle`, `conseguiu_emitir_certidao_negativa`, `consultado`, `cpf_cnpj`,
  `data_validade`, `datahora_emissao`, `mensagem`, `site_receipt`. O exemplo traz **2 bases**
  (contra 5 da tipo1) — coerente com o escopo menor.
- **`611` e `612` idênticos** aos da tipo1, com os mesmos `errors[]`: *"Os dados não podem ser
  exibidos. Entre em contato."* e *"Nenhum registro foi localizado com os parâmetros informados"*.
  Ambos `billable = true`, `data_count = 0`, com `site_receipts[]` preenchido. Vale a **mesma regra
  dura**: `612` NÃO é "nada consta".
- Mesma armadilha de eco: o exemplo `200` (de 2022) devolve `header.service = cgu/cnc-tipo-2`; os de
  2026 sob `2.2.38` devolvem `cgu/cnc-tipo2`. Postar no slug da URL.

**✅ Smoke pago 2026-07-29** (2 chamadas, R$ 0,48, dois CPFs autorizados pelo Felipe). Os dois
fecharam em `200` com certidão emitida:

- **São 3 bases, nomeadas:** `CGU-PAD`, `ePAD`, `Banco de Sanções` — contra as 5 da tipo1, coerente
  com o escopo menor. Ordem observada: CGU-PAD, ePAD, Banco de Sanções.
- **`url_detalhes` vem VAZIO nas três** (a chave existe no `data[0]` cru, mas sem valor). Na tipo1
  três das cinco bases trazem link. O normalizer descarta chave vazia, então o bloco fica com
  `nome` + `situacao`.
- **`header.price` = R$ 0,24**, igual à tipo1 — o "adicional" de R$ 0,04 não é o custo total.
- **Comprovante PDF** e **validade de 30 dias** (emissão 29/07/2026 → validade 28/08/2026),
  idênticos à tipo1.
- **`mensagem`** é a frase oficial e cita as três bases: *"Certifica-se que, em consulta aos
  sistemas ePAD, CGU-PAD e Banco de Sanções, NÃO CONSTAM registros de penalidades vigentes ou de
  procedimentos acusatórios em andamento, relativos ao CPF consultado."*
- **`consultado` traz o nome civil do titular** — PII. Não versionar, não usar para identificar.
- Como na tipo1, **a grafia de `situacao` com apontamento segue não observada**: os dois alvos
  vieram limpos.

#### Implementação das duas (2026-07-29)

`CguCncFonteBase` (abstrata, normalização compartilhada) + `CguCncFonte` (`cgu_cnc`, tipo1) +
`CguCncAgentePublicoFonte` (`cgu_cnc_agente_publico`, tipo2) — mesmo desenho de
`TcuCniFonteBase`, porque a origem cobra por endpoint e os dois são produtos comerciais distintos.

- Estendem `FonteCertidaoInfoSimples`, **não** `FonteListaInfoSimples` — é isso que garante o
  `612` → `NAO_ENCONTRADA`.
- Registradas no `AppServiceProvider`, grupo `integridade` da vitrine, **preço de venda R$ 2,00**
  cada (`advocacia.precos.*`) contra R$ 1,00 das bases avulsas: produto diferente, não custo
  diferente (o custo é o mesmo R$ 0,24).
- Nascem `pronta() = false`. A tipo1 é PJ-only até smoke PF (`tiposPessoaComPfValidado`); a tipo2 é
  **`['PF']` fixo, por contrato da origem** — não passa pelo gate de PF, e `aplicavelPara()` barra
  alvo PJ antes do provider, sem queimar `606` billable.
- O bloco persiste `bases_consultadas[]`, `bases_com_apontamento[]` e `total_bases`; o presenter os
  exibe como lista, com siglas `CGU-CNC` e `CGU-AGP`.
- `emissao_data` é recortada de `datahora_emissao` porque `DataBr::parse` só aceita `d/m/Y` puro —
  com a hora junto o registro da certidão gravaria "emitida hoje".
- Testes: `tests/Unit/Advocacia/CguCncFonteTest.php` (12).

**Para ligar:** (1) `config:cache` em app, worker e
scheduler — a produção tem `bootstrap/cache/config.php`, então enquanto ele não rodar a fonte fica
registrada mas **fora do catálogo e sem preço** (`advocacia.precos.cgu_cnc` volta `null`); (2) smoke
autorizado para confirmar `header.price`; (3) `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS += cgu_cnc`.
Enquanto o gate está desligado nada disso tem efeito para o usuário — a fonte não aparece, não é
selecionável e não cobra.

Certidões **judiciais** ficam **fora do `CERTIDOES_BADGE`** de propósito: não alteram o rollup de
regularidade fiscal nem o Score Fiscal. A classificação textual reusa `CertidaoBadge`.

### 4.5 Advocacia — relação processual (fontes de lista)

Diferente das certidões: a resposta é uma **relação** de processos onde o CPF/CNPJ é parte, não um
documento com veredito. Normalizadas por `FonteListaInfoSimples` (Negativa = nada consta ·
Positiva = N processos). Nestes, **`token` é o único param marcado obrigatório**; cpf/cnpj é a chave
natural de busca.

| Fonte | Slug | Params | Contrato | Preço |
|---|---|---|---|---|
| `tjsp_primeiro_grau` | `tribunal/tjsp/primeiro-grau` | `cpf`/`cnpj`; `pagina` (**25/página**); `parte`/`processo`/`oab`/`advogado`/`rg`/`cda`/`carta_precatoria`/`documento_delegacia` | ✅ `data[0]`: `processos[]` + **`pagina_atual`** + **`paginas`**. Item: `processo`, `classe`, `assunto`, `foro`, `vara`, `juiz`, `apensado`, `distribuicao`, `controle`, `area`, `valor_acao`, `normalizado_valor_acao`, `outros_numeros`, `advogado`, polos conforme a classe (`autor`, `exectdo`, `reqte`, `reqdo`, `fiadterc`, `indiciado` — não aplicáveis vêm `null`), `ultimas_movimentacoes`, `peticoes_diversas`, `incidentes`, `apensos`, `audiencias`, `historico_classes`. Comprovante **`.html`**. Smoke: 25 processos e `paginas = 40` | **0,20** |
| `tjsp_segundo_grau` | `tribunal/tjsp/segundo-grau` | idem, trocando `parte`→`nome_parte` e `processo`→`numero_processo`, **sem `cda`** | ✅ ⚠️ `lista_processos[]` **é lista de STRINGS**, não de objetos + **`numero_paginas`** (≠ `paginas` do 1º grau) + detalhe de UM processo no mesmo nível: `numero_processo`, `classe`, `assunto`, `area`, `relator`, `orgao_julgador`, `secao`, `origem`, `valor_acao`, `volume_apenso`, `partes[]{tipo_participacao,nome_parte,advogados[]}`, `movimentacoes[]{data,descricao}`, `julgamentos`, `composicao_julgamento`, `dados_primeira_instancia`, `peticoes`, `subprocessos_recursos`, `apensos_vinculados`. Três armadilhas em [§5.9](#59-tjsp-2º-grau-três-armadilhas-do-corpo-real) | **0,20** |
| `tjmg_processos` | `tribunal/tjmg/processo` | `cpf`/`cnpj`/`nome_parte`/`nome_advogado`/`numero_processo` — **só `token` é obrigatório** | ✅ **NO AR 2026-08-24** (`TjmgProcessosFonte`, grupo `processual`). Acervo **PJe** (`pje-consulta-publica.tjmg.jus.br`). ⚠️ **NÃO é certidão** — não há veredito nada-consta; é relação processual, e o TJMG não publica certidão pelo provedor. Shape misto igual ao TRF2/TRF5: `data[0]` traz `lista_processos[]` como **lista de STRINGS** (números sem máscara) **+ o drill de UM processo no mesmo nível**: `numero_processo` (mascarado), `classe_judicial`, `assunto`, `data_distribuicao`, `jurisdicao`, `orgao_julgador`, `processo_referencia`, `polo_ativo[]{nome,cpf_cnpj,oab}`, `polo_passivo[]{nome,cpf_cnpj}`, `outros_interessados[]{participante,procuradoria,situacao}`, `movimento_processo[]{data_hora_movimentacao,descricao}`, `site_receipt`. **Sem `paginas`/`total`** — não prometer completude | 0,20 |
| `trf2_processos` | `tribunal/trf2/processo-eproc` | `cpf`/`cnpj`/`nome_parte`/`numero_processo`/`oab` | 📄 `data[0]`: `processos_lista[]` (`numero_processo`, `autor`, `reu`, `assunto`, `ultimo_evento` — ⚠️ `assunto`/`ultimo_evento` vêm **vazios** na lista, só preenchem no drill) + `processo{}` (drill do 1º, ~31 campos). Acervo **eproc** (RJ/ES), ≠ `tribunal/trf2/processo` (Apolo, antigo) | **0,20** |
| `trf5_processos` | `tribunal/trf5/processo` | `processo`/`originario`/`parte_advogado`/`cpf`/`cnpj`/`oab`/`oab_uf` — **sem `nome_parte`** | 📄 `data[0]`: `lista_processos_encontrados[]` (`processo`, `classe`, `datahora_movimento`, `ultimo_movimento`, `partes[]{parte_tipo,parte_nome}`) + `primeiro_processo_listado{}`. AL/CE/PB/PE/RN/SE | **0,20** |
| `tjrj_eproc_processos` | `tribunal/tjrj/processo-eproc` | `cnpj`/`cpf`/`nome`/`numero_processo`/`oab`. **Não exige comarca/competência** (≠ `tribunal/tjrj/processo`) | ✅ **MEDIDO 2026-08-01, dois modos.** Por DOCUMENTO: `lista_processos[]` (**1000** itens na Light — `numero_processo`, `autor`, `reu` por extenso; `assunto` e `ultimo_evento` **vazios nos 1000**), `lista_partes` vazia, `processo` **null** → **sem movimentação**. Por NÚMERO: relação vazia + `processo{}` com `numero_processo`, `data_autuacao` (`dd/mm/aaaa HH:MM:SS`), `situacao`, `classe_acao`, `juiz`, `orgao_julgador{nome,email,telefone}` (**objeto**), `assuntos[]{codigo,descricao,principal:"Sim"}` (**string**, não bool), `partes_representantes{papel:[[parte,advogado…]]}` (**CNPJ mascarado**), `processos_relacionados`, `informacoes_adicionais` e **`eventos[]`** (`evento`,`data_hora`,`descricao`,`usuario`,`documentos[]`). Comprovante `.html`. ⚠️ **1000 é teto silencioso** — sem `total`/`paginas`; não prometer completude | **0,24** (≠ os 0,04 listados) |
| `trt_processos` | `tribunal/trt/processo` | **`grau` (1\|2) + `numero_processo`, ambos obrigatórios. NÃO aceita cpf/cnpj** — é drill por número, não busca por parte | ✅ **MEDIDO 2026-08-01** (`200`, R$ 0,20, 2,9s). `data[0]` tem 5 chaves: `detalhes{}`, `itens[]`, `expedientes[]`, `trt`, `site_receipt`. Campos do processo **aninhados em `detalhes`** (a doc pública lista soltos e induz a shape flat): `processo`, `orgao_julgador`, `data_autuacao`, `data_distribuicao`, `valor_causa`, `normalizado_valor_causa`, `assuntos[]{descricao,assunto_principal}`, `polo_ativo[]`/`polo_passivo[]`{`nome`,`tipo`,`representantes[]`}, `outros_interessados[]`, `indeferimento_justica_gratuita`. `itens[]` = **movimentações** (`titulo`, `data` `dd/mm/aaaa HH:MM`, `id_documento` nulo no público), já da mais nova p/ mais antiga. `expedientes[]` = intimações (`destinatario`,`tipo`,`meio`,`data_criacao`,`data_ciencia`). **Devolve comprovante `.html`.** ⚠️ `detalhes.processo` vem PREFIXADO pela classe (`"ACPCiv 1000100-78.2019.5.02.0037"`) e os **nomes das partes vêm abreviados** (`"R. A. S. E. R. S. A."`) — só advogados por extenso; o nome completo aparece dentro do TEXTO das movimentações. Detalhe em [§4.6.2](#462-trt-unificada--o-endpoint-que-o-monitoramento-usa) | **0,20** |
| `tse_processos` | `tribunal/tse/pje` | `cpf`/`cnpj`/`uf`/`municipio`/`ano_eleicao`/`classe_judicial`/`nome_parte`/`oab`… (13 filtros) | ⛔ marcado **"Restrito"** no painel — pode exigir habilitação do token. Resposta não colada; doc pública indica `processos[]` (`numero_processo`, `classe_judicial`, `assunto_principal`, `partes`, `uf`, `instancia`, `data_hora_ultimo_movimento`) — `chavesLista` **não confirmado** | ~0,26 |
| `mp_sp_inquerito_civil` | `mp/sp/inquerito-civil` | `cpf`/`cnpj`; a doc também aceita `nome` (+`nome_exato=0\|1`), `numero_mp`, `pagina` | ✅ `data[0]`: `data_informacoes`, `inquerito_civil`, `possui_inqueritos`, `quantidade`, `procedimentos[]{numero_mp,classe,unidade_administrativa,area,assuntos[]}`. Busca nominal e paginação **não liberadas** (homônimo + custo por página) | 0,24 |
| `carf_processo` | `carf/processo` | `cpf`/`cnpj` ou `processo`; `data_inicio`/`data_fim` opcionais (ISO) | ✅ cada item de `data[]` é um processo: `processo`, `contribuinte`, `data`, `tributo`, `andamentos[]{data,ocorrencia}`, `recursos[]{data,tipo}`. `200` de exemplo veio **sem** comprovante. Smoke `200` por número público confirmado | 0,20 |
| `comprot_processo` | `comprot/processo` | `cnpj`/`cpf`/`processo` + **`data_inicio` e `data_fim` OBRIGATÓRIOS** (ISO) | ⛔ `data[]`: `assunto`, documentos, `documento_origem`, `eprocesso`, `interessado`, `movimento_data`, `movimentos[]`, `numero`, órgãos, `posicionamentos[]`, `procedencia`, `profisc`, `protocolo_data`, `rm`, `sequencia`, `sief`, `situacao`, `tipo`, `uf`. **Pausado na origem** (três `615` seguidos) + falta UI de período | 0,20 |
| `cade_processos` | `cade/processos` | `processo`, `query`, `interessado_remetente`, `pagina` (default 1), `tipo_pesquisa` | ✅ **valores exatos** de `tipo_pesquisa`: `processos`, `documentos gerados`, `documentos externos` (omitido = os três). **Não há busca por CPF/CNPJ.** `data[]`: `pagina`, `total_paginas`, `andamentos[]{datahora,unidade,descricao}`, `data_registro`, `interessados`, `processo`, `protocolos[]{documento,tipo,data,data_registro,unidade}`, `tipo`, `mensagem`, `codigo_autenticidade`, `url`. Smoke `200`, `data_count=6`, 6 comprovantes | 0,24 |
| `cvm_processo_administrativo` | `cvm/processo-administrativo` | `numero_processo`, `nome`, `cpf` ou `cnpj` | ✅ `data[0].lista_processos[]` (`processo`, `objeto`, `ementa`, `acusados`) + `primeiro_processo_listado{}` (`numero_processo`, `assunto`, datas, `encarregao_instrucao_processo` **[grafia exata da origem]**, fase/subfase, localização, `movimentos[]{data,sub_fase,local}`, `acusados[]{acusado,situacao_acusado_processo,data}`). ⚠️ o detalhe pertence **só ao primeiro** listado. `errors[]` veio com mojibake no `612` — não propagar à mensagem pública | 0,20 |
| `cnj_seeu_processos` | `cnj/seeu/processos` | `cpf`/`cnpj`; doc também aceita `nome_parte` (+`nome_mae`), `numero_processo` | ⛔ `data[0].processos_encontrados[]` (`numero_processo`, `partes[]{nome,valor}`, `data_distribuicao`, `classe_processual`) + `primeiro_processo{}` (`movimentacoes[]{sequencia,datahora,evento,movimentado_por}`, `informacoes_gerais{comarca,competencia,autuacao_datahora,juizo,distribuicao_datahora,juiz,extinto}`, `partes{polo_ativo[],polo_passivo[],terceiros[]}`). **Execução penal = dado sensível**: exige gate público **+** `ADVOCACIA_CNJ_SEEU_PROCESSOS_HABILITADO` + DPIA/RIPD | 0,24 |
| — | `tribunal/tjsp/colegio-recursal` | `cpf`, `rg`, `nome_parte`, `nome_advogado`, `oab`, `numero_processo`, `pagina`, `secao` — **sem `cnpj`** | 📄 **decidido não implementar**: juizados por CPF é caso de uso de PF, não do vertical PJ atual. Resposta traz `total_processos_encontrados`, mas a doc pública não separa relação de drill | — |

### 4.6 Certidões judiciais em 2 etapas (pedido → obter)

**Gate de credencial:** TJSP e TJSC exigem **login GOV.BR ou certificado A1**. TJRJ, TJMS e TRF3
**não** exigem.

**Chaves de correlação pedido→obter** (persistir TODAS em `certidao_pedidos.correlacao`):
TJRJ `numero_requerimento` · TJMS `numero_pedido`+`data_pedido`+cpf/cnpj · TRF3
`numero_certidao`+cpf/cnpj · TJSP e TJSC `numero_pedido`+cpf/cnpj.

**Prazos declarados pela origem:** TJRJ até 8 dias úteis · TJSC até 5 dias úteis · TJSP não informa
· TJMS não informa · TRF3 imediato (resultado na etapa 1).

#### TJSP — `pedido-civel` → `obter-cert-1grau` ⛔ GOV.BR/A1

> **⚠️ ATUALIZADO 2026-08-02 — o diagnóstico de 2026-07-31 está SUPERADO.** O `620` das duas fontes
> era lido como "autorização GOV.BR de 1ª vez pendente". **Não é mais.** Reteste pago (R$ 0,52,
> alvo `63112970000107`, empresa própria do dono):
>
> - **TJSC: `200`** na etapa 1 (`numero_pedido: 7253495`). A credencial GOV.BR de sistema
>   **funciona** — o que bloqueava foi resolvido em algum momento entre 07-31 e 08-02.
> - **TJSP: `620` billable, mas com OUTRA mensagem** — `"Já existe(m) pedido(s) com os dados
>   informados para o(s) tipo(s) de certidão: Comarcas e Turmas Recursais (Primeiro Grau) - Cível.
>   Aguarde o processamento do pedido atual."` Isto é **prova de que a credencial passa**: a
>   requisição chegou ao tribunal e foi recusada por DUPLICIDADE do pedido protocolado no smoke de
>   07-31 — que **2 dias depois seguia pendente**.
>
> **🔴 O smoke de fonte de 2 etapas protocola pedido REAL e NÃO persiste `certidao_pedidos`**
> (`consulta:smoke-fonte` não grava de propósito). Consequência medida: existem **pedidos órfãos**
> em tribunal, sem registro nosso e sem ninguém para colhê-los —
> **TJSP** (protocolado 2026-07-31, nº desconhecido, nunca capturado) e
> **TJSC nº 7253495** (protocolado 2026-08-02, tipo "Comarcas e Turmas Recursais (Primeiro Grau) -
> Cível", CNPJ `63112970000107`, colhível pela etapa 2 em até 5 dias úteis).
> Antes de smokar 2 etapas de novo: ou anotar o `numero_pedido` aqui, ou ensinar o comando a criar
> o `CertidaoPedido`.
>
> **E confirma o desligamento de 2026-07-31 como acerto.** O TJSP aceita a etapa 1 (que é onde a
> cobrança acontece) enquanto `tribunal/tjsp/obter-cert-1grau` está **INDISPONÍVEL** na origem
> (painel de status, 2026-08-01) — cobra-se o pedido e não há como entregar a certidão. É
> literalmente o pior caso que matou o pedido 2 do lote 267.

Etapa 1 (R$ 0,06 adicional, real ~0,26). Idem `tribunal/tjsp/pedido-criminal` (sem `instancia`).

**A irmã CRIMINAL — `pedido-criminal`, implementada em 2026-09-10.** Mesmos params da tabela abaixo
**menos `instancia`**, mesma credencial, mesma etapa 2. É a `certidao_tjsp_criminal_eproc`
(`TjspCriminalEprocFonte`), e o que ela responde no produto são as linhas **A52/A118** do
[checklist de antecessores](../../verticais/imobiliaria/anexo-antecessores-sp.md#eproc).

✅ **PROVADA ponta a ponta no mesmo dia — R$ 0,52, certidão 2515707.** Ledger em
[`smokes.md`](smokes.md#2026-09-10--certidao_tjsp_criminal_eproc-a52a118--r-052-linha-fechada).

| Param | Obrig. | Nota |
|---|---|---|
| iguais aos do `pedido-civel` acima | | `email`, `finalidade`, PF `cpf`+`nome` · PJ `cnpj`+`razao_social`+`pais`+`uf`+`municipio` + credencial |
| `instancia` | ⛔ **não existe** | mandar arrisca `607`, **billable** |

Saída da etapa 1: **`numero_pedido`**, `tipo_certidao`, eco do pedido, `site_receipt`. Etapa 2:
`tribunal/tjsp/obter-cert-1grau`, o MESMO do cível — **exercido e confirmado no criminal**
(`200`, R$ 0,24, colheu na 1ª conferência). Ele é o download do PORTAL, não do produto.

- 🔴 **O preço da etapa 1 é R$ 0,28, não os R$ 0,26 do `pedido-civel`.** Herdar o número da irmã
  subestima o ciclo em R$ 0,06, e o piso do Corporativo (R$ 0,40) já fica abaixo dos dois.
- 🔴 **Só o PDF diz por qual acervo a certidão responde — o payload NÃO diz.** O documento imprime
  *"pesquisando os registros de distribuições de AÇÕES CRIMINAIS **no sistema eproc**"* e
  *"**Necessário complementar com a Certidão de Distribuição de Ações Criminais SAJ SGC**"*. Logo é a
  outra metade do 1º grau criminal, e não duplicata do `modelo=6`.
- ✅ `tipo_certidao` ecoa `"Comarcas e Turmas Recursais (Primeiro Grau) - Criminal"` — útil, mas
  nomeia a INSTÂNCIA, não o sistema. Não substitui abrir o arquivo.
- 🟢 100% / 43 s no snapshot de status do painel (2026-08-29), ao lado do `pedido-civel` (100%/37 s).

**Formulário real conferido em 2026-07-31** (`certidoes.tjsp.jus.br/pedidoCertidao`, página colada,
custo zero): `instancia` bate (1 = Comarcas/Turmas Recursais · 2 = Tribunal de Justiça);
**`finalidade` é campo LIVRE de texto, não `<select>`** — grafia exata não é risco aqui;
**terceiro e PJ são fluxo à parte** (botão próprio — o formulário padrão vem pré-preenchido com o
titular do login, então **o requerente registrado é sempre o dono da credencial**); e **todo campo
pessoal tem escape "Declaro não conhecer…"** (RG, órgão expedidor, nacionalidade, estado civil,
filiação, nascimento, endereço), que é o motivo de o contrato pedir só `cpf`+`nome` para PF.
⚠️ `municipio` e `uf` são `<select>` no formulário ("Escolha um município"; estado por NOME, "SÃO
PAULO") — grafia é o risco de `607` que sobrou.

| Param | Obrig. | Nota |
|---|---|---|
| `email` | ✅ | |
| `finalidade` | ✅ | ex.: "Confirmação" |
| `cpf`+`nome` | PF | |
| `cnpj`+`razao_social`+`pais`+`uf`+`municipio` | PJ | |
| `instancia` | — | 1 = Comarcas/Turmas Recursais (default) · 2 = TJ 2º grau (só no cível) |
| `login_cpf`+`login_senha` **ou** `pkcs12_cert`+`pkcs12_pass` | ✅ | GOV.BR ou A1 |

Saída: **`numero_pedido`**, `tipo_certidao`, eco do pedido, `site_receipt` (protocolo).

**Etapa 2 — há DUAS, e a que usamos é a que está quebrada** (painel colado em 2026-08-29):

| Slug | Ação no site | Preço | Estado |
|---|---|---|---|
| `tribunal/tjsp/obter-cert-1grau` | Download da Certidão de 1º Grau | R$ 0,24 (medido) | 🟢 **VOLTOU em 2026-09-08** — ver nota abaixo |
| `tribunal/tjsp/obter-certidao` | `esaj.tjsp.jus.br/sco/**realizarDownload.do**` | R$ 0,20 | 🟢 **100% / 1,0 s** |

🟢 **A etapa 2 VOLTOU — medido em 2026-09-08.** Sonda barata que protocola NADA: chamar
`obter-cert-1grau` com um `numero_pedido` inexistente. Voltou **`608`** (*"Não existe pedido com
esse número ou o CPF/CNPJ está incorreto"*), que é erro de NEGÓCIO — a origem processou. Enquanto
estava fora, a resposta era `615`. Distinguir os dois é o teste, e ele custa uma chamada em vez do
par pedido+download. ⚠️ **O preço real é R$ 0,24, não os R$ 0,04 do painel.**

Consequência de produto: o bloqueio que desligou `certidao_tjsp` em 2026-07-31 **acabou**, e em
2026-09-10 ela **VOLTOU À VITRINE** como *"Certidão Cível TJSP — eproc (1º grau)"*.

🔴 **CORRIGIDO em 2026-09-10 — esta nota dizia o contrário, e estava errada.** Ela afirmava que
*"reativá-la para 1º grau seria vender de novo o que a família `pedido-certidao` já entrega melhor"*.
**Não é a mesma certidão.** `pedido-certidao` fala com `esaj.tjsp.jus.br/sco` = **SAJ SGC**;
`pedido-civel` fala com `certidoes.tjsp.jus.br` = **eproc**, e o rótulo do `instancia=1` naquele
formulário (*"Comarcas/Turmas Recursais"*) é o nome exato que o TJSP dá à certidão do eproc de 1º
grau. São **bases diferentes**, e desde 31/03/2025 o próprio TJSP manda **complementar** uma com a
outra. Logo `instancia=1` não é duplicata: é a metade que falta. Ver
[`../../verticais/imobiliaria/anexo-antecessores-sp.md`](../../verticais/imobiliaria/anexo-antecessores-sp.md#eproc).

`obter-cert-1grau`: `numero_pedido`✅ + `cpf`/`cnpj`. Saída: `nada_consta`, `numero_certidao`,
`data_emissao`, `tipo_certidao`, `instancia`, `mensagem`, `site_receipt` (PDF). Sem `data_validade`.

`obter-certidao` (contrato do painel, 2026-08-29): `numero_pedido`✅ + `cpf`/`cnpj` +
**`pedido_data`** (ISO `aaaa-mm-dd` — o texto do painel exige zeros e recusa `1985-4-22`; o eco do
`header` mostra `d/m/Y`, que é renderização, **não** o formato de entrada — mesma pegadinha do
`data_pedido` do TJMS). Saída: `certidao_codigo`, **`conseguiu_emitir_certidao_negativa`**,
`emissao_data`, `mensagem`, `numero_pedido`, `site_receipt`.

🔴 **Os nomes dos campos DIVERGEM entre as duas.** `certidao_codigo` ≠ `numero_certidao`,
`emissao_data` ≠ `data_emissao`, e o veredito vem como `conseguiu_emitir_certidao_negativa` em vez
de `nada_consta`. Trocar de etapa 2 é trocar o mapeamento inteiro, não só o slug.

🔴 **A flag `nada_consta` desta família CHEGA ERRADA, não só ausente — medido em 2026-09-08.**
`var_dump` no pedido 2488753: `nada_consta => bool(false)` numa certidão cuja frase diz *"verificou-se
que NÃO CONSTA processo em andamento neste Tribunal"*. Não é omissão, é valor errado. A regra da §4.8
("flag ≠ veredito") passou a viver em código, no trait `Fontes\Concerns\VereditoNadaConsta`: **o
TEXTO da certidão decide, a flag só vale no `true`, e `false` sozinho é INDETERMINADO**. Auditadas
junto: `certidao_tjms` (o `?? false` acusava por OMISSÃO) e `certidao_trf3` (o `?? true` inventava
nada-consta). ⚠️ **O TJSC ficou de fora de propósito** — lá o campo é
`conseguiu_emitir_certidao_negativa`, e `false` COM certidão emitida é positivo de verdade;
generalizar transformaria o achado pago em INDETERMINADO.

🔴 **`conseguiu_emitir_certidao_negativa: false` NÃO é "Positiva".** É falha de emissão →
INDETERMINADO, mesma regra do `pref/sp/sao-paulo/iptu`, do `PgeSpCndtFonte` e do `antecedentes_sp`.
Afirmar "consta" a partir desse `false` acusaria o alvo numa fonte paga.

🔴 **`obter-certidao` NÃO devolve `tipo_certidao` nem `instancia`.** Some a única forma de conferir,
pela resposta, se a certidão que voltou é a que foi pedida — que é exatamente o guard
`RpaTjmgProvider::exigirNatureza`, criado depois de o TJMG entregar uma certidão CÍVEL para um
pedido CRIMINAL (2026-08-28). Aqui a natureza é decidida na etapa 1 e o risco é menor, mas o
primeiro smoke tem de **abrir o PDF e conferir a natureza**, não confiar no payload.

✅ **O pareamento está resolvido: são DUAS famílias, e a nossa implementação usa a de cima.**
`pedido-certidao → obter-certidao` (o par que fecha sozinho — a etapa 1 devolve `pedido_data`, que
a etapa 2 **pede**) e `pedido-civel|criminal → obter-cert-1grau`. Não misturar as duas: o
`numero_pedido` de uma não é aceito pela etapa 2 da outra, e a etapa 1 é onde a cobrança acontece.

#### TJSP — `pedido-certidao` → `obter-certidao` 🟢 sem credencial (5 modelos)

> ⚠️ **Desde 2026-09-11 o `obter-certidao` não é mais chamado:** a conferência dos pedidos desta família sai
> pelo SAJ lido por nós (`SajCertidoesProvider`, R$ 0,00). O `pedido-certidao` segue em uso até o protocolo
> direto ser ligado. Ver [`certidoes-distribuicao-tjsp.md`](../../verticais/advocacia/certidoes-distribuicao-tjsp.md) §5.

✅ **NO AR desde 2026-08-30, provada ponta a ponta**: `TjspDistribuicaoFonteBase` + 5 filhas
(`certidao_tjsp_{falencias,inventarios,civel,criminal,execucao_penal}`), R$ 2,00 cada. Os 5 pedidos
foram protocolados e o PDF baixado na PRIMEIRA conferência. Plano e decisões:
[`../../verticais/advocacia/certidoes-distribuicao-tjsp.md`](../../verticais/advocacia/certidoes-distribuicao-tjsp.md).

Etapa 1 `tribunal/tjsp/pedido-certidao` — site `esaj.tjsp.jus.br/sco/abrirCadastro.do`,
R$ 0,04 adicional (real ~R$ 0,20), 🟢 100% / 19,5 s. **Sem GOV.BR e sem A1.**

| Param | Obrig. | Nota |
|---|---|---|
| `modelo` | ✅ | `1` falências/concordatas/recuperações · `2` inventários/arrolamentos/testamentos · `4` cível em geral (SAJ SGC) · `6` ações criminais · `7` execução criminal. **`3` e `5` NÃO existem** |
| `email_envio` | ✅ | 🔴 **1 uso a cada 30 min por endereço** — por isso cada pedido leva `certidoes-<hash>@` sobre o catch-all (`App\Support\EmailPedidoCertidao`) |
| `nome_completo` + `cpf` | PF | |
| `razao_social` + `cnpj` | PJ | |
| `rg` **ou** `cin` | 🔴 **PF, OBRIGATÓRIO** | O painel diz "opcional" e MENTE: sem um dos dois, `606` **billable** — *"O parâmetro 'rg' não pode ser vazio caso o parâmetro 'cpf' seja preenchido."* (medido). ⚠️ **RG preenchido pelo número do CPF NÃO é processado**; com `cin`, o RG sai como "DECLARA NÃO POSSUIR RG". RG de fora de SP é aceito (smoke passou com SEJUSP/MS) |
| `genero` (`M`/`F`) | 🔴 **PF, OBRIGATÓRIO** | O painel amarra ao modelo 6. Medido no modelo **7**: `606` billable — *"…caso 'modelo' seja 1, 2, 4 ou 5 para PF"* (a mensagem nem lista o 7, e cita o `5`, que o painel dá como inexistente) |
| `nome_mae` | 🔴 **modelos 6 E 7** | `606` billable — *"…caso 'modelo' seja 6 ou 7."* |
| `birthdate` (ISO) | modelo 6 | faltando qualquer um dos acima: INDISPONÍVEL sem cobrar (`faltandoPf()`) |
| `naturalidade_municipio`, `naturalidade_uf`, `nome_pai` | — | opcionais |

Saída: **`numero_pedido`**, **`pedido_data`**, `normalized_pedido_data`, `modelo` (por extenso),
`pessoa`, eco dos dados, `site_receipt`. Preço medido: **R$ 0,24**, não R$ 0,20.

⚠️ **`normalized_pedido_data` NÃO é ISO** — voltou `30/08/2026`, igual ao `pedido_data`. Quem
confiar no nome do campo manda BR na etapa 2 e leva `607`. E o eco do e-mail chama-se **`email`**,
não `email_envio` (o nome do param de ENTRADA).

Etapa 2 `tribunal/tjsp/obter-certidao` — R$ 0,20, 🟢 100% / 1,0 s, **sem credencial**:
`numero_pedido`✅ + `cpf`/`cnpj` + **`pedido_data` em ISO**. As quatro armadilhas são as descritas
logo acima (ISO na entrada · nomes de campo divergentes · `false` = INDETERMINADO, nunca "Positiva"
· sem `tipo_certidao` para conferir a natureza).

🔥 **O modelo 4 CONTÉM o 1 e o 2.** O PDF declara pesquisar "AÇÕES CÍVEIS, FAMÍLIA E SUCESSÕES,
FALÊNCIAS, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E EXTRAJUDICIAIS, EXECUÇÕES FISCAIS E JUIZADOS
ESPECIAIS CÍVEIS". As específicas só valem à parte quando o destinatário as exige pelo nome.
O TJSP **não cobra emolumento** ("Esta certidão é sem custas").

#### TJRJ — `pedido-cert` → `obter-certidao` (sem credencial)

Etapa 1 (R$ 0,06). **Disponível em até 8 dias úteis.**

| Param | Obrig. | Nota |
|---|---|---|
| `nome`, `email` | ✅ | |
| `tipo_certidao` | ✅ | `civel` · `criminal` · `fazendaria` |
| `comarca` | ✅ | **grafia EXATA do site** ("Capital", "Niteroi", "Campos", "Paraty"…) |
| `finalidade` | ✅ | **grafia EXATA** ("Aluguel", "Auditoria", "Cadastro", "Protesto"…) |
| `cpf`/`cnpj` | ¹ | |
| `inscricao_imovel`/`endereco`/`numero_endereco`/`complemento_endereco`/`bairro` | — | só certidão de imóvel |

Saída: **`numero_requerimento[]` (é array!)**, `certidao_periodo`, `finalidade`, `site_receipt`.
Etapa 2 `tribunal/tjrj/obter-certidao` (~0,20): `numero_requerimento`✅. Saída:
`conseguiu_emitir_certidao_negativa`, **`data_validade`** (`d/m/Y`), `data_emissao` (**`Y-m-d`!**),
`numero_certidao`, `situacao` ("Download efetuado"), `site_receipt`.

#### TJSC — `pedido-certidao` → `obter-certidao` ⛔ GOV.BR/A1

Etapa 1 (R$ 0,06). **Até 5 dias úteis.** Params: `instancia`✅ (1 = 1º grau · 2 = 2º grau),
`tipo`✅ (`criminal`·`civel`·`eleitoral`), `nome`✅, `uf`✅, `municipio`✅, `email`✅,
`finalidade_certidao` (default "Verificação"), `cpf`/`cnpj`, e para PF `rg`/`orgao_expedidor`/
`nome_mae`/`nome_pai`/`birthdate` (ISO), mais `login_cpf`+`login_senha` **ou** A1.
Saída: **`numero_pedido`**, `tipo_certidao`, `site_receipt`.
Etapa 2 (~0,20): `numero_pedido`✅ + `cpf`/`cnpj` → `conseguiu_emitir_certidao_negativa`,
`numero_certidao`, `data_emissao`, `hora_emissao`, `tipo_certidao`, `site_receipt`. Sem
`data_validade`.

#### TJMS — `pedido-cert` → `obter-certidao` (sem credencial) ✅ VALIDADO EM PRODUÇÃO

Etapa 1 (R$ 0,04):

| Param | Obrig. | Valor EXATO |
|---|---|---|
| `comarca` | ✅ | **grafia exata do eSAJ, Title case** — `Água Clara`, `Dourados`. A minhareceita devolve o município em CAIXA ALTA → aplicamos Title-case; exceções (acento, "do/de") vão em `advocacia.tjms.comarca_por_municipio` |
| `modelo` | ✅ | **`WEB - Ação Cível`** (não "Cível"!). ⚠️ **variar o `modelo` muda os params obrigatórios** |
| `nome_razao_social` | ✅ | |
| `email` | ✅ | caixa de sistema |
| `cpf`/`cnpj` | ¹ | |
| `rg`, `genero` (MASCULINO/FEMININO), `nome_pai`, `nome_mae`, `birthdate` (ISO) | — | só PF, conforme o modelo |

Saída: **`numero_pedido`** + **`data_pedido`** (`dd/mm/aaaa`) + `mensagem`, `modelo`, `pessoa`,
`razao_social`, `documentos`, `normalizado_*`.
Etapa 2 (~0,24): `numero_pedido`✅ + **`data_pedido`✅ em ISO `aaaa-mm-dd`** + `cpf`/`cnpj`. Saída:
`conseguiu_emitir_pdf`, `nada_consta`, `titulo`, `observacoes`, `site_receipt` (PDF). Sem
`data_validade`. ⚠️ [§5.3](#53-tjms-a-data-troca-de-formato-entre-as-etapas).

#### TRF3 — `certidao-distr` → `obter-certidao` (sem credencial)

Etapa 1 (R$ 0,04, real ~0,24). Params: `abrangencia` (1 Regional default · 2 SJ-SP · 3 TRF3 · 4
SJ-MS), `tipo` (1 Cível default · 2 Criminal · 3 Eleitoral), `cpf`+(`nome`/`nome_social`) **ou**
`cnpj`+`razao_social`, e quando a fonte pedir complemento: `nome_mae`/`birthdate`/
`tipo_documento` (1 NI · 2 RG · 3 Passaporte)/`documento`/`endereco`/`tipo_telefone` (1 fixo · 2
celular)/`telefone` (com DDD).
Saída: **`nada_consta` + `numero_certidao` já na etapa 1**, `codigo_verificacao`,
`dados_solicitacao{protocolo,…}`, `site_receipt`. **Diferente dos TJs: o RESULTADO sai na etapa 1**;
a etapa 2 (`numero_certidao`✅ + cpf/cnpj) só baixa o PDF. ⛔ `tribunal/trf3/obter-certidao`
consta **pausado** no painel.

#### TJMT — `primeiro-grau-pf`, single-call, **só PF**

R$ 0,04. Params: `cpf`✅ + `birthdate`✅ (ISO) + `tipo_certidao`✅ (1 criminal · 2 cível).
Saída: `numero`, `data_emissao`, **`data_validade` (30 dias, confirmado nas observações)**,
`titulo`, `observacoes`, `site_receipt`.

#### Consultas processuais dos mesmos tribunais (uso futuro: dossiê de litígio)

`tribunal/tjrj/processo` — **contrato MEDIDO em 2026-07-31, ver §4.6.1 abaixo** ·
`tribunal/tjsc/processo` (R$ 0,04,
shape eproc) · `tribunal/trf3/consulta-publica` (R$ 0 listado; ⚠️ **mascara CPF/CNPJ das partes**,
`12.3XX.XXX/XXXX-XX`) e `tribunal/trf3/processo` (R$ 0,04, + `uf_origem`, `cidade_origem`, datas de
autuação).

#### 4.6.1 `tribunal/tjrj/processo` — medido, e **bloqueado na origem**

Fonte `tjrj_processos` (`TjrjProcessosFonte`) — **implementada, registrada, NÃO liberada.**
12 smokes em 2026-07-31, **R$ 1,92** no ledger. Preço real **R$ 0,24**, não os R$ 0,04 listados.

**Params.** `comarca_regional` e `competencia` são **OBRIGATÓRIOS**; sem eles vem `607` billable
com `errors: ["Comarca regional é obrigatório para o tipo de origem"]`. ⚠️ O `code_message` do
`607` lista os params **envolvidos** (`ano_final, ano_inicial, cnpj, origem`), não os inválidos —
o `cnpj` foi aceito. **Ler o `errors[]`, nunca o `code_message`.** O `header.parameters` da
resposta mostra os defaults que a origem aplica: `origem=1`, `ano_inicial=2025`, `ano_final=2026`
— **janela de 2 anos**, processo mais antigo some sem `ano_inicial` explícito.

**A busca é POR COMARCA, não estadual.** Cobertura do estado inteiro = 100 chamadas. Nem a
comarca nem a competência se derivam do CNPJ (a comarca do processo não é a do domicílio da
parte), então `aplicavelPara()` devolve `false` sem as duas — INDISPONÍVEL em vez de `607` pago.

**Valores válidos** (enumerados por `608`, mandando lixo no param — 2 chamadas, R$ 0,48):

- `comarca_regional` (100): CAPITAL, BANGU, BARRA DA TIJUCA, CAMPO GRANDE, ILHA DO GOVERNADOR,
  JACAREPAGUA, LEOPOLDINA, MADUREIRA, MEIER, PAVUNA, SANTA CRUZ, ANGRA DOS REIS, ARARUAMA, ARRAIAL
  DO CABO, BARRA DO PIRAI, BARRA MANSA, BELFORD ROXO, BOM JARDIM, BOM JESUS DE ITABAPOANA, BUZIOS,
  CABO FRIO, CACHOEIRAS DE MACACU, CAMBUCI, CAMPOS DOS GOYTACAZES, CANTAGALO, CARAPEBUS / QUISSAMA,
  CARMO, CASIMIRO DE ABREU, CONCEICAO DE MACABU, CORDEIRO, DUAS BARRAS, DUQUE DE CAXIAS,
  ENGENHEIRO PAULO DE FRONTIN, GUAPIMIRIM, IGUABA GRANDE, ITABORAI, ITAGUAI, ITALVA, ITAOCARA,
  ITAPERUNA, ITATIAIA, JAPERI, LAJE DO MURIAE, MACAE, MAGE, MAGE - REGIONAL DE INHOMIRIM,
  MANGARATIBA, MARICA, MENDES, MIGUEL PEREIRA, MIRACEMA, NATIVIDADE, NILOPOLIS, NITEROI, REGIAO
  OCEANICA, NOVA FRIBURGO, NOVA IGUACU, MESQUITA, PARACAMBI, PARAIBA DO SUL, PARATY, PATY DO
  ALFERES, PETROPOLIS, ITAIPAVA, PINHEIRAL, PIRAI, PORCIUNCULA, PORTO REAL - QUATIS, QUEIMADOS,
  RESENDE, RIO BONITO, RIO CLARO, RIO DAS FLORES, RIO DAS OSTRAS, SANTA MARIA MADALENA, SANTO
  ANTONIO DE PADUA, SAO FIDELIS, SAO FRANCISCO DO ITABAPOANA, SAO GONCALO, ALCANTARA, SAO JOAO DA
  BARRA, SAO JOAO DE MERITI, SAO JOSE DO VALE DO RIO PRETO, SAO PEDRO DA ALDEIA, SAO SEBASTIAO DO
  ALTO, SAPUCAIA, SAQUAREMA, SEROPEDICA, SILVA JARDIM, SUMIDOURO, TANGUA, TERESOPOLIS, TRAJANO DE
  MORAES, TRES RIOS, VALENCA, VASSOURAS, VOLTA REDONDA.
- `competencia` (23): ACIDENTES DO TRABALHO, AUDITORIA DA JUSTICA MILITAR, CIVEL, COMBATE AO CRIME
  ORGANIZADO, CRIMES CONTRA A CRIANCA E ADOLESCENTE, CRIMINAL, CRIMINAL - JURI, DIVIDA ATIVA
  ESTADUAL, DIVIDA ATIVA FEDERAL, DIVIDA ATIVA MUNICIPAL, EMPRESARIAL, FAMILIA, FAZENDA PUBLICA,
  IDOSO, INF E JUVENTUDE - INFRATORES, INFANCIA E JUVENTUDE, JUIZADO ESPECIAL CIVEL, JUIZADO
  ESPECIAL CRIMINAL, JUIZADO FAZENDARIO, ORFAOS E SUCESSOES, REGISTRO CIVIL DE PESSOAS NATURAIS,
  REGISTRO PUBLICO, VIOLENCIA DOM E FAM CONTRA A MULHER.

> A validação é **sequencial por presença**: cada `607`/`608` revela só o próximo param faltante.
> Mandar lixo em TODOS os candidatos de uma vez economiza chamadas — foi assim que as duas listas
> saíram em 2 chamadas em vez de 4.

**🔴 Bloqueio: nunca saiu um `200`.** Toda combinação em que a parte **de fato tem** processo
devolveu `600` ("Um erro inesperado ocorreu e será analisado", `billable: false`, ~3,5s):

| alvo | comarca / competência | code |
|---|---|---|
| Light (60444437000146) | CAPITAL / CIVEL (2025-26, 2026, 2024-26) | `600` grátis |
| Light | CAPITAL / JUIZADO ESPECIAL CIVEL · BARRA DA TIJUCA · NOVA IGUACU (CIVEL) | `600` grátis |
| Light | CAPITAL / EMPRESARIAL · NITEROI / CIVEL · SAO GONCALO / CIVEL | `612` pago, nada consta |
| Petrobras (33000167000101) | CAPITAL / CIVEL · CAPITAL / EMPRESARIAL | `600` grátis |
| Petrobras | CAPITAL / FAZENDA PUBLICA | `612` pago, nada consta |
| Americanas (00776574000156) | CAPITAL / EMPRESARIAL, 2023-26 | `612` pago, nada consta |

O `600` **não** é a origem fora do ar: as mesmas partes devolvem `612` normal onde não litigam, e
o `608` de enumeração leva 11s contra os 3,5s do `600`. A automação quebra **ao montar a relação**
— ou seja, a fonte só sabe responder "nada consta". É o falso negativo que derrubou
`trf2_processos`, e cobrar por ele é pior que não ter a fonte.

**Para reabrir:** ticket na InfoSimples com os `signature` das respostas `600` (o próprio
`code_message` diz "será analisado"). Só depois de um `200` com relação cheia é que a chave entra
em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`.

> **✅ SUPERADO em 2026-08-01 pelo slug irmão.** `tribunal/tjrj/processo-eproc` responde `200` com
> relação cheia (1000 processos) e com drill por número — ver a linha `tjrj_eproc_processos` na
> tabela de [§4.5](#45-consultas-processuais-por-parte). São acervos distintos (eproc atual ×
> legado), então a `/processo` continua bloqueada e continua sem valer o ticket.
>
> **Lição que generaliza:** *"tribunal bloqueado" é conclusão sobre um SLUG, não sobre um
> tribunal.* Antes de declarar um tribunal impossível, esgotar os slugs irmãos do catálogo. Custo
> de descobrir aqui: 2 chamadas, R$ 0,48 — contra R$ 1,92 gastos provando que a `/processo` não
> serve.

#### CEAT digital — o acervo ELETRÔNICO (fonte `ceat_trt_digital`)

`tribunal/trt{n}/ceat-digital` — complementar ao físico, **endpoint e cobrança separados**.
Params: `cpf` **ou `cnpj_raiz` (8 dígitos, não `cnpj`)** — e **só isso**: `nome` e
`cpf_solicitante`, obrigatórios na maioria dos CEAT físicos, não entram aqui.

✅ **SMOKE PAGO 2026-09-09** (`60872504000123`, Itaú Unibanco Holding, TRT2): `200`, billable,
**`price: "0.24"`**, 76 ações em 57 varas, comprovante **`.html`**. `data[0]`: `certidao`,
`codigo_autenticidade`, `codigo_verificacao`, `conseguiu_emitir_certidao_negativa`, `cpf_cnpj`,
`documento`, `expedicao_datahora`, **`grupos_processos`**, `horario_emissao`, `mensagem`,
`nada_consta`, `nome`, `normalizado_expedicao_datahora`, `observacoes`,
`processos_encontrados_cpf_cnpj`, `titulo`, `total_processos`, `tribunal`, `site_receipt`.

💰 **NÃO custa R$ 0,04 — custa R$ 0,24**, o mesmo do físico. A cifra anterior saiu da listagem do
painel e nunca tinha sido cobrada; o `header.price` da chamada real diz `0.24`. Corrigido em
`advocacia.custos_provedor` no mesmo dia — declarar menos que o real subdeclara gasto no ledger
`provedor_custos`.

📐 **O agrupamento vem em `grupos_processos` na RAIZ de `data[0]`**, e não dentro de
`processos_encontrados_cpf_cnpj.lista_processos` como esta seção afirmava. É o mesmo shape PJe do
`tribunal/trt23/ceat`, então `CeatTrtFonte::mapearSucesso()` já o lê sem adaptação.

🔴 **Existe em TRÊS TRTs, não em dois.** O catálogo do painel autenticado lista
`tribunal/trt2/ceat-digital`, `tribunal/trt7/ceat-digital` e `tribunal/trt10/ceat-digital` —
**TRT2** (Grande São Paulo e Baixada Santista), **TRT7** (CE) e **TRT10** (DF/TO). A linha da §4.4
dizia "TRT10 e TRT12"; **estava errada nas duas pontas** (o TRT12 não publica o digital e o TRT2 e
o TRT7 ficavam de fora). Corrigido em 2026-09-09 contra o `catalogo.md`, que é o dump medido.

⚠️ **`cnpj_raiz` consulta o GRUPO ECONÔMICO**, matriz e filiais juntas: não dá para pedir só o
estabelecimento, e um positivo pode ser de outra unidade. Vai declarado na vitrine.

🔴 **`total_processos` desta origem conta VARAS, não processos — e `quantidade` repete o erro.**
Medido no mesmo smoke: `total_processos: 57` e `processos_encontrados_cpf_cnpj.quantidade: 57`
sobre uma relação de **76 números distintos** em 57 grupos. Confiar no campo da origem colocaria
"57 processos" ao lado de uma tabela com 76 e **subdeclararia risco trabalhista** — num produto de
due diligence é o pior desfecho depois do falso vazio. `CeatDigitalTrtFonte::mapearSucesso()`
reconta pelo que a certidão LISTA, deduplicando número repetido entre varas (ação redistribuída),
e o comprovante arquivado preserva o texto original da origem.

⚠️ A hipótese mais provável para a divergência — **não medida, não assumir** — é que
`processos_encontrados_cpf_cnpj` responda pelo documento EXATO enquanto `grupos_processos` responde
pela RAIZ consultada (grupo econômico). Fechar isso custaria uma 2ª chamada comparando raiz e
estabelecimento.

**Por que é fonte separada e não um param da `ceat_trt`:** são dois ACERVOS do mesmo tribunal
(papel e PJe) e a certidão de um não fala do outro. O checklist de due diligence paulista pede as
duas linhas — ver
[`../../verticais/imobiliaria/anexo-antecessores-sp.md`](../../verticais/imobiliaria/anexo-antecessores-sp.md)
(A64/A130).

#### 4.6.2 TRT unificada — o endpoint que o monitoramento usa

`tribunal/trt/processo` — **fonte `trt_processos`, implementada e provada em 2026-08-01** (smoke
`200`, R$ 0,20, processo 1000100-78.2019.5.02.0037 / TRT2, 2,9s). Contrato completo na tabela de
[§4.5](#45-consultas-processuais-por-parte).

**A §8.4 descartou este slug e continua certa — para o produto errado.** O argumento era "não
aceita CPF/CNPJ, só `grau` + `numero_processo`: é drill-down, não busca por parte". Verdade, e
fatal para a consulta à la carte, que se vende por documento. Só que o **monitoramento** não busca
por parte — ele reconsulta processos que o usuário já cadastrou, pelo número, para diferenciar
movimentações. Drill por número **é** o contrato de que ele precisa. Um endpoint, 22 regionais.

Consequências que viraram código:

- **`aceitaBuscaPorDocumento() === false`** (novo no contrato `FonteProcessual`). Sem isso a
  `VarreduraProcessos` agruparia por parte e mandaria `cnpj` para cá — que não devolve "nada
  consta", devolve `607` **cobrado**, sem trazer processo nenhum, em toda varredura.
- **Não entra no catálogo à la carte** (`config/advocacia.php`): não há como comprá-la informando
  um CNPJ.
- **Sem o desconto de agrupamento.** No e-SAJ uma chamada por documento cobre até 25 processos;
  aqui é 1 chamada por processo, sempre.
- **Cobertura declarada sai de `ADVOCACIA_TRT_REGIOES_PROVADAS`**, não do código. A unificada
  anuncia 22 regionais (TRT1–22 e TRT24; **TRT3/MG e TRT23/MT não existem** no catálogo), mas cada
  uma é um PJe distinto atrás da mesma fachada — e `trf2_processos` já provou que param publicado
  não é prova de índice. Hoje só **TRT2** tem `200`; as demais o `TribunalRouter` recusa **antes de
  cobrar**. Abrir uma nova = smoke + uma linha de env, sem deploy.

**Bug latente que o smoke revelou** (`PersistenciaProcessos::valorComparavel`): o diff de polos
fazia `(string)` no valor cru, o que funciona no e-SAJ (polo é TEXTO) e estourava
`Array to string conversion` no PJe (polo é LISTA de objetos) — abortando a gravação inteira, não
só o diff. Corrigido com `poloEmTexto()`, que compara **só o `nome`**: `tipo` e `representantes`
mudam com o andamento (troca de advogado é rotina) e virariam alerta de "mudança de parte".

**Movimentações colapsam por `(data, texto)`.** 178 `itens` viraram 160 linhas no acervo: a origem
repete pares idênticos (a mesma publicação sai uma vez por parte/documento). Colapsar é o certo —
duas linhas indistinguíveis para o usuário virariam alerta em dobro.

### 4.7 Integridade e buscas nominais internacionais

Estas devolvem **possível correspondência nominal**, não identidade confirmada. Todas marcam
`requer_revisao_manual=true`; ocorrência **não prova** vínculo, propriedade nem ilícito.

| Fonte | Slug | Params | Contrato | Preço |
|---|---|---|---|---|
| `ofac_sancoes` | `ofac/sancoes` | `query`✅; `country` e `min_score` (1–100) opcionais | ✅ `data[0].resultados[]{url,name,address,type,program,list,score}`. `query` recebe **só** o nome/razão social já cadastrado; `country`/`min_score` **não são enviados** sem política explícita | 0,20 |
| `onu_sancoes` | `onu/sancoes` | `query`✅; `min_score` (0–100, default 0 — extensão da InfoSimples, não existe no site da ONU) | ✅ `data[0].resultados[]{type,data_id,first_name…fourth_name,un_list_type,reference_number,listed_on,gender,submitted_by,submitted_on,comments1,nationality,nationality2,title,designation,list_type,last_day_updated,aliases,document_number,delisted_on,search_score}` + `count`, `site_origem`. ⚠️ **`count` diverge do array** no exemplo (count=1, 2 itens) → usamos `count($array)` e preservamos `count` como `contagem_origem`. `search_score` só apareceu no retorno real | 0,20 |
| `icij_offshore_leaks` | `icij/offshore-leaks` | `query`✅; `country` opcional | ✅ `data[0].entidades[]{descricao,endereco_pais,origem,url}` + `entidades_count`. **Sem score** — nada permite confirmar identidade | 0,24 |

### 4.8 São Paulo — municipal, estadual e fiscal administrativo

| Fonte | Slug | Params | Contrato | Preço |
|---|---|---|---|---|
| `pref_sp_ccm` | `pref/sp/sao-paulo/ccm` | exatamente um de `cpf`/`cnpj` | ✅ **fonte de DADO, não certidão** — inaugurou `FonteDadosInfoSimples` (`status_consulta`, sem Positiva/Negativa). `data[0]`: identificação (`ccm`, `normalizado_ccm`, `ccm_centralizador`, `cnpj`, `cpf`, `iptu_numero`), situação (`cancelada`, `cancelamento_data`, `nome`, `pessoa_juridica`, `tipo_unidade`), datas (`atualizacao_data`, `inicio_data`, `inscricao_data` + `normalizado_*`), endereço (`endereco_tipo`, `endereco_localizacao`, `endereco_bairro`, `endereco_cep`), `telefone`, `cnaes[]{codigo,descricao,tipo,data_inicio}`, `tributos[]{codigo,data_inicio,tributo,aliquota,quantidade}`. `611` = INDETERMINADO · `612` = NAO_ENCONTRADO (**não** equivale a certidão negativa). Site: `ccm.prefeitura.sp.gov.br`. Publicado só para **PJ** | 0,20 |
| `pref_sp_cadin` | `pref/sp/sao-paulo/cadin` | exatamente um de `cpf`/`cnpj` | ✅ `data[0]`: `mensagem`, `pendencias[]{orgao_responsavel,pendencias,local_para_regularizacao}`. Total = soma por órgão. ⚠️ observou-se `600` repetido para um alvo e `612` normal para outro — falha técnica dependente do alvo/caminho da origem | 0,20 | 🔁 **Desde 2026-10-01 sai pelo caminho próprio** (`cadin_sp`, [`rpa/cadin-sp.md`](../prefeitura-sp/cadin-sp.md)); a revenda volta com `CONSULTAS_PREF_SP_CADIN_PROVIDER=infosimples`.
| `sefaz_sp_cadin` | `sefaz/sp/cadin` | `cpf` \| `cnpj`, sem credencial e sem captcha | ✅ **PROVADO em smoke pago 2026-09-08** (`33000167000101`, **`612` billable R$ 0,20**, `errors: ["NÃO FORAM ENCONTRADAS PENDÊNCIAS.*"]`, comprovante `.html`). CADIN do **ESTADO** de SP — irmão do `pref_sp_cadin` (município) e do `sefaz_mg_cadin` (MG). Fonte de **relação**, não certidão: sem código de autenticidade e sem validade. ⚠️ O ramo `200` com pendência real segue **sem medição** — `chavesLista()` espelha a irmã de Minas e é hipótese; o pior caso ali é INDETERMINADO, nunca nada-consta falso | 0,20 |
| `tce_sp_apenados` | `tce/sp/certidao-apenados` | exatamente um de `cpf`/`cnpj` + **`tipo_certidao`**. 🔴 **INVERTIDO em relação ao painel: `2` = licitação/contrato/chamamento/celebração de parceria (nosso default), `1` = repasse.** Provado por 2 smokes pagos em 2026-07-30 contra CNPJ com impedimento de licitar vigente (`51093616000195`): `tipo=1` devolveu certidão de *repasse* com `nada_consta=true`; `tipo=2` devolveu "CONSTA(M) ... IMPEDIMENTO(S) DE LICITAÇÃO/..." com o apontamento. ⚠️ **A chave do array também é invertida** — em `tipo=2` o registro veio dentro de `impedimentos_repasse`; ler as DUAS | ✅ **página do painel colada em 2026-07-29, zero chamada externa.** `data[0]`: `impedimentos_licitacao_contrato_chamamento_celebracao[]{nome_beneficiario,cnpj_cpf,normalizado_cnpj_cpf,processo,orgao_apenador,data_publicacao_sentenca,data_transito_julgado}`, `impedimentos_repasse[]{orgao_apenador,processo,tipo_apenacao,observacao,data_inicio,data_termino}`, **`nada_consta` (boolean NATIVO)**, `titulo`, `mensagem`, `mensagem_documento_certificado`, `data_hora_documento_certificado_digitalmente`, `site_receipt`. ⚠️ **1 chamada = 1 `tipo_certidao`** — o exemplo do painel mostra os dois arrays, mas o param existe para escolher; buscar o outro tipo é chamada paga (nunca fan-out). ⚠️ **`nada_consta` é FLAG, não veredito** (lição do `mte_certidao_debitos`): `false` sem nenhum item = INDETERMINADO, item presente vence a flag. `611` e `612` **billable** no exemplo. Sem código de controle nem validade — a fé do print vem do `data_hora_documento_certificado_digitalmente` | **0,24 + 0,04** |
| `pge_sp_divida_ativa` | `pge/sp/divida-ativa` | `cpf`/`cnpj`; doc também aceita `cda`, `cnpj_base`, `ie`, `renavam` | ✅ `data[0]`: `cda{}` detalhada, `cdas_lista[]`, `cdas_quantidade`, `cdas_valor_total`, `site_resumo_url`, `site_receipt`. Detalhe inclui situação, saldo, processos, `receitas_debito[]`, natureza, `natureza_divida_referencias[]`. ⚠️ no exemplo positivo `site_receipt=null` e `site_receipts=[]`, mas existe **`site_resumo_url`** — preservar separado, sem presumir PDF | 0,24 | 🔁 **Desde 2026-10-01 sai pelo caminho próprio** (`pge_sp`, [`rpa/pge-sp-divida-ativa.md`](../pge-sp/pge-sp-divida-ativa.md)); a revenda volta com `CONSULTAS_PGE_SP_DIVIDA_ATIVA_PROVIDER=infosimples`.
| `pref_sp_divida_ativa` | `pref/sp/sao-paulo/divida-ativa` | **`placa`** \| **`sql`** — **não consulta por CPF/CNPJ** | 📄 `data[0]`: `dividas[]{notificacao,situacao,exercicio,tipo_debito,valor_multa,encargos,posicao,data_infracao,nr_divida}`, `nr_doc`, `placa`, `valor_ajuizado`, `valor_dividas`, `valor_encargos`, `valor_total`. ⚠️ o exemplo e a descrição oficial são de **multa de trânsito por placa**; o **shape do ramo `sql` (imóvel) é desconhecido**. Três smokes com placa fictícia deram `600` não billable | 0,20 |
| `pref_sp_valor_referencia` | `pref/sp/sao-paulo/valor-ref` | `sql`✅ + `data_consulta`✅ | 📄 `data[0]`: `endereco`, `sql`, `normalizado_sql`, `valor`, `normalizado_valor`. Valor venal de referência (ITBI). ⚠️ divergência doc × eco em [§5.5](#55-sql-do-imóvel-três-nomes-e-um-normalizado-invertido) | 0,20 |
| — | `pref/sp/sao-paulo/iptu` | `sql`✅ | ⛔ **RESTRITO (603)**. É **CERTIDÃO**, não ficha: `data[0]` = `certidao_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_data`, `validade_data`, `mensagem` → usa `FonteCertidaoInfoSimples` e alimenta `certidoes`/alertas. ⚠️ `conseguiu_emitir_certidao_negativa: false` **não** é "Positiva" — pode ser falha de emissão; ler `mensagem`, na dúvida INDETERMINADO | 0,24 + 0,04 |
| — | `pref/sp/sao-paulo/debitos-iptu` | `cadastro_imovel`✅ | ⛔ **RESTRITO**. `data[0]`: `imovel{sql,normalizado_sql,endereco}`, `lancamentos[]{ano,nl,valor_total,parcelas[]{numero_parcela,valor,vencimento,situacao}}`, `possui_debitos`. `situacao` observada: `"EM ABERTO"`; `vencimento` `dd/mm/aaaa`. ⚠️ **`site_receipt` do exemplo termina em `.html`** | 0,20 |
| — | `pref/sp/sao-paulo/iptu2via` | `sql`✅ + `parcela`✅ + `ano`✅ + `numero_notificacao`¹ | ⛔ **RESTRITO**. Emite **instrumento de pagamento**: `codigo_barras` (48 dígitos), `pix_copia_e_cola`, `contribuinte`, `data_emissao`, `data_validade`, `exercicio`, `parcela`, `valor_a_pagar`, `nr`, `nrs_disponiveis[]`, `sql`. Tratar como documento, não como dado. ⚠️ o painel ecoa **`numero_contribuinte`**, não `sql` | 0,20 |
| — | `pref/sp/sao-paulo/dados-imovel` | ver [§4.3](#43-fontes-com-credencial-do-solicitante) | 📄 `data[0]`: `ano_exercicio`, `cadastro_imovel`, **`contribuintes[]{cpf,nome,normalizado_cpf}`**, `dados_construcao{…}`, `dados_terreno{…}`, `data_emissao`, `data_validade`, `local_imovel`, `local_notificacao`, `numero_documento`, `solicitante`, `valores_calculo_iptu{…}`, `valores_metro{…}`. 🔴 **`contribuintes[].cpf` é PII** — finalidade e retenção definidas antes de persistir, mascarar em log | 0,20 |

⛔ **RESTRITO** = exige formulário aprovado pela InfoSimples antes de habilitar (`603` até lá).
**Três dos quatro endpoints de IPTU estão nesse estado** — o núcleo comercial do vertical imóvel
depende dessa aprovação, não de código.

### 4.9 Patrimônio, rural e ambiental

| Fonte | Slug | Params (o que o código envia) | Estado |
|---|---|---|---|
| `car_imovel` | `car/imovel` | `car` | ↩️ **fora da InfoSimples desde 2026-10-20**: default é o WFS do SICAR (`sicar_wfs`, R$ 0). Revenda só por env (`CONSULTAS_CAR_IMOVEL_PROVIDER=infosimples`). Contrato da revenda nunca colado |
| `car_demonstrativo` | `car/demonstrativo` | `car` | ↩️ **fora da InfoSimples desde 2026-10-20**: default é o car.gov.br + reCAPTCHA (`sicar_demonstrativo`). Revenda só por env. [SICAR](../sicar/README.md) |
| `cafir_imovel` | `receita-federal/cafir` | `cib` | idem |
| `nirf_imovel` | `receita-federal/nirf` | `nirf` **ou** `cib` | idem |
| `sncr_ccir` | `sncr/ccir` | `codigo_imovel` + `uf_sede` + `municipio_sede` + `cpf_titular`\|`cnpj_titular` + **`natureza_juridica`** | ✅ **PROVADO e VENDENDO desde 2026-08-31** — contrato colado abaixo |

⚠️ **Dívida documental conhecida:** `cafir_imovel` e `nirf_imovel` (e a revenda do CAR, hoje fora do caminho padrão) estão
implementadas e registradas, mas o contrato completo (shape de `data[0]`, semântica de 611/612,
`header.price`) **nunca foi colado**. São o primeiro alvo quando houver rodada de painel para o
vertical imóvel/rural. A `sncr_ccir` saiu dessa lista em 2026-08-31.

#### `sncr/ccir` — contrato PROVADO 2026-08-31 (12 chamadas, R$ 3,40 · ledger em [`smokes.md`](smokes.md))

| Param | Obrigatório | Valor |
|---|---|---|
| `codigo_imovel` | sim | código do imóvel no SNCR, 13 dígitos. **Não é** o `codigo_parcela` do SIGEF nem a matrícula — sai de `area_georreferenciada.codigo_imovel` do `incra/sigef/detalhes-parcela` |
| `uf_sede` | sim | UF da **sede do imóvel** |
| `municipio_sede` | sim | município da **sede do imóvel** — 🔴 **não é o do cartório**; divergir devolve `608` FATURADO |
| `cpf_titular` \| `cnpj_titular` | sim | documento do titular declarante |
| `natureza_juridica` | sim, junto do documento | 🔴 **é a natureza jurídica da RECEITA**, não "PF ou PJ" |

🔴 **`natureza_juridica` é o `<select id="selectNaturezaJuridica">` da origem, com 96 opções** — a
tabela de natureza jurídica da RFB ("Sociedade Anônima Fechada", "Empresário (Individual)",
"Cooperativa"…). A doc pública lista o param e não diz nada disso. Medições, todas FATURADAS:
ausente → `606`; `Pessoa Jurídica` → `612` *"não está disponível no site"*; `Sociedade Anônima
Fechada` (rótulo da RFB) → `200`. Para PF a única opção é **`Produtor Rural (Pessoa Física)`**.
Em produção o valor **não é perguntado**: vem da ficha cadastral gratuita que o lote já consultou.

📌 **Truque que economiza dinheiro:** o `site_receipt` de um erro de param é o **HTML da página de
origem**. Baixá-lo é grátis e traz as opções válidas do select. Em `606`/`612` de valor recusado,
leia o recibo antes de tentar outro chute.

Códigos medidos nesta fonte: `606` (param faltando) · `612` (termo fora do select) · `620`
(*"Imóvel não está ativo"*) · `608` (*"Dados informados divergentes com o cadastro"*) · `200`.
Todos com `price: 0.26`.

Shape do `200` — `data[0]`: `dados_imovel_rural`, `dados_declarante`, `dados_titulares`,
`dados_controle`, `situacao_ccir`, `siuacao_pagamento` (typo da origem), `taxa_servicos_cadastrais`,
`numero_autenticidade`, `boleto_pdf`, `site_receipt` (PDF do CCIR).

🔴 **A resposta vem de um PDF lido por extrator, e ele derrama a página inteira em alguns campos**
(`nacionalidade`, `numero_autenticidade`). E as matrículas do imóvel vêm em **colunas paralelas**
(`matricula_transcricao`, `uf_municipio_cartorio`, `cns_oficio`, `data_registro`, `registro`,
`livro_ficha`, `area`), cada uma uma string de valores separados por espaço — zipar só com
contagens iguais. `area_certificada = 0,0000` significa *nenhum georreferenciamento certificado*,
não leitura falhada.

#### `incra/sigef/parcelas` — shape do SUCESSO resolvido 2026-08-15 (implementada, com 3 defeitos)

Campos confirmados na doc pública da InfoSimples (grátis — não custou smoke). `data[0]`:

```
envelope:   resultados · resultados_retornados · paginas · paginas_retornadas
parcelas[]: codigo_parcela · matricula · cns · detentor · nome · area_ha · pagina
```

✅ **`codigo_parcela` existe** → o encadeamento para `detalhes-parcela` **funciona**. Era o bloqueio.
✅ **`matricula` e `cns` já vêm aqui**, na chamada barata de descoberta. Parte da ponte não precisa
do detalhe.

✅ **Três defeitos encontrados e CORRIGIDOS em 2026-08-15.** Nenhum aparecia com alvo "nada consta",
que era o único tipo já testado — e o teste que existia usava campos fictícios (`nome_area`, `area`),
então dado inventado passava e dado real quebraria:

| # | Defeito | Correção |
|---|---|---|
| 1 | `total_registros` lia chave **inexistente**. O envelope real é `resultados`; como `?? count($parcelas)` sempre vencia, detentor com 200 parcelas era reportado como **20** — o número exibido era o tamanho do nosso corte | lê `resultados`, com `count()` só como fallback de contrato mudado |
| 2 | Cortava em 20 **sem** expor `tem_mais_paginas`. O banner de "relação truncada" do dossiê (fiado no mesmo dia) **nunca dispararia para o SIGEF** — Petrobras outra vez, e pior: fazenda vale mais que marca | expõe `pagina_atual`, `total_paginas`, `tem_mais_paginas` |
| 3 | `PatrimonioService::deSigef()` procurava `nome_area`/`denominacao`/`nome_imovel`/`imovel`/`descricao`. O campo real é **`nome`** → toda parcela gravava **descrição vazia**, a linha do dossiê saía só com o UUID | `nome` entra em primeiro na lista |

⚠️ **`tem_mais_paginas` acende por DUAS causas, e as duas contam:** a origem tem mais páginas
(`paginas_retornadas < paginas`) **ou** o nosso teto de 20 cortou o que ela mandou. Olhar só a
paginação esconderia a segunda — e o corte é nosso, não dela.

✅ **`pagina` confirmado em 2026-08-30 na [página pública oficial da consulta](https://infosimples.com/consultas/incra-sigef-parcelas/)**,
sem chamada paga.
A mesma página diz que a automação obtém **até 5 páginas**, pois acima disso o site fica instável.
`SigefParcelasFonte` agora implementa `FontePaginada`, envia o número solicitado, mescla por
`codigo_parcela` e declara `paginaMaximaConsultavel() = 5`. Mesmo quando `paginas = 10`, orçamento,
tela e job alcançam somente 2–5; páginas 6–10 não entram na cobrança. Antes desta confirmação, o
presenter chegou a esconder corretamente a oferta quebrada que vazava “25 processos por página”
do TJSP para o SIGEF.

⚠️ **Correção de fato:** esta fonte **exige GOV.BR** (`extends FonteGovBrInfoSimples`), ao contrário
do que se afirmou antes nesta rodada. As duas do par SIGEF pedem credencial.

#### `incra/sigef/detalhes-parcela` — ✅ **NO AR 2026-08-30** (`SigefDetalhesParcelaFonte`, smoke pago 2026-08-15)

> 2026-10-07: substituída globalmente por `rpa_sigef_detalhes` após homologação
> de job novo, ficha oficial, PDF e patrimônio. Revenda exige rollback explícito. Gate independente
> `sigef.detalhes`, sem fallback implícito. O contrato abaixo é da revenda,
> não do HTML da origem. SSO existente funciona no próprio e a ficha exige
> pesquisa recente/captcha conforme [contrato INCRA](../incra/sigef.md).

> ⚠️ Este cabeçalho dizia "gated, **sem smoke**" até 2026-08-30 — errado nas duas metades. O smoke
> ESTÁ no ledger (2026-08-15, R$ 0,60, `200`, cartório+município+UF+matrícula+situação de volta) e
> a fonte foi liberada ao público em 2026-08-30. O gate que sobrava não era técnico: faltava a
> chave em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` **e** no grupo `imoveis_rural` de
> `advocacia.grupos` — as duas, porque `pronta()` e `chavesDisponiveis()` leem fontes diferentes.

Origem: `sigef.incra.gov.br/consultar/parcelas/`. `POST`, `application/x-www-form-urlencoded`.
**R$ 0,20 · `billable: true`.**

| Param | Obrigatório | Valor |
|---|---|---|
| `token` | sim | chave da API |
| `codigo_parcela` | sim | **UUID** da parcela (`11111111-1111-1111-1111-111111111111`) |
| `login_cpf` | **sim** | CPF de login no **GOV.BR** |
| `login_senha` | **sim** | senha do GOV.BR |
| `pkcs12_cert` / `pkcs12_pass` | alternativa | certificado A1 encriptado, no lugar de cpf+senha |

🔴 **Exige GOV.BR, ao contrário da irmã.** `incra/sigef/parcelas` (implementada, descoberta por
documento) é aberta; o detalhe **não é**. Usar `FonteGovBrInfoSimples` + trait `CredencialGovBr`,
credencial de sistema (`consultas.govbr.login_cpf|login_senha`) — ver [[project-consultas-govbr-credencial]].

`data[0]`:

```
identificacao_detentor[]: nome · cpf_cnpj
informacoes_parcela{}:    codigo · denominacao · area · data_entrada · situacao ·
                          responsavel_tecnico · documento_rt · mensagem
registro{}:               cartorio · municipio_uf · cnd · matricula · situacao
area_georreferenciada{}:  denominacao · situacao · natureza · codigo_imovel · numero_parcelas
vertices[]:               codigo · logitude(sic) · latitude · sigma_* · altitude · metodo_posicionamento
limites[]:                do_vertice · ao_vertice · tipo · lado · azimute · comprimento · confrontante
site_receipt
```

✅ **É a ponte SIGEF → matrícula**: `registro.cartorio` + `registro.municipio_uf` + `registro.matricula`
são exatamente os três params que `registradores/matric/pedido` exige (falta só converter o cartório
para o **inteiro ordinal**, que o `pedido` pede).

🔴 **`registro.matricula` pode existir e NÃO estar confirmada.** No exemplo do painel,
`registro.situacao = "Não confirmado"` e `informacoes_parcela.situacao = "Certificada - Sem
Confirmação de Registro em Cartório"`. Exibir a matrícula sem carregar essa ressalva afirma vínculo
registral que o próprio INCRA não confirma — é a regra 1 do `PatrimonioService` (nenhum extrator
promove vínculo). O par `registro.situacao` + `informacoes_parcela.situacao` tem que viajar junto
com o número.

✅ **Bloqueio RESOLVIDO em 2026-08-15, sem custo:** `incra/sigef/parcelas` **devolve `codigo_parcela`**
(ver acima). O encadeamento existe. O comentário *"Shape a confirmar quando um alvo COM parcela
aparecer"* (`SigefParcelasFonte.php:58`) está obsoleto — o shape veio da doc pública.

O que o detalhe **acrescenta** à descoberta (que já traz `matricula` e `cns`): `registro.cartorio`,
`registro.municipio_uf`, `registro.situacao` (o "confirmado?"), `identificacao_detentor[].cpf_cnpj`,
área georreferenciada, vértices e limites. **Município e UF não existem na descoberta** — e sem os
dois o `registradores/matric/pedido` não sai. O campo que justifica a chamada é o
**`registro.situacao`**: sem ele a matrícula da descoberta é número sem status.

**Decisões da implementação:**

- **`params()` NÃO chama `parent::params()`.** A base `FonteGovBrInfoSimples` injeta `cpf`/`cnpj` do
  alvo, e este endpoint só aceita `codigo_parcela` + credencial. Param a mais é `607`, e `607` cobra.
- **`aplicavelPara()` exige `parcela_codigo` no alvo**, que vem da `sigef_parcelas` — nunca digitado.
  Sem o gate, a fonte apareceria para alvo sem parcela e a chamada voltaria `606`/`607` faturado.
- **`vertices[]` e `limites[]` são DESCARTADOS.** Centenas de pares de coordenadas por parcela, sem
  uso jurídico, inchando um jsonb que é lido em toda abertura do dossiê.
- **`municipio_uf` vem colado** (`"Caeté - MG"`) e é separado na fonte. Sem sufixo de UF reconhecível,
  a UF fica **nula** — chutar mandaria o pedido de matrícula para o estado errado.
- **`registro_confirmado` tem 3 estados.** Ausência do campo é `null`, não `false`: tratar ausência
  como "não confirmado" acusaria pendência que a origem não afirmou.
- **Não promove confiança.** O bem continua `REGISTRO_OFICIAL`. Quem lê a matrícula é a matrícula;
  aqui é o INCRA relatando o que sabe do vínculo registral.
- Presenter: registrada nos **4** pontos (`ORDEM`, `SIGLAS_DADOS` como `SIGEF-REG`, sujeito da frase,
  bucket `dados`) — o guard `TodaFonteRenderizavelTest` pegou a falta, como em [[project-fonte-dado-sem-veredito]].

✅ **SMOKE PAGO 2026-08-15 — `200`, R$ 0,30.** UUID real `dca4a53a-...` da RIO CORRENTE AGRICOLA
S/A. Devolveu `cartorio` + `municipio: Itiquira` + `uf: MT` + `matricula: 4528` +
`registro_situacao: "Não confirmado"`. Ledger: [`smokes.md`](smokes.md).

🔴 **Três achados que o contrato do painel não antecipava:**
1. A `matricula` da DESCOBERTA vem suja (`"4528 (1 de 12)"`); a limpa é a **do detalhe**. Isso, e
   não só município/UF, é o que justifica a chamada.
2. `registro_situacao = "Não confirmado"` na **primeira** parcela real testada — o caso do guard
   é comum, não exceção.
3. **Detentor mascarado**: `"XXXXXXRRENTE AGRICOXXXXXX"` / `"**.*72.350/0001**"`. Máscara da
   origem, não erro de parsing — a tela não pode exibir como razão social.

Segue atrás de `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` (liberar é env, não deploy).

#### `cnj/serventias-extrajudiciais` — contrato colado 2026-08-15 (não implementado)

Origem: `cnj.jus.br/corregedoria/justica_aberta/`. **R$ 0,20 · `billable: true`.**

| Param | Obrigatório | Valor |
|---|---|---|
| `token` | sim | chave da API |
| `cns` | sim | **Código Nacional de Serventia** (ex.: `111111`) |

🔴 **Entrada é o CNS, não o município.** Este endpoint **não descobre** cartório — ele detalha um
cartório cujo CNS você já tem. A §8.2 deste doc e o roadmap da Busca de Bens o descreviam como
"descobre o cartório competente"; **está errado**. Quem lista por localidade é o slug irmão
`cnj/serventias-extrajud-lista`, cujo contrato **não foi colado**.

Consequência: **não resolve** o problema de o usuário adivinhar o número do cartório ao pedir
matrícula. Quem resolve é a `-lista`, logo abaixo.

`data[0]`:

```
atribuicoes[]                (ex.: "Registro Civil das Pessoas Naturais")
dados_cartorio{}:            codigo_cns · status_cns · denominacao · data_criacao · tipo ·
                             situacao_juridica_responsavel
localizacao{}:               uf · municipio · bairro · cep · endereco · telefone_principal ·
                             telefone_secundario · email
responsaveis{}:              responsavel · data_assuncao · substituto · data_entrada_exercicio ·
                             data_ingresso · data_nomeacao
dados_complementares{}:      forca_trabalho{} · atos[] (periodo, atos_praticados, arrecadacao,
                             normalizado_periodo_de/_ate)
decisoes_relativas_resolucao_80[]
prepostos_cadastrados_sistema_interligado[]
unidades_interligadas_maternidades_vinculadas_registrador[]
recomendacao_11_corregedoria
site_receipt
```

⚠️ **`dados_cartorio.denominacao` não é o param `cartorio` do `matric/pedido`.** Aquele quer inteiro
ordinal (`1` = 1º RI); aqui vem texto ("Oficial de Registro Civil das Pessoas Naturais do Distrito
de Sapopemba"). Derivar o ordinal do texto é heurística, não contrato.

#### `cnj/serventias-extrajud-lista` — contrato colado 2026-08-15 (não implementado)

Mesma origem. **R$ 0,20 · `billable: true`.** É **esta** que descobre cartório.

| Param | Obrigatório | Valor |
|---|---|---|
| `token` | sim | chave da API |
| `uf` | sim | sigla (`SP`, `RJ`) |
| `municipio` | sim | ver a armadilha de grafia abaixo |

`data[0].resultados[]`:

```
atribuicoes · cns · denominacao · endereco · bairro · telefone · email ·
responsavel · situacao · situacao_juridica_responsavel
```

✅ **`atribuicoes` permite filtrar o cartório certo.** Os valores vêm como trilha:
`"Registro de Imóveis -> Registro de Títulos e Documentos e Civis das Pessoas Jurídicas"`,
`"Notas -> Protesto de Títulos"`, `"Registro Civil das Pessoas Naturais e de Interdições e Tutelas"`.
Para matrícula, filtrar por `Registro de Imóveis`.

✅ Devolve o **`cns`**, que é a entrada da `serventias-extrajudiciais` (o detalhe). O par funciona:
`-lista` descobre → `-extrajudiciais` detalha.

🔴 **Grafia do `municipio` é a incógnita PAGA — e já mordeu duas vezes.** O painel ecoa
`"municipio": "SAO PAULO / SP"`, mas eco de parâmetro no `header` **não prova** o formato aceito: em
`pm/sp/licenca-bombeiros` o mesmo eco apareceu e o município **puro** passou no smoke, e em
`sivisa/sp` isso virou o toggle `ADVOCACIA_SIVISA_FORMATO_MUNICIPIO` (`simples`|`com_uf`). Repetir o
padrão aqui: **toggle de formato por env, resolvível sem deploy**. Descobrir na tentativa custa
R$ 0,20 por chute, e `606`/`607` são faturados.

🔴 **NÃO IMPLEMENTAR para escolher cartório de matrícula — já temos de graça e melhor (2026-08-15).**

O `matric/pedido` quer `cartorio` como **inteiro ordinal**. Esta API devolve `cns` + `denominacao`
em texto; mapear um no outro é heurística. Enquanto isso, `CotacaoRiDigital::opcoes($html,
'ddlCartorio')` **já lê o dropdown de cartórios do portal do ONR**, cujo texto é literalmente
`"01º RI - ..."` — e o `opcaoCartorio()` já tem o regex `/^\s*0*(\d+)\s*º/u` que extrai o ordinal.

| | `cnj/serventias-extrajud-lista` | `ddlCartorio` do ONR (já no código) |
|---|---|---|
| Custo | R$ 0,20/chamada | **R$ 0** — página pública, sem login |
| Devolve o ordinal do `matric/pedido`? | não (texto + CNS) | **sim**, é o próprio dropdown |
| Grafia de `municipio` | incógnita paga | já resolvida por `municipios()` + `municipioParecido()` |
| Cache | teria de construir | já existe, 1 semana |

Caminho certo: expor o `ddlCartorio` que já é parseado, com o mesmo cache de `municipios()`.

✅ **FEITO em 2026-08-30.** `CotacaoRiDigital::cartorios(uf, municipio, servico)` lê o dropdown
em 3 postbacks (serviço → estado → cidade — não há `btnConsultar`, não há custo), extrai o
ordinal com o MESMO regex do `opcaoCartorio()` e cacheia por (uf, município, serviço) com o TTL
de uma semana; lista vazia vive 15 minutos, para portal mudo não matar o campo até a semana que
vem. Servido por `GET /app/consulta/nova/fontes/cartorios-cartorio` (throttle próprio) e
consumido como `<datalist>` nas DUAS telas — vitrine `/app/consultas` e drawer do canvas —, com
`value` = ordinal e rótulo = texto do ONR. O campo segue **digitável**: cobertura não medida
devolve lista vazia, e travar a venda por falta de autocomplete seria pior que a adivinhação que
ele substitui. Testes: `CartoriosDoMunicipioTest` + 10 casos em `CotacaoRiDigitalTest`.

Com isto a `cnj/serventias-extrajud-lista` perde o último motivo de entrar por causa de
formulário. Sobra só o uso de diagnóstico descrito abaixo.

Onde a CNJ **ainda serve**: dado que o ONR não tem — `cns`, `responsavel`,
`situacao_juridica_responsavel` (VAGO/PROVIDO), e-mail e telefone do cartório. Serventia **VAGA**
explica pedido que atrasa, e é informação que o portal do ONR não dá. Isso é caso de uso de
diagnóstico/suporte, **não** de preencher formulário.

#### `sncr/imoveis` — contrato colado 2026-08-30 (não implementado) · 🔴 **NÃO é busca por titular**

Página pública `infosimples.com/consultas/sncr-imoveis/`, lida em 2026-08-30. **Custo R$ 0 para
descobrir isto** — nenhuma chamada foi feita.

| Param | Valor |
|---|---|
| `municipio` | município da sede |
| `uf` | sigla |

Resposta declarada na página: **`conseguiu_emitir_csv`** e **`site_receipt_csv`**. Só isso.

🔴 **A página NÃO menciona `cpf`, `cnpj`, `cpf_titular` nem `cnpj_titular`.** Isto é uma
**exportação de CSV do município inteiro**, não uma consulta por dono — e não há campo de dado
estruturado na resposta, só o arquivo e o recibo.

Consequência direta: **não existe, no catálogo InfoSimples, porta de entrada por CPF/CNPJ para o
rural NÃO georreferenciado.** A hipótese de 2026-08-30 era que a `sncr/imoveis` fosse a descoberta
que alimenta o `codigo_imovel` da `sncr/ccir` (hoje inútil justamente por falta desse código). É
falsa. Quem entra por titular no rural continua sendo só `incra/sigef/parcelas` (parcela
**certificada**, minoria do rural) e `sefaz/spu/dados-imoveis` (imóvel da União).

Isto também corrige a premissa do item 10 do §8.2 — "entrada por código de imóvel, não por
CPF/CNPJ" era suspeita de BUCKET, e já estava errada para duas das seis (`sefaz/spu/dados-imoveis`
e `/certidao-imoveis` aceitam `cpf`/`cnpj`, e é por isso que estão vendendo). Para a `sncr/imoveis`
a suspeita se confirma, com um agravante: nem por código de imóvel ela entra — entra por município.

#### `incra/sigef/requerimentos` — contrato colado 2026-08-30 (não implementado)

Página pública `infosimples.com/consultas/incra-sigef-requerimentos/`, lida em 2026-08-30, R$ 0.

| Param | Valor |
|---|---|
| `cpf` · `cnpj` | **documento do titular — aceita os dois** |
| `codigo_imovel` | endereça um imóvel |
| `protocolo` | endereça um requerimento |
| `pagina` | relação paginada |
| `login_cpf` · `login_senha` | credencial GOV.BR (mesmo par da `incra/sigef/parcelas`) |
| `pkcs12_cert` · `pkcs12_pass` | certificado A1, alternativa ao login |

⚠️ A página **não marca obrigatoriedade** em nenhum param — e a doc pública nunca marca. Na mesma
família isso já custou `606` FATURADO duas vezes (`sncr/ccir`). Obrigatoriedade só se descobre em
smoke, e o guard local vem antes dele.

O que ela acrescenta à `incra/sigef/parcelas`, que já vendemos: a `parcelas` lista a parcela
**certificada**; esta lista o **requerimento de certificação**, isto é, o georreferenciamento em
ANDAMENTO. Alvo com fazenda em processo de certificação aparece aqui e não lá. Cobertura estreita,
mas o desenho é o já dominado (`FonteGovBrInfoSimples`, credencial do solicitante, paginação).

🔴 **`pagina` = fonte paginada.** Cada página é chamada PAGA — vale a regra da casa: trazer a
página 1, expor `tem_mais_paginas` e cobrar a expansão como ação explícita. Nunca fan-out.

🔴 **Dois "endpoints de imóvel" são de VEÍCULO** — não plugar no vertical imobiliário:
`diario-oficial/sp/valor-venal` é **Valor Venal de Veículo / IPVA** (params `codigo_ipva`✅,
`ano_fabricacao`✅, `ano_consulta`¹; `data[0]` traz `fabricante`, `modelo`, `combustivel`,
`cilindradas`, `carroceria`, `faixa_ipva`), e o ramo `placa` de `pref/sp/sao-paulo/divida-ativa` é
multa de trânsito.

### 4.10 Clearance de documentos fiscais

| Uso | Slug | Param da chave |
|---|---|---|
| NF-e por chave | `receita-federal/nfe` | **`nfe`** (não `chave`) |
| CT-e por chave | `receita-federal/cte` | **`cte`** |

Custo R$ 1,00/doc no produto — **preço único**: lote e busca avulsa fazem a MESMA chamada e gravam
o MESMO snapshot. ⚠️ consulta **sem certificado mascara o CNPJ da contraparte** (zera os 5
primeiros dígitos) — ver [`../../produtos/clearance/cnpj-mascarado/`](../../produtos/clearance/cnpj-mascarado.md).

---

### 4.11 Minas Gerais — estadual e fiscal administrativo

Contratos colados do painel em **2026-08-23**, zero chamada paga, zero código. Espelha o que a §4.8
faz para São Paulo. Motivador: o pedido da UTAM (ver
[`../../verticais/utam.md`](../../verticais/utam.md)) pede cível/fiscal/criminal de **SP e MG**, e MG
era o buraco.

| Slug | Params | Contrato / gotcha | Preço |
|---|---|---|---|
| `sefaz/mg/certidao-debitos` | `cnpj` \| `cpf` \| `ie` **+ credencial GOV.BR OBRIGATÓRIA** — `login_cpf`+`login_senha` ou `pkcs12_cert`+`pkcs12_pass` | 🔴 **DUAS correções desta linha, medidas em 2026-08-28 (lote 432, `07464960000151`, Piumhi/MG) — a linha original errou nas duas pontas.** (1) **Este É o slug que consumimos**: `CndEstadualFonte::slugPara()` monta `sefaz/{uf}/certidao-debitos`; a unificada é só fallback de UF vazia. (2) **A credencial GOV.BR é OBRIGATÓRIA, não opcional** — sem ela vem `606` **billable R$ 0,28**: *"Um dos pares de parâmetros deve ser informado para login no gov.br: 'login_cpf'/'login_senha' OU 'pkcs12_cert'/'pkcs12_pass'."* Acertou só o `cep`: ele de fato **não é pedido**. ⚠️ Lição do caso: contrato colado do painel é **hipótese datada**, e "opcional" foi a palavra que custou R$ 0,28 por tentativa. Fechado por `consultas.cnd_estadual.ufs_govbr`. `data[0]`: `conseguiu_emitir_certidao_negativa`, `certidao_negativa`, `certidao_tipo`, `certidao_codigo`, `autenticacao`, `certidao_mensagem` (texto integral), `inscricao_estadual`, endereço completo, `emissao_data`, **`validade`/`validade_data`**, `pta_numero`, `situacao`. ⚠️ `site_receipt: null` e `site_receipts: []` no exemplo — o PDF fica por conta do `certidao_codigo` + site da SEFAZ | 0,24 |
| `sefaz/mg/cadin` | `cpf` \| `cnpj` | ✅ **NO AR 2026-08-24** (`SefazMgCadinFonte`). Sem credencial, sem captcha. CADIN estadual de MG — inadimplência, **não é certidão**. `data[0]`: `consta_pendencia` (bool), `nome_empresarial`, `data_emissao`, `mensagem`, `pta_relacionado[]` (lista de **escalares** `00.000000000.00`), `site_receipt`. Irmão do `pref_sp_cadin` da §4.8: entra como fonte de **DADO** (`FonteDadosInfoSimples`), nunca como CND | 0,20 |
| `sefaz/mg/protesto` | `cnpj` \| `cpf` \| `ie`; `pta` opcional (sem ele volta **só o primeiro** protesto) | ✅ **NO AR 2026-08-24** (`SefazMgProtestoFonte`). 🔁 **Desde 2026-10-01 sai pelo caminho próprio** (`siare_mg`, R$ 0, [`rpa/siare-mg-protesto.md`](../sefaz-mg/siare-mg-protesto.md)); a revenda volta com `CONSULTAS_SEFAZ_MG_PROTESTO_PROVIDER=infosimples`. Protesto de dívida ativa estadual MG — **≠ protesto de cartório** (`protestos`): aqui é título da Fazenda de MG. `data[0]`: `lista_protestos[]{pta,tipo_tributo,responsabilidade}` + `protesto_detalhes{}` (`nome_razao_social`, `endereco`, `municipio`, `uf`, `vencimento_data`, `numero_identificacao`, `numero_documento`, `total`, `normalizado_total`, `normalizado_vencimento_data`) + `pta`, `site_receipt`. ⚠️ **`protesto_detalhes` pertence a UM `pta` só** — mesma armadilha do `cvm_processo_administrativo` e do `trf5_processos`: a relação é completa, o drill não | 0,24 |

**O que MG NÃO tem no provedor** (catálogo v2.2.37, busca por `tjmg`, `mg/`): **nenhuma certidão
cível/criminal ESTADUAL**. `tribunal/tjmg/processo` é relação processual, e não existe
`tjmg/pedido-*`/`nada-consta`/`cert-*`. Certidão estadual de MG = pedido ao provedor (F4 do plano
UTAM), não RPA.

## 5. Gotchas que já custaram dinheiro

### 5.1 TRF unificada entrega só por e-mail

`tribunal/trf/cert-unificada` (CJF) **nem sempre emite na hora**. Quando não emite: `200` +
`conseguiu_emitir=false` + `detalhes_certidao` vazio + `mensagem` = *"Solicitação ainda em
andamento! Aguarde a disponibilização da certidão por email em até 06 horas."*

**Não há protocolo para pollar nem endpoint de "obter depois"** — a entrega é SÓ por e-mail (o
`email` do param é a caixa de **sistema**, `advocacia.email_solicitante`, nunca a do usuário).
Tratamento: status **`Em andamento`** (badge âmbar pendente, **não** indeterminado), mensagem
reescrita sem "veja seu e-mail", e `CertidaoRegistro` **não** grava pendente como emitida. A
cobrança se mantém (200 billable).

Veredito quando emite = **conjunção** dos TRFs: `detalhes_certidao.tribunais{trf1..trf5{
conseguiu_emitir_certidao_negativa}}` — **um único TRF sem negativa torna a certidão Positiva**
(apontar qual). Não há `tipo` nem `data_validade` no bloco.

**Abrangência real (medida no PDF, não na doc):** o comprovante de 25/07/2026 (CPF 084…78, código
`8XWS.E0SK.LO0O.EPUR.VNU1`) traz **uma folha por região** e saiu com **TRF1, TRF2, TRF4 e TRF5** —
sem TRF3 (não respondeu naquela emissão) e **sem TRF6 em nenhuma emissão observada**, coerente com
`tribunais` só devolver `trf1..trf5`. Consequências que a vitrine precisa dizer (chip
`TRF1 a TRF5` em `advocacia.catalogo_fontes.certidao_trf.especificidades`): **Minas Gerais fica
fora** e a certidão **pode sair parcial** — quem não responde some do PDF em vez de bloquear a
emissão. `tipo=1` fixo ⇒ só cível (não cobre criminal nem eleitoral).

### 5.2 CEAT: params variam por TRT

- **TRT2 (SP):** `nome`✅ (razão social) + `cpf`/`cnpj`.
- **TRT24 (MS):** além de `nome`, exige **`cpf_solicitante`** — CPF de **quem PEDE**, não do
  consultado. Sem ele: `606 "CPF do solicitante é obrigatório"` (**billable**).
- 🔴 **O contrato muda TRT a TRT — medido nos 23 com CEAT em 2026-09-11** (smoke pago, CNPJ da
  empresa própria, `consulta:smoke-fonte ceat_trt --user=<dono>`; ledger em [`smokes.md`](smokes.md)).
  O `607` traz sempre a mesma frase: *"Apenas um dos parâmetros deve ser informado: 'nome', 'cpf' ou
  'cnpj'."*

  | Contrato | TRTs | Prova |
  |---|---|---|
  | **documento SOZINHO** | 4 · 6 · 7 · 8 · 9 · 10 · 12 · 13 · 14 · 17 · 19 · 23 | `607` com nome junto, `200` sem ele |
  | documento sozinho, sem o `200` final | 16 · 20 | `607` com nome junto; o remedir deu `605` (timeout, não cobrado) |
  | **documento + `nome`** | 1 · 2 · 11 · 24 | `200` com os dois |
  | **`cpf_requerente` + `nome_requerente`** | 18 | `606`: *"'cpf' ou 'cnpj', 'cpf_requerente' e 'nome_requerente' devem ser informado"*; o remedir com os params novos deu `609` (passou da validação, a origem não respondeu) |
  | sem medição (origem) | 3 (`615`) · 5 (`600`) · 15 (`600`) · 21 (`605`) | nenhum cobrado |
  | sem CEAT | 22 | — |

  Em código: `CeatTrtFonte::TRT_IDENTIFICADOR_EXCLUSIVO` e `TRT_REQUERENTE` são **lista medida** —
  só entra TRT com a resposta observada, nunca por parentesco nem pela maioria: o `nome` já foi
  exigido com `606` (lote 260), e retirá-lo de todos trocaria `607` por `606` nos TRTs que o exigem.
  O requerente do TRT18 é o **dono da conta** (`users.name` + `sobrenome`), injetado por
  `App\Support\SolicitanteConta`, a mesma leitura do `cpf_solicitante` no job, no backfill e no smoke.
  ⚠️ **`607` não prova que a origem está de pé** — é validação de parâmetro do provedor. TRT7, TRT8 e
  TRT11, pausados em `CONSULTA_CEAT_TRTS_INDISPONIVEIS` desde 2026-07-29, só foram provados de volta
  pelo `200`. Antes da medição, os `607` do TRT23 e do TRT12 saíram em lote de cliente pagante
  (lotes 478 e 622).
- **Decisão:** `cpf_solicitante` = CPF do **dono da conta** (`users.cpf`), injetado pelo
  `ProcessarConsultaJob` em todo lote e enviado **sempre** — TRTs que não exigem ignoram (validado:
  TRT2 aceitou com o param extra). Sem CPF no perfil → CEAT **INDISPONÍVEL sem cobrar**.
  ⚠️ `cpf_solicitante` **não** está no allowlist de `_alvo_contexto` (não é dado do alvo, é a
  identidade de quem pede): quem re-executa a fonte fora do job — `consultas:backfill-fonte` — tem
  de reinjetá-lo do dono da conta, senão manda vazio e compra um `606`.
- **Slug por UF**, com exceção conhecida: `tribunal/trt6/certidao` (PE) foge do padrão
  `tribunal/trt{n}/ceat`.
- **SP tem dois TRTs.** `CeatTrtFonte::SP_TRT2_MUNICIPIOS` lista os 46 do TRT2 (Grande SP, Ibiúna,
  Baixada Santista menos Mongaguá/Itanhaém/Peruíbe); **todo o resto do estado é TRT15/Campinas**.
  Mandar o interior para o TRT2 devolvia **negativa falsa** por R$ 1,00 cobrado.
- 🔴 **TRT15 positivo NÃO manda os processos** (smoke pago 2026-09-24, ver `smokes.md`): a resposta traz
  só `conseguiu_emitir_certidao_negativa: false`, código, validade e a frase "foram encontrados os
  seguintes processos:" — a lista está só no PDF. `CeatTrtFonte::completarComComprovante()` (contrato
  `FonteLeComprovante`) lê os números CNJ do comprovante arquivado, em PHP (os workers não têm
  `pdftotext`).
- 🔴 **A SAÍDA TAMBÉM MUDA POR TRT — são duas famílias, sem campo em comum além de `nada_consta`:**

  | | família TRT2 | família PJe (TRT23) |
  |---|---|---|
  | número | `numero_certidao` | `codigo_verificacao` |
  | emissão | `normalizado_expedicao_datahora` | `horario_emissao` |
  | processos | `processos_encontrados_cpf_cnpj{quantidade,lista_processos[]}` | `grupos_processos[]{vara,processos[]}` |
  | total | `total_processos` | **ausente** — conta-se a lista |
  | veredito | `conseguiu_emitir_certidao_negativa` | **só** `nada_consta` |
  | comprovante | `.pdf` | `.html` |

  Medido em 2026-09-03: o `200` do TRT23 com **onze ações trabalhistas em três varas** virava bloco
  `status: null`, `total_processos: null`, `processos_cnpj: []`. Falso vazio sobre alvo positivo —
  numa fonte de due diligence é pior que erro, porque parece resposta. `CeatTrtFonte::mapearSucesso`
  lê as duas famílias, e `nada_consta` é o fallback de status por ser o único campo comum.

  🔴 **E não são só duas.** A medição de 2026-09-11 achou variações que perdiam campo sobre um `200`:
  TRT1 (`data_expedicao`/`data_validade`) e TRT7 (`data_hora_emissao`/`data_hora_validade`,
  processos em `processos[]`) perdiam emissão e **validade** — a que alimenta o alerta de vencimento;
  TRT10 (`certidao_codigo`, `normalizado_expedicao`) perdia código e emissão; TRT17
  (`codigo_autenticidade`) perdia o código; TRT11 aninha tudo em `detalhes_certidao`. A leitura virou
  cadeia de chaves em `CeatTrtFonte::mapearSucesso`, com as respostas reais em
  `tests/Fixtures/Consultas/ceat/` e `CeatTrtFormatosTest`, que falha se uma resposta trouxer código,
  emissão, validade ou processos que o normalizador ignora.

  ⚠️ Não foi regressão: **o ramo positivo da CEAT nunca havia rodado**. A única bem-sucedida da base
  (res#1238, TRT2, 2026-08-20) era `nada_consta: true` com zero processos. Uma amostra de sucesso
  não é cobertura — validar TRT novo exige alvo POSITIVO real, e a extensão do comprovante
  (`.pdf` × `.html`) denuncia de qual família ele é.
- ⚠️ **a busca por nome pega homônimo** — o dado confiável para o CNPJ é
  `processos_encontrados_cpf_cnpj` (família TRT2) ou `grupos_processos` (PJe, que já é por raiz de
  CNPJ).
- **Emitido com `200`:** TRT1 · 2 · 4 · 6 · 7 · 8 · 9 · 10 · 11 · 12 · 13 · 14 · 17 · 19 · 23 · 24 —
  **16 dos 23**. O ramo **POSITIVO** só foi provado no TRT23 (onze ações, 2026-09-03): todos os outros
  `200` são negativos, e o item de uma lista de processos preenchida segue sem medição nesses formatos.

### 5.3 TJMS: a data troca de formato entre as etapas

A etapa 1 devolve `data_pedido` em **BR (`22/07/2026`)**; a etapa 2 exige **ISO (`2026-07-22`)**.
Mandar no formato BR devolve **`607` com `errors[]` VAZIO** — nenhuma pista no erro.
`TjmsPedidoFonte::paramsObter` converte via `App\Support\DataBr` (`Carbon::parse` leria `d/m/Y`
como `m/d/Y`).

**💰 Cada conferência é chamada PAGA (~R$ 0,24).** Fonte de 2 etapas custa `pedido + N×obter`, o que
não cabe no R$ 1,00 das single-call (polling de 12h/12 tentativas dava ~R$ 2,88 de custo contra
R$ 1,00 de receita). Mitigação em produção: backoff **1h → 4h → 12h → 24h** com **teto de 5
conferências** (`advocacia.tjms.*`); **preço da fonte = R$ 2,00**; retry técnico separado
(`615`/`605` na conferência não consome tentativa do tribunal, re-tenta em 15 s → 30 s, campo
`certidao_pedidos.tentativas_tecnicas`); job **`ShouldBeUnique` por pedido** (o agendamento por
delay e o sweep horário podiam disparar juntos e pagar 2×).

**Consequência de produto:** o TJMS fecha **100% pela API** (baixamos o PDF no `obter-certidao`); o
`email` da etapa 1 é só campo obrigatório do formulário. É o **oposto** do TRF unificada, onde o
e-mail é o único canal.

### 5.4 Grafia exata de campos de formulário

`comarca`, `modelo`, `finalidade`, `tipo_certidao` de TJRJ/TJMS/TJSC precisam da **grafia exata do
site de origem** — catálogo interno hardcoded quebra silenciosamente. `birthdate` é **SEMPRE** ISO
8601 com zeros (`1985-04-22`).

### 5.5 SQL do imóvel: três nomes e um `normalizado_` invertido

O identificador do imóvel de São Paulo é **um só** — o SQL (Setor/Quadra/Lote), 11 dígitos — e cada
endpoint o chama de um jeito:

| Nome do param | Endpoints |
|---|---|
| `cadastro_imovel` | `dados-imovel`, `debitos-iptu` |
| `sql` | `iptu`, `iptu2via` (doc), `valor-ref`, `divida-ativa` |
| `numero_contribuinte` | `iptu2via` (**eco do `header.parameters`**) |

**Não é chave composta:** `ano_exercicio`, `ano`, `parcela`, `numero_notificacao` e `data_consulta`
são dimensões da consulta, não da identidade do bem. Um imóvel = um SQL.

⚠️ **`normalizado_sql` está INVERTIDO entre endpoints:** em `debitos-iptu`, `sql` vem em dígitos e
`normalizado_sql` **formatado**; em `valor-ref` é o contrário. O prefixo `normalizado_` **não**
garante forma canônica para o SQL — normalizar no OficialData (`preg_replace('/\D/','')`) antes de
gravar ou comparar. Para **valores monetários e áreas** o `normalizado_*` é confiável (sempre
`float`) e deve ser preferido: em `dados-imovel` o exemplo traz `area_total: "3.218.371.289,0 ha"`
com `normalizado_area_total: 250.0` — a string da origem é lixo, o numérico está certo.

Outra divergência doc × eco: `valor-ref` documenta `data_consulta` em ISO ("`2023-4-22` seria
inválido") mas ecoa **`"01/01/23"`**. Confirmar antes de gastar.

### 5.6 Inscrição municipal: `606` billable

Algumas prefeituras exigem `inscricao_municipal` **de entrada** (ex.: Ribeirão Preto/SP). Sem ela o
InfoSimples devolve **`606` billable**. Não é erro nem irregularidade: é limite de cobertura.

**A IM é resolvida 1× e nunca reconsultada** (o número é estável; só a certidão muda). Coluna
`inscricao_municipal` em `clientes`/`participantes`/`priv_cpf_cadastro`, resolvida por
`App\Services\Consultas\InscricaoMunicipalResolver` numa cadeia **grátis**: perfil →
cross-cadastro por CNPJ → acervo `xml_notas.emit_im`/`dest_im`. `ProcessarConsultaJob` injeta em
`$alvo['inscricao_municipal']` antes do `CndMunicipalFonte`.

**Colheita grátis:** a própria resposta da CND traz `inscricao_municipal` em `data[0]` —
`mapearSucesso` a expõe e o job grava no perfil. Também alimentam: EFD registro 0000 (IM do
declarante) e `XmlNotaImporter` (`emit_im`/`dest_im`). **Sem consulta paga dedicada de IM** — o CCM
só existe para SP capital e foi descartado como via de IM. Sem IM → CND fica `INDISPONIVEL` com
"cadastre a IM", sem cobrar.

**Informar e continuar (2026-09-30):** sem IM, o card da CND Municipal no resultado do lote à la
carte mostra um campo "Inscrição municipal". `POST /app/consulta/lote/{id}/completar-entrada`
(`CompletarEntradaFonteService`) grava a IM no cadastro do alvo, cobra o preço de venda da fonte e
roda só ela para aquele alvo — liquidação no `FecharRetryService`, igual à reconsulta. O gate
completo (IM + requerente) roda **antes** de cobrar; faltando algo, `422` com o motivo.

**São Bernardo do Campo/SP (`pref/sp/sao-bernardo/cnd`) — 606 pago no lote #815:** o param da IM
chama-se **`inscricao`** (não `inscricao_municipal`; config `cnd_municipal.param_im`) e o endpoint
exige o **requerente** em toda chamada: `requerente_cpf`, `requerente_nome`, `requerente_email`,
`requerente_telefone` (erro literal do 606). O requerente é o **dono da conta**
(`App\Support\SolicitanteConta`, o mesmo do TRT18); faltando qualquer um no perfil dele, a fonte
fica INDISPONÍVEL sem chamar. Config `cnd_municipal.requer_requerente`. ⚠️ Formato aceito do
telefone ainda não provado (enviamos só dígitos, DDD + número) — o 1º `200` fecha isso.

### 5.7 Paginação é chamada paga

`inpi/marcas-titular`, `cade/processos`, `mp/sp/inquerito-civil`, `ibama/autuacoes` e o TJSP
paginam. **Nunca percorrer páginas automaticamente** — cada página é outra chamada cobrada.
Política: buscar a página 1, persistir `pagina_atual`/`total_paginas`, expor "página 1 de N" e
vender a expansão como ação explícita (`ExpansaoPaginasService`, R$ 0,50/página, teto por
execução). `ibama/autuacoes` é o caso extremo: além de trazer só a primeira página, **cada ano é
uma chamada**.

### 5.8 Certidão CONSOLIDADA não é fonte de lista

`cgu/cnc-tipo1`, `cgu/cnc-tipo2` e `tcu/consolidada-pj` devolvem uma lista de **bases consultadas**
— uma entrada por cadastro verificado, cada uma com o próprio resultado — e **não** uma lista de
apontamentos. Tratar como lista conta as bases como se fossem ocorrências.

Foi exatamente esse o bug do `certidao_tcu`, descoberto em 2026-07-29: a classe estendia
`FonteListaInfoSimples`, que faz `total = count(registros)`; com as 4 bases limpas o normalizer
lia "4 registros" e devolvia **Positiva**. Toda consulta da fonte acusava o alvo de
irregularidade — 100% de falso positivo numa fonte paga e ligada. Os dois únicos resultados do
acervo tinham "Nada Consta" nas quatro bases e status `Positiva`; foram corrigidos por backfill.

Campo do resultado por fonte: **`situacao`** na CGU, **`resultado_consulta`** no TCU.

**Classificação em três estados (`Concerns\BasesConsultadas`), com assimetria deliberada:**

| Texto da base | Estado | Efeito |
|---|---|---|
| contém `nada consta` | limpa | — |
| contém `consta` (e não `nada consta`) | apontamento | **Positiva** |
| qualquer outra coisa, vazio ou ausente | **não classificada** | não acusa ninguém |

Só o reconhecidamente limpo conta como limpo. Texto desconhecido **não vira apontamento** — uma
base que responde "Indisponível" acusaria um alvo inocente. O pior caso passa a ser "não conclui"
em vez de "acusa quem está limpo", e nunca é "certifica sancionado como limpo".

Veredito final: apontamento → `Positiva`; senão, `conseguiu_emitir_certidao_negativa = true` →
`Negativa` (a certidão que a CGU assinou vence uma base ilegível); `false` → `INDETERMINADO`.
Quando a fonte não informa emissão (caso do TCU), decide pelas bases: todas limpas → `Negativa`,
alguma ilegível → `INDETERMINADO`. As não classificadas ficam em `bases_nao_classificadas`, à
vista na UI — é assim que a grafia real chega da produção sem chamada paga de descoberta.

**Ainda não observado em resposta real:** a grafia de um apontamento. Os quatro smokes pagos até
agora (1 CNPJ na tipo1, 2 CPFs na tipo2, e o acervo do TCU) vieram todos limpos. O classificador
não depende disso — é uma negação — mas o texto exato segue desconhecido.

### 5.9 TJSP 2º grau: três armadilhas do corpo real

- `lista_processos[]` é **lista de strings** (números), não de objetos — o normalizador genérico
  devolvia 24 registros vazios; corrigido na base com teste de regressão.
- O **detalhe não corresponde** a `lista_processos[0]` (a relação trazia `2…8.26.0000` e o detalhe
  era `1500649-95.2024.8.26.0050`) → gravado como `processo_detalhado`, sem prometer ordem.
- Campos como `peticoes`/`subprocessos_recursos` vêm como **lista de 1 string em prosa** ("Não há
  petições diversas vinculadas a este processo."), não como coleção vazia; e uma única
  `movimentacoes[].descricao` pode ter ~2 KB de boilerplate de pauta virtual.

Além disso: **1º e 2º grau são acervos separados de fato** — o CNPJ com 40 páginas no 1º grau deu
`612` no 2º. Vender só um dos dois entrega meia resposta.

---

## 6. Operacional

### Gates (do lado do OficialData)

| Gate | Onde | Efeito |
|---|---|---|
| `CONSULTAS_INFOSIMPLES_ATIVO` + `INFOSIMPLES_TOKEN` | `.env` | mestre da camada inteira |
| `advocacia.fontes_publicas_liberadas` | baked em `config/advocacia.php` **+** CSV `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` | libera a fonte na vitrine (PJ) |
| `advocacia.fontes_pf_liberadas` | CSV `ADVOCACIA_FONTES_PF_LIBERADAS` | libera **CPF** naquela fonte, via `tiposPessoaComPfValidado()` |
| `advocacia.fontes_sensiveis` | flags por fonte | dado criminal — safeguard LGPD |
| `consultas.fontes_pausadas` | CSV `CONSULTAS_FONTES_PAUSADAS` | InfoSimples pausou o endpoint na origem; some da tela sem mexer em código |

`pronta()` é a única chave; `em_manutencao` é literalmente `! $fonte->pronta()`. Fonte não-pronta
aparece cinza, não é selecionável e **não pode gerar débito**. Procedimento de ligar gate (com o
cuidado do inode do `.env`) em [`../../verticais/advocacia/`](../../verticais/advocacia/README.md).

### Serviços RESTRITOS (habilitação — `603`)

**203 dos 810 slugs do catálogo (25 %) são restritos** — exigem habilitação prévia da conta. O flag
está em [`catalogo.md`](catalogo.md) (🔒). Consultar ali **antes** de planejar uma fonte
evita descobrir a restrição só quando o `603` chega.

Concentração por família: `detran/` é **100 % restrito** (81/81), `contas/` de concessionária idem
(23/23), `senatran/` idem (12/12), `ecrvsp/` 10 de 26, `sefaz/` 26 de 137 (só os ramos de IPVA e
veículo), `pref/` 19 de 130 (IPTU e multas), `receita-federal/` 7 de 32 (a família Simples/DAS).
O padrão é claro: **o que é veicular ou emite guia de pagamento tende a ser restrito**; certidão e
consulta cadastral, não.

**Dos endpoints com contrato nesta doc, 5 são restritos** — e todos já estavam marcados ⛔ aqui,
o que valida as marcações: `pref/sp/sao-paulo/iptu`, `/debitos-iptu`, `/iptu2via`,
`tribunal/tse/certidao` e `tribunal/tse/pje`.

Erro `603` traz o link do formulário. Encoding do slug com **`%2F`** por barra.

- **`ieptb/protestos`** — ⚠️ **não habilitar: a fonte migrou para a Direct Data em 2026-08-27** (ver
  a linha `protestos` na tabela de §4.4). Formulário `https://api.infosimples.com/habilitar/ieptb/protestos`.
  Restrições: **limite de 80 req/dia por login** e risco de bloqueio da conta em
  `pesquisaprotesto.com.br`. Análise ~3 dias úteis. Pede descrição do negócio, site, como os
  clientes contratam, segmento, contatos de referência, evidência de consentimento dos titulares e
  documentos de legalização. **Solicitado em 2026-07-22.** ⚠️ **No catálogo de 2026-07-29 o slug
  já NÃO aparece com 🔒** — indício de que a habilitação saiu; o que segura hoje é a PAUSA na
  origem (`615`, `CONSULTAS_FONTES_PAUSADAS`). E, medido no contrato colado em **2026-08-24**, a
  fonte **exige credencial GOV.BR em cada chamada** — o `ProtestosFonte` não a enviava, então
  despausar sozinho renderia `608` billable. Credencial ligada em 2026-08-24 (trait
  `CredencialGovBr` + `pronta()`). **Despausar foi TENTADO em 2026-08-24 e revertido no mesmo dia:**
  o smoke com CPF real devolveu `615` ("A API foi pausada temporariamente"), **`billable: false`,
  `price: "0.0"`** — a pausa é da InfoSimples, não nossa, e o teste saiu de graça. Reabrir custa
  uma linha de `.env`; o sinal de que voltou é um `615` que pare de vir.
- **`tribunal/tse/certidao`** — `https://api.infosimples.com/habilitar/tribunal%2Ftse%2Fcertidao`.
- **`tribunal/tse/pje`** — marcado "Restrito" no painel; verificar antes do smoke.
- **`pref/sp/sao-paulo/{iptu,debitos-iptu,iptu2via}`** — restritos; bloqueiam o núcleo do vertical
  imóvel urbano.

### Fontes PAUSADAS na origem (`615`)

A InfoSimples pausa endpoints globalmente quando o site oficial está instável — **não é permissão
nem bug nosso**. Enquanto listada em `CONSULTAS_FONTES_PAUSADAS` (CSV de **chaves de fonte**), a
fonte fica `pronta()=false`: some da tela, não entra no registry, não roda, não cobra. Reabrir =
tirar do env, zero código.

**Estado runtime NÃO se lê aqui.** A verdade operacional vive em `integracao_statuses` (93 linhas,
escritas pelo breaker) e na tela `/app/status` — ver
[`../../plataforma/camada-consultas/saude-fontes/README.md`](../../plataforma/camada-consultas/saude-fontes.md).
Estado do env conferido em **2026-08-15**: `CONSULTAS_FONTES_PAUSADAS=falencias,protestos,certidao_tjrj`.

Pausados **na origem** conforme o snapshot de 2026-07-29 e relevantes para nós:
`ieptb/protestos`, `ieptb/protestos/detalhes-sp`, `tribunal/tst/banco-falencias`,
**`tribunal/tjrj/pedido-cert`** (✅ lacuna FECHADA — `certidao_tjrj` entrou no env; conferido 2026-08-15),
`tribunal/trf3/obter-certidao`, `receita-federal/situacao`, `sintegra/es`,
`pref/sp/guarulhos/cnd`, `pref/mg/araujos/cnd`, `pref/mg/juatuba/cnd`.
Detalhe e impacto por fonte: [snapshot abaixo](#snapshot-de-status-da-origem--2026-07-29-janela-de-6-h).


### Snapshot de status da origem — família Tribunais, 2026-08-01

> Leitura da página de status do painel, colada pelo Felipe em 2026-08-01, **restrita à família
> `tribunal/`**. Complementa (não substitui) o snapshot de 2026-07-29 abaixo, que é mais amplo.
>
> ⚠️ **Isto é intel de PLANEJAMENTO, não estado runtime.** Serve para decidir o que vale implementar
> (ex.: tirar o TJRS da fila) e cobre até slugs sem fonte nossa — coisa que o breaker não vê. Para
> saber se algo está fora do ar **agora**, olhe `/app/status` / `integracao_statuses`.

**A leitura mais importante é o que o rótulo NÃO diz.** A esmagadora maioria dos slugs de tribunal
— **todos os TRT, todos os TRF, `tribunal/trt/processo`, TJSP processual, TJRJ, TJSC, TJPR, TJMG,
STJ, TSE** — aparece como **"Nenhuma consulta realizada nas últimas horas"**. Isso é **ausência de
tráfego, não queda**: o painel mede o que foi consultado na janela, e ninguém consultou. Não é
sinal de saúde nem de doença, e não deve virar `CONSULTAS_FONTES_PAUSADAS`.

O que efetivamente mudou de estado:

| Slug | Status | Impacto no OficialData |
|---|---|---|
| `tribunal/tjrs/primeiro-grau` | 🔴 **INDISPONÍVEL** | Não temos fonte. **Tira o TJRS da fila de expansão** — era a linha 4 da prioridade |
| `tribunal/tjsp/obter-cert-1grau` | 🟢 **NO AR** (remedido 2026-09-08) | Etapa 2 de `TjspPedidoCertidaoFonte` **e da irmã criminal**. 🔴 **Esta célula descrevia o mundo de 2026-08-01 e ficou desatualizada:** dizia que "o pedido é aceito e o download falha" e que a `certidao_tjsp` seguia fora de `fontes_publicas_liberadas`. As duas coisas acabaram em 2026-09-10 — a fonte **voltou à venda**, com o par `instancia=1` provado pela certidão 2502822 (smoke pago R$ 0,52) |
| `tribunal/tjsp/pedido-certidao` | 🟠 instabilidade | Etapa 1 da mesma família. `pedido-civel` e `pedido-criminal` estão **100%** (37 s e 43 s) |
| `tribunal/tjsp/obter-certidao` | 🟢 100% / 0,9 s (reconferido 2026-08-29) | **Não é "visualização": bate em `realizarDownload.do`, e é candidata a substituir a etapa 2 quebrada** — contrato completo e as 4 armadilhas na §4.6 |
| `tribunal/tjgo/nada-consta` | 🟢 100% / 28 s | Certidão, não processo. **Não serve ao monitoramento** |

⚠️ **Nada aqui contradiz o `615` do `trf5_processos`.** `tribunal/trf5/processo` sequer aparece na
listagem — sem tráfego, sem linha. O `615` medido em duas tentativas segue sendo a única evidência
sobre aquela origem.

### Snapshot de status da origem — 2026-07-29 (janela de 6 h)

> **O que é:** leitura da página de status do painel InfoSimples, colada pelo Felipe em 2026-07-29.
> Mostra, por serviço, taxa de sucesso e duração média das últimas 6 horas, mais os rótulos
> `A consulta está pausada`, `A consulta está indisponível` e `apresentou instabilidade`.
>
> **⚠️ Isto DECAI.** Instabilidade de 6 h é transitória por definição; pausa e indisponibilidade
> duram mais, mas mudam sem aviso. Use como mapa de risco e para decidir o que investigar — **não**
> como verdade permanente. Antes de concluir que algo caiu, tente de novo: o TJMS já deu `615` numa
> chamada e `200` na seguinte.
>
> Só o que toca o OficialData está registrado aqui. O catálogo completo do provedor não é copiado.

#### A. Fontes NOSSAS com problema na origem

Ordenado por gravidade. "Nossa" = existe classe `Fonte` registrada.

| Fonte (chave) | Slug | Status na origem | O que fazer |
|---|---|---|---|
| `certidao_tjrj` | `tribunal/tjrj/pedido-cert` | 🔴 **PAUSADA** | **Vendável hoje a R$ 2,00 e a origem não aceita pedido.** Entrar em `CONSULTAS_FONTES_PAUSADAS` até reabrir |
| `quitacao_eleitoral` | `tribunal/tse/certidao` | 🔴 **INDISPONÍVEL** | Já gated (`603`, conta não habilitada). Sem ação |
| `protestos` | `ieptb/protestos` | 🔴 **PAUSADA** | Já em `fontes_pausadas`. Sem ação |
| `falencias` | `tribunal/tst/banco-falencias` | 🔴 **PAUSADA** | Já em `fontes_pausadas`. Sem ação |
| `receita_situacao_fiscal` | `receita-federal/situacao` | 🔴 **PAUSADA** | Já gated. Sem ação |
| `certidao_trf3` | `tribunal/trf3/obter-certidao` (etapa 2) | 🔴 **PAUSADA** | Já gated. A etapa 1 (`certidao-distr`) está **instável**. 🟢 Desde 2026-09-29 a certidão sai pelo caminho direto (`certidao_trf3_direta`, robô no formulário do TRF3, R$ 0) — [`trf3-trf6-certidao.md`](../../plataforma/rpa/trf3-trf6-certidao.md) |
| `cnd_federal` | `receita-federal/pgfn` | 🟠 instabilidade | Fonte da escada fiscal. Monitorar; o auto-retry cobre `615`/`600` |
| `cnd_estadual` | `sefaz/certidao-debitos` | 🟠 instabilidade | Idem. A unificada é o caminho padrão das 27 UFs |
| `tjsp_segundo_grau` | `tribunal/tjsp/segundo-grau` | ⛔ **FORA DA VITRINE (2026-09-06)** | Trocada pelo robô próprio `tjsp_esaj_segundo_grau` (493 processos contra 125, R$ 0,00 contra R$ 0,20). Segue REGISTRADA como queda. Ligada em 2026-07-28. O 1º grau está 100% / 1,8 s. **Duas medições de 2026-09-06, do ledger `provedor_custos` e do log.** (1) **Valida o DV do CNPJ e cobra o erro**: DV que não fecha volta `607` **billable** R$ 0,20 — 13 vezes entre 23/08 e 04/09, sempre o mesmo alvo. O **1º grau NÃO valida DV** e devolve `612`, igualmente billable: mesma queima, sem sintoma. Guard em `Documento::valido()` + `VigilanciaPartes`/`CobrancaMonitoramento`. (2) **Trava por ALVO no `609`**, não por fonte fora do ar: um CPF válido levou 21 chamadas seguidas de `609` enquanto outros alvos voltavam `612` e `200` no mesmo dia. `609` e `600` são `billable:false` — a pendência esgota a escada e estorna sozinha |
| `certidao_trf` | `tribunal/trf/cert-unificada` | 🟠 instabilidade | Entrega assíncrona por e-mail ([§5.1](#51-trf-unificada-entrega-só-por-e-mail)) |
| `tcu_cnp` | `tcu/cnp` | 🟠 instabilidade | — |
| `cade_processos` | `cade/processos` | 🟠 instabilidade | Já gated (falta input por processo) |
| `pge_sp_cndt` | `pge/sp/cndt` | 🟠 instabilidade | Já gated (autorização GOV.BR pendente) |
| `sintegra` | `sintegra/unificada` | 🟡 **80,0 %** de sucesso | Fonte da escada fiscal com a pior taxa entre as 6 |
| `certidao_stj` | `tribunal/stj/certidao-negativa` | 🟡 **77,8 %** | — |
| `ibama_autuacoes` | `ibama/autuacoes` | 🟡 75,4 % · **212,9 s** | ⚠️ Média perto de estourar timeout — ver [§D](#d-fontes-lentas-risco-de-timeout) |
| `cnj_seeu_processos` | `cnj/seeu/processos` | 🟢 100 % · 16,5 s | Gated por LGPD |
| `cgu_cnc` | `cgu/cnc-tipo1` | 🟢 94,3 % · 22,1 s | Ligada em 2026-07-29 |
| `cgu_cnc_agente_publico` | `cgu/cnc-tipo2` | 🟢 **100 %** · 17,6 s | Ligada em 2026-07-29 |
| `certidao_tcu` | `tcu/consolidada-pj` | 🟢 98,0 % · 10,4 s | Corrigida em 2026-07-29 ([§5.8](#58-certidão-consolidada-não-é-fonte-de-lista)) |
| `cndt` | `tribunal/tst/cndt` | 🟢 99,8 % | Baseline histórica do fallback InfoSimples antes da F3; produção usa `rpa_cndt` desde 2026-09-01 |
| `crf_fgts` | `caixa/regularidade` | 🟢 98,4 % | — |
| `tjsp_primeiro_grau` | `tribunal/tjsp/primeiro-grau` | 🟢 100 % · 1,8 s | — |

#### B. CND Municipal — 19 dos 85 municípios do mapa estão degradados

`CndMunicipalFonte` resolve o slug por `{uf}:{cidade}` (`consultas.cnd_municipal.slugs`, 85
entradas). Estes municípios **estão no mapa** e vão falhar ou demorar:

| Chave no mapa | Slug | Status |
|---|---|---|
| `sp:guarulhos` | `pref/sp/guarulhos/cnd` | 🔴 PAUSADA — existe `pref/sp/guarulhos/cndm` (mobiliária) a 100 % |
| `mg:araujos` | `pref/mg/araujos/cnd` | 🔴 PAUSADA |
| `mg:juatuba` | `pref/mg/juatuba/cnd` | 🔴 PAUSADA |
| `go:itumbiara` | `pref/go/itumbiara/cnd` | 🔴 INDISPONÍVEL |
| `ma:balsas` | `pref/ma/balsas/cnd` | 🔴 INDISPONÍVEL |
| `rs:santa-cruz-do-sul` | `pref/rs/santa-cruz-do-sul/cnd` | 🔴 INDISPONÍVEL |
| `mg:contagem` | `pref/mg/contagem/cnd` | 🟠 instabilidade |
| `mt:cuiaba` | `pref/mt/cuiaba/cnd` | 🟠 instabilidade |
| `pr:curitiba` | `pref/pr/curitiba/cnd` | 🟠 instabilidade |
| `rj:rio-janeiro` | `pref/rj/rio-janeiro/cnd` | 🟠 instabilidade |
| `sp:hortolandia` | `pref/sp/hortolandia/cnd` | 🟠 instabilidade |
| `rn:natal` | `pref/rn/natal/cnd` | 🟡 **37,9 %** |
| `mg:betim` | `pref/mg/betim/cnd` | 🟡 **40,0 %** |
| `mg:belo-horizonte` | `pref/mg/belo-horizonte/cnd` | 🟡 58,3 % · 48,9 s |
| `mg:janauba` | `pref/mg/janauba/cnd` | 🟡 60,0 % |
| `ma:sao-luis` | `pref/ma/sao-luis/cnd` | 🟡 66,7 % |
| `pr:francisco-beltrao` | `pref/pr/francisco-beltrao/cnd` | 🟡 77,8 % |
| `ba:juazeiro` | `pref/ba/juazeiro/cnd` | ⏱ 100 % mas **167,8 s** |
| `rs:porto-alegre` | `pref/rs/porto-alegre/cnd` | ⏱ 94,9 % mas **124,8 s** |

As três PAUSADAS e as três INDISPONÍVEIS deviam sair do mapa (ou ganhar tratamento de
`INDISPONIVEL` sem cobrar) — hoje viram chamada que falha. Cobrança: `615` **não é billable**, então
o prejuízo é experiência do usuário e não dinheiro.

#### C. CEAT — 3 TRTs indisponíveis derrubam 3 UFs

`CeatTrtFonte` resolve o TRT pela UF do alvo. Estão **INDISPONÍVEIS** na origem
(`consultas.ceat.trts_indisponiveis`, hoje `16,20,21`):

| TRT | Slug | UFs | Última medição |
|---|---|---|---|
| TRT16 | `tribunal/trt16/ceat` | **MA** | `605` timeout (2026-09-11) |
| TRT20 | `tribunal/trt20/ceat` | **SE** | `605` timeout (2026-09-11) |
| TRT21 | `tribunal/trt21/ceat` | **RN** | `605` nas 3 tentativas do dia (2026-09-11) |

🟢 **TRT7 (CE), TRT8 (PA/AP) e TRT11 (AM/RR) foram REABERTOS em 2026-09-11**: pausados desde
2026-07-29, os três emitiram certidão (`200`) na medição TRT a TRT. O TRT21/RN entrou no lugar — era
vendável e falhava. Saldo: de 7 UFs sem CEAT para 3, e **23 das 27 UFs atendidas**.

⚠️ **`607` não reabre TRT.** Ele é validação de parâmetro do provedor e chega mesmo com a origem
respondendo — o que prova que o tribunal está de pé é o `200`. TRT16 e TRT20 devolveram `607` na 1ª
passada e `605` quando os params foram corrigidos: seguem pausados.

⚠️ **A env `CONSULTA_CEAT_TRTS_INDISPONIVEIS` não está setada em produção** — o valor vivo é o
DEFAULT em `config/consultas.php`. Mudar exige `php artisan config:cache` em **app, worker e
scheduler** (`bootstrap/` não é montado nos serviços de prod), e `queue:restart` para o worker largar
o `FonteRegistry` velho.

TRT22 (**PI**) não publica CEAT — é ausência permanente (`SEM_CEAT`), não pausa.

#### D. Fontes lentas (risco de timeout)

Duração média na janela. O `timeout` recomendado é 300 s e o provider da casa usa 120 s.

| Slug | Média | Nota |
|---|---|---|
| `ibama/autuacoes` | **212,9 s** | 🔴 acima do timeout de 120 s do provider — explica os `605` observados |
| `pref/ba/juazeiro/cnd` | 167,8 s | 🔴 idem |
| `registradores/matric/pedido` | 155,3 s | fila de imóveis (ainda sem classe) |
| `pref/rs/porto-alegre/cnd` | 124,8 s | 🟠 no limite |
| `cnj/mandados-prisao` | 79,5 s | sensível/LGPD |
| `cenprot-sp/protestos` | 68,8 s | fila |
| `incra/sigef/parcelas` | 60,5 s | bate com os ~96 s do smoke |
| `mpf/certidao-negativa` | 33,9 s | — |

#### E. Correções que este snapshot traz para a fila do §8.2

- **`cenprot-sp/protestos` na medição histórica** — 90,8 % de sucesso, 68,8 s. A dúvida registrada ("herda
  o `603` do `ieptb/protestos`?") fica parcialmente respondida: o **serviço** está de pé, ao
  contrário do IEPTB, que segue pausado. Resta saber se o *nosso token* tem autorização.
- **`tce/sp/certidao-apenados`: 100 %, 20,0 s.** Origem saudável.
- **`antecedentes-criminais/sp`: 100 %, 3,5 s.** Origem saudável — a de MG está em 61,5 %.
- **`portal-transparencia/cepim` 96,9 % · `/leniencia` 97,6 % · `/ceaf` 88,5 %.** Todas de pé.
- **`junta-comercial/sp/`**: `simplifica` 100 %, `completa` 100 %, `ficha` 95,1 %. Operantes — o que
  falta continua sendo saber se exigem login da JUCESP.
- **`sefaz/spu/dados-imoveis` 100 %** · `sncr/imoveis`, `car/demonstrativo` 99 %, `onr/mapa-registro-imoveis`
  sem movimento. Vertical imóvel com origem saudável.

#### F. Endpoints do painel × catálogo arquivado

⚠️ **Correção.** A primeira versão desta seção listou como "novos" endpoints que **já existiam** no
dump de 860 (`tribunal/tjsp/eproc-lista`, `tribunal/trt21/ceat`, `mte/transparencia-salarial`,
`sefaz/pe/crf-movel`, `pref/sp/osasco/cert-nao-insc`, `anvisa/bulario-eletronico`). Eles estavam
ausentes do `endpoints-catalog.md` — o catálogo raso **curado à mão** — e não do dump. O diff real
foi feito depois, contra a listagem completa do painel: ver
[§8.3](#83-o-que-mudou-no-catálogo-entre-v2237-e-2026-07-29).

#### G. Ações recomendadas

1. **`certidao_tjrj` → `CONSULTAS_FONTES_PAUSADAS`.** É a única fonte vendável hoje cuja origem
   está pausada. Sem isso o usuário paga R$ 2,00 e recebe falha.
2. **Podar o mapa de CND Municipal**: tirar (ou marcar) os 3 pausados e os 3 indisponíveis.
3. **Revisar o timeout do `ibama/autuacoes`** — a média de 212,9 s está acima do teto do provider.
4. **CEAT nas 7 UFs afetadas**: hoje devolve falha; avaliar `INDISPONIVEL` explícito por TRT.
5. **Remover do mapa os 7 municípios cujo slug saiu do catálogo** ([§8.3](#83-o-que-mudou-no-catálogo-entre-v2237-e-2026-07-29))
   — hoje geram `602` fatal, sem retry. Com os 6 do [§B](#b-cnd-municipal--19-dos-85-municípios-do-mapa-estão-degradados),
   são **13 das 85 entradas** apontando para endpoint morto.
6. **Adicionar `pref/sp/sorocaba/cnd` e `pref/sp/mogi-cruzes/cnd`** ao mapa — CNDs novas de cidades
   grandes de SP.
7. **Criar auditoria de mapa contra catálogo**: um comando que compare `consultas.cnd_municipal.slugs`
   com [`catalogo.md`](catalogo.md) e acuse divergência. Foi o que revelou os 7 mortos.

### Onde o código vive

`app/Services/Consultas/Fontes/` (escada fiscal) · `Fontes/Advocacia/` (uma classe por fonte do
vertical) · `Fontes/Concerns/` (traits transversais) · `Contracts/` (`Fonte`, `FonteDuasEtapas`,
`FonteEntregaEmail`, `FontePaginada`, `ConsultaProvider`). Plugar fonte = **1 classe + normalizer +
registro no `AppServiceProvider` + configs + teste**.

```bash
# contrato cru de UMA fonte, sem cobrar saldo nem persistir (a chamada externa é paga)
php artisan consulta:smoke-fonte {chave} --cnpj=... | --cpf=... [--com-cadastro] [--force]
```

---

## 7. Ledger de smokes pagos

Migrado para [`smokes.md`](smokes.md) em 2026-08-15 — ledger append-only, separado do contrato.


## 8. Cobertura — total e o que falta

Universo: **810 slugs** no catálogo do painel autenticado ([`catalogo.md`](catalogo.md), 2026-07-29).
O dump anterior da página pública tinha 860 (v2.2.37, 13/04/2026) — o catálogo **encolheu**, ver [§8.3](#83-o-que-mudou-no-catálogo-entre-v2237-e-2026-07-29).

### 8.1 Números

| | Slugs |
|---|---:|
| **Total no catálogo** (painel, 2026-07-29) | **810** |
| Com contrato individual registrado nesta doc | **78** |
| Família `pref/{uf}/{cidade}/cnd` coberta por contrato-padrão | **73** |
| **Total coberto** | **151** (19 %) |
| Sem contrato | **659** |
| 🔒 Restritos no catálogo (exigem habilitação) | **203** (25 %) |

> Os números caíram de 860 para 810 porque o catálogo **encolheu**, não porque perdemos cobertura:
> 59 endpoints saíram do ar e 9 entraram entre o dump v2.2.37 e a listagem de 2026-07-29. Detalhe
> em [§8.3](#83-o-que-mudou-no-catálogo-entre-v2237-e-2026-07-29).

Dos 659 sem contrato, a maioria está **fora do escopo declarado** do produto: `detran` (96),
`sefaz` por UF/serviço (146, cobertos pela unificada), `contas` de concessionária (27), `ecrvsp`
(25), `cro`/conselhos (28), `senatran` (12), `laudos-veiculares` (6). Ver §8.4.

### 8.2 O que falta — fila de produto

Endpoints que o roadmap ativo pede e que **não têm contrato**. Nenhum destes pode virar classe
antes da página do painel ou de smoke autorizado.

| Prioridade | Slug | Por quê | Bloqueio |
|---|---|---|---|
| ~~1~~ | ~~`cgu/cnc-tipo1`~~ | — | ✅ **IMPLEMENTADA em 2026-07-29** (`CguCncFonte`, gated, R$ 2,00, 9 testes). Sai da fila; falta só o **smoke** para confirmar `header.price` e ligar o gate |
| ~~2~~ | ~~`antecedentes-criminais/sp`~~ | Escritório paulista; safeguard LGPD já no ar | ✅ **IMPLEMENTADA em 2026-07-29** (`AntecedentesSpFonte`, sensível + gated, 11 testes) — página do painel colada, zero chamada externa. ⚠️ **NÃO era cópia da `antecedentes_pf`:** a federal aceita o CPF puro, esta emite contra o DOCUMENTO — `rg`+`rg_digito`+`rg_expedicao` **ou** `cin_cpf` (o nº do CPF, que é a CIN) + `cin_expedicao` — e exige `genero` (`MASCULINO`/`FEMININO`, grafia exata). Data de expedição não se deriva do CPF. `nome` e `birthdate` obrigatórios; `pai`/`mae` recomendados (grafia sem `nome_`). `data[0]`: `atestado_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_datahora`, `normalizado_emissao_datahora`, `mensagem`. ⚠️ **`conseguiu_emitir…: false` NÃO é Positiva** — no exemplo vem com código/emissão/mensagem VAZIOS, é falha de emissão → INDETERMINADO (regra do `pref/sp/iptu`). Grafia do POSITIVO desconhecida até o smoke. 🔴 **SMOKE 2026-07-30: RG de FORA de SP é RECUSADO** — RG da SEJUSP/MS devolveu `607` billable com `"Os parâmetros 'rg' e 'rg_digito' informados são inválidos"`, mesmo com nome/nascimento/filiação/gênero corretos. A SSP-SP valida o RG contra o registro dela → **exige RG paulista**, ou o ramo CIN (nacional, usa o nº do CPF, sem dígito). `607` é fatal ⇒ estornável, o cliente não paga. `611`/`612` billable | 0,24 |
| ~~3~~ | ~~`portal-transparencia/cepim` · `/leniencia` · `/ceaf`~~ | R$ 0,24 | ✅ **NO AR 2026-07-29** (`CepimFonte`/`LenienciaFonte`/`CeafFonte`, R$ 1,00, 20 testes). Smoke: leniência **`200`** na Novonor, CEPIM e CEAF `612` billable com comprovante; CEAF deu `600` **não billable** na 1ª tentativa e passou na repetição. **Contrato da família:** `data[0]` = `{cnpj, nome, orgao_sancionador, motivo, convenio, uf, sancoes, site_receipt}` — é o REGISTRO, não envelope, e `sancoes` é lista de **escalares** (`3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013`). O contexto vem do nível de cima via `Concerns\SancaoPortalTransparencia`. Param: `cnpj`/`cpf`. `<title>` do comprovante do `200` é a página de DETALHE com o CNPJ → o portal **indexa por documento**. CEPIM/leniência PJ, **CEAF PF-only por natureza da base** |
| ~~4~~ | ~~`tce/sp/certidao-apenados`~~ | Fecha licitação estadual SP ao lado do TCU | ✅ **IMPLEMENTADA em 2026-07-29** (`TceSpApenadosFonte`, gated, 11 testes) — página do painel colada, **zero chamada externa**. Params: `cpf`/`cnpj` + **`tipo_certidao`** (1 licitação/contrato/chamamento/parceria, default; 2 repasse) — 1 chamada = 1 tipo, buscar o outro é chamada paga (`advocacia.tce_sp.tipo_certidao`, sem fan-out). `data[0]`: `impedimentos_licitacao_contrato_chamamento_celebracao[]`, `impedimentos_repasse[]`, **`nada_consta` boolean nativo**, `titulo`, `mensagem`, `mensagem_documento_certificado`, `data_hora_documento_certificado_digitalmente`. ⚠️ **Preço: R$ 0,24 + R$ 0,04 de ADICIONAL por chamada = R$ 0,28** — único slug do vertical com adicional. `611` e `612` billable. Falta o smoke para ligar o gate |
| ~~2~~ | ~~`cgu/cnc-tipo2`~~ | — | ✅ **IMPLEMENTADA em 2026-07-29** (`CguCncAgentePublicoFonte`, gated, R$ 2,00) e **smoke `200` em 2 CPFs**. Sai da fila; falta só ligar o gate |
| 6 | `junta-comercial/sp/{completa,nire,nire-socio,cli,simplifica,lista-dcs,download-dc,redesim/acp}` | Societária: quadro de sócios abre a árvore de alvos. `/nire-socio` fecha o caminho inverso (do sócio para as empresas) | contrato. **Login CONFIRMADO** (ver `/ficha` abaixo) — porém roda com a credencial de sistema, não vira fase de credencial |
| ~~6~~ | ~~`junta-comercial/sp/nire-socio`~~ | Caminho INVERSO: do sócio para as empresas — fecha a árvore de alvos | ✅ **IMPLEMENTADA + SMOKE 2026-07-29** (`JucespNireSocioFonte`, PF+PJ, 7 testes). Params: `socio_cpf`/`socio_cnpj` (**nunca `socio_nome`** — homônimo) + `inclui_inativas` (nasce `1`: empresa que o alvo deixou é o que interessa) + credencial. `200`: `data[0].resultados[]{nire,empresa,municipio,nome,documento}` — dedupar, a origem repete a linha por cargo acumulado. Fonte de **DADO**. 🔴 **O DOCUMENTO VAI COM MÁSCARA** (`230.046.588-44`), nunca em dígitos crus — a origem repassa o valor a um campo de BUSCA TEXTUAL (`txtDocumentoSocio` da Pesquisa Avançada) e `23004658844` casa com NADA. Medido em 2026-09-09 no portal logado com o nosso A1, mesmo alvo e mesmo minuto: cru → `Resultados 0 - 0 de 0`; com máscara → `Resultados 1 - 4 de 4`. ✅ **POSITIVO PROVADO no mesmo dia**: `200`, R$ 0,28, **7 empresas** (OITOAZUL, SD STUDENT TRAVEL e mais 5) para o sócio das 20.000 cotas da SD STUDENT TRAVEL LTDA. ⚠️ **Os 5 `612` anteriores eram defeito NOSSO, não da origem** — e custaram 6 semanas de fonte fora da vitrine mais R$ 1,40 em chamadas billable, além de uma conclusão errada ("a fonte está quebrada") sobre alvos que tinham resposta. `611`/`612` billable. Preço real **R$ 0,28** (era R$ 0,26 em 5 smokes) |
| ~~6~~ | ~~`junta-comercial/sp/ficha`~~ | Quadro societário com participação por sócio | ✅ **IMPLEMENTADA em 2026-07-29** (`JucespFichaFonte`, gated, 10 testes) — página do painel colada. **EXIGE credencial do solicitante:** `login_cpf`+`login_senha` (GOV.BR) **ou** `pkcs12_cert`+`pkcs12_pass` (A1) — roda com a credencial de SISTEMA, como `sigef_parcelas`. Alvo: `cnpj` | `nire` | `name`. Fonte de **DADO** (`status_consulta`), não certidão. `data[0]`: `nome`, `nire`, `objeto_social`, `capital{}`, `empresa{}`, `endereco{}`, `participantes[].campos_extraidos{}`, `ficha_emitida`, `autenticidade`. 🔴 **LGPD: `participantes[].campos_extraidos.cutis` é COR DA PELE** (origem racial, art. 5º II) e vem junto de `rg_rne` + endereço residencial; `texto` repete tudo em prosa. A classe usa **allowlist** e descarta `cutis`/`texto`. ⚠️ NIRE vem em 2 lugares que DIVERGEM no exemplo (raiz vs `empresa`) — o da raiz é o da ficha. ✅ **SMOKE 2026-07-29 (Telefônica, `200`): credencial de SISTEMA ACEITA sem `620`** — 1ª fonte GOV.BR que não pediu autorização manual (o comprovante veio logado; 1º acesso provisiona a conta). **Preço REAL R$ 0,26** — o `"0.00001"` do painel era placeholder. ⚠️ **Por CNPJ é BUSCA, não ficha:** `data` veio com **2 entradas** de `{nire,nome,site_receipt}` (2 NIREs do mesmo CNPJ) — única fonte do vertical com N entradas em `data`. 🔴 **A JUCESP RECUSA a ficha de empresa "com documentos em fase de cadastramento"** (texto só no comprovante, não no JSON) → normalizador devolve INDETERMINADO com NIRE+nome. ✅ **CONFIRMADO no 2º smoke: o param `nire` vai DIRETO à ficha** — mesmo alvo, `data` com 1 entrada, ficha inteira (capital R$ 56,07 bi, 16 participantes, `autenticidade`) e comprovante em **PDF** (a busca dá HTML). `params()` dá precedência ao NIRE. Fluxo do produto = 2 chamadas: CNPJ → NIREs → ficha. `611`/`612` billable |
| ~~6~~ | ~~`junta-comercial/sp/completa`~~ | Ficha completa: quadro societário **+ histórico de atos** | ✅ **IMPLEMENTADA em 2026-07-30** (`JucespCompletaFonte`, PJ, gated, 9 testes) — contrato colado, zero chamada externa. Mesma credencial da `/ficha` (`login_cpf`+`login_senha` **ou** `pkcs12_cert`+`pkcs12_pass`); alvo `cnpj` \| `nire` \| `name`. `data[0]` = tudo da `/ficha` **mais** `arquivamentos[]{numdoc, sessao, texto, eventos[]{tipo, campos_extraidos{}}}`, `procuradores[]` e `empresa.data_emissao`. Tipos de evento vistos no exemplo: `admissao`, `retirada`, `redistribuicao-capital`, `alteracao-endereco-sede`, `alteracao-nome-empresarial`, `alteracao-dados-cadastrais`. 🔴 **LGPD: o `cutis` está em TRÊS lugares** — `participantes[]`, `procuradores[]` **e dentro de cada** `arquivamentos[].eventos[].campos_extraidos` (o exemplo traz `"cutis": "BRANCA"` num evento). Allowlist subiu para `JucespFonteBase`, compartilhada com a `/ficha`; `texto` do ato e do evento é descartado (repete o sensível em prosa). Venda R$ 1,50 (a simples é R$ 1,00): custo de origem igual, produto diferente — o histórico DATA a saída do sócio. `price` do exemplo `"0.2"`; `611`/`612` **billable**. Falta smoke |
| ~~6~~ | ~~`junta-comercial/sp/nire`~~ | Buscava-se "NIRE por CNPJ" | ⛔ **NÃO PLUGÁVEL — contrato colado em 2026-07-30 e recusada.** **Não aceita CPF/CNPJ.** Params: `razao_social`, `objeto`, `capital_minimo`/`capital_maximo`, `abertura_inicio`/`_fim`, `dissolucao_inicio`/`_fim`, `logradouro`, `cep`, `bairro`, `municipio`, `uf`, `tipo_empresa` (21 códigos: 1 Empresário, 2 Ltda, 3 S/A, … 21 EIRELI, 9999 Outros), `inclui_inativas`. É **busca avançada por atributo** — uma `Fonte` parte do documento do alvo, então isto é UX da F4, como `inpi/marcas` e `cnj/serventias`. `200` em `data[]`: `{nire, nome, municipio, site_receipt}`. `611`/`612` **billable**, R$ 0,20. Uso futuro possível: fallback de NIRE por razão social quando a busca por CNPJ da ficha não resolve — 3ª chamada paga e **traz homônimo** (mesmo motivo de nunca usar `socio_nome` no `/nire-socio`) |
| ~~13~~ | ~~`sivisa/sp`~~ | Vigilância sanitária ESTADUAL de SP | ✅ **IMPLEMENTADA em 2026-07-30** (`SivisaSpFonte`, PF+PJ, gated, 9 testes) — contrato colado. **Aceita `cnpj` OU `cpf`** (autônomo de saúde licencia no CPF) + **`municipio` OBRIGATÓRIO** (único param com `*` além do token; a origem tem seletor de município, não busca estadual). `data[0]`: `razao_social`, `nome_fantasia`, `cnpj`+`normalizado_cnpj`, `licenca_sanitaria`, `atividade_economica`, `situacao` (**único valor observado: `"DEFERIDO"`** — o enum completo da origem NUNCA foi enumerado, e `SivisaSpFonte::SITUACOES_VIGENTES` é whitelist por causa disso: só situação vigente vira registro em `certidoes`, senão licença cancelada ganharia alerta de renovação. Valor novo observado num smoke ENTRA na whitelist, com a evidência aqui), `data_vencimento`, `endereco`, `observacoes`, `site_receipt`. Fonte de **DADO**; `licenca_vencida` é flag derivada da data (via `DataBr::parse`, `d/m/Y`), e data ausente/ilegível **não** afirma vigência. ⚠️ **Grafia do `municipio` é a incógnita paga:** o painel ecoa `"SAO PAULO / SP"`, mas o mesmo eco apareceu em `pm/sp/licenca-bombeiros` e lá o município **puro** passou no smoke → `ADVOCACIA_SIVISA_FORMATO_MUNICIPIO` (`simples`\|`com_uf`) resolve sem deploy. Atinge MUITO mais empresas que a AFE da ANVISA (todo restaurante, mercado, farmácia, clínica) e a origem está de pé. R$ 0,20; `611`/`612` **billable**. Falta smoke |
| ~~7~~ | ~~`pref/sp/sao-paulo/ctm`~~ | Certidão mobiliária paulistana | ✅ **NO AR 2026-08-22** — entrou no mapa de `cnd_municipal` como `sp:sao-paulo` (shape canônico de certidão, **sem classe nova**). Params: `cnpj` **ou** `cpf`, sem `inscricao_municipal`. **Smoke `200`, R$ 0,24** (0,20 + 0,04 de adicional). ⚠️ o smoke devolveu `conseguiu_emitir_certidao_negativa: false` com *"não é possível emitir … existe uma solicitação de análise de débitos aberta"* — **recusa de EMISSÃO, não apontamento**: `statusMunicipal()` degrada para INDETERMINADO quando a mensagem é de recusa, e só mantém `Positiva` quando a origem afirma o débito |
| ~~8~~ | ~~`cenprot-sp/protestos`~~ | Protesto SP | Retirada em 21/12/2026. Implementação de 30/07/2026 — página do painel colada. Params: `cnpj` **ou** `cpf`. `data[0]`: **`cartorios` é MAPA por UF** (cada UF → lista de cartórios `{codigo,nome,endereco,telefone,comarca,quantidade,valor,valor_string,municipio,cidade,bairro,protestos[]}`; cada protesto `{cpf_cnpj,valor,valor_cancelamento,valor_quitacao,observacoes}` + os `*_string`), `quantidade_titulos`, `protocolo_consulta`, `documento_pesquisado`, `retornou_todos_os_protestos_do_site`. ⚠️ **mapa ≠ lista:** a base de lista contaria 1 registro por UF → achatar por cartório. ⚠️ **`retornou_todos_os_protestos_do_site: false` = relação incompleta** → dizer "pelo menos N". `valor_string` vem "R$ 15.057,99" e o de quitação "-------": usar só o float. Origem operante (90,8%) ao contrário do IEPTB pausado. ✅ **SMOKE 2026-07-30, PF+PJ, R$ 0,26 cada:** PJ `200` com 3 protestos reais (2 cartórios, R$ 30.588,83, `valor_cancelamento` por título) e PF `612` — **sem `603`, o token TEM acesso**. A mensagem do `612` traz a origem declarando *"abrangência em SP é de 100%"*. ⚠️ **Origem LENTA:** painel media 68,8s, mas a chamada PF passou de **120s** (viraria `605` cobrado) → `timeout_por_slug` 240s + `fontes_lentas`. `611`/`612` billable |
| 9 | `inpi/marcas` · `inpi/patentes` | Complementam `inpi/marcas-titular` | contrato — ⚠️ provável busca **por processo/marca**, não por titular; confirmar antes de prometer. **2026-07-29:** por isso saíram da F2 do vertical e foram para o bucket de entrada não-documento, junto do item 10 |
| 10 | `sncr/imoveis` · `car/demonstrativo` · `car/demonstrativo-pdf` · `sefaz/spu/dados-imoveis` · `sefaz/spu/certidao-imoveis` · `onr/mapa-registro-imoveis` | Vertical imóvel | contrato **+ UX nova**: entrada por código de imóvel, não por CPF/CNPJ |
| 11 | `registradores/{matric,certid}/{pedido,download,recibo}` | Matrícula e certidão de ônus reais | **credencial própria do portal, na conta PJ do OficialData** (não é GOV.BR — provado por `608` em `registradores/info-conta`; `608` também prova que o token TEM acesso ao serviço, senão pararia em `603`). ✅ **Cobertura RESOLVIDA em 2026-07-31 (R$ 0): é NACIONAL** — `registradores.org.br` serve certificado de `onr.org.br`, o produto é o **RI Digital do ONR** e cobre "todos os Cartórios de Registros de Imóveis do Brasil"; o rótulo "ARISP" do painel está DEFASADO (a ARISP era a origem paulista, sucedida pelo ONR na Lei 13.465). ✅ **CORRIGIDO em 2026-08-07: "conta de sistema vedada" era leitura curta demais.** As cláusulas restritivas dos termos (`ridigital.org.br/Auth/frmTermosAcesso.aspx`) são **escopadas em outros serviços** — revenda proibida é a do **relatório de validação do CNM** (Seção XIV) e robôs/coleta massiva é o **"Validar Certidão"** (Seção XV); nenhuma alcança `matric/pedido` nem `certid/pedido`. "Uso pessoal, intransferível e exclusivo do Usuário titular" proíbe **compartilhar** login, não proíbe pedir em nome de terceiro — e certidão de imóvel é **pública** (Lei 6.015/73 art. 16-17). **Modelo escolhido (decisão do sócio, 2026-08-07): OficialData INTERMEDIA** — conta PJ nossa compra e revende, e a custódia de credencial por usuário **saiu do escopo**. 💰 **O ONR não cobra plataforma**: "todos os serviços eletrônicos... são públicos e gratuitos"; paga-se **emolumento do cartório** pela tabela do estado (art. 236 CF, Lei 10.169/2000, tabela da CGJ por UF — sem desconto por volume). No modelo de intermediação o emolumento **PASSA pelo nosso saldo**: exige ledger, cobrança **antes** de protocolar e tratamento de não-estornável. 🔴 **Fiscal: emolumento é repasse/reembolso, só a taxa de serviço é receita** — faturar o cheio como receita põe ISS+PIS/COFINS+IRPJ sobre dinheiro de terceiro. Cadastro **PJ existe**; pagamento cartão/PIX/boleto com **créditos pré-pagos**. Detalhe: [`../../verticais/advocacia/expansao-endpoints-sp-brasil.md`](../../verticais/advocacia/expansao-endpoints-sp-brasil.md) §F6 |
| 12 | `cnj/serventias-extrajudiciais` · `/serventias-extrajud-lista` | ⚠️ **corrigido 2026-08-15:** só a `-lista` descobre cartório. A **`serventias-extrajudiciais` recebe `cns`** e apenas DETALHA um cartório já identificado — contrato colado em [§4.9](#49-patrimônio-rural-e-ambiental). ✅ **corrigido 2026-08-30: a `-lista` TAMBÉM já está colada lá** (desde 15/08), com o veredito `NÃO IMPLEMENTAR para escolher cartório de matrícula` e o caminho livre no lugar dela. Esta célula pedia um trabalho já feito |
| ~~13~~ | ~~`pm/sp/licenca-bombeiros` · `sivisa/sp`~~ | AVCB/CLCB e vigilância sanitária | ✅ **as duas implementadas** (2026-07-30). A suspeita "entrada não é CPF/CNPJ" valia só para o AVCB (é por ENDEREÇO): o **SIVISA aceita `cnpj`/`cpf`**, com `municipio` obrigatório. Linhas próprias acima/abaixo | 🔁 **AVCB sai pelo caminho próprio desde 2026-10-01** (`bombeiros_sp`, [`rpa/bombeiros-sp.md`](../bombeiros-sp/bombeiros-sp.md)); a revenda volta com `CONSULTAS_PM_SP_LICENCA_BOMBEIROS_PROVIDER=infosimples`.
| — | `car/imovel` · `receita-federal/cafir` · `receita-federal/nirf` | **Já implementados**, contrato nunca colado | dívida documental — [§4.9](#49-patrimônio-rural-e-ambiental). A `sncr/ccir` saiu daqui em 2026-08-31: contrato colado e provado |

### 8.3 O que mudou no catálogo entre v2.2.37 e 2026-07-29

Diff exato entre o dump da página pública (860 slugs) e a listagem completa do painel (810).

#### 🔴 Saíram do catálogo — e 7 estão no NOSSO mapa de CND Municipal

Slug que sumiu do catálogo devolve **`602` (serviço inválido)**, que é `fatal` e **não** entra em
retry. É mais grave que pausa: pausa volta, slug removido não.

| Chave no mapa | Slug removido |
|---|---|
| `mg:dores-indaia` | `pref/mg/dores-indaia/cnd` |
| `mg:martinho-campos` | `pref/mg/martinho-campos/cnd` |
| `mg:uba` | `pref/mg/uba/cnd` |
| `pa:itaituba` | `pref/pa/itaituba/cnd` |
| `pr:ampere` | `pref/pr/ampere/cnd` |
| `sc:imbituba` | `pref/sc/imbituba/cnd` |
| `to:colinas` | `pref/to/colinas/cnd` |

Somando com as 3 pausadas e as 3 indisponíveis do [§B](#b-cnd-municipal--19-dos-85-municípios-do-mapa-estão-degradados),
**13 das 85 entradas do mapa apontam para endpoint que não atende hoje.**

Outros 52 que saíram, nenhum com classe nossa: `sintegra/mg`, `sintegra/pi`,
**`diario-oficial/sp/valor-venal`** (o de veículo que a §4.9 documenta como fora de escopo — some
sozinho o problema), `mpf/lava-jato`, `bcb/cheques-sem-fundo`, `fazenda/sped`,
`dataprev/qualificacao`, `cnis/pre-inscricao`, `receita-federal/redesim/acompa`,
`receita-federal/nfse-detalhes`, `sefaz/es/cnd-login`, `sefaz/rs/ecac/cnd`, `sefaz/pr/nfe`,
`pref/rj/rio-janeiro/cpom`, `pref/sp/campinas/ottc`, `pref/sp/sorocaba/cpom`, mais DETRAN, laudos
veiculares, `sesp/*` e contas de concessionária.

#### 🟢 Entraram no catálogo (9)

| Slug | Relevância |
|---|---|
| `pref/sp/sorocaba/cnd` | **CND municipal nova, fora do nosso mapa de 85** — Sorocaba é cidade grande |
| `pref/sp/mogi-cruzes/cnd` | **Idem** — Mogi das Cruzes |
| `tribunal/tjsp/eproc-unificada` | Consulta processual unificada do TJSP no eproc |
| `tribunal/tjrj/processo-eproc` | Fecha a dúvida da §4.6: o slug **existe** (o dump antigo não o tinha) |
| `receita-federal/nfse-recebidas` · `/nfse-rec-det` · `/nfse-emit-det` | Família NFS-e nacional — relevante para Clearance |
| `incra/sigef/planta` | Vertical rural |
| `ecrvsp/atpv/consultar` | Veicular, fora de escopo |

**Consequência prática:** o catálogo do provedor **encolhe e cresce sem aviso**. Um mapa hardcoded
de slugs (como o da CND Municipal) apodrece em silêncio — vale um comando de auditoria que compare
`consultas.cnd_municipal.slugs` com o catálogo colado.

### 8.4 Fora de escopo por decisão (não é esquecimento)

Não implementar sem cliente pagante que peça nominalmente:

- **TJs dos outros 25 estados** um por um (`tjba/primeiro-grau`, `tjdf/nada-consta`, `tjgo`, `tjma`,
  `tjmg/processo`, `tjpa/cert-criminal`, `tjpr/processo`, `tjrs/primeiro-grau`, `tjto/cert-judicial`…).
- **TRT1–24 individuais** e as variantes `ceat-digital` — o CEAT já resolve por UF/município.
- **`tribunal/trt/processo`** (unificada dos 24 TRTs): **não aceita CPF/CNPJ**, só `grau` +
  `numero_processo`. É drill-down por processo, não busca por parte — não é a vitória nacional
  barata que aparenta.
- **`tribunal/trf{1..6}/certidao`** individuais — `tribunal/trf/cert-unificada` já cobre TRF1–6.
- **MPT por UF** — `mpt/cnf/unificada` já cobre PRT1–24.
- **`sefaz/{uf}/*`** — a unificada `sefaz/certidao-debitos` já resolve.
- **~80 prefeituras `pref/{uf}/{cidade}/cnd`** fora do mapa atual.
- **`registradores/{info-conta,matric/lista}`** — são gestão da própria conta (saldo, meus pedidos),
  não investigação de parte.
- **DETRAN, veículos, ECRVSP, SENATRAN, laudos veiculares, concessionárias de energia/saneamento,
  conselhos profissionais, Correios/IBGE, ANP/ANATEL/ANTT/ANVISA/SUSEP.**

### 8.5 Índice do catálogo por família

> **A lista completa dos 810 slugs, com o flag 🔒 de restrição, vive em
> [`catalogo.md`](catalogo.md).** O índice abaixo é a leitura curada: o que temos, o que
> falta e o que foi descartado por decisão.

Marcação: ✅ = tem contrato nesta doc · ⬜ = sem contrato. Famílias inteiras fora de escopo aparecem
só com a contagem.

**Receita Federal (31)** — ✅ `pgfn` · ✅ `pgfn/devedores` · ✅ `cpf` · ✅ `situacao` · ✅ `nfe` ·
✅ `cte` · ⬜ `cafir`(impl.) · ⬜ `nirf`(impl.) · ⬜ `cnpj`, `mei`, `simples`, `simples-das`,
`simples-dasn`, `simei-dasn`, `simei/mei/eg`, `simples/mei/eg`, `listar-das`, `irpf`, `perdcomp`,
`comprovante`, `agenda-tribut`, `radar`, `redesim/acompa`, `sicalc/darf`, `sal/cadastro`, `nfse`,
`nfse-emitidas`, `nfse-detalhes`, `pgfn/nova`, `pgfn/2via`, `pgfn/2via-list`.

**SEFAZ (147)** — ✅ `sefaz/certidao-debitos` (unificada). ⬜ 146 por UF/serviço (CND, NFC-e, NF-e,
DEC, IPVA, dívida ativa, CADIN, SPU…). Fora de escopo salvo `sefaz/spu/*` (imóvel da União).

**SINTEGRA (29)** — ✅ `sintegra/unificada`. ⬜ 27 UFs + `suframa`.

**Prefeituras (138)** — ✅ 78 `pref/{uf}/{cidade}/cnd` (contrato-padrão + mapa) · ✅ `sp/sao-paulo/`
`ccm`, `cadin`, `divida-ativa`, `valor-ref`, `iptu`, `debitos-iptu`, `iptu2via`, `dados-imovel` ·
✅ `sp/sao-paulo/ctm` (certidão mobiliária, 2026-08-22) · ⬜ 10 NFS-e municipais · ⬜ 8 CPOM · ⬜ demais
extras de SP (`ait`, `caixa-postal`, `dsv-digital`, `ep`, `multas`, `ottc`, `recursos`,
`tx-elevador`) · ⬜ `cnd`-variantes (`nada-consta`, `cert-cad`, `cert-trib`, `cndiptu`, `cne`, `iptu`).

**Tribunais (101)** — ✅ 28 (TJSP 1º/2º grau + pedido/obter, TJRJ ×3, TJSC ×3, TJMS ×2, TJMT, TRF3
×4, TRF2 eproc, TRF5, TRF unificada, TSE certidão e pje, TST cndt e banco-falencias, TRT2 ceat e
ceat-digital, TRT24 ceat, TRT6 certidao, STJ) · ⬜ 71 (demais TJs, TRT1–24, TRF1/2/4/5/6 certidão,
`trt/processo` unificada, `tse/{doador-fornecedor,situacao,titulo}`, `tst/validacao-cndt`,
variantes TJSP `pedido-certidao`/`obter-civel`/`selo-digital`/`obter-certidao`/`colegio-recursal`).

**Portal da Transparência + CGU + TCU (20)** — ✅ `ceis`, `cnep`, `tcu/cni`, `tcu/cnp`,
`tcu/consolidada-pj`, `cgu/cnc-tipo1` e `cgu/cnc-tipo2` (smoke `200`, classes gated),
**`cepim`, `leniencia`, `ceaf`** (smoke 2026-07-29, no ar) · ⬜ `auxilio`, `bpc`, `bolsa`, `busca`, `convenios`, `safra`,
`peti`, `repasse`, `seguro`, `servidor`, `tcu/inabilitados`, `tcu/inidoneos`.

**MP (30)** — ✅ `mpf/certidao-negativa`, `mpt/cnf/unificada`, `mp/sp/inquerito-civil` · ⬜
`mpf/{processos,lava-jato,amazonia-protege}` + 24 MPT por UF (redundantes com a unificada).

**CNJ / Justiça administrativa (6)** — ✅ `improbidade`, `mandados-prisao`, `seeu/processos`,
`carf/processo`, `comprot/processo`, `cade/processos` · ⬜ `serventias-extrajudiciais`,
`serventias-extrajud-lista`.

**Trabalhista/Previdência (10)** — ✅ `caixa/regularidade`, `mte/certidao-debitos`,
`sit/trabalho-escravo` · ⬜ `mte/processo-empregador`, `fgts/guia`, `fgts/guia-rapida`,
`dataprev/fap`, `dataprev/qualificacao`, `sit/caepi`, `cnis/pre-inscricao`.

**Ambiental / rural (17)** — ✅ `ibama/{autuacoes,certidao-debitos,certidao-embargos,
certificado-regularidade}`, `incra/sigef/parcelas` · ⬜ `car/imovel`(impl.), `sncr/ccir`(impl.),
`car/{demonstrativo,demonstrativo-pdf,download-shapefile}`, `incra/coordenadas`,
`incra/sigef/{detalhes-parcela,requerimentos}`, `sncr/imoveis`, `sema/mt/apf`, `sema/pa/ldi`,
`mda/sead/dap`, `mpa/pesq-brasil`.

**Cartórios / registros (14)** — ⛔ `cenprot-sp/protestos` (retirada em 21/12/2026) · ✅ `ieptb/protestos`
(credencial GOV.BR ligada; **pausado — `615` medido 2026-08-24**) · 🚫 `ieptb/protestos/detalhes-sp` (redundante com
`cenprot-sp/protestos`) · ⬜ 8 `registradores/*`, `onr/mapa-registro-imoveis`,
`registro-civil/val-cert-eletr`.

**PGE (7)** — ✅ `pge/sp/cndt`, `pge/sp/divida-ativa` · ⬜ `pge/{ba,ce,mt,rj}/divida-ativa`,
`pge/sp/emissao-gare`.

**INPI (5)** — ✅ `marcas-titular` · ⬜ `marcas`, `patentes`, `marcas-processo`,
`marcas-processo-resumida`.

**Antecedentes / polícia (7)** — ✅ `antecedentes-criminais/pf/emit` · ⬜ `pf/val`, **`sp`** (fila),
`mg`, `pf/regularidade-empresa`, `pm/pr/bateu`, `pm/sp/licenca-bombeiros`.

**Sanções internacionais (3)** — ✅ `ofac/sancoes`, `onu/sancoes`, `icij/offshore-leaks`.

**Junta Comercial SP (9)** — ⬜ todas (fila, item 6).

**Outros com contrato** — ✅ `bcb/valores-receber`, `cvm/processo-administrativo`,
`diario-oficial/sp/valor-venal` (documentado como **veículo**).

**Fora de escopo, sem contrato:** `detran` (96) · `contas` de concessionária (27) · `ecrvsp` (25) ·
`cro` + demais conselhos (28+) · `senatran` (12) · `der` (9) · `antt` (9) · `anp` (6) ·
`laudos-veiculares` (6) · `correios`/`ibge` (6) · `susep` (3) · `anvisa` (2) · `b3`, `cadastur`,
`siconfi`, `tesouro-nacional`, `inmetro`, `bombeiros/rj`, `dprf`, `dnit`, `prf`, `dpvat`, `serpro`,
`sesp`, `git-cidadao-pr`, `pedagios`, `buscador/google`, `cidadao-mg`, `ecac/*`, `fazenda/sped`,
`infosimples/certificado`, `registro-civil`, `sivisa/sp`, `tce/sp` (este último **está na fila**).

---

## 9. Regras duras

1. **`611` nunca vira "irregular"** — é INDETERMINADO (a origem não conseguiu emitir).
2. **`612` em fonte de LISTA é "nada consta" = Negativa** (resposta boa, não neutro).
3. **`606`/`607` são BILLABLE** — nunca "tentar até acertar"; o param exato vem do painel/doc antes.
4. **Pré-condição faltando → INDISPONÍVEL sem cobrar** (`aplicavelPara`), nunca disparar chamada que
   se sabe que vai falhar.
5. **`site_receipt` expira em 7 dias** — arquivar na hora, em qualquer `code`.
6. **Escada fiscal do contador segue fixa em 6 fontes**; o vertical advocacia é livre conforme
   [`../../verticais/advocacia/`](../../verticais/advocacia/README.md).
7. **Paginação nunca é automática** — cada página é chamada paga; é ação explícita do usuário.
8. **Nunca versionar** token, senha, certificado, CPF/CNPJ real ou parte processual.
9. **Testes e lint no container de teste** (`oficialdata-app-test-1`), artisan sempre como
   `-u www-data -e HOME=/tmp`.
10. **Working tree compartilhado** com outras sessões: commit por **pathspec**, nunca `-A` nem `.`.

---

## 10. Log

- 2026-10-07 — Detalhes SIGEF migrados ao próprio após job/PDF/patrimônio reais; contrato da revenda preservado para seleção explícita, sem fallback. Ver INCRA/SIGEF.

- **2026-09-13 — `bcb/valores-receber` positivo não tem recibo** (smoke R$ 0,20, CPF do lote 628, o
  primeiro positivo da base): `200` com `site_receipt: null` e `site_receipts: []`. O job só guardava
  recibo da origem ou evidência de "nada consta", e o achado saía sem comprovante. A fonte passou a
  implementar `FonteSemComprovanteDaOrigem` + `FonteComprovanteFicha`, o card acende em vermelho
  ("Valores a receber") e o lote 628 recebeu o comprovante com a hora real da consulta.
- **2026-07-29 — catálogo bruto substituído.** `../infosimples.md` deixou de ser o dump da página
  pública (860 slugs, v2.2.37) e passou a ser a listagem do painel autenticado: **810 slugs com o
  flag de acesso** (203 restritos). Diff: 59 saíram, 9 entraram — **7 dos removidos estavam no mapa
  de CND Municipal**, gerando `602` fatal. Cobertura recalculada: **151/810**.
- **2026-07-29 — snapshot de status da origem** colado do painel (janela de 6 h) e cruzado com o
  que está no ar: `tribunal/tjrj/pedido-cert` PAUSADA com a fonte vendável, 19 dos 85 municípios do
  mapa de CND degradados, 5 TRTs indisponíveis afetando 7 UFs no CEAT, e `ibama/autuacoes` com
  média de 212,9 s acima do timeout do provider. Registrado em §6.
- **2026-09-11 — CEAT medida TRT a TRT** (25 chamadas, R$ 5,88): contrato de params fechado nos 23
  TRTs com CEAT (§5.2), 4 formatos de saída que perdiam código/emissão/validade corrigidos, e a lista
  de pausados passou de `7,8,11,16,20` para `16,20,21` — TRT7, TRT8 e TRT11 reabertos por `200`,
  TRT21 pausado por `605` repetido. Detalhe em §6.C.
- **2026-07-29 — BUG corrigido no `certidao_tcu`** (fonte paga e LIGADA): tratada como lista, ela
  contava as 4 bases consultadas como apontamentos e devolvia **Positiva em toda consulta**.
  Passou a usar `Concerns\BasesConsultadas` (três estados), junto com as duas CNC; backfill
  corrigiu os 2 resultados do acervo (`Positiva` → `Negativa`). 7 testes de regressão.
- **2026-07-29 — `cgu/cnc-tipo2` implementada e validada** (R$ 0,48, 2 CPFs): `CguCncFonteBase`
  abstrata + as duas concretas. Confirmadas as 3 bases (CGU-PAD, ePAD, Banco de Sanções), mesmo
  preço da tipo1 e `url_detalhes` vazio nas três. PF-only por contrato da origem, não por gate.
- **2026-07-29 — smoke pago de `cgu/cnc-tipo1`** (R$ 0,24): `200` com as 5 bases nomeadas, PDF,
  validade de 30 dias e `header.price` real confirmado. Contrato de **`cgu/cnc-tipo2`** colado
  (PF-only por contrato: `cpf` é obrigatório e não há `cnpj`); classe ainda não escrita.
- **2026-07-29 — `cgu/cnc-tipo1` implementada** como `CguCncFonte` (gated, PJ-only, R$ 2,00, 9
  testes, zero chamada externa). Veredito por conjunção das bases, `612` → `NAO_ENCONTRADA`.
- **2026-07-29 — contrato de `cgu/cnc-tipo1` COMPLETO** (`200`, `611` e `612` colados do painel,
  sem chamada paga). É **certidão**, não lista, e aceita CPF além de CNPJ. Achado que muda o
  mapeamento: **`612` aqui não é "nada consta"** — o nada consta vem dentro do `200`, em
  `bases_dados_consultas[].situacao`. A suspeita de divergência de grafia do slug foi **descartada**:
  o eco `cgu/cnc-tipo-1` só aparece no exemplo de 2022; os de 2026 sob `2.2.38` ecoam
  `cgu/cnc-tipo1`. O `header.price` do exemplo `200` (`0.00002`) segue não-plausível — confirmar no
  smoke.
- **2026-07-29 — consolidação.** Este arquivo virou o documento canônico único da integração.
  Absorveu `contrato-api.md`, `fontes-fiscaldock.md`, `tribunais-certidoes-judiciais.md`,
  `endpoints-catalog.md`, `operacao-segura.md`, `smokes-2026-07-27-verticais-sp.md`,
  `fontes/pref-sp-sao-paulo-ccm.md` e os 8 arquivos de `docs/compliance/infosimples/`, todos
  apagados. Os arquivos de compliance eram **planos de 2026-04 com contratos inferidos** ("TBD",
  "confirmar no catálogo", `201` como sucesso) escritos antes das fontes existirem — o que era real
  neles (mensagens oficiais por código, regra de IM municipal) foi preservado aqui; o resto era
  inferência e foi descartado de propósito. Também removido `especialista-skill.md`, doc de tarefa
  de uma skill Codex instalada fora do repositório (`/root/.codex/skills/infosimples-specialist`,
  concluída em 2026-07-23), sem conteúdo de contrato. Cobertura medida pela primeira vez:
  **157/860 slugs**.
- 2026-07-28 — TJSP 1º e 2º grau confirmados em smoke pago (`200`, R$ 0,20, comprovante `.html`);
  descoberto que o 2º grau devolve lista de strings e que os dois graus são acervos separados.
- 2026-07-27 — 15 fontes das verticais SP passaram por smoke (R$ 5,08 do teto de R$ 10,00);
  `201` removido do grupo de sucesso; `FonteDadosInfoSimples` criada com o CCM; COMPROT confirmado
  pausado na origem; MTE e PGE-SP confirmados exigindo autorização manual no GOV.BR.
- 2026-07-26 — contratos de CADE, CVM e SEEU preservados e implementados atrás de gate, sem chamada
  paga.
- 2026-07-24 — evidência sintética de "nada consta"; `ibama_regularidade` ganhou status
  `SEM_REGISTRO`; preflight de `cadastro_pf` antes de `antecedentes_pf` para evitar `608`.
- 2026-07-22 — TJMS validado ponta a ponta em produção (`modelo="WEB - Ação Cível"`); gotcha do
  formato de `data_pedido` entre as etapas custou um `607`.
- 2026-07-21 — páginas de tribunais coladas do painel logado (v2.2.38); descobertos os `606`/`607`
  de CEAT (`nome`, `cpf_solicitante`), MPT (`uf`) e TRF unificada (`tipo`, `email`).
- **2026-08-23** — Contratos de **Minas Gerais** colados do painel, sem chamada paga: `tribunal/trf6/certidao` (§4.4 — cível/criminal federal de MG, sem GOV.BR, o único caminho para MG já que a `certidao_trf` unificada só devolve `trf1..trf5`), `tribunal/tjmg/processo` (§4.5 — relação processual, não certidão) e a nova **§4.11** com `sefaz/mg/certidao-debitos`, `sefaz/mg/cadin` e `sefaz/mg/protesto`. Achado que corrige a §4.1: o slug standalone de MG **não lista `cep`** e trata a credencial GOV.BR como opcional — a exigência anotada lá pode ser da unificada e precisa ser reconfirmada. Confirmado que **não existe certidão cível/criminal ESTADUAL de MG** no catálogo.
- **2026-08-24** — As 5 fontes de MG saíram do papel: `certidao_trf6_civel` e `certidao_trf6_criminal` (`CertidaoTrf6FonteBase` — `tipo_certidao` é escalar, então são DOIS itens comerciais, como `TcuCniFonteBase` faz com `tipo_relacao`), `tjmg_processos`, `sefaz_mg_cadin` e `sefaz_mg_protesto`. **Todas atrás de `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`, nenhuma smokada** — o contrato foi colado, não medido. `tjmg_processos` NÃO implementa `FonteProcessual` de propósito: a origem devolve movimentação de UM processo por chamada, e declarar o contrato faria o `TribunalRouter` rotear o segmento `8.13` para uma fonte incapaz de alimentar o monitoramento.
- **2026-08-24** — As 5 de MG **smokadas e VENDENDO** (R$ 1,56 no total, alvo `44230464000160`). `certidao_trf6_civel` e `_criminal` devolveram certidões DISTINTAS (`17332234/2026` e `17332240/2026`), provando que `tipo_certidao` separa os documentos; a mensagem confirma `considera_filiais` (*"CONSIDERANDO a relação de matriz e filiais"*). `tjmg_processos`: `200`, 15 processos, `lista_processos` confirmada como lista de **strings**. `sefaz_mg_cadin`: `200` com `consta_pendencia: false`. `sefaz_mg_protesto`: **`612` billable** (R$ 0,24) com *"A pesquisa não retornou nenhum PTA nesta data"* — nada consta legítimo. ⚠️ `tribunal/tjmg/processo` deu **`600` não-billable** na 1ª tentativa e passou nas seguintes: a origem é instável, o auto-retry cobre.

## PE exige credencial — 19/10/2026

- [x] Lote 1014 persistido confirma `606/fatal`, `billable=true`, exigindo um dos pares de login. Produção agora usa `CONSULTA_CND_ESTADUAL_UFS_GOVBR=MG,PE`; MG própria permanece no resolver. SP preservada.
- [x] Leitura local encontrou login/senha configurados, A1 inativo. PE agora recebe os parâmetros do login e fica aplicável; ausência de credencial a bloqueia. Isso não comprova consentimento/autenticação aceitos pelo portal. Sem nova chamada paga autorizada.
- [ ] Homologar PE com autorização de custo do operador; não usar cliente como sonda nem anunciar recuperação antes de emitir.

Log: 19/10/2026 — Configuração PE propagada aos seis containers, quatro workers com PIDs novos após saída graciosa. Inode do `.env` preservado e lido no container; sem recreate de app/RPA. 102 testes/237 asserções (vigia, breaker, credencial e roteamento) aprovados, Pint aprovado. Nenhuma consulta externa paga, cobrança ou estorno.

## PI em duas etapas — 19/10/2026

Contrato colado do painel pelo operador, sem chamada paga:

| Slug | Params | Resposta | Preço |
|---|---|---|---|
| `sefaz/pi/certidao-debitos` | `cnpj` \| `cpf` | `data[0].mensagem` ("Operação realizada com sucesso"). Só SOLICITA: "a emissão não é em tempo real" | ~0,24 |
| `sefaz/pi/visualizar-cert` | `cnpj` \| `cpf` + **`tipo_certidao`✅** ∈ `cnda` · `cnd` | `autenticidade`, `certidao_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_data`, `mensagem`, `validade_data`, `site_receipt`. Origem: `siatweb.sefaz.pi.gov.br/certidao/consultas/consultar-solicitacao-certidao` | 0,24 + **0,04 adicional** |

Lote 1015 (18/10) chamou só a primeira: cobrado, sem documento. Consumo em `CndEstadualPiFonte` (duas etapas, `tipo_certidao=cnd`).
