---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, trf1, pje, smokes]
---

# TRF1 — ledger de provas (append-only)

[Visão geral](README.md) · [Contrato do PJe 1.x](pje-consulta-publica.md)

Todas as provas abaixo custaram R$ 0 (consulta pública sem captcha). CPF de pessoa física não é
registrado aqui.

## 2026-10-16 — sonda (madrugada, R$ 0)

- PJe 1.x (Seam/RichFaces 3.3.3) nos dois graus; hCaptcha presente e desligado (`if (false)`).
- IPv6 do host → página "PJe indisponível" (1.984 b); IPv4 responde.
- `actionUrl` do A4J com `\x2D` no `jsessionid`: sem decodificar, `400` da borda.
- Conjunto mínimo de campos montado à mão → zero resultados; campos lidos do `fPP` → resposta real.
- Teto 30, os mais antigos, sem paginador; filtro de data de autuação vale e o teto vale depois dele.
- Bisseção por data, Energisa MT (`03.467.321/0001-99`), 1980–2026, 1º grau: **321 processos
  distintos em 33 buscas, 410 s**, nenhum dia saturado (antes: 30). INSS: 30 num único dia (parcial).

## 2026-10-16 — capturas e falha diurna (10:42–10:50, R$ 0)

| Busca | Resultado |
|---|---|
| 1º grau, CNPJ Energisa, setembro/2026 | "Falha na transação" (`dao.sgbd.error`) em ~60 s, 2 de 2 |
| 1º grau, CNPJ Energisa, sem data | idem, ~61 s |
| 1º grau, CPF sem processo | vazio legítimo ("Sua pesquisa não encontrou…"), 15 s |
| 2º grau, CNPJ Energisa, 2026 | 15 processos, 2 s |
| Número (1º e 2º grau) | < 1 s |

A falha devolve a mesma tabela vazia do vazio legítimo, só que sem a frase — por isso o provider só
afirma zero com a frase.

## 2026-10-16 — prova técnica pelo provider (`Trf1PjeProvider`, 11:2x–11:41, R$ 0)

| Caso | Resultado |
|---|---|
| Número 2º grau `1004895-11.2026.4.01.0000` (agravo, originário `.0000`) | `sucesso` em 1 s: grau 2, 21 movimentações (slider, 2 páginas), polos ativo/passivo |
| Número 1º grau `1080004-50.2025.4.01.3400` (ação popular) | 1ª leitura `retry` (bug: Datascroller volta sem o total — consertado em `0cbd426a`); 2ª leitura `retry` por lentidão da origem (ficha ganhou 3 tentativas em `33fc622b`); depois `sucesso` em 47 s e em 9 s: 125 movimentações (9 páginas), partes 28/45, MPF em outros interessados |
| CPF de parte autora da mesma ação (controle positivo) | `sucesso` em 1 s: relação com `1080004-50.2025.4.01.3400`, grau 1, 2 buscas |
| CNPJ Energisa, dia (11:36) | `sucesso` parcial em 278 s, 32 buscas: **278 processos no 2º grau** (partição além do teto); 1º grau inteiro pendente (3× "Falha na transação"), declarado no aviso de relação parcial |
| Filtro OAB (medido, não vendido) | SP141621 → 1 (o esperado); MG56543 no 2º grau → 30 (teto); `MG56543-A` (com a letra) → zero nos dois graus |

Pendente: repetir o CNPJ Energisa de madrugada para provar o 1º grau grande pelo provider (a sonda
já provou a bisseção no 1º grau: 321 em 33 buscas).


## Canário de entrada e sessão pública — 16/10/2026

