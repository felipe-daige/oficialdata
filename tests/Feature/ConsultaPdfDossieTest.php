<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\ConsultaReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function dossiePlano(): MonitoramentoPlano
{
    return MonitoramentoPlano::porCodigo('due_diligence')
        ?? MonitoramentoPlano::porCodigo('gratuito')
        ?? MonitoramentoPlano::firstOrFail();
}

// Lote com 1 participante COM acervo EFD (movimentação + itens + C190) → fiscal_resumo cheio.
function dossieLoteComAcervo(User $user): array
{
    $cliente = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMPRESA PROPRIA', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $part = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'documento' => '11111111000111',
        'razao_social' => 'FORNECEDOR ACERVO', 'uf' => 'SP', 'crt' => '3',
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);

    $nota = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'participante_id' => $part->id,
        'importacao_id' => $imp->id, 'numero' => '555', 'serie' => '1', 'modelo' => '55',
        'origem_arquivo' => 'fiscal', 'tipo_operacao' => 'entrada', 'valor_total' => 1000,
        'valor_desconto' => 0, 'cancelada' => false, 'data_emissao' => '2024-05-01',
    ]);
    DB::table('efd_notas_itens')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id, 'numero_item' => 1,
        'codigo_item' => 'AGUA', 'descricao' => 'AGUA MINERAL', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => 1000, 'valor_total' => 1000,
        'cfop' => 1102, 'cst_icms' => '00', 'aliquota_icms' => 18, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('efd_notas_consolidados')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id, 'cfop' => 1102, 'cst_icms' => '00',
        'aliquota_icms' => 18, 'valor_operacao' => 1000, 'valor_bc_icms' => 1000, 'valor_icms' => 180,
        'valor_bc_icms_st' => 0, 'valor_icms_st' => 0, 'valor_reducao_bc' => 0, 'valor_ipi' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => dossiePlano()->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-dos-'.uniqid(), 'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'FORNECEDOR ACERVO', 'situacao_cadastral' => 'ATIVA', 'regime_tributario' => 'Lucro Real'],
        'consultado_em' => now(),
    ]);

    return [$lote, $part];
}

it('PDF do dossiê: render sem exceção + seções de panorama presentes', function () {
    $user = User::factory()->create();
    [$lote] = dossieLoteComAcervo($user);

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();

    expect($html)->toContain('Movimentação')
        ->toContain('Top CFOPs')
        ->toContain('Top produtos')
        ->toContain('AGUA MINERAL')   // produto do acervo
        ->toContain('1102');          // CFOP

    // dompdf gera bytes sem exceção (pega CSS/HTML que o dompdf rejeita)
    expect(app(ConsultaReportService::class)->gerarPdf($lote)->output())->not->toBeEmpty();
});

function pdfDetLoteSemAcervo(User $user): ConsultaLote
{
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '22222222000122',
        'razao_social' => 'SEM ACERVO', 'uf' => 'RJ', 'crt' => '3',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => dossiePlano()->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-sa-'.uniqid(), 'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'SEM ACERVO', 'situacao_cadastral' => 'ATIVA'],
        'consultado_em' => now(),
    ]);

    return $lote;
}

it('PDF do dossiê: crédito IBS/CBS com passo a passo (valores batem com o service)', function () {
    $user = User::factory()->create();
    [$lote, $part] = dossieLoteComAcervo($user);

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();

    expect($html)->toContain('Crédito tributário')
        ->toContain('Crédito potencial')
        ->toContain('Base');

    // paridade: usa o MESMO credito_reforma que o PDF renderizou (via getDetalhes)
    $cr = app(ConsultaReportService::class)->getDetalhes($lote)->first()['fiscal_resumo']['credito_reforma'];
    $potencial = number_format($cr['fornecedor']['credito_potencial'], 2, ',', '.');
    expect($html)->toContain($potencial);
});

