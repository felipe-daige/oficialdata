<?php

namespace App\Services\Relatorios;

use App\Services\Mapas\ImagensLocalizacaoComprovante;
use App\Support\Bem;
use App\Support\Mapas\EnderecoTexto;

class LocalizacaoBensPdf
{
    public function __construct(private ImagensLocalizacaoComprovante $imagens) {}

    /** Somente endereço explícito do imóvel; município, descrição e cartório não são endereço. */
    public static function endereco(array $bem): array|string|null
    {
        $endereco = $bem['endereco'] ?? data_get($bem, 'detalhes.endereco');
        if (is_string($endereco)) {
            return trim($endereco) ?: null;
        }
        if (! is_array($endereco)) {
            return null;
        }
        $endereco = array_filter(array_intersect_key($endereco, array_flip([
            'tipo_logradouro', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio', 'uf', 'cep',
        ])), fn ($valor) => is_string($valor) || is_numeric($valor));

        return empty($endereco['logradouro']) ? null : $endereco;
    }

    public static function rotulo(array $bem): string
    {
        $endereco = self::endereco($bem);

        return is_array($endereco) ? EnderecoTexto::formatar($endereco) : ($endereco ?? '');
    }

    /** Uma chamada por endereço na geração; nenhuma chamada durante as passadas de paginação. */
    public function preparar(array $dados): array
    {
        $vistos = [];
        $enriquecer = function (array $bem) use (&$vistos): array {
            if (! in_array($bem['tipo'] ?? '', [...Bem::TIPOS_IMOVEL, 'endereco'], true) || ! ($endereco = self::endereco($bem))) {
                return $bem;
            }
            $chave = EnderecoTexto::canonico($endereco) ?? hash('sha256', json_encode($endereco));
            if (! array_key_exists($chave, $vistos)) {
                $vistos[$chave] = $this->imagens->para($endereco);
            }
            $bem['localizacao_pdf'] = $vistos[$chave];

            return $bem;
        };
        foreach (['bens', 'basePropria', 'enderecosPrivados'] as $grupo) {
            $dados[$grupo] = array_map($enriquecer, $dados[$grupo] ?? []);
        }
        foreach ($dados['empresas'] as &$empresa) {
            $empresa['bens'] = array_map($enriquecer, $empresa['bens'] ?? []);
        }

        return $dados;
    }
}
