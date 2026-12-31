<?php

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\CertificadoDigital;
use App\Models\Cliente;
use App\Models\OabMonitorada;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Models\VigilanciaParte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** O que o Estúdio ainda mandava para as telas antigas e agora resolve nas próprias gavetas. */
uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake([VarrerVigilanciasParteJob::class]);
    $this->user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->user);
});

function pfxDeTeste(string $cn, string $senha): UploadedFile
{
    $chave = openssl_pkey_new(['private_key_bits' => 2048]);
    $certificado = openssl_csr_sign(openssl_csr_new(['commonName' => $cn], $chave), null, $chave, 200);
    openssl_pkcs12_export($certificado, $pfx, $chave, $senha);

    return UploadedFile::fake()->createWithContent('empresa.pfx', $pfx);
}

it('envia, mostra e remove o certificado em JSON, sem devolver a senha', function () {
    Storage::fake('local');
    $empresa = $this->user->empresaPropria() ?? Cliente::create(['user_id' => $this->user->id, 'nome' => 'Horizonte', 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'is_empresa_propria' => true]);
    $empresa->update(['documento' => '11222333000181', 'tipo_pessoa' => 'PJ']);
    $url = '/app/minha-empresa/certificado';
    $json = ['Accept' => 'application/json'];

    $this->post($url, ['certificado' => UploadedFile::fake()->createWithContent('a.txt', 'x'), 'senha' => 's3gredo'], $json)
        ->assertStatus(422)->assertJsonPath('errors.certificado', fn ($e) => str_contains(is_array($e) ? $e[0] : $e, '.pfx ou .p12'));
    $this->post($url, ['certificado' => pfxDeTeste('HORIZONTE LTDA:11222333000181', 's3gredo'), 'senha' => 'errada'], $json)
        ->assertStatus(422)->assertDontSee('errada');
    expect(CertificadoDigital::count())->toBe(0);

    $this->post($url, ['certificado' => pfxDeTeste('HORIZONTE LTDA:11222333000181', 's3gredo'), 'senha' => 's3gredo'], $json)
        ->assertOk()->assertJsonPath('message', 'Certificado digital salvo.');
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()
        ->assertJsonPath('certificado.cnpj', '11.222.333/0001-81')->assertJsonPath('certificado.titular', 'HORIZONTE LTDA')
        ->assertDontSee('s3gredo')->assertDontSee('.pfx');

    $this->deleteJson($url)->assertOk()->assertJsonPath('message', 'Certificado removido.');
    expect(CertificadoDigital::count())->toBe(0);
});

it('a tela antiga do certificado continua voltando com o erro', function () {
    $this->from('/app/minha-empresa')->post('/app/minha-empresa/certificado', ['certificado' => UploadedFile::fake()->createWithContent('a.txt', 'x'), 'senha' => 's3gredo'])
        ->assertRedirect('/app/minha-empresa')->assertSessionHasErrors('certificado')->assertSessionMissing('_old_input.senha');
});

it('abre a parte vigiada com o motivo da pausa e o preço de cada frequência, só para o dono', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true, 'consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau']]);
    $parte = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Aurora', 'razao_social' => 'Aurora', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $v = VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $parte->id, 'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 2, 'frequencia_dias' => 7]);

    $r = $this->getJson('/app/vigilancia/'.$v->id)->assertOk()->assertJsonPath('parte', 'Aurora')->assertJsonPath('destino', 'TJSP, 1º Grau')
        ->assertJsonPath('documento', '00.000.000/0001-91')->assertJsonPath('situacao', 'Ativa')->assertJsonPath('frequencia_dias', 7);
    expect(collect($r->json('frequencias'))->pluck('dias'))->toContain(7)
        ->and(collect($r->json('frequencias'))->every(fn ($f) => is_numeric($f['preco']) && $f['nome'] !== ''))->toBeTrue();

    $v->update(['pausada_motivo' => 'saldo']);
    $this->getJson('/app/vigilancia/'.$v->id)->assertJsonPath('situacao', 'Pausada')->assertJsonPath('aviso', fn ($a) => str_contains($a, 'saldo insuficiente'));
    $v->update(['status' => VigilanciaParte::STATUS_CANCELADA]);
    $this->getJson('/app/vigilancia/'.$v->id)->assertNotFound();

    $v->update(['status' => 'ativa']);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson('/app/vigilancia/'.$v->id)->assertNotFound();
});

