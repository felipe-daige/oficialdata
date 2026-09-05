---
status: em-andamento
atualizado: 2026-09-01
owner: OficialData
tags: [handoff, rpa, cndt, tst, commit]
---

# Handoff — CNDT/TST RPA: tudo implementado e no ar, FALTA COMMITAR

> **Descartável.** F1–F5 fecharam; a `cndt` roda por RPA em produção. **Só o commit falta.**
> Quando o commit sair, o que sobrar de útil migra para [`cndt-tst.md`](cndt-tst.md) e **este
> arquivo é apagado**.
>
> **A spec é [`cndt-tst.md`](cndt-tst.md)** (`status: concluido`; §6.5 tem a F4, §8 as fases, §4 o
> contrato medido da origem). Contrato do provedor: [`../../provedores/cndt-tst/`](../../provedores/cndt-tst/README.md).
> Ledger de emissões reais: [`../../provedores/cndt-tst/smokes.md`](../../provedores/cndt-tst/smokes.md).

## 1. Estado — F1 a F5 ENTREGUES; a `cndt` roda por RPA em produção

Verificado ao vivo em 2026-09-01 (`app-1`):

- `config('consultas.cndt_provider')` = **`rpa_cndt`** · `CndtFonte::provider()` = `rpa_cndt` ·
  `CndtFonte::pronta()` = **true** · `permitir_emissao` = true · `ocr` = 2captcha ·
  `ProviderResolver::resolver('rpa_cndt')` → `RpaCndtProvider` (via `ProviderObservado`).
- `.env` de prod: `CONSULTAS_CNDT_PROVIDER=rpa_cndt` · `RPA_CNDT_PERMITIR_EMISSAO=true` (fica
  ligada — é o estado de go-live) · `RPA_CNDT_OCR_PROVIDER=2captcha` · `RPA_CNDT_ATIVO=true`.
- Canário CNDT pós-flip **14/14**, custo R$ 0; saúde `operacional`.
- **Rollback sem deploy:** `CONSULTAS_CNDT_PROVIDER=infosimples` + `config:cache` (app+3 workers+
  scheduler) + `queue:restart`.
- **Smoke real F4 (2026-09-01):** CNPJ `19131243000197` → NEGATIVA nº **73893848/2026**, OCR
  2Captcha 1ª tentativa, **13,7 s** ponta a ponta. Ledger em `provedores/cndt-tst/smokes.md`.

Fluxo hoje: escada fiscal do contador **e** catálogo à la carte da advocacia → `CndtFonte`
(`chave=cndt`, `custoCreditos` R$ 0,40) `implements FonteComercial` → `provider()` lê a flag →
`RpaCndtProvider` (laço de `rpa.cndt.tentativas_captcha`=4) → contêiner `oficialdata-rpa`
`/cndt/{desafio,emitir}` → `2Captcha` resolve o OCR → PDF classificado (`textoDoPdf`) →
`RpaCndtProvider::sucesso()` **constrói `CndtResultadoV1`** e serializa via `paraProvider()` no shape
InfoSimples → `CndtFonte::mapearSucesso()` **reidrata o DTO e projeta** (`projetarBloco()`, idêntico
chave a chave ao mapeamento InfoSimples) → `ProcessarConsultaJob` adota o PDF do volume
(`arquivoDoRpa`).

## 2. 🔴 PENDÊNCIA CRÍTICA — nada foi commitado

Tudo isto está **rodando em produção sem commit** (`app/` e `config/` são bind-mount). Um
`git clean -fd` ou rebuild de checkout limpo derruba a CNDT: `RpaCndtProvider` some →
`ProviderResolver::resolver('rpa_cndt')` estoura em toda consulta `cndt`; `docker/rpa/src/cndt/`
some → o build do contêiner quebra no import.

**Bloco LIMPO — commitar por caminho explícito (`add`+`commit` na MESMA chamada, árvore compartilhada; sem `Co-Authored-By`/assinatura de IA):**

