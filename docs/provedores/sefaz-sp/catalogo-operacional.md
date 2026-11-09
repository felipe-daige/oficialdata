---
status: em-andamento
atualizado: 2026-11-06
owner: OficialData
tags: [provedor, catalogo, sefaz-sp]
---

# SEFAZ-SP — catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

09/11,20h42 — **corrida pelo ISP: cadeia inteira andou, F5 Shape barrou ANTES do certificado.**
Egresso conferido (`200.234.132.153`, ML Telecom), `post_certificado: 0`, R$ 0. O `200` final do
`sso.acesso.gov.br/login` eram 7.306 B de desafio JS (`bobcmn`/`TSPD`/`ie9rgb4`, sem `<form>`), daí
`ENTRADA_CERTIFICADO_SP_AUSENTE`. **Score do hCaptcha segue sem resposta.** Duas crenças caem: o F5
NÃO se resolve com espaçamento (3 dias de silêncio e desafiou; o que mudou foi o egresso), e o login
por certificado NÃO é fechado por captcha — o Felipe logou do notebook com certificado e nenhum
captcha apareceu, então o token é emitido em silêncio pelo navegador real. Direção nova: apresentar
o A1 pelo PRÓPRIO Chrome (`pk12util` + `AutoSelectCertificateForUrls` + `comChromeHonesto`, peças
todas conferidas no nó). [Estado](README.md) · [Ledger](smokes.md).

06/11,22h — **A1 agora sai por egresso DECLARADO** (`RPA_SP_PROXY`: direto/isp/residencial/mobile).
Peça nova `src/sefaz-sp/tunel-proxy.mjs`: `CONNECT` autenticado, soquete cru, TLS com o A1 por cima —
proxy nunca vê a chave. Configuração errada levanta erro e controle neutro pelo mesmo túnel aborta
com `ABORTADO_EGRESSO_NAO_CONFERE` antes de tocar a origem. Medido de dentro do nó: ISP BR confere
(`200.234.132.153`, ML Telecom), handshake em `certificado.sso.acesso.gov.br` fecha, GETs do SIDEB e
do gov.br `200`. Os quatro hosts da cadeia **não negociam ALPN** (openssl confirma), então o POST do
certificado vai por HTTP/1.1 — é esse o caminho tunelado. 140 testes verdes. Corrida de 09/11 na
janela responde só o score do hCaptcha; comando e pré-requisitos no [Estado](README.md).

06/11,18h — **o teto de 1 h é do protocolo**: `idp.sp.gov.br/.../auth?max_age=3600` (lido no tráfego
de 17h32) e `wfresh=0` nas pernas WS-Fed. A série do mantenedor confirma: 839 rodadas de 5 min desde
03/11, só **13 ativas (51min14s)**, recusa às 23:22:07Z e 826 rodadas pausadas sem rede — **GET de
manutenção NÃO renova**. Autonomia por sessão humana custaria ~15 logins por QR/dia na janela de 15 h.
Sem humano, sobra a revenda. `manter.mjs` corrigido: `tentado_em`/`observado_em`/`sem_observacao_desde`
separados (antes o eco de pausa fingia observação nova e inflou o ledger em 826 linhas).
[Estado](README.md).

06/11,17h32 — **login de máquina no gov.br FECHADO**: o POST do certificado saiu por mTLS
(`certificado.sso.acesso.gov.br`), devolveu `302` sem `set-cookie` de sessão e o retorno veio `400`
com `FERL0010000` (“Não foi possível validar o hCaptcha”) + `ERL0033600`. A página do
`login-certificate` é a MESMA do CPF, com `sitekey`: a validação é no servidor. Corrige a leitura de
16h25. R$ 0, zero emissão, zero solver, um POST sem repetição. Autonomia por A1 não existe; dentro da
janela sobra sessão humana mantida viva (TTL/keep-alive/canário não medidos) ou a revenda, que já é
sem humano. [Estado](README.md) · [Ledger](smokes.md).

06/11,17h15 — FRENTE ENCERRADA por ROI. Revenda homologada para SP (`200`, negativa, R$ 0,28,
~33 s, sem 606/620). Robô próprio PARADO: CND estadual das 27 UFs custa **R$ 12,41/30 dias** (1,3%
do gasto de provedor), contra passivo permanente de sessão/2FA/WAF. Reabrir só acima de ~R$ 300/mês.
Ganho guardado: **login por certificado do gov.br não tem captcha**, mais quatro defeitos nossos
corrigidos (teto de cookie RFC, `Domain` repetido, identidade de navegador, A1 legado em memória),
126 testes Node. 24/7 é impossível na origem (dias úteis 06h–21h). Resposta da origem ao POST do
certificado segue **sem medição**. Gate fechado. [Estado](README.md) · [Ledger](smokes.md).

