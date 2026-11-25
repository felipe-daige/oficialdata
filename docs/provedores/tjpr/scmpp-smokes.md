---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, tjpr, smokes]
---

# Evidência operacional — SCMPP

Ledger append-only. Nenhuma consulta autenticada executada.

- 2026-09-20 — GET do WSDL do 1º grau: HTTP 200, 37.630 bytes; confirmou campos e namespaces. Leitura sem autenticação ou CAPTCHA pago. Formulário público acessível com reCAPTCHA Enterprise e ação assinada. **Não comprova entrega de processos.**

## 2026-09-20 — SOAP público recusado, reprodução independente

UA `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36`, SOAP 1.1 `consultarProcesso`, número público de exemplo do manual `00155884420108160012`; endpoints `projudiIntercomunicacaoWebService222` e `projudiIntercomunicacaoWebService2G222`. Nos dois graus:

| Credenciais | HTTP/bytes | sucesso | mensagem literal |
|---|---|---|---|
| Elementos ausentes | 200/494 | false | Usuário web service ou login não informado. |
| Elementos vazios | 200/494 | false | Usuário web service ou login não informado. |
| Valores inventados de teste | 200/474 | false | Usuário não encontrado. |

Confirma o relato recebido de Claude. Sem credenciais reais, dados processuais ou custo. A Resolução 532-OE §5º dispensa cadastro/login/senha, mas **estes dois endpoints recusaram acesso anônimo**. Isso não demonstra inexistência universal de outro endpoint. Os oito caminhos 404 citados por Claude não foram repetidos nesta sessão. Evidência temporária `/tmp/recheck-pr*.html` e `/tmp/recheck-sul-results.json`. Gates mantidos desligados.

## 2026-09-21 — Reconferência: acesso anônimo (§5º) continua NÃO implementado

`consultarProcesso` (SOAP 1.1) no `projudiIntercomunicacaoWebService222`, número público do manual
`00155884420108160012`, **sem credenciais**, do IP de produção. SOAPAction correto é
`http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/consultarProcesso` (com SOAPAction ausente ou
`""` o servidor aceita igual; com o nome curto dá `500 does not match an operation`).

- HTTP 200, 494B, `<sucesso>false</sucesso>`, `<mensagem>Usuário web service ou login não informado.</mensagem>`

Mesmo resultado de 2026-09-20. A Resolução 532-OE §5º segue descumprida no endpoint. Sem credencial,
sem dado processual, R$ 0. Gates permanecem OFF. **Desbloqueio depende de ação externa** (e-mail à
SETI cobrando o §5º, ou obtenção do credenciamento legado `idConsultante`/`codigo`) — não há o que
construir no código até lá.

## 2026-09-21 — Consulta PÚBLICA do Projudi TEM descoberta por CPF/CNPJ (contrato medido, R$ 0)

O SCMPP é CNJ-only, mas a consulta pública web (`consulta.tjpr.jus.br/projudi_consulta/`) **busca por
CPF/CNPJ** — é o caminho que vende. Contrato medido do IP de produção, só GET, sem captcha pago:

- Entrada: home é frameset; o frame `mainFrame` é
  `/projudi_consulta/processo/consultaPublica.do;jsessionid=<SID>?_tj=<TOKEN_ENTRADA>`. O `jsessionid`
  vem **reescrito na URL** (Projudi); o `_tj` de entrada é estável (`8a6c53f8...16d3a6b758b3d398283`).
- Form `processoBuscaForm` → `POST /projudi_consulta/processo/consultaPublica.do?actionType=pesquisar`.
  No submit o JS reescreve o action com um `_tj` NOVO por página (ex.: `8a6c53f8...43293bdc`).
- Campos de busca: **`cpfCnpj`**, `nomeParte`, `numeroProcesso`+`flagNumeroUnico`, `oab`/`oabUF`/
  `oabComplemento`/`nomeAdvogado`, `codComarca`/`codVara`/`tipoCompetencia`/`turma`,
  `opcaoConsultaPublica` (radio). Paginação: `processoPageNumber`, `processoPageSize=20`,
  `processoSortColumn=p.numeroUnico`, `processoSortOrder=asc`.
- 🟢 O próprio form declara: *"Consultas por 'Número do Processo', 'CPF' ou 'CNPJ' NÃO exigem
  complementação de Comarca, Juízo, Tipo de Competência e Órgão Julgador"* — logo busca por documento
  é de primeira classe e dispensa filtros.
