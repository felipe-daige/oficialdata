<?php

use App\Actions\Investigacao\GuardarRaizComoCliente;
use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\PrivCpfCadastro;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Investigacao\GrafoService;
use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Services\Rfb\ContatoEstabelecimento;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Bem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Canvas de investigação (docs/produtos/investigacao/README.md).
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. **fato não vem do jsonb** — layout salvo não consegue reescrever razão social nem vínculo;
 * 2. **CPF mascarado não vira identidade** — nó de sócio sem documento não é consultável;
 * 3. **promover sócio identificado não quebra a aresta** — a sociedade tem de continuar desenhada;
 * 4. o gate da janela fechada fecha para quem não é admin.
 */
function usuarioInvestigacao(bool $admin = true): User
{
    return User::factory()->create(['is_admin' => $admin]);
}

/** Substitui somente a leitura do snapshot RFB; nenhum teste do canvas depende do banco de 2,8 GB. */
function fakeParticipacaoMascarada(array $resultado): void
{
    app()->instance(ParticipacaoSocietaria::class, new class($resultado) extends ParticipacaoSocietaria
    {
        public function __construct(private readonly array $resultado) {}

        public function disponivel(): bool
        {
            return true;
        }

        public function buscarPorMascara(string $mascara, string $nome): array
        {
            return $this->resultado;
        }
    });

    // Expansões mascaradas enriquecem CNPJs pela ficha pública. O default do teste é origem fora
    // do ar: cada caso que quer provar a ficha declara explicitamente o payload esperado.
    fakeFichaPublica([]);
}

/** @param array<string,array<string,mixed>> $dadosPorCnpj */
function fakeFichaPublica(array $dadosPorCnpj): void
{
    app()->instance(FichaCadastralPublica::class, new class($dadosPorCnpj) extends FichaCadastralPublica
    {
        public function __construct(private readonly array $dadosPorCnpj) {}

        public function consultar(string $cnpj): array
        {
            $cnpj = preg_replace('/\D/', '', $cnpj) ?? '';

            return isset($this->dadosPorCnpj[$cnpj])
                ? [
                    'status' => 'sucesso',
                    'cnpj' => $cnpj,
                    'dados' => $this->dadosPorCnpj[$cnpj],
                    'consultado_em' => '2026-08-23T12:00:00-03:00',
                    'do_cache' => true,
                ]
                : [
                    'status' => 'indisponivel',
                    'cnpj' => $cnpj,
                    'dados' => [],
                    'consultado_em' => null,
                    'do_cache' => false,
                ];
        }

        public function emCache(string $cnpj): bool
        {
            $cnpj = preg_replace('/\D/', '', $cnpj) ?? '';

            return isset($this->dadosPorCnpj[$cnpj]);
        }
    });
}

/** @param array<string,array<string,mixed>> $contatosPorCnpj */
function fakeContatoRfb(array $contatosPorCnpj): void
{
    app()->instance(ContatoEstabelecimento::class, new class($contatosPorCnpj) extends ContatoEstabelecimento
    {
        public function __construct(private readonly array $contatosPorCnpj) {}

        public function disponivel(): bool
        {
            return true;
        }

        public function competencia(): ?string
        {
            return '2026-12';
        }

        public function buscarMuitos(array $cnpjs): array
        {
            return array_intersect_key($this->contatosPorCnpj, array_flip($cnpjs));
        }
    });
}

// Nenhuma regressão do canvas depende de rede. Casos que provam o enriquecimento substituem este
// fallback por uma ficha explícita, mantendo indisponibilidade diferente de "nada consta".
beforeEach(function () {
    fakeFichaPublica([]);
    fakeContatoRfb([]);
});

it('reaproveita todas as fichas em cache e limita somente novas chamadas cadastrais', function () {
    // Duas já cacheadas e duas não. O teto de 1 chamada nova só pode ser gasto pelas que faltam,
    // e a ficha cacheada DEPOIS do teto ainda tem de voltar — do contrário as mesmas primeiras
    // empresas monopolizariam o orçamento em toda recarga do quadro.
    $cacheadas = ['19131243000197', '05528233000185'];

    foreach ($cacheadas as $cnpj) {
        Cache::put('consulta_cnpj_publica:v2:'.$cnpj, [
            'status' => 'sucesso',
            'dados' => ['razao_social' => 'EMPRESA '.$cnpj],
            'consultado_em' => '2026-08-24T12:00:00-03:00',
        ], now()->addHour());
    }

    Http::fake(['*' => Http::response(['cnpj' => '03007331000141', 'razao_social' => 'NOVA'], 200)]);

    $limite = 1;
    $fichas = app(ConsultaCnpjPublicaService::class)->consultarMuitas([
        '19131243000197', // cache: não consome o teto
        '03007331000141', // primeira e única nova chamada permitida
        '37679449000138', // sem cache: fica para a próxima recarga
        '05528233000185', // cache posterior ao teto: ainda precisa ser reaproveitado
    ], $limite);

    // `array_map('strval')` porque PHP converte chave numérica de array em int — '05528233000185'
    // sobrevive como string só por causa do zero à esquerda.
    expect(array_map('strval', array_keys($fichas)))->toBe([
        '19131243000197',
        '05528233000185',
        '03007331000141',
    ])->and($limite)->toBe(0);

    // Uma única ida à origem, e para o CNPJ que faltava — não para os que o cache já respondia.
    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => str_contains($req->url(), '03007331000141'));
});

it('busca as fichas que faltam em paralelo, sem uma ida por vez', function () {
    // O ganho de abrir o quadro é a rede EM LOTE: em série, o teto de 8 fichas era o tempo de
    // carregamento inteiro da tela. Provar isso sem cronômetro = provar que o cliente HTTP recebeu
    // as requisições como um pool, e não como chamadas soltas encadeadas.
    $cnpjs = ['19131243000197', '03007331000141', '37679449000138'];

    Http::fake(['*' => Http::response(['razao_social' => 'X'], 200)]);

    $limite = 8;
    app(ConsultaCnpjPublicaService::class)->consultarMuitas($cnpjs, $limite);

    Http::assertSentCount(3);
    expect($limite)->toBe(5);
});

it('não guarda falha de origem no cache da ficha pública', function () {
    // Queda de 30 segundos da origem não pode virar 12 horas de "indisponível" para todo mundo.
    Http::fake(['*' => Http::response([], 503)]);

    $limite = 8;
    $fichas = app(ConsultaCnpjPublicaService::class)->consultarMuitas(['19131243000197'], $limite);

    expect($fichas['19131243000197']['status'])->toBe('indisponivel')
        ->and(Cache::has('consulta_cnpj_publica:v2:19131243000197'))->toBeFalse();
});

it('mostra a silhueta da rede enquanto o quadro carrega, e a apaga mesmo quando falha', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($blade)
        // Nasce VISÍVEL: entre a pintura do HTML e a primeira linha do JS cabe um quadro de tela,
        // e era ali que o retângulo pontilhado vazio aparecia.
        ->toContain('<div class="inv-carregando" id="inv-carregando">')
        ->toContain('class="inv-no-fantasma is-raiz"')
        ->toContain('id="inv-carregando-texto"')
        ->and($javascript)
        ->toContain("carregandoEl = document.getElementById('inv-carregando')")
        // 🔴 Só na primeira carga. Recarregar depois de uma consulta preserva a view, e cobrir a
        // rede esconderia o nó de onde a consulta partiu — que é onde a pessoa está olhando.
        ->toContain("if (!preservar) { mostrarFantasma('Montando a rede deste caso…'); }")
        // `finally`, não a ponta do `try`: o ramo de erro escreve a mensagem no painel de estado
        // vazio, e o fantasma o cobre. Esqueleto girando para sempre é pior que a falha.
        ->toContain("} finally {\n                // `finally` e não a ponta do `try`");
});

function resultadoDeConsultaNoCanvas(User $user, ?Participante $participante, ?Cliente $cliente, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => array_keys($dados),
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 't',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante?->id,
        'cliente_id' => $cliente?->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
}

it('projeta a ficha investigativa persistida e nunca cria vizinhos', function () {
    $user = usuarioInvestigacao();
    config()->set('rfb.enriquecimento_max', 0);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '52998224725',
        'razao_social' => 'PESSOA TESTE',
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'investigativa_cpf' => [
            'status' => 'Positiva',
            'nome' => 'PESSOA TESTE',
            'nascimento' => '01/01/1990',
            'mae' => 'MARIA TESTE',
            'pai' => 'JOAO TESTE',
            'enderecos' => ['RUA DE TESTE, 100 - CIDADE/UF'],
            'telefones' => [['numero' => '11987654321', 'operadora' => 'TESTE', 'tipo' => 'proprietario']],
            'emails' => ['pessoa@example.test'],
            'parentes' => [['nome' => 'PARENTE TESTE', 'cpf' => '11144477735', 'parentesco' => 'IRMAO']],
        ],
        'consultas_realizadas' => ['investigativa_cpf'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Rede de teste',
        'alvo_documento' => '52998224725',
    ]);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $nos = collect($grafo['nos'])->keyBy('id');
    $vinculos = collect($grafo['arestas'])->pluck('vinculo');

    expect($nos->get('pf_52998224725')['meta']['nascimento'])->toBe('01/01/1990')
        ->and($nos->pluck('tipo_informacao'))->toContain('telefone', 'email', 'localizacao', 'pessoa_relacionada')
        ->and($nos)->toHaveKey('pf_11144477735')
        ->and($vinculos)->toContain(
            'telefone_investigativo',
            'email_investigativo',
            'endereco_investigativo',
            'mae_informada',
            'pai_informado',
            'parente_possivel',
        )
        ->and(collect($grafo['nos'])->pluck('rotulo'))->not->toContain('VIZINHO TESTE');
});

it('escreve o parentesco na mesma grafia do relatório, e não no caixa-alta da origem', function () {
    // A origem manda `MAE` e `IRMA(O)`; a filiação, logo ao lado no mesmo quadro, é escrita `Mãe`
    // pelo próprio grafo. Até 2026-08-29 as duas grafias dividiam a tela porque o mapa vivia
    // privado no `ResultadoDetalhePresenter` — o relatório saía bonito, o canvas não.
    $user = usuarioInvestigacao();
    config()->set('rfb.enriquecimento_max', 0);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '52998224725',
        'razao_social' => 'PESSOA TESTE',
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'investigativa_cpf' => [
            'status' => 'Positiva',
            'nome' => 'PESSOA TESTE',
            'mae' => 'MARIA TESTE',
            // Dois, não três: com a mãe são 3 folhas, e a 4ª faria `agruparFolhas` recolher todas
            // numa pasta ("4 pessoas") — o `sub` que interessa deixaria de existir. As demais
            // grafias estão cobertas em `tests/Unit/Support/ParentescoTest.php`.
            'parentes' => [
                // Sem CPF: vira card de informação, e o `sub` dele É o parentesco.
                ['nome' => 'IRMA TESTE', 'parentesco' => 'IRMA(O)'],
                ['nome' => 'TIA TESTE', 'parentesco' => 'TIA(O)'],
            ],
        ],
        'consultas_realizadas' => ['investigativa_cpf'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Rede de teste',
        'alvo_documento' => '52998224725',
    ]);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $subs = collect($grafo['nos'])->pluck('sub')->filter()->values();
    // Na aresta o parentesco vira `qualificacao` — é o que a linha do quadro imprime.
    $extras = collect($grafo['arestas'])->pluck('qualificacao')->filter()->values();

    expect($subs)->toContain('Mãe', 'Irmã(o)', 'Tia(o)')
        ->and($subs)->not->toContain('IRMA(O)', 'TIA(O)')
        // A aresta carrega o mesmo rótulo do card: duas grafias no mesmo vínculo é o defeito
        // repetido em outro lugar.
        ->and($extras)->toContain('Irmã(o)')
        ->and($extras)->not->toContain('IRMA(O)');

    // Sem CPF, o card só tinha nome e grau e o inspetor mostrava apenas "Irmã(o)" (2026-10-26):
    // agora ele diz de QUEM é parente e de ONDE veio, inclusive para o dossiê.
    $irma = collect($grafo['nos'])->firstWhere('rotulo', 'IRMA TESTE');
    $mae = collect($grafo['nos'])->firstWhere('rotulo', 'MARIA TESTE');
    expect($irma['meta']['parente_de'] ?? null)->toBe('PESSOA TESTE')
        ->and($irma['meta']['origem_parente'] ?? '')->toContain('Possível parente')
        ->and($mae['meta']['origem_parente'] ?? '')->toContain('Filiação informada');
});

it('projeta telefone email e localizacao da ficha do CNPJ como nos ligados no canvas', function () {
    $user = usuarioInvestigacao();
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA COM CONTATOS LTDA',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'EMPRESA COM CONTATOS LTDA',
        'telefone_1' => '6733345566',
        'telefone_2' => '67999887766',
        'email' => 'CONTATO@EXEMPLO.COM.BR',
        'endereco' => [
            'tipo_logradouro' => 'RUA',
            'logradouro' => 'TESTE',
            'numero' => '100',
            'bairro' => 'CENTRO',
            'municipio' => 'CAMPO GRANDE',
            'uf' => 'MS',
            'cep' => '79000000',
        ],
        'qsa' => [],
    ]);

    $servico = app(GrafoService::class);
    $grafo = $servico->derivar($user->id, $empresa->documento);
    $informacoes = collect($grafo['nos'])->where('estado', GrafoService::NO_INFORMACAO);

    expect($informacoes)->toHaveCount(4)
        ->and($informacoes->where('tipo_informacao', 'telefone')->pluck('sub')->all())
        ->toEqualCanonicalizing(['(67) 3334-5566', '(67) 99988-7766'])
        ->and($informacoes->firstWhere('tipo_informacao', 'email')['sub'])->toBe('contato@exemplo.com.br')
        ->and($informacoes->firstWhere('tipo_informacao', 'localizacao')['sub'])
        ->toBe('RUA TESTE, 100, CENTRO · CAMPO GRANDE/MS · 79000000');

    $arestasCadastrais = collect($grafo['arestas'])->where('origem', 'cadastro');
    expect($arestasCadastrais)->toHaveCount(4)
        ->and($arestasCadastrais->pluck('de')->unique()->all())->toBe(['pj_19131243000197'])
        ->and($arestasCadastrais->pluck('rotulo')->all())
        ->toEqualCanonicalizing([
            'Contato telefônico',
            'Contato telefônico',
            'E-mail cadastral',
            'Endereço cadastral',
        ]);
});

it('completa email ausente do resultado historico pela ficha publica autenticada', function () {
    $user = usuarioInvestigacao();
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA HISTORICA LTDA',
    ]);

    // Shape histórico real: razão, telefone e endereço persistiram; e-mail foi descartado.
    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'EMPRESA HISTORICA LTDA',
        'telefone_1' => '6733345566',
        'endereco' => ['municipio' => 'CAMPO GRANDE', 'uf' => 'MS'],
        'qsa' => [],
    ]);
    fakeFichaPublica([
        '19131243000197' => [
            'razao_social' => 'EMPRESA HISTORICA LTDA',
            'email' => 'FISCAL@EMPRESA-HISTORICA.COM.BR',
            'qsa' => [],
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, $empresa->documento);
    $email = collect($grafo['nos'])->firstWhere('tipo_informacao', 'email');
    $aresta = collect($grafo['arestas'])->firstWhere('vinculo', 'email_cadastral');

    expect($email['sub'])->toBe('fiscal@empresa-historica.com.br')
        ->and($aresta['rotulo'])->toBe('E-mail cadastral')
        ->and($aresta['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL)
        ->and($aresta['origem'])->toBe('cadastro');
});

/**
 * 🔴 Isolamento entre contas (2026-10-26). O filtro do cadastro usava OR sem parênteses dentro de
 * `whereRaw`, e a varredura trazia resultado com QSA de QUALQUER conta: o telefone que outra conta
 * pagou para descobrir aparecia no quadro de quem nunca consultou o CNPJ.
 */
it('não desenha no quadro o cadastro que OUTRA conta consultou para o mesmo CNPJ', function () {
    $user = usuarioInvestigacao();
    $outra = usuarioInvestigacao();
    $minha = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'razao_social' => 'EMPRESA COMPARTILHADA LTDA']);
    $dela = Cliente::create(['user_id' => $outra->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'razao_social' => 'EMPRESA COMPARTILHADA LTDA']);

    resultadoDeConsultaNoCanvas($outra, null, $dela, [
        'razao_social' => 'EMPRESA COMPARTILHADA LTDA',
        'telefone_1' => '6799990000',
        'qsa' => [],
    ]);
    // Sem ficha pública: ela substituiria o cadastro local e esconderia de onde veio o telefone.
    config()->set('rfb.enriquecimento_max', 0);

    $grafo = app(GrafoService::class)->derivar($user->id, $minha->documento);

    // Esta conta nunca consultou o CNPJ e a ficha pública está desligada: não há de onde vir
    // telefone algum. Com o bug, aparecia o "(67) 99999-0000" que a OUTRA conta pagou.
    expect(collect($grafo['nos'])->where('tipo_informacao', 'telefone')->pluck('sub')->all())->toBe([]);
});

it('completa pelo dump oficial o email que a minhareceita omitiu', function () {
    $user = usuarioInvestigacao();
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '03361252000134',
        'razao_social' => 'MERCADOLIVRE.COM ATIVIDADES DE INTERNET LTDA',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'MERCADOLIVRE.COM ATIVIDADES DE INTERNET LTDA',
        'telefone_1' => '1136178400',
        'qsa' => [],
    ]);
    fakeContatoRfb([
        '03361252000134' => [
            'telefone_1' => '1136178400',
            'telefone_2' => null,
            'email' => 'naoresponder@mercadolivre.com',
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, $empresa->documento);
    $email = collect($grafo['nos'])->firstWhere('tipo_informacao', 'email');
    $aresta = collect($grafo['arestas'])->firstWhere('vinculo', 'email_cadastral');

    expect($email['sub'])->toBe('naoresponder@mercadolivre.com')
        ->and($aresta['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL)
        ->and($aresta['rotulo'])->toBe('E-mail cadastral')
        // O mês da base diz de quando é o cadastro. Não vira `visto_em`, que faria o contato parecer recente.
        ->and($aresta['base_em'])->toBe('2026-12')
        ->and($aresta)->not->toHaveKey('visto_em')
        // O telefone veio da consulta e também consta na base.
        ->and(collect($grafo['arestas'])->firstWhere('vinculo', 'contato_telefonico'))->toHaveKeys(['base_em', 'consultado_em']);
});

it('manda o atalho da outra ficha da conta que usa o mesmo telefone, sem criar vínculo nem ficha', function () {
    $user = usuarioInvestigacao();
    $ficha = fn (User $dono, string $doc) => DB::table('pessoas')->insertGetId(['user_id' => $dono->id, 'documento' => $doc]);
    $primeira = $ficha($user, '03361252000134');
    $segunda = $ficha($user, '19131243000197');
    // A terceira só tem ficha em outra conta. A quarta tem ficha, mas não usa nenhum contato da primeira.
    $ficha(usuarioInvestigacao(), '27865757000102');
    $ficha($user, '11222333000181');
    $pj = fn (string $doc) => ['id' => 'pj_'.$doc, 'documento' => $doc, 'tipo_pessoa' => 'PJ', 'rotulo' => 'LOJA '.$doc];
    $fone = fn (string $doc) => ['id' => 'e_'.$doc, 'de' => 'pj_'.$doc, 'para' => 'info_telefone_1', 'vinculo' => 'contato_telefonico', 'fonte' => 'cadastro'];
    $this->mock(GrafoService::class)->shouldReceive('derivarLocal')->andReturn([
        'raiz' => 'pj_03361252000134', 'truncado' => false,
        'nos' => [$pj('03361252000134'), $pj('19131243000197'), $pj('27865757000102'), $pj('11222333000181'),
            ['id' => 'info_telefone_1', 'tipo_informacao' => 'telefone', 'tipo_pessoa' => null, 'sub' => '(11) 3617-8400']],
        'arestas' => [$fone('03361252000134'), $fone('19131243000197'), $fone('27865757000102')],
    ]);
    $this->mock(App\Support\AccountContext::class)->shouldReceive('permits')->andReturnFalse();
    $antes = [DB::table('pessoas')->count(), DB::table('pessoa_origens')->count()];

    $perfil = app(App\Services\Investigacao\AcervoInvestigativo::class)->perfil($user->id, DB::table('pessoas')->find($primeira));

    expect($perfil['pessoas'])->toBe(['pj_03361252000134' => $primeira, 'pj_19131243000197' => $segunda])
        ->and([DB::table('pessoas')->count(), DB::table('pessoa_origens')->count()])->toBe($antes);
});

it('usa email local como fallback declarado sem vende-lo como registro oficial', function () {
    $user = usuarioInvestigacao();
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA LOCAL LTDA',
        'email' => 'CONTATO-LOCAL@EMPRESA.COM.BR',
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, $empresa->documento);
    $email = collect($grafo['nos'])->firstWhere('tipo_informacao', 'email');
    $aresta = collect($grafo['arestas'])->firstWhere('vinculo', 'email_informado');

    expect($email['sub'])->toBe('contato-local@empresa.com.br')
        ->and($aresta['rotulo'])->toBe('E-mail informado')
        ->and($aresta['confianca'])->toBe(Bem::CONFIANCA_DECLARADO)
        ->and($aresta['origem'])->toBe('cadastro_local');
});

it('renderiza contatos como cards e toda relacao como badge com ponto colorido', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        ->toContain("informacao ? ' is-informacao is-'")
        ->toContain("telefone: { tipo: 'Telefone', icone: ICONES.telefone")
        ->toContain("badge.setAttribute('class', 'inv-aresta-badge')")
        ->toContain("ponto.setAttribute('fill', aresta.cor || '#64748b')")
        ->toContain("badge.setAttribute('transform', 'translate('")
        // A pílula é IRMÃ da linha, numa camada acima de todas elas: dentro do grupo da própria
        // aresta ela ficava sob as linhas desenhadas depois. Ver §17.8 do README do produto.
        ->toContain("var badge = grupoRotulo ? grupoRotulo.querySelector('.inv-aresta-badge') : null;")
        ->toContain('function rotuloDaAresta(id)')
        ->toContain('svg.appendChild(camadaLinhas);')
        ->toContain('svg.appendChild(camadaRotulos);')
        ->and($blade)
        ->toContain('.inv-no.is-informacao .inv-no-topo')
        ->toContain('.inv-aresta-badge-fundo')
        ->toContain('.inv-aresta-badge-ponto');
});

it('combina a ficha cadastral com o ultimo SINTEGRA sem executar novo SINTEGRA', function () {
    $user = usuarioInvestigacao();
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA COM IE LTDA',
    ]);

    $cadastroAntigo = resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'EMPRESA ANTIGA LTDA',
        'nome_fantasia' => 'FANTASIA VELHA',
        'qsa' => [],
    ]);
    $cadastroAntigo->forceFill(['consultado_em' => now()->subDays(2)])->save();

    $cadastro = resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'EMPRESA COM IE LTDA',
        'situacao_cadastral' => 'ATIVA',
        'capital_social' => 1000,
        'qsa' => [],
    ]);
    $cadastro->forceFill(['consultado_em' => now()->subDay()])->save();
    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'sintegra' => [
            'inscricao_estadual' => '110042490114',
            'situacao' => 'Habilitado',
            'uf' => 'SP',
        ],
    ]);

    $empresaNo = collect(app(GrafoService::class)->derivar($user->id, $empresa->documento)['nos'])
        ->firstWhere('id', 'pj_19131243000197');

    expect($empresaNo['rotulo'])->toBe('EMPRESA COM IE LTDA')
        ->and($empresaNo['meta'])->not->toHaveKey('nome_fantasia')
        ->and($empresaNo['meta']['situacao_cadastral'])->toBe('ATIVA')
        ->and($empresaNo['meta']['capital_social'])->toBe('R$ 1.000,00')
        ->and($empresaNo['meta']['inscricao_estadual'])->toBe('110042490114')
        ->and($empresaNo['meta']['situacao_inscricao_estadual'])->toBe('Habilitado')
        ->and($empresaNo['meta']['uf_inscricao_estadual'])->toBe('SP');
});

it('seleciona qualquer nó e unifica na lupa todas as consultas aplicáveis', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    preg_match(
        '/function abrirBusca\(no\) \{(?<corpo>.*?)\n        \}/s',
        $javascript,
        $trecho,
    );

    expect($trecho['corpo'] ?? '')
        ->toContain('selecionar(no.id);')
        ->and(strpos($trecho['corpo'] ?? '', 'selecionar(no.id);'))
        // F2: a lupa seleciona antes de abrir o inspetor; a aba usa o mesmo carregador de ações.
        ->toBeLessThan(strpos($trecho['corpo'] ?? '', 'abrirQuadroInformacoes(no);'))
        ->and($trecho['corpo'] ?? '')->toContain("trocarAbaInspetor('passos', true);")
        ->and($javascript)->toContain('var expansoes = dados.expansoes || [];')
        ->toContain('function garantirProximosPassos(no)')->toContain('carregarAcoes(no);')
        ->toContain("return '<div class=\"inv-no-acoes\">' + resultado + busca")
        ->not->toContain('botaoDireto.click()')
        ->not->toContain('opcoes.principal')
        ->not->toContain('acaoPrincipalDoNo')
        ->not->toContain('data-inv-ver-outras')
        ->not->toContain('Outras fontes e consultas')
        ->not->toContain('A lupa amplia apenas a relação societária principal');
});

it('centraliza e destaca todos os botões de consulta do drawer', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    preg_match('/^\.inv-btn\s*\{(?<css>.*?)\}/ms', $blade, $botaoBase);
    preg_match('/^\.inv-acao-btn\s*\{(?<css>.*?)\}/ms', $blade, $botaoConsulta);

    expect($botaoBase['css'] ?? '')
        ->toContain('display: inline-flex')
        ->toContain('align-items: center')
        ->toContain('justify-content: center')
        ->toContain('line-height: 1.3')
        ->and($botaoConsulta['css'] ?? '')
        // Cor de ação do design system desde a troca de tokens (`--ui-action-solido`).
        ->toContain('background: var(--ui-action-solido)')
        ->toContain('color: #fff')
        ->and($javascript)
        ->not->toContain('class="inv-btn inv-acao-btn" style="display:block');
});

it('reutiliza os painéis pesquisáveis de cobertura nas fontes do ONR', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        ->toContain("onr_previa: { fn: 'abrirCoberturaPrevia' }")
        ->toContain("onr_matricula: { fn: 'abrirCoberturaOnr', arg: 'matricula' }")
        ->toContain("onr_certidao: { fn: 'abrirCoberturaOnr', arg: 'certidao' }")
        ->toContain('data-inv-cobertura=')
        ->toContain('var abrir = painel && window[painel.fn]')
        ->and($blade)
        ->toContain("@include('autenticado.partials.cobertura-onr')")
        ->toContain("@include('autenticado.partials.cobertura-previa-onr')")
        ->toContain('.inv-cobertura-btn');
});

it('usa nos aprofundamentos do imóvel a mesma anatomia visual das fontes', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        ->toContain('<div class="inv-acao is-oferta">')
        ->toContain('marcaAcao(oferta)')
        ->toContain('badgesCobertura(oferta)')
        ->toContain('ligarRecursosAcao(quadro)')
        ->toContain("oferta.botao || (usaCota(oferta) ? (oferta.cota.cartorio ? 'Cotar emolumentos' : 'Usar cota')")
        ->toContain("oferta.preco_variavel ? 'Cotar e pedir'")
        ->and($blade)
        ->toContain('.inv-acao.is-oferta .inv-acao-linha { display: block; }')
        ->toContain('.inv-acao.is-oferta .inv-acao-preco');
});

it('deixa corredores mais amplos ao organizar a rede', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        ->toContain('var COLUNA = 480;')
        // 72, não 96: o piso real do corredor é 60 px — 32 da barra de ações, que nasce em
        // `top: calc(100% + 9px)` e não entra no `offsetHeight`, mais 19 do kicker do card
        // seguinte. O resto era respiro multiplicado por vinte e cinco intervalos (layout v10).
        ->toContain('var LINHA = 72;')
        ->toContain('var LINHA_DECK = 64;')
        ->toContain('function reorganizar()')
        ->toContain('arranjar(null);')
        ->toContain('ajustarATela();');
});

it('não deixa o pan do canvas capturar os cliques da toolbar', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        // A Lista também recebe clique/rolagem próprios, sem iniciar pan do quadro.
        ->toContain("ev.target.closest('.inv-lista, .inv-no, .inv-info-card, .inv-zoom, .inv-toolbar, .inv-removidos-painel, .inv-canvas-search, .inv-filtros, .inv-drawer, .inv-lote, .inv-laco, .inv-casebar')")
        ->toContain("botaoOcultos.addEventListener('click', mostrarOcultos")
        ->toContain('contador.textContent = String(quantos)')
        ->and($blade)->toContain('id="inv-ocultos-total"')
        ->toContain('id="inv-removidos"')
        ->toContain('id="inv-removidos-painel"')
        ->toContain('id="inv-add-imagem"')
        ->not->toContain('id="inv-ligar"')
        ->not->toContain('id="inv-mini-svg"')
        ->not->toContain('.inv-toolbar #inv-ocultos:not([hidden]) { width: auto')
        ->and($javascript)->toContain('data-inv-conector="esquerda"')
        ->toContain('data-inv-conector="direita"')
        ->toContain('iniciarLigacaoArrastada')
        ->toContain('document.elementFromPoint')
        ->toContain('setPointerCapture')
        ->toContain('salvando: false')
        ->toContain('salvarPendente: false')
        ->toContain('agendarSalvar(true)')
        ->toContain('function restaurarRemovido')
        ->toContain('restaure em Itens removidos')
        ->toContain('associação manual desfeita · Ctrl+Z para restaurar')
        ->toContain('elemento manual apagado · Ctrl+Z para desfazer')
        ->toContain('painel && total === 0');
});

it('seleciona vários cards por retângulo e só oferece ações locais de layout no bloco', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        // Shift no fundo abre o laço; arrastar sem modificador continua sendo o pan.
        ->toContain('if (ev.shiftKey && ev.button === 0) {')
        ->toContain('iniciarLaco(ev);')
        // O Set manda e `selecionado` é o espelho do caso de UM: é o que mantém drawer, rastro e
        // ações do card intactos sem que eles conheçam seleção múltipla.
        ->toContain('selecionados: new Set(),')
        ->toContain('var unico = st.selecionados.size === 1 ? st.selecionados.values().next().value : null;')
        ->toContain('st.selecionado = unico;')
        // Hit-test em coordenada de mundo: o zoom vive no transform de `.inv-world`.
        ->toContain('function retanguloNoMundo(caixa)')
        ->toContain('- st.view.x) / st.view.z')
        // Um gesto, um desfazer, um POST.
        ->toContain('function removerNos(lista)')
        ->toContain('function retirarNoDoQuadro(no)')
        ->toContain('function finalizarRemocao(removidos)')
        // Nenhuma ação de bloco toca em consulta ou cadastro: a expansão continua nó a nó.
        ->not->toContain('consultarLote')
        ->not->toContain('guardarLote')
        ->and($blade)->toContain('id="inv-laco"')
        ->toContain('id="inv-lote"')
        ->toContain('id="inv-lote-ocultar"')
        ->toContain('id="inv-lote-remover"')
        ->not->toContain('id="inv-lote-consultar"');
});

it('guarda e devolve o nó ocultado pelo bloco, sem virar item removido', function () {
    // `oculto` já ia e voltava no jsonb, mas nada no cliente escrevia `true`. A partir do botão
    // Ocultar da barra de bloco ele tem escritor — e ocultar não pode virar lápide de remoção:
    // são duas intenções diferentes, com desfazeres diferentes.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1],
            'nos' => [['id' => 'pf_08403652178', 'x' => 40, 'y' => 40, 'oculto' => true]],
        ])->assertOk();

    $grafo = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/grafo')
        ->assertOk()
        ->json();

    $raiz = collect($grafo['nos'])->firstWhere('id', 'pf_08403652178');

    expect($raiz)->not->toBeNull()
        ->and($raiz['oculto'])->toBeTrue()
        ->and($investigacao->fresh()->grafo['nos_removidos'] ?? [])->toBe([]);
});

