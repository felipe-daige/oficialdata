---
status: concluido
atualizado: 2026-10-16
owner: OficialData
tags: [sefaz-mg, siare, protesto, divida-ativa, http-direto, caminho-proprio]
---

# SEF/MG — Protesto de PTA (caminho próprio de `sefaz_mg_protesto`)

> **Não é RPA.** Funciona como o [SPU](../spu/spu-dados-imoveis.md): HTTP puro, sem login, sem captcha,
> pelo IPv4 da VPS. **NO AR desde 2026-10-01** (`siare_mg`, default em
> `consultas.sefaz_mg_protesto_provider`). Antes disso saía pela revenda (`sefaz/mg/protesto`,
> R$ 0,24). Reverter: `CONSULTAS_SEFAZ_MG_PROTESTO_PROVIDER=infosimples`.

## Origem

`https://www2.fazenda.mg.gov.br/sol/ctrl/SOL/DIVATIV/CONSULTA_001`, a tela "Consultar Protesto - PTA
inscrito em dívida ativa" do SIARE. Achada no `site_receipt` da revenda: a URL antiga
`CONSULTA_PROTESTO_001` dá "Tela inexistente".

1. `GET ?ACAO=VISUALIZAR` abre a sessão (cookie) e traz o formulário.
2. `POST` com `ACAO=PESQUISAR`, `identificacao` e `numeroIdentificacao` (documento COM máscara).

🔴 O `value` de cada `<option>` do tipo de identificação (CPF · CNPJ · Inscrição Estadual) é um
**objeto Java serializado em base64**. Ele precisa ser lido da página a cada consulta, nunca fixado.

O bloco "Confirmação de Autenticidade" aparece na tela, mas vem **vazio**: não há captcha (medido em
2026-10-01). Se um dia vier preenchido, a origem vai devolver uma tela não reconhecida. O provider
trata isso como `retry` e não cobra.

## Desfechos medidos (2026-10-01, R$ 0)

| Alvo | Resposta | Desfecho |
|---|---|---|
| `43952304000161` | *"A pesquisa não retornou nenhum PTA nesta data."* | `nao_encontrado` (612). O mesmo texto da revenda |
| `52693827000121` | tabela `gridProtesto`, "5 Registros" | 5 PTAs (taxa judiciária, custas) |
| `04433690000123` | "1 Registros" | 1 PTA (TFAMG-FEAM) |
| POST sem sessão | "Erro de ambiente do Framework" | `retry`, nunca nada consta |

Os positivos foram achados cruzando com a base PGFN (UF MG, dívida federal > R$ 3 mi): 4 de 13.

## O que fica de fora

- **Detalhe de cada PTA** (valor, vencimento): a fonte persiste só a relação, e a revenda também
  detalhava um PTA só (ver o docblock da `SefazMgProtestoFonte`).
- **Paginação:** o total vem do "N Registros" da origem. Até agora só se viu "1 de 1", e a relação
  traz só a 1ª página.

## Código e testes

`App\Services\Consultas\Providers\SiareMgProtestoProvider` · `tests/Unit/Advocacia/SiareMgProtestoProviderTest.php`
(12 testes; fixtures reais em `tests/Fixtures/SiareMg/`, com os blobs serializados dos checkboxes
removidos, porque carregam e-mail, telefone e CPF de terceiros).


## Canário de entrada e sessão pública — 16/10/2026

- [x] SIARE: GET `CONSULTA_001?ACAO=VISUALIZAR`, IPv4 como o provider; exige campos ACAO/identificacao/numeroIdentificacao e opções com rótulos CPF/CNPJ e valores não vazios. Valores serializados variáveis não são fixados, publicados ou usados para consulta. Prova real16/10 14:47:33 UTC: VIVO/HTTP200 em0,49s. Cookie anônimo novo na operação, sem sessão humana persistente; POST e tabela de PTAs/paginação não retestados.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.
