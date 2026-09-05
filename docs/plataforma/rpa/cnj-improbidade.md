---
status: em-andamento
atualizado: 2026-09-03
owner: OficialData
tags: [rpa, cnj, improbidade, recon, contrato]
---

# CNJ Improbidade — recon e contrato (provider nativo)

> Irmão do [`cndt-tst.md`](cndt-tst.md). Substitui a revenda InfoSimples (`cnj/improbidade`) por
> integração própria com `www.cnj.jus.br/improbidade_adm/consultar_requerido.php`.
> Spec: [`../../superpowers/specs/2026-09-03-cnj-improbidade-nativo-design.md`](../../superpowers/specs/2026-09-03-cnj-improbidade-nativo-design.md).
> Plano: [`../../superpowers/plans/2026-09-03-cnj-improbidade-nativo.md`](../../superpowers/plans/2026-09-03-cnj-improbidade-nativo.md).

## Fase 0 — contrato MEDIDO (2026-09-03, smokes pagos)

**Abordagem A (HTTP puro) CONFIRMADA.** Sem chromium. Todo o fluxo é GET simples com cookie jar.
`FonteDuasEtapas` **não entra**: a certidão sai síncrona (~1 s).

### Stack da origem

- PHP legado, biblioteca **sajax** (AJAX-sobre-GET: `consultar_requerido.php?rs=<func>&rsargs[]=<a1>&rsargs[]=<a2>...`).
- Encoding **ISO-8859-1** — converter para UTF-8 antes de parsear.
- Cookies: `PHPSESSID` + stickiness do ALB da AWS (`AWSALB`, `AWSALBCORS`, `INGRESSCOOKIE`). Jar por consulta.
- Sem login na consulta pública.
- reCAPTCHA **v2 checkbox**, `data-sitekey="6Lf3eX8UAAAAAALvetl_ejEffDUcPP1Ir8sw9lJi"`.

### Fluxo que funciona

| # | Passo | Detalhe |
|---|---|---|
| 1 | `GET consultar_requerido.php` | cookies |
| 2 | resolver reCAPTCHA v2 | `RecaptchaV2Cascata::resolver(sitekey, url)` — **domina a latência da consulta** (ver §Latência) |
| 3 | `GET ?rs=verificarCamposPesquisa&rsargs[]=['','','',<doc>,<nome>,<tipoPessoa>,<token>]` | valida o token server-side, prima a sessão. **Sucesso: corpo `+:var res = 'ok'; res;`**. Erro: `+:var res = { 0: '<span class=\'msgmErro\'>O Campo Código é Obrigatório.</span>', 1: 'txtImagem', 2: '' }; res;` (sem token) |
| 4 | `GET ?rs=pesquisarRequeridoGetTabela&rsargs[]=['','','',<doc>,<nome>,<tipoPessoa>,'I','0','POSICAO_INICIAL_PAGINACAO_PHP0','QUANTIDADE_REGISTROS_PAGINACAO15']` | **a relação**. Corpo: `+:var res = '<table ...>...</table>'; res;` |
| 5 | `GET ?rs=verificaRequeridoPossuiCertidao&rsargs[]=[<doc>,<nome>,<tipoPessoa>,<token>,'0','15']` | `+:var res = ''; res;` = 0 condenações (→ certidão **Negativa**). `+:var res = '<N>'; res;` = N condenações (→ **Positiva**) |
| 6 | `GET certidao.php?tipoCertidao=N\|P&cpfCnpj=<doc>&tipoPessoa=F\|J` | **PDF direto**: `200`, `Content-Type: application/x-download`, `Content-Disposition: attachment; filename="certidao.pdf"`, ~78 KB. Usa a sessão (jar). `cpfCnpj` vazio (busca por nome) → `500` |

O `POST consultar_requerido.php?validar=form` **não é usado** — é só o reload de página que o browser
faz; a relação vem do passo 4.

### Envelope sajax

