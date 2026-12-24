<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Services\Consultas\Geo\ConsultaMapaRural;

final class MapaPropriedadeFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'mapa_propriedade';
    }

    public function slug(): string
    {
        return 'ambiental/mapa';
    }

    public function provider(): string
    {
        return 'geo_publico';
    }

    public function pronta(): bool
    {
        return $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.mapa_propriedade', 4.90);
    }

    public function params(array $alvo): array
    {
        return ['car' => trim((string) ($alvo['car'] ?? ''))];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo)['car'] !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O mapa exige o número de inscrição do imóvel no Cadastro Ambiental Rural.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if (! in_array($status, ['sucesso', 'indeterminado', 'nao_encontrado'], true)) {
            return parent::normalizar($raw, $status);
        }

        return $this->blocoFiltrado($this->mapearSucesso($raw['data'][0] ?? []) + [
            'status_consulta' => strtoupper($status),
            'consultado_em' => $raw['header']['requested_at'] ?? null,
            'mensagem' => $this->mensagem($raw),
        ]);
    }

    protected function mapearSucesso(array $data): array
    {
        if (! isset($data['imovel'])) {
            return ['medicao' => $data['medicao'] ?? null];
        }

        return [
            'identificadores' => ['car' => $data['imovel']['car']],
            'imovel' => $data['imovel'],
            'temas' => $data['temas'],
            'resumo' => $this->resumo($data['temas']),
            'parcial' => $data['parcial'],
            'medicao' => $data['medicao'],
        ];
    }

    private function resumo(array $temas): array
    {
        $resumo = [];
        foreach (ConsultaMapaRural::TEMAS as $tema => $rotulo) {
            $dados = $temas[$tema];
            if ($tema === 'prodes') {
                foreach (['2008' => 'Desmatamento após 22/07/2008', '2020' => 'Desmatamento após 31/12/2020'] as $ano => $legenda) {
                    $texto = isset($dados['recortes'][$ano])
                        ? $this->area($dados['recortes'][$ano]['area_estimativa_ha'])
                        : ($ano === 2008 && $dados['feicoes_2008_sem_data'] > 0 ? 'registros de 2008 sem data da imagem' : 'não');
                    $resumo[$legenda] = $this->comCobertura($texto, isset($dados['recortes'][$ano]), $dados);
                }

                continue;
            }

            $total = $dados['total'];
            $texto = match (true) {
                $tema === 'cars' => (string) $total,
                $total === 0 => 'não',
                $tema === 'autos' => "sim ($total)",
                default => "sim ($total, ".$this->area($dados['area_estimativa_ha']).')',
            };
            $resumo[$rotulo] = $this->comCobertura($texto, $total > 0, $dados);
        }

        return $resumo;
    }

    private function comCobertura(string $texto, bool $temRegistro, array $dados): string
    {
        if ($dados['faltantes'] === []) {
            return $texto;
        }

        $faltantes = implode(' · ', $dados['faltantes']);

        return $temRegistro ? $texto.' · '.$faltantes : $faltantes;
    }

    private function area(?float $ha): string
    {
        return match (true) {
            $ha === null => 'estimativa indisponível',
            $ha <= 0 => 'estimativa abaixo da resolução da grade',
            default => number_format($ha, 4, ',', '.').' ha (estimativa)',
        };
    }
}