| Caminho | Estado |
|---|---|
| `app/Services/Consultas/Providers/RpaCndtProvider.php` | novo (F2; F4 trocou `sucesso()` para construir `CndtResultadoV1`; F5 — `sucesso()` extrai o número via `CndtFonte::codigoValidador($resultado['textoPdf'])`, helper `numeroCertidao()` com fallback `certidaoCodigo`) |
| `app/Console/Commands/CndtSmokeCommand.php` | novo (F2) |
| `app/Services/Consultas/Fontes/CndtFonte.php` | M — `provider()`, `pronta()`, `normalizar()`, `arquivoDoRpa()`, `blocoCertidao()` (F2/F3) + `implements FonteComercial`, `manifesto()`, `mapearSucesso()` roteia pro DTO (F4) + `implements FonteCodigoNoPdf`, `codigoValidador()`, `urlValidador()`, `comEnderecoDeConferencia()` (F5) |
| `app/Services/Consultas/ResultadoDetalhePresenter.php` | M — item "Conferir autenticidade" (`validador_url`) no `blocoCertidao()` (F5) |
| `app/Jobs/ProcessarConsultaJob.php` | M — a adoção do `arquivoDoRpa` **subiu para ANTES do `ResultadoFonte`/`gravar`** (senão o `arquivo_path`/`comprovante_arquivo` não entravam no `resultado_dados` persistido) e passa a espelhar o PDF adotado em `comprovante_arquivo` — o card do resultado da consulta ganha o link do comprovante. Vale p/ CNDT e TJMG. (+ 1 import fora de ordem de outra sessão, realfabetizado) |
| `app/Services/Consultas/ProviderResolver.php` | M — `+ 'rpa_cndt'` |
| `config/consultas.php` | M — **só** a chave `cndt_provider` |
| `app/Services/Consultas/Dto/{CndtResultadoV1,CndtClasse,CndtConsultaV1}.php` | novos (F4) |
| `app/Services/Consultas/Contracts/FonteComercial.php` | novo (F4 — 1ª impl. do `contrato-fonte-comercial.md`) |
| `app/Services/Consultas/Manifesto/{ManifestoFonte,ManifestoCodigo}.php` | novos (F4) |
| `app/Services/Api/EspecificacaoCndt.php` | novo (F4 — card de API, `integravel()=false`) |
| `app/Services/Api/CatalogoApisProprias.php` | M — `+ EspecificacaoCndt::class` (1 linha) |
| `docker/rpa/src/cndt/emissao.js` | novo (F1) + correções da F2 (ver §4) + **F5: `emitir()` devolve `textoPdf` e NÃO extrai mais o número** (parser fino é do Laravel) |
| `docker/rpa/testes/cndt.test.js` | novo (F1, 9) + 5 da F2 = 14 + 1 da F5 (`textoDoPdf` preserva o `Certidão nº`) |
| `docker/rpa/src/{servidor,config,erros}.js` · `docker/rpa/seletores.json` | M (F1) |
| `app/Services/Rpa/RpaClient.php` · `app/Console/Commands/RpaCanarioCommand.php` | M (F1) |
| `tests/Unit/Captcha/CapSolverImageTest.php` | novo (F2) |
| `tests/Feature/Consultas/RpaCndtProviderTest.php` | novo (F2) + F5: fakes migrados p/ `textoPdf`, +4 casos (número do texto, data/Lei não confundem, PDF sem número, fallback do contêiner antigo) + 1 caso "o PDF emitido volta no resultado como comprovante" (adoção do volume ponta a ponta) |
| `tests/Unit/Consultas/CndtFonteTest.php` | M — 2 casos de `pronta()` (F3) + 5 casos F4 (`manifesto()`, projeção do DTO, não-idempotente) + 3 casos F5 (extração do nº, anexo do `validador_url`, ausência sem nº) |
| `tests/Unit/Consultas/{CndtResultadoV1Test,ManifestoFonteTest,CndtConsultaV1Test}.php` | novos (F4) |
| `tests/Feature/Api/EspecificacaoCndtTest.php` | novo (F4) |
| `tests/Feature/Api/CatalogoApisPropriasTest.php` | M — só comentário ("14 specs" → genérico) — **untracked de outra sessão**, alinhar antes |
| `tests/Fixtures/Consultas/cndt-v1-exemplo.json` | novo (F4 — exemplo do manifesto = fixture do teste; do smoke nº 73893848/2026) |
| `docs/provedores/cndt-tst/{catalogo,README,smokes}.md` | novos (F2/F3) + seção "Contrato de saída (v1)" e entrada de ledger F4 |
| `docs/plataforma/rpa/{cndt-tst,contrato-fonte-comercial,README}.md` · `docs/plataforma/api/marketplace-logado.md` · `docs/backlog.md` · `docs/README.md` · `docs/provedores/README.md` | M/rename |
| `docs/plataforma/rpa/handoff-cndt-commit-pendente.md` (este arquivo) | **apagar** depois do commit |

