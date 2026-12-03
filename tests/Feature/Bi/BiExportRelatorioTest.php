<?php

use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\User;
use App\Services\BiExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function semearBiExport(): array
{
    $user = User::factory()->trialAtivo()->create();
    $cli = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '00000000000191', 'razao_social' => 'Empresa Teste',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $imp = EfdImportacao::create([
        'user_id' => $user->id, 'cliente_id' => $cli, 'tipo_efd' => 'EFD ICMS/IPI',
        'filename' => 'x.txt', 'status' => 'concluido', 'iniciado_em' => now()->subMinutes(2),
    ]);
    $mk = fn (array $a) => EfdNota::create(array_merge([
        'user_id' => $user->id, 'cliente_id' => $cli, 'importacao_id' => $imp->id,
        'numero' => random_int(1, 99999), 'serie' => '1', 'modelo' => '55',
        'valor_desconto' => 0, 'cancelada' => false, 'origem_arquivo' => 'fiscal',
    ], $a));
    $mk(['chave_acesso' => str_pad('A', 44, '0'), 'tipo_operacao' => 'saida', 'data_emissao' => '2024-01-10', 'valor_total' => 1000]);
    $mk(['chave_acesso' => str_pad('B', 44, '0'), 'tipo_operacao' => 'saida', 'data_emissao' => '2024-02-10', 'valor_total' => 500]);
    $mk(['chave_acesso' => str_pad('C', 44, '0'), 'tipo_operacao' => 'entrada', 'data_emissao' => '2024-01-10', 'valor_total' => 300]);

    return [$user->id, $cli];
}

it('relatorioCompleto traz kpis, cobertura e as 4 secoes', function () {
    [$uid] = semearBiExport();
    $rel = app(BiExportService::class)->relatorioCompleto($uid, null, null, null);

    expect($rel)->toHaveKeys(['periodo', 'kpis', 'cobertura', 'secoes']);
    expect($rel['kpis'])->toHaveKeys(['faturamento', 'aquisicoes', 'tributos', 'saldo_liquido', 'total_notas', 'aliquota_media']);
    expect($rel['secoes'])->toHaveKeys(['faturamento', 'tributos', 'apuracao-notas', 'cfop']);
    foreach ($rel['secoes'] as $sec) {
        // seções enriquecidas (ex.: contrapartes) têm 'itens'; seções tabulares têm 'colunas'+'linhas'
        if (isset($sec['colunas'])) {
            expect($sec)->toHaveKeys(['titulo', 'colunas', 'linhas']);
        } else {
            expect($sec)->toHaveKey('titulo');
        }
    }
});

it('dossie-participantes lista TODOS os participantes com entradas e saídas por CNPJ', function () {
    $user = User::factory()->trialAtivo()->create();
    $cli = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '00000000000191', 'razao_social' => 'Empresa Teste',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $imp = EfdImportacao::create([
        'user_id' => $user->id, 'cliente_id' => $cli, 'tipo_efd' => 'EFD ICMS/IPI',
        'filename' => 'x.txt', 'status' => 'concluido', 'iniciado_em' => now()->subMinutes(2),
    ]);
    $mkPart = fn (string $doc, string $razao) => DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $cli, 'documento' => $doc, 'razao_social' => $razao,
        'origem_tipo' => 'MANUAL', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $p1 = $mkPart('11222333000181', 'FORN ALFA');
    $p2 = $mkPart('44555666000114', 'FORN BETA');

    $mk = fn (array $a) => EfdNota::create(array_merge([
        'user_id' => $user->id, 'cliente_id' => $cli, 'importacao_id' => $imp->id,
        'numero' => random_int(1, 99999), 'serie' => '1', 'modelo' => '55',
        'valor_desconto' => 0, 'cancelada' => false, 'origem_arquivo' => 'fiscal',
    ], $a));
    // p1: 2 entradas (300+200) + 1 saída (1000); p2: 1 saída (500)
    $mk(['participante_id' => $p1, 'chave_acesso' => str_pad('1', 44, '0'), 'tipo_operacao' => 'entrada', 'data_emissao' => '2024-01-05', 'valor_total' => 300]);
    $mk(['participante_id' => $p1, 'chave_acesso' => str_pad('2', 44, '0'), 'tipo_operacao' => 'entrada', 'data_emissao' => '2024-02-05', 'valor_total' => 200]);
    $mk(['participante_id' => $p1, 'chave_acesso' => str_pad('3', 44, '0'), 'tipo_operacao' => 'saida', 'data_emissao' => '2024-01-06', 'valor_total' => 1000]);
    $mk(['participante_id' => $p2, 'chave_acesso' => str_pad('4', 44, '0'), 'tipo_operacao' => 'saida', 'data_emissao' => '2024-03-01', 'valor_total' => 500]);

    // Sem param de "top": a seção sai sempre e completa.
    $rel = app(BiExportService::class)->relatorioCompleto($user->id, null, null, null);

    expect($rel['ordem_secoes'])->toContain('dossie-participantes');
    $sec = $rel['secoes']['dossie-participantes'];
    expect($sec['colunas'])->toContain('Entradas qtd', 'Entradas valor', 'Saídas qtd', 'Saídas valor')
        ->and($sec['linhas'])->toHaveCount(2);

    // Ordem das colunas: identidade + movimentação, e situação/score/classificação por último.
    expect(array_slice($sec['colunas'], -3))->toBe(['Situação cadastral', 'Score', 'Classificação']);

    $porCnpj = collect($sec['linhas'])->keyBy(fn ($l) => $l[1]);
    $alfa = $porCnpj['11222333000181'];
    expect($alfa[5])->toBe(2)             // entradas qtd
        ->and($alfa[6])->toBe('500,00')      // entradas valor
        ->and($alfa[7])->toBe(1)             // saídas qtd
        ->and($alfa[8])->toBe('1.000,00')    // saídas valor
        ->and($porCnpj['44555666000114'][7])->toBe(1); // beta: 1 saída
});

