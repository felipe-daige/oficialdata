---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [provedor, evidencias, sefaz-estaduais]
---

# Secretarias estaduais da Fazenda — seletor — provas e smokes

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

## 2026-10-15 — identidade visual estadual, sem smoke fiscal

Brasões locais das 27 UFs associados ao lugar consultado no resultado, inclusive na CND própria de MG. Originais vetoriais com procedência e SHA-256 em `resources/data/marcas-cnd.json`; revisão compartilhada em 72 testes/630 asserções e Chromium 1440/390 px, claro/escuro. Evidências privadas em `assets-privados/marcas-cnd-20261015/`. Custo de consulta fiscal/origem/solver: R$ 0; nenhuma emissão, chamada InfoSimples ou autenticação MG executada. Somente downloads públicos de identidade institucional e testes sintéticos; não constitui homologação dos conectores.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/marcas-cnd-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/marcas-cnd-20261015`.

## 2026-10-18 — seleção explícita de várias UFs, sem smoke fiscal

Grade no modal padrão com27 brasões do acervo local, busca, múltipla seleção e confirmação por UF. Conector, contrato de origem, credenciais e gates mantidos; caminho próprio de MG resolvido por alvo. Cotação confere disponibilidade/janela por estado; UF excluída permanece visível sem cobrança.14 casos novos/60 asserções e30 regressões de marcas/MG/escopo/modais, banco exclusivo `oficialdata_test_cndufs_20261018`; inclui saldo/cota, repetição e rollback da fila database na segunda UF. Chromium1440/390/320px, claro/escuro, teclado e alternância;12 cenários cobrindo multi-UF e reedição dos parâmetros por dois acessos, com Blade/JS reais e transporte interceptado. Evidências privadas em `assets-privados/cnd-ufs-integrada-20261018/`. Custo fiscal/origem/solver R$0; nenhuma emissão ou autenticação externa executada. Não homologa emissão para CNPJ fora da sede nas27 origens.

## 2026-10-18 — regressão do lote991, leitura local e apresentação por UF

Rede central reúne os estados do grupo e conserva a marca estadual; ficha consolidada reúne os blocos por alvo. Leitura da página991 no servidor confirmou AC/AL/ES em uma ficha, usando exclusivamente os resultados persistidos.24 testes PHP/151 asserções no banco exclusivo `oficialdata_test_redeufs_20261018`;4 cenários Chromium1440/390px claro/escuro com Blade/JS reais e transporte interceptado, incluindo resposta do lote correto e atualização após encerrar o primeiro lote. Evidências em `assets-privados/rede-multiuf-20261018/`; navegação lateral isolada na fixture. Custo fiscal/origem/solver R$0; nenhuma reemissão, autenticação externa ou nova homologação.

Revisão final do mesmo dia: cadastro histórico exibido uma vez; novas seleções com CND Estadual não disparam cadastro implícito (seleção explícita preservada). Painel extra do topo removido.25 testes focados/166 asserções, incluindo allowlist/atributos dos jobs sem cadastro e consolidação sem duplicar alvo avulso; duas falhas antigas de disponibilidade do catálogo reproduzidas no bootstrap sem os três métodos alterados. `queue:restart` solicitado para aplicar a regra às próximas execuções. Nenhuma chamada à origem/solver nem débito nesta revisão.

Reaproveitamento aprovado em seguida: a ficha também mostra cadastro anterior da mesma conta/documento, datado e sem nova chamada; não entra na contagem de respostas da execução atual. Atualização explícita única para todas as UFs, com falha cadastral sem impedir os resultados estaduais. Prova sintética com banco exclusivo, sem nova emissão estadual ou chamada à Receita; custo externo R$0.

## 2026-10-19 — releitura local do incidente e gate PE

Lotes1010/1027 preservam MG403/fatal;1014 PE606/fatal/billable;1018/1028 RS620/erro_participante/billable e texto genérico com mojibake. Nenhuma chamada repetida. PE configurada com MG em ufs_govbr, credencial enviada apenas como parâmetros da próxima operação autorizada; teste sintético verifica indisponibilidade sem credencial e SP preservada. Conjunto relacionado:102 testes/237 asserções. Custo novo R$0; sem emissão, cobrança ou estorno. Propostas de MG/RS na ficha; causa de RS não comprovada.

Releitura do ledger via métodos reais do model: RS1018 e1028 sem estorno (`totalEstornado=0`), líquido R$4,90 cada. Somente leitura; eventual devolução R$9,80 depende de autorização expressa e não foi realizada.
