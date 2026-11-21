---
status: em-andamento
atualizado: 2026-11-12
owner: OficialData
tags: [recon, fase-0, registro-civil, crc, onrcpn, obito, certidao, emolumento, convenio]
---

# CRC Nacional (ON-RCPN) — a porta da certidão de óbito

> **Fase 0 do [`playbook-rpa-novo.md`](../../plataforma/rpa/playbook-rpa-novo.md), medida em 2026-09-01. Custo: R$ 0,00.**
> Nenhuma chamada paga foi feita — os endpoints de referência e de preço respondem sem sessão, e o
> `busca/obito` foi sondado com **corpo vazio**, que devolve o contrato pela validação antes de
> qualquer cobrança.

## Documentos neste diretório

| Doc | Assunto |
|---|---|
| `README.md` (este) | Fase 0 medida: hosts, contrato do `busca/obito`, tabela de emolumento das 27 UFs, cobertura e **os termos que vedam o robô no portal do cidadão** |
| [`sdd.md`](crc-sdd.md) | Desenho da automação: 3 degraus de produto, transporte trocável (assistido → convênio → RPA), máquina de estados, dinheiro, testes e as 8 fases |

## Por que este alvo existe

`obito` (R$ 0,36 de custo) e `obito_parentescos` (R$ 1,44) já entregam **a data do falecimento** e
estão no ar. Nenhuma das duas é **certidão**: são base revendida da Direct Data, marcadas
`Fornecedor Externo`, não aceitam `GERARCOMPROVANTE` e saem com comprovante NOSSO. Quem precisa
instruir inventário precisa do documento do cartório de registro civil, e
**não há registro civil em nenhum dos dois provedores do catálogo** — nem InfoSimples nem Direct
Data (ver [`../../provedores/directdata/README.md`](../directdata/README.md) § 6).

O `registro-civil/val-cert-eletr` da InfoSimples **valida** certidão já emitida. Não emite.

## 0.1 Existe canal oficial? Existe — e é HTTP, não RPA

`www.registrocivil.org.br` é o portal do ON-RCPN. A camada de serviço é
**`https://api-rc.registrocivil.org.br/api/`**, tudo `POST` com JSON.

| Host | Papel |
|---|---|
| `www.registrocivil.org.br` | SPA do cidadão — bundle único `/js/rc-*.js` (4,2 MB), publica o contrato inteiro |
| `api-rc.registrocivil.org.br` | **API do portal.** Referência, preço, busca, carrinho, pedido, pagamento |
| `sistema.registrocivil.org.br` | intranet do cartório (redireciona para `home.registrocivil.org.br/login`) |
| `certidao.registrocivil.org.br/validar` | validação pública de certidão emitida |
| `certidaoh.registrocivil.org.br/api/docs` | Swagger das **novas APIs de certidão eletrônica** — público, mas é para o sistema DO CARTÓRIO gerar o documento, não para terceiro pedir |

⚠️ **Não confundir as duas APIs.** A do `certidaoh` é do lado de quem EMITE (software de cartório,
prazo de adequação do ON-RCPN). A nossa é a do portal, do lado de quem PEDE.

## Contrato medido (sem sessão)

Endpoints de referência e de preço responderam `200` a `POST` com corpo mínimo, **sem token**:

```
POST /api/busca/estados-disponiveis   → 27 UFs (uf, entidade_id, data_inicial)
POST /api/cartorios/uf                → 27 UFs        (+ /cartorios/uf/cidade, /cartorios/cidade/cartorio,
                                                        /cartorios/cartorio/cnj, /cartorios/geolocalizacao)
POST /api/valores/certidao/uf {"uf":"SP"}  → [{"valor":"45,96"}]
POST /api/valores/busca      {"uf":"SP"}  → valor_busca, valor_busca_crc, taxa administrativa, ISSQN
```

Rota sem o verbo certo devolve **`405`**, não `404` — sondar caminho às cegas conclui menos ainda
que o playbook § 0.6 já avisava. O bundle é que conclui.

### `busca/obito` — o contrato saiu da validação

`POST /api/busca/obito` com `{}` devolve `422` listando os campos obrigatórios:

```
pagamento.metodo                    busca.uf
pagamento.valores.valor_busca       busca.nome_registrado
pagamento.total_com_taxa_bancaria   busca.sobrenome_registrado
busca.usuario_id                    busca.data_registro_inicio
busca.usuario_cpfcnpj               busca.data_registro_fim
```

