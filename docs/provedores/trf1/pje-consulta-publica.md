---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, trf1, pje, contrato]
---

# TRF1 — consulta pública do PJe 1.x (contrato)

[Visão geral](README.md) · [Fontes](fontes.md) · [Smokes](smokes.md)

Medido em 2026-10-16, R$ 0 (sem captcha, sem login). Implementação: `Trf1PjeProvider` sobre o
núcleo `App\Services\Consultas\PjeLegado\RichFacesPje` (o mesmo do PJe 1.x do TJBA).

## Transporte

- 1º grau `https://pje1g-consultapublica.trf1.jus.br`, 2º grau `https://pje2g-consultapublica.trf1.jus.br`
  (`pje1g.trf1.jus.br` redireciona para o primeiro). Rotas sob `/consultapublica`.
- 🔴 **Só IPv4.** Pelo IPv6 a origem devolve a página "PJe indisponível" (1.984 b). O provider força
  `force_ip_resolve = v4`.
- UA de navegador + `Accept-Language: pt-BR`. Sessão (`JSESSIONID`) por cookie; uma sessão nova por busca.
- Tempo: busca por número < 1 s; CPF sem processo 15 s; 2º grau ~2 s; parte grande no 1º grau ~12 s
  de madrugada e **~60 s com falha** de dia (ver Resposta). Ficha com paginação: 6–47 s para a mesma
  ficha em leituras seguidas.

## Busca

1. `GET /consultapublica/ConsultaPublica/listView.seam` — página com `<form id="fPP">`.
2. `POST` no `action` do `fPP` (o DOM entrega `jsessionid=…-…` já decodificado; no JS do A4J o mesmo
   endereço aparece com `\x2D`) com **todos os campos do `fPP` como vêm** (montar à mão um conjunto
   mínimo volta zero) mais:
   - `fPP:dpDec:documentoParte` — CPF/CNPJ **com máscara**;
   - ou `fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso` — CNJ com máscara;
   - `fPP:dataAutuacaoDecoration:dataAutuacao{Inicio,Fim}InputDate` (`dd/mm/aaaa`) e
     `…InputCurrentDate` (`mm/aaaa`);
   - o botão `fPP:j_id248=fPP:j_id248` (id lido de `executarPesquisa`), `AJAXREQUEST=_viewRoot`,
     `AJAX:EVENTS_COUNT=1`.
3. OAB (medido, **não vendido**): `fPP:Decoration:numeroOAB` + `fPP:Decoration:estadoComboOAB` (índice
   do select: SP = 25, MG = 12, MT = 10). Responde: SP141621 → 1 processo (o esperado); MG56543 no 2º
   grau → 30 (teto). Com a letra no campo `fPP:Decoration:j_id227` (`MG56543-A`, como a ficha escreve)
   volta zero nos dois graus. O teto de 30 vale igual — a carteira por OAB precisaria da mesma partição.

## Resposta

- Relação em `table#fPP:processosTable`; total no rótulo `N resultados encontrados`, **no máximo 30**,
  os processos **mais antigos**, **sem paginador**. No teto aparece "Sua consulta retornou muitos
  processos e somente os 30 primeiros serão exibidos". 30 = "30 ou mais".
- Vazio legítimo: tabela vazia, rótulo sem número e `rich-messages` **"Sua pesquisa não encontrou
  nenhum processo disponível."** O provider só afirma zero com essa frase.
- 🔴 **Falha do banco da origem** (`dao.sgbd.error.codeDefault` + "Falha na transação"): a MESMA tabela
  vazia com rótulo sem número, depois de ~60 s. Nunca é "nada consta": a janela é refeita até 3× e
  depois fica pendente. A mensagem traz URL com `jsessionid` — nunca é repassada.
- Linha: `<b>` com sigla + número + assunto (`ProceComCiv 1002102-03.2025.4.01.3600 - Tarifa`), classe
  antes do link, partes depois (`AUTOR X RÉU`, PF às vezes abreviada), e a última movimentação com a
  data entre parênteses (`Recebido pelo Distribuidor (14/10/2026 11:51:42)`). O número vem do `<b>`:
  a linha pode citar outro CNJ.
- Ficha: link `DetalheProcessoConsultaPublica/listView.seam?ca=<hash>` (abre sem a sessão da busca).

## Partição (busca por CPF/CNPJ)

