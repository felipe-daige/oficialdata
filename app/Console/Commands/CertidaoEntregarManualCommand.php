<?php

namespace App\Console\Commands;

use App\Models\CertidaoPedido;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteCodigoNoPdf;
use App\Services\Consultas\FonteRegistry;
use App\Support\Pdf\TextoPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Entrega à mão o documento de um pedido de duas etapas que o caminho automático não alcança.
 *
 * Caso que criou o comando: pedido #85 (2026-10-08). O 1º RI de Dourados emitiu a certidão e a
 * InfoSimples seguiu devolvendo o recibo do pedido; o motor (corretamente) reteve. O operador baixa
 * a certidão no RI Digital (conta PJ → Meus pedidos) e entrega por aqui — pelo MESMO caminho da
 * entrega automática ({@see CertidaoPedidoService::entregarManualmente()}).
 *
 * O PDF pode estar em qualquer caminho do servidor ou no disco `local` (ex.: subido pelo Meus
 * Arquivos da conta do operador: `arquivos/{user_id}/...`).
 */
class CertidaoEntregarManualCommand extends Command
{
    protected $signature = 'certidoes:entregar-manual
        {pedido : id em certidao_pedidos}
        {arquivo : PDF — caminho no servidor ou no disco local (ex.: arquivos/1/certidao.pdf)}
        {--sem-codigo : entrega mesmo sem o código do validador — só depois de abrir o PDF e conferir}
        {--force : não pede confirmação}';

    protected $description = 'Entrega manualmente o PDF de um pedido de certidão de duas etapas (cartão, e-mail, WhatsApp e API)';

    public function handle(CertidaoPedidoService $servico, FonteRegistry $registry): int
    {
        $pedido = CertidaoPedido::find((int) $this->argument('pedido'));

        if ($pedido === null) {
            $this->error('Pedido não encontrado.');

            return self::FAILURE;
        }

        $pdf = $this->lerArquivo((string) $this->argument('arquivo'));

        if ($pdf === null) {
            $this->error('Arquivo não encontrado no servidor nem no disco local.');

            return self::FAILURE;
        }

        $fonte = $registry->get($pedido->tipo);
        $codigo = $fonte instanceof FonteCodigoNoPdf ? $fonte->codigoValidador(TextoPdf::de($pdf)) : null;
        $correlacao = (array) ($pedido->correlacao ?? []);

        $this->table(['Campo', 'Valor'], [
            ['Pedido', '#'.$pedido->id.' · '.$pedido->tipo.' · '.$pedido->estado],
            ['Protocolo', (string) ($correlacao['numero_pedido'] ?? $correlacao['protocolo'] ?? '—')],
            ['Alvo', (string) $pedido->alvo_documento],
            ['Lote', (string) ($pedido->consulta_lote_id ?? '—')],
            ['PDF', number_format(strlen($pdf), 0, ',', '.').' bytes'],
            ['Código do validador', $codigo ?? ($fonte instanceof FonteCodigoNoPdf ? 'NÃO ENCONTRADO' : 'não se aplica')],
        ]);

        if (! $this->option('force') && ! $this->confirm('Entregar ao cliente (cartão, e-mail, WhatsApp e API)?')) {
            $this->line('Nada feito.');

            return self::SUCCESS;
        }

        try {
            $servico->entregarManualmente($pedido, $pdf, exigirCodigo: ! $this->option('sem-codigo'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $pedido->refresh();

        if ($pedido->estado !== CertidaoPedido::BAIXADA) {
            // `concluir()` não lança: falha de persistência vira DISPONIVEL e o sweep retoma.
            $this->warn("Pedido ficou {$pedido->estado}: {$pedido->erro}");

            return self::FAILURE;
        }

        $this->info("Entregue. Arquivo: {$pedido->arquivo_path}. Avisos ao cliente seguiram pela fila.");

        return self::SUCCESS;
    }

    private function lerArquivo(string $caminho): ?string
    {
        if (is_file($caminho) && is_readable($caminho)) {
            return (string) file_get_contents($caminho);
        }

        $disco = Storage::disk('local');

        return $disco->exists($caminho) ? (string) $disco->get($caminho) : null;
    }
}
