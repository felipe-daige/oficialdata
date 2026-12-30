<?php

namespace App\Services\Investigacao;

use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\Pdf\TextoComprovante;

final class CreditoReunido
{
    public const FONTES = ['credito_score_pf', 'credito_score_pj', 'serasa', 'quod_restritivo_acoes', 'protestos'];

    public static function montar(array $blocos, bool $incluirSemBases = false): ?array
    {
        $disponiveis = array_filter($blocos, fn ($entrada) => is_array($entrada) && is_array($entrada['bloco'] ?? null));
        if (! $incluirSemBases && ! array_intersect_key($disponiveis, array_flip(array_slice(self::FONTES, 0, 4)))) {
            return null;
        }

        $boaVista = isset($disponiveis['credito_score_pj']) ? 'credito_score_pj' : 'credito_score_pf';
        if (isset($disponiveis['credito_score_pf'], $disponiveis['credito_score_pj'])
            && ($disponiveis['credito_score_pf']['data'] ?? '') >= ($disponiveis['credito_score_pj']['data'] ?? '')) {
            $boaVista = 'credito_score_pf';
        }
        $bases = $dividas = [];
        $parcial = false;
        $nada = array_intersect_key($disponiveis, array_flip(array_slice(self::FONTES, 0, 4))) !== [];
        foreach ([
            'boavista' => [$boaVista, 'Boa Vista'],
            'serasa' => ['serasa', 'Serasa'],
            'quod' => ['quod_restritivo_acoes', 'Quod'],
        ] as $base => [$fonte, $nome]) {
            $entrada = $disponiveis[$fonte] ?? null;
            $consultada = $entrada !== null;
            $bloco = $entrada['bloco'] ?? [];
            $negativacoes = $base === 'quod' ? self::quod($bloco) : CreditoEstudio::ler($bloco)['negativacoes'];
            $status = self::status($bloco['status'] ?? null);
            $respondeu = $consultada && ! self::incerta($bloco)
                && ($negativacoes !== null || in_array($status, ['POSITIVA', 'NEGATIVA'], true));
            $itens = $respondeu ? ($negativacoes['registros'] ?? []) : [];
            $quantidade = $respondeu ? ($negativacoes['total'] ?? 0) : null;
            $score = $base === 'quod' ? null : self::score($bloco);
            $bases[] = ['chave' => $base, 'nome' => $nome, 'consultada' => $consultada, 'respondeu' => $respondeu,
                'data' => self::texto($entrada['data'] ?? null), 'quantidade' => $quantidade, 'score' => $score];

            if ($consultada) {
                $nada = $nada && $respondeu && $quantidade === 0 && ! in_array($status, ['POSITIVA', 'POSITIVO'], true)
                    && ($negativacoes['protestos'] ?? 0) === 0 && self::quantidade($bloco['cheques_sem_fundo'] ?? null) === 0;
            }
            $parcial = $parcial || $quantidade > count($itens);
            foreach ($itens as $item) {
                $centavos = self::centavos($item['valor'] ?? null);
                $parcial = $parcial || $centavos === null;
                self::unir($dividas, $base, self::texto($item['credor'] ?? null), $centavos, self::data($item['debito'] ?? null));
            }
        }

        $protestos = self::protestos($disponiveis);
        $consulta_protestos = isset($disponiveis['protestos']) ? [
            'data' => self::texto($disponiveis['protestos']['data'] ?? null),
            'respondeu' => ($protestos['fonte'] ?? null) === 'protestos',
        ] : null;
        $nada = $nada && ($consulta_protestos['respondeu'] ?? true) && ($protestos['quantidade'] ?? 0) === 0 && ! (($protestos['valor'] ?? null) > 0);
        usort($dividas, fn ($a, $b) => ($b['centavos'] ?? -1) <=> ($a['centavos'] ?? -1));
        $total = array_sum(array_column($dividas, 'centavos')) / 100.0;
        $dividas = array_map(fn ($d) => [
            'credor' => $d['credor'], 'valor' => $d['centavos'] === null ? null : $d['centavos'] / 100.0,
            'data' => $d['data'], 'bases' => $d['bases'],
        ], $dividas);
        $quantidade = count($dividas);

        $registrosProtestos = $protestos['registros'] ?? [];
        $anos = self::anos($dividas, $registrosProtestos);
        $datasProtestos = array_filter(array_map(fn ($r) => self::data($r['desde'] ?? null), $registrosProtestos));
        usort($datasProtestos, fn ($a, $b) => TextoComprovante::ordemData($b) <=> TextoComprovante::ordemData($a));
        $ultimo_protesto = $datasProtestos[0] ?? null;

        return compact('bases', 'dividas', 'total', 'quantidade', 'parcial', 'protestos', 'consulta_protestos', 'nada', 'anos', 'ultimo_protesto')
            + ['credores' => self::credores($dividas)];
    }

