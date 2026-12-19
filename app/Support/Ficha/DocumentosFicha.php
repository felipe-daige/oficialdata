<?php

namespace App\Support\Ficha;

use App\Services\Api\DocumentosPessoaApi;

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
            ['matricula', 'Matrícula do imóvel', 'A matrícula em PDF e explicada: quem é dono, penhoras e o que olhar. Não tem fé pública.', 'matricula', 'imovel', 'registradores_matricula', 'Costuma sair em minutos.'],
            // "Já tenho a matrícula" (15/12/2026): o cliente envia o PDF e a IA da OficialData explica. Sem cartório, preço fechado.
            ['leitura-matricula', 'Já tenho a matrícula', 'Envie o PDF da matrícula ou do inteiro teor e receba explicado: quem é dono, penhoras e o que olhar.', 'leitura-matricula', 'leitura', null, 'Costuma sair em 1 ou 2 minutos.'],
            ['inteiro-teor', 'Certidão de inteiro teor', 'A matrícula completa, com fé pública, e explicada. É a que o cartório de notas pede na escritura.', 'inteiro-teor', 'imovel', 'registradores_certidao', 'Até 4 horas úteis, conforme o cartório.'],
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
            // Consultas avulsas de pessoa (11/12/2026): sem cartório, preço por estado e tipo de pessoa em `consultas_pessoa`
            // das opções da API (`precoPessoa`). Sem preço em lugar nenhum, some do catálogo (`vende`).
            ['certidao-trabalhista', 'Certidão trabalhista', 'Se a pessoa tem dívida reconhecida na Justiça do Trabalho. A certidão é do Tribunal Superior do Trabalho.', 'certidao-trabalhista', 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            ['certidao-civel-tj', 'Certidão cível do Tribunal de Justiça', 'Se há ação cível contra a pessoa no Tribunal de Justiça do estado, como cobrança ou execução.', 'certidao-civel-tj', 'consulta-pessoa', null, 'Costuma sair em minutos; em alguns estados, em algumas horas.'],
            ['certidao-justica-federal', 'Certidão da Justiça Federal', 'Se há ação contra a pessoa na Justiça Federal, como execução fiscal da União.', 'certidao-justica-federal', 'consulta-pessoa', null, 'Costuma sair em minutos; em algumas regiões, em algumas horas.'],
            ['protestos', 'Protestos em cartório', 'Se a pessoa tem título protestado nos cartórios de protesto do Brasil.', 'protestos', 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            ['debitos-federais', 'Débitos com a Receita Federal', 'Se a pessoa tem débito com a Receita Federal ou dívida ativa da União.', 'debitos-federais', 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            [DocumentosPessoaApi::EMPRESAS, 'Empresas em que é sócio', 'Participações da pessoa ou empresa na base mensal da Receita Federal.', DocumentosPessoaApi::EMPRESAS, 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            ['dividas', 'Dívidas e pendências federais', 'Registros de dívida ativa na PGFN e pendências no Cadin Nacional.', 'dividas', 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            ['sancoes', 'Sanções e listas restritivas', 'Registros em cadastros públicos e possíveis correspondências em listas internacionais.', 'sancoes', 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            ['processos', 'Processos da pessoa', 'Os processos em que o CPF ou CNPJ aparece, em todo o Brasil, nos tribunais que pesquisam por CPF ou CNPJ.', 'processos', 'consulta-pessoa', null, 'Costuma sair em cerca de meia hora.'],
            // Localizar pessoa (17 e 18/12/2026): dado pessoal, só com login confirmado e motivo (`exigeLogin`). A Quod fica atrás do
            // portão `ficha_endereco_recente`; a base de localização, só para a conta que o admin da Ficha liberou (`liberado`).
            [DocumentosPessoaApi::ENDERECO, 'Endereço mais recente', 'O endereço mais novo da pessoa ou da empresa numa base de crédito, com a data em que foi visto lá, e os telefones.', DocumentosPessoaApi::ENDERECO, 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            [DocumentosPessoaApi::CONTATOS, 'Contatos e endereços', 'Os endereços, telefones e e-mails ligados ao CPF numa base privada. Ela não diz a data de cada um.', DocumentosPessoaApi::CONTATOS, 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            [DocumentosPessoaApi::COMPLETO, 'Localização completa', 'As duas bases juntas: o endereço mais recente, com a data, e os outros endereços, telefones e e-mails do CPF.', DocumentosPessoaApi::COMPLETO, 'consulta-pessoa', null, 'Costuma sair em minutos.'],
            [DocumentosPessoaApi::NOME, 'CPF pelo nome', 'Quem tem este nome numa base privada, com CPF, data de nascimento e sexo, para você conferir qual é a pessoa.', DocumentosPessoaApi::NOME, 'consulta-pessoa', null, 'Costuma sair em minutos.'],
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
                $l[4] === 'leitura' => (float) config('cartorio.leitura_matricula.preco', 14.90),
                default => $l[5] !== null ? (float) config('planos.onr.taxas.'.$l[5]) : null,
            },
            // Sem cartório, o preço não leva "+ cartório" em lugar nenhum.
            'cartorio' => ! in_array($l[4], ['iptu', 'consulta-pessoa', 'leitura'], true),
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

    /**
     * À venda para quem olha agora: a consulta de pessoa só com preço em algum estado. `disponivel` é fixo (rotas e
     * pedidos já pagos dependem dele); este, não, e é ele que a vitrine e a compra perguntam.
     */
    /**
     * Os tribunais da busca nacional (a consulta de processos), das opções da API: contagem por tipo de pessoa e uma
     * linha por estado e tribunal. Vazio quando a API não publicou.
     *
     * @return array{PF?: int, PJ?: int, linhas?: list<array{uf: string, estado: string, tribunal: string, pf: bool, pj: bool}>}
     */
    public static function tribunaisNacional(): array
    {
        return (array) app('ficha.consultas_pessoa_tribunais');
    }

    public static function vende(?array $doc): bool
    {
        return $doc !== null && $doc['disponivel'] && ($doc['campos'] !== 'consulta-pessoa' || self::aPartirDe($doc['slug']) !== null)
            && self::liberado($doc['slug']);
    }

    /** Localizar pessoa: as que usam a Quod passam pelo portão dela; as da base de localização, pela liberação da conta que olha agora. */
    private static function liberado(string $slug): bool
    {
        return (! in_array($slug, [DocumentosPessoaApi::ENDERECO, DocumentosPessoaApi::COMPLETO], true) || self::enderecoRecente())
            && DocumentosPessoaApi::contaLiberada($slug, auth()->user());
    }

    /** Endereço mais recente: portão `app.ficha_endereco_recente`, como os de `ProdutosFicha`. */
    private static function enderecoRecente(): bool
    {
        $portao = config('app.ficha_endereco_recente', 'admin');

        return $portao === 'todos' || ($portao === 'admin' && app(\App\Services\Ficha\LoginFicha::class)->admin(auth()->user()));
    }

    /**
     * Localizar pessoa é dado pessoal: pede-se só com a conta de e-mail confirmado e com o motivo, e o resultado abre só para a
     * conta do pedido. O link do pedido, sozinho, não vale aqui.
     */
    public static function exigeLogin(string $produto): bool
    {
        return str_starts_with($produto, self::PREFIXO) && DocumentosPessoaApi::localiza(substr($produto, strlen(self::PREFIXO)));
    }

    /** O botão "Já tenho a matrícula" do topo de Relatórios, Consultas e Pessoas; null se sair de venda. */
    public static function urlJaTenho(): ?string
    {
        return self::vende(self::buscar('leitura-matricula')) ? MarcaFicha::url('/app/certidoes/leitura-matricula/pedir') : null;
    }

    /** @return array<string, array{PF: ?float, PJ: ?float}> preço por estado e tipo, das opções da API (uma leitura por requisição) */
    public static function precosPessoa(string $slug): array
    {
        $precos = (array) (app('ficha.consultas_pessoa')[$slug] ?? []);
        if (! $precos) {
            return [];
        }

        $exclusivo = ConsultasAssinante::preco(auth()->user(), $slug);
        if ($exclusivo !== null) {
            array_walk_recursive($precos, static function (&$valor) use ($exclusivo) {
                if (is_numeric($valor)) {
                    $valor = min((float) $valor, $exclusivo);
                }
            });
        }

        return $precos;
    }

    public static function precoPessoa(string $slug, string $uf, string $tipo): ?float
    {
        $v = self::precosPessoa($slug)[strtoupper($uf)][$tipo] ?? null;

        return is_numeric($v) ? round((float) $v, 2) : null;
    }

    /** O menor preço da consulta de pessoa em qualquer estado e tipo; null = não vende. */
    public static function aPartirDe(string $slug): ?float
    {
        $valores = array_filter(array_merge(...array_map(fn ($u) => array_values((array) $u), array_values(self::precosPessoa($slug)))), 'is_numeric');

        return $valores === [] ? null : round((float) min($valores), 2);
    }

    /** @return list<string> os estados onde a consulta de pessoa vende para algum tipo, em ordem */
    public static function ufsPessoa(string $slug): array
    {
        $ufs = array_keys(array_filter(self::precosPessoa($slug), fn ($u) => array_filter((array) $u, 'is_numeric') !== []));
        sort($ufs);

        return array_values(array_map('strval', $ufs));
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
