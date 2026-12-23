<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
});

it('lista apenas uploads e comprovantes do usuário autenticado', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    Storage::disk('local')->put("arquivos/{$user->id}/2026/07/01ABC/relatorio.pdf", '%PDF-user');
    Storage::disk('local')->put("comprovantes/{$user->id}/2026/07/01DEF.pdf", '%PDF-comprovante');
    Storage::disk('local')->put("arquivos/{$outro->id}/2026/07/01XYZ/segredo.pdf", '%PDF-outro');

    $this->actingAs($user)
        ->get(route('app.arquivos.index'))
        ->assertOk()
        ->assertSee('Meus Arquivos')
        ->assertSee('relatorio.pdf')
        ->assertSee('Comprovante PDF')
        ->assertDontSee('segredo.pdf')
        ->assertSee('2 resultado(s)');
});

it('identifica o conteúdo só dos itens visíveis da central clássica', function () {
    $user = User::factory()->create();
    $real = Storage::disk('local');
    foreach (range(1, 21) as $i) {
        $real->put("arquivos/{$user->id}/contrato-$i.txt", 'Teste de conteúdo');
    }
    $disco = Mockery::mock($real);
    $disco->shouldReceive('mimeType')->once()->andReturn('text/plain');
    Storage::shouldReceive('disk')->with('local')->andReturn($disco);

    $this->actingAs($user)->get('/app/arquivos?page=2')->assertOk()->assertSee('text/plain');
});

it('localiza o arquivo diretamente sem listar os vizinhos', function () {
    $user = User::factory()->create();
    $path = "arquivos/{$user->id}/contrato.pdf";
    $real = Storage::disk('local');
    $real->put($path, '%PDF-1.7');
    $disco = Mockery::mock($real);
    $disco->shouldNotReceive('allFiles');
    $disco->shouldNotReceive('listContents');
    Storage::shouldReceive('disk')->with('local')->andReturn($disco);

    $id = app(ArquivoUsuarioService::class)->identificador($path);
    $this->actingAs($user)->get(route('app.arquivos.preview', $id))->assertOk();
    $this->get(route('app.arquivos.download', $id))->assertDownload('contrato.pdf');
});

it('recusa caminhos alternativos e links para anexos privados mesmo dentro da conta', function () {
    $user = User::factory()->create();
    $raiz = "arquivos/{$user->id}";
    $disco = Storage::disk('local');
    $disco->put("$raiz/mensagens-privadas/reservado.pdf", '%PDF');
    $disco->put("$raiz/arquivo.pdf", '%PDF');
    $this->actingAs($user);
    $servico = app(ArquivoUsuarioService::class);
    foreach ([
        "$raiz/./mensagens-privadas/reservado.pdf",
        "$raiz//mensagens-privadas/reservado.pdf",
        "$raiz/./arquivo.pdf",
        "$raiz/mensagens-privadas",
        "$raiz/arquivo.pdf\0",
    ] as $path) {
        expect($servico->localizar($user, $servico->identificador($path)))->toBeNull();
    }

    symlink($disco->path("$raiz/mensagens-privadas"), $disco->path("$raiz/atalho"));
    $id = $servico->identificador("$raiz/atalho/reservado.pdf");
    $this->get(route('app.arquivos.preview', $id))->assertNotFound();
    $this->get(route('app.arquivos.download', $id))->assertNotFound();
});

it('aceita upload privado e permite download pelo dono', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('app.arquivos.store'), [
            'arquivos' => [UploadedFile::fake()->create('relatório fiscal.pdf', 20, 'application/pdf')],
        ])
        ->assertRedirect(route('app.arquivos.index'))
        ->assertSessionHas('success');

    $path = collect(Storage::disk('local')->allFiles("arquivos/{$user->id}"))->sole();
    expect($path)->toContain("arquivos/{$user->id}/")
        ->and(basename($path))->toBe('relatório fiscal.pdf');

    $id = app(ArquivoUsuarioService::class)->identificador($path);
    $this->actingAs($user)
        ->get(route('app.arquivos.download', $id))
        ->assertOk()
        // Symfony translitera o fallback ASCII do Content-Disposition.
        ->assertDownload('relatorio fiscal.pdf');
});

