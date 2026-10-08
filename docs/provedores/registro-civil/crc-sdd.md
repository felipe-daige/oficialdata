---
status: em-andamento
atualizado: 2026-09-01
owner: OficialData
tags: [sdd, spec, registro-civil, crc, onrcpn, obito, certidao, rpa, convenio]
---

# SDD — automação da fonte de óbito (CRC Nacional)

> **Documento de desenho, não de implementação.** Nenhuma linha de código foi escrita, e a
> **F0 é bloqueante por motivo jurídico**, não técnico. Recon medido em
> [`README.md`](crc.md) (2026-09-01, custo R$ 0,00).

## 1. O problema, em uma frase

Vendemos **a data do óbito** (`obito`, `obito_parentescos`) e não vendemos **a certidão de óbito** —
que é a peça que instrui inventário, habilita seguro, encerra CNPJ de sócio falecido e prova
capacidade em contrato assinado por quem já morreu. A única base nacional é a CRC (ARPEN/ON-RCPN), e
ela não está em nenhum dos nossos provedores.

## 2. O que muda em relação ao pedido original

O pedido foi "SDD para os RPAs próprios que vão automatizar essa fonte". A Fase 0 respondeu que
**o portal do cidadão não admite robô** (§ Termos no [`README.md`](crc.md)): a cláusula veda
"acessá-los por um método diferente da interface e das instruções que fornecemos" e joga a
responsabilidade na empresa, com dever de indenizar.

Este SDD, por isso, **não desenha um scraper do portal público**. Desenha:

1. a **camada de fonte** (Laravel) — que é idêntica nos três transportes possíveis;
2. o **transporte A: convênio CRC**, com credencial nominal e certificado digital — o destino;
3. o **transporte B: RPA sobre a sessão do convênio**, ponte com data de validade, **só se** o termo
   assinado permitir (é o item 1 da F0);
4. o **transporte C: atendimento assistido**, humano na etapa 1, que já existe no produto e é o que
   permite vender antes de A ou B ficarem prontos.

🔴 **A regra da casa é essa mesma**: *"Existe canal oficial? Se existe, ele é o destino — o RPA é
ponte com data de validade"* ([`../README.md`](../../plataforma/rpa/README.md) § Checklist). Aqui o canal oficial
existe **e** a ponte informal é proibida, então a ordem inverte: A antes de B.

## 3. Objetivos e não-objetivos

**Objetivos**

- Vender `certidao_obito` como fonte da vitrine, com preço por UF, comprovante arquivado e entrega
  em duas etapas — sem que o cliente precise saber de cartório, livro ou folha.
- Vender `obito_registro` (localizar o assento) como passo barato e autônomo, porque ele responde
  "existe registro, e em qual cartório" — que já vale sozinho para quem só quer saber onde pedir.
- Manter **um único contrato de dados** enquanto o transporte troca (assistido → convênio → RPA).
- Não regredir nada de `obito` / `obito_parentescos`.

**Não-objetivos**

- Certidão de nascimento e de casamento. O mesmo maquinário serve, mas escopo é óbito — quem tenta
  as três de uma vez erra as três.
- Averbação, retificação, 2ª via para o próprio titular no balcão, pré-atendimento de funerária
  (`pre-atendimento.registrocivil.org.br` é outro produto, de quem **declara** o óbito).
- Substituir `obito`/`obito_parentescos`. A certidão é o degrau seguinte delas.

## 4. Modelo de produto — três degraus, e o catálogo mostra o degrau

