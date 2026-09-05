<?php

namespace App\Services\Consultas\Fontes;

/**
 * Base para fontes de DADO estruturado (cadastros, fichas, valores e documentos).
 *
 * Diferente de certidões e listas, ausência de registro não representa regularidade e um retorno
 * com dados não representa pendência. Por isso o contrato usa `status_consulta` e nunca inventa
 * um veredito Positiva/Negativa.
 */
abstract class FonteDadosInfoSimples extends FonteInfoSimplesBase
{
    /** Mapeia data[0] para `identificadores`, `dados`, `documentos` e `mensagem`. */
    abstract protected function mapearSucesso(array $data): array;

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $dados = $this->mapearSucesso((array) ($raw['data'][0] ?? []));
            $dados['status_consulta'] = 'SUCESSO';
            $dados['consultado_em'] ??= $raw['header']['requested_at'] ?? null;
            $dados['comprovante'] ??= $this->comprovanteDe($raw);

            return $this->blocoFiltrado($dados);
        }

        if ($status === 'indeterminado') {
            return $this->blocoFiltrado([
                'status_consulta' => 'INDETERMINADO',
                'mensagem' => $this->mensagem($raw),
                'consultado_em' => $raw['header']['requested_at'] ?? null,
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->blocoFiltrado([
                'status_consulta' => 'NAO_ENCONTRADO',
                'mensagem' => $this->mensagem($raw) ?? 'Nenhum cadastro foi localizado.',
                'consultado_em' => $raw['header']['requested_at'] ?? null,
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        // retry/fatal/erro_participante ficam na trilha `_fontes_erro` do job.
        return [];
    }
}