Três fatos de produto saem daí, e nenhum é acabamento:

1. 🔴 **A busca é por NOME e por UF, com janela de data — não por CPF.** O alvo entra como
   `nome_registrado` + `sobrenome_registrado`, exatamente a situação de
   [[project-fonte-sem-documento-casa-por-nome]]: o resultado é indício, e casar homônimo é
   problema nosso. O CPF que já temos serve para escolher o registro certo depois, não para pedir.
2. 🔴 **A busca é POR ESTADO.** Não existe varredura nacional numa chamada — é o mesmo desenho da
   prévia do ONR ([[project-cobertura-previa-onr-cartorios]]). Varrer o Brasil é 27 buscas pagas.
3. 🔴 **O pagamento vai no MESMO corpo da busca.** `pagamento.metodo` +
   `pagamento.total_com_taxa_bancaria` viajam junto: não há "consultar e depois pagar". E
   `busca.usuario_id`/`usuario_cpfcnpj` provam que a conta do portal é parte do contrato — sem ela
   não há chamada.

## Preço da origem — medido nas 27 UFs

**Busca: R$ 5,00, plana em todo o país** (`valor_busca_crc: 5,00`, taxa administrativa e ISSQN
zerados na resposta pública).

**Certidão: emolumento por UF, e o espalhamento é de ~10×.**

| Faixa | UFs | R$ |
|---|---|---|
| até 30 | AL 18,60 · RR 22,13 · AC 26,80 · MT 29,40 | — |
| 30–60 | RO 34,98 · ES 43,20 · BA 43,86 · DF 44,28 · SP 45,96 · SC 49,06 · MA 53,58 · AP 55,21 · MS 55,51 · TO 56,97 · RS 57,20 · PR 58,89 | — |
| 60–100 | PB 62,39 · MG 63,83 · CE 68,26 · PE 68,41 · SE 71,65 · PI 75,39 · GO 90,65 · AM 97,00 | — |
| acima de 100 | RN 102,79 · **RJ 170,36** · **PA 182,65** | — |

⚠️ **Emolumento de 18 a 183 reais muda a natureza do produto.** As fontes da vitrine custam
centavos; esta custa até 40× o preço cheio de uma fonte comum. Preço fixo por chave não serve —
tem de ser `FontePrecoDinamico` lendo a UF, como o RI Digital
([[project-preco-onr-so-margem-percentual]]), e o emolumento tem de entrar em `provedor_custos` no
ato ([[project-emolumento-fora-do-ledger]]).

## Cobertura

As 27 UFs estão em `estados-disponiveis`. Só duas declaram piso de acervo: **SP a partir de 1940**
e **PE a partir de 1976**. As outras 25 vêm com `data_inicial: null` — o que **não** quer dizer
"tudo indexado": quer dizer que a origem não declara o piso, e óbito antigo pode simplesmente não
constar. Isso é aviso de tela, não nota de rodapé.

## O que a Fase 0 NÃO respondeu

| Pergunta | Por que importa | Como fechar (grátis) |
|---|---|---|
| ~~Os termos do SERVIÇO permitem automação?~~ | **RESPONDIDO em 2026-09-01, e é NÃO** — ver § Termos abaixo | fechado, custo R$ 0 |
| Conta **PJ** pode pedir por terceiro? | Medido 2026-09-02: **conta PJ é consequência do convênio**, não caminho para ele (`login-pj` exige `localStorage['fluxo-conveniado']`) | **encaminhado ao `convenios@onrcpn.org.br` em 2026-09-03** — ver § A porta 3 tem endereço |
| O resultado da busca traz **cartório + livro + folha**? | É o que transforma "achei o registro" em "sei onde pedir a certidão". Sem isso a busca não encadeia no pedido | 1 busca paga (R$ 5,00) num óbito conhecido |
| Prazo de entrega da certidão | Decide se é `FonteDuasEtapas` de horas ou de dias, e o texto da tela | mesmo pedido do item acima |
| O PDF sai por API? | § 0.5. **Indício positivo:** o bundle tem `responseType:"arraybuffer"` — existe download binário. Falta saber se é da certidão ou só do recibo | grep já feito; confirmar no pedido real |

