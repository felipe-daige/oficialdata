<?php

namespace App\Services\Marketing;

use App\Models\ContatoMarketing;
use App\Models\User;
use App\Services\Cadastro\CadastroOpcoesService;
use App\Support\HoraBr;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A lista de quem chegou agora, do jeito que marketing precisa ver.
 *
 * 🔴 Esta classe é a FRONTEIRA de dados do perfil marketing. O painel enxerga contato e o que a
 * pessoa respondeu no cadastro — e nada de saldo, consumo, CPF/CNPJ ou o que ela consultou.
 * A restrição vive aqui, na projeção, e não na Blade: view que esconde coluna continua carregando
 * o dado, e a primeira tela nova copiada dessa esquece de esconder. Vale igual para a exportação:
 * o CSV sai desta mesma projeção, não de um `select *`.
 *
 * Quem trabalha na OficialData (admin ou marketing) não é cliente e não aparece na lista.
 * Conta anonimizada também não: pedido de exclusão atendido não volta como lead.
 *
 * 🔴 **O dia é o de São Paulo.** Laravel e Postgres rodam em UTC, e "cadastros hoje" contado em
 * UTC começa às 21h do dia anterior para quem lê a tela — o número da manhã já vinha com os
 * cadastros da noite passada dentro. Toda janela desta classe nasce em {@see HoraBr::FUSO} e é
 * convertida para UTC na comparação.
 */
class MarketingClientesService
{
    public function __construct(private readonly CadastroOpcoesService $opcoes) {}

    /** Colunas que o perfil marketing pode ler. Acrescentar aqui é decisão de privacidade. */
    private const COLUNAS = [
        'id', 'name', 'sobrenome', 'email', 'telefone', 'empresa', 'cargo',
        'persona', 'persona_outro', 'objetivo_inicial', 'desafio_principal', 'desafio_secundario',
        'volume_consultas_mes', 'faturamento_anual',
        // `origem_utm` fica de fora: a tela não o exibe e o referrer pode carregar querystring
        // com dado da pessoa (menor privilégio).
        'origem_cadastro', 'oab_numero', 'oab_uf',
        'marketing_opt_in', 'marketing_opt_in_at', 'email_verified_at', 'created_at',
        'trial_used', 'trial_started_at', 'trial_expires_at', 'trial_source',
    ];

    /**
     * As filas de trabalho. A ordem é a da tela e é a ordem de urgência: o que está vencido vem
     * antes do que vence hoje, que vem antes de quem ninguém tocou.
     */
    private const SITUACOES = [
        'todos' => 'Todos',
        'atrasado' => 'Retorno atrasado',
        'retorno_hoje' => 'Retorno hoje',
        'sem_contato' => 'Nunca contatados',
        'aguardando' => 'Aguardando resposta',
        'respondeu' => 'Responderam',
        'agendado' => 'Reunião agendada',
        'convertido' => 'Viraram clientes',
        'descartado' => 'Descartados',
    ];

    /** Resultado que tira o lead da fila: não se cobra retorno de quem fechou ou dispensou. */
    private const ENCERRADOS = "('convertido', 'descartado')";

    private const ORDENAVEIS = ['created_at', 'ultimo_contato_em', 'proximo_retorno_em'];

    /** @return array<string,string> */
    public function situacoes(): array
    {
        return self::SITUACOES;
    }

    /** @return array<string,string> */
    public function origens(): array
    {
        return (array) config('marketing.origens', []);
    }

    /**
     * Perfis que aparecem no filtro: os do catálogo do cadastro mais o que já existe na base.
     * Persona removida do formulário continua filtrável enquanto houver cadastro com ela — o
     * filtro é sobre o que foi respondido, não sobre o que o formulário oferece hoje.
     *
     * @return array<string,string>
     */
    public function personasDisponiveis(): array
    {
        $catalogo = collect($this->opcoes->personas())->pluck('label', 'slug')->all();

        $naBase = $this->somenteClientes(DB::table('users'))
            ->whereNotNull('persona')
            ->distinct()
            ->pluck('persona')
            ->all();

        $lista = [];
        foreach ($naBase as $slug) {
            $lista[$slug] = $catalogo[$slug] ?? $slug;
        }

        asort($lista);

        return $lista;
    }

