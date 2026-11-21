---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, mpt]
---

# MPT — provas e smokes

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

## 2026-11-01 — revisão contratual PJ regional

Fonte/provider/leitor e `CertidaoMptDiretaFonteTest` conferidos. Medição de 28/09 no código
e fixtures registra contrato com captcha; UF escolhe PRT e identidade divergente impede
veredito. Não declarar cobertura de todas as PRTs por prova de uma, nem criar validade.
Sem emissão, captcha ou custo novo; orçamento/escopo por regional continuam necessários.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Certidão da Procuradoria Regional escolhida, não carteira de tribunais trabalhistas. Conferir documento e não inventar validade ausente. Chave comercial e direta não somam cobertura/cobrança.

PF aceita na implementação; prova PF por PRT/veredito não localizada nas referências examinadas. Não herdar prova PJ ou de outra regional.

Referências: `CertidaoMptFonte`/`CertidaoMptDiretaFonte` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.
