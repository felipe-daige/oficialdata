<?php

namespace App\Services\Investigacao;

use App\Models\AccountActivityLog;
use App\Models\DossiePedido;
use App\Models\Investigacao;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use App\Support\Pdf\ResultadoFonte;
use App\Support\TextoOficial;
use App\Support\TrilhaConta;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RastroDoCaso
{
    /** A leitura do dossiê já carrega os resultados e matrículas. Só a trilha e os demais fatos precisam de SQL. */
    public function ler(Investigacao $caso, array $pecas): array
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
        $criado = false;
        $pessoasComEvento = [];
        foreach ($linhas->whereIn('tipo', array_keys(TrilhaConta::ACOES_DO_CASO)) as $linha) {
            $dados = json_decode($linha->dados, true, flags: JSON_THROW_ON_ERROR);
            $pessoa = $pessoas->get($dados['pessoa_id'] ?? null);
            $quem = $linha->ator ? TextoOficial::nomeEntidade($linha->ator, 'PF') : null;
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
                    $ficha = $pessoa ? json_decode($pessoa->dados, true, flags: JSON_THROW_ON_ERROR) : $dados;
                    $doc = $ficha['documento'] ?? null;
                    $papel = $this->papel($papeis[$doc] ?? null, $raiz['nome']);
                    $nome = filled($ficha['nome'] ?? null) ? TextoOficial::nomeEntidade($ficha['nome'], $ficha['documento'] ?? null) : 'Pessoa';
                    $registros[] = $this->registro($entrou ? 'pessoa_entrou' : 'pessoa_saiu', "$nome $titulo", $papel, $quem, $linha->em);
                    break;
                case TrilhaConta::CASO_DOSSIE_PEDIDO:
                    $pedidos->forget($dados['pedido_id'] ?? null);
                    $registros[] = $this->registro('dossie', $titulo, null, $quem, $linha->em);
                    break;
                case TrilhaConta::CASO_ANOTACAO_CRIADA:
                    $registros[] = $this->registro('anotacao', $titulo, null, $quem, $linha->em);
                    break;
            }
        }

        foreach ($consultas as $fonte => $item) {
            $estado = ResultadoFonte::de($fonte, $item['bloco']);
            $ator = $autores->get($item['lote'])?->ator;
            $registros[] = $this->registro('consulta', NomeFonte::de($fonte), $raiz['nome'],
                $ator ? TextoOficial::nomeEntidade($ator, 'PF') : null, $item['consultado_em'], $item['resultado'].':'.$fonte,
                ['texto' => $estado->fato, 'estado' => $estado->estado]);
        }
        foreach ($pessoas->except(array_keys($pessoasComEvento)) as $pessoa) {
            $ficha = json_decode($pessoa->dados, true, flags: JSON_THROW_ON_ERROR);
            $nome = filled($ficha['nome']) ? TextoOficial::nomeEntidade($ficha['nome'], $ficha['documento'] ?? null) : 'Pessoa';
            $registros[] = $this->registro('pessoa_entrou', "$nome Entrou no Caso",
                $this->papel($papeis[$ficha['documento']] ?? null, $raiz['nome']), null, $pessoa->em);
        }
        foreach ($pedidos as $pedido) {
            $registros[] = $this->registro('dossie', 'Dossiê Gerado', null, null, $pedido->em);
        }
        foreach ($pecas['matriculas'] as $matricula) {
            $numero = $matricula['leitura']['imovel']['matricula'] ?? null;
            $registros[] = $this->registro('matricula_lida', 'Matrícula Lida por IA', $numero ? 'Matrícula '.$numero : null,
                null, $matricula['lida_em'], $matricula['anexo']);
        }
        if (! $criado) {
            $registros[] = $this->registro('caso_criado', 'Caso Criado', null, null, $caso->getRawOriginal('created_at'));
        }

        return collect($registros)->filter(fn ($r) => $r['quando'] !== null)->sortByDesc('quando')->values()
            ->map(fn ($r) => array_replace($r, ['quando' => HoraBr::de($r['quando'], 'd/m/Y H:i')]))->all();
    }

    private function consulta(Investigacao $caso, array $lotes): Builder
    {
        $comAutor = fn (Builder $q) => $q
            ->leftJoin('account_members as membro', fn ($j) => $j->on('membro.account_id', '=', 'a.account_id')->on('membro.user_id', '=', 'a.actor_user_id'))
            ->leftJoin('users as ator', 'ator.id', '=', 'membro.user_id');
        $nome = "nullif(trim(concat_ws(' ', ator.name, ator.sobrenome)), '')";
        $logs = $comAutor(DB::table('account_activity_logs as a')
            ->join('accounts as conta', 'conta.id', '=', 'a.account_id'))
            ->where('conta.owner_user_id', $caso->user_id)->where('a.subject_type', Investigacao::class)
            ->where('a.subject_id', $caso->id)->whereIn('a.acao', array_keys(TrilhaConta::ACOES_DO_CASO))
            ->selectRaw("a.acao as tipo, a.id as ref, a.created_at as em, $nome as ator, a.detalhes::jsonb as dados");
        $autores = $comAutor(AccountActivityLog::autoriaDasConsultas())
            ->where('origem.user_id', $caso->user_id)->whereIn('a.subject_id', $lotes)
            ->selectRaw("'consulta' as tipo, a.subject_id as ref, a.created_at as em, $nome as ator, null::jsonb as dados");
        $fichas = DB::table('investigacao_pessoa as ip')->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
            ->where(['ip.user_id' => $caso->user_id, 'p.user_id' => $caso->user_id, 'ip.investigacao_id' => $caso->id])
            ->selectRaw("'ficha' as tipo, p.id as ref, ip.created_at as em, null as ator, jsonb_build_object('nome', p.nome, 'documento', p.documento) as dados");
        $pedidos = DB::table('dossie_pedidos')->where(['user_id' => $caso->user_id,
            'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_PRONTO])->whereNotNull('concluido_em')
            ->selectRaw("'pedido' as tipo, id as ref, concluido_em as em, null as ator, null::jsonb as dados");

        return $logs->unionAll($autores)->unionAll($fichas)->unionAll($pedidos)->orderBy('em')->orderBy('ref');
    }

    private function papel(?string $papel, ?string $raiz): ?string
    {
        if (in_array($papel, [null, 'No Caso', 'Incluída Manualmente'], true)) {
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
