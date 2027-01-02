<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Support\Pdf\Ficha;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0, 'app.url' => 'https://oficialdata.com.br']);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

function textoFicha(string $bytes, string $modo = '-raw'): string
{
    return (new Process(['pdftotext', $modo, '-', '-']))->setInput($bytes)->mustRun()->getOutput();
}

/** Nada das páginas próprias passa da margem nem entra no rodapé, que traz a contagem do documento inteiro. */
function reguaFicha(string $bytes, int $anexas): array
{
    $xml = new DOMDocument;
    $xml->loadXML(textoFicha($bytes, '-bbox'), LIBXML_NONET);
    $paginas = $xml->getElementsByTagName('page');
    $total = $paginas->length;
    $fora = [];
    foreach ($paginas as $i => $pagina) {
        if ($i >= $total - $anexas) {
            break;
        }
        $rodape = [];
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            [$x, $y, $direita, $base] = array_map(fn ($a) => (float) $palavra->getAttribute($a) / .75, ['xMin', 'yMin', 'xMax', 'yMax']);
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092) {
                $fora[] = [$i + 1, $palavra->textContent, $x, $y, $direita, $base];
            }
            if ($base > 1058) {
                $rodape[] = $palavra->textContent;
            }
        }
        expect(implode(' ', $rodape))->toMatch('/^Emitido em \d\d\/\d\d\/\d{4} às \d\d:\d\d Página '.($i + 1).' de '.$total.'$/u');
    }
    expect($fora)->toBe([]);

    return array_map(fn ($p) => preg_replace('/\s+/u', ' ', $p), explode("\f", rtrim(textoFicha($bytes), "\f")));
}

/** Comprovante arquivado com uma marca na primeira página, para achar onde ele caiu na ficha. */
function comprovanteFicha(int $conta, string $chave, int $paginas): string
{
    $dom = new Dompdf;
    $dom->loadHtml('<p>ANEXO '.$chave.'</p>'.str_repeat('<p style="page-break-before: always">continua</p>', $paginas - 1));
    $dom->render();
    $caminho = "comprovantes/$conta/$chave.pdf";
    Storage::disk('local')->put($caminho, $dom->output());

    return $caminho;
}

function respostaFicha(User $user, string $documento, string $chave, array $bloco): void
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido',
        'total_participantes' => 1, 'fontes_selecionadas' => [$chave], 'creditos_cobrados' => 0]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $documento, 'status' => 'sucesso',
        'consultado_em' => '2026-12-22 17:31:00', 'resultado_dados' => [$chave => $bloco,
            '_fontes_meta' => [$chave => ['em' => '2026-12-22T17:31:00+00:00', 'status' => 'sucesso']]]]);
}