`+:var res = <valor>; res;` — `<valor>` é literal JS: string entre aspas simples (`'`), com `\'`,
`\"` e `\n` escapados, **ou** objeto `{ 0: ..., 1: ..., 2: ... }` no ramo de erro do
`verificarCamposPesquisa`. Parser: recorta `^\+:var res = ` … `; res;\s*$`, e desescapa
`\'`→`'`, `\"`→`"`, `\n`→ (espaço/newline).

### Shape da relação (`pesquisarRequeridoGetTabela`)

**Nada consta** (medido, CPF `08403652178` e CNPJ `05444853001370`):

```html
<table class='table' width=100%>
  <tr class='fundoTr'><td class='text2'><b>Nome Pessoa</td><td class='text2'><b>CPF/CNPJ</td><td class='text2'><b>Núm. Processo</td></tr>
  <tr><td colspan=4 class='msgmErro'>Nenhum Requerido encontrado.</td></tr>
</table>
```

→ **NEGATIVA**, 0 registros. Marcador: `Nenhum Requerido encontrado` / `td.msgmErro`.

**Com condenação** (medido por busca de NOME — `--nome=SILVA`, 11.344 registros; a busca por
DOCUMENTO traz a coluna extra `CPF/CNPJ`):

```html
<table class='table' width=100%>
  <tr class='fundoTr'><td class='text2'><b>Nome Pessoa</td> [<td><b>CPF/CNPJ</td> só na busca por doc] <td class='text2'><b>Núm. Processo</td></tr>
  <tr class='' onmouseover=... onmouseout=...>
    <td class='text2'><a href='visualizar_condenacao.php?seq_condenacao=145684' class='link' ...> VANDERLEI ALVES DA SILVA FILHO </a></td>
    [<td class='text2'>CPF/CNPJ aqui na busca por doc</td>]
    <td class='text2'><a href='visualizar_processo.php?seq_processo=131473' class='link' ...>00016916120228130480</a></td>
  </tr>
  ...
  <tr bgcolor=#F4F2EC><td>Número de registros: 11344</td>...<td>Página <b>1</b> de <b>757</b> ...</td></tr>
</table>
```

→ **POSITIVA**. Por linha: nome = texto do `a[href*=visualizar_condenacao]`; processo = texto do
`a[href*=visualizar_processo]`; `seq_condenacao` / `seq_processo` são IDs de drill-down
(`visualizar_condenacao.php?seq_condenacao=N` traz a condenação — **fora do MVP**). Contador =
`Número de registros:\s*(\d+)` no rodapé (15 por página, paginação por
`pesquisarRequeridoGetTabela('POSICAO_INICIAL_PAGINACAO_PHP15', ...)`).

⚠️ **A relação não traz o campo `condenacao`** — só nome + processo (+ CPF/CNPJ na busca por doc).
Bate com o docblock atual de `ImprobidadeFonte::camposResumo()` (o ramo positivo da InfoSimples
também nunca foi medido). `camposResumo()` fica `['cpf_cnpj','nome','processo','condenacao']`;
`condenacao` sai `null`.

### As 7 perguntas

1. **Gate do token morde?** Sim. Passos 3–5 sem token → `O Campo Código é Obrigatório`; `?validar=form` sem token → `Por favor, resolva o recaptcha` em `#divAvisoPesquisarRequerido`.
2. **`pesquisarRequeridoGetTabela` sem sessão primada?** Não funciona — precisa do `verificarCamposPesquisa` OK antes (que precisa do token).
3. **Certidão sai por URL?** Sim — `certidao.php?tipoCertidao=N|P&cpfCnpj=<doc>&tipoPessoa=F|J`, PDF na hora, sem flag `podeFazerDownload`, sem widget.
4. **Shape do positivo?** Medido (busca por nome). Anchors `visualizar_condenacao.php` / `visualizar_processo.php`.
5. **CPF vs CNPJ?** Mesma estrutura; muda `tipoPessoa` (`F`/`J`) nos `rsargs` e em `certidao.php`. Nada consta idêntico nos dois.
6. **Nada consta?** `Nenhum Requerido encontrado` / `td.msgmErro`.
7. **Rate-limit / bloqueio?** Nenhum observado em ~5 runs. ~90 s/run (grande parte é o 2Captcha). Ser gentil.

### Latência — o captcha É a consulta (medido 2026-09-03)

