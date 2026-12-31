---
status: em-andamento
atualizado: 2026-12-28
owner: OficialData
tags: [provedor, origem, ue]
---

# União Europeia: fontes e integrações

[Índice de origens](../origens.md) | [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução e disponibilidade.
- [Smokes](smokes.md): provas existentes e regra para novas medições.

## Contrato e autoridade

`ue_sancoes` (slug `ue/sancoes`) roda só na base própria (`listas_publicas`): o arquivo aberto
publicado pela origem (Comissão Europeia) é carregado no banco `rfb` por `listas:sync ue`, a R$ 0. Não há
revenda. O arquivo sai de `https://webgate.ec.europa.eu/fsd/fsf/public/files/xmlFullSanctionsList_1_1/content?token=dG9rZW4tMjAxNw`, sem credencial (a URL mora em `config/listas_publicas.php`).

Busca nominal com score de semelhança, pessoas e empresas. O resultado é indício e exige revisão
humana. **A fonte está fechada ao público.** Contrato, carga, busca, medidas, licença e bloqueios:
[listas públicas](../../plataforma/camada-consultas/listas-publicas.md).

## Próximos passos e manutenção

- [ ] Primeira carga em produção e prova pelo `consulta:smoke-fonte`, depois do deploy.
- [ ] Confirmar a licença de reuso do arquivo antes de vender.
- [ ] Decidir o selo neutro das listas por nome antes de vender.

## Log

- 2026-12-28: fonte na base própria, com agenda e painel. Nada em produção.
