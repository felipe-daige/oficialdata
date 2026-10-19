---
status: em-andamento
atualizado: 2026-10-19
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

- [x] Marca local para as 27 UFs nos resultados de CND, incluindo MG própria; identificação pelo lugar consultado, com [acervo e validação](../../produtos/consulta-cnpj/README.md#marcas-oficiais-nas-cnds--15102026). Sem mudança de disponibilidade, contrato ou execução.
- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.
- [ ] **CND Estadual própria (pedido do Felipe, 2026-10-14).** Hoje toda UF sai pela InfoSimples, um endpoint por UF (`sefaz/{uf}/certidao-debitos`), exceto MG, que já é própria (CDT por mTLS, [sefaz-mg](../sefaz-mg/README.md)). Volume em 30 dias: SP 13, MS 5, DF 3, RJ 2, SC 1 — começar por SP e MS. Cada UF é um site diferente: medir formulário, captcha e documento antes de prometer.

## Log

- 2026-10-18 — Ficha CND usa cadastro anterior como contexto local, com data, sem repetir Receita por UF. Atualização cadastral explícita continua única e independente; sem alteração do conector/escopo estadual. Validação sintética no ledger.
- 2026-10-18 — Revisão final: seleção de CND Estadual dispensa consulta cadastral implícita, preservando a seleção explícita; cadastro histórico deduplicado e painel auxiliar removido. Contrato da origem/UF/resolver mantido, sem nova emissão. Workers sinalizados para recarga graciosa; provas no ledger.
- 2026-10-18 — Correção de apresentação do lote991: rede central e ficha consolidada distinguem as UFs, preservando brasões e resultados individuais. Contratos/executores mantidos; leitura local confirmou AC/AL/ES, sem reemissão. Prova sintética no ledger.
- 2026-10-18 — CND avulsa admite seleção explícita de UFs no modal, com as27 marcas locais, cotação/revisão e lotes por estado. Resolver, credenciais, janela, conectores e gates mantidos; indisponibilidade é conferida por UF antes de cobrar. Validação sintética no ledger, sem emissão paga ou ampliação de homologação.

- 2026-10-15 — Marcas estaduais nos resultados e índice lateral, preservadas nos dois temas; procedência/resolução/hash registrados. Revisão sintética e testes locais, sem nova emissão ou débito; registro no ledger.
- 2026-10-14 — Pendência registrada: CND Estadual própria por UF, priorizada pelo volume de 30 dias.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Incidente Gabriel — PE, MG e RS — 19/10/2026

- [x] PE: lista gov.br de produção MG/PE; credencial existente agora segue nos parâmetros. Sem credencial, gate impede chamada. Aceitação/consentimento ainda não homologados; nenhuma chamada paga nova.
- [ ] MG403 nos lotes1010/1027: causa desconhecida e fonte continua `fatal`, sem veredito. Não inferir ausência de IE: o provider já registra CEMIG sem IE com emissão. Proposta: comparar artefatos existentes de sucesso/falha (token, solicitante, alvo, horário, API versus portal) e reproduzir com humano no portal oficial, sem solver/fallback pago automático. Revenda só em teste pontual autorizado.
- [ ] RS620 nos lotes1018/1028: texto genérico menciona decisão judicial/pagamentos rejeitados; não prova que RJ causou a falha, irregularidade ou impossibilidade definitiva de emissão online. Proposta: diagnóstico específico por UF+conteúdo e correção localizada de encoding, preservando texto bruto. A resposta não contém veredito; não repetir automaticamente. Eventual exceção de cobrança/estorno exige decisão expressa, sem alterar globalmente todos os620 (contrato atual mantém erro_participante cobrado).
- [ ] PI no lote1015 (matriz `04648053000174`, primeira CND PI da base): `200` com `mensagem` "Operação realizada com sucesso", `conseguiu_emitir=false`, `status` nulo. O comprovante sintetizado da InfoSimples diz "SEFAZ / PI / Solicitar Certidão Negativa de Débitos": a rota só SOLICITA e não devolve documento, então a tela fica sem veredito e o lote foi cobrado como sucesso. Falta descobrir no contrato onde se busca a certidão solicitada (ou se ela vai por e-mail) antes de vender PI de novo.
- [ ] Decisão do operador 19/10: não reconsultar nem avisar o cliente até MTE, MG, RS e PI estarem corrigidos; depois rerodar tudo de uma vez, atualizar o lote dele e mandar uma única mensagem com os PDFs. Sem estorno.

Log: 19/10/2026 — PE configurada e diagnósticos MG/RS revalidados em persistência/código; propostas ainda pendentes, sem movimentação financeira ou nova emissão.

Revisão financeira local19/10: `ConsultaLote::totalEstornado()` = R$0 e `custoLiquido()` = R$4,90 em cada lote RS1018/1028. Proposta ao operador: exceção de devolução dos R$9,80 pela ausência de veredito, somente após OK expresso; nada lançado. Não confundir custo faturado pelo fornecedor com veredito entregue, nem aplicar exceção global a todos os620.
