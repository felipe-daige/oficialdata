---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, justica-trabalho]
---

# Justiça do Trabalho — fontes compartilhadas — provas e smokes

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

## 2026-10-28 — mecanismo de vigilância CEAT, sem chamada externa

TDD local no app-test: contrato próprio, diff, positiva sem número, baixa, regional explícito,
recusa de SP sem município, erro/indeterminado, exclusão de homônimos e cota por destino.
Provider simulado, `Http::preventStrayRequests`, credenciais/guardas do container preservadas.
Custo desta validação: R$ 0. Não é smoke de emissão nem homologação de cobertura. Delta de
estado entregue na migration existente, instalação de produção pendente.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Quatro chaves físicas/digitais com caminhos alternativos; regional é explícito e SP depende de município. Não trocar físico por digital nem presumir toda a Justiça do Trabalho. Requisitos, estratégias, egresso, homônimos e gates variam por TRT; lista extraída não é carteira integral.

Testes recorrentes de 28/10/2026 usam fixtures. PF positiva real e alcance por TRT/acervo precisam ser localizados separadamente; prova de CNPJ ou de um TRT não homologa todos os demais.

Referências: [contrato recorrente](README.md#uso-recorrente-da-ceat--28102026), classes `CeatTrtFonte`/`CeatTrtDiretaFonte` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.
