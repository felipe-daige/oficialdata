<?php

namespace App\Support\Ficha;

/**
 * Os documentos avulsos da Ficha: os do ONR que já se compram (pesquisa prévia, matrícula, inteiro teor)
 * e os que ainda vêm (sem botão). Preço = o do Gratuito da OficialData (Felipe, 03/12/2026): a taxa de
 * `planos.onr.taxas` mais o cartório, que só se sabe na cotação. Contrato:
 * docs/superpowers/specs/2026-12-03-ficha-documentos-onr-design.md (local) e docs/produtos/ficha-do-imovel.md.
 *
 * Texto lido pelo cliente: português simples, sem travessão. Prazo só com fonte (tabela do ONR).
 */
final class DocumentosFicha
{
    /** Prefixo do `ficha_pedidos.produto` de documento: separa do relatório. */
    public const PREFIXO = 'documento-';

    /**
     * @return list<array{slug: string, produto: string, nome: string, descricao: string, doc: ?string, campos: string, taxa: ?float, disponivel: bool, prazo: string}>
     */
    public static function todos(): array
    {
        $linhas = [
            ['matricula', 'Matrícula do imóvel', 'O conteúdo da matrícula, para ler. Não tem fé pública.', 'matricula', 'imovel', 'registradores_matricula', 'Costuma sair em minutos.'],
            ['inteiro-teor', 'Certidão de inteiro teor', 'A matrícula completa, com fé pública. É a que o cartório de notas pede na escritura.', 'inteiro-teor', 'imovel', 'registradores_certidao', 'Até 4 horas úteis, conforme o cartório.'],
            // Brasil inteiro (09/12/2026): a mesma prévia em vários estados num pedido, a taxa uma vez e o cartório de cada estado.
            ['pesquisa-nacional', 'Pesquisa prévia no Brasil inteiro', 'Em quais cartórios de vários estados o CPF ou CNPJ aparece, num pedido só. É indício: só a matrícula confirma quem é o dono.', 'pesquisa-nacional', 'nacional', 'pesquisa_previa_bens', 'Cada estado costuma sair em minutos; alguns levam mais.'],
            ['pesquisa-previa', 'Pesquisa prévia de imóveis', 'Em quais cartórios de um estado o CPF ou CNPJ aparece. É indício: só a matrícula confirma quem é o dono.', 'pesquisa-previa', 'pessoa', 'pesquisa_previa_bens', 'Costuma sair em minutos.'],
            ['certidao-onus', 'Certidão de ônus e alienações', 'Se o imóvel tem penhora, hipoteca ou outra garantia registrada.', 'certidao', 'certidao', 'registradores_certidao', 'Até 5 dias úteis, conforme o cartório.'],
            ['certidao-propriedade', 'Certidão de propriedade', 'Se uma pessoa tem ou não imóvel registrado no cartório.', 'certidao', 'certidao', 'registradores_certidao', 'Até 5 dias úteis, conforme o cartório.'],
            // e-Protocolo (09/12/2026): o título sobe pela API de anexos, a prenotação é cotada no robô e o pedido acompanha o cartório.
            ['protocolo-eletronico', 'Registro da escritura no cartório', 'Envia a escritura ou o contrato para o cartório de imóveis registrar e acompanha até o registro ou a exigência.', 'eprotocolo', 'eprotocolo', 'registradores_cadeia_dominial', 'A prenotação sai em minutos; o cartório analisa o título em dias úteis.'],
            // Monitor registral (09/12/2026): cotação no robô como a certidão; sem PDF, acompanha a matrícula e avisa por e-mail.
            ['monitor-registral', 'Monitor da matrícula', 'Acompanha a matrícula por 30 dias e avisa por e-mail se o cartório registrar penhora, hipoteca, venda ou outro ato.', 'monitor', 'monitor', 'registradores_certidao', 'Acompanha por 30 dias e avisa por e-mail se a matrícula mudar.'],
            ['quem-foi-dono', 'Quem foi dono antes', 'A lista de donos do imóvel ao longo dos anos. O cartório informa o valor e você aprova antes de pagar.', 'cadeia', 'cadeia', 'registradores_cadeia_dominial', 'O cartório informa o valor em até 3 dias úteis.'],
            ['pesquisa-qualificada', 'Pesquisa qualificada', 'Confirma, nos cartórios que você escolher, os imóveis registrados em nome da pessoa.', 'qualificada', 'qualificada', null, 'Os cartórios respondem em até 5 dias úteis.'],
            ['outras-certidoes', 'Outras certidões do imóvel', 'Vintenária, pacto antenupcial, convenção de condomínio e as demais do registro de imóveis.', 'certidao', 'certidao', 'registradores_certidao', 'Até 5 dias úteis, conforme o cartório.'],
            // Da prefeitura, não do cartório (07/12/2026): R$ 7,90 fechado, em `api.relatorios.preco_certidao_iptu`.
            ['certidao-iptu', 'Certidão de IPTU', 'Se o imóvel tem IPTU em atraso. A prefeitura emite, nas cidades atendidas.', 'certidao-iptu', 'iptu', null, 'Costuma sair em minutos.'],
        ];

        return array_map(fn (array $l) => [
            'slug' => $l[0],
            'produto' => self::PREFIXO.$l[0],
            'nome' => $l[1],
            'descricao' => $l[2],
            'doc' => $l[3],
            'campos' => $l[4],
            // A qualificada tem taxa decidida (29,90 por pedido, 01/12/2026) fora de `planos.onr.taxas`; o IPTU, preço fechado.
            'taxa' => match (true) {
                $l[0] === 'pesquisa-qualificada' => 29.90,
                $l[4] === 'iptu' => (float) config('api.relatorios.preco_certidao_iptu', 7.90),
                default => $l[5] !== null ? (float) config('planos.onr.taxas.'.$l[5]) : null,
            },
            // Sem cartório, o preço não leva "+ cartório" em lugar nenhum.
            'cartorio' => $l[4] !== 'iptu',
            'disponivel' => $l[3] !== null,
            'prazo' => $l[6],
            'tipos' => $l[4] === 'certidao' ? self::tiposDe($l[0]) : [],
        ], $linhas);
    }

