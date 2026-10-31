---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, origem, sefaz-ac, cnd-estadual]
---

# SEFAZ-AC — bloqueado após descoberta

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): execução comercial atual.
- [Contrato parcial](certidao-debitos.md): navegação medida, recusa atual e lacunas.
- [Smokes](smokes.md): descoberta sem documento, custo zero e provas privadas.

## Estado atual

A chave vendida continua `cnd_estadual`, executada pela InfoSimples para AC. **Não há provider,
fonte própria ou liberação AC no resolver/config.** A implementação depende de medir o assistente;
não criar contrato de POST a partir dos nomes de variáveis GeneXus.

A sondagem anterior mostrava quatro passos. Nesta rodada de 31/10/2026, tanto a entrada direta
quanto o menu oficial em Chromium terminam em `acesso-negado`/404. HTTPS existe com TLS estrito,
mas não entregou o formulário. Não foi enviado CPF/CNPJ nem requisitada emissão.

**Condição para retomada:** conseguir abrir regularmente o assistente pelo menu oficial,
na infraestrutura autorizada, ou obter orientação de acesso da SEFAZ-AC. Preservar as
[evidências](smokes.md); a causa do acesso negado não foi determinada. Não repetir POSTs
inventados nem concluir inviabilidade definitiva. A migração continua em AP, SP e PE.

## Próximos passos

- [x] Verificar ausência das peças próprias no código/config.
- [x] Medir evento público do menu em navegador real e preservar evidência sanitizada.
- [ ] Obter acesso regular ao assistente e medir passos sem documento.
- [ ] Implementar provider/fonte/resolver/smoke e testes contra tráfego medido, gate fechado.
- [ ] Apresentar ato concreto (alvo, URL, evento, transporte, custo e uma tentativa) para
  autorização específica antes de emitir. Ainda não há ato executável validado.
- [ ] Homologar PDF, identidade, número, veredito, datas, dedup e custo após autorização.

## Log

- 2026-10-31 — Frente registrada como bloqueada após descoberta; condição de retomada e
  evidências preservadas. Continuação estadual em AP → SP → PE, sem liberar gates.
- 2026-10-31 — GET e menu público Chromium, sem documento/emissão: `TABLECND.CLICK` medido,
  mas assistente termina em acesso negado. Provas no ledger; gates/oferta preservados. Risco
  de retry PR tratado na mesma frente com teste do job.
