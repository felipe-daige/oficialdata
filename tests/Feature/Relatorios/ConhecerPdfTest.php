<?php

use App\Models\RelatorioPedido;
use App\Services\Relatorios\Conhecer\CadeiaSocietaria;
use App\Services\Relatorios\Conhecer\PdfConhecer;
use App\Services\Relatorios\LeituraRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use App\Support\Pdf\TextoComprovante;
use App\Support\Reports\AnexosPdf;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Symfony\Component\Process\Process;

require_once __DIR__.'/apoio-conhecer.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['consultas.ofac_sancoes_provider' => 'listas_publicas', 'consultas.onu_sancoes_provider' => 'listas_publicas',
        'consultas.icij_offshore_leaks_provider' => 'listas_publicas', 'app.url' => 'https://oficialdata.com.br']);
    // O Conhecer responde por regra: nenhum teste daqui pode chegar à IA.
    $leitura = Mockery::mock(LeituraRelatorio::class);
    $leitura->shouldNotReceive('escrever');
    app()->instance(LeituraRelatorio::class, $leitura);
});

/** O texto de cada página, com espaços simples. */
function cpdfPaginas(string $pdf, string $modo = '-raw'): array
{
    $texto = (new Process(['pdftotext', $modo, '-', '-']))->setInput($pdf)->mustRun()->getOutput();

    return array_map(fn (string $p) => trim((string) preg_replace('/\s+/u', ' ', $p)), explode("\f", rtrim($texto, "\f")));
}

/** Comprovante do órgão com uma marca em cada página; `$protegido` recusa a cópia, como alguns tribunais fazem. */
function cpdfComprovante(RelatorioPedido $pedido, string $chave, int $paginas = 1, bool $protegido = false): void
{
    $dom = new Dompdf;
    $dom->loadHtml('<p>ORIGINAL '.$chave.'</p>'.str_repeat('<p style="page-break-before: always">continua</p>', $paginas - 1));
    $dom->render();
    if ($protegido) {
        $dom->getCanvas()->get_cpdf()->setEncryption('', 'dono', ['print']);
    }
    $caminho = "comprovantes/{$pedido->user_id}/{$chave}.pdf";
    Storage::disk('local')->put($caminho, $dom->output());
    cpdfGravar($pedido, [$chave => ['comprovante_arquivo' => $caminho]]);
}

function cpdfGravar(RelatorioPedido $pedido, array $blocos): void
{
    $linha = App\Models\ConsultaResultado::where('consulta_lote_id', $pedido->todosLotes()[0])->firstOrFail();
    $dados = $linha->resultado_dados;
    foreach ($blocos as $chave => $bloco) {
        $dados[$chave] = $bloco + ($dados[$chave] ?? []);
    }
    $linha->update(['resultado_dados' => $dados]);
}

/** @return list<array<string, mixed>> */
function cpdfProcessos(int $n): array
{
    return array_map(fn (int $i) => ['processo' => sprintf('%07d-11.%d.8.26.0100', $i, 2020 + $i % 7), 'classe' => 'Execução de Título Extrajudicial',
        'assunto' => 'Duplicata', 'vara' => '3ª Vara Cível', 'distribuicao' => sprintf('02/09/%d', 2020 + $i % 7), 'valor_acao' => 'R$ 10.000,00',
        'partes' => 'Exequente: BANCO X; Executado: ALFA COMERCIO LTDA'], range(1, $n));
}

function cpdfComProcessos(int $n, array $ident = []): RelatorioPedido
{
    return crePedido('PJ', ['tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => cpdfProcessos($n)]], ident: $ident);
}

/** Nada passa da margem nem entra no rodapé das páginas nossas. */
function cpdfRegua(string $pdf): void
{
    $xml = new DOMDocument;
    $xml->loadXML((new Process(['pdftotext', '-bbox', '-', '-']))->setInput($pdf)->mustRun()->getOutput(), LIBXML_NONET);
    $fora = [];
    foreach ($xml->getElementsByTagName('page') as $i => $pagina) {
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            [$x, $y, $direita, $base] = array_map(fn ($a) => (float) $palavra->getAttribute($a) / .75, ['xMin', 'yMin', 'xMax', 'yMax']);
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092 || ($base > 1058 && $y < 1060)) {
                $fora[] = [$i + 1, $palavra->textContent, $x, $y, $direita, $base];
            }
        }
    }
    expect($fora)->toBe([]);
}

