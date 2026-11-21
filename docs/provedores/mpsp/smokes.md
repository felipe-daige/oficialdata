---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, mpsp]
---

# MPSP — provas e smokes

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

## 2026-11-01 — revisão local das naturezas PJ

Classes cível/criminal, RPA provider e `CertidaoMpspCivelTest` conferidos; medição de 09/09
referenciada nas classes/fixtures, incluindo falha e posterior recuperação criminal.
Cabeçalho distingue natureza, não apenas o texto NADA CONSTA. Falha de origem não vira
negativa. Sem nova consulta, emissão ou custo; revisão não homologa todos os desfechos atuais.

## 2026-11-01 — revisão da relação de inquéritos por revenda

`MpSpInqueritoCivilFonte` e quatro cenários locais conferidos: identidade documental de entrada,
`procedimentos[]`, comprovante, 611 indeterminado e 612 vazio. Registro histórico da revenda
na classe/contrato permanece negativo, tarifado R$ 0,24; não prova ramo positivo CNPJ nem
paginação comercial. Nenhuma nova consulta paga, emissão, mensagem ou mudança de gate.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Duas certidões de procedimentos extrajudiciais, não carteira TJSP ou condenações. Natureza é o cabeçalho CAO Cível/CAOCRIM, pois o corpo tem a mesma frase de veredito. Não inventar nascimento/filiação nem usar falha histórica criminal como prova de indisponibilidade atual.

Contrato implementado e exemplos de PF/PJ não discriminam por si uma prova PF completa por natureza/veredito. Localizar PDF e identidade específicos antes de ampliar homologação.

Referências: `CertidaoMpspCivelFonte`/`CertidaoMpspCriminalFonte` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.
