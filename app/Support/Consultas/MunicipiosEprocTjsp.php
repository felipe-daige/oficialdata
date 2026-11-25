<?php

namespace App\Support\Consultas;

use Illuminate\Support\Str;

/**
 * Endereço do alvo na grafia do formulário de pedido do eproc do TJSP (`certidoes.tjsp.jus.br`).
 *
 * O pedido exige país, estado e município mesmo com "declaro não conhecer o endereço", e sai sob a
 * declaração de veracidade dos dados — então o endereço é o do ALVO, nunca um padrão. O `estado` é
 * o código IBGE da UF; o `municipio` é um id INTERNO do TJSP, que só o `GET /municipios/{estado}`
 * autenticado publica.
 *
 * Arquivo ESTÁTICO (`resources/data/tjsp-eproc-municipios.json`, 5.568 municípios lidos pela
 * sessão gov.br em 2026-09-29, 27 GETs, nenhum ato): consultar a origem a cada pedido exigiria uma
 * rota nova no RPA só para ler uma tabela que muda uma vez por década. Município que o TJSP grafa
 * diferente do IBGE (34 casos, ex.: "PARATI") não casa, e o alvo fica com a revenda — nunca chute.
 *
 * Vale também para o TJMS (`certidoes.tjms.jus.br`, mesmo sistema): as 27 UFs lidas pela sessão do
 * TJMS em 23/11/2026 deram os MESMOS 5.568 ids e os mesmos códigos de UF.
 */
final class MunicipiosEprocTjsp
{
    /** @var array<string, array{codigo: int, municipios: array<string, int>}>|null */
    private static ?array $tabela = null;

    /** @var array<string, array<string, int>> chave normalizada → id, por UF */
    private static array $indice = [];

    /** @return array{estado: string, municipio: string}|null */
    public static function endereco(?string $uf, ?string $municipio): ?array
    {
        $uf = strtoupper(trim((string) $uf));
        $chave = self::chave((string) $municipio);
        $dados = self::tabela()[$uf] ?? null;

        if ($dados === null || $chave === '') {
            return null;
        }

        if (! isset(self::$indice[$uf])) {
            self::$indice[$uf] = [];
            foreach ($dados['municipios'] as $nome => $id) {
                self::$indice[$uf][self::chave($nome)] = (int) $id;
            }
        }

        $id = self::$indice[$uf][$chave] ?? null;

        return $id === null ? null : ['estado' => (string) $dados['codigo'], 'municipio' => (string) $id];
    }

    /** @return array<string, array{codigo: int, municipios: array<string, int>}> */
    private static function tabela(): array
    {
        return self::$tabela ??= (array) json_decode(
            (string) file_get_contents(resource_path('data/tjsp-eproc-municipios.json')),
            true,
        );
    }

    /** Mesma normalização do `MunicipiosIbge`: "SAO PAULO" = "São Paulo". */
    private static function chave(string $nome): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($nome))));
    }
}