it('monta a faixa por regra e remete cada assunto à página real do comprovante anexado', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Marina Teles']);
    $conta = $this->admin->id;
    // Dez fontes, três com restrição: dívida ativa, protesto e certidão positiva.
    $fontes = [
        'cadastro_pf' => [['situacao_cadastral' => 'REGULAR', 'nome' => 'MARINA TELES'], 1],
        'pgfn_devedores' => [['registros' => [['inscricao' => '80 1 24 000123-45', 'valor' => 'R$ 12.904,10', 'situacao' => 'Em cobrança', 'inscrita_em' => '02/09/2024']]], 2],
        'protestos' => [['registros' => [['data_protesto' => '10/05/2025', 'valor_protestado' => 'R$ 500,00', 'cartorio' => '1º Tabelião']]], 1],
        'cnd_federal' => [['status' => 'Positiva'], 1],
        'cndt' => [['status' => 'Negativa', 'nada_consta' => true], 1],
        'cnd_estadual' => [['status' => 'Negativa', 'nada_consta' => true], 3],
        'ceis' => [['nada_consta' => true], 1],
        'cnep' => [['nada_consta' => true], 1],
        'pesquisa_previa_bens' => [['imoveis' => []], 2],
        'renda_presumida' => [['renda_presumida' => 'R$ 3.000,00'], 0],
    ];
    foreach ($fontes as $chave => [$bloco, $paginas]) {
        respostaFicha($this->admin, '52998224725', $chave, $bloco + ($paginas ? ['comprovante_consulta_arquivo' => comprovanteFicha($conta, $chave, $paginas)] : []));
    }

    $resposta = $this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="ficha-pessoa-52998224725.pdf"');
    $paginas = reguaFicha($resposta->getContent(), 14);
    $anexo = [];
    foreach ($paginas as $i => $texto) {
        if (preg_match('/^ANEXO (\w+)/', trim($texto), $m)) {
            $anexo[$m[1]] = $i + 1;
        }
    }

    expect(array_keys($anexo))->toHaveCount(9)
        ->and($paginas[0])->toContain('Nenhum endereço nas fontes consultadas')
        ->toContain('Dívida ativa e 1 protesto')
        ->toContain('Sem sanção')
        ->toContain('3 Com Restrição')
        ->toMatch('/Dívidas Há Dívida Ativa, R\$ 12\.904,10 Consta Pág\. '.$anexo['pgfn_devedores'].' /u')
        ->toMatch('/Protestos 1 Protesto, R\$ 500,00, o Mais Recente em 10\/05\/2025 Consta Pág\. '.$anexo['protestos'].' /u')
        ->toMatch('/Certidões 2 de 3 Negativas, CND Federal Positiva Positiva em 1 Pág\. '.$anexo['cnd_federal'].' /u')
        ->toMatch('/Imóveis Nenhum Imóvel, No Recorte Consultado Não Encontrado Pág\. '.$anexo['pesquisa_previa_bens'].' /u');
    $fontesConsultadas = collect($paginas)->first(fn ($p) => str_contains($p, 'Fontes Consultadas'));
    preg_match_all('/Página (\d+)(?! de )/u', Str::before($fontesConsultadas, 'Procedência'), $remissoes);
    expect(array_map('intval', $remissoes[1]))->toEqualCanonicalizing(array_values($anexo))
        ->and($fontesConsultadas)->toContain('Sem Anexo')
        ->toContain('9, a partir da Página '.min($anexo));
});

it('emite a ficha de quem ainda não tem consulta dizendo o que falta', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Sem Consulta']);

    $paginas = reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0);

    expect($paginas[0])->toContain('Nenhuma Fonte Consultada')
        ->toContain('Faltam: Contatos, Família, Empresas, Imóveis, Veículos')
        ->not->toContain('Pedem Atenção')
        ->and(end($paginas))->toContain('Fontes Consultadas')->toContain('Comprovantes Anexados Nenhum');
});

it('só abre a ficha da própria conta e para o administrador do Estúdio', function () {
    $outro = User::factory()->create();
    $id = DB::table('pessoas')->insertGetId(['user_id' => $outro->id, 'documento' => '52998224725', 'nome' => 'De Outra Conta']);
    $this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertNotFound();

    $this->actingAs($outro);
    $this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertForbidden();
});

