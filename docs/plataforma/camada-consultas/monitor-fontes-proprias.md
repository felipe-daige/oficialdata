---
status: em-andamento
atualizado: 2026-12-03
owner: Felipe
tags: [plataforma, camada-consultas, saude-fontes, monitoramento, rpa]
---

# Monitor de todas as fontes próprias — desenho (20/10/2026)

> Desenho aprovado em conversa com o Felipe em 20/10/2026. **Retomada:** [`handoff-2026-10-20-monitor-fontes.md`](handoff-2026-10-20-monitor-fontes.md).
> Contexto: [`saude-fontes.md`](saude-fontes.md) (breaker), [`../rpa/sessoes-logadas.md`](../rpa/sessoes-logadas.md)
> (painel de sessões) e a matriz por fonte de [`../../provedores/origens.md`](../../provedores/origens.md).

## Por quê

Medido em 20/10/2026:

- **217 fontes próprias** na matriz de `origens.md`, 225 no registry.
- **151 delas são vigiadas só pelo uso real** (código **P**): o breaker reage à consulta do cliente e
  não testa nada sozinho. Só cerca de 37 têm canário (HP, ES, CN, ON, EC).
- Em 30 dias, **103** fontes próprias tiveram alguma chamada em `fonte_chamadas`, **68** delas com
  menos de 10. **Mais de 110 não tiveram chamada nem canário**: ninguém sabe se estão de pé.
- O erro oposto também aconteceu: `pesquisa_previa_bens` ficou 11 dias como `degradado` por votos
  falsos (`retry`/`202`, corrigido em `5643c725`).

O Felipe quer abrir uma tela e saber, de **toda** fonte própria: se funciona, desde quando caiu, a
última vez que deu certo e como sabemos disso, **sem gastar dinheiro para descobrir**.

## Objetivos

1. **Tela única:** aba "Todas as fontes" dentro de `/app/admin/sessoes`, uma linha por fonte própria.
2. **Prova de vida grátis, em ordem de força:**
   1. consulta real que deu certo (`fonte_chamadas` com `sucesso`, `nao_encontrado` ou `indeterminado`);
   2. canário grátis que já existe e passou (HP, ES, CN, ON, EC, F, G);
   3. **teste de porta** (novo, abaixo);
   4. sem prova nenhuma.
3. **Teste de porta, duas vezes por dia:** abre a entrada da origem e confere se ela continua igual
   (página, formulário, campos, contrato do JSON), **sem resolver captcha, sem consultar documento,
   sem emitir nada**. Roda só para quem não teve prova boa nas últimas 12 horas.
4. **Falha confirmada tira a fonte da venda e avisa no WhatsApp administrativo** (decisão do Felipe).
   A fonte volta sozinha quando o teste passar de novo.

## Fora do escopo

- Fontes revendidas (InfoSimples, DirectData, Sollos, Skynet, MinhaReceita). O foco são as próprias.
- Trocar o breaker (P) ou os canários existentes. O monitor **lê** o que eles já sabem.
- Provar consulta integral (paginação, filtros, documento). A porta prova que a origem atende e não
  mudou a forma; o resto continua com o uso real e os smokes.
- Vigiar host e rede (já é o monitor **H**).

## O que não pode acontecer (anti-objetivos)

- **Gastar dinheiro.** Nenhum teste resolve captcha (2Captcha/CapSolver), paga emolumento, chama
  provedor pago ou dispara consulta faturada. Canário que custaria algo nunca roda sozinho.
- **Tirar fonte da venda por alarme falso.** Uma falha isolada não derruba nada (ver "Confirmação").
- **Derrubar sessão logada.** Fonte que depende de login humano (B1) é vigiada pela sessão (G, EC,
  ON), nunca por um teste que abra o Chrome logado.
- **Recriar `rpa-1` ou `rpa-onr`** para caber teste novo: recriar mata os logins gov.br.
- **Alterar a infraestrutura dos navegadores** (Chrome, perfis, displays, nós RPA): decisão do
  Felipe em 20/10. Esta frente cuida só do monitoramento e da tela.
- **Teste chamando produção por engano** (o caso dos 43 testes de 20/10): todo teste automatizado
  do monitor falseia os nós.

