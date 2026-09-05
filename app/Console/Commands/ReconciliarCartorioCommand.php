<?php

namespace App\Console\Commands;

use App\Models\CartorioDocumentoPedido;
use App\Services\Consultas\Cartorio\DuvidasReconciliacaoCartorio;
use App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Fecha as dúvidas de "o cartório protocolou ou não?" que o motor não conseguiu fechar na hora.
 *
 * 🔴 **O que este comando existe para impedir.** Quando o `matric/pedido` dá `605` (timeout), o
 * motor pergunta ao `matric/lista` o que a origem registrou e decide na hora. Mas se a lista também
 * estiver muda — portal fora, login recusado, dois candidatos ambíguos —, o cliente é estornado sob
 * incerteza. Se o pedido EXISTIA, o emolumento saiu do nosso caixa e o documento fica órfão: sem
 * dono, sem rota de entrega, e sem ninguém sabendo que ele está lá. Era o único desfecho do `605`
 * que ainda custava dinheiro depois de 2026-08-21.
 *
 * **Uma chamada resolve a fila inteira.** O `matric/lista` devolve os pedidos da CONTA, não de um
 * imóvel: conferir dez dúvidas custa as mesmas R$ 0,20 de conferir uma. Por isso o sweep busca a
 * lista uma vez e casa todas as pendências contra ela.
 *
 * **Custo zero quando não há dúvida** — sem fila, sai antes de tocar na origem. É o que permite
 * agendá-lo sem queimar margem: no dia normal (nenhum `605`) ele não gasta nada.
 *
 * Desfechos por dúvida:
 *
 * 1. **Achou o protocolo** → cria o `CertidaoPedido` da etapa 2 (o documento foi pago e ainda pode
 *    ser entregue) e registra o bloqueio, que é o que impede a próxima venda do mesmo imóvel de
 *    voltar `620` faturada. ⚠️ O valor NÃO é recobrado do cliente: o estorno já aconteceu e cobrar
 *    de novo, dias depois, por algo que ele não pediu é pior que absorver o emolumento.
 * 2. **A origem respondeu e não tinha nada** → marca conferido; a tela troca "pode ter sido pedido"
 *    por "conferimos, nada foi cobrado".
 * 3. **Continua muda** → conta a tentativa. Depois de `TETO_TENTATIVAS`, desiste e a dúvida vira
 *    fila do humano, visível em `--pendentes`.
 *
 *   php artisan consulta:reconciliar-cartorio            # sweep (é o que o scheduler roda)
 *   php artisan consulta:reconciliar-cartorio --pendentes # só lista, não chama nada, não gasta
 *   php artisan consulta:reconciliar-cartorio --lote=354  # confere um lote específico
 */
class ReconciliarCartorioCommand extends Command
{
    protected $signature = 'consulta:reconciliar-cartorio'
        .' {--lote= : confere só este lote}'
        .' {--pendentes : apenas lista a fila (não chama a origem, não gasta nada)}'
        .' {--incluir-desistidas : inclui as que já bateram o teto de tentativas}';

    protected $description = 'Confere no ONR se pedidos de cartório com timeout foram protocolados';

    public function handle(
        DuvidasReconciliacaoCartorio $duvidas,
        ReconciliacaoMatriculaOnr $reconciliacao,
        FonteRegistry $registry,
    ): int {
        $fila = $duvidas->abertas(
            incluirDesistidas: $this->option('incluir-desistidas') || $this->option('pendentes'),
        );

        if ($loteId = $this->option('lote')) {
            $fila = $fila->filter(fn (array $d) => (int) $d['resultado']->consulta_lote_id === (int) $loteId);
        }

        if ($fila->isEmpty()) {
            $this->info('Nenhuma dúvida de reconciliação em aberto.');

            return self::SUCCESS;
        }

        $this->listar($fila, $duvidas);

        if ($this->option('pendentes')) {
            return self::SUCCESS;
        }

        // A credencial é a mesma para toda a fila (conta única do OficialData no portal): pega de
        // qualquer fonte reconciliável.
        $fonte = $registry->get($fila->first()['fonte']);
        $credencial = $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte
            ? $fonte->credencialParaReconciliacao()
            : [];

        if ($credencial === []) {
            $this->error('Sem credencial do RI Digital configurada — nada foi conferido.');

            return self::FAILURE;
        }

        $this->warn('⚠️  1 chamada PAGA (~R$ 0,20) ao `matric/lista`. NÃO protocola pedido e NÃO '
            .'gasta emolumento — a mesma chamada confere a fila inteira.');

        [$respondeu, $pedidos] = $reconciliacao->listaDaConta($credencial);

        if (! $respondeu) {
            $this->error('A origem não respondeu. Nenhuma dúvida foi encerrada; as tentativas foram contadas.');
            $fila->each(fn (array $d) => $duvidas->registrarTentativa($d['resultado'], $d['fonte'], conferido: false));

            return self::FAILURE;
        }

        $achados = 0;
        $limpos = 0;

        foreach ($fila as $duvida) {
            $imovel = $duvidas->imovelDe($duvida['resultado']);

            if ($imovel === []) {
                // Lote anterior a 2026-08-21 (sem `imovel_*` no contexto): não há o que casar. Conta
                // a tentativa para que ele caminhe até a fila do humano em vez de ser reprocessado
                // para sempre.
                $duvidas->registrarTentativa($duvida['resultado'], $duvida['fonte'], conferido: false);

                continue;
            }

            $protocolo = $reconciliacao->casarNaLista(
                $imovel,
                $pedidos,
                // Janela do dia do PEDIDO, não de hoje: a dúvida pode ser de dias atrás.
                $duvida['resultado']->consultado_em,
            );

            if ($protocolo === null) {
                $duvidas->registrarTentativa($duvida['resultado'], $duvida['fonte'], conferido: true);
                $limpos++;

                continue;
            }

            $this->recuperar($duvida, $imovel, $protocolo, $registry);
            $duvidas->registrarTentativa($duvida['resultado'], $duvida['fonte'], conferido: true);
            $achados++;
        }

        $this->newLine();
        $this->info("Conferidas: {$fila->count()} · pedidos recuperados: {$achados} · confirmadas sem protocolo: {$limpos}");

        if ($achados > 0) {
            $this->warn('🔴 Documento PAGO recuperado. O cliente já foi estornado e NÃO será '
                .'recobrado — a entrega segue pela etapa 2 e o emolumento fica por nossa conta.');
        }

        return self::SUCCESS;
    }

