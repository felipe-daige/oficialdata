<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\TrialQualificacao;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function hojeAdmin(): User
{
    return User::factory()->create(['is_admin' => true]);
}

function hojeConta(string $nome = 'Escritório Novo'): array
{
    $dono = User::factory()->create(['name' => 'Dona '.$nome]);
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => $nome]);

    return [$dono, $conta];
}

function hojeTrial(string $status = TrialQualificacao::RESPONDIDO): TrialQualificacao
{
    [$dono, $conta] = hojeConta('Conta do Trial');

    return TrialQualificacao::create([
        'account_id' => $conta->id, 'user_id' => $dono->id, 'status' => $status, 'valor_formulario' => 0,
        'respostas' => ['area_atuacao' => ['advocacia'], 'resolver_agora' => 'Certidões dos clientes'],
    ]);
}

function hojePendurada(): ConsultaPendencia
{
    return ConsultaPendencia::create([
        'user_id' => User::factory()->create()->id, 'fonte' => 'cnd_federal',
        'status' => ConsultaPendencia::STATUS_AGUARDANDO, 'valor_retido' => 6,
    ]);
}

/** Trecho de HTML de um elemento pelo id (dialog da gaveta). */
function hojeTrecho(string $html, string $tag, string $id): string
{
    preg_match('/<'.$tag.'\b[^>]*id="'.preg_quote($id, '/').'".*?<\/'.$tag.'>/s', $html, $trecho);

    return $trecho[0] ?? '';
}

it('visitante vai para o login', function () {
    $this->get('/app/admin')->assertRedirect(route('login'));
});

it('quem não é admin recebe 403', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/app/admin')->assertForbidden();
});

it('Hoje abre em /app/admin para admin', function () {
    $this->actingAs(hojeAdmin())->get('/app/admin')
        ->assertOk()
        ->assertSee('Precisa de Você')
        ->assertSee('Consultas Hoje')
        ->assertSee('Contas Novas, 7 Dias')
        ->assertSee('Entrou Hoje')
        ->assertSee('Gasto com Provedores Hoje')
        ->assertSee('Clientes Novos')
        ->assertSee('href="'.url('/app/admin/fontes').'"', false);

    expect(route('app.admin.index'))->toBe(url('/app/admin'));
});

it('o bloco de números leva à auditoria de receita em Dinheiro', function () {
    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()->getContent();

    preg_match('/<section class="bloco" aria-label="Números do dia">.*?<\/section>/s', $html, $numeros);
    expect($numeros[0] ?? '')->toMatch('/<a\b[^>]*href="'.preg_quote(route('app.admin.dinheiro', ['gaveta' => 'receita']), '/').'"[^>]*>\s*Auditoria de Receita\s*<\/a>/');
});

it('fila zerada não aparece e tudo zerado mostra a frase de vazio', function () {
    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertSee('Nada esperando você agora')
        ->assertDontSee('Pedidos de Trial')
        ->assertDontSee('Consultas Penduradas')
        ->assertSee('Respondendo')
        ->getContent();

    expect($html)->not->toContain('<dialog')
        ->and($html)->not->toContain('—');
});

it('pedido de trial respondido vira linha com a gaveta de aprovação', function () {
    $q = hojeTrial();

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertSee('Pedidos de Trial')
        ->assertDontSee('Nada esperando você agora')
        ->assertSee('data-abrir="fila-qualificacoes"', false)
        ->getContent();

    $gaveta = hojeTrecho($html, 'dialog', 'fila-qualificacoes');
    expect($gaveta)->toContain('action="'.route('app.admin.qualificacoes.concluir', $q).'"')
        ->toContain('action="'.route('app.admin.qualificacoes.triar', $q).'"')
        ->toContain('name="_gaveta" value="fila-qualificacoes"')
        ->toContain('name="tipo"')
        ->toContain('name="status"')
        ->toContain('Conta do Trial')
        ->toContain('Advocacia')
        ->toContain('Certidões dos clientes')
        ->toContain('Aprovar Trial')
        ->toContain('Marcar Atendimento')
        ->and($html)->not->toContain('—');
});

it('pedido de trial mostra outros cadastros com o mesmo telefone ou documento e quem já teve trial', function () {
    $q = hojeTrial();
    $q->user->forceFill(['telefone' => '67999990000', 'cpf' => '52998224725'])->save();
    User::factory()->create(['name' => 'Gêmea', 'sobrenome' => 'Repetida', 'telefone' => '67999990000', 'trial_used' => true]);
    User::factory()->create(['name' => 'Prima', 'sobrenome' => 'Mesmo CPF', 'telefone' => '11911110000', 'cpf' => '52998224725', 'trial_used' => false]);
    User::factory()->create(['name' => 'Outra', 'sobrenome' => 'Pessoa', 'telefone' => '11922220000']);

    $gaveta = hojeTrecho($this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()->getContent(), 'dialog', 'fila-qualificacoes');

    preg_match('/<span class="chip rs[^"]*">\s*Mesmo Telefone\/CPF\/Documento:([^<]*)<\/span>/u', $gaveta, $chip);
    expect(trim($chip[1] ?? ''))->toContain('Gêmea Repetida (teve trial)')
        ->toContain('Prima Mesmo CPF')
        ->not->toContain('Prima Mesmo CPF (teve trial)')
        ->not->toContain('Outra Pessoa');
});

