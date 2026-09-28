<?php

namespace App\Support\Egresso;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\PendingRequest;

/**
 * Uma saída resolvida para um ponto. A montagem da URL e dos sufixos da senha do IPRoyal mora
 * AQUI e só aqui: país, sessão e validade são SUFIXOS DA SENHA (`<senha>_country-br_session-…`);
 * mandados como querystring não dão erro, dão saída noutro país.
 */
final class Saida
{
    public const DIRETO = 'direto';

    public const TIPOS = ['residencial', 'mobile', 'isp', 'oracle'];

    /** Saída → chave de config. Constante em código de propósito: não depende de config:cache. */
    private const CONFIG = [
        'residencial' => 'rpa.proxy_residencial',
        'mobile' => 'rpa.proxy_mobile',
        'isp' => 'rpa.proxy_isp',
        'oracle' => 'rpa.proxy',
    ];

    /** Só estas levam país/sessão/validade na senha. */
    private const COM_SUFIXO = ['residencial', 'mobile'];

    private function __construct(
        public readonly string $ponto,
        public readonly string $tipo,
        private readonly bool $recusada = false,
        private readonly string $sessao = '',
        private readonly bool $cru = false,
    ) {}

    public static function direta(string $ponto): self
    {
        return new self($ponto, self::DIRETO);
    }

    public static function recusada(string $ponto): self
    {
        return new self($ponto, self::DIRETO, recusada: true);
    }

    public static function por(string $ponto, string $tipo, string $sessao = '', bool $cru = false): self
    {
        return new self($ponto, $tipo, false, trim($sessao), $cru);
    }

    /** Dá para sair por aqui agora? `exigeAtivo=false` olha só host/porta. */
    public static function disponivel(string $tipo, bool $exigeAtivo = true): bool
    {
        $c = self::config($tipo);

        return ($exigeAtivo ? (bool) ($c['ativo'] ?? false) : true)
            && trim((string) ($c['host'] ?? '')) !== ''
            && (int) ($c['porta'] ?? 0) > 0;
    }

    /** Só a flag `ativo` — a mesma pergunta que os `pronta()` faziam. */
    public static function ativa(string $tipo): bool
    {
        return (bool) (self::config($tipo)['ativo'] ?? false);
    }

    public function recusa(): bool
    {
        return $this->recusada;
    }

    public function url(): ?string
    {
        if ($this->tipo === self::DIRETO) {
            return null;
        }

        $c = self::config($this->tipo);
        $usuario = rawurlencode((string) ($c['usuario'] ?? ''));
        $credencial = $usuario !== '' ? $usuario.':'.rawurlencode($this->senha()).'@' : '';

        return sprintf('%s://%s%s:%d', $c['tipo'] ?? 'http', $credencial, (string) $c['host'], (int) $c['porta']);
    }

    /**
     * Campos separados, para quem resolve captcha pelo MESMO endereço (CapSolver/2Captcha).
     * Ponto "cru" devolve o config inteiro, como os consumidores faziam antes (esquisitice congelada).
     *
     * @return array<string, mixed>|null
     */
    public function campos(): ?array
    {
        if ($this->tipo === self::DIRETO) {
            return null;
        }

        $c = self::config($this->tipo);

        if ($this->cru) {
            return $c;
        }

        return [
            'tipo' => (string) ($c['tipo'] ?? 'http'),
            'host' => (string) $c['host'],
            'porta' => (int) $c['porta'],
            'usuario' => (string) ($c['usuario'] ?? ''),
            'senha' => $this->senha(),
        ];
    }

    /** Proxy, quando houver. Direto devolve o cliente intocado. (Bytes: `ContadorBytes`, global.) */
    public function aplicar(PendingRequest $http): PendingRequest
    {
        // Recusada: nenhuma requisição sai — falha de CONEXÃO antes do envio, que todo provider já
        // trata como "sem resposta" (retry, sem cobrar), em vez de escapar direto do datacenter.
        if ($this->recusada) {
            $ponto = $this->ponto;

            return $http->withMiddleware(static fn () => static function ($request) use ($ponto) {
                throw new ConnectException("Egresso recusado para `{$ponto}` (sem saída permitida).", $request);
            });
        }

        return ($url = $this->url()) === null ? $http : $http->withOptions(['proxy' => $url]);
    }

    /**
     * Qual saída uma URL de proxy representa — pelo host E pelo usuário, porque residencial e
     * mobile dividem `geo.iproyal.com:12321` e só a credencial os separa.
     */
    public static function tipoDaUrl(string $proxy): string
    {
        $host = (string) parse_url($proxy, PHP_URL_HOST);
        $usuario = rawurldecode((string) parse_url($proxy, PHP_URL_USER));

        foreach (self::TIPOS as $tipo) {
            $c = self::config($tipo);
            if ($host !== '' && $host === (string) ($c['host'] ?? '') && $usuario === (string) ($c['usuario'] ?? '')) {
                return $tipo;
            }
        }

        return 'desconhecida';
    }

    private function senha(): string
    {
        $c = self::config($this->tipo);
        $senha = (string) ($c['senha'] ?? '');

        if (! in_array($this->tipo, self::COM_SUFIXO, true)) {
            return $senha;
        }

        foreach ([$c['pais'] ?? '', $this->sessao !== '' ? 'session-'.$this->sessao : '', $c['sessao_ttl'] ?? ''] as $sufixo) {
            if (($sufixo = trim((string) $sufixo)) !== '') {
                $senha .= '_'.$sufixo;
            }
        }

        return $senha;
    }

    /** @return array<string, mixed> */
    private static function config(string $tipo): array
    {
        return isset(self::CONFIG[$tipo]) ? (array) config(self::CONFIG[$tipo], []) : [];
    }
}
