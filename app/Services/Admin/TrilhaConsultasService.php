<?php

namespace App\Services\Admin;

use App\Services\Consultas\FonteRegistry;
use App\Support\Documento;
use App\Support\NomeFonte;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A trilha de consultas de TODOS os usuários (`/app/admin/consultas`): uma linha por LOTE, com
 * as fontes daquele pedido dentro dela.
 *
 * Existe porque o operador não entra na conta do cliente: quando alguém liga dizendo "minha
 * consulta não veio", a única evidência disponível era o log de aplicação — que não sabe quem
 * pagou, nem qual das dez fontes do lote foi a que falhou. Aqui fonte, código do provedor e dono
 * ficam na mesma linha.
 *
 * 🔴 A expansão fonte-a-fonte acontece NO POSTGRES (`jsonb_object_keys` num LATERAL), não em PHP.
 * Puxar os lotes e explodir as fontes na memória pagina errado: a página 2 não existe até a 1 ser
 * expandida, e o custo cresce com o histórico inteiro, não com a página pedida.
 *
 * 🔴 A linha da trilha só NASCE quando o alvo termina — mas o crédito do cliente sai no INSTANTE
 * do pedido. Entre um e outro a tela dizia "nenhuma consulta" para um lote de R$ 165 já debitado,
 * e o operador concluía que o cliente pagou por nada. Daí `emAndamento()` (o que está em voo,
 * lido de `consulta_lotes`, não de resultado) e `resumo()` (o dinheiro dos dois lados).
 */
class TrilhaConsultasService
{
    /** Lotes que ainda não fecharam — o que já saiu do saldo e ainda não virou linha. */
    private const STATUS_EM_VOO = ['pendente', 'processando'];

    /** Da entrega para a falha — a ordem em que o cabeçalho do lote lê os desfechos. */
    private const ORDEM_DESFECHO = ['sucesso', 'nao_encontrado', 'indeterminado', 'erro_participante', 'retry', 'fatal'];

    public function __construct(private FonteRegistry $registry) {}