| # | Chave | Origem | Custo | Preço | Entrega | Responde |
|---|---|---|---|---|---|---|
| ~~1~~ | ~~`obito`~~ | Direct Data | R$ 0,36 | R$ 1,00 | — | 🔴 **DESCONTINUADA 2026-09-02** |
| ~~1'~~ | ~~`obito_parentescos`~~ | Direct Data | R$ 1,44 | R$ 3,90 | — | 🔴 **DESCONTINUADA 2026-09-02** |
| 2 | `obito_registro` (**no código**) | CRC | R$ 5,00 | **R$ 8,00** (plano no país) | dias | em que cartório está o assento, livro e folha |
| 3 | `certidao_obito` (**no código**) | CRC + cartório | R$ 5,00 + emolumento R$ 18,60–182,65 | dinâmico | dias úteis | **a certidão, com fé pública** |

🔴 **Os dois primeiros degraus morreram, e isso muda a escada.** Decisão do dono do produto em
2026-09-02: base revendida, sem fé pública e sem comprovante da origem, "soam ruins" ao lado do
documento de cartório. `certidao_obito` passou de degrau 3 a **única fonte de óbito do sistema**.

Consequências que ficaram registradas no código, e não são acabamento:

- A **data do óbito deixou de vir de graça**. Ela fechava a janela da busca do assento; agora é
  campo opcional preenchido por quem sabe. Sem ela o operador varre um período maior — e cada
  varredura é R$ 5,00.
- O **canvas de investigação perdeu a pergunta "este CPF morreu?"** como fonte fixa. Sobrou o
  `ano_obito` do `cadastro_pf` (só o ano, e exige data de nascimento). A certidão **não** entra
  como fixa: fonte fixa é a que se liga sem pensar, e emolumento de até R$ 234,56 não é isso.
- As classes `ObitoFonte`/`ObitoParentescosFonte` **seguem registradas** e o presenter continua
  sabendo desenhá-las: descontinuar é tirar da venda, não apagar o que o cliente já comprou.

**O degrau 1 barateia o 2**, e isso é desenho, não conveniência: a `dataObito` da Direct Data fecha a
janela `data_registro_inicio/fim` exigida pela busca e sugere a UF. Sem ela, o cliente chuta a janela
e paga busca que não acha.

**Encadeamento na tela:** resultado de `obito` com `consta = true` oferece o degrau 2 em 1 clique,
com a janela e a UF **pré-preenchidas**; resultado de `obito_registro` oferece o 3 com cartório,
livro e folha já preenchidos. É o mesmo padrão de "Consultar novamente" (memory
[[project-consultar-novamente-por-fontes]]): preview de preço no modal, sem recomeçar o fluxo.

### 4.1 Preço do degrau 3

`certidao_obito` implementa **`FontePrecoDinamico`**: `precoPara($alvo)` lê a UF do assento e devolve

```
preco = (emolumento_uf + custo_busca) × (1 + margem%)
```

ao centavo, **sem arredondamento para cima** — a regra já fixada no ONR (memory
[[project-preco-onr-so-margem-percentual]]). `precoReferencia()` devolve a menor UF, porque é o
número que a vitrine exibe como "a partir de".

🔴 **A tabela de emolumento não é constante no código.** Ela vem do próprio
`POST /api/valores/certidao/uf`, que é **grátis e sem sessão**, e é relida por comando agendado
(§ 9.3). Emolumento muda por tabela de custas estadual todo ano; número copiado no PHP vira prejuízo
silencioso em janeiro.

## 5. Arquitetura

```
                       ┌──────────────────────────────────────────┐
   /app/consultas  ──▶ │ CertidaoObitoFonte  (FonteDuasEtapas,     │
   POST /v1/...        │  FontePrecoDinamico, FonteEntregaEmHoras  │
                       │  Uteis, FonteComercial)                   │
                       │ ObitoRegistroFonte  (Fonte)               │
                       └───────────────┬──────────────────────────┘
                                       │  (nunca sabe qual transporte)
                       ┌───────────────▼──────────────────────────┐
                       │ CrcProvider  implements ConsultaProvider  │
                       │  + RegistroCivilTransport (interface)     │
                       └───┬───────────────┬──────────────────┬────┘
                           │A              │B                 │C
              ┌────────────▼───┐  ┌────────▼─────────┐  ┌─────▼──────────┐
              │ ConvenioCrc    │  │ RpaCrcTransport  │  │ AssistidoCrc   │
              │ Transport      │  │ (oficialdata-rpa)│  │ Transport      │
              │ HTTP + cert A1 │  │ chromium+sessão  │  │ fila do admin  │
              └────────────────┘  └──────────────────┘  └────────────────┘
```

