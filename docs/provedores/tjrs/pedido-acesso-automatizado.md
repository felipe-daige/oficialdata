---
status: em-andamento
atualizado: 2026-11-21
owner: OficialData
tags: [tjrs, eproc, acesso, convenio]
---

# TJRS — pedido de acesso automatizado à consulta processual

**Por que existe (21/11/2026):** a consulta pública do eproc TJRS responde `403` a qualquer acesso
automatizado, há política declarada de bloqueio de robôs (DITIC, 20/06/2023) e o app novo
(`consulta.tjrs.jus.br`) busca parte só por nome. Não há porta própria por CPF/CNPJ que não passe
por contornar bloqueio — e não contornamos. O caminho que sobra é pedir. Enquanto isso o TJRS segue
pelo PDPJ (`pdpj_processos_tjrs`). Medição: [ledger](eproc-smokes.md#2026-11-21--remedição-sso-pelo-pdpj-login-nativo-e-o-app-novo-por-nome).

**Status:** **enviados em 21/11/2026 às 17:52** (SP), com OK do Felipe, pelo SMTP da plataforma a partir de
`contato@oficialdata.com.br`. Aguardando resposta; prazo legal do SIC: **11/12/2026** (20 dias), prorrogável até 21/12/2026.

## Canais (conferidos no portal do TJRS em 21/11/2026)

| Canal | Endereço | Por quê |
|---|---|---|
| Suporte do eproc (CADI/DITIC) | `eproc@tjrs.jus.br` | Quem opera o eproc; leva o pedido técnico à área certa |
| SIC — Lei de Acesso à Informação | `informacoescidadao@tjrs.jus.br` | Resposta obrigatória em 20 dias, prorrogáveis por 10 (Lei 12.527/2011, art. 11); pergunta o procedimento e a norma do bloqueio |
| Ouvidoria (alternativa) | formulário eletrônico, exige login gov.br de pessoa física | Só se os dois acima não responderem |

A "API de Dados Abertos" do portal (`adm-inter.tjrs.jus.br/public/api/transparencia`) foi conferida
no mesmo dia: só tem `/orcamento/{ano}/{mes}`, nada processual.

Remetente: `contato@oficialdata.com.br` (caixa que existe e autentica no SMTP da Hostinger; a resposta
volta para ela).

---

## E-mail 1 — para `eproc@tjrs.jus.br`

**Assunto:** Pedido de acesso automatizado à consulta pública do eproc por CPF/CNPJ (API, MNI ou convênio)

Prezados,

A F. D. D. Serviços Ltda., CNPJ 63.112.970/0001-07, mantém a plataforma OficialData, que apoia
escritórios de advocacia, imobiliárias e contadores em diligências sobre pessoas e empresas, sempre a
partir de informações públicas e com finalidade legítima: due diligence, análise de risco e
acompanhamento de partes em processos.

Hoje consultamos os processos do TJRS pela Plataforma Digital do Poder Judiciário (PDPJ-Br/CNJ), que
mostra a capa e o último ato de cada processo. A consulta pública do eproc do TJRS não aceita acesso
automatizado, conforme a política divulgada pela DITIC. Respeitamos essa política e não tentamos
contorná-la.

Por isso pedimos uma via oficial e controlada de acesso, em uma destas formas:

1. credencial de consulta ao webservice de interoperabilidade (MNI) ou a uma API de consulta pública
   por CPF/CNPJ, com os limites de volume que o tribunal definir; ou
2. convênio ou termo de cooperação para acesso automatizado à consulta processual pública, nas
   condições que o TJRS estabelecer (limites, horário, identificação do consulente, auditoria).

Nos comprometemos a respeitar o volume e o ritmo definidos, identificar todas as requisições, consultar
apenas dados públicos (nunca processos em segredo de justiça), tratar os dados conforme a LGPD e
interromper o acesso a qualquer pedido do tribunal.

Se este não for o setor responsável, pedimos a gentileza de encaminhar ou nos indicar o canal correto.
Ficamos à disposição para uma reunião técnica e para enviar a documentação necessária.

Atenciosamente,

Felipe Daige
F. D. D. Serviços Ltda. (OficialData)
contato@oficialdata.com.br

---

## E-mail 2 — para `informacoescidadao@tjrs.jus.br` (SIC)

**Assunto:** Pedido de informação (Lei 12.527/2011) — acesso automatizado à consulta processual pública

Prezados,

Com base na Lei 12.527/2011 (Lei de Acesso à Informação), a F. D. D. Serviços Ltda., CNPJ
63.112.970/0001-07, solicita as seguintes informações:

1. O TJRS oferece API, webservice (como o MNI) ou outro canal oficial para que pessoa jurídica de
   direito privado consulte processos públicos por CPF ou CNPJ das partes? Se sim, quais são os
   requisitos e como solicitar o acesso?
2. Qual é o procedimento, e qual setor é responsável, para firmar convênio ou termo de cooperação de
   acesso automatizado à consulta processual pública?
3. Qual ato normativo fundamenta o bloqueio de acesso automatizado à consulta pública do eproc,
   divulgado pela DITIC em 20/06/2023? Solicitamos cópia do ato ou a indicação de onde foi publicado.

Pedimos que a resposta seja enviada para contato@oficialdata.com.br.

Atenciosamente,

Felipe Daige
F. D. D. Serviços Ltda. (OficialData)
contato@oficialdata.com.br

---

## Ao enviar

- [x] Felipe aprovou os dois textos e o remetente (21/11/2026).
- [x] Enviados em 21/11/2026 17:52: e-mail 1 (`eproc@tjrs.jus.br`) e e-mail 2 (SIC). SMTP aceitou os dois.
- [ ] Anotar aqui o número de protocolo do SIC quando chegar e a resposta de cada canal.
- [ ] Sem resposta do SIC até 11/12/2026 (ou 21/12, se prorrogado): recorrer pela Ouvidoria.
- [ ] Resposta positiva: medir o canal concedido e abrir a fonte própria (gates do `EprocProvider`
      para o TJRS seguem desligados até lá).
