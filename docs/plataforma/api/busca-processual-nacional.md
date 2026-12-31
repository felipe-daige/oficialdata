---
status: em-andamento
atualizado: 2026-12-30
owner: Felipe
tags: [api, processos, busca-por-documento, preco, cota, fase-b]
---

# Busca processual nacional por CPF/CNPJ — API (Fase B)

Fase B de [preço único da busca processual](../../produtos/monitoramento-processos/preco-unico-busca-processual.md).
Desenho aprovado antes do plano; implementação em TDD. Padrão geral: [padrao-de-implementacao.md](padrao-de-implementacao.md).

## Por quê

Um integrador que quer saber "esta pessoa/empresa tem processo no Brasil?" hoje chama um endpoint
por tribunal (R$ 0,33 / R$ 0,19 cada) e monta a soma sozinho. O mercado vende busca nacional de
R$ 1,50 a R$ 10. Uma chamada só, com o mesmo motor da busca de `/app/processos`, fecha essa lacuna.

## Decidido pelo Felipe (11/11/2026)

1. **Endpoint novo**, assíncrono: `POST /v1/consultas/busca-processual-nacional` com `cpf_cnpj`.
2. **Tribunais = a lista do `ComposicaoVarreduraJudicial::paraPessoa()`** (só tribunais com prova de
   busca por documento). Medido em 11/11: **34 fontes para CNPJ, 24 para CPF**, todas robô nosso
   (esaj 9, eproc 13, projudi 3, PJe 3, TJBA 4, TJMT 1, TRF4 2 no CNPJ). Desde 11/11 sem os Projudi
   do TJPR e do TJBA (`api.busca_nacional.fontes_fora`): **31 para CNPJ, 21 para CPF**. O do TJBA
   voltou em 16/11; o do TJPR segue fora (ver Log).
3. **Preço: R$ 3,90 avulso / R$ 2,90 assinante**, fora da cota. Assinante **com cota mensal**
   (acordo) gasta **1 unidade** e paga R$ 0; na cota **diária** da escada a busca sai pelo preço
   (09/12/2026, `FranquiaCota::buscaUsaCota`). **Fixado em 12/11** (Felipe: "fixa o preço"), depois de 4 buscas
   medidas com custo real de R$ 0,30 a R$ 0,66. Os valores ficam em config para mudar sem deploy.
4. **Mesmo documento, mesma conta, em 24 h**: devolve o resultado guardado por **R$ 0,30**, sem
   rodar robô. **`nova_busca: true` força** uma busca nova pelo preço cheio.
5. **Tribunal que falha não é cobrado**: estorno de `total ÷ tribunais` por tribunal que falhou.
6. Endpoints por tribunal continuam (R$ 0,33 / R$ 0,19).
7. **Acompanhamento pelo protocolo** (`GET /v1/consultas/{protocolo}`), com intervalo recomendado no
   payload (`intervalo_consulta_segundos` + `escada_polling_s`), igual às outras APIs.
8. **Webhook fica desligado** (`api.webhook.ativo = false`, decisão de 16/10). O disparo existente em
   `FecharLoteService::fechar()` já cobre este lote; ligar é decisão da abertura, não desta fase.
9. **Nasce fechado**: `integravel() = false`, `somenteAdmin() = true`.
10. **Antes de abrir**: medir quantas buscas/hora a VPS aguenta (teto de 40% de CPU). Cada busca de
    medição só com OK do Felipe, **uma a uma**, no CNPJ **63112970000107**.

## Não é objetivo

- Paginar dentro da busca. Cada tribunal traz a **página 1**; `tem_mais_paginas` avisa, e o resto se
  compra no endpoint do tribunal (paginação é chamada paga — regra da casa).
- Documento PDF consolidado da busca (o relatório judicial da tela já existe; fica para depois).
- Teto que soma chamadas por tribunal do mesmo documento (Não é objetivo da Fase A, segue fora).
- Ligar o webhook.
- Mudar preço, cota ou seleção da busca da TELA.

## O problema de arquitetura

Hoje **uma `EspecificacaoApi` = uma fonte** (`chaveFonte()`), e quatro lugares deduzem a API do
lote pela fonte: `ConsultaProtocoloController::fonteDoLote()`, `ConsumoApiService`,
`ChamadasPortalApi`, `WebhookApiService::slugDoLote()` (todos por `fontes_selecionadas` →
`canonicas()`). Um lote da busca nacional tem 34 fontes, e várias têm spec própria
(`tjsp_esaj_primeiro_grau` → "Processos TJSP 1º grau"): **sem marca no lote, o protocolo seria lido,
cobrado no extrato e avisado como se fosse a API de um tribunal só**, projetando só aquele bloco.

**Regra do desenho:** o lote guarda **qual API o criou** (o slug), e esses quatro lugares leem o slug
do lote antes de cair na dedução por fonte. A dedução por fonte continua para os lotes antigos.

## Desenho

### 1. Especificação

Na [Paraíba](../../provedores/tjpb/fontes.md), a degradação do PJe de 1º grau já permite
selecionar a combinada dos dois graus se o PDPJ estiver operacional, elegível e com sonda aprovada.
Na busca por CNPJ isso evita consultar o mesmo tribunal duas vezes e mantém a cobertura
informada no orçamento e no resultado. Para CPF a combinada já era a opção habitual.

`EspecificacaoBuscaProcessualNacional extends EspecificacaoApiBase`:

- `slug()` = `busca-processual-nacional`; `chaveFonte()` = `null` (não há UMA fonte).
- Marcada como **multi-fonte** por um método fora da interface (playbook §5.5 — método novo na
  interface derruba o `/openapi.json`), por exemplo `fontesPara(string $tipoPessoa, User $dono): list<string>`
  que delega ao `ComposicaoVarreduraJudicial`.
- `precos()` / `limites()` próprios (o da base lê `chaveFonte()`). `limites()` publica
  `intervalo_consulta_segundos = 60` e `teto_hora = null` até a medição; latência `null` (invariante 7)
  até haver amostras.
- `camposResposta()`, exemplos e notas no formato da §2 abaixo.

Consequência: `chaveFonte() = null` faz o `ExecutarConsultaController` atual devolver 404 e tira a spec
de `canonicas()`. Isso é o desejado — a busca nacional **não passa pelo controller de uma fonte**.

### 2. Rotas

- `POST /v1/consultas/busca-processual-nacional` e `POST /v1/orcamento/busca-processual-nacional`,
  com `api.escopo:busca-processual-nacional` e `api.idempotencia`, como as outras.
- Controller próprio (`BuscaProcessualNacionalController`) e orçamento próprio, **ou** desvio no topo
  dos controllers genéricos quando a spec for multi-fonte. Escolha do construtor; o laço de
  `routes/api_publica.php` não pode registrar a mesma URL duas vezes.
- `GET /v1/consultas/{protocolo}` continua o mesmo endereço; ganha o ramo multi-fonte (§5).
- Rota nova exige `route:cache` (como `www-data`).

### 3. Aceite (`POST`)

Ordem, toda antes de qualquer efeito (§1.3 do padrão):

1. `abertaPara()` (admin enquanto `somenteAdmin`), dono da conta, CPF/CNPJ válido.
2. **Reaproveitamento** (sem `nova_busca: true`): existe lote **desta API** (marca do slug) da mesma
   conta, mesmo documento, criado nas últimas 24 h?
   - **Concluído** → novo protocolo, **R$ 0,30**, sem robô (ver §4).
   - **Em andamento** → devolve o **protocolo já existente**, sem cobrar de novo
     (`billable: false`, `price: 0`, `reaproveitado: true`). *(chamada minha — evita pagar R$ 0,30
     por um resultado que ainda nem existe e evita duas buscas iguais em paralelo)*
3. Teto de carga **próprio da busca nacional** (`api.busca_nacional.em_voo`: por conta e global),
   separado do `api.em_voo` geral: uma busca ocupa robô por 10–15 min, não 30 s. `429` sem cobrar.
   Valores iniciais: **1 por conta, global a definir pela medição** *(chamada minha)*.
4. Alvo resolvido como hoje (`resolverAlvo`/`montarAlvo`, `canal = api`, participante nunca órfão).
5. Fontes = `ComposicaoVarreduraJudicial::paraPessoa($tipo, $dono->id)['fontes']`, passadas pela
   `AplicabilidadeMatriz` (`Modo::EXECUCAO`). Tribunal que a matriz exclui (ex.: exige nome de PF)
   **não roda e não é cobrado** — o preço do item 6 é rateado só entre os que rodam, e o que não roda
   entra na resposta como `nao_executado` com o motivo.
6. **Preço** (um lugar só, usado pelo aceite E pelo orçamento — *chamada minha: `PrecoBuscaNacional`*):
   - cota MENSAL de consultas disponível → **R$ 0 e 1 unidade** (cota diária não cobre, 09/12/2026);
   - senão, assinante → `api.busca_nacional.preco_assinante` (2,90); avulso →
     `api.busca_nacional.preco_avulso` (3,90).
   - "Assinante" = o mesmo critério da faixa da API (`FaixaPrecoApi::ehAssinanteIntegrador`) —
     *chamada minha, para os dois produtos da API usarem a mesma régua*.
   - Acordo personalizado (cortesia, preço fixo, custo) **não** altera este preço — *chamada minha;
     mesma lógica do piso do canal: cortesia zera a tela, nunca a chamada de robô*.
   - O total é **rateado por tribunal** (`ratearFixo`, resto de centavos no mais caro) e esse rateio
     vai como `precosVenda` do job: o estorno por fonte que já existe devolve `total ÷ tribunais`
     sem código novo de estorno.
7. Débito único, lote com `origem = api` **e a marca do slug**, reserva de 1 unidade quando coberto,
   dispatch. Resposta `202` com `protocolo`, `estado`, `consultar_em`, `intervalo_consulta_segundos`,
   `escada_polling_s`, `alvo` (documento mascarado), `tribunais_previstos` (pesquisas) e
   `tribunais_distintos` (tribunais diferentes, desde 20/11/2026).

**Cota:** reservar **uma** linha de `franquia_consumos` para a busca (não uma por tribunal). Ela só
é estornada se **nenhum** tribunal entregar. A regra de grupo da Fase A (`estornarFontes`) já faz
isso quando as linhas são por fonte; o construtor escolhe entre reaproveitá-la ou reservar uma linha
única — o invariante é: **1 unidade por busca, devolvida só se a busca inteira falhar**.

⚠️ O TJBA PJe é extraordinário (fora da cota) na tela. Aqui **não**: com cota a busca inteira sai a
R$ 0. O preço da API é por busca, não por tribunal.

### 4. Reaproveitamento (R$ 0,30)

- Cria **lote novo** (protocolo próprio, aparece no extrato e no portal de chamadas como R$ 0,30),
  já `concluido`, com referência ao lote de origem. Copia a linha de `consulta_resultados` (sem
  rodar job, sem `FecharLoteService` de estorno).
- Débito `api.busca_nacional.preco_reaproveitado` (0,30), **sem cota**, para qualquer plano —
  *chamada minha*.
- A resposta diz que é reaproveitado: `reaproveitado: true`, `consultado_em` (do lote original) e
  `protocolo_origem`. ~~Tribunais que falharam na busca original saem como falha~~ — **superado em
  20/11/2026 pelo complemento**: se a guardada tem tribunal `falhou` que rodaria agora, a repetição vira
  busca REAL só desses tribunais (`ReaproveitamentoBuscaNacional::complemento`), preço = a parte deles
  na origem com piso de R$ 0,30, sem cota; o plano do lote novo leva `complementa` (origem) e `herdadas`
  (o que lá entregou), e a projeção lê os herdados da origem (`tribunais[].herdado`, preço 0,
  `complemento_de`). Nada é copiado: o job grava a linha por leitura-mescla-escrita e a cópia disputaria
  com ele. O complemento vale como base da próxima repetição. Orçamento cota igual (`motivo: complemento`).
- Só reaproveita lote **desta API** (busca da tela não conta) — *chamada minha: o resultado da tela
  pode ter sido uma seleção parcial de tribunais*.

### 5. Execução

- **Fila própria**, `api-busca` *(chamada minha)*, com worker próprio no compose. Motivo medido:
  `worker-api` é **um** processo; uma busca de 34 tribunais na fila `api` seguraria por 10–15 min
  toda chamada de R$ 0,19 atrás dela.
- 🔴 **Tempo de job.** O motor roda as fontes do alvo em sequência num job só, com teto de
  **900 s** (`retry_after` 1000 − 100). Nunca houve busca de 34 tribunais em produção; lotes de 14
  tribunais levaram de **78 s a 1.084 s** (lotes 525–603). Uma busca de 34 em job único **vai estourar**
  em litigante grande.
  **Recomendado:** fatiar a busca em vários jobs do mesmo lote (por sistema: esaj, eproc, projudi,
  PJe, TJBA, demais), fechando o lote quando o batch termina. 🔴 Hoje o estorno do job é
  `Cache::put("consulta_estorno:{lote}:{tipo}:{id}")` — **sobrescreve por alvo**; com duas fatias do
  mesmo alvo uma apagaria o estorno da outra. Fatiar exige chave por fatia (ou acumular) e o mesmo
  cuidado com `gravarRedeExecucao`. O construtor decide fatiar ou outra saída, mas o invariante é:
  **nenhum tribunal fica sem rodar ou sem estorno por estouro de tempo**.
- **Decidido no plano (11/11):** fatias em **cadeia** (sequenciais), não em paralelo.
  `PersistenciaCnpj::gravar()` lê e regrava `resultado_dados` da linha do alvo sem trava — duas
  fatias do mesmo alvo em paralelo apagariam o bloco uma da outra. Cada fatia ganha o próprio teto de
  900 s; paralelismo fica para depois da medição, e exige gravação atômica primeiro.
- Marca do lote: `resultado_resumo.api_slug` (sem delta de banco).

### 6. Acompanhamento (`GET /v1/consultas/{protocolo}`)

Lote com a marca desta API → ramo próprio:

- Em andamento: `202` com `intervalo_consulta_segundos` e, como bônus barato, `tribunais_concluidos`
  / `tribunais_previstos` / `tribunais_distintos` (leitura de banco, sem origem).
- Concluído: `200`, `data` sempre lista com **um** item:

```json
{
  "protocolo": "4711",
  "documento": "***0107",
  "tipo_pessoa": "PJ",
  "consultado_em": "2026-11-11T14:02:10-03:00",
  "reaproveitado": false,
  "resumo": { "tribunais_previstos": 34, "tribunais_distintos": 22, "tribunais_consultados": 32, "tribunais_com_falha": 2,
              "tribunais_com_processo": 3, "total_processos": 7 },
  "tribunais": [
    { "fonte": "tjsp_esaj_primeiro_grau", "tribunal": "TJSP", "grau": 1, "estado": "positiva",
      "total_registros": 5, "tem_mais_paginas": false, "relacao_limitada": false,
      "registros": [ { "processo": "…", "classe": "…", "assunto": "…", "orgao": "…",
                       "distribuicao": "…", "parte_consultada": "…" } ],
      "preco": 0.11, "estornado": false, "codigo": 200, "mensagem": "…" }
  ]
}
```

