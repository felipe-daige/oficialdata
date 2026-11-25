---
status: em-andamento
atualizado: 2026-11-21
owner: OficialData
tags: [tjes, pje, acesso, suporte]
---

# TJES — pedido ao suporte do PJe (cadastro da PJ) e acesso automatizado

**Por que existe (21/11/2026):** o login técnico do PJe TJES completa sozinho (WAF → certificado A1
e-CNPJ → senha → TOTP), mas o PJe para em `/pje/publico/usuario/cadastro.seam` com *"Não foi possível
confirmar os dados do responsável pela pessoa jurídica, por favor, entre em contato com o suporte do
tribunal."* Com o mesmo certificado o painel abria em 08/11; o PJe mudou para `2.6.1.0.4.0` em 19/11.
Não é contornável por robô. Mesmo rito do [pedido ao TJRS](../tjrs/pedido-acesso-automatizado.md):
suporte técnico + SIC pela LAI. Estado técnico: [processual](processual.md).

**Status:** textos aprovados pelo Felipe em 21/11/2026. **E-mail 1 enviado em 21/11/2026 ~18h40** (SP) pelo SMTP da
plataforma, de `contato@oficialdata.com.br`; sem devolução na caixa até 19h. **Pedido 2 (SIC) registrado em 23/11/2026** no InformaBR: protocolo **03940.2026.002954-54**,
prazo **14/12/2026**. Saiu na conta gov.br do Felipe (pessoa física; texto em nome da F D D), pelo Chrome e-CNPJ `:93`
do `rpa-1` numa aba própria, com relogin pelo certificado sob o freio (R$ 0,04). 🔴 O relogin parou na tela
"Autorização para compartilhamento" do Informa.BR (primeiro acesso) e contou como falha: o e-mail de alerta daquele
minuto foi falso alarme. Clique em "Autorizar" feito com OK do Felipe.

## Canais (conferidos em 21/11/2026 pelo navegador do `rpa-tjes`; o portal dá `403` ao datacenter)

| Canal | Endereço | Conferência |
|---|---|---|
| Service Desk do PJe (Grupo de Apoio Técnico) | telefone **(27) 3334-2201** | ✅ notícia do TJES (`?p=151568`): "usuários externos e internos pelo telefone" |
| E-mail do PJe | `atendimentopje@tjes.jus.br` | ⚠️ só por resumo de busca (página de citações eletrônicas, credenciamento de PJ/procuradoria); a página dá 404 hoje |
| SIC (Ouvidoria) | "Fale Conosco" = **InformaBR da CGU** (`informabr.cgu.gov.br/cidadao/pedidos/novo`) · 0800 970 2442 | ✅ `tjes.jus.br/ouvidoria/sic/`; **não há e-mail**; o InformaBR exige **login gov.br** (`api-laibr.cgu.gov.br/oauth2/authorization/brasil-cidadao`) e o proxy residencial do `rpa-tjes` não abre o host (`ERR_TUNNEL_CONNECTION_FAILED`) |

Remetente: `contato@oficialdata.com.br` (SMTP da plataforma).

---

## E-mail 1 — para `atendimentopje@tjes.jus.br`

**Assunto:** PJe 1º Grau — erro "Não foi possível confirmar os dados do responsável pela pessoa jurídica" no login por certificado e-CNPJ

Prezados,

A F. D. D. Serviços Ltda., CNPJ 63.112.970/0001-07, acessa o PJe 1º Grau do TJES com certificado
digital e-CNPJ A1 (ICP-Brasil, AC SERPRO RFB, válido até 24/08/2027). O responsável pela empresa
perante a Receita Federal, e titular do certificado, é Felipe Daige.

Até 08/11/2026 o login com esse certificado abria normalmente o painel do usuário. Desde 21/11/2026,
depois da autenticação (certificado, PJe Office e segundo fator), o sistema redireciona para
"Cadastro de novo usuário" (`/pje/publico/usuario/cadastro.seam`) com a mensagem:

> Não foi possível confirmar os dados do responsável pela pessoa jurídica, por favor, entre em
> contato com o suporte do tribunal.

Pedimos a verificação do cadastro da pessoa jurídica e do seu responsável no PJe, ou a indicação dos
documentos que devemos enviar para regularizá-lo.

Aproveitamos para uma segunda pergunta: a F. D. D. mantém a plataforma OficialData, que apoia
escritórios de advocacia, imobiliárias e contadores em diligências sobre pessoas e empresas a partir de
informações públicas. O TJES oferece webservice de interoperabilidade (MNI), API ou convênio para
consulta automatizada de processos públicos por CPF/CNPJ das partes? Se houver, gostaríamos de saber os
requisitos. Respeitaremos os limites de volume que o tribunal definir e não consultaremos processos em
segredo de justiça.

Se este não for o setor responsável, pedimos a gentileza de encaminhar ou nos indicar o canal correto.

Atenciosamente,

Felipe Daige
F. D. D. Serviços Ltda. (OficialData)
contato@oficialdata.com.br

---

## Pedido 2 — SIC (formulário "Fale Conosco", tipo: pedido de informação / LAI)

**Assunto:** Pedido de informação (Lei 12.527/2011) — acesso automatizado à consulta processual

Com base na Lei 12.527/2011 (Lei de Acesso à Informação), a F. D. D. Serviços Ltda., CNPJ
63.112.970/0001-07, solicita:

1. O TJES oferece API, webservice (como o MNI) ou outro canal oficial para que pessoa jurídica de
   direito privado consulte processos públicos por CPF ou CNPJ das partes? Se sim, quais os requisitos
   e como solicitar?
2. Qual o procedimento, e qual setor é responsável, para firmar convênio ou termo de cooperação de
   acesso automatizado à consulta processual pública?
3. A Consulta Pública do PJe do TJES redireciona para a base nacional do CNJ. Há ato normativo que
   tenha desativado a consulta pública própria? Pedimos cópia ou a indicação de onde foi publicado.

Resposta para contato@oficialdata.com.br.

---

## Ao enviar

- [x] Felipe aprova os textos e o remetente (21/11/2026).
- [x] E-mail 1 enviado em 21/11/2026 (SMTP da plataforma). Se voltar como inexistente, ligar para (27) 3334-2201.
- [x] Pedido 2 registrado em 23/11/2026: protocolo 03940.2026.002954-54, prazo 14/12/2026 (acompanhar em informabr.cgu.gov.br → Meus pedidos → Estados, Municípios e outros órgãos).
- [ ] Sem resposta do SIC até 14/12 (ou 24/12, se prorrogado): "Registrar ausência de resposta" entre 23/12/2026 e ~02/01/2027 (só nessa janela). Resposta negativa: recurso em 10 dias.
- [ ] Resposta positiva do cadastro: rodar o login de novo e conferir o painel; atualizar [processual](processual.md).
