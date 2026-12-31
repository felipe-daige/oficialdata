<?php

use App\Models\AccountActivityLog;
use App\Models\AccountMember;
use App\Models\Alerta;
use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsentLog;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Investigacao\RelatorioAcervo;
use App\Services\Lgpd\ConsentLogService;
use App\Support\Bem;
use App\Support\TrilhaConta;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();
});

function textoExportacao(string $bytes, string $modo = '-raw'): string
{
    return (new Process(['pdftotext', $modo, '-', '-']))->setInput($bytes)->mustRun()->getOutput();
}

/** Texto de uma página por item, com a régua conferida em todas: nada passa do topo do rodapé (1058 px) nem das margens. */
function paginasExportacao(string $bytes): array
{
    expect($bytes)->toStartWith('%PDF');
    $xml = new DOMDocument;
    $xml->loadXML(textoExportacao($bytes, '-bbox'), LIBXML_NONET);
    $paginas = $xml->getElementsByTagName('page');
    $fora = [];
    foreach ($paginas as $i => $pagina) {
        $rodape = [];
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            [$x, $y] = [(float) $palavra->getAttribute('xMin') / .75, (float) $palavra->getAttribute('yMin') / .75];
            [$direita, $base] = [(float) $palavra->getAttribute('xMax') / .75, (float) $palavra->getAttribute('yMax') / .75];
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092) {
                $fora[] = [$i + 1, $palavra->textContent, $x, $y, $direita, $base];
            }
            if ($base > 1058) {
                $rodape[] = $palavra->textContent;
            }
        }
        expect(implode(' ', $rodape))->toMatch('/^Emitido em \d\d\/\d\d\/\d{4} às \d\d:\d\d Página '.($i + 1).' de '.$paginas->length.'$/u');
    }
    expect($fora)->toBe([]);

    return array_map(static fn ($pagina) => (string) preg_replace('/\s+/u', ' ', $pagina), explode("\f", rtrim(textoExportacao($bytes), "\f")));
}

it('imprime 1.500 de 8.214 registros da trilha, com as faixas de recorte e os identificadores inteiros', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    [$dono, $colaborador] = contaComColaborador();
    $conta = AccountMember::where('user_id', $dono->id)->value('account_id');
    $agora = now()->startOfMinute();
    $linhas = [];
    foreach (range(1, 8214) as $i) {
        $barrado = in_array($i, [3, 40, 90, 600], true);
        $linhas[] = [
            'account_id' => $conta,
            'actor_user_id' => $i % 2 ? $dono->id : $colaborador->id,
            'acao' => $barrado ? TrilhaConta::NEGADO : ($i % 3 ? TrilhaConta::PAGINA : TrilhaConta::CONSUMO),
            'detalhes' => json_encode($i % 3 ? ['titulo' => 'Cliente Construtora Alfa LTDA, CNPJ 41.296.553/0001-10'] : ['descricao' => 'CND Federal', 'valor' => 0.4]),
            'ip' => $i % 7 ? '177.43.10.'.($i % 255) : '2804:14c:5b73:8d02:1c4f:9a2e:7b31:44d0',
            'created_at' => $agora->copy()->subMinutes(10 * $i),
        ];
    }
    foreach (array_chunk($linhas, 1000) as $lote) {
        AccountActivityLog::insert($lote);
    }

    $resposta = $this->actingAs($dono)->get('/app/perfil/equipe/atividade/exportar/pdf?janela=90')->assertOk();
    $paginas = paginasExportacao($resposta->getContent());
    $texto = implode("\n", $paginas);

    expect($paginas[0])->toContain('Trilha de Atividade', '8.214 Registros', 'Recortado', 'Aqui vão os 1.500 mais recentes',
        'Pedem Atenção', '4 Barrados', 'Acesso Negado')
        ->and(substr_count($paginas[0], 'Acesso Negado'))->toBeGreaterThanOrEqual(4)
        ->and($texto)->toContain(', Continuação', 'Fim do Recorte.', 'Os 6.714 registros anteriores', 'Registros Neste PDF 1.500 de 8.214',
            '41.296.553/0001-10', 'Origem: 2804:14c:5b73:8d02:1c4f:9a2e:7b31:44d0', 'SHA-256')
        ->and($texto)->not->toContain('Plano gratuito');
})->group('pdf-pesado');

it('sai com um aviso quando o recorte não tem registro', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    [$dono] = contaComColaborador();
    $conta = AccountMember::where('user_id', $dono->id)->value('account_id');
    $query = AccountActivityLog::daConta($conta)->where('acao', 'nada');

    $resposta = (new App\Services\Accounts\Export\TrilhaExportBuilder)->pdf($query, 'vazio.pdf', 'Conta Trilha',
        ['membro' => null, 'grupo' => null, 'janela' => 30, 'desde' => now()->subDays(30)], null, 'Dono');
    $paginas = paginasExportacao($resposta->getContent());

    expect($paginas)->toHaveCount(1)
        ->and($paginas[0])->toContain('Nenhum Registro no Período', '0 Registros', 'Registros Neste PDF 0 de 0')
        ->and($paginas[0])->not->toContain('Recortado', 'Pedem Atenção', 'Fim do Recorte');
});