it('empresa limpa tem três páginas de leitura e depois os registros da busca', function () {
    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar(crePedido()));

    expect($paginas[0])->toContain('Posso Aceitar Este Cliente?')->toContain('Nada Contra')->toContain('A Empresa Existe?')->toContain('Alfa Comercio LTDA')
        ->toContain('CNPJ 00.000.000/0001-91')->toContain('O Que Já Está Certo')->not->toContain('Próximos Passos')
        ->and($paginas[1])->toContain(CadeiaSocietaria::AVISO)->toContain('Maria Souza')->toContain('***.982.247-**')
        ->and($paginas[2])->toContain('Fontes Responderam')->not->toContain('Decisão')->not->toContain('Responsável')
        ->and($paginas[3])->toContain('Registro da Busca');
    foreach ($paginas as $i => $texto) {
        expect($texto)->toContain('Página '.($i + 1).' de '.count($paginas));
    }
});

it('o crédito completo entra depois da capa e o índice acompanha', function (int $credores, int $folhas) {
    $dividas = array_map(fn (int $i) => ['informante' => "CREDOR {$i} DISTRIBUIDORA DE MATERIAIS LTDA", 'valor' => 1000 + $i, 'data_debito' => '15/10/2024'], range(1, $credores));
    $protestos = array_map(fn (int $i) => ['cidade' => 'São Paulo', 'uf' => 'SP', 'data_protesto' => '10/10/2024', 'valor' => 'R$ 100,00'], range(1, 9));
    $pdf = app(PdfConhecer::class)->gerar(crePedido('PJ', [
        'credito_score_pj' => ['status' => 'Positiva', 'score' => 138, 'registros' => $dividas],
        'serasa' => ['status' => 'Positiva', 'score' => 2, 'registros' => array_slice($dividas, 0, 1)],
        'quod_restritivo_acoes' => ['status' => 'Negativa', 'negativacoes' => ['quantidade' => 0, 'itens' => []]],
        'protestos' => ['status' => 'Positiva', 'total_registros' => 9, 'valor_total' => 'R$ 900,00', 'registros' => $protestos],
    ], ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito_completo' => true],
        'preco' => ['credito_por_alvo' => [['credito_score_pj' => 9.9, 'serasa' => 9.9, 'quod_restritivo_acoes' => 2.99, 'protestos' => 4.9]]],
        'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj', 'serasa', 'quod_restritivo_acoes', 'protestos']]]));
    cpdfRegua($pdf);
    $paginas = cpdfPaginas($pdf);

    expect($paginas[1])->toContain('Paga em Dia?')->toContain("com {$credores} credores")->toContain('9 protestos em cartório.')->toContain('Score de Cada Base')
        ->and($paginas[0])->toMatch('/Deve Para Alguém\?.{0,40}Pág\. 2\b/u')
        ->toMatch('/A Empresa Existe\?.{0,40}Pág\. '.(2 + $folhas).'\b/u')->toMatch('/Está Sendo Processada\?.{0,60}Pág\. '.(3 + $folhas).'\b/u')
        ->and($paginas[1 + $folhas])->toContain('Quem Manda na Empresa')
        ->and(implode(' ', $paginas))->toContain("CREDOR {$credores} DISTRIBUIDORA");
})->with([[2, 1], [30, 3]]);

it('com processo entra a página do detalhe', function () {
    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar(cpdfComProcessos(1)));

    expect($paginas[0])->toContain('Próximos Passos')->and($paginas[2])->toContain('Sim, 1 Vez')->toContain('Pág. 4')
        ->and($paginas[3])->toContain('0000001-11.2021.8.26.0100')->toContain('3ª Vara Cível')->toContain('BANCO X')
        ->and($paginas[4])->toContain('Registro da Busca');
});

