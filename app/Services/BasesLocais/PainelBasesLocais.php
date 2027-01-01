<?php

namespace App\Services\BasesLocais;

use App\Services\Pgfn\DevedoresPgfn;
use App\Services\Pgfn\OrigemDadosAbertosPgfn;
use App\Services\Rfb\RepositorioDumpRfb;
use App\Support\AgendaCargas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Estado das bases locais (banco `rfb`) para o painel `/app/admin/bases-locais`.
 *
 * Lê o que as próprias cargas já gravam — ledger (`pgfn_carga`/`rfb_carga`), view publicada e o
 * catálogo do Postgres —, sem tabela nova. A versão publicada sai da DEPENDÊNCIA real da view, como
 * nas classes de sincronização: é o que a busca responde de fato.
 */
class PainelBasesLocais
{
    /** Carga sem `terminada_em` há mais que isto é considerada interrompida, não "em andamento". */
    private const HORAS_ANDAMENTO = 6;

    public const BASES = [
        'pgfn' => [
            'rotulo' => 'Dívida Ativa (PGFN)',
            'descricao' => 'Dados abertos trimestrais da PGFN, alimenta a fonte "Dívida Ativa, Lista de Devedores PGFN".',
            'ledger' => 'pgfn_carga',
            'versao' => 'trimestre',
            'prefixo' => 'pgfn_inscricoes_',
            'view' => 'pgfn_inscricoes',
            'comando' => 'pgfn:devedores-sync',
        ],
        'rfb_socios' => [
            'rotulo' => 'Sócios (Receita)',
            'descricao' => 'Quadro societário dos dados abertos do CNPJ, alimenta a participação societária.',
            'ledger' => 'rfb_carga',
            'versao' => 'competencia',
            'prefixo' => 'socios_',
            'view' => 'socios',
            'comando' => 'rfb:socios-sync',
        ],
        'rfb_contatos' => [
            'rotulo' => 'Contatos do CNPJ (Receita)',
            'descricao' => 'E-mails e telefones dos estabelecimentos, dos dados abertos do CNPJ.',
            'ledger' => 'rfb_carga',
            'versao' => 'competencia',
            'prefixo' => 'estabelecimentos_contatos_',
            'view' => 'estabelecimentos_contatos',
            'comando' => 'rfb:estabelecimentos-sync',
        ],
        'rfb_cnpj_indexavel' => [
            'rotulo' => 'CNPJs do sitemap (Receita)',
            'descricao' => 'Lista curada de empresas oferecida ao buscador em /sitemap-empresas.xml.',
            'ledger' => 'rfb_carga',
            'versao' => 'competencia',
            'prefixo' => 'cnpj_indexavel_',
            'view' => 'cnpj_indexavel',
            'comando' => 'rfb:cnpj-indexavel-sync',
        ],
        // Listas públicas: um ledger para todas, separadas pelo prefixo da tabela, como o
        // `rfb_carga`. docs/plataforma/camada-consultas/listas-publicas.md
        'lista_ofac' => [
            'rotulo' => 'Sanções OFAC (EUA)',
            'descricao' => 'SDN List do Tesouro dos EUA, alimenta a fonte "Sanções OFAC".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_ofac_c',
            'view' => 'lista_ofac',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['ofac']],
        ],
        'lista_onu' => [
            'rotulo' => 'Sanções ONU',
            'descricao' => 'Lista consolidada do Conselho de Segurança, alimenta a fonte "Sanções ONU".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_onu_c',
            'view' => 'lista_onu',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['onu']],
        ],
        'lista_icij' => [
            'rotulo' => 'Offshore Leaks (ICIJ)',
            'descricao' => 'Panama, Paradise e Pandora Papers, alimenta a fonte "Offshore Leaks".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_icij_c',
            'view' => 'lista_icij',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['icij']],
        ],
        'lista_mte_escravo' => [
            'rotulo' => 'Lista suja do trabalho escravo (MTE)',
            'descricao' => 'Cadastro de Empregadores do MTE, alimenta a fonte "Trabalho escravo".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_mte_escravo_c',
            'view' => 'lista_mte_escravo',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['mte_escravo']],
        ],
        'lista_pep' => [
            'rotulo' => 'Pessoas expostas politicamente (CGU)',
            'descricao' => 'Lista mensal do Portal da Transparência (CGU), alimenta a fonte "CGU: Pessoas Expostas Politicamente".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_pep_c',
            'view' => 'lista_pep',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['pep']],
        ],
        'lista_ue' => [
            'rotulo' => 'Sanções União Europeia',
            'descricao' => 'Lista consolidada de sanções financeiras da Comissão Europeia, alimenta a fonte "União Europeia: Sanções".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_ue_c',
            'view' => 'lista_ue',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['ue']],
        ],
        'lista_uk' => [
            'rotulo' => 'Sanções Reino Unido',
            'descricao' => 'UK Sanctions List do governo britânico (FCDO), alimenta a fonte "Reino Unido: Sanções".',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_uk_c',
            'view' => 'lista_uk',
            'comando' => 'listas:sync',
            'argumentos' => ['lista' => ['uk']],
        ],
        'lista_itbi_sao_paulo' => [
            'rotulo' => 'Vendas do ITBI: São Paulo',
            'descricao' => 'Vendas de apartamentos publicadas pela prefeitura, alimentam o "Quanto vale?" da Ficha do Imóvel.',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_itbi_sao_paulo_c',
            'view' => 'lista_itbi_sao_paulo',
            'comando' => 'vendas-itbi:sync',
            'argumentos' => ['cidade' => ['sao_paulo']],
        ],
        'lista_itbi_belo_horizonte' => [
            'rotulo' => 'Vendas do ITBI: Belo Horizonte',
            'descricao' => 'Vendas de apartamentos publicadas pela prefeitura, alimentam o "Quanto vale?" da Ficha do Imóvel.',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_itbi_belo_horizonte_c',
            'view' => 'lista_itbi_belo_horizonte',
            'comando' => 'vendas-itbi:sync',
            'argumentos' => ['cidade' => ['belo_horizonte']],
        ],
        'lista_itbi_porto_alegre' => [
            'rotulo' => 'Vendas do ITBI: Porto Alegre',
            'descricao' => 'Vendas de apartamentos publicadas pela prefeitura, alimentam o "Quanto vale?" da Ficha do Imóvel.',
            'ledger' => 'lista_publica_carga',
            'versao' => 'versao',
            'prefixo' => 'lista_itbi_porto_alegre_c',
            'view' => 'lista_itbi_porto_alegre',
            'comando' => 'vendas-itbi:sync',
            'argumentos' => ['cidade' => ['porto_alegre']],
        ],
    ];

    /** @return array<string,mixed> */
    public function definicao(string $base): array
    {
        return self::BASES[$base] ?? throw new NotFoundHttpException("Base desconhecida: {$base}");
    }

    /**
     * Com $semRede, a versão da origem sai só do cache: a tela Sistema do admin novo não pode
     * esperar a Receita (PROPFIND de até 120 s) nem a PGFN a cada abertura.
     *
     * @return list<array<string,mixed>>
     */
    public function bases(bool $semRede = false): array
    {
        return array_map(fn ($base) => $this->estado($base, $semRede), array_keys(self::BASES));
    }

    /** @return array<string,mixed> */
    public function estado(string $base, bool $semRede = false): array
    {
        $def = $this->definicao($base);
        $tabela = $this->tabelaDaView($def['view']);
        $historico = $this->historico($base);
        $publicada = $tabela === null ? null : $historico->firstWhere('tabela', $tabela)
            ?? $this->ledger($base)->where('tabela', $tabela)->orderByDesc('id')->first();
        $versao = $publicada->{$def['versao']} ?? null;
        $origem = $this->versaoNaOrigem($base, $semRede);

        return [
            'chave' => $base,
            'rotulo' => $def['rotulo'],
            'descricao' => $def['descricao'],
            'comando' => $def['comando'],
            'versao' => $versao,
            'versao_rotulo' => $this->rotuloVersao($base, $versao),
            'publicada' => $publicada,
            'tamanho' => $tabela !== null ? $this->tamanho($tabela) : null,
            'origem' => $origem,
            'origem_rotulo' => $this->rotuloVersao($base, $origem),
            // Base que tem versão na origem mas cuja leitura não está no cache (só com $semRede).
            'origem_sem_leitura' => $semRede && $origem === null && ! str_starts_with($base, 'lista_'),
            'desatualizada' => $origem !== null && $versao !== null && strcmp($origem, $versao) > 0,
            'ultima' => $historico->first(),
            'historico' => $historico,
            'em_andamento' => $this->emAndamento($base),
            'proxima' => AgendaCargas::proxima($base)->setTimezone('America/Sao_Paulo'),
        ];
    }

    public function emAndamento(string $base): bool
    {
        return $this->ledger($base)
            ->whereNull('terminada_em')
            ->where('iniciada_em', '>', now()->subHours(self::HORAS_ANDAMENTO))
            ->exists();
    }

    /** `2026_trimestre_02` → `06/2026`; `2026-08` → `08/2026`. */
    public function rotuloVersao(string $base, ?string $versao): ?string
    {
        if ($versao === null) {
            return null;
        }

        if ($base === 'pgfn') {
            return DevedoresPgfn::posicao($versao) ?? $versao;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $versao, $m)) {
            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }

        return preg_match('/^(\d{4})-(\d{2})$/', $versao, $m) ? "{$m[2]}/{$m[1]}" : $versao;
    }

    /**
     * Versão mais nova publicada pela ORIGEM. É rede (PGFN por HEAD, RFB por WebDAV), então vai para
     * o cache por 1 h e falha calada: a tela diz "não verificado", nunca derruba o painel.
     */
    public function versaoNaOrigem(string $base, bool $semRede = false): ?string
    {
        // Lista pública: a versão só se sabe baixando o arquivo, e é isso que a carga diária faz.
        if (str_starts_with($base, 'lista_')) {
            return null;
        }

        // Só a leitura já guardada: consulta explícita da origem passa pelo mesmo cache.
        if ($semRede) {
            return Cache::get("bases-locais:origem:{$base}");
        }

        return Cache::remember("bases-locais:origem:{$base}", 3600, function () use ($base) {
            try {
                return $base === 'pgfn'
                    ? app(OrigemDadosAbertosPgfn::class)->ultimoTrimestre()
                    : app(RepositorioDumpRfb::class)->ultimaCompetencia();
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function historico(string $base)
    {
        $coluna = $this->definicao($base)['versao'];

        return $this->ledger($base)->orderByDesc('id')->limit(5)->get()->map(function ($c) use ($base, $coluna) {
            $c->versao_rotulo = $this->rotuloVersao($base, $c->{$coluna} ?? null);
            $c->iniciada_em = $c->iniciada_em ? CarbonImmutable::parse($c->iniciada_em)->setTimezone('America/Sao_Paulo') : null;
            $c->terminada_em = $c->terminada_em ? CarbonImmutable::parse($c->terminada_em)->setTimezone('America/Sao_Paulo') : null;
            $c->minutos = $c->iniciada_em && $c->terminada_em ? (int) round($c->iniciada_em->diffInSeconds($c->terminada_em) / 60) : null;

            return $c;
        });
    }

    private function ledger(string $base): \Illuminate\Database\Query\Builder
    {
        $def = $this->definicao($base);
        $query = DB::connection('rfb')->table($def['ledger']);

        // `rfb_carga` (sócios e contatos) e `lista_publica_carga` (as sete listas) são compartilhados:
        // o que separa as bases é o nome do snapshot.
        if (in_array($def['ledger'], ['rfb_carga', 'lista_publica_carga'], true)) {
            $query->where('tabela', 'like', $def['prefixo'].'%');
        }

        return $query;
    }

    private function tabelaDaView(string $view): ?string
    {
        $linha = DB::connection('rfb')->selectOne(<<<'SQL'
            select c.relname as tabela
            from pg_depend d
            join pg_rewrite r on r.oid = d.objid
            join pg_class v on v.oid = r.ev_class and v.relname = ?
                and v.relnamespace = to_regnamespace(current_schema())
            join pg_class c on c.oid = d.refobjid and c.relkind in ('r', 'u')
            where d.classid = 'pg_rewrite'::regclass and d.refclassid = 'pg_class'::regclass
            limit 1
        SQL, [$view]);

        return $linha->tabela ?? null;
    }

    /** Bytes da tabela publicada com índices — leitura do catálogo, não varre dado. */
    private function tamanho(string $tabela): ?int
    {
        $linha = DB::connection('rfb')->selectOne(
            'select pg_total_relation_size(c.oid) as b from pg_class c where c.relname = ? and c.relnamespace = to_regnamespace(current_schema())',
            [$tabela],
        );

        return isset($linha->b) ? (int) $linha->b : null;
    }
}
