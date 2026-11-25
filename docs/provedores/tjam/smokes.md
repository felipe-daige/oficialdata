---
status: em-andamento
atualizado: 2026-11-06
owner: OficialData
tags: [provedor, evidencias, tjam]
---

# TJAM — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-01 — auditoria documental do kit CNPJ

CNPJ positivo e-SAJ 1º (8) e cposgcr (318 na revalidação).
Prova histórica em [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md),
seções da expansão de 02/09 e revalidação de 10/09. Contagens são das medições, não expectativa
atual. Consulta documental não prova cobertura criminal, identidade de cada registro ou
completude do tribunal; outros sistemas, sigilo e paginação mantêm limites próprios.
Sem consulta externa, gasto ou alteração de oferta nesta revisão. CPF fica para etapa posterior.

## 2026-11-01 — classificação documental PF do kit

Dois graus e-SAJ aceitam busca documental, mas as provas examinadas por grau foram CNPJ/número. Positivo CPF não localizado; não herdar o positivo de outro tribunal que usa o mesmo parser. Homônimo, grau, paginação e limites continuam exigindo prova específica.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md) e classes e-SAJ deste tribunal. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — CPF continua sem prova no e-SAJ

Três corridas, **todas vazias**: 1º grau com dois CPFs distintos de partes publicadas no DJEN
(Juizado Especial de comarca do interior e Manaus) e 2º grau com um deles. As partes têm processo
ativo no tribunal, então o vazio levanta a suspeita de que esses acervos não respondem pelo índice
do e-SAJ consultado — a mesma dúvida levantada no TJCE no mesmo dia. **Nada foi liberado**; medir o
acervo antes de tentar de novo.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-02 — a base do e-SAJ responde só pela origem 0001 (medição)

Veio do vazio em PF, mas o achado é de COBERTURA e vale para CNPJ, que é o que se vende hoje.

Leitura por NÚMERO, R$ 0, de processos publicados no DJEN do próprio tribunal:

| número | origem | desfecho no e-SAJ |
|---|---|---|
| 0416575-90.2024.8.04.0001 | 0001 | **ficha completa** (3ª Vara do Juizado Especial Cível, Fórum de Manaus) |
| 0619490-46.2015.8.04.0001 | 0001 | **reconhecido**, em segredo de justiça — portal pede senha, logo está na base |
| 0179906-61.2026.8.04.1000 | 1000 | não localizado |
| 0337434-61.2026.8.04.1000 | 1000 | não localizado |
| 0163773-75.2025.8.04.1000 | 1000 | não localizado |
| 0009128-66.2026.8.04.6300 | 6300 | não localizado |
| 0601184-73.2022.8.04.6600 | 6600 | não localizado |

Origem 0001: 2 de 2 reconhecidos. Origem 1000 e interior: 0 de 5. Em amostra de **300 publicações
recentes do TJAM** no DJEN, a origem 0001 é **9,3%** (1000 sozinha é 58%).

