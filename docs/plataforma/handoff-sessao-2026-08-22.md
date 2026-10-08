---
status: em-andamento
atualizado: 2026-08-22
owner: OficialData
tags: [handoff, api, provedores, marca, onr]
---

# Handoff — sessão de 2026-08-21/22

> ⏳ **Nasce com validade.** Quando as três pendências abaixo fecharem, o que sobreviver migra para o
> doc da feature e **este arquivo é APAGADO** — é a regra do [`../README.md`](../README.md), e foi
> por não segui-la que 14 handoffs concluídos precisaram ser removidos de uma vez nesta sessão.

## O que entrou (5 commits, nenhum pushado)

| Commit | O quê |
|---|---|
| `ab6ad47b` | **API pública — Fase 1 (a porta)**: Bearer + escopo por fonte, 28 testes |
| `59e577df` | **Renomeação `fiscaldock` → `oficialdata` na infra** |
| `26dc2474` | Destilação de 14 handoffs + Fase 1 registrada nos docs |
| `3f95f6f4` | **Caixa nos provedores**: ledger de custo, saldo e margem real, 22 testes |
| `917193b5` | Auditoria dos R$ 15,24 + API no README versionado |

### API pública — só a PORTA existe

`GET /v1/token` responde; `/app/apis/tokens` emite. **Nenhuma fonte é chamável por API** — faltam as
fases 2–8 (envelope de consulta, dinheiro, tempo, limites, observabilidade).
Contrato: [`api/padrao-de-implementacao.md`](api/padrao-de-implementacao.md) · resumo versionado no
`README.md` da raiz.

### Caixa nos provedores — `/app/admin/provedores`

O `header.price` era lido e **jogado fora**; agora vira linha em `provedor_custos`, gravada pelo
`ProviderObservado` (o ponto por onde as 12 entradas do provedor passam). Saldo do ONR é **lido** no
portal; o da InfoSimples é **derivado** de marco, porque eles não expõem endpoint de saldo. Marcos
iniciais já registrados em produção: InfoSimples R$ 122,52 · RI Digital R$ 130,34.

### Marca

Infra inteira renomeada: projeto Compose, 8 containers, 3 imagens, bancos, 6 funções PostgreSQL,
volume do RPA, `.env`, script e cron de backup. O que ainda diz `fiscaldock` é **endereço de
terceiro** (webhook do Mercado Pago, DNS, caixas de e-mail) e fica.

## 🔴 O que falta

### 1. ~~ONR — as duas cobranças~~ ✅ ENCERRADO em 22/08

Conferido assim que o portal voltou: `PB260800065219` pago sem pedido no PNB; `PB260800065245` com
saldo debitado e cobrança em aberto. **Decidido: deixar o pendente vencer (24/08) e dispensar os
chamados** — os R$ 15,24 ficam como perda registrada, porque o que importava era o defeito não
voltar, e isso já está coberto (linha antes do dinheiro, `divergente` fora da varredura, disjuntor
abrindo por `TIMEOUT`). Trilha completa em [`rpa/auditoria-15-24-onr.md`](../provedores/onr/auditoria-15-24-onr.md).

### 2. Fases 2–8 da API

O cliente autentica e descobre o que pode chamar, mas não consegue chamar nada. É o que vira receita.

### 3. ~~Push~~ ✅ FEITO em 22/08 — mas a árvore anda sozinha

O push saiu. Como duas sessões dividem o mesmo working tree, o branch já voltou a ficar à frente do
remoto minutos depois: **conferir `git rev-list --count origin/<branch>..HEAD` antes de dar por
empurrado**, não a lembrança de ter empurrado.

## Achados que não são pendência, mas mudam decisões

- ✅ **Com a origem fora do ar, `RpaDisponibilidade::disponivel()` seguia `true`** — medido duas
  vezes, e **corrigido em 2026-08-22**. O disjuntor só abria com `FONTE_EM_MANUTENCAO`, e desta vez
  o portal caiu sem servir página nenhuma (só timeout), então a Pesquisa Prévia seguiu vendável com
  a origem morta. Agora quem alimenta o disjuntor é o `RpaClient::chamar()` — a porta única do
  container —, `TIMEOUT` abre na 2ª falha seguida e qualquer resposta boa fecha. A resolução passou
  de 24 h (canário diário) para 1 h (`rpa:sessao-manter`, horário), sem uma chamada nova.
- **A trava `RPA_ONR_PERMITIR_PROTOCOLO` está ABERTA por decisão do Felipe** (já está vendendo, e
  testa manualmente pela aba de consultas). Não fechar sem falar com ele.
- ✅ **O bug do `fornece(): []`** que repetiria o lote 339 está corrigido, e a varredura do catálogo
  inteiro em 22/08 **não achou nenhuma outra fonte** com o problema.

## Armadilhas pagas nesta sessão — não repetir

| Armadilha | O que aconteceu |
|---|---|
| **Dependência nova derruba prod inteira** | `vendor/` vem da IMAGEM e `app/` do bind-mount: o `composer require` do Sanctum publicou o código sem o pacote e **tudo virou 500** até o rebuild. Guarda `class_exists()` no provider por isso |
| **Renomear dentro de regex de redirect** | Trocar `fiscaldock` no `redirectregex` do Traefik fez o domínio legado **servir o site** em vez de redirecionar |
| **Renomear banco quebra o cron de backup** | `DB_NAME` hardcoded no script do host: o backup das 02:30 falharia calado |
| **`sanctum.guard` default `['web']`** | Faria cookie de sessão autenticar a API **sem token**, com escopo total |
| **Custo zero ≠ lucro** | A primeira versão do painel mostrou "100% de margem" em 7 fontes que só não tinham custo medido ainda |
| **`git add` por caminho não basta** | A árvore é compartilhada: um commit engoliu 14 arquivos que a outra sessão deixara em stage. **Conferir `git diff --cached --name-only` DEPOIS do add, sempre** |
| **Suíte paralela corrompe o banco de teste** | Duas sessões com `RefreshDatabase` no mesmo banco = `drop table` no meio do insert alheio. Isolar num banco próprio com `pest -c` |

## Log

- **2026-08-22** — Handoffs F2/F3 destilados e apagados: `perfil_id` no cabeçalho foi para
  [`rpa/onr-ridigital.md`](../provedores/onr/onr-ridigital.md), a trilha de saldo para a auditoria, e multi-UF,
  projeção e certificado A1 viraram linha no [`../backlog.md`](../backlog.md).
- **2026-08-22 (tarde)** — Disjuntor da origem corrigido (abre por `TIMEOUT` na 2ª seguida, ouvindo
  o tráfego que já existe), copy do e-mail do canário separada por causa (origem fora ≠ forma
  mudou) e `rpa:canario` reagendado com `->timezone('America/Sao_Paulo')` — sem isso disparava
  04:20 daqui, e foi por isso que o alerta chegou de madrugada. 107 testes da camada RPA verdes.
