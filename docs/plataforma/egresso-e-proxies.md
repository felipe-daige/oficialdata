---
status: concluido
atualizado: 2026-12-22
owner: OficialData
tags: [plataforma, rede, proxy, rpa, consultas, migracao]
---

# Egresso e proxies — de qual IP cada fonte é falada

> 🔴 **A regra que este documento existe para gravar: alcance é do par ORIGEM × IP DE SAÍDA, nunca
> da fonte sozinha.** "A fonte X funciona sem proxy" é uma afirmação **datada e amarrada ao endereço
> em que foi medida**. Trocar de servidor invalida a medição inteira — nos dois sentidos: origem que
> exigia proxy pode passar a aceitar direto, e origem que aceitava direto pode passar a recusar.
>
> Foi exatamente o que a migração de 2026-09-06 (Hetzner/Alemanha → Hostinger/São Paulo) provou, e
> as duas surpresas vieram em direções opostas.

## 🔴 2026-11-06,21h — VEREDITO do ISP BR: ele SERVE `.gov.br`, inclusive o login do gov.br

Varredura com o **par honesto completo** (Google Chrome real via `comChromeHonesto`, perfil novo em
`/tmp`, `--proxy-server` + `page.authenticate`) rodada no `oficialdata-rpa-ceat-1` — escolhido por
estar OCIOSO (18 MiB de 2 GiB, zero Chrome). A primeira tentativa foi no `rpa-tjes-1` e **os quatro
alvos estouraram em `Network.enable`/`Runtime.callFunctionOn` timeout**: aquele contêiner estava a
740 MiB do teto de 1 GiB, com o Chrome do agente TJES de 17 h e uma consulta TJAM viva. 🔴 Timeout de
CDP em contêiner cheio **não é veredito da origem** — é fome de recurso. Conferir `docker stats`
antes de atribuir qualquer recusa ao IP.

Cada linha tem **controle direto no mesmo contêiner, mesmo Chrome**, para separar IP de fingerprint:

| Alvo | Pelo ISP BR (`200.234.132.153`) | Direto (`179.199.144.223`) | Leitura |
|---|---|---|---|
| `servicos.receitafederal.gov.br/servico/certidoes` | `200`, SPA montada, 3 campos, **widget de captcha presente** | `200`, idêntico | **ISP passa** o carregamento, e **❌ não move o `023`** — medido às 00h26 de 07/11 com o `emissao.js` de produção pelo `rpa-crf-1`: `023` 2/2, egresso conferido em `200.234.132.153` antes de tocar a origem. Ver [`provedores/receita-federal/cnd-federal.md`](../provedores/receita-federal/cnd-federal.md) |
| `sso.acesso.gov.br/login` | `200`, **tela de login inteira**: `authorization_id=1a1b34f1a1f`, 8 campos, CPF/QR/certificado | `200`, mesma tela, 9 campos | **ISP passa.** `.gov` NÃO é barrado neste plano ISP, ao contrário do residencial/mobile |
| `www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/` | `200`, 23.940 B | `200`, 23.935 B | **ISP passa.** O `403` que aparece na raiz `/` do host é do caminho, não do IP |
| `consulta-crf.caixa.gov.br` | `403` Azion, *"Your IP **200.234.132.153**… Edge Location CGH"* | `403` Azion, *"Your IP **179.199.144.223**"* | 🔴 **A Caixa recusa OS DOIS.** Ver abaixo |
| `cndt-certidao.tst.jus.br` | `ERR_TUNNEL_CONNECTION_FAILED` (curl: `exit 56`) | timeout de CDP a 145 s (curl: `exit 28`) | Quem recusa pelo ISP é **o próprio IPRoyal**, no `CONNECT` — não a origem. CNDT fica no residencial |

🔴 **Armadilha medida na primeira passada: o gov.br pelo ISP parecia RECUSAR e não recusava.** Com
8 s de espera a aba parou num `servicos.acesso.gov.br/` **em branco** (0 campos, sem captcha), o que
lido sozinho viraria "o IdP não abre login deste IP". Com espera até 30 s por `authorization_id` na
URL, a cadeia inteira fechou: `/login` → `302` → `servicos.acesso.gov.br/` → `302 /authorize` →
`200 /login?client_id=portal-logado.estaleiro.serpro.gov.br&authorization_id=…`. **Página em branco
no meio de cadeia de redirect do gov.br é latência, não veredito** — esperar pelo artefato que prova
o estágio (aqui, o `authorization_id`), nunca por tempo fixo.

**Sonda de alcance do túnel** (`CONNECT` por curl, só código): Receita `200` · `sso.acesso.gov.br`
`302` · **`certificado.sso.acesso.gov.br` `302`** · `idp.sp.gov.br` `302` ·
`www.identityprd.fazenda.sp.gov.br` `403` (raiz) · `servicos.mte.gov.br` `301` · `esaj.tjsp.jus.br`
`302` · `pje.tjes.jus.br` `404` — todos atravessam. Recusados no túnel, **pelo IPRoyal**:
`cndt-certidao.tst.jus.br` e `www.registradores.onr.org.br` (`exit 56`, reset). Nenhum dos dois
precisa do ISP hoje.

**O que isto destrava:** a rota do certificado do gov.br é alcançável por este IP, então o
experimento de SP de segunda deixa de ter o alcance como dúvida — a dúvida passa a ser só o **score
do hCaptcha**.

✅ **22h — o código que faltava está pronto.** `src/sefaz-sp/tunel-proxy.mjs` abre `CONNECT`
autenticado e entrega o soquete cru; o TLS com o A1 vai por cima, então o proxy nunca vê a chave
privada. Egresso é declarado em `RPA_SP_PROXY` com o mesmo vocabulário de `App\Support\Egresso`
(`direto`/`isp`/`residencial`/`mobile`), **configuração errada levanta erro em vez de cair para
`direto`**, e um controle neutro pelo MESMO túnel confere o IP antes da cadeia: divergência aborta
sem tocar a origem. Comando da corrida e pré-requisitos em
[`docs/provedores/sefaz-sp/README.md`](../provedores/sefaz-sp/README.md).

⚠️ **Defeito achado ao escrever esse controle: o `fetch` global do Node (undici) IGNORA `agent` em
silêncio** — ele quer `dispatcher`. A primeira versão do controle neutro saía DIRETO enquanto a
cadeia saía pelo túnel, isto é, a função feita para pegar medição com IP errado estava ela mesma
medindo o IP errado. Controle de egresso vai por `node:https` com `agent`, nunca por `fetch`.

