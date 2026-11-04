---
status: pendente
atualizado: 2026-10-16
owner: OficialData
tags: [plataforma, rpa, sintegra, sefaz, inscricao-estadual, icms, cadconsultacadastro, a1, ccc, credenciamento-voluntario]
---

# SINTEGRA por integração própria — recon Fase 0

---

# 🔴 HANDOFF (2026-09-04) — Santiago considera a conclusão abaixo ERRADA. Leia isto antes do resto

O agente anterior (esta sessão) mediu o `CadConsultaCadastro4` da NF-e e concluiu que a maioria das
UFs trava por `cStat 257` ("solicitante não habilitado para emissão da NF-e"), e que isso só se
resolve trocando de certificado. **O Santiago discorda dessa conclusão** e pediu explicitamente para
o próximo agente **achar o erro que este não achou** — a hipótese de trabalho dele é que **existe
caminho para o SINTEGRA nacional que não esbarra nessa exigência**.

## O que é FATO (observado, não interpretado — não precisa reconferir)

Os `cStat` abaixo são respostas reais e completas do servidor, capturadas em arquivo, não truncadas:
- SP, BA, PE, MG, MS, SVRS(testado via SC) devolveram **`cStat 257` "Rejeição: Solicitante não
  habilitado para emissão da NF-e"** para o CNPJ do certificado usado (`63112970000107`, F. Devecchi
  Daige), com o envelope SOAP corrigido (action `consultaCadastro`, corpo `nfeDadosMsg` bare, XML
  minificado) — ver §"Envelope técnico fechado" para o passo a passo que chegou nesse envelope.
- PR e GO devolveram cadastro completo (`cStat 111`) para o MESMO certificado, sem checar nada disso.
- MT devolveu `cStat 215` "Falha no schema XML" (causa não fechada). CE e ES não responderam ao
  `?wsdl` com os endpoints usados (prováveis chutes errados).
- MS foi testado consultando a própria UF de origem do certificado (`ST=MS` no subject) e o próprio
  CNPJ do certificado como alvo — **os dois deram 257 também**.

## O que é CONCLUSÃO/INTERPRETAÇÃO deste agente — é aqui que pode estar o erro

1. **Assumi que `CadConsultaCadastro4` (da NF-e) é o ÚNICO caminho web-service para dado de SINTEGRA.**
   Nunca investiguei se existe um web service **do SINTEGRA propriamente dito** (Convênio ICMS 57/95,
   que é ANTERIOR e conceitualmente separado da NF-e) que consulte o cadastro de contribuintes **sem**
   a checagem de habilitação para emitir NF-e — SINTEGRA e "habilitação para NF-e" são sistemas
   diferentes que podem ter sido fundidos só neste WS específico da NF-e, não necessariamente em
   todo lugar.
2. **Nunca testei um web service de CONSULTA do CCC** (Cadastro Centralizado de Contribuinte,
   distinto do portal HTML que descobri gateado por login gov.br+hCaptcha). Achei, na primeira
   rodada de recon, XSDs de MANUTENÇÃO/DISTRIBUIÇÃO do CCC
   (`dfe-portal.svrs.rs.gov.br/Schemas/PRSVP/CCC/leiauteManutCCC_v2.00.xsd`,
   `.../CccManutencao/v2.00/leiauteDistribCCC_v2.00.xsd`) e não investiguei se existe uma operação de
   CONSULTA (não manutenção) exposta por WS, com contrato próprio — pode não ter a mesma checagem.
3. **Não testei variantes do próprio `ConsCad`**: nunca mandei `<nfeCabecMsg>` no SOAP Header (o WSDL
   de MG declara esse header, `xsi:nil="true"` na resposta — nunca enviei nada nele); nunca testei
   consultar por `<IE>` em vez de `<CNPJ>` no `infCons`; nunca testei `versao="4.00"` no `ConsCad`
   (BA/PE/MG respondem internamente em versão 4.00 no `retConsCad`, mas eu sempre mandei `versao="2.00"`
   no request — pode ser que a validação de habilitação mude entre versões do layout).
4. **Não confirmei se "habilitado para emissão de NF-e" realmente exige ser contribuinte de ICMS de
   mercadorias**, ou se é um credenciamento administrativo mais simples que QUALQUER CNPJ ativo pode
   pedir na própria SEFAZ (existe um trâmite de credenciamento formal, separado de ter Inscrição
   Estadual "de verdade" — não pesquisei o texto normativo, Ajuste SINIEF/NT do Sintegra, só inferi
   pelo comportamento observado).
5. **Não confirmei, oficialmente, se a F. Devecchi Daige TEM ou NÃO TEM inscrição estadual em algum
   lugar** — só sei que não está no nosso banco (que é incompleto por definição, nunca fizemos
   consulta fiscal desse CNPJ). Pode ter IE ativa numa UF que eu simplesmente não testei.
6. **PR e GO responderem "solto" pode ser bug/lacuna deles, não uma característica estável** — não
   testei se isso é uma decisão deliberada de implementação ou uma omissão que pode ser corrigida a
   qualquer NT futura. Não apostar demais nisso sem essa ressalva registrada.

## 🟢 ATUALIZAÇÃO (2026-09-04, mesmo dia) — 3 das 6 hipóteses do handoff fechadas por pesquisa pública, sem precisar do A1

Pedido do Santiago era achar o erro do agente anterior. Não achei erro no envelope/medição (os `cStat`
capturados continuam fato), mas **fechei 3 das 6 hipóteses de "pode ter caminho alternativo"** com
documentação oficial/fórum técnico — sem gastar chamada nem precisar do `.pfx`:

1. **Hipótese #1 (SINTEGRA/Convênio 57/95 é sistema separado, sem a checagem) — REFUTADA.** O Convênio
   ICMS 57/95 nunca foi uma API de consulta em tempo real: é troca de **arquivo/mídia magnética**
   trimestral entre Secretarias de Fazenda (EDI de operações interestaduais para cruzamento — origem
   do nome "SINTEGRA"). Nunca existiu um web service de CONSULTA sob esse convênio. O que hoje faz o
   papel de "consultar SINTEGRA" via API é exatamente o `ConsCad`/`CadConsultaCadastro4` da NF-e — os
   próprios manuais de PR e MG descrevem o serviço como "Consulta Cadastro de Contribuintes do ICMS".
   Não existe um segundo webservice escondido para isso.
2. **Hipótese #2 (operação de CONSULTA do CCC) — permanece morta**, sem achado novo: nenhuma
   documentação pública descreve uma operação de consulta do CCC exposta como web service SOAP/REST;
   todo acesso ao CCC hoje é o portal HTML atrás de login gov.br + hCaptcha (já medido).
3. **Hipótese #4 (habilitação = credenciamento administrativo simples, não IE plena) — CONFIRMADA, com
   fonte.** Fóruns técnicos (ACBr, SAP Community) explicam o mecanismo real do `cStat 257`: a SEFAZ lê
   o **CNPJ da extensão `otherName` (OID `2.16.76.1.3.3`) do certificado A1** usado no TLS e verifica
   se esse CNPJ está no **registro de emissores de DF-e daquela UF** — não é uma checagem de "é
   contribuinte de ICMS de mercadorias", é uma checagem de "está credenciado para usar os web services
   de NF-e". E existe, sim, um credenciamento **voluntário e self-service**: SP tem
   `nfe.fazenda.sp.gov.br/CredenciamentoVoluntario/` (só com o A1, ~24h para valer), e achei portais
   equivalentes de credenciamento em MS (`nfe.ms.gov.br/credenciamento-nfe`), MG, GO, CE, ES. Ou seja:
   **"habilitado para emissão de NF-e" não é sinônimo de "tem IE"** — é uma lista de credenciamento à
   parte, que dá pra pedir sem virar contribuinte de ICMS de verdade.

   ⚠️ **Mas isso não resolve sozinho para ESTE certificado.** Chequei o CNAE da F.D.D. Serviços Ltda
   (dona do CNPJ do certificado, `63112970000107`) via `minhareceita.org` (fonte grátis, sem
   autenticação): CNAE principal `6203-1/00` (desenvolvimento de programas de computador
   não-customizáveis) + web design + suporte técnico — **empresa de serviços de TI pura, sem qualquer
   inscrição estadual ou atividade de mercadoria**. O texto oficial do credenciamento voluntário de SP
   mira explicitamente MEI e produtor rural — perfis que ocasionalmente vendem mercadoria mas estão
   abaixo do limite de obrigatoriedade. Uma empresa de TI sem nexo nenhum com ICMS **não é claramente
   o público-alvo do programa** — pode ser aceita (o portal pode não filtrar por CNAE na prática) ou
   pode ser recusada; **não testado, não confirmado nos dois sentidos**.
   - Também confirmei que a habilitação é **por UF**, não uma lista nacional única — cada SEFAZ mantém
     seu próprio credenciamento (SP, MS, MG, GO, CE, ES têm portais SEPARADOS). Mesmo se funcionar,
     precisaria repetir por UF (ou, no caso da SVRS, uma vez pode cobrir o cluster de ~15 UFs que ela
     serve — não confirmado, vale testar UMA UF da SVRS primeiro antes de generalizar).
