<?php

namespace App\Support;

use App\Models\Account;
use App\Models\User;

/**
 * Quem pode falar com a API pública — a decisão inteira, num lugar só.
 *
 * 🔴 **Desde 2026-10-16 é UM gate só: a liberação manual** (`accounts.api_liberada_em`), que nasce
 * FECHADA. Até então havia antes dele o gate de plano (Profissional+), depósito de R$ 500 ou piloto;
 * caiu por decisão do Felipe — o saldo é pré-pago e o débito é no aceite, então nenhum deles
 * protegia dinheiro, só afastava quem quer testar. O plano agora pesa no PREÇO (a cota vale pela
 * API), não no acesso.
 *
 * 🔴 A liberação manual existe porque o produto ainda não sustenta autoatendimento, e isso é medido,
 * não receio: 3 das 16 fontes têm endpoint; o RPA serializa por conta (`WithoutOverlapping`,
 * ~72s por pedido, ≈50/hora por origem); nenhum lote com `origem = 'api'` existe em produção —
 * ou seja, nenhuma chamada paga atravessou o caminho inteiro ainda; e a latência publicada em
 * cada spec é literalmente "não medido". Um cliente que assina no cartão e integra hoje descobre
 * o teto de vazão com o ERP dele em produção — o pior lugar possível.
 *
 * Liberar é ato de operador, um cliente por vez, com motivo na trilha. A data em
 * `api_liberada_em` é o registro de quando aquela conta foi considerada pronta.
 *
 * ⚠️ **Não é gate de cobrança nem de LGPD** — esses continuam onde estavam (`api.escopo:{slug}`,
 * `finalidade` obrigatória em fonte sensível). É gate de MATURIDADE do produto, e o dia em que
 * a vazão e o p95 estiverem medidos ele sai por `config('api.liberacao_manual')`, sem migration
 * e sem tocar em conta nenhuma.
 */
final class AcessoApi
{
    /** Conta sem dono resolvível — não há quem pague nem quem libere. */
    public const BLOQUEIO_PLANO = 'plano';

    /** Liberação manual pendente: só operador resolve. */
    public const BLOQUEIO_LIBERACAO = 'liberacao';

    /**
     * `null` = pode usar a API. String = o motivo, para quem precisa escolher a mensagem.
     *
     * 🔴 **Desde 2026-10-16 a porta é SÓ a liberação manual** (decisão do Felipe). Plano Profissional,
     * R$ 500 depositados e piloto deixaram de ser exigidos: o saldo é pré-pago e o débito acontece no
     * aceite (`402` sem saldo), então nenhum deles protegia dinheiro — só afastava o integrador que
     * quer testar. O plano agora pesa no PREÇO (cota vale pela API), não no acesso.
     * `piloto()` segue existindo para a taxa do cartório: desde 2026-11-10 o piloto concede a taxa
     * do plano Integrador por prazo ({@see \App\Support\Consultas\PrecoOnr::taxaDoPlanoIntegrador()}).
     */
    public static function bloqueio(?Account $conta): ?string
    {
        $dono = $conta?->owner;

        if (! $dono instanceof User) {
            return self::BLOQUEIO_PLANO;
        }

        // Interruptor global do dia da abertura: com `false`, o gate de maturidade some para todo
        // mundo e sobra o comercial. Fica em config (não em coluna) porque é decisão de PRODUTO,
        // uma só, e não um atributo de cada conta.
        if (! config('api.liberacao_manual', true)) {
            return null;
        }

        // Categoria INTEGRADOR (Felipe, 2026-10-30): aqui o PLANO é o acesso. Única exceção ao gate
        // de maturidade, e ela se justifica pelo que o gate protege: ele existe para que ninguém
        // descubra o teto de vazão com o ERP em produção — quem assina um plano chamado Integrador
        // já declarou que vem integrar, e o teto continua defendido onde ele mora de verdade
        // (`api.em_voo`, balde de 120 req/min e fila própria do `worker-api`).
        if (self::planoDeIntegrador($dono)) {
            return null;
        }

        return $conta->api_liberada_em === null ? self::BLOQUEIO_LIBERACAO : null;
    }

