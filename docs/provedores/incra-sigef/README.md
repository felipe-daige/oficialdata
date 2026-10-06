---
status: em-andamento
atualizado: 2026-10-06
owner: OficialData
tags: [incra, sigef, rpa, parcelas]
---

# INCRA/SIGEF — contrato próprio

Origem: `https://sigef.incra.gov.br/consultar/parcelas/`. Mesma chave de produto
`sigef_parcelas`; implementação em [SIGEF RPA](../../plataforma/rpa/sigef-parcelas.md).
A consulta na origem é gratuita; classificação hCaptcha é custo nosso, não revenda.

## Contrato medido

- F5 TSPD exige Chrome honesto. A sessão existente abre o formulário depois do
  botão oficial “Entrar” e do handshake SSO, sem pedir interação humana nesta rodada.
- O aviso de certificado PJ restringe o perfil, mas **não impede esta consulta**.
- Campo do alvo localizado pelo rótulo `CPF/CNPJ do(a) Detentor(a)`, nunca pelo name.
- hCaptcha normal/checkbox, sitekey `9954f5b6-4250-4e52-aaee-5628161a5776`.
  **Rolar o iframe até a área visível antes do clique**. Ler texto de iframe escondido
  não prova erro: “tente novamente” existe mesmo no DOM inicial.
- Após token na própria aba, clicar “Pesquisar”: o handler POSTa
  `/recaptcha/validacao` com `h-captcha-response` e `X-CSRFToken`; somente no
  sucesso submete o formulário. Não enviar por cliente HTTP externo.
- Sem marcador de relação ou de ausência explícita, devolver falha sem cobrança.
  Nunca tratar login, F5, captcha ou relação ilegível como negativa.

## Estado

- [x] SSO existente reutilizado sem humano; formulário e grade nove imagens medidos.
- [x] Relação positiva (94 totais, páginas 1/2) e negativa próprias medidas; provider, nó delta e atendente ativos.

## Log

- 2026-10-05 — formulário recuperado por SSO existente, grade hCaptcha acessível;
  primeiro smoke de classificação preparado no ledger antes do gasto.

## Implementação em homologação

`CONSULTAS_SIGEF_PARCELAS_PROVIDER` escolhe `infosimples` (padrão) ou
`rpa_sigef_parcelas`; `RPA_SIGEF_HABILITADO` começa false. Seleção própria
sem habilitação é indisponível, nunca revenda implícita. `RPA_SIGEF_BASE_URL`
aponta exclusivamente ao nó dedicado (`http://rpa-sigef:3000`); timeout 180 s.
POST `/sigef/parcelas/consultar` recebe `documento` só dígitos e `pagina` inteiro
1..5, header `Authorization: Bearer RPA_TOKEN`. Não recebe login/cookie gov.br.

Servidor delta autentica e enfileira pedido com deadline no volume compartilhado.
Respostas aceitas pelo DTO exigem `estado=SUCESSO|VAZIO`, alvo e página conferidos,
`total_registros`, `total_paginas`, `parcelas` coerentes e `arquivo` PDF relativo
a `rpa/sigef/`. Falha/timeout sem resultado comprovado não é cobrado.
Nó delta e atendente implantados. GET F5 corrigido preservando submit original e aguardando novo documento no retorno SSO.

- 2026-10-05 — Seleção/gate, DTO e broker testados, sem ativação; custo conhecido
  USD 0.084 no ledger, uma tarefa recusada sem custo informado; relação própria pendente.

## Ativação — 2026-10-06

Usuário pediu troca: parcelas seleciona `rpa_sigef_parcelas`, habilitado, nó delta
`rpa-sigef-20261006-a` implantado, atendente ativo, negativa própria pelo Laravel
com PDF e positiva de 94 parcelas pelo Chrome. Detalhes da parcela continua
InfoSimples. Testes: 32 PHP, 14 Node; fixtures próprias positivas/negativa.

- 2026-10-06 — Corrigidos SSO/F5, parser de total global, atendente, comprovante e
  classificação na aba; instruções de teste e operação no documento RPA.
