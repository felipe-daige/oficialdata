<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A montagem: semáforo, seções e o PDF. O PDF é testado pelo que ele PROMETE: existe, tem tamanho
 * de documento, traz o documento formatado, o aviso do teto de páginas e a base privada separada.
 */
function relMontarPedido(string $tipo = 'PJ'): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    $doc = $tipo === 'PJ' ? '00000000000191' : '52998224725';
    $alvo = app(AlvoRelatorio::class)->resolver($user, $doc, $tipo, null, 'Análise de risco de contrato.');

    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => $doc, 'tipo_pessoa' => $tipo, 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco de contrato.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 39,
        'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'],
        'dados_identificacao' => ['nome' => $tipo === 'PJ' ? 'BANCO DO BRASIL SA' : 'FULANO DE TAL', 'uf' => 'DF', 'situacao' => 'ATIVA', 'nascimento_confirmado' => true],
        'composicao' => [
            'principal' => ['DF' => ['cnd_federal', 'ceis', 'cnep', 'pgfn_devedores'], 'SP' => ['certidao_tjsp_civel']],
            'processos' => ['SP' => ['tjsp_esaj_primeiro_grau']],
            'paginacao' => ['tjsp_esaj_primeiro_grau' => ['total_paginas' => 50, 'buscadas_ate' => 20, 'restantes' => 30]],
            'indisponiveis' => ['protestos'],
            'ufs_sem_cobertura' => [],
        ],
    ]);

    $registros = [];
    foreach (range(1, 40) as $i) {
        $registros[] = ['processo' => sprintf('%07d-11.2024.8.26.0100', $i), 'classe' => 'Execução', 'assunto' => 'Cobrança',
            'distribuicao' => sprintf('%02d/01/2024', ($i % 28) + 1), 'valor_acao' => 'R$ '.number_format($i * 1000, 2, ',', '.'), 'foro' => 'Foro Central'];
    }

    $dados = [
        'razao_social' => 'BANCO DO BRASIL SA', 'situacao_cadastral' => 'ATIVA', 'endereco' => ['uf' => 'DF', 'municipio' => 'BRASILIA'],
        'qsa' => [['nome' => 'UNIAO FEDERAL', 'cpf_cnpj' => '00394460000141', 'qualificacao' => 'Acionista', 'data_entrada' => '1966-08-01']],
        'cnd_federal' => ['status' => 'Positiva com efeitos de negativa', 'emissao_data' => '01/10/2026', 'comprovante_arquivo' => 'comprovantes/1/x.pdf'],
        'ceis' => ['status' => 'Negativa', 'nada_consta' => true],
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true],
        'certidao_tjsp_civel' => ['status' => 'Positiva'],
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'registros' => $registros, 'pagina_atual' => 1, 'total_paginas' => 50, 'paginas_coletadas' => range(2, 20)],
        '_fontes_erro' => ['cnep' => ['status' => 'fatal']],
    ];
    if ($tipo === 'PF') {
        $dados['investigativa_cpf'] = ['nome' => 'FULANO DE TAL', 'nascimento' => '07/08/1980', 'enderecos' => ['RUA X, 1, CAMPO GRANDE-MS 79040040'], 'telefones' => ['67999990000']];
        $dados['cadastro_pf'] = ['nome' => 'FULANO DE TAL', 'situacao_cadastral' => 'REGULAR'];
    }

    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => 'relatorio', 'fontes_selecionadas' => []]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo['tipo'] === 'participante' ? $alvo['id'] : null,
        'cliente_id' => $alvo['tipo'] === 'cliente' ? $alvo['id'] : null,
        'resultado_dados' => $dados, 'status' => 'sucesso', 'consultado_em' => now(),
    ]);
    $pedido->update(['lotes' => ['principal' => [$lote->id]]]);

    return $pedido->fresh();
}

beforeEach(fn () => config()->set('services.gemini.key', ''));

