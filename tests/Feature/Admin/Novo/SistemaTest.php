<?php

use App\Models\AdminActionLog;
use App\Models\AssistenteConversa;
use App\Models\AssistentePedido;
use App\Models\CadastroOpcao;
use App\Models\IntegracaoStatus;
use App\Models\MovimentacaoRotulo;
use App\Models\Novidade;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\BasesLocais\PainelBasesLocais;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Sistema do admin novo (entrega 3): auditoria, bases locais e os recursos de baixo nível em gavetas.
 *
 * 🔴 A conexão `rfb` do app-test aponta para o banco de produção: as bases locais entram por um
 * painel falso, e a tela nunca lê o `rfb` daqui.
 */
function sistemaBase(string $chave, array $extra = []): array
{
    return array_merge([
        'chave' => $chave,
        'rotulo' => PainelBasesLocais::BASES[$chave]['rotulo'],
        'descricao' => PainelBasesLocais::BASES[$chave]['descricao'],
        'comando' => PainelBasesLocais::BASES[$chave]['comando'],
        'versao' => '2026-09',
        'versao_rotulo' => '09/2026',
        'publicada' => (object) ['terminada_em' => CarbonImmutable::parse('2026-12-20 10:00', 'America/Sao_Paulo'), 'linhas' => 1200],
        'tamanho' => 5 * 1048576,
        'origem' => '2026-09',
        'origem_rotulo' => '09/2026',
        'desatualizada' => false,
        'ultima' => null,
        'historico' => collect(),
        'em_andamento' => false,
        'proxima' => CarbonImmutable::parse('2027-01-01 03:00', 'America/Sao_Paulo'),
    ], $extra);
}

function sistemaBasesFalsas(?array $bases): void
{
    app()->instance(PainelBasesLocais::class, new class($bases) extends PainelBasesLocais
    {
        public function __construct(private ?array $falsas) {}

        public function bases(bool $semRede = false): array
        {
            return $this->falsas ?? throw new RuntimeException('rfb fora do ar');
        }

        public function emAndamento(string $base): bool
        {
            return false;
        }
    });
}

function sistemaTexto(string $html): string
{
    $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', $html);

    return html_entity_decode(strip_tags($html));
}

beforeEach(function () {
    Http::preventStrayRequests();
    sistemaBasesFalsas([sistemaBase('pgfn'), sistemaBase('lista_ofac')]);
    $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Operadora Sistema']);
    $this->actingAs($this->admin);
});

it('reúne auditoria, bases locais e os outros recursos na tela Sistema', function () {
    $alvo = User::factory()->create(['name' => 'Cliente Auditado']);
    AdminActionLog::create(['admin_user_id' => $this->admin->id, 'target_user_id' => $alvo->id, 'acao' => 'creditar', 'motivo' => 'acerto', 'created_at' => now()]);
    Novidade::create(['titulo' => 'No ar', 'resumo' => 'r', 'tipo' => 'novidade', 'publicado_em' => now()->subDay()]);
    Novidade::create(['titulo' => 'Rascunho', 'resumo' => 'r', 'tipo' => 'novidade']);

    $resposta = $this->get(route('app.admin.sistema'))->assertOk()
        ->assertSeeInOrder(['Auditoria', 'Bases locais', 'Outros'])
        ->assertSee('Saldo adicionado')->assertSee('Cliente Auditado')
        ->assertSee('Dívida Ativa (PGFN)')->assertSee('Em dia')
        ->assertSee('1 publicada')
        ->assertDontSee('admin-console.css')
        ->assertDontSee('data-gaveta-aberta=', false);

    foreach (['auditoria', 'armazenamento', 'clara', 'novidades', 'rotulos', 'mapas', 'cadastro', 'saude-fontes'] as $gaveta) {
        $resposta->assertSee('href="'.e(route('app.admin.sistema', ['gaveta' => $gaveta])).'"', false);
    }
    foreach (['Armazenamento', 'Uso da Clara', 'Novidades', 'Rótulos processuais', 'Mapas e geolocalização', 'Cadastro', 'Saúde das fontes'] as $linha) {
        $resposta->assertSee($linha);
    }

    $texto = sistemaTexto($resposta->getContent());
    expect($texto)->not->toContain('—')->not->toContain(' · ');
});