it('pedido de trial sem outro cadastro igual não ganha o aviso', function () {
    $q = hojeTrial();
    $q->user->forceFill(['telefone' => '67999990000', 'cpf' => null, 'cnpj' => null])->save();

    $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertDontSee('Mesmo Telefone/CPF/Documento');
});

it('aprovar o trial em Hoje pede confirmação com o plano e os dias', function () {
    $q = hojeTrial();
    $gaveta = hojeTrecho($this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()->getContent(), 'dialog', 'fila-qualificacoes');

    foreach (\App\Support\TrialOferta::concessiveis() as $tipo => $oferta) {
        $texto = 'Aprovar o trial do plano '.\App\Support\TrialOferta::planoNomeDe($tipo).' por '.$oferta['dias'].' dias, sem conceder saldo?';
        expect($gaveta)->toMatch('/<form\b[^>]*action="'.preg_quote(route('app.admin.qualificacoes.concluir', $q), '/').'"[^>]*data-confirmar="'.preg_quote(e($texto), '/').'"/');
    }
    // O admin.js segura o envio quando o confirm() é recusado.
    expect(file_get_contents(public_path('js/admin.js')))->toContain('data-confirmar')->toContain('confirm(');
});

it('pedido já concluído ou negado não entra na fila', function () {
    hojeTrial(TrialQualificacao::CONCLUIDO);

    $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertDontSee('Pedidos de Trial')
        ->assertSee('Nada esperando você agora');
});

it('consulta pendurada vira linha bloqueante com link para resolver', function () {
    hojePendurada();

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()->getContent();

    preg_match('/<div class="ln"[^>]*data-fila="pendencias-fontes".*?<\/a>\s*<\/div>/s', $html, $linha);
    expect($linha[0] ?? '')->toContain('Consultas Penduradas')
        ->toContain('class="chip rs"')
        ->toContain('href="'.e(route('app.admin.index', ['fila' => 'pendencias-fontes', 'detalhes' => 1])).'"')
        ->toContain('data-abrir="fila-pendencias-fontes"');

    $gaveta = hojeTrecho($html, 'dialog', 'fila-pendencias-fontes');
    expect($gaveta)->toContain(e(\App\Support\NomeFonte::de('cnd_federal')))
        ->toContain('R$'."\u{A0}".'6,00 retidos')
        ->toContain('Resolver')
        ->toContain('href="'.e(route('app.admin.index', ['fila' => 'pendencias-fontes', 'detalhes' => 1])).'"');
});

it('fila que não bloqueia leva chip âmbar', function () {
    hojeTrial();

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->getContent();

    preg_match('/<div class="ln"[^>]*data-fila="qualificacoes".*?<\/a>\s*<\/div>/s', $html, $linha);
    expect($linha[0] ?? '')->toContain('class="chip at"')
        ->not->toContain('class="chip rs"');
});

it('o número no menu é a quantidade de linhas da fila', function () {
    hojeTrial();
    hojePendurada();
    hojePendurada();

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()->getContent();

    preg_match('/<nav class="adm-rail".*?<\/nav>/s', $html, $rail);
    expect($rail[0])->toMatch('/<a\b[^>]*aria-current="page"[^>]*>(?:(?!<\/a>).)*Hoje\s*<span class="adm-n">2<\/span>/s');
});

it('pedido recente de cartório não vira linha nem conta no menu', function () {
    // Registro de todo pedido do RI Digital, guardado para recusar venda duplicada: ninguém age nele.
    \App\Models\CartorioDocumentoPedido::create([
        'documento' => 'registradores_matricula', 'user_id' => User::factory()->create()->id,
        'uf' => 'SP', 'municipio' => 'Taquaritinga', 'municipio_slug' => 'taquaritinga', 'cartorio' => 1,
        'matricula' => '12345', 'origem' => \App\Models\CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
        'observado_em' => now()->subDay(),
    ]);

    expect(app(\App\Services\Admin\ConsoleOperacao::class)->contagens())->toHaveKey('cartorio')
        ->and(app(\App\Services\Admin\FilaHoje::class)->linhas())->toBe([]);

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertSee('Nada esperando você agora')
        ->assertDontSee('data-fila="cartorio"', false)
        ->getContent();

    preg_match('/<nav class="adm-rail".*?<\/nav>/s', $html, $rail);
    expect($rail[0])->not->toContain('adm-n');
});

function hojeIntegracao(string $chave, string $nome, string $status, int $ordem = 1): \App\Models\IntegracaoStatus
{
    return \App\Models\IntegracaoStatus::create([
        'chave' => $chave, 'nome' => $nome, 'grupo' => \App\Models\IntegracaoStatus::GRUPO_CONSULTAS,
        'ordem' => $ordem, 'status' => $status, 'origem' => \App\Models\IntegracaoStatus::ORIGEM_AUTO,
    ]);
}

