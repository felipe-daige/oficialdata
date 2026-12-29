---
status: em-andamento
atualizado: 2026-12-28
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

Providers declarados no registry: `infosimples`, `portal_transparencia`, `listas_publicas`.

## Pessoas Expostas Politicamente (lista mensal)

`pep_cgu` (slug `cgu/pep`) roda só na base própria, sobre o zip mensal do Portal da Transparência
(`/download-de-dados/pep/{AAAAMM}`), sem a APIKey, a R$ 0. O CPF vem mascarado: o achado exige os 6
dígitos visíveis e o nome, e é indício. A lista não traz parentes nem colaboradores e sai com meses
de atraso (em 28/12/2026, o último mês era 10/2026). **Fechada ao público.** Contrato, medidas,
licença e bloqueios: [listas públicas](../../plataforma/camada-consultas/listas-publicas.md).

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-12-28 | `pep_cgu` na base própria, fechada ao público; nada em produção.

- 2026-12-24 | Garantia-Safra confirma pagamentos até o teto, identifica totais parciais e distingue CPF de NIS na resposta vazia.

- 2026-12-24 | Garantia-Safra registrado para PF e fechado até a prova real do fluxo completo. [Medição por NIS](smokes.md#garantia-safra).

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.


## Respostas desconhecidas e credencial — 16/10/2026

- [x] JSON objeto (`{}` inclusive, ou objeto com chave numérica) não é lista JSON e não pode provar ausência nem fim de paginação. Se aparecer depois de página positiva, a relação inteira é descartada como `retry`; `[]` explícito continua a resposta vazia válida. A falha foi reproduzida por teste, sem evidência desses payloads em produção. Aplica-se às cinco fontes atuais do mesmo executor: CEIS/CNEP/CEPIM/leniência/CEAF. As referências históricas às quatro primeiras não excluem CEAF (`EndpointCgu::CEAF`).

Prova gratuita direta às13:44:54 UTC de16/10: GET CEIS página1 com o controle empresarial público já documentado no ledger; HTTP200, array JSON real com15 itens. Sem paginação, comprovante/RPA ou alteração do estado comercial. Comprova aceitação da credencial nesse endpoint nessa leitura, sem nova prova CEAF/CNEP/CEPIM/leniência. Resposta bruta e documentos não publicados.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta.

Log16/10/2026: contrato defensivo e prova gratuita limitada ao CEIS; ledger atualizado no mesmo commit.


## Canários de credencial e contrato por endpoint — 16/10/2026

- [x] Cinco alvos independentes derivados de `EndpointCgu`: CEIS/CNEP/CEPIM/leniência/CEAF. GET de página1 global, sem parâmetro CPF/CNPJ ou alvo individual; confere array JSON real não vazio e campos/tipos reconhecidos de todos os itens, incluindo blocos de pessoa/sanção específicos de cada família. Usa dados públicos em memória somente para verificar estrutura, sem persistir nomes/documentos ou produzir comprovante. Lista global vazia não prova o schema e gera `CONTRATO_ALTERADO`; isto não muda o contrato válido `[]` da consulta por alvo. Prova direta pelo comando com `--sem-aviso` em16/10 14:16:23–14:16:24 UTC: cinco HTTP200/VIVO. Não mede paginação completa, filtragem ou vigência material de cada sanção.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`.

Log16/10/2026: cinco endpoints próprios incluídos no monitor periódico compartilhado; rotação manual e consulta integral continuam com seus limites.

## Garantia-Safra

- [x] Consulta federal de pagamentos por pessoa física, custo de origem R$ 0,00. A chave comercial é `garantia_safra` e o slug é `portal-transparencia/garantia-safra`.
- [ ] Provar o fluxo completo por CPF antes de liberar. A listagem municipal e a leitura por NIS validam a amostra de teste. A fonte continua fora de `advocacia.fontes_publicas_liberadas`.

Contrato do [Swagger da CGU](https://api.portaldatransparencia.gov.br/swagger-ui/index.html), conferido em 24/12/2026 no [OpenAPI](https://api.portaldatransparencia.gov.br/v3/api-docs). GET sob `/api-de-dados`, com `chave-api-dados` somente no header.

| Consulta | Caminho | Query obrigatória |
|---|---|---|
| PF | `safra-codigo-por-cpf-ou-nis` | `codigo` (CPF ou NIS, 11 dígitos), `pagina` (desde 1) |
| Beneficiários do município | `safra-beneficiario-por-municipio` | `mesAno` (AAAAMM), `codigoIbge`, `pagina` |
| Total municipal | `safra-por-municipio` | `mesAno` (AAAAMM), `codigoIbge`, `pagina` |

A fonte usa só a consulta individual. Se o alvo trouxer NIS, ele tem preferência. Cada item de `SafraDTO` precisa corresponder ao alvo pelo NIS ou pelo CPF publicado em `beneficiarioSafra`. Com o CPF mascarado, a conferência cobre os seis dígitos visíveis. O bloco guarda mês e ano de `dataMesReferencia`, `municipio.nomeIBGE`, `municipio.uf.sigla` e `valor`. A contagem corresponde aos registros de pagamento e a soma é feita em centavos. O ano é o de referência do pagamento. A origem omite a safra agrícola e o estado de saque. A indicação de pagamento registrado deriva da presença na lista.

Somente HTTP 200 com `[]` na primeira página confirma ausência. Falha da API, limite de taxa persistente, resposta inválida ou falha em página posterior gera nova tentativa. Ao atingir o teto com pagamentos válidos, o bloco confirma o recebimento com `relacao_parcial: true`. A contagem e o valor total cobrem apenas os primeiros registros exibidos. A mensagem de ausência identifica o documento consultado (CPF ou NIS). A consulta dispensa o robô de comprovantes de sanções e o canário sem documento. Na publicação, reiniciar os workers pelo fluxo de deploy para carregar a nova fonte.
