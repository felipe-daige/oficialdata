<?php

namespace App\Console\Commands;

use App\Models\Alerta;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Notifications\RelatorioVigilanciaNotification;
use App\Services\Monitoramento\VigilanciaPartes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Extrato mensal da vigilância: "vigiamos X, e nada novo apareceu".
 *
 * Resolve um defeito de PERCEPÇÃO, não de funcionamento. A vigilância, funcionando bem, fica
 * calada — a maioria dos clientes não é processada em mês nenhum. Para quem paga, silêncio é
 * indistinguível de serviço parado, e o assinante cancela achando que não serve.
 *
 * Três regras que definem o desenho:
 *
 *  1. **Mensal, não semanal.** É prova de trabalho, não fila de trabalho. Semanal viraria o
 *     e-mail rotineiro que o usuário aprende a filtrar — e o filtro pegaria junto o alerta real,
 *     que é o único que não pode ser perdido.
 *  2. **Só quando NADA foi encontrado no período.** Se um processo novo apareceu, o alerta alto já
 *     provou o serviço; mandar "nada novo" no mesmo mês diria o contrário do que aconteceu.
 *  3. **Um e-mail por usuário**, com todas as partes dele. Mesma regra de agrupamento do resto do
 *     monitoramento: canal silenciado é prazo perdido, então na dúvida menos e-mail.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
class EnviarRelatorioVigilanciaCommand extends Command
{
    protected $signature = 'monitoramento:relatorio-vigilancia
        {--user= : envia só para este usuário}
        {--force : ignora a cadência e não move a âncora (manual/teste)}
        {--dry-run : mostra o que enviaria, sem mandar e-mail nem marcar nada}';

    protected $description = 'Envia o extrato mensal das vigilâncias sem novidade ("nada novo")';

    public function handle(VigilanciaPartes $vigilancias): int
    {
        // Feature desligada não manda extrato de um serviço que não está rodando.
        if (! $vigilancias->habilitada()) {
            $this->info('Vigilância de partes desabilitada (config).');

            return self::SUCCESS;
        }

        $fim = now();
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $ativas = VigilanciaParte::query()
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            ->when($this->option('user'), fn ($q, $id) => $q->where('user_id', (int) $id))
            ->with(['participante', 'cliente'])
            ->get()
            ->groupBy('user_id');

        if ($ativas->isEmpty()) {
            $this->info('Nenhuma vigilância ativa.');

            return self::SUCCESS;
        }

        $enviados = 0;
        $pulados = 0;

        foreach ($ativas as $userId => $doUsuario) {
            $user = User::find((int) $userId);

            if (! $user || ! $user->alertas_monitoramento) {
                $pulados++;

                continue;
            }

            // Mensal: no máximo um a cada 25 dias (folga para o jitter do agendador, como nos
            // outros dois e-mails periódicos).
            if (! $force
                && $user->ultimo_relatorio_vigilancia_em !== null
                && $user->ultimo_relatorio_vigilancia_em->greaterThan($fim->copy()->subDays(25))) {
                $pulados++;

                continue;
            }

            $inicio = $user->ultimo_relatorio_vigilancia_em ?? $fim->copy()->subDays(30);

            // Achou processo novo na janela? Então o alerta já provou o serviço — o extrato de
            // "nada novo" seria falso, e o silêncio deste mês não precisa de explicação.
            $achouAlgo = Alerta::where('user_id', $user->id)
                ->where('tipo', 'processo_novo_contra_parte')
                ->where('created_at', '>=', $inicio)
                ->exists();

            if ($achouAlgo) {
                $pulados++;

                continue;
            }

            // Vigilância que ainda não rodou nenhuma vez não tem trabalho para provar — e um
            // extrato de zero verificações faria o oposto do que a feature existe para fazer.
            $partes = $doUsuario
                ->filter(fn (VigilanciaParte $v) => $v->varreduras_total > 0)
                ->map(fn (VigilanciaParte $v) => [
                    'nome' => $v->nomeDaParte(),
                    'tribunal' => \App\Support\Monitoramento\TribunalCnj::sigla($v->tribunal),
                    'grau' => (int) $v->grau,
                    'verificacoes' => (int) $v->varreduras_total,
                    'desde' => $v->created_at,
                    'ultima' => $v->ultima_varredura_em,
                ])
                ->values()
                ->all();

            if ($partes === []) {
                $pulados++;

                continue;
            }

            $verificacoes = array_sum(array_column($partes, 'verificacoes'));

            if ($dryRun) {
                $this->line("user {$userId}: ".count($partes)." parte(s), {$verificacoes} verificações");
                $enviados++;

                continue;
            }

            try {
                $user->notify(new RelatorioVigilanciaNotification($partes, $verificacoes, $inicio, $fim));

                if (! $force) {
                    $user->forceFill(['ultimo_relatorio_vigilancia_em' => $fim])->saveQuietly();
                }

                $enviados++;
            } catch (\Throwable $e) {
                Log::warning('Falha ao enfileirar extrato de vigilância', [
                    'user_id' => $userId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Extrato de vigilância: {$enviados} enviado(s), {$pulados} pulado(s).");

        return self::SUCCESS;
    }
}
