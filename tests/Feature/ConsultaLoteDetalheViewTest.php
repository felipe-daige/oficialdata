<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function detalhePlano(): MonitoramentoPlano
{
    return MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();
}

function criarLoteDetalhe(User $user, array $overrides = []): ConsultaLote
{
    return ConsultaLote::create(array_merge([
        'user_id' => $user->id,
        'plano_id' => detalhePlano()->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-detalhe-1',
    ], $overrides));
}

function adicionarResultadosDetalhe(ConsultaLote $lote, User $user, int $quantidade): void
{
    $participanteIds = [];

    foreach (range(1, $quantidade) as $indice) {
        $participante = Participante::create([
            'cliente_id' => donoTeste($user->id),
            'user_id' => $user->id,
            'documento' => sprintf('12345678%04d99', $indice),
            'razao_social' => sprintf('Fornecedor %02d', $indice),
            'uf' => 'SP',
            'crt' => '3',
        ]);

        $participanteIds[] = $participante->id;

        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'participante_id' => $participante->id,
            'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => [
                'situacao_cadastral' => 'ATIVA',
                'cnd_federal' => ['status' => 'regular'],
                'crf_fgts' => ['status' => 'regular'],
                'cndt' => ['status' => 'regular'],
            ],
            'consultado_em' => now()->subMinutes($indice - 1),
        ]);
    }

    $lote->participantes()->attach($participanteIds);
}

function adicionarResultadoDetalheCustom(
    ConsultaLote $lote,
    User $user,
    int $indice,
    array $resultadoOverrides = [],
    array $participanteOverrides = []
): ConsultaResultado {
    $participante = Participante::create(array_merge([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => sprintf('22334455%04d99', $indice),
        'razao_social' => sprintf('Fornecedor Filtro %02d', $indice),
        'uf' => 'SP',
        'crt' => null,
    ], $participanteOverrides));

    $lote->participantes()->attach([$participante->id]);

    return ConsultaResultado::create(array_merge([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
        ],
        'consultado_em' => now()->subMinutes($indice - 1),
    ], $resultadoOverrides));
}

it('renderiza andamento no detalhe para lote em processamento', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('data-rede-status', false)
        // Rede Oficial usa o contrato real do lote, sem percentual simulado.
        ->assertSee('Seu dossiê toma forma.')
        ->assertSee('Resposta recebida não significa regularidade fiscal.');
});

it('renderiza resultado consolidado no detalhe para lote finalizado', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '12345678000199',
        'razao_social' => 'Fornecedor Final',
        'uf' => 'SP',
        'regime_tributario' => 'Lucro Presumido',
        'crt' => '3',
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'regular'],
            'crf_fgts' => ['status' => 'regular'],
            'cndt' => ['status' => 'regular'],
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        // A página abre na ficha legível do resultado, sem tabela técnica nem análise duplicada.
        ->assertDontSee('Resultado Consolidado')
        ->assertDontSee('Análise da Consulta')
        ->assertSee('Fornecedor Final')
        ->assertSee('12.345.678/0001-99')
        ->assertDontSee('12345678000199')
        ->assertDontSee('>Regime: Lucro Presumido<', false)
        ->assertDontSee('Lucro Presumido/Real')
        ->assertSee('Sucesso')
        ->assertSee('data-status-resultado-secao', false)
        ->assertDontSee('data-status-resultado-card', false)
        ->assertSee('Respostas das fontes')
        ->assertSee('CND Federal (Receita/PGFN) · Regular', false)
        ->assertDontSee('>MEI<', false)
        // Os badges do cadastro mantêm geometria e texto em uma linha ao abrir/fechar o card.
        ->assertSee('flex-col items-start gap-2 mt-1 sm:flex-row sm:flex-nowrap', false)
        ->assertSee('min-h-7 flex-none items-center gap-1 whitespace-nowrap', false)
        ->assertDontSee('applyConsultaLoteSort(', false);
});

it('renderiza sinalizacao acionavel por extenso', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '12345678000199',
        'razao_social' => 'Fornecedor Inativo',
        'uf' => 'SP',
        'regime_tributario' => 'Lucro Presumido',
        'crt' => '3',
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'BAIXADA',
            'motivo_situacao_cadastral' => 'EXTINCAO POR ENCERRAMENTO',
            'cnd_federal' => ['status' => 'regular'],
            'crf_fgts' => ['status' => 'regular'],
            'cndt' => ['status' => 'regular'],
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Sinalizações')
        ->assertSee('Inativa na RF')
        ->assertDontSee('>Regime: Lucro Presumido<', false);
});