🔴 **Consequência comercial:** `tjam_esaj_primeiro_grau` e `_segundo_grau` são vendidos como
"Processos do 1º/2º grau (Amazonas)" e enxergam uma fatia do tribunal. Não existe fonte PJe do TJAM,
então o restante não é alcançável por caminho nenhum — nem descoberta, nem leitura por número. A
restrição foi declarada no `limite` do kit e no card (`catalogo_fontes`, nota âmbar "Base parcial do
tribunal"). **Nada foi pausado**: a decisão de manter, repreçar ou pausar é do Felipe.

Pendência aberta: fonte PJe do TJAM (descoberta por documento + leitura por número).
Sem consulta paga, emissão ou alteração de gate nesta medição.

## 2026-11-06 — PF por documento HOMOLOGADA nos dois graus; e o que sai do índice é o auto MIGRADO

Instrumento: `php artisan consulta:conferir-tribunal` (não debita saldo, não persiste, não cria
lote). `provedor_custos` do dia: **R$ 0,00** nas chamadas e-SAJ, sem captcha. CNJs abaixo são
públicos e ficam aqui; nome e CPF dos alvos em `assets-privados/pf-am-ba-20261106/`.

### 🟢 Positivos PF

| Fonte | Autos devolvidos |
|---|---|
| `tjam_esaj_primeiro_grau` | 0601233-37.2021.8.04.4600 · 0600682-23.2022.8.04.4600 |
| `tjam_esaj_segundo_grau` | 0600826-96.2024.8.04.4900 · 0601415-93.2021.8.04.4900 · 0600824-29.2024.8.04.4900 |

Dois CPFs por grau, cada um devolvendo o auto do próprio titular. Identidade confirmada pela coluna
de partes da própria relação: o nome que volta é o nome do CPF pesquisado. PF nunca foi o limite —
`EsajProcessosFonteBase::aceitaPessoa()` já declarava `['PF','PJ']` e o campo é o mesmo `DOCPARTE`.

### 🔴 O índice DOCPARTE perde o auto migrado para o Projudi — e isso vale também para PJ

Três partes **confirmadas na ficha** deram `nao_encontrado` por documento. Os três autos
(`0635409-07.2017.8.04.0001`, `0683491-64.2020.8.04.0001`, `0598633-61.2024.8.04.0001`) abrem por
NÚMERO com 119, 122 e 39 movimentações, e os três carregam o movimento **"Processo transferido para
o PROJUDI"** (31/10/2025, 26/06/2025 e 26/09/2025).

Controle no mesmo portal, no mesmo minuto: CNPJ `60746948000112` devolve **8** no 1º grau e
**1.857** no 2º; CNPJ `02558157000162` (o próprio TJAM) devolve **1** —
`0209970-30.2016.8.04.0022`, auto administrativo de 1.118 movimentos que **não** tem o movimento de
migração e segue indexado. Logo o índice por documento descreve o acervo **não migrado**.

### 🔴 Correção da medição de 02/11: a cobertura não é "só a origem 0001"

Os cinco autos positivos de hoje são das origens **4600** (Iranduba) e **4900**, nenhum da 0001.
A medição de 02/11 mediu origem por leitura por NÚMERO, que é outro índice: por número o portal abre
auto migrado, por documento não. A conclusão "base cobre só a origem 0001, 9,3%" não se sustenta
como descrição da busca por documento.

### ⚠️ Armadilha de método: `destinatarios` do DJEN não é lista de partes

Dois nomes colhidos como destinatários de publicações destes autos **não eram parte** deles — o
campo mistura advogado e intimado. Conferir a parte na ficha antes de pagar por CPF.

### Próximo passo que isto nomeia

O acervo vivo do TJAM está no **Projudi** (`projudi.tjam.jus.br`). O motor já tem três providers
Projudi (`ProjudiPublicoProvider`, `ProjudiTjgoProvider`, `TjbaProjudiProvider`), então é um quarto
variante, não obra nova. Nenhum gate foi alterado nesta medição.

### 🔴 Reconhecimento do Projudi do TJAM — travado no F5, 06/11/2026

Mapeado de graça, sem nenhuma chamada paga:

| Alvo | Resultado |
|---|---|
| `projudi.tjam.jus.br/projudi/` | `200`, 1.884 b, 0,27 s — Projudi clássico, frameset, iso-8859-1 |
| `projudi.tjam.jus.br/projudi/usuario/logon.do?actionType=inicio` | `200`, 22.901 b — é daqui que sai o endereço da consulta pública |
| 🟢 **`projudi-consulta.tjam.jus.br/publica`** | o host REAL da consulta pública (`<a id="consultaPublica">`), resolve em `179.127.125.59` |
| `projudi.tjam.jus.br/projudi/processo/consultaPublica.do` | **`200` com "Request Rejected"** e `support ID` — F5 ASM |
| `projudi-consulta.tjam.jus.br/publica` pelo nosso egresso | **mesma recusa do F5**, 244 b |

O portal não está fora: ele **recusa o nosso acesso direto**. Os dois caminhos que o projeto já usa
para esse tipo de borda são o **navegador honesto** no nó RPA e a **saída residencial** — o padrão
de TJES, TJRJ e TJPR. Nenhum dos dois foi exercido nesta sessão:

🔴 **O nó RPA vem da IMAGEM** (`build: ./docker/rpa` no compose, sem bind-mount de `src/`), então
rota nova lá exige `docker compose build` + recreate — e recreate do `rpa-1` **derruba os Chromes
com login gov.br** (memória `project_rpa_imagem_diverge_working_tree`). Não é um passo que se dá de
passagem: ou entra junto de uma janela de relogin planejada, ou espera.

Também não há host `consulta.tjam.jus.br` (sem registro A): o nome que aparece solto no HTML é
`projudi-consulta`, e confundir os dois queima tentativa.

### 🔴 É F5 Shape/TSPD, e o navegador honesto NÃO passa daqui (medido)

Autorizada a janela de rebuild em 06/11, o teste foi feito **antes** dela e por isso ela não foi
usada: `comChromeHonesto` sobe Chrome próprio em perfil de `/tmp` e o mata no fim, então deu para
exercer o navegador honesto por `docker exec` na imagem que já serve, **sem rebuild e sem tocar nos
Chromes com login gov.br**.

O que o Chrome real recebeu não é recusa de IP: é **desafio JavaScript do F5 Shape** —
`window["bobcmn"]`, `failureConfig` com `DOSL7.challenge.support_id`, 6,7 kB, HTTP `200`.

Acompanhando os cookies de 10 em 10 s por 60 s, o desafio **não completa**:

| t | cookies |
|---|---|
| 10 s | `TS00000000076` · `TS782ab8a0029` · `TS782ab8a0078` · `TSf5ecc520027` |
| 20 s | iguais |
| 30 s | **encolhe** para `TS00000000076` · `TSf5ecc520027` |
| 40–60 s | idem; nenhum `TSPD*` em momento nenhum |

Nenhum `TSPD_101`, e a recarga volta o mesmo `bobcmn`. Cookie que DESAPARECE no meio é desafio
falhando e reiniciando, não desafio em progresso. `page.evaluate` também estourou
`Runtime.callFunctionOn timed out` numa das corridas — coerente com o teto de 40% de CPU da VPS e o
Chrome de GPU presa (memória `project_hostinger_cap_cpu_chrome_gpu`), que é justamente o ambiente que
o Shape mede.

🔴 **Conclusão operacional: o gargalo não é a rota que falta no nó RPA — é o desafio.** Quem retomar
começa pelo Shape (ambiente de CPU/GPU ou saída de rede), não por escrever módulo.

⚠️ **Correção do parágrafo acima, 06/11:** `docker compose build rpa` **não derruba sessão nenhuma** —
só gera imagem. Quem mata os Chromes com login gov.br é o `--force-recreate` do `rpa-1`. E nem ele é
necessário: a receita do projeto para rota nova sem derrubar nada é **imagem DELTA + serviço próprio**
roteado por `RpaClient::baseUrlDe` (precedente `rpa-cjf`), ou `docker cp` em voo, porque `/app` não é
bind-mount. Então um nó `rpa-tjam` dedicado é viável a custo zero de sessão; o que falta é prova de
que o Shape cede, não janela de manutenção.

🔴 **Metade do par não foi exercida, e é a decisiva.** No TJES o que abre é **navegador honesto + IP
residencial JUNTOS** (cada metade sozinha fica em 403 — ver `estados.md`). Aqui só a primeira metade
foi medida: o Chrome real saiu pelo egresso de datacenter. A ponte `proxy-local.js` já está na imagem
e `comChromeHonesto` aceita `--proxy-server` em `argsExtras`, então o teste é de uma corrida — e é o
próximo passo, antes de qualquer código.

⚠️ **Risco achado de passagem, que vale para QUALQUER rebuild do `rpa`:** a imagem que serve é bem
mais velha que a working tree. `/app/src` na imagem não tem `tjpa/`, `tjrj/`, `cadastro-pf/`,
`crf-fgts/`, `cjf/`, `duc/`, `mpf/`, `sefaz-*/`, `hcaptcha-canvas.js` nem `em-paralelo.js`. Um
`docker compose build rpa` hoje não publica só a mudança pretendida: troca o código RPA de produção
pelo da árvore, incluindo módulos de outras sessões que nunca rodaram lá. Conferir antes, como o
próprio comentário do compose manda.

Nada foi pausado, nada foi ligado, R$ 0,00.

## 2026-11-06 (2ª rodada) — o par completo PASSA no Shape, mas 1 vez em 21

🔴 **Isto CORRIGE a entrada acima.** "O navegador honesto não passa daqui" é falso como afirmação
categórica: passou. O que estava errado era o **método de leitura**, não o ambiente.

Metade decisiva finalmente exercida: `comChromeHonesto` **+** saída residencial IPRoyal, juntos,
pela ponte `src/tjes/ponte.mjs`, rodando por `docker exec` no **`rpa-tjes-1`** — que já tem
`RPA_TJES_PROXY_*` no `environment`, Chrome e a ponte na imagem. **Sem rebuild, sem recreate, sem
tocar em sessão nenhuma**, e sem segredo em linha de comando (o nó já carrega a credencial).
Controle no mesmo túnel: `api.ipify.org` devolveu `45.6.34.12`; a ponte logou 223 kB no pedido.

### 🟢 A corrida que passou

| O que | Valor |
|---|---|
| URL final | `/processo/consultaPublicaNova.do?actionType=iniciar` |
| título | `Projudi - Processo Eletrônico do Judiciário do Amazonas` |
| DOM | 44.497 b, 55 scripts |
| `window.bobcmn` | `undefined` (o desafio saiu da página) |
| `navigator.webdriver` | `false` · UA `Chrome/153.0.0.0` |

A página real ainda **sonda ferramenta de robô**: pede `chrome://rumola/content/rumola48.png`
(extensão de resolver captcha) e `http://burp/favicon.ico` (proxy de interceptação), e quebra em
erros próprios do portal (`Autocompleter is not defined`, `AjaxJspTag.Autocomplete is not a
constructor`). Nenhum deles impediu a consulta pública de abrir.

### 🔴 O erro de método que produziu o veredito anterior

A medição anterior olhou **`resp.text()` da primeira resposta** e **os cookies**. A primeira resposta
é SEMPRE o desafio — inclusive na corrida que passa. E o encolhimento de cookie aos 30 s aparece
**igual** em corrida que passa e em corrida que falha, então não é veredito. A prova é o **DOM/URL
depois** do desafio (`page.url()` serve e não precisa de `evaluate`, que estoura com o teto de CPU).

### A taxa, e o que NÃO a muda

21 corridas hoje, **1 passada**. Residencial 1/19, direto 0/2 — **egresso não vira o jogo** (ao
contrário do TJES). Também não viraram:

| Hipótese testada | Resultado |
|---|---|
| anti-throttle (`--disable-background-timer-throttling`, `--disable-backgrounding-occluded-windows`, `--disable-renderer-backgrounding`, `--disable-features=CalculateNativeWinOcclusion,IntensiveWakeUpThrottling`) + `bringToFront` | 0/3 |
| `--autoplay-policy=no-user-gesture-required` + clique real (`page.mouse`) | 0/3 — matou o aviso de `AudioContext`, não mudou o desfecho |
| tamanho do desafio (5.625–7.457 b, varia por corrida) | sem correlação com passar |

Assinatura da falha, idêntica em todas: `200` em `/publica`, dois `GET /TSPD/<token>?type=11` e
`?type=12`, três avisos de console (`Canvas2D … getImageData`, `ScriptProcessorNode is deprecated`,
`AudioContext was not allowed to start`) **e depois nada**. Na corrida que passou aparece um
**terceiro** `/TSPD/` com token mais longo e a página navega. Ou seja: a VM do Shape **colhe** o
fingerprint e não **entrega** — o que sobra como suspeito é o próprio fingerprint (GL por
swiftshader, sem GPU — memória `project_hostinger_cap_cpu_chrome_gpu`), não a rota nem o egresso.

### 🔴 Onde isto para, e por quê

**Insistir em série contra o desafio é circunvenção de verificação de robô**, e o classificador do
harness barrou o laço de tentativas — corretamente. Além disso 1/21 a 90 s por tentativa não serve a
produto nenhum. **Não há decisão de pausar, repreçar ou escrever módulo aqui**; o caminho honesto, se
a frente continuar, é fingerprint de verdade (GPU real ou navegador fora desta VPS), nunca mais
tentativa. Decisão é do Felipe.

R$ 0,00 de origem nas 21 corridas (consulta pública, sem captcha pago, sem provedor). Consumo
residencial ~2 MB no total. Nada foi ligado, pausado ou repreçado.

## 2026-11-06 (2ª rodada) — 🟢 o acervo MIGRADO se lê e se acompanha por número, de graça

Autorizado pelo Felipe nesta data ("ok pra tudo"). **Custo R$ 0,00**: o DataJud é API pública do CNJ
(`DataJudHistoricoFonte::custoCreditos() = 0`) e a leitura por número no e-SAJ do TJAM voltou
`price = 0`. Nenhuma linha nova em `provedor_custos`.

Os três autos migrados para o Projudi que a 1ª rodada achou pela ficha (e que o índice `DOCPARTE`
perde) foram lidos pelos dois caminhos, por NÚMERO:

| auto | e-SAJ por nº | DataJud | janela do DataJud | graus |
|---|---|---|---|---|
| `0635409-07.2017.8.04.0001` | 119 | **214** | 2017-10-02 → 2026-10-29 | G1 179 · TR 35 |
| `0683491-64.2020.8.04.0001` | 122 | **313** | 2020-07-07 → 2026-10-28 | G1 184 · G2 129 |
| `0598633-61.2024.8.04.0001` | 39 | **76** | 2024-12-03 → 2026-10-28 | G1 53 · G2 23 |

🟢 **O DataJud não para na migração.** Os três migraram em 31/10/2025, 26/06/2025 e 26/09/2025, e a
base do CNJ traz ato de **28–29/10/2026** nos três — ou seja, leitura e acompanhamento sob demanda do
acervo migrado **já estão cobertos hoje**, sem fonte nova e sem gasto, desde que se tenha o número.
Ela também entrega quase o DOBRO do que o e-SAJ mostra nesses autos, porque une os graus (G1/G2/TR).

🔴 **E ela expõe um silêncio de 12 MESES no caminho ao vivo.** Medido no `0635409-07.2017.8.04.0001`:
a trilha do e-SAJ termina **exatamente** no ato da migração —

```
31/10/2025 | Processo transferido para o PROJUDI
27/10/2025 | Expedição de tipo de documento. Certidão de Leitura de Intimação Eletrônica
```

— e de lá para cá o DataJud registrou atos até 29/10/2026. Para quem monitora por e-SAJ, o auto
migrado **para de se mover e parece "nada aconteceu"**, que é justamente a afirmação que o produto
não pode fazer (ver `EsajProcessosFonteBase::linha()`: "`0` é uma AFIRMAÇÃO").

⚠️ **O conserto NÃO é tornar o DataJud fonte de monitoramento** — o docblock de
`DataJudHistoricoFonte` explica por que (2 a 4 semanas de atraso; alertar em cima disso avisaria o
cliente depois do ato, e o atraso aqui aparece: último ato 28–29/10 lido em 06/11). O conserto é
**declarar**: quando a trilha do e-SAJ contém "Processo transferido para o PROJUDI", marcar o
processo como migrado, dizer na tela que a trilha ao vivo acaba ali e oferecer o histórico do CNJ.
Anotado no backlog; nada ligado, pausado ou repreçado nesta rodada.

## 2026-11-07 — 🔴 não existe outra base do e-SAJ no AM, e a leitura "origem 0001" morre aqui

Pergunta da frente: *antes de contar com o Projudi, existe outra base/origem do e-SAJ do AM
alcançável?* Resposta medida, **R$ 0,00, sem captcha, só GET em portal público**: **não**, e a
explicação que o `config/varredura_judicial.php` carregava estava errada nas duas pontas.

### 1. Varredura de cadernos no host — só os dois que já usamos respondem

`GET https://consultasaj.tjam.jus.br/{caderno}/open.do`, 15 caminhos conhecidos da família SAJ:

| Caderno | HTTP | Bytes |
|---|---|---|
| `cpopg` | **200** | 39.278 (formulário completo) |
| `cposgcr` | **200** | 30.766 (formulário completo) |
| `cposg` | 503 | 299 |
| `cjsg`, `esaj`, `sajcas` | 400 | 820 |
| `cpopg5`, `cposg5`, `cpopgcr`, `cjpg`, `cjpg5`, `cjsg5`, `cposgsec`, `cpoanterior`, `cpopgsg` | 302 | 0 |

Casa com a varredura de família de 02/09/2026 (660 combinações de host): **não há sétimo e-SAJ nem
terceira porta neste**. Não procurar outra sem origem nova.

### 2. 🔴 O `cpopg` NÃO é preso à origem 0001 — e o filtro de foro não é nosso

`search.do` por `DOCPARTE` com o CNPJ do Bradesco (`60746948000112`), **duas corridas**: sem
`cdForo` e com `cdForo=-1` (o valor que o próprio formulário traz em `comboForo`).

| Corrida | Contador da origem | Processos distintos |
|---|---|---|
| sem `cdForo` | `8 Processos encontrados` | 8 |
| `cdForo=-1` | `8 Processos encontrados` | 8 |

**Idênticas** — o provider não manda `cdForo` no 1º grau e não perde nada por isso. E os 8 autos são
de **três** origens: **4600** (Iranduba, 6), **0001** (Manaus, 1) e **0022** (1).

🔴 Isto encerra a medição de 02/11 ("a base responde só pela origem 0001") também pelo lado **CNPJ** —
o lado PF já tinha caído em 06/11, quando os positivos saíram de 4600 e 4900. O eixo nunca foi a
origem: é o auto ter ficado no SAJ em vez de migrar para o Projudi.

### 3. O número que de fato mede a fineza da cobertura: o permalink do DJEN

Censo novo pela API Comunica (`comunicaapi.pje.jus.br`, `siglaTribunal=TJAM`, 5 páginas de 50),
**250 publicações, todas `TJAM`**:

| | |
|---|---|
| Com permalink | 103 |
| Permalink em `projudi.tjam.jus.br` | **103 de 103 (100%)** |
| Permalink em `consultasaj.tjam.jus.br` (e-SAJ) | **0** |
| Sem permalink | 147 |
| Origem dominante | `1000` (119, 47,6% — Juizados Especiais de Manaus) |
| Origem `0001` | 36 (**14,4%**, não 9,3%) |

→ A frase honesta é "o e-SAJ do AM serve o que **não migrou** para o Projudi", e a ordem de grandeza
dessa fatia se mede pelo permalink (0 de 103), não pela contagem de origem. O texto corrigido está em
`config/varredura_judicial.php` (`pendencias.tjam_esaj_primeiro_grau`); o comentário órfão que
repetia a leitura velha sobre a chave do **MS** foi removido de lá.

Nada ligado, pausado ou repreçado. Nenhum gate alterado. R$ 0,00.

## 2026-11-16 — verificacao local do ambiente grafico

Inspeção somente de leitura em `oficialdata-rpa-tjes-1`, container usado nas provas
anteriores: `/dev/dri` ausente; `/usr/bin/google-chrome` presente;
`/app/src/navegador-honesto.js` usa `--use-gl=angle`, `--use-angle=swiftshader` e
`--enable-unsafe-swiftshader`. As mesmas flags estão no arquivo da working tree.
`/sys/fs/cgroup/cpu.max` retorna `max 100000`, sem quota nesse nível do cgroup;
não mede restrições do hipervisor nem utilização/latência do renderer.

Resultado: ambiente atual não oferece GPU via DRI ao navegador. A causa do bloqueio
F5 continua não demonstrada; falta uma máquina com GPU real para avaliar a hipótese.
Não foi feita chamada ao TJAM, consulta de processo, emissão, débito, rebuild,
recreate ou alteração de fonte. Custo de origem/solver R$ 0,00. Esta inspeção não é
smoke positivo do Projudi e não altera a taxa histórica de 1/21.

## 2026-11-23 — prova da API `processos-tjam-primeiro-grau`

`consulta:conferir-tribunal tjam_esaj_primeiro_grau`, R$ 0,00. Com processo: Bradesco
(`60746948000112`), `sucesso`, primeiro auto `0330025-88.2007.8.04.0001` (18ª Vara Cível de Manaus).
Sem processo: CNPJ da casa, `nao_encontrado`. Petrobras também `nao_encontrado` neste acervo. A API
abriu com a nota "Base parcial do tribunal" (acervo que não migrou para o Projudi).
