---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, mpf]
---

# MPF — fontes e integrações

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`.

Certidão de procedimentos MPF, validade declarada de 30 dias, não lista nacional de ações judiciais. Documento inválido/divergente ou falha não vira negativa. Chave comercial pode ser executada pelo caminho próprio.

Prova revisada: Contrato registra PF autorizada negativa na viabilidade de 28/09/2026. Não é positivo PF nem prova de completude de acervo.

Referências: [contrato MPF](mpf-certidao.md) e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [mpf-certidao](mpf-certidao.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

**Dossiê PJ — revisão 01/11/2026:** chave `certidao_mpf`, direta `certidao_mpf_direta`,
provider `rpa_mpf`, serviço `mpf/certidao`. Certidão de procedimentos do MPF, não de todos os
processos judiciais. Identidade é conferida contra documento certificado; positiva pode
listar procedimentos. Validade de 30 dias lida do PDF. Revenda e própria são execuções
alternativas do mesmo produto, com preço pelo catálogo. Contrato em [mpf-certidao](mpf-certidao.md).

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `rpa_mpf`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