it('só admin abre a tela Sistema e as gavetas', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get(route('app.admin.sistema', ['gaveta' => 'clara']))->assertForbidden();
});

it('a tela não cai quando as bases locais não respondem', function () {
    sistemaBasesFalsas(null);

    $this->get(route('app.admin.sistema'))->assertOk()
        ->assertSee('Não foi possível ler as bases locais agora.');
});

it('mostra o estado de cada base e a gaveta com as ações de atualizar de hoje', function () {
    sistemaBasesFalsas([
        sistemaBase('pgfn', ['ultima' => (object) ['erro' => 'Download falhou', 'iniciada_em' => CarbonImmutable::parse('2026-12-24 02:00')]]),
        sistemaBase('rfb_socios', ['desatualizada' => true, 'origem_rotulo' => '10/2026']),
        sistemaBase('lista_onu'),
    ]);

    $html = $this->get(route('app.admin.sistema'))->assertOk()
        ->assertSee('Falhou')->assertSee('Versão nova')->assertSee('Em dia')
        ->assertSee('data-abrir="base-pgfn"', false)
        ->assertSee('id="base-pgfn"', false)
        ->assertSee('Download falhou')
        ->getContent();

    $acao = 'action="'.route('app.admin.bases-locais.atualizar', 'pgfn').'"';
    expect(substr_count($html, $acao))->toBe(2)
        ->and($html)->toContain('name="forcar" value="1"')
        ->toContain('data-confirmar="Refazer a carga mesmo que a versão já esteja publicada?"');
});

it('a tela Sistema lê a versão da origem só do cache, sem chamar a Receita nem a PGFN', function () {
    // Origem lenta ou fora: na tela antiga isto segura a página até 120 s por base (PROPFIND).
    config()->set('rfb.origem.base_url', 'https://rfb.origem.example');
    config()->set('pgfn.origem.base_url', 'https://pgfn.origem.example');
    Http::fake(['*' => Http::response('', 503)]);
    // Painel de verdade só no que interessa (versaoNaOrigem); o resto do estado é falso, porque o
    // `rfb` do app-test aponta para a produção.
    app()->instance(PainelBasesLocais::class, new class extends PainelBasesLocais
    {
        public ?bool $pediuSemRede = null;

        public function __construct() {}

        public function bases(bool $semRede = false): array
        {
            $this->pediuSemRede = $semRede;

            return array_map(function (string $chave) use ($semRede) {
                $origem = $this->versaoNaOrigem($chave, $semRede);

                return sistemaBase($chave, ['origem' => $origem, 'origem_rotulo' => $origem,
                    'origem_sem_leitura' => $semRede && $origem === null && ! str_starts_with($chave, 'lista_')]);
            }, ['pgfn', 'rfb_socios', 'lista_ofac']);
        }

        public function emAndamento(string $base): bool
        {
            return false;
        }
    });
    Cache::put('bases-locais:origem:pgfn', '2026_trimestre_03', 3600);

    $this->get(route('app.admin.sistema', ['gaveta' => 'base-rfb_socios']))->assertOk()
        ->assertSee('data-gaveta-aberta="base-rfb_socios"', false)
        ->assertSee('Sem leitura recente')
        ->assertSee('2026_trimestre_03');
    Http::assertNothingSent();
    expect(app(PainelBasesLocais::class)->pediuSemRede)->toBeTrue();

    // A leitura com rede (tela antiga e agenda) continua indo à origem: é ela que enche o cache.
    expect(app(PainelBasesLocais::class)->versaoNaOrigem('rfb_socios'))->toBeNull();
    Http::assertSent(fn ($pedido) => $pedido->method() === 'PROPFIND');
});

