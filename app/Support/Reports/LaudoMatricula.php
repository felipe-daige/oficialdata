<?php

namespace App\Support\Reports;

use App\Models\Processo;
use App\Services\Cartorio\LeituraMatricula;
use App\Support\Documento;

/**
 * A leitura da matrícula em campos para o laudo da Ficha: um dado por campo, no mesmo lugar sempre, em vez de
 * uma linha com tudo separado por ponto. Só organiza; não decide nada e não esconde o que a leitura não conferiu.
 */
final class LaudoMatricula
{
    /** Registros que dão um direito a alguém, sem dívida: quem recebe não é credor. */
    private const SEM_DIVIDA = ['usufruto', 'servidao', 'compromisso_compra_venda', 'inalienabilidade', 'impenhorabilidade', 'incomunicabilidade'];

    /** @return list<array{nome: string, documento: ?string, parte: ?string, desde: ?string, como: ?string, ato: ?string}> */
    public static function donos(array $leitura): array
    {
        return array_values(array_map(fn (array $p) => [
            'nome' => self::nomeDe($p), 'documento' => self::documentoDe($p), 'parte' => self::ou($p['fracao'] ?? null), 'desde' => self::ou($p['data_aquisicao'] ?? null),
            'como' => filled($p['forma_aquisicao'] ?? null) ? (LeituraMatricula::FORMAS[$p['forma_aquisicao']] ?? TextoPdf::frase($p['forma_aquisicao'])) : null,
            'ato' => self::ou($p['ato'] ?? null),
        ], (array) ($leitura['proprietarios_atuais'] ?? [])));
    }

    /**
     * Cada ônus em vigor. Campo: [rótulo, valor, ocupa a linha inteira].
     *
     * @return list<array{tipo: string, cor: string, campos: list<array{0: string, 1: string, 2: bool}>, observacao: ?string}>
     */
    public static function onus(array $leitura): array
    {
        return array_values(array_map(function (array $o) {
            $doc = (string) preg_replace('/\D/', '', (string) ($o['credor_documento'] ?? ''));
            $credor = filled($o['credor'] ?? null) ? LaudoImovel::nome($o['credor']) : (! empty($o['credor_nao_conferido']) ? 'Não conferido no documento' : null);

            return [
                'tipo' => LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Registro',
                'cor' => LaudoImovel::corDoOnus((string) ($o['tipo'] ?? '')),
                'campos' => self::campos([
                    [in_array($o['tipo'] ?? '', self::SEM_DIVIDA, true) ? 'Em favor de' : 'Credor', $credor, true], ['Valor', TextoPdf::dinheiro($o['valor'] ?? null), false], ['Registrado em', $o['data'] ?? null, false], ['Ato na matrícula', $o['ato'] ?? null, false],
                    [(strlen($doc) > 11 ? 'CNPJ' : 'CPF').(in_array($o['tipo'] ?? '', self::SEM_DIVIDA, true) ? '' : ' do credor'), $doc !== '' ? Documento::formatar($doc) : null, false],
                    ['Processo', filled($o['processo'] ?? null) ? (Processo::formatarNumero((string) $o['processo']) ?? $o['processo']) : null, true],
                ]),
                'observacao' => self::ou($o['observacao'] ?? null),
            ];
        }, (array) ($leitura['onus_vigentes'] ?? [])));
    }

    /** @return list<array{tipo: string, ato: ?string, credor: ?string, cancelado: ?string, ato_cancelamento: ?string}> */
    public static function cancelados(array $leitura): array
    {
        return array_values(array_map(fn (array $o) => [
            'tipo' => LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Registro', 'ato' => self::ou($o['ato'] ?? null), 'credor' => filled($o['credor'] ?? null) ? LaudoImovel::nome($o['credor']) : null,
            'cancelado' => self::ou($o['data_cancelamento'] ?? null), 'ato_cancelamento' => self::ou($o['ato_cancelamento'] ?? null),
        ], (array) ($leitura['onus_cancelados'] ?? [])));
    }

