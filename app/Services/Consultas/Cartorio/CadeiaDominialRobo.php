<?php

namespace App\Services\Consultas\Cartorio;

use App\Jobs\AvisarPortaAdminJob;
use App\Models\CertidaoPedido;
use App\Notifications\CadeiaDominialOrcamentoNotification;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Os três passos da cadeia dominial que falam com o robô `rpa-onr`: pedido a R$ 0, leitura do
 * orçamento no carrinho e a QUITAÇÃO (o único ato pago). Estados e transições são do
 * {@see OrcamentoCadeiaDominial}; aqui só se traduz a resposta do robô.
 *
 * 🔴 Regra da quitação: só QUITADO (créditos caíram exatamente o valor) segue; RECUSADO_SEM_ATO
 * devolve; NAO_PRONTO tenta de novo (créditos curtos devolvem, como manda o contrato); QUALQUER outra
 * resposta, inclusive exceção ou timeout HTTP, é conferência humana, sem repetir e sem devolver.
 */
class CadeiaDominialRobo
{
    public const MAX_TENTATIVAS_PEDIDO = 3;

    public const MAX_TENTATIVAS_QUITAR = 8;

    /** Leituras seguidas do carrinho sem achar o pedido (a cada 30 min) antes de avisar o admin. */
    public const AVISO_CARRINHO_DESCONHECIDO = 4;

    /** Acima da soma dos timeouts (autorização + 360 s do robô): reserva mais velha = processo morto. */
    public const RESERVA_MINUTOS = 20;

    public function __construct(private RpaClient $rpa, private OrcamentoCadeiaDominial $orcamento) {}

    public function pedir(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        $c = (array) $p->correlacao;
        if ($p->estado !== OrcamentoCadeiaDominial::COTANDO || isset($c['numero_pedido']) || ($c['cadeia_conferencia_humana'] ?? false)) {
            return;
        }
        $this->contar($p, 'pedido_tentativas');
        if (! app(AutorizacaoAtoPago::class)->autorizar('cadeia-pedido', $c['chave_pedido'], $p->consulta_lote_id, 0.0)) {
            $this->falhaPedido($p, 'sem autorização da produção');

            return;
        }
        $i = (array) ($p->alvo_contexto['imovel'] ?? []);
        $r = $this->rpa->riCadeiaPedido(['chave_idempotencia' => $c['chave_pedido'], 'finalidade' => $c['finalidade'],
            'uf' => $i['uf'] ?? '', 'municipio' => $i['municipio'] ?? '', 'cartorio' => $i['cartorio'] ?? 0, 'matricula' => $i['matricula'] ?? '']);
        $estado = (string) ($r['estado'] ?? 'FALHA');

        match (true) {
            in_array($estado, ['PROTOCOLADO', 'JA_EXISTE'], true) && is_string($r['protocolo'] ?? null) => $this->orcamento->registrarProtocolo($p, $r['protocolo']),
            $estado === 'TIPO_INDISPONIVEL' => $this->orcamento->expirar($p,
                'Este cartório não oferece a certidão de cadeia dominial pelo RI Digital. Nada foi cobrado.'),
            in_array($estado, ['AMBIGUO', 'CHAVE_DIVERGENTE', 'COTACAO_DIVERGENTE'], true) => $this->humano($p, $r, 'pedido R$ 0'),
            default => $this->falhaPedido($p, $estado.' '.($r['motivo'] ?? $r['codigo'] ?? '')),
        };
    }

