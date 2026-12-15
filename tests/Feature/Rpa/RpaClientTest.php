<?php

use App\Models\User;
use App\Notifications\RpaCanarioQuebrouAdmin;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O cliente do container e o canário — camada RPA F1 (docs/plataforma/rpa/README.md).
 *
 * Nenhum teste aqui toca no portal: o container é falseado. O que se prende é o comportamento do
 * LADO LARAVEL diante de cada desfecho, com atenção ao que não pode ser retentado sozinho.
 */
beforeEach(function () {
    Notification::fake();
    \Illuminate\Support\Facades\Storage::fake('local');
    config(['rpa.vigilancia.raiz_app' => \Illuminate\Support\Facades\Storage::disk('local')->path('raiz-app'),
        'consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '']);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.canario.ativo', true);
    config()->set('rpa.canario.janela_aviso_minutos', 360);
    Cache::flush();
});

it('não chama o container quando o token não está configurado', function () {
    config()->set('rpa.token', null);
    Http::fake();

    $r = app(RpaClient::class)->saude();

    expect($r['codigo'])->toBe('RPA_NAO_CONFIGURADO')
        ->and($r['estado'])->toBe(EstadoLeitura::FALHA->value);

    Http::assertNothingSent();
});

it('manda o token em toda chamada', function () {
    Http::fake(['rpa:3000/*' => Http::response(['ok' => true], 200)]);

    app(RpaClient::class)->saude();

    Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer token-de-teste'));
});

it('🔴 marca como exige_humano o que NÃO pode ser retentado', function (string $codigo) {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => $codigo], 409)]);

    $r = app(RpaClient::class)->abrirSessao();

    // Repetir um 409 é exatamente o que aproxima o reCAPTCHA — que para o produto inteiro.
    expect($r['exige_humano'])->toBeTrue()
        ->and($r['estado'])->toBe(EstadoLeitura::FALHA->value);
})->with(['CAPTCHA_VISIVEL', 'CREDENCIAL_INCOMPATIVEL', 'CREDENCIAL_RECUSADA', 'CREDENCIAL_AUSENTE']);

it('falha técnica NÃO vira exige_humano', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 500)]);

    expect(app(RpaClient::class)->canario()['exige_humano'])->toBeFalse();
});

it('container fora do ar vira falha declarada, não exceção', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('recusou'));

    $r = app(RpaClient::class)->canario();

    expect($r['codigo'])->toBe('RPA_INALCANCAVEL')
        ->and($r['estado'])->toBe(EstadoLeitura::FALHA->value);
});

it('🔴 resposta sem estado declarado cai em FALHA, nunca em sucesso presumido', function () {
    Http::fake(['rpa:3000/*' => Http::response(['checagens' => []], 200)]);

    expect(app(RpaClient::class)->canario()['estado'])->toBe(EstadoLeitura::FALHA->value);
});

