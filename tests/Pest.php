<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

// Exercitam as funcionalidades fiscais preservadas para exportação e atendimento.
pest()->beforeEach(fn () => config()->set('plataforma.fiscal_oculto', false))->in(
    'Feature/Bi', 'Feature/Catalogo', 'Feature/Clearance', 'Feature/Efd',
    'Feature/BiCatalogo*', 'Feature/Catalogo*Test.php', 'Feature/Clearance*Test.php',
    'Feature/DashboardNotas*', 'Feature/Efd*Test.php', 'Feature/Importacao*Test.php',
    'Feature/Nota*Test.php', 'Feature/ResumoFiscal*', 'Feature/XmlImportar*',
    'Feature/Calculos/SimuladorRegimesTributariosTest.php', 'Feature/ScoreFiscalViewTest.php',
    'Feature/RiskScoreExportTest.php', 'Feature/DefinirClienteXmlTest.php', 'Feature/ExcluirImportacaoXmlTest.php',
    'Feature/Arquivos/ArquivosImportadosTest.php', 'Feature/Entitlements/EntitlementsResiduais*',
    'Feature/Entitlements/GatingRotasMvpTest.php', 'Feature/Consultas/ComprovanteRotasTest.php',
    'Feature/ExportarBotaoUnicoTest.php', 'Feature/FiltrosAutomaticosTest.php', 'Feature/Historicos*ViewTest.php',
    'Feature/Identidade/PapelNasPortasTest.php', 'Feature/Identidade/PortasDeEntradaTest.php',
    'Feature/SchemaDriftSmokeTest.php', 'Feature/StatusCarregandoPadraoTest.php',
    'Feature/ValidacaoBuscarNfeTest.php', 'Feature/ValidacaoContabilF6Test.php',
);

// `consultas.fontes_pausadas` é toggle OPERACIONAL (o .env de prod, lido também pelo container de
// teste, pode ter fontes pausadas na origem). Nenhum teste deve herdar isso: baseline = nada
// pausado. O teste específico do gate de pausa sobrescreve dentro do corpo (roda após o beforeEach).
pest()->beforeEach(fn () => config()->set('consultas.fontes_pausadas', []))
    ->in('Feature', 'Unit/Advocacia', 'Unit/Consultas');

// `advocacia.fontes_exigem_deposito` é gate COMERCIAL (1º depósito): o usuário de factory nunca
// depositou e toda suíte de cartório/protesto cairia nele. Baseline = gate desligado; quem testa o
// gate (`ExigeDepositoTest`, `AcordoComercialTest`) liga a lista no próprio corpo.
pest()->beforeEach(fn () => config()->set('advocacia.fontes_exigem_deposito', []))
    ->in('Feature', 'Unit/Advocacia', 'Unit/Consultas');

// `registradores_certidao_direta` está liberada na config VERSIONADA (conferência própria do inteiro
// teor, ativa desde 2026-10-10). Herdada, todo `verificar()` de pedido `registradores_certidao` iria ao
// robô — e o app-test monta o `.env` de produção (`RPA_TOKEN`, `RPA_ONR_BASE_URL`) na rede do
// `rpa-onr`: o teste chamaria o nó de PRODUÇÃO. Baseline = conferência pela vendida; quem testa a
// direta chama `liberarDiretaRi()` no próprio corpo (roda após o beforeEach).
pest()->beforeEach(fn () => config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff(
    (array) config('advocacia.fontes_publicas_liberadas', []),
    ['registradores_certidao_direta'],
))))->in('Feature', 'Unit/Advocacia', 'Unit/Consultas');

// `rpa.onr.base_url` nasce vazio na config (rotas `/onr/*` no nó principal), mas o `.env` de produção
// montado no app-test traz `RPA_ONR_BASE_URL=http://rpa-onr:3000`. Herdado, todo teste que falseia só
// `rpa:3000/*` mandava as chamadas do ONR ao nó de PRODUÇÃO. ⚠️ Corrigido em 20/10/2026: o "toma 401"
// que se supunha era falso — o app-test tinha o RPA_TOKEN real, e um A/B sem esta linha pagou R$ 177,04
// no ONR. Hoje o app-test nem alcança os robôs (extra_hosts) nem tem credencial paga (docker-compose).
// Baseline = nó principal; quem testa o nó próprio liga `rpa.onr.base_url` no próprio corpo.
pest()->beforeEach(fn () => config()->set('rpa.onr.base_url', ''))
    ->in('Feature', 'Unit/Advocacia', 'Unit/Consultas');

