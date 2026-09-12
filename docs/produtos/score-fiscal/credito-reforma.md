---
status: concluido
atualizado: 2026-06-24
owner: OficialData
tags: [produtos, score-fiscal, credito-reforma]
---

# Score de Crédito IBS/CBS (Reforma Tributária) — Spec

> Status (2026-06-24): **COMPLETO e em prod** — backend (config + `fatorCreditoRegime` +
> `scoreCreditoReforma` + migration + persist + backfill 48 scores + `CreditoRiscoReformaService`)
> **e frontend** (coluna "Crédito IBS/CBS" na lista `/app/score-fiscal`, card R$ no detalhe do
> fornecedor, explicador "Crédito IBS/CBS na Reforma" com base legal). 50 testes verdes.
> Extensão do [Score Fiscal](README.md). Reaproveita `RiskScoreService`,
> `participante_scores`, dados do EFD (`EfdNota`/`Participante`) e a camada de consultas.
> **Não toca** ingestão EFD nem o motor de consulta — é costura em cima do que já roda.
>
> **Base legal e fontes:** ver [credito-reforma-fundamentacao-legal.md](credito-reforma-fundamentacao-legal.md)
> (lei, raciocínio e o que é premissa parametrizável vs. texto de lei — para auditoria).

---

## 1. O que é a feature (em uma frase)

Para cada **fornecedor** que aparece nas notas de **entrada** do cliente (escrituradas no EFD),
estimar **quanto de crédito de IBS/CBS esse fornecedor pode fazer o cliente PERDER** sob as regras
da Reforma Tributária — e ranquear os fornecedores por esse valor em R$.

É **previsão de risco**, não garantia. O motivo do "não garantia" está na seção 7 (Limitações).

---

## 2. Por que isso existe (fundamento legal)

A Reforma (EC 132/2023, regulamentada pela **LC 214/2025**) muda o critério do crédito:

- **Antes** (ICMS/PIS/Cofins): não-cumulatividade — destacou na nota, credita.
- **Agora** (IBS/CBS): crédito **condicionado** a dois fatos:
  1. **Regime do fornecedor** — quem está fora do regime regular gera **pouco ou nenhum**
     crédito para o comprador (Simples Nacional sem opção, MEI).
  2. **Recolhimento efetivo** do imposto na etapa anterior (art. 47 LC 214/2025): o crédito
     só se confirma quando o tributo foi pago (garantido em 2027+ pelo *split payment*).

Esta feature ataca o item **(1)** com dado que já temos hoje. O item **(2)** é tratado como
**sinalização** (não como número), porque a confirmação de recolhimento ainda não tem fonte
pública (ver seção 7).

> **Base do fator do Simples:** o Simples só transfere crédito integral se **optar pelo regime
> regular de IBS/CBS** (art. 41, §3º, LC 214/2025). Sem essa opção, transfere o crédito reduzido.

---

## 3. Como funciona — explicação para o contador (auditável)

Esta seção é o **manual de auditoria**. Qualquer número exibido na tela pode ser reconstruído à
mão seguindo os passos abaixo. Nada é "caixa-preta".

### 3.1 Os três insumos de cada fornecedor

| Insumo | O que é | De onde vem (rastreável) |
|---|---|---|
| **Volume de entradas (V)** | Soma do valor das notas de **entrada** daquele fornecedor no período | Tabela `efd_notas`, somando `valor_total` onde `participante_id` = o fornecedor, `tipo_operacao = 'entrada'`, dentro do período |
| **Regime tributário** | Se o fornecedor é Regime Normal, Simples ou MEI | Campo `crt` da tabela `participantes` (vem do **próprio EFD**, registro 0000/notas) — confirmado/atualizado pela consulta `regime_tributario` (plano Validação+) |
| **Alíquota de referência (α)** | Carga estimada de IBS+CBS | Parâmetro configurável. Estado pleno = **28%** (estimativa de trabalho — orientação do contador; o IVA tem variação. Trava legal mínima 26,5%, LC 214/2025 art. 18). Por ano da transição: `aliquotas_por_fase` (2026 ~1% … 2032 ~16,5% … 2033 pleno) via `aliquotaPara($ano)` |

