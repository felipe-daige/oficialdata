---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, portal-transparencia, cgu, contrato]
---

# Portal da Transparência (CGU) — contrato da integração

> **LEIA ISTO ANTES DE ABRIR A DOC DA API OU CHAMAR A ORIGEM.** Contrato do caminho **nativo**
> (`PortalTransparenciaProvider`) que substitui a revenda InfoSimples das 4 fontes de sanção da CGU
> — CEIS, CNEP, CEPIM e acordos de leniência. A origem é **pública e gratuita**: a CGU não fatura.
> Tudo aqui foi medido em 2026-09-03, custo R$ 0. **Este é o contrato canônico e o único versionado**
> — o recon de origem vive em `docs/superpowers/`, que é local à máquina (ver §8).

**Arquivos irmãos** (molde de provedor, ver [`../README.md`](../README.md)):

| Arquivo | Papel |
|---|---|
| [`catalogo.md`](portal-transparencia-catalogo.md) | Os 4 slugs, custo de provedor (R$ 0) e custo ao cliente. Serve para *localizar e precificar*, nunca para inferir contrato |
| [`smokes.md`](portal-transparencia-smokes.md) | Ledger append-only das medições reais (recon de Fase 0 + smokes) |

**Precedência em caso de divergência:** (1) o código executável (`PortalTransparenciaProvider`,
`PortalTransparenciaTradutor`, `EndpointCgu`) e seus testes; (2) este documento; (3) o recon local em
`docs/superpowers/`. Divergência entre doc e código registra-se **nos dois lados**.

---

## 1. Autenticação e transporte

| Item | Valor medido (2026-09-03) |
|---|---|
| Base URL | `https://api.portaldatransparencia.gov.br/api-de-dados` |
| Auth | header `chave-api-dados: <32 hex>` |
| Sem header **ou** chave inválida | `401` |
| Método | `GET`, resposta `application/json` |
| `cache-control` | `public, max-age=7200` (a CGU atualiza a base 1×/dia) |
| Headers de rate-limit | **NÃO expostos.** Doc oficial: **400 req/min** (06h–24h), **700 req/min** (00h–06h). Excesso → `403`/`429` |

A chave vive em `PORTAL_TRANSPARENCIA_API_KEY` (`.env` do container). Sem ela as 4 fontes nascem
`pronta() === false` no ramo nativo — nunca consulta sem credencial.

## 2. Os 4 endpoints — path e param EXATO do alvo

🔴 **O nome do parâmetro do alvo NÃO é o mesmo nos 4.** Fonte única do mapa: `EndpointCgu`.

| Fonte | Slug interno | Path (relativo a `…/api-de-dados`) | Param do alvo | Pessoa |
|---|---|---|---|---|
| CEIS | `portal-transparencia/ceis` | `ceis` | `codigoSancionado` (CPF **ou** CNPJ, só dígitos) | PF + PJ |
| CNEP | `portal-transparencia/cnep` | `cnep` | `codigoSancionado` (CPF ou CNPJ) | PF + PJ |
| CEPIM | `portal-transparencia/cepim` | `cepim` | **`cnpjSancionado`** (CNPJ, só dígitos) | PJ |
| leniência | `portal-transparencia/leniencia` | **`acordos-leniencia`** | **`cnpjSancionado`** (CNPJ) | PJ |

- **Page size fixo = 15.** `tamanhoPagina` é **ignorado** — a API sempre devolve 15 registros por
  página (medido em 3 páginas cheias no CEIS; padrão da API para os outros 3, a confirmar no smoke
  ao vivo — ver [`smokes.md`](portal-transparencia-smokes.md)).
- Paginação por `pagina=1,2,3,…`. Cada página vem cheia (15) enquanto houver acervo.
- **Página além do fim → `200` + corpo literal `[]` (2 bytes).** É o sinal de parada da varredura.
- Alvo sem registro → `200` + `[]`. Mesma resposta de "documento inexistente".

## 3. 🔴 A API NÃO valida a entrada

