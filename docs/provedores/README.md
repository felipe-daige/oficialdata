---
status: em-andamento
atualizado: 2026-12-09
owner: Claude
tags: [provedor, integracao, pago, contrato]
---

> **Organização judicial (07/10/2026):** trabalhar pelo [índice por estado](tribunais/estados.md), que leva à memória de cada tribunal. A frente atual e as pendências ficam no índice e na ficha do tribunal. Contratos e smokes continuam nos provedores de cada sistema.

# Provedores externos

> **1 diretório por fornecedor de dado.** Este bucket existe porque o produto deixou de ter um
> provedor só: a InfoSimples era a origem única até 2026-08, e DirectData/Skynet entraram depois. Cada
> novo fornecedor é um diretório com o mesmo molde de 3 arquivos — nada em `plataforma/` precisa
> mudar para plugar um.

## Organização atual por órgão e provedor

**Comece em [Origens](origens.md)** ou procure a chave no [catálogo operacional completo](catalogo-operacional.md).
Cada origem tem seu diretório: `caixa/`, `receita-federal/`, `pgfn/`, `incra/`, `onr/`, `tjms/` etc.
Dentro dele ficam visão geral, catálogo operacional, contratos por serviço/sistema e smokes.
Para trabalho judicial por UF: [Estados](tribunais/estados.md).

A instituição que produz o dado não é necessariamente quem executa a consulta: uma origem pode
ter caminho próprio, revenda, fluxo assistido e reserva. O catálogo de cada órgão registra essas
relações; a implementação e `CaminhoDiretoResolver` decidem a execução por alvo/configuração.
Não renomear chaves de código por consequência desta organização documental.

**Onde registrar:** contrato específico → órgão; protocolo/smoke → ledger do órgão/serviço;
regra compartilhada de automação → `plataforma/rpa/`; produto/tela → `produtos/`.
Para fornecedor terceiro, conservar contrato e ledger comercial no diretório do fornecedor.
Não duplicar parâmetros entre catálogo e contrato nem reescrever o histórico dos smokes.

**Snapshot verificado em 07/10/2026:** 302 implementações no registry, 217 chaves na vitrine PF/PJ,
197 selecionáveis em ao menos um tipo e 26 pares de caminho direto. Três entradas planejadas
TJMT sem classe estão identificadas. Contagens não provam disponibilidade externa ou custo zero.

## Contexto anterior e convenções existentes

As tabelas abaixo preservam medições das suas datas. Para retomar trabalho e conferir o estado
local atual, usar os índices acima. Não usar uma contagem antiga como estado de produção.

## Provedores — medições históricas

Ampliação processual: estado medido e pendências por origem:

| Origem | Contrato | Pendência para ativar |
|---|---|---|
| TJPR SCMPP/Projudi | [tjpr-scmpp](tjpr/scmpp.md) | Acesso anônimo previsto no §5º recusado nos endpoints; homologar dois graus |
| TJRS eproc | [tjrs-eproc](tjrs/eproc.md) | Bloqueio HTTP 403; homologar consulta/CAPTCHA |
| TJSC eproc | [tjsc-eproc](tjsc/eproc.md) | Número/CNPJ positivos com Turnstile e cookie corrigido; falta CPF/acompanhamento |
| TJAC eproc | [tjac-eproc](tjac/eproc.md) | **Ativo em 2026-10-01**, homologado por número/CNPJ; gates, catálogo e workers atualizados (ver contrato e ledger) |
| TJMS eproc | [tjms-eproc](tjms/eproc.md) | **Ativo em 2026-10-01**, homologado por número/CNPJ; gates, catálogo e workers atualizados (ver contrato e ledger) |
| TJSE eproc | [tjse-eproc](tjse/eproc.md) | **Ativo em 2026-10-01**, homologado por número/CNPJ; gates, catálogo e workers atualizados (ver contrato e ledger) |
| TJBA eproc/PJe/Projudi/legado SAJ | [tjba-eproc](tjba/sistemas.md) | eproc 1º, SAJ histórico 1º/2º, PJe 1º/2º por número e Projudi público ativo 1º integrados (2026-10-04); descoberta PJe bloqueada, legado fora do acompanhamento |
| TJTO SPROC | [tjto-sproc](tjto/sproc.md) | Histórico cível PJ ativo: razão social + CNPJ exato; sem acompanhamento, 372 processos homologados (2026-10-06) |
| TJTO eproc | [tjto-eproc](tjto/eproc.md) | Dois graus: número/CNPJ positivos via sessão gov.br existente; keep-alive e reentrada medidos (2026-10-06) |
| TRF6 eproc | [trf6-eproc](trf6/eproc.md) | 2º grau ligado em 2026-10-05, Chrome honesto; número/CNPJ e teto medidos |
| TRF4 consulta processual | [trf4-consulta](trf4/consulta.md) | ✅ No ar 2026-10-01 (1º e 2º grau). PR/SC por CPF/CNPJ só alcançam processos antigos; OAB não medida |

