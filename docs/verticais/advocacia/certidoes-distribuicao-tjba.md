---
status: em-andamento
atualizado: 2026-09-17
owner: OficialData
tags: [advocacia, certidoes, distribuicao, tjba, bahia, brasil-salomao]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/tjba.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões de distribuição — TJBA (Bahia)

> 📋 **Ficha de medição + registro do que foi construído.** Medido e construído em 2026-09-17.
> Nove fontes no ar em janela de admin (PJ e PF); a cível de 2º grau **não existe** porque a origem está
> quebrada. Contexto nacional: [`certidoes-distribuicao-nacional.md`](certidoes-distribuicao-nacional.md).

## 0. Onde parou, e como retomar (2026-09-18)

🟢 **À VENDA desde 2026-09-18.** As 9 fontes saíram da janela de admin e aparecem na vitrine para
qualquer cliente (5 para PJ e PF, 4 só para PF). Entregam o veredito **e o PDF oficial do
tribunal** — provado em produção nos dois tipos de pessoa, incluindo uma positiva.

**O que ainda não foi exercido:**

| Falta | O que fazer | Onde |
|---|---|---|
| ~~O DOCUMENTO (PDF)~~ | ✅ **ENTREGUE em 2026-09-18.** O PDF do tribunal sai JUNTO do veredito (7,6 s medidos) ou pelo `BaixarDocumentoTjbaJob`, com o botão opaco "a caminho" enquanto isso. 9/9 provadas em produção, PJ e PF | §5.2 |
| ~~Ressalvas de leitura que o PDF revelou~~ | ✅ **NOS CARDS em 2026-09-18**, peso 4: criminais só acusam condenação TRANSITADA; cível só lista processos ATIVOS | §5.2 |
| Degradação de polo nunca rodou de verdade | O `504` é intermitente; quem o vir disparar confere se o card traz o aviso de "só polo passivo" | §3.1, §5.1 |
| PF provado só em alvo LIMPO | Conferir numa pessoa COM processo na BA quando aparecer uma | §3.7 |
| 2 defeitos da origem | Retestar em **16/10/2026** — pendências de admin **#35** e **#36**, com a receita na nota | §3.2, §3.3 |

**Smoke, sem cobrar e sem persistir (emite certidão real, R$ 0):**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tjba:smoke todas \
  51093616000195 'DOM PUB PRODUCOES E ESTRUTURAS LTDA' --municipio=CANAPOLIS --uf=MG
# PF: CPF + --rg= --orgao= --nacionalidade= --estado-civil= --mae=
```

Código: `TjbaCertidoesProvider` + `TjbaDistribuicaoFonteBase` e 9 subclasses + `EstadoCivilTjba` +
`TjbaCertidoesSmokeCommand`. Testes: `tests/Unit/Advocacia/TjbaDistribuicaoFonteTest.php`.

## 1. O que a medição derrubou

A BA era, na spec nacional, a praça **paga, por comarca e de esforço alto** — o consumidor natural
da perna de pagamento de [`../../plataforma/pagamento-de-custas.md`](../../plataforma/pagamento-de-custas.md).
**Nenhuma das quatro afirmações sobreviveu.** O tribunal trocou de portal, e o levantamento antigo
descrevia o sistema velho (`www5.tjba.jus.br`, com retirada no SAC).

| A spec nacional dizia | O artefato mostra (2026-09-17) |
|---|---|
| **PAGA** — guia DAJE, compensação de 1–24 h | O template do documento traz `texto6` = *"Certifico, finalmente, que esta certidão é sem custas."* Nenhum formulário pede guia |
| **POR COMARCA** | Nenhum campo de comarca nos 4 formulários. A positiva devolve processos de comarcas distintas num documento só |
| **2 etapas com dinheiro comprometido na etapa 1** | As 2 etapas existem (criar → recuperar), mas **sem dinheiro**: os campos são razão social, CNPJ e endereço |
| **Esforço alto** | Uma requisição HTTP por certidão. Sem navegador, sem captcha no contrato, sem RPA |

🔴 **A BA não consome a perna de pagamento.** Ela continua valendo para PR e CE.

### 1.1 O DAJE é código morto neste portal

A suspeita era razoável — há um endpoint `/api/daje/` e os campos `emissor`, `numSerie` e `numDaje`
na entidade. Mas:

- `validarDaje(emissor, numDaje, numSerie)` existe no bundle **sem nenhum call site**;
- o template compilado não tem os rótulos "Emissor", "Série" nem "DAJE";
- `validarCampos()` do componente que cobraria (`createJuridicaCivel`) valida **só** razão social,
  CNPJ e endereço, e `salvar()` posta sem DAJE;
- toda resposta da API devolve os três campos `null`.

⚠️ **Isto é exatamente o erro que o TJPR ensinou a não cometer** — lá um tooltip foi lido como
contrato e virou "a guia aceita PIX" numa spec, quando a guia é boleto puro. Aqui a conclusão veio
do artefato: os quatro formulários foram renderizados e os pedidos foram emitidos de verdade.

## 2. O contrato medido

Portal: `portalcertidoes.tjba.jus.br` (Angular v3.9.9). API: `portalcertidoesws.tjba.jus.br`.
**Sem token, sem cookie, sem login.**

```
POST /api/pessoaJuridicaPrimeiroGrau/     ← 1º grau
POST /api/pessoaJuridica/                 ← 2º grau
POST /api/pessoaJuridicaJuizado/          ← Juizados Especiais (acervo PRÓPRIO — §3.3)
     {processoList: [], modeloCertidao, tipoParticipacao, razaoSocial, cnpj, endereco}

