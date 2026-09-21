---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjpr, scmpp, projudi, processos]
---

# TJPR — SCMPP/Projudi oficial

## Documentos neste diretório

- [Catálogo](catalogo.md): serviços e custo.
- [Smokes](smokes.md): evidência operacional.

## Contrato verificado

[Manual oficial](https://www.tjpr.jus.br/documents/d/planejamento/servico-de-consulta-as-movimentacoes-processuais-publicas-automatizado-scmpp-pdf) e [WSDL de produção](https://projudi.tjpr.jus.br/projudi_consulta/webservices/projudiIntercomunicacaoWebService222?wsdl), lidos em 2026-09-20. MNI 2.2.2, SOAP 1.1, operação `consultarProcesso`. Não usa DataJud ou DJEN.

O WSDL exige `idConsultante` e `senhaConsultante`, apesar de o manual dizer “Manifestante”. Senha = MD5(código privado + data `yyyyMMdd` de São Paulo). Enviados: `numeroProcesso`, `movimentos=true`, `incluirCabecalho=true`, `incluirDocumentos=false`. Esse é o contrato técnico legado; não é fundamento para exigir novo cadastro do usuário.

Namespaces: operação `http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/`; parâmetros `http://www.cnj.jus.br/tipos-servico-intercomunicacao-2.2.2`; dados `http://www.cnj.jus.br/intercomunicacao-2.2.2`.

## Norma e comportamento de produção (2026-09-20)

A [Resolução 532-OE, de 23/03/2026](https://portal.tjpr.jus.br/pesquisa_athos/anexo/7150778), art. 5º §5º, determina que o acesso “prescindirá de prévio cadastramento ou do uso de login e senha”. Entretanto, os dois endpoints de produção testados retornam `sucesso=false`:

- Sem elementos de credenciais: `Usuário web service ou login não informado.`
- Credenciais vazias: `Usuário web service ou login não informado.`
- Credenciais inventadas: `Usuário não encontrado.`

O WSDL exige ambos os campos. Não foi localizada página pública de cadastro; não solicitar senha pessoal do Projudi. O contato com SETI deve pedir cumprimento do §5º e indicação do endpoint/configuração de acesso anônimo, anexando essas respostas como evidência. Não afirmar que nenhum endpoint anônimo existe apenas com base nesses testes. O §6º determina ocultar complementos de movimentações nas consultas públicas automatizadas.

## Implementação e limites

`TjprScmppProvider`, `Scmpp/ProcessoParser` e duas fontes `TjprScmpp*GrauFonte` adaptam o retorno para `data[0].processos[]`, reaproveitando persistência, acompanhamento, cobrança e estorno existentes.

Só por número CNJ: **não oferece descoberta por CPF/CNPJ** e não entra na vitrine dessa busca. Capa, nomes das partes/advogados, valor da causa, órgão, assuntos e movimentos públicos passam por allowlist. Classe/assunto nacionais sem descrição chegam como códigos. Não persiste sexo, raça, parentesco, e-mail ou endereços pessoais. Ordena movimentos do mais recente ao mais antigo. Complementos são descartados pelo parser conforme §6º da Resolução 532-OE, mesmo se recebidos no SOAP.

Sigilo, `sucesso=false`, Fault, HTML, XML inválido e número divergente geram `retry`, jamais “nada consta”. DTD/entidades externas recusados. Não retorna envelope ou mensagem de autenticação nos erros.

Peças binárias não são baixadas. No 2º grau, sem `#sequencial`, o serviço retorna o recurso raiz de maior sequencial; **não enumeramos todos os recursos da árvore**. Não anunciar integralidade das peças ou de todos os recursos associados.

## Operação

- `TJPR_SCMPP_HABILITADO=false` por padrão.
- `TJPR_SCMPP_ID_CONSULTANTE` e `TJPR_SCMPP_CODIGO`: segredos do credenciamento; nunca registrar em doc/log.
- `TJPR_SCMPP_TIMEOUT=40`; endpoints por grau em `config/consultas.php`.
- Sem credencial a fonte não fica pronta, impedindo venda antes do débito.
- Fallback **assistido**: [portal público](https://consulta.tjpr.jus.br/projudi_consulta/), disponível na prévia de cobertura. Formulário tem reCAPTCHA Enterprise e ação assinada; raspagem automática não foi implementada sem contrato de resposta medido.

## Fases e testes

- [x] Contrato, adaptador, registro, gates e testes sem rede.
- [ ] Esclarecimento da SETI sobre acesso anônimo (§5º) e consulta real positiva nos dois graus.
- [ ] Homologar captura inicial, reconsulta e diferença de movimentos antes de ativar.

`TjprScmppTest` e `ProcessosSulTest`: XML **sintético derivado do WSDL**, não fixture de produção.

## Log

- 2026-09-20 — SCMPP integrado ao motor com habilitação condicionada a credenciamento/homologação; fallback assistido e limites documentados.

- 2026-09-20 — Norma confrontada com SOAP real: dois endpoints ainda exigem identificação; gates mantidos desligados, contato passa a solicitar cumprimento do §5º.
