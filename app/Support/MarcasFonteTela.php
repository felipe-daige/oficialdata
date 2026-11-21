<?php

namespace App\Support;

/**
 * Mapa de marcas institucionais para telas que desenham a lista de fontes NO NAVEGADOR (o chat do
 * assistente). Vai uma vez no HTML da página, nunca no resultado de ferramenta: ali cada chave
 * custaria token do modelo em toda leitura de catálogo.
 *
 * Mesma resolução de `CatalogoFontesAvulsas::marcaOrgao()` e do `x-icone-fonte`: `orgaos.por_fonte`
 * aponta a marca, e as fontes do registro de imóveis saem SEM logo (`RegistroImoveisApresentacao`).
 */
final class MarcasFonteTela
{
    /**
     * @return array{m: array<string, array{0: string, 1: string|null}>, f: array<string, string>, s: array<string, string>}
     *                                                                                                                       m = marca → [url do logo, cor de fundo]; f = chave da fonte → marca; s = sigla curada da fonte
     */
    public static function mapa(): array
    {
        $marcas = [];
        $fontes = [];
        $siglas = [];
        foreach ((array) config('orgaos.por_fonte', []) as $chave => $marca) {
            $chave = (string) $chave;
            if (RegistroImoveisApresentacao::fonte($chave)) {
                $siglas[$chave] = SiglaFonte::de($chave, '');

                continue;
            }
            $logo = is_string($marca) ? config("orgaos.marcas.{$marca}.logo") : null;
            if (! is_string($logo) || $logo === '') {
                continue;
            }
            $fundo = config("orgaos.marcas.{$marca}.logo_fundo");
            $marcas[$marca] ??= [asset($logo), is_string($fundo) && $fundo !== '' ? $fundo : null];
            $fontes[$chave] = $marca;
        }
        foreach ((array) config('orgaos.siglas', []) as $chave => $sigla) {
            if (is_string($sigla) && $sigla !== '') {
                $siglas[(string) $chave] ??= mb_substr($sigla, 0, SiglaFonte::MAX);
            }
        }

        return ['m' => $marcas, 'f' => $fontes, 's' => $siglas];
    }
}
