---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [plataforma, rpa, automacao, onr, busca-de-bens]
---

> **Fontes próprias e revenda:** contratos específicos agora ficam nos [diretórios das origens](../../provedores/origens.md); cada órgão reúne seus serviços, catálogo e smokes. Este documento mantém regras compartilhadas do projeto.

# Camada RPA — portal autenticado como fonte

**Retomada após reboot de23/10, auditada em27/10:** [handoff compartilhado](handoff-pos-reboot.md)
registra Git, serviços, perfis, recuperação e limites entre infra/eproc/monitor.
- [x] Auditoria e recuperação dos navegadores preservados; corrida na recuperação de aba corrigida e testada.
- [ ] Autenticação/consentimento e prova funcional das fontes pendentes; processo vivo não libera venda.

Log27/10 — Timers e perfis conferidos, Chrome93 e isolados recuperados; VNC temporário
restrito ao operador; suspensões TJTO/CETESB preservadas. Detalhes e limites no handoff.
Continuação11:51 — MTE VIVA/operacional; CCC voltou a consultar (1registro/2,53s),
com foco corrigido na aba própria e mantenedor VIVO. Catálogo CCC ainda fora por sinal
antigo; reconciliação pendente. VNC encerrado; pausa solicitada antes da próxima fonte.
Retomada noturna27/10 — MTE passou de3h antes de cair; nova manutençãoGET sem reload
implantada e validada após login, com prova por rodada e playbook do provedor. CCC isolado
passou a relatar pelo endpoint existente; produtor antigo removido do perfil90. CCC validado
às21:04 com consulta gratuita e venda operacional. JUCESE autenticada e mantenedor VIVO
às21:21; sinal integrado ao vigia às22:28 sem reiniciar sua conexão. Chrome92/SIGEF
recuperados às22:31; SIGEF segue fora/manual aguardando autenticação e consulta funcional.
MTE com três avanços de prazo observados. Sem alteração do código do monitor.