it('não quebra linha de sócio nem de veículo entre páginas na ficha da empresa', function () {
    $nos = [['id' => 'raiz', 'rotulo' => 'REDE PRADO SUPERMERCADOS S.A.', 'documento' => '45987321000160', 'tipo_pessoa' => 'PJ',
        'meta' => ['situacao_cadastral' => 'ATIVA', 'capital_social' => 'R$ 12.500.000,00', 'data_inicio_atividade' => '2004-03-01']]];
    $arestas = [];
    for ($i = 1; $i <= 30; $i++) {
        $nos[] = ['id' => "s$i", 'rotulo' => "SOCIO $i DA SILVA PRADO", 'tipo_pessoa' => 'PF', 'mascara' => sprintf('***.%03d.789-**', $i)];
        $arestas[] = ['de' => 'raiz', 'para' => "s$i", 'vinculo' => 'socio', 'rotulo' => $i % 3 ? 'Sócio' : 'Sócio-Administrador', 'desde' => '01/01/'.(2004 + $i % 20)];
    }
    for ($i = 1; $i <= 12; $i++) {
        $placa = sprintf('PRD%d%s%02d', $i % 10, chr(64 + $i), $i);
        $nos[] = ['id' => "v$i", 'rotulo' => $placa, 'estado' => 'bem', 'bem' => ['tipo' => 'veiculo', 'placa' => $placa,
            'detalhes' => ['marca_modelo' => 'VW/DELIVERY 11.180', 'ano_fabricacao' => 2010 + $i, 'valor_fipe' => 'R$ '.(100 + $i).'.000,00', 'restricoes' => $i % 4 ? null : 'Alienação fiduciária']]];
        $arestas[] = ['de' => 'raiz', 'para' => "v$i", 'fonte' => 'veiculos_por_documento'];
    }
    $pessoa = (object) ['id' => 1, 'nome' => 'REDE PRADO SUPERMERCADOS S.A.', 'documento' => '45987321000160'];
    $dados = ['resumo' => ['nome' => $pessoa->nome], 'renda' => null, 'situacao' => null, 'obito' => null, 'identidade' => [], 'historico' => []];

    $pdf = app(Ficha::class)->gerar($this->admin->id, $pessoa, ['rede' => ['raiz' => 'raiz', 'nos' => $nos, 'arestas' => $arestas], 'pessoas' => ['s2' => 9]], $dados);
    $paginas = reguaFicha($pdf, 0);
    $pagina = fn (string $trecho) => collect($paginas)->search(fn ($p) => str_contains($p, $trecho));

    for ($i = 1; $i <= 30; $i++) {
        expect($pagina("Socio $i da Silva Prado CPF ".sprintf('***.%03d.789-**', $i)))->not->toBeFalse("Sócio $i partido entre páginas");
    }
    for ($i = 1; $i <= 12; $i++) {
        $placa = sprintf('PRD%d%s%02d', $i % 10, chr(64 + $i), $i);
        expect($pagina($placa))->toBe($pagina('R$ '.(100 + $i).'.000,00'));
    }
    expect($paginas[0])->toContain('Ficha da Empresa')->toContain('30 Sócios')
        ->and(collect($paginas)->contains(fn ($p) => str_contains($p, 'Tem Ficha')))->toBeTrue();
});

it('cargo público entra na ficha em assunto próprio, sem virar sanção nem restrição', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Marina Teles']);
    respostaFicha($this->admin, '52998224725', 'pep_cgu', ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [['funcao' => 'VEREADOR']]]);

    $paginas = reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0);

    expect($paginas[0])->toContain('Cargo Público')
        ->not->toContain('Com Restrição')->not->toContain('Sanção registrada');
});

it('sem consulta de cargo público a ficha não ganha a linha nem cobra o que falta', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Sem Consulta']);

    $paginas = reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0);

    expect(implode(' ', $paginas))->not->toContain('Cargo Público');
});

it('sem cargo público o resultado sai neutro, sem virar nada consta', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Marina Teles']);
    respostaFicha($this->admin, '52998224725', 'pep_cgu', ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []]);

    $texto = implode(' ', reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0));

    // O tom `ok` somaria "1 Nada Consta" na contagem do resumo.
    expect($texto)->toContain('Nenhum Cargo Encontrado')->toContain('Não Encontrado')->not->toContain('Nada Consta');
});

