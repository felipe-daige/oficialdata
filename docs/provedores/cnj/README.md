---
status: em-andamento
atualizado: 2026-10-12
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
