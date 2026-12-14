---
status: em-andamento
atualizado: 2026-12-03
owner: OficialData
tags: [judicial, tribunal, tjal]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJAL — memória de cobertura

## Fonte do eproc criada, fechada por egresso — 02/11/2026

O tribunal migra para o **eproc** unidade por unidade desde 20/07/2026 (1º Juizado Especial Cível da
Capital primeiro), e a própria certidão do TJAL declara que não contempla processos do eproc: o
acervo está partido e a descoberta por documento falava só com o e-SAJ.

`tjal_eproc_primeiro_grau` e `tjal_eproc_segundo_grau` existem desde hoje e **nascem fechadas**: o
balanceador do tribunal devolve 403 em todo caminho para o nosso egresso, enquanto o TJAC responde
200 do mesmo lugar. Falta uma corrida pela saída residencial — o caminho que o TJSE e o TJRJ `-cp`
já usam em produção. Gate: `EPROC_TJAL_1G_HABILITADO` / `_2G_`, mais liberação da chave.
[Medição e contrato](eproc-smokes.md#2026-11-02--fonte-criada-fechada-balanceador-recusa-o-nosso-egresso).

## CPF liberado nos dois graus do e-SAJ — 02/11/2026

`tjal_esaj_primeiro_grau` (10 autos) e `tjal_esaj_segundo_grau` (1 auto) passaram a atender **CPF**
na varredura judicial, cada grau com positivo próprio medido.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-nos-dois-graus-do-e-saj). Limites do acervo e-SAJ e
a paginação sob demanda não mudaram.

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `RG`, `genero`, `nacionalidade/codigo do tribunal`, `estado_civil/codigo do tribunal`.

Três modelos SAJ de 1º grau, sem eproc/2º. Criminal exige também mãe e nascimento e tem objeto distinto de todos os processos criminais pendentes.

Prova revisada: Contrato registra negativas PF dos três modelos em 12/09/2026. Não é positivo criminal ou prova de descoberta processual.

Referências: [contrato por modelo](../../verticais/advocacia/certidoes-distribuicao-tjal.md) e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Dois graus e-SAJ aceitam o filtro documental da família. Positivos CNPJ da auditoria anterior não comprovam descoberta CPF nem cobertura criminal. Positivo PF não localizado nos registros examinados; certidões SAJ têm naturezas e contratos independentes.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md) e classes `TjalEsajPrimeiroGrauFonte`/`TjalEsajSegundoGrauFonte`. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **AL**.

## Onde retomar

**Certidões PJ — revisão 01/11/2026:** três modelos SAJ (cível, criminal, falência), provider
`saj_certidoes`, duas etapas/protocolo e conferência. Não cobrem eproc nem 2º grau. Criminal
examinada cobre condenações transitadas/execuções penais, não processos criminais em andamento.
Cível exclui falência/recuperação e outras classes descritas no PDF. Modelos e provas:
[contrato](../../verticais/advocacia/certidoes-distribuicao-tjal.md), revisão no [ledger](smokes.md).
Recomendação como complemento independente, com natureza/acervo explícitos; negativa não
interrompe descoberta processual. Sem nova emissão nesta revisão.

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidoes-distribuicao-tjal.md](../../verticais/advocacia/certidoes-distribuicao-tjal.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-03 — **PDPJ combinada ao lado do e-SAJ** no modal "Buscar processos" e na busca nacional ([regra](../tjmg/README.md#log)). Medição R$ 0 na PDPJ por um CNPJ de concessionária: 4 dos 100 primeiros são `50…/2026` de juizados especiais de Arapiraca e da Capital, unidades que migram para o eproc, onde a fonte própria segue fechada por 403. A fonte própria não foi consultada nesta medição (captcha pago).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Auditoria do kit CNPJ — 01/11/2026

CNPJ positivo e-SAJ 1º (564) e 2º (364 no controle alternativo).
Referência e limites registrados no [ledger](smokes.md#2026-11-01--auditoria-documental-do-kit-cnpj).
Não homologa CPF ou criminal; sem consulta nova e sem mudança das fontes avulsas.