    /** Orçamento informado? Lê o carrinho UMA vez por pedido em `orcamento`; só "Gerar Pagamento". */
    public function conferirCarrinho(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        $c = (array) $p->correlacao;
        if ($p->estado !== OrcamentoCadeiaDominial::COTANDO || ! isset($c['numero_pedido'])) {
            return;
        }
        $r = $this->rpa->riCadeiaCarrinho(['protocolo' => $c['numero_pedido'], 'matricula' => (string) ($p->alvo_contexto['imovel']['matricula'] ?? '')]);
        $estado = (string) ($r['estado'] ?? 'FALHA');
        if ($estado === 'ORCADO' && is_numeric($r['valor'] ?? null) && is_string($r['orcado_em'] ?? null)) {
            $this->orcamento->registrarOrcamento($p, (float) $r['valor'], Carbon::parse($r['orcado_em']));
            $this->avisar($p->fresh(), 'orcado');
        } elseif ($estado === 'CANCELADO') {
            $this->orcamento->expirar($p, 'O cartório cancelou o pedido. Nada foi cobrado.');
        } elseif ($estado === 'AGUARDANDO_CARTORIO') {
            $this->marcar($p, ['carrinho_sem_leitura' => 0]);
        } else {
            $this->leituraSemPedido($p, $estado, (string) ($r['status'] ?? $r['motivo'] ?? $r['codigo'] ?? ''));
        }
    }

    /**
     * Carrinho que não acha o pedido nunca fica em silêncio: o #181 (Limeira, 08 a 10/12/2026) passou 126
     * leituras em "0 linhas", só no log, com o orçamento do cartório esperando. Avisa o admin uma vez.
     */
    private function leituraSemPedido(CertidaoPedido $p, string $estado, string $status): void
    {
        Log::warning('Cadeia dominial: carrinho sem leitura do pedido', ['pedido' => $p->id, 'estado' => $estado, 'status' => $status]);
        $vezes = $this->contar($p, 'carrinho_sem_leitura');
        if ($vezes === self::AVISO_CARRINHO_DESCONHECIDO) {
            $this->admin("Cadeia dominial #{$p->id}: {$vezes} leituras seguidas do carrinho sem achar o pedido "
                .($p->correlacao['numero_pedido'] ?? '')." ({$estado} {$status}). Conferir no RI Digital se o cartório já orçou.");
        }
    }

    public function quitar(CertidaoPedido $pedido): void
    {
        // 🔴 Reserva atômica (revisão de 24/11): a fila `rpa` tem 3 workers, e dois jobs do mesmo pedido em voo
        // podiam estornar num e pagar no outro. Só um passa daqui por vez.
        $reserva = $this->reservarQuitacao($pedido);
        if ($reserva === null) {
            return;
        }
        [$p, $tentativas] = $reserva;
        try {
            $this->quitarReservado($p, $tentativas);
        } finally {
            $this->marcar($p, ['quitar_em_voo' => null]);
        }
    }

    /** @return array{0: CertidaoPedido, 1: int}|null */
    private function reservarQuitacao(CertidaoPedido $pedido): ?array
    {
        $velha = false;
        $r = DB::transaction(function () use ($pedido, &$velha) {
            $x = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->first();
            $c = (array) $x->correlacao;
            if ($x->estado !== OrcamentoCadeiaDominial::QUITANDO || ($c['cadeia_conferencia_humana'] ?? false)) {
                return null;
            }
            if (isset($c['quitar_em_voo'])) {
                // Reserva que sobreviveu a um processo morto: pode ter clicado. Não se repete.
                $velha = now()->gte(Carbon::parse($c['quitar_em_voo'])->addMinutes(self::RESERVA_MINUTOS));

                return null;
            }
            $c['quitar_em_voo'] = now()->toIso8601String();
            $c['quitar_proxima_em'] = null;
            $c['quitar_tentativas'] = (int) ($c['quitar_tentativas'] ?? 0) + 1;
            $x->update(['correlacao' => $c]);

            return [$x, $c['quitar_tentativas']];
        });
        if ($velha) {
            $this->humano($pedido->fresh(), ['estado' => 'RESERVA_VELHA', 'motivo' => 'quitação anterior não terminou'], 'quitação');
        }

        return $r;
    }