**A fonte não muda quando o transporte muda.** Foi o que o CNDT provou: `CONSULTAS_CNDT_PROVIDER`
troca InfoSimples ↔ RPA próprio sem tocar na fonte. Aqui a chave é `CRC_TRANSPORTE=assistido|convenio|rpa`.

### 5.1 Arquivos novos (Laravel)

```
app/Services/Consultas/Fontes/Advocacia/ObitoRegistroFonte.php
app/Services/Consultas/Fontes/Advocacia/CertidaoObitoFonte.php
app/Services/Consultas/Providers/CrcProvider.php
app/Services/Consultas/Crc/Contracts/RegistroCivilTransport.php
app/Services/Consultas/Crc/Transportes/{ConvenioCrcTransport,RpaCrcTransport,AssistidoCrcTransport}.php
app/Services/Consultas/Crc/Dto/{RegistroObitoV1,CertidaoObitoV1}.php
app/Services/Consultas/Crc/TabelaEmolumentos.php        # cache + refresh do valores/certidao/uf
app/Services/Consultas/Crc/CorrelacaoPedido.php          # o que liga etapa 1 → etapa 2
app/Console/Commands/CrcSincronizarEmolumentosCommand.php
app/Console/Commands/CrcCanarioCommand.php
app/Console/Commands/CrcReconciliarPedidosCommand.php
```

**Zero migration nova.** `certidoes`, `certidao_pedidos`, `consulta_lotes`, `consulta_resultados`,
`provedor_custos` e `comprovantes` já modelam tudo; o que faltar entra como coluna em migration
existente (regra dura do `CLAUDE.md`), e `docs/plataforma/schema.md` é atualizado **no mesmo commit**.

### 5.2 Arquivos novos (container `oficialdata-rpa`) — só no transporte B

```
docker/rpa/src/crc/{sessao.js,busca.js,pedido.js,documento.js}
docker/rpa/seletores.crc.json      # versionado, com `versao` e `medidoEm` por seletor
```

Reusa **inteira** a fundação que já existe: fila serial + mutex por conta (`src/fila.js`), jar de
sessão em volume `0600` (`src/sessao.js`), comprovante (`src/comprovante.js`), `mem_limit=1g`,
`shm_size=512m`, reciclagem por N pedidos. **Alvo novo entrega parser + seletores + DTO, nada de
infraestrutura** — invariante do diretório.

## 6. Contrato de dados

### 6.1 `RegistroObitoV1` (degrau 2)

| Campo | Tipo | Nota |
|---|---|---|
| `encontrado` | bool | **três estados**: `true`, `false` explícito da origem, ou falha — nunca dois |
| `nome_registrado` | string\|null | como consta no assento, não como o cliente digitou |
| `data_obito` | date\|null | |
| `data_registro` | date\|null | ≠ data do óbito; é a do assento |
| `uf` / `municipio` | string | |
| `cartorio_nome` / `cartorio_cns` | string\|null | CNS é a chave estável; nome muda |
| `livro` / `folha` / `termo` | string\|null | **é o que habilita o degrau 3** |
| `matricula` | string\|null | matrícula de 32 dígitos do registro, quando houver |
| `candidatos` | array | homônimos; ver § 6.3 |
| `origem_consultada_em` | datetime | hora em que os bytes chegaram, via `HoraBr` |

### 6.2 `CertidaoObitoV1` (degrau 3)

