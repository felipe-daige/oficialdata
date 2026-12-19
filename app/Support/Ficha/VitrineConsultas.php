<?php

namespace App\Support\Ficha;

use App\Services\Api\DocumentosPessoaApi;

/**
 * Os cards da tela Consultas da conta (`/app/consultas`, desenho aprovado pelo Felipe em 17/12/2026).
 *
 * Aqui moram os três grupos, a ordem, o nome curto e a frase de cada card. O que está à venda e o preço vêm de
 * `DocumentosFicha`; prazo, ícone e o resumo da gaveta, de `DocumentosFichaPagina`; o logo, de `OrgaosFicha`.
 * Documento novo à venda aparece no grupo dele mesmo sem linha aqui, com o nome do catálogo.
 *
 * Todos os cards têm o mesmo tamanho, entre os grupos também: a área do nome e da frase é fixa no CSS
 * (`.cs-folha__texto`). Por isso nome até NOME_MAX e frase até FRASE_MAX letras, que é o que cabe nela.
 */
final class VitrineConsultas
{
    public const NOME_MAX = 24;

    public const FRASE_MAX = 62;

    /** chave => [nome do grupo, apoio] */
    public const GRUPOS = [
        'imovel' => ['Do imóvel', 'Com a matrícula ou o endereço'],
        'pessoa' => ['Da pessoa', 'Com o CPF ou CNPJ'],
        'bens' => ['Imóveis da pessoa', 'Para descobrir onde o CPF ou CNPJ tem imóvel'],
    ];

    /** grupo => slug => [nome no card, frase], na ordem da tela. */
    public const CARDS = [
        'imovel' => [
            'matricula' => ['Matrícula do imóvel', 'Em PDF e explicada: quem é dono e o que pesa.'],
            'inteiro-teor' => ['Certidão de inteiro teor', 'A matrícula que a escritura pede, explicada.'],
            'certidao-iptu' => ['Certidão de IPTU', 'IPTU em atraso, nas cidades atendidas.'],
            'certidao-onus' => ['Ônus e alienações', 'Penhora, hipoteca ou outra garantia registrada.'],
            'quem-foi-dono' => ['Quem foi dono antes', 'Os donos do imóvel ao longo dos anos.'],
            'monitor-registral' => ['Monitor da matrícula', 'Avisa se a matrícula mudar.'],
            'protocolo-eletronico' => ['Registro da escritura', 'Envia ao cartório e acompanha até registrar.'],
            'outras-certidoes' => ['Outras certidões', 'Vintenária, pacto, convenção e mais.'],
        ],
        'pessoa' => [
            'processos' => ['Processos', 'No Brasil inteiro, nos tribunais que buscam por CPF ou CNPJ.'],
            'protestos' => ['Protestos', 'Título protestado em cartório.'],
            'endereco-recente' => ['Endereço mais recente', 'Onde a base viu a pessoa por último, com a data.'],
            'endereco-completo' => ['Localização completa', 'O endereço com data e todos os contatos, das duas bases.'],
            'contatos-enderecos' => ['Contatos e endereços', 'Telefones, e-mails e endereços do CPF.'],
            'cpf-pelo-nome' => ['CPF pelo nome', 'Quem tem este nome, com CPF e nascimento.'],
            'certidao-trabalhista' => ['Certidão trabalhista', 'Dívida reconhecida na Justiça do Trabalho.'],
            'certidao-civel-tj' => ['Certidão cível', 'Ação no Tribunal de Justiça do estado.'],
            'certidao-justica-federal' => ['Justiça Federal', 'Ação federal, como execução fiscal.'],
            'debitos-federais' => ['Débitos federais', 'Receita Federal e dívida ativa da União.'],
            'empresas-socio' => ['Empresas em que é sócio', 'Participações na base mensal da Receita Federal.'],
            'dividas' => ['Dívidas federais', 'Dívida ativa da União e Cadin.'],
            'sancoes' => ['Sanções', 'Cadastros nacionais e listas internacionais.'],
        ],
        'bens' => [
            'pesquisa-previa' => ['Pesquisa em um estado', 'Em quais cartórios a pessoa aparece.'],
            'pesquisa-nacional' => ['Pesquisa no Brasil todo', 'Vários estados num pedido só.'],
            'pesquisa-qualificada' => ['Pesquisa qualificada', 'O cartório confirma os imóveis dela.'],
            'certidao-propriedade' => ['Certidão de propriedade', 'Prova se ela tem imóvel no cartório.'],
        ],
    ];