it('remete à parte de dívidas e imprime uma linha por credor ou cartório', function () {
    $doc = '52998224725';
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => $doc, 'nome' => 'Marina Teles']);
    respostaFicha($this->admin, $doc, 'credito_score_pf', [
        'status' => 'Positiva', 'score' => 138, 'score_faixa' => 'Baixo', 'total_registros' => 2, 'valor_total' => 300.30,
        'registros' => [
            ['informante' => 'SP-SP/CREDOR MODELO LTDA', 'valor' => 100.10, 'data_debito' => '21/02/2025'],
            ['informante' => 'CREDOR MODELO LTDA', 'valor' => 200.20, 'data_debito' => '02/03/2025'],
        ],
    ]);
    respostaFicha($this->admin, $doc, 'renda_presumida', ['renda_presumida' => 'R$ 3.000,00']);
    respostaFicha($this->admin, $doc, 'protestos', [
        'total_registros' => 3, 'registros' => [['cartorio' => 'Cartório Exemplo', 'valor_protestado' => 40]],
    ]);
    respostaFicha($this->admin, $doc, 'pge_sp_divida_ativa', [
        'total_registros' => 1, 'registros' => [['valor_atualizado' => 25]],
    ]);

    $paginas = reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0);
    $parte = collect($paginas)->search(fn ($texto) => str_contains($texto, 'Dívidas por Credor'));

    expect($parte)->toBe(1)
        ->and($paginas[0])->toMatch('/Crédito e Renda R\$ 300,30, Renda Presumida de R\$ 3\.000,00 por Mês Consta Pág\. 2/u')
        ->toContain('Crédito e Renda: R$ 300,30')->not->toContain('Nada pesa')
        ->toMatch('/Protestos 3 Protestos Consta Pág\. 2/u')
        ->toMatch('/Dívidas .*?Consta Pág\. 2/u')
        ->and(implode(' ', array_slice($paginas, 1)))->toContain(
            'Score 138, Baixo', 'Estimativa do bureau', 'Informação de bureau de crédito, não é certidão.',
            '2 Registros em 1 Credor', 'CREDOR MODELO LTDA 2 02/03/2025 R$ 300,30', 'Consulta em 22/12/2026',
            '3 Registros em 1 Cartório', 'Cartório Exemplo', 'Valor Não Informado', 'Dívida Ativa', 'PGE-SP',
        );
});

it('soma mês a mês só as dívidas datadas e em aberto e diz o que a dívida com a União muda', function () {
    $doc = '52998224725';
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => $doc, 'nome' => 'Marina Teles']);
    respostaFicha($this->admin, $doc, 'pgfn_devedores', ['status' => 'Positiva', 'registros' => [['descricao' => 'Tributário', 'debitos' => [
        ['inscricao' => '1', 'valor_divida' => 1000, 'data_inscricao' => '2023-03-10', 'situacao' => 'ATIVA EM COBRANCA'],
        ['inscricao' => '2', 'valor_divida' => 700, 'data_inscricao' => '2023-05-10', 'situacao' => 'EXTINTA'],
        ['inscricao' => '3', 'valor_divida' => 50],
    ]]]]);
    respostaFicha($this->admin, $doc, 'protestos', ['status' => 'Positiva', 'registros' => [
        ['cartorio' => 'Cartório A', 'valor_protestado' => 200.50, 'data_protesto' => '05/08/2025'],
        ['cartorio' => 'Cartório A', 'credor' => 'FAZENDA NACIONAL', 'valor_protestado' => 1000, 'data_protesto' => '05/09/2025'],
        ['cartorio' => 'Cartório B', 'situacao' => 'Pago', 'valor_protestado' => 90, 'data_protesto' => '05/10/2025'],
    ]]);

    $texto = implode(' ', reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0));
    expect($texto)->toContain('Como a Dívida Cresceu', 'R$ 1.200,50', '1 dívida ficou fora do gráfico', 'O Que Isso Muda', 'A CND Federal pode sair positiva')
        ->not->toContain('contestar a venda');
});

