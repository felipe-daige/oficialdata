---
status: em-andamento
atualizado: 2026-12-18
owner: Claude
tags: [provedor, directdata, contrato, openapi]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# Direct Data — contrato e veredito por API

> **Levantado em 2026-08-14** do ambiente de homologação, direto do OpenAPI. Documento da feature
> **Busca de Bens** — estado da feature em [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md), desenho em
> [`../../produtos/busca-de-bens/`](../../produtos/busca-de-bens/README.md), estado vivo em [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md).
>
> **Por que existe:** o cardápio comercial
> ([`catalogo.md`](catalogo.md))
> tem nome, descrição e **preço**, mas **zero campo de resposta** — todo "Exemplo" dele é imagem.
> Sem contrato não dá para responder a única pergunta que importa: *essas APIs fecham as lacunas do
> §5 do estado-atual?* Aqui responde, campo a campo.
>
> Divisão de papéis igual à da InfoSimples: catálogo = onde achar e quanto custa · contrato = o que
> volta. Não criar doc paralelo.

---

## 0. Como refazer o levantamento

A página de docs é SPA — `curl` nela devolve só o shell HTML, sem conteúdo. O spec real está em
outro caminho:

```bash
# página citada pelo Felipe: https://apiv3.directd.com.br/scalar/v1
curl -s https://apiv3.directd.com.br/swagger/v3-scalar/swagger.json -o dd.json
```

`openapi 3.0.4` · `APIs REST da Direct Data` · versão `v3` · **146 endpoints** · **721 schemas**.
O spec **não declara `servers`** — a base URL sai do host da doc.

---

## 1. Como falar com a API

| Item | Valor |
|---|---|
| Base URL | `https://apiv3.directd.com.br` |
| Verbo | **`GET` nos 146 endpoints** |
| Auth | `securityScheme` **`TOKEN`**, `type: apiKey`, **`in: query`** |
| Formatação | CPF/CNPJ/PLACA aceitos **com ou sem** máscara |
| Cardinalidade | "Informe apenas um único documento por requisição" |

🔴 **O token vai na query string.** Cai em log de acesso, histórico de proxy e qualquer APM que
registre URL. O `DirectDataProvider` precisa **redigir o parâmetro `TOKEN` antes de logar** a URL.
O `InfoSimplesProvider` não tem esse problema porque lá o token vai no corpo do POST.

---

## 2. Envelope de resposta

Uniforme nos 146 endpoints: `{ metaDados, retorno }`.

```
metaDados: consultaNome · consultaUid · chave · usuario · mensagem · ip · resultadoId ·
           resultado · apiVersao · enviarCallback · gerarComprovante · urlComprovante ·
           assincrono · data · tempoExecucaoMs
retorno:   payload específico da consulta
```

Equivalência com o que a camada de consultas já entende:

| Direct Data | InfoSimples | Uso no OficialData |
|---|---|---|
| `metaDados.resultadoId` / `.resultado` | `code` / `code_message` | classificação de estado e estorno |
| `metaDados.mensagem` | `errors[]` | mensagem preservada ao usuário |
| `metaDados.urlComprovante` | `site_receipts[]` | comprovante — **ver §5** |
| `metaDados.consultaUid` | — | idempotência e resgate de assíncrono |
| `metaDados.tempoExecucaoMs` | — | alimenta `timeout_por_slug` |

⚠️ `urlComprovante` é **URL**, não binário. Vale a regra que já queimou 77 comprovantes: baixar na
hora via `ComprovanteArquivador` ([[project-comprovantes-expiram]]).

---

## 3. Taxonomia de resposta

Dez códigos HTTP, iguais em todos os endpoints. Descrições **verbatim** do spec:

| HTTP | Significado (spec) | Estado OficialData |
|---|---|---|
| `200` | Sucesso: retorna um JSON com os dados da consulta | consultada |
| `201` | a requisição async foi criada com sucesso e está em processamento | pendente |
| `202` | Em Processamento: a requisição async ainda está em processamento | pendente |
| `400` | a requisição está incorreta ou os parâmetros são inválidos | erro de entrada |
| `401` | o usuário não forneceu as credenciais corretas | falha de config |
| `403` | **se negou a autorizá-la por conta de saldo indisponível** | **saldo do provedor** |
| `404` | o servidor não encontrou uma representação atual do recurso | nada consta / sem registro |
| `408` | o servidor não conseguiu retornar a requisição no prazo | timeout |
| `500` | Falha ao Realizar Consulta | erro do provedor |
| `503` | **Consulta em Manutenção** | **INDISPONIVEL** |

Dois ganhos sobre a InfoSimples:

- **`503` é manutenção declarada pela origem.** Hoje isso é gate por env
  (`CONSULTAS_FONTES_PAUSADAS`, `CONSULTA_CEAT_TRTS_INDISPONIVEIS`) porque a InfoSimples não avisa
  ([[project-saude-origem-infosimples]]). Aqui o breaker reage sozinho, sem deploy e sem env.
