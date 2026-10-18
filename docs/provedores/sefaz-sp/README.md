---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [provedor, origem, sefaz-sp]
---

# SEFAZ-SP — fontes e integrações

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

`cnd_estadual` também consulta esta origem quando `uf=SP`, pelo slug InfoSimples
`sefaz/sp/certidao-debitos` (`CndEstadualFonte::slugPara`). Smoke autorizado em 18/10/2026,
17h33 BRT, retornou `615`, API temporariamente pausada, sem cobrança e sem certidão.
Não comprova fechamento por horário nem funcionamento após a migração para o SIDEB.
A [página oficial atual](https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos)
publica disponibilidade em dias úteis, das 06h às 21h; o
[portal antigo](https://www10.fazenda.sp.gov.br/CertidaoNegativaDeb/Pages/ValidacaoCertidaoNegativa.aspx)
informa que novas emissões migraram ao SIDEB em 14/10/2026. Revalidar a integração antes de
prometer emissão na próxima janela. Evidência e limites no [ledger](smokes.md).

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-18 — CND-SP da Hidratop testada diretamente no provedor: `615`, API pausada, R$ 0,00; migração ao SIDEB e horário oficial conferidos, sem alteração de gates.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