    private function quitarReservado(CertidaoPedido $p, int $tentativas): void
    {
        $c = (array) $p->correlacao;
        $valor = (float) ($c['orcamento']['emolumento'] ?? 0);
        // Autorização ANTES da chamada. Sem ela o robô recusa sem clicar, e o pedido segue esperando.
        if (! app(AutorizacaoAtoPago::class)->autorizar('cadeia-quitar', $c['chave_quitar'], $p->consulta_lote_id, $valor)) {
            $this->reagendar($p, $tentativas, 'sem autorização da produção');

            return;
        }

        try {
            $r = $this->rpa->riCadeiaQuitar(['chave_idempotencia' => $c['chave_quitar'], 'protocolo' => $c['numero_pedido'] ?? '',
                'matricula' => (string) ($p->alvo_contexto['imovel']['matricula'] ?? ''), 'valor' => $valor]);
        } catch (\Throwable $e) {
            $this->humano($p, ['estado' => 'EXCECAO', 'motivo' => $e->getMessage()], 'quitação');

            return;
        }
        $estado = (string) ($r['estado'] ?? 'FALHA');
        $semAto = $estado === 'FALHA' && ($r['codigo'] ?? null) === 'RPA_NAO_CONFIGURADO';

        match (true) {
            $estado === 'QUITADO' => $this->orcamento->registrarQuitacao($p, $r) || $this->orfa($p, $r),
            $estado === 'RECUSADO_SEM_ATO' => $this->devolver($p, (string) ($r['motivo'] ?? 'carrinho divergente')),
            $estado === 'NAO_PRONTO' && ($r['motivo'] ?? null) === 'CREDITOS_INSUFICIENTES' => $this->creditosCurtos($p, $tentativas, $r),
            in_array($estado, ['NAO_PRONTO', 'NAO_AUTORIZADO', 'PROTOCOLO_DESLIGADO'], true) || $semAto => $this->reagendar($p, $tentativas, $estado.' '.($r['motivo'] ?? '')),
            default => $this->humano($p, $r, 'quitação'),
        };
    }

    /** Avisos ao cliente, uma vez por tipo e por versão do orçamento. */
    public function avisar(CertidaoPedido $p, string $tipo): void
    {
        $versao = (string) ($p->correlacao['orcamento']['versao'] ?? '');
        $marcou = DB::transaction(function () use ($p, $tipo, $versao) {
            $x = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            $c = (array) $x->correlacao;
            if (($c['avisos'][$tipo] ?? null) === $versao) {
                return false;
            }
            $c['avisos'][$tipo] = $versao;
            $x->update(['correlacao' => $c]);

            return true;
        });
        // Parceiro isento: quem avisa o cliente é o parceiro (a Ficha), não a caixa da conta parceira.
        if ($marcou && $p->user && ! isset($p->correlacao['parceiro'])) {
            try {
                $p->user->accountOwner()->notify(new CadeiaDominialOrcamentoNotification($p->id, $tipo));
            } catch (\Throwable $e) {
                Log::warning('Cadeia dominial: aviso ao cliente falhou', ['pedido' => $p->id, 'erro' => $e->getMessage()]);
            }
        }
    }

    /** O cartório foi pago, mas o pedido já não estava em `quitando`: nunca em silêncio. */
    private function orfa(CertidaoPedido $p, array $r): bool
    {
        $this->marcar($p, ['quitacao_orfa' => ['estado' => 'QUITADO', 'creditos_antes' => $r['creditos_antes'] ?? null,
            'creditos_depois' => $r['creditos_depois'] ?? null, 'estado_pedido' => $p->fresh()->estado, 'em' => now()->toIso8601String()]]);
        $this->admin("URGENTE: cadeia dominial #{$p->id}: o RI Digital DEBITOU o emolumento, mas o pedido estava em "
            .$p->fresh()->estado.'. Conferir estorno ao cliente e a emissão no cartório.');

        return true;
    }

    private function devolver(CertidaoPedido $p, string $motivo): void
    {
        $this->orcamento->estornarSemAto($p, $motivo);
        $this->admin("Cadeia dominial #{$p->id}: quitação NÃO feita ({$motivo}). Valor devolvido ao cliente, nada pago ao cartório.");
    }