Os passos HTTP somam ~4 s. **Todo o resto é espera de captcha**, então a latência da fonte é a
latência do solver. Medição contra o sitekey do CNJ, 5 amostras de cada:

| solver | amostras (s) | mediana | pior |
|---|---|---|---|
| 2Captcha | 5,2 · 5,3 · 5,3 · 61,6 · 77,0 | ~5 | **77** |
| CapSolver | 4,4 · 15,8 · 17,0 · 17,0 · 21,1 | ~17 | **21** |

O 2Captcha é fila HUMANA: entrega em ~5 s na maioria das vezes e ocasionalmente prende o worker por
mais de um minuto. O CapSolver é ML — devagar, previsível, teto estreito. Nenhum sozinho serve: um
tem a mediana, o outro tem o pior caso.

🔴 **Por isso a fonte usa `RecaptchaV2Cascata` em CORRIDA** (`services.captcha_recaptcha_v2`): os
dois solvers são disparados de uma vez e vence quem responder primeiro, então a latência é `min`, não
soma. Foi a consulta **#538 (80 s)** contra os **4 s** da revenda InfoSimples (#537) que motivou a
mudança.

⚠️ **A primeira tentativa foi cascata SEQUENCIAL e piorou o caso ruim** — teto de 20 s no 2Captcha e
o CapSolver depois. Medido em produção: `20,7 s (estourou) + 38,0 s = 58,7 s`, pior do que ter
chamado só o CapSolver; três consultas seguidas deram 61,5 · 27,8 · 34,4 s. Fila SOMA espera; só a
corrida corta. A corrida paga os dois tokens (~R$ 0,02 contra R$ 0,01) — deliberado, porque o que
custava caro era o worker parado, não o token.

**Resultado em produção, 4 consultas seguidas: 39 · 20,1 · 5 · 22,5 s** (mediana ~21 s, pior 39 s),
contra 80 s do lote #538 e a cauda de 77 s de um solver só. O vencedor ALTERNA — CapSolver 33,7 s ·
2Captcha 17,6 s · 2Captcha 2,4 s · CapSolver 21,0 s — que é justamente o motivo de correr os dois:
não há um solver que seja o rápido, há um sorteio a cada consulta.

⚠️ O piso não é zero: quando os DOIS estão lentos na mesma volta (o caso de 39 s), não há o que
cortar. A fonte é intrinsecamente mais lenta que a revenda e sempre será — quem paga o captcha aqui
somos nós.

⚠️ Comparar com a revenda pela LATÊNCIA é comparar coisas diferentes: a InfoSimples entrega em ~4 s
porque **ela** paga o captcha do outro lado, e cobra R$ 0,24 por isso. A nossa consulta é mais lenta
e ~20× mais barata, e entrega a certidão oficial que a revenda não dá.

- Passos 3–5 + certidão: ~2–4 s somados.
- `latencia_p50_s` / `latencia_p95_s` ficam `null` no manifesto até o 1º lote real (`CNJ_IMPROBIDADE_LATENCIA_P50_S` preenche sem deploy).

### Reconhecimento pelo `CnjResultadoParser`

O parser (`app/Services/Consultas/CnjImprobidade/CnjResultadoParser`) é **auto-contido** — DOMDocument + constantes internas — e reconhece:

| Marcador | Valor | Significado |
|---|---|---|
| **NEGATIVA** | `Nenhum Requerido encontrado` em `<td class='msgmErro'>` | zero condenações; veredito NEGATIVA |
| **POSITIVA** | `a[href*="visualizar_condenacao.php"]` | nome do requerido numa linha de dados |
| **idem** | `a[href*="visualizar_processo.php"]` | nº do processo (chave `seq_processo`) na mesma linha |
| **Contador** | regex `Número de registros:\s*(\d+)` no rodapé `<tr bgcolor=#F4F2EC>` | total de registros no acervo |

⚠️ **Config seletores removido em Task 4:** a implementação não usa `config('consultas.providers.cnj_improbidade.seletores')`. O parser é isolado e as constantes vivem em classe.

### Certidão — código de validação

