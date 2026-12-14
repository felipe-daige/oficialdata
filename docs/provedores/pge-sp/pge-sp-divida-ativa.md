---
status: concluido
atualizado: 2026-12-06
owner: OficialData
tags: [pge-sp, divida-ativa, jsf, richfaces, recaptcha-v2, http-direto, caminho-proprio]
---

# PGE-SP — Dívida Ativa do Estado (caminho próprio de `pge_sp_divida_ativa`)

> **Não é RPA.** É HTTP direto, com reCAPTCHA v2 comprado pela `RecaptchaV2Cascata` (a mesma do
> [MPT](../../plataforma/camada-consultas/mpt-certidao-direta.md)). **NO AR desde 2026-10-01** (`pge_sp`, default em
> `consultas.pge_sp_divida_ativa_provider`). Antes saía pela revenda (`pge/sp/divida-ativa`, R$ 0,24).
> Agora custa cerca de R$ 0,02 por token. Reverter: `CONSULTAS_PGE_SP_DIVIDA_ATIVA_PROVIDER=infosimples`.
>
> **A `pge_sp_cndt` (e-CRDA) continua na revenda:** `emitirCrda.jsf` exige **login gov.br**
> (`formLoginGovBr`). Ela só sai daqui com sessão humana, como o [MTE](../mte/mte-certidao.md).

## Origem

`https://www.dividaativa.pge.sp.gov.br/sc/pages/consultas/consultarDebito.jsf`, o Site do
Contribuinte. É JSF 1.x com RichFaces 3.3 (A4J) e não tem login. A sequência foi capturada do
Chrome real no `rpa-1` (puppeteer em `/tmp`):

1. `GET` devolve o `jsessionid` (na URL do `action` e no cookie), o `javax.faces.ViewState` e o sitekey.
2. `POST` A4J (`AJAXREQUEST=_viewRoot`, `opcoesPesquisa=CNPJ|CPF`, `ajaxSingle=…opcoesPesquisa`).
   O servidor guarda o estado da árvore. Sem esse passo, o campo do documento não existe no POST
   seguinte. Os nomes dos campos (`decTxtTipoConsulta:cnpj`, `tiposDebitosCnpj`) são lidos da
   resposta.
3. `POST` "Consultar" leva o documento **com máscara**, `tiposDebitos*=0` (todos) e `g-recaptcha-response`.
   - *"Recaptcha não validado."* → pede outro token.
   - *"Nenhum resultado com os critérios de consulta"* → nada consta (`612`).
   - Positivo → resumo `dataTable` (tipo · qtde · origem · valor), com o total no rodapé.
4. Para cada tipo: `POST` com `dataTable:N:lnkConsultaDebito` devolve a `dataTable2`, com as CDAs
   (CPF/CNPJ · IE · CDA · referência · inscrição · valor · opções · observação). Em seguida, `POST`
   "Voltar" devolve o resumo. **Nenhum desses passos pede captcha** (mesma sessão).

🔴 **A célula de observação traz uma tabela ANINHADA** ("Dados do Cartório"). Regex até
`</tr>`/`</tbody>` corta o detalhe de 18 CDAs em 1. As linhas saem por split na marca
`rich-table-row`, filtradas pelo id das células da própria tabela.

🔴 **O `strip_tags` mantém o JS inline do RichFaces** como texto: o número da CDA saía como
`function dpf(f) {…}1076821764`. O `<script>` é removido antes.

🔴 **Os `j_idNN` do JSF não são estáveis.** Em 06/12/2026 a página renumerou o gatilho da troca de
tipo (`decLblTipoConsulta:j_id89` → `j_id72`) e o botão "Consultar" (`j_id117` → `j_id100`). Com o
id fixo no código, o JSF ignorava o clique e devolvia o próprio formulário: HTTP 200, "formato não
reconhecido", um captcha comprado por tentativa e nenhum resultado (lote 1268). Desde então os dois
ids são lidos do HTML do `GET`; sem eles a consulta para antes de comprar captcha.

Tipo cujo detalhe não abre não some: entra uma linha do tipo pelo resumo (quantidade e valor), e a
mensagem declara o corte. O total continua o da origem.

## WAF

Às 10h de 2026-10-01, uma rajada de `curl` sem User-Agent de navegador levou **451 "Acesso bloqueado
temporariamente"**. Às 15h, com UA de navegador, o IPv4 da VPS passou, e o egresso ISP
(`App\Support\Egresso`, tipo `isp`) também (medido). O provider manda UA de navegador. Se o 451
voltar, a saída ISP é o plano B.

Em 06/12/2026 o 451 reapareceu uma vez (13h54, depois de uma série de retentativas do lote 1268) e
sumiu sozinho: às 14h20 o `GET` direto e o ISP voltaram com `200` e ViewState. O provider ainda não
passa pelo `Egresso`; o plano B segue só documentado.

## Desfechos medidos (2026-10-01)

| Alvo | Origem | Revenda (data) |
|---|---|---|
| `04483021000166` | 27 CDAs em 4 tipos (ICMS Autuação 1, ICMS Declarado 18, IPVA 4, Taxa Judiciária 4), R$ 162.295,66 | 27, R$ 161.379,41 (15/09) |
| `11389219000140` | 2 CDAs (Taxa Judiciária), R$ 5.554,83 | 2, R$ 5.511,41 (15/09) |
| `33560529000119` | 5 CDAs (ICMS Declarado), R$ 69.692,65 | 4, R$ 64.623,01 (24/09) |
| `11222333000181` (fictício) | nada consta | — |

Os valores sobem por atualização monetária, e a quantidade da Mega Adesivos subiu por inscrição nova.

## O que fica de fora

- **`cda` (detalhe de uma CDA):** a revenda trazia o detalhe da primeira (processo, receitas,
  natureza). Aqui `cda_detalhe` fica nulo. Seria mais um clique por CDA (`j_id232`).
- **"Dados do Cartório"** (protesto da CDA): o link existe na observação e não é seguido.

## Código e testes

`App\Services\Consultas\Providers\PgeSpDividaAtivaProvider` · `tests/Unit/Advocacia/PgeSpDividaAtivaProviderTest.php`
(15 testes, com o reCAPTCHA mockado). As fixtures reais estão em `tests/Fixtures/PgeSp/`; o negativo
é de um CNPJ fictício.

Em 06/12/2026, o timeout padrão por requisição passou a 20 s. A fonte própria faz uma execução por ciclo do lote. Em falha transitória, a pendência mantém os retestes espaçados. O CAPTCHA e as páginas de detalhe podem exigir mais de uma requisição na mesma execução.