- 🔴 **reCAPTCHA Enterprise:** `enterprise.js?render=6Lel5ngsAAAAAGd7_7JAws7FlFzamPK7-2kS8b8V`,
  botão `g-recaptcha` `data-sitekey="6Lel5ngsAAAAAGd7_7JAws7FlFzamPK7-2kS8b8V"`
  `data-action="actre_consulta_publica"` `data-callback="onSubmit"`. Token vai no POST como
  `g-recaptcha-response`. (Há um 2º sitekey `6LcPUCoU...` COMENTADO — ignorar.)
- Keycloak `sso.tjpr.jus.br` (realm `production`, client `projudi-ui`) é para login de advogado —
  a consulta pública **não** exige login, só o reCAPTCHA.

**Viável e vale a pena** (ao contrário do SCMPP CNJ-only). Próximo passo: provar que um token do
CapSolver (task reCAPTCHA Enterprise, esse sitekey+action) é ACEITO no POST — 1 smoke pago de
captcha, saída salva. Só então construir provider+fonte no padrão da família.

## 2026-09-21 — 🟢 PROVADO: consulta pública por CPF/CNPJ passa o reCAPTCHA por saída RESIDENCIAL

Smoke pago (CapSolver + IPRoyal). Alvo público: CNPJ da Copel `76483817000120`, 1º grau.

**O que reprovava:** o reCAPTCHA é **Enterprise SCORE-based** (`enterprise.js?render=`, botão
`g-recaptcha` invisível, `data-action="actre_consulta_publica"`). Do IP de **datacenter** (proxyless),
TODO token — v3, v3-enterprise, v2-enterprise-invisível — voltou `"Verificação do Captcha inválida"`.
Não é tipo de token nem ação: é o **score** que o `createAssessment` do TJPR atribui à origem. Mesma
classe de muro do gov.br (§3.3 de `certidoes-govbr-eproc.md`), mas em `.jus.br`.

**O que passou:** CapSolver `ReCaptchaV2EnterpriseTask` (`isInvisible`, `pageAction=actre_consulta_publica`)
**resolvido por proxy residencial IPRoyal**, com o form GET e o POST na **mesma sessão pegajosa**
residencial. Resultado: `POST 200, 90.016 bytes, 20 processos` na página 1 (`processoPageSize=20`),
números reais `0000001-26.2011.8.16.0083` etc. `.8.16.` = TJPR.

**Recipe da fonte (a construir):**
- Transporte HTTP, **via_proxy_residencial obrigatório** (sem ela é 100% `Captcha inválida` — a fonte
  não fica `pronta()` sem o residencial, padrão do `-cp` do TJRJ).
- Fluxo: GET home (frameset) → extrai frame `consultaPublica.do;jsessionid=…?_tj=<entrada>` → GET frame
  → extrai `_tj` de submit do `onSubmit` → CapSolver v2-enterprise-invisível **por residencial** →
  POST no `_tj` URL (NÃO `actionType=pesquisar`) com `cpfCnpj` + `g-recaptcha-response` + campos.
- `opcaoConsultaPublica`: `1`=1º grau, `2`=2º grau. Busca por `cpfCnpj`, `nomeParte` ou
  `numeroProcesso`+`flagNumeroUnico`. Paginação `processoPageNumber`/`processoPageSize`.
- Custo: 1 token CapSolver + GB residencial por consulta → `custoCreditos()` reflete captcha.
- CNJ `8.16`. Saída bruta salva em `/tmp/projudi_res_proxy.html` (container) durante o smoke.

**Muda o veredito da frente:** ao contrário do SCMPP (CNJ-only, credenciado), a consulta pública
**descobre por CPF/CNPJ nos dois graus** e é o caminho que vende. Frente REABERTA (era `congelado`
o eproc/TJRS; este é o Projudi público do TJPR).

## 2026-09-21 (noite) — navegador honesto NÃO resolve o Projudi; o muro é reputação de IP

Depois que o score caiu a ~0/12 sob volume (residencial + CapSolver), testei se a receita do
navegador HONESTO do CND Federal (Chrome real headful no rpa-1, `spawn`+`connect`, zero stealth)
resolveria o reCAPTCHA do Projudi sem solver:

| Egresso | Método | Desfecho |
|---|---|---|
| Datacenter (rpa-1) | Chrome honesto headful, clica Pesquisar | **DESAFIO_VISIVEL** (score baixo → puzzle) |
| Residencial (IPRoyal) | Chrome honesto headful + `page.authenticate` | **CAPTCHA_INVALIDA** (token emitido, score reprova) |
| Residencial | CapSolver `ReCaptchaV2EnterpriseTask` | **CAPTCHA_INVALIDA** (0/12 hoje; 2/3 de manhã) |

