---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, origem, cgu]
---

# CGU — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [portal-transparencia-catalogo](portal-transparencia-catalogo.md): contrato/contexto técnico existente; observar sua data.
- [portal-transparencia-smokes](portal-transparencia-smokes.md): contrato/contexto técnico existente; observar sua data.
- [portal-transparencia](portal-transparencia.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `portal_transparencia`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.


## Respostas desconhecidas e credencial — 16/10/2026

- [x] JSON objeto (`{}` inclusive, ou objeto com chave numérica) não é lista JSON e não pode provar ausência nem fim de paginação. Se aparecer depois de página positiva, a relação inteira é descartada como `retry`; `[]` explícito continua a resposta vazia válida. A falha foi reproduzida por teste, sem evidência desses payloads em produção. Aplica-se às cinco fontes atuais do mesmo executor: CEIS/CNEP/CEPIM/leniência/CEAF. As referências históricas às quatro primeiras não excluem CEAF (`EndpointCgu::CEAF`).

Prova gratuita direta às13:44:54 UTC de16/10: GET CEIS página1 com o controle empresarial público já documentado no ledger; HTTP200, array JSON real com15 itens. Sem paginação, comprovante/RPA ou alteração do estado comercial. Comprova aceitação da credencial nesse endpoint nessa leitura, sem nova prova CEAF/CNEP/CEPIM/leniência. Resposta bruta e documentos não publicados.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta.

Log16/10/2026: contrato defensivo e prova gratuita limitada ao CEIS; ledger atualizado no mesmo commit.
