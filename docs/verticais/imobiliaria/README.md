---
status: em-andamento
atualizado: 2026-09-09
owner: Felipe
tags: [verticais, imobiliaria]
---

# Vertical Imobiliária — dossiê de certidões para compra, venda e locação

> **Status:** em andamento — persona, kits, landing, painel imobiliário, visualização de matrícula
> e certidão de inteiro teor estão em código; autorização de locação, IPTU e expansão de cobertura
> continuam pendentes.
> **Owner:** Felipe
> **Backlog:** [`../../backlog.md`](../../backlog.md)
> **Pais:** [`../advocacia/`](../advocacia/README.md) (motor, gates, rito de plugar fonte) ·
> [`../../provedores/infosimples/`](../../provedores/infosimples/README.md) (contratos)
> 📌 **Os dois checklists reais de um cliente** são rastreados linha a linha, e é ali que está a
> lista de trabalho de cada frente com o placar do que já entrega:
> [`anexo-imovel-sp.md`](anexo-imovel-sp.md) (planilha `Lista Padrão Imóvel Urbano SP.xlsx` — o
> IMÓVEL) e [`anexo-antecessores-sp.md`](anexo-antecessores-sp.md) (planilha
> `Lista Padrão Antecessor(es) SP.xlsx` — o VENDEDOR e os donos anteriores).
>
> **Não duplicar:** as fontes do LADO IMÓVEL (ARISP, IPTU SP, rural) já têm dono —
> [`../advocacia/expansao-endpoints-sp-brasil.md`](../advocacia/expansao-endpoints-sp-brasil.md)
> §F4/F6/F7. Este doc é sobre **ICP, empacotamento e kits**, não sobre endpoint novo.

## Contexto

O vertical advocacia provou que o motor de consulta à la carte vende por fonte, sem plano. A
pergunta desta spec é se o mesmo motor atende **imobiliária e proprietário de imóvel**.

Resposta curta: sim, e a v1 **não precisa de endpoint novo** — 14 das fontes já ATIVAS respondem a
pergunta que trava uma escritura. O que estava sendo tratado como "vertical imóvel" (matrícula,
IPTU, ficha cadastral do imóvel) é a parte **bloqueada** e a que menos decide o negócio.

### O comprador é a imobiliária, não o proprietário

| | Proprietário | Imobiliária |
|---|---|---|
| Frequência | 1 imóvel a cada 5–10 anos | várias transações/mês |
| LTV | uma transação | recorrente |
| Churn após uso | ~100 % | baixo |
| Equipe | não | sim (já temos multiusuário) |
| Papel no produto | convidado/pontual da imobiliária | **assinante** |

Proprietário não sustenta SaaS: CAC de aquisição direta não paga uma venda única. Ele entra como
usuário convidado pela imobiliária, ou como compra avulsa por saldo — nunca como plano próprio.

### Por que o motor atual serve

Imobiliária com carteira de clientes é o **mesmo shape** de contador com carteira de CNPJs. Já
existe: `Cliente` + `Participante` (carteira), equipe/assentos, saldo em R$, `consulta_kits` com
desconto, tabela `certidoes` com validade + alertas 15/7/1 + re-emissão em 1 clique,
`users.persona` com sidebar subtrativa. Nada disso precisa ser construído.

## Proposta de valor

**O risco que mata uma compra e venda é fraude à execução — e ele vive no CPF/CNPJ do vendedor, não
na matrícula.** Vendedor com execução em curso transforma o comprador em réu de embargos anos
depois. É exatamente o que as fontes já ligadas enxergam.

Comparativo do serviço substituído: despachante cobra **R$ 150–400** pelo pacote de certidões da
escritura e leva **dias**. Nosso custo InfoSimples do mesmo pacote é **~R$ 3,00**.

## Fluxos

### Kit 1 — "Due Diligence do Vendedor" (compra e venda)

Todas ATIVAS hoje. Vendedor PJ:

| Fonte | O que responde |
|---|---|
| `cadastro` (grátis) | situação cadastral, sócios, CNAE |
| `cnd_federal`, `cnd_estadual`, `cnd_municipal` | tributário nas 3 esferas |
| `pgfn_devedores`, `pge_sp_divida_ativa`, `pref_sp_cadin` | dívida ativa e inadimplência |
| `tjsp_primeiro_grau`, `tjsp_segundo_grau` | **execuções e ações cíveis — o sinal de fraude à execução** |
| `certidao_trf`, `certidao_stj` | esfera federal |
| `cndt`, `ceat_trt` | trabalhista (sucessão e penhora) |
| `improbidade`, `ceis`, `cnep` | integridade do vendedor PJ |

