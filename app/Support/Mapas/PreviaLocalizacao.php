<?php

namespace App\Support\Mapas;

use App\Services\Mapas\ConsumoMapasService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Prévia visual de um endereço: imagem de satélite do lote e foto de fachada, prontas para ir num
 * `<img src>`.
 *
 * ## Por que isto é preguiçoso
 *
 * Montar a prévia custa duas idas à rede (geocodificar + perguntar se existe panorama). O canvas
 * desenha a rede inteira de uma vez: uma investigação com vinte empresas faria quarenta chamadas
 * síncronas antes do primeiro pixel, para prévias que o usuário talvez nunca olhe. Então o grafo
 * chama `preparar()`, que só entrega o que já estiver em cache e devolve um TOKEN para o resto; a
 * tela pede `resolverPorToken()` quando de fato mostra aquele nó.
 *
 * O token existe para o cliente não escolher o endereço: ele é a chave do cache onde o servidor
 * guardou as partes que ele mesmo leu da ficha. Sem isso o endpoint viraria um geocodificador
 * aberto, pago por nós, com o texto vindo do navegador.
 *
 * ## Duas invariantes que não são detalhe de implementação
 *
 * 🔴 **A foto NUNCA aparece sem a data da captura.** Street View é foto de quando o carro passou —
 * de meses a uma década atrás. Nas capitais o metadado costuma vir de 1 a 3 anos; no interior é
 * bem mais. Uma foto sem carimbo, dentro de um dossiê de investigação, se passa por "o imóvel
 * hoje" e sustenta conclusão errada. Por isso `capturada_em` vem no mesmo array da URL, e não como
 * um extra que a view pode escolher não mostrar. Mesma decisão do commit 621c08a9.
 *
 * 🔴 **Fachada exige coordenada precisa** (`Coordenada::ehPrecisaParaFachada`). Com o centro do
 * CEP, o Street View devolve com a maior naturalidade a foto de uma rua qualquer do município,
 * e ela seria exibida ao lado do nome da empresa como se fosse o endereço dela.
 *
 * O metadado do Street View (`/streetview/metadata`) é GRÁTIS e ilimitado, e diz se existe
 * panorama e de quando ele é. Consultá-lo antes evita pedir a imagem — que é cobrada — para
 * endereço sem cobertura, e é ele quem fornece a data do carimbo.
 */
class PreviaLocalizacao
{
    private const STATIC_MAP = 'https://maps.googleapis.com/maps/api/staticmap';

    private const STREETVIEW = 'https://maps.googleapis.com/maps/api/streetview';

    private const STREETVIEW_META = 'https://maps.googleapis.com/maps/api/streetview/metadata';

    /**
     * 🔴 `Cache::remember` não guarda `null` — relê o cache, acha nulo e roda o callback de novo.
     * Sem sentinela, uma rua sem panorama era re-perguntada a cada abertura do nó. O metadado é
     * grátis, então aqui o custo é latência, não dinheiro; mas a ausência é um fato tão cacheável
     * quanto o panorama. Janela curta: rua sem cobertura hoje pode ganhar cobertura amanhã.
     */
    private const SEM_PANORAMA = ['_miss' => true];

    private const DIAS_SEM_PANORAMA = 7;

    public function __construct(
        private readonly Geocodificador $geocodificador,
        private readonly ConsumoMapasService $consumo,
    ) {}

    public function habilitada(): bool
    {
        if (! (bool) config('mapas.ativo') || (string) config('mapas.chave_web') === '') {
            return false;
        }

        // 🔴 O teto é freio de mão, não alarme: batido, a prévia para de emitir imagem e o nó volta
        // a ser texto. Um painel que só mostra o número subindo não é "gerenciar o gasto". Fica no
        // `habilitada()` para valer nos DOIS caminhos (grafo e endpoint) — checar só num deles
        // deixaria a porta lateral aberta.
        return ! $this->consumo->tetoAtingido();
    }

    /**
     * Passo do grafo: NÃO vai à rede. Devolve a prévia inteira quando as duas leituras já estão em
     * cache, e apenas o token quando alguma falta.
     *
     * @param  array<string,mixed>  $endereco  logradouro, numero, bairro, municipio, uf, cep
     * @return array{token:string, dados:array<string,mixed>|null}|null
     */
    public function preparar(array $endereco): ?array
    {
        if (! $this->habilitada()) {
            return null;
        }

        $token = $this->token($endereco);
        $dados = $this->construir($endereco, somenteCache: true);

        // ⚠️ O cache é `database`: cada `put` é uma linha escrita. Guardar o token de um endereço
        // JÁ resolvido seria uma escrita por nó a cada render do grafo, para um endereço que a
        // tela nunca vai pedir de volta — quando `dados` vem completo, o frontend não chama o
        // endpoint. Grava só quando ainda falta buscar alguma coisa.
        //
        // A janela acompanha a do resultado: se o usuário abrir o nó depois de um mês parado, o
        // pedido preguiçoso ainda encontra as partes do endereço para trabalhar.
        if ($dados === null || ($dados['fachada_ausente'] ?? null) === 'pendente') {
            Cache::put('mapas:token:'.$token, $endereco, now()->addDays(30));
        }

        return ['token' => $token, 'dados' => $dados];
    }

