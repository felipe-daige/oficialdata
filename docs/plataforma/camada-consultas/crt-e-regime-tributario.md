---
status: concluido
atualizado: 2026-07-28
owner: OficialData
tags: [plataforma, camada-consultas, crt-e-regime-tributario]
---

# CRT × Regime Tributário no cadastro

**Código:** `app/Support/Crt.php` (fonte única) · `AtualizarFichaCadastralService::aplicarCrt` ·
`app/Console/Commands/DerivarCrtDoRegime.php` ·
`resources/views/autenticado/monitoramento/novo-participante.blade.php` ·
`resources/views/autenticado/clientes/novo.blade.php`.
**Status:** entregue 2026-07-28.

## Contexto

O cadastro de participante/cliente mostrava **"CRT: Não informado"** mesmo em CNPJ com regime já
consultado, e o select só oferecia 3 códigos. Duas causas distintas:

1. `AtualizarFichaCadastralService` preenchia `regime_tributario` (o que a RFB publica) e **nunca**
   `crt`. Em produção: 664 fichas com regime, **0 com CRT** — a coluna estava 100% vazia, o que
   deixava morto o alerta `CRT_DIVERGENTE` e o gate `clientes.crt = 3` do `TopMovimentacaoQuery`.
2. O select ainda tinha 3 opções. O código **4 = Simples Nacional - MEI** entrou no layout com a
   NT 2025.002 (Reforma Tributária); antes o MEI emitia como CRT 1.

## São coisas diferentes — e a tela agora diz isso

| | CRT | `regime_tributario` |
|---|---|---|
| O que é | o que o **emitente declara** na NF-e (`emit/CRT`) | o que a **RFB publica** |
| Valores | 1, 2, 3, 4 | Lucro Real, Presumido, Arbitrado, Simples, MEI, Não informado |
| Origem | XML, EFD ou digitação | consulta cadastral (minhareceita) |

A comparação entre os dois **é** o alerta `CRT_DIVERGENTE` ("CRT declarado vs situação real na
Receita Federal", `ValidacaoContabilService`). Por isso os dois campos aparecem juntos no cadastro:
o CRT editável, o regime read-only. **CRT 3 não distingue Lucro Real de Presumido** — mostrar só o
CRT perderia informação que a consulta trouxe.

## Derivação (mão única: regime → CRT)

`Crt::doRegime()`. MEI → 4 · Simples → 1 · Lucro Real/Presumido/Arbitrado/Imune/Isenta → 3 ·
"Não informado" → null.

- **CRT 2 (excesso de sublimite) nunca é derivado.** A RFB publica a opção pelo Simples, não o
  sublimite. Só entra na mão.
- **Regime estimado não deriva CRT** (`regime_tributario_origem = 'estimado'`): é heurística de
  CNAE/porte, e um CRT chutado viraria `CRT_DIVERGENTE` falso contra o XML real do contribuinte.
- **Preenche-se-vazio**, como o resto da ficha: CRT posto na mão nunca é sobrescrito pela consulta.
  Não é volátil como `situacao_cadastral` — o cadastro é o lado "esperado" da comparação.

No formulário, ficha com regime e sem CRT vem com o derivado **pré-selecionado** e o aviso
"Sugerido pelo regime consultado (…). Salve para confirmar" — sugestão só grava se o usuário salvar.

## Backfill

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan crt:derivar-do-regime --dry-run
```

Preenche quem já tinha regime consultado antes desta mudança (dry-run em 2026-07-28: **618 fichas**
— 615 participantes + 3 clientes; os 49 com regime estimado ficam de fora por desenho). Reversível
com `UPDATE participantes SET crt = NULL WHERE ...`, já que a coluna era 100% nula antes.

⚠️ O backfill **liga dois comportamentos que estavam dormentes** por falta de dado: o alerta
`CRT_DIVERGENTE` na validação contábil e o gate `clientes.crt = 3` de `creditosDestacados`
(comprador em Regime Normal). É o comportamento desenhado, mas os números da tela mudam.

## Consumidores atualizados

- `RiskScoreService::categoriaRegime` e `ConsultaResultado::parseCrt/formatCrt` delegam a `Crt`
  (antes aceitavam só 1–3, e CRT 4 cairia como "regime não identificado").
- `ValidacaoContabilService`: o bloco de alertas do Simples (ICMS/PIS/COFINS destacados) agora vale
  para CRT 1 **e 4**. CRT 2 segue fora de propósito — quem estourou o sublimite recolhe ICMS pelas
  regras do regime normal e destaca legitimamente.
- Validação dos formulários: `Crt::regraValidacao()` (`in:1,2,3,4`) em `ParticipanteController` e
  `ClienteController`.

## Testes

`tests/Unit/Support/CrtTest.php` (13) · `tests/Feature/AtualizarFichaCadastralTest.php` (6 novos:
derivação, MEI vence Simples, não sobrescreve manual, não deriva de estimado/"Não informado") ·
`tests/Feature/Participantes/CrtNoCadastroTest.php` (5: 4 opções no select, sugestão, sugestão não
passa por cima do gravado, grava CRT 4, cliente).