    /**
     * Créditos ONR abaixo do emolumento: o cliente já aprovou e pagou, então o pedido ESPERA a recarga até o
     * prazo do orçamento (fila, não recusa) e o admin é avisado uma vez. Antes devolvia na hora e o cliente
     * perdia o orçamento do cartório.
     */
    private function creditosCurtos(CertidaoPedido $p, int $tentativas, array $r): void
    {
        $c = (array) $p->fresh()->correlacao;
        if (! ($c['creditos_curtos_avisado'] ?? false)) {
            $this->marcar($p, ['creditos_curtos_avisado' => true]);
            $vence = isset($c['orcamento']['vence_em'])
                ? Carbon::parse($c['orcamento']['vence_em'])->timezone('America/Sao_Paulo')->format('d/m H:i') : '?';
            $this->admin("URGENTE: cadeia dominial #{$p->id} aprovada e paga pelo cliente, mas os créditos ONR (R$ "
                .number_format((float) ($r['creditos_antes'] ?? 0), 2, ',', '.').') não cobrem o emolumento de R$ '
                .number_format((float) ($c['orcamento']['emolumento'] ?? 0), 2, ',', '.')
                .". Comprar créditos até {$vence}: o robô tenta de novo a cada 15 min; no prazo, devolve ao cliente.");
        }
        $this->reagendar($p, $tentativas, 'CREDITOS_INSUFICIENTES', semTeto: true);
    }

    private function reagendar(CertidaoPedido $p, int $tentativas, string $motivo, bool $semTeto = false): void
    {
        $vence = $p->correlacao['orcamento']['vence_em'] ?? null;
        if ((! $semTeto && $tentativas >= self::MAX_TENTATIVAS_QUITAR) || ($vence !== null && now()->gte(Carbon::parse($vence)))) {
            $this->devolver($p, "sem quitar até o prazo ({$motivo})");

            return;
        }
        $this->marcar($p, ['quitar_proxima_em' => now()->addMinutes(15)->toIso8601String(), 'quitar_ultimo_motivo' => trim($motivo)]);
    }

    private function falhaPedido(CertidaoPedido $p, string $motivo): void
    {
        if ((int) ($p->fresh()->correlacao['pedido_tentativas'] ?? 0) >= self::MAX_TENTATIVAS_PEDIDO) {
            $this->orcamento->expirar($p, 'Não conseguimos registrar o pedido no cartório. Nada foi cobrado; tente de novo mais tarde.');
            $this->admin("Cadeia dominial #{$p->id}: pedido R$ 0 não saiu ({$motivo}). Encerrado sem cobrança.");

            return;
        }
        $this->marcar($p, ['pedido_ultimo_motivo' => trim($motivo)]);
    }

    private function humano(CertidaoPedido $p, array $r, string $etapa): void
    {
        $this->orcamento->marcarConferenciaHumana($p, $r);
        $this->admin("URGENTE: cadeia dominial #{$p->id} ({$etapa}): resposta {$r['estado']} sem prova. NÃO repetir, NÃO devolver: conferir no RI Digital. "
            .trim((string) ($r['motivo'] ?? '')));
    }

    private function admin(string $texto): void
    {
        Log::critical($texto);
        try {
            AvisarPortaAdminJob::dispatch($texto);
        } catch (\Throwable) {
            // o log crítico já registrou
        }
    }

    private function contar(CertidaoPedido $p, string $campo): int
    {
        return DB::transaction(function () use ($p, $campo) {
            $x = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            $c = (array) $x->correlacao;
            $c[$campo] = (int) ($c[$campo] ?? 0) + 1;
            $x->update(['correlacao' => $c]);

            return $c[$campo];
        });
    }

    private function marcar(CertidaoPedido $p, array $campos): void
    {
        DB::transaction(function () use ($p, $campos) {
            $x = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            $x->update(['correlacao' => array_replace((array) $x->correlacao, $campos)]);
        });
    }
}