| Campo | Tipo | Nota |
|---|---|---|
| `status` | enum | `EMITIDA` · `EM_EMISSAO` · `NAO_LOCALIZADA` · `INDETERMINADO` |
| `modelo` | enum | `breve_relato` · `inteiro_teor` (o portal distingue os dois) |
| `documento_path` | string\|null | disco local, via `ComprovanteArquivador` |
| `documento_sha256` | string\|null | dos bytes recebidos |
| `codigo_validacao` | string\|null | o que permite conferir em `certidao.registrocivil.org.br/validar` |
| `emitida_em` / `vigencia_ate` | datetime\|null | alimenta as faixas pós-vencimento já existentes |
| `emolumento_centavos` | int | o que **nós** pagamos; vai para `provedor_custos` |

🔴 **Campo que o transporte não conseguiu ler é `null`, nunca zero nem string vazia.** Um
`emolumento` ausente virando `0` fecha o mês com prejuízo invisível — é a mesma regra do `vlTaxaISS`
do ONR.

### 6.3 Homônimo é resultado, não erro

A busca é por **nome + UF + janela**, e o próprio termo de convênio da ARPEN avisa que nome impreciso
gera falso-positivo e falso-negativo. Então:

- `candidatos` com **0** itens → `encontrado = false` (resposta boa, cobra).
- `candidatos` com **1** item → resultado direto.
- `candidatos` com **2+** → devolve todos, a tela pede a escolha, e **o degrau 3 não dispara
  sozinho**. Mesma disciplina do sócio mascarado no canvas (memory
  [[project-identidade-socio-mascarado-canvas]]): nome não é chave, e chute vira certidão errada
  paga.
- Casamento por CPF **não existe** nesta origem. Onde tivermos o CPF (via `obito`), ele serve para
  **desempatar** candidatos, nunca para pedir.

## 7. Fluxo ponta a ponta

### 7.1 Degrau 2 — localizar o assento

```
1. Fonte valida alvo: nome + sobrenome + UF + janela (deriva de `obito` quando houver)
2. TabelaEmolumentos::busca(uf)                     → R$ 5,00        [grátis, cacheado]
3. SaldoService::reservar(preco_cliente)                              [reserva, não cobra]
4. Transport::buscarObito(dto)                      → RegistroObitoV1 [CUSTO na origem]
5. provedor_custos ← R$ 5,00, no ato                                  [invariante de caixa]
6. parse confirmado → cobra o cliente                                 [invariante 3]
7. comprovante: HTML/JSON bruto + captura carimbada  (SHA-256 na faixa)
```

### 7.2 Degrau 3 — a certidão, duas etapas

`CertidaoObitoFonte implements FonteDuasEtapas`, e o motor já sabe operar isso: cria um
`CertidaoPedido` (máquina de estados) em vez de gravar direto.

```
etapa 1  protocolar()
   ├─ pré-checagem de duplicata: pedido vivo para (user, alvo, uf, livro/folha)?  → recusa sem cobrar
   ├─ Transport::protocolarCertidao(...)  → { protocolo, cartorio_cns, previsao }
   ├─ extrairCorrelacao() persiste protocolo + CNS + modelo
   ├─ provedor_custos ← emolumento + busca, NO ATO
   └─ lote fecha em EM_EMISSAO, webhook de conclusão NÃO dispara ainda

  ... prazoInicialMinutos() = 1 dia útil; intervaloVerificacaoMinutos() com backoff
      escalonado; maxVerificacoes() = 10 (≈ 15 dias úteis) ...

etapa 2  obter()   [ExpedienteCartorio governa quando vale bater]
   ├─ pronta = false → reagenda, NÃO cobra de novo
   ├─ pronta = true  → baixa o PDF, ComprovanteArquivador guarda, grava em `certidoes`
   ├─ cobra o cliente
   └─ CertidaoPedidoService::concluir() fecha o lote e dispara o webhook da API
```

