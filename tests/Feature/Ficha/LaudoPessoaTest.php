<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Relatorios\LaudoPessoaPdf;
use App\Support\Reports\LaudoPessoa;
use App\Support\Reports\MarcaCliente;
use App\Support\Reports\MarcaPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* O laudo da consulta avulsa de pessoa (15/12/2026), no desenho do "Posso comprar?", com a marca da imobiliária. */

/** @return array{0: ConsultaLote, 1: array<string, mixed>} */
function laudoPessoaLote(array $dados, string $documento = '11144477735', string $nome = 'MARIA DA SILVA'): array
{
    $dono = App\Models\User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-x', 'fontes_selecionadas' => [], 'resultado_resumo' => ['documento_parceiro' => ['nome_busca' => $nome]]]);
    $cliente = App\Models\Cliente::create(['user_id' => $dono->id, 'tipo_pessoa' => strlen($documento) === 14 ? 'PJ' : 'PF', 'documento' => $documento, 'nome' => $nome, 'razao_social' => $nome, 'ativo' => true]);
    $dados = array_map(fn ($b) => is_array($b) && isset($b['comprovante_arquivo']) ? ['comprovante_arquivo' => "comprovantes/{$dono->id}/".$b['comprovante_arquivo']] + $b : $b, $dados);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'resultado_dados' => $dados,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now()]);

    return [$lote, $dados];
}

function laudoPessoaTexto(string $doc, array $dados, array $chaves, ?array $cliente = null, array $alvo = []): string
{
    [$lote, $dados] = laudoPessoaLote($dados, ...$alvo);
    $localizacao = app(App\Services\Api\DocumentosPessoaApi::class)->localizacao($lote, ['doc' => $doc, 'chaves' => $chaves], $dados, array_values(array_intersect($chaves, array_keys($dados))));
    $pdf = app(LaudoPessoaPdf::class)->gerar($lote, $doc, $dados, $chaves, MarcaPdf::ficha(77, $cliente), $localizacao);
    $arq = tempnam(sys_get_temp_dir(), 'laudo');
    file_put_contents($arq, (string) $pdf);
    $texto = (string) shell_exec('pdftotext -layout '.escapeshellarg($arq).' - 2>/dev/null');
    unlink($arq);

    return (string) preg_replace('/[ \x{00A0}]+/u', ' ', $texto);
}

function laudoProcesso(string $numero, string $classe, string $partes = '', array $s = []): array
{
    return $s + ['processo' => $numero, 'classe' => $classe, 'partes' => $partes, 'distribuicao' => '12/03/2024'];
}

function laudoBloco(array $registros): array
{
    return ['status' => $registros === [] ? 'Negativa' : 'Positiva', 'registros' => $registros, 'total_registros' => count($registros)];
}

it('o papel da pessoa só sai quando o tribunal o escreveu na primeira instância', function (array $r, bool $recurso, ?string $papel) {
    expect(LaudoPessoa::papel($r, 'MARIA DA SILVA', $recurso))->toBe($papel);
})->with([
    'executada' => [['classe' => 'Execução', 'partes' => 'Exequente: BANCO S.A.; Executado: MARIA DA SILVA'], false, 'cobrada'],
    'autora' => [['classe' => 'Procedimento Comum', 'partes' => 'Autor: MARIA DA SILVA Advogado: JOAO; Réu: LOJA X'], false, 'autora'],
    'abreviado do e-SAJ' => [['classe' => 'Cobrança', 'partes' => 'Reqte: BANCO; Reqda: Maria da Silva'], false, 'cobrada'],
    'parte consultada' => [['classe' => 'Monitória', 'parte_consultada' => 'Requerido: MARIA DA SILVA'], false, 'cobrada'],
    'polo do PDPJ' => [['classe' => 'Cobrança', 'partes' => 'Passivo: MARIA DA SILVA; Ativo: BANCO'], false, 'cobrada'],
    'recurso não diz o lado' => [['classe' => 'Apelação Cível', 'partes' => 'Apelante: MARIA DA SILVA; Apelado: BANCO'], false, null],
    'segundo grau não diz o lado' => [['classe' => 'Execução', 'partes' => 'Polo ativo: MARIA DA SILVA; Polo passivo: BANCO'], true, null],
    'embargos: quem embarga costuma dever' => [['classe' => 'Embargos à Execução', 'partes' => 'Autor: MARIA DA SILVA; Réu: BANCO'], false, null],
    'advogada com o mesmo nome' => [['classe' => 'Execução', 'partes' => 'Exequente: BANCO Advogado: MARIA DA SILVA; Executado: JOSE'], false, null],
    'advogada no formato do PJe' => [['classe' => 'Execução', 'partes' => 'Ativo: BANCO - CNPJ: 1 (AUTOR), MARIA DA SILVA - OAB 1 (ADVOGADO); Passivo: JOSE (RÉU)'], false, null],
    'dos dois lados' => [['classe' => 'Inventário', 'partes' => 'Autor: MARIA DA SILVA; Réu: MARIA DA SILVA'], false, null],
    'nome só parecido' => [['classe' => 'Execução', 'partes' => 'Executado: MARIA DA SILVANA'], false, null],
    'terceira' => [['classe' => 'Execução', 'partes' => 'Terceiro: MARIA DA SILVA; Executado: JOSE'], false, null],
    'autoridade não é autora' => [['classe' => 'Mandado', 'partes' => 'Autoridade: MARIA DA SILVA'], false, null],
    'sem partes' => [['classe' => 'Execução'], false, null],
]);