it('o índice aponta a página real de cada comprovante', function () {
    $pedido = cpdfComProcessos(3);
    cpdfComprovante($pedido, 'cndt', 2);
    cpdfComprovante($pedido, 'ceis', 1, protegido: true);
    cpdfComprovante($pedido, 'pgfn_devedores', 3);
    // Lista pública inteira: só a primeira página entra.
    cpdfComprovante($pedido, 'sit_trabalho_escravo', 4);
    Storage::disk('local')->put($quebrado = "comprovantes/{$pedido->user_id}/cnep.pdf", 'isto não é um PDF');
    cpdfGravar($pedido, ['cnep' => ['comprovante_arquivo' => $quebrado]]);

    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar($pedido));
    $indice = $paginas[2];

    foreach (['Débitos Trabalhistas' => 'cndt', 'Empresas Inidôneas (CEIS)' => 'ceis', 'Dívida Ativa da União' => 'pgfn_devedores', 'Trabalho Escravo' => 'sit_trabalho_escravo'] as $nome => $chave) {
        expect(preg_match('/'.preg_quote($nome, '/').' Comprovante,?(?: Pág\.)? (\d+)/u', $indice, $m))->toBe(1, $nome)
            ->and($paginas[$m[1] - 1])->toContain('ORIGINAL '.$chave);
    }
    // As seis listas da nossa base apontam para a página em que a linha delas está.
    expect(preg_match_all('/(Lista dos Estados Unidos|Nações Unidas|Offshore Leaks|União Europeia|Reino Unido|Cargos Públicos, Sócios) Registro, Pág\. (\d+)/u', $indice, $m))->toBe(6);
    foreach ($m[2] as $i => $n) {
        expect($paginas[$n - 1])->toContain('Registro da Busca')->toContain($m[1][$i]);
    }
    // Arquivo quebrado fica de fora sem derrubar o relatório, e a lista pública entra só com a primeira página.
    expect($indice)->toMatch('/Empresas Punidas \(CNEP\) Sem Comprovante/u')
        ->and(substr_count(implode(' ', $paginas), 'continua'))->toBe(3);
});

it('fonte sem resposta aparece Sem Comprovante e com o motivo', function () {
    $pedido = crePedido('PJ', ['cndt' => null, '_fontes_excluidas' => ['cndt' => ['motivo' => 'x', 'detalhe' => 'Só atende CNPJ ativo.']]]);
    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar($pedido));

    expect($paginas[2])->toMatch('/Débitos Trabalhistas Sem Comprovante/u')->toContain('Não Consultado')->toContain('Só atende CNPJ ativo.')
        ->and($paginas[0])->toContain('Falta Resposta');
});

it('o registro da busca traz listas, nomes, arquivo, versão, hora e endereço oficial', function () {
    $paginas = array_values(array_filter(cpdfPaginas(app(PdfConhecer::class)->gerar(crePedido())), fn (string $p) => str_contains($p, 'Registro da Busca')));

    expect($paginas)->toHaveCount(1)->and($paginas[0])->toContain('uma lista, não uma certidão')->toContain('ALFA COMERCIO LTDA')->toContain('MARIA SOUZA')->toContain('***.982.247-**')
        ->toContain('União Europeia')->toContain('ue.xml')->toContain('28/12/2026')->toContain('11/2026')->toContain('29/12/2026')->toContain('https://www.sanctionsmap.eu/')->toContain('Nada Consta')
        ->and(substr_count($paginas[0], 'MARIA SOUZA'))->toBe(1);
});

/** O índice (fontes) e o registro dizem o mesmo de cada lista. */
function cpdfIndiceIgualAoRegistro(array $dados): void
{
    $fontes = collect($dados['resultado']['fontes'])->keyBy('chave');
    expect($dados['registros'])->not->toBeEmpty();
    foreach ($dados['registros'] as $chave => $registro) {
        expect([$fontes[$chave]['rotulo'], $fontes[$chave]['visual']])->toBe([$registro['resultado'], $registro['visual']], $chave);
    }
}

