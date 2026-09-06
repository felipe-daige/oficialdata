<?php

use Illuminate\Support\Facades\Blade;

// A manchete responde ANTES da prova: quantas pendências, que score, há quanto tempo foi
// consultado. Antes dela essa frase não existia em lugar nenhum — o leitor a montava rolando
// 9.698px e comparando sete blocos de peso idêntico.
//
// 🔴 O que a manchete NÃO pode dizer é o que estes testes guardam. "0 pendências" para quem
// nunca foi consultado transforma ausência de consulta em atestado de regularidade, que é
// exatamente o erro que custa dinheiro: o cliente lê "sem pendência" e não compra a consulta.

function mancheteHtml(array $perfil): string
{
    return Blade::render(
        '@include("autenticado.perfis._manchete", ["perfilCnpj" => $perfilCnpj])',
        ['perfilCnpj' => $perfil]
    );
}

test('manchete de alvo nunca consultado nao afirma ausencia de pendencia', function () {
    $html = mancheteHtml([
        'alertas' => [],
        'score_total' => null,
        'score_classificacao' => 'nao_avaliado',
        'ultima_consulta' => null,
        'fontes_consulta' => [],
    ]);

    expect($html)
        ->toContain('data-perfil-manchete-estado="nunca_consultado"')
        ->toContain('Nunca consultado')
        // A ação que a manchete provoca neste estado é comprar a consulta.
        ->toContain('/app/consultas')
        // Zero pendências ENCONTRADAS é diferente de nenhuma fonte consultada.
        ->not->toContain('0 pendências')
        ->not->toContain('Nenhuma pendência');
});

test('manchete conta as pendencias e nomeia ate tres', function () {
    $html = mancheteHtml([
        'alertas' => [
            ['severidade' => 'alta', 'titulo' => 'CND Federal negativa', 'descricao' => ''],
            ['severidade' => 'alta', 'titulo' => 'CNDT com débito', 'descricao' => ''],
            ['severidade' => 'media', 'titulo' => 'FGTS vencida', 'descricao' => ''],
            ['severidade' => 'media', 'titulo' => 'Quarta pendência', 'descricao' => ''],
        ],
        'score_total' => 612,
        'score_classificacao' => 'medio',
        'ultima_consulta' => (object) ['consultado_em' => now()->subDays(47)],
        'fontes_consulta' => [['chave' => 'cnd_federal']],
    ]);

    expect($html)
        ->toContain('data-perfil-manchete-estado="com_pendencia"')
        ->toContain('4 pendências')
        ->toContain('612')
        ->toContain('47 dias')
        ->toContain('CND Federal negativa')
        ->toContain('CNDT com débito')
        ->toContain('FGTS vencida')
        // A quarta não cabe na linha — a manchete diz que há mais, não engole.
        ->not->toContain('Quarta pendência')
        ->toContain('+1');
});

test('manchete sem pendencia nomeia o alcance e nunca afirma regularidade', function () {
    $html = mancheteHtml([
        'alertas' => [],
        'score_total' => 890,
        'score_classificacao' => 'baixo',
        'ultima_consulta' => (object) ['consultado_em' => now()->subDays(2)],
        'fontes_consulta' => [['chave' => 'cnd_federal'], ['chave' => 'cndt']],
    ]);

    expect($html)
        ->toContain('data-perfil-manchete-estado="sem_pendencia"')
        ->toContain('fontes consultadas')
        ->toContain('890')
        // A tela nunca promete o mundo, só o que as fontes disseram.
        ->not->toContain('Empresa regular')
        ->not->toContain('empresa regular');
});

test('manchete no singular quando ha uma pendencia so', function () {
    $html = mancheteHtml([
        'alertas' => [['severidade' => 'alta', 'titulo' => 'CNDT com débito', 'descricao' => '']],
        'score_total' => 400,
        'score_classificacao' => 'alto',
        'ultima_consulta' => (object) ['consultado_em' => now()],
        'fontes_consulta' => [['chave' => 'cndt']],
    ]);

    expect($html)->toContain('1 pendência')->not->toContain('1 pendências');
});

test('manchete diz hoje quando a consulta e de hoje', function () {
    $html = mancheteHtml([
        'alertas' => [],
        'score_total' => 700,
        'score_classificacao' => 'baixo',
        'ultima_consulta' => (object) ['consultado_em' => now()],
        'fontes_consulta' => [['chave' => 'cnd_federal']],
    ]);

    expect($html)->toContain('hoje')->not->toContain('0 dias');
});
