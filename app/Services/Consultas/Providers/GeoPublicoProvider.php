<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Geo\ConsultaMapaRural;
use App\Services\Consultas\Geo\LeitorArcGis;
use App\Services\Consultas\Geo\LeitorWfs;
use App\Services\Consultas\Geo\OrigemIndisponivel;
use App\Services\Consultas\Geo\Poligono;
use App\Support\Cnpj;
use InvalidArgumentException;

final class GeoPublicoProvider implements ConsultaProvider
{
    public const BASES = ['ibama_embargos', 'icmbio_embargos', 'ibama_autos'];

    public function nome(): string
    {
        return 'geo_publico';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug === 'ambiental/mapa') {
            return (new ConsultaMapaRural)->consultar((string) ($params['car'] ?? ''));
        }

        $documento = preg_replace('/[.\/ -]/', '', (string) ($params['cpf'] ?? $params['cnpj'] ?? ''));
        if ($slug !== 'ambiental/documento' || ! preg_match('/^(\d{11}|\d{14})$/D', $documento)) {
            return new RespostaProvider('fatal', 422, [], 'Informe um CPF ou CNPJ válido.', billable: false, price: 0.0);
        }

        $pj = strlen($documento) === 14;
        $raiz = $pj && ($params['cnpj_abrangencia'] ?? null) !== 'estabelecimento';
        $busca = 'CPF informado';
        if ($pj) {
            $formatado = Cnpj::formatar($documento);
            $busca = $raiz ? 'Todos os estabelecimentos da raiz '.substr($formatado, 0, 10) : 'Só o CNPJ '.$formatado;
        }

        $bases = [];
        $faltantes = [];
        foreach (self::BASES as $chave) {
            $camada = config('camadas_geo.'.$chave);
            try {
                $bases[$chave] = $this->buscar($camada, $documento, $raiz);
            } catch (OrigemIndisponivel|InvalidArgumentException) {
                $faltantes[] = $camada['rotulo'];
                $bases[$chave] = null;
            }
        }

        // [] é resposta vazia e null é falha. Só uma lista com registros comprova um achado.
        $indeterminado = $faltantes && ! array_filter($bases);
        $mensagem = $faltantes ? 'Sem resposta de '.implode(', ', $faltantes).'.' : null;
        $raw = [
            'header' => ['billable' => false, 'price' => 0.0, 'requested_at' => now()->toIso8601String()],
            'data' => [['bases' => $bases, 'busca' => $busca]],
            'message' => $mensagem,
        ];

        return new RespostaProvider($indeterminado ? 'indeterminado' : 'sucesso', 200, $raw, $mensagem,
            billable: false, price: 0.0, origemRespondeu: count($faltantes) < count(self::BASES));
    }

    private function buscar(array $camada, string $documento, bool $raiz): array
    {
        $arc = $camada['tipo'] === 'arcgis';
        $leitor = $arc ? new LeitorArcGis($camada) : new LeitorWfs($camada);
        $registros = [];
        foreach ($leitor->porDocumento($documento, $raiz) as $feicao) {
            $dados = $feicao[$arc ? 'attributes' : 'properties'];
            $id = preg_replace('/\D/', '', (string) ($dados[$camada['documento']] ?? ''));
            if (! array_key_exists($camada['documento'], $dados)) {
                throw new OrigemIndisponivel($camada['rotulo']);
            }
            $corresponde = $raiz
                ? strlen($id) === 14 && str_starts_with($id, substr($documento, 0, 8))
                : $id === $documento;
            if (! $corresponde) {
                continue;
            }
            unset($dados[$camada['documento']]);
            if (strlen($id) === 14) {
                $dados['cnpj'] = Cnpj::formatar($id);
                $dados['estabelecimento'] = substr($id, 8, 4) === '0001' ? 'matriz' : 'filial';
            }
            if (! $arc && isset($feicao['geometry'])) {
                $dados['bbox'] = (new Poligono($feicao['geometry']))->bbox();
            }
            $registros[] = $dados;
        }

        return $registros;
    }
}