**TANGLED com outra sessão — NÃO commitar de bloco:**

- `app/Services/Captcha/CapSolver.php` + `TwoCaptcha.php` — o diretório `Captcha/` **inteiro está
  untracked** (compartilhado: TJMG/WebCidadão/JUCER; outra sessão adicionou `resolverTurnstile`).
  Minha adição é só `resolverImagem` + parametrizar `resolver()`/`aguardar()` com `$caminhoSolucao`
  (default `gRecaptchaResponse`, não quebra chamadores).
- `config/rpa.php` — minhas chaves `cndt` (`ocr_provider`, `tentativas_captcha=4`, `permitir_emissao`,
  `ativo`, `validade_dias`) num arquivo que outra sessão também mexeu.

➡️ **Ação:** commitar o bloco "limpo" agora; alinhar `Captcha/`, `config/rpa.php` e
`tests/Feature/Api/CatalogoApisPropriasTest.php` com quem está mexendo neles antes de incluí-los.

`tests/Feature/Advocacia/CertidaoEmEmissaoNaoEhSucessoTest.php` (M) **não é meu**.

## 3. F4 — Fase 9 ("nascer vendável") — ENTREGUE 2026-09-01

Detalhe completo em [`cndt-tst.md`](cndt-tst.md) §6.5. Resumo:

- DTO tipado `CndtResultadoV1` (`readonly`, versionado, `null` nunca `0`) — a verdade do ramo
  `rpa_cndt`; `resultado_dados` é projeção (`projetarBloco()`, datas d/m/Y); `paraArrayV1()` é a
  projeção canônica da API (datas ISO). `CndtClasse` (3 classes legais). `CndtConsultaV1` (entrada).
- `FonteComercial` + `ManifestoFonte`/`ManifestoCodigo` — 1ª implementação do contrato comercial.
  `CndtFonte::manifesto()` completo (jurisdição `['BR']` medida; `codigos` mapeados ao catálogo 6xx
  com regra de estorno; `latenciaP50=13`, `p95=null`; marcadores textuais).
- Card de API própria `EspecificacaoCndt` no `CatalogoApisProprias` — `integravel()=false`
  (publica o card, `/v1/consultas/cndt` responde 404). Passa no teste da revenda.
- **`FonteCodigoNoPdf` implementado na F5** — a extração fina do documento oficial mudou de casa:
  o contêiner (`emissao.js`) devolve `textoPdf` e **não roda mais o regex do número**;
  `RpaCndtProvider::sucesso()` chama `CndtFonte::codigoValidador()` (regex canônica `\d{6,}/\d{4}` —
  a MESMA que valida) sobre esse texto. `urlValidador()` → página de validação do TST;
  `mapearSucesso()` anexa `validador_url`; item "Conferir autenticidade" no `blocoCertidao()` do
  presenter. **Exige rebuild do `oficialdata-rpa`** (§8) — fallback `certidaoCodigo` cobre a janela.
- Testes: 27 novos verdes; `RpaCndtProviderTest` 10/10 e `CatalogoApisPropriasTest` 8/8 sem
  regressão; Pint limpo.

## 4. O que a F2 MEDIU (não redescobrir na dor)

- 🔴 **OCR: CapSolver ~25% no captcha do TST** (PJe, 6 chars, fonte fina cinza + ruído; 8 solves).
  **2Captcha acertou de 1ª** (~5 s, ~R$ 0,015). Por isso `RPA_CNDT_OCR_PROVIDER=2captcha` em prod.
  Áudio (WAV) fica de contingência, não implementado.
