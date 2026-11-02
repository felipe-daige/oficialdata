---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, sefaz-pb, cnd-estadual, atf]
---

# SEFAZ-PB — ATF em descoberta

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato de navegação medido e requisitos ainda por validar.
- [Catálogo operacional](catalogo-operacional.md): chave comercial e executor atual.
- [Smokes](smokes.md): ledger de navegação e futuras operações autorizadas.

## Estado atual

Chromium153 real no RPA existente alcançou o formulário público **como visitante**, sem
login SER. Não há provider, integração comercial ou documento PB homologado. Gate fechado;
chave `cnd_estadual`, preço, cota, ausência de fallback pago e abertura conjunta preservados.

O iframe publicado na página institucional de cidadão aponta para
`https://www4.sefaz.pb.gov.br/atf/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060&idSERVirtual=S&h=https://www.sefaz.pb.gov.br/ser/servirtual/credenciamento/info`.
A página de empresa publica `DIA_061`, cujo formulário/requisito de autenticação ainda não
foi medido nesta rodada. Não adivinhar esse contrato nem equiparar cidadão a CPF exclusivo:
o `DIA_060` oferece **IE/CNPJ/CPF**.

## Contrato parcial medido em 02/11

Frame `/atf/dia/DIAf_EmitirCertidaoDebito.do`, HTTP200, charset ISO-8859-1,
form POST para o mesmo caminho, **target vazio**. Campos: `hidAcao`, `hidHistorico`,
`hidLimpar`, **`hidMostrarCamposCPF`**, `rdbTpDocumento` (`1` IE, `2` CNPJ, `3` CPF),
`edtNrDocumento`, `g-recaptcha-response` e botão submit sem nome. Nenhum alvo preenchido.
Há reCAPTCHA e botão com callback `onSubmit`; a definição nativa valida e chama `form.submit()`.
Não invocar esse callback diretamente nem preencher token. Valores de captcha não são lidos.
CPF possui lógica de RG/órgão/UF; sua obrigatoriedade efetiva não foi homologada.

Isso difere do AP: target, campo adicional, captcha e callback próprios. A sonda independente
em `docker/rpa/src/sefaz-pb/` recusa o contrato AP, bloqueia todos os POSTs e apenas descreve
a estrutura pública. A primeira navegação levou6,611s incluindo espera deliberada de3s;
a sonda versionada posterior mediu **2,846s**, zero POST. Não são tempos de emissão.
O contador visível iniciou próximo de15min; é prazo anunciado na tela, não expiração medida.

A [Carta de Serviços](https://cartaservico.sefaz.pb.gov.br/saibamais.php?id=91)
publica gratuidade e atendimento online24h. Isso é requisito publicado, não disponibilidade
ou custo de emissão já demonstrados. O formulário orienta serviço distinto para opção ao
Simples Nacional; preservar essa distinção no futuro documento.

## Próximo ato e dependências

Próximo experimento autorizado pela instrução geral: um clique nativo com CNPJ próprio,
orçamento externoR$0, teto de um POST emissor, captura anterior ao visualizador e sem retry.
Primeiro registrar plano/marker e separar tráfego do captcha do POST ATF. O interceptador AP
barra POSTs de outros domínios e **não pode ser transplantado sem adaptação**.

Até aqui **não se testou o clique nem se demonstrou desafio interativo**. Presença de reCAPTCHA
não prova necessidade de solver, intervenção humana ou inviabilidade. Se o clique apresentar
desafio, pedir resolução humana específica no VNC mantendo esse formulário; não usar serviço pago.
Resposta, PDF, identidade, escopo, prazo, validação pública e reuso continuam pendentes.

## Validação e log

- [x] Formulário visitante e códigos publicados identificados, com Chromium real e zero POST.
- [x] Sonda independente e dois testes de contrato, inclusive rejeição de semântica AP.
- [ ] Clique controlado, documento e demais requisitos medidos antes de provider/integração.
- [ ] Alvos autorizados, fila/isolamento/duplicidade e abertura conjunta após homologação.

- 2026-11-02 — `DIA_060` visitante medido; reCAPTCHA observado sem concluir barreira humana.
  Sonda somente GET em2,846s; nenhum documento/solver/gate ou chamada paga.
