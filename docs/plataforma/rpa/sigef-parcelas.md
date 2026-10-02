---
status: pendente
atualizado: 2026-09-30
owner: OficialData
tags: [sigef, incra, imovel-rural, recon, govbr, f5-tspd, caminho-proprio]
---

# INCRA/SIGEF — Parcelas por detentor (caminho próprio de `sigef_parcelas`)

> **É RPA, e o mais caro dos quatro.** Hoje a fonte sai 100% pela revenda
> (`incra/sigef/parcelas`, R$ 0,25 medido, ~60–96 s). Motivo do pedido: lote #807, em que o recibo
> do `612` derrubou o worker 3× e a fonte foi paga 3×. Fase 0 feita em 2026-09-30, **R$ 0,00**.

## O que se mediu

- `sigef.incra.gov.br/consultar/parcelas/` fica atrás de **F5 TSPD** (desafio JS `bobcmn`): `curl`
  nu leva "Request Rejected"; com cabeçalhos de navegador leva a página do desafio (6,8 kB), nunca
  o formulário. A home (`/`) abre. Mesmo padrão dos portais da Prodam em [`geosampa.md`](geosampa.md),
  onde o Chrome honesto passa o desafio mas **o cookie não transfere para cliente HTTP**.
- Login é **gov.br OIDC** (`client_id=sigef.incra.gov.br`, escopo `govbr_confiabilidades`).
- **Consulta terceiro:** sim. A revenda manda o `cpf`/`cnpj` do ALVO com o `login_cpf`/`login_senha`
  do SOLICITANTE (credencial de sistema, `consultas.govbr.*`), e o `620` de 1ª vez se resolve
  autorizando o app no gov.br da conta de login — não do alvo.
- **Dados abertos não servem:** o Acervo Fundiário (`certificacao.incra.gov.br/csv_shp/`) também
  passou a exigir gov.br, e o shapefile de parcelas, pelo layout conhecido, traz parcela, RT,
  matrícula e situação, **não o CPF/CNPJ do detentor** — não resolve busca por titular. (Layout não
  reconferido hoje; conferir se alguém quiser reabrir.)

## O que isso exige

1. Sessão gov.br **humana** (VNC, [`playbook-rpa-novo.md` §1.1](playbook-rpa-novo.md)), encadeada
   para o SIGEF, com **keep-alive próprio da aplicação** — o gov.br sozinho morre em ~90 min (§1.1.3).
   Custo operacional recorrente: alguém reloga quando cair.
2. Chrome honesto para o TSPD, e a consulta **dentro da aba** (o cookie não sai do navegador).
3. Rota nova no RPA = imagem delta em nó próprio (como o `rpa-cjf` e o `rpa-crf`), nunca rebuild
   nem recreate do `rpa-1` — a imagem dele diverge da working tree e recriar derruba as sessões.
4. Resposta lenta da própria origem (a revenda leva ~60–96 s) — o timeout é da origem, não dela.

## Antes de construir, o teste barato (§1.1 do playbook)

Com uma sessão gov.br viva do encadeamento, abrir `/consultar/parcelas/` no Chrome honesto e ver:
(a) o formulário aceita CPF/CNPJ de terceiro sem certificado digital? (b) o TSPD passa? (c) quanto
dura a sessão do SIGEF com toque periódico? Se (a) falhar, parar aqui.

## Teste barato feito (2026-10-02)

Feito no Chrome honesto do login humano (`rpa-1`, rótulo `tjsp-eproc-processos`), R$ 0:

- ✅ **TSPD passa** no Chrome honesto: `consultar/parcelas/` abre o formulário.
- ✅ **Não exige login** para consultar (o Felipe confirmou no VNC). Logado pelo gov.br, o SIGEF só
  avisa que as funções "do perfil" pedem certificado — a consulta não é uma delas.
- ✅ A **pesquisa avançada aceita "CPF/CNPJ do(a) Detentor(a)"** de terceiro (campo de nome
  embaralhado pelo F5 — localizar pelo RÓTULO, nunca pelo `name`), além de nome, CNS, matrícula,
  código da parcela, SNCR, credenciado e vértice.
- 🔴 **O envio tem hCaptcha** (`modulo_recaptcha.js` → `js.hcaptcha.com/1/api.js?render=explicit`).
  Sem resolver, o "Pesquisar" não dispara (medido por automação: nenhuma navegação).

Próximo passo para construir: resolver o hCaptcha dentro da aba (o `TwoCaptcha` tem o modo de grade
`grade-hcaptcha`; o hCaptcha da Receita só passou com o Chrome honesto amd64 — memória de
`cnd_federal`) e ler a relação. Sem isso, a fonte continua na revenda.

## Alternativa que não é caminho próprio

O defeito que motivou o pedido (worker caindo no recibo do `612`, fonte paga 3×) é do **nosso**
lado — comprovante/job — e existe com qualquer provider. Consertá-lo independe desta frente.
