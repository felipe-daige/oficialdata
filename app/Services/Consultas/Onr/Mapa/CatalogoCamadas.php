<?php

namespace App\Services\Consultas\Onr\Mapa;

use InvalidArgumentException;

/** Catálogo técnico fechado. Não altera fontes vendidas, planos ou a fonte legada CAR. */
final class CatalogoCamadas
{
    public const BASE = 'https://gis-mapas.onr.org.br/onrgisserver/rest/services/Hosted/';

    public function camada(string $chave): array
    {
        $camadas = (array) config('onr_mapa.camadas', []);
        foreach ($camadas as $id => $camada) {
            if ($chave === $id || in_array($chave, $camada['aliases'] ?? [], true)) {
                return ['chave' => $id, ...$camada];
            }
        }

        throw new InvalidArgumentException('Camada não reconhecida.');
    }

    public function selecionar(array $chaves): array
    {
        $selecionadas = [];
        foreach ($chaves as $chave) {
            $camada = $this->camada((string) $chave);
            if (! $camada['espacial']) {
                throw new InvalidArgumentException('A consulta desta camada ainda não está homologada.');
            }
            $selecionadas[$camada['chave']] = $camada;
        }

        return array_values($selecionadas);
    }

    public function publico(): array
    {
        $saida = [];
        foreach ((array) config('onr_mapa.camadas', []) as $chave => $camada) {
            $saida[] = [
                'chave' => $chave, 'nome' => $camada['nome'], 'geometria' => $camada['tipo'],
                'consulta_homologada' => $camada['espacial'],
                'habilitada' => (bool) config('onr_mapa.ativo', false) && $camada['espacial'],
                'capacidades' => $camada['capacidades'],
                'identificadores' => $camada['capacidades']['identificador'] ? array_keys($camada['identificadores']) : [],
                'origem' => 'ONR', 'exportar' => false, 'detalhar' => false,
            ];
        }

        return $saida;
    }

    /** Mudanças de contrato ou limites invalidam continuações emitidas com outra configuração. */
    public function versao(): string
    {
        return hash('sha256', json_encode(config('onr_mapa'), JSON_THROW_ON_ERROR));
    }
}
