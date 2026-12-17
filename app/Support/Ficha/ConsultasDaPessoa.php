<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\FichaPessoaPedido;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Reports\LaudoImovel;
use Illuminate\Support\Collection;

/**
 * Os atalhos e o "consultando agora" da página da pessoa (pedido do Felipe, 16/12/2026): para cada um dos 5 temas, onde
 * ver o resultado, como consultar o que falta e o que está rodando neste momento.
 *
 * O que cada ficha consulta em cada pessoa sai de `ConsultasPessoaFicha`, a lista que o teste dela confere contra a
 * composição real do relatório: a tela não diz que está consultando o que o pedido não consulta.
 */
final class ConsultasDaPessoa
{
    /** Consultas avulsas que respondem cada tema. */
    private const AVULSAS = [
        'processos' => ['processos'],
        'protestos' => ['protestos'],
        'dividas' => ['dividas', 'debitos-federais'],
        'certidoes' => ['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal'],
        'sancoes' => ['sancoes'],
    ];

    /** Qual grupo de `ConsultasPessoaFicha` vale para cada papel, por ficha. O fiador leva as mesmas do inquilino. */
    private const GRUPO_DO_PAPEL = [
        'posso-comprar' => ['vendedor' => 0, 'co_dono' => 1, 'conjuge' => 1, 'dono_anterior' => 2],
        'kit-da-escritura' => ['vendedor' => 0, 'co_dono' => 1, 'conjuge' => 1],
        'posso-alugar' => ['inquilino' => 0, 'fiador' => 0, 'co_dono' => 2, 'conjuge' => 2],
        'pronto-para-anunciar' => ['vendedor' => 0, 'co_dono' => 1, 'conjuge' => 1],
        'imoveis-da-pessoa' => ['pessoa' => 0],
        'vigia-ate-a-escritura' => ['vendedor' => 0, 'co_dono' => 1, 'conjuge' => 1],
    ];

    /** Certidão avulsa => o grupo de fonte que mostra que ela já foi tirada. */
    private const CERTIDAO_FEITA = ['certidao-trabalhista' => '/^trabalhista$/', 'certidao-civel-tj' => '/^tj_/', 'certidao-justica-federal' => '/^judicial_federal$/'];

    /** @return list<string> os temas que o pedido consulta nesta pessoa, com este papel */
    public static function temasDe(FichaPedido $p, string $papel, bool $empresa): array
    {
        $produto = (string) $p->produto;
        if (PedidoFichaService::modoDe($produto) === 'documento') {
            $slug = DocumentosFicha::doProduto($produto)['slug'] ?? '';

            return array_keys(array_filter(self::AVULSAS, fn (array $slugs) => in_array($slug, $slugs, true)));
        }
        $grupo = ConsultasPessoaFicha::de($produto)[self::GRUPO_DO_PAPEL[$produto][$papel] ?? -1] ?? null;
        $temas = [];
        foreach ((array) ($grupo['itens'] ?? []) as $item) {
            if (str_contains($item['texto'], $empresa ? 'se for pessoa física' : 'se for empresa')) {
                continue;
            }
            foreach ($item['fontes'] as $fonte) {
                $temas[] = self::temaDaChave(is_array($fonte) ? (string) $fonte[0] : $fonte);
            }
        }

        return array_values(array_intersect(array_keys(FichaDaPessoa::TEMAS), array_filter($temas)));
    }

    private static function temaDaChave(string $chave): ?string
    {
        return match ($chave) {
            'tj_processos', 'trf_processos' => 'processos',
            'tj_certidao_civel' => 'certidoes',
            default => LeitorResultados::temaDe(app(LeitorResultados::class)->grupoDe($chave)),
        };
    }

