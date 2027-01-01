---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [provedor, evidencias, tjpa]
---

# TJPA — provas e smokes

[Visão geral](README.md) · [Contrato](certidoes.md)

Ledger append-only. Acrescentar, sem reescrever entradas anteriores: data, operação e escopo,
resultado, custo de origem/solver e limitações.

## 2026-11-03 20:36 — 🟢 EMISSÃO REAL que fecha o NÍVEL A

Autorização ampla do Felipe no mesmo dia. Alvo **nosso**: CNPJ 63112970000107, natureza
**Criminal** — escolhida de propósito, porque na Cível o alvo tem processo e na Criminal não, o
que dá os dois desfechos com um documento só e sem precisar de CPF.

| | |
|---|---|
| Resposta | `erro: 0.0`, `"Certidão emitida com sucesso"` |
| Documento | `CERTIDÃO JUDICIAL CRIMINAL NEGATIVA`, id 375418, solicitação 488144 |
| Código de controle | `202600377548` |
| Emitida / válida até | 03/11/2026 20:36:37 → 03/12/2026 (**30 dias**) |
| PDF | **304 kB, baixado automaticamente na emissão**, 1 página, com brasão e QR |
| Custo de origem | **R$ 0,00** — a gratuidade está escrita no documento (obs. c) |
| Custo de solver | 2 rodadas = USD 0,009 = **R$ 0,05** |

**O que isto fecha, e estava aberto desde o começo da frente:**

- **Nível A existe**: PDF com fé pública, na hora, sem fila e sem prazo.
- **Granularidade é ESTADUAL**: 1º e 2º graus, juizados criminais, justiça militar e execuções
  penais, todo o Estado do Pará. **Não é por comarca** — não há `ComarcaCje` a construir.
- **Ressalvas capturadas** (6 itens, §10.4 do contrato), inclusive a que mais importa: na
  criminal o "nada consta" é de **condenação com trânsito em julgado**, não de processo em curso.
- **O tipo pedido é um grupo; a origem decide o final.** Pedimos id 11 e voltou id 8 (NEGATIVA) —
  positiva × negativa se resolve no servidor.

⚠️ Duas corridas anteriores nesta mesma sessão falharam ANTES de emitir, e ensinaram o que o
módulo precisa: (1) há desafio **animado**, em que hash nenhum se repete — 13 quadros, 13 hashes,
57 a 93 kB — e exigir hash igual nunca converge; o sinal é o tamanho parar de variar; (2) depois
de uma recusa o widget **apaga o canvas** e o deixa parado em ~2 kB, o que não é "não pintou" e
sim "o desafio fechou": o desfecho certo é olhar o token e pedir rodada nova de graça.

**Gasto acumulado do dia em solver: USD 0,078 ≈ R$ 0,42.** Zero de origem.

## 2026-11-03 (noite) — 🟢 PORTÃO AUTOMATIZADO, duas corridas limpas, NENHUMA emissão

Objetivo: substituir a compra de token (que acabou no mercado) pela resolução do hCaptcha **dentro
da nossa própria aba**, e ver se o fluxo inteiro anda. Trava ativa nas duas corridas: todo POST de
emissão abortado na saída.

### Corridas

| Hora | Rodadas pagas | Desfecho | Custo |
|---|---|---|---|
| 19:41 | 2 | 🟢 token 2.236 chars → conferência | USD 0,009 |
| 19:45 | 4 | 🔴 sem token — caiu na variante adversária ("número que pertence a este grupo: 789") | USD 0,018 |
| 19:52 | 2 | 🟢 token 2.635 chars, **85 s** ponta a ponta → conferência | USD 0,009 |
| 19:58 | 2 | 🟢 token + **os dois dropdowns abriram** + "Emitir Certidão" habilitado | USD 0,009 |

Mais um diagnóstico a **R$ 0,00** (19:49), que não classificou nada e foi o que destravou tudo:
censo de 8 giros do desafio, mapa dos controles e curva de estabilidade do canvas.

### O que ficou provado

- O desafio do TJPA é **`canvas` 500×470 + coordenadas** (`CoordinatesTask`), **não** a grade 3×3
  da JUCER — reusar o módulo de lá devolve "não abriu desafio" com o desafio aberto na tela.
