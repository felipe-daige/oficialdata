---
status: em-andamento
atualizado: 2026-10-16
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
2026-10-15**, com a busca por OAB ligada (carteira MT "completa"). Provas em [smokes](smokes.md).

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

**Próximo — S3:** TRT23 (Justiça do Trabalho MT).

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [Consulta Processual unificada](consulta-processual.md): contrato medido de processos (busca, detalhe, OAB, limites).
- [Certidões pelo SEC](certidoes-sec.md): contrato medido das seis certidões online (emissão, PDF, positivo, validade).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações (PJe 1º/2º, Apolo, Projudi — mesmo CNJ em várias instâncias).
- [x] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade — número, CNPJ, OAB e CPF provados em 2026-10-15, CPF com controle positivo (58 processos). Busca por nome não é oferecida; monitoramento por número aceito pelo roteador, sem prova recorrente.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo — seis online PF à venda (S2a); pagas e PJ no S2b, estacionado até haver pagamento automatizado.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-16 — Auditoria de saúde: sete fontes presentes no registry, sessão processual não se aplica; SEC usa jar e token por operação. Observador/telemetria comuns conferidos sem consulta nova, canário periódico ainda pendente; [matriz por fonte](../origens.md#inclusões-revalidadas-no-registry--16102026) e ledger atualizados.

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-15 — Consulta Processual unificada medida e integrada (`tjmt_processos`), liberada em janela de admin; achados: CNJ em várias instâncias e OAB por grafia gravada.
- 2026-10-15 — `tjmt_processos` aberto ao cliente e busca por OAB/MT ligada, com OK do usuário.
- 2026-10-15 — S2a: seis certidões online do SEC integradas (`TjmtSecProvider`, `TjmtCertidaoFonte`), provadas pelo provider e pelo lote 973, liberadas em janela de admin.
- 2026-10-15 — S2a aberto ao cliente: as seis saíram de `fontes_janela_admin`, com OK do usuário.
- 2026-10-15 — Busca por CPF com controle positivo: 58 processos, identidade confirmada em todos.
- 2026-10-16 — S2b medido sem gastar (bundle + simulador): custas reais 1º R$ 43,37 + R$ 5,98/ano (teto R$ 100,33), 2º R$ 21,68 + R$ 2,98/ano; estacionado até automatizar o pagamento.