describe('rpa:canario', function () {
    $canarioOk = [
        'estado' => 'SUCESSO',
        'codigo' => null,
        'versaoSeletores' => '2026-08-18.1',
        'checagens' => [['nome' => 'http.login', 'ok' => true, 'esperado' => 200, 'obtido' => 200, 'critico' => true]],
        'quebradas' => [],
        'custo' => ['pedidos' => 0, 'logins' => 0, 'reais' => 0],
    ];

    it('passa e não avisa ninguém quando a forma bate', function () use ($canarioOk) {
        Notification::fake();
        Http::fake(['rpa:3000/*' => Http::response($canarioOk, 200)]);
        User::factory()->create(['is_admin' => true]);

        // Só o ONR: sem alvo o comando também roda o canário da CNDT, que sai para o TST de verdade
        // pelo proxy pago. O teste só passava porque o app-test tinha a credencial do proxy de
        // produção; perdeu em 20/10/2026, quando credencial paga saiu do container de testes.
        $this->artisan('rpa:canario', ['--alvo' => 'onr'])->assertExitCode(0);

        Notification::assertNothingSent();
    });

    it('falha e avisa o admin quando a forma quebra', function () {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        Http::fake(['rpa:3000/*' => Http::response([
            'estado' => 'FALHA',
            'codigo' => 'FORMA_INESPERADA',
            'versaoSeletores' => '2026-08-18.1',
            'checagens' => [['nome' => 'seletor.login.senha', 'ok' => false, 'esperado' => '#txtSenha', 'obtido' => 'AUSENTE', 'critico' => true]],
            'quebradas' => ['seletor.login.senha'],
        ], 200)]);

        $this->artisan('rpa:canario')->assertExitCode(1);

        Notification::assertSentTo($admin, RpaCanarioQuebrouAdmin::class);
    });

    it('não repete o aviso dentro da janela — alerta repetido treina o operador a filtrar', function () {
        Notification::fake();
        User::factory()->create(['is_admin' => true]);
        Http::fake(['rpa:3000/*' => Http::response([
            'estado' => 'FALHA', 'codigo' => 'CAPTCHA_VISIVEL', 'quebradas' => ['captcha.oculto'], 'checagens' => [],
        ], 200)]);

        // Pinado a UM alvo: o canário virou multi-alvo (onr + cndt) e a janela anti-repetição é
        // POR alvo (`rpa:canario:aviso:{alvo}`) — dois alvos falhando mandam um aviso cada, e é
        // isso que se quer. Aqui o teste é da SUPRESSÃO da 2ª corrida do MESMO alvo.
        $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);
        $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

        Notification::assertCount(1);
    });

    it('não roda — nem falha — quando o RPA não está configurado', function () {
        config()->set('rpa.token', null);
        Http::fake();

        // Sem token o canário não tem o que medir; devolver FAILURE aqui viraria alerta diário de
        // uma feature que simplesmente não está ligada.
        //
        // 🔴 Pinado ao ONR desde 2026-09-05: o `RPA_TOKEN` é a credencial do CONTÊINER, e a CNDT
        // deixou de passar por ele (o TST virou API JSON e ela vai por HTTP direto). Barrar os dois
        // por falta de token deixaria justamente a origem que mais muda sem vigilância nenhuma.
        $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);
        Http::assertNothingSent();
    });

    it('a CNDT é vigiada mesmo sem RPA_TOKEN — ela não passa mais pelo contêiner', function () {
        config()->set('rpa.token', null);
        Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('<a href="/gerarCertidao">x</a>')]);

        $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'cndt-certidao.tst.jus.br'));
    });

    it('respeita o desligamento por config', function () {
        config()->set('rpa.canario.ativo', false);
        Http::fake();

        $this->artisan('rpa:canario')->assertExitCode(0);
        Http::assertNothingSent();
    });
});

describe('sessão aberta por humano', function () {
    it('recusa cookie vazio sem chamar o container', function () {
        Http::fake();

        $this->artisan('rpa:sessao-importar', ['--arquivo' => '/dev/null'])->assertExitCode(1);

        Http::assertNothingSent();
    });

    it('importa e confere a sessão colada', function () {
        Http::fake(['rpa:3000/onr/sessao/importar' => Http::response([
            'estado' => 'SUCESSO',
            'importada' => true,
            'sessao' => ['expiraEm' => '2026-08-19T07:30:00Z'],
        ], 200)]);

        $arq = tempnam(sys_get_temp_dir(), 'ck');
        file_put_contents($arq, 'Cookie: ASP.NET_SessionId=abc; outro=def');

        $this->artisan('rpa:sessao-importar', ['--arquivo' => $arq])->assertExitCode(0);

        // O prefixo "Cookie:" é aparado, e o cabeçalho vai inteiro — não só o primeiro par.
        Http::assertSent(fn ($r) => $r['cookie'] === 'ASP.NET_SessionId=abc; outro=def');

        @unlink($arq);
    });

    it('🔴 falha quando o portal não reconhece os cookies colados', function () {
        Http::fake(['rpa:3000/*' => Http::response([
            'estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA', 'mensagem' => 'não autenticou',
        ], 500)]);

        $arq = tempnam(sys_get_temp_dir(), 'ck');
        file_put_contents($arq, 'lixo=1');

        // Jar "válido" com cookie errado faria o robô descobrir a verdade no meio de um pedido pago.
        $this->artisan('rpa:sessao-importar', ['--arquivo' => $arq])->assertExitCode(1);

        @unlink($arq);
    });

    it('a manutenção é no-op silencioso quando não há sessão', function () {
        Http::fake(['rpa:3000/onr/sessao' => Http::response(['estado' => 'SUCESSO', 'sessao' => ['existe' => false]], 200)]);

        $this->artisan('rpa:sessao-manter')->assertExitCode(0);

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/manter'));
    });

    it('avisa quando a sessão caiu e precisa de humano de novo', function () {
        Http::fake([
            'rpa:3000/onr/sessao' => Http::response(['estado' => 'SUCESSO', 'sessao' => ['existe' => true]], 200),
            'rpa:3000/onr/sessao/manter' => Http::response(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 500),
        ]);

        $this->artisan('rpa:sessao-manter')->assertExitCode(1);
    });
});

