---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, sefaz-estaduais, cnd-estadual, caminho-proprio, spec]
---

# CND estadual própria, UF a UF — spec e conhecimentos adquiridos

[Visão geral](README.md) · [Portais por UF](portais-uf.md) · [Catálogo operacional](catalogo-operacional.md) · [Ledger](smokes.md)

Pedido do Felipe em 14/10/2026: hoje toda UF sai pela InfoSimples (`sefaz/{uf}/certidao-debitos`,
~R$ 0,24 por ato), exceto **MG** ([CDT por A1/mTLS](../sefaz-mg/README.md), no ar desde 28/08) e
**RS** ([CSF no portal público](../sefaz-rs/certidao-situacao-fiscal.md), no ar desde 19/10). Esta spec
diz como as outras 25 entram, e registra o que as sondagens de 29/10 ensinaram.

**GO e BA já EMITIRAM, e os gates seguem FECHADOS** (30/10/2026): as duas têm contrato medido,
fonte, provider, ramo no resolver, testes sem rede e **certidão negativa real na mão** — GO nº
77359855 em 1,14 s, BA nº 20265414051 em 2,32 s, as duas a R$ 0. Ver
[sefaz-go](../sefaz-go/certidao-debitos.md) e [sefaz-ba](../sefaz-ba/certidao-debitos.md).

🔴 **Decisão do Felipe em 30/10/2026: o gate não vira UF por UF.** Primeiro se constrói o caminho
próprio de **todas** as CND estaduais; depois se vira o gate de todas de uma vez. Enquanto isso cada
UF nova nasce e permanece fechada, saindo pela InfoSimples — o que também dá tempo de medir Positiva
e restritivo em cada portal antes de qualquer cliente passar por ali.
Para as outras 23 UFs, **nada está implementado.** As faixas de transporte vêm de leitura de HTML, bundle e endpoint de
captcha por GET público (R$ 0, sem POST, sem emissão) — são hipóteses datadas, não homologação.

## O que muda e o que não muda

O cliente compra **`cnd_estadual`** e não sabe por onde a certidão saiu. Caminho próprio troca o
executor, nunca o produto: mesma chave, mesmo card, mesmo preço, mesma cota.

## Invariantes (todas vêm de precedente, não de preferência)