| Entrada | Resposta |
|---|---|
| `codigoSancionado=abc` | `200` (não `400`) |
| **sem** o parâmetro do alvo | `200` + **primeira página global do acervo inteiro** |
| param de filtro com o nome errado (`codigoSancionado` num endpoint que quer `cnpjSancionado`) | `200` + **primeira página global do acervo** |

Consequência de projeto: chamar sem documento válido ou com o param errado devolve sanções de
terceiros e renderiza **Positiva contra um alvo limpo**. Guard nosso, em duas camadas:

1. **Antes da chamada:** o documento tem de ter **11 ou 14 dígitos** (`SancaoCguConsultaV1::documentoValido()`);
   11 dígitos num endpoint CNPJ-only (CEPIM/leniência) é `fatal`, não consulta.
2. **Registro a registro, depois da chamada:** todo item devolvido tem de bater com o alvo —
   - CEIS / CNEP: `pessoa.cnpjFormatado` **ou** `pessoa.cpfFormatado`;
   - CEPIM: `pessoaJuridica.cnpjFormatado`;
   - leniência: algum `sancoes[].cnpj` (o alvo aparece **dentro** do acordo).

   Qualquer item que não bata → `fatal` 606, **estorna, nunca vira Positiva** (o filtro não aplicou
   = defeito nosso).

## 4. Shapes medidos

Array-raiz nos 4 endpoints (1 item = 1 sanção/impedimento/acordo). Datas em `dd/mm/yyyy` ou o
literal `"Sem informação"` (o tradutor converte para `yyyy-mm-dd` e omite as ausências). Exemplos
completos: `tests/Fixtures/Consultas/portal-transparencia/{ceis,cnep,cepim,leniencia}-positivo.json`.

### CEIS — `tests/Fixtures/Consultas/portal-transparencia/ceis-positivo.json` (item, aparado)

```jsonc
{
  "dataInicioSancao": "08/10/2025",
  "dataFimSancao": "08/10/2027",
  "dataPublicacaoSancao": "24/02/2026",
  "dataTransitadoJulgado": "Sem informação",
  "tipoSancao": { "descricaoResumida": "Suspensão", "descricaoPortal": "Suspensão" },
  "fonteSancao": { "nomeExibicao": "BANCO DO NORDESTE DO BRASIL S.A." },
  "fundamentacao": [
    { "codigo": "LEI 13303 - ART. 83, III - …", "descricao": "LEI 13303 - ART. 83, III - …" }
  ],
  "orgaoSancionador": { "nome": "BANCO DO NORDESTE DO BRASIL S.A.", "siglaUf": "", "poder": "Executivo", "esfera": "FEDERAL" },
  "sancionado": { "nome": "ÁGIL EIRELI", "codigoFormatado": "26.427.482/0001-54" },
  "pessoa": { "cnpjFormatado": "26.427.482/0001-54", "cpfFormatado": "", "razaoSocialReceita": "AGIL LTDA", "nome": "AGIL LTDA" },
  "numeroProcesso": "2025/115"
}
```

### CNEP — `…/cnep-positivo.json` (item, aparado)

Mesmo shape do CEIS **mais** `valorMulta` no topo:

```jsonc
{
  "dataInicioSancao": "11/03/2023",
  "dataFimSancao": "Sem informação",
  "tipoSancao": { "descricaoResumida": "Publicação extraordinária da decisão condenatória", "descricaoPortal": "Publicação extraordinária da decisão condenatória" },
  "fundamentacao": [ { "codigo": "LEI 12846 - ART. 6º, §5º, II - …", "descricao": "LEI 12846 - ART. 6º, §5º, II - …" } ],
  "orgaoSancionador": { "nome": "Controladoria-Geral da União", "siglaUf": "DF", "poder": "Executivo", "esfera": "FEDERAL" },
  "sancionado": { "nome": "VISION MIDIA E PROPAGANDA LTDA", "codigoFormatado": "10.435.582/0001-92" },
  "valorMulta": "0,00",
  "pessoa": { "cnpjFormatado": "10.435.582/0001-92", "cpfFormatado": "", "razaoSocialReceita": "VISION MIDIA E PROPAGANDA LTDA", "nome": "VISION MIDIA E PROPAGANDA LTDA" }
}
```

### CEPIM — `…/cepim-positivo.json` (item, aparado) — sem datas, sem bloco de sanção