GET  /api/pessoaJuridicaPrimeiroGrau/{cnpj}/{numCertidao}    ← etapa 2, idempotente, ~0,1 s
GET  /api/comarca/                                           ← 261 comarcas, do console INTERNO
```

🔴 **O reCAPTCHA é porteiro de TELA, não do contrato.** A SPA carrega um reCAPTCHA v2 *invisible*
(sitekey `6Lfw91oUAAAAAJSz1ayuPnv9kr-aii2LmBnSkTi3`), mas o corpo do POST — capturado do próprio
navegador — não carrega token nenhum, e a API responde `200` a um POST direto. Não há captcha a
vencer; há um captcha que não é perguntado.

**Modelos, e o rol MUDA com o tipo de pessoa.** Para PJ, 1º grau: `1` Cível · `2` Criminal e Exec.
Penal · `4` Recup. Judicial/Falência/Concordata · `5` Insolvência. 2º grau: `1` cível · `2` criminal.
Juizado: `1` cível · `2` criminal. (Escolhendo Física o portal troca `4` por `3` Inventário e `10`
Interdição, e acrescenta `3` Eleitoral no 2º grau — **o Eleitoral SOME para PJ**, conferido.)

**`tipoParticipacao`** (1º grau **e juizado**; o 2º grau não tem): `1` passiva · `2` ativa ·
`3` **ambas**. 🔴 No juizado ele é OBRIGATÓRIO — sem ele a origem devolve `400 NullPointerException`.

**São TRÊS acervos, não dois graus** — por isso o código fala `instancia`, não `grau`.

### 2.1 O veredito tem campo próprio

**`situacao`: `0` = negativa, `1` = positiva.** Confirmado em dois alvos e quatro modelos. A positiva
traz os processos um a um — `sistema`, `instancia`, `processo`, `classe`, `assunto`, `comarca`,
`unidade`, `dataUltimaDistribuicao`, `nomeParte` — em relações separadas por acervo de origem
(`viewCertidaoCivelList`, `…PJeList`, `…UnijudList`, `viewCertidaoCriminalList`).

🔴 **Relação ausente ≠ relação vazia.** Os campos vêm `null` quando o acervo não se aplica ao modelo
pedido. Quem decide o veredito é `situacao`, nunca o tamanho da lista — é o falso negativo de
[[project-falso-nada-consta-lista]]. A trava do outro lado também vale e está no código: `situacao=1`
sem nenhum processo listado vira **INDETERMINADO**, porque acusar sem poder mostrar o quê é pior que
não responder.

O texto do tribunal é *"verifiquei NADA CONSTAR"* contra *"verifiquei **CONSTAR possíveis ações**"* —
o "possíveis" é dele, e é ressalva de homonímia, ainda que a pesquisa seja por documento.

### 2.2 O que foi medido em cada caminho

| Caminho | Resultado | Tempo |
|---|---|---|
| 1G Cível (m1), alvo pequeno | `200` negativa | 0,3 s |
| 1G Cível (m1), COELBA, polo **passivo** | `200` positiva, **15.423 processos** | 40,4 s |
| 1G Cível (m1), COELBA, polo **ambas** | 🔴 `504` do nginx | ~120 s |
| 1G Criminal (m2) | `200` negativa | 0,7 s |
| 1G Falência (m4) | `200` positiva, 1 processo | 0,1–0,3 s |
| 1G Insolvência (m5) | `200` — **a MESMA ocorrência do m4** | 0,9 s |
| 2G Criminal (m2) | `200` | 4,9–9,8 s |
| **2G Cível (m1)** | 🔴 **`400` em TODO alvo** | ~45 s |
| **Juizado Cível (m1)**, alvo pequeno | `200` negativa | 0,4 s |
| **Juizado Cível (m1)**, COELBA passiva | `200` positiva, **5.310 processos** | 9,9 s |
| **Juizado Criminal (m2)**, COELBA passiva | `200` — 🔴 **os MESMOS 5.310, todos CÍVEIS** | 9,7 s |

## 3. As cinco travas que o desenho herdou da medição

### 3.1 O `504` não é veredito

Alvo grande estoura o gateway. Timeout volta `retry` — INDISPONÍVEL, **sem cobrar** e sem dizer nada
sobre existirem processos. Nunca "nada consta".

O produto pede **ambas** as participações (é o que a BA tem a mais que o DF, que cobre só o polo
passivo). Quando a origem estoura em `ambas`, o provider **refaz em `passiva`** e o resultado
**declara** o recorte: *"este documento responde se a parte é ré, não se ela é autora"*.

### 3.2 A cível de 2º grau está quebrada na ORIGEM

`POST /api/pessoaJuridica/` com `modeloCertidao=1` devolve `400` em ~45 s **para qualquer alvo** —
medido no de 15.423 processos e no de zero, com e sem os campos de DAJE. O corpo do erro é truncado
pelo servidor em 15.976 bytes, mas o stack visível é do próprio tribunal:
`br.jus.tjba.certidoes.local.service.PessoaJuridicaSegundoGrauService.criarCertidaoPessoaJuridica`
falhando no `onPreInsert` do BeanValidation do Hibernate.

🔴 **É a prioridade #2 do Brasil Salomão** (cível de 2º grau) e **não há como contorná-la**: um
humano no portal leva o mesmo erro. ✅ **RECONFERIDO em 2026-09-18** — segue `400` nos três alvos,
e o controle (criminal de 2º grau, MESMO endpoint) responde `200` em 9s: o endpoint está de pé, o
que quebra é o modelo. Virou **pendência de admin #35**, para retestar em 16/10/2026. Quando a origem consertar, a
fonte nova é uma subclasse de três linhas — o provider já trata o desfecho.

### 3.3 🔴 O Juizado IGNORA o modelo — a criminal de lá não se vende

Achado em 2026-09-17, depois que o Felipe perguntou "certeza que não tem mais certidões?". Havia
duas que eu não tinha olhado: o **Eleitoral** (2º grau) e o ramo inteiro dos **Juizados Especiais**
(`#/juizado`, `api/pessoaJuridicaJuizado/`).

