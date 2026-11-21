---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, pgfn]
---

# PGFN — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-09 — porta da API `/v1/consultas/devedores-pgfn`, positivo

Smoke da PORTA, autorizado pelo Felipe em 09/11/2026. Alvo próprio (CNPJ 63112970000107), token de
admin emitido para o smoke e revogado no fim. Chamada por `https://api.oficialdata.com.br`.

Protocolo 1090: `202` no aceite, `200` no acompanhamento, veredito `Negativa` / `nada_consta: true`.
**Custo de origem R$ 0** — a resposta sai da base local de dados abertos, sem chamada externa.

Duas medições que viraram contrato na spec da API:

- **`posicao` vem como `06/2026`** — formato `MM/AAAA`, não ISO. A doc da API foi corrigida contra
  isto; o exemplo que eu havia escrito trazia `2026-09-30` e estava errado nos dois eixos.
- **O retrato carregado é de JUNHO/2026**, ou seja ~5 meses atrás, não o trimestre anterior. Quem
  vende precisa dizer "retrato de junho", não "do último trimestre". Vale conferir se a carga do
  3º trimestre entrou — se não entrou, a defasagem é maior do que o desenho previa.
- `origem` e `casamento` **não** saem no payload da API (removidos em `projetarResposta()`): são
  mecânica interna de casamento do CPF mascarado, não produto.

Sem emissão, sem protocolo em origem e sem débito de cliente.

## 2026-11-09 (cont.) — não há dump novo: estamos no mais recente que a PGFN publicou

`OrigemDadosAbertosPgfn::ultimoTrimestre()` (HEAD na origem, sem download) devolveu
**`2026_trimestre_02`** — o mesmo que já está carregado (`posicao: 06/2026`). O 3º trimestre **não
existe** no portal de dados abertos em 09/11/2026.

Consequência de produto, e ela é boa: o atraso de ~5 meses é da PGFN, não nosso. O texto honesto
é *"retrato de 06/2026, o mais recente publicado pela PGFN"*, e não "estamos desatualizados".
`pgfn:devedores-sync` não tem o que fazer até o 3º trimestre sair; rodá-lo hoje só avisa e sai.

Formato de `posicao` corrigido na spec da API: vem **`MM/AAAA`**, não ISO. O exemplo que eu havia
escrito (`2026-09-30`) estava errado no formato e na data.