it('a consulta de cobrança é read-only e vai para a rota do SIPE', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'status' => 'Efetivado'], 200)]);

    $r = app(RpaClient::class)->cobranca('7b34472a-9e69-46b4-98c4-8e68f65ffb92');

    expect($r['status'])->toBe('Efetivado');

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/onr/pnb/cobranca')
        && $req['cobrancaId'] === '7b34472a-9e69-46b4-98c4-8e68f65ffb92');
});

/**
 * Retomar o pendente é o remédio do risco REAL medido (criar-sem-pagar). O teste crava que o slug e
 * a cobrança viajam juntos: pagar sem slug pagaria uma cobrança sem saber que pedido ela move.
 */
it('pagar um pendente manda slug e cobrança para a rota de pagamento', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'status' => 'Respondido'], 200)]);

    app(RpaClient::class)->pagarPendente('814ebaac-ed73-4ad0-8ad9-709b61604ad1', '7b34472a-9e69-46b4-98c4-8e68f65ffb92');

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/onr/pnb/pagar')
        && $req['slug'] === '814ebaac-ed73-4ad0-8ad9-709b61604ad1'
        && $req['cobrancaId'] === '7b34472a-9e69-46b4-98c4-8e68f65ffb92');
});

/**
 * O disjuntor da origem — corrigido em 2026-08-22.
 *
 * O portal saiu do ar sem servir página de manutenção: só parou de responder. Como só
 * `FONTE_EM_MANUTENCAO` abria o disjuntor, `disponivel()` seguiu `true` com a origem morta e a
 * Pesquisa Prévia seguiu à venda. O que se prende aqui é a assimetria entre PROVA e SUSPEITA:
 * a página de manutenção é declaração da origem e abre na primeira; timeout exige duas seguidas.
 */
