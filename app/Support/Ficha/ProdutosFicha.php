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
                'curto' => 'Antes de dar o sinal',
                'icone' => 'casa',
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
                'curto' => 'Documentos para o tabelião',
                'icone' => 'pasta',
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
                'curto' => 'Inquilino e fiador',
                'icone' => 'perfil',
                'nome' => 'Posso alugar?',
                'pergunta' => 'O inquilino é confiável e o fiador tem mesmo um imóvel?',
                'recebe' => [
                    'Processos, protestos e crédito do inquilino',
                    'Com fiador: a matrícula do imóvel dele e quem precisa assinar a fiança',
                    'Uma sugestão de garantia para o contrato',
                ],
                'prazo' => 'Costuma sair em minutos. A matrícula do fiador depende do cartório.',
                'disponivel' => self::possoAlugar(),
            ],
            [
                'slug' => 'pronto-para-anunciar',
                'curto' => 'Antes de pôr à venda',
                'icone' => 'chave',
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
                'curto' => 'Por CPF ou CNPJ',
                'icone' => 'lupa',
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
                'curto' => 'Do sinal à escritura',
                'icone' => 'relogio',
                'nome' => 'Vigia até a escritura',
                'pergunta' => 'E se aparecer um problema antes de eu assinar?',
                'recebe' => [
                    'Aviso por e-mail e WhatsApp se surgir processo ou protesto contra o vendedor',
                    'A matrícula conferida no início e na véspera da escritura',
                    'Um relatório final antes de assinar',
                    // Opcional, pago à parte pelo preço do avulso (Felipe, 09/12/2026); incluído pela área depois do pagamento.
                    'Opcional: o monitor do cartório, que avisa se a matrícula mudar (R$ 39,90 + emolumento)',
                ],
                'prazo' => 'Acompanha até a data da escritura, por até 60 dias.',
                'disponivel' => self::vigia(),
            ],
        ];
    }

    /**
     * Portão da vitrine do Posso alugar? (`app.ficha_posso_alugar`): `todos` abre; `admin` mostra só ao
     * admin logado na Ficha, para o Felipe testar antes. A venda em si é gateada pela API da OficialData.
     */
    /**
     * Os relatórios como a área logada e o pedido os oferecem, na ordem do catálogo: o disponível
     * leva ao pedido na área com o preço de vitrine; o resto aparece "Em breve", sem link (logado não
     * vê a página do produto no site, 13/12/2026).
     * Produto novo entra aqui sozinho ao ganhar a linha em `todos()`.
     *
     * @return list<array{slug: string, nome: string, curto: string, icone: string, texto: string, disponivel: bool, url: ?string, preco: ?string}>
     */
    public static function catalogoArea(): array
    {
        $precos = PrecosVitrine::todos();

        return array_map(function (array $p) use ($precos) {
            $base = $precos[$p['slug']]['base'] ?? null;
            $mais = match (\App\Services\Ficha\PedidoFichaService::modoDe($p['slug'])) {
                'bens' => ' + por estado',
                'locacao' => ' sem fiador',
                default => ' + emolumento',
            };

            return [
                'slug' => $p['slug'], 'nome' => $p['nome'], 'curto' => $p['curto'], 'icone' => $p['icone'],
                'texto' => PaginaFicha::de($p['slug'])['resumo_card'] ?? $p['pergunta'],
                'disponivel' => $p['disponivel'],
                'url' => $p['disponivel'] ? MarcaFicha::url('/app/relatorios/'.$p['slug'].'/pedir') : null,
                'preco' => $p['disponivel'] && $base !== null ? PrecosVitrine::brl((float) $base).$mais : null,
            ];
        }, self::todos());
    }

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

    /** Vigia até a escritura: portão `app.ficha_vigia`, como o do kit. */
    public static function vigia(): bool
    {
        $portao = config('app.ficha_vigia', 'admin');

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