it('lote PDF: getDetalhes traz score_detalhamento por CNPJ e _cnpj renderiza categorias', function () {
    $user = User::factory()->create();
    [$lote] = dossieLoteComAcervo($user);

    $svc = app(ConsultaReportService::class);
    $linha = $svc->getDetalhes($lote)->first();

    expect($linha)->toHaveKey('score_detalhamento');
    expect(array_keys($linha['score_detalhamento']))
        ->toBe(array_keys(app(\App\Services\RiskScoreService::class)->getPesos()));

    $html = view('reports.consulta-lote', $svc->dadosRelatorio($lote))->render();
    expect($html)->toContain('Score de risco')->and($html)->toContain('Subscore');
});

it('PDF do dossiê: CNPJ sem acervo omite panorama com nota', function () {
    $user = User::factory()->create();
    $lote = pdfDetLoteSemAcervo($user);

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();

    expect($html)->toContain('Sem movimentação no acervo')
        ->not->toContain('AGUA MINERAL');
});

it('PDF do dossiê: certidão PEDIDA pelo plano mas sem retorno consta "Não consultada"; plano que nunca a incluiu não a menciona', function () {
    $user = User::factory()->create();
    // 'compliance' inclui crf_fgts e cnd_municipal em consultas_incluidas — placeholder correto
    // é o PLANO prometer a certidão e ela faltar no resultado, nunca uma lista fixa na view.
    $plano = MonitoramentoPlano::porCodigo('compliance') ?? dossiePlano();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '44444444000144',
        'razao_social' => 'SO CADASTRO', 'uf' => 'SP', 'crt' => '3',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => $plano->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-nc-'.uniqid(), 'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'SO CADASTRO', 'situacao_cadastral' => 'ATIVA'],  // nenhuma certidão
        'consultado_em' => now(),
    ]);

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();

    expect($html)->toContain('Não consultada')
        ->toContain('CRF FGTS')
        ->toContain('CND Municipal');

    // 'gratuito' nunca inclui certidão nenhuma (só cadastro) — não pode inventar "CRF FGTS: Não
    // consultada" pra um CNPJ cujo plano jamais ofereceu essa certidão (bug relatado: certidão
    // fantasma aparecia pra QUALQUER plano, hardcoded na view).
    $planoGratuito = MonitoramentoPlano::porCodigo('gratuito');
    $loteGratuito = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => $planoGratuito->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-nc2-'.uniqid(), 'processado_em' => now(),
    ]);
    $loteGratuito->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteGratuito->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'SO CADASTRO', 'situacao_cadastral' => 'ATIVA'],
        'consultado_em' => now(),
    ]);
    $htmlGratuito = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($loteGratuito))->render();
    expect($htmlGratuito)->not->toContain('CRF FGTS')->not->toContain('CND Municipal');
});

it('PDF do dossiê: 1 página por CNPJ (page-break com 2+ CNPJs)', function () {
    $user = User::factory()->create();
    [$lote] = dossieLoteComAcervo($user);
    // 2º CNPJ no mesmo lote → o 2º recebe page-break-before
    $p2 = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '33333333000133', 'razao_social' => 'SEGUNDO', 'uf' => 'MG', 'crt' => '3']);
    $lote->participantes()->attach([$p2->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p2->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'SEGUNDO', 'situacao_cadastral' => 'ATIVA'],
        'consultado_em' => now(),
    ]);
    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();
    expect($html)->toContain('page-break-before');
});

it('PDF do dossiê: capa limpa sem resumos agregados', function () {
    $user = User::factory()->create();
    [$lote] = dossieLoteComAcervo($user);

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();

    expect($html)->not->toContain('Resumo Operacional')
        ->not->toContain('Análise da Consulta')
        ->not->toContain('Distribuição de risco')
        ->not->toContain('Regularidade das consultas')
        ->toContain('Situação cadastral')
        ->toContain('ATIVA');
});

