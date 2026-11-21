---
status: em-andamento
atualizado: 2026-11-12
owner: OficialData
tags: [provedor, origem, registro-civil]
---

# Registro Civil — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [crc-sdd](crc-sdd.md): contrato/contexto técnico existente; observar sua data.
- [crc](crc.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `assistido`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
- 2026-11-12 — 🔴 **Desligadas** por decisão do Felipe: `CRC_CERTIDAO_OBITO_HABILITADO=false` (`crc.habilitado`). `obito_registro` e `certidao_obito` ficam com `pronta()` = `false`, fora de `chavesDisponiveis()` inclusive para admin; nada foi removido (classes, cards, lote #508 seguem). Religar = `true` + `config:cache` em app/worker/scheduler/worker-api + reciclar workers.
- 2026-11-12 — Pesquisa pública (R$ 0): existe **convênio oneroso** da CRC com web service por CPF (consulta simples R$ 0,50, qualificada R$ 1,00, monitoramento R$ 0,35/mês, franquia R$ 400/mês — tabela de 2019) e um conveniado privado que revende (Conecta/Life Checking). Ver [crc § Quem já tem convênio](crc.md#quem-já-tem-convênio--e-o-convênio-pago-existe-pesquisa-2026-11-12-r-0).
