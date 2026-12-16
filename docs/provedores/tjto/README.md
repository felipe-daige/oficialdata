---
status: em-andamento
atualizado: 2026-12-16
owner: OficialData
tags: [judicial, tribunal, tjto]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJTO — memória de cobertura

## Revisão processual PF para o kit — 01/11/2026

Dois graus eproc têm provas CNPJ/OAB/número nos registros examinados; positivo CPF não localizado. Sessão/acesso e gates próprios continuam independentes da prova histórica. SPROC histórico PJ e PDFs de certidões PF não homologam descoberta processual por CPF no eproc.

Referências: [contrato eproc](eproc.md) e [ledger](eproc-smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **TO**.

## Onde retomar

**Frente atual: certidões.** Eproc 1º/2º e SPROC cível PJ têm homologação registrada em 06/10. SPROC exige razão social + CNPJ publicado; não oferece acompanhamento após migração. SEEU (WAF) e SICAP judicial (porta não localizada) ficam pendentes, sem retomar antes das certidões salvo orientação do usuário.

Nove fontes de certidão automática entregues e ativas: seis tipos de 1º grau e cível/criminal/geral
no 2º. Homologação do produto nos lotes **868/869**: nove PDFs PF e sete PJ, arquivados e
verificados, com validade oficial de 60 dias. [Matriz e gates](certidoes-catalogo.md).
Requerimento manual permanece não homologado: exige solicitante real, dados completos e eventual
orçamento/pagamento. Encaminhamento não cria protocolo nem determina veredito; falha estorna.
Falência/Execuções Fiscais PJ ficam fechadas; positivo/negativa com rol ainda sem documento real.

Preservar Chrome `tjsp-eproc-processos` e rpa-1; não usar OAB pessoal do Felipe. O atendente eproc só toca e sempre fecha as próprias abas desde o incidente de CPU de 09/10 ([regra](eproc.md#abas-do-atendente--incidente-de-2026-10-09)); **1º e 2º graus autenticados na verificação de 15/10/2026 às 05:51 BRT**, conforme heartbeat das 05:50:48 BRT. É um retrato da sessão, não garantia de duração; evidência no [ledger](eproc-smokes.md#2026-10-15--verificação-operacional-dos-dois-graus). Consulta pública não cobre segredo de justiça. **Cobertura integral não comprovada.**

## Documentos neste diretório

- [Spec de certidões](certidoes-spec.md): execução em andamento, emissão automática homologada; manual pendente.
- [Contrato de certidões](certidoes.md) · [Modalidades](certidoes-catalogo.md) · [Smokes](certidoes-smokes.md).

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjto-sproc — contrato](sproc.md) · [smokes](sproc-smokes.md)
- [tjto-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Fases de certidões

- [x] Emissão automática homologada: 9 chaves, 16 capacidades PF/PJ; lote 870 confirma manual sem veredito/protocolo.
- [ ] Requerimento manual completo, custas PJ autorizadas e documento manual real.

## Log

- 2026-12-16: as cinco certidões que faltavam (Falência, Execuções Fiscais, Geral e Tutela e Curatela de 1º grau; Geral
  de 2º) reabertas para PF, com PDF negativo conferido em cada uma. O relogin gov.br falhava porque a grade do desafio
  era recortada fora do lugar com a página rolada; corrigido em `cdp-browser-ws.mjs` ([provas](certidoes-smokes.md)).

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

- 2026-10-07 — Spec de certidões criada para retomada após clear; implementação pendente.

- 2026-10-07 — Certidões automáticas homologadas e ativas após Fase 1; 37 testes/320 asserções, dinheiro/arquivamento/validade e regressões TJTO. Chrome preservado; manual segue aberto.

- 2026-10-07 — Relatórios passam a incluir certidões cíveis 1º/2º (PF/PJ) e criminais 1º/2º (PF) junto aos processos eproc. TO aparece como “Completo” na legenda de processos + certidões; isso não encerra as lacunas de cobertura integral/manual/custas PJ.

- 2026-10-09 — Incidente de CPU: aba TJTO presa em "carregando" no Chrome confiável (GPU process a 2 núcleos por 9 h, VPS limitada pela Hostinger) e atendente morto às 09:46. Atendente refeito (abas próprias, fechamento garantido, órfãs) e religado; 1º grau autenticado, 2º pendente de login humano. Detalhe em [eproc](eproc.md).

- 2026-10-15 — Verificação somente de leitura confirmou heartbeat recente com ambos os graus autenticados; encerrada a pendência de login registrada em 09/10. Sem consulta externa ou chamada paga.

- 2026-11-22 — **Manutenção de sessão em aba de fundo** (`tjto-atendente.mjs`, `cdp-browser-ws.mjs` `newPage({segundoPlano})`): o keep-alive abria aba na FRENTE a cada 2 min por grau, e no Xvfb sem placa o desenho é CPU do processo de vídeo do Chrome `:96` (12,2% de 1 núcleo, pico 92%, 30 min medidos). Com aba de fundo, fora dos travamentos: 3,4% (−70%). Consulta e relogin seguem na frente (o desafio do relogin exige aba visível). Sobra o 2º grau travando até 90 s (`keep-alive travou`), com o ícone de carregando girando: 60–140% enquanto dura; 2 em 30 min logo depois da troca (o dia vinha em ~1,3/h), vigia por `/proc` até 23/11 10h para conferir se a aba de fundo não aumenta o travamento. Teste: `docker/rpa/testes/tjto-atendente.test.mjs`. Atendente relançado pelo `tjto-atendente.sh`; Chrome e sessão preservados.

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] Cada chave eproc liberada bloqueia por processo parado ou falha do grau correspondente; recuperação de um grau não libera o outro. Certidões/SPROC preservados.

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.

## Sessão gov.br caída no Chrome do eproc — 20/10/2026

- [ ] Eproc 1º/2º **fora de venda**: atendente religado pelo religador do host (00:08), batimento fresco com os dois graus `false`; a sessão gov.br do Chrome `:92` caiu (o reboot do host de 17/10 parou o atendente, e a sessão expirou depois).
- [ ] Login humano por VNC no `:92` recusado pelo gov.br com `ERL0039300` mesmo com captcha correto e sem atendente conectado — mesmo padrão de 19/10 em [rpa](../../plataforma/rpa/README.md#login-humano-govbr-em-diagnóstico--19102026), em que só o Chrome sem porta de automação aceitou o login.
- [ ] Próximo passo: atendente TJTO no modo de conexão consentida (Chrome sem porta de automação, como o MTE); hoje `tjto-atendente.mjs`, `TjtoTransporte` e o religador assumem o perfil do `:92`. Certidões/SPROC não dependem desta sessão.

Log: 20/10/2026 — Tentativa de relogin sem sucesso; Chrome `:92`, atendentes e religador preservados, VNC e firewall fechados. Sem consulta paga.


## Infraestrutura central — 20/10/2026, retomada noturna

Operação técnica dos dois graus ainda falha: aba própria de diagnóstico no Chrome legado :92 mostrou erro de rede no1º grau e timeout CDP no2º. GET HTTP independente nas duas raízes também excedeu10s; DNS resolveu177.0.107.33. Causa externa versus caminho de rede ainda não isolada. Suspensão das nove certidões preservada.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.

Log20/10 22:10BRT — DNS dos dois eproc resolveu177.0.107.33; TCP443 expirou em6s, enquanto www.tjto respondeu em7ms. Host também falhou. Sem mudança de suspensão; causa exata ainda não isolada.

Log21/10 — Comparação independente no nó próprio Hetzner: ambos eproc com timeout, portal institucional com TLS1.3 OK. DNS público/local concordam177.0.107.33 e ambos sem AAAA; OUTPUT ACCEPT, rota sai da VPS. Sem causa exata comprovada ou mudança comercial.


## Conectividade após reboot — 27/10/2026

Atualização21:08 BRT: DNS local voltou, eproc1=177.0.107.47/eproc2=177.0.107.48;
HTTPS permanece em timeout6s em ambos, no host e no nóRPA. Não reabrir fontes pela
recuperação isolada deDNS; suspensões preservadas. Detalhes no ledger.

- [x] DNS local/Docker falha com EAI_AGAIN; resolvedor local informa SERVFAIL/No Reachable Authority na delegação tjto.jus.br. DNS1.1.1.1 ainda devolve177.0.107.33 para eproc1;8.8.4.4 falhou para www.tjto.
- [ ] Os dois eproc continuam excedendo6s antes do TCP mesmo com resolução explícita só na requisição. Falha DNS adicional confirmada; causa remota/rota/firewall não isolada. Chrome92/atendente ausentes após boot.

Log27/10 — Sondas sem autenticação/alvo/custo; nove certidões continuam fora/manual e processos fora/auto. Nenhuma configuração DNS/proxy ou gate alterado. [Handoff](../../plataforma/rpa/handoff-pos-reboot.md).


## Estado operacional — 30/10/2026

- [x] Antigo timeout TCP não se reproduziu: dois graus respondemHTTPS302 do host e container.
- [ ] Atendente chega a login humano em ambos; autenticação e nova prova funcional pendentes.
- [x] Nove certidões seguem fora/manual; disponibilidade histórica acima não é estado atual da venda.

Log30/10 — Conectividade recuperada na medição, sem causa determinada nem reativação.
[Prova de rede](eproc-smokes.md); nenhum restart do Chrome92.

## Por que o eproc segue fora — 16/11/2026

- [x] Medido R$ 0,00, sem consulta: o atendente roda, mas loga `consentimento_pendente` / "Conexão CDP
  indisponível" a cada 5 min; o Chrome próprio do TJTO (`:96`, perfil `/estado/chromes/tjto-humano/perfil`)
  **não está de pé**, e não existe `rpa/tjto/status.json`. Logo `pronta()` = `false` nos dois graus.
- [ ] Religar exige humano: subir o Chrome `:96`, login gov.br no VNC, clicar "Permitir" da conexão CDP
  e confirmar `status.json` com os dois graus `true`. A prova CNPJ antiga basta para a busca nacional voltar.
- [ ] Sem relogin de máquina (gov.br fechado), a cobertura cai a cada expiração; fora desde 17/10.

## De volta à venda e à busca nacional — 16/11/2026

- [x] Login gov.br humano (CPF, 2FA marcado como dispositivo confiável) no Chrome `:96` às 22h45; atendente
  religado, "Permitir" clicado, `status.json` com os dois graus `true` (o 2º entrou pelo SSO, sem login próprio).
- [x] Causa da 1ª falha depois do login: o TJTO trocou a chave do reCAPTCHA (uma por grau) e o
  `TjtoEprocProvider` comparava com a antiga. A chave agora é lida do formulário, com guarda de formato e host.
- [x] Prova paga autorizada pelo Felipe (CNPJ do INSS, ~R$ 0,02 de captcha cada): 1º grau 44 s, 2º grau 88 s,
  25 linhas cada. Ledger em [eproc-smokes](eproc-smokes.md).
- [x] `varredura_judicial.fontes` ganhou os dois graus, **só PJ**; busca nacional PJ com 85 fontes.
- [ ] Teto da sessão gov.br do TJTO não medido: login às 22h45 de 16/11, anotar a hora da queda.
- [ ] CPF segue sem prova positiva nos dois graus.

## Relogin só sob demanda — 15/12/2026

O atendente deixou de relogar no keep-alive. Em dezembro o TJTO foi o relogin mais caro da casa (R$ 5,80, 31
aceitos e 36 recusados) e batia o limite diário do freio sem pedido nenhum. Agora `GARANTIR` é o único gatilho,
chamado pelo `TjtoEprocProvider` e pelo `TjtoCertidoesProvider` depois de validar a entrada.

- `status.json`: `graus` diz se o grau **atende** (sessão viva, ou caída com o freio liberado); `sessoes` diz se a
  sessão está viva. No intervalo mínimo o grau ainda atende, porque o pedido vira pendência; no limite diário e
  no teto de gasto, não. O vigia e a `pronta()` continuam lendo `graus`.
- Sem pedido, os dois graus são conferidos a cada 30 min (eram 2) e o batimento sai a cada minuto. A recarga de 2 em 2
  minutos custava picos de 45 s de CPU e não estendia o gov.br. Medido em 16/12/2026, com a VPS sob limite da Hostinger.
- A tela da frente do Chrome do TJTO não pode ficar com o cursor num campo: piscar redesenha a janela inteira por
  software e custou 25% de um núcleo. Um clique em área vazia (`x11-toque --display :96 --clicar 440,700`) levou a 1%.
- Espera do Laravel: 240 s (57 relogins aceitos: mediana 76 s, 90% em 160 s, máximo 207 s).
- Implantar: o atendente novo **antes** do Laravel novo, ou todo pedido volta `retry`.