⚠️ **Vendedor PF perde 4 fontes** — `cnd_estadual`, `cnd_municipal`, `ceat_trt` e
`pge_sp_divida_ativa` são PJ-only hoje. No residencial, a maioria dos vendedores é PF, então o kit
PF é outro conjunto: `cadastro_pf`, `cnd_federal`, `cndt`, `certidao_stj`, `certidao_trf`,
`certidao_mpf`, `pgfn_devedores`, `pge_sp_cndt`, `mte_certidao_debitos`, `tjsp_primeiro_grau`,
`tjsp_segundo_grau`, `improbidade`, `ceis`, `cnep`, `pref_sp_cadin`. **Dois kits, não um.**

### Kit 2 — "Locação — Inquilino" (PF)

`cadastro_pf`, `cnd_federal`, `cndt`, `pgfn_devedores`, `tjsp_primeiro_grau` (ação de despejo e
execução anteriores), `pref_sp_cadin`, `cenprot_sp_protestos`.

✅ **Protesto entrou (2026-07-29, commit `47c3d3d`):** `cenprot_sp_protestos` está em
`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`, PF+PJ, R$ 1,00, timeout próprio de 240 s
(`INFOSIMPLES_TIMEOUT_CENPROT_SP`). O kit de locação **não é mais incompleto por construção — em
SP**. Fora de SP continua sendo: a irmã nacional `protestos` (IEPTB) segue em
`CONSULTAS_FONTES_PAUSADAS` porque a origem está fora do ar, e não há substituta.

🔴 **`antecedentes_pf` e `mandado_prisao` NÃO entram no kit de locação.** Antecedente criminal não
tem base legal para triagem de inquilino; vender isso é passivo, não feature.

### Fase 2 — lado imóvel (matrícula e inteiro teor operacionais; IPTU segue bloqueado)

Matrícula/ônus reais (RI Digital do ONR), IPTU e ficha cadastral do imóvel. Fontes e bloqueios estão
mapeados em `../advocacia/expansao-endpoints-sp-brasil.md` §F4/F6/F7. O que esta spec acrescenta é o
enquadramento: ver "Decisões em aberto" nº 1.

🔴 **Mudança de status (2026-08-07, prioridade declarada ALTÍSSIMA):** a §F6 saiu do bloqueio. Os
termos do portal **não proíbem intermediar** — as cláusulas de revenda e de robôs são escopadas em
outros serviços (CNM e "Validar Certidão"), e certidão de imóvel é pública (Lei 6.015/73 art.
16-17). Modelo: **conta PJ do OficialData compra e revende**; o cliente não cria conta em lugar
nenhum. Isso muda esta spec em dois pontos: o emolumento **passa pelo nosso saldo** (ledger,
cobrança antes de protocolar, sem estorno pós-ato) e a margem vai na **taxa de serviço**, com o
emolumento como repasse — nunca como receita, sob pena de ISS+PIS/COFINS+IRPJ sobre dinheiro de
terceiro.

✅ **Estado verificado em 2026-08-16:** `RegistradoresMatriculaFonte` e
`RegistradoresCertidaoFonte` integram cotação por cartório, cobrança dinâmica, fila, protocolo,
acompanhamento e download. A landing pode vender os dois fluxos, desde que mantenha as ressalvas:
visualização não tem fé pública; inteiro teor é documento oficial; preço e prazo variam por
cartório; disponibilidade depende da cobertura RI Digital/ONR.

⚠️ **O que isso faz com o preço do kit:** as fontes atuais custam R$ 0,20–0,26; a certidão de inteiro
teor custa R$ 50–100 de emolumento (tabela estadual, art. 236 CF / Lei 10.169/2000). O kit de
R$ 3,00 não absorve. Desenho: **visualização de matrícula na triagem** (emolumento menor, sem fé
pública, responde dono/ônus/penhora/área) e **inteiro teor só quando o negócio avança**.

## Gaps / Plano de fases

