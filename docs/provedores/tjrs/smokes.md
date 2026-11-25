---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, tjrs]
---

# TJRS — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-01 — revisão das certidões nominais PJ

Contrato e classes da família `TjrsDistribuicaoFonteBase` conferidos com fixtures e testes
de provider/fonte. [Medições de 14/21 de setembro](../../verticais/advocacia/certidoes-distribuicao-tjrs.md)
registram sete tipos PJ emitidos para DOM PUB PRODUCOES (`51.093.616/0001-95`), e recusa em
todos os tipos para outro nome. O documento é nominal, sem validar o CNPJ como chave.
Recusa não implica positiva. Cível 2º genérica não está na oferta, e tipos PF ficam adiados.
Revisão local sem emissão, consulta, gasto ou revalidação de disponibilidade atual.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Onze tipos PF. Sete cíveis de 1º pesquisam nome exato; CPF impresso não confirma identidade. Folha corrida: condenação definitiva ou pena ativa; criminal: condenação definitiva, não distribuição pendente. Duas LC 135/2010 de 2º não são certidões genéricas e conferem identidade por RG, pois não imprimem CPF. Recusa/homonímia não é veredito.

Contrato registra onze emissões PF em 21/09/2026 com qualificação completa. Endereço não é requisito PF; sexo/nacionalidade/estado civil não recebem defaults. Nome do cadastro do tribunal pode divergir no 2º, com RG conferido.

Referências: [contrato das três famílias](../../verticais/advocacia/certidoes-distribuicao-tjrs.md), `TjrsDistribuicaoFonteBase`/`TjrsInelegibilidadeFonteBase` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

As 7 de PJ (cível, execução fiscal, execução patrimonial, falência, família, insolvência, orfanológica) voltaram `fatal` sem cobrança: "O documento solicitado não pode ser fornecido por meio eletrônico para a pessoa acima referida". O TJRS busca pelo nome (F. D. D. SERVICOS LTDA). Sem PDF, as APIs seguem fechadas.

Atualização 23/11/2026 (CPF do dono): folha corrida, criminal e inelegibilidade criminal negativas, PDF identifica nome, mãe, nascimento e RG; APIs abertas. Inelegibilidade cível: "não pode ser fornecido por meio eletrônico" (fechada).

Atualização 23/11/2026: as 7 de PJ recusaram de novo em horário comercial, mesmo texto. O TJRS pesquisa pelo NOME e a razão social da casa (F. D. D. SERVICOS LTDA) é genérica; a recusa é do nome, não do horário. Prova possível pelo CPF do dono, que exige logradouro e número.

Atualização 23/11/2026 (CPF do dono com logradouro e número): cível, execução fiscal, execução patrimonial, falência, família, insolvência e orfanológica negativas; APIs abertas. O CNPJ da casa segue recusado pelo nome.