it('mantem a view do canvas fixa e oferece tela inteira com cleanup no SPA', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($blade)
        ->toContain('id="inv-page"')
        ->toContain('id="inv-tela-inteira"')
        ->toContain('aria-label="Abrir quadro em tela inteira"')
        ->toContain('html.inv-view-fixa,')
        ->toContain('body.inv-view-fixa { height: 100%; overflow: hidden;')
        ->toContain('#app:fullscreen .inv-page')
        ->toContain('.inv-shell { position: relative; display: flex; flex: 1 1 auto; min-height: 0;')
        ->and($javascript)
        ->toContain('conteudoApp.requestFullscreen()')
        ->toContain("document.addEventListener('fullscreenchange', refletirTelaInteira")
        // O cleanup agora também aborta o escopo dos listeners/pollings, além da view fixa.
        ->toContain('window._cleanupFunctions.investigacaoCanvas = function ()')
        ->toContain('if (escopoAtual && escopoAtual.signal === sinal) { escopoAtual.abort(); }')
        ->toContain("sinal.addEventListener('abort', limparViewFixa")
        ->toContain('window.scrollTo(0, 0)')
        ->toContain("if (conteudoApp.classList.contains('inv-fullscreen-fallback'))")
        ->toContain("document.body.classList.add('inv-view-fixa')");
});

it('mostra um x acessível no meio da linha para desfazer somente associações manuais', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        ->toContain('if (aresta.manual) {')
        ->toContain("desfazer.setAttribute('class', 'inv-aresta-remover')")
        ->toContain("desfazer.setAttribute('aria-label', 'Desfazer associação manual')")
        ->toContain('removerAresta(aresta);')
        ->toContain("(aresta.manual ? 'Desfazer associação' : 'Remover vínculo do quadro')")
        ->toContain("scale(' + (1 / st.view.z) + ')'")
        ->and($blade)
        ->toContain('.inv-aresta-grupo.is-manual:hover .inv-aresta-remover')
        ->toContain('.inv-aresta-grupo.is-manual:focus-within .inv-aresta-remover')
        ->toContain('.inv-aresta-remover-fundo')
        ->toContain('.inv-aresta-remover-x');
});

it('prioriza a rede relacional, separa imóveis e apresenta os dados úteis da matrícula', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect(\App\Support\NomeFonte::de('pesquisaPreviaBens'))
        ->toBe('Pesquisa Previa Bens')
        ->and(\App\Support\NomeFonte::de('pesquisa_previa_bens'))
        ->toBe('Pesquisa de matrículas por CPF/CNPJ (serviço de registro de imóveis)')
        ->and($javascript)
        // ⚠️ Sem o NÚMERO da versão: ele sobe a cada mudança de anatomia (9 → 10 → 11) e prender o
        // literal aqui só produz um teste que quebra a cada refinamento de layout. O que precisa
        // valer é a regra: coordenada salva por uma anatomia anterior é descartada.
        ->toContain('var layoutCompativel = Number(viewportRecebido.layout_version || 1) === LAYOUT_VERSION;')
        // A repartição deixou de ser um teto de irmãos por família e passou a seguir o FORMATO da
        // tela: a busca abre subcoluna no nível mais alto enquanto isso baixar
        // `max(altura, largura / PROPORCAO_ALVO)`. `MAX_FAIXAS_POR_NIVEL` é só o limite da busca.
        ->toContain('var PROPORCAO_ALVO = 1.6;')
        ->toContain('var MAX_FAIXAS_POR_NIVEL = 6;')
        ->toContain('return Math.max(medida.largura / PROPORCAO_ALVO, medida.altura);')
        // 🔴 A cota por coluna é o que tirou o degrau: era um `if` entre "repartir por dentro" e
        // "família inteira por subcoluna", e num nível [10, 1, 1] a subida 1→2→3 não melhorava
        // nada — a busca desistia antes do arranjo bom.
        ->toContain('var cotaPorColuna = Math.max(1, Math.ceil(totalDoNivel / faixasDoNivel));')
        ->toContain('Math.ceil(familia.ids.length / cotaPorColuna)')
        // ⚠️ A busca MEDE rodando a colocação; estimar pela soma dos blocos erra por um fator de
        // três, porque o que estica um nível é o espalhamento dos pais, não o volume dele.
        ->toContain('function simular(faixasRelacional, faixasImoveis)')
        // `faixaBase` é o deslocamento da família dentro do nível: a ficha investigativa pendura
        // endereços, telefones e parentes num nó só, e sem base própria cada família recomeçava
        // na faixa 0 e escrevia por cima da anterior.
        ->toContain('inicioPorNivel[chave] + (bloco.faixaBase + faixa) * COLUNA')
        ->toContain('var arranjou = posicionarFaltantes(estruturaMudou);')
        ->toContain('st.arestas.length !== Object.keys(arestasAnteriores).length')
        ->toContain('if (arranjou) { agendarSalvar(); }')
        ->toContain("return no.estado !== 'manual' && !no.fixado;")
        // A altura do obstáculo é a do card MAIS o deck pendurado nele: o deck não está em
        // `ocupados` (é reancorado depois), e medir só o card faria um nó automático pousar em
        // cima da certidão de um card fixado à mão.
        ->toContain('function afastarDosFixos(moveis, conjuntoMoveis, alturaOcupada)')
        ->toContain('nosParaArranjar.filter(function (no) { return !ehNoConsulta(no); }),')
        ->toContain('no.fixado = true;')
        ->toContain('st.nos.forEach(function (no) { no.fixado = false; });')
        ->toContain('ancoraSelecao.x - (st.porId[selecaoAnterior].x || 0) * st.view.z')
        ->toContain("imoveis: { rotulo: 'Imóveis'")
        ->toContain("return 'imoveis';")
        ->toContain('var porNivelRelacional = {};')
        ->toContain('var porNivelImoveis = {};')
        ->toContain('function familiasDoNivel(chave, yDe)')
        ->toContain("var assinatura = pais.length ? pais.join('|') : 'sem_pai';")
        ->toContain('piso + LINHA * 1.5')
        ->toContain('function aplicarRastro(noId, arestaId)')
        // O hover também marca o nó para a leitura do zoom: o rastro segue no mesmo handler.
        ->toMatch("/el\\.addEventListener\\('pointerenter', function \\(\\) \\{[^}]*aplicarRastro\\(no\\.id\\);/s")
        ->toContain("rotulo: compartilhada ? 'Compartilhadas por '")
        ->toContain("curto: 'Via ' + nomes.join(' + ')")
        ->toContain('function renderGruposLayout()')
        ->toContain('function limparGruposLayout()')
        ->toContain('function calcularGruposLayout()')
        ->toContain('if (!arranjou) { calcularGruposLayout(); }')
        ->toContain('reposicionarGruposLayout();')
        // A aresta é RETA: sai do meio de um lado do card e entra no meio do lado de frente do
        // outro. O desvio ortogonal (tronco de leque, cotovelo, malha de corredores) foi removido
        // em 2026-08-26 — ver §17.6 do README do produto.
        // Largura medida por card (`wDe`/`wPara`) desde que o card deixou de ter largura fixa.
        ->toContain('{ x: (de.x || 0) + (paraDireita ? wDe : 0), y: centroDeY },')
        ->toContain('{ x: (para.x || 0) + (paraDireita ? 0 : wPara), y: centroParaY },')
        ->toContain('function caminhoDaRota(pontos)')
        ->not->toContain('function melhorRota(')
        ->not->toContain('function rotaDeLeque(')
        ->not->toContain('function rotaPelaMalha(')
        // Subcoluna que põe linha por trás de card é VETADA: com a linha reta, o card da
        // subcoluna 1 só é alcançado atravessando a subcoluna 0 — 100 das 108 linhas sobre card
        // vinham daí. Ver §17.7 do README do produto.
        ->toContain('function travessiasDe(posicoes)')
        ->toContain('travessias: travessiasDe(posicoes),')
        ->toContain('if (candidato.travessias > arranjo.travessias) { return; }')
        // Ligação dentro da MESMA coluna com card no meio contorna pela espinha, em vez de
        // riscar a pilha por dentro.
        ->toContain('function pilhaObstruida(de, para, topo, base, alturaMemo)')
        ->toContain('function rotaDeEspinha(de, para, hDe, hPara, faixa)')
        ->toContain(': rotaDeEspinha(de, para, hDe, hPara, faixaDaEspinha[aresta.id]);')
        ->toContain('var topoPatrimonio = Math.round(fundoRelacional + LINHA * 2);')
        ->not->toContain('nivel[no.id] = ultimoNivelRelacional + 1;')
        ->toContain("linhasImovel.push(['CNS', detalhes.cns])")
        ->toContain("linhasImovel.push(['Localização',")
        ->toContain("linhasImovel.push(['Protocolo', detalhes.protocolo])")
        ->toContain("linhasImovel.push(['Pesquisa', formatarDataImovel(detalhes.data_pesquisa)])")
        ->toContain("incluir('Cartório', detalhesBem.cartorio)")
        ->toContain(".replace(/([a-z\\d])([A-Z])/g, '$1 $2')")
        ->toContain('no.bem.fonte_rotulo || tituloFonteFallback(no.bem.fonte)')
        ->toContain('bem.fonte_rotulo || tituloFonteFallback(bem.fonte)');

    expect($blade)
        ->toContain('.inv-world.is-rastreando .inv-no:not(.is-rastreado)')
        ->toContain('.inv-aresta-badge-fundo')
        ->toContain('.inv-world.is-rastreando .inv-aresta-grupo:not(.is-rastreada) .inv-aresta-badge')
        ->toContain('.inv-world.is-rastreando .inv-aresta-grupo.is-rastreada .inv-aresta')
        ->toContain('.inv-grupo-layout.is-compartilhado')
        ->toContain('.inv-no-kicker.is-origem')
        ->toContain('.inv-no.is-empresa .inv-no-topo')
        ->toContain('.inv-no-meta-valor.is-status')
        ->toContain('.inv-no-meta-valor.is-tag');
});

it('estrutura a ficha curta do CNPJ com atividade sem CNAE e IE explícita', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        ->toContain("no.tipo_pessoa === 'PJ' && !no.bem")
        ->toContain("['Atividade principal', descricaoAtividadePrincipal(meta.cnae_principal), 'atividade']")
        ->toContain("replace(/^\\s*[\\d.\\-/]+\\s*(?:—|–|-)\\s*/, '')")
        ->toContain("['Status CNPJ', meta.situacao_cadastral, 'status']")
        ->toContain("['Capital social', meta.capital_social]")
        ->toContain('meta.inscricao_estadual')
        ->toContain("var domiciliadaExterior = no.qsa_exterior === true || natureza.indexOf('exterior') !== -1")
        ->toContain('domiciliadaExterior')
        ->toContain("[rotuloIe, valorIe, meta.situacao_inscricao_estadual ? 'ie' : 'tag'")
        ->toContain("['IE', 'Não disponível', 'indisponivel']")
        ->not->toContain("meta.porte ? ['Porte', meta.porte]")
        ->toContain("return { fundo: '#dcfce7', texto: '#166534', icone: '✓', rotulo: 'Ativa' }")
        ->toContain('valorMetaHtml(par)')
        ->toContain('var meta = linhasMetaDoNo(no);')
        ->toContain("if (tipo === 'status') {")
        ->toContain("if (tipo === 'tag') {")
        ->toContain("if (tipo === 'atividade') {")
        ->toContain("if (tipo === 'indisponivel') {")
        ->toContain("if (tipo === 'ie') {")
        ->toContain('statusInscricaoEstadual')
        ->toContain('is-status is-ie')
        ->and((string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php')))
        ->toContain('.inv-no-meta-valor.is-atividade')
        ->toContain('.inv-no-meta-valor.is-indisponivel');
});

it('mantém o drawer de informações com anatomia de dossiê lateral', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($blade)
        ->toContain('width: clamp(460px, 34%, 560px)')
        ->toContain('.inv-avancado-titulo')
        ->toContain('.inv-detalhe-icone')
        // Uma única grade rótulo/valor para TODO o drawer: `inv-resumo-item` e `inv-linha`
        // dividem a mesma regra, com o valor à esquerda. Enquanto `inv-linha` era flex
        // `space-between` com valor à direita, endereço e movimentação processual quebravam
        // serrilhados dentro do mesmo painel.
        ->toContain('grid-template-columns: clamp(84px, 29%, 124px) minmax(0, 1fr)')
        ->toContain('.inv-resumo-item,'."\n".'.inv-linha {')
        ->toContain('text-align: left; overflow-wrap: break-word')
        ->and($javascript)
        ->toContain('function linhasResumoDrawer(no, fichaItens)')
        ->toContain('function linhaDl(rotulo, valor, contexto)')
        ->toContain("incluir('CNPJ', no.sub || no.documento)")
        // 🔴 `nomeDoNo`, e não `no.rotulo`: o alvo aberto só com o documento nasce rotulado pelo
        // próprio CPF, e a ficha afirmava "Nome da pessoa · 714.963.590-38" logo acima da linha
        // "CPF" com o mesmo número.
        ->toContain("incluir('Razão social', nomeDoNo(no))")
        ->toContain("incluir('Nome da pessoa', nomeDoNo(no))")
        ->toContain('function nomeDoNo(no)')
        ->toContain("incluir('CPF', no.sub || no.documento || no.mascara)")
        ->toContain('Informações avançadas')
        ->toContain('function iconeGrupoDetalhe(titulo)')
        ->toContain("grupoDetalhe('Relações no quadro', relacoesQuadro.length,");
});

it('não repete a ficha cadastral em dois lugares do mesmo drawer', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // A ficha pública COMPLETA a tabela de identidade do topo (CNAE, telefone, e-mail,
        // endereço). Como bloco próprio ela repetia razão social, situação cadastral, natureza,
        // porte, capital e início de atividade — seis linhas idênticas na mesma rolagem.
        ->toContain('[data-inv-identidade]')
        ->toContain('htmlResumoDrawer(no, ficha.itens)')
        ->not->toContain("grupoDetalhe('Informações cadastrais'")
        // "Porte"/"Porte da empresa" e "Início da atividade"/"Início das atividades" descrevem o
        // mesmo campo com grafia diferente nas duas origens.
        ->toContain('function chaveRotulo(rotulo)')
        ->toContain("porte: 'portedaempresa'")
        ->toContain("iniciodaatividade: 'iniciodasatividades'")
        // Telefone, e-mail e endereço do próprio nó já são linha da ficha: como aresta eles só
        // informam quando o mesmo ponto toca outro nó.
        ->toContain("if (vizinho.no.estado !== 'informacao') { return true; }")
        ->toContain('compartilhado com ')
        // Título distinto do grupo de arestas, para os dois não se confundirem.
        ->toContain("grupoDetalhe('No seu cadastro', relacoes.length,");
});

it('estrutura o card do imóvel urbano com identidade registral e força da evidência', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        // A classe é `is-imovel-matricula` e cobre os três tipos com matrícula: o registro de
        // imóveis não separa zona, e o achado do ONR virou `imovel_matriculado` em 2026-08-29.
        ->toContain("' is-imovel-matricula'")
        ->toContain("no.bem.tipo === 'imovel_matriculado'")
        ->toContain('no.bem.confianca_rotulo')
        ->toContain("['Situação', 'Cartório indisponível', 'perigo']")
        ->toContain("['Cobertura', 'Acervo incompleto', 'alerta']")
        ->toContain('return linhasImovel.slice(0, 4);')
        ->toContain("if (tipo === 'alerta' || tipo === 'perigo') {")
        ->and($blade)
        ->toContain('.inv-no.is-imovel-matricula .inv-no-topo')
        ->toContain('.inv-no.is-imovel-matricula .inv-no-sub')
        ->toContain('.inv-no-meta-valor.is-alerta');
});

it('estrutura o card do veículo pela placa, e não como uma segunda cara do card de imóvel', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        // Família visual própria: ícone de carro, grafite de chapa e a placa desenhada no título.
        ->toContain("ehNoVeiculo(no) ? ' is-veiculo'")
        ->toContain('icone: ICONES.veiculo')
        ->toContain('function htmlPlacaVeiculo(placa)')
        ->toContain('ehNoVeiculo(no) && no.bem.placa ? htmlPlacaVeiculo(no.bem.placa)')
        // O título corta em 2 linhas e a caixa fecha em 24px: o selo tem 24,4px e perdia a borda
        // de baixo. Com placa, a linha deixa de ser texto.
        ->toContain("'<div class=\"inv-no-rotulo' + (ehNoVeiculo(no) && no.bem.placa ? ' is-placa' : '')")
        // 🔴 "Nenhuma no registro" só depois da confirmação por placa: na descoberta por CPF
        // ninguém perguntou por restrição, e a ausência viraria um nada consta inventado.
        ->toContain('function veiculoConfirmado(no)')
        ->toContain("linhasVeiculo.push(['Restrições', 'Nenhuma no registro']);")
        ->toContain('return linhasVeiculo.slice(0, 4);')
        // O chip é absoluto no canto e "Cadastro oficial" caía em cima da placa.
        ->toContain("REGISTRO_OFICIAL: 'Oficial'")
        ->toContain('esc(chip.curto || chip.rotulo)')
        ->and($blade)
        ->toContain('.inv-no.is-veiculo')
        ->toContain('.inv-no-rotulo.is-placa')
        ->toContain('.inv-placa-br')
        ->toContain('.inv-placa-num');

    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    $base = [
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_VEICULO,
        'consultado_em' => now(),
    ];

    // Confirmado pela placa: o banco guarda a chave canônica, sem hífen.
    BemEncontrado::create($base + [
        'identificador' => 'OOU3291',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'VW/GOL · 2019',
        'fonte' => 'confirmacao_veicular',
        'municipio' => 'SAO PAULO',
        'uf' => 'SP',
        'detalhes' => [
            'placa' => 'OOU3291',
            'proprietario_nome' => 'FULANO DE TAL',
            'emissao_ultimo_crv' => '2022-03-16',
        ],
    ]);

    // Descoberta por CPF que veio sem placa: o identificador é o CHASSI, e chassi não vira placa.
    BemEncontrado::create($base + [
        'identificador' => '9BWZZZ377VT004251',
        'vinculo' => Bem::VINCULO_INDETERMINADO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'FIAT/UNO · 2012',
        'fonte' => 'historico_veicular',
        'detalhes' => ['chassi' => '9BWZZZ377VT004251'],
    ]);

    $nos = collect(app(GrafoService::class)->derivar($user->id, '08403652178')['nos']);
    $carro = $nos->firstWhere('rotulo', 'OOU-3291');
    $semPlaca = $nos->first(fn ($no) => ($no['bem']['identificador'] ?? null) === '9BWZZZ377VT004251');

    expect($carro)->not->toBeNull()
        // A placa é a IDENTIDADE (título), como a matrícula no imóvel; o modelo desce para o
        // subtítulo. Antes o título era `VW/GOL · 2019` e a placa morava dentro do `Veículo · …`.
        ->and($carro['sub'])->toBe('VW/GOL · 2019')
        // Hífen só na leitura: a chave gravada continua canônica, e é ela que casa a descoberta
        // com a confirmação.
        ->and($carro['bem']['placa'])->toBe('OOU-3291')
        ->and($carro['bem']['identificador'])->toBe('OOU3291')
        ->and($semPlaca)->not->toBeNull()
        ->and($semPlaca['bem']['placa'])->toBeNull()
        ->and($semPlaca['rotulo'])->toBe('FIAT/UNO · 2012');
});

it('roda a confirmação por placa no MESMO painel de processamento das outras fontes', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // A oferta em linha só trocava o texto do botão para "Aguardando a origem…": era a única
        // consulta do produto sem barra, spinner e cronômetro. Espera longa em tela parada lê como
        // travada, e quem conclui isso pede de novo — segundo pedido, segundo débito.
        ->toContain('marcarRodando(no, dados.consulta_lote_id, oferta);')
        ->toContain('mostrarExecucaoDaOferta(no, quadro);')
        // Desde 2026-09-07 o painel é o <x-progresso-card> do design system, montado por clone do
        // molde: `painelExecucao` (string) + `ligarProgresso` (cronômetro próprio) viraram uma
        // chamada só. A trava continua sendo a mesma — a oferta em linha usa o MESMO painel das
        // outras fontes, não um estado de botão.
        ->toContain('montarPainelExecucao(no, caixa);')
        // O snapshot de cada tique é o mesmo que alimenta a barra de `/app/consultas`.
        ->toContain('function esperarLote(loteId, aoTique)')
        ->toContain('if (typeof aoTique === \'function\') { aoTique(dados); }')
        ->toContain('aplicarProgresso(no, snapshot);')
        // O painel do bem vive no drawer: enquanto `aplicarProgresso` só olhava `#inv-acoes`, a
        // barra nascia e ficava parada em "Iniciando…" até o fim.
        ->toContain('exec.caixa = caixa;')
        ->toContain('(exec.caixa && exec.caixa.isConnected)')
        // Erro devolve a lista de ofertas no lugar do painel.
        ->toContain('esconderExecucaoDaOferta(quadro);');
});

it('lista QUAIS são as restrições do veículo, e o que cada uma significa para a penhora', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        ->toContain('function blocoRestricoesVeiculo(no)')
        // O card diz quantas (é o que cabe em 280px); a ficha diz quais.
        ->toContain("'<div class=\"inv-secao-titulo\">Restrições no registro · ' + lista.length")
        ->toContain("'alienacao fiduciaria':")
        ->toContain("'principal condutor':")
        ->toContain("'bloqueio judicial (renajud)':");

    // O enum cru do bot não chega à tela: quem traduz é a fonte, e o parser segue fiel à origem.
    $bloco = (new App\Services\Consultas\Fontes\Advocacia\ConfirmacaoVeicularFonte)->normalizar([
        'estruturado' => App\Support\Telegram\RespostaSkynet::placa(
            (string) file_get_contents(base_path('tests/Fixtures/Skynet/placa.txt')),
        ),
    ])['confirmacao_veicular'];

    expect($bloco['restricoes'])->toBe(['Principal condutor'])
        ->and($bloco['situacao'])->toBe('Em circulação');
});

it('entrega o veículo já gravado com o enum cru em texto de leitura', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    // O jsonb como o banco guarda HOJE, de uma consulta anterior ao dicionário. Ele não se
    // reescreve: é o registro do que a origem respondeu.
    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_VEICULO,
        'identificador' => 'OOU3291',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'I/M.BENZ C180 · 2016',
        'fonte' => 'confirmacao_veicular',
        'municipio' => 'SIDROLANDIA',
        'uf' => 'MS',
        'consultado_em' => now(),
        'detalhes' => [
            'placa' => 'OOU3291',
            'situacao_veiculo' => 'EM_CIRCULACAO',
            'restricoes' => ['ALIENACAO_FIDUCIARIA_FILE_VEICULOS', 'PRINCIPAL_CONDUTOR'],
            'marca_modelo' => 'I/M.BENZ C180',
            'proprietario_nome' => 'HELENA MIEKO UKA RENNO FERREIRA',
        ],
    ]);

    $carro = collect(app(GrafoService::class)->derivar($user->id, '08403652178')['nos'])
        ->first(fn ($no) => ($no['bem']['tipo'] ?? null) === Bem::TIPO_VEICULO);

    expect($carro['bem']['detalhes']['situacao_veiculo'])->toBe('Em circulação')
        ->and($carro['bem']['detalhes']['restricoes'])->toBe(['Alienação fiduciária', 'Principal condutor'])
        ->and($carro['bem']['detalhes']['proprietario_nome'])->toBe('HELENA MIEKO UKA RENNO FERREIRA')
        // O banco continua com o que a origem disse — quem traduz é a leitura.
        ->and(BemEncontrado::where('identificador', 'OOU3291')->first()->detalhes['situacao_veiculo'])
        ->toBe('EM_CIRCULACAO');
});

it('desenha a participação societária que já foi paga como aresta do CPF para o CNPJ', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '19131243000197',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'EMPRESA ALVO LTDA',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['qualificacao_descricao' => 'Sócio-Administrador', 'data_entrada' => '2019-03-14'],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');

    expect($grafo['nos'])->toHaveCount(2)
        ->and(collect($grafo['nos'])->pluck('id')->all())
        ->toEqualCanonicalizing(['pf_08403652178', 'pj_19131243000197']);

    $aresta = $grafo['arestas'][0];
    expect($aresta['de'])->toBe('pf_08403652178')
        ->and($aresta['para'])->toBe('pj_19131243000197')
        ->and($aresta['vinculo'])->toBe(Bem::VINCULO_SOCIO)
        ->and($aresta['rotulo'])->toBe('Sócio-Administrador')
        // A origem guarda ISO; a rede é lida em pt-BR. O drawer escrevia "desde 2019-03-14".
        ->and($aresta['desde'])->toBe('14/03/2019');
});

it('entrega a rede com data em pt-BR, e não o ISO cru da origem', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '19131243000197',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'EMPRESA ALVO LTDA',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => [
            'qualificacao_descricao' => 'Sócio-Administrador',
            'data_entrada' => '2019-03-14',
            'competencia' => '2026-07',
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');
    $empresa = collect($grafo['nos'])->firstWhere('id', 'pj_19131243000197');

    // Data na ficha do nó, não só na aresta: o card e o drawer leem o mesmo `meta`.
    expect($empresa['meta']['data_entrada'])->toBe('14/03/2019')
        // Competência do dump é mensal e virava "2026-07" na tela.
        ->and($empresa['meta']['competencia'])->toBe('07/2026');
});

it('mostra o número do contato na relação, não a palavra Telefone', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    // No nó de contato o `rotulo` é o TIPO e o dado mora no `sub`: a linha saía
    // "Contato telefônico → Telefone", que não informa nada.
    expect($javascript)
        ->toContain('function identificaVizinho(no)')
        ->toContain("if (no.estado === 'informacao') { return no.sub || no.rotulo || '-'; }")
        ->toContain("linhaDl(a.rotulo || 'Relação', identificaVizinho(vizinho.no), contexto.join(' · '))")
        // Rede de segurança para valor ISO que venha de outro endpoint do drawer.
        ->toContain('function comDataBr(valor)')
        ->toContain('rotulo = comDataBr(rotulo);');
});

it('projeta a matrícula encontrada pela ONR e a desenha como imóvel-indício no canvas', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'ALVO DA PESQUISA',
    ]);

    $resultado = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'pesquisa_previa_bens' => [
            'status' => 'Positiva',
            'status_consulta' => 'SUCESSO',
            'protocolo' => 'PB260800060888',
            'data_pesquisa' => '2026-08-24',
            'uf' => 'SP',
            'imoveis' => [[
                'matricula' => '173267',
                'cartorio' => '4º RI de São Paulo',
                'cns' => '113498',
                'uf' => 'SP',
            ]],
        ],
    ]);

    app(\App\Services\Consultas\FecharLoteService::class)
        ->persistirScores($resultado->consulta_lote_id);

    $bem = BemEncontrado::where('fonte', 'pesquisa_previa_bens')->firstOrFail();
    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');
    $imovel = collect($grafo['nos'])->first(fn (array $no) => ($no['bem']['fonte'] ?? null) === 'pesquisa_previa_bens');

    expect($bem->tipo)->toBe(Bem::TIPO_IMOVEL_MATRICULADO)
        ->and($bem->identificador)->toBe('113498/173267')
        ->and($bem->vinculo)->toBe(Bem::VINCULO_INDETERMINADO)
        ->and($bem->confianca)->toBe(Bem::CONFIANCA_INDICIO)
        ->and($imovel)->not->toBeNull()
        ->and($imovel['rotulo'])->toContain('Matrícula 173267')
        ->and($imovel['sub'])->toBe('4º RI de São Paulo')
        ->and($imovel['bem']['detalhes']['cartorio'])->toBe('4º RI de São Paulo')
        ->and($imovel['bem']['detalhes']['cns'])->toBe('113498')
        ->and($imovel['bem']['vinculo_rotulo'])->toBe('Vínculo não informado')
        ->and($imovel['bem']['confianca_rotulo'])->toBe('Indício')
        ->and($imovel['bem']['confianca_cor'])->toBe('#57534e')
        ->and($imovel['bem']['fonte_rotulo'])->toBe('Pesquisa de matrículas por CPF/CNPJ (serviço de registro de imóveis)')
        ->and($grafo['arestas'])->toHaveCount(1);
});

it('lê o QSA da raiz do resultado, que é onde a ficha cadastral realmente grava', function () {
    // 🔴 A `CadastroFonte` NÃO aninha sob a chave `cadastro`: ela declara vários atributos em
    // `fornece()` e o fechamento do lote os espalha na raiz. Este teste é a trava contra voltar a
    // procurar `resultado_dados->cadastro->qsa`, que não existe em linha nenhuma da base.
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'SOCIEDADE ALVO',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $cliente, [
        'razao_social' => 'SOCIEDADE ALVO',
        'situacao_cadastral' => 'ATIVA',
        'endereco' => ['municipio' => 'SAO PAULO', 'uf' => 'SP'],
        'qsa' => [
            ['nome' => 'RENATA LANGE MOURA', 'tipo' => 'PF', 'cpf_cnpj' => '***009918**', 'qualificacao' => 'Sócio-Administrador', 'data_entrada' => '2013-05-15'],
            ['nome' => 'HOLDING DONA LTDA', 'tipo' => 'PJ', 'cpf_cnpj' => '19131243000197', 'qualificacao' => 'Sócio', 'data_entrada' => '2020-01-02'],
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '18191717000123');
    $porId = collect($grafo['nos'])->keyBy('id');

    expect($porId)->toHaveCount(4)
        ->and($porId->where('tipo_informacao', 'localizacao')->first()['sub'])->toBe('SAO PAULO/SP');

    expect($porId->get('pj_18191717000123')['qsa_total'])->toBe(2);

    $mascarado = $porId->first(fn ($no) => $no['estado'] === GrafoService::NO_INCOMPLETO);
    expect($mascarado['rotulo'])->toBe('RENATA LANGE MOURA')
        ->and($mascarado['documento'])->toBeNull()
        ->and($mascarado['mascara'])->toBe('***009918**');

    // Sócio PJ com CNPJ inteiro é consultável.
    expect($porId->get('pj_19131243000197')['estado'])->toBe(GrafoService::NO_CONSULTAVEL);
});

it('distingue QSA vazio de sócios já conectados e liga o mesmo sócio a cada empresa', function () {
    $user = usuarioInvestigacao();
    $raiz = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '03007331000141',
        'razao_social' => 'MERCADO LIVRE BRASIL LTDA',
    ]);
    $empresaRelacionada = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA RELACIONADA LTDA',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $raiz, [
        'razao_social' => 'MERCADO LIVRE BRASIL LTDA',
        'qsa' => [
            ['nome' => 'SOCIO EM COMUM', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**'],
            ['nome' => 'EMPRESA RELACIONADA LTDA', 'tipo' => 'PJ', 'cpf_cnpj' => '19131243000197'],
        ],
    ]);
    resultadoDeConsultaNoCanvas($user, null, $empresaRelacionada, [
        'razao_social' => 'EMPRESA RELACIONADA LTDA',
        'qsa' => [
            ['nome' => 'SOCIO EM COMUM', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**'],
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '03007331000141');
    $socio = app(GrafoService::class)->idMascarado('***036521**', 'SOCIO EM COMUM');
    $arestasDoSocio = collect($grafo['arestas'])
        ->filter(fn (array $aresta) => $aresta['de'] === $socio || $aresta['para'] === $socio);
    $porId = collect($grafo['nos'])->keyBy('id');

    expect($arestasDoSocio)->toHaveCount(2)
        ->and($arestasDoSocio->pluck('para')->all())
        ->toEqualCanonicalizing(['pj_03007331000141', 'pj_19131243000197'])
        ->and($porId->get('pj_03007331000141')['qsa_total'])->toBe(2)
        ->and($porId->get('pj_19131243000197')['qsa_total'])->toBe(1);

    $empresaExterior = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '05528233000185',
        'razao_social' => 'MERCADOLIBRE, INC.',
    ]);
    resultadoDeConsultaNoCanvas($user, null, $empresaExterior, [
        'razao_social' => 'MERCADOLIBRE, INC.',
        'natureza_juridica' => 'Empresa Domiciliada no Exterior',
        'qsa' => [],
    ]);

    $grafoExterior = app(GrafoService::class)->derivar($user->id, '05528233000185');
    $noExterior = collect($grafoExterior['nos'])->firstWhere('id', 'pj_05528233000185');
    $dossieExterior = app(FichaCadastralPublica::class)->paraDossie([
        'status' => 'sucesso',
        'consultado_em' => '2026-08-24T05:09:24+00:00',
        'dados' => [
            'razao_social' => 'MERCADOLIBRE, INC.',
            'situacao_cadastral' => 'ATIVA',
            'natureza_juridica' => 'Empresa Domiciliada no Exterior',
            'qsa' => [],
        ],
    ]);
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $controller = (string) file_get_contents(app_path('Http/Controllers/Dashboard/InvestigacaoController.php'));

    expect($noExterior['qsa_total'])->toBe(0)
        ->and($noExterior['qsa_exterior'])->toBeTrue()
        ->and($dossieExterior['status'])->toBe('sucesso')
        ->and($dossieExterior['observacao'])->toContain('possui cadastro ativo no Brasil')
        ->and($dossieExterior['observacao'])->toContain('proprietários no exterior não estão disponíveis')
        ->and($dossieExterior['observacao'])->toContain('Em que empresas é sócio')
        ->and($javascript)->toContain('Cadastro ativo no Brasil; proprietários no exterior não disponíveis nesta consulta')
        ->toContain('Ficha encontrada na Minha Receita; o QSA brasileiro não publicou sócios')
        ->toContain('if (ficha.observacao) {')
        ->toContain('sócios publicados já estavam conectados')
        ->toContain("' já estava conectado'")
        ->and($controller)->toContain("'titulo' => 'Ficha cadastral e QSA brasileiro'")
        ->toContain('entidades domiciliadas no exterior podem ter ficha ativa e QSA vazio');
});

