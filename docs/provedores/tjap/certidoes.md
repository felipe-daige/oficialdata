---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjap, certidao]
---

# TJAP — distribuição cível para PF e PJ

[Visão geral](README.md) · [Estados](../tribunais/estados.md)

## Medido em 31/12/2026

- **Portal e bloqueio.** O [site oficial](https://www.tjap.jus.br/portal/) rotula o acesso como Certidão Negativa. A [Carta de Serviços 2026, p. 12](https://www.tjap.jus.br/portal/images/documentos/Ouvidoria/documentos/carta_de_servico_ao_cidacao_atualizada_2026_link_normal.pdf#page=12) encaminha ao mesmo [Tucujuris](https://tucujuris.tjap.jus.br/pages/certidao-publica/certidao-publica.html). O GET de abertura às 20h19 BRT retornou **HTTP 403**, com `cf-mitigated: challenge`. A leitura no Tucujuris foi encerrada nesse ponto. O desafio de acesso veio antes do formulário.
- **Custo e entrega divulgados.** A Carta documenta emissão cível **gratuita e eletrônica**, orienta preencher os dados e gerar o documento, e não indica prazo numérico ou o meio exato de entrega. O contato do Distribuidor de Macapá na Carta serve para atendimento e não define a abrangência da pesquisa. [Carta de Serviços 2026, p. 12](https://www.tjap.jus.br/portal/images/documentos/Ouvidoria/documentos/carta_de_servico_ao_cidacao_atualizada_2026_link_normal.pdf#page=12)
- **Conferência.** A [página institucional Validar Documentos](https://www.tjap.jus.br/portal/validar-documentos.html) abriu e aponta para [Consultar autenticidade no Tucujuris](https://tucujuris.tjap.jus.br/pages/consultar-autenticidade/consultar-autenticidade.html). O destino fica no host bloqueado e não foi consultado. Campos de conferência e validade da certidão ficaram sem confirmação.
- **Termos e terceiros.** O termo institucional veda usos comerciais de conteúdos hospedados no portal sem permissão expressa do Tribunal. Também prevê republicação de conteúdos públicos com atribuição. Nesse texto não foi localizada cláusula específica sobre robôs ou pedido de certidão em nome de terceiros. O alcance do termo sobre a integração com o Tucujuris e regras próprias do serviço ficam em aberto. [Termo de Uso do TJAP, itens 3 e 4](https://www.tjap.jus.br/portal/termo-uso)

## Não medido

Login, tipo de captcha do formulário, campos obrigatórios e disponibilidade para PF e PJ, cobertura de 1º/2º grau e estadual/por comarca, prazo e forma de entrega, emissão positiva, prazo de validade e formato da API. O rótulo Certidão Negativa não resolve o comportamento quando há processo. Nenhum HTML ou JavaScript de emissão ficou acessível nesse host.

**Viabilidade PF/PJ: depende.** A medição esbarrou no bloqueio de entrada. A próxima evidência deve vir de documentação oficial ou de um canal que o TJAP indique para integração, incluindo as condições de uso comercial.
