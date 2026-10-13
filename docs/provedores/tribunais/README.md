---
status: em-andamento
atualizado: 2026-10-08
owner: OficialData
tags: [judicial, memoria, tribunais]
---

# Memória judicial — estados e tribunais

**Comece por [Estados](estados.md).** A frente atual está no [índice Estados](estados.md); em 08/10/2026, **Goiás → TJGO → cobertura dos acervos públicos com limites documentados**.
SEEU e SICAP ficam pendentes no [TJTO](../tjto/README.md). Esta organização não altera gates nem fontes.

## Documentos neste diretório

- [Estados](estados.md): 27 UFs, tribunais relacionados e sequência de trabalho.
- Um diretório `../<tribunal>/`, com `README.md` e `fontes.md`: processos, certidões, fontes verificadas, limites, provas e próximo passo.
- [Fontes nacionais](fontes-nacionais.md): índices/serviços compartilhados, separados dos tribunais.
- [Referências](referencias.md): localização de todo o contexto judicial inventariado.

## Autoridade e manutenção

A ficha é a memória de trabalho do tribunal; contratos ficam em `provedores/<tribunal>/<sistema>.md` e
smokes continuam append-only. Estes arquivos são um índice de órgãos, **não novos provedores**:
contrato, catálogo e ledger de cada sistema ficam dentro do diretório institucional. Não duplicar contratos inteiros.

O status do frontmatter descreve o trabalho da ficha, não cobertura integral do tribunal.
Tabelas de fontes foram verificadas em 07/10/2026 no registry do app. `pronta()` reflete gate e
pré-requisitos locais; não prova saúde externa, venda, sucesso de consulta nem todos os acervos.
Para disponibilidade comercial, consultar `CatalogoFontesAvulsas`; para homologação, o ledger.

Memórias locais dos agentes apontam para estas fichas; não manter nelas uma segunda tabela de
cobertura. Produto/motor ficam nos seus buckets. Relatórios datados preservam o contexto, mas
não comandam o próximo passo quando divergem da ficha atual e do código.

Ao retomar: conferir classe/config/rota/comando antes de crer em “falta implementar”; Fase 1 antes
de código; nenhuma chamada paga de descoberta. Proteger sessão gov.br, não recriar rpa-1, não usar
OAB pessoal. Registrar data, operação, prova e limite de toda nova conclusão. Atualizar somente os
próprios hunks com índice temporário, pois esta árvore é produção e tem sessões concorrentes.

## Índice por tribunal

### Estadual / Distrito Federal

[TJAC](../tjac/README.md) · [TJAL](../tjal/README.md) · [TJAP](../tjap/README.md) · [TJAM](../tjam/README.md) · [TJBA](../tjba/README.md) · [TJCE](../tjce/README.md) · [TJDFT](../tjdft/README.md) · [TJES](../tjes/README.md) · [TJGO](../tjgo/README.md) · [TJMA](../tjma/README.md) · [TJMT](../tjmt/README.md) · [TJMS](../tjms/README.md) · [TJMG](../tjmg/README.md) · [TJPA](../tjpa/README.md) · [TJPB](../tjpb/README.md) · [TJPR](../tjpr/README.md) · [TJPE](../tjpe/README.md) · [TJPI](../tjpi/README.md) · [TJRJ](../tjrj/README.md) · [TJRN](../tjrn/README.md) · [TJRS](../tjrs/README.md) · [TJRO](../tjro/README.md) · [TJRR](../tjrr/README.md) · [TJSC](../tjsc/README.md) · [TJSP](../tjsp/README.md) · [TJSE](../tjse/README.md) · [TJTO](../tjto/README.md)

### Federal

[TRF1](../trf1/README.md) · [TRF2](../trf2/README.md) · [TRF3](../trf3/README.md) · [TRF4](../trf4/README.md) · [TRF5](../trf5/README.md) · [TRF6](../trf6/README.md)

### Trabalhista

[TRT1](../trt1/README.md) · [TRT2](../trt2/README.md) · [TRT3](../trt3/README.md) · [TRT4](../trt4/README.md) · [TRT5](../trt5/README.md) · [TRT6](../trt6/README.md) · [TRT7](../trt7/README.md) · [TRT8](../trt8/README.md) · [TRT9](../trt9/README.md) · [TRT10](../trt10/README.md) · [TRT11](../trt11/README.md) · [TRT12](../trt12/README.md) · [TRT13](../trt13/README.md) · [TRT14](../trt14/README.md) · [TRT15](../trt15/README.md) · [TRT16](../trt16/README.md) · [TRT17](../trt17/README.md) · [TRT18](../trt18/README.md) · [TRT19](../trt19/README.md) · [TRT20](../trt20/README.md) · [TRT21](../trt21/README.md) · [TRT22](../trt22/README.md) · [TRT23](../trt23/README.md) · [TRT24](../trt24/README.md)