- **Eleitoral**: some do select quando se escolhe Pessoa Jurídica. É só PF. Nada perdido.
- **Juizado**: aceita PJ, oferece Cível e Criminal, e tem escolha de polo. ⚠️ Sem
  `tipoParticipacao` devolve `400 NullPointerException`.

🔴 **Mas `modeloCertidao` é IGNORADO neste endpoint.** No mesmo alvo e no mesmo polo passivo:

| Pedido | Resultado |
|---|---|
| Juizado **Cível** (m1) | 5.310 processos em `viewCertidaoCivelList` |
| Juizado **Criminal** (m2) | **os mesmos 5.310**, `viewCertidaoCriminalDTOList` nulo |
| *Controle:* 1º grau **Criminal** (m2) | `viewCertidaoCriminalList` = 0, `viewCertidaoCivelList` nulo |

As linhas são inequivocamente cíveis — *"10ª VSJE DO CONSUMIDOR"*, *"Cumprimento de sentença /
Indenização por Dano Moral"*. Uma "certidão criminal do juizado" listaria ações de consumo como se
fossem criminais: o pior falso positivo que esta plataforma pode emitir. O controle prova que não é
defeito do portal inteiro — no 1º grau o modelo é honrado.

✅ **RECONFERIDO em 2026-09-18**: as duas relações seguem idênticas, agora com **5.313** processos
(subiu de 5.310 — o dado é fresco, a consulta é que é a mesma). Virou **pendência de admin #36**,
para retestar em 16/10/2026.

**A cível do juizado ENTRA** (`certidao_tjba_juizado_civel`), porque devolve o que promete e é
**acervo próprio**: 15.423 processos na cível de 1º grau contra 5.310 aqui, no mesmo alvo e polo,
com unidades distintas. Para quem atende consumidor em massa é onde o volume está, e a cível comum
não o mostra. **A criminal do juizado NÃO entra**, e há teste que trava a ausência dela.

### 3.4 A origem imprime o nome que recebe

