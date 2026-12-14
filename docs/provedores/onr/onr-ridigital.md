---
status: em-andamento
atualizado: 2026-12-13
owner: OficialData
tags: [plataforma, rpa, onr, ridigital, busca-de-bens]
---

# Alvo 1 — ONR / RI Digital

**Estado vigente — 19/10/2026:** visualização e inteiro teor usam o robô próprio no pedido,
conferência e entrega. Inteiro teor entregue E2E (pedido107/lote989) e disponível no sistema
e na API para todos os usuários elegíveis, sem restrição admin ou limite total do piloto.
Habilitação manual geral da API preservada. [Memória operacional e prova](README.md#inteiro-teor-próprio-e2e-real-entregue--19102026).

> **Tudo abaixo foi medido em 2026-08-18 a partir de página pública, PDF público e bundle JS
> público. Custo: R$ 0.** Nenhuma chamada paga, nenhum pedido protocolado.
> **Camada e invariantes:** [`README.md`](../../plataforma/rpa/README.md).
> **Mesmo portal já integrado** (via InfoSimples, `registradores/matric/*`):
> [`../../verticais/advocacia/fontes.md`](../../verticais/advocacia/fontes.md).

## 1. Existe canal oficial — e é o destino

O RI Digital publica documentação de **integração via Web Service para usuário corporativo**:

> "*A documentação do Web Service é destinada ao **usuário corporativo**, que utiliza os serviços
> disponíveis do RI Digital acessado na opção Área Restrita.*"
> — `https://ridigital.org.br/Suporte/frmIntegracaoViaWebService.aspx`

O link está **comentado no HTML do menu**, mas a página responde `200`. A especificação é pública:
`https://ridigital.org.br/downloads/Especificacao_wssaec_dev.pdf` (≈ 49 MB).

⚠️ Isso casa com `config/consultas.php` → `registradores.tipo_login`, que já prevê
`corporativo` (área restrita) ao lado de `saec`.

### 1.1 Endpoints — homologação **e produção** respondem

Medido em 2026-08-18, ambos `200`:

```
https://ws.onr.org.br/pesquisaprevia.asmx?wsdl         ← produção
https://hml3-ws.onr.org.br/pesquisaprevia.asmx?wsdl    ← homologação
```

Serviços no mesmo contrato: `logincliente` · `pesquisaprevia` · `consultaeletronica` (Pesquisa
Qualificada) · `matriculaonline` · `certidoes` · `monitorregistral` · `eprotocolo` · `financeiro` ·
`Creditos` · `Convenios` · `Intimacoes` · `repositoriodocumentos` · `cartorios` · `cidades` ·
`estados` · `historico` · `token` · `vias`.

**Consequência:** a `registradores_matricula` que hoje vendemos através da InfoSimples caberia neste
mesmo convênio, em integração direta — sem intermediário e sem o timeout de 540 s.

### 1.2 O gate

`logincliente.asmx` → método **`LoginClienteConvenio`**, entrada `E-mail` · `CPF` · **`IDParceiro`**.

> "*Esse código deve ser solicitado previamente à ONR, assim como a chave para geração de hash.*"

Tokens: string de 6 caracteres, **uso único**, validade de **8 h**, 5 por requisição (configurável).

Não há cadastro self-service. É **convênio de parceiro** — contato: `servicedesk@onr.org.br`,
11 3195-2290, 9h–16h30.

🔴 **Ligação de 2026-08-18 não rendeu nada** — sem `IDParceiro`, sem encaminhamento. O canal oficial
segue como destino, mas saiu do caminho crítico. Próxima tentativa por escrito, pedindo o processo
formal de credenciamento; resposta se registra aqui.

**01/12/2026:** pedido por escrito enviado de `contato@oficialdata.com.br` para `servicedesk@onr.org.br`
(processo de credenciamento, `IDParceiro` + chave de hash, requisitos e custos, homologação; serviços:
pesquisa prévia, qualificada, matrícula online, certidões, monitor registral). Aguardando resposta.

### 1.3 `ConsultaPesquisaPrevia_v4` — o contrato que o RPA tem de imitar

**Entrada:** `Hash` · `CPFCNPJ` · `NomePessoa` · `IDEstado` · `NomeRequerente` · `EmailRequerente` ·
`CPFRequerente` · `Finalidade`

**Saída:** `Retorno` (bool) · `Codigoerro` · `Errodescricao` · `IDPesquisa` · `Protocolo` ·
`VlPesquisa` · `VlTaxaAdmin` · `VlTaxaISS` · `VlTotal` · `ResultadoConsulta[]`:

| Campo | Tipo | Por que importa |
|---|---|---|
| `IDCartorio` / `NomeCartorio` | int / string | identifica a serventia da ocorrência |
| `Matricula` | string | **o achado**: alimenta `bens_encontrados` e o encadeamento para matrícula |
| `UltimaAtualizacao` | DateTime | **medida de cobertura por cartório** — permite declarar alcance real em vez de prometer no vazio |
| `QtdeOcorrencias` | int | `1` tem · `0` não tem · **`-1` erro na pesquisa** |

Três coisas que o contrato oficial resolve de graça e que o RPA terá de reconstruir na mão:

1. **`VlTotal = VlPesquisa + VlTaxaAdmin + VlTaxaISS`** vem calculado. Acaba a estimativa de
   emolumento que hoje dimensiona depósito no escuro (`emolumento_estimado_*` em
   `config/consultas.php`).
2. **`QtdeOcorrencias = -1` separa "não achou" de "quebrou"** — o falso "nada consta" morre na
   origem.
3. **`UltimaAtualizacao` por cartório** é a cobertura medida, não declarada.

⚠️ `IDEstado` é **um** estado por chamada. Busca nacional = N chamadas = **N cobranças**. Orçamento
por UF é obrigatório nos dois caminhos.

## 2. O portal — o que o RPA dirige

| Serviço | URL | Natureza |
|---|---|---|
| **Acesso (login)** | `ridigital.org.br/Acesso.aspx` | **é aqui que se loga** — `ServicosOnline.aspx` redireciona para cá |
| Pesquisa Prévia | `ridigital.org.br/PO/DefaultPO.aspx` | automática, inclusive no fim de semana |
| Listagem de pedidos PO | `ridigital.org.br/PO/ListagemPedidosPO.aspx` | fonte de verdade da reconciliação |
| Pesquisa Qualificada | `ridigital.org.br/CE/DefaultCE.aspx` | automática sem ocorrência, até 5 dias úteis com ocorrência |
| Visualização de Matrícula | `/VisualizarMatricula/ListagemPedidosVM.aspx` | automática quando a imagem está disponível |
| Certidão Digital | `/CertidaoDigital/lstPedidos.aspx` | emissão em dias ou horas úteis da serventia |
| e-Protocolo | `/eProtocolo/listagem_contratos.aspx` | envio eletrônico e atos em prazo útil |
| Tabela de taxas | `/ConsultaTaxas/frmConsultaTaxas.aspx` | preço só sai após postback |

### 2.1 Stack e autenticação (medido no HTML de `DefaultPO.aspx`)

- **ASP.NET WebForms**: `__VIEWSTATE` presente, navegação por postback.
- **Dois logins**: certificado digital (`ENTRAR COM CERTIFICADO DIGITAL`) **ou** e-mail + senha.
- **reCAPTCHA v2**, sitekey `6Lf36p0lAAAAAPMFeQUMdI1OnjvxanEXI_jbD9bN`, dentro de
  `<div id="captcha" style="display:none">`, exibido por `hideShowDiv(true)` — **condicional, e
  apenas no formulário de e-mail+senha**. Numa carga limpa da página o servidor emite
  `<script>hideShowDiv(false);</script>`: **nasce oculto**, e quem decide mostrá-lo é o servidor —
  o gatilho provável é falha de senha. Medido em 2026-08-18.

✅ **Certificado A1 não é pré-requisito para LER** — e o `maxlength="10"` do campo de senha, medido
na §2.2, **não muda isso**. Uma versão intermediária deste doc afirmou que o login por e-mail+senha
estava indisponível por causa dele; era erro de leitura do atributo, corrigido no mesmo dia
(§2.2.1). As credenciais existem (`CONSULTAS_REGISTRADORES_LOGIN`/`SENHA` no `.env` do host, também
usadas pela `registradores_matricula` através da InfoSimples) e o login funciona (§2.3).

🔴 **Mas é pré-requisito para PEDIR, e isso mudou em 2026-09-12.** A conta de e-mail+senha é
PESSOAL, de terceiro, e o backend não concede permissão de criar pesquisa a ela (medido na API,
§2.4.1). Desde 2026-09-12 existe uma segunda conta — PJ da OficialData, autenticada por e-CNPJ A1 —
que resolve esse gate e está **desligada**, porque nasceu com R$ 0. Quem manda na porta é
`RPA_ONR_MODO`. Runbook da virada e o que ainda não foi medido: **§2.6**.

A divergência antiga (`config/consultas.php` dizia "conta PJ", este doc dizia "pessoal") está
**fechada**: as duas afirmações eram sobre contas diferentes, e hoje as duas existem de verdade.

🔴 **Consequência de custo, contra a intuição:** proxy e captcha solver são quase irrelevantes aqui.
A sessão é da nossa conta, autenticada e paga; não há rate-limit adversarial para driblar, e trocar
de IP numa conta paga é o que **dispara** antifraude. O captcha se resolve escolhendo o login por
certificado — e, no pior caso, um solver de reCAPTCHA v2 custa ~US$ 1–3 por mil resoluções, gastas
**por sessão**, não por consulta.

O custo real do RPA está no contrato ausente, não na infraestrutura — tabela na §4.

### 2.2 O formulário de acesso — e a página onde ele de fato está

🔴 **`LoginGeral.aspx` e `PO/DefaultPO.aspx` NÃO são a tela de login.** Os dois contêm um painel de
e-mail+senha, mas ele vive dentro de `<div class="item item--login d-none">` — **invisível**, com
`getBoundingClientRect()` zerado. O que essas páginas oferecem de verdade são dois botões:

```html
<button id="btnCallLogin" class="botao d-none ...">ENTRAR COM CERTIFICADO DIGITAL</button>
<a href="ServicosOnline.aspx" id="AcessoSaec" class="...">FAZER O LOGIN</a>
```

`ServicosOnline.aspx` → **`Acesso.aspx`**, e é lá que o formulário está visível e funciona.

Descoberto em 2026-08-18 ao tentar o primeiro login: o clique em `#btnProsseguir` falhou com
*"Node is either not clickable or not an Element"* — **nenhuma credencial foi enviada**. Um erro que
se pagou sozinho: a medição anterior estava inteira na página errada.

#### O formulário real (`Acesso.aspx`, medido em 2026-08-18)

| Elemento | Seletor | Atributo medido | Na página VELHA dizia |
|---|---|---|---|
| E-mail | `#txtEmail` | `maxlength="50"` | 50 (igual) |
| Senha | `#txtSenha` | **`maxlength="30"`** | **10** ⚠️ |
| Enviar | `#btnProsseguir` | `value="Entrar"`, `onSubmitForm()` + postback | `value="Prosseguir"` |
| Certificado | `#SignInButton` | `signIn()` + postback | igual |
| Recusa | `#lblErrorMessage` | no DOM e **oculto**; texto "E-mail e/ou Senha incorretos. Por favor, tente novamente." | não existia |
| reCAPTCHA | `#captcha` | **não existe na carga limpa** | existia, oculto |

Duas consequências de desenho:

**1. O `#captcha` é ausente, não oculto.** O próprio `hideShowDiv()` desta página testa a existência
antes de tocar no elemento — o servidor injeta quando decide exigir:

```js
function hideShowDiv(show) {
    if (show == true) {
        if (document.getElementById('captcha')) {
            document.getElementById('captcha').style.display = "inline";
        }
    } else { /* idem */ }
}
```

Logo a regra é: **ausente = normal · presente e visível = pare**. Exigir presença (como a primeira
versão do canário fazia, medindo a página velha) reprovaria a página sadia todo dia.

**2. `#lblErrorMessage` é marcador POSITIVO de recusa.** Melhor que inferir pela permanência do
formulário: distingue "o portal recusou" de "o postback não completou". Está no canário, com o texto
esperado — se o ONR trocar a frase, o RPA para de reconhecer a recusa e passaria a insistir.

#### 2.2.1 A saga do `maxlength` — dois erros encadeados, ambos de graça

Ficou assim, em ordem:

| # | Afirmação | Veredito |
|---|---|---|
| 1 | "a senha (14) não cabe no campo (`maxlength=10`), então o login está travado; troque a senha no ONR" | **errado** — e a recomendação era perigosa: é a credencial que a `registradores_matricula` usa em produção |
| 2 | "`maxlength` restringe digitação, não atribuição — preencher por `value` resolve" | **certo**, e vale como regra geral de RPA |
| 3 | "o `maxlength` do campo de senha é 10" | **errado** — 10 é o painel morto de `LoginGeral.aspx`. Na página real (`Acesso.aspx`) é **30**, e a senha de 14 cabe até digitando |

O código ficou com a lição do #2 mesmo sem precisar dela: preenche por atribuição e confere quantos
caracteres o campo aceitou. `maxlength` de portal muda sem avisar; `page.type()` truncaria em
silêncio no dia em que mudar.

A senha em `CONSULTAS_REGISTRADORES_SENHA` tem **14** caracteres, o campo real aceita **30**, e o
login **funciona** — provado em 2026-08-18 (§2.3).

A regra geral que fica (vale para qualquer alvo de RPA, não só este): `maxlength` é restrição de
**entrada do usuário** — teclado e colagem — e não vale para atribuição programática; é o `value`
que o formulário serializa no POST. Medido com chromium real e congelado em
`docker/rpa/testes/preenchimento.test.js`:

| Caminho | `input.value` resultante |
|---|---|
| `page.type('#s', senha14)` num campo `maxlength=10` | **10** caracteres — truncou |
| `input.value = senha14` | **14** caracteres |
| `new FormData(form).get('txtSenha')` | **14** caracteres — é isto que vai no POST |

### 2.3 O login funciona — provado em 2026-08-18

Primeira sessão real aberta em `Acesso.aspx` com `CONSULTAS_REGISTRADORES_LOGIN`/`SENHA`:

- **sem reCAPTCHA** — `#captcha` não foi injetado nem antes nem depois;
- sessão persistida no cookie jar, **reusada** na chamada seguinte sem novo login
  (`reusouSessao: true`);
- `PO/DefaultPO.aspx` autenticado redireciona para **`PO/ListagemPedidosPO.aspx`** — que é
  justamente a fonte de verdade da reconciliação (F3);
- **nenhum pedido protocolado, nenhum emolumento gasto.**

**Marcador positivo de área autenticada, enfim medido:** `#lblNomeUsuario`, um label com o nome do
titular da conta, presente em toda página logada. Antes disso o código se contentava com a ausência
do formulário e declarava a limitação em voz alta; agora `conferirSessao()` exige **os dois** —
marcador presente **e** formulário ausente. Uma página de erro não tem nenhum dos dois e passaria no
teste que só olha a ausência.

⚠️ **O canário roda em contexto ANÔNIMO por causa disso.** Com a sessão viva, o portal não serve a
tela pública de acesso — e o canário, que confere exatamente essa tela, reprovava. Descoberto no
mesmo dia, com o canário acusando alto em vez de passar em silêncio.

🔴 **Evidência sobre a conta ser pessoal:** `#lblNomeUsuario` traz o nome de uma **pessoa física**,
não razão social. É indício forte de que a conta segue pessoal — e portanto de que o comentário de
`config/consultas.php` → `registradores` ("conta PJ do PRÓPRIO OficialData") está errado. Não é
prova definitiva: uma conta PJ poderia exibir o responsável. Conferir na tela de dados cadastrais do
portal, que é grátis, antes de corrigir o comentário.

## 2.4 🔴 O produto MUDOU em 27/07/2026 — e este doc descreve a versão morta

Descoberto em 2026-08-18, com a sessão aberta. O portal anuncia, na própria tela:

> *"A Pesquisa Prévia agora é nacional!"* · Versão Anterior: pedidos até **26/07/2026** ·
> Versão Atual: pedidos a partir de **27/07/2026**

A versão atual **não roda no `ridigital.org.br`**. O link `lnkSistemaAtual` (um `__doPostBack`) leva
para **`app.onr.org.br/pesquisa-previa/protected`**, uma SPA Nuxt, autenticada por um JWT que o
portal velho passa na query string (`accessTokenRIDigital`).

⚠️ **Esse JWT carrega nome, e-mail e CPF do titular.** Está na lista de redação de log do container
(`docker/rpa/src/log.js`), com teste. Uma URL dessas colada num chamado de suporte vaza dado pessoal
e credencial na mesma linha.

### O que isso derruba deste documento

| O doc dizia | Realidade em 2026-08-18 |
|---|---|
| PNB é **Serp-Jud**, fechado a empresa privada (§3.1) | **Falso hoje** — a tela da nossa conta se chama "Pesquisa Nacional de Bens" |
| `IDEstado` é uma UF por chamada; nacional = N cobranças | a versão atual é **nacional**; o modelo de cobrança precisa ser remedido |
| Não há API, só portal — por isso RPA (§4, §6) | **Existe API JSON**: `api2.onr.org.br` |
| Cobertura: 10 UFs (§3) | texto da versão **anterior**; a atual se diz nacional |

### Endpoints observados (2026-08-18, R$ 0)

```
GET  /v2/sga/user/verify_token
GET  /v2/sga/user/get_user_permissions
POST /v1/sga/profile/get_profile_id_by_external_id
POST /v1/pnb/creditos-ridigital/saldo            -> {"result":{"saldo":114.88}}
POST /v1/pnb/pesquisa_previa/protocolos/usuario  -> listagem (0 pedidos)
```

🟢 **`protocolos/usuario` é a reconciliação da F3 servida de graça**, em JSON, com Protocolo, Data,
CPF/CNPJ, Nome, Ocorrência, Valor e Status. O doc previa raspar `ListagemPedidosPO.aspx` para isso.

### 🔴 2.4.1 Ler pode, pedir não

A tela declara:

> *"Faça login com certificado digital, IDRC, gov.br ou e-Not para realizar pedidos"*

Com **e-mail+senha** a conta lê saldo e listagem, e o botão "Novo Pedido" não abre nada — o gate é do
lado deles. Para **protocolar** é preciso um login mais forte. As opções aparecem em `Acesso.aspx`
depois de clicar em "Trocar": certificado digital · certificado em nuvem · **gov.br**
(`#CallLoginegov`) · IDRC · e-Not.

**gov.br foi testado em 2026-08-18 e está fechado para automação.** O `sso.acesso.gov.br` carrega
hCaptcha **invisível** na abertura e ele **escalou para desafio visível na primeira tentativa de
avançar do campo de CPF** — antes de qualquer senha. Nenhuma credencial de senha foi enviada.
É a invariante do captcha funcionando: detecta, alerta e para.

#### Prova, e não leitura de tela (2026-08-19)

A conclusão acima foi conferida na **API**, não no botão que não abria. `GET
/v2/sga/user/get_user_permissions` com a nossa sessão devolve:

```
"autenticacaoVia": "EmailSenha"
perfil: "Cidadão"
servico pnb -> 12 permissões:
  pnb_creditos_ridigital_saldo · pnb_estados_servicos · pnb_pesquisa_motivos_plataforma
  pnb_pesquisa_pedido_pago · pnb_pesquisa_pesquisa_slug_resultado · pnb_pesquisa_marcar_visualizacao
  pnb_pesquisa_pesquisa_slug_estatisticas · pnb_pesquisa_pesquisa_slug_pagamento_sipe
  pnb_pesquisa_pesquisa_slug_resultado_ocorrencias_uf_qtd · pnb_consulta_nome_cnj
  pnb.pesquisa_previa.cnj.nome.incluir_nome · pnb.pesquisa_previa.creditos_ridigital.buscar_saldo
```

Todas de **leitura, resultado e pagamento**. **Nenhuma de criar pesquisa.** Não é a tela escondendo
o botão — é o servidor não concedendo, e o campo `autenticacaoVia` diz por quê.

#### 🟢 A sessão dura 4 h e a janela é ROLANTE (medido 2026-08-19)

`verify_token` devolve `ridigital.expiration`. Duas leituras com ~1 min de intervalo:

| Momento (local −03) | `expiration` |
|---|---|
| 00:33:46 | 04:33:08 |
| 00:34:51 | 04:34:40 |

O vencimento **andou junto com o uso**: janela de 4 h que se renova a cada requisição autenticada.

**Consequência que decide a viabilidade do laço humano:** uma sessão aberta por humano **não precisa
morrer**. Basta tocá-la antes das 4 h — `rpa:sessao-manter`, agendado de hora em hora, faz isso sem
gastar login. E não gastar login é o ponto: login é onde o captcha aparece.

⚠️ Isso também corrigiu um erro nosso: o container assumia 20 min (default do ASP.NET) e relogava a
cada 14 min. Doze logins por hora, cada um uma chance de captcha, para manter uma sessão que já
estava viva.

Caminhos que sobram, em ordem de automatizabilidade:

1. ✅ **Certificado A1 em arquivo** — o navegador apresenta o certificado de cliente sem interação. É
   o único que automatiza de ponta a ponta. **Deixou de ser hipótese em 2026-09-12**: a conta PJ foi
   criada e autenticada com o e-CNPJ que já servia gov.br e JUCESP. Código pronto e desligado —
   **§2.6**.
2. **Certificado em nuvem** — depende do componente assinador do portal; não medido, e não será:
   o A1 em arquivo resolve.
3. **Humano no laço** — uma pessoa loga por gov.br num navegador real e o RPA reusa o cookie até
   expirar. Semi-automático, e a sessão dura pouco. É o que está no ar ENQUANTO a conta pessoal
   tiver saldo.
4. **Convênio do Web Service** — o destino de sempre; dispensa o portal inteiro.

Até a virada: o RPA **lê** (saldo, listagem, reconciliação) e o pedido depende da sessão importada.

## 2.5 🟢 Fluxo real do pedido, medido PAGO ponta a ponta (2026-08-19)

**Smoke pago: R$ 7,62, 1 pedido.** Alvo JOAO PEDRO SCOZZAFAVE SALOMAO (`442.273.048-73`), SP,
finalidade "do imóvel". Login gov.br (o único que habilita pedir). Capturas em
`storage/app/arquivo-assets-20261015/historico-referencia/referencias/onr/pnb-2026-08-19/`.

### 🔴 `perfil_id` viaja no CABEÇALHO HTTP, não no corpo

Destilado do handoff da F2 (apagado em 2026-08-22). Custou uma sessão inteira para ser descoberto e
não aparece em nenhum outro lugar:

- `api()` manda `profile_id` como **header**. Sem ele: `422 {"message":"Profile not found in
  header"}`. Sem `authorization`: `401`. O corpo do saldo já estava correto o tempo todo — quem
  faltava era o cabeçalho.
- **O valor vem de `RPA_ONR_PERFIL_ID`** (`.env` + compose): é constante da CONTA, não da sessão.
  Descobrir pelo navegador ficou como plano B porque o app pendura em `/external-auth` (reCAPTCHA
  invisível) e às vezes nunca grava `currentProfile`.
- `cpf_usuario` vai no CORPO da listagem, lido do próprio JWT (`cpfDoToken`).
- Campos reais da listagem: `cpf_cnpj`, `gerou_ocorrencias` (**plural**), `valor_total`. Os nomes
  supostos devolviam `undefined` calado. Ela também devolve `pesquisa_slug`, que é a chave do
  resultado e o que a reconciliação precisa guardar.
- **Cache de sessão**: o token vale ~1 h e é reaproveitado; a página vai para
  `app.onr.org.br/robots.txt` (origem certa, sem SPA). Sem isso cada leitura refazia o handoff.

### O contrato da API (`api2.onr.org.br`) — é o que o adapter F2 vai chamar

**Gate de autenticação:** `verify_token` devolve `autenticacaoVia`. Com `EmailSenha` o botão "Novo
Pedido" nasce `disabled` e o backend não concede `incluir_pedido_pago`. Com `EGov` (gov.br) — ou
certificado — o pedido libera. Por isso o **laço humano** (sessão importada) é pré-requisito de
protocolar, e a sessão TEM de vir de um login forte.

**Grátis, antes de gastar:**

| Endpoint | Devolve |
|---|---|
| `POST /v1/pnb/creditos-ridigital/saldo` `{access_token}` | saldo pré-pago (`114.88` medido) |
| `POST /v1/pnb/pesquisa_previa/cnj/nome` `{documento_solicitante, documento_solicitado}` | **nome do pesquisado a partir do CPF** — preenche sozinho |
| `GET /v1/pnb/pesquisa_previa/estados/servicos/{plataforma}` | UFs + preço por UF |
| `GET /v1/pnb/pesquisa_previa/pesquisa/motivos/plataforma/2` | finalidades (ids) |
| `POST /v1/pnb/pesquisa_previa/protocolos/usuario` `{filtros}` | **listagem — a reconciliação da F3** |

**O pedido pago, em 3 chamadas (criar ≠ pagar):**

```
1. POST /v1/pnb/pesquisa_previa/pedido/pago
   {plataforma_id:2, protocolo_processo:"000000", finalidade_id, documento_pesquisado,
    nome_pesquisado, nome_pesquisado_digitado_manualmente:false,
    recibo:{recibo_para_terceiro:false, documento:<CPF do solicitante>, nome, celular:"", email:""},
    ufs:[{uf:"SP"}]}
   -> {result:{protocolo:"PB260800060888", protocolo_slug:"a885bf92-..."}}
   🔴 NÃO COBRA. Cria o pedido em "Aguardando pagamento", vencimento +5 dias.

2. POST /v1/pnb/pesquisa_previa/pesquisa/{slug}/pagamento/sipe  {url_de_retorno}
   -> abre o checkout SIPE.

3. PATCH /v1/sipe/payment/payment_method/{pagamento_id}   {payment_method: "Saldo"}
   -> {result:{status:"Efetivado", ...}}   🔴 AQUI DEBITA (114,88 -> 107,26, medido).
   Alternativas na tela: Pix, Cartão, Boleto. O RPA usa SALDO.
```

**De onde saiu o contrato do passo 3** (2026-08-19, sem gastar nada): o SIPE é um app separado
(`sipe.onr.org.br`) que **publica sourcemap**. O fonte de `src/pages/balance/BalancePaymentPage.vue`
mostra a chamada literal — `patchPaymentMethods({id, payment_method: PaymentMethods.BALANCE})`, com
`BALANCE = "Saldo"` — e o sucesso testado contra `Status.Efetivado`. A API do SIPE mora no MESMO
host da do PNB (`api2.onr.org.br`), então o mesmo cliente serve os dois.

Status do SIPE (`status.enum` deles): `Aguardando` · `Efetivado` · `Recusado` · `Vencido` ·
`Pagamento em aberto` · `Desconhecido`. **Só `Efetivado` é pagamento feito.**

**Finalidades — MEDIDAS, e não são 1/2/3** (`GET /v1/pnb/pesquisa_previa/pesquisa/motivos/plataforma/2`):

| `finalidade_id` do PNB | Descrição | Contrato oficial |
|---|---|---|
| 6 | crédito, solvência ou responsabilidade civil | `Finalidade: 1` |
| **7** | **o imóvel, sua titularidade ou limitações** | `Finalidade: 2` (a do smoke) |
| 8 | contratação ou interposição de ações judiciais | — (sem equivalente) |
| 9 | o solicitante É titular de direito real | `Finalidade: 3` |

🔴 Finalidade é declaração AO CARTÓRIO feita em nome do cliente. O `9` só sai com `Finalidade: 3`
explícito, e o `8` é inalcançável pelo contrato — o mapa é explícito justamente para não virar
destino de um `??` distraído.

🔴 **"Criar ≠ pagar" é a descoberta que a reconciliação (F3) precisa.** O `pedido/pago` deixa um
pedido "Aguardando pagamento" **sem debitar**. Um crash entre criar e pagar deixa esse pendente,
não um pago-órfão — a `protocolos/usuario` lista com esse status e o job de varredura resolve
(retomar o pagamento ou cancelar antes do vencimento). Precedente inverso do que o desenho supunha:
o risco não é pagar-sem-registro, é **criar-sem-pagar**.

**O resultado — assíncrono-RÁPIDO, não o lento das certidões:**

| t após pagar | status |
|---|---|
| +17 s | `Processando` |
| +39 s | `Processando` |
| **+62 s** | **`Respondido`** |

Resolve em **~1 minuto**. NÃO é o assíncrono de horas/dias da certidão de inteiro teor — não precisa
do `ExpedienteCartorio` nem do pedido represado. Precisa de um **poll curto** (15–20 s, ~1 min de
teto), que a fila Laravel→RPA já comporta.

**O payload do resultado — o que o RPA devolve ao Laravel:**

```
POST /v1/pnb/pesquisa_previa/pesquisa/{slug}/resultado
-> {result:{ protocolo, cpf_cnpj_pesquisado, nome_pesquisado, data_pesquisa, status_pesquisa,
     gerou_ocorrencia:true,
     itens:[{ uf:"SP",
              cartorio:"4º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP",
              matricula:"173267", cns:"113498",
              gerou_ocorrencias:true, acervo_incompleto:false, indisponivel:false }],
     quantidade_retries_executados, retries_pendentes, total_itens }}

GET  .../resultado/ocorrencias/uf/qtd  -> {result:{ufs:[{uf:"SP", ocorrencias:1}]}}
```

Documentos (menu Ações): **Relatório Impresso** (PDF) + **Recibo**. O RPA baixa os dois e os devolve
junto do JSON — o Laravel arquiva no `ComprovanteArquivador` (payload mais completo possível).

### Mapa para o DTO `ConsultaPesquisaPrevia_v4` (o adapter não muda nada acima)

| Campo PNB (`itens[]`) | Campo do DTO |
|---|---|
| `matricula` | `Matricula` — **o achado**, alimenta `bens_encontrados` |
| `cartorio` | `NomeCartorio` |
| `cns` | `IDCartorio` (o CNS é o identificador da serventia) |
| `gerou_ocorrencias` | `QtdeOcorrencias` (`true`→>0, `false`→0) |
| `acervo_incompleto` / `indisponivel` | cobertura — o que `UltimaAtualizacao` mediria no WS |
| `gerou_ocorrencia` (raiz) + `status_pesquisa` | os TRÊS ESTADOS: `Respondido`+ocorrência=SUCESSO · `Respondido`+sem=VAZIO · resto=FALHA |

🔴 **`acervo_incompleto`/`indisponivel` por cartório é a cobertura medida** — some com a promessa no
vazio. Um cartório `indisponivel:true` que devolve zero NÃO é "nada consta": é FALHA daquele cartório.

## 2.6 🔴 A conta PJ existe — e o runbook da virada (2026-09-12)

> 🔴 **Virada EMERGENCIAL em 2026-09-30, fora deste runbook — SÓ no lado InfoSimples.** A matrícula
> de Piraju/SP (emolumento R$ 23,08) foi recusada pelo `CaixaOnr` com a conta do Rigonati em
> R$ 20,46 derivados. A PJ entra por **e-mail + senha no `saec`** (sem certificado, sem cifra —
> `info-conta` `200`, R$ 100,00; ver `smokes.md` de 2026-09-30), então a virada foi só trocar
> `CONSULTAS_REGISTRADORES_LOGIN/SENHA` pelos da PJ; os antigos ficaram em `*_RIGONATI` no `.env`.
> Estado dividido **de propósito**, até o robô próprio de matrícula/certidão existir:
>
> | Caminho | Conta |
> |---|---|
> | `registradores_matricula` / `registradores_certidao` (InfoSimples) | **oficial (PJ)** |
> | `pesquisa_previa_bens` (`rpa-1`) | **Rigonati**, até o saldo dele não cobrir a próxima |
>
> 🔴 O `rpa-1` lê as mesmas chaves `CONSULTAS_REGISTRADORES_*` **só quando é recriado** — um
> `docker compose up -d` que recrie o `rpa-1` vira o robô para a PJ também (e derruba as sessões
> gov.br). ⚠️ O saldo derivado (`ridigital`) é UM só e passa a misturar as duas contas; o marco de
> R$ 100,00 é da PJ, e a pesquisa prévia debitada nele sai, de fato, da conta do Rigonati.
>
> **Atualização 13/10/2026:** o robô próprio já existe e usa a sessão da PJ no `rpa-onr`: pedido e
> conferência da matrícula desde 09/10, conferência do inteiro teor desde 10/10. O pedido do inteiro
> teor seguia pela InfoSimples até a F4. **Atualização19/10/2026:** pedido, conferência e PDF
> do inteiro teor agora próprios e ativos; piloto concluído e emissão liberada.

**São DUAS contas no RI Digital, e só uma está ligada.**

| Conta | Entra por | Protocola? | Saldo em 2026-09-12 |
|---|---|---|---|
| pessoal, de TERCEIRO (`CONSULTAS_REGISTRADORES_LOGIN`) | e-mail + senha (`saec`) | não — o backend não concede | **R$ 97,74** |
| PJ da OficialData | e-CNPJ A1 por mTLS (`corporativo`) | sim | **R$ 0,00** |

A PJ foi criada e autenticada em 2026-09-12 com o e-CNPJ que **já estava no servidor** — nada foi
comprado nem instalado para isso:

```
CN=F D D SERVICOS LTDA:63112970000107, OU=RFB e-CNPJ A1
emissor CN=Autoridade Certificadora SERPRORFBv5 (ICP-Brasil)
válido 24/08/2026 → 24/08/2027
/var/www/html/storage/app/private/certificados/sistema/fdd-63112970000107.pfx
```

É o mesmo certificado que o container do RPA já apresenta no gov.br e na JUCESP — conferido no banco
NSS de `oficialdata-rpa-1` no mesmo dia.

🔴 **A virada NÃO aconteceu, e a ordem importa.** A PJ está zerada: virar antes do depósito manda
todo pedido para a fila de crédito (`SaldoOnr::comporta()` recusa com saldo 0) e ainda deixa os
R$ 97,74 presos na conta velha. **Gasta-se o saldo da pessoal primeiro.**

### O que já está pronto, e desligado

Escrito em 2026-09-12, com a conta velha no ar — de propósito: escrever isto com o saldo já zerado
é a pior hora possível.

| Peça | Onde | Estado |
|---|---|---|
| Login por certificado no portal | `docker/rpa/src/onr/login.js` → `autenticarPorCertificado` | 🔴 **não funciona** (medido 2026-10-08): o portal usa Lacuna Web PKI (assinatura no navegador), não mTLS. Ver [pesquisa-previa-escala](pesquisa-previa-escala.md) |
| `AutoSelectCertificateForUrls` cobrindo `ridigital.org.br` e `onr.org.br` | `docker/rpa/Dockerfile` | pronto — **exige rebuild da imagem** |
| Identidade da conta em UM lugar | `docker/rpa/src/config.js` → `contaOnr()` | pronto (eram 5 cópias de `contaId(config.onr.login)`) |
| Saldo e cache por CONTA | `SaldoOnr::chaveCache()`, `SaldoProvedorService` | pronto |
| Credencial por certificado nas fontes `registradores/*` | `Concerns\CredencialRegistradores` | cert configurado vence, e-mail/senha nem é enviado |
| Certificado quebrado **para** em vez de trocar de conta | idem | corrigido em 2026-09-12 — caía calado na conta velha |

⚠️ **A conta PJ não tem senha, e assim fica** (decisão do Felipe, 2026-09-12). Não há queda para a
conta velha: certificado que falha deixa a fonte INDISPONÍVEL, sem cobrar. Fallback silencioso entre
duas contas é emolumento saindo do caixa errado, e ninguém perceberia até a fatura.

### Runbook — na ordem, e nenhum passo antes do anterior

1. **Depositar na PJ.** Enquanto o saldo dela for R$ 0, a virada só produz fila de crédito.
2. **Rebuild da imagem do RPA** (a política do Chrome é escrita na IMAGEM, não em `/app`):
   `docker compose build rpa` com **tag nova** no `docker-compose.yml` — reconstruir tag existente
   faz o histórico de imagens mentir sobre a ordem.
3. **`.env` do host — os quatro juntos**, nunca um só:

   ```
   RPA_ONR_MODO=certificado
   RPA_ONR_CONTA=pj-a1
   CONSULTAS_REGISTRADORES_TIPO_LOGIN=corporativo
   CONSULTAS_REGISTRADORES_CERT_CAMINHO=/var/www/segredos/ri-digital-ecnpj.pfx
   CONSULTAS_REGISTRADORES_CERT_SENHA=<a senha do .pfx>
   ```

   `RPA_ONR_CONTA` tem de ser **a mesma palavra** no app e no container: ela nomeia a reserva de
   saldo (`SaldoOnr::reservado`), a chave de cache do saldo lido e o jar de sessão. Divergiram, e a
   reserva de uma conta passa a proteger o saldo da outra.

   ✅ **O arquivo já está lá** — posto em 31/08, conferido em 2026-09-12: 9.400 bytes, legível por
   `www-data`, bind `:ro` em `app`/`worker`/`scheduler`. `/var/www/segredos/` e **não** `storage/`,
   que é volume nomeado: arquivo posto no host ali não aparece no container.
   ✅ O caminho aceita as **duas grafias** desde 2026-09-12 — absoluto, ou relativo ao disco `local`.
   Antes só o absoluto funcionava e a grafia errada caía calada na conta de e-mail+senha; hoje
   **para** (fonte INDISPONÍVEL, sem cobrar).
4. **Recriar os serviços** — `.env` é bind-mount de ARQUIVO e o inode troca no save:
   `docker compose up -d --force-recreate app worker scheduler rpa` (worker exige `--profile
   worker`). Sem isso o valor novo não chega em lugar nenhum.
5. **Conferir a porta antes de gastar**, na ordem que já existe em
   [`registradores-matric.md`](../infosimples/registradores-matric.md) §Certificado A1
   — não duplicar aqui:

   ```bash
   # grátis: o .pfx abre com a senha? é o CNPJ certo? está na validade?
   docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
     php artisan consulta:validar-certificado-ridigital
   # R$ 0,26, sem emolumento: a ORIGEM aceita a credencial?
   docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
     php artisan consulta:probe-registradores-conta --tipo-login=corporativo --force
   ```

   🔴 O passo grátis existe porque o `608` é **ambíguo e faturado**: senha errada, `.pfx` de outra
   empresa, certificado vencido e `tipo_login` trocado devolvem todos o mesmo código pago.

   🔴 **BLOQUEADO desde 2026-09-30 no lado InfoSimples.** O passo grátis passa (`.pfx` abre, CNPJ
   certo, válido até 24/08/2027), mas a chamada paga com certificado volta `604` não faturado,
   *"Não foi possível decriptar os parâmetros"*: `CredencialRegistradores` manda o `.pfx` em base64
   cru, e a InfoSimples exige a cifra própria dela, que não está na doc pública. É o mesmo muro de
   2026-08-28 (`docs/provedores/infosimples/README.md` §4.3). Virar as fontes `registradores/*` para
   o certificado, como está, deixa todas em `604`. Antes disso é preciso o esquema de cifra do painel
   ou a conta PJ por e-mail e senha — e esta **passou** em 2026-09-30: `info-conta` `200` no `saec`
   (sem `tipo_login`), saldo R$ 100,00 (ver `smokes.md` do mesmo dia). O lado RPA (certificado no Chrome, sem InfoSimples) não
   depende disto.
   Só então o lado RPA: `GET /saude` do container passa a devolver `credencial.modo = certificado` e
   `credencial.conta = cert-pj-a1`, e uma corrida de leitura (saldo) com
   `RPA_ONR_PERMITIR_PROTOCOLO=false` — olhando o comprovante `login-cert-resposta`.
6. **Registrar marco de saldo novo** em `/app/admin/provedores` assim que a sessão abrir. O marco
   vigente é da conta VELHA; derivar o saldo da PJ a partir dele é inventar dinheiro.
7. **Conta velha**: deixar as chaves `CONSULTAS_REGISTRADORES_LOGIN/SENHA` no `.env` até a
   reconciliação fechar (pedidos antigos ainda aparecem na listagem dela), e só então remover.

### O que ainda NÃO foi medido — e por que fica assim

- **`#SignInButton` nunca foi clicado.** Foi medido em `Acesso.aspx` em 2026-08-18 (existe, roda
  `signIn()` + postback) e o que vem DEPOIS do clique — redirect, tela intermediária de perfil,
  formato da sessão — é leitura de HTML, não medição. A primeira corrida real vai dizer.
- **O modal nativo de escolha de certificado é invisível ao puppeteer.** Se a política não casar
  (padrão de URL ou `CN` do emissor errado por uma letra), a página simplesmente não navega e o
  sintoma é idêntico a "portal fora do ar". Por isso `RPA_ONR_CERT_TIMEOUT_MS` e uma mensagem de
  erro que nomeia as três causas prováveis. A mesma armadilha custou uma sessão no SEFAZ-MG:
  [`../camada-consultas/sefaz-mg-cdt.md`](../../plataforma/camada-consultas/sefaz-mg-cdt.md) §7.
- **Se `tipo_login=corporativo` muda o `perfil_id`** do PNB (hoje em `RPA_ONR_PERFIL_ID`, constante
  da conta). Perfil errado devolve `422 "Profile not found in header"` em toda leitura — barato de
  descobrir, e o passo 5 pega.

## 3. Cobertura e limites da Pesquisa Prévia

Texto vigente na página em 2026-08-18, **corrigido pela medição de 2026-08-19**:

- **Cobertura: as 27 UFs**, 3.567 cartórios integrados, 85 indisponíveis no dia — medido no PNB
  (`GET /v1/pnb/pesquisa_previa/estados/servicos/2`, grátis) e gravado em
  `config('rpa.onr.cobertura_por_uf')`. A lista de 10 UFs acima é o texto ANTIGO da página, do
  produto anterior a 27/07/2026 (§2.4) — não usar.
- 🔴 **O pedido é por ESTADO, e não existe dimensão de município.** `IDEstado` é um por chamada, e a
  origem não publica lista de municípios do serviço: medido em 2026-08-19 na página pública de taxas
  (`ConsultaTaxas`), o serviço 6 (Pesquisa Prévia) troca o `ddlEstado` pelo `ddlEstadoPP` e **a
  cascata para no estado** — não há `ddlCidade`, ao contrário dos serviços 1 (certidão) e 3
  (visualização), que descem até o cartório. Consequência para a tela: a Busca de Bens declara a
  cobertura da prévia por UF e **diz** que município não é escolha, em vez de emprestar a lista de
  municípios dos outros dois serviços (`CoberturaOnr`), que é cobertura de OUTRO serviço.
- **Só registros a partir de 1º/01/1976** — antes é "transcrição", fora da busca.
- **Não é certidão**: é serviço de conferência.
- 🔴 **Não confirma titularidade.** Nas palavras do próprio ONR: "*não significa que essa pessoa seja
  o atual proprietário (…) podendo ser ele proprietário, ou apenas ex-proprietário, fiador,
  usufrutuário, locador, entre outros*". Bem extraído daqui nasce `INDICIO` / `INDETERMINADO` e só
  promove com a Qualificada ou com a matrícula — regra de `App\Support\Bem`.
- **Funil de 3 cobranças**: prévia → qualificada → matrícula. "Matrícula não informada" na prévia
  obriga a qualificada, que cobra de novo.

### 3.1 A PNB "nacional" não é esta

`ri.serp.registros.org.br` (manual do usuário v2.0, 25/03/2026) é de fato nacional, mas é o módulo
**Serp-Jud**. O catálogo de serviços do próprio app declara:

```
subtitle: "Localize bens imóveis por CPF ou CNPJ em território estadual ou nacional"
url: "/pnb"
badgeTitle: "Poder Judiciário e Órgãos Públicos"
```

Mesmo carimbo em `busca-garantias` (atos registrais patrimoniais do RTD, que cobriria alienação
fiduciária de bem móvel). Fechado para empresa privada. O login do Serp-Jud pede órgão/tribunal,
departamento e perfil de convênio.

## 4. RPA × Web Service — o que se perde

| Dimensão | RPA sobre o portal | Web Service |
|---|---|---|
| Preço da consulta | raspar do HTML e inferir | `VlPesquisa` + `VlTaxaAdmin` + `VlTaxaISS` + `VlTotal` |
| Erro × nada consta | **mesma tela** | `Codigoerro` + `QtdeOcorrencias = -1` |
| Cobertura por cartório | inexistente | `UltimaAtualizacao` |
| Estabilidade do contrato | `__VIEWSTATE`, quebra sem aviso nem changelog | versionado (`_v2`, `_v3`, `_v4`) |
| Concorrência | sessão ASPX única | token de uso único, 5 por chamada, 8 h |
| Custo do emolumento | **idêntico** | **idêntico** |

O item que mais custa é o segundo: no HTML, "não encontrou" e "quebrou no meio" são a mesma tela.

## 5. Termos de uso — leitura de 2026-08-18

`ridigital.org.br/Auth/frmTermosAcessoUnico.aspx`:

- **Seção XV — "Validar Certidão"**: "*É vedada a utilização de mecanismos automatizados, robôs ou
  qualquer forma de coleta massiva de dados por meio deste serviço.*" — a vedação existe e é
  **escopada nesse serviço**, não no portal.
- **Seção XIII — PGV-CNM**: proíbe uso comercial, revenda ou exploração econômica **do relatório de
  validação do CNM**.
- **Seção XIV — Mapa**: proíbe "*revender, sublicenciar, alugar, ceder, disponibilizar a terceiros,
  ou oferecer **a Plataforma** como parte de soluções de terceiros sem autorização expressa*".
- **Seção I**: distingue cadastro de pessoa física e jurídica.

Não há vedação geral a acesso automatizado, e a §XIV fala em revender **a Plataforma**, não o
resultado de uma pesquisa paga. Ainda assim:

⚠️ **Risco residual real.** O ONR *oferece* um canal de automação (o Web Service). Operar por fora
dele, se gerar atrito, custa **suspensão da conta** — e nesse caso o produto para inteiro, não
degrada. É o argumento mais forte para manter a negociação do convênio viva em paralelo à F1.

Finalidade declarada continua sendo o código **2** — investigação jurídica sobre o imóvel e sua
titularidade (`registradores.finalidade_padrao`). Não é preferência técnica: é declaração ao
cartório.

## 6. Concorrência — ninguém tem API

Levantado em 2026-08-18:

| Player | O que vende | API? |
|---|---|---|
| Cartório Fácil | pesquisa prévia por **R$ 99,90**, declarado "despachante digital", relatório sem fé pública | não |
| CredLocaliza · Credjur · SeguroCred | busca de bens + veículos por CPF, portal para advogado | nenhuma documentação pública |
| InfoSimples | 810 slugs | **zero** — `grep -i pesquisa` no catálogo não retorna nada; `registradores/` tem só `matric/*`, `certid/*`, `info-conta` |
| Direct Data | 146 endpoints | os de imóvel pedem `CIB`, não o dono |

Todos revendem **na mão, pela tela**. O convênio de Web Service é exatamente o que ninguém tem — e é
a razão de manter a negociação aberta mesmo construindo o RPA.

R$ 99,90 é também a referência de preço de varejo para a §"Decisões em aberto" do
[`README.md`](../../plataforma/rpa/README.md).

## 7. Como refazer as medições (R$ 0)

```bash
# Web Service: contratos vivos
curl -sI https://ws.onr.org.br/pesquisaprevia.asmx?wsdl
curl -s  https://ridigital.org.br/downloads/Especificacao_wssaec_dev.pdf -o /tmp/ws.pdf && pdftotext /tmp/ws.pdf -

# Portal: stack, captcha e cobertura declarada
curl -s "https://ridigital.org.br/PO/DefaultPO.aspx?from=menu" | grep -oE 'recaptcha|__VIEWSTATE|data-sitekey="[^"]*"'

# PNB é Serp-Jud: o badge está no bundle do próprio app
curl -s https://serp.registros.org.br/assets/index-*.js | grep -o 'url:"/pnb"[^}]*badgeTitle:"[^"]*"'
```

```bash
# Cobertura da PRÉVIA por UF (cartórios integrados, indisponíveis e valor) — leitura do PNB, grátis
docker exec oficialdata-app-1 sh -c "curl -s -X POST -H 'Authorization: Bearer $RPA_TOKEN' http://rpa:3000/onr/pnb/cobertura"

# Endpoint do PNB qualquer, só leitura (GET, prefixo /v1/pnb/) — é a ferramenta de sondagem
docker exec oficialdata-app-1 sh -c "curl -s -X POST -H 'Authorization: Bearer $RPA_TOKEN' -H 'Content-Type: application/json' \
  -d '{\"caminho\":\"/v1/pnb/pesquisa_previa/estados/servicos/2\"}' http://rpa:3000/onr/pnb/leitura"

# Municípios cobertos por serviço (matrícula × certidão) e o rol NOMINAL de cartórios
docker exec -u www-data oficialdata-app-1 php artisan onr:medir-cobertura
docker exec -u www-data oficialdata-app-1 php artisan onr:medir-cartorios --uf=AP
# Emolumento de visualização e inteiro teor em cada município → piso do "a partir de" (~2 s/município)
docker exec -u www-data oficialdata-app-1 php artisan onr:medir-emolumentos --uf=MS
```

⚠️ Caminho inexistente no PNB responde **401**, igual a token recusado — sondar às cegas devolve
sempre a mesma coisa. Foi assim que quatro palpites de rol de cartórios morreram em 2026-08-19; a
única prova de que a sessão está viva é um endpoint conhecido responder na mesma corrida.

Artefatos binários (a especificação do Web Service e o manual da PNB) ficam em
`/var/www/html/storage/app/arquivo-assets-20261015/historico-referencia/referencias/onr/` — `docs/` é 100 % markdown por convenção.

## 8. Log

- **2026-10-08 (inteiro teor em emissão, lote 888)** — três leituras erradas da tela corrigidas:
  o contador grande mirava a próxima conferência automática ("29m") e a cliente leu como prazo
  (agora mira o prazo do cartório/fechamento; a conferência fica só na trilha); o card em
  `EM_EMISSAO` nascia fechado (abre quando há painel de acompanhamento); o histórico dizia
  "Finalizado · Concluída às" (agora "Em emissão · Aguardando a origem · Previsão"). Testes em
  `AcompanhamentoPedidoTest`.
- **2026-09-29 (bloqueio com botão do suporte)** — a cotação bloqueada devolve também `aviso`
  (`CaixaOnr::aviso()`: título, texto, `acao_label`, `acao_url` do WhatsApp do suporte com a
  conversa já contextualizada). A tela desenha caixa vermelha com o botão "Falar com o suporte" na
  linha do imóvel e no motivo embaixo do Consultar/Executar, em vez da frase corrida. `error` e
  `CaixaOnr::MENSAGEM` seguem iguais (gate do `/executar` e fallback).
- **2026-09-25 (venda recusada sem caixa)** — `CaixaOnr`: quando o saldo DERIVADO do `ridigital`
  (marco − ledger) fica abaixo do emolumento cotado, matrícula, certidão de inteiro teor e pesquisa
  prévia recusam a venda (`FonteVendaBloqueada`) e a cotação da tela (`preco-cartorio`) devolve
  `bloqueado: true`, que trava o botão Executar. O cliente lê só *"problema com o Operador Nacional
  do Registro Eletrônico de Imóveis (ONR). Entre em contato com o suporte"* — decisão do Felipe: o
  motivo interno (caixa) não vai para ele. O operador descobre pelo `Log::warning` e pelo alerta de
  saldo baixo. Saldo desconhecido (sem marco) não bloqueia; a fila de crédito segue por baixo. ⚠️ O
  gate só é tão bom quanto o derivado: **registrar marco a cada depósito** em `/app/admin/provedores`,
  senão o depósito não destrava a venda.
- **2026-09-25 (emolumento da pesquisa prévia no ledger)** — `PesquisaPreviaService::pagar()` não
  gravava o emolumento em `provedor_custos` (só a matrícula gravava, pelo `CertidaoPedidoService`).
  Os pedidos #12/#13 (R$ 16,90 + R$ 7,62) saíram do portal sem linha, e o marco conferido de
  2026-09-25 (R$ 51,30) deu divergência de **−R$ 24,52 exatos**. Agora grava no débito: `valor_pago`
  no sucesso, e a queda de saldo quando o portal erra mas debita (`DIVERGENTE`). **Com o lote**:
  `pesquisa_previa_pedidos.consulta_lote_id` (coluna nova, `ALTER` aplicado em produção no mesmo
  dia), preenchida pelo `RpaOnrProvider` a partir do contexto do ledger — sem ela o custo sumia da
  Trilha de consultas, que soma por lote. Os pedidos #12/#13 foram religados aos lotes #630/#654 e
  ganharam a linha retroativa (datada no `pago_em`, antes do marco #7, sem mexer no derivado).
  No mesmo dia: `ReconciliacaoMatriculaOnr` e `RiDigitalExecutor` passaram a receber a
  `ConsultaProvider` (observada) em vez da `InfoSimplesProvider` crua — `matric/lista`, `info-conta`
  e o pedido represado não gravavam custo nenhum; e a conferência da etapa 2 (`CertidaoPedidoService::
  verificar`) passou a marcar o lote no ledger.
- **2026-09-25 (emolumentos, os 3.369 municípios)** — `onr:medir-emolumentos` (R$ 0, tabela pública
  de taxas, 1º RI de cada município, 3 fatias paralelas em ~45 min) → `dados/emolumentos-onr.php`,
  de onde sai o "a partir de" de `registradores_matricula`/`registradores_certidao` (`EmolumentosOnr::piso`).
  Motivo: o piso anterior era praça escolhida (BH na visualização, Taquaritinga na certidão), e o
  da certidão ficava ACIMA do preço real em MS e SC. Emolumento (sem margem), mín–máx por UF —
  visualização / inteiro teor: MG 9,45–9,92 / 41,08–43,13 · AC 9,60–10,08 / — · RR 10,29–10,80 / — ·
  CE 12,22–12,83 / — · RO 12,45 / 41,14 · DF 12,90 / 44,28 · PR 15,40–16,02 / 59,28–83,39 ·
  SC 16,91–17,60 / **33,82**–35,20 · TO 16,93–17,78 / 59,01–61,96 · PE 18,02–18,92 / 60,08–63,08 ·
  SP 22,95–23,86 / 76,52–79,58 · ES 24,40–25,39 / 92,36–96,06 · SE 24,43–25,45 / 76,42–79,60 ·
  MT 24,98–26,23 / 74,95–78,70 · RS 27,40–28,77 / 81,00–85,05 · PI 31,50–33,08 / 51,98–54,58 ·
  PA 33,05–34,70 / 64,75–67,99 · MA 33,96–35,66 / — · GO 38,44–40,36 / 135,29–142,05 ·
  BA 39,58–40,54 / 118,78–121,65 · AL 43,56–45,74 / 112,30–117,92 · AM 49,48–51,95 / 142,44–149,56 ·
  RJ 50,37–52,88 / 186,88–196,06 · RN 51,16–53,72 / 142,70–149,84 · MS 21,11–21,92 / 55,52–57,57 ·
  AP 36,60 / 91,47 · PB 71,59–75,17 / 173,80–182,49. **Dentro da UF a variação é pequena** (ISS
  municipal, ≤ 5%), exceto PR na certidão (59–83). "—" = a tabela diz `CÁLCULO CARTÓRIO *`, sem
  preço publicado: a certidão não é cotável ali, e `aplicavelPara()` já a recusava.
- **2026-09-12 (o portal sumiu por 3 h, e a corrida do dia foi desperdiçada)** — Das **05:00 às
  08:00 de São Paulo** o `ridigital.org.br` ficou inalcançável do contêiner: quatro rotas seguidas
  (`sessao/manter` às 08:01, 09:01, 10:01 UTC e `onr/canario` às 10:20 UTC) morreram em
  `Navigation timeout of 45000 ms exceeded`, nenhuma chegando a LER a página. **Não era forma, não
  era o nosso IP.** Provas: às 13:00 UTC o mesmo `sessao/manter` gravou sessão em 3,8 s; `curl` do
  host e `fetch` de dentro do `oficialdata-rpa-1` devolveram `200` em ~200 ms (egresso `direto`,
  sem proxy); e o canário rodado à mão fechou **11 de 11 checagens verdes** com seletores
  `2026-09-01.1`. Não é janela diária de manutenção: a mesma faixa em 09-10 e 09-11 respondeu em
  2,0–2,2 s. Precedente idêntico em **2026-09-06** (`TIMEOUT` às 10:20 e 11:17 UTC).
  **Custo do episódio: R$ 0** — `consulta_resultados` na janela tem **0 linhas**, nenhum cliente
  bateu na fonte parada, nada a estornar. O disjuntor abriu por 15 min (`falhas_seguidas: 2`) e
  reabriu sozinho, como projetado.
  🔴 **O defeito real não foi a queda, foi o tiro único.** A corrida diária das 07:20 caiu dentro
  da janela e a forma ficou 24 h sem vigilância — se o layout tivesse mudado no mesmo dia, quem
  descobriria era o cliente. Corrigido: `RpaCanarioCommand::formaAferidaHoje()` só marca o dia como
  aferido quando houve **veredito sobre a forma** (sucesso, `CODIGOS_LAYOUT` ou `CAPTCHA_VISIVEL`);
  `TIMEOUT`/`RPA_INALCANCAVEL`/indisponibilidade de origem não aferem nada. Três repescagens
  (09:20/11:20/13:20) carregam `->skip()` nesse marcador — **zero corridas extras no dia normal**,
  e nada de virar cadência de 10 min como a CNDT (o argumento contra segue de pé: ASPX muda em
  deploy do ONR, não em minutos). Testes: `tests/Feature/Rpa/CanarioRetryDiarioTest.php` (11).
- **2026-09-12 (a conta PJ existe)** — Conta corporativa criada no RI Digital e autenticada com o
  e-CNPJ `F D D SERVICOS LTDA:63112970000107` — o MESMO `.pfx` que já servia gov.br e JUCESP, já
  dentro do banco NSS do container (conferido no dia; emissor `CN=Autoridade Certificadora
  SERPRORFBv5`, válido até 24/08/2027). Nada comprado, nada instalado. **Não virou**: a PJ está com
  R$ 0 e a pessoal ainda tem R$ 97,74 — gasta-se aquele primeiro. Entrou, desligado por env: login
  por certificado (`autenticarPorCertificado`), os hosts do ONR na política do Chrome, identidade da
  conta em um lugar só (`contaOnr()`, eram 5 cópias) e saldo/cache por CONTA — a chave seca
  `rpa:onr:saldo` deixava 60 s do saldo da conta velha respondendo por uma sessão da nova, tempo de
  sobra para o gate liberar um pedido pago contra dinheiro que não existe. Runbook: §2.6.
- **2026-08-19 (rol de cartórios)** — O PNB **não publica** quais serventias respondem pela prévia:
  quatro caminhos plausíveis (`cartorios/estados/SP`, `estados/SP/cartorios`, `cartorios/SP`,
  `cartorios/servicos/2/estados/SP`) voltaram 401 com o endpoint conhecido respondendo normal na
  mesma corrida. O que a origem expõe é a cascata pública nos serviços 1 e 3, que desce até
  `ddlCartorio` por município — daí saiu `onr:medir-cartorios` (~3,4 mil requisições, R$ 0, uma por
  município reaproveitando o `__VIEWSTATE` da anterior) e o snapshot `dados/cartorios-onr.php` —
  varredura completa no mesmo dia: **27 UFs · 3.369 municípios · 3.673 cartórios**.
  Nome vem como `01º RI - MACAPÁ - AP`: ordinal + município, **sem o nome da comarca**. Rota nova de
  sondagem no container: `POST /onr/pnb/leitura` (GET-only, prefixo `/v1/pnb/`).
- **2026-08-19 (cobertura na tela)** — Medido, R$ 0, na página pública de taxas: no serviço 6
  (Pesquisa Prévia) a cascata para no `ddlEstadoPP`, sem `ddlCidade` — **a origem não expõe
  município para este serviço**. `/app/bens` passou a abrir o painel "Onde a busca prévia procura"
  (27 UFs, cartórios integrados, indisponíveis e emolumento por UF, de
  `config('rpa.onr.cobertura_por_uf')`), com o aviso de que município não é escolha. A data da
  medição saiu do código e virou `config('rpa.onr.cobertura_medida_em')`. §3 corrigido: a lista de
  10 UFs era do produto morto.
- **2026-08-18 (o produto mudou)** — Descoberto que a Pesquisa Prévia migrou em 27/07/2026 para
  `app.onr.org.br` (SPA + API JSON em `api2.onr.org.br`), virou nacional e se chama "Pesquisa
  Nacional de Bens". Saldo da conta: R$ 114,88; zero pedidos. **Ler funciona com e-mail+senha;
  protocolar exige login forte.** gov.br testado e fechado: hCaptcha escalou para desafio visível na
  etapa do CPF, sem senha enviada. Nada gasto. Ver §2.4.
- **2026-08-18 (login provado)** — Primeira sessão real aberta, **sem reCAPTCHA e sem pedido**
  (§2.3). Achado no caminho: `LoginGeral.aspx`/`DefaultPO.aspx` não são a tela de login — o painel
  de e-mail+senha lá é `d-none` e os atributos DIVERGEM da tela real (`maxlength` da senha 10 × 30).
  Login é `Acesso.aspx`. Seletores refeitos (`2026-08-18.3`), marcador positivo `#lblNomeUsuario`
  medido, canário movido para contexto anônimo.
- **2026-08-18 (correção, mesmo dia)** — A conclusão sobre o `maxlength` estava errada e foi refeita
  em §2.2.1: o atributo restringe digitação, não atribuição. Nenhuma credencial havia sido enviada
  ao portal até então.
- **2026-08-18 (F1)** — Formulário de acesso medido campo a campo (§2.2) e transcrito para
  `docker/rpa/seletores.json`, incluindo `#txtSenha` com `maxlength="10"`. Canário no ar validando
  12 aspectos da forma desta página, R$ 0 por corrida.
- **2026-08-18 (fim do dia)** — Ligação sem resultado; convênio fora do caminho crítico. Certificado
  A1 descartado como pré-requisito: reCAPTCHA nasce oculto e as credenciais de e-mail+senha já estão
  no `.env`.
- **2026-08-18** — Levantamento inicial completo, R$ 0. Web Service oficial localizado (produção no
  ar), gate de convênio identificado, portal inspecionado (ASPX + reCAPTCHA condicional), termos
  lidos por seção, PNB/Serp-Jud descartado por badge, concorrência mapeada. Decisão: construir o RPA
  como ponte, mantendo a negociação do convênio em paralelo.