it('auditoria deduplica arquivos compartilhados e preserva pedidos sem inventar IA gratuita', function () {
    Storage::fake('local');
    $pedido = relMontarPedido();
    $path = 'comprovantes/'.$pedido->user_id.'/compartilhado.pdf';
    Storage::disk('local')->put($path, 'original');
    $comp = $pedido->composicao;
    $comp['documentos'] = [$path, $path, 'comprovantes/999999/alheio.pdf'];
    Storage::disk('local')->put('comprovantes/999999/alheio.pdf', 'alheio');
    $pedido->update(['status' => 'pronto', 'composicao' => $comp]);
    $outro = $pedido->replicate();
    $outro->tipo = 'bens';
    $outro->save();
    $antes = $pedido->fresh()->getAttributes();
    config(['cartorio.leitura_matricula.modelo' => 'gpt-6-luna']);
    foreach (['smoke' => 0.03, 'relatorio_imovel' => 0.06] as $origem => $custo) {
        App\Models\ProvedorCusto::create(['provedor' => 'openai', 'slug' => 'responses/gpt-6-luna',
            'fonte_chave' => 'leitura_matricula', 'custo_reais' => $custo,
            'billable' => true, 'origem' => $origem]);
    }
    App\Models\ProvedorCusto::create(['provedor' => 'openai', 'slug' => 'responses/outro-modelo',
        'fonte_chave' => 'leitura_matricula', 'custo_reais' => 2, 'billable' => true, 'origem' => 'smoke']);
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Artisan::call('relatorios:auditar-custos');
    $resumo = json_decode(Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($resumo['armazenamento_global']['arquivos_unicos'])->toBe(1)
        ->and($resumo['armazenamento_global']['bytes'])->toBe(8)
        ->and($resumo['tipos']['essencial']['amostras'][0]['arquivos_vinculados_bytes'])->toBe(8)
        ->and($resumo['tipos']['bens']['amostras'][0]['arquivos_vinculados_bytes'])->toBe(8)
        ->and($resumo['tipos']['essencial']['sem_medicao'])->toBe(1)
        ->and($resumo['tipos']['completo']['pedidos'])->toBe(0)
        ->and($resumo['ia_matricula_ledger']['por_origem']['smoke']['registros'])->toBe(1)
        ->and($resumo['ia_matricula_ledger']['por_origem']['smoke']['total_reais'])->toBe(0.03)
        ->and($resumo['ia_matricula_ledger']['por_origem']['relatorio_imovel']['total_reais'])->toBe(0.06)
        ->and(App\Models\ProvedorCusto::count())->toBe(3)
        ->and($pedido->fresh()->getAttributes())->toBe($antes);
});

it('monta semáforo amarelo com os gatilhos certos', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());

    $chaves = array_column($dados['semaforo']['gatilhos'], 'chave');
    expect($dados['semaforo']['cor'])->toBe('amarelo')
        ->and($chaves)->toContain('certidao_tjsp_civel', 'tjsp_esaj_primeiro_grau', 'cnep')
        ->and($chaves)->not->toContain('cnd_federal', 'protestos')
        ->and($dados['leitura']['origem'])->toBe('regra');
});

it('destaca dívida ativa com valor e inscrição antes dos indicadores sem inferir parcelamento', function () {
    $pedido = relMontarPedido();
    $dados = app(MontarRelatorio::class)->dados($pedido);
    $dados['dividas'][] = [
        'chave' => 'cadin_nacional', 'rotulo' => 'CADIN Nacional', 'uf' => null, 'grupo' => 'divida',
        'situacao' => 'positiva', 'status_texto' => 'Positiva', 'comprovante' => false,
        'bloco' => ['valor_total' => 'R$ 6.011,53', 'mensagem' => 'Uma inscrição encontrada.',
            'origem_base' => 'Base agregada privada; não é certidão.',
            'por_origem' => ['sida' => ['rotulo' => 'União', 'valor' => 'R$ 6.011,53']],
            'registros' => [['inscricao' => '1322400449884', 'situacao' => 'Em cobrança', 'valor' => 'R$ 6.011,53', 'data_informacao' => '26/08/2024']]],
    ];
    $dados['semaforo']['gatilhos'][] = ['chave' => 'cadin_nacional', 'cor' => 'amarelo', 'texto' => 'Dívida ativa: CADIN Nacional'];
    $html = view('reports.relatorio.essencial', $dados)->render();
    $abertura = substr($html, strpos($html, '<body>'), strpos($html, '<table class="indicadores-editoriais') - strpos($html, '<body>'));

    expect($abertura)->toContain('Consta inscrição em dívida ativa', 'R$ 6.011,53', '1322400449884', 'Em cobrança', 'Base agregada privada')
        ->and(substr_count($html, 'Inscrição: 1322400449884'))->toBe(2)
        ->and($html)->not->toContain('pode estar parcelada');
});

