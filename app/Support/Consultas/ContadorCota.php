<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Dinheiro;
use App\Support\TrialOferta;
use Carbon\CarbonInterface;

/**
 * O contador que o card mostra no lugar do preço quando a fonte entra numa cota do plano (Felipe,
 * 16/12/2026): `12/75 hoje` com vaga, `75/75 • R$ 0,50` com a cota cheia.
 *
 * O número é o da conta, igual em todos os cards da mesma cota, e não se mexe ao marcar card: quem
 * diz quantas entram e quantas serão cobradas é a cotação do pedido. Lê o mesmo medidor da tela de
 * Assinatura ({@see FranquiaConsumo}), para os dois nunca discordarem.
 *
 * Apresentação: <x-consultas.selo-cota> e seloCotaHtml em public/js/consulta-cota.js.
 */
final class ContadorCota
{
    /**
     * @param  float  $valor  R$ da próxima consulta quando a cota acabar
     * @param  int|null  $restante  já lido pelo chamador (memo por eixo), para não recontar o ledger
     * @return array{eixo:string, usado:int, restante:int, limite:int, diaria:bool, trial:bool, quando:string, cheia:bool, teto_trial:bool, valor:float, por_bloco:bool, tamanho_bloco:int, peso:int, volta_em:?string, cartorio:bool, rotulo:string, curto:string}|null
     */
    public static function de(User $usuario, string $eixo, int $peso, float $valor, bool $porBloco = false, ?int $restante = null, bool $cartorio = false): ?array
    {
        $franquia = app(FranquiaCota::class);
        $limite = (int) ($franquia->limite($usuario, $eixo) ?? 0);
        // Sem cota declarada não há contador: ausência de capability nunca vira "0/0".
        if ($limite <= 0) {
            return null;
        }
        $restante ??= $franquia->restante($usuario, $eixo);
        $diaria = $franquia->janelaDiaria($usuario, $eixo);
        $dono = $usuario->accountOwner();
        // Teto de custo das especiais no trial (16/12/2026): trava antes da quantidade, e o card diz
        // "Limite do teste" no lugar do contador, que ainda teria vaga.
        $tetoTrial = $eixo === EixoFranquia::ESPECIAIS && $franquia->tetoDoTrialAtingido($usuario);
        $trial = ! $diaria && self::emTeste($dono);
        $volta = $diaria ? null : self::fimDoCiclo($dono, $trial);

        $cota = [
            'eixo' => $eixo,
            'restante' => $restante,
            'cartorio' => $cartorio,
            'tamanho_bloco' => $porBloco ? FranquiaCota::tribunaisPorConsulta() : 1,
            'usado' => $tetoTrial && $dono->ownedAccount !== null
                ? $franquia->usado($dono->ownedAccount->id, $eixo, FranquiaCota::inicioDoCiclo($dono))
                : max(0, $limite - $restante),
            'limite' => $limite,
            'diaria' => $diaria,
            'trial' => $trial,
            'quando' => $diaria ? 'hoje' : ($trial ? 'no teste' : 'no mês'),
            'cheia' => $tetoTrial || $restante < max(1, $peso),
            'teto_trial' => $tetoTrial,
            'valor' => round($valor, 2),
            'por_bloco' => $porBloco,
            'peso' => max(1, $peso),
            'volta_em' => $volta?->timezone('America/Sao_Paulo')->format('d/m'),
        ];

        return $cota + ['rotulo' => self::rotulo($cota), 'curto' => self::curto($cota)];
    }

    /** Referência única por página, em segundos Unix. A data curta do card não tem ano nem hora. */
    public static function relogioEstudio(User $usuario): array
    {
        $dono = $usuario->accountOwner();
        $agora = now('America/Sao_Paulo');
        $trial = self::emTeste($dono);

        return [
            'agora' => $agora->getTimestamp(),
            'diaria' => $agora->copy()->addDay()->startOfDay()->getTimestamp(),
            'ciclo' => self::fimDoCiclo($dono, $trial)->getTimestamp(),
            'trial' => $trial,
        ];
    }

    private static function emTeste(User $dono): bool
    {
        return $dono->hasActiveTrial() && TrialOferta::ehManual($dono->trial_source);
    }

    private static function fimDoCiclo(User $dono, bool $trial): CarbonInterface
    {
        return $trial
            ? $dono->trial_expires_at->copy()
            : FranquiaCota::inicioDoCiclo($dono)->addMonthNoOverflow();
    }

    /** Botões de largura fixa da ficha. O texto completo permanece no nome acessível. */
    private static function curto(array $cota): string
    {
        $n = $cota['usado'].'/'.$cota['limite'];

        return match (true) {
            $cota['teto_trial'] => 'Teste · '.Dinheiro::brl($cota['valor']),
            $cota['cheia'] => $n.' · '.($cota['cartorio'] ? '≥ ' : '').Dinheiro::brl($cota['valor']),
            $cota['cartorio'] => $n.' sem taxa',
            $cota['eixo'] === EixoFranquia::ESPECIAIS => $n.($cota['trial'] ? ' no teste' : ' especiais/mês'),
            $cota['eixo'] === EixoFranquia::LOCALIZACAO => $n.' localizações',
            $cota['eixo'] === EixoFranquia::CREDITO => $n.' de crédito',
            default => $n.' usadas '.$cota['quando'],
        };
    }

    /** Texto para ficha, catálogo, atalhos e painéis de investigação. */
    private static function rotulo(array $cota): string
    {
        $preco = Dinheiro::brl($cota['valor']);
        if ($cota['teto_trial']) {
            return 'Limite do teste · '.$preco;
        }
        $unidade = match ($cota['eixo']) {
            EixoFranquia::ESPECIAIS => 'especiais usadas',
            EixoFranquia::CARTORIO => 'atos usados',
            EixoFranquia::LOCALIZACAO => 'localizações usadas',
            EixoFranquia::CREDITO => 'usadas em crédito',
            EixoFranquia::CERTIDOES => 'certidões usadas',
            EixoFranquia::PROTESTO_DIVIDA => 'usadas no CADIN Nacional',
            default => 'usadas',
        };
        $uso = $cota['usado'].'/'.$cota['limite'].' '.$unidade.' '.$cota['quando'];
        if ($cota['cartorio']) {
            return $uso.($cota['cheia'] ? ' · a partir de '.$preco : ' · só emolumentos');
        }

        if ($cota['peso'] > 1) {
            $uso .= ' · exige '.$cota['peso'].' por alvo';
        }

        return $uso.($cota['cheia'] ? ' · '.$preco : '');
    }
}
