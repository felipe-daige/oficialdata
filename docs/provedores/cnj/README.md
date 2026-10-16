---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, origem, cnj]
---

# CNJ — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cnj-improbidade](cnj-improbidade.md): contrato/contexto técnico existente; observar sua data.
- [improbidade-catalogo](improbidade-catalogo.md): contrato/contexto técnico existente; observar sua data.
- [improbidade-smokes](improbidade-smokes.md): contrato/contexto técnico existente; observar sua data.
- [improbidade](improbidade.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `cnj_improbidade`, `datajud`, `infosimples`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-08 — SEEU: normalização defensiva e corte local do resumo explícito, sem liberar gates/roteamento nem consumir InfoSimples. Homologação GO bloqueada; investigação/contrato em [TJGO](../tjgo/projudi.md#ampliacao-gratuita--contratos-e-limites-verificados-em-08102026), provas em [smokes](smokes.md#2026-10-08--seeu-revisao-gratuita-no-recorte-go).

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## SEEU complementar — verificação em 12/10/2026

A ressalva criminal TJMS `Sem SEEU` foi incorporada ao catálogo, em nível atenção, com texto
compartilhado de leitura. Natureza criminal baseada no PDF real 664117: `feitos criminais`.

A fonte existente `cnj_seeu_processos` consulta processos via InfoSimples; não emite a certidão
complementar. Continua com gates próprios, sem homologação PF/MS nesta sessão. Consulta processual
não substitui certidão. A medição de WAF de 08/10 é histórica, não prova indisponibilidade atual.

O [manual oficial SEEU](https://docs.seeu.pje.jus.br/docs/documentacao-tecnica/manual_certidao_antecedentes/)
documenta o SOAP `certidaoAntecedentesCriminaisWebService`: exige usuário jurídico externo e senha,
nome, filiação materna, nascimento, finalidade e CPF do solicitante. Finalidade Civil classifica a
certidão; Criminal destina-se a servidores internos. Pode filtrar tribunal. O serviço fornece dados
para confecção da certidão: ainda é necessário comprovar emissão de documento oficial para MS.
As [instruções de autenticação](https://docs.seeu.pje.jus.br/docs/documentacao-tecnica/requisitos_autenticacao_webservices)
orientam solicitar usuário e código do serviço ao administrador nacional. Não há acesso autorizado
comprovado para esta plataforma. Próximo passo: confirmar elegibilidade/credencial e homologar o
contrato e documento; não anunciar cobertura integral nem usar acesso interno indevido.
Nenhuma solicitação de acesso enviada e nenhuma chamada paga SEEU realizada nesta pesquisa.

## PDPJ/Jus.br autenticado — 15/10/2026

Login concluído pelo usuário no navegador humano existente, via gov.br/certificado. A entrada `https://www.jus.br/?sso_auth` usa Keycloak `sso.cloud.pje.jus.br/auth/realms/pje/` e broker `acessogovbr`. O agente não digitou credenciais nem resolveu desafio com serviço pago. A sessão autorizada abriu os dois serviços oficiais; não copiar cookies ou tokens entre hosts.

**Processos gerais:** entrar por `https://portaldeservicos.pdpj.jus.br/`, que abriu `/home`. A rota de catálogo `/consulta` ficou em Carregando na primeira visita; isso não significou falha do login. Formulário efetivo `input[name=numeroProcesso]`, busca pelo botão Buscar. Controle público previamente usado no Projudi `5582515-22.2022.8.09.0011`: resposta HTTP200 em `/api/v2/processos`, total1, CNJ conferido, tribunal TJGO, sigilo0, tramitação ativa com157 movimentações e9 partes. Não houve coleta de documentos integrais nem comprovação de descoberta por CPF/CNPJ, paginação ou cobertura integral.

**Consulta Criminal:** `https://consulta-criminal.pdpj.jus.br/` chegou autenticado a `/tela-consulta`; campos `strCpf`, `strNome`, `strNomeMae`, `strDataNascimento`. O próprio serviço declara escopo exclusivo SEEU e informa que a consulta não constitui folha de antecedentes. Formulário autenticado não comprova consulta por CPF: nenhuma foi submetida. A conferência de identidade da entrada própria disponível não coincidiu integralmente com o perfil autenticado; teste documental suspenso, sem enviar CPF de terceiro ou salvar esse documento no catálogo.

**Encadeamento reutilizável:** `docker/rpa/ferramentas/govbr-encadear.mjs` declara os alvos `pdpjprocessos` e `pdpjseeu`, grupo `pdpj`. Reconhecimento exige host, caminho e campos reais. O broker gov.br já era suportado. Usar `--nova-aba` no navegador compartilhado para preservar as abas anteriores. O monitor compartilhado agora inclui ambos os serviços, com GET de observação e reentrada por SSO quando possível, sinais independentes e sem copiar cookies. Expiração/renovação após perda real e integração comercial continuam sem homologação; `VIVO` comprova o formulário reconhecido nesta leitura, não disponibilidade contínua ou consulta comercial.

- [x] Login humano, formulários autenticados e positivo público TJGO por CNJ comprovados.
- [ ] Conector comercial com sessão renovável, descoberta documental/paginação e persistência/replay por essa origem; gates existentes preservados.
- [ ] Resultado real da consulta criminal por documento próprio com identidade conferida; certidão complementar SOAP mantém requisitos separados.

Log15/10/2026: login PDPJ resolvido, consulta pública TJGO real com157 atos e alvos incluídos no encadeamento;30 testes de lógica aprovados. Provas sanitizadas em `assets-privados/pdpj-20261015/`; [ledger](smokes.md#2026-10-15--pdpj-autenticado-e-consulta-tjgo). Sem nova despesa.

## Vigilância PDPJ e contrato DataJud — 15/10/2026

- [x] PDPJ Processos e Criminal inscritos no vigia existente, com sinais independentes e repetidos em produção.
- [x] DataJud: envelope desconhecido/contagem incompatível não vira processo ausente; conexão sem resposta alimenta o observador existente.
- [ ] Renovação PDPJ após expiração, consulta criminal por identidade própria e integração comercial continuam abertas.

PDPJ Processos teve uma leitura indefinida na raiz e voltou a VIVO; `/home` é continuação medida.
GET periódico não prova refresh de token nem amplia cobertura. Detalhes, mecanismos e limites na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

**DataJud:** APIKey configurada foi aceita em POST gratuito com `size=0` e `query.match_none`,
HTTP200 com `hits.hits=[]` e `hits.total.value=0/relation=eq`; nenhuma pessoa/processo consultado.
O provider agora exige lista e contagem explícitas/coerentes; HTML/JSON de erro, null e peça sem
estrutura retornam retry. Não há sessão humana/OAuth a manter; rotação de APIKey é manual.

Log 15/10/2026: vigilância compartilhada PDPJ e contrato defensivo DataJud validados por sinais reais e falhas simuladas, sem emissão/solver ou gates novos.


## DataJud: falha parcial e ausência comprovada — 16/10/2026

- [x] DataJud exige array JSON real em `hits.hits`; um objeto vazio não vira lista de peças. Rejeita `error`, timeout declarado e shards falhos, inclusive com peças positivas. Total não pode ser menor que as peças recebidas; negativo exige contagem zero e `relation=eq` (limite inferior `gte` não comprova ausência). Falhas retornam `retry`, preservando o fluxo de saúde existente. Campos opcionais ausentes não são inventados; não há nova garantia sobre atraso ou todos os índices.

Prova gratuita direta às13:44:46 UTC de16/10: POST em `api_publica_tjsp/_search` com `size=0/query.match_none`, sem CNJ ou pessoa; HTTP200, array real vazio, total0/eq, `timed_out=false`, `_shards.failed=0`. Comprova acesso nesse índice, sem consulta processual ou prova dos demais índices.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta.

Log16/10/2026: testes reproduziram falso negativo em resposta parcial/objeto; guardas corrigidas. Renovação PDPJ e integração comercial permanecem pendentes.