- **`403` é saldo do provedor, não do cliente.** Precisa de alerta operacional próprio: se o saldo
  da conta Direct Data zerar, **toda** fonte do provedor cai junto. Falha correlacionada — o breaker
  por fonte ([[project-saude-fontes-breaker]]) não pega isso.

🟡 **Única pergunta que o spec NÃO responde: quais códigos são billable.** Na InfoSimples,
`606/607/608/619/620` cobram ([[reference-infosimples-endpoints-doc]]). Aqui não há campo de custo no
envelope nem menção na doc. **Descobrir antes de ligar em produção** — `404` (nada consta) é o caso
crítico, porque é o retorno mais comum numa busca de bens. Se `404` cobra, a economia do produto
muda: alvo sem patrimônio passa a custar igual a alvo com patrimônio.

---

## 4. Assíncrono

`201` e `202` indicam consulta assíncrona. Resgate por `ConsultaUid`:

| Endpoint | Params |
|---|---|
| `GET /api/Historico` | `ConsultaUid`, `Extensao` |
| `GET /api/Historico/ObterRetornoConsultaAsync` | `ConsultaUid` |

`metaDados.enviarCallback` existe na **resposta**, mas **não há parâmetro de callback em nenhum dos
146 endpoints** — callback é configuração de conta, não da chamada. Sem webhook por requisição, o
`DirectDataProvider` precisa de **polling** por `consultaUid` para as que voltarem `201`/`202`.
Encaixa no worker atual (fila `database`), mas é job com re-agendamento, não chamada síncrona.

O padrão de pedido assíncrono já existe na feature — é o mesmo desenho do ONR descrito no
[`../../produtos/busca-de-bens/`](../../produtos/busca-de-bens/README.md) §5.2. Reusar, não inventar outro.

---

## 5. `GERARCOMPROVANTE` — 58 de 146

Parâmetro opcional que faz a API gerar o documento e devolver `metaDados.urlComprovante`.

🔴 **Nenhuma** das APIs candidatas à Busca de Bens aceita esse parâmetro:

```
sem comprovante: HistoricoVeiculosNacional · ConsultaVeicular · ConsultaVeicularEstadual ·
                 ConsultaVeicularFipe · ConsultaVeicularFrotasNacional ·
                 ProcessosJudiciais{Simplificada,Agrupada,Completa} · VinculosSocietarios ·
                 AML · PEPParentescos · Obito · BeneficiarioFinal · TribunalJustica ·
                 ReceitaPJParticipacaoSocietaria · VinculoEmpregaticio
```

27 endpoints trazem `🌐 Fornecedor Externo` na descrição, e a interseção com a lista acima é quase
total. **Confirma pelo contrato o que o folheto sugeria:** `Fornecedor Externo` = base revendida,
sem documento oficial, **não anexável em petição**.

Consequência de produto: essas fontes entram como **descoberta**, nunca como prova. `Bem.confianca`
precisa refletir isso, e o dossiê precisa exibir a diferença — senão entrega inferência com cara de
certidão, que é exatamente o defeito que a §3.1 do [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md) já corrigiu
uma vez no vocabulário.

A camada de prova existe **no mesmo fornecedor** e **tem** `GERARCOMPROVANTE`:
`TJCertidaoCivelCriminalFiscal` (`UF*`, `TIPO*`), `TribunalRegionalFederal`,
`TribunalRegionalTrabalho`, `TCUCertidaoNegativaProcesso`, `CertidaoNegativaDebitosImovelRural`.

**Cadeia:** descobre barato sem comprovante → emite certidão só onde achou. É a mesma regra de
encadeamento explícito do [`../../produtos/busca-de-bens/`](../../produtos/busca-de-bens/README.md) §5.3 — cada seta é clique do usuário com preço à
vista, nunca fan-out.

---

## 6. Veredito por API candidata

Campos **reais** do `retorno`, extraídos do spec.

### `GET /api/HistoricoVeiculosNacional` — `CPF` | `CNPJ` — R$ 1,80 — 🟡 fecha pela metade