// A autorização de ato pago (`AutorizacaoAtoPago`) é provada nos testes DELA e no robô; nos fluxos,
// os testes montam pedido sem lote real e não devem tropeçar nela. Liberar aqui não gasta nada: o
// app-test não alcança robô nem tem credencial. Quem testa a regra usa a classe real
// (`app()->forgetInstance(...)` no próprio arquivo).
pest()->beforeEach(fn () => app()->instance(\App\Services\Rpa\AutorizacaoAtoPago::class, new class extends \App\Services\Rpa\AutorizacaoAtoPago
{
    public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
    {
        return true;
    }
}))->in('Feature', 'Unit/Advocacia', 'Unit/Consultas');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Admin');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Advocacia');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/BI');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Efd');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Consultas');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Correcao');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Entitlements');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Subscription');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Support');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Captcha');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Participantes');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Clientes');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Monitoramento');

pest()->extend(Tests\TestCase::class)
    ->in('Unit/Rpa');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Ativa um tier no dono usado por testes de recursos exclusivos de assinatura.
 *
 * O seeder roda sob demanda porque várias suítes de API historicamente não precisavam de plano;
 * manter o preparo aqui evita cada arquivo inventar um jeito diferente de montar a assinatura.
 */
/**
 * Libera o acesso à API da conta cujo dono é `$user` — o gate manual de `App\Support\AcessoApi`.
 *
 * 🔴 Existe porque a liberação nasce FECHADA em toda conta, inclusive nas de teste: o teste que
 * exercita a API tem de dizer explicitamente que aquela conta foi liberada, senão ele passaria a
 * provar o 403 do gate achando que prova o endpoint.
 */
function liberarApiTeste(\App\Models\User $user): \App\Models\User
{
    $conta = $user->ownedAccount()->first()
        ?? app(\App\Services\Accounts\AccountService::class)->ensureForOwner($user)->account;

    $conta->forceFill(['api_liberada_em' => now(), 'api_liberada_por' => $user->id])->save();
    $user->unsetRelation('ownedAccount');

    return $user;
}

// Default 'profissional' (Pro) desde a escada 2026-10: é o primeiro tier com `api_tokens` —
// `tests/Feature/Api/*` chama este helper sem `$codigo` pedindo "conta paga com acesso à API", e
// 'essencial' parou de servir isso quando Essencial perdeu `api_tokens` (ver AcessoApi). Chamador
// que precisa de um tier específico já passa `$codigo` explícito (ex.: 'escritorio', 'enterprise').
function assinarPlanoTeste(\App\Models\User $user, string $codigo = 'profissional'): \App\Models\User
{
    if (! \App\Models\SubscriptionPlan::where('codigo', $codigo)->exists()) {
        (new \Database\Seeders\SubscriptionPlanSeeder)->run();
    }

    \App\Models\AccountSubscription::updateOrCreate(
        ['user_id' => $user->id],
        [
            'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', $codigo)->firstOrFail()->id,
            'status' => \App\Models\AccountSubscription::STATUS_ATIVA,
            'ciclo' => 'mensal',
        ],
    );

    $user->unsetRelation('subscription');

    return $user;
}

/**
 * Usuário com assinatura ATIVA no tier informado (pelo `codigo`, nunca pelo nome exibido).
 *
 * Roda o seeder de planos — é `updateOrCreate`, então chamar várias vezes no mesmo teste é barato
 * e garante que a escada exista mesmo em arquivo que não semeia por conta própria.
 */
/**
 * Gratuito POR VERIFICAÇÃO, como era até 2026-10-08. Os testes do motor de cobrança por varredura
 * (que segue valendo nos planos pagos acima da cota) usam o Gratuito como comprador mais simples;
 * desde a mensalidade de R$ 4,90 ele deixou de ser por verificação. Grava a linha `free` sem
 * `preco_mensal_processo` — chamar DEPOIS de qualquer seeder (`usuarioNoPlano` re-semeia). A
 * mensalidade tem testes próprios em `tests/Feature/Monitoramento/MensalidadeProcessoGratuitoTest.php`.
 */
