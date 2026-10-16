---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, origem, semad-mg]
---

# SEMAD / órgãos ambientais de Minas Gerais — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [siam-mg](siam-mg.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `assistido`, `siam`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Falha parcial não comprova ausência no SIAM — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

SIAM mantém resultados positivos parciais com ressalva. Se um caminho reconhecido retorna zero e o outro falha/tem forma desconhecida, agora devolve retry; só zero reconhecido nos dois caminhos permite ausência. Testes simulados; HTTP público sem sessão, manutenção de login não se aplica.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: falha parcial não comprova ausência no siam revisado com implementação e produção; evidências e limites no ledger do órgão.


## Canário público de acesso e contrato — 16/10/2026

- [x] SIAM: `GET /index.jsp`, campos `cpf_cnpj` e `cpf_cnpj_emp` presentes. Não submeteu nenhum documento; as duas buscas POST continuam fora desta prova.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Log16/10/2026: canário implementado, agendado e aprovado na prova gratuita; regras e limites no contrato do serviço e ledger deste órgão.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.
