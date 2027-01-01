<?php

use App\Models\BemEncontrado;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Investigacao\DossieCaso;
use App\Support\Bem;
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

it('leva falhas com e sem bloco para as respostas do PDF', function () {
    $this->caso->update(['finalidade_lgpd' => 'Análise de Risco']);
    ConsultaResultado::query()->where('alvo_documento', $this->caso->alvo_documento)->update(['resultado_dados' => '{}']);
    resultadoRaiz([
        'pgfn_devedores' => ['status' => 'Negativa'],
        'cnd_federal' => ['status_consulta' => 'timeout'],
        '_fontes_erro' => ['protesto_nacional' => 'timeout', 'cadastro_quod' => 'timeout'],
    ]);
    $dossie = app(App\Services\Investigacao\DossieCaso::class);
    $respostas = collect($dossie->leitura($this->caso)['respostas'])->keyBy('familia');
    expect($respostas['dividas']['fato'])->toBe('Sem Resposta de 1 Fonte')
        ->and($respostas['certidoes']['fato'])->toBe('Sem Resposta de 1 Fonte');

    resultadoRaiz(['pgfn_devedores' => ['status' => 'Positiva', 'total_registros' => 1]]);
    $resposta = collect($dossie->leitura($this->caso)['respostas'])->firstWhere('familia', 'dividas');
    expect($resposta['fato'])->toBe('Há Dívida Ativa')
        ->and($resposta['detalhe'])->toContain('1 Fonte Sem Resposta');
});