## 🔴 2026-11-06,18h — o ISP estático está FORA: `407` na porta, assinatura vencida em 28/10

Medido do host com a credencial que o `oficialdata-rpa-crf-1` usa (`RPA_CRF_PROXY_*`, idêntica à
`RPA_PROXY_ISP_*` do `.env` — conferido por comparação, sem imprimir segredo):

| Teste | Resultado |
|---|---|
| TCP em `85.120.13.46:12323` | **porta aberta** |
| `CONNECT` com usuário/senha atuais | **`407`** (auth recusada), em todos os alvos |
| Controle neutro sem proxy | `179.199.144.223` (datacenter, como esperado) |
| `sso.acesso.gov.br` direto | `302` — o alvo está no ar; o problema é o proxy |

Porta aberta + credencial recusada = **assinatura caída**, não bloqueio de alvo. A renovação era
**2026-10-28** (US$ 2,80, automática) e hoje é 06/11.

🔴 **Consequência imediata: o CRF FGTS está sem egresso `.gov`.** Ele é o único consumidor do ISP
(`Egresso::para('crf_fgts')` → `isp`), e residencial/mobile IPRoyal **barram `.gov`** no `CONNECT`.
Religar o ISP é pré-requisito de qualquer medição de `.gov` por saída própria — inclusive a do login
por certificado em SP.

**Brasil existe no catálogo de ISP da IPRoyal** (10.482 IPs, 39 países; preço a partir de US$ 2,70
por IP/30 dias). Um IP BR seria melhor que o UK atual para portais brasileiros, pelo par
fingerprint × egresso: IP inglês em login gov.br tende a piorar o score do hCaptcha.

## 🔴 2026-11-06,18h50 — ISP BR comprado e ligado; e o Azion recusa o IP residencial brasileiro

Trocado o IP inglês expirado por **um IP brasileiro dedicado premium**: `200.234.132.153:12323`,
Rio de Janeiro, **AS10704 ML Telecom**, US$ 5,40/mês. Escolhas: 1 IP (os fluxos são sequenciais),
dedicado (IP compartilhado herda a reputação alheia), *premium zero fraud score* (é a variável que
estamos comprando), **sem** “fresh IPs every renewal” (trocar o IP todo mês zera a reputação que ele
acumula) e sem multi-device (tudo sai de um servidor só).

Auditoria do IP, antes de usar: **Scamalytics 0/100, risco Low**, sem flag de proxy, VPN, Tor, web
proxy ou residential proxy; `Server: No`. Egresso conferido por controle neutro: o mundo vê
`200.234.132.153`.

Aplicado: `.env` editado **no lugar, com o inode preservado** (bind-mount não solta), `rpa-crf`
recriado para pegar o `RPA_CRF_PROXY_*` novo, `config:cache` em app/worker×3/worker-api/scheduler e
`queue:restart` com os 4 PIDs conferidos novos. `egresso:tabela` mostra `crf_fgts → isp`.

### 🔴 O CRF FGTS continua barrado, e agora com prova de que não é fingerprint

Chrome **honesto** (binário real, sem stealth, `page.authenticate` no ISP) saindo pelo IP brasileiro,
lendo o DOM em laço de 15 s — método de [[feedback-recon-navegador-honesto-sem-rebuild]], não o corpo
da primeira resposta:

```
http 403 · titulo "Azion - Default error page"
"Forbidden … Your IP 200.234.132.153 … Status Code 403 Edge Location CGH"
0 campos, 0 captcha, URL final igual à pedida
```

O par completo (navegador honesto **+** egresso residencial BR) falhou, então a recusa **não** é do
nosso cliente HTTP nem do fingerprint: o Azion recusa **este IP**. Hipótese não medida: as faixas
brasileiras do IPRoyal estão nas listas de proxy que o Azion consulta.

🔴 **E o IP INGLÊS funcionava.** `docs/provedores/caixa/crf-fgts.md` registra, desde 27/09, acesso
destravado com o ISP + Chrome real e emissão **ponta a ponta com número, validade e PDF**; a produção
atende a `crf_fgts` pelo robô próprio (`CONSULTAS_CRF_FGTS_PROVIDER=rpa_crf_fgts`), e é por isso que
`provedor_custos` não tem chamada paga de `crf_fgts` desde 25/09. Logo o quadro é **a Caixa aceita a
faixa UK e recusa esta faixa BR** — não "o ISP nunca serviu", afirmação que uma versão anterior desta
seção trazia e que estava errada.

**Consequência operacional:** com o IP UK vencido em 28/10, a CRF ficou quebrada **9 dias, calada** —
um pedido real falhou em 06/11 às 13:05 com `"O formulário da consulta do CRF não apareceu"`, que é a
página de bloqueio do Azion vista pelo robô. Por decisão do Felipe em 06/11,19h, a fonte voltou para
a revenda (`CONSULTAS_CRF_FGTS_PROVIDER=infosimples`, R$ 0,24/consulta), com `config:cache` nos seis
contêineres e `queue:restart` conferido; `CrfFgtsFonte::pronta()` = `true`. Retomar o robô exige **um
IP ISP do Reino Unido de novo** (US$ 2,70–3,65) e só quando o volume pagar — não há fila de CRF hoje.

### O que o IP BR ainda pode destravar

A medição que importa (hCaptcha do gov.br no login por certificado de SP) **não roda fora da janela
do SIDEB**: a URL de login sem `authorization_id` válido cai no portal do `idp.sp.gov.br`, sem widget
nenhum — conferido às 18h55. Fica para a janela de **segunda, 06h**.

## 1. Os quatro egressos, que não são a mesma coisa

Confundi-los custa tempo: cada um serve uma camada, tem variáveis próprias no `.env` e passa (ou
não) em origens diferentes. Os três do IPRoyal são **produtos distintos, com credenciais distintas**,
mesmo quando o host é o mesmo.