    /**
     * O plano CONTRATADO do dono é da categoria integrador? Trial não serve: `EscadaPlanos::caps`
     * já lê o contratado, e é ele que o cliente está pagando para integrar.
     */
    private static function planoDeIntegrador(User $dono): bool
    {
        return (\App\Support\Planos\EscadaPlanos::caps($dono)['categoria'] ?? null)
            === \App\Models\SubscriptionPlan::CATEGORIA_INTEGRADOR;
    }

    /**
     * Piloto comercial por conta (`api.piloto_contas`): dispensa o gate de PLANO até o último dia,
     * inclusive, pela data de Brasília — o dia comercial, não o UTC que vira às 21h.
     */
    public static function emPiloto(Account $conta): bool
    {
        $piloto = self::piloto($conta);

        return $piloto !== null
            && ($piloto['ate'] === null || now('America/Sao_Paulo')->toDateString() <= $piloto['ate']);
    }

    /**
     * O piloto da conta, nas duas formas de `api.piloto_contas`:
     *
     * - `'AAAA-MM-DD'` — último dia fixo;
     * - `['dias_apos_uso' => N, 'ate_maximo' => 'AAAA-MM-DD']` — N dias a partir do dia da PRIMEIRA
     *   chamada paga pela API (2026-10-14: o combinado com o cliente foi contar do uso, porque a
     *   integração leva dias e um prazo corrido desde a liberação vencia antes da primeira consulta).
     *   Antes do uso, `ate` é `null` e o piloto vale até `ate_maximo` — que também corta os N dias.
     *
     * @return array{ate: ?string, iniciado: bool, dias_apos_uso: ?int}|null
     */
    public static function piloto(Account $conta): ?array
    {
        $regra = ((array) config('api.piloto_contas', []))[$conta->id] ?? null;

        if (is_string($regra) && $regra !== '') {
            return ['ate' => $regra, 'iniciado' => true, 'dias_apos_uso' => null];
        }

        if (! is_array($regra) || (int) ($regra['dias_apos_uso'] ?? 0) <= 0) {
            return null;
        }

        $dias = (int) $regra['dias_apos_uso'];
        $maximo = is_string($regra['ate_maximo'] ?? null) && $regra['ate_maximo'] !== '' ? $regra['ate_maximo'] : null;

        $primeira = \App\Models\ConsultaLote::query()
            ->where('user_id', $conta->owner_user_id)
            ->where('origem', \App\Models\ConsultaLote::ORIGEM_API)
            ->min('created_at');

        if ($primeira === null) {
            // Sem uso, sem data de fim própria: só o teto. Já passado, o piloto acabou.
            return $maximo !== null && now('America/Sao_Paulo')->toDateString() > $maximo
                ? null
                : ['ate' => null, 'iniciado' => false, 'dias_apos_uso' => $dias];
        }

        // `created_at` é UTC sem fuso (convenção do Laravel); o dia comercial é o de Brasília.
        $ate = \Illuminate\Support\Carbon::parse((string) $primeira, 'UTC')
            ->setTimezone('America/Sao_Paulo')->addDays($dias)->toDateString();

        return ['ate' => $maximo !== null && $maximo < $ate ? $maximo : $ate, 'iniciado' => true, 'dias_apos_uso' => $dias];
    }

    public static function liberado(?Account $conta): bool
    {
        return self::bloqueio($conta) === null;
    }

    /**
     * A frase que o cliente lê. Separada por motivo porque a AÇÃO dele é diferente em cada caso:
     * num, contratar; no outro, falar com a gente. Mensagem genérica ("sem acesso") faz o cliente
     * do plano Corporativo tentar assinar de novo.
     */
    public static function mensagem(?string $bloqueio): string
    {
        return match ($bloqueio) {
            self::BLOQUEIO_PLANO => 'Esta conta não tem um titular para responder pela API. Fale com o suporte.',
            self::BLOQUEIO_LIBERACAO => 'O acesso à API está em liberação assistida: cada conta é habilitada individualmente pela nossa operação. Fale com o suporte para liberar a sua.',
            default => '',
        };
    }
}