    private static function anos(array $dividas, array $protestos): array
    {
        $anos = [];
        foreach (compact('dividas', 'protestos') as $tipo => $registros) {
            foreach ($registros as $registro) {
                if (($data = self::data($registro['data'] ?? $registro['desde'] ?? null)) !== null) {
                    $ano = (int) substr($data, -4);
                    $anos[$ano][$tipo][] = $registro;
                }
            }
        }
        ksort($anos);

        $linhas = [];
        foreach ($anos as $ano => $grupos) {
            $linhas[] = ['ano' => $ano] + array_map(fn ($grupo) => [
                'quantidade' => count($grupo),
                'valor' => DividaEstudio::somarValores($grupo),
            ], $grupos);
        }

        return $linhas;
    }

    private static function unir(array &$dividas, string $base, ?string $credor, ?int $centavos, ?string $data): void
    {
        $indice = null;
        $menorDiferenca = 100;
        if ($data !== null && $centavos !== null) {
            foreach ($dividas as $i => $divida) {
                if ($divida['data'] !== $data || $divida['centavos'] === null || in_array($base, $divida['bases'], true)) {
                    continue;
                }
                $distancias = array_map(fn ($valor) => abs($centavos - $valor), $divida['valores']);
                if (max($distancias) < 100 && min($distancias) < $menorDiferenca) {
                    $menorDiferenca = min($distancias);
                    $indice = $i;
                }
            }
        }
        if ($indice === null) {
            $dividas[] = compact('credor', 'centavos', 'data') + ['bases' => [$base], 'valores' => [$centavos]];

            return;
        }
        $divida = &$dividas[$indice];
        $divida['bases'][] = $base;
        $divida['valores'][] = $centavos;
        if ($divida['centavos'] % 100 === 0 && $centavos % 100 !== 0) {
            $divida['centavos'] = $centavos;
        }
        if (mb_strlen($credor ?? '') > mb_strlen($divida['credor'] ?? '')) {
            $divida['credor'] = $credor;
        }
    }

    private static function credores(array $dividas): array
    {
        $porNome = [];
        foreach ($dividas as $divida) {
            $nome = mb_strtolower($divida['credor'] ?? '');
            $porNome[$nome] = array_values(array_unique([...($porNome[$nome] ?? []), ...$divida['bases']]));
        }

        return array_map(fn ($grupo) => $grupo + ['bases' => $porNome[mb_strtolower($grupo['credor'] ?? '')]],
            DividaEstudio::porCredor($dividas, 'data'));
    }

    private static function quod(array $bloco): ?array
    {
        $negativacoes = $bloco['negativacoes'] ?? null;
        if (! is_array($negativacoes)) {
            return null;
        }
        $itens = array_filter((array) ($negativacoes['itens'] ?? []), 'is_array');
        if (! $itens && ! is_numeric($negativacoes['quantidade'] ?? null)) {
            return null;
        }
        $registros = array_map(fn ($item) => [
            'credor' => $item['credor'] ?? null, 'valor' => $item['valor'] ?? null, 'debito' => $item['ocorrido_em'] ?? null,
        ], $itens);

        return ['total' => max(count($registros), self::quantidade($negativacoes['quantidade'] ?? null)),
            'valor' => Dinheiro::lerReais($negativacoes['valor_total'] ?? null), 'registros' => $registros];
    }

