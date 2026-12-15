<?php

namespace App\Support\Ficha;

use App\Services\Relatorios\LeitorResultados;

/**
 * Leitura da página Pessoas da Ficha (docs/superpowers/specs/2026-12-15-pessoas-pagina-design.md, local): a lista dos
 * 5 temas (opção C, canvas de 11/12), o selo da pessoa (canvas de 14/12) e o documento mascarado.
 */
final class FichaDaPessoa
{
    /** Os 5 temas, sempre nesta ordem. */
    public const TEMAS = ['processos' => 'Processos', 'protestos' => 'Protestos', 'dividas' => 'Dívidas', 'certidoes' => 'Certidões', 'sancoes' => 'Sanções'];

    /** Classe de processo que pode alcançar o imóvel: cobra dinheiro e pode virar penhora. Ajustar com dados reais. */
    private const ALCANCA = '/execu|cobran|cumprimento|monit/iu';

    /** Selos: o texto e o tom (cores da área da Ficha). */
    public const SELOS = [
        'pendencia' => ['texto' => 'Pendência', 'tom' => 'erro'],
        'atencao' => ['texto' => 'Atenção', 'tom' => 'alerta'],
        'ok' => ['texto' => 'Sem pendência', 'tom' => 'ok'],
        'consultando' => ['texto' => 'Consultando', 'tom' => 'vai'],
        'nenhuma' => ['texto' => 'Não conferida', 'tom' => 'neutro'],
    ];

    /**
     * Uma linha por tema: `icone` x (pesa), atencao (olhar), ok (nada consta) ou - (não consultado), e a resposta curta.
     *
     * @param  list<array<string, mixed>>  $fontes
     * @param  list<array<string, mixed>>  $processos
     * @param  list<array<string, mixed>>  $protestos
     * @return list<array{tema: string, rotulo: string, icone: string, texto: string}>
     */
    public static function temas(array $fontes, array $processos, array $protestos): array
    {
        $saida = [];
        foreach (self::TEMAS as $tema => $rotulo) {
            $doTema = array_values(array_filter($fontes, fn ($f) => self::temaDa((array) $f) === $tema
                && ($f['situacao'] ?? null) !== LeitorResultados::NAO_CONSULTADA));
            $situacoes = array_count_values(array_map(fn ($f) => (string) ($f['situacao'] ?? ''), $doTema));
            $positivas = $situacoes[LeitorResultados::POSITIVA] ?? 0;
            $ok = $situacoes[LeitorResultados::NEGATIVA] ?? 0;
            $semResposta = count($doTema) - $positivas - $ok;
            $semTexto = $semResposta > 0 ? $semResposta.' sem resposta' : null;

            [$icone, $texto] = match (true) {
                $doTema === [] => ['-', 'não consultado'],
                $tema === 'processos' => self::linhaProcessos($processos, $positivas, $semTexto),
                $positivas > 0 && $tema === 'protestos' => ['x', $protestos === [] ? 'consta' : count($protestos).' · '.self::brl(array_sum(array_map(fn ($p) => (float) ($p['valor'] ?? 0), $protestos)))],
                $positivas > 0 && $tema === 'certidoes' => ['x', implode(' · ', array_filter([$positivas.' positiva'.($positivas > 1 ? 's' : ''), $ok > 0 ? $ok.' ok' : null, $semTexto]))],
                $positivas > 0 => ['x', 'consta'],
                $semResposta > 0 => ['atencao', $tema === 'certidoes' && $ok > 0 ? $ok.' ok · '.$semTexto : $semTexto],
                default => ['ok', $tema === 'certidoes' ? $ok.' ok' : 'nada consta'],
            };
            $saida[] = ['tema' => $tema, 'rotulo' => $rotulo, 'icone' => $icone, 'texto' => $texto];
        }

        return $saida;
    }

    /** @return array{0: string, 1: string} */
    private static function linhaProcessos(array $processos, int $positivas, ?string $semTexto): array
    {
        $alcancam = count(array_filter($processos, fn ($p) => self::alcanca((array) $p)));
        if ($alcancam > 0) {
            return ['x', $alcancam.' pode'.($alcancam > 1 ? 'm' : '').' alcançar o imóvel'];
        }
        if ($processos !== [] || $positivas > 0) {
            $n = max(count($processos), 1);

            return ['atencao', $n.' processo'.($n > 1 ? 's' : '')];
        }

        return $semTexto !== null ? ['atencao', $semTexto] : ['ok', 'nada consta'];
    }

    /** Processo que cobra dinheiro (execução, cobrança, cumprimento de sentença, monitória, execução fiscal). */
    public static function alcanca(array $processo): bool
    {
        return preg_match(self::ALCANCA, (string) ($processo['classe'] ?? '')) === 1;
    }

    /**
     * Algum ✕ = Pendência; só ! = Atenção; tudo ✓ = Sem pendência; nenhum tema consultado = Consultando (pedido ainda em
     * produção) ou Não conferida.
     *
     * @param  list<array{icone: string}>  $temas
     * @return array{texto: string, tom: string}
     */
    public static function selo(array $temas, bool $consultando): array
    {
        $icones = array_column($temas, 'icone');

        return self::SELOS[match (true) {
            in_array('x', $icones, true) => 'pendencia',
            in_array('atencao', $icones, true) => 'atencao',
            in_array('ok', $icones, true) => 'ok',
            $consultando => 'consultando',
            default => 'nenhuma',
        }];
    }

    /**
     * Junta as consultas de várias aparições, da mais nova para a mais velha: a fonte mais nova de cada chave vale;
     * processos sem repetir o número; protestos da aparição mais nova que consultou protesto.
     *
     * @param  list<?array>  $consultas  da mais nova para a mais velha
     * @return array{fontes: list<array>, processos: list<array>, protestos: list<array>}
     */
    public static function juntar(array $consultas): array
    {
        $fontes = [];
        $processos = [];
        $protestos = null;
        $primeiroNaoVazio = null;
        foreach ($consultas as $c) {
            if (! is_array($c)) {
                continue;
            }
            foreach ((array) ($c['fontes'] ?? []) as $f) {
                $fontes[(string) ($f['chave'] ?? '')] ??= (array) $f;
            }
            foreach ((array) ($c['processos'] ?? []) as $p) {
                $processos[(string) ($p['numero'] ?? '') ?: count($processos)] ??= (array) $p;
            }
            $temProtesto = collect((array) ($c['fontes'] ?? []))->contains(fn ($f) => self::temaDa((array) $f) === 'protestos');
            if ($protestos === null && $temProtesto) {
                $protestos = array_values((array) ($c['protestos'] ?? []));
            }
            if ($primeiroNaoVazio === null && ! empty($c['protestos'])) {
                $primeiroNaoVazio = array_values((array) $c['protestos']);
            }
        }

        return ['fontes' => array_values($fontes), 'processos' => array_values($processos), 'protestos' => $protestos ?? $primeiroNaoVazio ?? []];
    }

    /** O tema que a API mandou; fonte gravada antes de 15/12/2026 cai no tema pelo grupo. */
    public static function temaDa(array $fonte): ?string
    {
        return array_key_exists('tema', $fonte) ? $fonte['tema'] : LeitorResultados::temaDe((string) ($fonte['grupo'] ?? ''));
    }

    /** CPF e CNPJ de terceiro na tela: só os dígitos do meio. A busca usa o documento inteiro. */
    public static function mascarar(string $documento): string
    {
        $d = preg_replace('/\D/', '', $documento);

        return strlen($d) === 11
            ? '•••.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-••'
            : '••.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-••';
    }

    private static function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