- 🔴 **O PDF do TST TEM texto** — stream `FlateDecode` (iText 2.1.4); só o brasão é JPEG.
  `textoDoPdf` (no `emissao.js`) infla os streams e colhe os literais `(...)Tj`. **Não inclui o
  `cru`** (86 KB de ruído do JPEG). Lê título (=veredito) + `Certidão nº`.
- 🔴 **3 bugs do F1 no `emitir()`, corrigidos:**
  1. `pdfCaminhoLaravel: app/rpa/…` → **`rpa/…`** (`adotarArquivoDoRpa` exige prefixo `rpa/`).
  2. Detecção de sucesso/erro era por **presença** de `#divSucesso`/frase/`pfnc=` (todos sempre no
     DOM). Agora: **sucesso = `gerarCertidaoForm:podeFazerDownload == 'true'`**, **erro = `<ul
     class="erros"><li>…`** em `#gerarCertidaoForm:areaMensagemErro`.
  3. Download por **CDP `Page.setDownloadBehavior`** + poll de arquivo sem `.crdownload`. O
     `waitForResponse().buffer()` do F1 dava *"Could not load body"*; `fetch` devolve corpo vazio —
     a origem só serve o PDF para navegação.
- **`ComprovanteArquivador::arquivar()` só busca URL** — por isso a CNDT usa `arquivoDoRpa()` +
  `blocoCertidao()` (`arquivo_path` → `comprovante_arquivo`), como o `CertidaoTjmgFonte`.
- **Classificação:** `COM EFEITOS DE NEGATIVA` → `POSITIVA_COM_EFEITO_NEGATIVA` (regular) ·
  `CERTIDÃO NEGATIVA` → `NEGATIVA` · `CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS` → `POSITIVA`.
  **`classe = null` → `fatal`** (estorna), nunca "negativa" por omissão.
- **OCR esgotado** → `retry` `billable:false` → o motor **PENDURA** (retém + retesta), não estorna
  na hora. Comportamento padrão de falha de origem não faturada; aceitável.

## 5. Pendências menores (não bloqueiam o commit)

- **Fixtures `pdf-positiva-efeito` e `pdf-positiva`** — exigem CNPJ com débito trabalhista
  (garantido/suspenso e exigível). Candidatos: Oi `76535764000143`, Americanas `00776574000156`.
  `cndt:smoke <cnpj> --fixtures` salva `pdf-<classe>.pdf` se cair na classe.
- **`manifesto.latenciaP95Segundos` = `null`** — medir no 1º lote real de produção e preencher.
- **Ligar o endpoint `/v1/consultas/cndt`** (`EspecificacaoCndt::integravel()` → `true` + `route:cache`)
  — passo IRREVERSÍVEL (nenhum campo do DTO pode mudar depois). Só com cliente de API integrado.
- ~~**`FonteCodigoNoPdf` na `CndtFonte`** (F5)~~ ✅ **feito 2026-09-01** — ver §3. 🔴 **F5 mudou o
  contêiner** (`emissao.js` devolve `textoPdf`, sem extrair o número): **rebuild do `oficialdata-rpa`
  no mesmo deploy do commit**. Até lá o `RpaCndtProvider` cai no fallback `certidaoCodigo` — nada
  quebra na janela.
- ⚠️ **Fora do escopo, não tocado:** `tests/Feature/Rpa/RpaClientTest.php:125` (`assertCount(1)`)
  quebrou quando a F1 tornou `rpa:canario` multi-alvo. É de quem mexe em `RpaCanarioCommand.php`.
  Fix trivial: pinar `--alvo=onr` nesse teste.
- **Decisão em aberto #1 da spec:** perguntar por escrito ao TST/CSJT se há convênio de emissão.

## 6. Decisões travadas (não reabrir sem o Felipe)

1. **Uma chave `cndt` só** — RPA serve escada fiscal + advocacia. A projeção do DTO
   (`projetarBloco()`) é idêntica ao mapeamento InfoSimples; nada acima percebe.
