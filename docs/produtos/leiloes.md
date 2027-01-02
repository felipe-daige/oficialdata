---
status: em-andamento
atualizado: 2027-01-01
owner: OficialData
tags: [produtos, ficha-do-imovel, leiloes, sao-paulo, itbi]
---

# Leilões de imóveis na capital paulista

A Ficha do Imóvel consulta o mapa por [GET /v1/leiloes/sao-paulo](../plataforma/api/relatorios.md#leilões-de-são-paulo). A leitura usa a última publicação de cada fonte e retira as praças vencidas no instante do pedido. A fonte continua no resumo com total zero quando todos os seus anúncios venceram.

## Carga e recuperação

- `php artisan leiloes:sync` percorre Mega Leilões, Zuk, Biasi, Frazão, Globo, Grupo Lance, WebLeilões, Leilões Judiciais e D1 Lance. Para repetir apenas uma, use `php artisan leiloes:sync mega` `zuk`, `biasi`, `frazao`, `globo`, `grupolance`, `web`, `judiciais` ou `dlance` no lugar de `mega`. O comando retorna falha se alguma fonte falhar e tenta as demais.
- `LEILOES_ATIVO` controla a agenda e começa desligado. Com a agenda ativa, a Mega está marcada para 05:45, a Zuk para 05:55, a Biasi para 06:05, a Frazão para 06:15, a Globo para 06:25, o Grupo Lance para 06:30, a WebLeilões para 06:33, a Leilões Judiciais para 06:38 e a D1 para 06:35 de São Paulo (08:45 a 09:35 UTC). As coletas usam uma trava comum. Os horários ficam em `AgendaCargas`.
- O navegador respeita as restrições de cada fonte. HTTP 403 ou 429 encerra a coleta da fonte. A Zuk respondeu 429 com um segundo entre páginas e aceitou seis (cerca de 13 minutos por carga). As páginas de bairro só são abertas na zona que encheu a listagem. Página com erro entra na contagem de falhas. Anúncio encerrado, suspenso, de teste ou de outro município fica fora do mapa.
- Mais de 20% de erros, menos anúncios distintos que o mínimo da fonte ou queda superior a `leiloes.queda_maxima` preservam a publicação anterior. Consulte `erro` em `rfb.lista_publica_carga` para a tentativa e `data.fontes` para a idade do que está disponível.
- Cada carga aprovada cria uma tabela no [banco rfb](../plataforma/schema.md). A troca da view e a conclusão do registro de carga acontecem juntas. A versão representa o instante UTC da publicação.

## Posição e referência

O GeoSampa recebe o SQL municipal separado em setor, quadra e lote. Quando o lote da unidade falta, a busca confere rua e número na quadra e, em último caso, marca o centro da quadra. Sem SQL, aceita a porta apenas se todos os resultados estiverem na mesma quadra. Se a porta não existe na camada, usa a vizinha mais próxima da mesma rua (até 60 números) como ponto aproximado, desde que a rua caia em um só setor. O ponto representa o centro da caixa dos polígonos. Uma falha deixa a posição vazia para nova tentativa na próxima carga. A posição conhecida vale enquanto o endereço e o contribuinte do anúncio coincidirem.

O cálculo exige apartamento com área total ou privativa e descarta parte ideal, nua-propriedade, usufruto e venda de direitos. O [ITBI de São Paulo](quanto-vale.md) usa área construída, incluindo áreas comuns. Sem CEP, a rua normalizada e o número precisam apontar para um único CEP na base de vendas.

1. Prédio segue a regra do Quanto vale, com o CEP, número e área total. Sem três vendas em 12 meses, usa 24 meses, com faixa mais larga.
2. Rua usa o mesmo CEP, vendas dos últimos 12 meses com área entre 85% e 115% da anunciada e pelo menos cinco vendas. A mediana dos preços por m² determina o valor central e os fatores de `leiloes.rua.faixa` determinam a faixa.
3. Prédio com área estimada atende o anúncio sem área total, ou que repete a privativa no lugar dela, de 30 a 120 m². Entre as vendas do prédio em 24 meses com área construída de 1,25 a 2,1 vezes a privativa, acha o tamanho mais perto de 1,6 vez e compara só com ele. Exige três vendas. O valor é a mediana do que foi pago.

Onde faltam vendas do prédio em 12 meses, o prédio em 24 meses erra 12% no caso mediano e mais de 40% em 11% dos casos. A rua erra 18% e 18%. Por isso o prédio em 24 meses vem antes da rua.

Medição de 02/01/2027: cada venda recente foi estimada só com vendas feitas pelo menos 30 dias antes, com a privativa simulada pela proporção vista em 80 leilões que trazem as duas áreas. O erro mediano ficou em 11%, contra 10% do nível prédio, e cerca de 10% dos casos erram mais de 40% nos dois. Abaixo de 30 m² e acima de 120 m² o erro cresce. Vendas da vizinhança (mesmo começo de CEP) erraram 19% no caso mediano e mais de 40% em 22% dos casos: não são usadas.

A referência é calculada durante a carga e pode faltar. O nível rua admite outros prédios. A área exibida prioriza privativa, depois total e terreno. Os dados publicados se limitam a fatos do imóvel, condições de venda, link canônico e endereço das fotos do próprio anúncio. A imagem não é copiada: quem exibe carrega do leiloeiro. A coleta descarta HTML, narrativas, pessoas, contatos e processos.

## Validação

- [x] Implementar carga, posição, referência, API e cenários de teste com HTTP simulado e schema PostgreSQL isolado.
- [x] Ler as duas fontes de verdade sem gravar na base: Mega 119 de 119 e Zuk 108 de 112 (as quatro restantes são venda direta, sem data). Posição em 214 de 227. Referência pelo ITBI em 32 apartamentos.
- [ ] Primeira carga em produção, conferência do mapa na Ficha e só então `LEILOES_ATIVO=true`.
- [ ] Revisar a referência do prédio quando as vendas de mesma área divergem muito: a mediana por m² pode ficar acima das vendas recentes.

## Log

- 02/01/2027 — Prédio em 24 meses antes da rua, e período das vendas na API (`meses`). Corrige a leitura do item abaixo: a maioria dos anúncios traz a área total; faltavam vendas em 12 meses ou a total repetia a privativa.
- 02/01/2027 — Preço para o apartamento que só traz a área privativa, pelo tamanho compatível no próprio prédio.
- 02/01/2027 — Fotos dos anúncios mais antigos da D1, que ficam em outra pasta, e vaga em prédio com "Casa" no nome lida como vaga.
- 02/01/2027 — Leilões Judiciais, com os leilões unificados do TRT da 2ª Região. O robots fecha as páginas seguintes das listas, então a leitura usa a primeira página de cada tipo e a de cada leilão já achado. Pode faltar lote que só aparece na segunda página. Venda direta fica fora, e o nome das partes não é guardado.
- 02/01/2027 — O motivo de cada anúncio não lido vai para o log da aplicação, com a fonte e o endereço da página. Antes só havia a contagem.
- 02/01/2027 — Grupo Lance e WebLeilões. A WebLeilões monta a página com um JSON público, sem login, e é ele que se lê. Os nomes das partes do processo vêm nesse JSON e não são guardados.
- 02/01/2027 — Globo Leilões e D1 Lance. A Globo é leiloeira da Caixa e traz os lotes dos editais dela na capital, com avaliação; HIS e HMP no complemento viram `limite_renda`. As datas dela são publicadas em UTC e valem até o fim de cada praça. A D1 respeita 20 segundos entre páginas; venda direta e veículos ficam de fora.
- 02/01/2027 — Frazão Leilões como quarta fonte, pelo mapa do site: a lista de lotes de cada leilão é fechada para robôs e não é usada. Alerta `limite_renda` para habitação popular (HIS e HMP), só quando o texto enquadra o próprio imóvel.
- 02/01/2027 — Biasi Leilões como terceira fonte. Parte da página inicial, segue cada leilão aberto com todas as páginas e lê os lotes cujo endereço termina em São Paulo/SP (36 na conferência). Praça sem valor anunciado não entra.
- 02/01/2027 — Endereço das fotos do anúncio na API, por decisão de Felipe, para os cards da Ficha. As fotos são do leiloeiro: a Ficha mostra o crédito e o link.
- 01/01/2027 — Carga por fonte, localização pelo GeoSampa e referência pelo ITBI na API privada da Ficha. Conferência com anúncios reais: alertas de direitos do fiduciante ou do promissário, metade ideal e nua-propriedade descritos fora do título, modalidade da Zuk pelo vendedor e área construída.