    /**
     * @param  array{q?:string,situacao?:string,dias?:int|string,ordenar?:string,persona?:string}  $filtros
     */
    public function lista(array $filtros, int $perPage = 20, int $page = 1): LengthAwarePaginator
    {
        $q = $this->comFiltros($filtros);

        $this->aplicarSituacao($q, (string) ($filtros['situacao'] ?? 'todos'));

        $ordenar = in_array($filtros['ordenar'] ?? '', self::ORDENAVEIS, true)
            ? $filtros['ordenar']
            : 'created_at';

        // NULLS LAST no ordenamento por contato: quem nunca foi contatado não é o "mais recente".
        // O retorno é o contrário — sobe o que vence primeiro, e quem não tem retorno marcado
        // fica no fim.
        $q->orderByRaw(match ($ordenar) {
            'ultimo_contato_em' => 'ultimo_contato_em desc nulls last',
            'proximo_retorno_em' => 'proximo_retorno_em asc nulls last',
            default => 'users.created_at desc',
        });

        $total = (clone $q)->getCountForPagination();
        $itens = $q->forPage($page, $perPage)->get();

        return new LengthAwarePaginator($itens, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    /**
     * Quantas pessoas caem em cada fila, com os MESMOS filtros de busca/janela/perfil da tela.
     *
     * Uma consulta só, com `count(*) filter`: nove `count()` separados fariam nove varreduras
     * para desenhar uma faixa de chips que a pessoa lê de uma vez. A situação escolhida não entra
     * — o chip precisa dizer quantos existem do OUTRO lado, senão só o chip ativo tem número.
     *
     * @param  array{q?:string,situacao?:string,dias?:int|string,persona?:string}  $filtros
     * @return array<string,int>
     */
    public function contagens(array $filtros): array
    {
        $sub = $this->comFiltros($filtros);

        $encerrados = self::ENCERRADOS;
        $hojeInicio = $this->inicioDoDia();
        $hojeFim = $this->fimDoDia();

        $linha = DB::query()->fromSub($sub, 'l')->selectRaw(
            "count(*) as todos,
             count(*) filter (where qtd_contatos = 0) as sem_contato,
             count(*) filter (where ultimo_contato_resultado in ('pendente', 'sem_resposta')) as aguardando,
             count(*) filter (where ultimo_contato_resultado = 'respondeu') as respondeu,
             count(*) filter (where ultimo_contato_resultado = 'agendado') as agendado,
             count(*) filter (where ultimo_contato_resultado = 'convertido') as convertido,
             count(*) filter (where ultimo_contato_resultado = 'descartado') as descartado,
             count(*) filter (where proximo_retorno_em < ? and coalesce(ultimo_contato_resultado, '') not in $encerrados) as atrasado,
             count(*) filter (where proximo_retorno_em between ? and ? and coalesce(ultimo_contato_resultado, '') not in $encerrados) as retorno_hoje",
            [$hojeInicio, $hojeInicio, $hojeFim]
        )->first();

        return array_map('intval', (array) $linha);
    }

    /** Ficha de um cliente. Devolve `null` para quem marketing não pode abrir. */
    public function cliente(int $id): ?object
    {
        return $this->base()->where('users.id', $id)->first();
    }

    /** @return \Illuminate\Support\Collection<int,ContatoMarketing> */
    public function historico(int $id)
    {
        return ContatoMarketing::with('autor:id,name,sobrenome')
            ->doCliente($id)
            ->orderByDesc('contatado_em')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Números do topo do painel. Todos contam PESSOA, nunca dinheiro.
     *
     * Os três primeiros são chegada (quem entrou); os três últimos são trabalho (o que está
     * aberto). Cadastro é o que o marketing não controla; fila é o que ele controla.
     *
     * @return array<string,int>
     */
    public function kpis(): array
    {
        $chegada = DB::query()->fromSub($this->base(), 'l')->selectRaw(
            'count(*) filter (where created_at >= ?) as hoje,
             count(*) filter (where created_at >= ?) as semana,
             count(*) filter (where created_at >= ?) as mes',
            [$this->inicioDoDia(), $this->inicioDoDia(6), $this->inicioDoDia(29)]
        )->first();

        $fila = $this->contagens(['dias' => 0]);
        $semContato30 = $this->contagens(['dias' => 30])['sem_contato'];

        return [
            'hoje' => (int) $chegada->hoje,
            'semana' => (int) $chegada->semana,
            'mes' => (int) $chegada->mes,
            'sem_contato' => $semContato30,
            'retorno_hoje' => $fila['retorno_hoje'],
            'atrasado' => $fila['atrasado'],
            'aguardando' => $fila['aguardando'],
        ];
    }

    /**
     * O funil de quem chegou na janela. Cada etapa é ACUMULADA (quem converteu também respondeu),
     * e a proporção é sempre contra o total de cadastros — comparar com a etapa anterior esconde
     * queda em cascata: 90% de 90% de 90% parece saudável e é 27% de perda no fim.
     *
     * A etapa não olha o ÚLTIMO resultado, e sim se aquele desfecho já aconteceu alguma vez: um
     * lead que agendou reunião e depois entrou em "aguardando" continua tendo agendado.
     *
     * @return array<string,int>
     */
    public function funil(int $dias): array
    {
        $q = $this->janela($this->somenteClientes(DB::table('users')), $dias);

        $existe = fn (string $condicao) => "exists (select 1 from contatos_marketing cm where cm.user_id = users.id $condicao)";

        $linha = $q->selectRaw(
            'count(*) as cadastros,
             count(*) filter (where '.$existe('').') as contatados,
             count(*) filter (where '.$existe("and cm.resultado in ('respondeu', 'agendado', 'convertido')").') as responderam,
             count(*) filter (where '.$existe("and cm.resultado in ('agendado', 'convertido')").') as agendaram,
             count(*) filter (where '.$existe("and cm.resultado = 'convertido'").') as converteram,
             count(*) filter (where '.$existe("and cm.resultado = 'descartado'").') as descartaram'
        )->first();

        return array_map('intval', (array) $linha);
    }

    /**
     * Horas médias entre o cadastro e o PRIMEIRO contato, na janela. `null` quando ninguém da
     * janela foi contatado ainda — média de zero conversa é zero, e zero aqui leria como
     * "atendemos na hora".
     */
    public function horasAtePrimeiroContato(int $dias): ?float
    {
        $valor = $this->janela($this->somenteClientes(DB::table('users')), $dias)
            ->selectRaw(
                'avg(extract(epoch from (
                    (select min(cm.contatado_em) from contatos_marketing cm where cm.user_id = users.id) - users.created_at
                 )) / 3600) as horas'
            )->value('horas');

        return $valor === null ? null : round((float) $valor, 1);
    }