it('mantem uma unica pagina quando o lote tiver menos de 20 participantes', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 12,
        'processado_em' => now(),
    ]);

    adicionarResultadosDetalhe($lote, $user, 12);

    $html = actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('12 participantes consultados')
        ->assertDontSee('20 por página')
        ->assertSee('Mostrando 1–12 de 12 participantes')
        ->assertSee('Página 1 de 1')
        // Toda ficha nasce com o resultado completo aberto, também em lote de vários alvos.
        ->assertSee('Ocultar resultado completo')
        ->assertSee('Fornecedor 01')
        ->assertSee('Fornecedor 12')
        ->assertDontSee('page_resultados=2', false)
        ->getContent();

    expect(strpos($html, 'data-export-menu="modal-export-lote"'))->toBeLessThan(strpos($html, '<article class="consulta-ficha"'));
    expect(strpos($html, 'data-consulta-acoes'))->toBeGreaterThan(strrpos($html, '</article>'));

    expect($html)->toContain('data-resultados-lista')
        ->and($html)->toContain('id="consulta-detalhe-r-0"')
        ->and($html)->not->toContain('data-status-resultado-secao')
        ->and(substr_count($html, 'data-status-resultado-card'))->toBe(12)
        ->and($html)->not->toContain('<table class="min-w-full">');
});

it('pagina participantes no detalhe finalizado de 20 em 20', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 21,
        'processado_em' => now(),
    ]);

    adicionarResultadosDetalhe($lote, $user, 21);

    $pagina1 = actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Mostrando 1–20 de 21 participantes')
        ->assertSee('Página 1 de 2')
        ->assertSee('Fornecedor 01')
        ->assertSee('Fornecedor 11')
        ->assertSee('Fornecedor 20');
    // A rede permite explorar TODOS os alvos; a paginação continua limitada aos cards.
    expect(preg_replace('/\sdata-rede="[^"]*"/', '', $pagina1->getContent()))->not->toContain('Fornecedor 21');

    $pagina2 = actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}?page_resultados=2")
        ->assertOk()
        ->assertSee('Mostrando 21–21 de 21 participantes')
        ->assertSee('Página 2 de 2')
        ->assertSee('Fornecedor 21');
    expect(preg_replace('/\sdata-rede="[^"]*"/', '', $pagina2->getContent()))->not->toContain('Fornecedor 20');
});

it('retorna o regime tributario textual no endpoint de resultados do lote', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '98765432000111',
        'razao_social' => 'Fornecedor JSON',
        'uf' => 'SP',
        'regime_tributario' => 'Lucro Presumido',
        'crt' => 3,
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->getJson("/app/consulta/lote/{$lote->id}/resultados")
        ->assertOk()
        ->assertJsonPath('resultados.0.regime_tributario', 'Lucro Presumido');
});

it('retorna parecer resumido no endpoint de resultados do lote', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11122233000144',
        'razao_social' => 'Fornecedor API',
        'uf' => 'SP',
        'crt' => 3,
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'BAIXADA',
            'motivo_situacao_cadastral' => 'EXTINCAO POR ENCERRAMENTO',
            'regime_tributario' => 'Lucro Presumido',
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->getJson("/app/consulta/lote/{$lote->id}/resultados")
        ->assertOk()
        ->assertJsonPath('resultados.0.parecer.0.badge_label', 'Inativa na RF')
        ->assertJsonCount(1, 'resultados.0.parecer');
});

it('exibe mensagem operacional no detalhe do lote quando o resultado traz mensagem raiz', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    adicionarResultadoDetalheCustom($lote, $user, 1, [
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'mensagem' => 'Participante conciliado a partir do EFD com sucesso.',
        ],
    ], [
        'documento' => '55667788000199',
        'razao_social' => 'Fornecedor Mensagem',
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Participante conciliado a partir do EFD com sucesso.');
});

it('retorna mensagem exibivel no endpoint do lote com fallback para bloco aninhado', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    adicionarResultadoDetalheCustom($lote, $user, 1, [
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => [
                'status' => 'INDETERMINADO',
                'mensagem' => 'Receita sem dados suficientes para emitir a certidao.',
            ],
        ],
    ]);

    actingAs($user)
        ->getJson("/app/consulta/lote/{$lote->id}/resultados")
        ->assertOk()
        ->assertJsonPath('resultados.0.mensagem_exibivel', 'Receita sem dados suficientes para emitir a certidao.');
});

it('retorna 404 ao tentar abrir lote de outro usuario', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $lote = criarLoteDetalhe($owner);

    actingAs($intruder)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertNotFound();
});

