---
status: concluido
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, onr, api, cartorio, serventia]
---

# ONR — localizador de serventias e endereçamento único do pedido

[Ficha do provedor](README.md) · [Ledger](smokes.md) · [Robôs de matrícula/certidão](robos-matricula-certidao.md) ·
[Contrato da API](../../plataforma/api/README.md)

Desenho aprovado pelo Felipe em 29/10/2026 e revisado no mesmo dia contra o código — a revisão
achou catálogo nosso que o primeiro desenho ignorava, e trocou a fonte da Peça 0. Nada
implementado ainda. Escopo fechado em 29/10/2026 (opção **(a)**: sem circunscrição).

## Intenção e motivo

As duas APIs de documento do RI Digital (`visualizacao-matricula`, `certidao-inteiro-teor`)
endereçam o pedido por **matrícula + `imovel_cartorio` (ordinal inteiro) + município DO CARTÓRIO +
UF** (`advocacia.requisitos_alvo`, `EspecificacaoRiDigital::parametrosDoImovel`). Isso exige do
cliente três coisas que ele normalmente não tem:

1. **qual é o ordinal** do registro de imóveis (`1` para o 1º RI; mandar `"1º RI - Taquaritinga"` é
   `607` **faturado** pela origem);
2. **o município da serventia, não o do imóvel** — medido em 2026-08-11: imóvel de Fernando Prestes
   está matriculado no RI de Taquaritinga;
3. saber de antemão que aquela serventia atende, e com que grafia o portal a chama.

Errar 1, 2 ou 3 não protocola nada: a cotação falha e a consulta fica `602` sem cobrar — mas o
cliente só descobre tentando, e a integração dele fica adivinhando. Hoje nenhum endpoint responde
"qual é a serventia, e com que números eu peço nela".

Pedido do Felipe: **um endereçamento que sirva qualquer cartório do Brasil**, e **um endpoint que
localize a serventia**.

## Objetivos

1. O cliente endereça o pedido com o que ele tem na mão (CNS, CNM, ou município+UF), sem precisar
   acertar o ordinal nem a grafia da serventia.
2. Existe um endpoint que localiza a serventia e devolve, pronto, o conjunto de parâmetros que os
   endpoints de documento exigem — inclusive nas cidades de grafia composta, onde hoje o cliente
   não tem como adivinhar o valor aceito.
3. Nada disso cria ato pago novo, nem ocupa a fila do robô ONR.

## Não-objetivos

- **Fundir os dois slugs de documento.** Fé pública, preço e prazo são diferentes; são produtos
  diferentes, com escopo (`consultas:{slug}`), cota e cobrança próprios. O que fica único é o
  **endereçamento**, não o endpoint de venda.
- **Busca por endereço, coordenada ou área.** É a frente do mapa ONR, com gate fechado — ver
  [mapa-localizacao.md](mapa-localizacao.md).
- **Campos novos de CNS/CNM nas telas.** Esta frente é da API; a tela herda a resolução por baixo
  onde o alvo já traz os quatro campos, e ganha campo próprio em frente separada.
- **Trocar o endereçamento do caminho PAGO** (`rpa-onr` casa o dropdown por prefixo numérico).
  Endereçar por `id_portal` mexeria no ato; fica fora.
- **Tabela nacional completa de CNS.** O CNS entra onde foi medido; coluna nula é resposta honesta.
- Mexer em preço, cota, taxa de degrau ou gates de liberação.

## Anti-objetivos (falha mesmo funcionando)

- 🔴 **Tentar mais de um cartório para "achar" a matrícula.** Cada tentativa é emolumento de
  terceiro pago pela nossa conta PJ, e ato registral não estorna. Ambiguidade devolve candidatos ao
  cliente; quem escolhe é ele.
- 🔴 **Deduzir CNS, ou deduzir ordinal de nome que não o traz.** Sem medição, fica nulo.
- 🔴 **Barrar venda que funciona hoje com base em medição velha.** A base informa; ela não veta o
  contrato publicado (ver Peça 2, precedência 1).
- 🔴 **Criar um segundo catálogo do mesmo fato.** Já existe um; dois divergem.
- Transformar o localizador em consulta cobrada.
- Ocupar a fila única do ONR com varredura. O robô autenticado não varre.

## Restrições do terreno (medidas, não inferidas)

