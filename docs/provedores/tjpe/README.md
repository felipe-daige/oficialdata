---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjpe]
---

# TJPE — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PE**.

## Onde retomar

**14/11/2026 — processos no ar pelo PJe 1.x, por número e CPF/CNPJ, nos dois graus.** Fontes
`tjpe_pje_primeiro_grau` e `tjpe_pje_segundo_grau` (provider `pje_legado`, config
`consultas.providers.pje_legado.portais.tjpe`). A borda (AWS WAF) desafia o IP de datacenter e deixa
o residencial passar sem token: a saída é **residencial obrigatória**. CPF provado em laço fechado
nos dois graus. Prova: [smokes.md](smokes.md). Pendente das certidões abaixo segue igual.

**02/11/2026 — o canal de certidões foi localizado e o contrato de transporte, medido (R$ 0,00).**
`certidoesunificadas.app.tjpe.jus.br` é uma SPA Angular sobre backend JHipster, **sem login e sem
certificado**, com **12 endpoints de emissão** (8 vendáveis: 4 cíveis por grau/pessoa, 2 de
licitação PJ, 2 criminais), captcha **próprio de imagem** (6 caracteres, com canal de áudio) e
conferência por número. A InfoSimples **não tem nenhum slug de PE** — aqui o caminho é robô
próprio, e o ciclo custa só o token do solver.

Contrato: [certidoes.md](certidoes.md) · Ledger: [smokes.md](smokes.md).

Próximo passo: **uma emissão autorizada em alvo nosso**, pela cível de 1º grau, que fecha de uma
vez o corpo do `POST`, o custo, a granularidade e a ressalva. Nenhuma fonte se escreve antes disso.
Nenhuma busca processual do TJPE foi medida nesta rodada.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Certidões](certidoes.md): contrato medido do app de Certidões Unificadas (endpoints, captcha, lacunas).
- [Smokes](smokes.md): ledger append-only das medições.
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

- 2026-11-02 — Canal de certidões localizado e contrato de transporte medido por leitura pública; 12 endpoints de emissão e o fluxo de captcha documentados. Custo R$ 0,00, sem emissão e sem alvo de terceiro.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
