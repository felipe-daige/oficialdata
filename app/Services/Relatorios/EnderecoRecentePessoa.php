<?php

namespace App\Services\Relatorios;

use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Support\Investigacao\NomeCompativel;
use App\Support\Reports\LaudoImovel;
use App\Support\TelefoneBr;
use Carbon\CarbonImmutable;

/**
 * As consultas de endereço da Ficha do Imóvel em campos: o mesmo resultado serve à API (`resultado.endereco`), ao PDF e à
 * tela. "Endereço mais recente" (17/12/2026) lê só a Quod (`cadastro_quod`); "Contatos e endereços" e "Localização
 * completa" (18/12/2026) leem a base de localização (`investigativa_cpf`), sozinha ou junto da Quod. A escolha pela data
 * é a de {@see EnderecoMaisProvavel}, a mesma da OficialData.
 *
 * 🔴 A base de localização traz parentes, filiação, PIS e título: nada disso sai daqui (decisão do Felipe, 18/12/2026).
 * Saem só endereços, telefones da própria pessoa e e-mails; telefone "de referência" pode ser de terceiro e fica fora.
 *
 * 🔴 "Mais recente" é a data em que a base viu a pessoa ali, nunca "atual". Sem data, não se elege endereço.
 * O nome que a base traz não sai daqui: se for outro, só avisamos, senão a consulta viraria "de quem é este CPF".
 */
class EnderecoRecentePessoa
{
    public const ACHOU = 'achou';

    /** Há endereço, nenhum com data: não dá para dizer qual é o mais recente. */
    public const SEM_DATA = 'sem_data';

    public const SEM_ENDERECO = 'sem_endereco';

    public const SEM_CADASTRO = 'sem_cadastro';

    private const MAX_OUTROS = 3;

    private const MAX_TELEFONES = 5;

    /** Com a base de localização, o produto é a lista. */
    private const MAX_LISTA = 10;

    public const QUOD = 'quod';

    public const LOCALIZACAO = 'localizacao';

    /** Data mais velha que isto: a tela e o PDF avisam que é antiga. */
    private const MESES_ANTIGO = 12;

    public function __construct(private EnderecoMaisProvavel $enderecos) {}

    /**
     * @param  array<string, array<string, mixed>>  $blocos  o que respondeu, pela chave da fonte (`cadastro_quod`, `investigativa_cpf`)
     * @param  list<string>  $pedidas  as fontes do pedido, para dizer qual base não respondeu
     * @return array<string, mixed> o formato de `montar`, com `emails`, `bases` e `faltou`
     */
    public function dasBases(array $blocos, array $pedidas, string $documento, string $nome): array
    {
        $nomes = [EnderecoMaisProvavel::BUREAU => self::QUOD, EnderecoMaisProvavel::LOCALIZACAO => self::LOCALIZACAO];
        $blocos = array_filter(array_intersect_key($blocos, $nomes), fn ($b) => $b !== []);
        $local = $blocos[EnderecoMaisProvavel::LOCALIZACAO] ?? null;
        $quod = $blocos[EnderecoMaisProvavel::BUREAU] ?? [];
        $base = $this->montar($quod, $documento, $nome);
        if ($local !== null) {
            $lista = array_map(fn ($e) => self::campos($e['endereco'], $e['visto_em']) + ['bases' => $e['bases']], $this->enderecos->lista($blocos));
            $principal = ($lista[0]['visto_em'] ?? null) !== null ? array_shift($lista) : null;
            $base = array_replace($base, [
                'situacao' => match (true) {
                    $principal !== null => self::ACHOU,
                    $lista !== [] => self::SEM_DATA,
                    $base['situacao'] !== self::SEM_CADASTRO || ($local['nada_consta'] ?? false) !== true => self::SEM_ENDERECO,
                    default => self::SEM_CADASTRO,
                },
                'principal' => $principal, 'outros' => array_slice($lista, 0, self::MAX_LISTA), 'total' => count($lista) + ($principal !== null ? 1 : 0),
                'antigo' => self::antigo($principal), 'telefones' => self::telefonesDasBases($base['telefones'], $local),
                'nome_confere' => self::nomeConfere($nome, [$quod['nome'] ?? null, $quod['nome_fantasia'] ?? null, $local['nome'] ?? null]),
                'falecido' => $base['falecido'] || preg_match('/falecid|óbito|obito/iu', (string) ($local['status_receita'] ?? '')) === 1,
            ]);
        }

        return $base + [
            'emails' => array_slice(array_values(array_unique(array_filter(array_map(fn ($e) => is_string($e) ? mb_strtolower(trim($e)) : '',
                (array) ($local['emails'] ?? [])), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false))), 0, self::MAX_LISTA),
            'bases' => array_values(array_intersect_key($nomes, $blocos)),
            'faltou' => array_values(array_diff_key(array_intersect_key($nomes, array_flip($pedidas)), $blocos)),
        ];
    }

    /**
     * Os telefones da Quod, com data, e os da base de localização que ela não tem.
     *
     * @param  list<array{numero: string, visto_em: ?string}>  $quod
     * @return list<array{numero: string, visto_em: ?string}>
     */
    private static function telefonesDasBases(array $quod, array $local): array
    {
        $chave = fn (string $n) => substr((string) preg_replace('/\D/', '', $n), -10);
        $lista = [];
        foreach ($quod as $t) {
            $lista[$chave($t['numero'])] ??= $t;
        }
        foreach ((array) ($local['telefones'] ?? []) as $t) {
            $numero = is_array($t) && ($t['tipo'] ?? null) !== 'referencial' ? TelefoneBr::formatar((string) ($t['numero'] ?? '')) : '';
            if ($numero !== '') {
                $lista[$chave($numero)] ??= ['numero' => $numero, 'visto_em' => null];
            }
        }

        return array_slice(array_values($lista), 0, self::MAX_LISTA);
    }

