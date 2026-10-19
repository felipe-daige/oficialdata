---
status: em-andamento
atualizado: 2026-10-15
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
- [x] PF provada (CPF do dono, NEGATIVA)
- [x] **NO AR desde 2026-09-28** — `mte_certidao_debitos_direta` (provider `mte_sit`) liberada em
      `advocacia.fontes_publicas_liberadas`; o `CaminhoDiretoResolver` troca a vendida por ela no job
- [x] Queda da sessão avisa o admin (`JuntasSessaoVigia::JUNTAS` + relato do `govbr-manter`)
- [ ] Teto da sessão da aplicação medido
- [ ] 1º lote real de cliente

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

## Como está construído

```
job → CaminhoDiretoResolver (mte_certidao_debitos → mte_certidao_debitos_direta)
    → MteCertidoesProvider ('mte_sit') → MteCertidaoService
    → storage/app/private/rpa/mte/pedidos/<uuid>.json
    → mte-atendente.mjs (rpa-1, aba própria no Chrome do login humano, CDP cru)
       preenche a tela, clica Emitir; a PÁGINA faz o POST com o token do Turnstile
       PDF → storage/app/rpa/mte/mte-<doc>-<ts>.pdf + pdftotext
    → respostas/<uuid>.json → CertidaoMteDocumento (veredito, código, processos do anexo)
    → job adota o PDF (`arquivoDoRpa`) como comprovante e registra em `certidoes`
```

- **Atendente:** `docker/rpa/ferramentas/mte-atendente.mjs` (teste `docker/rpa/testes/mte-atendente.test.js`).
  O servidor recebe só os DÍGITOS (`raw()` do campo); o tipo CPF/CNPJ só troca a máscara, e sem a
  máscara certa o CPF entra truncado na de CNPJ e a tela recusa sem enviar nada. Sessão `EXPIRADA`
  → o Laravel para de mandar pedido, e o atendente sonda a tela a cada 60 s (sem emitir) para voltar
  a `VIVA` sozinho depois do relogin.
- **Laravel:** `App\Services\Consultas\Mte\{MteCertidaoService, CertidaoMteDocumento}`,
  `Providers\MteCertidoesProvider`, `Fontes\Advocacia\MteCertidaoDebitosDiretaFonte`. Teste
  `tests/Unit/Advocacia/MteCertidaoDebitosDiretaFonteTest.php` (fixtures em `tests/Fixtures/Mte/`).
- **Preço é do PRODUTO** (`consultas.fontes.mte_certidao_debitos`); gratuidade é decisão de plano.
- 🔴 **SEM FALLBACK** (decisão do dono, 2026-09-28: "não quero pagar o custo"). `pronta()` olha só a
  liberação: com a sessão caída a direta responde `fatal` (INDISPONÍVEL, sem cobrar) e a revenda
  paga NÃO volta sozinha. Tirar `mte_certidao_debitos_direta` da liberação devolve à revenda sem deploy.
- Medido ponta a ponta pelo Laravel de produção: **~8 s** (positiva, 2 processos, `billable=false`).

## Operação

```bash
# depois de restart do rpa-1 ou do alerta "sessão caiu" (login humano no VNC, e-CNPJ + captcha):
docker/rpa/ferramentas/login-humano-vnc.sh encadear  --rotulo govbr --alvos mte,jucees,jucemg,ccc
docker/rpa/ferramentas/login-humano-vnc.sh manter    --rotulo govbr --alvos jucees,jucemg,ccc,mte --intervalo 5
docker/rpa/ferramentas/login-humano-vnc.sh atendente --rotulo govbr --qual mte
docker/rpa/ferramentas/login-humano-vnc.sh atendente-status --rotulo govbr --qual mte   # batimento + log
```

⚠️ **Fragilidade herdada:** depende da mesma sessão humana que JUCEES/JUCEMG/CCC. Restart do `rpa-1`
derruba tudo, e relogar exige humano (1 clique no certificado + captcha do gov.br, sem 2FA, §1.1.5 do
playbook).

## Log

- 2026-09-28: sessão encerrada com Chrome, `manter` (jucees, jucemg, ccc, mte) e atendente de pé,
  sessão VIVA; VNC fechado (`fechar --so-vnc`). Medição do teto da sessão do eProcesso segue pelo
  `manter-status --rotulo govbr` (a 1ª queda do `mte` dá o número).
- 2026-09-28: NO AR. Provider `mte_sit` + atendente na aba logada + alerta de queda; CPF provado
  (NEGATIVA). Liberada sem fallback por decisão do dono. R$ 0,00.
- 2026-09-28: Fase 0 + login pelo e-CNPJ (humano resolveu só o captcha do gov.br, sem 2FA) + emissão
  para CNPJ de terceiro provada (POSITIVA igual à InfoSimples) e NEGATIVA no nosso. Alvo `mte` no
  encadear/keep-alive. R$ 0,00.

## Vigilância e contrato revalidados — 15/10/2026

`/Entrar` é LOGIN. `VIVO` exige `/Certidao/Emitir` com `Consulta.NrInscricao` e `inscricaoEmpregadorDropdownList`, não apenas caminho ou status antigo do atendente. Reentrada por SSO atual comprovada sem emitir; vigia independente para sessão e processo, silêncio/falha persistente/lembretes/recuperação no canal existente.

Detalhes e pendências na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

## Limite da sessão: contador não é autoridade — 19/10/2026

O estado histórico “keep-alive ligado” não descreve o incidente atual: perfil novo autenticado manualmente, depuração ativada em tempo de execução pelo humano e atendente ainda não integrado. Fonte segue fora/manual. Bundle da origem usa timestamp com provável época.NET e contador de minutos módulo1h; tela expirada não comprova invalidação servidor. GET de formulário confirma acesso naquele instante, sem provar emissão ou renovação. Resultados, protocolo de medição e limites na [fichaMTE](README.md#contador-de-sessão-e-depuração-sem-restart--19102026). Não reativar por `pronta()` nem pelo contador.