    /**
     * As certidões por tipo do RI Digital (`CertidoesRiTipo`, só as abertas) que cada entrada vende: ônus e
     * propriedade têm entrada própria; as demais ficam em "Outras certidões do imóvel".
     *
     * @return list<string>
     */
    public static function tiposDe(string $slug): array
    {
        $proprias = ['certidao-onus' => 'registradores_certidao_onus', 'certidao-propriedade' => 'registradores_certidao_propriedade'];
        $abertas = array_values(array_filter(array_keys(\App\Support\Onr\CertidoesRiTipo::PRODUTOS), fn ($c) => \App\Support\Onr\CertidoesRiTipo::aberta($c)));

        return isset($proprias[$slug])
            ? array_values(array_intersect([$proprias[$slug]], $abertas))
            : array_values(array_diff($abertas, $proprias));
    }

    /** @return array{slug: string, produto: string, nome: string, descricao: string, doc: ?string, campos: string, taxa: ?float, disponivel: bool, prazo: string}|null */
    public static function buscar(string $slug): ?array
    {
        foreach (self::todos() as $d) {
            if ($d['slug'] === $slug) {
                return $d;
            }
        }

        return null;
    }

    /** O documento À VENDA de um `ficha_pedidos.produto`; o em breve não se pede. */
    public static function doProduto(string $produto): ?array
    {
        $d = str_starts_with($produto, self::PREFIXO) ? self::buscar(substr($produto, strlen(self::PREFIXO))) : null;

        return $d !== null && $d['disponivel'] ? $d : null;
    }

    /** @return list<string> os produtos à venda */
    public static function produtos(): array
    {
        return array_values(array_map(fn ($d) => $d['produto'], array_filter(self::todos(), fn ($d) => $d['disponivel'])));
    }
}