    /**
     * @param  array<string, mixed>  $bloco  o que a `cadastro_quod` gravou
     * @return array{situacao: string, principal: ?array<string, ?string>, outros: list<array<string, ?string>>, total: int, antigo: bool, telefones: list<array{numero: string, visto_em: ?string}>, nome_confere: ?bool, falecido: bool}
     */
    public function montar(array $bloco, string $documento, string $nome): array
    {
        $registros = array_values(array_filter((array) ($bloco['registros'] ?? []), 'is_array'));
        $r = $this->enderecos->montar([EnderecoMaisProvavel::BUREAU => $bloco], $documento);
        $principal = $r['principal'] !== null ? self::campos($r['principal']['endereco'], $r['principal']['visto_em']) : null;
        // Sem data nenhuma o cálculo não devolve lista: mostramos os endereços que há, sem dizer qual é o mais novo.
        $outros = $principal !== null ? array_map(fn ($e) => self::campos($e['endereco'], $e['visto_em']), $r['tambem_recentes'])
            : array_map(fn ($x) => self::campos((string) $x['contato'], null), array_slice(self::doTipo($registros, 'Endereço'), 0, self::MAX_OUTROS));

        return [
            'situacao' => match (true) {
                $principal !== null => self::ACHOU,
                $outros !== [] => self::SEM_DATA,
                $registros !== [] || filled($bloco['nome'] ?? null) => self::SEM_ENDERECO,
                default => self::SEM_CADASTRO,
            },
            'principal' => $principal,
            'outros' => array_values($outros),
            'total' => (int) $r['total'],
            'antigo' => self::antigo($principal),
            'telefones' => self::telefones($registros),
            'nome_confere' => self::nomeConfere($nome, [$bloco['nome'] ?? null, $bloco['nome_fantasia'] ?? null]),
            'falecido' => str_contains(mb_strtolower((string) ($bloco['situacao_origem'] ?? '')), 'falecid'),
        ];
    }

    private static function antigo(?array $principal): bool
    {
        return $principal !== null && self::data($principal['visto_em'])?->lt(CarbonImmutable::now('America/Sao_Paulo')->subMonthsNoOverflow(self::MESES_ANTIGO)->startOfDay()) === true;
    }

    /** @return array{rua: string, complemento: ?string, bairro: ?string, cidade: ?string, cep: ?string, visto_em: ?string} */
    private static function campos(string $texto, ?string $visto): array
    {
        $c = EnderecoMaisProvavel::campos($texto);
        $legivel = fn (?string $v) => filled($v) ? LaudoImovel::nome($v) : null;

        return [
            'rua' => $c === null ? LaudoImovel::nome($texto) : implode(', ', array_filter([$legivel($c['logradouro']), $c['numero']])),
            'complemento' => $legivel($c['complemento'] ?? null),
            'bairro' => $legivel($c['bairro'] ?? null),
            'cidade' => ($c['cidade'] ?? null) === null ? null : $legivel($c['cidade']).(filled($c['uf']) ? '/'.$c['uf'] : ''),
            'cep' => $c['cep'] ?? null,
            'visto_em' => $visto,
        ];
    }

    /**
     * Do mais novo para o mais velho; sem data, no fim.
     *
     * @param  list<array<string, mixed>>  $registros
     * @return list<array{numero: string, visto_em: ?string}>
     */
    private static function telefones(array $registros): array
    {
        $lista = array_map(fn ($x) => ['numero' => (string) $x['contato'], 'visto_em' => self::data($x['visto_em'] ?? null)?->format('d/m/Y')], self::doTipo($registros, 'Telefone'));
        usort($lista, fn ($a, $b) => (self::data($b['visto_em'])?->getTimestamp() ?? 0) <=> (self::data($a['visto_em'])?->getTimestamp() ?? 0));

        return array_slice($lista, 0, self::MAX_TELEFONES);
    }

    /** @return list<array<string, mixed>> */
    private static function doTipo(array $registros, string $tipo): array
    {
        return array_values(array_filter($registros, fn ($x) => ($x['tipo'] ?? null) === $tipo && filled($x['contato'] ?? null)));
    }

    private static function data(mixed $v): ?CarbonImmutable
    {
        return is_string($v) && preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', trim($v), $m) === 1 && checkdate((int) $m[2], (int) $m[1], (int) $m[3])
            ? CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1], 0, 0, 0, 'America/Sao_Paulo') : null;
    }

    /**
     * O nome informado é o da base? Nulo quando a base não traz nome. Abreviação, acento e até 2 letras de diferença valem.
     *
     * @param  list<mixed>  $daBase
     */
    private static function nomeConfere(string $informado, array $daBase): ?bool
    {
        $daBase = array_values(array_filter($daBase, fn ($n) => is_string($n) && trim($n) !== ''));
        // "ACME COMERCIO" e "ACME COMERCIO LTDA ME" são a mesma empresa.
        $chave = fn (string $n) => (string) preg_replace('/( (LTDA|ME|EPP|EIRELI|SA|S A|CIA))+$/', '', ConferenciaVendedor::normalizarNome($n));
        $meu = $chave($informado);
        if ($daBase === [] || $meu === '') {
            return null;
        }
        foreach ($daBase as $n) {
            // `levenshtein` conta bytes: as chaves já saíram em ASCII.
            if (levenshtein($meu, $chave($n)) <= 2 || NomeCompativel::abreviacao($informado, $n)) {
                return true;
            }
        }

        return false;
    }
}