it('bloqueia formato não permitido', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('app.arquivos.index'))
        ->post(route('app.arquivos.store'), [
            'arquivos' => [UploadedFile::fake()->create('programa.exe', 10, 'application/octet-stream')],
        ])
        ->assertRedirect(route('app.arquivos.index'))
        ->assertSessionHasErrors('arquivos.0');

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('recusa o lote inteiro quando ultrapassa a quota do plano', function () {
    $free = SubscriptionPlan::where('codigo', 'free')->firstOrFail();
    $free->capabilities = array_merge($free->capabilities ?? [], ['armazenamento_mb' => 1]);
    $free->save();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('app.arquivos.store'), [
            'arquivos' => [UploadedFile::fake()->create('grande.pdf', 2 * 1024, 'application/pdf')],
        ])
        ->assertSessionHasErrors('arquivos');

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('não permite baixar arquivo de outra conta mesmo com identificador válido', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $path = "arquivos/{$dono->id}/2026/07/01ABC/documento.pdf";
    Storage::disk('local')->put($path, '%PDF');
    $id = app(ArquivoUsuarioService::class)->identificador($path);

    $this->actingAs($intruso)
        ->get(route('app.arquivos.download', $id))
        ->assertNotFound();
});

/*
 * Até 2026-08-22 o comprovante era intocável "para preservar a trilha fiscal". A trava caiu porque
 * quem paga pelo espaço é o cliente: uma matrícula digitalizada de 47 MB come 19% da cota do plano
 * Free, e ele não tinha como fazer nada a respeito. A trilha continua de pé pela LÁPIDE — só a
 * importação segue fora, porque ela é linha de banco e se exclui na tela dela.
 */
it('exclui upload e comprovante', function () {
    $user = User::factory()->create();
    $upload = "arquivos/{$user->id}/2026/07/01ABC/apagar.pdf";
    $comprovante = "comprovantes/{$user->id}/2026/07/01DEF.pdf";
    Storage::disk('local')->put($upload, '%PDF-upload');
    Storage::disk('local')->put($comprovante, '%PDF-comprovante');
    $service = app(ArquivoUsuarioService::class);

    $this->actingAs($user)
        ->delete(route('app.arquivos.destroy', $service->identificador($upload)))
        ->assertRedirect(route('app.arquivos.index'));
    Storage::disk('local')->assertMissing($upload);

    $this->actingAs($user)
        ->delete(route('app.arquivos.destroy', $service->identificador($comprovante)))
        ->assertRedirect(route('app.arquivos.index'));
    Storage::disk('local')->assertMissing($comprovante);
});

/*
 * 🔴 O arquivo some, o registro de que ele existiu NÃO.
 *
 * Sem a lápide, "eu apaguei" e "nunca existiu" viram a mesma coisa diante de uma auditoria — e é
 * exatamente por isso que a exclusão ficou travada por tanto tempo. O card também para de oferecer
 * o documento: se `comprovante_arquivo` apenas ficasse nulo, `comprovanteUrl()` cairia de volta na
 * URL da origem e ressuscitaria no card o arquivo que o cliente acabou de apagar.
 */
it('exclusão de comprovante deixa lápide na consulta e apaga o botão do card', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/08/Registradores Matricula 01540022838__01ABC.pdf";
    Storage::disk('local')->put($path, '%PDF-matricula');

    (new Database\Seeders\MonitoramentoPlanoSeeder)->run();
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => \App\Models\MonitoramentoPlano::firstOrFail()->id,
        'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-lapide',
    ]);
    $resultado = \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'consultas_realizadas' => ['registradores_matricula'],
            'registradores_matricula' => [
                'status_consulta' => 'SUCESSO',
                'comprovante' => 'https://origem.test/matricula.pdf',
                'comprovante_arquivo' => $path,
            ],
        ],
    ]);

    $this->actingAs($user)
        ->delete(route('app.arquivos.destroy', app(ArquivoUsuarioService::class)->identificador($path)))
        ->assertRedirect(route('app.arquivos.index'));

    Storage::disk('local')->assertMissing($path);

    $bloco = $resultado->fresh()->resultado_dados['registradores_matricula'];
    expect($bloco['comprovante_arquivo'])->toBeNull()
        ->and($bloco['comprovante_excluido_em'])->not->toBeEmpty()
        ->and($bloco['comprovante_excluido_por'])->toBe($user->id);

    $card = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado->fresh())[0];
    expect($card['comprovante_url'])->toBeNull()
        ->and($card['comprovante_excluido'])->toContain('Arquivo excluído');
});