- `estado` por tribunal: `positiva` · `negativa` · `indeterminado` · `falhou` (estornado) ·
  `nao_executado` (a matriz não roda, nunca cobrado).
- `registros[]` é **um formato comum mínimo** (processo, classe, assunto, órgão, distribuição,
  parte consultada), derivado do `registros[]` de cada bloco gravado em `resultado_dados` — não o
  bloco cru de cada sistema, senão o integrador escreveria um parser por tribunal. Referência de
  normalização já existente: `FonteProcessual::dadosProcessoDe()`, que alimenta o acervo
  (`PersistenciaProcessos`), mas ela lê a resposta CRUA, que o lote não guarda — o mapeamento por
  sistema a partir do bloco é trabalho do construtor. *(chamada minha)*
- `header.price` = cobrado − estornado (líquido do ledger, como hoje).
- Nenhum nome de envelope dentro de `data` (§2 do padrão). Chave interna (`fonte`) sai como
  identificador estável, porque é o que o integrador usa para chamar o endpoint do tribunal e
  paginar — *chamada minha*.

### 7. Consumo, portal e webhook

`ConsumoApiService`, `ChamadasPortalApi` (nome e filtro por API) e `WebhookApiService::slugDoLote()`
leem a marca do slug primeiro. Sem isso o extrato mostraria "Processos TJSP 1º grau" para uma busca
nacional.

### 8. Onde mora a marca do slug

Campo no lote. Duas saídas, escolha do construtor:
- `resultado_resumo.api_slug` — sem migration, mas `FecharLoteService::fechar()` **reescreve**
  `resultado_resumo` e só preserva chaves listadas (`cnd_multiuf`, `telefone_direto`,
  `pedido_busca`); teria de entrar na lista;
- coluna `consulta_lotes.api_slug` — mais limpa e indexável; exige editar a migration existente +
  `ALTER` em produção + `docs/plataforma/schema.md` no mesmo commit (regra da casa: nunca migration
  nova).

### 9. Configuração

`config/api.php`, bloco `busca_nacional`: `preco_avulso` 3,90 · `preco_assinante` 2,90 ·
`preco_reaproveitado` 0,30 · `janela_reaproveitamento_h` 24 · `fila` `api-busca` ·
`em_voo.por_conta` 1 · `em_voo.global` 2 · `intervalo_consulta_segundos` 60 · `ceat_digital` `false` (env `API_BUSCA_NACIONAL_CEAT_DIGITAL`, §10) · `ceat_por_fatia` 8. 🔴 `em_voo.global` = processos do
`worker-api-busca` (`deploy.replicas: 2` no `docker-compose.yml`, desde 12/11): mudou um, mude o outro.

### 10. Justiça do Trabalho pela CEAT Digital (13/11/2026)

**Decidido pelo Felipe (13/11):** "pode seguir com a CEAT digital na busca nacional". A busca
processual dos TRTs (`trtN_pje_consulta_api_*`) é **só por número** — `consultaterceiros` aceita
CPF/CNPJ mas exige login de advogado ([medição](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md) §6).
A porta por documento que existe é a **CEAT**, e a digital sai pelo nosso caminho nos 24 TRTs
([CEAT direta](../camada-consultas/ceat-trt-direta.md)). A física fica fora: em 4 TRTs ela só sai pela
revenda (R$ 0,24), o robô é frágil em vários e o acervo é o legado.

- **Fonte:** `CeatDigitalTrtNacionalFonte`, 24 instâncias no `FonteRegistry`
  (`ceat_trt_digital_nacional_trt{N}`). Mesmo provider (`pje_certidoes`), captcha e parser da
  `ceat_trt_digital_direta`, com o **TRT fixo** em vez do da jurisdição do alvo. Gate = o da direta:
  tirá-la de `advocacia.fontes_publicas_liberadas` tira as 24 da busca.
- **Fora do catálogo** (`Contracts\FonteForaDoCatalogo`): não se vende sozinha e não entra na
  `ComposicaoVarreduraJudicial` (tela e dossiê intactos). A `AplicabilidadeMatriz` pergunta à própria
  fonte (`pronta`, `aceitaPessoa`, `aplicavelPara`); região sem egresso de pé vira `nao_executado`.
- **Plano:** `fontesPara` acrescenta as 24 **depois** da composição, só com
  `api.busca_nacional.ceat_digital` (env `API_BUSCA_NACIONAL_CEAT_DIGITAL`, **padrão `false`**).
  🔴 Ligar só depois de reiniciar os workers: as 24 chaves só existem no processo que subiu depois do
  deploy; antes disso a busca pediria fonte que o worker não conhece.
- **Fatias:** as CEATs vão em pedaços de `ceat_por_fatia` (8) no fim da cadeia — 24 × 9–29 s num job só
  passariam do teto de 900 s.