/**
 * Põe o monitoramento no caminho por VERIFICAÇÃO, desligando a mensalidade por processo.
 *
 * O nome é de 2026-10-08, quando só o Gratuito cobrava por mês. Desde 2026-10-31 TODA a escada tem
 * `preco_mensal_processo` (R$ 1,10 · 1,05 · 0,95 · 0,80 · 0,65) e o helper desliga em todos — senão
 * os 18 arquivos que o chamam para exercitar `porVarreduraDe()`/`cobrarProcesso()` cairiam no
 * caminho da mensalidade, onde o processo dentro da cota do plano sai R$ 0 e nenhuma asserção de
 * preço unitário se sustenta.
 *
 * ⚠️ Chamar DEPOIS de qualquer coisa que rode o seeder de novo (`usuarioNoPlano`, `assinarTier`):
 * o seeder restaura a mensalidade.
 */
function gratuitoPorVerificacao(): void
{
    foreach (\Database\Seeders\SubscriptionPlanSeeder::definitions() as $def) {
        if (! array_key_exists('preco_mensal_processo', (array) ($def['capabilities'] ?? []))) {
            continue;
        }

        unset($def['capabilities']['preco_mensal_processo']);
        \App\Models\SubscriptionPlan::updateOrCreate(['codigo' => $def['codigo']], $def);
    }
}

/**
 * Liga a ponte do Telegram e os comandos Skynet (investigação por CPF, nome, placa, telefone e
 * e-mail). Desde 05/12/2026 o phpunit trava esses interruptores no padrão do código (desligado):
 * teste que mede produto com essas fontes prontas liga aqui, em vez de herdar o `.env` de produção.
 */
function ligarSkynetTeste(): void
{
    config()->set('telegram.ponte.ativa', true);
    foreach (['cpf', 'nome', 'placa', 'telefone', 'email'] as $comando) {
        config()->set("telegram.skynet.comandos.{$comando}", true);
    }
}

/**
 * Liga a camada de robôs (`rpa.ativo`) para o teste que precisa de fonte própria pronta. Não
 * alcança robô nenhum: o `TestCase` força token falso e o `app-test` não tem rota até o `rpa-*`.
 */
function ligarRpaTeste(): void
{
    config()->set('rpa.ativo', true);
}

/**
 * Liga as revendas pagas com token FALSO (Sollos: crédito, renda, protestos; InfoSimples). O
 * `app-test` não tem credencial paga nem saída para elas; o teste que mede catálogo ou roteiro
 * com essas fontes prontas, como em produção, liga aqui e dubla o HTTP quando chamar.
 */
function ligarRevendasTeste(): void
{
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'token-falso-da-suite');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-falso-da-suite');
}

function usuarioNoPlano(string $codigo): \App\Models\User
{
    (new \Database\Seeders\SubscriptionPlanSeeder)->run();

    $user = \App\Models\User::factory()->create();

    \App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    return $user;
}

/**
 * Tira a cota DIÁRIA do plano da conta: ele passa a contar a cota do mês, como um acordo de cota
 * mensal. A busca nacional só gasta cota mensal desde 09/12/2026 (`FranquiaCota::buscaUsaCota`), e
 * os testes do caminho da cota precisam de um plano assim.
 */
function cotaMensalNoPlano(\App\Models\User $user): \App\Models\User
{
    $plano = $user->accountOwner()->subscription->plan;
    $caps = $plano->capabilities;
    unset($caps['consultas_inclusas_dia'], $caps['cartorio_inclusos_dia'], $caps['excedente_cota']);
    $plano->update(['capabilities' => $caps]);

    return $user->refresh();
}

/**
 * Conta com dono + colaborador operador, para os testes de trilha e de cota.
 *
 * Vive aqui, e não no arquivo de teste, porque no Pest todo helper é FUNÇÃO GLOBAL: dois
 * arquivos declarando o mesmo nome quebram a suíte, e um arquivo dependendo do helper
 * declarado no outro quebra ao rodar sozinho.
 *
 * @return array{0: \App\Models\User, 1: \App\Models\User, 2: \App\Models\AccountMember} dono, colaborador, membership do colaborador
 */
