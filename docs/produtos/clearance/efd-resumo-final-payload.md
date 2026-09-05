---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, clearance, efd-resumo-final-payload]
---

# Payload Final de Notas EFD (`resumo_final`)

> 🔁 **Quem monta mudou — o contrato do payload não (nota de 2026-08-15).** Este doc descreve o
> `resumo_final` da era n8n. Desde 2026-07-23 o n8n não existe: quem escreve
> `efd_importacoes.resumo_final` é o motor Laravel — `FinalizarImportacaoService` +
> `App\Services\EfdResumoBuilder` (note o namespace: `App\Services\`, **não** `App\Services\Efd\`),
> com `EfdProgressoBuilder` cuidando do `notas_blocos`. **A estrutura do JSON descrita abaixo
> continua válida e é a razão de este arquivo existir**; leia as seções "Code Node" como
> arqueologia do formato, não como onde mexer.

Ao concluir o processamento de todos os blocos, o pipeline grava um payload de conclusão com campo `resumo_final`. Esse campo é separado de `notas_blocos` (que controla o estado visual das etapas) e carrega dados agregados para exibição no relatório final.

## Por que dois campos separados (`notas_blocos` vs `resumo_final`)?

- `notas_blocos` controla o estado visual das etapas (spinner/check/skip) — atualizado em cada payload de progresso
- `resumo_final` carrega apenas dados quantitativos para o mini-painel de totais — enviado **somente no payload final**, após o loop D

## Dados disponíveis por fase no n8n

Após cada loop, o n8n acabou de gravar no PostgreSQL:

| Fase          | Dados disponíveis                      |
|---------------|----------------------------------------|
| Participantes | total, novos, duplicados               |
| Bloco A       | total_notas, valor_total (soma VL_DOC) |
| Bloco C       | total_notas, valor_total (soma VL_DOC) |
| Bloco D       | total_notas, valor_total (soma VL_DOC) |

## Estrutura implementada (payload final)

```json
{
  "user_id": 1,
  "tab_id": "...",
  "importacao_id": 123,
  "status": "concluido",
  "progresso": 100,
  "mensagem": "Importação concluída",
  "notas_blocos": {
    "participantes": { "status": "concluido" },
    "catalogo": { "status": "concluido" },
    "notas_servicos": { "status": "concluido" },
    "notas_mercadorias": { "status": "concluido" },
    "notas_transportes": { "status": "skip" },
    "apuracao_pis_cofins": { "status": "concluido" },
    "apuracao_icms": { "status": "skip" },
    "retencoes_fonte": { "status": "concluido" }
  },
  "resumo_final": {
    "user_id": 1,
    "cliente_id": 5,
    "importacao_id": 123,
    "tab_id": "abc-123",
    "tipo_sped": "EFD ICMS/IPI",
    "participante_ids": [10, 11, 12],
    "estatisticas": {
      "total_cnpjs_unicos": 25,
      "total_cpfs_unicos": 3,
      "participantes_novos": 15,
      "participantes_repetidos": 13,
      "total_participantes_processados": 28,
      "notas_novas": 337,
      "notas_duplicadas": 20,
      "total_notas_processadas": 357
    },
    "blocos": {
      "notas_servicos": { "total_notas": 45,  "valor_total": 125430.00 },
      "notas_mercadorias": { "total_notas": 292, "valor_total": 893210.50 },
      "notas_transportes": { "total_notas": 0,   "valor_total": 0 }
    },
    "totais": { "notas": 337, "valor": 1018640.50 },
    "participantes_resumo": [
      {
        "participante_id": 42,
        "nota_ids": [101, 102, 103],
        "total_notas": 3,
        "entradas": { "count": 2, "valor": 35000.00 },
        "saidas":   { "count": 1, "valor": 10200.00 }
      }
    ],
    "mensagem": "Sucesso! 28 participantes (15 novos, 13 repetidos), 45 notas serviços + 292 notas mercadorias + 0 notas transportes + 20 duplicadas."
  }
}
```

## Renderização no frontend

Mini-painel abaixo do card de etapas, após todos os checks/skips:

```
✓ Participantes     28 registros  (15 novos · 13 já existentes)
✓ Catálogo          45 itens
✓ Serviços          45 notas      R$ 125.430,00
✓ Mercadorias      312 notas      R$ 893.210,50
— Transportes       Vazio
✓ Apuração PIS/COFINS  OK
— Apuração ICMS     Vazio
✓ Retenções Fonte   3 registros
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  Total             357 notas     R$ 1.018.640,50
```

## Decisões de design

- `importacao_id` é **obrigatório** no payload final — Laravel usa para persistir `resumo_final` em `efd_importacoes`
- `resumo_final` é enviado **apenas no payload final** (após o último bloco processado), não em payloads de progresso intermediários
- `totais.notas` conta apenas notas **novas** (exclui duplicadas); `estatisticas.total_notas_processadas` inclui ambas
- Blocos com `status: "skip"` aparecem com `total_notas: 0` e label "Vazio" no resumo
- O mini-painel só é renderizado quando `payload.resumo_final` está presente no SSE event
- `participantes_resumo` inclui apenas participantes com `nota_ids.length > 0`; notas duplicadas adicionam IDs mas não somam valores
- `nota_ids` contém IDs de `efd_notas` (novas + duplicadas) — usado pelo frontend para lazy-load via `GET /app/importacao/efd/notas`
- Participantes sem `nota_ids` (ou com lista vazia) não exibem o botão de expansão inline no frontend

## Comportamento do frontend com `participantes_resumo`

- Tela de importação (`efd.blade.php`): indexa `participantes_resumo` por `participante_id` em memória (SSE); tabela de participantes exibe colunas Notas / Entradas / Saídas; botão `[▶]` só aparece se `nota_ids.length > 0`
- Tela de detalhes (`efd-detalhes.blade.php`): lê `resumo_final` do banco via `$importacao->resumo_final`; seção só é renderizada se `$resumoFinal` não for null (importações anteriores à feature ficam sem a seção)
- Expansão inline faz GET lazy a `/app/importacao/efd/notas?ids[]=...` com cache em memória (não refaz a chamada na segunda abertura)

## Code Node — Montagem do `resumo_final` (n8n)

O `resumo_final` é montado por um **Code node JavaScript** no n8n, alimentado por um **Combine Append** que recebe **3 branches**:

```
Branch 1: Participantes (registros 0150 do loop de participantes)
Branch 2: Notas A100/C100 (do loop de notas serviços/mercadorias)
Branch 3: Notas D100 (do loop de notas transportes)
```

### Funcionamento do Code node

1. `$input.all()` recebe todos os itens das 3 branches num array flat
2. Filtra por chave do registro SPED: `i['0150']` → participante, `i['C100']` → mercadoria, `i['A100']` → serviço, `i['D100']` → transporte
3. Separa notas novas vs duplicadas via `metadata.nota_duplicada === true`
4. `getParticipanteId(nota)` resolve `nota.participante_id || nota.metadata?.participante_id` (D100 guarda em `metadata`)
5. Soma valores apenas de notas novas; duplicadas adicionam IDs ao `participantes_resumo` sem somar
6. Extrai metadata (user_id, cliente_id, etc.) do primeiro participante com fallback para primeira nota

### Funciona para ambos os tipos de EFD

- **EFD ICMS/IPI:** participantes + C100 (mercadorias) + D100 (transportes)
- **EFD Contribuições:** participantes + A100 (serviços) + C100 (mercadorias)
- Blocos ausentes resultam em array vazio no filtro — não quebra

**IMPORTANTE:** O Combine Append deve ter **todas as branches conectadas**. Se uma branch faltar, o Code node recebe dados parciais e produz "tudo vazio" nos blocos faltantes.
