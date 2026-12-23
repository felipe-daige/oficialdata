---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [produtos, busca-de-bens, estado-atual]
---

# Busca de Bens — estado atual

- [x] Abaixo dos bens, apenas o acervo que inclui matrícula identificada em um imóvel compatível mostra o [convite da Ficha](../landing.md#indicação-da-ficha-do-imóvel). O convite não afirma propriedade.

- [x] 20/12/2026 — A ficha do bem e o painel de Investigação usam o [mesmo selo de cota](../../plataforma/camada-consultas/cota-diaria.md#consumo-nas-telas) do catálogo. Na prévia por estado o benefício de cartório ou localização mantém o custo dos emolumentos.

- [x] 26/10/2026 — `OfertasPatrimonio` informa a conta a `precoDe`: catálogo usa a conta autenticada (ou id explícito), e `paraBem` prioriza a conta proprietária do bem. Só apresentação do preço; cotação, execução e cobrança preservadas. Regressão com planos distintos em `Investigacao/OfertasDaContaTest.php`; integração no inspetor registrada no [canvas](../investigacao/README.md#leitura-do-canvas--fases-2-a-4--26102026).

> **Atualizado:** 2026-08-15 · **Fase entregue:** F1 — **commitada** (`e8b0035d`, `7212b6fd`;
> o "não commitado" de 2026-08-12 envelheceu). Código: `BuscaBensController` +
> `App\Services\Patrimonio\PatrimonioService` + `App\Support\Bem` + model `BemEncontrado`
> (tabela `bens_encontrados`, ainda **0 linhas** — nenhuma busca real rodou).
> **Sessão de 2026-08-15** (handoff apagado em 2026-08-21; pendências na seção 8.1) — o que
> entrou, o que está desligado, o que fazer a seguir e as decisões que não devem ser refeitas.
> **Este é o documento vivo da feature.** [`README.md`](README.md) é a spec original (desenho,
> 7 fases, decisões em aberto). A pesquisa de campo de 2026-08-11 e o handoff de 2026-08-15 foram
> apagados em 2026-08-21; o que restou deles está na seção 8.1 —
> os dois continuam válidos como CONTEXTO, mas o estado real está aqui.
> [`../../provedores/directdata/`](../../provedores/directdata/README.md) é o contrato do provedor Direct Data
> (2026-08-14) e o veredito campo a campo de quais lacunas ele fecha — ver §5.1.

---

## 1. O que está no ar

`/app/bens` — tela dedicada, em CONSULTAS na sidebar. Duas telas:

- **Índice** — acervo em ACORDEÃO por alvo, no mesmo desenho do acervo de processos por cliente
  (2026-08-26): faixa cinza com seta, iniciais, nome, documento, chip de possíveis imóveis e
  contagem de achados; ações (relatório da busca, abrir dossiê) FORA do botão que abre. Aberto, o
  alvo mostra um bloco recuado com trilho vertical e, dentro dele, a **tabela** de bens — uma linha
  por bem, prévia de 5 e faixa "ver os outros N". Tabela e não card porque 19 matrículas do mesmo
  cartório só se comparam na vertical. Um alvo só na conta nasce aberto (acordeão de um galho não
  é acordeão). Filtro por texto/tipo abre sozinho o alvo que casou. Não tem KPI, não declara
  cobertura e não dispara busca — cobertura vive no dossiê, e o disparo em
  Investigação/`/app/consultas` (2026-08-25). **O slot do relatório nunca fica vazio**
  (2026-08-26): relatório quando existe · "Relatório em emissão" enquanto a origem prepara o PDF ·
  **"Buscar imóveis"** quando não há nenhum dos dois, apontando para `#bensAmpliar` no dossiê
  daquele alvo — nunca para `/app/consultas` direto, ver o Log.
- **Dossiê por alvo** (`/app/bens/{participante|cliente}/{id}`) — uma linha por BEM, agrupada por
  classe, com vínculo, confiança, medida, fonte, data e os aprofundamentos com preço à vista.
  **O que é IGUAL em todas as linhas do grupo mora no cabeçalho do grupo, não na linha**
  (2026-08-25): local, cartório+CNS, fonte, data, os dois selos, a explicação do vínculo e o preço
  do aprofundamento. Campo que varia continua na linha. Nada é escondido — é fatorado, e a
  fatoração só vale com 2+ linhas. Antes do resultado vêm a **ficha cadastral** do alvo e a **rede**
  (empresas, pessoas e contatos ligados ao documento — §6.12), e o painel **Ampliar a busca**, à la
  carte — §6.11.

🔴 **A tela não cobra.** A execução vai para `/app/consultas?fonte=a,b,c&documento=X[&uf=UF]`, que
já tem cotação, saldo, safeguard LGPD, throttle e estorno. Um segundo caminho de cobrança para o
mesmo produto é onde divergência de preço e estorno duplicado nascem.

### Kit `busca-de-bens` — R$ 3,60 por alvo

R$ 1,00 por fonte, −10%. Custo real de provedor ≈ R$ 1,00 nas quatro. Todas aceitam **CPF e CNPJ**
e já estavam liberadas em produção (`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`).

| Fonte | Bem | Vínculo que a fonte realmente prova |
|---|---|---|
| `spu_dados_imoveis` | terreno da União — marinha, aforamento, ocupação | **ocupante** (o domínio é da União) |
| `sigef_parcelas` | parcela rural certificada pelo INCRA | **detentor** (certificação ≠ titularidade registral) |
| `inpi_marcas_titular` | marca registrada ou em exame | **titular** |
| `bcb_valores_receber` | dinheiro esquecido em instituição financeira | **titular** |

### Aprofundamento — clique separado, nunca no kit

| Fonte | Aparece em | Preço |
|---|---|---|
| `spu_certidao_imoveis` | só imóvel da União | R$ 1,00 |
| `sigef_detalhes_parcela` | só imóvel **rural** (2026-08-15) | R$ 1,00 |
| `registradores_matricula` | imóvel **rural e urbano** | **a partir de**; emolumento cotado por cartório + margem do plano |
| `registradores_certidao` | imóvel **rural e urbano** | **a partir de**; inteiro teor cotado por cartório + margem do plano |

**`sigef_detalhes_parcela` fecha a cadeia rural** (entregue 2026-08-15, **smoke pago em
2026-08-15** — R$ 0,60, alvo real, cartório+município+UF+matrícula+situação de volta;
**LIBERADA ao público em 2026-08-30**):

```
sigef_parcelas (kit)  →  sigef_detalhes_parcela  →  visualização OU inteiro teor
"tem fazenda"            "onde está registrada"     "investigar" ou "obter prova oficial"
```

Existe por um motivo medido: a descoberta traz `matricula` e `cns`, mas **não traz município nem
UF** — e sem os dois o `matric/pedido` não sai. O detalhe traz os dois, mais `registro.situacao`.

🔴 **`registro.situacao` é o que paga a chamada.** "Não confirmado" = o INCRA certificou o
georreferenciamento mas **não confirma o vínculo com o cartório**. Descobrir aqui custa R$ 1,00;
descobrir depois custa o emolumento de uma matrícula que pode não corresponder à parcela. Por isso
a matrícula **nunca** é exibida sem a situação ao lado.

O detalhe **não cria bem novo**: devolve o mesmo `codigo_parcela` como identificador, então
`persistir()` casa por (alvo, tipo, identificador) e **enriquece** a linha que a descoberta criou.
Confiança **não sobe** — segue `REGISTRO_OFICIAL`, porque quem lê a matrícula é a matrícula.

🔴 **Imóvel da União não recebe oferta de matrícula.** Terreno de marinha não tem matrícula em
registro de imóveis — o cadastro dele é o RIP. Oferecer venderia documento que não existe.

---

## 2. Arquitetura entregue

| Arquivo | Papel |
|---|---|
| `app/Support/Bem.php` | vocabulário canônico: tipo · vínculo · confiança · medida, com rótulos, explicações e cores |
| `app/Services/Patrimonio/PatrimonioService.php` | `extrair()` puro (jsonb → linhas por bem) · `persistir()` idempotente · `cobertura()` · leitura por alvo |
| `app/Models/BemEncontrado.php` | model da projeção |
| `database/migrations/2026_01_30_000...consulta_resultados` | tabela `bens_encontrados` (adicionada na migration existente, padrão de `certidoes`) |
| `app/Services/Consultas/FecharLoteService.php` | gancho: projeta os bens ao fechar o lote |
| `database/seeders/ConsultaKitSeeder.php` | kit `busca-de-bens` |
| `app/Http/Controllers/Dashboard/ConsultaController.php` | prefill `?kit=slug` no painel |
| `app/Http/Controllers/Dashboard/BuscaBensController.php` | as duas telas (só leitura) |
| `resources/views/autenticado/bens/{index,alvo}.blade.php` | UI |
| `sidebar.blade.php` · `PaletteRegistry` · `ModuloRotas` · `routes/web.php` | navegação e gate de módulo |
| `tests/Feature/Advocacia/BuscaDeBensTest.php` | 13 testes / 62 asserções |

### A virada de eixo

A camada de consultas responde **por fonte** ("a SPU disse X"). O produto vende **por bem** ("esse
CPF tem 2 terrenos e 1 marca"). `PatrimonioService` faz a virada, e é o único lugar do sistema que
decide `tipo`/`vinculo`/`confianca`.

Três invariantes travados em teste:

1. **Nenhum extrator promove vínculo a "proprietário".** A SPU cadastra ocupante, o INCRA certifica
   detentor. Quem confirma dono é a matrícula.
   Desde 2026-08-25 a mesma regra vale dentro da sociedade: quem o QSA publica como
   **Administrador**, **Diretor** ou **Procurador** grava `Bem::VINCULO_ADMINISTRADOR`, não `socio`
   — a Receita lista cota e cargo na mesma relação, e só a qualificação separa. Quem classifica é
   `Bem::vinculoPorQualificacao()`, chamado tanto no dump da RFB quanto no `vinculos_societarios`
   (pelo campo `cargo`). Cota se penhora; cargo, não.
2. **Fonte que falhou não gera bem.** `status_consulta ≠ SUCESSO` e `INDISPONIVEL` devolvem zero
   linhas. Inferir patrimônio de resposta ilegível é o defeito da certidão consolidada.
3. **Ausência é ausência NA BASE.** Nenhum extrator escreve linha "sem bens"; quem diz isso é a
   declaração de cobertura da tela.

### Persistência

`bens_encontrados` é projeção derivada — `consulta_resultados` continua sendo a verdade, e
reprocessar um lote reconstrói as linhas.

- **Unique `(user_id, alvo_tipo, alvo_documento, tipo, identificador)` — sem `fonte`.** A ficha e a
  certidão da SPU devolvem o MESMO RIP; incluir `fonte` na chave duplicaria o imóvel e inflaria o
  patrimônio do alvo. Num produto de execução esse é o defeito caro.
- **`identificador` é NOT NULL default `''`.** No Postgres NULL não colide com NULL — nullable faria
  o crédito do BCB (que não tem identificador) duplicar a cada busca.
- **Promover sim, rebaixar nunca** (`Bem::FORCA_CONFIANCA`). Sem isso a ORDEM das consultas mudaria
  o veredito exibido.

---

## 3. Desvios da spec, com motivo

### 3.1 O vocabulário da §5.1 não descrevia nenhuma fonte real

A spec previa `vinculo ∈ {proprietario, ex_proprietario, credor, usufrutuario, locador,
INDETERMINADO}`. **Nenhum descreve o que as fontes da F1 devolvem.** Acrescentados:

- `ocupante` — SPU (`tipo_ocupacao`)
- `detentor` — SIGEF/INCRA
- `titular` — INPI, BCB
- `socio` — reservado para o QSA/JUCESP

Sem eles, **toda linha da F1 sairia `INDETERMINADO`** e a tela paga viraria uma parede de "não
sabemos".

Mesmo problema na confiança: `CONFIRMADO` (matrícula) · `INDICIO` (Pesquisa Prévia) · `DECLARADO`
(CAR) não cobrem cadastro oficial nominal. Criado o 4º nível:

**`REGISTRO_OFICIAL`** — o bem consta no cadastro oficial daquela classe, em nome do alvo. Vale o
que o cadastro diz, e nada além. Chamar a SPU de "indício" subestima; chamar de "confirmado"
afirmaria propriedade que a própria SPU nega.

### 3.2 Kit com 4 fontes, não 5

`spu_certidao_imoveis` devolve a **mesma `lista_imoveis`** da `spu_dados_imoveis` — está escrito no
código dela ("a origem devolve a relação inteira do titular, 14 na Petrobras"). Vender as duas
juntas cobra 2× a mesma descoberta. A certidão virou aprofundamento.

### 3.3 Kit único, não par PF/PJ

As quatro declaram `aceitaPessoa() = ['PF','PJ']`. Os kits da imobiliária são dois porque
`cnd_estadual`/`cnd_municipal`/`ceat_trt` não atendem PF — aqui não existe essa assimetria, e dois
kits idênticos divergem no admin.

### 3.4 LGPD: reusar o mecanismo, não o rótulo

A spec §6 manda patrimônio para o safeguard de fonte sensível. Mas `config/advocacia.php` crava
base legal **art. 11, II, "d"**, e o art. 11 é rol taxativo (raça, religião, saúde, biometria,
criminal). Patrimônio é dado comum, art. 7. Gravar art. 11 na trilha de auditoria de um produto de
compliance põe base legal errada no registro. Mecanismo (finalidade declarada + trilha) sim; rótulo
não.

---

## 4. Defeitos que só o render pegou

Três telas renderizadas em headless e inspecionadas. Nenhum destes falharia num teste:

1. **`R$ 0,00` anunciando busca grátis.** `resumoKit()['total']` volta zero quando nenhuma fonte
   está disponível. A cobrança seguinte no painel viraria reclamação legítima. Zero agora vira
   aviso, nunca preço (`kitInfo['disponivel']`).
2. **Descrição inteira do BCB virando título em negrito** — um parágrafo como `<h>` empurrou os
   badges para fora do lugar. `titulo()` agora usa o rótulo do tipo quando não há identificador.
3. **"Visualizar a matrícula" oferecida em terreno da União** — que não tem matrícula.

---

## 5. Varredura do catálogo InfoSimples (2026-08-12)

> ⚠️ Esta seção responde apenas **“a InfoSimples oferece?”**, não “o produto alcança?”. Desde
> 2026-08-19 a Pesquisa Nacional de Bens está integrada diretamente ao ONR pelo nosso RPA. Portanto,
> a ausência de slug na InfoSimples não é mais uma lacuna de imóveis urbanos no OficialData.

Feita sobre `docs/infosimples.md` — **86 seções, 810 slugs**. Resultado por classe de bem:

| Classe | Está na InfoSimples? | Observação |
|---|---|---|
| Imóvel da União | ✅ `sefaz/spu/*` | no ar |
| Imóvel rural certificado | ✅ `incra/sigef/parcelas` | no ar |
| Marca | ✅ `inpi/marcas-titular` | no ar |
| Crédito esquecido | ✅ `bcb/valores-receber` | no ar |
| Matrícula (documento) | ✅ `registradores/matric/*` | no ar, aprofundamento |
| **Imóvel matriculado por CPF/CNPJ** (urbano ou rural) | 🔴 **NÃO na InfoSimples** | ✅ **resolvido no produto** pela Pesquisa Nacional de Bens do ONR (`pesquisa_previa_bens`) |
| **Pesquisa Prévia / Qualificada do ONR** | 🔴 **NÃO na InfoSimples** | Prévia ✅ integrada diretamente ao ONR; Qualificada continua separada/pendente |
| **Sócio por CPF (nacional)** | 🔴 **NÃO** | `receita-federal/cnpj` dá o QSA **de um CNPJ** (sentido inverso); `junta-comercial/sp/nire-socio` faz o reverso mas **só SP** |
| **Aeronave (ANAC/RAB)** | 🔴 **NÃO** | não existe seção ANAC |
| **Embarcação (Tribunal Marítimo)** | 🔴 **NÃO** | — |
| **Indisponibilidade (CNIB)** | 🔴 **NÃO** | — |
| **Escritura (CENSEC/CEP)** | 🔴 **NÃO** | — |
| Conta bancária / investimento | 🔴 **NÃO** | nenhum bureau no catálogo |

### ⚠️ Correção sobre veículo

O `README.md` afirmava que veículo **só** existe via bureau privado. **Está errado.**
A InfoSimples tem:

- `detran/` — **81 slugs, todos 🔒 restritos**
- `senatran/` — 12 slugs, todos 🔒, incluindo `meus-veiculos-info`, `meus-veiculos-posse`,
  `meus-veiculos-comp`
- `ecrvsp/` 26 · `laudos-veiculares/` 2 · `serpro/radar/veiculo` · `dpvat/` 1

🔴 **Mas "meus veículos" é do GOV.BR e é escopado no titular logado.** Diferente do
`sigef_parcelas` — onde a credencial de sistema serve só para entrar e a busca é pelo documento do
alvo —, aqui só retorna os veículos de **quem logou**.

**Consequência prática:** serve o cliente consultando o PRÓPRIO patrimônio; **não serve para
rastrear terceiro**, que é o caso de uso de execução e due diligence. A conclusão para a Busca de
Bens não muda, mas o motivo é outro — e a distinção importa se um dia existir o produto "veja seus
próprios bens".

### 5.1 Direct Data fecha parte dessas lacunas (2026-08-14)

Contrato levantado do OpenAPI de homologação: [`../../provedores/directdata/`](../../provedores/directdata/README.md)
(146 endpoints, 721 schemas). Efeito sobre a tabela do §5:

| Lacuna do §5 | Direct Data |
|---|---|
| Sócio por CPF (nacional) | ✅ `VinculosSocietarios` R$ 1,84 — grafo **recursivo** + `historicos[]` com `dataInicio`/`dataFim` |
| Veículo por CPF (terceiro) | 🟡 `HistoricoVeiculosNacional` R$ 1,80 — lista placas, mas **sem data de aquisição** |
| Imóvel urbano por CPF/CNPJ | A Direct Data não oferece busca reversa; a lacuna do **produto** já foi fechada pela integração direta com a Pesquisa Nacional de Bens do ONR |
| Aeronave · Embarcação · CNIB · Escritura | 🔴 continua sem fonte |

Duas afirmações destes docs ficam **desmentidas**: veículo por CPF de terceiro **é** vendável, e QSA
histórico com data de saída **existe**. Ver §8 do contrato.

🔴 **Nenhuma das candidatas aceita `GERARCOMPROVANTE`** — são fontes de **descoberta**, não de prova.
`Bem.confianca` tem de refletir isso, pelo mesmo motivo da §3.1 aqui.

---

## 6. Cobertura real, por classe

O que a tela declara hoje, e por quê:

| Classe | Alcance geográfico | Alcance real |
|---|---|---|
| **Imóvel com matrícula** (urbano OU rural) | Brasil, por UF | A Pesquisa Nacional de Bens do ONR localiza matrículas em que o CPF/CNPJ aparece, para registros desde 01/01/1976. 🔴 **O registro de imóveis não separa zona** — matricula a fazenda e o apartamento na mesma serventia, e o contrato do PNB não devolve campo de zona nenhum. O achado nasce `INDICIO`/`INDETERMINADO` e SEM zona; a visualização da matrícula ou a certidão de inteiro teor comprova o registro atual, a titularidade e os ônus |
| **Imóvel rural (cadastro)** | Brasil | só parcela **certificada** no SIGEF. Georreferenciamento entrou obrigatório por etapas, começando pelos imóveis grandes — propriedade antiga ou pequena pode não constar. ⚠️ Isto é o CADASTRO do INCRA, não o registro: a mesma fazenda pode aparecer aqui e na linha acima, e é o cruzamento das duas que prova a zona |
| **Imóvel da União** | Brasil | só terreno da União (recorte estreito, mas **nenhuma outra base mostra** — não aparece em matrícula comum nem no CAR) |
| **Marca** | Brasil | só a **página 1** do INPI; o resto é consulta paga à parte |
| **Crédito BCB** | Brasil | a consulta dá só a **existência**. Valor, instituição e tipo ficam no SVR logado, que só o titular abre (gov.br prata/ouro + duas etapas; o BCB veda terceiros). O card positivo manda ao titular uma mensagem pronta e aceita a tela que ele salvar (`TelaSvr`) |

O texto do SIGEF foi reescrito em 2026-08-12 por causa disso: "parcela georreferenciada certificada"
é preciso para quem é do agrário e vazio para todo o resto, que lê "imóvel rural" e assume TODOS.

🔴 **Revisto em 2026-08-29.** "Fora de alcance: imóvel rural não certificado" era verdade quando o
SIGEF era a única porta rural, e deixou de ser quando a Pesquisa Nacional de Bens entrou: a fazenda
matriculada aparece na prévia como qualquer outro imóvel, porque o RI não pergunta a zona. O que
continua fora é o imóvel que **nunca chegou a registro nenhum** — posse sem matrícula e fora do
SIGEF. `BuscaBensController::coberturaDeclarada()` foi corrigido junto (dizia também que veículo não
tinha fonte, com 15 veículos já projetados em `bens_encontrados`).

---

## 6.9 A outra cara do produto: o canvas de investigação (2026-08-23)

`/app/investigacao` desenha a MESMA matéria-prima como rede — nós de documento e de bem, arestas com
o vínculo escrito. Mesmo gate (`App\Support\BuscaBens::liberada()`), mesma janela fechada, e
igualmente sem cobrar: consultar de lá leva a `/app/consultas`. O que o dossiê responde por bem, ele
responde por relação. Spec: [`../investigacao/`](../investigacao/README.md).

## 6.10 As ofertas de aprofundamento saíram da blade (2026-08-23)

O catálogo das ofertas estava no `BuscaBensController` e o **filtro por bem mais a montagem da URL
com prefill estavam dentro de `alvo.blade.php`**. Com o canvas de investigação vendendo as mesmas
ofertas no nó do bem, a metade que morava no template seria copiada — e prefill divergente manda o
pedido para o cartório errado, com emolumento que não estorna.

Hoje tudo vive em `App\Services\Patrimonio\OfertasPatrimonio` (`catalogo()` + `paraBem()`), e as
duas telas leem de lá. A blade só renderiza `$oferta['url']`, `$oferta['rotulo']` e
`$oferta['ressalva']`.

⚠️ Duas condições eram largas demais e foram corrigidas junto: o rótulo "Ver a matrícula … assim
mesmo" e o aviso do INCRA disparavam por `prefill_imovel`, que o `sigef_detalhes_parcela` também
tem — ele saía prometendo um documento que não entrega.

## 6.11 O botão de compra do dossiê virou à la carte (2026-08-25)

O dossiê vendia com **um** botão: `Buscar de novo · R$ 3,60`, que era o kit `busca-de-bens` inteiro,
mais a faixa neutra `Fora desta busca: … Consultar as 4 — R$ 3,60`. Três defeitos, todos visíveis
no dossiê que motivou a mudança (CPF com 18 matrículas do ONR e a societária já paga):

1. **Revendia o que já tinha sido pago.** O kit é fechado: comprar de novo para pegar a fonte que
   faltava cobrava as quatro.
2. **Não dizia qual base seria consultada** — a informação que separa "acho que tem fazenda" de
   "não adianta, veículo não está em base nenhuma daqui".
3. **Não comportava a Pesquisa Prévia do ONR**, que é a única porta para imóvel urbano por CPF/CNPJ
   e cobra **por estado** (SP R$ 8,00 · RJ R$ 128,51 na margem do Corporativo). Preço único não a
   comporta, e por isso ela simplesmente não era oferecida ali.

No lugar entrou **`resources/views/autenticado/bens/_recomendacoes.blade.php`**, alimentado por
**`App\Services\Patrimonio\RecomendacoesBusca`**: uma linha por porta de descoberta, com preço,
estado do catálogo e o que já rodou; as nunca consultadas nascem marcadas, as já pagas nascem
desmarcadas e **datadas** (refazer continua possível — é a antiga "buscar de novo" —, mas é escolha,
não default). O botão monta a URL à la carte, e o kit continua sendo aplicado **sozinho** no
checkout quando a seleção bate com ele (`CatalogoFontesAvulsas::kitPara`) — escolher as quatro à mão
não perde o desconto.

| Peça | Papel |
|---|---|
| `App\Services\Patrimonio\RecomendacoesBusca` | a recomendação por DOCUMENTO (irmã de `OfertasPatrimonio`, que é por BEM) |
| `PatrimonioService::buscasPorFonte()` | o que já rodou para o alvo, varrendo **todos** os lotes, com as UFs da prévia |
| `PesquisaPreviaBensFonte::precosPorUf()` | preço de todas as UFs vendáveis numa passada |
| `ConsultaController` — prefill `?uf=` | leva o estado escolhido ao checkout |

🔴 **`buscasPorFonte()` varre TODOS os lotes, não o último.** `coberturaDoAlvo()` declara UMA busca;
a recomendação declara o ALVO, e as duas divergem no segundo lote: quem comprou o kit em agosto e a
societária em setembro lia "SPU, SIGEF, INPI e BCB não foram consultadas" sobre quatro fontes já
pagas. O alarme do estado vazio passou a usar a mesma lista, pelo mesmo motivo.

🔴 **A UF da prévia nunca vem escolhida.** Ela é a UF da BUSCA, não a do cadastro do alvo: quem mora
em MS pode ter imóvel em SP, e responder pelo usuário protocola no estado errado — emolumento pago
no ONR não volta. Mesma decisão que já deixava `uf` fora de `IDENTIDADE_PF_CONHECIVEL` no canvas.
UF já pesquisada sai do seletor e vira histórico nomeado ("Já pesquisado: Mato Grosso do Sul").

🔴 **`precosPorUf()` existe por custo medido.** `MargemOnrResolver::paraAlvo()` resolve o tier com
`User::find` + assinatura; chamar `precoPara()` 27 vezes para montar o seletor custava **156 queries
e 166ms**. O método resolve o tier uma vez e mantém a fórmula dentro da fonte — a alternativa era a
tela repetir `emolumento × (1 + margem)` por fora, que é onde preço de vitrine passa a divergir do
cobrado.

Dois acertos que vieram junto, ambos da mesma família ("não procuramos" ≠ "não achamos"):

- **Sem nenhuma busca no acervo**, o estado vazio dizia *"Nenhum bem localizado nas bases
  consultadas"* — atribuindo resultado a bases que nunca rodaram. Agora diz *"Nenhuma busca
  patrimonial foi feita para este documento ainda"*.
- **A cobertura declarada** (`O que este levantamento não alcança`) só aparecia quando havia bem.
  Passou a aparecer nos dois estados: o painel de compra mora nesta tela, e quem procura veículo
  penhorável tem de ler que o produto não acha veículo **antes** de pagar, não depois.

⚠️ O botão do painel leva `data-no-active`. Sem ele, o `setActiveLink` do `layout.js` varre todo
`[data-link]` que não seja `btn-*`, remove `font-semibold` e acrescenta `text-gray-600` — o rótulo
branco do botão azul nascia cinza. O mesmo já vale para os botões de aprofundamento das linhas.

### O efeito colateral que valia mais que a feature

Montar o painel exige o catálogo (`CatalogoFontesAvulsas::grupos()`), e medi-lo revelou um N+1 que
**já existia e já pesava na vitrine de `/app/consultas`**: `precoDe()` chama
`PrecoAvulsaInfosimplesResolver::paraUsuario()` e `inclusaNoPlano()` chama
`FontesInclusasResolver::paraUsuario()` — os dois com `User::find` + `EntitlementService` — DENTRO
do laço das ~94 fontes. Uma renderização do catálogo fazia **237 resoluções de assinatura: 1.508
queries, 1,06s**.

Corrigido com dois memos por usuário na própria classe (`precoFixoPlanoMemo`,
`fontesInclusasMemo`), no mesmo tempo de vida do `descontoPlanoMemo`, que já existia por este
motivo: **1.508 → 109 queries, 1,06s → 0,14s**. Nenhum preço muda — o memo devolve o mesmo número.

Testes: 6 novos em `tests/Feature/Advocacia/BuscaDeBensTest.php` (47 passando, 287 asserções).

## 6.12 O dossiê passou a responder "com QUEM ele se liga" (2026-08-25)

O dossiê respondia só **o que este documento tem**. A outra metade da pergunta de execução é **com
quem ele se liga** — sócio que responde solidariamente, empresa em que ele está no quadro, pessoa
que divide a sociedade, telefone e endereço para citação. Isso existia no canvas
(`/app/investigacao`) e em lugar nenhum para quem lê o dossiê, que é a tela do resultado.

A tela ganhou duas aberturas antes dos bens:

**1 · Ficha cadastral do alvo.** Mesma peça do painel de consultas — `App\Support\FichaCadastralAlvo`
(extraída de `ConsultaController::fichaCadastralAlvo`, que era privada) + o parcial
`_ficha-alvo` —, aqui em modo **leitura**. IE e IM continuam editáveis só em `/app/consultas`, que
é onde a consulta vai usá-las: dois formulários para o mesmo par de campos é onde dois estados do
mesmo dado nascem.

**2 · Rede deste documento** (`App\Services\Patrimonio\RelacoesDoAlvo` +
`bens/_relacoes.blade.php`): empresas ligadas, pessoas ligadas e contatos/endereços, cada linha com
qualificação, período, situação cadastral, capital, CNAE, nº de sócios e link para o dossiê do
relacionado quando ele também é cadastro do usuário.

🔴 **Não é uma segunda derivação da rede.** Chama `GrafoService::derivarLocal()` — a mesma
autoridade que desenha o canvas. Reimplementar a caminhada faria as duas telas discordarem sobre a
mesma pessoa, que num produto de execução é a divergência que decide petição.

⚠️ **Zero rede e zero cobrança.** `derivarLocal()` roda com orçamento ZERO de chamada pública nova:
acervo + ficha já cacheada, nunca vai à Minha Receita durante o render. Medido: **16 queries / 17ms**
num CNPJ com 2 sócios, **58 / 117ms** num CPF com 18 imóveis e 23 nós. Quem quiser enriquecer o que
falta abre o quadro, que é onde o orçamento existe — e a faixa do painel leva para lá.

### As três regras que os testes prendem

| Regra | Por quê |
|---|---|
| **O alvo nunca aparece na sua própria lista** | `$rede['raiz']` é o DOCUMENTO (`01540022838`), não o id do nó (`pf_01540022838`). Comparar os dois fazia o alvo aparecer como relacionado dele mesmo, com `via` apontando para si e a qualificação puxada da primeira aresta que tocasse o nó — o dossiê da empresa saía com o sócio rotulado **"Contato telefônico"** |
| **Segundo grau SEMPRE diz por onde passa** | Sócio da empresa do alvo **não é** sócio do alvo. Uma linha solta transforma contexto em acusação, e é essa distinção que decide quem entra numa petição. A linha imprime *"Não se liga direto a este documento — aparece por meio de X"* |
| **A qualificação não sai duas vezes** | O grafo cola o cargo no rótulo do nó (`EMPRESA X · Sócio-Administrador`) porque no canvas o nó é uma caixa só. Aqui ela tem coluna própria |

### A ficha que se contradizia com a rede logo abaixo

As duas fichas leem fontes diferentes: `FichaCadastralAlvo` lê as colunas de
`clientes`/`participantes` (que só a consulta cadastral paga preenche) e o grafo lê o **cache
gratuito** da Minha Receita. Num CNPJ nunca consultado por aqui, o dossiê abria com *"Cadastro ainda
sem dados da Receita para este documento"* **logo acima** de uma rede exibindo razão social, situação
ATIVA, capital e CNAE da mesma empresa. Dado que se contradiz na mesma tela é pior que dado ausente.

`FichaCadastralAlvo::completar()` costura as duas — e **só completa, nunca sobrescreve**: o que o
usuário mantém no cadastro vence uma versão de cache que pode estar mais velha. O mesmo vale para
PF, onde a origem é o perfil durável de CPF (`PrivCpfDataService::identidadeConhecida`).

⚠️ `DataBr::formatar()` devolve **null** sem data, e o perfil de CPF é parcial por natureza: sem o
cast, um dossiê de pessoa sem nascimento virava 500. Pego por teste, não por sorte.

### Um botão morto que só o reuso revelou

`data-ficha-consultar-cadastro` (o "Consultar cadastro · GRÁTIS" do estado vazio da ficha) é ligado
pelo `consulta-fontes.js`, que **só carrega no painel de consultas**. Ao reusar o parcial no dossiê,
a tela ganhou um botão que não fazia nada ao ser clicado. Passou a viver atrás do mesmo `editavel`
do formulário de IE/IM, pelo mesmo motivo.

Testes: 5 novos em `tests/Feature/Advocacia/BuscaDeBensTest.php` (52 passando, 323 asserções).

## 6.13 O `detalhes` (jsonb) saiu do banco e chegou à tela (2026-08-25)

O dossiê imprimia UMA linha por bem e descartava o resto do payload. A participação societária da
RFB grava **20 campos por empresa** — situação cadastral, nome fantasia, natureza jurídica, porte,
capital social, CNAE, início de atividade, endereço, matriz/filial, Simples/MEI, quadro societário,
entrada do alvo na sociedade, faixa etária, competência do dump — e a tela dizia:

```
DEVECCHI & CAMPOS LTDA · Sócio-Administrador   CNPJ 45.675.379/0001-78
DOURADOS/MS · Participação societária (Receita Federal, base nacional) · 24/08/2026
Indício   Sócio   O alvo consta no quadro societário da empresa.
```

Capital e situação cadastral são o que decide **se vale penhorar a cota**, e estavam no banco desde
a consulta. É o mesmo defeito que `BemEncontrado::registro()` corrigiu para o bloco registral em
2026-08-15 — só que valendo para todas as outras chaves do jsonb, em todas as fontes.

**Duas causas, as duas corrigidas:**

1. **A projeção descartava campo que a fonte trouxe.** `PatrimonioService::deParticipacaoSocietaria`
   copiava 15 dos 20 campos. Ficavam de fora `socios` (o **quadro societário da empresa** — sócio
   oculto, cônjuge no quadro, laranja repetido entre empresas do mesmo alvo), `simples_nacional`,
   `mei`, `matriz_filial` e `data_situacao_cadastral`. Vinham de graça na mesma resposta da
   minhareceita e morriam na projeção.
2. **A blade não renderizava `detalhes` em lugar nenhum** fora do bloco registral.

**`App\Support\DetalhesBem`** é a fonte única do que cada chave significa: rótulo em pt-BR, ordem
de leitura, moeda com `Dinheiro::brl`, data ISO → pt-BR com `DataBr::formatar` (a RFB publica
`2022-03-16`; competência `2026-07` vira `07/2026`), booleano como **Sim/Não** (`false` é resposta —
"não é do Simples" é dado, não ausência) e lista de arrays (QSA, detentores, históricos) em uma
linha, cortada em 6 com `+N`.

🔴 **É renderizador genérico de propósito, nunca whitelist.** Metade das fontes (SPU, SIGEF, INPI)
despeja o item CRU da origem em `detalhes` — chave desconhecida vira rótulo humanizado
(`tipo_ocupacao` → "Tipo de ocupação"), porque um whitelist garantiria que o campo novo de amanhã
nasce invisível, que é exatamente o defeito que este arquivo conserta. O que não aparece está em
`DetalhesBem::OCULTOS`, e só por dois motivos: **a tela já diz em outro lugar** (cartório, matrícula,
CNS e situação registral têm bloco próprio; UF e município estão na meta da linha; a descrição já
traz razão social e qualificação) ou **é plumbing** (slug da pesquisa, flag de orçamento,
comprovante). O código cru da RFB (`qualificacao = "49"`) fica fora — a descrição já diz
"Sócio-Administrador".

⚠️ **A grade obedece à mesma fatoração das outras colunas** (§ cabeçalho de `alvo.blade.php`): campo
idêntico em TODAS as linhas do grupo sobe para o cabeçalho, campo que varia fica na linha. Sem isso
as 18 matrículas da prévia repetiriam protocolo, data da pesquisa e as duas flags de acervo 18
vezes — o defeito que a fatoração nasceu para matar. Render conferido: no grupo de imóveis o
cabeçalho passou a mostrar protocolo/indisponibilidade/data/acervo uma vez só, e as linhas de
matrícula continuam limpas.

### O card tem TRÊS pesos, não uma grade plana

Grade plana é grade não lida: capital social saía em cinza-400 do mesmo tamanho de "MEI: Não". O
parcial `bens/_detalhes.blade.php` (o MESMO no cabeçalho do grupo e na linha — dois markups
divergiriam no primeiro campo novo) desenha o que `DetalhesBem` já classificou:

| Peso | Quem entra | Por quê |
|---|---|---|
| **Selo colorido** | `SELO` = situação cadastral, situação, situação da parcela | Cota de empresa **BAIXADA** não sustenta penhora, e a diferença para ATIVA estava em cinza. Cor pelo `ReportTheme::statusHex` — a mesma tabela do resto do produto |
| **Destaque** (14px, tabular) | `DESTAQUE` = capital social, sócios no quadro, entrada na sociedade, saída detectada | São os que decidem: capital dimensiona a penhora da cota, o tamanho do quadro diz se ela é de um dono só, e a data de entrada é o que se compara com a data da dívida (art. 792 CPC) |
| **Grade** | o resto | Contexto: nome fantasia, natureza, porte, CNAE, Simples/MEI, faixa etária, competência |

**Quadro societário vira chip por pessoa**, não string separada por " · " — numa linha corrida os
nomes se leem como parágrafo e ninguém acha quem procura. O sócio que **É o alvo** sai marcado
(chip azul + `alvo`): sem isso, ler "quem MAIS está no quadro" obriga a conferir nome a nome contra
o título da página. ⚠️ A marca casa **nome idêntico** (sem acento/caixa) dentro de um quadro que a
própria fonte disse conter o alvo — não é afirmação de identidade, e nome **não é chave**
([[project-identidade-socio-mascarado-canvas]]); homônimo no MESMO quadro é o único falso positivo
possível e não muda conclusão nenhuma da tela.

🔴 **Campo largo sai da grade e vira bloco abaixo dela** (endereço, CNAE, quadro societário), em vez
de `sm:col-span-3`: classe inédita numa blade só existe depois de `npm run build`
([[project-tailwind-classe-nova-exige-build]]), e a tela não pode depender de rebuild para não
quebrar em produção. Todas as classes usadas foram conferidas no CSS servido.

Testes: 1 novo em `tests/Feature/Advocacia/BuscaDeBensTest.php` (**53 passando, 347 asserções**),
com payload real da fonte — prende a projeção (`socios`, `simples_nacional`, `matriz_filial` chegam
ao `detalhes`), a tela (capital em R$, datas em pt-BR, quadro societário, `false` visível), o selo
verde da situação cadastral e o chip do alvo dentro do quadro.

**Não resolvido de propósito:** a mesma empresa aparece DUAS vezes na página — no bloco "Rede deste
documento" (§6.12) e neste card. São origens diferentes (grafo local × bem projetado) contando a
mesma coisa; fundir é decisão de layout do dossiê inteiro, não deste card.

## 7. Decisões tomadas

| Decisão | Quando | Consequência |
|---|---|---|
| **O dossiê vende à la carte, não o kit fechado** | 2026-08-25 | ver §6.11; o kit continua existindo e é aplicado sozinho quando a seleção bate com ele |
| **O dossiê abre por identidade e rede, não pelos bens** | 2026-08-25 | ver §6.12; a rede sai do MESMO `GrafoService` do canvas, sem chamada nova |
| **NÃO pedir endpoints novos à InfoSimples** | 2026-08-12 | O caminho ONR passa a ser: falar direto com ARISP/ONR sobre acesso institucional, ou integrar contra o portal. A decisão sai da mão de terceiro |
| **Os dois ramos do ONR foram resolvidos: existe Web Service oficial, e o RPA será construído** | 2026-08-18 | O ONR publica integração via Web Service para **usuário corporativo** (`ws.onr.org.br/pesquisaprevia.asmx`, produção no ar), com `ConsultaPesquisaPrevia_v4` devolvendo matrícula, preço decomposto e `UltimaAtualizacao` por cartório — depende de `IDParceiro` concedido em convênio, em negociação. Até sair, o RPA sobre o portal é a ponte, atrás do MESMO contrato. Desenho, invariantes e fases em [`../../plataforma/rpa/README.md`](../../plataforma/rpa/README.md); contrato medido em [`../../plataforma/rpa/onr-ridigital.md`](../../provedores/onr/onr-ridigital.md) |
| Kit com 4 fontes | 2026-08-11 | ver §3.2 |
| Tela não cobra | 2026-08-11 | reusa o painel à la carte inteiro |
| `bens_encontrados` persistida (e não derivada na leitura) | 2026-08-11 | escolha do Felipe; habilita "bem novo desde a última busca" no futuro |

### F0 continua em aberto, com escopo novo

A spec original punha F0 como "InfoSimples **ou** integração direta". O primeiro ramo foi
descartado. O que resta apurar, **sem escrever código**:

1. ARISP/ONR oferecem programa de integração institucional (API) para empresa privada, ou a
   pesquisa é só via portal? — **não verificado, é uma ligação**
2. Conta **PJ** no RI Digital (hoje a conta é pessoal). Bloqueia atender cliente real em qualquer
   fase ONR, inclusive a matrícula que já vende.
3. Tabela de custas por UF, para decidir preço fechado × caução × custo real + taxa.

---

## 8.1 Pendências herdadas do handoff de 2026-08-15

Absorvidas aqui quando o handoff daquela sessão foi apagado (2026-08-21). São as três que
sobreviveram — o resto do handoff era narrativa de sessão.

- ✅ **`RegistradoresEntradaImovelTest` era vermelho intermitente — RESOLVIDO em 2026-08-29.** O
  caminho até a rede não estava à vista: `aplicavelPara()` → `precoPara()` →
  `PrecoDocumentoCartorio::precoDe()` → `CotacaoRiDigital::emolumento()` → `Http::get()` na página
  de taxas do RI Digital. Ou seja, a asserção "faltando o campo X bloqueia" dependia de o portal do
  ONR estar no ar. A cotação (incidental ao que o teste protege) virou preço fixo por mock, e
  `Http::preventStrayRequests()` entrou como trava permanente. Tempo do arquivo: **13,1s → 0,59s**,
  o que confirma que era rede.
- 🟡 **Comprovante HTML sai completo, porém apertado** em tabela larga. A couraça de CSS impede
  perda de texto; paisagem melhoraria a leitura mas quebraria certidão estreita. Ajustar por caso,
  se alguém reclamar.
- 🟡 **O botão da matrícula aparece mesmo com registro não confirmado**, com ressalva ao lado.
  Decisão consciente (o advogado pode querer ver o que consta); reavaliar depois de algumas dezenas
  de pedidos reais — hoje há **um** caso, o que não é taxa.

## 8. Pendências operacionais

> ✅ **Tudo desta seção foi verificado FECHADO em 2026-08-14.** O texto anterior dizia o contrário e
> fez planejar um deploy que já tinha acontecido. Se for reabrir item aqui, **medir antes**.

- [x] Tabela `bens_encontrados` — **existe em produção**, 21 colunas, **0 linhas**.
      ⚠️ A migration foi EDITADA depois de já ter rodado, então `migrate` **não** re-roda: em
      qualquer ambiente novo a DDL vai à mão.
- [x] `ConsultaKitSeeder` — kit `busca-de-bens` presente em produção.
- [x] `route:cache` — `bootstrap/cache/routes-v7.php` (13/08 22:39) mais novo que `routes/web.php`
      (13/08 22:31); `app/bens` aparece 3× no cache. `GET /app/bens` → `302 /login`, e
      `route:list --path=app/bens` registra `app.bens` e `app.bens.alvo`.
- [x] F1 commitada em **`05fae8a4`** `feat(bens): Busca de Bens — patrimônio rastreável de um CPF/CNPJ`.
- [x] Colisão de teste resolvida — os helpers viraram `alvoImovelDedup()` e `alvoImovelFonte()`.
      `tests/Feature/Advocacia/` roda inteira: **425 passed, 1565 assertions** (2026-08-14).

🔴 **Correção de fato:** este box **é produção** — `APP_ENV=production`, `APP_URL=https://oficialdata.com.br`,
banco `fiscaldock`. A versão anterior chamava esse banco de "dev" e tratava produção como outro
lugar. Não existe segundo ambiente; `oficialdata_test` (no `app-test`) é o único banco separado.

⚠️ ~~**`bens_encontrados` com 0 linhas.**~~ **Vencido — medido em 2026-08-29: 795 linhas em
produção** (722 imóveis com matrícula da Pesquisa Prévia · 50 empresas · 15 veículos · 5 rurais do
SIGEF · 2 da União · 1 marca), em 17 investigações. A frase acima é de 2026-08-14 e sobreviveu a
todo o pivô da feature; quem a lesse hoje planejaria um go-live que já aconteceu.

### 8.1 Validação da projeção (2026-08-15)

**Caminho negativo — OK, com dado real de produção.** `consulta_resultados` id=1023 (`sucesso`,
3 fontes do kit) → `extrair()` devolve **0 bens**, e está certo: as três vieram `nada_consta: true`
/ `NAO_ENCONTRADO`. Alvo limpo não prova o positivo, então:

**Caminho positivo — OK.** Smoke pago `consulta:smoke-fonte inpi_marcas_titular
--cnpj=33000167000101 --force` (Petrobras, **R$ 0,20**, `code 200`, `billable: true`):
`total_registros: 1022`, 20 na página 1 → `extrair()` projetou **20 bens** com
`tipo=marca`, `vinculo=titular`, `confianca=REGISTRO_OFICIAL`, `identificador` = nº do processo INPI.
Cadeia de persistência conferida: `FecharLoteService:102` → `persistir()` → `extrair()`.

### ✅ 8.2 Defeito CORRIGIDO em 2026-08-15: o aviso existia e nunca era exibido

`PatrimonioService::cobertura()` calcula `paginacao_parcial` e `completa`, e o comentário no próprio
método avisa: *"Sem este aviso, a lista parece completa."*

**Nada em produção chama esse método.** O único caller é o teste
(`BuscaDeBensTest.php:314`). `BuscaBensController` usa `coberturaDeclarada()` — texto **estático**
do que o produto rastreia/não alcança —, que é outra coisa: não olha o resultado do alvo.

Consequência medida: num dossiê da Petrobras a tela listaria **20 marcas de 1.022** (`pagina_atual: 1`,
`total_paginas: 52`, `tem_mais_paginas: true`) **sem nenhum sinal** de que falta o resto. Advogado
avaliando portfólio de marca do devedor subdimensiona o patrimônio em 50×.

Some junto o outro ramo do método: `nao_consultadas` — fonte que não respondeu também não aparece.

**Correção aplicada** (sem fonte nova, sem chamada paga — só fiação):

| Camada | Mudança |
|---|---|
| `PatrimonioService::coberturaDoAlvo()` | **novo.** Acha o resultado MAIS RECENTE do alvo que contenha fonte do kit e roda `cobertura()` nele. Devolve `null` se o alvo nunca foi buscado — inventar "tudo consultado" seria pior que o silêncio |
| `BuscaBensController::coberturaRealRotulada()` | **novo.** Troca slug por `config('consultas.fonte_nome')` e entrega `coberturaReal` à view |
| `bens/alvo.blade.php` | banner âmbar **acima** do resultado, nos dois estados (com e sem bens) |

Duas coberturas convivem, de propósito: `coberturaDeclarada()` é **vitrine** (o que o produto
rastreia em tese) e fica no rodapé; `coberturaReal` é **desta busca** e fica no topo. A primeira não
sabe o que aconteceu com o alvo; a segunda não substitui a declaração de limite.

Validado: render headless devolveu `200` com o banner e o rótulo resolvido
(`SPU — Imóveis da União do titular`). Suíte `tests/Feature/Advocacia/`: **429 passed / 1579
assertions** (eram 425 — 4 testes novos, incluindo o caso 20-de-1022 e a separação entre
"a base não tem" e "a base não respondeu"). Pint limpo.

⚠️ **Não regredir:** `cobertura()` sem caller é o defeito voltando. Os testes
`coberturaDoAlvo ...` e `o dossie AVISA ...` existem para prender isso.

---

## 9. Próximos passos, em ordem de retorno

1. **QSA nacional da RFB (dados abertos, R$ 0).** Classe de bem que hoje **não existe** no produto,
   cobertura nacional, custo zero. Quotas de empresa são penhoráveis e, em divórcio e execução,
   costumam valer mais que o imóvel. Substitui o `jucesp_nire_socio` (só SP, desligado).
   Vocabulário já tem `Bem::TIPO_EMPRESA` e `VINCULO_SOCIO` reservados.
2. **`cnj/serventias-extrajud-lista`** (está na InfoSimples). Município + UF → cartórios com CNS.
   Hoje o usuário **adivinha** o número do cartório ao pedir matrícula, e errar é cobrança perdida.
   Uma classe.
3. **`incra/sigef/detalhes-parcela`** — código da parcela → **cartório + número de registro**. É a
   ponte SIGEF → matrícula: transforma "tem uma fazenda" em "tem uma fazenda, e o registro é esse".
   Encaixa como aprofundamento no imóvel rural que a F1 já lista.
4. **CNIB** (indisponibilidade por CPF, consulta pública) — não lista imóvel, mas indisponibilidade
   decretada quase sempre significa que existe patrimônio e alguém já foi atrás.
5. **ANAC/RAB e Tribunal Marítimo** — registros públicos, fora da InfoSimples. Validar se há busca
   por documento antes de investir.
6. **CENSEC/CEP** quando o certificado A1 existir. Pega a escritura **antes de a matrícula ser
   atualizada** — a única janela em que se vê o devedor movimentando patrimônio em tempo real.
7. **ONR** conforme o resultado do §7.
8. **Veículo** — só depois de auditar origem e base legal por escrito. Pode não acontecer.

---

## 10. Regras que valem para qualquer fase seguinte

- **Emolumento é repasse, não receita.** Faturar cheio põe ISS + PIS/COFINS + IRPJ sobre dinheiro
  que não é nosso.
- **Cobrar antes de protocolar.** Ato praticado não devolve emolumento; falha de origem vai para a
  pendura/retenção, nunca estorno automático.
- **Idempotência é bug de dinheiro.** Retry cego protocola 2× e paga 2×. Reconciliar contra a
  listagem de pedidos do portal antes de criar pedido novo.
- **Fan-out automático é proibido.** Cada seta do encadeamento é clique do usuário com preço à
  vista — multiplicar cartórios multiplica emolumento.
- **Smoke pago:** `> smoke.txt 2>&1` **antes** de rodar. Reler é grátis, repetir cobra.
- **Deploy:** `route:cache` além de `config:cache`, sempre.

---

## 11. Catálogo-alvo — a lista completa, com provedor e estado (2026-08-18)

> Fechado com o Felipe em 2026-08-18. **É o caminho por onde o produto progride** — quem for
> priorizar fonte nova começa por aqui, e não pelo catálogo do provedor.
> A tela `/app/bens` renderiza um recorte disto no painel "Em construção"
> (`BuscaBensController::roteiro()`), com a regra dura de que **nada em obra entra na busca de hoje**.

### 11.1 Descoberta — CPF/CNPJ entra, bem sai

| Classe | Fonte | Provedor | Preço | Estado |
|---|---|---|---|---|
| **Imóvel com matrícula** (urbano ou rural) | `pesquisa_previa_bens` (Pesquisa Nacional de Bens) | **ONR (RPA)** | emolumento da UF + margem do plano | ✅ fonte integrada e projetada em `bens_encontrados` como `imovel_matriculado`/`INDICIO`; protocolar depende do gate/sessão forte — ver [`../../plataforma/rpa/`](../../plataforma/rpa/README.md) |
| Imóvel da União | `spu_dados_imoveis` | InfoSimples | R$ 1,00 | ✅ no ar |
| Rural certificado | `sigef_parcelas` | INCRA próprio | catálogo vigente | ✅ próprio ativo; captcha intermitente |
| Marca | `inpi_marcas_titular` | InfoSimples | R$ 1,00 | ✅ no ar |
| Crédito esquecido | `bcb_valores_receber` | InfoSimples | R$ 1,00 | ✅ no ar |
| **Participação societária** | QSA nacional | **RFB, dump local** | **Grátis na plataforma** | ✅ no ar; cota pré-depósito compartilhada |
| Participação societária | `vinculos_societarios` | Direct Data | **R$ 3,00** | ⏸ código pronto, provedor sem saldo |
| Participação societária (SP) | `jucesp_nire_socio` | InfoSimples | R$ 1,00 | 🪦 **aposentada** — ver §11.4 |
| Veículo | `HistoricoVeiculosNacional` | Direct Data | ~R$ 1,80 custo | ❌ Fonte não escrita, e §9 item 8 continua valendo |
| Offshore | `icij_offshore_leaks` | InfoSimples | — | ⏸ desligada |

### 11.2 Aprofundamento — exige o identificador do bem

| Sobe de | Fonte | Provedor | Preço | Estado |
|---|---|---|---|---|
| matrícula | `registradores_matricula` | InfoSimples | R$ 60,00 | ✅ no ar |
| matrícula | `registradores_certidao` | InfoSimples no pedido · robô próprio (ONR) na conferência | R$ 130,00 | ✅ no ar |
| CPF + cartório | Pesquisa Qualificada | ONR (RPA) | custas por UF | ❌ RPA F5 |
| RIP | `spu_certidao_imoveis` | InfoSimples | R$ 1,00 | ✅ no ar |
| parcela SIGEF | `sigef_detalhes_parcela` | INCRA próprio | catálogo vigente | próprio ativo; job/PDF/patrimônio reais no [contrato INCRA](../../provedores/incra/sigef.md) |
| CAR/CIB/NIRF | `car_imovel` · `car_demonstrativo` · `cafir_imovel` · `nirf_imovel` | InfoSimples | R$ 1,00 | ✅ no ar |
| código do imóvel no SNCR | `sncr_ccir` | InfoSimples | R$ 1,00 | ✅ **no ar desde 2026-08-31** — `200` provado (Fazenda Sonora Estancia, 15.979 ha, 28 matrículas) e liberada em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`. A oferta nasce do `codigo_imovel` que o `sigef_detalhes_parcela` publica |
| CNPJ da participação | `jucesp_ficha` · `jucesp_completa` | InfoSimples | R$ 1,00 | ✅ no ar — **é a camada de PROVA da sociedade** |
| placa | `ConsultaVeicularEstadual` | Direct Data | R$ 1,90 custo | ❌ não escrita |
| placa | `ConsultaVeicularFipe` | Direct Data | R$ 3,98 custo | ❌ não escrita |

### 11.3 Contexto de execução — não é bem, decide se vale penhorar

Para complementar a análise, consultar o catálogo de `protestos` (nacional com datas),
`pgfn_devedores`, `pge_sp_divida_ativa`, `tjsp_esaj_primeiro_grau` e `tjsp_esaj_segundo_grau`. `ProcessosJudiciaisSimplificada` (Direct Data, R$ 1,50 custo,
traz `valorAcao` e `partes[].polo`: alvo como **autor** é crédito penhorável) — ❌ não escrita.

### 11.4 As duas vias da participação societária, e por que a JUCESP sai

**Dump da RFB e Direct Data coexistem, com preços diferentes** (decisão de 2026-08-18):

| | Dump RFB (grátis na plataforma) | Direct Data (R$ 3,00) |
|---|---|---|
| Cobertura | nacional | nacional |
| Custo marginal | **zero** — banco local | R$ 1,84 por alvo |
| Data de **entrada** | ✅ `data_entrada_sociedade` | ✅ `historicos[].dataInicio` |
| Data de **saída** | ❌ direto — **sai do diff** dos snapshots mensais | ✅ `historicos[].dataFim`, na hora |
| Grafo recursivo | JOIN nosso, profundidade livre | ✅ pronto, com `nivel` |
| Endereço do sócio PF | ❌ | ✅ (prova de confusão patrimonial, IDPJ) |
| Óbito / PEP do alvo | ❌ | ✅ no mesmo payload |
| Frescor | mensal (~40 dias de atraso) | tempo real |
| CPF do sócio | mascarado | **mascarado também** |
| Confiança | `INDICIO` | `INDICIO` |

**Papéis:** o dump é o **motor** — varre a carteira inteira, monitora movimento, custo marginal
zero. A Direct Data é **aprofundamento por clique** — alvo em litígio, quando `dataFim` não pode
esperar o diff, ou quando o movimento é do mês corrente (que é justamente o padrão de blindagem
depois da citação, e o único ponto cego real do dump).

🔴 **Pagar não compra desmascaramento nem prova.** As duas são base revendida sem comprovante, e o
CPF do sócio vem mascarado nas duas. O casamento por máscara + nome completo é **6 dígitos + nome**:
sai `INDICIO`, nunca `CONFIRMADO`, e nunca se renderiza como fato. Sócio **PJ** não tem esse
problema — CNPJ vem completo, e a cadeia holding → operacional é exata.

**`jucesp_nire_socio` fica redundante e sai da descoberta.** Ela faz busca inversa (sócio →
empresas) só em SP, exige credencial GOV.BR **do solicitante** e por isso nunca foi ligada. O dump
faz o mesmo de graça, em cobertura nacional e sem credencial de terceiro. O que **não** é
redundante é a JUCESP como **prova**: `jucesp_ficha`/`jucesp_completa` são a junta comercial, e é
por elas que uma participação sobe de `INDICIO` para `REGISTRO_OFICIAL`. Descoberta pelo dump,
prova pela ficha.

### 11.4.1 A fonte do dump ficou usável em produção (2026-08-20)

A fonte vendia desde a estreia com três defeitos que só apareceram olhando dois lotes reais — 346
(negativo) e 347 (positivo), o mesmo CPF/CNPJ pago nos dois:

1. **`uf` e `municipio` vinham `null` em 100% das consultas.** `ParticipacaoSocietariaFonte::comRazaoSocial()`
   lia `dados['uf']`, mas `CadastroFonte::normalizar()` grava endereço em `dados['endereco']`. O
   presenter tem rótulo para os dois, então a coluna nascia vazia — e `PatrimonioService` gravava o
   mesmo `null` em `bens_encontrados`.
2. **A ficha inteira da minhareceita era descartada.** A chamada sempre foi feita (grátis, cache de
   12 h); só quatro campos eram aproveitados. Porte, natureza jurídica, capital, CNAE, endereço,
   Simples/MEI, matriz/filial e o **quadro societário** vinham na mesma resposta e iam para o lixo.
3. **O card caía no renderizador genérico**, que descarta toda chave sem rótulo no seu mapa: a
   qualificação saía como o código cru `49` enquanto o `Sócio-Administrador` ao lado dela sumia.

Além disso, o teto de enriquecimento era aplicado **por lista** — 8 ativas + 8 encerradas fazia 16
requisições HTTP dentro do job com `RFB_ENRIQUECIMENTO_MAX=8`. Hoje é um orçamento só, com
tolerância de falha separada (3 respostas ruins seguidas encerram o enriquecimento: quem caiu foi a
origem, não o CNPJ).

**Comprovante nos dois desfechos.** A origem não emite documento nenhum — é CSV mensal, sem
`site_receipt`, sem protocolo, e **não existe certidão de participações societárias na Receita**,
por nenhum fornecedor. O PDF é nosso (`reports/participacao-societaria.blade.php`,
`ComprovanteArquivador::arquivarParticipacaoSocietaria`) e sai tanto no achado quanto no nada
consta, pela mesma razão da Pesquisa Prévia do ONR: o achado é a empresa cujas cotas se penhora, e
ele era justamente o que saía sem peça alguma. O que substitui a fé pública que o documento não tem
é o **alcance impresso** — competência da carga, critério de casamento e grau de confiança. O hash
do rodapé sai da competência, não da data de emissão: reemitir sobre a mesma carga devolve o mesmo
código de verificação.

⚠️ **Co-sócios saem do QSA da minhareceita, não do dump.** `socios` no banco `rfb` é uma VIEW sobre
`socios_c4` com índice **só em `doc_socio`** — um `where cnpj_basico = ?` seria seq scan em 28 M de
linhas dentro de um job. O QSA vem de graça na resposta que já buscamos a razão social, e o corte é
`rfb.socios_max_por_empresa` (12): é limite de tamanho do jsonb, não de custo, e `total_socios`
guarda o número cheio.

**Prova continua sendo a junta.** Nada disto muda o teto de `INDICIO` — quem promove uma
participação a `REGISTRO_OFICIAL` é `jucesp_ficha`/`jucesp_completa`, e só em SP. A alternativa
nacional para *documento oficial por empresa achada* é o `receita-federal/cnpj` da InfoSimples
(Comprovante de Inscrição e Situação Cadastral, com `site_receipt`, ~R$ 0,24/CNPJ): **nenhuma fonte
usa esse slug hoje**, e ligá-lo seria oferta por clique com preço à vista, nunca fan-out — um alvo
com 372 participações custaria R$ 89 num clique.

### 11.5 Continua sem fonte, por qualquer caminho

Conta bancária e investimento (sigilo bancário — só SISBAJUD) · aeronave (ANAC/RAB) · embarcação
(Tribunal Marítimo) · indisponibilidade (CNIB) · escritura (CENSEC/CEP, exige ICP-Brasil) ·
semovente.

### 11.6 O que a decisão do ONR muda no empacotamento

O kit `busca-de-bens` custa hoje ~R$ 3,60 com o desconto. A Pesquisa Prévia é **emolumento por UF**,
e o varejo cobra R$ 99,90 por ela (Cartório Fácil, medido em 2026-08-18).

🔴 **Jogar a prévia dentro do kit destrói o preço previsível** e transforma o produto de entrada num
item caro. O empacotamento proposto mantém a regra de descoberta ≠ aprofundamento que o kit já
respeita:

1. **Kit de varredura barata** — as 4 atuais + a societária do dump. Roda sempre, segundos.
2. **"Buscar imóvel urbano"** — botão próprio, preço por UF à vista, orçamento **antes** do clique.
   Uma cobrança por estado (`IDEstado` é um por chamada).
3. **Encadeamento por clique** — cada matrícula achada vira botão de matrícula (R$ 60) ou
   qualificada. Nunca fan-out.

⚠️ E a expectativa: a prévia devolve `INDETERMINADO`/`INDICIO` em **toda** linha — o ONR não
qualifica o titular. Entrar no kit sem cerimônia faria o cliente pagar caro por uma tela de "não
sabemos", que é o defeito que o vocabulário de vínculo já corrigiu uma vez (§3.1).

### 11.7 Fila de execução

1. **Dump da RFB** — grátis, nacional, classe de bem que hoje não existe. Independente do RPA, pode
   correr em paralelo.
2. ✅ **RPA F2 / imóvel urbano** — entregue: Pesquisa Nacional de Bens projeta a matrícula como
   indício e encadeia visualização ou certidão de inteiro teor como prova registral.
3. **Direct Data** — depósito + smoke, para veículo e para o societário fresco. Último porque é o
   único que exige dinheiro antes de qualquer medição.

---

## 12. Cobertura da prévia na tela (2026-08-19)

A tela já dizia "27 UFs · 3.567 cartórios integrados" em chips. Faltava a pergunta seguinte, que é a
que o cliente faz: **"e o meu município?"**.

**Medido antes de responder** (R$ 0, página pública de taxas `ConsultaTaxas`): no serviço 6
(Pesquisa Prévia) o formulário troca o `ddlEstado` pelo `ddlEstadoPP` e **a cascata para no
estado** — não existe `ddlCidade`, ao contrário dos serviços 1 e 3, que descem até o cartório. O
PNB, do outro lado, devolve só total de cartórios por UF
(`GET /v1/pnb/pesquisa_previa/estados/servicos/2`). Ou seja: **não existe lista de municípios da
prévia para exibir** — nem no portal público, nem na API.

🔴 A saída fácil seria mostrar no card da prévia os municípios já medidos em `CoberturaOnr`. Seria
mentira: aquela lista é de quem emite **matrícula/inteiro teor**, outro serviço, e anunciar a
cobertura de um como se fosse a do outro é o falso "nada consta" com o sinal trocado
([[project-falso-nada-consta-lista]]).

O que entrou:

- **Painel "Onde a busca prévia procura"** (`resources/views/autenticado/partials/cobertura-previa-onr.blade.php`),
  aberto pelo botão `Estados da busca prévia` no card da prévia. 27 linhas com **estado por
  extenso, cartórios integrados, indisponíveis na medição e emolumento da UF**, com busca por nome
  ou sigla. Irmão do painel de municípios, e separado dele de propósito: as granularidades são
  diferentes (estado × município).
- **A resposta vem antes da lista**, no topo do painel e também no card: *a prévia é por estado,
  você não escolhe município, cada UF é um pedido e uma cobrança*.
- **Preço por UF à vista** (R$ 7,62 a R$ 122,39 — 16× de dispersão). `valor = 0` na origem (o MA) é
  **desconhecido**, e sai como `preço a confirmar`; exibir "R$ 0,00" prometeria busca sem
  emolumento num estado que cobra.
- `config('rpa.onr.cobertura_medida_em')` — a data da medição saiu do código do controller. O painel
  e o card a exibem; **ausente vira "—"**, nunca a data de hoje (`Carbon::parse('')` devolve hoje, e
  foi o que o primeiro render mostrou enquanto o config cache dos containers estava velho).
- `App\Support\Uf::NOMES` / `Uf::nome()` — a tabela de estados por extenso saiu de dentro do
  `CotacaoRiDigital` e virou fonte única, agora com dois consumidores.

Testes: `tests/Feature/Advocacia/BuscaDeBensTest.php` — o painel existe e diz que município não é
escolha; o emolumento por UF aparece e UF sem preço não vira grátis.

**Quando a prévia passar a rodar de verdade (F2 do RPA)**, este painel é onde o orçamento por UF
deve aparecer antes do clique — a estrutura de dados já é a mesma (`cobertura_por_uf`).

### 12.1 O rol de cartórios (2026-08-19)

Pergunta seguinte do Felipe: *"não é possível listar quais são os cartórios? as comarcas?"*.

**O PNB não publica o rol da prévia.** Sondados quatro caminhos plausíveis
(`/v1/pnb/pesquisa_previa/cartorios/estados/SP` e variações) — todos `401`, com o endpoint conhecido
respondendo normal na mesma corrida, o que prova que 401 ali é rota inexistente e não sessão morta.
Para essa sondagem nasceu `POST /onr/pnb/leitura` no container do RPA: **GET-only e restrito ao
prefixo `/v1/pnb/`**, então nenhuma chamada por ali consegue protocolar ou pagar (criar e pagar são
POST/PATCH).

**O que a origem expõe** é a cascata pública nos serviços 1 (certidão) e 3 (visualização), que desce
até o `ddlCartorio` de cada município. Daí:

- `CotacaoRiDigital::cartoriosPorUf()` — escolhe serviço e estado **uma vez** e caminha os municípios
  reaproveitando o `__VIEWSTATE` da resposta anterior: 1 requisição por município (~3,4 mil no país)
  em vez de 4 (~13 mil).
- `php artisan onr:medir-cartorios [--uf=XX] [--servico=certidao] [--pausa=500]` — grava
  `app/Services/Consultas/Cartorio/dados/cartorios-onr.php` **por UF, sob `flock`** (a varredura roda
  fatiada em processos paralelos), com `medido_em` por UF no fuso de São Paulo. **Varredura completa
  em 2026-08-20: 27 UFs · 3.369 municípios · 3.673 cartórios**, ~2 s por município, R$ 0.
- `GET /app/bens/cartorios/{uf}` (`BuscaBensController::cartorios`) — JSON sob demanda, gated pela
  mesma janela fechada da tela. O rol nominal não entra no HTML: são ~3,5 mil serventias (~300 KB)
  numa tela que a maioria abre sem expandir estado nenhum.
- No painel, cada UF vira linha clicável e abre **município → cartórios**, e a própria linha já diz
  quantas serventias o portal tem naquele estado (ou `rol ainda não medido`, enquanto a varredura
  não passou por lá — "não medido" e "não tem" são respostas diferentes).

⚠️ **Armadilha da varredura, para a próxima:** `pgrep -f 'artisan onr:medir-cartorios'` **casa o
próprio shell do watcher** — um `until [ $(pgrep -fc …) -eq 0 ]` nunca termina e mascara a varredura
que já morreu. Contar dentro do container (`docker top oficialdata-app-1 | grep -c medir-cartorios`)
resolve. Os workers também precisam de `setsid`: sem ele, o `docker exec` morre junto com o shell da
sessão e a varredura para no meio (foi o que aconteceu na primeira leva, que fechou 15 das 27 UFs).

🔴 **O rótulo é metade da entrega, e viaja no próprio payload (`fonte`):** esta lista é de quem
atende o **documento** no município (serviço de certidão), **não** o rol dos integrados ao PNB. Os
números ficam próximos (**3.567 integrados × 3.673 serventias no portal**) e por isso a confusão é
fácil — o RJ declara 167 integrados e tem 169 serventias em 108 municípios; o AP, 17 contra 16.

⚠️ **Comarca não vem.** O `ddlCartorio` devolve `01º RI - MACAPÁ - AP` — ordinal + município. O nome
da comarca ("…DA COMARCA DE SÃO PAULO") só aparece no RESULTADO de uma pesquisa paga do PNB. Se a
comarca virar requisito, a fonte é o CNJ/Justiça Aberta, com o mesmo cuidado de rótulo: é o registro
do CNJ, não integração ao ONR.

## 2026-08-20 — o painel de municípios adota o padrão do painel da prévia

Pedido do usuário: *"deixe o modal de certidão imobiliária da ONR, da cobertura, mais parecido com
esse que você criou pra busca prévia"*.

Os dois continuam **separados** — a granularidade é diferente (estado × município) e fundi-los faria
o cliente ler a cobertura de um serviço como se fosse a do outro. O que foi unificado é a **forma**:

| | Antes | Agora |
|---|---|---|
| Regra que o usuário precisa saber | cinza, no rodapé | **âmbar, acima da lista** |
| Linha da UF | sigla + número, corpo 10px | chip da sigla + **estado por extenso** + sub-linha |
| Quantos municípios | número solto | `184 municípios · 50 só na certidão` (roxo) |
| Separação | blocos soltos | `divide-y`, linha inteira clicável, chevron |

O `n` (nome da UF) passou a viajar no payload JSON — ~200 bytes no total, contra ter de repetir a
tabela de estados no JS. `App\Support\Uf::nome()` continua sendo a fonte única, agora com três
consumidores.

⚠️ **As classes do JS são as MESMAS do painel da prévia, de propósito.** O Tailwind v4 só emite no
CSS o que encontra no **source**, e classe que existe apenas dentro de string JavaScript não é vista
pelo scanner ([[project-tailwind-classe-nova-exige-build]]). Reusar as classes que a prévia já
declara em HTML Blade garante que saíram no build — inventar nomes novos ali daria um painel sem
estilo, e sem erro nenhum no console.

A explicação sobre coberturas divergentes **não** repete os números de `so_certidao` /
`ufs_divergentes`: a legenda logo abaixo das abas já os dá, ao lado do ponto roxo que eles explicam.

Validado em raster nas duas telas que incluem o painel (`/app/bens` e `/app/consultas`), com a lista
populada pela função real de abertura e com busca ativa (`Taquaritinga` → 2 UFs, contador do
cabeçalho acompanhando). Testes: `BuscaDeBensTest` + `ConsultaAvulsaFontesTest`, **77 verdes**.

### Cartórios por município — só onde há mais de um

Pergunta do usuário: *"não vale a pena colocar os cartórios de cada município na emissão /
visualização?"*. Vale, mas a distribuição decide **onde**.

Medido em 2026-08-20 sobre o snapshot de `cartorios-onr.php` (3.673 serventias, 3.369 municípios):

| Cartórios no município | Municípios | |
|---|---|---|
| 1 | 3.191 | **94,7%** |
| 2 | 128 | 3,8% |
| 3 a 18 | 50 | 1,5% |

Em 94,7% o cartório se chama `01º RI - <MUNICÍPIO> - <UF>` — anunciar isso em toda linha
triplicaria a lista para repetir o nome que já está no chip. Nos 178 restantes é o oposto: o pedido
**exige** o número do cartório (`RegistradoresCertidaoFonte::cartorioDe`, que bloqueia com
`$cartorio <= 0`) e o emolumento é fixado por lei, **não estornável depois de protocolado**. São
Paulo tem 18 RIs; Rio, 12; Belo Horizonte, 10. Era exatamente onde o painel dizia "seu município
está coberto" e calava sobre o que o usuário precisa preencher.

**O que entrou:** o chip do município ganha um contador azul quando há 2+, vira botão e abre o rol
nominal daquele município. Só a **contagem** viaja no HTML (`cobertura-onr-multiplos`, ~1 KB para
178 entradas); o rol vem por UF em `app/bens/cartorios/{uf}`, a mesma rota sob demanda que o painel
da prévia consome — um consumidor a mais, nenhuma rota nova.

Detalhes que não são cosméticos:

- **Falha de rede não derruba o painel.** O `fetch` cai em `catch` e a caixa diz quantos cartórios
  existem, pedindo confirmação no portal. A contagem no chip resolve o essencial ("aqui você precisa
  escolher") mesmo sem o rol.
- **UF ainda não medida ≠ município sem cartório.** A varredura é por UF; sem o rol, a caixa diz que
  a UF não foi medida em vez de listar vazio.
- 🔴 **Nem todo RI emite inteiro teor** (a tabela do portal marca `INATIVO P/ ESSE CARTÓRIO`). O rol
  fecha com essa ressalva em âmbar — sem ela, trocaríamos um erro ("não sei qual") por outro
  ("escolhi um que não emite").
- O envelope do chip usa `items-start`: sem isso o `flex-col` estica os filhos e o chip, que deve
  medir o próprio texto, vira uma faixa cinza atravessando a coluna (aconteceu, corrigido em raster).

Validado em raster: `Curitiba` mostra `CURITIBA ⁹` com contador e `CURITIBANOS` sem, e o clique abre
os 9 RIs. Testes: `BuscaDeBensTest` (38) + `ConsultaAvulsaFontesTest` (39) verdes.

## 13. O imóvel do ONR parou de se dizer URBANO (2026-08-29)

`PatrimonioService::dePesquisaPrevia()` carimbava `Bem::TIPO_IMOVEL_URBANO` em **toda** linha da
prévia. O registro de imóveis não separa zona: matricula o apartamento e a fazenda na mesma
serventia, e o contrato medido do PNB (`ConsultaPesquisaPrevia_v4`, `IDCartorio` · `NomeCartorio` ·
`Matricula` · `UltimaAtualizacao` · `QtdeOcorrencias`) **não tem campo de zona nenhum**.

Eram **722 linhas em produção** afirmando o que a origem nunca disse — quatro delas no 1º RI de
Dourados/MS, região agro. É a mesma classe de defeito do falso "nada consta"
([[project-falso-nada-consta-lista]]): a tela concluindo o silêncio da fonte.

### O que mudou

| Camada | Mudança |
|---|---|
| `App\Support\Bem` | novo `TIPO_IMOVEL_MATRICULADO` ("Imóvel com matrícula"). `TIPO_IMOVEL_URBANO` fica como legado, sem produtor. Listas canônicas `TIPOS_IMOVEL` e `TIPOS_IMOVEL_COM_MATRICULA` substituem três cópias da mesma enumeração |
| `PatrimonioService` | a prévia projeta `imovel_matriculado`; novo passe `marcarZonaRural()` |
| Backfill | `php artisan bens:reclassificar-imoveis [--force] [--reverter]` — **722 linhas convertidas em 2026-08-29** |
| Telas | dossiê, índice, recomendações e canvas passaram a dizer "imóvel com matrícula, urbano ou rural"; a classe CSS do canvas virou `is-imovel-matricula` |
| `coberturaDeclarada()` | "imóvel rural não certificado não aparece" e "veículo não tem fonte" saíram: as duas eram falsas |

### A zona, quando alguém a prova

Duas origens, e a precedência é deliberada (`BemEncontrado::classificacao()`):

1. **Declaração do usuário** — ele leu a matrícula (emitida aqui ou no balcão) e gravou.
   `POST /app/bens/bem/{id}/classificacao`, parcial `bens._classificacao` + `bem-classificacao.js`,
   presente no dossiê **e** no drawer do canvas. Vence.
2. **Cruzamento com o INCRA** — `sigef_detalhes_parcela` devolve `cns` + `matricula` da parcela
   certificada, que é exatamente a identidade com que a prévia grava o bem (`{cns}/{matricula}`).
   Casando as duas, a fazenda que veio sem zona passa a dizer que é rural.

🔴 **A zona mora em `detalhes`, NUNCA no `tipo`.** O tipo entra na chave de dedup
(`alvo, tipo, identificador`): promovê-lo fora da projeção faria o `extrair()` seguinte recriar a
linha `imovel_matriculado` e o dossiê listaria o mesmo imóvel duas vezes.

🔴 **Zona e domínio são eixos SEPARADOS**, e por isso não há um seletor de três valores. Terreno de
marinha é quase sempre urbano (a orla das capitais é o caso típico): amarrar "União" como terceiro
valor de zona faria o apartamento de frente para o mar perder o "urbana" ao ganhar o "União".

⚠️ A declaração do usuário fica em chave **aninhada** (`detalhes.classificacao_usuario`), não solta
em `detalhes.zona`: `persistir()` funde os detalhes que a origem devolve por cima dos existentes, e
um campo solto seria apagado no próximo lote da mesma fonte.

### O que isso responde sobre "e os imóveis rurais?"

A pergunta pressupunha que rural fosse um buraco de cobertura a fechar com RPA novo em registradores.
Não é: o registrador já é o ONR, e ele já responde. O buraco era de **rótulo**. O que continua sem
porta reversa por CPF é o cadastro rural fora do registro — SICAR (`api-sicar-cpfcnpj`) é fechado a
órgão público, e `sncr/imoveis` entra por município e devolve o CSV do município inteiro (§11.5).

---

## 14. O dono da placa deixou de morrer no jsonb (2026-09-04)

**O defeito, medido.** A `confirmacao_veicular` (bot `/placa`) devolve `proprietario_documento` e
`possuidor_documento`. Esse CPF/CNPJ só era usado uma vez, dentro de
`PatrimonioService::deConfirmacaoVeicular()`, para comparar com o alvo daquela ficha e decidir
entre `proprietario` e `ex_proprietario`. Quando não batia, o veredito era "ex" e ponto —
**inclusive quando o dono de hoje era outro cliente do MESMO usuário**, que é o desenho que o
produto existe para achar. Os três outros usos do campo em todo o código eram exibição (presenter,
spec da API, dicionário de rótulos), e `GrafoService::doBem()` desenhava o carro como nó de bem sem
nunca criar o nó de pessoa do dono.

`GrafoService::alvosPorDocumento()` já fazia exatamente o casamento documento → cliente/participante
da conta. Faltava alguém entregar o documento a ela.

**O que passou a existir.**

1. `App\Services\Patrimonio\DonosDeVeiculo` — lê `proprietario_documento`/`possuidor_documento`
   dos bens de veículo e cruza em LOTE (uma query) com o cadastro do usuário: cliente, participante
   e empresa própria (`clientes.is_empresa_propria`, exposta agora em `alvosPorDocumento()`).
   **Derivado na leitura, nunca gravado** — o cadastro muda, e um selo congelado passaria a afirmar
   vínculo desfeito. Efeito colateral: vale retroativo para todo veículo já no banco, sem
   reprocessar lote e sem pagar de novo.
2. **Dossiê** `/app/bens/{tipo}/{id}`: `_donos-veiculo.blade.php` imprime "Proprietário hoje: NOME
   CPF" com o selo `seu cliente` / `seu participante` / `sua empresa` quando bate — link para o
   acervo daquele documento. Some quando o dono é o próprio alvo (o vínculo da linha já disse).
3. **Canvas**: o dono vira nó de pessoa consultável, com a aresta saindo **do carro**, não do alvo
   — o que a origem afirma é "esta placa é desta pessoa". Vínculo `proprietario` (ou `detentor`,
   para o possuidor) e confiança `REGISTRO_OFICIAL`.

**Medição em produção (2026-09-04).** No cliente 512 do usuário 1, dos 4 veículos com dono
publicado, **2 estão hoje em nome de outros clientes da mesma carteira**. Estava tudo no banco e
invisível.

**Associação manual de placa.** Segundo POST do módulo (`app.bens.associar-placa`), e como o
primeiro ele não cobra nem consulta origem. O usuário liga uma placa a um alvo **mesmo sem ser o
proprietário** — o carro que o alvo dirige está no nome da mãe, o que ele vendeu no papel continua
no nome dele, o do laranja nunca esteve. Grava um `BemEncontrado` com `fonte = associacao_usuario`,
`confianca = DECLARADO` (peso 1) e `detalhes.associacao_usuario = {nota, por_nome, por_id, em}`.

Três guardas, cada uma com um modo de falha conhecido:

- **declaração não sobrescreve veredito** — o `rebaixaria` de `persistir()` deixa a consulta paga
  futura promover a linha, e o `array_merge` de `detalhes` preserva a nota. Provado em teste;
- **a tela separa os dois** — selo `Autodeclarado` (que a escada de confiança já pinta) mais a nota
  e o autor na própria linha. Bem `DECLARADO` numa lista de penhora sem selo é pedido de penhora de
  carro de terceiro;
- **motivo obrigatório** — a linha afirma algo novo sobre alguém que pode não ser o alvo. Sem ele o
  dossiê não se defende quando questionado.

Desfazer só apaga a linha que nasceu à mão (`fonte = associacao_usuario`); linha que uma consulta
paga já promoveu perde apenas a declaração — apagá-la jogaria fora dado comprado.

**Fora de escopo, de propósito:** consultar placa nova por dentro da tela de associação (o executor
canônico continua sendo o único que cobra), cruzar dono contra alvos de OUTROS usuários, e alerta
quando o cruzamento acende.

Testes: `tests/Feature/Investigacao/DonoDePlacaTest.php` (10) e `AssociarPlacaTest.php` (11).

## 15. O cruzamento saiu do veículo e virou regra da casa (2026-09-04)

O §14 consertou a placa. A mesma lacuna existia, **uma camada antes**, em toda fonte que NOMEIA
um terceiro — e nessas o documento nem chegava a virar `BemEncontrado`, então não havia linha onde
pendurar o cruzamento:

| Fonte | Documento que ela nomeia | Antes |
|---|---|---|
| `titular_telefone` | `titular_documento` (UM titular, com endereço) | só impresso |
| `titular_email` | `candidatos[].documento` (lista) | só impresso |
| `investigativa_cpf` | `parentes[].cpf` | nó no canvas com `alvo = null` |
| `busca_cpf_por_nome` | `candidatos[].cpf` | só impresso |

**`App\Services\Investigacao\AlvosDoCadastro`** passou a ser a peça ÚNICA que responde "este
documento é gente minha?" — escopo de conta no `WHERE`, cliente vencendo participante, empresa
própria sinalizada. `GrafoService::alvosPorDocumento()` virou decoração por cima dela (acrescenta
contato local, que só o canvas usa) e `DonosDeVeiculo` passou a depender dela em vez do
`GrafoService` inteiro — o que dissolveu o ciclo que obrigava o `new` manual.

**Onde aparece.** No detalhe da consulta, como campo `No seu cadastro` com "NOME (seu cliente |
seu participante | sua empresa)": item próprio no card do telefone, e campo da LINHA nas listas de
e-mail, de parentes e da busca por nome. No canvas, o parente que já é cadastro nasce com `alvo`
preenchido e com o nome que o usuário deu — antes desenhava o CPF do próprio cliente de quem
consulta como desconhecido.

🔴 **A linha da `busca_cpf_por_nome` ficou de fora até 2026-09-06, e o motivo é uma chave que não
existe.** `carregarCruzamento` lia `busca_cpf_por_nome.documento`; a fonte devolve `candidatos`, e
`documento` nunca foi gravado — o cruzamento simplesmente não acontecia, em silêncio, na fonte em
que ele mais decide: homônimo é o caso NORMAL dela, e entre onze CPFs indistinguíveis o que já é
gente do usuário é justamente o que ele reconhece. A lista dos documentos nomeados virou
`App\Services\Consultas\DocumentosNomeados` — peça única, porque a porta que CRIA cadastro a
partir deles usa a mesma lista como guard (ver `docs/verticais/advocacia/feats/buscas-de-pessoa-skynet.md` §7).

🔴 **O selo diz QUEM é, nunca o quanto vale.** A força continua vindo do rótulo em volta:
"CPF/CNPJ do titular" é a origem nomeando UMA pessoa (é o indício que `promoveSozinha()` aceita);
"Pessoas ligadas a este e-mail" é lista sem método declarado, que o smoke de 2026-08-27 provou
trazer quem NÃO é o titular. Por isso o e-mail recebe o cruzamento como campo da linha e nunca como
destaque do bloco: promover o candidato cadastrado a "titular" seria exatamente o defeito que aquele
bloco existe para evitar.

⚠️ O documento do PRÓPRIO alvo nunca ganha selo — o card já é dele, e o ruído ensina o leitor a
ignorar o selo justamente onde ele significa algo.

**Ainda de fora:** `titular_telefone` e `titular_email` não viram NÓ no canvas (nenhuma das duas é
lida por `GrafoService` hoje), e não há alerta quando um cruzamento acende.

Testes: `tests/Feature/Investigacao/CruzamentoContatoTest.php` (7).

## Log de progresso

- 20/12/2026 — Um convite dispensável após os bens com matrícula, sem encaminhar a pessoa pesquisada ou o número do registro.

- 20/12/2026 — A prévia por estado indica **Só emolumentos** quando o plano cobre a taxa do serviço.
- 20/12/2026 — Conferidas as ofertas com cota de serviço, excedente e preço variável no painel.

- 2026-10-24 — Investigação aberta por placa grava o carro como bem do dono promovido (`VeiculoDaSemente` → `PatrimonioService::persistirNoCadastro`); antes a busca paga não chegava ao acervo. `deConfirmacaoVeicular` passou a gravar o possuidor como `detentor` em vez de "ex-proprietário". Lista de `/app/bens` segue ordenada pelo alvo com achado mais recente.

- 2026-10-07 — Detalhes próprios preservam identidade da parcela, matrícula limpa, CNS, SNCR e máscaras; PDF adotado pelo job e patrimônio mantém detentor/registro oficial, sem titularidade confirmada. Estado da homologação e gate no contrato INCRA.

- 2026-10-04 — Nomes da visualização e da certidão de matrícula encurtados no catálogo; a distinção entre consulta e documento oficial permanece na descrição.
- 2026-10-04 — Pesquisa Prévia renomeada no catálogo e nas telas para “Pesquisa de matrículas por CPF/CNPJ (ONR)”; vínculo com matrícula não comprova propriedade.

- [x] **2026-09-25 — Preço de visualização e inteiro teor honesto em TODAS as telas.** Duas regras:
  (1) **imóvel conhecido** → o preço do cartório dele, em `OfertasPatrimonio::comPrecoDoCartorio()`
  (dossiê, canvas de investigação e resultado da prévia herdam do mesmo lugar): município e nº do
  RI conferidos no snapshot `cartorios-onr.php` (sem rede), valor do `precificar()` com a margem do
  dono; sem cotação em cache, `CotarCartoriosRiJob` na fila e o piso até lá. (2) **sem imóvel**
  (catálogo, `/precos`, `/apis`, PDF comercial, recomendações) → o "a partir de" virou o MENOR
  emolumento MEDIDO: `onr:medir-emolumentos` cotou os 3.369 municípios na tabela pública (R$ 0,
  ~45 min em 3 fatias) e gravou `app/Services/Consultas/Cartorio/dados/emolumentos-onr.php`.
  Piso de emolumento: visualização **R$ 9,45** (Aiuruoca/MG; era BH R$ 9,79), inteiro teor
  **R$ 33,82** (Jaraguá do Sul/SC; era Taquaritinga R$ 76,98). Vitrine: **R$ 12,41** e **R$ 42,88**
  (eram R$ 12,84 e R$ 96,83). Faixa medida por UF no log de `docs/provedores/onr/onr-ridigital.md`.
  AC, CE, MA e RR não publicam preço de inteiro teor ("CÁLCULO CARTÓRIO *") — a fonte já não
  vendia ali, e o piso as exclui.
- [x] **2026-09-24 — Atalho de cotação por matrícula no resultado da Pesquisa Prévia, com o preço REAL.**
  Cada linha de "Matrículas encontradas" em `/app/consulta/lote/{id}` traz `Cotar visualização` e
  `Cotar certidão` com o imóvel preenchido — as MESMAS ofertas do dossiê, via
  `OfertasPatrimonio::paraBem()` (`ResultadoDetalhePresenter::atalhosMatriculaPrevia`); nada cobra, é
  link para o painel. Documento já comprado vira `Abrir …`/`… em emissão`.
  🔴 **A 1ª versão (mesmo dia) exibia o `precoReferencia()` como "a partir de R$ 96,83" na certidão, e
  era falso:** medido na tabela pública do RI Digital, a mesma certidão custa R$ 72,56 em
  Dourados/Campo Grande/Caarapó (MS) e R$ 96,28 na capital de SP — o "piso" é UM cartório medido
  (Taquaritinga), não o menor preço; a visualização dizia "a partir de R$ 12,84" contra R$ 28–57 reais.
  Agora `App\Services\Patrimonio\CartorioDaPrevia` tira município e nº do RI do NOME da serventia
  (13 de 13 grafias reais lidas; o CNS não resolve local) e só aceita o que confere na lista de
  cartórios do RI Digital — sem ordinal, só onde o município tem um RI. O preço sai do
  `precificar()` do checkout, com a margem do plano de quem compra (lote 654, Araçatuba: R$ 23,84 e
  R$ 78,37 = emolumento + R$ 0,48, margem 0% do plano ao custo). Cotação a frio custa ~1,6 s por
  cartório e serviço, então a tela só lê cache (`CotacaoRiDigital::jaCotado`/`cartoriosEmCache`) e o
  `CotarMatriculasPreviaJob` aquece na fila — disparado ao fechar o lote e, de reserva, pela tela.
  Sem cotação: "calculando o preço deste cartório"; cartório não identificado: "preço conforme o
  cartório" — nunca número inventado. 🔴 O dono vem do LOTE (a tela carrega o alvo sem `user_id`).
  Testes: `tests/Feature/Advocacia/PesquisaPreviaAtalhoCotacaoTest.php` (6) +
  `tests/Unit/Patrimonio/CartorioDaPreviaTest.php` (15).
- [x] **2026-09-13 — BCB: o caminho até o valor.** O lote 628 foi o primeiro positivo da base e o
  cliente pediu o valor. Apurado (R$ 0, manual do BCB + código do SVR): a consulta pública só diz se
  existe; valor, banco, tipo e contato ficam no SVR logado, que só o titular abre, e o BCB veda
  terceiros (sigilo bancário). O card positivo ganhou o bloco "Quanto é e em qual banco": mensagem
  pronta ao titular (endereço para DIGITAR, sem link, e "não precisa me passar senha") e o anexo da
  tela que ele salvar — upload de Meus Arquivos, na cota, até 5 telas por resultado, sem cobrança.
  `App\Services\Consultas\ValoresReceber\TelaSvr` + `ConsultaTelaSvrController`
  (`app.consulta.svr-tela.enviar`/`.baixar`). 8 testes em `tests/Feature/Consultas/TelaSvrTest.php`.
  **Falta:** ler valor/banco/tipo da tela anexada — sem amostra real do SVR logado ainda.
  **Mesmo dia, parte 2a:** com a tela anexada, quem anexou copia dela banco, valor, tipo e contato
  (`svr_valores[]`, lista FECHADA dos 8 tipos do item 13 do manual do BCB) e o card mostra a tabela
  com total e o nome de quem digitou. Valor sem tela é recusado — é dela que o número vem. O card
  também diz ao usuário final por que ninguém busca o valor no lugar do titular (acesso pessoal,
  sigilo bancário). Rotas `app.consulta.svr-valores.registrar`/`.remover`; 12 testes no total.
  **Parte 2b (depende da amostra):** ler o PDF anexado e PRÉ-PREENCHER este formulário.
  **Mesmo dia, card ENXUTO** (o dono do produto olhou na conta da cliente e rejeitou: "a mensagem tá
  gigante e precisa exportar um PDF"): uma frase ("O valor não vem na consulta… é sigilo bancário"),
  botão que copia mensagem de 2 linhas (<260 caracteres, sem caixa na tela), formulário recolhido e
  **anexo opcional** — valor entra sem print. Reconferido no bundle do SVR: a consulta pública
  devolve só `temValorAReceber`; descobrir o valor sem o gov.br do titular não existe.
  Terceira passada no mesmo dia (celular "carregado"): o parágrafo da origem ("Você precisa ter Conta
  gov.br…", 8 linhas em itálico no celular) sai do card quando há o bloco do SVR — segue no
  comprovante —, texto em duas frases, botões de largura total no celular e mensagem ao titular em
  linguagem simples ("Consta no Banco Central que você tem dinheiro a receber…").

- [x] **2026-09-05 — Legibilidade do dossiê e acervo:** apoio em 14 px, dados em 16 px, campos
  com rótulos e valores separados, ações com mais espaço e tabela mobile empilhada; build,
  67 testes/421 asserções e Pint aprovados. Acervo conferido em seis larguras e claro/escuro,
  com filtros e acordeões funcionais. Últimos ajustes do link da ficha e select de UF no dossiê
  ainda pedem reinspeção visual. Expansão global no [handoff do design system](../../plataforma/design-system/handoff-legibilidade-2026-09-05.md).

- **2026-09-05 — O selo `Breve` passou a acompanhar o acesso real ao acervo.** Em janela fechada,
  o admin que já abre `/app/bens` não recebe mais um rótulo contraditório na sidebar; usuários que
  ainda recebem a vitrine continuam vendo o selo. A abertura pública e o gate do dossiê não foram
  alterados.

- **2026-08-31 — Valor de Referência de SP também entrou, e o SQL veio de um edital de leilão.**
  A fonte exigia o `sql` do imóvel e nunca tivera um número real para provar — o SQL é dado do
  IMÓVEL, e quem o tem é o dono. Editais de praça publicam "Contribuinte: 000.000.0000-0", que é o
  SQL com máscara: dois números, R$ 0,40, `200` no segundo (R ELOI EPPINGER 314, **R$ 231.313,00**).
  O primeiro devolveu `612` *"cadastro inexistente em 31/08/2026"* — que não é "imóvel sem valor",
  é SQL extinto/renumerado; a origem consulta o cadastro vigente na `data_consulta`. Liberada, com
  consulta real no histórico do user 1 (lote 474). O card também mostrava só o endereço: `sql` e
  `valor_referencia` não tinham linha no presenter — mesmo defeito do CCIR, corrigido junto.

  **Continuam fechadas:** `onr_mapa_registro` (CAR) e `nirf_imovel` (NIRF/CIB). O identificador não
  sai de fonte nossa e a busca pública bateu em muro — `registrorural.com.br` responde 403 e o
  `dadosabertos.ibama.gov.br` bloqueia IP de datacenter. Vem do cliente (recibo do SICAR, carnê do
  ITR) ou de uma rodada com proxy BR.

- **2026-08-31 — O CCIR tinha preço, grupo e requisito. Não tinha porta.** `sncr_ccir` estava na
  vitrine desde sempre exigindo `codigo_imovel` + `uf_sede` + `municipio_sede`, e **nenhuma tela
  sabia de onde tirar o primeiro**: o código do imóvel no SNCR não é o `codigo_parcela` do SIGEF nem
  a matrícula. Ele vem de `area_georreferenciada.codigo_imovel`, que o `sigef_detalhes_parcela` já
  devolvia e o `PatrimonioService::deSigefDetalhe()` **descartava** — usava-o só como fallback do
  `identificador` e não gravava em `detalhes`. Resultado: consulta paga trazia o dado, o banco não
  guardava, e a fonte seguinte ficava inalcançável para sempre.

  Fechado o encadeamento **descoberta → detalhe → CCIR**: o detalhe grava `codigo_imovel`, e
  `OfertasPatrimonio` ganha a oferta *"CCIR — o cadastro do imóvel no INCRA"*, que aparece **só**
  quando o bem já tem o código (`exige_detalhe`) e **só** quando a fonte está vendável
  (`exige_disponivel` — as ofertas antigas ficam visíveis em manutenção porque o painel de destino
  explica; esta levaria a um card sem checkbox). Como `OfertasPatrimonio` é fonte única, a oferta
  nasce nas duas telas de uma vez: dossiê `/app/bens/{alvo}` e canvas `/app/investigacao`.

  🔴 **`municipio_sede` não viaja no prefill, e a ausência é a decisão.** O município guardado no bem
  é o do **cartório** (`registro.municipio_uf`), e o CCIR quer o da **sede do imóvel** — a comarca do
  registro nem sempre é o município da fazenda. Preenchido por dedução, entregaria valor errado com
  cara de conferido, e o `606` da InfoSimples é FATURADO. Vão só `codigo_imovel` e `uf_sede` (a UF do
  cartório é a do imóvel: o registro corre na circunscrição onde ele está); o município fica em
  branco, com ressalva escrita na própria oferta. `ConsultaController` passou a aceitar os dois no
  prefill por GET — o POST já os validava.

  Testes: 3 casos em `BuscaDeBensTest` (persistência do código, prefill com UF e sem município,
  gate do detalhe ausente e gate da fonte em manutenção). Suítes `Advocacia` + `Investigacao`
  verdes, salvo 3 vermelhos **anteriores e alheios** a esta mudança (`EsferaFonteTest` e
  `GruposImoveisTest` cobram `sigef_detalhes_parcela`, reposto no grupo rural em 2026-08-30 sem
  atualizar os dois; `ParametrosNoResultadoTest` cai na view do lote, que está modificada no working
  tree por outra frente).

  **Fechado no mesmo dia:** 12 chamadas pagas (R$ 3,40) provaram o `200` e a fonte foi liberada —
  ver a entrada de 2026-08-31 no [ledger de smokes](../../provedores/infosimples/smokes.md). Três
  descobertas que mudaram o código: (1) `natureza_juridica` é obrigatório e é a **natureza jurídica
  da RFB**, não "PF ou PJ" — vem da ficha cadastral gratuita, nunca do usuário; (2) o `608`
  *"dados divergentes"* confirmou que `municipio_sede` é o do IMÓVEL e não o do cartório, que é
  exatamente por isso que o prefill o deixa em branco; (3) o card saía com duas linhas porque o
  normalizador aninhava tudo — o presenter lê `dados.<campo>` escalar. Consulta real gravada no
  histórico do user 1 (lote 459).

- **2026-08-30 — O CNPJ deixou de ser um número, e a carga morreu 39,7 milhões de contatos
  adiante.** Corrigido o escape do CSV (abaixo), a carga andou por 5 shards e parou no
  `Estabelecimentos5.zip` com a MESMA mensagem de sempre —
  `"Linha de Estabelecimentos sem CNPJ completo válido."` — só que desta vez a origem estava certa
  e nós é que estávamos velhos. Pela **IN RFB 2.229/2024**, em vigor desde julho de 2026, a **raiz
  (8) e a ordem (4) do CNPJ aceitam LETRAS**; apenas os dois dígitos verificadores seguem
  numéricos. O dump 2026-08 já traz esses registros — o primeiro é uma agência do Banco do Brasil
  aberta em 31/07/2026, `"00000000";"E08G";"12"`. O parser montava o documento com
  `preg_replace('/\D/')`: a ordem `E08G` virava `08`, o CNPJ saía com **12 caracteres** e a
  exceção abortava a carga inteira. **1 registro em 4.753.435** derrubou 39,7 milhões de contatos
  já importados.

  Corrigido para `preg_replace('/[^0-9A-Z]/')` + `strtoupper`. A coluna é `char(14)`, então o
  alfanumérico cabe **sem migration**. O `strtoupper` não é cosmético: a origem publica em
  maiúscula, e o dia que publicar minúscula o mesmo documento viraria **duas chaves distintas** no
  índice único. Testes: `ImportadorEstabelecimentosTest` com o registro real do BB, a normalização
  de caixa e o guard de 14 caracteres — 9 casos, verdes.

  **O leitor tinha o mesmo buraco, e ele era pior.** Corrigir só o importador deixaria a feature
  meio consertada: `ContatoEstabelecimento::buscarMuitos` normalizava o CNPJ com `Cnpj::digitos`
  antes do `whereIn` — a ordem `E08G` virava `08`, o documento caía para 12 caracteres, o
  `Cnpj::valido` seguinte reprovava e o CNPJ **sumia da query**. Contato nunca encontrado, sem erro
  nenhum. Escrita e leitura são o mesmo bug visto dos dois lados.

  `App\Support\Cnpj` virou alfanumérico junto: `normalizar()` (`[0-9A-Z]` + `strtoupper`) é a nova
  chave canônica, e `valido()`, `matriz()`, `daRaiz()`, `ehFilial()` e `formatar()` passam por ela.
  🔴 **`digitos()` continua numérico DE PROPÓSITO** — `Documento::ehCpf()` classifica CPF × CNPJ por
  `strlen(Cnpj::digitos($doc))`, então preservar letras ali faria `"CPF 123.456.789-01"` medir 14
  caracteres e um CPF virar CNPJ. Os dois helpers convivem, e o docblock diz qual é qual.

  O DV alfanumérico não foi deduzido: cada posição entra na soma pelo **código ASCII menos 48**
  (`'0'`→0 … `'9'`→9, `'A'`→17 … `'Z'`→42), pesos inalterados. Provado contra o registro real do
  dump — `00000000E08G` devolve `12`, que é o DV que a Receita publica. E como `ord($c) - 48` é
  idêntico a `(int) $c` no intervalo `0-9`, **nenhum CNPJ numérico muda de DV**: a troca é
  retrocompatível por construção. `valido()` também passou a rejeitar sequência repetida de LETRA
  (o guard era `/^(\d)\1{13}$/`), e quem chama com o documento embutido em texto
  (`Cnpj::valido('CNPJ 11.222.333/0001-81')`) continua valendo pelo caminho numérico.
  Testes: `tests/Unit/Support/CnpjTest.php`, 12 casos; suíte `tests/Unit` inteira + os testes de
  `CnpjMascaradoResolver`/`PersistenciaCnpj`/`PerfilCnpjUnificado` verdes (1.403 passando).

  **Carga 8 fechada em 2026-08-30, com os dois fixes juntos: 59.512.427 contatos**, 10 arquivos,
  5.088 MB, 3.096s. A view `estabelecimentos_contatos` foi publicada e
  `ContatoEstabelecimento::disponivel()` virou `true` — é a primeira carga de contatos a chegar ao
  fim desde 24/08. Prova ponta a ponta no dado real, não em fixture: o `00000000E08G12` está na
  tabela com telefone e e-mail (`6134939525` / `age1606@bb.com.br`) e o
  `buscarMuitos(['00000000E08G12'])` o **encontra**. O registro que derrubou duas cargas agora entra
  pela escrita e sai pela leitura.

  ⚠️ **A plataforma ainda NÃO é alfanumérica ponta a ponta.** Sobram **~300
  `preg_replace('/\D/')` inline** em `app/` que arrancam as letras antes de o documento chegar ao
  helper: um cliente que digite um CNPJ com letra é mangled na porta, não no helper. Migrar
  chamador por chamador para `Cnpj::normalizar()` — começando pelas portas de entrada — é task
  própria, registrada em `docs/backlog.md`.

- **2026-08-30 — A carga de contatos da RFB voltou: uma barra invertida derrubava 60 milhões de
  linhas.** `rfb:estabelecimentos-sync` falhou duas vezes em 24/08 (cargas 5 e 6) com
  `"Linha de Estabelecimentos com menos de 28 campos — layout mudou?"` e
  `"...sem CNPJ completo válido"`. **O layout NÃO mudou** — as duas mensagens acusavam a origem por
  um defeito nosso. O parser declarava `\` como caractere de escape do CSV
  (`str_getcsv($linha, ';', '"', '\\')`), e um endereço real do dump —
  `"RUA MARTACENIA\"`, CNPJ 01737294/0003 em Águas Claras/BA — tem a barra colada na aspa de
  FECHAMENTO. A barra escapa a aspa, o campo não fecha, engole o delimitador seguinte e funde dois
  campos: 30 viram 29, **todos os índices posteriores andam** (o e-mail do campo 27 vira o 26) e,
  quando a contagem cai abaixo de 28, a exceção aborta a carga inteira. Medido no
  `Estabelecimentos1.zip` de 2026-08: **4 linhas em 1.337.789, uma delas fatal** — 0,0003% de
  veneno para 100% de prejuízo.

  O CSV da RFB não usa escape nenhum: aspa literal vem DUPLICADA (`""`), padrão RFC 4180 que o
  `str_getcsv` já trata sozinho. Declarar um escape só criava sequências venenosas que a origem
  nunca quis emitir. Corrigido para `''` nos **três** pontos — e o terceiro é o que assusta:
  🔴 **`ImportadorSocios` tinha o mesmo defeito e nunca falhou.** O caminho rápido dele desvia toda
  linha com `\` para o `str_getcsv`, e lá não existe guard de contagem de campos: a linha entrava
  com nome e documento TROCADOS, calada, dentro dos 27,9 milhões de `socios_c4`. Falha barulhenta
  custa uma carga; falha silenciosa custa uma diligência.

  Dois bloqueios operacionais junto: o piso de disco dos contatos era **18 GB sem conta nenhuma**
  (a carga nem começava num disco com 13 GB livres) — refeito para 12 GB com a conta medida no
  próprio `config/rfb.php`; e a tabela `estabelecimentos_contatos_c6` da carga falha ocupava
  **3,3 GB com 42,5 M linhas incompletas**, nunca publicada (a view `estabelecimentos_contatos` não
  chegou a existir), removida antes de recarregar. Testes: 3 casos novos em
  `ImportadorEstabelecimentosTest`, um deles com a linha real do dump — e o teste da aspa duplicada
  existe para a correção de um defeito não criar outro.

- **2026-08-30 — O campo "Cartório (nº do RI)" deixou de ser adivinhação:** era o ÚLTIMO dos quatro
  campos do imóvel sem lista. A UF é select, o município ganhou painel próprio depois do lote 302
  ("Taquatiringa"), e o cartório seguia sendo um inteiro de 1 a 999 digitado no escuro. 🔴 A
  diferença é que errar o cartório **não devolve erro** — devolve a matrícula de OUTRO cartório,
  entregue e cobrada com emolumento que não estorna. Agora `CotacaoRiDigital::cartorios()` lê o
  `ddlCartorio` do portal do ONR (3 postbacks, sem `btnConsultar`, sem custo), extrai o ordinal com
  o mesmo regex do `opcaoCartorio()` e cacheia por (UF, município, serviço); o endpoint
  `GET /app/consulta/nova/fontes/cartorios-cartorio` serve as duas telas (vitrine e drawer do
  canvas) como `<datalist>` com `value` = ordinal e rótulo = texto do ONR. **Não é fonte nova e não
  cobra nada:** o `docs/provedores/infosimples/README.md` §4.9 já tinha vetado a
  `cnj/serventias-extrajud-lista` para este fim em 2026-08-15 (R$ 0,20/chamada, devolve `cns` +
  texto em vez do ordinal, grafia de `municipio` como incógnita paga) e prescrito exatamente este
  caminho — o que faltava era construí-lo. O campo continua **digitável**: cobertura não medida e
  portal mudo devolvem lista vazia, e travar a venda por falta de autocomplete seria pior que a
  adivinhação que ele substitui. Quem impede a compra sem cotação segue sendo o servidor.

- **2026-08-30 — `sigef_detalhes_parcela` saiu da manutenção e passou a vender:** estava pronta,
  provada em smoke pago desde 2026-08-15 e mesmo assim `pronta()` devolvia `false`. Faltavam duas
  coisas, nenhuma delas código de fonte: a chave em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` e a
  presença no grupo `imoveis_rural` de `advocacia.grupos`. 🔴 **As duas eram necessárias** — o gate
  de liberação só governa `pronta()`; quem governa o que a tela oferece é a lista do grupo, de onde
  sai `chavesDisponiveis()`, e é ela que `OfertasPatrimonio` consulta para marcar `disponivel`. Com
  a chave liberada e fora do grupo, o dossiê continuaria desenhando "Onde a fazenda está registrada"
  como botão morto. O grupo a tinha perdido em 2026-07-28 sob o argumento de que "o drill-down por
  código não abre nenhum caso de uso novo": o smoke de 15/08 desmentiu — a descoberta traz matrícula
  e CNS, **não traz município nem UF**, e sem os dois o `registradores/matric/pedido` não sai. O CNS
  também não resolve local (`Cartorio/dados/cartorios-onr.php` é rol nominal por município, sem
  CNS). Junto: `requisitos_alvo` ganhou `parcela_codigo` (com rótulo, senão a validação mostra a
  chave crua), e o input de `campos-consulta.js` subiu de `maxLength: 36` para **60** — o POST
  aceita `max:60` e corta por CHARSET, então 36 truncava em silêncio um código que o backend
  aceitaria, e código truncado não dá erro de tela: dá `606` pago.


- **2026-08-26 — A faixa cinza inteira abre e fecha o alvo:** o clique valia só no bloco do nome e
  a metade direita da faixa era área morta. Agora o `click` é da faixa (`bensCliqueNaFaixa`), que
  devolve o evento a quem tem destino próprio — `a`, `button`, campo — inclusive ao `<button>` da
  identidade, senão o mesmo clique alternaria duas vezes e a faixa nunca abriria. Seleção de texto
  também sai: arrastar sobre o CPF para copiar terminava em `click` e fechava o acordeão no meio da
  cópia. O `<button>` continua existindo por baixo — é ele o controle de teclado e o dono do
  `aria-expanded`; a faixa é só a área de mouse. Fundo e hover saíram do `style` inline para a
  classe (inline venceria a regra de `:hover`), e o hover é `#e8eaed` e não `gray-200`: com #e5e7eb
  o bloco de iniciais sumia justo sob o ponteiro.

- **2026-08-26 — A faixa do alvo virou GRADE de colunas fixas:** era `flex` com `margin-left:auto`
  empurrando tudo para a direita, e por isso nada se alinhava entre as linhas — o selo "18 possíveis
  imóveis" deslocava a contagem, "Relatório da busca" (18 caracteres) e "Buscar imóveis" (14)
  começavam em x diferentes, e cada linha nascia com um recorte próprio conforme o texto que caiu
  nela. Agora cada papel tem trilho declarado (identidade elástica · selo · contagem · evidência ·
  dossiê) e **cada célula fixa o seu `grid-column`** — sem isso o auto-placement puxava a contagem
  para a coluna do selo ausente e a linha inteira andava uma casa. Os controles ocupam 100% da
  coluna, então as duas bordas de cada botão batem entre as linhas.
  Três faixas: ≥1280 folgado · 1150–1279 apertado · <1150 vira `flex-wrap` (identidade sangrando na
  linha inteira, selos e ações descendo juntos). ⚠️ Os cortes são calculados para o pior caso
  (sidebar expandida, 256px) e a conta da coluna elástica precisa descontar os ~74px de seta +
  iniciais + vãos — esquecê-los fez a primeira versão cortar "MARCOS C…" em 1024px com os selos
  folgados ao lado.
  🔴 **Lupa sobre o texto no filtro:** `.auth-ui .auth-control` declara `padding-left: 1rem` com dois
  seletores de classe e vence a utility `pl-8` de um só — o placeholder começava debaixo do ícone.
  Corrigido com `padding-left` inline (único nível acima do bloco canônico sem reescrevê-lo para
  todas as telas). O mesmo bloco força `font-size: .875rem`, então o campo nunca foi `text-[12px]`:
  o placeholder saía cortado em 16rem e o campo passou a `sm:w-72`.

- **2026-08-26 — Todo alvo do acervo ganhou botão no slot do relatório:** "Relatório da busca" só
  existe para quem já rodou a Pesquisa Nacional de Bens, e nos outros a coluna sumia — quem nunca
  procurou imóvel urbano não tinha, do índice, caminho nenhum até a única porta que acha imóvel por
  CPF/CNPJ. O slot agora tem sempre um controle: relatório · "Relatório em emissão" (busca já paga,
  PDF em produção — oferecer busca aqui revenderia o que está rodando) · "Buscar imóveis".
  🔴 **O atalho aponta para `#bensAmpliar` no dossiê, NÃO para `/app/consultas?fonte=pesquisa_previa_bens`.**
  Link direto abre o checkout já na etapa 3 (escopo territorial não trava etapa — só
  `requisitosAlvo` trava) e o Executar de lá é recusado sem cobrar por falta de UF: botão que não
  executa é pior que botão ausente. Mandar a UF resolveria e é justamente o proibido — a prévia
  cobra por estado, o emolumento varia 16x e o imóvel pode estar fora do estado onde a pessoa mora;
  ONR não estorna. Atalho para `?kit=busca-de-bens` também está fora: revenderia as fontes já
  pagas, o defeito nº 1 que matou o botão único de kit em 2026-08-25. O painel do dossiê é a fonte
  única do preço por UF e do que sobrou por comprar.

- **2026-08-26 — O acervo virou acordeão por alvo:** os 4 alvos ficavam todos abertos, cabeçalho e
  linhas os dois brancos e na mesma margem — com 27 achados na tela não havia como saber se a linha
  seguinte era mais um bem daquele alvo ou já o próximo. Adotado o desenho que resolveu isto no
  acervo de processos (`processos/_grupos-clientes`): faixa cinza `#f3f4f6` com seta, iniciais e
  selos; corpo recuado com trilho vertical; tabela branca dentro. As duas regras antigas seguem de
  pé — a linha do bem continua LINHA (card não compara 19 matrículas do mesmo RI) e nada sai do
  HTML (linha além da prévia e alvo fechado só ficam ocultos, então filtro, Ctrl+F e os testes
  enxergam tudo). As iniciais viraram `App\Support\Iniciais`, consumidas pelas duas telas — a
  sutileza de que nome de UMA palavra rende DUAS letras não sobrevive a uma segunda cópia.

- **2026-08-25 — O dossiê passou a mostrar TUDO que a fonte trouxe:** o `detalhes` (jsonb) só
  chegava à tela pelo bloco registral. A participação societária gravava 20 campos por empresa e a
  linha imprimia razão social, cargo e CNPJ — capital, situação cadastral, CNAE, endereço e o
  quadro societário da empresa ficavam no banco. Duas correções: a projeção
  (`deParticipacaoSocietaria`) parou de descartar `socios`, `simples_nacional`, `mei`,
  `matriz_filial` e `data_situacao_cadastral`, e a blade ganhou a grade rótulo/valor alimentada por
  `App\Support\DetalhesBem` — genérica de propósito (chave nova nasce visível), com a mesma
  fatoração por grupo das outras colunas. O card ganhou **três pesos** (selo colorido da situação
  cadastral · destaque para capital/sócios/entrada · grade para o resto), quadro societário em chip
  por pessoa com o próprio alvo marcado, e campo largo em bloco fora da grade. Ver §6.13.

- **2026-08-25 — O dossiê parou de repetir tudo 18 vezes:** o mesmo problema do acervo, um nível
  abaixo. Cada linha imprimia cartório, CNS, fonte, data, dois selos, a frase inteira da ressalva
  de vínculo e os dois preços — e ainda repetia matrícula + cartório DENTRO da linha, no bloco
  registral, que era cópia literal da descrição logo acima. Com as 18 matrículas da Lúcia (todas
  do MESMO cartório de Dourados, mesma fonte, mesma data), o único dado que variava na tela era o
  número da matrícula, e ele vinha depois de ~4.000px de rolagem. Agora **campo idêntico em todas
  as linhas sobe para o cabeçalho do grupo** (`$comum()` na blade): a página inteira passou a caber
  em ~1.500px, com o mesmo conteúdo. O bloco registral só imprime o que ainda não foi dito — na
  prática, a **situação** do registro, que é o que a chamada paga compra. Documento em mãos virou
  chip inline (era card de 90px por linha). Ordem dentro do grupo virou natural: `Matrícula 9732`
  antes de `Matrícula 10142`, em vez da ordem de inserção.
  🔴 **"Fonte não contratada" saiu do alarme amarelo** e virou faixa neutra com o preço do kit ao
  lado: o dossiê da Lúcia abria "Esta busca não trouxe tudo" acusando SPU, SIGEF, INPI e BCB de
  não responder — nenhuma delas foi comprada, e a última busca dela foi a societária. Falha da
  origem é defeito; fonte fora do escopo é escopo. **Exceção que continua no amarelo: dossiê SEM
  bem** — ali "nenhum bem localizado" + fontes não consultadas é justamente a leitura que o produto
  não pode permitir. Separação por `PatrimonioService::MOTIVO_FORA_DA_BUSCA` (const, não literal na
  blade) → `fora_da_busca` no controller. Testes: `BuscaDeBensTest` 41 verdes, com caso novo para a
  faixa neutra; a asserção de `Visualizar a matrícula` (vermelha desde antes, rótulo que nunca
  existiu na tela) passou a cobrar o rótulo real do `OfertasPatrimonio`.

- **2026-08-25 — Ordem = vínculo conhecido primeiro, "a confirmar" por último:** com prévia de 5
  linhas, ordem virou decisão de produto — quem cai em 15º só existe depois de um clique.
  🔴 Ordenar por `confianca` NÃO resolve: a participação societária e a matrícula da Pesquisa
  Prévia são as duas `INDICIO`, então as 18 matrículas a confirmar da Lúcia empurravam a **única
  sociedade dela** para o fim, visível só ao expandir. O 1º critério passou a ser o eixo que a tela
  de fato afirma na coluna Vínculo: **conhecido** (`Sócio`, `Proprietário`, `Ocupante`, `Detentor`,
  `Titular`…) antes de **a confirmar** (prévia ONR em indício, ou vínculo `INDETERMINADO`). Depois
  vêm confiança (CONFIRMADO > cadastro oficial > indício > autodeclarado), **documento registral em
  mãos** (PDF já pago, abre na hora) e por fim tipo/número da matrícula, só para a lista não dançar
  entre loads. Efeito no render: a sociedade DEVECCHI & CAMPOS subiu para 1ª e a 62089 — única com
  visualização comprada — de 18ª para 2ª, ambas dentro da prévia.

- **2026-08-25 — Prévia de 5 linhas por alvo:** tabela inteira ainda estourava a tela quando um
  alvo tinha dezenas de matrículas (19 da Lúcia empurravam os outros dois alvos para baixo da
  dobra). Cada `<tbody>` agora abre com **5 linhas** e uma faixa clicável de largura total no fim
  do grupo — `Ver os outros 14 achados` ⌄ / `Mostrar só os 5 primeiros` ⌃, com `aria-expanded`.
  🔴 O que passou da prévia **continua no HTML**, escondido por `style="display: none"`: assim o
  filtro, o Ctrl+F do browser e o `assertSee` dos testes seguem enxergando todo achado pago.
  `bensFiltrar()` virou o ponto único de visibilidade e **o filtro vence a prévia** — buscar
  `45723` mostra a linha mesmo ela sendo a 11ª do grupo, e a faixa some enquanto há filtro ativo
  (não há o que expandir: tudo que casou já está na tela). Conferido em headless nos 4 estados:
  fechado, expandido, filtro textual e filtro por tipo.

- **2026-08-25 — O acervo virou TABELA, sem KPI:** `/app/bens` renderizava um card por bem numa
  grade de 3 colunas. Com a busca urbana devolvendo uma matrícula por linha do MESMO cartório, os
  19 achados da Lúcia viravam 19 caixas repetindo o nome do RI e a mesma frase de ressalva —
  rolagem longa e nenhuma comparação possível. Agora é uma tabela densa (padrão DANFE, `tabela-cards`
  no mobile): `<tbody>` por alvo com o cabeçalho do alvo (documento, achados, chip de "possíveis
  imóveis", relatório e dossiê) e uma linha por bem em 5 colunas — Bem · Onde está registrado ·
  Vínculo · Evidência · Documento. Os dois ladrilhos de KPI ("Bens localizados", "Alvos com achados")
  **saíram**: a contagem virou badge do cabeçalho do bloco. A ressalva de titularidade, que se repetia
  em cada card, virou uma linha "Como ler" no rodapé + `title` por célula. Bens do alvo passam a sair
  ordenados por força da evidência (matrícula confirmada antes de indício) e depois por número de
  matrícula. Filtro ganhou seletor de tipo além da busca textual; grupo sem linha visível some
  inteiro. Teste: `BuscaDeBensTest` — a asserção de `Documentos em mãos` no índice virou asserção do
  documento em si (o rótulo é do dossiê, onde o documento tem bloco próprio).
- **2026-08-23 — Acervo e cadeia urbana:** `/app/bens` virou o acervo **Patrimônio localizado**;
  busca e expansão permanecem em Investigação. A tela lista cada bem, participação e matrícula — o
  lote 353 agora expõe os **18 possíveis imóveis** da Lúcia — e liga ao imóvel os PDFs já comprados
  de visualização ou inteiro teor, com abrir/baixar no próprio card. Corrigida a cadeia Pesquisa
  Nacional de Bens (indício) → documento registral (prova); backfill idempotente projetou os 19
  achados ONR antigos e a tabela derivada passou a 30 linhas. Teste: `BuscaDeBensTest`, 40 verdes.
- **2026-10-02 — Prévia passou a EXIGIR a UF do alvo** (`advocacia.requisitos_alvo.pesquisa_previa_bens = ['uf']`).
  Era só escopo: alvo CPF sem UF no cadastro travava em "Complete os dados para confirmar o valor"
  sem campo visível (card recolhido, sem `*`) — caso da Lúcia. Agora o card abre com "UF *". PJ
  segue preenchido pela sede. Teste em `CatalogoFontesAvulsasTest`.