### 3.2 O fator de crédito por regime

O **fator** é a fração do imposto que, segundo a regra, **vira crédito aproveitável** pelo comprador:

| Regime do fornecedor | CRT (código no EFD) | Fator de crédito | Significado |
|---|---|---:|---|
| Regime Normal (Lucro Real/Presumido) | 3 | **1,00** | gera crédito integral |
| Simples **híbrido** (optou por IBS/CBS fora do DAS) | 1 ou 2 + flag opção | **1,00** | gera crédito integral. ⚠️ **não implementado hoje** — sem fonte da opção semestral, ver nota |
| Simples **unificado** (IBS/CBS dentro do DAS) | 1 ou 2 | **0,15** *(parâmetro)* | gera só o crédito embutido no DAS |
| MEI | 1 (porte MEI) | **0,00** | não gera crédito |
| Regime não identificado | — | **null** | não calcula; sinaliza "verificar regime" |

> O fator **0,15** do Simples é um **parâmetro de configuração**, não um número fixo da lei. A LC
> 214/2025 limita o crédito do Simples unificado ao **IBS/CBS efetivamente pago dentro do DAS**
> ("significativamente menor que a alíquota cheia"). Para um optante típico, esse embutido ≈ 3,5%–4%
> da receita (parcela do DAS que substitui ICMS+ISS+PIS+COFINS); sobre o IVA pleno (~28%) fica da ordem de ~0,15 (estimativa do contador).
> Varia por **Anexo/faixa** (~0,08 na faixa baixa … ~0,35 perto do sublimite) — como não temos o
> Anexo do fornecedor, usamos um único valor médio, revisável. Isolado num ponto do código (seção 5).
>
> ⚠️ **Limitação:** o Simples que **opta pelo regime híbrido** transfere crédito **integral** (fator
> 1,0), mas **não há fonte de dado da opção semestral** hoje. Logo **todo** Simples cai no fator
> reduzido — pode **superestimar o risco** de um fornecedor que optou pelo híbrido. Honesto assumir.

### 3.3 A conta (fórmula)

Para cada fornecedor **F**, no período:

```
Crédito potencial      CP = V × α
Crédito aproveitável    CA = V × α × fator
Crédito EM RISCO        CR = CP − CA = V × α × (1 − fator)
```

- **CP** = o crédito que existiria se o fornecedor fosse Regime Normal regular.
- **CA** = o crédito que o cliente realmente aproveita comprando desse fornecedor.
- **CR** = a **perda estimada** — o número que a feature destaca.

O **total da carteira** = soma de **CR** de todos os fornecedores.

### 3.4 Exemplo numérico completo (reproduza à mão)

Cliente com 3 fornecedores, período de 12 meses, **α = 28%** (estado pleno, estimativa de trabalho — trava legal mínima 26,5%):

| Fornecedor | Regime | Volume entradas (V) | Fator | CP = V×α | CA = CP×fator | **CR = CP−CA** |
|---|---|---:|---:|---:|---:|---:|
| A | MEI | R$ 120.000,00 | 0,00 | R$ 33.600,00 | R$ 0,00 | **R$ 33.600,00** |
| B | Simples (unificado) | R$ 200.000,00 | 0,15 | R$ 56.000,00 | R$ 8.400,00 | **R$ 47.600,00** |
| C | Regime Normal | R$ 500.000,00 | 1,00 | R$ 140.000,00 | R$ 140.000,00 | **R$ 0,00** |
| | | | | | **Total em risco** | **R$ 81.200,00** |