4. **Hipótese #3 (variantes de `ConsCad`: `nfeCabecMsg`, IE em vez de CNPJ, `versao="4.00"`) —
   continua em aberto**, não descartada nem confirmada. Só dá pra testar com o A1 na mão. Dado o
   achado #3 acima (o gate é sobre o CNPJ do REQUISITANTE, não sobre o alvo consultado nem sobre a
   versão do layout), a expectativa agora é que nenhuma variante do corpo mude o resultado — mas fica
   registrado como não fechado.

**Novo caminho concreto, mais barato que credenciar F.D.D. Serviços numa atividade que não é dela:**
qualquer certificado A1 de um CNPJ **já habilitado a emitir NF-e em alguma UF** (ex.: um cliente
contador do próprio FiscalDock que realmente vende mercadoria) resolve a consulta de QUALQUER alvo
nessa UF — o gate é sobre quem pergunta, não sobre quem é perguntado. Não precisa ser o certificado da
própria F.D.D. nem resolver a elegibilidade dela para credenciamento voluntário.

**Decisão que falta (do Felipe, registrada como pendente, não decidida aqui):** três opções, não
mutuamente exclusivas — (a) tentar o credenciamento voluntário da F.D.D. em SP como experimento barato
(grátis, mas registra o CNPJ num sistema fiscal do estado — footprint administrativo real, mesmo se
nunca emitir NF-e nenhuma); (b) conseguir/emprestar um A1 de CNPJ já habilitado (próprio cliente do
FiscalDock que emite NF-e de verdade); (c) manter o teto atual (PR+GO grátis, resto InfoSimples paga)
e não perseguir mais essa frente agora.

## Onde reproduzir/continuar

- Certificado A1: `/var/www/html/174185779_F_D_D_SERVICOS_LTDA_63112970000107.pfx` — o agente NÃO
  lê (`root:root`, sem sudo; regra da máquina proíbe `.pfx` também). Testes rodam com o Felipe/root
  no terminal do host (não via `!` desta sessão — roda no mesmo usuário restrito do agente).
- Scripts de diagnóstico (gitignored, descartáveis, servem de referência de como montar a chamada):
  `storage/app/sintegra-kit{2,3-wsdl,4,5,6-ms,7-restantes}.sh`.
- Todo o histórico de medição, envelope fechado e tabela UF a UF: resto deste documento, a partir de
  "ESTADO" abaixo. Tratar a seção **"Recomendação"** como a conclusão em disputa, não como veredito.

---

# ESTADO — envelope técnico FECHADO. O limite real é um gate de negócio por UF. Nada construído

Hoje a fonte `sintegra` (`SintegraFonte`, slug InfoSimples `sintegra/unificada`) é a **pior taxa da
escada fiscal**: ~80% de sucesso, `610`/CAPTCHA frequente, `sintegra/es` pausado. Este doc é o
levantamento — feito em **2026-09-04, R$ 0,00**, por `curl` direto da VPS, pelo proxy BR do `.env` e,
depois, com o **certificado A1 real** (6 rodadas de teste) — de como fazer a consulta por conta
própria, via HTTPS (web service oficial) ou RPA.

**Conclusão em uma linha:** o envelope SOAP do `CadConsultaCadastro4` está **100% resolvido e
documentado** (§"Envelope técnico fechado") — mas descobrimos que boa parte das UFs recusa o pedido
não por erro de formato, e sim por **regra de negócio**: `cStat 257` "Solicitante não habilitado
para emissão da NF-e". Com o certificado atual (F. Devecchi Daige, que não é habilitado a emitir
NF-e em UF nenhuma), **2 UFs confirmadas usáveis (PR, GO)** — SP, SVRS(cluster) e MS rejeitam por
essa regra, com o envelope provadamente correto. Falta testar as UFs de implementação própria que
restam (BA, CE, ES, MT, MG) para saber se são "soltas" como PR/GO ou "travadas" como SP/MS.

---

## Contexto

### O que a `sintegra/unificada` da InfoSimples é (e não é)

Não é fonte nacional única. É um **roteador sobre ~27 raspadores por UF** — os mesmos portais
estaduais. A doc deles: *"integrada com as APIs estaduais de SINTEGRA disponibilizadas pela
Infosimples e acessa essas APIs com os parâmetros informados"*. O `uf` decide qual raspador roda.

Consequência: herda o CAPTCHA de cada portal (SP, BA, CE, PE, RJ usam reCAPTCHA/hCaptcha na consulta
pública), e a taxa agregada é a pior da escada. Aceita `pkcs12_cert`/`login_cpf` — para algumas UFs
eles já usam certificado ou login por baixo.

### O SINTEGRA nacional está esvaziando

`sintegra.gov.br` virou hub de links. MG descontinuou a consulta pública no fim de 2025 e redireciona
para o **CCC** (Cadastro Centralizado de Contribuinte). Vários estados idem. Não há "fonte nacional"
programável por trás.

---

## Recon medido — 2026-09-04

Ferramenta: `curl`. Egresso testado: VPS direta (**Hetzner / Nuremberg / AS24940** — datacenter
alemão) e proxy residencial BR do `.env` (iproyal `geo.iproyal.com:12321`, saída medida em
Ponta Porã/MS).

🔴 **ESSE EGRESSO NÃO EXISTE MAIS.** A produção migrou para Hostinger/São Paulo em 2026-09-06, e o
resultado abaixo — inclusive "SP/PR/BA dropam o SYN vindo de Hetzner" — vale como registro do que
foi medido, **não como o alcance de hoje**. Toda conclusão de rede deste recon precisa ser refeita
do host novo antes de virar decisão. O método está em
[`../egresso-e-proxies.md`](../../plataforma/egresso-e-proxies.md) §4.

### 🔴 1. O proxy iproyal bloqueia `gov.br` inteiro

| Alvo via proxy BR | Resultado |
|---|---|
| `uol.com.br` (controle) | ✅ 200 |
| `sintegra.gov.br` | ❌ 403 · header `X-Response-Origin: proxy-server` |
| `gov.br/receitafederal` | ❌ `rc=56` (conexão recusada pelo proxy) |
| `dfe-portal.svrs.rs.gov.br` | ❌ `rc=56` |
| `cadesp.fazenda.sp.gov.br` | ❌ `rc=56` |