/*
 * 🔴 AVISO, não gate. A etapa 3 de `/app/consultas` mostra o uso do armazenamento antes da compra
 * para o cliente poder liberar espaço ou contratar mais ANTES de gastar. O que ele comprar entra no
 * disco de qualquer jeito: cota é limite de PLANO, documento é COMPRA, e recusar a gravação por
 * espaço empurraria o cliente para a URL da origem, que expira em 7 dias.
 *
 * O número é cacheado porque varrer o disco não pertence ao caminho crítico de quem só quer
 * executar uma consulta — mas some do cache quando o próprio usuário mexe no que ele mede. Apagar
 * arquivo para calar o aviso e o aviso continuar lá é a plataforma dizendo que ele não conseguiu.
 */
it('uso aproximado é cacheado e some do cache quando o usuário apaga arquivo', function () {
    $user = User::factory()->create();
    $path = "arquivos/{$user->id}/2026/08/01ABC/pesado.pdf";
    Storage::disk('local')->put($path, str_repeat('A', 4096));

    $service = app(ArquivoUsuarioService::class);
    $antes = $service->usoAproximado($user);
    // Percentual não serve de sonda aqui: 4 KB contra a cota de 250 MB do Free arredonda para 0,0%.
    // O que prova o cache é o número FORMATADO, que muda de "4 KB" para "0 B".
    expect($antes['ilimitado'])->toBeFalse()
        ->and($antes['usado_formatado'])->not->toBe('0 B');

    // Segunda chamada vem do cache: apagar por fora do serviço não muda o número.
    Storage::disk('local')->delete($path);
    expect($service->usoAproximado($user))->toBe($antes);

    // Pela central, sim: a exclusão esquece o cache e o próximo aviso já reflete o espaço liberado.
    Storage::disk('local')->put($path, str_repeat('A', 4096));
    $service->usoAproximado($user);
    $service->excluir($user, $service->identificador($path));

    expect($service->usoAproximado($user)['usado_formatado'])->toBe('0 B');
});

it('nomeia comprovante pelo rótulo arquivado e formata o CNPJ', function () {
    $user = User::factory()->create();
    Storage::disk('local')->put(
        "comprovantes/{$user->id}/2026/07/CND Federal 04252011000110__01JABCDEF.html",
        '<html></html>',
    );
    Storage::disk('local')->put("comprovantes/{$user->id}/2026/07/01DEF.pdf", '%PDF-legado');

    $this->actingAs($user)
        ->get(route('app.arquivos.index'))
        ->assertOk()
        ->assertSee('CND Federal 04.252.011/0001-10')
        ->assertSee('Comprovante PDF');
});

it('baixa comprovante rotulado com nome amigável e extensão', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/07/CNDT 04252011000110__01JABCDEF.html";
    Storage::disk('local')->put($path, '<html></html>');
    $id = app(ArquivoUsuarioService::class)->identificador($path);

    $this->actingAs($user)
        ->get(route('app.arquivos.download', $id))
        ->assertOk()
        ->assertDownload('CNDT 04.252.011-0001-10.html');
});

it('serve preview de HTML sandboxed e de XML como texto plano', function () {
    $user = User::factory()->create();
    $html = "comprovantes/{$user->id}/2026/07/CND Federal 04252011000110__01JHTML.html";
    $xml = "comprovantes/{$user->id}/2026/07/NF-e CHAVE - XML__01JXML.xml";
    Storage::disk('local')->put($html, '<html><body>certidão</body></html>');
    Storage::disk('local')->put($xml, '<?xml version="1.0"?><nfe/>');
    $service = app(ArquivoUsuarioService::class);

    $resposta = $this->actingAs($user)
        ->get(route('app.arquivos.preview', $service->identificador($html)))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('Content-Security-Policy', 'sandbox')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        // Preview responde por FAIXA (BinaryFileResponse), não por stream: o visualizador
        // de PDF do iOS pede `Range` e um StreamedResponse fazia o preview abrir em branco
        // no celular. `Accept-Ranges` é o que prova que a resposta não voltou a ser stream.
        ->assertHeader('Accept-Ranges', 'bytes');
    expect($resposta->baseResponse->getFile()->getContent())->toContain('certidão');

    $this->actingAs($user)
        ->get(route('app.arquivos.preview', $service->identificador($xml)))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});