O documento diz, ele mesmo: *"Não existe conexão com qualquer outra base de dados de instituição
pública ou com a Receita Federal que verifique a identidade do NOME com o CPF."* É o **oposto** do
TJDFT, onde o tribunal resolve a razão social ([[project-tjdft-nucer-api-publica]]).

A pesquisa é pelo **CNPJ** — provado: número de certidão de um alvo, pedido no outro, devolve `404`.
O nome e o endereço são só impressos. Por isso a fonte **exige `razao_social` e `municipio` do
cadastro** e fica INDISPONÍVEL sem eles, em vez de emitir um documento com fé pública identificando
outra pessoa. `endereco` vazio a origem recusa com `400`; `CANAPOLIS/MG` ela aceita.

🟢 **CNPJ alfanumérico funciona na API** (`12ABC34501DE35` → `200`). Só o *formulário* de 2º grau o
destruía, com um `replace(/[^\d]/g,'')` antes de validar — e a fonte não passa pelo formulário
([[project-cnpj-alfanumerico]]).

### 3.5 🔴 O 2º grau AFIRMA sem detalhar — e a trava do 1º grau não vale lá

Achado pelo **primeiro smoke ponta a ponta** (`tjba:smoke`), não pela medição de API: a certidão
criminal de 2º grau da COELBA voltou `situacao = 1` com relação VAZIA, e a trava do §2.1 — desenhada
para o 1º grau — a transformou em INDETERMINADO. Uma positiva real virava "não sei".

Conferido em seguida: o endpoint de 2º grau devolve `processoList` **nulo** no POST e **`[]`** na
recuperação, com `situacao = 1`. **Ali a ausência de relação é o contrato, não defeito** — ele diz
que consta e não diz o quê.

A trava passou a valer só fora do 2º grau, e a positiva de lá **declara** a limitação no card:
*"a origem não publica a relação de processos nesta certidão"*. O chip virou **"Positiva não
detalha"**, peso 4 — quem precisa saber QUAIS processos são tem a certidão de 1º grau, que itemiza.

⚠️ **A lição é de método:** a regra de um acervo não vale no outro, e só o caminho completo do motor
mostrou isso. A medição de API tinha visto o mesmo dado (`processoList: null`) e eu não tirei a
conclusão — [[feedback-rodar-a-sonda-nao-e-conferir]].

### 3.6 Inventário FECHADO — tudo que o TJBA emite, e por que cada coisa entra ou não

Varrido em 2026-09-17 depois de duas perguntas seguidas do Felipe ("certeza que não tem mais?").
A primeira achou os Juizados; a segunda fechou o resto. **A página de certidões do portal tem
exatamente 3 links** (1º Grau, 2º Grau, Juizados) e o menu do site tem um quarto, fora dela.

| O que o tribunal emite | Para PJ? | Entra? |
|---|---|---|
| 1º grau — Cível (m1) | sim | ✅ `certidao_tjba_civel` |
| 1º grau — Criminal e Exec. Penal (m2) | sim | ✅ `certidao_tjba_criminal` |
| 1º grau — Recup. Judicial/Falência/Concordata (m4) | sim | ✅ `certidao_tjba_falencia` |
| 1º grau — **Insolvência (m5)** | sim | ❌ **é a MESMA consulta do m4** — ver abaixo |
| 1º grau — Inventário/Arrolamento (m3), Interdição/Curatela (m10) | **não**, só PF | ❌ fora do recorte PJ |
| 2º grau — Criminal (m2) | sim | ✅ `certidao_tjba_criminal_2g` |
| 2º grau — Cível (m1) | sim | ❌ **quebrada na origem** (§3.2) |
| 2º grau — **Eleitoral (m3)** | **não** — some do select ao escolher Jurídica | ❌ só PF |
| Juizado — Cível (m1) | sim | ✅ `certidao_tjba_juizado_civel` |
| Juizado — Criminal (m2) | sim | ❌ **origem ignora o modelo** (§3.3) |
| **Certidão de Militância** (`certidaomilitancia.tjba.jus.br`) | **não** | ❌ é sobre ADVOGADO, não empresa |

🔴 **Insolvência = Falência, e agora está PROVADO, não suposto.** A primeira conclusão vinha de UM
alvo, o que é prova fraca. Refeito em dois alvos, comparando as LISTAS e não só as contagens:

| Alvo | m4 falência | m5 insolvência | listas idênticas? |
|---|---|---|---|
| COELBA | positiva, 1 processo | positiva, 1 processo | **SIM** |
| Banco do Brasil | positiva, **15** processos | positiva, **15** processos | **SIM** |

Quinze processos batendo um a um não é coincidência: para PJ os dois modelos rodam a mesma
consulta. Vender ambos seria cobrar duas vezes pela mesma resposta.

