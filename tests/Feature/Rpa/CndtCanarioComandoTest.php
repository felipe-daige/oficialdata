<?php

use App\Models\AdminPendencia;
use App\Models\User;
use App\Notifications\RpaCanarioQuebrouAdmin;
use App\Services\Rpa\CndtDisponibilidade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O que o `rpa:canario --alvo=cndt` faz com a fonte quando reprova.
 *
 * 🔴 O canário roda de 10 em 10 min e abria o disjuntor na PRIMEIRA reprovação, qualquer que fosse
 * a causa. Com a saída residencial, um nó ruim bastava: a CNDT saía do catálogo por 10 min e o
 * operador recebia "a forma do portal mudou" — com o TST intacto (2026-09-06/07). Forma alterada
 * continua abrindo na primeira; acesso caído passa pelo streak, como já passava vindo de consulta
 * real pelo `RpaCndtProvider`.
 */
beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    config([
        'rpa.canario.ativo' => true,
        'rpa.canario.janela_aviso_minutos' => 360,
        'rpa.cndt.falhas_para_abrir' => 3,
        'rpa.cndt.janela_reabrir_min' => 10,
        'rpa.cndt.tentativas_transporte' => 1,
        'rpa.cndt.via_proxy_residencial' => false,
    ]);
});

it('origem sem resposta NÃO tira a fonte do catálogo na primeira, e não acorda o operador', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('', 503)]);

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

    expect((new CndtDisponibilidade)->degradada())->toBeFalse()
        ->and((new CndtDisponibilidade)->falhasSeguidas())->toBe(1);

    Notification::assertNothingSent();
});

it('a fonte sai do catálogo quando a origem some de verdade — e AÍ o operador é avisado', function () {
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('', 503)]);

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);
    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);
    Notification::assertNothingSent();

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

    expect((new CndtDisponibilidade)->degradada())->toBeTrue()
        ->and((new CndtDisponibilidade)->motivo())->toBe('ORIGEM_INDISPONIVEL');

    Notification::assertSentTo($admin, RpaCanarioQuebrouAdmin::class);
});

it('contrato alterado continua degradando na PRIMEIRA — consulta paga não pode descobrir isso', function () {
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);

    // A origem responde `200` em tudo, mas o formulário perdeu os campos do fluxo.
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('<a href="/gerarCertidao">emitir</a>')]);

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

    expect((new CndtDisponibilidade)->degradada())->toBeTrue()
        ->and((new CndtDisponibilidade)->motivo())->toBe('FORMA_INESPERADA');

    Notification::assertSentTo($admin, RpaCanarioQuebrouAdmin::class);
});

it('corrida verde reaprova a fonte: fecha o disjuntor e zera o streak', function () {
    Notification::fake();
    (new CndtDisponibilidade)->registrarFalha('ORIGEM_INDISPONIVEL');
    (new CndtDisponibilidade)->registrarFalha('ORIGEM_INDISPONIVEL');

    Http::fake(['cndt-certidao.tst.jus.br/*' => function ($request) {
        return Http::response(match (parse_url($request->url(), PHP_URL_PATH)) {
            '/gerarCertidao' => '<input id="cpfCnpj"><input id="captcha-resposta">'
                .'<input id="captcha-token"><button id="botao-emitir">',
            '/api/captcha' => ['token' => 'tok', 'imagem' => base64_encode("\xFF\xD8\xFFjpeg")],
            default => '<a href="/gerarCertidao">Emitir</a>',
        });
    }]);

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(0);

    // Sem isto a fonte voltava ao catálogo com o streak cheio, e a próxima intercorrência
    // reabria o disjuntor na hora.
    expect((new CndtDisponibilidade)->degradada())->toBeFalse()
        ->and((new CndtDisponibilidade)->falhasSeguidas())->toBe(0);

    Notification::assertNothingSent();
});