- Janela inicial 1960-01-01 até hoje (SP); vigilância passa `autuacao_desde`.
- Total < 30 é folha (total exato). No teto, divide ao meio por dias; **pilha, metade recente
  primeiro** — se acabar orçamento ou tempo, fica pendente o acervo antigo. Dia único no teto e janela
  que falha 3× ficam pendentes. Pendentes contíguos são juntados na resposta.
- Orçamento: 40 buscas (32 no 1º grau, 8 reservadas ao 2º; sobra do 1º passa ao 2º), 480 s, com 60 s
  guardados para o 2º grau. Cada tentativa gasta uma busca.
- Veredito: lista vazia com todas as janelas respondidas = `nao_encontrado`; nenhuma janela respondida
  ou lista vazia com pendência = `retry` (estorna); lista com pendência = `sucesso` com aviso
  "Relação parcial… autuações de X a Y no Nº grau não puderam ser verificadas".
- Mesmo CNJ nos dois graus (o recurso mantém o número): as duas instâncias ficam, a de movimentação
  mais recente por último (a persistência grava uma linha por número e o último vence).

## Por número

Lê os **dois graus** (originário do tribunal, `.0000`, começa pelo 2º) e devolve uma instância por grau
achado, cada uma com ficha (3 tentativas). O recurso mantém o número: no monitoramento a apelação mora
no 2º grau enquanto o 1º para em "remetidos os autos" — medido em 2026-10-16 no
`1002368-87.2025.4.01.3600`: 1º grau parado em 16/04, apelação com movimento em 15/10. A persistência
guarda uma linha por número e a instância de movimentação mais recente vence. `nao_encontrado` só se
os dois graus responderam com a frase de vazio; grau que não responde depois de outro ter achado o
processo não derruba o que veio.

## Ficha

- Página em ISO-8859-1 (convertida). Cabeçalho em `div.propertyView` (Número, Distribuição, Classe,
  Assunto, Jurisdição) e `<b>Órgão Julgador`.
- Partes: `…processoPartesPoloAtivoResumidoTableBinding`, `…PoloPassivoResumidoTableBinding` e
  `…processoParteOutrosInteressadosResumidoTableBinding` (MPF, fiscal da lei; pode vir com 0). Linhas
  de advogado vêm entre as partes. 10 por página, `Richfaces.Datascroller` embrulhado em
  `if (function(event){…}(event))`; a resposta AJAX traz só a tabela, **sem** o `<span>` do total.
- Movimentações: `…processoEvento`, 15 por página, slider (`rich-inslider`) cujo `actionUrl` vem
  como `\\x2D` dentro de string JS — sem decodificar, a borda devolve `400`.

## Captcha

hCaptcha carregado e **desligado** (`function executarReCaptcha() { if (false) {…} executarPesquisa(); }`).
Se o `if (false)` sumir, a busca falha (sem POST) em vez de afirmar vazio.

## 2º grau

O filtro de data é a autuação NO TRF1 (o número mantém o ano da origem: janela de 2026 trouxe
apelações de 2015 e 2019).

## Fora deste contrato

Processual legado (`processual.trf1.jus.br`, autos físicos, só por número e por seção); certidão
(pela Unificada do CJF, `certidao_trf`); carteira por OAB (medida acima, não implementada).


## Canário de entrada e sessão pública — 16/10/2026

- [x] TRF1: dois alvos de formulário independentes por grau, GET IPv4 em `ConsultaPublica/listView.seam`, form fPP/campos de documento e ViewState, marcador executarReCaptcha com if(false). Se o CAPTCHA for reativado ou o formulário mudar, reprova contrato, sem tentar solver. A expectativa de leitura depende de `consultas.providers.trf1_pje.habilitado`; quando ausente/desligada o vigia ignora esses alvos sem declarar recuperação ou apagar incidente. Código já registrado por outra frente; em16/10 14:47 UTC o app de produção não resolve essa configuração e pronta() é falso. A tentativa inicial do canário retornou CONFIGURACAO_INVALIDA, sem chamar a origem; recon anterior com URL não resolvida não prova indisponibilidade remota. Canários agora aguardam habilitação pela frente responsável, sem mudança de config/gate nesta auditoria. Contrato testado com fixture existente, sem novo HTTP externo TRF1 ou prova pelo produto.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.
