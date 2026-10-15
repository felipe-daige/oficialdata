---
status: em-andamento
atualizado: 2026-10-14
owner: OficialData
tags: [provedor, origem, sefaz-estaduais]
---

> **Seletor multi-origem:** este diretório descreve fontes que escolhem município, UF ou regional. Não representa um órgão único; contratos locais específicos ficam na instituição correspondente.

# Secretarias estaduais da Fazenda — seletor — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.
- [ ] **CND Estadual própria (pedido do Felipe, 2026-10-14).** Hoje toda UF sai pela InfoSimples, um endpoint por UF (`sefaz/{uf}/certidao-debitos`), exceto MG, que já é própria (CDT por mTLS, [sefaz-mg](../sefaz-mg/README.md)). Volume em 30 dias: SP 13, MS 5, DF 3, RJ 2, SC 1 — começar por SP e MS. Cada UF é um site diferente: medir formulário, captcha e documento antes de prometer.

## Log

- 2026-10-14 — Pendência registrada: CND Estadual própria por UF, priorizada pelo volume de 30 dias.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
