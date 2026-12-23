<?php

namespace App\Services\Identidades;

use App\Models\Cliente;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class IdentidadeClienteParticipanteService
{
    public function instalarEConsolidar(): void
    {
        DB::transaction(static function (): void {
            DB::unprepared(File::get(database_path('sql/identidade_cliente_participante.sql')));

            // Em uma base existente, consolida primeiro os participantes mais antigos de cada usuário.
            DB::statement(<<<'SQL'
                SELECT oficialdata_consolidar_participante_cliente(p.id, c.id)
                FROM participantes AS p
                JOIN clientes AS c ON c.user_id = p.user_id
                    AND oficialdata_documento_normalizado(c.documento) = oficialdata_documento_normalizado(p.documento)
                WHERE oficialdata_documento_normalizado(p.documento) <> ''
                ORDER BY p.user_id, p.id
                SQL);
        });
    }

    public function clienteDoDocumento(int $userId, ?string $documento): ?Cliente
    {
        $documento = $this->normalizar($documento);
        if ($documento === '') {
            return null;
        }

        return Cliente::query()
            ->where('user_id', $userId)
            ->whereRaw(
                Documento::sqlChave('documento').' = ?',
                [$documento]
            )
            ->first();
    }

    public function documentoPertenceACliente(int $userId, ?string $documento): bool
    {
        return $this->clienteDoDocumento($userId, $documento) !== null;
    }

    /** Conta os documentos presentes nos dois cadastros do mesmo usuário. */
    public function totalDuplicidades(): int
    {
        return DB::table('participantes as p')
            ->join('clientes as c', function ($join) {
                $join->on('c.user_id', '=', 'p.user_id')
                    ->whereRaw(
                        Documento::sqlChave('c.documento')
                        .' = '.Documento::sqlChave('p.documento')
                    );
            })
            ->whereRaw(Documento::sqlChave('p.documento')." <> ''")
            ->count();
    }

    private function normalizar(?string $documento): string
    {
        return Documento::normalizar((string) $documento);
    }
}