it('historico exibe acao abrir para qualquer lote', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_ERRO,
        'error_message' => 'Falha no provedor',
    ]);

    actingAs($user)
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertSee('/app/consulta/lote/'.$lote->id, false)
        ->assertSee('Abrir');
});

it('historico destaca a empresa consultada e o resumo do resultado', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    adicionarResultadoDetalheCustom($lote, $user, 1, [
        'resultado_dados' => [
            'razao_social' => 'DISTRIBUIDORA ALVORADA LTDA',
            'situacao_cadastral' => 'ATIVA',
        ],
    ], [
        'documento' => '11222333000181',
        'razao_social' => 'Distribuidora Alvorada',
    ]);

    actingAs($user)
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertSee('tabela-cards historico-tabela', false)
        ->assertSee('data-history-result-url="/app/consulta/lote/'.$lote->id.'"', false)
        ->assertSee('Consulta realizada')
        ->assertSee('DISTRIBUIDORA ALVORADA LTDA')
        ->assertSee('11.222.333/0001-81')
        ->assertSee('1 disponível')
        ->assertSee('Consulta manual', false)  // título do rótulo curto "Manual" na coluna Produto
        ->assertSee("Lote #{$lote->id}");
});

it('historico resume lote multiplo mesmo antes de haver resultados', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'total_participantes' => 3,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
    ]);

    foreach ([
        ['12345678000195', 'Fornecedor Aurora'],
        ['23456789000196', 'Fornecedor Boreal'],
        ['34567890000197', 'Fornecedor Central'],
    ] as [$documento, $razaoSocial]) {
        $participante = Participante::create([
            'cliente_id' => donoTeste($user->id),
            'user_id' => $user->id,
            'documento' => $documento,
            'razao_social' => $razaoSocial,
            'uf' => 'SP',
        ]);

        $lote->participantes()->attach($participante->id);
    }

    actingAs($user)
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertSee('Fornecedor Aurora')
        ->assertSee('12.345.678/0001-95')
        ->assertSee('+ 2 alvos')
        ->assertSee('Também: Fornecedor Boreal · Fornecedor Central')
        ->assertSee('Aguardando resultados');
});

it('renderiza erro critico sanitizado com contato de suporte no detalhe do lote', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_ERRO,
        'error_code' => 'INFOSIMPLES_PARAMETROS_VAZIOS',
        'error_message' => 'CND Federal (undefined / undefined): Parâmetros obrigatórios não foram enviados.',
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Falha no processamento')
        ->assertSee('Falar com o suporte')
        ->assertSee('wa.me/551151042175', false)
        ->assertDontSee('INFOSIMPLES')
        ->assertDontSee('Parâmetros obrigatórios');
});

it('exibe resultado único aberto com todas as fontes consultadas', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '97551165000193',
        'razao_social' => 'Fornecedor Completo',
        'uf' => 'MS',
        'crt' => '3',
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'razao_social' => 'Fornecedor Completo',
            'cnaes' => [['codigo' => '6201-5/01', 'descricao' => 'Software', 'principal' => true]],
            'cnd_federal' => [
                'status' => 'Positiva com efeitos de negativa',
                'mensagem' => 'CERTIDAO POSITIVA COM EFEITOS DE NEGATIVA DE DEBITOS',
                'certidao_codigo' => 'A3E5.6BE2.FAB3',
                'data_validade' => '15/11/2026',
                'conseguiu_emitir' => true,
            ],
            'cnd_estadual' => ['status' => 'Negativa', 'certidao_codigo' => '573628/2026'],
            'sintegra' => ['situacao' => 'HABILITADO', 'inscricao_estadual' => '28.368.441-0', 'comprovante' => 'https://exemplo.test/sintegra.pdf'],
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        // Todas as fontes aparecem na ficha completa.
        ->assertSee('CND Estadual (SEFAZ)')
        ->assertSee('SINTEGRA')
        // detalhes ricos das certidões
        ->assertSee('A3E5.6BE2.FAB3')
        ->assertSee('573628/2026')
        ->assertSee('28.368.441-0')
        ->assertSee('CERTIDAO POSITIVA COM EFEITOS DE NEGATIVA DE DEBITOS')
        // comprovantes baixados
        ->assertSee('https://exemplo.test/sintegra.pdf', false)
        ->assertSee('Ver comprovante')
        // Resultado único abre direto e permite recolher a ficha completa.
        ->assertSee('id="consulta-detalhe-r-0"', false)
        ->assertSee('data-detalhe-toggle="consulta-detalhe-r-0"', false)
        ->assertSee('aria-controls="consulta-detalhe-r-0" aria-expanded="true"', false)
        ->assertSee('Informações completas')
        // resumo escrito por alvo
        ->assertSee('Respostas das fontes')
        ->assertSee('Situação cadastral')->assertSee('ATIVA')
        ->assertDontSee('Análise da Consulta');
});

