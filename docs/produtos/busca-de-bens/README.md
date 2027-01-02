---
status: concluido
atualizado: 2026-12-20
owner: OficialData
tags: [produtos, busca-de-bens]
---

# Busca de Bens — o patrimônio rastreável de um CPF/CNPJ

> ⚠️ **Esta é a SPEC de desenho.** O estado real (F1 entregue, desvios com motivo, varredura do
> catálogo, decisões) vive em **[`estado-atual.md`](estado-atual.md)** — leia lá primeiro.
> **Status:** spec escrita em 2026-08-11 · **F1 entregue em 2026-08-12** · **F2/ONR entregue e
> provada em 2026-08-19** · **em janela fechada
> desde 2026-08-18: só admin abre a tela** — ver §10.
> **Verticais:** advocacia (execução, divórcio, inventário, fraude à execução) e imobiliária
> (due diligence do vendedor). Mesmo motor, empacotamento diferente — ver
> [`../../verticais/advocacia/`](../../verticais/advocacia/README.md) e [`../../verticais/imobiliaria/`](../../verticais/imobiliaria/README.md).

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|

## 1. A promessa honesta

O produto responde **"que bens deste CPF/CNPJ conseguimos rastrear em base oficial"** — nunca
"todos os bens da pessoa". A diferença não é marketing: é a mesma classe de defeito do falso
"nada consta" ([[project-falso-nada-consta-lista]]) e da certidão consolidada lida como lista
([[project-certidao-consolidada-bases]]). Ausência aqui é **ausência na base consultada**.

Três frases que precisam aparecer na TELA, não só nesta spec:

1. **Vínculo registral ≠ propriedade.** A Pesquisa Prévia do ONR devolve matrículas ligadas ao
   documento — o alvo pode ser proprietário, **ex**-proprietário, credor, usufrutuário ou locador.
   Renderizar "imóvel de Fulano" a partir da prévia é afirmar o que a fonte não disse.
2. **Corte temporal 1º/01/1976.** Antes disso o ato é "transcrição" e **não entra** na busca.
3. **Cobertura declarada por UF.** A prévia tem 27 UFs mapeadas, mas cada UF é um pedido e uma
   cobrança; hoje 26 têm preço vendável. Cartório indisponível ou acervo incompleto não vira
   “nada consta”.

## 2. O que já está no ar (descoberta por CPF/CNPJ, sem identificador do bem)

Fontes registradas, liberadas em prod, já respondendo "bens do titular":

| Fonte | Bem que revela | Custo |
|---|---|---|
| `pesquisa_previa_bens` | matrículas urbanas em que o CPF/CNPJ aparece, por UF (ONR); nasce como indício e encadeia para a prova registral | emolumento da UF + margem do plano |
| `imoveis_iptu` | imóveis no IPTU de São Luís/MA, com inscrição e endereço (contribuinte, não dono); fora do kit nacional | R$ 0 |
| `spu_dados_imoveis` | imóveis da União ocupados (terreno de marinha, aforamento) — `lista_imoveis`, RIP | ~R$ 0,24 |
| `spu_certidao_imoveis` | mesma relação, com documento oponível | ~R$ 0,26 |
| `sigef_parcelas` | parcelas rurais georreferenciadas em nome do alvo (INCRA) | origem própria gratuita; captcha separado, ver contrato INCRA |
| `inpi_marcas_titular` | marcas registradas | ~R$ 0,26 |
| `bcb_valores_receber` | dinheiro esquecido em instituição financeira | ~R$ 0,26 |

Implementadas e **desligadas** (fora de `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`):
`jucesp_nire_socio` (empresas onde é sócio, SP — exige GOV.BR) e `icij_offshore_leaks`.

Fontes que **aprofundam** um bem já identificado, nunca descobrem:
`cafir_imovel`(cib) · `nirf_imovel`(nirf) · `car_imovel`/`car_demonstrativo`(car) ·
`onr_mapa_registro`(car) · `sncr_ccir`(código+uf+município) · `registradores_matricula`(matrícula
+cartório+município+uf) · `pref_sp_valor_referencia`(sql). Requisitos em
`config/advocacia.php` → `requisitos_alvo`.