Leitura: comprando desses fornecedores, o cliente deixa de aproveitar **R$ 81.200/ano** de
crédito de IBS/CBS no estado pleno. A maior perda vem de **B** (Simples) e **A** (MEI). Ação possível:
renegociar, trocar fornecedor, ou exigir que o Simples **opte pelo regime híbrido** (zera a perda de B).

Conferência do fornecedor A, passo a passo:
1. `120.000 × 0,28 = 33.600` (crédito potencial)
2. `33.600 × 0,00 = 0` (aproveitável — MEI não gera)
3. `33.600 − 0 = 33.600` (em risco). ✔

> Por ano da transição, troque α: ex. 2027 (~8,9%) → A = `120.000 × 0,089 = 10.680` em risco.
> O detalhe na UI usa o **estado pleno**; `aliquotaPara($ano)` permite simular cada fase.

### 3.5 Classificação por fornecedor (semáforo)

Derivada do fator (= `1 − fator` = % de perda sobre o potencial):

| Cor | Perda | Caso típico |
|---|---|---|
| 🟢 Verde | 0% | Regime Normal (ou Simples híbrido) — gera crédito cheio |
| 🟡 Amarelo | parcial (~85%) | Simples unificado (dentro do DAS) |
| 🔴 Vermelho | 100% | MEI — não gera crédito |
| ⚪ Cinza | — | Regime não identificado (consultar) |

> Os limiares espelham o padrão de flag já usado em `CruzamentoApuracaoService`
> (verde/amarelo/vermelho), para o sistema falar uma língua só.

### 3.6 Sinalização de recolhimento (flag, NÃO entra no R$)