    /** @return list<array{data: ?string, ato: ?string, forma: string, valor: ?string, de: list<array{0: string, 1: ?string}>, para: list<array{0: string, 1: ?string}>, observacao: ?string}> */
    public static function cadeia(array $leitura): array
    {
        $pessoas = fn ($lista) => array_values(array_map(fn (array $p) => [self::nomeDe($p), self::documentoDe($p)], (array) $lista));

        return array_values(array_map(fn (array $t) => [
            'data' => self::ou($t['data'] ?? null), 'ato' => self::ou($t['ato'] ?? null), 'forma' => LeituraMatricula::FORMAS[$t['forma'] ?? ''] ?? 'Transmissão',
            'valor' => TextoPdf::dinheiro($t['valor'] ?? null), 'de' => $pessoas($t['transmitentes'] ?? []), 'para' => $pessoas($t['adquirentes'] ?? []), 'observacao' => self::ou($t['observacao'] ?? null),
        ], (array) ($leitura['cadeia'] ?? [])));
    }

    /**
     * Cada processo citado num ônus, já formatado por MontarRelatorioImovel::processosOnus().
     *
     * @return list<array{tipo: string, onus: string, campos: list<array{0: string, 1: string, 2: bool}>}>
     */
    public static function processos(array $processosOnus): array
    {
        return array_values(array_map(function (array $p) {
            $lido = ($p['consultado'] ?? false) === true;
            $ultima = (array) ($p['ultima_movimentacao'] ?? []);

            return [
                'tipo' => TextoPdf::frase($p['classe'] ?? null) ?: 'Processo',
                'onus' => trim((LeituraMatricula::TIPOS_ONUS[$p['tipo_onus'] ?? ''] ?? 'Registro').' '.(filled($p['ato'] ?? null) ? "({$p['ato']})" : '')),
                'campos' => self::campos([
                    ['Número', $p['numero_formatado'] ?? null, true],
                    ['Tribunal', $p['tribunal_sigla'] ?? null, false],
                    ['Situação', $lido ? (['arquivado' => 'Encerrado', 'suspenso' => 'Suspenso', 'em_andamento' => 'Em andamento'][$p['situacao'] ?? ''] ?? 'Não informada') : TextoPdf::frase($p['motivo_texto'] ?? 'Não consultado'), ! $lido],
                    ['Valor da causa', is_numeric($p['valor'] ?? null) ? TextoPdf::dinheiro('R$ '.number_format((float) $p['valor'], 2, ',', '.')) : null, false],
                    ['Partes', implode(', ', array_map(LaudoImovel::nome(...), (array) ($p['partes'] ?? []))), true],
                    ['Última movimentação', trim((\App\Support\DataBr::formatar($ultima['data'] ?? null) ?: '').(filled($ultima['texto'] ?? null) ? ': '.TextoPdf::frase($ultima['texto']) : ''), ' :'), true],
                ]),
            ];
        }, $processosOnus));
    }

    /** Tira o campo vazio: rótulo sem valor só atrapalha. */
    private static function campos(array $campos): array
    {
        return array_values(array_map(fn ($c) => [$c[0], trim((string) $c[1]), $c[2]], array_filter($campos, fn ($c) => trim((string) $c[1]) !== '')));
    }

    private static function nomeDe(array $p): string
    {
        return LaudoImovel::nome($p['nome'] ?? null) ?: (! empty($p['nome_nao_conferido']) ? 'Nome não conferido no documento' : 'Nome ilegível');
    }

    private static function documentoDe(array $p): ?string
    {
        if (filled($p['documento'] ?? null)) {
            $doc = (string) $p['documento'];

            return (strlen((string) preg_replace('/\W/', '', $doc)) > 11 ? 'CNPJ ' : 'CPF ').(Documento::formatar($doc) ?? $doc);
        }

        return ! empty($p['documento_ilegivel']) ? 'Documento ilegível' : null;
    }

    private static function ou(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v !== '' ? $v : null;
    }
}
