<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use App\Support\Onr\AnexosOnr;
use App\Support\Onr\CertidoesRiTipo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    config([
        'consultas.registradores.certidoes_tipo.habilitado' => true,
        'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1,
    ]);
});

function usDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function usPdf(string $nome = 'requerimento.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
}

function usDados(array $anexos): array
{
    return ['produto' => 'registradores_certidao_usucapiao', 'uf' => 'sc', 'municipio' => 'Florianópolis', 'cartorio' => 1,
        'pedido_por' => '13', 'campos' => ['anexos' => $anexos]];
}

it('usucapião nasce fechada: card em breve e cotação recusada', function () {
    // A trava do código (a produção abriu pelo `.env` em 05/12/2026, que o app-test herda).
    config(['consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao']]);
    $u = usDono();
    $token = AnexosOnr::guardar($u, usPdf())['token'];
    expect(CertidoesRiTipo::aberta('registradores_certidao_usucapiao'))->toBeFalse()
        ->and(app(\App\Services\Consultas\FonteRegistry::class)->get('registradores_certidao_usucapiao')?->pronta())->toBeFalse();
    expect(fn () => app(T::class)->pedirCotacao($u, usDados(['requerimento' => $token])))->toThrow(ValidationException::class);
    expect(CertidaoPedido::count())->toBe(0);
});

it('anexo: a tela guarda PDF ou JPG da conta e recusa o que não é', function () {
    config(['consultas.registradores.certidoes_tipo.fechadas' => []]);
    $u = usDono();
    $r = $this->actingAs($u)->post('/app/consultas/certidoes-imovel/anexos', ['arquivo' => usPdf()], ['Accept' => 'application/json'])
        ->assertOk()->json();
    expect($r['token'])->toMatch('/^[0-9a-f-]{36}$/')->and($r['nome'])->toBe('requerimento.pdf');
    Storage::disk('local')->assertExists('anexos-onr/'.$u->id.'/'.$r['token'].'.pdf');

    $jpg = UploadedFile::fake()->createWithContent('planta.jpg', "\xFF\xD8\xFF\xE0".str_repeat('x', 20));
    $this->actingAs($u)->post('/app/consultas/certidoes-imovel/anexos', ['arquivo' => $jpg], ['Accept' => 'application/json'])->assertOk();

    $falso = UploadedFile::fake()->createWithContent('requerimento.pdf', '<html>não é pdf</html>');
    $this->actingAs($u)->post('/app/consultas/certidoes-imovel/anexos', ['arquivo' => $falso], ['Accept' => 'application/json'])->assertStatus(422);
    $exe = UploadedFile::fake()->createWithContent('x.exe', "%PDF-1.4\n%%EOF");
    $this->actingAs($u)->post('/app/consultas/certidoes-imovel/anexos', ['arquivo' => $exe], ['Accept' => 'application/json'])->assertStatus(422);
});

it('cotação troca o código do anexo pelo arquivo e o hash; código de outra conta, desconhecido ou caixa inventada é recusado', function () {
    config(['consultas.registradores.certidoes_tipo.fechadas' => []]);
    $a = usDono();
    $b = usDono();
    $token = AnexosOnr::guardar($a, usPdf())['token'];

    $p = app(T::class)->pedirCotacao($a, usDados(['requerimento' => $token]));
    $anexo = $p->alvo_contexto['campos']['anexos']['requerimento'];
    expect($anexo['arquivo'])->toBe('anexos-onr/'.$a->id.'/'.$token.'.pdf')
        ->and($anexo['sha256'])->toBe(hash('sha256', Storage::disk('local')->get($anexo['arquivo'])))
        ->and($anexo['nome'])->toBe('requerimento.pdf');

    foreach ([[$b, ['requerimento' => $token]], [$a, ['requerimento' => '0b6f2c1e-4c3a-4f7e-9a2b-1c2d3e4f5a6b']], [$a, ['outra' => $token]], [$a, []]] as [$quem, $anexos]) {
        expect(fn () => app(T::class)->pedirCotacao($quem, usDados($anexos)))->toThrow(ValidationException::class);
    }
    expect(CertidaoPedido::count())->toBe(1);
});

it('a tela manda anexos e quesitos longos pela rota da cotação', function () {
    config(['consultas.registradores.certidoes_tipo.fechadas' => []]);
    $u = usDono();
    $token = AnexosOnr::guardar($u, usPdf())['token'];
    $this->actingAs($u)->postJson('/app/consultas/certidoes-imovel', usDados(['requerimento' => $token]))->assertOk();

    $quesitos = str_repeat('Constam ônus reais sobre o imóvel? ', 20);
    $this->actingAs($u)->postJson('/app/consultas/certidoes-imovel', ['produto' => 'registradores_certidao_quesitos', 'uf' => 'sc',
        'municipio' => 'Florianópolis', 'cartorio' => 1, 'pedido_por' => '4', 'campos' => ['matricula' => '1000', 'quesitos' => $quesitos]])->assertOk();
    expect(CertidaoPedido::where('tipo', 'registradores_certidao_quesitos')->first()->alvo_contexto['campos']['quesitos'])->toBe(trim($quesitos));
});
