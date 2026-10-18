---
status: concluido
atualizado: 2026-10-06
owner: Felipe
tags: [produtos, monitoramento-processos, eproc, tjac, tjms, tjse, tjto, expansao, spec]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

# Spec — expansão do eproc: TJAC, TJMS, TJSE (e TJTO a investigar)

> Para o agente que vai implementar. Escrita em 2026-10-01 a partir de medição feita no mesmo dia
> ([censo SAJ](mapa-sistemas-tribunais.md#censo-saj--2026-10-01-remedido),
> [estudo de cobertura](estudo-cobertura-e-fila.md)). Decisão do Felipe: **só e-SAJ e eproc**, e o
> e-SAJ já está completo (6 TJs, 13 portas, todas lidas). Crescer agora é eproc.
>
> Leia antes de codar: `CLAUDE.md`, [`eproc-direto.md`](eproc-direto.md) (§Adicionar outra
> instalação e §As armadilhas desta família — todas valem aqui) e
> [`docs/provedores/tjsc/`](../../provedores/tjsc/eproc.md), que é a instalação mais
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

🔴 **Corrigido pela Fase 1 (mesmo dia):** a coluna "captcha" acima leu menções JavaScript a
`txtInfraCaptcha` como captcha de imagem. Dentro do `divInfraCaptcha`, **TJMS 1º e TJSE 1º/2º são
só Turnstile**; TJAC 1º/2º e TJMS 2º são só imagem. E o `200` residencial de TJMS 2º e TJSE 1º/2º
é um **`302` fixo para outro host** — ver [Fase 1 — resultado](#fase-1--resultado-2026-10-01).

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

### Fase 1 — resultado (2026-10-01)

✅ **Concluída.** 23 captchas (12 imagem 2Captcha + 11 Turnstile CapSolver), **~R$ 0,29 estimados**
de R$ 2,00 (estimativas configuradas, extrato não conciliado), gate ligado só na memória do processo
de sonda, nada persistido nem cobrado. Ledger por tribunal: [TJAC](../../provedores/tjac/eproc-smokes.md) ·
[TJMS](../../provedores/tjms/eproc-smokes.md) · [TJSE](../../provedores/tjse/eproc-smokes.md).
Artefatos (HTML + `result.json` por chamada, scripts): `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261001/`.

| destino | host REAL da consulta | saída | captcha | por número | por CNPJ | por OAB | teto declarado | ficha sem sessão |
|---|---|---|---|---|---|---|---|---|
| TJAC 1º | `eproc1g.tjac.jus.br/eproc` | **direta** | imagem | ✅ migrado `0001014-41.2021`, 111 eventos 1–111 | ✅ INSS 1.000 | ✅ `AC003793` 1.000 | **1.000** (texto na página) | ✅ abre |
| TJAC 2º | `eproc2g.tjac.jus.br/eproc` | **direta** | imagem | ✅ `5001565-02.2026`, 3 eventos | ✅ BB 114 · INSS 1 (vai direto à ficha) | — | não atingido | — |
| TJMS 1º | `eproc1g.tjms.jus.br/eproc` | **residencial** (dc `403` do ELB em todos os nós) | **Turnstile** | ✅ `5000016-30.2026`, 20 eventos | ✅ INSS 1.000 | ✅ `MS011972` 520 | **1.000** | ✅ abre |
| TJMS 2º | **`eproc2g-download.tjms.jus.br`** (o `eproc2g` dá `302` fixo para lá) | **residencial** | imagem | ✅ `5000257-22.2026`, 3 eventos | vazio INSS e BB | ✅ `MS005738` 1 | não atingido | — |
| TJSE 1º | **`eproc1g-down.tjse.jus.br`** (`302` fixo) | **residencial** (dc `405` = AWS WAF challenge) | **Turnstile** | ✅ `0000082-25.2026` (turma recursal), 33 eventos | ✅ INSS 631 | ✅ `SE008398` 1.000 | **1.000** | ❌ devolve o formulário → `ficha_exige_sessao` |
| TJSE 2º | **`eproc2g-down.tjse.jus.br`** (`302` fixo) | **residencial** | **Turnstile** | — | vazio INSS e BB | vazio `SE008398` | — | — |

Nos três tribunais: **prazo declarado** (`Data inicial da contagem do prazo`) presente nas fichas,
**documento público** (`controlador.php?acao=acessar_documento_publico`) abre sem sessão nem captcha,
relação com colunas **autor/réu** casadas pelo rótulo, valor da causa lido, polos da ficha nomeados
pela classe (`exequente`, `agravante`…) — o `FichaParser` leu tudo **sem mudança**. Trilha: sequência
1→N completa na maioria; algumas fichas vêm `eventos_publicos_parciais` (lacuna na numeração, como
no TJSC). Turnstile resolvido **sem proxy** e postado pela residencial foi aceito nos dois tribunais
(não amarra ao IP). Imagem: 10 de 11 aceitos (1 "Código da imagem incorreto" → `retry`, como deve).

🔴 **O que muda a Fase 2:**

1. **`url` é o host FINAL, não o do DJEN.** Postar no `eproc2g.tjms`/`eproc1g.tjse`/`eproc2g.tjse` leva
   o formulário do `-download`/`-down` de volta, sem mensagem de erro (`retry` "relação não
   reconhecida"): o `302` troca de host e o `PHPSESSID` do captcha fica no outro. Medido 3/3 nos dois
   sentidos. O permalink do DJEN e a `ficha_url` antiga apontam para o host de entrada — a
   completação (`ficha_url` absoluta) precisa aceitar os dois.
2. **TJSE 2º grau não existe no eproc** (para fins de produto): vazio para INSS, BB e uma OAB com
   1.000+ processos no 1º grau; o DJEN de setembro tem 38 publicações de 2º grau do TJSE, **todas** do
   sistema próprio (`www.tjse.jus.br`, números `0…`). Não implementar o 2º grau do TJSE.
3. **TJMS 2º grau é acervo novo e pequeno** (sequencial `5000257` em 2026 — ~260 processos no
   eproc). O vazio de INSS/BB é crível (número e OAB provam a busca), mas o 2º grau do TJMS segue
   majoritariamente no e-SAJ — o roteamento por número (§decisão central) vale também ali.
4. **TJSE 1º: `ficha_exige_sessao: true`** (ficha pelo `hash`, fora da sessão da busca, devolve o
   formulário). TJAC e TJMS completam fichas de graça, como o TJMG.
5. **Teto 1.000 medido e declarado** em TJAC 1º, TJMS 1º e TJSE 1º → `teto_relacao: 1000` nos três.
   2º graus: não atingido, fica `null`.
6. **Regra do dígito re-medida no DJEN (29/09–01/10, amostra de 500 por TJ):** TJMS eproc 354/354
   `5…`, e-SAJ 65/65 `0…`; TJAC eproc 1º 313 `5…` + 11 `0…` (migrados, anos 2021–2025), eproc 2º 57/57
   `5…`, e-SAJ 22 `0…` + 6 `1…`. TJSE eproc 1º tem 15 `0…` **nativos de 2026** (turmas recursais) —
   irrelevante para roteamento, porque o TJSE não tem e-SAJ.
7. 🔴 **`MigracaoDeSistema` NÃO reconhece a frase do TJAC.** O e-SAJ do `0001014-41.2021.8.01.0014`
   (21/09/2026) escreve *"Migração de Sistema Eletrônico … passará a tramitar no sistema eproc da
   Justiça Estadual do Acre"* — sem o "eletronicamente" que o padrão exige; `detectar()` devolve
   `null` (testado com as movimentações reais). Padrão novo + teste com esse texto. TJMS: nenhum
   processo `0…` no eproc da amostra — migração não observada; não presumir a frase.

**TJTO — relatório.** A busca pública EXISTE e mudou de nome: `externo_controlador.php?acao=
tjto@md_tjto_consulta_publica/listar` (item "Consulta Processo" do menu externo, nos dois graus,
`eproc1.tjto.jus.br/eprocV2_prod_1grau` e `eproc2.tjto.jus.br/eprocV2_prod_2grau`). Mas ela redireciona
para `…/paginaLogin`: *"bem-vindo à nova consulta pública. A partir de agora você será autenticado via
Gov.Br"* (`idp.tjto.jus.br/connect/authorize?acr_values=idp:acesso.gov.br`). A ação clássica
`processo_consulta_publica` está desligada (`404`); ações desconhecidas caem no SSO. O que segue
anônimo é só o documento do permalink do DJEN (`consulta_publica_documento`). Números do TJTO no eproc
começam com `0…`. **Não implementável pela família HTTP anônima** — exigiria sessão gov.br, como o
eproc de certidões do TJSP/TJSC ([certidões gov.br/eproc](../../verticais/advocacia/certidoes-govbr-eproc.md)).

### Fase 2 — implementar (molde: TJSC)

Por destino, a receita de [`eproc-direto.md`](eproc-direto.md#adicionar-outra-instalação):

1. `config/consultas.php` → `providers.eproc.portais.{tjac|tjms|tjse}.{primeiro-grau|segundo-grau}`
   com `habilitado` por env (`EPROC_TJAC_1G_HABILITADO` etc., **default `false`**), `url`, `app`,
   `captcha`, `teto_relacao` (só se medido), `custo_captcha`, `via_proxy_residencial`.
2. Classe de ~40 linhas estendendo `EprocProcessosFonteBase` (ver `TjscEprocPrimeiroGrauFonte`).
3. Registro no `AppServiceProvider`; liberação em `advocacia.fontes_publicas_liberadas`
   (a lista efetiva é aditiva: fontes validadas no código + `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`); vitrine
   (`grupos.processual`), esfera, órgão/logo (`config/orgaos.php`), escada `precos_por_plano`,
   palavras de busca, e os dois mapas do `ResultadoDetalhePresenter` (ordem e sigla) — `grep -rn
   tjsc_eproc_primeiro_grau config app` lista todos os pontos.
4. Se a saída for residencial: ponto no `App\Support\Egresso\Catalogo`.
5. `EsajProcessosFonteBase::BUSCA_POR_OAB_MEDIDA` (ou o equivalente eproc) só com OAB MEDIDA.
6. Roteamento por número + migração + fallback (§decisão central), com testes.
7. `docs/provedores/{tjac|tjms|tjse}-eproc/` com os 3 arquivos (`README.md` contrato, `catalogo.md`,
   `smokes.md` ledger) — rito em [`docs/provedores/README.md`](../../provedores/README.md).

### Fase 2 — resultado (2026-10-01)

✅ **Na entrega da Fase 2, tudo estava DESLIGADO; ativação concluída na Fase 3 abaixo.** Cinco fontes (`tjac_eproc_{primeiro,segundo}_grau`,
`tjms_eproc_{primeiro,segundo}_grau`, `tjse_eproc_primeiro_grau`), registradas DEPOIS das e-SAJ do
mesmo tribunal. Gate `EPROC_{TJAC,TJMS,TJSE}_{1,2}G_HABILITADO` default `false`, e — padrão TJRS —
**fora** de `$fontesPublicasValidadas` e de `$fontesPesquisaProcessual` (liberação e vitrine entram
junto com o gate, na Fase 3). Em produção `pronta() = false` nas cinco (conferido no app-1).

| peça | onde |
|---|---|
| portais medidos (host final, saída, captcha, teto, `ficha_exige_sessao`) | `config/consultas.php` → `providers.eproc.portais.{tjac,tjms,tjse}` |
| contrato "o número é meu" | `Contracts\FonteReconheceNumero` — TJAC/TJMS reconhecem `5…` e o migrado (`sistema = eproc`); TJSE não disputa |
| roteamento | `TribunalRouter::resolver($numero, $grau, $sistema)`: quem reconhece vai à frente, quem declara e não reconhece sai, e-SAJ fica com o resto. Eproc desligado = comportamento de antes. Sem número (`fonteDoDestino`, preço, cobertura) = e-SAJ, pela ordem de registro |
| agrupamento | `Processo::chaveDeVarredura()` ganha `|eproc` só quando o roteador manda ao eproc — chave dos demais tribunais inalterada |
| migração | `MigracaoDeSistema`: padrão novo `passará a tramitar no sistema eproc` (TJAC); `temPortaDeDestino()` vale para qualquer tribunal com fonte vendável do sistema (TJSP segue pela porta do e-SAJ) |
| não encontrado | `VarreduraProcessos::consultarNosDoisSistemas()`: por NÚMERO, `nao_encontrado` pergunta a `TribunalRouter::outroSistema()` antes de desistir (sem levar chave nem sistema) |
| vigilância | `VigilanciaPartes`: depois do acervo principal (paginado), lê `outrosAcervosPorDocumento()` na página 1 |
| metadados | esfera, órgão, nome (`… no eproc (UF)`), aviso de tempo, sinônimos, `ResultadoDetalhePresenter` (ORDEM + SIGLAS), escada `precos_por_plano` **igual** à e-SAJ do tribunal (o sistema muda pelo número; o preço não pode mudar com ele) |

Testes (banco próprio `tests/phpunit-eproc.xml` → `oficialdata_test_eproc`; o snapshot de egresso em
`EgressoCaracterizacaoTest` ganhou os 3 pontos residenciais):
`tests/Unit/Advocacia/EprocTjacTjmsTjseTest.php` (14, HTML real em `tests/Fixtures/Eproc/{tjac,tjms,tjse}_*`)
e `tests/Feature/Monitoramento/DoisSistemasNoTribunalTest.php` (13).

🔴 **"Outro sistema" é só quem declara sistema diferente.** A primeira versão tratava qualquer outra
fonte do destino como o "outro acervo" — e no TJSP a outra é a gêmea PAGA da InfoSimples, o MESMO
acervo: a vigilância e o fallback passariam a pagar uma chamada para repetir o que o e-SAJ disse.
Pego pela suíte (`PartesEVigilanciaTest`, 2 chamadas em vez de 1) antes de ir ao ar; teste próprio
em `DoisSistemasNoTribunalTest` (gêmea paga vendável e NÃO chamada).

⚠️ **Consulta avulsa por CPF/CNPJ** segue por CARD: com a vitrine da Fase 3 o TJMS terá dois cards
(e-SAJ e "no eproc"); quem marcar só um lê só um acervo. A vigilância já lê os dois.

### Fase 3 — homologada e ligada (2026-10-01)

2026-10-01 — Fase 3: cinco fontes eproc TJAC/TJMS (1º/2º) e TJSE (1º) homologadas por número/CNPJ e ativadas a pedido do usuário; 27 testes/147 asserções, prazos extraídos, catálogo e roteamento conferidos. Cards e-SAJ/eproc separados; TJSE 2º segue fora. Gates no .env, caches recarregados e PIDs dos três workers renovados.

Dez chamadas reais com a configuração final: TJAC migrado 111 eventos; BB no TJAC 2º, 114 processos/26 eventos; INSS no TJAC e TJMS 1º, 1.000 processos (teto declarado). TJMS 2º positivo por número e vazio por CNPJ INSS. Trilha parcial do portal preservada como parcial. Evidências e custos nos ledgers dos três provedores.

Procedimento reproduzível:

Ligar inclui, além do env: pôr a chave em `$fontesPublicasValidadas` **e** em
`$fontesPesquisaProcessual` (`config/advocacia.php`) — senão `pronta()` segue `false` ou o card não
aparece. Gate ligado só depois de: smoke real por número e por CNPJ nos dois graus, trilha conferida contra
o portal num processo com mais de 10 eventos, prazo extraído, e roteamento provado com um `5…` e um
`0…` do mesmo tribunal. Ligar = env + `config:cache` (www-data) em app/worker/scheduler + `queue:restart`
**e conferir o PID** dos 3 workers (CLAUDE.md §queue:restart).

### Completar fichas no TJMS e TJSE — desligado (2026-10-01)

A busca abre 25 fichas; as demais seriam lidas depois por `CompletarFichasProcessuaisJob`. No TJMS e no
TJSE cada ficha sai pela banda residencial paga (~80 KB): uma relação de 1.000 custaria ~78 MB, ~R$ 3 —
mais que a consulta de R$ 1,00. Decisão do Felipe: portal declara `completar_fichas: false` e
`EprocProcessosFonteBase::enderecoDaFicha()` devolve `null`, então a fila nem agenda. O `ficha_url`
segue gravado; a trilha das demais chega quando o processo é monitorado (busca por número). TJAC
completa normalmente (sai do nosso IP, de graça).

### Decidido depois de ligar — card ÚNICO por tribunal (2026-10-01, pendente)

Decisão do Felipe: na consulta avulsa, **um card por tribunal** lê todos os sistemas (e-SAJ + eproc)
e os dois graus, a **R$ 1,00** (pode subir para R$ 2,00 depois). Hoje a vitrine ainda tem um card por
sistema e grau. Vale para todos os tribunais, não só os três desta spec. NÃO fazer card nacional
(custo e tempo escalam com ~30 tribunais; se existir, é pacote à parte com preço próprio).

Custo medido por consulta do card (nosso caixa): TJAC ~R$ 0,03 · TJMS ~R$ 0,14 · TJSE ~R$ 0,11 (captcha
+ ~3 MB de residencial a ~R$ 0,03–0,04/MB). Cuidados: gravar o GRAU certo de cada processo (senão o
monitoramento lê o acervo errado); a página 2+ da relação é só do e-SAJ (o eproc entrega tudo na 1);
monitoramento e vigilância NÃO devem herdar a mescla (já separam por sistema). Molde: a mescla do
Colégio Recursal (`EsajProvider::comColegioRecursal`).

Próximos tribunais eproc: [mapa de sistemas](mapa-sistemas-tribunais.md#próximos-do-eproc-ranking-de-2026-10-01).

## Critérios de aceite

- [x] Processo `5…` do TJMS/TJAC/TJSE monitorado lê o eproc; `0…` do mesmo tribunal segue no e-SAJ. (código + teste; prova real na Fase 3)
- [x] Processo migrado (`extras.migrado_para = eproc`) do TJMS/TJAC é lido no eproc, não pausado. (código + teste; frase do TJMS ainda não observada)
- [x] Busca por CNPJ no TJMS: vigilância lê os dois acervos; avulsa mantém dois cards e exige selecionar ambos. Unificação não foi solicitada.
- [x] Trilha inteira quando pública (lacunas sinalizadas), prazo declarado e valor da causa na ficha (`ClassificadorMovimentacao` acerta o prazo).
- [x] Nenhum `nao_encontrado` afirmado sem tentar o outro sistema do tribunal. (varredura por número)
- [x] Testes com HTML REAL capturado (fixtures em `tests/Fixtures/`), padrão `tests/Unit/Advocacia/EprocTjrjTest.php`.
- [x] Docs: `eproc-direto.md` (tabela "O que está no ar"), `mapa-sistemas-tribunais.md`, README da
  feature (log), `docs/backlog.md` (1 linha), provedores (3 arquivos cada).
- [x] Relatório do TJTO: onde está a busca pública, ou prova de que não existe. (2026-10-01: existe, atrás de login gov.br — ver Fase 1.)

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

## Ampliação ordenada de 2026-10-05 — TRF6 2º, TJTO, TJRS

- [x] TRF6 2º: Fase 1 por número/CNPJ; F5 exige Chrome honesto também no POST.
- [x] TRF6 2º: fonte `trf6_eproc_segundo_grau`, fixture real, gate default false, catálogo e preço do 1º; ligada após testes e workers renovados. [Contrato](../../provedores/trf6/eproc.md).
- [x] TJTO: sessão gov.br encadeada, número/CNPJ medidos nos dois graus, fixtures reais e integração própria. Sessão expira apesar do keep-alive, reentrada via broker medida; [contrato e smokes](../../provedores/tjto/eproc.md).
- [x] TJRS: Chrome honesto medido nos dois graus → HTTP 403 `Forbidden`. [Prova](../../provedores/tjrs/eproc-smokes.md); tentativas encerradas, gates false.

O transporte do TRF6 2º usa atendente em arquivos privados, como o CCC; parser/solver seguem
no `EprocProvider`. Não há rota HTTP nova nem alteração de schema. Cookies ficam no Chrome;
ponte sem batimento retira a fonte da cobertura. Não se herda teto do 2º no 1º.
