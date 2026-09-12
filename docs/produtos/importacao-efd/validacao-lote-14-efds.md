---
status: concluido
atualizado: 2026-06-02
owner: OficialData
tags: [produtos, importacao-efd, validacao-lote-14-efds]
---

# Validação de lote EFD — runbook em etapas

> **Propósito:** processo reproduzível pra validar que uma importação em lote de EFDs (fiscal ICMS/IPI + PIS/COFINS) ficou íntegra ponta a ponta. Cada etapa tem **comando**, **resultado esperado** e **critério de aprovação**. Use como checklist toda vez que reimportar a massa.
>
> **Última execução:** 2026-06-02 — massa HIDRATOP (cliente 82), 14 EFDs (7 fiscal jan–jul/2024 + 7 PIS/COFINS jan–jul/2024). Resultados embutidos em cada etapa.
>
> **Pré-requisito de evidência:** os arquivos SPED brutos ficam em **`storage/app/private/SPED/EFD Fiscal/`** e **`storage/app/private/SPED/EFD Contribuicoes/`** (no **host** — `storage/` **não** é montado no container, então o grep roda no host, não via `docker exec`). Os 14 arquivos da massa HIDRATOP estão lá. Layout: 1ª linha `|0000|018|` = EFD ICMS/IPI; `|0000|006|` = EFD PIS/COFINS.
>
> **Resultado 2026-06-02: todos os 14 cruzados banco × bruto — match exato. Validação 100% fechada, sem pendência de evidência.**

---

## Etapa 0 — Estado das importações

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
foreach (DB::table("efd_importacoes")->orderBy("id")->get(["id","tipo_efd","cliente_id","status","filename"]) as $i)
  echo sprintf("#%-3d %-16s cli=%-3s %-12s %s\n", $i->id,$i->tipo_efd,$i->cliente_id,$i->status,$i->filename);
'
```

**Esperado:** toda importação em `concluido`; nenhuma travada em `processando`/`erro`. `tipo_efd` ∈ {`EFD ICMS/IPI`, `EFD PIS/COFINS`} (canônicos, nunca legados).

**✅ 2026-06-02:** 14/14 `concluido`. #1–7 = `EFD ICMS/IPI` (jan–jul), #8–14 = `EFD PIS/COFINS` (jan–jul). Todos cliente 82.

---

## Etapa 1 — Contagem de notas por importação e origem

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
foreach (DB::select("SELECT importacao_id, origem_arquivo, count(*) c, count(distinct chave_acesso) chaves, count(*) FILTER (WHERE chave_acesso IS NULL) sem_chave FROM efd_notas GROUP BY 1,2 ORDER BY 1,2") as $r)
  echo sprintf("imp #%-3d %-14s notas=%-5d chaves=%-5d sem_chave=%d\n",$r->importacao_id,$r->origem_arquivo,$r->c,$r->chaves,$r->sem_chave);
'
```

**Esperado:** `origem_arquivo` = `fiscal` nas ICMS/IPI e `contribuicoes` nas PIS/COFINS. Dentro de cada importação, `notas == chaves + sem_chave`.

**✅ 2026-06-02:**

| imp | origem | notas | chaves | sem_chave |
|----|--------|------|-------|-----------|
| #1 | fiscal | 867 | 867 | 0 |
| #2 | fiscal | 821 | 821 | 0 |
| #3 | fiscal | 783 | 783 | 0 |
| #4 | fiscal | 1036 | 1036 | 0 |
| #5 | fiscal | 1015 | 1015 | 0 |
| #6 | fiscal | 1045 | 1045 | 0 |
| #7 | fiscal | 979 | 979 | 0 |
| #8 | contribuicoes | 473 | 473 | 0 |
| #9 | contribuicoes | 398 | 398 | 0 |
| #10 | contribuicoes | 467 | 467 | 0 |
| #11 | contribuicoes | 533 | 533 | 0 |
| #12 | contribuicoes | 549 | 549 | 0 |
| #13 | contribuicoes | 586 | 586 | 0 |
| #14 | contribuicoes | 566 | 396 | **170** |

Total `efd_notas` = 10.118. Único ponto de atenção: 170 sem chave no #14 → **Etapa 6**.

