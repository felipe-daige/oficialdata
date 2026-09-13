<?php

namespace App\Services\Consultas\Credito;

use App\Models\ProvedorPedidoRepresado;
use App\Models\User;
use App\Notifications\EmissaoRepresadaNotification;
use App\Notifications\SaldoProvedorEsgotadoAdmin;
use App\Services\Consultas\Credito\Contracts\ExecutorRepresado;
use App\Support\Mail\DestinatarioConsulta;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * A fila de pedidos represados por falta de crédito nosso no provedor: represa, avisa e reprocessa.
 *
 * Duas regras de dinheiro governam tudo aqui, e as duas nasceram da medição de 2026-08-10:
 *
 * 1. **Represar é seguro porque a origem declara que não descontou.** O `620` de saldo insuficiente
 *    vem acompanhado de *"Não ocorreu nenhum desconto de créditos da sua conta"*. Sem essa garantia
 *    explícita, reenfileirar seria apostar que o pedido não foi parcialmente cobrado.
 *
 * 2. **Uma falha de crédito interrompe a rodada inteira.** Cada tentativa de `matric/pedido` custa
 *    R$ 0,28 à InfoSimples mesmo devolvendo "sem saldo". Processar 40 pedidos represados com o
 *    portal ainda vazio custaria R$ 11,20 para não emitir nada. Ao primeiro "sem crédito" o
 *    processamento para e devolve o resto para a fila.
 */
class FilaCreditoService
{
    /** @var array<string, ExecutorRepresado> */
    private array $executores = [];

    public function __construct(
        private SaldoProvedorDetector $detector,
        RiDigitalExecutor $riDigital,
    ) {
        // Registro explícito: um provedor novo entra aqui e ganha fila, tela e botão de graça.
        $this->registrar($riDigital);
    }

    public function registrar(ExecutorRepresado $executor): void
    {
        $this->executores[$executor->provedor()] = $executor;
    }

    public function executorDe(string $provedor): ?ExecutorRepresado
    {
        return $this->executores[$provedor] ?? null;
    }

    /** @return array<string, ExecutorRepresado> */
    public function executores(): array
    {
        return $this->executores;
    }

    /**
     * Saldo do provedor, com a hora em que foi consultado. **Cada consulta à origem custa ~R$ 0,20**
     * (`info-conta`), então a leitura é CACHEADA e a atualização é um ato explícito.
     *
     * 🔴 Motivo: o painel do admin chamava `saldoDisponivel()` a cada `index()` — abrir a tela dez
     * vezes num dia de fila cheia custava R$ 2,00 sem ninguém perceber, e recarregar por reflexo é
     * exatamente o que se faz quando se está esperando um depósito cair. Agora a tela mostra a
     * última leitura com a idade dela, e quem quer o número novo aperta o botão.
     *
     * `valor` null = provedor não expõe saldo (conta corporativa) OU a consulta falhou; nos dois
     * casos a tela diz "não informado" em vez de "R$ 0,00", que faria o admin achar que o depósito
     * não caiu.
     *
     * @return array{valor: ?float, em: ?\Carbon\CarbonInterface}
     */
    public function saldoCacheado(string $provedor): array
    {
        $guardado = Cache::get("credito:saldo:{$provedor}");

        if (! is_array($guardado)) {
            return ['valor' => null, 'em' => null];
        }

        return [
            'valor' => $guardado['valor'] ?? null,
            'em' => isset($guardado['em']) ? \Carbon\CarbonImmutable::parse($guardado['em']) : null,
        ];
    }

