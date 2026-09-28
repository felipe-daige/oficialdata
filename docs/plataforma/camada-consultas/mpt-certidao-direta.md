---
status: em-andamento
atualizado: 2026-09-28
owner: OficialData
tags: [mpt, certidao, caminho-direto, recaptcha, http]
---

# MPT — Certidão Negativa de Feitos por caminho direto (HTTP + solver)

## Contexto

`certidao_mpt` sai pela InfoSimples (`mpt/cnf/unificada`, param `uf`). Ledger `provedor_custos` em
2026-09-28: **5 chamadas (31/08–24/09), média R$ 0,22, máx R$ 0,24**, todas `200`. Gratuita na
origem. Ordem (1) da escada nova de planos (memory `project_planos_vs_jusfy_2026_09`).

## Estado atual

- [x] Viabilidade medida do IP de produção (2026-09-28) — **VIÁVEL**, 1 teste pago autorizado (~R$ 0,02)
- [x] Decidido (usuário, 2026-09-28): corrida de 2 solvers (`RecaptchaV2Cascata`)
- [x] `MptCertidoesProvider` (`mpt_certidoes`, HTTP + captcha + PDF pelo dompdf),
      `CertidaoMptDocumento`, `CertidaoMptDiretaFonte` (`certidao_mpt_direta`, preço da vendida, mesma
      regra de UF), par no `CaminhoDiretoResolver`, card com a regional e os procedimentos
- [x] Testes: `tests/Unit/Advocacia/CertidaoMptDiretaFonteTest.php` (13) e, pelo motor,
      `tests/Feature/Advocacia/CertidaoMptDiretaMotorTest.php` (2). Mutação derruba 4
- [x] Código em produção, **NÃO liberado** (`certidao_mpt_direta` fora de `fontes_publicas_liberadas`)
- [ ] 🔴 **Taxa de aceite do token** — 1 de 2 emissões reais passou (ver Medições). Medir antes de liberar
- [ ] Positiva real (a leitura da tabela é conservadora: sem tabela reconhecida, INDETERMINADO)

## Contrato medido

Cada **PRT** (Procuradoria Regional do Trabalho) tem o próprio site Joomla (`com_mpt`), e a certidão
cobre só as unidades DAQUELA PRT — por isso a `uf`. **As 24 PRTs têm o MESMO formulário e a MESMA
sitekey** (`6Lcr4rUUAAAAALkZBmt-0hVS4rsMbwiZLtJ51--R`, reCAPTCHA v2 checkbox). Página:
`https://www.prt{N}.mpt.mp.br/servicos/certidao-positiva-negativa`, exceto PRT8 e PRT15
(`/servicos/certidaoneg`) e PRT17 (`/servicos/certidao-positiva-negativa-2`).

1. `GET` da página → cookie de sessão + campo CSRF do Joomla
   (`<input id="tokenProcedimento" name="<32 hex>" value="1">`, muda a cada carga)
2. `POST {página}?task=certidaoneg&tmpl=component&print=1`, form-urlencoded, mesma sessão:
   `<csrf>=1`, `codin_criterio_certidao=CNPJ|CPF`, `cnpj=63.112.970/0001-07` (com máscara; aceita
   raiz), `cpf=`, `codigo_autenticidade_consulta=`, `g-recaptcha-response=<token>`

| Envio | Resposta |
|---|---|
| Sem o CSRF (ou de outra carga) | "A última solicitação foi negada por conter um token de segurança inválido" |
| Sem token / token vazio / token falso | "Erro na validacao do recaptcha, clique na caixa: Nao sou um robo" (o falso leva 0,4 s: o servidor consulta o Google) |
| Token do `RecaptchaV2Cascata` (42,7 s nesta amostra) | ✅ **certidão em HTML** (37 KB, logo em data URI), PRT2, CNPJ da casa: "NADA FOI ENCONTRADO COM O PARÂMETRO APRESENTADO" |

Chrome honesto **não** ganha o token sozinho (3 rodadas: 1 desafio de imagem, 2 sem token) — diferente
do Turnstile do MPF. O widget diz "excedendo a cota gratuita do reCAPTCHA Enterprise", mas o token de
v2 comum passou.

Texto: "Foi selecionado o seguinte critério de pesquisa: CNPJ …", classes pesquisadas (notícia de
fato, PP, IC, procedimentos administrativos finalísticos), "encontrados os procedimentos abaixo
relacionados, em andamento ou arquivados, nas unidades da PRT Nª Região:" + lista **ou** "NADA FOI
ENCONTRADO COM O PARÂMETRO APRESENTADO", "gerada gratuitamente, via internet, em dd/mm/aaaa, às
HH:MM:SS", "Código <hex>" (validação na própria página). **Sem validade declarada.** Positiva ainda
não vista.

O PDF que a revenda entrega é o MESMO HTML passado pelo dompdf (Producer `dompdf 3.1.4`) — a imagem de
produção tem `barryvdh/laravel-dompdf`, e o `ComprovanteArquivador` já converte HTML → PDF.

## Medições pagas (2026-09-28)

| # | PRT | Solver vencedor | Tempo do captcha | Resultado |
|---|---|---|---|---|
| 1 | 2 (SP), CNPJ da casa | CapSolver | 42,7 s | ✅ certidão |
| 2 | 1 (RJ), Petrobras, pelo `worker-1` | CapSolver | 42,8 s | ❌ "Erro na validacao do recaptcha" |

O 2Captcha não respondeu dentro dos 42 s em nenhuma das duas (saldo ok: US$ 10,90), embora a
mediana dele no CNJ seja ~5 s. O widget se anuncia "reCAPTCHA **Enterprise**"; a hipótese é que o
token de v2 comum passe só às vezes. Falta medir: taxa de aceite por solver (2Captcha sozinho ×
CapSolver sozinho) e, se ruim, a task Enterprise do CapSolver (`resolverRecaptchaV2Enterprise` hoje
exige proxy e modo invisível — não é este widget).

## Desenho

- **Não é RPA.** Provider HTTP no Laravel (`mpt_certidoes`): GET → `RecaptchaV2Cascata` → POST →
  HTML → veredito pela frase → PDF pelo dompdf, arquivado como comprovante.
- UF → PRT (conferido na página de cada PRT, 2026-09-28): 1 RJ · 2 SP capital · 15 SP interior (Campinas) · 3 MG ·
  4 RS · 5 BA · 6 PE · 7 CE · 8 PA/AP · 9 PR · 10 DF/TO · 11 AM/RR · 12 SC · 13 PB · 14 RO/AC ·
  16 MA · 17 ES · 18 GO · 19 AL · 20 SE · 21 RN · 22 PI · 23 MT · 24 MS. SP interior × capital é
  a mesma limitação que a fonte vendida já tem.
- Captcha que nenhum solver resolveu = `retry`, nunca veredito. Custo real ~R$ 0,01–0,02 contra
  R$ 0,22 — perto de zero, não zero.

## Log

- 2026-09-28 — Viabilidade: HTTP + reCAPTCHA v2 pago; 24 PRTs mapeadas; 1 emissão real (PRT2).
