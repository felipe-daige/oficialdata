---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjrj]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJRJ — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RJ**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

**Dois sistemas processuais no 1º grau (23/10/2026):** o acervo `0…` anterior ao eproc segue no sistema antigo (DCP) e é lido por número pela `tjrj_dcp_processos`, na API pública da Consulta Processual; o `3…` fica com o eproc. Contrato e roteamento em [dcp.md](dcp.md). Pendente: 2º grau do sistema antigo (`ejud`), processo volumoso e segredo de justiça.

## Documentos neste diretório

- [`cje-no-navegador.md`](cje-no-navegador.md) — 🔴 **leia antes de portar o CJE para robô.** As 6 telas do assistente medidas no navegador em 03/11 (R$ 0,00, nada protocolado), as seis armadilhas que fazem a tela "travar sem erro", e a confirmação de que o hCaptcha do CJE tem o mesmo formato do TJPA — o driver comum serve sem alteração.

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Sistema antigo (DCP) por número](dcp.md): contrato da API da Consulta Processual e o roteamento DCP × eproc.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-23 — Sistema antigo (DCP) por número (`tjrj_dcp_processos`): dois `0…` monitorados desde 20/10 nunca liam andamento pelo eproc. Medição gratuita no [ledger](smokes.md).

## CPF liberado no eproc de 1º grau — 02/11/2026

`tjrj_eproc_primeiro_grau` passou a atender **CPF**: a busca devolveu duas execuções fiscais de 2026
para o alvo. O 2º grau deu vazio e segue só CNPJ; o sistema antigo DCP continua fora desta fonte.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-no-eproc-de-1º-grau).
