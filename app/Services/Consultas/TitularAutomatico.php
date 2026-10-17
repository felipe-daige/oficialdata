<?php

namespace App\Services\Consultas;

use App\Actions\Consultas\GuardarDocumentoDescoberto;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Titular do telefone e dono da placa viram participante quando o resultado chega.
 * E-mail fica de fora (lista sem método declarado). Nunca derruba o job.
 * docs/produtos/consulta-cnpj/titular-automatico.md
 */
class TitularAutomatico
{
    public function __construct(private GuardarDocumentoDescoberto $guardar) {}

    public function aposResultado(int $loteId, string $alvoTipo, int $alvoId, ResultadoFonte $resultado): void
    {
        if (! in_array($resultado->chave, ['titular_telefone', 'confirmacao_veicular'], true)
            || $resultado->status !== ConsultaResultado::STATUS_SUCESSO) {
            return;
        }

        try {
            $linha = ConsultaResultado::with(['lote', 'participante', 'cliente'])
                ->where('consulta_lote_id', $loteId)
                ->where($alvoTipo === 'participante' ? 'participante_id' : 'cliente_id', $alvoId)
                ->first();
            if (! $linha || $linha->lote?->origem === ConsultaLote::ORIGEM_API) {
                return;
            }
            if ($resultado->chave === 'titular_telefone' && ($linha->lote->resultado_resumo['telefone_direto'] ?? false)) {
                // A busca direta cadastra o titular como Cliente ao fechar o lote, depois de
                // consumir os estornos associados à referência provisória do job.
                return;
            }

            $alvo = $linha->participante ?: $linha->cliente;
            $clienteId = $linha->participante ? (int) $linha->participante->cliente_id : (int) ($linha->cliente?->id ?? 0);
            $docAlvo = Documento::normalizar((string) ($alvo->documento ?? '')) ?? '';
            if ($clienteId <= 0) {
                return;
            }

            foreach ($this->pessoas($resultado) as [$doc, $nome]) {
                $doc = Documento::normalizar((string) $doc) ?? '';
                if ($doc === '' || $doc === $docAlvo) {
                    continue;
                }
                // Por pessoa: dois workers no mesmo lote batem no índice único (user_id, documento) e
                // o segundo não pode levar junto o possuidor que vinha depois.
                try {
                    $saida = $this->guardar->execute($linha, $doc, $nome, $clienteId, automatico: true);
                } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                    continue; // o outro worker já guardou
                }
                if ($saida['status'] === 'pulado') {
                    Log::info('titular automático pulado', ['resultado_id' => $linha->id, 'fonte' => $resultado->chave, 'motivo' => $saida['motivo']]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('titular automático falhou', ['lote_id' => $loteId, 'fonte' => $resultado->chave, 'erro' => $e->getMessage()]);
        }
    }

    /** @return list<array{0: ?string, 1: ?string}> */
    private function pessoas(ResultadoFonte $r): array
    {
        // No job `dados` é a saída de `normalizar()`: [chave => bloco, consultas_realizadas => …].
        $d = (array) ($r->dados[$r->chave] ?? $r->dados);

        return $r->chave === 'titular_telefone'
            ? [[$d['titular_documento'] ?? null, $d['titular_nome'] ?? null]]
            : [
                [$d['proprietario_documento'] ?? null, $d['proprietario_nome'] ?? null],
                [$d['possuidor_documento'] ?? null, $d['possuidor_nome'] ?? null],
            ];
    }
}
