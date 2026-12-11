<?php

namespace App\Support\Publico;

use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;

/**
 * O que o visitante digitou na porta pública, guardado até ele ter conta.
 *
 * Antes disto (até 20/11/2026) a busca da home mandava CPF direto para o cadastro com
 * `?origem=home-cpf` e o documento se perdia: a conta nascia e caía num painel vazio, e a
 * pessoa tinha de redigitar o que já tinha digitado. Em 30 dias, 42 contas criadas e 2 com
 * consulta. Agora o valor fica na SESSÃO (nunca na URL: CPF em querystring vai para log de
 * acesso, Referer e analytics) e o pós-cadastro/pós-login abre a consulta já preenchida:
 *
 * - documento (CPF/CNPJ) → `/app/consultas?documento=`, etapa de alvos com o documento no campo;
 * - matrícula → `/app/consultas?matricula=`, que abre o modal "Consultar matrícula" com o número
 *   (UF, município e cartório continuam sendo escolhidos lá dentro, com preço por cartório).
 *
 * docs/produtos/consulta-publica/README.md
 */
final class ConsultaPretendida
{
    private const CHAVE = 'consulta_pretendida';

    public const DOCUMENTO = 'documento';

    public const MATRICULA = 'matricula';

    /** Guarda o documento se for CPF ou CNPJ válido. Devolve os dígitos guardados ou null. */
    public static function guardar(?string $bruto): ?string
    {
        $documento = Documento::normalizar($bruto);
        if (! self::documentoAceito($documento)) {
            return null;
        }

        session()->put(self::CHAVE, ['tipo' => self::DOCUMENTO, 'valor' => $documento]);

        return $documento;
    }

    /** Guarda o número da matrícula (ou CNM). Devolve o número normalizado ou null. */
    public static function guardarMatricula(?string $bruto): ?string
    {
        $matricula = self::normalizarMatricula($bruto);
        if ($matricula === null) {
            return null;
        }

        session()->put(self::CHAVE, ['tipo' => self::MATRICULA, 'valor' => $matricula]);

        return $matricula;
    }

    public static function documento(): ?string
    {
        [$tipo, $valor] = self::lida();

        return $tipo === self::DOCUMENTO ? $valor : null;
    }

    public static function matricula(): ?string
    {
        [$tipo, $valor] = self::lida();

        return $tipo === self::MATRICULA ? $valor : null;
    }

    /** Destino interno do que foi pretendido, consumindo-o (vale uma vez). */
    public static function consumirDestino(): ?string
    {
        [$tipo, $valor] = self::lida();
        session()->forget(self::CHAVE);

        return match ($tipo) {
            self::DOCUMENTO => self::destinoPara($valor),
            self::MATRICULA => self::destinoParaMatricula($valor),
            default => null,
        };
    }

    public static function destinoPara(string $documento): string
    {
        return '/app/consultas?'.http_build_query(['documento' => $documento]);
    }

    public static function destinoParaMatricula(string $matricula): string
    {
        return '/app/consultas?'.http_build_query(['matricula' => $matricula]);
    }

    /**
     * "matrícula nº 12.345", "mat. 12345", "CNM 123456.2.0012345-67" → "12.345", "12345", …
     * Mesmo alfabeto da máscara `codigo` do campo `imovel_matricula` (letras, dígitos, `.`, `-`,
     * `/`; 40 caracteres) e pelo menos um dígito.
     */
    public static function normalizarMatricula(?string $bruto): ?string
    {
        $v = trim((string) $bruto);
        $v = preg_replace('/^(matr[ií]cula|matr\.?|mat\.?|cnm)\s*(n[º°o]?\.?)?\s*[:#\-]?\s*/iu', '', $v) ?? '';
        $v = strtoupper(preg_replace('/[^A-Za-z0-9.\-\/]/', '', $v) ?? '');

        if ($v === '' || strlen($v) > 40 || ! preg_match('/\d/', $v)) {
            return null;
        }

        return $v;
    }

    /** O texto digitado é uma matrícula? Prefixo explícito ou CNM (16 dígitos). */
    public static function pareceMatricula(?string $bruto): bool
    {
        $v = trim((string) $bruto);
        if (preg_match('/^(matr[ií]cula|matr\.?|mat\.?|cnm)\b/iu', $v)) {
            return true;
        }

        return (bool) preg_match('/^\d{16}$/', preg_replace('/[.\-\s]/', '', $v) ?? '');
    }

    /** `***.982.247-**` — o visitante reconhece o que digitou sem a página exibir o CPF inteiro. */
    public static function mascarado(string $documento): string
    {
        if (strlen($documento) === 11) {
            return '***.'.substr($documento, 3, 3).'.'.substr($documento, 6, 3).'-**';
        }

        return Cnpj::formatar($documento);
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function lida(): array
    {
        $salvo = session()->get(self::CHAVE);
        // Sessão gravada no formato de 20/11 (string pura = documento).
        if (is_string($salvo)) {
            $salvo = ['tipo' => self::DOCUMENTO, 'valor' => $salvo];
        }
        if (! is_array($salvo) || ! is_string($salvo['valor'] ?? null)) {
            return [null, null];
        }

        return match ($salvo['tipo'] ?? null) {
            self::DOCUMENTO => self::documentoAceito($salvo['valor']) ? [self::DOCUMENTO, $salvo['valor']] : [null, null],
            self::MATRICULA => self::normalizarMatricula($salvo['valor']) !== null ? [self::MATRICULA, $salvo['valor']] : [null, null],
            default => [null, null],
        };
    }

    /** CPF ou CNPJ (inclusive alfanumérico) com dígito verificador fechando. */
    public static function documentoAceito(string $documento): bool
    {
        return match (strlen($documento)) {
            11 => Cpf::valido($documento),
            14 => Cnpj::valido($documento),
            default => false,
        };
    }
}