it('avisa da venda só com imóvel confirmado na matrícula e dívida da União em aberto', function (string $situacao, string $divida, bool $avisa) {
    $evolucao = (new ReflectionMethod(Ficha::class, 'evolucaoDividas'))->invoke(null,
        ['dividas' => ['pgfn_devedores' => ['consultado' => true, 'divida' => ['nada' => false, 'total' => 1],
            'bloco' => ['registros' => [['valor' => 10, 'data_inscricao' => '2024-01-02', 'situacao' => $divida]]]]]],
        [['no' => ['bem' => ['detalhes' => ['matricula_explicada' => ['situacao' => $situacao, 'titulo' => 'Apartamento 12']]]]]]);

    expect(str_contains(implode(' ', $evolucao['efeitos']), 'Se vender o imóvel (Apartamento 12) agora, a União pode contestar a venda.'))->toBe($avisa);
})->with([
    ['confirmado', 'ATIVA EM COBRANCA', true], ['falta', 'ATIVA EM COBRANCA', false],
    ['foi', 'ATIVA EM COBRANCA', false], ['confirmado', 'EXTINTA', false],
]);

it('só inclui a parte de dívidas quando há registros', function () {
    $doc = '52998224725';
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => $doc, 'nome' => 'Marina Teles']);
    respostaFicha($this->admin, $doc, 'credito_score_pf', ['status' => 'Negativa', 'total_registros' => 0, 'score' => 700]);
    respostaFicha($this->admin, $doc, 'protestos', ['status' => 'Negativa', 'nada_consta' => true]);
    respostaFicha($this->admin, $doc, 'pgfn_devedores', ['status' => 'INDETERMINADO']);

    $paginas = reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0);

    expect(implode(' ', $paginas))->not->toContain('Dívidas por Credor');
});

it('imprime os oito maiores credores e soma os demais no recorte', function () {
    $doc = '52998224725';
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => $doc, 'nome' => 'Marina Teles']);
    respostaFicha($this->admin, $doc, 'credito_score_pf', [
        'status' => 'Positiva', 'total_registros' => 10,
        'registros' => array_map(fn ($n) => ['informante' => "CREDOR MODELO $n LTDA", 'valor' => $n + 0.10], range(1, 10)),
    ]);

    $paginas = reguaFicha($this->get("/app/investigacao/estudio/ficha/$id/pdf")->assertOk()->getContent(), 0);

    expect($paginas[1])->toContain('10 Registros em 10 Credores', 'CREDOR MODELO 10 LTDA', 'CREDOR MODELO 3 LTDA', 'Mais 2 credores, somando R$ 3,20')
        ->not->toContain('CREDOR MODELO 1 LTDA', 'CREDOR MODELO 2 LTDA');
});