O proxy recusa domínio de governo (filtro de ToS comum em proxy residencial). **Como todos os alvos
desta integração são `gov.br`, esse proxy não serve para SINTEGRA.** Qualquer RPA de portal estadual
precisa de outro egresso BR — ver [Infra](#infra-disponível).

### 🔴 2. O CCC deixou de ser público

Todas as rotas do CCC na SVRS redirecionam para **login gov.br**:

```
/NFE/CCC · /Nfe/CCC · /NFE/CCC?origem=2 · /Cte/CCC?origem=2 · /DFE/CCC
   → 302 → dfe-portal.svrs.rs.gov.br/Soe/Login?provider=OpenIdConnect
   → sso.acesso.gov.br/login  (usa hCaptcha: js.hcaptcha.com/1/api.js)
```

O atalho "um scraper CCC único cobrindo a cauda" **está morto**. Hoje o CCC é login gov.br + hCaptcha
— mesmo tier de dificuldade do [`cnd-federal.md`](../receita-federal/cnd-federal.md) (portal Receita, hCaptcha, nó
amd64 com navegador honesto).

### ✅ 3. `CadConsultaCadastro4` está vivo e exige o A1

Handshake TLS dos endpoints NF-e (SVRS, SP, BA…) **completa** e o servidor emite `Request CERT (13)`;
sem certificado, devolve **IIS 403 "Access is denied"**. São APIs reais com **mTLS ICP-Brasil na
camada de transporte**. `?wsdl` por GET dá 403 — normal; os WSDLs são publicados estáticos no MOC.

Cert do servidor SVRS confere: `O=PROCERGS`, `CN=*.svrs.rs.gov.br`, emissor `AC SERPRO SSLv1` sob
`ICP-Brasil`.

**Não foi possível validar campos, cobertura real nem endpoints sem o A1** — ver
[Fase 0 pendente](#fase-0-pendente-precisa-do-a1).

### 4. Alcance dos portais estaduais a partir da VPS (Hetzner)

Egresso datacenter alemão. Parte dos SEFAZ derruba no nível de rede:

| Portal estadual | Da VPS | Captcha no HTML inicial |
|---|---|---|
| RS `sefaz.rs.gov.br/consultas/contribuinte` | ✅ 200 | **reCAPTCHA** (`g-recaptcha`) |
| CE `consultapublica.sefaz.ce.gov.br` | ✅ 200 | JSF/PrimeFaces — nada (verificar lazy-load) |
| SC `sat.sef.sc.gov.br` | ✅ 200 | ASP.NET WebForms — nada (verificar) |
| MG `www2.fazenda.mg.gov.br/sol/...SERVICO_829` | ✅ 200 | nada (verificar) |
| RJ `sincad-web` | ✅ 200 (shell JS) | inconclusivo |
| **SP CADESP** | ❌ TCP timeout | web search: reCAPTCHA |
| **PR `sintegra.fazenda.pr.gov.br`** | ❌ TCP timeout | — |
| **BA `portal.sefaz.ba.gov.br`** | ❌ TCP timeout | — |

SP/PR/BA **dropam o SYN** vindo de Hetzner (bloqueio por ASN/geo). RPA dessas UFs exige egresso BR.

---

## ✅ Fase 0 — teste com o A1 real (2026-09-04, executado pelo Felipe)

Certificado: **e-CNPJ A1, F D D SERVICOS LTDA · 63.112.970/0001-07**, AC SERPRORFBv5, válido
`2026-08-24 → 2027-08-24`. Rodou local, `.pfx` da raiz — o agente não tocou nele.

**Baseline sem cert** (medido antes): SP 403, SC 403, PR e MS falha no próprio handshake TLS.

**Com o cert, rodada 1** (exatamente o kit deste doc, mesmos alvos/URLs):

| UF | HTTP | Resultado |
|---|---|---|
| **PR** | 200 | `cStat 111` "consulta com 1 ocorrência" — **cadastro completo**: IE `9100158776`, `cSit 1` (habilitado), Simples Nacional, CNAE 4930202, `dIniAtiv 2023-05-01`, `dUltSit 2024-01-26`, Cascavel/PR |
| **GO** (rodada extra) | 200 | `cStat 111`, IE `103280499`, `cSit 1`, regime NORMAL — endpoint `nfe.sefaz.go.gov.br/nfe/services/CadConsultaCadastro4` |
| SP | 500 | `soap:Fault` "Unable to handle request without a valid action parameter" |
| SC (via SVRS) | 500 | mesmo Fault |
| MS | 200 | `cStat 243` "Rejeição: XML Mal Formado" (`verAplic MS_NFe_1.1.34`) |

**A prova de que o cert foi aceito em TODAS:** 403 (sem cert) → `soap:Fault` de aplicação (com cert) é
transição de TLS aceito — o IIS só emite Fault depois de validar o certificado no handshake.
**Nenhuma UF recusou o certificado.**

**A causa do Fault de SP/SC era falta de SOAPAction** — mas o valor certo levou 3 rodadas pra achar
(ver abaixo, §"Envelope técnico fechado"). Resumo do caminho: PR/GO aceitaram um `action=` que SP e
SVRS rejeitaram; a action **correta** para SP/SVRS saiu do WSDL real (fetched com o cert já
autenticado) e é diferente da de PR/GO.

**MT e MG:** os endpoints usados foram **chute do agente, não confirmados no portal** — trataram
Fault Axis2/JAX-WS. Tratar como "endpoint não validado", não como incompatibilidade da UF.

## ✅ Envelope técnico fechado (rodadas 2-6, mesmo dia)

Depois da rodada 1, restava diagnosticar o Fault de SP/SVRS e o `cStat 243` de MS. As rodadas
seguintes (todas com o A1 real, executadas pelo Felipe/root) fecharam o envelope de vez:

**1. A action certa não é a de PR/GO.** Buscando o WSDL real (`?wsdl`, só possível DEPOIS que o cert
abre a porta — antes dava 403) apareceu:

```
soapAction="http://www.portalfiscal.inf.br/nfe/wsdl/CadConsultaCadastro4/consultaCadastro"
```

— `consultaCadastro`, **sem o prefixo `nfe`** que PR/GO aceitaram. Com essa action, SP e SVRS saíram
do Fault de transporte e passaram a devolver `cStat` de aplicação (HTTP 200).

**2. O corpo não leva wrapper de operação — é "document/bare".** O WSDL declara
`<wsdl:part name="nfeDadosMsg" element="tns:nfeDadosMsg" />` como a mensagem de entrada inteira.
Ou seja, `<nfeDadosMsg>` é o filho DIRETO do `<soap:Body>` — sem o `<nfeConsultaCadastro>` (ou
`<consultaCadastro>`) por fora que PR/GO toleram (estilo "wrapped", mais permissivo):

```xml
<soap12:Body>
  <nfeDadosMsg xmlns="http://www.portalfiscal.inf.br/nfe/wsdl/CadConsultaCadastro4">
    <ConsCad xmlns="http://www.portalfiscal.inf.br/nfe" versao="2.00">
      <infCons>
        <xServ>CONS-CAD</xServ>
        <UF>SP</UF>
        <CNPJ>07298800000180</CNPJ>
      </infCons>
    </ConsCad>
  </nfeDadosMsg>
</soap12:Body>
```

Com wrapper errado + action certa: `cStat 242` "Rejeição: Mensagem SOAP inválida". Sem wrapper (bare)
+ action certa: origem processa e ecoa `UF`/`CNPJ` de volta — mas ainda dá erro (próximo item).

**3. 🔴 O XML tem que ir SEM espaço/quebra de linha entre as tags — numa linha só.** Com o corpo
certo mas ainda formatado (heredoc bonito, indentado), veio `cStat 588` "Rejeição: Não é permitida a
presença de caracteres de edição no início/fim da mensagem ou entre as tags da mensagem" — a regra
clássica de XML da NF-e. Minificar (`sed ':a;N;$!ba;s/>[[:space:]]*</></g'`, remove todo espaço
entre `>` e `<` preservando o conteúdo) resolve. **Isso vale para qualquer chamada a qualquer serviço
da NF-e, não só este** — registrar em `SintegraWebservice` como regra de construção do XML, não como
gambiarra pontual.

**4. Com os três acertos, SP/SVRS/MS pararam de dar erro de formato — e revelaram o gate real:**
`cStat 257` **"Rejeição: Solicitante não habilitado para emissão da NF-e"**. Não é mais problema de
XML: a origem processa a mensagem inteira e recusa por REGRA DE NEGÓCIO — o CNPJ do certificado (F.
Devecchi Daige) não está credenciado para emitir NF-e. Testado em 3 alvos, todos `257`:
- SP consultando um terceiro (Usina Conquista do Pontal).
- SVRS/SC consultando um terceiro (Braspress).
- **MS — a própria UF de origem do certificado** (`ST=MS, L=DOURADOS` no subject) — testado
  consultando um terceiro E o próprio CNPJ do certificado. **Os dois deram `257` também.**

**Hipótese "UF de origem libera" REFUTADA:** nem no próprio estado do certificado a checagem
afrouxa. A regra parece ser "habilitado a emitir NF-e em algum lugar", não "habilitado na UF
consultada". PR e GO simplesmente **não implementam essa checagem** — aceitam qualquer e-CNPJ A1
válido, contribuinte ou não. SP, a SVRS inteira (que serve várias UFs pelo mesmo binário) e MS
**implementam**, e nosso certificado não passa nela.

**Conclusão prática:** o envelope está pronto e é **igual para todas as UFs** (`consultaCadastro`,
bare, minificado) — o que resta é descobrir, UF por UF de implementação própria (BA, CE, ES, MT, MG
— MT/MG com endpoint ainda não confirmado), se ela é "solta" como PR/GO ou "travada" como SP/MS. A
SVRS inteira (que atende várias UFs pelo mesmo servidor) já está classificada como travada por essa
mesma amostra (SC testado = SVRS travada).

### Ser contribuinte de ICMS importa — depende da UF

Correção do que este doc dizia antes: **não é universal.** `F. Devecchi Daige` não tem IE em lugar
nenhum do nosso banco e não está habilitada a emitir NF-e. **PR e GO não checam isso** — devolveram
cadastro completo de terceiros mesmo assim (autenticam qualquer e-CNPJ A1 válido). **SP, SVRS e MS
checam** — `cStat 257`, mesmo com o envelope comprovadamente correto (a origem processa a mensagem e
ecoa `UF`/`CNPJ`, só recusa por credenciamento). Não é a IE espeficamente que falta — é estar
"habilitado a emitir NF-e", e nem a UF de origem do certificado (MS) libera isso.

### A1 dedicado (Q1) — ainda não testado

Emitir um 2º A1 do mesmo CNPJ é permitido pela AC, mas **provavelmente não dobra cota**: o throttle
de "consumo indevido" tende a ser por CNPJ+IP, não por serial do certificado — isso é raciocínio, não
medição. **O motivo real para separar não é cota, é raio de explosão:** um bug de volume no A1 de
consultas não pode arriscar bloqueio no A1 usado para emitir NF-e da empresa.

### 🔴 Achado colateral — não é deste projeto, mas usa o mesmo cofre de certificado

`config('consultas.certificado_a1')` (`CONSULTAS_A1_PFX`/`CONSULTAS_A1_ATIVO`/`CONSULTAS_A1_SENHA`)
é uma peça **diferente** desta integração — serve para encaminhar o `.pfx` como `pkcs12_cert` **para
a InfoSimples**, em 13 fontes que hoje usam login GOV.BR (`CredencialGovBr`), e é lido também por
`SefazMgSessao` (MG CDT, mTLS direto, marcado "NO AR" em `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`)
— essa **não** passa pelo gate `.ativo`. Em produção, `CONSULTAS_A1_PFX` aponta para
`/var/www/html/certificados/sistema/fdd-moderno.pfx`, e o diretório `certificados/` **não existe**.
`CONSULTAS_A1_ATIVO=false` mascara isso para as 13 fontes InfoSimples (nascem indisponíveis, não
quebram) — mas o `SefazMgSessao` **não olha essa flag** e lê o mesmo caminho quebrado direto. Se o
MG CDT está mesmo "no ar", vale conferir se está lendo daí ou de outro lugar. **Fora do escopo deste
doc** — não mexi; só registro porque apareceu no mesmo teste. `SintegraWebservice` **não usa essa
config**: usaria seu próprio caminho de `.pfx`, dedicado (ver Q1 acima).

---

## As três camadas técnicas

| Camada | O que é | Transporte | Custo marginal | Cobertura |
|---|---|---|---|---|
| **A — `CadConsultaCadastro4`** | WS oficial NF-e de "contribuinte habilitado" | SOAP + **mTLS A1** | R$ 0 | ~15 UFs *no papel* — na prática, só as que não checam habilitação do solicitante (2 confirmadas, ~6 a testar) |
| **B — CCC (SVRS)** | Base ICMS de todos os estados | Portal HTML → **login gov.br + hCaptcha** | R$ 0 (RPA caro) | 27, mas login+captcha |
| **C — portal estadual** | Raspagem do portal SINTEGRA da UF | RPA | R$ 0 | cauda; captcha e bloqueio de IP variam |

**Campos que a Camada A devolve** (`cSit` 0/1 habilitado · `IE` · `CNPJ/CPF` · `xNome` · `xRegApur`
regime de apuração · `CNAE` · `Ender` completo · `dIniAtiv` · `dUltSit`). Paridade boa com o que
`SintegraFonte::normalizar()` já extrai. Nem toda UF preenche tudo; mínimo garantido: CNPJ/IE/razão
social/situação.

---

## Classificação UF a UF

**Fonte: MOC da NF-e + fóruns (ACBr). ⚠️ Confirmar contra a tabela de disponibilidade viva e com o
A1 na mão — a lista muda por Nota Técnica.**

### Camada A — tem `CadConsultaCadastro4` (~15) · SOAP + A1 · R$ 0 · sem captcha/login

`AC · BA · CE · ES · GO · MG · MS · MT · PB · PE · PR · RN · RS · SC · SP`

Endpoints — status real, medido em 2026-09-04 com o A1 e o envelope definitivo (`consultaCadastro`,
bare, minificado):

| UF | Endpoint | Status |
|---|---|---|
| **PR** | `https://nfe.sefa.pr.gov.br/nfe/CadConsultaCadastro4` | ✅ **USÁVEL** — cadastro completo, não checa habilitação |
| **GO** | `https://nfe.sefaz.go.gov.br/nfe/services/CadConsultaCadastro4` | ✅ **USÁVEL** — cadastro completo, não checa habilitação |
| SP | `https://nfe.fazenda.sp.gov.br/ws/cadconsultacadastro4.asmx` | 🔴 `cStat 257` — travada por habilitação |
| BA | `https://nfe.sefaz.ba.gov.br/webservices/CadConsultaCadastro4/CadConsultaCadastro4.asmx` | 🔴 `cStat 257` — travada por habilitação |
| PE | `https://nfe.sefaz.pe.gov.br/nfe-service/services/CadConsultaCadastro4` | 🔴 `cStat 257` — travada por habilitação |
| MG | `https://nfe.fazenda.mg.gov.br/nfe2/services/CadConsultaCadastro4` | 🔴 `cStat 257` — travada por habilitação (endpoint confirmado, era chute e acertou) |
| SVRS (AC/AL/AP/CE/DF/PA/PB/PI/RJ¹/RN/RO/RR/SC/SE/TO + RS) | `https://cad.svrs.rs.gov.br/ws/cadconsultacadastro/cadconsultacadastro4.asmx` | 🔴 `cStat 257` (testado com UF=SC) — mesmo servidor pras demais, não vale testar de novo |
| MS | `https://nfe.sefaz.ms.gov.br/ws/CadConsultaCadastro4` | 🔴 `cStat 257` — travada, inclusive na UF de origem do próprio certificado |
| MT | `https://nfe.sefaz.mt.gov.br/nfews/v2/services/CadConsultaCadastro4` | ⚠️ endpoint confirmado (`verAplic MT_A2RL-4.00`), mas **`cStat 215` "Falha no schema XML"** — diferente do gate 257, formato ainda não fechado, resultado indefinido |
| CE | `https://nfe.sefaz.ce.gov.br/nfe4/services/CadConsultaCadastro4` | ❓ **endpoint errado** — WSDL não respondeu |
| ES | `https://app.sefaz.es.gov.br/WsNFe/services/CadConsultaCadastro` | ❓ **endpoint errado** — WSDL não respondeu |

¹ RJ é autorizadora SVRS mas historicamente não oferece a operação — confirmar.

**Balanço depois de 9 UFs/grupos testados com o envelope definitivo: 2 soltas (PR, GO), 6 travadas
por `257` (SP, BA, PE, MG, MS, SVRS-inteira ≈ mais ~10 UFs), 1 ambígua (MT), 2 com endpoint errado
(CE, ES).** Ou seja: **a maioria das SEFAZ com este WS implementa a checagem de habilitação**, e
nosso certificado não passa nela em nenhuma. Não vale mais caçar UF por UF esperando achar mais
"soltas" — CE/ES (se o endpoint certo aparecer) e MT (se o schema fechar) são as últimas cartas
prováveis, e mesmo essas podem virar `257` como as outras 6.

### Sem `CadConsultaCadastro4` (~12) → CCC (login+hCaptcha) ou portal estadual (RPA)

`AL · AM · AP · DF · MA · PA · PI · RJ · RO · RR · SE · TO`

`RJ` é autorizadora SVRS mas **não** oferece consulta cadastro. `AM` tem infra própria (+ SUFRAMA
para zona franca). `MA` fica na SVAN.

---

## Arquitetura proposta

Espelha o padrão do [`cnd-federal.md`](../receita-federal/cnd-federal.md): caminho direto grátis + fallback pago,
trocado por um resolver, **preço no produto**, gratuidade em `capabilities.fontes_inclusas`.

```
SintegraFonte  (contrato Fonte inalterado — chave "sintegra", preço do produto)
      │
      ▼
SintegraCaminhoResolver  (decide por UF)
      ├─ UF ∈ {~15 da Camada A}   → SintegraWebservice (SOAP + A1, nó principal)      R$ 0
      └─ resto / falha real / cert recusado / 656 persistente
                                  → InfoSimples sintegra/{uf}  (fallback pago, 1x)   ~R$ 0,24
```

- `SintegraWebservice`: cliente SOAP, mapa de endpoints por UF, build/parse do XML
  `consCad`/`retConsCad`, mTLS via opção `cert`/`ssl_key` do Guzzle a partir do A1. **Envelope
  definitivo, testado e fechado (ver §"Envelope técnico fechado")**:
  - `Content-Type: application/soap+xml; charset=utf-8; action="http://www.portalfiscal.inf.br/nfe/wsdl/CadConsultaCadastro4/consultaCadastro"`
  - Corpo é `<nfeDadosMsg>` **direto** no `<soap:Body>` (sem wrapper de operação por fora) — bare, não wrapped.
  - **XML sem espaço/quebra de linha entre tags** — minificar sempre antes de enviar (`cStat 588` se não).
  - `cStat 257` = bloqueio de habilitação da UF, não bug — tratar como `INDISPONIVEL` para aquele UF, nunca como erro de implementação.
- **Certificado dedicado a consultas.** Limite de **600 chamadas / 5 min por certificado** (rejeição
  656 "consumo indevido"), compartilhado com emissão NF-e. Fila `database` já dá o throttle.
- **Origem fora do ar = gate por env sem cobrar** (`CONSULTA_SINTEGRA_WS_INDISPONIVEIS=SP,BA`,
  `timeout_por_slug`) — o WS oficial tem aviso explícito de disponibilidade inferior à dos demais.
  Mesmo padrão de `CONSULTAS_FONTES_PAUSADAS`. Nunca veredito "irregular" por timeout.
- `normalizar()` do `SintegraFonte` é reaproveitado (chaves `uf`, `inscricao_estadual`, `situacao`,
  `regime_apuracao`, `atividade_economica`, `comprovante`).
- **Se o certificado usado não for habilitado a emitir NF-e**, `SintegraCaminhoResolver` só deve
  tentar a Camada A nas UFs confirmadas soltas (hoje: PR, GO) — tentar nas travadas (SP/SVRS/MS) é
  chamada desperdiçada que sempre volta `257`, previsível sem precisar chamar.

### Se e quando um RPA de SINTEGRA for construído

Roda no nó amd64 (padrão `cnd_federal`) e precisa de **egresso BR que não filtre gov** — nem a VPS
Hetzner nem o proxy iproyal atual servem. Só depois de medir a taxa de fallback real da cauda em
produção: talvez o volume não pague o raspador.

---

## Infra disponível

| Recurso | Detalhe | Restrição para o agente |
|---|---|---|
| Certificado A1 | `/var/www/html/174185779_F_D_D_SERVICOS_LTDA_63112970000107.pfx` — e-CNPJ **63.112.970/0001-07 · F. DEVECCHI DAIGE E CIA LTDA** (o "F D D" do nome do arquivo) | `root:root`, `0600`. **`santiago` não tem leitura e não há sudo geral** — o teste da Fase 0 roda o Felipe (ou `chown` para o grupo que o agente usa). |
| Egresso BR | Servidor **Oracle Cloud 1 GB — região São Paulo** (confirmado 2026-09-04), já usado como ponto de conexão | Serve como nó de egresso do RPA da cauda **e** para reabrir o recon de SP/PR/BA (que bloqueiam a Hetzner). Endereço/credencial com o Felipe. |
| Proxy `.env` (iproyal) | `geo.iproyal.com:12321`, saída BR | **Bloqueia `gov.br`** — inútil para esta integração. |

### IE do e-CNPJ do certificado

`F. DEVECCHI DAIGE E CIA LTDA` (`63112970000107`) é o `user_1` = **Felipe** (`felipedaige@gmail.com`).
O registro "empresa própria" (`clientes` id 511) está **sem inscrição estadual** e sem dados
cadastrais — nunca houve consulta fiscal desse CNPJ (só advocacia: TJSP, participação societária).
**Não sabemos se a empresa tem IE.** Se for não-contribuinte de ICMS (provável, dado o perfil), o
cert pode ser **recusado pelas SEFAZ mais rígidas** da Camada A — SVRS e a maioria aceitam qualquer
e-CNPJ A1 válido, mas isso só o teste resolve.

---

## Recomendação

**A pesquisa técnica está no fim da linha proveitosa.** De 9 UFs/grupos testados com o envelope
definitivo, só 2 (PR, GO) não travam por habilitação — a maioria das SEFAZ que implementam este WS
exige que o solicitante seja habilitado a emitir NF-e, e o certificado disponível (F. Devecchi
Daige) não é em UF nenhuma. Continuar caçando UF por UF tem retorno decrescente: CE/ES (endpoint
errado) e MT (schema, ambíguo) são as últimas cartas, e é bem provável que também travem.

1. **A decisão que importa agora é de negócio, não técnica: vale conseguir um A1 de empresa
   habilitada a emitir NF-e** (própria ou de parceiro) para desbloquear SP/SVRS(~15 UFs)/MS/BA/PE/MG
   — a fatia de volume real? Sem isso, a Camada A do jeito que está vale só PR+GO.
2. **Construir mesmo assim, com 2 UFs confirmadas.** O ganho é imediato, o código é o mesmo não
   importa quantas UFs entrarem depois, e o envelope já está documentado e testado — 1 classe SOAP +
   entrada no resolver, baixo esforço.
3. **Fechar CE/ES/MT só se for barato** (achar o endpoint certo de CE/ES, resolver o schema de MT) —
   não vale rodada extensa de tentativa e erro dado o padrão que já apareceu 6 vezes.
4. **Não construir RPA para a cauda no MVP.** CCC agora é gov.br+hCaptcha; portais estaduais são
   heterogêneos (reCAPTCHA no RS/SP, bloqueio de IP no SP/PR/BA). Manter InfoSimples paga como
   fallback — tanto da cauda sem WS quanto das UFs travadas por `257`, cobrado 1x, igual ao
   `cnd_federal`.
5. **Não replicar os 27 raspadores da InfoSimples** — é o caminho mais caro e mais frágil.
6. **Pedir A1 dedicado a consultas** antes de ligar em produção — não por cota (não medida), por
   raio de explosão: isolar da emissão de NF-e da empresa.

---

## Gaps / perguntas em aberto

- [x] ~~Testar BA, CE, ES, PE, MT, MG com o envelope definitivo~~ — feito. **BA, PE, MG travam por
      `257`** (mesmo padrão de SP/SVRS/MS). **MT** devolveu `cStat 215` "Falha no schema XML"
      (diferente, ainda indefinido). **CE e ES** têm endpoint errado — WSDL não respondeu.
- [x] ~~`soap:Reason` completo de SP/SVRS~~ — capturado e resolvido: era action errada → wrapper
      errado → whitespace → `257` (habilitação). Não é mais gap técnico.
- [x] ~~MT/MG: endpoints~~ — MG confirmado (era chute e acertou). MT confirmado, mas com erro de
      schema ainda não fechado.
- [x] ~~MS: envelope~~ — resolvido junto com SP/SVRS. MS trava por `257`, inclusive no próprio CNPJ
      do certificado e na própria UF de origem — hipótese "UF de origem libera" **refutada**.
- [ ] **Decisão de negócio: vale conseguir um A1 de empresa habilitada a emitir NF-e?** É o único
      jeito de desbloquear SP/SVRS(~15 UFs)/MS/BA/PE/MG — a maioria do que a Camada A prometia no
      papel. Sem isso, o teto é PR+GO (+ CE/ES/MT se resolverem, mas o padrão sugere que também vão
      travar).
- [ ] **Endpoint certo de CE e ES** — se alguém for atrás, baixo custo/baixo retorno esperado dado o
      padrão de 6 travadas em 8 testadas.
- [ ] **Schema de MT** — `cStat 215`, causa não fechada; pode virar `257` ou pode funcionar.
- [ ] **A1 dedicado**: dá para um certificado só de consultas, separado do de emissão? (não é sobre
      cota — é isolar o raio de explosão da emissão de NF-e)
- [x] ~~IE do e-CNPJ do cert~~ — importa, mas depende da UF: PR/GO não checam, a maioria checa
      (`257`) mesmo sem ser sobre IE especificamente — é "habilitado a emitir NF-e".
- [ ] CE/SC/MG (portal público, não o WS): confirmar se a consulta tem captcha lazy-loaded.
- [ ] `cnd_federal`: como o nó amd64 dele alcança `gov.br` hoje (reusar o mesmo caminho de egresso).
- [ ] **Achado colateral, fora do escopo**: `CONSULTAS_A1_PFX` aponta para um caminho inexistente em
      produção — ver §"Achado colateral" acima. Confirmar se afeta o `sefaz_mg_cdt` que está no ar.

## Fase 0 — kit round 1 (✅ JÁ EXECUTADO em 2026-09-04 — resultado na §"Fase 0 — teste com o A1 real")

O agente não lê o `.pfx` (`root:root`, sem sudo). Felipe rodou o bloco abaixo (Opção A) e colou a
saída. Fica aqui só de referência/histórico — para o teste PENDENTE, ver o kit round 2 logo abaixo.

```bash
cd /var/www/html
PFX=174185779_F_D_D_SERVICOS_LTDA_63112970000107.pfx
SENHA='<senha do A1>'

# 1. extrai cert + chave (sem senha na chave, arquivos temporários)
openssl pkcs12 -legacy -in "$PFX" -clcerts -nokeys -out /tmp/a1.crt -passin pass:"$SENHA"
openssl pkcs12 -legacy -in "$PFX" -nocerts -nodes  -out /tmp/a1.key -passin pass:"$SENHA"
openssl x509 -in /tmp/a1.crt -noout -subject -dates   # confere titular e validade

# 2. envelope consCad — trocar UF/endpoint por par. WRAPPER pode variar por UF (confirmar no WSDL).
cat > /tmp/conscad.xml <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<soap12:Envelope xmlns:soap12="http://www.w3.org/2003/05/soap-envelope">
  <soap12:Body>
    <nfeConsultaCadastro xmlns="http://www.portalfiscal.inf.br/nfe/wsdl/CadConsultaCadastro4">
      <nfeDadosMsg>
        <ConsCad xmlns="http://www.portalfiscal.inf.br/nfe" versao="2.00">
          <infCons>
            <xServ>CONS-CAD</xServ>
            <UF>SP</UF>
            <CNPJ>03007331000141</CNPJ>
          </infCons>
        </ConsCad>
      </nfeDadosMsg>
    </nfeConsultaCadastro>
  </soap12:Body>
</soap12:Envelope>
XML

# 3. chama — o que importa: sai do IIS 403 e volta um <retConsCad> com <cStat>?
#    SP  : https://nfe.fazenda.sp.gov.br/ws/cadconsultacadastro4.asmx
#    SVRS: https://cad.svrs.rs.gov.br/ws/cadconsultacadastro/cadconsultacadastro4.asmx  (UF=SC, PB, RN, AC...)
#    BA  : https://nfe.sefaz.ba.gov.br/webservices/CadConsultaCadastro4/CadConsultaCadastro4.asmx
curl -sk --cert /tmp/a1.crt --key /tmp/a1.key \
  -H 'Content-Type: application/soap+xml; charset=utf-8' \
  --data-binary @/tmp/conscad.xml \
  https://nfe.fazenda.sp.gov.br/ws/cadconsultacadastro4.asmx ; echo

rm -f /tmp/a1.crt /tmp/a1.key /tmp/conscad.xml
```

### Alvos de teste (participantes reais do `user_1`, com IE — todos em UF da Camada A)

| UF | Servidor | CNPJ | IE | Razão social |
|---|---|---|---|---|
| SP | próprio SP | `07298800000180` | `450084061110` | USINA CONQUISTA DO PONTAL S/A (ATIVA) |
| SP | próprio SP | `03007331000141` | `120079527111` | MERCADO LIVRE BRASIL LTDA (ATIVA) |
| PR | próprio PR | `31683385000162` | `9100158776` | VANDERLEI ROCHA LTDA |
| MS | próprio MS | `05444853001370` | `283921331` | AGRICASE EQUIPAMENTOS AGRICOLAS LTDA (ATIVA) |
| SC | **SVRS** | `48740351012767` | `256759847` | BRASPRESS TRANSPORTES URGENTES LTDA |
| RS | **SVRS** | `92667948000113` | `0962043125` | UNESUL DE TRANSPORTES LTDA |

Rodar SP + PR + MS + (SC ou RS) cobre os quatro perfis de servidor.

## Fase 0 — kit round 2-6 (✅ JÁ EXECUTADO): diagnóstico e fechamento do envelope

Resolvido nas rodadas seguintes — a sequência real (não linear, ficou aqui como registro do método):
capturar Fault completo → descobrir a action certa lendo o WSDL (`sintegra-kit3-wsdl.sh`) → trocar o
wrapper por bare (`sintegra-kit4.sh`) → minificar o XML (`sintegra-kit5.sh`, resolveu o `588`) →
achar o gate de negócio `257` → testar a UF de origem do cert pra refutar a hipótese "UF de origem
libera" (`sintegra-kit6-ms.sh`). Os scripts ficaram em `storage/app/sintegra-kit{2..6}*.sh`
(gitignored) — servem de referência de como construir/depurar chamada a este WS, não precisam rodar
de novo.

## Fase 0 — kit round 7 (⏳ PENDENTE): as ~6 UFs de implementação própria que faltam

Testa BA, CE, ES, PE, MT e MG com o envelope definitivo — para cada uma, busca o WSDL primeiro (pega
a `soapAction` real, detecta endpoint errado/fora do ar sem gastar uma chamada de aplicação) e só
então faz a chamada de `consCad`. Script já em `storage/app/sintegra-kit7-restantes.sh`:

```bash
bash /var/www/html/storage/app/sintegra-kit7-restantes.sh '<senha do A1>'
```

Resultado esperado por UF: `cStat 257` (travada, igual SP/SVRS/MS — vai pro fallback pago) ou
qualquer outro `cStat` de aplicação, inclusive "não encontrado" (solta, igual PR/GO — vira Camada A
de verdade). WSDL vazio/curto = endpoint errado, não é veredito da UF.

## Testes (quando construir)

- `tests/Unit/...`: `SintegraCaminhoResolver` roteia UF da Camada A para o WS e o resto para o
  fallback; UF inválida / exterior continua pulando sem cobrar (regra atual de `aplicavelPara()`).
- `tests/Feature/...`: `SintegraWebservice` com WSDL/resposta fixada — parse de `retConsCad`
  sucesso, `cStat` de não-habilitado, `cStat` de UF sem serviço → fallback.
- Fixture de `610`/timeout → `INDISPONIVEL` sem cobrança.

## Decisões

- **2026-09-04** — Camada A (SOAP+A1) é a prioridade; cauda fica na InfoSimples paga. RPA de portal
  estadual só depois de medir volume. CCC descartado como atalho (virou login gov.br + hCaptcha).
- **2026-09-04** — proxy iproyal do `.env` não entra no desenho: bloqueia `gov.br`. Egresso BR do
  RPA/recon = servidor Oracle-SP.
- **2026-09-04** — **Camada A CONFIRMADA VIÁVEL** com o certificado real: PR e GO respondem cadastro
  completo, nenhuma das 5 UFs testadas recusou o cert no handshake. Próximo passo é técnico
  (SOAPAction/Fault), não mais uma dúvida de viabilidade.
- **2026-09-04** — **Envelope SOAP fechado e documentado** (action `consultaCadastro`, corpo bare
  `nfeDadosMsg`, XML minificado). O limite real de cobertura da Camada A **não é técnico, é de
  negócio**: `cStat 257` bloqueia UFs cuja SEFAZ exige que o solicitante seja habilitado a emitir
  NF-e — nosso certificado atual não é. PR/GO não checam isso; SP, SVRS (inteira) e MS checam.
- **2026-09-04** — **Testadas as UFs restantes de implementação própria: o padrão se confirmou.** BA,
  PE e MG também travam por `257` (endpoints corretos, aliás — o de MG era chute e acertou). MT deu
  um erro diferente (`215`, schema), CE e ES têm endpoint errado. De 9 UFs/grupos testados, só 2 (PR,
  GO) não travam. **A pesquisa técnica está no fim da linha proveitosa**: o que decide o tamanho real
  do projeto agora é uma decisão de negócio (conseguir A1 habilitado a emitir NF-e), não mais código
  de diagnóstico.

## 🟢 2026-09-23 — O CCC tem uma SEGUNDA porta: login SOE-RS por certificado (sem gov.br, sem hCaptcha)

Pedido do Santiago: a IE de todas (ou quase todas) as UFs pelo **CCC**. O §2 dava o CCC como "login
gov.br + hCaptcha, morto". **Está incompleto:** o gov.br é só um dos provedores do portal.

- `GET /NFE/CCC` → `302 /Soe/Login?returnUrl=%2fNFE%2fCCC&provider=OpenIdConnect` (gov.br).
- **Sem o `provider`**, `/Soe/Login` manda para o **SOE-RS** (`www.soe.rs.gov.br/soeauth`, PROCERGS),
  que oferece 5 abas: Organização, E-mail, Documento, **Certificado** e Gov.br. A aba Certificado
  ("Acesso por Certificado Digital ICP-Brasil") **não tem hCaptcha** no HTML.
- O login por certificado é por **assinatura**, não por mTLS: o `assinador-rest.js` da PROCERGS
  (`secweb.procergs.com.br/assinadorserver`) registra o pedido (`POST rest/solicita`, corpo JWT HS256
  com o `token` da página, headers `Authorization`/`Sistema: SOEAUTH`), um app Java local
  (`AssinadorFX.jar`, `com.acrs.Aplicacao`, via JNLP/OpenWebStart, websocket em
  `assinador.ac.rs.gov.br:8887` = localhost) assina com o certificado, e a página lê
  `GET rest/pos/{fingerprint}` → `certificadoXMLJWT`, que vai no campo `fxCertificadoXMLJWT` do
  `formCert` (JSF `/soeauth/logon.xhtml`).
- Medido do host novo (R$ 0): `rest/fingerprint` e `rest/solicita` respondem (`OK`); o JNLP só sai
  com **User-Agent de navegador** (sem ele, `500` vazio). O app suporta arquivo PKCS12
  (`ListPKCS12Certificate`), ou seja, o A1 em arquivo.
- ❓ **Não medido:** se a conta SOE nasce no 1º acesso por certificado (como no JUCESP) ou exige
  cadastro prévio; se o e-CNPJ da F D D enxerga o CCC depois de logado; o contrato da tela de consulta.

**Dois caminhos para automatizar, a decidir:** (1) rodar o assinador OFICIAL no `rpa-1` (Java 8 +
OpenWebStart + PKCS12, com o Chrome clicando "Certificado") — sem engenharia reversa; (2) reproduzir
o papel do app Java no servidor — exige decompilar o JAR (bloqueado nesta sessão pelo classificador
de segurança, aguarda decisão). Fallback conhecido: login humano gov.br via VNC +
`login-humano-vnc.sh encadear` com o CCC como alvo.

## 🟢 2026-11-04 — CCC estava fora desde 28/10; voltou às 01:51

Uma madrugada de diagnóstico com o Felipe no VNC. **A fonte voltou a `operacional`**, e o caminho
até lá importa tanto quanto o conserto: quatro hipóteses foram descartadas com prova, uma conclusão
intermediária estava errada, e a causa final era **uma variável de ambiente ausente**.

### O que foi descartado, com prova

| Hipótese | Medição | Veredito |
|---|---|---|
| Sessão gov.br caiu | captura de tela: `/NFE/CCC` aberto, "Usuário: FELIPE DEVECCHI DAIGE" | ❌ sessão viva |
| `puppeteer.connect` falando com API HTTP desligada | o contêiner roda `CCC_SESSAO_CENTRAL=1`; nem carrega puppeteer | ❌ outro ramo |
| Perfil ou volume perdido | perfil em `rpa-perfil-ccc`, cookies gravados a cada fechamento | ❌ íntegro |
| Catálogo de sessões errado | `cdp: consentido`, perfil correto | ❌ correto |

### A cadeia real, na ordem

1. **28/10 20:02** — uma conexão CDP esgotou o consentimento. O atendente então **cria a pausa
   humana** (`intervencao-humana.json`, sem TTL de propósito) e sai.
2. Todo start seguinte vê a pausa e sai na hora (`parou: INTERVENCAO_HUMANA`). 🔴 **É um impasse:**
   o diálogo "Permitir" só aparece com o atendente rodando, e ele se recusa a rodar enquanto a
   pausa existir. Limpar é `cli.mjs <catalogo> ccc-humano retomar-humano`.
3. Com a pausa limpa e o atendente de pé, o Chrome mostra **"Permitir a depuração remota?"**.
   ⚠️ O botão em FOCO é **Cancelar** — Enter cancela. Três tentativas do Felipe se perderam assim,
   somadas a uma **tecla Tab presa no x11vnc** (`active keyboard: waiting until all keys are up`),
   que engole os eventos de entrada até rodar `x11vnc -R clear_all`.
4. Consentido, o atendente conecta: `sessao: VIVA`, e ele atendeu 5 pedidos de prova.
5. 🔴 **Mas cada consulta falha.** Primeiro `CAPACIDADE_ESGOTADA` — o keep-alive
   (`manter.mjs --alvos ccc`, dentro do próprio contêiner) **vaza o lease** e segurava a vaga única.
   Subir `limite_tarefas` de 1 para 2 passou dessa barreira (backup:
   `catalogo.json.antes-limite-20261104`). Depois, `ABA_EM_USO`, com `/proc/locks` mostrando
   **nenhum flock** — a trava é em memória, no próprio processo.

### 🟢 A causa final: UMA VARIÁVEL DE AMBIENTE AUSENTE

Por quase uma hora a conclusão foi "impasse de consentimento sem conserto rápido". **Estava errada**,
e fica registrado o erro porque ele é instrutivo: o consentimento é real, mas não era o que mantinha
a fonte fora.

O keep-alive escolhe o transporte assim (`manter.mjs`):

```js
const ponte = process.env.RPA_INFRA_CATALOGO
  ? criarPonteManutencao({ catalogo, instancia, consentimentoMs: RPA_INFRA_CONSENTIDO === '1' ? 180000 : 20000 })
  : null;
browser = ponte ?? await conectar({ porta });   // ← sem a ponte, modo POR PORTA
```

🔴 **Sem `RPA_INFRA_CATALOGO` no ambiente, ele nem cria a ponte do serviço de sessões**: cai em
`conectar({ porta })`, que fala com a API HTTP `/json/*` — e um Chrome sem `--remote-debugging-port`
devolve **404** nela. Resultado: `SEM_CHROME` para sempre, por mais que um humano clique em
"Permitir", porque aquele caminho nunca abre websocket nenhum.

E `RPA_INFRA_CONSENTIDO=1` é o segundo detalhe: ele troca a janela de consentimento de **20 s para
180 s**. Com 20 s, o clique humano chega sempre tarde — foram três cliques perdidos antes de medir.

Comando que devolveu a fonte, de dentro do `rpa-humano-ccc`:

```bash
RPA_INFRA_CATALOGO=/estado/infra-sessoes/catalogo.json \
RPA_INFRA_INSTANCIA=ccc-humano \
RPA_INFRA_CONSENTIDO=1 \
node --env-file=/estado/govbr-manter/relato-operacional.env /estado/govbr-manter/manter.mjs \
  --manter --porta 9222 --perfil /estado/sessao/perfil --alvos ccc --intervalo 2 \
  --status-compartilhado /estado/govbr-manter/espelho-pos-reboot.json
```

Conectou na primeira tentativa: `[manter] ccc=VIVO · relato ok`, `vivoDesde: 2026-11-04T04:51:20`,
`falhaDesde: null` — e **`ccc_ie` voltou a `operacional`**. Prova de negócio antes disso: consulta do
nosso CNPJ devolveu *"Contribuinte não localizado no CCC"*, que é resposta válida, não erro.

### ⚠️ O que ficou frágil, e precisa de dono

1. 🔴 **Esse keep-alive é processo à mão, criado em 30/10, e não está em receita nenhuma.** Morre no
   próximo reboot e ninguém saberá religá-lo — foi exatamente o que aconteceu em 28/10. Enquanto não
   entrar no religador ou no `cmd` do contêiner, a fonte depende de alguém lembrar deste bloco.
2. **`limite_tarefas` subiu de 1 para 2** no catálogo (backup: `catalogo.json.antes-limite-20261104`),
   porque o keep-alive **vaza o lease** e segurava a vaga única. A correção certa é não vazar.
3. **A pausa humana não tem TTL de propósito**, e o atendente a cria sozinho quando o consentimento
   esgota. Isso forma um **impasse real**: o diálogo só aparece com o atendente rodando, e ele se
   recusa a rodar com a pausa de pé. Saída: `cli.mjs <catalogo> <instancia> retomar-humano`.
4. A **segunda porta do CCC, por certificado A1** (§"2026-09-23"), continua valendo como caminho sem
   gov.br, sem captcha e sem consentimento — e dispensaria os três pontos acima.

## Log de progresso

- **2026-09-04** — Recon Fase 0 (R$ 0). Medido: iproyal bloqueia gov.br; CCC exige login gov.br +
  hCaptcha; `CadConsultaCadastro4` vivo com mTLS A1; VPS Hetzner alcança RS/CE/SC/MG/RJ mas SP/PR/BA
  dropam o SYN. Classificação UF a UF e arquitetura proposta registradas. Nada construído.
- **2026-09-04** — Confirmado: egresso BR = Oracle Cloud **região SP**. Cert A1 é do `user_1`
  (Felipe), CNPJ `63112970000107` (F. Devecchi Daige) — **sem IE registrada** no banco; agente não lê
  o `.pfx` (`root:root`). Kit de teste do A1 escrito para o Felipe rodar, com 6 alvos reais (SP, PR,
  MS, SC, RS) tirados dos 236 participantes do `user_1` que têm IE.
- **2026-09-04** — Felipe rodou o kit (Opção A, sem expor o `.pfx` ao agente). **Resultado: cert
  aceito em todas as UFs testadas.** PR e GO devolveram cadastro completo (`cStat 111`); SP e SC
  (SVRS) ficaram em `soap:Fault` por falta de SOAPAction; MS devolveu `cStat 243` (XML mal formado).
  Achado colateral fora de escopo: `CONSULTAS_A1_PFX` aponta para caminho inexistente em produção,
  config compartilhada com 13 fontes InfoSimples (dormentes) e com `SefazMgSessao`/MG CDT (ativo, não
  gateado por `.ativo`) — não mexido, só registrado.
- **2026-09-04** — Rodadas 2-6 no mesmo dia (root, via terminal do host — não via `!` desta sessão,
  que roda no mesmo usuário restrito do agente e bateu no mesmo `Permission denied`). Scripts viraram
  arquivo em `storage/app/` (gitignored) em vez de colados inline — colar bloco longo direto no
  terminal estava corrompendo linhas longas (reflow), o que gerou 2 rodadas perdidas com
  `syntax error`. **Fechado**: action certa é `consultaCadastro` (achada lendo o WSDL, só possível
  depois que o cert abre a porta); corpo é `nfeDadosMsg` bare, sem wrapper de operação; XML precisa
  ir minificado (sem espaço entre tags) ou `cStat 588`. Com os três acertos, SP/SVRS/MS pararam de
  dar erro de formato e revelaram `cStat 257` "solicitante não habilitado para emissão da NF-e" —
  testado inclusive na UF de origem do certificado (MS) e com o próprio CNPJ do certificado como
  alvo: **os dois deram 257 também**, refutando a hipótese de que a UF de origem libera. Conclusão:
  Camada A tem 2 UFs usáveis confirmadas (PR, GO) com este certificado.
- **2026-09-04** — Kit round 7 rodado: BA, PE, MG também travam por `257` (mesmo padrão); MT deu
  `cStat 215` (schema, causa não fechada); CE e ES têm endpoint errado (WSDL não respondeu). Balanço
  final do dia: **9 UFs/grupos testados com o envelope definitivo, 2 soltas (PR, GO), 6 travadas por
  `257`, 1 ambígua (MT), 2 com endpoint a corrigir (CE, ES).** Decisão registrada: continuar caçando
  UF por UF tem retorno decrescente — o que abriria o resto (SP, SVRS/~15 UFs, MS, BA, PE, MG) é
  conseguir um certificado A1 de empresa habilitada a emitir NF-e, decisão de negócio do Felipe, não
  mais investigação técnica. Nenhum código do produto construído ainda; só os scripts de diagnóstico
  em `storage/app/sintegra-kit*.sh` (gitignored, descartáveis).
- **2026-09-04** — Pedido do Santiago: achar o erro do handoff anterior. Investigação por pesquisa
  pública (sem A1, sem chamada às SEFAZ): **3 das 6 hipóteses do handoff fechadas.** Convênio 57/95 é
  troca de arquivo/mídia magnética trimestral, nunca foi webservice de consulta — não existe SINTEGRA
  separado do `ConsCad`. CCC-consulta via webservice segue sem evidência (só portal HTML com login
  gov.br+hCaptcha, já morto). **Achado principal:** `cStat 257` checa o CNPJ do certificado (extensão
  `otherName` do TLS) contra o **credenciamento de emissor de DF-e daquela UF**, não contra "é
  contribuinte de ICMS pleno" — SP, MS, MG, GO, CE, ES têm portal de **credenciamento voluntário**
  self-service (só com A1). Mas o CNAE da F.D.D. Serviços (`6203-1/00`, TI pura, sem IE em lugar
  nenhum, checado via `minhareceita.org` grátis) não é o perfil-alvo desses programas (miram MEI/
  produtor rural) — elegibilidade **não testada**. Habilitação confirmada como **por UF**, não lista
  nacional única. Caminho alternativo mais barato registrado: A1 de QUALQUER CNPJ já habilitado
  resolve consulta de QUALQUER alvo (gate é sobre quem pergunta). Três opções levantadas para o
  Felipe decidir (credenciar F.D.D. em SP / conseguir A1 de cliente já habilitado / manter teto
  PR+GO) — nenhuma executada, decisão pendente. Ver seção "🟢 ATUALIZAÇÃO" para o detalhe completo.
- **2026-09-23** — CCC tem login SOE-RS por certificado (assinador PROCERGS), fora do gov.br e sem
  hCaptcha. Fluxo REST do assinador mapeado até o JNLP; decompilar o `AssinadorFX.jar` ficou
  bloqueado, decisão pendente. Ver seção "🟢 2026-09-23".
- **2026-09-23** — Sonda em contêiner SEPARADO (`oficialdata-rpa:ccc-probe` = imagem do RPA + Zulu 8 FX
  + xdotool; `rpa-1` intocado). Sem certificado: login SOE → aba Certificado → Entrar abre o modal do
  assinador ("Autenticar com Nova Tecnologia (Recomendada)" / "Compatível com Java 8 até a 441"),
  **sem captcha em nenhum ponto**. `assinador.ac.rs.gov.br` resolve para `127.0.0.1` no DNS público.
  O passo seguinte (rodar o `AssinadorFX.jar` com o A1 montado) ficou bloqueado pelo classificador de
  segurança do agente — precisa de liberação explícita do Felipe.
- **2026-09-24** — CCC entrou como alvo `ccc` do `govbr-encadear.mjs` (autenticado = estar em
  `/NFE/CCC`, porque sem sessão o portal sempre redireciona; `manter` = a própria tela). Teste em
  `docker/rpa/testes/govbr-encadear.test.js`. Vai pelo STDIN, sem rebuild nem restart do `rpa-1`.
  Falta a 1ª rodada com login humano: `login-humano-vnc.sh encadear --rotulo govbr --alvos eproc,ccc`
  logo depois do login no VNC. A sonda do assinador SOE (`ccc-probe`) foi desmontada; rodar o
  `AssinadorFX.jar` segue bloqueado pelo classificador e depende do Felipe rodar com `!`.
- **2026-09-24** — 🟢 **CCC ABRIU pelo SSO encadeado** (login humano no VNC `govbr` + `encadear --alvos
  ccc` → `AUTENTICADO`, usuário "FELIPE DEVECCHI DAIGE"). Tela sem captcha: `POST /Nfe/Ccc` com
  `CodUf` (27 UFs), `Ambiente=1`, `TipoInscrMf=1` (CNPJ) · `2` (CPF) · `3` (estrangeiro), `CodInscrMf`,
  botão `#BtnPesquisarCodInscrMf`; ou busca por `CodIe`. Consultas reais, R$ 0, ~2,5 s cada, IE +
  situação + tipo + DF-e habilitados + endereço: SP (P PLAS, IE `105506330112` = a da base), MG (CEMIG
  `620021600057`), RJ (Petrobras `81281882`), BA (Braskem `1027389`), SC — **as UFs que davam `257` no
  `CadConsultaCadastro4`**. Há ainda a aba "Mesmo CNPJ em todas as UF". Sessão do CCC entrou no
  keep-alive (`manter --alvos jucees,jucemg,ccc`, 10 min); o relato ao Laravel passou a filtrar só
  juntas (`montarRelato`), porque o `ccc` fazia o endpoint das juntas recusar o corpo inteiro (422).
  **Falta medir quanto a sessão do CCC sobrevive** (`manter-status --rotulo govbr`).
- **2026-09-24** — 🟢 **Botão "Consultar IE" no ar (só admin; demais veem "Em breve").** Arquitetura sem
  restart e sem o cookie sair do Chrome: Laravel `CccConsultaService` grava pedido em
  `storage/app/private/rpa/ccc/pedidos/<uuid>.json` → `ccc-atendente.mjs` (processo no `rpa-1`, subido
  por `login-humano-vnc.sh atendente --rotulo govbr`) consulta na aba logada e grava
  `respostas/<uuid>.json`; batimento em `rpa/ccc/status.json` (90 s sem batimento = indisponível).
  E2E real: SP `105506330112` e MG `620021600057` em ~3 s; CNPJ inexistente → `nao_encontrado`.
  Exportar o cookie para o Laravel foi recusado pelo classificador de segurança — e o desenho por
  fila é melhor por isso mesmo. **Operação:** sessão caiu (resposta `sessao_expirada` ou botão
  "fora do ar") → login humano no VNC `govbr` + `encadear --alvos ccc`; restart do `rpa-1` mata
  Chrome, `manter` e `atendente` — subir os dois de novo.
- **2026-09-24** — 🟢 **`ccc_ie` no catálogo de consultas** (grupo "Cadastro e certidões fiscais", ao
  lado do `sintegra`), em **janela de admin** (`advocacia.fontes_janela_admin`) e **R$ 0**
  (`advocacia.precos.ccc_ie`; preço de venda a decidir). `CccInscricaoEstadualFonte` + `CccProvider`
  (`ProviderResolver` `ccc`); `pronta()` = atendente batendo; sessão caída = `fatal` (sem retry — não
  volta sem login humano); IE do CCC é o 1º candidato do `AtualizarFichaCadastralService`. Fonte de
  DADO (`FonteSemVeredito`). **Alerta:** `ccc` entrou em `JuntasSessaoVigia::JUNTAS` — queda ou
  silêncio do keep-alive avisa admin por e-mail/Telegram com o passo do `atendente`. Config cacheado
  em app/worker/scheduler + `queue:restart` (PIDs conferidos).
- **2026-09-24** — Lote 764 (CNPJ 05620523000235, filial em Rio Brilhante/MS): o CCC devolveu **2 IEs
  habilitadas** na mesma UF — `283269480` (Substituto Tributário) e `288437152` (Produtor Rural). A
  escolha da "IE principal" empatou e ficou a de ST, a primeira da tabela. Corrigido: ordem
  habilitada > Normal > Produtor Rural > demais > Substituto Tributário (`CccConsultaService::peso`),
  e a mensagem/botão passam a listar todas as IEs quando há mais de uma.
- **2026-09-24** — **Regra de gravação da IE (decisão do Felipe):** o CCC só grava no cadastro quando é
  INEQUÍVOCO — uma IE habilitada, ou uma só "IE Normal" entre várias (`CccConsultaService::inequivoca`).
  Ambíguo (ex.: produtor rural + substituto tributário) → nada é gravado; o resultado marca
  `multiplas_ies` + `ie_sugerida` e a ficha lista cada IE com "Usar esta" (grava pelo endpoint de
  inscrições). Motivo: para advogado cada IE é informação (atividade, débito de ICMS por inscrição) e
  a "certa" depende do uso. Participante #5659 limpo (tinha recebido a de ST pelo lote 764).
- **2026-09-24** — Card próprio no resultado (`ResultadoDetalhePresenter::blocoCccIe`), porque no genérico
  o lote 765 listava as duas IEs em texto corrido e não dizia qual usar. Agora: chip/título
  **"IE <sugerida>"** (azul — fonte sem veredito), 1º item "IE sugerida", "Gravada no cadastro" e a
  lista de todas as IEs em ordem de preferência com o papel de cada uma (coluna "Observação"). A
  mensagem abre com a resposta (quantas IEs e qual a sugerida), antes do corte do card.


## Vigilância e contrato revalidados — 15/10/2026

`govbr-encadear` exige agora, além de `/NFE/CCC`, os campos `CodUf`, `CodInscrMf` e o botão `BtnPesquisarCodInscrMf`; página de erro na mesma URL não prova autenticação. `/Erro/NivelGovBrInsuficiente` é `ACESSO_RECUSADO` imediato. Mesmo vigia distingue sessão e processo do atendente. Revalidado sem documento/POST de pesquisa.

Detalhes e pendências na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

### Recuperação sem consulta após login humano — 15/10/2026 23:10 BRT

Depois de refazer o login, a sessão foi reutilizada em aba temporária: `/NFE/CCC` com `CodUf`, `CodInscrMf` e `BtnPesquisarCodInscrMf`. A página anterior dizia exigir conta prata ou superior; operador informou conta ouro. Monitor `VIVO` desde 01:41 UTC de 16/10 (22:41 BRT de 15/10).

Havia bloqueio circular: o atendente só atualizava `sessao` após uma consulta, mas o Laravel recusava enfileirar consultas enquanto `sessao=EXPIRADA`. Agora cada batimento de 30s reaproveita o resumo já existente de `govbr-manter`, apenas a chave `ccc`, com leitura de no máximo 10min e posterior à última consulta: `VIVO` → `VIVA`; `CAIU`/`ACESSO_RECUSADO` → `EXPIRADA`. Arquivo ausente/ilegível, sinais antigos/futuros/técnicos e outras fontes não mudam o estado. Não cria nova sondagem à origem nem transforma falha em resultado vazio.

Atualizado somente o atendente ocioso, conferindo PID e fila sem consulta em andamento. Ambos os batimentos ficaram `VIVA`; `atendenteVivo()` e `pronta()` verdadeiros. Navegador/container não reiniciados. Testes de recuperação, nova queda, isolamento por fonte, frescor e precedência da consulta: 9 casos CCC; regressão manter/encadear: 16+16. Sem novo CPF/CNPJ consultado; prova integral da consulta e expiração real permanecem fora deste smoke.

### Contrato de tabela e smoke real — 16/10/2026

Consulta gratuita autorizada pelo operador, CNPJ empresarial de homologação `61301776000136`, SP: o caminho Laravel → arquivo de pedido → atendente → CCC respondeu em 4,04s, mas o seletor abrangente também leu tabelas internas de detalhes/histórico. Corrigido para `table#ListaContribuintes`, cabeçalho exato de oito colunas e somente linhas/células diretamente pertencentes à tabela principal. Linhas de expansão com colspan e tabelas aninhadas não são contribuintes. Linha malformada, UF/documento incompatíveis e contrato desconhecido viram erro, nunca ausência.

Correção validada primeiro contra a resposta já aberta e, depois da atualização exclusiva do atendente ocioso, pelo mesmo caminho real: 03:16:51 UTC (00:16:51 BRT), `sucesso`, exatamente um registro, IE `105506330112`, Normal, Habilitado, NFe, 3,52s. Sem reinício do navegador/container, emissão, consulta paga, solver ou mensagem externa de teste. Onze testes Node do atendente e onze PHP do contrato (49 asserções) aprovados. CPF, outras UFs e expiração real não retestados.
