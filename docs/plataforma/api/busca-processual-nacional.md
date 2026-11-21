---
status: em-andamento
atualizado: 2026-11-20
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
3. **Preço: R$ 3,90 avulso / R$ 2,90 assinante**, fora da cota. Assinante **com cota** gasta
   **1 unidade** e paga R$ 0. **Fixado em 12/11** (Felipe: "fixa o preço"), depois de 4 buscas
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
   - cota de consultas disponível → **R$ 0 e 1 unidade**;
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
  inteiro), `registros[]` com `processo` e `orgao` (vara), até 100 por região; `total_registros` é o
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
  responderam, na fila).
- **Polling:** `GET /app/consulta/lote/{id}/busca-nacional` (`app.consulta.lote.busca-nacional`) devolve
  só o corpo, a cada 5 s, e `X-Busca-Terminal: 1` encerra. O estado escolhido e os `<details>` abertos
  sobrevivem à troca. Rota própria porque a URL do lote com cabeçalho AJAX já é a página parcial do SPA.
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
**Teto:** 24 buscas reais ou R$ 30 de custo real (`provedor_custos`), o que vier antes. Cada busca gasta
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
| M8 | Margem do job | maior fatia observada × 900 s; total × janela de 90 min | folga |

Sai daqui: `latencia_p50_s`/`p95_s` publicadas, `teto_hora`, `timeout_maximo_s`, `em_voo`, nº de
processos do `worker-api-busca` e a lista priorizada de melhorias.

**Cronograma** (aprovado pelo Felipe em 20/11; ~9h, ~15h, ~21h). Fase 1 mede sem mexer; fase 2 aplica
só as correções baratas (SAJ TJBA, PDPJ no aceite, Chromes ociosos do `rpa-1`); fase 3 mede de novo.

| Rodada | Quando | O quê |
|---|---|---|
| R3 | sex 20/11 21h | CNPJ casa (API) |
| R4 · R5 · R6 | sáb 21/11 | Brasil Salomão · CPF dono · **2 simultâneas** (casa + Brasil Salomão) |
| R7 · R8 · R9 | dom 22/11 | casa **pela plataforma** · Brasil Salomão · CPF dono + **repetição** (R$ 0,30) |
| Fase 2 | seg 23/11 manhã | correções baratas, TDD |
| R10 · R11 | seg 23/11 | casa · CPF dono |
| R12 · R13 · R14 | ter 24/11 | Brasil Salomão · **2 simultâneas** (casa + CPF) · CPF **pela plataforma** |
| R15 · R16 | qua 25/11 | **complemento** da casa · Brasil Salomão |
| Relatório | qua 25/11 ~17h45 | p50/p95, ranking, custo, concorrência, CPU, limites propostos, melhorias |

Ferramentas (scratchpad da sessão, fora do git): `campanha/rodada.sh <rótulo> <alvo> [<alvo2>]` (alvo =
documento, `web:<doc>` ou `repete:<doc>`; recusa alvo fora dos três autorizados), `agregar.py`, `cpu.py`.
Token da campanha: id 49 da conta 1, vence 28/11; revogar no fim.

| Busca | Data | Alvo | Pesquisas | Total | Falhas | Custo real | Obs. |
|---|---|---|---|---|---|---|---|
| #1149 | 20/11 03:06 | CNPJ casa | 97 | 1.693 s | 18 (10 PDPJ `601`) | R$ 0,937 | amostra 9 |
| #1152 | 20/11 19:17 | CPF dono | 87 | 1.037 s | 20 (17 PDPJ `615` CNJ instável) | R$ 0,765 | nenhum `601`: workers com PID de 07:21 → reforça config velha em #1149. Repetem de #1149: SAJ TJBA 1º (135 s e falha), TJAP PJe 1º, CEAT TRT12. Maior fatia 180 s. `worker-api-busca` 4,5% média/118 MiB; `rpa-1` 158% média e **4,5 GiB de 4,5 GiB de memória** |
| #1154 (R3) | 20/11 21:07 | CNPJ casa | 97 | 1.713 s | 6: SAJ TJBA 1º e 2º, TJAP PJe 1º, TJPA (`503`, 242 s), CEAT TRT12 e TRT15 | R$ 0,905 | PDPJ 13/13 ok. Maior fatia 333 s (eproc). `rpa-1` 160% e 4.603 MiB (no teto). Em 3 buscas, SAJ TJBA falhou 5/5 e TJAP 1º 3/3 |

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

- 2026-11-20 — **Tela da busca na plataforma vira mapa por estado** (§12, desenho A aprovado pelo Felipe): `PainelBuscaNacional`, rota de polling `app.consulta.lote.busca-nacional`, `?visao=completa` preserva a tela antiga. 8 testes novos. `tests/phpunit-busca-nacional.xml` passou a forçar `API_BUSCA_NACIONAL_CEAT_FISICA=false` (a doc já dizia que todos forçavam; sem isso 8 testes de cobertura liam o `.env` de produção).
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