    /**
     * Passo preguiçoso: aqui a rede é permitida. Devolve `null` quando o token expirou — a tela
     * recarrega o grafo e recebe um novo. Sem `$fachada`, só o satélite é emitido e contado.
     *
     * @return array<string,mixed>|null
     */
    public function resolverPorToken(string $token, bool $fachada = true): ?array
    {
        if (! $this->habilitada()) {
            return null;
        }

        $endereco = Cache::get('mapas:token:'.$token);

        if (! is_array($endereco)) {
            return null;
        }

        return $this->construir($endereco, somenteCache: false, fachada: $fachada);
    }

    /**
     * A prévia de um endereço que já se tem em mãos, com a rede permitida.
     *
     * 🔴 Existe para quem NÃO vem do grafo. `preparar()`/`resolverPorToken()` são o par do canvas:
     * o token existe porque a tela pede a prévia depois, e o endereço fica no cache no meio do
     * caminho. O comprovante em PDF não tem esse ida-e-volta — ele é gerado no worker, com o
     * endereço na mão, e escrever um token só para lê-lo na linha seguinte seria uma escrita no
     * cache `database` por consulta, para nada.
     *
     * O teto de gasto e a contagem de consumo continuam onde estavam: em `habilitada()` e dentro
     * de `construir()`. Este método não é uma porta lateral para o orçamento.
     *
     * @param  array<string,mixed>  $endereco
     * @return array<string,mixed>|null
     */
    public function paraEndereco(array $endereco): ?array
    {
        if (! $this->habilitada()) {
            return null;
        }

        return $this->construir($endereco, somenteCache: false);
    }

    /**
     * @param  array<string,mixed>  $endereco
     * @return array<string,mixed>|null
     */
    private function construir(array $endereco, bool $somenteCache, bool $fachada = true): ?array
    {
        $coordenada = $this->geocodificador->resolver($endereco, $somenteCache);

        if ($coordenada === null) {
            return null;
        }

        $ponto = $coordenada->comoTexto();
        $miniatura = config('mapas.miniatura');
        $preview = config('mapas.preview');

        // Emissão contada UMA vez por prévia, não por URL. Emitimos miniatura e preview juntas,
        // mas a miniatura sempre carrega (o card renderiza) e o preview só se alguém abre o
        // painel: contar as duas inflaria o número para todo nó que ninguém abriu. Uma prévia
        // servida = pelo menos uma imagem baixada, e é isso que se pode afirmar.
        //
        // Na passagem só-cache nada é emitido para o navegador — quem desenha é o endpoint.
        if (! $somenteCache) {
            $this->consumo->registrar(ConsumoMapasService::SATELITE);
        }

        $previa = [
            'ponto' => $coordenada->toArray(),
            'satelite' => [
                'miniatura' => $this->urlSatelite($ponto, $miniatura['largura'], $miniatura['altura']),
                'preview' => $this->urlSatelite($ponto, $preview['largura'], $preview['altura']),
            ],
            'fachada' => null,
            // Por que não há fachada. A tela precisa distinguir "o Google nunca passou nessa rua"
            // de "o endereço é vago demais para arriscar" — a segunda tem conserto (completar o
            // número no cadastro), a primeira não.
            'fachada_ausente' => null,
            'mapa_url' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($ponto),
        ];

        if (! $fachada || ! (bool) config('mapas.fachada_ativa')) {
            return $previa;
        }

        if (! $coordenada->ehPrecisaParaFachada()) {
            $previa['fachada_ausente'] = 'endereco_impreciso';

            return $previa;
        }

        if (! $somenteCache) {
            $this->consumo->registrar(ConsumoMapasService::METADATA);
        }

        $meta = $this->metadadoFachada($ponto, $somenteCache);

        if ($meta === null) {
            // Numa passagem só-cache, "ainda não perguntei" e "perguntei e não tem" são estados
            // diferentes: marcar o primeiro como `sem_cobertura` congelaria na tela um "sem foto"
            // que nunca foi verificado.
            $previa['fachada_ausente'] = $somenteCache ? 'pendente' : 'sem_cobertura';

            return $previa;
        }

        // A câmera está na rua, não no lote: o panorama fica alguns metros ao lado da coordenada.
        // Usar o `pano_id` devolvido pelo metadado (em vez de repetir a coordenada) garante que a
        // imagem servida é exatamente a que foi inspecionada — inclusive a data.
        // Câmera na via, imóvel no lote: o rumo vai de uma para o outro. Quando o metadado não
        // trouxe a posição da câmera (não deveria acontecer num `status: OK`), 0° ao menos é
        // determinístico — mas aí a foto é do norte, não da fachada.
        $heading = (($meta['lat'] ?? 0.0) !== 0.0 || ($meta['lng'] ?? 0.0) !== 0.0)
            ? $this->rumo((float) $meta['lat'], (float) $meta['lng'], $coordenada->latitude, $coordenada->longitude)
            : 0.0;

        if (! $somenteCache) {
            $this->consumo->registrar(ConsumoMapasService::FACHADA);
        }

        $previa['fachada'] = [
            'miniatura' => $this->urlFachada($meta['pano_id'], $heading, $miniatura['largura'], $miniatura['altura']),
            'preview' => $this->urlFachada($meta['pano_id'], $heading, $preview['largura'], $preview['altura']),
            'capturada_em' => $meta['data'],
            'capturada_em_rotulo' => $this->rotuloData($meta['data']),
            'incorporavel' => $this->urlIncorporada($meta['pano_id'], $heading),
        ];

        return $previa;
    }

