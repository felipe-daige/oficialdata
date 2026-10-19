---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, evidencias, sefaz-mg]
---

# SEFAZ-MG — provas e smokes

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


## Canário de entrada e sessão pública — 16/10/2026

- [x] SIARE: GET `CONSULTA_001?ACAO=VISUALIZAR`, IPv4 como o provider; exige campos ACAO/identificacao/numeroIdentificacao e opções com rótulos CPF/CNPJ e valores não vazios. Valores serializados variáveis não são fixados, publicados ou usados para consulta. Prova real16/10 14:47:33 UTC: VIVO/HTTP200 em0,49s. Cookie anônimo novo na operação, sem sessão humana persistente; POST e tabela de PTAs/paginação não retestados.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.

## 2026-10-19 — revisão local dos403

Lotes1010/1027: `cnd_estadual_direta_mg`,403/fatal, mensagem Erro de permissão, sem novo veredito. Classificador continua recusando inferência de regularidade. Não foi repetida consulta; nenhuma emissão/solver/fallback/cobrança/estorno, custo novo R$0. Próxima investigação na ficha, sem causa presumida.