> ✅ **IMPLEMENTADA em 2026-08-27** como `historico_veicular`
> (`HistoricoVeicularFonte`), gated em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`. Preço cheio R$ 4,90;
> escada por tier em `advocacia.precos_por_plano` (Corporativo R$ 3,00 · Escritório R$ 3,50 ·
> Equipe R$ 4,00). **Fora do kit `busca-de-bens`** — a R$ 1,80 de custo ela sozinha dobraria o kit
> de R$ 3,60, a mesma razão que mantém a Pesquisa Prévia fora. **Nada medido com dinheiro ainda.**
>
> 📌 **SMOKE PAGO FEITO em 2026-08-27** — lote 401 / resultado 1291, CPF real com 3 carros, R$ 1,80.
> Resposta `200`. Contrato REAL medido:
>
> ```
> documento "049.214.259-90" (MASCARADO) · proprietario · quantidadeVeiculos 3
> veiculos[]: placa "GED-6634" · chassi "95PBCK51DLB008306" · marcaModelo "CAOACHERY TIGGO 5X TXS"
>             · ano "2020"        ← municipio e uf NÃO vieram
> ```
>
> 🔴 **`ano` é o ANO DO VEÍCULO, e a leitura anterior estava ERRADA.** Vinha do rótulo "Ano de
> Competência" do painel do provedor. Os três carros do MESMO CPF voltaram **2020, 2016 e 2019** —
> datação de base seria o mesmo número nos três. Então: temos o ano do carro, e **não** temos a
> datação do snapshot. A base segue anual (a `Frotas` admite no cardápio), só não dá para saber de
> quando é o retrato — o que é pior, e é o que a especificidade "Base anual" da vitrine diz.
>
> ⚠️ **`municipio` e `uf` do spec podem não vir** — neste alvo, nos três veículos. O card não pode
> prometer localização; onde o carro está é pergunta da `ConsultaVeicularEstadual`.
>
> ✅ O comprovante NOSSO saiu (`comprovante_sintetico: true`): o `FonteSemComprovanteDaOrigem`
> fechou o ciclo numa fonte sem documento de origem.
>
> 🔴 **Dois defeitos de TELA que só a tela mostrou** (nenhum aparece em smoke, e os dois já estão
> corrigidos — é o argumento de [[project-fonte-dado-sem-veredito]] outra vez): o `CertidaoBadge`
> lia `status: "Positiva"` como pendência e carimbava **"Atenção"** em cima de uma consulta que
> ACHOU 3 carros (conserto: `SEM_VEREDITO`), e os quatro campos do registro não tinham rótulo no
> presenter, então a relação saía como **"Registro retornado pela fonte."** três vezes, sem a placa
> que o cliente pagou para ver (conserto: mapa `$rotulos`).
>
> **Pendência que sobrou:** "nada consta" volta `200` com `quantidadeVeiculos: 0` ou `404`? Este
> smoke só exercitou o caminho POSITIVO, e a pergunta do `404` billable segue aberta para as
> veiculares. Falta também a periodicidade da base por escrito.
>
> ⚠️ **O RENAVAM é mais barato e não está disponível.** A Consulta Online SENATRAN cobra R$ 1,47 na
> consulta **Detalhada** (Portaria SENATRAN 461/2025, faixa 1; só a Detalhada "qualifica
> individualmente" e traz proprietário — a Básica de R$ 0,83, por definição da própria Portaria,
> "não permite identificação individualizada"). O caminho é credenciamento na plataforma
> **Credencia** → peticionamento no **SEI do Ministério dos Transportes** sob a **Portaria SENATRAN
> 922/2022** → Termo de Autorização → contrato com Serpro + GCC → só então o certificado A1 é
> habilitado. **O A1 sozinho não abre nada.** E o catálogo público só documenta entrada por
> placa/chassi/Renavam: se o índice reverso por CPF é liberado a credenciado depende do escopo do
> Termo, e essa é a pergunta a fazer no peticionamento. Se sair, a troca de fornecedor mantendo a
> chave já tem receita — foi o que `protestos` fez em 2026-08-27.

```
documento · proprietario · quantidadeVeiculos
veiculos[]: placa · chassi · marcaModelo · ano · municipio · uf
```

✅ **Veículo por CPF em âmbito nacional existe e é vendável.** `placa` permite encadear para gravame
e valor.

❌ **Não tem `dataAquisicao`.** Sem data não há linha do tempo — não prova fraude à execução
(art. 792 CPC).
❌ **Não distingue proprietário atual de ex-proprietário.** O nome diz "Histórico", mas não há campo
de data nem de status. Sem isso `Bem.vinculo` não tem como ser resolvido e tudo cai em
`INDETERMINADO` — a invariante que `PatrimonioService` trava em teste.
❌ Sem flag de gravame: saber se o veículo presta custa +R$ 1,90 por placa.

**Pendência de smoke:** periodicidade da base. A irmã `Frotas` admite ser **anual**.

### ConsultaVeicular — nacional por PLACA

OpenAPI verificado em 18/12/2026. O [teste por placa](smokes.md#2026-12-18--consultas-por-placa) falhou também na estadual e na FIPE. Não interpretar falha como ausência de registro.

### `GET /api/ConsultaVeicularEstadual` — `PLACA` — R$ 1,90 — ✅ fecha

```
placa · chassi · renavam · situacao · municipio · uf · documento · tipoDocumento ·
nomeRazaoSocial · licenciamentoData · dataEmissaoCrv
veiculo{}:    28 campos técnicos (marca, modelo, ano, motor, chassi, eixos, cor, ...)
debitos{}:    situacao/valor de ipva · multa · licenciamento · dpvat · dersa · der ·
              detran · cetesb · renainf · municipais · policiaRodoviariaFederal
restricoes{}: financeira · furto · guincho · administrativa · judicial · tributaria ·
              renajud · ambiental