it('recompõe o CNPJ da matriz quando o QSA publica somente a raiz da sócia PJ', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '03007331000141',
        'razao_social' => 'MERCADO LIVRE BRASIL LTDA',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $cliente, [
        'razao_social' => 'MERCADO LIVRE BRASIL LTDA',
        'qsa' => [[
            'nome' => 'MERCADOLIBRE, INC.',
            'tipo' => 'PJ',
            'cpf_cnpj' => '05528233',
            'qualificacao' => 'Sócio Pessoa Jurídica Domiciliado no Exterior',
        ]],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '03007331000141');
    $socia = collect($grafo['nos'])->firstWhere('id', 'pj_05528233000185');

    expect($socia)->not->toBeNull()
        ->and($socia['estado'])->toBe(GrafoService::NO_CONSULTAVEL)
        ->and($socia['tipo_pessoa'])->toBe('PJ')
        ->and($socia['documento'])->toBe('05528233000185')
        ->and($socia['sub'])->toBe('05.528.233/0001-85')
        ->and($socia['sub'])->not->toContain('CPF');
});

it('reconhece o sócio mascarado que já está no cadastro e mantém a aresta ligada', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'SOCIEDADE ALVO',
    ]);

    // O CPF 084.036.521-78 tem máscara ***036521**.
    Participante::create([
        'cliente_id' => $cliente->id,
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'Fulano de Tal',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $cliente, [
        'razao_social' => 'SOCIEDADE ALVO',
        'qsa' => [
            ['nome' => 'FULANO DE TAL', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**', 'qualificacao' => 'Sócio-Administrador'],
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '18191717000123');
    $porId = collect($grafo['nos'])->keyBy('id');

    expect($porId->has('pf_08403652178'))->toBeTrue()
        ->and($porId->get('pf_08403652178')['estado'])->toBe(GrafoService::NO_CONSULTAVEL);

    // 🔴 O ponto do teste: a aresta tem de acompanhar o nó promovido. Sem o reaponte ela ficaria
    // apontando para o `masc_…` que sumiu, o canvas a descartaria, e a sociedade — o fato inteiro
    // do produto — sumiria da tela justamente quando se sabe MAIS sobre a pessoa.
    expect($grafo['arestas'])->toHaveCount(1)
        ->and($grafo['arestas'][0]['de'])->toBe('pf_08403652178')
        ->and($grafo['arestas'][0]['para'])->toBe('pj_18191717000123');
});

/**
 * 🔴 O sócio identificado NO MEIO da caminhada continua sendo caminhado.
 *
 * Quem nasce mascarado entra sem `documento` e por isso nunca era enfileirado; a identidade só era
 * resolvida depois da caminhada inteira, e o nó promovido ficava consultável e MUDO. O patrimônio
 * dele já estava em `bens_encontrados` — aparecia inteiro em `/app/bens` — e o canvas desenhava só
 * a empresa por onde ele entrou. Aqui: raiz é a empresa, o sócio é reconhecido pelo cadastro, e as
 * OUTRAS sociedades dele precisam aparecer.
 */
it('caminha pelo sócio identificado durante a derivação e traz as outras empresas dele', function () {
    $user = usuarioInvestigacao();
    $empresaRaiz = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'SOCIEDADE ALVO',
    ]);

    // O CPF 084.036.521-78 tem máscara ***036521**, e o nome do cadastro bate com o do QSA:
    // é o casamento que `promoverMascarados()` faz sozinho, sem perguntar.
    $socio = Participante::create([
        'cliente_id' => $empresaRaiz->id,
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $socio->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '45675379000178',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'OUTRA SOCIEDADE DELE LTDA',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['qualificacao_descricao' => 'Sócio-Administrador'],
    ]);

    resultadoDeConsultaNoCanvas($user, null, $empresaRaiz, [
        'razao_social' => 'SOCIEDADE ALVO',
        'qsa' => [
            ['nome' => 'FULANO DE TAL', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**', 'qualificacao' => 'Sócio-Administrador'],
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '18191717000123');
    $porId = collect($grafo['nos'])->keyBy('id');

    expect($porId->has('pf_08403652178'))->toBeTrue()
        ->and($porId->has('pj_45675379000178'))->toBeTrue()
        ->and($porId->get('pj_45675379000178')['estado'])->toBe(GrafoService::NO_CONSULTAVEL);

    $ligacoes = collect($grafo['arestas'])->where('de', 'pf_08403652178')->pluck('para')->all();

    expect($ligacoes)->toContain('pj_18191717000123')
        ->toContain('pj_45675379000178');
});

/**
 * A rede do Felipe, reduzida ao osso: raiz é o CPF da sócia, o quadro anda até a empresa dela e o
 * QSA dessa empresa devolve a MESMA pessoa, mascarada e com o nome civil inteiro. O cadastro dele
 * chama a pessoa de "Lucia"; a Receita publica "LUCIA ELIZABETE DEVECCHI". Nome não é chave de
 * identidade — e enquanto foi, o nó ficou incompleto para sempre com o CPF desenhado ao lado.
 */
function redeComSocioMascaradoDaRaiz(User $user, string $nomeNoCadastro = 'Beth'): void
{
    // O padrão é um APELIDO ("Beth"), não o primeiro nome: com "Lucia" o quadro identifica o sócio
    // sozinho (`GrafoService::promoverPeloQuadro`), e os testes que exercitam a pergunta, a
    // confirmação e a expansão do nó mascarado precisam dele incompleto.
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'razao_social' => $nomeNoCadastro,
    ]);

    $participante = Participante::create([
        'cliente_id' => $cliente->id,
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => $nomeNoCadastro,
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '18191717000123',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'SOCIEDADE ALVO',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['qualificacao_descricao' => 'Sócio-Administrador'],
    ]);

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'SOCIEDADE ALVO',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'SOCIEDADE ALVO',
        'qsa' => [
            ['nome' => 'LUCIA ELIZABETE DEVECCHI', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**', 'qualificacao' => 'Sócio-Administrador'],
        ],
    ]);
}

function investigacaoDaRede(User $user): Investigacao
{
    return Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lucia',
        'alvo_documento' => '08403652178',
    ]);
}

it('identifica sozinho o sócio mascarado quando o CPF do quadro é sócio da mesma empresa', function () {
    // A máscara sozinha vale ~1 em 1.000. Aqui ela vem com a SOCIEDADE: a base da Receita já diz
    // que a raiz é sócia desta empresa, e o QSA da empresa publica um sócio com a máscara da raiz.
    // Perguntar isso ao usuário era pedir que ele confirmasse o que o próprio quadro já prova.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user, 'Lucia');
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $grafo = app(GrafoService::class)->montar($user->id, '08403652178', investigacaoDaRede($user));
    $porId = collect($grafo['nos'])->keyBy('id');
    $raiz = $porId->get('pf_08403652178');

    expect($porId->has($noId))->toBeFalse()
        ->and(collect($grafo['nos'])->where('estado', GrafoService::NO_INCOMPLETO))->toBeEmpty()
        ->and($raiz['identificacao']['origem'])->toBe('automatica')
        ->and($raiz['identificacao']['no_id'])->toBe($noId)
        // O card mostra o nome civil da Receita; o apelido do cadastro continua visível.
        ->and($raiz['rotulo'])->toBe('LUCIA ELIZABETE DEVECCHI')
        ->and($raiz['meta']['tambem_aparece_como'])->toBe('Lucia')
        // Nada foi declarado em nome do usuário: a inferência é refeita a cada abertura.
        ->and(IdentidadeDeclarada::count())->toBe(0);

    // A sociedade continua desenhada — e uma vez só.
    expect($grafo['arestas'])->toHaveCount(1)
        ->and($grafo['arestas'][0]['de'])->toBe('pf_08403652178')
        ->and($grafo['arestas'][0]['para'])->toBe('pj_18191717000123');
});

it('"não é a mesma pessoa" no sócio identificado sozinho devolve o nó ao incompleto e não volta a inferir', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user, 'Lucia');
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'recusar',
        ])->assertOk();

    $porId = collect(app(GrafoService::class)->montar($user->id, '08403652178', $investigacao->fresh())['nos'])->keyBy('id');

    expect($porId->get($noId)['estado'])->toBe(GrafoService::NO_INCOMPLETO)
        ->and($porId->get($noId)['sugestoes'] ?? [])->toBe([])
        ->and($porId->get('pf_08403652178'))->not->toHaveKey('identificacao');
});

it('o QSA vazio de uma consulta mais nova não apaga os sócios que a anterior publicou', function () {
    // Investigação 4 (2026-09-25): a CND Federal de setembro gravou `qsa: []` para a empresa da
    // família, e o quadro perdeu as duas sócias — com elas, o cruzamento mãe-sócia.
    $user = usuarioInvestigacao();
    config()->set('rfb.enriquecimento_max', 0);
    redeComSocioMascaradoDaRaiz($user, 'Lucia');
    $empresa = Cliente::where('documento', '18191717000123')->firstOrFail();

    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'SOCIEDADE ALVO',
        'qsa' => [],
    ])->update(['consultado_em' => now()->addMinute()]);

    $grafo = app(GrafoService::class)->montar($user->id, '08403652178', investigacaoDaRede($user));
    $empresaNo = collect($grafo['nos'])->firstWhere('id', 'pj_18191717000123');

    expect($empresaNo['qsa_total'])->toBe(1)
        ->and(collect($grafo['nos'])->firstWhere('id', 'pf_08403652178')['identificacao']['origem'])->toBe('automatica');
});

it('só sugere o CPF do quadro quando o cadastro chama a pessoa por outro nome', function () {
    // "Beth" não é abreviação de LUCIA ELIZABETE DEVECCHI: sem o mesmo primeiro nome, máscara e
    // sociedade não bastam para afirmar identidade — a tela pergunta.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);

    $grafo = app(GrafoService::class)->montar($user->id, '08403652178', investigacaoDaRede($user));
    $mascarado = collect($grafo['nos'])->first(fn ($no) => $no['estado'] === GrafoService::NO_INCOMPLETO);

    expect($mascarado)->not->toBeNull()
        ->and($mascarado['documento'])->toBeNull()
        ->and($mascarado['sugestoes'])->toHaveCount(1)
        ->and($mascarado['sugestoes'][0]['documento'])->toBe('08403652178')
        ->and($mascarado['sugestoes'][0]['origem'])->toBe('raiz')
        ->and($mascarado['meta']['sugestao_identidade'])->toBe('Pode ser Beth');
});

it('promove o nó ao confirmar a identidade, junta com o nó que já existia e leva a aresta junto', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId,
            'documento' => '08403652178',
            'acao' => 'confirmar',
        ])
        ->assertOk()
        ->assertJsonPath('no_id_novo', 'pf_08403652178');

    $grafo = app(GrafoService::class)->montar($user->id, '08403652178', $investigacao->fresh());
    $porId = collect($grafo['nos'])->keyBy('id');

    expect($porId->has($noId))->toBeFalse()
        ->and($porId->get('pf_08403652178')['identificacao']['no_id'])->toBe($noId)
        ->and($porId->get('pf_08403652178')['meta']['identificado'])->toBe('Identidade confirmada por você')
        // O nome que a Receita publica não some: ele é a única pista de que a pessoa do cadastro
        // está abreviada, e é ele que precisa ser digitado em fonte que pede nome civil.
        ->and($porId->get('pf_08403652178')['meta']['nome_origem'])->toBe('LUCIA ELIZABETE DEVECCHI');

    // A sociedade continua desenhada — e uma vez só, porque os dois caminhos chegam à mesma empresa.
    expect($grafo['arestas'])->toHaveCount(1)
        ->and($grafo['arestas'][0]['de'])->toBe('pf_08403652178')
        ->and($grafo['arestas'][0]['para'])->toBe('pj_18191717000123');
});

it('não pergunta de novo a sugestão que o usuário recusou, e desfazer devolve o nó ao incompleto', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'recusar',
        ])->assertOk();

    $mascarado = collect(app(GrafoService::class)->montar($user->id, '08403652178', $investigacao->fresh())['nos'])
        ->first(fn ($no) => $no['estado'] === GrafoService::NO_INCOMPLETO);

    expect($mascarado['sugestoes'] ?? [])->toBe([]);

    // Confirmar depois de recusar vence: quem confirma acabou de dizer que é ela.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'confirmar',
        ])->assertOk();

    expect(IdentidadeDeclarada::where('decisao', IdentidadeDeclarada::RECUSADA)->count())->toBe(0);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'acao' => 'desfazer',
        ])->assertOk();

    $porId = collect(app(GrafoService::class)->montar($user->id, '08403652178', $investigacao->fresh())['nos'])->keyBy('id');
    expect($porId->get($noId)['estado'])->toBe(GrafoService::NO_INCOMPLETO)
        ->and($porId->get('pf_08403652178'))->not->toHaveKey('identificacao');
});

it('ignora a identidade declarada que deixou de bater com a máscara da origem', function () {
    // 🔴 A trava que impede o jsonb de virar fonte de fato. Um payload adulterado — ou uma origem
    // que trocou de sócio — não gruda CPF nenhum no nó: a declaração é reconferida na leitura.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    IdentidadeDeclarada::create([
        'user_id' => $user->id,
        'mascara' => '***036521**',
        'nome_canonico' => 'LUCIA ELIZABETE DEVECCHI',
        'documento' => '39053344705',
        'decisao' => IdentidadeDeclarada::CONFIRMADA,
        'investigacao_id' => $investigacao->id,
    ]);

    $porId = collect(app(GrafoService::class)->montar($user->id, '08403652178', $investigacao->fresh())['nos'])->keyBy('id');

    expect($porId->has('pf_39053344705'))->toBeFalse()
        ->and($porId->get($noId)['estado'])->toBe(GrafoService::NO_INCOMPLETO);
});

it('não deixa o autosave do canvas apagar a identidade declarada', function () {
    // O POST /salvar reescreve o `grafo` inteiro. Enquanto a identidade morou nesse jsonb, o
    // primeiro arraste de card depois de identificar um sócio desfazia a identificação; hoje ela
    // mora em `identidades_declaradas`, e este teste é a trava contra ela voltar para o layout.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'confirmar',
        ])->assertOk();

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'viewport' => ['x' => 10, 'y' => 20, 'zoom' => 1.2],
            'nos' => [['id' => 'pf_08403652178', 'x' => 40, 'y' => 50]],
        ])->assertOk();

    expect(IdentidadeDeclarada::where('decisao', IdentidadeDeclarada::CONFIRMADA)->pluck('documento')->all())
        ->toBe(['08403652178']);
});

it('oferece ao nó mascarado somente a busca local compatível com máscara e nome', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    fakeParticipacaoMascarada([
        'status' => 'nada_consta',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [],
        'encerradas' => [],
    ]);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $resposta = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?no_id='.$noId)
        ->assertOk()
        ->assertJson([
            'documento' => null,
            'provisorio' => true,
            'guardavel' => false,
        ])
        ->json();

    expect($resposta['alvo']['tipo'])->toBe('cpf_mascarado')
        ->and($resposta['expansoes'])->toHaveCount(1)
        ->and($resposta['expansoes'][0]['chaves'])->toBe(['participacao_societaria'])
        ->and($resposta['expansoes'][0]['orgao_nome'])->toBe('Receita Federal do Brasil')
        ->and($resposta['expansoes'][0]['orgao_logo'])->toBe('images/orgaos/receita-federal.svg')
        ->and($resposta['expansoes'][0]['execucao_local'])->toBeTrue()
        ->and($resposta['expansoes'][0]['disponivel'])->toBeTrue()
        ->and($resposta['expansoes'][0]['preco'])->toBe(0)
        ->and($resposta['expansoes'][0]['confirmacao_hipotese'])->toMatchArray([
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'mascara' => '***036521**',
            'competencia' => '2026-08',
            'total_empresas' => 0,
            'confianca' => 'INDÍCIO',
        ])
        ->and($resposta['expansoes'][0]['botao'])->toContain('hipótese');
});

it('expande o nó mascarado como indício sem criar participante e preserva a escolha no autosave', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [[
            // A própria empresa do QSA: esta aresta já existe como REGISTRO_OFICIAL.
            'cnpj' => '18191717000123',
            'qualificacao_descricao' => 'Sócio-Administrador',
            'data_entrada' => '2021-06-04',
        ], [
            'cnpj' => '06970798000180',
            'qualificacao_descricao' => 'Sócio',
            'data_entrada' => '2022-03-10',
        ]],
        'encerradas' => [],
    ]);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');
    $participantesAntes = Participante::count();

    // Payload direto sem o aceite não pode reproduzir o comportamento silencioso antigo.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/expandir-mascarado', ['no_id' => $noId])
        ->assertStatus(422);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/expandir-mascarado', [
            'no_id' => $noId,
            'hipotese_confirmada' => true,
        ])
        ->assertOk()
        ->assertJson(['success' => true, 'ja_expandida' => false]);

    $salva = $investigacao->fresh();
    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $salva);
    $arestaReencontrada = collect($grafo['arestas'])->first(fn (array $item) => $item['de'] === $noId
        && $item['para'] === 'pj_18191717000123');
    $arestaNova = collect($grafo['arestas'])->first(fn (array $item) => $item['de'] === $noId
        && $item['para'] === 'pj_06970798000180');

    expect($salva->expansoesMascaradas())->toBe([$noId])
        ->and($salva->expansoesMascaradasConfirmadas())->toBe([$noId])
        ->and(collect($grafo['nos'])->pluck('id'))->toContain('pj_18191717000123', 'pj_06970798000180')
        // Reencontrar pelo casamento máscara+nome não rebaixa o QSA oficial que já existia.
        ->and($arestaReencontrada)->not->toBeNull()
        ->and($arestaReencontrada['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL)
        // A empresa que nasceu somente da expansão continua corretamente marcada como indício.
        ->and($arestaNova)->not->toBeNull()
        ->and($arestaNova['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and(Participante::count())->toBe($participantesAntes);

    // O navegador não envia a chave gerida pelo servidor. Mesmo assim, mover um card não apaga a
    // expansão escolhida nem congela no jsonb as empresas devolvidas pela Receita.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'viewport' => ['x' => 12, 'y' => 20, 'zoom' => 1.1],
            'nos' => [['id' => $noId, 'x' => 80, 'y' => 120]],
            'expansoes_mascaradas' => ['masc_0000000000000000'],
        ])->assertOk();

    $aposAutosave = $investigacao->fresh();
    expect($aposAutosave->expansoesMascaradas())->toBe([$noId])
        ->and($aposAutosave->expansoesMascaradasConfirmadas())->toBe([$noId])
        ->and($aposAutosave->grafo)->not->toHaveKey('empresas_mascaradas');
});

it('esconde expansão legada até a hipótese ser revisada no modal novo', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-07',
        'confianca' => 'INDICIO',
        'ativas' => [['cnpj' => '06970798000180', 'qualificacao_descricao' => 'Sócio']],
        'encerradas' => [],
    ]);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Expansão anterior à confirmação',
        'alvo_documento' => '08403652178',
        'grafo' => ['expansoes_mascaradas' => [$noId]],
    ]);

    $antes = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    expect(collect($antes['nos'])->pluck('id'))->not->toContain('pj_06970798000180')
        ->and($investigacao->expansoesMascaradas())->toBe([$noId])
        ->and($investigacao->expansoesMascaradasConfirmadas())->toBe([]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?no_id='.$noId)
        ->assertOk()
        ->assertJsonPath('expansoes.0.ja_expandida', false)
        ->assertJsonPath('expansoes.0.botao', 'Revisar e adicionar como hipótese');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/expandir-mascarado', [
            'no_id' => $noId,
            'hipotese_confirmada' => true,
        ])->assertOk()->assertJsonPath('ja_expandida', false);

    $depois = $investigacao->fresh();
    expect($depois->expansoesMascaradasConfirmadas())->toBe([$noId])
        ->and(collect(app(GrafoService::class)->montarInvestigacao($user->id, $depois)['nos'])->pluck('id'))
        ->toContain('pj_06970798000180');
});

it('enriquece a empresa da hipótese e mantém a incerteza visível no nó e no dossiê', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-07',
        'confianca' => 'INDICIO',
        'ativas' => [[
            'cnpj' => '06970798000180',
            'qualificacao_descricao' => 'Sócio',
            'data_entrada' => '2004-05-07',
        ]],
        'encerradas' => [],
    ]);
    fakeFichaPublica([
        '06970798000180' => [
            'razao_social' => 'AGRINORTE COMERCIO E REPRESENTACAO DE INSUMOS AGRICOLAS LTDA',
            'nome_fantasia' => 'AGRINORTE',
            'situacao_cadastral' => 'ATIVA',
            'natureza_juridica' => 'Sociedade Empresária Limitada',
            'porte' => 'DEMAIS',
            'capital_social' => 250000,
            'data_inicio_atividade' => '2004-09-01',
            'cnaes' => [[
                'codigo' => 4683400,
                'descricao' => 'Comércio atacadista de defensivos agrícolas',
                'principal' => true,
            ]],
            'endereco' => [
                'tipo_logradouro' => 'AVENIDA',
                'logradouro' => 'TESTE',
                'numero' => '100',
                'municipio' => 'SINOP',
                'uf' => 'MT',
                'cep' => '78550000',
            ],
            'qsa' => [],
        ],
    ]);

    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/expandir-mascarado', [
            'no_id' => $noId,
            'hipotese_confirmada' => true,
        ])->assertOk();

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao->fresh());
    $empresa = collect($grafo['nos'])->firstWhere('id', 'pj_06970798000180');

    expect($empresa['rotulo'])->toBe('AGRINORTE COMERCIO E REPRESENTACAO DE INSUMOS AGRICOLAS LTDA')
        ->and($empresa['hipotese'])->toBeTrue()
        ->and($empresa['meta']['confianca'])->toContain('CPF não confirmado')
        ->and($empresa['meta']['capital_social'])->toBe('R$ 250.000,00')
        ->and($empresa['meta']['natureza_juridica'])->toBe('Sociedade Empresária Limitada')
        ->and($empresa['meta']['cnae_principal'])->toContain('Comércio atacadista');

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=06970798000180')
        ->assertOk()
        ->assertJsonPath('ficha_cadastral.status', 'sucesso')
        ->assertJsonPath('ficha_cadastral.itens.0.label', 'Razão social')
        ->assertJsonPath('ficha_cadastral.itens.0.valor', 'AGRINORTE COMERCIO E REPRESENTACAO DE INSUMOS AGRICOLAS LTDA')
        ->assertJsonFragment(['label' => 'Capital social', 'valor' => 'R$ 250.000,00']);

    $this->actingAs($user)
        ->get('/app/investigacao/'.$investigacao->id)
        ->assertOk()
        ->assertSee('id="inv-confirmar-expansao-mascarada"', false)
        ->assertSee('Adicionar vínculos como hipótese?', false)
        ->assertSee('Informar CPF e confirmar identidade', false);
});

it('recusa expansão mascarada forjada e investigação de outro usuário', function () {
    $dono = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($dono);
    fakeParticipacaoMascarada([
        'status' => 'nada_consta', 'competencia' => '2026-08', 'confianca' => 'INDICIO',
        'ativas' => [], 'encerradas' => [],
    ]);
    $investigacao = investigacaoDaRede($dono);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($dono)
        ->postJson('/app/investigacao/'.$investigacao->id.'/expandir-mascarado', [
            'no_id' => 'masc_0000000000000000',
            'hipotese_confirmada' => true,
        ])->assertStatus(422);

    $this->actingAs(usuarioInvestigacao())
        ->postJson('/app/investigacao/'.$investigacao->id.'/expandir-mascarado', [
            'no_id' => $noId,
            'hipotese_confirmada' => true,
        ])
        ->assertNotFound();

    expect($investigacao->fresh()->expansoesMascaradas())->toBe([])
        ->and($investigacao->fresh()->expansoesMascaradasConfirmadas())->toBe([]);
});

it('mantém a identidade declarada depois de excluir o quadro e em qualquer outra investigação', function () {
    // 🔴 O motivo de a declaração morar em `identidades_declaradas`, e não no jsonb da
    // investigação: quem excluía o quadro e reabria o mesmo documento tinha de identificar a mesma
    // pessoa de novo, e um segundo quadro (outra raiz, mesma sócia) nunca aproveitava a resposta.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'confirmar',
        ])->assertOk();

    $this->actingAs($user)->postJson('/app/investigacao/'.$investigacao->id.'/excluir')->assertOk();

    expect(Investigacao::count())->toBe(0)
        ->and(IdentidadeDeclarada::where('decisao', IdentidadeDeclarada::CONFIRMADA)->count())->toBe(1)
        // A investigação some; a declaração fica órfã, não morta.
        ->and(IdentidadeDeclarada::first()->investigacao_id)->toBeNull();

    // Quadro novo do MESMO documento: o sócio já nasce identificado, sem perguntar de novo.
    $novo = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lucia (de novo)',
        'alvo_documento' => '08403652178',
    ]);

    $porId = collect(app(GrafoService::class)->montar($user->id, '08403652178', $novo)['nos'])->keyBy('id');

    expect($porId->has($noId))->toBeFalse()
        ->and($porId->get('pf_08403652178')['meta']['identificado'])->toBe('Identidade confirmada por você');

    // E num quadro que começa pela EMPRESA, onde a mesma sócia aparece pelo QSA.
    $outro = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Pela empresa',
        'alvo_documento' => '18191717000123',
    ]);

    $daEmpresa = collect(app(GrafoService::class)->montar($user->id, '18191717000123', $outro)['nos'])->keyBy('id');

    expect($daEmpresa->has($noId))->toBeFalse()
        ->and($daEmpresa->get('pf_08403652178')['estado'])->toBe(GrafoService::NO_CONSULTAVEL);
});

it('não aplica no quadro de um usuário a identidade declarada por outro', function () {
    $dono = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($dono);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    IdentidadeDeclarada::create([
        'user_id' => usuarioInvestigacao()->id,
        'mascara' => '***036521**',
        'nome_canonico' => 'LUCIA ELIZABETE DEVECCHI',
        'documento' => '08403652178',
        'decisao' => IdentidadeDeclarada::CONFIRMADA,
    ]);

    $porId = collect(app(GrafoService::class)->derivar($dono->id, '08403652178')['nos'])->keyBy('id');

    expect($porId->get($noId)['estado'])->toBe(GrafoService::NO_INCOMPLETO);
});

it('conta na lista o que a exclusão vai apagar, para o modal não falar por alto', function () {
    // O `confirm()` nativo dizia "o arranjo se perde" e pronto. O modal diz o tamanho — e o
    // número tem de chegar à tela: a 1ª versão passou o mapa de identidades para um closure que
    // não o capturava, e a contagem saía zero em silêncio.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'confirmar',
        ])->assertOk();

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1],
            'nos' => [
                ['id' => 'pf_08403652178', 'x' => 10, 'y' => 10, 'nota' => 'sócia-administradora'],
                ['id' => 'man_teste', 'x' => 20, 'y' => 20, 'rotulo' => 'Hipótese'],
            ],
        ])->assertOk();

    $this->actingAs($user)
        ->get('/app/investigacao')
        ->assertOk()
        ->assertSee('data-inv-nos="2"', false)
        ->assertSee('data-inv-notas="1"', false)
        ->assertSee('data-inv-manuais="1"', false)
        ->assertSee('data-inv-identidades="1"', false)
        // E o modal não é mais o `confirm()` do navegador.
        ->assertSee('modal-excluir-investigacao', false);
});

it('não aceita identidade em investigação de outro usuário', function () {
    $dono = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($dono);
    $investigacao = investigacaoDaRede($dono);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $this->actingAs(usuarioInvestigacao())
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId, 'documento' => '08403652178', 'acao' => 'confirmar',
        ])
        ->assertStatus(404);

    expect(IdentidadeDeclarada::count())->toBe(0);
});

it('não deixa o layout salvo reescrever o fato do nó', function () {
    $user = usuarioInvestigacao();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'RAZÃO VERDADEIRA',
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '18191717000123',
        'grafo' => [
            'viewport' => ['x' => 10, 'y' => 20, 'zoom' => 1.5],
            'nos' => [[
                'id' => 'pj_18191717000123',
                'x' => 300, 'y' => 120,
                'fixado' => true,
                // Campos plantados: se o merge os aceitasse, a tela afirmaria como verdade um
                // texto que veio do POST do cliente.
                'rotulo' => 'RAZÃO INVENTADA',
                'estado' => 'raiz',
                'bem' => ['tipo' => 'imovel_urbano'],
                'meta' => ['situacao_cadastral' => 'BAIXADA'],
            ]],
        ],
    ]);

    $grafo = app(GrafoService::class)->montar($user->id, '18191717000123', $investigacao);
    $no = collect($grafo['nos'])->firstWhere('id', 'pj_18191717000123');

    expect($no['rotulo'])->toBe('RAZÃO VERDADEIRA')
        ->and($no['bem'])->toBeNull()
        ->and($no['meta'])->not->toHaveKey('situacao_cadastral');

    // O que É de layout atravessa.
    expect($no['x'])->toBe(300.0)
        ->and($no['y'])->toBe(120.0)
        ->and($no['fixado'])->toBeTrue()
        ->and($grafo['viewport']['zoom'])->toBe(1.5);
});

it('grava apenas layout quando o canvas salva', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Antes',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'nome' => 'Depois',
            'viewport' => ['x' => 5, 'y' => 6, 'zoom' => 0.75, 'layout_version' => 2],
            'nos' => [[
                'id' => 'pj_18191717000123',
                'x' => 40, 'y' => 80,
                'fixado' => true,
                'nota' => 'anotação do usuário',
                'rotulo' => 'tentativa de plantar fato',
            ]],
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $salvo = $investigacao->fresh();
    $no = $salvo->grafo['nos'][0];

    expect($salvo->nome)->toBe('Depois')
        ->and($salvo->grafo['viewport']['layout_version'])->toBe(2)
        // `(float)` porque o jsonb devolve 40 e não 40.0 — o Postgres não guarda a casa vazia.
        ->and((float) $no['x'])->toBe(40.0)
        ->and($no['fixado'])->toBeTrue()
        ->and($no['nota'])->toBe('anotação do usuário')
        // Nó que não é `man_…` não carrega rótulo próprio: o nome vem sempre do cadastro.
        ->and($no)->not->toHaveKey('rotulo');
});

it('mantém o nó manual no round-trip sem deixá-lo reescrever um fato derivado', function () {
    $user = usuarioInvestigacao();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'RAZÃO DERIVADA',
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'viewport' => ['x' => 12, 'y' => 24, 'zoom' => 1],
            'nos' => [
                [
                    'id' => 'man_anotacao-livre',
                    'x' => 160,
                    'y' => 80,
                    'rotulo' => 'Possível interposta pessoa',
                    'sub' => 'Confirmar vínculo antes de consultar',
                    'nota' => 'Hipótese de trabalho',
                    // Campos de fato não têm lugar nem no manual.
                    'estado' => 'raiz',
                    'bem' => ['tipo' => 'imovel_urbano'],
                ],
                [
                    'id' => 'pj_18191717000123',
                    'x' => 20,
                    'y' => 30,
                    'rotulo' => 'FATO PLANTADO',
                ],
            ],
        ])
        ->assertOk();

    $grafo = app(GrafoService::class)->montar($user->id, '18191717000123', $investigacao->fresh());
    $porId = collect($grafo['nos'])->keyBy('id');
    $manual = $porId->get('man_anotacao-livre');

    expect($manual)->not->toBeNull()
        ->and($manual['estado'])->toBe('manual')
        ->and($manual['rotulo'])->toBe('Possível interposta pessoa')
        ->and($manual['sub'])->toBe('Confirmar vínculo antes de consultar')
        ->and($manual['nota'])->toBe('Hipótese de trabalho')
        ->and($manual['x'])->toBe(160.0)
        ->and($manual['bem'])->toBeNull()
        ->and($porId->get('pj_18191717000123')['rotulo'])->toBe('RAZÃO DERIVADA');
});