describe('disjuntor da origem', function () {
    it('não tira a fonte da venda por um timeout solitário', function () {
        Http::fake(['rpa:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)]);

        app(RpaClient::class)->saldo();

        $d = app(RpaDisponibilidade::class);
        expect($d->disponivel())->toBeTrue()
            ->and($d->falhasSeguidas())->toBe(1);
    });

    it('abre na segunda falha seguida — é aí que deixa de ser azar e vira origem fora', function () {
        Http::fake(['rpa:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)]);

        app(RpaClient::class)->saldo();
        app(RpaClient::class)->saldo();

        expect(app(RpaDisponibilidade::class)->disponivel())->toBeFalse();
    });

    it('abre na primeira quando a origem DECLARA manutenção', function () {
        Http::fake(['rpa:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'FONTE_EM_MANUTENCAO'], 200)]);

        app(RpaClient::class)->saldo();

        expect(app(RpaDisponibilidade::class)->disponivel())->toBeFalse();
    });

    it('uma resposta boa fecha o disjuntor e zera a contagem — é a única prova de que voltou', function () {
        Http::fake(['rpa:3000/*' => Http::sequence()
            ->push(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)
            ->push(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)
            ->push(['estado' => 'SUCESSO', 'saldo' => 76.78], 200)]);

        app(RpaClient::class)->saldo();
        app(RpaClient::class)->saldo();
        expect(app(RpaDisponibilidade::class)->disponivel())->toBeFalse();

        app(RpaClient::class)->saldo();

        $d = app(RpaDisponibilidade::class);
        expect($d->disponivel())->toBeTrue()
            ->and($d->falhasSeguidas())->toBe(0);
    });

    it('ignora falha que não é da origem — sessão morta não é portal fora', function () {
        Http::fake(['rpa:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 200)]);

        app(RpaClient::class)->saldo();
        app(RpaClient::class)->saldo();

        $d = app(RpaDisponibilidade::class);
        expect($d->disponivel())->toBeTrue()
            ->and($d->falhasSeguidas())->toBe(0);
    });

    it('o canário alimenta o disjuntor sem ter sido feito para isso', function () {
        Notification::fake();
        Http::fake(['rpa:3000/*' => Http::response([
            'estado' => 'FALHA', 'codigo' => 'FONTE_EM_MANUTENCAO', 'quebradas' => [], 'checagens' => [],
        ], 200)]);

        $this->artisan('rpa:canario')->assertExitCode(1);

        expect(app(RpaDisponibilidade::class)->disponivel())->toBeFalse();
    });
});

/**
 * O e-mail do canário mandava caçar `seletores.json` mesmo quando o portal só não respondia — foi o
 * que chegou ao operador em 2026-08-22. Causa errada custa a manhã de quem lê.
 */
describe('e-mail do canário', function () {
    it('não manda mexer em seletor quando quem caiu foi a origem', function () {
        $admin = User::factory()->create(['is_admin' => true]);
        // Renderizado, e não `toArray()`: a ficha é um `HtmlString` e some do array — testar o
        // array seria testar o que o operador não lê.
        $texto = (string) (new RpaCanarioQuebrouAdmin('ONR / RI Digital', 'TIMEOUT', [], '?'))->toMail($admin)->render();

        // A frase da ação errada, não o nome do arquivo: a copy de origem fora CITA o
        // `seletores.json` justamente para dizer que não há nada lá a mexer.
        expect($texto)->not->toContain('comparar com a medição anterior')
            ->and($texto)->not->toContain('forma</strong> do portal mudou')
            ->and($texto)->toContain('não respondeu')
            // `?` é o que a origem fora devolve como versão: campo que não dá o que investigar.
            ->and($texto)->not->toContain('Versão dos seletores');
    });

    it('continua mandando corrigir seletor quando a forma é que mudou', function () {
        $admin = User::factory()->create(['is_admin' => true]);
        $texto = (string) (new RpaCanarioQuebrouAdmin('ONR / RI Digital', 'FORMA_INESPERADA', ['seletor.login.senha'], '2026-08-18.1'))->toMail($admin)->render();

        expect($texto)->toContain('comparar com a medição anterior')
            ->and($texto)->toContain('2026-08-18.1');
    });
});

/**
 * 🔴 A CND Federal sai por um nó SEPARADO, e o resto NÃO pode ir junto.
 *
 * O nó próprio existe porque a fonte exige Google Chrome em amd64 (o hCaptcha da Receita recusa o
 * chromium arm64 em 120/120), e a VPS principal é `aarch64`. Mas ONR, JUCER e TJMG dependem da
 * sessão que vive no volume `rpa_estado` e do certificado A1 montado no nó principal: mandá-los
 * para o nó novo derrubaria os três de uma vez, e a falha apareceria como "o portal não respondeu".
 */
it('🔴 roteia SÓ a CND Federal para o nó próprio, e o resto continua no principal', function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.cnd_federal.base_url', 'http://127.0.0.1:3001');

    Http::fake(['*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    $cliente = new RpaClient;
    $cliente->cndFederalEmitir('60746948000112');
    $cliente->sessao();          // ONR
    $cliente->jucerLoginAbrir(); // JUCER

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'http://127.0.0.1:3001/cnd-federal/'));
    Http::assertSent(fn ($r) => $r->url() === 'http://rpa:3000/onr/sessao');
    Http::assertSent(fn ($r) => $r->url() === 'http://rpa:3000/jucer/login/abrir');
});

/**
 * Sem o nó configurado, a CND Federal volta ao endereço padrão — que é o comportamento de hoje e o
 * do dia em que a VPS for amd64 (basta apagar a variável do `.env`). Um default apontando para
 * endereço inexistente transformaria "fonte desligada" em "container fora do ar".
 */
it('sem nó próprio configurado, a CND Federal usa o endereço padrão', function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.cnd_federal.base_url', '');

    Http::fake(['*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    (new RpaClient)->cndFederalEmitir('60746948000112');

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa:3000/cnd-federal/emitir');
});

/**
 * DUC da Prefeitura de SP (docs/provedores/prefeitura-sp/duc-prefeitura-sp.md). O `duc:smoke-login` foi
 * commitado chamando métodos que não existiam — este bloco crava que cada um chega à rota do
 * `servidor.js` com o verbo e o corpo que ela lê.
 */
it('situação da sessão do DUC é GET e não abre navegador', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'certificadoPronto' => true], 200)]);

    $r = app(RpaClient::class)->ducSessao();

    expect($r['certificadoPronto'])->toBeTrue();
    Http::assertSent(fn ($req) => $req->method() === 'GET' && str_ends_with($req->url(), '/duc/sessao'));
});

it('abrir sessão do DUC é POST e repassa o forcar', function (bool $forcar) {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'logado' => true], 200)]);

    $r = app(RpaClient::class)->ducAbrirSessao($forcar);

    expect($r['logado'])->toBeTrue();
    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && str_ends_with($req->url(), '/duc/sessao')
        && $req['forcar'] === $forcar);
})->with([false, true]);