## 3. ONR / RI Digital — integração direta entregue

**Contrato medido e fluxo pago provado em 2026-08-19.** A Pesquisa Nacional de Bens entra pelo
provider `rpa_onr`; visualização e certidão de inteiro teor continuam nos endpoints
`registradores/*` da InfoSimples, sobre o mesmo ecossistema RI Digital do ONR.

| | **Pesquisa Prévia** (`/PO/`) | **Pesquisa Qualificada** (`/CE/`) | **Matrícula** (já no ar) |
|---|---|---|---|
| Papel | descobre | confirma | documenta |
| Entrada | CPF/CNPJ + escopo nacional **ou** UFs | CPF/CNPJ + UF + cidade + **cartórios** | matrícula + cartório + município + UF |
| Saída | **número da matrícula** | direitos ativos e ônus, detalhados | visualização da matrícula |
| Prazo | **~1 min** após confirmação do pagamento | imediato se nada consta; **até 5 dias úteis** com ocorrência | ~155 s |
| Preço | créditos pré-pagos, tabela do portal | **tabela de custas de cada estado** (varia por UF) | ~R$ 60 (emolumento) |
| Cobertura | 27 UFs mapeadas; uma UF por pedido e 26 com preço vendável hoje | por cartório escolhido | nacional |
| Valor legal | conferência, **não é certidão** | conferência, **não é certidão** | documento |

Notas que mudam o desenho:

- 🔴 **A prévia não confirma titularidade** (§1.1). O resultado alimenta a qualificada, que é quem
  diz se o vínculo está ativo e qual é.
- 🔴 **"Matrícula não informada" ou registro desatualizado na prévia obriga a qualificada** — que
  cobra emolumento novo. O funil tem 3 cobranças, não 1.
- ⚠️ **Preço variável por UF** e sem tabela única. Mesmo problema já enfrentado no
  `registradores_matricula`; a decisão de lá (repasse de emolumento + taxa de serviço separada)
  vale aqui inteira, inclusive a parte fiscal.
- ⚠️ **A Qualificada é assíncrona de dias.** Não cabe em job síncrono nem em SSE — é o padrão de
  pedido represado + notificação, igual às certidões 2 etapas
  ([[project-certidoes-2-etapas-email]]).
- 🔴 **InfoSimples NÃO expõe a prévia nem a qualificada.** A decisão foi integrar a prévia
  diretamente ao ONR (`PesquisaPreviaBensFonte` + provider `rpa_onr`). Os endpoints InfoSimples
  `registradores/matric/*` e `registradores/certid/*` entram no passo seguinte, para a prova.

## 4. Complementos (fora do ONR)

| Fonte | O que acrescenta | Como se paga | Prioridade |
|---|---|---|---|
| **CENSEC / CEP** (`buscacep.org.br`) | escrituras e procurações por CPF/CNPJ — compra e venda, doação, inventário. **Aparece antes de a matrícula ser atualizada** | certificado ICP-Brasil (CNJ abriu a qualquer interessado); per-consulta | alta — casa com o roadmap de cert A1 |
| **CNIB** (`indisponibilidade.org.br`) | indisponibilidade de bens por CPF — sinal de constrição | consulta pública | média |
| **Dados abertos RFB (QSA)** | participação societária **nacional**; substitui `jucesp_nire_socio` fora de SP | **R$ 0**, dump mensal | alta (custo zero) |
| `sigef_detalhes_parcela` (própria, `rpa_sigef_detalhes`) | `codigo_parcela` UUID → **cartório + matrícula limpa + CNS + situação registral** | Origem R$0; captcha variável; venda padrão R$2,99 | alta — liga SIGEF → matrícula; não comprova propriedade |
| `cnj/serventias-extrajud-lista` (InfoSimples) | `municipio`+`uf` → cartórios com CNS; vira dropdown de `imovel_cartorio` | ~R$ 0,26 | alta — hoje o usuário adivinha o cartório |
| `anp/postos` (InfoSimples) | `cnpj` → **todos os postos** do CNPJ: endereço, tanques, bicos, sócios | ~R$ 0,26 | média |
| `cadastur/prestadores` | `cnpj`+`uf` → hotel/pousada/agência | ~R$ 0,26 | baixa |
| ANAC/RAB · Tribunal Marítimo | aeronave e embarcação por proprietário | registro público, sem provedor | baixa — validar se há busca por documento |
| `receita-federal/irpf` | **não traz bens** (verificado). Traz restituição + banco/agência/PIX | ~R$ 0,26 | baixa — PII pesada, exige data de nascimento |

