<?php

namespace App\Services\Consultas;

use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Support\Consultas\EixoFranquia;
use Carbon\CarbonInterface;

/**
 * Contador do desconto por VOLUME no mês (Felipe, 07/12/2026), no lugar do plano Integrador.
 *
 * Dois contadores com a mesma forma: {@see EixoFranquia::VOLUME_CARTORIO} (atos de cartório, tela e
 * API) e {@see EixoFranquia::VOLUME_API} (chamadas das demais APIs, só canal API). Cada cobrança
 * grava UMA linha no ledger da franquia (`franquia_consumos`), e o estorno que já existe marca
 * `estornado_em` por lote + alvo + fonte, então a posição volta sem código próprio.
 *
 * A posição da cobrança (pagos no mês + 1) decide a faixa: Padrão, Volume, Atacado. É marginal: só o
 * que passa de cada divisa fica mais barato, e o preço congela no débito (`_posicao_volume` no alvo).
 *
 * Mês = mês civil de São Paulo, convertido para UTC: senão o mês viraria às 21h.
 * Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
final class VolumeMensal
{
    public const FAIXAS = ['padrao', 'volume', 'atacado'];

    /** @var array<string, int> contagem por `conta|eixo` nesta requisição */
    private array $memoria = [];

    public static function inicioDoMes(): CarbonInterface
    {
        return now('America/Sao_Paulo')->startOfMonth()->utc();
    }

    /** Cobranças não estornadas da conta inteira neste mês, no contador dado. */
    public function noMes(User $user, string $eixo): int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null) {
            return 0;
        }

        return $this->memoria[$conta->id.'|'.$eixo] ??= app(FranquiaCota::class)
            ->usado((int) $conta->id, $eixo, self::inicioDoMes());
    }

    public function proximaPosicao(User $user, string $eixo): int
    {
        return $this->noMes($user, $eixo) + 1;
    }

    /** @return array{padrao: int, volume: int} última posição de cada faixa antes do Atacado */
    public static function divisas(string $eixo): array
    {
        $divisas = (array) config(self::chaveConfig($eixo).'.divisas', []);

        return ['padrao' => (int) ($divisas['padrao'] ?? 0), 'volume' => (int) ($divisas['volume'] ?? 0)];
    }

    public static function faixa(string $eixo, int $posicao): string
    {
        $divisas = self::divisas($eixo);

        return match (true) {
            $posicao <= $divisas['padrao'] => 'padrao',
            $posicao <= $divisas['volume'] => 'volume',
            default => 'atacado',
        };
    }

    /** Primeira posição da faixa seguinte; `null` quando já está no Atacado. */
    public static function proximaFaixaEm(string $eixo, int $posicao): ?int
    {
        $divisas = self::divisas($eixo);

        return match (self::faixa($eixo, $posicao)) {
            'padrao' => $divisas['padrao'] + 1,
            'volume' => $divisas['volume'] + 1,
            default => null,
        };
    }

    /**
     * Quanto somam N cobranças no mês, marginal pela escada (vitrine e exemplos da documentação).
     *
     * @param  array{padrao: float, volume: float, atacado: float}  $escada
     */
    public static function totalNoMes(string $eixo, array $escada, int $quantidade): float
    {
        $d = self::divisas($eixo);
        $padrao = min($quantidade, $d['padrao']);
        $volume = max(0, min($quantidade, $d['volume']) - $d['padrao']);
        $atacado = max(0, $quantidade - $d['volume']);

        return round($padrao * $escada['padrao'] + $volume * $escada['volume'] + $atacado * $escada['atacado'], 2);
    }

    /** Grava a cobrança no ledger e devolve o id da linha, para o estorno. */
    public function registrar(User $user, string $eixo, string $fonte, string $alvo, ?int $loteId): ?int
    {
        // Quem paga sem `Account` ainda (conta antiga, que nunca passou pelo middleware) ganha a dela
        // aqui, como no resto do sistema: sem conta a cobrança não ocuparia posição nenhuma.
        $accountId = (int) app(\App\Services\Accounts\AccountService::class)->ensureForOwner($user->accountOwner())->account_id;
        unset($this->memoria[$accountId.'|'.$eixo]);

        return FranquiaConsumoRegistro::create([
            'account_id' => $accountId,
            'eixo' => $eixo,
            'unidades' => 1,
            'fonte_chave' => mb_substr($fonte, 0, 120),
            'alvo_chave' => mb_substr($alvo, 0, 120),
            'consulta_lote_id' => $loteId,
            'created_at' => now(),
        ])->id;
    }

    public function esquecer(): void
    {
        $this->memoria = [];
    }

    private static function chaveConfig(string $eixo): string
    {
        return $eixo === EixoFranquia::VOLUME_CARTORIO ? 'planos.onr.faixas_volume' : 'api.faixas_volume';
    }
}