function contaComColaborador(array $permissoes = ['painel' => true, 'consultas' => true], string $plano = 'profissional'): array
{
    $owner = \App\Models\User::factory()->create(['empresa' => 'Conta Trilha', 'credits' => 500]);
    $membershipDono = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($owner);

    \App\Models\AccountSubscription::create([
        'user_id' => $owner->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', $plano)->firstOrFail()->id,
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $colaborador = \App\Models\User::factory()->create();
    $membro = \App\Models\AccountMember::create([
        'account_id' => $membershipDono->account_id,
        'user_id' => $colaborador->id,
        'papel' => \App\Models\AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_merge(array_fill_keys(\App\Models\AccountMember::MODULOS, false), $permissoes),
        'entrou_em' => now(),
    ]);

    return [$owner, $colaborador, $membro];
}

/**
 * Cliente dono para participantes de teste.
 *
 * `participantes.cliente_id` é NOT NULL desde F1 (participante existe no CONTEXTO de um cliente —
 * docs/plataforma/identidade/README.md §F1). A maioria dos testes não é SOBRE o vínculo: precisa só de um dono
 * válido — e é isso que este helper devolve, não necessariamente a empresa própria. Ele REUSA um
 * cliente que o teste já tenha criado (preferindo a empresa própria quando ela existe) e só cria a
 * empresa própria quando o usuário não tem cliente nenhum, para não inflar a carteira e quebrar as
 * contagens que o próprio teste afirma.
 *
 * Quem TESTA o vínculo (quem herda o dono, quem recusa sem dono) passa o `cliente_id` explícito —
 * nunca este helper, senão o teste deixaria de enxergar a porta que ele existe para vigiar.
 */
function donoTeste(int $userId): int
{
    // Reusa um cliente que o teste já tenha criado: o helper existe para dar um dono válido, não
    // para inflar a carteira e quebrar as contagens que o próprio teste afirma. Só quando o usuário
    // não tem nenhum cliente é que a empresa própria nasce aqui.
    $existente = \App\Models\Cliente::where('user_id', $userId)
        ->orderByDesc('is_empresa_propria')
        ->orderBy('id')
        ->value('id');

    if ($existente) {
        return (int) $existente;
    }

    return \App\Models\Cliente::create([
        'user_id' => $userId,
        'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191',
        'razao_social' => 'Empresa do teste',
        'is_empresa_propria' => true,
    ])->id;
}

/**
 * Massa canônica de "fechamento mensal" (1 empresa, competência 2024-01) usada
 * pelos testes de cruzamento/a-recolher. Espelha o cenário F2:
 *  - ICMS: débito 100 / crédito 20 no C190 (itens fiscais são lixo, não devem ser lidos)
 *  - PIS/COFINS: débito-saída 30/90 nos itens 'contribuicoes'
 *  - Apuração: ICMS deb 100/cred 20/recolher 80 (+ obrigações E116 reais);
 *    PIS cum 30/recolher 28; COFINS cum 90/recolher 88 (recolher já líquido de retenção)
 *  - F600: retenções pis 2 + cofins 2 (= as deduzidas na apuração)
 *
 * @return array{0:int,1:int} [userId, clienteId]
 */
function montarMassaFechamento(): array
{
    $user = \App\Models\User::factory()->create();
    $clienteId = \Illuminate\Support\Facades\DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMPRESA TESTE',
        'documento' => '00000000000100', 'is_empresa_propria' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $impFiscal = \App\Models\EfdImportacao::create([
        'user_id' => $user->id, 'cliente_id' => $clienteId,
        'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'icms.txt', 'status' => 'concluido', 'iniciado_em' => now(),
    ]);
    $impContrib = \App\Models\EfdImportacao::create([
        'user_id' => $user->id, 'cliente_id' => $clienteId,
        'tipo_efd' => 'EFD PIS/COFINS', 'filename' => 'pc.txt', 'status' => 'concluido', 'iniciado_em' => now(),
    ]);

    $mk = fn (array $a) => \App\Models\EfdNota::create(array_merge([
        'user_id' => $user->id, 'cliente_id' => $clienteId,
        'numero' => random_int(1, 99999), 'serie' => '1', 'data_emissao' => '2024-01-15',
        'valor_total' => 1000, 'valor_desconto' => 0, 'cancelada' => false,
    ], $a));

    $fSaida = $mk(['importacao_id' => $impFiscal->id, 'chave_acesso' => str_pad('A', 44, '0', STR_PAD_LEFT), 'modelo' => '55', 'tipo_operacao' => 'saida', 'origem_arquivo' => 'fiscal']);
    $fEntrada = $mk(['importacao_id' => $impFiscal->id, 'chave_acesso' => str_pad('C', 44, '0', STR_PAD_LEFT), 'modelo' => '55', 'tipo_operacao' => 'entrada', 'origem_arquivo' => 'fiscal']);
    $cSaida = $mk(['importacao_id' => $impContrib->id, 'chave_acesso' => str_pad('A', 44, '0', STR_PAD_LEFT), 'modelo' => '55', 'tipo_operacao' => 'saida', 'origem_arquivo' => 'contribuicoes']);

    $cons = fn (\App\Models\EfdNota $n, float $icms, int $cfop) => \Illuminate\Support\Facades\DB::table('efd_notas_consolidados')->insert([
        'efd_nota_id' => $n->id, 'user_id' => $user->id, 'cfop' => $cfop, 'cst_icms' => '00', 'aliquota_icms' => 18,
        'valor_operacao' => 1000, 'valor_bc_icms' => 1000, 'valor_icms' => $icms, 'valor_bc_icms_st' => 0,
        'valor_icms_st' => 0, 'valor_reducao_bc' => 0, 'valor_ipi' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $cons($fSaida, 100, 5102);   // débito declarado = 100
    $cons($fEntrada, 20, 1102);  // crédito declarado = 20

    $item = fn (\App\Models\EfdNota $n, array $v) => \Illuminate\Support\Facades\DB::table('efd_notas_itens')->insert(array_merge([
        'efd_nota_id' => $n->id, 'user_id' => $user->id, 'numero_item' => 1, 'codigo_item' => 'X',
        'quantidade' => 1, 'valor_total' => 1000, 'cfop' => 5102, 'valor_icms' => 0, 'valor_pis' => 0,
        'valor_cofins' => 0, 'created_at' => now(), 'updated_at' => now(),
    ], $v));
    $item($fSaida, ['valor_icms' => 0.01, 'valor_pis' => 999, 'valor_cofins' => 999]); // lixo: não pode ser lido
    $item($cSaida, ['valor_pis' => 30, 'valor_cofins' => 90]);                          // débito-saída real

    \Illuminate\Support\Facades\DB::table('efd_apuracoes_icms')->insert([
        'importacao_id' => $impFiscal->id, 'user_id' => $user->id, 'cliente_id' => $clienteId,
        'periodo_inicio' => '2024-01-01', 'periodo_fim' => '2024-01-31',
        'icms_tot_debitos' => 100, 'icms_tot_creditos' => 20, 'icms_a_recolher' => 80, 'st_icms_recolher' => 0,
        // E116 real: guia 310 (ICMS apuração) com vencimento DDMMYYYY
        'icms_obrigacoes' => json_encode(['items' => [[
            'ICMS_COD_RECEITA' => '310', 'ICMS_VALOR_OBRIGACAO' => 80, 'ICMS_DATA_VENCIMENTO' => '16022024',
        ]]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    \Illuminate\Support\Facades\DB::table('efd_apuracoes_contribuicoes')->insert([
        'importacao_id' => $impContrib->id, 'user_id' => $user->id, 'cliente_id' => $clienteId,
        'pis_nao_cumulativo' => 0, 'pis_cumulativo' => 30, 'pis_total_recolher' => 28,
        'pis_retencao_cum' => 2, 'cofins_retencao_cum' => 2,
        'cofins_nao_cumulativo' => 0, 'cofins_cumulativo' => 90, 'cofins_total_recolher' => 88,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    \Illuminate\Support\Facades\DB::table('efd_retencoes_fonte')->insert([
        'importacao_id' => $impContrib->id, 'user_id' => $user->id, 'cliente_id' => $clienteId,
        'natureza' => '01', 'natureza_receita' => '01', 'data_retencao' => '2024-01-15',
        'base_calculo' => 100, 'cod_receita' => '5952',
        'valor_total' => 4, 'valor_pis' => 2, 'valor_cofins' => 2, 'cnpj' => '00000000000191',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$user->id, $clienteId];
}

/** A resposta do ONR, no shape medido em produção. */
function respostaOnr(array $sobrescrever = []): array
{
    return array_merge([
        'found' => true,
        'hasDocument' => true,
        'formattedKey' => 'GP4MD-3MDPV-HEDY6-L6XHN',
        // 🔴 Shape REAL, medido: o assinante rico fica no TOPO, e o de dentro de `document` tem só
        // o certificado. Ler o de dentro devolvia emissão nula e contava zero erro de assinatura
        // por ausência do campo — confirmando documento por engano.
        'signers' => [[
            'signingTime' => '2026-08-13T13:21:11+00:00',
            'validationResults' => ['passedChecks' => [['message' => 'Sucesso']], 'errors' => [], 'warnings' => []],
        ]],
        'document' => [
            'signers' => [['certificate' => ['thumbprint' => 'abc'], 'date' => '2026-08-13T13:21:12+00:00']],
            'metadata' => [
                'validade' => ['2026-09-12'],
                'cartorio' => ['OFÍCIO DE REGISTRO DE IMÓVEIS DE TAQUARITINGA - SP'],
                'cns' => ['120055'],
            ],
        ],
    ], $sobrescrever);
}

/** Pedido pronto para a etapa 2, com o card do lote já em "Em emissão". */
function pedidoConferivel(): \App\Models\CertidaoPedido
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_certidao' => ['status_consulta' => 'EM_EMISSAO']],
    ]);

    return \App\Models\CertidaoPedido::create([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => \App\Models\CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'alvo_contexto' => ['matricula' => '21916', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP'],
        'tentativas' => 1,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subHours(5),
        'proxima_verificacao_em' => now()->subMinute(),
    ]);
}

/** Etapa 2 entregando o PDF, com a conferência do ONR respondendo `$onr`. */
function entregarComOnr(\App\Models\CertidaoPedido $pedido, ?array $onr, int $statusOnr = 200): array
{
    \Illuminate\Support\Facades\Http::fake([
        'api.infosimples.com/*' => \Illuminate\Support\Facades\Http::response([
            'code' => 200,
            'code_message' => 'A requisição foi processada com sucesso.',
            'header' => ['billable' => true, 'price' => '0.2', 'requested_at' => now()->toIso8601String()],
            'errors' => null,
            'data' => [['site_receipt' => 'https://exemplo.test/certidao.pdf']],
        ], 200),
        'exemplo.test/*' => \Illuminate\Support\Facades\Http::response(pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'), 200, [
            'Content-Type' => 'application/pdf',
        ]),
        'assinador-web.onr.org.br/*' => \Illuminate\Support\Facades\Http::response($onr ?? '', $statusOnr),
    ]);

    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id)->first()->resultado_dados;

    return (array) $dados['registradores_certidao'];
}

/**
 * PDF mínimo com o link do validador do ONR dentro de um stream `FlateDecode` — é assim que o
 * código chega no documento real (o corpo da certidão é imagem; só o link é texto, comprimido).
 */
function pdfComValidador(string $codigo): string
{
    $conteudo = gzcompress(
        'BT (Valide este documento clicando no link a seguir: '
        ."https://assinador-web.onr.org.br/docs/{$codigo}) Tj ET"
    );

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($conteudo)." /Filter /FlateDecode >>\nstream\n"
        .$conteudo."\nendstream\nendobj\n%%EOF";
}

/**
 * PDF mínimo com um stream `FlateDecode` de texto — o formato em que o CJF entrega a certidão.
 * Irmão do `pdfComValidador`: lá o alvo é o link do ONR, aqui é o corpo da certidão da Justiça
 * Federal, lido por `App\Services\Consultas\Inbox\CertidaoPdf`.
 */
function pdfComTexto(string $texto): string
{
    $conteudo = 'BT /F1 12 Tf 72 720 Td ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $texto).') Tj ET';
    $stream = gzcompress($conteudo);

    return "%PDF-1.7\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n"
        .$stream."\nendstream\nendobj\ntrailer\n%%EOF";
}

/**
 * Trecho FIEL de uma negativa do CJF — inclusive SEM acento, que é como o extrator devolve (o CJF
 * escreve caractere a caractere com fonte embutida, então `CÍVEIS` sai `CVEIS`). Fixture pobre em
 * acento é o formato real, não simplificação.
 */
function textoCertidaoCjf(string $titular = 'SERGIO WILLIAM NASCIMENTO PINTO', string $codigo = 'EIFG.KDLN.Q83K.6K91.ZSX9', string $classe = 'CVEIS'): string
{
    return ', na forma da lei, que, consultando os sistemas processuais abaixo indicados, CERTIFICAMOS'
        .', at a presente data e hora, PROCESSOS de classes '.$classe.' em tramitaoNO CONSTAMcontra:'
        .$titular.'.OUa) A autenticidade desta certido poder ser verificada no site do CONSELHO DA '
        .'JUSTIA FEDERAL, endereo https://certidao-unificada.cjf.jus.br/#/validacao-certidao/'.$codigo;
}

function montarLoteParticipante(): array
{
    $user = \App\Models\User::factory()->create();
    $clienteId = \Illuminate\Support\Facades\DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = \Illuminate\Support\Facades\DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = \Illuminate\Support\Facades\DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-test',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$loteId, $participanteId, $user->id];
}

function criarNotaEfd(\App\Models\User $u, \App\Models\Participante $p, string $tipo, ?string $data, float $valor, bool $cancelada = false): \App\Models\EfdNota
{
    $cliente = \App\Models\Cliente::firstOrCreate(['user_id' => $u->id, 'documento' => '00000000000191'], ['razao_social' => 'Empresa Teste']);
    $imp = \App\Models\EfdImportacao::firstOrCreate(['user_id' => $u->id, 'tipo_efd' => 'EFD ICMS/IPI'], []);

    return \App\Models\EfdNota::create([
        'user_id' => $u->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'participante_id' => $p->id, 'modelo' => '55', 'numero' => (string) random_int(1, 9999999),
        'origem_arquivo' => 'fiscal',
        'tipo_operacao' => $tipo, 'valor_total' => $valor, 'data_emissao' => $data, 'cancelada' => $cancelada,
    ]);
}

function criarItemEfd(\App\Models\EfdNota $n, array $attrs): \App\Models\EfdNotaItem
{
    return \App\Models\EfdNotaItem::create(array_merge([
        'efd_nota_id' => $n->id, 'user_id' => $n->user_id, 'numero_item' => 1, 'codigo_item' => 'COD'.random_int(1, 9999),
    ], $attrs));
}

/**
 * Cria a consolidação C190 (efd_notas_consolidados) — fonte canônica de ICMS/IPI/CFOP/CST.
 * Os MovimentacaoService (participante/cliente) leem CFOP/CST/ICMS daqui, não do item-level.
 */
function criarConsolidadoEfd(\App\Models\EfdNota $n, array $attrs): void
{
    \Illuminate\Support\Facades\DB::table('efd_notas_consolidados')->insert(array_merge([
        'efd_nota_id' => $n->id, 'user_id' => $n->user_id,
        'cst_icms' => '00', 'cfop' => '5102', 'aliquota_icms' => 0,
        'valor_operacao' => 0, 'valor_bc_icms' => 0, 'valor_icms' => 0, 'valor_ipi' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ], $attrs));
}

/**
 * O download de documento de cartório pela API devolve uma CÓPIA sem a identificação do requerente
 * ({@see \App\Services\Consultas\Cartorio\DocumentoSemRequerente}), gerada por um script Python
 * que usa PyMuPDF. A imagem de produção tem a biblioteca; a imagem `oficialdata:dev-amd64` do
 * runner de teste, não — e sem ela a entrega falha FECHADA (422), que é o comportamento correto:
 * entregar o PDF da origem vazaria justamente o "SOLICITADO POR:" que a cópia existe para ocultar.
 *
 * Por isso a asserção do download é condicionada à biblioteca, em vez de ser reescrita para 422:
 * o que se quer provar é a entrega, não a ausência dela.
 *
 * Fica aqui, e não num dos dois arquivos que a usam: em paralelo cada processo só carrega os
 * arquivos dele, e o outro caía em "undefined function" (03/12/2026).
 */
function runnerTemPyMuPdf(): bool
{
    exec('python3 -c "import fitz" 2>&1', $saida, $status);

    return $status === 0;
}
