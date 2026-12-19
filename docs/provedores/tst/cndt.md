---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [provedor, cndt, tst, rpa, contrato, api]
---

# CNDT/TST — contrato (RPA próprio)

## API própria — chave opcional desde 18/10/2026

`POST /v1/consultas/cndt` exige Bearer e dados; `Idempotency-Key` é opcional. Sem ele, cada POST
inicia nova consulta, mesmo com CPF/CNPJ igual, com protocolo e cobrança próprios. GET acompanha
o protocolo existente, sem outra consulta/débito. Só o envio de identificador explícito permite
recuperar o aceite original por24 h. Sem protocolo após falha de rede, conferir histórico antes de
reenviar. Replay automático por corpo retirado após esclarecimento do Felipe nesta mesma data.
Teste HTTP simulado prova protocolos e débitos distintos; não houve chamada ao TST ou OCR.

> **Fonte canônica do desenho, do recon e das fases:**
> [`../../plataforma/rpa/cndt-tst.md`](cndt-tst.md). Este arquivo é o resumo
> operacional do que o smoke pago provou. Ledger de chamadas reais: [`smokes.md`](cndt-smokes.md).

## Auth / envelope

Não há. Origem pública, sem login, sem token, sem API B2B. O "cliente" é o contêiner `oficialdata-rpa`
dirigindo um chromium. Contrato de saída interno (desde a F4): `RpaCndtProvider` constrói o DTO
tipado `CndtResultadoV1`, serializa em `data[0]` no shape da InfoSimples (`paraProvider()`), e
`CndtFonte::mapearSucesso` reidrata o DTO e devolve `projetarBloco()`. O bloco de `resultado_dados`
é idêntico chave a chave ao mapeamento InfoSimples — troca-se o provider por baixo e nada acima
percebe.

## Fluxo medido (2026-09-01, emissão real)

1. `GET /inicio.faces` — landing. `JSESSIONID` + `INSTANCIA` (afinidade de LB) + `javax.faces.ViewState`.
2. `POST /inicio.faces` botão **"Emitir Certidão"** → forward JSF para a view `gerarCertidaoForm`.
3. `GET /api` (o `loadCaptcha()` chama sozinho) → `{tokenDesafio (192 hex), imagem[] (bytes JPEG), audio[]}`.
   Imagem medida: ~5–8 KB, captcha estilo PJe — 6 chars alfanuméricos minúsculos, fonte fina
   cinza-clara com círculos de ruído.
4. Preenche `gerarCertidaoForm:cpfCnpj` (**mascarado**), `#idCampoResposta` (resposta do OCR,
   minúscula), `#tokenDesafio`. Clica `#gerarCertidaoForm:btnEmitirCertidao` (a4j `A4J.AJAX.Submit`).
5. Servidor re-renderiza. **Sinal de sucesso: `gerarCertidaoForm:podeFazerDownload` = `'true'`.**
   **Sinal de erro: `<ul class="erros"><li>…` em `#gerarCertidaoForm:areaMensagemErro`** (ex.:
   `Código de validação inválido.` = OCR errou → recuperável, novo desafio).
6. `fazerDownload()` roda no `onstop` do a4j: se `podeFazerDownload=='true'`,
   `window.parent.location = '/emissaoCertidao?pfnc=<n>'` — **download de documento** (`Content-Disposition`).
   Capturado por **CDP `Page.setDownloadBehavior`** (o `waitForResponse().buffer()` do F1 falhava
   com *"Could not load body"* — navegação de documento não é bufferizável).

## Contrato de saída

O PDF (iText 2.1.4, ~86 KB): brasão JPEG (obj imagem) + **texto real num stream `FlateDecode`**
(obj de conteúdo). `textoDoPdf` do contêiner infla o stream e colhe os literais `(...)Tj`:

```
CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS
Nome: OPEN KNOWLEDGE BRASIL (MATRIZ E FILIAIS)
CNPJ: 19.131.243/0001-97
Certidão nº: 73869460/2026
Expedição: 01/09/2026, às 17:43:21
Validade: 28/02/2027 - 180 (cento e oitenta) dias...
... NÃO CONSTA como inadimplente no Banco Nacional de Devedores Trabalhistas.
```

