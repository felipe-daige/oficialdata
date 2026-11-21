---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [judicial, tjce, pje, contrato]
---

# TJCE — consulta pública do PJe 1.x (contrato)

[Visão geral](README.md) · [Fontes](fontes.md) · [Smokes](smokes.md)

Medido em 2026-10-23/24, R$ 0 (sem captcha, sem login), do IP de produção, sem proxy.
Implementação: `TjcePjeProvider` sobre `PjeLegadoPorNumeroProvider` (a mesma base do PJe do TJMG) e o
núcleo `App\Services\Consultas\PjeLegado\RichFacesPje`. Fontes: `tjce_pje_primeiro_grau` e
`tjce_pje_segundo_grau` (`TjcePjeFonteBase`).

## Por que existe

O TJCE roda e-SAJ e PJe. O e-SAJ não enxerga o processo nascido no PJe e o monitoramento dizia "não
localizado". Caso que abriu a frente: `3036376-49.2024.8.06.0001` (procedimento comum, 7ª Vara da
Fazenda Pública de Fortaleza), monitorado desde 21/09/2026: 89 atos no PJe do 1º grau, remetido em
29/09 ao 2º grau, onde a apelação tem o mesmo número.

## Escopo

- **Por número, 1º e 2º grau.** O 2º grau segue só por número e fora da vitrine.
- **Por CPF/CNPJ, só o 1º grau, desde 13/11/2026** (seção abaixo): card na vitrine
  (`advocacia.grupos.processual`) e fonte da varredura para PF e PJ. Chave
  `consultas.providers.tjce_pje.busca_documento` (env `TJCE_PJE_BUSCA_DOCUMENTO`); desligada, o card
  sai junto. O monitoramento continua lendo o processo pelo número (`VarreduraProcessos`).
- Os dois graus são irmãs do mesmo provider, sem custo: a varredura lê o outro grau em toda passada e
  acompanha o recurso (`VarreduraProcessos::acompanharOutroGrau`).

## Busca por documento (1º grau) — 13/11/2026

Medido do egresso de produção, sem captcha, R$ 0,00:

- Campo `fPP:dpDec:documentoParte`. 🔴 **Só com pontuação**: `00.000.000/0001-91` acha, `00000000000191`
  devolve a tabela vazia sem mensagem, igual a um nada consta. O provider sempre formata.
