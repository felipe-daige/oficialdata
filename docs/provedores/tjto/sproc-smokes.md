---
status: concluido
atualizado: 2026-10-06
owner: OficialData
tags: [provedor, tjto, sproc, historico, processos]
---

# Smokes — ledger append-only

## 2026-10-06 — Fase 1, sem código

Consulta nominal INSTITUTO NACIONAL DO SEGURO SOCIAL: 119 **cadastros de partes**, em páginas
100 + 19. Apenas cadastro `1535448` confirmou CNPJ matriz `29.979.036/0001-40`.
A relação confirmou novamente o CNPJ e entregou 372 processos únicos em 19 páginas
(18 × 20 + 12). Cadastro de filial `1645185` não foi confundido com a matriz.
Ficha `2008.0006.1600-8/0`: 43 atos. Protocolo `2009.0005.5892-8/0`: 22 atos, baixa por
digitalização, sem CNJ de destino. HTML real em `tests/Fixtures/Sproc/`.

## 2026-10-06 — Fases 2 e 3, produção

Smokes via `FonteRegistry` + `ProviderResolver`, gate real ligado e sem override:

| Entrada | Resultado | Detalhamento | Custo origem |
|---|---|---|---|
| CNPJ matriz + razão social | sucesso, 372 registros; 22 páginas capturadas | primeira ficha 43 atos; 371 fichas não lidas declaradas | R$ 0,00 |
| Protocolo 2009.0005.5892-8/0 | sucesso, 1 registro | 22 atos | R$ 0,00 |

Sem consulta persistida em conta nem débito de cliente. Provas privadas:
`assets-privados/smokes/tjto-sproc-20261006/`. HTML original de cada resposta é encaminhado
no envelope de páginas ao arquivador; testes conferem bytes/hash e conteúdo.

`pest -c tests/phpunit-eproc.xml` para TjtoSprocTest, EprocTjtoTest e AcervoProcessualTest:
**23 testes, 173 asserções**. Pint dos arquivos novos aprovado. Testes incluem paginação
repetida, login/erro, documento divergente, gate fechado, protocolo inválido e ausência de
CTA de monitoramento para histórico. Render Blade do resultado real em 390/1440 px nos dois
temas, contraste e ausência de overflow conferidos; revisão isolada do componente, sem login
nem transação de cliente. Nenhuma alteração de CSS ou view.

Config cache atualizado em app/scheduler/workers. `queue:restart` final confirmado:
worker-1 `1940249 → 2370339`, worker-2 `1940122 → 2370337`, worker-3 `1940115 → 2370147`.
Sem rota nova, sem migration, sem restart do rpa-1. Chrome `tjsp-eproc-processos` preservado.

SEEU: tentativa adicional em Chrome honesto descartável não abriu a consulta após desafio
visual. Continua sem retorno processual homologado. SICAP judicial permanece sem endpoint
público localizado; não usar SICAP-LCO do TCE como substituto.

Após retirar dependência de contrato ainda não versionado por outra sessão, SPROC impede
a persistência diretamente por `registrosDe()` vazio. Novo smoke por protocolo manteve 22 atos;
workers finais: `2370339 → 2379024`, `2370337 → 2379046`, `2370147 → 2379212`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/tjto-sproc-20261006` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjto-sproc-20261006`.
