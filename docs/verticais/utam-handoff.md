---
status: em-andamento
atualizado: 2026-08-25
owner: OficialData
tags: [handoff, utam, siam, semad, ief, sessao]
---

# Handoff — sessão de 2026-08-24 (fontes da UTAM)

> Arquivo **temporário de sessão**. O conteúdo vivo já está em [`utam.md`](utam.md) e
> [`../plataforma/rpa/siam-mg.md`](../provedores/semad-mg/siam-mg.md) — este aqui existe só enquanto o
> código não for commitado. Depois disso, vai para `docs/_arquivo/` ou some.

## Onde parei

**A F6a fechou e está NO AR.** `siam_processos` (SIAM/MG — processos ambientais de Minas: SEMAD,
FEAM, IEF, IGAM) foi escrita, testada, provada contra a origem real, **ligada em produção** e já
respondeu a uma consulta de verdade (lote 372, VALE, 54 processos). Os 3 bugs que essa consulta
revelou na tela foram corrigidos na mesma sessão.

**Custo da frente inteira: R$ 0,00** (origem pública, sem provedor).

### Próxima tarefa, por ordem

1. **Commitar.** Nada desta sessão está commitado. ⚠️ O working tree é COMPARTILHADO com uma sessão
   paralela — ver a lista de arquivos abaixo e a memory [[feedback-sessao-paralela-git-add]].
   **Nunca `git add -A` aqui.**
2. **F6b — Certidão de Regularidade Florestal do IEF.** Decisão de PRODUTO, não de código: tem
   protocolo formal, análise humana e prazo de **até 30 dias** (Portaria IEF 114/2017). Não cabe na
   esteira síncrona — seria fila assíncrona com SLA declarado, como as certidões de 2 etapas. O
   Felipe perguntou por ela em 2026-08-24 e a resposta foi essa; falta ele decidir se vira produto.