it('nega preview de formato não visualizável e de arquivo alheio', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $zip = "arquivos/{$dono->id}/2026/07/01JZIP/backup.zip";
    $pdf = "arquivos/{$dono->id}/2026/07/01JPDF/laudo.pdf";
    Storage::disk('local')->put($zip, 'PK');
    Storage::disk('local')->put($pdf, '%PDF-1.7');
    $service = app(ArquivoUsuarioService::class);

    $this->actingAs($dono)
        ->get(route('app.arquivos.preview', $service->identificador($zip)))
        ->assertNotFound();

    $this->actingAs($intruso)
        ->get(route('app.arquivos.preview', $service->identificador($pdf)))
        ->assertNotFound();

    $this->actingAs($dono)
        ->get(route('app.arquivos.preview', $service->identificador($pdf)))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('listagem oferece preview só para formatos visualizáveis', function () {
    $user = User::factory()->create();
    Storage::disk('local')->put("comprovantes/{$user->id}/2026/07/CNDT 04252011000110__01JV.html", '<html></html>');
    Storage::disk('local')->put("arquivos/{$user->id}/2026/07/01JZ/backup.zip", 'PK');

    $resposta = $this->actingAs($user)
        ->get(route('app.arquivos.index'))
        ->assertOk();

    $html = $resposta->getContent();
    expect(substr_count($html, 'data-preview-url'))->toBeGreaterThanOrEqual(1)
        ->and(str_contains($html, 'backup.zip'))->toBeTrue();
    // zip não ganha atributo de preview em nenhuma linha
    preg_match_all('/data-preview-url="([^"]+)"/', $html, $m);
    foreach ($m[1] as $url) {
        expect($url)->not->toContain('backup');
    }
});

it('linka comprovante ao histórico de origem quando existe referência', function () {
    $user = User::factory()->create();

    // Comprovante de consulta CNPJ → lote de consulta.
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 2,
        'tab_id' => 'tab-hist',
    ]);
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id,
        'nome' => 'Empresa Alvo Ltda',
        'documento' => '04252011000110',
    ]);
    $pathConsulta = "comprovantes/{$user->id}/2026/07/CND Federal 04252011000110__01JHIST1.pdf";
    Storage::disk('local')->put($pathConsulta, '%PDF');
    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['cnd_federal' => ['comprovante_arquivo' => $pathConsulta]],
    ]);

    // Comprovante órfão → sem link.
    Storage::disk('local')->put("comprovantes/{$user->id}/2026/07/01JORFAO.html", '<html></html>');

    $service = app(ArquivoUsuarioService::class);
    $arquivos = $service->listar($user)->keyBy('path');

    expect($arquivos[$pathConsulta]['historico_url'])
        // Deep-link por FONTE: uma consulta entrega um arquivo por fonte, e todos apontavam para
        // o topo da mesma tela.
        ->toBe(route('app.consulta.lote.show', $lote->id).'?fonte=cnd_federal')
        ->and($arquivos[$pathConsulta]['origem_ref'])->toBe('Consulta #'.$lote->id.' · '.config('consultas.fonte_nome.cnd_federal'))
        ->and($arquivos[$pathConsulta]['dono_documento'])->toBe('04.252.011/0001-10')
        ->and($arquivos[$pathConsulta]['dono_nome'])->toBe('Empresa Alvo Ltda')
        ->and($arquivos["comprovantes/{$user->id}/2026/07/01JORFAO.html"]['historico_url'])->toBeNull()
        ->and($arquivos["comprovantes/{$user->id}/2026/07/01JORFAO.html"]['origem_ref'])->toBeNull()
        ->and($arquivos["comprovantes/{$user->id}/2026/07/01JORFAO.html"]['dono_documento'])->toBeNull();

    $this->actingAs($user)
        ->get(route('app.arquivos.index'))
        ->assertOk()
        ->assertSee('data-link', false)
        ->assertSee(route('app.consulta.lote.show', $lote->id).'?fonte=cnd_federal', false)
        ->assertSee('Consulta #'.$lote->id.' · '.config('consultas.fonte_nome.cnd_federal'), false)
        // Órfão não fica mudo: a tela diz que a consulta que gerou o arquivo não existe mais.
        ->assertSee('Origem não localizada')
        ->assertSee('Empresa Alvo Ltda');
});

