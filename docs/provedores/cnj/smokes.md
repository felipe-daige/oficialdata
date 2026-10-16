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


## 2026-10-16 — DataJud, contrato defensivo e sonda sem processo

DataJud exige array JSON real em `hits.hits`; um objeto vazio não vira lista de peças. Rejeita `error`, timeout declarado e shards falhos, inclusive com peças positivas. Total não pode ser menor que as peças recebidas; negativo exige contagem zero e `relation=eq` (limite inferior `gte` não comprova ausência). Falhas retornam `retry`, preservando o fluxo de saúde existente. Campos opcionais ausentes não são inventados; não há nova garantia sobre atraso ou todos os índices.

Prova gratuita direta às13:44:46 UTC de16/10: POST em `api_publica_tjsp/_search` com `size=0/query.match_none`, sem CNJ ou pessoa; HTTP200, array real vazio, total0/eq, `timed_out=false`, `_shards.failed=0`. Comprova acesso nesse índice, sem consulta processual ou prova dos demais índices.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta. Custo novo R$0, sem mensagem externa de teste ou sessão humana tocada. Evidência sanitizada: `assets-privados/saude-contratos-cgu-datajud-20261016/`. Não comprova renovação PDPJ nem consulta integral.