it('PDF do dossiê: panorama não quebra com lote só-erro', function () {
    $user = User::factory()->create();
    $plano = dossiePlano();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '55555555000155',
        'razao_social' => 'FALHA', 'uf' => 'SP', 'crt' => '3',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => $plano->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-err-'.uniqid(), 'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_ERRO, 'error_message' => 'timeout',
        'resultado_dados' => [], 'consultado_em' => now(),
    ]);

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();
    expect($html)->toContain('Consulta não concluída')->toContain('timeout');
    expect(app(ConsultaReportService::class)->gerarPdf($lote)->output())->not->toBeEmpty();
});

it('PDF do dossiê: capa com título, emitente, compra e sem a faixa veredito duplicada', function () {
    $user = User::factory()->create();
    [$lote] = dossieLoteComAcervo($user);  // cria a empresa própria 'EMPRESA PROPRIA' (doc 14 díg)

    $html = view('reports.consulta-lote', app(ConsultaReportService::class)->dadosRelatorio($lote))->render();

    expect($html)->toContain('Relatório de<br>pesquisa documental')
        ->toContain('EMPRESA PROPRIA')   // emitente = empresa própria do fixture
        ->toContain('uso restrito')      // nota confidencial
        // A abertura não repete os resumos agregados da consulta.
        ->not->toContain('COM PENDÊNCIA')
        ->not->toContain('EM EMISSÃO')
        ->not->toContain('Regularidade das consultas');
});

it('dadosRelatorio inclui emitente = razão da empresa própria, com fallback', function () {
    $user = User::factory()->create(['name' => 'Contador Fulano']);
    // empresa própria com CNPJ 14 díg
    DB::table('clientes')->insert([
        'user_id' => $user->id, 'razao_social' => 'MINHA CONTABILIDADE LTDA', 'documento' => '99888777000166',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => dossiePlano()->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 0, 'creditos_cobrados' => 0, 'tab_id' => 'tab-emi-'.uniqid(), 'processado_em' => now(),
    ]);

    expect(app(ConsultaReportService::class)->dadosRelatorio($lote)['emitente'])->toBe('MINHA CONTABILIDADE LTDA');

    // sem empresa própria → fallback pro nome do usuário
    $user2 = User::factory()->create(['name' => 'Sem Empresa']);
    $lote2 = ConsultaLote::create([
        'user_id' => $user2->id, 'plano_id' => dossiePlano()->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 0, 'creditos_cobrados' => 0, 'tab_id' => 'tab-emi2-'.uniqid(), 'processado_em' => now(),
    ]);
    expect(app(ConsultaReportService::class)->dadosRelatorio($lote2)['emitente'])->toBe('Sem Empresa');
});

it('preset advogado/imobiliária omite o bloco fiscal (EFD); contador mantém', function () {
    $user = User::factory()->create();
    [$lote] = dossieLoteComAcervo($user);
    $service = app(ConsultaReportService::class);

    $htmlContador = view('reports.consulta-lote', $service->dadosRelatorio($lote, 'contador'))->render();
    expect($htmlContador)->toContain('Movimentação fiscal')->toContain('Top produtos')->toContain('AGUA MINERAL');

    foreach (['advogado', 'imobiliaria'] as $slug) {
        $html = view('reports.consulta-lote', $service->dadosRelatorio($lote, $slug))->render();
        expect($html)
            ->not->toContain('Movimentação fiscal')
            ->not->toContain('Top produtos')
            ->not->toContain('AGUA MINERAL')
            ->not->toContain('Sem movimentação no acervo fiscal (EFD)');
    }

    // preset inválido/nulo cai no default (contador) — nunca quebra nem esconde por engano
    $htmlDefault = view('reports.consulta-lote', $service->dadosRelatorio($lote, 'slug-invalido'))->render();
    expect($htmlDefault)->toContain('Movimentação fiscal');
});

