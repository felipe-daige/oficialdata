<?php

namespace App\Console\Commands;

use App\Notifications\RpaCanarioQuebrouAdmin;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Rpa\CndtDisponibilidade;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Canário da camada RPA — roda agendado e valida a FORMA do retorno de cada portal, nunca o valor.
 *
 * Por que existe: o layout dessas origens quebra sem aviso e sem changelog (§4 dos docs de alvo).
 * Sem canário, quem descobre a mudança é o cliente — depois de o custo (emolumento no ONR, OCR na
 * CNDT) já ter saído. Com canário, descobrimos de graça, antes.
 *
 * 🔴 **Custo: R$ 0 por corrida, em todo alvo.** Nenhum canário faz login, protocola ou emite: abre
 * a tela PÚBLICA e confere que os campos de que o fluxo depende continuam existindo, com o atributo
 * que a medição registrou.
 *
 * Alvos: `onr` (ONR / RI Digital) e `cndt` (TST). `--alvo=all` (padrão) roda os dois; a falha de um
 * não impede o outro, e o exit code é a pior das corridas.
 */
class RpaCanarioCommand extends Command
{
    protected $signature = 'rpa:canario
                            {--alvo=all : onr | cndt | all}
                            {--json : devolve o retorno cru do container}
                            {--sem-aviso : não notifica o admin, só reporta na saída}';

    protected $description = 'Valida a FORMA dos portais do RPA (ONR, CNDT). Não loga, não protocola, não emite. R$ 0';

    /**
     * alvo => rótulo humano.
     *
     * ⚠️ Os dois alvos falam com origens diferentes desde 2026-09-05: o `onr` passa pelo contêiner
     * de RPA, o `cndt` vai por HTTP direto ({@see CndtOrigem}) porque o TST virou API JSON. Quem
     * roteia é {@see self::correr()} — não presumir `RpaClient` para todo alvo.
     */
    private const ALVOS = [
        'onr' => 'ONR / RI Digital',
        'cndt' => 'CNDT / TST',
    ];