Mesmo um fornecedor **verde** (Regime Normal) pode ter o crédito travado se **não recolher** o
imposto (art. 47). Quando a consulta aponta o fornecedor **irregular** (CND Federal negada /
indício de devedor contumaz), a tela mostra um **alerta** ("gera crédito, mas recolhimento
incerto") — mas **não desconta em R$**, porque não há como medir a probabilidade hoje. É
qualificador, não cálculo. Isso evita inventar número.

---

## 4. De onde cada dado vem (trilha de auditoria no banco)

Um auditor consegue refazer **qualquer número** consultando estas tabelas:

| Tabela / coluna | Papel | Origem |
|---|---|---|
| `efd_notas` (`participante_id`, `valor_total`, `tipo_operacao`, `data_emissao`) | Volume de entradas (V) | Importação do EFD do cliente |
| `participantes` (`crt`, `regime_tributario`, `documento`, `razao_social`) | Regime do fornecedor | EFD + consulta `regime_tributario` |
| `participante_scores` (`score_credito_reforma`, `dados_consultados`) | Resultado por fornecedor | Calculado por `RiskScoreService` |
| `consulta_resultados` (`resultado_dados.cnd_federal`) | Insumo da flag de recolhimento | Camada de consultas (InfoSimples) |

Parâmetros (α e fator do Simples) ficam em **config versionada** (`config/reforma.php`),
não hardcoded espalhado — auditável por commit.

---

## 5. Edições técnicas (mapa de implementação)

### 5.1 `RiskScoreService` — eixo de crédito separado

**Decisão de design:** o crédito é eixo **ortogonal** ao score de conformidade. **Não** entra no
`$pesos` (`RiskScoreService.php:21`) nem em `calcularScoreTotal()` — senão um MEI 100% regular
(CNDs verdes) inflaria o risco de conformidade indevidamente. Segue o padrão dos sub-scores
(coluna própria, igual `score_cadastral`).

Adicionar:

```php
/**
 * Eixo CRÉDITO IBS/CBS (ortogonal ao score de conformidade).
 * 0 = gera crédito integral; 100 = não gera; null = regime desconhecido.
 */
public function scoreCreditoReforma(array $dados, ?Participante $alvo = null): ?int
{
    $fator = $this->fatorCreditoRegime($alvo, $dados);     // 0..1 ou null
    return $fator === null ? null : (int) round((1 - $fator) * 100);
}

/** Fração do imposto que vira crédito para o comprador (0..1). Único ponto da regra de regime. */
public function fatorCreditoRegime(?Participante $alvo, array $dados): ?float
{
    // lê crt (EFD) ?? regime_tributario (consulta); aplica tabela 3.2;
    // Simples → config('reforma.fator_simples_sem_opcao'); MEI → 0.0; Normal → 1.0
}
```

Persistir em `persistirScore()` (`RiskScoreService.php:161`):
```php
'score_credito_reforma' => $this->scoreCreditoReforma($dados, $alvo),
```
⚠️ `persistirScore()` hoje recebe só o id do alvo. Passar o `Participante` (já disponível em
`atualizarScore()`, `:135`) para conseguir ler `crt`.

### 5.2 Migration + model

- Migration nova: `participante_scores` ganha `score_credito_reforma` smallInteger nullable.
- `ParticipanteScore.php`: add `'score_credito_reforma'` ao `$fillable` e `=> 'integer'` no `$casts`.

### 5.3 `CreditoRiscoReformaService` (novo — camada financeira)

`app/Services/Reforma/CreditoRiscoReformaService.php` — converte o fator (adimensional) em R$
multiplicando pelo volume do EFD. Lê `EfdNota::entradas()` (scope em `EfdNota.php:255`),
`Participante`, `ParticipanteScore`. Métodos:

```php
exposicaoPorFornecedor(int $clienteId, string $compIni, string $compFim): array  // ranking CR por fornecedor
resumo(int $clienteId, string $compIni, string $compFim): array                  // total + % por classe de regime
```

### 5.4 Config nova — `config/reforma.php`

```php
return [
    'aliquota_referencia'        => env('REFORMA_ALIQUOTA_REF', 0.28), // IVA pleno (2033+), estimativa ~28% (trava legal mín. 26,5%)
    'aliquotas_por_fase'         => [2026 => 0.010, 2027 => 0.089, /* … */ 2032 => 0.165], // por ano
    'fator_simples_sem_opcao'    => env('REFORMA_FATOR_SIMPLES', 0.15),
    // transição: alíquota por fase/ano, quando for o caso
];
```

### 5.5 Frontend

Reusa `resources/views/autenticado/notas/dashboard.blade.php` (já tem `renderTribSaldos`).
Nova aba/cartão: "Crédito IBS/CBS em risco por fornecedor" — ranking + total + semáforo.

### 5.6 Dívida do plano (independente desta feature)

A mudança de planos deixou o peso `compliance` (0.15, fonte `cgu_cnc`+`cnj_improbidade`) **sem
fonte em nenhum plano ativo** (só `due_diligence`, inativo). A renormalização dinâmica absorve,
mas convém **zerar o peso explicitamente** ou reativar uma fonte de sanção barata. Não bloqueia
esta feature; registrado aqui para não se perder.

---

## 6. Resumo das peças

| # | Arquivo | Ação | Tamanho |
|---|---|---|---|
| 1 | migration nova | coluna `score_credito_reforma` | trivial |
| 2 | `RiskScoreService` | `scoreCreditoReforma()` + `fatorCreditoRegime()` + persist + passar `$alvo` | pequeno |
| 3 | `ParticipanteScore` | fillable/cast | trivial |
| 4 | `CreditoRiscoReformaService` (novo) | camada R$ × volume | pequeno-médio |
| 5 | `config/reforma.php` (novo) | α + fator Simples | trivial |
| 6 | View | aba "crédito em risco" | médio |
| 7 | `$pesos['compliance']` | zerar peso morto (decisão) | trivial |

---

## 7. Limitações (honestidade — o contador precisa saber)

1. **É previsão, não garantia.** Estima o crédito que o **regime** do fornecedor permite. Não
   confirma que o imposto foi **recolhido** — isso só existe via *split payment* / apuração
   assistida do Comitê Gestor (2027+), que ainda não têm API pública.
2. **A alíquota é referência**, não a alíquota real da operação (que varia por NCM/setor/regime
   específico e pela fase de transição). Serve para dimensionar risco, não para apurar imposto.
3. **O fator do Simples (0,15) é estimativa** parametrizável; varia por Anexo/faixa do fornecedor
   (~0,08–0,35) e muda quando a regulamentação fechar o percentual, ou se o fornecedor optar pelo
   regime híbrido. Hoje, sem dado da opção, **todo** Simples usa o fator reduzido (pode superestimar).
4. **Depende da qualidade do EFD e da consulta.** Fornecedor sem regime identificado vira "cinza"
   (não calcula) — não é chutado.
5. **Não recomenda ação automaticamente.** Aponta o risco; trocar fornecedor ou exigir opção é
   **decisão do contador/empresa**.

---

## 8. Decisões em aberto (precisam de validação humana)

- **α (alíquota de referência):** pleno **28%** (estimativa de trabalho — orientação do contador; o IVA tem variação. Trava legal mínima 26,5%, LC 214/2025 art. 18; Min. Fazenda: IBS 17,7% + CBS 8,8%) + tabela por fase (`aliquotas_por_fase`). Definitiva fixada por Resolução do Senado (cálculo do TCU) — revisar quando publicada.
- **Fator do Simples sem opção:** confirmar a estimativa com a regulamentação vigente.
- **Período padrão da tela:** últimos 12 meses vs. competência corrente vs. ano-calendário.
- **Reativar ou zerar** o peso `compliance` morto no score de conformidade.

---

## 9. Parametrização via `.env` (como ajustar as alíquotas)

Todas as premissas estão no `.env` (bloco "REFORMA TRIBUTÁRIA"), lidas por `config/reforma.php`.
São os únicos números a tocar quando sair a alíquota oficial — sem mexer em código.

| Variável `.env` | Default | Significado |
|---|---:|---|
| `REFORMA_ALIQUOTA_REF` | `0.28` | Alíquota total IBS+CBS no **estado pleno** (2033+). Estimativa de trabalho ~28% (IVA varia; trava legal mínima 26,5%, LC 214/2025 art. 18) |
| `REFORMA_ALIQUOTA_2026` | `0.010` | Total efetivo 2026 (teste) |
| `REFORMA_ALIQUOTA_2027` / `_2028` | `0.089` | CBS plena 8,8% + IBS ~0,1% |
| `REFORMA_ALIQUOTA_2029` … `_2032` | `0.107`…`0.165` | CBS 8,8% + IBS rampando (10%→40% de ~19,2%) |
| `REFORMA_FATOR_SIMPLES` | `0.15` | Fração de crédito do Simples unificado (embutido no DAS); varia por Anexo/faixa |

### Como aplicar uma mudança

1. Edite o valor no `/var/www/html/.env` (de preferência **em lugar**, sem reescrever o arquivo).
2. Rebuild da config (ela é cacheada em prod):
   ```bash
   docker exec -u www-data oficialdata-app-1 php artisan config:clear
   docker exec -u www-data oficialdata-app-1 php artisan config:cache
   ```
3. Confira que pegou:
   ```bash
   docker exec oficialdata-app-1 grep REFORMA_ALIQUOTA_REF /var/www/html/.env
   ```
4. **Gotcha** — `.env` é bind-mount de **arquivo único** (`:ro`): se o editor reescrever o arquivo
   (inode novo), o container continua vendo o `.env` antigo. Se o passo 3 não bater, **remonte**:
   ```bash
   cd /var/www/html && docker compose -p fiscaldock up -d --force-recreate app
   # depois repita config:clear && config:cache
   ```
   (`config/reforma.php` é bind-mount de **diretório** — editar lá direto **não** tem esse gotcha,
   é a alternativa se preferir não mexer no `.env`.)

Mudou → reflete na lista, no card e no explicador na hora.