- [ ] **F0 — as duas perguntas de R$ 0** (fazer ANTES de qualquer código):
  - [ ] `pref/sp/sao-paulo/dados-imovel` — a credencial `login_cpf`/`login_senha` precisa ser do
        **proprietário**? **PROBE PRONTO: `php artisan consulta:probe-dados-imovel --force`**
        (`ProbeDadosImovelCommand`, SQL default de edital público, não persiste, PII só como
        contagem). `200` = credencial de sistema escala → investigação; `608` de permissão →
        autosserviço com credencial por cliente.
        - ✅ **O pré-requisito que a spec assumia NÃO existe.** Duas rodadas em 2026-07-30 provaram
          que **não precisamos criar conta em `notcertiptu`**: o painel expõe `login_cpf` **e**
          `login_cnpj`, e o portal da Prefeitura aceita **login GOV.BR** (escopos `sw:govbr` em
          `pmspauth.prefeitura.sp.gov.br`) além da Senha Web própria. Usamos a credencial GOV.BR de
          sistema que já está no `.env` e ela **não foi recusada**.
        - ⏸️ **Resultado inconclusivo: `609` não billable nas 2 tentativas** (~05h SP, mesma
          indisponibilidade das outras 4 fontes testadas na mesma madrugada). O informativo é o que
          NÃO veio: **sem `603`** (endpoint já habilitado na nossa conta InfoSimples — não há
          formulário pendente) e **sem `608`**. Falta só rodar em horário comercial.
        - ⚠️ Se o caminho virar Senha Web em vez de GOV.BR: a Prefeitura a define como *"individual e
          intransferível"* e diz que ela **constitui a assinatura eletrônica** do titular. Não pedir a
          Senha Web pessoal de ninguém — o caminho corporativo é a **Senha Web PJ**, criada pelo
          representante legal e vinculada ao CNPJ.
  - [x] `junta-comercial/sp/{ficha,completa,nire-socio}` — **RESPONDIDA 2026-07-29 pela F3 do
        vertical advocacia: a JUCESP EXIGE login**, mas roda com a **credencial de sistema** (não
        precisa ser do titular), então escala. `JucespFichaFonte` e `JucespNireSocioFonte` estão em
        código com smoke; a ficha por NIRE virou ação explícita de R$ 0,50 no card da consulta
        (commit `c7c5ccb`). Ambas seguem **gated**. Detalhe:
        [`../advocacia/expansao-endpoints-sp-brasil.md`](../advocacia/expansao-endpoints-sp-brasil.md) §F3.
        ⚠️ Medição de 2026-07-30 (3 smokes, R$ 0,78): **1 em 4 CNPJs entrega a ficha direto** — não
        prometer cobertura societária como se fosse determinística.
- [x] **F1 — v1 sem endpoint novo: CÓDIGO ENTREGUE 2026-07-30** (não commitado; **seeder ainda não
      rodado**). `imobiliaria` em `User::PERSONAS` e `VISOES`; `VISOES_LABEL` virou fonte única do
      seletor da sidebar (o blade repetia a lista e divergia de `VISOES`); `veContencioso()` →
      `fiscalColapsado()` + `VISOES_SEM_FISCAL` (imobiliária herda o FISCAL colapsado do advogado);
      **4** kits no `ConsultaKitSeeder` (`firstOrCreate` por slug — nunca sobrescreve edição do
      admin). Todas as fontes validadas contra `pronta()`/`aceitaPessoa()` reais antes de entrar.
      - 🔴 **Correção de rota no meio da F1: kit nacional NÃO carrega fonte de SP.** A primeira
        versão dos kits copiou as listas desta spec, que são paulistas. As fontes de SP
        (`tjsp_*`, `pge_sp_*`, `pref_sp_cadin`, `cenprot_sp_protestos`) **não sobrescrevem
        `aplicavelPara()`** — herdam `true` e RODAM E COBRAM para alvo de qualquer UF, devolvendo
        "nada consta" porque o alvo não litiga em São Paulo. Falso negativo a preço cheio, o defeito
        que tirou o `trf2_processos` do ar.
      - **O gate não pode ser por UF do alvo:** quem mora na Bahia pode ser executado em São Paulo,
        e bloquear por UF esconderia achado real. A correção é de EMPACOTAMENTO.
      - Kits: `imobiliaria-vendedor-pj` (12 fontes) · `imobiliaria-vendedor-pf` (11) ·
        `imobiliaria-locacao-inquilino` (4) · **`complemento-sao-paulo`** (6, transversal aos três
        verticais — quem sabe que o negócio é paulista escolhe).
      - [ ] Rodar `php artisan db:seed --class=ConsultaKitSeeder` em produção.
      - [x] Landing/labels — **ATUALIZADA 2026-08-16**: `/solucoes/imobiliarias` publicada com o
            dossiê do vendedor PJ/PF, visualização de matrícula e certidão de inteiro teor já
            operacionais; IPTU permanece explicitamente fora. Persona `imobiliaria` segue no cadastro
            (`?persona=` vindo do CTA). Ver [`../../comercial/landing/solucoes-por-vertical.md`](../../comercial/landing/solucoes-por-vertical.md).
            A página **não** cita kit por nome enquanto o seeder não rodar, e **não** vende
            locação/inquilino enquanto a F2 (autorização do titular) estiver aberta.
