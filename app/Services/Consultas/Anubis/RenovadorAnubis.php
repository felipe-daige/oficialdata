<?php

namespace App\Services\Consultas\Anubis;

use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use App\Support\Egresso\Egresso;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Obtém o passaporte do Anubis de um portal `pje-consulta-api`: desafio → prova → `pass-challenge`
 * → confere que a origem aceita o cookie → guarda. Medido no TRT23 em 2026-10-16.
 *
 * 🔴 O desafio grava IP e UA (`metadata.X-Real-IP`/`User-Agent`) e o JWT carrega a `restriction`:
 * a renovação sai pelo MESMO ponto de egresso e com o MESMO UA do provider, senão o cookie nasce
 * inútil. Por isso a prova final (passo 4) existe — só grava o que a origem aceitou.
 *
 * Contrato: docs/provedores/trt23/pje-consulta-anubis.md
 */
class RenovadorAnubis
{
    /** Número inexistente: só precisa atravessar a borda — atrás do Anubis a API responde JSON/204. */
    public const NUMERO_SONDA = '00000000000000000000';

    private const COOKIE_AUTH = 'techaro.lol-anubis-auth';

    public function __construct(
        private readonly SolverAnubis $solver,
        private readonly PassaporteAnubis $passaporte,
    ) {}

    public function renovar(string $portal): ?SolucaoAnubis
    {
        $base = rtrim((string) config("consultas.providers.pje_consulta_api.portais.{$portal}.url", ''), '/');

        if ($base === '') {
            throw new AnubisFalhou("Portal {$portal} sem URL configurada.");
        }

        $sonda = $base.'/pje-consulta-api/api/processos/dadosbasicos/'.self::NUMERO_SONDA;

        try {
            // 1. A origem pede prova?
            $primeira = $this->cliente($portal, $base)->get($sonda);

            if (! DesafioAnubis::ehDesafio($primeira->body())) {
                return null;
            }

            $desafio = DesafioAnubis::doHtml($primeira->body())
                ?? throw new AnubisFalhou('A página do Anubis veio sem desafio legível.');

            // 2. Prova de trabalho (minutos de CPU).
            $inicio = microtime(true);
            $solucao = $this->solver->resolver($desafio);

            // 3. Entrega — com o cookie de verificação que o passo 1 deixou.
            $passe = $this->cliente($portal, $base, self::cookiesDe($primeira))
                ->withoutRedirecting()
                ->get($base.'/.within.website/x/cmd/anubis/api/pass-challenge', [
                    'id' => $desafio->id,
                    'response' => $solucao->hash,
                    'nonce' => (string) $solucao->nonce,
                    'redir' => $sonda,
                    'elapsedTime' => (string) (int) ((microtime(true) - $inicio) * 1000),
                ]);

            [$nome, $valor] = self::authDe($passe)
                ?? throw new AnubisFalhou("O pass-challenge não devolveu o passaporte (HTTP {$passe->status()}).");

            // 4. A origem aceita o cookie que acabou de emitir?
            $prova = $this->cliente($portal, $base, [$nome => $valor])->get($sonda);

            if (DesafioAnubis::ehDesafio($prova->body())) {
                throw new AnubisFalhou('A origem recusou o passaporte recém-emitido (IP ou UA mudou?).');
            }
        } catch (ConnectionException $e) {
            throw new AnubisFalhou("Sem conexão com o {$portal}: {$e->getMessage()}");
        }

        $this->passaporte->guardar($portal, $nome, $valor);

        return $solucao;
    }

    /** @param array<string, string> $cookies */
    private function cliente(string $portal, string $base, array $cookies = []): PendingRequest
    {
        $headers = [
            'X-Grau-Instancia' => '1',
            'User-Agent' => (string) config('consultas.providers.pje_consulta_api.user_agent'),
            // Faz parte da identidade do passaporte — ver PjeConsultaApiProvider::ACCEPT_LANGUAGE.
            'Accept-Language' => PjeConsultaApiProvider::ACCEPT_LANGUAGE,
            'Referer' => $base.'/consultaprocessual/',
        ];

        if ($cookies !== []) {
            $headers['Cookie'] = implode('; ', array_map(
                fn (string $n, string $v) => "{$n}={$v}",
                array_keys($cookies),
                array_values($cookies),
            ));
        }

        $http = Http::timeout(30)->withHeaders($headers);

        // MESMO ponto do provider no 1º grau: o desafio prende o IP de saída.
        return Egresso::para("{$portal}_pje_consulta_api_primeiro_grau", 'anubis')->aplicar($http);
    }

    /** @return array<string, string> nome → valor, de todos os `Set-Cookie` (qualquer caixa) */
    private static function cookiesDe(Response $resposta): array
    {
        $cookies = [];

        foreach ($resposta->headers() as $nome => $valores) {
            if (strtolower((string) $nome) !== 'set-cookie') {
                continue;
            }

            foreach ((array) $valores as $linha) {
                $par = explode(';', (string) $linha, 2)[0];
                [$n, $v] = array_pad(explode('=', $par, 2), 2, '');

                if (trim($n) !== '') {
                    $cookies[trim($n)] = trim($v);
                }
            }
        }

        return $cookies;
    }

    /** @return array{0: string, 1: string}|null */
    private static function authDe(Response $resposta): ?array
    {
        foreach (self::cookiesDe($resposta) as $nome => $valor) {
            if (str_starts_with($nome, self::COOKIE_AUTH) && $valor !== '') {
                return [$nome, $valor];
            }
        }

        return null;
    }
}