- [x] TRF1: dois alvos de formulário independentes por grau, GET IPv4 em `ConsultaPublica/listView.seam`, form fPP/campos de documento e ViewState, marcador executarReCaptcha com if(false). Se o CAPTCHA for reativado ou o formulário mudar, reprova contrato, sem tentar solver. A expectativa de leitura depende de `consultas.providers.trf1_pje.habilitado`; quando ausente/desligada o vigia ignora esses alvos sem declarar recuperação ou apagar incidente. Código já registrado por outra frente; em16/10 14:47 UTC o app de produção não resolve essa configuração e pronta() é falso. A tentativa inicial do canário retornou CONFIGURACAO_INVALIDA, sem chamar a origem; recon anterior com URL não resolvida não prova indisponibilidade remota. Canários agora aguardam habilitação pela frente responsável, sem mudança de config/gate nesta auditoria. Contrato testado com fixture existente, sem novo HTTP externo TRF1 ou prova pelo produto.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.

## 2026-10-16 — validação pela plataforma, sem liberar (R$ 0)

Decisão do Felipe: nada liberado (nem janela de admin) antes de validar na própria plataforma. Rodado
no banco de teste, pelo motor real (`ProcessarConsultaJob` + persistência + tela do lote renderizada
como usuário), origem real:

| Caso | Resultado |
|---|---|
| CPF de controle (PF) | 2 s; card Positiva, 1 processo, instância 1º grau, classe/assunto/última movimentação; processo gravado (grau 1) |
| CNPJ Energisa (dia) | 273 s; 278 processos gravados (2º grau), aviso de relação parcial (1º grau pendente) |
| Visual (claro/escuro, 1280 e 390 px) | legível nos dois temas; achou "Partes: Partes: …" na linha da relação e o aviso de parcial só no fim do card — consertados em `e17d911a`: ativo/passivo por polo e chip "278+ processos" |
| Monitoramento por número (teste de integração) | `VarreduraProcessos` acha o TRF1 pelo `4.01`, abre a ficha do 2º grau, grava fonte, grau, classe e 21 movimentações com a data certa |

Texto genérico da plataforma "Movimentações: não servidas pela origem nesta consulta" aparece nas
linhas da busca por parte (a ficha não é aberta de propósito; o histórico vem ao monitorar por número)
— mesma frase do TJMT/TJBA; não alterado aqui.

## 2026-10-16 — por número nos dois graus (R$ 0)

`1002368-87.2025.4.01.3600` (Energisa, tarifa): `sucesso` em 4 s com DUAS instâncias — 1º grau
(procedimento comum, 64 movimentações, última em 16/04/2026) e 2º grau (apelação, 31 movimentações,
última em 15/10/2026). Antes, a busca por número parava no 1º grau e o monitoramento perderia a
apelação.

## 2026-10-16 — janela de admin e prova pelo produto (R$ 0)

`trf1_pje_processos` liberada em `fontes_publicas_liberadas` + `fontes_janela_admin` (OK do Felipe,
commit `52cc4ccc`); `config:cache` em app/scheduler/workers, workers reciclados (PIDs novos). Runtime
em app e worker: `pronta`, em janela, `TribunalRouter::cobre(4.01)` = true.

| Prova | Resultado |
|---|---|
| Lote admin #986 (Energisa, participante criado na conta admin) | concluído; Positiva, chip "278+ processos", aviso de relação parcial (1º grau pendente de dia), R$ 0 cobrado |
| Visual #986 (claro/escuro, 1280 e 390 px) | ok — partes por polo, instância, última movimentação |

Próximo: abertura ao cliente com OK do Felipe; re-prova do 1º grau grande de madrugada agendada.

## 2026-10-16 — abertura ao cliente (R$ 0)

OK explícito do Felipe. `trf1_pje_processos` retirada de `fontes_janela_admin`; `config:cache` em
app, workers, worker-api e scheduler; workers reciclados (PIDs novos conferidos). Runtime em app e
worker: fora da janela; para usuário comum (não admin) `JanelaFonte::liberadaPara` = true e
`pronta()` = true. A re-prova de madrugada do 1º grau grande segue como registro, não como gate.

