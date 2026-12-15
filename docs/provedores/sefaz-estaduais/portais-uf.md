---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, origem, sefaz-estaduais, cnd-estadual, caminho-proprio]
---

# CND estadual — portais de emissão por UF

[Visão geral](README.md) · [Catálogo operacional](catalogo-operacional.md) · [Ledger](smokes.md) · [Contrato InfoSimples](../infosimples/README.md)

**PE, 15/12/2026.** A Certidão de Regularidade Fiscal usa
`https://atendimento.sefaz.pe.gov.br/`, formulário `frm_psfz_cert_regularidade_fiscal`,
login sob demanda pelo e-CNPJ e Turnstile no modal. A URL GPF da matriz continua
referência histórica do serviço de dívida ativa. O gate da CRF própria está fechado.
[Contrato e ledger de PE](../sefaz-pe/README.md).

Levantamento para a pendência **CND Estadual própria por UF** (pedido do Felipe, 2026-10-14). As 27
URLs foram coletadas pelo operador nas páginas públicas da InfoSimples em 29/10/2026 e são a
**origem institucional** de cada UF — não substituem o contrato da revenda, que segue em
[`../infosimples/README.md`](../infosimples/README.md) §4.1 (slug `sefaz/{uf}/certidao-debitos`).

Sondagem de 29/10/2026: **GET público, sem login, sem emissão, R$ 0**. Mede apenas alcance do nosso
egresso e pistas de captcha/SSO no HTML — **não** homologa formulário, emissão para terceiro nem
documento. `pronta()` de nenhuma fonte muda por este arquivo.

