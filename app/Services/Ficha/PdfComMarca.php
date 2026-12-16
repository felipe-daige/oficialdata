<?php

namespace App\Services\Ficha;

use App\Models\FichaPedido;
use App\Models\User;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\DocumentosFicha;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * "Gerar com a minha marca" (Felipe, 16/12/2026): o relatório de um pedido já entregue, de novo, com a logo e o contato da
 * imobiliária, ao lado do relatório da Ficha (que não muda). A marca é liberada para todos: com plano sai grátis; sem plano
 * custa `app.ficha_marca_preco`, pago com o saldo da conta, uma vez por pedido (trocar a logo e gerar de novo não cobra outra
 * vez). Se não sair, o valor volta.
 *
 * Vale para todo relatório e para a consulta de pessoa (certidões avulsas e processos). O documento do cartório (matrícula,
 * inteiro teor, certidões do registro de imóveis) sai sempre sem marca.
 */
final class PdfComMarca
{
    public const SEM_MARCA = 'sem_marca';

    public const SALDO = 'saldo_insuficiente';

    public const FALHOU = 'falhou';

    public function __construct(private MarcaImobiliaria $marcas, private SaldoService $saldo, private AssinaturaFicha $assinaturas) {}

    public static function preco(): float
    {
        return round(max(0.0, (float) config('app.ficha_marca_preco', 4.90)), 2);
    }

    /**
     * O pedido tem o PDF da Ficha pronto para ganhar a marca: todo relatório (Posso comprar?, Pronto para anunciar, Kit da
     * escritura, Posso alugar?, Imóveis da pessoa, Vigia) e a consulta de pessoa. O documento do cartório, não.
     */
    public function cabe(FichaPedido $p): bool
    {
        $produto = (string) $p->produto;
        $doc = str_starts_with($produto, DocumentosFicha::PREFIXO) ? substr($produto, strlen(DocumentosFicha::PREFIXO)) : null;
        $tem = $doc !== null ? DocumentosPessoaApi::ehPessoa($doc) : array_key_exists($produto, PedidoFichaService::PRODUTOS);

        return $tem && $p->status === FichaPedido::PRONTO && filled($p->pdf()) && $p->protocolo_oficialdata !== null
            && method_exists(app(MotorRelatorios::class), 'comMarca');
    }

    /**
     * O que a tela do pedido mostra no botão e na janela da marca.
     *
     * @return array{pode: bool, gratis: bool, preco: string, dono: bool, marca: ?array{nome: string, contato: ?string, logo: bool, versao: string}, pronto: ?string}
     */
    public function estado(FichaPedido $p, User $quem): array
    {
        $dono = $p->user()->firstOrFail();
        $marca = $this->marcas->da($dono);

        return [
            'pode' => $this->cabe($p),
            'gratis' => $this->marcas->liberada($dono) || $this->pago($p),
            'preco' => AreaFicha::brl(self::preco()),
            'dono' => $this->assinaturas->dono($quem),
            'marca' => $marca === null ? null : ['nome' => (string) $marca['nome'], 'contato' => $marca['contato'] ?? null, 'logo' => filled($marca['logo'] ?? null), 'versao' => (string) ($marca['versao'] ?? '')],
            'pronto' => $this->arquivo($p, $marca) !== null ? $p->naArea().'/marca.pdf' : null,
        ];
    }

    /** O PDF com a marca já gerado com a marca salva hoje; null se não há ou se a marca mudou. */
    public function pronto(FichaPedido $p): ?string
    {
        return $this->arquivo($p, $this->marcas->da($p->user()->firstOrFail()));
    }

    /**
     * Gera (ou devolve o já gerado) e cobra quando é o caso.
     *
     * @throws RuntimeException com SEM_MARCA, SALDO ou FALHOU
     */
    public function gerar(FichaPedido $p): string
    {
        if (! $this->cabe($p)) {
            throw new RuntimeException(self::FALHOU);
        }
        $dono = $p->user()->firstOrFail();
        $marca = $this->marcas->da($dono);
        if ($marca === null) {
            throw new RuntimeException(self::SEM_MARCA);
        }
        if (($feito = $this->arquivo($p, $marca)) !== null) {
            return $feito;
        }

        // Dois cliques não cobram duas vezes nem geram dois PDFs.
        return Cache::lock('ficha-marca-pdf:'.$p->id, 150)->block(60, function () use ($p, $dono, $marca) {
            $p->refresh();
            if (($feito = $this->arquivo($p, $marca)) !== null) {
                return $feito;
            }
            $cobrado = 0.0;
            if (! $this->marcas->liberada($dono) && ! $this->pago($p) && self::preco() > 0) {
                if ($this->saldo->debitar($dono, self::preco(), RelatorioPedidoService::TIPO_LANCAMENTO, 'PDF com a sua marca · pedido '.$p->id, $p) === false) {
                    throw new RuntimeException(self::SALDO);
                }
                $cobrado = self::preco();
                $p->alterarDados(fn (array $d) => array_replace($d, ['marca_pdf' => array_replace((array) ($d['marca_pdf'] ?? []), ['pago' => $cobrado])]));
            }

            try {
                $pdf = app(MotorRelatorios::class)->comMarca($p, (array) $this->marcas->paraPdf($dono));
                $caminho = 'ficha/pdfs/'.$p->id.'-marca-'.Str::random(16).'.pdf';
                if (! Storage::disk('local')->put($caminho, $pdf)) {
                    throw new RuntimeException('Não foi possível gravar o PDF com a marca.');
                }
            } catch (\Throwable $e) {
                report($e);
                if ($cobrado > 0) {
                    $this->saldo->add($dono, $cobrado, type: RelatorioPedidoService::TIPO_ESTORNO, description: 'PDF com a sua marca não saiu: pedido '.$p->id, source: $p);
                    $p->alterarDados(function (array $d) {
                        unset($d['marca_pdf']['pago']);

                        return $d;
                    });
                }

                throw new RuntimeException(self::FALHOU, 0, $e);
            }

            $antes = data_get($p->dados, 'marca_pdf.arquivo');
            $p->alterarDados(fn (array $d) => array_replace($d, ['marca_pdf' => ['arquivo' => $caminho, 'versao' => (string) ($marca['versao'] ?? ''),
                'gerado_em' => now()->toIso8601String(), 'pago' => (float) data_get($d, 'marca_pdf.pago', 0)]]));
            if (is_string($antes) && $antes !== $caminho) {
                Storage::disk('local')->delete($antes);
            }

            return $caminho;
        });
    }

    private function pago(FichaPedido $p): bool
    {
        return (float) data_get($p->dados, 'marca_pdf.pago', 0) > 0;
    }

    private function arquivo(FichaPedido $p, ?array $marca): ?string
    {
        $m = (array) data_get($p->dados, 'marca_pdf', []);

        return $marca !== null && ($m['versao'] ?? null) === (string) ($marca['versao'] ?? '') && filled($m['arquivo'] ?? null)
            && Storage::disk('local')->exists($m['arquivo']) ? (string) $m['arquivo'] : null;
    }
}