it('manter a sessão do DUC vai para a rota de manutenção', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->ducManterSessao();

    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/duc/sessao/manter'));
});

it('débitos do imóvel no DUC mandam o SQL no corpo', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'sql' => '00904701662'], 200)]);

    app(RpaClient::class)->ducDebitosImovel('00904701662');

    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && str_ends_with($req->url(), '/duc/imovel/debitos')
        && $req['sql'] === '00904701662');
});

it('posta CPF e nascimento (só dígitos) na rota do nó de cadastro_pf', function () {
    Http::fake(['rpa:3000/cadastro-pf/consultar' => Http::response(['estado' => 'SUCESSO', 'situacao' => 'REGULAR'])]);

    $r = app(RpaClient::class)->cadastroPfConsultar('733.123.456-78', '22/06/1968');

    expect($r['estado'])->toBe('SUCESSO');
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/cadastro-pf/consultar')
        && $req['cpf'] === '73312345678' && $req['nascimento'] === '22061968');
});

it('roteia /cadastro-pf/ para o nó próprio quando configurado', function () {
    config()->set('rpa.cadastro_pf.base_url', 'http://rpa-cadastro-pf:3000');
    Http::fake(['rpa-cadastro-pf:3000/*' => Http::response(['estado' => 'NAVEGADOR'])]);

    app(RpaClient::class)->cadastroPfConsultar('73312345678', '22061968');

    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'http://rpa-cadastro-pf:3000/'));
});

it('imóvel na Central de Certidões do DUC manda o SQL para a rota da Central', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'sql' => '00904701662'], 200)]);

    app(RpaClient::class)->ducImovelNaCentral('00904701662');

    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && str_ends_with($req->url(), '/duc/imovel/central')
        && $req['sql'] === '00904701662');
});

/*
 * 🔴 Fila, não recusa (07/12/2026, depois do caso Caio). Os nós de TJES, SIGEF, SEFAZ-PE/SP e
 * SEFAZ-SC atendem um pedido por vez e recusam o segundo com `*_OCUPADO` ANTES de fazer qualquer
 * coisa. Três certidões do TJES pedidas juntas (1º grau, cível e criminal de 2º grau) faziam a
 * terceira voltar como erro ao cliente. Recusa antes de agir não custa nada: o cliente espera a vez.
 */
it('robô ocupado: espera a vez e repete a mesma chamada', function () {
    config()->set('rpa.ocupado.intervalo_ms', 0);
    Http::fake(['*/tjes/certidao' => Http::sequence()
        ->push(['estado' => 'FALHA', 'codigo' => 'TJES_OCUPADO'], 409)
        ->push(['estado' => 'FALHA', 'codigo' => 'TJES_OCUPADO'], 409)
        ->push(['estado' => 'SUCESSO', 'numero' => 'ABC123'], 200)]);

    $r = app(RpaClient::class)->tjesCertidao('63112970000107', 'EMPRESA TESTE');

    expect($r['estado'])->toBe('SUCESSO')->and($r['numero'])->toBe('ABC123');
    Http::assertSentCount(3);
});