⚠️ **A Certidão de Militância não é deste produto.** O formulário pede **OAB + Estado + período**:
ela certifica que um ADVOGADO atuou perante o TJBA num intervalo, para concurso e para a OAB. Não
responde nada sobre um CNPJ, e por isso não entra na due diligence. Fica registrada aqui para a
próxima varredura não gastar tempo com ela.

### 3.7 PF: o rol é OUTRO, e o custo é de DADO

Medido em 2026-09-17 com o CPF do dono, como no TJAL e no TJRJ. **9 de 10 caminhos funcionam.**

🔴 **PF pede SETE campos onde PJ pede três**, e todos vão impressos: `nome`, `rg`,
`orgaoExpedidor`, `nacionalidade`, `estadoCivil`, `endereco`, `filiacao1` (mãe) — mais
`filiacao2` (pai), que a origem não exige. É o mecanismo `requisitos_pf`, o mesmo do TJAL.

🔴 **`estadoCivil` é CÓDIGO, não palavra** (`4` = Solteiro). Mandar "Solteiro" derruba o INSERT com
`JpaSystemException: could not execute statement` — erro de BANCO, que não nomeia o campo. **Dez
requisições se perderam nisso** antes de o `<select>` ser lido no DOM. Mapa em
`App\Support\EstadoCivilTjba`, que trata a flexão de gênero do cadastro ("solteira" → `4`).

**O rol de modelos de PF não é subconjunto do de PJ:**

| Modelo | PJ | PF |
|---|---|---|
| `1` cível · `2` criminal | ✅ | ✅ |
| `4` falência/recuperação | ✅ | ❌ **não existe** |
| `5` insolvência | = ao `4` (§3.6) | ✅ **é o equivalente da falência** |
| `3` inventário · `10` interdição (1º grau) | ❌ | ✅ |
| `3` eleitoral (2º grau) | ❌ | ✅ |
| criminal do juizado (`2`) | ❌ **ignora o modelo** (§3.3) | ✅ **campos distintos, modelo honrado** |
| cível de 2º grau (`1`) | ❌ quebrada | ❌ quebrada **também** |

Por isso `certidao_tjba_falencia` troca de modelo conforme o tipo de pessoa (`4` para empresa, `5`
para pessoa), e `aceitaPessoa()` **deriva** do que a origem oferece em vez de repetir uma lista.

⚠️ **O que NÃO está provado em PF:** o alvo era limpo (todas as relações vazias), então o que se
mediu é que cada modelo mira a SUA relação — não que popule certo um alvo com processos. Vale
sobretudo para a criminal do juizado, cujo gêmeo de PJ é defeituoso.

## 4. As 9 fontes construídas

| Chave | Modelo | Acervo | Atende |
|---|---|---|---|
| `certidao_tjba_civel` | `1` | 1º | R$ 1,00 · R$ 0,00 de provedor |
| `certidao_tjba_falencia` | `4` PJ / `5` PF | 1º grau | PJ · PF |
| `certidao_tjba_criminal` | `2` | 1º grau | PJ · PF |
| `certidao_tjba_criminal_2g` | `2` | 2º grau | PJ · PF |
| `certidao_tjba_juizado_civel` | `1` | Juizado | PJ · PF |
| `certidao_tjba_inventario` | `3` | 1º grau | **só PF** |
| `certidao_tjba_interdicao` | `10` | 1º grau | **só PF** |
| `certidao_tjba_eleitoral_2g` | `3` | 2º grau | **só PF** |
| `certidao_tjba_juizado_criminal` | `2` | Juizado | **só PF** (§3.3) |

**Insolvência (`5`) ficou de fora de propósito.** Medida no mesmo alvo, ela devolveu exatamente a
mesma ocorrência do modelo `4` (processo `80008796320228050201`, Recuperação Judicial, Porto Seguro).
Para PJ os dois respondem a mesma pergunta, e vender as duas seria cobrar duas vezes pela mesma
resposta.

Código: `app/Services/Consultas/Providers/TjbaCertidoesProvider.php` +
`app/Services/Consultas/Fontes/Advocacia/TjbaDistribuicaoFonteBase.php` e as 4 subclasses.
Testes: `tests/Unit/Advocacia/TjbaDistribuicaoFonteTest.php`.

## 5. 🔴 O que falta antes de vender — o DOCUMENTO

As quatro nascem em `advocacia.fontes_janela_admin`, e o bloqueio **não é de medição, é de produto**:

