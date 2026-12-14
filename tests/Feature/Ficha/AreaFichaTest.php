<?php

use App\Models\ConsentLog;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Notifications\Ficha\LinkEntrarFichaNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function areaConta(array $s = []): User
{
    // Como quem comprou sem conta: e-mail ainda não confirmado.
    return User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => 'ana@exemplo.com', 'email_verified_at' => null]);
}

function areaPedido(User $u, string $matricula = '555'): FichaPedido
{
    $pay = MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 173.10, 'creditos' => 173.10, 'idempotency_key' => uniqid()]);

    return FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $u->id, 'status' => FichaPedido::PRONTO,
        'dados' => ['imovel' => ['matricula' => $matricula, 'municipio' => 'Campinas', 'uf' => 'SP']], 'valor' => 173.10, 'pagamento_id' => $pay->id]);
}

/** O link que foi no e-mail (`confirmar` ou `senha`), depois da ação que o manda. */
function areaUltimoLink(string $email, string $tipo): ?string
{
    $url = null;
    Notification::assertSentTo(User::where('email', $email)->first(), LinkEntrarFichaNotification::class, function ($n) use (&$url, $tipo) {
        if ($n->tipo === $tipo) {
            $url = $n->url;
        }

        return true;
    });

    return $url;
}

function areaLinkSenha($test, string $email = 'ana@exemplo.com'): ?string
{
    $test->post('https://fichadoimovel.com.br/senha', ['email' => $email]);

    return areaUltimoLink($email, 'senha');
}

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
});

it('a tela de entrar pede e-mail e senha e leva a criar conta e a esqueci a senha, sem travessão', function () {
    $r = $this->get($this->h.'/entrar')->assertOk()->assertSee('name="email"', false)->assertSee('type="password"', false)
        ->assertSee('href="'.$this->h.'/criar-conta"', false)->assertSee('href="'.$this->h.'/senha"', false);
    expect($r->getContent())->not->toContain('—');
});

it('entra com e-mail e senha de conta da Ficha confirmada', function () {
    $u = areaConta(['password' => Hash::make('segredo123')]);
    $u->forceFill(['email_verified_at' => now()])->save();

    $this->post($this->h.'/entrar', ['email' => 'ANA@exemplo.com', 'password' => 'segredo123'])->assertRedirect($this->h.'/app/relatorios');
    $this->assertAuthenticatedAs($u);
});

it('senha errada, conta da OficialData, bloqueada ou admin: a mesma mensagem e ninguém entra', function () {
    $senha = ['password' => Hash::make('segredo123'), 'email_verified_at' => now()];
    areaConta($senha);
    User::factory()->create(['email' => 'od@exemplo.com'] + $senha);
    User::factory()->create(['email' => 'bloq@exemplo.com', 'origem_cadastro' => 'ficha', 'bloqueado_em' => now()] + $senha);
    User::factory()->create(['email' => 'adm@exemplo.com', 'origem_cadastro' => 'ficha', 'is_admin' => true] + $senha);

    foreach ([['ana@exemplo.com', 'errada123'], ['od@exemplo.com', 'segredo123'], ['bloq@exemplo.com', 'segredo123'], ['adm@exemplo.com', 'segredo123'], ['ninguem@exemplo.com', 'segredo123']] as [$email, $s]) {
        $this->post($this->h.'/entrar', ['email' => $email, 'password' => $s])->assertRedirect($this->h.'/entrar')
            ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        $this->assertGuest();
    }
});

it('com a senha certa e o e-mail ainda não confirmado, não entra e recebe o link de confirmação', function () {
    areaConta(['password' => Hash::make('segredo123')]);

    $this->post($this->h.'/entrar', ['email' => 'ana@exemplo.com', 'password' => 'segredo123'])->assertRedirect($this->h.'/entrar')
        ->assertSessionHas('status', 'Confirme o seu e-mail para entrar. Enviamos um link para ana@exemplo.com.');
    $this->assertGuest();
    expect(areaUltimoLink('ana@exemplo.com', 'confirmar'))->toStartWith($this->h.'/entrar/');
});