    /**
     * O que está sendo consultado agora, por tema. O Vigia fica de fora: ele acompanha por semanas, não está "carregando".
     * Com `$andamento` (o da OficialData, por pedido) vem quantas fontes já responderam.
     *
     * @param  Collection<int, FichaPessoaPedido>  $aparicoes
     * @param  (callable(FichaPedido): ?array)|null  $andamento
     * @return array<string, array{feitas: ?int, total: ?int, pedido: int, link: string, produto: string}>
     */
    public static function agora(Collection $aparicoes, FichaPessoa $pessoa, ?callable $andamento = null): array
    {
        $saida = [];
        foreach ($aparicoes as $a) {
            $p = $a->pedido;
            if ($p?->status !== FichaPedido::EM_PRODUCAO || $a->consultas !== null || PedidoFichaService::modoDe((string) $p->produto) === 'vigia') {
                continue;
            }
            $temas = self::temasDe($p, (string) $a->papel, $pessoa->tipo === 'PJ');
            $vivo = $temas !== [] && $andamento !== null ? $andamento($p) : null;
            foreach ($temas as $tema) {
                [$feitas, $total] = self::contar($vivo, $tema, (string) $a->papel, (string) $pessoa->nome);
                // Dois pedidos rodando no mesmo tema: vale o mais novo, que é o primeiro da lista.
                $saida[$tema] ??= ['feitas' => $feitas, 'total' => $total, 'pedido' => $p->id, 'link' => $p->naArea(), 'produto' => (string) (ProdutosFicha::nomeDe((string) $p->produto) ?? 'Pedido')];
            }
        }

        return $saida;
    }

    /** @return array{0: ?int, 1: ?int} quantas fontes do tema já responderam e quantas são; nulos quando ainda não se sabe */
    private static function contar(?array $vivo, string $tema, string $papel, string $nome): array
    {
        if (is_array($vivo['tribunais'] ?? null)) {
            $fontes = array_column($vivo['tribunais'], 'estado');

            return [count(array_filter($fontes, fn ($e) => ! in_array($e, ['fila', 'agora'], true))), count($fontes)];
        }
        // Relatório: só as consultas desta pessoa. O inquilino é o principal do pedido e vem sem papel.
        $minhas = array_filter((array) ($vivo['consultas'] ?? []), fn ($x) => ($x['tema'] ?? null) === $tema
            && ($papel === 'inquilino' ? ($x['papel'] ?? null) === null : ($x['papel'] ?? null) === $papel)
            && ($papel === 'inquilino' || blank($x['pessoa'] ?? null) || LaudoImovel::nome($x['pessoa']) === LaudoImovel::nome($nome)));

        return $minhas === [] ? [null, null] : [count(array_filter($minhas, fn ($x) => in_array($x['estado'] ?? '', ['feita', 'falhou'], true))), count($minhas)];
    }

    /**
     * Temas que o pedido consultou mas que só estão no PDF dele: o Vigia, a busca de imóveis e o relatório antigo não
     * devolvem o resultado por pessoa. Dizer "não consultado" nesses seria falso.
     *
     * @param  Collection<int, FichaPessoaPedido>  $aparicoes
     * @return array<string, array{link: string, rotulo: string, produto: string}>
     */
    public static function soNoPdf(Collection $aparicoes, FichaPessoa $pessoa): array
    {
        $saida = [];
        foreach ($aparicoes as $a) {
            $p = $a->pedido;
            $vigia = $p !== null && PedidoFichaService::modoDe((string) $p->produto) === 'vigia';
            if ($p === null || $a->consultas !== null || ! ($p->status === FichaPedido::PRONTO || ($vigia && $p->status === FichaPedido::EM_PRODUCAO)) || self::ficouDeFora($p, $pessoa)) {
                continue;
            }
            foreach (self::temasDe($p, (string) $a->papel, $pessoa->tipo === 'PJ') as $tema) {
                $saida[$tema] ??= ['link' => $p->naArea(), 'rotulo' => self::rotuloDoPedido($p), 'produto' => (string) (ProdutosFicha::nomeDe((string) $p->produto) ?? 'Pedido')];
            }
        }

        return $saida;
    }

