<?php

namespace App\Services\Consultas\Fontes\Advocacia;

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
 */
class CarImovelFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'car_imovel';
    }

    public function slug(): string
    {
        return 'car/imovel';
    }

    public function pronta(): bool
    {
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
        return [
            'identificadores' => array_filter([
                'car' => $data['car'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'dados' => array_filter([
                'municipio' => $data['municipio'] ?? null,
                'area' => $data['area'] ?? null,
                'tipo' => $data['tipo'] ?? null,
                'status_cadastro' => $data['status'] ?? null,
                // Polígono: volume alto e sem uso de tela hoje. Guarda só a contagem de vértices
                // para não inflar o `resultado_dados` de cada consulta com geometria bruta.
                'coordenadas_total' => is_array($data['coordenadas'] ?? null)
                    ? count($data['coordenadas'])
                    : null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'mensagem' => 'Imóvel localizado no Cadastro Ambiental Rural.',
        ];
    }
}