## 🔴 Os termos vedam o robô sobre o portal do cidadão

O texto do *Termo de aceite de uso do portal Registro Civil* está **embutido no próprio bundle**
(`termsOfUseModal`) — não precisou de login para ler. A cláusula que decide:

> "Não faça uso indevido dos serviços disponibilizados pelo Registro Civil. Por exemplo, não
> interfira com nossos serviços nem **tente acessá-los por um método diferente da interface e das
> instruções que fornecemos**."

E, logo adiante, a que puxa a empresa para dentro:

> "Se você estiver usando nossos serviços em nome de uma empresa, esta empresa aceita estes termos.
> Ela isentará de responsabilidade e **indenizará** o Registro Civil, ARPEN e suas afiliadas [...]
> de qualquer reivindicação, processo ou ação judicial proveniente de ou relacionado ao uso dos
> serviços ou à violação destes termos."

Ou seja: bater direto no `api-rc` com robô é exatamente o "método diferente da interface" vedado, e
quem responde por isso é a OficialData, não o operador. Diferente do RI Digital — lá a vedação era
**escopada em um serviço só** e sobrou caminho; aqui ela é geral e vem com cláusula de indenização.

**Isso não mata o alvo, muda o veículo.** O playbook § 0.1 já dizia que canal oficial é o destino e
RPA é ponte; aqui a ponte não existe. O caminho é o **convênio CRC** (Provimento 46 do CNJ,
consolidado no Código Nacional de Normas), que a ARPEN celebra com órgão público **e com pessoa
jurídica de direito privado** — a PJ privada paga custas e emolumentos, o órgão público isento é que
entra "sem ônus".

O que o modelo de termo de convênio publicado pela ARPEN-SP impõe, e que é desenho de produto, não
burocracia:

- **Gestor do convênio nomeado**, e acesso **individualizado por certificação digital**, com validade
  de 12 meses e renovação pedida com 30 dias de antecedência.
- **Termo de confidencialidade assinado no primeiro acesso**, por usuário credenciado.
- Todo acesso é **identificado e monitorado**; uso indevido suspende a base na hora.
- 🔴 **Vedação expressa de repassar as informações a terceiros ou transferir o acesso.** Essa é a
  cláusula que precisa de leitura jurídica antes de qualquer linha de código: ela foi escrita para
  o convenente que consome para atividade institucional própria, e o nosso caso é **revenda a
  cliente final**. Pode ser que o termo da PJ privada seja outro — mas presumir isso é o erro caro.
- A ARPEN não se responsabiliza por **falso-positivo/falso-negativo** de busca por nome impreciso, e
  manda procurar no cartório de origem. Confirma, do lado deles, o que a busca por nome já dizia.

## O que o termo lido permite — e o que a LEI já permitia

O termo de convênio publicado pela ARPEN-SP é o modelo de **ente público** (o exemplar lido é
ARPEN × SEAP/AM, 2021). O modelo de **PJ privada não é publicado** — pede-se à central. Mas o
Provimento 46 do CNJ é expresso: a CRC pode ser consultada por entes públicos (isentos) **e por
pessoas naturais ou jurídicas privadas, sujeitas ao pagamento de custas e emolumentos**. Não há
vedação de origem — há preço.

🔴 **A distinção que destrava o produto: BUSCA ≠ CERTIDÃO.**

| | O que é | Quem pode | Precisa de convênio? |
|---|---|---|---|
| **Busca na base CRC** | varrer o acervo nacional por nome/UF e descobrir onde está o assento | credenciado | **sim** — é a base de dados da central, com termo de confidencialidade e vedação de repasse |
| **Certidão** | o documento do cartório, com fé pública | **qualquer pessoa** | **não** |

**Lei 6.015/73, art. 17:** *"Qualquer pessoa pode requerer certidão do registro sem informar ao
oficial ou ao funcionário o motivo ou interesse do pedido."* E o parágrafo único desenha justamente
o acesso automatizado: *"O acesso ou envio de informações aos registros públicos, quando realizados
por meio da internet, deverão ser assinados com uso de **certificado digital** que atenda os
requisitos da ICP-Brasil."*

