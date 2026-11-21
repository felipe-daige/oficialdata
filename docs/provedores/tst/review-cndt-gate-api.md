---
status: congelado
atualizado: 2026-10-16
owner: OficialData
tags: [rpa, cndt, api, review, gate, verificacao]
concluido_em:
parecer:
---

# Review — fonte `cndt` (RPA + API) antes de abrir o gate `/v1/consultas/cndt`

> 🧊 **SUPERADO em 2026-10-16 — a ABERTURA foi DECIDIDA pelo Felipe** (cliente de API pedindo:
> conta 86). ⚠️ **Corrigido em 10/11/2026: a decisão de 16/10 nunca chegou ao código.** Este aviso
> dizia "o gate foi aberto", e `EspecificacaoCndt` seguiu 25 dias com `somenteAdmin(): true` —
> rota só de admin, 404 para o cliente, enquanto `cndt.md` publicava "aberta em 2026-10-16". O flip
> de `integravel()` saiu em 10/11/2026, a pedido do Felipe, e os dois docs foram corrigidos junto. Este roteiro não foi executado como escrito e não deve ser: a **Etapa 1** (rebuild +
> `up -d` do `rpa`) reverteria a produção, porque a imagem do `rpa-1` diverge da working tree e
> recriá-lo derruba o login gov.br. O que foi conferido no lugar está em
> [`cndt.md` §API pública](cndt.md#api-pública-post-v1consultascndt--aberta-em-2026-10-16-beta):
> contrato v1 publicado = entregue (teste), dinheiro (R$ 0,30, estorno na falha), fonte degradada
> sai pelo `pronta()` sem cobrar, saúde real 14/14 emissões em 14 dias. O item da Etapa 9 sobre o
> `PrecoCanalApiTest` vermelho está resolvido.

> **Para outro agente executar.** Rodar a §Routemap na ordem, marcar cada etapa
> (`- [ ]` → `- [x]`) e preencher o **Resultado**. Ao terminar TODAS as etapas: preencher a
> §Parecer, mudar o frontmatter `status: pendente` → `status: concluido` + `concluido_em` +
> `parecer`, e gravar a memória da §"Fechamento".
>
> **Não abrir nada.** Este review termina num parecer; o flip de `integravel()` é decisão
> separada do Felipe.

## Objetivo

Revisar a fonte `cndt` (RPA sobre o portal do TST) de ponta a ponta e responder **GO / NO-GO**
para `App\Services\Api\EspecificacaoCndt::integravel()` passar de `false` → `true` — o que
registra a rota `POST /v1/consultas/cndt` e é **IRREVERSÍVEL** (nenhum campo de
`CndtResultadoV1` pode mudar depois).

## Estado

F1–F5 + rodada 2026-09-03 (lane de concorrência da CNDT no contêiner, disjuntor próprio
`CndtDisponibilidade` sem fallback automático, `limites()` de API declarados). Tudo **sem
commit**; `app/`+`config/` já em prod por bind-mount, `docker/rpa/src` **exige rebuild**.
`RpaClient.php` e `config/rpa.php` estão tangled com outras sessões — revisar o diff por caminho.

## Conferir o código contra

`docs/provedores/tst/cndt-tst.md` e `docs/plataforma/rpa/{README.md, playbook-rpa-novo.md, contrato-fonte-comercial.md}`,
`docs/plataforma/api/padrao-de-implementacao.md`, `docs/provedores/tst/*`.
🔴 Doc diverge do código → o código vence, e corrigir o doc faz parte do review.

## Arquivos

- **Contêiner:** `docker/rpa/src/{cndt/emissao.js, fila.js, navegador.js, servidor.js, config.js}`,
  `docker/rpa/seletores.json`, `docker/rpa/testes/{cndt,fundacao}.test.js`
- **Motor:** `app/Services/Consultas/Providers/RpaCndtProvider.php`,
  `app/Services/Consultas/Fontes/CndtFonte.php`,
  `app/Services/Consultas/Dto/{CndtResultadoV1,CndtClasse,CndtConsultaV1}.php`,
  `app/Services/Consultas/Manifesto/*`, `app/Services/Consultas/Contracts/FonteComercial.php`,
  `app/Services/Rpa/{RpaClient,CndtDisponibilidade,RpaDisponibilidade}.php`,
  `app/Console/Commands/{RpaCanarioCommand,CndtSmokeCommand}.php`, `app/Jobs/ProcessarConsultaJob.php`
- **API:** `app/Services/Api/{EspecificacaoCndt,CatalogoApisProprias,GeradorOpenApi}.php`,
  `routes/api_publica.php`, `app/Http/Controllers/Api/V1/*`, `app/Http/Middleware/Api/*`,
  `config/{rpa,consultas,api}.php`
- **Testes:** `tests/Feature/Consultas/RpaCndtProviderTest.php`,
  `tests/Unit/Rpa/CndtDisponibilidadeTest.php`, `tests/Unit/Consultas/Cndt*Test.php`,
  `tests/Feature/Api/{EspecificacaoCndt,CatalogoApisProprias}Test.php`,
  `tests/Feature/Rpa/RpaClientTest.php`, `tests/Fixtures/Consultas/cndt-v1-exemplo.json`

---

## Routemap de execução

> Ordem fixa. Uma etapa que falha **para o review** — registrar no Resultado e seguir para a
> §Parecer com NO-GO parcial, listando o bloqueante.

### Etapa 0 — Preparação
- [ ] Ler os 5 docs de §"Conferir o código contra".
- [ ] `git status --porcelain -- docker/rpa app/Services/Consultas/Fontes/CndtFonte.php app/Services/Consultas/Providers/RpaCndtProvider.php app/Services/Rpa/CndtDisponibilidade.php app/Services/Api/EspecificacaoCndt.php config/rpa.php` — confirmar que os arquivos da fonte estão na árvore (M/??), nenhum commitado.
- [ ] Ler `docs/provedores/tst/handoff-cndt-commit-pendente.md` §2 (bloco limpo × tangled).

**Resultado:**

### Etapa 1 — Rebuild do contêiner + testes node
- [ ] `sudo docker compose --profile rpa build rpa` — build limpo.
- [ ] `sudo docker compose --profile rpa up -d rpa` (o rebuild já estava pendente da F5).
- [ ] `sudo docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'` — **tudo verde** (inclui `fundacao.test.js` com os casos da lane e `cndt.test.js`).
- [ ] `sudo docker exec oficialdata-rpa-1 node -e 'fetch("http://127.0.0.1:3000/saude",{headers:{authorization:"Bearer "+process.env.RPA_TOKEN}}).then(r=>r.json()).then(j=>console.log(JSON.stringify({fila:j.fila,cndt:j.cndt,navegador:j.navegador},null,2)))'` — conferir `fila.cndtLane` (capacidade 2, teto RSS), `cndt.permitirEmissao`, `navegador.reciclarPendente`.

**Resultado:**

### Etapa 2 — Testes PHP (isolados)
> Colisão de banco entre sessões paralelas (`relation ... does not exist` em massa) **não é
> regressão** — rodar de novo isolado antes de investigar.
- [ ] `sudo docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Consultas/RpaCndtProviderTest.php tests/Unit/Rpa tests/Unit/Consultas/CndtFonteTest.php tests/Unit/Consultas/CndtResultadoV1Test.php tests/Unit/Consultas/ManifestoFonteTest.php tests/Unit/Consultas/CndtConsultaV1Test.php tests/Feature/Api/EspecificacaoCndtTest.php tests/Feature/Api/CatalogoApisPropriasTest.php tests/Feature/Rpa/RpaClientTest.php'` — **tudo verde**.
- [ ] `sudo docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint --test app/Services/Rpa/CndtDisponibilidade.php app/Services/Consultas/Providers/RpaCndtProvider.php app/Services/Consultas/Fontes/CndtFonte.php app/Services/Api/EspecificacaoCndt.php'` — limpo.

**Resultado:**

### Etapa 3 — Canário ao vivo (R$ 0)
- [ ] `sudo docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:canario --alvo=cndt --sem-aviso` — todas as checagens OK, custo R$ 0, ramo de captcha **próprio** (não reCAPTCHA).
- [ ] Conferir que uma reprovação do canário CNDT abre `CndtDisponibilidade` (ler `RpaCanarioCommand::handle`).

**Resultado:**

### Etapa 4 — Revisão de código: dinheiro (playbook Fase 4 e §6.3)
- [ ] OCR não resolvido / esgotado → `retry`, `billable:false`, sem `SaldoTransacao`; nunca vira veredito.
- [ ] `classe == null` no PDF → `fatal` (estorna), nunca "negativa" por omissão.
- [ ] Alvo sem CPF/CNPJ → `fatal`, nunca `erro_participante` (a única classe que não estorna).
- [ ] "Positiva com Efeitos de Negativa" é REGULAR — `regular`/`conseguiu_emitir` não acusam "consta".
- [ ] Fonte é retry-bounded e **não** `FonteNaoIdempotente` — validar o raciocínio (reemitir é grátis na origem).
- [ ] Preço R$ 0,40 (`consultas.fontes.cndt`) vs custo real (~R$ 0,015/solve). Margem OK.

**Resultado (findings):**

### Etapa 5 — Revisão de código: invariantes RPA + concorrência
- [ ] Comprovante nos 2 desfechos (emitiu / não emitiu) — `emissao.js` `arquivar()`.
- [ ] Contexto de browser isolado sempre; token do contêiner timing-safe; log sem documento / resposta do captcha / token.
- [ ] `fila.js`: semáforo `serial` (ONR/TJMG/JUCER) **inalterado** no comportamento; `laneCndt` (`RPA_CNDT_CONCORRENCIA`=2) só CNDT, sem mutex por conta — confirmar que a CNDT é stateless por request.
- [ ] 2 emissões CNDT simultâneas: `Map` de sessões (`randomUUID`), dirs `/tmp/cndt-dl-<uuid>`, listeners `page.on('request')` — tudo escopado por uuid/página, sem estado de módulo compartilhado que colida.
- [ ] `adquirirVagaCndt`: sem deadlock (teto de espera de 20 s); guarda de RSS (`RPA_CNDT_RSS_TETO_MB`=820) adequada no cap de 1 g com swap ativo na VPS.
- [ ] Reciclagem diferida (`reciclarSeOcioso`) nunca derruba contexto em voo (lane ou `abrirContextoSolto`); a cota conta o `abrirContextoSolto`.
- [ ] `RPA_CNDT_SESSOES_MAX`=5 cobre 2 em voo + N esperando OCR.

**Resultado (findings):**

### Etapa 6 — Revisão de código: disjuntor / alta disponibilidade
- [ ] `CndtDisponibilidade` separado do disjuntor do ONR (chave de cache e alimentação distintas).
- [ ] `RpaClient::chamar()` só alimenta `RpaDisponibilidade` (ONR) em rotas `/onr/*` — sem quebrar canário do ONR nem `rpa:sessao-manter`.
- [ ] Classificação: layout quebrado (`FORMA_INESPERADA`/`SELETOR_AUSENTE`/`CLASSE_ILEGIVEL`) abre na 1ª; transitório (reCAPTCHA, TST fora, OCR esgotado) em `RPA_CNDT_FALHAS_PARA_ABRIR`=3 seguidas; trava de ato / erro por-request não contam.
- [ ] `CndtFonte::pronta()` exige `!degradada()` → a fonte sai do catálogo enquanto degradada. Alinhar com a escolha do TJMG.
- [ ] **Sem fallback automático para InfoSimples** — validar a decisão (repasse ~16× o custo, fatura em falha, dispara no pico). Rollback manual `CONSULTAS_CNDT_PROVIDER=infosimples` íntegro (sem deploy).
- [ ] Cliente de API na degradação: pendura (escada 5/30/60 min…) + `GET /v1/consultas/{protocolo}` reporta estado legível, sem cobrar; `Retry-After` no espírito do padrão.
- [ ] Janela de reabertura de 10 min adequada; canário verde **não** fecha (só sucesso real fecha).

**Resultado (findings):**

### Etapa 7 — Revisão de código: contrato de API + `/v1`
- [ ] `CndtResultadoV1`: `readonly`, versionado (`V1`), `null` para campo não lido — **nunca `0`** nem string vazia. **Conferir campo a campo** (nome, tipo, nulabilidade) — é o que congela no flip.
- [ ] Envelope de saída compatível com InfoSimples (cliente troca base URL + token e nada mais).
- [ ] `manifesto()` completo: `jurisdicao` MEDIDA (`['BR']`), `entradaDto`/`saidaDto`, `codigos` 6xx com estorno por classe, `marcadores` de borda, `latenciaP50/P95`, `exemplo`.
- [ ] `exemplo` e fixture são o MESMO arquivo (`cndt-v1-exemplo.json`) — teste cobre.
- [ ] Marcadores de borda declarados, não implícitos (`FonteCodigoNoPdf`, retry-bounded, síncrona, documento gravado por nós). Falta algum?
- [ ] Exercitado por `ProcessarConsultaJob::dispatchSync`, não só pelo provider.
- [ ] `limites()`: `teto_hora`=300 e `timeout_maximo_s`=90 — a conta fecha (concorrência 2 × ~13 s, menos recycle/variância/degradação)?
- [ ] `/v1`: `202`+protocolo; poll em `GET /v1/consultas/{protocolo}`; PDF em `GET /v1/consultas/{protocolo}/documento` (rota NOSSA, não a URL da origem, não cobra).
- [ ] Escopo `consultas:cndt` derivado do `CatalogoApisProprias`, slug estático na rota; rate limit por token; `tokenable`=Account; `sanctum.guard` não vazio; webhook em `FecharLoteService::fechar()` (síncrona) só p/ `origem='api'`.
- [ ] Doc de API sai do `manifesto()` + `EspecificacaoCndt` via `GeradorOpenApi` + `api_docs` — renderiza sem erro e bate com o exemplo. `GeradorOpenApi` só emite `paths` para specs `integravel()` (CNDT não vira path até o flip).

**Resultado (findings):**

### Etapa 8 — Revisão de segurança
- [ ] ReDoS: regex de parsing de PDF em `emissao.js` (`textoDoPdf`) e `CndtFonte::codigoValidador` (`/(\d{6,})\s*\/\s*(\d{4})/`) sob entrada hostil — há teto de tamanho (`slice(0, 20000)`)? Backtracking catastrófico?
- [ ] `codigoValidador`/`numeroCertidao` pode casar número que NÃO é o da certidão (CNPJ, processo, valor) num PDF Positiva? Ampliar cobertura de teste.
- [ ] Validação de entrada `documento` (11/14 dígitos) nas duas pontas (Laravel e contêiner).
- [ ] Nenhum segredo/documento/resposta de captcha em log (redação do contêiner e do Laravel).

**Resultado (findings):**

### Etapa 9 — Pendências conhecidas antes do flip
- [ ] `latenciaP95Segundos` = `null` (não medido em lote real). `RPA_CNDT_LATENCIA_P95_S` preenche sem deploy. **Decidir se bloqueia o flip.**
- [ ] Sem quota diária/mensal por token para fonte de RPA próprio (só rate limit/min).
- [ ] Fixtures `pdf-positiva` e `pdf-positiva-efeito` faltam (exigem CNPJ com débito trabalhista).
- [ ] Rebuild do contêiner + commit pendentes (`handoff-cndt-commit-pendente.md`).
- [ ] 🔴 Pré-existente (F4, não desta rodada): `tests/Feature/Api/PrecoCanalApiTest.php` falha — `cndt` está em `CatalogoApisProprias` mas não em `fontes_inclusas` do plano Corporativo (devolve R$ 0,24, deveria ser 0). **Corrigir antes de vender.**

**Resultado:**

### Etapa 10 — (opcional, só com autorização de gasto) smoke real
- [ ] `sudo docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan cndt:smoke <cnpj> --so-desafio` — prova o caminho da lane ponta a ponta, **R$ 0** (não emite).
- [ ] Se autorizado: `... cndt:smoke <cnpj> --fixtures` — 1 emissão real, medir latência (desafio / OCR / emissão / download), registrar em `docs/provedores/tst/cndt-smokes.md`.

**Resultado:**

---

## Parecer

> Preencher ao fim de TODAS as etapas.

- **Parecer:** GO / NO-GO para abrir `EspecificacaoCndt::integravel()` — _(justificar em 2–3 linhas)_
- **Bloqueantes** (corrigir antes de qualquer flip; `arquivo:linha`):
  1.
- **Não-bloqueantes** (dívidas e melhorias, priorizadas):
  1.
- **Divergências doc × código** encontradas (e corrigidas, se possível):
  1.
- **Evidência dos testes/canário** (colar as linhas finais de cada etapa):
  - Etapa 1 (node):
  - Etapa 2 (pest + pint):
  - Etapa 3 (canário):

---

## Fechamento (o agente executa ao terminar)

1. Marcar **todas** as caixas da §Routemap concluídas e cada **Resultado** preenchido.
2. No frontmatter: `status: pendente` → `status: concluido`; preencher `concluido_em: <AAAA-MM-DD>`
   e `parecer: GO` | `parecer: NO-GO`.
3. Adicionar ao topo do doc, abaixo do título, uma linha:
   `> ✅ **REVIEW CONCLUÍDO em <data> — parecer: <GO/NO-GO>.** Resumo na §Parecer.`
4. Gravar a memória:
   - Criar `/home/santiago/.claude/projects/-var-www-html/memory/project-review-cndt-gate-api.md`
     com frontmatter (`name: project-review-cndt-gate-api`, `type: project`), o **parecer**, a
     lista de **bloqueantes/não-bloqueantes**, e o link `[[project-cndt-tst-f4]]` /
     `[[project-cndt-rpa-lane-breaker]]`.
   - Adicionar 1 linha em `MEMORY.md`:
     `- Review CNDT — gate API (memória local a criar; referência ainda não existente) — parecer <GO/NO-GO> de <data>; bloqueantes: <n>`
5. **Sem commit.** Entrega fica na árvore de trabalho; o Felipe revisa e decide o flip.