- [ ] **F2 — autorização do titular (LGPD):** artefato de autorização assinada por pessoa
      consultada em locação, com retenção. Ver "Limites duros".
- [x] **F3 — protesto: JÁ ENTREGUE.** `cenprot_sp_protestos` subiu em 2026-07-29 (commit `47c3d3d`)
      pela frente advocacia, antes desta spec ser lida. Nada a fazer aqui — só usar no kit.
- [ ] **F4 — lado imóvel:** conforme o resultado de F0 nº 1. Inventário do que falta abaixo.

### Inventário — o que do lado imóvel NÃO está integrado (2026-07-30)

Índice de ponteiros, não re-spec: o dono do plano continua sendo
[`../advocacia/expansao-endpoints-sp-brasil.md`](../advocacia/expansao-endpoints-sp-brasil.md).

| Bucket | Slugs | Bloqueio real | Onde |
|---|---|---|---|
| Matrícula e ônus reais (RI Digital do ONR) | `registradores/{matric,certid}/{pedido,download,recibo}`, `matric/lista`, `info-conta` | ✅ **OPERACIONAL** — conta de sistema (⚠️ ainda a PESSOAL, de terceiro; a PJ com e-CNPJ existe desde 2026-09-12 e está desligada até o saldo daquela acabar — [rpa/onr-ridigital.md](../../provedores/onr/onr-ridigital.md) §2.6), cotação e preço antes da confirmação, cobrança dinâmica, fila própria, acompanhamento e entrega em duas etapas. Cobertura, prazo e emolumento variam por cartório | §F6 |
| Ficha do imóvel urbano SP | `pref/sp/sao-paulo/dados-imovel` | aberto no catálogo; falta conta em `notcertiptu` + decisão de retenção (`contribuintes[].cpf` é PII) | §F7 |
| IPTU SP | `pref/sp/sao-paulo/{iptu,debitos-iptu,iptu2via}` | 🔒 restritos = `603`, exige habilitação da conta InfoSimples | §F7 |
| Qual cartório registra o imóvel | `onr/mapa-registro-imoveis` | entrada por CAR/endereço, não por documento — depende da UX da F4 | §F4 |
| Imóvel da União | `sefaz/spu/dados-imoveis`, `sefaz/spu/certidao-imoveis` | **nenhum** — parte de documento; é a de menor atrito da F4 | §F4 |
| Rural complementar | `sncr/imoveis`, `car/demonstrativo`, `car/demonstrativo-pdf` | entrada por código de imóvel | §F4 |

Já **integrado** do lado imóvel (rural, todas partem do CPF/CNPJ do titular): `sigef_parcelas`,
`car_imovel`, `cafir_imovel`, `nirf_imovel`, `sncr_ccir`.

**Bloqueio transversal da F4:** o picker de alvo só aceita CPF/CNPJ. Fonte que parte de SQL/código
de imóvel precisa de input novo — spec própria em `docs/consultas/`, ainda não escrita. O padrão de
contorno já existe (`advocacia.requisitos_alvo`, como `pref_sp_valor_referencia` e o `ano` do
IBAMA): o alvo segue sendo o documento e o imóvel entra como requisito. Sem o requisito a fonte fica
INDISPONÍVEL — não chama e não cobra.

**Teto de escopo:** nenhum endpoint novo até um cliente imobiliária pagar. Vertical advocacia está
2/8 na F2 e com F3–F7 abertas; abrir um terceiro vertical antes do segundo vender é como se
acumulam três produtos meio-prontos.

## Limites duros

1. **Não existe bureau de crédito na InfoSimples.** Reverificado em 2026-07-30 contra
   `docs/infosimples.md`: **zero ocorrência** de `serasa`, `spc`, `boavista`, `quod`, `bureau`,
   `score` ou `credito` nos 810 slugs. A dor nº 1 de imobiliária — **análise de crédito de
   inquilino** — não é atendível.
   CredPago/Kenlo/Superlógica ocupam esse espaço com score + garantia locatícia. Somos complemento
   de certidões. Vender "análise de locação completa" queima a conta no primeiro cliente.