3. **Opcional — nível 3 do SIAM.** Órgão, tipo de regularização e **autos de infração** por
   empreendimento. É de graça, mas custa **1 requisição por processo** (94 na VALE). O
   `ProcessoParser` já guarda o `cod_empreendimento` de cada linha. Detalhes em
   [`../plataforma/rpa/siam-mg.md`](../provedores/semad-mg/siam-mg.md#nível-3--existe-e-não-é-aberto-hoje).

## Estado da produção

- `siam_processos` está em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` no `.env` (editado preservando
  inode/dono/ACL — backup do estado anterior está fora do repo, no scratchpad da sessão).
- `config:cache` refeito em **app, scheduler e os 3 workers** (`worker-1/2/3` — cada container tem
  o próprio `bootstrap/cache`), e `queue:restart` broadcastado.
- Vitrine: grupo **Ambiental**, `selecionavel=true` em **PJ e PF**, R$ 1,00.
- Site conferido de pé depois de cada mudança (landing `200`).

## O que foi entregue

### 1. A fonte (F6a)

| Arquivo | |
|---|---|
| `app/Services/Consultas/Siam/ProcessoParser.php` | novo |
| `app/Services/Consultas/Providers/SiamProvider.php` | novo |
| `app/Services/Consultas/Fontes/Advocacia/SiamProcessosFonte.php` | novo |
| `tests/Unit/Advocacia/SiamProcessosFonteTest.php` | novo — 12 testes |

Registrada em `ProviderResolver`, `AppServiceProvider`, `config/consultas.php` (grupo · rótulo ·
preço · `providers_gratuitos`), `config/advocacia.php` (esfera · metadata · kit ambiental) e nas 4
entradas + rótulos de coluna do `ResultadoDetalhePresenter`.

**Três descobertas que o contrato mapeado na sessão anterior NÃO tinha** (todas medidas, R$ 0):

1. **São DOIS caminhos com conjuntos DIFERENTES.** O documento como *empreendedor* (44 processos na
   VALE) e como *empreendimento* (50, via `cpf_cnpj_emp`, que pula a etapa 1 com um `302`). União =
   54. A fonte pergunta os dois e a coluna `papel` diz em qual.
2. **A origem casa documento por SUBSTRING.** `11111111111` traz cadastro de 14 dígitos junto. O
   caminho do empreendedor filtra por documento EXATO antes de abrir a etapa 2 — atribuir processo
   ambiental de terceiro ao alvo é pior do que não achar nada.
3. **Duas armadilhas de parsing que viravam 44 processos em `retry`:** `strip_tags()` engole a
   página a partir do `i<clen` do JavaScript, e `preg_match` com `/u` falha calado sobre
   ISO-8859-1. Ambas com teste de regressão.

**Smokes (R$ 0):** CNPJ VALE → 54 processos · **CPF real → 8 processos** (o índice tem 2.158
cadastros de 11 dígitos contra 957 de 14) · CNPJ inexistente → `nao_encontrado`.

### 2. Os 3 bugs do lote 372 — eram o mesmo erro de taxonomia

A primeira consulta real entregou 54 processos e a tela anunciou o oposto: **chip cinza**, coluna
**N/Consult. = 1** e o resumo dizendo *"1 sem fontes de regularidade"*.

Causa: `siam_processos` e `cetesb_licenciamento` estavam em `SIGLAS` — a lista das fontes de
**regularidade** — e ganhavam badge do `CertidaoBadge`, que não tinha o que classificar (o bloco não
tem `status`) e devolvia `#9ca3af`, a cor de "nunca rodou".

- As duas foram para `SIGLAS_DADOS` e entraram na const nova `SEM_VEREDITO` (badge `null`)
- O bloco passa a carregar `status_consulta`, que é o que o `analiseLote` bucketa
- O chip da fita mostra a **contagem** (`SIAM-MG · 54 processos`), não "Consultada" — antes um lote
  com 54 e outro com 0 saíam com a mesma etiqueta
- `INDISPONIVEL` continua fora de "Consultada": não rodou, não cobrou

Guard: `tests/Unit/Advocacia/FonteAmbientalNaoEVereditoTest.php` (5 testes).
Memory atualizada: [[project-fonte-dado-sem-veredito]] — **escolher a lista errada é tão ruim quanto
ficar de fora**.

### 3. Comprovante das origens que não emitem documento

O SIAM responde uma tela e nada mais. O sinal estava invertido: um "nada consta" saía com PDF pela
evidência sintética, e uma consulta que entregou 54 linhas saía sem papel nenhum.

- Contrato novo `app/Services/Consultas/Contracts/FonteSemComprovanteDaOrigem.php` — a fonte declara
  as **colunas** do comprovante. Implementado por `SiamProcessosFonte` e `CetesbLicenciamentoFonte`
- `ProcessarConsultaJob` emite nos dois desfechos, ANTES da evidência genérica de "nada consta"
- `resources/views/reports/consulta-evidencia.blade.php` imprime a **tabela dos registros**; teto em
  `consultas.comprovantes.max_registros` (400) com o corte declarado no papel
- `ComprovanteArquivador::ROTULOS_FONTE` ganhou rótulo próprio para as duas — sem isso o arquivo
  saía como "Siam Processos" (o fallback é Title Case da chave, e o mapa só tem 9 entradas)

**O comprovante do lote 372 foi gerado retroativamente** a partir do `resultado_dados` já gravado —
sem chamar a origem e sem cobrar. PDF de 96 KB com as 54 linhas, QR e código de verificação; o card
mostra o link e o download responde `200 application/pdf`. A página 1 foi renderizada e conferida a
olho antes de gravar ([[feedback-renderizar-antes-de-entregar-ui]]).

Não há mais nada a backfillar: `cetesb_licenciamento` nunca foi consultada em produção.

## Arquivos — o que é meu e o que NÃO é

🔴 **Sessão paralela dividindo o mesmo working tree.** Estes **NÃO são meus**, não incluir num commit
meu: `config/orgaos.php`, `app/Services/Investigacao/GrafoService.php`,
`app/Http/Controllers/Dashboard/InvestigacaoController.php`, `app/Models/Investigacao.php`,
`public/js/investigacao.js`, `public/js/campos-consulta.js` (novo),
`public/js/consulta-fontes.js`, `resources/views/autenticado/investigacao/canvas.blade.php`,
`resources/views/autenticado/layouts/app.blade.php`, `routes/web.php`,
`tests/Feature/Investigacao/CanvasInvestigacaoTest.php`, `docs/produtos/investigacao/README.md`.

**Meus** (nenhum commitado):

```
app/Services/Consultas/Siam/ProcessoParser.php                        (novo)
app/Services/Consultas/Providers/SiamProvider.php                     (novo)
app/Services/Consultas/Fontes/Advocacia/SiamProcessosFonte.php        (novo)
app/Services/Consultas/Contracts/FonteSemComprovanteDaOrigem.php      (novo)
tests/Unit/Advocacia/SiamProcessosFonteTest.php                       (novo)
tests/Unit/Advocacia/FonteAmbientalNaoEVereditoTest.php               (novo)
docs/provedores/semad-mg/siam-mg.md                                        (novo)
docs/verticais/utam-handoff.md                                        (este arquivo)
app/Services/Consultas/ResultadoDetalhePresenter.php
app/Services/Consultas/ComprovanteArquivador.php
app/Services/Consultas/ProviderResolver.php
app/Services/Consultas/Fontes/Advocacia/CetesbLicenciamentoFonte.php
app/Jobs/ProcessarConsultaJob.php
app/Providers/AppServiceProvider.php
config/consultas.php
config/advocacia.php
resources/views/reports/consulta-evidencia.blade.php
tests/Feature/Consultas/ComprovanteArquivadorTest.php
docs/verticais/utam.md
docs/backlog.md
docs/plataforma/rpa/README.md
```

⚠️ `config/advocacia.php` e `config/consultas.php` estão **misturados**: a sessão paralela também
mexeu em `config/advocacia.php` (campos de alvo). Conferir o diff por hunk antes de commitar.

### Da sessão anterior (2026-08-24, ainda não commitado)

`ProtestosFonte`, `PgeSpDividaAtivaFonte`, `PrefSpCcmFonte`, `TceSpApenadosFonte`,
`TjrjEprocProcessosFonte`, `CrfFgtsFonte`, `docs/provedores/infosimples/README.md` — PF liberado em
4 fontes, ramo PF do `crf_fgts`, `ProtestosFonte` consertada (segue pausada, `615`). Gasto daquela
rodada: R$ 0,50.

## Testes

`tests/Unit/Advocacia` + `tests/Unit/Consultas` + `tests/Feature/Consultas`: **verdes**.

Em `tests/Feature/Advocacia` há **5 vermelhos, nenhum desta frente**:

- 4 são o refactor EM CURSO da sessão paralela — ela moveu `CAMPOS_ALVO` de
  `public/js/consulta-fontes.js` para `public/js/campos-consulta.js` (novo, não commitado) e os
  testes ainda leem o arquivo antigo: `CamposAlvoNoFormularioTest`, `FiltroEsferaVitrineTest`,
  `RegistradoresEntradaImovelTest`, `ValidacaoCamposImovelTest`
- 1 é o `BuscaDeBensTest > imovel urbano localizado`, **pré-existente**, do commit `c67ac2a7`

`RegistradoresEntradaImovelTest` também é **flaky** (leva ~40 s e alterna). Não caçar nenhum desses
como regressão.

## Regras que valeram nesta sessão

- **Gap de fonte se ataca nesta ordem:** `curl` no portal → ingerir dataset → pedir ao provedor →
  RPA. Memory [[feedback-escada-fonte-faltante]]. Pagou de novo: o SIAM inteiro saiu de graça.
- **Fonte nova precisa dos registros do `ResultadoDetalhePresenter`** — e da lista CERTA
  ([[project-fonte-dado-sem-veredito]]).
- **Editar o `.env` exige preservar inode e dono** ([[project-env-permissoes-www-data]],
  [[project-env-bind-mount-inode]]): `sudo tee` a partir de um arquivo montado fora, nunca `sed -i`
  (troca o inode e quebra o bind mount) nem Edit/Write (viram `claude:claude` e o `app-1` entra em
  crash-loop). Conferir com `grep` DENTRO dos containers depois.
