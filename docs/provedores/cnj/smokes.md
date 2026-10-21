---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, evidencias, cnj]
---

# CNJ — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [improbidade-smokes](improbidade-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.


<a id="2026-10-08--seeu-revisao-gratuita-no-recorte-go"></a>

## 2026-10-08 — SEEU: revisão gratuita no recorte GO

Entrada/login públicos 200; pesquisa pública 405 Human Verification/AWS WAF, sem solver ou
login. Nenhum InfoSimples chamado e nenhum positivo GO homologado. Gates/roteamento/preço
preservados. Correção da fonte existente: resposta malformada INDETERMINADA, sem falsa negativa
ou acervo parcial; corte do resumo explicitado sem reduzir o total recebido.

Pint aprovado; 75 testes/458 asserções nas suítes SEEU/Projudi/OAB, com HTTP/solver simulados.
Custo efetivo R$ 0. Provas e pendências detalhadas no [ledger TJGO](../tjgo/projudi-smokes.md#2026-10-08--ampliacao-processual-sem-gastos);
contrato do recorte em [Projudi/SEEU](../tjgo/projudi.md#ampliacao-gratuita--contratos-e-limites-verificados-em-08102026).

## 2026-10-12 — ressalva e pesquisa SEEU

Ressalva criminal baseada no PDF 664117 incorporada ao catálogo. Documentação oficial de
certidões e autenticação SEEU consultada gratuitamente; serviço exige acesso autorizado ainda
não comprovado. Nenhuma consulta de pessoa/ato SEEU, custo R$0; nenhum gate SEEU aberto.

Validação: 24 testes/177 asserções TJMS+SEEU aprovados no container e banco isolados; Pint aprovado. Ressalva usa componente compartilhado existente; revisão visual específica deste novo texto não executada. Configuração de produção em cache não foi recarregada nesta etapa.

## 2026-10-13 — SEEU público com controles GO

Cinco tarefas AWS WAF novas: desafio405 → token → redirecionamento/HTTP200 em `seeu-consulta-pub.pje.jus.br`; formulário/POST real, sessão persistente. Controle antigo do usuário não encontrado; três CNJs pesquisados publicamente, dois positivos e um não encontrado. Detalhes apontam PDPJ. Sem login interno, certidão, chamada InfoSimples ou ativação dos gates. Tarefas/tráfego não liquidados, sem custo total presumido. [Contrato observado](README.md#consulta-publica-seeu--13102026). Provas privadas `assets-privados/tjgo-integracao-20261013/seeu-controles/` e irmãos; dados pessoais/cookies/proxy não publicados. Supera o bloqueio histórico do formulário, sem homologar integração comercial.


## 2026-10-13 — Auditoria offline da ficha e entrada PDPJ

Releitura dos controles0/2 em `tjgo-integracao-20261013/seeu-controles` confirmou ficha pública completa de metadados e partes; retifica interpretação anterior de mera relação. Movimentos requerem POST AJAX derivado da sessão, ainda não coletado. GET público sem identificadores da PDPJ/Jus.br chegou ao formulário SSO HTTP200, sem login. Web fetch retornou403, enquanto GET do host chegou200: registrar por caminho, sem indisponibilidade universal. Revisão automática recusou GET com CNJ; não executado, autorização específica solicitada. CustoR$0, sem solver, token ou gates novos. Provas/hashes em `assets-privados/tjgo-continuacao-20261013/`; contrato corrigido no README.

## 2026-10-13 — Movimentos SEEU, tentativa AJAX

POST derivado da ficha e sessão pública existentes retornou HTTP200 com mensagem de acesso negado, não movimentos nem lista vazia. Nenhum solver novo; tráfego não liquidado. Evidências privadas `assets-privados/tjgo-continuacao-20261013/seeu-movimentos/`. Integração de movimentos/SSO continua pendente.


## 2026-10-14 — SEEU público: ficha, AJAX e acervo reais

Continuação e custos autorizados. CNJs de controle GO já encontrados em publicações públicas em 13/10; nenhum CPF/nome/credencial enviados e nenhum contato. Ensaio inicial executou ficha + AJAX imediatamente na mesma sessão e confirmou 107 eventos. A prova anterior de AJAX, com sessão usada depois para outras consultas, retornou Acesso negado/HTTP 200 e não foi aceita como sucesso.

Provider final `seeu_publico` na chave nacional existente entregou:

| Controle público | Comarca e competência | Eventos recebidos | Inválidos conservados no cru | Válidos gravados / replay |
|---|---|---|---|---|
| 0041994-04.2018.8.09.0017 | Bela Vista de Goiás / execução penal | 107 | 1 | 106 / 106 |
| 7000164-10.2024.8.09.0087 | Itumbiara / execução penal | 270 | 4 | 266 / 266 |

CNJs, classe 386, assunto 7791 e sigilo Público conferidos; partes/metadados preservados. Sequência integral 1..última e conteúdo validados, além do HTTP. Normalizado Positiva significa processos encontrados, sem concluir condenação atual ou certidão positiva. `PersistenciaProcessos` em banco exclusivo e rollback preservou grau 1, fonte nacional, capa/partes e todos os 106/266 atos válidos; replay sem duplicação/notificação. Hash só por data/texto teria reduzido os atos a 95/246; sequência própria evita perda de 11/20 eventos.

Provas: `assets-privados/tjgo-fechamento-20261014/seeu-{imediato,provider,final}/` e `seeu-acervo.json`. Primeiro smoke do provider respondeu retry por WAF sem solução; segundo controle passou. Reexecução após correção de Referer confirmou ambos. Uma tarefa AWS WAF explicitamente registrada no ensaio imediato, mais chamadas ao solver nos smokes do provider; os manifests destes últimos não individualizam tarefas/custos. Sem custo individual, saldo, liquidação ou tráfego medidos; não inferir custo zero nem faturamento de cada tentativa. Nenhuma chamada InfoSimples, débito de cliente ou gate comercial alterado.

PDPJ no Chrome humano existente: aba própria em Jus.br chegou ao formulário SSO completo em `sso.cloud.pje.jus.br`, com identificação/senha; nenhum login realizado, outras abas preservadas. Prova `pdpj-sso-completo/`. Falta sessão autorizada/ação humana. Isso não homologa descoberta por CPF, PDPJ ou liberação comercial.

Validação conjunta: 152 testes aprovados / 795 asserções, uma fixture histórica privada ausente (teste pulado); Pint aprovado. Novos testes usam identidade inteiramente sintética. Interface e seis certidões automáticas preservadas. [Ficha TJGO](../tjgo/README.md#homologação-real-de-carteira-e-seeu--14102026).


## 2026-10-15 — PDPJ autenticado e consulta TJGO

Usuário concluiu login gov.br/certificado por VNC no navegador existente. Jus.br autenticado e duas abas próprias, preservando os outros serviços. Portal geral abriu pela raiz em `/home`; primeira entrada `/consulta` presa em Carregando foi superada. Consulta do controle público `5582515-22.2022.8.09.0011` respondeu HTTP200 `/api/v2/processos`, total1, TJGO, sigilo0,157 movimentos/9 partes, CNJ conferido. Formulário SEEU autenticado em `/tela-consulta`; nenhuma consulta criminal por CPF realizada, pois conferência da identidade de teste não coincidiu integralmente com o perfil logado. Entradas temporárias documentais descartadas.

Encadeamento reconhece os dois serviços pelo grupo `pdpj`;30 testes de lógica (16 encadeamento/14 manutenção) aprovados e classificação medida nas abas reais. Execução real do CLI `--alvos pdpj --nova-aba` concluiu os dois alvos `AUTENTICADO`, com sessão `SEM_MANUTENCAO`; prova adicional `encadeamento-cli.json`. Nova opção `--nova-aba` preserva abas existentes. Sem promessa de keep-alive, conector comercial, certidão, acesso sigiloso ou cobertura geral. Provas sanitizadas `assets-privados/pdpj-20261015/{manifest,encadeamento}.json`; resposta bruta permanece privada no RPA. Sem credenciais digitadas pelo agente, solver novo, emissão, InfoSimples, débito de cliente ou desembolso.

## 2026-10-15 — Vigilância PDPJ e contrato DataJud

Monitor parado desde 09/10 foi religado no Chrome humano ativo, sem reiniciar recursos ou copiar
cookies; PDPJ Processos/Criminal passaram a relatar individualmente. Formulários VIVO em ciclos
repetidos; uma leitura indefinida do Processos na raiz recuperou posteriormente. A consulta TJGO
com157 atos já registrada não foi repetida. Renovação após expiração e conector comercial pendentes.

DataJud: POST gratuito `size=0/query.match_none` em índice público retornou HTTP200 com lista vazia
e contagem explícita zero; chave configurada aceita. Não consultou CNJ, pessoa ou certidão. Novos
testes simulam bloqueio/HTML, erro JSON, hits nulos, contagem incompatível e peça inválida: retry.

[matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026); evidências sanitizadas em `assets-privados/auditoria-fontes-proprias-20261015/`.
Custo novo R$0, nenhuma emissão, solver pago ou mensagem externa de teste.


### Localização dos artefatos — organização de 15/10/2026

Os registros anteriores e seus resultados permanecem intactos. Os artefatos foram movidos sem alteração de conteúdo; localização atual:

- `assets-privados/tjgo-continuacao-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-continuacao-20261013`.
- `assets-privados/tjgo-fechamento-20261014` → `assets-privados/tecnico/tribunais/tjgo/tjgo-fechamento-20261014`.
- `assets-privados/tjgo-integracao-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-integracao-20261013`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.
- `assets-privados/pdpj-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/pdpj-20261015`.
- `assets-privados/tecnico` → `storage/app/arquivo-assets-20261015/historico-referencia/tecnico`.


## 2026-10-16 — DataJud, contrato defensivo e sonda sem processo

DataJud exige array JSON real em `hits.hits`; um objeto vazio não vira lista de peças. Rejeita `error`, timeout declarado e shards falhos, inclusive com peças positivas. Total não pode ser menor que as peças recebidas; negativo exige contagem zero e `relation=eq` (limite inferior `gte` não comprova ausência). Falhas retornam `retry`, preservando o fluxo de saúde existente. Campos opcionais ausentes não são inventados; não há nova garantia sobre atraso ou todos os índices.

Prova gratuita direta às13:44:46 UTC de16/10: POST em `api_publica_tjsp/_search` com `size=0/query.match_none`, sem CNJ ou pessoa; HTTP200, array real vazio, total0/eq, `timed_out=false`, `_shards.failed=0`. Comprova acesso nesse índice, sem consulta processual ou prova dos demais índices.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta. Custo novo R$0, sem mensagem externa de teste ou sessão humana tocada. Evidência sanitizada: `assets-privados/saude-contratos-cgu-datajud-20261016/`. Não comprova renovação PDPJ nem consulta integral.


## 2026-10-16 — Canários DataJud por índice e falha atual

58 alvos independentes derivados de `TribunalCnj::siglas()`, o mesmo mapa utilizado pelo provider para transformar segmento CNJ em índice. Não é nova promessa de cobertura: o canário detecta falha de cada índice esperado, inclusive endpoint não acessível. POST `_search` com `size=0/query.match_none={}`, sem CNJ, pessoa ou resultado processual. Exige lista real vazia, total0/eq, `timed_out=false`, shards falhos0 e nenhum `error`. Timeout segue a configuração do provider, limitado a5–45s, com leitura de stream limitada; não busca chave nova automaticamente. Sucesso de TJAP/TJMT não encerra incidente TJSP ou outro índice.

Recon sem processo: índices TJAP/TJMT devolveram HTTP200 com contrato vazio íntegro, enquanto vários outros sofreram timeout. Pelo canário real, TJSP às14:17:22 UTC retornou ERRO_REDE/HTTP0 após30,37s. Sonda de diagnóstico confirmou cURL28, DNS/TCP/TLS concluídos e sem primeiro byte em30s. Não chama falha de sessão expirada ou chave revogada; sucesso anterior TJSP às13:44 não prova estado atual.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`. Custo novo R$0; nenhuma consulta processual, emissão, solver ou mensagem de teste externa. Execução agendada e varredura completa são provas separadas.

Complemento de prova pelo comando real16/10: TJAP retornou ERRO_REDE/HTTP0 às14:18:33 UTC (30,37s), apesar de200 no recon anterior; TJMT VIVO/HTTP200 às14:19:03 UTC (29,69s). Não é recuperação global do DataJud. Os sinais por índice preservam a oscilação sem classificar como chave revogada ou processo ausente.

Recon concluído14:22 UTC:58 índices esperados,6 HTTP200 (TJAP/TJMT/TRT15/TRT22/TRT23/TRT24) e52 timeouts sob limite de12s. Não equivale a52 quedas comprovadas: essa janela é menor que o timeout normal30s do canário/provider. O canário real já comprovou TJSP/TJAP ERRO_REDE em30s e TJMT aprovado em29,69s. Nenhum outro índice foi promovido a saudável por associação.

Execução automática comprovada16/10: ciclo iniciado14:20:29 UTC e concluído14:25:49 UTC,16 medições/39 adiadas entre os55 índices elegíveis; os três medidos manualmente ainda estavam dentro do próprio intervalo. Log `catalogo=87/houve_falha=true`; não se declarou sucesso global. Orçamento5min impede iniciar outra medição após o prazo, mas a requisição em curso termina no próprio timeout: duração real5min20s, inferior à trava8min. No mesmo ciclo, TJPE/TJPI aprovaram em18,93s/27,99s, enquanto outros índices falharam em30s. Adiados conservam leitura antiga e prioridade na próxima rodada; não são aprovações.

Resposta DataJud que declara `timed_out=true` ou shards falhos é ERRO_REDE (falha da busca), não mudança de schema ou processo ausente. Schema/contagem desconhecidos continuam CONTRATO_ALTERADO.


## Primeira leitura adiada não é falha comprovada — 16/10/2026

- [x] Canário público INICIANDO significa inscrito, ainda sem medição; antes da primeira leitura não pode gerar falha técnica em20min. Só avisa silêncio se ultrapassar6h20min sem concluir a primeira verificação. Quando a primeira medição falha, a janela20min começa nessa medição, sem incluir tempo de fila. Reinscrição após cache limpo preserva estado/data/falha comprovados do espelho, sem rejuvenescer sinal ou apagar incidente. Alvos com falha real continuam avisando e somente VIVO do próprio alvo permite recuperação; não foi apagada marca de incidente para simular normalização.

Falha reproduzida por2 testes antes da correção.73 testes/423 asserções aprovados depois (canário/vigia), com fila/HTTP/notificações simulados, mais cenário de cache limpo; Pint em2 arquivos aprovado. Produção: antes34 INICIANDO classificados falha_publica,18 VIVO e6 ERRO_REDE. Após correção e avanço normal da rodada:28 INICIANDO sem falha,24 VIVO,6 ERRO_REDE com falha preservada. Contagens são fotografias de16/10, sem promover alvos aguardando a saudáveis ou afirmar consulta integral. Nenhuma mensagem externa de teste, consulta paga ou reinício de browser/container. Evidências sanitizadas: `assets-privados/saude-canarios-inicializacao-20261016/`.

Log16/10/2026: corrigida classificação de espera como falha após expansão DataJud; silêncio e falhas reais permanecem independentes.


## Infraestrutura central — 20/10/2026, retomada noturna

Em23:57UTC, GET nas entradas PDPJ processos e PDPJ SEEU em abas próprias do serviço comLease chegou ao broker sso.cloud.pje.jus.br. Sem autenticação confirmada, pesquisa ou extração. Keep-alive reativado na cópia persistente.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.