- **Já temos o catálogo, de graça e SEM sessão.** `onr:medir-cartorios`
  (`app/Console/Commands/MedirCartoriosOnrCommand.php`) lê a página **pública** de taxas e grava
  `CoberturaOnr::arquivoCartorios()` — snapshots em
  `app/Services/Consultas/Cartorio/dados/{cartorios-onr.php,cobertura-onr.php}`, com `medido_em` por
  UF. `CotacaoRiDigital::cartorios()` já serve com isso o seletor "Cartório (nº do RI)" da tela,
  com cache de uma semana. **A Peça 0 passa a ser a forma consultável desse dado, não uma segunda
  medição.**
- **Cobertura divergente por serviço, medida.** O snapshot `cobertura-onr.php` (gerado por
  `onr:medir-cobertura`, irmão do `onr:medir-cartorios`) é indexado por `servicos.matricula` /
  `servicos.certidao`, e `CoberturaOnr::resumo()` já publica `so_certidao` e `ufs_divergentes` — a
  cobertura da certidão **contém** a da matrícula com municípios a mais. Os formulários também divergem: a
  visualização é `frmSolicitacaoMatricula.aspx?UF={1..27}` (id = posição alfabética do nome do
  estado, `urlFormularioVm`) e a certidão é `CertidaoDigital/Formulario.aspx` com outro mapa
  (`UFS_CERTIDAO`: `AM=3`/`AP=4`, contra `AP=3`/`AM=4` da VM). Base sem dimensão de serviço barraria
  pedido de certidão que funciona hoje.
- **Grafia composta de cidade existe e é obrigatória.** No snapshot, a CHAVE de município já vem
  composta: `SERRA - 1° OFÍCIO DA 1° ZONA DE SERRA` (`01º RI`) e `SERRA - 1° OFÍCIO DA 2° ZONA DE
  SERRA` (`02º RI`); Niterói tem oito, Nova Iguaçu, Sobral, Cariacica e Cachoeiro de Itapemirim
  seguem o padrão. 🔴 **E o ordinal colide dentro da mesma cidade real:** `NITERÓI - 2º REGISTRO DE
  IMÓVEIS DA 1º CIRCUNSCRIÇÃO` e `NITERÓI - 2º REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO (ANTIGO
  6°RGI DE NITERÓI)` são **as duas `02º RI`** — quem busca por "Niterói" recebe dois candidatos de
  ordinal 2, distinguíveis só pela grafia composta. O `prepararFormularioVm` exige **exatamente
  uma** opção de `#dpdCidade` com match normalizado — qualquer outra coisa é `LAYOUT_DESCONHECIDO`.
  Logo `(municipio, ordinal)` **não identifica serventia**, e o valor aceito em `imovel_municipio` é
  a string composta inteira.
- **Serventia sem ordinal no nome existe e hoje é inendereçável.** `CotacaoRiDigital` descarta a
  linha (`CotacaoRiDigital.php:139-140`) e `BemEncontrado::registro()` devolve
  `cartorio_numero = null` de propósito ("Serviço de Registro de Imóveis de Caeté-MG").
- **CNS sai de graça do assistente da certidão** (`certidao-formulario.js:168`,
  `PorMatriculaComComplemento:hdnIDCartorio`, 6 dígitos, já conferido contra o prefixo do CNM) —
  medição, não dedução. Mas custa ~6 postbacks por serventia **na sessão única**, então não vira
  varredura.
- **A cascata autenticada da VM** (`vm-formulario.js:45-57`: `#dpdCidade` + `GetCartorios` →
  `['idPortal','1º RI de X','True|False']`) fica como **conferência pontual** do ordinal/flag, não
  como fonte de massa: o `rpa-onr` serializa trabalho de ONR por conta e a sessão é frágil a
  restart (memórias `project_chrome_login_govbr_confiavel`,
  `feedback_restart_rpa_conferir_painel_sessoes`).
