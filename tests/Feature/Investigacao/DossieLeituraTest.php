<?php

use App\Models\AccountActivityLog;
use App\Models\BemEncontrado;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Investigacao\DossieCaso;
use App\Services\Investigacao\LeituraDoCaso;
use App\Support\Bem;
use App\Support\TrilhaConta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->caso = (require base_path('tests/Fixtures/pdf/dossie.php'))($this->user);
});

/** Acrescenta à leitura da matrícula 48.213 do fixture. */
function mudarLeitura(array $mudancas): void
{
    $m = MatriculaLeitura::firstOrFail();
    $m->update(['leitura' => $mudancas + $m->leitura]);
}

/** A matrícula segue (também) em nome do devedor. */
function devedorEhDono(array $mudancas = []): void
{
    mudarLeitura($mudancas + ['proprietarios_atuais' => [['nome' => 'MARINA ALBUQUERQUE TELES', 'documento' => '123.456.789-09', 'ato' => 'R.1']]]);
}

function pecasDoCaso($caso): array
{
    return app(DossieCaso::class)->leitura($caso);
}

function resultadoRaiz(array $dados): void
{
    $base = ConsultaResultado::firstOrFail();
    ConsultaResultado::create(['consulta_lote_id' => $base->consulta_lote_id, 'alvo_documento' => '12345678909',
        'status' => 'concluido', 'consultado_em' => now(), 'resultado_dados' => $dados]);
}

it('põe o ônus vigente da matrícula lida no que pede atenção, com a prova da leitura', function () {
    devedorEhDono(['onus_vigentes' => [
        ['ato' => 'R.5', 'tipo' => 'hipoteca', 'data' => '10/01/2020'],
        ['ato' => 'R.6', 'tipo' => 'alienacao_fiduciaria', 'data' => '11/01/2020'],
    ]]);

    $atencao = collect(pecasDoCaso($this->caso)['atencao']);
    $hipoteca = $atencao->firstWhere('selo', 'Hipoteca');

    expect($hipoteca['titulo'])->toBe('O Imóvel 48.213 Tem Hipoteca')
        ->and($hipoteca['tom'])->toBe('alerta')
        ->and($hipoteca['detalhe'])->toContain('Matrícula 48.213', 'R.5')
        ->and($hipoteca['anexo'])->toEndWith(':registradores_matricula')
        ->and($atencao->pluck('titulo'))->toContain('O Imóvel 48.213 Tem Alienação Fiduciária');
});

it('avisa a venda depois da penhora como restrição, antes dos alertas e das informações', function () {
    mudarLeitura(['onus_vigentes' => [['ato' => 'R.2', 'tipo' => 'penhora', 'data' => '10/01/2026']]]);

    $atencao = collect(pecasDoCaso($this->caso)['atencao']);
    $venda = $atencao->firstWhere('titulo', 'Imóvel Saiu do Nome Dele Depois da Penhora');

    expect($venda['tom'])->toBe('restricao')
        ->and($venda['detalhe'])->toContain('Matrícula 48.213', 'R.3', 'R.2')
        ->and($venda['anexo'])->toEndWith(':registradores_matricula');
    $ordem = $atencao->map(fn ($i) => ['restricao' => 0, 'alerta' => 1, 'info' => 2][$i['tom']])->all();
    expect($ordem)->toBe(collect($ordem)->sort()->values()->all());
});

it('mantém duas constrições datadas com o mesmo identificador de ato', function () {
    mudarLeitura(['onus_vigentes' => [
        ['ato' => 'R.2', 'tipo' => 'penhora', 'data' => '10/01/2026'],
        ['ato' => 'R.2', 'tipo' => 'arresto', 'data' => '15/01/2026'],
    ]]);

    expect(array_column(pecasDoCaso($this->caso)['atencao'], 'titulo'))->toContain(
        'Imóvel Saiu do Nome Dele Depois da Penhora',
        'Imóvel Saiu do Nome Dele Depois do Arresto',
    );
});

it('mantém a transferência como histórica se o devedor adquiriu o imóvel de novo', function () {
    $cadeia = MatriculaLeitura::firstOrFail()->leitura['cadeia'];
    $cadeia[] = ['ato' => 'R.4', 'forma' => 'compra_e_venda', 'data' => '20/05/2026',
        'adquirentes' => [['nome' => 'MARINA ALBUQUERQUE TELES', 'documento' => '123.456.789-09']]];
    devedorEhDono(['cadeia' => $cadeia]);

    $pecas = pecasDoCaso($this->caso);
    expect($pecas['transferencias'][0]['frase'])->toStartWith('Matrícula 48.213 doada')
        ->and($pecas['transferencias'][0]['recomprou'])->toBeTrue()
        ->and(collect($pecas['bens']['lista'])->firstWhere('bem', '48.213')['grupo'])->toBe('em_nome');
});

it('diz para quem da família o imóvel foi, na atenção e na linha', function () {
    $pecas = pecasDoCaso($this->caso);
    $frase = 'Matrícula 48.213 doada para João Teles, cônjuge';

    expect(collect($pecas['atencao'])->pluck('titulo'))->toContain($frase)
        ->and(collect($pecas['linha'])->pluck('titulo'))->toContain($frase);
});

it('mantém o texto de sempre quando quem recebeu está fora do caso', function () {
    $cadeia = MatriculaLeitura::firstOrFail()->leitura['cadeia'];
    $cadeia[0]['adquirentes'] = [['nome' => 'PEDRO DE FORA', 'documento' => '111.444.777-35']];
    mudarLeitura(['cadeia' => $cadeia]);
    $pecas = pecasDoCaso($this->caso);

    expect(collect($pecas['atencao'])->pluck('titulo'))->toContain('Imóvel Transferido Depois da Ação')
        ->and(collect($pecas['linha'])->pluck('titulo'))->toContain('Doação da Matrícula 48.213 para Pedro de Fora');
});