    /**
     * Um pedido pago apareceu. Cria a máquina de estados da etapa 2 e registra o bloqueio.
     *
     * @param  array{resultado: \App\Models\ConsultaResultado, fonte: string, tentativas: int, desistiu: bool}  $duvida
     */
    private function recuperar(array $duvida, array $imovel, string $protocolo, FonteRegistry $registry): void
    {
        $resultado = $duvida['resultado'];
        $fonte = $registry->get($duvida['fonte']);

        $this->line("   ✓ recuperado: {$protocolo} (lote #{$resultado->consulta_lote_id})");

        Log::warning('Pedido de cartório recuperado pelo sweep de reconciliação', [
            'lote' => $resultado->consulta_lote_id,
            'fonte' => $duvida['fonte'],
            'protocolo' => $protocolo,
        ]);

        if (! $fonte instanceof FonteDuasEtapas) {
            return;
        }

        // ⚠️ `criar()` chama `contextoPedido()`, que RECOTA o emolumento (cascata de postbacks no
        // portal). Normalmente é leitura de cache — a cotação da venda dura 7 dias e a recuperação
        // acontece no mesmo dia. Quando o cache está frio E o portal lento, este trecho leva
        // dezenas de segundos; é aceitável porque recuperação é evento raro e o `withoutOverlapping`
        // do scheduler impede que dois sweeps se empilhem.

        $contexto = (array) (((array) $resultado->resultado_dados)['_alvo_contexto'] ?? []);
        $alvoTipo = $resultado->participante_id !== null ? 'participante' : 'cliente';
        $alvoId = (int) ($resultado->participante_id ?? $resultado->cliente_id);

        try {
            app(CertidaoPedidoService::class)->criar(
                $fonte,
                $contexto,
                ['numero_pedido' => $protocolo],
                (int) $resultado->lote->user_id,
                $alvoTipo,
                $alvoId,
                (string) ($contexto['documento'] ?? ''),
                (int) $resultado->consulta_lote_id,
            );
        } catch (\Throwable $e) {
            // O pedido já foi achado e logado: falhar aqui não pode apagar essa descoberta, que é a
            // informação cara. O admin ainda tem o protocolo no log e na saída acima.
            report($e);
            $this->warn("   ⚠️  protocolo {$protocolo} achado, mas a etapa 2 não pôde ser agendada — ver log.");

            app(RegistroPedidosCartorio::class)->registrar(
                $duvida['fonte'],
                $imovel,
                (int) $resultado->lote->user_id,
                CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
                $protocolo,
                (int) $resultado->consulta_lote_id,
            );
        }
    }

    private function listar($fila, DuvidasReconciliacaoCartorio $duvidas): void
    {
        $this->newLine();
        $this->line('=== '.$fila->count().' dúvida(s) de reconciliação ===');

        foreach ($fila as $d) {
            $imovel = $duvidas->imovelDe($d['resultado']);
            $this->line(sprintf(
                '   lote #%-5s %-24s tentativas=%d%s  %s',
                $d['resultado']->consulta_lote_id,
                $d['fonte'],
                $d['tentativas'],
                $d['desistiu'] ? ' [DESISTIU — conferir à mão]' : '',
                $imovel === []
                    ? 'sem identificadores do imóvel (lote anterior a 2026-08-21) — conferir no portal'
                    : sprintf('matrícula %s, %sº RI de %s/%s',
                        $imovel['matricula'], $imovel['cartorio'],
                        $imovel['municipio'] ?? '?', $imovel['uf'] ?? '?'),
            ));
        }
    }
}