🔴 **O webhook de conclusão tem de sair pelo `CertidaoPedidoService::concluir()`**, não pelo
`FecharLoteService` — é a diferença entre entregar em horas e nunca entregar, e já mordeu antes.

🔴 **`FonteEntregaEmail` não é `FonteDuasEtapas`** (memory [[project-entrega-email-nao-e-duas-etapas]]).
Se a CRC entregar a certidão por e-mail em algum estado, o guard de `instanceof` precisa aceitar os
dois, senão o card fica preso em "Aguardando emissão" depois do estorno.

### 7.3 Estados do `CertidaoPedido`

```
RASCUNHO → PROTOCOLADO → EM_EMISSAO → ENTREGUE
                │             │
                │             ├─→ NAO_LOCALIZADA   (assento não existe: entrega negativa, cobra)
                │             └─→ EXPIRADO         (estourou maxVerificacoes: estorna, abre fila humana)
                └─→ FALHA_PROTOCOLO                (não protocolou: estorna integral)
```

**`NAO_LOCALIZADA` cobra e `EXPIRADO` estorna** — e a diferença é a origem ter respondido. "Nada
consta" é entrega (memory [[project-nada-consta-nao-e-sem-resultado]]); silêncio não é.

## 8. Dinheiro

| Momento | Lançamento |
|---|---|
| protocolo | `provedor_custos` ← busca + emolumento, **no ato** |
| parse confirmado | cobrança do cliente (`SaldoService`) |
| `FALHA_PROTOCOLO` / `EXPIRADO` | estorno integral ao cliente; o custo da origem **fica**, e é isso que o alerta de caixa precisa enxergar |
| reexecução do job (`attempts() > 1`) | **não reprotocola** — pergunta ao histórico primeiro (§ 9.2) |

🔴 **Emolumento fora do ledger congela o saldo.** Já aconteceu com o ONR: `provedor_custos` só
enxergava a InfoSimples e o alerta de caixa baixa nunca dispararia (memory
[[project-emolumento-fora-do-ledger]]). Com emolumento de até R$ 182,65 por pedido, um dia ruim
consome caixa mais rápido que qualquer outra fonte do catálogo — **o teto diário de gasto por
transporte é requisito, não acabamento**.

## 9. Confiabilidade

### 9.1 Três estados, sempre

`SUCESSO` exige marcador positivo; `VAZIO` exige o texto explícito de "nenhuma ocorrência";
**qualquer outra coisa é `FALHA`**. Tela quebrada virando "nada consta" aqui significa dizer a um
inventariante que não há registro de óbito — a pior saída possível desta fonte.

### 9.2 Reconciliação antes de criar

Crash no meio = pedido possivelmente protocolado **e pago**, sem registro nosso. A listagem do portal
(`carrinho/listar_pedidos`, `registro/pedido/listar/usuario`) é a fonte de verdade:

- antes de protocolar, consulta a listagem e casa por `(alvo, uf, janela, 24 h)`;
- `CrcReconciliarPedidosCommand`, a cada 30 min, casa órfãos e fecha dúvida de emolumento;
- teto de tentativas, e `--pendentes` como fila do humano.

É a mesma receita de `consulta:reconciliar-cartorio`, que existe porque presumir estorno custou
dinheiro no lote #354.

### 9.3 Canário — e este custa **R$ 0,00**

Vantagem rara deste alvo: os endpoints de referência e de preço respondem **sem sessão**. O canário
diário (07:20 `America/Sao_Paulo` — `app.timezone` é UTC, sem `->timezone()` dispara 04:20 e o alerta
chega para operador dormindo) valida a **forma**:

1. `busca/estados-disponiveis` devolve 27 UFs;
2. `valores/certidao/uf` devolve `valor` numérico para as 27;
3. `valores/busca` mantém `valor_busca_crc = 5,00`;
4. `busca/obito` com corpo vazio ainda devolve **exatamente** os 10 campos obrigatórios conhecidos —
   campo novo na validação é mudança de contrato, e é o sinal mais barato que existe;
