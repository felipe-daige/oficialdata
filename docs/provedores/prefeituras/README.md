---
status: em-andamento
atualizado: 2026-11-26
owner: OficialData
tags: [provedor, origem, prefeituras]
---

> **Seletor multi-origem:** este diretório descreve fontes que escolhem município, UF ou regional. Não representa um órgão único; contratos locais específicos ficam na instituição correspondente.

# Prefeituras — seletor municipal — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [Tributos Web](tributos-web.md): contrato da certidão de débitos do imóvel (IPTU) pela inscrição, sistema Smarapd/SIL.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `webcidadao`, `tributos_web`.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.
- [ ] **CND Municipal própria (pedido do Felipe, 2026-10-14).** Hoje sai pela InfoSimples, um endpoint por cidade (`pref/{uf}/{cidade}/cnd`): o mapa versionado tem 72 municípios distintos e 77 grafias/aliases (conferido em 15/10); própria só Piumhi/MG (WebCidadão). Fora disso a fonte fica fora de cobertura. Volume em 30 dias: Betim 2, Rio de Janeiro 2, Belo Horizonte 1, São Bernardo 1, Ribeirão Preto 1. Priorizar sistemas compartilhados por muitas prefeituras (ex.: WebCidadão) antes de cidade a cidade.
- [ ] **Certidão de débitos do imóvel (IPTU) fora de SP (26/11/2026).** `cnd_imovel_municipal` no Tributos Web: Vila Velha e Cariacica configuradas, fonte desligada até a primeira emissão com inscrição real. Contrato e pendências em [tributos-web.md](tributos-web.md).
- [x] Marca local dos 73 municípios distintos dos dois caminhos, resolvida por cidade + UF no resultado compartilhado; [acervo, precedência e validação](../../produtos/consulta-cnpj/README.md#marcas-oficiais-nas-cnds--15102026). Inventário de imagens não prova disponibilidade ou emissão da CND.

## Log

- 2026-11-26 — `cnd_imovel_municipal` a R$ 4,90 no Gratuito (decisão do Felipe), via `advocacia.precos`; a tela mostrava R$ 2,99 pela categoria `simples`. Fonte segue desligada.
- 2026-11-26 — Tributos Web (Smarapd/SIL): provider `tributos_web` e fonte `cnd_imovel_municipal` (certidão do imóvel pela inscrição), desligada; pedido sem login e captcha de imagem medidos em Vila Velha.
- 2026-10-15 — Marcas municipais nos resultados, com procedência/resolução/hash no acervo e revisão desktop/celular claro/escuro; corrigida a contagem de municípios versus aliases. Sem consulta fiscal externa ou alteração do contrato/conector; registro no ledger.
- 2026-10-14 — Pendência registrada: CND Municipal própria, começando por sistemas compartilhados.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
