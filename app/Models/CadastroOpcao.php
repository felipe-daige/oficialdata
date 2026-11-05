<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma opção do formulário de cadastro (persona, objetivo, faixa de volume ou de faturamento).
 *
 * A tabela SOBREPÕE `config/cadastro.php`, que segue sendo o padrão de fábrica — enquanto ela
 * estiver vazia para um tipo, a tela mostra exatamente o que o código traz. Ver
 * `CadastroOpcoesService`, que é quem resolve a precedência e guarda o cache.
 */
class CadastroOpcao extends Model
{
    use HasFactory;

    public const TIPO_PERSONA = 'persona';

    public const TIPO_OBJETIVO = 'objetivo';

    public const TIPO_VOLUME = 'volume';

    public const TIPO_FATURAMENTO = 'faturamento';

    public const TIPOS = [self::TIPO_PERSONA, self::TIPO_OBJETIVO, self::TIPO_VOLUME, self::TIPO_FATURAMENTO];

    protected $table = 'cadastro_opcoes';

    protected $fillable = ['tipo', 'persona', 'slug', 'label', 'ajuda', 'destino', 'intencao', 'ordem', 'ativo'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'ativo' => 'boolean',
        ];
    }

    /** Rótulo do tipo para as telas do admin. */
    public static function rotuloTipo(string $tipo): string
    {
        return [
            self::TIPO_PERSONA => 'Perfil (etapa 1)',
            self::TIPO_OBJETIVO => 'Objetivo inicial (etapa 2)',
            self::TIPO_VOLUME => 'Consultas por mês (etapa 4)',
            self::TIPO_FATURAMENTO => 'Faturamento anual (etapa 4)',
        ][$tipo] ?? $tipo;
    }
}
