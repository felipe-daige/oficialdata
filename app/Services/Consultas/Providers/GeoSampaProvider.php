<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Facades\Http;

/**
 * GeoSampa — infraestrutura de dados espaciais do município de São Paulo (SMUL/Prodam), servida
 * por GeoServer em `wfs.geosampa.prefeitura.sp.gov.br`, aberta e sem token.
 *
 * Gêmeo do {@see DataGeoProvider} no protocolo (WFS 2.0.0, `GetFeature`, `cql_filter`,
 * `FeatureCollection` em JSON, `billable: false`) e diferente dele na PERGUNTA: o DataGEO casa por
 * NOME e devolve indício; aqui se pergunta *o que incide sobre este imóvel*, e a resposta é
 * espacial. Por isso toda consulta são **duas** chamadas, ambas gratuitas:
 *
 *   1. `lote_cidadao` filtrado pelo SQL → a geometria do lote;
 *   2. a camada do assunto filtrada por `INTERSECTS` naquela geometria.
 *
 * 🔴 **O muro do TSPD não passa por aqui.** `iptu`, `duc`, `geosampa` e `itbi` (os portais
 * INTERATIVOS da Prodam) ficam atrás de F5 TSPD com desafio de imagem e recusam cliente HTTP; os
 * subdomínios de DADO (`wfs.`, `metadados.`, `download.`) não. Medido em 2026-09-08: `curl` simples
 * recebe `200` aqui e o desafio lá. Não trocar esta URL base pela do portal.
 *
 * 🔴 **Dado, nunca certidão.** A Prefeitura publica estas camadas como dado aberto (licença CC) e
 * ao mesmo tempo vende a certidão correspondente no balcão. A camada responde a pergunta e serve
 * para triagem; ela **não tem fé pública**. Nenhum texto que sai daqui pode se chamar certidão nem
 * "negativa" — é a regra dura que produziu o bug do `certidao_tcu` (2026-07-29).
 *
 * Três armadilhas do GeoServer que o desenho já contorna:
 *   1. **A coluna de geometria não se chama `geom`.** É `ge_poligono` nas camadas usadas aqui, e
 *      `geom` devolve `Illegal property name` DENTRO de um `200`. Por isso a coluna é declarada no
 *      mapa `CAMADAS`, não adivinhada — descobrir por `DescribeFeatureType` a cada consulta seria
 *      uma terceira chamada para saber algo que não muda.
 *   2. **O SQL mora em colunas SEPARADAS e zero-padded** (`cd_setor_fiscal`, `cd_quadra_fiscal`,
 *      `cd_lote`). Filtrar pelos 11 dígitos juntos casa ZERO.
 *   3. **`ows:ExceptionReport` chega dentro de um `200`.** Ler isso como ausência afirmaria que
 *      nada incide sobre o imóvel por causa de um erro nosso de sintaxe.
 */
class GeoSampaProvider implements ConsultaProvider
{
    use \App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;

    /**
     * Teto do WKT que cabe na URL, em bytes.
     *
     * 🔴 O filtro espacial vai na QUERY STRING e o WAF da PRODAM **rejeita POST** ("Requisicao
     * Bloqueada", medido em 2026-09-08) — então não há para onde escapar do limite de URL do
     * servidor (~8 KB). O lote mediano gasta 270 bytes e o p99 gasta 870, mas gleba e terreno
     * industrial estouram feio: o pior lote da base (SQL 133.290.0005, 211 mil m²) tem 1.483
     * vértices e **50 KB** de WKT, e a origem derruba a conexão (`cURL error 56`).
     *
     * 6.000 deixa folga para o resto da query dentro dos 8 KB usuais.
     */
    private const WKT_MAX_BYTES = 6000;

    /**
     * Tolerância do `DWITHIN`, em metros. Meio metro é "encosta", não "está perto": a geometria
     * cadastral já tem imprecisão maior que isso, e ampliar transformaria vizinho em incidência.
     */
    private const DWITHIN_METROS = 0.5;

    /** Camada do lote: é a porta de TODAS as consultas espaciais deste provider. */
    private const CAMADA_LOTE = 'geoportal:lote_cidadao';

