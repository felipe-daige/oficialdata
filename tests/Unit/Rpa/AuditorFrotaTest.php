<?php

use App\Services\Rpa\AuditorFrota;

/**
 * Auditor dos invariantes da frota de RPA — o "dente 2" da análise de 03/11/2026
 * (docs/plataforma/rpa/organizacao-da-frota.md §5).
 *
 * O que estes testes prendem não é a formatação do relatório: é a diferença entre **FALHA** e
 * **SEM PROVA**, que é a regra mais caprichosa do diretório. Inventário atrasado não quer dizer
 * Chrome morto, e ausência de inventário da frota não quer dizer contêiner fora do compose —
 * acusar nos dois casos ensinaria a operação a ignorar o auditor, que é como um alarme morre.
 */
function frotaLimpa(array $troca = []): array
{
    return array_replace([
        'inventario' => [
            'gerado_em' => '2026-11-03T22:44:00Z',
            'atrasado' => false,
            'chromes' => [
                ['perfil' => '/estado/chromes/tjsp-eproc-processos/perfil', 'display' => ':92', 'pid' => 1, 'desde' => '2026-10-28T01:31:14Z'],
            ],
        ],
        'frota' => [
            'gerado_em' => '2026-11-03T22:44:00Z',
            'conteineres' => [
                ['nome' => 'oficialdata-rpa-1', 'servico' => 'rpa', 'restart' => 'unless-stopped'],
            ],
            'scripts' => [
                ['caminho' => '/app/ferramentas/tjto-atendente.mjs', 'md5' => 'aaa'],
            ],
        ],
        'servicos_compose' => ['rpa', 'rpa-onr'],
        'chromes_catalogados' => [
            'eproc_processos' => ['rotulo' => 'tjsp-eproc-processos', 'perfil' => '/estado/chromes/tjsp-eproc-processos/perfil'],
        ],
        'sinais_vigiados' => ['eproc_tjsp' => 'eproc TJSP'],
        'mapa_venda' => ['certidao_tjsp_criminal_eproc' => ['eproc_tjsp']],
        'repo' => ['tjto-atendente.mjs' => 'aaa'],
        'agora' => '2026-11-03T22:44:00Z',
    ], $troca);
}

/** @return list<array<string, mixed>> */
function achadosDe(array $dados, string $invariante): array
{
    return array_values(array_filter(AuditorFrota::avaliar($dados)['achados'], fn ($a) => $a['invariante'] === $invariante));
}

it('não acusa nada numa frota que cumpre os seis invariantes', function () {
    expect(AuditorFrota::avaliar(frotaLimpa())['achados'])->toBe([]);
});

it('acusa perfil logado fora do volume quando o Chrome está catalogado', function () {
    $dados = frotaLimpa();
    $dados['inventario']['chromes'][0]['perfil'] = '/tmp/login-humano-tjsp-eproc-processos/perfil';
    $dados['chromes_catalogados']['eproc_processos']['perfil'] = '/tmp/login-humano-tjsp-eproc-processos/perfil';

    $achados = achadosDe($dados, 'perfil_em_volume');

    expect($achados)->toHaveCount(1)
        ->and($achados[0]['gravidade'])->toBe('falha')
        ->and($achados[0]['alvo'])->toBe('/tmp/login-humano-tjsp-eproc-processos/perfil')
        ->and($achados[0]['detalhe'])->toContain('tjsp-eproc-processos');
});

it('poupa o perfil descartável de tarefa, e acusa o que envelheceu em /tmp', function () {
    $novo = frotaLimpa();
    $novo['inventario']['chromes'] = [['perfil' => '/tmp/honesto-abc/perfil', 'display' => ':99', 'pid' => 9, 'desde' => '2026-11-03T22:10:00Z']];
    $novo['chromes_catalogados'] = [];
    expect(achadosDe($novo, 'perfil_em_volume'))->toBe([]);

    $velho = $novo;
    $velho['inventario']['chromes'][0]['desde'] = '2026-11-03T18:00:00Z';
    expect(achadosDe($velho, 'perfil_em_volume'))->toHaveCount(1);
});

it('acusa dois Chromes vivos no mesmo perfil', function () {
    $dados = frotaLimpa();
    $dados['inventario']['chromes'][] = ['perfil' => '/estado/chromes/tjsp-eproc-processos/perfil', 'display' => ':93', 'pid' => 2, 'desde' => '2026-11-03T20:00:00Z'];

    $achados = achadosDe($dados, 'um_perfil_um_dono');

    expect($achados)->toHaveCount(1)
        ->and($achados[0]['gravidade'])->toBe('falha')
        ->and($achados[0]['detalhe'])->toContain('2 Chromes');
});