it('barChartItens calcula pct relativo ao maximo da serie', function () {
    $svc = app(BiExportService::class);
    $linhas = [['jan/24', '1.000,00'], ['fev/24', '500,00']];
    $itens = $svc->barChartItens($linhas, 0, 1, '#2563eb');

    expect($itens[0]['pct'])->toBe(100); // 1000 = máximo
    expect($itens[1]['pct'])->toBe(50);  // 500/1000
    expect($itens[0]['label'])->toBe('jan/24');
    expect($itens[0]['valor'])->toBe('1.000,00');
    expect($itens[0]['hex'])->toBe('#2563eb');
});

it('barChartItens com serie toda zero retorna pct 0 (sem divisao por zero)', function () {
    $itens = app(BiExportService::class)->barChartItens([['jan/24', '0,00']], 0, 1, '#2563eb');
    expect($itens[0]['pct'])->toBe(0);
});

it('relatorioCompleto respeita o filtro de periodo', function () {
    [$uid] = semearBiExport();
    $rel = app(BiExportService::class)->relatorioCompleto($uid, '2024-01-01', '2024-01-31', null);
    // faturamento mensal só de jan: 1 linha
    expect(count($rel['secoes']['faturamento']['linhas']))->toBe(1);
});

use App\Support\Reports\XlsxReport;

it('GET /app/bi/exportar-xlsx baixa um xlsx', function () {
    if (! XlsxReport::disponivel()) {
        $this->markTestSkipped('openspout indisponível neste ambiente');
    }
    [$uid] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-xlsx');

    $resp->assertOk();
    expect($resp->headers->get('content-type'))
        ->toContain('spreadsheetml.sheet');
});

it('GET /app/bi/exportar-pdf baixa um pdf', function () {
    [$uid] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-pdf');

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
    expect(substr($resp->getContent(), 0, 4))->toBe('%PDF');
});

it('GET /app/bi/exportar-csv-zip baixa um zip', function () {
    [$uid] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-csv-zip');

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('zip');
    $resp->assertDownload('bi-fiscal-'.now()->format('Ymd').'.csv.zip');
});

it('exportar-pdf aceita o param meses (datas computadas server-side)', function () {
    [$uid] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-pdf?meses=3');

    $resp->assertOk();
    expect(substr($resp->getContent(), 0, 4))->toBe('%PDF');
});

it('seta cookie bi_download com o token quando download_token é informado (spinner)', function () {
    [$uid] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-pdf?download_token=abc123');

    $resp->assertOk();
    // O valor vai criptografado (EncryptCookies); o frontend detecta por PRESENÇA do
    // cookie, não pelo valor. Aqui basta garantir que o cookie é emitido e legível por JS.
    $cookie = collect($resp->headers->getCookies())->first(fn ($c) => $c->getName() === 'bi_download');
    expect($cookie)->not->toBeNull();
    expect($cookie->isHttpOnly())->toBeFalse(); // JS precisa ler (presença) pra esconder o spinner
    expect($cookie->getValue())->not->toBe(''); // tem algum valor (token criptografado)
});

it('NÃO seta cookie bi_download sem download_token', function () {
    [$uid] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-xlsx');

    $resp->assertOk();
    expect(collect($resp->headers->getCookies())->first(fn ($c) => $c->getName() === 'bi_download'))->toBeNull();
});

it('GET /app/bi/exportar-pdf?cliente_id baixa pdf em modo cliente', function () {
    [$uid, $cli] = semearBiExport();

    $resp = $this->actingAs(User::find($uid))->get('/app/bi/exportar-pdf?cliente_id='.$cli);

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
    expect(substr($resp->getContent(), 0, 4))->toBe('%PDF');
});

it('payload do relatório expõe cobertura_consulta e a_recolher para os avisos', function () {
    [$uid] = semearBiExport();
    $rel = app(\App\Services\BiExportService::class)->relatorioCompleto($uid, null, null, null);

    expect($rel['cobertura_consulta'])->toHaveKeys(['total', 'sem_consulta', 'sem_uf'])
        ->and($rel)->toHaveKey('a_recolher_brl');
});

it('o PDF do BI não abaixa o memory_limit do processo', function () {
    // Pest em paralelo (01/12/2026): o BI deixava o processo em 512 MB e um teste seguinte
    // estourava, derrubando a suíte inteira. Só confere o limite, não o PDF.
    [$uid] = semearBiExport();
    $antes = ini_get('memory_limit');
    ini_set('memory_limit', '4G');

    try {
        $this->actingAs(User::find($uid))->get('/app/bi/exportar-pdf');

        expect(ini_get('memory_limit'))->toBe('4G');
    } finally {
        ini_set('memory_limit', $antes);
    }
});

it('o PDF do BI arma o limite de tempo da requisição', function () {
    [$uid] = semearBiExport();

    $this->actingAs(User::find($uid))->get('/app/bi/exportar-pdf');

    expect(ini_get('max_execution_time'))->toBe('120');
});

it('o limite de tempo de um teste não passa para o seguinte', function () {
    // Pest em paralelo (02/12/2026): o `set_time_limit(120)` do BI continuava valendo e matava o
    // processo em outro teste. Quem zera é o `tearDown` de `Tests\TestCase`.
    expect(ini_get('max_execution_time'))->toBe('0');
})->depends('it o PDF do BI arma o limite de tempo da requisição');