it('comprovante arquivado abre em nova aba no celular e em modal no desktop', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '97551165000193',
        'razao_social' => 'Fornecedor Comprovante',
        'uf' => 'MS',
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$participante->id]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => [
                'status' => 'Negativa',
                'conseguiu_emitir' => true,
                'comprovante_arquivo' => "comprovantes/{$user->id}/2026/08/CND Federal__01JTESTE.pdf",
            ],
        ],
        'consultado_em' => now(),
    ]);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();
    $url = route('app.consulta.comprovante', [$resultado, 'cnd_federal']);

    // 🔴 O gatilho é <a target="_blank">, não <button>: no celular nenhum navegador pinta PDF
    // dentro de iframe, então o clique tem de virar navegação para o visualizador nativo. O JS
    // só intercepta no desktop (ponteiro fino), onde o modal funciona.
    expect($html)->toContain('href="'.$url.'?preview=1"');
    expect($html)->toContain('target="_blank" rel="noopener noreferrer"');
    expect($html)->toContain('window.abrirPreviewArquivo(event, this)');
    expect(substr_count($html, 'Ver comprovante oficial'))->toBe(1);
    expect($html)->toContain('style="background-color:var(--ui-action)"');
    expect($html)->toContain('w-full items-center justify-center');
    expect($html)->toContain('data-comprovante-posicao="resumo-fonte"');
    expect(strpos($html, 'Ver comprovante oficial'))->toBeGreaterThan(strpos($html, 'Informações completas'));
    // A peça do modal é única e compartilhada com /app/arquivos.
    expect($html)->toContain('id="preview-arquivo-modal"');
});

it('não reintroduz metadados comerciais antes do resultado', function () {
    $user = User::factory()->create();
    $plano = MonitoramentoPlano::porCodigo('due_diligence') ?? detalhePlano();

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-produto-tag',
        'processado_em' => now(),
    ]);

    $resp = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk();

    // Plano, custo e ID do lote continuam no histórico/export; a tela de leitura abre no achado.
    $resp->assertDontSee('Resumo Operacional');
    $resp->assertDontSee('total cobrado · plano '.$plano->nome);
    $resp->assertDontSee($plano->codigo);
    $resp->assertDontSee('Produto');
});

it('exibe razão social e CNPJ do CLIENTE quando o resultado é do escopo clientes', function () {
    $user = User::factory()->create();

    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id,
        'documento' => '97551165000193',
        'razao_social' => 'HIDRATOP COMERCIO DE PECAS E SERVICOS HIDRAULICOS LTDA',
        'uf' => 'MS',
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'razao_social' => 'HIDRATOP COMERCIO DE PECAS E SERVICOS HIDRAULICOS LTDA',
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('1 cliente consultado')
        ->assertSee('Mostrando 1–1 de 1 cliente')
        ->assertDontSee('Documentos consultados')
        ->assertDontSee('Participantes consultados')
        ->assertSee('HIDRATOP COMERCIO DE PECAS E SERVICOS HIDRAULICOS LTDA')
        ->assertSee('97.551.165/0001-93')
        ->assertDontSee('Sem razão social');
});

it('classifica certidão Negativa como Regular na ficha', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11122233000199',
        'razao_social' => 'Fornecedor Negativa',
        'uf' => 'SP',
        'crt' => '3',
    ]);

    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cndt' => ['status' => 'Negativa'],
            'crf_fgts' => ['status' => 'REGULAR'],
        ],
        'consultado_em' => now(),
    ]);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    // a célula CNDT (status "Negativa") deve ser verde Regular, nunca vermelho Irregular
    expect($html)->toContain('#047857');
    // não pode classificar a Negativa como Irregular
    expect(substr_count($html, 'Irregular'))->toBe(0);
});

// ── A ponte entre a consulta e o produto processual ──────────────────────────────

/*
 * O resultado de uma pesquisa processual já grava em `processos` (o `ProcessarConsultaJob` faz
 * isso sempre que a fonte é `FonteProcessual`), e `/app/processos/busca/{lote}` já sabe listar
 * exatamente o que AQUELE lote trouxe, com seleção múltipla e "Monitorar selecionados". O que
 * faltava era a porta: até 2026-09-06 o único caminho para essa tela era o próprio fluxo de busca
 * do `/app/processos`, então quem consultava por `/app/consultas` via os processos no card e não
 * tinha o que fazer com eles.
 *
 * 🔴 A ponte é um LINK, não uma segunda seleção múltipla dentro do card. Duplicar o controle
 * criaria dois lugares para ligar monitoramento — o defeito que este projeto já pagou na troca de
 * visão da sidebar e no sino de alertas.
 */
