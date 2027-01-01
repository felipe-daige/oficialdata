---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjsc]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJSC — memória de cobertura

## CPF liberado nos dois graus do eproc — 02/11/2026

`tjsc_eproc_primeiro_grau` e `tjsc_eproc_segundo_grau` passaram a atender **CPF** na varredura
judicial, cada um com positivo próprio medido no mesmo dia (7 autos no 1º grau, um deles já no
acervo; 1 auto no 2º). Nenhum grau entrou por herança.
[Provas e custo](eproc-smokes.md#2026-11-02--positivo-por-cpf-nos-dois-graus). Teto de 1.000
registros por grau continua valendo.

## Certidão cível própria · 31/12/2026

- [x] Implementar os dois graus para PF e PJ com as duas travas fechadas. [Contrato e Kit](certidoes.md).
- [ ] Conferir o protocolo, a entrega e o PDF do TJSC antes da liberação.

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `UF`, `municipio`, `email/credencial do solicitante configurados`.

Pedido em duas etapas, grau/tipo por configuração; nascimento, RG e filiação são opcionais. Processamento pendente não é positivo; conferir 620 pelo texto antes de decidir se aguarda ou falha. Prova do eproc processual não homologa certidão.

Prova revisada: Contrato registra pedido e desfecho pendente históricos; prova PF específica da emissão/entrega final por modalidade não localizada nesta revisão. Não fazer nova emissão para testar credencial.

Referências: `TjscPedidoCertidaoFonte`, [contrato de pedidos](../../verticais/advocacia/certidoes-govbr-eproc.md) e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SC**.

## Onde retomar

**Preparação PF do kit, 01/11/2026:** controles CPF autorizados de 20/09 retornaram vazio
explícito nos dois graus, com o marcador reconhecido no parser. Não há positivo CPF de
controle nesse registro; CNPJ/OAB positivos não o substituem. [Contrato](eproc.md) e
[ledger](eproc-smokes.md#2026-09-20--cpf-autorizado-pelo-usuário-resposta-vazia-nos-dois-graus).
Etapa PF não habilitada; nenhuma nova consulta ou solver nesta revisão.

**Certidão PJ — revisão 01/11/2026:** `TjscPedidoCertidaoFonte`, provider InfoSimples,
`tribunal/tjsc/pedido-certidao` → `obter-certidao`: duas etapas com credencial do solicitante
na emissão. Instância e tipo são parâmetros; nome/UF/município/email são requisitos, sem
restringir a sede do alvo a SC. Prazo histórico até cinco dias úteis; sem validade inventada.
Não selecionar automaticamente para emitir sem contexto/credencial e orçamento próprios.
Contrato técnico na classe e [InfoSimples](../infosimples/README.md), revisão no ledger.

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Certidão cível para o Kit da escritura](certidoes.md) · caminho próprio, evidências e lacunas de homologação.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjsc-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Sessão de certidões eproc no vigia compartilhado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão de certidões eproc no vigia compartilhado revisado com implementação e produção; evidências e limites no ledger do órgão.

Log 31/12/2026. Implementação local da cível em dois graus. [Medição do formulário e pendências](smokes.md#2026-12-31).
