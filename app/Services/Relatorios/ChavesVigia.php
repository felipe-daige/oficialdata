<?php

namespace App\Services\Relatorios;

/**
 * Vigia até a escritura: o que identifica um processo, um protesto e um ato da matrícula de uma
 * rodada para outra (spec local 2026-12-08-vigia-escritura-design.md).
 *
 * 🔴 Fonte que não respondeu nunca vira "nada novo": volta em `nao_responderam` (ou `respondeu`
 * falso) para a rodada sair "não conferida". Fonte fora da composição (`NAO_CONSULTADA`) não conta.
 */
class ChavesVigia
{
    public function __construct(private LeitorResultados $leitor) {}

    /**
     * @param  list<string>  $fontes  as do lote; `protestos` é ignorada aqui
     * @return array{chaves: array<string, array{numero: string, fonte: string, distribuicao: ?string, classe: ?string}>, nao_responderam: list<string>}
     */
    public function processos(array $dados, array $fontes): array
    {
        $chaves = [];
        $nao = [];
        foreach ($fontes as $fonte) {
            if ($fonte === 'protestos') {
                continue;
            }
            $situacao = $this->leitor->situacao($dados, $fonte);
            if ($situacao === LeitorResultados::NAO_RESPONDEU) {
                $nao[] = $fonte;

                continue;
            }
            foreach ($this->leitor->registros($dados, $fonte) as $r) {
                $numero = (string) ($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? $r['numero_cnj'] ?? '');
                $digitos = preg_replace('/\D/', '', $numero);
                if ($digitos === '') {
                    continue;
                }
                $chaves[$digitos] ??= [
                    'numero' => trim($numero),
                    'fonte' => $fonte,
                    'distribuicao' => filled($r['distribuicao'] ?? null) ? (string) $r['distribuicao'] : null,
                    'classe' => filled($r['classe'] ?? null) ? (string) $r['classe'] : null,
                ];
            }
        }

        return ['chaves' => $chaves, 'nao_responderam' => $nao];
    }

    /**
     * Com datas, um protesto por `uf|cidade|data|valor`; sem elas, o cartório (`uf|cidade`) com a
     * quantidade. Novo é chave que não existia ou quantidade que subiu.
     *
     * @return array{chaves: array<string, array{uf: string, cidade: string, data: ?string, valor: ?float, quantidade: int}>, respondeu: bool}
     */
    public function protestos(array $dados): array
    {
        if ($this->leitor->situacao($dados, 'protestos') === LeitorResultados::NAO_RESPONDEU) {
            return ['chaves' => [], 'respondeu' => false];
        }
        $bloco = (array) ($this->leitor->bloco($dados, 'protestos') ?? []);
        $chaves = [];
        $registros = array_values(array_filter((array) ($bloco['registros'] ?? []), 'is_array'));
        if ($registros !== []) {
            foreach ($registros as $r) {
                $item = [
                    'uf' => strtoupper((string) ($r['uf'] ?? '')),
                    'cidade' => (string) ($r['cidade'] ?? ''),
                    'data' => filled($r['data_protesto'] ?? null) ? (string) $r['data_protesto'] : null,
                    'valor' => isset($r['valor_protestado']) && is_numeric($r['valor_protestado']) ? round((float) $r['valor_protestado'], 2) : null,
                ];
                $chave = implode('|', [$item['uf'], mb_strtoupper($item['cidade']), $item['data'], $item['valor']]);
                $chaves[$chave] = $item + ['quantidade' => ($chaves[$chave]['quantidade'] ?? 0) + 1];
            }
        } else {
            foreach (array_filter((array) ($bloco['cartorios'] ?? []), 'is_array') as $c) {
                $item = ['uf' => strtoupper((string) ($c['uf'] ?? '')), 'cidade' => (string) ($c['cidade'] ?? ''), 'data' => null, 'valor' => null];
                $chave = $item['uf'].'|'.mb_strtoupper($item['cidade']);
                $chaves[$chave] = $item + ['quantidade' => ($chaves[$chave]['quantidade'] ?? 0) + max(1, (int) ($c['quantidade'] ?? 1))];
            }
        }

        return ['chaves' => $chaves, 'respondeu' => true];
    }

    /**
     * Atos da leitura da matrícula: transmissões (`cadeia`), ônus e cancelamentos.
     *
     * @return array<string, string> ato normalizado => transmissao|onus|cancelamento
     */
    public function atos(array $leitura): array
    {
        $atos = [];
        foreach ((array) ($leitura['cadeia'] ?? []) as $t) {
            $this->ato($atos, $t['ato'] ?? null, 'transmissao');
        }
        foreach (array_merge((array) ($leitura['onus_vigentes'] ?? []), (array) ($leitura['onus_cancelados'] ?? [])) as $o) {
            $this->ato($atos, $o['ato'] ?? null, 'onus');
            $this->ato($atos, $o['ato_cancelamento'] ?? null, 'cancelamento');
        }

        return $atos;
    }

    /** "r 3", "R.5", "R.-5", "av7" viram "R-3", "R-5", "R-5", "AV-7"; outro formato fica em maiúsculas, sem espaço. */
    public static function normalizarAto(?string $ato): string
    {
        $limpo = mb_strtoupper(preg_replace('/\s+/', '', (string) $ato) ?? '');

        return preg_match('/^(AV|R)[.\-]*(\d+)$/', $limpo, $m) ? $m[1].'-'.$m[2] : $limpo;
    }

    /** @param  array<string, string>  $atos */
    private function ato(array &$atos, mixed $ato, string $tipo): void
    {
        $chave = self::normalizarAto(is_scalar($ato) ? (string) $ato : null);
        if ($chave !== '') {
            $atos[$chave] ??= $tipo;
        }
    }
}