    /**
     * Camadas atendidas, por slug. Cada slug tem uma LISTA, porque uma pergunta de due diligence
     * quase nunca cabe numa camada só: o tombamento, por exemplo, mora em quatro (o bem tombado e
     * as três áreas envoltórias, uma por órgão).
     *
     * Mapa explícito de propósito, mesmo motivo do `DataGeoProvider`: `typeNames` vindo do payload
     * seria uma porta para consultar qualquer uma das 478 camadas do município a partir de uma
     * fonte. A coluna de geometria vem junto porque VARIA por camada (armadilha 1 no docblock da
     * classe), e o `rotulo` é o que separa as linhas no resultado — sem ele, "3 incidências" não
     * diria se o imóvel é tombado ou apenas vizinho de um tombado.
     *
     * 🔴 **Uma chamada por camada.** O WFS aceitaria `typeNames=a,b`, mas o WAF da PRODAM
     * REJEITA a requisição ("Requisicao Bloqueada", medido em 2026-09-08). Não tentar de novo.
     *
     * 🔴 **`filtro` existe porque NEM TODA camada responde a `INTERSECTS`.** Medido em 2026-09-08:
     * nas duas camadas de contaminação (SIGAC e SVMA) o `INTERSECTS` devolve **0 dentro de um
     * `200`** — inclusive para um ponto tirado da própria feição — enquanto `BBOX` e
     * `DWITHIN(…, POINT)` acham normalmente. Lote, bem tombado e carta geotécnica não têm o
     * defeito. É zero por geometria da origem, indistinguível de "nada consta": o modo do filtro
     * fica DECLARADO por camada, nunca deduzido em execução.
     *
     *  - `espacial` — `INTERSECTS` com o polígono do lote. O caminho exato, onde funciona.
     *  - `sql` — casa pelos atributos `cd_setor_fiscal`/`cd_quadra_fiscal`/`cd_lote` da própria
     *    camada. É EXATO e dispensa geometria: o registro já está cadastrado contra o lote.
     *  - `sql_lote_fiscal` — idem, mas a coluna do lote se chama `cd_lote_fiscal`. ⚠️ A grafia MUDA
     *    entre camadas da mesma casa; usar a errada devolve erro do GeoServer, que chega como falha
     *    da fonte e é indistinguível de "nada consta".
     *  - `sql_concatenado` — o SQL numa coluna só, **sem o dígito** (10 caracteres). É a forma da
     *    `imovel_notificado`; mandar 11 dígitos devolve zero, e zero aqui viraria "não incide".
     *  - `dwithin` — `DWITHIN` com o polígono do lote e tolerância de meio metro. É o caminho das
     *    camadas cujo `INTERSECTS` não responde: **preciso**, não aproximado, e provado com
     *    controle positivo em cada uma delas (2026-09-08).
     *  - `bbox` — envoltória do lote contra a da feição. Último recurso: sobre-seleciona (nunca
     *    perde) e marca a linha como aproximada. 🔴 **Inaceitável em camada de feição grande** — a
     *    `area_influencia_metro` tem uma feição de **34 km × 21 km**, e a caixa dela cobre a cidade
     *    inteira; ali o `bbox` acusaria todo imóvel de São Paulo. Medido antes de usar.
     *
     * @var array<string, list<array{camada: string, geometria: string, rotulo: string, filtro?: string}>>
     */
    private const CAMADAS = [
        // 🔴 Imóvel notificado por descumprir a FUNÇÃO SOCIAL (PEUC). É a pergunta mais grave que
        // esta família responde: notificado vira IPTU progressivo e, no fim da escada,
        // desapropriação com pagamento em títulos. Cai no colo de quem compra.
        //
        // Casa por ATRIBUTO, e a coluna guarda o SQL **sem o dígito** (10 caracteres) — ver
        // `filtroPorSqlConcatenado`. Geometria é PONTO (`ge_ponto`), então o espacial seria pior:
        // ponto não intersecta polígono de lote de forma confiável.
        'geosampa/imovel-notificado' => [
            [
                'camada' => 'geoportal:imovel_notificado',
                'geometria' => 'ge_ponto',
                'rotulo' => 'Imóvel notificado — função social (PEUC)',
                'filtro' => 'sql_concatenado',
            ],
        ],
        // Termo de Compromisso Ambiental: obrigação de plantio/preservação assumida perante a SVMA,
        // que acompanha o IMÓVEL. Quem compra herda o que falta cumprir.
        //
        // 🔴 `bbox`, e o motivo é um defeito de origem MAIS FUNDO que o das irmãs. Medido em
        // 2026-09-09 no MESMO lote (186.006.3274, sob o centroide de uma TCA):
        //
        //   | consulta                                   | resultado |
        //   |---|---|
        //   | `INTERSECTS` com ponto da própria feição   | 0 |
        //   | `DWITHIN` com o POLÍGONO do lote, 0,5 m    | 0 |
        //   | `DWITHIN` com o POLÍGONO do lote, 50 m     | 0 |
        //   | `DWITHIN` com o CENTROIDE do lote, 0,5 m   | **2** |
        //   | `BBOX` da envoltória do lote               | **5** |
        //
        // Ou seja: o índice espacial desta camada não responde a POLÍGONO contra polígono — só a
        // ponto e a caixa. `dwithin` aqui devolvia "não incide" sobre lote coberto por TCA, que é
        // exatamente o falso negativo que esta família não pode cometer.
        //
        // ⚠️ `bbox` SOBRE-seleciona (traz TCA que encosta na envoltória sem tocar o lote) e nunca
        // perde — o lado seguro num passivo que acompanha o imóvel. A linha vem marcada como
        // aproximada e o texto diz "pode incidir", nunca "incide".
        'geosampa/termo-compromisso-ambiental' => [
            [
                'camada' => 'geoportal:GEOSAMPA_termo_compromisso_ambiental',
                'geometria' => 'ge_multipoligono',
                'rotulo' => 'Termo de Compromisso Ambiental (TCA)',
                'filtro' => 'bbox',
            ],
        ],
        // Vegetação significativa: restringe supressão e condiciona obra. Casa por atributo, mas a
        // coluna do lote é `cd_lote_fiscal` — ver `filtroPorSqlLoteFiscal`.
        'geosampa/vegetacao-significativa' => [
            [
                'camada' => 'geoportal:GEOSAMPA_v_cgpabi_vegetacao_significativa',
                'geometria' => 'ge_multipoligono',
                'rotulo' => 'Vegetação significativa',
                'filtro' => 'sql_lote_fiscal',
            ],
        ],
        'geosampa/melhoramento-viario' => [
            [
                'camada' => 'geoportal:geoconvias_lei_melhoramento_vigente',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Lei de melhoramento viário',
            ],
        ],
        // 🔴 A ORDEM importa: o bem tombado vem primeiro porque é a pergunta mais grave ("o imóvel
        // É tombado"), e as envoltórias depois ("o imóvel é VIZINHO de um tombado, e por isso tem
        // restrição de obra"). Confundir as duas num parecer troca uma restrição de fachada por
        // uma proibição de demolir.
        'geosampa/tombamento' => [
            [
                'camada' => 'geoportal:patrimonio_cultural_bem_tombado',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Bem tombado',
            ],
            [
                'camada' => 'geoportal:patrimonio_cultural_area_envoltoria_CONPRESP',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Área envoltória CONPRESP (municipal)',
            ],
            [
                'camada' => 'geoportal:patrimonio_cultural_area_envoltoria_CONDEPHAAT',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Área envoltória CONDEPHAAT (estadual)',
            ],
            [
                'camada' => 'geoportal:patrimonio_cultural_area_envoltoria_IPHAN',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Área envoltória IPHAN (federal)',
            ],
        ],
        // A SVMA cadastra a ÁREA (com contaminante e classificação); o SIGAC cadastra o PROCESSO
        // administrativo por lote — inclusive o de "atividade potencial", que é suspeita e não
        // contaminação confirmada. Rótulos distintos porque o parecer trata as duas diferente.
        'geosampa/areas-contaminadas' => [
            // 🔴 `dwithin`: o `INTERSECTS` desta camada devolve 0 até para um ponto tirado da
            // própria feição. `DWITHIN` acha, e com PRECISÃO — provado com controle positivo
            // (2026-09-08): área da Av. das Nações Unidas casando o lote 087.430.0000.
            [
                'camada' => 'geoportal:area_contaminada_reabilitada_svma',
                'geometria' => 'ge_multipoligono',
                'rotulo' => 'Área contaminada (SVMA)',
                'filtro' => 'dwithin',
            ],
            // 🔴 `sql`: o processo SIGAC é cadastrado CONTRA O LOTE (`cd_setor_fiscal` etc.), então
            // o casamento por atributo é o autoritativo — e ainda escapa do mesmo defeito de
            // geometria, que aqui é pior (nem `DWITHIN` com polígono funciona).
            [
                'camada' => 'geoportal:GEOSAMPA_area_contaminada_sigac',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Processo SIGAC',
                'filtro' => 'sql',
            ],
        ],
        // A carta vem PRIMEIRO por ser a caracterização do terreno — as duas seguintes são as
        // restrições, e o normalizador conta só elas.
        'geosampa/geotecnico' => [
            [
                'camada' => 'geoportal:carta_geotecnica',
                'geometria' => 'ge_multipoligono',
                'rotulo' => 'Unidade geotécnica',
            ],
            [
                'camada' => 'geoportal:solo_mole',
                'geometria' => 'ge_multipoligono',
                'rotulo' => 'Solo mole',
            ],
            // 🔴 `dwithin` pelo mesmo defeito das camadas de contaminação: o `INTERSECTS` desta
            // devolve 0 até para um ponto tirado da própria feição (medido em 2026-09-08).
            [
                'camada' => 'geoportal:area_risco_geologico',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Área de risco geológico',
                'filtro' => 'dwithin',
            ],
        ],
        // Acervo PIDE de plantas de desapropriação. A DUP/DIS vem primeiro por ser o decreto que a
        // planilha nomeia; a indireta é o apossamento sem decreto prévio.
        'geosampa/desapropriacao' => [
            [
                'camada' => 'geoportal:planta_dup_dis_pd',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Declaração de Utilidade Pública / Interesse Social',
            ],
            [
                'camada' => 'geoportal:planta_expropriatoria_pd',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Planta expropriatória',
            ],
            // 🔴 `dwithin` pelo mesmo defeito das camadas de contaminação e risco: o `INTERSECTS`
            // desta devolve 0 até para um ponto tirado da própria feição (medido em 2026-09-08).
            [
                'camada' => 'geoportal:planta_expropriatoria_indireta_pd',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Planta expropriatória indireta',
                'filtro' => 'dwithin',
            ],
        ],
        // 🔴 TODAS por `dwithin`, e nenhuma por `bbox`: a `area_influencia_metro` tem uma feição de
        // 34 km × 21 km (medido), cuja caixa cobre São Paulo inteira — `bbox` ali acusaria todo
        // imóvel da cidade. As linhas projetadas são `ge_linha`, e a caixa de uma linha diagonal é
        // pior ainda.
        'geosampa/metro-cptm' => [
            [
                'camada' => 'geoportal:area_influencia_metro',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Área de influência do Metrô',
                'filtro' => 'dwithin',
            ],
            [
                'camada' => 'geoportal:area_influencia_trem',
                'geometria' => 'ge_poligono',
                'rotulo' => 'Área de influência / faixa de domínio da CPTM',
            ],
            [
                'camada' => 'geoportal:linha_metro_projetada',
                'geometria' => 'ge_linha',
                'rotulo' => 'Linha de Metrô projetada',
                'filtro' => 'dwithin',
            ],
            [
                'camada' => 'geoportal:linha_trem_projetada',
                'geometria' => 'ge_linha',
                'rotulo' => 'Linha de trem projetada (CPTM)',
                'filtro' => 'dwithin',
            ],
        ],
    ];