/**
 * A pendência no kanban do operador (`/app/admin/pendencias`).
 *
 * 🔴 A regra é "saiu do catálogo", não "reprovou" — decisão do Felipe em 2026-09-08. O canário roda
 * de dez em dez minutos: registrar toda reprovação transformaria o kanban no mesmo ruído que a
 * janela de 6 h do e-mail existe para evitar.
 */
it('abre pendência no kanban quando a fonte sai do catálogo', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('', 503)]);

    $this->artisan('rpa:canario --alvo=cndt');
    $this->artisan('rpa:canario --alvo=cndt');
    expect(AdminPendencia::count())->toBe(0);   // ainda vendendo: nada no kanban

    $this->artisan('rpa:canario --alvo=cndt');  // 3ª: o disjuntor abre

    $p = AdminPendencia::sole();
    // O código vive na NOTA, não no título: no título ele viraria chave de dedup e a mesma fonte
    // parada por duas causas abriria duas linhas.
    expect($p->titulo)->toContain('CNDT / TST')->not->toContain('ORIGEM_INDISPONIVEL')
        ->and($p->nota)->toContain('ORIGEM_INDISPONIVEL')
        ->and($p->status)->toBe(AdminPendencia::STATUS_ABERTA)
        ->and($p->esta_vencida)->toBeTrue()
        // Curto: a causa e a ação, sem a história — essa vive no e-mail.
        ->and(mb_strlen((string) $p->nota))->toBeLessThan(500)
        ->and($p->nota)->toContain('parou de vender')
        ->and($p->nota)->toContain('IP')
        ->and($p->nota)->not->toContain('seletores.json');
});

it('não duplica: a fonte que sai de novo atualiza a pendência que já está aberta', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('', 503)]);

    // Layout abre na 1ª — dois ciclos de saída, com a janela do disjuntor vencendo entre eles.
    config(['rpa.cndt.falhas_para_abrir' => 1]);
    $this->artisan('rpa:canario --alvo=cndt');
    (new CndtDisponibilidade)->fechar();
    $this->artisan('rpa:canario --alvo=cndt');

    expect(AdminPendencia::count())->toBe(1);
});

it('a pendência do ONR manda corrigir o seletor, não o CndtOrigem', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    config(['rpa.base_url' => 'http://rpa:3000', 'rpa.token' => 'tok']);
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'FONTE_EM_MANUTENCAO', 'quebradas' => [], 'checagens' => [],
    ], 200)]);

    $this->artisan('rpa:canario --alvo=onr');

    $p = AdminPendencia::sole();
    expect($p->titulo)->toContain('ONR / RI Digital')
        ->and($p->nota)->not->toContain('CndtOrigem.php');
});

it('--sem-aviso não escreve no kanban', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    config(['rpa.cndt.falhas_para_abrir' => 1]);
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('', 503)]);

    $this->artisan('rpa:canario --alvo=cndt --sem-aviso');

    expect(AdminPendencia::count())->toBe(0);
});

it('a mesma fonte saindo por OUTRA causa não abre uma segunda linha no kanban', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    config(['rpa.cndt.falhas_para_abrir' => 1]);

    // 🔴 Um `Http::fake` só, com estado: chamar `fake()` de novo NÃO substitui o stub anterior —
    // os dois casam a mesma URL e o primeiro registrado vence. Dois `fake()` fariam a 2ª corrida
    // repetir a causa da 1ª, e o teste passaria sem exercitar nada.
    $forma = false;
    // `use (&$forma)`, não arrow fn: `fn ()` captura por VALOR e o estado nunca mudaria.
    Http::fake(function () use (&$forma) {
        return $forma
            ? Http::response('<a href="/gerarCertidao">x</a>')   // 200, mas o formulário perdeu os campos
            : Http::response('', 503);                           // a origem não responde
    });

    $this->artisan('rpa:canario --alvo=cndt');

    (new CndtDisponibilidade)->fechar();

    // 2ª saída, por OUTRA causa. É a MESMA fonte parada — uma linha, não duas.
    $forma = true;
    $this->artisan('rpa:canario --alvo=cndt');

    expect(AdminPendencia::count())->toBe(1)
        ->and(AdminPendencia::sole()->nota)->toContain('FORMA_INESPERADA');
});