it('excluir um comprovante NÃO leva os vizinhos do mesmo mês', function () {
    $user = User::factory()->create();

    // Comprovante mora em `comprovantes/{user}/{ano}/{mes}/` — pasta compartilhada. O
    // `deleteDirectory` do dirname é recursivo e apagava o mês inteiro numa exclusão só.
    $alvo = "comprovantes/{$user->id}/2026/08/CND Federal 04252011000110__01JALVO.pdf";
    $vizinho = "comprovantes/{$user->id}/2026/08/SINTEGRA 04252011000110__01JVIZINHO.pdf";
    $outroMes = "comprovantes/{$user->id}/2026/07/CNDT 04252011000110__01JJULHO.pdf";
    foreach ([$alvo, $vizinho, $outroMes] as $path) {
        Storage::disk('local')->put($path, '%PDF');
    }

    $service = app(ArquivoUsuarioService::class);
    $id = $service->listar($user)->firstWhere('path', $alvo)['id'];

    expect($service->excluir($user, $id, $user))->toBeTrue()
        ->and(Storage::disk('local')->exists($alvo))->toBeFalse()
        ->and(Storage::disk('local')->exists($vizinho))->toBeTrue()
        ->and(Storage::disk('local')->exists($outroMes))->toBeTrue();

    // Último do mês: aí a pasta some, para não sobrar diretório vazio no disco.
    $idVizinho = $service->listar($user)->firstWhere('path', $vizinho)['id'];
    $service->excluir($user, $idVizinho, $user);

    expect(Storage::disk('local')->exists("comprovantes/{$user->id}/2026/08"))->toBeFalse()
        ->and(Storage::disk('local')->exists($outroMes))->toBeTrue();
});

it('mostra como versão anterior o comprovante que outro fluxo substituiu', function () {
    $user = User::factory()->create();

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 24,
        'tab_id' => 'tab-versoes',
    ]);
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id,
        'nome' => 'Alvo da Pesquisa',
        'documento' => '04252011000110',
    ]);

    // Sintético gerado pelo job da consulta, depois trocado pelo relatório oficial do ONR: os dois
    // ficam no disco e contam na cota — o antigo não pode ficar sem origem.
    $sintetico = "comprovantes/{$user->id}/2026/08/Pesquisa Previa Bens 04252011000110__01JANTIGO.pdf";
    $oficial = "comprovantes/{$user->id}/2026/08/Pesquisa Previa Bens 04252011000110__01JNOVO.pdf";
    Storage::disk('local')->put($sintetico, '%PDF-sintetico');
    Storage::disk('local')->put($oficial, '%PDF-oficial');

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'comprovante_arquivo' => $oficial,
            'comprovantes_anteriores' => [$sintetico],
        ]],
    ]);

    $service = app(ArquivoUsuarioService::class);
    $arquivos = $service->listar($user)->keyBy('path');

    expect($arquivos[$oficial]['origem_ref'])->not->toContain('versão anterior')
        ->and($arquivos[$sintetico]['origem_ref'])->toContain('(versão anterior)')
        ->and($arquivos[$sintetico]['historico_url'])
        ->toBe(route('app.consulta.lote.show', $lote->id).'?fonte=pesquisa_previa_bens')
        // Documento de entrega é o vigente; a versão anterior não abre o aviso de "compra".
        ->and($arquivos[$sintetico]['entrega'])->toBeFalse();

    // Apagar a versão anterior tira o ponteiro do histórico — senão a central listaria arquivo
    // inexistente na próxima visita.
    $this->actingAs($user)
        ->delete(route('app.arquivos.destroy', $arquivos[$sintetico]['id']))
        ->assertRedirect(route('app.arquivos.index'));

    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados;
    expect($dados['pesquisa_previa_bens'])->not->toHaveKey('comprovantes_anteriores')
        ->and($dados['pesquisa_previa_bens']['comprovante_arquivo'])->toBe($oficial)
        ->and(Storage::disk('local')->exists($sintetico))->toBeFalse();
});

it('mantém a origem na leitura direta de uma versão antiga ou página sem PDF atual', function () {
    $user = User::factory()->create();
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-anexos',
    ]);
    $anterior = "comprovantes/{$user->id}/2026/12/Recibo__01TESTE.pdf";
    $pagina = "comprovantes/{$user->id}/2026/12/Origem__02TESTE.html";
    Storage::disk('local')->put($anterior, '%PDF');
    Storage::disk('local')->put($pagina, '<html></html>');

    foreach ([
        null, [], ['meta' => 'sem arquivo'],
        ['cnd_federal' => ['origem_paginas' => [[], ['arquivo' => $pagina]]]],
        ['registradores_matricula' => ['comprovantes_anteriores' => [$anterior]]],
    ] as $dados) {
        \App\Models\ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'resultado_dados' => $dados,
        ]);
    }

    $servico = app(ArquivoUsuarioService::class);
    $itens = $servico->listar($user)->keyBy('path');
    foreach ([$anterior => 'Versão anterior', $pagina => 'Página da origem 2'] as $path => $tipo) {
        $direto = $servico->localizar($user, $servico->identificador($path));
        expect($direto)->toEqual($itens[$path])
            ->and($direto['origem_lote_id'])->toBe($lote->id)
            ->and($direto['tipo_comprovante'])->toBe($tipo)
            ->and($direto['entrega'])->toBeFalse();
    }
    expect($itens[$anterior]['fonte'])->toBe('registradores_matricula');
});

