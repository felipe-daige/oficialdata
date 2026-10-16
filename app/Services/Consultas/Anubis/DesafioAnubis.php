<?php

namespace App\Services\Consultas\Anubis;

/**
 * O desafio que o Anubis (techaro) serve NO LUGAR da resposta: `200` em HTML, com o JSON em
 * `<script id="anubis_challenge">`. Medido no TRT23 em 2026-10-16 — `fast`, dificuldade 8.
 *
 * `fast` e `slow` são o mesmo PoW (o cliente do Anubis manda os dois para o worker `sha256.mjs`):
 * `sha256(randomData . decimal(nonce))` com `dificuldade` dígitos hex zero no início. `argon2id` e
 * `hashx` são outra família (wasm) — não suportados: o solver recusa antes de gastar CPU.
 *
 * Contrato: docs/provedores/trt23/pje-consulta-anubis.md
 */
class DesafioAnubis
{
    private const MARCA = 'id="anubis_challenge"';

    private const ALGORITMOS = ['fast', 'slow'];

    public function __construct(
        public readonly string $id,
        public readonly string $randomData,
        public readonly int $dificuldade,
        public readonly string $algoritmo,
    ) {}

    /** O corpo é a página do Anubis, e não a resposta da API? */
    public static function ehDesafio(string $corpo): bool
    {
        return str_contains($corpo, self::MARCA);
    }

    public static function doHtml(string $html): ?self
    {
        if (! preg_match('#<script id="anubis_challenge" type="application/json">(.*?)</script>#s', $html, $m)) {
            return null;
        }

        $json = json_decode($m[1], true);
        $desafio = is_array($json) ? ($json['challenge'] ?? null) : null;
        $regras = is_array($json) ? ($json['rules'] ?? null) : null;

        if (! is_array($desafio) || ! is_array($regras)) {
            return null;
        }

        $id = (string) ($desafio['id'] ?? '');
        $random = (string) ($desafio['randomData'] ?? '');
        $dificuldade = (int) ($regras['difficulty'] ?? $desafio['difficulty'] ?? 0);
        $algoritmo = (string) ($regras['algorithm'] ?? $desafio['method'] ?? '');

        if ($id === '' || $random === '' || $dificuldade < 1 || $algoritmo === '') {
            return null;
        }

        return new self($id, $random, $dificuldade, $algoritmo);
    }

    public function suportado(): bool
    {
        return in_array($this->algoritmo, self::ALGORITMOS, true);
    }

    /** A prova confere? Refeita aqui, em PHP — o binário não é testemunha de si mesmo. */
    public function aceita(int $nonce, string $hash): bool
    {
        $calculado = hash('sha256', $this->randomData.$nonce);

        return hash_equals($calculado, strtolower($hash))
            && str_starts_with($calculado, str_repeat('0', $this->dificuldade));
    }
}