it('separa o que está em nome dele, o que saiu e o que é de outros no caso', function () {
    BemEncontrado::create(['user_id' => $this->user->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '12345678909', 'tipo' => Bem::TIPO_VEICULO,
        'identificador' => 'ABC1D23', 'vinculo' => Bem::VINCULO_EX_PROPRIETARIO, 'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'FIAT/UNO', 'fonte' => 'historico_veicular', 'consultado_em' => now(), 'detalhes' => []]);

    $pecas = pecasDoCaso($this->caso);
    $grupos = collect($pecas['bens']['lista'])->groupBy('grupo')->map(fn ($g) => $g->pluck('bem')->sort()->values()->all());

    // 48.213 aparece uma vez só, como saída: a doação lida na matrícula vence a pesquisa de imóveis.
    expect($grupos->all())->toEqual(['em_nome' => ['51.904', 'FTR4E21'], 'saiu' => ['ABC1D23', 'Matrícula 48.213'], 'outros' => ['12.880']])
        ->and($pecas['bens']['imoveis'])->toBe(1)
        ->and($pecas['bens']['veiculos'])->toBe(1)
        ->and($pecas['bens']['saiu'])->toBe(2)
        ->and($pecas['bens']['resumo'][0])->toMatchArray(['total' => 2, 'detalhe' => '1 em Nome Dele, 1 Saiu do Nome Dele, 1 de Outros no Caso'])
        ->and($pecas['bens']['resumo'][1])->toMatchArray(['total' => 1, 'detalhe' => '1 em Nome Dele, 1 Saiu do Nome Dele'])
        ->and(collect($pecas['respostas'])->firstWhere('familia', 'bens')['fato'])->toBe('1 Imóvel e 1 Veículo');

    // O PDF continua listando só o devedor.
    $dados = app(DossieCaso::class)->montar($this->caso);
    expect(collect($dados['bens']['lista'])->pluck('bem'))->not->toContain('12.880')
        ->and(collect($dados['fatos'])->pluck('texto')->implode(' '))->not->toContain('12.880');
});

it('reconhece a família rural pelas chaves da tela', function () {
    foreach (['sigef_parcelas', 'sigef_detalhes_parcela', 'car_imovel', 'car_demonstrativo', 'sncr_ccir', 'cafir_imovel'] as $chave) {
        expect(DossieCaso::familia($chave))->toBe('rural');
    }
    expect(DossieCaso::familia('pesquisa_previa_bens'))->toBe('bens');
});

it('responde se tem imóvel rural pelo cadastro e pelo SIGEF', function () {
    $resposta = fn () => (new ReflectionMethod(DossieCaso::class, 'resposta'))->invoke(app(DossieCaso::class), 'rural',
        ...(function () {
            $p = pecasDoCaso($this->caso);

            return [$p['raiz'], $p['blocos'][$p['raiz']['documento']], $p['bens'], $p['transferencias']];
        })->call($this));

    expect($resposta())->toMatchArray(['titulo' => 'Imóvel Rural', 'pergunta' => 'Tem imóvel rural?', 'icone' => 'mapa', 'fato' => 'Não Consultado']);

    resultadoRaiz(['sigef_parcelas' => ['status' => 'Negativa', 'total_registros' => 0, 'parcelas' => []]]);
    expect($resposta())->toMatchArray(['fato' => 'Nenhum Imóvel Rural', 'selo' => 'Não Encontrado', 'tom' => 'neutro']);

    resultadoRaiz(['sigef_parcelas' => ['status' => 'Positiva', 'total_registros' => 2, 'parcelas' => [['nome' => 'Sítio Boa Vista'], ['nome' => 'Fazenda do Lago']]]]);
    expect($resposta())->toMatchArray(['fato' => '2 Imóveis Rurais', 'selo' => 'Encontrado', 'tom' => 'info']);

    resultadoRaiz(['car_imovel' => ['identificadores' => ['car' => 'SP-1'], 'dados' => ['municipio' => 'Itatiba']]]);
    expect($resposta()['fato'])->toBe('1 no Cadastro Rural e 2 no SIGEF');
});

it('pergunta do imóvel rural entra quando o caso sem motivo consultou a família', function () {
    $this->caso->update(['finalidade_lgpd' => null]);
    resultadoRaiz(['sigef_parcelas' => ['status' => 'Positiva', 'total_registros' => 1, 'parcelas' => [['nome' => 'Sítio']]]]);

    expect(pecasDoCaso($this->caso)['familias'])->toContain('rural');
});

it('imprime o ônus, a venda depois da penhora e o imóvel rural no PDF', function () {
    $this->caso->update(['finalidade_lgpd' => null]);
    mudarLeitura(['onus_vigentes' => [['ato' => 'R.2', 'tipo' => 'penhora', 'data' => '10/01/2026']]]);
    resultadoRaiz(['sigef_parcelas' => ['status' => 'Positiva', 'total_registros' => 1, 'parcelas' => [['nome' => 'Sítio']]]]);

    $dossie = app(DossieCaso::class);
    $pdf = $dossie->pdf($dossie->montar($this->caso));
    $texto = (new Symfony\Component\Process\Process(['pdftotext', '-raw', '-', '-']))->setInput($pdf)->mustRun()->getOutput();

    expect(preg_replace('/\s+/u', ' ', $texto))->toContain('Imóvel Saiu do Nome Dele Depois da Penhora', 'Imóvel Rural', '1 Imóvel Rural');
});

it('não tira do nome dele o imóvel de que ele ainda é dono', function () {
    devedorEhDono(['onus_vigentes' => [['ato' => 'R.2', 'tipo' => 'penhora', 'data' => '10/01/2026']]]);

    $pecas = pecasDoCaso($this->caso);
    $bens = collect($pecas['bens']['lista']);
    $titulos = collect($pecas['atencao'])->pluck('titulo');

    expect($bens->where('grupo', 'saiu')->all())->toBe([])
        ->and($bens->where('grupo', 'em_nome')->pluck('bem'))->toContain('48.213')
        ->and($pecas['bens']['saiu'])->toBe(0)
        ->and($pecas['bens']['imoveis'])->toBe(2)
        // A venda de uma parte depois da penhora continua avisada, sem dizer que o imóvel saiu.
        ->and($titulos)->toContain('Imóvel Transferido Depois da Penhora', 'O Imóvel 48.213 Tem Penhora')
        ->not->toContain('Imóvel Saiu do Nome Dele Depois da Penhora');
});

it('não atribui a ele o ônus do comprador nem a venda entre terceiros', function () {
    $cadeia = MatriculaLeitura::firstOrFail()->leitura['cadeia'];
    $cadeia[] = ['ato' => 'R.1', 'data' => '01/03/2010', 'forma' => 'compra_e_venda',
        'transmitentes' => [['nome' => 'PEDRO DE FORA', 'documento' => '111.444.777-35']],
        'adquirentes' => [['nome' => 'MARINA ALBUQUERQUE TELES', 'documento' => '123.456.789-09']]];
    mudarLeitura(['cadeia' => $cadeia,
        'onus_vigentes' => [['ato' => 'R.4', 'tipo' => 'hipoteca', 'data' => '01/05/2026']],
        'onus_cancelados' => [['ato' => 'R.0', 'tipo' => 'penhora', 'data' => '01/01/2009', 'data_cancelamento' => '01/01/2011']]]);

    $titulos = collect(pecasDoCaso($this->caso)['atencao'])->pluck('titulo')->implode('|');

    expect($titulos)->not->toContain('Hipoteca', 'Depois da Penhora');
});

it('não quebra quando dois ônus têm o mesmo ato ou ato vazio', function (string $ato) {
    mudarLeitura(['onus_vigentes' => [
        ['ato' => $ato, 'tipo' => 'penhora', 'data' => '10/01/2026'],
        ['ato' => $ato, 'tipo' => 'hipoteca', 'data' => '11/01/2026'],
    ]]);

    expect(collect(pecasDoCaso($this->caso)['atencao'])->pluck('titulo'))->toContain('Imóvel Saiu do Nome Dele Depois da Penhora');
})->with(['R.2', '']);

it('não chama de dele o bem que saiu, no PDF e nos fatos da IA', function () {
    $dossie = app(DossieCaso::class);
    $dados = $dossie->montar($this->caso);
    $texto = (new Symfony\Component\Process\Process(['pdftotext', '-raw', '-', '-']))->setInput($dossie->pdf($dados))->mustRun()->getOutput();
    $fatos = collect($dados['fatos'])->pluck('texto');

    expect(preg_replace('/\s+/u', ' ', $texto))->toContain('Bens do Devedor e os Que Saíram do Nome Dele')
        ->and($fatos->first(fn ($f) => str_contains($f, 'Matrícula 48.213 ') && str_starts_with($f, 'Bem ')))->toStartWith('Bem que saiu do nome do devedor:')
        ->and($fatos->first(fn ($f) => str_contains($f, 'FTR4E21') && str_starts_with($f, 'Bem ')))->toStartWith('Bem do devedor:');
});

it('não quebra quando a constrição que repete o ato não tem data', function () {
    mudarLeitura(['onus_vigentes' => [
        ['ato' => '', 'tipo' => 'penhora', 'data' => '10/01/2026'],
        ['ato' => '', 'tipo' => 'arresto'],
    ]]);

    expect(collect(pecasDoCaso($this->caso)['atencao'])->pluck('titulo'))->toContain('Imóvel Saiu do Nome Dele Depois da Penhora');
});

it('diz que foi uma parte quando ele ainda é dono e quem comprou está no caso', function () {
    devedorEhDono();
    $pecas = pecasDoCaso($this->caso);
    $frase = 'Parte da Matrícula 48.213 doada para João Teles, cônjuge';

    expect(collect($pecas['atencao'])->pluck('titulo'))->toContain($frase)
        ->and(collect($pecas['linha'])->pluck('titulo'))->toContain($frase);
});

function resumoDoCaso($caso, ?string $vistoEm = null, ?array $valorDivida = null): array
{
    return app(LeituraDoCaso::class)->resumo($caso, $vistoEm, $valorDivida);
}

/** Valor de um número da conclusão pelo rótulo. */
function numeros(array $resumo): array
{
    return collect($resumo['conclusao']['numeros'])->mapWithKeys(fn ($n) => [$n['rotulo'] => $n['valor_completo'] ?? $n['valor']])->all();
}

/** A matrícula 51.904, lida, com o devedor como dono. */
function lerMatricula51904(array $onus = []): void
{
    $m = MatriculaLeitura::firstOrFail();
    MatriculaLeitura::create(['arquivo_sha256' => str_repeat('e', 64), 'leitura' => [
        'imovel' => ['matricula' => '51.904', 'cartorio' => '2º Registro de Imóveis de Campinas'],
        'proprietarios_atuais' => [['nome' => 'MARINA ALBUQUERQUE TELES', 'documento' => '123.456.789-09']],
        'onus_vigentes' => $onus, 'cadeia' => [],
    ]] + $m->only(['account_id', 'user_id', 'consulta_resultado_id', 'arquivo_path', 'status', 'origem']));
}

function chavesDe(array $item): array
{
    $chaves = array_keys($item);
    sort($chaves);

    return $chaves;
}

it('devolve o contrato inteiro da leitura da cobrança', function () {
    $r = resumoDoCaso($this->caso);

    expect(array_keys($r))->toBe(['motivo', 'motivo_livre', 'papel', 'raiz', 'pessoas', 'ultima_consulta', 'consultas', 'valor_divida',
        'conclusao', 'perguntas', 'mais_perguntas', 'linha', 'esperando', 'rastro', 'bens', 'sisbajud', 'provas'])
        ->and($r)->toMatchArray(['motivo' => 'Cobrança de Dívida', 'motivo_livre' => null, 'papel' => 'Devedor', 'pessoas' => 3, 'consultas' => 12, 'valor_divida' => null, 'sisbajud' => true])
        ->and($r['raiz'])->toBe(['nome' => 'Marina Albuquerque Teles', 'documento' => '12345678909', 'documento_formatado' => '123.456.789-09', 'tipo' => 'PF'])
        ->and($r['ultima_consulta'])->toMatch('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#')
        ->and($r['conclusao']['tipo'])->toBe('cobrar')
        ->and($r['conclusao']['titulo'])->toBe('O Que Dá Para Cobrar')
        ->and(chavesDe($r['conclusao']['itens'][0]))->toBe(['detalhe', 'detalhe_completo', 'icone', 'prova', 'selo', 'titulo', 'titulo_completo', 'tom'])
        ->and(array_column($r['perguntas'], 'familia'))->toBe(['localizar', 'bens', 'dividas', 'processos', 'vinculos', 'credito'])
        ->and(array_column($r['mais_perguntas'], 'familia'))->toBe(['rural', 'certidoes'])
        ->and(chavesDe($r['perguntas'][0]))->toBe(['alcance', 'consultado_em', 'consultas', 'detalhe', 'familia', 'fato', 'fato_completo', 'fonte', 'icone', 'indicio', 'novo', 'pergunta', 'prova', 'respondida', 'selo', 'sem_resposta', 'tom'])
        ->and(chavesDe($r['perguntas'][0]['consultas'][0]))->toBe(['data', 'estado', 'fonte', 'nome', 'nome_curto', 'prova'])
        ->and(chavesDe($r['linha']['eventos'][0]))->toBe(['data', 'fonte', 'fonte_completa', 'marca', 'prova', 'titulo', 'titulo_completo', 'tom'])
        ->and($r['mais_perguntas'][0])->toMatchArray(['respondida' => false, 'fonte' => null, 'consultado_em' => null, 'prova' => null, 'consultas' => []])
        ->and(json_encode($r, JSON_UNESCAPED_UNICODE))->not->toContain('—', ' · ');
});

it('na cobrança, pede o valor da dívida e mostra o informado', function () {
    $sem = resumoDoCaso($this->caso)['conclusao']['numeros'][0];
    expect($sem)->toBe(['rotulo' => 'Dívida a Recuperar', 'valor' => 'Informar', 'tom' => 'neutro', 'acao' => 'valor_divida']);

    $valor = ['centavos' => 5200000, 'por' => $this->user->id, 'em' => now()->toIso8601String()];
    $com = resumoDoCaso($this->caso, null, $valor);
    expect(numeros($com)['Dívida a Recuperar'])->toBe('R$ 52.000,00')
        ->and($com['valor_divida'])->toBe($valor)
        ->and(numeros($com)['Em Disputa'])->toBe('1 veículo com restrição e 1 que saiu do nome dele');
});

it('não chama de livre o imóvel sem leitura da matrícula, só o lido e sem ônus', function () {
    // A 51.904 está em nome dela, mas ninguém leu a matrícula.
    expect(resumoDoCaso($this->caso)['conclusao']['numeros'][1])->toMatchArray(['rotulo' => 'Bem Livre Achado', 'valor' => 'Nenhum', 'valor_completo' => 'Nenhum Até Agora', 'tom' => 'restricao']);

    lerMatricula51904();
    expect(resumoDoCaso($this->caso)['conclusao']['numeros'][1])->toMatchArray(['valor' => '1 Imóvel', 'tom' => 'ok']);
});

it('não chama de livre o imóvel com ônus e o conta em disputa', function () {
    lerMatricula51904([['ato' => 'R.5', 'tipo' => 'hipoteca', 'data' => '10/01/2020']]);
    $r = resumoDoCaso($this->caso);

    expect(numeros($r)['Bem Livre Achado'])->toBe('Nenhum Até Agora')
        ->and(numeros($r)['Em Disputa'])->toBe('1 imóvel com hipoteca, 1 veículo com restrição e 1 que saiu do nome dele')
        ->and(collect($r['bens']['em_nome'])->firstWhere('titulo', 'Matrícula 51.904')['selos'])->toContain(['texto' => 'Hipoteca Vigente', 'tom' => 'alerta']);
});

it('não chama de livre o veículo de base comercial', function () {
    $carro = BemEncontrado::where('identificador', 'FTR4E21')->firstOrFail();
    $carro->update(['detalhes' => []]);
    expect(numeros(resumoDoCaso($this->caso))['Bem Livre Achado'])->toBe('Nenhum Até Agora');

    $carro->update(['confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL]);
    expect(numeros(resumoDoCaso($this->caso))['Bem Livre Achado'])->toBe('1 Veículo');
});

it('para localizar a parte, diz onde citar', function () {
    $this->caso->update(['finalidade_lgpd' => 'Localizar Parte de Processo']);
    $r = resumoDoCaso($this->caso);

    expect($r['conclusao'])->toMatchArray(['tipo' => 'citar', 'titulo' => 'Onde Citar'])
        ->and(numeros($r))->toMatchArray(['Visto Lá Em' => '05/11/2026', 'Bases Que Confirmam' => '1'])
        ->and(numeros($r)['Endereço Mais Provável'])->toContain('Rua das Acácias')
        ->and($r['sisbajud'])->toBeFalse()
        ->and(array_column($r['perguntas'], 'familia'))->toBe(['localizar', 'processos', 'vinculos']);
});

it('na análise de risco, conta só o que a fonte respondeu', function () {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    $r = resumoDoCaso($this->caso);

    expect($r['conclusao'])->toMatchArray(['tipo' => 'risco', 'titulo' => 'Risco do Negócio'])
        ->and(numeros($r))->toBe(['Certidões Positivas' => 'Não Consultado', 'Processos Como Réu' => '2', 'Dívidas' => 'R$ 68.461,43'])
        ->and(array_column($r['perguntas'], 'familia'))->toBe(['certidoes', 'processos', 'dividas', 'credito']);

    resultadoRaiz(['cndt' => ['status' => 'Negativa', 'nada_consta' => true]]);
    expect(numeros(resumoDoCaso($this->caso))['Certidões Positivas'])->toBe('0');
});

it('com outro motivo, mostra o que achou e as perguntas consultadas', function () {
    $this->caso->update(['finalidade_lgpd' => 'Compra de um sítio']);
    $r = resumoDoCaso($this->caso);

    expect($r)->toMatchArray(['motivo' => 'Outro Motivo', 'motivo_livre' => 'Compra de um sítio', 'papel' => 'Alvo'])
        ->and($r['conclusao'])->toMatchArray(['tipo' => 'achamos', 'titulo' => 'O Que Achamos', 'numeros' => []])
        ->and($r['conclusao']['itens'])->not->toBe([])
        ->and(array_column($r['perguntas'], 'familia'))->toBe(['localizar', 'bens', 'dividas', 'processos', 'vinculos', 'credito']);
});

it('sem consulta nenhuma do devedor, manda começar', function () {
    $caso = $this->caso->replicate()->fill(['alvo_documento' => '11144477735', 'alvo_nome' => 'PEDRO NOVO']);
    $caso->save();
    $r = resumoDoCaso($caso);

    expect($r['conclusao'])->toBe(['tipo' => 'comece', 'titulo' => 'Comece Por Aqui', 'numeros' => [], 'itens' => []])
        ->and(collect($r['perguntas'])->pluck('respondida')->unique()->all())->toBe([false])
        ->and($r['ultima_consulta'])->toBeNull()
        ->and($r['linha'])->toBe(['eventos' => [], 'total' => 0]);
});

it('diz que só o estado de SP foi pesquisado, e quantos quando há mais', function () {
    $alcance = fn () => collect(resumoDoCaso($this->caso)['perguntas'])->firstWhere('familia', 'bens')['alcance'];
    expect($alcance())->toBe(['texto' => 'Só o estado de SP foi pesquisado.', 'familia' => 'bens']);

    resultadoRaiz(['pesquisa_previa_bens' => ['ufs_pesquisadas' => ['MG'], 'imoveis' => []]]);
    expect($alcance()['texto'])->toBe('Só 2 estados foram pesquisados.');

    $consulta = ['consulta_lote_id' => ConsultaResultado::firstOrFail()->consulta_lote_id,
        'alvo_documento' => $this->caso->alvo_documento, 'resultado_dados' => '{}',
        'status' => 'concluido', 'consultado_em' => now()->addSecond()];
    ConsultaResultado::query()->insert(array_fill(0, 400, $consulta));
    expect($alcance()['texto'])->toBe('Só 2 estados foram pesquisados.');

    resultadoRaiz(['pesquisa_previa_bens' => ['ufs_pesquisadas' => ['SP', 'MG', 'PR'], 'imoveis' => []]]);
    expect($alcance()['texto'])->toBe('Só 3 estados foram pesquisados.');
});

it('marca como novo só o que chegou depois do visto de quem lê', function () {
    $novos = fn (?string $visto) => collect(resumoDoCaso($this->caso, $visto)['perguntas'])->pluck('novo', 'familia');

    expect($novos(null)->filter()->all())->toBe([])
        ->and($novos(now()->subHours(3)->setTimezone('America/Sao_Paulo')->toIso8601String())['localizar'])->toBeTrue()
        ->and($novos(now()->setTimezone('America/Sao_Paulo')->toIso8601String())->filter()->all())->toBe([]);
});

it('conta todos os fatos da linha e mantém execução e transferência no corte', function () {
    resultadoRaiz(['protestos' => ['registros' => array_map(fn ($d) => ['data_protesto' => "2025-0{$d}-10", 'valor_protestado' => 100 * $d], range(1, 6))]]);
    $r = resumoDoCaso($this->caso);
    $inteira = app(LeituraDoCaso::class)->linhaInteira($this->caso);
    $titulos = implode('|', array_column($r['linha']['eventos'], 'titulo_completo'));

    expect($r['linha']['eventos'])->toHaveCount(5)
        ->and($r['linha']['total'])->toBeGreaterThan(5)
        ->and($inteira['total'])->toBe($r['linha']['total'])
        ->and($inteira['eventos'])->toHaveCount($inteira['total'])
        ->and(implode('|', array_column($inteira['eventos'], 'titulo')))->toContain('Protesto de R$ 600,00')
        ->and($titulos)->toContain('Distribuída', 'Matrícula 48.213')
        ->and(collect($r['linha']['eventos'])->firstWhere('tom', 'alerta')['marca'])->toBe('100 Dias Depois da Execução');
});

it('entrega os bens em três grupos com os selos', function () {
    BemEncontrado::where('identificador', 'FTR4E21')->firstOrFail()->update(['detalhes' => ['restricoes' => 'Alienação Fiduciária', 'valor_fipe' => 98500]]);
    $bens = resumoDoCaso($this->caso)['bens'];

    expect(array_column($bens['em_nome'], 'titulo'))->toEqualCanonicalizing(['Matrícula 51.904', 'VW/T-CROSS 2022'])
        ->and(array_column($bens['saiu'], 'titulo'))->toBe(['Matrícula 48.213'])
        ->and(array_column($bens['outros'], 'titulo'))->toBe(['Matrícula 12.880'])
        ->and($bens['saiu'][0])->toMatchArray(['selos' => [['texto' => 'Após a Ação', 'tom' => 'alerta']], 'detalhe' => 'Doação em 12/04/2026', 'indicio' => false])
        ->and($bens['saiu'][0]['prova'])->toEndWith(':registradores_matricula')
        ->and($bens['saiu'][0]['fonte'])->toBe(App\Support\NomeFonte::de('registradores_matricula'))
        ->and($bens['saiu'][0]['data'])->toBe(App\Support\HoraBr::de(ConsultaResultado::findOrFail(MatriculaLeitura::firstOrFail()->consulta_resultado_id)->consultado_em, 'd/m/Y'))
        ->and($bens['outros'][0]['detalhe'])->toStartWith('De REDE PRADO')
        ->and($bens['outros'][0]['selos'])->toBe([['texto' => 'Registro Oficial', 'tom' => 'info']]);
    $carro = collect($bens['em_nome'])->firstWhere('tipo', 'veiculo');
    expect($carro['indicio'])->toBeTrue()
        ->and($carro['detalhe'])->toBe('Placa FTR4E21')
        ->and(array_column($carro['selos'], 'texto'))->toBe(['Indício', 'Alienação Fiduciária', 'FIPE R$ 98.500,00']);
});

it('lista o que ainda está na origem para as pessoas do caso', function () {
    CertidaoPedido::create(['user_id' => $this->user->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '12345678909', 'tipo' => 'certidao_trf',
        'entrega' => 'email', 'estado' => CertidaoPedido::SOLICITADA, 'solicitado_em' => '2026-12-20 13:30:00']);
    foreach ([['98765432100', 'MG', PesquisaPreviaPedido::PAGO], ['12345678909', 'SP', PesquisaPreviaPedido::RESPONDIDO]] as [$doc, $uf, $estado]) {
        PesquisaPreviaPedido::create(['user_id' => $this->user->id, 'documento' => $doc, 'uf' => $uf, 'estado' => $estado]);
    }

    $esperando = resumoDoCaso($this->caso)['esperando'];

    expect($esperando)->toHaveCount(2)
        ->and($esperando[0])->toMatchArray(['desde' => '20/12/2026 10:30', 'detalhe_completo' => 'Pedido para Marina Albuquerque Teles. Avisamos quando chegar.'])
        ->and($esperando[1]['titulo'])->toBe('Pesquisa Prévia de Imóveis em MG');
});

it('não diz que ele não é réu quando o papel não veio ou há processo fora da lista', function (array $bloco, string $valor, string $tom) {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    resultadoRaiz(['processos' => $bloco]);

    expect(resumoDoCaso($this->caso)['conclusao']['numeros'][1])->toMatchArray(['rotulo' => 'Processos Como Réu', 'valor' => $valor === 'Papel Não Informado' ? 'Papel Desconhecido' : $valor, 'tom' => $tom]);
})->with([
    'sem papel' => [['registros' => [['processo' => '1', 'tribunal' => 'TJSP']]], 'Papel Não Informado', 'neutro'],
    'só o total' => [['total_registros' => 3], 'Papel Não Informado', 'neutro'],
    'encontrado sem lista' => [['status' => 'Positiva'], 'Papel Não Informado', 'neutro'],
    'autor com páginas a mais' => [['registros' => [['processo' => '1', 'polo' => 'Ativo']], 'total_registros' => 5], 'Papel Não Informado', 'neutro'],
    'réu com páginas a mais' => [['registros' => [['processo' => '1', 'polo' => 'Passivo']], 'total_registros' => 5], '1 ou Mais', 'restricao'],
    'só autor' => [['registros' => [['processo' => '1', 'polo' => 'Autor']]], '0', 'ok'],
]);

it('preserva o papel conhecido quando outra fonte omite o papel do mesmo processo', function () {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    resultadoRaiz([
        'processos' => ['registros' => [['processo' => '1', 'tribunal' => 'TJSP', 'polo' => 'Autor']]],
        'processos_tjsp' => ['registros' => [['processo' => '1', 'tribunal' => 'TJSP']]],
    ]);

    expect(resumoDoCaso($this->caso)['conclusao']['numeros'][1])->toMatchArray([
        'rotulo' => 'Processos Como Réu', 'valor' => '0', 'tom' => 'ok',
    ]);
});

it('na citação sem consulta de localização, diz que não consultou', function () {
    $this->caso->update(['finalidade_lgpd' => 'Localizar Parte de Processo']);
    ConsultaResultado::all()->filter(fn ($r) => array_intersect(['cadastro_quod', 'investigativa_cpf'], array_keys((array) $r->resultado_dados)) !== [])
        ->each->delete();

    expect(resumoDoCaso($this->caso)['conclusao']['numeros'])
        ->toBe([['rotulo' => 'Endereço Mais Provável', 'valor' => 'Não Consultado', 'tom' => 'neutro', 'acao' => null]]);
});

it('só chama de livre o veículo do cadastro em situação normal', function (?string $situacao, bool $livre) {
    BemEncontrado::where('identificador', 'FTR4E21')->firstOrFail()
        ->update(['confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL, 'detalhes' => ['situacao_veiculo' => $situacao]]);
    $r = resumoDoCaso($this->caso);
    $selos = array_column(collect($r['bens']['em_nome'])->firstWhere('tipo', 'veiculo')['selos'], 'texto');

    expect(numeros($r)['Bem Livre Achado'])->toBe($livre ? '1 Veículo' : 'Nenhum Até Agora')
        ->and($selos)->toHaveCount($livre ? 1 : 2);
})->with([
    'vazia' => [null, true], 'enum' => ['EM_CIRCULACAO', true], 'legível' => ['Em circulação', true], 'sem restrição' => ['SEM RESTRIÇÃO', true],
    'baixado' => ['BAIXADO', false], 'roubo' => ['ROUBO_FURTO', false],
]);

it('entrega o texto inteiro à gaveta e conserva as versões curtas da tela', function () {
    $longo = 'Rua Professora Maria de Lourdes Albuquerque Vasconcelos Sobrinho';
    resultadoRaiz(['cadastro_quod' => ['registros' => [['tipo' => 'Endereço', 'contato' => $longo.', 120', 'visto_em' => '05/11/2026']]],
        'participacao_societaria' => ['participacoes' => [['razao_social' => $longo.' LTDA', 'data_entrada' => '2019-05-02']]]]);
    $cadeia = MatriculaLeitura::firstOrFail()->leitura;
    $cadeia['imovel']['cartorio'] = $longo.' Registro de Imóveis';
    MatriculaLeitura::firstOrFail()->update(['leitura' => $cadeia]);

    $r = resumoDoCaso($this->caso);
    $inteira = app(LeituraDoCaso::class)->linhaInteira($this->caso);
    $onde = collect($r['perguntas'])->firstWhere('familia', 'localizar');

    expect($onde['fato'])->toBe('Endereço Localizado')
        ->and($onde['fato_completo'])->toContain('Vasconcelos Sobrinho')
        ->and(implode('|', array_column($inteira['eventos'], 'titulo')))->toContain('Vasconcelos Sobrinho')->not->toContain('...')
        ->and($r['bens']['saiu'][0]['onde'])->toBe($longo.' Registro de Imóveis')
        ->and($r['conclusao']['itens'][2]['detalhe_completo'])->toEndWith('Doação em 12/04/2026')
        ->and(json_encode($r, JSON_UNESCAPED_UNICODE))->not->toContain('...');

    $dados = app(DossieCaso::class)->montar($this->caso);
    expect(collect($dados['respostas'])->firstWhere('familia', 'localizar')['fato'])->toEndWith('...')
        ->and(collect($dados['bens']['lista'])->firstWhere('grupo', 'saiu')['onde'])->toEndWith('...')
        ->and(collect($dados['linha'])->pluck('titulo')->implode('|'))->toContain('...');
});

it('usa o bairro e a cidade sem perder o endereço ao abrir a pergunta', function () {
    $endereco = 'RUA PROFESSORA MARIA DE LOURDES, 120, CENTRO, CAMPINAS/SP';
    resultadoRaiz(['cadastro_quod' => ['registros' => [['tipo' => 'Endereço', 'contato' => $endereco, 'visto_em' => '05/11/2026']]]]);
    $onde = collect(resumoDoCaso($this->caso)['perguntas'])->firstWhere('familia', 'localizar');

    expect($onde['fato'])->toBe('Centro, Campinas/SP')
        ->and(mb_strtoupper($onde['fato_completo']))->toContain('RUA PROFESSORA MARIA DE LOURDES');
});

it('com fonte sem resposta, o zero do risco não é verde', function () {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    ConsultaResultado::query()->delete();
    $lote = App\Models\ConsultaLote::firstOrFail();
    $gravar = fn (array $dados) => ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '12345678909',
        'status' => 'concluido', 'consultado_em' => now(), 'resultado_dados' => $dados]);
    $numeros = fn () => collect(resumoDoCaso($this->caso)['conclusao']['numeros'])->map(fn ($n) => [$n['valor'], $n['tom']])->all();

    $gravar(['cndt' => ['status' => 'Negativa', 'nada_consta' => true], 'processos' => ['status' => 'Negativa', 'nada_consta' => true],
        'protestos' => ['status' => 'Negativa', 'nada_consta' => true]]);
    expect($numeros())->toBe([['0', 'ok'], ['0', 'ok'], ['Nenhuma', 'ok']]);

    $gravar(['_fontes_erro' => ['cnd_federal' => 'fora', 'processos_tjsp' => 'fora', 'pgfn_devedores' => 'fora']]
        + ['cnd_federal' => [], 'processos_tjsp' => [], 'pgfn_devedores' => []]);
    expect($numeros())->toBe([['0', 'neutro'], ['0', 'neutro'], ['Nenhuma', 'neutro']]);
});

it('na citação com a localização sem resposta, não diz que não achou', function () {
    $this->caso->update(['finalidade_lgpd' => 'Localizar Parte de Processo']);
    ConsultaResultado::query()->delete();
    ConsultaResultado::create(['consulta_lote_id' => App\Models\ConsultaLote::firstOrFail()->id, 'alvo_documento' => '12345678909',
        'status' => 'concluido', 'consultado_em' => now(), 'resultado_dados' => ['_fontes_erro' => ['cadastro_quod' => 'fora'],
            'cndt' => ['status' => 'Negativa', 'nada_consta' => true]]]);
    $semResposta = [['rotulo' => 'Endereço Mais Provável', 'valor' => 'Sem Resposta', 'tom' => 'neutro', 'acao' => null]];
    expect(resumoDoCaso($this->caso)['conclusao']['numeros'])->toBe($semResposta);

    resultadoRaiz(['cadastro_quod' => ['status_consulta' => 'erro']]);
    expect(resumoDoCaso($this->caso)['conclusao']['numeros'])->toBe($semResposta);
});

it('marca no bem o que está livre, a matrícula lida e a data da consulta', function () {
    $em = fn () => collect(resumoDoCaso($this->caso)['bens']['em_nome'])->firstWhere('titulo', 'Matrícula 51.904');
    expect($em())->toMatchArray(['livre' => false, 'matricula_lida' => false]);

    lerMatricula51904();
    expect($em())->toMatchArray(['livre' => true, 'matricula_lida' => true]);

    expect(collect(pecasDoCaso($this->caso)['bens']['lista'])->pluck('consultado_em')->filter())->not->toBeEmpty();
});

it('não repete o ônus da mesma matrícula com o cartório escrito de outro jeito e vale a leitura mais nova', function () {
    lerMatricula51904([['ato' => 'R.5', 'tipo' => 'hipoteca', 'data' => '10/01/2020'], ['ato' => 'R.6', 'tipo' => 'penhora', 'data' => '11/01/2020']]);
    $velha = MatriculaLeitura::latest('id')->firstOrFail();
    MatriculaLeitura::create(['arquivo_sha256' => str_repeat('f', 64), 'leitura' => [
        'imovel' => ['matricula' => '51904', 'cartorio' => '02º - CAMPINAS - SP'],
        'onus_vigentes' => [['ato' => 'R.5', 'tipo' => 'hipoteca', 'data' => '10/01/2020']],
    ] + $velha->leitura] + $velha->only(['account_id', 'user_id', 'consulta_resultado_id', 'arquivo_path', 'status', 'origem']));
    $r = resumoDoCaso($this->caso);
    $titulos = collect($r['conclusao']['itens'])->pluck('titulo_completo');

    expect($titulos->filter(fn ($t) => $t === 'O Imóvel 51904 Tem Hipoteca'))->toHaveCount(1)
        ->and($titulos->implode('|'))->not->toContain('O Imóvel 51.904 Tem', 'Tem Penhora')
        ->and(numeros($r)['Em Disputa'])->toStartWith('1 imóvel com hipoteca');
});

it('leva falhas com e sem bloco para as duas listas de perguntas e para as respostas do PDF', function () {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    ConsultaResultado::query()->where('alvo_documento', $this->caso->alvo_documento)->update(['resultado_dados' => '{}']);
    resultadoRaiz([
        'pgfn_devedores' => ['status' => 'Negativa'],
        'cnd_federal' => ['status_consulta' => 'timeout'],
        '_fontes_erro' => ['protesto_nacional' => 'timeout', 'cadastro_quod' => 'timeout'],
    ]);
    $leitura = app(App\Services\Investigacao\LeituraDoCaso::class)->resumo($this->caso);
    $perguntas = collect($leitura['perguntas'])->keyBy('familia');
    $outras = collect($leitura['mais_perguntas'])->keyBy('familia');
    expect($perguntas['dividas']['fato'])->toBe('1 Fonte')
        ->and($perguntas['dividas']['fato_completo'])->toBe('Sem Resposta de 1 Fonte')
        ->and($perguntas['certidoes']['tom'])->toBe('neutro')
        ->and($outras['localizar']['fato'])->toBe('1 Fonte')
        ->and($outras['localizar']['consultas'][0]['fonte'])->toBe('cadastro_quod');

    $dossie = app(App\Services\Investigacao\DossieCaso::class);
    $respostas = collect($dossie->leitura($this->caso)['respostas'])->keyBy('familia');
    expect($respostas['dividas']['fato'])->toBe('Sem Resposta de 1 Fonte')
        ->and($respostas['certidoes']['fato'])->toBe('Sem Resposta de 1 Fonte');

    resultadoRaiz(['pgfn_devedores' => ['status' => 'Positiva', 'total_registros' => 1]]);
    $resposta = collect($dossie->leitura($this->caso)['respostas'])->firstWhere('familia', 'dividas');
    expect($resposta['fato'])->toBe('Há Dívida Ativa')
        ->and($resposta['detalhe'])->toContain('1 Fonte Sem Resposta');
});

it('gera a leitura legível com nomes longos, doze processos, seis bens e cinco UFs', function () {
    $nome = 'João Augusto Albuquerque Rodrigues de Vasconcellos e Monteiro de Alcântara';
    $empresa = 'HORIZONTE ADMINISTRAÇÃO INTERNACIONAL DE ATIVOS IMOBILIÁRIOS E PARTICIPAÇÕES LTDA';
    $endereco = 'Rua Professora Maria de Lourdes Albuquerque Vasconcelos Sobrinho, 120';
    $visto = now()->subMinutes(10)->toIso8601String();
    DB::table('investigacao_pessoa')->where('investigacao_id', $this->caso->id)
        ->update(['created_at' => now()->subDay()->setTimezone('America/Sao_Paulo')->toDateTimeString()]);
    DB::table('pessoas')->where('user_id', $this->user->id)->where('documento', '98765432100')->update(['nome' => $nome]);
    foreach (['51.904' => '53.177', 'FTR4E21' => 'FTR4E22'] as $original => $novo) {
        BemEncontrado::where('identificador', $original)->firstOrFail()
            ->replicate()->fill(['identificador' => $novo])->save();
    }
    $processos = array_map(fn ($i) => [
        'processo' => sprintf('100%04d-67.2026.8.26.0114', $i),
        'classe' => $i === 1 ? 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL DE CONTRATO DE GARANTIA DE ATIVOS IMOBILIÁRIOS' : 'AÇÃO DE COBRANÇA',
        'tribunal' => 'TJSP', 'polo' => 'Executada', 'situacao' => 'Ativo', 'distribuicao' => '2026-01-02',
    ], range(1, 12));
    ConsultaResultado::query()->where('alvo_documento', $this->caso->alvo_documento)
        ->whereNotNull('resultado_dados->processos')->update(['resultado_dados' => '{}']);
    resultadoRaiz([
        'cadastro_quod' => ['registros' => [['tipo' => 'Endereço', 'contato' => $endereco, 'visto_em' => '05/11/2026']]],
        'pesquisa_previa_bens' => ['ufs_pesquisadas' => ['SP', 'MG', 'RJ', 'PR', 'SC'], 'imoveis' => [
            ['matricula' => '51.904', 'cartorio' => '2º Registro de Imóveis de Campinas', 'cidade' => 'Campinas', 'uf' => 'SP'],
            ['matricula' => '53.177', 'cartorio' => '2º Registro de Imóveis de Campinas', 'cidade' => 'Campinas', 'uf' => 'SP'],
        ], 'ocorrencia' => true],
        'participacao_societaria' => ['participacoes' => [
            ['razao_social' => $empresa, 'cnpj' => '45987321000160', 'data_entrada' => '2026-12-15'],
            ['razao_social' => 'OUTRA PARTICIPAÇÃO EMPRESARIAL LTDA', 'data_entrada' => '2026-12-14'],
        ]],
        'sigef_parcelas' => ['registros' => [], 'total_registros' => 0],
        'cndt' => ['status_consulta' => 'timeout'],
        'cnd_federal' => ['status_consulta' => 'em_andamento'],
        'confirmacao_veicular' => ['status_consulta' => 'timeout'],
    ]);
    $this->travel(2)->seconds();
    resultadoRaiz(['busca_processual_nacional' => ['registros' => $processos, 'total_registros' => 12]]);
    $resultado = ConsultaResultado::query()->latest('id')->firstOrFail();
    $conta = app(App\Services\Accounts\AccountService::class)->ensureForOwner($this->user);
    $this->user->update(['name' => 'Ana', 'sobrenome' => 'Souza']);
    AccountActivityLog::create(['account_id' => $conta->account_id, 'actor_user_id' => $this->user->id,
        'acao' => TrilhaConta::CONSULTA_CRIADA, 'subject_type' => ConsultaLote::class, 'subject_id' => $resultado->consulta_lote_id]);
    CertidaoPedido::create(['user_id' => $this->user->id, 'alvo_tipo' => 'participante', 'alvo_documento' => $this->caso->alvo_documento,
        'tipo' => 'certidao_trf', 'entrega' => 'email', 'estado' => CertidaoPedido::SOLICITADA, 'solicitado_em' => now()]);

    $resumo = resumoDoCaso($this->caso, $visto, ['centavos' => 99_999_999_999_999, 'por' => $this->user->id, 'em' => now()->toIso8601String()]);
    $linhaInteira = app(LeituraDoCaso::class)->linhaInteira($this->caso);
    if (getenv('ESTUDIO_RESUMO_EXEMPLO')) {
        $fichas = DB::table('pessoas')->where('user_id', $this->user->id)->get(['id', 'nome', 'documento']);
        fwrite(STDOUT, 'RESUMO_JSON '.json_encode(compact('resumo', 'linhaInteira', 'fichas'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL);
    }

    $perguntas = collect([...$resumo['perguntas'], ...$resumo['mais_perguntas']])->keyBy('familia');
    expect($perguntas['processos']['fato'])->toBe('12 Processos Como Réu')
        ->and($perguntas['bens']['fato'])->toBe('2 Imóveis, 2 Veículos')
        ->and($perguntas['bens'])->toMatchArray(['novo' => true, 'sem_resposta' => 1])
        ->and($perguntas['bens']['alcance']['texto'])->toBe('Só 5 estados foram pesquisados.')
        ->and($perguntas['bens']['detalhe'])->not->toContain('Fonte Sem Resposta')
        ->and($perguntas['bens']['detalhe_completo'])->toContain('1 Fonte Sem Resposta')
        ->and($perguntas['localizar']['fato'])->toBe('Endereço Localizado')
        ->and($perguntas['localizar']['fato_completo'])->toContain($endereco)
        ->and(array_sum(array_map('count', $resumo['bens'])))->toBe(6)
        ->and($perguntas['vinculos']['fato'])->toBe('Sócio em 2 Empresas')
        ->and($perguntas['vinculos']['detalhe'])->toBe('')
        ->and($perguntas['vinculos']['nomes'])->toBe([$empresa, 'OUTRA PARTICIPAÇÃO EMPRESARIAL LTDA']);
    $conferir = function (?string $texto, int $limite): void {
        expect(mb_strlen($texto ?? ''))->toBeLessThanOrEqual($limite)
            ->and($texto ?? '')->not->toMatch('/…|\\.{3}|[•—·]|[,;:]$|\\s(?:e|de|do|da|dos|das|para|por|em|o|a|com)$/iu');
    };
    foreach (DossieCaso::FAMILIAS as $familia => [, $pergunta, $icone]) {
        $p = $perguntas[$familia];
        expect($p)->toMatchArray(compact('pergunta', 'icone'));
        $conferir($p['fato'], 30);
        $conferir($p['detalhe'], 38);
        $conferir($p['fonte'], 22);
        foreach ($p['consultas'] as $consulta) {
            $conferir($consulta['nome_curto'], 22);
        }
    }
    expect($perguntas['dividas']['detalhe'])->toBe('1 Protesto, em 19/08/2025')
        ->and($perguntas['localizar']['detalhe'])->toBe('Endereço Visto em 05/11/2026')
        ->and($perguntas['vinculos']['fonte'])->toBe('Receita Federal')
        ->and($resumo['rastro'][0]['autor'])->toBe('Ana Souza');

    foreach ($resumo['rastro'] as $registro) {
        $conferir($registro['titulo_curto'] ?? $registro['titulo'], 30);
        $conferir($registro['detalhe_curto'] ?? null, 38);
        $conferir($registro['autor'] ?? null, 16);
    }
    foreach ($resumo['bens'] as $grupo) {
        foreach ($grupo as $bem) {
            $conferir($bem['fonte_curta'], 22);
        }
    }
    foreach ($resumo['esperando'] as $pedido) {
        $conferir($pedido['titulo'], 32);
        $conferir($pedido['detalhe'], 38);
    }
    $numeros = $resumo['conclusao']['numeros'];
    expect($numeros[0]['valor'])->toBe('R$ 999.999.999.999,99')
        ->and($numeros[0])->not->toHaveKey('apoio');
    foreach (array_slice($numeros, 1) as $numero) {
        expect(mb_strlen($numero['valor']))->toBeLessThanOrEqual(18);
    }
    foreach ($resumo['conclusao']['itens'] as $item) {
        $conferir($item['titulo'], 30);
        $conferir($item['detalhe'], 38);
        expect($item['titulo'])->not->toBe($item['detalhe']);
    }
    foreach ($resumo['linha']['eventos'] as $evento) {
        $conferir($evento['titulo'], 32);
        $conferir($evento['fonte'], 22);
        expect($evento['titulo'])->not->toBeEmpty();
    }
    $execucao = collect($resumo['linha']['eventos'])->firstWhere('titulo', 'Execução Ajuizada');
    expect($execucao['fonte'])->toBe('TJSP')
        ->and($execucao['fonte_completa'])->toContain($processos[0]['processo']);
    expect($resumo['rastro'][0])->toMatchArray([
        'tipo' => 'consulta', 'titulo' => App\Support\NomeFonte::de('busca_processual_nacional'),
        'detalhe' => '12 Processos, 1 Execução', 'quem' => 'Ana Souza',
    ])->and(implode(' ', array_column($linhaInteira['eventos'], 'titulo')))->toContain($empresa)
        ->and(implode(' ', array_column(pecasDoCaso($this->caso)['fatosDaLinha'], 'titulo')))->toContain($empresa);
});

it('mostra o resultado de crédito na pergunta do Resumo do Caso', function (array $dados, string $fato, string $detalhe, string $selo, string $tom) {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    // A base do arquivo já traz um score: cada caso fica só com a resposta dele.
    ConsultaResultado::all()->each(fn ($r) => $r->update(['resultado_dados' => array_diff_key((array) $r->resultado_dados, ['credito_score_pf' => 1])]));
    resultadoRaiz($dados);
    $pergunta = collect(resumoDoCaso($this->caso)['perguntas'])->firstWhere('familia', 'credito');

    expect($pergunta)->toMatchArray(['fato' => $fato, 'selo' => $selo, 'tom' => $tom])
        ->and($pergunta['detalhe_completo'] ?? $pergunta['detalhe'])->toBe($detalhe);
})->with([
    'com dívida' => [['credito_score_pf' => [
        'status' => 'Positiva', 'total_registros' => 4, 'valor_total' => '63031,94', 'score' => 138,
        'registros' => array_map(fn ($credor) => ['informante' => $credor], ['FICTÍCIO A', 'FICTÍCIO A', 'FICTÍCIO B', 'FICTÍCIO C']),
    ]], 'R$ 63.031,94 em Negativações', '4 Registros em 3 Credores, Score 138', 'Consta', 'restricao'],
    'sem valor' => [['credito_score_pf' => ['status' => 'Positiva', 'total_registros' => 4]],
        '4 Negativações', '4 Registros', 'Consta', 'restricao'],
    'nada consta' => [['credito_score_pf' => ['status' => 'Negativa', 'total_registros' => 0, 'score' => 700]],
        'Sem Negativações', 'Score 700', 'Nada Consta', 'ok'],
    'não informado' => [['credito_score_pf' => ['status' => 'INDETERMINADO', 'score' => 138]],
        'Score 138', 'O bureau não informou as negativações', 'Encontrado', 'info'],
    'só protestos' => [['credito_score_pf' => ['status' => 'Positiva', 'total_registros' => 0, 'protestos_informados' => 3]],
        '3 Protestos Informados', '', 'Consta', 'restricao'],
    'só renda' => [['renda_presumida' => ['status' => 'Positiva', 'renda_presumida' => 'R$ 2.000,00']],
        'Renda Presumida', 'Renda Presumida de R$ 2.000,00 por Mês', 'Encontrado', 'info'],
]);