it('depois de 5 tentativas erradas, nem a senha certa entra por um tempo', function () {
    $u = areaConta(['password' => Hash::make('segredo123')]);
    $u->forceFill(['email_verified_at' => now()])->save();
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])->post($this->h.'/entrar', ['email' => 'ana@exemplo.com', 'password' => 'errada123']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post($this->h.'/entrar', ['email' => 'ana@exemplo.com', 'password' => 'segredo123'])
        ->assertSessionHasErrors(['email' => 'Muitas tentativas. Espere alguns minutos e tente de novo.']);
    $this->assertGuest();
});

it('criar conta guarda a senha, não entra antes de confirmar o e-mail e manda o link', function () {
    // Uma senha só, com Mostrar, e o aceite numa frase sobre o botão (revisão do Vinícius, 10/12/2026).
    $r = $this->get($this->h.'/criar-conta')->assertOk()->assertSee('name="nome"', false)->assertSee('type="password"', false)
        ->assertSee('Ao continuar, você aceita os')->assertSee('aria-controls="senha"', false)
        ->assertDontSee('name="aceite_termos"', false)->assertDontSee('name="password_confirmation"', false);
    expect($r->getContent())->not->toContain('—');

    $this->post($this->h.'/criar-conta', ['nome' => 'Carla Dias', 'email' => 'Carla@Exemplo.com', 'password' => 'segredo123'])
        ->assertRedirect($this->h.'/entrar')->assertSessionHas('status', 'Enviamos um link para carla@exemplo.com. Abra o e-mail para confirmar a conta e entrar.');

    $u = User::where('email', 'carla@exemplo.com')->firstOrFail();
    expect($u->origem_cadastro)->toBe('ficha')->and($u->email_verified_at)->toBeNull()->and(Hash::check('segredo123', $u->password))->toBeTrue()
        ->and($u->ownedAccount()->exists())->toBeTrue()
        ->and($u->terms_accepted_at)->not->toBeNull()->and(ConsentLog::where('user_id', $u->id)->count())->toBeGreaterThan(0);
    $this->assertGuest();

    $url = areaUltimoLink('carla@exemplo.com', 'confirmar');
    $this->get($url)->assertOk()->assertSee('Confirmar e entrar')->assertSee('carla@exemplo.com');
    $this->assertGuest();
    $this->post($url)->assertRedirect($this->h.'/app/relatorios');
    $this->assertAuthenticatedAs($u);
    expect($u->fresh()->email_verified_at)->not->toBeNull();

    auth()->logout();
    $this->post($this->h.'/entrar', ['email' => 'carla@exemplo.com', 'password' => 'segredo123'])->assertRedirect($this->h.'/app/relatorios');
});

it('criar conta exige nome, e-mail e senha de 8 letras, sem pedir a senha duas vezes nem marcar caixa', function () {
    $this->post($this->h.'/criar-conta', ['nome' => '', 'email' => 'x', 'password' => 'curta'])
        ->assertSessionHasErrors(['nome', 'email', 'password'])->assertSessionDoesntHaveErrors(['aceite_termos']);
    expect(User::where('origem_cadastro', 'ficha')->count())->toBe(0);
});

it('criar conta com e-mail que já existe não troca a senha de ninguém e responde igual', function () {
    $ana = areaConta(['password' => Hash::make('antiga123')]);
    $od = User::factory()->create(['email' => 'od@exemplo.com', 'password' => Hash::make('antiga123')]);
    $corpo = fn (string $email) => ['nome' => 'Intruso', 'email' => $email, 'password' => 'nova12345', 'password_confirmation' => 'nova12345', 'aceite_termos' => '1'];

    $a = $this->post($this->h.'/criar-conta', $corpo('ana@exemplo.com'))->getSession()->get('status');
    $b = $this->post($this->h.'/criar-conta', $corpo('od@exemplo.com'))->getSession()->get('status');

    expect($a)->toBe('Enviamos um link para ana@exemplo.com. Abra o e-mail para confirmar a conta e entrar.')
        ->and($b)->toBe('Enviamos um link para od@exemplo.com. Abra o e-mail para confirmar a conta e entrar.')
        ->and(Hash::check('antiga123', $ana->fresh()->password))->toBeTrue()->and(Hash::check('antiga123', $od->fresh()->password))->toBeTrue()
        ->and($ana->fresh()->name)->not->toBe('Intruso');
    // A dona da conta da Ficha recebe o link de criar senha; a conta da OficialData não recebe nada.
    expect(areaUltimoLink('ana@exemplo.com', 'senha'))->toStartWith($this->h.'/senha/');
    Notification::assertNotSentTo($od, LinkEntrarFichaNotification::class);
});