it('processos: explica cada um, separa quem cobra de quem é cobrada e junta os tribunais sem nada', function () {
    $texto = laudoPessoaTexto('processos', [
        'tjsp_esaj_primeiro_grau' => laudoBloco([laudoProcesso('10001234520248260100', 'Execução de Título Extrajudicial', 'Exeqte: BANCO; Exectdo: MARIA DA SILVA', ['valor_acao' => 'R$ 48.200,00'])]),
        'tjmg_eproc_primeiro_grau' => laudoBloco([laudoProcesso('50001234520258130024', 'Procedimento Comum Cível', 'Autor: MARIA DA SILVA; Réu: LOJA')]),
        'tjsc_eproc_primeiro_grau' => laudoBloco([]), 'trf4_processos_primeiro_grau' => laudoBloco([]),
        'tjma_pje_primeiro_grau' => ['status_consulta' => 'INDISPONIVEL'],
    ], ['tjsp_esaj_primeiro_grau', 'tjmg_eproc_primeiro_grau', 'tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau', 'tjma_pje_primeiro_grau']);

    expect($texto)->toContain('Encontramos 2 processos')->toContain('Um cobra uma dívida dela.')->toContain('Em um, foi ela quem entrou com a ação.')
        ->toContain('Consta, 2 processos')->toContain('Sim, 1 processo')->toContain('R$ 48.200,00')->toContain('Ela é a autora')
        ->toContain('faltou TJMA')->toContain('Não respondeu')->toContain('Nada consta em outros 2 tribunais')->toContain('TJSC, TRF4')
        ->toContain('CPF 111.444.777-35 · Pedido #77')->not->toContain('LOJA')->not->toContain('BANCO')->not->toContain('—');
    // A cobrança contra ela vem antes da ação que ela abriu.
    expect(strpos($texto, 'Execução de Título'))->toBeLessThan(strpos($texto, 'Procedimento Comum'));
});

it('processos: sem achado e com tribunal fora, o laudo não diz que nada consta', function () {
    $texto = laudoPessoaTexto('processos', ['tjsc_eproc_primeiro_grau' => laudoBloco([]), 'trf4_processos_primeiro_grau' => ['status_consulta' => 'INDISPONIVEL']],
        ['tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau']);
    expect($texto)->toContain('Nada encontrado onde houve resposta')->toContain('Faltou resposta')->not->toContain('Nenhum processo encontrado');

    $limpo = laudoPessoaTexto('processos', ['tjsc_eproc_primeiro_grau' => laudoBloco([])], ['tjsc_eproc_primeiro_grau']);
    expect($limpo)->toContain('Nenhum processo encontrado')->toContain('NADA ENCONTRADO')->not->toContain('Algum cobra');
});

it('processos: o tribunal que respondeu num grau e falhou no outro não entra no nada consta', function () {
    $texto = laudoPessoaTexto('processos', ['tjsc_eproc_primeiro_grau' => laudoBloco([]), 'tjsc_eproc_segundo_grau' => ['status_consulta' => 'INDISPONIVEL']],
        ['tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau']);
    expect($texto)->toContain('TJSC, 2º grau')->not->toContain('Nada consta em');
});

