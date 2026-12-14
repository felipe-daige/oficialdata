---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, origem, sefaz-ap, cnd-estadual]
---

# SEFAZ-AP — caminho próprio implantado, gate ABERTO (07/12/2026)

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
**Gate AP fechado; atendente implantado em02/11**,sem reiniciar o RPA principal/Chromes.
`RPA_SEFAZ_AP_BASE_URL=http://rpa:3018`; token e rede Docker internos existentes. A rota
é servida por processo estadual separado, não pelo servidor3000 antigo sem o módulo AP.
Nenhuma chave/preço/cota/card mudou. Contrato operacional no
[atendente estadual](../sefaz-estaduais/README.md#atendente-estadual-isolado--implantação02112026).

**Segundo ato, autorizado separadamente,31/10,18:54:38BRT:** um POST capturado antes do
visualizador entregou **PDF original6.784bytes**, negativa para CNPJ próprio, controle
`88DD.278F.93F5.25A6`, prazo60dias e validade calculada30/12/2026. Hash e extração conferidos;
teste do provider lê os bytes reais. No primeiro ato,18:18:25, controle`D401.7147.93D3.FE85`,
a negativa ficou visível, mas a captura guardou a casca HTML do plugin. Histórico preservado no
ledger. A correção CDP foi validada localmente antes do segundo ato; nenhum terceiro POST foi feito.
Os dois controles e horários diferentes mostram emissão nova nessa amostra, sem dedup presumida.

**Prova implantada02/11,11:50BRT:** sob autorização ampla vigente, um ato para a própria
OficialData/F D D,CNPJ63.112.970/0001-07,executado via Artisan→RpaClient→atendente→Chrome.
Negativa com **PDF original6.784bytes**,controle**3982.3278.9CBD.49A9**,prazo60dias,
validade calculada01/01/2027,custoR$0,tempo **9,04s** no Laravel. SHA256
`51747e2481f5be1156f295c5b1fd1dcc7f20683c7f16aa0625dc753611d3c21c`.
Ressalvas de licitação/requerente localizado no AP e cartãoCPF/CNPJ preservadas. Não
generalizar latência/volume/CPF/IE/outros desfechos pela única amostra implantada.

## Entrega e pendências

**Conta integradora comum02/11,21h04:** um ato próprio63112970000107, custo externoR$0,
KernelHTTP privado → fila database/worker real →3018/Chromium → arquivo/download200.
Controle**7103.2BA3.9EB8.811F**,6786bytes,SHA256
`ef5250cb1a55032d45ac696371fa207c158480bb984c2965deb2f9d64c1bc8ac`.
CNPJ/texto/visual/60dias/ressalvas conferidos. Conta semadmin, orçamento/débitoR$0,30 apenas
em saldo fictício de banco exclusivo; outra conta404, escopo legado errado403, replay202
mesmo protocolo/conflito422. Não abriu acesso público ou alterou financeiro de produção.
Conferidor corrigido paraCNPJ/CPF; GET do mesmo protocolo recuperou bytes, sem segundo ato.
Parser/normalizer agora expõem validade calculada, situaçãoNEGATIVA e escopoSEFAZ/PGE/SATE;
PDF/cálculo60dias preservados. Mudança validada localmente, sem emissão para retestar campo.

Lote **local**, semChrome/origem:100 intenções/200requests,90retornos locais/10falhas
injetadas, pico1;100duplicatas concorrentes+100replays após recriar+100conflitos bloqueados.
API local:20intenções em4ondas de5, sexta429/sem débito, arquivo/download/cobrança conferidos;
tempo virtual respeitou balde60/min/token. Não demonstra100emissões reais, vazão/folga de
memória ou concorrência agregada3018/3019. Gate fechado. Log02/11,21h: prova comum privada,
carga local e falhas estornadas; próximo bloqueio é homologação comercial/contaCADDI e
capacidade agregada, além de outros desfechos. [Contrato/evidência](../../plataforma/api/cnd-estadual.md#validação-para-caddi--conta-comum-021121h).

**Terceiros02/11,13:25:58–13:26:12BRT:** usuário autorizou os dois CNPJs. Duas chamadas
simultâneas ao Laravel, um POST por alvo/R$0, foram serializadas no atendente. Brasil Salomão
(`44.230.464/0001-60`): **EF2E.FA5E.9D15.0F61**,6.786bytes,6,86s; própria
(`63.112.970/0001-07`): **5F50.72A8.9D15.2A10**,6.784bytes,13,65s incluindo fila.
Eventos do nó:6754ms/6829ms sem sobreposição, concorrência1. PDFs identificam requerente
**somente pelo CNPJ**, sem razão social; identidade numérica/escopo/controle/prazo/ressalvas
conferidos. Hashes/planos/logs em `assets-privados/sefaz-estaduais-reuso-20261102/` e ledger.

Reuso validado de atendente/fila; sessão humana/TTL não se aplicam ao Chrome descartável.
Sem ensaio de volume sustentado ou concorrência agregada. Guarda por UUID aplicada na manutenção13:42; ID novo ainda pode gerar outro documento do mesmo alvo.

- [x] Formulário/frames/JavaScript públicos medidos em navegador real, sem alvo.
- [x] Replay Chromium offline do HTML bruto confirmou controles associados ao form e campos CPF.
- [x] Smoke exige confirmação, preserva primeira resposta e limita uma submissão sem solver/fallback.
- [x] Uma submissão real autorizada: negativa visível, alvo/controle/data/prazo conferidos e custoR$0.
- [x] Provider/fonte/resolver/testes de integração com `FonteNaoIdempotente`, gate fechado.
- [x] 41 testes Laravel AP+PR/160asserções,9 testes Node e piloto CDP Chromium local aprovados; Pint.
- [x] PDF original real arquivado, identidade/hash/extração/prazo conferidos no segundo ato autorizado.
- [x] Medir tempo E2E da implantação para CNPJ próprio:9,04s,original conferido,sem retry.
- [ ] Medir volume; atos do mesmo alvo tiveram controle e horário novos, sem
  dedup observada. A fonte permanece não idempotente, sem retry automático.
- [x] Implantar rota RPA em atendente separado sem reiniciar navegadores humanos,configurar
  URL interna e conferir caminho Laravel real. Gate continua fechado.
- [ ] Homologar CPF/IE e desfechos além da amostra; CPF exige campos adicionais no JavaScript legado.
- [ ] Abertura conjunta das novas UFs após decisão do usuário, nunca por `pronta()`.

## Log

- 2026-12-07 — **Gate ABERTO** (`cnd_estadual_direta_ap`) por ordem do Felipe, com a InfoSimples
  sem saldo desde 02/12 e o AP falhando na revenda. Tela e API `cnd-estadual-ap` passam a sair
  pelo atendente `rpa:3018` (conferido de pé, `GET /estado` 200). Qualquer CNPJ; CPF segue fora.
  Sem fallback pago: falha estorna. Volume sustentado e outros desfechos continuam não medidos.
- 2026-11-02 — Dois alvos autorizados emitiram negativos corretos/R$0; chegadas simultâneas
  e execução serial medidas. PDF terceiro no teste de identidade, sem ampliar CPF/IE/desfechos,
  abrir gates ou prometer volume sustentado.

- 2026-11-02 — Atendente interno implantado, gate fechado; ato próprio autorizado pelo
  Laravel entregou negativo original3982.3278.9CBD.49A9 em9,04s,R$0. Hash/ressalvas/ledger
  preservados, sem restart de Chrome/container ou liberação comercial.
- 2026-10-31 — ATF visitante medido no Chrome existente; corrigida a leitura de `noframes`.
  Adapter/smoke iniciados, autorização de uma submissão CNPJ registrada no ledger; contrato
  de documento ainda pendente. SP e PE avançados independentemente até login humano.
- 2026-10-31 — Um POST autorizado entregou PDF ao visualizador, negativa/controle/prazo visíveis.
  Captura original incompleta; provider/integração preparados com falha segura e sem reteste.
  Captura CDP validada offline em Chrome real; gate e baseURL seguem fechados/vazios.
- 2026-10-31 — Segundo ato especificamente autorizado: PDF original negativo6.784bytes,
  controle88DD.278F.93F5.25A6, prazo60dias, custoR$0. Parser/provider testados nos bytes reais;
  original e hash no ledger. Implantação, demais desfechos e abertura conjunta continuam pendentes.