🔴 **Conclusão:** ao contrário do hCaptcha da Receita (onde o navegador honesto passa 8/10), no
reCAPTCHA Enterprise do Projudi **o navegador honesto NÃO adiciona nada** — quem manda é a
**reputação do IP**. O residencial ajudou de manhã (2/3) e queimou ao longo do dia. Portar a RPA de
navegador honesto **não vale** para esta fonte (medido, não suposto).

**Caminho real de confiabilidade:** IP de **maior reputação** — proxy **móvel/4G** (o lever que o
CapSolver/navegador não superam por conta própria) — ou **cooldown** do residencial (o score deve
recuperar em horas) + rate-limit dos solves. Gate segue OFF até um desses provar ≥8/10.

## 2026-09-21 (noite) — TJPR Projudi NO AR sob governo do canário (religa sozinho)

Decidido não perseguir mobile (mede 2/3 igual ao residencial BR; o teto de ~1/3 é o solve do
CapSolver, não o IP) nem navegador honesto (medido, não ajuda). Solução de confiabilidade:
**os 3 retries do job (~96%) + auto-gate pelo canário.**

- `consulta:canario-projudi` (agendado **a cada 6h** e **só sonda quando a fonte está down** — economia de IP; no ar, o tráfego real + breaker cuidam): busca real num
  alvo com acervo (Copel), até `consultas.canario_projudi.tentativas` (2) — espelha o auto-retry.
  ≥1 sucesso → `FonteSaudeService::reabrirSeDerrubadaPeloCanario` (**religa**); 0/2 →
  `marcarFormaQuebrada` (**tira da venda**). Só reabre o que o canário derrubou; manutenção manual vence.
- Egresso: **residencial BR** (`ProxyResidencial`, `country-br`) — o **mobile 1GB do IPRoyal NÃO é
  usado** por produção nem pelo canário (foi só teste manual; ~10MB gastos medindo).
- Pré-requisito descoberto: a fonte precisa de linha em `integracao_status` (senão o breaker é no-op).
  Criadas para os dois graus (derivam de `advocacia.grupos` → o `IntegracaoStatusSeeder` as cobre).
- Gate ligado (`PROJUDI_TJPR_1G/2G_HABILITADO=true`, nas 2 listas de venda), mas a disponibilidade
  DIÁRIA é do canário. Ligado com hold-down; **na 1ª corrida o pool estava saudável (procs=17) e o
  canário religou** — o 0/12 de mais cedo era burn transitório, já recuperado.

**Custo do canário:** ≤2 solves/hora (~R$1/dia) enquanto vigia; para de gastar nada extra quando
saudável (1ª tentativa passa). Conferência formal (fidelidade campo a campo, CPF) ainda recomendada.

## 2026-09-24 — Expansão paga: página N por busca nova (Copel, 1º grau)

`projudi:smoke 76483817000120 --pagina=N` (opção nova), residencial BR, 1 solve por chamada:

| Página | Status | Tempo | Processos | Observação |
|---|---|---|---|---|
| 2 | sucesso | 16,3 s | 20 | 1ª linha `0000006-48.2018` (a página 1 vai até `0000004`) |
| 3 | retry | 22,3 s | 0 | "Captcha inválida" (score) — solve pago, nada entregue |
| 5 | sucesso | 14,1 s | 20 | `pagina=5/1524`, total 30.466 |

- **A origem respeita `processoPageNumber` numa busca NOVA com captcha.** O `onSubmit` do botão
  força a página 1, mas isso é só o JavaScript do navegador: o servidor atende a página pedida.
  Reaproveitar a sessão (links do `#navigator`, que pulam o captcha) fica como economia, não como
  pré-requisito.
- ~15 s por página → 8 páginas por execução do `ExpandirPaginasJob` ≈ 2 min, dentro do `--timeout=600`.
- 🔴 **A recusa por score cai numa página só e não tem nova tentativa:** o job conta a página como
  falha e estorna no fim. Na consulta principal os 3 retries do job cobrem isso (~96%); na expansão,
  cerca de 1 página em 3 volta sem processos.
- Parser corrigido ao vivo: 20 processos por página (antes eram 17, porque as linhas
  `<em class="attention">` eram descartadas).

Custo: 4 solves (R$ 0,12) + tráfego residencial. Sem cobrança de saldo, sem persistência.

## 2026-09-24 (tarde) — Página N pela sessão da busca (POST do `#navigator`, sem captcha)

Sonda de rascunho (1 busca com captcha + POSTs no `_tj` dos links do navegador, mesma sessão e IP):

