<?php

namespace App\Services\Assistente;

use App\Models\User;
use App\Services\Assistente\Exceptions\UsoRecusado;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Todos os tetos do assistente num lugar so. O controller chama `autorizarMensagem` antes de enfileirar
 * (falha rapida, com status HTTP); o job e o `ConversaAssistente` chamam de novo como guarda (sem contar
 * o proprio turno em voo). Nao existe outra copia destas regras.
 *
 * "Dia" aqui e o dia COMERCIAL em America/Sao_Paulo: o Laravel roda em UTC e um `now()` ingenuo faria
 * o teto virar as 21h locais. Mensagens, tokens e gasto usam a mesma janela.
 */
class PoliticaUso
{
    public const FUSO = 'America/Sao_Paulo';

    private const CHAVE_EM_VOO = 'assistente:em-voo';

    private const CHAVE_GASTO = 'assistente:gasto';

    // ---- mensagens, tokens, balde, em voo --------------------------------------------------------

    /** Chave do contador de mensagens do dia comercial do ator. */
    public static function chaveMensagens(int $atorId): string
    {
        return 'assistente:diario:'.$atorId.':'.now(self::FUSO)->format('Y-m-d');
    }

    /** Janela do dia comercial corrente, em UTC (a coluna/relogio do sistema). @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function janelaDoDia(): array
    {
        $agora = CarbonImmutable::now(self::FUSO);

        return [$agora->startOfDay()->utc(), $agora->endOfDay()->utc()];
    }

    /**
     * @param  bool  $contarEmVoo  false na guarda do job/responder: ali o proprio turno ja esta aberto.
     */
    public function autorizarMensagem(User $ator, ?User $dono = null, bool $contarEmVoo = true): void
    {
        if (! AcessoAssistente::ativo()) {
            throw new UsoRecusado('Assistente temporariamente desligado.', 503);
        }
        if (trim((string) config('services.openai.key')) === '') {
            throw new UsoRecusado('Assistente temporariamente indisponível.', 503);
        }
        $limite = $this->limiteDiario($ator, $dono);
        if (RateLimiter::tooManyAttempts(self::chaveMensagens($ator->id), $limite['mensagens'])) {
            throw new UsoRecusado(config('assistente.limites_por_plano_ativo') ? 'Limite diário de mensagens atingido.' : 'Limite diário do piloto atingido.');
        }
        if ($this->tokensDoDia($ator) >= $limite['tokens']) {
            throw new UsoRecusado('Limite diário de uso da IA atingido.');
        }
        if (RateLimiter::tooManyAttempts('assistente:balde:'.$ator->id, (int) config('assistente.balde_por_minuto'))) {
            throw new UsoRecusado('Muitas mensagens em pouco tempo. Aguarde um instante.');
        }
        if ($contarEmVoo) {
            $dono ??= $ator;
            if ($this->emVoo($dono) >= (int) config('assistente.em_voo_conta')) {
                throw new UsoRecusado('Você já tem respostas em andamento. Aguarde terminarem.');
            }
            if ($this->emVooTotal() >= (int) config('assistente.em_voo_total')) {
                throw new UsoRecusado('O assistente está muito ocupado agora. Tente em instantes.', 503);
            }
        }
    }

    /**
     * Teto diário de mensagens e tokens do ATOR. Com `limites_por_plano_ativo` desligado (piloto), é o
     * número único do config; ligado, sai do plano da CONTA (o dono), que é quem paga. Plano sem linha
     * própria cai em `*`. É também o número que a tela mostra ("0 de N mensagens hoje").
     *
     * @return array{mensagens: int, tokens: int}
     */
    public function limiteDiario(User $ator, ?User $dono = null): array
    {
        $padrao = ['mensagens' => (int) config('assistente.mensagens_dia'), 'tokens' => (int) config('assistente.tokens_dia')];
        if (! config('assistente.limites_por_plano_ativo')) {
            return $padrao;
        }
        $tabela = (array) config('assistente.limites_por_plano', []);
        $codigo = app(\App\Services\Entitlements\EntitlementService::class)->planFor($dono ?? $ator)->codigo;
        $linha = $tabela[$codigo] ?? $tabela['*'] ?? $padrao;

        return ['mensagens' => (int) ($linha['mensagens'] ?? $padrao['mensagens']), 'tokens' => (int) ($linha['tokens'] ?? $padrao['tokens'])];
    }