O PDF (~78 KB) tem a camada de texto em streams `FlateDecode`. Regex direta no binário **não acha**
o número — `CnjCertidaoEmissor::codigoDoPdf()` infla cada bloco `stream…endstream`
(`gzuncompress`/`gzinflate`), concatena o inflado + os bytes crus e higieniza para UTF-8.

**Medido numa Certidão Negativa real (2026-09-03):** o código é um **número de controle** no
formato `XXXX.XXXX.XXXX.XXXX` — 4 grupos de 4 hex maiúsculos, ponto-separados (ex.:
`6A99.E6FF.27E0.B039`). Vem na frase _"Sua autenticidade pode ser … pelo número de controle
`6A99.E6FF.27E0.B039` no seguinte endereço"_ e é conferível em
`https://www.cnj.jus.br/improbidade_adm/autenticar_certidao.php`. Regex:
`/n[uú]mero de controle\s+([0-9A-F]{4}(?:\.[0-9A-F]{4}){3})/iu`.

⚠️ A regex antiga `/Certid[aã]o[^0-9]{0,40}(\d[\d.\-\/]{3,})/iu` casava a **coordenada de
posicionamento de texto** do PDF (`BT 249.87 372.59 Td` → `249.87`) e gravava um código errado num
documento oficial. Sem a frase "número de controle" (ex.: grafia da Certidão **Positiva**, ainda
não medida) → `certidao_codigo = null` (sucesso degradado — a certidão foi emitida e arquivada, só
sem o identificador). Não reintroduzir fallback frouxo.

## Rulings (Fase 0 — carregados nos briefs de T4/T7/T8)

- Abordagem A (HTTP). B (RPA chromium) descartada.
- `FonteDuasEtapas` fora do escopo.
- `CnjResultadoParser` (T4) parseia o corpo sajax de `pesquisarRequeridoGetTabela`, não o HTML do `?validar=form`.
- Fluxo do `CnjImprobidadeProvider` (T8): landing → token → verificarCamposPesquisa → pesquisarRequeridoGetTabela → verificaRequeridoPossuiCertidao → certidao.php.
- `CnjCertidaoEmissor` (T7): `GET certidao.php?tipoCertidao=N|P&cpfCnpj=<doc>&tipoPessoa=F|J` na mesma sessão.

## Ramo POSITIVO — MEDIDO na origem viva (2026-09-03)

Smoke pago com um **CNPJ de PJ condenada** (transitado em julgado, JF/RN): veredito `POSITIVA`,
`registros: 1`, certidão `tipoCertidao=P` emitida e arquivada (79.082 bytes),
`certidao_codigo: 6A99.F059.8205.C433`. Nada exigiu ajuste de código.

- **Relação de 3 colunas confirmada.** A coluna `CPF/CNPJ` só existe na busca POR documento e a
  origem devolve o número **FORMATADO** (`03.303.400/0001-64`) — `CnjResultadoParser` reduz a
  dígitos. Fixture REAL: `positivo-doc-real.sajax.txt` (o `-SINTETICO` fica só cobrindo a variante
  de documento cru).
- **A Certidão Positiva usa a MESMA frase** "Sua autenticidade pode ser … pelo número de controle
  `XXXX.XXXX.XXXX.XXXX`" da negativa → `codigoDoPdf()` funciona nos dois layouts sem mudança.
- **A certidão Positiva carrega o que a relação NÃO tem**: tribunal, órgão judiciário, foro,
  **data do trânsito em julgado** e "As condenações foram cumpridas: SIM/NÃO". Se um dia o campo
  `condenacao` sair de `null`, a fonte desses dados é o PDF (ou
  `visualizar_condenacao.php?seq_condenacao=N`), nunca a relação.

⚠️ **O portal público NÃO expõe CPF/CNPJ em tela nenhuma** (conferido sem sessão, grátis:
`visualizar_condenacao.php` traz nome + situação; a lista de partes do processo vem de
`visualizar_processo.php?rs=montarTabelaRequeridosProcessoUtilsView&rsargs[]=<seq>` e também só traz
nome). Documento aparece apenas na busca POR documento — ecoando o que se digitou. Achar um alvo
positivo para teste exige casar razão social de PJ condenada com CNPJ por fonte externa, conferindo
a UF pelo número CNJ do processo.