---

## Etapa 2 — Cruzamento banco × bruto **[precisa raw]**

**Comando (por arquivo em disco):**
```bash
docker exec oficialdata-app-1 bash -c '
F=<caminho do .txt>
echo "C100: $(grep -ac "^|C100|" "$F")  D100: $(grep -ac "^|D100|" "$F")  A100: $(grep -ac "^|A100|" "$F")"
'
```
A soma `C100 + D100 + A100` do bruto deve bater com `notas` da importação correspondente.

**Layouts:** primeira linha `|0000|018|` = EFD ICMS/IPI (fiscal); `|0000|006|` = EFD PIS/COFINS.

**✅ 2026-06-02 — todos os 14 cruzados, match exato:**

| mês | imp | raw (C100 dist + D100 dist + A100) | banco |
|----|----|-------------------------------------|------|
| jan | #1 fiscal | 772 + 95 = 867 | 867 ✅ |
| fev | #2 fiscal | 726 + 95 = 821 | 821 ✅ |
| mar | #3 fiscal | 694 + 89 = 783 | 783 ✅ |
| abr | #4 fiscal | 922 + 114 = 1036 | 1036 ✅ |
| mai | #5 fiscal | 906 + 109 = 1015 | 1015 ✅ |
| jun | #6 fiscal | 937 + 108 = 1045 | 1045 ✅ |
| jul | #7 fiscal | 872 + 107 = 979 | 979 ✅ |
| jan | #8 PC | 129 A100 + 344 C100 = 473 | 473 ✅ |
| fev | #9 PC | 97 + 301 = 398 | 398 ✅ |
| mar | #10 PC | 128 + 339 = 467 | 467 ✅ |
| abr | #11 PC | 150 + 383 = 533 | 533 ✅ |
| mai | #12 PC | 152 + 397 = 549 | 549 ✅ |
| jun | #13 PC | 167 + 419 = 586 | 586 ✅ |
| jul | #14 PC | 170 + 396 = 566 | 566 ✅ |

