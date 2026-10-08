---
status: concluido
atualizado: 2026-10-01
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
