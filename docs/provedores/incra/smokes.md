---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, evidencias, incra]
---

# INCRA — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [sigef-smokes](sigef-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — Auditoria de sessão e intervenção

O vigia compartilhado passou a ler o batimento existente (45s), sem executar consulta nem solver. Processo atual com batimento não comprova sessão ou entrega: falhas/último fatal do fluxo e revalidação continuam registrados no ledger específico SIGEF. Perfil/navegador/atendente de outra tarefa preservados.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.

## 20/12/2026 — Leitura de saúde das parcelas e dos detalhes do SIGEF

O GET gratuito de saúde da Ficha mostrou `sigef_parcelas` e `sigef_detalhes_parcela` operacionais
sob controle automático. As duas ainda exibiam um aviso de reinício e `desde` de 23/10, apesar
do retorno de fora para operacional em 15/12. O [contrato de saúde](../../plataforma/api/relatorios.md#saúde-das-fontes)
passa a omitir esses campos. A verificação usou a leitura já disponível e testes locais.
Nenhuma nova chamada ao SIGEF, ação no robô ou emissão. Custo adicional de R$ 0,00.