```jsonc
{
  "motivo": "NAO APRESENTACAO DE DOCUMENTACAO COMPLEMENTAR",
  "orgaoSuperior": { "nome": "Ministério do Meio Ambiente e Mudança do Clima - Unidades com vínculo direto", "sigla": "MMA" },
  "pessoaJuridica": {
    "cpfFormatado": "",
    "cnpjFormatado": "01.002.877/0001-84",
    "nome": "INSTITUTO DE ESTUDOS SOCIO AMBIENTAIS",
    "razaoSocialReceita": "INSTITUTO DE ESTUDOS SOCIO AMBIENTAIS"
  },
  "convenio": { "codigo": "525507", "numero": "CV FNMA 019/2005", "objeto": "IMPLANTACAO DE PROCESSO DE GESTAO PARTICIPATIVA …" }
}
```

### acordos-leniencia — `…/leniencia-positivo.json` (item, aparado) — o alvo aparece **dentro de `sancoes[]`**

```jsonc
{
  "dataInicioAcordo": "09/11/2022",
  "dataFimAcordo": "01/10/2044",
  "orgaoResponsavel": "Tribunal de Justiça de Minas Gerais",
  "situacaoAcordo": "Em Execução",
  "sancoes": [
    { "razaoSocial": "NOVONOR S.A - EM RECUPERACAO JUDICIAL", "cnpj": "05144757000172", "cnpjFormatado": "05.144.757/0001-72", "nomeInformadoOrgaoResponsavel": "NOVONOR S.A - EM RECUPERACAO JUDICIAL" },
    { "razaoSocial": "OEC S.A.", "cnpj": "33950222000124", "cnpjFormatado": "33.950.222/0001-24" }
  ],
  "quantidade": 2
}
```

O `PortalTransparenciaTradutor` traduz esses shapes para o envelope `relacaoNoTopo` de
`FonteListaInfoSimples` (`['data' => [...], 'data_count' => N, '_relacao_completa' => bool]`), que os
normalizers das 4 fontes já sabem mapear — mapa alias→origem na spec §6.

## 5. Códigos e comportamento

| Situação | HTTP da CGU | `RespostaProvider` | billable | estorna |
|---|---|---|---|---|
| Veredito emitido (Negativa = `[]`; Positiva = N itens, todos batendo com o alvo) | `200` | `sucesso` / `nao_encontrado` | não (nunca cobra — origem gratuita) | não |
| Chave ausente / inválida | `401` | `retry` (nosso `613`) | não | sim |
| Rate-limit (400/min 06h–24h, 700/min 00h–06h) | `403` / `429` | `retry` `613` — 1 backoff curto | não | sim |
| Timeout, `5xx`, ou falha numa página > 1 da varredura | — | `retry` `613` — **nunca entrega lista parcial** | não | sim |
| Alvo sem 11/14 dígitos, ou 11 díg. num endpoint CNPJ-only | — | `fatal` `606` | não | sim |
| `200` + item que não bate com o alvo (o filtro não aplicou) | `200` | `fatal` `606` — **nunca vira Positiva** | não | sim |
| Varredura atingiu `max_registros` (`config('consultas.providers.portal_transparencia.max_registros')`, default 2000) | `200` | `sucesso`, `_relacao_completa=false` → "constam pelo menos N…" | não | não |

**Sem fallback.** Falha do caminho nativo vira `retry` sem cobrar — não compõe a InfoSimples (o
breaker do `ProviderObservado` tira a fonte da venda até a CGU voltar). Difere do CNJ Improbidade,
que manteve fallback por causa da certidão oficial.

## 6. Sem certidão

A API da CGU **não emite certidão** por esses endpoints — entrega JSON. O comprovante da consulta é
o **print sintético que o motor de consultas gera** (`ComprovanteArquivador::arquivarEvidenciaNadaConsta`
com a tabela de sanções + procedência URL/hash), marcado `comprovante_sintetico`. A certidão
consolidada oponível continua sendo produto à parte (`cgu/cnc-tipo1`/`tipo2` pela InfoSimples).

