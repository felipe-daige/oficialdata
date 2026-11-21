---
status: concluido
atualizado: 2026-11-10
owner: OficialData
tags: [provedor, sefaz-ms, cnd-estadual, caminho-proprio, contrato]
---

# CND estadual de MS — Certidão Tributária no PNDFIS público

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=MS` sai pela InfoSimples (`sefaz/ms/certidao-debitos`, ~R$ 0,24).
O PNDFIS é **público, sem login, com captcha de IMAGEM próprio** — nada de reCAPTCHA de terceiro.
Contrato medido em 30/10/2026 por `GET` público e leitura do JavaScript da página: R$ 0, sem emissão.

🔴 **ABERTA em 10/11/2026** (decisão do Felipe: abrir a API a todas as fontes, com smoke antes). O ato
real saiu: certidão **210059/2026**, **negativa**, validade 06/12/2026, PDF de 119.843 bytes, **R$ 0,00
de origem**, no CNPJ da casa. ⚠️ A origem devolveu `reemissao_vigente: true` e a **data de emissão veio
07/10/2026**, não a de hoje: o PNDFIS REEMITE a certidão vigente em vez de abrir uma nova. Não é cache
nosso, e quem lê a data não deve tratá-la como falha. O gate `cnd_estadual_direta_ms` está descomentado
em `advocacia.fontes_publicas_liberadas`, então MS saiu da InfoSimples **na tela e na API**, e
`POST /v1/consultas/cnd-estadual-ms` responde a cliente. Ledger: [smokes](smokes.md).

✅ **Homologado no desfecho NEGATIVO em 30/10/2026**, com o ato disparado pelo próprio Felipe (o
comando foi bloqueado para o agente por envolver gasto de OCR): certidão 210059/2026, **8,83 s**,
R$ 0 de certidão e **R$ 0,0150** de OCR, 1 tentativa de captcha. Ledger: [smokes](smokes.md).
⚠️ Positiva, restritivo e o caminho da emissão NOVA (`chave`) seguem por medir.

## Contrato medido (30/10/2026)

São **quatro passos**, e o terceiro é o que emite:

| Passo | Chamada | Custo | Observação |
|---|---|---|---|
| 1. Sessão | `GET /pndfis/Home/Emissao` | R$ 0 | cookie de sessão; a imagem do captcha é servida em `/pndfis/Captcha/Show` (PNG 140×40; `?t=<ms>` troca o desafio) |
| 2. Validação | `POST /pndfis/Home/Validar` | OCR | **não emite**: confere o captcha e responde se já existe certidão válida |
| 3. Emissão | `POST /pndfis/Home/Emissao` com `chave` | R$ 0 | **É A EMISSÃO** (ou a reemissão da vigente) |
| 4. Download | `GET /pndfis/Home/Imprimir?chave=…&solicitacao=…` | R$ 0 | o PDF |

### Passo 2 — `Validar`

Campos (grafia exata): `tipoIdentificacao` (`IE` \| `CPF` \| `CNPJ`), `numeroIdentificacao`
**mascarado** (`99.999.999-9`, `999.999.999-99`, `99.999.999/9999-99`) e `CaptchaNumero` — que,
apesar do nome, leva o **TEXTO** lido da imagem, em minúsculas.

Resposta JSON: `{status, possuiCertidao, chave, chavep, mensagem}`.

🔴 **`possuiCertidao` é dedup DA ORIGEM, e nós obedecemos.** Quando o contribuinte já tem certidão
dentro da validade, o portal oferece duas saídas — `chavep` reemite **a que existe**, `chave` gera
**uma nova**. O padrão aqui é `chavep`: gerar documento novo havendo um válido é ato à toa, e
contraria a invariante de que dedup decide ANTES de repetir. Reversível por
`consultas.providers.sefaz_ms.reemitir_vigente` para quem precisar de documento novo de propósito.

### Passo 3 e 4

`POST /pndfis/Home/Emissao` com `{chave}` → `{status, solicitacao}`; depois
`GET /pndfis/Home/Imprimir?chave=…&solicitacao=…`, que no navegador abre numa janela popup.
Medido03/11,16h39: Imprimir302→`/pndfis/Home/Impressao` sem query, mesmo host/sessão;
GETImpressao200 entregaPDF. Não tratar esse redirect nativo como necessidade de reemitir.

## O captcha

Imagem própria, PNG 140×40, texto em minúsculas, sem terceiro no meio. Resolvido por **OCR
comprado** (`TwoCaptcha::resolverImagem`, `case: false`), ~R$ 0,01–0,02 por tentativa, com até
`consultas.providers.sefaz_ms.tentativas_captcha` tentativas. O `price` da resposta leva o que FOI
gasto — nunca o preço de venda —, e captcha não resolvido é falha NOSSA: `retry`, sem veredito e sem
cobrar o cliente.

🔴 **Correção da spec:** [`caminho-proprio.md`](../sefaz-estaduais/caminho-proprio.md) dizia que o
captcha de MS "resolve com OCR local, sem terceiro". **Não resolve**: não há `tesseract` na imagem
do app (conferido em 30/10/2026), e pôr um binário novo lá é rebuild de imagem — o que o CLAUDE.md
trata como risco de derrubar produção. O caminho real é o OCR comprado, que já existe e já é usado
pelo CADIN-SP. Se algum dia o OCR local entrar, a troca é de uma linha no provider.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | PDF no passo 4 | veredito lido do PDF; ilegível → `INDETERMINADO`, documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_ms.restrita_regex` sobre a `mensagem` do JSON | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito** |
| Repetir | captcha recusado (tenta de novo), mensagem não reconhecida, janela sem arquivo | `retry` |

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazMsPndfisProvider`](../../../app/Services/Consultas/Providers/SefazMsPndfisProvider.php) (`sefaz_ms_pndfis`) |
| Fonte | [`CndEstadualDiretaMsFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMsFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=MS` + `pronta()` |
| Gate | `cnd_estadual_direta_ms` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_ms` (base, tentativas, custo do captcha, `reemitir_vigente`, `restrita_regex`) |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaMsTest.php` (16 casos, sem rede e sem OCR real; 3 deles contra o texto da certidão real) |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## O documento, medido (certidão 210059/2026)

🔴 **Nenhum dos rótulos da família existe em MS.** O primeiro ato voltou `sucesso` com `situacao` e
nada mais, porque os três rótulos escritos sem o documento eram todos errados:

| Campo | O que o documento diz | Como se lê |
|---|---|---|
| Número | `CERTIDÃO NEGATIVA DE DÉBITOS NÚM:210059/2026` | vem **no título**, rótulo `NÚM:` grudado |
| Situação | `CERTIDÃO NEGATIVA DE DÉBITOS` | `NEGATIVA` / `POSITIVA` / `POSITIVA COM EFEITO DE NEGATIVA` |
| Emissão | `Certidão emitida às 18:17:00 horas do dia 07/10/2026 (hora e data - MS).` | nem "Emitida em" nem "Data de emissão" |
| Validade | `Certidão válida até sessenta dias a contar da data de sua expedição.` | **prazo POR EXTENSO**, somado à emissão |
| Razão social | não existe | o documento traz só o CNPJ/CPF |

`prazoEmDias()` tenta dígito primeiro e cai num mapa de palavras (quinze/trinta/sessenta/noventa/
cento e vinte). Palavra fora do mapa devolve **validade vazia, nunca chutada** — data de validade
errada em certidão é pior que data ausente.

`numeroDaCertidao()` exige rótulo explícito com separador: uma versão frouxa chegou a ler `EGATIVA`
do título "CERTIDÃO NEGATIVA" e servir isso como número do documento.

O texto sai legível por `pdftotext` (`TextoPdf::melhorEsforco`). `camposDoTexto()` é separado do PDF
para ser testável no `app-test`, que não tem poppler — fixture `tests/Fixtures/SefazMs/negativa-real.txt`.

🔴 **A reemissão devolve documento com a data ORIGINAL.** A certidão do ato de 30/10 foi expedida em
07/10 — 23 dias antes — porque `possuiCertidao` apontou uma vigente e nós usamos `chavep`. É o
comportamento desejado (não gerar ato à toa), mas quem exige "certidão emitida nos últimos N dias"
recebe data antiga. A data real vai no `bloco` (`emissao_data`, `data_validade`); gerar sempre nova é
`consultas.providers.sefaz_ms.reemitir_vigente = false`.

## Log

- 2026-10-30 — Contrato dos 4 passos medido por GET público e leitura do JS (R$ 0, sem emissão).
  Achados: o `Validar` é gratuito e separa captcha de emissão; `possuiCertidao` + `chavep` permitem
  REEMITIR a certidão vigente em vez de gerar outra; o captcha é PNG 140×40 próprio e exige OCR
  comprado (a spec dizia OCR local — não há tesseract na imagem). Código escrito com gate FECHADO;
  ato autorizado pelo dono e bloqueado pelo classificador do agente por envolver gasto.
- 2026-10-30 — **Ato real**, disparado pelo Felipe: NEGATIVA em 8,83 s, R$ 0,0150 de OCR, certidão
  210059/2026. O ato derrubou os três rótulos de PDF que eu havia suposto (número no título sob
  `NÚM:`, emissão em "às HH:MM:SS horas do dia DD/MM/AAAA", prazo POR EXTENSO) e comprovou que
  `chavep` devolve a certidão vigente com a data original. Tempo em `consultas.tempos_fontes`; gate
  segue FECHADO, por decisão de virar todas as CND estaduais de uma vez.


## API e diagnóstico —03/11/2026

`SEFAZ_MS_OCR_API` seleciona `2captcha` (padrão) ou `capsolver` somente no canal API.
A implementação reutiliza o cliente `CapSolver::resolverImagem`, enviando só imagem/case
como `ImageToTextTask`, sem cascata. Uma tarefa por intenção API, uma validação e nenhum
reenvio de emissão. Configuração inválida/chave ausente: retry antes da rede; formulário
HTTP de falha: não buscar imagem nem gastar OCR. Gate comercial continua independente.

Trilha por operação `cnd_estadual_etapa`: `FORMULARIO`, `IMAGEM_CAPTCHA`, `OCR`, `VALIDACAO`,
`EMISSAO`, `PDF`, `CONFERENCIA_PDF`; códigos fechados de resultado, HTTP e decorrido_ms.
Não registra documento do alvo, captcha/resposta OCR, cookies, URL, chave ou solicitação.
UUID muda ao reutilizar o provider, permitindo correlacionar a etapa sem misturar pedidos.

Ato privado03/11,00:31, explicitamente autorizado: OCR retornou texto; `Home/Validar`
HTTP200/JSON recusou captcha em621ms desde início do provider. Zero `Home/Emissao` POST,
zeroPDF; conta comum privada estornada e nenhuma repetição. Custo individual CapSolver
não informado, origemR$0. Não tratar a leitura do solver como captcha aceito pela origem.

GET posterior do formulário confirmou AJAX `tipoIdentificacao`, `numeroIdentificacao`,
`CaptchaNumero`, rotaValidar e dedup vigente/chavep; não foi enviado novo POST. Causa da
recusa aberta, sem atribuí-la a OCR, horário ou sessão sem nova evidência. O fluxo de API
continua não homologado funcionalmente em MS, apesar da regressão local aprovada.


## Limites do diagnóstico e captura privada —03/11,03h

O ato00:31 não guardou imagem/OCR, apenas a recusa e tempos. O conjunto imagem/resposta
existente é do ato22:37 anterior, cujo resultado de validação não foi preservado. Não
concluir OCR errado/correto, expiração ou cookie perdido cruzando as duas intenções.
Uma nova sondaGET comprovou dois cookies conservados em354ms, sem trocar desafio depois
nem validar; não reconstrói a sessão antiga. TTL e regra interna do servidor não medidos.

`SefazMsPndfisProvider` aceita Closure opcional `evidenciaCaptcha` apenas para piloto
privado. Eventos IMAGEM/OCR/ANTES_VALIDACAO/VALIDACAO capturam o par correto e tempos;
CookieJar é comparado com HMAC efêmero apenas em memória, exportando booleanos, nunca
cookie/header/hash de sessão. Eventos não entram no resultado do alvo nem logs usuais.
Salvar imagem e OCR somente em diretório privado0700/arquivos0600; não registrar chaves,
JSON completo da validação ou URL com sessão. O padrão de produção não instala observador.
Essa é a correção sustentada pela lacuna medida, não uma mudança especulativa do solver.
Nenhuma tarefa, validação ou emissão MS nesta rodada.


## Atualização03/11,03:47 — validação aceita e lacuna no download

Captura pareada efetivamente exercitada: imagem/OCR/continuidade de sessão e validação
`status=ok`, sem recusa. EmissaoJSONok, Imprimir302 com redirects bloqueados pelo piloto,
sem destino preservado/PDF. Não inferir expiração nem falha deOCR. O observador opcional
agora registra DOWNLOAD sanitizado para evitar repetir essa lacuna; não muda transporte,
padrão do solver ou gates. Consulta nova não foi repetida. Detalhes/retomada no [ledger](smokes.md).

## Recuperação da tentativa03:47 — auditoria15:21

Não há sessão persistida ou processo ativo daquela tentativa. O piloto reteve cookies e
identificadores somente em RAM e não arquivou Location. Resultado/ledger preservam HTTP302,
mas não permitem consultar a cadeia de redirects. Não substituir o jar nem reenviar Emissao
para alegar recuperação. Destino/documento/autenticação/erro ficam indeterminados; causa
comprovada da impossibilidade é a lacuna de checkpoint, não expiração ou recusa do portal.
Nenhuma nova requisição externa. Custo individual CapSolver MS: desconhecido, sem estimativa
substituindo conciliação real. Evidência privada e condição de retomada no ledger do órgão.

## Checkpoint opt-in e retomada exclusiva —03/11,16h

Implementação:[CheckpointDownload](../../../app/Services/Consultas/SefazMs/CheckpointDownload.php).
Preparar diretório privado persistente0700, intenção estável e responsável no piloto confiável;
injetar o objeto no provider. Não receber caminho/vínculo do cliente nem reutilizar intenção
para outro pedido. A chave de cifra é a APP_KEY do ambiente: preservá-la para recuperar os
arquivos; o formato usa cifra autenticada/versão/vínculo conferidos, não cookie em claro.
Diretório com symlink/permissão aberta, arquivo adulterado e trava concorrente falham fechados.
Não copiar perfil Chrome nem usar esta classe como importador da sessão antiga.

Estados persistidos: `RESERVADA` antes da rede; `EMISSAO_INICIADA` com CookieJar/chave escolhida
antes do POST; `DOWNLOAD_PRONTO` somente após JSONok com solicitação; `DOWNLOAD_INICIADO` antes
do GET; `CONCLUIDO` com original cifrado. Crash antes de confirmação impede recuperação e
nova consulta. Crash durante GET permite somente download da mesma intenção. HTTP307/308 não
reenvia POST; não há OCR em cascata, auto-retry ou renovação de sessão. Um OCR por intenção
quando checkpoint presente; configuração padrão sem checkpoint preservada.

`recuperarDownload()` não chama formulário/Validar/Emissao. Cookies de sessão com `Discard`
também são conservados e restaurados; captura de cada resposta guarda HTTP/Location/cookies
apenas no arquivo cifrado. Só HTTPS/host exato/rotasImprimir eImpressao, sem userinfo/porta/fragmento,
até quatro GETs por chamada, com detecção de loop. Destino fora desse contrato precisa de
diagnóstico antes de ser autorizado. PDF exige HTTP2xx/assinatura `%PDF-`, até5MiB;
conteúdoAPI continua sujeito ao conferidor já existente. Replay concluído usa bytes locais.
Nenhum campo secreto integra `RespostaProvider`, diagnóstico usual ou mensagem de falha.

Não é endpoint público de recuperação ou abertura de gate. A atualização16h39–16h47 integrou
checkpoint automático ao jobAPI e recuperação interna explícita ao mesmo protocolo. O redirect
novo foi provado comPDF; a tentativa03:47 continua sem solicitação/chave/sessão inventadas.

## Integração API e recuperação comprovadas —03/11,16h47

O job fornece `pedido_id` UUIDv5 estável e `responsavel_api_id` confiável; o provider monta
[CheckpointApi](../../../app/Services/Consultas/SefazMs/CheckpointApi.php) antes de chamar
formulário/OCR. Diretório padrão `storage/app/private/cnd-estadual-ms-checkpoints`, nunca vindo
da requisição do cliente. A reserva externaIntencaoCndEstadual continua impedindo reexecução
normal do job. Nenhum gate/contrato de preço/cota ou fallback foi alterado.

[RecuperarDocumentoApi](../../../app/Services/Consultas/SefazMs/RecuperarDocumentoApi.php) é
ação interna explícita com protocolo e responsável: confere origemAPI/lote concluído/uma fonte/
um alvo, deriva o mesmoUUID, restaura somente o download e reconcilia original via arquivador
e persistência existentes. Limpa apenas o erro dessa fonte. Não reabre o job emissor, não cria
outro protocolo nem lança débito/estorno. Replay usa arquivo/checkpoint locais; PDFilegível ou
identidade divergente não vira entrega. Download/status continuam autenticados e isolados.

Piloto real: intenção nova9900000000001, própria63.112.970/0001-07, umCapSolverImageToTextTask,
uma validação e umPOSTEmissaoJSONok. Guarda capturou302→Impressao antes de interromper;
contrato ajustado a esse destino medido. Recuperação posterior fez umGETImpressao, sem novo
OCR/POST;119843bytes,controle210059/2026,07/10/2026→06/12/2026,identidade conferida.
SHA256`741aace12a10853374654f520031adb49b961e0a5c831d0b8ada9de4ea7411e1`.
Original vigente reentregue, sem data nova por inferência.

Mesma API privada viaKernelHTTP/fila database/worker realCLI:200/Negativa/datasISO, original
arquivado e download200/hash idêntico; outra conta404, replay sem rede e ledger intocado.
O estorno da falha inicial foi preservado; GETinforma preço líquido conforme regra já existente.
Banco/saldo fictícios isolados, tokens revogados; não é admissão pública/escala ou HTTPSexterno
de um integrador. Gate fechado, workerAPI público preservado. OCRindividual não informado;
sentinela0 apenas no piloto, sem alegar custo real zero. Provas e pendências no[ledger](smokes.md).
