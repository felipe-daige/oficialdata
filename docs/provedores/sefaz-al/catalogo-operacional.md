---
status: em-andamento
atualizado: 2026-11-04
owner: OficialData
tags: [provedor, sefaz-al, cnd-estadual, piloto]
---

# AL — catálogo operacional

[Contrato](README.md) · [Ledger](smokes.md)

| Chave vendida | Origem | Executor vigente | Próprio em manutenção |
|---|---|---|---|
| `cnd_estadual`, `uf=AL` | SEFAZ-AL | `infosimples`, slug`sefaz/al/certidao-debitos`, conforme configuração | `sefaz_al_certidao`; PDF negativo próprio/solver por imagem e API por reuso medidos, job integrado implementado/testado, nova entrega funcional pendente; URLglobal vazia/gate fechado |

Origem, executor e chave comercial permanecem distintos. Nenhum novo card, preço, plano ou cota.
Negativa de tributos/obrigações acessórias da SEFAZ não recebe coberturaPGE por inferência.


Atualização04/11: orquestração do job implementada; prova funcional de nova emissão continua
pendente por classificação incorreta/limites do captcha. Recuperação do original03/11 pelo
atendente3027 validada. Não anunciar homologação nova a partir de testes locais ou processo ativo.

04/11,20h14 — HTTP200/success:false é falha; guarda exige success:true e bloqueia emissão mesmo
com botão nativo habilitado. Imagem/enunciado/assinatura/caixa são pareados novamente antes do
clique. Nenhum gasto/atoAL novo; correções locais não encerram a homologação funcional.