| | **Navegador** | **IPRoyal residencial** | **IPRoyal mobile** | **IPRoyal ISP (estático)** |
|---|---|---|---|---|
| Variáveis | `RPA_PROXY_ATIVO`, `RPA_PROXY_SERVIDOR` | `RPA_PROXY_RESIDENCIAL_*` | `RPA_PROXY_MOBILE_*` | `RPA_PROXY_ISP_*` |
| Endereço | nó Oracle de IP fixo em SP | `geo.iproyal.com:12321`, IP rotativo | `geo.iproyal.com:12321`, IP de operadora 4G/5G | **IP fixo** `200.234.132.153:12323` (1 IP **dedicado premium, Rio de Janeiro, AS10704 ML Telecom**; o UK `85.120.13.46` expirou em 28/10) |
| Quem usa | o Chrome do contêiner de RPA (navegador inteiro) | o cliente HTTP do Laravel (`App\Support\ProxyResidencial`), por requisição | **ninguém ainda**, sem chave em `config/` | o nó `rpa-crf` (CRF FGTS), via `RPA_CRF_PROXY_*` no compose |
| País/sessão | — | sufixo da senha (`_country-br_session-…`) | sufixo da senha, igual ao residencial | não tem: o IP é fixo |
| `.gov` / banco | — | 🔴 `.gov` barrado (nível 2: KYC + US$ 500); bancos liberados pelo KYC | 🔴 igual ao residencial | ✅ **o KYC sozinho libera `.gov` e bancos** |
| Chrome com senha | — | ❌ derruba o CONNECT anônimo: exige a ponte `proxy-local.js` | não medido (mesmo host do residencial: provavelmente igual) | ✅ `page.authenticate` funciona |
| Estado hoje | **DESLIGADO** desde 2026-09-06 | **LIGADO** (CNDT, TRTs — §3) | reserva, sem consumidor | **LIGADO** com IP BR novo desde 06/11,18h50 (US$ 5,40/mês, renova 06/12); 🔴 **não resolve o CRF FGTS** — ver abaixo |

**O que assinar (2026-09-28):** residencial ✅ (45 pontos) e ISP ✅ (CRF FGTS). Mobile ❌ — sem
consumidor, só custo. Vencimento e consumo dos dois ficam em `/app/admin/provedores` (cartões de
assinatura), com lembrete diário e aviso a 80% do GB do residencial.

### Saldo real pela API da IPRoyal (2026-12-01)

Com `IPROYAL_API_TOKEN` no `.env` (painel da IPRoyal, Settings, API), os dois cartões leem o
saldo na fonte em vez de estimar pela data do último pagamento registrado. Peça:
`App\Services\Provedores\IproyalApi`, só GET, cache de 10 min, falha volta ao cálculo antigo.

| Leitura | Endpoint | Auth | Uso no cartão |
|---|---|---|---|
| Tráfego residencial restante (GB) | `GET https://resi-api.iproyal.com/v1/me` → `available_traffic` | `Authorization: Bearer` | decide o estado do residencial; aviso abaixo de 0,5 GB, vencida em 0 |
| Carteira da conta (US$) | `GET https://apid.iproyal.com/v1/reseller/balance` (corpo é um número) | `X-Access-Token` | só informativo |
| Pedido ISP | `GET https://apid.iproyal.com/v1/reseller/orders?product_id=9&page=1` (`product_id` e `page` obrigatórios, senão `422`) → `expire_date`, `auto_extend_settings.is_enabled` | `X-Access-Token` | validade do ISP; renovação automática ligada dispensa o "vence em breve" |

- 🔴 **O tráfego residencial não expira** (pedidos do produto `6` vêm com `expire_date: "-"`): a data
  do pagamento nunca foi o corte. De 29/10 a 01/12/2026 o lembrete mandou "vencida, fontes fora do
  ar" todo dia com 1,47 GB de saldo e o ISP renovado até 06/12, porque as renovações não tinham
  sido registradas no painel.
- 🔴 O mesmo token **compra proxy** pela API de revenda. O código só lê; o `app-test` recebe valor
  falso e o `TestCase` o zera.
- Produtos da conta (`/v1/reseller/products`): `3` Datacenter, `6` Residential, `9` ISP Dedicated,
  `11` Web Unblocker.
- O e-mail separa quatro casos: bloqueio real pela origem, tráfego zerado, tráfego baixo e "data
  registrada passou" (este diz que nada saiu da venda).

**Qual usar numa fonte nova:** HTTP simples que só precisa de IP brasileiro → residencial.
Origem `.gov` que barra datacenter → ISP. O mobile fica de reserva para o dia em que uma origem
barrar também o IP de provedor do ISP. Não criar uma quinta montagem: residencial e mobile
reaproveitam `ProxyResidencial` (chave própria em `config/rpa.php`), e o ISP é endereço fixo.

### 1.1 Quem sai por qual egresso — FONTE ÚNICA (gerada do código em 2026-09-29)

**Regra: nenhuma consulta monta proxy fora de `App\Support\Egresso`** (§5). A tabela abaixo é
gerada por `php artisan egresso:tabela --markdown` no `app-1`, e o `ArquiteturaEgressoTest` falha se
ela divergir do código ou se algum arquivo de `app/` montar proxy por conta própria. Mudou egresso?
Regere e cole no MESMO commit. Sobrepor sem deploy: `EGRESSO_SOBREPOR` (§5.2).

