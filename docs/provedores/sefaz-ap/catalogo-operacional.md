---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, catalogo, sefaz-ap]
---

# SEFAZ-AP — catálogo operacional

[Estado](README.md) · [Contrato](certidao-debitos.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, `uf=AP` | Normal:`infosimples`,`sefaz/ap/certidao-debitos`; condicional:`sefaz_ap_certidao` | Fonte AP fora do registry; gate`cnd_estadual_direta_ap` fechado. Atendente`http://rpa:3018` implantado/configurado, ato próprio E2E9,04s/original comprovado em02/11 |

Origem institucional, executor e chave comercial são distintos. Preço/cota continuam em
`CatalogoFontesAvulsas`, `config/consultas.php` e planos; não criar card/chave nova.
Gate fechado; sem fallback pago após selecionar executor próprio. Abertura conjunta das novas UFs.
Ato CNPJ próprio: custo externoR$0, PDF original negativo arquivado no segundo ato autorizado.
Amostra inicial E2E9,04s/R$0 e dois alvos autorizados com originais/execução serial em02/11; volume sustentado e demais desfechos
pendentes. Controles/horários novos nas emissões medidas, sem dedup
observada. Fonte própria limitada a PJ/CNPJ numérico; CPF/IE continuam no caminho
comercial existente, sem prometer sua homologação própria.

02/11,21h: conta comum em Kernel/banco/fila privados entregou original7103.2BA3.9EB8.811F;
carga100intençõesRPA+20API exclusivamente local. Novos gates/porta pública continuam fechados;
validade calculada/escopo/situação literal preservados no bloco. [Prova/limites](smokes.md).