it('lote à la carte (advocacia): "não consultada" só pra fonte que o cliente comprou, nunca certidão fiscal fantasma', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '55555555000155',
        'razao_social' => 'ADVOCACIA ALVO', 'uf' => 'SP', 'crt' => '3',
    ]);
    // Sem plano (à la carte) — comprou só TJSP, nunca CND Federal/FGTS/etc.
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-alc-'.uniqid(),
        'processado_em' => now(), 'fontes_selecionadas' => ['certidao_tjsp'],
    ]);
    $lote->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        // TJSP foi comprada mas não voltou dado (falhou/atrasou) → "Não consultada" (sem
        // _fontes_erro) é o card correto; certidão fiscal nunca comprada não pode aparecer.
        'resultado_dados' => ['razao_social' => 'ADVOCACIA ALVO', 'situacao_cadastral' => 'ATIVA'],
        'consultado_em' => now(),
    ]);

    $service = app(ConsultaReportService::class);
    $html = view('reports.consulta-lote', $service->dadosRelatorio($lote, 'advogado'))->render();

    expect($html)
        ->toContain('Não consultada')
        ->toContain('TJSP')
        ->not->toContain('CND Federal')
        ->not->toContain('CRF FGTS')
        ->not->toContain('CNDT')
        ->not->toContain('SINTEGRA')
        // score fiscal e resumo-fiscal somem no preset advogado
        ->not->toContain('Score de risco')
        ->not->toContain('Distribuição de risco')
        ->not->toContain('Score Médio')
        // Identificação preservada; análise agregada removida da abertura
        ->not->toContain('Regularidade das consultas')
        ->toContain('Situação cadastral');
});

it('compra_label: lote com plano mostra o nome do plano; lote à la carte mostra as fontes, nunca "N/A"', function () {
    $user = User::factory()->create();

    $plano = dossiePlano();
    [$loteComPlano] = dossieLoteComAcervo($user);
    $comPlano = app(ConsultaReportService::class)->dadosRelatorio($loteComPlano);
    expect($comPlano['compra_label'])->toBe($plano->nome);

    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '66666666000166',
        'razao_social' => 'AVULSO', 'uf' => 'SP', 'crt' => '3',
    ]);
    $loteAvulso = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-cl-'.uniqid(),
        'processado_em' => now(), 'fontes_selecionadas' => ['certidao_tjsp'],
    ]);
    $loteAvulso->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteAvulso->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'AVULSO', 'situacao_cadastral' => 'ATIVA'],
        'consultado_em' => now(),
    ]);
    $dadosAvulso = app(ConsultaReportService::class)->dadosRelatorio($loteAvulso);
    expect($dadosAvulso['compra_label'])->toContain('TJSP')->not->toContain('N/A');

    $html = view('reports.consulta-lote', $dadosAvulso)->render();
    expect($html)->not->toContain('N/A')->toContain('TJSP');
});

