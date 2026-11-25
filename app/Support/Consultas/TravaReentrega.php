<?php

namespace App\Support\Consultas;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * O mesmo job de fila nunca roda em dois workers ao mesmo tempo.
 *
 * 🔴 A imagem não tem `pcntl`, então o `timeout` do job e o `--timeout` do worker não valem: passado o
 * `retry_after` (1000 s) a fila entrega o job a outro worker com o primeiro ainda rodando. Lote 1170
 * (23/11/2026): TJBA PJe em dobro, R$ 8,96 de captcha, e a reentrega seguinte estourou as tentativas
 * e cancelou 33 tribunais da busca.
 *
 * A trava é de SESSÃO do Postgres (`pg_try_advisory_lock`), não de cache: quem a segura é a conexão
 * do worker, então worker morto (restart de deploy, OOM) a solta na hora e a reentrega assume. Trava
 * com prazo exigiria chutar quanto uma fonte demora — curta roda em dobro, longa atrasa a recuperação.
 *
 * A chave é o uuid do payload, que sobrevive a reentrega e a `release`.
 */
final class TravaReentrega
{
    /** Mais que a janela de qualquer lote: depois disso a reentrega já não tem o que rodar. */
    private const MEMORIA_S = 21600;

    private bool $minha = false;

    public function __construct(private readonly string $uuid) {}

    public static function chave(string $uuid): string
    {
        return 'consulta-job:'.$uuid;
    }

    /** `false` = outra execução deste job está viva agora. */
    public function adquirir(): bool
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return true;
        }

        $this->minha = (bool) DB::selectOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0)) AS ok', [self::chave($this->uuid)])->ok;

        return $this->minha;
    }

    public function soltar(): void
    {
        if (! $this->minha) {
            return;
        }
        $this->minha = false;

        try {
            DB::select('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [self::chave($this->uuid)]);
        } catch (\Throwable $e) {
            // Transação abortada ou conexão perdida. Fechar a conexão solta a trava de qualquer jeito:
            // sem isto o worker, parado, a seguraria e a retentativa do job esperaria por ninguém.
            report($e);
            DB::disconnect();
        }
    }

    public function concluida(): bool
    {
        return Cache::has('consulta_job_concluido:'.$this->uuid);
    }

    public function marcarConcluida(): void
    {
        Cache::put('consulta_job_concluido:'.$this->uuid, true, self::MEMORIA_S);
    }
}
