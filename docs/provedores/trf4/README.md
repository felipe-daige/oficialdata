---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [judicial, tribunal, trf4]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRF4 — memória de cobertura

## Saída pela ISP BR — 22/12/2026

Desde 21/12/2026 17:31 a Consulta Processual (`consulta.trf4.jus.br`) devolve `500` com corpo vazio
a todo pedido do IP da VPS; pela ISP o formulário volta `200`. O canário caiu em `ERRO_REDE` e as
duas fontes saíram da venda. Agora o provider e o canário saem pelo ponto de egresso
`trf4_consulta` (ISP; sem ela, a fonte não fica pronta e a consulta recusa sem sair). O endereço
segue em `consulta.`: o `www.trf4.jus.br` responde do nosso IP, mas manda o `valida_pesquisa` de
volta a `consulta.`. Turnstile segue resolvido sem proxy; se a origem passar a recusar o token
resolvido noutro IP, resolver com o proxy da saída.
[Ledger](consulta-smokes.md#20261221-22--o-ip-da-vps-leva-500-vazio-pela-isp-responde) ·
[egresso](../../plataforma/egresso-e-proxies.md).

## CPF liberado no 1º grau, em laço fechado — 02/11/2026

`trf4_processos_primeiro_grau` passou a atender **CPF** — vale para PR, RS e SC — depois de a busca
devolver o mesmo auto publicado no DJEN (`5002313-55.2024.4.04.7210`, JEF em SC). O 2º grau deu
vazio e segue só CNPJ. Antes disso, outro alvo deu `retry` duas vezes, que não é veredito.
[Provas](consulta-smokes.md#2026-11-02--positivo-por-cpf-no-1º-grau-em-laço-fechado-2º-grau-vazio).

## Revisão processual PF para o kit — 01/11/2026

As duas fontes declaram CPF, mas as provas revisadas de descoberta são CNPJ; positivo CPF não localizado. No 1º grau, PR/SC só legado por documento e RS eproc são recortes distintos; não estender a prova entre seções ou confundir leitura por número com filtro CPF.

Referências: [contrato da consulta](consulta.md) e [ledger](consulta-smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **PR, RS, SC**.

## Onde retomar

Consulta oficial própria, diferente da busca interna do eproc. Contrato registra que a descoberta por documento no PR/SC alcança processos antigos; não prometer carteira integral a partir dela. OAB não homologada no ledger inicial.

**Kit CNPJ (01/11/2026):** ambos os graus têm positivo histórico da Caixa no ledger. O primeiro
grau entra com ressalva explícita: eproc RS; PR/SC somente legado por documento. A resposta
documental recebe `relacao_parcial=true`, inclusive quando vazia, para não aparentar carteira
inteiramente pesquisada. Consulta por número não recebe essa marca de limitação documental.
O teto de armazenamento e a exclusão da numeração antiga continuam declarados. Não houve
nova consulta externa; catálogo da conta decide disponibilidade.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [trf4-consulta — contrato](consulta.md) · [smokes](consulta-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-22 — IP da VPS recusado com `500` vazio desde 21/12; provider e canário passam a sair pela ISP (ponto `trf4_consulta`).
- 2026-11-01 — Descoberta documental de 1º grau marca alcance parcial, inclusive no vazio; modalidade preservada pelo provider e leitura por número protegida por regressão local.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