5. o hash da tabela de emolumentos mudou? → não é falha, é **atualização**: grava a nova tabela e
   avisa o admin (é assim que janeiro não vira prejuízo).

### 9.4 Seletores e contrato num arquivo só

Nada de seletor solto no código. `docker/rpa/seletores.crc.json` com `versao`, `medidoEm` e a origem
de cada medição; do lado Laravel, a lista de campos obrigatórios do `busca/obito` vive em
`config/crc.php`, não espalhada em `if`.

## 10. Segurança, LGPD e o gate jurídico

- **Certidão de óbito é pública** (Lei 6.015/73, art. 17): qualquer pessoa pode pedir. Então **não**
  há safeguard de finalidade como em antecedentes ou mandado de prisão.
- **Mas o convênio pode ser mais restritivo que a lei.** O modelo publicado pela ARPEN-SP proíbe
  "repassar as informações a terceiros ou transferir o acesso" — escrito para convenente que consome
  em atividade própria. Nosso caso é revenda. 🔴 **Item 1 da F0, e é jurídico: obter e ler o termo da
  PJ privada antes de qualquer linha.**
- Credencial nominal + certificado digital A1, validade 12 meses, renovação com 30 dias de
  antecedência → **vira item de runbook com alarme**, não uma senha no `.env` que ninguém lembra.
  Mesma classe do certificado do e-CAC.
- Acesso monitorado do lado deles: cada busca nossa é atribuível a uma pessoa física credenciada.
  A trilha interna (`actor_user_id` no ledger) tem de bater com ela, senão não há como responder a
  uma apuração.
- Dado de terceiro (o falecido e, no degrau 2, homônimos vivos): `candidatos` **não** vira
  `Participante` nem `Cliente` automaticamente. Mesma regra do CNPJ mascarado.
- Segredo nunca em nome de arquivo nem em log: identificador da conta é hash, campo de senha é
  zerado antes da captura de tela.

## 11. Testes

| Camada | O quê |
|---|---|
| Unit | `RegistroObitoV1`/`CertidaoObitoV1` a partir de fixtures; 3 estados; `null` vs `0`; desempate por CPF; `TabelaEmolumentos` com UF ausente |
| Unit | `precoPara()` nas 27 UFs, ao centavo, sem arredondar para cima |
| Feature | máquina de estados completa do `CertidaoPedido`, inclusive `EXPIRADO` estornando e `NAO_LOCALIZADA` cobrando |
| Feature | reconciliação: job reexecutado **não** reprotocola |
| Feature | webhook dispara em `CertidaoPedidoService::concluir()`, e só para `consulta_lotes.origem = 'api'` |
| Contrato | canário rodando contra a origem real (R$ 0) em CI diário |
| Smoke pago | **1 óbito conhecido**, orçamento fechado: R$ 5,00 (busca) + 1 emolumento de UF barata (AL R$ 18,60) ≈ **R$ 23,60** |

🔴 **Smoke pago grava a saída em arquivo antes de tudo** (`> smoke.txt 2>&1`, `--force` antes de
rodar): reler é grátis, repetir cobra (memory [[feedback-smoke-pago-salvar-saida]]).

Rodar com `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/...'`; a suíte da API
pública vai em `phpunit-api.xml`, banco próprio.

## 12. Fases