<!-- egresso:tabela -->
| Saída efetiva | Pontos |
|---|---|
| **isp** | `crf_fgts` (compose) · `tjba_pje_segundo_grau` · `trf4_consulta` |
| **oracle** | `portal_transparencia_waf` |
| **residencial** | `cndt` · `seeu_publico` · `tjal_eproc_primeiro_grau` · `tjal_eproc_segundo_grau` · `tjba_projudi_primeiro_grau` · `tjgo_certidoes` · `tjgo_projudi_processos` · `tjgo_projudi_processos_primeiro_grau` · `tjgo_projudi_processos_segundo_grau` · `tjms_eproc_primeiro_grau` · `tjms_eproc_segundo_grau` · `tjpe_pje_primeiro_grau` · `tjpe_pje_segundo_grau` · `tjpr_projudi_primeiro_grau` · `tjpr_projudi_segundo_grau` · `tjrj_eproc_segundo_grau` · `tjrr_projudi_primeiro_grau` · `tjse_eproc_primeiro_grau` · `tjsp_esaj_porta_eproc` · `trt12_pje_certidoes` · `trt12_pje_consulta_api_primeiro_grau` · `trt12_pje_consulta_api_segundo_grau` · `trt13_pje_certidoes` · `trt13_pje_consulta_api_primeiro_grau` · `trt13_pje_consulta_api_segundo_grau` · `trt14_pje_certidoes` · `trt14_pje_consulta_api_primeiro_grau` · `trt14_pje_consulta_api_segundo_grau` · `trt15_ceat_fisico` · `trt15_pje_certidoes` · `trt15_pje_consulta_api_primeiro_grau` · `trt15_pje_consulta_api_segundo_grau` · `trt17_pje_certidoes` · `trt17_pje_consulta_api_primeiro_grau` · `trt17_pje_consulta_api_segundo_grau` · `trt19_pje_certidoes` · `trt19_pje_consulta_api_primeiro_grau` · `trt19_pje_consulta_api_segundo_grau` · `trt1_ceat_legado` · `trt1_pje_certidoes` · `trt1_pje_consulta_api_primeiro_grau` · `trt1_pje_consulta_api_segundo_grau` · `trt21_ceat` · `trt21_pje_certidoes` · `trt21_pje_consulta_api_primeiro_grau` · `trt21_pje_consulta_api_segundo_grau` · `trt22_pje_certidoes` · `trt22_pje_consulta_api_primeiro_grau` · `trt22_pje_consulta_api_segundo_grau` · `trt2_pje_certidoes` · `trt2_pje_consulta_api_primeiro_grau` · `trt2_pje_consulta_api_segundo_grau` · `trt4_pje_certidoes` · `trt4_pje_consulta_api_primeiro_grau` · `trt4_pje_consulta_api_segundo_grau` · `trt5_pje_certidoes` · `trt5_pje_consulta_api_primeiro_grau` · `trt5_pje_consulta_api_segundo_grau` · `trt7_pje_certidoes` · `trt7_pje_consulta_api_primeiro_grau` · `trt7_pje_consulta_api_segundo_grau` |
| **direto** | todo o resto |
<!-- /egresso:tabela -->

| Saída | Cobrança | Onde se declara |
|---|---|---|
| **residencial** (IPRoyal) | por GB — `php artisan egresso:consumo` mostra o gasto por origem | `RPA_CNDT_VIA_PROXY_RESIDENCIAL`; `via_proxy_residencial` por portal (eproc, PJe — default ligado no PJe); Projudi e porta do eproc do TJSP no `Catalogo`; compose: `RPA_PROXY_RESIDENCIAL_*` → `RPA_CEAT_PROXY_*` do nó `rpa-ceat` (CEAT física do TRT5 — que bloqueia IP de fora do Brasil —, ponte local por pedido; essa banda NÃO passa pelo `ContadorBytes` — o nó loga `ceat: consumo do proxy no pedido`; o tráfego de fundo do Chrome sai direto desde 2026-10-01, eram 49 MB por pedido) |
| **isp** (IPRoyal estático) | por IP/mês (US$ 2,80, renova 2026-10-27) | compose: `RPA_PROXY_ISP_*` → `RPA_CRF_PROXY_*` do nó `rpa-crf` e `RPA_CEAT_ISP_*` do nó `rpa-ceat` (CEAT física do TRT11, `RPA_CEAT_ISP_TRTS`). ⚠️ O IP dele **não é brasileiro**: o TRT5 recusa por geolocalização |
| **mobile** (IPRoyal) | por GB | nenhuma fonte — só via `EGRESSO_SOBREPOR` |
| **oracle** (navegador, SP) | fixo | `via_proxy` por portal (e-SAJ, eproc) e `TJRJ_CERTIDOES_VIA_PROXY` — **desligada** (`RPA_PROXY_ATIVO=false`), então esses saem direto. O captcha do WAF do Portal da Transparência a usa sem olhar `ativo` (congelado, §5.3) |

⚠️ **Furos, conferidos em 2026-09-28:**

1. ~~Banda paga desnecessária no e-SAJ~~ — **não existe.** O `via_proxy` do e-SAJ é a ORACLE, não o
   residencial; com a Oracle desligada desde 2026-09-06, os seis e-SAJ já saem direto. Só a porta
   do eproc do TJSP gasta residencial.
2. ~~`ProxyResidencial::fontesDependentes()` não lista Projudi~~ — **corrigido em 2026-09-28**: o
   Projudi (TJPR 1º/2º e TJGO) entra no corte conjunto por falta de saldo pelo `Catalogo` do Egresso.
   Segue fora só a porta do eproc do TJSP, que não é fonte do registro (falha sozinha, sem cobrar).
   No mesmo dia: a derivação do PJe lia o flag com default `false` (o provider usa `true`), e 11 TRTs
   que saem pelo residencial ficavam fora do corte — corrigido. Hoje o corte cobre 29 fontes, todas
   com saída efetiva residencial na §1.1.
3. **Token do WAF resolvido por um IP e usado por outro.** O CapSolver resolve o `aws-waf-token`
   pela Oracle, mas quem navega com ele é o Chrome do `rpa-1`, que sai direto. Pelo próprio
   docblock do `PortalWafToken`, token de IP diferente é recusado em silêncio — o comprovante
   oficial da CGU pode estar falhando desde 2026-09-06. Não medido.

🔴 **No IPRoyal, país, sessão e validade são SUFIXOS DA SENHA**
(`<senha>_country-br_session-<id>_lifetime-30m`), não parâmetros de URL. Mandados como querystring
**não dão erro** — dão saída em outro país, que a origem recusa igual. Por isso a montagem vive num
lugar só: `App\Support\ProxyResidencial`. Não reescrever em consumidor novo.

## 2. Por que o proxy do navegador morreu

Ele existia por um motivo só: dar **saída brasileira** enquanto a VPS era alemã. O IP dele
(`147.15.13.82`) é Oracle/São Paulo. Com a VPS em São Paulo, a saída já é brasileira
(`179.199.144.223`) e ele virou custo puro.

Só que não era custo neutro — **ele estava quebrando o ONR desde 2026-09-05**, e o sintoma não
apontava para ele:

| Prova | Com proxy | Sem proxy |
|---|---|---|
| `curl` a `ridigital.org.br` (1 requisição) | `200` em 0,2 s | `200` em 0,2 s |
| Navegação real do Chrome (página com 61 subrecursos) | **timeout, 61 requisições penduradas** | **ok em 1,06 s** |
| `rpa:canario --alvo=onr` | `TIMEOUT` | `Forma OK` |
| `rpa:sessao-manter` | "a sessão caiu (TIMEOUT)" | "Sessão mantida" |

