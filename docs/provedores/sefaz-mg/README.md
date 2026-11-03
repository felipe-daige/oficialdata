---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, sefaz-mg]
---

# SEFAZ-MG — fontes e integrações

## CDT pela API em manutenção — 02/11,20h

- [x] Própria e Brasil Salomão atravessaramHTTPS→fila`api`→worker comercial→CDT mTLS→arquivo
  original→download,protocolos1071/1073,sem RPA/InfoSimples/humano/solver pago. Ambos negativos,
  CNPJ completo/razão social e validade explícita31/01/2027 conferidos,texto/visual/hash.
- [x]1071:31s no worker;cliente ainda via202 após29s,GET posterior entregou sem novo pedido.
  1073:21,873s atédownload. Cada pedidoR$0 externo euma unidade da cota;saldo preservado.
  Replay202/protocolo preservado e conflito422 sem novo ato. API limita uma consulta e
  não repete após401/419;intenção persistente bloqueia job duplicado/cache perdido. Web preservada.
- [ ] OfertaAPI conjunta/CADDI,capacidade/disponibilidade sustentadas. WebMG existente ativa,
  API nova somenteadmin em manutenção;duas operações não homologam escala ouSLA.

[Contrato CDT](../../plataforma/camada-consultas/sefaz-mg-cdt.md),[API](../../plataforma/api/cnd-estadual.md)
e[ledger](smokes.md). Log02/11 — Dois alvos concluídos pelaAPI/worker comercial,sem abrir
gate novo ou alterar chave/preço/cota;ressalvaITCD e alcance administrativo/dívida ativa noPDF.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [siare-mg-protesto](siare-mg-protesto.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `sefaz_mg_cdt`, `siare_mg`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.


## Canário de entrada e sessão pública — 16/10/2026

- [x] SIARE: GET `CONSULTA_001?ACAO=VISUALIZAR`, IPv4 como o provider; exige campos ACAO/identificacao/numeroIdentificacao e opções com rótulos CPF/CNPJ e valores não vazios. Valores serializados variáveis não são fixados, publicados ou usados para consulta. Prova real16/10 14:47:33 UTC: VIVO/HTTP200 em0,49s. Cookie anônimo novo na operação, sem sessão humana persistente; POST e tabela de PTAs/paginação não retestados.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.

## MG403 no incidente Gabriel — 19/10/2026

- [x] 19/10: causa fechada, CDT Positiva restrita ao contribuinte (regra oficial); 403 vira `Restrita ao contribuinte`. Antes: lotes1010/1027 mantinham403/fatal, sem veredito. O próprio provider registra sucesso da CEMIG sem IE, então ausência de inscrição não explica sozinha o403. Comparar artefatos/token/solicitante/alvo e portal manual antes de mudar contrato; sem fallback pago automático.

Log: 19/10/2026 — Diagnóstico conferido na persistência e no classificador; investigação proposta, nenhuma nova consulta, cobrança ou estorno.

## CADDI — conta comum isolada,02/11,21h

Uma conta semadmin, em banco/Kernel/fila exclusivos, atravessou orçamentoR$0,30, débito
fictício no aceite, worker database, origem real e download200. Um ato para63112970000107,
controleA832A25DA87D9FBB39DA47F1C43A40A8,268384bytes; original/texto/visual/identidade
conferidos. Outra conta404 e token legado sem escopo403. GET recuperou o download existente
após corrigir a expectativaStreamedResponse do piloto e espaços do extrator, sem reemissão.
Hash e limites no ledger. Não é aberturaHTTPS paraCADDI: ofertaAPI continua somenteadmin,
web vigente preservada, nenhuma conta/financeiro de produção foi alterada.

Testes de conta comum com origem local:503 estorna e não repete;403 restrito conclui cobrado
semPDF, sem afirmar negativa/débito. SeCADDI pagar apenas por documento, definir essa regra
antes de abrir. Custo externo medidoR$0; custo econômico estimado inclui infra e operação,
não confundir origem gratuita com custo total zero. Log02/11,21h: prova comum privada e
limites comerciais em [contratoCADDI](../../plataforma/api/cnd-estadual.md), abertura conjunta pendente.
