---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, trf1, pje]
---

# TRF1 — memória de cobertura

## Segundo grau por documento em 20/12/2026

- [x] A [busca nacional de processos](../../plataforma/api/relatorios.md) pode consultar o segundo grau
  pela reserva `pdpj_processos_trf1_g2` do [CNJ](../cnj/README.md). Com o PJe de primeiro grau no plano,
  a reserva só pesquisa o segundo. O pedido mantém o mesmo preço e a mesma referência.
- [x] No [controle institucional](smokes.md#2026-12-20--segundo-grau-na-busca-nacional), a amostra
  de 200 linhas confirmou 35 CNJs distintos no segundo grau. A relação é **parcial**.
- [ ] O acesso público direto segue em manutenção. O GET de configuração do PJe de segundo grau
  recebeu um desafio do Cloudflare (`403`). A API avulsa `processos-trf1-segundo-grau` continua
  recusando com código `602`, sem pedido nem cobrança. O retorno da origem exige nova prova pela API pública.

A API própria do PJe permite até 300 processos por janela de autuação e pode reunir mais de uma janela.
No retorno da API avulsa, `relacao_parcial` avisa que algum período não foi verificado. Esse teto da
origem é independente dos limites de detalhamento na Ficha.

A reserva exige sessão válida. O filtro `401` seleciona o tribunal e a tramitação precisa identificar
explicitamente `TRF1` e grau `2`. O provedor guarda a capa e o último ato, sem a sequência de movimentos.
O recurso mantém o CNJ de origem. A reserva atende CPF e CNPJ e não monitora um número de processo.
A certidão unificada da Justiça Federal é [outro serviço](../cjf/README.md).

A consulta percorre até 20 páginas de 100 linhas. Um negativo exige o vazio oficial da primeira
página ou a leitura integral da relação, com grau verificável e total coerente. Sem confirmação e com
lacuna, a fonte responde `retry`, sem cobrança. Com positivos, o resultado preserva os CNJs distintos
e sinaliza `relacao_parcial` e `relacao_limitada`. A reserva detalha até 100. Na Ficha, o cartão lista
até 30 por fonte, indica a quantidade encontrada e o laudo identifica a origem e eventuais lacunas.
Continua valendo a exposição comercial de cada canal. A reserva não abre uma API avulsa do PDPJ.

## Separado por grau — 02/12/2026

- [x] Decisão do Felipe (01/12/2026): consultas sempre separadas em 1º e 2º grau, cada uma cobrada. Fontes
  `trf1_pje_primeiro_grau` e `trf1_pje_segundo_grau`, APIs `processos-trf1-primeiro-grau` e `-segundo-grau`, na
  tela, na busca nacional e na API. `trf1_pje_processos` / `processos-trf1` saíram do registro; a classe é apagada
  no deploy seguinte.
- [x] Cada fonte lê só o seu grau, por documento (com o orçamento de buscas inteiro) e por número. O recurso que
  mantém o número é lido no monitoramento pela fonte irmã do outro grau (`acompanharOutroGrau`).
- [x] Medido com o código da branch, CNPJ de controle: 1º grau 157 processos em 0,4 s. O 2º grau não respondeu, e o
  código em produção também não (período pendente; GET direto ao `pje2g-consultapublica` devolveu 403). Separado, o
  2º grau sai `retry`, sem cobrar.
- [x] 03/12/2026: 2º grau **fora da venda** (decisão do Felipe), em `advocacia.fontes_em_manutencao`. O host segue `403` ao
  nosso servidor (GET direto) e a consulta do provider voltou `retry`, R$ 0. Sai da vitrine, do modal de busca e da busca
  nacional, onde o PDPJ de reserva (`pdpj_processos_trf1_g2`) cobre o grau; a API responde `602`, sem cobrar. O 1º grau segue.
- [x] 03/12/2026, 12h: remedido pelo nosso servidor. 1º grau `200` na API; 2º grau `403` com página de desafio do Cloudflare ("Just a moment..."), na raiz e na API. Não contornar; segue em manutenção.
- [x] Remedição em 20/12/2026 registrada acima. A manutenção continua.
- [x] 03/12/2026: o **1º grau também estava fora** desde 30/11: o canário do 2º grau (`http_trf1_2g`, 403) cobria as duas
  fontes por grau. Cada alvo passa a cobrir só o seu grau (`slugs`), e a `PortaDeVenda` devolve a fonte derrubada por um
  alvo que deixou de cobri-la no VIVO de quem a cobre. O 1º grau volta sozinho na primeira rodada verde depois do deploy.

## A SPA consome uma API JSON pública, sem captcha — 13/11/2026

Leitura do bundle Angular (só GET, R$ 0,00). `assets/env.js` publica `apiUrl` por grau —
`https://pje{1,2}g-consultapublica.trf1.jus.br/consultapublica/api` — e **não** define
`captchaEnabled`, então o cliente não pede captcha (o código suporta hCaptcha/reCAPTCHA v3 via header
`X-Captcha-Token`, se ligarem).

| Endpoint | Uso |
|---|---|
| `GET /v1/processos?page=N&documento=…&dataAutuacaoInicio=AAAA-MM-DD&dataAutuacaoFim=…` | relação; também `numeroProcesso`, `nomeParte`, `OAB`+`estadoOAB`, `classeJudicial` |
| `GET /v1/processos/{idProcesso}/dados` · `/poloAtivo` · `/poloPassivo` · `/outrosInteressados` · `/movimentacoes` · `/documentos` | ficha, paginada por `page` |
| `GET /v1/config/codigo-tribunal` | `"4.01"` — sonda barata para o canário |

Envelope `{status, code, messages[], result, pageInfo{current,last,size,count}}`; 30 por página e
**teto de 300** com aviso em `messages` ("somente os 300 primeiros"). O filtro de data funciona com
documento (sem documento a tela impõe janela de 12 meses). Medido pelo egresso de produção: CNPJ
sem processo 0,1 s; INSS no 2º grau 28,8 s (teto 300); INSS no 1º grau estourou 60 s sem janela e
levou 85 s numa janela de 7 dias (teto 300). `idProcesso` é opaco (não é o CNJ).

**Feito no mesmo dia:** `Trf1PjeProvider` portado para esta API (relação com `size=300`, uma chamada
por janela; ficha com `size=100` nas coleções), partição por data mantida, canário na mesma API pelo
número zerado. 🔴 O **fim do período é exclusivo** na origem — a consulta vai como `[de, ate + 1)`.
Fonte de volta à venda às 05:03 UTC pelo próprio canário. Provas e tempos no
[ledger](smokes.md#2026-11-13--de-volta-à-venda-pela-api-json-do-pje-2x-r-000). CPF provado na API nova nos dois graus
no mesmo dia (ledger).

### Dividir o dia por classe não resolve o teto de 300 — 13/11/2026

Medido de graça (só GET, CNPJ público do INSS, egresso de produção). A data é `LocalDate`: hora no
filtro devolve `400` ("Failed to convert … LocalDate"), então um dia não se divide por horário.
`pageInfo.count` também para em 300, então a origem nunca informa o total real. `classeJudicial` é
texto livre, sem lista de classes na SPA, e casa por trecho sem diferenciar maiúscula
(`juizado` = Juizado Especial Cível).

| 12/01/2026 | Resultado | Tempo |
|---|---|---|
| 1º grau, dia inteiro | 300 (teto) | 88 s |
| 1º grau, só `PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL` | **300 (teto)** | 90 s |
| 1º grau, só `PROCEDIMENTO COMUM CÍVEL` | 32 (4 na amostra do dia) | 90 s |
| 2º grau, dia inteiro | 300 (teto), 265 de Recurso Inominado | 10 s |
| 2º grau, só `APELAÇÃO CÍVEL` | 63 (23 na amostra) | 9 s |

Conclusão: no INSS, a classe dominante sozinha passa de 300 num único dia. Com cerca de 90 s por
chamada no 1º grau e orçamento de 480 s, a divisão por classe não fecha nenhum dia e não prova
completude, porque classe ausente da amostra fica invisível. Não implementada: o dia acima do teto
segue como pendência declarada, com limitação da origem.

## Consulta pública virou SPA: `listView.seam` responde 404 — 02/11/2026

A fonte está fora da venda desde 01/11 19:20 por saúde automática (`motivo_auto`: "Canário: teste de
porta TRF1 · formulário 2º grau: ERRO_REDE"). **Não é rede.** Medido hoje às 16:13 UTC, pelo egresso
de produção, sem POST, alvo ou solver:

| URL | HTTP |
|---|---|
| `pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam` | **404** |
| `pje2g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam` | **404** |
| `pje1g-consultapublica.trf1.jus.br/` | 302 → `consultapublica/ConsultaPublica/` |
| `consultapublica/ConsultaPublica/` | 200 |

O 200 da raiz entrega `<!doctype html>` com `<html lang="en" data-beasties-container>`,
`<base href="/consultapublica/ConsultaPublica/">` e `<title>Consulta pública · Processo Judicial
Eletrônico</title>`: a origem trocou o PJe JSF/Seam por uma **aplicação Angular**. Caminhos de
sondagem (`consultapublica/`, `login.seam`, `main.js`, `assets/config.json`, `api/processos`) devolvem
404 com corpo de ~28 KB — o fallback do index, não arquivo servido.

Consequência: o contrato do raspador morreu junto com o `.seam`. O canário acusa certo (o formulário
não existe mais) e **religar o disjuntor à mão não traz a fonte de volta**. Retomar exige ler o bundle
da SPA para achar a API JSON que ela consome e portar o provider, ou trocar o caminho pelo PDPJ.
Enquanto isso, as 13 UFs + DF ficam sem a camada federal no dossiê e no preset.

Nenhuma consulta, emissão, solver ou alteração de gate nesta medição; só GET de porta.

## Publicação do preset CPF — 02/11/2026

A ampliação do preset a CPF foi autorizada em02/11/2026, mas TRF1 permanece excluído pela saúde automática atual. Prova histórica não reabre o disjuntor. Não houve consulta, reset manual de saúde ou ampliação de prova para outros graus.

Referências: [contrato PJe](pje-consulta-publica.md) e [provas](smokes.md). Orçamento antes da cobrança e certidões independentes mantidos. Sem nova consulta de pessoa, emissão ou gasto nesta publicação.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **AC, AP, AM, BA, DF, GO, MA, MT, PA, PI, RO, RR, TO**.

## Onde retomar

**Preparação PF do kit, 01/11/2026:** controle positivo de 16/10 consta no provider e
na plataforma com um processo de 1º grau. Prova por número do 2º grau não amplia a prova
CPF para esse grau. [Ledger](smokes.md) e [contrato](pje-consulta-publica.md) preservam
partição/períodos pendentes e exclusão do legado físico. Instância de cada registro deve
ser distinguida dos dois graus atendidos pela fonte. Preset PF segue desligado e o estado
de saúde atual continua prevalecendo; nenhuma nova chamada ou reset de disjuntor.

**Disponibilidade no kit CNPJ — 01/11/2026:** prova histórica preservada, mas seleção atual
exclui `trf1_pje_processos`: estado publicado `fora`, origem `auto`, motivo do canário
“teste de porta TRF1 · formulário 2º grau: ERRO_REDE desde 01/11 19:20”, detectado às
22:40:46 UTC. Gate e `pronta()` continuam verdadeiros; não prevalecem sobre o disjuntor.
Verificação local de runtime sem HTTP/alvo, sem reabrir a fonte. Retomar pelo canário/saúde,
sem repetir busca CNPJ paga ou interpretar falha de rede como relação vazia.

**S4 da frente Mato Grosso (2026-10-16).** `trf1_pje_processos` — consulta pública do PJe 1.x, 1º e
2º grau, card único: busca por CPF/CNPJ com partição por data de autuação contra o teto de 30, ficha
e monitoramento por número (os dois graus). Prova técnica, validação pela plataforma e prova pelo
produto (lote #986) feitas — ver [smokes](smokes.md). **À venda desde 16/10/2026** (janela de admin
e abertura no mesmo dia, com OK do Felipe). Monitoramento por número acompanha o processo entre os
graus. **Próximo passo:** carteira por OAB e resolver a incompletude do 1º grau grande.
A re-prova de madrugada ocorreu em 17/10 e também terminou parcial: 308 instâncias/294 CNJs,
com períodos pendentes (ver ledger). Não repetir como tarefa ainda não executada.

Limites declarados: só o PJe (autos físicos ficam no processual legado, só por número); parte com
mais de 30 processos num mesmo dia sai parcial; de dia, parte muito grande no 1º grau pode estourar
o tempo da origem ("Falha na transação") — vira período pendente/retry, nunca ausência. Carteira por
OAB: o filtro responde (ver contrato), ainda não implementada.

## Documentos neste diretório

- [Contrato do PJe 1.x](pje-consulta-publica.md): transporte, busca, teto, partição, ficha.
- [Smokes](smokes.md): ledger das provas (R$ 0).
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Catálogo operacional](catalogo-operacional.md): chave, provider, `pronta()` e vitrine.

## Contratos, provas e contexto

- Certidão do TRF1: Unificada do CJF (`certidao_trf`), em `docs/provedores/cjf/`.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Conferir sistemas e graus: PJe 1º e 2º grau medidos; processual legado (autos físicos) fora, só por número.
- [ ] Homologar as buscas: número ✅ (1º e 2º grau), CPF ✅ (controle positivo), CNPJ grande — ver smokes; OAB medida, não implementada.
- [x] Certidões: cobertas pelo CJF.
- [x] Janela de admin e prova pelo produto (lote #986).
- [x] Abertura ao cliente com OK (16/10/2026).

## Canário de entrada

Os alvos de primeiro e segundo grau em [CanariosHttpPublicos](../../../app/Services/Rpa/CanariosHttpPublicos.php)
verificam separadamente o JSON de `/consultapublica/api/v1/processos` com o número de controle zerado.
A validação exige `status=ok`, `result=[]` e `pageInfo.count=0`.

### Contrato antigo do PJe 1.x até outubro de 2026

Alvos `http_trf1_1g` e `http_trf1_2g` no vigia compartilhado (`rpa:canario-publico` +
`JuntasSessaoVigia`, a cada 10 min; alvo saudável relido a cada 6 h). Só o GET IPv4 de
`ConsultaPublica/listView.seam` em cada grau, sem POST, alvo ou solver: exige `form#fPP`, o campo de
documento, o `ViewState` e o `executarReCaptcha` com `if (false)`. CAPTCHA religado ou formulário
mudado = `CONTRATO_ALTERADO`. Formulário aprovado não prova busca nem partição. Gate:
`consultas.providers.trf1_pje.habilitado` (desligado, o vigia ignora os dois alvos). Código em
`app/Services/Rpa/CanariosHttpPublicos.php`; provas sanitizadas da inclusão em
`assets-privados/saude-canarios-formularios-20261016/`.

A origem não fecha a conexão depois do `</html>`: a leitura espera o `read_timeout` (~10 s por grau)
e aprova pelo que chegou. Até `cdcd2acc` isso virava `INDEFINIDO` falso (16/10, 14:47–21:40 UTC).

## Log

- [x] 20/12/2026 — Confirmada a reserva do CNJ para o segundo grau na busca por documento. A API, o cartão e o PDF identificam resultados parciais.

- [x] 2026-11-02 — Consulta pública migrada para SPA Angular: `listView.seam` em 404 nos dois graus, raiz 200 com `base href`. Disjuntor automático correto; religar à mão não resolve. Só GET de porta, R$ 0.
- [x] 2026-10-25 — Leitor compartilhado reconhece `ativo/passivo` do PJe e separa advogados/documentos; ficha destaca logo, localização e portal do grau salvo. Contrato em [pje-consulta-publica.md](pje-consulta-publica.md); conferência local no [ledger](smokes.md), sem reconsulta.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-16 — S4: provider/fonte do PJe 1.x registrados (núcleo RichFaces compartilhado com o TJBA), contrato e prova técnica R$ 0.
- 2026-10-16 — Janela de admin, prova pelo produto (lote #986) e abertura ao cliente com OK do Felipe.
- 2026-10-16 — Canário dos dois graus incluído na vigilância compartilhada; `INDEFINIDO` falso (conexão presa aberta) consertado em `cdcd2acc`, leitura real VIVO.
