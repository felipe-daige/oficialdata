<?php

namespace App\Services\Investigacao\Cruzamento;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Support\Documento;
use Carbon\CarbonImmutable;

/**
 * "Endereço mais provável" de um CPF (17/12/2026, lead Filipe: "não me adianta uma lista de oito
 * endereços, preciso saber o mais recente pra ver onde citar a pessoa").
 *
 * Junta o que as fontes de contato JÁ trouxeram para o mesmo CPF, na mesma conta: o mesmo endereço
 * escrito de jeitos diferentes vira um só ({@see EnderecoComparavel}), e a ordem é a data em que o
 * bureau de crédito viu a pessoa ali. Leitura pura: não consulta, não cobra.
 *
 * 🔴 A ordem da lista da busca de localização NÃO indica recência, então sem data nenhuma não se
 * elege endereço: o bloco diz que falta a data e convida para o bureau.
 */
class EnderecoMaisProvavel
{
    public const BUREAU = 'cadastro_quod';

    public const LOCALIZACAO = 'investigativa_cpf';

    /** Fontes cujo endereço entra no cruzamento, com o nome que o cliente lê. */
    public const FONTES = [
        self::BUREAU => 'bureau de crédito',
        self::LOCALIZACAO => 'busca de localização',
        'titular_telefone' => 'dono do telefone',
    ];

    /** Outro endereço visto até 90 dias antes do mais recente ainda é "também recente". */
    private const JANELA_RECENTE_DIAS = 90;

    private const LIMITE_RESULTADOS = 60;

    /** @return array<string, mixed>|null `null` quando o resultado não é de um CPF do cadastro. */
    public function doResultado(ConsultaResultado $resultado): ?array
    {
        // Pelo id, com as colunas todas: a tela do lote carrega o alvo só com algumas, e sem o
        // `user_id` o cruzamento sairia vazio (achado na conferência visual de 17/12/2026).
        $alvo = $resultado->cliente_id ? Cliente::find($resultado->cliente_id) : Participante::find($resultado->participante_id);
        $documento = Documento::normalizar((string) ($alvo?->documento ?? ''));
        if ($alvo === null || strlen($documento) !== 11) {
            return null;
        }

        return $this->montar($this->ultimosPorFonte((int) $alvo->user_id, $documento), $documento);
    }

    /**
     * O resultado mais recente de cada fonte para o CPF, só dentro do cadastro do mesmo dono.
     *
     * @return array<string, array<string, mixed>>
     */
    private function ultimosPorFonte(int $userId, string $documento): array
    {
        $chave = Documento::sqlChave('documento');
        $clientes = Cliente::where('user_id', $userId)->whereRaw($chave.' = ?', [$documento])->pluck('id')->all();
        $participantes = Participante::where('user_id', $userId)->whereRaw($chave.' = ?', [$documento])->pluck('id')->all();
        if ($clientes === [] && $participantes === []) {
            return [];
        }

        $linhas = ConsultaResultado::query()
            ->where(function ($q) use ($clientes, $participantes) {
                $q->whereIn('cliente_id', $clientes ?: [0])->orWhereIn('participante_id', $participantes ?: [0]);
            })
            ->orderByDesc('consultado_em')
            ->orderByDesc('id')
            ->limit(self::LIMITE_RESULTADOS)
            ->get(['id', 'resultado_dados']);

        $porFonte = [];
        foreach ($linhas as $linha) {
            foreach (array_keys(self::FONTES) as $fonte) {
                $bloco = ((array) ($linha->resultado_dados ?? []))[$fonte] ?? null;
                if (! isset($porFonte[$fonte]) && is_array($bloco) && $this->temEndereco($fonte, $bloco)) {
                    $porFonte[$fonte] = $bloco;
                }
            }
        }

        return $porFonte;
    }