it('processos: só com o recurso, o laudo não afirma que ninguém cobra dívida', function () {
    $texto = laudoPessoaTexto('processos', ['tjsp_esaj_segundo_grau' => laudoBloco([laudoProcesso('10001234520248260100', 'Apelação Cível', 'Apelante: MARIA DA SILVA; Apelado: BANCO')])], ['tjsp_esaj_segundo_grau']);
    expect($texto)->toContain('Nenhum identificado')->toContain('O tribunal não informou se a ação é contra ela.')->not->toContain('Ela é a autora');
});

it('processos: a chave interna da fonte nunca aparece, e o alvo sem nome é apresentado pelo documento', function () {
    $texto = laudoPessoaTexto('processos', ['trf1_antiga_processos' => laudoBloco([]), 'tjsc_eproc_primeiro_grau' => laudoBloco([])], ['trf1_antiga_processos', 'tjsc_eproc_primeiro_grau'], null, ['11144477735', ' ']);
    expect($texto)->toContain('TJSC, TRF1')->not->toContain('trf1_')->toContain('Processos na Justiça · CPF 111.444.777-35 · Pedido #77')->not->toContain('· ·');
});

it('processos: muitos processos têm teto, e o que ficou de fora é dito', function () {
    $regs = array_map(fn ($i) => laudoProcesso(str_pad((string) $i, 7, '0', STR_PAD_LEFT).'4520248260100', 'Procedimento Comum'), range(1, 260));
    $texto = laudoPessoaTexto('processos', ['tjsp_esaj_primeiro_grau' => laudoBloco($regs)], ['tjsp_esaj_primeiro_grau']);

    expect($texto)->toContain('Encontramos 260 processos')->toContain('Os outros processos')->toContain('Há mais 52 processos')
        ->and(substr_count($texto, 'O que fazer:'))->toBe(LaudoPessoa::MAX_CARTOES);
});

it('certidão negativa: título sem prometer que não há dívida, com a validade', function () {
    $texto = laudoPessoaTexto('certidao-trabalhista', ['cndt' => ['status' => 'Negativa', 'certidao_codigo' => '123/2026', 'emissao_data' => '15/12/2026', 'data_validade' => '2027-06-13T00:00:00']], ['cndt']);

    expect($texto)->toContain('Certidão negativa')->toContain('Até 13/06/2027')->toContain('Código 123/2026 · emitida em 15/12/2026 · vale até 13/06/2027')
        ->toContain('Processo trabalhista ainda em andamento não aparece')->not->toContain('Sem dívida');
});

it('certidão positiva, com efeito de negativa e indeterminada dizem cada uma o seu', function () {
    expect(laudoPessoaTexto('certidao-trabalhista', ['cndt' => ['status' => 'Positiva']], ['cndt']))
        ->toContain('Certidão positiva')->toContain('Peça o comprovante do pagamento ou do acordo.');
    expect(laudoPessoaTexto('debitos-federais', ['cnd_federal' => ['status' => 'Positiva com efeitos de negativa']], ['cnd_federal']))
        ->toContain('Positiva com efeito de negativa')->toContain('VALE COMO NEGATIVA')->not->toContain('NADA ENCONTRADO')->not->toContain('Consta débito');
    expect(laudoPessoaTexto('debitos-federais', ['cnd_federal' => ['status' => 'INDETERMINADO']], ['cnd_federal']))
        ->toContain('Não deu para confirmar')->not->toContain('Nada consta')->not->toContain('Certidão negativa');
});

it('protestos: quantos, quanto soma e onde; empresa é tratada como empresa', function () {
    $texto = laudoPessoaTexto('protestos', ['protestos' => ['status' => 'Positiva', 'total_titulos' => 3, 'valor_total' => 1500.5, 'registros' => [
        ['cartorio' => '1º Tabelião de Protesto', 'cidade' => 'Campinas', 'uf' => 'SP', 'data_protesto' => '2025-02-10', 'valor_protestado' => 1000],
        ['cartorio' => '2º Tabelião de Protesto', 'cidade' => 'Campinas', 'uf' => 'SP', 'data_protesto' => '2025-03-11', 'valor_protestado' => 500.5]]]],
        ['protestos'], null, ['11222333000181', 'LOJA EXEMPLO LTDA']);
    expect($texto)->toContain('Encontramos 3 protestos')->toContain('R$ 1.500,50')->toContain('Campinas/SP')->toContain('10/02/2025')->toContain('Há mais 1 protesto')->toContain('CNPJ 11.222.333/0001-81');

    expect(laudoPessoaTexto('protestos', ['protestos' => ['status' => 'Negativa']], ['protestos'], null, ['11222333000181', 'LOJA EXEMPLO LTDA']))
        ->toContain('Nenhum protesto encontrado')->toContain('dessa empresa');
});

