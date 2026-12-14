---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, evidencias, ofac]
---

# OFAC — provas e smokes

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

## 2026-12-07: carga real da base própria, R$ 0

`listas:sync` com download real da origem aberta para um schema descartável do banco de teste
da worktree (`smoke_listas`, apagado no fim). Nenhuma chamada à InfoSimples, nenhum custo.
39.771 linhas (SDN + apelidos), 8,6 MB, 15 s; "Nicolas Maduro Moros" e "Petroleos de Venezuela SA" com nota 100. Nada ligado em produção. [Detalhe](../../plataforma/camada-consultas/listas-publicas.md).