## Restrições

- VPS com teto de 40% de CPU e Chrome sem GPU: testes de navegador espalhados no tempo, nunca todos
  de uma vez.
- Working tree é produção; nunca criar migration (editar a existente + `ALTER` em prod).
- Worker é processo longo: código novo exige `queue:restart` e conferência de PID.
- Imagem do `rpa-1` não acompanha o working tree: rota nova no robô exige imagem nova. Teste de porta
  por navegador mora num nó que pode ser recriado (padrão `rpa-cjf`/`rpa-crf`), ou usa rota que já
  existe.
- Tela segue o design system DANFE e tem de ser validada em tema claro e escuro, desktop e celular.

## O que o Felipe decidiu

- Monitorar **todas as fontes próprias**, num lugar só, dentro do painel de sessões.
- Canário/teste **só se for grátis**; a ideia de usar o uso real como monitor foi aprovada.
- Teste automático **uma ou duas vezes por dia** ("não sei, preciso da sua ajuda": ficou duas).
- Falha **tira a fonte da venda** e avisa no **WhatsApp**, como na frente do eproc TJSP.

## Decisões minhas (o Felipe pode trocar)

- **Horários:** 07:00 e 14:00 (São Paulo): antes do expediente e no meio da tarde.
- **Janela de 12 h:** fonte com prova boa nas últimas 12 h não é testada naquele horário.
- **Confirmação:** a fonte só sai da venda depois de **duas falhas seguidas com 10 minutos entre
  elas**. A primeira falha só marca "em confirmação" na tela.
- **Teste por portal, não por fonte:** um teste cobre todas as fontes do mesmo portal (o e-SAJ tem 8,
  o eproc 11). Reaproveita a ideia de `CanariosHttpPublicos::fontesPorAlvo()`.
- **Sair da venda reusa o caminho do canário:** `FonteSaudeService::marcarFormaQuebrada()` (motivo
  `Canário: …`) e `reabrirSeDerrubadaPeloCanario()`. Não criar um terceiro mecanismo de status.
- **WhatsApp agrupado:** uma mensagem por rodada com todas as fontes que caíram e as que voltaram
  (padrão `AvisosFonteAgrupados`), pelo `AvisoWhatsappService` para o número administrativo
  (`config('resumo.whatsapp')`). Texto sem emoji.
- **"Fonte própria"** = fonte do registry com executor nosso; ficam de fora `assistido` e
  `requerimento_email` (passos humanos).
- **Consulta real com falha não vira prova de queda na tela:** quem decide isso continua sendo o
  breaker. A tela mostra o estado publicado (`integracao_statuses`) e a última prova boa.
- **Proxy pago:** fonte cujo único caminho é egresso pago (proxy residencial por tráfego) **não**
  ganha teste automático; aparece como "sem prova" com o aviso "teste custaria tráfego pago".

## A tela (aba "Todas as fontes")

Uma linha por fonte própria:

| Coluna | De onde vem |
|---|---|
| Fonte e portal | registry + provider |
| Estado | `funciona` · `em confirmação` · `fora da venda` · `sem prova` |
| Desde quando | início da queda ou da falta de prova |
| Última vez que deu certo | a prova boa mais recente, com data e hora |
| Como sabemos | `consulta real` · `canário` · `sessão` · `teste de porta` · `nenhuma` |
| Próximo teste | horário, ou "não precisa" quando há prova nas últimas 12 h |

Filtro padrão: **só o que precisa de atenção** (fora, em confirmação, sem prova). Contadores no topo:
quantas funcionam, quantas fora, quantas sem prova.

## Fases

1. ✅ **(20/10) Tela com o que já existe.** Junta `fonte_chamadas`, `integracao_statuses`, o vigia
   (`JuntasSessaoVigia`: HP, G, F, ON, EC), canário da CNDT e dos tribunais. Nenhum teste novo.
   Já mostra as ~110 fontes sem prova.