it('com a marca da imobiliária: ela no topo, a Ficha conferindo, contato no fim e sem o e-mail da Ficha', function () {
    $texto = laudoPessoaTexto('certidao-trabalhista', ['cndt' => ['status' => 'Negativa']], ['cndt'], MarcaCliente::paraPdf(['nome' => 'Casa Alta Imóveis', 'contato' => 'CRECI 1-J · (11) 90000-0000', 'logo' => null]));
    expect($texto)->toContain('Casa Alta Imóveis')->toContain('Conferido pela')->toContain('Preparado para você por Casa Alta Imóveis. CRECI 1-J · (11) 90000-0000')
        ->not->toContain('Dúvidas:')->and(substr_count($texto, 'Pedido #77'))->toBe(1);

    expect(laudoPessoaTexto('certidao-trabalhista', ['cndt' => ['status' => 'Negativa']], ['cndt']))->toContain('Dúvidas:')->not->toContain('Preparado para você');
});

it('o original do órgão vai atrás do laudo, e o total de páginas conta com ele', function () {
    Storage::fake('local');
    $original = App\Support\PdfReport::render('reports.relatorio.layout', ['laudo' => true, 'corResumo' => '#000000', 'hashDoc' => 'AA', 'marcaPdf' => null, 'nome' => 'ORIGINAL DO TST',
        'pedido' => new App\Models\RelatorioPedido(['tipo_pessoa' => 'PF', 'documento' => '11144477735'])])->output();
    [$lote, $dados] = laudoPessoaLote(['cndt' => ['status' => 'Negativa', 'comprovante_arquivo' => 'cndt.pdf']]);
    Storage::disk('local')->put($dados['cndt']['comprovante_arquivo'], $original);

    $pdf = (string) app(LaudoPessoaPdf::class)->gerar($lote, 'certidao-trabalhista', $dados, ['cndt'], MarcaPdf::ficha(77));
    expect(App\Support\Reports\AnexosPdf::contar($pdf))->toBe(2);
    Storage::disk('local')->put('final.pdf', $pdf);
    $texto = (string) preg_replace('/[ \x{00A0}]+/u', ' ', (string) shell_exec('pdftotext -layout '.escapeshellarg(Storage::disk('local')->path('final.pdf')).' -'));
    expect($texto)->toMatch('~1 ?/ ?2~')->toContain('O documento original está')->toContain('/v/rel-AA-')
        ->and(strpos($texto, 'Certidão negativa'))->toBeLessThan(strpos($texto, '/v/rel-AA-'));
});

it('original que não dá para juntar não some: o laudo não sai e quem chama entrega o original', function () {
    Storage::fake('local');
    [$lote, $dados] = laudoPessoaLote(['cndt' => ['status' => 'Negativa', 'comprovante_arquivo' => 'cndt.pdf']]);
    Storage::disk('local')->put($dados['cndt']['comprovante_arquivo'], '%PDF-1.4 quebrado');

    expect(app(LaudoPessoaPdf::class)->gerar($lote, 'certidao-trabalhista', $dados, ['cndt'], MarcaPdf::ficha(77)))->toBeNull();
});

it('o contato vira link: celular abre o WhatsApp, fixo liga, CRECI e CNPJ ficam como estão', function () {
    expect(MarcaCliente::contatoHtml('CRECI 12345-J · (67) 99999-0000'))->toContain('href="https://wa.me/5567999990000"')->toContain('>(67) 99999-0000</a>')->toStartWith('CRECI 12345-J · <a')
        ->and(MarcaCliente::contatoHtml('(11) 4000-1234'))->toContain('href="tel:+551140001234"')
        ->and(MarcaCliente::contatoHtml('CNPJ 11.222.333/0001-81'))->toBe('CNPJ 11.222.333/0001-81')
        ->and(MarcaCliente::contatoHtml('<b>x</b>'))->toBe('&lt;b&gt;x&lt;/b&gt;');
});

