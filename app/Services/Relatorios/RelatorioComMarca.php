<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use App\Support\Reports\MarcaPdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * O relatório da Ficha já pronto, montado de novo com a marca da imobiliária (Felipe, 16/12/2026: em todo lugar onde há PDF,
 * um botão gera o relatório com a marca da própria empresa). Usa o que já está guardado: nenhuma consulta é refeita, nada é
 * cobrado aqui e o pedido não muda; a cópia fica ao lado do PDF entregue, uma por marca.
 *
 * O documento do cartório anexado ao relatório (matrícula, certidões do kit) entra como no PDF entregue, sem o requerente.
 */
final class RelatorioComMarca
{
    /**
     * @param  array{nome: string, contato: ?string, logo: ?string}  $marcaCliente  já passada por `MarcaCliente::guardar`
     * @return ?string o caminho no disco; null quando o relatório não é da Ficha ou não está pronto
     */
    public function gerar(RelatorioPedido $pedido, array $marcaCliente): ?string
    {
        if (! $pedido->pronto() || data_get($pedido->composicao, 'marca') !== MarcaPdf::FICHA) {
            return null;
        }
        $disco = Storage::disk('local');
        $caminho = "arquivos/{$pedido->user_id}/relatorio-{$pedido->id}-marca-".substr(hash('sha256', (string) json_encode($marcaCliente)), 0, 16).'.pdf';
        if ($disco->exists($caminho)) {
            return $caminho;
        }

        // Uma cópia em memória, com a marca: o pedido guardado não muda e nada aqui o grava.
        $copia = clone $pedido;
        // `leitura_guardada`: o texto da leitura é o do relatório entregue; nada de pedir outro ao modelo.
        $copia->composicao = array_replace((array) $pedido->composicao, ['marca_cliente' => $marcaCliente, 'leitura_guardada' => (string) $pedido->leitura_ia]);
        try {
            $bytes = match (true) {
                $pedido->tipo === 'bens' => app(MontarRelatorioBens::class)->pdf($copia)[0],
                $pedido->tipo === 'inquilino' => app(MontarRelatorioInquilino::class)->pdf($copia)[0],
                $pedido->tipo === 'imovel' && data_get($pedido->composicao, 'opcoes.modo') === 'escritura' => app(MontarRelatorioEscritura::class)->pdf($copia)[0],
                $pedido->tipo === 'imovel' && data_get($pedido->composicao, 'opcoes.modo') === 'vigia' => app(MontarRelatorioVigia::class)->pdf($copia)[0],
                $pedido->tipo === 'imovel' => app(MontarRelatorioImovel::class)->pdf($copia)[0],
                default => null,
            };
        } catch (\Throwable $e) {
            Log::warning('relatorio: PDF com a marca do cliente não saiu', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);

            return null;
        }

        return $bytes !== null && $disco->put($caminho, $bytes) ? $caminho : null;
    }
}