it('abre a conversa da Clara por ?conversa= e grava a mesma trilha da tela antiga', function () {
    $cliente = User::factory()->create(['name' => 'Cliente da Clara']);
    $conversa = AssistenteConversa::create(['user_id' => $cliente->id, 'ator_id' => $cliente->id, 'titulo' => 'Certidão do imóvel']);
    $conversa->mensagens()->create(['papel' => 'usuario', 'texto' => 'Quero a matrícula da casa']);
    $conversa->mensagens()->create(['papel' => 'assistente', 'texto' => 'Posso pedir a visualização.', 'tokens_entrada' => 100, 'tokens_saida' => 20, 'custo_reais' => 0.0123]);

    $this->get(route('app.admin.sistema', ['conversa' => $conversa->id]))->assertOk()
        ->assertSee('data-gaveta-aberta="conversa"', false)
        ->assertSee('id="conversa"', false)
        ->assertSee('Certidão do imóvel')
        ->assertSee('Quero a matrícula da casa')
        ->assertSee('Posso pedir a visualização.');

    $this->get(route('app.admin.assistente.conversas.show', $conversa->id))->assertOk();

    $trilha = AdminActionLog::where('acao', 'ver_conversa_assistente')->orderBy('id')->get();
    expect($trilha)->toHaveCount(2);
    [$nova, $antiga] = $trilha->all();
    expect($nova->only(['admin_user_id', 'target_user_id', 'acao', 'motivo', 'detalhe']))
        ->toBe($antiga->only(['admin_user_id', 'target_user_id', 'acao', 'motivo', 'detalhe']))
        // jsonb guarda as chaves na ordem dele: compara o conteúdo, estrito nos tipos.
        ->and(collect($nova->detalhe)->sortKeys()->all())->toBe(['conversa_id' => $conversa->id, 'dono_id' => $cliente->id]);

    $this->get(route('app.admin.sistema', ['conversa' => 999999]))->assertNotFound();
});

it('a gaveta da Clara lista conversas e pedidos sem gravar leitura', function () {
    $cliente = User::factory()->create(['name' => 'Cliente Sigma']);
    $conversa = AssistenteConversa::create(['user_id' => $cliente->id, 'ator_id' => $cliente->id, 'titulo' => 'Conversa Sigma']);
    $conversa->mensagens()->create(['papel' => 'usuario', 'texto' => 'oi']);
    AssistentePedido::create(['conversa_id' => $conversa->id, 'user_id' => $cliente->id, 'ator_id' => $cliente->id,
        'texto_mascarado' => 'quero a certidão do cliente', 'intencao' => 'consulta', 'created_at' => now()]);

    $this->get(route('app.admin.sistema', ['gaveta' => 'clara']))->assertOk()
        ->assertSee('data-gaveta-aberta="clara"', false)
        ->assertSee('Conversa Sigma')
        ->assertSee('href="'.e(route('app.admin.sistema', ['conversa' => $conversa->id])).'"', false)
        ->assertSee('href="'.e(route('app.admin.sistema', ['gaveta' => 'clara-pedidos', 'dias' => 30])).'"', false);

    $this->get(route('app.admin.sistema', ['gaveta' => 'clara-pedidos']))->assertOk()
        ->assertSee('data-gaveta-aberta="clara-pedidos"', false)
        ->assertSee('quero a certidão do cliente')->assertSee('Cliente Sigma');

    expect(AdminActionLog::where('acao', 'ver_conversa_assistente')->count())->toBe(0);
});

