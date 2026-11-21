<?php

namespace App\Services\Consultas\PjeLegado;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cliente da ponte de leitura do PJe por navegador honesto (`docker/rpa/ferramentas/pje-transporte-atendente.mjs`),
 * 15/11/2026. Mesmo desenho de arquivo da ponte do eproc ({@see \App\Services\Consultas\Eproc\NavegadorTransporte}):
 * pedido em `rpa/pje-transporte/pedidos/{id}.json`, resposta em `respostas/{id}.json`, batimento em
 * `status.json`. Os cookies (inclusive os do Akamai do TRF3) ficam no Chrome descartável do RPA.
 *
 * A diferença para a do eproc: aqui a ponte não preenche formulário. O Laravel monta o corpo do POST
 * (o núcleo RichFaces que já roda por HTTP nos outros PJe) e a ponte só o entrega por `fetch` de dentro
 * da aba. Allowlist de host e caminho mora no atendente.
 */
class PonteNavegadorPje
{
    private const RAIZ = 'rpa/pje-transporte';

    public function disponivel(): bool
    {
        $dados = json_decode((string) Storage::disk('local')->get(self::RAIZ.'/status.json'), true);
        $ts = strtotime((string) ($dados['ts'] ?? ''));

        return $ts !== false && abs(time() - $ts) <= 60;
    }

    /**
     * GET quando `$corpo` é nulo; POST `application/x-www-form-urlencoded` com o corpo dado.
     *
     * @return array{http: int, corpo: string}|null nulo quando a ponte está fora, recusou ou não respondeu
     */
    public function requisitar(string $sessao, string $url, ?string $corpo = null, int $espera = 75): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }

        $dados = $this->enviar(['sessao' => $sessao, 'url' => $url, 'metodo' => $corpo === null ? 'GET' : 'POST']
            + ($corpo === null ? [] : ['corpo' => $corpo]), $espera);

        // Desafio do Cloudflare na entrada (TJPB, 16/11/2026): a ponte devolve os parâmetros do
        // `turnstile.render` e segura a aba; o token se resolve AQUI (a chave do solver não sai do
        // Laravel) e volta num pedido `TOKEN`, que devolve a página já liberada.
        if (is_array($dados['desafio'] ?? null)) {
            $d = $dados['desafio'];
            // Duas tentativas: o 2Captcha recusa tarefa com "Server is overloaded" (sem cobrar) e a
            // segunda costuma passar (TJPB, 16/11/2026). A aba segura o desafio enquanto isso.
            $token = null;
            for ($tentativa = 1; $tentativa <= 2 && $token === null; $tentativa++) {
                if ($tentativa > 1) {
                    usleep(1000 * max(0, (int) config('consultas.providers.pje_legado.pausa_desafio_ms', 3000)));
                }
                $token = app(\App\Services\Captcha\TwoCaptcha::class)->resolverTurnstileDesafio(
                    (string) ($d['sitekey'] ?? ''), (string) ($d['url'] ?? $url), (string) ($d['action'] ?? ''),
                    (string) ($d['cData'] ?? ''), (string) ($d['chlPageData'] ?? ''), ((string) ($d['ua'] ?? '')) ?: null,
                );
            }
            if ($token === null) {
                return null;
            }
            self::$desafios[$sessao] = (self::$desafios[$sessao] ?? 0) + 1;
            $dados = $this->enviar(['sessao' => $sessao, 'metodo' => 'TOKEN', 'token' => $token, 'url' => $url], max($espera, 90));
        }

        return isset($dados['http'], $dados['corpo']) ? ['http' => (int) $dados['http'], 'corpo' => (string) $dados['corpo']] : null;
    }

    /** Tokens de desafio comprados por sessão, neste processo — o custo vai no `price` da consulta. @var array<string, int> */
    private static array $desafios = [];

    /** Quantos desafios do Cloudflare a sessão resolveu (e zera a conta dela). */
    public function desafiosResolvidos(string $sessao): int
    {
        $n = self::$desafios[$sessao] ?? 0;
        unset(self::$desafios[$sessao]);

        return $n;
    }

    public function fechar(string $sessao): void
    {
        if ($this->disponivel()) {
            $this->enviar(['sessao' => $sessao, 'metodo' => 'FECHAR'], 5);
        }
    }

    private function enviar(array $dados, int $espera): ?array
    {
        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ.'/pedidos/'.$id.'.json';
        $resposta = self::RAIZ.'/respostas/'.$id.'.json';
        $disco->put($pedido.'.tmp', json_encode($dados + ['id' => $id, 'criado_em' => time()]));
        $disco->move($pedido.'.tmp', $pedido);

        $limite = microtime(true) + $espera;
        try {
            do {
                if ($disco->exists($resposta)) {
                    return json_decode((string) $disco->get($resposta), true);
                }
                usleep(200_000);
            } while (microtime(true) < $limite);

            return null;
        } finally {
            $disco->delete([$pedido, $resposta]);
        }
    }
}