Ou seja: pedir certidão de óbito de terceiro **não** exige justificativa, não exige parentesco e não
exige convênio — e a lei prevê o acesso pela internet assinado com certificado ICP-Brasil, que é
exatamente o A1 que a casa já opera (e-CAC, SEFAZ-MG por mTLS, gov.br). A cláusula de "não repassar
a terceiros" do termo de convênio incide sobre **os dados da base**, não sobre a certidão que a
própria lei declara pública.

## ONR não serve — mas o irmão dele sim

**ONR = Operador Nacional do Registro de IMÓVEIS.** É o que já consumimos (`registradores_matricula`,
`registradores_certidao`, `pesquisa_previa_bens`). Não tem óbito, não tem pessoa natural, e não vai
ter: registro de imóveis e registro civil são acervos e delegações diferentes.

O equivalente para pessoa natural é o **ON-RCPN** (Operador Nacional do Registro Civil das Pessoas
Naturais), que **assumiu oficialmente a administração da CRC** — antes tocada pela ARPEN. Junto vem o
**SERP** (Lei 14.382/2022), cujo objeto legal inclui *"recepção e envio de documentos, expedição de
certidões e prestação de informações em meio eletrônico"*. Isso muda o interlocutor do convênio e
melhora a posição: dever legal de interoperar é mais forte que discricionariedade de associação.

## O que o ON-RCPN publica é o lado do CARTÓRIO (medido 2026-09-02)

