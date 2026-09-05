<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * CAFIR — Cadastro de Imóveis Rurais da Receita Federal, pelo CIB do imóvel.
 *
 * Contrato da doc pública InfoSimples (2026-07-28), sem chamada de descoberta: param `cib`
 * (obrigatório, único). `data[0]`: `codigo_imovel_rural`, `nirf`, `nirf_vinculado`, `nome_imovel`,
 * `area`, `condominos`, `situacao_cadastral`, `titular{cpf_cnpj, nome}`, `endereco_*`,
 * `consulta_datahora` (+ `normalizado_*`).
 *
 * O alvo do lote segue sendo o CPF/CNPJ do consulente; o imóvel entra por requisito de alvo
 * (`advocacia.requisitos_alvo.cafir_imovel = ['cib']`), como o `sql` no valor de referência.
 *
 * 🔴 `titular.cpf_cnpj` é PII de terceiro: a ficha revela quem é o proprietário do imóvel. Vale a
 * mesma regra do `dados-imovel` — finalidade e retenção antes de persistir, mascarar em log.
 */
class CafirImovelFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'cafir_imovel';
    }

    public function slug(): string
    {
        return 'receita-federal/cafir';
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
        return (float) config('consultas.fontes.cafir_imovel', 1.00);
    }

    private function cibDe(array $alvo): string
    {
        return preg_replace('/[^0-9A-Za-z]/', '', (string) ($alvo['cib'] ?? ''));
    }

    public function params(array $alvo): array
    {
        return ['cib' => $this->cibDe($alvo)];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->cibDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta ao CAFIR exige o CIB (Cadastro de Imóveis Rurais) do imóvel.';
    }

    protected function mapearSucesso(array $data): array
    {
        $titular = (array) ($data['titular'] ?? []);

        return [
            'identificadores' => array_filter([
                'codigo_imovel_rural' => $data['codigo_imovel_rural'] ?? null,
                'nirf' => $data['normalizado_nirf'] ?? ($data['nirf'] ?? null),
                'nirf_vinculado' => $data['nirf_vinculado'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'dados' => array_filter([
                'nome_imovel' => $data['nome_imovel'] ?? null,
                'area' => $data['area'] ?? null,
                'situacao_cadastral' => $data['situacao_cadastral'] ?? null,
                'condominos' => $data['condominos'] ?? null,
                'titular' => $titular !== [] ? array_intersect_key($titular, array_flip([
                    'nome', 'cpf_cnpj',
                ])) : null,
                'endereco' => array_filter([
                    'localizacao' => $data['endereco_localizacao'] ?? null,
                    'distrito' => $data['endereco_distrito'] ?? null,
                    'municipio' => $data['endereco_municipio'] ?? null,
                    'uf' => $data['endereco_uf'] ?? null,
                    'cep' => $data['normalizado_endereco_cep'] ?? ($data['endereco_cep'] ?? null),
                ], fn ($valor) => $valor !== null && $valor !== '') ?: null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'consultado_em' => $data['normalizado_consulta_datahora'] ?? ($data['consulta_datahora'] ?? null),
            'mensagem' => 'Imóvel rural localizado no CAFIR da Receita Federal.',
        ];
    }
}