06/11,06h04 — MEDIDO na janela: revenda SP com a NOSSA credencial devolveu `200`, certidão
negativa `69D7A3EF3FB6C`, `billable`, **R$ 0,28** (não 0,24) em **32,85 s**, sem `606`/`620` — SP
homologada no caminho pago. Cadeia A1 em HTTP puro parou em **431** no `idp.sp.gov.br` (Cookie de
6.036 B com `KC_RESTART` de 5.888 B + URL de 3.422 B em HTTP/1.1), 0 POST de certificado: é teto de
cabeçalho nosso, e o captcha no login por certificado segue **não medido**. Sessão própria quente
faz a mesma certidão em 2,6 s, ~12× mais rápido que a revenda — autenticar por pedido é
contingência, não arquitetura-alvo. Gate próprio fechado. [Estado](README.md) · [Ledger](smokes.md).

06/11,00h30 — ERL0000900 identificado como **captcha inválido** no gov.br (relato público, casa com
o par pass:true→400 de 17h48); solver de hCaptcha descartado por prior art do `cadastro_pf`. Página
pública da revenda mostra `login_cpf`/`login_senha` ou `pkcs12_cert`/`pkcs12_pass` em
`sefaz/sp/certidao-debitos`: a credencial é do SOLICITANTE. SP entrou em
`consultas.cnd_estadual.ufs_govbr` (env + default), config:cache nos 6 contêineres e queue:restart
conferido; 14 testes verdes. Exigência em SP ainda **não medida** — smoke pago na janela 06h05 com
CNPJ próprio. Gate próprio segue fechado. [Estado](README.md).

05/11,23h25 — captura passiva executada; doisPOSTsQR auxiliares encerraram contador incorreto,
200/401semJSONstatus não homologam falhaCPF. RelatoQR0039300→CPF0000900 preservado; novaCPF2315
encerrou semPOST. ClassificadorQR e continuaçãoA1passiva corrigidos; autenticação seguependente.
Monitor2335integra detecçãoRestart/perdacookie e reservaúnica deGETna janela, semloop/importação
cookies; baseline real23h23admissãofalse/0rede. Perfis/gates/SEaguarda06h10. [Provas](README.md).

05/11,21h50 —403 visto noVNC era reload do contexto17h40; entrada nova21h13→login200.
Duas tentativas novas tiveramERL0000900 visível, porém timeout nointerceptor2115 e operação
recusada/semcorpo preservado2120 comprometem ocontrole. RelatoCPF/QR nãofecha causa. Captura
passivaGov.br preparada, nãoexecutada; nãobloqueia login/captcha. Reinício sóChrome preservouperfil,
perdeu cookieSessionGovProd(16→3cookies), novoPID82025. Zumbi66 diagnosticado/corrigido noexecutor/
monitor2150; leitura pós-restart→login200 nãoéautenticação. SEaguarda06h10, gatesfechados. [Estado](README.md).

05/11,21h05 — suporte retirado dos próximos passos. Entrada oficial para experimento humano
preparada; janela21h encerrou com0POSTidentificação/0confirmação/0certificado, sem diagnóstico
pós-captcha. Próxima preparação só cria transação após conexãoVNC efetiva, mesma sessão/perfil,
sem solver/emissão e sem repetir contexto consumido. Estado/limites no[README](README.md).

05/11,20h35 — nova entrada oficial capturada desdeSIDEB atégov.br/login200, contexto diferente,
semERL/sem bloqueios locais;0clique login/captcha/certificado. Hipótese de contexto antigo recusado
permanece parcial, sem consumo novo do token ou autonomia. Texto sanitizado/canal de suporte no
README para revisão, não enviado; monitor/gates/perfis preservados.
Detalhes/evidências no[README](README.md).

05/11,19h15 — snapshot17h40 já tinhaERL0000900 no mesmo contexto da confirmação17h48.
Primeira resposta falha preservada na captura:400final17:48:24.107; redirects intermediários
não gravados impedem ir além. Hipótese: contexto já recusado; não é causa comprovada.
Diagnóstico sanitizado/canal oficial para revisão noREADME, sem envio/login/captcha novo.
Autonomia permanece bloqueada, perfis preservados e gates públicos fechados.
Detalhes e critérios atuais no[README](README.md).

