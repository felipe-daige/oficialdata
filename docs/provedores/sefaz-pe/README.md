---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, origem, sefaz-pe, cnd-estadual, govbr]
---

# SEFAZ-PE — e-Fisco em descoberta

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato de navegação medido e dependência de autenticação.
- [Catálogo operacional](catalogo-operacional.md): executor da chave vendida.
- [Smokes](smokes.md): provas de navegação sem emissão.

## Contrato parcial e distinção dos serviços

Em31/10/2026, Chromium153 real no nó RPA existente visitou:
`https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal`.
Sequência medida: e-Fisco302 → `sso.sefaz.pe.gov.br/auth/realms/sefazpe/` (cliente
`efisco-cli`)303 → broker`govbr`303 → `sso.acesso.gov.br/authorize` → `/login`200.
Querystrings com estado, nonce e códigos são efêmeras e não fazem parte do contrato persistido.
O login traz hCaptcha invisível; não houve interação, solver nem preenchimento.

No perfil gov.br existente (`/estado/chromes/govbr-recuperacao/perfil`), abas próprias tanto
na rota GPF acima quanto em
`/sfi_trb_gcc/PREmitirCertidaoRegularidadeFiscal` chegaram ao login gov.br.
Não há sessão reutilizável confirmada nem formulário/documento medido nessa rodada.

**Não equiparar os serviços:** a [FAQ oficial](https://www.sefaz.pe.gov.br/Transparencia/transparencia%20ativa/Paginas/Perguntas-Frequentes.aspx)
separa negativa/narrativa de débitos (GPF) de regularidade fiscal (GCC). O link de GCC no
README estadual anterior era pista de autenticação, não prova de equivalência com o produto.
O contrato da revenda `sefaz/pe/certidao-debitos` não é descoberto por chamada paga.
Antes de integrar, conferir escopo do documento retornado e identidade do alvo.

## Condição para retomar

- [x] Navegação Chromium real e infraestrutura gov.br existente conferidas, sem emissão.
- [ ] Login humano com eventual2FA/consentimento no perfil existente; VNC temporário e
  somente abas próprias, sem exportar cookies ou substituir perfis vivos.
- [ ] Medir formulário GPF, campos, elegibilidade de terceiro, eventual janela de atendimento,
  ponto que emite e obtenção do original. Não assumir os campos do GCC.
- [ ] Apresentar alvo/operação/custo/tentativas para autorização antes de qualquer submissão.
- [ ] Provider, fonte, resolver e testes só com contrato suficiente; gate permanece fechado.

Sessão compartilhada serve à descoberta. Uso comercial exige medir TTL, fila e concorrência;
perfil persistente dedicado se a autenticação ou operação disputar estado com outras fontes,
adotando a infraestrutura existente de leases. Login/captcha não provam inviabilidade.

## Log

- 2026-11-01 — A pedido do operador, VNC direto reaberto por30min apenas ao IP informado,
  com a credencial preservada e encerramento automático. Chrome/perfil mantidos; aguardando
  login/2FA/consentimento humanos, sem emissão nem alteração de gate.
- 2026-10-31 — GPF/SSO e GCC medidos em navegador e perfil existente; ambos no login.
  Dependência concreta de humano registrada; distinção dos documentos preservada. Sem ato/gasto.