it('declara o teto de páginas e mostra no máximo 30 processos', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());
    $proc = $dados['processos'][0];

    expect($proc['aviso'])->toContain('leu 20 de 50 páginas desta origem; faltam 30')
        ->and($proc['mostrados'])->toHaveCount(30)
        ->and($proc['total'])->toBe(40);
});

it('o HTML do PDF traz documento formatado, fontes sem resposta e indisponíveis', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());
    $html = view('reports.relatorio.essencial', $dados)->render();

    expect($html)->toContain('00.000.000/0001-91')
        ->and($html)->toContain('Não responderam a tempo')
        ->and($html)->toContain('Fonte fora do ar ou pausada')
        ->and($html)->toContain('leu 20 de 50 páginas desta origem; faltam 30')
        ->and($html)->not->toContain('Base privada ·');
});

it('CPF traz a base privada em seção separada, sem telefone', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido('PF'));
    $html = view('reports.relatorio.essencial', $dados)->render();

    expect($html)->toContain('Base privada · indício')
        ->and($html)->toContain('CAMPO GRANDE-MS')
        ->and($html)->not->toContain('67999990000')
        ->and($html)->toContain('529.982.247-25');
});

it('gera o PDF, grava em Meus Arquivos e fecha o pedido', function () {
    Storage::fake('local');
    $pedido = relMontarPedido();

    app(MontarRelatorio::class)->gerar($pedido);
    $pedido->refresh();

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and($pedido->semaforo)->toBe('amarelo')
        ->and($pedido->arquivo_path)->toStartWith("arquivos/{$pedido->user_id}/")
        ->and(Storage::disk('local')->size($pedido->arquivo_path))->toBeGreaterThan(1024)
        ->and($pedido->paginas)->toBeGreaterThan(1)
        ->and($pedido->hash_doc)->not->toBeEmpty();
});

it('o PDF abre com resultado e mantém QR de conferência e seções numeradas', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());
    $html = view('reports.relatorio.essencial', $dados)->render();
    $url = preg_replace('#^https?://#', '', \App\Support\Documento\Conferencia::url('rel', $dados['hash']));

    expect($dados['comCapa'])->toBeFalse();
    expect($html)->toContain('RELATÓRIO ESSENCIAL · PESSOA JURÍDICA')
        ->and(substr_count($html, $url))->toBe(2) // link e texto do fecho
        ->and($html)->toContain('>01<')->toContain('>07<')->toContain('>08<')->not->toContain('>09<') // PJ: sem base privada; 08 = anexos
        ->and($html)->toContain('Anexos · documentos oficiais')
        ->and($html)->toContain('Cobertura da consulta')->not->toContain('Metodologia e limites')
        // A lista de gatilhos aparecia duas vezes na página 1 do layout antigo.
        ->and($html)->not->toContain('Acenderam a cor');
});

it('nome longo permanece completo na abertura', function () {
    $pedido = relMontarPedido();
    $pedido->update(['dados_identificacao' => ['nome' => str_repeat('COMERCIO E REPRESENTACOES ', 3).'LTDA'] + (array) $pedido->dados_identificacao]);
    $html = view('reports.relatorio.essencial', app(MontarRelatorio::class)->dados($pedido->fresh()))->render();

    expect($html)->toContain(str_repeat('COMERCIO E REPRESENTACOES ', 3).'LTDA');
});

it('segue a regra global de marca d\'água pelo dono do pedido, não pela sessão', function () {
    // Na fila não há sessão; o dono sem assinatura está no tier de entrada.
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());

    expect($dados['marcaDagua'])->toBeTrue()
        ->and(view('reports.relatorio.essencial', $dados)->render())->toContain('OFICIALDATA');
});

