---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, cjf]
---

# CJF — fontes e integrações

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `email gerado para correlacao do pedido`.

Cinco chaves para três modalidades, com caminhos alternativos. Resultado por região efetivamente emitida, sem incluir TRF6 pelo título unificada. Região ausente/ilegível fica indeterminada na direta, não negativa; complemento reutiliza pedido/PDF. Revisar normalizador legado da revenda antes de tratá-lo como equivalente.

Prova revisada: Contrato registra cível/criminal/eleitoral PF, cinco regiões cada, lote784 em 28/09/2026. Prova histórica dos documentos não é descoberta processual nacional nem nova emissão nesta auditoria.

Referências: [contrato por região](cjf-certidao-unificada.md) e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cjf-certidao-unificada](cjf-certidao-unificada.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

**Dossiê CNPJ, 01/11/2026:** cível e criminal são complementos independentes da busca
processual. O contrato próprio preserva regiões emitidas/faltantes e pode retornar parcial ou
indeterminado. Não anunciar todos os TRFs pelo nome “unificada”; TRF6 não entra automaticamente.
Eleitoral medido é somente CPF e fica fora desta etapa. Provas no
[contrato](cjf-certidao-unificada.md); revisão no [ledger](smokes.md).
Fonte comercial e caminho direto não devem ser somados como acervos ou cobranças distintos.

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `rpa_cjf`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