    /**
     * Consulta o saldo NA ORIGEM e guarda a leitura. **Custa ~R$ 0,20** — só a partir de ato
     * explícito (botão do admin) ou de decisão que vale o preço (represar um pedido).
     *
     * @return array{valor: ?float, em: ?\Carbon\CarbonInterface}
     */
    public function consultarSaldo(string $provedor): array
    {
        $executor = $this->executorDe($provedor);

        if ($executor === null) {
            return ['valor' => null, 'em' => null];
        }

        $chave = "credito:saldo:{$provedor}";

        try {
            $valor = $executor->saldoDisponivel();
        } catch (\Throwable $e) {
            Log::warning('Falha ao consultar saldo do provedor', ['provedor' => $provedor, 'erro' => $e->getMessage()]);

            return ['valor' => null, 'em' => null];
        }

        $agora = now();
        // TTL curto: o número envelhece a cada pedido protocolado, e é justamente durante a fila
        // (quando o admin acabou de depositar) que ele precisa ser confiável.
        Cache::put($chave, ['valor' => $valor, 'em' => $agora->toIso8601String()], now()->addMinutes(15));

        return ['valor' => $valor, 'em' => $agora];
    }

    /**
     * Guarda o pedido que não pôde ser protocolado por falta de crédito e avisa os dois lados.
     *
     * O usuário precisa saber que o pedido dele está de pé (senão refaz, e cada refazer custa outra
     * chamada paga); o admin precisa saber que o caixa do portal acabou, porque é a única pessoa
     * que pode resolver.
     */
    public function represar(
        string $provedor,
        string $operacao,
        User $user,
        array $payload,
        string $descricao,
        float $custoEstimado = 0.0,
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
    ): ProvedorPedidoRepresado {
        // Credencial não entra no payload nem por acidente: o executor a lê da config na execução.
        $payload = array_diff_key($payload, array_flip(['email', 'senha', 'token', 'tipo_login', 'pkcs12_cert', 'pkcs12_pass']));

        $pedido = ProvedorPedidoRepresado::create([
            'provedor' => $provedor,
            'operacao' => $operacao,
            'user_id' => $user->id,
            'referencia_tipo' => $referenciaTipo,
            'referencia_id' => $referenciaId,
            'payload' => $payload,
            'descricao' => $descricao,
            'custo_estimado' => $custoEstimado,
            'status' => ProvedorPedidoRepresado::STATUS_AGUARDANDO,
        ]);

        $this->avisarUsuario($pedido);
        $this->avisarAdmins($provedor);

        return $pedido;
    }

    /**
     * Processa a fila de um provedor. Chamado pelo botão do admin depois do depósito.
     *
     * @return array{processados:int,concluidos:int,falhas:int,parou_por_credito:bool}
     */
    public function processar(string $provedor, int $limite = 50): array
    {
        $executor = $this->executorDe($provedor);

        if (! $executor) {
            return ['processados' => 0, 'concluidos' => 0, 'falhas' => 0, 'parou_por_credito' => false];
        }

        $resumo = ['processados' => 0, 'concluidos' => 0, 'falhas' => 0, 'parou_por_credito' => false];

        $pendentes = ProvedorPedidoRepresado::query()
            ->doProvedor($provedor)
            ->aguardando()
            ->orderBy('id')
            ->limit($limite)
            ->get();

        foreach ($pendentes as $pedido) {
            if (! $this->reservar($pedido)) {
                // Outra rodada pegou este pedido primeiro (dois admins, dois cliques).
                continue;
            }

            $resumo['processados']++;
            $resposta = $executor->executar($pedido);

            if ($this->detector->ficouSemCredito($resposta)) {
                // Devolve para a fila e PARA: continuar só queimaria chamada paga por pedido.
                $pedido->update([
                    'status' => ProvedorPedidoRepresado::STATUS_AGUARDANDO,
                    'tentativas' => $pedido->tentativas + 1,
                    'ultimo_codigo' => $resposta->httpCode,
                    'ultima_mensagem' => $resposta->mensagem,
                ]);

                $resumo['parou_por_credito'] = true;
                $this->avisarAdmins($provedor, forcar: true);

                break;
            }

            $numero = $executor->numeroPedidoDe($resposta);

            if ($numero !== null) {
                $pedido->update([
                    'status' => ProvedorPedidoRepresado::STATUS_CONCLUIDO,
                    'tentativas' => $pedido->tentativas + 1,
                    'numero_pedido' => $numero,
                    'ultimo_codigo' => $resposta->httpCode,
                    'ultima_mensagem' => $resposta->mensagem,
                    'processado_em' => now(),
                ]);

                $resumo['concluidos']++;

                continue;
            }

            // Nem crédito nem protocolo: é falha do pedido em si (matrícula inexistente, cartório
            // sem o serviço). Reprocessar não muda nada e custa — vai para `falhou` e espera humano.
            $pedido->update([
                'status' => ProvedorPedidoRepresado::STATUS_FALHOU,
                'tentativas' => $pedido->tentativas + 1,
                'ultimo_codigo' => $resposta->httpCode,
                'ultima_mensagem' => $resposta->mensagem,
                'processado_em' => now(),
            ]);

            $resumo['falhas']++;
        }

        return $resumo;
    }