📄 **Desde 2026-09-05 o desfecho POSITIVO pode sair com a peça da ORIGEM** — a página de detalhe da
sanção no portal HTML (`/sancoes/consulta/{skSancao}`), impressa pelo contêiner de RPA. É o mesmo
documento que a revenda InfoSimples entregava como `site_receipt`. Ligado por
`PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL` — a chave nasce **desligada** (custa um token de AWS WAF
no CapSolver e ~25-35 s de navegador por POSITIVO) e está **LIGADA em produção desde 2026-09-05**.
Hoje vale para o **CEAF**; as outras quatro herdam com uma linha, ver §7.1 da spec.

🔴 **A busca no portal sai pelo NAVEGADOR, não por `Http::get`.** Com o MESMO cookie
`aws-waf-token`, o cliente HTTP leva `405` (a página do desafio) e o chromium leva `200` — o AWS WAF
pontua a impressão digital do cliente além do cookie. Contrato completo, incluindo os códigos do
filtro `cadastro` e a pegadinha do `colunaOrdenacao`:
[`../../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`](../../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md) §7.1.

⚠️ No NEGATIVO segue valendo o sintético: o portal não tem tela que afirme a ausência de um CPF no
CEAF (o cadastro publica o CPF mascarado, e nem busca por documento existe ali).

🔴 **As 4 fontes implementam `FonteSemComprovanteDaOrigem`** (+ `colunasComprovante()`) — é esse
contrato que faz o `ProcessarConsultaJob` montar o print. Sem ele, só o desfecho NEGATIVO saía com
documento (via o branch genérico de `nada_consta`); o POSITIVO — o mais caro e o mais citável —
ficava sem nada, porque o envelope da CGU não traz `site_receipt` como a revenda. O branch
sintético do job aceita tanto `status_consulta` (fontes raspadas) quanto `status` Positiva/Negativa
(as de lista, que herdam `FonteListaInfoSimples`).

### Procedência: `corpo` + `formato`, não `html` (corrigido 2026-09-04)

O provider emite, **por página varrida**, `url`, `metodo`, `params`, `http`, `bytes`, `sha256` e o
`corpo` cru, com `formato: 'json'`. Vale para os DOIS desfechos: na Negativa não há registro para
tabelar, então a página é a única evidência de que a pergunta foi feita.

🔴 **Não é enfeite do PDF.** O código de conferência do comprovante deriva do SHA-256 da origem
(`ComprovanteArquivador::assinaturaDaOrigem`); com a procedência vazia ele regride para
identificadores fixos (usuário, fonte, documento) e sai **igual em duas consultas do mesmo alvo no
mesmo dia** — prova "isto saiu da OficialData", nunca "este comprovante é aquela consulta". Foi o
estado do lote 565.

Duas famílias de evidência bruta dividem `RespostaProvider.paginas`, e `formato` (default `html`)
as separa:

| Origem | Chave | `formato` | Vira imagem? |
|---|---|---|---|
| raspada (CETESB, SIAM/MG) | `html` | `html` | sim, pelo `CapturarTelaOrigemJob` |
| API (esta) | `corpo` | `json` | **não** |

JSON salvo como `.html` seria arquivo mentindo sobre o próprio conteúdo, e fotografá-lo afirmaria
uma tela que nunca existiu — a blade legenda a imagem como "a tela da origem como ela aparece". A
trava está nos dois lados: o job não despacha a captura sem tela, e `CapturarTelaOrigemJob` filtra
de novo (ele é reenfileirável, e fonte de procedência mista chegaria lá).

⚠️ A chave `chave-api-dados` **nunca** entra na procedência — vai por header, e o comprovante é
documento que o cliente arquiva e encaminha a terceiro. Teste que prende: `PortalTransparenciaProviderTest`.

### Os comprovantes emitidos ANTES do fix

Entre o flip para o caminho nativo e o `a9afcfeb` saíram **5 comprovantes sem procedência**, todos
sintéticos e já entregues: `leniencia` nos lotes 556 e 565, e `ceis`/`cnep`/`cepim` no 565. O
conserto é o backfill, que re-executa a fonte sobre a linha já paga e reemite a peça:

```bash
php artisan consultas:backfill-fonte leniencia --status=SEM_PROCEDENCIA --dry-run
php artisan consultas:backfill-fonte leniencia --status=SEM_PROCEDENCIA
```

🔴 **O recorte é `comprovante_sintetico`, não "sem `origem_paginas`".** Das 42 linhas das 4 fontes
sem procedência, 37 são da REVENDA (lotes 511/516/517/547-550): lá o comprovante é o `site_receipt`
da InfoSimples, que nunca teve procedência e não está quebrado — re-executá-las seria chamada PAGA
para trocar papel que está certo. O comando ignora essas e recusa de saída qualquer fonte que emita
o documento da própria origem (certidão em PDF).

O PDF velho **não some**: `preservarComprovanteAnterior` o mantém em `comprovantes_anteriores`, e a
central o exibe como versão anterior da mesma consulta. Se a re-execução voltar sem página nenhuma,
o bloco antigo fica como está — trocar ali só mudaria a data e manteria o defeito.

## 7. Estado em produção

🟢 **NO AR desde 2026-09-04, nas 4 fontes.** `CONSULTAS_{CEIS,CNEP,CEPIM,LENIENCIA}_PROVIDER=portal_transparencia`.
Smokes reais em [`smokes.md`](portal-transparencia-smokes.md) — o CEIS trouxe **65 sanções contra as 15 que a revenda
truncava**, que é o ganho inteiro da migração.

**Dois defeitos achados no go-live** (ambos corrigidos antes de ligar):

1. `PORTAL_TRANSPARENCIA_BASE_URL` no `.env` estava sem `/api-de-dados`. O provider monta
   `{base}/{path}`, então toda chamada iria para `…gov.br/ceis` → 404 → `retry` nas 4 fontes. O
   default do `config/consultas.php` sempre esteve certo; quem mentia era o `.env`.
2. O `sucesso` declarava `billable: true` e `price` = preço de **venda** (R$ 1,00).
   `billable`/`price` são o custo do **provedor**, e `RegistroCustoProvedor` grava
   `custo_reais = price` sempre que `billable === true` — cada consulta inventaria R$ 1,00 de gasto
   em `provedor_custos` numa origem gratuita. Hoje sai `billable: false` / `price: 0.0`, igual a
   `SiamProvider`, `DataJudProvider` e `RfbDumpProvider`. O que o cliente paga vem de
   `Fonte::custoCreditos()` e não passa pelo provider.

**Defeito achado depois do go-live** (2026-09-04, corrigido): o desfecho **POSITIVO** saía **sem
comprovante nenhum**. O envelope da CGU não tem `site_receipt`, e as 4 fontes não declaravam
`FonteSemComprovanteDaOrigem` — então o branch sintético do `ProcessarConsultaJob` não disparava, e
só o "nada consta" pegava documento (pelo branch genérico de `nada_consta`). Corrigido implementando
o contrato nas 4 fontes + aceitando `status` Positiva/Negativa no gate do branch sintético. Ver §6.
Teste: `tests/Feature/Consultas/PortalTransparenciaComprovanteTest.php`.

**Rito de flip** (vale para o rollback e para qualquer mudança nessas envs): `config:cache` em
app + os 3 workers + scheduler, **e** `queue:restart` nos 3 workers — o `FonteRegistry` vive na
memória do worker, que é processo longo. Conferir dentro de um worker, nunca no app:
`php artisan tinker --execute="\$f=new App\Services\Consultas\Fontes\Advocacia\CeisFonte; echo \$f->provider();"`.

**Rollback:** `CONSULTAS_{fonte}_PROVIDER=infosimples` + o mesmo rito. Reversível sem deploy, por fonte.

### Leitura do resultado na tela (2026-09-04)

A CGU escreve em CAIXA ALTA e sem acento — o cadastro nasceu em terminal de largura fixa. A
normalização roda na **LEITURA** (`ResultadoDetalhePresenter`), nunca na gravação: o
`resultado_dados` guarda o que a origem disse, e consulta JÁ PAGA se conserta sozinha sem regravar
registro comprado. Mesma decisão do `grau_parentesco`.

