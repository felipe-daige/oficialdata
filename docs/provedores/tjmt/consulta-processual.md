---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, contrato, tjmt, processos]
---

# TJMT — Consulta Processual unificada (contrato)

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md) · [Provas](smokes.md)

Medido em **2026-10-15**, sem custo, a partir do SPA `consultaprocessual.tjmt.jus.br`.
Implementação: `TjmtConsultaProcessualProvider` (`tjmt_consulta`) + `TjmtProcessoMapper` +
`TjmtProcessosFonte` (`tjmt_processos`, motor interno) e, para venda,
`TjmtProcessosPrimeiroGrauFonte`/`TjmtProcessosSegundoGrauFonte` (base `TjmtProcessosPorGrauFonteBase`).

## Busca

`GET https://hellsgate.tjmt.jus.br/consultaprocessual/ProcessosJudiciais/v2?Skip={offset}&Take={n}&{filtro}`

- Sem login, sem captcha, sem WAF observado; 0,2–0,7 s; 12 chamadas seguidas sem bloqueio.
- `Skip` = deslocamento (Skip=1 desloca um item). `Take` 1–60 (`Take=100` → `422 "O parâmetro 'take' deve ser um valor entre 1 e 60."`).
- Alcance ~10.000 por busca: Skip 9940 devolveu 58; Skip 9941 → total 0. Usamos 166 páginas × 60.
- Ordem: último evento mais recente primeiro. Arquivados vêm por padrão (flag `ExibirArquivados` não muda o total).
- Envelope `{pagina, totalPaginas, totalRegistros, itens}`; vazio = `itens: null`.

| Filtro | Grafia |
|---|---|
| número CNJ (20 dígitos) | `numeroUnico` |
| número/ano de protocolo | `numeroAnoProtocolo` |
| CPF/CNPJ da parte | `parteCpfCnpj` (só dígitos) |
| nome da parte | `parteNome` |
| advogado | `advogadoOAB` (grafia gravada — ver abaixo) · `advogadoCPF` · `NomeOab` |
| comarca | `comarca` |

Sistemas (`idSistema`): 1 e 2 PJe, 5 Apolo, 9 Projudi. Apolo vem com `idGrauJurisdicao = 0` (1º grau).
OAB nos advogados aparece como `20607`, `20.607`, `15695/MT`, `GO 21.287`, `27595/O`.

**OAB casa pela grafia GRAVADA em cada sistema** (medido com a 20607/MT): `advogadoOAB=MT20607` → 282
no PJe; `=20607` → 16 no Apolo (gravada `20.607`); `=20607MT` → 1 no Apolo (gravada `20607/MT`);
`=020607` → 0; sem sobreposição entre elas. O provider consulta as três grafias por página.

**O mesmo CNJ pode vir em vários registros**: o recurso mantém o número e o processo migrado do
Apolo também. `0007620-10.2019.8.11.0004` → Apolo 1º grau (arquivado), PJe 1º grau e PJe 2º grau,
cada um com `codigoProcesso` e trilha próprios.

## Consulta por grau

Desde 02/12/2026. A origem **não filtra grau**: o SPA só monta número, parte, OAB, comarca, `AnoInicio`,
`AnoFim`, `ExibirArquivados` e `ExibirPeriodo` (lido no bundle em 02/12/2026), e `idGrauJurisdicao`,
`grau`, `instancia` ou `idSistema` na query não mudam o total. Por isso:

- slug `tjmt/consulta-processual/primeiro-grau` ou `/segundo-grau`; o sem sufixo é a combinada;
- a página N do grau é a N-ésima **janela fixa** de `janela_por_grau` páginas da origem (padrão 10,
  600 itens; `TJMT_CONSULTA_JANELA_POR_GRAU`), filtrada pelo grau do ITEM (`idGrauJurisdicao` 2 = 2º;
  0 Apolo e 1 PJe = 1º). Janela fixa mantém a compra de páginas determinística: 17 páginas de grau
  cobrem as 166 da origem;
- a leitura para na página curta (relação acabou); ficha só de item do grau, até `max_fichas`;
- `total_encontrado` = do grau nesta janela; `total_origem` = o que o TJMT declara somando os dois graus;
  `itens_lidos` = itens da janela;
- janela sem o grau com relação a seguir = `Indeterminado`, nunca nada consta; relação inteira sem o
  grau = `nao_encontrado` com o grau na mensagem;
- por número, a fonte de um grau devolve só a instância dele; número que só corre no outro grau é
  `nao_encontrado` neste.