it('usa o pedido de certidão como origem quando o card do lote ainda não tem o ponteiro', function () {
    $user = User::factory()->create();

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 2,
        'tab_id' => 'tab-cert',
    ]);

    // O PDF é arquivado ANTES de o card do lote receber o ponteiro; uma falha no meio deixava o
    // arquivo em Meus Arquivos sem nenhuma referência de onde veio.
    $path = "comprovantes/{$user->id}/2026/08/CNDT 04252011000110__01JPEDIDO.pdf";
    Storage::disk('local')->put($path, '%PDF');

    \App\Models\CertidaoPedido::create([
        'user_id' => $user->id,
        'alvo_tipo' => 'cliente',
        'alvo_documento' => '04252011000110',
        'tipo' => 'cndt',
        'entrega' => \App\Models\CertidaoPedido::ENTREGA_PROTOCOLO,
        'estado' => \App\Models\CertidaoPedido::DISPONIVEL,
        'arquivo_path' => $path,
        'consulta_lote_id' => $lote->id,
    ]);

    $servico = app(ArquivoUsuarioService::class);
    $arquivo = $servico->listar($user)->firstWhere('path', $path);

    expect($servico->localizar($user, $arquivo['id']))->toEqual($arquivo)
        ->and($arquivo['historico_url'])->toBe(route('app.consulta.lote.show', $lote->id).'?fonte=cndt')
        ->and($arquivo['origem_ref'])->toContain('Consulta #'.$lote->id)
        ->and($arquivo['dono_documento'])->toBe('04.252.011/0001-10');
});

it('deriva o CNPJ do rótulo quando o comprovante não tem registro no banco', function () {
    $user = User::factory()->create();
    Storage::disk('local')->put(
        "comprovantes/{$user->id}/2026/07/CNDT 04252011000110__01JSOLTO.html",
        '<html></html>',
    );
    $chave = '35240746970030000202570010000708221001256858';
    Storage::disk('local')->put(
        "comprovantes/{$user->id}/2026/07/CT-e {$chave} - espelho__01JCHAVE.html",
        '<html></html>',
    );

    $arquivos = app(ArquivoUsuarioService::class)->listar($user)->keyBy('path');

    expect($arquivos["comprovantes/{$user->id}/2026/07/CNDT 04252011000110__01JSOLTO.html"]['dono_documento'])
        ->toBe('04.252.011/0001-10')
        // CNPJ do emitente embutido na chave de acesso (posições 7-20).
        ->and($arquivos["comprovantes/{$user->id}/2026/07/CT-e {$chave} - espelho__01JCHAVE.html"]['dono_documento'])
        ->toBe('46.970.030/0002-02');
});

it('entrega somente a view parcial para navegação SPA', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get(route('app.arquivos.index'))
        ->assertOk()
        ->assertSee('Meus Arquivos')
        ->assertDontSee('<!DOCTYPE html>', false);
});

it('mantém a central aberta quando uma origem falha ao listar', function () {
    $user = User::factory()->create();
    Storage::disk('local')->put("arquivos/{$user->id}/2026/07/01ABC/relatorio.pdf", '%PDF-user');

    // Reproduz o 500 de 2026-08-01: `listContents` da raiz de comprovantes estourando por falha
    // transitória de I/O. A raiz de uploads continua íntegra e precisa aparecer assim mesmo.
    $real = Storage::disk('local');
    $disco = Mockery::mock($real);
    $disco->shouldReceive('listContents')
        ->with("comprovantes/{$user->id}", true)
        ->andThrow(new RuntimeException("Unable to list contents for 'comprovantes/{$user->id}', deep listing"));
    $disco->shouldReceive('listContents')
        ->with("arquivos/{$user->id}", true)
        ->andReturn($real->listContents("arquivos/{$user->id}", true));
    Storage::shouldReceive('disk')->with('local')->andReturn($disco);

    Log::spy();

    $arquivos = app(ArquivoUsuarioService::class)->listar($user);

    expect($arquivos->pluck('nome')->all())->toBe(['relatorio.pdf']);
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $mensagem, array $ctx) => $ctx['origem'] === 'comprovante' && $ctx['user_id'] === $user->id)
        ->once();
});