it('esqueci a senha responde igual para qualquer e-mail e só manda link para conta da Ficha ativa', function () {
    areaConta();
    User::factory()->create(['email' => 'od@exemplo.com']);
    User::factory()->create(['email' => 'bloq@exemplo.com', 'origem_cadastro' => 'ficha', 'bloqueado_em' => now()]);
    User::factory()->create(['email' => 'adm@exemplo.com', 'origem_cadastro' => 'ficha', 'is_admin' => true]);

    $respostas = [];
    foreach (['ana@exemplo.com', 'od@exemplo.com', 'bloq@exemplo.com', 'adm@exemplo.com', 'ninguem@exemplo.com'] as $email) {
        $respostas[] = $this->post($this->h.'/senha', ['email' => $email])->assertRedirect($this->h.'/senha')->getSession()->get('status');
    }

    expect(array_unique($respostas))->toHaveCount(1);
    Notification::assertSentTimes(LinkEntrarFichaNotification::class, 1);
});

it('o link de senha: abrir não gasta; salvar a senha confirma o e-mail, entra e o link não vale de novo', function () {
    $u = areaConta();
    $url = areaLinkSenha($this);

    foreach ([1, 2] as $vez) {
        $r = $this->get($url)->assertOk()->assertSee('ana@exemplo.com')->assertSee('type="password"', false);
        expect($r->headers->get('Referrer-Policy'))->toBe('no-referrer');
    }
    $this->assertGuest();

    $this->post($url, ['password' => 'segredo123', 'password_confirmation' => 'segredo123'])->assertRedirect($this->h.'/app/relatorios');
    $this->assertAuthenticatedAs($u);
    expect(Hash::check('segredo123', $u->fresh()->password))->toBeTrue()->and($u->fresh()->email_verified_at)->not->toBeNull();

    auth()->logout();
    $this->post($url, ['password' => 'outra1234', 'password_confirmation' => 'outra1234'])->assertOk()->assertSee('Este link já foi usado ou venceu');
    expect(Hash::check('segredo123', $u->fresh()->password))->toBeTrue();
});

it('senha curta ou diferente da confirmação não gasta o link', function () {
    $u = areaConta();
    $url = areaLinkSenha($this);

    $this->post($url, ['password' => 'curta', 'password_confirmation' => 'curta'])->assertSessionHasErrors('password');
    $this->post($url, ['password' => 'segredo123', 'password_confirmation' => 'outra1234'])->assertSessionHasErrors('password');
    $this->assertGuest();
    $this->post($url, ['password' => 'segredo123', 'password_confirmation' => 'segredo123'])->assertRedirect($this->h.'/app/relatorios');
});

it('o link de um tipo não serve para o outro', function () {
    areaConta(['password' => Hash::make('segredo123')]);
    $senha = areaLinkSenha($this);
    $this->post($this->h.'/entrar', ['email' => 'ana@exemplo.com', 'password' => 'segredo123']);
    $confirmar = areaUltimoLink('ana@exemplo.com', 'confirmar');

    $nonceSenha = basename(parse_url($senha, PHP_URL_PATH));
    $nonceConfirmar = basename(parse_url($confirmar, PHP_URL_PATH));
    $servico = app(App\Services\Ficha\LoginFicha::class);
    expect($servico->quem($nonceSenha, 'confirmar'))->toBeNull()->and($servico->quem($nonceConfirmar, 'senha'))->toBeNull();
});

it('dois cliques ao mesmo tempo: quem chega depois não entra', function () {
    areaConta();
    $url = areaLinkSenha($this);
    $nonce = basename(parse_url($url, PHP_URL_PATH));
    // O outro clique marcou o uso entre a leitura e a marcação deste.
    Illuminate\Support\Facades\Cache::add('ficha-entrar-nonce:usado:'.$nonce, 1, 60);

    expect(app(App\Services\Ficha\LoginFicha::class)->consumir($nonce, 'senha'))->toBeNull();
});

