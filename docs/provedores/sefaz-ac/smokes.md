---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, evidencias, sefaz-ac]
---

# SEFAZ-AC — ledger

[Visão geral](README.md) · [Contrato parcial](certidao-debitos.md)

## 2026-10-31 — descoberta pública, sem emissão

- GET HTTP/HTTPS, navegação inicial Chromium real e um clique no item Certidão Negativa do
  menu oficial; **nenhum CPF/CNPJ, login, solver ou pedido de certidão**.
- Menu abre normalmente; `TABLECND.CLICK` retorna redirect, mas assistente termina em
  `acesso-negado`/404 pela navegação regular. HTTP curl recebe WAF 403. Causa não determinada.
  Sem variação de identidade ou egresso para superar recusa.
- Prova sanitizada: `assets-privados/sefaz-ac-descoberta-20261031/`, manifesto SHA-256 local.
  Cookies, tokens, estados assinados e querystrings efêmeras removidos. Rede preserva somente
  navegação relevante; exclui mídia/fontes.
- Custo origem/solver/revenda: **R$ 0**. Nenhuma cobrança ou mudança de gate.
- Sem número, PDF, veredito, emissão, validade, tempo de emissão ou dedup homologados.
- `artisan help cnd-estadual:smoke-direta` conferido no container principal; AC ainda não é
  suportado pela lista de fontes próprias. Nenhum `--confirmo` executado.

## 2026-10-31 — continuidade da migração

- Capturas e manifesto da descoberta anterior preservados, sem nova chamada AC.
- Frente bloqueada até acesso regular ao assistente ou orientação do órgão. Causa da recusa
  desconhecida; nenhuma conclusão de inviabilidade. Execução independente segue AP → SP → PE.
- Nenhum documento, emissão, solver ou custo externo novo em AC; gates preservados.