    private static function protestos(array $blocos): ?array
    {
        $propria = $blocos['protestos']['bloco'] ?? [];
        $propria['status'] = self::texto($propria['status'] ?? null);
        $propria['status_consulta'] = self::texto($propria['status_consulta'] ?? null);
        if (! self::incerta($propria) && ($consulta = DividaEstudio::ler('protestos', $propria)) !== null) {
            return ['quantidade' => max($consulta['total'], count($consulta['registros'])),
                'valor' => $consulta['valor'] ?? ($consulta['nada'] ? 0.0 : null), 'fonte' => 'protestos', 'registros' => $consulta['registros']];
        }

        $serasa = $blocos['serasa']['bloco'] ?? [];
        $itens = array_filter((array) ($serasa['protestos'] ?? []), 'is_array');
        $informada = $serasa['protestos_informados'] ?? null;
        if (self::incerta($serasa) || (! is_numeric($informada) && ! $itens)) {
            return null;
        }

        $quantidade = max(self::quantidade($informada), count($itens));
        $valor = Dinheiro::lerReais($serasa['protestos_valor_total'] ?? null);
        if ($valor === null && $quantidade === count($itens)) {
            $centavos = array_map(fn ($item) => self::centavos($item['valor'] ?? null), $itens);
            $valor = in_array(null, $centavos, true) ? null : array_sum($centavos) / 100.0;
        }

        $registros = DividaEstudio::registros('protestos', ['protestos' => $itens]);

        return compact('quantidade', 'valor', 'registros') + ['fonte' => 'serasa'];
    }

    private static function score(array $bloco): ?array
    {
        if (! is_numeric($bloco['score'] ?? null)) {
            return null;
        }
        $escala = is_array($bloco['escala'] ?? null) ? $bloco['escala'] : [];
        $min = $escala['minimo'] ?? $bloco['score_minimo'] ?? null;
        $max = $escala['maximo'] ?? $bloco['score_maximo'] ?? null;

        return ['valor' => (int) $bloco['score'], 'faixa' => self::texto($bloco['score_faixa'] ?? null),
            'motivo' => self::texto($bloco['score_motivo'] ?? null),
            'escala' => is_numeric($min) && is_numeric($max) && $max > $min ? ['minimo' => (int) $min, 'maximo' => (int) $max] : null];
    }

    private static function incerta(array $bloco): bool
    {
        $incertos = ['INDETERMINADO', 'INDETERMINADA', 'INDISPONIVEL', 'INDISPONÍVEL', 'NAO_CONSULTADA',
            'PENDENTE', 'PROCESSANDO', 'EM_ANDAMENTO', 'EM ANDAMENTO', 'EM_EMISSAO', 'AUTORIZACAO_PENDENTE',
            'SEM_EMISSAO', 'FORA_DO_AR', 'FATAL', 'RETRY', 'ERRO', 'TIMEOUT', 'NAO_APLICAVEL'];

        return ! empty($bloco['sem_emissao']) || in_array(self::status($bloco['status'] ?? null), $incertos, true)
            || in_array(self::status($bloco['status_consulta'] ?? null), $incertos, true);
    }

    private static function status(mixed $valor): string
    {
        return mb_strtoupper(self::texto($valor) ?? '');
    }

    private static function texto(mixed $valor): ?string
    {
        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }

    private static function quantidade(mixed $valor): int
    {
        return is_numeric($valor) ? max(0, (int) $valor) : 0;
    }

    private static function centavos(mixed $valor): ?int
    {
        $reais = Dinheiro::lerReais($valor);

        return $reais !== null && is_finite($reais) && abs($reais) < PHP_INT_MAX / 100
            ? (int) round($reais * 100) : null;
    }

    private static function data(mixed $valor): ?string
    {
        $data = DataBr::formatar(self::texto($valor));
        if ($data === null || ! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#D', $data, $partes)
            || ! checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
            return null;
        }

        return $data;
    }
}