    /**
     * Os grupos com os documentos à venda, na ordem da tela; grupo sem documento some. "Já tenho a matrícula"
     * fica de fora: é o botão do topo.
     *
     * @param  list<array<string, mixed>>  $documentos  `DocumentosFicha::todos()` que vendem
     * @return array<string, array{nome: string, apoio: string, cards: list<array<string, mixed>>}>
     */
    public static function grupos(array $documentos, ?string $primeiro = null): array
    {
        $porSlug = array_column(array_filter($documentos, fn (array $d) => $d['campos'] !== 'leitura'), null, 'slug');
        $saida = [];
        foreach (self::GRUPOS as $chave => [$nome, $apoio]) {
            $cards = [];
            foreach (self::CARDS[$chave] as $slug => [$curto, $frase]) {
                if (isset($porSlug[$slug])) {
                    $cards[] = self::card($porSlug[$slug], $curto, $frase);
                    unset($porSlug[$slug]);
                }
            }
            $saida[$chave] = ['nome' => $nome, 'apoio' => $apoio, 'cards' => $cards];
        }
        foreach ($porSlug as $d) {
            $grupo = match ($d['campos']) {
                'consulta-pessoa' => 'pessoa',
                'pessoa', 'nacional', 'qualificada' => 'bens',
                default => 'imovel',
            };
            $saida[$grupo]['cards'][] = self::card($d, $d['nome'], DocumentosFichaPagina::de($d['slug'])['curto']);
        }
        if ($primeiro !== null && isset($saida[$primeiro])) {
            $saida = [$primeiro => $saida[$primeiro]] + $saida;
        }

        return array_filter($saida, fn (array $g) => $g['cards'] !== []);
    }

    /** O menor preço da tela, para a chamada que sai de Relatórios; null sem nada à venda. */
    public static function aPartirDe(): ?string
    {
        $valores = array_map(fn (array $d) => $d['campos'] === 'consulta-pessoa' ? DocumentosFicha::aPartirDe($d['slug']) : $d['taxa'],
            array_filter(DocumentosFicha::todos(), fn (array $d) => DocumentosFicha::vende($d) && $d['campos'] !== 'leitura'));
        $valores = array_filter($valores, 'is_numeric');

        return $valores === [] ? null : AreaFicha::brl((float) min($valores));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function card(array $d, string $nome, string $frase): array
    {
        $pagina = DocumentosFichaPagina::de($d['slug']);
        $daPessoa = $d['campos'] === 'consulta-pessoa';
        $valor = $daPessoa ? DocumentosFicha::aPartirDe($d['slug']) : $d['taxa'];

        return [
            'slug' => $d['slug'], 'titulo' => $d['nome'], 'nome' => $nome, 'frase' => $frase, 'daPessoa' => $daPessoa,
            'icone' => DocumentosFichaPagina::ICONES[$d['slug']] ?? 'documento',
            'logo' => OrgaosFicha::doDocumento($d['slug'])[0] ?? null,
            'fe' => in_array('Com fé pública', $pagina['recebe'], true),
            'valor' => $valor !== null ? AreaFicha::brl((float) $valor) : null,
            // Processos e localizar pessoa têm um preço só, no Brasil inteiro; as outras da pessoa mudam com o estado e o tipo.
            'antes' => $daPessoa && ! in_array($d['slug'], [DocumentosPessoaApi::NACIONAL, DocumentosPessoaApi::EMPRESAS], true) && ! DocumentosPessoaApi::localiza($d['slug']) ? 'a partir de' : null,
            'depois' => ! $daPessoa && $d['cartorio'] && $valor !== null ? '+ emolumento' : null,
            'prazo' => DocumentosFichaPagina::PRAZOS[$d['slug']] ?? $d['prazo'],
            'documento' => $d, 'pagina' => $pagina,
        ];
    }
}
