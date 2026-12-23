---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, evidencias, minhareceita]
---

# MinhaReceita — provas e smokes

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

## 2026-10-18 — cadastro salvo na ficha CND, sem consulta externa

Apresentação reutiliza somente cadastro comprovadamente entregue à mesma conta/documento antes do lote, com data; não altera os resultados persistidos nem conta uma entrega nova. Seleção explícita de cadastro gera um único job por alvo no grupo das demais fontes, sem multiplicar pelas UFs. Testes isolados cobrem reuso, ausência, CPF, conta/documento/data, precedência da execução atual e manutenção das CNDs quando o cadastro falha. Fonte/conector/contrato mantidos. Custo externo R$0; nenhuma chamada à MinhaReceita ou emissão estadual. Evidências visuais sintéticas em `assets-privados/rede-multiuf-20261018/`; não é smoke da origem.

Verificação final:29 testes/185 asserções e4 cenários Chromium1440/390px claro/escuro aprovados, Pint e diff sem erros. Cadastro contextual não aumenta contagem de respostas nem falhas da execução atual. Capturas `*-cadastro-salvo.png`; navegação lateral isolada na fixture, sem validação em aparelho físico.

## 2026-12-21 | Estúdio com origem simulada

`tests/Feature/Investigacao/EstudioAlvoTest.php` usou `Http::fake` restrito à MinhaReceita e bloqueio de chamadas não simuladas. Conferidos CNPJ numérico e alfanumérico na URL, razão social, máscara da pessoa física, sócio pessoa jurídica, reenvio, resposta vazia, empresa divergente, falha de conexão e HTTP 5xx. A reserva ficou habilitada na configuração do teste para comprovar que o Estúdio a dispensa. A conferência e o cadastro de 500 CNPJs em lote não enviaram requisições. Custo externo de R$ 0,00. A aceitação do CNPJ alfanumérico pela origem real continua sem medição nesta entrega.
