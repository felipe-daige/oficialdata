---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, tjpb]
---

# TJPB — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

A fonte própria consta no registro da aplicação, na API estadual e na varredura de pessoa jurídica.

| Fonte / implementação | Provider | Tipo | Graus | Número / documento |
|---|---|---|---|---|
| [tjpb_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjpbPjePrimeiroGrauFonte.php) (16/11/2026) | `pje_legado` (`via_navegador`, desafio Cloudflare) | Processos / descoberta | 1º | sim / CNPJ |

## Consulta do PJe de 1º grau

O [provider](../../../app/Services/Consultas/Providers/PjeLegadoPortaisProvider.php) usa
`tjpb-pje/primeiro-grau`, com `documento` para CNPJ ou `processo` para o número CNJ.
A busca por documento recebe até 30 processos. O corte do tribunal continua a produzir
`relacao_truncada` e `periodos_pendentes`. A consulta completa tenta enriquecer até uma
ficha mantendo sua paginação. Se a ficha falhar, a relação continua válida e informa
`movimentacoes_nao_servidas` e `fichas_truncadas`. Com `somente_relacao`, nenhuma ficha é aberta.

Em 20/12/2026 a [ponte](../../../docker/rpa/ferramentas/pje-transporte-atendente.mjs)
passou a aguardar na mesma aba o formulário da consulta que o TJPB já abre ao liberar
a entrada. Ela confere a resposta principal HTTP 200, o endereço de 1º grau, `fPP`, o botão,
`A4J` e `executarPesquisa`. Respostas de recursos e frames filhos ficam de fora.
O HTML original segue para o Laravel conferir os campos e o estado da consulta.
A falta de formulário, recusa ou estouro de tempo dá `retry`. Só vale vazio com
confirmação da pesquisa pelo PJe.

| Limite exclusivo do TJPB | Comportamento |
|---|---|
| Uma pesquisa a cada 90 s | Espera de ritmo de até 120 s dentro do prazo total de 450 s, contado desde a entrada no provider. |
| Até 115 s por etapa | O Laravel respeita o menor entre o saldo de tempo e 115 s. A primeira navegação tem até 60 s. Após a liberação, a leitura do formulário aberto tem até 75 s, sem nova navegação. |
| Uma tarefa paga por sessão | A tentativa conta mesmo se o fornecedor não devolver o token. O custo registrado de um token confirmado é R$ 0,04, `billable: false`. Sem tempo para a tarefa ou para conservar a aba, a ponte recusa iniciar a despesa. |
| Uma tentativa de pesquisa por número e de ficha | A ponte conserva a sessão e a paginação. Uma falha não reabre a ficha do zero. |

Com os limites medidos em 20/12, a tarefa reserva até 245 s, abaixo dos 300 s de
inatividade da aba. O prazo da consulta e os 5 s de fechamento cabem nos 600 s do
job iniciado para essa fonte. O tempo restante do job também depende das outras fontes
que ele já tiver processado. As buscas das outras UFs preservam seus limites.

## Pesquisa nacional pelo PDPJ

A [composição](../../../app/Services/Monitoramento/ComposicaoVarreduraJudicial.php) da busca
por CNPJ e o orçamento de `documento:processos` da Ficha seguem a [mesma regra](../../../app/Services/Consultas/Pdpj/ReservaTjpb.php).
Quando `tjpb_pje_primeiro_grau` está degradada e `pdpj_processos_tjpb` está operacional,
com sonda recente aprovada, a consulta combinada substitui a dupla PJe de 1º grau e
PDPJ de 2º grau. As duas fontes candidatas precisam estar liberadas para a conta e o
documento e presentes na composição. A exclusão da combinada ou uma sonda que retorne
503 impede essa troca. Com o PJe recuperado, volta a composição habitual. A busca por
CPF já usava a combinada. O preço fechado da Ficha permanece igual.

A consulta ao PDPJ usa o código de tribunal `815`. Cada CNJ aparece uma vez, com os
graus 1 e 2 que as tramitações do próprio TJPB confirmam. A primeira página contém
até 100 registros. A resposta informa origem, corte e total declarado pelo tribunal.
Uma contagem incompatível ou uma página inteira sem grau reconhecido pede nova tentativa.
Uma resposta parcial com processos confirmados conserva os achados e sinaliza o limite.
A reserva exclusiva de primeiro grau em pedidos anteriores também confere as tramitações.
Ela mantém a chave vendida e indica o PDPJ como origem no resultado.

## Atualização pontual da ponte

O [religador](../../../scripts/rpa/rpa-religador.sh) chama
[o instalador](../../../docker/rpa/ferramentas/pje-transporte.sh) quando o processo
está ausente. Ele copia a versão da árvore publicada, inclusive após uma recriação
autorizada. Para esta correção não é necessário construir imagem nem reiniciar o contêiner.

1. Conferir que o processo é único, com argumentos exatos
   `node /app/ferramentas/pje-transporte-atendente.mjs --executar`, e que o diretório
   `/dados/app/private/rpa/pje-transporte/pedidos` está vazio. Exigir batimento recente em
   `/dados/app/private/rpa/pje-transporte/status.json` com `sessoes` e `emAtendimento`
   zerados. Essa ponte também serve TRF3 e TJRN.
2. Para evitar corrida com o religador durante a troca, usar apenas a pausa temporária
   `/var/lib/rpa-religador/pausa-pje_transporte` com expiração em epoch, respeitando
   eventual pausa já existente. Guardar cópia e hash do MJS atual e validar o arquivo novo
   com `node --check`. O instalador também copiaria `src/navegador-honesto.js`, cujo hash
   divergia no contêiner em 20/12. Preservar esse módulo compartilhado na troca pontual.
3. Revalidar a ociosidade e o PID. Enviar SIGTERM apenas ao processo Node da ponte e
   aguardar a saída. Instalar somente o MJS publicado no mesmo caminho. Iniciar como
   `www-data` com os argumentos acima e anexar a saída a `/tmp/pje-transporte.log`.
4. Conferir hash e PID único, dois batimentos crescentes (intervalo de 10 s, validade de
   60 s no Laravel) e a fila. Restaurar a pausa anterior. Fazer a prova autorizada por
   CNPJ com `somente_relacao` e registrar a contagem, o custo e o estado no ledger.