    public function handle(RpaClient $rpa): int
    {
        if (! config('rpa.canario.ativo', true)) {
            $this->comment('Canário desligado em config("rpa.canario.ativo").');

            return self::SUCCESS;
        }

        $pedido = (string) $this->option('alvo');
        $alvos = $pedido === 'all' ? array_keys(self::ALVOS) : array_filter([$pedido], fn ($a) => isset(self::ALVOS[$a]));

        if ($alvos === []) {
            $this->error("Alvo inválido: {$pedido}. Use onr | cndt | all.");

            return self::INVALID;
        }

        $pior = self::SUCCESS;

        foreach ($alvos as $alvo) {
            $rotulo = self::ALVOS[$alvo];
            $this->line("── {$rotulo} ──");

            // O canário do ONR precisa do contêiner e do token; o da CNDT não — barrar os dois por
            // falta de `RPA_TOKEN` deixaria a origem que mais muda sem vigilância nenhuma.
            if ($alvo === 'onr' && ! $rpa->configurado()) {
                $this->warn('RPA_TOKEN ausente — canário do ONR não roda. Isto não é falha do portal.');

                continue;
            }

            $resultado = $alvo === 'cndt' ? (new CndtOrigem)->canario() : $rpa->canario();
            $estado = EstadoLeitura::de($resultado['estado'] ?? null);

            if ($this->option('json')) {
                $this->line((string) json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } else {
                $this->tabela($resultado);
            }

            if ($estado === EstadoLeitura::SUCESSO) {
                // 🔴 Corrida verde REAPROVA a fonte, e não só imprime bonito. O disjuntor vence em
                // 10 min mas o streak dura 180: sem zerar aqui, a fonte voltava ao catálogo com 3
                // falhas já contadas e a primeira intercorrência seguinte a derrubava de novo. A
                // corrida é uma ida real à origem, custo R$ 0 — é prova de que ela responde.
                if ($alvo === 'cndt') {
                    (new CndtDisponibilidade)->registrarSucesso();
                }

                $this->info("Forma OK — seletores {$this->valor($resultado, 'versaoSeletores')}, custo R$ 0.");

                continue;
            }

            $quebradas = (array) ($resultado['quebradas'] ?? []);
            $codigo = (string) ($resultado['codigo'] ?? 'DESCONHECIDO');

            Log::warning('Canário do RPA acusou quebra', [
                'alvo' => $alvo,
                'codigo' => $codigo,
                'quebradas' => $quebradas,
                'versao_seletores' => $resultado['versaoSeletores'] ?? null,
            ]);

            $this->error("Canário FALHOU ({$codigo}): ".(implode(', ', $quebradas) ?: ($resultado['mensagem'] ?? 'sem detalhe')));

            // 🔴 CNDT: a FORMA reprovou (contrato da origem mudou, reCAPTCHA no lugar do desafio) →
            // degrada a fonte JÁ, sem esperar 3 consultas pagas baterem no mesmo contrato quebrado.
            // Volta sozinha quando a janela do disjuntor vence e a próxima consulta/canário reaprova.
            // Sem fallback automático para a revenda (decisão: custa ~16× no pico).
            //
            // 🔴 Falha de ACESSO NÃO abre na primeira, e esta distinção é a correção de 2026-09-07:
            // rodando de 10 em 10 min, cada nó ruim do proxy tirava a CNDT do catálogo por 10 min
            // com o portal intacto. Acesso vai para o STREAK (`RPA_CNDT_FALHAS_PARA_ABRIR`), que é
            // o mesmo tratamento que o provider já dava à mesma falha vinda de uma consulta real.
            $avisar = true;

            if ($alvo === 'cndt') {
                $disjuntor = new CndtDisponibilidade;

                $forma = in_array($codigo, CndtDisponibilidade::CODIGOS_LAYOUT, true);

                $abriu = $forma
                    ? $disjuntor->registrarCanarioReprovado($codigo)
                    : $disjuntor->registrarFalha($codigo);

                $this->comment($abriu
                    ? 'Disjuntor da CNDT ABERTO — a fonte sai do catálogo até reaprovar.'
                    : 'Disjuntor da CNDT segue fechado — falha transitória conta para o streak ('
                        .$disjuntor->falhasSeguidas().' de '.config('rpa.cndt.falhas_para_abrir', 3).').');

                // Enquanto a fonte continua vendendo, não há o que o operador faça — e o canário
                // roda de 10 em 10 min. O log e o exit code guardam a trilha; o e-mail fica para
                // quando a fonte SAI do catálogo, que é quando existe decisão humana.
                $avisar = $abriu;
            }

            if ($avisar && ! $this->option('sem-aviso')) {
                $this->avisar($alvo, $rotulo, $codigo, $quebradas, $resultado);
            }

            $pior = self::FAILURE;
        }

        return $pior;
    }

    /** @param array<string, mixed> $resultado */
    private function tabela(array $resultado): void
    {
        $linhas = [];
        foreach ((array) ($resultado['checagens'] ?? []) as $c) {
            $linhas[] = [
                ($c['ok'] ?? false) ? 'ok' : 'QUEBROU',
                (string) ($c['nome'] ?? '?'),
                $this->escalar($c['esperado'] ?? null),
                $this->escalar($c['obtido'] ?? null),
            ];
        }

        if ($linhas === []) {
            // "container" não serve para os dois: a CNDT fala HTTP direto com o TST desde 2026-09-05,
            // e é justamente ela que cai aqui quando a origem não responde e não há forma a medir.
            $this->warn('Nenhuma checagem foi medida: '.($resultado['mensagem'] ?? 'sem mensagem'));

            return;
        }

        $this->table(['', 'Checagem', 'Esperado', 'Obtido'], $linhas);
    }

    /** @param array<string, mixed> $resultado */
    private function avisar(string $alvo, string $rotulo, string $codigo, array $quebradas, array $resultado): void
    {
        // Janela entre avisos: portal fora do ar por meio dia não pode virar 12 e-mails idênticos —
        // é assim que o operador aprende a filtrar justamente o canal do alerta real.
        $janela = (int) config('rpa.canario.janela_aviso_minutos', 360);
        $chave = "rpa:canario:aviso:{$alvo}";

        if ($janela > 0 && Cache::has($chave)) {
            $this->comment('Aviso suprimido: já houve um nas últimas '.$janela.' min.');

            return;
        }

        try {
            $admins = \App\Models\User::where('is_admin', true)->get();
            if ($admins->isEmpty()) {
                return;
            }

            Notification::send($admins, new RpaCanarioQuebrouAdmin(
                alvo: $rotulo,
                codigo: $codigo,
                quebradas: $quebradas,
                versaoSeletores: (string) ($resultado['versaoSeletores'] ?? '?'),
                comprovante: (string) (($resultado['comprovante']['imagem'] ?? null) ?? ''),
            ));

            if ($janela > 0) {
                Cache::put($chave, true, $janela * 60);
            }
        } catch (\Throwable $e) {
            // O aviso nunca pode derrubar o canário: ficar sem e-mail é ruim, perder o diagnóstico
            // que já está na saída do comando é pior.
            Log::warning('Falha ao avisar admin sobre o canário do RPA', ['erro' => $e->getMessage()]);
        }
    }

    private function escalar(mixed $v): string
    {
        return match (true) {
            is_bool($v) => $v ? 'true' : 'false',
            $v === null => '—',
            is_scalar($v) => (string) $v,
            default => (string) json_encode($v, JSON_UNESCAPED_UNICODE),
        };
    }

    /** @param array<string, mixed> $r */
    private function valor(array $r, string $chave): string
    {
        return $this->escalar($r[$chave] ?? null);
    }
}
