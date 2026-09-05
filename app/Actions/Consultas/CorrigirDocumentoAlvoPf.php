<?php

namespace App\Actions\Consultas;

use App\Models\Cliente;
use App\Models\Participante;
use App\Support\Cpf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CorrigirDocumentoAlvoPf
{
    /**
     * Corrige um CPF digitado na criação do alvo, antes da primeira operação.
     *
     * O documento não é um atributo comum: resultados, comprovantes e monitoramentos representam
     * o CPF consultado naquele momento. Por isso esta ação só aceita alvo criado pelo modal avulso
     * e sem qualquer rastro operacional; histórico existente nunca é reescrito.
     *
     * @return array{alvo: Model, documento_anterior: string, documento: string}
     */
    public function execute(
        int $userId,
        string $tipo,
        int $id,
        string $documentoAtual,
        string $novoDocumento,
    ): array {
        $documentoAtual = Cpf::digitos($documentoAtual);
        $novoDocumento = Cpf::digitos($novoDocumento);

        if (! Cpf::valido($novoDocumento)) {
            throw ValidationException::withMessages([
                'novo_documento' => 'Informe um CPF válido, com os dígitos verificadores corretos.',
            ]);
        }

        return DB::transaction(function () use ($userId, $tipo, $id, $documentoAtual, $novoDocumento): array {
            $alvo = $this->buscarAlvo($userId, $tipo, $id);
            $atualPersistido = Cpf::digitos((string) $alvo->documento);

            if (strlen($atualPersistido) !== 11 || $atualPersistido !== $documentoAtual) {
                throw ValidationException::withMessages([
                    'documento_atual' => 'A ficha mudou desde que foi aberta. Recarregue o alvo antes de corrigir o CPF.',
                ]);
            }

            if ($atualPersistido === $novoDocumento) {
                return ['alvo' => $alvo, 'documento_anterior' => $atualPersistido, 'documento' => $novoDocumento];
            }

            $origem = (array) ($alvo->origem_ref ?? []);
            if (($origem['fonte'] ?? null) !== 'consulta_alvo_avulso') {
                throw ValidationException::withMessages([
                    'novo_documento' => 'Este cadastro veio de outra origem. Corrija o documento na ficha principal para preservar a proveniência.',
                ]);
            }

            if ($this->temHistorico($alvo, $tipo)) {
                throw ValidationException::withMessages([
                    'novo_documento' => 'Este alvo já possui histórico. Para não atribuir consultas antigas à pessoa errada, adicione o CPF correto como um novo alvo.',
                ]);
            }

            $duplicado = Cliente::where('user_id', $userId)->where('documento', $novoDocumento)->exists()
                || Participante::where('user_id', $userId)->where('documento', $novoDocumento)->exists();
            if ($duplicado) {
                throw ValidationException::withMessages([
                    'novo_documento' => 'O CPF correto já existe na sua conta. Remova este alvo da seleção e escolha o cadastro existente.',
                ]);
            }

            $alvo->documento = $novoDocumento;
            if ($alvo instanceof Cliente) {
                $alvo->tipo_pessoa = 'PF';
            } else {
                $alvo->tipo_documento = 'PF';
            }
            $alvo->save();

            return [
                'alvo' => $alvo->fresh(),
                'documento_anterior' => $atualPersistido,
                'documento' => $novoDocumento,
            ];
        });
    }

    private function buscarAlvo(int $userId, string $tipo, int $id): Model
    {
        $alvo = match ($tipo) {
            'participante' => Participante::where('user_id', $userId)->lockForUpdate()->find($id),
            'cliente' => Cliente::where('user_id', $userId)->lockForUpdate()->find($id),
            default => null,
        };

        if (! $alvo) {
            throw ValidationException::withMessages([
                'alvo_id' => 'Alvo não encontrado nesta conta.',
            ]);
        }

        return $alvo;
    }

    private function temHistorico(Model $alvo, string $tipo): bool
    {
        $id = (int) $alvo->getKey();

        $referencias = $tipo === 'participante'
            ? [
                ['alertas', 'participante_id'],
                ['consulta_lote_participantes', 'participante_id'],
                ['consulta_resultados', 'participante_id'],
                ['monitoramento_assinaturas', 'participante_id'],
                ['monitoramento_consultas', 'participante_id'],
                ['certidoes', 'participante_id'],
                ['certidao_pedidos', 'participante_id'],
                ['bens_encontrados', 'participante_id'],
                ['participante_scores', 'participante_id'],
                ['processos', 'participante_id'],
                ['vigilancias_parte', 'participante_id'],
                ['efd_notas', 'participante_id'],
                ['xml_notas', 'emit_participante_id'],
                ['xml_notas', 'dest_participante_id'],
            ]
            : [
                ['alertas', 'cliente_id'],
                ['calculos_atualizacao', 'cliente_id'],
                ['calculos_custo_processo', 'cliente_id'],
                ['consulta_lotes', 'cliente_id'],
                ['consulta_resultados', 'cliente_id'],
                ['monitoramento_assinaturas', 'cliente_id'],
                ['monitoramento_consultas', 'cliente_id'],
                ['certidoes', 'cliente_id'],
                ['certidao_pedidos', 'cliente_id'],
                ['certificados_digitais', 'cliente_id'],
                ['bens_encontrados', 'cliente_id'],
                ['participante_scores', 'cliente_id'],
                ['processos', 'cliente_id'],
                ['vigilancias_parte', 'cliente_id'],
                ['participantes', 'cliente_id'],
                ['priv_cpf_cadastro', 'cliente_id'],
                ['priv_cpf_operacoes', 'cliente_id'],
                ['priv_cpf_relacionamentos', 'cliente_id'],
                ['priv_docs', 'cliente_id'],
                ['efd_importacoes', 'cliente_id'],
                ['efd_apuracoes_contribuicoes', 'cliente_id'],
                ['efd_apuracoes_icms', 'cliente_id'],
                ['efd_catalogo_historico', 'cliente_id'],
                ['efd_catalogo_itens', 'cliente_id'],
                ['efd_estoque', 'cliente_id'],
                ['efd_notas', 'cliente_id'],
                ['efd_notas', 'contraparte_cliente_id'],
                ['efd_retencoes_fonte', 'cliente_id'],
                ['xml_importacoes', 'cliente_id'],
                ['xml_notas', 'cliente_id'],
                ['xml_notas', 'emit_cliente_id'],
                ['xml_notas', 'dest_cliente_id'],
                ['nfe_consultas', 'cliente_id'],
                ['cte_consultas', 'cliente_id'],
            ];

        foreach ($referencias as [$tabela, $coluna]) {
            if (DB::table($tabela)->where($coluna, $id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
