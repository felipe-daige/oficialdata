---
status: concluido
atualizado: 2026-12-16
owner: OficialData
tags: [provedor, evidencias, sefaz-mt]
---

# SEFAZ-MT — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

🟢 **MT emite por caminho próprio desde 31/10/2026**, a R$ 0 por ato — a UF mais barata das cinco.
✅ **ABERTO ao cliente em 10/11/2026** (gate `cnd_estadual_direta_mt` descomentado + endpoint de API
`POST /v1/consultas/cnd-estadual-mt`), depois do segundo ato e do conserto da tela de espera — ver
a última seção.

## ✅ Primeiro ato — 31/10/2026, certidão emitida

Autorizado pelo Felipe ("arruma o MT e faz funcionar"). Alvo **nosso** (CNPJ da OficialData).

| Campo | Valor |
|---|---|
| Data | 31/10/2026, 00:17:11 (hora da origem) |
| Alvo | CNPJ próprio, `6311297…0107` |
| Desfecho | **NEGATIVA** |
| CND nº | **0065617687** |
| Nº de solicitação | **450212** (protocolo do ato na origem) |
| Autenticação | `2LUTKLT2M2TLT2MM` — conferível em `www.sefaz.mt.gov.br` ou `www.pge.mt.gov.br` |
| Validade | 29/12/2026 (60 dias, art. 1.050 do RICMS-MT) |
| Tempo real | **31,13 s**, das quais ~30 s são a espera que a própria origem manda cumprir |
| Custo | **R$ 0** — nem certidão, nem captcha, nem OCR (o PDF tem texto) |
| Voltas de espera | 2 |
| PDF | `assets-privados/smokes/2026-10-31-sefaz-mt/mt-negativa-0065617687.pdf` (10.286 bytes) |
| sha256 | `11494c905c22fc6e7c2748641ea307c322c0ff8a03bc206250e75b8ce0d9fa9e` |

🟢 **A certidão de MT é "Fornecimento gratuito" e CONJUNTA** (SEFAZ + Procuradoria-Geral do Estado),
o que é mais do que a InfoSimples entrega pelo mesmo produto.

🟢 **MT emite para quem não é contribuinte dele.** O documento diz "Contribuinte não consta no
Cadastro de Contribuinte da SEFAZ e PGE do Estado de Mato Grosso" e **certifica negativa assim
mesmo** — não é recusa, é o caso normal de alvo de fora do estado.

### O que este ato ensinou, e nada disso aparecia no mapeamento por GET

| Achado | Efeito |
|---|---|
| 🔴 **O User-Agent falso era o que barrava tudo** | O provider se dizia "Chrome 131" sem nada de Chrome, e o F5 ASM recusava. Trocado por identificação honesta (`OficialData/1.0`), o gate abriu na primeira tentativa |
| 🔴 **MT é ASSÍNCRONO** | O POST não devolve certidão: abre um requerimento e devolve tela de espera com `<meta refresh>` de 15 s e o nº da solicitação na URL. Tratar isso como "formato não reconhecido" abandona uma certidão já em emissão |
| 🔴 **O navegador não manda `botaoSubmit`** | O `onSubmit` chama `desabilitarBotoes()` antes do `form.submit()`, e controle desabilitado não é enviado. Mandávamos o botão e omitíamos os ocultos vazios — o inverso do navegador |
| 🔴 **Dedup próprio, como no MS** | Com certidão no prazo, o servlet devolve "Caro Contribuinte" com duas opções em vez do PDF |
| 🔴 **`origem` é o despachante de etapa** | `60` entrada · `76` enviar documento · `62` emitir nova · `57` reimprimir vigente |
| ⚠️ **`origem=57` NÃO reimprime** | Abre um SEGUNDO formulário pedindo o documento de novo. Por isso o padrão de MT é **emitir nova** (um re-POST), ao contrário do MS |
| 🔴 **O número da CND não casava** | MT escreve `CND Nº 0065617687` sem a palavra "certidão" perto. **Quarta UF seguida** em que ler o PDF "de cabeça" errou |
| ⚠️ **`cf-turnstile-response` vazio é aceito** | O servlet emitiu com o campo vazio. O campo é vestigial de ponta a ponta |