⚠️ **A lição de diagnóstico:** `curl` passando não prova que o navegador passa. O proxy aguentava
uma conexão e engasgava com concorrência; como `domcontentloaded` espera os scripts síncronos, a
navegação estourava os 45 s. A mensagem do comando dizia "a sessão caiu", o que empurrava para
"relogar" — conserto errado, porque a sessão estava viva.

Os três alvos do navegador (`ridigital.org.br`, `rupe.tjmg.jus.br`, `servicos.receitafederal.gov.br`)
respondem **direto** do IP novo. Reverter é uma linha: `RPA_PROXY_ATIVO=true` + recriar o contêiner.

## 3. Por que o proxy residencial NÃO morreu

O roteiro da migração previa que o IP brasileiro dispensaria o proxy. Em duas frentes deu o
contrário: **origens que aceitavam o IP alemão recusam o IP do datacenter brasileiro.**

### 3.1 CNDT / TST — 5 de 5 timeouts

`cndt-certidao.tst.jus.br` responde `200` ao IP alemão e dá 5/5 timeouts ao IP novo; os demais hosts
do TST devolvem `403` para ele. Pelo proxy residencial, `200` em 2,3 s. Não é rota (o `ping` já
falhava dos dois lados — o TST bloqueia ICMP) e não é país.

Ligado por `RPA_CNDT_VIA_PROXY_RESIDENCIAL=true`. Detalhe em [`rpa/cndt-tst.md`](../provedores/tst/cndt-tst.md).

### 3.2 Nove TRTs barram o datacenter

Medido no endpoint real do provider, com número inexistente (não cobra, não compra captcha):

| Desfecho | Tribunais |
|---|---|
| **Direto** (`400`/`200` — a API respondeu) | 6, 8, 9, 10, 11, 15, 16, 18, 20, 23, 24 |
| **`403` direto, `200` pelo proxy** | 2, 4, 5, 7, 13, 14, 17, 21, 22 |
| **Ambíguo** — mantidos no proxy | 1 (`202`), 19 (`405`) |

⚠️ **Sondar a página engana.** O TRT5 devolve `200` em `/consultaprocessual/` e `403` na API. Só a
rota que o provider realmente chama vale como prova.

Direto também é **mais rápido**: 0,03–0,2 s contra 1,8–7,5 s pelo proxy.

O gate mora em `config/consultas.php`, por portal (`via_proxy_residencial`), e **o default é
`true`** — o lado seguro: pagar banda é caro, `403` numa consulta paga é pior. `tests/Unit/Consultas/ProxyResidencialTest.php`
trava a tabela para ninguém a mudar sem medir.

### 3.3 eSAJ, eproc e os demais

`www2.tjal`, `esaj.tjce`, `esaj.tjac`, `consultasaj.tjam`, `esaj.tjms`, `esaj.tjsp`, `eproc1g.trf6`
e `eproc2g.trf6` responderam `200` **direto** no caminho de consulta. Eles ainda carregam
`via_proxy => true` na config por medição antiga — e, como `via_proxy` é a Oracle (desligada desde
2026-09-06), **já saem direto na prática** (conferido no código em 2026-09-28, §1.1).

🔴 **`eproc1g.tjrj.jus.br` (2026-09-17): `403` que parece de egresso e é de NÓ.** Direto e pelo
proxy residencial a resposta alternava `200`/`403` na mesma proporção. Testando cada IP do DNS com
`curl --resolve`, dois nós do balanceador dão `403` de 199 bytes sempre e um dá `200` sempre. Trocar
de saída não resolve nada; o `EprocProvider` fixa o nó que atende (`fixar_no`). Antes de concluir
"o IP está bloqueado", teste os IPs do host um a um.

🔴 **E no MESMO tribunal a trava se inverte por host.** `eproc2g-cp.tjrj.jus.br` (a consulta pública
do 2º grau) devolve `403` de 520 b do balanceador ao nosso datacenter e `200` pela saída
RESIDENCIAL — o contrário do 1º grau, que responde direto. Host de login e host de consulta pública
são endereços diferentes, com regras diferentes.

🔴 **Consulta unificada do TJSP (eproc) — fechada em silêncio de 2026-09-06 a 2026-09-25.** A
segunda porta do `EsajProvider` (nativos do eproc, sequência `4xxxxxx`) só abria com o proxy da
Oracle, porque o Turnstile dela amarra o token ao IP que o resolveu e o CapSolver precisa resolver
PELO proxy do POST. Com `RPA_PROXY_ATIVO=false` a porta não abria, e o processo virava "não
localizado neste tribunal" — o processo 215 (`4001147-48.2025.8.26.0347`) ficou sem foro e sem
releitura por 19 dias. Hoje a porta sai pela Oracle quando ligada e, senão, pelo **residencial com
sessão pegajosa nova por chamada** (`EsajProvider::saidaDoEproc`). Provado em 2026-09-25: ficha do
215 pelo residencial, 5 páginas `200`, captcha R$ 0,01.

✅ **Promovido de candidato a FATO em 2026-09-10.** O que faltava era exercer o fluxo real, e ele
foi exercido — `cpopg/search.do` e `cposg5/search.do` por `DOCPARTE`, pelo próprio `EsajProvider`,
alternando `via_proxy` no runtime, mesmo CNPJ nas duas rotas:

| portal · caderno | direto | pelo proxy BR |
|---|---|---|
| TJCE `cpopg` | 665 processos, 25 na página | 665, idêntico |
| TJAC `cpopg` | 104 | 104 |
| TJAM `cpopg` | 1 | 1 |
| TJAL `cpopg` | 564 | — |

Por `curl` puro o formulário também abre direto, com DNS em 0,02–0,37 s (TJAL 215 ms · TJCE 327 ms ·
TJAC 573 ms · TJAM 395 ms). **Desligar o `via_proxy` desses portais é economia disponível**, e passou
a ser decisão de operação, não de medição. Continua sem ser feito de propósito: é mudança de
comportamento em produção e o proxy funciona.

### 3.4 CAIXA (CRF FGTS) — nenhuma saída nossa alcança (2026-09-27)

