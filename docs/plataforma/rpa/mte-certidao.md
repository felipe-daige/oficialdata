---
status: em-andamento
atualizado: 2026-09-28
owner: OficialData
tags: [rpa, mte, sit, certidao, govbr, turnstile, caminho-direto]
---

# Certidão de Débitos Trabalhistas do MTE — caminho direto (`mte_certidao_debitos`)

## Contexto

Hoje a `mte_certidao_debitos` sai da InfoSimples (`mte/certidao-debitos`, **R$ 0,275 médio**, 20
chamadas até 2026-09-27). É uma das certidões da ordem (1) da nova escada de planos, em que a
certidão incluída no plano tem de custar perto de zero (memory `project_planos_vs_jusfy_2026_09`).

Quem emite é a **SIT/Coordenação-Geral de Recursos**, no eProcesso
(`eprocesso.sit.trabalho.gov.br`). O que ela certifica são **multas da fiscalização do trabalho**
(autos de infração e notificações de débito de FGTS/CS). Não é a CNDT do TST, que trata de
execuções trabalhistas.

## Estado atual (2026-09-28)

- [x] Fase 0: contrato medido sem custo (anônimo e depois autenticado)
- [x] Login pelo e-CNPJ entra no **encadeamento** do gov.br (alvo `mte` em
      `docker/rpa/ferramentas/govbr-encadear.mjs`), sem login próprio
- [x] **Emite para QUALQUER documento**, não só para o da conta logada. Provado com CNPJ de terceiro
- [x] Keep-alive da sessão da aplicação ligado (`manter --alvos …,mte`), medição do teto em curso
- [ ] Provider no Laravel (caminho direto da fonte, via `CaminhoDiretoResolver`)
- [ ] PF provada (o formulário tem `CPF Empregador`; ainda não emitimos para CPF)
- [ ] Teto da sessão da aplicação medido

## Contrato medido

**Login.** ASP.NET Core com OIDC direto no gov.br: `/login/Gov_Br?returnUrl=…` → 302
`sso.acesso.gov.br/authorize?client_id=eprocesso.sit.trabalho.gov.br&response_mode=form_post`.
Quem abre `/Certidao/Emitir` sem login é mandado para `/Entrar`, então estar em `/Certidao/Emitir`
já prova a sessão. Com o gov.br vivo o SSO fechou **sozinho**, sem tela de "Autorizar" (a conta do
e-CNPJ já tinha autorizado). O `620` que a InfoSimples devolvia era exatamente essa autorização
manual pendente na conta *deles*.

**Sessão da aplicação.** Cookies `.AspNetCore.Cookies` (chunked `C1`/`C2`) +
`.AspNetCore.Antiforgery.*`, **todos de sessão** (sem `expires`). O prazo mora no servidor e só
medindo; por isso o `mte` entrou no `govbr-manter` (a cada 5 min).

**Formulário** (`/Certidao/Emitir`, tela logada):

- `inscricaoEmpregadorDropdownList` (Kendo): `0` = CNPJ Empregador · `1` = CPF Empregador
- `Consulta.NrInscricao`: documento **livre**. O texto da tela diz *"Informe a inscrição do
  empregador"* e *"Qualquer que seja o CNPJ utilizado na consulta (da matriz ou de uma filial), a
  certidão emitida abrangerá todos os estabelecimentos da empresa"*

**Emissão.** `POST /Certidao/Emitir` por XHR, com corpo JSON
`{"NrInscricao":"<só dígitos>","Response":"<token Turnstile>"}`, responde `200 application/json`
`{"docPdfBase64":"…","nrInscricao":"…"}` (PDF de ~23 KB). Emissão gratuita.

- 🔴 **Há Cloudflare Turnstile INVISÍVEL** (sitekey `0x4AAAAAAADmO53BvDcITDDL`, `render=explicit`).
  No Chrome honesto do login humano ele resolveu sem desafio nenhum. Por HTTP puro não há token.
  O pedido tem de nascer no navegador logado, como no atendente do CCC, e não por `curl` com
  cookie exportado
- Tempo de resposta não medido com precisão (o script esperava 20 s fixos)

**Veredito.** Vem no próprio PDF, título `POSITIVA` / `NEGATIVA`, com a frase `CONSTAM` /
`NÃO CONSTAM débitos decorrentes de autuações`. A positiva traz **ANEXO** com um bloco por
estabelecimento: `PROCESSO` (eletrônico/físico), `SITUAÇÃO` (ex.: *Ag. pagamento / recurso*,
*Enviado p/ PFN*) e `CAPITULAÇÃO DA INFRAÇÃO`. Código de autenticidade de 10 caracteres + QR.

**Validar** (`/Certidao/Validar`) é público, mas também tem Turnstile, e tem botão
"Reconstituir certidão" pelo código. Não é gargalo, porque o PDF emitido já é o documento da origem.

## Provas (2026-09-28, R$ 0,00)

| Alvo | Tipo | Resultado | Código |
|---|---|---|---|
| `02558157000162` (terceiro; gabarito da InfoSimples em 2026-07-28 = POSITIVA) | CNPJ | **POSITIVA**, anexo com 2 processos (1 eletrônico, 1 físico enviado à PFN) | `5JWDKZBCRT` |
| `63112970000107` (nosso) | CNPJ | **NEGATIVA** | — |

## Desenho proposto (não construído)

1. **Onde roda:** no Chrome do login humano (`rotulo govbr`, `rpa-1`), no molde do
   `ccc-atendente.mjs`: pedido em arquivo → aba logada → `fetch` do mesmo POST com token do
   Turnstile gerado na página → PDF de volta. O cookie nunca sai do Chrome.
2. **Provider** novo atrás da mesma chave `mte_certidao_debitos` (o cliente continua comprando
   "Certidão MTE"). Veredito pelo texto do PDF (a lição da `vereditoDe()` atual continua valendo:
   sinal em conflito nunca cai para o lado favorável).
3. **Sem sessão** (restart do `rpa-1`, gov.br expirado) → INDISPONÍVEL sem cobrar. A decisão
   "fallback para a InfoSimples ou não" é do dono, como foi na CND Federal.

⚠️ **Fragilidade herdada:** depende da mesma sessão humana que JUCEES/JUCEMG/CCC. Restart do `rpa-1`
derruba tudo, e relogar exige humano (1 clique no certificado + captcha do gov.br, sem 2FA, §1.1.5 do
playbook).

## Log

- 2026-09-28: Fase 0 + login pelo e-CNPJ (humano resolveu só o captcha do gov.br, sem 2FA) + emissão
  para CNPJ de terceiro provada (POSITIVA igual à InfoSimples) e NEGATIVA no nosso. Alvo `mte` no
  encadear/keep-alive. R$ 0,00.
