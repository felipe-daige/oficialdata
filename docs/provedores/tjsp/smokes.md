---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [provedor, evidencias, tjsp]
---

# TJSP — provas e smokes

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

## 2026-10-15 — Auditoria de sessão e intervenção

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.

## 2026-10-17 — Lote1: relações e-SAJ reais e execução isolada

Medições via `tjsp:enumerar-relacao`, sem assinatura, débito ou envio. Saída efetiva direta;
solver/proxy tarifado bloqueados pelo contrato `sem_custo`. Custo novo observado: **R$0**.
Capturas HTML sanitizadas, hashes originais/sanitizados, JSON e checkpoints preservados no host
em `assets-privados/tjsp-vigilancia-20261017/`. UTC das capturas de madrugada18/10 corresponde
à operação local17/10. Relação por documento não prova polo passivo ou evento posterior.

| Controle / acervo | Resultado real | Alcance e limite |
|---|---|---|
| INSS `29979036000140` / Câmaras `cposg` | Total495/20 páginas; duas passagens + além do fim,42 leituras; primeira494 registros únicos, segunda495 | Repetição entre páginas, contagem divergente e ordem/conjunto instáveis: **parcial**, sem afirmar integralidade |
| USP `63025530000104` / Câmaras `cposg` | Total200/8 páginas; duas passagens + além,18 leituras,200 registros únicos nas duas | Relação publicada conferida nesta amostra; teto não observado, cobertura universal não provada |
| USP / Colégio `cposgcr` | Total81/4 páginas; duas passagens + além,10 leituras,81 registros únicos em cada | Pedir página5 publica4 exatamente igual. Clamp comprovado, tratado só quando total/página/hash conferem. `usp-clamp-20261017/cposgcr/` |
| INSS / Colégio | Total3/1 página; duas passagens + além,4 leituras | Prova inicial anterior ao tratamento do clamp, conservada como parcial. Não conta como controle de alto volume |
| PF de controle já documentado / Câmaras | HTTP200, único Agravo `2149311-60.2025.8.26.0000` | Confirma controle PF positivo, uma leitura/redirect para ficha; enumeração/polo não homologados |
| Banco do Brasil `00000000000191` / Câmaras | HTTP200, total401/17 páginas,25 registros na primeira | **Zero inicial respondeu nesta medição**; a limitação histórica não pode ser tratada como defeito permanente. Travessia completa e demais acervos ainda pendentes |
| INSS / `cpopg` | HTTP200 com recusa temporária reconhecida pelo provider | `retry`, sem total ou negativa; revalidação do teto1000/filtros não obtida nesta tentativa |

O total da origem conta registros/fichas, que podem incluir recursos distintos do mesmo CNJ.
O enumerador conserva código/foro por registro e deduplica CNJs separadamente; não confundir
494/495 registros com cardinalidade universal de ações. Nenhum teto novo foi configurado.

Validação sintética com HTTP bloqueado, notificações/e-mails/fila interceptados e transações
revertidas em `oficialdata_test`: **107 testes/398 asserções aprovados**, relatório
`validacao/lote1-junit.xml`. Cobre cursores/retomada, clamp, instabilidade, falha de cada porta,
zeros, cancelamento/expiração/pausa, baseline/histórico, dois documentos no mesmo CNJ, destinatários
e trava da mesma vigilância. Não é piloto real nem prova de concorrência entre workers reais.

Regressões legadas de vigilância/contratação/progresso/índice:90 aprovadas/9 falhas. Comparação
sem os dois hunks próprios de `VigilanciaPartes` reproduziu as mesmas9 falhas no arquivo legado:
duas contagens esperam1 chamada mas já há complemento nominal (2); sete expectativas de preço
divergem da escada vigente. Relatório `validacao/baseline-legado.xml`; testes não foram alterados
para esconder essas falhas e nenhuma regra comercial foi mudada.

Delta da migration existente instalado apenas no teste; prévia em produção mostrou três tabelas
e quatro timestamps ausentes, sem DDL aplicado. Gates `VIGILANCIA_TJSP_MOTOR` e
`VIGILANCIA_TJSP_ALERTAS` seguem desligados. Implementação em andamento; eproc/documento,
completude do índice, revisão visual e piloto dos lotes2/3 continuam pendentes.

## 2026-10-18 — Lote2: acesso anônimo real e validação isolada do índice

GETs diretos, sem solver/proxy/sessão pessoal, em quatro hosts processuais:

- `eproc1g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  redireciona302 ao host `eproc-consulta.../consulta_1g`; o público redireciona302 à unificada.
- `eproc2g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  redireciona302 ao host `eproc2g-consulta.../eproc`; este também redireciona302 à unificada.
- Unificada1º/2º: HTTP200, campos `num_processo`, `instancia`, captcha e prefixo oculto;
  opções Primeiro Grau/Tribunal de Justiça/Turmas Recursais. Opção presente não prova consulta
  positiva nem autoriza configurar `TJSP`/`TUR` em produção.
- Raízes `eproc1g.../eproc/` e `eproc2g.../eproc/` redirecionam302 a `SSO/login`.

Provas sanitizadas e metadados/hash em `eproc-anonimo/` no diretório privado do lote1, copiados
ao host. A [FAQ oficial](https://portal.tjsp.jus.br/eproc/Duvidas/Duvida?id=12&pagina=3) continua
descrevendo filtros adicionais, e o [manual oficial](https://www.tjsp.jus.br/Download/EPROC/ManuaisPublicoExterno/1.5-EPROC-ADV-EXTERNO-TJSP-Como-consultar-processos_26.01.2026.pdf)
separa pesquisa pública por número de pesquisa em contexto logado. Esses GETs não provam
inexistência de busca documental em todos os perfis. Sessão processual habilitada e orçamento
de solver/proxy para controles CNJ continuam pendentes; nenhum jar de certidões foi utilizado.

**Custo novo observado R$0.** Sem POST de pesquisa, emissão, contratação, débito ou mensagem.
Revalidação gratuita adicional do lote1: USP/cpopg total1000/40 páginas na primeira leitura;
INSS/cpopg temporariamente indisponível. Itaú/Colégio nas primeiras3 páginas apresentou total
variável e repetição, sem teto numérico novo inferido; travessia ainda em andamento.

**Validação sintética:**37 testes/195 asserções aprovados, `validacao/lote2-junit.xml`. Banco
`oficialdata_test`, rede bloqueada, fila/transportes interceptados.2001 candidatos atravessados
em duas páginas, atraso fora do snapshot, graus separados; buraco entre dias, coleta de hoje
aberta e falha no bloco501 com rollback dos500 anteriores. Identidade PJ/CPF mascarada não
confirmada; dois documentos no mesmo CNJ, decisão humana, cancelamento e orçamento da fila.
Sem prova de piloto real ou concorrência de workers reais. Calendário de produção12–16/10
retornou dez dias×graus sem evidência: ledger novo ainda não instalado; dados existentes não
foram declarados ausentes. Delta adicional só em teste, sem ativar gates.