it('liga manualmente qualquer par de elementos e mantém o vínculo separado dos fatos', function () {
    $user = usuarioInvestigacao();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'EMPRESA INVESTIGADA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Vínculos manuais',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'nos' => [
                ['id' => 'pj_18191717000123', 'x' => 0, 'y' => 0],
                ['id' => 'man_peticao', 'x' => 400, 'y' => 0, 'rotulo' => 'Nota da petição'],
            ],
            'arestas_manuais' => [[
                'id' => 'lnk_peticao_empresa',
                'de' => 'man_peticao',
                'para' => 'pj_18191717000123',
                'rotulo' => 'mencionada na petição',
                // Campos de fato não atravessam a fronteira da anotação.
                'confianca' => Bem::CONFIANCA_CONFIRMADO,
                'fonte' => 'inventada',
            ]],
        ])
        ->assertOk();

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao->fresh());
    $aresta = collect($grafo['arestas'])->firstWhere('id', 'lnk_peticao_empresa');

    expect($aresta)->toMatchArray([
        'de' => 'man_peticao',
        'para' => 'pj_18191717000123',
        'rotulo' => 'mencionada na petição',
        'vinculo' => 'manual',
        'manual' => true,
    ])->and($aresta)->not->toHaveKeys(['fonte', 'confianca']);
});

it('reserva o prefixo lnk para impedir colisão de vínculo manual com aresta derivada', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Integridade dos vínculos',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'nos' => [
                ['id' => 'pj_18191717000123', 'x' => 0, 'y' => 0],
                ['id' => 'man_peticao', 'x' => 400, 'y' => 0, 'rotulo' => 'Petição'],
            ],
            'arestas_manuais' => [[
                'id' => 'e_pj_18191717000123__man_peticao__socio',
                'de' => 'pj_18191717000123',
                'para' => 'man_peticao',
                'rotulo' => 'Forjada',
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('arestas_manuais.0.id');
});

it('remove de verdade nós e arestas do quadro sem apagar o fato de origem', function () {
    $user = usuarioInvestigacao();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'FATO QUE CONTINUA NO CADASTRO',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Remoção do quadro',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'nos' => [['id' => 'pj_18191717000123', 'x' => 0, 'y' => 0]],
            'nos_removidos' => ['pj_18191717000123'],
            'arestas_removidas' => ['relacao_que_o_usuario_removeu'],
        ])
        ->assertOk();

    $salva = $investigacao->fresh();
    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $salva);

    expect($grafo['nos'])->toBe([])
        ->and($grafo['nos_removidos'])->toBe(['pj_18191717000123'])
        ->and($grafo['arestas_removidas'])->toBe(['relacao_que_o_usuario_removeu'])
        ->and($grafo['nos_removidos_detalhes'][0])->toMatchArray([
            'id' => 'pj_18191717000123',
            'rotulo' => 'FATO QUE CONTINUA NO CADASTRO',
            'disponivel' => true,
        ])
        ->and($grafo['arestas_removidas_detalhes'][0])->toMatchArray([
            'id' => 'relacao_que_o_usuario_removeu',
            'disponivel' => false,
        ])
        ->and(Cliente::where('documento', '18191717000123')->exists())->toBeTrue();

    // Autosave posterior preserva as lápides enviadas pelo canvas; o nó não reaparece na abertura.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'viewport' => ['x' => 12, 'y' => 20, 'zoom' => 1],
            'nos_removidos' => ['pj_18191717000123'],
            'arestas_removidas' => ['relacao_que_o_usuario_removeu'],
        ])->assertOk();

    expect(app(GrafoService::class)->montarInvestigacao($user->id, $salva->fresh())['nos'])->toBe([]);
});

it('rederiva os detalhes de item removido para permitir restauração sem salvar fato no layout', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'PESSOA INVESTIGADA',
    ]);
    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '19131243000197',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'EMPRESA REMOVIDA LTDA',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['qualificacao_descricao' => 'Sócio-Administrador'],
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Restauração de vínculo',
        'alvo_documento' => '08403652178',
    ]);
    $derivado = app(GrafoService::class)->derivarInvestigacao($user->id, $investigacao);
    $arestaId = $derivado['arestas'][0]['id'];

    $investigacao->forceFill(['grafo' => [
        'nos_removidos' => ['pj_19131243000197'],
        'arestas_removidas' => [$arestaId],
    ]])->save();

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao->fresh());
    $noRemovido = $grafo['nos_removidos_detalhes'][0];
    $arestaRemovida = $grafo['arestas_removidas_detalhes'][0];

    expect(collect($grafo['nos'])->pluck('id')->all())->toBe(['pf_08403652178'])
        ->and($noRemovido['rotulo'])->toContain('EMPRESA REMOVIDA LTDA')
        ->and($noRemovido['relacoes'][0])->toMatchArray([
            'no_id' => 'pf_08403652178',
            'vinculo' => 'Sócio-Administrador',
        ])
        ->and($arestaRemovida)->toMatchArray([
            'id' => $arestaId,
            'de' => 'pf_08403652178',
            'para' => 'pj_19131243000197',
            'disponivel' => true,
        ]);
});

it('insere imagem privada como elemento manual do fluxo', function () {
    Storage::fake('local');
    $user = usuarioInvestigacao();
    $nomeMuitoLongo = str_repeat('fachada-observada-', 10).'.png';
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Evidências visuais',
        'alvo_documento' => '18191717000123',
    ]);

    $upload = $this->actingAs($user)
        ->post('/app/investigacao/'.$investigacao->id.'/imagem', [
            'imagem' => UploadedFile::fake()->image($nomeMuitoLongo, 800, 600),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJson(['success' => true])
        ->json();

    expect($upload['arquivo_id'])->toBeString()
        ->and($upload['url'])->toContain('/app/arquivos/')
        ->and(mb_strlen($upload['nome']))->toBeLessThanOrEqual(120)
        ->and(Storage::disk('local')->allFiles("arquivos/{$user->id}"))->toHaveCount(1);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'nos' => [[
                'id' => 'img_evidencia_fachada',
                'tipo_manual' => 'imagem',
                'arquivo_id' => $upload['arquivo_id'],
                'rotulo' => $upload['nome'],
                'sub' => 'Imagem enviada por você',
                'x' => 300,
                'y' => 120,
            ]],
        ])->assertOk();

    $imagem = collect(app(GrafoService::class)
        ->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->firstWhere('id', 'img_evidencia_fachada');

    expect($imagem)->toMatchArray([
        'estado' => 'manual',
        'tipo_manual' => 'imagem',
        'rotulo' => $upload['nome'],
        'arquivo_id' => $upload['arquivo_id'],
    ])->and($imagem['imagem_url'])->toContain('/app/arquivos/');

    $this->actingAs(usuarioInvestigacao())
        ->get($imagem['imagem_url'])
        ->assertNotFound();
});

it('recusa documento inválido ao abrir uma investigação', function () {
    $user = usuarioInvestigacao();

    $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '123'])
        ->assertStatus(422)
        ->assertJsonPath('campo', 'documento');
});

it('abre investigação por máscara e nome sem criar participante nem inventar CPF', function () {
    $user = usuarioInvestigacao();

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'documento' => '***.036.521-**',
            'nome' => 'Lúcia Elizabete Devecchi',
        ])
        ->assertOk();

    $investigacao = Investigacao::findOrFail($resposta->json('id'));

    expect($investigacao->alvo_tipo)->toBe(Investigacao::ALVO_CPF_MASCARADO)
        ->and($investigacao->alvo_documento)->toBe('***036521**')
        ->and($investigacao->alvo_nome)->toBe('Lúcia Elizabete Devecchi')
        ->and($investigacao->alvo_nome_canonico)->toBe('LUCIA ELIZABETE DEVECCHI')
        ->and(Participante::count())->toBe(0)
        ->and(Cliente::count())->toBe(0);
});

it('exige nome completo na investigação por máscara', function () {
    $user = usuarioInvestigacao();

    $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '***036521**'])
        ->assertStatus(422)
        ->assertJsonPath('campo', 'nome')
        ->assertJsonPath('error', 'Para pesquisar um CPF mascarado, informe o nome civil completo do alvo.');
});

it('reabre máscara e nome iguais, mas separa pessoas diferentes que compartilham a máscara', function () {
    $user = usuarioInvestigacao();

    $lucia = $this->actingAs($user)->postJson('/app/investigacao', [
        'documento' => '***036521**', 'nome' => 'Lúcia Elizabete Devecchi',
    ])->json('id');
    $mesma = $this->actingAs($user)->postJson('/app/investigacao', [
        'documento' => '***.036.521-**', 'nome' => 'LUCIA ELIZABETE DEVECCHI',
    ])->json('id');
    $outra = $this->actingAs($user)->postJson('/app/investigacao', [
        'documento' => '***036521**', 'nome' => 'Maria de Souza',
    ])->json('id');

    expect($mesma)->toBe($lucia)
        ->and($outra)->not->toBe($lucia)
        ->and(Investigacao::count())->toBe(2);
});

it('deriva empresas da máscara e nome sempre como indício, sem persistir pessoa', function () {
    $user = usuarioInvestigacao();
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [[
            'cnpj' => '18191717000123',
            'qualificacao_descricao' => 'Sócio-Administrador',
            'data_entrada' => '2022-01-10',
        ]],
        'encerradas' => [],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lúcia Elizabete Devecchi',
        'alvo_tipo' => Investigacao::ALVO_CPF_MASCARADO,
        'alvo_documento' => '***036521**',
        'alvo_nome' => 'Lúcia Elizabete Devecchi',
        'alvo_nome_canonico' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $raiz = collect($grafo['nos'])->firstWhere('raiz_provisoria', true);

    expect($raiz['estado'])->toBe(GrafoService::NO_INCOMPLETO)
        ->and($raiz['documento'])->toBeNull()
        ->and($raiz['mascara'])->toBe('***036521**')
        ->and(collect($grafo['nos'])->pluck('id'))->toContain('pj_18191717000123')
        ->and($grafo['arestas'])->toHaveCount(1)
        ->and($grafo['arestas'][0]['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and($grafo['arestas'][0]['vinculo'])->toBe(Bem::VINCULO_SOCIO)
        ->and(Participante::count())->toBe(0);
});

it('sugere CPF conhecido para a raiz mascarada e só promove depois da confirmação', function () {
    $user = usuarioInvestigacao();
    fakeParticipacaoMascarada([
        'status' => 'nada_consta', 'competencia' => '2026-08', 'confianca' => 'INDICIO',
        'ativas' => [], 'encerradas' => [],
    ]);
    Participante::create([
        'user_id' => $user->id,
        'cliente_id' => Cliente::create([
            'user_id' => $user->id,
            'tipo_pessoa' => 'PJ',
            'documento' => '18191717000123',
            'razao_social' => 'Empresa própria',
            'is_empresa_propria' => true,
        ])->id,
        'documento' => '08403652178',
        'razao_social' => 'Lúcia Elizabete Devecchi',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lúcia Elizabete Devecchi',
        'alvo_tipo' => Investigacao::ALVO_CPF_MASCARADO,
        'alvo_documento' => '***036521**',
        'alvo_nome' => 'Lúcia Elizabete Devecchi',
        'alvo_nome_canonico' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    $antes = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos']);
    $raiz = $antes->firstWhere('raiz_provisoria', true);

    expect($raiz['documento'])->toBeNull()
        ->and($raiz['sugestoes'][0]['documento'])->toBe('08403652178');

    $this->actingAs($user)->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
        'no_id' => $raiz['id'],
        'documento' => '08403652178',
        'acao' => 'confirmar',
    ])->assertOk();

    $depois = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao->fresh())['nos']);
    expect($depois->firstWhere('id', 'pf_08403652178')['documento'])->toBe('08403652178')
        // A pessoa já existia antes do quadro neste teste, mas a confirmação não cria outra linha.
        ->and(Participante::count())->toBe(1);
});

it('confirma a hipótese mascarada sem elevar confiança ou criar participante', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Hipótese',
        'alvo_tipo' => Investigacao::ALVO_CPF_MASCARADO,
        'alvo_documento' => '***036521**',
        'alvo_nome' => 'Lúcia Elizabete Devecchi',
        'alvo_nome_canonico' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/confirmar-hipotese')
        ->assertOk()
        ->assertJsonStructure(['confirmada_em']);

    expect($investigacao->fresh()->alvo_confirmado_em)->not->toBeNull()
        ->and(Participante::count())->toBe(0)
        ->and(IdentidadeDeclarada::count())->toBe(0);
});

it('reabre a mesma investigação em vez de duplicar o quadro do documento', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $primeira = $this->actingAs($user)->postJson('/app/investigacao', ['documento' => '18191717000123'])->json('id');
    $segunda = $this->actingAs($user)->postJson('/app/investigacao', ['documento' => '18.191.717/0001-23'])->json('id');

    expect($segunda)->toBe($primeira)
        ->and(Investigacao::doUsuario($user->id)->count())->toBe(1);
});

it('guarda o CNPJ aberto como Cliente com a razão oficial, sem criar participante', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([
        '03007331000141' => ['razao_social' => 'MERCADO LIVRE BRASIL LTDA'],
    ]);

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '03.007.331/0001-41'])
        ->assertOk()
        ->assertJsonPath('cliente_motivo', null)
        ->assertJsonPath('cliente.criado', true);

    $investigacao = Investigacao::findOrFail($resposta->json('id'));
    $cliente = Cliente::where('user_id', $user->id)->where('documento', '03007331000141')->first();

    expect($investigacao->nome)->toBe('MERCADO LIVRE BRASIL LTDA')
        ->and($cliente)->not->toBeNull()
        ->and($cliente->nome)->toBe('MERCADO LIVRE BRASIL LTDA')
        ->and($cliente->razao_social)->toBe('MERCADO LIVRE BRASIL LTDA')
        ->and($cliente->tipo_pessoa)->toBe('PJ')
        ->and($cliente->origem_tipo)->toBe('INVESTIGACAO')
        ->and($cliente->origem_ref['investigacao_id'] ?? null)->toBe($investigacao->id)
        // PJ não é titular de dado pessoal: nada de bloco LGPD na trilha.
        ->and($cliente->origem_ref)->not->toHaveKey('lgpd')
        ->and((int) $investigacao->alvo_cliente_id)->toBe($cliente->id)
        // Só a RAIZ nasce sozinha. Relacionado continua exigindo clique, nó a nó.
        ->and(Participante::where('user_id', $user->id)->where('documento', '03007331000141')->exists())->toBeFalse();
});

/**
 * CNPJ nunca é barrado por falta de razão social. A origem pública cai de vez em quando, e um
 * canvas que não abre porque a minhareceita está fora do ar troca um cadastro faltando por uma
 * tela inteira faltando.
 */
it('abre o quadro do CNPJ mesmo sem razão social, deixando o cliente pendente com motivo', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '18191717000123'])
        ->assertOk()
        ->assertJsonPath('cliente', null)
        ->assertJsonPath('cliente_motivo', 'nome_pendente');

    expect(Cliente::where('user_id', $user->id)->where('documento', '18191717000123')->exists())->toBeFalse();
});

/**
 * Abrir NÃO exige cadastro (2026-08-28): quem tem só o CPF — o caso de quem acabou de receber uma
 * intimação — entra no quadro. Nada é consultado, nada é cobrado e nada de dado pessoal novo entra
 * na conta: o cliente simplesmente não nasce, e o motivo vai declarado para a tela mostrar o alvo
 * com cadastro pendente.
 */
it('abre investigação de CPF sem nome, com o cadastro pendente e o motivo declarado', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '084.036.521-78'])
        ->assertOk()
        ->assertJsonPath('cliente', null)
        ->assertJsonPath('cliente_motivo', GuardarRaizComoCliente::MOTIVO_NOME);

    expect(Investigacao::doUsuario($user->id)->count())->toBe(1)
        ->and((int) Investigacao::findOrFail($resposta->json('id'))->alvo_cliente_id)->toBe(0)
        ->and(Cliente::where('user_id', $user->id)->where('documento', '08403652178')->exists())->toBeFalse();
});

/**
 * 🔴 Nome digitado é intenção declarada de GUARDAR o alvo agora — e guardar PF é tratar dado
 * pessoal. Aqui a finalidade continua barrando: deixar passar abriria o quadro e engoliria o
 * cadastro em silêncio, que é pior que o 422 (o usuário digitou o nome justamente para cadastrar).
 */
it('recusa abrir investigação de CPF com nome e sem finalidade declarada', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'documento' => '084.036.521-78',
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
        ])
        ->assertStatus(422)
        ->assertJsonPath('campo', 'finalidade');

    expect(Investigacao::doUsuario($user->id)->count())->toBe(0)
        ->and(Cliente::where('user_id', $user->id)->where('documento', '08403652178')->exists())->toBeFalse();
});

it('guarda o CPF aberto como Cliente com a finalidade na trilha e o nascimento no perfil PF', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'documento' => '084.036.521-78',
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'nascimento' => '1959-04-10',
            'finalidade' => 'Localização patrimonial para cumprimento de sentença',
        ])
        ->assertOk()
        ->assertJsonPath('cliente_motivo', null)
        ->assertJsonPath('cliente.criado', true);

    $investigacao = Investigacao::findOrFail($resposta->json('id'));
    $cliente = Cliente::where('user_id', $user->id)->where('documento', '08403652178')->firstOrFail();

    expect($investigacao->finalidadeDeclarada())->toBe('Localização patrimonial para cumprimento de sentença')
        ->and((int) $investigacao->alvo_cliente_id)->toBe($cliente->id)
        ->and($cliente->tipo_pessoa)->toBe('PF')
        ->and($cliente->nome)->toBe('LUCIA ELIZABETE DEVECCHI')
        // PF guarda o nome em `nome`; `razao_social` é do PJ.
        ->and($cliente->razao_social)->toBeNull()
        ->and($cliente->origem_tipo)->toBe('INVESTIGACAO')
        ->and($cliente->origem_ref['lgpd']['finalidade'] ?? null)
        ->toBe('Localização patrimonial para cumprimento de sentença')
        // A data de nascimento não mora em `clientes`: o perfil PF durável é `priv_cpf_cadastro`,
        // de onde o painel do nó desconta o requisito das fontes que a exigem.
        ->and(app(\App\Services\PrivCpfDataService::class)->identidadeConhecida('08403652178')['birthdate'] ?? null)
        ->toBe('1959-04-10');
});

/**
 * Abrir o quadro de quem VOCÊ JÁ CADASTROU não trata dado pessoal novo — e por isso não cobra
 * declaração. Barrar aqui seria exigir base legal de uma operação que não cria nada: o cliente já
 * existe, o nome vem do acervo e a ação só liga a FK.
 */
it('não exige finalidade para abrir CPF que já é cliente da conta', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'nome' => 'Lucia',
    ]);

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '084.036.521-78'])
        ->assertOk()
        ->assertJsonPath('cliente_motivo', null)
        ->assertJsonPath('cliente.criado', false);

    expect((int) Investigacao::findOrFail($resposta->json('id'))->alvo_cliente_id)->toBe($cliente->id)
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(1);
});

/**
 * Reabrir NUNCA passa a exigir o que a regra nova pede: quem abriu antes dela não pode ser barrado
 * por ela. O segundo POST devolve o mesmo quadro, sem nome, sem finalidade e sem 422.
 */
it('reabre investigação de CPF antiga sem exigir nome nem finalidade', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    $antiga = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Caso antigo',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => '08403652178',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao', ['documento' => '084.036.521-78'])
        ->assertOk()
        ->assertJsonPath('id', $antiga->id)
        // Sem nome nem finalidade, o cadastro fica pendente — mas o quadro abre. O motivo é o
        // NOME: é o primeiro que falta, e é sem ele que não há cadastro possível.
        ->assertJsonPath('cliente_motivo', 'nome_pendente');
});

it('enriquece título-placeholder ao reabrir e preserva título escolhido pelo usuário', function () {
    fakeFichaPublica([
        '03007331000141' => ['razao_social' => 'MERCADO LIVRE BRASIL LTDA'],
    ]);

    $userPlaceholder = usuarioInvestigacao();
    $placeholder = Investigacao::create([
        'user_id' => $userPlaceholder->id,
        'nome' => '03.007.331/0001-41',
        'alvo_documento' => '03007331000141',
    ]);

    $this->actingAs($userPlaceholder)
        ->postJson('/app/investigacao', ['documento' => '03007331000141'])
        ->assertOk()
        ->assertJsonPath('id', $placeholder->id);

    $userTituloProprio = usuarioInvestigacao();
    $tituloProprio = Investigacao::create([
        'user_id' => $userTituloProprio->id,
        'nome' => 'Caso estratégico do cliente',
        'alvo_documento' => '03007331000141',
    ]);

    $this->actingAs($userTituloProprio)
        ->postJson('/app/investigacao', ['documento' => '03007331000141'])
        ->assertOk()
        ->assertJsonPath('id', $tituloProprio->id);

    expect($placeholder->fresh()->nome)->toBe('MERCADO LIVRE BRASIL LTDA')
        ->and($tituloProprio->fresh()->nome)->toBe('Caso estratégico do cliente');
});

it('mostra a vitrine em breve para quem não é admin e a tela real para quem é', function () {
    $comum = usuarioInvestigacao(false);
    $this->actingAs($comum)->get('/app/investigacao')
        ->assertOk()
        ->assertSee('Em breve', false);

    $admin = usuarioInvestigacao(true);
    $this->actingAs($admin)->get('/app/investigacao')
        ->assertOk()
        ->assertSee('Quem você quer investigar?', false);
});

it('não usa no canvas o modal de associação do painel de consultas', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '18191717000123',
    ]);

    // O canvas guarda num clique sem o modal genérico: a posição decide o destino.
    $this->actingAs($user)
        ->get('/app/investigacao/'.$investigacao->id)
        ->assertOk()
        ->assertDontSee('id="modal-alvo-assoc"', false)
        ->assertDontSee('Novo alvo de consulta', false)
        ->assertDontSee('Adicionar alvo', false);
});

it('guarda o alvo principal como cliente e liga a investigação sem criar participante', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Empresa alvo',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => '18191717000123',
            'nome' => 'EMPRESA ALVO LTDA',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
            // O servidor ignora a tentativa de mandar a raiz para a empresa própria.
            'associacao' => 'propria',
            'papel' => 'contraparte_comercial',
        ])
        ->assertOk()
        ->assertJson(['status' => 'criado', 'tipo' => 'cliente']);

    $cliente = Cliente::where('user_id', $user->id)->where('documento', '18191717000123')->first();

    expect($cliente)->not->toBeNull()
        ->and($cliente->origem_tipo)->toBe('INVESTIGACAO')
        ->and(data_get($cliente->origem_ref, 'investigacao_id'))->toBe($investigacao->id)
        ->and($investigacao->fresh()->alvo_cliente_id)->toBe($cliente->id)
        ->and(Participante::where('user_id', $user->id)->where('documento', '18191717000123')->exists())->toBeFalse();
});

it('oferece e executa a promoção quando a raiz antiga ainda é participante', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => '18191717000123',
        'tipo_documento' => 'PJ',
        'razao_social' => 'EMPRESA ALVO LTDA · Sócio-Administrador',
        'papel' => 'investigado',
        'origem_tipo' => 'INVESTIGACAO',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Empresa alvo',
        'alvo_documento' => $participante->documento,
    ]);

    fakeFichaPublica([
        $participante->documento => ['razao_social' => 'EMPRESA ALVO LTDA'],
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento='.$participante->documento)
        ->assertOk()
        ->assertJsonPath('alvo.tipo', 'participante')
        ->assertJsonPath('guardavel', true)
        ->assertJsonPath('cadastro_destino', 'cliente')
        ->assertJsonPath('nome_sugerido', 'EMPRESA ALVO LTDA');

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => $participante->documento,
            'nome' => 'EMPRESA ALVO LTDA',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
        ])
        ->assertOk()
        ->assertJson(['status' => 'criado', 'tipo' => 'cliente', 'consolidado' => true]);

    $cliente = Cliente::where('user_id', $user->id)->where('documento', $participante->documento)->first();

    expect($cliente)->not->toBeNull()
        ->and($cliente->razao_social)->toBe('EMPRESA ALVO LTDA')
        ->and($investigacao->fresh()->alvo_cliente_id)->toBe($cliente->id)
        ->and(Participante::whereKey($participante->id)->exists())->toBeFalse();
});

it('guarda entidade relacionada como participante investigado do cliente raiz', function () {
    $user = usuarioInvestigacao();
    $raiz = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'EMPRESA ALVO LTDA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'alvo_cliente_id' => $raiz->id,
        'nome' => 'Empresa alvo',
        'alvo_documento' => $raiz->documento,
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => '19131243000197',
            'nome' => 'EMPRESA RELACIONADA LTDA',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
            // Payload hostil não promove relacionado a cliente.
            'associacao' => 'novo_cliente',
            'papel' => 'contraparte_comercial',
        ])
        ->assertOk()
        ->assertJson(['status' => 'criado', 'tipo' => 'participante']);

    $participante = Participante::where('user_id', $user->id)->where('documento', '19131243000197')->first();

    expect($participante)->not->toBeNull()
        ->and($participante->cliente_id)->toBe($raiz->id)
        ->and($participante->papel)->toBe('investigado')
        ->and($participante->origem_tipo)->toBe('INVESTIGACAO')
        ->and(data_get($participante->origem_ref, 'investigacao_id'))->toBe($investigacao->id)
        ->and(Cliente::where('user_id', $user->id)->where('documento', '19131243000197')->exists())->toBeFalse();
});

it('reutiliza cliente raiz existente sem alterar sua origem nem duplicá-lo', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'CLIENTE JÁ EXISTENTE',
        'origem_tipo' => 'MANUAL',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Nova diligência',
        'alvo_documento' => $cliente->documento,
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => $cliente->documento,
            'nome' => 'NOME QUE NÃO DEVE SOBRESCREVER',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
        ])
        ->assertOk()
        ->assertJson(['status' => 'existente', 'tipo' => 'cliente', 'id' => $cliente->id]);

    expect(Cliente::where('user_id', $user->id)->where('documento', $cliente->documento)->count())->toBe(1)
        ->and($cliente->fresh()->origem_tipo)->toBe('MANUAL')
        ->and($investigacao->fresh()->alvo_cliente_id)->toBe($cliente->id);
});

it('preserva participante preexistente de outro cliente em vez de movê-lo silenciosamente', function () {
    $user = usuarioInvestigacao();
    $raiz = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'RAIZ DA INVESTIGAÇÃO',
    ]);
    $outroCliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '03007331000141',
        'razao_social' => 'OUTRO CLIENTE',
    ]);
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $outroCliente->id,
        'documento' => '19131243000197',
        'razao_social' => 'ENTIDADE PREEXISTENTE',
        'papel' => 'contraparte_comercial',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'alvo_cliente_id' => $raiz->id,
        'nome' => 'Investigação',
        'alvo_documento' => $raiz->documento,
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => $participante->documento,
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
        ])
        ->assertStatus(409)
        ->assertJson(['conflito_vinculo' => true]);

    expect($participante->fresh()->cliente_id)->toBe($outroCliente->id)
        ->and($participante->fresh()->papel)->toBe('contraparte_comercial');
});

it('exige que a raiz seja cliente antes de guardar uma entidade relacionada', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Empresa alvo',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => '19131243000197',
            'nome' => 'EMPRESA RELACIONADA LTDA',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
        ])
        ->assertStatus(422)
        ->assertJson(['requer_cliente_raiz' => true]);

    expect(Participante::where('user_id', $user->id)->where('documento', '19131243000197')->exists())->toBeFalse();
});

it('exige a finalidade da diligência antes de guardar uma pessoa física, e a declara uma vez só', function () {
    $user = usuarioInvestigacao();
    $raiz = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'EMPRESA ALVO LTDA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'alvo_cliente_id' => $raiz->id,
        'nome' => 'Rede da Lucia',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => '08403652178',
            'nome' => 'LUCIA DE TAL',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
        ])
        ->assertStatus(422)
        ->assertJson(['requer_finalidade_investigacao' => true]);

    expect(Participante::where('user_id', $user->id)->where('documento', '08403652178')->exists())->toBeFalse();

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/finalidade', ['finalidade' => 'curta'])
        ->assertStatus(422);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/finalidade', [
            'finalidade' => 'Localizar bens para penhora na execução 0001234-55.2024.8.26.0100',
        ])
        ->assertOk();

    // Declaração é trilha: a segunda tentativa devolve a primeira, não a reescreve.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/finalidade', ['finalidade' => 'outro motivo qualquer'])
        ->assertOk()
        ->assertJson(['ja_declarada' => true]);

    expect(Investigacao::find($investigacao->id)->finalidade_lgpd)
        ->toContain('Localizar bens para penhora');

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => '08403652178',
            'nome' => 'LUCIA DE TAL',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
            // Finalidade do payload é ignorada: a que vale é a declarada na investigação.
            'finalidade' => 'motivo forjado pelo cliente',
        ])
        ->assertOk();

    $pf = Participante::where('user_id', $user->id)->where('documento', '08403652178')->first();

    expect(data_get($pf->origem_ref, 'lgpd.finalidade'))->toContain('Localizar bens para penhora')
        ->and($pf->papel)->toBe('investigado')
        ->and($pf->cliente_id)->toBe($raiz->id);
});

it('não guarda alvo em investigação de outro usuário', function () {
    $dono = usuarioInvestigacao();
    $intruso = usuarioInvestigacao();
    donoTeste($intruso->id);

    $investigacao = Investigacao::create([
        'user_id' => $dono->id,
        'nome' => 'Rede alheia',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($intruso)
        ->postJson('/app/consulta/nova/alvo/resolver', [
            'documento' => '18191717000123',
            'nome' => 'EMPRESA DA SOCIA LTDA',
            'origem' => 'investigacao',
            'investigacao_id' => $investigacao->id,
        ])
        ->assertStatus(404);

    $this->actingAs($intruso)
        ->postJson('/app/investigacao/'.$investigacao->id.'/finalidade', ['finalidade' => 'quero ver a rede alheia'])
        ->assertStatus(404);

    expect(Participante::where('user_id', $intruso->id)->count())->toBe(0);
});

it('anuncia no painel do nó que o documento é guardável e se a finalidade já foi declarada', function () {
    $user = usuarioInvestigacao();
    donoTeste($user->id);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Rede da Lucia',
        'alvo_documento' => '18191717000123',
    ]);

    $resposta = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->assertJson([
            'guardavel' => true,
            'exige_finalidade' => true,
            'finalidade_declarada' => null,
            'cadastro_destino' => 'participante',
            'requer_cliente_raiz' => true,
        ])
        ->json();

    // O canvas não escolhe cliente nenhum — a lista nem viaja mais para a tela.
    expect($resposta)->not->toHaveKey('clientes');
});

it('confirma nome completo e CPF antes da participação societária de pessoa física', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => $participante->documento,
    ]);

    $this->actingAs($user)
        ->get('/app/investigacao/'.$investigacao->id)
        ->assertOk()
        ->assertSee('id="inv-confirmar-participacao"', false)
        ->assertSee('Nome completo conforme o documento oficial', false)
        ->assertSee('este CPF pertence à mesma pessoa', false)
        ->assertSee('resultado continuará marcado como', false);

    $acao = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', ['participacao_societaria']);

    expect($acao)->not->toBeNull()
        ->and($acao['confirma_identidade'])->toBeTrue();

    // `atualizar_nome_ficha` acompanha a EXISTÊNCIA do nome: a mesma porta passou a receber
    // também o nascimento exigido por fonte de PF, e nesse caminho não há nome para gravar.
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    expect($javascript)
        ->toContain("await postJson('/app/consulta/nova/perfil-pf'")
        ->toContain('atualizar_nome_ficha: temNome')
        ->toContain("'nome atualizado · iniciando consulta…'");
});

it('atualiza o nome confirmado na ficha PF e no card da investigação', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'nome' => 'Nome abreviado',
        // Resíduo legado não pode vencer o campo canônico `nome` de uma PF.
        'razao_social' => 'NOME LEGADO DA FICHA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Nome abreviado',
        'alvo_documento' => $cliente->documento,
        'alvo_cliente_id' => $cliente->id,
    ]);

    $this->actingAs($user)
        ->postJson('/app/consulta/nova/perfil-pf', [
            'documento' => $cliente->documento,
            'nome' => 'Nome Civil Completo',
            'alvo_tipo' => 'cliente',
            'alvo_id' => $cliente->id,
            'atualizar_nome_ficha' => true,
        ])
        ->assertOk()
        ->assertJson([
            'nome_atualizado' => true,
            'nome_ficha' => 'Nome Civil Completo',
        ]);

    $grafo = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/grafo')
        ->assertOk()
        ->json();

    expect($cliente->fresh()->nome)->toBe('Nome Civil Completo')
        ->and($cliente->fresh()->razao_social)->toBe('NOME LEGADO DA FICHA')
        ->and(collect($grafo['nos'])->firstWhere('id', 'pf_08403652178')['rotulo'])
        ->toBe('Nome Civil Completo');
});