    /**
     * Cadastros e contatos por dia, no fuso de leitura. Serve o gráfico de barras da aba Funil.
     *
     * @return array<int, array{dia:string, cadastros:int, contatos:int}>
     */
    public function serieDiaria(int $dias): array
    {
        $desde = $this->inicioDoDia(max($dias, 1) - 1);
        $fuso = HoraBr::FUSO;

        $cadastros = $this->somenteClientes(DB::table('users'))
            ->where('users.created_at', '>=', $desde)
            ->selectRaw("(users.created_at at time zone 'UTC' at time zone ?)::date as dia, count(*) as total", [$fuso])
            ->groupBy('dia')
            ->pluck('total', 'dia')
            ->all();

        $contatos = DB::table('contatos_marketing')
            ->where('contatado_em', '>=', $desde)
            ->selectRaw("(contatado_em at time zone 'UTC' at time zone ?)::date as dia, count(*) as total", [$fuso])
            ->groupBy('dia')
            ->pluck('total', 'dia')
            ->all();

        $serie = [];
        $cursor = Carbon::now(HoraBr::FUSO)->subDays(max($dias, 1) - 1)->startOfDay();

        for ($i = 0; $i < max($dias, 1); $i++) {
            $chave = $cursor->format('Y-m-d');
            $serie[] = [
                'dia' => $chave,
                'cadastros' => (int) ($cadastros[$chave] ?? 0),
                'contatos' => (int) ($contatos[$chave] ?? 0),
            ];
            $cursor = $cursor->addDay();
        }

        return $serie;
    }