| Página | Caminho | Tempo | Processos | 1º processo |
|---|---|---|---|---|
| 1 | busca completa | 19,1 s | 20 | — |
| 2 | navegador, `/projudi_consulta/projudi_consulta/…` | 5,0 s | 20 | `0000006-48.2018` (= busca nova) |
| 3 | navegador, prefixo simples | 4,7 s | 20 | `0000009-07.1989` |
| 4 | navegador, depois de 70 s parado | 4,2 s | 20 | `0000012-19.2014` |

- Os links do `#navigator` usam `form.submit()`, que pula o `onSubmit` e o reCAPTCHA. Sem token, a origem atende.
- O prefixo duplicado dos links funciona, e o prefixo simples também.
- Uma sonda anterior perdeu o captcha (score): R$ 0,03 sem entrega.

Implementado em `ProjudiPublicoProvider` e conferido pelo `projudi:smoke`: página 1 recusada (score,
sem sessão), página 2 pela busca completa (R$ 0,03, 21,4 s, guardou a sessão) e página 3 pela
sessão (**R$ 0, 4,8 s**).

Custo desta rodada: 5 solves (R$ 0,15) + tráfego residencial. Sem cobrança de saldo, sem persistência.

## 2026-11-01 — revisão documental para o kit CNPJ, sem nova chamada

O [contrato](scmpp.md) registra o smoke Copel de 21/09/2026: primeiro grau 17 linhas de
30.467 e segundo grau 17 de 13.826, com `parte_consultada` resolvida. O parser de linhas foi
corrigido posteriormente para 20 por página (registro de 24/09 abaixo); os números históricos
não representam totais atuais. Classes dos dois graus, `FonteSemMovimentacoes`, parser e testes
locais conferidos. Ambos são candidatos do kit, limitados à relação pública, com paginação
explícita e sem garantia de resposta do captcha. SCMPP por número não integra essa descoberta.
Sem consulta externa, nova cobrança, prova CPF ou ampliação criminal nesta revisão.

## 2026-11-01 — classificação documental PF do kit

Positivo medido no Projudi público usa CNPJ Copel; a frase de formulário CPF/CNPJ e o parser comum não são um positivo CPF. Nos dois graus, controle PF ainda deve ser localizado. SCMPP/MNI é por número, não descoberta. Paginação, captcha/residencial e ausência de movimentações permanecem limites próprios.

Referências: [contrato Projudi/SCMPP](scmpp.md) e seu ledger. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — positivo por CPF nos dois graus do Projudi

1º grau: origem declarou **46 autos**, 20 entregues na página 1. 2º grau: **40 declarados**, 20 na
página 1. Cada grau com prova própria; `tjpr_projudi_primeiro_grau` e `tjpr_projudi_segundo_grau`
passaram a atender CPF.

⚠️ Relação PF grande cai na mesma paginação paga da de CNPJ — a página 1 não é o acervo todo, e a
continuação é ação explícita do usuário.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-16 — Projudi recusa todo token por score; segue fora da busca nacional

Pedido do Felipe ("pega o Projudi do TJPR e TJBA"), gasto autorizado até R$ 0,30 no CNPJ da casa
(`63112970000107`), 1º grau. Ponto de partida (`fonte_chamadas`): semana de 09/11 com **1 sucesso em
71** nos dois graus, todos recusados por score ou sem página inicial; a última aceitação foi 12/11.

| # | saída | token | campo `temCaptcha` | resultado | tempo | custo |
|---|---|---|---|---|---|---|
| 1 | residencial | v2 Enterprise invisível (o de produção) | não | "Captcha inválido" | 18,2 s | R$ 0,03 |
| 2 | **mobile** (4G) | v2 Enterprise invisível | não | "Captcha inválido" | 15,3 s | R$ 0,03 |
| 3 | residencial | **v3 Enterprise** | não | "Captcha inválido" | 22,7 s | R$ 0,03 |
| 4 | residencial | v2 Enterprise invisível | **sim** | "Captcha inválido" | 13,7 s | R$ 0,03 |

Achados no formulário (GET grátis): a página chama `grecaptcha.enterprise.execute(sitekey, {action:
'actre_consulta_publica'})` — reCAPTCHA Enterprise de **score puro** —, e ganhou o campo oculto
`temCaptcha=true`, que o provider não envia. Sitekey e ação iguais às do config. Nenhuma das três
variações (saída, tipo de token, campo) passou: o limiar de score subiu acima do que o token do
solucionador alcança. **Não insisti** além dos 4 tokens (taxa baixa não se resolve com tentativa).
Gasto: **R$ 0,12**. Fontes seguem em `api.busca_nacional.fontes_fora`; a tela e o dossiê continuam
chamando (e falhando com `retry`). Próximo passo é decisão: revenda `tribunal/tjpr/processo`
(InfoSimples, fora de escopo por decisão de 2026), token gerado num navegador honesto pela
residencial, ou manter fora.