    /**
     * Uma linha por LOTE — o que a tela pagina. As fontes ficam dentro, em `linhasDosLotes()`.
     *
     * 🔴 A página conta PEDIDO, não fonte. Paginando por linha, um lote de 60 fontes ocupava duas
     * páginas inteiras e o pedido seguinte sumia da primeira; o operador não conseguia dizer de
     * quantos pedidos a tela estava falando.
     *
     * 🔴 O filtro continua sendo de LINHA: ele decide quais lotes aparecem E o que sobra dentro
     * deles. Por isso `fontes` sai de `count(*)` sobre a base filtrada, e não do lote inteiro —
     * um cabeçalho dizendo "10 fontes" sob o filtro de uma só mentiria sobre o que a expansão
     * mostra.
     *
     * @param  array<string, mixed>  $filtros  user, lote, fonte, status, codigo, de, ate, q
     */
    public function lotes(array $filtros, int $porPagina = 25, ?int $pagina = null): LengthAwarePaginator
    {
        [$base, $bind] = $this->montarBase($filtros);

        $total = (int) (DB::selectOne("SELECT count(DISTINCT l.id) AS t {$base}", $bind)->t ?? 0);

        $pagina = $pagina ?: LengthAwarePaginator::resolveCurrentPage();
        $offset = ($pagina - 1) * $porPagina;

        $registros = DB::select("
            SELECT
                l.id,
                l.user_id,
                l.status,
                l.origem,
                l.creditos_cobrados,
                u.name AS user_nome,
                u.email AS user_email,
                count(*) AS fontes,
                count(DISTINCT r.id) AS alvos,
                min(x.alvo_nome) AS alvo_nome,
                min(x.alvo_documento) AS alvo_documento,
                coalesce(sum((x.meta->>'custo')::numeric), 0) AS custo,
                max(r.consultado_em) AS ultima
            {$base}
            GROUP BY l.id, l.user_id, l.status, l.origem, l.creditos_cobrados, u.name, u.email
            ORDER BY max(r.consultado_em) DESC NULLS LAST, l.id DESC
            LIMIT {$porPagina} OFFSET {$offset}", $bind);

        $desfechos = $this->desfechosPorLote($filtros, array_map(fn ($r) => (int) $r->id, $registros));

        $itens = collect($registros)->map(fn ($r) => $this->montarCabecalho($r, $desfechos[(int) $r->id] ?? []));

        return new LengthAwarePaginator($itens, $total, $porPagina, $pagina, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    /**
     * As linhas de fonte, uma por fonte de cada alvo — o miolo que abre dentro do lote.
     *
     * 🔴 `$loteIds` não é opcional na prática: a tela SEMPRE passa os lotes da página. Sem ele a
     * consulta varre o histórico inteiro, que é exatamente o custo que a paginação por lote
     * existe para evitar. O parâmetro nulo serve à leitura de teste e a comandos pontuais.
     *
     * @param  array<string, mixed>  $filtros  user, lote, fonte, status, codigo, de, ate, q
     * @param  list<int>|null  $loteIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function linhasDosLotes(array $filtros, ?array $loteIds = null): \Illuminate\Support\Collection
    {
        if ($loteIds !== null && $loteIds === []) {
            return collect();
        }

        [$base, $bind] = $this->montarBase($filtros);
        $recorte = $loteIds === null ? '' : ' AND l.id IN ('.implode(',', array_map('intval', $loteIds)).')';

        $registros = DB::select("
            SELECT
                r.id AS resultado_id,
                r.consulta_lote_id AS lote_id,
                r.consultado_em,
                r.status AS linha_status,
                r.error_message,
                l.user_id,
                u.name AS user_nome,
                u.email AS user_email,
                f.chave AS fonte_chave,
                x.codigo,
                x.status,
                x.alvo_documento,
                x.alvo_nome,
                x.meta->>'billable' AS billable,
                (x.meta->>'custo')::numeric AS custo,
                x.erro->>'origem' AS erro_origem,
                (x.erro->>'tentativas')::int AS tentativas
            {$base}{$recorte}
            ORDER BY r.consultado_em DESC NULLS LAST, r.id DESC, f.chave", $bind);

        return collect($registros)->map(fn ($r) => $this->montarLinha($r));
    }

    /**
     * Quantas fontes de cada desfecho em cada lote da página — a quebra que o cabeçalho mostra
     * fechado ("7 sucesso · 2 nada consta · 1 falha").
     *
     * Consulta própria em vez de `count(*) FILTER` no agregado do lote porque o vocabulário de
     * status é aberto: fonte nova que devolva desfecho ainda não previsto aparece aqui sozinha,
     * em vez de sumir numa coluna que ninguém lembrou de somar.
     *
     * @param  list<int>  $loteIds
     * @return array<int, array<string, int>>
     */
    private function desfechosPorLote(array $filtros, array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        [$base, $bind] = $this->montarBase($filtros);
        $lista = implode(',', array_map('intval', $loteIds));

        // `coalesce(..., 'sucesso')` repete a inferência de `montarLinha()`: o histórico anterior
        // ao `_fontes_meta` não gravou status, e um resultado persistido só existe porque a
        // origem respondeu. Sem isto o cabeçalho contaria essas fontes como desfecho vazio.
        $registros = DB::select("
            SELECT l.id AS lote_id, coalesce(x.status, 'sucesso') AS status, count(*) AS n
            {$base} AND l.id IN ({$lista})
            GROUP BY l.id, coalesce(x.status, 'sucesso')", $bind);

        $porLote = [];
        foreach ($registros as $r) {
            $porLote[(int) $r->lote_id][(string) $r->status] = (int) $r->n;
        }

        foreach ($porLote as $lote => $contagem) {
            uksort($contagem, fn ($a, $b) => $this->pesoDesfecho($a) <=> $this->pesoDesfecho($b));
            $porLote[$lote] = $contagem;
        }

        return $porLote;
    }

    /** Ordem de leitura do cabeçalho: o que deu certo primeiro, a falha nossa por último. */
    private function pesoDesfecho(string $status): int
    {
        $posicao = array_search($status, self::ORDEM_DESFECHO, true);

        return $posicao === false ? count(self::ORDEM_DESFECHO) : $posicao;
    }

    private function montarCabecalho(object $r, array $desfechos): object
    {
        $alvos = (int) $r->alvos;
        $cobrado = (float) $r->creditos_cobrados;
        $custo = (float) $r->custo;

        return (object) [
            'id' => (int) $r->id,
            'user_id' => (int) $r->user_id,
            'user_nome' => $r->user_nome,
            'user_email' => $r->user_email,
            'status' => $r->status,
            'origem' => $r->origem,
            'alvos' => $alvos,
            // O alvo só identifica o pedido quando ele tem UM: com dois, o `min()` devolveria o
            // primeiro em ordem alfabética passando por "o alvo do lote", que é mentira.
            'alvo_nome' => $alvos === 1 ? $r->alvo_nome : null,
            'alvo_documento' => $alvos === 1 ? $r->alvo_documento : null,
            'fontes' => (int) $r->fontes,
            'desfechos' => $desfechos,
            'custo' => $custo,
            'cobrado' => $cobrado,
            'margem' => $cobrado - $custo,
            'ultima' => $r->ultima ? \Illuminate\Support\Carbon::parse($r->ultima) : null,
        ];
    }

    /**
     * O dinheiro dos dois lados do mesmo recorte: o que a OficialData PAGOU aos provedores
     * (soma de `_fontes_meta.custo`, linha a linha) e o que o cliente foi COBRADO.
     *
     * 🔴 O cobrado é por LOTE, não por linha: o débito acontece uma vez, no pedido inteiro. Com
     * filtro de fonte aberto o número segue sendo o do lote inteiro — por isso a tela diz
     * "cobrado nos N lote(s)", e não "cobrado nestas linhas".
     */
    public function resumo(array $filtros): object
    {
        [$base, $bind] = $this->montarBase($filtros);

        $agregado = DB::selectOne("
            SELECT
                coalesce(sum((x.meta->>'custo')::numeric), 0) AS custo,
                count(DISTINCT l.id) AS lotes,
                count(DISTINCT r.id) AS alvos
            {$base}", $bind);

        $cobrado = DB::selectOne("
            SELECT coalesce(sum(creditos_cobrados), 0) AS cobrado
            FROM consulta_lotes
            WHERE id IN (SELECT DISTINCT l.id {$base})", $bind);

        $custoTotal = (float) ($agregado->custo ?? 0);
        $cobradoTotal = (float) ($cobrado->cobrado ?? 0);

        return (object) [
            'custo' => $custoTotal,
            'cobrado' => $cobradoTotal,
            'margem' => $cobradoTotal - $custoTotal,
            'lotes' => (int) ($agregado->lotes ?? 0),
            'alvos' => (int) ($agregado->alvos ?? 0),
        ];
    }

    /**
     * Os lotes que já cobraram e ainda não fecharam, com quantos alvos saíram de quantos.
     *
     * É o antídoto do "não consta na trilha": o crédito sai no pedido, a linha nasce no fim de
     * cada alvo. Um lote de 15 alvos leva minutos, e nesse intervalo a tabela de baixo está
     * legitimamente vazia. Aqui o operador vê o pedido existindo, andando e quanto custou.
     *
     * @param  array<string, mixed>  $filtros  user, lote
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function emAndamento(array $filtros, int $limite = 20): \Illuminate\Support\Collection
    {
        $where = ['l.status IN (\'pendente\', \'processando\')'];
        $bind = [];

        if (filled($filtros['user'] ?? null)) {
            $where[] = 'l.user_id = :user';
            $bind['user'] = (int) $filtros['user'];
        }
        if (filled($filtros['lote'] ?? null)) {
            $where[] = 'l.id = :lote';
            $bind['lote'] = (int) $filtros['lote'];
        }

        $filtro = implode(' AND ', $where);

        $registros = DB::select("
            SELECT
                l.id, l.user_id, l.status, l.total_participantes, l.creditos_cobrados,
                l.created_at, l.fontes_selecionadas,
                u.name AS user_nome, u.email AS user_email,
                (SELECT count(*) FROM consulta_resultados r WHERE r.consulta_lote_id = l.id) AS concluidos
            FROM consulta_lotes l
            JOIN users u ON u.id = l.user_id
            WHERE {$filtro}
            ORDER BY l.created_at DESC
            LIMIT {$limite}", $bind);

        return collect($registros)->map(function (object $r) {
            $fontes = json_decode((string) $r->fontes_selecionadas, true);
            $total = max((int) $r->total_participantes, 0);
            $concluidos = (int) $r->concluidos;
            $criado = \Illuminate\Support\Carbon::parse($r->created_at);

            return (object) [
                'id' => (int) $r->id,
                'user_id' => (int) $r->user_id,
                'user_nome' => $r->user_nome,
                'user_email' => $r->user_email,
                'status' => $r->status,
                'total' => $total,
                'concluidos' => $concluidos,
                'percentual' => $total > 0 ? (int) round($concluidos / $total * 100) : 0,
                'fontes' => is_array($fontes) ? count($fontes) : 0,
                'cobrado' => (float) $r->creditos_cobrados,
                'criado_em' => $criado,
                'minutos' => (int) $criado->diffInMinutes(now()),
            ];
        });
    }

    /** Usuários com pelo menos um lote — as opções do filtro, sem varrer a base de users. */
    public function usuariosComConsulta(): \Illuminate\Support\Collection
    {
        return collect(DB::select('
            SELECT u.id, u.name, u.email, count(*) AS lotes
            FROM consulta_lotes l JOIN users u ON u.id = l.user_id
            GROUP BY u.id, u.name, u.email
            ORDER BY count(*) DESC, u.name'));
    }

    /** Fontes que já apareceram em algum resultado — as opções do filtro por fonte. */
    public function fontesComConsulta(): \Illuminate\Support\Collection
    {
        $catalogo = $this->catalogoSql();

        return collect(DB::select("
            SELECT DISTINCT chave FROM consulta_resultados r,
            LATERAL (
                SELECT chave FROM jsonb_array_elements_text(
                    CASE WHEN jsonb_typeof(r.resultado_dados->'consultas_realizadas') = 'array'
                         THEN r.resultado_dados->'consultas_realizadas' ELSE '[]'::jsonb END) AS chave
                WHERE chave IN ({$catalogo})
                UNION
                SELECT jsonb_object_keys(
                    CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_erro') = 'object'
                         THEN r.resultado_dados->'_fontes_erro' ELSE '{}'::jsonb END)
            ) t
            ORDER BY chave"))
            ->pluck('chave')
            ->filter()
            ->mapWithKeys(fn (string $chave) => [$chave => NomeFonte::de($chave)])
            ->sort();
    }

    /**
     * O FROM/WHERE da trilha, compartilhado pela listagem, pela contagem e pelo resumo.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function montarBase(array $filtros): array
    {
        $where = ['1 = 1'];
        $bind = [];

        if (filled($filtros['user'] ?? null)) {
            $where[] = 'l.user_id = :user';
            $bind['user'] = (int) $filtros['user'];
        }
        if (filled($filtros['lote'] ?? null)) {
            $where[] = 'l.id = :lote';
            $bind['lote'] = (int) $filtros['lote'];
        }
        if (filled($filtros['fonte'] ?? null)) {
            $where[] = 'f.chave = :fonte';
            $bind['fonte'] = (string) $filtros['fonte'];
        }
        if (filled($filtros['codigo'] ?? null)) {
            $where[] = 'x.codigo = :codigo';
            $bind['codigo'] = (int) $filtros['codigo'];
        }
        if (filled($filtros['status'] ?? null)) {
            $where[] = 'x.status = :status';
            $bind['status'] = (string) $filtros['status'];
        }
        if (filled($filtros['de'] ?? null)) {
            $where[] = 'r.consultado_em >= :de';
            $bind['de'] = $filtros['de'].' 00:00:00';
        }
        if (filled($filtros['ate'] ?? null)) {
            $where[] = 'r.consultado_em <= :ate';
            $bind['ate'] = $filtros['ate'].' 23:59:59';
        }
        if (filled($filtros['q'] ?? null)) {
            // Documento OU nome do alvo OU e-mail do dono. O documento é comparado só por dígito: o
            // operador cola o CNPJ formatado que o cliente mandou por e-mail, e o banco guarda cru.
            $where[] = '(x.alvo_documento LIKE :qdoc OR x.alvo_nome ILIKE :qnome OR u.email ILIKE :qnome)';
            $bind['qdoc'] = '%'.Documento::normalizar((string) $filtros['q']).'%';
            $bind['qnome'] = '%'.$filtros['q'].'%';
        }

        $filtro = implode(' AND ', $where);
        $catalogo = $this->catalogoSql();

        // A fonte aparece em até três lugares e nenhum deles é completo sozinho:
        // `consultas_realizadas` só lista quem chegou ao fim, `_fontes_erro` só quem falhou, e
        // `_fontes_meta` só existe a partir de 2026-08-30. A UNION dos três é a lista honesta.
        //
        // 🔴 E são SÓ esses três — as chaves de topo cruas de `resultado_dados` ficam de fora: a
        // `CadastroFonte` grava ali os CAMPOS do cadastro (`capital_social`, `email`), e cada
        // campo virava uma "fonte consultada" com 200 derivado.
        //
        // 🔴 `consultas_realizadas` ainda por cima mistura ITEM com FONTE: o cadastro lista
        // `cnaes`, `qsa`, `situacao_cadastral` — partes de uma consulta só. Daí o filtro pelo
        // catálogo NESTE ramo apenas. `_fontes_meta`/`_fontes_erro` guardam a chave que o DTO
        // usou, então valem por si e não passam pelo filtro: fonte tirada do catálogo continua
        // auditável. Medido em prod (30/08): 882 linhas viraram as 306 que de fato existem.
        $base = "
            FROM consulta_resultados r
            JOIN consulta_lotes l ON l.id = r.consulta_lote_id
            JOIN users u ON u.id = l.user_id
            LEFT JOIN participantes p ON p.id = r.participante_id
            LEFT JOIN clientes c ON c.id = r.cliente_id
            CROSS JOIN LATERAL (
                SELECT DISTINCT chave FROM (
                    SELECT chave FROM jsonb_array_elements_text(
                        CASE WHEN jsonb_typeof(r.resultado_dados->'consultas_realizadas') = 'array'
                             THEN r.resultado_dados->'consultas_realizadas' ELSE '[]'::jsonb END) AS chave
                    WHERE chave IN ({$catalogo})
                    UNION
                    SELECT jsonb_object_keys(
                        CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_erro') = 'object'
                             THEN r.resultado_dados->'_fontes_erro' ELSE '{}'::jsonb END)
                    UNION
                    SELECT jsonb_object_keys(
                        CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_meta') = 'object'
                             THEN r.resultado_dados->'_fontes_meta' ELSE '{}'::jsonb END)
                ) t(chave)
                WHERE chave IS NOT NULL AND chave <> ''
            ) f
            CROSS JOIN LATERAL (
                SELECT
                    r.resultado_dados->'_fontes_meta'->f.chave AS meta,
                    r.resultado_dados->'_fontes_erro'->f.chave AS erro,
                    coalesce(p.documento, c.documento) AS alvo_documento,
                    coalesce(p.razao_social, p.nome_fantasia, c.razao_social, c.nome_fantasia) AS alvo_nome,
                    -- Código: o do sucesso vive em `_fontes_meta`, o da falha em `_fontes_erro`.
                    -- Nulo nos dois = resultado anterior ao metadado; a derivação fica em PHP,
                    -- que é onde a linha sabe dizer que o número foi inferido.
                    coalesce(
                        (r.resultado_dados->'_fontes_meta'->f.chave->>'codigo')::int,
                        (r.resultado_dados->'_fontes_erro'->f.chave->>'codigo')::int
                    ) AS codigo,
                    coalesce(
                        r.resultado_dados->'_fontes_meta'->f.chave->>'status',
                        r.resultado_dados->'_fontes_erro'->f.chave->>'status'
                    ) AS status
            ) x
            WHERE {$filtro}";

        return [$base, $bind];
    }

    /**
     * As chaves do catálogo como lista SQL literal.
     *
     * Interpolada, não vinculada: `IN (:chaves)` com 119 valores exigiria 119 binds nomeados por
     * subquery, e a lista não vem de entrada do usuário — é o registry da aplicação. A regex é o
     * cinto de segurança de sempre; chave de fonte é `[a-z0-9_]`.
     */
    private function catalogoSql(): string
    {
        $chaves = collect(array_keys($this->registry->todas()))
            ->filter(fn ($chave) => (bool) preg_match('/^[a-z0-9_]+$/', (string) $chave));

        // Lista vazia (registry sem fontes) tornaria o `IN ()` um erro de sintaxe; `NULL` casa com
        // nada, que é a leitura certa: sem catálogo, `consultas_realizadas` não prova fonte alguma.
        return $chaves->isEmpty() ? 'NULL' : "'".$chaves->implode("','")."'";
    }

    private function montarLinha(object $r): object
    {
        // Histórico anterior ao `_fontes_meta`: a fonte está gravada, o código não. Um resultado
        // persistido só existe porque a origem respondeu, então `200` é a leitura certa — mas a
        // linha DIZ que inferiu, senão o operador citaria à InfoSimples um número que ninguém viu.
        $derivado = $r->codigo === null;
        $status = $r->status ?: ($derivado ? 'sucesso' : null);
        $codigo = $r->codigo !== null ? (int) $r->codigo : ($status === 'sucesso' ? 200 : null);

        return (object) [
            'resultado_id' => (int) $r->resultado_id,
            'lote_id' => (int) $r->lote_id,
            'consultado_em' => $r->consultado_em ? \Illuminate\Support\Carbon::parse($r->consultado_em) : null,
            'user_id' => (int) $r->user_id,
            'user_nome' => $r->user_nome,
            'user_email' => $r->user_email,
            'fonte_chave' => $r->fonte_chave,
            'fonte_nome' => NomeFonte::de($r->fonte_chave),
            'codigo' => $codigo,
            'codigo_derivado' => $derivado,
            'status' => $status,
            'alvo_documento' => $r->alvo_documento,
            'alvo_nome' => $r->alvo_nome,
            'billable' => $r->billable === null ? null : $r->billable === 'true',
            'custo' => $r->custo === null ? null : (float) $r->custo,
            'erro_origem' => $r->erro_origem,
            'tentativas' => $r->tentativas === null ? null : (int) $r->tentativas,
            // A mensagem é da LINHA (o alvo), não da fonte: só faz sentido ao lado da fonte que
            // não entregou bloco. Numa fonte que deu certo seria o erro de outra.
            'error_message' => $status === 'sucesso' ? null : Str::limit((string) $r->error_message, 140),
        ];
    }
}