Medido em 02/12/2026 no CNPJ do BB (114.877 processos): as 8 primeiras páginas da origem são só do
2º grau; o 1º grau começa na 9ª. Janela de 5 entregaria a página 1 do 1º grau vazia; com 10, 64
processos do 1º e 536 do 2º. Caixa: ~90% 1º grau em toda página.

## Detalhe

`GET .../ProcessosJudiciais/{numeroUnico}/{codigoProcesso}` → `eventos` (trilha desde a distribuição),
`assuntos` (com `principal`), `partes`, `localidade`, `orgaoJulgador` (objeto), sem `dataHoraInicio`.

## Classificação

| Resposta | Status |
|---|---|
| 200 com itens | `sucesso` |
| 200 total 0 na página 1 | `nao_encontrado` |
| 422 | `fatal` |
| 5xx, timeout, HTML, JSON sem `totalRegistros` | `retry` |
| por número sem ficha | `retry` |

## Limites

- Acima de 9.960 processos a consulta pública não lista o resto; o card declara o total da origem e o alcance.
- Ficha não aberta (teto `max_fichas` ou falha) = item raso, trilha "não servida".
- Segredo de justiça: fora da relação, contado em `resultados_restritos`.
- OAB sem UF na origem: outra UF escrita é descartada; homônimo de número medido em `oab_cpfs_distintos`.
- Carteira OAB no produto: `CarteiraTribunalOab::daFonteTjmt()` persiste `oabs_monitoradas.carteira_tjmt` com identificação da inscrição/execução, próxima página, vistos, totais, restritos e limites. Quatro páginas por job, continuação apenas da fonte pendente; a página166 encerra com `limitada=true` quando há mais resultados. Cobertura MT declarada parcial, mesmo após percorrer as páginas acessíveis.
- Mesmo CNJ em várias instâncias: a persistência grava uma linha por número; o provider põe por último a de movimentação mais recente (é a que vence). As movimentações das instâncias se somam na linha do tempo.
- Vigilância da parte: `VigilanciaTjmt` enumera páginas em lotes de quatro, usando somente a relação (sem abrir60fichas por página). Checkpoint `vigilancias_parte.tjmt_coleta` e `RetomarVigilanciaTjmtJob`; documento confirmado obrigatório para vincular, cancelamento/alteração do alvo invalidam resposta antiga. Continuação da mesma coleta é R$0, inclusive quando recuperada pelo scheduler; uma reserva semanal por coleta. Apenas conclusão atualiza `ultima_varredura_em`/`varreduras_total`; falha conserva a página e informa ausência de resposta. Detalhes do alcance na trilha, desfecho `parcial` durante a continuação.
- A ordem é por evento recente e pode variar entre páginas. Enumerar o alcance público reduz a omissão da página1, mas não remove o teto da origem, o sigilo ou a instabilidade: nunca declarar carteira integral. A coleta registra mudanças de total, duplicatas entre páginas e diferença entre total/itens. O SPA atual expõe filtro anual, ainda sem contrato/homologação para particionamento; não inferir que elimina o teto.
- Fora do escopo: documentos dos autos (`/pje/consulta-publica/*`, `DocumentosProcessosJudiciais`).

## Monitoramento e instalação — 25/10/2026

Varredura de processos conhecidos TJMT é isolada por usuário/CNJ e feita por número: uma consulta
pública gratuita não precisa carregar60fichas por documento. Isso também impede que o sucesso de
um irmão esconda `nao_localizado` de outro. Ausência continua com estorno e nova tentativa;
DataJud não virou fallback de monitoramento.

A migration de processos cria `carteira_tjmt` e `tjmt_coleta` como JSONB anulável.
Em bases anteriores, `tjmt:estrutura-monitoramento` inspeciona as duas colunas e
`--aplicar` instala as ausentes com `lock_timeout` de 2 s. Aplicado em produção25/10, sem reescrever contratos ou
disparar consultas/avisos. Consulta avulsa e demais tribunais conservam sua política de páginas.

## Sessão e vigilância — 16/10/2026

HTTP público sem cookie/token de login: sessão/manutenção não se aplicam. Saúde observada no uso pelo resolver, com alerta e recuperação comuns; infraestrutura pelo watchdog do host. Ausência de uso não prova queda nem funcionamento. Desde 20/10 há canário `http_tjmt_processos` em `CanariosHttpPublicos`, pelo comando `rpa:canario-publico` agendado a cada dez minutos (cadência de cada alvo controlada pelo comando). Mede busca por número zerado e contrato vazio, não ficha positiva. Cache VIVO conferido em 25/10 às 12:40:20 UTC; consultas positivas e histórico recorrente no [ledger](smokes.md).
