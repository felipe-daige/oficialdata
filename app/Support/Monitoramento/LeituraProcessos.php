<?php

namespace App\Support\Monitoramento;

use Closure;

/**
 * Reutiliza leituras de conta/plano/cota durante o render das telas de processos e da tela de consultas
 * (`GET /app/consultas`), além dos seis painéis de leitura do Estúdio.
 *
 * Vive nos atributos da request, nunca em cache persistente ou propriedade estática: uma nova
 * navegação relê os benefícios. A exceção é {@see self::durante()}, estática só enquanto dura uma
 * operação de leitura. POSTs de orçamento, reservas e cobrança continuam lendo o estado
 * atual. As chaves incluem o usuário para não misturar titular, colaborador ou outra conta.
 */
final class LeituraProcessos
{
    /** Profundidade de {@see self::durante()}; o memo abaixo só vale enquanto for maior que zero. */
    private static int $profundidade = 0;

    /** @var array<string, mixed> */
    private static array $memoDoEscopo = [];

    /**
     * Reaproveita as leituras durante UMA operação de leitura, em qualquer rota ou job.
     *
     * Existe para o catálogo (`CatalogoFontesAvulsas::grupos`), que pergunta conta e plano uma vez
     * por fonte: fora do `GET /app/consultas` eram ~20 releituras do plano por render (medido em
     * 06/12/2026, 198 queries). Dentro de uma chamada o plano não muda; entre chamadas, sim, por isso
     * o memo é estático só pelo tempo do `$fn` e zera no `finally`, nunca sobrevive à operação.
     */
    public static function durante(Closure $fn): mixed
    {
        self::$profundidade++;

        try {
            return $fn();
        } finally {
            if (--self::$profundidade === 0) {
                self::$memoDoEscopo = [];
            }
        }
    }

    public static function lembrar(string $chave, Closure $resolver): mixed
    {
        if (self::$profundidade > 0) {
            if (! array_key_exists($chave, self::$memoDoEscopo)) {
                $valor = $resolver();
                self::$memoDoEscopo[$chave] = $valor;
            }

            return self::$memoDoEscopo[$chave];
        }

        $request = request();
        $painel = $request->boolean('estudio') && $request->is(
            'app/monitoramento', 'app/arquivos', 'app/tarefas', 'app/perfil/equipe', 'app/planos', 'app/relatorios/historico',
        );
        if (! $request->isMethod('GET') || (! $painel && ! $request->is('app/processos', 'app/processos/*', 'app/consultas'))) {
            return $resolver();
        }

        $memo = $request->attributes->get(self::class, []);
        if (! array_key_exists($chave, $memo)) {
            $valor = $resolver();
            // O resolver pode preencher outras chaves (plano depende da conta, cota do plano).
            $memo = $request->attributes->get(self::class, []);
            $memo[$chave] = $valor;
            $request->attributes->set(self::class, $memo);
        }

        return $memo[$chave];
    }

    /** O catálogo e as prévias de cartório usam o mesmo comprador durante a leitura. */
    public static function usuario(?int $id): ?\App\Models\User
    {
        return $id === null ? null : self::lembrar('usuario:'.$id, fn () => \App\Models\User::find($id));
    }
}