it('não deixa um usuário abrir a investigação de outro', function () {
    $dono = usuarioInvestigacao();
    $outro = usuarioInvestigacao();

    $investigacao = Investigacao::create([
        'user_id' => $dono->id,
        'nome' => 'Sigilosa',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($outro)->get('/app/investigacao/'.$investigacao->id)->assertNotFound();
    $this->actingAs($outro)->getJson('/app/investigacao/'.$investigacao->id.'/grafo')->assertNotFound();
});

// ─────────────────────────────────────────────────────────────────────────────
// F2 — expansão a partir do nó
// ─────────────────────────────────────────────────────────────────────────────

it('lista o que dá para consultar num CNPJ, com preço vindo do catálogo', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '19131243000197',
    ]);

    $corpo = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json();

    expect($corpo['tipo_pessoa'])->toBe('PJ')
        ->and($corpo['alvo'])->toBeNull()
        ->and($corpo['exige_finalidade'])->toBeFalse()
        ->and($corpo['cadastro_destino'])->toBe('cliente')
        ->and($corpo['requer_cliente_raiz'])->toBeFalse();

    $titulos = collect($corpo['expansoes'])->pluck('titulo');
    $cadastro = collect($corpo['expansoes'])->firstWhere('chaves', ['cadastro']);
    $participacao = collect($corpo['expansoes'])->firstWhere('chaves', ['participacao_societaria']);

    expect($titulos)->not->toBeEmpty()
        // A ficha cadastral é a expansão que abre a rede, e ela é de graça (minhareceita).
        ->and($cadastro)->not->toBeNull()
        ->and((float) $cadastro['preco'])->toBe(0.0)
        // A marca é a MESMA do catálogo principal, não uma imagem paralela do canvas.
        ->and($cadastro['orgao_nome'])->toBe('Receita Federal do Brasil')
        ->and($cadastro['orgao_logo'])->toBe('images/orgaos/receita-federal.svg')
        // Sócio PJ vem com CNPJ completo no dump: confirmação é exclusiva do CPF mascarado.
        ->and($participacao)->not->toBeNull()
        ->and($participacao['orgao_logo'])->toBe('images/orgaos/receita-federal.svg')
        ->and($participacao['confirma_identidade'])->toBeFalse();
});

it('sugere razão oficial no formulário de guardar e mantém digitação como fallback', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '03007331000141',
    ]);

    fakeFichaPublica([
        '03007331000141' => ['razao_social' => 'MERCADO LIVRE BRASIL LTDA'],
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=03007331000141')
        ->assertOk()
        ->assertJsonPath('guardavel', true)
        ->assertJsonPath('nome_sugerido', 'MERCADO LIVRE BRASIL LTDA')
        ->assertJsonPath('nome_origem', 'Receita Federal via Minha Receita');

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->assertJsonPath('nome_sugerido', null)
        ->assertJsonPath('nome_origem', null);

    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->not->toContain('Preenchido automaticamente por')
        ->toContain('Guardar alvo principal')
        ->toContain('data-inv-guardar-nome');
});

it('oferece no drawer as consultas de crédito e renda, com finalidade e preço do catálogo', function () {
    // Bureau de crédito pela Sollos (2026-10-07): score, Quod e renda ficam FIXOS no drawer, como os
    // patrimoniais. Preço, gate do 1º depósito e a exigência de finalidade vêm do catálogo — o
    // canvas não reescreve nada disso.
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Crédito',
        'alvo_documento' => '19131243000197',
    ]);

    $chaves = fn (string $doc) => collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento='.$doc)
        ->assertOk()
        ->json('expansoes'))->keyBy(fn (array $acao) => $acao['chaves'][0] ?? '');

    $pj = $chaves('19131243000197');
    $pf = $chaves('08403652178');

    foreach (['credito_score_pj', 'cadastro_quod'] as $fonte) {
        expect($pj->get($fonte))->not->toBeNull("{$fonte} fora do drawer PJ")
            ->and($pj->get($fonte)['tipo'])->toBe('fonte')
            ->and($pj->get($fonte)['sensivel'])->toBeTrue()
            ->and((float) $pj->get($fonte)['preco'])->toBeGreaterThan(0);
    }
    foreach (['credito_score_pf', 'cadastro_quod', 'renda_presumida'] as $fonte) {
        expect($pf->get($fonte))->not->toBeNull("{$fonte} fora do drawer PF")
            ->and($pf->get($fonte)['sensivel'])->toBeTrue();
    }

    // Ordem do drawer: quem é → sociedades → crédito e renda → patrimônio.
    $posPf = $pf->keys()->flip();
    expect($posPf['cadastro_pf'])->toBeLessThan($posPf['cadastro_quod'])
        ->and($posPf['cadastro_quod'])->toBeLessThan($posPf['participacao_societaria'])
        ->and($posPf['participacao_societaria'])->toBeLessThan($posPf['credito_score_pf'])
        ->and($posPf['credito_score_pf'])->toBeLessThan($posPf['renda_presumida'])
        ->and($posPf['renda_presumida'])->toBeLessThan($posPf['pesquisa_previa_bens']);

    // Cada uma só no tipo de pessoa que aceita.
    expect($pj->has('credito_score_pf'))->toBeFalse()
        ->and($pj->has('renda_presumida'))->toBeFalse()
        ->and($pf->has('credito_score_pj'))->toBeFalse();
});

it('oferece cinco buscas patrimoniais e dois documentos registrais à la carte', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Patrimônio por fonte',
        'alvo_documento' => '19131243000197',
    ]);

    $expansoes = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json('expansoes'));

    $fontes = [
        'pesquisa_previa_bens',
        'registradores_matricula',
        'registradores_certidao',
        'spu_dados_imoveis',
        'sigef_parcelas',
        'inpi_marcas_titular',
        'bcb_valores_receber',
    ];

    expect($expansoes->where('tipo', 'kit'))->toBeEmpty();

    foreach ($fontes as $fonte) {
        $acao = $expansoes->firstWhere('chaves', [$fonte]);

        expect($acao)->not->toBeNull()
            // Uma ação = uma fonte. O usuário decide a base e vê o preço dela, sem pacote.
            ->and($acao['tipo'])->toBe('fonte')
            ->and($acao['chaves'])->toBe([$fonte])
            ->and((float) $acao['preco'])->toBeGreaterThan(0);
    }

    $onr = $expansoes->firstWhere('chaves', ['pesquisa_previa_bens']);
    $spu = $expansoes->firstWhere('chaves', ['spu_dados_imoveis']);

    // Marca neutra do registro de imóveis desde 21/11/2026 (`RegistroImoveisApresentacao`).
    expect($onr['preco_a_partir_de'])->toBeTrue()
        ->and($onr['orgao_nome'])->toBe('Registro de Imóveis')
        ->and($onr['orgao_logo'])->toBeNull()
        // A UF muda o emolumento e vale para PF e PJ. O canvas precisa abrir o formulário de
        // cotação em vez de executar direto com um estado inferido do cadastro do alvo.
        ->and($onr['requisitos_acao'])->toBe(['uf'])
        ->and($onr['coberturas'])->toHaveCount(1)
        ->and($onr['coberturas'][0]['modal'])->toBe('onr_previa')
        ->and($onr['coberturas'][0]['rotulo'])->toBe('Cobertura por estado')
        ->and($onr['titulo'])->toContain('ONR')
        // 🔴 A SPU não publica marca própria em fundo claro. O asset anterior era a assinatura
        // BRANCA, sustentada por um `logo_fundo` navy que não chegava a todos os consumidores —
        // no card do catálogo a marca saía invisível. Como todo órgão do gov.br sem marca
        // autônoma, ela cai na assinatura `gov.br`, que é a que o portal deles de fato exibe; e
        // por ela ter fundo próprio, o `logo_fundo` deixou de existir.
        ->and($spu['orgao_nome'])->toBe('Secretaria do Patrimônio da União (SPU)')
        ->and($spu['orgao_logo'])->toBe('images/orgaos/govbr.png')
        ->and($spu['orgao_logo_fundo'])->toBeNull();

    foreach ([
        'registradores_matricula' => 'onr_matricula',
        'registradores_certidao' => 'onr_certidao',
    ] as $documentoRegistral => $modalCobertura) {
        $acao = $expansoes->firstWhere('chaves', [$documentoRegistral]);

        expect($acao['preco_a_partir_de'])->toBeTrue()
            // Não são buscas reversas por CPF/CNPJ. Sem estes quatro dados, o card abre o
            // formulário registral e nunca tenta protocolar um ato incompleto/faturado.
            ->and($acao['requisitos_acao'])->toBe([
                'imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf',
            ])
            ->and($acao['coberturas'])->toHaveCount(1)
            ->and($acao['coberturas'][0]['modal'])->toBe($modalCobertura)
            ->and($acao['coberturas'][0]['rotulo'])->toBe('Cobertura parcial');
    }
});

it('mantém fontes estaduais visíveis e só habilita conforme UF oficial e domicílio brasileiro', function () {
    // Cenário com revenda disponível mesmo quando o ambiente real está pausado.
    config(['consultas.provedores_ativos.infosimples' => true]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo-de-teste');
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_unique(array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['jucesp_completa'],
    ))));

    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Fontes estaduais por CNPJ',
        'alvo_documento' => '19131243000197',
    ]);
    $investigacaoForaDeSp = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Fontes estaduais fora de SP',
        'alvo_documento' => '97551165000193',
    ]);
    $investigacaoExterior = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Entidade domiciliada no exterior',
        'alvo_documento' => '05528233000185',
    ]);
    $investigacaoSemUf = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Empresa sem UF oficial',
        'alvo_documento' => '03007331000141',
    ]);

    fakeFichaPublica([
        '19131243000197' => [
            'razao_social' => 'EMPRESA PAULISTA LTDA',
            'endereco' => ['municipio' => 'SÃO PAULO', 'uf' => 'SP'],
        ],
        '97551165000193' => [
            'razao_social' => 'EMPRESA FORA DE SP LTDA',
            'endereco' => ['municipio' => 'CAMPO GRANDE', 'uf' => 'MS'],
        ],
        '05528233000185' => [
            'razao_social' => 'MERCADOLIBRE, INC.',
            'natureza_juridica' => 'Empresa Domiciliada no Exterior',
            'endereco' => ['municipio' => 'SÃO PAULO', 'uf' => 'SP'],
        ],
        '03007331000141' => [
            'razao_social' => 'EMPRESA SEM UF LTDA',
        ],
    ]);

    $emSp = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json('expansoes'));
    $sintegra = $emSp->firstWhere('chaves', ['sintegra']);
    $jucesp = $emSp->firstWhere('chaves', ['jucesp_completa']);

    expect($sintegra)->not->toBeNull()
        ->and($sintegra['titulo'])->toContain('SINTEGRA')
        ->and($sintegra['disponivel'])->toBeTrue()
        ->and($sintegra['requisitos_acao'])->toBe([])
        ->and($sintegra['orgao_nome'])->toContain('Sistema Integrado')
        ->and($sintegra['orgao_logo'])->toBe('images/orgaos/sintegra.svg')
        ->and($sintegra['contexto_territorial'])->toBe('UF da sede: SP · Receita Federal via Minha Receita')
        ->and($jucesp)->not->toBeNull()
        ->and($jucesp['titulo'])->toContain('JUCESP')
        ->and($jucesp['disponivel'])->toBeTrue()
        ->and($jucesp['requisitos_acao'])->toBe([]);

    $foraDeSp = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacaoForaDeSp->id.'/acoes?documento=97551165000193')
        ->assertOk()
        ->json('expansoes'));

    $sintegraMs = $foraDeSp->firstWhere('chaves', ['sintegra']);
    $jucespMs = $foraDeSp->firstWhere('chaves', ['jucesp_completa']);

    expect($sintegraMs)->not->toBeNull()
        ->and($sintegraMs['disponivel'])->toBeTrue()
        ->and($sintegraMs['contexto_territorial'])->toContain('UF da sede: MS')
        ->and($jucespMs)->not->toBeNull()
        ->and($jucespMs['disponivel'])->toBeFalse()
        ->and($jucespMs['motivo'])->toContain('esta é de MS');

    $exterior = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacaoExterior->id.'/acoes?documento=05528233000185')
        ->assertOk()
        ->json('expansoes'));
    $sintegraExterior = $exterior->firstWhere('chaves', ['sintegra']);

    expect($sintegraExterior)->not->toBeNull()
        ->and($sintegraExterior['disponivel'])->toBeFalse()
        ->and($sintegraExterior['motivo'])->toContain('domiciliada no exterior')
        ->and($sintegraExterior['contexto_territorial'])->toContain('Entidade domiciliada no exterior');

    $semUf = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacaoSemUf->id.'/acoes?documento=03007331000141')
        ->assertOk()
        ->json('expansoes'));
    $sintegraSemUf = $semUf->firstWhere('chaves', ['sintegra']);

    expect($sintegraSemUf)->not->toBeNull()
        ->and($sintegraSemUf['disponivel'])->toBeFalse()
        ->and($sintegraSemUf['motivo'])->toContain('UF oficial da sede')
        ->and($sintegraSemUf['contexto_territorial'])->toBe('UF da sede não identificada');
});

it('não oferece expansão de PJ num CPF', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '08403652178',
    ]);

    $corpo = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->json();

    expect($corpo['tipo_pessoa'])->toBe('PF')
        // Criar cadastro de PF exige finalidade declarada (safeguard LGPD).
        ->and($corpo['exige_finalidade'])->toBeTrue()
        ->and(collect($corpo['expansoes'])->pluck('chaves')->flatten())
        ->not->toContain('cadastro');
});

it('recusa o CPF que não bate com a máscara publicada pela Receita', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'SOCIEDADE ALVO',
    ]);

    resultadoDeConsultaNoCanvas($user, null, $cliente, [
        'razao_social' => 'SOCIEDADE ALVO',
        'qsa' => [
            ['nome' => 'FULANO DE TAL', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**', 'qualificacao' => 'Sócio'],
        ],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '18191717000123',
    ]);

    $noId = app(GrafoService::class)->idMascarado('***036521**', 'FULANO DE TAL');

    // CPF válido, máscara errada (***920190** != ***036521**).
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId,
            'documento' => '39053344705',
        ])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    // O CPF certo passa e devolve o nome DA ORIGEM — é ele que o cadastro tem de receber, senão
    // o casamento por nome canônico não promove o nó depois.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId,
            'documento' => '084.036.521-78',
        ])
        ->assertOk()
        ->assertJsonPath('nome', 'FULANO DE TAL')
        ->assertJsonPath('documento', '08403652178');
});

it('não identifica nó que não está esperando CPF', function () {
    $user = usuarioInvestigacao();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '18191717000123',
        'razao_social' => 'SOCIEDADE ALVO',
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => 'pj_18191717000123',
            'documento' => '08403652178',
        ])
        ->assertStatus(422);
});

it('fecha ações e identificação para quem não é admin', function () {
    $comum = usuarioInvestigacao(false);
    $investigacao = Investigacao::create([
        'user_id' => $comum->id,
        'nome' => 'Teste',
        'alvo_documento' => '18191717000123',
    ]);

    $this->actingAs($comum)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=18191717000123')
        ->assertStatus(403);

    $this->actingAs($comum)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=18191717000123')
        ->assertStatus(403);

    $this->actingAs($comum)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => 'x', 'documento' => '08403652178',
        ])
        ->assertStatus(403);
});

// ─────────────────────────────────────────────────────────────────────────────
// F3 — do bem localizado para o documento que o descreve
// ─────────────────────────────────────────────────────────────────────────────

it('pendura no nó do imóvel a oferta de matrícula com cartório e município já preenchidos', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_RURAL,
        'identificador' => '8f2c-441a',
        'vinculo' => Bem::VINCULO_DETENTOR,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'Fazenda Santa Rita',
        'uf' => 'MS',
        'municipio' => 'CAMPO GRANDE',
        'fonte' => 'sigef_detalhes_parcela',
        'consultado_em' => now(),
        'detalhes' => [
            'cartorio' => '1º Registro de Imóveis de Campo Grande',
            'matricula' => '45281',
            'registro_confirmado' => true,
        ],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');
    $no = collect($grafo['nos'])->firstWhere('estado', GrafoService::NO_BEM);

    expect($no)->not->toBeNull();

    $ofertas = collect($no['bem']['ofertas']);
    $matricula = $ofertas->firstWhere('chave', 'registradores_matricula');
    $inteiroTeor = $ofertas->firstWhere('chave', 'registradores_certidao');

    expect($matricula)->not->toBeNull()
        // 🔴 Sem estes campos na URL o usuário redigita tudo — inclusive DERIVAR que "1º" é o
        // inteiro 1. Errar ali protocola no cartório errado e o emolumento não estorna.
        ->and($matricula['url'])->toContain('imovel_matricula=45281')
        ->and($matricula['url'])->toContain('imovel_cartorio=1')
        ->and($matricula['url'])->toContain('imovel_uf=MS')
        ->and($matricula['url'])->toContain('documento=08403652178')
        ->and($matricula['titulo'])->toBe('Visualização da matrícula')
        ->and($matricula['botao'])->toBe('Cotar visualização')
        ->and($matricula['orgao_nome'])->toBe('Registro de Imóveis')
        ->and($matricula['orgao_logo'])->toBeNull()
        ->and($matricula['coberturas'][0]['modal'])->toBe('onr_matricula');

    expect($inteiroTeor)->not->toBeNull()
        ->and($inteiroTeor['url'])->toContain('fonte=registradores_certidao')
        ->and($inteiroTeor['url'])->toContain('imovel_matricula=45281')
        ->and($inteiroTeor['url'])->toContain('imovel_cartorio=1')
        ->and($inteiroTeor['url'])->toContain('imovel_uf=MS')
        ->and($inteiroTeor['url'])->toContain('documento=08403652178')
        ->and($inteiroTeor['titulo'])->toBe('Certidão de inteiro teor')
        ->and($inteiroTeor['botao'])->toBe('Cotar certidão')
        ->and($inteiroTeor['orgao_nome'])->toBe('Registro de Imóveis')
        ->and($inteiroTeor['orgao_logo'])->toBeNull()
        ->and($inteiroTeor['coberturas'][0]['modal'])->toBe('onr_certidao');

    // O detalhe da parcela já foi entregue (o bem tem cartório): não pode ser vendido de novo.
    expect(collect($no['bem']['ofertas'])->pluck('chave'))->not->toContain('sigef_detalhes_parcela');
});

it('não oferece matrícula para imóvel da União, que não tem matrícula', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_UNIAO,
        'identificador' => '7107 0100123-45',
        'vinculo' => Bem::VINCULO_OCUPANTE,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'Terreno de marinha',
        'uf' => 'SP',
        'fonte' => 'spu_dados_imoveis',
        'consultado_em' => now(),
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');
    $no = collect($grafo['nos'])->firstWhere('estado', GrafoService::NO_BEM);
    $chaves = collect($no['bem']['ofertas'])->pluck('chave');

    // O domínio é da União e o cadastro é o RIP: oferecer matrícula venderia documento inexistente.
    expect($chaves)->not->toContain('registradores_matricula')
        ->and($chaves)->not->toContain('registradores_certidao')
        ->and($chaves)->toContain('spu_certidao_imoveis');
});

it('não oferece aprofundamento em bem que não é imóvel', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_MARCA,
        'identificador' => '906123456',
        'vinculo' => Bem::VINCULO_TITULAR,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'FDD SERVIÇOS',
        'fonte' => 'inpi_marcas_titular',
        'consultado_em' => now(),
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');
    $no = collect($grafo['nos'])->firstWhere('estado', GrafoService::NO_BEM);

    expect($no['bem']['ofertas'])->toBe([]);
});

// ─────────────────────────────────────────────────────────────────────────────
// Dossiê local do nó
// ─────────────────────────────────────────────────────────────────────────────

it('abre no dossiê do nó tudo o que já está salvo para o documento', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA INVESTIGADA LTDA',
        'ativo' => true,
    ]);
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA INVESTIGADA LTDA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '19131243000197',
    ]);

    $resultadoConsulta = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cndt' => [
            'status_consulta' => 'SUCESSO',
            'status' => 'Negativa',
            'certidao_codigo' => 'CNDT-2026-001',
            'data_validade' => '23/02/2027',
            'comprovante_arquivo' => 'comprovantes/'.$user->id.'/cndt.pdf',
        ],
    ]);

    Certidao::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'certidao_tjsp',
        'orgao' => 'Tribunal de Justiça de São Paulo',
        'status' => 'Negativa',
        'emitida_em' => '2026-08-20',
        'valida_ate' => '2026-10-20',
        'validade_origem' => 'resposta',
        'arquivo_path' => 'comprovantes/'.$user->id.'/certidao.pdf',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '19131243000197',
        'tipo' => Bem::TIPO_MARCA,
        'vinculo' => Bem::VINCULO_TITULAR,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'MARCA JÁ LOCALIZADA',
        'fonte' => 'inpi_marcas_titular',
        'consultado_em' => now(),
    ]);

    $processo = Processo::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => Processo::formatarNumero('00419136220068260224'),
        'tribunal' => 'TJSP',
        'classe' => 'Execução Fiscal',
        'monitorado' => true,
        'ultima_vez_visto_em' => now(),
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-08-22',
        'texto' => 'Juntada de petição',
        'hash' => ProcessoMovimentacao::hashDe('2026-08-22', 'Juntada de petição'),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'detectada_em' => now(),
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=19.131.243/0001-97')
        ->assertOk()
        ->assertJsonPath('relacoes.0.tipo', 'Cliente')
        ->assertJsonPath('certidoes.0.orgao', 'Tribunal de Justiça de São Paulo')
        ->assertJsonPath('certidoes.0.tem_arquivo', true)
        ->assertJsonPath('consultas.0.status', ConsultaResultado::STATUS_SUCESSO)
        ->assertJsonPath('consultas.0.fontes.0', 'cndt')
        ->assertJsonPath('consultas.0.fontes_nomes.0', 'CNDT (débitos trabalhistas)')
        ->assertJsonPath('consultas.0.resultados.0.chave', 'cndt')
        ->assertJsonPath('consultas.0.resultados.0.badge.label', 'Regular')
        ->assertJsonPath('consultas.0.resultados.0.comprovante_url', route('app.consulta.comprovante', [
            'resultado' => $resultadoConsulta->id,
            'fonte' => 'cndt',
        ]))
        ->assertJsonPath('consultas.0.resultados.0.comprovante_local', true)
        ->assertJsonPath('bens.0.descricao', 'MARCA JÁ LOCALIZADA')
        ->assertJsonPath('bens.0.fonte_rotulo', 'INPI: Marcas por titular')
        ->assertJsonPath('processos.0.classe', 'Execução Fiscal')
        ->assertJsonPath('movimentacoes.0.texto', 'Juntada de petição');
});

// ═════════════════════════════════════════════════════════════════════════════
// Abertura: busca-viva + prévia da rede
//
// As duas superfícies que transformaram a tela de lista em ponto de partida. O que elas NÃO podem
// fazer é o mais importante: consultar origem externa, cobrar ou vazar a máscara para a busca por
// documento. Cada teste abaixo trava um desses.
// ═════════════════════════════════════════════════════════════════════════════

it('encontra pelo NOME um cliente da carteira e diz quanto acervo ele tem', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA ALVO LTDA',
        'nome' => 'EMPRESA ALVO LTDA',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'alvo_tipo' => BemEncontrado::ALVO_CLIENTE,
        'alvo_documento' => '19131243000197',
        'tipo' => Bem::TIPO_MARCA,
        'identificador' => '900123456',
        'vinculo' => Bem::VINCULO_TITULAR,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'MARCA ALVO',
        'fonte' => 'inpi_marcas_titular',
        'consultado_em' => now(),
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'alvo_tipo' => BemEncontrado::ALVO_CLIENTE,
        'alvo_documento' => '19131243000197',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '45675379000178',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'CONTROLADA LTDA',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/busca?q=alvo')
        ->assertOk()
        ->assertJsonPath('itens.0.nome', 'EMPRESA ALVO LTDA')
        ->assertJsonPath('itens.0.documento_formatado', '19.131.243/0001-97')
        ->assertJsonPath('itens.0.origem', 'cliente')
        // Sociedade e bem moram na MESMA tabela; somá-los diria "2 bens" para quem tem 1 bem e 1
        // participação, e a linha da lista mentiria sobre o que o quadro vai desenhar.
        ->assertJsonPath('itens.0.bens', 1)
        ->assertJsonPath('itens.0.empresas', 1);
});

it('marca como quadro já aberto o documento cuja investigação tem outro título', function () {
    $user = usuarioInvestigacao();
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'nome' => 'FULANO DE TAL',
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        // O título é livre e quase nunca repete o nome do cadastro. Casar só por ele deixaria a
        // lista oferecendo "abrir" o que já está aberto.
        'nome' => 'Execução 402',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => '08403652178',
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/busca?q=fulano')
        ->assertOk()
        ->assertJsonPath('itens.0.investigacao_id', $investigacao->id);
});

it('não deixa a máscara cair na busca por documento e devolver a pessoa errada', function () {
    $user = usuarioInvestigacao();
    // Os seis dígitos da máscara são o MIOLO de um CPF; procurados como substring, casam com
    // cadastros que nada têm a ver com o alvo.
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '12332362955',
        'nome' => 'HOMÔNIMO ACIDENTAL',
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/busca?q='.urlencode('***233629**'))
        ->assertOk()
        ->assertJsonPath('mascara', '***233629**')
        ->assertJsonPath('itens', []);
});

it('não devolve na busca o cadastro de outro usuário', function () {
    $user = usuarioInvestigacao();
    $outro = usuarioInvestigacao();

    Cliente::create([
        'user_id' => $outro->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA ALHEIA LTDA',
        'nome' => 'EMPRESA ALHEIA LTDA',
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/busca?q=alheia')
        ->assertOk()
        ->assertJsonPath('itens', []);
});

it('resume na prévia a rede que o quadro vai desenhar, sem consultar nada', function () {
    $user = usuarioInvestigacao();
    // Origem pública fora do ar de propósito: a prévia não pode depender dela para responder.
    fakeFichaPublica([]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '19131243000197',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'EMPRESA ALVO LTDA',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '12562',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 12562',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => now(),
        'detalhes' => ['matricula' => '12562'],
    ]);

    $resposta = $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento=084.036.521-78')
        ->assertOk()
        ->assertJsonPath('nome', 'FULANO DE TAL')
        ->assertJsonPath('documento_formatado', '084.036.521-78')
        ->assertJsonPath('tipo_pessoa', 'PF')
        ->assertJsonPath('cadastro.rotulo', 'Investigado guardado')
        // A empresa é vínculo societário, não bem — a coluna de números repetia a mesma linha nas
        // duas contagens quando isso não era separado.
        ->assertJsonPath('contagens.empresas', 1)
        ->assertJsonPath('contagens.bens', 1)
        ->assertJsonPath('bens_por_tipo.0.rotulo', 'Imóvel urbano')
        // Abrir ainda não aconteceu: a prévia é leitura, nunca cria a investigação.
        ->assertJsonPath('investigacao_id', null);

    // A raiz vem PRIMEIRO na amostra: a miniatura elege a raiz pelo índice 0 e desenha os anéis a
    // partir dela. Sem essa garantia a hierarquia do desenho inverte.
    expect($resposta->json('amostra.nos.0.classe'))->toBe('raiz')
        ->and($resposta->json('amostra.nos.0.rotulo'))->toBe('FULANO DE TAL')
        ->and(collect($resposta->json('amostra.nos'))->pluck('classe')->all())
        ->toContain('empresa', 'bem');

    expect(Investigacao::count())->toBe(0);
});

it('trata a raiz mascarada como raiz da prévia, e não como mais um sócio sem CPF', function () {
    $user = usuarioInvestigacao();
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-07',
        'confianca' => 'INDICIO',
        'ativas' => [[
            'cnpj_basico' => '19131243',
            'cnpj' => '19131243000197',
            'nome_socio' => 'LENITA DE CAMPOS',
            'qualificacao' => 'Sócio-Administrador',
            'data_entrada' => '2015-02-10',
        ]],
        'encerradas' => [],
    ]);

    $resposta = $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento='.urlencode('***233629**').'&nome='.urlencode('LENITA DE CAMPOS'))
        ->assertOk()
        ->assertJsonPath('mascarado', true)
        ->assertJsonPath('nome', 'LENITA DE CAMPOS')
        // A raiz provisória nasce `incompleto`, não `raiz`. Contá-la como hipótese fazia a prévia
        // anunciar "1 sócio só com máscara" para uma rede que não tem nenhum.
        ->assertJsonPath('contagens.hipoteses', 0);

    expect($resposta->json('amostra.nos.0.classe'))->toBe('hipotese')
        ->and($resposta->json('amostra.nos.0.rotulo'))->toBe('LENITA DE CAMPOS')
        // Máscara sem CPF tem DOIS caminhos: cruzar o dump (grátis, fica em indício) e pesquisar o
        // nome no bot (pago, devolve o CPF inteiro). Ver o teste seguinte.
        ->and($resposta->json('proximos_passos'))->toHaveCount(2)
        // `toEqual` e não `toBe`: o JSON devolve 0 inteiro para o float 0.0.
        ->and($resposta->json('proximos_passos.0.preco'))->toEqual(0);
});

/**
 * 🔴 A lupa era um beco para quem chegava com máscara.
 *
 * A descoberta de CPF por nome existe desde a F7, mas só aparecia DENTRO do canvas, no drawer do
 * nó (`blocoIdentificar`). Na prévia o alvo mascarado recebia um passo só — o cruzamento local,
 * que nunca identifica ninguém — e quem parava ali concluía que a máscara era o fim da linha.
 */
it('oferece na prévia do alvo mascarado o cruzamento local E a descoberta paga do CPF', function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.nome', true);
    config()->set('telegram.skynet.precos.nome', 1.00);

    $user = usuarioInvestigacao();
    fakeParticipacaoMascarada([
        'status' => 'nada_consta',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [],
        'encerradas' => [],
    ]);

    $passos = $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento='.urlencode('***233629**').'&nome='.urlencode('LENITA DE CAMPOS'))
        ->assertOk()
        ->json('proximos_passos');

    expect($passos)->toHaveCount(2)
        ->and($passos[0]['chave'])->toBe('participacao_societaria')
        ->and($passos[0]['preco'])->toEqual(0)
        ->and($passos[1]['chave'])->toBe('busca_cpf_por_nome')
        ->and($passos[1]['titulo'])->toBe('Descobrir o CPF e a data de nascimento')
        ->and($passos[1]['preco'])->toEqual(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('busca_cpf_por_nome', [], $user->id))
        ->and($passos[1]['disponivel'])->toBeTrue();
});

/**
 * O passo pago some da tela? Não — ele fica visível e INDISPONÍVEL. Esconder o caminho seria
 * repetir o beco por outro motivo: o usuário deixaria de saber que a porta existe.
 */
it('mostra a descoberta de CPF como indisponível quando o comando do bot está desligado', function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.nome', false);

    $user = usuarioInvestigacao();
    fakeParticipacaoMascarada([
        'status' => 'nada_consta',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [],
        'encerradas' => [],
    ]);

    $passos = $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento='.urlencode('***233629**').'&nome='.urlencode('LENITA DE CAMPOS'))
        ->assertOk()
        ->json('proximos_passos');

    expect($passos)->toHaveCount(2)
        ->and($passos[1]['chave'])->toBe('busca_cpf_por_nome')
        ->and($passos[1]['disponivel'])->toBeFalse();
});

it('não devolve nome quando tudo o que existe é o próprio documento', function () {
    $user = usuarioInvestigacao();
    fakeFichaPublica([]);

    // Sem nome, o título da prévia JÁ é o documento formatado. Devolver o rótulo derivado como
    // "nome" imprimia o mesmo número duas vezes, um sob o outro.
    $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento=19131243000197')
        ->assertOk()
        ->assertJsonPath('nome', null)
        ->assertJsonPath('cadastro', null)
        ->assertJsonPath('contagens.total', 1);
});

it('recusa documento inválido na prévia e máscara sem nome civil', function () {
    $user = usuarioInvestigacao();

    $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento=123')
        ->assertStatus(422);

    $this->actingAs($user)
        ->getJson('/app/investigacao/previa?documento='.urlencode('***233629**'))
        ->assertStatus(422);
});

it('fecha busca e prévia para quem não é admin', function () {
    $user = usuarioInvestigacao(admin: false);

    $this->actingAs($user)->getJson('/app/investigacao/busca?q=alvo')->assertStatus(403);
    $this->actingAs($user)->getJson('/app/investigacao/previa?documento=19131243000197')->assertStatus(403);
});

