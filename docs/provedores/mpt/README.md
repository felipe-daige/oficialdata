---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, mpt]
---

# MPT — fontes e integrações

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `UF que resolve PRT`.

Certidão da Procuradoria Regional escolhida, não carteira de tribunais trabalhistas. Conferir documento e não inventar validade ausente. Chave comercial e direta não somam cobertura/cobrança.

Prova revisada: PF aceita na implementação; prova PF por PRT/veredito não localizada nas referências examinadas. Não herdar prova PJ ou de outra regional.

Referências: `CertidaoMptFonte`/`CertidaoMptDiretaFonte` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

**Dossiê PJ — revisão 01/11/2026:** chave `certidao_mpt`, direta `certidao_mpt_direta`,
provider `mpt_certidoes`. UF seleciona Procuradoria Regional; certidão regional não é
varredura nacional de processos trabalhistas. Documento pesquisado é conferido e validade
não declarada permanece nula. Captcha/egresso e modalidade regional têm condições próprias.
Código `CertidaoMptDiretaFonte`/provider/leitor; revisão e provas no [ledger](smokes.md).

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `mpt_certidoes`.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