```

✅ `restricoes` vem **estruturado**, campo a campo — não é string livre. É o filtro de
penhorabilidade inteiro: `financeira` = alienação fiduciária (bem do banco, penhora inútil).

✅ **`restricoes.renajud`** diz se o veículo **já está bloqueado por outro credor**. Você descobre
que está atrás de alguém na fila **antes** de peticionar. Nenhuma fonte mapeada até aqui entrega isso.

**Pendência de smoke:** cobertura por UF. Se for parcial, vira gate por env no padrão
`CONSULTA_CND_MUNICIPAL_INDISPONIVEIS`.

### `GET /api/ConsultaVeicularFipe` — `PLACA` | `CHASSI` — R$ 3,98 — ✅ fecha

```
proprietario · documento · anoExercicio
veiculo{}: renavam · placa · uf · chassi · municipio · marca · modelo · ano* · ... · fipe{}
```

✅ Placa → proprietário + **valor de mercado FIPE**. Preenche `Bem.medida` e decide se o bem paga o
custo da penhora.

### `GET /api/ConsultaVeicularFrotasNacional` — `CPF` | `CNPJ` — R$ 4,55 — ❌ não usar

```
documentoConsultado · nomeProprietario · quantidadeVeiculos
veiculos[]: placa · marcaModelo · cor · anoFabricacao · anoModelo · uf · tipoVeiculo ·
            chassi · renavam · motor
```

Traz `renavam` e `motor` a mais que a de R$ 1,80 e custa **2,5×**. O cardápio declara base
**atualizada anualmente**. Também sem `dataAquisicao`. Fora.

### `GET /api/ProcessosJudiciaisSimplificada` — `CPF` | `CNPJ` — R$ 1,50 — ✅ fecha, melhor que o esperado

```
documentoConsultado · totalProcessos · observacoes
processos[]: numeroProcesso · tribunal · grau · classe · assuntoPrincipal · segmento ·
             status · valorAcao · dataAjuizamento
             partes[]: nomeCompleto · polo · tipo · documento · tipoPessoa
             ultimaMovimentacao{}: data · descricao
```

✅ **`partes[].polo`** distingue devedor **autor** (crédito penhorável, art. 855 CPC) de devedor
**réu** (passivo).
✅ **`valorAcao`** quantifica o crédito. Polo ativo + `valorAcao` = bem mensurável, entra no dossiê
como linha de patrimônio.
✅ `numeroProcesso` + `tribunal` permitem emitir a certidão oficial depois.

**Supera o DataJud por larga margem** — a API pública do CNJ não expõe partes, então não permite
busca por CPF. Torna desnecessário contratar Digesto/Judit.

### `GET /api/VinculosSocietarios` — `CPF` | `CNPJ` — R$ 1,84 — ✅ fecha · **IMPLEMENTADA 2026-08-15**

> `DirectDataProvider` + `FonteDirectDataBase` + `VinculosSocietariosFonte`, atrás de
> `CONSULTAS_DIRECTDATA_ATIVO` (default `false`) + `DIRECTDATA_TOKEN`.
>
> 🔴 **Nenhuma chamada real foi feita.** A conta não tem saldo, e com saldo zero **toda** chamada
> volta `403` — não dá nem para fazer um teste barato antes do depósito. Os testes usam payload
> sintético montado **a partir deste schema**, não inventado: é a diferença entre teste fiel e o
> defeito do SIGEF, onde campo fictício passava e o campo real quebrava.
>
> Decisões da implementação:
>
> - **`INDICIO`, não `REGISTRO_OFICIAL`** — base revendida (`Fornecedor Externo`), sem comprovante.
>   A prova da participação é a ficha da junta comercial. Equiparar agregador à JUCESP + a trava de
>   não-rebaixamento faria a mentira grudar.
> - **Grafo achatado com teto**: nível ≤ 2 e 50 itens, **dedup por documento** (a mesma empresa
>   aparece em ramos diferentes do grafo; sem dedup o dossiê infla o patrimônio).
> - **Vínculo `ativo === false` NÃO vira bem** — é ex-participação, não patrimônio de hoje. Segue
>   valendo como prova de fraude à execução, mas na trilha, não como linha de bem. Ausência do
>   campo (`null`) entra: omitir bem existente é pior.
> - **CPF no grafo é rede, não bem** — sócio do sócio interessa para IDPJ, não como patrimônio.
> - **Params em MAIÚSCULAS** (`CNPJ`/`CPF`) — é o nome no OpenAPI; minúsculo devolve `400`.
> - Presenter registrado nos 4 pontos (sigla `SOCIET`, bucket `dados`).

```
documentoConsultado · nomeEntidade
detalhesPessoaFisica{}:   pep · dataNascimento · obito · situacaoCadastral · endereco{}
detalhesPessoaJuridica{}: matriz · dataAbertura · baixada · dataEncerramento ·
                          recuperacaoJudicial · situacaoCadastral · endereco{}
relacionamentos[]: documento · nomeEntidade · detalhesPessoaFisica{} ·
                   detalhesPessoaJuridica{} · nivel · tipo · grau · status
                   historicos[]: cargo · status · dataInicio · dataFim
                   relacionamentos[]  ← RECURSIVO
