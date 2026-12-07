<?php

namespace App\Support\Ficha;

/**
 * Os seis produtos e as certidões avulsas da Ficha do Imóvel, na ordem da vitrine.
 *
 * Fonte única do que a Ficha oferece; a lista saiu do brainstorming com o Felipe em 01/12/2026
 * (leilão ficou fora do lançamento). `disponivel` diz se o motor da OficialData já entrega o
 * produto hoje, não se ele já pode ser comprado pela Ficha (a compra entra no plano 2).
 * Texto lido pelo cliente: português simples, sem travessão e sem prometer o que falta. Prazo só
 * entra com fonte (tabela do ONR ou medição nossa): a duração do R2 nunca foi medida; o R4 levou ~2,4 min. A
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
                    'Matrícula explicada',
                    'Dívidas, protestos e processos',
                    'IPTU nas cidades atendidas',
                    'Riscos e motivos do alerta',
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
                    'Certidões do vendedor: trabalhista, cível estadual e federal, protestos',
                    'Conferência de que quem vende é o dono da matrícula',
                    'Certidão de IPTU, nas cidades atendidas',
                ],
                'prazo' => 'A certidão de inteiro teor sai em até 1 dia útil na maioria dos cartórios.',
                'disponivel' => self::kitEscritura(),
            ],
            [
                'slug' => 'posso-alugar',
                'nome' => 'Posso alugar?',
                'pergunta' => 'O inquilino é confiável e o fiador tem mesmo um imóvel?',
                'recebe' => [
                    'Processos, protestos e crédito do inquilino',
                    'Com fiador: a matrícula do imóvel dele, conferida no cartório',
                    'Uma sugestão de garantia para o contrato',
                ],
                'prazo' => 'Costuma sair em minutos. A matrícula do fiador depende do cartório.',
                'disponivel' => self::possoAlugar(),
            ],
            [
                'slug' => 'pronto-para-anunciar',
                'nome' => 'Pronto para anunciar',
                'pergunta' => 'O imóvel tem algo que trave a venda?',
                'recebe' => [
                    'Titular e ônus na matrícula',
                    'IPTU nas cidades atendidas',
                    'Processos do proprietário',
                ],
                'prazo' => 'Depende do cartório e das fontes consultadas.',
                'disponivel' => true,
            ],
            [
                'slug' => 'imoveis-da-pessoa',
                'nome' => 'Quais imóveis essa pessoa tem?',
                'pergunta' => 'Onde o CPF ou CNPJ dessa pessoa aparece em cartórios e cadastros de bens?',
                'recebe' => [
                    'Busca de indícios por estado',
                    'Imóveis da União e terras rurais',
                    'Valores a receber e marcas',
                    'Só a matrícula confirma o dono',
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

    /**
     * Portão da vitrine do Posso alugar? (`app.ficha_posso_alugar`): `todos` abre; `admin` mostra só ao
     * admin logado na Ficha, para o Felipe testar antes. A venda em si é gateada pela API da OficialData.
     */
    public static function possoAlugar(): bool
    {
        $portao = config('app.ficha_posso_alugar', 'admin');

        return $portao === 'todos' || ($portao === 'admin' && app(\App\Services\Ficha\LoginFicha::class)->admin(auth()->user()));
    }

    /** Kit da escritura: portão `app.ficha_kit_escritura`, como o do Posso alugar?. */
    public static function kitEscritura(): bool
    {
        $portao = config('app.ficha_kit_escritura', 'admin');

        return $portao === 'todos' || ($portao === 'admin' && app(\App\Services\Ficha\LoginFicha::class)->admin(auth()->user()));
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

    /**
     * O resumo dos documentos avulsos no início: os mesmos textos da página `/certidoes` (DocumentosFicha).
     *
     * @return list<array{nome: string, descricao: string}>
     */
    public static function certidoes(): array
    {
        return array_map(fn (string $slug) => array_intersect_key(DocumentosFicha::buscar($slug), ['nome' => 1, 'descricao' => 1]),
            ['matricula', 'inteiro-teor', 'pesquisa-previa', 'quem-foi-dono']);
    }
}