it('novidades: lista, editor com os campos de hoje e volta para Sistema', function () {
    $novidade = Novidade::create(['titulo' => 'Busca nova', 'resumo' => 'Resumo antigo', 'tipo' => 'melhoria', 'publicado_em' => now()->subHour()]);

    $this->get(route('app.admin.sistema', ['gaveta' => 'novidades']))->assertOk()
        ->assertSee('Busca nova')
        ->assertSee('action="'.route('app.admin.novidades.publicar', $novidade).'"', false)
        ->assertSee('action="'.route('app.admin.novidades.destroy', $novidade).'"', false)
        ->assertSee('href="'.e(route('app.admin.sistema', ['novidade' => $novidade->id])).'"', false);

    $nova = route('app.admin.sistema', ['novidade' => 'nova']);
    $form = $this->get($nova)->assertOk()->assertSee('data-gaveta-aberta="novidade"', false)
        ->assertSee('action="'.route('app.admin.novidades.store').'"', false)->getContent();
    foreach (['titulo', 'tipo', 'resumo', 'conteudo', 'url', 'publicar_agora'] as $campo) {
        expect($form)->toContain('name="'.$campo.'"');
    }

    $this->from($nova)->post(route('app.admin.novidades.store'), ['_gaveta' => 'novidade', 'titulo' => 'Nova tela', 'resumo' => 'Uma linha', 'tipo' => 'novidade'])
        ->assertRedirect(route('app.admin.sistema', ['gaveta' => 'novidades']));
    expect(Novidade::where('titulo', 'Nova tela')->whereNull('publicado_em')->exists())->toBeTrue();

    $this->post(route('app.admin.novidades.store'), ['titulo' => 'Pela tela antiga', 'resumo' => 'r', 'tipo' => 'novidade'])
        ->assertRedirect(route('app.admin.novidades.index'));

    $editar = route('app.admin.sistema', ['novidade' => $novidade->id]);
    $this->get($editar)->assertOk()->assertSee('action="'.route('app.admin.novidades.update', $novidade).'"', false)
        ->assertSee('name="_method" value="PUT"', false)->assertSee('Resumo antigo');
    $this->from($editar)->put(route('app.admin.novidades.update', $novidade), ['_gaveta' => 'novidade', 'titulo' => 'Busca nova', 'resumo' => 'Resumo novo', 'tipo' => 'melhoria'])
        ->assertRedirect(route('app.admin.sistema', ['gaveta' => 'novidades']));
    expect($novidade->fresh()->resumo)->toBe('Resumo novo');

    $this->from($editar)->post(route('app.admin.novidades.publicar', $novidade), ['_gaveta' => 'novidades'])
        ->assertRedirect(route('app.admin.sistema', ['gaveta' => 'novidades']));
    expect($novidade->fresh()->publicado_em)->toBeNull();

    // Erro de validação volta ao editor, com a gaveta aberta.
    $this->from($nova)->post(route('app.admin.novidades.store'), ['_gaveta' => 'novidade', 'titulo' => '', 'resumo' => '', 'tipo' => 'novidade'])
        ->assertRedirect($nova)->assertSessionHasErrors(['titulo', 'resumo']);
    $this->get($nova)->assertSee('data-gaveta-aberta="novidade"', false)->assertSee('A alteração não foi aplicada.');
});

it('cadastro: opções em gaveta larga postam nas rotas de hoje e voltam para Sistema', function () {
    $gaveta = route('app.admin.sistema', ['gaveta' => 'cadastro']);
    $this->get($gaveta)->assertOk()->assertSee('data-gaveta-aberta="cadastro"', false)
        ->assertSee('action="'.route('app.admin.cadastro.importar').'"', false);

    $opcao = CadastroOpcao::create(['tipo' => CadastroOpcao::TIPO_VOLUME, 'slug' => 'ate-10', 'label' => 'Até 10', 'ordem' => 0, 'ativo' => true]);
    $html = $this->get($gaveta)->assertOk()
        ->assertSee('action="'.route('app.admin.cadastro.update', $opcao).'"', false)
        ->assertSee('action="'.route('app.admin.cadastro.destroy', $opcao).'"', false)
        ->assertSee('action="'.route('app.admin.cadastro.store').'"', false)
        ->assertSee('Até 10')->getContent();
    foreach (['tipo', 'persona', 'slug', 'label', 'ajuda', 'destino', 'intencao', 'ordem', 'ativo'] as $campo) {
        expect($html)->toContain('name="'.$campo.'"');
    }

    $this->from($gaveta)->put(route('app.admin.cadastro.update', $opcao), [
        '_gaveta' => 'cadastro', 'tipo' => CadastroOpcao::TIPO_VOLUME, 'slug' => 'ate-10', 'label' => 'Até 10 por mês', 'ordem' => 1, 'ativo' => '1',
    ])->assertRedirect($gaveta);
    expect($opcao->fresh()->label)->toBe('Até 10 por mês');
    // O cadastro avisa com a chave `success`: sem ela na tela, o admin não vê que salvou.
    $this->get($gaveta)->assertSee('Opção atualizada.');

    $this->post(route('app.admin.cadastro.store'), ['tipo' => CadastroOpcao::TIPO_VOLUME, 'slug' => 'ate-50', 'label' => 'Até 50'])
        ->assertRedirect(route('app.admin.cadastro.index'));

    $this->from($gaveta)->post(route('app.admin.cadastro.store'), ['_gaveta' => 'cadastro', '_opcao' => 'nova', 'tipo' => CadastroOpcao::TIPO_VOLUME, 'slug' => 'Com Maiúscula', 'label' => 'x'])
        ->assertRedirect($gaveta)->assertSessionHasErrors('slug');
    $this->get($gaveta)->assertSee('data-gaveta-aberta="cadastro"', false)->assertSee('Com Maiúscula');
});

