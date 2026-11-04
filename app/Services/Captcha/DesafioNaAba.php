<?php

namespace App\Services\Captcha;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * O laço de quem vence o hCaptcha **dentro da própria aba** do robô.
 *
 * Existe porque TJPA e TJRJ — e todo alvo novo — repetem exatamente a mesma dança, e ela tem três
 * decisões que não podem divergir entre origens:
 *
 *  1. 🔴 **A forma do desafio é da RODADA, não da origem.** O mesmo sitekey do TJPA serviu quatro
 *     enunciados diferentes em oito giros. Por isso a tarefa é escolhida a cada volta — `grade`
 *     vai para {@see TwoCaptcha::classificarGrade} (índices) e `canvas` para
 *     {@see TwoCaptcha::resolverCoordenadas} (pontos). Robô que fixa a forma na implantação
 *     quebra sozinho um dia, sem ninguém ter mudado nada dos dois lados.
 *  2. 🔴 **Rodada sem resposta NÃO é cobrada**, e contá-la daria um relatório de custo mentiroso —
 *     e é esse número que define o preço da fonte. `"Workers could not solve"` é rotina: segue
 *     para a próxima rodada em vez de abortar, porque abortar joga fora as rodadas já pagas.
 *  3. 🔴 **`TELA_PARADA` não é rodada nova.** Sem essa guarda o laço classifica a mesma imagem de
 *     novo e gasta o teto inteiro sem nunca esperar o token.
 *
 * O contêiner é quem gira o desafio de graça antes de devolver — ver o §2.7 do playbook.
 */
class DesafioNaAba
{
    /** Medido: 2 rodadas no caso bom, 4 no ruim. 6 dá folga sem virar torneira de dinheiro. */
    public const MAXIMO_RODADAS = 6;

    public function __construct(private ?TwoCaptcha $captcha = null) {}

    /**
     * Roda o laço até o token e devolve quantas rodadas foram **pagas**.
     *
     * @param  \Closure():array<string, mixed>  $pedirDesafio  devolve a rodada do contêiner
     * @param  \Closure(list<mixed>):array<string, mixed>  $responder  manda a resposta ao contêiner
     *
     * @throws RuntimeException quando o teto estoura ou a tela para
     */
    public function vencer(\Closure $pedirDesafio, \Closure $responder, string $origem = 'captcha'): int
    {
        $pagas = 0;

        for ($rodada = 1; $rodada <= self::MAXIMO_RODADAS; $rodada++) {
            $desafio = $pedirDesafio();

            if ($desafio['pronto'] ?? false) {
                Log::info("{$origem}: hCaptcha vencido na própria aba", ['rodadas' => $pagas]);

                return $pagas;
            }

            $imagem = (string) ($desafio['imagem'] ?? '');

            if ($imagem === '') {
                throw new RuntimeException("a rodada {$rodada} de {$origem} veio sem imagem para classificar");
            }

            $resposta = $this->classificar($desafio, $imagem);

            if ($resposta === null || $resposta === []) {
                Log::warning("{$origem}: classificação sem resposta, seguindo para a próxima rodada", ['rodada' => $rodada]);

                continue;
            }

            $pagas++;
            $desfecho = (string) ($responder($resposta)['desfecho'] ?? '');

            if ($desfecho === 'TOKEN') {
                Log::info("{$origem}: hCaptcha vencido na própria aba", ['rodadas' => $pagas]);

                return $pagas;
            }

            if ($desfecho === 'TELA_PARADA') {
                throw new RuntimeException("a rodada {$rodada} de {$origem} parou sem trocar de imagem e sem token");
            }
        }

        throw new RuntimeException("o hCaptcha de {$origem} pediu mais rodadas que o teto de ".self::MAXIMO_RODADAS);
    }

    /**
     * @param  array<string, mixed>  $desafio
     * @return list<mixed>|null
     */
    private function classificar(array $desafio, string $imagem): ?array
    {
        $enunciado = (string) ($desafio['enunciado'] ?? '');

        if (($desafio['forma'] ?? 'canvas') === 'grade') {
            return $this->captcha()->classificarGrade(
                $imagem,
                $enunciado,
                $desafio['referencia'] ?? null,
                (int) ($desafio['linhas'] ?? 3),
                (int) ($desafio['colunas'] ?? 3),
            );
        }

        // 🔴 `maxCliques` acompanha enunciado no singular ("clique no ícone que é diferente"):
        // sem o teto o trabalhador devolveu 2 e 3 pontos onde cabia 1, e derrubou a rodada.
        return $this->captcha()->resolverCoordenadas(
            $imagem,
            $enunciado,
            isset($desafio['maxCliques']) && $desafio['maxCliques'] !== null ? (int) $desafio['maxCliques'] : null,
        );
    }

    private function captcha(): TwoCaptcha
    {
        return $this->captcha ??= app(TwoCaptcha::class);
    }
}
