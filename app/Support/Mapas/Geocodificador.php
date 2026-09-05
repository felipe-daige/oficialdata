<?php

namespace App\Support\Mapas;

use App\Services\Mapas\ConsumoMapasService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Endereço em texto → coordenada, na ordem do mais barato para o mais caro.
 *
 * 1. BrasilAPI CEP v2 — grátis, sem chave. Devolve o centro do CEP quando a base tem. Medido em
 *    2026-08-24: 6 de 7 CEPs de capitais responderam com coordenada (Rio Branco não). É o caminho
 *    da maioria e não gasta cota de ninguém.
 * 2. Google Geocoding — 10k/mês grátis. Só é chamado quando (a) o CEP não trouxe coordenada, ou
 *    (b) o endereço tem NÚMERO. O centro do CEP e o número 1578 da mesma avenida são pontos
 *    diferentes, e a diferença é justamente a casa que se quer fotografar.
 *
 * 🔴 O Geocoding RECUSA chave restrita por referrer ("API keys with referer restrictions cannot be
 * used with this API"). Por isso ele usa `mapas.chave_servidor`, restrita por IP — nunca a chave
 * web. Sem a chave de servidor configurada, o serviço degrada para o passo 1 sozinho.
 */
class Geocodificador
{
    public function __construct(private readonly ConsumoMapasService $consumo) {}

    private const BRASILAPI_CEP = 'https://brasilapi.com.br/api/cep/v2/';

    private const GOOGLE_GEOCODE = 'https://maps.googleapis.com/maps/api/geocode/json';

    /**
     * 🔴 `Cache::remember` NÃO guarda `null`: ele testa o valor lido com `is_null` e, achando nulo,
     * roda o callback de novo. Sem uma sentinela, um endereço que a origem não resolve era
     * reconsultado a CADA abertura do nó — medido em 2026-08-25: 3 chamadas para o mesmo endereço
     * irresolúvel. Isso queima cota do Google para sempre, no endereço em que ela nunca vai dar
     * resultado. A ausência é um fato tão cacheável quanto a coordenada.
     */
    private const SEM_RESULTADO = ['_miss' => true];

    /** TTL do negativo: bem menor que o do acerto, porque base de endereço melhora com o tempo. */
    private const DIAS_NEGATIVO = 7;

    /**
     * @param  array<string,mixed>  $endereco  logradouro, numero, bairro, municipio, uf, cep
     */
    public function resolver(array $endereco, bool $somenteCache = false): ?Coordenada
    {
        $cep = preg_replace('/\D/', '', (string) ($endereco['cep'] ?? '')) ?: null;
        $temNumero = trim((string) ($endereco['numero'] ?? '')) !== '';

        // Com número na mão, o CEP só seria um desvio: ele nunca chega à casa certa. Vai direto
        // ao Geocoding e cai no CEP se ele não responder.
        if ($temNumero) {
            return $this->porGoogle($endereco, $somenteCache) ?? $this->porCep($cep, $somenteCache);
        }

        return $this->porCep($cep, $somenteCache) ?? $this->porGoogle($endereco, $somenteCache);
    }

    private function porCep(?string $cep, bool $somenteCache): ?Coordenada
    {
        if ($cep === null || strlen($cep) !== 8) {
            return null;
        }

        $chaveCache = 'mapas:cep:'.$cep;

        $guardado = Cache::get($chaveCache);

        if (is_array($guardado)) {
            return $this->doCache($guardado, Coordenada::PRECISAO_APROXIMADA, 'brasilapi');
        }

        if ($somenteCache) {
            return null;
        }

        $dados = $this->lembrar($chaveCache, function () use ($cep): array {
            try {
                $resposta = Http::timeout(8)->get(self::BRASILAPI_CEP.$cep);
            } catch (\Throwable $e) {
                Log::info('mapas.cep.falha', ['cep' => $cep, 'erro' => $e->getMessage()]);

                // Falha de REDE não é ausência de dado: cachear a indisponibilidade do
                // BrasilAPI por 180 dias apagaria a coordenada de um CEP que existe.
                return self::SEM_RESULTADO;
            }

            if (! $resposta->successful()) {
                return self::SEM_RESULTADO;
            }

            $coordenadas = $resposta->json('location.coordinates');

            // A BrasilAPI devolve o objeto `location` mesmo quando não tem o ponto: vem
            // `{"type":"Point","coordinates":{}}`. Tratar "chave presente" como "tem
            // coordenada" põe o mapa em (0,0), no golfo da Guiné.
            if (! is_array($coordenadas) || ! isset($coordenadas['latitude'], $coordenadas['longitude'])) {
                return self::SEM_RESULTADO;
            }

            return [
                'lat' => (float) $coordenadas['latitude'],
                'lng' => (float) $coordenadas['longitude'],
            ];
        });

        return $this->doCache($dados, Coordenada::PRECISAO_APROXIMADA, 'brasilapi');
    }

    /** @param array<string,mixed> $endereco */
    private function porGoogle(array $endereco, bool $somenteCache): ?Coordenada
    {
        $chave = (string) config('mapas.chave_servidor');

        if ($chave === '') {
            return null;
        }

        $consulta = $this->linhaDeBusca($endereco);

        if ($consulta === null) {
            return null;
        }

        $chaveCache = 'mapas:geocode:'.sha1($consulta);

        $guardado = Cache::get($chaveCache);

        if (is_array($guardado)) {
            return $this->doCache($guardado, null, 'google');
        }

        if ($somenteCache) {
            return null;
        }

        $dados = $this->lembrar($chaveCache, function () use ($consulta, $chave): array {
            // Contabiliza ANTES de saber o resultado: o Google cobra a chamada, não o
            // acerto. Registrar só no sucesso esconderia exatamente o gasto que dói —
            // consultar um endereço que não existe custa igual.
            $this->consumo->registrar(ConsumoMapasService::GEOCODE);

            try {
                $resposta = Http::timeout(10)->get(self::GOOGLE_GEOCODE, [
                    'address' => $consulta,
                    // Sem isto o Google resolve "Rua São João, 100" em Portugal com a mesma
                    // convicção com que resolve no Brasil.
                    'components' => 'country:BR',
                    'language' => 'pt-BR',
                    'key' => $chave,
                ]);
            } catch (\Throwable $e) {
                Log::info('mapas.geocode.falha', ['erro' => $e->getMessage()]);

                return self::SEM_RESULTADO;
            }

            $status = $resposta->json('status');

            if ($status !== 'OK') {
                // ZERO_RESULTS é resposta legítima (endereço que não existe na base) e não
                // merece log. O resto é configuração errada e precisa aparecer.
                if ($status !== 'ZERO_RESULTS') {
                    Log::warning('mapas.geocode.recusado', [
                        'status' => $status,
                        'mensagem' => $resposta->json('error_message'),
                    ]);
                }

                return self::SEM_RESULTADO;
            }

            $primeiro = $resposta->json('results.0');

            if (! is_array($primeiro)) {
                return self::SEM_RESULTADO;
            }

            return [
                'lat' => (float) data_get($primeiro, 'geometry.location.lat'),
                'lng' => (float) data_get($primeiro, 'geometry.location.lng'),
                'tipo' => (string) data_get($primeiro, 'geometry.location_type', ''),
            ];
        });

        return $this->doCache($dados, null, 'google');
    }

    /**
     * Reconstrói a coordenada a partir do que o cache guardou — ou devolve `null` quando o que
     * está lá é a sentinela do negativo. `$precisao` nula significa "derive do `tipo` do Google".
     *
     * @param  array<string,mixed>  $guardado
     */
    private function doCache(array $guardado, ?string $precisao, string $origem): ?Coordenada
    {
        if (! isset($guardado['lat'], $guardado['lng'])) {
            return null;
        }

        return new Coordenada(
            (float) $guardado['lat'],
            (float) $guardado['lng'],
            $precisao ?? $this->precisaoGoogle((string) ($guardado['tipo'] ?? '')),
            $origem,
        );
    }

    /**
     * `location_type` do Google, traduzido para o que a decisão de mostrar fachada precisa saber.
     * ROOFTOP é o número exato; RANGE_INTERPOLATED é interpolado entre dois números da mesma rua
     * (a rua está certa, o portão pode estar alguns metros ao lado — bom o bastante). Os outros
     * dois, GEOMETRIC_CENTER e APPROXIMATE, são centro de logradouro ou de região.
     */
    private function precisaoGoogle(string $tipo): string
    {
        return match ($tipo) {
            'ROOFTOP' => Coordenada::PRECISAO_ROTULO,
            'RANGE_INTERPOLATED' => Coordenada::PRECISAO_RUA,
            default => Coordenada::PRECISAO_APROXIMADA,
        };
    }

    /**
     * Guarda acerto e negativo com janelas diferentes.
     *
     * O acerto quase não envelhece — a coordenada de um endereço é a mesma daqui a meio ano. O
     * negativo envelhece: base de endereço melhora, e um imóvel novo que hoje não resolve pode
     * resolver no mês que vem. Guardar os dois pelo mesmo prazo escolhe entre reconsultar à toa e
     * congelar uma ausência que já deixou de ser verdade.
     *
     * @param  \Closure(): array<string,mixed>  $callback
     * @return array<string,mixed>
     */
    private function lembrar(string $chave, \Closure $callback): array
    {
        $valor = $callback();

        Cache::put(
            $chave,
            $valor,
            $valor === self::SEM_RESULTADO ? now()->addDays(self::DIAS_NEGATIVO) : now()->addDays(180),
        );

        return $valor;
    }

    /** @param array<string,mixed> $endereco */
    private function linhaDeBusca(array $endereco): ?string
    {
        $logradouro = trim(implode(' ', array_filter([
            $endereco['tipo_logradouro'] ?? null,
            $endereco['logradouro'] ?? null,
        ])));

        // 🔴 O CEP sai da linha quando há número, e isso não é economia de caracteres: medido em
        // 2026-08-25, "Av. Brig. Faria Lima, 3477, Itaim Bibi, São Paulo, SP" devolve ROOFTOP e a
        // MESMA linha com o CEP no fim cai para GEOMETRIC_CENTER — o Google passa a casar a região
        // postal em vez da casa, e GEOMETRIC_CENTER é justamente a precisão que barra a fachada.
        // Nos outros quatro endereços testados (SP, Campo Grande, Dourados, Rio Branco) tirar o
        // CEP não piorou nada. Sem número ele volta, porque aí é ele quem estreita a região.
        // Passá-lo como `components=postal_code` não resolve: derruba do mesmo jeito.
        $temNumero = trim((string) ($endereco['numero'] ?? '')) !== '';

        $partes = array_filter([
            $logradouro !== '' ? $logradouro : null,
            $endereco['numero'] ?? null,
            $endereco['bairro'] ?? null,
            $endereco['municipio'] ?? null,
            $endereco['uf'] ?? null,
            $temNumero ? null : (preg_replace('/\D/', '', (string) ($endereco['cep'] ?? '')) ?: null),
        ], static fn ($valor) => $valor !== null && trim((string) $valor) !== '');

        // Só município e UF acham o centro da cidade — e uma foto do centro da cidade apresentada
        // como "o endereço da empresa" é pior do que não mostrar imagem nenhuma.
        if ($logradouro === '' || count($partes) < 3) {
            return null;
        }

        return implode(', ', $partes);
    }
}
