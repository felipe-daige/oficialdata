<?php

namespace App\Services\Api;

/**
 * Certidões do RI Digital do ONR ainda sem API (em breve), uma linha por tipo. Desde 05/12/2026 só a de usucapião:
 * as outras treze abriram em {@see EspecificacaoCertidaoRiTipo}; esta pede documentos do cliente, sem envio de arquivo
 * pela API ainda.
 *
 * Uma classe por certidão seria dez vezes o mesmo código: só mudam o texto e os campos, e os campos
 * vêm do contrato público do serviço (`certidoes.asmx`, lido sem chamar método). Quem abrir um tipo
 * tira a linha daqui e ganha a própria spec com contrato medido, como a cadeia dominial.
 *
 * As instâncias saem de {@see CatalogoApisProprias::todas()} por {@see comTipo()}.
 */
class EspecificacaoOnrCertidaoEmBreve extends EspecificacaoOnrEmBreve
{
    /**
     * slug => linha. `parametros`: nome, tipo, obrigatório, descrição, exemplo.
     *
     * @var array<string, array{chave: string, servico: string, pedido_por: string, nome: string, resumo: string, descricao: list<string>, parametros: list<array{0: string, 1: string, 2: bool, 3: string, 4: string|null}>}>
     */
    public const TIPOS = [
        'certidao-usucapiao' => [
            'chave' => 'registradores_certidao_usucapiao',
            'servico' => 'certidao_usucapiao',
            'pedido_por' => 'para fins de usucapião',
            'nome' => 'Certidão para Usucapião',
            'resumo' => 'A certidão do cartório de imóveis usada para instruir o pedido de usucapião.',
            'descricao' => [
                'Certidão emitida para instruir o pedido de usucapião, judicial ou no cartório.',
            ],
            'parametros' => [
                ['imovel_descricao', 'string', true, 'Endereço e descrição do imóvel pretendido.', 'Rua Exemplo, 100, Centro'],
                ['observacoes', 'string', false, 'Detalhes que ajudem o cartório a localizar o imóvel.', null],
            ],
        ],
    ];

    private string $tipo = 'certidao-usucapiao';

    public function comTipo(string $slug): static
    {
        if (! isset(self::TIPOS[$slug])) {
            throw new \LogicException("Certidão em breve desconhecida: \"{$slug}\".");
        }
        $this->tipo = $slug;

        return $this;
    }

    public function slug(): string
    {
        return $this->tipo;
    }

    public function chaveFonte(): ?string
    {
        return self::TIPOS[$this->tipo]['chave'];
    }

    public function nome(): string
    {
        return self::TIPOS[$this->tipo]['nome'];
    }

    public function resumo(): string
    {
        return self::TIPOS[$this->tipo]['resumo'];
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    protected function servicoTabela(): string
    {
        return self::TIPOS[$this->tipo]['servico'];
    }

    public function descricao(): array
    {
        return self::TIPOS[$this->tipo]['descricao'];
    }

    public function parametros(): array
    {
        // O endereçamento do cartório é o das irmãs; a matrícula entra só no tipo que é pedido por ela.
        $cartorio = array_values(array_filter(
            $this->parametrosDoImovel(),
            fn (array $p): bool => $p['nome'] !== 'imovel_matricula',
        ));
        $proprios = array_map(fn (array $p): array => array_filter([
            'nome' => $p[0], 'tipo' => $p[1], 'obrigatorio' => $p[2], 'descricao' => $p[3], 'exemplo' => $p[4],
        ], fn ($v): bool => $v !== null), self::TIPOS[$this->tipo]['parametros']);
        array_splice($cartorio, 1, 0, $proprios);

        return $cartorio;
    }

    public function exemploRequisicao(): array
    {
        $exemplo = ['cpf_cnpj' => '19131243000197'];
        foreach (self::TIPOS[$this->tipo]['parametros'] as [$nome, , $obrigatorio, , $valor]) {
            if ($obrigatorio) {
                $exemplo[$nome] = $valor ?? 'Texto do pedido';
            }
        }

        return $exemplo + ['imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    }

    protected function notasProprias(): array
    {
        return [[
            'titulo' => 'Como a tabela acima foi lida',
            'nivel' => 'info',
            'paragrafos' => ['Valor e prazo do pedido por '.self::TIPOS[$this->tipo]['pedido_por'].'. Outra forma de pedir pode ter outro prazo.'],
        ]];
    }
}