```

✅ **`historicos[].dataInicio` / `.dataFim`** — QSA histórico com entrada **e saída**. É a linha do
tempo de fraude à execução, pronta.
✅ **`relacionamentos` recursivo com `nivel`** — grafo societário em profundidade, não lista rasa.
Mapa de grupo econômico para IDPJ (art. 133 CPC + art. 50 CC).
✅ **`endereco` em PF e PJ** — endereço compartilhado (prova de confusão patrimonial) sai de graça
no mesmo payload.
✅ `recuperacaoJudicial`, `baixada`, `dataEncerramento`, `obito`, `pep` como booleanos.

Atende o §9 item 1 do [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md) (classe `Bem::TIPO_EMPRESA` /
`VINCULO_SOCIO`, hoje reservada e vazia) — mas ver §8 abaixo antes de escolher esta via.

### `GET /api/AML` — `CPF` — R$ 1,44 — ✅ fecha · **IMPLEMENTADA 2026-08-27** (`obito_parentescos`)

```
cpf · nome · dataNascimento · genero · obito · dataObito · pep
parentescos[]: grauParentesco · cpf · nome · dataNascimento · genero · obito · dataObito
sociedades[]:  cnpj · razaoSocial · nomeFantasia · dataAbertura · baixada
               socios[]: cpf · nome · dataNascimento · genero · obito · dataObito ·
                         cnpj · razaoSocial · dataAbertura · baixada · dataBaixada ·
                         qualificacaoSocio
```

✅ **`parentescos[].cpf`** com `grauParentesco` — dá para consultar o parente em seguida. É o caminho
do laranja. Sem o CPF, a API seria inútil para o caso de uso.
✅ `sociedades[].socios[]` fecha o triângulo devedor → empresa → co-sócio.

Cobre em uma chamada o que `PEPParentescos` faz sozinho. **Não comprar as duas.**

⚠️ Parentesco é dado pessoal de **terceiro que não é parte**. Entra sob o safeguard de fonte
sensível (`d8d5790`, [[project-consultas-fonte-sensivel-lgpd]]): finalidade declarada + trilha.

📌 **SMOKE PAGO FEITO em 2026-08-27** — CPF real `442.273.048-73`, R$ 1,44, `200` em 110 ms.
Contrato do spec confirmado campo a campo (`cpf`, `nome`, `dataNascimento`, `genero`, `obito`,
`dataObito`, `pep`, `parentescos`, `sociedades` — nenhuma chave divergente). `metaDados.mensagem`
= "Sucesso", `gerarComprovante: false`, `urlComprovante: null`, como a §5 previa.

🔴 **`parentescos: []` e `sociedades: []` no primeiro alvo real.** A resposta veio ÍNTEGRA e vazia
nos dois arrays — não é bug de mapeamento (medido no JSON cru, não no normalizado). O
`consultaNome` que a própria API devolve é **"AML - Anti Money Laundering (Vínculos Societários)"**,
e isso levanta a hipótese de que a rede familiar só popula em perfil PEP/societário — que é o
público do produto de origem, não o do inventário.

**Consequência comercial: a tese da fonte de R$ 3,90 está NÃO VALIDADA.** O que o comprador paga a
mais em relação à `obito` (R$ 0,36) é exatamente `parentescos[]`, e ainda não vimos essa lista
preenchida uma única vez. **Antes de vender:** repetir o smoke em um CPF com rede conhecida — de
preferência um espólio real, com herdeiros já identificados — e medir se a lista vem. Se vier
vazia de novo, a fonte cara não tem produto e a barata cobre o caso inteiro.


### `GET /api/ProtestosOnline` — `CPF` | `CNPJ` — R$ 3,50 — ✅ fecha · **IMPLEMENTADA 2026-08-27**

Protestos de cartório em base **nacional** do IEPTB. Slug irmão: `/api/ProtestosSP` (só São Paulo,
schema `ProtestosIEPTBRetorno`) — **não usamos**, porque `cenprot_sp_protestos` (InfoSimples) já
entrega SP com o detalhe do cartório (endereço, telefone, comarca) que este não traz.

```
documentoConsultado · constamProtestos · numeroTotalProtestos · valorTotalProtestos · observacoes
protestos[]:                    estado · numeroTotalProtestosUF · valorTotalProtestosEstado
  cartorios[]:                  codigoCidade · cidade · numeroProtestos · valorTotalProtestosCartorio
    titulos[]:                  dataProtesto · valorProtestado · documento
