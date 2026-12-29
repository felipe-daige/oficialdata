<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\LeituraRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\Relatorios\MontarRelatorioBens;
use App\Services\Relatorios\MontarRelatorioInquilino;
use App\Support\HoraBr;
use App\Support\Reports\ParecerPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Redesenha os PDFs JÁ EMITIDOS de relatórios (R1 essencial, R3 bens, R4 inquilino) com o layout
 * atual, sobre o MESMO arquivo — para que todo relatório guardado siga o padrão vigente.
 *
 * 🔴 Não passa pelo `gerar()` dos montadores: o de bens estorna UF e reconcilia cobrança, e
 * todos chamam a IA da leitura. Aqui só se lê o que os lotes já guardaram e se re-renderiza:
 *  - a leitura é a que foi entregue (`leitura_ia`), nunca reescrita;
 *  - data de emissão e protocolo (hash de conferência) são os originais — o QR do PDF que o
 *    cliente já baixou continua conferindo;
 *  - nenhum campo do pedido muda além de `paginas`.
 */
class RelatoriosRerenderizarCommand extends Command
{
    protected $signature = 'relatorios:rerenderizar
        {--id=* : Só estes pedidos}
        {--dry-run : Lista o que seria redesenhado, sem gravar}';

    protected $description = 'Redesenha com o layout atual os PDFs de relatórios já emitidos (sem cobrar nem consultar)';

    public function handle(): int
    {
        $pedidos = RelatorioPedido::query()
            ->where('status', RelatorioPedido::STATUS_PRONTO)
            ->whereNotNull('arquivo_path')
            ->whereIn('tipo', ['essencial', 'bens', 'inquilino'])
            ->when($this->option('id'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->orderBy('id')
            ->get()
            // O Conhecer não sai no layout do Essencial.
            ->reject(fn (RelatorioPedido $p) => $p->conhecer());

        $falhas = 0;
        foreach ($pedidos as $pedido) {
            $rotulo = "#{$pedido->id} ({$pedido->tipo}) {$pedido->arquivo_path}";
            if ($this->option('dry-run')) {
                $this->line("redesenharia {$rotulo}");

                continue;
            }

            try {
                $bytes = $this->renderizar($pedido);
                if (! Storage::disk('local')->put($pedido->arquivo_path, $bytes)) {
                    throw new \RuntimeException('falha ao gravar o arquivo');
                }
                $pedido->update(['paginas' => preg_match_all('#/Type\s*/Page[^s]#', $bytes) ?: $pedido->paginas]);
                $this->info("ok {$rotulo}");
            } catch (\Throwable $e) {
                $falhas++;
                $this->error("falhou {$rotulo}: {$e->getMessage()}");
            }
        }

        $this->line($pedidos->count().' pedido(s), '.$falhas.' falha(s).');

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function renderizar(RelatorioPedido $pedido): string
    {
        // A leitura entregue volta igual: sem chamada de IA e sem texto diferente do original.
        $texto = (string) $pedido->leitura_ia;
        app()->instance(LeituraRelatorio::class, new class($texto) extends LeituraRelatorio
        {
            public function __construct(private string $textoEntregue) {}

            public function escrever(array $fatos): array
            {
                return ['texto' => $this->textoEntregue, 'origem' => 'arquivada'];
            }
        });

        try {
            $emitidoEm = HoraBr::de($pedido->concluido_em) ?? HoraBr::agora();

            return match ($pedido->tipo) {
                'bens' => $this->comOriginais(app(MontarRelatorioBens::class)->dados($pedido), $pedido, $emitidoEm, 'hashDoc', 'reports.relatorio.bens'),
                'inquilino' => $this->comOriginais(app(MontarRelatorioInquilino::class)->dados($pedido), $pedido, $emitidoEm, 'hashDoc', 'reports.relatorio.inquilino'),
                'essencial' => $this->essencial($pedido, $emitidoEm),
            };
        } finally {
            app()->forgetInstance(LeituraRelatorio::class);
        }
    }

    private function comOriginais(array $dados, RelatorioPedido $pedido, string $emitidoEm, string $chaveHash, string $view): string
    {
        $dados['emitidoEm'] = $emitidoEm;
        $dados[$chaveHash] = $pedido->hash_doc ?: $dados[$chaveHash];

        return ParecerPdf::render($view, $dados);
    }

    private function essencial(RelatorioPedido $pedido, string $emitidoEm): string
    {
        $montador = app(MontarRelatorio::class);
        $dados = $montador->dados($pedido);
        $dados['emitidoEm'] = $emitidoEm;
        $dados['hash'] = $pedido->hash_doc ?: $dados['hash'];

        // Os anexos (comprovantes da origem) entram pelo mesmo caminho do `gerar()`.
        return (fn (array $d) => $this->renderComAnexos($d))->call($montador, $dados);
    }
}