it('robô ocupado além do prazo de espera: devolve a recusa', function () {
    config()->set('rpa.ocupado.intervalo_ms', 0);
    config()->set('rpa.ocupado.espera_maxima_segundos', 0);
    Http::fake(['*/tjes/certidao' => Http::response(['estado' => 'FALHA', 'codigo' => 'TJES_OCUPADO'], 409)]);

    $r = app(RpaClient::class)->tjesCertidao('63112970000107', 'EMPRESA TESTE');

    expect($r['estado'])->toBe('FALHA')->and($r['codigo'])->toBe('TJES_OCUPADO');
    Http::assertSentCount(1);
});

it('só repete a recusa de ocupado: outra falha volta na hora', function () {
    config()->set('rpa.ocupado.intervalo_ms', 0);
    Http::fake(['*/tjes/certidao' => Http::response(['estado' => 'FALHA', 'codigo' => 'CAPTCHA_VISIVEL'], 409)]);

    $r = app(RpaClient::class)->tjesCertidao('63112970000107', 'EMPRESA TESTE');

    expect($r['codigo'])->toBe('CAPTCHA_VISIVEL');
    Http::assertSentCount(1);
});

/*
 * Guarda contra a volta do defeito: robô novo que recuse por "ocupado" precisa estar na lista que o
 * cliente espera, senão a recusa chega ao cliente como erro.
 */
it('todo código de ocupado que um robô devolve está na lista de espera do cliente', function () {
    $raiz = base_path('docker');
    expect(is_dir($raiz))->toBeTrue();

    $achados = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $arquivo) {
        $caminho = $arquivo->getPathname();
        if (str_contains($caminho, 'node_modules') || ! preg_match('/\.(m?js)$/', $caminho)) {
            continue;
        }
        preg_match_all("/['\"]([A-Z][A-Z_]*_OCUPAD[OA])['\"]/", (string) file_get_contents($caminho), $m);
        foreach ($m[1] as $codigo) {
            $achados[$codigo] = $caminho;
        }
    }

    // Não são fila: esperar não resolve. `DISPLAY_SP_JA_OCUPADO` é tela X presa de outro processo
    // (estado inconsistente do nó); `MANTER_SP_ADIADO_OCUPADO` é log do keep-alive, nunca volta ao Laravel.
    $naoSaoFila = ['DISPLAY_SP_JA_OCUPADO', 'MANTER_SP_ADIADO_OCUPADO'];
    $achados = array_diff_key($achados, array_flip($naoSaoFila));

    expect($achados)->not->toBe([]);
    foreach ($achados as $codigo => $caminho) {
        expect(RpaClient::CODIGOS_OCUPADO)->toContain($codigo);
    }
});

it('usa host e porta próprios na URL completa da emissão e recuperação do MT', function (bool $recuperar, string $rota) {
    config(['rpa.sefaz_mt.base_url' => 'http://rpa-cjf:3031']);
    Http::fake();
    $pedido = '17520d33-ac49-4531-8a97-aa4b97cbfd64';

    app(RpaClient::class)->sefazMtCertidao('63112970000107', $pedido, '42', $recuperar);

    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => $req->url() === 'http://rpa-cjf:3031/sefaz-mt/'.$rota
        && $req->method() === 'POST' && $req['pedido_id'] === $pedido && $req['responsavel_id'] === '42');
})->with([[false, 'certidao'], [true, 'recuperar']]);

it('não envia MT ao nó genérico com URL própria vazia', function () {
    config(['rpa.sefaz_mt.base_url' => '']);
    Http::fake();

    expect(app(RpaClient::class)->sefazMtCertidao('63112970000107', '17520d33-ac49-4531-8a97-aa4b97cbfd64', '42')['codigo'])
        ->toBe('RPA_NAO_CONFIGURADO');
    Http::assertNothingSent();
});
