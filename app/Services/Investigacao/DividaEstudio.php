<?php

namespace App\Services\Investigacao;

use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\MunicipiosIbge;
use App\Support\Pdf\TextoComprovante;

final class DividaEstudio
{
    public const CHAVES = ['protestos', 'pgfn_devedores', 'pge_sp_divida_ativa'];

    /** Cadastros de inadimplentes. Podem repetir a inscrição que a dívida ativa já publicou. */
    public const CADIN = ['cadin_nacional', 'sefaz_sp_cadin', 'sefaz_mg_cadin', 'pref_sp_cadin'];

    public static function ehFonte(string $chave): bool
    {
        return in_array($chave, self::CHAVES, true);
    }

    public static function ler(string $chave, array $bloco): ?array
    {
        $status = mb_strtoupper(trim((string) ($bloco['status'] ?? '')));
        $statusConsulta = mb_strtoupper(trim((string) ($bloco['status_consulta'] ?? '')));
        $incertos = ['INDETERMINADO', 'INDETERMINADA', 'INDISPONIVEL', 'INDISPONÍVEL', 'ERRO', 'TIMEOUT',
            'PENDENTE', 'PROCESSANDO', 'EM_ANDAMENTO', 'EM ANDAMENTO', 'EM_EMISSAO', 'NAO_CONSULTADA',
            'AUTORIZACAO_PENDENTE', 'SEM_EMISSAO', 'FORA_DO_AR', 'FATAL', 'RETRY'];
        if (! self::ehFonte($chave) || ! empty($bloco['sem_emissao'])
            || in_array($status, $incertos, true) || in_array($statusConsulta, $incertos, true)) {
            return null;
        }

        $registros = self::registros($chave, $bloco);
        $informado = $bloco['total_registros'] ?? $bloco['total_titulos'] ?? $bloco['total'] ?? null;
        $informado = is_numeric($informado) && $informado >= 0 ? (int) $informado : null;
        $total = $informado ?? count($registros);
        $valor = Dinheiro::lerReais($bloco['total_divida'] ?? null) ?? Dinheiro::lerReais($bloco['valor_total'] ?? null);
        $positivo = in_array($status, ['POSITIVA', 'POSITIVO', 'CONSTA'], true);
        $lista = self::lista($chave, $bloco);
        $nada = false;
        if (! $registros && $total === 0 && ! ($valor > 0)) {
            $negativos = ['NEGATIVA', 'NEGATIVO', 'NADA CONSTA', 'NAO_ENCONTRADO', 'NAO_ENCONTRADA', 'NADA_ENCONTRADO', 'SEM_RESULTADOS'];
            $negativo = in_array($status, $negativos, true) || in_array($statusConsulta, $negativos, true);
            $nada = ! $positivo && ($bloco['nada_consta'] ?? ($negativo || ($informado === 0 && ! $lista))) === true;
            if (! $nada && ! $positivo) {
                return null;
            }
        }

        $completo = self::detalhesCompletos($chave, $lista, count($registros), $informado);
        if ($valor === null && $registros && $completo) {
            $valor = self::somarValores($registros);
        }

        return compact('nada', 'total', 'valor', 'registros');
    }

    public static function registros(string $chave, array $bloco, bool $legado = false): array
    {
        $linhas = [];
        $orgao = match ($chave) {
            'pgfn_devedores' => 'PGFN',
            'pge_sp_divida_ativa' => 'PGE-SP',
            default => null,
        };
        foreach (self::lista($chave, $bloco, $legado) as $grupo) {
            if (! is_array($grupo) || ! $grupo) {
                continue;
            }
            $itens = $grupo['debitos'] ?? [$grupo];
            if (! $legado && self::naturezaSemDetalhe($chave, $grupo)) {
                continue;
            }
            $grupo = array_filter($grupo, 'is_scalar');
            foreach ((array) $itens as $item) {
                if (! is_array($item) || ! ($r = array_filter($item, 'is_scalar'))) {
                    continue;
                }
                $linhas[] = [
                    'credor' => $r['cartorio'] ?? $r['credor'] ?? self::orgao($r) ?? $orgao ?? (in_array($chave, self::CADIN, true) ? ($r['origem'] ?? null) : null),
                    'origem' => $r['origem'] ?? $r['receita'] ?? $grupo['descricao'] ?? null,
                    'valor' => Dinheiro::lerReais($r['valor_protestado'] ?? $r['valor_divida'] ?? $r['normalizado_valor_atualizado']
                        ?? $r['normalizad_valor_atualizado'] ?? $r['valor_atualizado'] ?? $r['valor'] ?? $r['total'] ?? null),
                    'desde' => DataBr::formatar($r['data_protesto'] ?? $r['data_inscricao'] ?? $r['desde'] ?? ($legado ? null : ($r['inscrita_em'] ?? null))),
                    'cidade' => self::cidade($r), 'uf' => $r['uf'] ?? null,
                ] + self::pendencias($r);
            }
        }

        return $linhas;
    }

