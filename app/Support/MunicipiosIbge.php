<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Os 5.571 municípios do IBGE, por UF — a lista de onde o usuário ESCOLHE o "Município da
 * consulta" em vez de digitá-lo.
 *
 * Existe por causa do lote 748 (2026-09-24): CPF sem município no cadastro, campo em texto livre
 * deixado em branco, e a CEAT (TRT2 × TRT15 em SP) e a CND Municipal saíram "não se aplica" depois
 * de o cliente esperar a consulta inteira. Texto livre também deixa passar grafia que a origem não
 * reconhece, e o par UF + cidade vira INDISPONÍVEL.
 *
 * Arquivo ESTÁTICO (`resources/data/municipios-ibge.json`, gerado da API de localidades do IBGE
 * em 2026-09-24): a lista muda uma vez por década, e depender do IBGE em tempo de consulta poria
 * a tela de pé só enquanto ele responde. Município criado depois disso é uma linha no JSON.
 */
final class MunicipiosIbge
{
    /** @var array<string, list<string>>|null */
    private static ?array $porUf = null;

    /** @var array<string, array{0: string, 1: string}>|null código TOM → cidade e UF */
    private static ?array $porTom = null;

    /** @var array<string, array<string, string>> chave normalizada → grafia do IBGE, por UF */
    private static array $indice = [];

    /** @return list<string> Grafia do IBGE, em ordem alfabética sem acento. */
    public static function daUf(?string $uf): array
    {
        return self::todos()[strtoupper(trim((string) $uf))] ?? [];
    }

    /** Grafia oficial do município na UF, ou `null` quando ele não existe lá. */
    public static function canonico(?string $uf, ?string $nome): ?string
    {
        $uf = strtoupper(trim((string) $uf));
        $chave = self::chave((string) $nome);

        if ($uf === '' || $chave === '') {
            return null;
        }

        if (! isset(self::$indice[$uf])) {
            self::$indice[$uf] = [];
            foreach (self::daUf($uf) as $municipio) {
                self::$indice[$uf][self::chave($municipio)] = $municipio;
            }
        }

        return self::$indice[$uf][$chave] ?? null;
    }

    /**
     * O município do RIP (registro de imóvel da União): os quatro primeiros dígitos são o código TOM da Receita.
     * Tabela oficial de gov.br/receitafederal/dados/municipios.csv, baixada em 2027-01-02.
     *
     * @return array{0: string, 1: string}|null cidade e UF
     */
    public static function doRip(?string $rip): ?array
    {
        $digitos = (string) preg_replace('/\D/', '', (string) $rip);
        // RIP tem 13 dígitos. Com outro tamanho, o começo não é o município.
        if (strlen($digitos) !== 13) {
            return null;
        }
        self::$porTom ??= (array) json_decode((string) file_get_contents(resource_path('data/municipios-tom.json')), true);

        return self::$porTom[substr($digitos, 0, 4)] ?? null;
    }

    /** Dois nomes são o mesmo município (a Receita grava "SAO PAULO", o IBGE "São Paulo")? */
    public static function mesmoNome(?string $a, ?string $b): bool
    {
        $a = self::chave((string) $a);

        return $a !== '' && $a === self::chave((string) $b);
    }

    /** @return array<string, list<string>> */
    private static function todos(): array
    {
        return self::$porUf ??= (array) json_decode(
            (string) file_get_contents(resource_path('data/municipios-ibge.json')),
            true,
        );
    }

    /** Sem acento, sem caixa, pontuação vira espaço: "Pau D'Arco" = "PAU D ARCO". */
    private static function chave(string $nome): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($nome))));
    }
}
