---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [produtos, monitoramento-processos, djen]
---

# DJEN por número e por nome — monitorar e descobrir sem sessão

Até 05/11/2026 o DJEN só era varrido **por OAB** (`VarreduraOab`). Processo de tribunal sem fonte de
acervo e sem OAB cadastrada ficava sem acompanhamento nenhum: a ficha parada na tela.

Duas medições de 05/11/2026 na API pública (`comunicaapi.pje.jus.br/api/v1/comunicacao`) abriram o
caminho — **sem login, sem captcha, sem custo**:

| Parâmetro | Vale? | Prova |
|---|---|---|
| `numeroProcesso` | 🟢 **filtra** | 4 intimações de um processo do TJES, com datas (05/11, 04/11, 10/09, 26/06) |
| `nomeParte` | 🟢 **filtra** | 350 publicações → **141 processos distintos** de uma razão social no TJES |
| `numeroDocumento` | 🔴 **ignorado** | devolve `count` total sem filtro |
| `cpfCnpjParte` | 🔴 **ignorado** | idem — pareceria "10 mil publicações deste CPF" |

🔴 **Logo: descoberta por CPF/CNPJ não existe no DJEN.** Quem precisa de documento usa o acervo do
tribunal (fonte própria) ou o PDPJ/JUSBR logado. O que existe aqui é nome — e nome tem homônimo.

## Monitorar pelo número — `djen:varrer-numeros`

`App\Services\Djen\VarreduraNumeroDjen` + `DjenVarrerNumerosCommand`.

```bash
php artisan djen:varrer-numeros --tribunal=8.08          # só os monitorados do TJES
php artisan djen:varrer-numeros --processo=5000476742026… # um número, monitorado ou não
php artisan djen:varrer-numeros --dias=90 --limite=50
```

- A publicação vira **`ProcessoMovimentacao`** com `rotulo = 'djen'`; `Intimação` entra como
  `TIER_CRITICO`, o resto como `TIER_RELEVANTE`.
- 🔴 **Identidade do ato é a MESMA do caminho da OAB** (`hashDe(data, 'djen #id')`), então a mesma
  publicação vista pelos dois caminhos é **uma** linha do tempo, não duas.
- ⚠️ **Não grava `djen_comunicacoes`**: a tabela tem `oab_monitorada_id` NOT NULL e é o ledger da
  varredura por OAB. Aqui o produto é a movimentação.
- ⚠️ `notificada_em` fica NULO de propósito: quem avisa é o `NotificadorMovimentacoes` do processo
  monitorado (no caminho da OAB quem avisa é o `NotificadorIntimacoesOab`, e marcar aqui silenciaria
  o alerta).
- 🔴 **DJEN sem resposta não marca verificação.** Se marcasse, a janela avançaria sobre dias que
  ninguém leu e a publicação perdida não voltaria. Janela padrão: desde a última verificação com
  2 dias de folga, ou 30 dias no primeiro contato.

## Descobrir pelo nome — `djen:descobrir-por-nome`

`App\Services\Djen\DescobertaPorNomeDjen` + `DjenDescobrirPorNomeCommand`.

```bash
php artisan djen:descobrir-por-nome "RAZAO SOCIAL LTDA" --tribunal=TJES --documento=00000000000000
```

Agrupa por processo (publicações, primeira e última data, classe, órgão) e devolve **`confianca`**:

| Confiança | Quando | O que fazer |
|---|---|---|
| `documento_confere` | o nome bate com um cadastro NOSSO que tem o documento do alvo | pode ir para a carteira |
| `nome_exato` | destinatário idêntico ao nome pedido | revisar antes de afirmar |
| `homonimo_possivel` | nome igual em mais de um documento do cadastro, ou destinatário que só *contém* o nome | **não** atribuir sem conferência |

⚠️ **Publicação ≠ acervo, e os números não batem de propósito.** No mesmo alvo, o DJEN apontou 141
processos (histórico publicado, inclusive encerrados) e o TJES contou **26 registros** que impedem
certidão negativa (ativos). As duas leituras são honestas e respondem perguntas diferentes.

## Pendências

- [ ] Entrada no scheduler (`routes/console.php` é de edição coordenada) para o
      `djen:varrer-numeros` rodar diário nos monitorados sem fonte de acervo.
- [ ] Link deste doc no `README.md` da feature (o arquivo estava em edição por outra sessão).
- [ ] Virar a descoberta por nome em fonte vendável, ou em botão na vigilância de partes, com a
      `confianca` visível na tela.
