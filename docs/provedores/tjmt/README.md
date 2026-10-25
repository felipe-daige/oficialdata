---
status: em-andamento
atualizado: 2026-10-25
owner: OficialData
tags: [judicial, tribunal, tjmt]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJMT — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MT**.

## Onde retomar

**Frente MT (2026-10-15, pedido após reunião): cobertura integral, todas as justiças.**

**Processos — S1 (2026-10-15):** `tjmt_processos` pela [Consulta Processual unificada](consulta-processual.md)
— PJe 1º/2º grau, Apolo e Projudi numa busca, JSON público sem captcha. Pesquisa por CPF/CNPJ,
monitoramento por número (`8.11`) e carteira por OAB (três grafias da origem). **À venda desde
2026-10-15**, com a busca por OAB ligada. Carteira apresentada como **parcial**, com coleta
retomável de quatro páginas por lote até o alcance público da origem; não para mais em 40 páginas.
Monitoramento recorrente provado em 16/10 e execuções reais conferidas em 25/10. Provas em [smokes](smokes.md).

**Certidões online — S2a (2026-10-15):** seis certidões PF pelo [SEC](certidoes-sec.md) —
cível e criminal de 1º e 2º grau e as duas para fins eleitorais —, grátis na origem, emitidas por nós
com PDF arquivado e conferido (grau, tipo, CPF, nome, veredito). **À venda desde 2026-10-15** (OK do
dono), provadas pelo provider (6/6) e pelo produto (lote 973, 3 modalidades). Exigem data de
nascimento; o 1º grau só cobre processos em andamento em que a pessoa é ré; positivo do 1º grau é
recusa sem veredito (estorna), do 2º grau é Positiva sem documento.

**S2b — certidões com custas: ESTACIONADO (2026-10-16, decisão do dono).** Nenhuma certidão paga
sai agora. Volta quando o pagamento da guia (boleto BB/FUNAJURIS) estiver automatizado, com escopo
PJ 1º e PJ 2º grau. Fluxo, custas reais medidas pelo simulador e gratuidade PF em
[certidoes-sec.md](certidoes-sec.md#pedidos-pagos-s2b--medido-estacionado).

**Continuação da frente MT:** TRT23 e demais ramos têm estado próprio no [índice por estado](../tribunais/estados.md).

## Pendências do monitoramento — auditoria de 25/10/2026

- [x] Consulta por número, persistência entre sistemas/graus e linha de base recorrente implementadas; seis acompanhamentos de três CNJs em produção, sem pausa, com próximas verificações em 26/10. Dois CNJs positivos relidos sem gravação; um segue não localizado na consulta pública.
- [x] Canário HTTP `http_tjmt_processos` instalado e agendado; cache VIVO em 25/10 às 12:40:20 UTC. Prova a porta/contrato vazio, não uma ficha positiva nem a entrega de alertas.
- [x] Carteira OAB: checkpoint transacional `carteira_tjmt`, continuação por fonte pendente além de40, fim no teto166 com limite explícito e descarte de resposta antiga após alteração da inscrição. Regresso simulado42páginas e165→166; prova real5páginas/269CNJs únicos em banco exclusivo com rollback. Sem OAB/MT cadastrada em produção no inventário desta auditoria.
- [x] Descoberta por CPF/CNPJ: `VigilanciaTjmt` enumera as páginas acessíveis em lotes retomáveis, em vez de rodízio de uma página por verificação. `tjmt_coleta` vincula retomada ao documento e à execução; continuação não cobra outra consulta nem consome nova reserva semanal. Falha não avança página/última conclusão; cancelamento invalida a coleta. Limite, instabilidade, restritos e identidade não confirmada ficam no checkpoint e na trilha. Sem vigilância TJMT cadastrada em produção nesta auditoria.
- [x] Desfecho individual por CNJ: a resposta de um irmão do mesmo cliente não encobre um número não localizado; consulta por número e estorno individual preservados.
- [x] Cadeia de alerta validada com HTTP, persistência, classificação, Central e entrega interceptada, nas cadências imediata/diária. Corrigida a chave de deduplicação que silenciava a segunda rodada de atos do processo. Nenhuma mensagem externa enviada; homologação de transporte real não foi exercitada, por pedido do usuário.

**Limite externo confirmado:** `1009473-81.2023.8.11.0041` tem DV válido, mas não aparece na consulta
pública TJMT (sem/com máscara, inclusive arquivados) nem no histórico público DataJud. Porta antiga
PJe redireciona à mesma consulta unificada. Ausência pública não comprova inexistência ou sigilo;
acesso a esse feito depende de confirmação do número/link oficial ou acesso autorizado na origem.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [Consulta Processual unificada](consulta-processual.md): contrato medido de processos (busca, detalhe, OAB, limites).
- [Certidões pelo SEC](certidoes-sec.md): contrato medido das seis certidões online (emissão, PDF, positivo, validade).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações (PJe 1º/2º, Apolo, Projudi — mesmo CNJ em várias instâncias).
- [x] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade — número, CNPJ, OAB e CPF provados em 2026-10-15, CPF com controle positivo (58 processos). Busca por nome não é oferecida; prova recorrente por número em 16/10, limites adicionais da carteira e descoberta registrados acima.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo — seis online PF à venda (S2a); pagas e PJ no S2b, estacionado até haver pagamento automatizado.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-25 — Coletas retomáveis OAB/documento, desfecho por CNJ e deduplicação por rodada de atos corrigidos; delta mínimo instalado,210testes/911asserções e Pint aprovados, mensagens interceptadas e tela revisada nos dois temas/desktop/celular. Contrato e provas atualizados no mesmo commit.

- 2026-10-25 — Auditoria somente leitura: seis acompanhamentos/três CNJs, duas consultas positivas e uma não localizada; 54 testes/189 asserções aprovados. Corrigidas pendências documentais de recorrência/canário e registrado corte silencioso da carteira OAB em 40 páginas; sem alterar código, gates, cobrança ou monitoramentos.

- 2026-10-16 — Auditoria de saúde: sete fontes presentes no registry, sessão processual não se aplica; SEC usa jar e token por operação. Observador/telemetria comuns conferidos sem consulta nova, canário periódico ainda pendente; [matriz por fonte](../origens.md#inclusões-revalidadas-no-registry--16102026) e ledger atualizados.

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-15 — Consulta Processual unificada medida e integrada (`tjmt_processos`), liberada em janela de admin; achados: CNJ em várias instâncias e OAB por grafia gravada.
- 2026-10-15 — `tjmt_processos` aberto ao cliente e busca por OAB/MT ligada, com OK do usuário.
- 2026-10-15 — S2a: seis certidões online do SEC integradas (`TjmtSecProvider`, `TjmtCertidaoFonte`), provadas pelo provider e pelo lote 973, liberadas em janela de admin.
- 2026-10-15 — S2a aberto ao cliente: as seis saíram de `fontes_janela_admin`, com OK do usuário.
- 2026-10-15 — Busca por CPF com controle positivo: 58 processos, identidade confirmada em todos.
- 2026-10-16 — S2b medido sem gastar (bundle + simulador): custas reais 1º R$ 43,37 + R$ 5,98/ano (teto R$ 100,33), 2º R$ 21,68 + R$ 2,98/ano; estacionado até automatizar o pagamento.