test('lote com pesquisa processual oferece o caminho para monitorar', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, ['status' => ConsultaLote::STATUS_CONCLUIDO]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '29979036000140',
        'razao_social' => 'INSS',
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'tjsp_esaj_segundo_grau' => [
                'status' => 'Positiva',
                'total_registros' => 25,
                'registros' => [['processo' => '2225090-21.2025.8.26.0000']],
            ],
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->assertSee(route('app.processos.busca', ['loteId' => $lote->id]), false);
});

test('lote sem fonte processual nao oferece o caminho', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, ['status' => ConsultaLote::STATUS_CONCLUIDO]);
    adicionarResultadosDetalhe($lote, $user, 1);

    // Só certidões: mandar o usuário a uma tela de processos que estará vazia é pior do que
    // não oferecer nada — o produto prometeria um acervo que a consulta não construiu.
    actingAs($user)
        ->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        ->assertDontSee(route('app.processos.busca', ['loteId' => $lote->id]), false);
});

/*
 * 🔴 A tela `/app/processos/busca/{lote}` era um BECO: chegava-se nela por dois caminhos de mão
 * única — o redirect do JS logo após buscar por CPF/CNPJ em `/app/processos`, e o botão do
 * resultado da consulta —, e não havia como voltar. Fechada a aba, o recorte daquela consulta só
 * era alcançável colando a URL.
 *
 * Ela nasceu como PASSO de um fluxo ("busquei → escolho o que monitorar → acabou"), mas guarda
 * algo que nenhuma outra tela mostra: exatamente o que aquele lote trouxe. Isso não expira quando
 * o usuário fecha a aba, então o histórico ganha o segundo destino.
 */
test('o historico leva aos processos de um lote processual', function () {
    $lote = criarLoteDetalhe($this->user ?? ($u = User::factory()->create()), ['status' => ConsultaLote::STATUS_CONCLUIDO]);
    $user = $lote->user;

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '29979036000140',
        'razao_social' => 'INSS',
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'tjsp_esaj_segundo_grau' => [
                'status' => 'Positiva',
                'total_registros' => 25,
                'registros' => [['processo' => '2225090-21.2025.8.26.0000']],
            ],
        ],
        'consultado_em' => now(),
    ]);

    actingAs($user)
        ->get(route('app.consulta.historico'))
        ->assertOk()
        ->assertSee(route('app.processos.busca', ['loteId' => $lote->id]), false);
});

test('lote sem fonte processual nao ganha o atalho no historico', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, ['status' => ConsultaLote::STATUS_CONCLUIDO]);
    adicionarResultadosDetalhe($lote, $user, 1);

    // Só certidões: o atalho prometeria um acervo que a consulta não construiu.
    actingAs($user)
        ->get(route('app.consulta.historico'))
        ->assertOk()
        ->assertDontSee(route('app.processos.busca', ['loteId' => $lote->id]), false);
});

it('todo alvo abre com o resultado completo, e a 1ª fonte de cada um já expandida (lote 785)', function () {
    $user = User::factory()->create();
    $lote = criarLoteDetalhe($user, [
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 2,
        'processado_em' => now(),
    ]);

    adicionarResultadosDetalhe($lote, $user, 2);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    foreach (['consulta-detalhe-r-0', 'consulta-detalhe-r-1'] as $id) {
        expect($html)->toContain('aria-controls="'.$id.'" aria-expanded="true"')
            ->and($html)->toContain('id="'.$id.'" class="consulta-ficha__detalhe"')
            ->and($html)->not->toContain('id="'.$id.'" class="hidden consulta-ficha__detalhe"');
    }

    // Todo card de fonte que trouxe resposta nasce aberto (`detalhe-blocos`, 2026-09-29).
    expect(substr_count($html, 'class="consulta-fontes-mosaic-card"'))->toBeGreaterThanOrEqual(2);
    preg_match_all('/data-fonte-chave="[a-z0-9_]+"[^>]*>\s*<div[^>]*consulta-fonte-leitura[^>]*>\s*<button type="button" aria-expanded="(true|false)"/', $html, $m);
    expect($m[1])->not->toBeEmpty()
        ->and(array_count_values($m[1])['false'] ?? 0)->toBe(0);
});
