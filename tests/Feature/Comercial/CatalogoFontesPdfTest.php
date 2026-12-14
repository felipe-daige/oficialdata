<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Comercial\CatalogoFontesPdf;
use App\Services\Consultas\FonteRegistry;
use Symfony\Component\Process\Process;

it('separa disponibilidade na plataforma de endpoint API e exclui preços e fontes privadas', function () {
    config()->set('advocacia.esferas.score_credito_pf', 'privada');
    $base = ['estado' => 'disponivel', 'estado_label' => 'Disponível', 'tipos_pessoa' => ['PF'], 'preco_cheio' => 98765.43];
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('grupos')->once()->withNoArgs()->andReturn([
        'judicial' => ['label' => 'Certidões judiciais', 'fontes' => [
            ['chave' => 'certidao_tjmt_civel', 'nome' => 'Certidão Cível de 1º Grau (TJMT)'] + $base,
            ['chave' => 'cndt', 'nome' => 'CNDT'] + $base,
            ['chave' => 'certidao_tjmt_criminal', 'nome' => 'TJMT pausada', 'estado' => 'manutencao', 'estado_label' => 'Em manutenção'] + $base,
            ['chave' => 'score_credito_pf', 'nome' => 'Score privado de controle'] + $base,
        ]],
    ]);
    $spec = Mockery::mock(EspecificacaoApi::class);
    $spec->shouldReceive('chaveFonte')->andReturn('cndt');
    $spec->shouldReceive('nome')->andReturn('CNDT');
    $spec->shouldReceive('slug')->andReturn('cndt');
    $spec->shouldReceive('integravel')->andReturnTrue();
    $spec->shouldReceive('estado')->andReturn('beta');
    $apis = Mockery::mock(CatalogoApisProprias::class);
    // `publicas()` é indexado pelo slug; `canonicas()` pela chave da fonte (10/11/2026).
    $apis->shouldReceive('publicas')->andReturn(['cndt' => $spec]);
    $apis->shouldReceive('canonicas')->andReturn(['cndt' => $spec]);
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('get')->andReturnNull();
    $servico = new CatalogoFontesPdf($catalogo, $apis, $registry);
    $dados = $servico->dados('Nelson');
    $fontes = collect($dados['grupos']['judicial']['fontes'])->keyBy('chave');

    expect($dados['total'])->toBe(3)
        ->and($dados['disponiveis'])->toBe(2)
        ->and($dados['sobConsulta'])->toBe(1)
        ->and($fontes->get('certidao_tjmt_civel')['canal'])->toBe('Plataforma')
        ->and($fontes->get('cndt')['canal'])->toBe('API · beta')
        ->and($fontes->get('certidao_tjmt_criminal')['canal'])->toBe('Sob consulta')
        ->and(json_encode($dados))->not->toContain('preco', '98765', 'Score privado de controle')
        ->and($dados['novasTjmt'])->toHaveCount(1);

    $arquivo = tempnam(sys_get_temp_dir(), 'fontes-nelson-');
    try {
        file_put_contents($arquivo, $servico->render($dados));
        $processo = new Process(['pdftotext', '-layout', $arquivo, '-']);
        $processo->mustRun();
        $texto = preg_replace('/\s+/u', ' ', $processo->getOutput());
        $paginas = array_values(array_filter(explode("\f", $processo->getOutput()), fn ($p) => trim($p) !== ''));
        expect($texto)->toContain('Nelson', 'TJMT', 'TRT23', 'CNDT', 'API a alinhar', 'Site oficial', 'Telefone e WhatsApp')
            ->not->toContain('R$', 'Brasil Salomão', 'R$ 699', 'Score privado de controle', 'token de acesso:')
            ->and(preg_replace('/\s+/u', ' ', $paginas[1]))->toMatch('/Contato institucional\s+'.count($paginas).'\b/');
    } finally {
        @unlink($arquivo);
    }
});