2. **A base legal LGPD muda.** Advocacia usa art. 11, II, "d" (exercício de direitos em processo,
   titular é terceiro). Triagem de inquilino é **execução de contrato / interesse legítimo** e exige
   autorização do titular, que aqui é o próprio interessado. O safeguard atual
   (`advocacia.sensivel`, declaração de finalidade ≥ 10 caracteres) foi feito para dado criminal em
   litígio e **não cobre** este caso.
3. **ITBI: existe a BASE DE CÁLCULO, não o tributo. ITCMD não existe.** Correção de 2026-07-30 — a
   redação anterior ("nenhum slug") estava errada:
   - ✅ `pref/sp/sao-paulo/valor-ref` = **Valor Venal de Referência, a base de cálculo do ITBI** em
     São Paulo. Já tem classe (`PrefSpValorReferenciaFonte`), contrato levantado do painel, custo
     R$ 0,20, categoria `imoveis`. **Mas está dormente:** não consta em
     `advocacia.fontes_publicas_liberadas`, então `pronta() = false` — some do catálogo e não cobra.
     Ligar é decisão, não implementação. É fonte de DADO, nunca produz veredito.
   - ✅ **SMOKE REAL 2026-07-30, `200`, R$ 0,20 cobrados.** SQL `306.002.0115-2` tirado de um edital
     público de leilão. Devolveu `R SOROR ANGELICA, 00527 AP 22 CASA VERDE` / `383.385,00`. Achados
     do contrato: a origem devolve o SQL com **ponto** antes do dígito (`306.002.0115.2`); o valor
     vem **sem `R$`** (usar `normalizado_valor`, numérico); o comprovante é **HTML**, não PDF. O
     `data_consulta` em ISO já estava provado desde o `607` pago de 2026-07-27.
   - 🔴 Não existe guia, débito ou certidão de **ITBI**, e **ITCMD não tem um único slug**. Não
     prometer "cálculo/quitação do imposto de transmissão".
   - ⚠️ **A Prefeitura oferece a mesma consulta de graça** em `itbi.prefeitura.sp.gov.br/valorreferencia`,
     pública e sem login. Não vendemos dado exclusivo — vendemos automação, integração no fluxo e
     comprovante. Não posicionar como "informação que só nós temos".
4. **Não existe endpoint endereço → SQL do imóvel** — **na InfoSimples**. Redação corrigida em
   2026-07-30: o muro não é absoluto. O **GeoSampa** (mapa público da Prefeitura,
   `geosampa.prefeitura.sp.gov.br`) resolve endereço → SQL de graça e **sem login**, e é a própria
   página da Secretaria da Fazenda que aponta para ele. Confirmado na fonte oficial; **não rodei a
   busca à mão**.
   - Consequência prática: **não trava a v1**. Numa transação intermediada o SQL já está no carnê do
     IPTU e na matrícula, e o campo de digitá-lo já existe na tela (`consulta-fontes.js`, `CAMPOS_ALVO`).
     O muro vale para investigação fria de imóvel de terceiro, não para o fluxo da imobiliária.
   - 🚫 **Automatizar o MAPA do GeoSampa não está proposto.** Robô em site de governo é decisão de
     produto (termos de uso, site que muda sem aviso), não consequência técnica deste achado.
   - ✅ **CORRIGIDO em 2026-09-08 — o muro não existe do lado do DADO.** O município publica um
     **WFS OGC aberto** (`wfs.geosampa…/geoserver/geoportal/wfs`, 478 camadas, sem token), fora do
     F5 TSPD que protege os portais interativos. Consumir a API que o próprio órgão publica não é
     "robô em site de governo" — é o mesmo caminho da CETESB pelo DataGEO. A camada
     `lote_cidadao` tem **1.687.751 lotes** e resolve endereço → SQL. Contrato medido em
     [`../plataforma/rpa/geosampa.md`](../../provedores/prefeitura-sp/geosampa.md); primeira fonte no ar
     (`geosampa_melhoramento_viario`).
5. **`registradores/matric/pedido` roda 155,3 s de média**, acima do timeout de 120 s do provider.
   Vai precisar de timeout próprio, como `ibama/autuacoes` (300 s).
