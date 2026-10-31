---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, origem, sefaz-ma, cnd-estadual, caminho-proprio]
---

# SEFAZ-MA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [CND estadual](certidao-debitos.md): contrato do formulário JSF medido em 31/10/2026, incluindo a cadeia TLS que a origem não serve e o captcha de imagem.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Nenhuma emissão ainda.**

## Contrato e autoridade

Origem institucional: Secretaria de Estado da Fazenda do Maranhão, aplicação **JSF/RichFaces**
(`sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf`).
A chave comercial continua **`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto,
o preço ou a cota.

Provider no registry: `sefaz_ma_cnd`. Fonte: `CndEstadualDiretaMaFonte`, **fora do `FonteRegistry`**
— quem a devolve é o `CaminhoDiretoResolver::efetiva()` para alvo `uf=MA`, com o gate aberto.

🔴 **O MA passou meses como "não medido" por um diagnóstico errado.** A tabela de UFs dizia
"cadeia TLS incompleta; falta o intermediário no nosso bundle". A falta é na **resposta da origem**:
o servidor manda só a folha, sem o `GlobalSign GCC R3 DV TLS CA 2020`. Resolvido em 31/10/2026
buscando o elo no campo AIA do próprio certificado, com verificação **estrita**.

⚠️ **Custa, e dentro da regra.** O captcha é imagem de 4 caracteres resolvida por OCR comprado
(~R$ 0,015/tentativa) — ~16× mais barato que os ~R$ 0,24 da revenda, e por isso cabe na decisão de
31/10/2026 que autoriza pagar solucionador quando o ato sai abaixo da revenda.

🔴 **Gate `cnd_estadual_direta_ma` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

## Próximos passos e manutenção

- [x] Cadeia TLS resolvida sem relaxar verificação (31/10/2026) — `Support\Egresso\CadeiaIncompleta`.
- [x] Contrato do formulário mapeado por GET público, com os campos e o captcha (31/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e **18 testes offline** (31/10/2026).
- [ ] 🔴 **Primeiro ato: não feito.** Falta o OK do Felipe por chamada. Sem ele não há desfecho, PDF, tempo nem taxa de acerto do OCR.
- [ ] Confirmar as duas HIPÓTESES do contrato no 1º ato: que `tipoEmissao=2` aceita CNPJ no mesmo campo (`inscricaoEstadual`, hoje `maxlength=9`) sem o passo de AJAX, e as expressões de leitura do PDF.
- [ ] Parametrizar o tempo em `consultas.tempos_fontes.cnd_estadual.sefaz_ma_cnd`.
- [ ] Medir os desfechos **Positiva** e **restritivo** (o restritivo é hipótese em config).

## Log

- 2026-10-31 — Diretório aberto. Cadeia TLS destravada (a falha era da origem, não do nosso
  bundle), formulário JSF mapeado por GET público, e o caminho próprio escrito com o gate FECHADO:
  provider, fonte, ramo do resolver e 18 testes sem rede. **Nenhuma certidão emitida**, nenhum
  preço, cota ou disponibilidade alterados.