    /** O CADIN paulistano repete o órgão no departamento: "CET - CET", "Procuradoria - Fiscal da Procuradoria". */
    public static function orgao(array $registro): ?string
    {
        $nome = $registro['orgao_responsavel'] ?? null;
        if (! is_string($nome) || blank($nome)) {
            return null;
        }
        $partes = array_map('trim', explode(' - ', $nome, 2));

        return count($partes) === 2 && mb_stripos($partes[1], $partes[0]) !== false ? $partes[1] : trim($nome);
    }

    private static function cidade(array $registro): ?string
    {
        $cidade = $registro['cidade'] ?? $registro['municipio'] ?? null;

        return is_string($cidade) && is_string($registro['uf'] ?? null)
            ? MunicipiosIbge::canonico($registro['uf'], $cidade) ?? $cidade : $cidade;
    }

    public static function lugar(array $registro): ?string
    {
        return implode(', ', array_filter([self::cidade($registro), $registro['uf'] ?? null], fn ($v) => is_string($v) && filled($v))) ?: null;
    }

    /** O que o CADIN paulistano publica no lugar do valor e da data, que ele não informa. */
    public static function pendencias(array $registro): array
    {
        $quantas = $registro['pendencias'] ?? null;
        $onde = $registro['local_para_regularizacao'] ?? null;

        return (is_numeric($quantas) && $quantas > 0 ? ['pendencias' => (int) $quantas] : [])
            + (is_string($onde) && filled($onde) ? ['regularizar' => trim($onde)] : []);
    }

    private static function lista(string $chave, array $bloco, bool $legado = false): array
    {
        $lista = (array) ($bloco['registros'] ?? $bloco['protestos'] ?? []);

        return ! $legado && ! $lista && $chave === 'protestos' && filled($bloco['data_protesto'] ?? null) ? [$bloco] : $lista;
    }

    private static function naturezaSemDetalhe(string $chave, array $grupo): bool
    {
        return $chave === 'pgfn_devedores' && (isset($grupo['descricao']) || isset($grupo['total']))
            && ! isset($grupo['debitos']) && ! isset($grupo['inscricao']) && ! isset($grupo['valor_divida']) && ! isset($grupo['valor']);
    }

    private static function detalhesCompletos(string $chave, array $lista, int $quantidade, ?int $informado): bool
    {
        $esperados = 0;
        $agrupado = false;
        foreach ($lista as $grupo) {
            if (! is_array($grupo) || self::naturezaSemDetalhe($chave, $grupo)) {
                return false;
            }
            $agrupado = $agrupado || isset($grupo['debitos']);
            $itens = (array) ($grupo['debitos'] ?? [$grupo]);
            if (! $itens) {
                return false;
            }
            $esperados += count($itens);
        }

        // Na PGFN o total publicado pode contar naturezas, enquanto as linhas contam inscrições.
        $detalhados = $chave === 'pgfn_devedores' && $agrupado ? count($lista) : $quantidade;

        return $quantidade === $esperados && $detalhados >= ($informado ?? 0);
    }

    public static function somarValores(array $registros): ?float
    {
        $centavos = 0;
        foreach ($registros as $registro) {
            if (($registro['valor'] ?? null) === null) {
                return null;
            }
            $centavos += (int) round($registro['valor'] * 100);
        }

        return $registros ? $centavos / 100 : null;
    }

    public static function porCredor(array $registros, string $campoData = 'desde'): array
    {
        $grupos = [];
        foreach ($registros as $registro) {
            $credor = trim((string) ($registro['credor'] ?? ''));
            $grupos[mb_strtolower($credor)][] = $registro;
        }
        $linhas = [];
        foreach ($grupos as $grupo) {
            $ultimaData = null;
            $ordem = '';
            foreach ($grupo as $registro) {
                $data = $registro[$campoData] ?? null;
                if (($atual = TextoComprovante::ordemData($data)) > $ordem) {
                    $ultimaData = TextoComprovante::data($data);
                    $ordem = $atual;
                }
            }
            $linhas[] = [
                'credor' => trim((string) ($grupo[0]['credor'] ?? '')) ?: null,
                'quantidade' => count($grupo), 'valor' => self::somarValores($grupo), 'ultima_data' => $ultimaData,
            ];
        }
        usort($linhas, fn ($a, $b) => ($b['valor'] ?? -INF) <=> ($a['valor'] ?? -INF));

        return $linhas;
    }
}