## 2026-10-16 — canário dos dois graus (21:4x, R$ 0)

O vigia marcava `http_trf1_1g`/`http_trf1_2g` como `INDEFINIDO` desde 14:47 UTC, mesmo depois de o
gate ser ligado. Com o GET do formulário reproduzido: `200`, 48.338 b com `</html>` em 0,2 s, e a
conexão presa aberta, então a leitura seguinte estoura o `read_timeout` e o canário caía no catch
genérico. O bloco "Canário de entrada" acima (14:47) descreve o estado anterior à habilitação.
Consertado em `cdcd2acc` (o que chegou só aprova se provar o contrato inteiro; corte antes é
`ERRO_REDE`). Medição real depois do conserto: 1º e 2º grau `VIVO`, 10,2 s cada. Só o GET do
formulário, sem POST nem alvo.

## 2026-10-17 — re-prova de madrugada, CNPJ Energisa pelo provider (03:07–03:15, R$ 0)

`Trf1PjeProvider`, `somente_relacao`, CNPJ `03.467.321/0001-99`, janela 1960-01-01 → 2026-10-17.
Saída em `.superpowers/sdd/2026-10-16-trf1-pje-processos/prova-energisa-madrugada.json` (local).

| Campo | Valor |
|---|---|
| status | `sucesso` (relação parcial, com aviso) |
| tempo | 482 s (prazo 480 s esgotado) |
| buscas | 33 de 40 |
| total | 308 instâncias, 294 CNJ distintos (14 nos dois graus) |
| por grau | 1º grau 30 · 2º grau 278 |
| pendentes | 1º grau 1993-05-26 → 2026-10-17 · 2º grau 1960-01-01 → 2014-04-09 |

**O 1º grau grande não fechou de madrugada.** Os 30 do 1º grau são os mais antigos (amostra de 1992
e 1999, execução fiscal e cumprimento de sentença). A pendência começa exatamente no meio da janela
(1960-01-01 + 12.198 dias = 1993-05-25), o que bate com esta sequência: janela inteira no teto (30),
metade recente sem resposta nas 3 tentativas, metade antiga respondida. O script não guarda a
mensagem da falha: dizer que foi "Falha na transação" é inferência pelo padrão de 16/10, não medida.
O tempo gasto no 1º grau tirou do 2º a parte antiga (mesmos 278 de 16/10, agora com 1960–2014
pendente). A sonda crua da madrugada de 16/10 (janela inicial 1980, sem o provider) tinha fechado o
1º grau: 321 processos em 33 buscas, 410 s.

Veredito do motor correto (parcial declarado, nunca ausência). Limite declarado na ficha segue
valendo também de madrugada. Fonte já aberta desde 16/10. Este registro não muda gate, oferta nem
preço.

## 2026-10-25 — conferência local das partes e da localização (sem consulta externa)

- Leitura dos 8 processos TRF1 ativos no banco: todos tinham `ativo/passivo`; nenhum era reconhecido na lista. Após a correção de `PolosProcesso`, os 8 têm parte ativa/passiva reconhecida. Sem regravação ou reconsulta.
- Ficha com logo TRF1, PJe, grau, foro/vara e consulta pública no host do grau salvo sob `/consultapublica`. Testes dos dois graus integram as 16 regressões aprovadas/212 asserções de partes/localização e tabela.
- Chromium com HTML sintético/rede interceptada: TRF1 em 1440/390/320, claro/escuro, foco/hover/alternância e sem overflow/erro JS; evidências em `assets-privados/partes-localizacao-20261025/`.
- Custo de origem/solver/cliente: R$ 0. Esta conferência não amplia a homologação judicial.

## 2026-11-01 — disponibilidade local após liberação do preset CNPJ

