---
status: pendente
atualizado: 2026-09-04
owner: OficialData
tags: [plataforma, rpa, sintegra, sefaz, inscricao-estadual, icms, cadconsultacadastro, a1, ccc]
---

# SINTEGRA por integração própria — recon Fase 0

---

# ESTADO — só recon. Nada construído. Produção segue na InfoSimples

Hoje a fonte `sintegra` (`SintegraFonte`, slug InfoSimples `sintegra/unificada`) é a **pior taxa da
escada fiscal**: ~80% de sucesso, `610`/CAPTCHA frequente, `sintegra/es` pausado. Este doc é o
levantamento — feito em **2026-09-04, R$ 0,00**, por `curl` direto da VPS e pelo proxy BR do `.env` —
de como fazer a consulta por conta própria, via HTTPS (web service oficial) ou RPA.

**Conclusão em uma linha:** existe um caminho oficial **sem captcha e sem login** para ~15 UFs — o
web service `CadConsultaCadastro4` da NF-e, autenticado por certificado A1 — e ele deve ser a
Camada A. A cauda (~12 UFs) não compensa RPA no MVP: fica na InfoSimples paga como fallback.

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
— mesmo tier de dificuldade do [`cnd-federal.md`](cnd-federal.md) (portal Receita, hCaptcha, nó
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

## As três camadas técnicas

| Camada | O que é | Transporte | Custo marginal | Cobertura |
|---|---|---|---|---|
| **A — `CadConsultaCadastro4`** | WS oficial NF-e de "contribuinte habilitado" | SOAP + **mTLS A1** | R$ 0 | ~15 UFs |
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

Endpoints candidatos (a validar):

| UF | Endpoint candidato |
|---|---|
| SVRS (AC, PB, RN, SC…) | `https://cad.svrs.rs.gov.br/ws/cadconsultacadastro/cadconsultacadastro4.asmx` |
| SP | `https://nfe.fazenda.sp.gov.br/ws/cadconsultacadastro4.asmx` |
| BA | `https://nfe.sefaz.ba.gov.br/webservices/CadConsultaCadastro4/CadConsultaCadastro4.asmx` |
| PR | `https://nfe.sefa.pr.gov.br/nfe/CadConsultaCadastro4` |
| MG | `https://nfe.fazenda.mg.gov.br/nfe2/services/CadConsultaCadastro4` (não respondeu ao probe — URL provável mudou) |
| MT | `https://nfe.sefaz.mt.gov.br/nfews/v2/services/CadConsultaCadastro4` |
| GO | `https://nfe.sefaz.go.gov.br/nfe/services/CadConsultaCadastro4` |
| MS | `https://nfe.sefaz.ms.gov.br/ws/CadConsultaCadastro4` |
| PE | `https://nfe.sefaz.pe.gov.br/nfe-service/services/CadConsultaCadastro4` |
| CE | `https://nfe.sefaz.ce.gov.br/nfe4/services/CadConsultaCadastro4` |
| ES | `https://app.sefaz.es.gov.br/WsNFe/services/CadConsultaCadastro` (ou via SVRS) |

### Sem `CadConsultaCadastro4` (~12) → CCC (login+hCaptcha) ou portal estadual (RPA)

`AL · AM · AP · DF · MA · PA · PI · RJ · RO · RR · SE · TO`

`RJ` é autorizadora SVRS mas **não** oferece consulta cadastro. `AM` tem infra própria (+ SUFRAMA
para zona franca). `MA` fica na SVAN.

---

## Arquitetura proposta

Espelha o padrão do [`cnd-federal.md`](cnd-federal.md): caminho direto grátis + fallback pago,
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
  `consCad`/`retConsCad`, mTLS via opção `cert`/`ssl_key` do Guzzle a partir do A1.
- **Certificado dedicado a consultas.** Limite de **600 chamadas / 5 min por certificado** (rejeição
  656 "consumo indevido"), compartilhado com emissão NF-e. Fila `database` já dá o throttle.
- **Origem fora do ar = gate por env sem cobrar** (`CONSULTA_SINTEGRA_WS_INDISPONIVEIS=SP,BA`,
  `timeout_por_slug`) — o WS oficial tem aviso explícito de disponibilidade inferior à dos demais.
  Mesmo padrão de `CONSULTAS_FONTES_PAUSADAS`. Nunca veredito "irregular" por timeout.
- `normalizar()` do `SintegraFonte` é reaproveitado (chaves `uf`, `inscricao_estadual`, `situacao`,
  `regime_apuracao`, `atividade_economica`, `comprovante`).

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

1. **Construir a Camada A primeiro.** É 1 classe SOAP + entrada no resolver. Cobre ~15 UFs a custo
   zero, sem captcha, sem login — confirmado no ar. Provável >70% do volume real. Baixo/médio
   esforço, quase todo mecânico (a chatice é o mapa de endpoints e as manias de WSDL por UF).
2. **Não construir RPA para a cauda no MVP.** CCC agora é gov.br+hCaptcha; portais estaduais são
   heterogêneos (reCAPTCHA no RS/SP, bloqueio de IP no SP/PR/BA). Manter InfoSimples paga como
   fallback da cauda, cobrado 1x, igual ao `cnd_federal`.
3. **Não replicar os 27 raspadores da InfoSimples** — é o caminho mais caro e mais frágil.

---

## Gaps / perguntas em aberto

- [ ] **A1 dedicado**: dá para um certificado só de consultas, separado do de emissão? (limite de
      600/5 min por cert)
- [ ] **IE do e-CNPJ do cert**: `F. Devecchi Daige` tem inscrição estadual em alguma UF? Define se as
      SEFAZ rígidas da Camada A aceitam o cert.
- [ ] Confirmar a lista de UFs com `CadConsultaCadastro4` contra a disponibilidade viva do portal
      NF-e.
- [ ] CE/SC/MG: confirmar se a consulta pública tem captcha lazy-loaded (só o HTML inicial foi
      inspecionado).
- [ ] `cnd_federal`: como o nó amd64 dele alcança `gov.br` hoje (reusar o mesmo caminho de egresso).

## Fase 0 pendente — kit de teste do A1

O agente não lê o `.pfx` (`root:root`, sem sudo). Felipe roda o bloco abaixo e cola a saída — daí
eu sigo o desenho do `SintegraWebservice` com os endpoints e o `cStat` reais.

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

Rodar SP + PR + MS + (SC ou RS) cobre os quatro perfis de servidor. O retorno traz o `cStat` e a
situação real — não depende do que o nosso banco acha. Depois: baixar os WSDLs estáticos do MOC e
fechar o mapa de endpoints; do nó Oracle-SP, reabrir o recon de SP CADESP / PR / BA / AM.
4. Do servidor Oracle (egresso BR): reabrir o recon de SP CADESP / PR / BA e do portal AM.

Comando de referência para o teste 1 (rodar via `!` para a saída voltar ao agente):

```bash
# extrai cert+key do pfx (senha do A1 com o Felipe), monta o consCad e chama o endpoint
openssl pkcs12 -in 174185779_F_D_D_SERVICOS_LTDA_63112970000107.pfx -clcerts -nokeys -out /tmp/a1.crt -passin pass:SENHA
openssl pkcs12 -in 174185779_F_D_D_SERVICOS_LTDA_63112970000107.pfx -nocerts -nodes  -out /tmp/a1.key -passin pass:SENHA
curl -sk --cert /tmp/a1.crt --key /tmp/a1.key \
  -H 'Content-Type: application/soap+xml; charset=utf-8' \
  --data-binary @conscad-sp.xml \
  https://nfe.fazenda.sp.gov.br/ws/cadconsultacadastro4.asmx
```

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

## Log de progresso

- **2026-09-04** — Recon Fase 0 (R$ 0). Medido: iproyal bloqueia gov.br; CCC exige login gov.br +
  hCaptcha; `CadConsultaCadastro4` vivo com mTLS A1; VPS Hetzner alcança RS/CE/SC/MG/RJ mas SP/PR/BA
  dropam o SYN. Classificação UF a UF e arquitetura proposta registradas. Nada construído.
- **2026-09-04** — Confirmado: egresso BR = Oracle Cloud **região SP**. Cert A1 é do `user_1`
  (Felipe), CNPJ `63112970000107` (F. Devecchi Daige) — **sem IE registrada** no banco; agente não lê
  o `.pfx` (`root:root`). Kit de teste do A1 escrito para o Felipe rodar, com 6 alvos reais (SP, PR,
  MS, SC, RS) tirados dos 236 participantes do `user_1` que têm IE. Trava restante: liberar o `.pfx`
  e rodar o teste.