## Pendências

- ~~Fixture positivo é busca por NOME~~ ✅ 2026-09-03: shape de 3 colunas medido por documento real
  (`positivo-doc-real.sajax.txt`).
- ~~Código de validação da certidão no PDF (inflar streams) — T7.~~ ✅ 2026-09-03: número de
  controle `XXXX.XXXX.XXXX.XXXX` extraído da Certidão Negativa **e da Positiva** (mesma grafia).

## Fixtures (`tests/Fixtures/CnjImprobidade/`)

- `verificar-ok.sajax.txt` — `verificarCamposPesquisa` sucesso
- `verificar-erro.sajax.txt` — `verificarCamposPesquisa` sem token
- `nada-consta-cpf.sajax.txt`, `nada-consta-cnpj.sajax.txt` — `pesquisarRequeridoGetTabela` NEGATIVA (real)
- `positivo-busca-nome.sajax.txt` — `pesquisarRequeridoGetTabela` POSITIVA (real, busca por nome, 11.344 registros)

## Implementação (2026-09-03)

**Tasks 1–11 entregues.** Artefatos em produção (sem commit, conforme policy do projeto):

### Código entregue

- `CnjImprobidadeProvider` (T8) — orquestra fluxo completo (landing → token → verificarCamposPesquisa → pesquisarRequeridoGetTabela → verificaRequeridoPossuiCertidao → certidao.php)
- `CnjImprobidadeSessao` (T8) — gerencia jar de cookies e encoding ISO-8859-1 → UTF-8
- `CnjResultadoParser` (T4) — parseia corpo sajax de `pesquisarRequeridoGetTabela`, desenha livraria de positivo/negativo
- `CnjCertidaoEmissor` (T7) — `GET certidao.php`, emite PDF oficial do CNJ
- DTOs tipados (T4, T5): `ImprobidadeClasse`, `ImprobidadeConsultaV1`, `ImprobidadeResultadoV1`
- `ImprobidadeFonte` (T6) — roteador da fonte, `manifesto()` com hardcode de p50/p95, applies `FonteComercial`/`FonteComIntegrador`
- `RecaptchaV2Cascata` — 2Captcha com teto curto, CapSolver cortando a cauda; ~R$ 0,01 por hit (R$ 0,02 quando o primeiro estoura)
- `config/consultas.php` — flip `consultas.improbidade_provider='cnj_improbidade'` (default `'infosimples'`)
- `ProviderResolver` — reconhece `cnj_improbidade` e roteia pra provider
- `ProcessarConsultaJob` — adoção do provider nativo; **fix da Fase 11 (T11)**: doc oficial (certidão) **vence** evidência sintética em `obtencaoDocumento()`, nunca o inverso

### Docs entregues

- [`docs/provedores/cnj-improbidade/README.md`](../../../provedores/cnj-improbidade/README.md) — contrato operacional, auth, envelope, params, shapes, custo, códigos, fallback
- [`docs/provedores/cnj-improbidade/catalogo.md`](../../../provedores/cnj-improbidade/catalogo.md) — localização e precificação
- [`docs/provedores/cnj-improbidade/smokes.md`](../../../provedores/cnj-improbidade/smokes.md) — ledger append-only (criado pela Task 11)

### Pendências antes de produção

- ~~Smoke real de um positivo por documento~~ ✅ 2026-09-03 — ver "Ramo POSITIVO" acima; ledger em [`../../provedores/cnj-improbidade/smokes.md`](../../provedores/cnj-improbidade/smokes.md)
- ⚠️ `storage/app/rpa/improbidade/` deve pertencer a `www-data` — diretório root-owned faz a emissão degradar (veredito entregue, certidão perdida)
- **`queue:restart`** obrigatório ao ligar a flip em produção: `FonteRegistry` vive em memória do worker e precisa carregar a fonte nova
- ~~**Código de validação da certidão** é best-effort~~ ✅ 2026-09-03: número de controle extraído de negativa E positiva pelo achatamento dos literais `(…)Tj`