it('CSV/XLSX: coluna Score/Classificação some no preset sem bloco fiscal, igual ao PDF', function () {
    $user = User::factory()->create();
    [$loteContador] = dossieLoteComAcervo($user);
    $service = app(ConsultaReportService::class);

    $colunasContador = $service->getColunasRelatorio($loteContador, $service->getResultadosFormatados($loteContador), 'contador');
    expect($colunasContador)->toContain('Score Risco')->toContain('Classificacao');

    $colunasAdvogado = $service->getColunasRelatorio($loteContador, $service->getResultadosFormatados($loteContador), 'advogado');
    expect($colunasAdvogado)->not->toContain('Score Risco')->not->toContain('Classificacao');

    $csvContador = $service->gerarCsv($loteContador, 'contador');
    $csvAdvogado = $service->gerarCsv($loteContador, 'advogado');
    expect($csvContador)->toContain('Score Risco');
    expect($csvAdvogado)->not->toContain('Score Risco');

    if (! \App\Support\Reports\XlsxReport::disponivel()) {
        return;
    }

    // Aba "Resumo": Score médio/CND Federal também são fiscais — não podem sobreviver ao
    // preset advogado só porque vivem numa aba separada da tabela de resultados.
    $lerAbaResumo = function (string $path): array {
        $reader = new \OpenSpout\Reader\XLSX\Reader;
        $reader->open($path);
        $linhas = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() !== 'Resumo') {
                continue;
            }
            foreach ($sheet->getRowIterator() as $row) {
                $linhas[] = (string) ($row->getCells()[0]?->getValue() ?? '');
            }
        }
        $reader->close();

        return $linhas;
    };

    $tmpContador = tempnam(sys_get_temp_dir(), 'xlsx');
    app(\App\Services\Consultas\Export\ConsultaXlsxBuilder::class)
        ->gerarArquivo($service->dadosRelatorio($loteContador, 'contador'), $colunasContador, [], $tmpContador);
    expect($lerAbaResumo($tmpContador))->toContain('Score médio');
    unlink($tmpContador);

    $tmpAdvogado = tempnam(sys_get_temp_dir(), 'xlsx');
    app(\App\Services\Consultas\Export\ConsultaXlsxBuilder::class)
        ->gerarArquivo($service->dadosRelatorio($loteContador, 'advogado'), $colunasAdvogado, [], $tmpAdvogado);
    expect($lerAbaResumo($tmpAdvogado))->not->toContain('Score médio');
    unlink($tmpAdvogado);
});

it('CPF: situação cadastral usa o fallback de cadastro_pf e "Regime Tributário" nunca aparece como pendência', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '52998224725', // CPF válido (11 dígitos)
        'razao_social' => 'FULANO DA SILVA', 'uf' => 'SP',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => dossiePlano()->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-cpf-'.uniqid(), 'processado_em' => now(),
    ]);
    $lote->participantes()->attach([$part->id]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        // Fonte nativa CadastroPfFonte grava a situação DENTRO do bloco 'cadastro_pf', nunca
        // solta em 'situacao_cadastral' na raiz (isso é só pra CNPJ/minhareceita) — sem o
        // fallback do model, esse CPF cairia sempre em "Não consultada".
        'resultado_dados' => [
            'cadastro_pf' => ['nome' => 'FULANO DA SILVA', 'situacao_cadastral' => 'REGULAR'],
        ],
        'consultado_em' => now(),
    ]);

    $service = app(ConsultaReportService::class);

    $detalhe = $service->getDetalhes($lote)->first();
    expect($detalhe['is_cpf'])->toBeTrue()
        ->and($detalhe['situacao_cadastral'])->toBe('REGULAR')
        ->and($detalhe['regime_tributario'])->toBeNull();

    $formatado = $service->getResultadosFormatados($lote)->first();
    expect($formatado['is_cpf'])->toBeTrue()
        ->and($formatado['situacao_cadastral'])->toBe('REGULAR')
        ->and($formatado['regime_tributario'])->toBe('');

    // Identificação de CPF enxuta; dados originais das fontes continuam nos resultados.
    $html = view('reports.consulta-lote', $service->dadosRelatorio($lote))->render();
    $identificacao = explode('<div class="secao">', explode('<div class="documento-abertura">', $html, 2)[1], 2)[0];
    expect($identificacao)->toContain('FULANO DA SILVA', 'CPF', '529.982.247-25')
        ->not->toContain('Situação cadastral', 'Regime tributário', 'REGULAR');
    expect($html)->not->toContain('Não consultado');
    expect(app(ConsultaReportService::class)->gerarPdf($lote)->output())->not->toBeEmpty();

    // CSV: coluna "Regime Tributario" vazia (não "Não consultado"/lixo) na linha do CPF.
    $csv = $service->gerarCsv($lote);
    expect($csv)->toContain('REGULAR');
});
