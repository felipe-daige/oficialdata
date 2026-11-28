---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, origem, prefeitura-sp]
---

# Prefeitura de São Paulo — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cadin-sp](cadin-sp.md): contrato/contexto técnico existente; observar sua data.
- [duc-prefeitura-sp](duc-prefeitura-sp.md): contrato/contexto técnico existente; observar sua data.
- [geosampa](geosampa.md): contrato/contexto técnico existente; observar sua data.
- Certidão de IPTU por SQL, sem login (formulário anônimo do DUC, 27/11/2026): contrato em [prefeituras/sp-certidao-imovel.md](../prefeituras/sp-certidao-imovel.md), porque a fonte `cnd_imovel_municipal` é do seletor municipal. A Ruling M do [DUC](duc-prefeitura-sp.md) vale para ela.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `assistido`, `cadin_sp`, `geosampa`, `infosimples`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.


## Canário público de acesso e contrato — 16/10/2026

- [x] GeoSampa: 21 camadas, incluindo lote compartilhado, cada uma com identidade e sinal separados. Os contratos vêm do mesmo mapa usado pelo provider; conferem nome da camada, geometria e colunas SQL quando exigidas. `DescribeFeatureType` não consulta imóvel. Schema aprovado não comprova a semântica dos filtros espaciais nem incidência em um alvo.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Log16/10/2026: canário implementado, agendado e aprovado na prova gratuita; regras e limites no contrato do serviço e ledger deste órgão.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.
