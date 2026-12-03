<?php

namespace App\Support\Ficha;

/**
 * Os seis produtos e as certidões avulsas da Ficha do Imóvel, na ordem da vitrine.
 *
 * Fonte única do que a Ficha oferece; a lista saiu do brainstorming com o Felipe em 01/12/2026
 * (leilão ficou fora do lançamento). `disponivel` diz se o motor da OficialData já entrega o
 * produto hoje, não se ele já pode ser comprado pela Ficha (a compra entra no plano 2).
 * Texto lido pelo cliente: português simples, sem travessão e sem prometer o que falta. Prazo só
 * entra com fonte (tabela do ONR ou medição nossa): a duração do R2 e do R4 nunca foi medida. A
 * pesquisa prévia é INDÍCIO, jamais propriedade (docs/produtos/busca-de-bens/README.md).
 */
final class ProdutosFicha
{
    /**
     * @return list<array{slug: string, nome: string, pergunta: string, recebe: list<string>, prazo: string, disponivel: bool}>
     */
    public static function todos(): array
    {
        return [
            [
                'slug' => 'posso-comprar',
                'nome' => 'Posso comprar?',
                'pergunta' => 'Este imóvel e este vendedor são seguros para fechar negócio?',
                'recebe' => [
                    'A matrícula do imóvel explicada em português simples',
                    'Processos, protestos e dívidas do vendedor',
                    'A situação do IPTU, nas cidades atendidas',
                    'Um semáforo verde, amarelo ou vermelho, com o motivo',
                ],
                'prazo' => 'Depende do cartório e das fontes consultadas.',
                'disponivel' => true,
            ],
            [
                'slug' => 'kit-da-escritura',
                'nome' => 'Kit da escritura',
                'pergunta' => 'Quais documentos o cartório vai pedir, já emitidos?',
                'recebe' => [
                    'Certidão de inteiro teor da matrícula, com fé pública',
                    'Certidão de ônus, onde o estado oferece',
                    'Certidões do vendedor pedidas na escritura',
                    'Certidão de IPTU, nas cidades atendidas',
                ],
                'prazo' => 'As certidões do cartório têm prazo publicado de até 5 dias úteis.',
                'disponivel' => false,
            ],
            [
                'slug' => 'posso-alugar',
                'nome' => 'Posso alugar?',
                'pergunta' => 'O inquilino é confiável e o fiador tem mesmo um imóvel?',
                'recebe' => [
                    'Processos, protestos e crédito do inquilino',
                    'Confirmação, no cartório, de imóvel em nome do fiador',
                    'Uma sugestão de garantia para o contrato',
                ],
                'prazo' => 'Depende das fontes consultadas. A confirmação do imóvel do fiador pode levar até 5 dias úteis.',
                'disponivel' => false,
            ],
            [
                'slug' => 'pronto-para-anunciar',
                'nome' => 'Pronto para anunciar',
                'pergunta' => 'O imóvel tem algo que trave a venda?',
                'recebe' => [
                    'A matrícula explicada: dono, penhora, hipoteca e financiamento',
                    'A situação do IPTU, nas cidades atendidas',
                    'Um resumo dos processos do dono',
                ],
                'prazo' => 'Depende do cartório e das fontes consultadas.',
                'disponivel' => true,
            ],
            [
                'slug' => 'imoveis-da-pessoa',
                'nome' => 'Quais imóveis essa pessoa tem?',
                'pergunta' => 'Onde o CPF ou CNPJ dessa pessoa aparece em cartórios e cadastros de bens?',
                'recebe' => [
                    'Cartórios e matrículas dos estados escolhidos em que o CPF ou CNPJ aparece',
                    'Imóveis da União, terras rurais, valores a receber e marcas',
                    'Um aviso claro: é indício, e só a matrícula confirma quem é o dono',
                ],
                'prazo' => 'Costuma sair em minutos. Quem aparece em muitas matrículas pode demorar mais.',
                'disponivel' => true,
            ],
            [
                'slug' => 'vigia-ate-a-escritura',
                'nome' => 'Vigia até a escritura',
                'pergunta' => 'E se aparecer um problema antes de eu assinar?',
                'recebe' => [
                    'Aviso por e-mail e WhatsApp se surgir processo ou protesto contra o vendedor',
                    'A matrícula conferida no início e na véspera da escritura',
                    'Um relatório final antes de assinar',
                ],
                'prazo' => 'Acompanha até a data da escritura.',
                'disponivel' => false,
            ],
        ];
    }

    /** @return array{slug: string, nome: string, pergunta: string, recebe: list<string>, prazo: string, disponivel: bool}|null */
    public static function buscar(string $slug): ?array
    {
        foreach (self::todos() as $produto) {
            if ($produto['slug'] === $slug) {
                return $produto;
            }
        }

        return null;
    }

    /** Nome de um `ficha_pedidos.produto`: relatório ou documento avulso. */
    public static function nomeDe(string $produto): ?string
    {
        return self::buscar($produto)['nome'] ?? DocumentosFicha::doProduto($produto)['nome'] ?? null;
    }

    /** @return list<array{nome: string, descricao: string}> */
    public static function certidoes(): array
    {
        return [
            ['nome' => 'Matrícula do imóvel', 'descricao' => 'O conteúdo da matrícula, com a opção de explicação em português simples.'],
            ['nome' => 'Certidão de inteiro teor', 'descricao' => 'O conteúdo completo da matrícula, com fé pública.'],
            ['nome' => 'Quem foi dono antes', 'descricao' => 'A lista de donos do imóvel ao longo dos anos, com orçamento do cartório antes de pagar.'],
            ['nome' => 'Certidão de IPTU', 'descricao' => 'Os débitos de IPTU do imóvel, nas cidades atendidas.'],
        ];
    }
}