```

**Por que trocou de provedor.** A chave `protestos` era `ieptb/protestos` na InfoSimples e estava
parada por três motivos somados, nenhum resolvível do nosso lado: exigia **login GOV.BR do
solicitante** em cada chamada (sem ele, `608` **billable**), tinha **limite de 80 req/dia por
login** com risco de bloqueio da conta na origem, e devolvia `615` (pausada) desde 2026-08-24.
A Direct Data lê a mesma origem sem login. A troca é de FORNECEDOR, não de produto — rótulo,
esfera (`cartorio`), sigla (`PROT`) e lugar no catálogo não mudaram.

✅ **`constamProtestos` é veredito explícito da origem** — melhor que a InfoSimples, onde o veredito
tinha de ser inferido da contagem. Precedência implementada: booleano > `numeroTotalProtestos` >
tamanho de `protestos[]`. **Sem nenhum dos três, o resultado é `INDETERMINADO`, nunca "Negativa"**:
relação ausente no `200` não é relação vazia ([[project-falso-nada-consta-lista]]).

✅ **`dataProtesto` por título** é o que a busca de bens não tinha em lugar nenhum: data + valor por
título medem o passivo e **datam a inadimplência**, que é o que sustenta fraude à execução.

❌ **Sem comprovante** (`GERARCOMPROVANTE` não é aceito, ver §5) e marcada `🌐 Fornecedor Externo`.
Descoberta, não prova: a certidão de protesto continua sendo pedida no cartório que a relação
aponta.

⚠️ **Teto de 200 títulos** aplanados na fonte (`ProtestosFonte::MAX_TITULOS`). Devedor contumaz
devolve centenas, e o bloco inteiro vai para o `resultado_dados` jsonb. `total_titulos` preserva o
número real da origem.

✅ **SMOKE FECHADO em 2026-08-27, 2 chamadas, ≈ R$ 7,00** — ledger em [`smokes.md`](smokes.md).

- **Alvo com protesto conhecido:** `200`, 4 títulos em 3 municípios de SP, R$ 30.841,31. O contrato
  bate **campo a campo** com o OpenAPI nos 4 níveis — nada a mais, nada a menos.
- **Alvo limpo:** `200` com `constamProtestos: false` e `protestos: []`. 🔴 **Nada consta NÃO é
  `404`** — o veredito vem do corpo, e o ramo `404` do provider não é exercido por esta API.
- **Formato:** data `dd/mm/aaaa` e valor **já formatado** (`"R$ 30.841,31"`), ao contrário da
  InfoSimples, que manda float. A string é guardada como veio.
- **Sem nome de cartório:** só `cidade` + `codigoCidade` (IBGE). "Onde protestar" é o município.
- `titulos[].documento` **é o documento do alvo**, repetido — não o número do título. Descartado.
- Tempo: 1.860 ms com achado, 844 ms sem. `urlComprovante: null` nos dois, como previsto em §5.

**Preço ao cliente — escada por tier** (`advocacia.precos_por_plano.protestos`, decisão de
2026-08-27 sobre custo de tabela R$ 3,50): Corporativo R$ 4,00 · Escritório R$ 4,50 · Equipe
R$ 5,00 · demais planos R$ 5,90 (cheio). Margem de 14% no tier mais caro a 68% no cheio — o desconto
é o benefício de assinatura, não venda no prejuízo. 🔴 O mapa é chaveado pelo **`codigo`** do plano,
que **diverge do nome exibido**: `enterprise` = "Corporativo", `corporativo` = "Escritório",
`escritorio` = "Equipe". Escrever pelo nome da tela inverte dois tiers em silêncio.

**✅ NO AR desde 2026-08-27**: `CONSULTAS_DIRECTDATA_ATIVO=true`, `protestos` em
`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` e **fora** de `CONSULTAS_FONTES_PAUSADAS` (onde era resíduo do
`615` da InfoSimples). `vinculos_societarios` segue fechada — o gate do provedor abriu, o dela não,
porque ainda não teve smoke pago.

⚠️ **As allowlists `CONSULTAS_DIRECTDATA_TESTE_CNPJS`/`_CPFS` têm de continuar VAZIAS em produção.**
Elas são para quando o gate está fechado: com o gate aberto, documento fora da lista é bloqueado
antes da chamada — ou seja, a fonte pararia de atender cliente real.

### `GET /api/Obito` — `CPF` — R$ 0,36 — ✅ fecha · **IMPLEMENTADA 2026-08-27** (`obito`)

```
cpf · nome · constaObito · status · dataObito · anoObito
```

✅ Tem `dataObito`. Serve para sucessão e inventário. Redundante com `AML.obito`/`dataObito` — só
vale isolada como triagem barata.

⚠️ **O `status` da origem é texto livre e colide com o NOSSO `status`**, que o `CertidaoBadge` lê.
A `ObitoFonte` grava como `situacao_origem` — renomeado, não descartado.

⚠️ **`anoObito = 0` não é ano zero, é "sem óbito".** Mesma armadilha que o `cadastro_pf` já pagou
com a Receita (`filled(0)` é `true`, e um CPF vivo saiu marcado "falecido"). O ano só conta como
sinal se for `> 0`, e sozinho ele nunca basta: sem `constaObito` e sem `dataObito` a resposta é
**INDETERMINADO**, nunca "nada consta" — carimbar negativa sobre silêncio é o defeito que a
`ProtestosOnline` já corrigiu uma vez.

📌 **SMOKE PAGO FEITO em 2026-08-27** — lote 414 / resultado 1304, CPF real, R$ 0,36, `200` em
1.083 ms. **A pergunta do "nada consta" está respondida: volta `200`, não `404` — e volta
`billable: true`.** Ou seja, CPF sem óbito É COBRADO. O caminho de `404` continua não exercitado.

Contrato REAL medido no caso negativo:

```
nome "Luis Henrique Tobaru Kanashiro" · constaObito false · dataObito null · anoObito null
status "O CPF consultado NÃO CONSTA óbito."   ← texto livre, vira `situacao_origem`
```

O `status` chegou como frase inteira, exatamente o motivo do renome — colidiria com o nosso.

### 🔴 A Direct Data não devolve `price`, e o custo dela some da telemetria

Medido no mesmo smoke, nas duas fontes:

```
production.WARNING: Custo de provedor faturado sem price {"provedor":"directdata","slug":"Obito","code":200}
production.WARNING: Custo de provedor faturado sem price {"provedor":"directdata","slug":"AML","code":200}
```

`RegistroCustoProvedor::registrar()` exige `RespostaProvider->price` e **se recusa a gravar 0**
(gravar zero apagaria o gasto da soma e o saldo derivado passaria a mentir para mais — a escolha
está comentada lá). A InfoSimples devolve `header.price` na resposta; **a Direct Data não devolve
preço nenhum**, então o `price` chega `null` e a linha nunca entra.

Resultado: `provedor_custos` tem **zero** linhas de `directdata` — só `infosimples` e
`google_maps`. **Todo gasto com a Direct Data é invisível**: nenhuma fonte dela entra em custo por
lote, margem por fonte ou conferência de fatura. Não é bug do óbito, é do provedor inteiro, e
piora a cada fonte nova (`protestos` a R$ 3,50 e `historico_veicular` a R$ 1,80 já estão no ar).

Correção: a Direct Data cobra por **tabela**, e a tabela já está em `consultas.fontes.<chave>` —
o `DirectDataProvider` pode preencher `price` a partir dela quando a resposta for faturada. É
preço declarado por nós, não pelo provedor, e isso precisa ficar explícito no registro para a
conferência de fatura não confundir o nosso número com o dele.

### 🔴 As duas de óbito foram DESCONTINUADAS em 2026-09-02

| | chave | custo | preço cheio | estado |
|---|---|---|---|---|
| triagem | `obito` | R$ 0,36 | R$ 1,00 | **fora da venda** |
| inventário | `obito_parentescos` | R$ 1,44 | R$ 3,90 | **fora da venda** |

Decisão do dono do produto: respondiam *morreu, e quando* a partir de **base revendida**, sem fé
pública e sem comprovante da origem (`Fornecedor Externo`, não aceitam `GERARCOMPROVANTE`, §5) — e
isso não se sustenta ao lado do documento de cartório. Saíram do catálogo, do painel do canvas de
investigação e do `.env`.

**As classes continuam registradas** (`ObitoFonte`, `ObitoParentescosFonte`) e o
`ResultadoDetalhePresenter` continua sabendo desenhá-las: descontinuar é tirar da venda, não apagar
o que o cliente já comprou. Lote antigo tem de continuar abrindo.

Quem responde a pergunta hoje são **duas fontes do registro civil**, por atendimento assistido:
`obito_registro` (busca do assento — cartório, livro e folha, R$ 8,00, preço plano no país) e
`certidao_obito` (a certidão, com fé pública, emolumento por UF de R$ 18,60 a R$ 182,65). Desenho,
preço e o que falta para vender:
[`../../plataforma/rpa/crc-registro-civil/`](../registro-civil/crc.md).

⚠️ **O que sobrou de dívida:** a data do óbito deixou de vir de graça (ela fechava a janela da busca
do assento) e o canvas perdeu a pergunta "este CPF morreu?" como fonte fixa — restou o `ano_obito`
do `cadastro_pf`, que traz só o ano e exige data de nascimento.

---

## 7. Lacunas que PERMANECEM depois da homologação

1. **Data de aquisição de veículo.** Nenhum dos quatro endpoints veiculares tem, e isso não muda.
   Sem ela não há prova de alienação posterior à dívida.

   🔴 **PARCIALMENTE RESOLVIDA em 2026-08-27, e por fora da Direct Data.** A consulta por PLACA do
   bot (`confirmacao_veicular`, `/placa` — ver `../../plataforma/telegram.md`) devolve **`EMISSÃO
   ULTIMO CRV`**, que é o TETO da posse do dono atual: o CRV é reemitido a cada transferência, logo
   quem consta hoje detém o veículo desde no máximo aquela data. Não é a data da venda — o CRV
   também sai em segunda via, mudança de característica e mudança de município —, mas é o número
   que se compara com a data da citação em fraude à execução (art. 792 CPC), como indício datado.

   Ela também resolve a parte que mais doía: **separar bem atual de bem já vendido**, porque nomeia
   o proprietário de hoje. Medição do mesmo dia, num alvo real: os TRÊS veículos que a
   `HistoricoVeiculosNacional` ligou ao CPF já estavam em nome de terceiros.

   ⚠️ A `ConsultaVeicularEstadual` (R$ 1,90/placa) tem `dataEmissaoCrv` **e** `nomeRazaoSocial` no
   contrato — ou seja, entrega a mesma resposta com nota fiscal e com `restricoes.renajud`, que o
   bot não dá. Não foi implementada: a R$ 1,90 de custo ela não cabe no preço decidido para o passo
   de confirmação (R$ 0,40 a R$ 1,00). É a troca de fornecedor pronta se o preço mudar.

   O contorno do snapshot mensal próprio (diff pagando R$ 1,80 por alvo por mês) continua sendo o
   único caminho para datar a saída com precisão.
2. **Imóvel urbano por proprietário.** Continua sem endpoint na Direct Data e na InfoSimples:
   `CadastroImoveisRurais` e `CertidaoNegativaDebitosImovelRural` pedem **`CIB`** — identificador do
   imóvel, não do dono. Isso deixou de ser lacuna do **produto**: a integração direta com a Pesquisa
   Nacional de Bens do ONR localiza a matrícula por CPF/CNPJ, e a visualização ou certidão de
   inteiro teor comprova o registro. Ver [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md).
3. **Aeronave e embarcação.** Nada. Segue ANAC/RAB e Tribunal Marítimo por conta própria.
4. **Comprovante nas fontes de descoberta.** Por construção, não por omissão.
5. **Quais códigos cobram.** Bloqueia o desenho do estorno.

---

## 8. Correções ao que se assumiu antes deste levantamento

| Afirmado antes | Verificado no contrato |
|---|---|
| "Veículo por CPF nacional é monopólio do RENAJUD; nenhum provedor venderá" | **Errado.** `HistoricoVeiculosNacional`, R$ 1,80, CPF/CNPJ |
| "QSA histórico não existe em fonte nenhuma" | **Errado.** `VinculosSocietarios.historicos[]` traz `dataInicio` e `dataFim` |
| "Precisa de Digesto/Judit para varredura processual nacional" | **Desnecessário.** `ProcessosJudiciaisSimplificada` traz `partes[].polo` e `valorAcao` |
| "`Fornecedor Externo` provavelmente não tem comprovante" | **Confirmado:** nenhuma das 16 candidatas aceita `GERARCOMPROVANTE` |

**O pipeline de dados abertos da RFB (§9 item 1 do estado-atual) continua valendo**, mas o argumento
muda. Deixa de ser a única via para histórico societário e passa a valer por ser **grátis, em massa
e monitorável**: diff mensal de ~24M de linhas sem custo por consulta, contra R$ 1,84 por alvo aqui.
As duas vias coexistem — RFB para varrer a carteira inteira e detectar movimento, Direct Data para
aprofundar um alvo específico com grafo recursivo e cargo/data que o dado aberto não tem.

---

## 9. O que falta antes de LIGAR

> Título corrigido em 2026-08-15: **o código da primeira fonte já existe** (`VinculosSocietariosFonte`
> + `DirectDataProvider` + `FonteDirectDataBase` + 8 testes). O que falta é operacional.

- [ ] **`.env`**: `CONSULTAS_DIRECTDATA_ATIVO=true` + `DIRECTDATA_TOKEN`. Sem os dois, `pronta()` é
      falso e a fonte não aparece na vitrine nem gera débito. Editar `.env` exige o cuidado do inode
      (bind-mount de arquivo) e recreate de `app`, `worker` e `scheduler`.
- [ ] **Commitar os 4 arquivos untracked por pathspec** — `DirectDataProvider.php`,
      `FonteDirectDataBase.php`, `VinculosSocietariosFonte.php`, `tests/Unit/Advocacia/DirectDataTest.php`.
      Nunca `git add -A`: o working tree é compartilhado com outra sessão.
- [ ] **Descobrir quais códigos cobram** — principalmente `404`. O smoke de `ProtestosOnline`
      com alvo limpo (§6) é o mais barato que responde isso, porque nada consta é o caso normal. Smoke pago, alvo conhecido, saída em
      arquivo (`> smoke.txt 2>&1` **antes** de rodar; reler é grátis, repetir cobra —
      [[feedback-smoke-pago-salvar-saida]]).
- [ ] **Confirmar periodicidade** da base de `HistoricoVeiculosNacional`.
- [ ] **Confirmar cobertura por UF** de `ConsultaVeicularEstadual`.
- [ ] Auditar origem e base legal das fontes veiculares por escrito — é a condição que o §9 item 8
      do [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md) já impunha, e ela não caiu.

**Regra de smoke:** alvo limpo não prova fonte de lista ([[project-tce-sp-tipo-certidao-invertido]]).
Escolher alvo cujo patrimônio já se conhece — CPF sem veículo não prova nada sobre a API veicular.