it('abre a inscrição com os estados e o que cada um entrega, só para o dono', function () {
    $oab = OabMonitorada::create(['user_id' => $this->user->id, 'numero' => '117177', 'uf' => 'SP', 'titular_nome' => 'FULANO DE TAL', 'estados' => ['SP', 'BA']]);

    $r = $this->getJson('/app/oab/'.$oab->id)->assertOk()->assertJsonPath('inscricao', 'OAB/SP 117177')->assertJsonPath('titular', 'FULANO DE TAL')
        ->assertJsonPath('estados', ['SP', 'BA'])->assertJsonPath('processos', 0)->assertJsonPath('acompanhados', 0);
    $ufs = collect($r->json('regioes'))->flatMap(fn ($r) => array_keys($r));
    expect($ufs)->toHaveCount(27)->and($ufs->diff(array_keys($r->json('cobertura'))))->toBeEmpty();

    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson('/app/oab/'.$oab->id)->assertNotFound();
});

it('traz mais linhas do extrato quando pedidas', function () {
    foreach (range(1, 8) as $i) {
        SaldoTransacao::create(['user_id' => $this->user->id, 'type' => 'manual_add', 'amount' => $i, 'balance_after' => $i, 'description' => 'Linha '.$i]);
    }
    $url = '/app/investigacao/estudio/conta/saldo';
    $this->getJson($url)->assertOk()->assertJsonCount(5, 'extrato')->assertJsonPath('ha_mais', true);
    $this->getJson($url.'?linhas=25')->assertOk()->assertJsonCount(8, 'extrato')->assertJsonPath('ha_mais', false);
    $this->getJson($url.'?linhas=9999')->assertStatus(422);
});

it('nenhuma tela do Estúdio aponta para as telas antigas já trazidas', function () {
    $arquivos = [...glob(public_path('js/estudio*.js')), ...glob(resource_path('views/autenticado/investigacao/*studio*.blade.php')),
        resource_path('views/autenticado/investigacao/monitoramento.blade.php'), resource_path('views/autenticado/investigacao/_detalhes-monitoramento.blade.php'),
        resource_path('views/autenticado/investigacao/documentos.blade.php')];
    $antigas = '~href=\\\\?["\']/app/(?:vigilancia|oab|minha-empresa|saldo|arquivos|investigacao/\$\{[^}]*\})["\']|antiga=1|, "/app/(?:minha-empresa|saldo)"\)|app\.monitoramento\.painel|app\.arquivos\.index~';
    foreach ($arquivos as $arquivo) {
        expect(preg_match($antigas, file_get_contents($arquivo), $achado))->toBe(0, basename($arquivo).': '.($achado[0] ?? ''));
    }
});

it('declara a versão de todo módulo interno antes do primeiro módulo, no Estúdio e nas telas do sistema', function (string $rota) {
    $html = $this->get($rota)->assertOk()->getContent();
    preg_match('#<script type="importmap">(.*?)</script>#s', $html, $mapa);
    $versoes = json_decode($mapa[1], true, flags: JSON_THROW_ON_ERROR)['imports'];
    foreach (['estudio-alvo-ui', 'estudio-alvo-guardar', 'estudio-ficha-nome'] as $modulo) {
        expect($versoes["/js/$modulo.js"])->toBe("/js/$modulo.js?v=".filemtime(public_path("js/$modulo.js")));
    }
    expect(strpos($html, 'type="importmap"'))->toBeLessThan(strpos($html, 'type="module"') ?: PHP_INT_MAX);
})->with(['/app/investigacao/estudio', '/app/processos/studio', '/app/tarefas?estudio=1', '/app/relatorios']);