6. **Não existe consulta de CRECI** no catálogo. Reverificado em 2026-07-30: zero `creci`, zero
   `cofeci`. O catálogo tem 8 conselhos profissionais (CFM, COREN, CFC, CFF, CFMV, CFO, CFP, CFBM) e
   nenhum deles é o de corretores de imóveis. O único `corretores` do catálogo é
   `susep/corretores` — **corretor de SEGUROS**, não de imóveis; não usar como proxy. Não prometer
   validação de corretor.

## Decisões já tomadas

- **2026-07-29 — o ICP é a imobiliária; proprietário é convidado, não plano.** Frequência de uso e
  LTV não sustentam aquisição direta de pessoa física dona de um imóvel.
- **2026-07-29 — v1 é kit + persona sobre fontes já ativas, zero endpoint novo.** O lado imóvel
  (bloqueado por credencial) sai da v1 porque não é o que decide a transação.
- **2026-07-29 — dois kits de vendedor, PF e PJ**, porque 4 fontes do pacote são PJ-only e o
  residencial é dominado por vendedor PF.
- **2026-07-29 — criminal fora do kit de locação**, por ausência de base legal.

## Decisões em aberto

1. **O lado imóvel é autosserviço ou investigação?** Depende de F0 nº 1. Se a credencial do portal
   da Prefeitura precisa ser do proprietário, o produto vira autosserviço do dono (ele fornece
   credencial e SQL) — muda de "expansão de fontes" para "onboarding com credencial do cliente".
2. **Preço do kit.** 12–15 fontes a R$ 1,00 com desconto de kit contra R$ 150–400 do despachante.
   Há margem para posicionar acima da soma-com-desconto; falta decidir se o kit vira preço fechado
   (tipo "Dossiê de Escritura R$ 39") em vez de soma. Fora do primitivo atual, que é preço por
   fonte.
3. **Quem é o titular do dado no fluxo de locação** — imobiliária como controladora e nós como
   operadores, ou controladoria conjunta? Decide a redação da autorização e da retenção.
4. **Assentos/equipe para imobiliária** — o multiusuário existe, mas assentos pagos foram adiados
   (ver memory `project-entitlements-residuais`).

## Log de progresso

- 2026-08-16 — Estado registral conferido no código; landing atualizada para vender visualização
  de matrícula e inteiro teor com preço/cobertura condicionais, mantendo IPTU fora do escopo.
- 2026-07-30 — **revisão da spec contra o código e o `.env` de prod.** Nenhuma chamada paga. O que
  mudou:
  - **F3 já estava entregue** (`cenprot_sp_protestos`, commit `47c3d3d`) e **F0 nº 2 já estava
    respondida** (JUCESP exige login, roda com credencial de sistema) — as duas pela frente
    advocacia, no mesmo dia em que esta spec foi escrita. A spec nasceu stale.
  - **Correção do limite duro nº 3:** existe sim base de cálculo do ITBI paulista
    (`pref/sp/sao-paulo/valor-ref`), com classe pronta e dormente atrás do gate. ITCMD segue
    inexistente.
  - **Confirmados por grep no catálogo:** sem bureau de crédito, sem CRECI/COFECI, sem ITCMD. O
    "sem endereço → SQL" foi **corrigido**: vale para a InfoSimples, não em absoluto (GeoSampa).
  - **`pref_sp_valor_referencia` provada em smoke real** (`200`, R$ 0,20) — ver limite duro nº 3.
    Segue dormente: ligar é acrescentar a chave em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`.
  - Adicionado o **inventário do lado imóvel** (o que falta integrar, com o bloqueio de cada um) —
    como índice de ponteiros para a §F4/F6/F7 da expansão, não como plano paralelo.
  - Confirmado que **`pref_sp_cadin` está liberada** (hardcoded em `$fontesPublicasValidadas`), logo
    os 3 kits continuam 100 % sobre fontes ativas. Era o único risco de kit quebrado.
- 2026-07-29 — spec criada a partir da revisão do catálogo de 810 slugs (`docs/infosimples.md`)
  contra a fila de produto de `../infosimples/README.md` §8.2. Nenhuma chamada paga foi feita.
  Achados que definiram o enquadramento: ausência de bureau de crédito, ausência de endereço → SQL,
  `dados-imovel` aberto (o bloqueio é login do portal, não `603`), e 14 fontes de due diligence de
  vendedor já ATIVAS em produção.
