<?php

namespace App\Actions\Consultas;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\DocumentosNomeados;
use App\Support\Cnpj;
use App\Support\Consultas\FichaAlvoDescoberto;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\PapelParticipante;

/**
 * Guarda como participante o documento que uma consulta DESCOBRIU (titular do telefone, dono da
 * placa, candidato do e-mail). Usado pelo automático do job e pelo "Guardar" de um clique.
 * docs/produtos/consulta-cnpj/titular-automatico.md
 */
class GuardarDocumentoDescoberto
{
    /** @return array{status: string, tipo: ?string, id: ?int, motivo: ?string} */
    public function execute(ConsultaResultado $resultado, string $documento, ?string $nome, int $clienteId, bool $automatico = false): array
    {
        $resultado->loadMissing(['participante', 'cliente', 'lote']);
        $alvo = $resultado->participante ?: $resultado->cliente;
        $user = $alvo ? User::find($alvo->user_id) : null;
        $doc = Documento::normalizar($documento) ?? '';
        $tipoPessoa = strlen($doc) === 11 && Cpf::valido($doc) ? 'PF' : (strlen($doc) === 14 && Cnpj::valido($doc) ? 'PJ' : null);

        if (! $user || $tipoPessoa === null) {
            return $this->pulado('documento inválido ou resultado sem dono');
        }
        if (! DocumentosNomeados::contem((array) $resultado->resultado_dados, $doc)) {
            return $this->pulado('documento não devolvido por esta consulta');
        }
        if ($cliente = Cliente::where('user_id', $user->id)->where('documento', $doc)->first()) {
            return ['status' => 'existente', 'tipo' => 'cliente', 'id' => $cliente->id, 'motivo' => null];
        }
        if ($participante = Participante::where('user_id', $user->id)->where('documento', $doc)->first()) {
            return ['status' => 'existente', 'tipo' => 'participante', 'id' => $participante->id, 'motivo' => null];
        }

        $finalidade = trim((string) ($resultado->lote?->sensivel_finalidade ?? ''));
        if ($tipoPessoa === 'PF' && mb_strlen($finalidade) < (int) config('advocacia.sensivel.finalidade_min', 10)) {
            return $this->pulado('pessoa física sem finalidade declarada');
        }
        $nome = trim((string) $nome) ?: null;
        if ($nome === null) {
            return $this->pulado('sem nome');
        }
        if (! Cliente::where('user_id', $user->id)->whereKey($clienteId)->exists()) {
            return $this->pulado('cliente do vínculo não é da conta');
        }

        $novo = FichaAlvoDescoberto::criarParticipante(
            $user, $tipoPessoa, $doc, $nome, $clienteId, $finalidade, PapelParticipante::INVESTIGADO,
            extraOrigem: $automatico ? ['automatico' => true, 'resultado_id' => (int) $resultado->id] : [],
        );
        FichaAlvoDescoberto::aplicarFicha($novo, (array) $resultado->resultado_dados, $doc, (int) $resultado->id);

        return ['status' => 'criado', 'tipo' => 'participante', 'id' => $novo->id, 'motivo' => null];
    }

    private function pulado(string $motivo): array
    {
        return ['status' => 'pulado', 'tipo' => null, 'id' => null, 'motivo' => $motivo];
    }
}