it('lista os eventos de consentimento com a versão de cada termo', function () {
    $user = User::factory()->create(['name' => 'Titular', 'email' => 'titular@exemplo.com']);
    $servico = new ConsentLogService;
    $servico->registrar($user->id, ConsentLog::TIPO_TERMOS, ConsentLog::ACAO_ACEITE, valor: true, versao: '2.1', ip: '203.0.113.9', userAgent: 'Mozilla/5.0 Chrome/120');
    $servico->registrar($user->id, ConsentLog::TIPO_PRIVACIDADE, ConsentLog::ACAO_ACEITE, valor: true, versao: '1.4', ip: '203.0.113.9');
    $servico->registrar($user->id, ConsentLog::TIPO_MARKETING, ConsentLog::ACAO_REVOGACAO, valor: false, ip: '2804:14c:5b73:8d02:1c4f:9a2e:7b31:44d0');

    $resposta = $this->actingAs($user)->get('/app/privacidade/exportar-pdf')->assertOk();
    $texto = implode("\n", paginasExportacao($resposta->getContent()));

    expect($texto)->toContain('3 Eventos', 'Aceite, Termos de Uso', 'Versão 2.1', 'Aceite, Política de Privacidade', 'Versão 1.4',
        'Revogação, Comunicações de Marketing', 'Pedem Atenção', 'Situação Vigente', 'titular@exemplo.com',
        'Origem: 2804:14c:5b73:8d02:1c4f:9a2e:7b31:44d0', 'Eventos Neste PDF 3 de 3')
        ->and($texto)->not->toContain('Recortado');
});

it('exporta os alertas sem o texto fiscal', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Cliente Alfa', 'is_empresa_propria' => true]);
    foreach (['alta', 'alta', 'media'] as $i => $severidade) {
        Alerta::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo' => 'certidao_positiva', 'categoria' => 'compliance',
            'severidade' => $severidade, 'titulo' => 'Certidão positiva no TJSP '.$i, 'descricao' => 'Ação de cobrança contra o CNPJ 11.222.333/0001-81',
            'status' => 'ativo', 'valor_risco' => 98765.43, 'hash' => hash('sha256', 'pdf'.$i)]);
    }

    $resposta = $this->actingAs($user)->get('/app/alertas/exportar-pdf')->assertOk();
    $texto = implode("\n", paginasExportacao($resposta->getContent()));

    expect($texto)->toContain('Alertas Ativos', '3 Alertas', 'Certidão Positiva no TJSP', '11.222.333/0001-81', '2 Alertas de Severidade Alta')
        ->and(mb_strtolower($texto))->not->toContain('fiscal')
        ->and($texto)->not->toContain('98.765,43', 'Em Risco');
});

it('mostra o acervo de um alvo numa linha do tempo', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Pessoa Demonstrativa', 'tipo_pessoa' => 'PF', 'documento' => '52998224725']);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 3.60, 'fontes_selecionadas' => ['pesquisa_previa_bens']]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'status' => 'sucesso', 'consultado_em' => '2026-10-14 10:00:00', 'resultado_dados' => []]);
    foreach (range(1, 3) as $n) {
        BemEncontrado::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => BemEncontrado::ALVO_CLIENTE,
            'alvo_documento' => $cliente->documento, 'tipo' => Bem::TIPO_IMOVEL_URBANO, 'identificador' => 'Matrícula DEMO-000'.$n,
            'descricao' => 'Imóvel demonstrativo', 'confianca' => 'INDICIO', 'fonte' => 'pesquisa_previa_bens', 'consultado_em' => '2026-10-14 10:00:00']);
    }
    $this->actingAs($user);

    $pdf = app(RelatorioAcervo::class)->pdfDoAlvo($user, $cliente->documento, $cliente->nome);
    $texto = implode("\n", paginasExportacao($pdf));

    expect($texto)->toContain('Pessoa Demonstrativa', '529.982.247-25', 'Localizou', 'DEMO-0003', 'DEMO-0001')
        ->and($texto)->not->toContain('Recortado');
});

it('imprime 120 andamentos do processo agrupados por dia, sem upsell e com a ressalva', function () {
    $user = User::factory()->create();
    $processo = Processo::create(['user_id' => $user->id, 'numero_cnj' => '00419136220068260224', 'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26', 'classe' => 'Execução Fiscal', 'foro' => 'Foro de Guarulhos', 'vara' => '1ª Vara de Execuções Fiscais',
        'primeira_vez_em' => now()->subYear(), 'valor_acao' => 15000, 'polos' => ['exeqte' => 'Municipalidade de Guarulhos', 'exectdo' => 'Acme Comércio Ltda'],
        'extras' => ['controle' => '2025/023962']]);
    foreach (range(1, 120) as $n) {
        $data = now()->subDays(intdiv($n, 2))->toDateString();
        ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => $data, 'tier' => 'RELEVANTE',
            'texto' => $n === 7 ? str_repeat('Vistos e examinados os autos deste processo. ', 30) : 'Juntada de petição número '.$n,
            'hash' => ProcessoMovimentacao::hashDe($data, 'mov'.$n)]);
    }

    $resposta = $this->actingAs($user)->get('/app/processos/'.$processo->id.'/relatorio.pdf')->assertOk();
    $paginas = paginasExportacao($resposta->getContent());
    $texto = implode("\n", $paginas);

    expect($paginas[0])->toContain('Relatório do Processo', '0041913-62.2006.8.26.0224', '1ª Vara de Execuções Fiscais', 'Valor da Causa R$ 15.000,00')
        ->and($texto)->toContain('Juntada de petição número 120', 'Juntada de petição número 1', ', Continuação', 'Vistos e examinados os autos',
            'Municipalidade de Guarulhos', '2025/023962', 'não constitui aviso oficial de prazo')
        ->and($texto)->not->toContain('Assine para ver', 'Ative o monitoramento', 'A trilha para aqui');
});