it('acusa dois contêineres montando o mesmo perfil', function () {
    $dados = frotaLimpa();
    $dados['frota']['conteineres'] = [
        ['nome' => 'rpa-ccc-atendente-central', 'servico' => 'rpa-ccc', 'restart' => 'unless-stopped', 'perfis' => ['rpa-perfil-ccc']],
        ['nome' => 'rpa-humano-ccc', 'servico' => 'rpa-humano', 'restart' => 'unless-stopped', 'perfis' => ['rpa-perfil-ccc']],
    ];
    $dados['servicos_compose'] = ['rpa-ccc', 'rpa-humano'];

    $achados = achadosDe($dados, 'um_perfil_um_dono');

    expect($achados)->toHaveCount(1)
        ->and($achados[0]['alvo'])->toBe('rpa-perfil-ccc')
        ->and($achados[0]['detalhe'])->toContain('rpa-humano-ccc');
});

it('acusa contêiner fora do compose e contêiner que não volta do reboot', function () {
    $dados = frotaLimpa();
    $dados['frota']['conteineres'] = [
        ['nome' => 'rpa-humano-ccc', 'servico' => null, 'restart' => 'no'],
        ['nome' => 'oficialdata-rpa-sigef-1', 'servico' => 'rpa-sigef', 'restart' => 'no'],
    ];
    $dados['servicos_compose'] = ['rpa-sigef'];

    expect(achadosDe($dados, 'container_no_compose'))->toHaveCount(1)
        ->and(achadosDe($dados, 'container_no_compose')[0]['alvo'])->toBe('rpa-humano-ccc')
        ->and(achadosDe($dados, 'container_reinicia_sozinho'))->toHaveCount(2);
});

it('acusa script de produção ausente do repositório e, separado, o divergente', function () {
    $dados = frotaLimpa();
    $dados['frota']['scripts'] = [
        ['caminho' => '/app/tjto-atendente.mjs', 'md5' => 'aaa'],
        ['caminho' => '/app/sigef-smoke.mjs', 'md5' => 'zzz'],
        ['caminho' => '/app/tjto-medir.mjs', 'md5' => 'bbb'],
    ];
    $dados['repo'] = ['tjto-atendente.mjs' => 'aaa', 'sigef-smoke.mjs' => 'yyy'];

    $ausentes = achadosDe($dados, 'codigo_fora_do_repo');
    $divergentes = achadosDe($dados, 'codigo_divergente_do_repo');

    expect($ausentes)->toHaveCount(1)
        ->and($ausentes[0]['alvo'])->toBe('/app/tjto-medir.mjs')
        ->and($divergentes)->toHaveCount(1)
        ->and($divergentes[0]['alvo'])->toBe('/app/sigef-smoke.mjs')
        ->and($divergentes[0]['detalhe'])->toContain('docker/rpa');
});

it('inventário atrasado é SEM PROVA, e não vira acusação de perfil nem de dono', function () {
    $dados = frotaLimpa();
    $dados['inventario']['atrasado'] = true;
    $dados['inventario']['chromes'] = [
        ['perfil' => '/tmp/login-humano-tjsp-eproc-processos/perfil', 'display' => ':92', 'pid' => 1, 'desde' => '2026-10-28T01:31:14Z'],
        ['perfil' => '/tmp/login-humano-tjsp-eproc-processos/perfil', 'display' => ':93', 'pid' => 2, 'desde' => '2026-10-28T01:31:14Z'],
    ];

    $r = AuditorFrota::avaliar($dados);

    expect(array_column($r['achados'], 'invariante'))->not->toContain('perfil_em_volume')
        ->and(array_column($r['achados'], 'invariante'))->not->toContain('um_perfil_um_dono')
        ->and(array_column($r['sem_prova'], 'invariante'))->toContain('perfil_em_volume');
});

it('frota sem inventário é SEM PROVA de contêiner e de código, sem parar o resto', function () {
    $dados = frotaLimpa(['frota' => []]);
    $dados['inventario']['chromes'][] = ['perfil' => '/estado/chromes/tjsp-eproc-processos/perfil', 'display' => ':93', 'pid' => 2, 'desde' => '2026-11-03T20:00:00Z'];

    $r = AuditorFrota::avaliar($dados);

    expect(array_column($r['sem_prova'], 'invariante'))->toContain('container_no_compose')
        ->and(array_column($r['sem_prova'], 'invariante'))->toContain('codigo_fora_do_repo')
        ->and(array_column($r['achados'], 'invariante'))->toContain('um_perfil_um_dono');
});

it('acusa Chrome catalogado sem processo vivo e perfil vivo sem rótulo no catálogo', function () {
    $dados = frotaLimpa();
    $dados['inventario']['chromes'] = [
        ['perfil' => '/estado/chromes/sefaz-sp-isolado/perfil', 'display' => ':95', 'pid' => 3, 'desde' => '2026-11-02T04:14:23Z'],
    ];

    expect(achadosDe($dados, 'chrome_catalogado_ausente'))->toHaveCount(1)
        ->and(achadosDe($dados, 'chrome_catalogado_ausente')[0]['alvo'])->toBe('tjsp-eproc-processos')
        ->and(achadosDe($dados, 'perfil_sem_rotulo'))->toHaveCount(1)
        ->and(achadosDe($dados, 'perfil_sem_rotulo')[0]['alvo'])->toBe('/estado/chromes/sefaz-sp-isolado/perfil');
});