    /**
     * @param  array<string, array<string, mixed>>  $porFonte  chave da fonte => resultado dela
     * @return array<string, mixed>
     */
    public function montar(array $porFonte, string $documento = ''): array
    {
        $grupos = $this->grupos($porFonte);
        $principal = ($grupos[0]['visto_em'] ?? null) !== null ? $grupos[0] : null;
        $recentes = [];
        if ($principal !== null) {
            $corte = CarbonImmutable::parse($principal['visto_em'])->subDays(self::JANELA_RECENTE_DIAS)->toDateString();
            foreach (array_slice($grupos, 1) as $g) {
                if ($g['visto_em'] !== null && $g['visto_em'] >= $corte) {
                    $recentes[] = $this->exibir($g);
                }
            }
        }

        return [
            'documento' => $documento,
            'principal' => $principal === null ? null : $this->exibir($principal),
            'tambem_recentes' => array_slice($recentes, 0, 2),
            'total' => count($grupos),
            'sem_data' => $grupos !== [] && $principal === null,
            'tem_bureau' => isset($porFonte[self::BUREAU]),
            'tem_localizacao' => isset($porFonte[self::LOCALIZACAO]),
        ];
    }

    /**
     * Todos os endereços, um por lugar: os com data primeiro, do mais novo ao mais velho; depois os sem data, sem dizer
     * qual é o mais novo. É a lista da consulta vendida na Ficha (18/12/2026).
     *
     * @param  array<string, array<string, mixed>>  $porFonte
     * @return list<array{endereco: string, campos: ?array<string, ?string>, visto_em: ?string, bases: int, fontes: list<string>}>
     */
    public function lista(array $porFonte): array
    {
        return array_map(fn (array $g) => $this->exibir($g), $this->grupos($porFonte));
    }

    /**
     * @param  array<string, array<string, mixed>>  $porFonte
     * @return list<array<string, mixed>>
     */
    private function grupos(array $porFonte): array
    {
        $extrator = new ExtratorAtomos;
        $grupos = [];
        foreach ($porFonte as $fonte => $bloco) {
            foreach ($extrator->extrair($fonte, $bloco) as $atomo) {
                if ($atomo->tipo !== 'endereco' || ($comparavel = EnderecoComparavel::de($atomo)) === null) {
                    continue;
                }
                $i = $this->grupoDe($grupos, $comparavel);
                if ($i === null) {
                    $grupos[] = ['ref' => $comparavel, 'endereco' => $atomo->valor, 'fontes' => [], 'visto_em' => null];
                    $i = array_key_last($grupos);
                }
                $grupos[$i]['fontes'][$fonte] = true;
                $visto = $atomo->dados['visto_em'] ?? null;
                if ($visto !== null && ($grupos[$i]['visto_em'] === null || $visto > $grupos[$i]['visto_em'])) {
                    $grupos[$i]['visto_em'] = $visto;
                    // O texto do bureau traz bairro e CEP: é o que se lê melhor.
                    $grupos[$i]['endereco'] = $atomo->valor;
                }
            }
        }

        usort($grupos, fn ($a, $b) => [$b['visto_em'] ?? '', count($b['fontes'])] <=> [$a['visto_em'] ?? '', count($a['fontes'])]);

        return $grupos;
    }

    /** @param list<array<string, mixed>> $grupos */
    private function grupoDe(array $grupos, EnderecoComparavel $comparavel): ?int
    {
        foreach ($grupos as $i => $g) {
            if ($g['ref']->mesmoLugar($comparavel)) {
                return $i;
            }
        }

        return null;
    }

    /** @return array{endereco: string, campos: ?array<string, ?string>, visto_em: ?string, bases: int, fontes: list<string>} */
    private function exibir(array $g): array
    {
        $endereco = trim((string) preg_replace('/(?:\s*-\s*){2,}/', ' - ', (string) $g['endereco']));

        return [
            'endereco' => $endereco,
            'campos' => self::campos($endereco),
            'visto_em' => $g['visto_em'] === null ? null : CarbonImmutable::parse($g['visto_em'])->format('d/m/Y'),
            'bases' => count($g['fontes']),
            'fontes' => array_values(array_map(fn ($f) => self::FONTES[$f], array_keys($g['fontes']))),
        ];
    }