    /** O relatório disse que não consultou esta pessoa (sem CPF, acima do limite): não há PDF para abrir. */
    private static function ficouDeFora(FichaPedido $p, FichaPessoa $pessoa): bool
    {
        return collect([...(array) data_get($p->dados, 'motor.resultado.pessoas', []), ...(array) data_get($p->dados, 'motor.resultado.fiador.pessoas', [])])
            ->contains(fn ($x) => preg_replace('/\D/', '', (string) ($x['documento'] ?? '')) === $pessoa->documento && ($x['consultada'] ?? true) === false);
    }

    /** O que o botão do pedido faz, pela situação dele. */
    public static function rotuloDoPedido(FichaPedido $p): string
    {
        return match ($p->status) {
            FichaPedido::PRONTO => 'Abrir Resultado',
            FichaPedido::EM_PRODUCAO, FichaPedido::AGUARDANDO_ORCAMENTO => 'Acompanhar',
            FichaPedido::AGUARDANDO_PAGAMENTO => 'Pagar o Pix',
            FichaPedido::ORCADO => 'Ver orçamento',
            default => 'Ver pedido',
        };
    }

    /**
     * Como consultar o tema nesta pessoa: as avulsas à venda que ainda não foram tiradas, já com ela no formulário. Tema
     * nunca consultado e sem avulsa à venda leva ao Posso comprar?, que consulta os cinco.
     *
     * @param  list<array<string, mixed>>  $fontes  as fontes que já responderam
     * @return list<array{nome: string, url: string, preco: ?string, emissor: ?string, logos: list<array<string, mixed>>, icone: string, botao: string}>
     */
    public static function paraConsultar(string $tema, FichaPessoa $pessoa, array $fontes = []): array
    {
        $grupos = array_map(fn ($f) => (string) ($f['grupo'] ?? ''), $fontes);
        $saida = [];
        foreach (self::AVULSAS[$tema] ?? [] as $slug) {
            // A certidão federal é alternativa para pedidos antigos e quando a pesquisa não estiver à venda.
            if ($slug === 'debitos-federais' && $saida !== []) {
                continue;
            }
            $doc = DocumentosFicha::buscar($slug);
            if (! DocumentosFicha::vende($doc) || (isset(self::CERTIDAO_FEITA[$slug]) && preg_grep(self::CERTIDAO_FEITA[$slug], $grupos) !== [])) {
                continue;
            }
            $precos = array_filter(array_column(DocumentosFicha::precosPessoa($slug), $pessoa->tipo === 'PJ' ? 'PJ' : 'PF'), 'is_numeric');
            // Não vende para este tipo de pessoa em estado nenhum: não oferece.
            if ($precos !== []) {
                $saida[] = ['nome' => $doc['nome'], 'url' => MarcaFicha::url('/app/certidoes/'.$slug.'/pedir?pessoa='.$pessoa->id), 'preco' => (count(array_unique($precos)) > 1 ? 'a partir de ' : '').AreaFicha::brl((float) min($precos)),
                    'emissor' => OrgaosFicha::emissor($slug), 'logos' => OrgaosFicha::doDocumento($slug), 'icone' => DocumentosFichaPagina::ICONES[$slug] ?? 'documento', 'botao' => 'Consultar'];
            }
        }
        // Sem avulsa à venda, quem consulta o tema é o Posso comprar?.
        if ($saida === [] && $fontes === [] && ($comprar = ProdutosFicha::buscar('posso-comprar')) !== null && $comprar['disponivel']) {
            $preco = collect(ProdutosFicha::catalogoArea())->firstWhere('slug', 'posso-comprar')['preco'] ?? null;
            $saida[] = ['nome' => 'Vem na ficha Posso comprar?', 'url' => MarcaFicha::url('/app/relatorios/posso-comprar/pedir?pessoa='.$pessoa->id), 'preco' => $preco,
                'emissor' => 'Confere os 5 assuntos de uma vez', 'logos' => [], 'icone' => (string) $comprar['icone'], 'botao' => 'Ver relatório'];
        }

        return $saida;
    }
}
