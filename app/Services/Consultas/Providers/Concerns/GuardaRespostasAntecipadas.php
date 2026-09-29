<?php

namespace App\Services\Consultas\Providers\Concerns;

/**
 * Respostas que o provider já buscou ANTES do laço de fontes do job, por chave, consumidas UMA vez.
 *
 * É o mesmo mecanismo do `RpaCjfProvider::antecipar()`: o motor roda as fontes de um alvo em
 * sequência, e o pedido conjunto de cível + criminal + eleitoral acontece antes. O laço segue igual —
 * cada fonte chama `consultar()` e recebe daqui a resposta pronta.
 *
 * Estático de propósito: o provider é resolvido de novo a cada fonte. Cada classe que usa o trait
 * tem o próprio armário (propriedade estática de trait é por classe). Validade curta — resposta de
 * outro lote nunca pode ser servida.
 */
trait GuardaRespostasAntecipadas
{
    /** @var array<string, array{valor: array<string, mixed>, em: int}> */
    private static array $antecipadas = [];

    private static int $validadeAntecipadaS = 600;

    /** @param  array<string, mixed>  $valor */
    protected static function guardarAntecipada(string $chave, array $valor): void
    {
        self::$antecipadas[$chave] = ['valor' => $valor, 'em' => now()->getTimestamp()];
    }

    /** @return array<string, mixed>|null */
    protected static function tomarAntecipada(string $chave): ?array
    {
        $guardada = self::$antecipadas[$chave] ?? null;
        unset(self::$antecipadas[$chave]);

        if ($guardada === null || now()->getTimestamp() - $guardada['em'] > self::$validadeAntecipadaS) {
            return null;
        }

        return $guardada['valor'];
    }

    /** Para os testes: nenhuma resposta antecipada sobrevive entre casos. */
    public static function esquecerAntecipados(): void
    {
        self::$antecipadas = [];
    }
}
