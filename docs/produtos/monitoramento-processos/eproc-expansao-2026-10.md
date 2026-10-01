---
status: pendente
atualizado: 2026-10-01
owner: Felipe
tags: [produtos, monitoramento-processos, eproc, tjac, tjms, tjse, tjto, expansao, spec]
---

# Spec — expansão do eproc: TJAC, TJMS, TJSE (e TJTO a investigar)

> Para o agente que vai implementar. Escrita em 2026-10-01 a partir de medição feita no mesmo dia
> ([censo SAJ](mapa-sistemas-tribunais.md#censo-saj--2026-10-01-remedido),
> [estudo de cobertura](estudo-cobertura-e-fila.md)). Decisão do Felipe: **só e-SAJ e eproc**, e o
> e-SAJ já está completo (6 TJs, 13 portas, todas lidas). Crescer agora é eproc.
>
> Leia antes de codar: `CLAUDE.md`, [`eproc-direto.md`](eproc-direto.md) (§Adicionar outra
> instalação e §As armadilhas desta família — todas valem aqui) e
> [`docs/provedores/tjsc-eproc/`](../../provedores/tjsc-eproc/README.md), que é a instalação mais
> recente e o molde a copiar.

## Por que estes tribunais

Onde a publicação nova nasce (DJEN, 29/09–01/10):

| TJ | eproc | e-SAJ | o que lemos hoje |
|---|---|---|---|
| **TJMS** | 131 | 149 | só o e-SAJ → **metade do processo novo escapa** |
| **TJAC** | 235 | 0 | só o e-SAJ (legado) → **todo processo novo escapa** |
| **TJSE** | 220 (+78 sistema próprio) | — | nada |
| **TJTO** | 273 | — | nada |
| TJRS | 155 | — | nada — fora desta spec (`403` Cloudflare em datacenter E residencial) |

TJMS e TJAC vêm primeiro: já vendemos esses tribunais e o cliente acha que está coberto.

## Estado medido dos portais (2026-10-01)

Sonda: `GET {url}/{app}/externo_controlador.php?acao=processo_consulta_publica`, do IP de produção
(`dc`) e da saída residencial IPRoyal (`res`).

| destino | `url` / `app` | dc | res | campos no formulário | captcha |
|---|---|---|---|---|---|
| TJAC 1º | `https://eproc1g.tjac.jus.br` · `eproc` (a raiz também serve) | ✅ 200 | ✅ 200 | `txtNumProcesso · txtCpfCnpj · txtStrOAB · txtStrParte · txtNumChave` | imagem (`txtInfraCaptcha`) |
| TJAC 2º | `https://eproc2g.tjac.jus.br` · `eproc` | ✅ 200 | ✅ 200 | idem | imagem |
| TJMS 1º | `https://eproc1g.tjms.jus.br` · `eproc` | ❌ 403 | ✅ 200 | idem | **Turnstile** + imagem |
| TJMS 2º | `https://eproc2g.tjms.jus.br` · `eproc` | ❌ 403 | ✅ 200 | idem | imagem |
| TJSE 1º | `https://eproc1g.tjse.jus.br` · `eproc` | ❌ 405 | ✅ 200 | idem | **Turnstile** + imagem |
| TJSE 2º | `https://eproc2g.tjse.jus.br` · `eproc` | ❌ 405 | ✅ 200 | idem | **Turnstile** + imagem |
| TJTO 1º | `https://eproc1.tjto.jus.br` · `eprocV2_prod_1grau` | ❌ **404 na ação** | ❌ 404 | — | — |

⚠️ São formulários que RESPONDEM, não acervo medido. Nada aqui prova relação por CPF/CNPJ, trilha
inteira, teto ou prazo — isso é a Fase 1 de cada tribunal.

⚠️ O `405`/`403` do datacenter não é veto: a residencial passa. Decidir por tribunal se a saída
residencial é obrigatória (como `tjrj` 2º grau) — ela custa GB de uma franquia de 1 GB/mês que já
serve a 42 fontes TRT ([estudo](estudo-cobertura-e-fila.md#bloqueio-captcha-e-custo-por-verificação)).

**TJTO:** `processo_consulta_publica` dá `404` (o servidor recusa a AÇÃO, não o host);
`processo_seleciona_publica` responde `200` (página de processo) e o documento público do permalink
do DJEN abre. A busca pode ter mudado de nome ou de host. **Investigar e relatar; não implementar
sem formulário de busca encontrado.**

## 🔴 A decisão central: dois sistemas no mesmo tribunal+grau

TJMS e TJAC já têm fonte e-SAJ (`tjms_esaj_*`, `tjac_esaj_*`). O `TribunalRouter` devolve UMA fonte
por tribunal+grau — com as duas registradas, quem decide hoje é a ORDEM de registro, e metade dos
processos iria para o sistema errado, devolvendo "não localizado" sem erro.

**O número denuncia o sistema** (DJEN, 4 dias, primeiro dígito do sequencial):

| TJ | eproc | e-SAJ |
|---|---|---|
| TJMS | `5…` (373 de 373) | `0…` (todos) |
| TJAC | `5…` (684 de 694); `0…` = migrados | `0…`/`1…` |
| TJSE | `5…` (665 de 672) | — |
| TJSP (referência) | `4…` novos; `0…`/`1…` migrados | `0…`/`1…` |

Requisitos:

1. **Roteamento por número.** Num tribunal com e-SAJ e eproc, processo com sequencial `5…` vai ao
   eproc; os demais, ao e-SAJ. A regra mora num lugar só (o roteador ou um contrato que a fonte
   declara, por exemplo "reconheço este número"), nunca espalhada pelos chamadores. Medir de novo no
   DJEN antes de fixar o dígito por tribunal.
2. **Migração e-SAJ → eproc com o mesmo número** (o `0…` do eproc do TJAC): o detector
   `App\Support\Monitoramento\MigracaoDeSistema` já marca `extras.migrado_para = eproc` a partir do
   ato do e-SAJ. Hoje `temPortaDeDestino()` só aceita o TJSP; com a fonte eproc do tribunal no ar, o
   processo migrado deve passar a ser lido nela — não pausado. Conferir a frase de migração do
   TJMS/TJAC antes de confiar (a medida foi no TJSP e no TJCE).
3. **Não-encontrado não é ausência.** Processo pedido ao sistema errado volta `nao_encontrado`; antes
   de afirmar "não existe neste tribunal", tentar o outro sistema do mesmo tribunal (é o que o
   `EsajProvider::porNumero` já faz no TJSP).
4. **Busca por CPF/CNPJ e vigilância** consultam OS DOIS sistemas (são acervos diferentes); a
   persistência já deduplica por `(user_id, numero_cnj)`.

## Escopo, em fases

### Fase 1 — medir cada destino (antes de qualquer classe)

Para TJAC 1º/2º, TJMS 1º/2º, TJSE 1º/2º, pelo `EprocProvider` em modo de sonda (ou `esaj:smoke`
depois da config, gate desligado):

- por número: ficha abre? trilha inteira (evento 1 ao último)? `Data inicial da contagem do prazo`
  aparece? documento público?
- por CNPJ de grande litigante (Banco do Brasil `00000000000191`, INSS `29979036000140`): relação
  vem? teto declarado (o TJMG escreve "1000 primeiros")? colunas autor/réu?
- por OAB (`txtStrOAB` = UF + número com zeros até 6 dígitos, ver `App\Support\Oab`): devolve?
- captcha: tipo, taxa de acerto, custo; saída: datacenter ou residencial obrigatória?

Cada chamada paga entra no `smokes.md` do provedor (ver Fase 2). Orçamento: até R$ 2,00 no total.

### Fase 2 — implementar (molde: TJSC)

Por destino, a receita de [`eproc-direto.md`](eproc-direto.md#adicionar-outra-instalação):

1. `config/consultas.php` → `providers.eproc.portais.{tjac|tjms|tjse}.{primeiro-grau|segundo-grau}`
   com `habilitado` por env (`EPROC_TJAC_1G_HABILITADO` etc., **default `false`**), `url`, `app`,
   `captcha`, `teto_relacao` (só se medido), `custo_captcha`, `via_proxy_residencial`.
2. Classe de ~40 linhas estendendo `EprocProcessosFonteBase` (ver `TjscEprocPrimeiroGrauFonte`).
3. Registro no `AppServiceProvider`; liberação em `advocacia.fontes_publicas_liberadas`
   (⚠️ em produção a lista efetiva vem do `.env`, `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`); vitrine
   (`grupos.processual`), esfera, órgão/logo (`config/orgaos.php`), escada `precos_por_plano`,
   palavras de busca, e os dois mapas do `ResultadoDetalhePresenter` (ordem e sigla) — `grep -rn
   tjsc_eproc_primeiro_grau config app` lista todos os pontos.
4. Se a saída for residencial: ponto no `App\Support\Egresso\Catalogo`.
5. `EsajProcessosFonteBase::BUSCA_POR_OAB_MEDIDA` (ou o equivalente eproc) só com OAB MEDIDA.
6. Roteamento por número + migração + fallback (§decisão central), com testes.
7. `docs/provedores/{tjac|tjms|tjse}-eproc/` com os 3 arquivos (`README.md` contrato, `catalogo.md`,
   `smokes.md` ledger) — rito em [`docs/provedores/README.md`](../../provedores/README.md).

### Fase 3 — homologar e ligar

Gate ligado só depois de: smoke real por número e por CNPJ nos dois graus, trilha conferida contra
o portal num processo com mais de 10 eventos, prazo extraído, e roteamento provado com um `5…` e um
`0…` do mesmo tribunal. Ligar = env + `config:cache` (www-data) em app/worker/scheduler + `queue:restart`
**e conferir o PID** dos 3 workers (CLAUDE.md §queue:restart).

## Critérios de aceite

- [ ] Processo `5…` do TJMS/TJAC/TJSE monitorado lê o eproc; `0…` do mesmo tribunal segue no e-SAJ.
- [ ] Processo migrado (`extras.migrado_para = eproc`) do TJMS/TJAC é lido no eproc, não pausado.
- [ ] Busca por CNPJ no TJMS devolve a relação dos DOIS sistemas.
- [ ] Trilha inteira, prazo declarado e valor da causa na ficha (`ClassificadorMovimentacao` acerta o prazo).
- [ ] Nenhum `nao_encontrado` afirmado sem tentar o outro sistema do tribunal.
- [ ] Testes com HTML REAL capturado (fixtures em `tests/Fixtures/`), padrão `tests/Unit/Advocacia/EprocTjrjTest.php`.
- [ ] Docs: `eproc-direto.md` (tabela "O que está no ar"), `mapa-sistemas-tribunais.md`, README da
  feature (log), `docs/backlog.md` (1 linha), provedores (3 arquivos cada).
- [ ] Relatório do TJTO: onde está a busca pública, ou prova de que não existe.

## Regras que já morderam (não negociáveis)

- **A working tree É produção.** Salvar arquivo em `app/`/`config/` publica. Gate desligado por
  default; nada liga sem a Fase 3.
- **Outra sessão edita a mesma árvore.** Commit só dos próprios hunks (índice temporário — memória
  `feedback_commit_parcial_indice_temporario`); nunca `git add -A`, `reset --hard`, `stash`, `checkout`.
- **Testes em banco próprio** (`tests/phpunit-fila.xml` como molde, troque o nome do banco): o
  `oficialdata_test` é disputado e quebra o schema no meio da corrida. Helper Pest é global — nome único.
- **Nunca migration nova.** Se precisar de coluna, edite a migration existente + ALTER manual + `schema.md`.
- **HTML desconhecido nunca vira "nada consta"** — `retry`. Casar colunas pelo RÓTULO, nunca por índice.
- **Worker carrega código na memória:** fonte nova exige `queue:restart` + PID conferido, senão o
  lote cobra sem entregar.

## Fora desta spec

TJRS (bloqueado), TRF2/TRF4 (eproc federal — spec própria), e-SAJ do TJRN (Akamai, só legado),
PJe e Projudi.
