<?php

namespace App\Support\Consultas;

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\DocumentosNomeados;

/**
 * Porta única de criação de participante a partir de documento descoberto. Saiu do
 * `ConsultaController` para o automático do job (docs/produtos/consulta-cnpj/titular-automatico.md)
 * usar o MESMO conjunto: trilha LGPD no `origem_ref`, papel declarado e ficha descoberta.
 */
class FichaAlvoDescoberto
{
    /** origem_ref do alvo criado; em PF grava a trilha LGPD (finalidade declarada + base legal). */
    public static function origemRef(string $tipoPessoa, string $finalidade, ?Investigacao $investigacao = null, array $extra = []): array
    {
        $ref = $investigacao
            ? [
                'fonte' => 'investigacao',
                'investigacao_id' => $investigacao->id,
                'investigacao_nome' => $investigacao->nome,
                'criado_em' => now()->toIso8601String(),
            ]
            : ['fonte' => 'consulta_alvo_avulso', 'criado_em' => now()->toIso8601String()];

        if ($tipoPessoa === 'PF' && $finalidade !== '') {
            $ref['lgpd'] = [
                'finalidade' => $finalidade,
                'base_legal' => config('advocacia.sensivel.base_legal'),
                'declarado_em' => now()->toIso8601String(),
            ];
        }

        return $ref + $extra;
    }

    public static function criarParticipante(
        User $user,
        string $tipoPessoa,
        string $documento,
        ?string $nome,
        int $clienteId,
        string $finalidade,
        string $papel,
        ?Investigacao $investigacao = null,
        array $extraOrigem = [],
    ): Participante {
        return Participante::create([
            'user_id' => $user->id,
            'cliente_id' => $clienteId,
            'documento' => $documento,
            'tipo_documento' => $tipoPessoa,
            'razao_social' => $nome,
            'origem_tipo' => $investigacao ? 'INVESTIGACAO' : 'MANUAL',
            'origem_ref' => self::origemRef($tipoPessoa, $finalidade, $investigacao, $extraOrigem),
            'papel' => $papel,
        ]);
    }

    /**
     * Completa a ficha recém-criada com o que a consulta devolveu além do nome. Só na CRIAÇÃO:
     * endereço de base agregada nunca sobrescreve o que o usuário cadastrou.
     */
    public static function aplicarFicha(Cliente|Participante $ficha, array $dados, string $documento, int $resultadoId): void
    {
        $descoberta = DocumentosNomeados::ficha($dados, $documento);

        if ($descoberta === null) {
            return;
        }

        $ficha->forceFill($descoberta['colunas'] + [
            'origem_ref' => (array) $ficha->origem_ref + [
                'descoberta' => $descoberta['descoberta'] + [
                    'resultado_id' => $resultadoId,
                    'em' => now()->toIso8601String(),
                ],
            ],
        ])->save();
    }
}