it('conta na lista o acervo real da raiz, e não os nós que o layout salvou', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA ALVO LTDA',
        'nome' => 'EMPRESA ALVO LTDA',
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'alvo_tipo' => BemEncontrado::ALVO_CLIENTE,
        'alvo_documento' => '19131243000197',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '12562',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 12562',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => now(),
    ]);

    // Quadro NUNCA arrastado: o jsonb está vazio e a coluna "nós arranjados" mostra zero. O acervo
    // por trás dele não é zero, e era exatamente isso que a lista escondia.
    Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'EMPRESA ALVO LTDA',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => '19131243000197',
        'grafo' => null,
    ]);

    $html = $this->actingAs($user)->get('/app/investigacao')->assertOk()->getContent();

    expect($html)->toContain('1 bem')
        ->and($html)->toContain('data-tipo="PJ"')
        // O filtro casa "19131243000197" digitado sem pontuação com "19.131.243/0001-97" na tela.
        ->and($html)->toContain('data-documento="19131243000197"');
});

it('folheia a carteira inteira quando o campo está vazio, em ordem alfabética', function () {
    $user = usuarioInvestigacao();

    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'ZETA COMERCIO LTDA',
        'nome' => 'ZETA COMERCIO LTDA',
    ]);

    Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '45675379000178',
        'razao_social' => 'ALFA HOLDING LTDA',
    ]);

    $resposta = $this->actingAs($user)
        ->getJson('/app/investigacao/busca?q=')
        ->assertOk()
        ->assertJsonPath('modo', 'todos')
        // Quem abre a lista para descobrir o que existe procura um NOME, não a última mexida —
        // e as três origens precisam se misturar antes do corte, senão nenhum investigado aparece.
        ->assertJsonPath('itens.0.nome', 'ALFA HOLDING LTDA')
        ->assertJsonPath('itens.0.origem', 'participante')
        ->assertJsonPath('itens.1.nome', 'ZETA COMERCIO LTDA')
        ->assertJsonPath('itens.1.origem', 'cliente');

    // O total conta DOCUMENTO distinto entre os dois cadastros: somar as duas tabelas inflaria o
    // número que a tela imprime como "mostrando 60 de N".
    expect($resposta->json('total'))->toBe(2)
        ->and($resposta->json('itens'))->toHaveCount(2);
});

it('não folheia a carteira de outro usuário nem estoura o teto declarado', function () {
    $user = usuarioInvestigacao();
    $outro = usuarioInvestigacao();

    Cliente::create([
        'user_id' => $outro->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA ALHEIA LTDA',
        'nome' => 'EMPRESA ALHEIA LTDA',
    ]);

    // 62 alvos próprios: acima do teto de 60 que o dropdown mostra.
    for ($i = 1; $i <= 62; $i++) {
        Cliente::create([
            'user_id' => $user->id,
            'tipo_pessoa' => 'PJ',
            'documento' => str_pad((string) $i, 14, '0', STR_PAD_LEFT),
            'razao_social' => sprintf('CLIENTE %03d LTDA', $i),
            'nome' => sprintf('CLIENTE %03d LTDA', $i),
        ]);
    }

    $resposta = $this->actingAs($user)->getJson('/app/investigacao/busca?q=')->assertOk();

    expect($resposta->json('itens'))->toHaveCount(60)
        // Lista truncada sem o total parece a carteira inteira, e o cliente da posição 61 vira
        // "não existe" na cabeça de quem procurou.
        ->and($resposta->json('total'))->toBe(62)
        ->and(collect($resposta->json('itens'))->pluck('nome')->all())
        ->not->toContain('EMPRESA ALHEIA LTDA');
});

// ─────────────────────────────────────────────────────────────────────────────
// F10 — o catálogo inteiro dentro do quadro (2026-08-24)
// ─────────────────────────────────────────────────────────────────────────────

it('abre o catálogo completo no canvas com as fixas marcadas e travadas', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Catálogo',
        'alvo_documento' => '19131243000197',
    ]);

    $corpo = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/catalogo?documento=19131243000197')
        ->assertOk()
        ->json();

    $fontes = collect($corpo['grupos'])->flatMap(fn (array $grupo) => $grupo['fontes'])->keyBy('chave');

    expect($corpo['tipo_pessoa'])->toBe('PJ')
        ->and($corpo['limite'])->toBe(40)
        // O canvas passa a oferecer o MESMO catálogo da vitrine, não uma lista curada de sete.
        ->and($fontes->count())->toBeGreaterThan(50)
        // Fixa: já está no painel, vem marcada e o modal não deixa desmarcar.
        ->and($fontes['cadastro']['fixa'])->toBeTrue()
        ->and($fontes['cadastro']['selecionada'])->toBeTrue()
        ->and($fontes['pesquisa_previa_bens']['fixa'])->toBeTrue()
        // Opcional: existe no catálogo, começa desmarcada.
        ->and($fontes['protestos']['fixa'])->toBeFalse()
        ->and($fontes['protestos']['selecionada'])->toBeFalse()
        // Preço e marca vêm do catálogo de `/app/consultas`, sem vitrine paralela no canvas.
        ->and($fontes['cnd_federal']['preco'])->toBeGreaterThanOrEqual(0)
        ->and($fontes['cadastro']['orgao_logo'])->toBe('images/orgaos/receita-federal.svg')
        // Três chaves ganharam a marca que já existia em `public/images/orgaos` e nunca tinha
        // sido mapeada — a lista de 94 linhas é onde a falta aparecia.
        ->and($fontes['protestos']['orgao_logo'])->toBe('images/orgaos/cenprot.png')
        ->and($fontes['falencias']['orgao_logo'])->toBe('images/orgaos/tst.png')
        // A marca do TJSP era conferida pela `certidao_tjsp`, aposentada em 2026-08-30 (a família
        // `pedido-civel` cobra o pedido e a origem não entrega). Quem carrega a marca agora é a
        // sucessora — mesmo tribunal, mesmo arquivo, caminho que funciona.
        ->and($fontes['certidao_tjsp_civel']['orgao_logo'])->toBe('images/orgaos/tjsp.png');

    // Catálogo de PF é outro: fonte só de PJ não pode ser oferecida num nó de pessoa física.
    $pf = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/catalogo?documento=08403652178')
        ->assertOk()
        ->json('grupos'))
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->keyBy('chave');

    expect($pf->has('sintegra'))->toBeFalse()
        ->and($pf['cadastro_pf']['fixa'])->toBeTrue()
        // Sensível é ofertável, mas a declaração de finalidade é do painel — o card avisa.
        ->and($pf['antecedentes_pf']['sensivel'])->toBeTrue();
});

it('liga fonte do catálogo no painel do nó sem mexer nas fixas', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Catálogo',
        'alvo_documento' => '19131243000197',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/catalogo', [
            // `cadastro` é fixa: mandada pelo navegador, é descartada em silêncio — ela já está
            // no painel por definição e guardá-la duplicaria a mesma oferta.
            'chaves' => ['protestos', 'cnd_federal', 'cadastro', 'protestos'],
        ])
        ->assertOk()
        ->assertJsonPath('chaves', ['protestos', 'cnd_federal'])
        ->assertJsonPath('total', 2);

    expect($investigacao->fresh()->grafo['catalogo_fontes'])->toBe(['protestos', 'cnd_federal']);

    $expansoes = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json('expansoes'));

    $cadastro = $expansoes->firstWhere('chaves', ['cadastro']);
    $protestos = $expansoes->firstWhere('chaves', ['protestos']);

    expect($cadastro['fixa'])->toBeTrue()
        ->and($protestos)->not->toBeNull()
        ->and($protestos['fixa'])->toBeFalse()
        // Título e explicação são os do catálogo — o canvas não reescreve a vitrine.
        ->and($protestos['titulo'])->not->toBeEmpty()
        ->and($protestos['explica'])->not->toBeEmpty()
        // Fixas continuam no topo; o que o caso ligou entra depois.
        ->and($expansoes->search(fn (array $acao) => $acao['chaves'] === ['protestos']))
        ->toBeGreaterThan($expansoes->search(fn (array $acao) => $acao['chaves'] === ['cadastro']));

    // A escolha é do CASO: num nó PF, fonte só de PJ some sem ser apagada da investigação.
    $expansoesPf = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->json('expansoes'))->pluck('chaves')->flatten();

    expect($expansoesPf)->toContain('cnd_federal')
        ->and($investigacao->fresh()->fontesEscolhidas())->toBe(['protestos', 'cnd_federal']);
});

it('recusa fonte fora do catálogo e o excesso de fontes opcionais', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Catálogo',
        'alvo_documento' => '19131243000197',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/catalogo', ['chaves' => ['fonte_inventada']])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $chaves = collect($catalogo->grupos('PJ'))
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->pluck('chave')
        ->reject(fn (string $chave) => in_array($chave, [
            'cadastro', 'participacao_societaria', 'sintegra', 'jucesp_completa',
            'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao',
            'spu_dados_imoveis', 'sigef_parcelas', 'inpi_marcas_titular', 'bcb_valores_receber',
            // Espelho de `InvestigacaoController::EXPANSOES`: o controller PULA essas chaves (são
            // as consultas padrão do drawer, não fontes "adicionais"), então deixá-las aqui derruba
            // a contagem abaixo do teto e o 422 nunca acontece. Fonte nova no drawer entra aqui.
            'historico_veicular',
            'credito_score_pf', 'credito_score_pj', 'cadastro_quod', 'renda_presumida',
        ], true))
        ->take(41)
        ->values()
        ->all();

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/catalogo', ['chaves' => $chaves])
        ->assertStatus(422);

    expect($investigacao->fresh()->fontesEscolhidas())->toBe([]);

    // Investigação de outro usuário não abre nem grava, mesmo com o id na mão.
    $outro = usuarioInvestigacao();
    $this->actingAs($outro)
        ->getJson('/app/investigacao/'.$investigacao->id.'/catalogo')
        ->assertNotFound();
    $this->actingAs($outro)
        ->postJson('/app/investigacao/'.$investigacao->id.'/catalogo', ['chaves' => ['protestos']])
        ->assertNotFound();
});

it('não deixa o autosave do layout apagar as fontes escolhidas no catálogo', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Catálogo',
        'alvo_documento' => '19131243000197',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/catalogo', ['chaves' => ['protestos']])
        ->assertOk();

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/salvar', [
            'nome' => 'Catálogo',
            'viewport' => ['x' => 10, 'y' => 20, 'zoom' => 1, 'layout_version' => 1],
            'nos' => [['id' => 'cnpj_19131243000197', 'x' => 5, 'y' => 5]],
        ])
        ->assertOk();

    expect($investigacao->fresh()->fontesEscolhidas())->toBe(['protestos']);
});

it('manda a fonte sensível para o painel, que é onde a finalidade é declarada', function () {
    $user = usuarioInvestigacao();
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Sensível',
        'alvo_documento' => '08403652178',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/catalogo', ['chaves' => ['antecedentes_pf']])
        ->assertOk();

    $acao = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->json('expansoes'))
        ->firstWhere('chaves', ['antecedentes_pf']);

    expect($acao)->not->toBeNull()
        ->and($acao['exige_finalidade_sensivel'])->toBeTrue()
        // Executar daqui devolveria o 422 de `executarFontes` pedindo a declaração LGPD: o card
        // vira caminho para o painel, não botão de consulta.
        ->and((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain('} else if (acao.exige_finalidade_sensivel) {')
        ->toContain('Declarar finalidade e consultar');
});

it('abre o catálogo em modal no quadro, com pino nas fixas, em vez de trocar de tela', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($javascript)
        ->toContain('data-inv-abrir-catalogo')
        ->toContain("abrirCatalogoBtn.addEventListener('click', function () { abrirCatalogo(no, dados); })")
        ->toContain("getJson('/app/investigacao/' + st.id + '/catalogo?documento='")
        ->toContain("postJson('/app/investigacao/' + st.id + '/catalogo'")
        // Fixa: marcada, travada e com o pino — sem o ícone, checkbox travado parece bug.
        ->toContain("(fonte.fixa ? ' disabled' : '')")
        ->toContain('CATALOGO_PINO')
        ->toContain('inv-catalogo-fixada')
        // A marca institucional do item é a MESMA peça do card do painel: logo oficial sobre o
        // monograma determinístico, que continua sendo o fallback das fontes sem marca local.
        ->toContain('marcaAcao({')
        ->toContain('ligarRecursosAcao(lista)')
        // Pontuação não pode virar inicial de monograma ("Protestos ... (IEPTB)" dava "PC(").
        ->toContain("palavra.replace(/[^A-Za-zÀ-ÖØ-öø-ÿ]/g, '')")
        // A troca de tela morreu: o link que levava para `/app/consultas` só existe para a fonte
        // que precisa de dado que o quadro não tem.
        ->not->toContain('abrir o catálogo completo</a>')
        ->and($blade)
        ->toContain('id="inv-catalogo"')
        ->toContain('id="inv-catalogo-lista"')
        ->toContain('id="inv-catalogo-busca"')
        ->toContain('id="inv-catalogo-salvar"')
        ->toContain('.inv-catalogo-item.is-fixa')
        ->toContain('.inv-catalogo-pino')
        ->toContain('.inv-catalogo-item .inv-acao-marca');
});

// ── Conferência da sociedade contra o QSA de hoje ────────────────────────────
//
// O dump da RFB é o retrato de uma competência fechada meses atrás. Desenhar a sociedade sem
// confrontá-la com o QSA que a empresa publica HOJE mandava penhorar cota que já não existe.

it('descarta a empresa cujo QSA de hoje não publica o sócio mascarado', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [[
            'cnpj' => '06970798000180',
            'qualificacao_descricao' => 'Sócio',
            'data_entrada' => '2004-05-07',
        ], [
            'cnpj' => '45675379000178',
            'qualificacao_descricao' => 'Sócio',
            'data_entrada' => '2004-05-07',
        ]],
        'encerradas' => [],
    ]);
    fakeFichaPublica([
        // Confirma: mesma máscara, mesmo nome canônico.
        '06970798000180' => [
            'razao_social' => 'AGRINORTE LTDA',
            'qsa' => [
                ['nome' => 'LUCIA ELIZABETE DEVECCHI', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**', 'qualificacao' => 'Sócio'],
            ],
        ],
        // Desmente: QSA publicado, e ela não está nele.
        '45675379000178' => [
            'razao_social' => 'OUTRA SOCIEDADE LTDA',
            'qsa' => [
                ['nome' => 'JOSE APARECIDO GOMES DA ROCHA', 'tipo' => 'PF', 'cpf_cnpj' => '***259638**', 'qualificacao' => 'Sócio-Administrador'],
            ],
        ],
    ]);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $investigacao->update(['grafo' => [
        'expansoes_mascaradas' => [$noId],
        'expansoes_mascaradas_confirmadas' => [$noId],
    ]]);

    $grafo = app(GrafoService::class)->derivarInvestigacao($user->id, $investigacao->fresh());
    $ids = collect($grafo['nos'])->pluck('id')->all();

    expect($ids)->toContain('pj_06970798000180')
        ->and($ids)->not->toContain('pj_45675379000178');

    $confirmada = collect($grafo['nos'])->firstWhere('id', 'pj_06970798000180');

    expect($confirmada['meta']['conferencia_qsa'])->toContain('confirmada');
});

it('mantém a empresa sem QSA publicado e avisa que a sociedade não foi conferida', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [[
            'cnpj' => '06970798000180',
            'qualificacao_descricao' => 'Sócio',
            'data_entrada' => '2004-05-07',
        ]],
        'encerradas' => [],
    ]);
    // Ficha sem QSA: empresário individual, natureza de exterior e origem fora do ar caem todos
    // aqui. Apagar o vínculo por falta de resposta seria o mesmo defeito do falso "nada consta".
    fakeFichaPublica(['06970798000180' => ['razao_social' => 'AGRINORTE LTDA']]);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    $investigacao->update(['grafo' => [
        'expansoes_mascaradas' => [$noId],
        'expansoes_mascaradas_confirmadas' => [$noId],
    ]]);

    $no = collect(app(GrafoService::class)->derivarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->firstWhere('id', 'pj_06970798000180');

    expect($no)->not->toBeNull()
        ->and($no['meta']['conferencia_qsa'])->toContain('Não conferida');
});

it('mostra no card da pessoa o CPF cancelado e a renda presumida de consultas independentes', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $participante = Participante::where('documento', '08403652178')->firstOrFail();

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cadastro_pf' => ['situacao_cadastral' => 'CANCELADA', 'falecido' => false, 'ano_obito' => null],
    ]);
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'renda_presumida' => [
            'status' => 'Positiva', 'renda_presumida' => 'R$ 2.784,00',
            'renda_familiar' => 'R$ 2.784,00', 'classe_economica' => 'D', 'fonte_renda' => 'AUTÔNOMO',
        ],
    ]);
    // A ficha agregada não pode substituir a situação da Receita, nem outra conta a renda.
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'investigativa_cpf' => ['status' => 'Positiva', 'status_receita' => 'SUSPENSA'],
    ]);
    $outro = usuarioInvestigacao();
    $outroParticipante = Participante::create([
        'user_id' => $outro->id, 'cliente_id' => donoTeste($outro->id),
        'documento' => $participante->documento, 'razao_social' => 'Outra conta', 'tipo_pessoa' => 'PF',
    ]);
    resultadoDeConsultaNoCanvas($outro, $outroParticipante, null, [
        'renda_presumida' => ['status' => 'Positiva', 'renda_presumida' => 'R$ 99.999,00'],
    ]);

    $raiz = collect(app(GrafoService::class)->derivarInvestigacao($user->id, investigacaoDaRede($user))['nos'])
        ->firstWhere('id', 'pf_08403652178');

    expect($raiz['meta']['situacao_cpf'])->toBe('Cancelado')
        ->and($raiz['meta']['renda_presumida'])->toBe('R$ 2.784,00')
        ->and($raiz['meta']['renda_familiar'])->toBe('R$ 2.784,00')
        ->and($raiz['meta']['classe_economica'])->toBe('D')
        ->and($raiz['cpf_origem'])->toBe('Receita Federal')
        ->and($raiz['cpf_observacao'])->toContain('não indica')
        ->and($raiz['renda_observacao'])->toContain('sem comprovação')
        ->and($raiz)->not->toHaveKey('falecido');
});

it('mostra CPF e renda já consultados também na pessoa desenhada além da profundidade', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $raiz = Participante::where('documento', '08403652178')->firstOrFail();
    $parente = Participante::create([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id),
        'documento' => '52998224725', 'razao_social' => 'PARENTE TESTE',
    ]);
    resultadoDeConsultaNoCanvas($user, $raiz, null, [
        'investigativa_cpf' => [
            'status' => 'Positiva',
            'parentes' => [['cpf' => $parente->documento, 'nome' => 'PARENTE TESTE', 'parentesco' => 'Irmão']],
        ],
    ]);
    resultadoDeConsultaNoCanvas($user, $parente, null, [
        'cadastro_pf' => ['situacao_cadastral' => 'SUSPENSA'],
        'renda_presumida' => ['status' => 'Positiva', 'renda_presumida' => 'R$ 3.000,00'],
    ]);

    $grafo = app(GrafoService::class)->derivarLocal($user->id, $raiz->documento, 0);
    $no = collect($grafo['nos'])->firstWhere('id', 'pf_'.$parente->documento);

    expect($no['nivel'])->toBe(1)
        ->and($no['meta']['situacao_cpf'])->toBe('Suspenso')
        ->and($no['meta']['renda_presumida'])->toBe('R$ 3.000,00');
});

it('usa a última resposta de renda sem transformar falta de cobertura em renda zero', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $participante = Participante::where('documento', '08403652178')->firstOrFail();
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'renda_presumida' => ['status' => 'Positiva', 'renda_presumida' => 'R$ 5.000,00', 'classe_economica' => 'C'],
    ])->update(['consultado_em' => now()->subDay()]);
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'renda_presumida' => ['status' => 'Negativa', 'nada_consta' => true],
        'cadastro_pf' => ['status' => 'INDETERMINADO'],
    ]);

    $raiz = collect(app(GrafoService::class)->derivarInvestigacao($user->id, investigacaoDaRede($user))['nos'])
        ->firstWhere('id', 'pf_08403652178');

    expect($raiz['meta']['renda_presumida'])->toBe('Sem informação')
        ->and($raiz['meta'])->not->toHaveKey('classe_economica')
        ->and($raiz['meta'])->not->toHaveKey('situacao_cpf');
});

// ── Óbito ────────────────────────────────────────────────────────────────────

it('carimba o óbito já consultado no nó e marca a sociedade como espólio', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);

    $participante = Participante::where('documento', '08403652178')->firstOrFail();

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cadastro_pf' => ['status' => 'REGULAR', 'falecido' => true, 'ano_obito' => 2019],
        'consultas_realizadas' => ['cadastro_pf'],
    ]);

    $grafo = app(GrafoService::class)->derivarInvestigacao($user->id, investigacaoDaRede($user));
    $raiz = collect($grafo['nos'])->firstWhere('id', 'pf_08403652178');
    $aresta = collect($grafo['arestas'])->firstWhere('de', 'pf_08403652178');

    expect($raiz['falecido'])->toBeTrue()
        ->and($raiz['obito_ano'])->toBe(2019)
        ->and($raiz['meta']['obito'])->toContain('espólio')
        ->and($aresta['espolio'])->toBeTrue()
        ->and($aresta['rotulo'])->toContain('espólio');
});

it('não inventa óbito quando a fonte de CPF ainda não respondeu', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);

    $participante = Participante::where('documento', '08403652178')->firstOrFail();

    // Consulta indisponível não traz a chave `falecido`: ausência de resposta não é "estava viva".
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cadastro_pf' => ['status' => 'INDISPONIVEL', 'mensagem' => 'Não consultado.'],
        'consultas_realizadas' => ['cadastro_pf'],
    ]);

    $raiz = collect(app(GrafoService::class)->derivarInvestigacao($user->id, investigacaoDaRede($user))['nos'])
        ->firstWhere('id', 'pf_08403652178');

    expect($raiz)->not->toHaveKey('falecido');
});

it('não oferece mais consulta de óbito no painel: as duas da Direct Data foram descontinuadas', function () {
    // 🔴 `obito` era FIXA no painel do nó de PF e saiu em 2026-09-02, junto com a irmã sensível
    // `obito_parentescos` — decisão do dono do produto: base revendida, sem fé pública e sem
    // comprovante da origem. Quem responde a pergunta agora é a `certidao_obito`, que traz o
    // documento do cartório e NÃO entra como fixa: fixa é a fonte que se liga sem pensar, e
    // emolumento de até R$ 234,56 não é isso.
    //
    // O que sobrou no canvas para "esta pessoa morreu?" é o `ano_obito` do `cadastro_pf` — só o
    // ano, e exigindo data de nascimento. A perda é real e está registrada no SDD do alvo.
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);

    $chaves = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->json('expansoes'))
        ->pluck('chaves')
        ->flatten();

    expect($chaves->contains('obito'))->toBeFalse()
        ->and($chaves->contains('obito_parentescos'))->toBeFalse();
});

it('carimba o nó com a data do óbito quando quem respondeu foi a consulta de óbito', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);

    $participante = Participante::where('documento', '08403652178')->firstOrFail();

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'obito' => ['status' => 'Positiva', 'consta_obito' => true, 'data_obito' => '12/03/2019'],
        'consultas_realizadas' => ['obito'],
    ]);

    $raiz = collect(app(GrafoService::class)->derivarInvestigacao($user->id, investigacaoDaRede($user))['nos'])
        ->firstWhere('id', 'pf_08403652178');

    // O selo do card continua no ano (é o que cabe), e o ano sai da data quando a fonte não
    // manda os dois campos.
    expect($raiz['falecido'])->toBeTrue()
        ->and($raiz['obito_ano'])->toBe(2019)
        ->and($raiz['obito_data'])->toBe('12/03/2019')
        ->and($raiz['meta']['obito'])->toContain('12/03/2019')
        ->and($raiz['meta']['obito'])->toContain('base nacional de óbitos');
});

it('não carimba óbito quando a consulta de óbito respondeu que nada consta', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);

    $participante = Participante::where('documento', '08403652178')->firstOrFail();

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'obito' => ['status' => 'Negativa', 'consta_obito' => false],
        'consultas_realizadas' => ['obito'],
    ]);

    $raiz = collect(app(GrafoService::class)->derivarInvestigacao($user->id, investigacaoDaRede($user))['nos'])
        ->firstWhere('id', 'pf_08403652178');

    expect($raiz)->not->toHaveKey('falecido');
});

// ── O nascimento que a fonte de PF exige ─────────────────────────────────────

it('deixa de mandar ao painel a fonte cujo único requisito o perfil PF já respondeu', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);

    $acaoDe = function () use ($user, $investigacao) {
        return collect($this->actingAs($user)
            ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
            ->assertOk()
            ->json('expansoes'))->firstWhere('chaves', ['cadastro_pf']);
    };

    expect($acaoDe()['requisitos_faltantes'])->toBe(['birthdate']);

    app(\App\Services\PrivCpfDataService::class)
        ->lembrarIdentidade('08403652178', ['birthdate' => '1940-03-12']);

    expect($acaoDe()['requisitos_faltantes'])->toBe([])
        ->and($acaoDe()['requisitos_acao'])->toBe(['birthdate']);
});

it('coleta o nascimento no próprio canvas e recusa data impossível antes de cobrar', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // O que falta é o que o servidor calculou, não a lista estática do catálogo.
        ->toContain('acao.requisitos_faltantes')
        ->toContain("requisitosAcao.length === 1 && requisitosAcao[0] === 'birthdate'")
        ->toContain('data-inv-nascimento="')
        // 606/607 na origem é FATURADO: data vazia ou futura morre no navegador.
        ->toContain('nascimento > hojeIso()')
        ->toContain('birthdate: identidadeConfirmada.birthdate || null');
});

it('mascara o CPF na digitação e confere o dígito verificador antes do POST', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        ->toContain('function formatarCpfParcial(')
        ->toContain('function cpfValido(')
        ->toContain('function conferirCpf(')
        // O botão só destrava com CPF que passa no DV E casa com a máscara publicada.
        ->toContain("botao.disabled = conferencia.estado !== 'ok'");
});

it('diz por que o CPF foi recusado em vez de devolver um inválido seco', function () {
    $user = usuarioInvestigacao();
    redeComSocioMascaradoDaRaiz($user);
    $investigacao = investigacaoDaRede($user);
    $noId = app(GrafoService::class)->idMascarado('***036521**', 'LUCIA ELIZABETE DEVECCHI');

    // Máscara correta, dígito verificador trocado — foi exatamente o caso relatado em produção.
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId,
            'documento' => '16823362984',
            'acao' => 'confirmar',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', fn (string $erro) => str_contains($erro, 'dígitos verificadores'));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/identificar', [
            'no_id' => $noId,
            'documento' => '1682336',
            'acao' => 'confirmar',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', fn (string $erro) => str_contains($erro, 'incompleto'));
});

// ─────────────────────────────────────────────────────────────────────────────
// F11.1 — a consulta já paga vira nó do quadro
// ─────────────────────────────────────────────────────────────────────────────

/** Alvo PF com duas consultas pagas: a ficha da Receita e a participação societária. */
function alvoComConsultasPagas(User $user): array
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cadastro_pf' => [
            'status' => 'REGULAR',
            'situacao_cadastral' => 'REGULAR',
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'falecido' => false,
        ],
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'participacao_societaria' => ['status' => 'SUCESSO', 'empresas' => []],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lucia',
        'alvo_documento' => '08403652178',
    ]);

    return [$participante, $investigacao];
}

it('a consulta paga vira um grupo colapsado no alvo, e nenhum card antes de abrir', function () {
    $user = usuarioInvestigacao();
    [, $investigacao] = alvoComConsultasPagas($user);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $consultas = collect($grafo['nos'])->where('estado', GrafoService::NO_CONSULTA);

    // Um hub, zero cards: o teto de nós é do quadro inteiro e as entidades vêm primeiro.
    expect($consultas)->toHaveCount(1)
        ->and($consultas->first()['consulta']['hub'])->toBeTrue()
        ->and($consultas->first()['consulta']['total'])->toBe(2)
        ->and($consultas->first()['consulta']['aberta'])->toBeFalse()
        ->and($consultas->first()['documento'])->toBeNull();

    // A linha do hub é PROVENIÊNCIA: não é vínculo entre entidades e não pode herdar a cor da
    // confiança, senão compete com a aresta societária.
    $aresta = collect($grafo['arestas'])->firstWhere('para', $consultas->first()['id']);
    expect($aresta['de'])->toBe('pf_08403652178')
        ->and($aresta['proveniencia'])->toBeTrue()
        ->and($aresta['rotulo'])->toBeNull();
});

it('abrir o grupo desenha um card por fonte, e fechar recolhe — sem cobrar nada', function () {
    $user = usuarioInvestigacao();
    [, $investigacao] = alvoComConsultasPagas($user);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('estado', GrafoService::NO_CONSULTA);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk()
        ->assertJson(['success' => true, 'aberta' => true]);

    $cards = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->where('consulta.hub', false);

    // O rótulo é o TÍTULO DO CARD de `/app/consultas`, não o nome técnico da fonte: o quadro e a
    // tela de consultas precisam chamar a mesma consulta pelo mesmo nome.
    expect($cards->pluck('consulta.chave')->all())
        ->toEqualCanonicalizing(['cadastro_pf', 'participacao_societaria'])
        ->and($cards->firstWhere('consulta.chave', 'cadastro_pf')['rotulo'])
        ->toBe('Cadastro e situação do CPF')
        // O card sai do MESMO presenter de `/app/consultas`: o lote é o destino do "ver completo".
        ->and($cards->every(fn (array $card) => $card['consulta']['lote_id'] > 0))->toBeTrue()
        ->and($cards->every(fn (array $card) => $card['consulta']['repeticoes'] === 1))->toBeTrue();

    // Fechar é o MESMO endpoint: o hub é um interruptor, não uma escrita irreversível.
    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk()
        ->assertJson(['success' => true, 'aberta' => false]);

    expect(collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->where('consulta.hub', false))->toHaveCount(0);
});

it('quinze execucoes da mesma fonte continuam UM card, com o historico na ficha', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    for ($i = 0; $i < 15; $i++) {
        resultadoDeConsultaNoCanvas($user, $participante, null, [
            'cadastro_pf' => ['status' => 'REGULAR', 'nome' => 'LUCIA ELIZABETE DEVECCHI'],
        ]);
    }

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Repetida',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('estado', GrafoService::NO_CONSULTA);

    // 🔴 O card é a FONTE. Repetir a consulta não pode multiplicar o card, senão um alvo
    // consultado quinze vezes enterra a rede societária embaixo do próprio extrato.
    expect($hub['consulta']['total'])->toBe(1)
        ->and(collect($hub['consulta']['fontes'])->pluck('chave')->all())->toBe(['cadastro_pf'])
        ->and($hub['consulta']['fontes'][0]['repeticoes'])->toBe(15);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $cards = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->where('consulta.hub', false);

    // Um card, quinze execuções na ficha — com teto, para o jsonb do quadro não crescer sem fim.
    expect($cards)->toHaveCount(1)
        ->and($cards->first()['consulta']['repeticoes'])->toBe(15)
        ->and($cards->first()['consulta']['execucoes'])
        ->toHaveCount(GrafoService::MAX_EXECUCOES_POR_FONTE)
        ->and($cards->first()['consulta']['execucoes'][0])->toHaveKeys(['consultado_em', 'lote_id', 'situacao']);
});

it('cada execucao carrega o proprio resultado_id e so oferece comprovante que existe', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    // A primeira execução arquivou comprovante; a segunda não. O quadro precisa distinguir as
    // duas — link para comprovante inexistente leva a 404 e é pior que link nenhum.
    $comProvante = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cadastro_pf' => [
            'status' => 'REGULAR',
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'comprovante_arquivo' => 'comprovantes/'.$user->id.'/cadastro_pf.pdf',
        ],
    ]);

    $semProvante = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cadastro_pf' => ['status' => 'REGULAR', 'nome' => 'LUCIA ELIZABETE DEVECCHI'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Comprovante',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('estado', GrafoService::NO_CONSULTA);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->firstWhere('consulta.hub', false);

    $execucoes = collect($card['consulta']['execucoes'])->keyBy('resultado_id');

    expect($card['consulta']['execucoes'])->toHaveCount(2)
        ->and($execucoes[$comProvante->id]['comprovante'])->toBeTrue()
        ->and($execucoes[$semProvante->id]['comprovante'])->toBeFalse();

    // Os dois atalhos por linha, e a URL do comprovante endereçada por execução.
    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain('function atalhosDaExecucao(')
        ->toContain("'/app/consulta/resultado/' + encodeURIComponent(item.resultado_id)")
        ->toContain('>Comprovante</a>')
        ->toContain('>Resultado</a>');
});