| Fase | Entrega | Critério de aceite | Custo |
|---|---|---|---|
| **F0 · gate jurídico** | **REDUZIDO em 2026-09-01.** A certidão é ato público (Lei 6.015/73, art. 17: qualquer pessoa requer sem justificar) e **não depende de convênio** — o degrau 3 sai sem ele. O convênio só gateia o degrau 2 (busca na base CRC). Resta: pedir o termo da PJ privada ao ON-RCPN e ler a cláusula de repasse, **em paralelo com a F1**, não antes | termo em mãos | R$ 0 |
| **F1 · credencial** | convênio assinado, gestor nomeado, certificado A1 emitido, termo de confidencialidade assinado, conta PJ ativa | login manual funciona | emolumentos + custo do A1 |
| **F2 · contrato medido** | 1 busca + 1 certidão manuais, pela interface, com HAR salvo; DTOs escritos **a partir do que voltou**, não do que se supõe | fixtures reais no repo | ≈ R$ 24 |
| **F3 · transporte C (assistido)** | ✅ **ENTREGUE 2026-09-02.** `CertidaoObitoFonte` no `AtendimentoAssistidoProvider`, preço dinâmico por UF, entrega por e-mail, 21 testes | código em produção, **venda fechada** por gate | R$ 0 |
| **F4 · transporte A (convênio)** | `ConvenioCrcTransport` HTTP com A1; canário; reconciliação; `provedor_custos` | 1 pedido automático ponta a ponta | ≈ R$ 24 |
| **F5 · produto** | preço dinâmico, encadeamento 1→2→3 na tela, comprovante carimbado, faixas de vigência, `NomeFonte::de()` | vitrine e PDF corretos | — |
| **F6 · contrato comercial** | `FonteComercial` + `ManifestoFonte` + `CertidaoObitoV1` versionado; card no `CatalogoApisProprias` com `integravel()=false` | checklist de fonte pronta para vender | — |
| **F7 · transporte B (RPA)** | só se a F0 permitir **e** a F4 for insuficiente | canário + seletores versionados | — |

**A F3 é a que destrava receita.** Vender com humano na etapa 1 é o padrão já aceito na casa
(memory [[project-atendimento-assistido]]): origem sem API vira serviço, não "não temos".

## 13. Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Convênio proíbe revenda dos dados da BASE | mata o **degrau 2** (busca), não o degrau 3 | certidão é ato público e não depende de convênio; sem busca, o cliente informa o cartório ou compra a busca com credencial própria |
| Emolumento de R$ 182,65 (PA) | um erro de fluxo queima caixa rápido | teto diário por transporte + `provedor_custos` no ato + alerta de caixa |
| Homônimo | certidão errada, paga | 2+ candidatos nunca disparam o degrau 3 sozinhos |
| Acervo antigo não indexado | falso negativo (só SP 1940 e PE 1976 declaram piso) | aviso em tela; `INDETERMINADO`, nunca "não existe" |
| Busca é por UF | varrer o Brasil = 27 buscas | `obito` sugere a UF; multi-UF é ação explícita e orçada, nunca fan-out |
| Credencial nominal expira em 12 meses | fonte cai em silêncio | alarme de runbook em D-45 |
| Certidão entregue por e-mail em algum estado | card preso em "Aguardando emissão" | guard aceita `FonteEntregaEmail` **e** `FonteDuasEtapas` |

## 14. Decisões em aberto

1. `breve_relato` × `inteiro_teor`: vender os dois (preços diferentes) ou só inteiro teor? O inteiro
   teor é o que serve para inventário; o breve relato é mais barato e basta para seguro.
2. Certidão **em papel** com entrega postal existe no portal (`valores/certidao/fisica/diligencia`).
   Fora de escopo no MVP — mas é a única saída para acervo não digitalizado.
3. Multi-UF orçada: mesmo desenho pendente do ONR (`f4-f5-multi-uf-e-qualificada.md`). Reusar, não
   reinventar.
4. O degrau 2 entra na API pública (`/v1`)? Ele passa no teste da operação própria (emolumento e
   arquivamento são nossos), mas só depois da F6.

## 15. Log

