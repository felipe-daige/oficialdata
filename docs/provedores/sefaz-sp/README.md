---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, origem, sefaz-sp, cnd-estadual, govbr]
---

# SEFAZ-SP — fontes e integrações; SIDEB em descoberta

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato público e condição para retomar a navegação autenticada.
- [Catálogo operacional](catalogo-operacional.md): chave, executor e gates.
- [Smokes](smokes.md): navegação real sem emissão e evidências.

Este diretório também preserva a fonte `sefaz_sp_cadin`, com seu executor no catálogo.
A descoberta SIDEB trata somente `cnd_estadual`, sem alterar outras fontes do órgão.

**Sondagem anterior conferida:** em18/10/2026,17h33BRT (domingo), o smoke autorizado da
Hidratop via `sefaz/sp/certidao-debitos` devolveu615/API pausada, sem cobrança e sem certidão.
Não prova causa por horário nem funcionamento após a migração SIDEB. O ledger original está
preservado abaixo da entrada de organização de07/10, sem novas chamadas ao intermediário.

## Estado e contrato medido

Em 31/10/2026, Chromium153 no nó `oficialdata-rpa-cjf-1`, sem login, abriu com HTTP200
`https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos`.
A tela é Blazor Server (`_framework/blazor.server.js`), com menu nativo por `location.href`:

| Ação | Caminho sob `/SIDEB/CertidaoNegativaDebitos` |
|---|---|
| Login | `/Login` |
| Emitir eCND | `/EmitirECND` |
| Validar/reemitir documento existente | `/Validacao` |
| Relatório de pendências | `/Debito/Pesquisa` |

A página informa **dias úteis, 06:00–21:00, horário de Brasília**. Esta rodada ocorreu
**sábado, 31/10, aproximadamente18h**, fora da janela. A home disponível não prova emissão
fora dela. Não interpretar falha nessa janela como defeito de autenticação ou inviabilidade.

No Chrome existente do RPA principal, perfil `/estado/chromes/govbr-recuperacao/perfil`,
uma aba nova em `EmitirECND` terminou na tela `sso.acesso.gov.br/login`. Nenhum campo foi
preenchido, nenhum botão de login/consentimento foi acionado. Não houve reutilização de
sessão gov.br válida para esse serviço nesta rodada; as abas dos demais serviços ficaram intactas.

## Requisitos publicados, ainda não homologados no formulário

