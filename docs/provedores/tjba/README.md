---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, tjba]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJBA — memória de cobertura

Em 15/12/2026, a busca por documento foi confirmada nos dois graus da Consulta Pública 2.x.
Em 16/12, a divisão por autuação ficou provada nos dois graus (100 CNJs da Coelba em cada) e a
busca por número CNJ abriu a ficha completa nos dois. A pesquisa direta por OAB voltou vazia
para uma inscrição com mais de 50 processos no último ano.

- [x] **20/12/2026** A carteira do Jurídico e o monitoramento usam o nome da Militância no PJe 2.x
  e só aceitam a contribuição do PJe com a inscrição confirmada em ficha. A cobertura da BA
  segue parcial. A [prova BA25510](smokes.md#2026-12-20--carteira-ba25510) identificou diferença
  entre a grafia histórica e a recente. A carteira passou a priorizar as habilitações da janela
  de 12 meses. A escolha foi confirmada localmente. Ainda falta um positivo ao vivo com a
  [nova regra](sistemas.md#carteira-oab-no-pje-2x).

## 🟢 07/11/2026 — SAJ consistente nos dois graus, Projudi com CNPJ, eproc com documento na ficha

Três limites declarados caíram, e um defeito de cobrança foi achado no caminho.

🟢 **SAJ por documento é REPETÍVEL, e o 2º grau tem seu primeiro positivo.** 5 CNPJs × 2 corridas no
1º grau: **10/10 idênticas** (positivos de 24, 3 e 1; dois `retry` que são timeout de 45 s, o teto de
volume de sempre). No 2º grau, `16164741000148` devolveu **3 processos**, repetido — o que supera o
texto de `pendencias` "falta positivo documental neste grau". R$ 0,00.

🔴 **Uma chamada da SAJ serve os DOIS graus.** `TjbaSajProvider` monta `cpfCnpj/{doc}` igual para os
dois; só o filtro `sistemaOrigem` difere. O mesmo CNPJ trouxe **24 SAJPG + 3 SAJSG na mesma
resposta**, e cada fonte descartava as linhas da outra **sem publicar o número**. Corrigido: o
positivo agora declara "a mesma relação traz ainda N processo(s) fora do acervo desta fonte".

⚠️ **O rótulo "histórico" fica.** 10 fichas abertas do CNPJ de 24 processos: **0 com movimento em
2025+**, o mais recente é 22/07/2021, distribuições de 1988 a 2020. `FonteAcervoHistorico` continua
descrevendo a fonte, e a SAJ segue fora de monitoramento e de vigilância — mas isso é eixo DIFERENTE
da descoberta do kit, que é config e não lê a interface.

🟢 **A ficha do eproc BA publica o documento, mascarado pela própria origem** (`100.**********` para
o CPF alvo, `29.9**************` para o CNPJ do INSS). A relação continua só com nome; a ficha tem
`partes_documentos`, e o `FichaParser` já o conservava. R$ 0,08.

🟢 **Projudi BA tem CNPJ positivo — duas vezes, R$ 0,04 cada, identidade pela própria origem.**
EMBASA **12.478 processos ativos em 446 páginas**; Bradesco **17.239 em 616**. Supera o "positivo
NOMINAL" que o contrato tinha. PJ no kit de varredura segue **não ligado** — decisão do Felipe.

🔴 **E o smoke achou um defeito de cobrança: as duas corridas passaram dos 600 s de job desta fonte**
(625 s e 708 s), com UM captcha já pago e nada a entregar. O provider ganhou teto de tempo
(`tempo_max_s`, 700 s) + 300 s de `orcamento_job.extra_por_fonte`, e estourado ele PARA antes da
próxima página e declara o recorte com os números da origem.

🔴 **O buraco da partição do PJe tem número — e o número é JANELAS, não N processos. Medido nos dois
graus, porque grau não herda limite.** 1º grau (R$ 1,56): 514 entregues, **32 janelas** de
**20/03/1987 a 06/11/2026**. 2º grau (R$ 1,60): 437 entregues, **31 janelas** de **13/01/2007 a
06/11/2026** — o buraco recursal começa em 2007 porque o acervo é mais novo. O tamanho em processos é
**indeclarável pela origem** nos dois: o portal corta TODA contagem em "somente os 50 primeiros", e a
raiz devolveu `50` em alvos de 514 e 437 — qualquer "faltam N" daí seria invenção. As janelas também
não "falharam": nunca foram buscadas (orçamento de captchas), e culpar o tribunal por um limite nosso
seria afirmação falsa. Subir o teto não resolve: o corte em 50 impede a conferência de soma que a
partição usa como critério de completude.

🟢 **Certidões, 5 modelos PJ reconferidos de ponta a ponta em 07/11** (antes a prova era de 18/09),
R$ 0,00 e sem linha em `provedor_custos`: cível, falência, criminal, criminal 2º e juizado cível, com
PDF oficial, validade uniforme de 30 dias e QR de conferência. Achado de contrato: o QR tem **três
formatos**, um por instância, e o **juizado não usa o sufixo `E`** na numeração. ⚠️ Falta certidão
POSITIVA com relação populada — os 5 PDFs são de alvo limpo. Os 9 modelos PF seguem com a prova de
18/09 (a origem exige RG e nome da mãe).

🔴 **PF no SAJ 2º grau é ESTRUTURALMENTE impossível, e os zeros não eram ausência de recurso.** O
grau não publica documento de pessoa física em superfície nenhuma — 11 fichas SAJSG trazem 12 CNPJs
inteiros e **zero CPF**, nem mascarado. Contraexemplo que fecha a dúvida: há parte PF que a própria
origem nomeia como RÉ num auto SAJSG (lido por número, 50 movimentos, e presente na relação por OAB),
e nenhum eixo por pessoa devolve aquele auto para ela. O grau entra na varredura como **PJ apenas**.

[Provas](smokes.md#2026-11-07-12ª-rodada--a-saj-é-consistente-por-documento-e-o-2º-grau-tem-seu-primeiro-positivo)
· [eproc](smokes.md#2026-11-07-13ª-rodada--a-ficha-do-eproc-ba-publica-o-documento-e-a-origem-já-o-entrega-mascarado)
· [Projudi CNPJ](smokes.md#2026-11-07-14ª-rodada--cnpj-positivo-no-projudi-da-ba-e-o-smoke-achou-um-defeito-de-cobrança)
· [buraco do PJe](smokes.md#2026-11-07-15ª-rodada--o-buraco-da-partição-do-pje-ba-tem-número-e-o-número-é-32-janelas-não-n-processos)

## 🟢 PF por documento HOMOLOGADA no PJe, nos dois graus — 06/11/2026

`tjba_pje_segundo_grau` devolveu o auto esperado por CPF; `tjba_pje_primeiro_grau` devolveu três
autos de um mesmo titular. Isto **supera**, para estas duas capacidades, a revisão de 01/11 que as
mantinha "sem admissão automática até prova documental específica".

🔴 **Custo corrigido em 07/11/2026 — a linha anterior dizia "R$ 0,00 em 6 chamadas `tjba_pje` e 2
`tjba_projudi`" e isso era falso.** As 6 linhas `tjba_pje` existem em `provedor_custos` (ids 2900,
2901, 2902, 2904, 2905, 2906) e somam **R$ 1,76**, porque o PJe do TJBA cobra captcha Tencent
(`custoCreditos()` = R$ 0,04) e a partição por datas paga UM por fatia: a id **2902 sozinha custou
R$ 1,56** (39 captchas, orçamento quase esgotado — `max_buscas_particao` é 40) e **nada daquela
resposta foi salvo em arquivo**. Com as 2 `tjba_projudi` (R$ 0,08), a id 2903 (`cli:esaj:smoke`,
R$ 0,04) e o eproc, o TJBA custou **R$ 2,44** em 06/11. Fonte de R$ 0,00 neste tribunal é só a SAJ.

🟢 **O PJe do TJBA imprime o CPF das partes na relação**, e o JSON cru do `--salvar` o traz inteiro.
A identidade do alvo passa a ser confirmada pela ORIGEM, e o alvo PF do estado se colhe do próprio
acervo — sem busca de CPF por nome e sem risco de homônimo.

⚠️ **O PJe 1º responde por documento só na era PJe:** auto de 2008 abre por NÚMERO com 87
movimentações e dá 0 por documento; os três positivos são todos `8xxxxxx`. Número e documento são
índices diferentes — a mesma leitura que o TJAM produziu nesta data.

🟢 **PF por documento no Projudi 1º passa a ser VENDÁVEL — guarda corrigida no fim de 06/11.**
Aqueles `retry` **não eram a origem**: era guarda nossa. Por documento o Projudi 1º **devolve
positivo** (1 auto, `0241834-44.2024.8.05.0001`, `status: Positiva`), o que supera o "CPF positivo
ainda sem prova" do contrato; o caminho vendido abre a ficha, e a guarda "sequência contínua desde 1"
descartava o achado inteiro (`processos: 0`) sobre **premissa falsa** — a ficha traz 130 eventos
CONTÍNUOS do 14 ao 143, e a origem simplesmente não publica os 13 primeiros. Decisão do Felipe em
06/11: exigir só **contiguidade**, deixar o menor ser > 1 e **declarar o recorte**
(`eventos_nao_publicados: 1..13`, `janela_movimentacoes`, `eventos_janela`), em vez de jogar o
positivo fora. Contrato novo em [sistemas.md](sistemas.md); isso também encerra o `retry` que virava
pendência e queimava captcha pago em loop. Nenhum gate ligado, nenhum preço mexido.
[Provas](smokes.md#2026-11-06-4ª-rodada--cpf-positivo-no-projudi-1º-e-a-guarda-da-ficha-não-entrega).

🟢 **`tjba_saj_primeiro_grau` HOMOLOGADA por documento, PJ E PF, no fim de 06/11 — R$ 0,00.** Caiu com
ela a frase "nenhum positivo por documento saiu da SAJ em data nenhuma": 2 CNPJs (4 e 1 processos) e
3 CPFs (1 cada) deram `sucesso`. A chave estava na própria ficha — `{id}/detalhes` **imprime o
`cpfCnpj` da parte**, e `TjbaSajProvider::partes()` o descartava, que é por que faltava "alvo cujo
documento a origem publique". `retry` segue sendo litigante massivo (Amil, Banco Original), não saúde.
⚠️ A origem oscila: o CNPJ de 4 processos devolveu `nao_encontrado` minutos depois — negativa da SAJ é
leitura do momento, não veredito. 🟢 **Em 06/11 metade dessa oscilação virou código:** o provider
chegava a `nao_encontrado` por DOIS caminhos e a fonte traduzia os dois como `Negativa` + `nada_consta`
— o HTTP `204`, em que a origem declara vazio, e o HTTP `200` cuja relação esvazia no filtro
`sistemaOrigem`. O segundo afirmava ausência sobre uma busca em que o tribunal LISTOU o documento (os
processos existem, em outro sistema dele). Agora esse caso devolve **`INDETERMINADO`** com a contagem
da relação, na mesma regra do `documento_nao_indexado`; o `204` segue sendo Negativa de verdade, com
guarda de regressão. O que resta de oscilação é a origem alternando o próprio `204`, e isso continua
sendo leitura do momento. 🔴 Conservar o `cpfCnpj` no parser está em DECISÃO no backlog, porque
a mesma ficha traz RG, nome da mãe e endereço de terceiro.
[Provas](smokes.md#2026-11-06-7ª-rodada--a-saj-entrega-por-documento-pj-e-pf-e-a-chave-estava-na-própria-ficha).

⚠️ Esta frase era "Segue sem homologação PF, e não é veredito de ausência: `tjba_saj_segundo_grau`" —
**vencida em 07/11/2026**: PF ali não é lacuna pendente, é impossibilidade medida (o grau não publica
documento de PF), e o PJ do grau foi homologado. Ver a seção de 07/11 no topo.

🟢 **`tjba_eproc_primeiro_grau` HOMOLOGADO por documento (PJ) no fim de 06/11.** Duas chamadas pagas,
R$ 0,04 cada: o `retry` da 4ª rodada era o leitor de captcha, não a origem (nosso CNPJ devolveu
`nao_encontrado`/Negativa, leitura limpa), e o CNPJ INSS `29979036000140` devolveu **35 processos**,
página 1 de 1, com classe, órgão, autor e advogado por linha. ⚠️ **PF segue sem prova:** os autores
são PF baianos, mas a relação publica nome e não documento, e resolver CPF por nome está barrado.
⚠️ **PF do eproc foi homologada depois, na 11ª rodada de 06/11**, e em 07/11 ficou medido que a
**ficha** publica o documento mascarado pela origem (prefixo de 3 dígitos) — a ressalva acima vale só
para a RELAÇÃO.
[Provas](smokes.md#2026-11-06-6ª-rodada--eproc-1º-lê-o-retry-anterior-era-só-ocr).
Nenhum gate foi alterado. [Provas](smokes.md#2026-11-06--pf-por-documento-homologada-no-pje-nos-dois-graus).

🟢 **Remedido no fim de 06/11: a SAJ NÃO está degradada — o `retry` é teto de volume.** Alvo esparso
responde (`nao_encontrado` para dois CPFs e para o nosso CNPJ) e a relação por **OAB** devolveu
**133 processos** no 1º grau, R$ 0,00. Quem dá `retry` é litigante massivo (Bradesco, EMBASA), nos dois
graus — o que [sistemas.md](sistemas.md) já registrava. Tomar o CNPJ do Bradesco como *controle de
saúde* foi o erro de método das duas leituras anteriores. Então os zeros PF da manhã **são legíveis**:
significam documento ausente do acervo SAJ servido.

⚠️ **Mas a caixa continua aberta:** nenhum positivo **por documento** saiu da SAJ em data nenhuma —
só por OAB, nome e número. A relação por OAB traz 120 nomes PF com ocorrência conhecida, **sem
documento** (e no `normalizado` as partes vêm achatadas em string; usar o `raw`); resolver CPF pelo
nome foi barrado como dado pessoal de terceiro. Falta parte cujo documento a própria origem imprima,
ou alvo autorizado. ⚠️ `tjba_projudi_primeiro_grau` e `tjba_eproc_primeiro_grau` **cobram R$ 0,04**:
sem `--permitir-paga` o comando recusa, e com a flag a corrida foi barrada como transação real — sem
medição nova hoje.
[Provas](smokes.md#2026-11-06-3ª-rodada--o-retry-da-saj-é-teto-de-volume-não-origem-degradada).

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `endereco`, `RG`, `orgao_expedidor`, `nacionalidade`, `nome_mae`.

Nove modelos PF; inventário/interdição/eleitoral 2º/juizado criminal são exclusivos PF. Nome/endereço informados não são validação cadastral. Veredito vem de situacao, não da lista vazia; ambos os polos ou degradação passiva devem ser declarados. Modelo criminal PF de juizado não valida o ramo PJ defeituoso.

Prova revisada: Contrato registra PDFs PF dos nove modelos em 18/09/2026, sobre alvo limpo. Relações populadas de PF e completude não comprovadas; eleitoral 2º pode ser positivo sem relação de processos.

Referências: [contrato dos modelos](../../verticais/advocacia/certidoes-distribuicao-tjba.md), `TjbaDistribuicaoFonteBase` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Eproc 1º tem CPF autorizado com vazio explícito, sem positivo; sua competência delegada não é o acervo estadual. A resposta SAJ unificada 204 não homologa positivo por grau. PJe 1º/2º têm positivos CNPJ, e Projudi nominal não confirma identidade CPF. As seis capacidades PF ficam sem admissão automática até prova documental específica.

Referências: [sistemas e contratos](sistemas.md) e provas deste ledger. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

**Certidões CNPJ — revisão 01/11/2026:** `TjbaDistribuicaoFonteBase`, provider
`tjba_certidoes`, modelos separados por natureza/instância/juizado. Portal é estadual e
pede ambos os polos; fallback passivo deve declarar o recorte. 1º/2º/juizado são acervos
distintos; `situacao` é veredito e lista vazia não o substitui. Identidade/natureza do PDF
conferidas; documento de juizado cível não valida juizado criminal. Validade medida 30 dias.
Contrato em [sistemas](sistemas.md), provas no [ledger](smokes.md). Complemento independente;
lista derivada de certidão não comprova carteira integral nem bloqueia busca quando negativa.

**Kit CNPJ, 01/11/2026:** `tjba_eproc_primeiro_grau` é candidato pelo positivo INSS de
34 processos em 03/10 (SP), com ficha 29/29 eventos. Recorte restrito ao piloto de competência
delegada previdenciária em Santo Antônio de Jesus; recursos seguem ao TRF1. Contrato em
[sistemas.md](sistemas.md#contrato-eproc-medido), prova no [ledger](smokes.md).
Não confundir com a carteira estadual nem com SAJ histórico, cujo positivo CNPJ segue pendente.
Seleção depende do catálogo/gates/preço da conta; kit desabilitado e sem nova chamada externa.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **BA**.

## Onde retomar

Há eproc, PJe, Projudi, SAJ histórico e listas derivadas de certidões; não tratar o tribunal como um sistema único. O contrato tem entregas posteriores ao antigo bloqueio da busca PJe por documento/OAB: consultar suas atualizações e o código antes de repetir a pendência. Eproc é piloto de competência delegada; SAJ é histórico. Homologação de carteira integral continua distinta da existência dessas fontes. Certidões e processos têm pendências próprias.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjba-eproc — contrato](sistemas.md) · [smokes](smokes.md)
- [certidoes-distribuicao-tjba.md](../../verticais/advocacia/certidoes-distribuicao-tjba.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

Atualizado em 07/11/2026. Três de quatro fechados; o que falta está nomeado, não em aberto genérico.

- [x] **Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.** eproc 1º, PJe
  1º e 2º, Projudi 1º, SAJ 1º e 2º, mais a família de certidões. Projudi recursal e eproc 2º **não
  existem** no tribunal (recursos do eproc vão ao TRF1), o que é cobertura, não lacuna.
- [x] **Homologar as buscas por documento, com limites e identidade.** 11 de 12 capacidades
  (fonte × PF/PJ) provadas; a 12ª — PF no SAJ 2º — é **impossibilidade medida**, não pendência. Os
  limites estão com número: buraco da partição do PJe nos dois graus, teto de volume da SAJ,
  paginação do Projudi, recorte de eventos do Projudi, corte em 50 do portal PJe. Eixos número, OAB
  e nome também exercitados.
- [ ] **Homologar as certidões por tipo/grau/PF/PJ, com PDF, prazo e custo.** 5 modelos PJ
  reconferidos em 07/11 (PDF, validade 30 d, QR, R$ 0). **Falta:** certidão POSITIVA com relação
  populada (exige alvo PJ de porte médio — EMBASA e Bradesco estouram o limite de 6.000 do portal) e
  os 9 modelos PF, que a origem só emite com RG e nome da mãe do alvo.
- [x] **Registrar lacunas e próximo passo.** Pendências nomeadas acima e em
  [`docs/backlog.md`](../../backlog.md); três decisões comerciais do Felipe listadas lá.

## Log

- 20/12/2026 — A carteira retoma a Militância por página e por lote. O progresso identifica
  cada grau do PJe e as leituras parciais. O comando `tjba:processos` exige `--permitir-paga`
  nos sistemas que podem cobrar captcha, inclusive por número.

- 2026-12-16: PJe 2.x: divisão por data provada no 2º grau; número CNJ e ficha provados nos dois graus; filtros
  `nomeParte`, `nomeAdvogado` e `OAB` reconhecidos pela API; filtro OAB vazio (BA25510: 0) e o nome da mesma
  advogada com 50+, então OAB sai pelo nome ([smokes](smokes.md)).

- 2026-12-15 — Divisão por autuação no PJe 2.x dos dois graus com prioridade recente, teto de captchas e retomada pelo botão “Completar”. Prova na origem dos filtros de data pendente.

- 2026-12-15 — PJe 1º/2º migrado em código para Consulta Pública 2.x, com Tencent dinâmico e ISP no 2º grau. Pendentes o smoke autorizado e a homologação de paginação e ficha na nova origem.

- 2026-11-22 — SAJ sem resposta deixou de custar até 241 s na busca nacional: o 2º grau não chama a API quando o 1º acabou de ficar sem resposta no mesmo documento (mesma URL `cpfCnpj/{doc}`, marca de 120 s no cache, desfeita na primeira resposta) e o SAJ saiu do auto-retry (`consultas.retry.auto.por_fonte` = 0, env `CONSULTAS_AUTO_RETRY_TJBA_SAJ`): 0 resgates em 14 falhas medidas. Timeout de 45 s mantido (é o teto de volume dos smokes de 10/11). Testes em `TjbaProcessosTest`.
- 2026-11-16 — Projudi 1º grau consertado e de volta à busca nacional: sessão e captcha pela residencial (ticket preso ao IP) e vazio reconhecido como `nao_encontrado` ([smokes](smokes.md#2026-11-16--projudi-1º-grau-volta-à-busca-nacional-o-vazio-e-o-ticket-de-outro-ip)).
- 2026-10-20 — Monitoramento por número: `80…` passa ao PJe (eproc só `5…`); sete processos PJe da conta u583 tinham ido ao eproc em 19/10 e terminado "sem resposta". PJe achou o primeiro no smoke pago; contrato em [sistemas](sistemas.md), prova em [smokes](smokes.md#2026-10-19--roteamento-por-número-u583).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