it('rótulos processuais: classifica pela gaveta e o retorno em JSON da tela antiga continua', function () {
    MovimentacaoRotulo::create(['rotulo' => 'Remessa ao contador', 'tier' => ProcessoMovimentacao::TIER_RELEVANTE, 'origem' => 'desconhecido', 'visto_count' => 7]);
    $gaveta = route('app.admin.sistema', ['gaveta' => 'rotulos']);

    $this->get(route('app.admin.sistema'))->assertSee('1 aguarda classificação');
    $this->get($gaveta)->assertOk()->assertSee('Remessa ao contador')
        ->assertSee('action="'.route('app.admin.movimentacao-rotulos.classificar').'"', false)
        ->assertSee('name="tier"', false);

    $this->from($gaveta)->post(route('app.admin.movimentacao-rotulos.classificar'), [
        '_gaveta' => 'rotulos', 'rotulo' => 'Remessa ao contador', 'tier' => ProcessoMovimentacao::TIER_RUIDO,
    ])->assertRedirect($gaveta)->assertSessionHas('status');
    expect(MovimentacaoRotulo::firstWhere('rotulo', 'Remessa ao contador')->only(['tier', 'origem']))
        ->toBe(['tier' => ProcessoMovimentacao::TIER_RUIDO, 'origem' => 'triagem']);
    $this->get($gaveta)->assertSee('action="'.route('app.admin.movimentacao-rotulos.resetar').'"', false);

    $this->postJson(route('app.admin.movimentacao-rotulos.resetar'), ['rotulo' => 'Remessa ao contador'])
        ->assertOk()->assertJson(['ok' => true]);
});

it('mapas e armazenamento abrem em gavetas e o teto posta na rota de hoje', function () {
    $mapas = route('app.admin.sistema', ['gaveta' => 'mapas']);
    $this->get($mapas)->assertOk()->assertSee('data-gaveta-aberta="mapas"', false)
        ->assertSee('action="'.route('app.admin.mapas.teto').'"', false)->assertSee('name="teto_mensal_reais"', false);
    $this->from($mapas)->post(route('app.admin.mapas.teto'), ['_gaveta' => 'mapas', 'teto_mensal_reais' => '50'])
        ->assertRedirect($mapas)->assertSessionHas('status');

    $this->get(route('app.admin.sistema', ['gaveta' => 'armazenamento']))->assertOk()
        ->assertSee('data-gaveta-aberta="armazenamento"', false)
        ->assertSee('Capacidade física da VPS')->assertSee('Uso por conta');
});

it('auditoria completa abre em gaveta larga com paginação', function () {
    foreach (range(1, 32) as $i) {
        AdminActionLog::create(['admin_user_id' => $this->admin->id, 'acao' => 'plano_editar', 'motivo' => 'Edição '.$i, 'created_at' => now()->subMinutes($i)]);
    }

    $this->get(route('app.admin.sistema', ['gaveta' => 'auditoria']))->assertOk()
        ->assertSee('data-gaveta-aberta="auditoria"', false)
        ->assertSee('Edição 1')->assertDontSee('Edição 32')
        ->assertSee('Página 1 de 2');
});