    /** @param array<string,mixed> $endereco */
    private function token(array $endereco): string
    {
        $partes = array_map(
            static fn ($valor) => mb_strtoupper(trim((string) $valor)),
            array_intersect_key($endereco, array_flip([
                'tipo_logradouro', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio', 'uf', 'cep',
            ])),
        );
        ksort($partes);

        return sha1(implode('|', $partes));
    }

    private function urlSatelite(string $ponto, int $largura, int $altura): string
    {
        return $this->assinar(self::STATIC_MAP, [
            'center' => $ponto,
            'zoom' => (int) config('mapas.zoom_satelite'),
            'size' => $largura.'x'.$altura,
            'maptype' => 'satellite',
            // O marcador é o que separa "este lote" de "esta quadra": sem ele o usuário conta
            // telhados a partir da esquina para adivinhar qual é.
            'markers' => 'color:red|'.$ponto,
            'scale' => 2,
        ]);
    }

    /**
     * 🔴 `heading` não é ajuste fino, é a diferença entre a fachada e o asfalto.
     *
     * Sem ele a Street View Static aponta a câmera na direção em que o carro seguia — devolve a
     * via à frente. Medido em 2026-08-25: um panorama da Paulista sem `heading` devolveu o
     * INTERIOR DE UM TÚNEL, entregue como se fosse o endereço da empresa. O rumo correto é o do
     * panorama para o imóvel, e é por isso que `metadadoFachada` guarda a posição da câmera.
     */
    private function urlFachada(string $panoId, float $heading, int $largura, int $altura): string
    {
        return $this->assinar(self::STREETVIEW, [
            'pano' => $panoId,
            'size' => $largura.'x'.$altura,
            'heading' => round($heading, 2),
            // 75° é o campo de visão que enquadra a fachada inteira de um lote urbano típico. O
            // padrão (90°) afasta demais e o prédio vira detalhe; abaixo de 60° corta as laterais.
            'fov' => 75,
            // Rua estreita com prédio alto: a câmera é baixa e a fachada sobe fora do quadro.
            'pitch' => 8,
            'return_error_code' => 'true',
        ]);
    }

    /**
     * Rumo em graus (0 = norte, sentido horário) de um ponto ao outro. Fórmula esférica padrão; na
     * escala de uma quadra a curvatura é irrelevante, mas o `atan2` é o mesmo trabalho.
     */
    private function rumo(float $latDe, float $lngDe, float $latPara, float $lngPara): float
    {
        $φ1 = deg2rad($latDe);
        $φ2 = deg2rad($latPara);
        $Δλ = deg2rad($lngPara - $lngDe);

        $y = sin($Δλ) * cos($φ2);
        $x = cos($φ1) * sin($φ2) - sin($φ1) * cos($φ2) * cos($Δλ);

        return fmod(rad2deg(atan2($y, $x)) + 360, 360);
    }

    /**
     * O Embed API é gratuito e ilimitado e entrega o panorama ARRASTÁVEL. Numa investigação isso
     * vale mais que a foto parada: dá para andar até o número vizinho e conferir a numeração, ou
     * girar para ver se o portão é de uma casa ou de um galpão.
     *
     * ⚠️ Embed é a única das três que NÃO aceita assinatura de URL — o Google recusa o parâmetro.
     * A trava dela é só a restrição de referrer, o que é aceitável porque não há cota a queimar.
     */
    private function urlIncorporada(string $panoId, float $heading): string
    {
        return 'https://www.google.com/maps/embed/v1/streetview?'.http_build_query([
            'key' => (string) config('mapas.chave_web'),
            'pano' => $panoId,
            // O panorama abre olhando para o imóvel, não para a via; girar a partir dali é
            // escolha do usuário.
            'heading' => round($heading, 2),
            'pitch' => 8,
            'fov' => 75,
            'language' => 'pt-BR',
        ]);
    }

