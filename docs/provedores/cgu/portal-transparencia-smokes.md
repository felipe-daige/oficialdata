---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, portal-transparencia, cgu, smoke, ledger]
---

# Portal da Transparência (CGU) — ledger de smokes (append-only)

Prova de vida do caminho NATIVO (`PortalTransparenciaProvider`, API oficial de dados abertos
`https://api.portaldatransparencia.gov.br/api-de-dados`) que substitui a revenda InfoSimples das 4
fontes de sanção — CEIS, CNEP, CEPIM e acordos de leniência.

A origem é **pública e gratuita**: toda linha aqui custou **R$ 0**. O que se registra é o *fato
observado* (status, `data_count`, page size, códigos HTTP), nunca o JSON cru nem PII de alvo.

**Nunca reescrever linha.** Toda medição nova entra no fim da tabela.

## Como rodar sem tocar saldo/banco

```bash
# Recon direto ao provider nativo — NÃO cobra saldo, NÃO persiste. Custo R$ 0 (API pública da CGU).
# Precisa de PORTAL_TRANSPARENCIA_API_KEY no .env do container oficialdata-app-1.
sudo docker exec oficialdata-app-1 php artisan portal-transparencia:smoke ceis 26427482000154
sudo docker exec oficialdata-app-1 php artisan portal-transparencia:smoke cnep 10435582000192
sudo docker exec oficialdata-app-1 php artisan portal-transparencia:smoke cepim 01002877000184
sudo docker exec oficialdata-app-1 php artisan portal-transparencia:smoke leniencia 05144757000172
```

## Convenções

- **custo** sempre `R$ 0` — a CGU não fatura. A coluna existe só para paridade com os outros ledgers.
- **documento**: CNPJs de PJ conhecida usados como fixture de spec (não são alvo com PII) — registrados por extenso.
- **status**: vocabulário do `RespostaProvider` — `sucesso` · `nao_encontrado` · `fatal` · `retry`.
- **page size**: nº de registros por página observado na varredura (questão aberta §12 da spec — a
  CGU documenta 15, mas CNEP/CEPIM/leniência não foram medidos ao vivo).

## Ledger

| data | slug | documento | status | data_count | custo | observação |
|---|---|---|---|---|---|---|
| 2026-09-03 | ceis | 26427482000154 | (recon) | ≥ 45 | R$ 0 | Fase 0 — recon manual da API durante o desenho da spec (§3). Relação de sanções com ≥ 45 itens; usado para dimensionar `max_registros` e o flag `_relacao_completa`. |
| 2026-09-03 | cnep | 10435582000192 | (recon) | 10 | R$ 0 | Fase 0 — recon manual. 10 registros. |
| 2026-09-03 | cepim | 01002877000184 | (recon) | 2 | R$ 0 | Fase 0 — recon manual. 2 registros. Param do alvo é `cnpjSancionado` (não `codigoSancionado`). |
| 2026-09-03 | leniencia | 05144757000172 | (recon) | 1 | R$ 0 | Fase 0 — recon manual. 1 acordo. Path real `acordos-leniencia`, param `cnpjSancionado`. |
| 2026-09-03 | ceis | (CNPJ limpo) | (recon) | 0 | R$ 0 | Fase 0 — recon manual. Corpo `[]` na página 1 → mapeado para `nao_encontrado`, não billable. |
| 2026-09-03 | ceis | 26427482000154 | retry | — | R$ 0 | Task 7 · `portal-transparencia:smoke` (comando novo). Guard `PORTAL_TRANSPARENCIA_API_KEY ausente` disparou ANTES de qualquer HTTP (`http: 0`, `0s`) — a chave não está no `.env` de `oficialdata-app-1` (`env('PORTAL_TRANSPARENCIA_API_KEY')` len 0) e o `config` em cache desse container ainda não traz o bloco `providers.portal_transparencia` (`base_url` vazio). Comando falhou seguro: sem cobrança, sem persistência. **Smoke real ao vivo adiado para o Felipe no go-live** (chave + `config:cache` em app/worker/scheduler). |
| 2026-09-03 | cnep | 10435582000192 | retry | — | R$ 0 | Task 7 · idem acima — chave ausente, `retry` imediato. |
| 2026-09-03 | cepim | 01002877000184 | retry | — | R$ 0 | Task 7 · idem acima — chave ausente, `retry` imediato. |
| 2026-09-03 | leniencia | 05144757000172 | retry | — | R$ 0 | Task 7 · idem acima — chave ausente, `retry` imediato. |
| 2026-09-04 | — | — | (defeito) | — | R$ 0 | **Go-live: `PORTAL_TRANSPARENCIA_BASE_URL` no `.env` estava sem `/api-de-dados`** (`https://api.portaldatransparencia.gov.br`). O provider monta `{base}/{path}`, então toda chamada iria para `…gov.br/ceis` → 404 → `retry`. Corrigido no `.env` antes do 1º smoke; o default do `config/consultas.php` sempre esteve certo. |
| 2026-09-04 | ceis | 26427482000154 | sucesso | **65** | R$ 0 | 1º smoke real ao vivo, `http 200`, 4,8s. **65 sanções contra as 15 que a revenda InfoSimples truncava** — a paginação real é o ganho da migração. `relacao_completa: true`, `nome: AGIL LTDA`. Shape aninhado (`sancao{}`, `orgao_sancionador{}`) confere com §4; datas em ISO; `Sem informação`/`**` colapsados para ausência. |
| 2026-09-04 | cnep | 10435582000192 | sucesso | 10 | R$ 0 | `http 200`, 1,1s. Bate exato com o recon. `valor_multa` presente (`800.000,00`, `209.660,00`), `fim_data` ausente omitido em vez de virar `**`. |
| 2026-09-04 | cepim | 01002877000184 | sucesso | 2 | R$ 0 | `http 200`, 0,9s. Shape chato (`motivo`, `orgao_superior`, `convenio`, `convenio_objeto`) confere com §4. `nome` do bloco resolvido pelo `mapearRelacaoTopo()` da fonte. |
| 2026-09-04 | leniencia | 05144757000172 | sucesso | **3** | R$ 0 | `http 200`, 0,8s. **3 acordos, não 1** como o recon de 2026-09-03 registrou — o alvo aparece dentro de `sancoes[]` em 3 acordos distintos (2 do TJMG, 1 da CGU). `empresas` concatena as 40 do acordo da CGU. |
| 2026-09-04 | — | — | (correção) | — | R$ 0 | **Custo de provedor declarado errado.** O `sucesso` saía `billable: true` + `price` = preço de VENDA (R$ 1,00); `RegistroCustoProvedor` grava `custo_reais = price` quando `billable === true`, então cada consulta inventaria R$ 1,00 de gasto em `provedor_custos` numa origem gratuita. Corrigido para `billable: false` / `price: 0.0`, como `SiamProvider`/`DataJudProvider`/`RfbDumpProvider`. O que o cliente paga vem de `Fonte::custoCreditos()` e não passa por aqui. |
| 2026-09-04 | (4 fontes) | — | **flip ligada** | — | R$ 0 | `CONSULTAS_{CEIS,CNEP,CEPIM,LENIENCIA}_PROVIDER=portal_transparencia` no `.env`; `config:cache` em app + worker-4/5/6 + scheduler; `queue:restart` nos 3 workers (reciclados, `Up 13s`). Conferido dentro do `oficialdata-worker-4`: as 4 devolvem `provider=portal_transparencia` e `pronta=true`, nenhuma pausada, e o `ProviderResolver` entrega `ProviderObservado` sobre o nativo. As 4 seguem na vitrine a R$ 1,00. |

