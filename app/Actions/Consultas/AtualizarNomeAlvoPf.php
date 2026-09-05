<?php

namespace App\Actions\Consultas;

use App\Models\Cliente;
use App\Models\Participante;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class AtualizarNomeAlvoPf
{
    /**
     * Sincroniza o nome que o usuário acabou de confirmar na ficha de pesquisa com o cadastro
     * principal selecionado. O alvo vem por tipo+id e é sempre escopado pelo dono: procurar apenas
     * pelo CPF seria perigoso porque o perfil privado é global por documento, enquanto
     * clientes/participantes pertencem a uma conta.
     */
    public function execute(int $userId, string $tipo, int $id, string $cpf, string $nome): Model
    {
        $cpf = preg_replace('/\D/', '', $cpf);
        $nome = trim($nome);

        if ($nome === '') {
            throw ValidationException::withMessages([
                'nome' => 'Informe o nome completo antes de atualizar a ficha.',
            ]);
        }

        $alvo = match ($tipo) {
            'participante' => Participante::where('user_id', $userId)->find($id),
            'cliente' => Cliente::where('user_id', $userId)->find($id),
            default => null,
        };

        if (! $alvo) {
            throw ValidationException::withMessages([
                'alvo_id' => 'Alvo não encontrado nesta conta.',
            ]);
        }

        $documentoAtual = Documento::normalizar((string) $alvo->documento);
        if (strlen($documentoAtual) !== 11 || $documentoAtual !== $cpf) {
            throw ValidationException::withMessages([
                'documento' => 'A ficha mudou desde que foi aberta. Recarregue o alvo antes de atualizar o nome.',
            ]);
        }

        if ($alvo instanceof Participante) {
            // As telas legadas ainda alternam entre os dois campos ao exibir PF. Mantê-los iguais
            // evita corrigir o card da consulta e deixar a ficha/listagem com o nome anterior.
            $alvo->update([
                'razao_social' => $nome,
                'nome_fantasia' => $nome,
            ]);
        } else {
            $alvo->update(['nome' => $nome]);
        }

        return $alvo->fresh();
    }
}
