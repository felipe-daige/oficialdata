---
status: pendente
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, evidencias, sefaz-ms]
---

# SEFAZ-MS — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Nenhum ato na origem até 2026-10-30

🔴 **A certidão de MS NUNCA foi emitida por nós.** O contrato saiu de `GET` público e da leitura do
JavaScript do portal: formulário, captcha, os quatro passos e o dedup da origem. Não houve `POST`,
logo não há desfecho medido, PDF arquivado, taxa de acerto do OCR nem tempo real.

A primeira emissão **estava autorizada pelo Felipe em 30/10/2026 e foi bloqueada pelo classificador
de segurança do agente**, por envolver gasto real (o OCR do captcha). Fica pendente de liberação.

Quando acontecer, registrar aqui: data, alvo, tipo de identificação, se a origem disse
`possuiCertidao`, qual chave foi usada, desfecho, número da certidão, tentativas de captcha, custo
somado do OCR, tempo e o caminho do PDF em `assets-privados/`.

## Medições sem custo — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET /pndfis/Home/Emissao` | `200`, 12.313 bytes; cookie de sessão; sem login |
| Captcha | `GET /pndfis/Captcha/Show` → **PNG 140×40, 2.675 bytes**; refresh por `?t=<ms>`; campo da tela em `text-transform: lowercase` |
| Formulário | `POST /pndfis/Home/EmissaoImprimir` no HTML, mas o fluxo real é por AJAX (ver contrato) |
| Tipos aceitos | `IE` · `CPF` · `CNPJ`, cada um com máscara própria no `jquery.maskedinput` |
| Fluxo | lido do JS da página: `Validar` → `Emissao` → `Imprimir` |
