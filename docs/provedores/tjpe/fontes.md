---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjpe]
---

# TJPE — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

**14/11/2026:** `tjpe_pje_primeiro_grau` e `tjpe_pje_segundo_grau` — `TjpePje{Primeiro,Segundo}GrauFonte`
sobre `PjeLegadoPortalFonteBase`, provider `pje_legado` (`PjeLegadoPortaisProvider`), por número e
CPF/CNPJ, saída residencial obrigatória (`via_proxy_residencial`, declarada em
`App\Support\Egresso\Catalogo`). Na varredura PF/PJ e na busca nacional. A chave antiga
`tjpe_pje_processos` (rótulo e preço) não tem classe e não é esta fonte.

O parágrafo abaixo é de 02/11 e vale só para certidões:

Sem fonte específica identificada **no código** — e isso continua verdade em 02/11/2026: nenhuma
classe `Fonte` endereça o TJPE, e a InfoSimples não revende nenhum slug de PE.

⚠️ Ausência de fonte **não é** ausência de origem. Em 02/11/2026 o canal de certidões do tribunal
foi localizado e seu contrato de transporte medido por leitura pública, sem custo e sem emissão:
**12 endpoints de emissão, 8 vendáveis**, sem login. Ver [certidoes.md](certidoes.md) e
[smokes.md](smokes.md). Enquanto não houver emissão provada, nada disso é cobertura.

Fontes nacionais não são automaticamente homologação local.
