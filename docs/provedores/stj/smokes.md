---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, stj]
---

# STJ — provas e smokes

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

## 2026-11-01 — revisão das provas PJ de 28/09/2026, sem emissão nova

`CertidaoStjDiretaFonte`, `StjCertidoesProvider`, `CertidaoStjDocumento` e fixtures em
`tests/Fixtures/Stj` conferidos. Teste `CertidaoStjDiretaFonteTest` documenta PDFs reais:
negativa do CNPJ próprio e positiva Petrobras com 575 processos/13 páginas. Testes locais
validam veredito, leitura dos processos, identidade, validade de 90 dias e caminho condicional.
Custos históricos na origem: HTTP sem captcha; preço de venda não se deduz desse custo.
Sem nova consulta, CPF, emissão ou gasto nesta revisão. Isso não revalida saúde externa atual
nem prova carteira nacional completa.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Certidão do STJ, não carteira nacional. Conferir identidade no documento e validade declarada de 90 dias; chave comercial e caminho próprio são um produto.

Implementação direta declara PF/PJ provadas em 28/09/2026 e negativas/positivas sem discriminar o cruzamento pessoa × veredito. Não atribuir positivo específico PF sem localizar o artefato.

Referências: [ledger](smokes.md) e `CertidaoStjDiretaFonte`. Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.