Classificação (`classePeloTexto`, marcadores em `seletores.json` → `alvos.cndt.pdf`):
`COM EFEITOS DE NEGATIVA` → `POSITIVA_COM_EFEITO_NEGATIVA` (regular) · `CERTIDÃO NEGATIVA` → `NEGATIVA` ·
`CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS` → `POSITIVA`. **`null` = não classificou → `fatal`,
nunca "negativa" por omissão.**

## Contrato de saída (v1) — desde a F4 (2026-09-01)

DTO: `App\Services\Consultas\Dto\CndtResultadoV1` (`readonly`, versionado; **campo não lido é
`null`, nunca `0`**). Classe: `App\Services\Consultas\Dto\CndtClasse` (as 3, com `rotulo()`,
`regular()`, `mensagemPadrao()`). Entrada: `CndtConsultaV1` (`{documento, tipoPessoa}`).

`paraArrayV1()` — a projeção canônica da API (o `saidaDto` do manifesto):

| Campo | Tipo | Nota |
|---|---|---|
| `versao` | `"v1"` | no corpo, nunca implícita |
| `classe` | `NEGATIVA` \| `POSITIVA_COM_EFEITO_NEGATIVA` \| `POSITIVA` | |
| `regular` | `bool` | só `POSITIVA` pura é `false` |
| `conseguiu_emitir_negativa` | `bool` | só `NEGATIVA` é `true` |
| `certidao_codigo` | `?string` | o `Certidão nº` do PDF |
| `emissao_data` | `?string` | **ISO 8601** `Y-m-d` |
| `data_validade` | `?string` | **ISO 8601** `Y-m-d` (emissão + 180 dias) |
| `mensagem` | `?string` | frase legal do desfecho |
| `arquivo_comprovante` | `?string` | caminho do PDF em `storage/app` (prefixo `rpa/`) |

Manifesto comercial: `CndtFonte::manifesto()` — jurisdição `['BR']` (medida), `codigos` mapeados ao
catálogo 6xx com regra de estorno por classe, `latenciaP50=13s` (dos 3 smokes), `p95` a medir no
1º lote. Exemplo real (fixture única): `tests/Fixtures/Consultas/cndt-v1-exemplo.json`.

Borda declarada por ausência: a `CndtFonte` **não** é `FonteNaoIdempotente` — reemitir é grátis na
origem, é retry-bounded (teto de `rpa.cndt.tentativas_captcha`), sem `idempotency_key` NA ORIGEM.

## API pública `POST /v1/consultas/cndt` — ABERTA em 2026-11-10 (beta)

🔴 **Esta seção dizia "aberta em 2026-10-16" e era FALSA por 25 dias.** A decisão de abrir é de
16/10/2026 e está registrada em [`review-cndt-gate-api.md`](review-cndt-gate-api.md), mas o flip
nunca chegou ao código: `EspecificacaoCndt` seguiu com `somenteAdmin(): true`, então a rota existia
só para admin e **o cliente que lesse esta página levava 404**. Doc mentindo sobre código, do lado
caro: um integrador montaria a chamada a partir daqui e não teria como diagnosticar.

Virado em 10/11/2026 a pedido do Felipe (*"abre cndt"*), com o que sustenta a abertura conferido no
código naquele dia, não herdado deste arquivo: `CndtFonte::pronta()` = `true`, `provider()` =
`rpa_cndt` (caminho nosso), `FaixaPrecoApi::precoDe('cndt')` = R$ 0,33, `precoCobreCusto('cndt')` =
`true`, e a saúde de 14/14 emissões em 14 dias que o review mediu.

Aberta para a conta 86 (imobiliária, dossiê de compra e venda: CNDT do vendedor). Spec:
`App\Services\Api\EspecificacaoCndt`; testes `tests/Feature/Api/{CndtApi,EspecificacaoCndt}Test.php`.

- **Preço:** assinante usa a cota do plano (R$ 0 dentro dela — a CNDT é ordinária, custo de
  provedor R$ 0); sem cota ou sem plano, a **faixa própria** de `FaixaPrecoApi` — R$ 0,33 avulso,
  R$ 0,19 no Integrador (desde 08/11/2026; `api.preco_consulta` de R$ 0,30 sobrou como piso
  histórico). Custo real: ~R$ 0,015 de OCR (2Captcha) + proxy BR.