it('clicar no grupo abre a ficha com a lista inteira, em vez de so alternar cards invisiveis', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // O clique no hub é LEITURA, como o de qualquer outro card.
        ->toContain('abrirDrawerHubConsultas(no);')
        ->toContain('function blocoHubConsultas(')
        // Desenhar no quadro virou botão explícito dentro da ficha.
        ->toContain('data-inv-mostrar-consultas')
        // Os cards nascem fora da tela em quadro grande: sem enquadrar, abrir parecia não fazer nada.
        ->toContain('if (abrindo && atualizado) { focarNo(atualizado); }')
        // O histórico da fonte repetida mora na ficha, nunca na rede.
        ->toContain('function historicoDaFonte(');
});

it('sub-bloco do pipeline cadastral nao vira consulta: card e o que a tela de consultas mostra', function () {
    $user = usuarioInvestigacao();
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA COM FICHA LTDA',
    ]);

    // `qsa`, `cnaes` e `endereco` são partes da MESMA consulta cadastral, não fontes separadas.
    // Ler as chaves cruas do jsonb desenharia três consultas que ninguém pediu nem pagou.
    resultadoDeConsultaNoCanvas($user, null, $empresa, [
        'razao_social' => 'EMPRESA COM FICHA LTDA',
        'situacao_cadastral' => 'ATIVA',
        'endereco' => ['municipio' => 'CAMPO GRANDE', 'uf' => 'MS'],
        'cnaes' => [['codigo' => '6201500', 'descricao' => 'Desenvolvimento de software']],
        'qsa' => [],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Empresa',
        'alvo_documento' => '19131243000197',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('estado', GrafoService::NO_CONSULTA);

    expect($hub['consulta']['total'])->toBe(1);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    expect(collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->where('consulta.hub', false)
        ->pluck('consulta.chave')->all())->toBe(['cadastro']);
});

it('o autosave do layout nao fecha o grupo que o usuario abriu', function () {
    $user = usuarioInvestigacao();
    [, $investigacao] = alvoComConsultasPagas($user);

    $hub = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('estado', GrafoService::NO_CONSULTA);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    // O autosave troca o layout INTEIRO a cada arraste. Sem o carry-forward do servidor ele
    // apagaria a chave e o grupo se fecharia sozinho no meio do trabalho.
    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/salvar", [
            'viewport' => ['x' => 10, 'y' => 20, 'zoom' => 1.1, 'layout_version' => 1],
            'nos' => [['id' => $hub['id'], 'x' => 120, 'y' => 240]],
        ])
        ->assertOk();

    expect($investigacao->fresh()->expansoesConsultas())->toBe([$hub['id']]);
});

it('grupo de consultas de outra investigacao nao vira chave salva', function () {
    $user = usuarioInvestigacao();
    [, $investigacao] = alvoComConsultasPagas($user);

    // Id com a forma certa e que não existe NESTE quadro: o servidor confere contra o grafo
    // derivado, nunca aceita o que o navegador mandou.
    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", [
            'no_id' => 'cons_'.str_repeat('a', 14),
        ])
        ->assertStatus(422);

    expect($investigacao->fresh()->expansoesConsultas())->toBe([]);
});

// ─────────────────────────────────────────────────────────────────────────────
// F11.2 — o documento registral responde pelo imóvel; F11.3 — o que a consulta trouxe
// ─────────────────────────────────────────────────────────────────────────────

/** Participante PF com um imóvel urbano já localizado no quadro. */
function alvoComImovelNoQuadro(User $user, string $cartorio = '4º RI de São Paulo'): array
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    $bem = BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '173267',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 173267',
        'uf' => 'SP',
        'municipio' => 'São Paulo',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => now(),
        'detalhes' => ['matricula' => '173267', 'cartorio' => $cartorio],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Fulano',
        'alvo_documento' => '08403652178',
    ]);

    return [$participante, $bem, $investigacao];
}

/** O pedido de matrícula, com o endereçamento do imóvel no contexto persistido do alvo. */
function pedidoDeMatricula(User $user, Participante $participante, array $contexto, array $bloco = []): ConsultaResultado
{
    return resultadoDeConsultaNoCanvas($user, $participante, null, [
        'registradores_matricula' => $bloco !== [] ? $bloco : [
            'status' => 'SUCESSO',
            'matricula' => '173267',
            'documento_url' => 'https://exemplo.test/matricula.pdf',
        ],
        '_alvo_contexto' => $contexto,
    ]);
}

it('a matricula pedida fica pendurada no IMOVEL, e sai do grupo da pessoa', function () {
    $user = usuarioInvestigacao();
    [$participante, , $investigacao] = alvoComImovelNoQuadro($user);

    pedidoDeMatricula($user, $participante, [
        'imovel_matricula' => '173267',
        'imovel_cartorio' => '4',
        'imovel_uf' => 'SP',
    ]);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $nos = collect($grafo['nos'])->keyBy('id');
    $imovel = $nos->first(fn (array $no) => ($no['estado'] ?? '') === GrafoService::NO_BEM);
    $card = $nos->first(fn (array $no) => ($no['consulta']['chave'] ?? null) === 'registradores_matricula');

    // O documento nasce visível: são poucos por matrícula, e é exatamente o que se quer ver ao
    // olhar o imóvel. Nada de hub no meio do caminho.
    expect($card)->not->toBeNull();

    $aresta = collect($grafo['arestas'])->firstWhere('para', $card['id']);
    expect($aresta['de'])->toBe($imovel['id'])
        ->and($aresta['proveniencia'])->toBeTrue();

    // 🔴 E SAIU do grupo da pessoa: a mesma consulta em dois lugares faria o contador do hub mentir.
    expect($nos->first(fn (array $no) => ! empty($no['consulta']['hub'])))->toBeNull();
});

it('matricula igual em cartorio diferente NAO ancora no imovel do quadro', function () {
    $user = usuarioInvestigacao();
    // O bem do quadro está no 4º RI; o pedido foi protocolado no 9º.
    [$participante, , $investigacao] = alvoComImovelNoQuadro($user);

    pedidoDeMatricula($user, $participante, [
        'imovel_matricula' => '173267',
        'imovel_cartorio' => '9',
        'imovel_uf' => 'SP',
    ]);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $nos = collect($grafo['nos']);
    $hub = $nos->first(fn (array $no) => ! empty($no['consulta']['hub']));

    // Número de matrícula se repete entre serventias. Colar o documento do 9º RI no imóvel do 4º
    // dentro do quadro que embasa uma penhora é erro caro — na dúvida, fica com a pessoa.
    expect($hub)->not->toBeNull()
        ->and($hub['consulta']['total'])->toBe(1)
        ->and($nos->first(fn (array $no) => ($no['consulta']['chave'] ?? null) === 'registradores_matricula'))
        ->toBeNull();
});

it('documento pago e ainda em fila aparece como espera, e o grupo fechado denuncia', function () {
    $user = usuarioInvestigacao();
    [$participante, , $investigacao] = alvoComImovelNoQuadro($user);

    // Sem imóvel no contexto: o pedido fica com a pessoa, e é o hub que precisa dizer que há
    // dinheiro parado numa fila de cartório.
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'registradores_certidao' => [
            'status' => 'EM_EMISSAO',
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => 'PED-9911'],
        ],
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    expect($hub['consulta']['aguardando'])->toBe(1);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->first(fn (array $no) => ($no['consulta']['chave'] ?? null) === 'registradores_certidao');

    expect($card['consulta']['aguardando'])->toBeTrue()
        ->and($card['consulta']['situacao'])->toBe('Em emissão');
});

it('o card diz o que aquela consulta trouxe para o quadro', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    $resultado = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'pesquisa_previa_bens' => ['status' => 'SUCESSO', 'total' => 1],
    ]);

    // O bem carrega o LOTE e a FONTE que o trouxeram — é daí que sai o "o que eu ganhei com isso".
    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '173267',
        'vinculo' => Bem::VINCULO_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 173267',
        'fonte' => 'pesquisa_previa_bens',
        'consulta_lote_id' => $resultado->consulta_lote_id,
        'consultado_em' => now(),
        'detalhes' => ['matricula' => '173267'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Fulano',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $nos = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])->keyBy('id');
    $card = $nos->first(fn (array $no) => ($no['consulta']['chave'] ?? null) === 'pesquisa_previa_bens');
    $imovel = $nos->first(fn (array $no) => ($no['estado'] ?? '') === GrafoService::NO_BEM);

    expect($card['consulta']['produziu'])->toBe([$imovel['id']]);
});

it('reorganizar nao deixa a consulta empurrar a rede: satelite vira deck do dono', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    // 🔴 A largura de cada nível do arranjo é `quantidadeFaixas * COLUNA`. Enquanto o card de
    // consulta entrava em `porNivelRelacional`, um alvo com 12 consultas abria faixas novas e
    // empurrava a cadeia societária inteira para a direita a cada "Reorganizar" — e o documento
    // pendurado num imóvel caía na faixa relacional enquanto o imóvel ficava na patrimonial.
    //
    // 🔴 A coluna própria à direita (layout v9) resolveu o refluxo e criou pior: a certidão ficava
    // a 2.400 px do CNPJ que ela certifica. No v10 o deck nasce EMBAIXO do dono, e o espaço dele
    // já vem reservado na coluna por `alturaOcupada` — nada colide e nada anda para a direita.
    expect($javascript)
        ->toContain('if (ehNoConsulta(st.porId[id])) { return; }')
        // `ehNoPatrimonial` e não `ehNoImovel`: a PASTA de imóveis também mora na faixa
        // patrimonial. Ela não tem `no.bem`, então o `ehNoImovel` (que abre a ficha do bem) não a
        // reconhece — são duas funções de propósito.
        ->toContain('var destino = ehNoPatrimonial(st.porId[id]) ? porNivelImoveis : porNivelRelacional;')
        // O espaço do deck é reservado na coluna do dono ANTES de qualquer um ser posicionado.
        ->toContain('function alturaOcupada(no)')
        ->toContain('return total + LINHA_DECK + alturaDe(item.no);')
        // O deck é ancorado na posição REAL do dono, e por isso segue também o card fixado à mão
        // e o que `afastarDosFixos` acabou de deslocar.
        ->toContain('function posicionarDecks()')
        ->toContain('deckDeConsultas(dono.id, proveniencia).forEach(function (item) {')
        ->toContain('item.no.x = (dono.x || 0) + RECUO_DECK * item.recuo;')
        // O imóvel não tem hub: o documento registral pendura direto nele, no mesmo recuo 1.
        ->toContain('filhos(filho.id).forEach(function (card) { pilha.push({ no: card, recuo: 2 }); });');
});

it('marca a execucao que MUDOU o veredito, e nomeia o que era antes', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    // Duas execuções da MESMA fonte, e entre elas a certidão virou. É o único motivo real para
    // ter reconsultado — e num extrato de datas iguais é exatamente o que se perde.
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cnd_federal' => ['status' => 'Negativa'],
    ]);
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cnd_federal' => ['status' => 'Positiva'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Veredito',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    // A lista do grupo é onde o alvo inteiro é lido de uma vez: a marca precisa estar lá também.
    expect($hub['consulta']['fontes'][0]['mudou_veredito'])->toBeTrue()
        ->and($hub['consulta']['fontes'][0]['situacao_anterior'])->toBe('Regular');

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->first(fn (array $no) => ($no['consulta']['chave'] ?? null) === 'cnd_federal');

    // Continua UM card (o card é a FONTE), com a marca na fonte e na execução que virou.
    expect($card['consulta']['situacao'])->toBe('Irregular')
        ->and($card['consulta']['mudou_veredito'])->toBeTrue()
        ->and($card['consulta']['situacao_anterior'])->toBe('Regular')
        ->and($card['consulta']['execucoes'][0]['mudou_veredito'])->toBeTrue()
        ->and($card['consulta']['execucoes'][0]['situacao_anterior'])->toBe('Regular')
        // A mais velha não tem anterior com que comparar: nada mudou nela.
        ->and($card['consulta']['execucoes'][1]['mudou_veredito'])->toBeFalse()
        ->and($card['consulta']['execucoes'][1]['situacao_anterior'])->toBeNull();

    // O chip do card é quem grita: vermelho, com o veredito de HOJE no rótulo.
    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain('no.consulta.mudou_veredito')
        ->toContain("['Veredito mudou',");
});

it('nao chama de mudanca de veredito a consulta em espera que simplesmente terminou', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    // ⚠️ "Em emissão" virando resultado é a MESMA consulta terminando. Marcar isso como veredito
    // que mudou encheria de vermelho todo documento assíncrono — e o vermelho pararia de valer.
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'registradores_certidao' => ['status' => 'EM_EMISSAO', 'status_consulta' => 'EM_EMISSAO'],
    ]);
    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'registradores_certidao' => ['status' => 'Negativa'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Espera',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->first(fn (array $no) => ($no['consulta']['chave'] ?? null) === 'registradores_certidao');

    expect($card['consulta']['execucoes'][1]['situacao'])->toBe('Em emissão')
        ->and($card['consulta']['execucoes'][1]['aguardando'])->toBeTrue()
        ->and($card['consulta']['mudou_veredito'])->toBeFalse()
        ->and($card['consulta']['situacao_anterior'])->toBeNull();
});

it('o grupo diz quanto ja foi gasto no alvo, rateando o lote e descontando estorno', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    $lote = function (float $custo, int $participantes) use ($user) {
        return ConsultaLote::create([
            'user_id' => $user->id,
            'plano_id' => null,
            'fontes_selecionadas' => ['cnd_federal'],
            'status' => ConsultaLote::STATUS_CONCLUIDO,
            'total_participantes' => $participantes,
            'creditos_cobrados' => $custo,
            'tab_id' => 't',
        ]);
    };

    $resultado = function (ConsultaLote $lote, array $dados) use ($participante) {
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'participante_id' => $participante->id,
            'cliente_id' => null,
            'status' => 'sucesso',
            'consultado_em' => now(),
            'resultado_dados' => $dados,
        ]);
    };

    // Lote só deste alvo, com DUAS fontes na mesma linha: R$ 40,00 cobrados, R$ 10,00 estornados
    // → R$ 30,00. O custo é do LOTE, não da fonte; duas fontes não podem virar duas cobranças.
    $soDele = $lote(40.00, 1);
    $resultado($soDele, [
        'cnd_federal' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Negativa'],
    ]);

    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id,
        'amount' => 10.00,
        'balance_after' => 0,
        'type' => 'consulta_refund',
        'description' => 'estorno de teste',
        'source_type' => ConsultaLote::class,
        'source_id' => $soDele->id,
    ]);

    // Lote de TRÊS participantes: R$ 60,00 no total, R$ 20,00 rateados para este alvo.
    $compartilhado = $lote(60.00, 3);
    $resultado($compartilhado, ['cnd_estadual' => ['status' => 'Negativa']]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Gasto',
        'alvo_documento' => '08403652178',
    ]);

    $hub = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    expect($hub['consulta']['gasto']['reais'])->toBe(50.00)
        ->and($hub['consulta']['gasto']['rotulo'])->toBe('R$ 50,00')
        ->and($hub['consulta']['gasto']['lotes'])->toBe(2)
        // ⚠️ Rateado: a tela TEM de dizer "aprox." — não existe custo por fonte no banco, e
        // fingir precisão sobre dinheiro é pior do que declarar a aproximação.
        ->and($hub['consulta']['gasto']['rateado'])->toBeTrue();

    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain("['Gasto neste alvo', dadosConsulta.gasto.rotulo")
        ->toContain("' aprox.'");
});

it('nao chama de aproximado o gasto de lotes que cobriram so este alvo', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => ['cnd_federal'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 12.50,
        'tab_id' => 't',
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'cliente_id' => null,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => ['cnd_federal' => ['status' => 'Negativa']],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Gasto exato',
        'alvo_documento' => '08403652178',
    ]);

    $hub = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    expect($hub['consulta']['gasto']['reais'])->toBe(12.50)
        ->and($hub['consulta']['gasto']['rotulo'])->toBe('R$ 12,50')
        ->and($hub['consulta']['gasto']['rateado'])->toBeFalse();
});

it('diz a idade da consulta, e o piso de atencao e configuravel', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    $consulta = function (array $dados, int $diasAtras) use ($user, $participante) {
        $lote = ConsultaLote::create([
            'user_id' => $user->id,
            'plano_id' => null,
            'fontes_selecionadas' => array_keys($dados),
            'status' => ConsultaLote::STATUS_CONCLUIDO,
            'total_participantes' => 1,
            'creditos_cobrados' => 0,
            'tab_id' => 't',
        ]);

        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'participante_id' => $participante->id,
            'cliente_id' => null,
            'status' => 'sucesso',
            'consultado_em' => now()->subDays($diasAtras),
            'resultado_dados' => $dados,
        ]);
    };

    // Uma certidão de 8 meses e uma de hoje. "12/01/2026" lê como recente sem esforço nenhum —
    // é a IDADE que faz o usuário conferir se aquilo ainda serve para o uso do cliente.
    $consulta(['cnd_federal' => ['status' => 'Negativa']], 240);
    $consulta(['cndt' => ['status' => 'Negativa']], 0);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Idade',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $cards = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->where('consulta.hub', false)
        ->keyBy('consulta.chave');

    expect($cards['cnd_federal']['consulta']['dias'])->toBe(240)
        ->and($cards['cnd_federal']['consulta']['idade'])->toBe('há 8 meses')
        ->and($cards['cnd_federal']['consulta']['velha'])->toBeTrue()
        ->and($cards['cndt']['consulta']['dias'])->toBe(0)
        ->and($cards['cndt']['consulta']['idade'])->toBe('hoje')
        ->and($cards['cndt']['consulta']['velha'])->toBeFalse();

    // ⚠️ É PISO DE ATENÇÃO, não validade legal: subir o piso desliga a marca sem mudar o dado.
    // O sistema não tem regra de validade por fonte, e afirmar vencimento seria inventar prazo.
    config(['consultas.idade_alerta_dias' => 400]);

    $velhaComPisoAlto = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('consulta.hub', false)
        ->firstWhere('consulta.chave', 'cnd_federal');

    expect($velhaComPisoAlto['consulta']['dias'])->toBe(240)
        ->and($velhaComPisoAlto['consulta']['idade'])->toBe('há 8 meses')
        ->and($velhaComPisoAlto['consulta']['velha'])->toBeFalse();

    // Âmbar da idade não pode colidir com o âmbar da espera: são coisas diferentes.
    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain("['Consultado', dadosConsulta.idade, 'alerta']")
        ->toContain("' is-consulta-velha'");

    expect((string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php')))
        ->toContain('.inv-no.is-consulta-velha');
});

it('a linha da consulta sabe voltar ao alvo, e reconsultar so MARCA a fonte', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cnd_federal' => ['status' => 'Negativa'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Reconsultar',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $nos = collect($servico->montarInvestigacao($user->id, $investigacao)['nos']);
    $hub = $nos->first(fn (array $no) => ! empty($no['consulta']['hub']));
    $alvo = $nos->firstWhere('documento', '08403652178');

    // O payload do hub não carregava o id do nó dono: a linha sabia QUAL fonte, e não EM QUEM.
    expect($hub['consulta']['alvo_id'])->toBe($alvo['id']);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->firstWhere('consulta.chave', 'cnd_federal');

    // O pai do card é o HUB (ou o imóvel, §15) — nunca o alvo. Por isso o dono viaja no payload.
    expect($card['consulta']['alvo_id'])->toBe($alvo['id']);

    // 🔴 Marcar não é consultar. O caminho reaproveitado é o do catálogo, que só liga a fonte no
    // painel do caso — nenhum lote é aberto e nada é cobrado.
    $lotesAntes = ConsultaLote::where('user_id', $user->id)->count();

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/catalogo", ['chaves' => ['cnd_federal']])
        ->assertOk()
        ->assertJson(['success' => true, 'chaves' => ['cnd_federal']]);

    expect(ConsultaLote::where('user_id', $user->id)->count())->toBe($lotesAntes);

    $js = (string) file_get_contents(public_path('js/investigacao.js'));

    // ⚠️ `salvarCatalogo` SUBSTITUI a seleção inteira: o botão tem de subir a união, nunca só a
    // chave da linha, senão reconsultar apagaria as outras fontes já ligadas na diligência.
    expect($js)
        ->toContain('async function reconsultarDaLinha(')
        ->toContain('chaves: escolhidas.concat([chave])')
        ->toContain('data-inv-reconsultar')
        ->toContain('>Reconsultar</button>');
});

it('o card da consulta feita UMA vez tambem oferece reconsultar', function () {
    // 🔴 O botão só existia dentro de "Execuções desta fonte", que nasce a partir da SEGUNDA
    // execução. A fonte consultada uma vez — a maioria — ficava sem caminho de repetição, e
    // repetir exigia voltar ao catálogo e reachar a linha no meio de 94.
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'cnd_federal' => ['status' => 'Negativa'],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Uma execucao',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->firstWhere('consulta.chave', 'cnd_federal');

    // Uma execução só: o histórico não existe, e mesmo assim o card tem de saber voltar ao alvo.
    expect($card['consulta']['execucoes'])->toHaveCount(1)
        ->and($card['consulta']['alvo_id'])->not->toBeNull();

    // A linha de ações do card é montada mesmo sem lote, e o Reconsultar não depende dele.
    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain('var acoesDoCard = (dados.lote_id')
        ->toContain('+ (dados.chave && dados.alvo_id')
        ->toContain("? '<div class=\"inv-secao inv-acoes-lado\">' + acoesDoCard + '</div>'");
});

it('fonte que so espera a data de nascimento continua ofertada, com o campo no painel', function () {
    // Cenário com revenda disponível mesmo quando o ambiente real está pausado.
    config(['consultas.provedores_ativos.infosimples' => true]);
    // 🔴 `CndFederalFonte::aplicavelPara()` reprova PF sem nascimento. O painel do nó imprimia esse
    // motivo como beco sem saída — sem botão e sem campo — enquanto `/app/consultas` pergunta a
    // data e segue. Falta de dado que o painel colhe não é indisponibilidade.
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'CND Federal',
        'alvo_documento' => $participante->documento,
    ]);

    // A fonte precisa estar VENDÁVEL para o teste medir aplicabilidade, e não manutenção: sem
    // isto o painel responde "Integração em desenvolvimento." e a asserção mede o gate errado.
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []),
            ['cnd_federal'],
        ))),
        // PF liberada é o que produção já tem: sem isto a fonte nem aceita CPF, e o teste mediria
        // "tipo de pessoa em manutenção" em vez do gate do nascimento.
        'advocacia.fontes_pf_liberadas' => array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_pf_liberadas', []),
            ['cnd_federal'],
        ))),
    ]);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/catalogo", ['chaves' => ['cnd_federal']])
        ->assertOk();

    $acaoDe = fn () => collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=08403652178')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', ['cnd_federal']);

    $semData = $acaoDe();

    expect($semData)->not->toBeNull()
        ->and($semData['disponivel'])->toBeTrue()
        ->and($semData['motivo'])->toBeNull()
        ->and($semData['requisitos_faltantes'])->toBe(['birthdate']);

    // Com a data já guardada no perfil durável do CPF, não sobra nada para perguntar.
    \App\Models\PrivCpfCadastro::create([
        'cpf' => '08403652178',
        'nome' => 'LUCIA ELIZABETE DEVECCHI',
        'birthdate' => '1959-04-10',
    ]);

    $comData = $acaoDe();

    expect($comData['disponivel'])->toBeTrue()
        ->and($comData['motivo'])->toBeNull()
        ->and($comData['requisitos_faltantes'])->toBe([]);
});

// ── O documento de identidade (RG × CIN) que a família TJSP/antecedentes_sp exige ────────────

/**
 * Mesmo bug do teste acima ("beco sem saída"), na variante RG × CIN: `certidao_tjsp_criminal`
 * exige RG OU a declaração de CIN, um OU exclusivo que `requisitos_pf` (lista E) não expressa —
 * por isso o campo nem entrava em `requisitos_faltantes`, e o card ficava PERMANENTEMENTE
 * indisponível no canvas (RG/CIN nunca são conhecíveis pelo perfil PF durável). Certidão de
 * pessoa física também exige `genero`, e ele TAMBÉM nunca foi conhecível pelo perfil — sem tratar
 * os dois juntos, corrigir só o RG não tirava a fonte de INDISPONÍVEL (o "hipotético" reprovava
 * pelo gênero em vez de pelo documento).
 */
it('TJSP Criminal sai de INDISPONÍVEL permanente quando RG × CIN e gênero entram no hipotético', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '85567990510',
        'razao_social' => 'DIEGO DE MAGALHAES SIMAS',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'TJSP Criminal',
        'alvo_documento' => $participante->documento,
    ]);

    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []),
            ['certidao_tjsp_criminal'],
        ))),
    ]);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/catalogo", ['chaves' => ['certidao_tjsp_criminal']])
        ->assertOk();

    $acao = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=85567990510')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', ['certidao_tjsp_criminal']);

    expect($acao)->not->toBeNull()
        // Antes desta correção ficava `false` para sempre: RG/CIN não entravam em
        // `requisitos_faltantes`, e mesmo entrando o `genero` isolado já reprovava o hipotético.
        ->and($acao['disponivel'])->toBeTrue()
        ->and($acao['motivo'])->toBeNull()
        ->and($acao['requisitos_faltantes'])->toContain('genero')
        ->and($acao['requisitos_faltantes'])->toContain('rg')
        ->and($acao['requisitos_faltantes'])->toContain('cin_expedicao')
        ->and($acao['requisitos_pf_alternativos'])->toBe([['rg'], ['cin_expedicao']]);
});

/**
 * TJAL soma um TERCEIRO bloqueio ao mesmo problema: `nacionalidade`/`estado_civil` viram CÓDIGO
 * por tabela antes do envio (`codigoNacionalidade()`/`codigoEstadoCivil()`), e o texto genérico
 * "a informar" não bate em nenhuma linha — o hipotético reprovava mesmo com RG e gênero corretos.
 * A UF (Alagoas) não é hipotética: é fato real do alvo, e por isso o teste declara a UF.
 */
it('TJAL Cível sai de INDISPONÍVEL quando nacionalidade/estado civil entram no hipotético com valor real', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '85567990510',
        'razao_social' => 'DIEGO DE MAGALHAES SIMAS',
        'uf' => 'AL',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'TJAL Cível',
        'alvo_documento' => $participante->documento,
    ]);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/catalogo", ['chaves' => ['certidao_tjal_civel']])
        ->assertOk();

    $acao = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=85567990510')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', ['certidao_tjal_civel']);

    expect($acao)->not->toBeNull()
        ->and($acao['disponivel'])->toBeTrue()
        ->and($acao['motivo'])->toBeNull()
        ->and($acao['requisitos_faltantes'])->toContain('genero')
        ->and($acao['requisitos_faltantes'])->toContain('nacionalidade')
        ->and($acao['requisitos_faltantes'])->toContain('estado_civil')
        ->and($acao['requisitos_faltantes'])->toContain('rg')
        ->and($acao['requisitos_faltantes'])->toContain('cin_expedicao')
        ->and($acao['requisitos_pf_alternativos'])->toBe([['rg'], ['cin_expedicao']]);
});

it('a fase 2 do canvas explica o OU do documento de identidade, sem pedir os dois como se fossem E', function () {
    $js = (string) file_get_contents(public_path('js/investigacao.js'));

    $inicio = strpos($js, 'function painelParametros(');
    expect($inicio)->not->toBeFalse();
    expect(substr($js, $inicio, 2000))
        ->toContain('acao.requisitos_pf_alternativos')
        ->toContain("' OU '")
        ->toContain('não precisa preencher os dois');
});

it('o grupo soma os bens que as consultas trouxeram, contando uma vez o que duas fontes acharam', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);

    $bem = function (string $fonte, int $loteId, string $identificador) use ($user, $participante) {
        BemEncontrado::create([
            'user_id' => $user->id,
            'participante_id' => $participante->id,
            'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
            'alvo_documento' => '08403652178',
            'tipo' => Bem::TIPO_IMOVEL_URBANO,
            'identificador' => $identificador,
            'vinculo' => Bem::VINCULO_PROPRIETARIO,
            'confianca' => Bem::CONFIANCA_INDICIO,
            'descricao' => 'Matrícula '.$identificador,
            'fonte' => $fonte,
            'consulta_lote_id' => $loteId,
            'consultado_em' => now(),
            'detalhes' => ['matricula' => $identificador],
        ]);
    };

    // Duas fontes, três bens. (`bens_encontrados_alvo_bem_uq` já impede que o MESMO imóvel seja
    // gravado duas vezes para o mesmo alvo, então o dedupe do grupo é cinto e suspensório — mas o
    // grupo soma listas de fontes diferentes, e somar sem deduplicar é como o número infla.)
    $previa = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'pesquisa_previa_bens' => ['status' => 'SUCESSO', 'total' => 1],
    ]);
    $bem('pesquisa_previa_bens', $previa->consulta_lote_id, '173267');

    $spu = resultadoDeConsultaNoCanvas($user, $participante, null, [
        'spu_dados_imoveis' => ['status' => 'SUCESSO', 'total' => 2],
    ]);
    $bem('spu_dados_imoveis', $spu->consulta_lote_id, '888888');
    $bem('spu_dados_imoveis', $spu->consulta_lote_id, '999999');

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Retorno',
        'alvo_documento' => '08403652178',
    ]);

    $hub = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos'])
        ->first(fn (array $no) => ! empty($no['consulta']['hub']));

    $bens = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos'])
        ->where('estado', GrafoService::NO_BEM)
        ->pluck('id')
        ->all();

    // A união das duas fontes, sem repetição — é o que responde "valeu a pena?" sem abrir nada.
    expect($hub['consulta']['total'])->toBe(2)
        ->and($hub['consulta']['produziu'])->toEqualCanonicalizing($bens)
        ->and($hub['consulta']['produziu'])->toHaveCount(3);

    // 🔴 Quem CONTA é o cliente: os nós removidos do quadro só saem no `montarInvestigacao`,
    // depois de o hub ser montado. Contar aqui prometeria bem que a tela não mostra.
    expect((string) file_get_contents(public_path('js/investigacao.js')))
        ->toContain('function bensNoQuadro(ids)')
        ->toContain("['Trouxe ao quadro', String(bensDoGrupo.length)]");
});

it('nenhum card de CNPJ pede data de nascimento — requisito de PF nao vale para PJ', function () {
    // Cenário com revenda disponível mesmo quando o ambiente real está pausado.
    config(['consultas.provedores_ativos.infosimples' => true]);
    // 🔴 O catálogo devolve `advocacia.requisitos_pf` cru, sem olhar o tipo do alvo, e o painel do
    // nó somava esse mapa para todo mundo. Resultado na tela: o card "Valores a receber (Banco
    // Central)" e o da CND Federal pediam a DATA DE NASCIMENTO de um CNPJ. `/app/consultas` sempre
    // fez o recorte por tipo de pessoa; o canvas não fazia.
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => '10619256000135',
        'razao_social' => 'SD STUDENT TRAVEL LTDA',
        'nome' => 'SD STUDENT TRAVEL LTDA',
        'tipo_pessoa' => 'PJ',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'SD Student Travel',
        'alvo_documento' => $cliente->documento,
        'alvo_cliente_id' => $cliente->id,
    ]);

    // A RFB publica a abertura de graça; o cadastro local ainda não a tem (é a coluna que só a
    // consulta cadastral grava). É exatamente o cenário em que o BCB ficava indisponível.
    fakeFichaPublica(['10619256000135' => [
        'razao_social' => 'SD STUDENT TRAVEL LTDA',
        'data_inicio_atividade' => '2009-02-03',
    ]]);

    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []),
            ['cnd_federal', 'bcb_valores_receber'],
        ))),
    ]);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/catalogo", [
            'chaves' => ['cnd_federal', 'bcb_valores_receber'],
        ])
        ->assertOk();

    $expansoes = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=10619256000135')
        ->assertOk()
        ->json('expansoes'));

    foreach (['cnd_federal', 'bcb_valores_receber'] as $chave) {
        $acao = $expansoes->firstWhere('chaves', [$chave]);

        expect($acao)->not->toBeNull("fonte {$chave} sumiu do painel")
            ->and($acao['requisitos_pf'])->toBe([], "{$chave} continua pedindo requisito de PF")
            ->and($acao['requisitos_acao'])->not->toContain('birthdate')
            ->and($acao['requisitos_faltantes'])->not->toContain('birthdate')
            // Nascimento fora, abertura dentro: o BCB de PJ exige a data de abertura, e ela é fato
            // público — a tela preenche sozinha em vez de virar campo de formulário ou beco.
            ->and($acao['disponivel'])->toBeTrue("{$chave} virou beco sem saída: ".(string) $acao['motivo'])
            ->and($acao['parametros_automaticos'])->toBe(['data_inicio_atividade' => '2009-02-03']);
    }
});

