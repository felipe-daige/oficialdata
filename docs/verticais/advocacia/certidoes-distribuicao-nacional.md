---
status: em-andamento
atualizado: 2026-09-17
owner: OficialData
tags: [advocacia, certidoes, distribuicao, nacional, 27-ufs, tribunais, rpa, brasil-salomao]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/estados.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões de distribuição — cobertura nacional (27 UFs)

> 📋 **Spec + registro do que já foi construído.** Hoje vendem **SP, MG, AL, MS, RS (11 certidões,
> PF e PJ), DF, RJ e BA** — das
> praças do Brasil Salomão só falta a **BA**. O levantamento dos 27 é de 2026-09-14, com evidência
> datada por afirmação — e a implementação já corrigiu parte dele, como o §2.3 registra.
>
> Rito e gates do vertical: [`README.md`](README.md) · Padrão das famílias já entregues:
> [`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md),
> [`certidoes-distribuicao-tjal.md`](certidoes-distribuicao-tjal.md) e
> [`certidoes-distribuicao-tjrs.md`](certidoes-distribuicao-tjrs.md) · Contrato de fonte vendável:
> [`../../plataforma/rpa/contrato-fonte-comercial.md`](../../plataforma/rpa/contrato-fonte-comercial.md)

## 1. Contexto

Demanda do **Brasil Salomão** (contas 546 e 553, piloto com acordo personalizado vencendo em 24/09 e
26/09): certidões judiciais de **distribuição cível** para **todos os 27 estados**, para due diligence
de **pessoas jurídicas**. Prioridade declarada pelo cliente, nesta ordem:

1. **Cível 1º grau** · 2. **Cível 2º grau** · 3. Falências e recuperações · 4. Criminal

Duas decisões do dono do produto, tomadas durante o levantamento, governam o desenho:

| Decisão | Consequência |
|---|---|
| **"Só de responder se tem processo ou não, já é produto vendável"** | Estado que emite apenas a certidão NEGATIVA continua no catálogo — a recusa é o veredito (§5) |
| **"Não ligo se algum cobrar, nós podemos intermediar o pagamento"** | Custa judicial deixa de ser critério eliminatório; vale o molde do ONR (§6) |
| **"Sem trilha assistida"** | Onde não houver caminho automatizável, o estado fica de fora — não vira serviço manual |

## 2. Estado atual — o que foi MEDIDO nos 27

Levantamento de 2026-09-14. Fichas por UF, com URL em cada afirmação, fora do git (não versionadas).
🔴 **O que está marcado "não verificado" NÃO é "não existe"** — é o que ninguém olhou ainda.

| Métrica | Resultado |
|---|---|
| Emitem certidão cível online | **25 de 27** |
| **Não** emitem a cível online | **1 — MA** (1º grau presencial, por município) |
| 1º grau ainda não verificado | ~~1 — PR~~ → **0. MEDIDO em 2026-09-15/16**, e o achado é estrutural: o 1º grau do PR **não é do tribunal**, é do Ofício do Distribuidor de cada comarca (~160, e 6 com site). Ficha própria: [`certidoes-distribuicao-tjpr.md`](certidoes-distribuicao-tjpr.md) |
| Granularidade **estadual** | **10** — RJ, RS, SP, MT, PE, PI, AL, CE, RR, DF |
| **Por comarca** | ~~6~~ **5** — MG (296), MS, AM (**só Manaus — e 0 modelos**, §2.2), PR, SC(?). 🟢 **A BA SAIU: MEDIDA em 2026-09-17 e é ESTADUAL** — o portal novo não tem campo de comarca ([ficha](certidoes-distribuicao-tjba.md)) |
| Escolha estadual **ou** comarca | 1 — GO |
| **Gratuito confirmado** | **13** |
| Cobra | ~~3~~ **2** — CE (PJ), SP (reconfirmar os R$ 19,40 de 2015). 🟢 **A BA NÃO cobra**: o documento do portal novo diz *"esta certidão é sem custas"*, e o DAJE é código morto lá (2026-09-17) |
| Emite a **positiva** | 2 confirmados (PA, DF) · 9 só negativa ou parcial. 🟢 **DF PROVADO em 2026-09-15**: positiva de 313 páginas emitida, com os processos listados um a um |
| **Sem barreira detectada** | **1 — RS** (reconferido 2026-09-14, §2.2). PI tem captcha nos dois canais; no RJ as 2 primeiras telas do assistente não têm captcha e as outras 4 não foram abertas |
| Login **gov.br** obrigatório | 4 — AC (**ouro/prata**), SC, TO, MS (parcial) |
| Entrega assíncrona | RN (10 d), RJ (8 d), SC (5 d úteis), CE (3 d úteis) |

🟢 **Nenhum dos 27 está sem origem.** O único sem caminho online para a cível é o MA.

### 2.1 A lição que se repetiu cinco vezes

**Limitação de PROVEDOR nunca é limitação de ORIGEM.** A classificação inicial deste levantamento
dizia "13 estados sem insumo", porque era o que o catálogo da InfoSimples sugeria. Estava errada:

| UF | O que o provedor sugeria | O que a origem faz |
|---|---|---|
| PR | nada (`tjpr/processo` é pesquisa) | portal próprio, fé pública, validade 90 d — e, medido em 2026-09-15/16, **duas** origens: 2º grau estadual no TJPR e 1º grau nos Ofícios do Distribuidor ([ficha](certidoes-distribuicao-tjpr.md)) |
| MT | `primeiro-grau-pf` → "só PF" | PF **e** PJ, 1º **e** 2º grau, cível **e** criminal, **grátis** |
| PA | `cert-criminal` → "só criminal" | cível **e** criminal, PF **e** PJ, **emite a positiva** |
| PI | nada | estadual, 1ª e 2ª instância, **sem captcha detectado** |
| RN | nada | Sistema Unificado, 21 tipos, cível e falência abertas ao público |

**Regra que fica:** antes de declarar um estado inviável, olhar o PORTAL. Ausência de slug é ausência
de revenda, não de origem — o mesmo princípio de [[feedback-construir-nunca-pedir-liberacao]].

### 2.2 Reconferência de 2026-09-14 — o levantamento SONDOU, a implementação CONFERIU

Antes da primeira linha de código das ondas 1–2, os formulários vivos foram abertos (GET + Chrome
headless, **nada enviado**). Cinco afirmações do levantamento não sobreviveram, e três mudam o escopo:

| UF | O levantamento dizia | O que a origem mostra |
|---|---|---|
| **AL** | onda 2, subclasse a construir | 🟢 **já vendendo** desde 2026-09-12, PJ e PF, 6 PDFs reais — [`certidoes-distribuicao-tjal.md`](certidoes-distribuicao-tjal.md). Nada a construir |
| **AM** | subclasse SAJ + declarar "Manaus" | 🔴 `entity.cdModelo` vem **VAZIO** — no HTML, no DOM renderizado e depois de escolher Manaus + Pessoa Jurídica. O `switch (cdModelo)` que o servidor escreve no JS está vazio (o do TJAL lista `38/39/41/40/52`). **Não há modelo a pedir: o canal online do AM não emite certidão hoje.** A tela ainda avisa que resultado positivo só no fórum |
| **PI** | sem captcha, estadual, 1ª e 2ª instância na mesma tela | 🔴 duas coisas erradas: a tela do `e-TJPI` é a de **2ª instância** e tem **captcha de imagem**; a 1ª instância migrou para a **Plataforma Europa** (`europa.tjpi.jus.br/certidao`, SPA Angular) com **reCAPTCHA v2** e API JSON (`public/certidao/certidao/novaCertidao`). O catálogo público (grátis) declara `instancias` = AMBAS/PRIMEIRO_GRAU/SEGUNDO_GRAU e 8 tipos, entre eles "Negativa Cível e Execução Cível" e "Negativa de Falência, Concordata, Recuperação Judicial e Extrajudicial" |
| **RJ** | ESTADUAL, "todas as comarcas" | ⚠️ o CJE é um **assistente de 6 telas**, e uma delas é **"Onde será a pesquisa"**. A revenda que já integramos exige `comarca` + `finalidade` POR COMARCA, provadas em smoke pago de 2026-07-25. Granularidade **não verificada** |
| **RS** | sem barreira | ✅ confirmado: POST direto para `gera_alvara.php`, sem captcha, login ou certificado. PJ declara `nome` (só letras e números), `cnpj` e `endereco` |

🔴 **As três origens da onda 1 só emitem a NEGATIVA** — soma-se ao AM e ao GO. A trava do §5 vale
para todas: recusa que não seja o documento negativo emitido volta INDISPONÍVEL, sem cobrar e sem
veredito, até alguém provar que a recusa-por-processo é distinguível da recusa-por-erro.

⚠️ E a assimetria do §5 tem um segundo lugar por onde vazar: `CertidaoEmailIngestor::extrairBloco()`
assume **Negativa** quando o e-mail não traz palavra de positiva. Para o RJ (entrega por e-mail) isso
é falso "nada consta" por construção — a fonte do RJ lê o PDF, não essa heurística.

### 2.3 TJRJ — o contrato do CJE, corrigido pela implementação (2026-09-17)

> 🟢 **COMPLETO E À VENDA desde 2026-09-17** — as 4 competências pedíveis, provadas com cinco
> certidões reais emitidas no mesmo dia, todas NEGATIVAS, gratuitas e com CIC conferível no portal:
>
> | Certidão | Requerimento | Comarca | CIC |
> |---|---|---|---|
> | cível PJ | `2026.6932155.102-1` | Capital | `CADQ66207-ADK` |
> | falência PJ | `2026.6932157.971-1` | Petrópolis | `CADF81839-YQH` |
> | cível **PF** | `2026.6932211.659-1` | Capital | `CADQ66232-FRP` |
> | fazendária PJ | `2026.6936770.818-1` | Petrópolis | `CADF81935-HCX` |
> | criminal PJ | `2026.6936764.950-1` | Capital | `CADQ68136-BVL` |
> | criminal **PF** | `2026.6937737.948-1` | Capital | `CADQ68565-BJN` |
> | falência **PF** | `2026.6937743.594-1` | Capital | `CADQ68568-MNE` |
> | fazendária **PF** | `2026.6937756.877-1` | Capital | `CADQ68578-NOP` |
>
> **As 4 vendem para CPF e CNPJ.** Código: `TjrjCertidoesProvider` + `TjrjDistribuicaoFonteBase`
> (+4 filhas) + `ComarcaCje` + `CertidaoTjrjDocumento`.
>
> ⚠️ **Comarca ainda não provada com certidão real: Campos dos Goytacazes.** Niterói foi protocolada
> em 2026-09-18 (`2026.6938152.847-1`) e está na fila do tribunal; as duas usam o mesmo caminho da
> Capital e a mesma lista de finalidades do interior, então o risco é baixo — mas não é prova.
>
> 🔴 **A revenda `certidao_tjrj` foi REMOVIDA em 2026-09-18** (fonte, catálogo, preço e classe).
> Estava fora do ar desde 2026-08-01 (`605`), aparecia na vitrine como "Indisponível" a R$ 2,00 e
> nunca vendeu nada — zero pedidos, zero certidões, zero lotes. O robô próprio cobre as quatro
> competências por R$ 1,00. Os testes que a usavam como exemplo de 2 etapas passaram para o TJMS.
>
> **PF:** o CJE aceita pessoa física só com **nome e CPF** — nascimento e filiação são opcionais nos
> dois ramos (medido sem protocolar) e vão quando o cadastro os tem. Liberada só na **cível**: a de
> falência nunca foi pedida para CPF. 🔴 **Para CPF, o domicílio vem de "Onde consultar"**: não
> existe cadastral grátis de pessoa física, e 98% dos CPFs do cadastro não têm município (medido em
> 2026-09-17). As duas certidões estão em `fontes_por_uf` + `fontes_por_municipio`, então a tela
> mostra UF e Município ao marcá-las; sem eles, o cliente é avisado ANTES de pagar. Para CNPJ o
> mesmo campo serve para pedir uma comarca que não é a da sede.

O contrato abaixo é o que a implementação mediu — **e ele corrige a captura de 2026-09-14 em dois
pontos que teriam derrubado todo requerimento**:

```
GET  /certidao/judicial/selecionarComarcas          abre a sessão (ASP.NET_SessionId)
─ ramo CAPITAL (Capital · Niteroi · Campos) ───────────────────────────────────────
GET  /certidao/judicial/solicitarCapital?comarca=X  a comarca vem pela PORTA
POST /certidao/Judicial/CadastrarequerenteCapital   TipoModelo=CVCapital|FCCapital
POST /certidao/judicial/validarequerenteCapital     <requerente>
─ ramo INTERIOR (as 78 comarcas) ──────────────────────────────────────────────────
GET  /certidao/judicial/solicitar → GET /certidao/judicial/acoes
POST /certidao/judicial/cadastrarequerente          TipoModelo=CV|FC & add=Continuar
POST /certidao/judicial/validarequerente            <requerente>
───────────────────────────────────────────────────────────────────────────────────
POST /certidao/judicial/validarequerido             TipoPessoa & Nome & Documento
                                                    & IndDocumentoNPI=false & DataNascimento=
                                                    & NomeMae/NomePai=Não Informado & Ind*NPI=true
       capital  → /finalidadePessoa   (só FinalidadeCombo)
       interior → /finalidade         (FinalidadeCombo + Comarca)
POST /certidao/judicial/validafinalidade            FinalidadeCombo & CompFinalidade [& Comarca]
       → /resumo, com o hCaptcha
POST /certidao/judicial/validaresumo                ReCAPTCHA=<token>          ← O ATO
       → "Requerimento Finalizado", com o número
```

| 🔴 O que a captura de 09-14 dizia | O que a origem faz |
|---|---|
| o requerido entra por **`/AdicionarRequerido`**, e depois um `/validarequerido` VAZIO | **`/AdicionarRequerido` mata o requerimento.** O "Adicionar" serve para incluir partes EXTRA; depois dele o "Continuar" leva o formulário em branco e a tela volta para si mesma, nos DOIS ramos. O caminho é postar o requerido direto em `/validarequerido` — que é o que a tela faz, já preenchida pelo `ImpReq` |
| a Capital tem **`/SelecionarTipo`**, e nela "a finalidade vem ANTES" | `/SelecionarTipo` é a escolha **Pessoa × Imóveis** da competência FAZENDÁRIA — só o quarto card passa por lá. Na Capital a finalidade vem DEPOIS do requerido, em `/finalidadePessoa`, que não tem select de comarca |
| 4 competências | **5** no interior: `CV` · `CR` · `AF` · **`FE` (Fim Especial)** · `FC` |

**Etapa 2 — e ela não é entrega por e-mail.** `POST /certidao/judicial/visualizar` com o número do
requerimento devolve a TABELA do pedido (situação, comarca, finalidade, emissão, validade) e o link
`GET /certidao/judicial/fazerdownload?codigoCertidao=…`. Sem captcha, idempotente, quantas vezes
precisar. ⚠️ O `POST /baixar` **não** serve: é da tela de validação e devolve HTML.
🟢 **As duas certidões saíram em MINUTOS**, não nos 8 dias declarados — mas o prazo que se promete
ao cliente continua o do portal.

**As QUATRO competências pedíveis, e a que não é** (medido em 2026-09-17; a lista de finalidade é
PRÓPRIA de cada uma, e o id de outra competência leva o assistente de volta à tela, sem recado):

| Competência | Interior | Capital | Finalidades |
|---|---|---|---|
| Cível | `CV` | `CVCapital` | 7 no interior (`100` *Outros*) · 68 na Capital (`172` *Auditoria*) |
| Falência e concordata | `FC` | `FCCapital` | **2 nos dois ramos** — `232` Concorrência · `233` Licitação |
| Criminal | `CR` | `CRCapital` | 43 no interior, todas nominais e **sem "Outros"** (`27` *Licitação* é a genérica) · 68 na Capital |
| Fazendária | `AF` | 🔴 **`AFCapitalPessoa`** | 13 no interior (`16` *Concorrência e Licitação*) · 68 na Capital (`177`, de mesmo nome) |
| ~~Para Fim Especial~~ | `FE` | `FECapital` | **nenhuma** — a tela existe e o seletor volta VAZIO nos dois ramos: não é pedível |

🔴 **A lista de finalidade segue a COMARCA, não a porta.** Niterói e Campos entram pela porta
própria (como a Capital) e caem na mesma tela — mas o seletor delas traz a lista do **INTERIOR**: 7
na cível, 43 na criminal, 13 na fazendária. Só a Capital tem a de 67. Medido em 2026-09-18 depois de
a primeira certidão de Niterói morrer com *"Favor selecionar a finalidade para iniciar o
requerimento"*, porque o id `172` (Auditoria) não existe lá. Quem decide é
`ComarcaCje::usaFinalidadeDaCapital()`; tratar as três como "Capital" quebrava cível, criminal e
fazendária das duas comarcas, em silêncio e sem cobrar.

🔴 **Na Capital, `AFCapital` é a certidão de IMÓVEIS, não a de pessoa.** É a única competência com
`/SelecionarTipo` no caminho ("Pessoa Física / Jurídica" × "Imóveis"), e o portal aceita as duas até
o Resumo sem reclamar — mandar a errada entregaria outro documento, calado. Por isso
`competenciaCapital()` existe na base.

⚠️ **`CompFinalidade` é texto simples**: *"Habilitacao em licitacao - art. 69 II Lei 14.133/2021"*
foi recusado (volta à tela, sem recado); *"Auditoria"* passou.

🔴 **O hCaptcha vai ao 2Captcha como INVISÍVEL, embora a página o renderize visível.** Medido:
`isInvisible=false` devolveu *"Workers could not solve the Captcha"* duas vezes (uma após 162 s) e
`true` entregou token em 68 s. Ler o HTML e seguir o que ele declara foi o erro; quem manda é o que
o serviço resolve. O campo do token chama-se `ReCAPTCHA` — herança do portal, o widget é hCaptcha.

**O que o PDF real disse, e que nenhuma tela dizia:**

- o veredito mora numa JANELA do modelo — *"…dele(s) -.-.-.- **NADA CONSTA** .-.-.-. no nome de…"*;
- o identificador é o **CIC** (`CADQ66207-ADK`), não o número do requerimento;
- a busca é **"por semelhança"** de nome — uma positiva pode trazer homônimo (mesma ressalva do TJRS);
- o texto certifica as **"distribuições EM CURSO"** — feito encerrado pode não constar;
- a cível **inclui as empresariais** (inciso I do art. 22: falências, concordatas, recuperações), ao
  contrário do que se supunha ao escrever o card; a de falência responde SÓ por esse inciso;
- 🔴 as 3 fontes são `Type0`/`Identity-H`: sem aplicar o `ToUnicode`, o texto sai em glifos
  (`&?H?U?W?L?G?m?R`) e **toda** certidão sairia INDETERMINADA.

O que isso estabelece:

| Achado | Consequência |
|---|---|
| 🔴 **É POR COMARCA** — 78 comarcas no select, de Angra dos Reis a Volta Redonda | a fonte resolve a comarca pela sede do alvo, como o TJMS já faz. ✅ **A Capital NÃO está nesse select porque tem RAMO PRÓPRIO** — ver §2.4 |
| 🔴 **hCaptcha no envio** (sitekey `62febbd2-c2ac-4156-b9d9-e37347e954b5`) | o CapSolver só resolve hCaptcha **com proxy**, e o token nasce amarrado ao IP: o robô tem de sair pelo mesmo proxy ([[project-captcha-corrida-nao-cascata]]) |
| **Finalidade é obrigatória e a lista muda com a competência** | cível: Adoção, Concurso, Conselho Tutelar, Escritura, Instrução de Processo, Inventário, **Outros (Ação Cível)** = `100` |
| **Período declarado: 20 anos** | vai para o card |
| ⚠️ A revenda que já integramos aceita comarca **"Capital"** e finalidade **"Cadastro"** — que **não existe** em nenhuma lista do CJE | ou a InfoSimples usa outro portal do TJRJ, ou outro produto. Reconferir antes de assumir que a revenda cobre a Capital |
| Requerente e requerido são pessoas diferentes; `ImpReq` copia um no outro | nosso pedido é sempre "requerente = nós, requerido = o alvo" |

### 2.4 ✅ A Capital do RJ existe — e é outro ramo do mesmo CJE (gap #12 FECHADO)

A porta real do CJE é **`/CJE/certidao/judicial/selecionarComarcas`**, e ela oferece QUATRO caminhos:

| Caminho | Endereço | O que cobre |
|---|---|---|
| **RJ/Capital** | `/certidao/judicial/solicitarCapital?comarca=Capital` | a comarca da Capital |
| **Niterói** | `…solicitarCapital?comarca=Niteroi` | Niterói |
| **Campos** | `…solicitarCapital?comarca=Campos` | Campos dos Goytacazes |
| **Outras Comarcas** | `/certidao/judicial/solicitar` | as **78** do interior, num select |

Entrar direto em `/solicitar` — como a medição inicial fez — cai no ramo do INTERIOR, e é por isso
que a Capital parecia ausente. 🔴 **As três grafias são exatamente as que a revenda InfoSimples
exige** em `comarca` ("Capital", "Niteroi", "Campos"), o que fecha a dúvida: os dois caminhos falam
com o mesmo tribunal, pela mesma porta.

O ramo da Capital tem contrato PRÓPRIO, e não é o mesmo do interior:

- os modelos viram **`CVCapital` · `CRCapital` · `AFCapital` · `FCCapital`** (o interior usa `CV`,
  `CR`, `AF`, `FC`);
- o formulário posta em **`/CJE/certidao/Judicial/CadastrarequerenteCapital`**, e há um
  `/SelecionarTipo` a mais — na Capital **a finalidade vem ANTES** ("Favor selecionar a finalidade
  para iniciar o requerimento"), enquanto no interior ela vem junto da comarca;
- não há select de comarca: ela já está escolhida pela porta.

⚠️ **Teto da origem: 10 requerimentos por dia por REQUERENTE** (escrito na home do CJE) — o mesmo
problema que o endereço único por pedido resolveu no TJSP ([[project-catchall-endereco-por-pedido]]).

🔴 **E a revenda do TJRJ segue FORA DO AR — remedido em 2026-09-14.** Um pedido real
(`tribunal/tjrj/pedido-cert`, Petrobras, comarca Capital, finalidade Cadastro) voltou **`605` —
"A consulta não foi realizada dentro do tempo de limite de timeout especificado"** —, com
`billable: false` e **R$ 0,00**: nada foi cobrado, e nada foi protocolado que a origem tenha
confirmado. É o mesmo diagnóstico do painel desde 2026-08-01, e é por isso que `certidao_tjrj` está
em `CONSULTAS_FONTES_PAUSADAS`. **Liberar a revenda não é caminho; o robô próprio é.**

🔴 **E ela ainda bate no teto da origem por construção:** `TjrjPedidoFonte::params()`
manda `email` = `config('advocacia.email_solicitante')`, a caixa FIXA — não
`EmailPedidoCertidao::gerar()`. Com o teto de 10/dia por requerente, o 11º pedido de qualquer
cliente, em qualquer comarca, é recusado pela origem.

✅ **O caminho próprio não herda esse defeito, e por uma decisão de produto (2026-09-17):** o
requerente é o **próprio consultado** — nome e CPF/CNPJ do alvo, com a NOSSA caixa no e-mail, em
sub-endereço único por pedido (`EmailPedidoCertidao::gerar()`). Com isso o teto de *10 requerimentos
por dia por requerente* passa a valer **por alvo** e deixa de existir como limite da plataforma; se
o requerente fosse a OficialData, o produto inteiro travaria em 10 certidões/dia. É também o que a
revenda já fazia (`nome` + `cnpj` do alvo) e o que a direta do TJSP faz, e o documento imprime o
requerente — então ele é a pessoa de quem a certidão fala.

## 3. Decisões de arquitetura

### 3.1 A unidade é o DOCUMENTO QUE A ORIGEM EMITE, não os 4 do cliente

Uma `Fonte` por **(tribunal × documento que sai numa chamada)**.

Onde o tipo é escalar na origem, cada tipo é uma chamada paga e um PDF — é a regra já aplicada em
`CertidaoTrfFonteBase` (`tipo`) e `TcuCniFonteBase` (`tipo_relacao`): vender dois numa fonte só
cobraria uma chamada e entregaria metade do documento.

**A recíproca também vale, e o levantamento achou:** onde a origem emite COMBINADO, isso é **uma**
fonte que resolve vários documentos do cliente —
- **DF**: "certidão **especial**" = cível + criminal; e a cível dele já engloba falências, recuperações
  judiciais e extrajudiciais, inventários, interdições, tutelas e curatelas;
- **TO**: tipo "**Geral**";
- **PI**: "Negativa **Cível, Criminal e Militar**".

O catálogo segue a origem, nunca a nossa taxonomia. Isso derruba o teto de ~108 fontes para ~45.

### 3.2 As famílias — 27 tribunais não são 27 integrações

Cada família é **uma base + uma subclasse fina por tribunal**, como `EsajProcessosFonteBase` já faz
para 16 tribunais na pesquisa processual.

🟢 **A família mais importante JÁ EXISTE e já roda em produção:**
`SajDistribuicaoDiretaFonteBase` serve "qualquer tribunal que rode o SAJ", com TJSP e TJMS medidos e
usando os MESMOS endpoints. Em 2026-09-11 baixou **5 certidões reais por HTTP**, com md5 idêntico ao
que a revenda entregava. Tem dois gates separados (conferência liberada; protocolo ainda atrás de
`consultas.providers.saj_certidoes.protocolo_direto`) e resolve captcha por **CapSolver**.

| Família | Estados medidos | O que a subclasse declara | Base |
|---|---|---|---|
| **e-SAJ `/sco`** | SP, MS, **AL** (+ **AC**, atrás de gov.br) | host, `cdModelo`, se há `cdComarca` | 🟢 `SajDistribuicaoDiretaFonteBase` (existe) · **AL entregue 2026-09-12** · **MS: só cível vende**, [ficha](certidoes-distribuicao-tjms.md) · ⚠️ **AM sem modelo online**, §2.2 |
| **Projudi** | GO | rota PF/PJ, campo `Território` | a criar |
| **eproc + gov.br** | TO, SC | fluxo de login | a criar |
| **Próprio síncrono** | **RS**, RO, RR, PA, MT | endpoint + captcha | a criar |
| **API JSON + reCAPTCHA v2** | **PI** (Plataforma Europa) | tipo de certidão + instância | a criar |
| **Próprio assíncrono** | RJ, RN, CE, SE | correlação por e-mail | 🟢 `FonteEntregaEmail` (existe) |

**AL e AM entram na base que já está de pé** (e AC também, assim que o login gov.br for resolvido). É o maior ganho isolado do levantamento.

🔴 **Não presumir granularidade pelo sistema processual.** TJSP e TJMS rodam o MESMO e-SAJ e divergem:
SP não tem select de comarca (estadual), MS tem (por comarca). Medir o formulário, sempre.

### 3.3 Três coisas declaradas ANTES do débito

Via `FonteCoberturaAlvo::foraDeCobertura()`, que roda em todos os modos da matriz — preview incluído —
justamente porque não custa chamada externa.

1. **Granularidade.** Fonte por comarca resolve a comarca pela **sede do alvo** e fica INDISPONÍVEL
   sem cobrar quando não resolve. O molde exato já existe em `TjmsPedidoFonte::comarca()`, com o mapa
   `advocacia.tjms.comarca_por_municipio` para exceções de grafia, e a vitrine já declara
   *"cobre as comarcas do estado, **pela sede do consultado**"*.
   🔴 **AM é o teste dessa regra:** o select tem UMA opção — **Manaus**. Ou a vitrine diz "Manaus",
   ou AM não se vende.
2. **Polo.** DF e TO cobrem **apenas o polo passivo** (alvo como réu). Não mostram onde a empresa é
   AUTORA. Sem isso escrito, o cliente lê "não tem processo" quando o certo é "não é ré em processo
   nenhum". **Verificar nos outros 25.**
3. **Recorte temporal.** GO cobre só **desde 05/1996**.

Devolver `null` quando não dá para saber. "Não sei" nunca vira aviso — alarme falso tira da venda uma
consulta que teria rodado.

### 3.4 🔴 Não construir a certidão CRIMINAL estadual agora

A **Resolução CNJ nº 665, de 19/12/2025** institui a **Certidão Nacional Criminal (CNC)**:

- **Art. 3º, §6º:** a CNC "**servirá como certidão de distribuição criminal**";
- **Art. 3º, caput:** "eletrônica, automática e pública por meio do **portal Gov.br**, sendo
  **dispensada autenticação do requerente**";
- **Art. 13:** "São **gratuitas**"; **Art. 3º, §3º:** validade de 30 dias;
- **Art. 12:** a certidão criminal **estadual** dos tribunais integrados "**não poderá mais ser
  exigida**, sendo substituída para todos os fins" pela CNC;
- **Art. 11:** CNJ e PF tinham **180 dias** (vencidos em ~17/06/2026) para a "**descontinuidade** das
  soluções de consulta e emissão de certidões (...) em esfera estadual";
- **Art. 1º, §5º:** terceiros acessam **via webservice**, por **conecta.gov** ou acordo com a PF.

Construir 27 criminais estaduais é construir contra norma vigente. **Onde a criminal vier de graça
junto da cível** (combinadas de DF, TO, PI), aproveita-se — é o mesmo pedido.

⚠️ **Mas a CNC não resolve o pedido do cliente:** é baseada em **Registro Federal biométrico**, logo
**pessoa física**. Não cobre CNPJ, e não cobre o cível.

📌 Parqueado como **`admin_pendencias` #27** (`/app/admin/pendencias`), com as perguntas em aberto:
a CNC está no ar? quais estados constam como integrados? o webservice está aberto?

## 4. Fluxo de uma consulta

Nada de novo no motor — é o caminho que `ProcessarConsultaJob` já percorre:

```
etapa 3 (preview, grátis)   FonteCoberturaAlvo::foraDeCobertura($alvo)
                            → declara granularidade, polo e recorte ANTES do débito
        ↓
débito                      cobrar ANTES de protocolar (regra do ONR, §6)
        ↓
ProcessarConsultaJob        Fonte::aplicavelPara() → autoridade final
        ↓
síncrona                    PDF na hora            → CertidaoRegistro → `certidoes`
assíncrona (RN/RJ/SC/CE)    FonteDuasEtapas        → CertidaoPedidoService::concluir()
                            + correlação por e-mail catch-all por pedido
```

**Registro canônico** em `certidoes` só para quem responde `documentoComVigencia() === true`.
Status não-emitida (`INDETERMINADO`, `NAO_ENCONTRADA`, `INDISPONIVEL`) **não sobrescreve** o registro
anterior — ver [`certidoes.md`](certidoes.md).

## 5. O nível B — vender o veredito sem o documento

Decisão do dono do produto, virada em mecanismo. Seis estados só emitem a negativa
(**GO, RO, RR, SE, ES, TO**).

| Nível | O que sai | Quando |
|---|---|---|
| **A — certidão** | PDF com fé pública, código de validação e validade | alvo limpo; ou estado que emite positiva (PA, DF) |
| **B — veredito** | "consta processo" + espelho da resposta, **sem documento** | alvo com processo, nos 6 estados |

🟢 **O DF dispensa o nível B, e é o primeiro a dispensá-lo por CAPACIDADE da origem** (2026-09-15):
o TJDFT emite as duas certidões com fé pública — a negativa e a positiva, esta com os processos
listados um a um. Não há veredito a vender sem documento, porque o documento sai nos dois casos.
⚠️ O que ele tem no lugar é um terceiro desfecho, `aberta` ("Em análise"), quando as partes exigem
triagem humana: esse **volta INDISPONÍVEL sem cobrar**, porque a triagem existe justamente para
separar o consultado de homônimos e pode terminar em negativa. A regra abaixo vale inteira para ele.

🔴 **A trava que impede o falso positivo — e é o único bloqueio técnico real desta spec.**
A fonte só devolve nível B quando consegue **separar recusa-por-ter-processo de recusa-por-erro**
(origem fora, captcha recusado, CNPJ inexistente, grafia divergente). Se as duas chegarem iguais, ela
devolve **INDISPONÍVEL sem cobrar** — nunca "tem processo".

Um falso positivo aqui **acusa alguém**, e é pior que o falso "nada consta" que o projeto já pagou
duas vezes ([[project-falso-nada-consta-lista]], [[project-nada-consta-nao-e-sem-resultado]]).

**Como se prova, por estado:** smoke de **3 alvos** — (a) CNPJ limpo, (b) CNPJ com processo conhecido,
(c) CNPJ inexistente. Se (b) e (c) forem indistinguíveis, o estado não ganha nível B.

### 🔴 RS: o smoke de 3 alvos foi feito, e ele ELIMINA o nível B (2026-09-14)

O TJRS foi o primeiro estado a passar pelo teste, e o resultado é mais forte do que "ambíguo":

| Alvo | Resposta do TJRS |
|---|---|
| (a) CNPJ da casa — **sem processo no RS** | **RECUSA** |
| (b) Banrisul — litigante permanente do estado | **RECUSA**, texto idêntico |
| (c) CNPJ **inexistente na Receita** (DV válido) | **certidão NEGATIVA emitida** |

O alvo sem processo foi recusado e o alvo que não existe recebeu certidão: a recusa não mede
processo, mede se o NOME casou com algo no cadastro de partes. O aviso do tribunal diz isso —
"possível homonímia ou duplicidade de registros". **Nível B está fora no RS, por prova, não por
prudência.** A fonte devolve INDISPONÍVEL sem cobrar, com a recusa do tribunal e a frase que impede
a leitura errada.

⚠️ E o mesmo teste revelou o que o produto do RS É: a busca é por NOME, o CNPJ vai impresso sem
validação ("livre preenchimento (…) não sendo submetidas a processo de validação pelo sistema", no
próprio PDF), e por isso a fonte envia a razão social EXATA da Receita — sanear o nome trocaria a
chave da pesquisa.

Sinais já medidos que ajudam:
- **TO** separa no texto: *"se houver processos ... **ou** em caso de homonímia"*;
- **ES** e **SE** recusam por **homonímia**, não por existir processo — e para CNPJ a homonímia é
  improvável (o número é único). O ES ainda declara que a certidão de PJ traz *"resultado da busca
  (positivo ou negativo), data de distribuição, classe da ação, cartório distribuidor"*, o que indica
  que ele **entrega o positivo com detalhe**.

⚠️ **O rótulo na tela NUNCA diz "certidão" no nível B.** É a cicatriz do lote 324
([[project-pesquisa-processual-nao-e-certidao]]): o usuário 533 comprou pesquisa achando que era
certidão. Fonte de nível B entra em `advocacia.grupos.processual`, de onde derivam o chip
"Não é certidão" e os rótulos do resultado.

## 6. Estados que cobram — intermediação

**CE** (PJ, tabela de custas em UFIRCE), ~~**BA** (PJ, DAJE)~~ — **a BA saiu em 2026-09-17: não cobra**
([ficha](certidoes-distribuicao-tjba.md)) —, **PR** (PJ **e** terceiro, guia do Funjus —
medido em 2026-09-15/16, [ficha](certidoes-distribuicao-tjpr.md)), **SP** (reconfirmar). O molde existe
e está em produção: é o do ONR/RI Digital — emolumento de terceiro pago pela nossa conta PJ e
repassado. Implementação: **`FontePrecoDinamico`** com repasse e margem 0.

🟢 **O trilho de pagamento virou peça própria**, porque os que restam pedem o mesmo e nenhum deles deve
conhecer o banco: [`../../plataforma/pagamento-de-custas.md`](../../plataforma/pagamento-de-custas.md)
— contrato único com `assistido` e `btg`, trocáveis por `.env`. A guia do PR **aceita PIX**, o que
tira esses estados do purgatório da compensação bancária.

🔴 **As regras do ONR valem inteiras, e são cicatriz, não opinião:**
- **Emolumento não estorna** → cobrar ANTES de protocolar, nunca depois;
- **Cortesia NUNCA cobre emolumento** — degrada para `custo` em `AcordoComercial::regra()`, e fonte
  de repasse nova já nasce coberta;
- **Fan-out automático é proibido** — cada pedido pago é clique do usuário, com preço à vista;
- **Reconciliar antes de criar pedido novo** (equivalente do `DUPLICATA_NA_ORIGEM`).

⚠️ **O que é DIFERENTE do ONR e precisa de desenho próprio:** a custa judicial se paga por **guia**,
com **defasagem de compensação**. Nesses estados a fonte é **assíncrona de 2 etapas com dinheiro já
comprometido na etapa 1** — o formato que mais exige trava anti-duplicata.

🔴 **O exemplo que ilustrava este parágrafo era a BA, e ele estava errado.** A frase "o passo-a-passo
do TJBA manda aguardar 1 a 24 h" descrevia o sistema ANTIGO (`www5`, com retirada no SAC). O portal
novo emite na hora e **sem custas** — medido em 2026-09-17 ([ficha](certidoes-distribuicao-tjba.md)).
Quem sustenta este desenho hoje é o **PR** (boleto CEF/FUNREJUS) e o **CE**.

## 7. Ordem de construção — **pelas PRAÇAS do cliente, não pelo esforço** (revisto 2026-09-14)

🔴 **Decisão do dono do produto:** a fila deixa de ser "o que é mais fácil" e passa a ser "onde o
Brasil Salomão atua". As praças são **RJ, SP, MG, BA e DF**; UF pequena só entra depois delas, por
mais barata que seja. A ordem de esforço continua registrada abaixo porque ela não sumiu — só parou
de mandar.

### O que falta nas praças

| Praça | Estado hoje | O que falta | Esforço |
|---|---|---|---|
| **SP** | 🟢 **vendendo** | 5 certidões de distribuição + cível de 2º grau + criminal eproc | — |
| **MG** | 🟢 **vendendo** | cível e criminal pelo RUPE | — |
| **RJ** | 🟢 **COMPLETO e vendendo desde 2026-09-17** | As **4 competências pedíveis** do CJE: `certidao_tjrj_civel` (PJ e **PF**), `certidao_tjrj_falencia`, `certidao_tjrj_criminal` e `certidao_tjrj_fazendaria` (PJ), R$ 1,00 cada, **R$ 0,00 de provedor** (só o token do captcha, ~R$ 0,03). Robô próprio no CJE, nos DOIS ramos (§2.3). Provado com **cinco certidões reais**, todas negativas e com o PDF conferido. ⚠️ cobre só a comarca da sede/domicílio e a busca é por semelhança de nome, as duas no card com peso 4 | — |
| **DF** | 🟢 **COMPLETO 2026-09-16** (janela de admin) | **as 4 certidões que a origem emite**: `certidao_tjdft_civel` + `certidao_tjdft_falencia` + `certidao_tjdft_criminal` + `certidao_tjdft_especial`. API pública do NUCER: **sem captcha, sem login**, síncrona em 0,3 s, R$ 0,00 de custo. A cível cobre **1ª e 2ª instâncias num documento só** — resolve as duas primeiras prioridades do cliente. ⚠️ cobre só o **polo passivo**, declarado no card com peso 4 | — |
| **BA** | 🟢 **VENDENDO** (2026-09-18) | **9 fontes, PJ e PF**, R$ 1,00, **R$ 0,00 de provedor**, com o **PDF OFICIAL do tribunal** entregue junto do veredito (~8 s) ou pelo job, com botão "a caminho" enquanto isso. A praça é **ESTADUAL e GRATUITA** — as 4 afirmações originais desta linha caíram na medição. Inventário FECHADO do que o tribunal emite. 🔴 **Cível de 2º grau** quebrada na origem (pendência #35, reteste 16/10) — [ficha](certidoes-distribuicao-tjba.md) | — |

### O resto, por esforço (entra depois das praças)

| Grupo | Estados | Por quê | Esforço |
|---|---|---|---|
| ✅ feito | **RS** (2026-09-14, à venda) · **AL** (2026-09-12) | portal público sem captcha · e-SAJ | — |
| gratuitos com captcha único | MT, PA, GO, PE, RO, RR | hCaptcha do PA já vencido na JUCER | médio |
| gov.br | SC, TO, **AC** | credencial por chamada já existe; o AC é e-SAJ atrás de login ouro/prata | médio |
| pagos | CE | guia + confirmação (a BA saiu deste grupo: não cobra) | alto |
| por comarca em escala | PR | **MEDIDO 2026-09-15/16** ([ficha](certidoes-distribuicao-tjpr.md)): o 2º grau é estadual e tem porta oficial de *terceiro interessado*, mas **cobra**; o 1º é dos Ofícios do Distribuidor, com ~155 comarcas sem canal online. Entra junto com a perna de pagamento, que ele compartilha com o CE | alto |
| verificação pendente | ES, AP, PB, SE, RN, **PI** | 403/navegador real, conflitos de fluxo. **O PI saiu da onda 1**: é UF pequena, e o canal novo (Plataforma Europa, reCAPTCHA v2) custa mais que o RS sem servir praça nenhuma | alto |
| **fora** | **MA** · **AM** | MA: cível de 1º grau presencial. AM: o `/sco` não oferece modelo nenhum (§2.2) | — |

## 8. Gaps — o que falta aferir antes de construir

Tudo registrado em **`admin_pendencias` #27**.

| # | Gap | Onde morde |
|---|---|---|
| 1 | **Caso positivo** nas 6 UFs só-negativa: recusa-por-processo é distinguível de recusa-por-erro? | §5 — bloqueia o nível B |
| 2 | **Polo passivo**: confirmado em DF e TO; verificar nos outros 25. 🟢 No DF já está DECLARADO na vitrine (chip peso 4 nas duas fontes, e a ressalva acompanha os três desfechos do resultado) | §3.3 — vitrine |
| 3 | **Custo real**: CE (UFIRCE), SP (R$ 19,40 de 2015?). ✅ **BA FECHADO 2026-09-17: R$ 0,00, sem custas** | §6 — precificação |
| 4 | **Granularidade** dos não verificados: PA, RO, SE, ES, RN, SC, AP, PB | §3.3 |
| 5 | **403 a `curl`** (exigem navegador real): ES, AP, PB, RN, MG | onda 7 |
| 6 | **Conflito no PB**: fluxo online × presencial no Telejudiciário **para PJ** | decide se PB serve |
| 7 | **MA**: reverificar se a cível saiu do presencial | reabrir o estado |
| 8 | **AC**: gov.br ouro/prata — a certidão sai no nome de quem pede; emitir em massa por conta nossa tem implicação de termos de uso | mesma classe de [[project-termo-de-uso-veda-robo-crc]] |
| 9 | **AM**: o `/sco` voltar a oferecer modelo, ou existir canal logado que ofereça | reabre o estado (§2.2) |
| ~~10~~ | ✅ **FECHADO em 2026-09-17: o RJ é POR COMARCA, uma por requerimento.** A tela oferece um `<select>` com as 78 do interior, e o PDF imprime "COMARCA DA CAPITAL"/"COMARCA DE PETRÓPOLIS". `ComarcaCje` resolve pela sede do alvo; município sem comarca fica INDISPONÍVEL sem cobrar, e o card declara o recorte com peso 4 | — |
| 11 | **`CertidaoEmailIngestor`** assume "Negativa" quando o e-mail não traz palavra de positiva — vale para TODA fonte de entrega por e-mail, não só o RJ. **Entrou como trava da pendência #29** (o RJ entrega por e-mail) | §5 |
| ~~12~~ | ✅ **FECHADO em 2026-09-14: a Capital tem ramo próprio no CJE** (`solicitarCapital?comarca=Capital`, modelos `*Capital`) — §2.4. O RJ serve a praça, e o caminho é gratuito |

## 9. Testes

- **Por fonte nova:** teste de unidade do normalizer + `aplicavelPara()` + `foraDeCobertura()`, no
  padrão de `tests/Unit/Advocacia/`.
- **Nível B:** teste que prova que resposta ambígua vira `INDISPONIVEL` **sem cobrar**, nunca
  "consta processo".
- **Granularidade:** teste que prova que alvo sem município resolvível não é cobrado.
- 🔴 **Smoke pago:** salvar a saída em arquivo (`> smoke.txt 2>&1`) ANTES de rodar
  ([[feedback-smoke-pago-salvar-saida]]), e registrar no `smokes.md` do provedor.
- 🔴 **E2E antes de declarar pronto** — [[feedback-e2e-pega-o-que-teste-nao-pega]]: 27 testes verdes
  e 2 defeitos achados no 1º e2e real.

## 10. Decisões

| Data | Decisão | Por quê |
|---|---|---|
| 2026-09-14 | Unidade = documento que a origem emite, não os 4 do cliente | segue a origem; aproveita combinadas (DF/TO/PI) |
| 2026-09-14 | **Veredito binário já é produto** (Felipe) | a recusa é o sinal; 6 UFs só-negativa seguem vendáveis |
| 2026-09-14 | **Custo não elimina estado** (Felipe) | intermediação pelo molde do ONR |
| 2026-09-14 | **Sem trilha assistida** (Felipe) | estado sem caminho automatizável fica de fora |
| 2026-09-14 | **Não construir criminal estadual** | Res. CNJ 665/2025 art. 11-12 declara descontinuidade |
| 2026-09-14 | Granularidade é atributo DECLARADO da fonte | não existe "cível 1º grau nacional" como fonte única |
| 2026-09-14 | **A fila segue as PRAÇAS do cliente, não o esforço** (Felipe) | RJ → DF → BA; UF pequena entra depois. O PI sai da onda 1 |
| 2026-09-14 | **TJRS à venda** (Felipe), com as duas ressalvas escritas no card | o documento é o mesmo do balcão, e a recusa não cobra |

## 11. Log de progresso

- **2026-12-31**: sete portais relidos só por GET, sem emitir. Vale sobre o levantamento de setembro.
  [SE](../../provedores/tjse/certidoes.md): negativa grátis, sem login pessoal, 1º e 2º graus; é o candidato seguinte.
  [PI](../../provedores/tjpi/certidoes.md): só negativa, com reCAPTCHA e endereço completo; falta esclarecer o uso comercial.
  [RR](../../provedores/tjrr/certidoes.md): emite positiva pela norma, mas pedido de terceiro paga custas.
  [RN](../../provedores/tjrn/certidoes.md): o portal web saiu do ar e manda ao aplicativo do tribunal.
  [RO](../../provedores/tjro/certidoes.md), [AP](../../provedores/tjap/certidoes.md) e [PB](../../provedores/tjpb/certidoes.md): acesso bloqueado; nada medido no formulário.
- **2026-09-18** — **CPF nas 4, Niterói corrigida, revenda legada removida.** As quatro competências
  passam a vender para **CPF e CNPJ**, cada uma provada com certidão real (criminal `CADQ68565-BJN`,
  falência `CADQ68568-MNE`, fazendária `CADQ68578-NOP`). 🔴 **Testar Niterói achou um bug que a
  Capital escondia:** as três comarcas de porta própria NÃO compartilham a lista de finalidades —
  Niterói e Campos usam a do interior, e o id da Capital fazia o requerimento morrer sem recado.
  Quebrava cível, criminal e fazendária das duas, sem cobrar. ⚠️ **Captcha com teto próprio de
  420 s**: o padrão de 180 s derrubou 2 de 3 pedidos seguidos, sempre por estouro de espera (o mesmo
  sitekey resolve entre 68 s e 3+ min) — falhar ali custa só tempo, e desistir cedo faz o cliente
  repetir a compra. 🔴 **`certidao_tjrj` (revenda) saiu do produto**: fora do ar desde 2026-08-01,
  "Indisponível" na vitrine a R$ 2,00, zero venda no histórico.

- **2026-09-17 (5)** — 🟢 **RJ COMPLETO: as 4 competências do CJE vendendo.** A criminal fechou o
  ciclo sozinha: o pedido `2026.6936764.950-1` passou por *"Pré Análise"* (triagem humana), o
  tribunal liberou horas depois e **o sweep colheu sem intervenção** — certidão `CADQ68136-BVL`,
  Capital, NEGATIVA, PDF arquivado. É a prova de que o desenho de duas etapas aguenta a origem que
  demora: protocolo com captcha uma vez, conferência gratuita até sair.
  ⚠️ **O documento trouxe uma ressalva que nenhuma tela dizia:** a criminal lista SETE classes (o
  menu anuncia quatro), e as Auditorias da **Justiça Militar** saem com *"informação certificada
  somente pelo Distribuidor da Capital"* — pedida no interior, a certidão não responde por ela.
  Virou chip com peso 3. A janela de admin do TJRJ ficou vazia.

- **2026-09-17 (4)** — **As outras duas competências do CJE, a pedido do dono do produto.**
  🟢 `certidao_tjrj_fazendaria` **À VENDA**: execuções fiscais e dívida ativa, provada com a certidão
  `2026.6936770.818-1` (Petrópolis, CIC `CADF81935-HCX`, NEGATIVA). 🔴 O PDF **corrigiu o portal**: o
  menu promete "Dívida Ativa Federal" e o documento lista só Estado e Municípios — dívida da União
  corre na Justiça Federal. O card diz o que a certidão diz. 🔴 **`AFCapital` é a certidão de IMÓVEIS**
  na Capital; a de pessoa é `AFCapitalPessoa`, e o portal aceita as duas até o Resumo sem reclamar —
  daí o `competenciaCapital()` na base. 🟡 `certidao_tjrj_criminal` construída e **em janela de admin**:
  o pedido `2026.6936764.950-1` caiu em *"Pré Análise"* (triagem humana), que o motor agora reconhece
  como situação da origem e segue conferindo — de graça. ❌ A 5ª do menu, *Para Fim Especial* (`FE`),
  **não é pedível**: o seletor de finalidade volta vazio nos dois ramos.

- **2026-09-17 (3)** — **CPF e "outra comarca" destravados pelo "Onde consultar".** As duas certidões
  entraram em `fontes_por_uf`/`fontes_por_municipio`: o cliente informa UF e município na compra.
  Para CPF é o único caminho (98% dos CPFs sem município no cadastro), e sem eles o aviso sai antes do
  pagamento. 🔴 Ao ligar isso apareceu um bug do núcleo, anterior ao TJRJ: dentro do job o cadastral
  da Receita reescrevia a escolha, e a certidão saía na comarca da sede. Corrigido com a marca
  `_escopo_escolhido` — detalhe em `docs/produtos/consulta-cnpj/README.md`.

- **2026-09-17 (2)** — 🟢 **RJ À VENDA, PJ e PF.** Saiu da janela de admin por decisão do dono do
  produto, com a entrega provada. **PF provado no mesmo dia** com o CPF do dono (requerimento
  `2026.6932211.659-1`, NEGATIVA, CPF impresso conferido) e liberado só na **cível**. O CJE aceita
  PF com nome e CPF; nascimento e filiação vão quando existem, porque a busca é por semelhança. Um
  teste de feature trava o card FINAL (CIC, comarca, período e as três ressalvas), que o teste
  genérico não cobria: ele só passa pela etapa 1. Conferido na vitrine de cliente comum: o plano
  Equipe paga R$ 0,40 e o Brasil Salomão R$ 0,00 pelo acordo, o mesmo que TJDFT e TJRS. ⚠️ O
  2Captcha falhou 1 em 5 no modo invisível: o motor volta como nova tentativa, sem cobrar.

- **2026-09-17** — 🟡 **RJ CONSTRUÍDO E PROVADO, em janela de admin.** `certidao_tjrj_civel` e
  `certidao_tjrj_falencia` por robô próprio no CJE: R$ 1,00, **R$ 0,00 de provedor** (o ciclo custa
  um token de hCaptcha, ~R$ 0,03), duas etapas com conferência GRATUITA. Duas certidões reais
  emitidas com o CNPJ da casa, uma por ramo — `2026.6932155.102-1` (cível, Capital) e
  `2026.6932157.971-1` (falência, Petrópolis) —, PDFs abertos, vereditos conferidos, pedidos #41 e
  #42 colhidos pelo sweep e arquivados. A revenda `certidao_tjrj` segue fora do ar (`605`) e NÃO foi
  tocada. **Quatro coisas que a medição corrigiu, e cada uma teria custado uma entrega** (§2.3):
  o `/AdicionarRequerido` mata o requerimento; o `/SelecionarTipo` é da Fazendária, não da
  finalidade; o hCaptcha vai ao 2Captcha como INVISÍVEL embora a página o renderize visível; e a
  etapa 2 é POLLING, não entrega por e-mail. 🔴 **Dois bugs que o teste pegou antes do cliente:** o
  PDF é `Identity-H` e sem aplicar o `ToUnicode` toda certidão sairia INDETERMINADA; e
  `mb_chr(48) ?: '?'` apagava **só o dígito zero** (`"0"` é falsy em PHP), entregando
  `63.112.97?/???1-?7` no lugar do CNPJ. O card do cliente diz ONDE e DESDE QUANDO ("na Comarca da
  Capital, no período de 14/09/2006 a 14/09/2026"), e leva as duas ressalvas que o documento
  declara: busca **por semelhança** de nome e **distribuições em curso**. ⏭️ Falta: a decisão de
  abrir a venda e o ramo PF, que a origem atende e nós não exercemos.

- **2026-09-16 (4)** — **A ressalva ganhou ATALHO para a fonte que cobre a lacuna.** O chip declara
  `complemento` ao lado da frase `leitura` (as duas afirmam a mesma coisa por lados opostos), e o card
  mostra um link que **pré-seleciona** aquela fonte em `/app/consultas?fonte=…&documento=…` — o mesmo
  caminho do alerta de vencimento. Preço à vista e confirmação do cliente: fan-out automático segue
  proibido. 10 destinos: a criminal do TJAL leva à pesquisa processual do 1º grau (o processo em curso
  que ela não acusa), as do TJSP levam à certidão gêmea que falta. 🔴 **Pesquisa processual nunca se
  anuncia como certidão** — o rótulo diz "Pesquisar processos … · não é certidão" (lote 324).
  O atalho some quando a complementar já está no mesmo resultado, quando a fonte está em janela de
  admin (medido: a criminal de 2º grau do TJSP não aparece) e quando não existe destino — é o caso da
  **criminal do TJDFT**, que avisa sobre processo em curso e não tem pesquisa processual do DF no
  catálogo. Essa é a fonte que o atalho pede a seguir.

- **2026-09-16 (3)** — **A ressalva de leitura chegou à TELA e ao PDF, com uma fonte só.** O
  `ResultadoDetalhePresenter` põe `ressalvas_leitura` no bloco (lidas de `RessalvaDeLeitura`, a
  mesma dos e-mails), a view desenha a faixa âmbar **"Como ler esta certidão"** no topo do card, e o
  PDF do lote a imprime. Cobre as 18 fontes com `leitura` no chip — TJSP, MPSP, TJRS e TJAL
  inclusive, que não mostravam nada. 🔴 O render achou uma **duplicação**: TJDFT e TJMG ainda
  escreviam a ressalva na mensagem, e o card a exibia duas vezes. A fonte parou de escrever;
  `ressalvasDeLeitura()` saiu das 5 classes, e a mensagem do TJMG ficou só com o fato do documento
  ("emitida para a comarca de BELO HORIZONTE"). ⚠️ Nos cards FECHADOS a faixa não aparece — o
  cliente vê só o selo "Regular" até clicar em "Ver detalhes".

- **2026-09-16 (2)** — 🟢 **DF À VENDA.** As quatro certidões saíram da janela de admin por decisão
  do dono do produto, com as ressalvas que a medição achou escritas nos cards com peso 4 — polo
  passivo (cível e falência), condenação transitada em julgado (criminal e especial) e a
  sobreposição da especial com a cível. As duas primeiras viajam também **no resultado**, porque o
  card não sobrevive à compra. O **DF vira a 4ª praça vendendo**, junto de SP, MG e RS.

- **2026-09-16** — 🟢 **TJDFT COMPLETO: as 4 certidões que a origem emite**, por decisão do dono do
  produto ("todas que existem"). Somam-se `certidao_tjdft_criminal` e `certidao_tjdft_especial`
  (cível + criminal num documento) às duas do dia anterior, mesmo preço e mesmo custo zero.
  - **A origem tem 4, e agora está esgotada.** O 5º tipo do enum (`ANTECEDENTES_PENAIS`) é INTERNO
    do NUCER: o POST externo devolve `422 RecordInvalid` (medido). O rádio público confirma os 4.
  - 🔴 **A criminal tem uma regra que muda o produto, e ela veio da carta de serviço:** *"a certidão
    criminal será negativa se não houver sentença condenatória criminal transitada em julgado ou se
    o processo tiver sido arquivado"*. **Alvo com inquérito ou ação penal EM CURSO recebe NEGATIVA.**
    Está no card com peso 4, nas duas fontes que têm metade criminal — é a mesma classe de armadilha
    de [[project-falso-nada-consta-lista]], e quem compra due diligence tem de ler isso ANTES.
  - 🔴 **O card NÃO sobrevive à compra — e a ressalva que decide tem de estar no RESULTADO.**
    `advocacia.catalogo_fontes.especificidades` é lido pela vitrine e pela tela de seleção; o
    `ResultadoDetalhePresenter` **não o enxerga**. A primeira versão da criminal deixava o aviso de
    condenação só no card, e o resultado dizia apenas *"NADA CONSTA de distribuição de ações
    criminais"* — que é ficha limpa sobre quem pode ter ação penal em curso. Hoje o contrato é
    `ressalvasDeLeitura()` (abstrato), as ressalvas entram na mensagem, e um teste guarda o par
    card↔resultado para eles não divergirem. ⚠️ Aviso de COMPRA ("esta certidão contém a cível")
    fica fora do resultado de propósito: depois da compra é ruído.
  - 🔴 **A ressalva de POLO deixou de ser global e virou declaração POR FONTE** (`ressalvaPolo()`,
    abstrata de propósito). A carta restringe ao polo passivo a CÍVEL e a de FALÊNCIAS; da CRIMINAL
    e da ESPECIAL ela diz "em nome da pessoa a respeito da qual foi solicitada a certidão", **sem
    recorte**. A versão de 15/09 apendava a ressalva a todas — afirmar restrição que a origem não faz
    levaria o cliente a descartar como "meio quadro" uma certidão que é o quadro inteiro.
  - ⚠️ **A ESPECIAL contém a cível**, e o card diz isso com peso 4: comprar as duas é pagar duas
    vezes pelo mesmo acervo. Ela NÃO contém a de falências, que é da vara especializada. E o veredito
    dela é combinado — uma POSITIVA não diz de que lado veio.
  - E2E nos 4, com os dois alvos: casa negativa nas 4; BRB **negativo na criminal** e **positivo na
    especial** (5.845 processos). ⚠️ Conferido item a item: as competências da especial do BRB são
    **todas cíveis** — a metade criminal dele é vazia, e não há indício de que a especial revele
    criminal que a criminal esconda.

- **2026-09-15** — 🟢 **TJDFT CONSTRUÍDO** (a praça DF, §7): `certidao_tjdft_civel` e
  `certidao_tjdft_falencia`, PJ, R$ 1,00, **R$ 0,00 de custo**, nascidas em
  `advocacia.fontes_janela_admin`. O canal do NUCER é uma **API REST pública**
  (`cnc-api.tjdft.jus.br`), e o contrato inteiro saiu do bundle da SPA ANTES de qualquer chamada:
  **sem captcha, sem login**, três requisições, emissão **síncrona em 0,34 s**.
  - **Os TRÊS desfechos foram exercidos contra a origem**, com seis certidões reais e gratuitas:
    NEGATIVA (as 4 naturezas do CNPJ da casa), **POSITIVA** (BRB cível, **313 páginas / 5.797
    processos**, cada um com classe, número CNJ, vara e data) e **POSITIVA COM EFEITOS NEGATIVOS**
    (BRB falência). O terceiro título é a armadilha do CNDT por outra origem — contém as duas
    palavras, e um `str_contains` ingênuo erraria em qualquer das duas direções.
  - **A cível cobre "1ª e 2ª Instâncias" num documento só** (impresso no PDF), o que fecha o "não
    verificado" do levantamento e resolve as DUAS primeiras prioridades do cliente num pedido.
  - 🟢 **O CNPJ é a chave e quem consulta a Receita é o tribunal** — o inverso do TJRS. CNPJ
    inexistente é barrado no passo 1 (`500 ErroNaConsultaReceita`) e nunca chega à emissão: não há
    como fabricar um "nada consta".
  - ⚠️ Dois achados que mudam o que o cliente compra, escritos nos cards: a certidão cobre **só o
    POLO PASSIVO** (chip peso 4), e pedido que cai em **análise do NUCER** não sai na hora — volta
    INDISPONÍVEL sem cobrar, e **não é veredito**.
  - ⚠️ O acervo do tribunal é **compartilhado**: certidão vigente pedida por terceiro é devolvida em
    vez de reemitida. O card declara a data quando o documento é de outro dia.
  - 🔴 A URL do PDF é presignada com **900 s** de vida — o download é in-process, na mesma execução.
  - 36 testes (3 arquivos) sobre **PDFs reais** + e2e nos três desfechos pelo motor de produção. O
    e2e achou o que os testes não achariam: o aviso de reaproveitamento saía sobre certidão emitida
    no mesmo minuto. Medição completa em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/recon-certidoes-27-ufs/DF.md` e na memory
    [[project-tjdft-nucer-api-publica]]. **Próximo: BA** (§7).

- **2026-09-21 (tarde)** — 🟢 **TJRS: 7 → 11, com o ramo PF PROVADO.** Os quatro campos que a
  origem cobra de pessoa física foram isolados em três rodadas (**RG, órgão expedidor, nome da mãe e
  data de nascimento** — sem eles os 12 recusam), e com eles **11 dos 12 documentos emitiram**. As 7
  de 1º grau passaram a aceitar CPF, e nasceram **+4 fontes só de PF**: alvará de folha corrida,
  criminal de 1º grau e as duas de 2º grau da LC 135/2010. 🔴 **As quatro não são o que o nome
  sugere** — as criminais certificam CONDENAÇÃO com trânsito em julgado (não distribuição), e as de
  2º grau são de INELEGIBILIDADE (o PDF diz que "não atesta, necessariamente, a existência de
  condenações"). Vendidas com nome honesto, por decisão do dono do produto. 🔴 **E o cível de 2º
  grau identifica pelo RG, não pelo nome**: imprime o nome do cadastro DO TRIBUNAL (medido:
  enviado "DAIGE", voltou "MOSER") e não imprime CPF — a conferência de identidade ali é por RG.
  Ficha: [`certidoes-distribuicao-tjrs.md`](certidoes-distribuicao-tjrs.md).

- **2026-09-21** — 🟢 **TJRS COMPLETO no que a origem dá para PJ: 2 → 7 certidões.** Os **12**
  documentos do formulário foram emitidos um a um (`tjrs:smoke`, R$ 0) e o CNPJ emite em **sete** —
  toda a família "Cível Negativa de 1º Grau". Entraram `certidao_tjrs_familia`,
  `certidao_tjrs_orfanologica`, `certidao_tjrs_insolvencia`, `certidao_tjrs_execucao_patrimonial` e
  `certidao_tjrs_execucao_fiscal`, PJ, R$ 1,00, custo R$ 0,00. 🔴 **O RS não tem cível de 2º grau
  para PJ**: o único 2º grau online é o da LC 135/2010 e o formulário dele não publica campo de CNPJ
  nem de endereço — ausência da origem, não gap nosso. Alvará (0) e criminal de 1º grau (2) também
  recusaram para CNPJ. O ramo **PF** do provider foi construído e **não** foi provado: o POST mínimo
  (sem RG/mãe/nascimento) recusou nos 12. Ficha: [`certidoes-distribuicao-tjrs.md`](certidoes-distribuicao-tjrs.md).

- **2026-09-14 (noite)** — 🟢 **TJRS À VENDA**: `certidao_tjrs_civel` (tipo 3)
  e `certidao_tjrs_falencia` (tipo 7), PJ, R$ 1,00, **R$ 0,00 de custo** (3 requisições HTTP, sem
  captcha). Provado nos dois desfechos pelo motor de produção: certidão NEGATIVA com código de
  controle e validade de 90 dias, e a recusa devolvida como INDISPONÍVEL sem cobrar. O smoke de 3
  alvos do §5 eliminou o nível B no estado. A venda foi aberta no mesmo dia, por decisão do dono do
  produto, com as duas ressalvas da medição escritas no card (busca por NOME; recusa que não
  distingue processo de homônimo). **Na mesma conversa a fila foi repriorizada**: as praças do
  Brasil Salomão passam à frente do esforço, e o próximo é o **RJ** (§7).

- **2026-09-14 (tarde)** — **Reconferência das ondas 1–2 antes de codar** (§2.2): AL já vendia desde
  09-12; **AM sem modelo online** (sai do escopo); **PI** com captcha nos dois canais e 1ª instância
  migrada para a Plataforma Europa; **RJ** com passo de comarca no assistente. Decisões do Felipe:
  AM fora · emissão real sobre o CNPJ da casa autorizada · smoke de 3 alvos autorizado, com o alvo
  escolhido por medição · **preço R$ 1,00** onde a origem é gratuita · RJ como caminho direto com
  entrega por e-mail. Plano de execução (local, fora do git):
  `docs/superpowers/plans/2026-09-14-certidoes-distribuicao-ondas-1-2.md`.
- **2026-09-14** — Levantamento dos **27 TJs concluído**: 25 emitem a cível online, 1 não (MA), 1 a
  verificar no 1º grau (PR). 13 gratuitos, 10 estaduais, 6 por comarca. Descoberto que
  `SajDistribuicaoDiretaFonteBase` já serve a família e-SAJ. Registradas a Resolução CNJ 665/2025
  (CNC) e a 121/2010 art. 8º (âncora da gratuidade pela internet). Pendência de admin **#27** aberta.
  Spec escrita. **Nenhuma linha de código.**
