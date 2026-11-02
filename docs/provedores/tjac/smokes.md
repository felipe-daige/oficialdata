---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, evidencias, tjac]
---

# TJAC — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-02 — positivo por CPF no e-SAJ de 1º grau, em laço fechado

A busca por CPF devolveu **o mesmo auto** que o DJEN havia publicado para a parte
(`0721545-44.2024.8.01.0001`, 2ª Vara Cível): `tjac_esaj_primeiro_grau` passou a atender CPF.
O 2º grau deu **vazio** com o mesmo CPF e segue só CNPJ — grau não herda prova do vizinho.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.