| Campo | Tratamento | Onde |
|---|---|---|
| nome, razão social, órgão | Title Case, preposição minúscula no meio, `S.A.`/`LTDA`/`EIRELI` e UF preservados, acento por dicionário medido | `App\Support\TextoOficial::nomeProprio()` |
| `motivo` (CEPIM) | tabela dos **21 valores medidos** em 600 registros — devolve o que o campo de 45 caracteres cortou (`FIS.` → física, `C/PROG TRAB` → com o programa de trabalho) | `App\Support\Consultas\MotivoCepim` |
| `convenio_objeto`, `fundamentacao_legal` | **grafia intocada**, só espaço colapsado | `TextoOficial::transcricao()` |
| datas | `DataBr::formatar()` — ISO no banco, `dd/mm/aaaa` na tela | presenter |

🔴 **Três regras que não se afrouxam:**

1. `TextoOficial` só age em texto **sem nenhuma minúscula**. Campo que já vem bem escrito (o
   `orgaoSuperior` da CGU vem) passa intacto, e a função é idempotente — é o que a torna segura num
   mapa de rótulos compartilhado por dezenas de fontes.
2. **Acento só por dicionário medido.** `uniao` → União porque "união" tem uma grafia só.
   `MAZAGAO`, `CAMAIPI` e `PIQUIAZAL` ficam como vieram: são nomes próprios, e chutar acento neles
   é inventar dado num produto de compliance.
3. **Texto longo não se reescreve.** As quebras (`RELEVAN-TES`, `210FAMILIAS`, `PANCADADO CAMAIPI`)
   são truncamento do cadastro de origem, sem original recuperável — reescrevê-las seria
   editorializar o que um órgão federal publicou.

Motivo ou palavra fora das tabelas passa **intacto**, nunca inventado: quem o vê cru está vendo o
que a CGU mandou, e o caminho de melhorá-lo é medir de novo e acrescentar a linha.

⚠️ Achado no caminho: o `SancaoCguV1` normaliza data para ISO ao persistir (certo no banco), mas a
tela mostrava `2025-10-08` — regressão contra a revenda, que gravava `08/10/2025`. `DataBr::formatar()`
já existia e não estava ligado no loop de registros; agora está, e vale para toda fonte.

### Sem medição (não bloqueiam)

- **Page size real de CNEP / CEPIM / leniência** — os 3 couberam numa página só (10, 2 e 3
  registros). Só o CEIS provou paginação de verdade. O provider deriva o tamanho da página 1, então
  não depende do 15 fixo da doc da CGU.
- **`403` vs `429`** — nenhum smoke estourou o rate-limit; tratados igual (`retry` + 1 backoff).
- **Negativo ao vivo pelo caminho nativo** — o `[]` da página 1 foi medido no recon manual, não pelo
  `portal-transparencia:smoke`.

### Achados da revisão de 2026-09-04 (não bloqueiam o flip)

- **`_relacao_completa` é campo morto.** `PortalTransparenciaProvider` emite e `PortalTransparenciaTradutor`
  tipa, mas **nenhuma `Fonte` lê**: quem decide truncamento é `FonteListaInfoSimples::mapearRelacaoTopo()`,
  re-derivando de `data_count >= tetoRegistrosOrigem()`. Os dois concordam só porque leem a mesma
  `portal_transparencia.max_registros` — duas fontes de verdade para o mesmo fato. Ou a Fonte passa a
  ler o campo, ou ele sai do envelope.
- **O teto corta registros de uma página que já era a última.** No `PortalTransparenciaProvider`, o
  `count($itens) >= $teto` é avaliado **antes** do `$qtd < $tamanhoPagina`: uma página final que
  ultrapasse o teto é fatiada e a relação se declara "constam pelo menos N" com o conjunto inteiro na
  mão. Dormente — pior caso medido < 50 contra teto 2000.
- **`provider()`, `pronta()`, `tetoRegistrosOrigem()` e `maxRegistros()` estão 4×** (uma cópia por
  fonte), e `mapearRelacaoTopo()` é byte-idêntico em `CepimFonte` e `LenienciaFonte` — quase igual ao
  de `Concerns\RelacaoSancaoCgu`, que difere só pelo fallback `?? $raw['nome']`. Cabe num
  `Concerns\ProviderPortalTransparencia`.