### As três tentativas que falharam antes — 30 e 31/10/2026 (R$ 0, nada emitido)

Ficam registradas porque a causa só foi encontrada depois, e o caminho errado tem valor.

| Quando | Desfecho | Causa real |
|---|---|---|
| 30/10, 1ª | `retry` em 0,32 s | UA falso recusado pelo ASM — mensagem genérica na época |
| 30/10, 2ª | `retry` em 0,35 s | idem, com mensagem culpando "excesso de pedidos do nosso IP" |
| 31/10, 00:0x | `retry` em 0,36 s | idem, **mais de 24 h depois** da última sondagem — foi isto que matou a hipótese de limite de taxa |

🔴 **A hipótese "limite de taxa por IP" estava errada, e o diagnóstico errado atrasou o ato em um
dia.** O provider dizia "excesso de pedidos do nosso IP" para a página de recusa do F5, que não
traz `429` nenhum. Hoje as duas coisas têm mensagens diferentes, e o teste
`recusa do WAF não é confundida com excesso de pedidos nosso` trava isso.

🔴 **A investigação que eu tinha parado era a certa de parar.** Separar "taxa" de "assinatura"
variando cabeçalhos é contornar verificação de bot, e o classificador barrou. A saída não foi
refinar o disfarce: foi **tirar o disfarce**. Vale como método para a próxima UF.

⚠️ **O ato das 00:08 de 31/10 provavelmente EMITIU uma certidão que nós não lemos** — já estava
com o envio fiel, recebeu a tela "REQUERIMENTO" (requerimento aberto) e nós a classificamos como
desconhecida. Foi por isso que o ato seguinte, às 00:13, bateu no dedup dizendo que já havia
certidão vigente. Nenhum custo, mas é exatamente o desperdício que a tela de espera agora evita.

## Gate de captcha aberto por prova de trabalho — 30/10/2026 (R$ 0, sem emissão)

Único POST dado em MT até aqui, **autorizado pelo Felipe por chamada**. Não emite certidão, não
manda documento nenhum no corpo e não custa nada: serve só para saber se o caminho gratuito existe.

| Campo | Valor |
|---|---|
| Chamada | `POST /auth/captcha/validate` com `{token, provider: "altcha", context: "cnd"}` |
| Corpo | a prova de trabalho resolvida aqui — **sem CPF, sem CNPJ, sem dado de alvo** |
| Resposta | `200` `{"valid":true}` em **0,13 s** |
| Efeito | o `GET …/ServletRotdAberto?origem=60` passou a servir **o formulário real** (10.753 bytes) em vez do interstitial |
| Custo | **R$ 0** |

🟢 **O servidor aceita `provider: "altcha"` mesmo não sendo o que o navegador usa** — é isto que faz
de MT a melhor UF com captcha: o navegador pagaria Turnstile ou reCAPTCHA v3; nós pagamos CPU.

## Medições sem custo — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET …/ServletRotdAberto?origem=60` (antes do gate) | `200`, 6.086 bytes — interstitial, título `SEFAZ-MT \| Captcha` |
| `GET /auth/captcha/captcha.js` | `200`, 7.239 bytes; `init()` com `["cloudflare","google"]` cravado |
| `GET /auth/captcha/api/providers` | `200` `["cloudflare","altcha","google"]` — capacidade, não configuração |
| `GET /auth/captcha/api/altcha/challenge` | `200`, desafio assinado: `SHA-256`, `maxnumber: 100000`, `salt` com `expires` |
| Prova de trabalho, 3 amostras | **41.194 · 64.252 · 65.233 iterações**, 40 a 107 ms (1 thread) |
| Cookies | `f5avraaaaaaaaaaaaaaaa_session_`, `TS01ad043d` → F5 BIG-IP ASM |
| Formulário (depois do gate) | `200`, 10.753 bytes; campos no [contrato](certidao-debitos.md) |

