---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, memoria, tribunais]
---

# Memória judicial — estados e tribunais

**Comece por [Estados](estados.md).** A frente atual é **Tocantins → TJTO → certidões**.
SEEU e SICAP ficam pendentes no [TJTO](tjto.md). Esta organização não altera gates nem fontes.

## Documentos neste diretório

- [Estados](estados.md): 27 UFs, tribunais relacionados e sequência de trabalho.
- Uma ficha `<tribunal>.md`: processos, certidões, fontes verificadas, limites, provas e próximo passo.
- [Fontes nacionais](fontes-nacionais.md): índices/serviços compartilhados, separados dos tribunais.
- [Referências](referencias.md): localização de todo o contexto judicial inventariado.

## Autoridade e manutenção

A ficha é a memória de trabalho do tribunal; contratos continuam em `provedores/<sistema>/` e
smokes continuam append-only. Estes arquivos são um índice de órgãos, **não novos provedores**:
a regra dos três arquivos continua valendo para cada integração. Não duplicar contratos inteiros.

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

[TJAC](tjac.md) · [TJAL](tjal.md) · [TJAP](tjap.md) · [TJAM](tjam.md) · [TJBA](tjba.md) · [TJCE](tjce.md) · [TJDFT](tjdft.md) · [TJES](tjes.md) · [TJGO](tjgo.md) · [TJMA](tjma.md) · [TJMT](tjmt.md) · [TJMS](tjms.md) · [TJMG](tjmg.md) · [TJPA](tjpa.md) · [TJPB](tjpb.md) · [TJPR](tjpr.md) · [TJPE](tjpe.md) · [TJPI](tjpi.md) · [TJRJ](tjrj.md) · [TJRN](tjrn.md) · [TJRS](tjrs.md) · [TJRO](tjro.md) · [TJRR](tjrr.md) · [TJSC](tjsc.md) · [TJSP](tjsp.md) · [TJSE](tjse.md) · [TJTO](tjto.md)

### Federal

[TRF1](trf1.md) · [TRF2](trf2.md) · [TRF3](trf3.md) · [TRF4](trf4.md) · [TRF5](trf5.md) · [TRF6](trf6.md)

### Trabalhista

[TRT1](trt1.md) · [TRT2](trt2.md) · [TRT3](trt3.md) · [TRT4](trt4.md) · [TRT5](trt5.md) · [TRT6](trt6.md) · [TRT7](trt7.md) · [TRT8](trt8.md) · [TRT9](trt9.md) · [TRT10](trt10.md) · [TRT11](trt11.md) · [TRT12](trt12.md) · [TRT13](trt13.md) · [TRT14](trt14.md) · [TRT15](trt15.md) · [TRT16](trt16.md) · [TRT17](trt17.md) · [TRT18](trt18.md) · [TRT19](trt19.md) · [TRT20](trt20.md) · [TRT21](trt21.md) · [TRT22](trt22.md) · [TRT23](trt23.md) · [TRT24](trt24.md)

### Eleitoral

[TRE-AC](tre-ac.md) · [TRE-AL](tre-al.md) · [TRE-AP](tre-ap.md) · [TRE-AM](tre-am.md) · [TRE-BA](tre-ba.md) · [TRE-CE](tre-ce.md) · [TRE-DF](tre-df.md) · [TRE-ES](tre-es.md) · [TRE-GO](tre-go.md) · [TRE-MA](tre-ma.md) · [TRE-MT](tre-mt.md) · [TRE-MS](tre-ms.md) · [TRE-MG](tre-mg.md) · [TRE-PA](tre-pa.md) · [TRE-PB](tre-pb.md) · [TRE-PR](tre-pr.md) · [TRE-PE](tre-pe.md) · [TRE-PI](tre-pi.md) · [TRE-RJ](tre-rj.md) · [TRE-RN](tre-rn.md) · [TRE-RS](tre-rs.md) · [TRE-RO](tre-ro.md) · [TRE-RR](tre-rr.md) · [TRE-SC](tre-sc.md) · [TRE-SP](tre-sp.md) · [TRE-SE](tre-se.md) · [TRE-TO](tre-to.md)

### Militar estadual

[TJMMG](tjmmg.md) · [TJMRS](tjmrs.md) · [TJMSP](tjmsp.md)

### Superior / nacional

[STF](stf.md) · [STJ](stj.md) · [TST](tst.md) · [TSE](tse.md) · [STM](stm.md)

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