it('o arquivo baixado leva o nome da consulta e da pessoa', function () {
    $p = fn (array $d) => (new App\Models\FichaPedido)->forceFill(['id' => 77, 'dados' => $d])->nomeArquivo();
    expect($p(['tipo' => 'documento', 'documento' => 'processos', 'pessoa' => ['nome' => 'MARIA DA SILVA']]))->toBe('Processos - Maria da Silva.pdf')
        ->and($p(['tipo' => 'documento', 'documento' => 'certidao-trabalhista', 'pessoa' => ['nome' => "A/B\"\r\nC"]]))->toBe('Certidão trabalhista - A B C.pdf')
        ->and($p(['tipo' => 'documento', 'documento' => 'matricula']))->toBe('ficha-do-imovel-77.pdf')
        ->and($p(['tipo' => 'imovel']))->toBe('ficha-do-imovel-77.pdf');
});

/* Sempre o comprovante oficial no fim (Felipe, 16/12/2026). */

function laudoOriginal(string $texto): string
{
    return Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>'.$texto.'</p>')->output();
}

function laudoPdfTexto(string $pdf): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'laudo');
    file_put_contents($arquivo, $pdf);
    $texto = (string) preg_replace('/\s+/u', ' ', (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' -'));
    unlink($arquivo);

    return $texto;
}

it('processos: todo documento que o tribunal emitiu vai no fim, com ou sem processo; a página montada por nós, não', function () {
    Storage::fake('local');
    $chaves = ['ceat_trt_digital_nacional_trt1', 'ceat_trt_digital_nacional_trt2', 'tjsc_eproc_primeiro_grau'];
    [$lote, $dados] = laudoPessoaLote([
        'ceat_trt_digital_nacional_trt1' => laudoBloco([]) + ['comprovante_arquivo' => 'trt1.pdf'],
        'ceat_trt_digital_nacional_trt2' => laudoBloco([laudoProcesso('10001234520248260100', 'Reclamação')]) + ['comprovante_arquivo' => 'trt2.pdf'],
        'tjsc_eproc_primeiro_grau' => laudoBloco([]) + ['comprovante_arquivo' => 'tjsc.pdf', 'comprovante_sintetico' => true]]);
    foreach (['CERTIDAO TRT1', 'CERTIDAO TRT2', 'PAGINA NOSSA'] as $i => $t) {
        Storage::disk('local')->put($dados[$chaves[$i]]['comprovante_arquivo'], laudoOriginal($t));
    }

    $texto = laudoPdfTexto((string) app(LaudoPessoaPdf::class)->gerar($lote, 'processos', $dados, $chaves, MarcaPdf::ficha(77)));
    expect($texto)->toContain('Os 2 documentos que os tribunais emitiram estão no fim deste PDF.')->toContain('CERTIDAO TRT1')->not->toContain('PAGINA NOSSA')
        // Quem tem processo vem primeiro.
        ->and(strpos($texto, 'CERTIDAO TRT2'))->toBeLessThan(strpos($texto, 'CERTIDAO TRT1'));
});

it('um documento quebrado não tira os outros do fim do PDF', function () {
    Storage::fake('local');
    $disco = Storage::disk('local');
    $disco->put('bom.pdf', laudoOriginal('CERTIDAO BOA'));
    $disco->put('ruim.pdf', '%PDF-1.4 quebrado');

    $texto = laudoPdfTexto(App\Support\Reports\AnexosPdf::juntar(laudoOriginal('PRINCIPAL'), [$disco->path('ruim.pdf'), $disco->path('bom.pdf')]));
    expect($texto)->toContain('PRINCIPAL')->toContain('CERTIDAO BOA');
});

it('relatório: junta o que os órgãos emitiram de cada pessoa, sem birô de crédito, sem cartório e sem página nossa', function () {
    Storage::fake('local');
    $com = fn (string $arq, array $s = []) => ['status' => 'Negativa', 'comprovante_arquivo' => $arq] + $s;
    [$a, $da] = laudoPessoaLote(['protestos' => $com('a-protesto.pdf'), 'cndt' => $com('a-cndt.pdf'), 'credito_score_pf' => $com('a-score.pdf'),
        'registradores_matricula' => $com('a-matricula.pdf'), 'pgfn_devedores' => $com('a-pgfn.pdf', ['comprovante_sintetico' => true])]);
    foreach (array_keys($da) as $k) {
        if (isset($da[$k]['comprovante_arquivo'])) {
            Storage::disk('local')->put($da[$k]['comprovante_arquivo'], laudoOriginal($k));
        }
    }

    $lista = app(App\Services\Relatorios\ComprovantesOficiais::class)->dosLotes([$a->id], (int) $a->user_id);
    expect(array_column($lista, 'chave'))->toBe(['cndt', 'protestos'])->and(array_column($lista, 'paginas'))->toBe([1, 1]);
});