- **Resposta:** linha por TRT com `tribunal` = `TRT{N}`, `grau` **nulo** (a certidão cobre o tribunal
  inteiro), `registros[]` com `processo` e `orgao` (vara), até 500 por região (era 100 até 24/11/2026, e cortava a lista do TRT1 com 167 no #1170; 500 é o que o bloco grava); `total_registros` é o
  total da certidão e `relacao_limitada` avisa quando ela lista mais. `tem_mais_paginas` é sempre
  `false`: não há página a comprar, a relação inteira está na certidão. Nota pública "Justiça do
  Trabalho pela CEAT Digital" só com a chave ligada.
- **Preço:** inalterado (R$ 3,90 / R$ 2,90). O rateio passa a dividir entre ~55 tribunais em vez de
  31, e o estorno por região que falha segue o mesmo. Custo esperado: + R$ 0,36–0,48 de captcha
  (24 × R$ 0,015–0,02) e + banda residencial nos 12 TRTs que exigem.
- **Cobertura na doc:** os TRTs entram na **tabela** (rótulo "CEAT Digital", SP com TRT2 e TRT15) e
  no **mapa como marcador roxo** ao lado da sigla de cada estado, com item próprio na legenda
  ("Justiça do Trabalho (TRT) pesquisada"). A cor do estado segue dizendo TJ / só federal / nada —
  há TRT em todo estado, e pintar o contorno apagaria essa diferença (Felipe, 13/11: "adiciona como
  outra cor / elemento no mapa"). Validado em claro/escuro, desktop/celular, na página pública.
- Testes: `tests/Feature/Api/BuscaNacionalCeatDigitalTest.php` (12 casos).
- [x] Medida em 13/11 (amostra 8, abaixo) e **ligada** (`API_BUSCA_NACIONAL_CEAT_DIGITAL=true` no `.env`).
  🔴 Os `phpunit*.xml` (raiz, API e busca nacional) forçam a chave em `false`: o `.env` de produção é
  montado no `app-test`, e sem isso os testes de cobertura passam a ver os TRTs.

#### Amostra 8 — 13/11/2026 02:46, protocolo #1138 (CNPJ 63112970000107, conta 1, disparada pelo Felipe)

Coberta pela cota (R$ 0 cobrado). **57 tribunais** (33 da composição + 24 TRTs), 2 processos no
`worker-api-busca`.

| Etapa | Tempo |
|---|---|
| Fila | 2,2 s |
| Tribunais da composição (9 fatias) | 194,6 s |
| CEAT, 3 fatias de 8 | 183,4 s · 124,8 s · 112,1 s (teto do job: 900 s) |
| **Total** | **617 s (10 min 17 s)** · robôs ocupados 574,5 s |

- CEAT: **22 negativas, 2 falhas** — TRT12 (`retry` em 6 s, residencial) e TRT15 (`retry` em 0,2 s; o
  canário DataJud do TRT15 dava erro de rede no mesmo horário), ambos **estornados**. Média 17,5 s por
  região; mais lentas TRT4 (53 s) e TRT5 (51 s, código recusado uma vez).
- **Custo real R$ 0,705**: R$ 0,395 das 24 CEATs (21 × R$ 0,015 + TRT5/TRT23 R$ 0,03 + TRT16 R$ 0,02)
  e R$ 0,31 dos demais. Avulso a R$ 3,90 deixa ~R$ 3,19 de margem bruta.
- CPU: pico de 45% de um núcleo no `worker-api-busca`; os picos do `rpa-onr` no período eram de
  outra frente.
- Efeito colateral: `integracoes:sincronizar` criou linhas de saúde para as 24 chaves novas (painel
  de fontes próprias).

### 11. Acervo trabalhista antigo pela CEAT física (16/11/2026)

**Pedido do Felipe (16/11):** "comece pela CEAT física". O §10 deixou a física fora por três motivos;
dois se resolvem pelo recorte e o terceiro (acervo legado) é justamente o valor: o passivo trabalhista
anterior ao PJe não aparece na Digital.

- **Recorte:** só os TRTs cuja CEAT oficial NÃO é o app do PJe — `CeatTrtNacionalFonte::TRTS` =
  1, 2, 3, 5, 7, 11, 15, 18, 21. Nos outros 15 a física é o mesmo documento da Digital (estratégia `pje`
  da [CEAT direta](../camada-consultas/ceat-trt-direta.md)) e cobraria captcha duas vezes pela mesma relação.
- **Só caminho nosso:** `aplicavelPara` exige estratégia direta pronta (`CeatDiretaProvider::pronta`). Em
  16/11 isso dá **6 regiões**: TRT2 (sistema próprio, só físico, exige NOME), TRT3 (legado), TRT7 e TRT18
  (robô `rpa-ceat`), TRT15 (residencial) e TRT21 (AWS WAF + CapSolver). TRT1 (legado desligado), TRT5 e
  TRT11 (fora do robô) ficam `nao_executado`: a revenda paga nunca entra na busca.
- **TRT2 sem nome** (documento sem cadastro e sem `nome` na chamada) não roda e não cobra. **TRT18**:
  requerente = dono da conta, injetado no job por `SolicitanteConta`; sem CPF no perfil o provider recusa
  `fatal` sem cobrar e a busca estorna a parte do tribunal.
- **Fonte:** `CeatTrtNacionalFonte` (`ceat_trt_nacional_trt{N}`), estende a `CeatTrtDiretaFonte`; gate =
  liberação da `ceat_trt_direta`. O formato da busca (`registros[]`, `total_registros`,
  `relacao_limitada`) e o segmento CNJ vêm do trait `Concerns\CeatNacionalPorRegiao`, que a Digital também usa.
- **Plano:** depois da Digital, só com `api.busca_nacional.ceat_fisica` (env
  `API_BUSCA_NACIONAL_CEAT_FISICA`, **padrão `false`**; os `phpunit*.xml` forçam `false`). Fatias de
  `ceat_fisica_por_fatia` (2) — robô e residencial são lentos.
- **Resposta:** mesma linha do TRT (`tribunal` = `TRT3`, `grau` nulo), outra `fonte`. Processo já migrado
  para o PJe pode aparecer na Digital e na física. Nota pública "Acervo trabalhista antigo pela CEAT" só
  com a chave ligada; na tabela da doc o rótulo vira "CEAT Digital e física".
- **Preço:** inalterado (R$ 3,90 / R$ 2,90); o rateio divide por mais tribunais.
- Testes: `tests/Feature/Api/BuscaNacionalCeatFisicaTest.php` (10 casos).
- [x] Código no ar com a chave desligada; workers reiniciados (16/11).
- [x] Amostra real (16/11/2026, CNPJ 63112970000107, OK do Felipe), rodada no `worker-api-busca`
  pelo mesmo caminho do job: 6/6 `sucesso`, todas Negativa. Tempo: TRT2 6,6 s · TRT3 14,4 s ·
  TRT7 7,6 s · TRT15 25,3 s · TRT18 55,1 s · TRT21 28,2 s — 137 s em série; a pior fatia de 2
  (TRT18+TRT21) dá ~83 s, longe do teto de 900 s. Custo real em `provedor_custos`: R$ 0,062 (4
  captchas). TRT1/5/11 `nao_aplicavel`, como esperado.
- [x] Chave ligada em 16/11/2026 (`API_BUSCA_NACIONAL_CEAT_FISICA=true` no `.env`, `config:cache`
  em app, scheduler e workers, `queue:restart` com PIDs novos conferidos). Plano PJ vivo no
  `worker-api-busca`: 83 fontes, física TRT2/3/7/15/18/21.

### 12. Tela da busca na plataforma: mapa por estado (20/11/2026)

**Decidido pelo Felipe (20/11):** desenho "A · mapa por estado", aprovado no celular e no computador
entre três propostas (canvas de design apagado depois da aprovação). A tela genérica do
lote mostrava um card por pesquisa — ~97 cards.

- **Onde:** `/app/consulta/lote/{id}` de todo lote com a marca `api_slug` desta API (tela e API).
  `?visao=completa` mantém a tela de sempre (reconsulta, exportação, bloco cru de cada pesquisa).
- **Dado:** `App\Services\Api\BuscaNacional\PainelBuscaNacional::montar()`. O desfecho de cada pesquisa
  é o da API (`ProjecaoBuscaNacional::projetar`); o painel só acrescenta a **fila** (sem bloco nem erro,
  `semDesfecho()`), a pesquisa **rodando agora** (`fonte_chave` do cache `progresso:{user}:{tab}`) e a
  **UF** de cada pesquisa (segmento CNJ → `TribunalCnj::ufs`, TRT → `CoberturaBuscaNacional::ufsDoTrt`,
  recortado pelo `uf_escopo` do catálogo). Estados: `processo` · `nada` · `inconclusivo` · `pesquisando`
  · `fila` · `falhou`.
- **Quadrado da UF:** a grade 6×8 do mapa de cobertura. Cheio = achou processo (número = processos do
  TJ do estado; TRF e TRT cobrem a região e somariam o mesmo processo em várias UFs), contorno pulsando
  = pesquisando, tracejado = fila, "!" = alguma pesquisa não respondeu, pontilhado = nada pesquisado ali.
  Pontos: TJ · TRF · TRT na cor da esfera do catálogo.
- **Painel do estado** (abaixo do mapa no celular, à direita na coluna larga ≥ 880 px), **achados** com
  os processos da página 1 em `<details>` e **grupos recolhidos** (sem processo, inconclusivas, não
  responderam, na fila). Desde 23/11 (pedido do Felipe: "fica ruim demais os tribunais"), "Sem processo"
  e "Na fila ou pesquisando" mostram **uma etiqueta por tribunal**, agrupada por esfera (cor = ponto do
  mapa), graus juntos e grau escrito só quando parcial ("TJMG 2º grau"); quem está pesquisando vem
  primeiro, destacado. Inconclusivas e Não responderam seguem em linhas com o motivo. O número do resumo
  conta o que aparece ao abrir (tribunais ou pesquisas). Rótulo, número e etiqueta nunca quebram linha.
- **Polling:** `GET /app/consulta/lote/{id}/busca-nacional` (`app.consulta.lote.busca-nacional`) devolve
  só o corpo, a cada 5 s, e `X-Busca-Terminal: 1` encerra. O estado escolhido e os `<details>` abertos
  sobrevivem à troca. Rota própria porque a URL do lote com cabeçalho AJAX já é a página parcial do SPA.
- **Histórico de consultas (23/11):** a linha do lote lê o MESMO `PainelBuscaNacional::montar()` (uma
  leitura por busca nacional da página, ~10 ms) via `HistoricoConsultaPresenter::comBuscaNacional()`:
  badge "Busca nacional", "N pesquisas", título "X de N pesquisas" / "N processos achados" / "Nenhum
  processo", e contadores com processo · sem processo · inconclusivas · não responderam · na fila que
  somam TODAS as pesquisas (nenhuma some do resumo). O selo de status segue o `DesfechoLoteResolver` (é
  ele que o filtro usa). Menu da linha: "Abrir" (mapa) e **"Ver cada pesquisa"** (`?visao=completa`).
- Código: views `autenticado/consulta/busca-nacional`, `partials/busca-nacional-corpo`,
  `partials/busca-nacional-processos`; CSS `public/css/busca-nacional-lote.css` (só tokens `--ui-*`).
  Testes: `tests/Feature/Api/BuscaNacionalPainelTest.php` (8). Validado em captura: claro e escuro,
  celular (390 px) e computador (1366 px), em andamento e concluída, sem rolagem horizontal.

## Implementado — 11/11/2026 (no ar só para admin)

| Peça | Onde |
|---|---|
| Spec multi-fonte | `EspecificacaoBuscaProcessualNacional` + `Contracts\EspecificacaoMultiFonte` |
| Preço e cota | `Support\Api\PrecoBuscaNacional`, `FranquiaCota::cabeBusca/reservarBusca` (linha única `busca_processual_nacional`) |
| Aceite / orçamento | `BuscaProcessualNacionalController`, `OrcamentoBuscaProcessualNacionalController`; alvo pelo `ResolvedorAlvoApi` (extraído do `ExecutarConsultaController`) |
| Execução | `ExecutarLoteAvulsoService` com `api_slug`, `busca_nacional`, `fatias`, `fila`; cadeia por sistema (`FatiasBuscaNacional`) na fila `api-busca` (serviço `worker-api-busca`) |
| Estorno | chaves por fatia (`Support\Consultas\ChavesEstornoLote`); `FechamentoBuscaNacional` devolve tribunal que nunca rodou e a unidade quando nada entregou; pendência aberta fica com o valor |
| Janela de travado | `DesfechoLoteResolver::janelaMinutosDe` (90 min para a busca) |
| Acompanhamento | `ApiDoLote` + `ProjecaoBuscaNacional`; `/documento` responde 404; consumo, portal e webhook pela marca |
| Reaproveitamento | `ReaproveitamentoBuscaNacional` (documento em `busca_nacional.documento`) |
| Medição | `php artisan api:busca-nacional-relatorio {protocolo} [--json]`: fila, execução por sistema, fechamento, total, tempo ocupado dos robôs e, por tribunal, início, duração, desfecho e custo real |
| Tempo por fonte | `PersistenciaCnpj::iniciarFonte` + `gravar`: `_fontes_meta.<chave>.inicio` e `duracao_ms` em TODA consulta (retry soma as tentativas e guarda o 1º início) |
| Latência publicada | `LatenciaFonteService::medirApi('busca-processual-nacional')`: p50/p95 de `created_at` → `processado_em` das buscas reais (sem resultado guardado), mínimo de 20; a busca não entra na latência do endpoint de um tribunal |

Testes: `tests/Feature/Api/BuscaNacional*` (7 arquivos), rodados no banco próprio
`tests/phpunit-busca-nacional.xml` (`oficialdata_test_busca_nacional`). Deploy: `route:cache`,
`config:cache` em app/workers/scheduler, `docker restart` dos 5 workers com PID novo, `401` sem token.

## Medição antes de abrir

Uma busca por vez, **só com OK do Felipe a cada uma**, conta admin, CNPJ 63112970000107:

1. No host, amostrar CPU durante a busca:
   `while true; do docker stats --no-stream --format '{{.Name}} {{.CPUPerc}}' >> cpu-busca-N.txt; sleep 5; done`.
2. `POST /v1/consultas/busca-processual-nacional` com token da conta admin; acompanhar pelo protocolo.
3. `php artisan api:busca-nacional-relatorio {protocolo}`: tempo de cada etapa — fila (pedido → 1ª
   chamada), execução por sistema (fatia), fechamento (última gravação → lote fechado), total e tempo
   ocupado dos robôs —, e por tribunal início, duração, desfecho e custo real (`provedor_custos` do
   lote); mais cobrado, estornado e margem bruta. O aceite (`POST` → `202`) sai do `curl -w` e do log
   `API pública · chamada` (`duracao_ms`).
4. Registrar aqui. Daí saem `teto_hora`, `em_voo.global`, processos do `worker-api-busca` e o preço final.

### Amostra 1 — 11/11/2026 19:39, protocolo #1128 (CNPJ 63112970000107, conta 1, OK do Felipe)

Coberta pela cota da conta 1 (R$ 0 de saldo, 1 unidade, registro 166). 34 tribunais previstos, 1
processo no `worker-api-busca`, `em_voo.global = 1`. Nenhum processo achado (o CNPJ não tem ação).

| Etapa | Tempo |
|---|---|
| Aceite (`POST` → `202`, medido no `curl`) | 1,02 s |
| Fila (pedido → 1ª chamada) | 1,2 s |
| Execução (1ª chamada → última gravação) | 573,8 s |
| Fechamento (última gravação → lote fechado) | 0 s |
| **Total** | **575 s (9 min 35 s)** |
| Robôs ocupados (soma das durações) | 502,3 s |
| Polling | 10 consultas de 60 s, cada uma em ~0,1 s |

Por sistema, em sequência (um processo só, então o total é a soma):

| Sistema | Tribunais | Duração |
|---|---|---|
| e-SAJ | 9 | 5,8 s |
| eproc | 13 | 166,4 s (TJMS 1º 52,9 s; TRF6 1º 28,7 s) |
| Projudi TJPR | 2 | 233,5 s — **as duas falharam** (reCAPTCHA recusado por score, 3 tentativas) |
| Projudi TJGO | 1 | 10,8 s |
| TJMT | 1 | 0,8 s |
| PJe TJDFT | 2 | 0,2 s |
| SAJ TJBA | 2 | 1,1 s |
| PJe TJBA | 1 | 17,3 s |
| Projudi TJBA | 1 | 115,4 s — **falhou** (contagem pública ausente, 2 tentativas) |
| TRF4 | 2 | 17 s |

Desfecho: 30 negativas, 1 indeterminado (TJSP 1º grau em 0,2 s: "pelo menos um acervo não pôde ser
verificado"), 3 falhas — os três Projudi com captcha. **Custo real: R$ 0,66** (`provedor_custos`;
R$ 0,36 só nos três Projudi que falharam), contra os ~R$ 2,30 estimados. As três falhas abriram
pendência (#87–#89, reconsulta até 14/11), que gasta captcha de novo.

CPU (`docker stats` a cada 5 s, 83 amostras, VPS de 4 núcleos = 400%): `rpa-1` + `worker-api-busca`
média 21,6%, p90 108%, pico 206% de um núcleo. O host inteiro sem o scheduler ficou em média 54%,
com p90 de 157%. O pico do host, 351% às 19:40:03, foi do `scheduler-1` (238%) na virada do minuto,
não da busca.

**Leitura (1 amostra, não é p50):** o gargalo é tempo, não CPU. Com um processo, ~6 buscas/hora de
CNPJ, e o Projudi do TJPR sozinho é 40% do tempo. Proposta provisória: `teto_hora` 6 e
`em_voo.global` 1 até mais amostras; testar um 2º processo (as fatias rodariam em paralelo e o total
cairia perto da fatia mais lenta, ~4 min) olhando o `rpa-1` contra o `--cpus 1.5` dele. Preço: o
custo medido (R$ 0,66 + pendências) fica muito abaixo de R$ 2,90, mas é um CNPJ sem processo; falta
amostra com processo e com CPF.

### Amostras 2 e 3 — 11/11/2026 21:50 e 22:02, protocolos #1129 e #1130 (OK do Felipe)

Pedidas pelo Felipe para cobrir o que a amostra 1 não cobre: documento **com processo** (Brasil
Salomão, CNPJ 44.230.464/0001-60, matriz) e **CPF** (442.273.048-73). As duas rodaram em sequência,
pela API, com token de medição revogado logo depois (401). Conta 1 na cota (registros 167 e 168).

| | #1128 CNPJ nosso | #1129 Brasil Salomão | #1130 CPF |
|---|---|---|---|
| Tribunais previstos | 34 | 34 | 24 |
| Aceite (`POST` → `202`) | 1,02 s | 1,08 s | 0,79 s |
| Fila | 1,2 s | 1,8 s | 2,2 s |
| Execução | 573,8 s | 712,2 s | 470,8 s |
| Fechamento | 0 s | 0 s | 0 s |
| **Total** | **575 s** | **714 s** | **473 s** |
| Robôs ocupados | 502,3 s | 594,1 s | 385,2 s |
| Tribunais com processo | 0 | 9 (662 processos) | 1 (2 processos) |
| Falhas | 3 | 2 | 3 |
| Custo real | R$ 0,66 | R$ 0,575 | R$ 0,52 |
| CPU robôs (média · p90 · pico, % de um núcleo) | 21,6 · 108 · 206 | 24,1 · 126 · 196,5 | 24,1 · 96,8 · 294 |

- **#1129 (com processo):** TJSP 1º grau 615 processos (25 detalhados, `tem_mais_paginas`, 25,8 s),
  TJSP 2º 9 (64 s), TJMG 1º 12, Projudi TJPR 1º 8, TJGO 8, TJSC 1º 4, TJMT 3, TJDFT 1º 2, TJRJ 1º 1.
  O e-SAJ subiu de 6 s para 99 s e o eproc de 166 s para 195 s: processo achado custa tempo de
  detalhe. Falharam o Projudi TJPR 2º (reCAPTCHA) e o Projudi TJBA (contagem pública ausente).
- **#1130 (CPF):** o plano previu 24 fontes (10 a menos que para CNPJ). Só o TJSP 1º grau achou
  processo (2). Falharam o Projudi TJPR 1º e 2º (score do reCAPTCHA; página inicial sem resposta) e o
  Projudi TJBA.
- As falhas abriram as pendências #90–#94; somadas às #87–#89, eram 8 reconsultas até 14/11, todas
  encerradas em 11/11 junto com a saída dos Projudi da busca.
- O pico do host de 1.660% na amostra 3 é artefato do `docker stats` (o teto da VPS é 400%).

Atenção ao `resumo.total_processos`: é a soma de `total_registros`, a contagem que cada origem
declara. Na #1129 os 662 são 615 do TJSP 1º grau (contados pela origem, só 25 detalhados na página 1)
mais 47 dos outros oito tribunais; processos **entregues** na resposta foram 72.

**Leitura das três amostras:** os dois Projudi com captcha são o problema. O do TJPR levou 233, 214
e 212 s e entregou **1 dos 6 graus**; o do TJBA levou 115, 107 e 105 s e entregou **0 de 3**. Juntos
são 61%, 45% e 67% do tempo total e cerca de metade do custo real (R$ 0,36, R$ 0,26 e R$ 0,30), e
ainda abrem pendência que gasta de novo. Sem eles, a busca cairia para ~4–6 min com um processo só.
CPU continua sem ser o limite. O custo ficou entre R$ 0,52 e R$ 0,66, longe dos R$ 2,90 do
assinante, mesmo com processo achado.

### Amostra 4 — 12/11/2026 02:19, protocolo #1132 (Brasil Salomão sem os Projudi, OK do Felipe)

Mesmo CNPJ da #1129 (44.230.464/0001-60), com `nova_busca: true` para furar o reaproveitamento de
24 h, depois de tirar os Projudi do TJPR e do TJBA e de a busca deixar de pendurar.

| | #1129 (com Projudi) | #1132 (sem Projudi) |
|---|---|---|
| Tribunais | 34 | 31 |
| Total | 714 s | **380 s (6 min 20 s)** |
| Fila / execução / fechamento | 1,8 / 712,2 / 0 s | 1,2 / 378,9 / 0 s |
| Entregues | 32 (2 falhas) | **31 (0 falhas)** |
| Processos (contados / entregues) | 662 / 72 | 653 / 64 |
| Custo real | R$ 0,575 | **R$ 0,30** |
| CPU robôs (média · p90 · pico, % de um núcleo) | 24,1 · 126 · 196,5 | 39,1 · 155,6 · 212,4 |

Os 9 processos a menos são os 8 do Projudi do TJPR 1º grau (que tinha entregado na #1129) e 1 a
menos no detalhe do TJSP 2º. Por sistema: eproc 162 s, e-SAJ 97 s (TJSP 2º grau sozinho 65 s),
Projudi do TJGO 78 s, PJe TJBA 18 s, TRF4 17 s, o resto ~2 s cada. A CPU média subiu porque o robô
deixou de esperar captcha: o tempo agora é trabalho, não espera. Com 1 processo, ~9 buscas/h.

**Preço fixado** (Felipe, 12/11): R$ 3,90 avulso / R$ 2,90 assinante / 1 unidade de cota / R$ 0,30
no reaproveitamento. Custo real de R$ 0,30 numa busca com processo.

Achado na amostra: o `200` final da busca coberta pela cota dizia `billable: false`; corrigido no
mesmo dia (`true` enquanto a unidade não volta).

### Amostras 5–7 — 12/11/2026 02:38–02:52: paralelismo e vários clientes (OK do Felipe)

🔴 **Correção das amostras 1–4:** a coluna "CPU robôs" somava o `rpa-1` ao `worker-api-busca`, mas
**nenhum dos 8 sistemas da busca usa o Chrome do `rpa-1`** — todos são HTTP feito pelo próprio
processo PHP (eproc com captcha de imagem no 2Captcha). Os 25–65% do `rpa-1` são sessões gov.br e
outros robôs. O custo de verdade da busca é o do worker: **~7–12% de um núcleo em média, pico ~70%,
~150 MB por processo**.

| Amostra | Arranjo | Protocolo | Total | Entregues | Custo |
|---|---|---|---|---|---|
| 4 | 1 processo, 1 busca | #1132 Brasil Salomão | 380 s | 31/31 | R$ 0,30 |
| 5 | **2 processos**, 1 busca | #1133 Brasil Salomão | 351 s | 31/31 | R$ 0,30 |
| 6 | 2 processos, **2 buscas juntas** | #1134 Brasil Salomão | 390 s | 31/31 | R$ 0,33 |
| 7 | (a outra das duas) | #1135 CNPJ 63112970000107 | 239 s | 31/31 | R$ 0,34 |

- **2 processos não aceleram UMA busca:** as fatias são uma CADEIA de propósito
  (`ExecutarLoteAvulsoService`: "`PersistenciaCnpj::gravar` regrava a linha do alvo sem trava").
  Na #1133 cada sistema começou quando o anterior acabou. Paralelizar a busca exige trava por alvo
  na persistência (código de todas as consultas) — estimativa: 351 s → ~165–190 s.
- **2 processos aceleram VÁRIOS clientes, sem código:** cada busca é uma cadeia num processo. As duas
  buscas juntas terminaram em 7 min de relógio (sequencial seria ~10 min), sem falha e sem
  interferência (+3% a +10% de tempo cada). Os dois workers juntos: CPU média 9–12%, pico 76%,
  **300 MB de memória**. O limite de memória é o NÚMERO DE PROCESSOS, não o de clientes: o excedente
  recebe `429` pelo `em_voo.global`, sem cobrar e sem acumular. Arranjo pronto para vários clientes:
  N processos e `em_voo.global = N` (~9 buscas/h por processo).
- Estado deixado: 1 processo e `em_voo` 1/1 (o teste subiu para 2/2 só no `app-1` e voltou). **Fixado em
  2/2 no mesmo dia** (Felipe: "pode deixar configurado") — ver Log.

### Amostra 9 — 20/11/2026 03:06, protocolo #1149 (composição inteira, CNPJ 63112970000107, OK do Felipe)

Primeira busca com a composição de hoje: **97 pesquisas em 58 tribunais** (era 57 na #1138). Conta 1,
na cota (R$ 0 cobrado). Aceite 1,07 s.

| Etapa | Tempo |
|---|---|
| Fila | 2,1 s |
| Execução (21 fatias em cadeia) | 1.691,1 s |
| **Total** | **1.693 s (28 min 13 s)** · robôs ocupados 1.522 s |

Maiores fatias: CEAT Digital 3 × ~155 s (**470 s**, 28%) · eproc 17 tribunais **289 s** (TRF6 1º 37 s,
2º 60 s; TJTO 59 s) · SAJ TJBA **226 s com as DUAS falhando** (`615` "A API do TJBA não respondeu",
120 s + 105 s; em 13/11 levava 1 s) · CEAT física 204 s (TRT21 105 s) · PJe 146 s + 55 s (TRF3: a trava
de 90 s entre consultas atrasou o 2º grau ~50 s) · TJGO 88 s · TJRR 55 s.

Desfecho: **79 consultados, 18 falhas, 1 indeterminado** (TJSP 1º grau, igual às outras amostras).
- 🔴 **10 PDPJ com `601` "desabilitada ou tribunal não homologado"** (TJAM, TJPR, STJ e as 7 reservas
  por grau), em 0 s; TJES, TJPI e TJRS passaram. O aceite pôs as 10 no plano e o worker recusou.
  O `bootstrap/cache/config.php` dos workers foi regravado às 03:32, depois da fatia do PDPJ (03:17):
  hipótese = config antiga na memória do `worker-api-busca` (o bug do `config:cache` sem reinício). Não
  provado; refazer a busca com os workers de PID novo confirma ou derruba.
- SAJ TJBA 1º e 2º, TJSE eproc, TJAP PJe 1º e CEAT Digital TRT3/8/12/15: `615` da origem.

**Custo real R$ 0,937** (era R$ 0,705 com 57). Avulso R$ 3,90 → margem bruta ~R$ 2,96; assinante
R$ 2,90 → ~R$ 1,96.

CPU (`docker stats`, 259 amostras): `worker-api-busca` **2% de média, pico 81%**; a busca em si é
barata. O `rpa-1` passou a busca inteira **no teto** (média 157%, `--cpus 1.5`) por causa de dois Chromes
ociosos (GPU por software do `govbr-recuperacao` ~47% e do `pdpj-reserva` ~39% de um núcleo, contínuos),
e a ponte do TRF3/TJRN e o PDPJ dependem dele. Host (soma dos containers): média 218%, p90 320% de 400%.

**Leitura:** com 2 processos, ~2 buscas/h cada (**~4/h no total**). O tempo é cadeia, não CPU: soma das
fatias ≈ total. Fatias em paralelo (decisão 3 de "Em aberto") levariam o total para perto da maior
fatia (~5 min).

## Campanha de medição antes de abrir a todos (20/11/2026 →)

**Pedido do Felipe (20/11):** "mensurar o tempo de demora e tudo mais que precisamos antes de publicar pra
todos usarem", "mesmo que levem vários testes e mais alguns dias". Ao fim, dizer quais melhorias são
**realmente** importantes, com número. Autorizada como campanha; cada rodada fica registrada aqui.

**Alvos:** CNPJ 63112970000107 (casa), CPF do dono e, para medir o tempo de detalhar processo,
Brasil Salomão (CNPJ 44.230.464/0001-60, ~4 buscas) — **autorizado pelo Felipe em 20/11** (a CEAT
emite certidão em nome do alvo, por isso o OK explícito).
**Teto:** ~~24 buscas reais ou R$ 30~~ → **16 buscas ou R$ 15** de custo real (`provedor_custos`), o que vier antes (encurtada pelo Felipe em 21/11: "mais rápido e curto"). O piso é das 20 buscas reais de API em 30 dias que `LatenciaFonteService::medirApi` exige para publicar a latência: já há ~~13~~ **17** (amostras de 19–20/11 + campanha, contadas em 22/11 depois da R8b; p50 1.037 s, p95 1.773 s), faltam 3. Cada busca gasta
1 unidade da cota da conta 1 e sai com `nova_busca: true` (sem reaproveitamento).

| # | O que mede | Como | Meta |
|---|---|---|---|
| M1 | Tempo total p50/p95, CNPJ e CPF | ≥ 20 buscas reais, ≥ 4 dias, manhã/tarde/noite | latência publicada (`medirApi` exige 20) |
| M2 | Tempo e taxa de sucesso **por pesquisa** e por sistema | `api:busca-nacional-relatorio --json` de cada busca | lista de pesquisas que mais custam tempo ou falham |
| M3 | Custo real por busca | `provedor_custos` do lote | p50/máx contra R$ 2,90/3,90 |
| M4 | Concorrência | 2 buscas juntas (= `em_voo.global`), 2 rodadas | tempo de cada uma × sozinha; `429` da 3ª |
| M5 | CPU e memória | `docker stats` a cada ~5 s: workers da busca, `rpa-1`, host | teto de 40% da VPS |
| M6 | Caminho da plataforma | 2 buscas pelo catálogo (`DispararBuscaNacionalWeb`), tela §12 ao vivo | tela e lote iguais ao da API |
| M7 | Repetição | 1 reaproveitamento (R$ 0,30) e 1 complemento | preço e protocolo certos |
| M8 | Margem do job | maior fatia observada × ~~900 s~~ **1.000 s** (`DB_QUEUE_RETRY_AFTER`; a imagem não tem `pcntl`, então `--timeout` e `$timeout` não valem, ver Log 23/11); total × janela de 90 min | folga |

Sai daqui: `latencia_p50_s`/`p95_s` publicadas, `teto_hora`, `timeout_maximo_s`, `em_voo`, nº de
processos do `worker-api-busca` e a lista priorizada de melhorias.

**Cronograma** (aprovado pelo Felipe em 20/11, **encurtado em 21/11**: fim na segunda 23/11 em vez da
quarta 25/11). Fase 1 mede sem mexer; fase 2 aplica só as correções baratas (SAJ TJBA, PDPJ no aceite,
Chromes ociosos do `rpa-1`); fase 3 mede de novo, **em dia útil e horário comercial** — as 5 primeiras
da campanha foram todas de madrugada, noite ou sábado.

| Rodada | Quando | O quê |
|---|---|---|
| R3 | sex 20/11 21h | CNPJ casa (API) |
| R4 · R5 · R6 | sáb 21/11 | Brasil Salomão · CPF dono · **2 simultâneas** (casa + Brasil Salomão) |
| R7 · R7b | dom 22/11 ~9h | casa **pela plataforma** + tela ao vivo · **repetição** da casa pela API (R$ 0,30 ou complemento) |
| Fase 2 | dom 22/11 ~11h | correções baratas, TDD |
| R8 · R8b | dom 22/11 ~15h | CPF dono · casa (depois das correções) |
| R9 · R9b · R10 · R11 | seg 23/11 10h · 11h · 14h · 16h | Brasil Salomão · CPF dono · **2 simultâneas** (casa pela API + Brasil Salomão pela plataforma, porque a conta só abre 1 pela API) · CPF dono |
| Relatório | seg 23/11 ~17h45 | p50/p95, ranking, custo, concorrência, CPU, fim de semana × dia útil, limites propostos, melhorias |

Ferramentas (scratchpad da sessão, fora do git): `campanha/rodada.sh <rótulo> <alvo> [<alvo2>]` (alvo =
documento, `web:<doc>` ou `repete:<doc>`; recusa alvo fora dos três autorizados), `agregar.py`, `cpu.py`.
Token da campanha: id 49 da conta 1, vence 28/11; revogar no fim.

| Busca | Data | Alvo | Pesquisas | Total | Falhas | Custo real | Obs. |
|---|---|---|---|---|---|---|---|
| #1149 | 20/11 03:06 | CNPJ casa | 97 | 1.693 s | 18 (10 PDPJ `601`) | R$ 0,937 | amostra 9 |
| #1152 | 20/11 19:17 | CPF dono | 87 | 1.037 s | 20 (17 PDPJ `615` CNJ instável) | R$ 0,765 | nenhum `601`: workers com PID de 07:21 → reforça config velha em #1149. Repetem de #1149: SAJ TJBA 1º (135 s e falha), TJAP PJe 1º, CEAT TRT12. Maior fatia 180 s. `worker-api-busca` 4,5% média/118 MiB; `rpa-1` 158% média e **4,5 GiB de 4,5 GiB de memória** |
| #1154 (R3) | 20/11 21:07 | CNPJ casa | 97 | 1.713 s | 6: SAJ TJBA 1º e 2º, TJAP PJe 1º, TJPA (`503`, 242 s), CEAT TRT12 e TRT15 | R$ 0,905 | PDPJ 13/13 ok. Maior fatia 333 s (eproc). `rpa-1` 160% e 4.603 MiB (no teto). Em 3 buscas, SAJ TJBA falhou 5/5 e TJAP 1º 3/3 |
| #1156 (R4) | 21/11 09:13 | Brasil Salomão | **102** | 2.013 s | 20: 16 PDPJ `615` (CNJ instável), SAJ TJBA 1º e 2º, TJPA, CEAT TRT12 | R$ 1,005 | Composição mudou de manhã (outra sessão): + TJPR eproc 1º/2º, PDPJ TJMMG/TJMRS/TJMSP e TSE. **19 pesquisas com processo, 639 contados, 130 entregues.** Detalhar custa: TJSP 2º 64 s (8 s sem processo), TRF3 1º 81 s, TJGO 70 s. Maior fatia 355 s (eproc). `rpa-1` 156% e 3.558 MiB |
| #1157 (R5) | 21/11 15:17 | CPF dono | **91** | 1.050 s | 20: 17 PDPJ (CNJ não respondeu, ~1 s cada; TRF3 61 s), SAJ TJBA 1º (120 s), CEAT TRT12 e TRT15 | R$ 0,765 | Mesmo tempo da #1152 (1.037 s) com +4 pesquisas (TJMs SP/MG/RS e TSE pelo PDPJ). Nenhuma com processo; 2 inconclusivas: TJSP 1º (acervo do colégio recursal `cposgcr` em `retry`; o principal deu nada) e TJAL 2º (CPF começa com zero). Maior fatia 165 s (SAJ TJBA). TJAP 1º respondeu. `rpa-1` 160% e 3.736 MiB; `scheduler` com picos de 238% no meio da busca (host p90 336%) |
| #1158 (R6) | 21/11 21:07 | CNPJ casa | **103** | 1.457 s | 11: 8 PDPJ (CNJ), SAJ TJBA 1º (105 s) e 2º (135 s), CEAT TRT12 | R$ 0,950 | **15% mais rápida que a R3 (1.713 s) com 6 pesquisas a mais.** TJPA respondeu em 23 s (230 s na R3) e o `rpa-1` foi reiniciado às ~17h por outra sessão: CPU média 42% (160% antes), o que reforça a fase 2 (3). A fatia do SAJ TJBA levou 241 s para falhar duas vezes. TRF3 1º 105 s. Maior fatia de eproc 213 s |
| R6 · 2ª | 21/11 21:07 | Brasil Salomão | — | — | `429` no aceite, sem cobrança | R$ 0 | **Concorrência não se mede numa conta só:** `api.busca_nacional.em_voo.por_conta` = 1. E o `em_voo` só conta lote `origem = api`, e a busca da plataforma (`DispararBuscaNacionalWeb`) não passa por esse teto (~~cai na mesma fila `api-busca`~~ — errado, ver R7: roda nos `worker` gerais). R10 mede com 1 pela API + 1 pela plataforma |
| #1159 (R7) | 22/11 09:13 | CNPJ casa **pela plataforma** | 103 | 1.085 s | 18: 17 PDPJ (CNJ, ~0 s cada), CEAT TRT12 | R$ 0,950 | 25% mais rápida que a #1158 (mesma composição, sábado à noite). **SAJ TJBA respondeu nos dois graus** (1ª vez em 9). Tela §12 com dado vivo conferida (claro/escuro, computador/celular, sem rolagem lateral; no celular o "1 min" quebra em 2 linhas). 🔴 **Correção do achado da R6:** a busca da plataforma NÃO vai para a fila `api-busca` — os jobs rodaram nos `worker` gerais (fila `default`, `--timeout=600`, logs: 42 jobs em worker-1/2/3, 0 no `worker-api-busca`). Ela disputa os 3 workers das consultas de tela de todos os usuários, com fatias de até 355 s (~~e o teto do job ali é 600 s, não 900 s~~: errado, ver Log 23/11; o limite real é a reentrega em 1.000 s) |
| #1160 (R7b) | 22/11 09:31 | CNPJ casa, repetição pela API sem `nova_busca` | 103 | 1.244 s | 17: 15 PDPJ, CEAT TRT12 e TRT15 | R$ 0,962 | 🔴 **Não reaproveitou nem complementou: rodou a busca inteira.** A #1158 (12 h antes, 92 entregues) não "cobre" a composição de agora porque o TJTO 2º trocou de caminho (`pdpj_processos_tjto_g2` → `tjto_eproc_segundo_grau`): a reserva PDPJ "só onde falta" muda o conjunto de chaves, e `ReaproveitamentoBuscaNacional::recente()` compara CHAVE, não tribunal/grau. O cliente pagaria R$ 3,90 em vez de R$ 0,30. Lote da plataforma também não é reaproveitado pela API (só `origem = api`, de propósito?). Maior fatia 317 s |
| #1161 (R8, fase 3) | 22/11 15:17 | CPF dono | 93 | 1.058 s | 16: 13 PDPJ (CNJ, ~1 s cada), CEAT TRT12 e TRT15, TJRO PJe 2º (resultado perdido, ver obs.) | R$ 0,811 | **Igual à #1157 (1.050 s) e à #1152 (1.037 s).** O SAJ TJBA respondeu (0,8 s; 165 s de fatia na #1157), então a correção da fase 2 não foi exercida; os ~164 s ganhos foram comidos por TJSP 2º (124 s, era 8 s), CEAT TRT18 (118 s, era 50 s) e +2 pesquisas do TJPR eproc (fatia eproc 143 s). 🔴 **Resultado perdido:** o TJRO PJe 2º rodou (18:22:42–44 UTC, entre o TJMA 2º e o TJPE 1º) e não ficou nada dele no `resultado_dados`, nem o `_fontes_meta`; no mesmo segundo o `CapturarTelaOrigemJob` do TJCE 1º regravou a linha (`refresh()` → `save()` do JSON inteiro, sem trava) e o `PersistenciaCnpj::gravar` também lê e regrava o JSON inteiro: escrita perdida entre dois escritores. **1 de 10 buscas** (~~a #1156 perdeu a CEAT TRT2 do mesmo jeito~~: errado, corrigido em 23/11 — a CEAT física do TRT2 sai `nao_executado` em toda busca sem nome do alvo, por desenho). `rpa-1` de volta a 158% (42% na R6, logo depois do restart) e 4.273 MiB |
| #1162 (R8b, fase 3) | 22/11 15:35 | CNPJ casa | 103 | 1.434 s | 9: 8 PDPJ (CNJ), CEAT TRT12 | R$ 0,990 | 2% mais rápida que a #1158 (1.457 s) e 16% que a #1154 (1.713 s); mais lenta que a #1160 (1.244 s). SAJ TJBA de novo respondeu nos dois graus (0,8 s cada, fatia 1,6 s contra 241 s na #1158): **3ª vez seguida que o SAJ responde, então a fase 2 segue sem prova em produção** (só nos testes). O tempo foi para a fatia **eproc: 423 s, a maior da campanha** (213 s na #1158, 317 s na #1160), puxada pelo TJTO eproc 2º (168 s) e 1º (53 s), que entraram no lugar do PDPJ (47% do teto de 900 s do job). TJBA Projudi 108 s (44 s). `rpa-1` 160% média, pico 326%, 4.168 MiB; `worker-api-busca` 3,6%; host p90 301% |
| #1163 (R9, fase 3, **dia útil**) | 23/11 13:41 | Brasil Salomão | 102 | 1.678 s | **5**: 4 PDPJ (TJES, TJPI, STJ, TJPB 2º), CEAT TRT12 | R$ 0,973 | **17% mais rápida e 4× menos falhas que a #1156** (sábado: 2.013 s, 20 falhas). PDPJ 4 de 16 falhas (16 de 16 na #1156) e 3 com processo, depois da sonda nova das 8h28 (na hora da busca o CNJ ainda deu `503` em 16 de 28 pedidos; a repetição automática recuperou a maioria). SAJ TJBA respondeu (1,9 s; 271 s na #1156) — 5ª vez seguida, fase 2 ainda sem prova. TJPA 24 s (276 s). Mais lentas: TJAP PJe 203 s (154), CEAT TRT15 171 s (80). Maior fatia: eproc 382 s. Nenhum tribunal sem início (a CEAT TRT2 `nao_executado` é por desenho: física exige nome). Outra sessão rodou `config:cache` + `queue:restart` às 13h43 e 13h53: as duas fatias em voo terminaram, sem corte nem repetição; amostra válida. R9b (CPF) cancelada: a R9 só saiu às 13h41 (limite de uso do agente) e encavalaria na R10; o CPF em dia útil fica na R11. `rpa-1` 156%, 3.413 MiB; postgres média 16% (pico 102%); host p90 371% |
| #1164 (R10 · 1ª, fase 3) | 23/11 14:17 | CNPJ casa pela API, **junto com a #1165** | 103 | 1.360 s | **1**: CEAT TRT12 | R$ 0,980 | **A melhor da casa na campanha, mesmo com outra busca em paralelo:** 5% mais rápida que a #1162 sozinha (1.434 s, 9 falhas) e 7% que a #1158 (1.457 s, 11). **Zero falha no PDPJ** (CNJ com `503` em 17 de 49 pedidos nessa hora, 35%, contra 57% às 13h e 82% no dia 22; a repetição automática recuperou todos). Maior fatia 268 s. A concorrência não pesou na API porque a outra busca roda nos `worker` gerais |
| #1165 (R10 · 2ª, fase 3) | 23/11 14:17 | Brasil Salomão **pela plataforma**, junto com a #1164 | 102 | 1.873 s | 3: CEAT TRT12, TRT15 (digital) e TRT7 (física) | R$ 0,965 | 12% mais lenta que a mesma busca sozinha pela API (R9, 1.678 s, 2h antes). Onde perdeu: **57 s de fila** (a plataforma usa a fila `default` dos `worker` gerais; a API, 2 s), CEAT física TRT3 137 s (18 s na R9) e TJAP PJe 283 s (203 s): robôs compartilhados (`rpa-ceat`, ponte PJe) atendem uma busca por vez. 🔴 **Confirma o achado da R6/R7:** o `em_voo` não contou este lote (a API aceitou a #1164 na mesma hora): busca pela plataforma não passa pelo teto por conta nem pelo global de 2 (se ela tem guarda própria, não foi medido). `rpa-1` 164% média, pico 370%; host p90 357% |
| #1168 (R11, fase 3, **dia útil**, última) | 23/11 16:16 | CPF dono | 93 | **967 s** | 4: PDPJ TJPA, TJAP PJe 2º, CEAT TRT12 e TRT15 | R$ 0,780 | **A mais rápida da campanha:** 8% abaixo da #1157 (1.050 s, 20 falhas) e 9% da #1161 (1.058 s, 16). PDPJ 1 falha (17 na #1157, 13 na #1161). SAJ TJBA respondeu (0,9 s) — 6ª vez seguida; a fase 2 do SAJ segue sem prova em produção. Maior fatia 136 s. Nenhum tribunal sem início. **20ª amostra real de API em 30 dias: `medirApi` passa a publicar (p50 1.044 s, p95 1.728 s pelo mesmo SQL), quando o cache de 1 h vencer.** CPU não agregada: o `cpu.py` quebrou com leitura `--` do `docker stats` durante reinícios de outra sessão |
| #1169 (fora da campanha) | 23/11 16:23 | conta 1, plataforma (outra sessão) | 103 | 1.641 s | 2: TJAP PJe 2º, CEAT TRT12 | R$ 1,00 | Não entra nas médias. |
| #1170 (**1º cliente, cortesia**) | 23/11 16:38 | cliente da conta 140, plataforma | 103 | **5.012 s (84 min)** | **36, sendo 34 sem rodar** | **R$ 10,67** (R$ 8,96 em 6 tentativas falhas do TJBA PJe 2º) | Alvo com 341 processos no TJBA PJe 1º (846 s, R$ 1,32). A fatia passou de 1.000 s, foi reentregue em dobro e a reentrega seguinte cancelou o resto. Corrigido por outra sessão (Log 23/11); busca real depois: #1171. A 1ª tentativa (19:54 UTC, worker-1) morreu num `docker restart oficialdata-worker-1` às 17h01 (confirmado pela sessão html-ab, que o fez sem conferir job em andamento). Piorou, mas não é a causa: as entregas saíram às 19:54:04, 20:10:46, 20:27:26 e 20:44:06 UTC, uma a cada 1.000 s, então a etapa seria reentregue e dobrada de qualquer modo. Não entra nas médias: a campanha não tem alvo assim. |
| #1171 (prova da correção, OK do Felipe) | 23/11 22:53 | CNPJ casa, plataforma | 103 | **1.187 s (19 min 47 s)** | 2: CEAT TRT12 e TRT23 (origem) | R$ 1,085 | 22 fatias, batch 22/0 pendentes/0 falhas, toda fatia na 1ª entrega, 1 job por vez, trava solta ao fim (amostra a cada 30 s). TJBA PJe 1º falhou uma vez e a nova tentativa respondeu: falha comum segue retentável. **Não exercitou** reentrega nem "fatias não fecharam": o alvo não tem processo no TJBA. Não entra nas médias. |
| #1170 (**refação das 36 sem resultado**, OK do Felipe) | 24/11 00:52 | mesmo lote | 36 | **2.250 s (37 min 30 s)** | 6: TJAP PJe 2º, CEAT TRT3 física, TRT12, TRT15 e TRT23; TJAL 2º não aplicável (documento começa com zero) | R$ 3,565 (R$ 3,04 no TJBA PJe 2º) | 11 fatias, 0 falhas de fila. **Lote foi de 67 para 97 tribunais de 103.** Cliente: saldo, cota e nº de lotes iguais antes e depois. TJBA PJe 2º: 188 processos. **Primeira prova real da `TravaReentrega`:** a fatia do TJBA rodou 1.500 s (duas passadas), a fila a reentregou 9 vezes e nenhuma rodou em dobro. Lote ficou `finalizado` durante a refação: `concluido` descarta a fatia e `processando` seria expirado (lote com mais de 6 h). |

### Resultado da campanha (relatório final, 23/11/2026)

Relatório: <https://claude.ai/artifact/6fXaA9vMrtbtLY9okT6DRB> (privado do Felipe). **14 buscas em 3 alvos, R$ 12,738.** Nenhum dos alvos tem centenas de processos no TJBA PJe, e foi esse o caso que quebrou no 1º cliente (#1170): os tempos e custos abaixo valem para alvo pequeno e médio.

| | n | p50 | p95 | Tribunais com falha | Custo p50 / máx |
|---|---|---|---|---|---|
| CNPJ antes da fase 2 | 6 | 1.575 s | 1.938 s | 14,9% | R$ 0,95 / 1,01 |
| CNPJ depois | 4 | 1.556 s | 1.844 s | 4,4% | R$ 0,98 / 0,99 |
| CPF antes | 2 | 1.044 s | 1.049 s | 22,5% | R$ 0,77 / 0,77 |
| CPF depois | 2 | 1.012 s | 1.053 s | 10,8% | R$ 0,80 / 0,81 |
| API, composição atual | 12 | 1.397 s | 1.848 s | 12,5% | R$ 0,94 / 1,01 |

- **As correções não aceleraram a busca**; a queda de falhas veio do PDPJ. A do SAJ TJBA nunca foi exercida (respondeu nas 8 buscas desde 22/11 09:13). Fim de semana × dia útil: 15,8% × 3,2% de falhas, tempos dentro ou abaixo da faixa dos demais (n=4, confundido com a melhora do PDPJ).
- **Falhas:** 168, das quais **126 (75%) PDPJ**; das 42 restantes, 21 são CEAT TRT12 (14/14) e TRT15 (7/14).
- **Peso no tempo por busca:** CEAT digital 310 s (24%), eproc 255 (20%), PJe 221 (17%), CEAT física 144 (11%), Projudi 111 (9%), SAJ TJBA 90 (7%), outros 68, e-SAJ 42, PDPJ 39.
- **Concorrência:** 2ª pela API na mesma conta = `429` (R6). API + plataforma (R10): API sem perda (1.360 s), plataforma 12% mais lenta, 57 s de fila. O `em_voo` não conta a plataforma. 3 ou mais simultâneas não medidas; a única medida de duas juntas dá ~4/h.
- **CPU do host (4 núcleos = 400%):** 88–100% em R6/R7/R7b, 206–267% nas outras; compatível com a página da JUCEMG à frente (~1,1 núcleo), não provado que seja só ela. Estimativa sem ela, 2 buscas ≈ 130%, contra o teto de 160% (40%) da Hostinger. Não recomendo 3 sem medir.
- **Propostos:** `latencia_p50_s` 1.400 (publicado hoje 1.044: **8 das 20 amostras são de 11–13/11, com 24–57 pesquisas**), `p95_s` 1.900 (hoje 1.729); `teto_hora` 2/conta; `timeout_maximo_s` 5.400 (rever após alvo pesado); `em_voo` 1/conta e 2 global **contando a plataforma**; 2 réplicas do `worker-api-busca`.
- **Fatias em paralelo:** não agora. Estimativa (LPT sobre as fatias medidas, sem contenção entre robôs): 2 cadeias −50% (R9 1.666 → ~835 s), 3 −66%; a R10 mostrou contenção (CEAT física, PJe TJAP) e dobra os pedidos ao PDPJ.
- **Melhorias, em ordem:** (1) busca real com alvo pesado depois da correção da #1170 + limite de custo no TJBA PJe; (2) estorno de lote sem linha de resultado (`FecharLoteService::$nadaEntregue` exige `isNotEmpty()`; lote 1167, R$ 69,58); (3) PDPJ: limite de pedidos, pausa e alerta; (4) plataforma em fila própria e no `em_voo`; (5) CEAT TRT12/TRT15; (6) aba estática à frente após relogin da JUCEMG; (7) reaproveitar por tribunal e grau.
- **Falta para abrir** (a plataforma abriu em 30/12/2026, ver Log): API = 1, 2, 3 + limite de custo + latência com a composição atual + portão por conta. Plataforma = os mesmos + 4.

## Riscos conhecidos

- 🔴 **Preço vs custo.** Custo máximo declarado (`BuscaProcessual::custoDe`) da busca de CNPJ:
  **R$ 3,24**; piso com margem e impostos (`BuscaProcessual::piso`): **R$ 3,93** (CPF: R$ 2,76 /
  R$ 3,37). Captcha médio medido: R$ 1,56 (CNPJ) / R$ 1,08 (CPF). R$ 2,90 cobre a média, não o pior
  caso (TJBA PJe até R$ 1,60 sozinho). **Decisão (Felipe, 11/11):** medir o custo real de cada
  busca na medição (`provedor_custos` do lote) e só então fixar o preço.
- Job único estoura 900 s (§5).
- Uma busca ocupa robôs compartilhados com a tela; o teto de carga próprio (§3.3) é o que protege
  quem clica.

## Testes que o endpoint não sobe sem (Fase 8 + estes)

Rodar com `./vendor/bin/pest -c phpunit-api.xml`, flag de preço único ligada por `config()`:

- avulso R$ 3,90, assinante R$ 2,90, assinante com cota R$ 0 + 1 unidade; orçamento = aceite.
- 2 de N tribunais falham → estorno 2 × (total ÷ N); todos falham → estorno total + unidade de volta;
  1 entrega → unidade fica.
- tribunal excluído pela matriz não entra no rateio nem na cobrança.
- 24 h: segundo POST do mesmo documento → R$ 0,30, sem job; em andamento → mesmo protocolo, R$ 0;
  `nova_busca: true` → preço cheio e job; outra conta / 25 h / busca da tela → busca nova.
- `GET` do protocolo nacional não é lido como API de um tribunal; consumo e portal mostram o nome
  da busca nacional.
- não-admin toma 404 enquanto `somenteAdmin`.
- teto por conta → `429` sem cobrar.
- o motor de verdade (Fase 8): lote fatiado fecha uma vez e estorna certo.

## Pronto quando

- Testes acima verdes; `route:cache`; worker `api-busca` de pé e PID conferido após restart.
- Medição feita com OK do Felipe, números aqui e no ledger.
- Doc da API (spec, `/docs/busca-processual-nacional`, OpenAPI) gerada da spec.
- Fase B marcada no doc-mãe e no `docs/backlog.md`.

## Log

- [x] 2026-12-30 — **Aberta a todas as contas na tela** (Felipe). O gate `podeBuscaNacional()` virou o mesmo das fontes restritas: para fechar, `busca_processual_nacional` entra em `ADVOCACIA_FONTES_LIBERACAO_POR_CONTA` + `config:cache` (app e workers). A tela agora respeita `em_voo.global` (2) somando todas as contas, com fila e sem recusa (`DispararBuscaNacionalWeb::naFrente`); quem espera vê "Na fila". Até 50 documentos por pedido (`documentos_por_pedido`). Motivo obrigatório em toda porta, e saldo insuficiente responde 402 com os valores. A cortesia por conta virou só preço: esgotada, a conta segue com a busca pelo preço normal. A **API continua só para admin**.
- [x] 2026-12-20 — A composição nacional confirma a cobertura do TJPB pelo PDPJ e identifica consultas parciais por tribunal e grau.
- 2026-12-09 — Busca fora da cota DIÁRIA: na escada ela sai pelo preço (R$ 3,90), porque a unidade do dia (≈ R$ 0,16) não paga o TJBA PJe. Acordo de cota mensal segue gastando 1 unidade ([cota diária](../camada-consultas/cota-diaria.md)).
- 2026-12-03 — TJRJ, TJCE e TJAL também passam a ter a PDPJ combinada ao lado da própria (medições nos READMEs de cada tribunal).
- 2026-12-03 — TJMG passa a ter também a PDPJ combinada (`advocacia.pdpj_ao_lado_da_propria`): o eproc não tem o PJe não migrado. O total do tribunal não soma o que a base nacional repete ([TJMG](../../provedores/tjmg/README.md#log)).
- 2026-11-25 — **Filiais** ([spec](../../produtos/consulta-cnpj/filiais.md)): pela tela, várias buscas da mesma conta rodam em sequência (`ProcessarConsultaJob::$aguardaLote`, janela e prazo multiplicados pela posição na fila); cotação de N documentos pela mesma regra do débito (`PrecoBuscaNacional::totalPara`); conta só com cortesia recusa pedido acima do que sobra; tela do resultado mostra as buscas da mesma empresa e o total sem repetir CNJ (`EmpresaBuscaNacional`). A API não muda (um documento por chamada, teto `em_voo` próprio).
- 2026-11-24: **Tela de resultado, PDF e planilha no ar** (§13), com contagem sem repetição e BNDT fora do total do TRT; blocos do #1170 acertados sem consulta nova. Cliente ainda não avisado.
- 2026-11-24: 🔴 **Mensagem errada ao cliente do #1170** (18:05, rascunho meu): "100 de 103 tribunais" eram pesquisas, "1.828 processos" eram linhas repetidas, TRT15 era configuração nossa, e o link era o do polling (`/lote/{id}/busca-nacional`, corpo sem layout). Link corrigido: navegação (`Sec-Fetch-Mode: navigate`) redireciona para a tela (`BuscaNacionalPainelTest`). Correção do texto vai com o relatório novo, por decisão do Felipe.
- 2026-11-24: **#1170 revisado de ponta a ponta** (OK do Felipe, cliente não cobrado): TJBA PJe 1º 341 → 776 e 2º 188 → 193 (R$ 3,20 só nas janelas que faltavam), TJAP 2º, TRT3 física e TRT23 refeitos com sucesso, CEAT TRT1/TRT15 com a lista inteira (teto 100 → 500). Fica: 101 de 103 pesquisas (TRT15 digital resolvido à noite pela residencial, 95 ações), 62 tribunais, 17 com processo, **1.564 processos distintos** (1.923 linhas: o `total_processos` soma o mesmo CNJ em mais de uma fonte); falham TJAL 2º (portal cego para documento com zero) e TRT12 (recusa as duas saídas); 5 dias de out/2024 no TJBA 1º só por número ([ledger](../../provedores/tjba/smokes.md#2026-11-24-complementação-do-1º-grau-do-lote-1170-ok-do-felipe-teto-r-120)).
- 2026-11-24: **Causa da passada perdida do TJBA PJe 2º na refação do #1170** (R$ 1,48): TLS caiu numa ficha depois da partição paga, e a ficha derrubava a relação inteira. Corrigido (R$ 0, "ok" do Felipe); motivo de toda tentativa falha agora vai ao log ([ledger](../../provedores/tjba/smokes.md#2026-11-24-por-que-as-fatias-do-2º-grau-não-fecham)).
- 2026-11-25 — PDF da busca nacional com o logo do tribunal no título da seção, na tabela por tribunal e nos avisos (`LogoPdf`). Lote 1170: 2,4 s, 60 MB, 33 páginas, 1.564 processos iguais; pior caso (62 tribunais, 4.000 processos) 14 s e 126 MB.
- 2026-11-25 — PDF: "não há processo" virou "a busca não achou processo"; quadro "O que esta busca não alcança" (`AlcanceBuscaNacional::lacunas`: sistema de tribunal com acervo próprio que não rodou, com o motivo e se a base do CNJ cobriu; TRT, CNJ e revenda ficam de fora), filiais e segredo de justiça; "sem processo" em grade por Justiça com logo; CEATs arquivadas anexas no fim, em JPEG cinza 120 dpi (`AnexosCeatBuscaNacional`, teto de 100 páginas; o dompdf não junta PDF e a senha do download impede o `pdfunite`). Lote 1170: 105 páginas, 9,8 MB, 6,7 s, 94 MB; pior caso com 100 páginas anexas 18,5 s e 170 MB.
- 2026-11-25 — PDF, pedido do Felipe: lista incompleta (ex.: TJBA, 5 dias de outubro/2024) deixa de ser aviso amarelo e "(lista incompleta)" na tabela; vira uma linha pequena "Ressalva" sob a tabela por tribunal. O amarelo fica só para quem não respondeu. Logos recortados da borda branca (`images/orgaos/pdf/`) e centralizados na sigla (descem metade do lado, medido com a entrelinha 1,5); tribunal sem logo reserva o espaço.
- 2026-11-25 — A tela (`busca-nacional-resultado.blade.php`) segue o PDF: âmbar só para quem não respondeu, lista incompleta vira nota "Ressalva" sob "Onde há processo". Prévia 3 do 1170 (104 páginas, 9,8 MB) no WhatsApp do Felipe, mensagem 1577; cópia em `assets-privados/busca-nacional-1170/relatorio-busca-nacional-1170-previa3.pdf`. Nada ao Caio.
- 2026-11-25 — Processo na lista, PDF e tela: um campo por linha com rótulo (número e data; classe; "Assunto:"; "Órgão:" ou "Órgão no STJ:" quando o detalhe veio de outro tribunal), no lugar da linha única com "·" (pedido do Felipe). No PDF é um bloco só com `<br>`: um `<div>` por campo passou de 256 MB no pior caso. `MAX_DETALHES_PDF` caiu de 2.000 para 1.000 (o custo cresce com as linhas); pior caso com 4.000 processos e 100 páginas anexas: 188 MB, 19 s. 1170: 113 páginas. Tela validada em claro/escuro, computador e celular (headless).
- 2026-11-25 — PDF: o título solto "Só o número" virou grupo no estilo das varas, com contagem ("Sem classe nem vara informada (920)"; "Só o número neste PDF" quando o teto de detalhes cortou). Prévias 4 e 5 no WhatsApp do Felipe; nada ao Caio.
- 2026-11-25 — PDF (Felipe: "dar detalhe pro que ele acha"): o quadro "O que esta busca não alcança" saiu do meio; virou nota pequena e cinza "Alcance da busca" no fim, antes dos anexos, agrupada por motivo (`AlcanceBuscaNacional` passa a devolver `codigo`). Saíram também a frase do resumo e os asteriscos da grade "sem processo". 1170: 111 páginas. Prévia 6 no WhatsApp do Felipe.
- 2026-11-25 — Tela igual ao PDF: o grupo "Fora do alcance" saiu de "Demais tribunais"; virou `<details>` discreto "Alcance da busca" no fim da página. Texto único em `AlcanceBuscaNacional::notas()` (PDF e tela); cache do painel em `busca-nacional:alcance:v2:` por causa do `codigo` novo. Validado em claro/escuro, computador e celular (headless).
- 2026-11-25 — Felipe aprovou a prévia 6 para o Caio, com envio às 06:00 de 25/11 (timer de uma vez no host; script com destino, janela e sem repetição).
- 2026-11-24 — **Botão "Completar a lista"** (Felipe: "sim"): no painel da busca nacional e na visão completa, o tribunal com lista incompleta por período (PJe do TJBA) oferece buscar só os períodos que faltaram, por R$ 2,00 por grau, e junta no mesmo card; origem que falha devolve. Só na plataforma (na API não há onde clicar). Detalhe em `docs/plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md` §"Completar a lista".
- 2026-11-24 — **Orçamento por busca** (Felipe: "não pode exceder o que o usuário paga"): o que a busca gasta, repetições incluídas, cabe no que foi pago menos 15% e a reserva de R$ 0,95 dos outros tribunais; o resto é o limite dos dois graus do TJBA PJe (avulso R$ 2,37, assinante R$ 1,51, cota pela unidade do plano, cortesia como avulso). Acima disso a lista sai incompleta. Detalhe em `docs/plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md` §"Orçamento por consulta".
- 2026-11-24 — **Teto de gasto na repetição e PDPJ** (Felipe: "ok"): R$ 2,00 por fonte e alvo (`consultas.retry.auto.teto_gasto_reais`), 3 repetições no PDPJ e aviso `pdpj:vigiar-recusa`. Limite de ritmo e pausa do PDPJ **descartados por medição** (`docs/provedores/cnj/README.md`). Isso corrige os itens 1 e 3 das melhorias do relatório: o TJBA PJe já tinha teto por chamada. 9 workers com PID novo.
- 2026-11-24 — **Cortesia devolvida ao primeiro cliente** (Felipe: "sim devolve"): `API_BUSCA_NACIONAL_CORTESIA` de `140:2` para `140:3`, porque a #1170 falhou por erro nosso e a contagem só desconta lote em `erro`. Conferido em produção: 2 restantes.
- 2026-11-23 — **Campanha encerrada, relatório final publicado** (14/16 buscas, R$ 12,74/15; seção "Resultado da campanha"). 20 amostras de API: o `medirApi` publica p50 1.044 s / p95 1.729 s, **otimista** porque 8 das 20 são da composição antiga. Correções de afirmações minhas: limite dos workers é 1.000 s de reentrega (sem `pcntl`), não 600/900 s; perda de resultado foi 1 em 10 buscas; a busca do cliente teve 34 fontes sem rodar. Pendem decisão do Felipe: estorno do lote 1167, correção do fechamento, devolver a cortesia consumida, revogar o token 49 (vence 28/11).
- 2026-11-24 · **TJBA PJe 2º grau fecha (lote 1170 refeito).** `TjbaPjeProvider::coletar()` confere o total por ficha única, não por CNJ; detalhe e prova em `docs/provedores/tjba/smokes.md`. Refação do lote na tabela.
- 2026-11-23 · **Fatia em dobro e busca cancelada (lote 1170), corrigido.** A imagem não tem `pcntl`: `timeout` do job e `--timeout` do worker não valem, e quem limita é só o `retry_after` (1000 s). Restart às ~20:00 UTC matou a fatia do TJBA PJe; a volta das 20:10 passou dos 1000 s com os dois graus no mesmo job, rodou em dois workers (R$ 8,96 em falha) e a reentrega das 20:44 deu `MaxAttemptsExceeded`, que cancelou o batch com 33 fontes por rodar. Três mudanças: (1) `FatiasBuscaNacional` põe cada grau do `tjba_pje` numa fatia; (2) `RespostaProvider::semRetentativa`, usado só por "as fatias não fecharam o total", tira a falha do auto-retry e da pendência e estorna na hora; (3) `TravaReentrega`, trava de sessão do Postgres por uuid do job em `ProcessarConsultaJob`: reentrega com a original viva volta à fila em 60 s, depois de ela terminar sai sem encadear nem contar no batch, e worker morto solta a trava sozinho. A fatia vale pela janela da busca (`retryUntil`, `maxExceptions` 3), então reentrega não esgota tentativas. Testes: `ReentregaJobConsultaTest`. Busca real depois da mudança: #1171 (caminho normal; o caso longo do TJBA não).

- 2026-11-23 — **Busca nacional legível no Histórico de consultas** (§12, pedido do Felipe sobre o lote #1170): a linha dizia
  "Avulsa · 103 fontes", origem crua "consulta" e "4 irregulares". Agora badge **Busca nacional**, "N pesquisas", título
  com o progresso ou os processos achados e contadores no vocabulário da tela, somando todas as pesquisas; menu ganha
  **Ver cada pesquisa** (`?visao=completa`). Disparos da tela gravam `origem = consultas` (legado `consulta` com rótulo).
  `tests/Feature/Consultas/HistoricoBuscaNacionalTest.php` (4). Captura claro/escuro, 1440 e 390 px.
- 2026-11-21 — **TJPR eproc também por CPF**: laço fechado nos dois graus; CPF 91 → **93** pesquisas (CNPJ 103, 62
  tribunais). [Ledger](../../provedores/tjpr/eproc-smokes.md).
- 2026-11-21 — **TJPR eproc próprio por CNPJ** (`tjpr_eproc_{primeiro,segundo}_grau`): CNPJ 101 → 103 pesquisas, CPF 91 sem
  mudança (laço de CPF pendente). O PDPJ do TJPR segue no plano (acervo do Projudi). [Ledger](../../provedores/tjpr/eproc-smokes.md).
- 2026-11-21 — **TSE e os três TJMs entram pelo PDPJ: 58 → 62 tribunais** (CNPJ 101 pesquisas, CPF 91). Rito R$ 0
  (controle 100/100, nosso CNPJ `404`, CPF 3/3 em cada) e ligação no mesmo dia; `TribunalCnj` ganhou o J=9 (`9.13`/`9.21`/`9.26`,
  medido) e a cobertura trata `9.` como estadual (linha da TJM na UF). Fora agora: 27 TREs (PDPJ não filtra TRE — `404` com
  documento presente na tramitação), TST, STM e STF. [Ledger](../../provedores/cnj/smokes.md#2026-11-21--pdpj-rito-e-ligação-de-tse-tjmsp-tjmmg-e-tjmrs).
- 2026-11-20 — **Tela da busca na plataforma vira mapa por estado** (§12, desenho A aprovado pelo Felipe): `PainelBuscaNacional`, rota de polling `app.consulta.lote.busca-nacional`, `?visao=completa` preserva a tela antiga. 8 testes novos. `tests/phpunit-busca-nacional.xml` passou a forçar `API_BUSCA_NACIONAL_CEAT_FISICA=false` (a doc já dizia que todos forçavam; sem isso 8 testes de cobertura liam o `.env` de produção).
- 2026-11-22 — **Fase 2 da campanha.** (1) SAJ TJBA: 2º grau não repete a chamada que o 1º acabou de perder (mesma URL) e SAJ fora do auto-retry → falha custa ~45 s em vez de até 241 s por busca (`TjbaSajProvider`, `consultas.retry.auto.por_fonte`; `RetryAutoTetoPorFonteTest` agora aceita teto ABAIXO do global quando medido). (2) PDPJ: nada a mudar — `PdpjProcessosFonte::pronta()` já exige habilitado + jtr como o `PdpjProvider`; o `601` só apareceu na #1149 (config velha na memória do worker), zero nas 7 buscas seguintes. (3) Chromes do `rpa-1`: o GPU do `govbr-recuperacao` gastou 4,9 h de CPU em 17 h e o do `tjto-humano` 2,3 h, intermitente (0% e 8% na medição); listar as abas exige `connect` no Chrome do gov.br, que travou sem `targetFilter` — parado, nada fechado, aguarda o Felipe. (4) `scheduler`: picos de 100–275% no virar de cada minuto = 12 tarefas `everyMinute`, cada uma num `php artisan` novo; média ~21% de 1 núcleo com ou sem busca. Config cacheada em app, scheduler, worker-1/2/3, worker-api-1 e worker-api-busca-1/2; todos com PID novo.
- 2026-11-22 — **Fase 3, R8 + R8b** (#1161 CPF 1.058 s, #1162 casa 1.434 s; campanha em 10/16 buscas, R$ 9,04/15). SAJ TJBA respondeu nas duas: correção da fase 2 sem prova em produção ainda. Maior fatia subiu para 423 s (eproc, TJTO eproc 2º 168 s). Achado: **escrita perdida no `resultado_dados`** (TJRO PJe 2º na #1161; a CEAT TRT2 da #1156 era `nao_executado` por desenho, ver R9): `PersistenciaCnpj::gravar` e `CapturarTelaOrigemJob` leem e regravam o JSON inteiro sem trava. Sem mudança de código nesta rodada.
- 2026-11-22 — **Escrita perdida corrigida** (OK do Felipe, noite de 22/11): os escritores da linha leem com `FOR UPDATE` dentro de transação ([regra 14 da camada de consultas](../camada-consultas/README.md)). Prova em produção: nenhum tribunal sem `inicio` nas buscas da segunda (R9–R11).
- 2026-11-22 — **Chromes do `rpa-1`, abas listadas** (OK do Felipe; só `Target.getTargets` pelo `conectarPorPerfil`, sem anexar em aba): `:90` (`govbr-recuperacao`) tem 6 abas estáticas (JUCEMG certidão, PDPJ portal ×3, PDPJ consulta criminal, CCC/SVRS); `:96` (`tjto-humano`) 1 aba, login do eproc 1º grau (deslogado). Amostra de 30 min por `/proc`: `:96` média 12% de 1 núcleo, pico 92%, a cada 2 min = keep-alive do `tjto-atendente` abrindo aba nova por grau (`Date.now()-ultimo>120000`); `:90` média 1%, pulso a cada 5 min (`govbr-manter`). O GPU do `:90` acumulou 11,5 h de CPU em ~27 h, mas parou de girar sozinho entre 20h04 e 21h07 (`rpa-1` 155% → 13%), antes de qualquer conexão: causa não pega em flagrante; vigia por `/proc` com foto no pico até seg 10h. Nada fechado.
- 2026-11-23 — **Grupos da tela em etiquetas por tribunal** (§12, pedido do Felipe): "Na fila" de 89 linhas vira ~50 etiquetas por esfera; rótulo/contador sem quebra (contador em pílula; "Não responderam, sem cobrança" → "Não responderam" + "Não foram cobradas." dentro do grupo). Só `partials/busca-nacional-corpo` e `busca-nacional-lote.css`; `PainelBuscaNacional` intocado. Captura claro/escuro em 320, 390 e 1440 px (lotes #1168 e #1169); 8 testes verdes. Na mesma rodada, faixa de andamento: número e rótulo dos três totais na mesma linha (no celular, uma caixa só com um total por linha) e duração ("15 min") sem quebra.
- 2026-11-23 — **Primeiro cliente pela plataforma, em cortesia** (Felipe: Caio, conta 140, teto de 2 buscas). `App\Support\Api\CortesiaBuscaNacional` + `config('api.busca_nacional.cortesia')` (env `API_BUSCA_NACIONAL_CORTESIA=conta:buscas`): enquanto sobra cortesia, `User::podeBuscaNacional()` abre a busca para a conta e `PrecoBuscaNacional::cotar()` sai R$ 0 com `motivo = cortesia`, sem gastar a cota do plano; conta só busca não em `erro`. Acordo personalizado não serve (não muda o preço da busca, por decisão). Teste `tests/Feature/BuscaNacional/CortesiaBuscaNacionalTest.php`; 63 testes vizinhos verdes. Fechar = tirar a conta do env + `config:cache`.
- 2026-11-23 — **Causa do GPU do `:90` achada:** a página da JUCEMG na FRENTE custa ~1,1 núcleo (SwiftShader). O vigia pegou o relogin automático da JUCEMG à 01h09 (captcha resolvido na aba trazida à frente por `govbr-relogar-certificado.mjs`); depois dele a JUCEMG ficou na frente e o processo de vídeo rodou a 115–120% a noite toda. Com OK do Felipe, um clique na aba do PDPJ (`x11-toque --clicar`, sem conexão CDP, nada fechado) levou o processo de vídeo a 0% em 10 s e o `rpa-1` de 146% para 18%. Volta a cada relogin da JUCEMG (~10 h); correção proposta: devolver uma aba estática à frente depois do relogin. TJTO (aba de fundo): noite com média de 13,6% e 1,7 travamentos/h (1,3/h na véspera), ganho não comprovado no total; mantido.
- 2026-11-21 — Campanha encurtada (Felipe: "mais rápido e curto e direto"): teto 14 buscas/R$ 15, fim seg 23/11; fase 2 no domingo e fase 3 em dia útil comercial (fim de semana pode mascarar carga dos tribunais).
- 2026-11-20 — Amostra 9 (#1149, OK do Felipe): composição inteira, 97 pesquisas, **1.693 s**, 79/97, R$ 0,937; 10 PDPJ em `601` com suspeita de config velha no worker; `rpa-1` no teto por Chromes ociosos.
- 2026-11-20 — **API serve o que de fato aconteceu.** (A) PDPJ com 503 do CNJ e sessão válida não sai mais do plano nem da documentação: `PdpjTransporte::sessaoValida()` decide o plano, `disponivel()` decide a fila; a consulta falha rápido como `retry` (615, sem cobrança, mensagem dizendo que é o CNJ) e entra no auto-retry de 2 tentativas (15 s, 30 s) que já existia para toda fonte. Antes, os 6 cards + reservas sumiam da resposta sem aviso. (B) Repetir com tribunal falhado = complemento (§4). (C) Já existia: `consultas.retry.auto`. Testes: `PdpjProcessosTest` (503 com sessão válida), `BuscaNacionalAceiteTest` (3 de complemento; fixture `buscaAnterior` agora responde por todo tribunal do plano).
- 2026-11-18 — TJES, TJPI e TJRS (`pdpj_processos_*`, base do PDPJ/CNJ filtrada por tribunal, R$ 0) entram só no CNPJ, 1º e 2º grau juntos. Somem do plano sozinhos se a sessão gov.br cair. Composição: 88 pesquisas CNPJ em 27 estados, 70 CPF em 26; TJ por CNPJ em 25 UFs (faltam AM e PR). [CNJ](../../provedores/cnj/README.md#pdpj-fonte-por-tribunal--18112026).
- 2026-11-18 — TJAM e TJPR pelo mesmo PDPJ (`pdpj_processos_{tjam,tjpr}`), só CNPJ. Composição: 90 pesquisas CNPJ, TJ em **27 UFs**; CPF inalterado (70 pesquisas, 26 estados). Mesmo dia: CPF liberado nos cinco `pdpj_processos_*` após laço fechado 15/15 → CPF em 75 pesquisas, 27 estados, TJ em 22 UFs. STJ pelo PDPJ (`pdpj_processos_stj`, CPF e CNPJ) → 91 pesquisas CNPJ, 76 CPF; não vira linha na tabela de cobertura, que é por UF. PDPJ de reserva (22 TJs + TRF1–6, só onde falta fonte própria; `paraPessoa` recebe `fontes_fora`): CPF 83 pesquisas com TJ nas 27 UFs; CNPJ inalterado. Teste do TJBA em `fontes_fora` corrigido (voltou em 16/11). Reserva por grau no mesmo dia: CNPJ 97, CPF 87. [Ledger](../../provedores/cnj/smokes.md#2026-11-18--pdpj-tjam-e-tjpr-pelo-laravel-de-produção).
- 2026-11-16 — Projudi do TJBA de volta à busca (CPF e CNPJ): o vazio da origem não era reconhecido e o ticket do captcha, resolvido noutro IP, derrubava a sessão; sessão e captcha agora pela residencial. `nao_encontrado` em 53,6 s no CNPJ da casa. TJPR segue em `fontes_fora`: 4 tokens recusados por score (residencial, mobile, v3, `temCaptcha`). Composição de hoje: 77 fontes CNPJ, 64 CPF. [TJBA](../../provedores/tjba/smokes.md) · [TJPR](../../provedores/tjpr/scmpp-smokes.md).
- 2026-11-16 — TJPB 1º grau (`tjpb_pje_primeiro_grau`) entra no CNPJ, pela ponte com o desafio do Cloudflare resolvido no Laravel (~US$ 0,0075 quando aparece). 21 UFs com TJ por CNPJ.
- 2026-11-16 — TJRN 1º e 2º grau (`tjrn_pje_*`, PJe 2.x pela ponte do navegador) entram no CNPJ. Monitoramento liga 1º↔2º grau do TRF3 (famílias `pje_legado`/`pje_consulta_publica`).
- 2026-11-16 — TRF3 2º grau (`trf3_pje_segundo_grau`, API PJe 2.x pela ponte do navegador) entra no CNPJ: SP e MS com 1º e 2º grau federal.
- 2026-11-16 — JFES e 2º grau do TRF2 entram no CNPJ (positivo Vale: 401 e 579). Busca por CNPJ cobre as 27 UFs.
- 2026-11-16 — TRF2 1º grau da JFRJ (`trf2_eproc_rj_primeiro_grau`) entra no CNPJ (RJ). Cobertura passa a respeitar o `uf_escopo` do catálogo (o segmento `4.02` pintava ES, que a busca não pesquisa); chave do cache `v4`. [ledger](../../provedores/trf2/smokes.md).
- 2026-11-15 — TRF3 1º grau (`trf3_pje_primeiro_grau`) entra só no CNPJ (SP e MS), por navegador; uma pesquisa por consulta e trava de 90 s entre consultas, que pode atrasar a fatia do TRF3 até 120 s ou devolvê-la como falha estornada. [ledger](../../provedores/trf3/smokes.md).
- 2026-11-15 — TRF5 2º grau (`trf5_pje_segundo_grau`, PJe, CPF e CNPJ) entra na composição: federal em AL, CE, PB, PE, RN e SE. 1º grau do TRF5 fora (origem lista uma linha). [ledger](../../provedores/trf5/smokes.md).
- 2026-11-13 — CEAT Digital dos 24 TRTs entra na busca (§10); medida (#1138: 617 s, 22/24, R$ 0,705) e ligada; marcador roxo de TRT no mapa da doc.

- 2026-11-11 — Desenho escrito a partir das decisões do Felipe (brainstorming) e aprovado.
- 2026-11-11 — Preço provisório; preço final sai do custo real medido (Felipe).
- 2026-11-11 — Implementado em TDD (57 testes novos), deploy feito, rotas só para admin. Falta a medição.
- 2026-11-11 — Revisão final, 6 correções (68 testes): fatia que não liquidou estorna o tribunal mesmo
  com erro gravado (`composicao_fatias` + chave existente no cache); fatia que chega com o lote fechado
  não roda; janela do lote = fatias × `retry_after` (≈ 177 min no CNPJ); `em_voo.global = 1` enquanto
  houver um processo; cadeia que falha fecha o lote na hora (`catch`); reaproveitamento só de busca
  que entregou e que cobre os tribunais de agora; fatia não carimba INDISPONÍVEL em tribunal de outra;
  job de payload antigo sem `fatia` não quebra. Menores adiados em "Pendências antes de abrir".
- 2026-11-11 — Tempo de cada etapa (Felipe: "mensurar o tempo sempre, pra saber quanto demora cada
  etapa e o total"): `_fontes_meta.<chave>.inicio`/`duracao_ms` em toda consulta; relatório com fila,
  execução por sistema, fechamento, total e tempo ocupado; latência publicada da busca pelas buscas
  reais (mínimo 20) e a busca fora da latência dos endpoints por tribunal. Doc pública: a paginação
  "no endpoint daquele tribunal" vale só onde o tribunal tem endpoint próprio.
- 2026-11-11 — Amostra 1 de medição (#1128, OK do Felipe): 575 s, 34 tribunais, 3 falhas (Projudi
  TJPR ×2 e TJBA), custo real R$ 0,66, CPU dos robôs média 21,6% de um núcleo. Achado: tribunal
  pendurado aparece estornado sem ter sido (em "Pendências antes de abrir").
- 2026-11-11 — Amostras 2 e 3 (OK do Felipe): Brasil Salomão #1129, 714 s, 662 processos em 9
  tribunais, R$ 0,575; CPF #1130, 473 s, 24 tribunais, R$ 0,52. Projudi TJPR e TJBA: 45–67% do tempo,
  ~metade do custo, 1 de 9 graus entregues nas três amostras.
- 2026-11-11 — Projudi TJPR (1º e 2º) e TJBA **fora da busca da API** até serem consertados (Felipe:
  "tira esses projudi que estão falhando por hora até arrumarmos"). `api.busca_nacional.fontes_fora`
  (env `API_BUSCA_NACIONAL_FONTES_FORA`, vírgula), aplicado em `fontesPara()` — aceite e orçamento
  concordam. Ficaram 31 fontes para CNPJ e 21 para CPF. A tela e o dossiê seguem a composição inteira.
  Devolver = tirar a chave da env + `config:cache` em app, scheduler e TODOS os workers (o
  `worker-api` e o `worker-api-busca` têm cache próprio) + reiniciar e conferir o PID.
- 2026-11-11 — `resumo.processos_entregues` (detalhados na resposta) ao lado de `total_processos` (o
  que as origens contam), pedido do Felipe ao ler os 662 do #1129 (são 72 entregues). As 8 reconsultas
  dos Projudi das amostras (#87–#94) foram encerradas pelo `PendenciaService::estornar` (R$ 0 retido;
  a resposta já dizia "estornado").
- 2026-11-12 — Pedido do Felipe ("corrija o tribunal que fica esperando nova tentativa … ajusta"):
  busca não pendura mais (falha estorna na hora) e os 9 menores da revisão resolvidos — ver
  "Pendências antes de abrir". Workers reiniciados com PID novo; smoke `401`.
- 2026-11-12 — Amostra 4 (#1132, Brasil Salomão sem Projudi): 380 s, 31/31, R$ 0,30. Preço fixado em
  R$ 3,90 / R$ 2,90. `200` da busca na cota passou a dizer `billable: true`.
- 2026-11-12 — Amostras 5–7: 2 processos não aceleram uma busca (cadeia de propósito), aceleram
  vários clientes sem código (2 buscas juntas em 7 min, 300 MB). CPU das amostras 1–4 corrigida: a
  busca não usa o `rpa-1`. Estado deixado: 1 processo, `em_voo` 1/1.
- 2026-11-12 — Fixado para vários clientes (Felipe): `worker-api-busca` com `deploy.replicas: 2` no compose
  e `em_voo.global` 2 (`por_conta` segue 1). Réplicas `-1` e `-2` no ar, `config:cache` em todos os
  containers, `queue:restart` com PID novo em todos os workers; suíte da busca 94/94; smoke `401`.
- 2026-11-12 — Seção **Cobertura** na doc (mapa do Brasil + tabela, CNPJ | CPF, clique filtra), pedido do
  Felipe. Validada em captura: público e portal, claro e escuro, computador e celular. 141 testes verdes.
- 2026-11-19 — Mesmo mapa no **card do catálogo de consultas** (pedido do Felipe): pílula "Mapa" ao
  lado do estado abre o modal `cobertura-nacional-modal`, carregado sob demanda em
  `/app/consultas/cobertura/nacional` (partial `autenticado/partials/cobertura-busca-nacional`, que inclui o
  `cobertura-tribunais` com `$coberturaEmModal`). Botões de cobertura de todos os cards viraram pílula
  "Mapa"/"Lista" da altura dos selos (toque de 44px por `::after`); modais de cobertura (TRF, CEAT, CND
  municipal, ONR) trocaram hex fixo por tokens `--ui-*` e os mapas ganharam preenchimento mais forte no escuro.
  Validado em captura: claro e escuro, computador e celular.
- 2026-11-19 — Modal do card refeito como **"Modal A — estado primeiro"** (Felipe escolheu entre 5
  propostas): com os 27 estados no TJ, mapa verde + tabela de 82 linhas não respondia nada e CNPJ | CPF
  não mudava a tela. Agora: grade de quadrados (1 por UF, 3 pontos = Estadual/Federal/Trabalho), select
  de estado e painel por UF com TJ · TRF · TRT, grau ou CEAT, "temporariamente fora" e CNPJ ≠ CPF quando
  difere. Não inclui mais `cobertura-tribunais` (a doc segue com ele). CSS `public/css/cobertura-nacional-modal.css`
  (só tokens). Teste novo em `tests/Feature/Consulta/BuscaNacionalConsultasTest.php`. Validado em
  captura: claro e escuro, computador e celular.
- 2026-11-20 — Doc da API com o **mesmo mapa do catálogo** (pedido do Felipe: telas harmônicas). Miolo do
  Modal A extraído para `autenticado/partials/cobertura-busca-nacional-mapa` (modal e doc incluem o mesmo;
  na doc sem o link "ver lista completa"). Saíram da doc o mapa IBGE, CNPJ | CPF e o filtro por clique.
  **Lista completa** refeita: agrupada por estado (`<tbody>` por UF, "N de 3 justiças"), chip TJ/TRF/TRT na
  cor do mapa, colunas Tribunal · CNPJ · CPF, "Não pesquisado" no lugar de "—" e filtro por estado/tribunal.
  Validado em captura: claro e escuro, computador e celular.
- 2026-11-20 — **Seletor CNPJ | CPF de volta ao mapa** (pedido do Felipe: diferenciar PJ e PF), nas duas
  telas (partial único). Pontos, resumo, selo e painel saem em duas versões `data-cobnac-tipo`; a raiz
  `data-cobnac-ver` (começa em PJ) escolhe a visível só por CSS. O painel diz o tribunal que roda só no outro
  documento ("TJRN: só por CNPJ"). A diferença agora existe e OSCILA: com o PDPJ fora (`status*.json` com
  `ok:false`), CPF perde o TJ em AM, PA, PB, PI, PR, RN, RR, RS, TO e ES, e o TRF em ES, RJ, SP e MS (84 × 70
  pesquisas); com o PDPJ no ar a reserva cobre quase tudo (97 × 87). Testes nos dois arquivos de cobertura.
  Validado em captura: claro e escuro, coluna estreita (doc/celular) e larga (modal).
- 2026-11-20 — **Pesquisas ≠ tribunais** (Felipe: "97 tribunais? o Brasil não tem só 92?"). O card do
  catálogo dizia "97 tribunais pesquisados": eram 97 PESQUISAS (67 TJ/TRF/STJ por grau e sistema + 24 CEAT
  digital + 6 física) em **58 tribunais** dos 92 (fora: 27 TREs, 3 TJMs, TST, TSE, STM, STF). Card agora
  "N pesquisas em M tribunais"; resumo do mapa (catálogo e doc) idem. API: campo NOVO `tribunais_distintos`
  no orçamento, no `202` do aceite e do acompanhamento e em `resumo` — aditivo, sem renomear
  `tribunais_previstos` (que segue contando pesquisas, agora descrito assim na doc). STJ (`3.00`) entrou no
  `TribunalCnj`: a resposta dizia `"tribunal": "3.00"`. Medido no mesmo dia, 02:34: PDPJ principal e reserva
  com `sonda respondeu 503` → 84 pesquisas em 52 tribunais (CNPJ), 70 em 45 (CPF).

## §13 Resultado na tela, PDF e planilha (24/11/2026)

Protótipo aprovado pelo Felipe. Terminada a busca, a mesma tela (`/app/consulta/lote/{id}`) troca o mapa ao vivo pelo resultado.

- **Fonte única:** `ResultadoBuscaNacional::montar()` (tela, PDF e planilha), sobre a `ProjecaoBuscaNacional`. 🔴 Cada processo conta UMA vez, no tribunal do próprio número CNJ: o #1170 tem 1.923 linhas e 1.564 processos. O `total_processos` da API segue contando linhas (contrato).
- **Estado** = TJ + TRT de um estado só; TRT de dois estados, TRF e superiores ficam fora do mapa, ditos por nome. `nao_listados` = o que o tribunal contou e não listou (página 1), somado e dito à parte.
- **BNDT:** a certidão do TRT traz uma seção do Banco Nacional de Devedores Trabalhistas, que era lida como vara (#1170: TRT4 saía com 53, tem 1). `CeatDigitalTrtDiretaFonte` separa em `bndt`; também nas certidões negativas. Bloco antigo é entendido na leitura.
- **Mapa:** `App\Support\MapaBrasil` + `resources/data/mapa-brasil.json` (malha do IBGE). Rótulos medidos de 1 a 6 dígitos; abaixo de 760 px de área, grade de quadrados com forma curta (`88k`) a partir de 10.000. Mexer na posição exige medir de novo.
- **PDF (23/12/2026):** o [Resultado da Consulta](../pdf.md#resultado-da-consulta), pelo mesmo `/lote/{id}/baixar`: um documento só, com o mapa das UFs na página 1 e o comprovante de cada tribunal atrás (até 84 processos por tribunal no papel). A lista inteira fica na planilha. O PDF próprio da busca (`RelatorioBuscaNacional::pdf`, `reports.busca-nacional`, CEATs anexadas por `AnexosCeatBuscaNacional`) foi apagado.
- **Lista e planilha:** `busca-nacional/processos` (100 por vez, ao abrir o tribunal) e `busca-nacional/planilha` (CSV, todos). A página caiu de 995 KB para 93 KB.
- **Completar a lista:** dia isolado que o tribunal já contou não é mais vendido (`ComplementoPeriodosService::orcamento`): um dia não se divide e o cliente pagaria R$ 2,00 à toa. Nenhum tinha sido vendido.
- **Testes:** `ResultadoBuscaNacionalTest`, `MapaBrasilTest`, `BuscaNacionalPainelTest`, `BuscaNacionalCeatDigitalTest`, `ComplementoPeriodosTest`. Tela medida em 60 combinações (claro/escuro, 320 a 1400 px, caso real a 6 dígitos e vazio) e 15 passos de comportamento no Chromium.
- **Limite:** dos 1.564 do #1170, 943 só têm o número; a origem não lista classe nem vara.
- **"Não achou", nunca "não há" (Felipe, 25/11/2026):** sistema antigo ou em migração, lido só por número (TJMG PJe, TJRJ DCP, eproc do TJAL e do TJRS, Projudi do TJPR, e-SAJ de 1º grau do TJMS para CNPJ), fica fora da busca por documento. A tela diz "a busca não achou processo", agrupa em "Nada encontrado" e lista "Fora do alcance" com as mesmas linhas do quadro do PDF (`AlcanceBuscaNacional::lacunas`, ~1 s frio, cache de 10 min por lote em `PainelBuscaNacional`). Desde 23/12/2026 a CEAT entra como o comprovante do TRT no Resultado, com o PDF do órgão atrás.
- **Cabeçalho do tribunal no PDF:** o dompdf ignora `page-break-after:avoid` e parte o `.meta` flutuante, então o nome sai num bloco `page-break-inside:avoid` com o primeiro processo (`_bn-processo`). 🔴 Este template usa `@php(...)` de uma linha; um bloco `@php ... @endphp` no mesmo arquivo não compila (500 de 1 min em 25/11, 03:36).

## Cobertura na documentação (12/11/2026; mapa trocado em 20/11)

A página da API (`/docs/busca-processual-nacional` pública e `/documentacao/...` no portal) tem a seção
**Cobertura**: desde 20/11 o mesmo mapa "estado primeiro" do catálogo (quadrado por UF + painel com
TJ · TRF · TRT, com seletor CNPJ | CPF que troca pontos, resumo e painel) e, embaixo, a lista completa agrupada por estado com CNPJ e CPF lado a lado e filtro
por texto. O texto abaixo sobre cores verde/hachura descreve o mapa IBGE de 12/11, que saiu.

- Dado: `App\Services\Api\BuscaNacional\CoberturaBuscaNacional::montar()` — a MESMA composição do
  aceite (`ComposicaoVarreduraJudicial`, usuário `0` = visão de cliente) menos `fontes_fora`. Tribunal
  entra ou sai da busca → a página acompanha (cache de 10 min; mudar `fontes_fora` troca a chave).
- Cores: verde = TJ pesquisado; hachura = só Justiça Federal (TRF4 no PR e RS); cinza = nada. A
  contagem é por FONTE ("31 pesquisas em tribunais, em 15 estados"), igual à lista `tribunais` da resposta.
  Desde 20/11/2026 `tipos.*.tribunais` traz também os tribunais DIFERENTES (segmento `J.TR` único; CEAT
  digital e física do mesmo TRT contam um), e o resumo do mapa diz "N pesquisas por CNPJ em M tribunais".
- Tribunal com tudo em `fontes_fora` aparece como "Temporariamente fora" (TJPR); tribunal com um
  sistema fora e outro rodando (TJBA) não.
- Código: spec `coberturaTribunais()`, partials `autenticado/apis/partials/cobertura-tribunais.blade.php`
  (seção + lista) e `autenticado/partials/cobertura-busca-nacional-mapa.blade.php` (mapa),
  `public/css/cobertura-tribunais.css` (só tokens `--ui-*`, container query para a coluna estreita do
  portal). Testes: `tests/Feature/Api/BuscaNacionalCoberturaTest.php`.

## Em aberto — decisão do Felipe (12/11/2026)

1. **Abrir a cliente** (`integravel()` = `true` + `route:cache`): "ainda não".
2. **Consertar os Projudi TJPR/TJBA** e devolvê-los (tirar de `api.busca_nacional.fontes_fora`): TJBA
   consertado e devolvido em 16/11. TJPR: o reCAPTCHA recusa todo token do solucionador por score —
   decidir entre revenda, token de navegador honesto ou manter fora.
3. **Acelerar UMA busca** (trava por alvo em `PersistenciaCnpj::gravar`, código de todas as consultas;
   ~351 s → ~165–190 s): perguntado, sem resposta. Só com plano + TDD.
4. **`nome` vazio do `CamposDeAlvo` nas outras APIs** que publicam `nome` (a busca já está protegida
   por `comNomeDoCadastro`): perguntado, sem resposta.

## Pendências antes de abrir (menores da revisão de 11/11)

**Todas resolvidas em 12/11/2026** (TDD, RED→GREEN; suíte da API 619 verdes, a única falha é o
PyMuPDF do runner, que já existia):

- ✅ 🔴 **Tribunal pendurado aparecia estornado sem ter sido** — a fatia da busca **não pendura mais**:
  falha pendurável é estornada na hora (`ProcessarConsultaJob::pendurarFontes`, ramo `fatiaDoJob()`).
  A resposta é final e verdadeira; quem quer o tribunal de novo repete a busca. A guarda do
  `FechamentoBuscaNacional` para pendência aberta fica para lote antigo.
- ✅ Unidade de cota presa por pendência: some junto — a busca não abre pendência.
- ✅ `documento_oficial` forçado a `false` no aceite.
- ✅ **Nome do cadastro** (pior do que estava anotado): o `nome` publicado pela spec chegava VAZIO do
  `CamposDeAlvo` e apagava o do cadastro no aceite também. `ResolvedorAlvoApi::comNomeDoCadastro`
  no aceite e no orçamento. Hoje nenhum tribunal da busca exige nome (31/31 PJ, 21/21 PF), então
  ninguém foi afetado ainda. ⚠️ O mesmo `array_merge` vale para as outras APIs que publicam `nome`.
- ✅ Carga atômica: checar `em_voo` e criar o lote dentro da trava `api:busca-nacional:carga`.
- ✅ Polling `202` diz `billable: true` na busca coberta pela cota.
- ✅ `expirar-travados` diz a janela do lote (90 min na busca); `api:sonda-fila` vigia `api-busca` com
  limite próprio (`sonda_idade_maxima_minutos`, 30).
- ✅ `precos()` próprio: publica o preço avulso da busca quando abrir.
- ✅ Teste ponta a ponta sem `Bus::fake` (`BuscaNacionalPontaAPontaTest`).
- ✅ `_fontes_meta.*.fim` com milissegundos (o `em` fica em segundos: `RedeOficialPresenter` o compara
  como texto); o relatório usa `fim`.