`consulta-crf.caixa.gov.br` responde **`403` do WAF Azion** a IP de datacenter, de qualquer país:
VPS SP (`179.199.144.223`) e Hetzner (Alemanha) dão o mesmo `403`, com curl ou com Google Chrome
real (a página de erro exibe o IP do servidor — é bloqueio de ENDEREÇO, não de fingerprint).
`www.caixa.gov.br` abre (`302`) dos dois: a regra é do subdomínio do CRF.

🔴 **E o IPRoyal não serve de saída para a CAIXA, em produto nenhum.** O `CONNECT` é recusado pelo
próprio proxy (`403`, cabeçalho `X-Response-Origin: proxy-server`) para `consulta-crf.caixa.gov.br`
**e** `www.caixa.gov.br`, no residencial e no **mobile**, por HTTP e por SOCKS5, com `country-br`. O
mesmo túnel abre `cndt-certidao.tst.jus.br` normalmente — é lista de domínio restrito (banco) do
fornecedor, não defeito de credencial. Destravar exige pedido ao suporte do IPRoyal ou outra saída
residencial/móvel. Até lá, o caminho direto do CRF FGTS não tem como ser medido.

**Destravado em 2026-09-27 pelo proxy ISP (estático) do IPRoyal.** Com KYC feito, o residencial e o
mobile liberaram bancos mas seguiram barrando `.gov` (nível 2 deles: KYC + US$ 500 gastos). No
produto **ISP** o KYC sozinho libera `.gov`. Comprado 1 IP shared (Reino Unido, AS25369 Hydra —
o país não importou), variáveis `RPA_PROXY_ISP_*` no `.env`. Medido:
- o Azion aceita (`302` em vez de `403`);
- 🔴 atrás dele há uma **segunda camada, ShieldSquare/Radware** (`validate.perfdrive.com`): `curl`
  cai num desafio **hCaptcha**; **Google Chrome real passa direto**, sem desafio;
- pelo Chrome, o fluxo inteiro é **sem captcha**: tipo (CNPJ=1/CPF=3) + inscrição + UF opcional →
  "Consultar" (RichFaces/A4J, clique por `page.mouse`) → "Obtenha o Certificado" → "Visualizar"
  devolve a página imprimível com número e validade do CRF. Provado com o CNPJ da própria CAIXA.
- robô, provider e nó `rpa-crf` (egresso `RPA_CRF_PROXY_*` ← `RPA_PROXY_ISP_*`) em
  [`rpa/crf-fgts.md`](../provedores/caixa/crf-fgts.md) (2026-09-28).

**Proxy MOBILE (IPRoyal, 4G/5G):** credencial própria no `.env` — `RPA_PROXY_MOBILE_HOST`,
`RPA_PROXY_MOBILE_PORTA`, `RPA_PROXY_MOBILE_USUARIO`, `RPA_PROXY_MOBILE_SENHA` — mesmo host/porta do
residencial e mesma regra de sufixo na senha. **Ainda sem consumidor no código nem chave em
`config/`**: quem for usar cria a chave em `config/rpa.php` e reaproveita a montagem de
`ProxyResidencial`, nunca uma cópia.

## 4. Como REFAZER a medição depois de trocar de servidor

Esta é a parte que importa: a tabela acima envelhece no dia em que o IP mudar.

```bash
# 1. Qual IP as origens veem, direto e por cada proxy
docker exec oficialdata-rpa-1 sh -c 'wget -qO- https://ifconfig.me/ip'   # saída do navegador
curl -s https://ifconfig.me/ip                                            # saída do host

# 2. PJe — o endpoint REAL, com número inexistente (não cobra, não compra captcha).
#    400/204/200 = caminho livre · 403 = WAF barrando o IP
UA='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36'
for t in 1 2 4 5 6 7 8 9 10 11 13 14 15 16 17 18 19 20 21 22 23 24; do
  printf '%-18s ' "trt$t"
  curl -4 -s -o /dev/null -w '%{http_code}\n' --max-time 20 -A "$UA" \
    -H 'X-Grau-Instancia: 1' -H "Referer: https://pje.trt$t.jus.br/consultaprocessual/" \
    "https://pje.trt$t.jus.br/pje-consulta-api/api/processos/dadosbasicos/00000000000000000000"
done

# 3. Navegador — o teste que `curl` NÃO faz: página inteira, com concorrência.
#    Compare com e sem proxy; o sintoma do proxy ruim é requisição pendurada, não erro.
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:canario --alvo=onr --sem-aviso
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:canario --alvo=cndt --sem-aviso
```

Depois de mexer em qualquer gate: `config:cache` em **todos** os contêineres (app, scheduler e cada
worker — `bootstrap/cache` não é bind-mount) e `queue:restart`. Mexeu no `.env` do navegador?
`docker compose up -d --force-recreate rpa`, porque a env vem do compose, não do arquivo.

## 5. Componente central de egresso — spec (2026-09-28, implementado)

**Problema.** Cada provider decide o proxy do seu jeito: `via_proxy` no e-SAJ e no eproc (que é a
**Oracle**, não o residencial), `via_proxy_residencial` no eproc/PJe, env na CNDT, obrigatório no
código do Projudi, compose no `rpa-crf`, `rpa.proxy` cru no captcha do Portal da Transparência.
Resultado medido em 2026-09-28: a §1.1 afirmava e-SAJ pelo residencial, e os seis saem **direto**
desde 2026-09-06 — ninguém sabia, porque não havia um lugar onde perguntar.

**Objetivo.** Toda consulta, existente ou futura, pergunta a UMA peça "saio por qual egresso?", e
a §1.1 passa a ser gerada dessa peça. Migração **sem mudar o egresso de ninguém**.

### 5.1 Vocabulário

- **Saída** — `direto` · `residencial` · `mobile` · `isp` · `oracle`. Cada uma (menos `direto`)
  aponta para uma chave de config já existente ou nova, lendo o env que já está no `.env`:
  `rpa.proxy_residencial`, `rpa.proxy_mobile` (nova, `RPA_PROXY_MOBILE_*`), `rpa.proxy_isp` (nova,
  `RPA_PROXY_ISP_*`), `rpa.proxy` (Oracle). Nenhuma credencial é duplicada.
- **Ponto de egresso** — quem pergunta. É a chave da fonte no `FonteRegistry`
  (`cndt`, `trt15_pje_consulta_api_primeiro_grau`, `tjsp_esaj_primeiro_grau`…) ou um ponto
  AUXILIAR que não é fonte, listado explicitamente: `tjsp_esaj_porta_eproc`, `tjrj_certidoes`,
  `tjrj_certidoes_captcha`, `portal_transparencia_waf`.