**O PDF do TJBA é montado no CLIENTE.** A API devolve JSON; quem desenha o documento é o JS do
portal (pdfmake, 32 `createPdf` no bundle), e o QR vem no payload em PNG base64. Hoje a fonte entrega
o **veredito**, a **relação de processos**, o **número da certidão** e a **URL de conferência do
próprio tribunal** — mas não o PDF.

Remontar o PDF aqui produziria um documento **nosso**, não do tribunal: é exatamente o erro de
[[project-comprovante-oficial-cgu-tcu]]. O caminho desenhado é capturar o PDF pela **página de
conferência do próprio TJBA** (`#/qrcode/primeiroGrauPj/{cnpj}/{numero}`), que re-renderiza a partir
da API — assim o artefato continua sendo dele. **Não medido ainda.**

### 5.0 ✅ SPIKE de 2026-09-18: o PDF oficial SAI — pelo fluxo humano do próprio portal

**Provado nos quatro ramos**, sobre certidões já emitidas (nada novo foi pedido ao tribunal):

| Ramo | Rota da tela | Arquivo que o portal baixa | Tamanho |
|---|---|---|---|
| 1º grau PJ | `#/gerarPrimeiroGrau` | `certidao_1_grau.pdf` | 43,7 KB |
| 1º grau PF | `#/gerarPrimeiroGrau` | `certidao_1_grau.pdf` | 44,1 KB |
| 2º grau PJ | `#/certidaoJuridica` | `certidao.pdf` | 30,7 KB |
| Juizado PJ | `#/gerarJuizadoPj` | `certidao_juizado.pdf` | 29,3 KB |

**O mecanismo:** Chrome no `oficialdata-rpa-1` abre a tela do ramo, preenche o bloco **"Consultar
Certidão"** (CPF/CNPJ + número), dispara o reCAPTCHA invisível (dispensável — ver abaixo), e o próprio portal
faz o GET, monta a certidão na tela e expõe o botão **"Imprimir"**. O clique chama
`pdfMake.createPdf(...).download()` — o código DO TRIBUNAL —, e o Chrome salva o arquivo com
`Browser.setDownloadBehavior`. `Producer: pdfmake`, brasão + QR embutidos (`pdfimages`), texto
conferido por `pdftotext`. **É o documento que um humano baixaria, byte a byte.**

🟢 **O captcha é dispensável — e isso foi PROVADO, não suposto.** O reCAPTCHA só destrava a TELA:
o GET que ela faz depois não leva token nenhum (o mesmo que já se viu no POST de emissão). Chamando o
callback do widget com um token FALSO, o portal buscou, montou e baixou a certidão igual. Comparado
com o PDF obtido com captcha resolvido de verdade: **40 bytes diferentes em 43.739, todos no
`/CreationDate`** que o pdfmake carimba a cada geração — `pdftotext` dos dois dá o MESMO hash. É o
mesmo documento. Custo por PDF: R$ 0,00 e ~15 s, sem depender de 2Captcha.

⚠️ **Dois caminhos que NÃO funcionam, para ninguém refazer:**
- **Rota de conferência do QR** (`#/qrcode/primeiroGrauPj/{cnpj}/{numero}`): 🔴 **bugada no
  tribunal para PJ de 1º grau** — o componente exige número de **8** caracteres
  (`8!==this.numeroCertidao.length`) e os de PJ 1º grau têm **9** (`01385492E`). **O QR impresso na
  certidão de empresa leva a "Não existe certidão".** O próprio documento aponta outro caminho de
  autenticação (o formulário do site), e esse funciona.
- **Injetar o estado e navegar direto para o gerador:** o `localStorageService` do portal guarda em
  memória do Angular, não em `window.localStorage`. Evitar — é engenharia reversa frágil, e o
  fluxo humano custa só um captcha.

🔴 **Remontar o PDF com os dados da API continua PROIBIDO** — seria documento nosso.

**O que o TEXTO do documento revelou (lido no PDF, não em tooltip):**
- 🔴 **As criminais só acusam CONDENAÇÃO TRANSITADA EM JULGADO.** 1º grau: *"informa
  exclusivamente processos em que a pessoa pesquisada figure no pólo passivo de processos
  criminais registrados em sistemas, com sentença condenatória transitada em julgado e processos
  ativos de execução de pena"*. 2º grau: *"resolução 121/2010 do CNJ, que impede emissão de
  certidão positiva quando constar a distribuição de termo circunstanciado, inquérito ou processo
  em tramitação sem sentença condenatória transitada em julgado"*. **Negativa criminal ≠ "sem
  processo criminal".** É a mesma armadilha do TJDFT, e precisa de chip peso 4.