- **Mensagem imprecisa para PF em fonte PJ-only.** CPF válido no CEPIM/leniência sai como "o alvo veio
  sem CPF/CNPJ válido para esta fonte" — o documento é válido, a fonte é que não aceita PF.
  `aceitaPessoa()` barra antes, então é só texto.
- ~~**Procedência vazia nas 4 fontes.**~~ ✅ **CORRIGIDO em 2026-09-04** — ver §6. O provider não
  emitia `paginas`, então os comprovantes saíam sem URL, hash nem captura (`origem_paginas: 0` no
  lote 565) e o código de conferência deixava de se amarrar à consulta.
- **`CeafFonte` é a 5ª da família e ficou fora da migração.** Segue na revenda InfoSimples (sem
  `provider()`), onde o `site_receipt` cobre o documento — por isso não está quebrada hoje. Ganhou
  `FonteSemComprovanteDaOrigem` + `colunasComprovante()` como rede de segurança para o dia em que o
  `site_receipt` faltar ou a chave virar `portal_transparencia`.

## 8. Referências

- 🔴 **Este README é o contrato canônico e o único versionado.** `docs/superpowers/` cai no `/docs/*`
  do `.gitignore` (sem negação) e **não sai desta máquina** — não referenciar de docblock nem tratar
  como fonte. Local, para quem estiver no host: recon em
  `docs/superpowers/specs/2026-09-03-portal-transparencia-nativo-design.md`, plano em
  `docs/superpowers/plans/2026-09-03-portal-transparencia-nativo.md`.
- Catálogo e preço: [`catalogo.md`](portal-transparencia-catalogo.md) · Ledger de smokes: [`smokes.md`](portal-transparencia-smokes.md)
- Camada de consultas (contrato do lado OficialData, não muda por provedor): [`../../plataforma/camada-consultas/README.md`](../../plataforma/camada-consultas/README.md)


## Respostas desconhecidas e credencial — 16/10/2026

- [x] JSON objeto (`{}` inclusive, ou objeto com chave numérica) não é lista JSON e não pode provar ausência nem fim de paginação. Se aparecer depois de página positiva, a relação inteira é descartada como `retry`; `[]` explícito continua a resposta vazia válida. A falha foi reproduzida por teste, sem evidência desses payloads em produção. Aplica-se às cinco fontes atuais do mesmo executor: CEIS/CNEP/CEPIM/leniência/CEAF. As referências históricas às quatro primeiras não excluem CEAF (`EndpointCgu::CEAF`).

Prova gratuita direta às13:44:54 UTC de16/10: GET CEIS página1 com o controle empresarial público já documentado no ledger; HTTP200, array JSON real com15 itens. Sem paginação, comprovante/RPA ou alteração do estado comercial. Comprova aceitação da credencial nesse endpoint nessa leitura, sem nova prova CEAF/CNEP/CEPIM/leniência. Resposta bruta e documentos não publicados.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta.

Log16/10/2026: contrato defensivo e prova gratuita limitada ao CEIS; ledger atualizado no mesmo commit.


## Canários de credencial e contrato por endpoint — 16/10/2026

- [x] Cinco alvos independentes derivados de `EndpointCgu`: CEIS/CNEP/CEPIM/leniência/CEAF. GET de página1 global, sem parâmetro CPF/CNPJ ou alvo individual; confere array JSON real não vazio e campos/tipos reconhecidos de todos os itens, incluindo blocos de pessoa/sanção específicos de cada família. Usa dados públicos em memória somente para verificar estrutura, sem persistir nomes/documentos ou produzir comprovante. Lista global vazia não prova o schema e gera `CONTRATO_ALTERADO`; isto não muda o contrato válido `[]` da consulta por alvo. Prova direta pelo comando com `--sem-aviso` em16/10 14:16:23–14:16:24 UTC: cinco HTTP200/VIVO. Não mede paginação completa, filtragem ou vigência material de cada sanção.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`.

Log16/10/2026: cinco endpoints próprios incluídos no monitor periódico compartilhado; rotação manual e consulta integral continuam com seus limites.
