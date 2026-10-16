---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, origem, spu]
---

# SPU — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [spu-dados-imoveis](spu-dados-imoveis.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `spu_cadastro`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.


## Canário público de acesso e contrato — 16/10/2026

- [x] SPU: `GET /Cadastro/Cad_ConsPedido.asp`, campos `SelRIP`/`TextRip` e opções CPF/CNPJ presentes. A navegação entre tipos é JavaScript; não consultou responsável nem imóvel. O provider atual declarado é `spu_cadastro`; referências à revenda na abertura do contrato são históricas.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Log16/10/2026: canário implementado, agendado e aprovado na prova gratuita; regras e limites no contrato do serviço e ledger deste órgão.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.