it('o PDF gerado embute a Inter', function () {
    Storage::fake('local');
    $pedido = relMontarPedido();

    app(MontarRelatorio::class)->gerar($pedido);
    $pdf = Storage::disk('local')->get($pedido->fresh()->arquivo_path);

    expect($pdf)->toContain('Inter-Regular')->toContain('Inter-ExtraBold');
});

it('declara as páginas que chegaram, não as pedidas, quando a expansão morre no meio', function () {
    // Pedido #3 (2026-10-07): pediu até a 20, chegaram 1 e 2. O PDF dizia "buscou as 20 primeiras".
    $pedido = relMontarPedido();
    $lote = ConsultaResultado::first();
    $dados = (array) $lote->resultado_dados;
    $dados['tjsp_esaj_primeiro_grau']['paginas_coletadas'] = [2];
    $lote->update(['resultado_dados' => $dados]);

    $aviso = app(MontarRelatorio::class)->dados($pedido->fresh())['processos'][0]['aviso'];

    expect($aviso)->toContain('leu 2 de 50 páginas')
        ->toContain('18 páginas pedidas não responderam a tempo')
        ->not->toContain('buscou as 20');
});

it('junta as certidões ORIGINAIS ao fim do PDF e o índice diz em que página cada uma está', function () {
    if (! \App\Support\Reports\AnexosPdf::disponivel()) {
        $this->markTestSkipped('poppler-utils ausente neste container');
    }
    Storage::fake('local');
    $pedido = relMontarPedido();

    // Uma "certidão" de 2 páginas no acervo do dono do pedido.
    $certidao = Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>CERTIDAO ORIGINAL p1</p><div style="page-break-before:always">CERTIDAO ORIGINAL p2</div>')->output();
    $rel = "comprovantes/{$pedido->user_id}/2026/10/CND Federal teste.pdf";
    Storage::disk('local')->put($rel, $certidao);
    $resultado = ConsultaResultado::first();
    $dados = (array) $resultado->resultado_dados;
    $dados['cnd_federal']['comprovante_arquivo'] = $rel;
    $resultado->update(['resultado_dados' => $dados]);

    app(MontarRelatorio::class)->gerar($pedido->fresh());
    $pdf = Storage::disk('local')->get($pedido->fresh()->arquivo_path);

    $arquivo = tempnam(sys_get_temp_dir(), 'r1');
    file_put_contents($arquivo, $pdf);
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    $paginas = (int) preg_replace('/\D/', '', (string) shell_exec('pdfinfo '.escapeshellarg($arquivo).' | grep Pages'));
    unlink($arquivo);

    expect($texto)->toContain('Anexos · documentos oficiais')
        ->toContain('CERTIDAO ORIGINAL p1')->toContain('CERTIDAO ORIGINAL p2')
        ->toContain('págs. '.($paginas - 1).'–'.$paginas)          // a certidão são as 2 últimas
        ->toMatch('#\b1\s*/\s*'.$paginas.'\b|2\s*/\s*'.$paginas.'\b#'); // o "N / total" conta os anexos
});