    /** Metadados dos mesmos contratos usados pela consulta; DescribeFeatureType não lê imóveis. */
    public static function camadasParaCanario(): array
    {
        return ['lote' => self::CAMADA_LOTE, 'fontes' => self::CAMADAS];
    }

    public function nome(): string
    {
        return 'geosampa';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $camada = self::CAMADAS[$slug] ?? null;

        if ($camada === null) {
            return $this->falha('fatal', 0, "Camada do GeoSampa não mapeada para o slug {$slug}.");
        }

        $sql = $this->sqlEmPartes((string) ($params['sql'] ?? ''));

        if ($sql === null) {
            return $this->falha(
                'fatal',
                0,
                'A consulta ao GeoSampa precisa do SQL do imóvel com 11 dígitos.',
            );
        }

        $lote = $this->buscarLote($sql);

        if ($lote instanceof RespostaProvider) {
            return $lote;
        }

        return $this->buscarIncidencia($camada, $lote, $sql);
    }

    /**
     * SQL de São Paulo em pedaços: `setor(3) + quadra(3) + lote(4) + dígito(1)`.
     *
     * O dígito NÃO entra no filtro: `cd_digito_sql` vem `null` na base para o lote medido, e exigi-lo
     * transformaria um lote existente em "não encontrado" — que nesta fonte é justamente o desfecho
     * que não pode ser inventado.
     *
     * @return array{setor: string, quadra: string, lote: string}|null
     */
    private function sqlEmPartes(string $valor): ?array
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        if (strlen($digitos) !== 11) {
            return null;
        }

