<?php

namespace App\Support\Egresso;

use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\Log;

/**
 * "Saio por qual egresso?" — a pergunta que toda consulta faz AQUI. Spec:
 * docs/plataforma/egresso-e-proxies.md §5. Declarada = medição (flags de cada portal); sobreposição
 * = operação (`EGRESSO_SOBREPOR`, fonte > @grupo > *).
 */
final class Egresso
{
    private const VALORES = ['direto', 'bloqueado', ...Saida::TIPOS];

    public static function para(string $ponto, string $sessao = ''): Saida
    {
        $d = Catalogo::declaracao($ponto);
        $valor = self::sobreposicaoDe($ponto, $d)[1];

        // `bloqueado`, ou `direto` num ponto que não funciona direto (recusa declarada: captcha
        // amarrado ao IP, 403 do datacenter) — o desliga é recusar, nunca sair e falhar.
        if ($valor === 'bloqueado' || ($valor === 'direto' && self::obrigatorio($d))) {
            return Saida::recusada($ponto);
        }

        $cadeia = $valor === null ? $d->cadeia : ($valor === 'direto' ? [] : [$valor]);

        foreach ($cadeia as $tipo) {
            if (Saida::disponivel($tipo, $d->exigeAtivo)) {
                return Saida::por($ponto, $tipo, $sessao, cru: ! $d->exigeAtivo);
            }
        }

        return ($cadeia !== [] && $d->semSaida === 'recusa') ? Saida::recusada($ponto) : Saida::direta($ponto);
    }

    /** A FONTE pode nascer? Mesma pergunta dos `pronta()` de hoje: só a flag `ativo`. */
    public static function pronto(string $ponto): bool
    {
        $d = Catalogo::declaracao($ponto);
        $valor = self::sobreposicaoDe($ponto, $d)[1];

        if ($valor !== null) {
            if ($valor === 'bloqueado' || ($valor === 'direto' && self::obrigatorio($d))) {
                return false;
            }

            return $valor === 'direto' || Saida::ativa($valor);
        }

        return $d->prontaExige === null || Saida::ativa($d->prontaExige);
    }

    /** @return array<string, string> chave (ponto, `@grupo` ou `*`) → valor */
    public static function sobreposicoes(): array
    {
        $mapa = [];

        foreach (preg_split('/;/', (string) config('egresso.sobrepor', '')) as $par) {
            if (($par = trim($par)) === '') {
                continue;
            }

            [$chave, $valor] = array_pad(array_map('trim', explode('=', $par, 2)), 2, '');

            if ($chave === '' || ! in_array($valor, self::VALORES, true)) {
                Log::warning('EGRESSO_SOBREPOR: entrada ignorada', ['entrada' => $par]);

                continue;
            }

            $mapa[$chave] = $valor;
        }

        return $mapa;
    }

    /** @return array<string, array{grupo: string, declarada: string, efetiva: string, origem: string, onde: string}> */
    public static function tabela(): array
    {
        $pontos = array_unique([...array_keys(app(FonteRegistry::class)->todas()), ...Catalogo::auxiliares()]);
        sort($pontos);
        $linhas = [];

        foreach ($pontos as $ponto) {
            $d = Catalogo::declaracao($ponto);
            $s = self::para($ponto);

            $linhas[$ponto] = [
                'grupo' => $d->grupo,
                'declarada' => $d->cadeia === [] ? 'direto' : implode('→', $d->cadeia),
                'efetiva' => $s->recusa() ? 'recusa' : $s->tipo,
                'origem' => self::sobreposicaoDe($ponto, $d)[0] ?? 'medida',
                'onde' => $d->onde,
            ];
        }

        return $linhas;
    }

    /** Ponto que recusa sem saída declarada: não existe versão "direto" dele. */
    private static function obrigatorio(Declaracao $d): bool
    {
        return $d->semSaida === 'recusa' && $d->cadeia !== [];
    }

    /** @return array{0: ?string, 1: ?string} [chave que decidiu, valor] — compose nunca é sobreposto */
    private static function sobreposicaoDe(string $ponto, Declaracao $d): array
    {
        if ($d->onde === 'compose') {
            return [null, null];
        }

        $s = self::sobreposicoes();

        foreach ([$ponto, '@'.$d->grupo, '*'] as $chave) {
            if (isset($s[$chave])) {
                return [$chave, $s[$chave]];
            }
        }

        return [null, null];
    }
}
