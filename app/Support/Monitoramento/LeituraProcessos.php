<?php

namespace App\Support\Monitoramento;

use Closure;

/**
 * Reutiliza leituras de conta/plano/cota durante o render das telas de processos e da tela de consultas
 * (`GET /app/consultas`, só ela: as subrotas seguem relendo).
 *
 * Vive nos atributos da request, nunca em cache persistente ou propriedade estática: uma nova
 * navegação relê os benefícios. POSTs de orçamento, reservas e cobrança continuam lendo o estado
 * atual. As chaves incluem o usuário para não misturar titular, colaborador ou outra conta.
 */
final class LeituraProcessos
{
    public static function lembrar(string $chave, Closure $resolver): mixed
    {
        $request = request();
        if (! $request->isMethod('GET') || ! $request->is('app/processos', 'app/processos/*', 'app/consultas')) {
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
}
