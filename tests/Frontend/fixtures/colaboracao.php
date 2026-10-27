<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\ColaboracaoAssunto;
use App\Models\ColaboracaoRegistro;
use App\Models\User;
use App\Support\AccountContext;
use Illuminate\Pagination\LengthAwarePaginator;

$ator = new User(['name' => 'Felipe']);
$ator->id = 9001;
$colega = new User(['name' => 'Maria Oliveira']);
$colega->id = 9002;
$conta = new Account;
$conta->id = 41;
$membership = new AccountMember(['papel' => 'owner', 'user_id' => 9001]);
$membership->setRelation('user', $ator);
$m2 = new AccountMember(['papel' => 'operador', 'user_id' => 9002, 'permissoes' => ['tarefas' => true]]);
$m2->setRelation('user', $colega);
$membros = collect([$membership, $m2]);
$app->instance(AccountContext::class, new AccountContext($ator, $ator, $conta, $membership));
$app['auth']->setUser($ator);
Illuminate\Support\Facades\View::share('accountContext', $app->make(AccountContext::class));
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$a = new ColaboracaoAssunto(['tipo' => 'tarefa', 'titulo' => 'Analisar matrícula', 'descricao' => 'Verificar ônus', 'status' => 'pendente', 'prioridade' => 'normal', 'criado_por' => 9001, 'responsavel_id' => 9001]);
$a->id = 71;
$a->setRelation('criador', $ator)->setRelation('responsavel', $ator);
$r = new ColaboracaoRegistro(['tipo' => 'criacao', 'texto' => 'Criou a tarefa.', 'autor_id' => 9001, 'created_at' => now(), 'dados' => []]);
$r->id = 201;
$r->setRelation('autor', $ator);
$fixtures = [];
foreach (['minhas', 'equipe', 'conversas', 'avisos'] as $aba) {
    $fixtures[$aba] = view('autenticado.colaboracao.index', ['aba' => $aba, 'status' => 'abertas', 'filtros' => [], 'origem' => null, 'resumo' => ['minhas' => 1, 'abertas' => 1, 'atrasadas' => 0, 'revisao' => 0], 'membros' => $membros, 'avisos' => 0, 'assuntos' => new LengthAwarePaginator([$a], 1, 20)])->render();
}
$fixtures['form'] = view('autenticado.colaboracao.form', ['tipo' => 'tarefa', 'origem' => null, 'membros' => $membros])->render();
$fixtures['conversa'] = view('autenticado.colaboracao.form', ['tipo' => 'conversa', 'origem' => null, 'membros' => $membros])->render();
$dados = ['assunto' => $a, 'origem' => null, 'registros' => new LengthAwarePaginator([$r], 1, 30), 'versao' => 201, 'membros' => $membros, 'podeGerir' => true, 'transicoes' => ['em_andamento', 'cancelada']];
$fixtures['show'] = view('autenticado.colaboracao.show', $dados)->render();
$a->status = 'em_andamento';
$a->titulo = 'Título alterado';
$r2 = new ColaboracaoRegistro(['tipo' => 'comentario', 'texto' => 'Comentário salvo', 'autor_id' => 9001, 'created_at' => now(), 'dados' => []]);
$r2->id = 202;
$r2->setRelation('autor', $ator);
$fixtures['show_atualizado'] = view('autenticado.colaboracao.show', array_merge($dados, ['versao' => 202, 'registros' => new LengthAwarePaginator([$r2, $r], 2, 30), 'transicoes' => ['em_revisao', 'cancelada']]))->render();
$fixtures['mensagens'] = view('autenticado.colaboracao.mensagens', ['pessoa' => null, 'abrir' => false, 'somenteLeitura' => false])->render();
$fixtures['modal'] = Illuminate\Support\Facades\Blade::render('<x-modal-painel id="modal-colaboracao" titulo="Criar tarefa" largura="46rem" fechar="fecharColaboracao()" fundo="confirma" :z="80"><div id="colaboracao-modal-corpo" aria-live="polite"></div><x-slot:rodape><div class="colab colab-modal-footer colab-actions"><button type="button" class="colab-btn" onclick="fecharColaboracao()">Cancelar</button><button type="button" class="colab-btn colab-btn-primary" id="colaboracao-modal-salvar">Criar tarefa</button></div></x-slot:rodape></x-modal-painel>');
$tarefa = clone $a;
$tarefa->titulo = 'Preparar parecer sobre a matrícula';
$tarefa->descricao = 'Confira a titularidade e os ônus. Entregue o parecer com as evidências para revisão.';
$tarefa->prioridade = 'alta';
$tarefa->prazo = today()->addDays(2);
$produtividade = ['etapas' => [
    ['id' => 'f7604e9e-a004-41e2-999a-d46e58bfc501', 'titulo' => 'Conferir a titularidade e os documentos', 'concluida' => false],
    ['id' => 'f7604e9e-a004-41e2-999a-d46e58bfc502', 'titulo' => 'Verificar ônus e preparar o parecer para revisão', 'concluida' => false],
], 'estimativa_minutos' => 45, 'segundos' => 0, 'iniciado_em' => null, 'iniciado_por' => null, 'sessoes' => 0];
foreach (['pendente', 'ativa', 'pausada', 'marcada', 'revisao', 'concluida'] as $i => $estado) {
    $tarefa->status = match ($estado) {
        'pendente' => 'pendente', 'revisao' => 'em_revisao', 'concluida' => 'concluida', default => 'em_andamento'
    };
    $produtividade['segundos'] = $i ? 65 : 0;
    $produtividade['sessoes'] = $i ? 1 : 0;
    $produtividade['iniciado_em'] = in_array($estado, ['ativa', 'marcada']) ? now()->subSeconds(23)->toIso8601String() : null;
    $produtividade['iniciado_por'] = $produtividade['iniciado_em'] ? 9001 : null;
    $produtividade['etapas'][0]['concluida'] = in_array($estado, ['marcada', 'revisao', 'concluida']);
    $produtividade['etapas'][1]['concluida'] = in_array($estado, ['revisao', 'concluida']);
    $transicoes = match ($tarefa->status) {
        'pendente' => ['em_andamento', 'cancelada'], 'em_andamento' => ['em_revisao', 'cancelada'], 'em_revisao' => ['concluida', 'em_andamento', 'cancelada'], default => ['pendente']
    };
    $fixtures['tarefa_'.$estado] = view('autenticado.colaboracao.show', array_merge($dados, ['assunto' => $tarefa, 'versao' => 300 + $i, 'produtividade' => $produtividade, 'podeExecutar' => true, 'transicoes' => $transicoes]))->render();
}
echo json_encode($fixtures, JSON_UNESCAPED_UNICODE);