1. **A chave vendida continua `cnd_estadual`; só o `provider()` muda.** O par de
   `CaminhoDiretoResolver::CAMINHOS_DIRETOS` é 1:1 e já está ocupado por `cnd_estadual_direta_mg`;
   uma segunda direta com chave própria quebraria preço, card único, estorno e renovação em uma dúzia
   de lugares. Toda UF nova segue o desenho do RS: classe **fora** do `FonteRegistry`, devolvida por
   `CaminhoDiretoResolver::efetiva()` quando a UF do alvo casa e o gate está aberto
   ([`CndEstadualDiretaRsFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaRsFonte.php)).
2. **Preço é do produto, não do caminho.** `custoCreditos()` devolve `consultas.fontes.cnd_estadual`.
   Declarar `0` daria CND estadual grátis a todos, inclusive no plano de entrada — gratuidade mora em
   `fontes_inclusas` do plano.
3. **Sem fallback pago.** Precedente da CND Federal (decisão do Felipe em 04/09, no docblock do
   `RfbCertidoesProvider`) e do RS, que substituiu a revenda em vez de se somar a ela. Gate fechado =
   a UF volta à InfoSimples sem deploy. Gate aberto e robô sem entregar = `retry`/estorno, **nunca
   veredito**. Uma rede paga por baixo devolveria a dependência que o caminho veio eliminar.
4. **Consultar É emitir.** Cada pedido gera certidão real com número e autenticação novos; dedup e
   retry decidem **antes** de repetir, e a troca de instância acontece antes da dedup por chave
   persistida.
5. **O terceiro desfecho existe e não é débito.** MG devolve `403` quando a certidão não é Negativa
   (a SEFAZ só mostra Positiva ao próprio contribuinte) e isso virou `sucesso` com status
   `Restrita ao contribuinte`; RS diz "disponíveis apenas para o sujeito da certidão". **Toda UF
   precisa dos três:** documento, restrita ao contribuinte, em processamento/repetir. Sem isso o robô
   acusa débito onde não há — foi o erro que o `certidao_tcu` cometeu em 2026-07-29.
6. **Gate por UF em `advocacia.fontes_publicas_liberadas`**, token `cnd_estadual_direta_{uf}`
   (`config/advocacia.php:794` já tem o do RS). Abrir e fechar é config, não código.
7. **Tempo medido e parametrizado** em `consultas.tempos_fontes.cnd_estadual.{provider}`, com amostra
   e condições — PoW e captcha mudam a ordem de grandeza, e a tela precisa dizer a verdade.
8. 🔴 **Emissão real só com OK do Felipe, por chamada.** O `app-test` não tem credencial nem alcança
   robô; nenhuma guarda se desliga para "comparar". Ato real entra no [ledger](smokes.md) com data,
   alvo e desfecho.

## Peças por UF

| Peça | Onde | Observação |
|---|---|---|
| `CndEstadualDireta{Uf}Fonte` | `app/Services/Consultas/Fontes/Advocacia/` | estende [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) (desde 30/10/2026) e declara só `UF`, `GATE`, `provider()`, `slug()`, órgão e estado. `chave()` = `cnd_estadual`; **não** registrar no `FonteRegistry`. ⚠️ A do RS é a mesma forma escrita ANTES da base e segue em pé sozinha — migrar quando ela precisar de mudança, não para fazer número |
| `Sefaz{Uf}...Provider` | `app/Services/Consultas/Providers/` | implementa `ConsultaProvider`; devolve `billable: false, price: 0.0` |
| ramo no resolver | `CaminhoDiretoResolver::efetiva()` | exige `pronta()` **e** `aplicavelPara($alvo)` (UF) |
| gate | `config/advocacia.php` → `fontes_publicas_liberadas` | 1 linha |
| contrato do órgão | `docs/provedores/sefaz-{uf}/` | 3 arquivos quando virar diretório; contrato medido, desfechos, tempo |
| ledger | `docs/provedores/sefaz-{uf}/smokes.md` | append-only, 1 linha por ato pago/emitido |
| smoke do ato | `php artisan cnd-estadual:smoke-direta {UF} --cnpj=… [--confirmo]` | ignora o gate (a homologação vem ANTES dele), não cobra e não persiste; **sem `--confirmo` só mostra o que faria**. O `consulta:smoke-fonte` NÃO serve: ele resolve pelo `FonteRegistry`, onde estas fontes não estão, e cairia na InfoSimples paga |

## Conhecimentos adquiridos

### Captcha — o que já sabemos resolver em casa

- **Altcha é prova de trabalho: resolve no worker, sem navegador e sem solver pago.** Já temos duas
  implementações — [`AltchaPow`](../../../app/Services/Consultas/Tcu/AltchaPow.php) (TCU: PBKDF2,
  payload com `challenge`+`solution`, ~2,6 mil tentativas / ~10 s de CPU, um desafio por emissão) e a
  variante `sha256(salt.n)` embutida no
  [`SefazRsCsfProvider`](../../../app/Services/Consultas/Providers/SefazRsCsfProvider.php). ✅ **MT é a
  terceira**, com a sua própria (`SefazMtCndProvider::provaDeTrabalho`): `sha256(salt.n)`, 41 a 65
  mil iterações, 40 a 107 ms, e teto NOSSO sobre o `maxnumber` da origem.
  🔴 **A condição desta dívida venceu em 31/10/2026**: eram "dois solvers, unificar quando a 3ª UF
  usar Altcha". Agora são **três** — TCU (PBKDF2, payload `challenge`+`solution`), RS e MT
  (`sha256(salt.n)`, payload base64 com a assinatura da origem intacta). As duas famílias de payload
  são diferentes de verdade, então unificar é extrair o LAÇO da prova, não o envelope. Tarefa aberta,
  não feita junto do ato para não misturar refatoração com homologação.
- 🔴 **"Captcha de imagem próprio resolve com OCR local" era FALSO** — corrigido em 30/10/2026. Não
  há `tesseract` na imagem do app, e pôr binário novo lá é rebuild de imagem, que o CLAUDE.md trata
  como risco de derrubar produção. MS (`/pndfis/Captcha/Show`, PNG 140×40) resolve por **OCR
  comprado** (`TwoCaptcha::resolverImagem`, ~R$ 0,015/tentativa) — o mesmo caminho do CADIN-SP, e
  ainda ~16× mais barato que os ~R$ 0,24 da revenda. O campo da origem chama-se `CaptchaNumero` e
  leva o TEXTO da imagem.
- **reCAPTCHA v2 checkbox** tem cascata paga já construída ([`RecaptchaV2Cascata`](../../../app/Services/Captcha/RecaptchaV2Cascata.php), sobre `TwoCaptcha`) — é decisão
  econômica, não técnica: comparar o custo por ato com os ~R$ 0,24 da revenda antes de abrir a UF.
- **reCAPTCHA invisible/v3, hCaptcha e Turnstile empurram para navegador**: token por score ou por
  comportamento. CE (invisible), AL (hCaptcha), DF (Turnstile).

### Ler o documento é metade do trabalho

- 🔴 **O leitor nativo de PDF devolve ZERO em PDF com fluxo de objetos** — não texto errado, zero —, e
  zero vira INDETERMINADO com o documento certinho anexado. Medido em 30/10 na SEFAZ-BA (Crystal
  Reports): `TextoPdf::identityH` leu 0 e o `pdftotext` leu 2.026 caracteres. Virou
  [`TextoPdf::melhorEsforco()`](../../../app/Services/Consultas/Pdf/TextoPdf.php), que tenta o nativo
  e cai no poppler. **Toda UF nova usa `melhorEsforco`**, não `identityH`: GO é legível pelo nativo e
  BA não, e isso não se descobre antes de ter o PDF na mão. ⚠️ O poppler existe na imagem de produção
  e **não** no contêiner de teste — por isso o teste confere as expressões contra o TEXTO extraído, e
  não contra o PDF real.
- **A validade quase nunca é uma data.** GO imprime "VALIDA POR 120 DIAS" e BA "válida por 60 dias";
  nenhuma das duas diz "válida até". A data sai de emissão + os dias que o DOCUMENTO declara — prazo
  fixo no código mente no dia em que o estado mudar o seu.
- **O nome do consultado pode vir mascarado.** Para alvo sem inscrição estadual, GO imprime "VALIDA
  PARA O CNPJ INFORMADO NESTE DOCUMENTO" e BA uma fileira de `X`. Devolver isso como razão social é
  pior que não devolver nada.

### Fornecedores se repetem — o robô rende por fornecedor, não por UF

| Stack | UFs | Consequência |
|---|---|---|
| ASP.NET WebForms (`__VIEWSTATE`, `__EVENTVALIDATION`) | BA, RS, SC, SE | POST determinístico, chato mas estável; RS já provou o desenho |
| GeneXus (`GXState`, estado serializado) | AC, TO | HTTP possível, estado frágil; medir antes de prometer |
| ATF (`SEGf_AcessarFuncao.jsp?cdFuncao=…`) | AP, PB | mesmo fornecedor: achar o código da função de emissão abre as duas |
| ASP clássico | GO | o mais simples do conjunto |
| SPA (Angular/Vue/Next/Nuxt) | DF, AL, PR, MG, PI, RJ | o formulário é API: mapear endpoints antes de decidir faixa |
| SSO gov.br (Keycloak + broker) | SP, PE | sessão em Chrome, infra de [sessões logadas](../../plataforma/rpa/sessoes-logadas.md) |

### Sobre medir

- **O catálogo da InfoSimples dá o slug, não o portal** — e o link "oficial" pode ser página
  institucional em vez do app (foi o caso de TO: o app é `com.cnd.hecwbcnd01`).
- **Egresso antes de conclusão:** ES, RN e PA não respondem ao nosso IP e RJ serve um interstitial
  anti-bot da F5. O padrão é o mesmo do [CNDT/TST](../tst/cndt-tst.md) com datacenter — reconfirmar por
  [proxy BR](../../plataforma/egresso-e-proxies.md) antes de dizer que o portal está fora.
- **TLS incompleto é problema da origem, não convite a relaxar:** AP e MA não enviam o intermediário
  (Soluti e GlobalSign). Resolve juntando a cadeia; desligar verificação de certificado não é opção.
- **GET público é de graça e responde quase tudo** (forma do formulário, provedor de captcha, stack,
  nome dos campos). O que ele não responde é desfecho e PDF — isso custa um ato.

## Ordem proposta

| Fase | UFs | Por quê |
|---|---|---|
| 1 | **GO**, **BA** | ✅ **as duas EMITIRAM em 30/10** (GO nº 77359855, 1,14 s; BA nº 20265414051, 2,32 s; R$ 0 cada). Gates fechados até a virada conjunta |
| 2 | **MS**, **MT** | ✅ **as duas EMITIRAM**: MS em 30/10 (nº 210059/2026, 8,83 s, R$ 0,0150 de OCR) e MT em 31/10 (CND 0065617687, 31,13 s, **R$ 0** — captcha por prova de trabalho). Os dois com gate fechado |
| 3 | **PR** | 🟡 **EMITIU em 31/10/2026**: certidão 40727028-20, NEGATIVA, 8,5 s, R$ 0,0200, com o **token aceito sem proxy** — a exigência de saída residencial era extrapolação e caiu. Falta o **PDF** (`certidaoExportar` não aceita o número) e as datas: um ato fecha. Gate fechado |
| 4 | AM, SC, RO, SE, CE, TO, **PR** | reCAPTCHA de terceiro — só se o custo por ato bater a revenda. **PR é o mais caro da faixa** (Enterprise v3 com ação, não v2 checkbox) e ao mesmo tempo o de melhor API |
| 5 | **SP**, PE | maior volume (SP, 13 em 30 dias) e o mais caro: depende de sessão gov.br; andar junto da frente de sessões logadas |
| — | ES, RN, PA | 🔴 **diagnosticados em 31/10**, três causas distintas (ES: só o host da certidão fechado, o pai responde · RN: `/24` inteira fechada · PA: aceita TLS e emudece em todo caminho). Falta UM teste pela saída residencial para separar veto ao nosso ASN de origem fora do ar |
| ❌ | **RR** | 🔴 **fora do caminho próprio (31/10)**: o captcha do GeneXus é verificado **no navegador** — a página embute o MD5 da resposta esperada e compara ali mesmo. Não há desafio do servidor para resolver, então qualquer cliente nosso estaria *afirmando* ter passado, não cumprindo a verificação. Segue na revenda; se ganhar volume, pedir acesso ao órgão |
| 2 | **MA** | ✅ **EMITIU em 31/10** (certidão 269601/26, 9,25 s, R$ 0,0150 de OCR). Cadeia TLS completada pelo AIA com verificação estrita; JSF/RichFaces em **três passos A4J**, com o campo do documento trocando de nome no meio. 26 testes, gate fechado |
| ❌ | **AP** | 🔴 **precisa de navegador real (31/10)**: TLS resolvido, mas o portal decide por identidade de navegador **do lado do servidor** e devolve "Esta página utiliza recursos não suportados por seu navegador" como corpo inteiro. O caminho honesto é o nó `rpa` com Chrome, como em SP — ali a gente **é** um navegador, não finge ser |
| — | PI | credenciamento negado em 19/10: segue na InfoSimples em duas etapas |

## Pronto por UF

| Critério | GO | BA | MS | MT | MA |
|---|---|---|---|---|---|
| contrato medido no doc do órgão (grafia exata, envelope, códigos) | ✅ 30/10 | ✅ 30/10 | ✅ 30/10 | ✅ 31/10 | ✅ 31/10 |
| os três desfechos tratados, com o restritivo **nunca** virando débito | ✅ (o restritivo é **hipótese** em config até o 1º ato) | ✅ (idem) | ✅ (idem) | ✅ (idem) | ✅ (idem) |
| teste automatizado do provider (sem rede) e do ramo do resolver | ✅ 13 casos | ✅ 14 casos | ✅ 16 casos | ✅ 27 casos | ✅ 26 casos |
| gate escrito e a revenda intacta como saída sem deploy | ✅ **fechado** | ✅ **fechado** | ✅ **fechado** | ✅ **fechado** | ✅ **fechado** |
| ato real autorizado pelo Felipe, no ledger, com PDF arquivado | ✅ 30/10 (negativa 77359855) | ✅ 30/10 (negativa 20265414051) | ✅ 30/10 (negativa 210059/2026) | ✅ 31/10 (negativa CND 0065617687) | ✅ 31/10 (negativa 269601/26) |
| tempo real medido e parametrizado, com amostra e condições | ✅ 1,1 s · 1 amostra | ✅ 2,3 s · 1 amostra | ✅ 8,8 s · 1 amostra (o OCR domina) | ✅ 31,1 s · 1 amostra (a espera da origem domina) | ✅ 9,3 s · 1 amostra (OCR + 3 passos) |
| desfecho **Positiva** medido | ⬜ | ⬜ | ⬜ | ⬜ | ⬜ |
| `queue:restart` depois do deploy — fonte/binding novo não existe no worker de pé | ✅ 30/10 | ✅ 30/10 | ✅ 30/10 | ✅ 31/10 | ✅ 31/10 |

⚠️ **MS tem uma linha a mais por medir:** o ato exercitou a **reemissão** da certidão vigente
(`chavep`), não a emissão nova (`chave`). O tempo de 8,8 s é de reemissão.

⚠️ **MT é a única assíncrona das cinco**, e isso muda a conta de tempo: a origem enfileira o pedido
e manda voltar em 15 s, então 31 s não é lentidão nossa — é a fila dela. Em compensação é a **única
UF com captcha que sai de graça** (prova de trabalho, ~100 ms de CPU) e a certidão é **conjunta**
SEFAZ + PGE.

🔴 **A lição de método de MT vale para todas as UFs que faltam.** As três tentativas de ato que
falharam não eram limite de taxa: o provider se dizia "Chrome 131" sem nenhum traço de Chrome, e o
F5 da origem recusava — enquanto `curl`, honesto, era atendido do mesmo contêiner. **Cliente HTTP
nasce se identificando.** Se a origem recusar quem se identifica, isso é a origem dizendo não, e a
decisão sobe para o Felipe; variar cabeçalho até o WAF aceitar é contorno de verificação de bot, e
foi barrado de propósito.

🔴 **A ordem não se inverte:** o gate só abre depois do ato, porque é o ato que diz o desfecho, o
texto do PDF e o tempo. Abrir antes seria vender um caminho cujo resultado ninguém viu. E, pela
decisão de 30/10, a abertura é **uma só, para todas as UFs** — não se abre UF por UF conforme vão
ficando prontas.

## Fora de escopo

Dívida ativa e CADIN estaduais (`sefaz/{uf}/divida-ativa`, `sefaz/{uf}/cadin`) são outros produtos.
Preço, cota e card único não mudam. Nada aqui autoriza unificar card ou alterar a vitrine.

## Riscos

- **Emitir sem querer**: o portal emite no POST. Medição para aqui no GET enquanto não houver OK.
- **Origem muda sem aviso** (viewstate, sitekey, provedor de captcha): o gate por UF é o freio.
- **Captcha encarece**: UF de reCAPTCHA pago pode custar mais que a revenda — medir por ato.
- **Volume baixo por UF**: fora de SP/MS/DF/RJ/SC o ganho é pequeno; a economia real está em evitar o
  `606`/`615`/`620` faturado sem certidão, não no preço unitário.

## Log

- 2026-10-31 — ✅ **MA emitiu: certidão 269601/26, NEGATIVA, 9,25 s, R$ 0,0150.** Quatro tentativas,
  e o que me atrasou foi diagnóstico, não origem: as três primeiras devolveram
  `java.lang.NullPointerException` com HTTP 200 e **a mesma tela byte a byte**. Hash igual é sinal
  de que se conserta a coisa errada, e só na terceira eu voltei a ler o formulário INTEIRO — a
  lição que MT já havia cobrado. O fluxo tem **três passos A4J** (selecionar tipo → pedir certidão →
  buscar documento), o campo do documento **troca de nome** no meio (`inscricaoEstadual` 9 →
  `cpfCnpj` 14), a resposta do A4J é **parcial** (sem `<form>`), e quem diz se há documento é o
  `oncomplete` que o servidor renderiza (`if(false)` = não há). O ato que passou voltou com número
  **falso** (`EGATIVA`, recortado de "NEGATIVA"): quinta UF seguida com o parser errado, e a
  primeira em que o erro foi positivo em vez de nulo. 26 testes.
- 2026-10-31 — **MA escrito, e a peça de cadeia TLS nasceu com ele.** Provider `sefaz_ma_cnd`,
  `CndEstadualDiretaMaFonte`, ramo no resolver, gate FECHADO e 18 testes sem rede. Dois cuidados que
  valem para qualquer origem JSF: o `jsessionid` da action **não é opcional** (postar na URL limpa
  perde o `ViewState`), e os `id` do JSF **são gerados** — o campo da resposta do captcha é achado
  pela ESTRUTURA (`maxlength=4`), não pelo nome, senão o deploy da origem quebra a fonte em silêncio
  com sintoma de "captcha recusado". `Support\Egresso\CadeiaIncompleta` guarda os elos que AP e MA
  não servem, sempre com verificação estrita — **nunca** `verify => false`. Infra criada só agora,
  com o primeiro consumidor, como estava combinado. Nenhum ato: falta o OK por chamada.
- 2026-10-31 — **AP e MA destravados, e a culpa não era do nosso bundle.** A spec dizia "falta o
  intermediário no nosso bundle"; a falha é da ORIGEM, que não serve o emissor da própria folha — AP
  manda cinco certificados e nenhum deles encadeia, MA manda só a folha. O próprio certificado diz
  onde buscar o emissor (campo AIA), e com ele concatenado ao bundle do sistema os dois respondem
  `200` com **verificação estrita** (`ssl_verify_result=0`): é completar a cadeia, não abrir exceção
  de confiança, e não se troca isso por `verify => false`. **MA** ficou mapeado por inteiro —
  JSF/RichFaces, `form1:tipoEmissao` 1=IE/2=CPF-CNPJ trocando o campo por AJAX, `javax.faces.ViewState`
  e captcha de **imagem de 4 caracteres**: cai na faixa do MS, que já sabemos operar por OCR a
  ~R$ 0,015. **AP** responde mas é shell de app legado (`IE=5,8,9`) montado por JS, então falta achar
  o endpoint da função. Infra de bundle de CA **não** foi criada: nenhum provider usa bundle próprio
  hoje, e a peça nasce junto da primeira fonte de AP ou MA.
- 2026-10-31 — **ES, RN e PA diagnosticados por camada; RR encontrado.** O rótulo "sem resposta ao
  nosso egresso" cobria os três e estava errado em dois: em ES e PA o domínio-pai responde `200`
  para nós, então não há veto ao nosso endereço inteiro — a origem fechou aquele host (ES) ou aceita
  TLS e emudece em todo caminho e versão de HTTP (PA, que tem dois A records alternando). Em RN a
  `/24` inteira está fechada. 🔴 **Falta um teste só** — repetir pela saída residencial, o que
  separa veto ao ASN de datacenter de origem fora do ar; o Felipe autorizou, mas o classificador do
  agente barra o agente de rotear por proxy para host que recusa nosso IP, então precisa ser rodado
  por ele. Achado de infra no caminho: o proxy **Oracle BR** está morto (não aceita conexão), e quem
  funciona é o **residencial IPRoyal** — não confundir os dois. **RR**: o `404` era host errado no
  nosso doc, não URL inválida; o serviço vive em `portalweb.sefaz.rr.gov.br`, é GeneXus como MT, e
  os campos estão mapeados — o captcha ficou sem caracterizar.
- 2026-10-31 — 🟡 **PR emitiu, e duas das minhas premissas caíram no mesmo ato.** Certidão
  40727028-20, NEGATIVA, 8,5 s, R$ 0,0200, executado pelo Felipe. **O token foi aceito sem proxy, de
  primeira**: a exigência de saída residencial que eu havia escrito era extrapolação do Projudi do
  TJPR (`.jus.br`) estendida a um portal `.gov.br` sem medir. E **o fluxo saiu síncrono** — o ramo
  assíncrono, implementado e testado, nunca rodou contra a origem. Em troca, a certidão veio **sem o
  PDF**: o `certidaoExportar` não aceita o `numeroCertidao`, e `dataEmissao`/`dataValidade` não
  existem na resposta. Sexta UF seguida provando que ler o contrato pelo front não basta. O desfecho
  passou a carregar `documento_ausente` e a guardar o objeto da origem em disco, para o próximo ato
  resolver por LEITURA — cada ato do PR custa um token. **Gate fechado por motivo concreto: certidão
  sem PDF não é entrega.**
- 2026-10-31 — **PR escrito, e a conta do solver fechou.** O preço saiu dos NOSSOS custos de
  reCAPTCHA em produção (R$ 0,015 a 0,04 por token) contra os ~R$ 0,24 da revenda, dentro da regra
  do Felipe de pagar solucionador quando o ato sai mais barato. 🔴 **Mas PR exige saída
  residencial**, e isso é medição, não cautela: o `createAssessment` da origem julga a reputação do
  egresso, e do datacenter todo token — v3, v3-enterprise, v2-enterprise — volta recusado. Quem
  ensinou foi o Projudi do **TJPR**, o mesmo estado. Token e pedido saem pelo mesmo nó com sessão
  pegajosa; sem saída configurada o provider não toca na origem. Criado
  `CapSolver::resolverRecaptchaV3Enterprise`. Também travado em teste o que separa polling de
  pedido novo: voltar é repostar com o MESMO `tokenRequisicao` e **sem** documento. 20 testes, gate
  FECHADO, nenhum POST dado.
- 2026-10-31 — **PR mapeado por GET (R$ 0), e a fase 3 caiu.** A spec tratava PR como o próximo
  passo fácil por "não ter captcha visível"; o bundle Vue mostra `VueReCaptcha` com
  `useEnterprise: true` e `executeRecaptcha('CDWPORTAL_automatica')` — **Enterprise v3 por score**,
  a pior faixa para HTTP e a mais caras de resolver. Em troca, a API é a melhor que vimos em UF
  alguma: base `/cdwportal`, JSON com envelope `ack`, dedup por booleano (`novaCertidao`) em vez de
  tela intermediária, endpoint próprio para a Positiva, PDF por `certidaoExportar/{id}/arquivo`,
  pendências como lista, e `429` com `x-ratelimit-reset` dizendo a cadência. PR também é assíncrono
  (`tokenRequisicao` + `socket.io`), o que para nós é polling. **Segunda vez na semana que "o
  endpoint/arquivo público diz uma coisa e o build diz outra"** — depois do `providers` de MT. Sem
  código: depende de decidir o custo do solucionador contra os ~R$ 0,24 da revenda.
- 2026-10-31 — ✅ **MT emitiu: CND 0065617687, NEGATIVA, 31,13 s, R$ 0.** O que destravou foi parar
  de fingir ser Chrome — o User-Agent falso era o que o F5 recusava, não limite de taxa. O ato
  revelou quatro coisas que o mapeamento por GET não mostrava: MT é **assíncrono** (requerimento +
  `meta refresh` de 15 s, com número de solicitação na URL), o navegador **não manda** o
  `botaoSubmit` (o `onSubmit` desabilita os botões antes de enviar) e manda os ocultos vazios,
  existe **dedup** de certidão vigente, e `origem` é despachante de etapa (60 entrada · 76 enviar ·
  62 emitir nova · 57 reimprimir, que na verdade abre um segundo formulário). O número da CND
  (`CND Nº`) não casava com padrão nenhum — **quarta UF seguida** em que ler o PDF "de cabeça"
  errou. 27 testes, gate ainda fechado. Tela não reconhecida agora é **guardada em disco**, que foi
  o que permitiu mapear a assincronia sem gastar atos adivinhando.
- 2026-10-30 — **MT escrito, e o captcha saiu de graça.** Com OK do Felipe, um POST só no gate
  (R$ 0, sem emissão, sem documento no corpo) provou que o `validate` aceita `provider: altcha`: a
  prova de trabalho resolvida aqui em ~100 ms liberou o formulário real. MT vira a única UF com
  captcha de custo zero — o navegador pagaria Turnstile. Dois cuidados que o código carrega: o teto
  da prova é NOSSO (o `maxnumber` vem de fora e prenderia um worker), e o gate **perde o body do
  POST**, caso em que o servlet não viu o pedido e reenviar é seguro. Fonte, provider, resolver,
  gate fechado e 20 testes. 🔴 O ato autorizado no mesmo dia **não passou**: o ASM recusou o desafio
  para o cliente HTTP da aplicação, enquanto o `curl` do mesmo contêiner recebia 200 no mesmo
  minuto. Nada emitido, R$ 0, e a investigação seguinte esbarra em contorno de verificação de bot.
- 2026-10-30 — **MT mapeado por GET, com uma lição nova de método: endpoint de capacidade não é
  configuração.** `/auth/captcha/api/providers` de MT responde `["cloudflare","altcha","google"]`, e
  esta spec tratou isso como se o Altcha (prova de trabalho, de graça) fosse o caminho — chamando MT
  de "melhor caso das UFs com captcha". O `init()` do `captcha.js` desmente: a lista executada está
  cravada no build como `["cloudflare","google"]`. O que a origem SABE fazer e o que ela FAZ naquela
  página são perguntas diferentes, e só a segunda decide custo. Detalhes e os dois achados de WAF em
  [portais-uf](portais-uf.md#mt-o-altcha-está-no-servidor-mas-não-no-navegador--medido-em-30102026).
- 2026-10-30 — **MS emitiu**, e a terceira UF seguida confirmou a regra: **mapear por GET não revela o
  documento**. O ato voltou `sucesso` com a situação e mais nada, porque os três rótulos de PDF que eu
  havia escrito sem ver certidão nenhuma estavam todos errados — em MS o número vem no próprio
  título (`NÚM:210059/2026`), a emissão vem como "às HH:MM:SS horas do dia DD/MM/AAAA" e o prazo de
  validade vem **por extenso** ("sessenta dias"), o que nenhuma regex de dígito pega. Segundo achado,
  este sobre produto: a reemissão devolveu a certidão vigente **com a data original**, de 23 dias
  antes. É o dedup da origem fazendo exatamente o que se quer (nada de ato à toa), com a
  consequência de entregar documento com data antiga a quem exige emissão recente — a data real
  passou a aparecer no bloco, e inverter o padrão é uma linha de config.
- 2026-10-30 — **MS escrito sem gastar nada**, e com duas lições: o fluxo real de um portal pode não
  ser o `form action` do HTML (são quatro passos por AJAX, e o `Validar` separa captcha de emissão), e
  **a origem pode fazer dedup por nós** — `possuiCertidao` + `chavep` reemitem a certidão vigente em
  vez de gerar outra, que é exatamente a invariante de que dedup decide ANTES de repetir. Correção de
  spec no mesmo commit: o captcha de MS **não** tem OCR local.
- 2026-10-30 — **BA emitiu também**, e com duas lições que valem para as próximas UFs: o postback do
  WebForms **não** entrega o documento (manda abrir `../../Relatorios/Relatorio.aspx`, e é esse GET,
  na mesma sessão, que devolve o PDF — parar antes é concluir "formato não reconhecido" com a certidão
  já emitida), e o PDF do Crystal Reports não é legível pelo leitor nativo, o que criou
  `TextoPdf::melhorEsforco()`. Certidão negativa 20265414051, 2,32 s, R$ 0. **Decisão do Felipe no
  mesmo dia: construir todas as UFs e virar o gate de todas de uma vez**, em vez de abrir UF por UF.
- 2026-10-30 — **GO emitiu: o primeiro desfecho real do caminho próprio estadual depois do RS.**
  Certidão negativa 77359855 no nosso CNPJ, 1,14 s, R$ 0, PDF arquivado no ledger do órgão, parser
  ajustado ao texto medido (título = situação, validade em DIAS somada à emissão, data por extenso) e
  tempo parametrizado. O documento declara-se prova de regularidade estadual (art. 68, III, da Lei
  14.133/2021), o que encerra a dúvida de escopo do tipo 01. Gate segue fechado: Positiva e restritivo
  ainda não têm desfecho medido.
- 2026-10-30 — **GO e BA medidos e escritos, gates fechados.** Contrato de cada portal mapeado só por
  `GET` público (R$ 0, sem POST, sem emissão), cada órgão com diretório próprio e ledger vazio por
  honestidade. Nasceu a `CndEstadualDiretaPortalFonteBase`, que passa a carregar os três desfechos
  para toda UF nova. Dois achados: em **GO** a emissão tem dois passos e o primeiro só confirma o
  nome (medição gratuita de contrato inteiro), e o portal devolve nome de contribuinte para qualquer
  documento, sem captcha e sem conferir dígito verificador; em **BA** o documento vai mascarado e o
  submit é `__doPostBack`. Nenhum preço, cota, card ou disponibilidade alterado.
- 2026-10-30 — Spec aberta a partir das duas sondagens de 29/10, com invariantes tiradas dos caminhos
  de MG, RS, CND Federal e TCU. Nenhum código, gate, preço ou contrato alterado; nenhuma emissão.
