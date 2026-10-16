---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, evidencias, cgu]
---

# CGU — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [portal-transparencia-smokes](portal-transparencia-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.


## 2026-10-16 — Contrato defensivo e acesso CEIS

JSON objeto (`{}` inclusive, ou objeto com chave numérica) não é lista JSON e não pode provar ausência nem fim de paginação. Se aparecer depois de página positiva, a relação inteira é descartada como `retry`; `[]` explícito continua a resposta vazia válida. A falha foi reproduzida por teste, sem evidência desses payloads em produção. Aplica-se às cinco fontes atuais do mesmo executor: CEIS/CNEP/CEPIM/leniência/CEAF. As referências históricas às quatro primeiras não excluem CEAF (`EndpointCgu::CEAF`).

Prova gratuita direta às13:44:54 UTC de16/10: GET CEIS página1 com o controle empresarial público já documentado no ledger; HTTP200, array JSON real com15 itens. Sem paginação, comprovante/RPA ou alteração do estado comercial. Comprova aceitação da credencial nesse endpoint nessa leitura, sem nova prova CEAF/CNEP/CEPIM/leniência. Resposta bruta e documentos não publicados.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta. Custo novo de origem/solver/custas R$0; sem mensagem externa de teste. Evidência sanitizada: `assets-privados/saude-contratos-cgu-datajud-20261016/`.