it('lista pública inteira entra só com a 1ª página, e prints de pesquisa vão depois das certidões', function () {
    if (! \App\Support\Reports\AnexosPdf::disponivel()) {
        $this->markTestSkipped('poppler-utils ausente neste container');
    }
    Storage::fake('local');
    config()->set('relatorios.anexos.limite_paginas', ['ceis' => 1]);
    $pedido = relMontarPedido();

    $doisPaginas = fn (string $marca) => Barryvdh\DomPDF\Facade\Pdf::loadHTML("<p>{$marca} p1</p><div style='page-break-before:always'>{$marca} p2</div>")->output();
    $resultado = ConsultaResultado::first();
    $dados = (array) $resultado->resultado_dados;
    foreach (['ceis' => 'LISTA PUBLICA', 'tjsp_esaj_primeiro_grau' => 'PRINT PESQUISA', 'cnd_federal' => 'CERTIDAO FED'] as $chave => $marca) {
        $rel = "comprovantes/{$pedido->user_id}/2026/10/{$chave}.pdf";
        Storage::disk('local')->put($rel, $doisPaginas($marca));
        $dados[$chave]['comprovante_arquivo'] = $rel;
    }
    $resultado->update(['resultado_dados' => $dados]);

    $anexos = app(MontarRelatorio::class)->dados($pedido->fresh())['anexos'];
    expect(array_column($anexos, 'rotulo'))->toBe([
        \App\Support\NomeFonte::de('cnd_federal'),
        \App\Support\NomeFonte::de('ceis'),
        \App\Support\NomeFonte::de('tjsp_esaj_primeiro_grau'), // pesquisa por último
    ]);

    app(MontarRelatorio::class)->gerar($pedido->fresh());
    $arquivo = tempnam(sys_get_temp_dir(), 'r1');
    file_put_contents($arquivo, Storage::disk('local')->get($pedido->fresh()->arquivo_path));
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);

    expect($texto)->toContain('LISTA PUBLICA p1')->not->toContain('LISTA PUBLICA p2')
        ->toContain('anexada só a 1ª de 2 páginas')
        ->toContain('PRINT PESQUISA p2')->toContain('CERTIDAO FED p2')
        ->and(strpos($texto, 'CERTIDAO FED p1'))->toBeLessThan(strpos($texto, 'PRINT PESQUISA p1'));
});

it('omite comprovantes OficialData e conserva a certidão oficial obtida por caminho próprio', function () {
    Storage::fake('local');
    $pedido = relMontarPedido();
    $resultado = ConsultaResultado::first();
    $dados = (array) $resultado->resultado_dados;
    $dados['cnd_federal']['comprovante_arquivo'] = "comprovantes/{$pedido->user_id}/oficial.pdf";
    $dados['tjsp_esaj_primeiro_grau']['comprovante_arquivo'] = "comprovantes/{$pedido->user_id}/nosso.pdf";
    $dados['tjsp_esaj_primeiro_grau']['comprovante_sintetico'] = true;
    $dados['tjsp_esaj_primeiro_grau']['comprovante'] = 'https://example.test/nao-exibir';
    $dados['tjsp_esaj_primeiro_grau']['origem_paginas'] = [['url' => 'https://example.test/requisicao', 'sha256' => 'hash-tecnico']];
    $resultado->update(['resultado_dados' => $dados]);

    $relatorio = app(MontarRelatorio::class)->dados($pedido->fresh());
    expect(array_column($relatorio['anexos'], 'rotulo'))->toBe([\App\Support\NomeFonte::de('cnd_federal')]);
    expect(app(\App\Services\Relatorios\LeitorResultados::class)->comprovante($dados, 'tjsp_esaj_primeiro_grau'))->toBeNull();

    $anexosConsulta = app(\App\Services\Consultas\ComprovantesPdf::class)->anexos($resultado->lote);
    expect($anexosConsulta)->toHaveCount(1)
        ->and($anexosConsulta[0]['titulo'])->toBe(config('consultas.fonte_nome.cnd_federal'));

    $coletorDossie = new ReflectionMethod(\App\Services\Investigacao\GrafoService::class, 'comprovantesDoResultado');
    expect($coletorDossie->invoke(app(\App\Services\Investigacao\GrafoService::class), $dados))
        ->toBe([['fonte' => \App\Support\NomeFonte::de('cnd_federal'), 'path' => $dados['cnd_federal']['comprovante_arquivo']]]);

    $blocos = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado);
    $html = view('reports.consulta-lote._comprovantes', ['detalhes' => [['blocos' => $blocos]], 'comprovantesAnexos' => $anexosConsulta])->render();
    expect($html)->not->toContain('nosso.pdf')->not->toContain('nao-exibir')->not->toContain('hash-tecnico')
        ->not->toContain(route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => 'tjsp_esaj_primeiro_grau']))
        ->toContain(route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => 'cnd_federal']));
});

