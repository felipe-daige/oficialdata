<?php

namespace App\Services\Investigacao;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\CadastroAlvoConsulta;
use App\Support\AccountContext;
use App\Support\Consultas\FichaAlvoDescoberto;
use App\Support\Documento;
use App\Support\PapelParticipante;
use App\Support\VinculoParticipante;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Resolve apenas a pessoa escolhida, sem chamar uma fonte nem executar uma consulta. */
final class PontePessoaEstudio
{
    public function __construct(
        private readonly CadastroAlvoConsulta $cadastro,
        private readonly GarantirEmpresaPropria $empresa,
    ) {}

    public function resolver(
        AccountContext $conta,
        int $pessoaId,
        ?int $casoId = null,
        ?string $finalidade = null,
        ?string $nome = null,
    ): Cliente|Participante {
        $dono = $conta->owner();

        return DB::transaction(function () use ($dono, $pessoaId, $casoId, $finalidade, $nome) {
            $caso = $casoId === null ? null : Investigacao::where('user_id', $dono->id)->lockForUpdate()->findOrFail($casoId);
            $ficha = DB::table('pessoas')->where(['user_id' => $dono->id, 'id' => $pessoaId]);
            $doc = $ficha->firstOrFail(['documento'])->documento;
            // A mesma trava dos gatilhos de identidade, antes de bloquear a pessoa.
            DB::select('SELECT oficialdata_travar_identidade(?, ?)', [$dono->id, $doc]);
            $pessoa = $ficha->where('documento', $doc)->lockForUpdate()->firstOrFail();
            ['tipo_pessoa' => $tipo, 'motivo' => $erro] = $this->cadastro->classificar($doc);
            if ($erro !== null) {
                throw ValidationException::withMessages(['documento' => $erro]);
            }

            if ($caso && ! ($caso->alvoTemDocumento() && Documento::normalizar($caso->alvo_documento) === $doc)) {
                abort_unless(DB::table('investigacao_pessoa')->where([
                    'user_id' => $dono->id, 'investigacao_id' => $caso->id, 'pessoa_id' => $pessoaId,
                ])->exists(), 404);
            }

            // Revalidar também o documento. A mesma conta pode corrigir o CPF do cadastro.
            [$alvo, $destino, $raiz] = $this->cadastro->identificar($dono, $doc, $caso);
            if (($alvo instanceof Cliente && $alvo->id === $pessoa->cliente_id)
                || ($alvo instanceof Participante && $alvo->id === $pessoa->participante_id)) {
                return $alvo;
            }

            $nome = $pessoa->nome ?: (trim((string) $nome) ?: null);
            $finalidade = $caso?->finalidadeDeclarada() ?? trim((string) $finalidade);
            if ($destino === VinculoParticipante::NOVO_CLIENTE && ! $alvo instanceof Cliente) {
                $alvo = $this->cadastro->criarCliente($dono, $tipo, $doc, $nome ?: $alvo?->razao_social, $finalidade, $caso);
            } elseif (! $alvo) {
                $responsavel = $raiz ?? $this->cadastroDaConta($dono);
                // O próprio titular pode ser a primeira pessoa consultada pela conta.
                $alvo = $responsavel->documento === $doc ? $responsavel : FichaAlvoDescoberto::criarParticipante(
                    $dono, $tipo, $doc, $nome, $responsavel->id, $finalidade, PapelParticipante::INVESTIGADO, $caso,
                );
            }

            $ficha->update([
                'cliente_id' => $alvo instanceof Cliente ? $alvo->id : null,
                'participante_id' => $alvo instanceof Participante ? $alvo->id : null,
            ]);

            return $alvo;
        }, 3);
    }

    private function cadastroDaConta(User $dono): Cliente
    {
        if ($empresa = $dono->empresaPropria()) {
            return $empresa;
        }

        $documento = Documento::normalizar($dono->cnpj ?: $dono->cpf);
        if (Documento::valido($documento)) {
            $cadastro = Cliente::where('user_id', $dono->id)->where('documento', $documento)->first()
                ?? $this->empresa->execute($dono);
            if ($cadastro) {
                return $cadastro;
            }
        }

        throw ValidationException::withMessages(['conta' => 'Confira o CPF ou CNPJ no cadastro da conta.']);
    }
}