- **Girar o desafio é grátis** (`.refresh.button`) e a origem serve 4 enunciados, um deles
  adversário (1/8). Ler o enunciado antes de pagar evita a corrida das 19:45 inteira.
- **Custo medido pelo saldo do 2Captcha, antes e depois: USD 0,0045 por classificação
  (R$ 0,024).** Portão completo: **USD 0,009 = R$ 0,049**. Classificação que falha não é cobrada.
- Os dropdowns de Natureza e Tipo abrem pelo **rótulo interno** `.p-dropdown-label`, não pela
  borda direita — era isto que travava a sessão da tarde.
- ⚠️ **Correção de contrato:** ao PJ a origem oferece **2 naturezas** (Cível, Criminal), não as 4
  do catálogo geral; em Cível, 2 tipos.

### Limitações

- **Nível A continua em aberto**: nenhuma emissão foi feita nestas corridas, por desenho.
- O caminho existe como **rascunho de sessão**, não como código de produção: falta um módulo irmão
  de `docker/rpa/src/jucer/desafio.js` e um `TwoCaptcha::resolverCoordenadas`.
- Variância medida de 1 corrida ruim em 4; o enunciado adversário é a causa conhecida e o giro
  gratuito é a mitigação, agora implementada mas só exercitada depois do conserto.

**Total do dia em solver: USD 0,045 ≈ R$ 0,28.** Zero de origem, zero emitido.

## 2026-11-03 — tentativa de emissão PF (nível A): NÃO concluída, por falta de solver

Autorizada por Felipe, alvo **CPF do dono**, natureza Cível. **Nenhuma emissão aconteceu.**

O que funcionou, e confirma os requisitos decididos no §7 do [contrato](certidoes.md):

- Etapa 1 do PF aceita **CPF + data de nascimento** e navega para a conferência.
- Na conferência, todos os campos entraram e ficaram **válidos** (`ng-invalid: false`):
  nome completo, **nome da mãe**, nascimento e estado civil (lista medida: CASADO, SOLTEIRO,
  DIVORCIADO, UNIÃO ESTÁVEL, SEPARADO, VIÚVO, NÃO INFORMADO). Naturalidade e nacionalidade vieram
  por default, como previsto.

O que barrou, em duas frentes:

1. ⚠️ **Os dropdowns de Natureza e Tipo não abrem** com a estratégia de clique que funcionou no PJ
   (seta à direita e centro, com espera). Estão visíveis no DOM e a API já devolveu os catálogos.
   Detalhe de automação ainda não resolvido — não é recusa da origem.
2. 🔴 **Os dois solvers falharam no hCaptcha** nas últimas execuções: o 2Captcha devolveu
   repetidamente *"Workers could not solve the Captcha"* e estouro de espera, e o CapSolver
   devolveu *"We don't support this service"* **também com `HCaptchaTask`**.

### 🔴 O achado, medido tipo a tipo — e NOSSO CÓDIGO ESTÁ CERTO

Duas leituras anteriores minhas estavam erradas; esta é a medida, por teste seco de cada tipo
contra a nossa conta:

| Tipo | Resposta |
|---|---|
| `HCaptchaTask` | *"We don't support this service"* → **descontinuado no CapSolver** |
| `HCaptchaTaskProxyless` | idem |
| **`HCaptchaTurboTask`** | sem proxy: *"Missing proxy params"* → **o tipo é RECONHECIDO**; com proxy completo: *"This service is not supported: HCaptchaTurboTask"* |

### 🔴 Remedido em 03/11: NÃO HÁ O QUE HABILITAR — o hCaptcha saiu do catálogo dos DOIS

A conclusão acima (*"falta o serviço habilitado na conta, a ação é um chamado ao suporte"*) estava
**errada**. Medido no mesmo dia, nas páginas dos próprios fornecedores:

| Evidência | CapSolver | 2Captcha |
|---|---|---|
| hCaptcha na home / lista de tipos suportados | **ausente** (9 tipos, nenhum hCaptcha) | — |
| hCaptcha no índice da documentação | **ausente** (4 de reconhecimento + 9 de token) | **ausente** (41 tipos no índice da API v2) |
| Página dedicada do hCaptcha | `docs.capsolver.com/en/guide/captcha/HCaptcha/` → **404** | `2captcha.com/api-docs/hcaptcha` → **404** |
| hCaptcha na tabela de preços | sem linha | **sem linha** — 48 tipos precificados, nenhum é hCaptcha |

Não existe pacote a contratar nem chamado a abrir: **o produto saiu do catálogo**. O 2Captcha ainda
ACEITA `HCaptchaTask` na nossa conta (endpoint legado), mas sem fila de trabalhadores por trás — é
exatamente isso que produz o *"Workers could not solve the Captcha"* e o estouro de espera, que
então não são azar nosso e sim o estado do serviço.

🔴 **O `config/services.php` já dizia a verdade desde 2026-08-29** (*"o CapSolver DESCONTINUOU esse
tipo"*). O código estava certo; o doc é que errou — corrigido aqui, e o comentário do config foi
completado com a medida do 2Captcha.

### ✅ O que CONTINUA habilitado, e é o caminho

**`GridTask` do 2Captcha está vivo e precificado** (linha *Grid*, R$ 6/1000). É com ele que esta
casa já vence hCaptcha em produção, **sem comprar token nenhum**:

| Peça | Onde |
|---|---|
| recorte da grade 3×3, referência e clique com `page.mouse` | `docker/rpa/src/jucer/desafio.js` |
| laço de rodadas, teto e guarda de tela parada | `JucerLoginService::vencerCaptcha` |
| chamada ao classificador | `TwoCaptcha::classificarGrade` (`GridTask`) |

A diferença é **de onde o token nasce**: o serviço externo só olha nove ladrilhos e diz quais
clicar; quem move o mouse, fala com o `hcaptcha.com` e recebe o token é a NOSSA aba — então o
token carrega o nosso IP, o nosso UA e a nossa sessão. Comprar o token pronto entrega o IP de
quem resolveu, e foi por isso que o gov.br recusava (`ERL0033800`, medido em 2026-08-29).
O `cadastro_pf` tirou token por esse caminho em ~55 s.

Custo por desafio: ~R$ 0,006 a rodada, 2–3 rodadas típicas → **~R$ 0,012–0,018**, abaixo do que
custava o token.

### ⚠️ Consequência no TJRJ, que VENDE

`TjrjCertidoesProvider:500` compra um **token** de hCaptcha do 2Captcha
(`TwoCaptcha::resolverHCaptcha`, tipos `HCaptchaTask`/`Proxyless`) — ou seja, depende do produto
que saiu do catálogo. É risco de **disponibilidade**, não de dinheiro: sem token o provider
devolve `retry`, nada é protocolado e o custo só é somado depois que o token existe. A correção
estrutural é portar o caminho in-tab do JUCER para o CJE.

Custo: solves que falham não são cobrados; as execuções bem-sucedidas do dia somam ~R$ 0,10.

## 2026-11-03 — emissão real autorizada, alvo nosso (1 chamada)

Autorizada por Felipe. Alvo: **CNPJ da casa**, PJ, natureza Cível, tipo `idTipoCertidao 4`
(distribuição de falência e recuperação judicial). Chrome honesto com stub de `window.hcaptcha`.

| Etapa | Resultado |
|---|---|
| `GET protocolo/validar-criacao?nrDocSolicitante=…&idTipoCertidao=4` | 200 · `{"bloqueado":false,"idProtocolo":null}` |
| `POST portalcertidao/certidaoCivel` | 200 · `{"idSolicitacao":487297,"erro":1.0,"mensagem":"Processo(s) encontrado(s). A solicitação para este tipo de certidão passará por análise."}` |
| Tela seguinte | `/informacao-analise` — "Certidão não pode ser gerada automaticamente", prazo **5 dias úteis**, botão "Protocolar Solicitação" |

**Custo: R$ 0,00 de origem e R$ 0,00 de solver NA EMISSÃO** (~R$ 0,02 foram do hCaptcha da etapa 1,
que é barreira de tela). Nenhum documento gerado, nenhuma custa cobrada.

🟢 **A emissão não carrega captcha.** Cabeçalhos registrados: `content-type`, `accept`, `origin`,
`referer`, `user-agent`, `sec-ch-ua*` e um `cookie` de sessão. Nada mais.

🟢 **A origem distingue o desfecho, com mensagem textual** — ao contrário do TJPE, que devolve
`{"emitida":false}` em 17 bytes sem motivo. É o que torna o nível B viável aqui.

⚠️ Não se conclua que a casa tem processo no Pará: o tribunal não valida a razão social contra a
Receita (ela é digitada e viaja no corpo), então o casamento pode ser **nominal**, e
`F. D. D. SERVICOS LTDA` é nome genérico — mesmo risco de homonímia medido no TJRS.

Limitações: **não** prova o nível A (não saiu documento, porque o alvo caiu em "processo
encontrado"), não prova a ressalva do PDF nem a granularidade. **"Protocolar Solicitação" NÃO foi
clicado** — protocolar é ato, e a autorização era de uma emissão.

## 2026-11-02/03 — leitura e mapeamento (R$ 0,00 de origem)

Canal localizado, catálogo por GET público (4 naturezas, 10 tipos), os dois formulários campo a
campo, 33 endpoints da API, fluxo de duas telas e o portão de captcha provado em
`dadosusuario/validar-hcaptcha`. Detalhe em [certidoes.md](certidoes.md). Nenhuma emissão.

---

## Consulta processual (Consulta Unificada) — 15/11/2026

Sistema SEPARADO do portal de certidão: SPA `consulta-processual-unificada-prd.tjpa.jus.br`, API
`consilium-rest`. Todas as chamadas abaixo são **leitura pura, R$ 0 de origem** (só banda de proxy
residencial). Contrato em [processos.md](processos.md).

- **Recon F5/reCAPTCHA/Token** (Chrome honesto + residencial): página carrega (TSPD passa), o deep-link
  para `#/consulta/resultado` dispara a busca com o `Token` TOTP sem adulteração. O XHR da busca NÃO
  leva recaptcha. Confirmado contra o dump "Copy as cURL" do Brave do Felipe (residencial real): nosso
  CNPJ `63112970000107` → `200 {"qtdRegistrosTotal":0,"listaResultado":[]}`.
- **Taxa do F5 Shape**: 9 IPs residenciais IPRoyal, ~1/3 passam no 1º hit; o resto `Request Rejected`.
  ISP fixo (nó CRF) passou 1 vez e queimou o IP. ⇒ retry de IP rotativo.
- **Por documento (CNPJ)** `60746948000112` (Banco Bradesco): `200`, `qtdRegistrosTotal=198`, 1ª página
  com 10 processos, partes inline (`Promovente`/`Promovido`), `cpfcnpj` null. 1 tentativa de IP.
- **Por número** `0000152-33.2009.8.14.0304`: `200`, ficha com partes `RECLAMANTE`/`RECLAMADO`/`ADVOGADO`,
  polo `A`/`P`, classe/assunto/vara/comarca/valor da causa. 1 tentativa.
- **E2E produção (15/11, go-live)**: nó `rpa-tjpa` no ar (`/vivo` ok), rota `POST /tjpa-processos/consultar`
  SUCESSO em 1 tentativa; e pelo caminho Laravel completo (worker-1 → RpaClient → nó → TJPA) a mesma
  consulta deu `status=sucesso price=0`, card `Positiva total=2`, polo passivo `BANCO BRADESCO SA`.
- Nossos CNPJ (`63112970000107`) e o BB (`00000000000191`) por documento: BB **não** serve de alvo — o
  padrão de zeros tripa uma assinatura do F5 com mais frequência; CNPJ de dígitos variados é o normal.

## 2026-12-31 — Cível PF, revisão local da conferência

O código passou a selecionar a naturalidade declarada e verificar BRASIL na tela.
Custo R$ 0,00. Sem execução de testes ou chamada à origem. A medição de 03/11 cobre os
valores iniciais. A seleção de outra UF e o POST de emissão cível PF seguem sem prova.