2. 🟡 **(20/10, motor feito) Motor do teste de porta**, confirmação, saída da venda e WhatsApp.
   O teste de porta É o `rpa:canario-publico` (GET da entrada + conferência de campos, sem enviar):
   cada portal novo é uma entrada no catálogo `CanariosHttpPublicos`. A cadência ficou a dele
   (reteste em 10 min, saudável a cada 6 h), grátis e sem mexer em `routes/console.php`, em vez das
   07:00/14:00 previstas. `PortaDeVenda`: 2 falhas com ≥ 10 min → fontes fora (`MOTIVO_CANARIO`);
   1º `VIVO` → de volta; WhatsApp agrupado por rodada (`config('resumo.whatsapp')`). Vale para
   formulário/WFS/CGU; DataJud fica de fora (58 índices, mesmas fontes). Falta: os portais
   (próximo item). Os 22 portais PJe saem por proxy residencial pago e não entram no automático.
3. **Portais de navegador** (C1/B2 e T1 sem resolver captcha), espalhados no tempo, **só com rotas e
   nós que já existem**. O que exigir mudar navegador ou nó fica com a frente dos navegadores; até
   lá, o portal aparece como "sem teste".
4. **Cobertura:** portal que ainda não tem teste aparece como "sem teste" na tela até ganhar o seu.

## Quatro perguntas separadas (20/10/2026, noite — decisão do Felipe)

Porta respondendo era contada como "funciona": às 18:30 o painel dizia 101 funcionando e só 27 delas
tinham consulta funcional nas últimas 12 h. Desde então cada linha responde separado
(`PainelFontesProprias`):

| Pergunta | De onde vem | Não prova |
|---|---|---|
| **Venda** — `à venda`, `suspensa à mão`, `pausada (env)`, `fora (breaker)`, `não habilitada` | `pronta()`, `FonteRegistry::bloqueioHumano()` e `indisponivel()` | nada sobre a origem |
| **Porta de entrada** — responde, falha, teste vencido, sem teste | alvo HP do vigia, tela do `rpa:canario` (ONR, CNDT), teste manual (`PortaManual`); vale 26 h | consulta |
| **Saúde técnica** — sem falha registrada, sessão viva, instável, falha publicada, sessão caída | `integracao_statuses` e dependências do `mapaVenda()` | consulta |
| **Consulta funcional** — última data e se é recente (24 h) | `fonte_chamadas` com desfecho bom e `consulta:canario-tribunal` (roda a consulta com alvo de teste) | — |

Estado da linha: `fora` (não está à venda) · `em_confirmacao` · `com_falha` (à venda com falha técnica
ou de porta) · **`funciona` só com consulta funcional nas últimas 24 h** · `acessivel` (porta ou
sessão, consulta não comprovada) · `sem_prova` · `desligada` (`pronta()` falso, fora da visão padrão).

## Suspensão manual da venda (20/10/2026, noite)