/**
 * 🔴 A ação tem de ser a que RESOLVE. Em 2026-09-18 a saída ficou sem saldo e a pendência mandava
 * "conferir se a origem está no ar e por qual IP estamos saindo" — o TST estava intacto, o IP
 * estava certo, e o que faltava era recarregar tráfego. Ação errada custa a manhã do operador.
 */
it('a recusa da saida manda recarregar, nao conferir a origem', function () {
    $acao = RpaCanarioQuebrouAdmin::acaoPara('CNDT', App\Support\ProxyResidencial::RECUSA_SEM_SALDO, curta: true);

    expect($acao)->toContain('Recarregar')
        ->and($acao)->not->toContain('origem está no ar');
});

/**
 * 🔴 O corte é CONJUNTO. A saída é compartilhada: se a CNDT levou `402`, TRT15 e TJRJ-2G estão
 * mortos pelo mesmo motivo. Em 2026-09-18 só a CNDT tinha canário, e as outras duas seguiram
 * vendendo 19 h com a saída no chão.
 */
it('a recusa da saida tira da venda todas as fontes que dependem dela', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    config([
        'rpa.cndt.via_proxy_residencial' => true,
        'consultas.providers.pje_consulta_api.portais' => [
            'trt15' => ['url' => 'https://pje.trt15.jus.br', 'via_proxy_residencial' => true],
        ],
        'consultas.providers.eproc.portais' => [],
    ]);

    // O seeder cria estas linhas em produção; com RefreshDatabase a tabela nasce vazia e
    // `publicar()` sai cedo quando a fonte não tem linha.
    foreach (App\Support\ProxyResidencial::fontesDependentes() as $i => $chave) {
        App\Models\IntegracaoStatus::create([
            'chave' => $chave,
            'nome' => 'Fonte '.$chave,
            'grupo' => 'consultas',
            'ordem' => 900 + $i,
            'status' => App\Models\IntegracaoStatus::STATUS_OPERACIONAL,
            'origem' => App\Models\IntegracaoStatus::ORIGEM_AUTO,
        ]);
    }

    Http::fake(function () {
        throw new Illuminate\Http\Client\RequestException(
            new Illuminate\Http\Client\Response(
                new GuzzleHttp\Psr7\Response(402, ['X-Response-Origin' => 'proxy-server'])
            )
        );
    });

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

    foreach (App\Support\ProxyResidencial::fontesDependentes() as $chave) {
        expect(App\Models\IntegracaoStatus::where('chave', $chave)->value('status'))
            ->toBe(App\Models\IntegracaoStatus::STATUS_FORA, "fonte ainda vendendo: {$chave}");
    }
});

/**
 * 🔴 A banda é o recurso escasso desde 2026-09-06, e o canário é quem mais gasta. A vivacidade é a
 * LANDING (1,7 KB) e continua de 10 em 10 min; o desafio — 460 KB, dos quais 452 KB de `audio` que
 * descartamos — prova CONTRATO, não vivacidade, e passou a 1×/h. Medido em 2026-09-19.
 */