Leitura do runtime/`integracao_statuses`: `pronta=true`, gate habilitado, mas estado `fora`
automático pelo canário do formulário de 2º grau (ERRO_REDE desde 19:20, detectado às
22:40:46 UTC). Catálogo e seletor excluem a fonte; prova histórica segue na matriz do kit.
Nenhuma nova consulta ao TRF1, solver, débito, reset de disjuntor ou mudança de gate.

## 2026-11-01 — revisão documental para kit judicial (sem consulta externa)

Metadados locais confirmam `trf1_pje_processos` entre as fontes por documento do roteador.
Leitura da prova de 17/10 corrigiu a ficha: re-prova de madrugada já executada, ainda parcial
(308 instâncias/294 CNJs). Não é nova homologação, nem prova de cobertura criminal integral.
Custo de origem/solver/cliente: R$ 0; nenhuma chamada externa ou alteração comercial.


## 2026-11-01 — revisão documental do controle PF

Prova do provider e plataforma de 16/10: um processo de 1º grau pelo CPF de controle autorizado. Não promove prova por número do 2º a descoberta CPF nesse grau. Referências históricas apenas, sem reproduzir artefato ou nova chamada; preset PF e estado de saúde preservados.

## 2026-11-02 — publicação autorizada do preset CPF

A ampliação do preset a CPF foi autorizada em02/11/2026, mas TRF1 permanece excluído pela saúde automática atual. Prova histórica não reabre o disjuntor. Não houve consulta, reset manual de saúde ou ampliação de prova para outros graus.

Referências: [contrato PJe](pje-consulta-publica.md) e [provas](smokes.md). Bootstrap/catálogo/Blade verificados sem HTTP; nenhuma nova consulta, emissão, solver ou gasto. Este registro comprova a publicação, não novo smoke positivo da origem.

## 2026-11-13 — de volta à venda pela API JSON do PJe 2.x (R$ 0,00)

`Trf1PjeProvider` reescrito do `RichFacesPje` para `GET {pje1g|pje2g}-consultapublica.trf1.jus.br/consultapublica/api/v1/processos`
(relação, `size=300`) e `/v1/processos/{token}/dados|poloAtivo|poloPassivo|outrosInteressados|movimentacoes`
(ficha). Partição por data mantida. Canário trocado para a mesma API (número zerado → vazio íntegro).
Workers reciclados (PIDs novos conferidos), canário `VIVO` nos dois graus às 05:03 UTC e a fonte
voltou a `operacional` pelo próprio canário. Nenhum solver, nenhuma chamada paga.

| Prova (provider direto, egresso de produção) | Resultado | Tempo |
|---|---|---|
| Número `0002893-29.2001.4.01.3600` | `sucesso`, 2 instâncias com ficha: 2º grau (28 movimentações) e 1º grau (56), a mais recente por último | 1,2 s |
| CNPJ da casa `63112970000107` | `nao_encontrado` nos dois graus | 0,2 s |
| Energisa MT `03467321000199` | **347 processos** (157 no 1º, 190 no 2º) em 2 buscas, sem pendência | 0,6 s |
| INSS desde 13/11 | 40 no 1º grau, 0 no 2º, sem pendência | 47,5 s |

Antes, no leitor 1.x: Energisa 321 processos em 33 buscas e 410 s.

🔴 **Duas armadilhas achadas na prova real, ambas corrigidas com teste:**

1. **O fim do período é EXCLUSIVO na origem** (compara com a meia-noite). Energisa, 2º grau:
   `[11/02, 11/02]` = 0, `[11/02, 12/02]` = 1 (autuado 11/02 14h03), e
   `[1960, 11/02]` + `[11/02, 14/11]` = 176 + 14 = **190, o total exato**. Na primeira corrida do
   INSS, toda janela de um dia voltou 0 e o provider declarou cobertura completa — "nada consta"
   falso. Agora a origem recebe `[de, ate + 1)`.