A [SEFAZ-SP](https://portal.fazenda.sp.gov.br/servicos/certidoes/Paginas/Certidao-Unica-de-Debitos-Sefaz-PGE.aspx)
informa SIDEB desde14/10/2026, emissão gratuita, conta gov.br **prata ou superior**, CND ou CPEN
e abrangência de matriz/filiais pelo CNPJ base. A consulta das pendências é reservada ao
interessado/sócio ou procurador. Isso não autoriza consultar pendências de terceiro.
O portal antigo eCND só valida/reemite documentos anteriores à mudança; não o usar para
implementar emissão nova. Os requisitos publicados não substituem resposta/PDF medidos.

## Condição de retomada e implementação

**Retomada01/11,22:24BRT:** operador enviou o endereço exato`/EmitirECND`. Nova aba no Chrome
humano preservado chegou ao domínio`sso.acesso.gov.br`, tela de identificação com CPF vazio
e opção QR, sem erro visível; caminho OCR não confirmado por DOM, status HTTP não inferido.
Nenhum login, localização, alvo ou emissão acionado pelo agente. PE e demais abas preservados.
VNC5907 preparado até22:55BRT, somente IP autorizado/32 e mesma credencial. Login humano pode
ser medido agora; descoberta fora da janela não é prova de disponibilidade emissora nem causa
para eventual falha. Parar no retorno ao SIDEB ou erro, sem repetir login em loop.

Conferida também a [página pública da InfoSimples](https://infosimples.com/consultas/sefaz-sp-certidao-debitos/):
slug`sefaz/sp/certidao-debitos`, fonte consultada é exatamente
`https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND`; a página publica
janela útil06h–21h. Identifica o portal anunciado, não expõe a implementação interna do fornecedor.
Nenhuma chamada paga foi feita para essa comparação. Provas no [ledger](smokes.md).

**Retorno01/11,22:28–22:33BRT:** operador confirmou o QR no aplicativo gov.br. O Chrome
mostrou `HTTP ERROR 500` no domínio `www4.fazenda.sp.gov.br`, caminho
`/SIDEB/CertidaoNegativaDebitos/signin-wsfed` por OCR, antes do formulário. Um GET da home
em outra aba do mesmo Chrome voltou ao mesmo caminho/erro, sem outro login humano; um GET
público independente às22:32 respondeu HTTP200 com o aviso de janela. Isso localiza o erro
observado no retorno da autenticação, mas não prova sessão SIDEB válida, causa por horário,
recusa por automação ou indisponibilidade geral. Headers e cadeia de redirects não coletados.
Perfil e abas preservados; nenhum refresh/reenvio direto do callback, limpeza de cookies ou emissão.
Retomar pela entrada regular em dia útil06h–21h, preservando o perfil; não repetir callback.
Se persistir dentro da janela, preparar relato ao suporte SIDEB com instante, domínio, etapa
e mensagem, sem tokens/cookies; intervenção do órgão ainda não demonstrada como necessária.

- [x] Home, menu, stack e janela medidos em Chromium real, sem documento.
- [x] Infra gov.br existente conferida; navegação em aba própria chegou ao login.
- [x] Operador confirmou QR no aplicativo; retorno ao SIDEB observado com HTTP500.
- [ ] Concluir autenticação SIDEB e confirmar nível da conta; aprovação no aplicativo não prova sessão no serviço.
- [ ] Reabrir o formulário **em dia útil, entre06h e21h**, verificar nível da conta,
  possibilidade de emissão por terceiro e ponto de efeito; não emitir por navegar no menu.
- [ ] Medir transporte Blazor/evento, documento, restrições, dedup e tempo; apresentar ato
  com alvo, custo e quantidade de tentativas antes de submeter.
- [ ] Só então provider/fonte/resolver, testes offline e gate fechado. Não há essas peças SP.

**Sessão:** abas separadas bastam para a descoberta, mas não são isolamento de credenciais ou
capacidade. Antes de atender volume, medir TTL/concorrência e adotar lease/fila na infraestrutura
existente; se houver disputa de conta, sessão ou reinício, usar perfil persistente/RPA dedicado.
Não copiar perfil vivo, exportar cookies, reiniciar Chrome alheio ou implantar mantenedor não medido.

## Log

- 2026-11-01 — QR confirmado pelo operador; retorno `signin-wsfed` com HTTP500, antes do
  formulário. Home em outra aba repete erro; GET público200. Provas sanitizadas preservadas,
  causa indeterminada fora da janela; sem loop, limpeza, emissão ou mudança comercial.
- 2026-11-01 — Às22:24BRT, URL exata indicada pelo operador e catálogo InfoSimples conferidos:
  mesma entrada SIDEB; navegação no Chrome preservado chegou ao login gov.br sem erro visível.
  VNC até22:55 preparado para humano, sem login/emissão/gate ou inferência por horário.
- 2026-11-01 — Às05:48BRT, home SIDEB conferida no Chrome humano consentido: HTTP200,
  visitante, aviso dias úteis06h–21h. Domingo fora da janela; sem login, formulário ou emissão.
  Prova sanitizada no ledger; retomada na janela útil continua pendente.
- 2026-10-31 — SIDEB medido em Chrome real; horário conferido antes de diagnóstico. Perfil
  gov.br existente chegou ao login; aguardando humano e janela útil. Sem emissão/gasto/gate.
- 2026-10-18 — CND-SP da Hidratop testada diretamente no provedor: `615`, API pausada, R$ 0,00; migração ao SIDEB e horário oficial conferidos, sem alteração de gates.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