- **2026-09-02 (4ª entrega)** — **janela de admin ligada.** Os gates públicos foram abertos
  (`CRC_CERTIDAO_OBITO_HABILITADO=true` e as duas chaves em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`),
  e a venda ficou presa por `ADVOCACIA_FONTES_JANELA_ADMIN` — novo gate `App\Support\JanelaFonte`,
  irmão da `BuscaBens`. O card aparece para todos com o motivo ("Em preparação"); só o admin marca
  e executa. Ponto único de trava: `selecionavel` no `grupos()`, de onde sai `chavesDisponiveis()`
  — que é o que os 4 pontos de validação do `ConsultaController` conferem antes de cobrar.
  🔴 Sem ator resolvível a janela **não** barra: `AplicabilidadeMatriz` também roda dentro do job,
  e barrar ali recusaria fonte de um lote já cobrado.
  **Bloqueio novo achado:** a allowlist `consultas.inbox.remetentes_permitidos` não tem domínio de
  registro civil — sem ele o PDF da certidão cai em quarentena e o pedido expira estornando. Qual
  domínio liberar só o primeiro pedido real (ou a resposta do formulário de integração do ON-RCPN)
  diz.

- **2026-09-02 (3ª entrega)** — **degrau 2 implementado**, a pedido do dono do produto: card próprio
  para a BUSCA do assento (`obito_registro`, R$ 8,00, preço plano no país) ao lado do da certidão.
  É o desenho que o ONR já usa — a prévia ACHA o imóvel, a certidão EMITE — e tapa o buraco que a
  descontinuação abriu: voltou a existir resposta barata para "esta pessoa morreu?", agora do acervo
  dos próprios cartórios em vez de base revendida.
  A certidão **continua embutindo a busca** no preço: ela é a conferência do assento antes de pagar
  o emolumento, e é o que evita comprar a certidão de um homônimo (erro que custa o emolumento
  inteiro e não tem estorno na origem). Pendente: creditar quem já comprou a busca antes de pedir a
  certidão — hoje paga as duas.
  Só a certidão tem painel de cobertura: é a única cujo preço varia por estado.

- **2026-09-02 (2ª entrega)** — **`obito` e `obito_parentescos` DESCONTINUADAS** (fora do catálogo,
  fora do canvas, fora do `.env`; classes preservadas para lote antigo abrir) e **painel de
  cobertura** da `certidao_obito` publicado, no molde do da prévia do ONR: 27 estados com
  emolumento e preço final, busca por estado, e o rodapé dizendo que só SP (1940) e PE (1976)
  declaram acervo indexado. Achado do caminho: `text-[11px]`, `text-[12px]` e `text-[13px]` **não
  existem no CSS servido** — os painéis que os usam caem no tamanho herdado. O novo usa
  `text-xs`/`text-sm`.

- **2026-09-02** — **F3 entregue.** `certidao_obito` existe, está registrada e passa nos testes;
  **não vende** (gate duplo desligado). O degrau 2 (`obito_registro`, busca por nome na base) NÃO
  foi implementado: com demanda baixa, o operador faz a busca dentro do próprio fluxo da certidão,
  e uma fonte a menos é uma fonte a menos para manter. Ele volta quando a busca virar produto
  autônomo ou quando o volume justificar cobrar por ela.

- **2026-09-01 (2ª volta)** — pesquisa jurídica separou **busca** de **certidão**: convênio gateia a
  primeira, a segunda é pública por lei. F0 deixou de ser bloqueante do produto inteiro. Registrado
  também que o **ONR é de imóveis e não serve**; o interlocutor é o **ON-RCPN**, que assumiu a CRC.
  Ordem de ataque virou: pedir à InfoSimples (porta 1) e assistido (porta 2) em paralelo.

- **2026-09-01** — SDD escrito sobre a Fase 0 do mesmo dia. Achado que mudou o desenho: o termo de
  aceite do portal do cidadão veda acesso por método diferente da interface, com cláusula de
  indenização pela empresa. O RPA saiu de "veículo principal" para F7 condicional; convênio virou o
  destino e o atendimento assistido, a ponte que vende antes.