it('o validador do PDF da Ficha é o endereço dela; o da OficialData continua o dela', function () {
    expect(laudoPessoaTexto('certidao-trabalhista', ['cndt' => ['status' => 'Negativa']], ['cndt']))->toContain('fichadoimovel.com.br/v/rel-')->not->toContain('oficialdata.com.br/v/');
    expect(App\Support\Documento\Conferencia::url('rel', 'ABC123'))->not->toContain('fichadoimovel');
});

it('separa apontamentos de falhas nas novas avulsas', function () {
    expect(laudoPessoaTexto('dividas', ['pgfn_devedores' => ['status' => 'Negativa']], ['pgfn_devedores', 'cadin_nacional']))
        ->toContain('Consulta incompleta')->toContain('Não respondeu');
    expect(laudoPessoaTexto('sancoes', ['ceis' => ['status' => 'Positiva', 'registros' => [['nome_informado' => 'NOME EXEMPLO']]]], ['ceis']))
        ->toContain('Há registros a conferir')->toContain('homônimo')->toContain('NOME EXEMPLO');
    expect(laudoPessoaTexto('dividas', ['pgfn_devedores' => ['status' => 'Positiva', 'total_divida' => 1020.34]], ['pgfn_devedores']))
        ->toContain('1.020,34');
});

it('distingue a consulta de sanções da Ficha do anexo do CNJ e preserva a hora da fonte', function () {
    Storage::fake('local');
    $chaves = config('relatorios.composicao.sancoes.PJ');
    $bases = array_fill_keys($chaves, laudoBloco([]));
    $bases['ceis'] += ['comprovante_sintetico' => true, 'comprovante_arquivo' => 'sintetico.pdf'];
    $bases['improbidade'] += ['comprovante_arquivo' => 'cnj.pdf', 'certidao_oficial' => false];
    $bases['ofac_sancoes'] = laudoBloco([['nome_informado' => 'EXEMPLO']]);
    unset($bases['onu_sancoes']);
    $bases['_fontes_meta']['ceis'] = ['em' => '2026-12-18T01:13:29+00:00', 'status' => 'nao_encontrado'];
    [$lote, $dados] = laudoPessoaLote($bases, '11222333000181');
    foreach (['ceis' => 'PAGINA INTERNA', 'improbidade' => 'ORIGINAL CNJ'] as $k => $texto) {
        Storage::disk('local')->put($dados[$k]['comprovante_arquivo'], laudoOriginal($texto));
    }

    $pdf = app(LaudoPessoaPdf::class)->gerar($lote, 'sancoes', $dados, $chaves, MarcaPdf::ficha(77));
    $texto = explode('Comprovantes de consulta', laudoPdfTexto($pdf));
    expect($texto)->toHaveCount(2);
    expect($texto[1])->toContain('11.222.333/0001-81', '17/12/2026 22:13:29', 'CEIS', 'CNEP', 'MTE', 'OFAC', 'ONU',
        'A conferir', 'Sem conclusão', 'Documento em anexo', 'ORIGINAL CNJ')->not->toContain('PAGINA INTERNA');
    expect(substr_count($texto[1], 'Documento em anexo'))->toBe(1);
});

/* Endereço mais recente (17/12/2026). */
function laudoQuod(array $registros, array $s = []): array
{
    return ['cadastro_quod' => $s + ['status' => 'Positiva', 'nada_consta' => false, 'nome' => 'MARIA DA SILVA', 'registros' => $registros]];
}