it('no índice, a lista diz o pior entre o alvo e os sócios, igual ao registro', function () {
    $pedido = crePedido(comp: ['listas_socios' => ['sem_resposta' => ['ofac'], 'nao_procurados' => [['nome' => 'MARIA SOUZA', 'lista' => 'pep', 'motivo' => 'sem_cpf']],
        'achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => '2026-12-28', 'dados' => ['nome_principal' => 'M. SOUZA']]]]]);
    $dados = app(PdfConhecer::class)->dados($pedido);
    cpdfIndiceIgualAoRegistro($dados);
    $fontes = collect($dados['resultado']['fontes'])->keyBy('chave');

    expect($fontes['uk_sancoes'])->toMatchArray(['rotulo' => 'Nome Parecido', 'visual' => 'conferir'])
        ->and($fontes['ofac_sancoes'])->toMatchArray(['rotulo' => 'Sem Resposta', 'visual' => 'sem', 'motivo' => 'A lista não respondeu sobre os sócios.'])
        ->and($fontes['ue_sancoes'])->toMatchArray(['rotulo' => 'Nada Consta', 'visual' => 'ok'])
        // Ninguém foi procurado nos cargos: sem registro, que afirmaria uma busca que não houve.
        ->and($fontes['pep_cgu'])->toMatchArray(['rotulo' => 'Não Procurado', 'visual' => 'sem'])->and($dados['registros'])->not->toHaveKey('pep_cgu')
        // As contas são das linhas mostradas.
        ->and($dados['resultado']['totais'])->toBe(['responderam' => $fontes->where('visual', '!=', 'sem')->count(), 'total' => $fontes->count()]);

    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar($pedido));
    expect($paginas[2])->toMatch('/Cargos Públicos, Sócios Sem Comprovante/u')->toContain('O Que Faltou e Por Quê')
        ->toMatch('/Faltou.*Lista dos Estados Unidos A lista não respondeu sobre os sócios\./u');
});

it('o quadro da página 2 mostra o alvo pelo que é dele, não pelo sócio', function () {
    $pedido = crePedido(comp: ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [],
        'achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => null, 'dados' => []]]]]);
    $dados = app(PdfConhecer::class)->dados($pedido);
    $quadro = (new ReflectionMethod(PdfConhecer::class, 'quadro'))->invoke(app(PdfConhecer::class), $dados, 8);

    expect(array_column($quadro['linhas'], 'celulas'))->sequence(fn ($c) => $c->{'R. Unido'}->toBe('ok'), fn ($c) => $c->{'R. Unido'}->toBe('conferir'));
});

it('o registro vale pelo provedor gravado com a busca, não pela configuração de hoje', function () {
    $pedido = crePedido(dados: ['_fontes_meta' => ['ofac_sancoes' => ['status' => 'sucesso', 'em' => '2026-12-29T13:00:00+00:00', 'provedor' => 'listas_publicas'],
        'onu_sancoes' => ['status' => 'sucesso', 'em' => '2026-12-29T13:00:00+00:00', 'provedor' => 'infosimples']]]);
    config(['consultas.ofac_sancoes_provider' => 'infosimples', 'consultas.onu_sancoes_provider' => 'listas_publicas']);
    $registros = app(PdfConhecer::class)->dados($pedido)['registros'];

    expect(array_keys($registros['ofac_sancoes']['nomes']))->toBe([0, 1])->and(array_keys($registros['onu_sancoes']['nomes']))->toBe([1]);
});

it('lista consultada na revenda não vira registro da nossa busca sobre o alvo', function () {
    config(['consultas.ofac_sancoes_provider' => 'infosimples', 'consultas.icij_offshore_leaks_provider' => 'infosimples']);
    $pedido = crePedido();
    cpdfComprovante($pedido, 'ofac_sancoes');
    $dados = app(PdfConhecer::class)->dados($pedido);

    // OFAC: só a sócia, sempre procurada na nossa base. Offshore não procura sócio.
    expect(array_keys($dados['registros']['ofac_sancoes']['nomes']))->toBe([1])->and($dados['registros'])->not->toHaveKey('icij_offshore_leaks');

    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar($pedido));
    expect(preg_match('/Lista dos Estados Unidos Comprovante (\d+), Registro (\d+)/u', $paginas[2], $m))->toBe(1)
        ->and($paginas[$m[1] - 1])->toContain('ORIGINAL ofac_sancoes')->and($paginas[$m[2] - 1])->toContain('Registro da Busca')
        ->and($paginas[2])->toMatch('/Offshore Leaks Sem Comprovante/u');
});

it('sócio com nome a conferir nunca é cortado do quadro', function () {
    $pedido = crePedido();
    $cadeia = $pedido->composicao['cadeia'];
    $cadeia['pessoas'] = array_map(fn (int $i) => ['nome' => "SOCIO {$i} EXEMPLO"] + $cadeia['pessoas'][0], range(1, 25));
    $achados = array_map(fn (int $i) => ['nome' => "SOCIO {$i} EXEMPLO", 'lista' => 'uk', 'score' => 90, 'versao' => null, 'dados' => []], range(12, 25));
    $pedido->update(['composicao' => ['cadeia' => $cadeia, 'listas_socios' => ['achados' => $achados, 'sem_resposta' => [], 'nao_procurados' => []]] + $pedido->composicao]);
    $pdf = app(PdfConhecer::class)->gerar($pedido->fresh());
    $paginas = cpdfPaginas($pdf);
    cpdfRegua($pdf);

    expect(preg_match('/Para Confirmar na Pág\. (\d+)/u', $paginas[1], $m))->toBe(1);
    foreach (range(12, 25) as $i) {
        expect($paginas[1].$paginas[$m[1] - 1])->toContain("Socio {$i} Exemplo");
    }
});

it('a relação diz a situação da empresa sócia no papel e o caminho na coluna dele', function () {
    $pedido = crePedido();
    $cadeia = $pedido->composicao['cadeia'];
    $cadeia['pessoas'][0] = ['caminho' => ['ALFA COMERCIO LTDA', 'BETA HOLDING LTDA', 'GAMA HOLDING LTDA'], 'nivel' => 3] + $cadeia['pessoas'][0];
    $cadeia['empresas'] = [['cnpj' => '11222333000181', 'nome' => 'BETA HOLDING LTDA', 'nivel' => 1, 'situacao' => 'ATIVA'], ['cnpj' => '22333444000181', 'nome' => 'GAMA HOLDING LTDA', 'nivel' => 2, 'situacao' => 'BAIXADA']];
    $pedido->update(['composicao' => ['cadeia' => $cadeia] + $pedido->composicao]);
    $texto = implode(' ', cpdfPaginas(app(PdfConhecer::class)->gerar($pedido->fresh())));

    expect($texto)->toMatch('/Empresa Sócia, Ativa Sem Data Direto/u')->toMatch('/Empresa Sócia, Baixada Sem Data Beta Holding LTDA/u');
});

it('o gráfico diz quantos processos ficam fora dos anos mostrados', function () {
    // De 2020 a 2026, sete por volta: 2020 e 2021 ficam fora dos cinco anos.
    expect(cpdfPaginas(app(PdfConhecer::class)->gerar(cpdfComProcessos(14)))[2])->toContain('Mais 4 de Outros Anos ou Sem Data');
});

it('a junção dos outros relatórios lança quando o programa de PDF trava, para o relatório ser refeito', function () {
    $dir = sys_get_temp_dir().'/trava-'.bin2hex(random_bytes(4));
    mkdir($dir);
    // A junção inteira falha; o conserto do anexo é que trava.
    file_put_contents($dir.'/pdfunite', "#!/bin/sh\nfor f; do :; done\ncase \"\$f\" in */final.pdf) exit 1;; esac\nexec sleep 20\n");
    chmod($dir.'/pdfunite', 0755);
    $path = getenv('PATH');
    putenv("PATH={$dir}:{$path}");
    try {
        expect(fn () => AnexosPdf::juntar('%PDF', ['/tmp/qualquer.pdf'], 1))->toThrow(Symfony\Component\Process\Exception\ProcessTimedOutException::class);
    } finally {
        putenv("PATH={$path}");
        Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
});

it('comprovante que trava o programa de PDF fica de fora sem derrubar o relatório', function () {
    $dir = sys_get_temp_dir().'/trava-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/pdfunite', "#!/bin/sh\nexec sleep 20\n");
    chmod($dir.'/pdfunite', 0755);
    $path = getenv('PATH');
    putenv("PATH={$dir}:{$path}");
    try {
        expect(AnexosPdf::aceito('/tmp/qualquer.pdf', $dir, null, 1))->toBeNull();
    } finally {
        putenv("PATH={$path}");
        Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
});

it('nenhum texto nosso usa travessão, ponto no meio, nem acusa', function (string $tipo) {
    $pedido = $tipo === 'PJ' ? cpdfComProcessos(2) : crePedido('PF', comp: ['listas' => ['pep_cgu' => ['status' => 'Positiva', 'nada_consta' => false, 'versao' => '2026-11',
        'registros' => [['nome' => 'FULANO DE TAL', 'funcao' => 'VEREADOR', 'orgao' => 'MUN. DE SANTOS']]],
        'ue_sancoes' => ['status' => 'Negativa', 'nada_consta' => true], 'uk_sancoes' => ['status' => 'Negativa', 'nada_consta' => true]]]);
    $texto = implode(' ', cpdfPaginas(app(PdfConhecer::class)->gerar($pedido)));

    expect($texto)->not->toContain('—')->not->toContain('–')->not->toContain('·')->not->toMatch('/alto risco|irregular|\btaxas?\b/iu')
        ->not->toContain('529.982.247-25')->not->toContain('comprovantes/')->not->toContain('storage/');
})->with(['PJ', 'PF']);

it('nome de 120 letras e 200 processos não vazam', function () {
    $nome = trim(str_repeat('INDUSTRIA BRASILEIRA DE COMPONENTES ', 3)).' LTDA'.str_repeat('X', 9);
    $pedido = cpdfComProcessos(200, ['nome' => $nome]);
    $cadeia = $pedido->composicao['cadeia'];
    $pessoa = $cadeia['pessoas'][0];
    $cadeia['pessoas'] = array_map(fn (int $i) => ['nome' => "SOCIO NUMERO {$i} ".$nome, 'caminho' => [$nome]] + $pessoa, range(1, 30));
    $pedido->update(['composicao' => ['cadeia' => ['completa' => false, 'cortada' => true, 'motivo' => 'A cadeia passa do limite de pessoas'] + $cadeia] + $pedido->composicao]);

    $pdf = app(PdfConhecer::class)->gerar($pedido->fresh());
    $paginas = cpdfPaginas($pdf);
    cpdfRegua($pdf);

    expect(implode(' ', $paginas))->toContain('Mostramos 10 de 200 processos')->toContain('SOCIO NUMERO 30')
        ->and(substr_count(implode(' ', $paginas), '3ª Vara Cível'))->toBe(10)
        ->and(str_replace(' ', '', $paginas[0]))->toContain(str_replace(' ', '', TextoComprovante::nome($nome)));
});

it('o pedido pronto guarda o veredito da regra e não chama a leitura por IA', function () {
    $pedido = cpdfComProcessos(1);
    app(MontarRelatorio::class)->gerar($pedido);
    $pedido->refresh();

    expect($pedido->status)->toBe('pronto')->and($pedido->semaforo)->toBe('amarelo')
        ->and($pedido->achados)->toMatchArray(['resposta' => 'conferir', 'rotulo' => 'Pontos de Atenção'])->and($pedido->achados['motivos'])->not->toBeEmpty()
        ->and($pedido->paginas)->toBe(AnexosPdf::contar(Storage::disk('local')->get($pedido->arquivo_path)))
        ->and(cpdfPaginas(Storage::disk('local')->get($pedido->arquivo_path))[0])->toContain('Pontos de Atenção');
});

it('o crédito que não veio só diz que voltou quando voltou', function (bool $isento) {
    $pedido = crePedido('PJ', ['_fontes_erro' => ['credito_score_pj' => ['status' => 'fatal']]], ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => true],
        'preco' => ['total' => 54, 'bruto' => 54, 'credito' => 15], 'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj']]] + ($isento ? ['isento' => true] : []));
    $bloco = fn (string $fonte) => ['id' => $fonte, 'documento' => $pedido->documento, 'rotulo' => $fonte, 'fontes' => [$fonte]];
    $pedido->update(['preco_cobrado' => 54, 'composicao' => $pedido->composicao + ['cobertura_prometida' => ['blocos' => [$bloco('pgfn_devedores'), $bloco('credito_score_pj')]]]]);
    App\Models\ConsultaResultado::query()->update(['alvo_documento' => $pedido->documento]);
    // Antes do acerto ninguém diz que voltou.
    expect(implode(' ', cpdfPaginas(app(PdfConhecer::class)->gerar($pedido))))->toContain('O Crédito Não Foi Entregue')->not->toContain('voltou para o seu saldo');
    app(MontarRelatorio::class)->gerar($pedido);
    $texto = implode(' ', cpdfPaginas(Storage::disk('local')->get($pedido->refresh()->arquivo_path)));

    expect((float) data_get($pedido->composicao, 'estornos_parciais.cobertura'))->toBe(27.0)
        ->and($texto)->toContain('O Crédito Não Foi Entregue')
        ->and(str_contains($texto, 'R$ 27,00 voltou para o seu saldo'))->toBe(! $isento);
})->with(['pago' => false, 'isento' => true]);