**Veículo só existe via provedor privado** (Assertiva, Direct Data, BigDataCorp — todos com
CPF/CNPJ → veículos). 🔴 A base nasce em Denatran/Detran e a revenda é restrita: **exigir do
provedor a origem e a base legal por escrito antes de plugar**. Produto de compliance com fonte
opaca vira o passivo, não o diferencial.

**Recusado, não reabrir:** `sncr/imoveis` — entra por município+UF e devolve CSV do município
inteiro (extração em massa, não consulta de alvo). Decisão de 2026-07-30.

**Não existe em lugar nenhum do catálogo InfoSimples:** conta bancária / investimento (sem bureau
nos 810 slugs) nem busca reversa de imóvel urbano. Esta última não é lacuna do produto: foi
resolvida fora do provedor, pela integração direta com o ONR.

## 5. Arquitetura

Reusa a camada de consultas inteira. Duas peças novas.

### 5.1 `PatrimonioService` — o agregador

Hoje o resultado sai **por fonte**; a feature exige **por bem**. Serviço novo lê
`consulta_resultados` do lote e normaliza para uma linha por bem:

```
tipo            imovel_urbano | imovel_rural | imovel_uniao | veiculo | marca | empresa | posto | credito
identificador   matrícula+cartório | CAR | CIB/NIRF | RIP | placa | processo INPI | CNPJ
vinculo         proprietario | ex_proprietario | credor | usufrutuario | locador | INDETERMINADO
uf/municipio    quando a fonte informa
medida          área (ha/m²) ou valor, quando a fonte informa
fonte/data      chave da fonte + consultado_em + custo
confianca       CONFIRMADO (qualificada/matrícula) | INDICIO (prévia) | DECLARADO (CAR, autodeclaratório)
```

`vinculo = INDETERMINADO` e `confianca = INDICIO` são o **default** da Pesquisa Prévia. A prévia
nunca afirma propriedade sozinha: a prova vem da Pesquisa Qualificada ou da leitura da matrícula /
certidão de inteiro teor.

Persistência: tabela nova `bens_encontrados` (⚠️ **editar migration existente, nunca criar nova** —
regra dura do projeto). `consulta_resultados` continua guardando o payload cru.

### 5.2 Pedido assíncrono do ONR

`Fonte` é síncrona e de 1 chamada; a Qualificada leva dias. Reusar o que já existe em vez de
inventar: `provedor_pedidos_represados` + `FilaCreditoService` + executor por provedor
([[project-certidoes-2-etapas-email]] e a fila entregue em 2026-08-10). O pedido nasce
`AGUARDANDO_ORIGEM`, o scheduler reconcilia, o resultado chega por notificação.

⚠️ **Idempotência é bug de dinheiro** (lição do `matric/pedido`): retry cego protocola 2× e paga
2×. Reconciliar contra a listagem de pedidos do portal antes de criar pedido novo.

### 5.3 Encadeamento — sempre explícito, nunca fan-out

```
Prévia (CPF)  →  matrículas  →  Qualificada (por cartório)  →  vínculo ativo + ônus
                     ↓
              Matrícula (documento, R$ ~60)

SIGEF parcelas (CPF) → codigo_parcela → detalhes-parcela → cartório + registro → Matrícula
```

Cada seta é **clique do usuário com preço à vista**. Fan-out automático está proibido no produto
(regra da paginação paga) e aqui seria pior: multiplicar cartórios multiplica emolumento.

## 6. Preço, cobrança e LGPD