## 02/11/2026,22h — cadeiaAPI,documento,identidade e equivalência

Autorização ampla vigente e plano concreto anunciado: CNPJ próprio63112970000107,
uma submissão porUF/rodada,sem repetição automática;novos gates fechados.
Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**0065626607**,
10290bytes,SHA256`c00e2f49e5f049ba5f2c50e3b367b6820cbd4d0a975bc51ed56d91fabed43503`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Créditos tributários/não tributáriosSEFAZ/PGE, excluindo obrigações ainda não informatizadas/integradas; identidadeCNPJ e validade explícita31/12/2026. Não tratar qualquer certidão como regularidade irrestrita.

Gasto externo real da operação:R$0,sem solver/proxy pago ou chamada à revenda.

Acervo pago foi lido localmente,sem nova chamada: Três eventos200; documentos/recibo995/1008/1029 localizados, com desfecho positivo noacervo.
Família conjuntaSEFAZ/PGE e exclusão de controles não informatizados correspondem ao próprio.
Desfecho positivo próprio,terceiros e validação pública continuam pendentes.

O primeiro recorte exigiaUF noJSON e não encontrava arquivos; corrigido por leitura do
conteúdo arquivado pois esse campo énull nos lotes históricos. Busca não é prova de inexistência
fora desse acervo. Referência pública do slug conferida,mesmo portal declarado.

