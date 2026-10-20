<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * CAR — Cadastro Ambiental Rural: dados e polígono do imóvel, pelo número do CAR.
 *
 * Contrato da doc pública InfoSimples (2026-07-28), sem chamada de descoberta: param `car`
 * (obrigatório, único). `data[0]`: `car`, `area`, `coordenadas`, `municipio`, `status`, `tipo`.
 *
 * O alvo do lote segue sendo o CPF/CNPJ do consulente; o imóvel entra por requisito de alvo
 * (`advocacia.requisitos_alvo.car_imovel = ['car']`).
 *
 * ⚠️ `status` aqui é do CADASTRO ambiental (ativo/pendente/cancelado), não regularidade ambiental
 * do titular — quem responde por embargo/autuação é o `ibama_*`. Não traduzir em veredito.
 *
 * **Dois caminhos, trocados por env sem deploy** (`CONSULTAS_CAR_IMOVEL_PROVIDER`):
 * - `sicar_wfs` (default desde 2026-10-20): o WFS público do SICAR, R$ 0, mesmo envelope
 *   (`SicarWfsProvider`), mais condição, UF, módulos fiscais, datas e a geometria. A origem não
 *   emite documento, então o comprovante é o NOSSO (ficha), pelos dois contratos abaixo.
 * - `infosimples`: a revenda, R$ 0,20 por chamada, com `site_receipt`.
 */
class CarImovelFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'car_imovel';
    }

    public function slug(): string
    {
        return 'car/imovel';
    }

    public function provider(): string
    {
        return (string) config('consultas.car_imovel_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'sicar_wfs') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.car_imovel', 1.00);
    }

    /** O número do CAR carrega hífens e pontos que fazem parte da grafia — só apara espaços. */
    private function carDe(array $alvo): string
    {
        return trim((string) ($alvo['car'] ?? ''));
    }

    public function params(array $alvo): array
    {
        return ['car' => $this->carDe($alvo)];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->carDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta ao CAR exige o número de inscrição do imóvel no Cadastro Ambiental Rural.';
    }

    protected function mapearSucesso(array $data): array
    {
        return array_filter([
            'identificadores' => array_filter([
                'car' => $data['car'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'dados' => array_filter([
                'municipio' => $data['municipio'] ?? null,
                'uf' => $data['uf'] ?? null,
                'area' => $data['area'] ?? null,
                'modulos_fiscais' => $data['modulos_fiscais'] ?? null,
                'tipo' => $data['tipo'] ?? null,
                'status_cadastro' => $data['status'] ?? null,
                'condicao_cadastro' => $data['condicao'] ?? null,
                'criacao_data' => $data['data_criacao'] ?? null,
                'atualizacao_data' => $data['data_atualizacao'] ?? null,
                // A revenda manda a lista `coordenadas`; o WFS manda a geometria e o provider já
                // conta os vértices.
                'coordenadas_total' => $data['total_vertices'] ?? (is_array($data['coordenadas'] ?? null)
                    ? count($data['coordenadas'])
                    : null),
            ], fn ($valor) => $valor !== null && $valor !== ''),
            // Polígono GeoJSON (SIRGAS 2000) fora de `dados`: o card não o desenha, mas a API o
            // entrega. Só vem do caminho próprio, e só abaixo do teto de vértices do provider.
            'geometria' => is_array($data['geometria'] ?? null) ? $data['geometria'] : null,
            'mensagem' => 'Imóvel localizado no Cadastro Ambiental Rural.',
        ], fn ($valor) => $valor !== null);
    }

    /** A ficha é o comprovante; não há relação de registros. */
    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $dados = (array) ($bloco['dados'] ?? []);
        $ids = (array) ($bloco['identificadores'] ?? []);
        $numero = fn ($v, string $sufixo = '') => is_numeric($v)
            ? number_format((float) $v, 4, ',', '.').$sufixo
            : '';

        $itens = [
            ['rotulo' => 'Número do CAR', 'valor' => (string) ($ids['car'] ?? ''), 'mono' => true],
            ['rotulo' => 'Situação do cadastro', 'valor' => (string) ($dados['status_cadastro'] ?? ''),
                'nota' => 'Situação do cadastro ambiental, não regularidade ambiental do titular.'],
            ['rotulo' => 'Condição do cadastro', 'valor' => (string) ($dados['condicao_cadastro'] ?? '')],
            ['rotulo' => 'Tipo de imóvel', 'valor' => (string) ($dados['tipo'] ?? '')],
            ['rotulo' => 'Município', 'valor' => trim(implode('/', array_filter([
                (string) ($dados['municipio'] ?? ''),
                (string) ($dados['uf'] ?? ''),
            ])))],
            ['rotulo' => 'Área do imóvel', 'valor' => $numero($dados['area'] ?? null, ' ha')],
            ['rotulo' => 'Módulos fiscais', 'valor' => $numero($dados['modulos_fiscais'] ?? null)],
            ['rotulo' => 'Vértices do polígono', 'valor' => (string) ($dados['coordenadas_total'] ?? '')],
            ['rotulo' => 'Criação no SICAR', 'valor' => (string) ($dados['criacao_data'] ?? '')],
            ['rotulo' => 'Atualização no SICAR', 'valor' => (string) ($dados['atualizacao_data'] ?? '')],
        ];

        return [[
            'titulo' => 'Imóvel no Cadastro Ambiental Rural (SICAR)',
            'meta' => $bloco['mensagem'] ?? null,
            'itens' => $itens,
            'listas' => [],
        ]];
    }
}