05/11,18h50 — SE concluiu recuperação real após401 por A1/contexto204/refresh200/GETreport
719570→API22/arquivo privado/download; zero emissão nova/humano/solver. Bytes do report
regenerados com apenas rodapé/data de impressão diferentes; certidão/identidade/datas fiscais
preservadas. SP auditou contexto/pareamento: falha antes do certificado;400 é final da cadeia,
não comprovadamente direto do POST. Captura futura preparada, rascunho de suporte não enviado.
100Node/23arquivos passaram; custo externoR$0. Gates fechados/abertura conjunta, sem fallback;
perfis SP/PE e demais UFs preservados. [SP](../sefaz-sp/README.md), [SE](../sefaz-se/README.md).

05/11,17h58 — uma confirmação passiva pareou hCaptcha200/pass:true/token emitido com POST
gov.br400/ERL0000900 usando o mesmo token, CPF/CSRF presentes. Causa interna ainda desconhecida;
repetir solver não trata o fato medido. Monitor1747 corrigiu conexão/trava e registra recusa
com admissãofalse/sem iniciar navegação. VNC encerrado;0novaemissão/solver/gasto. Autonomia
continua pendente; detalhes e evidências prevalecem noREADME, sem abrir o gate público.
Direção05/11,17h10: login humano completo agora autorizado; confirmação visual revelou
preflightcheckcaptcha ainda bloqueado, corrigido/testado, experimentoA1 interrompido semPOST.
Observador do login normal e timer persistente dedicado240s instalados, estado aguardando
login comprovado/zero rede/admissãofalse. Não há sessão eterna/autonomia homologadas.

Atualização05/11,16h53: captura real identificouOPTIONS do widget abortado localmente;
preflight específico corrigido e comprovado200/semabortos/imagens200. Ainda0POSTA1/emissão/
solver; aceitação e recuperaçãoSIDEB pendentes. Resolução visual diagnóstica aguarda operador
conectado aoVNC temporário; não reexecutar reservas consumidas. Autoridade atual noREADME.

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, alvo `uf=SP` | Normal:`infosimples`,`sefaz/sp/certidao-debitos`;condicional:`sefaz_sp_certidao` | Gate fechado; **autonomia por A1 FECHADA em 06/11,17h32** (POST do certificado → `302` sem sessão → `400`/`FERL0010000`, hCaptcha validado no servidor). Emissão própria exige sessão humana viva: 2,58/2,60/2,30 s e R$ 0 medidos em 02/11. Sonda05/11,06h05 executou: perfil novo→login200, wfresh0/max_age3600/promptvazio, sem TTL/refresh comprovados. Experimento oficiale-CNPJ abriu hCaptcha nogov.br e parou antes domTLS: widget recusado/semimagem,0POST/solver/emissão/custo. Aceitação doA1/reautenticaçãoSIDEB ainda não medidas; não é limite oficial definitivo. Guarda visual corrigida/testada, sem novo login. Perfis humanosSP/PE preservados |

## Demais fontes preservadas — fotografia de07/10/2026

| Chave / implementação | Provider declarado | Natureza | Selecionável PF/PJ na fotografia |
|---|---|---|---|
| [sefaz_sp_cadin](../../../app/Services/Consultas/Fontes/Advocacia/SefazSpCadinFonte.php) | `infosimples` | Terceiro; fora do escopo SIDEB | sim/sim |

Fotografia histórica do registry/catálogo, sem nova chamada à origem. `pronta()` não prova
disponibilidade comercial, homologação ou custo. O [resolver](../../../app/Services/Consultas/CaminhoDiretoResolver.php)
decide os caminhos condicionais; conferir o catálogo runtime antes de prometer seleção.

O próprio mantém a chave comercial, sem registro duplicado no FonteRegistry. CNPJ próprio e Brasil Salomão
foram medidos; a guarda PHP exige hash/PDF/base/escopo e data pareada com o link da
origem. Ausência de contexto não vira validade presumida. CPF, demais terceiros, CPEN e volume sustentado
pendentes; contrato e provas no README/ledger, sem ampliar cobertura a partir do catálogo.

Preço e cota continuam nas autoridades comerciais (`CatalogoFontesAvulsas`,
`config/consultas.php` e planos). Não criar chave/card novo. Futuro gate fechado mantém a
revenda no roteamento normal; gate próprio aberto não terá fallback pago. Abertura conjunta
das novas UFs, conforme decisão de30/10. Gratuidade publicada da origem não é preço de venda.
