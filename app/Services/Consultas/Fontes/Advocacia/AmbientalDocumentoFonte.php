<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Services\Consultas\Providers\GeoPublicoProvider;

final class AmbientalDocumentoFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'ambiental_documento';
    }

    public function slug(): string
    {
        return 'ambiental/documento';
    }

    public function provider(): string
    {
        return 'geo_publico';
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);
        // O job usa estes mesmos parâmetros na chave de deduplicação do lote.
        if (isset($params['cnpj'])) {
            $params['cnpj_abrangencia'] = ($alvo['cnpj_abrangencia'] ?? null) === 'estabelecimento'
                ? 'estabelecimento' : 'raiz';
        }

        return $params;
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
        return (float) config('consultas.fontes.ambiental_documento', 1.00);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if (! in_array($status, ['sucesso', 'indeterminado'], true)) {
            return parent::normalizar($raw, $status);
        }

        $dados = $this->mapearSucesso($raw['data'][0] ?? []);
        $dados['consultado_em'] = $raw['header']['requested_at'] ?? null;

        return $this->blocoFiltrado($dados);
    }

    protected function mapearSucesso(array $data): array
    {
        $bases = [];
        $registros = [];
        $faltantes = [];
        foreach (GeoPublicoProvider::BASES as $chave) {
            $rotulo = config('camadas_geo.'.$chave.'.rotulo');
            $linhas = $data['bases'][$chave] ?? null;
            if (! is_array($linhas)) {
                $faltantes[] = $rotulo;
            }
            $bases[$chave] = ['rotulo' => $rotulo, 'respondeu' => is_array($linhas)];
            foreach (is_array($linhas) ? $linhas : [] as $linha) {
                $registros[] = $this->registro($chave, $linha);
            }
        }
        usort($registros, fn ($a, $b) => strcmp($b['data'] ?? '', $a['data'] ?? ''));
        $embargos = array_filter($registros, fn ($r) => $r['tipo'] === 'embargo');
        $autos = count($registros) - count($embargos);
        $areas = array_filter(array_column($embargos, 'area'), 'is_numeric');
        $resumo = [
            'estabelecimentos' => count(array_unique(array_column($registros, 'cnpj'))),
            'embargos' => count($embargos), 'autos' => $autos,
            'mais_recente' => $registros[0] ?? null,
            'area_embargada_ha' => $areas ? round(array_sum($areas), 6) : null,
            'areas_ausentes' => count($embargos) - count($areas),
        ];
        $parcial = $faltantes && $registros;
        $status = $faltantes && ! $registros ? 'INDETERMINADO' : 'SUCESSO';
        $mensagem = match (true) {
            $parcial => sprintf(
                'Encontrados %d embargo(s) e %d auto(s) nas bases que responderam. Sem resposta de %s: pode haver mais.',
                count($embargos), $autos, implode(', ', $faltantes),
            ),
            (bool) $faltantes => 'Consulta incompleta. Sem resposta de '.implode(', ', $faltantes).'.',
            (bool) $registros => sprintf('Total encontrado nas bases abertas: %d embargo(s) e %d auto(s).', count($embargos), $autos),
            default => 'Nenhum embargo ou auto encontrado nas bases abertas do Ibama e do ICMBio',
        };

        return [
            'status_consulta' => $status,
            'status' => $status,
            'parcial' => $parcial,
            'busca' => $data['busca'] ?? null,
            'mensagem' => $mensagem, 'bases' => $bases, 'indisponiveis' => $faltantes,
            // Sem a contagem, o leitor dos relatórios e da API não tem veredito e devolve "indeterminada".
            'resumo' => $resumo, 'total_registros' => count($registros), 'registros' => $registros,
        ];
    }

    private function registro(string $base, array $d): array
    {
        $auto = $base === 'ibama_autos';
        $icmbio = $base === 'icmbio_embargos';
        $data = $d['dat_embargo'] ?? $d['dat_hora_auto_infracao'] ?? null;
        $lon = $d['num_longitude_tad'] ?? $d['num_longitude_auto'] ?? null;
        $lat = $d['num_latitude_tad'] ?? $d['num_latitude_auto'] ?? null;
        if (isset($d['bbox'])) {
            [$x,$y,$a,$b] = $d['bbox'];
            $lon = ($x + $a) / 2;
            $lat = ($y + $b) / 2;
        }
        $area = $d['qtd_area_embargada'] ?? $d['area'] ?? $d['qt_area'] ?? null;
        $situacao = $auto ? ($d['ds_sit_auto_aie'] ?? null) : ($d['julgamento'] ?? null);
        if ($auto && ($d['sit_cancelado'] ?? '') === 'S') {
            $situacao = 'Cancelado';
        }

        return [
            'cnpj' => $d['cnpj'] ?? null, 'estabelecimento' => $d['estabelecimento'] ?? null,
            'base' => $base, 'orgao' => $icmbio ? 'ICMBio' : 'Ibama', 'tipo' => $auto ? 'auto' : 'embargo',
            'numero' => $d['num_tad'] ?? $d['numero_emb'] ?? $d['num_auto_infracao'] ?? null,
            'serie' => $d['serie_tad'] ?? $d['serie'] ?? $d['ser_auto_infracao'] ?? null,
            'data' => is_numeric($data) ? gmdate('Y-m-d', (int) ($data / 1000)) : (isset($d['data']) ? substr($d['data'], 0, 10) : null),
            'municipio' => $d['municipio'] ?? null, 'uf' => $d['uf'] ?? null,
            'imovel' => $d['nome_imovel'] ?? $d['nome_uc'] ?? $d['des_localizacao'] ?? null,
            'area' => is_numeric($area) ? (float) $area : $area,
            'infracao' => $d['des_infracao'] ?? $d['desc_inf_1'] ?? $d['tipo_infra'] ?? $d['des_auto_infracao'] ?? $d['des_tad'] ?? null,
            'processo' => $d['num_processo'] ?? $d['processo'] ?? null, 'situacao' => $situacao, 'situacao_desmatamento' => $d['sit_desmatamento'] ?? null,
            'valor' => $auto ? ($d['val_auto_infracao'] ?? null) : null,
            'coordenada' => is_numeric($lon) && is_numeric($lat) ? [$lon, $lat] : null,
            'referencia_coordenada' => isset($d['bbox']) ? 'Centro do retângulo envolvente' : null,
        ];
    }

    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        if (empty($bloco['resumo'])) {
            return [];
        }
        $resumo = $bloco['resumo'];
        $itens = [
            ['rotulo' => 'Busca', 'valor' => $bloco['busca'] ?? ''],
            ['rotulo' => 'Resultado', 'valor' => $bloco['mensagem']],
            ['rotulo' => 'Embargos', 'valor' => (string) $resumo['embargos']],
            ['rotulo' => 'Autos', 'valor' => (string) $resumo['autos']],
            ['rotulo' => 'Área embargada informada (ha)', 'valor' => (string) $resumo['area_embargada_ha']],
            ['rotulo' => 'Registro mais recente', 'valor' => isset($resumo['mais_recente']['data'])
                ? implode(' · ', array_filter([$resumo['mais_recente']['data'], $resumo['mais_recente']['orgao'], $resumo['mais_recente']['numero']])) : ''],
        ];
        if ($resumo['estabelecimentos']) {
            $itens[] = ['rotulo' => 'Estabelecimentos encontrados', 'valor' => (string) $resumo['estabelecimentos']];
        }
        if ($resumo['areas_ausentes']) {
            $itens[] = ['rotulo' => 'Embargos sem área informada', 'valor' => (string) $resumo['areas_ausentes']];
        }
        $secoes = [];
        foreach ($bloco['bases'] ?? [] as $chave => $base) {
            $linhas = [];
            foreach ($bloco['registros'] as $item) {
                if ($item['base'] !== $chave) {
                    continue;
                }
                $linhas[] = implode(' · ', array_filter([
                    $item['cnpj'], $item['estabelecimento'], ucfirst($item['tipo']), trim($item['numero'].' '.$item['serie']), $item['data'], trim($item['municipio'].' '.$item['uf']), $item['imovel'],
                    $item['area'] !== null ? 'Área: '.$item['area'].($item['tipo'] === 'embargo' && is_numeric($item['area']) ? ' ha' : '') : null, $item['infracao'],
                    $item['processo'] ? 'Processo '.$item['processo'] : null, $item['situacao'],
                    $item['valor'] !== null ? 'R$ '.number_format($item['valor'], 2, ',', '.') : null,
                    $item['coordenada'] ? implode(', ', $item['coordenada']) : null, $item['referencia_coordenada'],
                ]));
            }
            $secoes[] = ['titulo' => $base['rotulo'], 'meta' => $base['respondeu'] ? count($linhas).' registro(s)' : 'Base indisponível',
                'itens' => $secoes ? [] : $itens, 'listas' => [['titulo' => 'Registros', 'linhas' => $linhas]]];
        }

        return $secoes;
    }
}
