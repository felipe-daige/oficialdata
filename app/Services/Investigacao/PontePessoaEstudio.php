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
        private readonly CadastroPessoaEstudio $pessoas,
    ) {}

    /**
     * A prévia só lê os dados necessários para cotar. Ao confirmar, todos os
     * documentos passam pela mesma resolução, inclusive os colados no catálogo.
     *
     * @param  list<array{id?: int, documento?: string, nome?: string}>  $pessoas
     */
    public function lote(AccountContext $conta, array $pessoas, bool $previa, ?int $casoId, ?string $finalidade, bool $clienteSemEmpresa = false): array
    {
        $dono = $conta->owner();
        $caso = $casoId === null ? null : Investigacao::where('user_id', $dono->id)->findOrFail($casoId);
        $fichas = DB::table('pessoas')->where('user_id', $dono->id)
            ->whereIn('id', array_column($pessoas, 'id'))->pluck('documento', 'id');
        $pedido = [];
        foreach ($pessoas as $pessoa) {
            $id = $pessoa['id'] ?? null;
            abort_if($id && ! $fichas->has($id), 404);
            $bruto = $pessoa['documento'] ?? $fichas->get($id, '');
            $classificacao = $this->cadastro->classificar($bruto);
            if ($erro = $classificacao['motivo']) {
                throw ValidationException::withMessages(['documento' => $erro]);
            }
            $doc = CadastroPessoaEstudio::documento($bruto);
            if ($id && $doc !== $fichas->get($id)) {
                throw ValidationException::withMessages(['documento' => 'Confira o documento da pessoa.']);
            }
            $pedido[$doc] ??= ['documento' => $doc, 'nome' => $pessoa['nome'] ?? null];
        }

        $docs = array_column($pedido, 'documento');
        if ($previa) {
            return $this->cadastro->localizarLote($dono, $docs);
        }

        // A finalidade já vem do caso ou do formulário confirmado. Reutilizar
        // um cadastro existente não exige repetir a declaração.
        $finalidade = $caso?->finalidadeDeclarada() ?? trim((string) $finalidade);
        $cpfs = array_values(array_filter($docs, Documento::ehCpf(...)));
        if ($cpfs && ($erro = $this->cadastro->erroFinalidade('PF', $finalidade))
            && $this->cadastro->localizarLote($dono, $cpfs)['nao_encontrados']) {
            throw ValidationException::withMessages(['finalidade' => $erro]);
        }

        return DB::transaction(function () use ($dono, $conta, $casoId, $finalidade, $pedido, $docs, $fichas, $clienteSemEmpresa) {
            $ids = $fichas->flip()->all() + $this->pessoas->existentes($dono->id, $docs);
            // Ordem estável de bloqueio mesmo em pedidos com listas invertidas.
            ksort($pedido, SORT_STRING);
            foreach ($pedido as ['documento' => $doc, 'nome' => $nome]) {
                $ids[$doc] ??= $this->pessoas->cadastrar($dono->id, $doc, $nome)['id'];
                $this->resolver($conta, $ids[$doc], $casoId, $finalidade, $nome, $clienteSemEmpresa);
            }
            $resposta = $this->cadastro->localizarLote($dono, $docs);
            foreach ($resposta['encontrados'] as $indice => $alvo) {
                $resposta['encontrados'][$indice]['pessoa_id'] = $ids[$alvo['documento']];
            }

            return $resposta;
        }, 3);
    }

    public function resolver(
        AccountContext $conta,
        int $pessoaId,
        ?int $casoId = null,
        ?string $finalidade = null,
        ?string $nome = null,
        bool $clienteSemEmpresa = false,
    ): Cliente|Participante {
        $dono = $conta->owner();

        return DB::transaction(function () use ($dono, $pessoaId, $casoId, $finalidade, $nome, $clienteSemEmpresa) {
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
            if (($destino === VinculoParticipante::NOVO_CLIENTE && ! $alvo instanceof Cliente)
                || (! $alvo && ! $raiz && $clienteSemEmpresa && ! $dono->empresaPropria())) {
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