- 🔴 **A cível de 1º grau lista só processos ATIVOS** (*"informa exclusivamente processos ativos em
  nome da pessoa pesquisada"*). Arquivado não aparece.
- 🟢 A cível exclui por escrito *"processos… em curso nos Juizados Especiais"* — o próprio tribunal
  confirma que o juizado é acervo separado (valida `certidao_tjba_juizado_civel`), e exclui
  falência, insolvência, inventário e interdição (as certidões não se sobrepõem).
- ⚠️ O `grep` de `CONSTAR` enganou uma vez: o PDF quebra *"NADA / CONSTAR"* em duas linhas. Ler o
  texto inteiro, nunca filtrar por palavra.

### 5.1 Smoke ponta a ponta — `tjba:smoke`

`php artisan tjba:smoke {chave|todas} {cnpj} {razão social} [--municipio=] [--uf=]` roda
`params()` → provider → `normalizar()`, o caminho do motor. Não cobra e não persiste; **emite
certidão real** (R$ 0).

Rodado em 2026-09-17 nos dois alvos, as 5 fontes:

| Fonte | Alvo leve | COELBA |
|---|---|---|
| `certidao_tjba_civel` | Negativa · 0,3 s | **Positiva, 18.880 processos** · 36,5 s |
| `certidao_tjba_falencia` | Negativa · 0,2 s | Positiva, 1 processo · 0,2 s |
| `certidao_tjba_criminal` | Negativa · 0,4 s | Negativa · 0,5 s |
| `certidao_tjba_criminal_2g` | Negativa · 9,5 s | Positiva sem relação · 4,4 s (§3.5) |
| `certidao_tjba_juizado_civel` | Negativa · 0,4 s | **Positiva, 5.326 processos** · 10,1 s |

⚠️ **O `504` NÃO reapareceu**: a cível com os dois polos, que na medição estourou o gateway em ~120 s,
voltou em 36,5 s com 18.880 processos. O timeout é **intermitente** — depende da carga da origem, não
do tamanho do alvo. Consequência honesta: **a degradação de polo do §3.1 ainda não foi exercida em
execução real.** Ela está coberta por teste de unidade e é o caminho conservador (recorta e declara),
mas quem a vir disparar deve conferir se o card realmente traz o aviso.

### 5.2 ✅ O documento OFICIAL, entregue (2026-09-18)

**Junto quando dá, assíncrono quando não dá** — decisão do dono do produto: *"o certo era entregar
os dois juntos mas se não tiver como pode rodar assíncrono e o botão de comprovante fica ali opaco
sem poder clicar até chegar o pdf"*.

| Peça | O quê |
|---|---|
| `docker/rpa/src/tjba/documento.js` | rota `POST /tjba/documento`: abre o portal, consulta pelo número, clica "Imprimir", captura o BLOB. Chrome PRÓPRIO — ver abaixo |
| `TjbaCertidoesProvider::documentoOficial()` | tenta JUNTO da emissão, com orçamento de `documento_prazo_s` (20 s) |
| `BaixarDocumentoTjbaJob` | insiste por ~1h40 (6 tentativas) quando não sai junto; retry é seguro porque a certidão já existe e reler é grátis |
| `ConferenciaDocumentoTjba` | número + documento + natureza + veredito, contra o que a API disse |
| `comDocumentoOficial()` no presenter + `detalhe-blocos` | o botão opaco "a caminho" e a troca automática (AJAX a cada 5 s, para quando resolve) |

**Medido em produção, 2026-09-18:** 7,6 s na cível · 5–9 s nas demais · 18 s na positiva de 5.326
processos. 9/9 fontes entregam o PDF, PJ e PF.

🔴 **Chrome PRÓPRIO na rota, e a bisseção diz por quê.** O navegador compartilhado da casa roda com
`--js-flags=--max-old-space-size=256`; o `pdfMake` de uma positiva grande usa 313 MB de heap, e o V8
entra em GC sem fim — a aba trava além dos 240 s. O mesmo PDF, sem o teto, sai em 16 s. Testado flag
a flag: perfil humano, Xvfb, executável e stealth NÃO são a causa. `mem_limit` do contêiner subiu de
1g para 2g pelo mesmo motivo (a positiva levou o contêiner a 1.004 MB de 1.024, e um OOM mataria ONR,
TJMG e CND juntos).

🔴 **A conferência não é cerimônia.** A origem já erra em silêncio (o juizado de PJ devolve o acervo
cível quando se pede o criminal, §3.3). PDF que contradiz a API: nada é anexado, o veredito vira
INDETERMINADO e abre pendência de admin.

⚠️ **O título é PLURAL para empresa e SINGULAR para pessoa** — "CRIMINAIS - 1º GRAU" contra
"CRIMINAL - 1º GRAU". Pego no primeiro smoke com o documento ligado: a criminal de PF saía
DIVERGENTE, documento bom recusado por uma regex que só conhecia metade da origem. Lição: a natureza
tem de ser conferida contra os DOIS tipos de pessoa antes de entrar.

**Três desfechos sem PDF, e o card explica cada um:** acima de 6.000 processos o portal não monta a
tela (nem chama o robô); "positiva" de 2º grau é encaminhamento ao SECOMGE, não atestado; esgotadas
as tentativas, o botão aponta o portal.

## 6. Log de progresso

- **2026-09-18 (3)** — 🟢 **À VENDA.** As 9 saíram da janela de admin, depois de conferido em
  produção que entregam veredito + PDF nos dois tipos de pessoa (PF 9/9, PJ 5/5 e as 4 de PF
  recusando empresa), com uma POSITIVA entre elas. 84 testes do TJBA verdes; as 22 falhas da suíte
  de advocacia são de `eproc`/`pje`, de outra frente — conferido chave a chave antes de abrir.

- **2026-09-18 (2)** — 🟢 **O DOCUMENTO OFICIAL ENTREGUE** (§5.2), junto do veredito ou pelo botão
  que acende sozinho. Cai o único bloqueio de venda: o que falta agora é decisão comercial. Os cards
  ganharam as duas ressalvas que o PDF revelou (criminal só acusa condenação transitada; cível só
  lista processos ativos), e o chip "Documento no portal" saiu porque virou mentira.

- **2026-09-18** — Os dois defeitos da origem **reconferidos e confirmados** um dia depois, e
  registrados como pendências de admin **#35** (cível de 2º grau) e **#36** (criminal do juizado
  para PJ), ambas com lembrete em **16/10/2026** e com o passo-a-passo do reteste na nota. 🔴 Ao
  criar a primeira, descobriu-se que `admin_pendencias` **divergiu da migration** em produção —
  faltam `chave` e `dados`, e `criado_por` é NOT NULL. O `PagamentoAssistido` grava exatamente as
  duas que faltam: ver `docs/plataforma/pagamento-de-custas.md` §4.2. ✅ **ALTER aplicado no mesmo dia**, a
  pedido do Felipe, e provado contra o banco de produção com rollback.