        return [
            'setor' => substr($digitos, 0, 3),
            'quadra' => substr($digitos, 3, 3),
            'lote' => substr($digitos, 6, 4),
        ];
    }

    /**
     * Passo 1 — o SQL vira geometria.
     *
     * 🔴 Zero feições aqui é `erro_participante`, **não** "nada incide": significa que o imóvel não
     * está na base (SQL de outro município, ou digitado errado), então não se consultou imóvel
     * nenhum. `erro_participante` é o único desfecho que ESTORNA — `indeterminado` está em
     * `DesfechoLoteResolver::META_ENTREGUE` e cobraria por uma não-resposta.
     *
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     * @return array<string, mixed>|RespostaProvider
     */
    private function buscarLote(array $sql): array|RespostaProvider
    {
        $filtro = sprintf(
            "cd_setor_fiscal='%s' AND cd_quadra_fiscal='%s' AND cd_lote='%s'",
            $sql['setor'],
            $sql['quadra'],
            $sql['lote'],
        );

        $resposta = $this->wfs(self::CAMADA_LOTE, $filtro, 1, 'Lote do imóvel (GeoSampa)');

        if ($resposta instanceof RespostaProvider) {
            return $resposta;
        }

        $feicoes = $resposta['features'];

        if ($feicoes === []) {
            return new RespostaProvider(
                'erro_participante',
                200,
                [],
                'O SQL '.implode('.', $sql).' não consta no cadastro de lotes do município de São '
                    .'Paulo. A base cobre apenas a capital — confira o número no carnê do IPTU ou na '
                    .'matrícula.',
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
            );
        }

        return is_array($feicoes[0]) ? $feicoes[0] : [];
    }

    /**
     * Passo 2 — o que incide sobre a geometria do lote.
     *
     * O filtro espacial usa o WKT do polígono do lote. `INTERSECTS` (e não `WITHIN`) porque
     * melhoramento viário atinge a FAIXA do lote, não o lote inteiro: exigir contenção total
     * deixaria de fora justamente o caso que interessa.
     *
     * @param  array<string, mixed>  $lote
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     */
    /**
     * @param  list<array{camada: string, geometria: string, rotulo: string}>  $camadas
     * @param  array<string, mixed>  $lote
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     */
    private function buscarIncidencia(
        array $camadas,
        array $lote,
        array $sql,
    ): RespostaProvider {
        $geometria = $lote['geometry'] ?? null;
        $wkt = $this->wkt($geometria);

        if ($wkt === null) {
            return $this->falha('retry', 200, 'O GeoSampa devolveu o lote sem geometria utilizável.');
        }

        // 🔴 Lote grande demais para a URL: cai para a ENVOLTÓRIA (bounding box) do lote.
        //
        // A degradação é segura numa direção só, e é por isso que ela é aceitável aqui: a
        // envoltória CONTÉM o lote, então tudo que atinge o lote também atinge a envoltória. Zero
        // resultado com envoltória é um "não incide" EXATO; resultado positivo é que passa a ser
        // "pode incidir", e vai marcado como aproximado para o texto não afirmar mais do que sabe.
        // O contrário (simplificar o polígono para dentro) produziria falso NEGATIVO — dizer "não
        // incide" sobre um imóvel atingido, que é o erro que não se pode cometer num parecer.
        $aproximada = false;

        if (strlen($wkt) > self::WKT_MAX_BYTES) {
            $envoltoria = $this->envoltoria($geometria);

            if ($envoltoria === null) {
                return $this->falha('retry', 200, 'O GeoSampa devolveu o lote sem geometria utilizável.');
            }

            $wkt = $envoltoria;
            $aproximada = true;
        }

        $teto = max(1, (int) config('consultas.providers.geosampa.max_feicoes', 200));
        $linhas = [];
        $total = 0;
        $detalhadas = 0;

        // 🔴 Uma camada que FALHA aborta a consulta inteira, e não vira "nada consta" naquela
        // camada. Zero por indisponibilidade é indistinguível de zero por ausência depois que os
        // resultados são somados — e num parecer de tombamento a diferença é entre "pode demolir"
        // e "ninguém verificou".
        foreach ($camadas as $definicao) {
            $modo = $definicao['filtro'] ?? 'espacial';
            $filtro = match ($modo) {
                'sql' => $this->filtroPorSql($sql),
                'sql_lote_fiscal' => $this->filtroPorSqlLoteFiscal($sql),
                'sql_concatenado' => $this->filtroPorSqlConcatenado($sql),
                'dwithin' => "DWITHIN({$definicao['geometria']}, {$wkt}, ".self::DWITHIN_METROS.', meters)',
                'bbox' => $this->filtroBbox($definicao['geometria'], $geometria),
                default => "INTERSECTS({$definicao['geometria']}, {$wkt})",
            };

            if ($filtro === null) {
                return $this->falha('retry', 200, 'O GeoSampa devolveu o lote sem geometria utilizável.');
            }

            $resposta = $this->wfs(
                $definicao['camada'],
                $filtro,
                $teto,
                $definicao['rotulo'].' (GeoSampa)',
            );

            if ($resposta instanceof RespostaProvider) {
                return $resposta;
            }

            $feicoes = $resposta['features'];
            $total += (int) ($resposta['totalFeatures'] ?? count($feicoes));
            $detalhadas += count($feicoes);

            foreach ($this->propriedades($feicoes) as $linha) {
                // `_camada` é o que permite ao normalizador dizer QUAL pergunta aquela linha
                // responde; `_aproximado` diz que ela veio por envoltória e precisa de conferência.
                // Prefixo `_` para não colidir com atributo da origem.
                $linhas[] = ['_camada' => $definicao['rotulo'], '_aproximado' => $modo === 'bbox'] + $linha;
            }
        }

        $identificacao = $this->identificacaoDoLote($lote, $sql);

        // Zero com envoltória é EXATO (a envoltória contém o lote): não marca aproximação.
        if ($linhas === [] && $total === 0) {
            return new RespostaProvider(
                'nao_encontrado',
                200,
                $identificacao + ['total_incidencias' => 0, 'incidencias' => []],
                'Nada incide sobre o lote nesta camada.',
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
            );
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $identificacao + [
                'precisao' => $aproximada ? 'aproximada' : 'exata',
                'total_incidencias' => $total,
                'incidencias_detalhadas' => $detalhadas,
                'incidencias_omitidas' => max(0, $total - $detalhadas),
                'incidencias' => $linhas,
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * O que a consulta afirma sobre o IMÓVEL, e que o resultado precisa carregar para o comprovante
     * não ser uma tabela sem sujeito.
     *
     * @param  array<string, mixed>  $lote
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     * @return array<string, mixed>
     */
    private function identificacaoDoLote(array $lote, array $sql): array
    {
        $p = is_array($lote['properties'] ?? null) ? $lote['properties'] : [];

        return [
            'sql' => implode('', $sql),
            'sql_formatado' => implode('.', $sql),
            'logradouro' => $p['nm_logradouro_completo'] ?? null,
            'numero' => $p['cd_numero_porta'] ?? null,
            'area_terreno' => $p['qt_area_terreno'] ?? null,
            'area_construida' => $p['qt_area_construida'] ?? null,
        ];
    }

    /**
     * Uma chamada WFS. Devolve o corpo decodificado, ou a `RespostaProvider` da falha.
     *
     * @return array{features: list<mixed>, totalFeatures?: mixed}|RespostaProvider
     */
    private function wfs(string $camada, string $filtro, int $teto, string $rotulo): array|RespostaProvider
    {
        $base = rtrim((string) config('consultas.providers.geosampa.base_url'), '/');
        $timeout = (int) config('consultas.providers.geosampa.timeout', 45);

        $query = [
            'service' => 'WFS',
            'version' => '2.0.0',
            'request' => 'GetFeature',
            'typeNames' => $camada,
            'outputFormat' => 'application/json',
            'count' => $teto,
            'cql_filter' => $filtro,
        ];

        try {
            $resposta = Http::timeout($timeout)
                ->withHeaders([
                    'User-Agent' => (string) config(
                        'consultas.providers.geosampa.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                    ),
                    'Accept' => 'application/json',
                ])
                ->get($base, $query);
        } catch (\Throwable $e) {
            return $this->falha('retry', 0, 'O GeoSampa não respondeu: '.$e->getMessage());
        }

        $this->coletarPagina($rotulo, 'GET', $base, $query, $resposta);

        if ($resposta->status() !== 200) {
            return $this->falha('retry', $resposta->status(), 'O GeoSampa recusou a consulta.');
        }

        $corpo = json_decode($resposta->body(), true);

        // `ows:ExceptionReport` chega como XML dentro de um `200` — cai aqui, e cai como retry.
        if (! is_array($corpo)
            || ($corpo['type'] ?? null) !== 'FeatureCollection'
            || ! is_array($corpo['features'] ?? null)
        ) {
            return $this->falha('retry', 200, 'O GeoSampa respondeu num formato não reconhecido.');
        }

        return $corpo;
    }

    /**
     * Geometria GeoJSON → WKT, que é o que o `cql_filter` entende.
     *
     * Só polígono: é a forma de lote e a das camadas de incidência. Geometria de outro tipo devolve
     * `null` e vira `retry`, nunca uma consulta espacial montada errado.
     */
    private function wkt(mixed $geometria): ?string
    {
        if (! is_array($geometria)) {
            return null;
        }

        $tipo = strtoupper((string) ($geometria['type'] ?? ''));
        $coordenadas = $geometria['coordinates'] ?? null;

        if (! is_array($coordenadas) || $coordenadas === []) {
            return null;
        }

        $poligonos = match ($tipo) {
            'POLYGON' => [$coordenadas],
            'MULTIPOLYGON' => $coordenadas,
            default => null,
        };

        if ($poligonos === null) {
            return null;
        }

        $partes = [];

        foreach ($poligonos as $poligono) {
            if (! is_array($poligono)) {
                continue;
            }

            $aneis = [];

            foreach ($poligono as $anel) {
                if (! is_array($anel) || count($anel) < 4) {
                    continue;
                }

                $pontos = [];

                foreach ($anel as $ponto) {
                    if (is_array($ponto) && count($ponto) >= 2 && is_numeric($ponto[0]) && is_numeric($ponto[1])) {
                        // 2 casas: em SIRGAS 2000 / UTM 23S a unidade é o METRO, então isto é
                        // precisão de centímetro — muito além da acurácia cadastral — e encolhe a
                        // string ~35%, o que tira vários lotes do caminho da envoltória.
                        $pontos[] = round((float) $ponto[0], 2).' '.round((float) $ponto[1], 2);
                    }
                }

                if ($pontos !== []) {
                    $aneis[] = '('.implode(', ', $pontos).')';
                }
            }

            if ($aneis !== []) {
                $partes[] = '('.implode(', ', $aneis).')';
            }
        }

        if ($partes === []) {
            return null;
        }

        return $tipo === 'POLYGON'
            ? 'POLYGON'.$partes[0]
            : 'MULTIPOLYGON('.implode(', ', $partes).')';
    }

    /**
     * Filtro por ATRIBUTO: a camada guarda o SQL do lote nas próprias colunas.
     *
     * Exato e autoritativo — o registro foi cadastrado CONTRA aquele lote, não desenhado por cima
     * dele. Onde existe, é melhor que o espacial, e de quebra escapa do defeito de geometria.
     *
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     */
    private function filtroPorSql(array $sql): string
    {
        return sprintf(
            "cd_setor_fiscal='%s' AND cd_quadra_fiscal='%s' AND cd_lote='%s'",
            $sql['setor'],
            $sql['quadra'],
            $sql['lote'],
        );
    }

    /**
     * Mesma ideia do `filtroPorSql`, com a coluna do LOTE escrita de outro jeito.
     *
     * 🔴 A `vegetacao_significativa` chama a terceira coluna de `cd_lote_fiscal`, e não `cd_lote`.
     * Reusar o filtro da irmã devolve erro do GeoServer, e o desfecho chegaria como falha da fonte —
     * indistinguível de "nada consta" para quem lê o card. Medido em 2026-09-09 com controle
     * positivo (setor 248, quadra 230, lote 0012 → 1 feição).
     *
     * ⚠️ O padding importa: a origem grava `'248'`, `'230'`, `'0012'` — zero à esquerda inclusive.
     * `sqlEmPartes` já devolve nesse formato; não "limpar" os zeros.
     *
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     */
    private function filtroPorSqlLoteFiscal(array $sql): string
    {
        return sprintf(
            "cd_setor_fiscal='%s' AND cd_quadra_fiscal='%s' AND cd_lote_fiscal='%s'",
            $sql['setor'],
            $sql['quadra'],
            $sql['lote'],
        );
    }

    /**
     * Camada que guarda o SQL numa coluna SÓ, concatenada e **sem o dígito**.
     *
     * 🔴 São 10 caracteres (setor 3 + quadra 3 + lote 4), não 11: a `imovel_notificado` grava
     * `'0010210028'`. Mandar os 11 dígitos do usuário devolve zero feições — e zero, nesta família,
     * é lido como "não incide", que aqui seria afirmar que um imóvel notificado por função social
     * está limpo. Medido em 2026-09-09 com controle positivo (1 feição).
     *
     * `implode` das partes é exatamente essa forma, e é a mesma que `identificacaoDoLote` já usa.
     *
     * @param  array{setor: string, quadra: string, lote: string}  $sql
     */
    private function filtroPorSqlConcatenado(array $sql): string
    {
        return sprintf("cd_sql_imovel_notificado='%s'", implode('', $sql));
    }

    /**
     * Filtro por ENVOLTÓRIA do lote, para camada cujo `INTERSECTS` não responde.
     *
     * Compara caixa com caixa: sobre-seleciona (traz vizinho cuja envoltória encosta na do lote) e
     * nunca perde. Sobre-selecionar é o lado seguro num passivo ambiental — a linha vem marcada e
     * traz o endereço da área para a conferência.
     */
    private function filtroBbox(string $coluna, mixed $geometria): ?string
    {
        $caixa = $this->caixa($geometria);

        if ($caixa === null) {
            return null;
        }

        [$x1, $y1, $x2, $y2] = $caixa;

        return "BBOX({$coluna}, {$x1}, {$y1}, {$x2}, {$y2})";
    }

    /**
     * `[minX, minY, maxX, maxY]` da geometria, arredondado a 2 casas (centímetro em UTM).
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function caixa(mixed $geometria): ?array
    {
        if (! is_array($geometria)) {
            return null;
        }

        $coordenadas = $geometria['coordinates'] ?? [];

        if (! is_array($coordenadas)) {
            return null;
        }

        $xs = [];
        $ys = [];

        array_walk_recursive($coordenadas, function ($valor, $indice) use (&$xs, &$ys) {
            if (! is_numeric($valor)) {
                return;
            }

            $indice % 2 === 0 ? $xs[] = (float) $valor : $ys[] = (float) $valor;
        });

        if ($xs === [] || $ys === []) {
            return null;
        }

        return [round(min($xs), 2), round(min($ys), 2), round(max($xs), 2), round(max($ys), 2)];
    }

    /**
     * Envoltória (bounding box) da geometria, como `POLYGON`. Quatro cantos: cabe em qualquer URL.
     *
     * Usada só quando o polígono real estoura {@see WKT_MAX_BYTES}. Coordenadas arredondadas a 2
     * casas — em SIRGAS 2000 / UTM 23S a unidade é o METRO, então 2 casas é precisão de centímetro,
     * muito além da acurácia cadastral, e a string encolhe ~35%.
     */
    private function envoltoria(mixed $geometria): ?string
    {
        if (! is_array($geometria)) {
            return null;
        }

        $caixa = $this->caixa($geometria);

        if ($caixa === null) {
            return null;
        }

        [$x1, $y1, $x2, $y2] = $caixa;

        return "POLYGON(({$x1} {$y1}, {$x2} {$y1}, {$x2} {$y2}, {$x1} {$y2}, {$x1} {$y1}))";
    }

    /**
     * `properties` achatado de cada feição. A geometria da INCIDÊNCIA não vai junto: ela é o
     * polígono de uma lei que pode cobrir bairros inteiros, e inchá-la no resultado não ajuda a
     * responder a pergunta, que já foi respondida pelo próprio casamento espacial.
     *
     * @param  list<mixed>  $feicoes
     * @return list<array<string, mixed>>
     */
    private function propriedades(array $feicoes): array
    {
        $linhas = [];

        foreach ($feicoes as $feicao) {
            if (is_array($feicao) && is_array($feicao['properties'] ?? null)) {
                $linhas[] = $feicao['properties'];
            }
        }

        return $linhas;
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $code,
            [],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
        );
    }
}
