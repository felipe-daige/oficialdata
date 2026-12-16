<?php

namespace App\Support\Landing;

use App\Support\Planos\MatrizPlanos;
use Illuminate\Support\Collection;

/** Dados comerciais vivos das seções de catálogo e planos da home. */
final class HomeAoVivo
{
    public static function dados(array $catalogo, Collection $planos): array
    {
        $colunas = MatrizPlanos::colunas($planos);
        $investigativos = MatrizPlanos::daCategoria($colunas, 'investigativo');
        $categorias = [];
        // Nomes concordam com "categoria", por isso não são os de `MatrizPlanos::CATEGORIAS`
        // ("Jurídico"/"Investigativo"/"Integrador"). Categoria nova precisa entrar AQUI também:
        // existir no catálogo publica em /precos, não na home.
        foreach (['juridico' => 'Jurídica', 'investigativo' => 'Investigativa', 'integrador' => 'Integração'] as $categoria => $nome) {
            $pagos = array_filter(MatrizPlanos::daCategoria($colunas, $categoria), fn ($coluna) => ! $coluna['is_free']);
            if ($pagos !== []) {
                $categorias[$categoria] = ['nome' => $nome, 'planos' => array_map(self::planoCard(...), $pagos)];
            }
        }

        return [
            'grupos' => collect($catalogo)->groupBy('grupo')->sortByDesc(fn ($itens) => $itens->count()),
            'catalogo' => array_map(fn ($f) => [
                'n' => $f['nome'], 'o' => $f['orgao_nome'], 'p' => $f['preco'],
                'a' => $f['preco_a_partir_de'], 'g' => $f['grupo'], 'd' => $f['documentos'],
            ], $catalogo),
            'planos' => MatrizPlanos::daCategoria($colunas, 'juridico'),
            'plano_gratuito' => isset($colunas['free']) ? self::planoCard($colunas['free']) : null,
            'categorias_planos' => $categorias,
            'investigacao_desde' => $investigativos ? min(array_column($investigativos, 'preco_mes')) : null,
        ];
    }

    /** Síntese de apresentação; preços, cotas e frases continuam na matriz comercial. */
    private static function planoCard(array $coluna): array
    {
        $rotulos = match (true) {
            (bool) $coluna['is_free'] => ['Alertas por OAB'],
            ($coluna['categoria'] ?? 'juridico') === 'investigativo' => ['Descontos da investigação', 'Ferramenta de investigação', 'Equipe'],
            // Integrador: as três taxas; a economia contra o avulso vem de `cotaCard`.
            ($coluna['categoria'] ?? 'juridico') === \App\Models\SubscriptionPlan::CATEGORIA_INTEGRADOR => ['Pesquisa prévia', 'Matrícula', 'Inteiro teor'],
            default => ['Processos por OAB ilimitados', 'Processos acompanhados', 'Partes · semanal', 'Além da cota', 'Cartório sem taxa', 'Extras e relatórios', 'Extraordinárias e excedentes'],
        };
        $itens = collect(MatrizPlanos::itensCard($coluna))->keyBy(fn ($item) => $item[0]);
        $cota = MatrizPlanos::cotaCard($coluna);
        // Planos legados sem escada mantêm a cota que a home já publicava.
        if ($cota === null && ! $coluna['is_free'] && ($coluna['categoria'] ?? 'juridico') === 'juridico' && ($n = (int) ($coluna['plano']->capabilities['consultas_inclusas_mes'] ?? 0)) > 0) {
            $cota = ['numero' => (string) $n, 'por' => '/mês', 'rotulo' => 'consultas', 'nota' => 'Incluídas na mensalidade', 'data' => (string) $n];
        }

        $taxas = [];
        if (($coluna['categoria'] ?? '') === \App\Models\SubscriptionPlan::CATEGORIA_INTEGRADOR) {
            foreach (['pesquisa_previa_bens' => 'Pesquisa prévia', 'registradores_matricula' => 'Visualização de matrícula', 'registradores_certidao' => 'Certidão de inteiro teor'] as $chave => $nome) {
                $taxas[] = [
                    'nome' => $nome,
                    'avulso' => \App\Support\Consultas\PrecoOnr::taxaAvulsaApi($chave),
                    'plano' => (float) config("planos.integradores.{$coluna['codigo']}.taxas.{$chave}", 0),
                ];
            }
        }

        $investigacao = null;
        if (($coluna['categoria'] ?? '') === 'investigativo') {
            $caps = (array) ($coluna['plano']->capabilities ?? []);
            $investigacao = [
                'ilimitada' => (bool) ($caps['localizacao_ilimitada'] ?? false),
                // Cota diária (08/12/2026) primeiro; o mensal fica para plano antigo.
                'localizacoes' => (int) (($caps['localizacao_inclusas_dia'] ?? 0) ?: ($caps['localizacao_inclusas_mes'] ?? 0)),
                'por_dia' => (int) ($caps['localizacao_inclusas_dia'] ?? 0) > 0,
                'teto_dia' => (int) ($caps['localizacao_teto_dia'] ?? 0),
                'credito' => (int) ($caps['credito_inclusas_mes'] ?? 0),
                'assentos' => $coluna['valores']['assentos'],
                'desconto_consultas' => MatrizPlanos::descontoAvulsa($caps),
                'desconto_relatorios' => (int) ($caps['desconto_relatorios_pct'] ?? 0),
                'destaque' => $coluna['codigo'] === 'investigacao_100',
                'publico' => match ($coluna['codigo']) {
                    'investigacao_50' => 'Para demandas pontuais.',
                    'investigacao_100' => 'Para uma rotina constante.',
                    default => 'Para operações com mais volume.',
                },
            ];
        }

        $juridico = null;
        if (! $coluna['is_free'] && ($coluna['categoria'] ?? 'juridico') === 'juridico') {
            $caps = (array) ($coluna['plano']->capabilities ?? []);
            $extras = $itens->get('Extras e relatórios');
            $diaria = \App\Support\Planos\EscadaPlanos::diaria($caps);
            $juridico = [
                // Cota diária (08/12/2026): o número grande é do dia e o "extra" é o excedente fixo.
                'diaria' => $diaria,
                'por' => $diaria ? '/dia' : '/mês',
                'consultas' => $diaria ? (int) $caps['consultas_inclusas_dia'] : (isset($caps['consultas_inclusas_mes']) ? (int) $caps['consultas_inclusas_mes'] : null),
                'processos' => (int) ($caps['processos_monitorados_inclusos'] ?? 0),
                'oabs' => (int) ($caps['oabs_monitoradas'] ?? 0),
                'buscas' => (int) ($caps['partes_inclusas'] ?? 0),
                'extras_label' => $diaria ? 'Além da cota' : ($extras !== null ? 'Extras e relatórios' : 'Consultas extras'),
                'extras_valor' => $diaria ? $itens->get('Além da cota')[1] : ($extras[1] ?? $itens->get('Extraordinárias e excedentes')[1] ?? 'Conforme plano'),
            ];
        }

        return $coluna + [
            'juridico_home' => $juridico,
            'investigacao_home' => $investigacao,
            'taxas_home' => $taxas,
            'cota_home' => $cota,
            'itens_home' => collect($rotulos)->filter(fn ($rotulo) => $itens->has($rotulo))
                ->take(($coluna['categoria'] ?? 'juridico') === 'juridico' ? 4 : 3)
                ->map(fn ($rotulo) => MatrizPlanos::fraseItem(...$itens[$rotulo]))->all(),
        ];
    }
}