- **Grupo** — cada ponto pertence a um: `certidoes` (CNDT, TJRJ certidões), `trts` (PJe), `eproc`,
  `esaj`, `projudi`, `captcha` (WAF).
- **Cadeia** — lista ordenada de saídas; a primeira disponível vence. Só a porta do eproc do TJSP
  tem cadeia de 2 (`oracle` → `residencial`), como hoje.
- **Sem saída** — `direto` (cai para direto: CNDT, PJe, e-SAJ, eproc via Oracle) ou `recusa` (não
  sai nenhuma requisição nem captcha: Projudi, eproc residencial, porta do eproc).

### 5.2 Resolução — o mais específico vence

1. **Sobreposição de FONTE** — `EGRESSO_SOBREPOR="cndt=direto"`.
2. **Sobreposição de GRUPO** — `EGRESSO_SOBREPOR="@esaj=residencial"`.
3. **Sobreposição GLOBAL** — `EGRESSO_SOBREPOR="*=direto"`.
4. **Declarada** — a MEDIDA, lida das flags que já existem e não se movem: `via_proxy_residencial`
   e `via_proxy` por portal em `config/consultas.php`, `RPA_CNDT_VIA_PROXY_RESIDENCIAL`,
   `TJRJ_CERTIDOES_VIA_PROXY`, obrigatório do Projudi.

Os três primeiros níveis são UM env só (`;` separa entradas), lido em `config/egresso.php`. Mudar é
editar `.env` + `config:cache` em app/scheduler/worker-1..3 + `queue:restart` com PID novo — sem
deploy de código. Entrada inválida (saída inexistente, ponto desconhecido) é **ignorada com log**,
nunca derruba a consulta. Valores: `direto`, `residencial`, `mobile`, `isp`, `oracle` e
**`bloqueado`** — este recusa: nenhuma requisição sai (o `aplicar()` falha na conexão antes do envio)
e a fonte sai da vitrine (`Egresso::pronto()` falso). **`direto` num ponto que só funciona com
saída** (Projudi, TJRJ 2º grau, porta do eproc do TJSP — captcha amarrado ao IP ou `403` do
datacenter) também recusa: não existe versão direta dele, e liberar daria fonte à venda que sempre
falha. Nos demais, `direto` é direto.

Por que as flags ficam onde estão: movê-las reescreveria ~15 testes que as configuram, e o teste
de caracterização deixaria de provar o "sem mudança". Declarada = medição por portal; sobreposição
= alavanca de operação. São duas perguntas diferentes, e ficam em dois lugares por isso.

### 5.3 A peça

```php
App\Support\Egresso\Egresso::para(string $ponto, string $sessao = ''): Saida

Saida::tipo(): string            // direto | residencial | mobile | isp | oracle
Saida::recusa(): bool            // não sair (ponto obrigatório sem saída)
Saida::url(): ?string            // pronta para withOptions(['proxy' => …])
Saida::campos(): ?array          // host/porta/usuario/senha p/ CapSolver/2Captcha
Saida::aplicar(PendingRequest): PendingRequest   // proxy, quando houver

Egresso::tabela(): array         // ponto → [grupo, declarada, efetiva, origem da decisão]
Egresso::dependentesDe(string $saida): list<string>   // substitui fontesDependentes()
```

- **Montagem dos sufixos da senha** (país, sessão, validade) sai de `ProxyResidencial` para a
  `Saida`, e vale para residencial E mobile. `ProxyResidencial::url()/campos()/recusaPropria()`
  continuam como fachada fina — nenhum consumidor quebra no meio da migração.
- **Esquisitices congeladas, com nome:** o captcha do WAF e do TJRJ certidões usam a Oracle SEM
  olhar `ativo` (`exige_ativo: false` no ponto). Não é endosso: o teste de caracterização as trava
  até decisão explícita.
- **Contador de bytes** — middleware Guzzle GLOBAL (`Http::globalMiddleware`): toda requisição com
  `proxy`, migrada ou não, soma `size_download + size_upload` em cache por dia × saída × **host de
  origem** (a saída é reconhecida pela credencial — residencial e mobile dividem o host).
  `php artisan egresso:consumo --dias=7`. É aproximação (não vê overhead TLS nem o tráfego que o
  CapSolver faz pelo NOSSO proxy), mas é a primeira vez que dá para dizer quanto cada origem gasta.

### 5.4 Nós Node (fora do alcance do Laravel)

`rpa-crf` (ISP), o Chrome do `rpa-1` (Oracle, `RPA_PROXY_ATIVO`) e `RPA_CND_PROXY` são decididos
pelo **compose**. Entram na tabela como pontos **declarativos** (`crf_fgts`, `rpa_navegador`,
`cnd_federal_direta`), com teste que confere contra o `docker-compose.yml`. Trocar a saída deles
continua exigindo recriar o nó — nunca o `rpa-1`/`scheduler-1` (sessão gov.br). Passar proxy por
requisição ao Node mexeria na imagem do RPA, que diverge da working tree: fora de escopo.

### 5.5 Testes que seguram a migração

1. **Caracterização** (`tests/Unit/Consultas/EgressoCaracterizacaoTest.php`, commit `14216ae`) —
   matriz de produção + `proxy` real de cada requisição por provider. **Não se edita durante a
   migração**; verde nele a cada passo é a prova de "mesmo egresso".
2. **Baseline vivo** — script só de leitura em app-1, worker-1..3, scheduler-1; depois de cada passo
   em produção, `Egresso::tabela()` tem de dar o mesmo efetivo que o baseline de 2026-09-28.
3. **Resolução** — os três níveis, precedência, entrada inválida ignorada, `recusa` × `direto`.
4. **Arquitetura** — falha se `app/` montar proxy fora de `App\Support\Egresso`
   (`ProxyResidencial::url(`, `config('rpa.proxy`, `'proxy' =>`).
5. **Doc = código** — a tabela entre `<!-- egresso:tabela -->` na §1.1 é idêntica à saída de
   `egresso:tabela --markdown`. Exige montar `./docs` e `./docker-compose.yml` (`:ro`) no
   `app-test`, que hoje não os vê.