it('endereço: a ficha do endereço com a data, os outros recentes e os telefones, sem dizer que é o atual', function () {
    $this->travelTo('2026-12-17 12:00:00');
    $texto = laudoPessoaTexto('endereco-recente', laudoQuod([
        ['tipo' => 'Endereço', 'contato' => 'RUA DAS FLORES, 120 - AP 31 - JARDIM PAULISTA - SAO PAULO/SP - CEP 01409-000', 'visto_em' => '12/11/2026'],
        ['tipo' => 'Endereço', 'contato' => 'AV BRASIL, 900 - CENTRO - SANTOS/SP - CEP 11010-000', 'visto_em' => '20/10/2026'],
        ['tipo' => 'Telefone', 'contato' => '(11) 98888-7777', 'visto_em' => '01/02/2025'],
    ]), ['cadastro_quod']);

    expect($texto)->toContain('ENDEREÇO MAIS RECENTE')->toContain('Visto na base em 12/11/2026')->toContain('Rua das Flores, 120')->toContain('01409-000')
        ->toContain('Outros endereços recentes')->toContain('Santos/SP')->toContain('20/10/2026')->toContain('(11) 98888-7777')
        ->toContain('Não é certidão')->not->toContain('atual')->not->toContain('O que conferimos')->not->toContain('Consta')->not->toContain('—');
});

it('endereço: nome diferente avisa sem mostrar o da base, data velha e base vazia dizem o que são', function () {
    $this->travelTo('2026-12-17 12:00:00');
    $velho = laudoPessoaTexto('endereco-recente', laudoQuod([['tipo' => 'Endereço', 'contato' => 'RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', 'visto_em' => '02/03/2021']],
        ['nome' => 'JOAQUIM PEREIRA LOPES', 'situacao_origem' => 'Titular falecido']), ['cadastro_quod']);
    $vazio = laudoPessoaTexto('endereco-recente', ['cadastro_quod' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []]], ['cadastro_quod']);

    expect($velho)->toContain('DATA ANTIGA')->toContain('O nome na base é outro')->toContain('titular falecido')->not->toContain('JOAQUIM')->not->toContain('Joaquim')
        ->and($vazio)->toContain('A base não tem cadastro deste documento')->not->toContain('Nada consta')->not->toContain('O endereço mais');
});

/* Base de localização (18/12/2026): só endereços, telefones e e-mails da própria pessoa. */
function laudoLocalizacao(array $s = []): array
{
    return ['investigativa_cpf' => $s + ['status' => 'Positiva', 'nome' => 'MARIA DA SILVA', 'nascimento' => '10/05/1980', 'mae' => 'MAE SEGREDO', 'pai' => 'PAI SEGREDO', 'pis' => '12345678900',
        'titulo_eleitoral' => '998877665544', 'comprovante_arquivo' => 'comprovantes/1/parentes.pdf',
        'enderecos' => ['AV BRASIL, 900 - CENTRO, SANTOS-SP 11010000', 'R DAS FLORES, 120 - AP 31 - JARDIM PAULISTA, SAO PAULO-SP 01409000'],
        'telefones' => [['numero' => '11988887777', 'tipo' => 'proprietario', 'operadora' => 'VIVO'], ['numero' => '11955554444', 'tipo' => 'referencial']],
        'emails' => ['MARIA@EXEMPLO.COM', 'sem-arroba'], 'parentes' => [['nome' => 'FILHO SEGREDO', 'parentesco' => 'FILHO(A)', 'cpf' => '52998224725']]]];
}

it('contatos e endereços: sai sem data, sem dizer qual é o mais recente e sem parente nenhum', function () {
    $texto = laudoPessoaTexto('contatos-enderecos', laudoLocalizacao(), ['investigativa_cpf']);

    expect($texto)->toContain('CONTATOS E ENDEREÇOS')->toContain('Encontramos 2 endereços')->toContain('Av Brasil, 900')->toContain('01409-000')
        ->toContain('(11) 98888-7777')->toContain('maria@exemplo.com')->toContain('não diz a data')
        ->not->toContain('Visto na base em')->not->toContain('Sem data')->not->toContain('SEGREDO')->not->toContain('Segredo')->not->toContain('12345678900')
        ->not->toContain('998877665544')->not->toContain('95555-4444')->not->toContain('529.982')->not->toContain('sem-arroba')->not->toContain('atual')->not->toContain('—');
});