it('fonte ja entregue vira "consultar novamente", com a data da ultima', function () {
    // 🔴 O botão dizia "Consultar" para sempre. O histórico da conta mostra o preço disso: o mesmo
    // CNPJ com as mesmas fontes pagas em três lotes dentro de uma hora, porque nada na tela
    // separava "ainda não fiz" de "já está pronto".
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Open Knowledge',
        'alvo_documento' => $participante->documento,
    ]);

    $acaoDe = fn (string $chave) => collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', [$chave]);

    expect($acaoDe('participacao_societaria')['ja_consultada'])->toBeFalse();

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'fontes_selecionadas' => ['participacao_societaria'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['participacao_societaria' => ['status' => 'Negativa']],
        'consultado_em' => '2026-08-20 14:00:00',
    ]);

    $depois = $acaoDe('participacao_societaria');

    expect($depois['ja_consultada'])->toBeTrue()
        ->and($depois['consultada_em'])->toBe('20/08/2026');

    // Consulta que FALHOU e foi estornada não pode virar "já consultada" — o usuário não recebeu
    // nada, e esconder o botão de primeira vez seria esconder a entrega que ele ainda não teve.
    $loteFalho = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'fontes_selecionadas' => ['inpi_marcas_titular'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteFalho->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_ERRO,
        'resultado_dados' => [],
        'consultado_em' => '2026-08-21 14:00:00',
    ]);

    expect($acaoDe('inpi_marcas_titular')['ja_consultada'])->toBeFalse();
});

it('o cadastro gratuito nao se vende como inedito quando a ficha ja esta no quadro', function () {
    // A rede do canvas é derivada da MESMA origem gratuita do `cadastro` (minhareceita): razão
    // social e QSA aparecem no quadro antes de qualquer consulta registrada. O botão dizia
    // "Consultar sem custo" para algo que o usuário estava vendo na tela.
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
        'nome' => 'OPEN KNOWLEDGE BRASIL',
        'tipo_pessoa' => 'PJ',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Open Knowledge',
        'alvo_documento' => $cliente->documento,
        'alvo_cliente_id' => $cliente->id,
    ]);

    $cadastro = fn () => collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', ['cadastro']);

    fakeFichaPublica(['19131243000197' => [
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
        'data_inicio_atividade' => '2013-11-14',
    ]]);

    $comFicha = $cadastro();

    expect($comFicha['ja_no_quadro'])->toBeTrue()
        ->and($comFicha['ja_consultada'])->toBeTrue()
        // Sem lote nenhum: a data de "última consulta" seria uma invenção.
        ->and($comFicha['consultada_em'])->toBeNull();
});

it('origem cadastral fora do ar deixa o cadastro como oferta de primeira vez', function () {
    // O contraponto do caso acima: sem ficha no quadro não há nada a "consultar novamente", e a
    // marca não pode virar um adorno permanente do card gratuito. O `beforeEach` deixa a origem
    // pública indisponível — é esse o cenário medido aqui, com UMA requisição.
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
        'nome' => 'OPEN KNOWLEDGE BRASIL',
        'tipo_pessoa' => 'PJ',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Open Knowledge',
        'alvo_documento' => $cliente->documento,
        'alvo_cliente_id' => $cliente->id,
    ]);

    $cadastro = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')
        ->assertOk()
        ->json('expansoes'))->firstWhere('chaves', ['cadastro']);

    expect($cadastro['ja_no_quadro'])->toBeFalse()
        ->and($cadastro['ja_consultada'])->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| O que a LINHA afirma
|--------------------------------------------------------------------------
| A rede é lida por quem vai decidir se penhora. Uma etiqueta que diga "Sócio"
| onde a Receita publicou "Administrador" — ou "Vínculo não informado" onde o
| ONR devolveu apontamento — troca o fato pelo palpite na tela paga.
*/

it('separa no QSA publicado quem tem cota de quem apenas administra', function () {
    $user = usuarioInvestigacao();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '03007331000141',
        'razao_social' => 'MERCADO LIVRE BRASIL LTDA',
    ]);

    // Shape real: a Receita publica administrador e sócio na MESMA lista, e só a qualificação separa.
    resultadoDeConsultaNoCanvas($user, null, $cliente, [
        'razao_social' => 'MERCADO LIVRE BRASIL LTDA',
        'qsa' => [
            ['nome' => 'FERNANDO YUNES ELIAS FRAIH', 'tipo' => 'PF', 'cpf_cnpj' => '***550179**', 'qualificacao' => 'Administrador', 'data_entrada' => '2024-01-16'],
            ['nome' => 'MERCADOLIBRE, INC.', 'tipo' => 'PJ', 'cpf_cnpj' => '05528233000107', 'qualificacao' => 'Sócio Pessoa Jurídica Domiciliado no Exterior', 'data_entrada' => '2010-01-12'],
        ],
    ]);

    $arestas = collect(app(GrafoService::class)->derivar($user->id, '03007331000141')['arestas'])
        ->keyBy(fn (array $aresta) => $aresta['de']);

    $administrador = $arestas->get(app(GrafoService::class)->idMascarado('***550179**', 'FERNANDO YUNES ELIAS FRAIH'));
    $socio = $arestas->get('pj_05528233000107');

    expect($administrador['vinculo'])->toBe(Bem::VINCULO_ADMINISTRADOR)
        ->and($administrador['vinculo_rotulo'])->toBe('Administrador')
        ->and($administrador['explicacao'])->toContain('participação no capital')
        // A origem continua sendo a ficha cadastral pública, e o drawer precisa poder dizê-lo.
        ->and($administrador['fonte'])->toBe('cadastro')
        ->and($socio['vinculo'])->toBe(Bem::VINCULO_SOCIO);
});

it('não escreve o cargo na linha de uma participação que já acabou', function () {
    $user = usuarioInvestigacao();
    fakeParticipacaoMascarada([
        'status' => 'encontrado',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [['cnpj' => '19131243000197', 'qualificacao_descricao' => 'Sócio-Administrador', 'data_entrada' => '2019-03-14']],
        'encerradas' => [['cnpj' => '06970798000180', 'qualificacao_descricao' => 'Sócio-Administrador', 'saida_detectada_em' => '2026-05']],
    ]);

    $arestas = collect(app(GrafoService::class)
        ->derivarLocalMascarado($user->id, '***036521**', 'LUCIA ELIZABETE DEVECCHI')['arestas'])
        ->keyBy('para');

    // Viva: vale a qualificação publicada. Encerrada: a etiqueta diz que acabou, e o cargo desce
    // para o drawer — antes as duas liam "Sócio-Administrador" e só o tracejado as separava.
    expect($arestas->get('pj_19131243000197')['rotulo'])->toBe('Sócio-Administrador')
        ->and($arestas->get('pj_06970798000180')['vinculo'])->toBe(Bem::VINCULO_EX_SOCIO)
        ->and($arestas->get('pj_06970798000180')['rotulo'])->toBe('Ex-sócio')
        ->and($arestas->get('pj_06970798000180')['qualificacao'])->toBe('Sócio-Administrador');
});

it('chama de apontamento o que a pesquisa prévia devolveu, e explica o que ela não afirmou', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '12562',
        'vinculo' => Bem::VINCULO_INDETERMINADO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 12562',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => now(),
        'detalhes' => ['matricula' => '12562'],
    ]);

    $aresta = collect(app(GrafoService::class)->derivar($user->id, '08403652178')['arestas'])
        ->firstWhere('vinculo', Bem::VINCULO_INDETERMINADO);

    expect($aresta['rotulo'])->toBe('Apontamento')
        ->and($aresta['vinculo_rotulo'])->toBe('Vínculo não informado')
        ->and($aresta['confianca_rotulo'])->toBe('Indício')
        ->and($aresta['confianca_explicacao'])->toContain('não confirmou a que título');
});

it('deixa o cargo do sócio fora do nome da empresa e fora da confiança da proveniência', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    // O agregador de bens grava "RAZÃO · Sócio-Administrador" na descrição; o cargo é de quem está
    // do OUTRO lado da linha, e no card da empresa lia como se a empresa fosse a sócia.
    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '19131243000197',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'DEVECCHI & CAMPOS LTDA · Sócio-Administrador',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['qualificacao_descricao' => 'Sócio-Administrador'],
    ]);

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178');
    $empresa = collect($grafo['nos'])->firstWhere('id', 'pj_19131243000197');
    $aresta = collect($grafo['arestas'])->firstWhere('para', 'pj_19131243000197');

    expect($empresa['rotulo'])->toBe('DEVECCHI & CAMPOS LTDA')
        ->and($aresta['rotulo'])->toBe('Sócio-Administrador')
        ->and($aresta['vinculo'])->toBe(Bem::VINCULO_SOCIO);
});

it('classifica a qualificação publicada sem inventar sociedade', function () {
    expect(Bem::vinculoPorQualificacao('Sócio-Administrador'))->toBe(Bem::VINCULO_SOCIO)
        ->and(Bem::vinculoPorQualificacao('Titular Pessoa Física Residente ou Domiciliado no Brasil'))->toBe(Bem::VINCULO_SOCIO)
        ->and(Bem::vinculoPorQualificacao('Administrador'))->toBe(Bem::VINCULO_ADMINISTRADOR)
        ->and(Bem::vinculoPorQualificacao('Diretor'))->toBe(Bem::VINCULO_ADMINISTRADOR)
        ->and(Bem::vinculoPorQualificacao('Procurador'))->toBe(Bem::VINCULO_ADMINISTRADOR)
        // Sem qualificação NADA é decidido aqui: quem chamou mantém o padrão da própria fonte.
        ->and(Bem::vinculoPorQualificacao(null))->toBeNull()
        ->and(Bem::vinculoPorQualificacao('Qualificação inexistente'))->toBeNull()
        ->and(Bem::vinculoEncerrado(Bem::VINCULO_ADMINISTRADOR))->toBe(Bem::VINCULO_EX_ADMINISTRADOR);
});

it('agrupa no filtro o contato informado à mão e a administração, e explica a linha no drawer', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // Filtro de contato: as duas origens, a da Receita e a da ficha local.
        ->toContain("aresta.origem === 'cadastro' || aresta.origem === 'cadastro_local'")
        ->toContain("'telefone_informado', 'email_informado', 'endereco_informado'")
        ->toContain("administracao: { rotulo: 'Administração'")
        ->toContain("if (vinculo === 'administrador') { return 'administracao'; }")
        // Arranjo continua enxergando as duas como ligação entre pessoas.
        ->toContain('function ehLigacaoDePessoa(aresta)')
        // Drawer da linha: o que ela afirma, com que confiança e desde quando.
        ->toContain("linhaDl('Relação', aresta.vinculo_rotulo || aresta.rotulo || '-')")
        ->toContain("linhaDl('Confiança', aresta.confianca_rotulo)")
        ->toContain("linhaDl('Período', aresta.desde + ' - ' + aresta.ate)")
        ->toContain('<p class="inv-dica">\' + esc(aresta.explicacao)');
});

it('não esmaece para sempre o nó que ficou sem nenhuma aresta depois de uma remoção', function () {
    // 🔴 Remover os cards vizinhos apaga as arestas do nó que sobrou. `aplicarFiltrosVinculo`
    // marcava esse órfão como `is-filtrado` (opacity .14) e nenhum toggle de "Relações" o trazia
    // de volta — não há aresta de grupo nenhum para religar. O quadro ficava meio translúcido
    // sem caminho de volta.
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        ->toContain('nosComAresta[aresta.de] = true;')
        ->toContain('var orfao = !nosComAresta[no.id];')
        ->toContain('var manter = orfao');
});

// ═════════════════════════════════════════════════════════════════════════════
// Dossiê do nó: profundidade e correlações
//
// O drawer respondia "o que existe salvo sobre este documento", um bloco por assunto. O que fecha
// diligência é o que esses registros dizem POSTOS LADO A LADO — e é isso que estes testes travam,
// junto do teto de cada afirmação: correlação é indício, nunca conclusão.
// ═════════════════════════════════════════════════════════════════════════════

it('diz se a certidão vale hoje, abre o PDF e não esconde a que foi pedida e ainda não chegou', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA INVESTIGADA LTDA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '19131243000197',
    ]);

    Certidao::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'cndt',
        'orgao' => 'Tribunal Superior do Trabalho',
        'status' => 'Negativa',
        'certidao_codigo' => 'CNDT-2026-001',
        'emitida_em' => now()->subDays(10)->toDateString(),
        'valida_ate' => now()->subDay()->toDateString(),
        'arquivo_path' => 'comprovantes/'.$user->id.'/cndt.pdf',
    ]);

    Certidao::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'certidao_tjsp',
        'orgao' => 'Tribunal de Justiça de São Paulo',
        'status' => 'Negativa',
        'emitida_em' => now()->toDateString(),
        // Sem `valida_ate`: origem que não publica prazo existe, e isso NÃO é vencimento.
    ]);

    CertidaoPedido::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'certidao_tjms',
        'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
        'estado' => CertidaoPedido::PROCESSANDO,
        'solicitado_em' => now()->subHours(3),
    ]);

    $resposta = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=19131243000197')
        ->assertOk()
        // Vencida ontem é vencida, e a tela diz há quantos dias — não obriga o leitor a fazer a conta.
        // A lista sai da mais recente para a mais antiga: a emitida hoje vem antes da de dez dias.
        // ⚠️ Sem prazo publicado ≠ vencida.
        ->assertJsonPath('certidoes.0.validade_estado', 'indefinida')
        ->assertJsonPath('certidoes.0.validade_rotulo', 'Sem validade declarada')
        ->assertJsonPath('certidoes.1.validade_estado', 'vencida')
        ->assertJsonPath('certidoes.1.validade_rotulo', 'Vencida há 1 dia')
        ->assertJsonPath('certidoes.1.codigo', 'CNDT-2026-001')
        // Pedido em fila não é ausência de certidão: sem esta lista o usuário pede (e paga) de novo.
        ->assertJsonPath('certidoes_pendentes.0.estado', CertidaoPedido::PROCESSANDO)
        ->json();

    expect($resposta['certidoes'][1]['arquivo_url'])
        ->toBe(route('app.arquivos.download', app(App\Services\Arquivos\ArquivoUsuarioService::class)
            ->identificador('comprovantes/'.$user->id.'/cndt.pdf')))
        ->and($resposta['certidoes'][0]['arquivo_url'])->toBeNull();
});

it('diz de que lado o alvo está no processo e traz as últimas movimentações de CADA um', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'EMPRESA INVESTIGADA LTDA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '19131243000197',
    ]);

    $barulhento = Processo::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => Processo::formatarNumero('00419136220068260224'),
        'tribunal' => 'TJSP',
        'classe' => 'Execução Fiscal',
        'valor_acao' => 97400,
        'distribuicao_em' => '2026-01-17',
        'ativo' => true,
        'polos' => [
            'exeqte' => 'Fazenda Pública do Estado de São Paulo',
            'exectdo' => 'Empresa Investigada Ltda Advogado:  Fulano de Tal',
        ],
        'ultima_vez_visto_em' => now(),
    ]);

    $silencioso = Processo::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'numero_cnj' => '10093376420268260114',
        'numero_formatado' => Processo::formatarNumero('10093376420268260114'),
        'tribunal' => 'TJSP',
        'classe' => 'Ação de Cobrança',
        'ultima_vez_visto_em' => now()->subDay(),
    ]);

    // 🔴 O teto de movimentações era GLOBAL: seis andamentos de uma ação apagavam o único da outra.
    foreach (range(1, 6) as $dia) {
        ProcessoMovimentacao::create([
            'processo_id' => $barulhento->id,
            'data' => '2026-08-0'.$dia,
            'texto' => 'Andamento '.$dia,
            'hash' => ProcessoMovimentacao::hashDe('2026-08-0'.$dia, 'Andamento '.$dia),
            'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
            'detectada_em' => now(),
        ]);
    }

    ProcessoMovimentacao::create([
        'processo_id' => $silencioso->id,
        'data' => '2026-07-30',
        'texto' => 'Distribuição por sorteio',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-30', 'Distribuição por sorteio'),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'detectada_em' => now(),
    ]);

    $dados = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=19131243000197')
        ->assertOk()
        // De que lado o alvo está — a primeira pergunta de qualquer execução.
        ->assertJsonPath('processos.0.polo', 'Executado')
        ->assertJsonPath('processos.0.valor', 'R$ 97.400,00')
        ->assertJsonPath('processos.0.distribuicao_em', '17/01/2026')
        ->json();

    // O advogado colado no mesmo campo pelo tribunal não vira parte.
    expect(collect($dados['processos'][0]['partes'])->firstWhere('papel', 'Executado')['nomes'])
        ->toBe('Empresa Investigada Ltda')
        ->and(collect($dados['processos'][0]['partes'])->pluck('papel')->all())
        ->toBe(['Exequente', 'Executado']);

    $porProcesso = collect($dados['movimentacoes'])->groupBy('processo_id');

    expect($porProcesso->get($barulhento->id))->toHaveCount(3)
        ->and($porProcesso->get($silencioso->id))->toHaveCount(1);
});

it('cruza o acervo e aponta sócio que se repete, empresa no mesmo endereço e bem de outro alvo', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '08403652178',
    ]);

    $quadro = fn (string $razao) => [
        'endereco' => 'RUA ANDRE SARAIVA, 592 — VILA SONIA, SAO PAULO/SP',
        'data_entrada' => '2024-06-07',
        'situacao_cadastral' => 'ATIVA',
        'capital_social' => 10000,
        'socios' => [
            ['nome' => 'MARCOS CARDOSO TALARICO', 'tipo' => 'PF', 'cpf_cnpj' => '***046588**',
                'qualificacao' => 'Sócio-Administrador', 'data_entrada' => '2024-06-07'],
            ['nome' => 'FULANO DE TAL', 'tipo' => 'PF', 'cpf_cnpj' => '***036521**',
                'qualificacao' => 'Sócio', 'data_entrada' => '2024-06-07'],
        ],
    ];

    foreach (['55442499000189' => 'HPTRAVEL LTDA', '55442499000260' => 'HPCARGO LTDA'] as $cnpj => $razao) {
        BemEncontrado::create([
            'user_id' => $user->id,
            'participante_id' => $participante->id,
            'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
            'alvo_documento' => '08403652178',
            'tipo' => Bem::TIPO_EMPRESA,
            'identificador' => $cnpj,
            'vinculo' => Bem::VINCULO_SOCIO,
            'confianca' => Bem::CONFIANCA_INDICIO,
            'descricao' => $razao.' · Sócio',
            'fonte' => 'participacao_societaria',
            'consultado_em' => now(),
            'detalhes' => $quadro($razao),
        ]);
    }

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '062661/9733',
        'vinculo' => Bem::VINCULO_INDETERMINADO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 9733 · DOURADOS - 1ª CIRCUNSCRIÇÃO',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => now(),
    ]);

    // O MESMO imóvel apontado para outro documento do acervo.
    $outro = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '23004658844',
        'razao_social' => 'BELTRANA DE TAL',
    ]);
    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $outro->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '23004658844',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => '062661/9733',
        'vinculo' => Bem::VINCULO_INDETERMINADO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'Matrícula 9733 · DOURADOS - 1ª CIRCUNSCRIÇÃO',
        'fonte' => 'pesquisa_previa_bens',
        'consultado_em' => now(),
    ]);

    $dados = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=08403652178')
        ->assertOk()
        ->json();

    $correlacoes = collect($dados['correlacoes'])->keyBy('chave');

    // O vizinho de sociedade: quem acompanha o alvo de empresa em empresa.
    expect($correlacoes->get('socio_recorrente')['itens'][0]['texto'])
        ->toContain('MARCOS CARDOSO TALARICO')
        // 🔴 A máscara viaja como veio — é o que permite reconhecer, e completá-la seria republicar
        // o que o mascaramento existe para dificultar.
        ->toContain('***046588**')
        ->and($correlacoes->get('socio_recorrente')['nao_afirma'])->toContain('não identidade')
        ->and($correlacoes->get('endereco_societario')['itens'][0]['contexto'])->toContain('2 empresas')
        ->and($correlacoes->get('bem_compartilhado')['itens'][0]['contexto'])->toContain('230.046.588-44');

    // O alvo não é apontado como "sócio recorrente" de si mesmo? Ele É: aparece nos dois quadros —
    // e é informação legítima. O que não pode é a correlação inventar quem não está publicado.
    expect(collect($correlacoes->get('socio_recorrente')['itens'])->pluck('texto')->implode(' '))
        ->not->toContain('BELTRANA');

    // Bens agora carregam o que a fonte publicou junto, em vez de uma linha de três palavras.
    $empresa = collect($dados['bens'])->firstWhere('tipo_chave', Bem::TIPO_EMPRESA);

    expect(collect($empresa['fatos'])->pluck('label')->all())->toContain('Capital social', 'Situação')
        ->and(collect($empresa['socios'])->pluck('documento')->all())->toContain('***046588**');
});

it('reconhece cadastro seu do outro lado do processo e a entrada em sociedade perto da distribuição', function () {
    $user = usuarioInvestigacao();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO DE TAL',
    ]);
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'razao_social' => 'EMBALAGENS VITORIA LTDA',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '08403652178',
    ]);

    Processo::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'numero_cnj' => '10093376420268260114',
        'numero_formatado' => Processo::formatarNumero('10093376420268260114'),
        'tribunal' => 'TJSP',
        'classe' => 'Ação de Cobrança',
        'distribuicao_em' => '2026-01-17',
        'polos' => [
            'reqte' => 'Embalagens Vitória Ltda',
            'reqdo' => 'Fulano de Tal',
        ],
        'ultima_vez_visto_em' => now(),
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '08403652178',
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => '55442499000189',
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'HPTRAVEL LTDA · Sócio',
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['data_entrada' => '2026-03-02', 'socios' => []],
    ]);

    $correlacoes = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=08403652178')
        ->assertOk()
        ->json('correlacoes'))->keyBy('chave');

    expect($correlacoes->get('contraparte_no_acervo')['itens'][0]['texto'])
        ->toContain('EMBALAGENS VITORIA LTDA')
        ->toContain('Requerente')
        // Casamento por NOME publicado pelo tribunal: homônimo existe, e a tela diz isso.
        ->and($correlacoes->get('contraparte_no_acervo')['nao_afirma'])->toContain('homônimo existe')
        ->and($correlacoes->get('janela_societaria')['itens'][0]['contexto'])->toContain('DEPOIS')
        // 🔴 Coincidência de datas não é fraude, e o texto não deixa a tela sugerir isso.
        ->and($correlacoes->get('janela_societaria')['nao_afirma'])->toContain('fraude');
});

it('abre a ficha da PESSOA com o que a consulta de CPF já pagou, sem consultar de novo', function () {
    $user = usuarioInvestigacao();
    Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'FULANO',
    ]);
    PrivCpfCadastro::create([
        'user_id' => $user->id,
        'cpf' => '08403652178',
        'nome' => 'FULANO',
        'nome_oficial' => 'FULANO DE TAL',
        'birthdate' => '1959-04-10',
        'nome_mae' => 'CICLANA DE TAL',
        'uf' => 'MS',
    ]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Teste',
        'alvo_documento' => '08403652178',
    ]);

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/informacoes?documento=08403652178')
        ->assertOk()
        // O nó de PF abria só com a tabela do card, mesmo com a `cadastro_pf` arquivada no acervo.
        ->assertJsonPath('identidade.itens.0.label', 'Nome na Receita')
        ->assertJsonPath('identidade.itens.0.valor', 'FULANO DE TAL')
        ->assertJsonPath('identidade.itens.1.valor', '10/04/1959')
        // PJ continua com a ficha pública da Receita; PF não inventa uma segunda.
        ->assertJsonPath('ficha_cadastral', null);
});

it('desenha correlação, validade e polo no drawer, e o que cada bloco não afirma', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // Correlações primeiro e ABERTAS: enterradas em grupo fechado, ninguém as encontraria.
        ->toContain("grupoDetalhe('Correlações', correlacoes.length, blocoCorrelacoes(correlacoes), true)")
        ->toContain('<p class="inv-dica is-limite">\' + esc(correlacao.nao_afirma)')
        // Semáforo de validade e polo do processo.
        ->toContain('inv-validade is-')
        ->toContain("(processo.polo ? '<span class=\"inv-ficha-chip\">'")
        // O bem passou a mostrar o que a fonte trouxe junto.
        ->toContain('Quadro societário publicado</div>')
        ->toContain('function rodapeParcial(mostrados, total, nome)')
        // A ficha da PESSOA reusa a MESMA tabela de identidade da ficha pública de CNPJ.
        ->toContain('htmlResumoDrawer(no, identidade.itens)');

    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($blade)->toContain('.inv-validade.is-vencida')
        ->toContain('.inv-ficha-topo');
});

it('mostra a mensagem que o servidor mandou, e recusa a finalidade curta antes do POST', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        // 🔴 São DOIS envelopes de erro: o nosso (`error`) e o do Laravel, que um `validate()`
        // recusado devolve como `{message, errors:{campo:[…]}}`. Lendo só `error`, um POST
        // `/finalidade` com "Teste" virava "Não foi possível concluir a operação." na tela — o
        // usuário não descobria que faltavam caracteres, e o texto certo já existia no controller.
        ->toContain('function mensagemDeErro(dados, padrao)')
        ->toContain('var validacao = dados.errors ? Object.values(dados.errors)[0] : null;')
        ->toContain('return (validacao && validacao[0]) || dados.error || dados.message || padrao;')
        // Os três buscadores leem pela MESMA peça: só o `postForm` acertava, e a correção dele
        // nunca tinha chegado aos outros dois.
        ->toContain("new Error(mensagemDeErro(dados, 'Não foi possível concluir a operação.'))")
        // A recusa carrega QUAL campo faltou: sem isto, um 422 de finalidade acendia uma frase no
        // topo e deixava o usuário procurando onde, num bloco de três campos.
        // Sem `campo` explícito, o primeiro erro de validação aponta o campo.
        ->toContain("falha.campo = dados && dados.campo\n                ? dados.campo\n                : (dados && dados.errors ? Object.keys(dados.errors)[0] || null : null);")
        ->toContain("throw new Error(mensagemDeErro(dados, 'Não foi possível carregar os dados.'));")
        ->toContain("throw new Error(mensagemDeErro(dados, 'Não foi possível enviar a imagem.'));")
        // O mínimo da finalidade num lugar só, espelhando `advocacia.sensivel.finalidade_min`.
        ->toContain('var FINALIDADE_MIN = 10;')
        ->toContain('if (finalidade.length < FINALIDADE_MIN) {')
        // E dito na tela ANTES de digitar: recusar depois do clique é pior que avisar antes.
        ->toContain('com pelo menos \' + FINALIDADE_MIN + \' caracteres.')
        // Candidato único não pede clique: o servidor devolve `confirmado` e a tela só anuncia e
        // recarrega. O seletor continua existindo — para quando há mais de um, que é quando a
        // pergunta carrega decisão.
        ->toContain('if (dados.confirmado) {')
        ->toContain("' confirmado pela máscara.'")
        ->toContain("var titulo = 'Escolha entre ' + candidatos.length + ' candidatos';")
        // Pessoa citada sem CPF que já está no quadro com CPF: a tela pergunta, e o servidor não
        // funde sozinho — `JOSE DA SILVA` e `JOSE DA SILVA JUNIOR` são pai e filho.
        ->toContain('function blocoMesmaPessoa(no)')
        ->toContain('var sugestoes = no.sugestoes_pessoa || [];')
        ->toContain("'<p class=\"inv-sugestao-titulo\">Pode ser a mesma pessoa</p>'")
        ->toContain("await postJson('/app/investigacao/' + st.id + '/mesma-pessoa', {")
        ->toContain("status(acao === 'recusar' ? 'sugestão descartada' : 'pessoas unidas');")
        // Card que espera resposta se anuncia: sem marca, a pergunta só existe para quem por
        // acaso abrir aquele card no meio de dezenas de outros iguais.
        ->toContain("+ (no.pede_acao ? ' is-pede-acao is-pede-' + no.pede_acao : '')")
        // A hipótese também é LINHA no grafo — tracejada, porque liga o que talvez seja um só.
        ->toContain("+ (aresta.hipotese ? ' is-tracejada is-hipotese' : '')");

    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect($blade)
        ->toContain('.inv-aresta.is-hipotese')
        ->toContain('.inv-no.is-pede-acao::after')
        ->toContain('@keyframes inv-halo-acao')
        // 🔴 Movimento é convite, não requisito: sem animação o halo fica FIXO e a marca continua
        // de pé. Um pulso que some por completo deixaria o card indistinguível dos vizinhos.
        ->toContain('.inv-no.is-pede-acao::after { animation: none; box-shadow: 0 0 0 3px rgba(30,70,121,.3); }');

    // O número da tela tem de ser o número que o servidor cobra — se o config mudar, o teste cai.
    expect(config('advocacia.sensivel.finalidade_min'))->toBe(10);
});

it('o card da consulta carrega o que a fonte RESPONDEU, sem abrir o lote', function () {
    // 🔴 O quadro dizia só "Consta"/"Nada consta" e a data. Saber QUANTOS veículos, quais placas
    // ou até quando a certidão vale exigia abrir `/app/consulta/lote/{id}` em outra aba — uma vez
    // por card, toda vez. O resumo é releitura do MESMO bloco do presenter que já monta a
    // situação: nenhuma query nova, nenhuma origem chamada, nenhuma cobrança.
    $user = usuarioInvestigacao();

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '08403652178',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);

    resultadoDeConsultaNoCanvas($user, $participante, null, [
        'historico_veicular' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 3,
            'registros' => [
                ['placa' => 'NRR-3935', 'chassi' => '9321JN5J9CD035191'],
                ['placa' => 'ABC-1234', 'chassi' => '9BWZZZ377VT004251'],
                ['placa' => 'XYZ-9876', 'chassi' => '93HGD18408Z201234'],
            ],
            'mensagem' => 'Constam 3 veículo(s) relacionados a este documento.',
        ],
    ]);

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lucia',
        'alvo_documento' => '08403652178',
    ]);

    $servico = app(GrafoService::class);
    $hub = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('estado', GrafoService::NO_CONSULTA);

    // A ficha do grupo é onde o alvo é lido inteiro: a frase de cada fonte tem de estar lá também.
    expect($hub['consulta']['fontes'][0]['resumo_linha'])
        ->toBe('Constam 3 veículo(s) relacionados a este documento.');

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/consultas/expandir", ['no_id' => $hub['id']])
        ->assertOk();

    $card = collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('estado', GrafoService::NO_CONSULTA)
        ->firstWhere('consulta.hub', false);

    $resumo = $card['consulta']['resumo'];

    // A frase da própria origem é o que o card mostra — não um texto paralelo do canvas.
    expect($resumo['linha'])->toBe('Constam 3 veículo(s) relacionados a este documento.')
        ->and($resumo['mensagem'])->toBe('Constam 3 veículo(s) relacionados a este documento.');

    // Item sem valor é placeholder de ordem na ficha completa; no resumo ele só ocuparia a linha
    // que o achado precisa.
    foreach ($resumo['itens'] as $item) {
        expect(trim($item['valor']))->not->toBe('');
    }

    // A relação vem cortada, e a contagem diz o tamanho REAL do achado.
    expect($resumo['listas'])->toHaveCount(1)
        ->and($resumo['listas'][0]['total'])->toBe(3)
        ->and($resumo['listas'][0]['linhas'])->toHaveCount(3)
        ->and($resumo['listas'][0]['linhas'][0])->toContain('NRR-3935');
});

it('põe a barra do caso DENTRO do quadro, como faixa translúcida acima da rede', function () {
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    $canvas = strpos($blade, 'id="inv-canvas"');
    $faixa = strpos($blade, '<header class="inv-casebar"');
    $busca = strpos($blade, 'class="inv-canvas-search"');

    expect($canvas)->not->toBeFalse()
        ->and($faixa)->toBeGreaterThan($canvas)
        ->and($faixa)->toBeLessThan($busca)
        ->and($blade)->toContain('backdrop-filter: blur(8px)')
        ->toContain('top: calc(var(--inv-casebar-h) + 12px); left: 14px;')
        ->not->toContain('#app:fullscreen .inv-casebar')
        // A pinça também ignora a faixa: senão arrastar o dedo no nome movia a rede.
        ->and($javascript)->toContain(".inv-lote, .inv-zoom, .inv-casebar'))")
        ->toContain('st.view.y = topo + (alturaUtil - caixa.h * zoom) / 2 - caixa.minY * zoom;');
});

it('carrega o CSS do quadro antes da marcação, senão o F5 pisca HTML sem estilo', function () {
    $blade = (string) file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    expect(strpos($blade, "\n<style>"))->toBeLessThan(strpos($blade, 'id="inv-page"'));
});

it('não reinicia o canvas quando o SPA chama o init de novo sobre o mesmo DOM do F5', function () {
    $javascript = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($javascript)
        ->toContain("var conteudo = document.querySelector('#app > *');")
        ->toContain('if (conteudo && conteudo === conteudoLigado && escopoAtual && !escopoAtual.signal.aborted) { return; }');
});