- **Mapa ONR está fora.** `consultaCartorioPorCodigoIbge` **não entrega o ordinal do pedido**
  ([mapa-localizacao.md](mapa-localizacao.md#contratos-complementares-do-frontend--mapeamento-de-16102026))
  e o Termo de Uso (§§5, 6.2(d), 8) condiciona uso comercial, com a autorização ao
  `servicedesk@onr.org.br` **preparada e não enviada**.
- **Nunca criar migration nova** (CLAUDE.md): a tabela entra em
  `database/migrations/2026_08_12_000002_create_cartorio_documentos_pedidos_table.php`, com o
  `CREATE TABLE` aplicado como delta em produção e `docs/plataforma/schema.md` no mesmo commit.
- **Rota nova exige `php artisan route:cache`**; `config:cache` que toque o worker exige
  `queue:restart` imediatamente, conferindo PID.

## Peça 0 — `cartorio_serventias`, forma consultável do catálogo que já medimos

Uma linha por **(serviço, serventia)**, alimentada pelo `onr:medir-cartorios` (página pública,
R$ 0, sem sessão):

| Coluna | Por que existe |
|---|---|
| `servico` | `matricula` \| `certidao` — as coberturas divergem; sem isto a base barra certidão que funciona |
| `uf` (2) | a medição é por UF, com `medido_em` por UF |
| `municipio` (120) + `municipio_slug` (120) | o cliente digita à mão; o slug casa "Taquaritinga", "TAQUARITINGA" e "taquaritinga " |
| `opcao_cidade` (160) | **a string exata que o portal publica** na opção de cidade, composta inclusive (`SERRA - 1° OFÍCIO DA 1° ZONA DE SERRA`, `NITERÓI - 14º REGISTRO DE IMÓVEIS…`). É o valor que vai em `imovel_municipio`, e é justamente o que a `CoberturaOnr` reduz a município ao exibir |
| `cidade_base_slug` (120) | o prefixo da composta ("serra"), para a busca do cliente casar pela cidade que ele conhece |
| `ordinal` (smallint, **nullable**) | o `imovel_cartorio` do pedido quando o nome traz prefixo numérico; nulo em "Serviço de Registro de Imóveis de Caeté-MG" |
| `nome` | como a origem escreve |
| `enderecavel` (bool) | `false` em dois casos, e nos dois a serventia aparece no localizador **com o motivo**, em vez de sumir: (1) não há ordinal, porque o caminho pago casa por prefixo numérico; (2) o rótulo medido diz que a serventia está extinta (`IRATI 1° RI - (CARTÓRIO EXTINTO)`, 30/10/2026) — pedido lá volta faturado |
| `id_cidade_portal` / `id_portal` (nullable) | preenchidos só quando a conferência pontual pela cascata autenticada passar por ali |
| `atende` (bool) | o que a medição diz; **informativo** |
| `cns` (6, nullable) | medido, nunca deduzido |
| `medido_em` | a linha é afirmação datada, igual a qualquer doc |

Único: (`servico`, `uf`, `opcao_cidade`, `ordinal`) — com `ordinal` nulo desempatado por `nome`.
Índices de busca: (`servico`, `uf`, `municipio_slug`) e (`servico`, `uf`, `cidade_base_slug`).

**Carga e refresh:** o `onr:medir-cartorios` ganha a escrita na tabela, mantendo os snapshots como
estão — `CotacaoRiDigital` e o painel continuam lendo o que leem hoje, e **a tabela não é um segundo
catálogo**: é o mesmo passe, materializado para consulta. Agendamento mensal, mais execução sob
demanda.

**CNS:** entra por quatro origens medidas — o CNM que o cliente manda (6 primeiros dígitos), o
`cns_serventia` da pesquisa prévia (`BemEncontrado`), o 3º bloco do Número Registral dos nossos
protocolos (`062661` = 1º RI de Dourados) e o `hdnIDCartorio` do assistente da certidão, lido
**oportunisticamente** (quando um pedido real já está naquela tela) e por resolução pontual, nunca
em varredura. Conflito entre origens não elege vencedor: fica nulo e registra.

## Peça 1 — `GET /v1/cartorios` (grátis, não é consulta)

Lê a base, não chama origem. `servico` é parâmetro (default: as duas, marcando cada item).
Entradas aceitas, uma por chamada:

| Parâmetro | Resposta |
|---|---|
| `uf` + `municipio` | serventias da cidade, inclusive as de grafia composta cujo prefixo casa |
| `cns` | a serventia daquele CNS, quando medido |
| `matricula` em CNM | serventia do CNS embutido |
| `termo` | busca por nome/município dentro de uma UF |

Cada item traz `servico`, `cns`, `ordinal`, `nome`, `municipio`, `uf`, `atende`, `enderecavel`,
`medido_em` e `params_pedido: {imovel_cartorio, imovel_municipio, imovel_uf}`, onde
`imovel_municipio` é **a `opcao_cidade` exata** — é o que faz o pedido funcionar em Serra e Niterói
sem parâmetro novo no contrato. Serventia `enderecavel: false` vem **sem** `params_pedido`, com o
motivo em texto.

Não cobra, não gasta cota, não chama origem: mesma natureza do `GET /v1/token`. Por isso **sem
escopo por fonte** — `api.token` + `throttle:api`. Cidade sem serventia responde lista vazia com a
data da medição, não 404 mudo.

## Peça 2 — endereçamento único nos dois endpoints de documento

`imovel_cartorio` passa a **opcional**, e qualquer um destes endereça, nesta precedência:

1. `imovel_cartorio` explícito (+ município + UF) — **o contrato de hoje continua valendo e
   continua vencendo**. A base é informativa aqui: medição de um mês atrás não barra pedido que
   funciona. `atende: false` e cidade fora da base só produzem `602` nos modos 2–4.
2. `imovel_cns` (6 dígitos), parâmetro novo e opcional da spec.
3. `imovel_matricula` em **CNM** — `CCCCCC.L.NNNNNNN-DD`, 16 dígitos, CNS nos 6 primeiros
   ([estrutura medida](../../produtos/busca-matricula-localizacao.md), seção "Relações e
   resultados"); com ou sem pontuação; ler o CNS não valida autenticidade nem situação. 🔴 O CNM
   serve para **achar a serventia**; para a visualização o pedido segue com a **matrícula curta**,
   porque `validarConfirmacaoVm` compara o que a tela ecoa em `#lblMatricula` com o que mandamos e
   não há medição de CNM naquele formulário. Publicar a entrada por CNM exige antes um smoke R$ 0
   (só preparo) nessa tela.
4. `imovel_municipio` + `imovel_uf` quando a base tem **uma única** serventia endereçável para
   aquele serviço naquela cidade.

Ambiguidade (2+ serventias, nenhum CNS) → `602` **sem cobrar**, com `candidatos[]` no corpo — cada
um com seu `params_pedido`, que nas cidades compostas são **diferentes entre si**. Serventia sem
ordinal → `602` dizendo que a origem não publica número para ela. Cidade fora da base → `602` com a
data da medição.

🔴 **A resolução roda antes da cotação e vale para orçamento e execução**, pelo mesmo caminho: entra
em `App\Support\Api\CamposDeAlvo`, que é onde `OrcamentoController` e `ExecutarConsultaController`
já leem o alvo justamente para não divergirem. Como ela **materializa os quatro campos** antes da
`AplicabilidadeMatriz`, `advocacia.requisitos_alvo` não precisa aprender disjunção — o que muda é a
**mensagem** de campo faltando, que passa a dizer qual combinação falta e a apontar o localizador.
A tela herda a resolução por baixo; campos de CNS/CNM e escolha de candidatos na tela são frente
separada.

## Prova, sem gastar

- Base semeada a partir dos snapshots já medidos — zero rede. Casos: **Dourados/MS** (1º e 2º RI,
  CNS `062661` e `164368` medidos → ambiguidade), **Niterói/RJ** (duas serventias `02º RI` na
  mesma cidade → `params_pedido` distintos só pela `opcao_cidade`), **Caeté/MG** (sem ordinal → `enderecavel: false`),
  **Lages/SC** (serventia do E2E real de 19/10), e uma cidade presente na cobertura da certidão e
  ausente na da matrícula (→ `servico` no unique).
- Pest: precedência, ambiguidade, compatibilidade do contrato antigo, CNM com/sem pontuação e com
  zeros à esquerda, e **orçamento e execução resolvendo o MESMO alvo**.
- Teste Node para o parse do CNM e da cascata.
- Smoke R$ 0 (só preparo, sem Concluir) para a entrada por CNM na visualização, antes de publicá-la.
- Ledger em [smokes.md](smokes.md): R$ 0, o que foi lido, e `atende`/contagens como afirmações
  datadas — não cobertura homologada.

## Limite honesto do que isso promete

"Um endpoint para todos os cartórios" = **aceita qualquer serventia como entrada e diz a verdade
sobre ela**. Cobertura segue por serventia e por serviço: `atende: false` avisa antes de queimar
chamada, serventia sem ordinal é declarada inendereçável, e cartório que não cota continua `602`
sem cobrança. Não afirmar atendimento universal nem prazo igual entre serventias.

## 🔴 Pergunta aberta — município do imóvel ≠ município da serventia

O caso que motiva o documento **não é resolvido por esta frente**: *Fernando Prestes* não existe nas
listas do portal (conferido: zero ocorrências nos dois snapshots), porque quem atende é o RI de
**Taquaritinga**. Quem só sabe a cidade do imóvel recebe lista vazia e, na precedência 4, `602`.
Hoje esse cliente consegue pedir — mandando Taquaritinga + 1 — se souber disso.

Mapear município do imóvel → serventia competente exige fonte que este desenho exclui: a tabela de
**circunscrições** (CNJ/corregedorias estaduais) ou o mapa ONR, que depende de enviar ao
`servicedesk@onr.org.br` a autorização já redigida.

**Decidido pelo Felipe em 29/10/2026: (a).** A lista vazia é o desfecho honesto desta frente, com a
data da medição e o motivo. Circunscrição vira frente própria, não entra no escopo. O que mitiga na
prática é a cadeia que já vendemos: a **Pesquisa Prévia** devolve `cns` + matrícula, então quem
chega por ela endereça o documento sem saber nada de cartório; quem chega só com a cidade do imóvel
recebe lista vazia e a orientação de começar pela Pesquisa Prévia.

## Registro no mesmo commit da implementação

`docs/plataforma/schema.md` (tabela nova) · [README do ONR](README.md) e [smokes](smokes.md) ·
[contrato da API](../../plataforma/api/README.md) com o endpoint gratuito e o endereçamento novo ·
`docs/backlog.md`, uma linha.

## Decisões que tomei (minhas, não do Felipe)

1. **Fonte da Peça 0 = o passe público que já existe** (`onr:medir-cartorios`), não a cascata
   autenticada: mesmo dado, R$ 0, sem sessão, fora da fila do ONR — e sem criar segundo catálogo.
2. Dimensão `servico` na base e no localizador, porque as coberturas divergem medidamente.
3. `opcao_cidade` em vez de parâmetro novo no contrato: a grafia composta vai em `imovel_municipio`.
4. `ordinal` nullable + `enderecavel`: serventia sem número aparece com motivo, em vez de sumir.
5. A base **não veta** a precedência 1. Contrato publicado não cai por medição velha.
6. CNS do assistente da certidão é medição válida, mas oportunística — nunca varredura na sessão
   única.
7. CNM resolve a serventia; a visualização recebe a matrícula curta, e a entrada por CNM só publica
   depois de smoke R$ 0.
8. Localizador sem escopo por fonte (não executa consulta, não chama origem).
9. Resolução dentro de `CamposDeAlvo`, materializando os quatro campos — `requisitos_alvo` fica como
   está.
10. Tabela na migration de cartório existente, pela regra de nunca criar migration.

## Deixado ao builder

Nomes de classes e do comando, formato exato do JSON dentro do envelope `RespostaApi`, paginação e
`limit` do localizador, nomes de índice, textos das mensagens, cadência exata do refresh e do
enriquecimento de CNS, e se o localizador também aparece como card no marketplace.

## Log de progresso

- **2026-10-29** — desenho aprovado pelo Felipe; escopo (a) escolhido por ele (município do imóvel ≠
  da serventia devolve lista vazia honesta; circunscrição vira frente própria). Plano de
  implementação escrito em 10 tasks.
- **2026-10-30** — implementado e revisado task a task, R$ 0 de origem. O que ficou no código:
  `Cnm::de()` (só número, nunca prosa, nunca matrícula zero) · tabela `cartorio_serventias` +
  `CartorioServentia` · `CatalogoServentias` (busca por cidade/CNS/termo, e a regra de frescor num
  lugar só, `medidoEmDe()`, data mais antiga) · `onr:medir-cartorios` espelhando cada UF medida na
  tabela · `onr:cns-serventias` preenchendo `cns` só quando a serventia confere · `GET /v1/cartorios`
  grátis · `ResolvedorEnderecoImovel` com as quatro precedências · ligação em `CamposDeAlvo` e nas
  duas Fontes.
- **2026-10-30** — três defeitos que a revisão pegou e que valem registro, porque os três custariam
  dinheiro de terceiro: (1) o `onr:cns-serventias` gravaria o CNS do RI de **Taquaritinga** na linha
  de **Fernando Prestes**, porque casava pelo município do IMÓVEL enquanto o ordinal vinha do NOME do
  cartório — agora exige que o nome contenha o município e conta o que pulou; (2) o localizador
  devolvia `params_pedido` copiável para serventia com `atende: false`; (3) `imovel_cns` junto de um
  CNM de outra serventia era normalizado às cegas, o que mandaria uma matrícula curta de aparência
  legítima ao cartório errado — hoje é recusa sem cobrar, sem desempate.
- **2026-10-30** — um defeito de **teste** com a mesma gravidade: o teste da carga rodava
  `onr:medir-cartorios` com o caminho do snapshot fixo e regravaria o arquivo versionado de ~3,5 mil
  serventias desta working tree (que é produção) com as 2 linhas do mock. O caminho virou
  `config('rpa.onr.arquivo_cartorios')`, com o `__DIR__` de sempre como default, e o teste afirma o
  sha1 do arquivo real intacto.
- **2026-10-30** — em produção: tabela criada por `psql`, rota no ar (`401` sem token), workers
  reciclados com PID conferido, e **7.121 serventias carregadas nos dois serviços** — 3.678 em
  `certidao` e 3.443 em `matricula`. A divergência de 235 é a prova de que a coluna `servico`
  precisava existir. `cns` nulo em todas: a página pública não o publica, e o enriquecimento pela
  Pesquisa Prévia esbarrou num limite medido (754 imóveis com CNS guardado, mas `municipio` nulo, e
  os dois rótulos usam numerações diferentes — circunscrição contra ordinal de RI, que em Niterói
  divergem de propósito). Detalhe no [ledger](smokes.md).
- **2026-10-30** — contradição deixou de ser preferência em mais dois pontos: `imovel_cns` junto de
  `imovel_cartorio` e `imovel_cns` junto de um `imovel_municipio` de outra serventia. O segundo era o
  pior dos dois e eu não o tinha visto — `enderecar()` sobrescrevia `imovel_municipio` em silêncio
  ("Taquaritinga" virava "DOURADOS"). A doc também parou de facilitar o payload ruim: `imovel_cns`
  perdeu o exemplo de campo, e a descrição diz "**ou** o CNS **ou** cartório+município+UF, nunca os
  dois". 🔴 **Para quem for encher o `cns` (sobra nº 1):** isso destrava os caminhos CNS+cartório e
  CNM+cartório, que hoje sempre recusam por falta de confirmação — e aí a comparação
  `cnsConfereComOCartorio()` precisa passar a conferir a **UF** também, porque ela casa só ordinal e
  município, e cidade homônima em dois estados confirmaria errado.
- **2026-10-30** — a review final da branch barrou a entrega e achou o pior defeito de todos, que
  passou por sete revisões de task: a reescrita da matrícula a partir do CNM era **incondicional**.
  Como o contrato publica "zeros à esquerda são aceitos", um `21916` zero-padded a 16 dígitos era
  lido como CNM e virava `219` — pedido pago, sem estorno, para outro documento. E havia teste
  fixando que CNM + `imovel_cartorio=2` endereçava no cartório 2 embora o CNS do CNM fosse o 1.
  Hoje a reescrita exige serventia confirmada, e sem confirmação a recusa é de graça.
- **2026-10-30** — a recusa chega ao cliente com os candidatos. Antes, `imovel_cartorio` em
  `advocacia.requisitos_alvo` fazia a matriz excluir por `FALTA_DADO` antes de perguntar o motivo à
  fonte: o dinheiro estava certo (`602`, sem cobrar) e a mensagem era "campo obrigatório ausente",
  culpando o cliente por um campo que a plataforma deriva. Contrato novo `FonteRecusaDefinitiva`,
  consultado antes do `FALTA_DADO` e implementado só pelas duas fontes do RI Digital — `requisitos_alvo`
  fica intacto, porque é dele que a TELA monta o formulário, e a tela não tem resolvedor.
