---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjpa]
---

# TJPA — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PA**.

## Onde retomar

🟢 **02/11/2026 — o PA passou a ser o melhor candidato dos seis estados da frente de certidão.**
`portal-certidao.tjpa.jus.br` (SPA Angular, 200 em 0,37 s, sem login na entrada) tem rotas de
emissão para **PF e PJ** (`/emissao-certidao` e `/emissao-certidaoCnpj`), nas competências
**cível, criminal, eleitoral e infracional**, e — o que mais vale — uma rota
**`/certidao-positiva-e-negativa`**: a origem **emite a positiva**, não só a negativa.

O captcha é **hCaptcha** (sitekey no bundle), o mesmo tipo que a JUCER já vence em produção.

Isso confirma, pela própria origem, que a revenda enxerga um pedaço pequeno: o
`tribunal/tjpa/cert-criminal` da InfoSimples é só criminal, só PF, e pede RG, órgão e UF emissora,
nome da mãe e endereço — campos que não derivam do documento. **O caminho é robô próprio.**

Contrato e inventário: [certidoes.md](certidoes.md). Próximo passo: abrir `/emissao-certidaoCnpj`
no Chrome honesto e capturar a requisição que a tela monta, como foi feito no TJPE. R$ 0,00
enquanto não houver emissão.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Certidões](certidoes.md): canal próprio medido — rotas, hCaptcha, o que falta.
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

- 2026-11-02 — Canal de certidões localizado; origem faz PF e PJ, quatro competências e emite a positiva. hCaptcha identificado. Custo R$ 0,00, sem emissão.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
