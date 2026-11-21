---
status: concluido
atualizado: 2026-11-20
owner: OficialData
tags: [plataforma, rpa, cndt, tst, automacao, captcha]
---

# CNDT própria (TST) — SDD sobre `cndt-certidao.tst.jus.br`

> 🔴 **2026-09-05 — DEIXOU DE SER RPA. A origem virou API JSON stateless e o navegador saiu do
> caminho.** O TST publicou a modernização do portal em 2026-09-04 e a fonte quebrou em produção
> (`FORMA_INESPERADA`; descoberta pelo lote #568 de um cliente — §4.5). A emissão agora são duas
> chamadas HTTP em `app/Services/Consultas/Cndt/CndtOrigem.php`, o veredito sai do PDF em
> `CndtPdf`, e `docker/rpa/src/cndt/` + as 4 rotas `/cndt/*` foram REMOVIDOS. O título diz "SDD do
> RPA" no histórico porque foi assim que nasceu; o contrato vivo é o da §4, e o morto está na §4.4.
>
> Junto veio um **bug de veredito**: a grafia da classe "com efeito de negativa" estava errada no
> contrato e teria acusado alvo REGULAR de "consta" — §4.2.
>
> **F1–F5 ENTREGUES. ATIVA EM PRODUÇÃO desde 2026-09-01.** `CONSULTAS_CNDT_PROVIDER=rpa_cndt`, OCR
> por 2Captcha, emissão própria ligada e fallback InfoSimples preservado por toggle. F1–F2 provadas
> por canário e smoke real; F3 é o flip staged; F4 deu à fonte o contrato tipado e o manifesto
> comercial; F5 implementou `FonteCodigoNoPdf` (número da certidão + endereço de conferência do
> TST). O contrato medido da origem continua na §4.
>
> 🔴 **2026-09-06 — A SAÍDA PASSOU A SER PELO PROXY BR, e isto inverte o que a §11 dizia.** No
> corte da VPS (Alemanha → São Paulo) a origem parou de responder: **5/5 timeouts** para
> `cndt-certidao.tst.jus.br` a partir do datacenter novo, e `403` nos demais hosts do TST — do IP
> alemão o mesmo `curl` dava `200`. Pelo proxy residencial, `200` em 2,3 s. O bloqueio é do IP/ASN
> de saída, não do país nem da rota (o `ping` já falhava dos dois lados; o TST bloqueia ICMP).
> Ligado por `RPA_CNDT_VIA_PROXY_RESIDENCIAL=true`; a montagem da URL virou peça única em
> `App\Support\ProxyResidencial`, compartilhada com o PJe. O registro de 2026-09-01 abaixo
> ("egress direto, proxy BR não é necessário") valia para o IP antigo e **não vale mais** — a
> medição é do par origem×IP, nunca da fonte sozinha.
>
> **Consome:** [`README.md`](../../plataforma/rpa/README.md) (fundação, invariantes) · [`playbook-rpa-novo.md`](../../plataforma/rpa/playbook-rpa-novo.md)
> (método) · [`contrato-fonte-comercial.md`](../../plataforma/rpa/contrato-fonte-comercial.md) (Fase 9).
> **Alimenta:** a fonte `cndt` do motor de consultas — [`../camada-consultas/README.md`](../../plataforma/camada-consultas/README.md).
>
> Residual (pendências menores, §5): fixtures `pdf-positiva-efeito` / `pdf-positiva` (exigem CNPJ
> com débito trabalhista) e `latenciaP95Segundos` do manifesto (medir no 1º lote real — hoje
> `RPA_CNDT_LATENCIA_P95_S`, preenche sem deploy).
>
> **2026-09-03 — otimização de processamento + preparação para venda por API (§12).** Lane de
> concorrência própria da CNDT no contêiner (deixa de serializar contra ONR/TJMG), disjuntor
> próprio `CndtDisponibilidade` **sem fallback automático para a revenda** (custo dispara no pico),
> e o contrato de API fechado (`teto_hora`/`timeout_maximo_s` declarados). **Endpoint NÃO ligado**
> — `integravel()` segue `false`, é passo do Felipe com cliente integrado. Sem commit; exige
> rebuild do contêiner.

## 1. Contexto — por que existe

A fonte `cndt` (Certidão Negativa de Débitos Trabalhistas) era **InfoSimples revendida** até a F3:
`App\Services\Consultas\Fontes\CndtFonte` estende `FonteCertidaoInfoSimples`, slug
`tribunal/tst/cndt`, ~R$ 0,24 de repasse, 99,8 % de sucesso no diagnóstico. É commodity com
intermediário — o padrão que a [`contrato-fonte-comercial.md`](../../plataforma/rpa/contrato-fonte-comercial.md) aponta
como sem margem e sem doc de produto. Desde 2026-09-01 o caminho ativo é `rpa_cndt`; a InfoSimples
permanece fallback reversível por `CONSULTAS_CNDT_PROVIDER`.

O objetivo é uma **integração própria** contra a origem oficial (`cndt-certidao.tst.jus.br`), no
mesmo molde dos RPAs que já rodam no container `oficialdata-rpa` (ONR/PNB, TJMG/RUPE, JUCER):
margem própria, contrato de saída sob nosso controle, e a origem sem intermediário.

A emissão de CNDT é **gratuita na origem, pública e sem login** (Lei 12.440/2011 + Ato CGJT nº 1, de
21/01/2022; validade de 180 dias). Logo o RPA aqui **não economiza emolumento** — economiza o
repasse do intermediário. A barreira é o captcha.

### Decisões do Felipe (2026-09-01)

| # | Decisão | Consequência de desenho |
|---|---|---|
| 1 | **Troca staged.** InfoSimples continua servindo `cndt` até o RPA próprio estar pronto e provado. Só então o default vira o RPA. | `CndtFonte::provider()` passa a ler `config('consultas.cndt_provider')` (`infosimples` default → `rpa_cndt`), toggle reversível sem deploy. |
| 2 | **Uma chave/Fonte só.** O RPA atende TODOS os consumidores de `cndt` — escada fiscal do contador **e** uso à la carte da advocacia. | Não há Fonte irmã. `chave`, contrato de saída (`mapearSucesso`) e presenters ficam intactos; troca o provider por baixo e nada acima percebe (a regra da camada RPA). |
| 3 | **SDD + viabilidade + testes primeiro**, antes de mexer na stack. | Esta sessão entrega só este `.md` + índices. Container/provider/config/seletores são fase de build, começando pela captura de fixtures. |

## 2. Estado atual

- `App\Services\Consultas\Fontes\CndtFonte` — `chave() = 'cndt'`, `slug() = 'tribunal/tst/cndt'`,
  `custoCreditos()` lê `config('consultas.fontes.cndt', 0.40)` (env `CONSULTA_CREDITOS_CNDT`).
- Base `FonteCertidaoInfoSimples` — trata 611→INDETERMINADO, 612→NAO_ENCONTRADA, técnico→nada;
  `statusCertidao()` deriva `Negativa`/`Positiva` de `conseguiu_emitir_certidao_negativa` quando a
  origem não traz `tipo`.
- `mapearSucesso()` devolve: `status`, `certidao_codigo`, `emissao_data`, `data_validade`,
  `conseguiu_emitir`, `mensagem` (+ `comprovante` injetado pela base).
- Roteamento de provider: `App\Services\Consultas\ProviderResolver::resolver()` faz nome→classe.
  `CndtFonte::provider()` lê `consultas.cndt_provider`; produção usa `rpa_cndt`, com fallback
  `infosimples`. `pronta()` segue o gate do provider escolhido.
- ⚠️ **`rpa_cndt` é o nome da CHAVE, e ela é histórica.** Desde 2026-09-05 esse ramo não toca o
  contêiner de RPA. A chave sobrevive porque está gravada em `CONSULTAS_CNDT_PROVIDER` no `.env` de
  produção: renomeá-la trocaria um nome ruim por uma fonte fora do ar.
- ⚠️ **`pronta()` no ramo `rpa_cndt` NÃO exige mais `rpa.ativo`/`rpa.token`** — só o disjuntor
  próprio fechado. Enquanto exigia, uma queda do contêiner (ou um token trocado) tirava da venda uma
  fonte que não depende dele.
- Consumidores: escada fiscal do contador (grupo `certidoes_federais` em
  `config/consultas.php`) e catálogo à la carte da advocacia.

## 3. Canal oficial? (playbook §0.1)

**Não há API B2B pública do TST para EMISSÃO de CNDT.** O TST oferece a página web
(`cndt-certidao.tst.jus.br` / `tst.jus.br/certidao1`) e um caminho de **validação** de certidão já
emitida (botão "Validar Certidão", `j_id_jsp_992698495_2:j_id_jsp_992698495_4`). Os "webservices de
CNDT" que aparecem em busca são da própria InfoSimples, não do tribunal.

➡️ **Ação pendente (não bloqueante):** perguntar por escrito ao TST/CSJT se existe convênio de
integração para emissão. Se existir, ele é o destino e o RPA nasce com validade. Até a resposta, o
RPA **não espera** por ele.

## 4. Contrato medido da origem — recon R$ 0, 2026-09-05

> 🔴 **O TST trocou a stack em 2026-09-04/05 e quebrou a fonte em produção.** O contrato JSF que
> esta seção descrevia morreu; o histórico dele está na §4.4, porque explica por que o desenho
> original tinha um contêiner no meio. Quem descobriu a quebra foi o **lote #568 de um cliente
> pagando** — a lição de operação está na §4.5.

**Stack:** HTML estático + `fetch`, **sem framework**. O `app.js` da origem abre declarando:
"Fluxo stateless das páginas de emissão/validação: substitui os postbacks Ajax4jsf + HttpSession do
legado (ver MODERNIZACAO.md, 'O ponto delicado: eliminar a sessão HTTP') por fetch + blob puro, sem
jQuery/prototype."

**Sem sessão, sem ViewState, sem `JSESSIONID`.** Sobra o cookie `INSTANCIA=cndt-certidao` (sem o
sufixo numérico de antes) e ele não é exigido. **Consequência de desenho: não é preciso navegador.**
A emissão são duas chamadas HTTP, e a fonte saiu do contêiner de RPA para
`app/Services/Consultas/Cndt/CndtOrigem.php`.

### 4.1 Fluxo de emissão

| Passo | Requisição | O que importa |
|---|---|---|
| 1 | `GET /api/captcha` | JSON `{token, imagem, audio}`. `token` ~106 chars (base64url, `<ts>.<assinatura>`), pareia a resposta ao desafio. `imagem` = **string base64** de um JPEG 300×90 (`FF D8 FF E0`) — não é mais array de bytes. `audio` = WAV base64 (~300 KB) ou `null`. |
| 2 | `POST /api/certidao`, `Content-Type: application/json`, body `{cpfCnpj, tokenDesafio, resposta, email}` | `cpfCnpj` **mascarado** (`00.000.000/0000-00` ou `000.000.000-00`); `resposta` = saída do OCR, **minúscula** (o campo tem `text-transform: lowercase`); `email` **sempre `null`** — preenchido, a origem ENVIA por e-mail em vez de devolver o PDF, e o cliente ficaria sem comprovante. |
| 3 | Resposta do passo 2 | `200 application/pdf` + `Content-Disposition: attachment; filename=certidao_<documento>.pdf` = **a certidão**. |

**Erros do passo 2** (grafia exata da origem):

| HTTP | `erro` | Classe interna | Desfecho |
|---|---|---|---|
| `400` | `A resposta informada é incorreta` | `CAPTCHA_RECUSADO` | desafio novo — caminho NORMAL |
| `400` | `Token com formato inválido` | `CAPTCHA_RECUSADO` | desafio novo |
| `422` | `O CNPJ / CPF informado é inválido.` | `DOCUMENTO_RECUSADO` | `fatal`, estorna, **não** degrada a fonte |

⚠️ **O `422` sai ANTES da validação do captcha** — alvo ruim não queima OCR. Não inverter a ordem
das checagens achando que economiza.

**Validação de certidão emitida:** `GET /consultarCertidao` (formulário cpfCnpj + número + ano).
`inicio.faces` virou `307` para a raiz — é o endereço que estava no `urlValidador` e levava o
cliente para a home do TST sem dizer o que fazer ali.

### 4.2 Classificação do PDF — onde nasce o VEREDITO

A origem não diz a classe em lugar nenhum: o "Certidão EMITIDA com sucesso." da tela vale para as
três. O veredito sai do TEXTO do PDF, lido por `App\Services\Consultas\Cndt\CndtPdf`.

| Texto no PDF | `status` interno | Regular? |
|---|---|---|
| `CERTIDÃO NEGATIVA` | `Negativa` | sim |
| `CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS` + `COM EFEITO DE NEGATIVA` | `Positiva com Efeitos de Negativa` | **sim** (débito garantido/suspenso) |
| `CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS` | `Positiva` | não |

🔴 **`COM EFEITO DE NEGATIVA` é SINGULAR e vem em outra linha do título.** O contrato anterior
registrava `EM NOME DO(A) … COM EFEITOS DE NEGATIVA` (plural) — grafia que **não existe** no
documento. Medido no PDF real de 2026-09-05 (`74662334/2026`, BANCO DO BRASIL): zero ocorrências do
plural. Com ele, a busca falhava, a execução caía no ramo "Positiva" pura e um alvo **regular** era
acusado de "consta", numa fonte paga e num parecer de due diligence. As duas grafias ficaram
aceitas: a singular é a medida, a plural cobre uma volta atrás da origem.

🔴 **A ORDEM das checagens é o contrato**, não estilo: o título da regular CONTÉM o da irregular
inteiro. Testar "positiva pura" antes de "com efeito de negativa" inverte todo veredito regular.

🔴 **O texto sai em byte único (WinAnsi), não UTF-8.** `CERTIDÃO` chega como `CERTID\xC3O`:
comparar direto contra a frase acentuada não casa, e o texto ainda estouraria o `json_encode` do
`resultado_dados` (jsonb), entregando bloco vazio à tela. A conversão é obrigatória, não cosmética.

🔴 **Nunca `trim()` no stream comprimido (lote #1155, 2026-11-20).** A leitura era
`gzuncompress(trim($stream, "\r\n"))`. Quando o último byte do adler32 do zlib é `0x0A`/`0x0D`
(~1 em 128 emissões; varia com o texto da certidão), o `trim` o comia junto com a quebra de linha
antes do `endstream`, o `gzuncompress` recusava o checksum e o texto do conteúdo sumia — sobrava o
"1" do número da página (`trecho: "1 1"` no log, PDF de 85.896 bytes, o mesmo tamanho dos que liam
bem). Saía `fatal 502` "classe ilegível", estornado, e o disjuntor abria na 1ª (`CLASSE_ILEGIVEL`):
a CNDT sumia da venda por 10 min. Hoje `CndtPdf::inflar` tira só UMA quebra de linha e, se o
`gzuncompress` ainda recusar, infla o deflate cru (`gzinflate` sem os 2 bytes de cabeçalho), que não
confere o trailer. Teste: `tests/Unit/Consultas/CndtPdfTest.php` (3 casos LF/CRLF, vermelhos antes,
"1 1" idêntico ao de produção); os 99 PDFs reais em `storage/app/rpa/cndt/` seguem classificando.

### 4.3 Reproduzir o recon (custo R$ 0)

```bash
curl -sS https://cndt-certidao.tst.jus.br/gerarCertidao -o ger.html   # #cpfCnpj, #captcha-token…
curl -sS https://cndt-certidao.tst.jus.br/js/app.js     -o app.js     # o contrato, escrito por eles
curl -sS https://cndt-certidao.tst.jus.br/api/captcha   -o cap.json   # {token, imagem, audio}
```

Ou, sem custo e com veredito: `php artisan rpa:canario --alvo=cndt --sem-aviso` — 9 checagens de
FORMA (landing, formulário, `/api/captcha`, header JPEG). É o instrumento que teria acusado esta
troca de graça, no ciclo seguinte.

### 4.4 O contrato JSF anterior (morto em 2026-09-04) — por que havia um contêiner

Até 2026-09-04 a origem era **JSF 1.2 (Sun RI, ids `j_id_jsp_*`) + RichFaces/AJAX4JSF 3.3.3**, com
`javax.faces.ViewState` opaco salvo no servidor e balanceador com afinidade por `JSESSIONID` **e**
`INSTANCIA` (ex.: `cndt-certidao-7`). A emissão era: `GET /inicio.faces` → `POST` do botão
`j_id_jsp_992698495_2:j_id_jsp_992698495_3` → `GET /api` → `A4J.AJAX.Submit` → `GET
/emissaoCertidao?pfnc=<n>`. Aquele fluxo **exigia** um navegador; por isso a fonte nasceu no
contêiner de RPA, com sessão pendurada num `Map`, varredor de abas e lane de concorrência própria.
Nada disso sobrevive — o módulo `docker/rpa/src/cndt/` e as 4 rotas `/cndt/*` foram removidos.

### 4.5 Lição de operação

A quebra ficou **10 horas** em produção sem ninguém saber, e o detector foi a fatura de um cliente:
o lote #568 (2026-09-04 17:06) cobrou R$ 4,00, entregou 2 de 4 fontes e a CNDT virou pendência de
R$ 1,00 retido.

O canário existia **e estava agendado** — `Schedule::command('rpa:canario')->dailyAt('07:20')`
(`routes/console.php:114`). Ele não falhou: a corrida do dia 04 rodou às 07:20, **dez horas antes**
de o TST publicar a troca, e a seguinte só viria às 07:20 do dia 05. 🔴 **O buraco é a CADÊNCIA, não
a ausência do instrumento.** Uma origem de terceiro que pode mudar a qualquer momento vigiada uma
vez por dia deixa uma janela de até 24 h em que quem descobre é o cliente pagando. O canário custa
R$ 0 por corrida (nenhuma emissão, nenhum solve) — a frequência devia ser de minutos, não de dias.

O disjuntor fez o que devia (degradou a fonte na 3ª falha e parou de cobrar), mas ele reage ao dano
depois de ele acontecer; o canário o antecipa.

### 4.6 Acesso ≠ forma — o alarme falso de 2026-09-06/07

A §4.5 concluiu que a cadência tinha de ser de minutos, e ela virou `everyTenMinutes`. Isso expôs um
defeito que a corrida diária escondia: **o canário não separava "a origem não respondeu" de "a
origem mudou"**, e as duas pedem ações opostas.

Um nó ruim da saída residencial (`ORIGEM_INALCANCAVEL`, ~1 em 3 no contrato do PJe) produzia, a cada
corrida azarada:

1. `codigo = FORMA_INESPERADA` no retorno do canário — porque qualquer falha caía nesse rótulo;
2. `registrarCanarioReprovado()`, que **abre o disjuntor na PRIMEIRA** — a CNDT saía do catálogo por
   10 min, sem o TST ter nada;
3. um e-mail ao operador afirmando "a **forma** do portal mudou (…) abrir o comprovante arquivado e
   atualizar `docker/rpa/seletores.json`" — arquivo que **não descreve mais esta fonte** desde a §4.4.

Ou seja: de 10 em 10 minutos, um problema de rede virava um diagnóstico de código, com a fonte fora
do ar e o operador mandado ao arquivo errado. Foi o que chegou à caixa de entrada nos dias 06 e 07.

**O que mudou (2026-09-07):**

| Antes | Agora |
|---|---|
| Todo GET do canário ia sem repetir; só `/api/captcha` repetia | `CndtOrigem::get()` é o transporte de **todo** GET — landing, formulário e desafio repetem trocando de nó |
| HTTP de erro no desafio = `FONTE_EM_MANUTENCAO` | `ORIGEM_INDISPONIVEL` — o TST nunca declarou manutenção; página de manutenção quem tem é o ONR. É a mesma leitura que o `daRecusa()` já dava ao POST |
| Qualquer falha do canário = `FORMA_INESPERADA` | Acesso caído devolve `ORIGEM_INALCANCAVEL`/`ORIGEM_INDISPONIVEL` e **nenhuma checagem entra em `quebradas`** — o que não respondeu não tem forma a conferir |
| Canário reprovado abre o disjuntor na 1ª, sempre | Só **forma** abre na 1ª. Acesso vai para o streak (`RPA_CNDT_FALHAS_PARA_ABRIR`=3), o mesmo tratamento que o `RpaCndtProvider` já dava à mesma falha vinda de consulta real |
| Corrida verde só imprimia | Corrida verde chama `registrarSucesso()` — o disjuntor vence em 10 min mas o streak dura 180, e a fonte voltava ao catálogo com 3 falhas já contadas |
| E-mail: uma copy para "origem fora", outra para "forma" | Três ramos de causa, e o **passo a passo por alvo**: na CNDT ele aponta `CndtOrigem.php` + §4 deste doc; no ONR segue apontando `seletores.json` |
| Toda reprovação manda e-mail | Falha de acesso só avisa quando **tira a fonte do catálogo**. Enquanto ela vende, não há decisão humana a tomar — o log e o exit code guardam a trilha |
| O aviso morria na caixa de entrada | A saída do catálogo também vira **linha no kanban** (`/app/admin/pendencias`), com a mesma causa e a ação curta. UMA aberta por alvo, atualizada em vez de duplicada |

🔴 **A regra que fica: repetição de GET é do TRANSPORTE, e trocar de nó só resolve o que é do nó.**
Sem saída residencial não há nó para trocar — repetir seria bater três vezes num tribunal para
receber a mesma resposta —, então o retry de status HTTP é gateado por `RPA_CNDT_VIA_PROXY_RESIDENCIAL`.
Falha de transporte (timeout) repete de qualquer jeito: essa pode ser azar da própria volta. A
EMISSÃO continua sem repetir nada — POST que pode ter emitido não se repete às cegas.

### 4.7 A terceira causa — a saída PAGA recusa (2026-09-18)

A §4.6 separou **acesso** de **forma** porque pediam ações opostas. Faltava uma terceira, e ela se
disfarçava da primeira: **quem recusa pode ser a nossa própria saída**.

Em 2026-09-18, das 04:00 às 23:00, a CNDT ficou fora do catálogo. O canário reprovou **113 vezes**,
de 10 em 10 minutos, sempre com `ORIGEM_INALCANCAVEL` — e o TST esteve intacto o tempo todo. O que
tinha acabado era o **tráfego pré-pago do IPRoyal** (1 GB comprado em 2026-08-29): o gateway deles
respondia `402 Payment Required` a *todo* destino, `.jus.br` ou não.

Medido no dia:

| Caminho | Resultado |
|---|---|
| Direto da VPS | 3/3 timeouts (o bloqueio por ASN da §11, inalterado) |
| Pelo IPRoyal | `HTTP/1.1 402 Payment Required` + `X-Response-Origin: proxy-server`, 0,37 s, 5/5 nós |
| `ipinfo.io` pelo IPRoyal | o mesmo `402` — não é categoria `.gov`, é a conta |

🔴 **`402` é do gateway, `403` é a categoria restrita.** Os dois trazem `X-Response-Origin:
proxy-server` e os dois "não respondem", mas o primeiro se resolve recarregando e o segundo não se
resolve de jeito nenhum (ver `reference-arsenal-rpa-integracao`). Confundi-los manda o operador
caçar KYC quando falta saldo.

**O que mudou:**

| Antes | Agora |
|---|---|
| `402` do nosso proxy = `ORIGEM_INALCANCAVEL` | `EGRESSO_SEM_SALDO`, assinado pelo cabeçalho `X-Response-Origin: proxy-server` (`ProxyResidencial::recusaPropria()`) |
| Chegava como `RequestException`, que o laço de `get()` (só `ConnectionException`) não via | Classificado em `CndtOrigem::falhaDeTransporte()`, nas três pernas: desafio, emissão e canário |
| O `catch` do canário montava o array à mão e **não logava** | Passa por `falha()`, que loga — a palavra "402" não aparecia uma única vez em 19 h |
| Ia para o streak de 3 | **Conclusivo na primeira**: não há nó para trocar, todo nó devolve o mesmo |
| Só a `cndt` saía da venda | Saem **todas as fontes da saída**, derivadas do config: `cndt`, `trt15_pje_consulta_api_*`, `tjrj_eproc_segundo_grau` |
| `integracao_statuses.cndt` dizia `operacional` com a fonte fora há 19 h | `MOTIVO_EGRESSO` publica `fora`, e `expirarEvidencia()` **não** a devolve em 120 min — saldo não se recarrega sozinho |
| A ação dizia "conferir se a origem está no ar e por qual IP estamos saindo" | "Recarregar o tráfego do proxy residencial (IPRoyal)" |

🔴 **A regra que fica: só FORMA vota no breaker — e a saída sem saldo vota também, por ser
conclusiva.** É o mesmo raciocínio de `FonteSaudeService::marcarMensalidadeVencida()`: uma
dependência paga que responde "não atendo até pagarem" não precisa de três alvos distintos para
confirmar. O que a distingue do acesso caído é não haver nada a medir — e é por isso que ela NÃO
entra em `CndtOrigem::CODIGOS_ACESSO` (que é spread dentro de `CODIGOS_TRANSITORIOS`, onde o
desfecho conta streak), e sim em `CODIGOS_SEM_RESPOSTA`.

🔴 **A corrida deixou de ser grátis, e ninguém tinha revisitado a premissa.** O comentário que
justificava `everyTenMinutes` em `routes/console.php` dizia "corrida grátis — não faz login, não
emite, não gasta solve": verdade em OCR e emissão, **falsa em banda** desde que a saída virou paga
(2026-09-06), a 144 corridas/dia.

🔴 **E o que pesa é o DESAFIO, não as páginas — medido em 2026-09-19, contra a intuição.** A
primeira tentativa de baratear a corrida errou o alvo justamente por não medir antes:

| Rota | Tamanho | O que prova |
|---|---|---|
| `GET /` | **1,7 KB** | a origem está viva |
| `GET /gerarCertidao` | 4,2 KB | os 4 campos do formulário |
| `GET /api/captcha` | **460 KB** | o contrato do captcha |

E dentro dos 460 KB: `token` 0,1 KB + `imagem` 7,1 KB + **`audio` 452,6 KB** — um WAV de
acessibilidade que **nunca lemos**. São 98,5% de cada corrida, descartados.

Por isso o corte é este, e não o contrário: a **landing** prova vivacidade por 1,7 KB e roda em
toda corrida; **formulário + desafio** provam CONTRATO e ganharam cadência própria (**1×/h**, pelo
marcador `rpa:canario:forma-hora:`, irmão do `rpa:canario:forma-aferida:` da §4.5).

Consumo do canário: de **~2,0 GB/mês** para **~0,34 GB/mês** (−83%).

⚠️ **O `audio` também é baixado em toda EMISSÃO real**, não só no canário: cada certidão emitida
puxa ~460 KB para usar 7 KB. Em volume, é o emissor — não o canário — que vira o maior consumidor
de banda. Não há param conhecido para pedir a resposta sem o áudio; medir isso é trabalho futuro.

🔴 **A pendência do kanban agora FECHA sozinha** (2026-09-19). O canário sempre abriu linha e nunca
fechou: em 2026-09-19 a #32 seguia aberta dizendo "CNDT saiu do catálogo" com a fonte vendendo havia
horas. Kanban com linha falsa perde o sinal — é a doença do doc desatualizado, em forma de fila.
O gate é o **estado real do catálogo** (`foraDoCatalogo()`), não o código da falha: causa que se
resolve sozinha (origem que voltou, proxy recarregado) fecha, e forma quebrada não fecha porque a
fonte não volta a vender sem o conserto. Idempotente — roda em toda corrida verde e só escreve
quando há linha aberta, então transição perdida se conserta na corrida seguinte.

⚠️ **Pendente:** não há aviso ANTES do zero. O `402` avisa *no* zero, com a fonte já caída. Ler o
saldo restante exige token de API do IPRoyal — pedido ao Felipe em 2026-09-19, ainda sem resposta.

## 5. Viabilidade

### 5.1 Captcha — resolvível, e barato

Texto-em-imagem → **OCR de imagem**: CapSolver `ImageToTextTask` ou 2Captcha "normal captcha"
(mesma família `createTask`/`getTaskResult`). Custo ~US$ 0,0008–0,001 por solve. Áudio WAV é plano B
(transcrição), mas a imagem é o caminho simples.

🔴 **Nem `App\Services\Captcha\CapSolver` nem `App\Services\Captcha\TwoCaptcha` têm método de OCR de
imagem hoje** — os dois só fazem reCAPTCHA v2/v3, hCaptcha e `GridTask`. É **código novo pequeno**
na fase de build: um `resolverImagem(string $pngBase64): ?string`, mesmo contrato de erro
(`CAPTCHA_NAO_RESOLVIDO` → `retry`), gasto registrado em `RegistroCustoProvedor` e **nunca** virando
cobrança do cliente.

Laço de **2–3 tentativas** (novo `/api` a cada falha de OCR) antes de devolver `retry`. Taxa de
acerto do OCR a medir no primeiro lote real; abaixo de ~70 % de 1ª tentativa, avaliar o caminho de
áudio ou um serviço de OCR melhor.

**Quem resolve é o Laravel**, como no TJMG e na JUCER — o container não ganha um segundo cliente de
captcha em Node. O container serve a **imagem** e o **tokenDesafio**; o Laravel devolve a
**resposta**.

### 5.2 Proxy — provável exigência, a medir

`tst.jus.br` é federal. `config/rpa.php` já registra (medido 2026-08-29) que origens de governo BR
barram IP estrangeiro, e à época a VPS era na Alemanha. ⚠️ **A previsão desta seção envelheceu ao
contrário:** o TST aceitava o IP alemão e passou a dar 5/5 timeouts ao IP do datacenter brasileiro
depois da migração de 2026-09-06 — o proxy residencial virou requisito por motivo OPOSTO ao previsto
aqui. **Medir no início do build:** a origem responde do
egress do container `oficialdata-rpa`? Se não, rotear CNDT pelo `RPA_PROXY_*` residencial BR (já
disponível no `.env`). Diferente do hCaptcha, o **OCR de imagem não amarra token ao IP** — mas a
**sessão JSF (ViewState + `INSTANCIA`) amarra**, então chromium e as chamadas HTTP subsequentes têm
de sair pelo **mesmo** endereço.

### 5.3 Sessão e afinidade

`GET /api`, o `POST` de emissão e o `GET /emissaoCertidao?pfnc=` têm de compartilhar `JSESSIONID` +
`INSTANCIA` + o ViewState da view de emissão. Entre o `desafio` (serve a imagem) e o `emitir`
(recebe a resposta) passam segundos do OCR — a sessão fica **aberta** nesse intervalo. Padrão:
`abrirContextoSolto()` do TJMG (contexto isolado que sobrevive entre duas chamadas), com **teto** e
**varredor** (`setInterval` no `servidor.js`, como `varrerSessoesTjmg`).

Alternativa mais simples a avaliar no build: fazer `desafio`+OCR+`emitir` numa **única** chamada de
container que recebe um callback HTTP para o OCR — descartada por ora (acopla o container ao
Laravel); o padrão de duas etapas é o que a casa já usa.

### 5.4 Custo × preço

Emissão **grátis na origem**. A trava aqui guarda um **ATO** (dirigir robô num sistema de tribunal)
e o **gasto de CapSolver nosso** — modelo do **TJMG** (`permitir_protocolo`/`permitir_emissao`), não
o do ONR (que guarda dinheiro do cliente). `config('consultas.fontes.cndt')` (R$ 0,40) passa a
cobrir custo de solve + margem, no lugar do repasse InfoSimples.

### 5.5 Idempotência

Reemitir CNDT é grátis na origem e devolve certidão nova a cada vez; cada tentativa custa 1 solve.
**Não é `FonteNaoIdempotente`** no sentido de dinheiro — é retry-bounded. Sem `idempotency_key`
obrigatória; o teto de tentativas do provider basta.

### 5.6 Capacidade

Fila serial + mutex por conta (invariantes 3 e 5). "Conta" aqui = a sessão/`INSTANCIA` do portal.
~15–40 s por emissão (recon + OCR + submit + download). Medir pedidos/hora no primeiro lote;
declarar o teto por origem antes de vender por API (playbook §9.5). Se apertar, pool de sessões.

### 5.7 Riscos

| Risco | Mitigação |
|---|---|
| Portal alterna para **reCAPTCHA v2** (trilha já no HTML) | O RPA detecta o ramo de `validarForm()` (ausência de `#idCampoResposta` / presença de `#g-recaptcha-response`) e cai no `CapSolver::resolverRecaptchaV2` (que já existe). Canário vigia a troca. |
| Layout JSF muda `pfnc`/ids/ViewState | Seletores num arquivo só (`seletores.json`), canário diário valida forma. |
| Rate-limit / bloqueio de IP do TST | Proxy residencial BR; fila serial; teto diário no config. |
| PDF "positiva com efeito de negativa" lido como irregular | §4.1 — mapear os 3 estados; teste de fixture obrigatório. |
| Tela quebrada vira "nada consta" | Invariante 1 — só `#divSucesso` + frase de emissão vira `sucesso`; resto é `FALHA`. |
| OCR erra e a certidão sai de outro documento | `cpfCnpj` é reafirmado; conferir no PDF que o documento pesquisado bate com o alvo antes de virar veredito (2ª camada, como o `exigirNatureza` do TJMG). |

## 6. Desenho da integração (fase de build — NÃO executado nesta sessão)

### 6.1 Container `oficialdata-rpa`

- `docker/rpa/src/cndt/emissao.js` + rotas em `docker/rpa/src/servidor.js`:
  - `POST /cndt/desafio` → abre contexto isolado, `GET /inicio.faces` → `POST` "Emitir Certidão" →
    lê a view de emissão → `GET /api`. Devolve `{sessao, imagemBase64, tokenDesafio, ramoCaptcha}`.
  - `POST /cndt/emitir {sessao, resposta}` → preenche `cpfCnpj` + `resposta` + `tokenDesafio`,
    dispara o a4j submit, aguarda `#divSucesso`/`#divErro`, segue o `pfnc`, baixa o PDF para o
    volume compartilhado. Devolve `{estado, status, pdfCaminhoLaravel, certidao_codigo,
    emissao_data, data_validade, texto, comprovante}`. O documento **não** volta em base64 (volume,
    como o comprovante do ONR).
  - `POST /cndt/canario` → forma da landing + view de emissão + shape do `/api`, **sem solve**,
    R$ 0, diário. Integra no `rpa:canario`.
- Trava de ato: `config.cndt.permitirEmissao` (`RPA_CNDT_PERMITIR_EMISSAO`, default `false`) —
  espelhada no Laravel, como TJMG/JUCER. Com ela `false`, `desafio` monta tudo e para antes do
  submit → parser se desenvolve contra a origem sem emitir.
- Proxy: `config.cndt.viaProxy` (default conforme §5.2 medir).

### 6.2 Seletores

Bloco `alvos.cndt` em `docker/rpa/seletores.json` com `versao`, `medidoEm`, `origem` e cada
id/nome da §4 marcado `critico`.

### 6.3 Config Laravel

Bloco `cndt` em `config/rpa.php` (`ativo`, `permitir_emissao`, `via_proxy`, `teto_diario`,
`tentativas_captcha`, `poll_*`). `CONSULTAS_CNDT_PROVIDER` em `config/consultas.php`
(`cndt_provider`, default `infosimples`). Chaves `RPA_CNDT_*` no `.env` — **pedir ao Felipe**.

### 6.4 Provider e troca staged

- `App\Services\Consultas\Providers\RpaCndtProvider implements ConsultaProvider` — molde do
  `RpaTjmgProvider`: orquestra `RpaClient::cndtDesafio()` → `CapSolver::resolverImagem()` →
  `RpaClient::cndtEmitir()`, laço de 2–3 tentativas; captcha não resolvido = `retry` (não cobra,
  não vira veredito). Registrar `'rpa_cndt'` em `ProviderResolver::resolver()`.
- `RpaClient` ganha `cndtDesafio()` / `cndtEmitir()` (a trava `permitir_emissao` conferida antes,
  como `tjmgIniciarCertidao`).
- `CndtFonte::provider()` passa a retornar `config('consultas.cndt_provider')`. **Nada mais muda** —
  `chave`, `slug` (segue válido para o ramo InfoSimples), `mapearSucesso`, DTO de saída, grupo de
  etapas, escada fiscal e catálogo advocacia intactos.
- `mapearSucesso()`: o `RpaCndtProvider` devolve um `data[0]` no **mesmo shape** que a InfoSimples
  entrega (`conseguiu_emitir_certidao_negativa`, `numero_certidao`/`certidao_codigo`,
  `emissao_data`, `validade_data`, `mensagem`, `site_receipt`) — assim `mapearSucesso` não muda.

### 6.5 F4 — Fase 9 do playbook (ENTREGUE 2026-09-01)

A fonte `cndt` é a **primeira `FonteComercial`** — o piloto do `contrato-fonte-comercial.md` para
as 93 fontes.

**Escopo fechado com o Felipe (2026-09-01):**

| Decisão | O que ficou |
|---|---|
| DTO cobre só o ramo `rpa_cndt` | `CndtResultadoV1` é a verdade no caminho próprio; o fallback InfoSimples segue no mapeamento array de sempre (antecede o contrato tipado) |
| Interface criada | `FonteComercial extends Fonte { manifesto(): ManifestoFonte }` + o VO `ManifestoFonte`/`ManifestoCodigo`. `CndtFonte` é o 1º implementador |
| Datas | ISO 8601 (`Y-m-d`) dentro do DTO; as projeções para o envelope do provider e para `resultado_dados` formatam `d/m/Y` (compat InfoSimples + telas) |
| Marcadores | declaração **textual** no manifesto (retry-bounded, síncrona, documento gravado por nós). `FonteCodigoNoPdf` **implementado na F5**: `codigoValidador()` extrai o `Certidão nº` do texto do PDF, `urlValidador()` aponta a validação do TST, `mapearSucesso()` anexa `validador_url` ao bloco |
| Códigos 6xx | `RpaCndtProvider` mantém `httpCode` 0/422/502; o `manifesto.codigos` **documenta o mapa** container→classe (200 sucesso; 613/615 retry; 604/606 fatal), com a regra de estorno por classe. Renumerar o provider fica para depois |
| Exemplo/fixture | **um arquivo só**: `tests/Fixtures/Consultas/cndt-v1-exemplo.json` (serializado do smoke `NEGATIVA` nº 73893848/2026, emitido pelo caminho F4), apontado por `manifesto.exemplo`, lido pelo teste e pela spec de API |
| Card de API própria | `App\Services\Api\EspecificacaoCndt` + 1 linha em `CatalogoApisProprias` (grupo "certidões: origem gratuita"). `integravel()` = false herdado → publica o CARD, não liga endpoint nem cobrança. Passa no teste da revenda (TST não tem API). Metadados derivados de `manifesto()` |
| Commit | nenhum — a task fecha na árvore de trabalho, o Felipe revisa e commita |

**Arquivos (F4):**

- novos: `app/Services/Consultas/Dto/{CndtResultadoV1,CndtClasse,CndtConsultaV1}.php`,
  `app/Services/Consultas/Manifesto/{ManifestoFonte,ManifestoCodigo}.php`,
  `app/Services/Consultas/Contracts/FonteComercial.php`,
  `app/Services/Api/EspecificacaoCndt.php`, `tests/Fixtures/Consultas/cndt-v1-exemplo.json`
- M: `CndtFonte` (`implements FonteComercial`, `manifesto()`, `mapearSucesso()` roteia para
  `CndtResultadoV1::deProvider()->projetarBloco()` no ramo `rpa_cndt`),
  `RpaCndtProvider::sucesso()` (constrói o DTO, serializa via `paraProvider()`),
  `CatalogoApisProprias` (+1 linha)
- testes: `CndtResultadoV1Test` (10) + `ManifestoFonteTest` (2) + `CndtConsultaV1Test` (4) +
  `EspecificacaoCndtTest` (6) novos; `CndtFonteTest` +5 casos. `RpaCndtProviderTest` (10) e
  `CatalogoApisPropriasTest` (8) seguem verdes — a projeção é idêntica chave a chave ao mapeamento
  InfoSimples, então "uma chave `cndt` só, nada acima percebe" continua valendo.

**Smoke real pelo caminho F4 (2026-09-01, autorizado):** `cndt:smoke 19131243000197 --fixtures` →
`NEGATIVA`, certidão nº 73893848/2026, OCR 2Captcha 1ª tentativa, **13,7 s ponta a ponta** (confirma
`latenciaP50=13`). Ledger: [`../../provedores/cndt-tst/smokes.md`](cndt-smokes.md).

**Fluxo do contrato tipado (ramo `rpa_cndt`):**

```
container {classe, certidaoCodigo, pdfCaminhoLaravel}
  → RpaCndtProvider::sucesso() → CndtResultadoV1::de(...)            (o DTO É a verdade)
  → $dto->paraProvider()  → RespostaProvider.raw['data'][0]         (envelope InfoSimples-compat, datas d/m/Y)
  → CndtFonte::mapearSucesso() → CndtResultadoV1::deProvider($data0)
  → $dto->projetarBloco() → resultado_dados['cndt']                 (view derivada, datas d/m/Y)
```

`paraArrayV1()` (datas ISO, `classe` string, `versao` no corpo) é a projeção canônica da API — o
`saidaDto` que o manifesto publica.

## 7. Estratégia de testes (desenhada agora, escrita fixture-first no build)

### 7.1 Fixtures — `/var/www/html/assets-privados/referencias/cndt/`

Binário **não entra em `docs/`**. Capturar (1ª tarefa do build): `inicio.html`, `emissao.html`,
`api-captcha.json` (shape), erro de captcha, erro de ViewState expirado, e — com **um** solve
manual autorizado — 1 PDF `Negativa` + 1 `Positiva com efeito de negativa` + 1 `Positiva`.

### 7.2 Node — `docker/rpa/testes/cndt.test.js`

- Parser sobre `emissao.html` acha todos os seletores críticos da §4.
- Detecta o ramo `validarForm()`: captcha próprio (`#idCampoResposta`) vs reCAPTCHA
  (`#g-recaptcha-response`).
- Extrai o `pfnc` do HTML re-renderizado.
- Três estados sobre fixture: `#divSucesso`+frase → `sucesso`; `#divErro` → `FALHA` classificada;
  HTML sem nenhum marcador → `FALHA` (não "nada consta").
- Sessão/ViewState expirado → `FALHA`.
- Redação: `resposta` do captcha e `cpfCnpj` nunca em log.

### 7.3 Pest — `tests/Feature/Consultas/RpaCndtProviderTest.php`

- OCR falhando nas 3 tentativas → `retry`, `billable=false`, sem `SaldoTransacao`.
- OCR ok + emissão `Negativa` → bloco de saída **idêntico** ao de `CndtFonte::mapearSucesso`
  (mesmos campos).
- `Positiva com efeito de negativa` → `status` regular, não acusa "consta".
- reCAPTCHA exigido pela origem → `retry` (não `fatal`, é recuperável).
- **Exercitar por `ProcessarConsultaJob::dispatchSync`**, não só o provider (playbook §6.1:
  `fornece()` tem de devolver atributo, senão a fonte cobra sem rodar).
- Flag `cndt_provider=rpa_cndt` vs `infosimples` não muda o shape do bloco.
- Regressão: `tests/Feature/Advocacia/` (escada fiscal + catálogo) segue verde.

### 7.4 Canário e smoke

- `rpa:canario` cobre CNDT — forma da tela pública + `/api`, R$ 0, alerta ao admin com janela
  anti-repetição.
- **Smoke pago:** 1 emissão real, registrada em `docs/provedores/<cndt-tst>/smokes.md` quando o
  diretório de provedor existir — data, alvo, resultado (`Negativa`), custo do solve.

## 8. Fases

- [x] **F1 — Fundação.** ✅ 2026-09-01, custo R$ 0.
      - Fixtures em `assets-privados/referencias/cndt/` (`inicio.faces.html`, `emissao-view.html`,
        `funcoes.js`, `api-captcha-shape.json`).
      - `alvos.cndt` em `docker/rpa/seletores.json` (versão `2026-09-01.1`).
      - Container: `docker/rpa/src/cndt/emissao.js` + rotas `POST /cndt/{desafio,emitir,canario,descartar}`
        em `servidor.js`; `config.cndt` em `config.js`; `CODIGO.CAPTCHA_RECUSADO` em `erros.js`;
        varredor de sessões. **Trava `RPA_CNDT_PERMITIR_EMISSAO` fechada** — `emitir` recusa antes de clicar.
      - Laravel: `RpaClient::cndtAbrirDesafio/cndtEmitirCertidao/cndtDescartar/cndtCanario`;
        `config/rpa.php` bloco `cndt`; `docker-compose.yml` env `RPA_CNDT_*`.
      - Canário: `rpa:canario` virou multi-alvo (`--alvo=onr|cndt|all`, default `all`); agendado
        07:20 já cobre os dois.
      - Testes: `docker/rpa/testes/cndt.test.js` (9 novos) — **suite RPA 52/52 verde**.
      - 🟢 **EGRESS MEDIDO:** o container alcança `cndt-certidao.tst.jus.br` **direto** do IP alemão
        (canário ao vivo: HTTP 200, `GET /api` devolve `tokenDesafio` de 192 chars + imagem ~4,5 KB).
        **Proxy BR não é requisito.**
        🔴 **ESTA LINHA CADUCOU EM 2026-09-06 e é o exemplo canônico do porquê.** Com a produção em
        São Paulo o TST passou a dar **timeout** ao nosso IP (reconferido em 2026-09-10: o mesmo
        `GET /api` não completa). O proxy residencial virou REQUISITO
        (`RPA_CNDT_VIA_PROXY_RESIDENCIAL=true`). Alcance é do par origem × IP de saída, e mudar de
        servidor invalida a medição **nos dois sentidos**.
      - 🟢 **RAMO DE CAPTCHA CONFIRMADO AO VIVO:** a origem serve o captcha **próprio de imagem**
        (`#idCampoResposta` presente). O canário vigia a troca para reCAPTCHA.
- [x] **F2 — Provider + OCR.** ✅ **2026-09-01, R$ 0 de origem** (~US$ 0,008 CapSolver + ~R$ 0,015
      2Captcha em solves). Emissão provada ponta a ponta; ledger em
      [`../../provedores/cndt-tst/smokes.md`](cndt-smokes.md).
      - `CapSolver::resolverImagem(base64, opcoes)` — task `ImageToTextTask` (`body` = base64 sem
        o prefixo `data:`, solução em `solution.text`, curto-circuito para a resposta síncrona do
        `createTask`). Espelhado no `TwoCaptcha`. 14 testes unitários.
      - `RpaCndtProvider implements ConsultaProvider` — molde do `RpaTjmgProvider`. Laço de
        `config('rpa.cndt.tentativas_captcha')` (default **4**); OCR falho = `retry` (não cobra, não
        vira veredito); `classe` nula do PDF = `fatal` (nunca "negativa" por omissão); ramo reCAPTCHA
        = `retry`; `FORMA_INESPERADA`/trava fechada = `fatal`. Registrado em `ProviderResolver`.
        OCR configurável: `config('rpa.cndt.ocr_provider')` (`capsolver` | `2captcha`).
      - `data[0]` no shape da InfoSimples → `CndtFonte::mapearSucesso` **não muda**. `CndtFonte`
        ganhou só `provider()` (lê `config('consultas.cndt_provider')`), `normalizar()` (injeta
        `arquivo_rpa`), `arquivoDoRpa()` e `blocoCertidao()` — o PDF que o container grava no volume
        é adotado pelo `ProcessarConsultaJob` (mesmo caminho do TJMG).
      - Gate staged: `config/consultas.php` → `cndt_provider` (env `CONSULTAS_CNDT_PROVIDER`, default
        `infosimples`).
      - Container `emissao.js`: `textoDoPdf` infla o stream `FlateDecode` e colhe os literais
        `(...)Tj` — **o PDF do TST TEM texto** (só o brasão é JPEG); classe + nº lidos ao vivo.
        `classificarErroEmissao` (pura). **Download por CDP `Page.setDownloadBehavior`** — o
        `waitForResponse().buffer()` do F1 falhava (*"Could not load body"*: navegação de documento).
        Detecção por VALOR/visibilidade: sucesso = `podeFazerDownload=='true'`, erro = `.erros li`
        (a `emissao-view.html` limpa já traz `#divSucesso`/frase/`pfnc=` — presença dava falso-positivo).
        PDF volta em `rpa/cndt/…` (era `app/rpa/…`, que `adotarArquivoDoRpa` recusa).
      - Testes: `docker/rpa/testes/cndt.test.js` **57/57**; `CapSolverImageTest.php` (10) +
        `RpaCndtProviderTest.php` (10, um via `ProcessarConsultaJob::dispatchSync`).
      - 🔴 **OCR: usar `RPA_CNDT_OCR_PROVIDER=2captcha`.** O captcha do TST (PJe, 6 chars, fonte fina
        + ruído) derruba o CapSolver a **~25%** (8 solves medidos); 2Captcha acertou de primeira
        (amostra 1, ~5 s). Fecha a decisão em aberto #4. Áudio (WAV) fica de contingência.
      - ⚠️ OCR esgotado devolve `retry`/`billable:false` → o motor **PENDURA** (retém + retesta), não
        estorna na hora. Comportamento padrão de falha de origem não faturada; aceitável.
      - ⏳ **Fixtures:** só `pdf-negativa.pdf` capturada (`assets-privados/referencias/cndt/`).
        `pdf-positiva-efeito` e `pdf-positiva` faltam — exigem CNPJ com débito trabalhista.
- [x] **F3 — Flip staged.** ✅ **Ativa em produção em 2026-09-01.**
      - `CndtFonte::pronta()` passou a seguir o provider: ramo `rpa_cndt` → gate do contêiner
        (`config('rpa.ativo')` + token, igual `PesquisaPreviaBensFonte`); ramo `infosimples` →
        gate herdado. A trava `permitir_emissao` NÃO entra em `pronta()` (fonte aparece no catálogo
        com o preço certo; execução com a trava fechada dá "indisponível" explícito). +2 testes.
      - Produção: `CONSULTAS_CNDT_PROVIDER=rpa_cndt` · `RPA_CNDT_PERMITIR_EMISSAO=true` ·
        `RPA_CNDT_OCR_PROVIDER=2captcha` · `RPA_CNDT_ATIVO=true`. `config:cache` aplicado em app,
        3 workers e scheduler; `queue:restart` reciclou os 3 workers.
      - Pós-flip: `CndtFonte` registrada e `pronta=true` nos 5 contêineres; canário CNDT 14/14,
        custo R$ 0; saúde `operacional`, sem falha na primeira janela observada. Rollback:
        `CONSULTAS_CNDT_PROVIDER=infosimples` + novo cache + `queue:restart`.
- [x] **F4 — Fase 9.** ✅ **2026-09-01, custo ~R$ 0,015 (1 solve do smoke).** `CndtResultadoV1`
      (`readonly`, versionado, `null` nunca `0`) + `CndtClasse`/`CndtConsultaV1` +
      `FonteComercial`/`ManifestoFonte` + `CndtFonte::manifesto()`. `RpaCndtProvider::sucesso()` e
      `CndtFonte::mapearSucesso()` passam pelo DTO no ramo `rpa_cndt` — projeção idêntica ao
      mapeamento InfoSimples, sem regressão (`RpaCndtProviderTest` 10/10). Emissão real pelo caminho
      novo provada (nº 73893848/2026). Card de API própria: `EspecificacaoCndt` no
      `CatalogoApisProprias` (CARD, `integravel()`=false). Seção "Contrato de saída (v1)" no README
      do provedor. **Gerador de doc a partir do manifesto e ligar o endpoint `/v1/consultas/cndt`:
      fora do escopo (o endpoint é o passo irreversível — só quando houver cliente integrado).**
- [x] **F5 — extração do número no Laravel + validador.** ✅ **2026-09-01, custo R$ 0.**
      `CndtFonte implements FonteCodigoNoPdf`: `codigoValidador()` extrai o `Certidão nº`
      (`\d{6,}/\d{4}` — o `{6,}` blinda contra "Lei nº 12.440/2011"; datas `dd/mm/aaaa` não casam);
      `urlValidador()` aponta a página de validação do TST (`inicio.faces` — o TST confere por
      formulário, sem deep link).
      - 🔴 **A extração fina saiu do contêiner.** `docker/rpa/src/cndt/emissao.js` **deixa de fazer
        o regex do número** e passa a devolver `textoPdf` (o texto já inflado dos streams
        `FlateDecode`). `RpaCndtProvider::sucesso()` chama `CndtFonte::codigoValidador()` sobre esse
        texto — **a mesma regex que valida o documento é a que o extrai.** Fallback para
        `certidaoCodigo` cobre só a janela até o rebuild.
      - `mapearSucesso()` anexa `validador_url` ao bloco quando há número;
        `ResultadoDetalhePresenter::blocoCertidao()` mostra "Conferir autenticidade". O `instanceof
        FonteCodigoNoPdf` liga o selo "Código de autenticidade" no card de API.
      - Testes: `RpaCndtProviderTest` +4 casos (número do texto, data/Lei não confundem, PDF sem
        número ainda é sucesso, fallback do contêiner antigo) + fakes migrados para `textoPdf`;
        `CndtFonteTest` +3 casos; `cndt.test.js` +1 (`textoDoPdf` preserva o `Certidão nº`).
        Suíte Laravel de consultas **655 verde**.
      - ⚠️ **Exige REBUILD do contêiner `oficialdata-rpa`** (`docker/rpa/src` não é bind-mount) —
        junto com o commit. Node tests só rodam pós-rebuild. Sem commit.

## 9. Decisões

| Data | Decisão | Racional |
|---|---|---|
| 2026-09-01 | Troca **staged**, InfoSimples fica de fallback por flag | CNDT já teve remoção revertida pelo usuário (2026-07-16); reversível sem deploy é o seguro |
| 2026-09-01 | **Uma chave `cndt`**, o RPA serve escada fiscal + advocacia | Regra da camada: troca o adapter, nada acima percebe. Fonte irmã dobraria superfície |
| 2026-09-01 | SDD + viabilidade + testes antes da stack | Decisão do Felipe |
| 2026-09-01 | Captcha resolvido no **Laravel** (OCR de imagem), container serve a imagem | Mesma disciplina do TJMG/JUCER — sem 2º cliente de captcha em Node |
| 2026-09-01 | Trava de **ato** (`permitir_emissao`), não de dinheiro | Emissão é grátis na origem; o que se protege é bater robô num tribunal + gasto de CapSolver |
| 2026-09-01 | OCR do captcha por **2Captcha** (`RPA_CNDT_OCR_PROVIDER=2captcha`) | O captcha PJe do TST derruba o CapSolver a ~25% (medido, 8 solves); 2Captcha resolve de primeira. ~5 s e ~R$ 0,015 é aceitável para uma fonte de R$ 0,40 |
| 2026-09-03 | **Lane de concorrência própria** da CNDT no contêiner, fora do semáforo serial | CNDT é a única origem stateless por request (contexto isolado, JSF próprio, portal público). Serializá-la contra ONR/TJMG/JUCER é o gargalo quando vender por API. Default 2, guarda de RSS no 1 g |
| 2026-09-03 | Disjuntor próprio (`CndtDisponibilidade`), **sem fallback automático para InfoSimples** | A revenda custa ~R$ 0,24/call (~16× o RPA próprio) e fatura em falha — auto-fallback dispara o custo no PICO (queda do TST em horário de volume). O disjuntor PARA a fonte (INDISPONÍVEL sem cobrar); virar para o InfoSimples é decisão humana |
| 2026-10-16 | Endpoint `/v1/consultas/cndt` **LIGADO** (beta), R$ 0,30 | Cliente de API integrado pedindo (conta 86). Resposta = v1 do DTO via `EspecificacaoCndt::projetarResposta()`; ver [`cndt.md`](cndt.md#api-pública-post-v1consultascndt--aberta-em-2026-10-16-beta) |
| 2026-09-03 | Endpoint `/v1/consultas/cndt` **NÃO ligado** nesta rodada | `integravel()=true` é irreversível (contrato v1 congela). Só com cliente de API integrado — decisão do Felipe. Esta rodada fecha tudo ATÉ o flip |

## 10. Decisões em aberto

1. **Convênio de emissão do TST/CSJT existe?** Perguntar por escrito; registrar a resposta aqui.
2. ~~**Proxy é obrigatório?**~~ ✅ **FECHADA em 2026-09-01 (F1):** não. O container alcança a origem
   direto do IP alemão (canário ao vivo). `via_proxy` ficou de fora do código — se o proxy global
   ligar para JUCER/gov.br, a CNDT também sai por ele, inofensivo.
3. **Preço ao cliente** — manter R$ 0,40 ou reprecificar. Custo real medido: ~R$ 0,015/solve
   (2Captcha) + latência. R$ 0,40 ainda cobre com folga.
4. ~~**Taxa de acerto do OCR**~~ ✅ **FECHADA em 2026-09-01 (F2):** CapSolver ~25%, 2Captcha ~100%
   (amostra 1) → `RPA_CNDT_OCR_PROVIDER=2captcha`. Áudio (WAV) fica de contingência, não entra agora.

## 11. Log de progresso

- **2026-09-18/19 (a saída paga recusou, e a fonte culpou o TST por 19 h)** — o tráfego pré-pago do
  IPRoyal acabou e o gateway passou a devolver `402` a todo destino. Como a rota direta está
  bloqueada por ASN desde a migração, a CNDT ficou sem caminho: 113 aberturas do disjuntor, de 10
  em 10 min, todas rotuladas `ORIGEM_INALCANCAVEL` — e o `integracao_statuses` seguiu dizendo
  `operacional`, porque o disjuntor da CNDT só escreve em cache e "só forma vota". Detalhe, medições
  e a tabela antes/depois na **§4.7**. Junto vieram: a recusa do próprio proxy virou código
  (`EGRESSO_SEM_SALDO`, assinado por `X-Response-Origin`), o corte passou a ser CONJUNTO e derivado
  do config (as 4 chaves que dependem da saída), o canário voltou a logar a mensagem da exceção, e a
  pendência do kanban passou a FECHAR sozinha quando a fonte volta ao catálogo, e a
  corrida foi partida por CUSTO MEDIDO: landing (1,7 KB) em toda corrida, formulário + desafio
  (460 KB, dos quais 452 KB de `audio` descartado) 1×/h — de ~2,0 GB/mês para ~0,34 GB/mês.
  Testes: `ProxyResidencialTest` 11 → 16, `CndtCanarioTest` 22 → 26, `CndtDisponibilidadeTest`
  11 → 12, `CndtCanarioComandoTest` 8 → 12, `EgressoSemSaldoTest` (2, novo).
  Regressão `Feature/Rpa`+`Unit/Rpa`+`Unit/Consultas`: 624 verdes, 2 vermelhas **pré-existentes**
  (`RpaClientTest > passa e não avisa…` e `PesoConsultaTest > certidão de distribuição…`, ambas
  medidas falhando também com as mudanças revertidas).

- **2026-09-08 (o disjuntor por FORMA virou genérico — vale para todo alvo, inclusive os futuros)** —
  a CNDT tinha desde 2026-09-03 o que o ONR não tinha: forma quebrada tirando a fonte da venda na
  primeira. A Pesquisa Prévia vendia com o portal do ONR quebrado, porque
  `PesquisaPreviaBensFonte::pronta()` só olha `rpa.ativo` + token, e o `RpaDisponibilidade` que
  existia não é consultado por ela. Em vez de um terceiro disjuntor, o canário passou a **votar no
  breaker que já existe** (`FonteSaudeService`, lido por `FonteRegistry::indisponivel()`) — o ponto
  único por onde toda fonte passa, presente ou futura, independente de herança. Detalhe e tabela
  de comparação com o voto por consulta paga:
  [`../camada-consultas/saude-fontes.md`](../../plataforma/camada-consultas/saude-fontes.md).
  - **Só FORMA vota.** Acesso caído (`TIMEOUT`, `ORIGEM_INALCANCAVEL`) não tira ninguém da venda:
    pode ser o nosso IP ou um nó ruim, e é o que o streak dos disjuntores de alvo já trata.
  - **A corrida verde só reabre o que o canário derrubou** (`MOTIVO_CANARIO` prefixa o
    `motivo_auto`). Sem isso, um canário verde devolveria à venda uma fonte que está `fora` por
    falha PAGA real — e quem descobriria seria o cliente.
  - **O mapa alvo→fontes vive no `ALVOS`** do comando, e um teste falha se um alvo novo não
    declarar as fontes que vigia, ou declarar chave que não existe no `FonteRegistry`. É essa a
    garantia para os alvos futuros — não a boa vontade de quem adicionar.
  - ⚠️ O ONR serve **só** `pesquisa_previa_bens`: `registradores_matricula` e
    `registradores_certidao` são do RI Digital mas vão pela InfoSimples, não pelo contêiner.
  - Testes: `CanarioDisjuntorFormaTest` (7, novo). Regressão: `Feature/Consultas` 667,
    `Feature/Rpa`+`Unit/Rpa`+`Unit/Consultas` 541 — todos verdes.

- **2026-09-08 (a saída do catálogo vira pendência no kanban)** — o e-mail é empurrado e some na
  caixa de entrada, e o que ele anuncia é uma fonte que PAROU DE VENDER. Agora o `rpa:canario`
  também abre uma linha em `/app/admin/pendencias` — **só na transição** (vendia, parou), medida
  antes e depois da corrida por alvo, cada um no SEU disjuntor. Uma pendência aberta por alvo,
  atualizada em vez de duplicada (o canário roda de 10 em 10 min e a janela do disjuntor é de 10).
  Fica FORA do gate do e-mail de propósito: a janela anti-repetição de 6 h pode calar o e-mail com
  a fonte saindo do catálogo mesmo assim.
  🔴 Dois defeitos que só apareceram ao RENDERIZAR o texto e lê-lo: a ação do ramo de acesso era a
  mesma para os dois alvos, então a pendência do ONR mandava conferir `RPA_CNDT_VIA_PROXY_RESIDENCIAL`
  — env de outra fonte, que não muda nada lá; e o rodapé prometia "volta sozinha" também para
  `FORMA_INESPERADA`, que é justamente o que NÃO volta sem mão humana. A tabela de causa→ação virou
  `RpaCanarioQuebrouAdmin::acaoPara($alvo, $codigo, curta:)` — fonte única, curta no kanban (fila) e
  longa no e-mail (documento). Testes: `CndtCanarioComandoTest` 4 → 8.
  🔴 A revisão do mesmo dia achou mais dois, e os dois eram de LEITURA do texto, não de execução:
  o código estava no TÍTULO da pendência, o que fazia a chave de dedup ser (alvo, código) — a mesma
  fonte parada por duas causas abriria duas linhas, o oposto do que a feature promete; e o ramo de
  acesso tratava manutenção DECLARADA (`FONTE_EM_MANUTENCAO`, aviso do órgão) igual a portal mudo
  (`TIMEOUT`), mandando procurar aviso de manutenção diante de um simples timeout. O código foi para
  a nota, e a ação passou a distinguir as duas. A lista de códigos de forma, que estava copiada duas
  vezes na notificação, passou a ser lida de `CndtDisponibilidade::CODIGOS_LAYOUT` — a mesma que abre
  o disjuntor, porque responde à mesma pergunta.

- **2026-09-07 (o canário passou a saber POR QUE reprovou)** — a cadência de 10 min da §4.5 expôs que
  o canário rotulava toda falha como `FORMA_INESPERADA`: nó ruim de proxy tirava a CNDT do catálogo
  por 10 min e mandava ao operador um e-mail afirmando mudança de layout, com o TST intacto. Agora
  acesso e forma são códigos diferentes, com disjuntor e e-mail diferentes — detalhe e tabela
  antes/depois na **§4.6**. Junto: `CndtOrigem::get()` virou o transporte de todo GET (a landing e o
  formulário não repetiam), HTTP de erro deixou de ser `FONTE_EM_MANUTENCAO`, e a corrida verde
  passou a zerar o streak. Testes: `tests/Unit/Consultas/CndtCanarioTest.php` (22, novo) +
  `tests/Feature/Rpa/CndtCanarioComandoTest.php` (4, novo); `RpaClientTest` teve o gate de
  `RPA_TOKEN` pinado a `--alvo=onr` (a CNDT não passa mais pelo contêiner) e ganhou o caso espelho.
  Suíte RPA+Consultas: 1.189 verdes.

- **2026-09-06 (migração da VPS)** — A fonte caiu no corte e voltou no mesmo dia: o TST bloqueia o
  IP do datacenter novo. Saída passou ao proxy residencial por env (`RPA_CNDT_VIA_PROXY_RESIDENCIAL`),
  com sessão pegajosa para o desafio e a emissão saírem pelo MESMO nó — token pego num IP e gasto em
  outro seria recusa que pareceria OCR errado. A montagem do proxy saiu de dentro do
  `PjeConsultaApiProvider` para `App\Support\ProxyResidencial` (eram duas cópias de uma regra que
  erra em silêncio: sufixo mandado como querystring não dá erro, dá saída em outro país). Canário
  verde depois da troca, disjuntor fechado, `pronta()` de volta. Pest: 7 novos + 53 da CNDT + 20 do
  PJe, todos verdes.

- **2026-09-03 (otimização de processamento + preparação para venda por API — §12)** — três frentes,
  nenhuma liga o endpoint, nenhuma toca git.
  - **Processamento.** `docker/rpa/src/fila.js`: o semáforo global único deu lugar a DOIS
    independentes — `serial` (1 vaga, ONR/TJMG/JUCER, comportamento inalterado) e `laneCndt`
    (`RPA_CNDT_CONCORRENCIA`=2, só a CNDT). A CNDT deixa de disputar mutex por conta e fila serial:
    é stateless por request. Guarda de RSS (`RPA_CNDT_RSS_TETO_MB`=820) segura a 2ª+ execução
    simultânea sob pressão de memória — o 1 g do contêiner não sobe (medido: host com swap ativo).
    `navegador.js`: reciclagem do chromium virou DIFERIDA (`reciclarSeOcioso`, chamada no varredor
    de 30 s) — o caminho `abrirContextoSolto` (CNDT/TJMG) não tinha `finally` e não contava a cota,
    e reciclar com um `emitir` em voo o abortava. `sessoesMax` 3→5 (acompanha a lane).
  - **Alta disponibilidade.** `App\Services\Rpa\CndtDisponibilidade` — disjuntor PRÓPRIO, chave
    `rpa:cndt:degradada`, **separado do do ONR** (que é `rpa:onr:manutencao` e só o fluxo da
    Pesquisa Prévia observa). `RpaCndtProvider` alimenta a cada desfecho; layout JSF/parser quebrado
    (`FORMA_INESPERADA`/`SELETOR_AUSENTE`/`CLASSE_ILEGIVEL`) abre na 1ª, instabilidade transitória
    (reCAPTCHA, TST fora, OCR esgotado) em `RPA_CNDT_FALHAS_PARA_ABRIR`=3 seguidas; sucesso zera.
    `CndtFonte::pronta()` passa a exigir `!degradada()` — a fonte SAI do catálogo enquanto degradada,
    **sem cair na revenda paga**. `rpa:canario --alvo=cndt` reprovado abre o disjuntor direto.
    Janela curta (`RPA_CNDT_JANELA_REABRIR_MIN`=10) — a próxima consulta/canário reaprova.
    Correção de acoplamento: `RpaClient::chamar()` só alimenta `RpaDisponibilidade` (ONR) para
    rotas `/onr/*` — antes um sucesso da CNDT fechava o disjuntor do ONR e um `TIMEOUT` da CNDT
    sujava o streak dele.
  - **Preparação de API.** `EspecificacaoCndt::limites()` deixa de devolver `null` em `teto_hora`
    (300/h, vazão conservadora da lane) e `timeout_maximo_s` (90 s, pior caso do provider) —
    fecha a §9.5 do playbook. `manifesto()` p50/p95 e os limites passam a ler `config('rpa.cndt.*')`
    (`RPA_CNDT_LATENCIA_P95_S` preenche sem deploy quando o 1º lote real medir). A doc de API já
    sai do pipeline existente (`GeradorOpenApi` + `api_docs`, que leem `EspecificacaoApi` +
    `manifesto()`); o teste "exemplo bate com a fixture" já existe. **Não ligado:** `integravel()`
    segue `false`; quota por token fica para o flip.
  - Testes: `docker/rpa/testes/fundacao.test.js` +5 (lane paralela, teto, não-disputa-serial,
    `filaEstado`, coerência `sessoesMax≥concorrencia`); `tests/Unit/Rpa/CndtDisponibilidadeTest.php`
    (novo, 13); `RpaCndtProviderTest.php` +4 (disjuntor); `CndtFonteTest.php` +1 (`pronta()` com
    disjuntor); `EspecificacaoCndtTest.php` +1 (limites não-nulos); `RpaClientTest.php:125` pinado a
    `--alvo=onr` (o canário virou multi-alvo na F1). `tests/Pest.php` +1 mapeamento (`Unit/Rpa`).
  - 🔴 **Exige rebuild do `oficialdata-rpa`** (`docker/rpa/src` não é bind-mount) — junto do rebuild
    já pendente da F5. Sem commit — árvore de trabalho, Felipe revisa.
  - ⚠️ **Pré-existente, fora do escopo:** `tests/Feature/Api/PrecoCanalApiTest.php` falha em `cndt`
    ("deveria ser grátis no Corporativo", devolve R$ 0,24) — a F4 pôs `cndt` em `CatalogoApisProprias`
    mas não em `fontes_inclusas` do plano Corporativo. Confirmado que a falha independe desta rodada
    (reproduz com `CndtFonte.php` revertido). É item de config comercial, não do RPA.

- **2026-09-02 (F5 — comprovante no resultado da consulta)** — o PDF que o RPA emite e grava no
  volume era baixado, adotado para `comprovantes/{user}/` e registrado em `certidoes`, mas **não
  aparecia no resultado da consulta**: a adoção do `arquivoDoRpa` no `ProcessarConsultaJob` rodava
  DEPOIS do `ResultadoFonte`/`gravar`, então `arquivo_path` nunca entrava no `resultado_dados`
  persistido (só reaparecia via `complementarComRegistro`, quando o lote deixava a chave vazia). A
  adoção subiu para antes do `ResultadoFonte` e passa a espelhar o PDF em `comprovante_arquivo` — o
  card do resultado (`blocoCertidao` → `comprovanteUrl`) ganha o link. Vale p/ CNDT e TJMG. +1 teste
  ponta a ponta (`dispatchSync` + arquivo no volume → `comprovante_arquivo` em `comprovantes/{user}/`).

- **2026-09-01 (F5 — extração do número no Laravel + validador)** — a extração fina do documento
  oficial saiu do RPA. `docker/rpa/src/cndt/emissao.js` para de rodar o regex do número e devolve
  `textoPdf` (streams `FlateDecode` inflados); `RpaCndtProvider::sucesso()` chama
  `CndtFonte::codigoValidador()` sobre esse texto — **a mesma regex canônica que valida o
  documento** (`\d{6,}/\d{4}`; o `{6,}` evita "Lei nº 12.440/2011", datas `dd/mm/aaaa` não casam).
  `CndtFonte implements FonteCodigoNoPdf` (+ `urlValidador()` → página de validação do TST, sem deep
  link). `mapearSucesso()` anexa `validador_url` quando há número;
  `ResultadoDetalhePresenter::blocoCertidao()` mostra "Conferir autenticidade". Selo "Código de
  autenticidade" no card de API pelo `instanceof`. `RpaCndtProviderTest` +4 casos e fakes migrados
  para `textoPdf`; `CndtFonteTest` +3; `cndt.test.js` +1. Consultas Laravel **655 verde**; Pint
  limpo. 🔴 **Falta REBUILD do `oficialdata-rpa`** (junto do commit) — fallback `certidaoCodigo`
  cobre a janela. Sem commit — árvore de trabalho, Felipe revisa.

- **2026-09-01 (F4 — Fase 9, contrato tipado + manifesto + card de API)** — `CndtResultadoV1` é a
  verdade do ramo `rpa_cndt`; `resultado_dados['cndt']` virou `->projetarBloco()`, e o `data[0]` do
  provider virou `->paraProvider()`. `CndtFonte implements FonteComercial` — 1ª fonte do
  `contrato-fonte-comercial.md`; `manifesto()` completo (jurisdição `['BR']` medida, `codigos`
  mapeados ao catálogo 6xx com regra de estorno, `latenciaP50=13s` dos smokes, `p95=null`).
  Marcadores textuais (retry-bounded, síncrona); `FonteCodigoNoPdf` preparado, não implementado
  (F5). Exemplo = fixture única. **Card de API própria** `EspecificacaoCndt` no `CatalogoApisProprias`
  (grupo certidões gratuitas), `integravel()`=false — publica o card, não liga o endpoint.
  **Smoke real** pelo caminho F4 autorizado: `NEGATIVA` nº 73893848/2026, 13,7 s. **27 testes novos**
  (`CndtResultadoV1Test`, `ManifestoFonteTest`, `CndtConsultaV1Test`, `EspecificacaoCndtTest`, +5 em
  `CndtFonteTest`); `RpaCndtProviderTest` 10/10 e `CatalogoApisPropriasTest` 8/8 sem regressão. Pint
  limpo. **Sem commit — árvore de trabalho, para revisão do Felipe.** Handoff renomeado para
  `handoff-cndt-commit-pendente.md` (F4 fechou; só o commit falta — §2 é o inventário).

- **2026-09-01 (F3 — GO-LIVE)** — Produção virou para `rpa_cndt` com OCR `2captcha` e emissão
  ligada. Cache reconstruído em app, workers e scheduler; 3 workers reciclados. Gate desacoplado
  da InfoSimples validado por teste e em runtime (`registrada=true`, `pronta=true`). Canário pós-flip
  14/14, custo R$ 0; diagnóstico inicial `operacional`, sem falhas. Fallback preservado por toggle.
- **2026-09-01 (F3 — código pronto)** — `CndtFonte::pronta()` passou a seguir o provider: no ramo
  `rpa_cndt` o gate é `config('rpa.ativo')` + token (molde de `PesquisaPreviaBensFonte`), no ramo
  `infosimples` segue o herdado. A flip de `consultas.cndt_provider` é o interruptor único. +2
  testes. Falta só o `.env` de prod (`CONSULTAS_CNDT_PROVIDER=rpa_cndt`, `RPA_CNDT_PERMITIR_EMISSAO
  =true`, `RPA_CNDT_OCR_PROVIDER=2captcha`, `RPA_CNDT_ATIVO=true`) + `config:cache` em
  app/worker/scheduler + `queue:restart` — decisão de go-live do Felipe.
- **2026-09-01 (F2 — EMISSÃO PROVADA, R$ 0 de origem)** — Smoke pago autorizado pelo Felipe: 3
  emissões reais no CNPJ `19131243000197` (todas `NEGATIVA`, nºs 73869460/73871062/73871745/2026),
  ledger em [`../../provedores/cndt-tst/smokes.md`](cndt-smokes.md). Achados:
  (a) o PDF do TST **tem texto** num stream `FlateDecode` — `textoDoPdf` (corrigido: só olha streams
  inflados, não o `cru` cheio de ruído do JPEG do brasão) lê classe + nº; (b) 2 bugs do F1 no
  download — `pdfCaminhoLaravel` errado e detecção por presença — corrigidos (CDP download +
  `podeFazerDownload=='true'` / `.erros li`); (c) OCR do CapSolver **~25%** no captcha do TST →
  `RPA_CNDT_OCR_PROVIDER` configurável, **2Captcha** vira o padrão. Instrumento: `cndt:smoke`.
  Fixture `pdf-negativa.pdf` capturada. Testes: node 57/57, Pest novo 20.
- **2026-09-01 (F2 — código no ar, R$ 0)** — Provider + OCR entregues sem gastar: `CapSolver
  ::resolverImagem` (`ImageToTextTask`, espelhado no `TwoCaptcha`), `RpaCndtProvider` (registrado
  no `ProviderResolver`), `CndtFonte::provider()` lendo `config('consultas.cndt_provider')` (default
  `infosimples`, reversível sem deploy), adoção do PDF do volume pelo caminho `arquivoDoRpa` (o
  container passou a devolver `rpa/cndt/…`, não `app/rpa/…`), e `textoDoPdf` com inflação de stream
  `FlateDecode` no container (§3.3, caminho (a)). Node **57/57**, Pest novo **23** (`CapSolverImageTest`
  + `RpaCndtProviderTest`, este exercitando `ProcessarConsultaJob::dispatchSync`). `cndt_provider`
  segue `infosimples` — nada muda em produção. **Falta o smoke pago (§3.6) e `pronta()` (F3).**
- **2026-09-01 (F1 entregue, R$ 0)** — Fundação no ar: seletores `alvos.cndt`, container
  `src/cndt/emissao.js` + 4 rotas (`desafio` funciona, `emitir` travado), `RpaClient` + `config`,
  canário multi-alvo. Suite RPA **52/52**. Canário ao vivo verde: 14 checagens, egress **direto**
  (proxy BR não é necessário), captcha **próprio de imagem** confirmado servido pela origem.
  Fixtures em `assets-privados/referencias/cndt/`. Nada emitido, nada gasto.
- **2026-09-01 (SDD)** — Recon da origem medido a **R$ 0** (curl anônimo): stack (JSF 1.2 +
  RichFaces 3.3.3), fluxo de 5 passos, `GET /api` do captcha próprio, marcadores de tela, entrega
  do PDF por `/emissaoCertidao?pfnc=`. Confirmado que não há API B2B pública do TST para emissão.
  Fases F1–F4 definidas.