it('integração quebrada vira linha e a gaveta lista só ela, sem a pausada por env', function () {
    hojeIntegracao('teste_quebrada', 'Robô Quebrado', \App\Models\IntegracaoStatus::STATUS_FORA, 1);
    hojeIntegracao('teste_pausada', 'Fonte Pausada de Propósito', \App\Models\IntegracaoStatus::STATUS_OPERACIONAL, 2);
    config(['consultas.fontes_pausadas' => ['teste_pausada']]);

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()->getContent();

    preg_match('/<div class="ln"[^>]*data-fila="fontes".*?<\/a>\s*<\/div>/s', $html, $linha);
    expect($linha[0] ?? '')->toContain('Integrações com Problema')
        ->toContain('<span class="chip rs">1</span>')
        ->toContain('data-abrir="fila-fontes"');

    $gaveta = hojeTrecho($html, 'dialog', 'fila-fontes');
    expect($gaveta)->toContain('Robô Quebrado')
        ->toContain('>Fora</span>')
        ->not->toContain('Fonte Pausada de Propósito');
});

it('fonte pausada por env não acende Hoje nem o número do menu, mas segue no console antigo', function () {
    hojeIntegracao('teste_pausada', 'Fonte Pausada de Propósito', \App\Models\IntegracaoStatus::STATUS_OPERACIONAL);
    config(['consultas.fontes_pausadas' => ['teste_pausada']]);

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertSee('Nada esperando você agora')
        ->assertDontSee('data-fila="fontes"', false)
        ->assertDontSee('id="fila-fontes"', false)
        ->assertDontSee('Fonte Pausada de Propósito')
        ->assertSee('Respondendo')
        ->getContent();

    preg_match('/<nav class="adm-rail".*?<\/nav>/s', $html, $rail);
    expect($rail[0])->not->toContain('adm-n');
    // O console antigo continua mostrando a pausa: a contagem dele não mudou.
    expect(app(\App\Services\Admin\FilaOperacionalService::class)->contagens()['fontes'])->toBe(1);
});

it('clientes novos levam à ficha nova do dono', function () {
    [$dono] = hojeConta('Imobiliária Recente');

    $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertSee('Imobiliária Recente')
        ->assertSee('Gratuito')
        ->assertSee('href="'.url('/app/admin/clientes/'.$dono->id).'"', false);
});

it('conta de admin não entra em clientes novos nem nas contas da semana', function () {
    $admin = hojeAdmin();
    Account::create(['owner_user_id' => $admin->id, 'nome' => 'Conta Interna da Casa']);

    $html = $this->actingAs($admin)->get('/app/admin')->assertOk()
        ->assertDontSee('Conta Interna da Casa')
        ->assertSee('Nenhuma conta de cliente ainda.')
        ->getContent();

    expect($html)->toMatch('/Contas Novas, 7 Dias<\/span>\s*<span class="big">0<\/span>/');
});

it('?fila=qualificacoes abre a gaveta do trial', function () {
    hojeTrial();

    $this->actingAs(hojeAdmin())->get('/app/admin?fila=qualificacoes')->assertOk()
        ->assertSee('data-gaveta-aberta="fila-qualificacoes"', false);
});

it('?fila de uma fila vazia ou inexistente não abre gaveta', function () {
    $admin = hojeAdmin();

    $this->actingAs($admin)->get('/app/admin?fila=qualificacoes')->assertOk()
        ->assertDontSee('data-gaveta-aberta', false);
    $this->actingAs($admin)->get('/app/admin?fila=nao-existe')->assertOk()
        ->assertDontSee('data-gaveta-aberta', false);
});

it('consultas hoje contam o dia de São Paulo, não o dia em UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'America/Sao_Paulo'));
    $dono = User::factory()->create();
    // 23h30 de 23/12 em São Paulo (já é 24/12 em UTC) e 01h00 de 24/12 em São Paulo.
    foreach (['2026-12-24 02:30:00', '2026-12-24 04:00:00'] as $instanteUtc) {
        $lote = ConsultaLote::create([
            'user_id' => $dono->id, 'status' => 'concluido', 'total_participantes' => 1,
            'creditos_cobrados' => 0, 'tab_id' => 'hoje-'.$instanteUtc, 'fontes_selecionadas' => ['cadastro'],
        ]);
        $lote->forceFill(['created_at' => $instanteUtc])->saveQuietly();
    }

    $html = $this->actingAs(hojeAdmin())->get('/app/admin')->assertOk()
        ->assertSee('Quinta, 24 de dezembro')
        ->getContent();

    expect($html)->toMatch('/Consultas Hoje<\/span>\s*<span class="big">1<\/span>/');
});

it('a navegação SPA do console antigo recebe sinal para recarregar a página inteira', function () {
    $this->actingAs(hojeAdmin())
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/admin')
        ->assertStatus(409);
});
