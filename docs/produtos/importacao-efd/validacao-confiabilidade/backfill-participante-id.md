---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, backfill-participante-id]
---

# Backfill — `participante_id` nas notas fiscais (EFD ICMS/IPI)

> **2026-06-03.** Achado durante F1–F9: 48% das notas (quase todas fiscais NF-e) sem `participante_id`,
> apesar do dado existir no SPED. Causa raiz era o Merge C100↔0150 do **n8n fiscal**.
>
> **A causa raiz não pode mais acontecer (nota de 2026-08-15):** o n8n saiu inteiro em 2026-07-23 e
> a extração roda no motor Laravel (`app/Services/Efd/`), onde o vínculo é feito pelo `Handler0150`
> + `PersistenciaEngine`. O comando abaixo continua existindo e é útil para **massa antiga**,
> importada na era n8n — não para importação nova.

## Comando
`app/Console/Commands/BackfillParticipantesFiscal.php` → `efd:backfill-participantes-fiscal`

```bash
# 1. copiar SPED fiscais pro container (storage/ não é montado)
docker cp "storage/app/private/SPED/EFD Fiscal" oficialdata-app-1:/tmp/sped-fiscal
# 2. dry-run
docker exec oficialdata-app-1 php artisan efd:backfill-participantes-fiscal --dir=/tmp/sped-fiscal --user=1 --dry-run
# 3. aplicar (remover --user pra todos os usuários)
docker exec oficialdata-app-1 php artisan efd:backfill-participantes-fiscal --dir=/tmp/sped-fiscal --user=1
# 4. limpar
docker exec oficialdata-app-1 rm -rf /tmp/sped-fiscal
```

**Como funciona:** por arquivo (COD_PART é escopado ao arquivo), constrói `0150 COD_PART→CNPJ` e `C100 chave→COD_PART` → `chave_acesso → documento`. Depois casa `documento` (dígitos) contra `participantes (user_id, documento)` e faz `UPDATE efd_notas.participante_id` apenas onde está **null** e `origem_arquivo='fiscal'`. Não toca contribuicoes, não sobrescreve, ignora COD_PART vazio (consumidor final).

## Resultado (user 1, 7 EFDs jan–jul/2024)
| | antes | depois |
|---|---|---|
| participante_id global | 51,6% (5.224/10.118) | **99,5% (10.070/10.118)** |
| fiscal entrada NF-e | 35,6% | **100%** |
| fiscal saída NF-e | 5,0% | **98,7%** (48 consumidor final ficam null) |

**Reconciliou a F9:** as 436 notas de contribuicoes do participante 60 que antes não tinham gêmea fiscal do mesmo participante agora têm — a atribuição passou a bater entre as origens. Valida a escolha do dedup escopado ao participante (`BiService::dedupParticipanteSql`) e o resolve o follow-up de viés de cross-atribuição do ranking (F1/F9).

## TDD
`tests/Feature/BackfillParticipantesFiscalTest.php` — 3 testes / 9 assertions (preenche por chave; não sobrescreve / ignora COD_PART vazio / não toca outras origens; dry-run não grava).

## Pendências
- **Raiz n8n não corrigida** → rodar este backfill após cada importação fiscal **até** o Merge C100↔0150 ser corrigido + `cod_part` persistido em `metadados`.
- Rodar para **todos os usuários** em produção (remover `--user`), com `--dry-run` antes.