    /**
     * Separa o texto da fonte nos campos de um endereço, para a tela mostrar cada um com o seu rótulo.
     * Os dois formatos que chegam:
     * "RUA X, 10 - AP 1 - CENTRO - SAO PAULO/SP - CEP 01409-000" (bureau) e
     * "R X, 10 - APTO 1 - CENTRO, SAO PAULO-SP 01409000" (localização).
     * Sem cidade nem CEP reconhecíveis devolve `null`, e a tela mostra o texto inteiro.
     *
     * @return array{logradouro: string, numero: ?string, complemento: ?string, bairro: ?string, cidade: ?string, uf: ?string, cep: ?string}|null
     */
    public static function campos(string $texto): ?array
    {
        $resto = trim($texto);
        $cep = null;
        if (preg_match('/[\s,-]*(?:CEP:?\s*)?(?<!\d)(\d{5})-?(\d{3})\s*$/iu', $resto, $m)) {
            $cep = $m[1].'-'.$m[2];
            $resto = mb_substr($resto, 0, mb_strlen($resto) - mb_strlen($m[0]));
        }
        $cidade = null;
        $uf = null;
        if (preg_match('/[\s,-]*(\p{Lu}[\p{Lu} \'.]*?)\s*[\/-]\s*(\p{Lu}{2})\s*$/u', $resto, $m)) {
            [$cidade, $uf] = [trim($m[1]), $m[2]];
            $resto = mb_substr($resto, 0, mb_strlen($resto) - mb_strlen($m[0]));
        }

        $segmentos = array_values(array_filter(
            array_map('trim', preg_split('/\s+-\s+|\s*,\s+(?=\p{L}{3,}(?:\s|$))/u', trim($resto, " \t-,")) ?: []),
            fn ($s) => $s !== '',
        ));
        if ($segmentos === [] || ($cidade === null && $cep === null)) {
            return null;
        }

        // O último pedaço é o bairro quando não é número nem complemento (AP 13B, CASA 2, BL A).
        $bairro = null;
        $ultimo = end($segmentos);
        if (count($segmentos) > 1 && ! preg_match('/\d/', $ultimo)
            && ! preg_match('/^(?:AP|APT|APTO|APARTAMENTO|BL|BLOCO|CS|CASA|SL|SALA|LJ|LOJA|CJ|CONJ|CONJUNTO|LT|LOTE|QD|QUADRA|FUNDOS|FDS)\b/u', $ultimo)) {
            $bairro = array_pop($segmentos);
        }

        // "RUA X, 10" traz o número junto; "RUA X - 10" traz no pedaço seguinte.
        $logradouro = array_shift($segmentos);
        $numero = null;
        if (preg_match('/^(.*?)[,\s]+(\d+[A-Z]?|S\/?N)$/u', $logradouro, $m) && trim($m[1], ' ,') !== '') {
            [$logradouro, $numero] = [trim($m[1], ' ,'), $m[2]];
        } elseif ($segmentos !== [] && preg_match('/^(?:\d+[A-Z]?|S\/?N)$/u', $segmentos[0])) {
            $numero = array_shift($segmentos);
        }

        return [
            'logradouro' => $logradouro,
            'numero' => $numero,
            'complemento' => $segmentos === [] ? null : implode(', ', $segmentos),
            'bairro' => $bairro,
            'cidade' => $cidade,
            'uf' => $uf,
            'cep' => $cep,
        ];
    }

    private function temEndereco(string $fonte, array $bloco): bool
    {
        return match ($fonte) {
            self::BUREAU => collect((array) ($bloco['registros'] ?? []))->contains(fn ($r) => is_array($r) && ($r['tipo'] ?? null) === 'Endereço'),
            self::LOCALIZACAO => ((array) ($bloco['enderecos'] ?? [])) !== [],
            default => ! empty($bloco['endereco']) || ! empty($bloco['logradouro']),
        };
    }
}
