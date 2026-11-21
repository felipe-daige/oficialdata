---
status: em-andamento
atualizado: 2026-11-08
owner: OficialData
tags: [produtos, monitoramento-processos, eproc, tjmg, tjrj, trf6, cobertura]
---

# eproc direto — a segunda família de leitura própria

- [x] 08/11/2026 — Troca PJe → eproc no TJMG revalidada com `ativo/passivo` → `embargante/embargado`: proteção existente não gera alteração cadastral. Diff legado deixa de fabricar polos vazios; caso 17080 no [ledger TJMG](../../provedores/tjmg/smokes.md#2026-11-08--falso-alerta-legado-de-partes-processo-17080). Sem alteração de transporte, gate ou consulta externa.

> Irmã do [`esaj-direto.md`](esaj-direto.md), e o caminho escolhido para crescer cobertura depois
> que o PJe saiu do projeto em 2026-09-14. **Esta expansão adicionou TJAC/TJMS (1º e 2º graus) e TJSE (1º grau) em 2026-10-01.**

## Por que só e-SAJ e eproc

Decisão do Felipe, 2026-09-14: *"não quero mais PJe, vem só coisa velha; quero só e-SAJ/eproc, esse
tipo de fonte oficial rica e confiável"*. A medição que a sustenta é de 2026-09-11 — a consulta
pública do PJe entrega no máximo **30 processos** por documento, os mais ANTIGOS, sem página
seguinte e sem avisar que cortou.

O contraste, no mesmo dia e no mesmo tribunal (TJMG):

| | PJe (saiu) | **eproc** (entrou) |
|---|---|---|
| processos por documento | 30, os mais antigos, corte silencioso | **1.000**, corte DECLARADO na página, 824 de 2023-2025 |
| busca | CPF/CNPJ | CPF/CNPJ **e OAB** |
| trilha | 15 eventos (janela declarada) | **inteira** — 64 e 135 eventos, do 1 ao último |
| prazo | ❌ não extraível | ✅ **escrito no evento**, com data inicial e final |
| documentos públicos | ❌ | ✅ sem login |
| custo | R$ 0,00 | ~R$ 0,015 (um captcha por consulta) |

## O que está no ar

| fonte | tribunal | grau | host | proxy |
|---|---|---|---|---|
| `trf6_eproc_processos` | TRF6 (`4.06`) | 1º | `eproc1g.trf6.jus.br` | BR |
| `trf6_eproc_segundo_grau` | TRF6 (`4.06`) | 2º | `eproc2g.trf6.jus.br` | Chrome honesto, sem conta; F5 medido em 2026-10-05 |
| `tjmg_eproc_primeiro_grau` | TJMG (`8.13`) | 1º | `eproc-consulta-publica-1g.tjmg.jus.br` | **dispensado** |
| `tjmg_eproc_segundo_grau` | TJMG (`8.13`) | 2º | `eproc-consulta-publica-2g.tjmg.jus.br` | **dispensado** |
| `tjrj_eproc_primeiro_grau` | TJRJ (`8.19`) | 1º | `eproc1g.tjrj.jus.br` | **dispensado** · nó fixado · Turnstile |
| `tjrj_eproc_segundo_grau` | TJRJ (`8.19`) | 2º | `eproc2g-cp.tjrj.jus.br` | **residencial obrigatório** · Turnstile |
| `tjac_eproc_primeiro_grau` | TJAC (`8.01`) | 1º | `eproc1g.tjac.jus.br` | dispensado |
| `tjac_eproc_segundo_grau` | TJAC (`8.01`) | 2º | `eproc2g.tjac.jus.br` | dispensado |
| `tjms_eproc_primeiro_grau` | TJMS (`8.12`) | 1º | `eproc1g.tjms.jus.br` | residencial |
| `tjms_eproc_segundo_grau` | TJMS (`8.12`) | 2º | `eproc2g-download.tjms.jus.br` | residencial |
| `tjse_eproc_primeiro_grau` | TJSE (`8.25`) | 1º | `eproc1g-down.tjse.jus.br` | residencial |

Medido em 2026-09-14 do IP de produção (Hostinger/SP): 0,13 s no formulário, ~10 s na busca com
captcha. O TRF6 continua pelo proxy — a medição dele é de outro servidor e não foi refeita.

## TJRJ — a instalação que mudou três regras da família (2026-09-17)

Medido do IP de produção, sem proxy. CNPJ da Light (`60444437000146`): **1.000 processos** (teto
declarado, 989 de 2025). Ficha do `3029472-36.2024.8.19.0038`: 10 eventos na primeira tela, 14 no
`eventos=true`, com prazo escrito no evento. O `FichaParser` leu tudo sem mudança; o que mudou foi
o TRANSPORTE, em três chaves novas do portal — todas desligadas por padrão, então TRF6 e TJMG não
mudam de comportamento.

| chave | o que a origem faz | o que o `EprocProvider` faz |
|---|---|---|
| `captcha: turnstile` | `divInfraCaptcha` traz Cloudflare Turnstile (sitekey `0x4AAAAAABrT2I820M7cd07z`); não há `txtInfraCaptcha` | resolve pelo `CapSolver::resolverTurnstileSemProxy()` e posta `cf-turnstile-response` + `hdnInfraCaptcha=1` + `hdnInfraPrefixoCookie` |
| `fixar_no` | o host resolve para 3 IPs da AWS; **2 dão `403` de 199 bytes a tudo**, direto e pelo proxy residencial, e 1 atende — sempre os mesmos | descobre, a cada consulta, o nó que serve o formulário e fixa POST e fichas nele (`CURLOPT_RESOLVE`) |
| `ficha_exige_sessao` | o `hash` da linha, sem sessão, devolve o formulário; numa sessão que passou por QUALQUER captcha, abre (3 de 3 com hashes de outra busca) | guarda a sessão na instância; ficha sem sessão sai pela busca por número (1 token) e as seguintes reusam |

🔴 **O `403` NÃO é do IP.** A primeira medição (curl do host) alternava `200`/`403` e parecia bloqueio
de datacenter; o proxy residencial deu a mesma alternância. Só testando cada IP do DNS com
`--resolve` apareceu o padrão: 3/3 `403` em `52.67.232.154` e `54.233.109.247`, 3/3 `200` em
`54.232.102.20`. O nó é descoberto, não cravado — se o tribunal consertar os outros ou trocar este,
a consulta segue sem deploy.

🔴 **O Turnstile do TJRJ NÃO amarra o token ao IP**, ao contrário do da unificada do TJSP
(`CapSolver::resolverTurnstile()`, que exige proxy). Token resolvido pelo CapSolver sem proxy e
postado do nosso IP: aceito, em 3,4 s. A escolha entre os dois métodos é por portal e por medição.

⚠️ **Completar fichas no TJRJ custa um token por fatia, não zero.** `CompletarFichasProcessuaisJob`
passou a resolver o provider UMA vez por fatia (antes era um por ficha, o que no TJRJ pagaria um
Turnstile por ficha). E2E de 2026-09-17: fichas #2 e #700 da relação da Light abertas na sessão da
busca, `price 0`, 85 e 33 eventos, trilha completa.

### O 2º grau existe — e o "não existe" foi o host errado

🔴 A primeira medição do dia concluiu que o Rio não tinha 2ª instância: `eproc2g.tjrj.jus.br` devolve
`403` à consulta pública em todos os nós. **Aquele é o host de LOGIN.** Quem serve a consulta pública
é o **`-cp`** — `eproc1g-cp` e `eproc2g-cp` —, que é o endereço publicado pela própria InfoSimples
como origem do slug `tribunal/tjrj/processo-eproc`. Medir o host errado produz exatamente a frase que
uma origem fechada produziria, e é o mesmo erro que o TJSC (veto tirado da raiz do host, não do
caminho da consulta) já tinha cobrado.

E a trava do `-cp` é o INVERSO da do 1º grau:

| | `eproc1g` (login) | `eproc1g-cp` / `eproc2g-cp` (consulta pública) |
|---|---|---|
| do nosso datacenter | `200` no nó que atende (2 de 3 dão `403` de 199 b, do Apache) | **`403` de 520 b do balanceador** (`Server: awselb/2.0`) |
| pela saída residencial | — | **`200`**, formulário completo nos dois graus |

Por isso o 2º grau declara `via_proxy_residencial` e `pronta()` o exige: sem a saída residencial ele
só saberia dar `retry`. O 1º grau fica no host de login, DIRETO — sem banda de proxy e ~5× mais
rápido na medição; o `-cp` é o caminho alternativo se o tribunal fechar a consulta lá.

E2E do 2º grau (2026-09-17, CNPJ da Light): **1.000 processos** (teto declarado), fichas com câmara,
relatora e trilha completa (47 e 134 movimentações), R$ 0,01; ficha aberta depois na mesma sessão,
R$ 0,00.

**E as duas revendas saíram da prateleira** — `tjrj_processos` (legado, `600`) e
`tjrj_eproc_processos` (InfoSimples, relação sem movimentação), que apareciam como dois cards "em
manutenção". Mesmo desfecho da `tjmg_processos`. As classes seguem registradas.

Custo medido do e2e: busca por CNPJ R$ 0,01 (9,5 s, 2 fichas abertas), busca por número R$ 0,01
(35 eventos). Escada de preço igual à do TJMG.

## Implementadas e desligadas — TJAC, TJMS, TJSE (2026-10-01)

| fonte | host | saída | captcha |
|---|---|---|---|
| `tjac_eproc_primeiro_grau` / `_segundo_grau` | `eproc{1,2}g.tjac.jus.br` | direta | imagem |
| `tjms_eproc_primeiro_grau` | `eproc1g.tjms.jus.br` | residencial | Turnstile |
| `tjms_eproc_segundo_grau` | `eproc2g-download.tjms.jus.br` | residencial | imagem |
| `tjse_eproc_primeiro_grau` | `eproc1g-down.tjse.jus.br` | residencial · ficha só na sessão | Turnstile |

🔴 **Primeiro tribunal com DOIS sistemas lidos por fontes separadas.** TJAC e TJMS têm e-SAJ e eproc
com acervos diferentes; quem decide é o número (`FonteReconheceNumero`, `5…` e migrado → eproc), não a
ordem de registro. Detalhe, medição e o que falta para ligar:
[spec da expansão](eproc-expansao-2026-10.md#fase-2--resultado-2026-10-01).

## Como nasce a próxima

### RS e SC — implementados, não homologados (2026-09-20)

As quatro fontes dos dois graus estão registradas. Gates `EPROC_TJRS_{1|2}G_HABILITADO` e
`EPROC_TJSC_{1|2}G_HABILITADO` ficam **false**: RS respondeu 403 mesmo com User-Agent; SC entrega formulário com User-Agent
de navegador e Turnstile. POST por número/CNPJ e ficha foram homologados nos dois graus
após compatibilizar cookies `/consulta1g/` e `/consulta2g/`; falta CPF/acompanhamento. A sonda anterior sem esse
perfil não demonstrava bloqueio de IP. Contratos: [TJRS](../../provedores/tjrs/eproc.md) e
[TJSC](../../provedores/tjsc/eproc.md).

- [x] HTTP + CAPTCHA, configuração por grau, chave opcional `txtNumChave` e fallback público.
- [x] Chave recusada volta à consulta pública sem afirmar ampliação do histórico; custo soma
  as soluções tentadas. Grupo com chave é consultado por número para utilizá-la.
- [x] SC tem segunda porta HTTP `eprocwebcon/consulta{1|2}g`, sessão nova, sem repassar a chave.
  Nos três estados há também link assistido ao portal na prévia de cobertura.
- [x] Número retornado deve coincidir com o solicitado. HTML desconhecido não vira “nada consta”.
  Remover marca de janela exige sequência completa de eventos, não apenas presença do evento 1.
- [ ] Homologar captura real, limites, chave autorizada e acompanhamento antes de ligar.

**PR é outra família:** [SCMPP/Projudi](../../provedores/tjpr/scmpp.md), oficial e por número
CNJ, sem descoberta CPF/CNPJ. Nenhum DataJud, DJEN ou PJe nesta ampliação.

### Adicionar outra instalação

`EprocProcessosFonteBase` existe desde 2026-09-14, quando o TJMG virou a segunda instalação: até
ali o TRF6 carregava sozinho as três regras da família (config por GRAU, custo de captcha, teto
próprio). Fonte nova é:

1. uma entrada em `consultas.providers.eproc.portais.{tribunal}.{caderno}` — `url`, `app`,
   `via_proxy` e, quando medido, `teto_relacao`;
2. uma classe de ~40 linhas estendendo `EprocProcessosFonteBase` (chave, tribunal, caderno, estado
   por extenso, segmento CNJ, graus);
3. registro no `AppServiceProvider`, liberação em `advocacia.fontes_publicas_liberadas`, entrada na
   vitrine (`grupos.processual`), esfera, órgão, escada de preço e os 2 registros do
   `ResultadoDetalhePresenter` (ORDEM e SIGLAS).

⚠️ **`app` muda por instalação** (`/eproc`, `/eproc1g`, `/eprocV2`, `/consulta1g`…). O permalink do
DJEN entrega qual é; testar só `/eproc` produz `404` em cinco tribunais que estão de pé.

## As armadilhas desta família

🔴 **O teto não se herda por parentesco.** O TJMG corta em 1.000 e ESCREVE isso
(*"Serão listados apenas os 1000 primeiros registros"*); o TRF6 não tem teto declarado, porque
nenhuma busca dele chegou perto (61 processos no CNPJ medido). `tetoDaRelacao()` lê a config do
GRAU e devolve `null` quando ninguém mediu — relação chamada de limitada sem medição seria inventar
corte, e `FonteTetoDeRelacao` desliga a venda de páginas acima dele.

🔴 **A relação publica AUTOR e RÉU, e nós líamos só o número.** Até 2026-09-14 o card, a tabela do
lote e o comprovante saíam com "—" em partes, classe e órgão nas duas fontes eproc. A tabela da
origem tem `Nº Processo · Autor · Réu · Assunto · Último Evento`; hoje `EprocProvider` casa as
colunas pelo RÓTULO do cabeçalho — nunca por índice, que é a lição que o TRF2 já cobrou ao
randomizar até o nome dos campos. `Assunto` e `Último Evento` vêm vazios nos dois portais medidos, e
ficam mapeados assim mesmo: no dia em que a origem preencher, aparece sem release. É por serem
vazios que a linha, sozinha, não descreve processo nenhum — ver a armadilha seguinte.

🔴 **O prazo declarado tem um sósia que é feriado.** O evento da intimação escreve
`Data inicial da contagem do prazo: 09/09/2026`, e é dela que sai o `prazo_inicio_em`. Mas o mesmo
processo tem `Juntada de certidão - alteração do prazo - Motivo: FERIADO JUSTIÇA ESTADUAL em
14/08/2025` — com a palavra "prazo" e com data. Por isso o casamento é com a frase inteira. Ver
[`lacunas-cobertura.md`](lacunas-cobertura.md) §1.

🔴 **A lista é um ÍNDICE, e a ficha é o processo.** Medido no e2e de 2026-09-16: a CEMIG devolveu
1.827 processos e só **50** tinham conteúdo — os 25 por grau que a busca abre (`max_fichas`). Os
outros ficavam com "0 movimentações", que é indistinguível de processo sem andamento nenhum. O que
destravou isso foi outra medição do mesmo dia: o `hash` da linha abre a ficha **fora da sessão** da
busca (hash de dois dias antes, sem cookie, `200` com a capa inteira em 0,7 s). Ou seja, completar
**não custa provedor** — nenhum captcha é resolvido, `price` sai 0.

Por isso a busca continua devolvendo a lista na hora, e quem termina de ler é o
`CompletarFichasProcessuaisJob`: 1 ficha por segundo, em fatias de 200 (o worker mata em 600 s e o
`retry_after` é 1.000 s), re-despachando o resto. O endereço vem de `processos.extras['ficha_url']`,
colhido de graça na mesma resposta que trouxe autor e réu; o contrato é `FonteFichaCompletavel`.
Freio por env, sem deploy: `EPROC_COMPLETAR_FICHAS=false`.

🔴 **A fatia é contada em FICHAS e o worker mata por TEMPO — e foi isso que quebrou no TJRJ
(2026-09-17).** 200 fichas cabiam nos 600 s enquanto a ficha custava ~1,7 s (TJMG, leitura direta);
no 2º grau do Rio ela custa ~6 s (proxy residencial) e a mesma fatia pediria 20 minutos. O job
morria, o retry batia em `MaxAttemptsExceededException` e **o resto da fatia ia para lugar nenhum**:
2.190 processos ficaram com "0 movimentações", que na tela é indistinguível de processo sem
andamento. Pior, morrer no meio deixa a conexão com transação abortada e as fichas seguintes falham
em cadeia com `25P02` — o erro que aparecia no log escondia a causa.

Hoje o job tem ORÇAMENTO DE TEMPO (`completar_tempo_max_s`, 420 s): ao estourar, ele devolve o que
não leu para a frente da fila e re-despacha. E o acervo que já ficou para trás se recupera com
`php artisan processos:completar-fichas` (`--fonte=`, `--limite=`), que reenfileira por conta e por
fonte quem tem `ficha_url` e não tem `ficha_lida_em`.

⚠️ **Quem não tem `ficha_url` esse comando não alcança** — é o caso dos 1.000 processos do TJRJ
importados em 2026-09-07 pela revenda `tjrj_eproc_processos`, cuja relação nunca trouxe endereço de
ficha nem movimentação. Para eles o caminho é refazer a busca por CPF/CNPJ (uma consulta paga, que
traz a relação com os endereços) ou reler por número, que custa um Turnstile por processo.

🔴 **A trava é por PROCESSO, não por busca** — `extras['ficha_lida_em']`. Reconsultar a mesma parte
não remanda mil fichas ao tribunal: quem tem a marca é pulado, e quem atualiza processo já lido é a
varredura do monitoramento. A marca é gravada só na leitura completa, e substituiu o critério
anterior ("tem movimentação?"), que errava nos dois sentidos — ficha sem evento nenhum parecia
incompleta para sempre, e processo cuja ficha nunca abriu parecia pronto assim que uma varredura por
número trouxe trilha.

⚠️ **`extras` é a única coluna que a leitura rasa mescla por CHAVE.** Nas demais ela só preenche o
que está vazio; ali, não fazer isso escondia o `ficha_url` de todo processo que já tivesse qualquer
outro extra — 58 de 1.827 na busca da CEMIG receberam o endereço.

⚠️ **Completar não avisa ninguém.** Processo recém-descoberto não tem assinatura, e a primeira
leitura é linha de base — `PersistenciaProcessos` silencia. Terminar de ler o que já foi comprado
não é notícia nova. Smoke em produção (2026-09-16): `1000433-04.2025.8.13.0024`, `price 0`, **140
movimentações**, trilha completa.

🔴 **O mesmo número vive nas duas instâncias, e a linha não é a ficha.** E2E de 2026-09-16 (CEMIG):
78 dos 1.827 processos nasceram com "Dados alterados" na PRIMEIRA busca. Dois motivos, nenhum deles
mudança de verdade: (a) o recurso mantém o número, e no 2º grau quem recorre aparece como "autor" —
a busca dos dois graus roda junta e a segunda comparava a inversão com a primeira; (b) a linha da
relação diz `autor`/`reu` sem advogado para qualquer classe, a ficha diz `embargante` com advogado.
Hoje `PersistenciaProcessos` não compara leituras de graus diferentes, e a linha que ficou sem ficha
chega marcada `leitura_rasa`: num processo que já existe ela só preenche o que falta. Quando a ficha
abre, ela é a autoridade das partes e a linha perde `autor`/`reu` — somar as duas punha cada pessoa
duas vezes no polo.

🔴 **A mesma família serve DUAS telas, e ler uma só esvazia colunas inteiras.** O valor da ação saía
vazio em todo processo do TRF6 e do TJMG porque o padrão casava a tabela antiga
(`Valor da Causa:</label></td><td><label>…`), que é a da `consulta_unificada` do TJSP; as duas
instalações novas servem o bloco Bootstrap (`<strong>Valor da Causa:</strong> <span>…</span>`).
Hoje os dois padrões são tentados, na ordem. E o **foro** vazio tem outra causa: a capa do eproc tem
seis campos (número, autuação, situação, órgão julgador, juiz, classe) e nenhum deles é foro — a
comarca vem DENTRO do órgão (*"4ª Vara … da Comarca de Belo Horizonte"*), e é dali que ela sai.
⚠️ Nunca do número CNJ: o código de origem resolveria a comarca por tabela nossa e erraria
justamente no processo redistribuído. Onde o órgão não nomeia comarca (justiça federal, dividida em
seções), o campo fica vazio mesmo — e **`Controle` não existe no eproc**: é campo do e-SAJ.

🔴 **"Partes mudou" era quase sempre a LEITURA mudando, não as partes.** Na reconsulta da CEMIG
(2026-09-16) nasceram **1.145** alterações de polo numa noite — nenhuma real. A linha da relação
chama todo mundo de `autor`/`reu`; a ficha nomeia o polo pela classe (`exequente`, `requerido`,
`embargante`), lista litisconsorte e perito, e expande o `e outros` da linha. Três regras fecharam
isso, e valem para qualquer fonte:

1. **Conjunto de NOMES, não rótulo** (`PolosProcesso::nomesComparaveis`): alteração de partes só
   quando alguém SAI. Quem entra é leitura completando — o card mostra na hora, sem alarme.
2. **`e outros` é polo declarado incompleto** e não se compara, do mesmo jeito que `null`.
3. **Primeira leitura com trilha não gera alteração**: sem movimentação conhecida antes, a
   diferença é a leitura terminando. Mesma régua da `linha_de_base` que já silenciava o alerta.

O preço, aceito: litisconsorte genuinamente novo deixa de gerar alerta próprio. Mil alarmes falsos
ensinam o cliente a ignorar o alerta que um dia importa — o silêncio aqui é o defeito menor.

🔴 **Um assunto de 190 caracteres apagava o processo inteiro.** O eproc empilha a taxonomia toda do
assunto (*"Apuração de Irregularidade no Serviço Público, Processo Administrativo Disciplinar ou
Sindicância, Servidor Público Civil, DIREITO ADMINISTRATIVO…"*) e `processos.assunto` é
`varchar(180)`: o `QueryException` derrubava a TRANSAÇÃO, então não se perdia o assunto — perdia-se
o processo, com classe, partes, valor e 80 movimentações da mesma leitura. E sumia em silêncio: quem
chama trata falha de ficha como incidente isolado, e o processo ficava eternamente "sem conteúdo".
Hoje `PersistenciaProcessos::naMedidaDaColuna()` corta no tamanho da coluna antes de gravar. Achado
em 2026-09-17, no `5253996-89.2024.8.13.0024` — o ÚNICO de 1.827 que a completação não conseguia
ler, o que é a assinatura típica de dado que estoura limite.

🔴 **A célula de parte da ficha vem empilhada.** `- NOME (01.4****)`, quebra, `ADVOGADO  OAB`.
Guardada crua, a parte nunca casava com o cadastro e não batia com a linha da relação.
`FichaParser::parte()` a escreve na convenção do e-SAJ (`NOME Advogado: FULANO OAB`), que
`PolosProcesso::semAdvogados()` sabe cortar. A mesma tabela pode abrir um cabeçalho novo no meio
(`PERITO`): o rótulo vale a partir da linha que o declara, senão o perito entra no polo ativo.

## O que o eproc do TJMG e do TJRJ NÃO resolve

- **O `www4` clássico de Minas continua fora do alcance de qualquer um.** Ele responde 191 das 250
  publicações do censo de 2026-09-02, mas indexa por **comarca + número** — não por CPF/CNPJ
  (medido em 2026-09-14: `proc_pesquisa.jsp` dá `404`, `proc_resultado2.jsp` dá `401`, e o
  formulário da raiz só tem `comrCodigo`/`numero`). Não há busca por parte a construir ali, nem
  para nós nem para a InfoSimples.
- **TJMA, TJPE e TRF1 ficaram sem cobertura** quando o PJe saiu: os três rodam PJe e o eproc não os
  atende. É o buraco aberto pela decisão, e está registrado como tal.

## Testes

`tests/Unit/Advocacia/EprocTjmgTest.php` (contrato das duas fontes, teto, roteamento do
monitoramento e da vigilância) · `EprocTjrjTest.php` (Turnstile, nó que recusa, sessão reaproveitada
e refeita, prateleira, roteamento — fixtures reais em latin-1) · `tests/Unit/Captcha/CapSolverTurnstileTest.php` · `EprocTrf6Test.php` (charset latin-1, trilha completa, captcha
escondido no textarea, colunas da relação, fichas da relação, parte limpa, perito) ·
`tests/Feature/Monitoramento/PersistenciaProcessosTest.php` (outra instância e leitura rasa não viram
alteração) · `CompletarFichasTest.php` (fila, fatia, gate por env, trava por conta, um captcha por fatia no TJRJ) ·
`tests/Feature/Monitoramento/ClassificadorMovimentacaoTest.php` (prazo declarado, feriado que não
vira prazo, precedência do e-SAJ).

## `parte_consultada` — a coluna que o eproc não estampa (2026-09-20)

O e-SAJ ganha de graça: a relação dele **escreve** o documento consultado em cada linha
(`Interessado: Instituto Nacional do Seguro Social - Inss`), e `Esaj\ProcessoParser` só copia para
`parte_consultada` / `parte_consultada_polo`. O eproc publica os polos (`exequente`, `executado`,
`autor`, `reu`…) e cala sobre qual deles foi procurado.

Como `EprocProcessosFonteBase` herda do e-SAJ, `parteConsultadaDaLinha()` lia um campo que o
pipeline eproc nunca produzia: **as cinco fontes em produção entregavam sem a coluna** que responde
"meu cliente processa ou é processado?" — a pergunta que o docblock do e-SAJ chama de "a que faz
alguém comprar a pesquisa". O relatório descarta coluna vazia, então nada aparecia quebrado.

| peça | papel |
|---|---|
| `EprocProcessosFonteBase::params()` | acrescenta `alvo_nome` aos params do e-SAJ |
| `Eproc\ParteConsultada` | decide QUAL polo é o alvo |
| `EprocProvider::consultar()` | envelopa `executar()` e carimba o resultado no raw |

O wrapper existe porque `executar()` sai por sete caminhos (ficha endereçada, ficha na sessão, um
processo, relação, fallback público…): uma linha em cada `return` deixaria algum de fora, em
silêncio, que é o próprio defeito sendo consertado. Do raw em diante nada muda — `linha()` já
sabia ler os dois campos.

🔴 **Casa por nome, e só aqui isso é seguro.** O documento das partes vem mascarado (`(01.4****)`),
então não serve de chave. O que autoriza o nome é o que já se sabe: o alvo **é** parte por
construção, porque foi o documento dele que trouxe a linha. A pergunta não é "quem é essa pessoa?",
é "qual destes polos é o que eu já sei que está aqui?".

🔴 **Lista de tokens, não prefixo de string.** `TRANSPORTES SILVA` é prefixo de
`TRANSPORTES SILVEIRA`; em token o segundo elemento difere e a comparação morre ali. ⚠️ Tokens de
uma letra seguidos são fundidos, senão `S.A.` não casaria com `SA` — e a sociedade anônima é a
forma mais comum do lado que a Receita publica.

🔴 **Empate não chuta.** Nome que casa em dois polos devolve vazio, como o `CnpjMascaradoResolver`
degrada para "não identificado": dizer que o cliente é o autor quando é o réu inverte o sentido do
processo. Ausência é recuperável; atribuição errada, não.

⚠️ O rótulo do polo sai em title-case a partir da chave (`reu` → `Reu`) e **perde o acento**:
`FichaParser::chaveDoRotulo()` já o removeu e o texto original não é guardado. Não há mapa
`reu => Réu` de propósito — o rótulo vem da origem, e nenhuma lista fixa cobre as classes todas.

**Medido** nos 2.000 registros do INSS no TJSC (2026-09-20): 1000/1000 no 1º grau (`Reu` 999,
`Executado` 1) e 863/1000 no 2º (`Reu` 507, `Autor` 356). Os 137 vazios do 2º grau são exatamente
as linhas em que o portal não nomeia o alvo. Testes: `tests/Unit/Advocacia/ParteConsultadaEprocTest.php`.

- 2026-10-05 — TRF6 2º ligado com transporte de navegação honesta; teto 1.000 medido, número com 16 eventos. [Contrato](../../provedores/trf6/eproc.md).

- 2026-10-06 — TJTO não usa o formulário padrão: EprocProvider delega ao contrato próprio gov.br, duas fontes com heartbeat por grau; [contrato](../../provedores/tjto/eproc.md). TJRS permanece desligado após 403 honesto.
