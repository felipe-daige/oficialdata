<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Cria usuário: sem transação, as linhas ficavam no banco para os testes seguintes da suíte.
uses(RefreshDatabase::class);

/**
 * O log de requisição é gravado por `file_put_contents` em storage/logs/laravel.log. Estes testes
 * leem só o trecho escrito DURANTE o teste (offset do tamanho anterior), porque o arquivo é grande.
 */
function logDesde(int $offset): string
{
    clearstatcache();
    $arquivo = storage_path('logs/laravel.log');
    $tamanho = file_exists($arquivo) ? filesize($arquivo) : 0;
    if ($tamanho <= $offset) {
        return '';
    }
    $f = fopen($arquivo, 'rb');
    fseek($f, $offset);
    $conteudo = stream_get_contents($f);
    fclose($f);

    return (string) $conteudo;
}

function sessaoDoLogin(): string
{
    return 'login_web_'.sha1(\Illuminate\Auth\SessionGuard::class);
}

function tamanhoDoLog(): int
{
    clearstatcache();
    $arquivo = storage_path('logs/laravel.log');

    return file_exists($arquivo) ? filesize($arquivo) : 0;
}

it('grava o id do usuario na linha de log de rota autenticada', function () {
    $user = User::factory()->create();
    $antes = tamanhoDoLog();

    // Reproduz a ordem de produção: o usuário só existe DEPOIS de o middleware chamar $next
    // (quem o resolve é o StartSession, que roda mais fundo na pilha). Um actingAs esconderia
    // o defeito, porque põe o usuário no guard antes de qualquer middleware.
    $request = \Illuminate\Http\Request::create('/app/dashboard', 'GET');
    (new \App\Http\Middleware\LogHttpRequests)->handle($request, function ($req) use ($user) {
        $req->setUserResolver(fn () => $user);

        return response('ok');
    });

    expect(logDesde($antes))
        ->toContain('User: ID='.$user->id);
});

it('nao grava usuario em rota deslogada', function () {
    $antes = tamanhoDoLog();

    $this->get('/')->assertOk();

    $log = logDesde($antes);
    expect($log)->toContain('GET ')->not->toContain('User: ID=');
});

it('mascara documento no corpo logado', function () {
    $user = User::factory()->create();
    $antes = tamanhoDoLog();

    $this->withSession([sessaoDoLogin() => $user->id])->post('/app/consulta/nova/alvo/resolver', [
        'documento' => '15093264725',
        'dados_pf' => [['documento' => '15093264725', 'cpf' => '15093264725']],
        'cnpj' => '63112970000107',
    ]);

    expect(logDesde($antes))
        ->toContain('Body:')
        ->not->toContain('15093264725')
        ->not->toContain('63112970000107');
});

it('continua logando webhook em /api sem usuario', function () {
    $antes = tamanhoDoLog();

    $this->get('/api/health');

    $log = logDesde($antes);
    expect($log)->toContain('/api/health')->not->toContain('User: ID=');
});

it('grava a linha de requisicao uma vez so numa rota web', function () {
    $user = User::factory()->create();
    $antes = tamanhoDoLog();

    $this->withSession([sessaoDoLogin() => $user->id])->get('/app/dashboard')->assertOk();

    expect(substr_count(logDesde($antes), '| IP: '))->toBe(1);
});

it('resolve o usuario pela sessao real na pilha completa (StartSession dentro do log global)', function () {
    config(['session.driver' => 'file']);
    app('session')->forgetDrivers();
    $user = User::factory()->create();

    // Sessão gravada de verdade, lida só quando o StartSession da pilha web rodar.
    $sessao = app('session')->driver();
    $sessao->setId($sessao->getId());
    $sessao->put(sessaoDoLogin(), $user->id);
    $sessao->save();
    $idDaSessao = $sessao->getId();
    // Descarta o store já carregado: a pilha precisa montar um NOVO e lê-lo só no StartSession.
    // Sem isto o guard enxergaria os dados em memória e o teste não distinguiria a ordem.
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    $nome = config('session.cookie');
    $antes = tamanhoDoLog();

    $this->withCookie($nome, $idDaSessao)->get('/app/dashboard')->assertOk();
    $log = logDesde($antes);
    expect($log)->toContain('User: ID='.$user->id)->and(substr_count($log, '| IP: '))->toBe(1);
});
