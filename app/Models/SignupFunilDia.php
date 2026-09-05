<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Contagem agregada de quem alcançou cada etapa do cadastro, por dia e persona.
 *
 * Sem identificador de pessoa por decisão, não por esquecimento: o que o funil precisa
 * responder é "quantos pararam na senha", e isso se responde com contador. Guardar sessão ou
 * IP transformaria uma métrica de produto num registro de comportamento individual de quem
 * ainda nem tem conta.
 */
class SignupFunilDia extends Model
{
    protected $table = 'signup_funil_diario';

    protected $fillable = ['dia', 'etapa', 'persona', 'total'];

    protected function casts(): array
    {
        return [
            'dia' => 'date',
            'etapa' => 'integer',
            'total' => 'integer',
        ];
    }

    /**
     * Soma 1 na linha do dia/etapa/persona, criando-a se preciso.
     *
     * Upsert com incremento em uma ida ao banco: dois visitantes na mesma etapa no mesmo
     * instante viravam duas linhas (ou um erro de unique) com read-then-write.
     */
    public static function registrar(int $etapa, string $persona): void
    {
        DB::table('signup_funil_diario')->upsert(
            [[
                'dia' => now()->toDateString(),
                'etapa' => $etapa,
                'persona' => $persona,
                'total' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['dia', 'etapa', 'persona'],
            ['total' => DB::raw('signup_funil_diario.total + 1'), 'updated_at' => DB::raw('EXCLUDED.updated_at')],
        );
    }
}
