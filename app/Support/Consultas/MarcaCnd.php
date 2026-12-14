<?php

namespace App\Support\Consultas;

use App\Support\Uf;
use Illuminate\Support\Str;

/** Identidade da origem territorial da CND, independente de quem executou a consulta. */
final class MarcaCnd
{
    private static ?array $catalogo = null;

    public static function para(string $chave, array $dados): ?array
    {
        if (! in_array($chave, ['cnd_estadual', 'cnd_estadual_propria', 'cnd_estadual_direta_mg', 'cnd_municipal', 'cnd_municipal_direta'], true)) {
            return null;
        }

        $locais = [
            (array) ($dados[$chave] ?? []),
            (array) ($dados['_alvo_contexto'] ?? []),
            (array) ($dados['endereco'] ?? []),
            $dados,
        ];
        $uf = '';
        foreach ($locais as $local) {
            $candidata = self::texto($local['uf'] ?? null);
            if ($candidata !== '') {
                $uf = Uf::normalizar($candidata);
                break;
            }
        }

        // A chave deste caminho próprio só pode emitir em MG.
        if ($chave === 'cnd_estadual_direta_mg') {
            $uf = 'MG';
        }
        if ($uf === '') {
            return null;
        }

        $catalogo = self::$catalogo ??= json_decode(
            file_get_contents(resource_path('data/marcas-cnd.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (in_array($chave, ['cnd_estadual', 'cnd_estadual_propria', 'cnd_estadual_direta_mg'], true)) {
            return self::apresentar($catalogo['estados'][$uf] ?? null);
        }

        foreach ($locais as $local) {
            $cidade = self::texto($local['municipio'] ?? null);
            $ufLocal = self::texto($local['uf'] ?? null);
            // Nunca combinar a cidade da sede com a UF escolhida fora dela.
            if ($cidade !== '' && ($ufLocal === '' || Uf::normalizar($ufLocal) === $uf)) {
                return self::apresentar($catalogo['municipios'][strtolower($uf).':'.Str::slug($cidade)] ?? null);
            }
        }

        return null;
    }

    /**
     * Brasão da prefeitura pela cidade e UF, do mesmo acervo (`resources/data/marcas-cnd.json`).
     * Usado pela certidão de IPTU por cidade (08/12/2026), que é uma prefeitura só.
     *
     * @return array{nome?: string, logo?: string, logo_fundo?: string}|null
     */
    public static function municipio(string $uf, string $cidade): ?array
    {
        $uf = Uf::normalizar($uf);
        if ($uf === '' || trim($cidade) === '') {
            return null;
        }
        $catalogo = self::$catalogo ??= json_decode(
            file_get_contents(resource_path('data/marcas-cnd.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        return self::apresentar($catalogo['municipios'][strtolower($uf).':'.Str::slug($cidade)] ?? null);
    }

    private static function texto(mixed $valor): string
    {
        return is_string($valor) ? trim($valor) : '';
    }

    /** Procedência, resolução e hash ficam no acervo interno, fora do payload da tela. */
    private static function apresentar(?array $marca): ?array
    {
        return $marca === null ? null : array_intersect_key($marca, array_flip(['nome', 'logo', 'logo_fundo']));
    }
}