it('localização completa: a data da Quod elege o endereço, e o mesmo lugar nas duas bases vira um só', function () {
    $this->travelTo('2026-12-18 12:00:00');
    $texto = laudoPessoaTexto('endereco-completo', laudoLocalizacao() + laudoQuod([
        ['tipo' => 'Endereço', 'contato' => 'RUA DAS FLORES, 120 - AP 31 - JARDIM PAULISTA - SAO PAULO/SP - CEP 01409-000', 'visto_em' => '12/11/2026'],
        ['tipo' => 'Telefone', 'contato' => '(11) 98888-7777', 'visto_em' => '01/02/2025'],
    ]), ['investigativa_cpf', 'cadastro_quod']);

    expect($texto)->toContain('LOCALIZAÇÃO COMPLETA')->toContain('Visto na base em 12/11/2026')->toContain('Duas bases')->toContain('Outros endereços')
        ->toContain('Av Brasil, 900')->toContain('Sem data')->toContain('maria@exemplo.com')->not->toContain('Segredo')->not->toContain('não respondeu')
        ->and(substr_count($texto, '01409-000'))->toBe(1)->and(substr_count($texto, '98888-7777'))->toBe(1);
});

it('localização completa: base que não respondeu é dita, com a devolução', function () {
    expect(laudoPessoaTexto('endereco-completo', laudoLocalizacao(), ['investigativa_cpf', 'cadastro_quod']))
        ->toContain('Uma das bases não respondeu')->toContain('só com a base de localização')->toContain('foi devolvido');
});

it('CPF pelo nome: todos os candidatos, sem dizer qual é, e sem o documento da casa', function () {
    $bloco = ['status' => 'Positiva', 'total_origem' => 40, 'candidatos' => [
        ['cpf' => '52998224725', 'nome' => 'MARIA DA SILVA', 'nascimento' => '01/01/1990', 'sexo' => 'F - FEMININO'],
        ['cpf' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '10/05/1980', 'sexo' => 'F - FEMININO'],
        ['cpf' => '00000000000', 'nome' => 'INVALIDO', 'nascimento' => null, 'sexo' => null]]];
    $texto = laudoPessoaTexto('cpf-pelo-nome', ['busca_cpf_por_nome' => $bloco], ['busca_cpf_por_nome'], null, ['63112970000107']);

    expect($texto)->toContain('CPF PELO NOME')->toContain('2 pessoas com este nome')->toContain('529.982.247-25')->toContain('111.444.777-35')->toContain('01/01/1990')
        ->toContain('Feminino')->toContain('A base achou 40')->toContain('Nome igual não é a mesma pessoa')->not->toContain('63.112.970')->not->toContain('Invalido')->not->toContain('CNPJ');
    expect(laudoPessoaTexto('cpf-pelo-nome', ['busca_cpf_por_nome' => ['nada_consta' => true, 'candidatos' => []]], ['busca_cpf_por_nome'], null, ['63112970000107']))
        ->toContain('não achou ninguém com este nome');
});

it('o PDF do score lista cada dívida e o da renda avisa que é estimativa', function () {
    $score = laudoPessoaTexto('score-negativacoes', ['credito_score_pf' => ['status' => 'Positiva', 'total_registros' => 3, 'valor_total' => 'R$ 1.250,00', 'score' => 312, 'score_faixa' => 'Baixo',
        'registros' => [['informante' => 'BANCO EXEMPLO', 'data_debito' => '10/03/2026', 'data_disponibilizacao' => '20/04/2026', 'uf' => 'RS', 'valor' => 'R$ 900,00']]]], ['credito_score_pf']);
    expect($score)->toContain('3 dívidas negativadas', '312 (Baixo)', 'BANCO EXEMPLO (RS)', '10/03/2026', 'R$ 900,00', 'mais 2, sem detalhe')->not->toContain('—');
    $limpo = laudoPessoaTexto('score-negativacoes', ['credito_score_pf' => ['status' => 'Negativa', 'total_registros' => 0, 'score' => 801, 'registros' => []]], ['credito_score_pf']);
    expect($limpo)->toContain('Nenhuma negativação neste CPF', '801')->not->toContain('Cada dívida');
    $renda = laudoPessoaTexto('renda-estimada', ['renda_presumida' => ['status' => 'Positiva', 'renda_presumida' => 'R$ 4.200,00', 'renda_familiar' => 'R$ 7.000,00', 'classe_economica' => 'C']], ['renda_presumida']);
    expect($renda)->toContain('R$ 4.200,00', 'R$ 7.000,00', 'estimativa do bureau');
});