**Retomada20/10/2026:** religador com backoff/recuperação graciosa implantado e ensaiado;
keep-alive de seis alvos retomado com SEM_CHROME; patch MTE ativo aguardando Permitir;
391 testes RPA aprovados. Estado e rollback em [sessões logadas](sessoes-logadas.md#recuperação-em-execução--20102026-1209-brt).

**ONR — estado vigente em19/10/2026:** inteiro teor próprio funcionando E2E e disponível
no sistema e na API a todos os usuários elegíveis. Contrato, configuração, prova e limites
permanecem na [memória do ONR](../../provedores/onr/README.md#inteiro-teor-próprio-e2e-real-entregue--19102026).
O piloto restrito a admin foi encerrado; a habilitação manual geral da API continua ativa.

## Login humano gov.br em diagnóstico — 19/10/2026

- [x] Usuário relata acesso normal no desktop; duas sessões da VPS recusam login humano com `ERL0000900`/`ERL0033800`. Revisão independente com Astra: Chrome estável153.0.8010.36, NTP sincronizado, scripts/frames hCaptcha carregados, cookies habilitados e nenhuma política explícita de bloqueio de cookies/JS/proxy identificada. Não há causa confirmada, nem base para concluir bloqueio deIP/Linux. Dispositivo autorizado refere-se a2FA; não comprova dispensa do captcha.
- [x] Usuário confirmou login bem-sucedido no teste comparativo: Chrome GUI com perfil temporário separado, mesmo binário/rede/parâmetros gráficos, sem CDP ou atendente conectado. Isso não isola perfil/configuração/integração como causa individual. Perfis anteriores preservados. Fotografia operacional: `oficialdata-rpa-1`, display93, perfil `/tmp/govbr-diagnostico-20261019/perfil`; VNC temporário5902 encerrado a pedido do usuário e suas duas regras de rede removidas, preservando Chrome/Xvfb. Confirmar processos antes de retomar; não relançar perfis vivos.
- [ ] Aproveitar a sessão nova no atendente/keep-alive e comprovar recuperação dos provedores: o Chrome de diagnóstico não tem CDP habilitado, e sucesso manual não muda gates nem comprova recuperação do MTE. Não exportar cookies ou fechar/reiniciar esse perfil como atalho de diagnóstico.
- Evidências sanitizadas e rascunho de atendimento em `assets-privados/govbr-diagnostico-20261019/`. Nenhuma resolução automatizada de captcha, troca de proxy, exportação de cookies, emissão, gasto tarifado ou mensagem ao suporte. Se persistir, encaminhamento ao [atendimento oficial](https://www.gov.br/pt-br/servicos/solicitar-atendimento-conta-gov.br) depende de autorização do titular; não apresentar relato de usuário ou código ERL como diagnóstico oficial.

Log19/10/2026 — Diagnóstico do login humano revisado com Astra e teste de perfil separado preparado; autenticação e causa ainda pendentes.

Log19/10/2026 — Usuário confirmou login no perfil separado; VNC temporário e suas regras encerrados, Chrome preservado. Integração dessa sessão com atendentes ainda pendente.

🟢 **04/11/2026 — a variável isolada: é a PORTA DE AUTOMAÇÃO, e há um caminho que funciona.**
Quatro navegadores medidos na mesma madrugada, com o Felipe no VNC:

| Chrome | Porta de automação | Login humano gov.br |
|---|---|---|
| `:92` eproc · `:90` govbr-recuperacao | **com** `--remote-debugging-port` | ❌ `ERL0000900` / `ERL0039300` |
| `:93` e-CNPJ · `:94` CCC e JUCEES | **sem** | ✅ **passou** — MTE e CCC voltaram à venda |

O que o 19/10 não conseguiu isolar ("perfil/configuração/integração"), o 04/11 isolou por contraste:
2 contra 2, mesmo binário, mesma rede, mesmo host. **A porta de automação aberta é o que o gov.br
recusa.**

🔴 **E o caminho de volta não é simétrico.** O Chrome sem a porta não serve a API HTTP `/json/*`, e
os atendentes do `:92` (`tjto-atendente`, `sigef-atendente`) e o keep-alive conectam justamente por
ela. O substituto existe e está provado no CCC: **CDP consentido** — Chrome sem porta, endpoint
WebSocket lido do `DevToolsActivePort` do perfil, com um clique humano de "Permitir" por processo
que conecta (`RPA_INFRA_CONSENTIDO=1` dá 180 s para esse clique; sem ela são 20 s e o clique chega
sempre tarde).

🟢 **04/11/2026 — e o que estava em aberto é UMA PREF, não arqueologia de perfil.** O perfil do CCC
expõe o endpoint WebSocket **sem** a flag e o do `govbr-recuperacao` não porque o primeiro tem no seu
`Local State`:

```json
{ "devtools": { "remote_debugging": { "user-enabled": true } } }
```

É o consentimento humano **persistido**: depois de um "Permitir" o Chrome passa a abrir o endpoint em
todo start seguinte, sem flag nenhuma. Medido por contraste em perfil novo e descartável — mesmo
binário, mesmos argumentos, sem `--remote-debugging-port`, a pref como única variável:

| Perfil | Pref | `DevToolsActivePort` | Porta |
|---|---|---|---|
| novo, sem a pref | ausente | **não é escrito** | nenhuma |
| novo, com a pref | presente | porta + GUID | **em LISTEN** (efêmera, varia a cada start) |

Três consequências que mudam a operação:

- **A pref é gravável à mão**, sem clique e sem `--remote-debugging-port` para arrancar o primeiro
  consentimento: `Local State` não tem MAC de proteção (`protection` ausente nos dois perfis).
  Ferramenta: `node ferramentas/cdp-consentir-perfil.mjs <perfil>` (`consentirPerfil`), que faz merge
  atômico e **recusa com Chrome vivo no perfil** — ele guarda as prefs em memória e reescreve o
  arquivo ao sair, então editar com ele de pé perde a alteração em silêncio.
- **`/json/*` continua 404** com a pref — ela abre o WebSocket, não a API HTTP. Quem conecta é
  `cdp-browser-ws.mjs`; `puppeteer.connect({browserURL})` e `conectar({porta})` seguem impossíveis.
- **O clique humano não é dispensado**: com a pref, a porta abre, mas cada conexão WebSocket nova
  espera o "Permitir" (medido: 20 s de teto estouraram no perfil novo *e* no Chrome vivo do CCC).
  O que dá autonomia ao CCC é o cache `conexoes` de `infra/sessoes.mjs`, que reusa a conexão — é **um
  clique por processo consumidor**, não por tarefa.

Ensaio que preserva a medição: `node testes/cdp-consentir-real.mjs --piloto-isolado --display :78`
(perfil descartável, sem rede externa, credencial ou solver).

Log 04/11/2026 — Causa do endpoint sem flag isolada na pref `devtools.remote_debugging.user-enabled`
do `Local State`, com ensaio real e unitários. **`:90` migrado no mesmo dia e os três alvos voltaram a
`VIVO`** (`jucemg`, `pdpjprocessos`, `pdpjseeu`): Chrome sem a flag, login humano do gov.br passou nos
três portais, `/json/*` em 404 e CDP só pelo WebSocket consentido. `VIVO` é sessão, não venda —
nenhum dos três tem conector comercial homologado. O que quase matou a migração foi infra de produção
atrasada em relação à árvore (`sessoes.mjs` de antes de 28/10 recusando `modo: externo`); detalhe,
runbook e as lições em [handoff de 04/11](handoff-2026-11-04-sessoes-govbr-porta-automacao.md) § 4.1.1.

Log 05/11/2026 — Teto medido para os três: **JUCEMG 9h52** (3ª confirmação do fixo de ~10 h) e
**PDPJ/SEEU 11h54** (1ª medição; o `teto` era `null` no `CatalogoSessoes`), contados do login, com o
keep-alive de 5 min rodando — ping não estende nenhum dos dois. 🔴 **A pausa de intervenção bloqueia
o `adquirir` antes de conectar, então o diálogo de "Permitir" não nasce mais sozinho:** sessão caída
por consentimento exige `cli.mjs … retomar-humano` ANTES de o humano clicar, ou ele espera em vão. A
janela é de 180 s do início do ciclo. O sinal agora distingue `CONSENTIMENTO_PENDENTE` de
`FALHA_TECNICA`, e o keep-alive publica contagem de abas por origem (6 no `:90` é o certo: 3 do robô,
3 humanas). ⚠️ Essa contagem é foto do meio do ciclo: origem estranha pode ser **aba própria em
trânsito** pelo SSO, não aba humana sobrando — não fechar aba por causa dela. Na mesma tarde a
segunda medição confirmou que **o teto é fixo e conta do login** (JUCEMG 10h03, PDPJ 11h26), e o
relogin provou que o **2FA "confiar neste navegador" está gravado no perfil**: entra com CPF, captcha
e senha, sem 2FA. Isso encarece recriar o perfil (custa uma volta de 2FA, não só um login) e reduz a
lacuna da autonomia ao captcha — que a política de 20/10/2026 proíbe terceirizar, então relogin
automático segue decisão do Felipe, não pendência técnica. Detalhe em
[handoff de 04/11](handoff-2026-11-04-sessoes-govbr-porta-automacao.md), Log.

Log19/10/2026 — Confirmação visual independente por captura X11 do display93: MTE em `/Certidao/Emitir`, nome do titular, opção Sair, formulário de emissão e contador de sessão visíveis. Nenhuma confirmação humana pendente. Sem CDP, reabertura de VNC, emissão ou integração de atendente; outra sessão responsável pela reorganização avisada para preservar esse Chrome.

> ✅ **F1 ENTREGUE E PROVADA em 2026-08-18.** Container `oficialdata-rpa` no ar, contrato do Web
> Service espelhado em DTO, sessão/mutex/canário construídos — e o **login funciona**: primeira
> sessão real aberta, sem reCAPTCHA, reusada do cookie jar na chamada seguinte.
> **Nenhuma chamada paga, nenhum pedido protocolado, nenhum emolumento gasto. Custo total: R$ 0.**
>
> **Alvo 1:** ONR / RI Digital — contrato medido, fluxos e riscos em
> [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md).
> **Alvo 2 (2026-08-27): TJMG / RUPE** — certidão judicial cível e criminal de Minas, o primeiro
> alvo que **não é o ONR**. Três rotas no contêiner (`/tjmg/certidao/{iniciar,confirmar,andamento}`),
> trava dupla `RPA_TJMG_PERMITIR_PROTOCOLO`, e a única aba do sistema que fica **aberta entre duas
> chamadas** (o código de verificação chega por e-mail e só vale na mesma sessão JSF — ver
> `abrirContextoSolto()`). Origem GRATUITA: aqui a trava guarda um ATO, não dinheiro. Contrato,
> decisões e citações da cartilha da Corregedoria em
> [`../../verticais/advocacia/certidao-tjmg-rupe.md`](../../verticais/advocacia/certidao-tjmg-rupe.md).
> ⛔ **Nenhuma solicitação protocolada até 2026-08-27; as telas de resposta seguem sem medição.**
> **Consome:** [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md) (doc vivo da feature) ·
> [`../camada-consultas/README.md`](../camada-consultas/README.md) (motor onde a `Fonte` vive).

## Documentos neste diretório

- [Infraestrutura comum e contratos entre agentes](infraestrutura-chromes.md): abrangência
  de todos os RPAs, reserva de arquivos/serviços, manifesto, ciclo de vida e sinais v1.

**Método — vale para todo alvo, presente e futuro:**

| Status | Doc | Assunto |
|---|---|---|
| — | [§ Perfil do navegador — a escada anti-detecção](#-perfil-do-navegador--a-escada-anti-detecção) | 🔴 **Leia ANTES de declarar um alvo inviável por captcha.** Destilado de 19 arranjos medidos: as 5 marcas que denunciam o navegador (WebGL ausente é a maior), a receita que passou, as 8 hipóteses que se provaram FALSAS, e quando o desenho certo é retentativa |
| `vigente` | [`playbook-rpa-novo.md`](playbook-rpa-novo.md) | **Comece por aqui num alvo novo.** Método e armadilhas destilados da Pesquisa Prévia: recon grátis pelo bundle, sessão, browser, dinheiro, latência, integração no motor, e a **Fase 9 — nascer vendável** |
| `em-andamento` | [`contrato-fonte-comercial.md`](contrato-fonte-comercial.md) | **O que todo RPA declara para virar API.** Manifesto, DTO tipado versionado, envelope, catálogo de códigos com estorno, marcadores de borda, teto de capacidade. **1º piloto no ar: a fonte `cndt` (F4, 2026-09-01)** — `FonteComercial` + `ManifestoFonte` + `CndtResultadoV1` |
| `em-andamento` | [`sessoes-logadas.md`](sessoes-logadas.md) | **Sessões logadas e keep-alive — mapa único, monitorado (frente aberta em 2026-10-19).** Inventário dos Chromes logados, keep-alives e vigias espalhados; spec do catálogo único, batimento padronizado, painel admin, alertas e runbook de restart do `rpa-1` |
| `pendente` | [`organizacao-da-frota.md`](organizacao-da-frota.md) | 🔴 **Leia antes de criar RPA, Chrome ou sessão.** Mede a frota inteira (10 contêineres, 5 Chromes logados, 31 sinais) e nomeia cinco falhas estruturais. O achado que reordena prioridade: **não é o rebuild que perde sessão — cinco já estão caídas agora e a porta de venda segue aberta**, porque a `PortaDeVenda` só ouve canário HTTP. Traz o padrão de alocação, os 4 ritos e o plano em ondas |
| `pendente` | [`handoff-2026-11-03-captcha-tjpa-tjrj-frota.md`](handoff-2026-11-03-captcha-tjpa-tjrj-frota.md) | 🔴 **Comece por aqui para retomar captcha, TJPA, TJRJ ou a frota.** As cinco coisas que não se discutem mais (entre elas: comprar token de hCaptcha acabou e não é falta de saldo), a escada de 5 degraus para terminar o TJRJ sem apostar o que já funciona, o que está aberto por ordem de valor, as pendências herdadas e a armadilha de índice que apaga arquivo novo |
| `pendente` | [`rebuild-rpa-1.md`](rebuild-rpa-1.md) | 🔴 **Antes de reconstruir a imagem do `rpa-1`.** Medido em 03/11: **dois perfis de Chrome vivem em `/tmp`** e morrem no recreate (eproc 2,2 G e e-CNPJ 588 M, segurando juntas, PDPJ, CCC, MTE e Jus Postulandi), e **`/app/tjto-atendente.mjs` roda em produção fora do repositório**. Traz o resgate dos perfis para o volume, a ordem de religação e a conferência |
| `pendente` | [`handoff-2026-10-20-onr-cndt-testes.md`](handoff-2026-10-20-onr-cndt-testes.md) | **Handoff com validade:** ONR (pesquisa prévia degradada, mapas em manutenção), CNDT (canário), 44 testes vermelhos do RPA e a decisão de um quadro único de saúde das fontes próprias sem sessão |
| `vigente` | [`pesquisa-previa-arquitetura.md`](../../provedores/onr/pesquisa-previa-arquitetura.md) | Desenho de um alvo pronto, ponta a ponta |

**Alvo 1 — ONR / RI Digital:**

| Status | Doc | Assunto |
|---|---|---|
| `pendente` | [`cetesb.md`](../../provedores/cetesb/cetesb.md) | Alvo 2 — CETESB: levantamento inicial, perguntas em aberto e por que não há porta de provedor. **Não é RPA** — o licenciamento saiu por HTTP direto e está NO AR como `cetesb_licenciamento` |
| `concluido` | [`cetesb-areas-contaminadas.md`](../../provedores/cetesb/cetesb-areas-contaminadas.md) | **Passivo ambiental — NO AR desde 2026-08-26** (`cetesb_areas_contaminadas`, PF e PJ, R$ 0 de provedor). O cadastro de Áreas Contaminadas está em WFS aberto no **DataGEO da SIMA/SP**, não na CETESB: contrato medido (7.271 áreas), a sujeira da base, o fato de **não haver CNPJ nela** e o que ficou diferente do plano |
| `em-andamento` | [`geosampa.md`](../../provedores/prefeitura-sp/geosampa.md) | **Não é RPA** — o dado do IMÓVEL da Prefeitura de São Paulo em **WFS aberto** (478 camadas, R$ 0, sem token), enquanto os portais INTERATIVOS da Prodam (`iptu`, `duc`, `geosampa`, `itbi`) ficam atrás de **F5 TSPD**: o Chrome honesto passa o desafio, mas o cookie **não transfere** para cliente HTTP. Primeira fonte no ar em 2026-09-08 (`geosampa_melhoramento_viario`); a mesma peça destrava IPHAN, CONPRESP, CONDEPHAAT, tombamento, geotécnico e contaminação. Resolve também **endereço → SQL** (1.687.751 lotes), que a spec da vertical imobiliária dava como muro |
| `concluido` | [`siam-mg.md`](../../provedores/semad-mg/siam-mg.md) | **Não é RPA** — SIAM/MG (ambiental de Minas) responde a HTTP direto, como a CETESB. Contrato dos 2 caminhos, a busca por substring e as armadilhas de parsing. NO AR como `siam_processos` |
| — | [`../camada-consultas/sefaz-mg-cdt.md`](../camada-consultas/sefaz-mg-cdt.md) | **MUDOU DE CASA e deixou de ser RPA (2026-08-28).** A CND estadual de MG sai do portal do CDT com o certificado A1 por mTLS — e o login inteiro fecha em `curl`, do próprio `app-1`, com a consulta num `GET` que já traz o PDF em base64. O RPA chegou a ser montado (NSS + `AutoSelectCertificateForUrls`) e foi descartado; a receita de mTLS no chromium ficou registrada lá, na §7 |
| `concluido` | [`cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md) | **CND Federal (RFB/PGFN) por robô próprio — NO AR desde 2026-09-04** (`cnd_federal_direta`, R$ 0 de provedor, PJ e PF). A parede era o **binário**: o hCaptcha da Receita recusa o chromium arm64 em **120/120** e aceita o **Google Chrome amd64** em **8/10** — e o Google não publica Chrome para Linux arm64. Caíram por medição, uma a uma, todas as outras hipóteses: perfil do navegador, egresso (residencial E datacenter), marca anunciada, GPU, histórico de perfil e o **disfarce inteiro** (a receita que passa é `spawn` + CDP, **sem stealth**, com identidade honesta do binário). Como a VPS é `aarch64`, a fonte sai por um **nó amd64 separado** alcançado por túnel SSH, roteado POR ROTA (`RpaClient::baseUrlDe`) para não arrastar ONR/JUCER/TJMG. Contrato de 4 passos mapeado, só o `validar-contribuinte` tem captcha; `SemDireitoCertidao` = `611` = INDETERMINADO; `105` é cadência, nunca veredito. Fallback para a fonte paga nas ~2 de 10, e o preço é do PRODUTO (R$ 0,40) — gratuidade mora em `capabilities.fontes_inclusas` do Corporativo. 🔴 Três diagnósticos culparam hardware antes de alguém olhar o código; ver §"DOIS BUGS NOSSOS".
| `em-andamento` | [`cjf-certidao-unificada.md`](../../provedores/cjf/cjf-certidao-unificada.md) | **Certidão Unificada da Justiça Federal (CJF) por robô próprio — caminho direto das `certidao_trf*`, NO AR desde 2026-09-28 pelo nó `rpa-cjf` (imagem delta; o `rpa-1` não foi recriado).** R$ 0 de provedor contra R$ 0,228 médio da revenda: reCAPTCHA v3 desligado no próprio front; a borda F5 recusa POST por HTTP (e bloqueia o IP), o Chrome da casa passa do mesmo IP. PJ provada (criminal 5/5 em 10 s; cível parcial TRF1/3/5), PF não. Achado: a revenda grava certidão parcial como Negativa |
| `em-andamento` | [`mpf-certidao.md`](../../provedores/mpf/mpf-certidao.md) | **Certidão Negativa do MPF por robô próprio — caminho direto da `certidao_mpf`, NO AR desde 2026-09-28 no nó `rpa-cjf`.** R$ 0 contra R$ 0,25 médio da revenda. A API do MPF é pública; a única parede é o **Cloudflare Turnstile** do `emitir`, que o Chrome **honesto** passa com um clique no checkbox (o navegador compartilhado, com stealth, não passa). PDF baixado anonimamente pelo selo, texto pelo `pdftotext` do nó. PF e PJ; positiva lista os procedimentos |
| `concluido` | [`trf3-trf6-certidao.md`](trf3-trf6-certidao.md) | **Certidões do TRF3 (SP/MS) e do TRF6 (MG) por caminho próprio — diretas da `certidao_trf3` e da `certidao_trf6_civel`/`_criminal`, NO AR desde 2026-09-29 no nó `rpa-cjf`.** R$ 0. TRF3: Chrome honesto pelo Akamai + Turnstile, página da certidão impressa em PDF, positiva lista os processos. TRF6: o tribunal tem **dois portais** (PJe e eproc) e a revenda só consultava o PJe; a direta junta os dois (eproc por HTTP no Laravel, captcha matemático por `password_verify`; PJe pelo robô, reCAPTCHA v3 no navegador) |
| `em-andamento` | [`mte-certidao.md`](../../provedores/mte/mte-certidao.md) | **Certidão de Débitos Trabalhistas do MTE (SIT/eProcesso), caminho direto da `mte_certidao_debitos`. NO AR desde 2026-09-28 (provider `mte_sit`), R$ 0, sem fallback.** O login é gov.br pelo e-CNPJ, dentro do encadeamento (alvo `mte`), e a tela **emite para qualquer CPF/CNPJ**, não só para o da conta. O POST devolve o PDF em base64 e exige token de **Turnstile invisível**, que o Chrome honesto do login humano resolve sem desafio; por isso o pedido nasce na aba logada, como no CCC |
| `em-andamento` | [`crf-fgts.md`](../../provedores/caixa/crf-fgts.md) | **CRF FGTS por robô próprio na CAIXA — NO AR desde 2026-09-28 (nó `rpa-crf`, `CONSULTAS_CRF_FGTS_PROVIDER=rpa_crf_fgts`).** A parede era de REDE: o Azion da CAIXA barra IP de datacenter, e o IPRoyal residencial/mobile recusa `.gov`. Só o proxy **ISP** do IPRoyal (o KYC libera `.gov`) + Google Chrome real passa, pois `curl` cai na ShieldSquare. Depois disso não há captcha. Mesma fonte `crf_fgts`, só o provider troca (`consultas.crf_fgts_provider`), com envelope no formato da InfoSimples, e o estorno do "sem empregador" vale nos dois caminhos |
| `pendente` | [`junta-comercial-ro.md`](../../provedores/jucer/junta-comercial-ro.md) | **Junta Comercial de RO (JUCER/Sigfácil) — recon medido em 2026-08-29, R$ 0,00.** Hosts, fluxo OIDC do gov.br e a parede: **hCaptcha em TODA operação de login, inclusive a do certificado A1** (desafio de imagem fotografado). Como a certidão cobra e identifica quem pede, a saída é convênio, não contorno. ES não entra: `simplifica.es.gov.br` recusa IP estrangeiro |
| `pendente` | [`sintegra.md`](../../provedores/sefaz-rs/sintegra.md) | **SINTEGRA por integração própria — envelope técnico FECHADO (2026-09-04), R$ 0,00; teto real é de negócio.** A `sintegra/unificada` da InfoSimples é ~27 raspadores por UF (pior taxa da escada, ~80%). O WS oficial `CadConsultaCadastro4` (mTLS + A1) teve o envelope SOAP fechado com o cert real: action `consultaCadastro`, corpo `nfeDadosMsg` bare (sem wrapper), XML minificado (senão `588`). Com isso, **9 UFs/grupos testados: só PR e GO usáveis — as outras 6 (SP, BA, PE, MG, MS, SVRS-inteira ≈15 UFs) travam por `cStat 257` "solicitante não habilitado para emissão de NF-e"**, inclusive na própria UF de origem do certificado. CE/ES têm endpoint errado; MT deu erro de schema (`215`, indefinido). **Decisão que resta é de negócio: conseguir A1 de empresa habilitada a emitir NF-e** desbloquearia a maior fatia — sem isso o teto é PR+GO. CCC saiu do ar público (login gov.br+hCaptcha); proxy iproyal bloqueia `gov.br`; egresso BR = Oracle-SP. ⚠️ **Achado colateral CORRIGIDO em 2026-09-12:** `CONSULTAS_A1_PFX` **não** aponta para caminho inexistente — o valor é relativo ao disco `local` (`storage/app/private/certificados/sistema/fdd-moderno.pfx`, conferido no container) e os dois consumidores (`CredencialGovBr`, `SefazMgSessao`) resolvem por `Storage::disk('local')`. O que enganou foi testar `is_readable()` na string crua. A convenção divergente por chave de config era a armadilha real, e sumiu: `registradores.certificado_caminho` passou a aceitar as duas grafias |
| `em-andamento` | [`crc-registro-civil/`](../../provedores/registro-civil/crc.md) | **CRC Nacional (ON-RCPN) — a porta da CERTIDÃO de óbito. Fase 0 medida em 2026-09-01, R$ 0,00.** Não é RPA por enquanto: a camada de serviço do portal é HTTP (`api-rc.registrocivil.org.br`) e os endpoints de referência e de PREÇO respondem **sem sessão**. Contrato do `busca/obito` saiu da validação com corpo vazio: busca por **nome + UF + janela de data** (não por CPF), pagamento no mesmo corpo, conta do portal obrigatória. Emolumento medido nas 27 UFs: R$ 18,60 (AL) a R$ 182,65 (PA), busca R$ 5,00 plana. **Termos LIDOS (2026-09-01): vedam robô fora da interface, com dever de indenizar da empresa** — e por isso a F3 saiu por atendimento ASSISTIDO, não por RPA. `certidao_obito` entregue em 2026-09-02, com a venda fechada por gate até haver conta PJ e operador. A certidão **não depende de convênio** (Lei 6.015/73, art. 17); o convênio gateia só a busca por nome na base |
| `em-andamento` | [`handoff-cndt-commit-pendente.md`](../../provedores/tst/handoff-cndt-commit-pendente.md) | **CNDT/TST: F1–F4 no ar em produção, FALTA COMMITAR.** Inventário do bloco a commitar (limpo × tangled com `Captcha/`, `config/rpa.php`, `CatalogoApisPropriasTest`), o que a F2 mediu (OCR 25% CapSolver vs 2Captcha, PDF do TST tem texto, 3 bugs de download do F1), decisões travadas. Descartável — apagar quando o commit sair |
| `concluido` | [`cndt-tst.md`](../../provedores/tst/cndt-tst.md) | **CNDT própria (TST) — F1–F4 entregues, ativa em produção desde 2026-09-01.** Emissão grátis na origem, OCR por 2Captcha, PDF arquivado, provider `rpa_cndt` atendendo fiscal + advocacia. F4 (2026-09-01): `CndtResultadoV1` tipado + `FonteComercial`/`manifesto()` — 1ª fonte do contrato comercial. Fallback InfoSimples por `CONSULTAS_CNDT_PROVIDER`. Residual: fixtures positiva/positiva-com-efeito e `latenciaP95` do manifesto. |
| `concluido` | [`spu-dados-imoveis.md`](../../provedores/spu/spu-dados-imoveis.md) | **Não é RPA — NO AR desde 2026-09-30 (`spu_cadastro`, lote #814), R$ 0.** O serviço 38 do portal da SPU é só um link para o ASP legado do SPUnet, que responde a HTTP puro, sem login e sem captcha, com os mesmos campos do `data[0]` da revenda. `Erro=6020` = sem imóvel; a lista pagina de 60 em 60 (CEF: 1.976) |
| `concluido` | [`siare-mg-protesto.md`](../../provedores/sefaz-mg/siare-mg-protesto.md) | **Não é RPA — NO AR desde 2026-10-01 (`siare_mg`), R$ 0.** Protesto de PTA da SEF/MG pela consulta pública do SIARE: GET + POST, sem captcha. 🔴 O tipo de identificação é objeto Java serializado: ler da página a cada consulta |
| `concluido` | [`cadin-sp.md`](../../provedores/prefeitura-sp/cadin-sp.md) | **Não é RPA — NO AR desde 2026-10-01 (`cadin_sp`), ~R$ 0,01 de OCR.** CADIN Municipal de SP pela consulta pública: ASP.NET + captcha de imagem (2Captcha, 9/9). 🔴 `PageProdamSPPosicao` vazio = HTTP 500 |
| `concluido` | [`bombeiros-sp.md`](../../provedores/bombeiros-sp/bombeiros-sp.md) | **Não é RPA — NO AR desde 2026-10-01 (`bombeiros_sp`), R$ 0,01–0,03 de OCR.** AVCB/CLCB por endereço no Via Fácil: lista de logradouros + POST com captcha de imagem + detalhe. 🔴 Logradouro só por nome EXATO (a busca é por "contém") |
| `concluido` | [`pge-sp-divida-ativa.md`](../../provedores/pge-sp/pge-sp-divida-ativa.md) | **Não é RPA — NO AR desde 2026-10-01 (`pge_sp`), ~R$ 0,02 de reCAPTCHA.** Dívida Ativa de SP: JSF/RichFaces (A4J) + reCAPTCHA v2 + drill por tipo com "Voltar". 🔴 Tabela aninhada na observação: split por linha, nunca regex até `</tbody>`. A `pge_sp_cndt` segue na revenda (exige gov.br) |
| `concluido` | [`inpi-marcas-titular.md`](../../provedores/inpi/inpi-marcas-titular.md) | **Não é RPA — NO AR desde 2026-09-30 (`inpi_pepi`, lote #814), R$ 0.** pePI com login anônimo e sem captcha, mesmas colunas da revenda. 🔴 Vários titulares do mesmo documento devolvem a MESMA lista — somar dobrava o acervo. Os dados abertos semanais têm CNPJ inteiro mas CPF mascarado (só servem PJ) |
| `concluido` | [`bcb-valores-receber.md`](../../provedores/banco-central/bcb-valores-receber.md) | **Não é RPA e não exige gov.br — NO AR desde 2026-09-30 (`bcb_svr`, lote #814), R$ 0,01 de OCR.** A consulta pública do SVR aceita qualquer CPF/CNPJ + data e responde `temValorAReceber`; a única parede é um captcha de imagem próprio (`412` = errado). 🔴 CapSolver 0/6, 2Captcha 3/4; data errada responde `false`, igual a "sem valores" |
| `em-andamento` | [`sigef-parcelas.md`](../../provedores/incra/sigef-parcelas.md) | **RPA com gov.br — Fase 0 de 2026-09-30, R$ 0.** F5 TSPD na consulta + login gov.br OIDC do solicitante (consulta terceiro); o acervo fundiário aberto também passou a exigir gov.br. O mais caro dos quatro; teste barato descrito antes de construir |
| `em-andamento` | [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md) | Contrato medido do portal e do Web Service, fluxos PO/CE/monitor, riscos |
| `pendente` | [`f4-f5-multi-uf-e-qualificada.md`](../../provedores/onr/f4-f5-multi-uf-e-qualificada.md) | **Handoff das duas fases que faltam.** Por que multi-UF não é trabalho de tela (`dados_pf` é uma entrada por alvo, e o escopo é do ALVO), os três desenhos possíveis com o descartado nomeado, e o maquinário de pedido represado que a Qualificada deve reusar em vez de reinventar. Traz também as pendências que não são de código — órfãos, conta com certificado, gate |
| `em-andamento` | [`auditoria-15-24-onr.md`](../../provedores/onr/auditoria-15-24-onr.md) | **Os R$ 15,24 pagos sem serviço (2026-08-19).** Causa estabelecida. ⚠️ **A conta era MAIOR:** a varredura da F3, em 2026-08-29, achou **4 pedidos e R$ 30,48** sem linha nossa — o dobro do que esta auditoria contou à mão, e a razão de a contagem ter virado varredura automática |

## Contexto

### Por que existe

A busca reversa por CPF — "que imóveis esta pessoa tem" — **existe no Brasil e é sistematicamente
reservada ao Estado**. Levantamento de 2026-08-18, três portas testadas e fechadas:

| Base | O que faria | Por que não abre |
|---|---|---|
| **PNB** (Pesquisa Nacional de Bens, `ri.serp.registros.org.br`) | imóveis por CPF, cobertura nacional | é **Serp-Jud**. O catálogo do próprio app carimba `badgeTitle: "Poder Judiciário e Órgãos Públicos"` |
| **SICAR** (`api-sicar-cpfcnpj` no Conecta gov.br) | imóvel rural por CPF/CNPJ, JSON, swagger público | público-alvo declarado: "órgãos e entidades da administração pública federal (…) e os demais Poderes da União". Exige cadastro de IP do órgão no firewall do SERPRO |
| **WSDenatran** (SERPRO) | veículo por CPF, base RENAVAM oficial | exige credenciamento prévio no SENATRAN **publicado em DOU** como prestador de serviço do CTB |

Sobra **uma** porta aberta a empresa privada: o **ONR / RI Digital**, onde já temos conta, crédito
pré-pago e a `registradores_matricula` no ar. E ele abre por dois caminhos:

1. **Web Service oficial** (`ws.onr.org.br`), destinado a *usuário corporativo* — depende de
   `IDParceiro` + chave de hash concedidos pelo ONR. **É o destino.**
2. **RPA sobre o portal** — mesmo portal, mesma conta, mesmo emolumento. **É a ponte.**

### A regra que governa este diretório

> **RPA é ponte, não destino.** Todo alvo de RPA nasce atrás do MESMO contrato que a integração
> oficial vai ter. Quando o convênio sair, troca-se o adapter e nada acima percebe.

Isso não é preferência de estilo: sem essa disciplina, o parser de HTML vaza para dentro da regra de
negócio e a migração vira reescrita.

### O que o RPA **não** economiza

**Nada.** O emolumento é debitado do nosso saldo pré-pago nos dois caminhos, idêntico. RPA evita a
negociação, não o custo. Quem decidir por RPA para "economizar" decidiu errado.

## 🔴 Perfil do navegador — a escada anti-detecção

> **Leia esta seção ANTES de declarar um alvo inviável por captcha.** Ela é o destilado de 19
> arranjos medidos contra o hCaptcha da Receita Federal em 2026-09-01 — 18 fracassos e 1 acerto — e
> vale para qualquer origem que pontue risco (hCaptcha, reCAPTCHA v3, Cloudflare, Akamai).
> O caso completo: [`cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md).

### A lição de cima

**Origem que pontua risco não te recusa por ser robô — te recusa por ser um navegador que não
existe.** O gasto vai todo para proxy, solucionador e disfarce de automação, enquanto a denúncia
está em contradições banais do ambiente. Antes de comprar qualquer coisa, **audite o seu próprio
navegador** e pergunte de cada valor: *máquina de gente de verdade responderia isto?*

```js
await page.evaluate(() => ({
  screen: [screen.width, screen.height, screen.colorDepth],
  ua: navigator.userAgent,
  chUa: navigator.userAgentData?.brands,
  webdriver: navigator.webdriver,
  langs: navigator.languages,
  tz: Intl.DateTimeFormat().resolvedOptions().timeZone,
  cpu: navigator.hardwareConcurrency,
  webgl: (() => { const g = document.createElement('canvas').getContext('webgl');
    const d = g?.getExtension('WEBGL_debug_renderer_info');
    return g ? g.getParameter(d.UNMASKED_RENDERER_WEBGL) : 'SEM CONTEXTO'; })(),
}));
// e no shell do contêiner:  fc-list | wc -l
```

### 🔴 Regra zero: audite o navegador que PRODUÇÃO serve

As 18 primeiras sondas contra a Receita montavam o chromium por conta própria, sem passar por
`src/navegador.js`. Mediram, corrida após corrida, um perfil que o contêiner não usava — e a
conclusão tirada dali ("1 aprovação em ~19") não valia para o robô. Sonda de auditoria e sonda de
ataque têm de entrar pelo MESMO caminho do serviço (`abrirContextoSolto` + `aplicarPerfil`).

Junto com isso: **o serviço tem de rodar headful.** O módulo da CND pedia `1920×1080` enquanto o
`servidor.js` subia `headless: true` — `screen` 800×600 no que ia para a origem. Hoje o `CMD` do
Dockerfile é `xvfb-run … node src/servidor.js`.

### 🔴 Regra um: coerência vence disfarce

Diante da escolha entre **mentir melhor** e **parar de mentir**, pare de mentir. A forja de GPU
vestia `Intel Iris OpenGL Engine` sobre um SwiftShader e se desmanchava sozinha em três lugares:
`MAX_TEXTURE_SIZE` 8192 (uma Iris real dá 16384), a contagem de extensões, e os PIXELS — o
`getParameter` não alcança a pintura. Um Chrome de Linux com SwiftShader **existe** (VM, VPS, GPU
na lista negra) e passa; uma Intel impossível não existe em lugar nenhum.

⚠️ **O `puppeteer-extra-plugin-stealth` é aditivo, mas não é neutro.** No padrão ele veste
`user-agent-override` (identidade **Windows** inteira, `navigator.platform = Win32`), `webgl.vendor`
(GPU Intel), `navigator.languages` e `navigator.hardwareConcurrency`. Num contêiner Debian com
fontes DejaVu/Liberation e sem Segoe UI, isso produz um Windows que não existe — e duas camadas
escrevendo o mesmo campo é como se chega a `language: en-US` convivendo com `languages[0]: pt-BR`.
Desligue a evasão de tudo que você mesmo declara:

```js
const stealth = Stealth();
for (const e of ['user-agent-override', 'webgl.vendor', 'navigator.languages',
                 'navigator.hardwareConcurrency']) stealth.enabledEvasions.delete(e);
```

### As marcas que denunciam, em ordem de peso medido

| # | Marca | Valor que denuncia | Como corrigir | Por que engana quem procura |
|---|---|---|---|---|
| 1 | 🔴 **WebGL ausente** | `getContext('webgl')` → **null** | `--use-gl=angle --use-angle=swiftshader --enable-unsafe-swiftshader` | **Foi a marca decisiva.** Duas corridas idênticas em tudo menos nela: sem GL `023`, com GL `200`. Sob Xvfb não há GPU e o contexto simplesmente não nasce — e máquina real **sempre** tem WebGL. **Contexto ausente é bandeira maior do que renderizador por software** |
| 2 | **`screen` 800×600** | padrão do headless | headful sob `xvfb-run -a --server-args="-screen 0 1920x1080x24"` | 🔴 **`page.setViewport()` muda a JANELA, não o `screen`.** Catorze sondas "corrigiram a resolução" e nenhuma mexeu neste valor |
| 3 | **Poucas fontes** | 22 num Debian slim | instalar `fonts-liberation fonts-dejavu fonts-noto-* fonts-croscore fonts-crosextra-*` (→ 374) | contagem de fontes é a impressão digital mais barata que existe do lado do cliente |
| 4 | **Client Hints incoerentes** | `sec-ch-ua: Chromium 151` com UA dizendo `Chrome/131` | `page.setUserAgent(ua, userAgentMetadata)` — **o 2º argumento** | 🔴 `setUserAgent(ua)` **sozinho não toca nos Client Hints**. O UA nativo do contêiner é `HeadlessChrome/…`: trocar só a string cria uma contradição que só robô produz |
| 5 | **`navigator.languages`** | `en-US,en` enquanto se anuncia `Chrome pt-BR` | `--lang=pt-BR` + override + `Accept-Language` | contradição de graça, e some com uma linha |
| 6 | **Identidade de OUTRO sistema** | UA `Windows NT 10.0` num contêiner Debian | declare o OS que a imagem realmente é | as fontes entregam: Windows sem **Segoe UI**, com DejaVu e Liberation, não existe |
| 7 | **Janela maior que o monitor** | `outerHeight` 1165, `screen.height` 1080; e `innerHeight` = tela inteira | `defaultViewport: null` + janela que caiba na área útil | emulação de viewport do puppeteer produz as duas de uma vez — um Chrome sem barra de abas nem de endereço |
| 8 | **`screen.orientation`** | `portrait-primary` numa tela deitada | override para `landscape-primary`, ângulo 0 | o Xvfb não fala RandR e o chromium cai no padrão |
| 9 | **`Intl` em outro idioma** | `locale: en-US` com Accept-Language `pt-BR` | `chromium-l10n` **e** `locale-gen pt_BR.UTF-8` + `ENV LANG` | o `Intl` padrão sai do locale do **glibc**, não do `--lang` nem do pacote de tradução |
| 10 | **`connection.rtt = 0`** | zero | getter preguiçoso: devolve a medição real, e 50 só quando ela é zero | o Chrome quantiza o RTT em múltiplos de 25 ms e não emite zero em conexão em uso. Testar `rtt === 0` no início do documento decide antes de o Chrome medir |

Some a isso **`puppeteer-extra-plugin-stealth`**: cobre ~20 evasões conhecidas, entre elas o
vazamento de `Runtime.enable` do CDP, que **nenhum patch escrito à mão alcança**.

### A receita que funcionou

```js
import puppeteerExtra from 'puppeteer-extra';
import Stealth from 'puppeteer-extra-plugin-stealth';
puppeteerExtra.use(Stealth());

const browser = await puppeteerExtra.launch({
  executablePath: '/usr/bin/chromium',
  headless: false,                                  // Xvfb dá tela de verdade
  ignoreDefaultArgs: ['--enable-automation'],
  args: [
    '--no-sandbox', '--disable-dev-shm-usage',
    '--window-size=1920,1080', '--lang=pt-BR',
    '--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader',
  ],
});
// sob: xvfb-run -a --server-args="-screen 0 1920x1080x24"
// imagem: fontes + xvfb + xauth + puppeteer-extra (ver `cnd-federal.md` §receita)
```

⚠️ `xvfb-run` exige **`xauth`** junto — sem ele o erro é `xauth command not found` e parece falta do
Xvfb.

### O que NÃO era a causa — medido, para ninguém refazer

Cada linha custou pelo menos uma corrida:

| Hipótese | Como foi testada | Veredito |
|---|---|---|
| Reputação de IP | túnel SOCKS reverso (`ssh -N -R 1080`) para a máquina residencial do dono, saindo pelo IP onde o Chrome dele passa | ❌ `023` × 3. **Mesmo endereço, resultado oposto conforme o navegador** |
| Proxy de datacenter BR | proxy próprio em SP | ❌ igual |
| Token comprado pronto | `HCaptchaTask` **e** `HCaptchaTaskProxyless` | ❌ igual — 3ª repetição da lição já escrita em `TwoCaptcha.php` |
| Outro motor | Firefox ESR por WebDriver BiDi | ❌ e o BiDi **força `navigator.webdriver = true`**; o pref `dom.webdriver.enabled` não segura |
| Sem protocolo de automação | chromium dirigido por `xdotool` dentro do Xvfb | ❌ barrado antes: sem gerenciador de janelas, `xdotool windowactivate` falha |
| Modo do widget | renderizar o mesmo sitekey como `size:"normal"` na página real | ❌ token em 5 s, `023` igual |
| Perfil persistente | `userDataDir` reusado + aquecimento de navegação | ❌ (sem o perfil corrigido) |
| Queima por rajada | 3 h de silêncio, uma tentativa só | ❌ `023` igual — não era rate limit |
| Vozes de TTS | `speech-dispatcher` + `espeak-ng` instalados, daemon de pé | ❌ `getVoices()` fica em **0**: o chromium do Debian não é compilado com a ponte de TTS. Pacote removido da imagem |

⚠️ **Armadilha de Dockerfile que custou uma build verde e enganosa:** comentário `#` DENTRO de uma
continuação de linha come o resto do comando. A lista de `apt-get install` perdeu `xvfb` e tudo o
que vinha depois, a build passou sem erro, e a falha só apareceu como `xvfb-run: not found` três
passos adiante. Comentário de lista de pacotes vai ACIMA do `RUN`.

### Duas coisas que se descobrem cedo e mudam o plano

**1. Sitekeys diferentes têm limiares diferentes.** A mesma Receita recusou nosso token em
`4a65992d-…` (certidões) e **aceitou** em `903db64c-…` (e-CAC, `success=1`). Se o alvo tem mais de
uma porta, teste as duas antes de concluir que o ambiente é o problema.

**2. Procure onde o servidor DIZ o motivo.** A tela de certidões devolve `023` e mais nada; o login
do e-CAC devolve o erro cru do `siteverify` com IP e flag: `(IP - 0 - missing-input-response)`.
Mandando token lixo de propósito, decodifica-se o formato de graça (`0` = recusado, `1` = aceito).
**Uma porta que explica vale mais que a porta que interessa** — é lá que se depura.

### O captcha guarda a PORTA, não o corredor

Antes de investir em vencer o desafio, **mapeie quantas chamadas ele realmente protege**. Na CND
Federal, o bundle da própria origem entregou isto:

```js
consultar(t)            → POST /consulta                        // sem captcha
segundaVia(t)           → GET  /consulta/seg-via/{t}            // sem captcha
infoAdicional(t)        → GET  /consulta/info-adicional/{t}     // sem captcha
validaContribuinte(t,n) → POST /consulta/validar-contribuinte   // X-Captcha-Token 🔴
```

Um captcha abria uma sessão de ~5,7 h; dentro dela `POST /Emissao` entregou o PDF **sem token
nenhum**. Ler o bundle (grátis) mostra isso em minutos e muda o custo do projeto inteiro.

### Quando a taxa é baixa, o desenho é RETENTATIVA

Com o perfil corrigido a aprovação ficou em **~1 em 19**. Isso **não** é motivo para desistir quando
as três condições valem:

1. **Tentar não custa nada** — sem chamada paga, sem solucionador, sem saldo do cliente em risco;
2. **O documento tem validade longa** — CND vale 180 dias, então é uma emissão por semestre por alvo,
   não uma por minuto;
3. **Depois da porta não há mais captcha** — o resto do fluxo é determinístico.

Falhando qualquer uma das três, retentar vira torneira. Nesse caso o caminho é convênio ou API
oficial, e a decisão passa a ser comercial — **diga isso com a medição junto**, nunca "é inviável".

⚠️ **Cada volta usa contexto NOVO** (`createBrowserContext()`): token de hCaptcha é de uso único, e
aba reusada carrega o veredito anterior.

### A escada, atualizada

A escada de [[feedback-escada-fonte-faltante]] e do `reference-arsenal-rpa-integracao` ganha um
degrau **antes** de tudo que custa dinheiro:

1. `curl` direto;
2. `curl` pelo proxy BR (resolve cerca de IP, custa zero);
3. chromium do RPA pelo proxy BR (WAF por fingerprint TLS/JA3);
4. 🔴 **auditar e corrigir o PERFIL do navegador** (esta seção) — grátis, e foi o que destravou;
5. captcha (2Captcha/CapSolver) **junto com proxy** — e só quando o desafio VISUAL abre, porque
   `GridTask` classifica grade, não vence pontuação passiva;
6. IPRoyal, lembrando que `.gov` está barrado sem KYC.

Só depois disso a origem é "inviável", e o motivo tem de vir com a medição.

## Estado atual / Arquitetura

**F1 e a integração da Pesquisa Prévia construídas.** O que existe:

| Camada | Artefato |
|---|---|
| Container | [`docker/rpa/`](../../../docker/rpa/) — `Dockerfile` (node 22 + chromium do apt **e** `google-chrome` oficial, **amd64** desde a migração de 2026-09-06), `src/` (servidor, fila, navegador, sessão, comprovante, `onr/login.js`, `onr/canario.js`), `testes/` |
| Seletores | `docker/rpa/seletores.json` — **arquivo único, versionado** (`versao: 2026-08-18.1`). Nenhum seletor solto no código |
| Compose | serviço `rpa` em `docker-compose.yml`: `mem_limit: 1g`, `shm_size: 512m`, `init: true`, `profiles: [rpa]`, volumes `rpa_estado` (cookie jar) e `app_storage` (comprovante) |
| Contrato | `app/Services/Rpa/Dto/{PesquisaPreviaConsulta,PesquisaPreviaResultado,OcorrenciaPesquisaPrevia}.php` — espelham `ConsultaPesquisaPrevia_v4` campo a campo |
| Porta | `app/Services/Rpa/Contracts/PesquisaPreviaProvider.php` + `RpaPesquisaPreviaAdapter` — adapter RPA implementado; o futuro adapter do Web Service troca só esta borda |
| Três estados | `app/Services/Rpa/EstadoLeitura.php` — enum `SUCESSO`/`VAZIO`/`FALHA` com `deMarcadores()` |
| Cliente | `app/Services/Rpa/RpaClient.php` — única porta do Laravel para o container |
| Comandos | `rpa:canario` (agendado 07:20 **de São Paulo** — `->timezone()` explícito, porque `app.timezone` é UTC; R$ 0 — mais 3 repescagens 09:20/11:20/13:20 que se apagam quando a leitura do dia acontece) · `rpa:sessao` (operador; `--abrir` gasta um login) · `rpa:sessao-importar` (recebe sessão aberta por humano) · `rpa:sessao-manter` (agendado de hora em hora, mantém a janela rolante sem login) |
| Aviso | `app/Notifications/RpaCanarioQuebrouAdmin.php`, com janela anti-repetição |
| Config | `config/rpa.php` |

**Limite original da F1:** ela nasceu sem adapter, parser, pedido ou cobrança. Isso mudou na F2;
hoje `pesquisa_previa_bens` está ligada ao motor de consultas, mas protocolar continua condicionado
ao gate operacional e à sessão forte do ONR.

Subir e conferir:

```bash
docker compose --profile rpa up -d rpa          # não sobe no `up -d` normal, por causa do profile
docker exec oficialdata-app-1 php artisan rpa:sessao     # leitura pura, não toca no portal
docker exec oficialdata-app-1 php artisan rpa:canario    # R$ 0: não loga, não protocola
docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
```

### O login funciona — e a história de como quase não funcionou

**Estado hoje:** sessão real aberta em `Acesso.aspx`, sem reCAPTCHA, persistida no jar e reusada sem
novo login. Detalhe da medição em [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md) §2.3.

Chegar aqui passou por dois erros meus, e os dois valem mais registrados que apagados — porque a
mesma armadilha espera o próximo alvo de RPA:

**Erro 1 — confundir restrição de UI com regra de servidor.** `#txtSenha` declarava `maxlength="10"`
e a senha da conta tem 14. Conclusão: "não cabe, o login está travado, troque a senha no ONR".
Perigoso: é a credencial que a `registradores_matricula` usa em produção. `maxlength` restringe
**digitação** — teclado e colagem — e não restringe atribuição; é o `value` que o POST serializa:

```
page.type('#s', senha14)   →  input.value com 10 caracteres   (truncou)
input.value = senha14      →  input.value com 14 caracteres
new FormData(form)         →  txtSenha com 14 caracteres      ← é isto que vai no POST
```

**Erro 2 — medir a página errada.** `LoginGeral.aspx` e `PO/DefaultPO.aspx` **não são a tela de
login**: o painel de e-mail+senha delas vive em `.item--login.d-none`, invisível. O login é
`Acesso.aspx`, e lá o `maxlength` da senha é **30** — a senha de 14 sempre coube, até digitando. O
erro apareceu sozinho na primeira tentativa: o clique falhou com *"Node is either not clickable"*,
sem enviar credencial nenhuma.

O código ficou com a lição do erro 1 mesmo sem precisar dela: `preencher()` **atribui** e confere
quantos caracteres o campo aceitou. `maxlength` de portal muda sem avisar, e `page.type()` truncaria
em silêncio no dia em que mudar.

Duas correções que vieram junto e que o canário sozinho não teria pego:

- **`#captcha` não existe** na carga limpa de `Acesso.aspx` — o próprio `hideShowDiv()` testa a
  existência antes de tocar nele. Ausente é normal; **presente e visível** é que manda parar.
- **`#lblErrorMessage`** ("E-mail e/ou Senha incorretos") é marcador **positivo** de recusa, melhor
  que inferir pela permanência do formulário. Está no canário com o texto esperado: se o ONR trocar
  a frase, descobrimos antes de o RPA passar a insistir numa recusa que não reconhece.

### O desenho, que a construção seguiu

### Onde roda

`chromium` e `node` vivem **no host**; o `oficialdata-app-1` **não tem nenhum dos dois** — é por isso
que a captura da landing é orquestrada por script de host
(`app/Console/Commands/CapturarTelasLandingCommand.php` documenta o arranjo). Esse arranjo **não se
repete aqui**: script de host não tem fila, retry nem observabilidade, e aqui há dinheiro em jogo.

**Container próprio `oficialdata-rpa`** (node + chromium). O Laravel fala com ele por HTTP na rede
interna `postgres-internal` (não publicado no traefik) com `RPA_TOKEN` obrigatório — rede interna é
topologia, não autenticação. A fila fica **dentro** do container, que é onde o recurso escasso está:

| Trava | Valor | Motivo |
|---|---|---|
| `mem_limit` | `1g` | a VPS tem 7,7 GB com 3 workers + app + postgres + evolution; medido 4,3 GB livres em 2026-08-18. Chromium sem teto já derrubou esta máquina antes — ver [`../../operacao/observabilidade.md`](../../operacao/observabilidade.md) |
| `shm_size` | `512m` | o padrão do Docker é 64 MB e chromium **quebra** nele |
| concorrência | 1 browser, 1 aba, serial | sessão ASPX é única por conta: dois pedidos em paralelo se atropelam |
| reciclagem | a cada N pedidos | vazamento de chromium é questão de quando, não de se |

### O container também imprime tela de origem PÚBLICA (2026-08-25)

`POST /captura` é a **primeira rota que não é ONR** — e não navega em portal nenhum. Ela recebe
CAMINHOS de páginas que o Laravel já baixou e arquivou (origem sem documento próprio: CETESB,
SIAM/MG), renderiza cada uma por `file://` com um `<base href>` injetado, e devolve PNG no volume
compartilhado. O comprovante da consulta embute essas imagens.

- 🔴 **Renderizar o arquivo, nunca revisitar a URL.** O comprovante imprime o SHA-256 dos bytes que
  a consulta recebeu; uma segunda visita poderia trazer outra tela e o hash apontaria para coisa
  diferente da imagem. De quebra, não bate de novo num servidor público de graça.
- A injeção do `<base>` é feita em `latin1` — em Node esse encoding mapeia byte a byte, e o SIAM
  responde ISO-8859-1 sem declarar charset. Decodificar como UTF-8 quebraria todo acento.
- A interceptação de requisição libera **só o host da própria origem** (folha de estilo e logo do
  portal, que é o que faz a imagem parecer a tela real) e barra o resto.

### E, desde 2026-09-05, NAVEGA no Portal da Transparência (2 rotas)

`POST /portal/buscar` e `POST /portal/imprimir` (`src/portal-transparencia.js`) são o oposto do
`/captura` acima: ali o valor é fotografar bytes que já temos, aqui é trazer a página que o órgão
monta. Servem o comprovante oficial das fontes de sanção da CGU — a API deles devolve JSON e não
existe certidão de CEAF em lugar nenhum.

- 🔴 **A BUSCA também mora aqui, e isso é medição, não gosto.** Com o MESMO cookie `aws-waf-token`,
  `Http::get` do Laravel leva `405` (a página do desafio) e o chromium leva `200`: o AWS WAF pontua
  a impressão digital do cliente — TLS, ordem de cabeçalhos — além do cookie. `/portal/buscar` abre
  a página do portal e roda o `fetch` de dentro dela, com as credenciais dela.
- **O contêiner não resolve captcha e não conhece CPF de ninguém.** O cookie chega pronto (o
  Laravel o compra no CapSolver) e a conferência do par (nome, miolo do CPF) fica no Laravel; daqui
  sai o corpo cru.
- **Confinamento por host**: as duas rotas recusam qualquer URL fora de `portaldatransparencia.gov.br`.
  Sem isso, quem alcançasse a API do RPA teria um navegador de uso geral com a nossa saída de rede.
- `202` na navegação, `405` no `fetch` e o título do desafio são **a mesma coisa**: WAF. Viram
  `409 CAPTCHA_VISIVEL` — sinal de "renove o token", nunca de "a origem recusou".
- Antes do print, espera fixa (`espera_ms`, 3,5 s): a página é SPA e o conteúdo chega por AJAX.
  Curto demais imprime o esqueleto — um PDF que parece documento e não é.

Contrato completo e o mapa do filtro `cadastro`:
[`../camada-consultas/fontes-sancao-caminho-proprio.md`](../camada-consultas/fontes-sancao-caminho-proprio.md) §7.1.
- Fila própria (`captura`), não a da conta ONR: um pedido de cartório leva minutos, e a imagem de
  uma consulta grátis não pode ficar atrás dele.
- `caminhoSeguro()` recusa `..`: o container enxerga o `storage/` inteiro como `/dados`.

**A imagem sai CARIMBADA e com o alvo destacado (2026-08-25).** Antes de fatiar, a captura prega no
topo da página uma faixa com endereço, hora em que os bytes chegaram, alvo e o SHA-256, e pinta as
ocorrências do documento e do nome. Print circula RECORTADO — sai do PDF e vai parar num e-mail,
longe da tabela de procedência: sem o carimbo, a imagem solta não prova de onde veio. E o destaque
existe porque a tela do SIAM devolve dezenas de linhas: sem ele o leitor caça o alvo no meio delas.

- O carimbo entra **antes** de medir a altura, senão a faixa cobriria conteúdo da origem.
- O destaque anda só em nó de TEXTO (`TreeWalker`), nunca no HTML cru: reescrever a marcação
  acertaria `value=`, `href=` e `<script>`, e a imagem deixaria de ser a tela que a origem serviu.
- Termo com menos de 4 caracteres é ignorado — destacar `S.A` pintaria a tela inteira.
- O **nome** vai junto do documento porque em muita tela o CNPJ não aparece no corpo (o SIAM lista
  os processos com a razão social no cabeçalho e o documento em lugar nenhum).

Contrato do lado Laravel: `RpaClient::capturarTelas()` + `App\Jobs\CapturarTelaOrigemJob`.

**Memória (24/11/2026):** o PDF com a foto sobe o limite do worker para `captura.memoria_mb` (512 MB, padrão
no código) só durante a montagem e devolve depois; se nem assim couber (uso atual + 3× os pixels das fotos
+ 192 MB), desiste da foto e mantém o comprovante. Estouro de memória é fatal e matou o worker-2 no lote
1170; refeito no terminal com folga, o job chegou a 276 MB (738 linhas, 124 páginas, 3 fotos).

**Captura que não aconteceu se conserta sozinha:** `php artisan consulta:recapturar-tela --pendentes`
lista o que ficou sem imagem e `--executar` reenfileira. Não custa nada e não toca na origem — a
imagem sai do HTML arquivado. Existe porque a captura falha em silêncio de propósito, e sem o
comando o comprovante ficaria mais fraco para sempre sem ninguém saber.

### Contrato primeiro, navegador depois

O DTO nasce espelhando o método oficial `ConsultaPesquisaPrevia_v4` (campos exatos em
[`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md)), e o RPA é apenas **uma** implementação dele.

🔴 **Campo que o RPA não conseguiu raspar é `null`, nunca zero.** Um `vlTaxaISS` ausente que virar
`0.00` fecha a conta do cliente errada e ninguém percebe até o fechamento do mês.

### Invariantes — as cinco regras que valem dinheiro

**1. Três estados, nunca dois.** `SUCESSO` exige marcador positivo na página; `VAZIO` exige o texto
explícito de "nenhuma ocorrência"; **qualquer outra coisa é `FALHA`**. Sem isso, tela quebrada vira
"nada consta" — a mesma classe de defeito já corrigida em
[`../../produtos/busca-de-bens/README.md`](../../produtos/busca-de-bens/README.md) §1, e aqui o
resultado sai num laudo patrimonial que o advogado leva para execução.

**2. Reconciliação antes de criar.** Crash no meio do fluxo = pedido possivelmente protocolado e
**pago**, sem registro nosso. A listagem de pedidos do portal é a fonte de verdade: job de varredura
casa órfãos, e a listagem é consultada **antes** de protocolar de novo. Precedente:
`janela_bloqueio_dias` em `config/consultas.php` existe porque o portal **cobra a recusa**.

**3. Cobrança do cliente só depois do parse confirmado.** O crédito sai do nosso saldo no protocolo;
a cobrança do cliente é gatilhada pelo resultado lido. Ordem invertida reabre o ciclo
cobrar–recusar–estornar dos lotes #298–#300.

**4. Comprovante sempre.** HTML bruto + captura de tela de toda corrida. É prova para o cliente e é
o **único** meio de diagnosticar mudança de layout depois do fato.
✅ **F1:** `docker/rpa/src/comprovante.js` grava em `storage/app/rpa/<conta>/` — o container monta o
mesmo `app_storage` do Laravel, então o `ComprovanteArquivador` que já existe
(`config/consultas.php` → `comprovantes`) adota o arquivo na F2 sem transferir nada. O campo de
senha é zerado **antes** da captura.

**5. Sessão é recurso único.** Mutex por conta, cookie jar persistido, renovação proativa. Login é a
parte cara e frágil: faz uma vez, usa muitas.
✅ **F1:** `src/fila.js` (serial global **+** mutex por conta — os dois, e não é redundância: a
serial é trava de recurso, o mutex é trava de correção) e `src/sessao.js` (jar em volume próprio,
modo `0600`, renovação aos 70 % do TTL). O identificador da conta é um hash: o e-mail nunca vira
nome de arquivo nem chave de log.

**GOV.BR especificamente:** login humano UMA vez (nunca automatizado — é lá que mora o hCaptcha),
sessão persistida e mantida viva por toque periódico dentro do TTL que o próprio servidor declara.
Generaliza para qualquer alvo onde a barreira é só "estar logado" (não vale para alvo com captcha
PRÓPRIO da aplicação, independente do gov.br — testar antes). Receita completa + caso medido no
TJSP: [`playbook-rpa-novo.md`](playbook-rpa-novo.md) §1.1.

O login é **e-mail + senha** — as mesmas `CONSULTAS_REGISTRADORES_LOGIN`/`SENHA` que a
`registradores_matricula` já usa via InfoSimples (conferidas preenchidas no `.env` em 2026-08-18).
O reCAPTCHA do formulário é servido oculto (`hideShowDiv(false)` emitido pelo servidor no
carregamento, confirmado no HTML em 2026-08-18) e só aparece por decisão do servidor, tipicamente
após falha de senha. O RPA trata a aparição como caso de exceção — detecta, alerta e para — em vez
de assumir que nunca ocorre. A checagem é de **visibilidade renderizada**, não de presença: o widget
está sempre no DOM.

✅ **Provado em 2026-08-18:** "certificado A1 não é pré-requisito **para ler**" está confirmado no
campo — o login por e-mail+senha abriu sessão real, sem reCAPTCHA. Ver §"O login funciona".
🔴 Para **protocolar** ele é pré-requisito, e desde 2026-09-12 a conta PJ com e-CNPJ existe (ainda
desligada, R$ 0): [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md) §2.6.

### Detecção de quebra

- Seletores num **único** arquivo de configuração, versionado. Nenhum seletor solto no código.
  ✅ `docker/rpa/seletores.json`, com `versao`, `medidoEm` e a origem de cada medição.
- **Canário diário**: alvo conhecido, valida a **forma** do retorno (campos presentes e tipados), não
  o valor. Quebra é descoberta pelo canário, não pelo cliente.
  ✅ `rpa:canario`, agendado às **07:20 de São Paulo** (dentro do expediente cartorário, antes do
  primeiro pedido do dia). 🔴 O `->timezone('America/Sao_Paulo')` é obrigatório: `app.timezone` é
  UTC — sem ele o `dailyAt('07:20')` dispara **04:20** daqui, e o alerta chega para operador
  dormindo (foi o que aconteceu em 2026-08-22).
  🔴 **A corrida que não LÊ a página não afere nada — e por isso há repescagem** (2026-09-12):
  o portal ficou inalcançável das 05:00 às 08:00 e a corrida das 07:20 caiu dentro da janela,
  devolvendo `TIMEOUT`; a forma ficou **24 h sem vigilância**, não por reprovar, mas por nunca
  chegar à página. Hoje `RpaCanarioCommand::formaAferidaHoje()` marca o dia como aferido **só**
  quando houve veredito sobre a forma (sucesso, `CODIGOS_LAYOUT` ou `CAPTCHA_VISIVEL`), e os slots
  de 09:20/11:20/13:20 carregam `->skip()` nesse marcador. Não é cadência maior: no dia normal são
  **zero** corridas extras, e o argumento contra vigiar de 10 em 10 (layout de ASPX muda em deploy
  do ONR, não em minutos) segue de pé. Param às 13:20 porque repescar de noite descobriria a quebra
  com o operador dormindo — o contrário do que o horário das 07:20 quer. **11 checagens, R$ 0 por corrida** — não faz login e não protocola: abre `Acesso.aspx` em
  contexto **anônimo** e confere seletor crítico, `maxlength` de e-mail e senha, `__VIEWSTATE`, o
  reCAPTCHA **não exigido** (ausente ou oculto) e o texto do modal de recusa. Falha abre alerta ao
  admin, com janela anti-repetição de 6 h.
  O texto de recusa está entre as checagens de propósito: é por ele que o login distingue
  "credencial recusada" de "layout mudou" — se o ONR trocar a frase, o RPA passaria a insistir numa
  recusa que não reconhece.
- `ExpedienteCartorio` continua governando quando vale bater — ver
  [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md).

## Fluxos

| Fluxo | Alvo | Natureza | Observação |
|---|---|---|---|
| Login + sessão | `/Auth` | pré-requisito | certificado digital preferido; e-mail+senha tem reCAPTCHA condicional |
| Pesquisa Prévia | `/PO/` | síncrono (~min) | CPF/CNPJ + **1 UF por chamada** → lista de matrículas. Alimenta `bens_encontrados` |
| Pesquisa Qualificada | `/CE/` | assíncrono (até 5 dias úteis) | usa o padrão de pedido represado das certidões 2 etapas |
| Consultas avulsas | vários | síncrono | mesma sessão, mesmo mutex |
| Monitor / Acompanhamento Registral | `/MonitorRegistral`, `/Acompanhamento` | polling | cadência própria; notificação pela infra de alertas existente |
| Reconciliação | listagens de pedidos | job periódico | **pré-requisito de cobrar cliente real** |

Detalhe de cada um, com URL e campos medidos, em [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md).

## Gaps / Plano de fases

- [x] **Sessão eproc — armazenamento e rotas.** Importação de login humano por CDP/jar e
      renovação HTTP em `tjsp-eproc/login.js`, com jars TJSP/TJSC separados. Contrato e estado
      operacional em [govbr-eproc §3.4](../../verticais/advocacia/certidoes-govbr-eproc.md).
- [x] **Sessão eproc — manutenção agendada.** `tjsp-eproc:sessao-importar` e
      `tjsp-eproc:sessao-manter`, com batida a cada 20 minutos e lock de cinco minutos.
- [x] **Sessão eproc — instalada.** Imagem incremental `rpa-20260919-1cbf966-amd64`, preservando
      as rotas da imagem anterior; detalhes da divergência de fontes e rebuild no doc do alvo.
- [ ] **Sessão eproc — ativação autenticada.** Novo login humano e primeira renovação real;
      cookies da medição já venceram. TJSC precisa de login no seu próprio portal.

- [x] **F1 — Fundação.** ✅ 2026-08-18. Container `oficialdata-rpa`, contrato/DTO, sessão persistida,
      mutex por conta, canário, comprovante. Nenhuma regra de negócio.
      ✅ **Provada de ponta a ponta:** login real, sessão reusada do jar, marcador positivo
      (`#lblNomeUsuario`) medido. Sem reCAPTCHA, sem pedido, R$ 0.
- [x] **F2 — Pesquisa Prévia ponta a ponta.** Contrato da API **medido pago** (§2.5),
      `RpaPesquisaPreviaAdapter`, fonte `pesquisa_previa_bens`, fila, normalização e projeção em
      `bens_encontrados` entregues. Protocolar exige sessão de **login forte importada** (gov.br);
      e-mail+senha só lê. O gov.br é resolvido pelo **laço humano** (`rpa:sessao-importar`), não por
      solver; sem sessão/gate a fonte fica indisponível sem cobrar.
- [x] **F3 — Reconciliação.** ✅ 2026-08-29. `App\Services\Rpa\ReconciliacaoPesquisaPrevia` +
      `rpa:reconciliar --listagem [--aplicar]`, agendado às 06:40. Varre a listagem do PNB no
      sentido **origem → nós**, que é o que faltava: `conferir()` parte da nossa linha e por isso
      nunca acharia pedido pago sobre o qual não temos registro.
      **A primeira varredura real achou 4 pedidos e R$ 30,48** que ninguém sabia que existiam
      (todos no CPF do smoke, 19–20/08). O doc estimava 2 pedidos e R$ 15,24.
      Inclui a **trava anti-duplicata** (`podeProtocolar` → `DUPLICATA_NA_ORIGEM`): antes de
      protocolar, pergunta à listagem se já existe pedido vivo para o mesmo documento na janela de
      `rpa.onr.janela_duplicata_dias` (5). A idempotência antiga era só local e não cobria a nossa
      linha ter sumido. **Desde 07/12/2026 a trava olha a UF**: a listagem não traz a UF, mas
      protocolo que é nosso tem a UF em `pesquisa_previa_pedidos`, e pedido nosso de outra UF não
      bloqueia (antes a 1ª UF de um CNPJ barrava as outras por 5 dias). Protocolo que não é nosso
      segue bloqueando qualquer UF. Duplicata real encerra o pedido na hora (`FALHA`), sem espera.
      🔴 **Órfão não é adotado automaticamente.** `pesquisa_previa_pedidos.user_id` é NOT NULL, e
      escolher o dono por eliminação poria um débito na conta de quem não pediu: vira
      `PesquisaPreviaOrfaAdmin` (e-mail + Telegram) e a decisão é humana. O que É casado sozinho é o
      **meio-órfão**: pedido nosso que criou no portal e perdeu o protocolo pelo caminho.
      ⚠️ A listagem do container traz **100 itens da página 1 e só**. A varredura fatia a janela ao
      meio quando ela volta cheia; janela de um dia com mais de 100 pedidos é declarada como
      truncada em vez de passar por completa — um protocolo que ficasse de fora seria lido por
      `conferir()` como "sumiu da origem", ou seja, `DIVERGENTE` falso.
- [ ] **F4 — Multi-UF.** Uma cobrança por estado, com orçamento explícito na tela antes do disparo.
      Hoje a tela escolhe **uma** UF por vez (`<select id="bensPreviaUf">` no painel de
      recomendações), com o emolumento de cada estado à vista — o orçamento existe, o que falta é
      poder marcar várias de uma vez. ⚠️ Depende da trava anti-duplicata da F3, que já entrou:
      sem ela, N estados de uma vez multiplicariam o risco de pagar duas vezes.
- [ ] **F5 — Pesquisa Qualificada.** Pedido represado + notificação, padrão das certidões 2 etapas.
- [ ] **F6 — Avulsas e monitoramento.** Cadência própria, alertas.
- [ ] **F7 — Troca pelo Web Service.** Só o adapter muda, quando o convênio sair.

F1–F3 são o que separa "funciona no meu teste" de "pode cobrar" — e as três estão entregues desde
2026-08-29.

## Testes

**F1 — 47 testes verdes em 2026-08-18** (34 Pest + 13 node), mais a validação em produção, nenhum deles tocando o portal:

| Onde | Cobre |
|---|---|
| `tests/Feature/Rpa/ContratoRpaTest.php` (20) | três estados (incluindo página sem marcador = `FALHA` e a contradição = `FALHA`), `QtdeOcorrencias` 1/0/-1/null, `null` nunca vira `0`, total não somado quando falta parcela, grafia exata do contrato oficial |
| `tests/Feature/Rpa/RpaClientTest.php` (30) | token em toda chamada, `exige_humano` nos 4 códigos que não se retentam, container fora do ar vira falha declarada, resposta sem estado cai em `FALHA`, canário avisa/não repete/respeita desligamento, **disjuntor** (timeout solitário não abre, 2º abre, manutenção abre na 1ª, resposta boa fecha e zera, falha nossa é ignorada) e a **copy do e-mail** por causa (origem fora ≠ forma mudou). ⚠️ O gate de `RPA_TOKEN` é pinado a `--alvo=onr`: o token é credencial do CONTÊINER, e a CNDT não passa mais por ele |
| `tests/Unit/Consultas/CndtCanarioTest.php` (22) · `tests/Feature/Rpa/CndtCanarioComandoTest.php` (4) | 🔴 **acesso ≠ forma** no canário da CNDT: GET repete trocando de nó (só com saída residencial — sem nó a trocar, repetir é bater no tribunal pela mesma resposta), HTTP de erro é `ORIGEM_INDISPONIVEL` e não reprova checagem nenhuma, POST de emissão nunca repete, disjuntor abre na 1ª só por FORMA, corrida verde zera o streak, e o e-mail manda a ação certa por alvo |
| `docker/rpa/testes/fundacao.test.js` (10) | serialização real da fila, mutex que sobrevive a tarefa que explode, renovação proativa aos 70 % do TTL, redação de senha e de credencial em query string |
| `docker/rpa/testes/preenchimento.test.js` (3) | 🔴 contra chromium de verdade: `page.type()` trunca no `maxlength`, atribuição de `value` não trunca, e o `FormData` do formulário carrega os 14 caracteres. Existe porque a primeira versão concluiu o contrário |

Regressão conferida: `tests/Feature/Advocacia/` segue **483 passed / 1795 assertions**.

**Validado contra o portal real em 2026-08-18** (R$ 0, nenhum pedido): login abre sessão, sessão
persiste e é reusada do jar, `conferirSessao()` acha o marcador positivo, canário passa **com a
sessão viva** (contexto anônimo) e o comprovante é gravado em `storage/app/rpa/`.

Roteiro previsto para as próximas fases:

- **Unitário**: parser sobre HTML **arquivado** (fixture), incluindo página de erro, sessão expirada
  e "nenhuma ocorrência". Os três casos da invariante 1 são teste, não convenção.
  O comprovante que a F1 já arquiva é a fonte natural dessas fixtures.
- **Integração**: fila → RPA → `ConsultaResultado` → `PatrimonioService` → `bens_encontrados`, sem
  tocar o portal.
- **Canário** (agendado): 1 alvo conhecido, valida forma. Falha abre alerta, não chamado.
- **Smoke pago**: registrado em `provedores/onr/smokes.md` quando o diretório existir — data, alvo,
  resultado, custo. Ver a regra em [`../../README.md`](../../README.md).

## 🔴 A tag da imagem: SUBIR o número a cada build

`docker-compose.yml` fixa `image: oficialdata-rpa:<versão>` e o serviço **não** monta `docker/rpa/src`
— o código vem da IMAGEM. Logo a tag é a única forma de saber, de fora, o que está servindo.

**Regra: `docker compose build rpa` sempre acompanhado de um número novo no compose.** Reconstruir
uma tag existente faz o histórico de imagens mentir sobre a ordem em que elas nasceram.

O custo disso já apareceu. Em 2026-09-03 o host tinha `1.0.0`, `1.1.0` e `1.2.0`, e a `1.0.0` — a
que roda em produção — havia sido **reconstruída por cima de si mesma**, passando a carregar código
mais NOVO que as outras duas. Uma leitura do compose concluiu "produção está na 1.0.0, as correções
de perfil da auditoria estão na 1.2.0 e nunca subiram". Estava errado em tudo: as correções já
estavam em produção, e subir a `1.2.0` teria **revertido** `navegador.js`, `config.js` e
`servidor.js`, além de apagar `src/pje/consulta.js`, que só existe nas imagens recentes.

⚠️ **O número sozinho nunca basta para diagnosticar.** Confira o que está SERVINDO:

```bash
# qual imagem e quando o container nasceu
docker inspect oficialdata-rpa-1 --format '{{.Config.Image}} | {{.Created}}'

# as marcas do perfil, medidas no container vivo (374 fontes, tela virtual de pé)
docker exec oficialdata-rpa-1 sh -c 'fc-list | wc -l; echo $DISPLAY; ps ax | grep -c "[X]vfb"'

# comparar um arquivo entre imagem e host — o teste que desfaz a confusão de tag
docker run --rm --entrypoint sh oficialdata-rpa:<tag> -c 'md5sum /app/src/navegador.js'
md5sum docker/rpa/src/navegador.js
```

⚠️ **Buildar publica o working tree, não o commit.** Como `docker/rpa/` costuma ter trabalho não
commitado (às vezes de outra frente em andamento), um build leva para produção o que estiver no
disco naquele instante. Conferir `git status docker/rpa` antes.

## Decisões já tomadas

| Decisão | Quando | Racional |
|---|---|---|
| **Tag de imagem nova a cada build — nunca reconstruir uma existente** | 2026-09-03 | a `1.0.0` foi reconstruída por cima e passou a ser mais NOVA que a `1.1.0` e a `1.2.0`; o compose deixou de dizer a verdade sobre o que serve, e um diagnóstico partiu do pé errado — quase revertendo `pje/consulta.js` em produção |
| Construir o RPA para busca de bens **e** para avulsas/monitoramento | 2026-08-18 | decisão do Felipe, com o convênio ONR em negociação na mesma data |
| RPA nasce atrás do contrato do Web Service oficial | 2026-08-18 | troca vira uma linha; sem isso a migração vira reescrita |
| Container dedicado, não script de host | 2026-08-18 | fila, retry e observabilidade; e teto de memória numa VPS que já travou por isso |
| Não pedir endpoint novo à InfoSimples | 2026-08-12 | herdada de [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md) §7 |
| Proxy **não** entra no desenho | 2026-08-18 | conta autenticada e paga; trocar de IP é o que dispara antifraude, não o que evita |
| Container com `profiles: [rpa]` | 2026-08-18 | `docker compose up -d` de produção não sobe chromium por acidente numa VPS que já travou por memória. Mesmo padrão do `worker` e do `app-test` |
| Preencher campo por **atribuição**, nunca `page.type()` | 2026-08-18 | `maxlength` trunca digitação e não trunca `value`. Na página real o limite é 30 e não faria diferença — mas limite de portal muda sem avisar, e `type()` truncaria em silêncio. Congelado em `docker/rpa/testes/preenchimento.test.js` |
| **Todo** trabalho roda em contexto isolado | 2026-08-19 | começou como exceção do canário (que mede a tela pública e a sessão viva escondia) e virou regra ao custar um bug: o contexto padrão do chromium guarda cookies entre corridas, e um cookie FALSO foi "conferido contra o portal" com sucesso — quem autenticou foi a sessão boa que já estava no navegador. Isolando sempre, cada operação prova a si mesma |
| `SUCESSO` de sessão exige marcador positivo **e** ausência do formulário | 2026-08-18 | página de erro não tem nenhum dos dois e passaria no teste que só olha a ausência. É a invariante 1 aplicada à autenticação |
| **Não** trocar a senha da conta no ONR | 2026-08-18 | foi a primeira proposta e estava errada: é a mesma credencial que a `registradores_matricula` usa em produção. Mexer nela para resolver um limite que não existia trocaria um problema imaginário por um real |
| Fila serial **e** mutex por conta, os dois | 2026-08-18 | hoje a serial cobre o mutex por acidente (concorrência 1). Quando a concorrência subir, a serial deixa de proteger e o mutex é a única coisa entre nós e uma sessão atropelada no meio de um pedido pago |

## Decisões em aberto

1. **Convênio do Web Service.** 🔴 A ligação de **2026-08-18 não avançou** — nenhum
   `IDParceiro`, nenhum encaminhamento. O canal oficial continua sendo o destino, mas saiu do
   caminho crítico: o RPA não espera por ele. Reabrir por escrito (`servicedesk@onr.org.br`),
   pedindo o processo de credenciamento de parceiro, e registrar a resposta aqui.
2. ~~**Conta pessoal × PJ.**~~ ✅ **ABERTA em 2026-09-12, e ainda DESLIGADA.** A conta PJ existe e
   foi autenticada com o e-CNPJ que já servia gov.br e JUCESP. Não virou porque nasceu com R$ 0 e a
   pessoal ainda tem R$ 97,74 — gasta-se aquele primeiro, e a ordem é depositar → virar → reciclar.
   Código pronto e inerte (`RPA_ONR_MODO`), runbook e o que não foi medido:
   [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md) §2.6.
   ✅ O risco antigo do `info-conta` está **resolvido, não pendente**: conta corporativa realmente
   não expõe créditos, mas quem responde pelo saldo é o `SaldoProvedorService` — lê o portal por RPA
   e cai no derivado (marco − gasto) quando a leitura falha. O que entra junto com a virada é um
   **marco de saldo novo**: o vigente é da conta velha.
3. **Preço ao cliente.** Referência de varejo medida em 2026-08-18: Cartório Fácil cobra
   **R$ 99,90** por pesquisa prévia.

4. ~~Quando gastar o primeiro login.~~ **Fechada em 2026-08-18:** login feito, sessão aberta, sem
   reCAPTCHA. Nada a decidir aqui.

5. ~~**Conta PJ × pessoal, e o que `config/consultas.php` afirma.**~~ ✅ **FECHADA em 2026-08-29.**
   A divergência não era de leitura de tela: `get_user_permissions` já carimbava
   `autenticacaoVia: "EmailSenha"` com perfil **"Cidadão"** — conta corporativa não devolve isso.
   Somado ao `#lblNomeUsuario` com nome de pessoa física, a conta é PESSOAL. O comentário de
   `config/consultas.php` → `registradores` foi corrigido no mesmo commit (dizia "conta PJ"), e
   agora registra também a decisão do item 2. Ficar com a divergência anotada nos dois lugares foi
   o erro: dois docs discordando por meses é pior que um errado, porque ninguém sabe qual seguir.
   ⚠️ Desde 2026-09-12 as duas afirmações passaram a ser verdadeiras ao mesmo tempo, sobre contas
   DIFERENTES — e por isso o comentário hoje abre com a tabela das duas, não com uma frase só.

**Reaberta em 2026-08-18 — certificado A1 tinha sido descartado cedo demais.** A conclusão de que
"o login por e-mail+senha basta" não sobreviveu à construção: o reCAPTCHA de fato nasce oculto
(medido, confirmado), mas a senha não cabe no campo. O certificado volta à mesa como **um dos três
caminhos**, não como pré-requisito nem como descartado. Continua valendo para os alvos que já exigem
ICP-Brasil (CENSEC/CEP).

## 🔴 Releitura obrigatória antes da F2 (2026-08-18)

O alvo mudou embaixo do desenho, três semanas antes de a F1 existir. **Três premissas desta camada
caíram**, e todas para melhor:

| Premissa | Estado |
|---|---|
| "não há API, por isso RPA" | **caiu** — `api2.onr.org.br` responde JSON |
| "PNB é fechado a empresa privada" | **caiu** — nossa conta está dentro |
| "uma UF por chamada, N cobranças" | **caiu** — a versão atual é nacional |

Isso não invalida a camada: o container, a sessão, o mutex, o canário, os três estados e o contrato
seguem valendo — e o RPA continua sendo a **ponte** até o convênio. O que muda é o miolo da F2:
**cliente de API, não parser de HTML.** A regra da camada previa exatamente isto ("troca-se o adapter
e nada acima percebe"); é a primeira vez que ela é cobrada.

🟢 **Ganho inesperado:** `POST /v1/pnb/pesquisa_previa/protocolos/usuario` devolve a listagem de
pedidos em JSON — a **reconciliação da F3**, que o desenho previa raspar de `ListagemPedidosPO.aspx`,
vem pronta.

🔴 **Bloqueio real e não técnico:** ler pode com e-mail+senha; **protocolar exige login forte**.
Conferido na API, não na tela: `get_user_permissions` concede 12 permissões em `pnb`, todas de
leitura/resultado/pagamento e **nenhuma de criar pesquisa**, com `autenticacaoVia: "EmailSenha"`
carimbado na resposta. O gov.br foi medido e está fechado para automação (hCaptcha escalou no
primeiro avanço, sem senha enviada). Sobra certificado A1, humano no laço, ou o convênio.

🟢 **O laço humano é barato — a sessão dura 4 h e a janela é ROLANTE** (medida 2026-08-19: o
vencimento anda a cada requisição). Quem loga uma vez não precisa logar de novo enquanto o robô
tocar a sessão: `rpa:sessao-importar` recebe a sessão do navegador e `rpa:sessao-manter` (agendado
de hora em hora) a mantém viva **sem gastar login** — e login é onde o captcha mora.

## Log de progresso

- **2026-09-24 — JUCESP, captcha nunca respondido:** `RpaClient::chamar()` rebaixava todo `estado` fora do `EstadoLeitura` a `FALHA`, então o `CAPTCHA_PENDENTE` de `/jucesp/socio-empresas` não chegava ao `JucespProvider` e toda busca que pedia o código saía como falha permanente (lotes 754/755). Agora `RpaClient::ESTADOS_INTERMEDIARIOS` deixa passar o pendente só nessa rota. Medido no mesmo dia: o CapSolver devolve minúsculas (`grnqz`, `9fart`) para um desafio que só desenha maiúsculas, e a busca passou respondida como `Z9GZ4` → o provider envia em MAIÚSCULAS e descarta leitura com tamanho diferente de 5. Esgotar as tentativas é `retry`, não `fatal`. Pendente no robô (exige imagem nova): o `waitForNavigation` do envio do captcha espera 45 s à toa, porque o postback volta à mesma URL e o chat do portal não deixa a rede ociosa. Teste: `tests/Feature/Rpa/JucespCaptchaPendenteTest.php`.

- **2026-09-19 — eproc, passo 3:** instalado com 25 testes Node (9 eproc + 16 fundação), smoke
  HTTP isolado e verificação Artisan/scheduler em produção. Sem sessão ativa: login humano novo
  ainda necessário. Atualização incremental preservou TJBA/PJe ausentes do servidor no checkout.

- **2026-09-19 — eproc, passo 2:** comandos Laravel, cron de 20 minutos e 49 testes passando
  (17 novos + 32 do cliente RPA). Falha técnica não vira ausência de sessão nem pedido de login.

- **2026-09-19 — eproc, passo 1:** extrator versionado, rotas internas de importação/manutenção,
  validade do `Set-Cookie`, mutex por tribunal e oito testes sem rede no Node 22. Login continua humano;
  cookies da medição expirada não foram importados.

- **2026-09-10 (o nó separado da CND Federal deixou de existir)** — a migração de 2026-09-06 levou a
  produção para `x86_64` (Hostinger/São Paulo), e o `oficialdata-rpa-1` passou a trazer
  `google-chrome` 153 amd64 no próprio contêiner. 🔴 **A exigência de binário continua exatamente a
  mesma; o que sumiu foi a necessidade de OUTRA MÁQUINA para satisfazê-la.** Conferido: `RPA_CND_FEDERAL_BASE_URL`
  vazia e `rpa-cnd-tunel.service` inativo — a chamada de `/cnd-federal/*` cai no `base_url` normal, que
  agora serve. O roteamento por rota de `RpaClient::baseUrlDe()` segue no código, inerte, e é o que
  permite religar um nó externo sem tocar em fonte nenhuma. ⚠️ O bloco `cnd_federal` de `config/rpa.php`
  pede a própria remoção ("no dia em que a VPS for amd64"); a limpeza está no backlog, não foi feita —
  mexer nela é mudança de comportamento, não de documentação.

- **2026-09-04 (CND Federal NO AR — o 4º alvo do contêiner, e o primeiro que exige amd64)** —
  `cnd_federal_direta` ligada em produção: emissão no portal da Receita por robô próprio, **R$ 0 de
  provedor**, PJ e PF, **8/10** medido pelo caminho de produção. A parede era o **binário** (chromium
  arm64: 0/120 · Google Chrome amd64: 8/10), e como a VPS é `aarch64` a fonte sai por um **nó
  separado** alcançado por túnel SSH, roteado POR ROTA em `RpaClient::baseUrlDe()` — ONR, JUCER e
  TJMG continuam no nó principal, que é onde vivem o `rpa_estado` e o A1.
  🔴 **Duas lições que valem para TODO alvo daqui:** (a) o `entrypoint.sh` testava o SOCKET do Xvfb e
  não o processo, então `docker stop`/`start` deixava o contêiner **sem X server** — corrigido com
  `pgrep`, e isso afetava ONR/JUCER também; (b) **`element.click()` por JS não submete formulário
  Angular** — é `page.mouse` em coordenada, e o sintoma do clique sintético é "sem resposta",
  indistinguível de captcha recusado. Ver `cnd-federal.md` §"DOIS BUGS NOSSOS".

- **2026-08-29 (F3: a reconciliação passa a olhar do lado de lá para cá)** — `rpa:reconciliar
  --listagem` varre a listagem do PNB e casa com `pesquisa_previa_pedidos`; meio-órfão (pedido
  nosso sem protocolo) é recasado sozinho, órfão de verdade vira `PesquisaPreviaOrfaAdmin` para
  decisão humana. **A primeira passada real achou 4 pedidos pagos e R$ 30,48 sem linha nossa.**
  Junto veio a trava anti-duplicata em `podeProtocolar()` (`DUPLICATA_NA_ORIGEM`), que é o que a
  regra "reconciliar antes de criar pedido novo" sempre pediu e nunca existiu. 9 testes novos.
  Achado de leitura: o container pede 100 itens da página 1 e só — a varredura fatia a janela ao
  meio quando ela volta cheia, senão um protocolo fora do recorte viraria `DIVERGENTE` falso.


- **2026-08-25 (a imagem passa a se explicar sozinha)** — A captura carimba a faixa de procedência
  no topo da página (endereço, hora dos bytes, alvo, SHA-256) e destaca documento e nome antes de
  fatiar; `consulta:recapturar-tela` conserta o comprovante em que a captura não aconteceu.
- **2026-08-25 (o container passa a imprimir tela de origem pública)** — `POST /captura` +
  `src/captura.js` + 3 testes de node. Não é ONR e não navega: renderiza HTML já arquivado para o
  comprovante das origens que não emitem documento. Ver a seção acima.
- **2026-08-21 (margem por tier substitui margem fixa)** — A margem de venda do repasse ONR (Pesquisa
  Prévia + matrícula/certidão RI Digital) deixou de ser um número global (`rpa.onr.margem_venda`
  1.6× / `margem_repasse_cartorio` R$20 fixo) e virou `margem_onr_pct`, capability por
  `SubscriptionPlan` — Corporativo (R$3.000/mês) 5% · Escritório (R$1.200) 10% · Equipe (R$799) 15%
  · demais planos 25%. Resolvido por `App\Support\Consultas\MargemOnrResolver`, editável em
  `/app/admin/planos` sem deploy. Detalhe da fórmula em
  [`pesquisa-previa-arquitetura.md`](../../provedores/onr/pesquisa-previa-arquitetura.md).
- **2026-08-19 (a instrução que falhou com gente de verdade)** — Pedir "copie o cabeçalho `Cookie`
  no DevTools" falhou na primeira tentativa real: o que veio foram os headers de **resposta** de um
  arquivo de CDN de terceiro (`securiti.ai`), que não carrega cookie nenhum. Instrução que depende
  de a pessoa escolher a requisição certa **e** a seção certa do painel é instrução que vai falhar.
  `App\Services\Rpa\CookieColado` passa a aceitar "Copy as cURL" (`-H 'cookie: …'` ou `-b`), bloco
  de headers colado inteiro, rótulo e valor em linhas separadas, ou o valor puro — e **recusa com
  explicação** os dois casos que enganam: headers de CDN e cookie só de analytics. 9 testes.
- **2026-08-19 (F2 começa — adapter, mapper e fila)** — Escrito o miolo da F2 SEM gastar: cliente da
  API do PNB no container (`docker/rpa/src/onr/pnb.js`, cunha o token e chama a API direto),
  `RpaPesquisaPreviaAdapter` traduzindo o JSON do PNB no DTO `ConsultaPesquisaPrevia_v4` — **provado
  contra o JSON real do smoke** (matrícula 173267) — e a **fila serial** `ProcessarPesquisaPreviaRpaJob`
  (`WithoutOverlapping` por conta, fila `rpa`, `tries=1`), a arquitetura de "sempre fila, sem conflito
  de sessão". O plugue de credencial vive na camada de sessão: hoje gov.br importado, amanhã A1, e o
  pnb.js/adapter não mudam. Falta: capturar a API de pagamento por saldo e ligar criar+pagar+poll
  (precisa de sessão forte fresca). 63 Pest + 14 node verdes.
- **2026-08-19 (fluxo pago ponta a ponta — R$ 7,62)** — Com a sessão gov.br importada, o pedido de
  Pesquisa Prévia foi feito e PAGO de ponta a ponta: alvo JOAO SALOMAO (`442.273.048-73`), SP,
  R$ 7,62 do saldo (114,88→107,26). **1 ocorrência** (matrícula 173267, 4º RI de São Paulo).
  Descobertas que definem a F2: (a) **criar ≠ pagar** — `pedido/pago` deixa "Aguardando pagamento"
  sem debitar, e o risco real é criar-sem-pagar, não pagar-órfão; (b) resultado é
  **assíncrono-rápido (~1 min)**, poll curto, não a máquina de expediente das certidões; (c) o
  payload do resultado (`itens[]` com cartório/matrícula/cns) mapeia direto no DTO. Contrato completo
  medido em [`onr-ridigital.md`](../../provedores/onr/onr-ridigital.md) §2.5. Arquitetura confirmada pelo Felipe: **todo
  RPA é API consumida pelo Laravel, com FILA de pedidos entre os dois para não haver conflito** de
  sessão. Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/referencias/onr/pnb-2026-08-19/`.
- **2026-08-19 (o cookie falso que passou)** — Ao testar o encanamento do `rpa:sessao-importar` com
  um cookie deliberadamente inválido, o comando respondeu "sessão importada e CONFERIDA contra o
  portal". O contexto padrão do chromium guardava os cookies da corrida anterior, e a verificação
  passou **pelo motivo errado**. Um jar inválido viraria jar "válido" e a verdade apareceria no meio
  de um pedido pago. Corrigido: `comPagina()` **sempre** abre contexto isolado, sem opção. O mesmo
  teste agora devolve `SESSAO_EXPIRADA`, como tem de ser.
- **2026-08-19 (laço humano e a sessão de 4 h)** — Conclusão do dia anterior CONFERIDA na API:
  `get_user_permissions` não concede permissão de criar pesquisa com `autenticacaoVia: EmailSenha`.
  Medido junto que a sessão vale **4 h com janela ROLANTE**, não os 20 min que o container assumia —
  ele relogava a cada 14 min à toa, doze chances de captcha por hora. Entram
  `rpa:sessao-importar` (o humano loga uma vez, cola o cabeçalho `Cookie`) e `rpa:sessao-manter`
  (agendado de hora em hora, empurra a janela sem gastar login). 39 testes Pest + 14 node.
  Custo: **R$ 0**.
- **2026-08-18 (o alvo mudou)** — Pesquisa Prévia migrou em 27/07/2026 para `app.onr.org.br`: SPA +
  API JSON, escopo nacional, nome "Pesquisa Nacional de Bens". Saldo R$ 114,88, zero pedidos.
  Ler funciona; **protocolar exige login forte** e o gov.br está fechado para automação por captcha.
  F2 volta para replanejamento — vira cliente de API. Preços da versão velha medidos por UF (R$ 7,62
  em SP a R$ 122,39 no RJ, 16× de dispersão) ficam em `config/rpa.php`. Custo do dia: **R$ 0**.
- **2026-08-18 (login provado)** — Primeira sessão real no portal: **abriu, sem reCAPTCHA**, ficou
  persistida e foi reusada do jar sem novo login. Nenhum pedido, nenhum emolumento. Dois achados no
  caminho: (a) `LoginGeral.aspx`/`DefaultPO.aspx` não são a tela de login — o painel de e-mail+senha
  delas é `d-none` e os atributos divergem da tela real; o login é `Acesso.aspx`, onde o `maxlength`
  da senha é 30 e não 10; (b) o canário precisa de contexto anônimo, senão a sessão viva o faz
  reprovar todo dia. Seletores em `2026-08-18.3`, marcador positivo `#lblNomeUsuario` medido.
- **2026-08-18 (correção, mesmo dia)** — O bloqueio do login estava errado e foi removido.
  `maxlength` restringe digitação, não atribuição: `page.type()` mandava 10 dos 14 caracteres, mas
  `input.value = senha` manda os 14, e é `value` que o formulário serializa. Medido com chromium
  real e congelado em 3 testes. A recomendação anterior — trocar a senha da conta no ONR — era pior
  que o problema: é a credencial que a `registradores_matricula` usa em produção. Nada foi enviado
  ao portal em nenhum momento.
- **2026-08-18 (F1 entregue)** — Container `oficialdata-rpa` no ar (node 22 + chromium, `mem_limit 1g`,
  `shm_size 512m`, serial, reciclagem a cada 20), contrato de `ConsultaPesquisaPrevia_v4` em DTO,
  fila + mutex por conta, cookie jar em volume, comprovante no `app_storage`, canário agendado
  (11 checagens, R$ 0) e testes verdes. Custo do dia: **R$ 0**.
- **2026-08-18 (fim do dia)** — Ligação com o ONR **não rendeu convênio**. Certificado A1 indisponível
  e **descartado como pré-requisito** após medir o login do portal. F1 destravada: nada mais bloqueia
  a fundação.
- **2026-08-18** — Levantamento completo (R$ 0): Web Service oficial do ONR localizado e documentado,
  PNB/SICAR/WSDenatran verificados e descartados por gate estatal, concorrência mapeada (todos
  portal manual, nenhum com API), termos de uso lidos. Decisão de construir o RPA. Este diretório
  criado; nenhuma linha de código.

## Checklist — alvo novo de RPA

> 🔴 **Este checklist virou o [`playbook-rpa-novo.md`](playbook-rpa-novo.md)**, que traz o método
> completo e as armadilhas medidas na Pesquisa Prévia (F1→F3). O resumo abaixo continua válido;
> o playbook é o que evita repetir os erros que já custaram dinheiro.

Para o segundo alvo (CNIB, CENSEC/CEP, o que vier) não recomeçar do zero:

1. **Existe canal oficial?** API, Web Service, convênio. Se existe, ele é o destino — o RPA é ponte
   com data de validade, e isso vai escrito no doc do alvo.
2. **Ler os termos de uso do serviço específico**, não do portal em geral. No RI Digital a vedação a
   robô é **escopada** em um serviço só — a leitura genérica teria bloqueado o projeto inteiro à toa.
3. **Medir de graça primeiro**: HTML público, bundle JS, swagger, manual em PDF. O levantamento do
   ONR inteiro custou R$ 0. **No bundle está também quais chamadas o captcha realmente protege** —
   na CND Federal ele guardava 1 de 4 rotas, e descobrir isso mudou o custo do projeto inteiro.
3b. **Bateu em captcha? Audite o PERFIL antes de gastar** — [§ Perfil do navegador](#-perfil-do-navegador--a-escada-anti-detecção).
   WebGL ausente, `screen` 800×600, 22 fontes e Client Hints incoerentes derrubam a tentativa antes
   de qualquer proxy ou solucionador, e corrigir isso é grátis.
4. **Um `.md` irmão neste diretório**, com: contrato medido (campos exatos), fluxos com URL, gates de
   acesso, riscos e data de cada medição.
5. **Reusar a fundação**: container, session broker, mutex, canário, arquivador de comprovante. Alvo
   novo entrega parser + seletores + DTO, nada de infraestrutura.
6. **As cinco invariantes valem para todo alvo.** Não são específicas do ONR.
7. **"Inviável" só com medição junto.** Origem que pontua risco tem taxa, não porta fechada: se
   tentar é grátis, o documento vale meses e o resto do fluxo é determinístico, o desenho certo é
   **retentativa**, não desistência. Falhando qualquer uma das três, a decisão vira comercial
   (convênio/API oficial) — e aí também se diz o número.

## Vigilância de integrações próprias — 15/10/2026

- [x] Inventário completo em produção: 338 fontes, 217 com executor próprio/61 providers e 28 pares diretos; [matriz por fonte](../../provedores/origens.md#auditoria-de-sessões-e-intervenção--15102026).
- [x] Mesmo `govbr-manter`/`JuntasSessaoVigia`/`rpa:juntas-vigiar`: PDPJ, silêncio por alvo, falha prolongada, lembretes e recuperação; monitor parado de09/10 religado no Chrome ativo.
- [x] Batimentos dos atendentes e sinal por grau TJTO; ONR/eproc relatam nas manutenções existentes; A1 local tem aviso de validade/ausência/ilegibilidade.
- [ ] Expiração/renovação PDPJ real, conector comercial, canários das demais fontes e watchdog independente permanecem conforme matriz; formulário/heartbeat não encerram essas pendências.

O navegador é observado a cada 5min mais duração da rodada, com relatos imediatos por alvo;
20min sem sinal ou de falha técnica persistente gera aviso. ONR usa80min de silêncio (manutenção
horária), eproc35min (*/20). Queda/recusa de acesso/CDP são causas diferentes. Atendentes usam os
batimentos existentes; um grau TJTO não encobre o outro. O A1 avisa até14dias antes/vencido/ilegível,
com lembrete diário; demais incidentes têm lembretes6h e recuperação por sinal positivo.

Não se introduziu gate de venda no vigia: ele avisa o operador. `ProviderObservado` mantém o
breaker existente e agora registra exceções de conexão; erro de programação não vota.
HTTP público sem sessão consta “não se aplica”: nenhum keep-alive artificial foi ligado.

Operação read-only: `php artisan rpa:juntas-vigiar --sem-aviso` não envia nem consome deduplicação.
`login-humano-vnc.sh manter` recusa substituir outro processo ativo. Preservar perfil/abas e usar
porta do Chrome existente; não abrir/reiniciar browser para tentar corrigir uma recusa de acesso.
Estado persistente em `rpa/govbr-manter/status.json` no disco local permite reconstruir expectativas
após cache limpo; incidentes conhecidos não caducam em sete dias. Não publica cookie/token/HTML.

Log15/10/2026: auditoria de todas as fontes próprias, correções e testes de falha/recuperação no monitor compartilhado; ledgers institucionais atualizados sem gastos ou mensagens de teste.


## Canários HTTP públicos no vigia compartilhado — 16/10/2026

- [x] `rpa:canario-publico`:24 entradas/schemas,12 fontes (SIAM, SPU, DataGEO e9 GeoSampa). GET sem alvo/solver/emissão, prazo normal6h e reteste10min; comando */10, trava8min, silencioso6h20min.
- [x] Mesmo `JuntasSessaoVigia`/canais/lembrança/recuperação, com motivos públicos próprios (sem pedir VNC/login). Sinais por camada, sem sucesso de outra apagar incidente. Sem fonte própria selecionada ou com canário desativado, não mantém expectativa artificial e não declara recuperação. Espelho público separado do arquivo do keep-alive preserva sinais após cache limpo.
- [x] Prova de24/24 HTTP200/VIVO em16/10 04:02 UTC;69 testes/268 asserções e Pint aprovados. Flags `--listar`, `--alvo`, `--forcar`, `--sem-aviso` e `--json`; diagnóstico não envia notificação externa de teste.

Contratos específicos: [SIAM](../../provedores/semad-mg/siam-mg.md), [SPU](../../provedores/spu/spu-dados-imoveis.md), [DataGEO](../../provedores/cetesb/cetesb-areas-contaminadas.md) e [GeoSampa](../../provedores/prefeitura-sp/geosampa.md). Não alimenta breaker comercial; `VIVO` aqui é entrada/schema reconhecido, não consulta integral ou sessão. Memória do agendamento no host não substitui a sonda em outra máquina.

Log16/10/2026: canários gratuitos agregados ao monitor compartilhado, com prova real e falhas/recuperação simuladas; demais famílias continuam na matriz.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.


## Canários de APIKey e isolamento de índices — 16/10/2026

- [x] Catálogo ampliado de24 para87 alvos/18 fontes: cinco endpoints CGU e58 índices DataJud, derivados dos mapas executáveis existentes.
- [x] Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.
- [x] APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.
- [x] 81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`.

CGU: cinco canários reais HTTP200/VIVO às14:16 UTC. DataJud: TJAP/TJMT aprovaram no recon, TJSP retornou ERRO_REDE pelo canário às14:17; uma aprovação não representa todos os índices. Regras específicas/ledgers nos diretórios [CGU](../../provedores/cgu/README.md#canários-de-credencial-e-contrato-por-endpoint--16102026) e [CNJ](../../provedores/cnj/README.md#canário-datajud-por-índice--16102026). Log16/10/2026: mesma vigilância ampliada para chaves estáticas e contratos por endpoint; sem manutenção artificial de sessão.

Complemento de prova pelo comando real16/10: TJAP retornou ERRO_REDE/HTTP0 às14:18:33 UTC (30,37s), apesar de200 no recon anterior; TJMT VIVO/HTTP200 às14:19:03 UTC (29,69s). Não é recuperação global do DataJud. Os sinais por índice preservam a oscilação sem classificar como chave revogada ou processo ausente.

Execução automática comprovada16/10: ciclo iniciado14:20:29 UTC e concluído14:25:49 UTC,16 medições/39 adiadas entre os55 índices elegíveis; os três medidos manualmente ainda estavam dentro do próprio intervalo. Log `catalogo=87/houve_falha=true`; não se declarou sucesso global. Orçamento5min impede iniciar outra medição após o prazo, mas a requisição em curso termina no próprio timeout: duração real5min20s, inferior à trava8min. No mesmo ciclo, TJPE/TJPI aprovaram em18,93s/27,99s, enquanto outros índices falharam em30s. Adiados conservam leitura antiga e prioridade na próxima rodada; não são aprovações.


## Entrega retentável dos alertas — 16/10/2026

- [x] Em Laravel12 da imagem em uso, `NotificationSender::queueNotification()` despacha `SendQueuedNotifications` com um único canal por job. Prova simulada:2 jobs para1 aviso, canais mail/Telegram separados. A justificativa antiga de engolir erro para não repetir e-mail estava incorreta nessa execução. O canal agora lança RuntimeException saneada em falha de transporte ou HTTP/`ok:false` para notificações ShouldQueue; o job Telegram pode retentar sem reenviar o job mail. Notificação sem ShouldQueue continua registrando falha sem lançar. Chamadores que forcem `sendNow` em uma notificação ShouldQueue não recebem essa garantia de isolamento; nenhum uso Telegram assim foi localizado.
- [x] Avisos de sessão/processo/A1/canário público, fontes agrupadas/queda/retorno, canário RPA/tribunal e passaporte Anubis usam3 tentativas com backoff60/300s nos jobs existentes. Outros avisos ShouldQueue herdam a política do worker. Não cria fila, tabela ou monitor paralelo. Token/chat ausentes continuam skip intencional; conferir configuração e destinatário faz parte da saúde do canal. Sucesso exige HTTP2xx e `ok=true`; log de aceitação contém somente classe, ID da notificação e HTTP. Falha contém tipo da exceção ou HTTP/código, sem URL com token, texto, destino pessoal ou descrição remota; exceção sem encadear segredo para `failed_jobs`.
- [x] 93 testes/464 asserções aprovados em16/10 (canal Telegram, vigia, canários e agrupamento), com HTTP/mail/fila simulados; teste executa mail1vez, falha Telegram e retenta só seu job. Ensaios também cobrem recusa `ok:false`, transporte, recuperação, configuração, roteamento, backoff e ausência de segredo nos logs/exceções. Pint em13 arquivos aprovado. Suíte usa TEST_TOKEN próprio para isolar Storage::fake de outras tarefas simultâneas.

Produção16/10/2026 14:39 UTC:3 admins com e-mail,1 rota Telegram, token configurado, fila database/mailer smtp. Fila pendente0, failed_jobs17, nenhum dos17 é envio de notificação (classes/datas conferidas sem publicar payloads). Isso não é recibo de entrega. `queue:restart` sinalizou encerramento após job corrente; três workers e worker-api voltaram às14:39:14–14:39:16 UTC, comprovando carregamento do código. Não foi reiniciado navegador nem container RPA. Evidências sanitizadas em `assets-privados/saude-alertas-telegram-20261016/`.

Retentativa após timeout pode duplicar uma mensagem Telegram já aceita sem resposta: entrega exatamente uma vez não está provada. Falha definitiva após3 tentativas fica em `failed_jobs`; lembretes de incidentes persistentes seguem as janelas existentes, mas uma recuperação cujo job de envio falhe definitivamente não tem recibo externo garantido. Aceitação pela API não prova leitura no telefone. Não houve envio externo de teste, replay da fila, alteração de preço/gate ou sessão/browser. Falha geral de canal/host ainda exige vigilância independente. Contrato compartilhado em [Telegram](../telegram.md#retentativa-e-evidência-de-canal--16102026). Log16/10/2026: retentativa de alertas e recuperação sem repetição de e-mail comprovadas por simulação.


## Primeira leitura adiada não é falha comprovada — 16/10/2026

- [x] Canário público INICIANDO significa inscrito, ainda sem medição; antes da primeira leitura não pode gerar falha técnica em20min. Só avisa silêncio se ultrapassar6h20min sem concluir a primeira verificação. Quando a primeira medição falha, a janela20min começa nessa medição, sem incluir tempo de fila. Reinscrição após cache limpo preserva estado/data/falha comprovados do espelho, sem rejuvenescer sinal ou apagar incidente. Alvos com falha real continuam avisando e somente VIVO do próprio alvo permite recuperação; não foi apagada marca de incidente para simular normalização.

Falha reproduzida por2 testes antes da correção.73 testes/423 asserções aprovados depois (canário/vigia), com fila/HTTP/notificações simulados, mais cenário de cache limpo; Pint em2 arquivos aprovado. Produção: antes34 INICIANDO classificados falha_publica,18 VIVO e6 ERRO_REDE. Após correção e avanço normal da rodada:28 INICIANDO sem falha,24 VIVO,6 ERRO_REDE com falha preservada. Contagens são fotografias de16/10, sem promover alvos aguardando a saudáveis ou afirmar consulta integral. Nenhuma mensagem externa de teste, consulta paga ou reinício de browser/container. Evidências sanitizadas: `assets-privados/saude-canarios-inicializacao-20261016/`.

Log16/10/2026: corrigida classificação de espera como falha após expansão DataJud; silêncio e falhas reais permanecem independentes.


## Entradas INPI/SIARE e cadastro TRF1 — 16/10/2026

- [x] INPI: sessão anônima temporária e formulário em dois GETs; SIARE: formulário/opções dinâmicas por IPv4, ambos HTTP200/VIVO às14:47:33 UTC.
- [x] TRF1: dois formulários por grau implementados/testados, aguardando configuração habilitada no app atual; não inscreve obrigação artificial antes disso.

Catálogo91 alvos/21 fontes possíveis; runtime89 alvos/20 fontes configurados,2 TRF1 aguardando. Matriz de próprias ampliada para225 fontes/64 providers no registry346, sem alterar a oferta da nova frente TRF1. Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Log16/10/2026: sessão pública sem login humano e formulários incorporados ao mesmo motor.


**Aceitação real do canal16/10/2026:** registros existentes após a reciclagem dos workers mostram4 aceites `telegram: sendMessage aceito`, HTTP200 e `ok=true`, classe `JuntaSessaoCaiuAdmin` (últimos14:43:54/14:44:53/14:45:40 UTC). São notificações da operação normal do vigia, não envios de teste ou replay provocado. Comprova aceitação pela Bot API, sem prova de leitura no telefone ou recibo de e-mail. Extrato sanitizado em `assets-privados/saude-alertas-telegram-20261016/saude-telegram-aceitacao-real-20261016.json`.

## Depuração ativada no perfil já autenticado — 19/10/2026

- [x] Estado posterior ao diagnóstico inicial: humano ativou `chrome://inspect/#remote-debugging` no mesmo Chrome/display93 e permitiu conexão. WebSocket do browser disponível via `DevToolsActivePort`, porta local9222; endpointsHTTP/json retornam404. Chrome não reiniciado e cookies não exportados. VNC atual5901;5902/5903 fechadas, acesso restrito aoIP previamente autorizado.
- [ ] ClienteCDP/keep-alive atuais precisam adaptação para browserWS com conexão persistente consentida; desconectar/reconectar a cada ciclo pede novo diálogo. Observação transitória única do MTE iniciada, duasGETs15:41UTC autenticadas; [contador, medições e limites](../../provedores/mte/README.md#relogin-e-início-da-medição-contínua--19102026-1541utc). Não é recuperação do atendente nem liberação de venda.

Log19/10/2026 — Conexão runtime sem restart comprovada e observação de renovação iniciada; sem emissão, solver ou cobrança. Fotografia antiga “semCDP” não descreve mais o Chrome atual.


## Serviço central de abas — 20/10/2026

- [x] Contrato `comLease(instancia, callback)` implementado e testado com Chrome isolado, incluindo cookie persistente após restart.
- [x] Perfil gov.br legado recuperado em volume, CCC/keep-alive retomados e supervisão após boot habilitada; autenticação humana ainda pendente.
- [ ] Adoção integral dos consumidores e migração dos demais nós, individualmente.

Log20/10 — [Contrato, provas e rollback](contrato-sessoes.md); MTE/eproc :93 preservados, monitor e implementação eproc não modificados.


## Revalidação de30/10/2026

- [x] Infraestrutura, produtores exclusivos e transporte ao vigia revalidados;44 testes aprovados.
- [x] Corrigido início da falha após reinício do mantenedor; isolados pausados carregaram os patches sem reiniciar Chrome.
- [ ] CCC/JUCESE/JUCEES aguardam consentimento e revalidação; MTE502; JUCEMG/PDPJ/SIGEF/TJTO aguardam autenticação/prova funcional.

Log30/10 — Estado confirmado e pendências de boot no [handoff](handoff-pos-reboot.md#auditoria-atual--30102026-0205-brt). Nenhuma fonte reativada; painel e provider eproc preservados.