**Fotografia histórica de 31/10 (a matriz atual está abaixo):** MG e RS estão ativos; GO, BA, MS, MT e MA emitiram negativas com PDF,
mas seus gates seguem fechados; PR gerou negativa sem PDF e foi congelado após recusa 403.
AC teve nova rodada pelo menu público e terminou em acesso negado; [contrato parcial](../sefaz-ac/README.md).
**Continuidade AP→SP→PE:** AP abriu frame visitante em Chromium real, corrigindo a antiga
interpretação de `noframes`; segundo ato especificamente autorizado entregou negativa com PDF
original. Provider/integração/testes preparados, gate fechado; [contrato/ato](../sefaz-ap/README.md).
SP/PE chegaram ao
login no Chrome gov.br existente; SP atende em dias úteis06h–21h BRT, e esta rodada foi sábado.
Ver [SP](../sefaz-sp/README.md) e [PE](../sefaz-pe/README.md). Captcha/navegador/timeout não
equivalem a inviabilidade; cada resposta/documento ainda exige contrato e prova próprios.
As referências antigas a “sem captcha” abaixo descrevem somente a primeira tela histórica,
não reproduzida nessa rodada. As linhas de GET abaixo preservam a medição de 29/10; os
achados posteriores e o [handoff](caminho-proprio.md#próxima-frente--ac-genexus) prevalecem.

| UF | Portal de emissão | GET 29/10 | Pista no HTML |
|---|---|---|---|
| AC | `http://sefazonline.ac.gov.br/sefazonline/app.cndprincipal` | 200 histórico; rodada atual 403/redirect | GeneXus; quatro passos e sem captcha na primeira tela na sondagem anterior. Rodada atual de 31/10: acesso negado também pelo menu oficial Chromium; HTTPS existe no host. [Contrato parcial e evidências](../sefaz-ac/README.md); emissão não medida |
| AL | `https://contribuinte.sefaz.al.gov.br/certidao/#/emitir-certidao` | 200 | **hCaptcha** |
| AM | `http://sistemas.sefaz.am.gov.br/GAE/mnt/dividaAtiva/certidaoNegativa/emitirCertidaoNegativaNaoContPortal.do` | 200 | — (GAE, rota "NaoCont" = não contribuinte); **HTTP sem TLS** |
| AP | `https://www.sefaz.ap.gov.br/sate/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060` | **200** | Chrome real abriu frame `DIAf_EmitirCertidaoDebito.do?limparSessao=true`, visitante IE/CNPJ/CPF; `noframes` não é recusa. [Contrato medido](../sefaz-ap/README.md) |
| BA | `https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx` | 200 | — (módulo "Publico") |
| CE | `https://consultapublica.sefaz.ce.gov.br/certidaonegativa/preparar-consultar` | 200 | **reCAPTCHA** |
| DF | `https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao` | 200 | shell de 3.119 bytes com **zero `input`** — SPA, como o PR era. Sem captcha no HTML, mas o formulário vem por JS (conferido 31/10/2026) |
| ES | `https://s2-internet.sefaz.es.gov.br/certidao/cnd` | ❌ timeout 60 s | sem resposta ao nosso egresso |
| GO | `http://www.sefaz.go.gov.br/Certidao/Emissao/` | 200 | —; **HTTP sem TLS** |
| MA | `https://sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf` | **200** | ✅ **EMITIU em 31/10/2026** — certidão 269601/26, 9,25 s, R$ 0,0150 de OCR. TLS completado pelo AIA, JSF/RichFaces em **três passos A4J**. Ver abaixo |
| MG | `https://cdt.fazenda.mg.gov.br/` | 200 | **já é caminho próprio** — [sefaz-mg](../sefaz-mg/README.md), A1/mTLS + OAuth |
| MS | `https://servicos.efazenda.ms.gov.br/pndfis/Home/Emissao` | 200 | menciona captcha (provedor não identificado no HTML) |
| MT | `https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto?origem=60` | 200 | título é literalmente "SEFAZ-MT \| Captcha" |
| PA | `https://app.sefa.pa.gov.br/emissao-certidao/template.action` | ❌ resposta vazia, depois timeout | sem resposta ao nosso egresso |
| PB | `https://www.sefaz.pb.gov.br/servirtual/certidoes/emissao-de-certidao-de-debitos-cidadao` | 200 | **reCAPTCHA** + menção a certificado digital |
| PE | `https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal` | redireciona | **SSO `sso.sefaz.pe.gov.br` → broker gov.br** (confirma o levantamento de 19/10) |
| PI | `https://siatweb.sefaz.pi.gov.br/portal-publico/aplicacao/certido/103` | 200 | Entrada pública do SIAT, sem login. [Contrato](../sefaz-pi/README.md) |
| PR | `https://cdwfazenda.paas.pr.gov.br/cdwportal/certidao/automatica` | 200 | shell SPA de 455 bytes; formulário carrega por JS |
| RJ | `https://crf-unificada-web.fazenda.rj.gov.br/crf-unificada-web/#/` | 200 | menciona captcha; SPA |
| RN | `https://uvt2.set.rn.gov.br/#/services/certidao-negativa/emitir` | ❌ timeout 60 s | sem resposta ao nosso egresso |
| RO | `https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp` | 200 | — (rota "Publico") |
| RR | `https://portalweb.sefaz.rr.gov.br/cnd/servlet/wp_siate_emitircndcentralservicopublica` | **200** | ✅ **URL certa achada em 31/10/2026** — o serviço vive em `portalweb`, host que esta tabela não citava. GeneXus, com captcha. Ver seção abaixo |
| RS | `https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic.aspx` | 200 | menciona captcha; **já é caminho próprio** — [CSF RS](../sefaz-rs/certidao-situacao-fiscal.md), no ar desde 19/10 |
| SC | `https://tributario.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx` | 200 | **reCAPTCHA**; redireciona para `sat.sef.sc.gov.br/...` (host final ≠ host da lista) |
| SE | `https://www.sefaz.se.gov.br/SitePages/emissao_certidao_negativa.aspx` | 200 | **reCAPTCHA** |
| SP | `https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND` | redireciona | **SSO `idp.sp.gov.br` → broker gov.br** |
| TO | `https://www.sefaz.to.gov.br/cnd/com.cnd.hecwbcnd01` | 200 | ✅ **URL real achada em 31/10/2026** (a desta tabela era a página institucional). GeneXus, campos `vNUM_CPF`/`vNUM_CNPJ`/`vNUM_INSC` + `vFINALIDADE1`, e **reCAPTCHA** (`GPXRECAPTCHA1_Sitekey` no `GXState`) |

## Matriz atual das 27 UFs

Atualização05/11/2026,15h49 BRT; provas reais e verificações locais discriminadas por órgão.

A tabela de URLs acima preserva o GET de29/10. Esta matriz reúne a prova mais recente e a
próxima lacuna concreta. **Piloto não é oferta aberta**: todos os gates novos continuam
fechados, a abertura será conjunta e não há fallback pago. MG/RS web existentes preservados.
API privada com conta comum não significa admissão pública. Nenhuma capacidade sustentada
ou disponibilidade contínua foi deduzida de poucos originais.
A coluna de autonomia trata a operação contínua sem intervenção: um ato automático isolado
é registrado como prova funcional, sem encerrar esse requisito. Recuperação local e GET real
na origem são identificados separadamente. Disponibilidade refere-se ao caminho próprio.

| UF | Estado comprovado | Emissão autônoma | Recuperação/download | Disponibilidade própria | Pendência concreta para avançar |
|---|---|---|---|---|---|
| AC | Bloqueado após descoberta pelo menu oficial, acesso negado | Não comprovada | Não comprovado | Fechada/abertura conjunta | Obter acesso regular autorizado que alcance o formulário; preservar a evidência de31/10, sem repetir rotas negadas |
| AL | **Aberta 09/12/2026, CNPJ e CPF.** Robô próprio (rpa-cjf:3027), hCaptcha resolvido na nossa aba com o 2Captcha apontando o clique (~US$ 0,006 por rodada). Validação segue o portal: HTTP 200, `success:false` registrado. Provas: CPF do dono A0FD-F261-94FD-465C pelo `RpaClient`; CNPJ da casa pelo provider em produção (o portal devolve a vigente de 03/11) | Emissão autônoma por pedido, até 4 rodadas e 3 sessões, teto mensal US$ 5 no atendente; capacidade sustentada não medida | PDF original da API (`conteudo` base64), conferido pelo provider | Aberta | Modelo positivo e texto de recusa da origem ainda não vistos; 1ª emissão pelo provider levou 4 rodadas (192 s). [Estado atual](../sefaz-al/README.md) |
| AM | Dois alvos negativos; terceiro59142062 porAPIprivada/fila/RPA3021/HTMLoriginal/PDFderivado→arquivos/downloads; equivalência negativa e recuperação local/restart conferidos | Pendente24/7/escala | HTMLoriginal/PDFderivado/API; local | Fechada/abertura conjunta | Outrosdesfechos/CPF/CGF/CNDcompleta, sustentação e capacidade; serial1/lote local20 não é vazão de origem. Abertura conjunta pendente |
| AP | Originais própria/terceiro, API privada e fila serial isolada | Pendente24/7/escala | Originais+API; recuperação pendente | Fechada/abertura conjunta | Ampliar desfechos e recuperação após falha; lote local de20 não prova vazão sustentada da origem |
| BA | API privada comum completa, original e família histórica conferidos | Pendente24/7/escala | Original+API; recuperação pendente | Fechada/abertura conjunta | Terceiro e CPEN/restrição próprios, recuperação/volume; lote local20, sem nova emissão nesta revisão |
| CE | Própria e terceiro202626504739 viaAPI nativa/arquivos/download; HTML original/PDF derivado, identidade/isolamento/replay/recuperação conferidos. Monitor5min separa processo/GET/arquivos+última entrega | Pendente24/7/escala | HTMLoriginal/PDFderivado/API; local | Fechada/abertura conjunta | Outros desfechos semalvo adequado, capacidade sustentada e abertura conjunta; monitor dearquivo não prova emissão nova agora. Lote local20serial e amostras reais não são vazão deorigem |
| DF | Dois originais próprios; API privada→RPA3020→arquivo/download | Pendente24/7/escala | Original+API; recuperação pendente | Fechada/abertura conjunta | Terceiro, contribuinte cadastrado/desfechos e equivalência históricaPDF (acervo encontrado são recibos); serial1, sem capacidade sustentada |
| ES | GET histórico timeout; Chromium04/11 repetiu timeout45s sem resposta, semPOST/custo | Não comprovada | Não comprovado | Fechada/abertura conjunta | Discriminar rede/origem para acesso regular; não é prova de veto ou inviabilidade. SC escolhida pelo formulário acessível |
| GO | API privada comum completa, original e família histórica conferidos | Pendente24/7/escala | Original+API; recuperação pendente | Fechada/abertura conjunta | Terceiro, positiva/restrição e recuperação/volume; lote local20 não homologa concorrência da SEFAZ |
| MA | API privada nativaCapSolver completa, negativa própria vigente | Pendente24/7/escala | Original+API; recuperação/volume pendentes | Fechada/abertura conjunta | Terceiro/desfechos, taxa OCR e recuperação/volume; escopo SEFAZ não deve ganhar dívida ativa/PGE por inferência |
| MG | Caminho web existente ativo; API própria/terceiro e conta comum privada | Web existente; continuidade não ampliada aqui | Original+API privada | Web existente; API conjunta fechada | Disponibilidade/capacidade sustentadas e liberação API conjunta separada; preservar A1/mTLS |
| MS | Nova intenção9900000000001 validada: checkpoint antes doPOST, recuperação realGETImpressao200/16h41→arquivo/API/download; replays locais posteriores discriminados | Pendente24/7/escala | GETreal→API da vigente07/10; antiga indeterminada | Fechada/abertura conjunta | Outros alvos/desfechos/capacidade/custoOCR individual desconhecido; só antiga9800000000001 segue indeterminada. Não repetir recuperação já comprovada |
| MT | API privada comum completa, original conjuntoSEFAZ/PGE | Pendente24/7/escala | Original+API; recuperação pendente | Fechada/abertura conjunta | Terceiro/desfechos, validação pública e recuperação/volume; lote local20, sem repetirPOST após interceptaçãoWAF |
| PA | GET histórico vazio/timeout | Não comprovada | Não comprovado | Fechada/abertura conjunta | Medir acesso regular/Chromium, separar alcance e contrato; não classificar indisponibilidade permanente |
| PB | ATF próprio, dois alvos, fila/RPA3019/API/arquivos | Pendente24/7/escala | Originais+API; recuperação/volume pendentes | Fechada/abertura conjunta | Desfechos e disponibilidade sustentadas; lote local20 e serialização medida não provam throughput comercial |
| PE | Dois alvos/Portal e negativaGPF própria conferidos; equivalência parcial reconferida15:25 | Pendente24/7/escala | Originais negativosDA; equivalência parcial | Fechada/abertura conjunta | Recuperação/nova operação e equivalência ao slug atual por original histórico/contrato verificável; somente negativaDA/inválida licitação. DOM atual sem formulário não prova expiração |
| PI | Portal público SIAT, reCAPTCHA v2 | Vigente recuperada para CNPJ e negativa nova para CPF, pelo provider | PDF original | Aberta em 15/12/2026 | RPA no nó CJF, porta 3032. [Contrato e limites](../sefaz-pi/README.md) |
| PR | Congelado após403; negativa visual sem originalPDF | Não comprovada | Visual semPDForiginal | Fechada/abertura conjunta | Acesso regular autorizado antes de retomar; capturarPDF/identidade e medir recuperação, sem contornar recusa |
| RJ | DescobertaSPA/captcha/WAF | Não comprovada | Não comprovado | Fechada/abertura conjunta | Medir navegação e submit nativos, resultado/PDF e escopo unificado; sem contrato emissor próprio completo |
| RN | 05/11 Chromium direto atingiu limite executor65s semresultado; DNS177.87.97.53 resolvido, conexãoTCP443timeout8s em teste separado | Não comprovada | Não comprovado | Fechada/abertura conjunta | Conectividade regular antes do formulário/contrato; timeout não prova veto/indisponibilidade permanente. Chrome descartável encerrado porPID/perfil conferidos;0POSTemissor/solver/proxy/gasto. Evidências noledger estadual |
| RO | Dois POSTs→302/erro semPDF, pareamento conferido; capturaNetworkExtraInfo preparada/testada localmente | Não comprovada | Não comprovado | Fechada/abertura conjunta | Causa verificável/referência funcional antes de terceiroPOST; instrumentação não explica erro antigo. Provider/API ainda sem original/contrato suficiente |
| RR | Job19/00131E integral preservado, sem nova tarefa/emissão. Guarda explícita de provisionamento do piloto administrativo implementada/testada | Comprovada uma amostra própria com2Captcha; não comprova24/7/escala/taxaOCR | Job19 direto; replay posterior semrede/outro dono recusado. Job17/015134 foi recuperaçãoGET; protocolo9/0170E6 permanece reuso | Fechada/abertura conjunta; piloto não habilitado | URL/token/flag/OCRlocal não provisionados; limite pago1/1 consumido não habilita piloto. Card emhomologação na workingtree, base administrativa ainda fora doHEAD. Terceiro/desfechos/monitor/capacidade/sustentação pendentes |
| RS | Caminho web existente ativo/Altcha; API privada conta comum e original | Web existente; continuidade não ampliada aqui | Original+API privada | Web existente; API conjunta fechada | Sustentação operacional/desfechos e liberação API conjunta separada; não confundir CSF com sessãoCCC |
| SC | Nova260140514072741 pelo job assistido já comprovada; automática local/GridTask integrada, protocolo de imagens dinâmicas corrigido.2GridTask/US$0,012 sem token, zeroPOSTSEF/emissão no novo experimento | Pendente; nenhum token final automático nas amostras novas | Novo original/API assistida+recuperação local; reuso anterior separado | Fechada/abertura conjunta | Completar desafio e validar emissão automática no job com orçamento nominal;2/2tarefas consumidas. Modelo local insuficiente e iframe intermitente sem causa fechada. Terceiro/desfechos/monitor/capacidade pendentes; card emhomologação |
| SE | **Aberta 09/12/2026, CNPJ e CPF.** Robô próprio (rpa-cjf:3028), login A1 da casa, sem captcha. Terceiro provado: CPF do dono 795055/2026 logado com o nosso CNPJ; caminho do sistema: CNPJ da casa 795128/2026 e CPF do dono 795131/2026 | Emissão autônoma por pedido; capacidade sustentada não medida | PDF original do report, conferido pelo provider (identificação, número, datas, autenticação) | Aberta | Modelo positivo, contribuinte com IE e texto de recusa ainda não vistos. Piloto antigo (contêiner à parte) removido. [Estado atual](../sefaz-se/README.md) |
| SP | Captura passiva2305:QRauxiliar generate200/verify401, corpoJSONstatus ausente; novaCPF2315 encerrou semPOST. RelatoQR0039300→CPF0000900 separado das provas | Autonomia/aceitepós-captchaCPF e A1→SSO→SIDEB não comprovados | Provas anteriores preservadas; semnova recuperaçãoautenticada | Fechada/abertura conjunta | ClassificaçãoQR/continuaçãoA1corrigidas; não inferir falha por401deespera. Falta uma confirmaçãoCPF limpa emcontexto novo. Monitor2335 detectarestart/perdacookie, reservauma reentradaoficial najanela/semloop; autenticador nãohomologado.0emissão/solver/gasto/restart, perfisSP/PEpreservados, suporteexcluído. [Estado](../sefaz-sp/README.md) |
| TO | Rota GeneXus/campos/finalidade/reCAPTCHA localizados | Não comprovada | Não comprovado | Fechada/abertura conjunta | Medir emissão nativa e original; reimpressão semcaptcha exige controle prévio e não substitui emissor |

DF/MA agora têm leituras de alcance HTTP no timer passivo5min, estado técnicoDF3020 e
referência datada à última entrega **privada**. Não emitem nem preservam sessão por tráfego.
SP exigiu login15:17 e, após humano/captcha, recuperou formulário/inicialização no servidor
15:48–15:52 por entrada regular, sem emissão. Isso não determinaTTL ou renovação autônoma.
PE continua com ponte/DOM sem prova de autenticação atual no servidor. Falta alarme
externo independente para silêncio do próprio timer. Detalhes e evidências nos ledgers.

RO foi escolhido pelo acesso público funcional e contrato parcial já medido, sem depender
de gov.br ou credenciamento. Nova medição03:54 selecionouCNPJ e confirmou imagemPNG embutida,
`sefin_response` textual obrigatório; osPOSTs bloqueados eram telemetria/chat, não emissão.
O scriptreCAPTCHA carregado não prova que o campo seja token. Essa observação03:54 não
submeteu alvo; duas submissões próprias posteriores15:18/15:21 retornaram erro genérico.
Sem solver pago/documento; não diagnosticar captcha/TTL só pelo302. AM permanece na sequência.

## O que a sondagem muda no plano

🔴 **SP não é portal aberto.** A prioridade de 14/10 era "começar por SP e MS" pelo volume (SP 13 em
30 dias). O `EmitirECND` redireciona para `idp.sp.gov.br` (Keycloak) e de lá para o broker **gov.br**:
robô próprio de SP exige sessão gov.br em navegador, a mesma infraestrutura do MTE/juntas
([sessões logadas](../../plataforma/rpa/sessoes-logadas.md)), não um formulário com captcha. **MS, MT,
CE, SE, AL, PB, BA, RO, AC, AM, GO, DF** são os candidatos com formulário público.

**Captcha é a barreira dominante, não o login:** reCAPTCHA em CE, PB, SC, SE; hCaptcha em AL; página
de captcha dedicada em MT; menção em MS, RJ e RS. Antes de prometer UF nova, decidir o solucionador e
o custo por ato — e comparar com os ~R$ 0,24 da revenda.

**ES, RN e PA** tiveram falhas distintas no egresso direto; a saída residencial disponível
recusou o túnel para `.gov.br`, então a causa final permanece aberta. **AP e MA** responderam
com verificação TLS estrita após completar a cadeia; MA já emitiu. **RR** teve a URL corrigida
para `portalweb.sefaz.rr.gov.br` em 31/10. Detalhes e limites das medições estão abaixo.

## Classificação técnica — HTTP direto × navegador — 29/10/2026

Segunda sondagem do mesmo dia: GET público do HTML de cada portal (e, quando o portal é SPA, do
bundle JS e dos endpoints de captcha), **sem login, sem POST, sem emissão, R$ 0**. Classifica o
*transporte* provável do robô próprio. Nada aqui é homologação: o POST real, o desfecho e o PDF
continuam por medir, e o resultado pode mudar de faixa quando medido.

### A — HTTP puro, sem captcha (robô é cliente HTTP)

| UF | Como | Evidência |
|---|---|---|
| **GO** | ✅ **emitiu de verdade em 30/10** (negativa 77359855, 1,14 s, R$ 0) → [sefaz-go](../sefaz-go/certidao-debitos.md) | `POST certidao.asp` em DOIS passos, e o 1º (confirmação do nome) **não emite**. Grafia exata: `Certidao.Tipo=01`, `Certidao.TipoDocumento`, `Certidao.NumeroDocumentoCPF`/`CNPJ`, `Certidao.Espolio`, `Certidao.ConfirmaNomeContribuinte=Sim`. Sem captcha; cookies do F5 obrigatórios; erro em XML `<nws>`. Código escrito, **gate fechado** |
| **BA** | ✅ **emitiu de verdade em 30/10** (negativa 20265414051, 2,32 s, R$ 0) → [sefaz-ba](../sefaz-ba/certidao-debitos.md) | WebForms: `__EVENTTARGET=ctl00$PHConteudo$btnImprimir` (o submit é `__doPostBack`), `ctl00$PHConteudo$TxtNumCNPJ`/`TxtNumCPF`/`TxtNumInscricaoEstadual` **com máscara**, `__VIEWSTATE`+`__EVENTVALIDATION` ecoados. Sem captcha; PDF do Crystal Reports. Código escrito, **gate fechado** |
| RS | ✅ já no ar como caminho próprio | [CSF RS](../sefaz-rs/certidao-situacao-fiscal.md) |
| TO (só reimpressão) | GeneXus `com.cnd.hecwb02` | `vCNDNUM` + `vCNDVLDA`, sem captcha — valida/reimprime, **não emite** |

### B — HTTP + captcha (transporte HTTP, barreira é o captcha)

| UF | Captcha | Endpoint / campos |
|---|---|---|
| **MS** | ✅ **contrato medido em 30/10** → [sefaz-ms](../sefaz-ms/certidao-debitos.md) | **QUATRO passos** por AJAX, não o form do HTML: `POST /Home/Validar` (grátis, confere captcha e diz se já há certidão válida) → `POST /Home/Emissao` com a chave → `GET /Home/Imprimir`. Campos `tipoIdentificacao`, `numeroIdentificacao` **mascarado**, `CaptchaNumero` (= o TEXTO da imagem). Captcha PNG 140×40 próprio, **OCR comprado** (~R$ 0,015 — não há OCR local). ✅ **Ato de 30/10: negativa em 8,83 s**, certidão 210059/2026; **gate fechado** |
| **MT** | 🟢 **Altcha por prova de trabalho, R$ 0** → [sefaz-mt](../sefaz-mt/certidao-debitos.md) | o navegador roda Turnstile e reCAPTCHA v3, mas o `validate` aceita `provider: altcha` e libera. ✅ **Ato de 31/10: negativa CND 0065617687 em 31,13 s, R$ 0** — a UF mais barata e a mais lenta (a origem é assíncrona e pede 15 s por volta). **Gate fechado** |
| AM | reCAPTCHA v2 checkbox | POST `/gae/.../emitircertidaonegativa`; `nrdocumento`, `cscompleto`, `g-recaptcha-response` |
| SC | reCAPTCHA v2 checkbox, sitekey `6Lc84kQiAAAAAJR5eZ-COz0IM5GNx-g_XbdLoPVa` | WebForms `./solicitacaocnd.aspx`; `...$idnCnd$maskedField` + `identificationTypeField` |
| CE | reCAPTCHA **invisible** (token por score — pior para HTTP) | `tipodevedor`, `codigodevedor` |

#### MT: o Altcha está no servidor, mas NÃO no navegador — medido em 30/10/2026

🔴 **A promessa de "melhor caso" era falsa.** Este doc dizia que MT se resolve em HTTP puro, sem
solver pago, porque `/auth/captcha/api/providers` responde `["cloudflare","altcha","google"]`. O que
manda, porém, é o `init()` de `/auth/captcha/captcha.js`, e nele a lista está **cravada no build**:

```js
async function init() {
    var providers = ["cloudflare","google"];   // altcha ficou FORA
```

O cometário do próprio arquivo diz "ordem e providers definidos via env vars no build" — ou seja, o
`/api/providers` descreve o que o serviço SABE fazer, não o que aquela página FAZ. Na página, o
navegador tenta **Cloudflare Turnstile** e cai para **reCAPTCHA v3** (score), que é a pior faixa.

O que foi medido, tudo por `GET` público (R$ 0, sem POST e sem emissão):

| O que | Resultado |
|---|---|
| `GET /cnd/certidao/servlet/ServletRotdAberto?origem=60` | `200`, 6.086 bytes — **não é o formulário**, é interstitial "Verificação de segurança", título `SEFAZ-MT \| Captcha` |
| `GET /auth/captcha/captcha.js` | `200`, 7.239 bytes; sitekey Turnstile `0x4AAAAAABpF5mikgYMo5Mk-`, sitekey reCAPTCHA v3 `6Lc_LWksAAAAAAaJwwxqgWsTi4sEdAqqFkhsPK9O` |
| `GET /auth/captcha/api/providers` | `200` `["cloudflare","altcha","google"]` — **capacidade, não configuração** |
| `GET /auth/captcha/api/altcha/challenge` | `200`, desafio **assinado** (`SHA-256`, `maxnumber: 100000`, `salt` com `expires`) — o endpoint está vivo |
| Resolver a prova de trabalho | **40 ms, 41.194 iterações**, Python puro de 1 thread. Custo real: zero |
| Cookies da resposta | `f5avraaaaaaaaaaaaaaaa_session_` + `TS01ad043d` → **F5 BIG-IP ASM** na frente |
| Validação | `POST /auth/captcha/validate` com `{token, provider, context}`; `context` é o 1º segmento do path (`cnd`) |

🔴 **O gate também engole o POST do formulário.** O próprio `captcha.js` documenta: quando o
intercept pega um POST, o nginx marca `sfz_captcha_post_origin=1` e **redireciona como GET, perdendo o
body**. Depois de liberar, o POST tem de ser **reenviado**. Qualquer provider nosso para MT precisa
dessa releitura; parar no primeiro POST é concluir "sem resposta" com o gate apenas aberto.

### ✅ O gate de MT abre em HTTP puro, de graça — provado em 30/10/2026

Com OK explícito do Felipe, **um** `POST /auth/captcha/validate` (R$ 0, sem emissão, sem documento
nenhum no corpo), com a prova de trabalho resolvida por nós:

```
POST /auth/captcha/validate      {"token":"<base64 da prova>","provider":"altcha","context":"cnd"}
→ 200  {"valid":true}           em 0,13 s
```

🔴 **O servidor aceita `provider: "altcha"` mesmo não sendo o que o navegador usa.** Depois do
`valid: true`, o mesmo `GET /cnd/certidao/servlet/ServletRotdAberto?origem=60` deixou de devolver o
interstitial e passou a servir **o formulário real** (10.753 bytes). A liberação viaja no cookie
`TS01ad043d` do F5 — não há cookie próprio de captcha.

Ou seja: **MT é a melhor UF com captcha**, R$ 0 por ato, sem navegador e sem solver pago. A prova de
trabalho custa ~100 ms de CPU nossa (41 a 65 mil iterações de SHA-256 nas três amostras).

### O formulário de MT, com a grafia exata

| Campo | Valor medido |
|---|---|
| `action` | `POST /cnd/certidao/servlet/ServletRotdAberto` |
| `origem` | **`76`** no formulário — a URL de entrada usa `60`, o POST usa 76 |
| `indiceModlCertSelecionado` | `19` |
| `tipoDocumento` | `CPF` · `CNPJ` (rádio; CPF vem marcado) |
| `numeroDocumento` | o que o usuário digita, **mascarado** (`maxlength=18`) |
| `numrDoctFinal` | o documento **limpo**, preenchido pelo JS no submit |
| `tipoDoctSele` | **`1`** para CPF, **`2`** para CNPJ |
| `botaoSubmit` | `     OK     ` (com os espaços) |
| `cf-turnstile-response` | hidden — ver abaixo |

⚠️ **O `cf-turnstile-response` do formulário é vestigial.** A página carrega
`challenges.cloudflare.com/turnstile/v0/api.js`, mas **não há sitekey, nem elemento `cf-turnstile`,
nem chamada a `turnstile.render`** — só um `resetTurnstile()` que chama `turnstile.reset()`. O campo
sai **vazio** também num navegador real. Resta confirmar no ato se o servlet exige conteúdo ali.

🟢 MT já aceita **CNPJ alfanumérico**: o `validaForm()` testa `/^[0-9A-Z]+$/` com 14 caracteres.
| RO | reCAPTCHA | POST `certidaonegativaresultado.jsp`; `tipoparametro`, `pcpf`, `sefin_response` |
| SE | Hipótese histórica do wrapperSharePoint/reCAPTCHA, superada pela descoberta04/11 | O emissor está em outro app/iframe, com entrada oficial eSSO medidos; `__REQUESTDIGEST` não é contrato emissor. [Estado atual](../sefaz-se/README.md) |
| TO (emissão) | reCAPTCHA | app real `https://www.sefaz.to.gov.br/cnd/com.cnd.hecwbcnd01` (GeneXus, `GXState`); `vNUM_CNPJ`, `vNUM_CPF`, `vNUM_INSC`. O link do catálogo era a página institucional |
| AC | nenhum captcha na 1ª tela, mas GeneXus com estado serializado (`gxstate`) e wizard por etapas | `app.cndprincipal` com querystring de sessão — HTTP possível, frágil; medir antes de escolher a faixa |

### C — navegador (Chrome) obrigatório

| UF | Motivo |
|---|---|
| **SP** | SSO `idp.sp.gov.br` → broker **gov.br** (`sso.acesso.gov.br`). Sessão gov.br em navegador, como MTE/juntas |
| **PE** | SSO `sso.sefaz.pe.gov.br` → broker **gov.br**. Credencial gov.br já existe na revenda |
| PI | Portal público SIAT com reCAPTCHA v2, solicitação e filtro. [Medições](../sefaz-pi/smokes.md) |
| DF | SPA Angular + **Cloudflare Turnstile** (`challenges.cloudflare.com` no preconnect) |
| AL | SPA Angular + **hCaptcha** (`hcaptcha.com/1/api.js`) |
| RJ | **interstitial anti-bot F5** antes do app ("Your support ID is…", captcha de imagem/áudio) + SPA. Pode ser só o nosso egresso: reconfirmar por proxy BR |
| PB | a URL do catálogo é página Joomla; emissão separada em *cidadão* e *empresa*, aparentemente atrás do login SER/PB. App real é `www4.sefaz.pb.gov.br/atf/seg/SEGf_AcessarFuncao.jsp?cdFuncao=…` (mesmo fornecedor ATF do AP) — falta o código da função de emissão |
| MG | ✅ já no ar como caminho próprio, por A1/mTLS + OAuth ([sefaz-mg](../sefaz-mg/README.md)) |
| PR | 🟡 **emitiu em 31/10/2026** — certidão 40727028-20, 8,5 s, R$ 0,02, **token aceito SEM proxy**. Mas veio **sem o PDF**, e isso segura o gate → [sefaz-pr](../sefaz-pr/README.md) |

### D — não medido

*(vazio: AP e MA saíram em 31/10/2026 — ver abaixo)*

#### AP e MA: a cadeia TLS não era falha do nosso bundle — medido em 31/10/2026

🔴 **O doc dizia "falta o intermediário no nosso bundle". Está errado: falta na RESPOSTA DA
ORIGEM.** Os dois servidores não entregam o emissor da própria folha, e nenhum bundle de cliente
resolve isso por si — quem tem de mandar o intermediário é o servidor.

| UF | O que a origem serve | O que falta |
|---|---|---|
| **AP** | folha `*.sefaz.ap.gov.br` + **5 certificados**, nenhum deles o emissor — um amontoado de CAs GlobalSign que não encadeia | `Soluti V2 GR46 OV TLS CA 2025` |
| **MA** | **só a folha** `*.sefaz.ma.gov.br`, sem intermediário nenhum | `GlobalSign GCC R3 DV TLS CA 2020` |

✅ **Receita que resolve os dois, sem relaxar verificação.** O próprio certificado diz onde buscar o
emissor, no campo AIA (*Authority Information Access*):

```
AP → http://secure.globalsign.com/cacert/solutiv2gr46ovtlsca2025.crt
MA → http://secure.globalsign.com/cacert/gsgccr3dvtlsca2020.crt
```

Os dois vêm em DER; convertidos para PEM e concatenados ao bundle do sistema:

```
www.sefaz.ap.gov.br        http=200  ssl_verify_result=0  0,43 s
sistemas1.sefaz.ma.gov.br  http=200  ssl_verify_result=0  0,17 s
```

🟢 **A verificação segue ESTRITA** (`ssl_verify_result=0`, `VERIFYPEER` ligado). Os dois
intermediários são emitidos por raízes que já estão no bundle (`GlobalSign Root R46` e
`GlobalSign Root CA - R3`) — só faltava o elo do meio. **Não é exceção de confiança, é completar a
cadeia.** Nunca trocar isto por `verify => false`: aí o ganho vira risco.

**Atualização31/10:** a implementação MA já usa `Support\Egresso\CadeiaIncompleta`, mantendo
verificação estrita. A navegação Chromium de AP desta rodada validou TLS sem relaxamento.

**MA, formulário mapeado** (`POST` no mesmo `.jsf`, com `jsessionid` na action):

| Campo | Valor |
|---|---|
| `form1` | `form1` |
| `form1:tipoEmissao` | rádio — **`1`** Inscrição Estadual · **`2`** CPF/CNPJ. ⚠️ trocar dispara AJAX RichFaces (`A4J.AJAX.Submit`) que **troca o campo do documento** |
| `form1:inscricaoEstadual` | `maxlength=9` (IE do MA) |
| `form1:j_id20` | **a resposta do captcha**, `maxlength=4` |
| `form1:captcha` | `<img>` 100×25, RichFaces `rich-paint2D` — **imagem, 4 caracteres** |
| `javax.faces.ViewState` | `j_id1` — estado do JSF, volta intacto |
| `form1:btn` | submit |

🟢 **MA cai na faixa do MS**: captcha de imagem próprio, OCR comprado (~R$ 0,015/ato), sem solver de
terceiro. É a faixa que já sabemos operar.

**AP — conclusão anterior corrigida por Chromium real:** o texto “recursos não suportados”
está em `noframes`. O frame `contents` abriu `DIAf_EmitirCertidaoDebito.do?limparSessao=true`
com HTTP200, visitante, tipos IE/CNPJ/CPF. O formulário POST usa `hidAcao=gerar`,
`rdbTpDocumento`, `edtNrDocumento`, botão Submeter, target`blank`; não há captcha nessa tela.
Contrato, adapter/smoke e limites de emissão em [SEFAZ-AP](../sefaz-ap/README.md).
Timeouts isolados posteriores não provam bloqueio; resposta/documento ainda por medir.

#### ES, RN e PA: três causas diferentes, medidas em 31/10/2026

Tudo do nosso egresso direto (`179.199.144.223`), sem proxy. 🔴 **"Sem resposta ao nosso egresso"
era um diagnóstico só para os três, e está errado em dois deles.**

| UF | TCP 443 | TLS | Corpo | O que isso diz |
|---|---|---|---|---|
| **ES** | ❌ nunca conecta | — | — | **não é veto ao nosso IP**: `www.sefaz.es.gov.br` responde `200` com 384 KB para nós. Só o host da certidão está fechado — `s2-internet` é `201.62.36.7`, sub-rede diferente da do pai (`201.62.44.241/242`) |
| **RN** | ❌ nunca conecta | — | — | a `/24` inteira está fechada: `www.set.rn.gov.br` (`177.87.97.2`) **e** `uvt2` (`177.87.97.53`). Não é host específico, é rede |
| **PA** | ✅ 0,05 s | ✅ 0,15 s, certificado válido | **zero bytes** | aceita a conexão e emudece. Igual em `/`, `/emissao-certidao/` e no `.action`; igual em HTTP/1.0, 1.1 e 2. Tem **dois A records** (`177.74.52.151` e `200.245.188.51`), os dois com o mesmo comportamento, e a disponibilidade deles alterna |

⚠️ **O pai responder não prova que a certidão responderia** — prova só que o veto, se existe, não é
ao nosso endereço inteiro. Em ES e PA a origem escolheu separar aquele host.

### 🔴 A nossa saída residencial NÃO alcança `.gov.br` — medido em 31/10/2026

Isto mudou a conta de várias UFs de uma vez, e só apareceu quando a sonda rodou.

| Destino pelo proxy residencial | Resultado |
|---|---|
| `api.ipify.org` (controle) | `200` — saída `170.239.114.251`, residencial BR |
| `cndt-certidao.tst.jus.br` | `307` — **`.jus.br` passa** (é o que usamos nos 24 TRTs e na CNDT) |
| `www.gov.br` | ❌ `CONNECT tunnel failed, 403` |
| `www.sefaz.mt.gov.br` | ❌ idem |
| `cdwfazenda.paas.pr.gov.br` | ❌ idem |
| `www.sefaz.es.gov.br` | ❌ idem |

🔴 **O veto é do FORNECEDOR, não das origens** — o 403 vem do próprio proxy, antes de qualquer
pacote chegar ao destino. Consequências diretas:

1. **ES, RN e PA continuam sem diagnóstico fechado.** O teste que separaria "veto ao nosso ASN" de
   "origem fora do ar" **não é executável** com este egresso. Fica dependendo de uma saída BR que
   aceite `.gov.br`;
2. **PR não pode usar caminho residencial**, e a premissa que o exigia era extrapolação: a
   reprovação de token de datacenter foi medida no Projudi do **TJPR**, que é `.jus.br`. O provider
   passou a resolver o token **sem proxy**, e o primeiro ato é que dirá se a origem aceita.

⚠️ **Antes de desenhar qualquer UF em cima da saída residencial, confira o domínio.** `.jus.br`
funciona; `.gov.br` não.

🔴 **Falta UM teste para fechar os três, e ele não foi feito.** Repetir os três pela **saída
residencial brasileira** (`RPA_PROXY_RESIDENCIAL_*`, `ativo=true`, a mesma que destravou os 24 TRTs
e a CNDT) separa "veto ao ASN de datacenter" de "origem fora do ar". É GET, sem ato, alguns KB.
Sem esse teste, **não se declara nenhuma das três como portal inacessível** — seria veredito sem
prova, e o padrão da CNDT mostra que o veto por ASN é comum: lá o host responde a IP alemão e dá
5/5 timeouts ao nosso datacenter.

⚠️ **Não confundir os dois proxies.** O **Oracle BR** (`RPA_PROXY_*`, `147.15.13.82:44311`) está
`ativo=false` **e morto** — não aceita conexão nem para destino conhecido (medido em 31/10/2026).
Quem funciona é o **residencial IPRoyal** (`RPA_PROXY_RESIDENCIAL_*`), montado por
`App\Support\ProxyResidencial::url()`.

#### RR: o captcha não tem nada para resolver, e por isso não implementamos

🔴 **Decisão de 31/10/2026: RR fica fora do caminho próprio, e o motivo é técnico, não de custo.**

O controle de captcha da página (`CAPTCHA2`, do GeneXus) é servido por
`/cnd/static/Captcha/{jcap.js, md5.js, CaptchaRender.js}`, e o `CaptchaRender.js` mostra que a
verificação acontece **inteira no navegador**: a página escolhe uma das imagens de um conjunto
fixo, embute o MD5 da resposta esperada no próprio HTML e compara ali mesmo com o que o usuário
digitou. O resultado viaja no estado do formulário (`CAPTCHA2_Validationresult`, no `GXState`).

⚠️ **Não existe, portanto, desafio do servidor para nós resolvermos.** Comprar OCR não ajuda: a
origem não pergunta nada: ela confia no que o cliente diz sobre si mesmo. Qualquer cliente nosso
não estaria *resolvendo* o captcha, e sim **afirmando que passou** — e isso é contornar a
verificação, não cumpri-la. Diferente de MS, MA e MT, onde há algo real a fazer (ler a imagem que a
origem serve, ou gastar CPU numa prova de trabalho que ela assina).

✅ **O que fazer com RR:** segue pela InfoSimples (~R$ 0,24). Se a UF passar a ter volume, o caminho
é **pedir acesso à SEFAZ-RR** — API, credencial ou convênio. O mapeamento abaixo fica registrado
porque é trabalho feito e vale para essa conversa.

#### RR: a URL estava errada, e o serviço existe — medido em 31/10/2026

🔴 **O `404` não era URL inválida da origem: era host errado no nosso doc.** O serviço não vive em
`www.sefaz.rr.gov.br`; está em **`portalweb.sefaz.rr.gov.br`**, e foi achado no `script.js` do
portal (GET público, R$ 0).

```
emitir  → /cnd/servlet/wp_siate_emitircndcentralservicopublica        200, 14.422 B, 0,37 s
validar → /cnd/servlet/wp_siate_acessocentralservicovalidacndpublica
```

É **GeneXus**, como MT (`servlet/wp_…`). Título: "Realiza Emissão da CND do Contribuinte Central
Serviço Pública". Campos medidos por GET:

| Campo | Valor |
|---|---|
| `vDMNTIPODOCUMENTOCONTRIBUINTE` | rádio — **`1`** Inscrição Estadual · **`2`** CPF · **`3`** CNPJ (o `1` vem marcado) |
| `vCONTRIBUINTEDOCUMENTO` | documento mascarado (`maxlength=18`; a máscara inicial é de IE, `99.999999-9`) |
| `vRAZAOSOCIAL` | 60 caracteres |
| Botão | não é submit: é evento GeneXus `E'CONFIRMAR'.` |
| `GXState` · `GX_AJAX_KEY` · `AJAX_SECURITY_TOKEN` | ocultos de estado — **voltam intactos**, como a assinatura do desafio em MT |

⚠️ **O captcha é o que barra RR**, e não por custo — ver a seção acima. Os campos ficam
registrados para a conversa com o órgão, não para implementar por fora.
AP usa o mesmo `SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060` do fornecedor ATF que serve PB.

#### PR: a API é ótima, o captcha é o pior — medido em 31/10/2026

🔴 **Este doc dizia "sem captcha visível" e tratava PR como candidato fácil. É falso.** O shell SPA
não mostra captcha porque o reCAPTCHA é **invisível**: o bundle registra
`VueReCaptcha` com `useEnterprise: true` e a view chama
`executeRecaptcha('CDWPORTAL_automatica')`. É **reCAPTCHA Enterprise v3, por score** — a mesma
faixa do CE, que este doc já marcava como "pior para HTTP", e ainda na variante Enterprise, que os
solucionadores cobram mais caro.

Sitekey público: `6LefsvgrAAAAANMWBz5JPyq5K2Z9KyOR6lDKSR_8` · ação: `CDWPORTAL_automatica`.

Tudo abaixo saiu de **GET público em bundle JS**, sem um POST sequer, R$ 0.

**A API, por outro lado, é a melhor que vimos em UF nenhuma.** Base `/cdwportal`, JSON de ponta a
ponta, envelope com `ack`:

```
GET /cdwportal/project/v1/version → 200 {"ack":true,"cdwportal":"1.0.24","cdwapi":"1.0.18"}
```

| Operação | Chamada | Observação |
|---|---|---|
| Emitir (público) | `POST /cdwportal/certidao/v1/certidaoAutomatica` | corpo `{cpf, cnpj, tokenRequisicao, novaCertidao}`; **header `authorization: <token do reCAPTCHA>`** |
| Emitir (logado) | `…/certidaoAutomaticaAuth` | mesmo corpo, sem o header; exige sessão (`usuarios/v1/login`, com `autenticador`) |
| Positiva | `GET …/certidao/v1/certidaoPositivaAutomatica/{id}` | 🟢 desfecho positivo tem **endpoint próprio** |
| PDF | `GET …/certidao/v1/certidaoExportar/{id}/arquivo` | o documento |
| Pendências | `POST /cdwportal/pendencia/v1/consultarPendencia` | corpo `{cpf, cnpj, tokenRequisicao}` — é a LISTA de débitos |
| Exceção | `…/certidao/v1/excecaoConsultar` | provável caminho do desfecho restritivo; por confirmar |

🔴 **PR é assíncrono, e por WebSocket**: a resposta traz `tokenRequisicao` e o front abre
`socket.io` em `/cdwportal/socket.io`, esperando a requisição virar `status: 'finalizado'`. Para nós
isso é **polling** no mesmo `tokenRequisicao`, não WebSocket — o campo existe no corpo de entrada
justamente para consultar de novo.

🟢 **Dedup explícito, e melhor que o de MS e MT:** `novaCertidao` é booleano no corpo, e quando já
há certidão vigente a resposta devolve `listaCertidao`. Nada de tela intermediária para interpretar.

⚠️ **Limite de taxa declarado:** `429` com header `x-ratelimit-reset` em segundos — o front respeita
e nós também devemos. É a origem dizendo a cadência em vez de nos deixar adivinhar, ao contrário de MT.

## As 27 UFs por BLOQUEADOR — levantamento de 31/10/2026

Classificação por **o que impede**, não por tecnologia. É o que decide o que dá para fazer sozinho.

| Bloqueador | UFs | Situação |
|---|---|---|
| ✅ **Negativa com PDF medida** | **GO, BA, MS, MT, MA** + RS e MG (anteriores) | MG/RS ativos; os outros cinco com gate fechado |
| 🟠 **Descoberta bloqueada, causa desconhecida** | **AC** | Menu GeneXus medido, mas assistente termina em acesso negado/404. Estado antigo de quatro passos não reproduzido; contrato de emissão desconhecido. Retomar por acesso regular/orientação do órgão |
| 🔴 **reCAPTCHA de terceiro** | **AM, CE, DF, PB, RO, SC, SE, TO** | Contrato, custo e desfechos próprios ainda por medir; a recusa do PR não decide essas UFs |
| ⛔ **PR** | **PR** | Provider/gate fechado; negativa sem PDF, terceiro ato recusado com HTTP 403 por automação; frente congelada no [ledger](../sefaz-pr/smokes.md) |
| 🔴 **hCaptcha** | **AL** | mesma família do anterior |
| 🔴 **Captcha verificado no navegador** | **RR** | não há desafio do servidor; fica fora por decisão |
| 🔴 **Sessão gov.br em navegador** | **SP, PE** | SSO (`idp.sp.gov.br`, `sso.sefaz.pe.gov.br`) → broker gov.br. É frente de RPA, não de HTTP |
| 🟡 **PDF negativo homologado; implantação/desfechos pendentes** | **AP** | Visitante DIA_060, segundo ato autorizado com PDF original; sem captcha/solver nessa amostra. Provider/integração/testes escritos, gate fechado/baseURL vazia |
| 🔴 **Egresso: origem não responde ao nosso IP** | **ES, RN, PA** | e a saída residencial **não alcança `.gov.br`**, então nem dá para testar |
| ✅ **Emissão pública medida** | **PI** | PDF original para CNPJ e CPF. Aberta em 15/12/2026. [Contrato](../sefaz-pi/README.md) |
| 🔴 **Bloqueio por reputação de IP, declarado pela origem** | **RJ** | o portal devolve página de bloqueio dizendo que *"o serviço de segurança da informação bloqueia acessos provenientes desses endereços IP"* — e cita **faixas residenciais de banda larga** entre as bloqueadas. Nem datacenter nem a saída residencial passam: é conversa com o órgão |

### O que isso diz da meta de substituir a InfoSimples

Captcha em AM, AL, CE, PB, PR, RO, SC, SE e TO é requisito observado, **não conclusão de
inviabilidade**. Medir contrato, solução permitida e custo por ato em cada origem; não gastar em
descoberta sem autorização. O comportamento do PR não é prova sobre essas outras UFs.

ES/RN/PA têm falhas de transporte distintas e diagnóstico final aberto. SP/PE têm dependência
concreta de login humano no Chrome existente nesta rodada; SP também exige janela útil.

DF tem pistas de captcha/endpoints no bundle, ainda sem emissão própria medida; RJ exibiu
recusa de acesso com mensagem de reputação. AC tem navegação bloqueada e causa desconhecida.
Nenhum desses fatos autoriza declarar um teto geral para o caminho próprio.

🔴 **E o PR mostrou o outro lado da faixa do reCAPTCHA, em 31/10/2026:** os dois primeiros atos
passaram a R$ 0,02 cada, e o **terceiro voltou `403` com a origem dizendo que detectou consultas
automatizadas**. A conta de custo fecha; a porta não fica aberta. Planejar a substituição da revenda
em cima dessa faixa é construir onde a origem pode fechar — e neste caso já fechou.

**Frente atual: AP→SP→PE**, com AC bloqueado após descoberta e PR congelado sem PDF.
A [spec](caminho-proprio.md#frente-atual--api-e-recuperação-das-sessões) conserva pendências e condições
de retomada por UF. A migração continua nas frentes independentes quando uma delas bloqueia.

### Leitura

- **Começar por GO e BA**: HTTP puro, sem captcha, sem login.
- **Depois MS**, HTTP com captcha que resolvemos sozinhos por OCR comprado — e com volume (5 em 30
  dias). ✅ **MS emitiu em 30/10.**
- **MT é a melhor faixa de todas, confirmada por ato**: o Altcha por prova de trabalho não é o que o
  navegador usa, mas o servidor aceita — custo por ato **R$ 0**, só ~100 ms de CPU. ✅ **MT emitiu em
  31/10.** Em troca é a mais lenta (31 s), porque a origem enfileira o pedido.
- 🔴 **Lição de método que MT deixou, e que vale para toda UF nova:** o que destravou o gate foi
  **parar de fingir ser Chrome**. O F5 recusava o User-Agent falso e atendia o `curl` honesto do
  mesmo contêiner. Cliente HTTP novo nasce se identificando; se a origem recusar quem se identifica,
  isso é a origem dizendo não, e a decisão sobe para o Felipe — variar cabeçalho até o WAF aceitar é
  contorno de verificação de bot.
- **SP, o maior volume, é o mais caro**: depende de sessão gov.br, não de captcha.
- reCAPTCHA de terceiro (AM, SC, CE, RO, SE, TO) só compensa comparado aos ~R$ 0,24 da revenda; medir
  custo do solver por ato antes de prometer UF dessa faixa.

## Pendências

- [x] Mapear por GET o contrato de **GO** e **BA** e escrever fonte, provider, resolver, gate fechado e testes (30/10/2026).
- [x] **GO: 1º ato autorizado em 30/10** — certidão negativa 77359855, PDF lido, 1,14 s, R$ 0 ([ledger](../sefaz-go/smokes.md)). Falta decidir a abertura do gate, e medir Positiva e restritivo.
- [x] **BA: 1º ato autorizado em 30/10** — certidão negativa 20265414051, 3 passos (o postback não entrega o PDF), 2,32 s, R$ 0 ([ledger](../sefaz-ba/smokes.md)).
- [ ] Medir os desfechos **Positiva** e **restritivo** em GO e BA — é o que falta para os gates, que serão virados de uma vez, para todas as UFs.
- [x] **MS: 1º ato autorizado em 30/10** — negativa 210059/2026, 8,83 s, R$ 0 de certidão e R$ 0,0150 de OCR ([ledger](../sefaz-ms/smokes.md)). O ato corrigiu os TRÊS rótulos de PDF que eu havia suposto. Falta a emissão NOVA (`chave`), hoje não exercitada.
- [x] **MT mapeado por GET em 30/10** — e o mapeamento **desmentiu este doc**: o navegador usa Turnstile e reCAPTCHA v3, não o Altcha.
- [x] ✅ **MT: o gate abre de graça em HTTP puro** — `validate` com `provider: altcha` respondeu `{"valid":true}` e liberou o formulário real (30/10, com OK do Felipe, R$ 0, sem emissão).
- [x] **MT: fonte, provider, ramo do resolver, gate fechado e 27 testes** → [sefaz-mt](../sefaz-mt/README.md).
- [x] ✅ **MT: ato concluído em 31/10** — CND 0065617687, NEGATIVA, solicitação 450212, 31,13 s, R$ 0 ([ledger](../sefaz-mt/smokes.md)). As falhas de 30/10 **não eram limite de taxa**: era o nosso User-Agent falso. O ato revelou que MT é **assíncrono** (requerimento + `meta refresh` de 15 s), que o navegador **não manda** `botaoSubmit`, que há **dedup** de certidão vigente e que `origem` é despachante de etapa (60/76/62/57).
- [ ] **MT: medir Positiva e restritivo**; o restritivo segue hipótese. E mais amostras de tempo — 1 ato não é média, e a espera depende da fila da origem.
- [x] ✅ **Índice de origens corrigido em 31/10/2026**: `docs/provedores/origens.md` passou a listar **sefaz-go, sefaz-ba, sefaz-ms, sefaz-mt e sefaz-ma**, cada um com o `catalogo-operacional.md` que o índice exige. Os cinco estavam fora desde que nasceram, mesmo já tendo contrato medido e certidão emitida.
- [x] ✅ **PR mapeado em 31/10/2026, só por GET público (R$ 0)** — e o mapeamento **desmentiu este doc**: não é "sem captcha", é reCAPTCHA **Enterprise v3 por score**. A API é a melhor de todas as UFs (JSON, dedup por booleano, endpoint próprio para Positiva, `429` com `x-ratelimit-reset`), o captcha é o pior. Ver a seção de PR acima.
- [x] ✅ **PR: faixa de custo decidida e código escrito (31/10/2026).** O preço do solver saiu dos NOSSOS custos de reCAPTCHA em produção — **R$ 0,015 a 0,04 por token** (`custo_recaptcha`; R$ 0,04 no TJBA), contra ~R$ 0,24 da revenda: fecha com folga, e cabe na regra do Felipe de pagar solucionador quando o ato sai mais barato. Provider, fonte, ramo do resolver, gate fechado e 20 testes → [sefaz-pr](../sefaz-pr/README.md).
- [x] **PR: premissa de saída residencial descartada no ato de 31/10.** Era extrapolação do Projudi do TJPR; o token foi aceito sem proxy. `CapSolver::resolverRecaptchaV3Enterprise` existe, mas o terceiro ato recebeu 403 por automação; ver [ledger](../sefaz-pr/smokes.md).
- [x] 🟡 **PR emitiu em 31/10/2026** (ato executado pelo Felipe): certidão 40727028-20, NEGATIVA, 8,5 s, R$ 0,0200. 🟢 **O token foi aceito SEM proxy, de primeira** — a exigência de saída residencial era extrapolação minha do Projudi do TJPR (`.jus.br`) e caiu.
- [ ] ⛔ **PR congelado:** datas resolvidas no segundo ato; PDF ausente e terceiro ato recusado com HTTP 403 por automação. Não há próximo ato planejado. Gate fechado; ver [ledger](../sefaz-pr/smokes.md).
- [ ] Achar o `cdFuncao` de emissão de **PB** no app ATF (`www4`), e checar se exige login SER.
- [x] ✅ **ES, RN e PA diagnosticados por camada em 31/10/2026** (TCP, TLS, corpo, domínio-pai, múltiplos A records) — três causas diferentes, ver seção acima. O diagnóstico anterior, "sem resposta ao nosso egresso", estava errado em ES e PA.
- [x] **A sonda rodou em 31/10/2026 e o teste se mostrou IMPOSSÍVEL com o egresso atual**: a saída residencial recusa tunelar `.gov.br` (`CONNECT 403`), então ES, RN e PA não podem ser alcançados por ela. Ver a seção acima.
- [ ] 🔴 **ES, RN e PA dependem de egresso novo** — uma saída BR que aceite `.gov.br`. Sem isso não se declara nenhuma delas inacessível: seria veredito sem prova.
- [ ] **Oracle BR (`RPA_PROXY_*`) está morto** — `147.15.13.82:44311` não aceita conexão, e está `ativo=false`. Decidir entre remover a configuração ou reprovisionar; hoje ela só engana quem a ligar.
- [x] ✅ **Cadeia TLS de AP e MA resolvida em 31/10/2026, sem relaxar verificação** — os intermediários vêm do AIA do próprio certificado, e os dois hosts passaram a responder `200` com verificação estrita. O doc culpava o nosso bundle; a falha é da origem, que não serve o emissor da própria folha.
- [x] ✅ **MA: formulário mapeado** — JSF/RichFaces, captcha de **imagem de 4 caracteres**, faixa do MS (OCR ~R$ 0,015). Ver seção acima.
- [x] ✅ **MA: fonte, provider, ramo do resolver, gate fechado e 18 testes** escritos em 31/10 → [sefaz-ma](../sefaz-ma/README.md). A peça de cadeia TLS (`Support\Egresso\CadeiaIncompleta`) nasceu aqui, com o elo do AP já dentro.
- [x] ✅ **MA emitiu em 31/10** — certidão 269601/26, NEGATIVA, 9,25 s, R$ 0,0150 ([ledger](../sefaz-ma/smokes.md)). **As duas hipóteses caíram:** o fluxo tem **três passos A4J** (selecionar tipo → pedir certidão → buscar documento), o campo do documento **troca de nome** (`inscricaoEstadual` 9 → `cpfCnpj` 14), a resposta do A4J é **parcial** (sem `<form>`), e quem diz se há documento é o `oncomplete` que o servidor renderiza. 26 testes.
- [ ] **MA: medir a confiabilidade do OCR com volume** — 1 acerto de primeira não é uma taxa.
- [x] **AP: endpoint/formulário medidos em Chromium real** — frame visitante DIA_060, action`DIAf_EmitirCertidaoDebito.do`; mensagem antiga era`noframes`, não recusa. [Contrato/adapter/ato](../sefaz-ap/README.md).
- [x] **AP:** PDF original negativo obtido no segundo ato especificamente autorizado;6.784bytes, controle88DD.278F.93F5.25A6, R$0. [Ledger](../sefaz-ap/smokes.md).
- [ ] **AP:** implantar rota RPA e medir demais desfechos/tempo/volume; provider/fonte/resolvers/testes escritos com gate fechado. Sem retry automático nem abertura isolada.
- [ ] **SP→PE:** login humano/2FA/consentimento no perfil gov.br preservado; SP na janela útil06h–21h BRT. Medir formulários e obter autorização específica antes de emitir.
- [x] **Cadeia de CA implementada com MA:** `Support\Egresso\CadeiaIncompleta` completa o elo ausente mantendo verificação estrita. AP ainda precisa de contrato próprio.
- [x] ✅ **URL de RR encontrada em 31/10/2026**: `portalweb.sefaz.rr.gov.br/cnd/servlet/wp_siate_emitircndcentralservicopublica`, GeneXus, campos mapeados por GET — ver seção acima.
- [x] **RR: captcha caracterizado em 31/10/2026, e a conclusão é NÃO IMPLEMENTAR.** Ver abaixo.
- [ ] **RR: retomar no host público corrigido em31/10**, `portalweb.sefaz.rr.gov.br`, GeneXus/captcha; medir contrato e desafio nativos antes de concluir necessidade de credencial. A antiga inferência de ausência de desafio público foi superada.
- [x] **AP: hipótese de recusa por identidade descartada.** O HTML contém `noframes`; Chrome real abriu o frame visitante e emitiu no ato autorizado. Transportes diferentes não provam veto de identidade no servidor. Gate comercial permanece fechado.
- [ ] Revisar a priorização: SP depende de sessão gov.br, não de captcha.

## Log

- 2026-10-30 — **MT mapeado por GET, e o mapeamento derrubou a aposta deste doc.** O Altcha — prova de
  trabalho, resolvível por nós de graça, o que fazia de MT "o melhor caso das UFs com captcha" —
  **não está na lista que o navegador executa**: o `init()` do `captcha.js` tem
  `["cloudflare","google"]` cravado no build, enquanto `/auth/captcha/api/providers` responde com os
  três. Lição para as próximas UFs: **endpoint de capacidade não é configuração** — quem manda é o
  código que roda na página. Dois achados de bônus: a entrada da CND é um interstitial de WAF (F5
  BIG-IP) na frente do site inteiro, e o gate **perde o body do POST** do formulário, exigindo reenvio
  (`sfz_captcha_post_origin`). ✅ **E o Altcha foi aceito**: com OK do Felipe, um POST em
  `/auth/captcha/validate` com a prova resolvida por nós respondeu `{"valid":true}` em 0,13 s e
  liberou o formulário real — R$ 0, sem emissão e sem documento no corpo. **MT é a melhor UF com
  captcha**: o navegador paga Turnstile, nós pagamos ~100 ms de CPU. O formulário ficou mapeado com
  grafia exata, e o `cf-turnstile-response` dele é vestigial (nenhum sitekey, nenhum `render`).
- 2026-10-30 — **MS emitiu de verdade**: negativa 210059/2026 no nosso CNPJ, 8,83 s, R$ 0,0150 de OCR
  (1 tentativa de captcha). Dois achados do ato: nenhum dos três rótulos de PDF da família existe em
  MS (número no próprio título sob `NÚM:`, emissão em "às HH:MM:SS horas do dia DD/MM/AAAA" e prazo
  de validade **por extenso**), e a reemissão devolveu a certidão vigente **com a data original**, de
  23 dias antes — o dedup da origem funcionando, com a consequência de entregar documento com data
  antiga a quem exige emissão recente. Tempo em `consultas.tempos_fontes`, gate segue fechado.
- 2026-10-30 — **MS mapeado inteiro sem gastar**: o fluxo real não é o `form action` do HTML e sim quatro
  passos por AJAX, e o `Validar` separa captcha de emissão. Dois achados que mudam decisão: a origem
  faz DEDUP sozinha (`possuiCertidao` + `chavep` reemitem a certidão vigente em vez de gerar outra) e
  o captcha **não** tem OCR local — a spec dizia que sim, mas não há tesseract na imagem, então é OCR
  comprado (~R$ 0,015/ato, ainda ~16× mais barato que a revenda). Código com gate fechado.
- 2026-10-30 — **BA emitiu de verdade**: certidão negativa 20265414051 no nosso CNPJ, 2,32 s, R$ 0.
  Dois achados que o GET não mostrava: o postback **não** entrega o documento (manda abrir
  `../../Relatorios/Relatorio.aspx`, e é esse GET que devolve o PDF) e o PDF do Crystal Reports não é
  legível pelo leitor nativo de PDF — virou `TextoPdf::melhorEsforco()`, com fallback no poppler.
- 2026-10-30 — **GO emitiu de verdade**: 1º ato autorizado no nosso CNPJ, certidão negativa 77359855,
  1,14 s, R$ 0, PDF arquivado e parser conferido contra o documento. Achado: o passo de confirmação de
  nome NÃO é obrigatório — com documento sem nome cadastrado em GO o portal emite no primeiro POST.
  O gate continua fechado até a decisão de abertura. BA segue sem ato.
- 2026-10-30 — GO e BA saíram da classificação para contrato medido, ainda por GET público (R$ 0, sem
  POST, sem emissão), cada uma com diretório próprio de órgão. Dois achados que mudam o plano: em **GO**
  a emissão tem DOIS passos e o primeiro só confirma o nome — foi o que permitiu medir o contrato inteiro
  de graça, e o portal devolve nome de contribuinte para qualquer documento, sem captcha e sem conferir
  dígito verificador; em **BA** o documento vai MASCARADO e o submit é `__doPostBack`, não botão. As duas
  classes estão no código com o gate FECHADO. Nenhuma certidão emitida, nenhum preço ou cota alterado.
- 2026-10-29 — Segunda sondagem do mesmo dia: HTML, bundles de SPA e endpoints de captcha lidos por GET
  público (R$ 0, sem login, sem POST, sem emissão), gerando a classificação HTTP × navegador. Achados: MT expõe
  `altcha` entre os provedores de captcha (prova de trabalho, resolvível sem navegador); MS usa captcha de imagem
  próprio em `/pndfis/Captcha/Show`; GO e BA não têm captcha; DF usa Turnstile; RJ tem interstitial F5; o link de
  TO do catálogo era a página institucional, e o app real é `com.cnd.hecwbcnd01`. Nenhum contrato ou gate alterado.
- 2026-10-29 — 27 URLs de portal coletadas pelo operador nas páginas públicas da InfoSimples e
  registradas aqui; sondagem por GET público (R$ 0, sem login, sem emissão). Nenhum contrato, gate,
  preço ou disponibilidade alterado. Achado que corrige a priorização de 14/10: SP exige gov.br.

## Atualização02/11,22h — mediçãoChromium e sequência

GO/BA/MS/MT/MA naAPI emmanutenção;GO/BA/MT/MA comoriginais desta rodada,MSsemPDFe
diagnósticopendente,semretentar. MonitorSP/PEpassivo5min,patchsondaSPprontoparamanutenção.
Novosgatesfechados e pendências preservadas na[spec](caminho-proprio.md).

[DF](../sefaz-df/README.md):shellseminputs carregou13controles noChrome/Turnstile;
mensagem deindisponibilidade comPOSTsauxiliares bloqueadosnão provaqueda.
[RO](../sefaz-ro/README.md):POSTresultado,`tipoParametro`1IE/3CNPJ/2CPF,`pCpf`,
`sefin_response`obrigatório eimagem;scriptreCAPTCHAcarregadonãodefine ocontrato docampo.
[AM](../sefaz-am/README.md):HTTPSfuncionou,formNãoContribuinte comCNDcompleta,
iframecaptcha eCAS;CASauxiliarnãoprovaloginobrigatório. ZeroPOST/alvo/emissão na
descoberta,totalgastoR$0. Não herdarcontratoAP/PBou inferirinviabilidade.