2. **Chamada longa atravessava a reserva do 2º grau.** INSS desde 11/11: buscas de ~85 s no 1º grau,
   a última começou perto do prazo, a consulta foi a 498 s e o 2º grau ficou sem busca (declarado
   pendente, mas inútil). Agora só começa chamada que termina antes do prazo, contando o `timeout`.
   Na mesma corrida: dia 12/11 do 1º grau deu HTTP 500 três vezes na origem (pendente) e o dia 11/11
   bateu o teto de 300 num dia só (pendente) — litigante de massa no recente não cabe, e é declarado.

⚠️ **PF pela API nova ainda não foi provada por CPF de controle** — a prova PF de 16/10 é do 1.x. A
busca por `documento` é o mesmo parâmetro para CPF e CNPJ; a prova fica para a rodada de CPFs de
controle (pedido de autorização à parte).

## 2026-11-13 — CPF provado na API nova, nos dois graus

Parte PF de apelação publicada no DJEN por gabinete de desembargador (`1002049-44.2019.4.01.3305`):
a busca pelo CPF devolveu **o mesmo CNJ nos dois graus** (a ação de improbidade no 1º e a apelação no
2º) e mais uma apelação. 1 s, R$ 0,00. Fecha a pendência PF da seção anterior.

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.

## 2026-11-13 — teto de 300 por dia: classe não divide o INSS (R$ 0,00)

Cinco GETs na API pública (CNPJ do INSS, dia 12/01/2026, egresso de produção): data com hora → `400` (`LocalDate`); 1º grau dia inteiro 300/88 s; só Juizado Especial Cível 300/90 s; só Procedimento Comum Cível 32/90 s; 2º grau dia inteiro 300/10 s; só Apelação Cível 63/9 s. `classeJudicial` casa por trecho, sem diferenciar maiúscula. Divisão por classe descartada (README, seção de 13/11). Sem alvo pessoal, solver ou cobrança.

## 2026-12-02: separado por grau (R$ 0)

CNPJ de controle `03467321000199`, `somente_relacao`. Branch `claude/grau-tjmt-trf1`: `trf1-pje/primeiro-grau` 157
processos, 1 busca, 0,4 s; `trf1-pje/segundo-grau` `retry` em 9,1 s ("não respondeu a nenhuma janela"). Código em
produção (`trf1-pje/processos`) no mesmo minuto: 157 no 1º grau e o 2º grau inteiro pendente. GET direto ao
`pje2g-consultapublica.trf1.jus.br/consultapublica/api/v1/processos`: 403.

## 2026-12-20 — Segundo grau na busca nacional

Às 19h21 de Brasília, um GET público sem documento para
`https://pje2g-consultapublica.trf1.jus.br/consultapublica/api/v1/config/codigo-tribunal`
devolveu HTTP 403, HTML e `cf-mitigated: challenge`. A consulta direta segue em manutenção.

Às 19h35, o `PdpjProvider` da branch usou a sessão oficial existente do CNJ para consultar o CNPJ
institucional do INSS, no tribunal `401`, com teto local de duas páginas. Ambas responderam HTTP 200.
O total declarado de 3.993.234 abrange **todos os graus**. Entre as 200 linhas lidas, 14 da primeira
página e 21 da segunda tinham tramitação no TRF1 em segundo grau. A conferência independente das
tramitações coincidiu com os 35 CNJs distintos normalizados. Origem PDPJ, `relacao_parcial=true`,
`relacao_limitada=true`, `nada_consta=false`. Custo R$ 0,00, sem emissão ou pedido real da Ficha.

Provas locais com respostas simuladas confirmaram a composição de CPF e CNPJ, a devolução da parcela
sem resposta, a recusa da API avulsa sem cobrança, o aviso de cobertura no PDF da Ficha e a distinção
entre os 30 itens do cartão e o total confirmado. O PDF sintético da Ficha teve cinco páginas,
com 35 processos, origem e alerta de relação parcial na primeira página. A prova real não mediu
o acervo completo nem o CPF.
