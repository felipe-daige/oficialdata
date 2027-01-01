---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, tjap]
---

# TJAP — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **AP**.

## Onde retomar

🟢 **14/11/2026 — processos pelo PJe 1.x: 1º e 2º grau por número e por CPF/CNPJ.** A consulta
pública do tribunal é só o PJe, com a tela do TJCE; captcha desligado, R$ 0,00 de origem. Fontes
`tjap_pje_primeiro_grau` e `tjap_pje_segundo_grau`, provider `pje_legado`
(`PjeLegadoPortaisProvider`, config `consultas.providers.pje_legado.portais.tjap`). Entram na
busca nacional e na varredura judicial pelo grau com prova (`config/varredura_judicial.php`).

**Contrato:** 1º grau `https://pje.tjap.jus.br/1gconsulta`, 2º grau `https://pje.tjap.jus.br/2gconsulta` (`/ConsultaPublica/listView.seam`), segmento
`8.03`. Documento só casa **pontuado**; a relação para em 30 (os mais antigos) com o aviso
"somente os 30 primeiros", e o provider divide a data de autuação até cada fatia caber — o que não
couber no orçamento (12 buscas, 150 s) vira período pendente declarado no card. A ficha pública
traz polos com CPF/CNPJ e a trilha inteira. Por número, qualquer sequencial (é o único sistema
público; o legado entra migrado com o mesmo número). Provas: [smokes](smokes.md).

Pendente: certidões do tribunal; Justiça Federal, Trabalho e Eleitoral da UF seguem nas fichas próprias.

## Documentos neste diretório

- [Certidão de distribuição cível para PF e PJ](certidoes.md) — medição por leitura de 31/12/2026.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Smokes](smokes.md): ledger das provas por grau e tipo de documento.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Para confirmar a recuperação do 1º grau, verifique a página por IPv4 e consulte
  `tjap-pje/primeiro-grau` pelo `PjeLegadoPortaisProvider` com o CNPJ de controle da casa.
  O HTTP 200 da abertura só confirma acesso ao formulário. A [saúde da fonte](../../plataforma/camada-consultas/saude-fontes.md)
  pode voltar a `operacional` com uma resposta completa, inclusive `nao_encontrado` confirmado
  pelo portal. Preserve pausas e decisões manuais.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Confirmar a recuperação do PJe de 1º grau após os HTTP 503 de 16/12.
- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-11-14 — PJe 1.x medido e ligado: 1º e 2º grau por número e por CPF/CNPJ (CNPJ e CPF em laço fechado, R$ 0,00).
- 2026-12-20 — Fonte de 1º grau voltou a `operacional` após [consulta por CNPJ](smokes.md#2026-12-20-retomada-do-primeiro-grau) sem custo.