## Pendências

**A flip está LIGADA nas 4 desde 2026-09-04** — as pendências abaixo são o que ficou sem medição,
não bloqueio.

- **Page size real de CNEP / CEPIM / leniência** (questão aberta §12): os 3 alvos couberam numa
  página só (10, 2 e 3 registros), então a varredura não paginou neles. Só o CEIS provou paginação
  de verdade (65 registros). O provider deriva o tamanho da página 1 e não depende do 15 fixo.
- **`403` vs `429`** para rate-limit: nenhum dos 5 smokes estourou o limite; tratados igual
  (`retry` + 1 backoff).
- **Negativo ao vivo pelo caminho nativo**: o `[]` da página 1 foi medido no recon manual de
  2026-09-03, não pelo `portal-transparencia:smoke`.
- **Rollback**: `CONSULTAS_{fonte}_PROVIDER=infosimples` no `.env` + `config:cache`
  (app + 3 workers + scheduler) + `queue:restart`. Reversível sem deploy, por fonte.


## 2026-10-16 — Contrato defensivo e acesso CEIS

JSON objeto (`{}` inclusive, ou objeto com chave numérica) não é lista JSON e não pode provar ausência nem fim de paginação. Se aparecer depois de página positiva, a relação inteira é descartada como `retry`; `[]` explícito continua a resposta vazia válida. A falha foi reproduzida por teste, sem evidência desses payloads em produção. Aplica-se às cinco fontes atuais do mesmo executor: CEIS/CNEP/CEPIM/leniência/CEAF. As referências históricas às quatro primeiras não excluem CEAF (`EndpointCgu::CEAF`).

Prova gratuita direta às13:44:54 UTC de16/10: GET CEIS página1 com o controle empresarial público já documentado no ledger; HTTP200, array JSON real com15 itens. Sem paginação, comprovante/RPA ou alteração do estado comercial. Comprova aceitação da credencial nesse endpoint nessa leitura, sem nova prova CEAF/CNEP/CEPIM/leniência. Resposta bruta e documentos não publicados.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta. Custo novo de origem/solver/custas R$0; sem mensagem externa de teste. Evidência sanitizada: `assets-privados/saude-contratos-cgu-datajud-20261016/`.


## 2026-10-16 — Cinco canários CGU independentes

Cinco alvos independentes derivados de `EndpointCgu`: CEIS/CNEP/CEPIM/leniência/CEAF. GET de página1 global, sem parâmetro CPF/CNPJ ou alvo individual; confere array JSON real não vazio e campos/tipos reconhecidos de todos os itens, incluindo blocos de pessoa/sanção específicos de cada família. Usa dados públicos em memória somente para verificar estrutura, sem persistir nomes/documentos ou produzir comprovante. Lista global vazia não prova o schema e gera `CONTRATO_ALTERADO`; isto não muda o contrato válido `[]` da consulta por alvo. Prova direta pelo comando com `--sem-aviso` em16/10 14:16:23–14:16:24 UTC: cinco HTTP200/VIVO. Não mede paginação completa, filtragem ou vigência material de cada sanção.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`. Custo de origem/solver/custas R$0, sem emissão, mensagem externa de teste ou alteração de sessão/browser/container. Prova HTTP não é homologação de toda consulta.
