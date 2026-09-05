<?php

namespace App\Services\Consultas\CnjImprobidade;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Sessão HTTP com o portal do CNJ improbidade. Sem login — o "recurso" aqui é só o jar de cookies
 * (PHPSESSID + stickiness do ALB) mais os hidden fields do form. Barata; um jar por consulta.
 */
class CnjImprobidadeSessao
{
    private $clienteFactory;

    public function __construct(?callable $clienteFactory = null)
    {
        $this->clienteFactory = $clienteFactory;
    }

    /**
     * GET da landing, guarda cookies, extrai `<input type=hidden>` do `#frmConsulta`.
     *
     * @return array{jar: CookieJar, hidden: array<string,string>}
     *
     * @throws \RuntimeException se a landing não responde `2xx`
     */
    public function abrir(): array
    {
        $jar = new CookieJar;
        $url = $this->base().'consultar_requerido.php';

        $resp = $this->cliente($jar)->get($url);

        if (! $resp->successful()) {
            throw new \RuntimeException("CNJ improbidade: landing respondeu {$resp->status()}");
        }

        $html = mb_convert_encoding($resp->body(), 'UTF-8', 'ISO-8859-1');
        $hidden = $this->extrairHiddenFields($html);

        return ['jar' => $jar, 'hidden' => $hidden];
    }

    /**
     * Cliente HTTP com jar, UA e timeout configurados.
     */
    public function cliente(CookieJar $jar): PendingRequest
    {
        if ($this->clienteFactory) {
            return ($this->clienteFactory)($jar);
        }

        $cfg = config('consultas.providers.cnj_improbidade');

        return Http::withOptions(['cookies' => $jar, 'allow_redirects' => true])
            ->timeout((int) $cfg['timeout'])
            ->withHeaders(['User-Agent' => (string) $cfg['user_agent']]);
    }

    /**
     * Remove envelope sajax `+:var res = <valor>; res;` e desescapa string JS.
     *
     * Se o conteúdo começa e termina com aspas simples, remove-as e desescapa `\'`, `\"`, `\n`.
     * Caso contrário, retorna o conteúdo como está (ex.: objeto JSON `{ 0: ... }`).
     */
    public function desembrulhar(string $corpo): string
    {
        $corpo = trim($corpo);

        if (! preg_match('/^\+:var res = (.+); res;\s*$/s', $corpo, $m)) {
            return $corpo;
        }

        $conteudo = trim($m[1]);

        // Se começa e termina com aspas simples, é uma string
        if (str_starts_with($conteudo, "'") && str_ends_with($conteudo, "'")) {
            $conteudo = substr($conteudo, 1, -1);

            $conteudo = strtr($conteudo, [
                "\\'" => "'",
                '\\"' => '"',
                '\\n' => "\n",
            ]);
        }

        return $conteudo;
    }

    /**
     * Extrai hidden fields do form `#frmConsulta`.
     *
     * @return array<string,string>
     */
    private function extrairHiddenFields(string $html): array
    {
        $doc = new \DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $xpath = new \DOMXPath($doc);
        $hidden = [];

        foreach ($xpath->query('//form[@id="frmConsulta"]//input[@type="hidden"]') as $input) {
            $nome = $input->getAttribute('name');
            if ($nome) {
                $hidden[$nome] = (string) $input->getAttribute('value');
            }
        }

        return $hidden;
    }

    /**
     * URL base do portal CNJ improbidade.
     */
    private function base(): string
    {
        return rtrim((string) config('consultas.providers.cnj_improbidade.base_url'), '/').'/';
    }
}