it('não lista documentos excluídos nem sintéticos de nada consta no relatório', function () {
    $pedido = relMontarPedido();
    $resultado = ConsultaResultado::first();
    $dados = (array) $resultado->resultado_dados;
    $dados['cnd_federal']['comprovante_excluido_em'] = now()->toIso8601String();
    $dados['ceis']['comprovante_arquivo'] = "comprovantes/{$pedido->user_id}/nada-consta.pdf";
    $dados['ceis']['comprovante_sintetico'] = true;
    $resultado->update(['resultado_dados' => $dados]);

    expect(app(MontarRelatorio::class)->dados($pedido->fresh())['anexos'])->toBe([])
        ->and(app(\App\Services\Consultas\ComprovantesPdf::class)->anexos($resultado->lote))->toBe([]);
});

it('registra consumo de IA inclusive texto rejeitado e mantém custo desconhecido quando falta uso', function () {
    config(['services.gemini.key' => 'teste', 'services.gemini.base_url' => 'https://gemini.test',
        'services.gemini.model' => 'gemini-flash', 'cartorio.leitura_matricula.precos_usd' => ['flash' => [0.5, 3.0]],
        'cartorio.leitura_matricula.cambio_usd_brl' => 5.4]);
    Illuminate\Support\Facades\Http::fakeSequence()->push([
        'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 100, 'thoughtsTokenCount' => 50],
        'candidates' => [['content' => ['parts' => [['text' => '{"texto":"Documento 99999999999."}']]]]],
    ])->push(['candidates' => [['content' => ['parts' => [['text' => '{"texto":"Resumo sem apontamentos."}']]]]]]);
    $leitor = app(App\Services\Relatorios\LeituraRelatorio::class);
    $fatos = ['tipo' => 'essencial', 'alvo' => ['nome' => 'Exemplo'], 'semaforo' => ['cor' => 'verde']];
    $rejeitado = $leitor->escrever($fatos);
    expect($rejeitado['origem'])->toBe('regra')->and($rejeitado['medicao']['tokens_saida'])->toBe(150)
        ->and($rejeitado['medicao']['custo_reais'])->toBe(0.00513);
    $semUso = $leitor->escrever($fatos);
    expect($semUso['medicao']['solicitada'])->toBeTrue()->and($semUso['medicao']['custo_reais'])->toBeNull();
    Illuminate\Support\Facades\Http::assertSentCount(2);
});

it('mede CPU, tempo de montagem e bytes sem usar espera em fila como custo de processamento', function () {
    $pedido = relMontarPedido();
    $path = "arquivos/{$pedido->user_id}/medicao.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 medicao');
    $pedido->update(['arquivo_path' => $path]);
    $inicio = App\Services\Relatorios\MedicaoRelatorio::iniciar();
    App\Services\Relatorios\MedicaoRelatorio::registrar($pedido, $inicio, ['medicao' => ['solicitada' => false, 'custo_reais' => 0.0]]);
    $medicao = data_get($pedido->fresh()->composicao, 'medicoes_operacionais.0');
    expect($medicao['pdf_bytes'])->toBe(strlen('%PDF-1.4 medicao'))
        ->and($medicao['cpu_segundos'])->toBeGreaterThanOrEqual(0)
        ->and($medicao['montagem_segundos'])->toBeGreaterThanOrEqual(0)
        ->and($medicao['custo_processamento_reais'])->toBeNull()
        ->and($medicao['custo_armazenamento_reais'])->toBeNull();
});

it('separa duração de IA da montagem local e não supõe duração quando falta medição', function () {
    Storage::fake('local');
    $pedido = relMontarPedido();
    $path = 'arquivos/'.$pedido->user_id.'/tempo.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 tempo');
    $pedido->update(['arquivo_path' => $path]);
    $inicio = App\Services\Relatorios\MedicaoRelatorio::iniciar();
    $inicio['inicio'] -= 10000000000;
    App\Services\Relatorios\MedicaoRelatorio::registrar($pedido, $inicio, ['medicao' => [
        'solicitada' => true, 'segundos' => 8.0, 'custo_reais' => null,
    ]]);
    $m = data_get($pedido->fresh()->composicao, 'medicoes_operacionais.0');
    expect(round($m['execucao_segundos'] - $m['montagem_segundos'], 3))->toEqual(8.0)
        ->and($m['ia_texto_segundos'])->toEqual(8.0);
    App\Services\Relatorios\MedicaoRelatorio::registrar($pedido, $inicio, ['medicao' => [
        'solicitada' => true, 'custo_reais' => null,
    ]]);
    expect(data_get($pedido->fresh()->composicao, 'medicoes_operacionais.1.montagem_segundos'))->toBeNull();
});