### 5.6 Fora do escopo desta entrega

Religar/desligar egresso de qualquer fonte (é a tarefa de economia, que vem depois com números do
contador) e corrigir as esquisitices da Oracle. Única mudança de comportamento prevista, em commit
próprio: `dependentesDe('residencial')` passa a incluir Projudi e a porta do eproc no corte
conjunto por falta de saldo (furo 2 da §1.1) — o egresso deles não muda.

## 6. Log

- **2026-12-22** — TRF4 (`Trf4ConsultaProvider`) passa pelo `Egresso`: ponto `trf4_consulta` (grupo `trf4`, um para os dois graus), ISP e, sem ela, recusa; `pronta()` exige a ISP ativa. Desde 21/12/2026 17:31 o IP da VPS leva `500` com corpo vazio em todo pedido a `consulta.trf4.jus.br` (até `acao=principal`), e pela ISP o `valida_pesquisa` volta `200` com o formulário. Flag `consultas.providers.trf4_consulta.proxy_isp` (`TRF4_CONSULTA_PROXY_ISP`, padrão ligado); desligada, sai direto. O canário `http_trf4_consulta` mede pelo mesmo ponto. Tabela da §1.1 regenerada (inclui o `tjba_pje_segundo_grau` em ISP desde 15/12, que não tinha entrado aqui). [TRF4](../provedores/trf4/README.md).

- **2026-12-06** — SEFA-PR (`SefazPrCndProvider`) passa pelo `Egresso`: ponto `sefaz_pr_cnd` no `Catalogo`, direto por padrão (o residencial não tunela `.gov.br`, medido em 31/10/2026); com `consultas.providers.sefaz_pr.exige_residencial` o token e o pedido saem pela MESMA sessão residencial e o ponto recusa sem ela. Era o último consumidor de `ProxyResidencial::url/campos` fora da peça (`ArquiteturaEgressoTest`).

- **2026-12-01** — Cartões do IPRoyal passam a ler saldo e validade da API (seção "Saldo real pela API"). E-mail de vencimento pela data deixa de dizer "fontes fora do ar".

- **2026-09-28** — CEAT pelo sistema legado "feitosTrabalhistas" (acervo físico): ponto por TRT (`trt{n}_ceat_legado`). TRT1 residencial com recusa (reCAPTCHA Enterprise reprova o score do datacenter; token e pedido na mesma sessão); TRT3 direto. TRT2 físico (`trt2_ceat_fisico`) direto; TRT15 (`trt15_ceat_fisico`) residencial com recusa. TRT21 (`trt21_ceat`) residencial com recusa: o `aws-waf-token` do CapSolver só vale no IP que o resolveu.

- **2026-09-28** — CEAT Digital pelo app de certidões do PJe: um ponto por TRT (`trt{n}_pje_certidoes`, grupo `trts`). Os 12 que barram o IPv4 da VPS (1, 2, 4, 5, 7, 12, 13, 14, 17, 19, 21, 22) saem pelo residencial e RECUSAM sem ele; o resto sai direto. Censo com `curl -4`: o host sai por IPv6 onde há AAAA e mascarava 5 deles. Ver `camada-consultas/ceat-trt-direta.md`.

- **2026-09-28** — Corte conjunto por falta de saldo no IPRoyal passa a incluir o Projudi (furo 2 da §1.1) e os 11 TRTs sem flag declarado (default do PJe é `true`): 7 → 29 fontes.

- **2026-09-28** — Componente central (`App\Support\Egresso`, §5) no ar: CNDT, PJe, eproc, e-SAJ, Projudi, TJRJ certidões e WAF migrados sem mudar egresso (caracterização + tabela idêntica ao baseline de produção). §1.1 passa a ser gerada; e-SAJ confirmado direto; contador de bytes por origem (`egresso:consumo`).

- **2026-09-28** — §1 passa a listar os QUATRO egressos (navegador + residencial, mobile e ISP do IPRoyal), cada um com variáveis próprias no `.env`, e o que cada um alcança.

- **2026-09-27** — CRF FGTS (§3.4): CAIXA barra datacenter (VPS SP e Hetzner) no Azion, e o IPRoyal
  (residencial e mobile) recusa o domínio no próprio proxy. Proxy mobile registrado no `.env`, sem consumidor. Mesmo dia: destravado pelo proxy ISP (Chrome real passa Azion + ShieldSquare, fluxo sem captcha).

- **2026-09-10** — e-SAJ remedido pelo FLUXO REAL (§3.3), não mais pela borda: TJCE, TJAC e TJAM
  devolvem a mesma relação por `DOCPARTE` com e sem proxy, e o total do TJCE (431 no 2º grau) e do
  TJAC (10) reproduz exatamente a medição paga de 2026-09-02. O `via_proxy` desses portais virou
  economia disponível. Comentários que atribuíam o proxy a "DNS que não resolve daqui" foram
  corrigidos em `config/consultas.php` e no docblock do `EsajProvider` — o "daqui" era a Alemanha.
- **2026-09-06** — Migração Alemanha → São Paulo. Proxy do navegador DESLIGADO (função extinta e
  estava quebrando o ONR desde 05/09). Proxy residencial MANTIDO e agora também usado pela CNDT.
  Onze TRTs liberados do proxy por medição; nove confirmados como dependentes dele. Método acima
  registrado para a próxima troca de servidor.


### TJGO — caminhos por modalidade em 08/10/2026

`tjgo_projudi_processos` continua residencial para descoberta/formulário; a tentativa de
ficha por CNJ usa ponto auxiliar `tjgo_ficha_publica_numero`, grupo `projudi`, declarado direto.
Só tenta esse caminho quando a saída efetiva é direta; sobreposição paga não participa da
consulta gratuita. Bloqueios de fonte/egresso continuam aplicáveis. Fonte/provider/chave comercial
permanecem os mesmos; [contrato](../provedores/tjgo/projudi.md#ficha-publica-direta-por-cnj--08102026).

`tjgo_certidoes` passa pelo resolver central, grupo `certidoes`, residencial obrigatório com
recusa sem saída. URL/campos com mesma sessão foram comparados ao montador anterior em teste;
agora respeita `EGRESSO_SOBREPOR`. Nenhuma emissão/custo ou modalidade nova nesta correção.
A tabela acima foi regenerada no app em 08/10/2026, não inferida de fixtures.