### Eleitoral

[TRE-AC](../tre-ac/README.md) · [TRE-AL](../tre-al/README.md) · [TRE-AP](../tre-ap/README.md) · [TRE-AM](../tre-am/README.md) · [TRE-BA](../tre-ba/README.md) · [TRE-CE](../tre-ce/README.md) · [TRE-DF](../tre-df/README.md) · [TRE-ES](../tre-es/README.md) · [TRE-GO](../tre-go/README.md) · [TRE-MA](../tre-ma/README.md) · [TRE-MT](../tre-mt/README.md) · [TRE-MS](../tre-ms/README.md) · [TRE-MG](../tre-mg/README.md) · [TRE-PA](../tre-pa/README.md) · [TRE-PB](../tre-pb/README.md) · [TRE-PR](../tre-pr/README.md) · [TRE-PE](../tre-pe/README.md) · [TRE-PI](../tre-pi/README.md) · [TRE-RJ](../tre-rj/README.md) · [TRE-RN](../tre-rn/README.md) · [TRE-RS](../tre-rs/README.md) · [TRE-RO](../tre-ro/README.md) · [TRE-RR](../tre-rr/README.md) · [TRE-SC](../tre-sc/README.md) · [TRE-SP](../tre-sp/README.md) · [TRE-SE](../tre-se/README.md) · [TRE-TO](../tre-to/README.md)

### Militar estadual

[TJMMG](../tjmmg/README.md) · [TJMRS](../tjmrs/README.md) · [TJMSP](../tjmsp/README.md)

### Superior / nacional

[STF](../stf/README.md) · [STJ](../stj/README.md) · [TST](../tst/README.md) · [TSE](../tse/README.md) · [STM](../stm/README.md)

## Log

- 2026-10-07 — Organização por 27 UFs e fichas individuais; processos/certidões e índices nacionais separados, memória local encaminhada aos documentos versionados.

## Verificação desta organização

- [x] 27 UFs com navegação para 92 fichas individuais (inclusive órgãos ainda sem integração).
- [x] 192 fontes judiciais e correlatas do registry distribuídas uma vez entre fichas e fontes nacionais;
  toda implementação `FonteProcessual` e todas as demais chaves do registry foram conferidas;
  fontes de nome genérico foram associadas pela classe/slug.
- [x] Caminhos de classes, contratos e referências conferidos no filesystem; links locais deste
  diretório resolvem. Fontes sem integração continuam explicitamente pendentes.
- [x] Memória local separada por tribunal e índices de entrada atualizados; contratos antigos
  preservados, sem mover arquivos nem quebrar docblocks. Nenhuma nova chamada processual paga.

O inventário é uma fotografia local de 07/10/2026, não um monitor de disponibilidade. Para
revalidá-lo, inicializar o Laravel no app como `www-data`, ler `FonteRegistry::todas()`, filtrar
as fontes judiciais/`FonteProcessual` e consultar `provider()`, `pronta()`, `tribunaisAtendidos()`,
`grausAtendidos()` e métodos de busca existentes. Conferir a classe por Reflection e o contrato
antes de atualizar os campos. Não chamar `consultar()` para fazer inventário.

## Estrutura por fonte institucional

`tribunais/` contém apenas os índices. Cada tribunal possui `provedores/<sigla>/README.md`
(visão geral), `fontes.md` (inventário) e os contratos/catálogos/smokes dos sistemas existentes.
Exemplo: `tjms/eproc.md`, `tjms/eproc-catalogo.md`, `tjms/eproc-smokes.md`.
No TJBA, `sistemas.md` reúne o contrato já multissistema, sem chamá-lo apenas de eproc.
Novas informações específicas devem nascer dentro do diretório do tribunal; regras de produto
ou de motor compartilhadas permanecem em seus buckets e são referenciadas por links.

- 2026-10-07 — Diretórios por tribunal substituem os diretórios por software; fichas e contratos
reunidos, links e memória atualizados, sem alteração funcional.
