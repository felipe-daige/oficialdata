---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, origem, sefaz-ap, cnd-estadual]
---

# SEFAZ-AP — CND própria em descoberta Chromium

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): executor, chave e gates.
- [Contrato parcial](certidao-debitos.md): ATF, formulário e limites medidos.
- [Smokes](smokes.md): provas, tentativa autorizada e custo.

## Estado atual

Chromium153 real, no nó RPA CJF existente, abriu a função visitante `DIA_060` e o frame de
emissão. A antiga mensagem “recursos não suportados” fica em **`noframes`**; não era prova de
recusa do servidor. TLS funcionou no Chrome sem desligar verificação. Carregamentos posteriores
tiveram timeout isolado; não demonstram inviabilidade nem requisito de intervenção externa.

Há adapter/smoke e executor RPA em `docker/rpa/src/sefaz-ap/`, provider
`SefazApCertidaoProvider`, fonte`CndEstadualDiretaApFonte`, ramo AP nos resolvers e smoke Artisan.
**Gate AP fechado e nó de serviço não implantado/configurado** (`RPA_SEFAZ_AP_BASE_URL` vazio).
Sem essa configuração a rota não é enviada ao RPA principal. Nenhuma chave/preço/cota/card mudou.

**Segundo ato, autorizado separadamente,31/10,18:54:38BRT:** um POST capturado antes do
visualizador entregou **PDF original6.784bytes**, negativa para CNPJ próprio, controle
`88DD.278F.93F5.25A6`, prazo60dias e validade calculada30/12/2026. Hash e extração conferidos;
teste do provider lê os bytes reais. No primeiro ato,18:18:25, controle`D401.7147.93D3.FE85`,
a negativa ficou visível, mas a captura guardou a casca HTML do plugin. Histórico preservado no
ledger. A correção CDP foi validada localmente antes do segundo ato; nenhum terceiro POST foi feito.
Os dois controles e horários diferentes mostram emissão nova nessa amostra, sem dedup presumida.

## Entrega e pendências

- [x] Formulário/frames/JavaScript públicos medidos em navegador real, sem alvo.
- [x] Replay Chromium offline do HTML bruto confirmou controles associados ao form e campos CPF.
- [x] Smoke exige confirmação, preserva primeira resposta e limita uma submissão sem solver/fallback.
- [x] Uma submissão real autorizada: negativa visível, alvo/controle/data/prazo conferidos e custoR$0.
- [x] Provider/fonte/resolver/testes de integração com `FonteNaoIdempotente`, gate fechado.
- [x] 41 testes Laravel AP+PR/160asserções,9 testes Node e piloto CDP Chromium local aprovados; Pint.
- [x] PDF original real arquivado, identidade/hash/extração/prazo conferidos no segundo ato autorizado.
- [ ] Medir tempo E2E/volume; dois atos do mesmo alvo tiveram controle e horário novos, sem
  dedup observada. A fonte permanece não idempotente, sem retry automático.
- [ ] Implantar rota RPA sem reiniciar navegadores humanos e configurar nó. Não apontar ao nó
  sem a rota nem abrir gate por causa dos testes.
- [ ] Homologar CPF/IE e desfechos além da amostra; CPF exige campos adicionais no JavaScript legado.
- [ ] Abertura conjunta das novas UFs após decisão do usuário, nunca por `pronta()`.

## Log

- 2026-10-31 — ATF visitante medido no Chrome existente; corrigida a leitura de `noframes`.
  Adapter/smoke iniciados, autorização de uma submissão CNPJ registrada no ledger; contrato
  de documento ainda pendente. SP e PE avançados independentemente até login humano.
- 2026-10-31 — Um POST autorizado entregou PDF ao visualizador, negativa/controle/prazo visíveis.
  Captura original incompleta; provider/integração preparados com falha segura e sem reteste.
  Captura CDP validada offline em Chrome real; gate e baseURL seguem fechados/vazios.
- 2026-10-31 — Segundo ato especificamente autorizado: PDF original negativo6.784bytes,
  controle88DD.278F.93F5.25A6, prazo60dias, custoR$0. Parser/provider testados nos bytes reais;
  original e hash no ledger. Implantação, demais desfechos e abertura conjunta continuam pendentes.