2. **Captcha resolvido no Laravel** (OCR de imagem por 2Captcha); o contêiner serve a imagem +
   `tokenDesafio` e recebe a `resposta`. Sem 2º cliente de captcha em Node.
3. **Trava de ATO** (`RPA_CNDT_PERMITIR_EMISSAO`) — protege dirigir robô num tribunal + gasto de
   OCR. Ligada em prod desde a F3 (é o estado de go-live) — **não desligar**.
4. **Proxy BR não é requisito** — egress direto medido.
5. **Captcha ativo é o PRÓPRIO de imagem.** reCAPTCHA v2 é contingência do servidor →
   `CAPTCHA_VISIVEL` → `retry` no provider; o canário vigia a troca.
6. **F4 — DTO cobre só o ramo `rpa_cndt`.** O fallback InfoSimples antecede o contrato tipado e
   segue no mapeamento array. Datas: ISO no DTO, d/m/Y nas projeções. `manifesto.codigos` só
   DOCUMENTA o mapa 6xx — o provider não foi renumerado.

## 7. Comandos

```bash
# rebuild + subir o contêiner RPA (docker/rpa/src NÃO é bind-mount; profile [rpa])
sudo docker compose --profile rpa build rpa && sudo docker compose --profile rpa up -d rpa

# testes node (rodam SÓ no contêiner)
sudo docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'

# canário ao vivo (R$ 0)
sudo docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:canario --alvo=cndt --sem-aviso

# /saude do bloco cndt
sudo docker exec oficialdata-rpa-1 node -e 'fetch("http://127.0.0.1:3000/saude",{headers:{authorization:"Bearer "+process.env.RPA_TOKEN}}).then(r=>r.json()).then(j=>console.log(JSON.stringify(j.cndt,null,2)))'

# smoke (EMITE de verdade; --so-desafio = R$ 0)
sudo docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan cndt:smoke <cnpj> --fixtures
sudo docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan cndt:smoke <cnpj> --so-desafio

# Pest + Pint da F4 (contêiner de teste; rodar isolado se colidir banco)
sudo docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Consultas/CndtResultadoV1Test.php tests/Unit/Consultas/ManifestoFonteTest.php tests/Unit/Consultas/CndtConsultaV1Test.php tests/Unit/Consultas/CndtFonteTest.php tests/Feature/Consultas/RpaCndtProviderTest.php tests/Feature/Api/EspecificacaoCndtTest.php tests/Feature/Api/CatalogoApisPropriasTest.php'
sudo docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint --test app/Services/Consultas/Dto app/Services/Consultas/Manifesto app/Services/Consultas/Contracts/FonteComercial.php app/Services/Consultas/Fontes/CndtFonte.php app/Services/Consultas/Providers/RpaCndtProvider.php app/Services/Api/EspecificacaoCndt.php'
```

## 8. Precisa do Felipe

- **Fazer o commit** do bloco "limpo" da §2 — está tudo rodando em prod sem commit.
- 🔴 **Rebuild do contêiner `oficialdata-rpa` no mesmo deploy** — a F5 mudou `docker/rpa/src/cndt/
  emissao.js` (devolve `textoPdf`, não extrai mais o número), e `docker/rpa/src` **não é
  bind-mount**. `sudo docker compose --profile rpa build rpa && sudo docker compose --profile rpa up
  -d rpa`. Sem o rebuild o `RpaCndtProvider` usa o fallback `certidaoCodigo` (não quebra, mas o
  regex canônico só passa a valer no contêiner novo). Rodar `node --test testes/cndt.test.js` no
  contêiner reconstruído.
- Alinhar quem commita `app/Services/Captcha/`, `config/rpa.php` e
  `tests/Feature/Api/CatalogoApisPropriasTest.php` (tangled entre sessões).
- Convênio/webservice de emissão do TST/CSJT (decisão em aberto #1).
- Depois do commit: **apagar este arquivo** e tirar as referências a ele de `backlog.md`,
  `cndt-tst.md` e `rpa/README.md`.
