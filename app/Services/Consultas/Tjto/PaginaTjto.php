<?php

namespace App\Services\Consultas\Tjto;

use Illuminate\Http\Client\Response;

/**
 * Uma página do emissor de certidões do TJTO, venha ela por HTTP direto ou pela aba logada no
 * gov.br do `tjto-atendente.mjs` (23/11/2026: `acao=cj_online` passou a exigir login). O provider lê
 * as duas do mesmo jeito; só o caminho de chegada muda.
 *
 * Pelo atendente o redirecionamento já vem SEGUIDO pelo navegador, então `Location` fica vazio e a
 * página entregue é a final. `login` marca a página de login no lugar da pedida: sessão caída.
 */
final class PaginaTjto
{
    public function __construct(
        private readonly int $http,
        private readonly string $corpo,
        private readonly string $location = '',
        public readonly bool $login = false,
    ) {}

    public static function daResposta(Response $r): self
    {
        return new self($r->status(), $r->body(), (string) $r->header('Location'));
    }

    /**
     * Resposta do atendente (`{http, url, corpo|corpo_base64}`), ou null quando ele devolveu `erro`
     * ou nada. `url` é a final, depois dos redirecionamentos: fora do eproc do grau, é login.
     *
     * @param  array<string, mixed>|null  $r
     */
    public static function doAtendente(?array $r, int $grau): ?self
    {
        if (! is_array($r) || isset($r['erro']) || ! isset($r['http'])) {
            return null;
        }

        $url = (string) ($r['url'] ?? '');
        $login = parse_url($url, PHP_URL_HOST) !== "eproc{$grau}.tjto.jus.br" || str_contains($url, 'logar_com_govbr');
        $corpo = isset($r['corpo_base64']) ? (string) base64_decode((string) $r['corpo_base64'], true) : (string) ($r['corpo'] ?? '');

        return new self((int) $r['http'], $corpo, '', $login);
    }

    public function status(): int
    {
        return $this->http;
    }

    public function successful(): bool
    {
        return $this->http >= 200 && $this->http < 300;
    }

    public function body(): string
    {
        return $this->corpo;
    }

    public function header(string $nome): string
    {
        return strcasecmp($nome, 'Location') === 0 ? $this->location : '';
    }
}