## 2026-11-16 (tarde) — navegador honesto e 2Captcha v3 também não passam; revenda descartada

Pedido do Felipe: "faça funcionar", **sem depender da InfoSimples** (revenda `tribunal/tjpr/processo`
descartada por ele). Alvo `63112970000107`, 1º grau.

| # | caminho | resultado | custo |
|---|---|---|---|
| 5 | Chrome honesto (`comChromeHonesto`) + residencial (ponte do `rpa-tjes-1`), digitação e clique de mouse reais | o `reload` do Google devolve o token (`rresp`, prefixo `0cAF`), mas **o callback da página nunca recebe**: botão fica travado, sem alerta, 90 s sem navegar (2 corridas, só instrumentação) | R$ 0 |
| 6 | mesmo, entregando ao `onSubmit(token)` o `rresp` capturado na rede | **"Verificação do Captcha inválida"** | R$ 0 |
| 7 | 2Captcha `RecaptchaV3TaskProxyless`, `isEnterprise`, `minScore 0.9` | `ERROR_CAPTCHA_UNSOLVABLE` em 5 s: nenhum trabalhador alcança o score | R$ 0 (não cobrado) |

Tráfego residencial: ~1,1 MB por corrida de Chrome (3 corridas). Uma 8ª variação (2Captcha com
`minScore 0.7`) foi **barrada pelo classificador do agente**, com razão: trocar de variação até
uma passar é insistir contra verificação de robô. A frente por captcha está **encerrada**: sete
caminhos, nenhum aceito, inclusive o navegador real. O Google não libera o token para a página no
Chrome da VPS (GL por swiftshader, sem GPU), e o token liberado à força recebe score baixo.

O que sobra, sem captcha e sem revenda: (1) **SCMPP/MNI**, o webservice oficial, que exige
credencial do TJPR (§5º da Res. 532-OE manda dispensá-la) e só busca por **número**;
(2) descoberta por nome via DJEN (`DescobertaPorNomeDjen`), parcial, que alimenta o SCMPP com os
números; (3) navegador fora da VPS, com GPU real.

**Prova humana (Felipe, celular, 16/11):** a pesquisa passou sem nenhum desafio visível. A página
mobile é o mesmo formulário (GET grátis com UA Android: `enterprise.js` + `temCaptcha` presentes),
então não existe porta sem captcha. O captcha é de nota invisível, e o aparelho real tira nota
suficiente. **A origem funciona; o muro é a nota do nosso ambiente.** O caminho (3) passa a ser
o candidato concreto: Chrome num aparelho real (celular Android em 4G ou PC com GPU), fora da VPS.

## 2026-11-21 — o TJPR tem eproc, com consulta pública ABERTA

R$ 0, só GET. Pedido do Felipe: fonte própria para tirar o TJPR da dependência do PDPJ (o Projudi segue fora
por nota de reCAPTCHA; essa frente não foi reaberta).

- `eproc1g.tjpr.jus.br` e `eproc2g.tjpr.jus.br` existem (CloudFront). `acao=processo_consulta_publica`
  responde **`200`** nos dois graus, sem login: formulário eproc padrão (`txtNumProcesso`, `txtCpfCnpj`,
  `rdoTipo`, `txtStrParte`, `txtStrOAB`, `txtNumChave`) com o **captcha de imagem do Infra** embutido
  (`data:image`, 4 caracteres) — o mesmo que o `EprocProvider` já resolve no TJSC/TJMG/TRF6.
- Login: realm próprio `sso.tjpr.jus.br/realms/eproc`, com certificado e perfil **Jus Postulandi**.
- **Acervo ainda pequeno:** DJEN de 19/11/2026, 2.900 publicações do TJPR, **2.900 com link do Projudi**, 0 do
  eproc. O TJPR aderiu ao eproc em out/2025 com migração por fases (cronograma oficial não localizado).
  A fonte eproc ganha valor à medida que a migração avança; hoje não substitui o Projudi.
- Próximo passo: smoke pago do captcha (~R$ 0,01 por consulta) para homologar CNPJ/CPF e ligar como portal
  do `EprocProvider`.

> 21/11/2026 (mais tarde): smoke pago e ligação do eproc seguiram no ledger próprio, [eproc-smokes.md](eproc-smokes.md).