it('reúne o crédito mais recente por base da ficha e mantém o acervo separado por conta', function () {
    config(['advocacia.fontes_somente_admin' => ['serasa']]); // Venda fechada.
    $doc = '52998224725';
    $conta = $this->admin;
    $id = DB::table('pessoas')->insertGetId(['user_id' => $conta->id, 'documento' => $doc, 'nome' => 'Pessoa de Exemplo']);
    $url = "/app/investigacao/estudio/ficha/$id";
    $item = ['informante' => 'BANCO MODELO S.A.', 'valor' => 100.25, 'data_debito' => '21/11/2025'];
    $negativas = ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [$item]];
    respostaFicha($conta, $doc, 'credito_score_pf', $negativas + ['score' => 138]);
    $this->getJson($url)->assertOk()->assertJsonMissingPath('dados.credito_reunido');

    respostaFicha($conta, $doc, 'serasa', $negativas + ['score' => 500]);
    respostaFicha($conta, $doc, 'serasa', $negativas + ['score' => 2]);
    $this->getJson($url)->assertOk()->assertJsonPath('dados.credito_reunido.total', 100.25)
        ->assertJsonPath('dados.credito_reunido.quantidade', 1)
        ->assertJsonPath('dados.credito_reunido.bases.1.score.valor', 2)
        ->assertJsonPath('dados.credito_reunido.bases.2.consultada', false);

    $outraConta = User::factory()->create();
    respostaFicha($outraConta, $doc, 'serasa', $negativas + ['score' => 999]);
    respostaFicha($conta, $doc, 'quod_restritivo_acoes', ['status' => 'Positiva', 'negativacoes' => [
        'quantidade' => 1, 'itens' => [['credor' => 'FINANCEIRA MODELO', 'valor' => 98.75, 'ocorrido_em' => '2025-10-21']],
    ]]);
    $this->getJson($url)->assertOk()
        ->assertJsonPath('dados.credito_reunido.bases.2.respondeu', true)
        ->assertJsonPath('dados.credito_reunido.quantidade', 2)
        ->assertJsonPath('dados.credito_reunido.total', 199);
    respostaFicha($conta, $doc, 'quod_restritivo_acoes', ['status_consulta' => 'INDISPONIVEL']);
    respostaFicha($conta, $doc, 'protestos', ['total_registros' => 1, 'registros' => [
        ['cartorio' => 'CARTÓRIO MODELO', 'valor_protestado' => 800, 'data_protesto' => '2026-10-19'],
    ]]);
    $r = $this->getJson($url)->assertOk()
        ->assertJsonPath('dados.credito_reunido.bases.1.score.valor', 2)
        ->assertJsonPath('dados.credito_reunido.bases.2.consultada', true)
        ->assertJsonPath('dados.credito_reunido.bases.2.respondeu', false)
        ->assertJsonPath('dados.credito_reunido.protestos.quantidade', 1)
        ->json('dados.credito_reunido');

    $idSerasa = ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $conta->id))
        ->whereRaw("jsonb_exists(resultado_dados, 'serasa')")->latest('id')->value('id');
    $comprovante = $this->get("/app/consulta/resultado/$idSerasa/comprovante/serasa")->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect(textoFicha($comprovante->getContent()))->toContain('Crédito Completo', 'R$ 100,25', 'Score 138', 'Score 2');

    $pessoa = DB::table('pessoas')->find($id);
    [$f] = app(Ficha::class)->montar($conta->id, $pessoa, [], ['credito_reunido' => $r]);
    $html = view('pdf.ficha._dividas', compact('f'))->render();
    expect(str_replace("\u{A0}", ' ', $html))->toContain('R$ 100,25', 'R$ 800,00', 'BANCO MODELO S.A.', 'Boa Vista, Serasa',
        'Score 138', 'Score 2', 'Quod', 'Sem Resposta sobre Negativações', 'Informação de bureau de crédito, não é certidão.');

    $this->app->forgetInstance(\App\Support\AccountContext::class);
    $this->actingAs($outraConta);
    $ficha = app(\App\Services\Investigacao\FichaPessoa::class)->paraDocumento($conta->id, $doc);
    expect($ficha)->not->toHaveKey('credito_reunido')
        ->and(array_column($ficha['historico'], 'chave'))->not->toContain('serasa', 'quod_restritivo_acoes');
    $idDaOutraConta = ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $outraConta->id))->value('id');
    $this->get("/app/consulta/resultado/$idDaOutraConta/comprovante/serasa")->assertNotFound();
    $this->getJson($url)->assertForbidden();
});

it('deixa o cliente do KYC abrir o próprio lote com Quod e guarda a Serasa para admin', function () {
    config(['advocacia.fontes_somente_admin' => ['serasa']]); // Venda fechada.
    $cliente = User::factory()->create();
    respostaFicha($cliente, '11222333000181', 'quod_restritivo_acoes', ['status' => 'Negativa']);
    respostaFicha($cliente, '11222333000181', 'serasa', ['status' => 'Negativa']);
    [$quod, $serasa] = ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $cliente->id))->orderBy('id')->get()->all();

    $this->app->forgetInstance(\App\Support\AccountContext::class);
    $this->actingAs($cliente);
    expect(\App\Support\FonteSensivel::liberadaPara($cliente, 'quod_restritivo_acoes'))->toBeTrue()
        ->and(\App\Support\FonteSensivel::podeVerLote($quod->lote))->toBeTrue()
        ->and(\App\Support\FonteSensivel::podeVerLote($serasa->lote))->toBeFalse();
});
