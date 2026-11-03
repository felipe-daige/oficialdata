---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, origem, sefaz-go, cnd-estadual, caminho-proprio]
---

# SEFAZ-GO (Economia/GO) — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual (Certidão de Débitos)](certidao-debitos.md): contrato do portal público medido em 30/10/2026 por GET, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only, com original30/10 e provaAPI02/11; gate fechado.

## Contrato e autoridade

A origem institucional é a Secretaria da Economia de Goiás (o portal segue em
`www.sefaz.go.gov.br`). A chave comercial continua **`cnd_estadual`** — o caminho próprio troca o
executor, nunca o produto, o preço ou a cota.

Provider declarado no registry: `sefaz_go_certidao` (gratuito; `billable: false`, `price: 0.0`).
Fonte: `CndEstadualDiretaGoFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=GO`, quando o gate está aberto.

🔴 **Gate `cnd_estadual_direta_go` nasce FECHADO** (linha comentada em
`config/advocacia.php`). Enquanto estiver fechado, GO sai pela InfoSimples
(`sefaz/go/certidao-debitos`, ~R$ 0,24) e as classes não rodam.

## Próximos passos e manutenção

- [x] Contrato do formulário, campos com grafia exata e envelope de erro medidos por GET (30/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e testes offline (30/10/2026).
- [x] **1º ato autorizado pelo Felipe** (30/10/2026): certidão NEGATIVA 77359855 no nosso CNPJ, 1,14 s, R$ 0 — [ledger](smokes.md).
- [x] Expressões de leitura do PDF conferidas contra o documento real e ajustadas no `rawPdf()`.
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_go_certidao`.
- [x] Escopo do documento resolvido pelo próprio texto: é a prova de regularidade estadual do art. 68, III, da Lei 14.133/2021, válida para matriz e filiais.
- [ ] 🔴 **Decidir a abertura do gate** — o desfecho negativo está provado; Positiva e restritivo não.
- [ ] Medir o desfecho **Positiva** (alvo com débito inscrito em GO) e o restritivo real (hoje `restrita_regex` é hipótese).
- [ ] Medir a emissão pelo caminho COM confirmação de nome, cronometrada.
- [x] Conferência pública medida (30/10): `validar.asp` com `Certidao.Numero` devolve "AUTENTICA", título, emissão e 120 dias, R$ 0 e sem emitir.
- [ ] Decidir se o provider passa a USAR a conferência como releitura idempotente (hoje só está documentada).

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público, o código do caminho próprio
  com o gate fechado e, no mesmo dia, o **1º ato autorizado**: certidão negativa 77359855 no nosso
  CNPJ, 1,14 s, R$ 0, com o parser ajustado ao documento real. Gate segue fechado; nenhum preço,
  cota ou disponibilidade alterados.

## API estadual própria — homologação02/11,22h

Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**77420642**,
7565bytes,SHA256`18b569eabe8bba22a49b1fc3524c05c81d7385629ac5820d4554d5974ddde520`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Tipo01, débito inscrito em dívida ativa; original também declara regularidade do art68III/Lei14133 e matriz/filiais; validade calculada120dias. Nome genérico, identidade peloCNPJ noPDF.

- [x] API/fila/arquivo/download/isolamento/replay/falha cobertos localmente,sem rede externa.
- [x] Prova funcional realAPI nesta rodada; banco/contas/fila privados,não abertura pública.
- [ ] Demais alvos,CPF/IE/positiva/restrição próprios,volume e disponibilidade sustentados.

CanalAPI agora exige assinaturaPDF,órgão eCNPJ/CPF associados no original,controle/emissão/
validade/situação legíveis antes doveredito; divergência estorna sem repetir. MT não reenvia
POST interceptado pelo gate naAPI;MS/MA limitam uma leitura de captcha por intenção. Política
web anterior preservada. Nenhum gate/preço/plano/cota alterado;abertura continua conjunta.

Equivalência: [slug atual](https://infosimples.com/consultas/sefaz-go-certidao-debitos/)
aponta a mesma família/portal. PDFs históricos locais foram encontrados por eventos do
slug mesmo com`uf=null` no bloco; órgão conferido no conteúdo,sem inferir ausência por esse
campo. Comparação do contrato negativo registrada noledger; outros desfechos não se
homologam por essa correspondência.

Log02/11,22h — API e conferência do original reforçadas;154testesPHP/1329asserções e
72 testes Node locais aprovados. Provas/gastos em`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


## Revisão03/11 — API e fila

- [x] Prova privadaAPI com conta comum de02/11 reutilizada, hash do original reconferido;
  orçamento/aceite/fila/arquivo/download/isolamento/replay já completos, sem nova emissão.
- [x] Lote **local**20intenções, teto5emvoo e429sem débito extra, arquivos entregues.
- [ ] Terceiro/desfechos e recuperação/volume/disponibilidade sustentados na origem;
  abertura conjunta permanece separada. Nenhuma capacidade comercial deduzida do lote.

Log03/11 — lacuna local de fila coberta, originais preservados e gate fechado; [ledger](smokes.md).
