---
status: em-andamento
atualizado: 2026-12-28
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


## 2026-10-16 — Cinco canários CGU independentes

Cinco alvos independentes derivados de `EndpointCgu`: CEIS/CNEP/CEPIM/leniência/CEAF. GET de página1 global, sem parâmetro CPF/CNPJ ou alvo individual; confere array JSON real não vazio e campos/tipos reconhecidos de todos os itens, incluindo blocos de pessoa/sanção específicos de cada família. Usa dados públicos em memória somente para verificar estrutura, sem persistir nomes/documentos ou produzir comprovante. Lista global vazia não prova o schema e gera `CONTRATO_ALTERADO`; isto não muda o contrato válido `[]` da consulta por alvo. Prova direta pelo comando com `--sem-aviso` em16/10 14:16:23–14:16:24 UTC: cinco HTTP200/VIVO. Não mede paginação completa, filtragem ou vigência material de cada sanção.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`. Custo de origem/solver/custas R$0, sem emissão, mensagem externa de teste ou alteração de sessão/browser/container. Prova HTTP não é homologação de toda consulta.

## Garantia-Safra

24/12/2026 | Beneficiário público de Quixeramobim (CE), referência abril/2024. Cinco GETs gratuitos, custo total R$ 0,00. Duas listagens municipais na página 1 retornaram 15 registros cada. Duas leituras por NIS na página 1 retornaram um pagamento de R$ 1.200,00 e a página 2 retornou lista vazia. Fixture anonimizada em `tests/Fixtures/Consultas/portal-transparencia/garantia-safra.json`. Prova por CPF pendente. Fonte fechada.

24/12/2026 (produção, depois do deploy de 1ba9ecf96) | Mesmo beneficiário público de Quixeramobim (CE): 1 GET da listagem municipal (abril/2024, 15 itens) + 1 GET por NIS pelo `PortalTransparenciaProvider` da fonte `garantia_safra`. `sucesso`, `billable` falso, bloco SUCESSO com 1 pagamento de R$ 1.200,00 (2024-04), relação completa. Custo R$ 0,00. Fonte aberta em seguida.

## PEP, lista mensal

28/12/2026 | Zip real da competência 10/2026, já baixado, carregado pelo importador num schema descartável do banco de teste da worktree: 133.773 linhas, 2,4 MB, 15 s, tabela de 62 MB. Custo R$ 0,00. Nenhuma execução em produção, nem smoke de consulta. Fonte fechada.

29/12/2026 | Carga da competência 10/2026 em produção por `listas:sync`: 133.773 linhas. Custo R$ 0,00. Fonte fechada.