    /**
     * Marca o pedido como em processamento sob condição de status — a trava contra dois cliques
     * simultâneos no botão do admin protocolarem o mesmo pedido duas vezes (dois emolumentos).
     */
    private function reservar(ProvedorPedidoRepresado $pedido): bool
    {
        if ($pedido->jaProtocolado()) {
            return false;
        }

        $reservados = DB::table($pedido->getTable())
            ->where('id', $pedido->id)
            ->where('status', ProvedorPedidoRepresado::STATUS_AGUARDANDO)
            ->whereNull('numero_pedido')
            ->update([
                'status' => ProvedorPedidoRepresado::STATUS_PROCESSANDO,
                'updated_at' => now(),
            ]);

        if ($reservados !== 1) {
            return false;
        }

        // Reserva foi por query crua (é o que dá atomicidade); sem este refresh o modelo em memória
        // segue com o status antigo e o `update()` seguinte enxerga "aguardando_credito" como valor
        // inalterado — não grava nada, e o pedido fica preso em `processando`, fora do scope da
        // fila, para sempre. O teste de "para no primeiro sem-crédito" existe por causa disso.
        $pedido->refresh();

        return true;
    }

    private function avisarUsuario(ProvedorPedidoRepresado $pedido): void
    {
        try {
            // Quem pediu, não o dono da conta: num assento os dois são pessoas diferentes.
            $destinatario = $pedido->referencia_tipo === 'consulta_lote'
                ? DestinatarioConsulta::doLote($pedido->referencia_id, $pedido->user)
                : $pedido->user;
            $destinatario?->notify(new EmissaoRepresadaNotification($pedido->descricao ?? ''));
            $pedido->update(['notificado_usuario_em' => now()]);
        } catch (\Throwable $e) {
            // Aviso não pode derrubar o represamento: sem a linha na fila o pedido some de vez.
            Log::warning('Falha ao avisar usuário de emissão represada', [
                'pedido_id' => $pedido->id, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Avisa os admins que o crédito do provedor acabou — no máximo uma vez a cada 6 horas por
     * provedor. Sem a janela, uma fila de 30 pedidos represados vira 30 e-mails idênticos e o
     * próximo aviso real é ignorado.
     */
    private function avisarAdmins(string $provedor, bool $forcar = false): void
    {
        $chave = "credito-esgotado-avisado:{$provedor}";

        if (! $forcar && Cache::get($chave)) {
            return;
        }

        try {
            $admins = User::query()->where('is_admin', true)->get();

            if ($admins->isEmpty()) {
                return;
            }

            $aguardando = ProvedorPedidoRepresado::doProvedor($provedor)->aguardando();

            Notification::send($admins, new SaldoProvedorEsgotadoAdmin(
                provedor: $provedor,
                pedidosNaFila: (clone $aguardando)->count(),
                custoEstimado: (float) (clone $aguardando)->sum('custo_estimado'),
            ));

            Cache::put($chave, true, now()->addHours(6));
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admins de crédito esgotado', [
                'provedor' => $provedor, 'erro' => $e->getMessage(),
            ]);
        }
    }
}