it('crédito entregue aparece com score, faixa e registros', function () {
    $pedido = crePedido('PJ', ['credito_score_pj' => ['status' => 'Positiva', 'nada_consta' => false, 'score' => 512, 'score_faixa' => 'Regular', 'total_registros' => 1,
        'valor_total' => 'R$ 100,00', 'registros' => [['informante' => 'LOJA EXEMPLO', 'valor' => 'R$ 100,00', 'data_debito' => '2026-01-10']]]],
        ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => true], 'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj']]]);
    $texto = implode(' ', cpdfPaginas(app(PdfConhecer::class)->gerar($pedido)));

    // Com dívida registrada, a fonte não pode ter o sinal de limpa.
    expect(collect(app(PdfConhecer::class)->dados($pedido)['resultado']['fontes'])->firstWhere('chave', 'credito_score_pj'))->toMatchArray(['rotulo' => 'Consta', 'visual' => 'conferir'])
        ->and($texto)->toContain('Score de Crédito')->toContain('512')->toContain('LOJA EXEMPLO')->toContain('R$ 100,00')->not->toContain('Não Foi Entregue');
});

it('os próximos passos apontam a página real de cada achado, mesmo com o detalhe em várias páginas', function () {
    $pedido = cpdfComProcessos(3);
    $debitos = array_map(fn (int $i) => ['inscricao' => "INSC-{$i}", 'valor_divida' => "R$ {$i}.000,00", 'data_inscricao' => '01/02/2024'], range(1, 9));
    $pedido->update(['composicao' => ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [], 'achados' => [
        ['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => null, 'dados' => ['data_nascimento' => '01/02/1960']]]]] + $pedido->composicao]);
    $resultado = App\Models\ConsultaResultado::sole();
    $resultado->update(['resultado_dados' => ['pgfn_devedores' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [['descricao' => 'Tributária', 'debitos' => $debitos]]]] + $resultado->resultado_dados]);
    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar($pedido->fresh()));

    expect(preg_match('/3 processos em TJSP, 1º Grau, com detalhes (?:na|nas) Págs?\. (\d+)(?: e (\d+))?\./u', $paginas[0], $m))->toBe(1);
    $ondeEstao = array_keys(array_filter($paginas, fn (string $p, int $i) => $i > 2 && str_contains($p, '.8.26.0100'), ARRAY_FILTER_USE_BOTH));
    expect(array_map(fn (int $i) => (string) ($i + 1), $ondeEstao))->toBe(array_slice($m, 1))
        // O detalhe começa na página 4, com as dívidas; os processos vêm depois.
        ->and((int) $m[1])->toBeGreaterThan(4)->and($paginas[2])->toContain("Detalhe na Pág. {$m[1]}")
        ->and($paginas[0])->toMatch('/9 dívidas em Dívida Ativa da União, com detalhes (nas Págs\. 4 e 5|a partir da Pág\. 4)\. Se já foi paga/u')
        ->toContain('1 nome parecido entre sócios e administradores, com detalhes na Pág. 2. Compare a data de nascimento com um documento da pessoa.');
});

it('pessoa mostra as empresas dela', function () {
    $pedido = crePedido('PF', ['participacao_societaria' => ['status' => 'Positiva', 'nada_consta' => false, 'participacoes' => [
        ['razao_social' => 'BETA LTDA', 'cnpj' => '11222333000181', 'qualificacao_descricao' => 'Sócio', 'data_entrada' => '2019-05-02', 'situacao_cadastral' => 'ATIVA']], 'encerradas' => []]]);
    $paginas = cpdfPaginas(app(PdfConhecer::class)->gerar($pedido));

    expect($paginas[0])->toContain('O CPF Está Regular?')->toContain('CPF 111.444.777-35')->and($paginas[1])->toContain('Beta LTDA')->toContain('11.222.333/0001-81');
});

it('o relatório do R1 continua no molde dele', function () {
    app()->forgetInstance(LeituraRelatorio::class);
    app()->instance(LeituraRelatorio::class, Mockery::mock(LeituraRelatorio::class, ['escrever' => ['texto' => 'Leitura.', 'origem' => 'regra', 'medicao' => ['solicitada' => false, 'custo_reais' => 0.0]]]));
    $vistas = [];
    View::creator('*', function ($v) use (&$vistas) {
        $vistas[] = $v->name();
    });
    $pedido = crePedido(comp: ['opcoes' => []]);
    app(MontarRelatorio::class)->gerar($pedido);

    expect($vistas)->toContain('reports.relatorio.essencial')->not->toContain('reports.relatorio.conhecer')->and($pedido->refresh()->achados)->not->toHaveKey('resposta');
});

it('empresa indireta sem caminho conhecido não ganha linha até a consultada', function () {
    $ligacoes = function (array $extra) {
        $pedido = crePedido();
        $cadeia = $pedido->composicao['cadeia'];
        $cadeia['empresas'] = [['cnpj' => '11222333000181', 'nome' => 'BETA HOLDING LTDA', 'nivel' => 1, 'situacao' => 'ATIVA'], ['cnpj' => '22333444000181', 'nome' => 'GAMA HOLDING LTDA', 'nivel' => 2, 'situacao' => 'ATIVA'] + $extra];
        $pedido->update(['composicao' => array_replace($pedido->composicao, ['cadeia' => $cadeia])]);
        $pdf = app(PdfConhecer::class);
        $desenho = (new ReflectionMethod($pdf, 'cadeia'))->invoke($pdf, $pedido->fresh(), $pdf->dados($pedido->fresh()))['desenho'];

        return substr_count(base64_decode(Illuminate\Support\Str::after($desenho['linhas'], 'base64,')), 'stroke-dasharray');
    };

    expect($ligacoes(['caminho' => ['ALFA COMERCIO LTDA', 'BETA HOLDING LTDA']]) - $ligacoes([]))->toBe(1);
});

it('no Brasil todo, a grade de tribunais troca dezenas de linhas, e só quem tem processo anexa o original', function () {
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $tribunais = ['tjsp_esaj_primeiro_grau', 'tjmg_pje_primeiro_grau', 'tjal_esaj_primeiro_grau', 'trf6_eproc_primeiro_grau'];
    $pedido = crePedido('PJ', ['trf3_pje_primeiro_grau' => null, 'tjal_esaj_primeiro_grau' => null, '_fontes_erro' => ['tjal_esaj_primeiro_grau' => ['origem' => 'provedor', 'status' => 'erro']],
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => cpdfProcessos(1)], 'tjmg_pje_primeiro_grau' => $limpo, 'trf6_eproc_primeiro_grau' => $limpo],
        ['processos' => ['BR' => $tribunais], 'fora_do_alcance' => ['Só pesquisam pelo número do processo: TJRO PJe 1º grau.']]);
    cpdfComprovante($pedido, 'tjsp_esaj_primeiro_grau');
    cpdfComprovante($pedido, 'tjmg_pje_primeiro_grau');
    $texto = implode(' ', cpdfPaginas(app(PdfConhecer::class)->gerar($pedido->fresh())));

    expect($texto)->toContain('3 de 4 Tribunais Responderam', 'TRF6', 'O Que Esta Busca Não Alcança', 'TJRO PJe 1º grau', 'ORIGINAL tjsp_esaj_primeiro_grau')
        ->not->toContain('ORIGINAL tjmg_pje_primeiro_grau', 'TJMG, 1º Grau');
});