it('acusa fonte à venda cujo sinal ninguém vigia', function () {
    $dados = frotaLimpa();
    $dados['mapa_venda']['mte_certidao_debitos'] = ['mte'];

    $achados = achadosDe($dados, 'venda_sem_vigia');

    expect($achados)->toHaveCount(1)
        ->and($achados[0]['alvo'])->toBe('mte_certidao_debitos')
        ->and($achados[0]['detalhe'])->toContain('mte');
});

it('devolve o resumo com a contagem por gravidade', function () {
    $dados = frotaLimpa(['frota' => []]);
    $dados['inventario']['chromes'][] = ['perfil' => '/estado/chromes/tjsp-eproc-processos/perfil', 'display' => ':93', 'pid' => 2, 'desde' => '2026-11-03T20:00:00Z'];

    $r = AuditorFrota::avaliar($dados);

    expect($r['resumo']['falhas'])->toBe(count($r['achados']))
        ->and($r['resumo']['sem_prova'])->toBe(count($r['sem_prova']))
        ->and($r['resumo']['falhas'])->toBeGreaterThan(0);
});

/**
 * 🔴 O auditor roda ONDE O REPOSITÓRIO NÃO ESTÁ — medido em 03/11/2026, na primeira corrida real.
 *
 * O `app-1` monta `app/`, `config/`, `routes/`, `resources/`, `database/` e `public/*`; **não**
 * monta `docker/` nem o `docker-compose.yml`. A primeira versão lia os dois do disco e acusou
 * 33 scripts "fora do repositório" e os 10 contêineres "fora do compose" — todos falsos, porque o
 * que faltava eram os arquivos de referência, não a conformidade da frota.
 *
 * É o caso mais perigoso de alarme: ele acusa TUDO, e um alarme que acusa tudo é desligado.
 */
it('sem índice do repositório, código é SEM PROVA e não vira acusação em massa', function () {
    $dados = frotaLimpa(['repo' => []]);
    $dados['frota']['scripts'] = [
        ['caminho' => '/app/tjto-atendente.mjs', 'md5' => 'aaa'],
        ['caminho' => '/app/sigef-smoke.mjs', 'md5' => 'zzz'],
    ];

    $r = AuditorFrota::avaliar($dados);

    expect(array_column($r['achados'], 'invariante'))->not->toContain('codigo_fora_do_repo')
        ->and(array_column($r['achados'], 'invariante'))->not->toContain('codigo_divergente_do_repo')
        ->and(array_column($r['sem_prova'], 'invariante'))->toContain('codigo_fora_do_repo');
});

it('sem a lista de serviços, contêiner fora do compose é SEM PROVA — mas restart segue auditado', function () {
    $dados = frotaLimpa(['servicos_compose' => []]);
    $dados['frota']['conteineres'] = [['nome' => 'rpa-humano-ccc', 'servico' => null, 'restart' => 'no']];

    $r = AuditorFrota::avaliar($dados);

    expect(array_column($r['achados'], 'invariante'))->not->toContain('container_no_compose')
        ->and(array_column($r['sem_prova'], 'invariante'))->toContain('container_no_compose')
        ->and(array_column($r['achados'], 'invariante'))->toContain('container_reinicia_sozinho');
});

it('prefere o índice do repositório que o inventário do host trouxe', function () {
    $dados = frotaLimpa();
    $dados['repo'] = ['sigef-smoke.mjs' => 'zzz'];
    $dados['frota']['repo'] = ['sigef-smoke.mjs' => 'yyy'];
    $dados['frota']['servicos_compose'] = ['rpa', 'rpa-onr'];
    $dados['frota']['scripts'] = [['caminho' => '/app/sigef-smoke.mjs', 'md5' => 'zzz']];

    $achados = achadosDe($dados, 'codigo_divergente_do_repo');

    expect($achados)->toHaveCount(1)->and($achados[0]['alvo'])->toBe('/app/sigef-smoke.mjs');
});

it('prefere a lista de serviços que o inventário do host trouxe', function () {
    $dados = frotaLimpa(['servicos_compose' => []]);
    $dados['frota']['servicos_compose'] = ['rpa'];
    $dados['frota']['conteineres'] = [['nome' => 'oficialdata-rpa-1', 'servico' => 'rpa', 'restart' => 'unless-stopped']];

    $r = AuditorFrota::avaliar($dados);

    expect(array_column($r['achados'], 'invariante'))->not->toContain('container_no_compose')
        ->and(array_column($r['sem_prova'], 'invariante'))->not->toContain('container_no_compose');
});