- Teto de **30** por busca, os mais antigos, com aviso num `div.alert-danger` ("somente os 30
  primeiros"). O `div.alert-info` fixo da página não é aviso de busca. Outro texto em
  `alert-danger` é falha da fatia, nunca vazio.
- Filtro de data de autuação (`dataAutuacao{Inicio,Fim}InputDate`, `dd/mm/aaaa`) funciona. A relação
  cortada é dividida ao meio, mais recente primeiro, até caber. Dia único acima de 30, orçamento
  (`max_buscas` 12) ou tempo (`tempo_max_s` 150) esgotados viram `periodos_pendentes` no mesmo
  formato do TJBA, e o card diz "Lista incompleta".
- A linha da relação já traz classe, `SIGLA NÚMERO - Assunto`, "ATIVO X PASSIVO" e o último ato;
  a ficha é aberta nos 3 primeiros (`max_fichas`).
- Uma busca = 2 requisições (formulário + POST). Banco do Brasil: 279 processos em 12 buscas, 73 s,
  sem queda de TLS, 13 períodos pendentes declarados. PF: 2 processos em 1 busca, 8,6 s, com fichas.
- 2º grau respondeu ao CNPJ (30, com aviso), mas a prova de CPF é do 1º grau; segue fechado.

Prova de CPF e medições: [smokes](smokes.md#2026-11-13--pje-1º-grau-acha-pf-por-cpf-laço-fechado-r-000).

## Roteamento entre PJe e e-SAJ

Censo no DJEN de 20–21/10/2026 (300 publicações):

| Sistema | Sequencial | Publicações |
|---|---|---|
| PJe 1º grau | `3…` | 141 |
| PJe 2º grau | `3…` (`.0000`) | 3 |
| PJe 1º grau | `0…` (migrados do e-SAJ, mesmo número) | 108 |
| e-SAJ 1º grau | `0…` | 47 (+1 `1…`) |

- O `3…` é do PJe (`FonteReconheceNumero`, sistema `pje`). O `0…` é ambíguo e continua no e-SAJ, que
  não declara o contrato.
- Migrado: o e-SAJ registra "Migração SAJ PJe / Migrado para o PJe" (`MigracaoDeSistema`), a gravação
  marca `extras.migrado_para = pje` e, com o PJe do TJCE vendável, o processo **não** pausa: a varredura
  seguinte vai ao PJe. Antes desta fonte, `temPortaDeDestino('8.06', 'pje')` era falso e ele pausava
  como `migrado`.
- e-SAJ sem o número pergunta ao PJe antes de desistir (`TribunalRouter::outrosSistemas`).
- Sem número (preço e cobertura), o destino continua no e-SAJ: as fontes do PJe são registradas depois.
  Preço da varredura: a mesma escada do e-SAJ do Ceará.

## Transporte

- **Apresentação (25/10/2026):** `PolosProcesso` reconhece `ativo`/`passivo` já persistidos e separa nome, documento mascarado e advogados intercalados. A ficha mostra logo TJCE, sistema, grau, foro/vara e consulta pública do PJe no grau salvo (`pje1grau`/`pje2grau`), ou e-SAJ conforme a origem/migração declarada. Sem nova consulta ou alteração de cobertura.
- `https://pje-consulta.tjce.jus.br`; 1º grau sob `/pje1grau`, 2º grau sob `/pje2grau`.
  `pje.tjce.jus.br/pje{1,2}grau/ConsultaPublica/…` responde `302` para esse host.
- Formulário `fPP` igual ao do TJMG; botão de `executarPesquisa` = `fPP:j_id244` nos dois graus em
  2026-10-23. reCaptcha carregado e desligado (`if (false)`).
- Vazio: tabela vazia, rótulo `resultados encontrados` sem número e nenhuma mensagem (como o TJMG).
- Ficha: partes em `…processoPartesPolo{Ativo,Passivo}ResumidoList`, atos em `…processoEvento`, 15 por
  página (89 atos = 6 páginas; 126 atos = 10).

## 🔴 Proteção contra rajada

Depois de dezenas de requisições seguidas do nosso IP, o TJCE passa a derrubar a conexão TLS
(`cURL error 56: … unexpected eof while reading`), inclusive no primeiro GET e sem cookie: 14 de 15
falharam em 2026-10-24 04:4x. Cinco minutos sem acesso e a leitura completa voltou a passar.

Bastam ~8 requisições seguidas: a primeira varredura real (04:53) leu o 1º grau e o 2º grau já caiu.
Duas defesas, as duas por config do provider:

- **`pausa_entre_requisicoes_ms` = 1500** (`TJCE_PJE_PAUSA_ENTRE_MS`): espaçamento por portal, que vale
  também entre o 1º e o 2º grau. Medido às 04:54–04:56: 1º grau (89 atos, 7 requisições, 10,9 s),
  2º grau (8 atos, 5,5 s) e uma ficha de 126 atos (61,5 s) passaram em sequência.
- O núcleo repete a REQUISIÇÃO que perde a conexão (3×, com pausa) em vez de reler a ficha inteira.

Falha que sobrar vira `retry`: a varredura estorna e reagenda. Lote grande de processos do TJCE na
mesma hora não foi medido.

## Desfechos

Os do `PjeLegadoPorNumeroProvider`, iguais aos do TJMG ([contrato](../tjmg/pje.md#desfechos)).

## Limite conhecido

Como em toda a família PJe 1.x, a gravação guarda só a data do ato e identifica por data + texto: atos
de texto igual no mesmo dia viram um.