Estado **medido no código em 2026-08-26**, não declarado.

| Provedor | Dir | Papel | Estado |
|---|---|---|---|
| **INCRA/SIGEF próprio** | [`incra-sigef/`](incra/sigef.md) | `sigef_parcelas` por CPF/CNPJ e `sigef_detalhes_parcela` por UUID | **Ambas próprias e ativas (2026-10-07).** Lote842 novo/PDFs confirmados; captcha variável separado de preço público e base ao custo no admin. Sem fallback; estabilidade parcial |
| **InfoSimples** | [`infosimples/`](infosimples/README.md) | Origem principal — certidões, processos, cadastros, protestos, DF-e | **Em produção.** `CONSULTAS_INFOSIMPLES_ATIVO=true` + `INFOSIMPLES_TOKEN` no `.env`. 77 classes `Fonte` registradas |
| **DirectData** | [`directdata/`](directdata/README.md) | 2º provedor. Base agregada de **descoberta** (revendida, sem comprovante oficial) — acha, não prova | **Implementado e commitado, gate DESLIGADO.** Token no `.env`; `CONSULTAS_DIRECTDATA_ATIVO=false` até o 1º smoke pago. Ver bloco abaixo |
| **Asaas** | [`asaas/`](asaas/README.md) | Gateway de pagamento (receber + **pagar** guia de junta por QR Pix) | **Sandbox provado ponta a ponta 2026-09-25** (guia autorizada → `DONE`; pagamento fora do serviço → `REFUSED`). Produção CONFIGURADA 2026-09-25 (chave, whitelist, webhook com token próprio); `ASAAS_AMBIENTE` segue `sandbox` até o 1º pedido real. Conta bancária da PJ `PENDING` no Asaas |
| **Skynet** | [`skynet/`](skynet/README.md) | Agregador privado de descoberta via bot Telegram; nome e ficha investigativa PF | **Em produção na investigação.** `/nome` (R$ 9,90) e `/cpf3` (R$ 19,90) ligados; preços de 18/12/2026 |
| **Sollos Consultas** | [`sollos/`](sollos/README.md) | Bureau de crédito, protesto nacional, cadastral licenciado (Quod), veículos e processos agregados; substitui a Consultei (2026-10-07) | **No ar desde 2026-10-07:** `protestos` (com datas, #217) e `protestos_resumo` (sem datas, #39/#40). Conta pós-paga, token fixo no `.env` |
| **Consultei** | [`consultei/`](consultei/README.md) | Bureau revendedor (painel white-label Credintegra): veicular, CRLV-e, cadastral, crédito e jurídico; 65 consultas | **Não contratado (Felipe, 2026-12-09): caro demais.** Avaliada pela busca de veículos por CPF/CNPJ (código 1027, R$ 25,20, contra R$ 1,80 da Direct Data). Catálogo, contrato (`POST /json/service.aspx`, chave no corpo) e respostas das 65 consultas levantados sem gastar (homologação grátis); doc não publica preço, só o painel; conta pré-paga com saldo R$ 0 |
| **MinhaReceita** | *(sem dir)* | Cadastral gratuito (`minhareceita.org`) | **Em produção** via `MinhaReceitaProvider`. Sem contrato pago a documentar — se um dia cobrar, ganha dir |
| **CNPJ.ws (API pública)** | *(sem dir — origem pública e gratuita)* | **Reserva** do cadastral quando a minhareceita cai (5xx/sem conexão) — mesmo dump da RFB, outro formato | **Em produção desde 2026-09-30** (queda da minhareceita, lote #815). Tradução para o shape da minhareceita em `CnpjWsCadastro`, chamada de dentro do `MinhaReceitaProvider::consultar()`. 🔴 Plano público = **3 req/min por IP** (`x-ratelimit-limit`), por isso só reserva e desligada na página pública de CNPJ (`reserva => false`). Não traz o histórico de forma de tributação: regime sai estimado. 429/queda da reserva mantém o `retry` original. Desligar: `CNPJWS_RESERVA_CADASTRO=false` |
| **SERPRO** | [`serpro/`](serpro/README.md) | APIs oficiais pagas (CND, Dívida Ativa, CPF, CNPJ, NF-e) — pós-pago por faixa mensal, e-CNPJ | **Não contratado (2026-09-25).** CND a R$ 0,8788 na faixa 1 contra venda de R$ 0,40 e robô próprio a R$ 0. Tabelas em `catalogo.md` |
| **PGFN dados abertos** | *(sem dir — origem pública e gratuita)* | Dívida ativa da União (`pgfn_devedores`) pela base trimestral carregada no banco `rfb` | **Em produção desde 2026-09-25** (`pgfn_dados_abertos`). Contrato e medições em [`../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`](../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md) §8 |
| **CNDT/TST** | [`cndt-tst/`](tst/cndt.md) | CNDT própria, por RPA sobre `cndt-certidao.tst.jus.br` — no lugar da revenda InfoSimples | **F2 provada 2026-09-01** (`RpaCndtProvider`, emissão real). Origem gratuita; custo = OCR (`RPA_CNDT_OCR_PROVIDER=2captcha`, o CapSolver só acerta ~25%). Gate `CONSULTAS_CNDT_PROVIDER` ainda em `infosimples` até a F3 |
| **OpenAI** | [`openai/`](openai/README.md) | LLM (GPT) + embeddings da [Jurisprudência com IA](../produtos/jurisprudencia/README.md) — não é fonte de dado | **Só spike (2026-09-26).** Chave no `.env`, não ligada a config; 1 smoke de US$ 0,019 |

### DirectData — o que existe hoje (medido 2026-08-27)

| Peça | Onde | Estado |
|---|---|---|
| Provider | `app/Services/Consultas/Providers/DirectDataProvider.php` | Implementa `ConsultaProvider`; mapa `STATUS_POR_HTTP` com **`404` = nada consta, não erro** |
| Resolução | `app/Services/Consultas/ProviderResolver.php` | `'directdata'` no `match`; sai envolvido em `ProviderObservado` ⇒ **herda breaker e pendura de graça** |
| Base de fonte | `app/Services/Consultas/Fontes/FonteDirectDataBase.php` | `pronta()` = `consultas.directdata_ativo` **e** token preenchido |
| Fonte | `VinculosSocietariosFonte` (`vinculos_societarios`, slug `VinculosSocietarios`, PF+PJ) | Registrada em `AppServiceProvider`, no presenter (4 pontos, sigla `SOCIET`), no `PatrimonioService`; **preço em `config/consultas.php`** (`fontes`), metadata de vitrine em `config/advocacia.php` |
| Fonte | `ProtestosFonte` (`protestos`, slug `ProtestosOnline`, PF+PJ) | **Migrada da InfoSimples em 2026-08-27**, mantendo a chave. Já estava registrada em todos os pontos (presenter, esfera `cartorio`, sigla `PROT`) — a troca mexeu no provedor, não no lugar do produto |
| Preço | `CONSULTA_CREDITOS_VINCULOS_SOCIETARIOS` R$ 3,00 (custo R$ 1,84) · `CONSULTA_CREDITOS_PROTESTOS` R$ 3,50 de custo, venda R$ 5,90 | As duas ficam em `advocacia.preco_plano_excecoes`: no preço fixo por plano (piso R$ 0,40) seriam vendidas abaixo do custo |
| Teste | `tests/Unit/Advocacia/DirectDataTest.php` (8 casos) + `ProtestosNacionalFonteTest.php` (9 casos) | 🔴 payloads derivados do OpenAPI, **nenhum validado contra a API real** |
| Ledger | [`directdata/smokes.md`](directdata/smokes.md) | **Vazio.** Enquanto estiver, o gate fica `false` |

🔴 **Um bloqueio, fora do código.** Os dois de 2026-08-15 caíram: os arquivos foram commitados e o
`DIRECTDATA_TOKEN` está no `.env`. Falta o que o dinheiro responde:

- **`CONSULTAS_DIRECTDATA_ATIVO=false`** ⇒ `pronta()` é falso, nenhuma fonte Direct Data aparece na
  vitrine nem gera débito. Ligar é env, não deploy — mas só depois do 1º smoke pago, porque
  **nenhum campo de resposta foi visto na API real** e há uma pergunta de dinheiro em aberto:
  **`404` (nada consta) cobra?** Ver [`directdata/smokes.md`](directdata/smokes.md).
- Ligar também exige liberar a chave em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` (gate por fonte, além
  do gate por provedor) e — no caso de `protestos` — **tirá-la de `CONSULTAS_FONTES_PAUSADAS`**, onde
  entrou em 2026-07-22 por causa do `615` da InfoSimples, que não é mais a origem.

**Por que a fonte de vínculos importa:** `historicos[].dataInicio`/`dataFim` datam entrada e saída de sócio —
a linha do tempo de fraude à execução (art. 792 CPC). Nenhum slug do catálogo InfoSimples tem isso;
o QSA da Receita mostra só o quadro **atual** e quem saiu some. Contrapartida: base revendida, sem
`GERARCOMPROVANTE` ⇒ o bem sai como `INDICIO`, nunca `REGISTRO_OFICIAL`.

## O molde — 3 arquivos, 3 responsabilidades

Não misturar. Foi exatamente a mistura que fez o README da InfoSimples chegar a 154 KB.

| Arquivo | Responde | Regra dura |
|---|---|---|
| `catalogo.md` | *Que endpoint existe? Quanto custa? Qual o slug?* | Serve para **localizar e precificar**. **Nunca inferir contrato daqui** — catálogo comercial mostra exemplo como imagem ou prosa, não como schema |
| `README.md` | *Como autentico? Qual o envelope? Que código significa o quê? Qual a grafia exata do param?* | **Fonte canônica do contrato.** Ler ISTO antes de abrir o site/painel do provedor. Descobrir param na marra custa chamada paga |
| `smokes.md` | *Isso já foi provado numa chamada real? Quanto custou? Qual foi a resposta?* | Ledger append-only. Toda chamada paga de descoberta entra aqui com data, alvo, custo e conclusão |

## Rito para plugar provedor novo

1. **Antes de qualquer chamada paga**, criar `provedores/<nome>/README.md` com o que já se sabe do
   contrato (auth, base URL, envelope, códigos). Contrato vazio é sinal de que ainda não se
   entendeu a API — não sair chamando.
2. Levantar o catálogo em `catalogo.md`. Se o provedor publica OpenAPI, derivar dali — é de graça e
   é verdade. Cardápio comercial é material de venda: serve para preço, não para schema.
3. **Smoke pago com a saída salva em arquivo.** `comando > smoke.txt 2>&1`. Reler é grátis;
   repetir cobra outra chamada. Registrar em `smokes.md`.
4. Implementar a classe `Fonte` + normalizer + registro + teste. O contrato do lado OficialData
   (`Fonte`, `FonteRegistry`, breaker, estorno, pendura) está em
   [`../plataforma/camada-consultas/`](../plataforma/camada-consultas/README.md) e
   **não muda por provedor** — é o que torna o passo 4 barato.
5. Registrar o provedor na tabela acima.

## Invariantes que valem para qualquer provedor

Aprendidas caro na InfoSimples; presumir que valem no próximo até prova em contrário.

- **Código de erro ≠ falha da origem.** O sinal de "a origem caiu" é o flag de *billable* (o
  provedor admitindo que não entregou), não o número do código. Código billable = origem viva,
  problema é o dado do alvo — nunca vota no breaker, nunca auto-retesta.
- **Fonte de lista × certidão consolidada são coisas diferentes.** Consolidada lista as **bases
  verificadas**, não apontamentos — tratar como lista faz a fonte acusar todo alvo consultado. Já
  aconteceu em produção (`certidao_tcu`, 2026-07-29).
- **Relação ausente ≠ relação vazia.** O sinal é a **presença** do campo na resposta, não o valor.
  Confundir os dois absolve todo alvo.
- **Paginação é chamada paga.** Trazer só a página 1 e expor "tem mais"; buscar o resto é ação
  explícita e cobrada. Nunca fan-out automático.
- **Origem fora do ar é gate por env, não código.** A fonte fica INDISPONÍVEL sem cobrar, e reabre
  sem deploy. Remover o slug do catálogo é pior: devolve erro fatal e não volta.
- **Alvo limpo nunca prova fonte de lista.** Se todo mundo dá "nada consta", o smoke não provou
  nada — precisa de alvo com ocorrência conhecida e pública.

## Auditoria operacional — 15/10/2026

- [x] Registry, providers, resolver, configuração e produção conferidos sem consultas pagas:338 fontes,217 com executor próprio/61 providers,251 chaves na vitrine e28 pares diretos. [Matriz de sessões, monitor e intervenção por fonte](origens.md#auditoria-de-sessões-e-intervenção--15102026).
- [ ] Homologação integral/renovação de cada fluxo permanece conforme as pendências da matriz e ledgers; ausência de sessão em HTTP público é “não se aplica”.

Log15/10/2026: inventário atual e lacunas de vigilância registrados, correções no monitor existente com testes simulados; gates e oferta preservados.