    /**
     * @return array{pano_id:string, data:?string, lat:float, lng:float}|null
     */
    private function metadadoFachada(string $ponto, bool $somenteCache): ?array
    {
        $chaveCache = 'mapas:streetview:'.sha1($ponto);
        $guardado = Cache::get($chaveCache);

        if (is_array($guardado)) {
            return isset($guardado['pano_id']) ? $guardado : null;
        }

        if ($somenteCache) {
            return null;
        }

        // ⚠️ Metadata usa a chave WEB, não a de servidor — e a ordem importa.
        //
        // A chave de servidor é restrita ao Geocoding (a única API que exige uma chave sem
        // referrer); pedir Street View com ela devolve "This API key is not authorized to use this
        // service or API", e a fachada desaparecia com a mensagem errada `sem_cobertura`.
        //
        // A chave web resolve porque a restrição de referrer só é COBRADA nos endpoints de
        // imagem: o metadata responde normalmente a uma chamada de servidor sem `Referer`
        // (verificado em 2026-08-25). Fallback para a de servidor apenas se um dia a web faltar.
        $chave = (string) config('mapas.chave_web') ?: (string) config('mapas.chave_servidor');

        $meta = (function () use ($ponto, $chave): array {
            try {
                $resposta = Http::timeout(8)->get(self::STREETVIEW_META, [
                    'location' => $ponto,
                    'radius' => (int) config('mapas.raio_fachada_metros'),
                    // `outdoor` descarta panorama de dentro de loja/galeria, que o Google
                    // indexa junto e nada diz sobre a fachada do imóvel.
                    'source' => 'outdoor',
                    'key' => $chave,
                ]);
            } catch (\Throwable $e) {
                Log::info('mapas.streetview.falha', ['erro' => $e->getMessage()]);

                return self::SEM_PANORAMA;
            }

            if ($resposta->json('status') !== 'OK') {
                return self::SEM_PANORAMA;
            }

            $panoId = (string) $resposta->json('pano_id');

            if ($panoId === '') {
                return self::SEM_PANORAMA;
            }

            return [
                'pano_id' => $panoId,
                'data' => $resposta->json('date'),
                // A posição REAL da câmera, que não é a do imóvel: o carro passou na via e o
                // panorama nasce lá. É dela que sai o rumo até a fachada.
                'lat' => (float) $resposta->json('location.lat'),
                'lng' => (float) $resposta->json('location.lng'),
            ];
        })();

        Cache::put(
            $chaveCache,
            $meta,
            $meta === self::SEM_PANORAMA
                ? now()->addDays(self::DIAS_SEM_PANORAMA)
                : now()->addDays((int) config('mapas.cache_dias')),
        );

        return isset($meta['pano_id']) ? $meta : null;
    }

    /** O metadado devolve `AAAA-MM`. Vira `03/2023`, e some quando o Google não informou. */
    private function rotuloData(?string $data): ?string
    {
        if ($data === null || ! preg_match('/^(\d{4})-(\d{2})$/', $data, $partes)) {
            return null;
        }

        return $partes[2].'/'.$partes[1];
    }

    /**
     * Assina a URL com o segredo do console (Maps Static → URL signing secret).
     *
     * A chave web fica visível no HTML por construção — é o browser que baixa a imagem. A
     * assinatura é a segunda tranca: ela cobre path + query, então quem copiar a chave da página
     * consegue no máximo repetir a MESMA requisição, nunca montar outra. Sem o segredo
     * configurado a URL sai sem assinatura e continua válida (o Google só exige acima de certo
     * volume), então isto degrada em vez de quebrar.
     *
     * @param  array<string,mixed>  $parametros
     */
    private function assinar(string $base, array $parametros): string
    {
        $parametros['key'] = (string) config('mapas.chave_web');
        $url = $base.'?'.http_build_query($parametros);

        $segredo = (string) config('mapas.segredo_assinatura');

        if ($segredo === '') {
            return $url;
        }

        $partes = parse_url($url);
        $aAssinar = $partes['path'].'?'.$partes['query'];

        // O segredo vem em base64 url-safe; o HMAC é sobre os bytes crus dele, e a assinatura
        // volta para url-safe. Trocar qualquer um dos dois strtr devolve 403 do Google.
        $binario = base64_decode(strtr($segredo, '-_', '+/'), true);

        if ($binario === false) {
            Log::warning('mapas.assinatura.segredo_invalido');

            return $url;
        }

        $assinatura = strtr(base64_encode(hash_hmac('sha1', $aAssinar, $binario, true)), '+/', '-_');

        return $url.'&signature='.$assinatura;
    }
}