    /**
     * Quebra do funil por uma coluna do cadastro (`persona` ou `trial_source`).
     *
     * @return array<int, array{chave:?string, rotulo:string, cadastros:int, contatados:int, converteram:int}>
     */
    public function quebraPor(string $coluna, int $dias): array
    {
        $coluna = in_array($coluna, ['persona', 'trial_source'], true) ? $coluna : 'persona';

        $existe = fn (string $condicao = '') => "exists (select 1 from contatos_marketing cm where cm.user_id = users.id $condicao)";

        $linhas = $this->janela($this->somenteClientes(DB::table('users')), $dias)
            ->selectRaw(
                "users.$coluna as chave,
                 count(*) as cadastros,
                 count(*) filter (where ".$existe().') as contatados,
                 count(*) filter (where '.$existe("and cm.resultado = 'convertido'").') as converteram'
            )
            ->groupBy('chave')
            ->orderByDesc('cadastros')
            ->get();

        $origens = $this->origens();

        return $linhas->map(fn ($l) => [
            'chave' => $l->chave,
            'rotulo' => $coluna === 'persona'
                ? $this->rotuloPersona($l->chave)
                : ($origens[$l->chave] ?? ($l->chave ?: 'Sem registro de origem')),
            'cadastros' => (int) $l->cadastros,
            'contatados' => (int) $l->contatados,
            'converteram' => (int) $l->converteram,
        ])->all();
    }

    /**
     * O que cada pessoa da equipe registrou na janela. Contagem de TRABALHO (quantas conversas),
     * não de mérito: um lead falado três vezes conta três registros e uma pessoa alcançada.
     *
     * @return array<int, array{autor:string, registros:int, pessoas:int, agendados:int, convertidos:int}>
     */
    public function equipe(int $dias): array
    {
        $q = DB::table('contatos_marketing as cm')
            ->leftJoin('users as a', 'a.id', '=', 'cm.autor_id')
            ->selectRaw(
                "coalesce(nullif(trim(coalesce(a.name, '') || ' ' || coalesce(a.sobrenome, '')), ''), 'Removido') as autor,
                 count(*) as registros,
                 count(distinct cm.user_id) as pessoas,
                 count(*) filter (where cm.resultado = 'agendado') as agendados,
                 count(*) filter (where cm.resultado = 'convertido') as convertidos"
            )
            ->groupBy('autor')
            ->orderByDesc('registros');

        if ($dias > 0) {
            $q->where('cm.contatado_em', '>=', $this->inicioDoDia($dias - 1));
        }

        return $q->get()->map(fn ($l) => [
            'autor' => (string) $l->autor,
            'registros' => (int) $l->registros,
            'pessoas' => (int) $l->pessoas,
            'agendados' => (int) $l->agendados,
            'convertidos' => (int) $l->convertidos,
        ])->all();
    }

    /**
     * As linhas da exportação, na mesma projeção e com os mesmos filtros da tela.
     *
     * Gerador e `chunk`: a exportação é a única leitura sem paginação do painel, e carregar a
     * base inteira em memória para escrever um CSV é o tipo de coisa que só quebra quando a
     * operação cresce.
     *
     * @param  array{q?:string,situacao?:string,dias?:int|string,persona?:string,ordenar?:string}  $filtros
     * @return \Generator<int, array<int, string>>
     */
    public function linhasCsv(array $filtros): \Generator
    {
        yield [
            'id', 'nome', 'sobrenome', 'email', 'telefone', 'empresa', 'cargo',
            'perfil_declarado', 'objetivo', 'consultas_mes', 'faturamento_anual', 'como_conheceu',
            'aceitou_marketing', 'email_confirmado', 'cadastrado_em',
            'contatos', 'ultimo_contato_em', 'ultimo_resultado', 'proximo_retorno_em',
        ];

        $q = $this->comFiltros($filtros);
        $this->aplicarSituacao($q, (string) ($filtros['situacao'] ?? 'todos'));
        $q->orderBy('users.created_at', 'desc');

        $resultados = ContatoMarketing::RESULTADOS;

        foreach ($q->cursor() as $c) {
            yield [
                (string) $c->id,
                (string) $c->name,
                (string) $c->sobrenome,
                (string) $c->email,
                $c->telefone ? \App\Support\TelefoneBr::formatar($c->telefone) : '',
                (string) $c->empresa,
                (string) $c->cargo,
                $this->rotuloPersona($c->persona),
                (string) ($this->rotuloObjetivo($c->persona, $c->objetivo_inicial) ?? ''),
                (string) ($this->opcoes->volumes()[$c->volume_consultas_mes] ?? $c->volume_consultas_mes),
                (string) ($this->opcoes->faturamentos()[$c->faturamento_anual] ?? $c->faturamento_anual),
                (string) (config('cadastro.origens.'.$c->origem_cadastro) ?? $c->origem_cadastro),
                $c->marketing_opt_in ? 'sim' : 'não',
                $c->email_verified_at ? 'sim' : 'não',
                (string) HoraBr::de($c->created_at),
                (string) $c->qtd_contatos,
                (string) (HoraBr::de($c->ultimo_contato_em) ?? ''),
                (string) ($resultados[$c->ultimo_contato_resultado] ?? ''),
                (string) (HoraBr::de($c->proximo_retorno_em) ?? ''),
            ];
        }
    }

    /**
     * O que a pessoa respondeu no cadastro, em português.
     *
     * Slug cru na tela ("ate-360k", "documentos_espalhados") é o tipo de coisa que ninguém via
     * enquanto o painel era só do operador — quem abre agora precisa ler a frase, não a chave.
     * Cai no valor cru quando o slug não existe mais na lista (persona trocada, opção removida):
     * o dado antigo continua sendo verdade sobre aquele cadastro.
     *
     * @return array<string,string>
     */
    public function perfilDeclarado(object $cliente): array
    {
        $personas = collect($this->opcoes->personas())->pluck('label', 'slug')->all();
        $objetivos = $this->opcoes->objetivos((string) $cliente->persona);

        $campos = [
            'Perfil' => $personas[$cliente->persona] ?? ($cliente->persona ?: null),
            'Quer fazer primeiro' => $objetivos[$cliente->objetivo_inicial]['label'] ?? ($cliente->objetivo_inicial ?: null),
            'Consultas por mês' => $this->opcoes->volumes()[$cliente->volume_consultas_mes] ?? ($cliente->volume_consultas_mes ?: null),
            'Faturamento anual' => $this->opcoes->faturamentos()[$cliente->faturamento_anual] ?? ($cliente->faturamento_anual ?: null),
            'Como conheceu' => config('cadastro.origens.'.$cliente->origem_cadastro) ?? ($cliente->origem_cadastro ?: null),
            'OAB' => $cliente->oab_numero ? $cliente->oab_numero.'/'.$cliente->oab_uf : null,
            'Desafio principal' => $cliente->desafio_principal
                ? config('cadastro.desafios.'.$cliente->desafio_principal, $cliente->desafio_principal)
                : null,
            'Desafio secundário' => $cliente->desafio_secundario
                ? config('cadastro.desafios.'.$cliente->desafio_secundario, $cliente->desafio_secundario)
                : null,
        ];

        if ($cliente->persona === 'outro' && $cliente->persona_outro) {
            $campos['Perfil'] = 'Outra área — '.$cliente->persona_outro;
        }

        return array_filter($campos, fn ($v) => $v !== null && $v !== '');
    }

    /** Rótulo curto do perfil declarado, para a coluna da listagem. */
    public function rotuloPersona(?string $persona): string
    {
        if ($persona === null || $persona === '') {
            return '—';
        }

        $personas = collect($this->opcoes->personas())->pluck('label', 'slug')->all();

        return $personas[$persona] ?? $persona;
    }

    /** Rótulo do objetivo declarado. Depende da persona: o mesmo slug existe em mais de uma. */
    public function rotuloObjetivo(?string $persona, ?string $objetivo): ?string
    {
        if ($objetivo === null || $objetivo === '') {
            return null;
        }

        return $this->opcoes->objetivos((string) $persona)[$objetivo]['label'] ?? $objetivo;
    }

    /** Rótulo da origem do cadastro. */
    public function rotuloOrigem(?string $origem): string
    {
        return $this->origens()[$origem] ?? ($origem ?: 'Sem registro');
    }

    /**
     * Projeção fechada: só as colunas de COLUNAS mais o resumo do último contato.
     */
    private function base(): \Illuminate\Database\Query\Builder
    {
        $colunas = implode(', ', array_map(fn ($c) => 'users.'.$c, self::COLUNAS));

        // O "último contato" é sempre a mesma linha (o topo da ordenação por data); cada campo
        // dela vem no seu próprio subselect porque a projeção precisa ser plana para virar
        // `fromSub` das contagens.
        $ultimo = fn (string $campo) => "(select cm.$campo from contatos_marketing cm
                    where cm.user_id = users.id order by cm.contatado_em desc, cm.id desc limit 1)";

        $q = DB::table('users')
            ->selectRaw(
                $colunas.',
                 '.$ultimo('contatado_em').' as ultimo_contato_em,
                 '.$ultimo('resultado').' as ultimo_contato_resultado,
                 '.$ultimo('canal').' as ultimo_contato_canal,
                 '.$ultimo('proximo_contato_em').' as proximo_retorno_em,
                 (select trim(coalesce(a.name, \'\') || \' \' || coalesce(a.sobrenome, \'\')) from contatos_marketing cm
                    join users a on a.id = cm.autor_id
                    where cm.user_id = users.id order by cm.contatado_em desc, cm.id desc limit 1) as ultimo_contato_autor,
                 (select min(cm.contatado_em) from contatos_marketing cm where cm.user_id = users.id) as primeiro_contato_em,
                 (select count(*) from contatos_marketing cm where cm.user_id = users.id) as qtd_contatos,
                 (select am.papel from account_members am where am.user_id = users.id limit 1) as conta_papel'
            );

        return $this->somenteClientes($q);
    }

    /**
     * Quem é CLIENTE para o marketing: não é operador, não é funcionário e não pediu exclusão.
     *
     * 🔴 Vive num método só porque os agregados da aba Funil não passam pela projeção da lista —
     * repetir os três predicados em cada consulta é como um funil acaba contando o e-mail da
     * própria equipe como lead.
     */
    private function somenteClientes(\Illuminate\Database\Query\Builder $q): \Illuminate\Database\Query\Builder
    {
        return $q->where('users.is_admin', false)
            ->where('users.perfil', User::PERFIL_CLIENTE)
            ->whereNull('users.anonimizado_em');
    }

    /**
     * Busca + janela de cadastro + perfil. Tudo menos a situação, que é aplicada por fora para
     * as contagens dos chips poderem medir as outras filas com o mesmo recorte.
     *
     * @param  array{q?:string,dias?:int|string,persona?:string}  $filtros
     */
    private function comFiltros(array $filtros): \Illuminate\Database\Query\Builder
    {
        $q = $this->base();

        $busca = trim((string) ($filtros['q'] ?? ''));
        if ($busca !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca).'%';
            $q->where(function ($w) use ($like) {
                $w->where('users.name', 'ilike', $like)
                    ->orWhere('users.sobrenome', 'ilike', $like)
                    ->orWhere('users.email', 'ilike', $like)
                    ->orWhere('users.empresa', 'ilike', $like)
                    ->orWhere('users.telefone', 'ilike', $like);
            });
        }

        // Janela de cadastro. `0` = sem janela; a tela abre em 30 dias porque "cliente novo" com
        // dois meses não é mais novo — é cliente que ninguém atendeu.
        $this->janela($q, (int) ($filtros['dias'] ?? 30));

        $persona = trim((string) ($filtros['persona'] ?? ''));
        if ($persona !== '') {
            $q->where('users.persona', $persona);
        }

        return $q;
    }

    /** Recorte de cadastro em dias corridos, contando o dia de hoje. `0` = sem recorte. */
    private function janela(\Illuminate\Database\Query\Builder $q, int $dias): \Illuminate\Database\Query\Builder
    {
        if ($dias > 0) {
            $q->where('users.created_at', '>=', $this->inicioDoDia($dias - 1));
        }

        return $q;
    }

    /** Meia-noite de São Paulo, `$diasAtras` dias atrás, já em UTC para comparar com a coluna. */
    private function inicioDoDia(int $diasAtras = 0): Carbon
    {
        return Carbon::now(HoraBr::FUSO)->subDays($diasAtras)->startOfDay()->utc();
    }

    /** Fim do dia de hoje em São Paulo, em UTC. */
    private function fimDoDia(): Carbon
    {
        return Carbon::now(HoraBr::FUSO)->endOfDay()->utc();
    }

    private function aplicarSituacao(\Illuminate\Database\Query\Builder $q, string $situacao): \Illuminate\Database\Query\Builder
    {
        $ultimoResultado = '(select cm.resultado from contatos_marketing cm
            where cm.user_id = users.id order by cm.contatado_em desc, cm.id desc limit 1)';
        $proximoRetorno = '(select cm.proximo_contato_em from contatos_marketing cm
            where cm.user_id = users.id order by cm.contatado_em desc, cm.id desc limit 1)';
        $encerrados = self::ENCERRADOS;
        $aberto = "coalesce($ultimoResultado, '') not in $encerrados";

        return match ($situacao) {
            'sem_contato' => $q->whereRaw('not exists (select 1 from contatos_marketing cm where cm.user_id = users.id)'),
            'aguardando' => $q->whereRaw("$ultimoResultado in ('pendente', 'sem_resposta')"),
            'respondeu' => $q->whereRaw("$ultimoResultado = 'respondeu'"),
            'agendado' => $q->whereRaw("$ultimoResultado = 'agendado'"),
            'convertido' => $q->whereRaw("$ultimoResultado = 'convertido'"),
            'descartado' => $q->whereRaw("$ultimoResultado = 'descartado'"),
            'atrasado' => $q->whereRaw("$proximoRetorno < ? and $aberto", [$this->inicioDoDia()]),
            'retorno_hoje' => $q->whereRaw("$proximoRetorno between ? and ? and $aberto", [$this->inicioDoDia(), $this->fimDoDia()]),
            default => $q,
        };
    }
}