- **Entrada:** `cpf_cnpj` (o endpoint não lê `documento`); `Idempotency-Key` opcional desde18/10.
  Sem header, cada POST é novo; só header explícito permite replay. ⚠️ `finalidade` **saiu da API
  inteira em 09/11/2026** (decisão do Felipe) — este bullet pedia o campo na 1ª consulta de um CPF
  novo, e o `ExecutarConsultaController` não o lê mais. Não recolocar.
- **Histórico, substituído em18/10 — chave automática (16/10):** os exemplos executáveis Node.js e PHP/Laravel publicados por
  `ExemplosIntegracaoApi` geram e persistem UUID e dados antes do primeiro POST, usando o ID interno
  do pedido do ERP. Nenhuma pessoa cria/copia a chave. Repetir o mesmo pedido após timeout preserva
  chave/JSON; protocolo recebido passa a GET. Sem protocolo após 24 h, o exemplo para para conferir
  o histórico. Dados diferentes no mesmo pedido são recusados. Arquivos privados/persistentes por
  conta no exemplo; em múltiplos servidores, adaptar para banco com trava/unicidade. O header segue
  obrigatório nessa data; em18/10 tornou-se opcional com proteção automática no servidor.
- **Fluxo:** `202` + protocolo; polling em `GET /v1/consultas/{protocolo}`; PDF em
  `GET /v1/consultas/{protocolo}/documento` (não cobra, não expira).
- 🔴 **A resposta é o v1 acima, sem `arquivo_comprovante`, mais `validador_url` e `documento_url`.**
  O motor grava em `resultado_dados` o bloco da TELA (`status` em texto, datas `d/m/Y`,
  `arquivo_rpa`/`arquivo_path`); `EspecificacaoCndt::projetarResposta()` reidrata o DTO
  (`CndtResultadoV1::deBloco()`) e entrega o v1. Até esta data a doc publicava o v1 e o
  acompanhamento entregaria o bloco da tela — e o parâmetro publicado era `documento`, que dá `422`.
- Caminho de disco (`comprovante_arquivo`, `arquivo_path`, `arquivo_rpa`) nunca sai na API.
- **Token:** o dono marca a CNDT no token que já usa (**Editar APIs** em `/app/apis/tokens`) ou emite um
  novo com `consultas:cndt`.
- **Prova paga 2026-10-16** (lote 982, conta interna): ver [`cndt-smokes.md`](cndt-smokes.md).

## Códigos / bordas

| Situação | Container | `RpaCndtProvider` → motor |
|---|---|---|
| Emitido + classificado | `estado: SUCESSO`, `resultado.classe` | `sucesso`, `billable: true` |
| OCR recusado (`Código de validação inválido`) | `CAPTCHA_RECUSADO` (recuperável) | novo desafio; esgotou → `retry` (não cobra) |
| Sessão JSF expirada | `SESSAO_EXPIRADA` | novo desafio; esgotou → `retry` |
| PDF sem classe legível | `estado: SUCESSO`, `classe: null` | `fatal` (estorna) |
| Origem servindo reCAPTCHA v2 | `CAPTCHA_VISIVEL` | `retry` (contingência transitória; canário vigia) |
| Layout mudou | `FORMA_INESPERADA` / `SELETOR_AUSENTE` | `fatal` (defeito nosso, playbook §6.3) |
| Trava fechada | `CNDT_EMISSAO_TRAVADA` / `CREDENCIAL_RECUSADA` | `fatal` |

## Gates de ambiente

- `RPA_CNDT_PERMITIR_EMISSAO` (default `false`) — trava de ATO, no contêiner **e** no Laravel.
- `RPA_CNDT_OCR_PROVIDER` (`capsolver` | `2captcha`) — **recomendado `2captcha`** (o do TST derruba
  o CapSolver a ~25%).
- `RPA_CNDT_TENTATIVAS_CAPTCHA` (default 4).
- `CONSULTAS_CNDT_PROVIDER` (`infosimples` | `rpa_cndt`, default de código `infosimples`) — produção
  em `rpa_cndt` desde 2026-09-01; `infosimples` é o rollback sem deploy.

- 19/12/2026 — A certidão trabalhista usa a tabela de assinantes da Ficha. [Regras comerciais](../../produtos/ficha-do-imovel.md). A integração e a cobrança da API permanecem iguais.