it('a chave do link não se confunde com o freio por e-mail', function () {
    areaConta();
    $nonce = basename(parse_url(areaLinkSenha($this), PHP_URL_PATH));

    expect(Illuminate\Support\Facades\Cache::has('ficha-entrar:'.$nonce))->toBeFalse();
});

it('link vencido ou adulterado não serve', function () {
    $u = areaConta();
    $url = areaLinkSenha($this);
    $corpo = ['password' => 'segredo123', 'password_confirmation' => 'segredo123'];

    $this->post(preg_replace('/signature=[^&]+/', 'signature=0', $url), $corpo)->assertSee('Este link já foi usado ou venceu');
    $this->travel(31)->minutes();
    $this->get($url)->assertSee('Este link já foi usado ou venceu');
    $this->post($url, $corpo)->assertSee('Este link já foi usado ou venceu');
    $this->assertGuest();
    expect(Hash::check('segredo123', $u->fresh()->password))->toBeFalse();
});

it('entrar na área não cria cadastro de empresa própria com o documento digitado na compra', function () {
    $u = areaConta(['cpf' => '52998224725']);
    $this->actingAs($u)->get($this->h.'/app/relatorios')->assertOk();

    expect(App\Models\Cliente::where('user_id', $u->id)->count())->toBe(0);
});

it('quem já entrou e abre entrar ou criar conta vai direto para Meus relatórios', function () {
    $this->actingAs(areaConta());
    $this->get($this->h.'/entrar')->assertRedirect($this->h.'/app/relatorios');
    $this->get($this->h.'/criar-conta')->assertRedirect($this->h.'/app/relatorios');
});

it('Meus relatórios exige login e mostra só os pedidos da conta', function () {
    $u = areaConta();
    $outro = User::factory()->create(['origem_cadastro' => 'ficha']);
    $meu = areaPedido($u, '111');
    areaPedido($outro, '999');

    $this->get($this->h.'/app/relatorios')->assertRedirect($this->h.'/entrar');
    $r = $this->actingAs($u)->get($this->h.'/app/relatorios')->assertOk()->assertSee('Matrícula 111')->assertSee('Posso comprar?')->assertDontSee('Matrícula 999')
        ->assertSee('href="'.$this->h.'/app/relatorios/'.$meu->token.'"', false)->assertSee('noindex,nofollow', false);
    expect($r->headers->get('Cache-Control'))->toContain('no-store')->and($r->getContent())->not->toContain('—');
});

it('conta da OficialData logada não abre a área da Ficha', function () {
    $this->actingAs(User::factory()->create())->get($this->h.'/app/relatorios')->assertRedirect($this->h.'/entrar');
});

it('sair encerra a sessão', function () {
    $this->actingAs(areaConta())->post($this->h.'/app/sair')->assertRedirect($this->h.'/');
    $this->assertGuest();
});

it('com a venda desligada, entrar e conta não existem', function () {
    config(['app.ficha_compra' => false]);
    $this->get($this->h.'/entrar')->assertNotFound();
    $this->get($this->h.'/criar-conta')->assertNotFound();
    $this->get($this->h.'/senha')->assertNotFound();
    $this->get($this->h.'/app/relatorios')->assertNotFound();
    $this->get($this->h.'/')->assertDontSee('Entrar');
});

it('o menu mostra Entrar ou Minha conta', function () {
    $this->get($this->h.'/')->assertSee('href="'.$this->h.'/entrar"', false);
    $this->actingAs(areaConta())->get($this->h.'/')->assertSee('href="'.$this->h.'/app/relatorios"', false);
});

it('o e-mail do pedido feito sem conta ensina a criar a senha', function () {
    $u = areaConta();
    $mail = (new App\Notifications\Ficha\PedidoFichaCriadoNotification(areaPedido($u)))->toMail($u);

    expect($mail->viewData['texto'])->toContain('crie uma senha em '.$this->h.'/senha');
});