Ticket 20260902000012 no Suporte Desenvolvedores respondeu com
[`onrcpn.org.br/documentacao-tecnica`](https://onrcpn.org.br/documentacao-tecnica/) e foi fechado
sem responder as perguntas. As 6 publicações de lá são **todas da serventia**: Serviço de Eventos do
e-Protocolo 2.0 · API e-Proclamas/Livro D · Certidões Eletrônicas · API do e-Óbito V1 (que
REGISTRA o óbito, não emite certidão) · Movimentação Carteira · Registro de Nascimento (unidade
interligada).

🔴 **O achado que importa está no Comunicado 017/2025**: ele abre com *"Prezados registradores"* e
descreve a API de Certidões Eletrônicas como a **recepção**, pelos sistemas internos das serventias,
de pedidos originados em **7 fontes** — entre elas o site do registro civil e o e-Protocolo.

Logo: a API publicada é o **cano do lado do cartório**. Quem é de fora entra por uma daquelas 7
origens, e a pergunta certa deixou de ser "vocês têm API?" e passou a ser **"qual das 7 origens
aceita PJ não-cartorária, e como se credencia nela?"**.

Some-se o que o bundle do portal já dizia: `usuarios/login-pj` existe, mas a tela que o chama exige
`localStorage['fluxo-conveniado']` — sem convênio ela redireciona para a home. E o IdRC (Keycloak,
realm `IDRC`) só oferece IdRC, ICP-Brasil e gov.br, com escopos de **pessoa** (`sexo`,
`data_nascimento`, `foto_de_perfil_url`). **Conta PJ é consequência do convênio, não caminho para
ele.**

⚠️ Enquanto isso, operar com conta de pessoa física funciona (art. 17 não exige vínculo), mas põe o
emolumento e a responsabilidade num CPF — aceitável para os primeiros pedidos, não como regime.

## As quatro portas, por tempo até faturar

| # | Porta | Prazo | Custo de abrir | Bloqueio |
|---|---|---|---|---|
| 1 | **Pedir à InfoSimples** — ela já tem o namespace `registro-civil/` (1 slug: `val-cert-eletr`) e já revende `registradores/*` | semanas | R$ 0 | vontade do fornecedor |
| 2 | **Conta PJ no portal + atendimento assistido** — humano usa a interface, que é o que o termo manda | dias | emolumento | escala (é humano) |
| 3 | **Convênio CRC com o ON-RCPN** — canal `convenios@onrcpn.org.br` (§ abaixo) | meses | emolumento + A1 | **pedido enviado 2026-09-03, aguardando** |
| 4 | **RPA** | — | — | só se a porta 3 permitir |

A escada da casa manda **fazer o `curl` no portal ANTES de pedir ao provedor**, e o RPA é sempre o
último degrau (memory [[feedback-escada-fonte-faltante]]). O `curl` está feito e medido — a porta 1
pode ser aberta hoje, com a tabela de emolumento e o contrato do `busca/obito` em mãos, que é
exatamente o que um fornecedor pede para orçar.

## A porta 3 tem endereço: `convenios@onrcpn.org.br` (2026-09-03)

O ticket 20260902000012 foi reaberto com as perguntas certas e o Suporte respondeu **encaminhando**,
não recusando:

> "o encaminhamento de propostas, dúvidas ou requerimentos referentes à celebração de convênios com
> o Operador Nacional do Registro Civil de Pessoas Naturais (ON-RCPN) deve ser realizado diretamente
> por meio do endereço eletrônico **convenios@onrcpn.org.br**, desta forma procederá à análise
> técnica **e jurídica** necessária"

Dois fatos de processo saem daí:

1. **O Suporte Desenvolvedores não decide convênio, e não sabe do lado de fora.** As duas respostas
   dele foram o link da documentação da serventia e este encaminhamento. Perguntar de novo ali é
   receber o mesmo link — a pergunta certa vai por e-mail, não por ticket.
2. **Existe análise jurídica formal.** Não é cadastro nem formulário: é proposta avaliada. Isso
   confirma o prazo de meses da tabela acima e reforça pedir a resposta **por escrito** antes de
   qualquer código.

### O que foi perguntado (enviado 2026-09-03, aguardando resposta)

| # | Pergunta | Por que trava |
|---|---|---|
| 1 | Existe modelo de termo para **PJ de direito privado**? Enviar o vigente | o único modelo publicado é de ente público (ARPEN × SEAP/AM, 2021) |
| 2 | O convênio é exigido para a **busca**; o **requerimento de certidão** (art. 17 da Lei 6.015/73) depende dele ou tem canal próprio? | é a distinção BUSCA ≠ CERTIDÃO que destrava o produto |
| 3 | 🔴 A **cláusula de não repassar a terceiros** alcança a entrega, ao cliente que pediu e custeou, do resultado e da certidão? | nosso caso é revenda; presumir que o termo da PJ privada é mais frouxo é o erro caro |
| 4 | O acesso por certificação digital admite **e-CNPJ A1 em uso por sistema**, ou exige e-CPF por usuário nomeado? | decide se o transporte pode ser automatizado ou fica preso a operador humano |
| 5 | Qual **interface** o conveniado recebe (API, portal com login PJ, ambos)? Há documentação do lado do **requerente**? | tudo que o ON-RCPN publica hoje é do lado da serventia |
| 6 | Liquidação: **por pedido ou carteira pré-paga** com prestação de contas? | define se o emolumento entra em `provedor_custos` no ato ou por conciliação |
| 7 | Prazo médio de análise e formalização | decide se a porta 2 é ponte ou é o regime |

🔴 **A 3 é a que precisa de resposta escrita antes de linha de código.** A 4 é a que decide se um
dia existe transporte automatizado — se o acesso for cravado em e-CPF de usuário nomeado, o
atendimento assistido deixa de ser ponte e vira o regime definitivo.

### O que NÃO para enquanto isso

Convênio é de meses; o produto já está construído e **gateado**, esperando só conta e operador
(`CRC_CERTIDAO_OBITO_HABILITADO=false` + chave fora de `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`).
As portas 1 e 2 correm em paralelo e não dependem da resposta:

- **Porta 1 — pedir à InfoSimples (R$ 0).** O que um fornecedor pede para orçar já está medido nesta
  página: contrato do `busca/obito` (o `422` com os campos obrigatórios), busca R$ 5,00 plana nas 27
  UFs e a tabela de emolumento estado a estado. O namespace `registro-civil/` já existe no catálogo
  deles.
- **Porta 2 — conta no portal + atendimento assistido (dias).** É o que o termo manda: humano na
  interface. ⚠️ Sem convênio a conta é de **pessoa física** — o emolumento e a responsabilidade
  ficam num CPF, o que serve para os primeiros pedidos e **não** como regime.

## Quem já tem convênio — e o convênio PAGO existe (pesquisa 2026-11-12, R$ 0)

Pesquisa em fonte pública, sem contato com a origem. Há **dois modelos** de termo publicados, e o
que este doc lia até aqui era só o primeiro:

| Modelo | Exemplo publicado | Ônus | Repasse a terceiros |
|---|---|---|---|
| Cooperação sem ônus (ente público) | [CGE-SP × ARPEN, 27/03/2023](https://www.controladoriageral.sp.gov.br/files/Parcerias_4/009.00001983.2023-52%20-%20ARPEN%20termo.pdf?rendition=Original) | nenhum | 🔴 **proibido** (cláusula VIII + Termo de Confidencialidade); desvio de finalidade cobra os emolumentos + 100% de multa |
| **Convênio oneroso** | [TCM-SP × ARPEN Brasil (ARPEN-SP anuente), 29/05/2020](https://portal.tcm.sp.gov.br/Management/GestaoPublicacao/Documento?id=33390) | tabela do Comitê Gestor, boleto até dia 10, reajuste IGP-M | sem vedação expressa no termo; rescinde por "desvio da finalidade" |

**Tabela do Comitê Gestor da CRC (aprovada em 16/10/2019 — conferir o valor vigente):**

| Serviço | Retorno | R$ |
|---|---|---|
| Web service — consulta simples | flag óbito/nascimento/casamento/interdição/união estável (S/N) + data | 0,50 |
| Web service — consulta qualificada | matrícula, nome, filiação, data do registro e do ato, nome do cartório | 1,00 |
| Monitoramento | alerta de alteração no registro indicado | 0,35/mês por nome |
| Franquia mínima | — | 400,00/mês |

🔴 **A entrada do web service é por CPF** (nascimento: `cpf_registrado` + genitores + data;
casamento: CPF dos dois cônjuges). Isso resolve o homônimo que a busca por nome do portal (R$ 5,00)
não resolve, e a consulta qualificada devolve **cartório + matrícula** — o elo que encadeia o pedido
da certidão. O cadastro pede dados do conveniado (nome, CNPJ, endereço, contato) e de um responsável
(CPF); a CRC devolve uma chave de acesso.

**Conveniados localizados:** quase todos públicos — TCM-SP, CGE-SP, MP-SP, MP-RJ, MPC-SP, MP-RR,
TJDFT, TRE-SP, STJ, Defensoria-SC, SEAPs de 26 UFs (CRC-Jud prisional), Receita Federal (CPF),
Dataprev/INSS, MRE (consulados) e o acordo ON-RCPN × CNJ/MJ/COAF. **Privado, um só:** a Conecta
Soluções Associativas (Life Checking, ~2022), que monitora óbito por CPF e **revende a fundos de
pensão associados à Abrapp** — substituiu o Sisobi. É o precedente de PJ privada atendendo terceiros
com dado da CRC. Nenhum banco, bureau ou despachante apareceu. A ARPEN-SP alerta, em 30/04/2025,
contra "sites de terceiros que atuam como despachantes".

**O que muda no pedido de 03/09:** pedir o produto que **já tem preço** (web service simples +
qualificada + monitoramento, no modelo oneroso do TCM-SP), citar o precedente Conecta e perguntar se
esse modelo admite consulta para atender cliente que declara a finalidade. A pergunta 3 (repasse)
fica mais estreita: o modelo oneroso não traz a vedação expressa do modelo sem ônus.

## Desenho provável (SDD em [`sdd.md`](crc-sdd.md))

Cadeia de 3 passos, e ela já tem gêmeo pronto no código — o RI Digital:

| Passo | Chave | Custo origem | Natureza |
|---|---|---|---|
| 1 · triagem | `obito` (já no ar) | R$ 0,36 | morreu? em que data? |
| 2 · localizar o assento | `busca/obito` por UF | R$ 5,00 | nome + UF + janela de data → registro |
| 3 · certidão | pedido no cartório | R$ 18,60 a R$ 182,65 | documento com fé pública |

O passo 1 barateia o 2 (a data do óbito fecha a janela `data_registro_inicio/fim` e escolhe a UF de
partida), e o 2 é pré-requisito do 3. Vender o 3 sozinho é vender uma busca às cegas.

Peças que já existem e servem inteiras: `FonteDuasEtapas`, `FonteEntregaEmail`,
`FonteEntregaEmHorasUteis`, `CertidaoPedidoService::concluir()` (fecha o lote e dispara o webhook),
`ComprovanteArquivador`, `FontePrecoDinamico`, faixas de vigência do documento.

## O que NÃO muda

`obito` e `obito_parentescos` continuam como estão: triagem barata e inventário. A certidão não as
substitui — **é o passo seguinte delas**, e o catálogo tem de mostrar o degrau em vez de somar.