it('confere a forma na primeira corrida da hora e so a vivacidade nas seguintes', function () {
    $caminhos = [];
    Http::fake(function ($request) use (&$caminhos) {
        $caminhos[] = (string) parse_url($request->url(), PHP_URL_PATH);

        return Http::response(match ((string) parse_url($request->url(), PHP_URL_PATH)) {
            '/gerarCertidao' => '<input id="cpfCnpj"><input id="captcha-resposta">'
                .'<input id="captcha-token"><button id="botao-emitir">',
            '/api/captcha' => ['token' => 'tok', 'imagem' => base64_encode("\xFF\xD8\xFFjpeg")],
            default => '<a href="/gerarCertidao">Emitir certidão</a>',
        });
    });

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(0);
    expect($caminhos)->toBe(['/', '/gerarCertidao', '/api/captcha']);

    $caminhos = [];
    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(0);

    // Só a landing: 1,7 KB. O desafio (460 KB, 98,5% do custo) é conferência de CONTRATO e ficou
    // na corrida completa — medido em 2026-09-19.
    expect($caminhos)->toBe(['/']);
});

/**
 * 🔴 A corrida de vivacidade não pode dizer "Forma OK": ela não abriu as páginas. Afirmar medição
 * que não aconteceu é o mesmo defeito que o e-mail de 2026-09-06 tinha ao contrário — ali dizia que
 * a forma mudou sem saber, aqui diria que está boa sem olhar.
 */
it('a corrida de vivacidade nao afirma ter conferido a forma', function () {
    Http::fake(fn ($request) => Http::response(match ((string) parse_url($request->url(), PHP_URL_PATH)) {
        '/gerarCertidao' => '<input id="cpfCnpj"><input id="captcha-resposta">'
            .'<input id="captcha-token"><button id="botao-emitir">',
        '/api/captcha' => ['token' => 'tok', 'imagem' => base64_encode("\xFF\xD8\xFFjpeg")],
        default => '<a href="/gerarCertidao">Emitir certidão</a>',
    }));

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(0)->expectsOutputToContain('Forma OK');

    $this->artisan('rpa:canario --alvo=cndt')
        ->assertExitCode(0)
        ->doesntExpectOutputToContain('Forma OK');
});

/**
 * 🔴 O canário abre pendência e nunca fechava. Para causa que exige mão humana isso é o desenho —
 * o kanban é o que fica visível até alguém encostar. Mas causa que se RESOLVE SOZINHA (origem que
 * volta, proxy recarregado) deixava linha morta: em 2026-09-19 a #32 seguia aberta dizendo "CNDT
 * saiu do catálogo" com a CNDT vendendo havia horas. Kanban com linha falsa perde o sinal, que é a
 * mesma doença do doc desatualizado.
 */
it('fecha a pendencia sozinho quando a fonte volta a vender', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    // 🔴 UM fake só, com interruptor. Chamar `Http::fake()` de novo NÃO substitui o stub anterior
    // — o primeiro que casa vence, e a segunda corrida continuaria recebendo o portal quebrado.
    $quebrado = true;

    Http::fake(function ($request) use (&$quebrado) {
        if ($quebrado) {
            return Http::response('<html>portal novo</html>', 200);
        }

        return Http::response(match ((string) parse_url($request->url(), PHP_URL_PATH)) {
            '/gerarCertidao' => '<input id="cpfCnpj"><input id="captcha-resposta">'
                .'<input id="captcha-token"><button id="botao-emitir">',
            '/api/captcha' => ['token' => 'tok', 'imagem' => base64_encode("\xFF\xD8\xFFjpeg")],
            default => '<a href="/gerarCertidao">Emitir certidão</a>',
        });
    });

    // 1) Forma quebrada: a fonte sai do catálogo e a pendência nasce.
    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

    $titulo = 'Canário: CNDT / TST saiu do catálogo';
    expect(AdminPendencia::abertas()->where('titulo', $titulo)->exists())->toBeTrue();

    // 2) Origem de pé outra vez. Cache limpo força a conferência COMPLETA de forma.
    $quebrado = false;
    Cache::flush();

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(0);

    expect(AdminPendencia::abertas()->where('titulo', $titulo)->exists())->toBeFalse()
        ->and(AdminPendencia::where('titulo', $titulo)->first()->status)
        ->toBe(AdminPendencia::STATUS_RESOLVIDA);
});