function areaDocumento(User $u, string $status, ?string $arquivo = null): FichaPedido
{
    return FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'documento-matricula', 'user_id' => $u->id, 'status' => $status,
        'dados' => ['tipo' => 'documento', 'documento' => 'matricula', 'imovel' => ['matricula' => '777', 'cartorio' => '2', 'municipio' => 'Campinas', 'uf' => 'SP'],
            'solicitante' => ['documento' => '52998224725', 'nome' => 'Ana']], 'valor' => 74.48, 'emolumento' => 44.10, 'arquivo_path' => $arquivo]);
}

it('documento pronto mostra Baixar, sem semáforo nem lista de antes de assinar', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    Illuminate\Support\Facades\Storage::disk('local')->put('ficha/pdfs/doc.pdf', '%PDF-1.4');
    $p = areaDocumento(areaConta(), FichaPedido::PRONTO, 'ficha/pdfs/doc.pdf');

    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()
        ->assertSee('Matrícula do imóvel')->assertSee('Matrícula 777')->assertSee('2º Registro de Imóveis de Campinas, SP')
        ->assertSee('Baixar o PDF')->assertSee('O documento do cartório está pronto.')
        ->assertDontSee('Antes de assinar')->assertDontSee('Nenhum impedimento')
        ->assertSee('href="'.$this->h.'/app/certidoes/matricula/pedir?uf=SP"', false);
    $this->get($this->h.'/pedidos/'.$p->token.'/documento')->assertOk();
});

it('documento em produção mostra o pedido ao cartório', function () {
    $p = areaDocumento(areaConta(), FichaPedido::EM_PRODUCAO);

    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()
        ->assertSeeInOrder(['Pedido ao cartório', 'O cartório está preparando o documento', 'Documento pronto'])
        ->assertSee('quando o documento ficar pronto')->assertDontSee('quando a ficha ficar pronta')
        ->assertSeeInOrder(['Documento', 'R$ 30,38', 'Taxa do cartório', 'R$ 44,10']);
    // O selo é o da lista de pedidos.
    expect(app(App\Support\Ficha\AreaFicha::class)->cartao($p)['selo'])->toBe('1 de 2');
});

it('certidão por tipo aberta mostra o nome da certidão, a matrícula e o cartório', function () {
    $p = FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'documento-outras-certidoes', 'user_id' => areaConta()->id,
        'status' => FichaPedido::EM_PRODUCAO, 'valor' => 97.47, 'emolumento' => 57.57, 'dados' => ['tipo' => 'documento', 'documento' => 'outras-certidoes',
            'certidao' => ['chave' => 'registradores_certidao_vintenaria', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => 1, 'pedido_por' => '4',
                'campos' => ['matricula' => '019.097'], 'finalidade' => '2'], 'cotacao' => 77]]);

    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('Certidão vintenária')->assertSee('Matrícula 019.097')
        ->assertSee('1º Registro de Imóveis de São Paulo, SP')->assertSee('Pedido ao cartório');
    expect(app(App\Support\Ficha\AreaFicha::class)->cartao($p)['pedirDeNovo'])->toBe($this->h.'/app/certidoes/outras-certidoes/pedir?uf=SP')
        ->and($p->descricao())->toBe('Certidão vintenária, matrícula 019.097, São Paulo, SP');
});

it('pesquisa qualificada aberta mostra a cidade e quantos cartórios foram pedidos', function () {
    $p = FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'documento-pesquisa-qualificada', 'user_id' => areaConta()->id,
        'status' => FichaPedido::EM_PRODUCAO, 'valor' => 45.14, 'emolumento' => 15.24, 'dados' => ['tipo' => 'documento', 'documento' => 'pesquisa-qualificada',
            'uf' => 'SP', 'pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Inventário do meu pai'],
            'qualificada' => ['municipio' => 'São Paulo', 'cartorios' => [1, 2]], 'cotacao' => 78]]);

    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('Pesquisa qualificada')->assertSee('Pesquisa em São Paulo, SP')
        ->assertSee('2 cartórios de registro de imóveis de São Paulo, SP');
    expect(app(App\Support\Ficha\AreaFicha::class)->cartao($p)['pedirDeNovo'])->toBe($this->h.'/app/certidoes/pesquisa-qualificada/pedir?uf=SP')
        ->and($p->descricao())->toBe('Pesquisa qualificada em São Paulo, SP, 2 cartórios');
});