it('saúde das fontes: status manual, limiares e automação postam nas rotas de /integracoes', function () {
    $fonte = IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS, 'familia' => 'federais',
        'ordem' => 1, 'status' => IntegracaoStatus::STATUS_FORA, 'origem' => IntegracaoStatus::ORIGEM_MANUAL, 'mensagem' => 'Receita fora',
    ]);
    IntegracaoStatus::create([
        'chave' => 'cndt', 'nome' => 'CNDT', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS, 'familia' => 'federais',
        'ordem' => 2, 'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
    $gaveta = route('app.admin.sistema', ['gaveta' => 'saude-fontes']);

    $html = $this->get($gaveta)->assertOk()->assertSee('CND Federal')->assertDontSee('>CNDT<', false)
        ->assertSee('action="'.route('app.admin.integracoes.update', $fonte).'"', false)
        ->assertSee('action="'.route('app.admin.integracoes.limiares', $fonte).'"', false)
        ->assertSee('action="'.route('app.admin.integracoes.automatizar', $fonte).'"', false)
        ->getContent();
    foreach (['status', 'mensagem', 'fixar_minutos', ...IntegracaoStatus::LIMIARES_EDITAVEIS] as $campo) {
        expect($html)->toContain('name="'.$campo.'"');
    }

    $this->from($gaveta)->put(route('app.admin.integracoes.limiares', $fonte), ['_gaveta' => 'saude-fontes', 'alvos_para_fora' => 4])
        ->assertRedirect($gaveta);
    expect($fonte->fresh()->limiares)->toBe(['alvos_para_fora' => 4]);

    $this->from($gaveta)->post(route('app.admin.integracoes.automatizar', $fonte), ['_gaveta' => 'saude-fontes'])
        ->assertRedirect($gaveta);
    expect($fonte->fresh()->origem)->toBe(IntegracaoStatus::ORIGEM_AUTO);

    $this->post(route('app.admin.integracoes.automatizar', $fonte))->assertRedirect(route('app.admin.fontes.index'));
});

it('saúde das fontes: fonte pausada pelo servidor fica travada na gaveta e no servidor', function () {
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);
    $fonte = IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS, 'familia' => 'federais',
        'ordem' => 1, 'status' => IntegracaoStatus::STATUS_MANUTENCAO, 'origem' => IntegracaoStatus::ORIGEM_MANUAL, 'mensagem' => 'Janela da Receita',
    ]);
    $gaveta = route('app.admin.sistema', ['gaveta' => 'saude-fontes']);

    $this->get($gaveta)->assertOk()->assertSee('CND Federal')->assertSee('Pausada pelo servidor')
        ->assertDontSee('action="'.route('app.admin.integracoes.update', $fonte).'"', false)
        ->assertDontSee('action="'.route('app.admin.integracoes.automatizar', $fonte).'"', false)
        ->assertSee('action="'.route('app.admin.integracoes.limiares', $fonte).'"', false);

    $this->from($gaveta)->put(route('app.admin.integracoes.update', $fonte), [
        '_gaveta' => 'saude-fontes', '_fonte' => $fonte->id, 'status' => IntegracaoStatus::STATUS_FORA,
    ])->assertRedirect($gaveta)->assertSessionHasErrors('status');
    $this->from($gaveta)->post(route('app.admin.integracoes.automatizar', $fonte), ['_gaveta' => 'saude-fontes'])
        ->assertRedirect($gaveta)->assertSessionHasErrors('status');
    expect($fonte->fresh()->only(['status', 'origem']))
        ->toBe(['status' => IntegracaoStatus::STATUS_MANUTENCAO, 'origem' => IntegracaoStatus::ORIGEM_MANUAL]);

    // Fora da pausa, a mesma escrita passa: a recusa acima é da pausa, não do formulário.
    config()->set('consultas.fontes_pausadas', []);
    $this->from($gaveta)->put(route('app.admin.integracoes.update', $fonte), [
        '_gaveta' => 'saude-fontes', '_fonte' => $fonte->id, 'status' => IntegracaoStatus::STATUS_FORA,
    ])->assertRedirect($gaveta)->assertSessionHasNoErrors();
    expect($fonte->fresh()->status)->toBe(IntegracaoStatus::STATUS_FORA);
});

it('as telas antigas de Sistema seguem respondendo nos endereços delas', function () {
    $conversa = AssistenteConversa::create(['user_id' => $this->admin->id, 'ator_id' => $this->admin->id, 'titulo' => 't']);

    foreach ([
        route('app.admin.sistema.visao'), route('app.admin.novidades.index'), route('app.admin.cadastro.index'),
        route('app.admin.movimentacao-rotulos.index'), route('app.admin.mapas.index'), route('app.admin.armazenamento.index'),
        route('app.admin.auditoria'), route('app.admin.assistente.conversas'), route('app.admin.assistente.pedidos'),
        route('app.admin.assistente.conversas.show', $conversa->id), route('app.admin.bases-locais.index'),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});
