<?php

namespace App\Services\Investigacao;

use App\Models\AccountActivityLog;
use App\Models\DossiePedido;
use App\Models\Investigacao;
use App\Models\MatriculaLeitura;
use App\Support\Dinheiro;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use App\Support\Pdf\OrigemComprovante;
use App\Support\Pdf\ResultadoFonte;
use App\Support\TextoOficial;
use App\Support\TrilhaConta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RastroDoCaso
{
    /** A leitura do dossiê já carrega as consultas e provas disponíveis. Os eventos do caso vêm em uma só consulta. */
    public function ler(Investigacao $caso, array $pecas, ?string $vistoEm = null): array
    {
        $raiz = $pecas['raiz'];
        $consultas = array_filter($pecas['blocos'][$raiz['documento']] ?? [],
            fn ($fonte) => DossieCaso::familia($fonte) !== null, ARRAY_FILTER_USE_KEY);
        $linhas = $this->consulta($caso, array_unique(array_column($consultas, 'lote')))->get();
        $autores = $linhas->where('tipo', 'consulta')->keyBy('ref');
        $pessoas = $linhas->where('tipo', 'ficha')->keyBy('ref');
        $pedidos = $linhas->where('tipo', 'pedido')->keyBy('ref');
        $papeis = array_column($pecas['pessoas'], 'papel', 'documento');
        $registros = [];
        $visto = $vistoEm === null ? null : CarbonImmutable::parse($vistoEm);
        $criado = false;
        $pessoasComEvento = [];
        foreach ($linhas->whereIn('tipo', array_keys(TrilhaConta::ACOES_DO_CASO)) as $linha) {
            $dados = json_decode($linha->dados, true, flags: JSON_THROW_ON_ERROR);
            $quem = $linha->ator && empty($dados['automatico']) ? TextoOficial::nomeEntidade($linha->ator, 'PF') : null;
            $titulo = TrilhaConta::ACOES_DO_CASO[$linha->tipo];
            switch ($linha->tipo) {
                case TrilhaConta::CASO_CRIADO:
                    $criado = true;
                    $registros[] = $this->registro('caso_criado', $titulo, null, $quem, $linha->em);
                    break;
                case TrilhaConta::CASO_PESSOA_ENTROU:
                case TrilhaConta::CASO_PESSOA_SAIU:
                    $entrou = $linha->tipo === TrilhaConta::CASO_PESSOA_ENTROU;
                    $id = $dados['pessoa_id'];
                    $pessoasComEvento[$id] = true;
                    $ficha = $dados['ficha'] ?? null;
                    $doc = $ficha['documento'] ?? null;
                    $papel = $this->papel($papeis[$doc] ?? $dados['papel'] ?? null, $raiz['nome']);
                    $nome = TextoOficial::nomeEntidade($ficha['nome'] ?? null, $doc) ?? 'Pessoa';
                    $acao = ! empty($dados['automatico']) && $entrou ? 'Entrou no Caso pela Rede' : $titulo;
                    $rotulo = $ficha === null ? 'Pessoa Removida do Caso' : "$nome $acao";
                    $curto = match (true) {
                        $ficha === null => $rotulo,
                        ! empty($dados['automatico']) && $entrou => 'Entrada pela Rede',
                        default => 'Pessoa '.$acao,
                    };
                    $registros[] = $this->registro($entrou ? 'pessoa_entrou' : 'pessoa_saiu', $rotulo, $papel, $quem, $linha->em)
                        + ['titulo_curto' => $curto, 'detalhe' => $ficha === null ? null : $nome];
                    break;
                case TrilhaConta::CASO_DOSSIE_PEDIDO:
                    $pedidos->forget($dados['pedido_id'] ?? null);
                    $registros[] = $this->registro('dossie', $titulo, null, $quem, $linha->em);
                    break;
                case TrilhaConta::CASO_ANOTACAO_CRIADA:
                    $registros[] = $this->registro('anotacao', $titulo, null, $quem, $linha->em);
                    break;
                case TrilhaConta::CASO_ARQUIVADO:
                case TrilhaConta::CASO_DESARQUIVADO:
                    $registros[] = $this->registro('arquivo', $titulo, null, $quem, $linha->em);
                    break;
                case TrilhaConta::CASO_RESPONSAVEL:
                    $nome = $dados['responsavel'] ?? null;
                    $registros[] = $this->registro('responsavel', $titulo, null, $quem, $linha->em)
                        + ['detalhe' => $nome ? TextoOficial::nomeEntidade($nome, 'PF') : null];
                    break;
                case TrilhaConta::CASO_VALOR_DIVIDA:
                    $centavos = $dados['centavos'] ?? null;
                    $registros[] = $this->registro('valor', $centavos === null ? 'Valor da Dívida Removido' : $titulo,
                        $centavos === null ? null : Dinheiro::brl($centavos / 100), $quem, $linha->em);
                    break;
            }
        }

        foreach ($consultas as $fonte => $item) {
            $estado = ResultadoFonte::de($fonte, $item['bloco']);
            $ator = $autores->get($item['lote'])?->ator;
            $registros[] = $this->registro('consulta', NomeFonte::de($fonte), $raiz['nome'],
                $ator ? TextoOficial::nomeEntidade($ator, 'PF') : null, $item['consultado_em'], $item['resultado'].':'.$fonte,
                ['texto' => $estado->fato, 'estado' => $estado->estado]) + [
                    'detalhe' => $this->resumoConsulta($fonte, $item['bloco'], $estado),
                    'novo' => $visto !== null && CarbonImmutable::parse($item['consultado_em'], 'UTC')->greaterThan($visto),
                    'indicio' => OrigemComprovante::comercial($fonte),
                    'sem_resposta' => in_array($estado->estado, DossieCaso::FALHAS, true),
                ];
        }
        foreach ($pessoas->except(array_keys($pessoasComEvento)) as $pessoa) {
            $ficha = json_decode($pessoa->dados, true, flags: JSON_THROW_ON_ERROR);
            $nome = filled($ficha['nome']) ? TextoOficial::nomeEntidade($ficha['nome'], $ficha['documento'] ?? null) : 'Pessoa';
            $registros[] = $this->registro('pessoa_entrou', "$nome Entrou no Caso",
                $this->papel($papeis[$ficha['documento']] ?? null, $raiz['nome']), null, $pessoa->em)
                + ['titulo_curto' => 'Pessoa Entrou no Caso', 'detalhe' => $nome];
        }
        foreach ($pedidos as $pedido) {
            $registros[] = $this->registro('dossie', 'Dossiê Gerado', null, null, $pedido->em);
        }
        $provasMatriculas = $pecas['matriculas']->pluck('anexo', 'resultado');
        foreach ($linhas->where('tipo', 'matricula_lida') as $matricula) {
            $numero = json_decode($matricula->dados, true, flags: JSON_THROW_ON_ERROR)['numero'] ?? null;
            $registros[] = $this->registro('matricula_lida', 'Matrícula Lida por IA', $numero ? 'Matrícula '.$numero : null,
                null, $matricula->em, $provasMatriculas->get($matricula->ref));
        }
        if (! $criado) {
            $registros[] = $this->registro('caso_criado', 'Caso Criado', null, null, $caso->getRawOriginal('created_at'));
        }

        return collect($registros)->filter(fn ($r) => $r['quando'] !== null)->sortByDesc('quando')->values()
            ->map(fn ($r) => array_replace($r, ['quando' => HoraBr::de($r['quando'], 'd/m/Y H:i')]))->all();
    }

    private function resumoConsulta(string $fonte, array $bloco, ResultadoFonte $resultado): string
    {
        $partes = [$resultado->fato];
        if (DossieCaso::familia($fonte) === 'processos' && in_array($resultado->estado, ['Consta', 'Encontrado'], true)) {
            $itens = ResultadoFonte::itens($fonte, $bloco);
            $execucoes = count(array_filter($itens, fn ($p) => preg_match('/execu|cumprimento/iu', (string) ($p['classe'] ?? '')) === 1));
            if ($execucoes) {
                $partes[] = DossieCaso::quantos($execucoes, 'Execução', 'Execuções');
            }
        }

        return TextoOficial::nomeProprio(mb_strtoupper(implode(', ', $partes))) ?? $resultado->fato;
    }

    private function consulta(Investigacao $caso, array $lotes): Builder
    {
        $comAutor = fn (Builder $q) => $q
            ->leftJoin('account_members as membro', fn ($j) => $j->on('membro.account_id', '=', 'a.account_id')->on('membro.user_id', '=', 'a.actor_user_id'))
            ->leftJoin('users as ator', 'ator.id', '=', 'membro.user_id');
        $nome = "nullif(trim(concat_ws(' ', ator.name, ator.sobrenome)), '')";
        $logs = $comAutor(DB::table('account_activity_logs as a')
            ->join('accounts as conta', 'conta.id', '=', 'a.account_id'))
            ->leftJoin('pessoas as ficha', fn ($j) => $j->on('ficha.user_id', '=', 'conta.owner_user_id')
                ->whereRaw("ficha.id = case when (a.detalhes->>'pessoa_id') ~ '^[0-9]{1,18}$'
                    then (a.detalhes->>'pessoa_id')::bigint end"))
            ->leftJoin('account_members as escolhido', fn ($j) => $j->on('escolhido.account_id', '=', 'a.account_id')
                ->whereRaw("escolhido.user_id = case when (a.detalhes->>'responsavel_id') ~ '^[0-9]{1,18}$'
                    then (a.detalhes->>'responsavel_id')::bigint end"))
            ->leftJoin('users as responsavel', 'responsavel.id', '=', 'escolhido.user_id')
            ->where('conta.owner_user_id', $caso->user_id)->where('a.subject_type', Investigacao::class)
            ->where('a.subject_id', $caso->id)->whereIn('a.acao', array_keys(TrilhaConta::ACOES_DO_CASO))
            ->selectRaw("a.acao as tipo, a.id as ref, a.created_at as em, $nome as ator,
                coalesce(a.detalhes, '{}'::jsonb) || jsonb_build_object('ficha', case when ficha.id is not null
                    then jsonb_build_object('nome', ficha.nome, 'documento', ficha.documento) end,
                    'responsavel', nullif(trim(concat_ws(' ', responsavel.name, responsavel.sobrenome)), '')) as dados");
        $autores = $comAutor(AccountActivityLog::autoriaDasConsultas())
            ->where('origem.user_id', $caso->user_id)->whereIn('a.subject_id', $lotes)
            ->selectRaw("'consulta' as tipo, a.subject_id as ref, a.created_at as em, $nome as ator, null::jsonb as dados");
        $fichas = DB::table('investigacao_pessoa as ip')->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
            ->where(['ip.user_id' => $caso->user_id, 'p.user_id' => $caso->user_id, 'ip.investigacao_id' => $caso->id])
            // Só este vínculo usa o relógio local do banco. Os demais eventos já são gravados em UTC.
            ->selectRaw("'ficha' as tipo, p.id as ref, ((ip.created_at at time zone current_setting('TimeZone')) at time zone 'UTC') as em, null as ator, jsonb_build_object('nome', p.nome, 'documento', p.documento) as dados");
        $pedidos = DB::table('dossie_pedidos')->where(['user_id' => $caso->user_id,
            'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_PRONTO])->whereNotNull('concluido_em')
            ->selectRaw("'pedido' as tipo, id as ref, concluido_em as em, null as ator, null::jsonb as dados");

        $matriculas = DB::table('matricula_leituras as m')
            ->join('accounts as ca', 'ca.id', '=', 'm.account_id')
            ->where('ca.owner_user_id', $caso->user_id)->where('m.status', MatriculaLeitura::STATUS_CONCLUIDA)
            ->whereRaw("m.leitura->>'lida_em' is not null")
            ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('pessoa_origens as o')
                ->where(['o.user_id' => $caso->user_id, 'o.investigacao_id' => $caso->id, 'o.tipo' => 'resultado'])
                ->whereRaw('o.referencia = m.consulta_resultado_id::text'))
            ->selectRaw("'matricula_lida' as tipo, m.consulta_resultado_id as ref,
                ((m.leitura->>'lida_em')::timestamptz at time zone 'UTC') as em, null as ator,
                jsonb_build_object('numero', m.leitura #>> '{imovel,matricula}') as dados");

        return $logs->unionAll($autores)->unionAll($fichas)->unionAll($pedidos)->unionAll($matriculas)->orderBy('em')->orderBy('ref');
    }

    private function papel(?string $papel, ?string $raiz): ?string
    {
        if (in_array($papel, [null, 'No Caso', 'Incluída Manualmente', 'Descoberta', 'Alvo'], true)) {
            return null;
        }

        return $papel === 'Cônjuge' && $raiz ? $papel.' de '.$raiz : $papel;
    }

    private function registro(string $tipo, string $titulo, ?string $meta, ?string $quem, ?string $quando,
        ?string $prova = null, ?array $selo = null): array
    {
        return compact('tipo', 'titulo', 'meta', 'quem', 'quando', 'prova', 'selo');
    }
}