- **Emolumento é repasse, não receita.** Só a taxa de serviço é receita — faturar o cheio põe
  ISS + PIS/COFINS + IRPJ sobre dinheiro que não é nosso. Mesma modelagem do
  `registradores_matricula`.
- **Cobrar antes de protocolar.** Ato praticado não devolve emolumento; a falha do provedor entra
  na pendura/retenção existente ([[project-saude-fontes-breaker]]), nunca em estorno automático.
- **Preço fechado ao cliente por UF** (absorvendo variância da tabela de custas) ou caução —
  decisão em aberto, §8.
- 🔴 **LGPD:** buscar patrimônio de terceiro é PII pesada e revela dado de quem não é o cliente.
  Entra no safeguard de fonte sensível já existente (`d8d5790`): **finalidade declarada
  obrigatória** (≥10 chars), trilha de acesso, retenção definida. Base legal é exercício regular de
  direito / execução — **não** vale para triagem de inquilino, do mesmo jeito que antecedente
  criminal ficou fora do kit de locação.

## 7. Fases

- [x] 20/12/2026 — As recomendações e ofertas do bem usam o [selo de cota por fonte](../../plataforma/design-system/README.md#selo-de-cota-por-fonte). A estimativa do conjunto distribui as unidades disponíveis e mantém os emolumentos devidos.

- [x] **F0 — caminho escolhido:** integração direta com o RI Digital/ONR, sem depender de slug
      inexistente na InfoSimples.
- [x] **F1 — Agregador + tela.** `PatrimonioService`,
      `bens_encontrados`, kit `busca-de-bens` (PF e PJ) com as 5 fontes ativas, tela de resultado
      por bem + declaração de cobertura. **Entrega valor sem depender do F0.**
- [x] **F2 — Pesquisa Prévia do ONR.** Fonte/pedido, 27 UFs mapeadas, uma UF por cobrança,
      `INDICIO`+`INDETERMINADO` cravados e custo por UF.
- [ ] **F3 — Pesquisa Qualificada.** Pedido represado, reconciliação, notificação, promoção do bem
      para `CONFIRMADO` e cadeia até a matrícula (que já existe).
- [ ] **F4 — Complementos baratos.** ~~`incra/sigef/detalhes-parcela`~~ ✅ **no ar 2026-08-30**
      (implementada em 15/08, smoke pago no mesmo dia, liberada ao público e devolvida ao grupo
      `imoveis_rural` — fecha a cadeia parcela → cartório → matrícula). Faltam:
      `cnj/serventias-extrajud-lista` (dropdown de cartório), `anp/postos`. Ligar
      `jucesp_nire_socio` e `icij_offshore_leaks`.
- [ ] **F5 — QSA da RFB (R$ 0)** — societário nacional. **CENSEC/CEP** quando o cert A1 existir.
- [ ] **F6 — Veículo**, só depois de auditar origem e base legal do provedor. Pode não acontecer.
- [ ] **F7 — Dossiê PDF patrimonial** reusando `PdfReport`, com a declaração de cobertura no rodapé.

## 8. Decisões em aberto

1. **Preço ao cliente:** resolvido por UF como emolumento + margem do plano; falta o orçamento
   agregado da busca multi-UF.
2. **Prévia nacional × por UF:** o fluxo atual cobra uma vez por UF; oferecer Brasil exige somar e
   confirmar as cobranças antes de enfileirar.
3. **Quem paga a qualificada quando a prévia não acha nada?** Prévia sem ocorrência é resposta
   legítima e já custou dinheiro — não é falha, não estorna.
4. **Retenção do dado patrimonial de terceiro** — prazo e quem pode reabrir o dossiê.

## 9. Testes

- Prévia sem ocorrência ⇒ resultado "nada localizado **nas UFs cobertas**", jamais "não tem bens".
- Prévia com ocorrência ⇒ bem entra `INDICIO`/`INDETERMINADO`; qualificada promove para
  `CONFIRMADO` com o vínculo real.
- Pedido duplicado ⇒ reconcilia, **não** protocola 2×.
- Falha da origem ⇒ pendura com retenção, não estorno imediato.
- Fonte fora da UF do escopo ⇒ INDISPONÍVEL, sem cobrar.
- Sem finalidade declarada ⇒ 422, nenhuma chamada externa.

## 10. Janela de abertura (2026-08-18)

A tela está no ar, mas **liberada só para admin**. Quem não é admin recebe a vitrine
`resources/views/autenticado/bens/em-breve.blade.php`: o que o produto vai rastrear, o que fica
fora, e nenhum preço nem botão de compra — a execução continua sendo só o painel à la carte.

- **Gate único:** `App\Support\BuscaBens::liberada()` — `config('busca_bens.publica')`
  (env `BUSCA_BENS_PUBLICA`, default `false`) **ou** `is_admin`. Lido pelo `BuscaBensController`
  (`index` e `alvo`) e pela sidebar. Não repetir `is_admin` em consumidor novo.
- 🔴 **O gate lê o ATOR, não `auth()->user()`.** `ResolveAccountContext` faz `Auth::setUser($owner)`
  em rota de conta: ler dali erra nas duas direções — o admin que opera a conta de um cliente
  perde a tela, e o colaborador comum de uma conta cujo dono é admin GANHA. `liberada()` resolve
  `AccountContext::actor()`, igual ao `EnsureAdmin`. Duas travas no teste.
- **É tela, não 403.** O item segue na sidebar com o selo `BREVE` — para todo mundo, admin
  incluído — e o Ctrl+K segue oferecendo o destino: quem chega precisa entender que o produto existe e ainda não abriu — "você não pode" é
  outra mensagem.
- **Abrir para todos:** `BUSCA_BENS_PUBLICA=true` no `.env` + `config:cache` em app, worker e
  scheduler. Sem deploy.
- **Testes:** `tests/Feature/Advocacia/BuscaDeBensTest.php` — os 3 do fim do arquivo cobrem o gate
  (não-admin vê a vitrine no índice e no dossiê; a env abre para todos). O helper
  `alvoComResultado()` cria o usuário com `is_admin => true`, porque todo assert de dossiê do
  arquivo é sobre a tela real.

## Participação societária gratuita (2026-10-05)

- [x] Gratuidade na plataforma com a cota pré-depósito existente.

Desde 24/12/2026 a cota é de 15 consultas grátis por dia para quem não assina, com ou sem depósito, compartilhada com o cadastro: `trial.limite_gratuitas_dia`. Assinante, acordo, teste e administrador não têm limite. Seleções com fontes pagas seguem a cobrança normal e não usam essa cota. Regra inteira em [Cota diária](../../plataforma/camada-consultas/cota-diaria.md#grátis-com-limite-15-por-dia-para-quem-não-assina).

## Log de progresso

- 20/12/2026 — Em **Ampliar a busca**, as fontes selecionáveis vêm primeiro. Entre elas, as inéditas continuam na frente e as já consultadas ficam desmarcadas. A linha de pesquisa por estado entra nesse grupo quando há uma UF disponível.
- 20/12/2026 — Ofertas patrimoniais alinhadas ao contador da conta. Conferidos os preços e a apresentação dos atos sem taxa.

- 2026-10-07 — Duas fontes SIGEF próprias ativas; corrigida referência de custo InfoSimples, card com ficha completa e admin com captcha USD separado da venda padrão R$2,99. Lote842 novo confirmado sem reconsulta.

- 2026-10-07 — Detalhes SIGEF próprios implementados mantendo UUID, máscaras, registro tri-state e vínculo detentor; DTO/parser e job/PDF testados. Homologação operacional e seleção efetiva em [INCRA/SIGEF](../../provedores/incra/sigef.md).

- 2026-10-05 — Participação societária RFB gratuita na plataforma, com a cota compartilhada de `PricingCatalogService::gratuitoCapStatus` (5 alvos antes da primeira compra); bônus e saldo manual não liberam, depósito confirmado remove o bloqueio. API conserva o preço do canal.

- 2026-10-05 — Cota pré-depósito ampliada para 5; cards gratuitos mostram usados/limite e restantes da cota compartilhada, somente para contas sujeitas ao limite.
