---
status: em-andamento
atualizado: 2026-09-24
owner: OficialData
tags: [verticais, utam, expansao-fontes, rpa, cliente]
---

# UTAM — expansão de fontes sob demanda

> **Não é um ICP novo** (`User::VISOES` continua com 3 valores — contador/advogado/imobiliaria).
> UTAM é um **cliente** que mandou uma lista de 8 certidões e serve de gatilho pra fechar gaps de
> cobertura no catálogo à la carte existente. Este doc é o plano de fases pra fechar esses gaps —
> segue o molde de [`advocacia/expansao-endpoints-sp-brasil.md`](advocacia/expansao-endpoints-sp-brasil.md),
> a única exceção conhecida à regra "vertical não implementa fonte" (ver
> [`README.md`](README.md#regras-que-valem-para-todo-vertical)).
> **Contratos colados do painel em 2026-08-20** (CTM, `receita-federal/cnpj`,
> `receita-federal/comprovante`, BH, Ribeirão Preto) **e em 2026-08-23** (TRF6, TJMG, SEFAZ-MG
> certidão/CADIN/protesto — F7). Zero linha de código, zero chamada paga.
> **Contratos:** [`../provedores/infosimples/README.md`](../provedores/infosimples/README.md) ·
> [`../plataforma/rpa/README.md`](../plataforma/rpa/README.md) (fundação RPA — container, sessão,
> mutex, canário — reusada por todo alvo novo, ver checklist lá).
>
> ⚠️ **Este plano não abre fila nova de provedor.** A fila canônica é a §8.2 do README InfoSimples;
> `pref/sp/sao-paulo/ctm` já está lá como prioridade 7. Duas filas divergem — marcar prioridade
> dentro da existente.

## O pedido, cruzado com o código (2026-08-20)

> ⚠️ **Foto de 2026-08-20 — o estado corrente é [A lista da UTAM, hoje](#a-lista-da-utam-hoje),
> logo abaixo.** Esta tabela ficou como registro do ponto de partida (4 de 8 fechavam).

| # | Item pedido pelo cliente | Estado hoje |
|---|---|---|
| 1 | Certidão de Débitos Federais — CNPJ e CPF | ✅ temos (`cnd_federal`). ⚠️ **PF exige `birthdate`** — sem data de nascimento no cadastro, não sai |
| 2 | Certidão de Débitos Estaduais — CNPJ e CPF | ⚠️ **por CNPJ sim** (27 UFs); **por CPF não** — PJ-only na venda, e o contrato por CPF nunca foi colado (F0) |
| 3 | Débitos Municipais — CNPJ e CPF (Ribeirão Preto/SP, **São Paulo/SP**, **Piumhi/MG**, Belo Horizonte/MG) | ✅ BH · ✅ **São Paulo capital** (CTM, 2026-08-22) · ✅ Ribeirão Preto **com IM** (a prefeitura exige, inclusive de CPF) · ❌ **Piumhi** (F5). CNPJ e CPF nos três |
| 4 | Certidões CETESB — CNPJ e CPF | ✅ **licenciamento NO AR por CNPJ (2026-08-23)** e ✅ **passivo ambiental NO AR (2026-08-26, PF e PJ)** — nenhum dos dois custou RPA nem provedor: o licenciamento responde a HTTP direto, e o passivo mora no WFS aberto do DataGEO/SIMA. Custo de provedor **R$ 0** nos dois |
| 5 | Certidões IEF/SEMAD (MG) | ❌ falta → F6 |
| 6 | Certidões Inscrição CNPJ (Cartão CNPJ oficial, PDF com QR) | ❌ **sem caminho pelo provedor** (smoke 2026-08-22): o `site_receipt` do `receita-federal/cnpj` é resumo sintetizado, sem QR nem código de autenticidade → F2 |
| 7 | Certidões Juntas Comerciais (SP/MG/ES/RO) | ⚠️ parcial: só SP (`jucesp_ficha`/`jucesp_completa`, via InfoSimples). **MG/ES/RO não existem no provedor** → F4 |
| 8 | Certidões Processos Trabalhistas — CPF | ⚠️ **por CNPJ sim, por CPF não** (medido em F0): `ceat_trt` herda `aceitaPessoa() = ['PJ']`. Por CPF sai a `cndt` (débito trabalhista), que não é a mesma coisa que ações em andamento |

**4 de 8 fecham hoje por CNPJ** (1, 2, 8 e o item 3 em BH/RP); **por CPF, 1 e meio** — só o
federal e a CNDT. A medição está em F0.

## A lista da UTAM, hoje

> **Fonte única do estado atual.** Lido da VITRINE em produção (`CatalogoFontesAvulsas::grupos()`,
> PJ e PF) em **2026-08-24**, reconferido contra o `.env` de produção em **2026-08-25** — não do
> `FonteRegistry`, que só diz que a classe existe. As demais tabelas deste arquivo são fotos datadas
> das fases; esta é a que vale.
>
> **7 dos 8 itens entregam consulta, e os 7 estão vendendo.** O único descartado é o Cartão CNPJ
> (item 6), sem caminho pelo provedor.
>
> **Atualizado em 2026-08-28:** o último gap grande dos "eventuais" fechou — a certidão cível e
> criminal **estadual de MG** saiu de "nada implementado" para vendendo, pelo RUPE, com a comarca
> escolhível na tela. Conferido na vitrine de produção nesta data (PJ e PF).
>
> **Desde 2026-08-27 o item 3 está COMPLETO**: Piumhi/MG entrou pelo caminho direto (WebCidadão), e
> os quatro municípios pedidos saem — Ribeirão Preto, São Paulo, Belo Horizonte e Piumhi.

| # | Item pedido | CNPJ | CPF |
|---|---|---|---|
| 1 | Débitos Federais | ✅ | ✅ exige data de nascimento |
| 2 | Débitos Estaduais | ✅ 27 UFs | ✅ |
| 3 | Municipal · Belo Horizonte | ✅ | ✅ |
| 3 | Municipal · São Paulo (CTM) | ✅ | ✅ |
| 3 | Municipal · Ribeirão Preto | ✅ **só com inscrição municipal** | ✅ mesma trava |
| 3 | Municipal · **Piumhi/MG** | ✅ **NO AR 2026-08-27** — `cnd_municipal_direta`, emitida direto no **WebCidadão** (sistema da prefeitura), R$ 0 de provedor. Sai o PDF oficial com número de controle, chave de autenticidade e QR. O site da prefeitura bloqueia nosso IP; o sistema tributário mora em outro domínio, achado pelo Wayback. Contrato em [`../plataforma/camada-consultas/webcidadao.md`](../plataforma/camada-consultas/webcidadao.md) | ✅ mesmo caminho |
| 4 | CETESB · licenciamento | ✅ **no ar 2026-08-24** | ❌ **não existe, e a vitrine parou de prometer (2026-08-31)** — o formulário da CETESB só busca por CNPJ, razão social, endereço, CEP ou nº de solicitação. Sem campo de CPF (medido no HTML, 2026-08-24). O catálogo declarava PF como *planejado*, então o card mostrava a quem consultava CPF o chip "CPF indisponível **no momento**" — prometendo, com data implícita, o que a origem não tem. Hoje a fonte simplesmente não aparece no catálogo de CPF |
| 4 | CETESB · passivo ambiental | ✅ **vendendo** — `cetesb_areas_contaminadas` (`DataGeoProvider`, WFS aberto do **DataGEO da SIMA/SP**, 7.271 áreas, R$ 0 de provedor). No ar em 2026-08-26, smoke real de acerto, negativa e filtro por município. ⚠️ a base **não tem CNPJ**: casa por razão social + município, então o resultado é INDÍCIO, não certidão — contrato em [`../plataforma/rpa/cetesb-areas-contaminadas.md`](../provedores/cetesb/cetesb-areas-contaminadas.md) | ✅ **PF pelo mesmo caminho que PJ** — sem documento na origem, não há o que discriminar |
| 4 | CETESB · **certidão de débitos** | ✅ **VENDENDO desde 2026-09-09** — `cetesb_cnd`, a Certidão Negativa de Débitos Financeiros (multa ambiental estadual em aberto), serviço **ASSISTIDO**: a emissão sai do SIGAM, exige cadastro de pessoa física e emolumento de **4 UFESP**, então quem protocola é nossa equipe. Preço **R$ 192,10**. 🔴 É a única das três CETESB que é CERTIDÃO — licenciamento e áreas contaminadas são fontes de DADO, sem autenticidade nem validade, e não substituem o documento do checklist. ⚠️ busca pelo CNPJ **base**: o positivo traz matriz e filiais juntas | ✅ PF e PJ |
| 5 | IEF / SEMAD (MG) · **processos no SIAM** | ✅ **vendendo** — `siam_processos` (`SiamProvider`, sem RPA, R$ 0 de provedor). No ar desde 2026-08-24 e **validado pela tela** no dia 24 às 22:49 (lote 372: 54 processos e comprovante emitido) | ✅ **PF provado com CPF real** — 8 processos; o índice tem 2.158 cadastros de 11 dígitos |
| 5 | IEF / SEMAD (MG) · **certidão de regularidade florestal** | ✅ **VENDENDO desde 2026-08-31 para alvo de QUALQUER UF** (o escopo é a atividade em MG, não a sede), como serviço ASSISTIDO — a origem só emite por requerimento no SEI (30 dias, análise humana), então a etapa 1 é nossa equipe e o cliente não percebe diferença. Preço **R$ 79,80** (DAE de R$ 39,80 + margem), com a DAE lida no art. 11 da Portaria IEF 114/2017 — ver F6b | ✅ idem (PF e PJ) |
| 6 | Cartão CNPJ (PDF com QR) | ❌ sem caminho pelo provedor | — |
| 7 | Junta Comercial · SP | ✅ `jucesp_completa` (ficha + histórico de atos). A `jucesp_ficha` **saiu do catálogo em 2026-07-30** — a completa a contém | — |
| 7 | Junta Comercial · MG/ES/RO | 🟡 **CAMINHO ABERTO, ainda não vende (2026-09-24).** O veto de 2026-08-29 era login AUTOMÁTICO do gov.br a partir do IP alemão. Hoje o login é humano (VNC) e o SSO encadeia: **JUCEES e JUCEMG autenticadas e mantidas vivas** (keep-alive + alerta), RO é a mesma plataforma do ES. A guia é por pedido (DUA/DAE com QR Pix; ES simplificada R$ 91,56) e **nós pagamos e cobramos do saldo emolumento + escada de margem** (decisão do dono). Faltam: gateway que paga Pix por API (Asaas), robô do pedido e 1º pedido pago. Não prometer prazo antes disso — ver [`../plataforma/rpa/junta-comercial-ro.md`](../provedores/jucer/junta-comercial-ro.md) | — |
| 8 | Trabalhista · CNDT (débito) | ✅ | ✅ |
| 8 | Trabalhista · CEAT/TRT (ações) | ✅ — e são **duas**: `ceat_trt` (TRT da sede) e `ceat_trt_digital` (ações eletrônicas no PJe, pegada de raiz do CNPJ) | ✅ idem |

**Eventuais:**

| Item | CNPJ | CPF |
|---|---|---|
| Protesto · CENPROT-SP | ✅ cartórios de SP, com detalhe por título | ✅ |
| Protesto · IEPTB nacional (país inteiro) | ✅ **NO AR 2026-08-27** — trocou de fornecedor: saiu da InfoSimples (pausada em `615`, exigia login GOV.BR do solicitante e tinha 80 req/dia) e passou para a **Direct Data** (`ProtestosOnline`), que lê o mesmo IEPTB sem login. Uma linha por TÍTULO, com data e valor | ✅ |
| Protesto · dívida ativa MG (SEFAZ-MG) | ✅ | ✅ |
| Cível SP | ✅ **NO AR, e são DUAS por natureza desde 2026-09-10.** O acervo do TJSP está partido em SAJ e eproc, que não se enxergam: `certidao_tjsp_civel` + `certidao_tjsp_falencias` (SAJ, `pedido-certidao`, sem GOV.BR) **e** `certidao_tjsp` (eproc, `pedido-civel`). O PDF de cada uma manda complementar com a outra — vender só uma entrega metade do 1º grau. Provadas ponta a ponta, PDFs conferidos | ✅ idem, mais `certidao_tjsp_inventarios` |
| Criminal SP | ✅ **PJ TEM certidão criminal de distribuição** (o "—" anterior estava errado): `certidao_tjsp_criminal` e `certidao_tjsp_criminal_eproc` vendem em PJ desde 2026-09-10, PDF conferido | ✅ **duas portas, e são coisas diferentes.** `antecedentes_pf` (Polícia Federal) e, desde 2026-08-30, as certidões do TRIBUNAL: `certidao_tjsp_criminal` (SAJ) — mais `certidao_tjsp_criminal_eproc` (eproc) desde 2026-09-10, que o PDF manda somar à do SAJ — e `certidao_tjsp_execucao_penal`. ❌ `antecedentes_sp` (atestado da SSP-SP) segue **sem vender** — desligado por env, e exige RG paulista. ⚠️ As do TJSP exigem RG (de qualquer estado), gênero e nome da mãe; a criminal pede também o nascimento |
| Fiscal SP | ✅ PGE-SP dívida ativa · PGE-SP CNDT · CADIN municipal | ✅ **PGE-SP dívida ativa liberada 2026-08-24** (smoke `612`) · PGE-SP CNDT · CADIN municipal |
| Cível/criminal **federal de MG** | ✅ TRF6 cível + criminal | ✅ |
| Cível/criminal **estadual de MG** | ✅ **NO AR desde 2026-08-27** — `certidao_tjmg_civel` e `certidao_tjmg_criminal`, pelo **RUPE** (`rupe.tjmg.jus.br`), R$ 0 de provedor. O `403` era só do host institucional `www.tjmg.jus.br`. Pedido real protocolado e **liberado no mesmo minuto** (solicitação `202608270035507109`), PDF com brasão e código de autenticação, validade de 90 dias. A certidão é **POR COMARCA**, escolhível na tela, e desde 2026-08-28 os **853 municípios de MG** resolvem a comarca sozinhos. ✅ **As DUAS naturezas estão no ar.** A criminal saiu da venda por algumas horas em 2026-08-28, porque o primeiro pedido criminal real devolveu uma certidão CÍVEL — entregar cível como criminal viraria ficha criminal limpa falsa. A causa não era a ordem dos controles na tela (hipótese medida e refutada): era a espera, um sleep cego que não garantia a resposta do RichFaces, então o cliente mostrava CRIMINAL e o servidor ficava no default. Corrigido no mesmo dia e **provado com PDF real** (solicitação `202608280035512616`, "CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"), com um guard novo: `RpaTjmgProvider::exigirNatureza` recusa a entrega, estorna e descarta o arquivo se o PDF liberado não for da natureza pedida. [`advocacia/certidao-tjmg-rupe.md`](advocacia/certidao-tjmg-rupe.md) | ✅ idem |
| Fiscal MG | ✅ CADIN-MG + protesto da Fazenda MG | ✅ |
| Processos MG | ✅ TJMG (relação, **não** certidão) | ✅ |

**As três frases que precisam ir junto para o cliente**, porque a lista dele presume o contrário:

1. ~~**Não existe certidão cível/criminal ESTADUAL de Minas Gerais em fornecedor nenhum.**~~
   ✅ **Superada em 2026-08-28 — não dizer mais isso ao cliente.** Continua verdade que nenhum
   FORNECEDOR a vende; falsa a conclusão de que não entregamos. Entregamos pelo caminho direto no
   TJMG (portal RUPE, gratuito), cível e criminal, por comarca, e os 853 municípios de MG resolvem
   a comarca sozinhos — ver [`advocacia/certidao-tjmg-rupe.md`](advocacia/certidao-tjmg-rupe.md).
   Em MG saem também a FEDERAL (TRF6) e a relação de processos do TJMG, que não é documento
   autenticável.
2. **Licenciamento e passivo ambiental são bases DIFERENTES**, e as duas estão no ar. A de áreas
   contaminadas não fica na CETESB: mora no **DataGEO da SIMA/SP**, e responde por **nome e
   endereço**, não por CNPJ — o resultado é indício sobre um casamento de nome, não certidão em
   nome do documento consultado.
3. ~~**O cível de SP está suspenso por causa do tribunal.**~~ ✅ **Superada em 2026-08-30 — não
   dizer mais isso ao cliente.** O que estava suspenso era um CAMINHO (`pedido-civel` →
   `obter-cert-1grau`, com o download quebrado na origem), não o documento. Existe uma segunda
   família no mesmo tribunal, saudável e **sem GOV.BR**, e por ela saem **cinco** certidões de
   distribuição — falências/recuperações, inventários, cível em geral, ações criminais e execução
   criminal. As cinco foram protocoladas e baixadas na primeira conferência, com o PDF de cada uma
   conferido contra o modelo pedido. Ver
   [`advocacia/certidoes-distribuicao-tjsp.md`](advocacia/certidoes-distribuicao-tjsp.md).
   ✅ **E a complementar JÁ SAI — corrigido em 2026-09-11.** Esta linha dizia que a certidão de
   Comarcas e Turmas Recursais "continua sem caminho"; ela **vende desde 2026-09-10**. O acervo do
   TJSP está partido em dois sistemas (SAJ e eproc) e nós cobrimos **os dois**, no cível e no
   criminal: `certidao_tjsp` (Cível TJSP — eproc) e `certidao_tjsp_criminal_eproc` (Criminal TJSP —
   eproc), ao lado das do SAJ. O próprio tribunal manda somar, e a frase sai impressa nos PDFs —
   conferida nas certidões 2502822 (cível) e 2515707 (criminal). Para uma resposta completa de 1º
   grau em SP, são **duas certidões por natureza**, e o cliente precisa saber disso na proposta.

## O comprovante das origens que não emitem documento (2026-08-25)

CETESB e SIAM são as duas fontes deste pedido em que a **origem não emite documento nenhum** — nem
certidão, nem recibo, nem protocolo. O portal responde uma tela e mais nada. O comprovante era só a
transcrição do que a gente leu, e transcrição pede fé em quem transcreveu — o problema estava
invertido: fonte que respondia "nada consta" saía com PDF, e a que entregava 54 processos saía com
menos papel.

Hoje o PDF dessas duas leva, além da tabela:

| Peça | O que ela prova |
|---|---|
| **Procedência** | Uma linha por requisição: URL exata, método, params enviados, HTTP, tamanho e **SHA-256 dos bytes recebidos**. O HTML cru é arquivado como veio, em `.html` (nunca convertido — converter quebraria o hash), conta na cota e aparece em Meus Arquivos como "página da origem" |
| **Imagem da tela** | A página renderizada no container de RPA a partir do arquivo, **nunca de uma segunda visita** ao portal. Sai **carimbada** (endereço, hora em que os bytes chegaram, alvo, SHA-256) e com o documento e o nome destacados — print circula recortado, e a imagem solta tem de continuar dizendo de onde veio |
| **Código de conferência** | Passou a incluir o SHA-256 das páginas. Antes derivava só de (usuário, fonte, documento) e saía **igual** em duas consultas do mesmo alvo: provava "saiu da OficialData", nunca "este comprovante é aquela consulta" |

Ordem no papel = ordem de leitura: resultado → dados da consulta → telas → tabela transcrita →
procedência. A tela de BUSCA (o eco da pergunta) fica por último entre as imagens.

⚠️ **O lote 372 (o teste manual) é ANTERIOR a isso** — o comprovante dele tem a tabela, não a
imagem. A próxima consulta sai completa, e `php artisan consulta:recapturar-tela --pendentes`
reemite o que ficou sem imagem (custo zero, não toca na origem: a foto sai do HTML arquivado).

Detalhe técnico: [`../plataforma/rpa/README.md`](../plataforma/rpa/README.md) e
[`../plataforma/rpa/siam-mg.md`](../provedores/semad-mg/siam-mg.md).

## Critério de ordenação

Menor esforço × maior cobertura primeiro:

1. **O que já está no ar** vem antes de tudo (F0, R$ 0 de engenharia).
2. **Wiring puro** (contrato colado, shape compatível, só falta mapear slug).
3. **Pergunta de 1 smoke** (o que só uma chamada paga decide).
4. **RPA sem login** (formulário público, família da Pesquisa Prévia ONR).
5. **Pedido ao provedor** antes de RPA com login forte — o gov.br está **medido como fechado**
   para automação (hCaptcha, `../plataforma/rpa/README.md`), então RPA contra ele é último recurso,
   não "esforço médio".
6. **Produto de SLA em dias/semanas** é categoria à parte — não entra na mesma esteira.

## Premissas corrigidas antes de começar

Correções da revisão de 2026-08-20 — cada uma derruba uma versão anterior deste plano:

- **CTM de São Paulo é wiring puro, confirmado pelo contrato.** `data[0]` traz
  `certidao_codigo`, `conseguiu_emitir_certidao_negativa`, `emissao_data`, `validade_data`,
  `mensagem` — bate campo a campo com `CndMunicipalFonte::mapearSucesso` e com o `statusCertidao`
  do `FonteCertidaoInfoSimples`. Aceita `cnpj` **ou** `cpf`; a base já troca o param por
  `tipo_pessoa`. **Não pede `inscricao_municipal`** → não entra em `requer_im`, e não há nada a
  encadear com o CCM. Preço R$ 0,24 + 0,04 adicional = **R$ 0,28**.
- **O Cartão CNPJ não é `receita-federal/comprovante`.** Esse slug é comprovante de **pagamento**
  (DARF), com login gov.br/procurador — produto diferente. O candidato é
  **`receita-federal/cnpj`** (é literalmente o `Cnpjreva_Solicitacao.asp`), só `cnpj`, R$ 0,20 +
  0,04 = **R$ 0,24**. Mas o exemplo do painel traz `"site_receipt": null` e `"site_receipts": []`
  — indício forte de que **não devolve o PDF autenticável**, que é justamente o que a UTAM pediu.
  O dado cadastral em si já temos de graça pela minhareceita: o PDF é a única razão de pagar.
- **JUCESP nunca foi RPA — é InfoSimples.** `JucespFichaFonte`/`JucespCompletaFonte` chamam
  `junta-comercial/sp/*`; a credencial gov.br vai como **param para o provedor**, que faz a
  automação. Não existe "padrão JUCESP" nosso para replicar 3x. O catálogo tem **só** a família
  `junta-comercial/sp/` — MG/ES/RO não existem lá.
- **IEF/SEMAD (MG) não é o mesmo tipo de produto.** Certidão de Regularidade Florestal tem
  protocolo formal e prazo de **até 30 dias** (Portaria IEF 114/2017). Não é RPA de "pede e volta
  na hora".
- **Piumhi/MG é indeterminado.** Fetch automatizado tomou 403 (anti-bot) — não prova ausência de
  emissão self-service. Precisa navegador real.
- **CETESB é o único gap sem porta no provedor.** Zero slug no catálogo (busca por `cetesb`,
  `licenc`, `ambient`, `cadri`). Já vendemos ambiental **federal** (4 fontes IBAMA + CAR, grupo
  `ambiental`); CETESB é a camada estadual paulista.

## Municipal por CPF — dependência que não é de parâmetro

Nenhum endpoint municipal pede `birthdate` (conferido em BH, RP, SP e na família BA). O bloqueio
é outro, e é nosso:

`ProcessarConsultaJob` (bloco "UF e município do cadastro são autoritativos") preenche
`alvo['municipio']`/`alvo['uf']` a partir da fonte **`cadastro`**, que é minhareceita — **PJ-only**.
Em alvo CPF a `cadastro` não roda, então o município só existe se já estiver no participante/cliente
do nosso banco. Sem município, `CndMunicipalFonte::resolverSlug` devolve `null` e a fonte fica
INDISPONÍVEL sem tentar.

Consequência: "débito municipal por CPF" precisa de UX pra município do alvo PF (campo no cadastro
ou na criação do alvo avulso), não de fonte nova. Vale para RP, BH e SP capital igualmente.

## Achados fora do escopo UTAM — corrigir independente deste plano

Os contratos de BH e Ribeirão Preto expuseram dois dialetos não cobertos em
`app/Services/Consultas/Fontes/CndMunicipalFonte.php` (`mapearSucesso`), em fontes **que já
vendemos hoje**:

| Achado | Efeito hoje |
|---|---|
| BH devolve **`data_validade`**; o mapa lia só `validade_data`/`validade` | ✅ **CORRIGIDO 2026-08-22.** A validade caía `null`, e como `cnd_municipal` **não** tem regra em `config('certidoes.validade_default_dias')` o `CertidaoRegistro` gravava a certidão **sem `valida_ate`** — fora dos alertas de vencimento, e sem validade na tela |
| RP devolve **`codigo_controle`**; o mapa lia `certidao_codigo`/`numero_certidao`/`codigo_controle_certidao` | ✅ **CORRIGIDO 2026-08-22.** O número da certidão de Ribeirão Preto ficava `null` |
| BH devolve `pendencias[]{tipo,tributo,exercicio,lancamento}` | ⬜ **em aberto** — descartado hoje; o motivo da positiva se perde (o veredito sobrevive, vem de `conseguiu_emitir_certidao_negativa`). Expor exige item novo no presenter, não só a chave no bloco |

⚠️ **Ribeirão Preto não publica validade nenhuma** no contrato — `data_validade` null lá é
legítimo, não é o mesmo bug. Não "corrigir" com fallback.

## Estado em 2026-08-23 — onde parou

> ⚠️ **Foto de 2026-08-23.** Depois dela vieram as 5 fontes de MG, o SIAM e o comprovante com
> procedência e imagem. O estado corrente é [A lista da UTAM, hoje](#a-lista-da-utam-hoje).

**8 dos 8 itens têm resposta; 7 entregam consulta.** (Eram 3 quando o plano nasceu.) O item 6
(Cartão CNPJ) é o único descartado — não existe caminho viável. O que mudou, com o commit de cada
coisa:

| Commit | O que entregou |
|---|---|
| `4e266915` | BH voltou a ter validade e Ribeirão Preto voltou a ter número na CND (dialetos `data_validade` e `codigo_controle` que o `mapearSucesso` não conhecia) |
| `a4b7bef9` | `cnd_estadual`, `cnd_municipal` e `ceat_trt` passaram a poder ser vendidas por **CPF** (gate `ADVOCACIA_FONTES_PF_LIBERADAS`), com whitelist por município na municipal |
| `67e3e8a7` | No CEAT o `nome` é razão social na PJ e **nome oficial** na PF — a busca do tribunal casa por grafia exata |
| `1a48997b` | Alvo **CPF passa a cadastrar inscrição municipal** (a IE segue PJ-only), sem o que Ribeirão era inalcançável para PF |
| `36c9b12e` | **São Paulo capital** entrou pela CTM, e recusa de emissão parou de virar veredito `Positiva` |
| `bba87f16` | Cartão CNPJ **descartado** pelo provedor (recibo sintetizado, sem QR) |
| `a7ac7dd2` · `c2652d11` | CETESB medido: licenciamento por CNPJ aberto, portal atrás de AWS WAF |
| _(esta rodada)_ | **CETESB licenciamento NO AR, e sem RPA** — o formulário responde a HTTP direto, então virou provider gratuito. Custo de provedor R$ 0, margem integral |

**Ligado em produção nesta rodada:** `ADVOCACIA_FONTES_PF_LIBERADAS` ganhou `cnd_estadual`,
`cnd_municipal` e `ceat_trt`; `config:cache` refeito em app + 3 workers + scheduler; `queue:restart`
e `view:clear` disparados. A vitrine para PF foi de 49 para 52 fontes.

**Cobertura municipal verificada em produção** (`aplicavelPara`, CNPJ e CPF):

| Município | Sai? |
|---|---|
| Belo Horizonte/MG | ✅ direto |
| São Paulo/SP (CTM) | ✅ direto |
| Ribeirão Preto/SP | ✅ **só com inscrição municipal no cadastro do alvo** |
| Piumhi/MG | ❌ sem cobertura no provedor |

**Smokes pagos desta rodada — R$ 0,96 no total** (saídas cruas em `/tmp/smoke_*.json` no container
`oficialdata-app-1`):

| Smoke | Resultado |
|---|---|
| `pref/sp/ribeirao-preto/cnd` sem IM, **CPF e CNPJ** | `606` billable nos dois: *"O parâmetro 'inscricao_municipal' é obrigatório"*. A trava `requer_im` está certa, e vale para PF |
| `pref/sp/sao-paulo/ctm` (Telefônica) | `200`, R$ 0,24. Devolveu `conseguiu_emitir=false` por **recusa de emissão** — o que expôs o bug do veredito |
| `receita-federal/cnpj` | `200`, R$ 0,24. `site_receipt` é resumo sintetizado, **sem QR nem código de autenticidade** |

**Perguntas abertas com o cliente:**

1. **CPF real com processo CETESB** — decide se o item 4 entrega PF ou só PJ (o teste com CPF
   fictício voltou "nenhuma ocorrência", que não prova nada).
2. **Onde a UTAM consulta passivo ambiental hoje?** A URL que eles usam economiza a caça pela base.
3. Item 6 (Cartão CNPJ) — confirmar que fica de fora, já que o documento oficial é gratuito no site
   da Receita.

**Dívida conhecida, fora do escopo UTAM:** a CND Estadual não manda os params extras de **MG**
(`cep` + GOV.BR) nem de **SC** (`cpf_emissao`) — lacuna anterior a esta rodada, e que vale para PJ
também.

## Fases

### F0 — Entregar o que já está no ar ✅ MEDIDO 2026-08-22

> ⚠️ **Foto de 2026-08-22, escrita em presente — não é o estado de hoje.** Depois dela: PF ligada
> nas três fontes, São Paulo capital entrou pela CTM, e CETESB + as 5 de MG foram ao ar. O estado
> corrente é a tabela **"A lista da UTAM, hoje"** no topo deste documento. Esta seção fica como
> registro de onde se partiu.

- [x] Lista da UTAM rodada contra o catálogo em produção (leitura pura: `CatalogoFontesAvulsas` +
      `FonteRegistry` + `aplicavelPara` de cada fonte; zero chamada ao provedor, zero escrita)
- [x] Custo por alvo medido: **R$ 1,00 por fonte**, kit PJ completo (federal + estadual + municipal
      + CNDT + CEAT TRT) = **R$ 5,00 por CNPJ**
- [ ] Declarar por escrito ao cliente o que falta — a tabela abaixo é o insumo

**Por CNPJ (PJ) — o que sai hoje:**

| Item | Fonte | Estado medido |
|---|---|---|
| 1 · Federal | `cnd_federal` | ✅ R$ 1,00 |
| 2 · Estadual | `cnd_estadual` | ✅ R$ 1,00 — SP, MG, ES, RO, BA, RJ aplicáveis (unificada cobre 27 UFs) |
| 3 · Municipal | `cnd_municipal` | ✅ **Belo Horizonte** · ✅ **Ribeirão Preto SOMENTE com a IM no perfil** (sem IM a fonte se recusa, sem cobrar) · ❌ São Paulo capital (F1) · ❌ Piumhi (F5) |
| 8 · Trabalhista | `ceat_trt` | ✅ R$ 1,00 — TRT2 (SP capital), TRT15 (Ribeirão Preto), TRT3 (BH). Exige **razão social** e **CPF do solicitante** no alvo |
| 8 · Trabalhista | `cndt` | ✅ R$ 1,00 — débito trabalhista nacional |

**Por CPF (PF) — o buraco real, e ele é NOSSO:**

| Item | Estado medido | Por quê |
|---|---|---|
| 1 · Federal | ✅ sai | `cnd_federal` está em `ADVOCACIA_FONTES_PF_LIBERADAS`; exige `birthdate` |
| 8 · Trabalhista | ⚠️ parcial | `cndt` sai (PF liberada). **`ceat_trt` não sai** — a classe não sobrescreve `aceitaPessoa()`, então herda `['PJ']` |
| 2 · Estadual | ❌ não sai | idem: `CndEstadualFonte` herda `['PJ']` |
| 3 · Municipal | ❌ não sai | idem: `CndMunicipalFonte` herda `['PJ']` |

### PF nas três fontes — ✅ LIGADA em 2026-08-22 (o título abaixo é de antes do go-live)

Contratos colados do painel em 2026-08-22 fecharam a dúvida: **as três aceitam CPF**.

| Fonte | Contrato | O que foi feito |
|---|---|---|
| `cnd_municipal` | `cpf` documentado em **BH** e **Ribeirão Preto** | `aceitaPessoa()` passou ao gate de env **+ whitelist por slug** (`consultas.cnd_municipal.slugs_pf`): fora dela, alvo PF fica INDISPONÍVEL sem cobrar. Cidade nova entra colando a página dela |
| `cnd_estadual` | unificada aceita `cpf`, `cnpj` ou `ie` | `aceitaPessoa()` no gate de env. ⚠️ **MG pede `cep` + GOV.BR e SC pede `cpf_emissao`** — params que a classe ainda não manda, lacuna que já existia para PJ |
| `ceat_trt` | `cpf` em TRT1, 10, 11 e 12 | `aceitaPessoa()` no gate de env + `nome` cai para o nome da pessoa quando não há razão social (sem isso o param obrigatório sairia vazio e o TRT devolveria 606, billable) |

**Ribeirão Preto por CPF (2026-08-22):** a prefeitura exige `inscricao_municipal` também de
pessoa física — provado em smoke pago (R$ 0,48, `606` billable nos dois documentos). A ficha do
alvo passou a aceitar IM em CPF (a IE continua PJ-only), então o caminho existe: cadastrar a IM
do autônomo e a CND sai. Sem IM a fonte segue INDISPONÍVEL sem cobrar.

A vitrine já declara PF como **planejada** nas três (`catalogo_fontes[*].tipos_pessoa`), então o card
aparece para pessoa física marcado como em manutenção em vez de sumir. **Falta só o gate de venda:**
acrescentar as chaves a `ADVOCACIA_FONTES_PF_LIBERADAS` no `.env` de produção — decisão comercial,
não de código.

⚠️ **O pedido da UTAM diz "CNPJ e CPF" em 4 dos 8 itens, e hoje só o federal (+CNDT) atende PF.**
O bloqueio não é do provedor: os contratos de **BH, Ribeirão Preto e do CTM paulistano declaram
`cpf` explicitamente**, e a base (`FonteInfoSimplesBase::params`) já monta o param certo por
`tipo_pessoa`. O que falta:

1. as três chaves entrarem em `ADVOCACIA_FONTES_PF_LIBERADAS` (env, sem deploy);
2. o alvo PF ter **município** no cadastro para a municipal — sem ele `resolverSlug` devolve null e
   a fonte nem tenta (o formulário à la carte já coleta `municipio` em `dados_pf`).

**A frase honesta para o cliente hoje:** por CNPJ entregamos 4 dos 8 itens agora (federal,
estadual, trabalhista e municipal em BH e Ribeirão Preto); por CPF, só o federal e a CNDT.

> ⚠️ **Este parágrafo é de 2026-08-22 e está VENCIDO** — ficou como registro do que se sabia
> naquele dia. Depois dele: as três fontes entraram em `ADVOCACIA_FONTES_PF_LIBERADAS`, São Paulo
> capital entrou pela CTM e o **CETESB (licenciamento) entrou por CNPJ**. O número corrente está em
> "Estado em 2026-08-23", acima.

### F1 — CND Municipal São Paulo capital ✅ ENTREGUE 2026-08-22

- [x] `sp:sao-paulo => pref/sp/sao-paulo/ctm` no mapa de `config('consultas.cnd_municipal.slugs')`
      — **sem classe nova**, shape compatível, e com rótulo acentuado na vitrine ("São Paulo")
- [x] Fora de `requer_im` (o contrato não tem `inscricao_municipal`) e **dentro de `slugs_pf`**:
      a CTM aceita `cpf`
- [x] **Smoke pago `200`, R$ 0,24.** Achado do smoke: a resposta pode vir com
      `conseguiu_emitir_certidao_negativa: false` por **recusa de emissão** ("existe uma solicitação
      de análise de débitos aberta") — que o normalizador traduzia como **Positiva**, acusando
      débito onde não há. `statusMunicipal()` passou a degradar esse caso para INDETERMINADO
- [ ] Teste unitário + smoke pago (R$ 0,28, 1 chamada). O smoke também confirma que os params
      extras `uf`/`municipio` que `params()` manda — fora do contrato do CTM — não geram `607`
      (78 municípios já convivem com isso, mas o CTM não é slug `/cnd`)
- [ ] CADIN **não entra como CND**: `pref_sp_cadin` já tem contrato colado no README (dívida ativa,
      `pendencias[]` por órgão). Se entrar, entra como fonte de **dado**, decisão de taxonomia —
      não é pesquisa pendente

### F2 — Cartão CNPJ oficial ❌ NÃO ENTREGÁVEL PELO PROVEDOR (smoke 2026-08-22)

- [x] **Smoke pago de `receita-federal/cnpj` (R$ 0,24, code 200).** O `site_receipt` VEM — mas é um
      **resumo sintetizado da consulta**, sem código de autenticidade, sem QR e sem o cabeçalho do
      documento oficial. Não é o Comprovante de Inscrição e de Situação Cadastral.
- [x] Consequência: o slug entrega o mesmo dado cadastral que a **minhareceita já dá de graça**,
      mais um recibo que não serve como documento. **Não plugar** — seria pagar R$ 0,24 por nada.
- [ ] Saídas restantes, todas ruins: (a) RPA contra `cnpjreva` — hCaptcha, a porta que o
      [`../plataforma/rpa/README.md`](../plataforma/rpa/README.md) mediu fechada; (b) comprovante
      **sintético** nosso, que existe no motor mas **não é documento oficial com QR** e portanto não
      atende ao pedido; (c) dizer à UTAM que este item não entra, e que o Cartão CNPJ oficial é
      gratuito no site da Receita.
- **Recomendação:** (c) por ora. O item 6 é o único do pedido sem caminho viável a custo razoável.

### F3 — CETESB ✅ ENTREGUE (licenciamento 2026-08-23, passivo ambiental 2026-08-26)

**A premissa caiu: não é RPA.** `licenciamento.cetesb.sp.gov.br/cetesb/processo_consulta.asp`
responde `200` a `curl` puro do container do app — sem WAF, sem captcha, sem login. Virou provider
HTTP gratuito (`CetesbProvider`), gêmeo do `MinhaReceitaProvider`, **sem passar pelo container de
RPA**. Detalhe, decisões e bugs medidos: [`../plataforma/rpa/cetesb.md`](../provedores/cetesb/cetesb.md).

- [x] Parser das 2 telas (relação de unidades → ficha da unidade com as solicitações)
- [x] `cetesb_licenciamento` como fonte de **DADO** (ter licença é o normal; veredito inverteria o sentido)
- [x] Vitrine, grupo `ambiental`, presenter (4 registros) e 9 testes
- [x] `cetesb_licenciamento` ligado em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`, `config:cache` nos 5 contêineres, `queue:restart` e `view:clear` (2026-08-24)
- [x] **Passivo ambiental** (2026-08-26): a hipótese da planilha anual caiu — o cadastro está vivo
      em **WFS aberto no DataGEO/SIMA**, atualizado continuamente (registro mais novo de dois dias
      antes da medição). Virou `cetesb_areas_contaminadas`: consulta AO VIVO por `cql_filter`, sem
      base local, R$ 0 de provedor, **PF e PJ**. A base não tem CNPJ — casa por nome + município,
      e o município só entra no filtro quando o alvo é de SP (fora disso o zero seria falso)

### F5 — CND Municipal Piumhi/MG ✅ ENTREGUE 2026-08-27, sem provedor e sem RPA

**A premissa caiu duas vezes.** O `403` não era anti-bot casual: é regra de firewall do Cloudflare
contra o nosso IP — o navegador do contêiner de RPA, com User-Agent real e `navigator.webdriver`
mascarado, apanha igual, e o leitor externo também. E o domínio do plano (`piumhi.mg.gov.br`) **não
existe**: o site é `prefeiturapiumhi.mg.gov.br`.

- [x] **Origem localizada pelo Wayback Machine**, que passa onde o WAF barra: a home arquivada traz
      os links de serviço, e o sistema tributário mora em OUTRO domínio — `webcidadao.com.br`, da
      **Memory Informática** —, esse sem bloqueio nenhum
- [x] Contrato medido: certidão por **CPF ou CNPJ**, sem login, com PDF oficial (número de controle,
      chave de autenticidade, QR de validação, 60 dias de validade)
- [x] `cnd_municipal_direta` no ar (PF e PJ), provider `webcidadao`, **R$ 0 de provedor**
- [x] O captcha (reCAPTCHA v2) é resolvido pelo **CapSolver**, ~US$ 0,0008 por consulta — dinheiro
      NOSSO, fora do ledger do cliente. Falha ali devolve `retry`: ninguém paga consulta que não saiu
- [x] 9 testes e validação pela TELA em produção (lotes 418 e 419)
- **Regra que continua valendo:** município fora do provedor não vira RPA dedicado. Virou fonte
      porque o sistema é **multi-município** — cidade nova do WebCidadão é UMA LINHA de config

Contrato, as 6 armadilhas e o rito de município novo:
[`../plataforma/camada-consultas/webcidadao.md`](../plataforma/camada-consultas/webcidadao.md).

### F4 — Junta Comercial MG/ES/RO — 🔴 SEM PREVISÃO, e as três dependem de terceiro dizer sim

**Recon + RPA construído em 2026-08-29, ~R$ 0,70 de captcha e R$ 0 de emolumento** — contrato,
hosts, o solucionador e as 5 armadilhas em
[`../plataforma/rpa/junta-comercial-ro.md`](../provedores/jucer/junta-comercial-ro.md).

- [x] ~~**ES está FORA DO ALCANCE DA NOSSA REDE.**~~ 🔴 **REABRIU EM 2026-09-10 — a cerca era
      geo/ASN e nós mudamos de lado dela.** O veto dizia: todo serviço da JUCEES mora em
      `simplifica.es.gov.br`, que dava *drop* silencioso no nosso IP (Hetzner/**Alemanha**) e
      `ECONNREFUSED` num IP dos EUA. Com a produção em São Paulo desde 2026-09-06, o mesmo host
      responde **`200` em 0,15 s, direto**.
      ⚠️ Medição de BORDA, não de fluxo: foram 1,4 KB de resposta na raiz, e o caminho real da
      consulta (formulário, sessão, captcha) não foi exercido. Vale como **destravamento a
      investigar**, não como "ES implementável" — a mesma disciplina que
      [`../plataforma/egresso-e-proxies.md`](../plataforma/egresso-e-proxies.md) §3.3 aplicou ao
      e-SAJ antes de promover borda a fato
- [x] **RO responde e foi mapeado inteiro**: portal `www.empresafacil.ro.gov.br` (**Sigfácil**, da
      Vox — mesma plataforma de ES/PB/MA/SE/PR/AL, então um adapter serviria vários estados), API
      legado em `legacy.…/sigfacil`, login por OIDC do gov.br (`client_id=auth.empresafacil.ro.gov.br`)
- [x] 🔴 **A parede é o hCaptcha, não o certificado.** Toda operação de login do gov.br —
      **inclusive "Seu certificado digital"** — abre desafio de imagem do hCaptcha
      (`sitekey 93b08d40-…`). O A1 chegou a ser montado no chromium do RPA pela receita do
      SEFAZ-MG (banco NSS + `AutoSelectCertificateForUrls`, política "Mandatory OK") e **foi
      removido depois da medição**; o submit manual sem token volta `ERL0033600`
- [x] **Isso encostava na regra escrita do projeto** (docblock do `CapSolver`): captcha só se
      resolve em origem *pública, gratuita e sem login* — e a certidão da JUCER **cobra** emolumento
      **e identifica quem pede**. ✅ **O dono levantou o gate em 2026-08-29** e mandou construir;
      a regra segue valendo para todo alvo em que ele não tenha decidido o contrário
- [x] **Solucionador de hCaptcha CONSTRUÍDO em 2026-08-29 (noite), ~R$ 0,60 de captcha.** Vence a
      grade 3×3 do Login Único **na nossa própria aba**, em 2 rodadas (~R$ 0,07), e o hCaptcha
      emite token real de ~1.510 chars no formulário da página. Máquina reusável em qualquer origem
      com hCaptcha: `docker/rpa/src/jucer/desafio.js` + `App\Services\Jucer\JucerLoginService`
- [x] 🔴 **E o gov.br recusa o token assim mesmo** — `ERL0033800` pelo certificado, `ERL0000900`
      pelo CPF. Eliminados por medição: serviço de captcha, fingerprint headless, User-Agent, CPF
      ausente, montagem do POST, token vazio/velho e o certificado A1. **Sobrou o IP de datacenter**
- [x] 🔴 **Proxy residencial comprado (IPRoyal, 1 GB, US$ 6,25) e ele NÃO serve.** Entrega IP
      residencial BR real (Unifique, Blumenau/SC) com sessão fixa funcionando — e todo `.gov.br`
      volta `403` **do próprio proxy** (`X-Response-Origin: proxy-server`). `.jus.br`, `.org.br` e
      `.com.br` passam. **É política do setor, não defeito do fornecedor:** IPRoyal libera `.gov`
      só com identidade verificada **+ US$ 500 de gasto**; Webshare lista *Government Websites*
      como categoria restrita (KYC); Decodo restringe governo, banco e telecom (KYC com documento)
- [x] ⚠️ **Isso muda a natureza do que falta.** O proxy era atraente por ser compra de minutos e
      reversível; virou **aprovação de um humano no provedor** — dias, documento, justificativa.
      Mesmo custo de tempo do convênio, que é grátis e termina em integração sancionada

🔴 **Veredito de 2026-08-29: MG, ES e RO ficam SEM PREVISÃO.** Não prometer nenhuma à UTAM, nem com
prazo — as três dependem de um terceiro (provedor, junta ou compliance de proxy) dizer sim. Não há
mais código a escrever: o RPA está construído e fica esperando uma porta abrir. Se alguma
destravar, é ganho, não compromisso.

**As portas, por ordem de custo — todas espera-por-humano:**

- [ ] **Pedir os endpoints à InfoSimples** (constroem sob demanda; foi assim que a família SP
      existe). Grátis, e é a única porta que resolveria as TRÊS de uma vez
- [ ] **Convênio com a JUCER** (só resolve RO). `convenios.jucer.ro.gov.br` responde do nosso IP, é
      usuário/senha, sem gov.br e sem captcha; as 5 perguntas estão no §6 do doc e o e-mail ainda
      não saiu
- [ ] **KYC num provedor de proxy** para reabrir a hipótese do IP (Decodo ou Webshare). Nosso caso é
      defensável — certificado e conta gov.br da própria empresa, registro público, emolumento pago
- [ ] **ES tem uma trava a mais, anterior a todas**: sem saída de rede no Brasil, `simplifica.es.gov.br`
      não abre nem a tela. Nem o convênio nem o KYC resolvem isso sozinhos

### F6 — IEF/SEMAD (MG) — partiu em dois

**F6a · Processos ambientais no SIAM — ✅ ENTREGUE em 2026-08-24, sem RPA e sem gastar R$ 0,01.**
`siam.mg.gov.br` responde a HTTP puro e **aceita CPF nativamente** (o formulário valida 11 e 14
dígitos em ramos distintos). Contrato, armadilhas e smokes em
[`../plataforma/rpa/siam-mg.md`](../provedores/semad-mg/siam-mg.md).

- [x] `SiamProvider` + `ProcessoParser` + `SiamProcessosFonte` — fonte de DADO, não de veredito
      (ter processo ambiental é o normal de quem opera atividade regulada)
- [x] Achatar os dois papéis × processo; entrada em ISO-8859-1
- [x] **Descoberto na implementação:** são DOIS caminhos com conjuntos diferentes (empreendedor 44,
      empreendimento 50, união 54 na VALE) e a busca da origem casa documento por **substring** —
      o caminho do empreendedor filtra por documento exato antes de abrir a etapa 2
- [x] Smokes R$ 0: CNPJ (54 processos), CPF real (8 processos), inexistente (`nao_encontrado`)
- [x] Ligada em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` (2026-08-24), com `config:cache` refeito em
      app, scheduler e os **3 workers** — cada container tem o próprio `bootstrap/cache`
- [x] **Validada pela TELA em produção, 2026-08-24 22:49** — lote 372, resultado 1261: 54 registros
      e comprovante emitido. O smoke prova o contrato da origem; ele não passa pelo job, pelo
      presenter nem pelo comprovante, que é onde o cliente encosta
- [ ] Opcional: nível 3 (órgão, tipo de regularização, autos de infração) — grátis, mas 1
      requisição por processo

**F6b · Certidão de Regularidade Florestal — 🔴 NÃO É AUTOMATIZÁVEL COMO CONSULTA. Medido em
2026-08-30, R$ 0,00.** Não é "ainda não fizemos": é processo administrativo, e as duas portas
técnicas estão fechadas.

**O que a origem exige** (Resolução Conjunta SEMAD/IEF 3.102/2021, que sucede a Portaria IEF
114/2017): requerimento **protocolado no SEI** na unidade do IEF da *área de intervenção*, no
modelo do Anexo I, instruído com documento de identificação e recibo de cadastro do imóvel rural →
**análise humana** → emissão em **até 30 dias**. Validade de **120 dias**. Não há requerimento
self-service, e o alvo não é o CPF/CNPJ sozinho: é o imóvel e a área.

**As portas, medidas — inclusive PELO PROXY BR** (a tentativa de furar foi feita, não presumida):

| Porta | Direto | Pelo proxy BR (VM Oracle/SP) |
|---|---|---|
| `ief.mg.gov.br` (sem `www`) | `403` | 🟢 **`301`** — a cerca de IP CAIU, mas só redireciona para o `www` |
| `www.ief.mg.gov.br` | `403` sem UA; **pendura** com UA de navegador | 🔴 **pendura igual (60 s)** — logo **não é cerca de IP: é WAF por fingerprint TLS**. E o que há lá é conteúdo **informativo**; a certidão não sai desse host |
| Portal **EcoSistemas** (`/eco-ui`) | `200` | `200` — **nunca precisou de proxy.** A parede dele é o login `/pseg/autenticar-gov-br/authorize` (**gov.br**, a mesma que travou a JUCER). O bundle expõe **8 rotas, todas atrás de login**: `/login`, `/callback`, `/home`, `/api/auth/*`. **Não há área pública de consulta** |
| `rec.` · `sisemanet.` · `sistemas.…/rec` | não resolvem / `404` | idem |

🔴 **Conclusão da tentativa de furar (2026-08-30, R$ 0): não há o que furar.** O bloqueio de rede
nunca foi a parede — furá-lo daria acesso a **texto explicativo**. Não existe endpoint de emissão
nem de consulta da certidão, com ou sem login: a emissão é **requerimento no SEI + análise humana**.
Nenhuma das 4 armas de [[reference-arsenal-rpa-integracao]] muda isso, porque nenhuma delas cria
um endpoint que a origem não tem.

⚠️ **Não há consulta pública do que a certidão atesta.** "Inexistência de débito florestal" não tem
endpoint aberto que sirva de proxy, e o SIAM — que é nosso e responde — indexa **processos**, não
débito nem regularidade.

✅ **DECIDIDO E CONSTRUÍDO em 2026-08-30: serviço ASSISTIDO.** Decisão do dono — *"o cliente quer
praticidade, independente de como fizermos"*, e *"o usuário não deve sentir diferença nenhuma das
demais fontes"*. **NO AR desde 2026-08-31**, a R$ 79,80, depois que a DAE foi achada na norma
(art. 11 da Portaria IEF 114/2017 — abaixo).

**O que foi construído** (nenhuma máquina nova — a de entrega assíncrona já rodava):

| Peça | Papel |
|---|---|
| `AtendimentoAssistidoProvider` (provider `assistido`) | Aceita a etapa 1 **sem sair para a rede** e devolve protocolo interno `AS-…`. É provider, e não um `if` no job, porque o `ProcessarConsultaJob` já sabe tratar "etapa 1 aceita, documento vem depois" — duplicar isso faria as duas cópias divergirem no primeiro estorno. `billable: false`: não houve chamada externa |
| `CertidaoFlorestalMgFonte` | MG-only, PF e PJ. Entrega pela trilha de E-MAIL já existente. Prazo do **art. 12** (30 dias) — é promessa do órgão, não nossa. Validade de **120 dias** (art. 13) liga o alerta de vencimento sem código novo |
| `/app/admin/atendimento-assistido` | A **única** tela que sabe que a fonte é manual. Duas ações: registrar o protocolo do SEI (começa o prazo) e entregar o PDF com o veredito. Marca "PRAZO ESTOURANDO" a partir de 25 dias |
| Vitrine, presenter, esfera, marca | Grupo `ambiental`, sigla `IEF-MG`, esfera estadual, marca da SEMAD (o IEF é do SISEMA, como o SIAM) |

🔴 **Gate DUPLO, e o segundo é de propósito:** `pronta()` = estar em `fontes_publicas_liberadas`
**e** ter a **DAE configurada** (`advocacia.florestal_mg.dae_ufemg > 0`). Fonte assistida custa
trabalho humano por pedido mais a DAE do estado — vendê-la a R$ 0,00 por config esquecida seria
comprar prejuízo a cada clique. ⚠️ Quem liga a venda são as DUAS chaves
`ADVOCACIA_FLORESTAL_MG_DAE_UFEMG` + `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`, **não**
`CONSULTA_CREDITOS_CERTIDAO_FLORESTAL_MG`: essa entrada de `config/consultas.php` é o mapa de preço
genérico, e a fonte sobrescreve `custoCreditos()` com a DAE + margem. Ambas foram preenchidas em
2026-08-31.

**As três modalidades do art. 5º já são o vocabulário do produto**, e a do meio é a que engana:
`Positiva com efeitos de negativa` classifica como **Regular** (débito não vencido, em análise, com
exigibilidade suspensa) — lê-la como irregular marcaria como devedor quem está em dia.

**Se a origem mandar o PDF por e-mail** para o endereço único do pedido
(`certidoes-<hash>@`, ver [[project-catchall-endereco-por-pedido]]), o `CertidaoEmailIngestor`
entrega sozinho e a linha some da fila. A tela é a rede para quando isso não acontece.

**💰 Preço: a MESMA escada do ONR** (decisão do dono, 2026-08-30) — 5% Corporativo · 10%
Escritório · 15% Equipe · 25% demais, sobre a DAE, via `MargemOnrResolver`. Um só modelo de
intermediação no produto inteiro, em vez de dois que divergiriam.

- 🔴 **A DAE fica em UFEMG, não em reais** (`advocacia.florestal_mg.dae_ufemg`): a taxa é FIXADA em
  unidades e o valor da UFEMG muda todo 1º de janeiro por resolução da SEF-MG. Gravar R$ é vender
  pelo preço do ano passado a partir de janeiro, calado — e em repasse a diferença sai do nosso caixa.
- 🔴 **Piso de margem em reais** (`margem_piso_reais`, hoje R$ 40). O percentual sozinho serve ao
  ONR porque lá o custo marginal é ~zero (RPA); aqui cada pedido é alguém abrindo o SEI. Sobre taxa
  pequena, 5% viram centavos. Quando o percentual supera o piso, o piso some.
- **Sem DAE configurada a fonte NÃO vende e NÃO cobra** — `precoPara()` devolve `null`, e `null`
  jamais vira preço de tabela (é o defeito que custou R$ 22/pedido na matrícula em 2026-08-11).

**💰 A DAE está no art. 11 da Portaria IEF 114/2017** (lido no PDF oficial em 2026-08-31), não em
tabela da SEF: *"emolumentos ... no valor de **R$ 22,35** ... corrigido anualmente com base na
variação da UFEMG"*. A portaria é de 26/10/2017 e a UFEMG de 2017 valia R$ 3,2514 (Resolução SEF
4.952/2016) → **22,35 ÷ 3,2514 = 6,873962 UFEMG**, que em 2026 (UFEMG R$ 5,7899, Resolução
5.969/2025) dão **R$ 39,80**. Descartados no caminho: o item 2.9 da tabela da SEF (são certidões DA
SEF) e as 124 UFEMG da simulação.

⚠️ **Com essa DAE o piso vence nos 4 tiers e a escada de margem fica inerte:** 25% de R$ 39,80 são
R$ 9,95, contra piso de R$ 40. Corporativo e avulso pagam o mesmo **R$ 79,80**. É consequência do
tamanho da taxa, não defeito — mas se um dia o piso cair abaixo de ~R$ 10, a escada volta a valer
sozinha.

- [x] **DAE achada na norma e preenchida** (`ADVOCACIA_FLORESTAL_MG_DAE_UFEMG=6.873962`, 2026-08-31)
- [ ] **Bater o número contra o DAE emitido** no primeiro pedido: a norma diz quanto DEVE ser, o
      boleto diz quanto É. Se divergir, corrigir a chave (o preço acompanha sozinho)
- [ ] Rodar o primeiro pedido real ponta a ponta, para medir quanto tempo o SEI leva de fato
- [ ] Confirmar a regra **GPRF (grandes consumidores) × Unidade Regional (pequenos e médios)** — o
      lugar de protocolar muda com o porte, e hoje isso é anotação no campo *Observação* da fila

### F6c — Endurecimento antes do primeiro pedido real (2026-08-31)

A fonte é a primeira cuja etapa 1 é HUMANA, e isso põe o produto num regime que nenhuma outra
tinha: **semanas** entre a compra e a entrega, com uma pessoa no meio. Auditoria do caminho inteiro
— compra, fila, prazo, entrega, estorno — antes de a UTAM usar. Sete defeitos, todos com
teste-guarda em `tests/Feature/Advocacia/AtendimentoAssistidoFluxoTest.php`.

| # | Defeito | Consequência para quem pagou |
|---|---|---|
| 1 | `marcarBlocoComoFalho()` era gateado por `instanceof FonteDuasEtapas`, e **`FonteEntregaEmail` não estende essa interface** | Pedido expirava, o dinheiro voltava, e o card seguia dizendo *"Aguardando emissão"* para sempre, prometendo entrega numa data vencida. Atingia também o CJF |
| 2 | O relógio de 30 dias nascia na **COMPRA**; o prazo do art. 12 conta do requerimento | Um fim de semana na fila do operador já bastava para o pedido falhar com a origem ainda dentro do prazo dela. `protocolar()` agora reinicia a deadline (só estende, nunca encurta) |
| 3 | `entregar()` recusava pedido já falho | Documento de origem humana chega quando chega: o operador ficava com o PDF na mão e nenhuma porta. Agora entrega e **não recobra** — `concluir()` já sabia tratar o caso |
| 4 | A fonte não gravava `email_envio` | O endereço único por pedido, que o docblock prometia, não existia: a fila não tinha o que mostrar ao operador para pôr no SEI, e o ingestor só sabia casar por texto |
| 5 | Log de protocolo órfão e log de prejuízo liam só `numero_pedido` | O pior desfecho (pedido morto, requerimento vivo, DAE já paga) ficava **mudo** para a trilha assistida, que grava `protocolo` |
| 6 | O estorno caía no preço de catálogo | Sem congelar o preço pago no pedido, cliente de tier barato receberia de volta **mais do que pagou**. Hoje o piso de margem esconde isso; no dia em que não esconder, some calado |
| 7 | Formulário aceitava PDF de 20 MB, arquivador corta em 10 | Certidão escaneada grande: arquivamento devolvia `null` e o pedido concluía assim mesmo — cliente notificado de que ficou pronta, Meus Arquivos vazio |

Também entrou: **validade de 120 dias** (art. 13) como fallback em `config/certidoes.php` — o campo
"válida até" é opcional na tela, e sem a regra o documento entrava sem validade, logo **sem alerta
de vencimento**, que é metade do que se compra numa certidão. E os domínios do IEF/SEI foram para a
allowlist de remetentes (`CERTIDOES_INBOX_REMETENTES`), senão um PDF que a origem mandasse por
e-mail cairia em quarentena.

### O escopo é a ATIVIDADE em MG, não a sede do alvo (2026-08-31)

Decisão do dono, tomada ao revisar o gate: a fonte **deixou de ser MG-only**. A Portaria 114/2017
não obriga o CNPJ mineiro — obriga quem **explora, transporta ou consome produto florestal em
Minas**. A serraria paulista com pátio em MG precisa da certidão tanto quanto a mineira, e o gate
lia a UF da **sede**, que não é o que a lei olha: escondia a venda de quem tinha a obrigação.

- `aplicavelPara()` não olha mais a UF. O único gate que sobra é o do dinheiro (DAE configurada).
- A vitrine **avisa antes do pagamento**, pelo mecanismo que já existia: `uf_escopo => ['MG']` com
  `uf_escopo_bloqueia => false`. Frase própria (`uf_escopo_aviso`, campo novo) porque a genérica —
  *"pode não haver o que encontrar"* — descreve fonte de LISTA, e aqui o que está em jogo é um
  requerimento pago de 30 dias: *"vale pela atividade florestal em Minas Gerais, não pela sede —
  peça se o alvo explora, transporta ou consome produto florestal no estado."*
- O `motivo_manutencao` de "em implantação, fechando o valor" **saiu**: ao lado de um preço real e
  de um botão que cobra, era mentira na tela.

⚠️ **Conhecido e NÃO mudado:** a matriz de aplicabilidade não antecipa restrição de UF de fonte
nenhuma. Para a florestal isso deixou de importar (ela agora roda para qualquer alvo), mas segue
valendo para as outras MG-only (`certidao_tjmg_civel`) e para as de SP — e `cetesb_licenciamento` e
`siam_processos` **não filtram UF de jeito nenhum**: rodam e cobram para alvo de qualquer estado, e
devolvem vazio, que o cliente pode ler como "sem passivo ambiental". Fica anotado; mexer nisso é
decisão de produto separada.

### F6d — O card da espera (2026-08-31)

O banner *"Pedido em andamento — aguardando emissão"* não dizia **até quando** — num pedido de 30
dias. Agora o card traz contador, barra do prazo consumido e trilha com as datas de cada marco
(pedido → protocolo no IEF → fim do prazo, que é também o marco do estorno). Detalhe do desenho e
por que a previsão sai do pedido, não de `hoje + 30`:
[`../produtos/consulta-cnpj/README.md`](../produtos/consulta-cnpj/README.md).

### F7 — Eventuais do pedido (protesto · cível/fiscal/criminal SP e MG)

Itens que a UTAM listou como "eventuais". **Reconferido contra a VITRINE em produção (`grupos()`,
PJ e PF) em 2026-08-24** — a primeira versão desta tabela, de 2026-08-23, lia só o
`FonteRegistry` e por isso marcou como ✅ três fontes que a vitrine mostra em manutenção ou nem
lista. Registry responde "a classe existe"; quem responde "o cliente consegue comprar" é a vitrine.

| Item | Estado real na vitrine |
|---|---|
| Protesto CPF/CNPJ | ✅ **RESOLVIDO 2026-08-27, o país inteiro** — `protestos` (renomeada **Protestos Nacionais (IEPTB)**) VENDENDO em PF e PJ pela **Direct Data**, ao lado de `cenprot_sp_protestos`. As duas coexistem: a nacional dá alcance e data/valor por título; a paulista dá o **nome do cartório**, que a nacional não traz |
| Cível SP | ✅ **RESOLVIDO 2026-08-30 pela OUTRA família do mesmo tribunal.** `certidao_tjsp_civel`, `certidao_tjsp_falencias` e `certidao_tjsp_inventarios` VENDENDO — `pedido-certidao` → `obter-certidao`, etapa 2 saudável e **sem GOV.BR**, ao contrário da `certidao_tjsp` (aposentada: cobrava o pedido e o download não vinha). A pesquisa processual (`tjsp_primeiro_grau`/`_segundo_grau`) continua ao lado, e continua **não sendo certidão** |
| Criminal SP | ✅ **duas portas desde 2026-08-30.** `antecedentes_pf` (Polícia Federal, só PF, sensível com finalidade LGPD) e as certidões do TRIBUNAL — `certidao_tjsp_criminal` e `certidao_tjsp_execucao_penal`, VENDENDO. ⚠️ `antecedentes_sp` (SSP-SP) segue fora da vitrine: exige RG **paulista**. As do TJSP aceitam RG de qualquer estado, mas pedem gênero e nome da mãe — e a criminal, também o nascimento |
| Fiscal SP | ⚠️ `pge_sp_divida_ativa` VENDENDO em PF **e** PJ (a versão anterior desta linha dizia só PJ; conferido no `.env` de produção em 2026-08-27, a chave está em `ADVOCACIA_FONTES_PF_LIBERADAS`) · `pref_sp_cadin` em PF e PJ · **`pref_sp_divida_ativa` está FORA da vitrine** nas duas (a versão anterior desta tabela listava como disponível) |
| Cível/criminal **estadual de MG** | ✅ **RESOLVIDO 2026-08-28, fora do provedor** — não existe em fornecedor nenhum (o único slug do TJMG é `tribunal/tjmg/processo`, relação sem veredito), então o caminho virou o portal **RUPE**: `certidao_tjmg_civel` e `certidao_tjmg_criminal` VENDENDO em PF e PJ |
| Cível/criminal **federal em MG** | ✅ **RESOLVIDO 2026-08-24** — `certidao_trf6_civel` e `certidao_trf6_criminal` VENDENDO em PF e PJ. Fecha o buraco que `coberturaPorRegiao()` declara na vitrine |
| Fiscal/processual **MG** | ✅ `sefaz_mg_cadin`, `sefaz_mg_protesto` e `tjmg_processos` VENDENDO em PF e PJ |

**✅ NO AR EM PRODUÇÃO 2026-08-27 — Protestos Nacionais (IEPTB), pela Direct Data.** Fecha o
último item "eventual" que faltava. Smoke pago de 2 chamadas (≈ R$ 7,00): alvo com protesto
conhecido devolveu **4 títulos em 3 municípios, R$ 30.841,31**, e alvo limpo devolveu nada consta.
Validada de ponta a ponta pela TELA (lote 400, user 1) — job, presenter, card e comprovante.
Preço por tier: Corporativo R$ 4,00 · Escritório R$ 4,50 · Equipe R$ 5,00 · demais R$ 5,90.
Contrato em [`../provedores/directdata/README.md`](../provedores/directdata/README.md) §6, ledger em
[`../provedores/directdata/smokes.md`](../provedores/directdata/smokes.md).

⚠️ **Não sai comprovante da origem, a preço nenhum:** `ProtestosOnline` aceita só `CNPJ`/`CPF` — não
tem `GERARCOMPROVANTE` (58 dos 146 endpoints têm; este não), e o próprio spec diz *"esta consulta
não possui comprovante"*. O PDF é NOSSO, com a tabela do que a origem devolveu e a procedência.

**✅ NO AR EM PRODUÇÃO 2026-08-24 — as 5 fontes de MG, todas smokadas:**

| Fonte | O que fecha |
|---|---|
| `certidao_trf6_civel` · `certidao_trf6_criminal` | Cível e criminal FEDERAL de Minas. Fecha o buraco que a vitrine ADMITE hoje: `coberturaPorRegiao()` declara MG como região FORA da certidão unificada |
| `tjmg_processos` | Leitura do acervo do TJMG (PJe). No grupo `processual`, então carrega o chip "Não é certidão" em toda a trilha |
| `sefaz_mg_cadin` | Inadimplência estadual de MG |
| `sefaz_mg_protesto` | Protesto de dívida ativa pela **Fazenda** de MG — passivo diferente do protesto de cartório |

**Smokes pagos de 2026-08-24 — R$ 1,56 no total** (alvo: `44230464000160`, Brasil Salomão e
Matthes Advocacia; saídas cruas em `/tmp/smokes/*.json` no `oficialdata-app-1`):

| Fonte | Resultado |
|---|---|
| `certidao_trf6_civel` | `200`, R$ 0,24 — certidão nº `17332234/2026` com PDF. A mensagem confirma o param: *"CONSIDERANDO a relação de matriz e filiais"* |
| `certidao_trf6_criminal` | `200`, R$ 0,24 — certidão **distinta** (`17332240/2026`), texto "PROCESSOS de classes CRIMINAIS". Confirma que `tipo_certidao` de fato separa os documentos |
| `tjmg_processos` | `200`, R$ 0,20 — 15 processos. `lista_processos` confirmada como lista de **strings**, e o normalizador devolve `registros[].processo` (não `descricao`) |
| `sefaz_mg_cadin` | `200`, R$ 0,20 — `consta_pendencia: false` + `pta_relacionado` presente ⇒ Negativa. É o caso que `chavesSinalRelacao()` existe para não virar INDETERMINADO |
| `sefaz_mg_protesto` | `612`, R$ 0,24 — *"A pesquisa não retornou nenhum PTA nesta data"*, mapeado para Negativa |

⚠️ **Dois achados do smoke, que valem para o próximo:**

1. **`tjmg_processos` devolveu `600` na 1ª tentativa, `price: 0.0`** — instabilidade da origem, não
   erro de param. Passou nas duas seguintes. O auto-retry do job cobre isso; o smoke não retenta.
2. **`--dump` grava DEPOIS da chamada.** Diretório sem permissão de `www-data` derrubou o comando
   com o dinheiro já gasto (R$ 0,48 em 2 chamadas, saída perdida). Criar o diretório e conferir a
   escrita ANTES — [[feedback-smoke-pago-salvar-saida]] cobre o `--force`, não a permissão.

**Pendências desta frente, por ordem de retorno:**

- [x] **`certidao_trf6`** — entregue como DUAS fontes (`_civel` e `_criminal`), porque
      `tipo_certidao` é escalar. Cível + criminal = 2 chamadas (R$ 0,48 de custo de provedor)
- [x] **`sefaz_mg_cadin`** e **`sefaz_mg_protesto`** — entregues como `FonteListaInfoSimples`
      (e NÃO `FonteDadosInfoSimples`, como este plano previa: constar no CADIN ou ter título
      protestado É apontamento, então Negativa/Positiva vale de verdade — ao contrário do
      licenciamento da CETESB, onde constar é o estado normal). Irmãs do `pref_sp_cadin`
- [x] **`tjmg_processos`** — entregue. Substituto parcial do cível de MG: entrega os processos,
      não o nada-consta
- [x] **Smoke pago das 5** (R$ 1,56) e gate de venda LIGADO em produção
- [x] **Protesto fora de SP — RESOLVIDO 2026-08-27 trocando de fornecedor**, não esperando a
      reabertura: a chave `protestos` saiu do `ieptb/protestos` (InfoSimples, `615`) e passou para a
      **Direct Data** (`ProtestosOnline`), que lê o mesmo IEPTB sem login. Vendendo em PF e PJ
- [x] **Certidão cível/criminal ESTADUAL de MG — RESOLVIDA 2026-08-28 pelo RUPE**, fora do provedor:
      `certidao_tjmg_civel` e `certidao_tjmg_criminal` VENDENDO em PF e PJ, R$ 1,00, R$ 0,00 de
      origem, comarca escolhível na tela (cível provada em 2026-08-27, criminal em 2026-08-28).
      SDD: [`advocacia/certidao-tjmg-rupe.md`](advocacia/certidao-tjmg-rupe.md)

## Não fazer

- Não tratar CADIN de São Paulo como CND municipal — é dívida ativa, produto diferente.
- Não construir RPA por município (F5) nem contra gov.br (F4) antes de esgotar o pedido ao provedor.
- Não estimar Piumhi a partir do 403 — é sinal anti-bot, não prova de ausência.
- Não empilhar IEF/SEMAD na esteira de RPA instantâneo — SLA de dias muda a arquitetura.
- Não decidir F3/F4 só por esforço: a UTAM é **um** cliente. Antes de investir em RPA, medir quanto
  do pedido se repete na carteira.
