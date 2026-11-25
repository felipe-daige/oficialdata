---
status: em-andamento
atualizado: 2026-11-24
owner: OficialData
tags: [provedor, origem, cetesb]
---

# CETESB — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cetesb-areas-contaminadas](cetesb-areas-contaminadas.md): contrato/contexto técnico existente; observar sua data.
- [cetesb](cetesb.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `assistido`, `cetesb`, `datageo`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
- 2026-11-24: entrada nova do licenciamento localizada no e-CETESB (API JSON pública, R$ 0); base só desde 03/2023, legado sem casa nova; provider não migrado, venda segue suspensa ([contrato](cetesb.md#entrada-nova-e-cetesb-medida-em-24112026)).
- 2026-11-24: provider migrado para o e-CETESB, smoke da fonte conferido (R$ 0) e venda reaberta com OK do Felipe, avisando o recorte de 03/2023 no card, no chip e no resultado.


## Canário público de acesso e contrato — 16/10/2026

- [x] DataGEO/SEMIL: `DescribeFeatureType` da camada `datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO`, conferindo nome da camada e campos Razao_Social/Municipio/Classificacao_Atual/MGEOM. Não usa GetFeature, filtro por empresa, geometria ou documento. A aprovação deste schema não prova o licenciamento CETESB.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Log16/10/2026: canário implementado, agendado e aprovado na prova gratuita; regras e limites no contrato do serviço e ledger deste órgão.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.