    /** Conta uma mensagem que de fato vai ao modelo (teto diario e balde por minuto). */
    public function registrarMensagem(User $ator): void
    {
        $fim = CarbonImmutable::now(self::FUSO)->endOfDay();
        RateLimiter::hit(self::chaveMensagens($ator->id), max(1, (int) now()->diffInSeconds($fim, true) + 1));
        RateLimiter::hit('assistente:balde:'.$ator->id, 60);
    }

    public function registrarTokens(User $ator, int $tokens): void
    {
        if ($tokens <= 0) {
            return;
        }
        $chave = $this->chaveTokens($ator);
        Cache::add($chave, 0, 172800);
        Cache::increment($chave, $tokens);
    }

    public function tokensDoDia(User $ator): int
    {
        return (int) Cache::get($this->chaveTokens($ator), 0);
    }

    /** Abre o turno no registro de "em voo". Expira sozinho no TTL do canal, para worker morto nao travar a conta. */
    public function abrirTurno(User $dono, string $turnoId, ?int $conversaId = null): void
    {
        $this->comTrava(function () use ($dono, $turnoId, $conversaId) {
            $abertos = $this->abertos();
            $abertos[$turnoId] = ['dono' => $dono->id, 'conversa' => $conversaId,
                'expira' => now()->getTimestamp() + (int) config('assistente.turno_ttl', 900)];
            Cache::put(self::CHAVE_EM_VOO, $abertos, 86400);
        });
    }

    /**
     * Tem turno rodando NESTA conversa? É o que impede arquivar no meio do turno: o robô terminaria
     * escrevendo a resposta numa conversa escondida, com a mensagem do dia já gasta e o stream em 403.
     * Entrada legada (gravada antes desta coluna) não tem a chave e simplesmente não casa com conversa alguma.
     */
    public function emVooNaConversa(int $conversaId): bool
    {
        foreach ($this->abertos() as $turno) {
            if (($turno['conversa'] ?? null) === $conversaId) {
                return true;
            }
        }

        return false;
    }

    public function fecharTurno(string $turnoId): void
    {
        $this->comTrava(function () use ($turnoId) {
            $abertos = $this->abertos();
            unset($abertos[$turnoId]);
            Cache::put(self::CHAVE_EM_VOO, $abertos, 86400);
        });
    }

    public function emVoo(User $dono): int
    {
        return count(array_filter($this->abertos(), fn ($t) => $t['dono'] === $dono->id));
    }

    public function emVooTotal(): int
    {
        return count($this->abertos());
    }

    // ---- gasto (Plano 2 chama antes de qualquer confirmacao) -------------------------------------

    /** Quantos alvos uma operacao pode tocar. */
    public function autorizarAlvos(int $alvos): void
    {
        $max = (int) config('assistente.alvos_por_operacao');
        if ($alvos > $max) {
            throw new UsoRecusado("Operação com {$alvos} alvos passa do máximo de {$max} por pedido.", 422);
        }
    }

    public function autorizarGasto(User $dono, float $valor, int $faixa): void
    {
        if (! AcessoAssistente::ativo()) {
            throw new UsoRecusado('Assistente temporariamente desligado.', 503);
        }
        $this->validarValor($valor);
        if ($faixa >= 3 && ! config('assistente.faixa3_ativa')) {
            throw new UsoRecusado('Execução paga ainda não está liberada no assistente.', 403);
        }
        $teto = $this->teto($faixa);
        if ($this->centavos($this->gastoDoDia($dono, $faixa) + $valor) > $this->centavos($teto)) {
            throw new UsoRecusado('Este pedido passa do teto diário de gasto do assistente.');
        }
    }