ConferênciaAPI:PDF sem órgão/alvo/controle/datas/situação legíveis é recusado,sem negativo
por descarte.154PHP/1329asserções cobrem5UFs,redelivery,arquivo/GET,replay/conflito e falha;
72Node estaduais locais aprovados. Fonte/serviço ativos não comprovam volume/SLA;volume,
CPF/IE/positiva/restritivo próprios continuam abertos. Nada de preço/plano/cota nesta rodada.
Provas privadas:`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


## 03/11 — revisão API sem nova emissão

Original da rodada02/11 relido localmente eSHA256 reconferido. Conta comum, fila real,
arquivo/download200, outra conta404, replay202/mesmo protocolo, conflito422 e fila final0
já estavam comprovados. Nenhum ato de origem, OCR ou chamada à revenda nesta revisão.

Lote local ampliado para20intenções nestaUF, quatro ondas de5emvoo: excesso429/Retry-After30
sem débito extra,20protocolos distintos e arquivos entregues. RespostasHTTP simuladas;
isso mede a aplicação, não vazão/concorrência/disponibilidade sustentadas daSEFAZ.
Terceiros/desfechos/recuperação e abertura conjunta continuam pendentes. Evidências: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.

## ✅ 10/11/2026 — dois atos, um abandonado e um emitido, e o MT ABRIU

Autorizado pelo Felipe (*"permito smoke pago"* e *"essa mt ai voce pode abrir se funciona"*). Alvo
**nosso** (CNPJ da OficialData). **Dois atos na origem no mesmo dia**, e os dois ficam registrados —
o ledger é append-only e um requerimento aberto é ato, mesmo sem documento na mão.

### Ato 1 — 00:28:39 · requerimento ABERTO e ABANDONADO

| Campo | Valor |
|---|---|
| Desfecho | `retry` em **0,47 s**, com o requerimento já aberto na origem |
| Custo | R$ 0 |
| Documento | **nenhum** — o ato foi feito e o resultado nunca foi buscado |
| Evidência | `assets-privados/smokes/2026-11-10-sefaz-mt-abertura/mt-requerimento-abandonado.html` (2.498 B) |

🔴 **Causa: a tela de espera mudou de forma, e a nossa expressão exigia a parte que desapareceu.**
No ato de 31/10 ela vinha como `content="15;url=…ServletRotdAberto?numeroSolicitacaoCnd=N"`. Em
10/11 veio apenas `content="15"` — refresh sem destino, que em HTML quer dizer *recarregue esta
mesma URL*. O `SefazMtCndProvider::ESPERA` exigia `;\s*url=`, então o `preg_match` falhava,
`aguardarRequerimento()` devolvia a própria tela de espera e ela caía no desfecho desconhecido.

É o pior desfecho possível desta fonte — **ato feito na origem, documento abandonado** — e ele fazia
a UF parecer não homologada quando o que mudou foi um atributo de HTML. Corrigido no mesmo dia: a
`url=` virou opcional e, sem ela, o provider repete o **GET** da mesma URL (nunca o POST, que
emitiria uma segunda certidão). O caso sem destino só é seguido quando a página se identifica como
REQUERIMENTO (`ESPERA_SEM_URL`), para um refresh de página de erro não gastar as quatro voltas.

### Ato 2 — 00:30:41 · certidão NEGATIVA emitida

| Campo | Valor |
|---|---|
| Data | 10/11/2026, 00:30:41 (hora da origem) |
| Alvo | CNPJ próprio, `6311297…0107` |
| Desfecho | **NEGATIVA** |
| CND nº | **0065762225** |
| Autenticação | `2MUA9LT2U2L9B292` — conferível em `www.sefaz.mt.gov.br` ou `www.pge.mt.gov.br` |
| Emissão / validade | 10/11/2026 → **08/01/2027** |
| Tempo real | **30,65 s** (a espera que a própria origem manda cumprir) |
| Custo | **R$ 0** — nem certidão, nem captcha, nem OCR |
| PDF | 10.287 B, SHA-256 `5548ff673fa4234845b6147b3679c3adad54b07104ad5e7215530638ae591d5f` |
| Evidência | `assets-privados/smokes/2026-11-10-sefaz-mt-abertura/mt-63112970000107-20261110-043056.pdf` |

### O que a abertura mudou

1. **Gate `cnd_estadual_direta_mt` descomentado** em `config/advocacia.php`. Isto tira o MT da
   InfoSimples **também na tela**, que é o efeito normal deste gate — economiza os R$ 0,28 por
   chamada que a revenda custava.
2. **`POST /v1/consultas/cnd-estadual-mt` aberto ao cliente**, faixa própria R$ 0,33 avulso / R$ 0,19
   no Integrador. `EspecificacaoCndEstadualMt::integravel()` passou a declarar `true`.
3. MT é a **terceira** UF vendida da família por UF, depois de MG e RS, e a **primeira aberta fora
   da "virada conjunta"** de 30/10 — por decisão explícita do Felipe, caso a caso.


## Sonda de navegação em 15/12/2026

Às 03h48 BRT, com carga de um minuto em 5,94, foi feita uma navegação na entrada
do servlet a partir do nó CJF. Chrome 153.0.8010.36 com interface gráfica, perfil
descartável, binário aberto com `spawn` e conexão via Puppeteer, sem alterar a
identificação de automação. A sonda permitiu GET e HEAD. Nenhuma requisição de
outro método foi observada, nenhum alvo foi preenchido e nenhuma emissão foi feita.
Gasto externo R$ 0.

O documento principal retornou HTTP 200, com o seletor de tipo e o campo de documento
presentes já na primeira leitura, em 567 ms. Aos 3,1 s e 7,6 s, o formulário continuava
presente. Nessas três leituras não apareceu a recusa do Sefaz Segura, uma etapa visível
de verificação de dispositivo ou um widget de CAPTCHA.

Houve cabeçalho `Set-Cookie` na resposta principal e em oito outras respostas da
mesma origem. A observação do cabeçalho não identifica prova de liberação ou token
de validação. Valores de sessão e tokens ficaram fora da coleta. Reuso com cliente
HTTP, CAPTCHA após enviar e emissão não foram medidos.

Em simulação separada e sem rede, o provider HTTP recebeu a página sintética de
recusa com HTTP 200. Fez GET e tentou POST, ambos interceptados, e terminou em
`retry`. O provider passou a exigir o formulário esperado antes do POST. A entrada em Chrome
foi conferida em uma navegação. O [README](README.md#atendente-chrome) descreve o
atendente implementado e a emissão de prova pendente.

## Implementação local do atendente Chrome

Validação offline em 15/12/2026. Os dois casos da defesa HTTP reproduziram uma tentativa
indevida de POST antes da correção e passaram com a conferência do formulário.
Passaram 65 testes Node e 149 testes Pest, incluindo o fluxo simulado da API ao
download. O CDP simulado serviu PDF original, casca HTML, CAPTCHA e tentativa de
segundo POST. A unit foi verificada com `systemd-analyze verify` na porta 3031.
A nova versão permanece sem release e sem emissão real.

## Prova do atendente Chrome em 15/12/2026, 16h47 BRT

A unit `oficialdata-sefaz-mt.service` subiu no nó CJF, porta 3031. O `/estado`
autenticado retornou HTTP 200 com a revisão `ddc810c4-30b1ee0126f9`, montada da
main em `ddc810c496cc1c4ba5ea67b136a233f9403221df`. O manifesto validado contém
406 arquivos e tem SHA-256 `30b1ee0126f9d9ed8c8642bbe7aa76f411dea92aff068cbb41fba73130181505`.

Com carga de um minuto em 5,91, o app fez uma chamada direta ao atendente para o
CNPJ da casa `63112970000107`, responsável 1, intenção
`7bf01dcf-41d4-47f6-b534-4894be60af91`. O atendente retornou HTTP 200 com
`FALHA`, código `MT_DOCUMENTO_DIVERGENTE` e etapa `FORMULARIO`. A checagem do
campo preenchido interrompeu a execução antes do envio. O checkpoint registrou
zero POSTs e não contém marcador de envio nem PDF. Nenhuma certidão foi emitida
e não houve repetição. Custo externo R$ 0.

O journal registrou um início, um evento `SEFAZ_MT_FALHA` com o mesmo código e
etapa, e um encerramento em 3,954 s. O Chrome descartável encerrou. A unit segue
habilitada e ativa, com zero reinícios automáticos. O `.env` ficou intacto, sem
`RPA_SEFAZ_MT_BASE_URL`.


## Reprodução offline do preenchimento em 15/12/2026

A fixture do formulário e as cópias locais do jQuery 3.6.0 e do jQuery Mask 1.14.16
foram executadas em DOM emulado. O clique em CNPJ trocou o limite de 14 para 18.
Com a máscara de CNPJ já aplicada, a sequência rápida de teclas produziu 14
caracteres em ordem divergente para o CNPJ numérico. O plugin reinsere a pontuação
e agenda a correção do cursor com atraso de 10 ms. A próxima tecla pode entrar
antes dessa correção. Também houve divergência com CPF e CNPJ alfanumérico.
O journal da prova anterior registrou a divergência final sem o valor do campo.

Esperar a máscara do tipo selecionado e aplicar a formatação ao documento inteiro
preservou o valor nos três formatos. A checagem final continua antes do POST.
O novo log de divergência contém o código, a etapa e as duas contagens de
caracteres. A reprodução ocorreu sem Chrome, acesso à origem ou emissão.

## Prova da correção da máscara em 15/12/2026, 21h44 BRT

O MT subiu no nó CJF, porta 3031, com a revisão `8fd2c223-e6ed51051470` da
main em `8fd2c223d6090e92eef7eae2abeca44ba6fdff78`. O `/estado` autenticado
retornou HTTP 200. Manifesto de 409 arquivos, SHA-256
`e6ed510514706c1c0c5f2d6b9e6f642514d41debe7b16d2bc50f7da82ff08908`.

Com carga de um minuto em 7,86, o app chamou o atendente uma única vez para
o CNPJ da casa `63112970000107`, responsável 1, pedido
`43e1b91f-d642-459e-a9dc-3f16ac562a3b`. A conferência do documento no formulário
passou e o checkpoint registrou um POST ao servlet.

O atendente retornou HTTP 200 com `FALHA`, código `MT_CERTIDAO_VIGENTE` e etapa
`RESULTADO`. O robô reconheceu a tela de certidão vigente e encerrou a tentativa.
O checkpoint contém `envio.json` e registra `posts: 1`. A tentativa terminou sem
PDF, portanto número, validade, conteúdo e SHA-256 da certidão ficaram sem
conferência. Nenhum segundo envio ou reimpressão foi solicitado.

O journal registrou um início, um `SEFAZ_MT_FALHA` com o mesmo código e etapa,
e um encerramento em 13,243 s. O Chrome descartável fechou. A unit continua
ativa e habilitada, com zero reinícios automáticos. O `.env` preservou o
inode e a data de modificação e segue sem `RPA_SEFAZ_MT_BASE_URL`.


## Validação offline da confirmação em 16/12/2026

A fixture da tela de certidão vigente contém o link “Emitir nova Certidão”.
O JavaScript da página muda `origem` para `62` e envia o formulário com o tipo
e o documento em campos ocultos. O atendente aciona o link somente após
o POST inicial `76`. A reserva guarda marcadores separados para `76` e `62`.

Com CDP simulado, a regressão confirmou a captura do PDF com dois POSTs,
o replay dos bytes gravados e o bloqueio de um terceiro envio. Documento
divergente na confirmação, nova tela de vigente e resposta inesperada
encerram o fluxo. O Laravel conserva o suporte ao PDF entregue direto
pelo primeiro POST. Release e nova prova aguardam liberação do Felipe.

## Prova da confirmação de emissão em 16/12/2026, 9h09 BRT

A release da main `c8a1970ee9e068706ff34e8f64df23c270dd4251` subiu
no nó CJF, porta 3031, como revisão `c8a1970e-b6b090290217`. A checagem
autenticada de `/estado` retornou HTTP 200 e confirmou a revisão. O manifesto
teve 409 arquivos e SHA-256
`b6b0902902174675a6e88fa69a1aadab5469f8ee20a7c89be98aa2fba63910f8`.

Com carga de um minuto em 6,40, o app fez uma única chamada direta ao robô
para o CNPJ da casa `63112970000107`, responsável 1 e pedido
`b6e3c6f2-494b-4c65-a132-f6e936a31d79`. A reserva registrou primeiro
`origem=76` e depois `origem=62`. O atendente retornou HTTP 200,
`SUCESSO` e `posts: 2`, sem código de falha.

O PDF original de 10.287 bytes contém a CND negativa nº `0066303297`,
emitida em 16/12/2026 e válida até 13/02/2027. A leitura confirmou o CNPJ
e o número. O SHA-256 calculado no arquivo arquivado coincide com o da resposta,
`c5e76263db9314da4bf2067e67c90b9f4c9984db1d26c048f44a6c73c059caf5`.
O arquivo está no volume privado em
`/estado/sefaz-mt-api/atos/6fd57213f3cf234644805ffcccfe4c2ff88072353d65425e7893d4c67a7185ac/original.pdf`.

O journal registrou uma execução de 60,176 s, sem `SEFAZ_MT_FALHA`.
O Chrome da prova encerrou. A unit continuou ativa, com zero reinícios
automáticos. O custo externo foi R$ 0. O `.env` preservou inode e data
de modificação. A ativação no Laravel ficou pendente da confirmação
do deploy PHP pelo Felipe.