Decisão do Felipe para TJTO certidões (9) e CETESB licenciamento: `IntegracaoStatusEditor::definir`
(`fora`, `origem=manual`, autor #1) com o motivo na `mensagem`. 🔴 As TJTO são insumo gratuito e
atravessavam o breaker: linha fechada à mão agora vale como a pausa por env (`bloqueioHumano`) e
barra também a sonda do retry. Nenhum automático reabre. Reativação: só depois de emissão/consulta real
conferida, pelo console. Nenhum lote, pedido, pendência ou assinatura aberta usava as 10.

## Teste de porta manual das 44 PJe (20/10/2026, noite)

`saude:porta-pje` (via botão "Testar porta"): um GET em `dadosbasicos` com número zerado, pela mesma
saída, cabeçalhos e passaporte Anubis da consulta, sem captcha nem retry. `400 ARQ-033` = porta ok
(medido no TRT6/TRT9); rota sumida `404 ARQ-013`, número aceito ou outro erro = contrato alterado.
Só admin, **nunca agendado**, confirmação no diálogo e no servidor (`confirmado=1`) quando a saída é o
residencial (24 graus; os 20 de saída direta são grátis), trava de 5 min por fonte e teto de
`LIMITE_PAGOS_DIA` = 20 por dia. Registro: `fonte_saude_eventos` (`tipo=verificacao`: resultado,
bytes, custo estimado, quem pediu), `provedor_custos` (`origem=canario`, só no residencial) e
`PortaManual` para a tela. Custo estimado: (bytes + 8 KB de TLS) × R$ 45/GB, menos de R$ 0,01.
Nenhuma chamada paga foi feita no desenvolvimento; validado em produção no TRT9 (direto, grátis).

## Verificação manual — botão "Verificar agora" (20/10/2026)

Decisão do Felipe: teste que custa centavos pode rodar, **só à mão**; automático continua só grátis.

- [x] Botão por linha onde já existe teste **sem navegador**: canário de site simples (`rpa:canario-publico
  --alvo=… --forcar`, grátis) e canário de tribunal e-SAJ (`consulta:canario-tribunal --tribunal=…`).
- [x] Custo máximo mostrado antes e confirmado no clique (pior caso: todos os alvos das duas
  instâncias × `custo_captcha` do portal; TJMS = até R$ 0,06). **Teto de R$ 0,10** por clique.
  O gasto entra em `provedor_custos` pelo próprio canário (`origem = canario`).
- [x] Trava de 5 min **por corrida** (as duas instâncias de um tribunal dividem a mesma).
- [x] Roda num job (`VerificarFonteManualJob`) que abre **processo próprio** (`php artisan …`): o
  canário de tribunal faz `config()->set` e marca o ledger como `canario` contando que o processo
  morre no fim; dentro do worker isso vazaria para as consultas de cliente.
- [x] Sem teste: o botão não aparece e a linha diz o motivo. ONR e CNDT: "abre navegador, aguarda
  a infraestrutura comum".

## Para quem for construir

- Onde guardar o resultado da porta: preferir o mesmo registro de sinais do vigia (o espelho que o HP
  já usa) a uma tabela nova.
- Seletores e marcadores por portal: medir em cada origem, de graça, antes de escrever.
- Layout fino da tela e textos.

## Frentes que conversam com esta

- **Sessão do eproc TJSP (outra sessão, 20/10):** keep-alive da conta Jus Postulandi; ao cair, avisa
  no WhatsApp e tira a fonte da venda. Esta tela só lê esse estado pelo vigia, sem duplicar.

## Log

- 2026-12-03: alvo que deixa de cobrir uma fonte (mapa do canário mudou) não a prende mais em `fora`: o VIVO de quem a cobre a devolve (`PortaDeVenda::registrar(..., cobertura:)`). Achado no TRF1, cujo canário do 2º grau derrubou o 1º.
- 2026-11-14 — **`PortaDeVenda`: VIVO só reabre o que o PRÓPRIO alvo derrubou** (alvo gravado em
  `saude:porta:alvo:{fonte}`; queda anterior à marca reabre como antes). Causa medida do flap do
  GeoSampa: o alvo "lote compartilhado" cobre os 9 slugs e passa a cada 6 h, reabrindo as 3 camadas
  (`_tca`, `_areas_contaminadas`, `_vegetacao_significativa`) que o alvo da camada derrubava 10 min
  depois — 418 das 690 transições de 30 dias, cada queda com exatos ~360 min, 29/10 a 11/11. A camada
  dava `CONTRATO_ALTERADO` com HTTP 200 por 13 dias e `400` nos dois últimos; VIVO desde 11/11 12:21
  sem mudança nossa (origem). CETESB (11 quedas de 18–681 min, `http 0`) e INPI (7, `503`) foram
  indisponibilidade real da origem, não flap. Teste: `PortaDeVendaTest` "VIVO de outro alvo".
- 2026-10-20 (noite) — Decisões do Felipe aplicadas: venda suspensa à mão de TJTO certidões (9) e
  CETESB licenciamento, com `bloqueioHumano` valendo para insumo gratuito e sonda; botão de porta
  manual das 44 PJe TRT; painel com quatro perguntas (venda, porta, saúde técnica, consulta
  funcional). Leva 3 grátis: TJBA certidões (11, lista de comarcas), TJBA PJe 1º/2º (2), TJMT
  processos (1) e PGE-SP (1), todas `VIVO`. Indicadores reais às 19:45 BRT: **38 funcionando**
  (26 consulta real, 12 canário de consulta), 84 só porta ou sessão, 86 sem prova, 10 fora da venda
  (as suspensas), 9 desligadas; 93 fontes com teste de porta automático, 44 PJe com teste manual.
- 2026-10-20 — Etapa 2b, leva 2 (formulários): TJRJ CJE (porta da Capital, 4), TRF4 (formulário do
  Turnstile com número zerado, 2), MPT (PRT2: as 24 PRTs são o mesmo servidor, 1) e WebCidadão
  (Piumhi, sessão do município pelo 302, 1): **8 fontes**, `VIVO` às 18:30 BRT. O canário ganhou
  `url` fixa (MPT), `user_agent`, `cabecalhos` e `preparar_http`. 🔴 `withUserAgent` + `withHeaders`
  com `User-Agent` manda os DOIS valores e o Cloudflare do WebCidadão responde 403. Achados sem
  porta, à venda e quebrados: **TJTO certidões** (9; `cj_online` exige login gov.br) e **CETESB
  licenciamento** (POST `processo_resultado.asp` dá 404). Ficam para decisão do Felipe.
- 2026-10-20 — Etapa 2b, leva 2: tipo `json` no canário (API sem documento: desafio de captcha nunca
  resolvido, lista de opções ou filtro inexistente que devolve vazio; `lista_vazia` cheia = filtro
  ignorado; `http_esperado` para o 204 do TJBA SAJ). 8 alvos, **20 fontes**: TCU (desafio Altcha, 5),
  BCB (captcha, 1), TJMT SEC `valueslists` e sec2gestao (6), TJDFT CNC (4), PJe TJDFT 1º/2º (2) e
  TJBA SAJ (2). Todos medidos com `medir()` antes de entrar e `VIVO` em produção às 18:10 BRT.
  `certidao_tcu` (consolidada) fica sem porta: o firewall do host APF recusa qualquer GET sem CNPJ.
  Painel: 94 funcionando, 4 fora, 129 sem prova; 82 com botão. `origens.md` passou a marcar HP nas
  48 fontes das levas 1 e 2.
- 2026-10-20 — Etapa 2b, leva 1: portas das certidões no catálogo do canário — e-SAJ TJSP/TJMS/TJAL
  (13 fontes), STJ, CNJ improbidade, Bombeiros SP, CADIN SP e TJRS (11): **28 fontes** ganham teste
  automático e botão. Campos medidos num GET de cada origem. 🔴 Lição: alterar o catálogo vale na
  hora em produção; e-SAJ e STJ entraram com `form_id` errado (o canário compara `id`, o form usa
  `name`) e registraram 1ª falha às 13:10. Corrigido em 1 min, sem queda, e criada a trava "porta que
  nunca passou não derruba" (`PortaDeVenda::registrar(..., jaPassou)`). Medir com `medir()` ANTES de
  salvar alvo novo.
- 2026-10-20 — Etapa 2a: falha confirmada do teste de porta tira da venda e avisa no WhatsApp;
  estado "em confirmação" na tela. 33 alvos com a regra; no commit só `http_inpi` falhava
  (`ERRO_REDE` desde 01:01 BRT) e sai da venda após a confirmação. Levantamento: 192 fontes em 54
  portais sem teste; PJe (44 fontes) é proxy pago.
- 2026-10-20 — Botão "Verificar agora" (seção acima): 11 botões na visão de atenção, validado
  claro/escuro em 1440 e 390 px.
- 2026-10-20 — Etapa 1 no ar: aba `/app/admin/sessoes/fontes` (`PainelFontesProprias`), canários
  `rpa:canario` e `consulta:canario-tribunal` gravando o último verde (`ProvaDeVida`). Produção,
  só leitura: **225 próprias — 36 funcionando, 3 fora da venda, 186 sem prova** (112 nunca tiveram
  prova). Sinal do vigia só prova o presente com estado atual `VIVO`; processo vivo sozinho não
  conta. A coluna "Próximo teste" e o estado "em confirmação" ficam para a etapa 2. Validação
  visual claro/escuro em 1440 e 390 px; no celular a barra do topo (comum a todas as telas) passa
  10 px da largura, também na página de sessões antiga.
- 2026-10-20 — Desenho registrado depois do levantamento (217 próprias, 151 só com P, 110+ sem prova
  em 30 dias). Sem código.