    public function registrarGasto(User $dono, float $valor, int $faixa): void
    {
        $this->validarValor($valor);
        $this->comTrava(function () use ($dono, $valor, $faixa) {
            $corte = now()->subDays(3)->getTimestamp();
            $livro = array_values(array_filter($this->livroDeGasto(), fn ($l) => $l['ts'] >= $corte));
            $livro[] = ['dono' => $dono->id, 'faixa' => $faixa, 'valor' => $valor, 'ts' => now()->getTimestamp()];
            Cache::put(self::CHAVE_GASTO, $livro, 5 * 86400);
        });
    }

    /** Gasto do dia comercial (America/Sao_Paulo) da conta na faixa. */
    public function gastoDoDia(User $dono, int $faixa): float
    {
        [$ini, $fim] = self::janelaDoDia();

        return $this->somar($ini->getTimestamp(), $fim->getTimestamp(), $dono->id, $faixa);
    }

    /**
     * Contas acima do teto do dia comercial que gastaram nas ultimas `$horas`.
     *
     * @return list<array{dono: int, faixa: int, gasto: float, teto: float}>
     */
    public function contasAcimaDoTeto(int $horas): array
    {
        [$ini, $fim] = self::janelaDoDia();
        $recente = now()->subHours($horas)->getTimestamp();
        $achados = [];
        foreach ($this->livroDeGasto() as $l) {
            if ($l['ts'] < $recente || isset($achados[$l['dono'].':'.$l['faixa']])) {
                continue;
            }
            $gasto = $this->somar($ini->getTimestamp(), $fim->getTimestamp(), $l['dono'], $l['faixa']);
            $teto = $this->teto($l['faixa']);
            if ($this->centavos($gasto) > $this->centavos($teto)) {
                $achados[$l['dono'].':'.$l['faixa']] = ['dono' => $l['dono'], 'faixa' => $l['faixa'], 'gasto' => $gasto, 'teto' => $teto];
            }
        }

        return array_values($achados);
    }

    // ---- internos --------------------------------------------------------------------------------

    /** Valor de gasto tem de ser finito e positivo: um registro negativo abateria o total do dia. */
    private function validarValor(float $valor): void
    {
        if (! is_finite($valor) || $valor <= 0) {
            throw new UsoRecusado('Valor de gasto inválido.', 422);
        }
    }

    private function teto(int $faixa): float
    {
        return (float) config($faixa >= 3 ? 'assistente.gasto_dia_faixa3' : 'assistente.gasto_dia_faixa2');
    }

    private function somar(int $de, int $ate, int $dono, int $faixa): float
    {
        $total = 0.0;
        foreach ($this->livroDeGasto() as $l) {
            if ($l['dono'] === $dono && $l['faixa'] === $faixa && $l['ts'] >= $de && $l['ts'] <= $ate) {
                $total += $l['valor'];
            }
        }

        return $total;
    }

    private function centavos(float $valor): int
    {
        return (int) round($valor * 100);
    }

    private function livroDeGasto(): array
    {
        return (array) Cache::get(self::CHAVE_GASTO, []);
    }

    private function chaveTokens(User $ator): string
    {
        return 'assistente:tokens:'.$ator->id.':'.now(self::FUSO)->format('Y-m-d');
    }

    /** Turnos abertos que ainda nao expiraram. */
    private function abertos(): array
    {
        $agora = now()->getTimestamp();

        return array_filter((array) Cache::get(self::CHAVE_EM_VOO, []), fn ($t) => $t['expira'] > $agora);
    }

    /** Read-modify-write do cache sob trava; sem a trava (timeout) segue sem ela, melhor que recusar o turno. */
    private function comTrava(callable $fn): void
    {
        try {
            Cache::lock('assistente:politica:trava', 5)->block(3, $fn);
        } catch (LockTimeoutException) {
            $fn();
        }
    }
}