**Abril fiscal (#4):** raw C100 = **923 registros mas 922 chaves distintas** — a nota 646 (`cod_sit` 00+08) aparece em 2 C100. O dedup colapsou para 1 corretamente (922 + 114 D100 = 1036 = banco). É o caso benigno da Etapa 9.

---

## Etapa 3 — Apurações (1 por importação, valores reais)

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
foreach (DB::select("SELECT importacao_id,count(*) c FROM efd_apuracoes_icms GROUP BY 1 ORDER BY 1") as $r) echo "ICMS #{$r->importacao_id}: {$r->c}\n";
foreach (DB::select("SELECT importacao_id,count(*) c FROM efd_apuracoes_contribuicoes GROUP BY 1 ORDER BY 1") as $r) echo "M #{$r->importacao_id}: {$r->c}\n";
'
```

**Esperado:** exatamente 1 apuração ICMS por importação fiscal e 1 apuração M por importação PIS/COFINS, com valores não-zero coerentes.

**✅ 2026-06-02:** 7 ICMS (#1–7) + 7 M (#8–14), 1 cada. Amostra jan:
- ICMS #1: débitos 36.640,20 / créditos 1.034,85 / saldo apurado 35.605,35 / ST déb. especiais 49.619,39.
- M #8: PIS cumulativo 7.822,65 / COFINS cumulativo 36.104,54.

---

## Etapa 4 — Retenções F600 (PIS/COFINS) **[checar raw quando 0]**

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
foreach (DB::select("SELECT importacao_id,count(*) c FROM efd_retencoes_fonte GROUP BY 1 ORDER BY 1") as $r) echo "imp #{$r->importacao_id}: {$r->c}\n";
'
```

**Esperado:** contagem pode variar (depende do mês ter F600). Importação com 0 **só é aprovada se o bruto também tiver 0** `|F600|`.

**✅ 2026-06-02:** #9=6, #10=6, #11=6, #12=6, #13=8, #14=19. **#8 (jan) = 0** → conferido no raw: `grep -ac "^|F600|"` = **0**. Janeiro genuinamente não tem F600. Aprovado.

---

## Etapa 5 — Dedup cross-mês (mesma origem) = 0

**Risco:** a identidade de dedup é `(cliente_id, chave_acesso, modelo, numero, serie, origem_arquivo)` — **não inclui período**. Se a mesma chave aparecer em dois meses da mesma origem, o trigger descarta a 2ª.

**Argumento estrutural:** é o EFD da própria empresa. Cada documento é escriturado **uma vez** (saída no mês de emissão, ou entrada no mês de recebimento). Uma mesma chave reaparecer em 2 EFDs mensais da mesma empresa é raro (devoluções/complementares).

**Verificação indireta:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
echo "distinct fiscal: ".DB::table("efd_notas")->where("origem_arquivo","fiscal")->whereNotNull("chave_acesso")->distinct()->count("chave_acesso")."\n";
'
```
⚠ **Limite:** banco só guarda sobreviventes — `distinct == soma_por_mês` é garantido por construção (sobreviventes são disjuntos) e **não prova ausência de descarte**. A prova real é a Etapa 2 (raw × banco) por mês.

**✅ 2026-06-02 — provado para os 14.** Como **todo mês bate exato com o bruto distinto** (Etapa 2), fica demonstrado que nenhuma chave foi descartada por cross-mês: se a chave do mês N já existisse de um mês anterior (mesma origem), o trigger a descartaria e o banco do mês N teria **menos** que o bruto. Todos batem → **dedup cross-mês = 0** confirmado em fiscal e PIS/COFINS.

---

## Etapa 6 — Notas sem chave (NFS-e bloco A)

**Contexto:** A100 (NFS-e serviço) usa `CHV_NFSE` (código municipal, não os 44 dígitos da NF-e). Municípios/provedores variam: alguns não emitem chave.

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
foreach (DB::select("SELECT importacao_id, coalesce(serie,(chr(40)||chr(110)||chr(117)||chr(108)||chr(108)||chr(41))) serie, count(*) total, count(*) FILTER (WHERE chave_acesso IS NULL) sem_chave FROM efd_notas WHERE origem_arquivo=chr(39)||chr(99)||chr(111)||chr(110)||chr(116)||chr(114)||chr(105)||chr(98)||chr(117)||chr(105)||chr(99)||chr(111)||chr(101)||chr(115)||chr(39) AND modelo=chr(39)||chr(48)||chr(48)||chr(39) GROUP BY 1,2 ORDER BY 1") as $r) echo sprintf("imp #%-3d serie=%-6s nfse=%-4d sem_chave=%d\n",$r->importacao_id,$r->serie,$r->total,$r->sem_chave);
'
```
*(quando rodar manualmente, é mais simples colar a query num arquivo e usar `tinker /tmp/x.php` — escaping de aspas no `--execute` é traiçoeiro.)*

**Esperado:** se uma importação tem NFS-e sem chave enquanto as outras têm, **confirmar contra o bruto** daquele mês que o `CHV_NFSE` está mesmo vazio no A100.

**✅ 2026-06-02 — confirmado no raw, diferença de origem (não bug):** #8–13 têm NFS-e **com** chave (97–167/mês, `SER` vazio). **#14 (julho): 170 NFS-e sem chave, `SER=1`.** Conferido no arquivo de julho:
```
|A100|1|0|040221170680|00|1||0001007498||01072024|...   ← SER(f7)=1, CHV_NFSE(f10) VAZIO
```
vs junho:
```
|A100|1|0|CLI000000017|00|||1007326|PSALUV1AR|01062024|...  ← SER vazio, CHV_NFSE=PSALUV1AR
```
Os 170 A100 de julho têm `CHV_NFSE` vazio e `SER=1`; o `COD_PART` também mudou de código interno (`CLI000000017`) para CNPJ (`040221170680`) — a empresa **trocou de sistema/provedor de NFS-e em julho**. O workflow extraiu fielmente. Tratamento correto: chave NULL, índice parcial `WHERE chave_acesso IS NOT NULL` não deduplica, 170 inseriram (numero distinto, valores reais batendo), **sem perda**.

---

## Etapa 7 — Fix `origem_arquivo` (mesma NF-e em fiscal + PIS/COFINS)

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
$o = DB::select("SELECT count(*) c FROM (SELECT chave_acesso FROM efd_notas WHERE chave_acesso IS NOT NULL GROUP BY chave_acesso HAVING count(distinct origem_arquivo)=2) t")[0];
echo "chaves em fiscal E contribuicoes: {$o->c}\n";
'
```

**Esperado:** > 0 (a mesma NF-e modelo 55 é escriturada nas duas EFDs). Antes do fix de 2026-06-01, metade dessas colidiria e se perderia.

**✅ 2026-06-02:** **2.578** chaves coexistem nas duas origens. distinct fiscal = 6.546, distinct contribuicoes = 3.402. Fix comprovado em escala real.

---

## Etapa 8 — Itens, catálogo, consolidados, participantes

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
echo "itens: ".DB::table("efd_notas_itens")->count()." | catalogo: ".DB::table("efd_catalogo_itens")->count()." | consolidados: ".DB::table("efd_notas_consolidados")->count()."\n";
foreach (DB::select("SELECT importacao_efd_id, count(*) c FROM participantes WHERE importacao_efd_id IS NOT NULL GROUP BY 1 ORDER BY 1") as $r) echo "part novos imp #{$r->importacao_efd_id}: {$r->c}\n";
'
```

**Esperado:**
- Itens fiscal podem ser **< notas** (perfil comercial usa C190 consolidado, não C170 item-a-item). PIS/COFINS itemiza tudo (C170/A170).
- Participantes **novos** decrescem mês a mês (CNPJs se repetem).

**✅ 2026-06-02:**
- Itens: fiscal 4.293 (perfil comercial, C190 cobre o resto via 6.694 consolidados), contribuicoes 9.558. Total 13.851.
- Catálogo: 3.636 itens (0200). Consolidados (C190): 6.694.
- Participantes novos: #1=98 → #2=65 → #3=64 → #4=22 → #5=37 → #6=30 → #7=33 (fiscal); #8=1, #11=2 (PC). Total cliente 82 = 352. Tendência decrescente confirmada.

---

## Etapa 9 — Divergências (Auditor n8n)

**Comando:**
```bash
docker exec oficialdata-app-1 php artisan tinker --execute='
use Illuminate\Support\Facades\DB;
foreach (DB::select("SELECT importacao_id,bloco,motivo,severidade,count(*) c FROM efd_divergencias GROUP BY 1,2,3,4 ORDER BY 1") as $d) echo "imp #{$d->importacao_id} {$d->bloco} {$d->motivo} [{$d->severidade}] x{$d->c}\n";
'
```

**Esperado:** divergências devem ser **explicáveis**. `duplicada_processamento` em NF-e com `cod_sit` 00+08 é benigna (ver `docs/n8n/extracao-efd-icms-ipi/bugs-resolvidos.md`). O importante: o INSERT de divergência **não pode crashar** (fix `::text` em `numero_documento`/`numero_item`).

**✅ 2026-06-02:** total 3 divergências, todas no #4 (abril): C190 ×1 + C170 ×2, `duplicada_processamento` (nota 646, caso 00+08 benigno). Persistidas sem crash → **fix `::text` confirmado em produção**. Demais 13 importações: 0 divergências.

---

## Resumo da execução 2026-06-02

| Etapa | Status |
|------|--------|
| 0 Importações concluídas | ✅ 14/14 |
| 1 Contagem notas/origem | ✅ |
| 2 Banco × bruto | ✅ **14/14 match exato** |
| 3 Apurações 7+7 | ✅ valores reais |
| 4 F600 | ✅ (#8=0 confirmado no raw) |
| 5 Dedup cross-mês | ✅ **= 0 provado pelos 14** |
| 6 NFS-e sem chave | ✅ #14 confirmado no raw (troca de provedor em julho) |
| 7 Fix origem_arquivo | ✅ 2.578 chaves coexistem |
| 8 Itens/catálogo/participantes | ✅ coerente |
| 9 Divergências | ✅ 3 benignas, sem crash |

**Sem pendências. Lote 100% validado** — banco × bruto exato nos 14, dedup cross-mês zero, fix `origem_arquivo` comprovado em escala, divergências benignas persistidas sem crash. Dados base aprovados como fonte de verdade pra BI/dashboards.