it('compensa bloco inteiro ausente uma vez sem confundir negativa com falta de resposta', function () {
    $pedido = relMontarPedido();
    $saldo = (float) $pedido->user->credits;
    $comp = $pedido->composicao;
    $comp['cobertura_prometida'] = ['blocos' => [
        ['documento' => $pedido->documento, 'rotulo' => 'Sanções', 'fontes' => ['ceis']],
        ['documento' => $pedido->documento, 'rotulo' => 'Fonte ausente', 'fontes' => ['cnep']],
    ]];
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'composicao' => $comp]);
    $service = app(App\Services\Relatorios\CoberturaRelatorio::class);
    expect($service->avaliar($pedido)['parcial'])->toBeTrue();
    $service->compensar($pedido);
    $service->compensar($pedido->fresh());
    expect((float) $pedido->user->fresh()->credits)->toBe($saldo + 19.5)
        ->and(data_get($pedido->fresh()->composicao, 'compensacao_cobertura.blocos_ausentes'))->toBe(1);
});

it('aguarda lote aberto e custo de IA desconhecido antes de compensar cobertura', function () {
    $pedido = relMontarPedido();
    $comp = $pedido->composicao;
    $comp['cobertura_prometida'] = ['blocos' => [
        ['documento' => $pedido->documento, 'rotulo' => 'Sanções', 'fontes' => ['cnep']],
    ]];
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'composicao' => $comp]);
    $lote = ConsultaLote::findOrFail($pedido->todosLotes()[0]);
    $lote->update(['status' => ConsultaLote::STATUS_PROCESSANDO]);
    $service = app(App\Services\Relatorios\CoberturaRelatorio::class);
    $service->compensar($pedido);
    expect(data_get($pedido->fresh()->composicao, 'compensacao_cobertura.estado'))->toBe('aguardando_lotes');
    $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    $comp = $pedido->fresh()->composicao;
    $comp['medicoes_operacionais'] = [['ia_texto' => ['solicitada' => true, 'custo_reais' => null]]];
    $pedido->update(['composicao' => $comp]);
    $service->compensar($pedido);
    expect(data_get($pedido->fresh()->composicao, 'compensacao_cobertura.estado'))->toBe('aguardando_custos')
        ->and(data_get($pedido->fresh()->composicao, 'estornos_parciais.cobertura'))->toBeNull();
});

it('preserva custos externos pagos e não desconta estorno de cartório duas vezes', function () {
    $pedido = relMontarPedido();
    $saldo = (float) $pedido->user->credits;
    $comp = $pedido->composicao;
    $comp['preco'] = ['imoveis_total' => 10];
    $comp['estornos_ufs'] = ['SP' => 10];
    $comp['cobertura_prometida'] = ['blocos' => [
        ['documento' => $pedido->documento, 'rotulo' => 'Sanções', 'fontes' => ['cnep']],
    ]];
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'preco_cobrado' => 49, 'composicao' => $comp]);
    App\Models\ProvedorCusto::create(['provedor' => 'teste', 'slug' => 'teste', 'fonte_chave' => 'cnep',
        'custo_reais' => 35, 'billable' => true, 'consulta_lote_id' => $pedido->todosLotes()[0], 'origem' => 'consulta']);
    app(App\Services\Relatorios\CoberturaRelatorio::class)->compensar($pedido);
    expect((float) $pedido->user->fresh()->credits)->toBe($saldo + 4)
        ->and((float) data_get($pedido->fresh()->composicao, 'compensacao_cobertura.custos_externos_preservados'))->toBe(35.0);
});

