<?php

namespace App\Console\Commands;

use App\Models\AssistentePedido;
use App\Models\EventoUso;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Apaga rastro de uso velho. O desenho (`docs/plataforma/analista-de-uso.md`) diz que o volume é o
 * único risco real de infraestrutura desta feature, e pedia decidir a retenção ANTES de ligar o
 * evento de tela. Ligou-se o evento e a decisão ficou aberta: este comando a fecha.
 *
 * 🔴 A retenção é curta DE PROPÓSITO. `eventos_uso` é navegação de pessoa nomeada, e dado pessoal
 * guardado além da utilidade vira passivo, não ativo. O que o produto precisa é do comportamento
 * recente — o classificador olha 30 dias, a derivação de desistência 7, o agregado por fonte 30.
 * Nada lê além de 180 dias, então nada além disso se perde ao apagar.
 *
 * 🔴 O estado e o parecer NÃO são podados aqui. `usuario_estados` é a memória de por onde a pessoa
 * passou (e `saiu_em` já fecha a linha), e `pareceres_uso` guarda decisão com dinheiro atrás.
 * Quem apaga esses dois é a anonimização (`LimpezaLgpdAnalista`), a pedido do titular.
 *
 * 🔴 O corte é calculado no PHP. O PostgreSQL daqui roda em America/Sao_Paulo e `criado_em` é
 * `timestamp` sem fuso gravado em UTC; comparar com `now()` do SQL erraria 3 horas.
 */
class AnalistaPodarEventosCommand extends Command
{
    protected $signature = 'analista:podar-eventos {--dias= : sobrepõe analista.eventos_retencao_dias}';

    protected $description = 'Apaga eventos_uso e assistente_pedidos mais velhos que a retenção configurada';

    /** Teto por rodada: poda é manutenção, não pode segurar o scheduler nem inchar o WAL. */
    private const LOTE = 5000;

    public function handle(): int
    {
        $dias = (int) ($this->option('dias') ?? config('analista.eventos_retencao_dias'));

        if ($dias < 1) {
            $this->error('Retenção precisa ser de pelo menos 1 dia.');

            return self::FAILURE;
        }

        $corte = CarbonImmutable::now()->subDays($dias);
        $apagados = 0;

        do {
            $n = EventoUso::where('criado_em', '<', $corte)->limit(self::LOTE)->delete();
            $apagados += $n;
        } while ($n === self::LOTE);

        $this->info("Eventos podados: {$apagados} (anteriores a {$corte->toDateString()}).");

        // Corpus do assistente: texto digitado por pessoas, mesmo mascarado. Retenção própria e IMPOSTA aqui,
        // no mesmo agendamento diário (routes/console.php). `--dias` sobrepõe só os eventos.
        // Valor inválido (0, negativo) nunca desliga a poda: vale o mínimo de 1 dia.
        $corteP = CarbonImmutable::now()->subDays(max(1, (int) config('assistente.pedidos_retencao_dias', 180)));
        $podados = 0;
        do {
            $n = AssistentePedido::where('created_at', '<', $corteP)->limit(self::LOTE)->delete();
            $podados += $n;
        } while ($n === self::LOTE);
        $this->info("Pedidos do assistente podados: {$podados} (anteriores a {$corteP->toDateString()}).");

        return self::SUCCESS;
    }
}