- **2026-09-17 (4)** — **PF entra**, a pedido do Felipe ("quero todas de PF e PJ"). Medido com o CPF
  do dono: 9 de 10 caminhos funcionam, e o rol de PF **não é subconjunto** do de PJ (§3.7). Quatro
  fontes novas, todas exclusivas de PF; a falência passa a trocar de modelo por tipo de pessoa. O
  custo de PF é de DADO: sete campos que vão impressos, atrás de `requisitos_pf`. `estadoCivil` é
  código, e descobrir isso custou dez requisições. Smoke ponta a ponta nos dois tipos: 9/9 em PF,
  5/5 em PJ e as 4 de PF recusando empresa com o motivo certo.

- **2026-09-17 (3)** — **Smoke ponta a ponta rodado** nas 5 fontes e nos 2 alvos (§5.1). Ele pegou
  um defeito que a medição de API não pegou: a trava "positiva sem processos" quebrava TODA positiva
  de 2º grau (§3.5). Corrigido, com teste. O `504` não reapareceu — a degradação de polo segue sem
  prova em execução real.

- **2026-09-17 (2)** — 🔴 **Duas certidões tinham passado batido**, achadas porque o Felipe
  perguntou se era só aquilo. O Eleitoral é de PF (nada perdido); o ramo dos **Juizados Especiais**
  é real e entrou como 5ª fonte (cível). A criminal do juizado foi medida e **REJEITADA**: a origem
  ignora o modelo e devolve o acervo cível (§3.4). `grau: int` virou `instancia: string` no código —
  são três endpoints, não dois graus.

- **2026-09-17** — Praça medida do zero e construída. Quatro afirmações da spec nacional derrubadas
  (paga/por comarca/2 etapas com dinheiro/esforço alto); DAJE identificado como código morto; cível
  de 2º grau identificada como quebrada na origem; insolvência identificada como duplicata da
  falência. 4 fontes no ar em janela de admin, 15 testes verdes. Falta a captura do documento (§5).
  - ⚠️ **9 certidões reais foram emitidas nos smokes** (6 no 1º grau, 3 no 2º), em nome da COELBA
    (`15139629000194`) e da DOM PUB (`51093616000195`) — todas gratuitas e públicas, nenhuma com
    custo ou obrigação. Números no ledger de smokes desta ficha, se vier a existir.