it('retenção dá seis meses desde a adoção e noventa dias após downgrade observado', function () {
    $pedido = relMontarPedido();
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $plano = new App\Models\SubscriptionPlan(['codigo' => 'free']);
    $ent->shouldReceive('planoContratado')->andReturnUsing(fn () => $plano);
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    $service = app(App\Services\Relatorios\RetencaoRelatorio::class);
    $agora = Carbon\CarbonImmutable::parse('2026-10-11 12:00:00');
    $r = $service->avaliar($pedido, $agora);
    expect($r['expira_em'])->toBe($agora->addMonthsNoOverflow(6)->toIso8601String());
    $comp = $pedido->composicao;
    $comp['retencao'] = $r;
    $pedido->composicao = $comp;
    $plano->codigo = 'profissional';
    $r = $service->avaliar($pedido, $agora->addYear());
    expect($r['expira_em'])->toBeNull();
    $comp['retencao'] = $r;
    $pedido->composicao = $comp;
    $plano->codigo = 'free';
    $r = $service->avaliar($pedido, $agora->addYears(2));
    expect($r['expira_em'])->toBe($agora->addYears(2)->addDays(90)->toIso8601String());
    $comp['retencao'] = $r;
    $pedido->composicao = $comp;
    expect($service->avaliar($pedido, $agora->addYears(2)->addDays(10))['expira_em'])->toBe($r['expira_em']);
});

it('registro de retenção preserva composição financeira e não remove PDF', function () {
    $pedido = relMontarPedido();
    Storage::fake('local');
    $path = "arquivos/{$pedido->user_id}/retencao.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 teste');
    $comp = $pedido->composicao;
    $comp['estornos_parciais'] = ['cobertura' => 5];
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path, 'composicao' => $comp]);
    $this->artisan('relatorios:retencao')->assertSuccessful();
    expect(data_get($pedido->fresh()->composicao, 'retencao'))->toBeNull();
    $this->artisan('relatorios:retencao --registrar')->assertSuccessful();
    $registrado = $pedido->fresh()->composicao;
    $this->artisan('relatorios:retencao --registrar')->assertSuccessful();
    expect(data_get($pedido->fresh()->composicao, 'retencao.iniciada_em'))->toBe($registrado['retencao']['iniciada_em'])
        ->and(data_get($pedido->fresh()->composicao, 'estornos_parciais.cobertura'))->toBe(5);
    Storage::disk('local')->assertExists($path);
});

it('expira somente PDF consolidado vencido e preserva originais e valores financeiros', function () {
    $pedido = relMontarPedido();
    Storage::fake('local');
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan(['codigo' => 'free']));
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    $path = "arquivos/{$pedido->user_id}/vencido.pdf";
    $original = "comprovantes/{$pedido->user_id}/matricula.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 consolidado');
    Storage::disk('local')->put($original, '%PDF-1.4 original');
    $comp = $pedido->composicao;
    $comp['retencao'] = ['iniciada_em' => now()->subMonths(7)->toIso8601String()];
    $comp['estornos_parciais'] = ['cobertura' => 5];
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path, 'composicao' => $comp]);
    $saldo = (float) $pedido->user->credits;
    $this->artisan('relatorios:retencao --excluir-vencidos')->assertSuccessful();
    Storage::disk('local')->assertMissing($path);
    Storage::disk('local')->assertExists($original);
    expect($pedido->fresh()->arquivo_path)->toBeNull()
        ->and(data_get($pedido->fresh()->composicao, 'retencao.excluido_em'))->not->toBeNull()
        ->and(data_get($pedido->fresh()->composicao, 'estornos_parciais.cobertura'))->toBe(5)
        ->and((float) $pedido->user->fresh()->credits)->toBe($saldo);
    expect(app(App\Services\Relatorios\RetencaoRelatorio::class)->expirar($pedido))->toBeFalse();
    $this->actingAs($pedido->user)->get('/app/relatorios/'.$pedido->id.'/baixar')->assertNotFound();
});

it('retenção nunca exclui documento original mesmo que apareça no caminho do relatório', function () {
    $pedido = relMontarPedido();
    Storage::fake('local');
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan(['codigo' => 'free']));
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    $path = "comprovantes/{$pedido->user_id}/original.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 original');
    $comp = $pedido->composicao;
    $comp['retencao'] = ['iniciada_em' => now()->subMonths(7)->toIso8601String()];
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path, 'composicao' => $comp]);
    expect(fn () => app(App\Services\Relatorios\RetencaoRelatorio::class)->expirar($pedido))->toThrow(RuntimeException::class);
    Storage::disk('local')->assertExists($path);
});
