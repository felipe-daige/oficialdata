<?php

use App\Services\Leiloes\BiasiLeiloes;
use App\Services\Leiloes\D1Lance;
use App\Services\Leiloes\FrazaoLeiloes;
use App\Services\Leiloes\GloboLeiloes;
use App\Services\Leiloes\GrupoLance;
use App\Services\Leiloes\LeiloesJudiciais;
use App\Services\Leiloes\MegaLeiloes;
use App\Services\Leiloes\WebLeiloes;
use App\Services\Leiloes\ZukLeiloes;

return [
    'ativo' => env('LEILOES_ATIVO', false),
    'fontes' => [
        'mega' => [
            'classe' => MegaLeiloes::class,
            'hosts' => ['www.megaleiloes.com.br'],
            'proibidos' => ['/login'],
            'queries_proibidas' => ['pagina-habilitados', 'pagina-lances'],
            'minimo' => 50,
            'pausa' => 1,
        ],
        'zuk' => [
            'classe' => ZukLeiloes::class,
            'hosts' => ['www.portalzuk.com.br'],
            'proibidos' => ['/ajax-lote', '/ajax-modal', '/edital', '/auditorio-virtual', '/minha-conta'],
            'queries_proibidas' => [],
            'minimo' => 20,
            // Com 1 s a Zuk respondeu 429 em 01/01/2027.
            'pausa' => 6,
        ],
        'biasi' => [
            'classe' => BiasiLeiloes::class,
            'hosts' => ['www.biasileiloes.com.br'],
            'proibidos' => [],
            'queries_proibidas' => [],
            'minimo' => 8,
            'pausa' => 1,
        ],
        'frazao' => [
            'classe' => FrazaoLeiloes::class,
            'hosts' => ['www.frazaoleiloes.com.br'],
            'proibidos' => ['/Auction/Index', '/Comitente/Dashboard'],
            'queries_proibidas' => [],
            'minimo' => 4,
            'pausa' => 1,
        ],
        'globo' => [
            'classe' => GloboLeiloes::class,
            'hosts' => ['globoleiloes.com.br'],
            'proibidos' => [],
            'queries_proibidas' => [],
            'minimo' => 5,
            'pausa' => 1,
        ],
        'grupolance' => [
            'classe' => GrupoLance::class,
            'hosts' => ['www.grupolance.com.br'],
            'proibidos' => ['/entrar', '/temp', '/search', '/ajax', '/auditorio'],
            'queries_proibidas' => [],
            'minimo' => 4,
            'pausa' => 1,
        ],
        'web' => [
            'classe' => WebLeiloes::class,
            'hosts' => ['www.webleiloes.com.br'],
            'proibidos' => [],
            'queries_proibidas' => [],
            'minimo' => 6,
            'pausa' => 1,
        ],
        // A página seguinte das listas ("?pagina=") é fechada pelo robots e não é pedida.
        'judiciais' => [
            'classe' => LeiloesJudiciais::class,
            'hosts' => ['www.leiloesjudiciais.com.br'],
            'proibidos' => ['/busca'],
            'queries_proibidas' => ['amp', 's', 'search', 'replytocom', 'pagina'],
            'minimo' => 20,
            'pausa' => 1,
        ],
        // O robots da D1 pede 20 segundos entre páginas: a leitura leva cerca de 25 minutos.
        'dlance' => [
            'classe' => D1Lance::class,
            'hosts' => ['d1lance.com.br'],
            'proibidos' => [],
            'queries_proibidas' => [],
            'minimo' => 2,
            'pausa' => 20,
        ],
    ],
    'queda_maxima' => 0.5,
    'rua' => ['minimo' => 5, 'faixa' => [0.75, 1.33]],
    // Prédio sem três vendas em 12 meses: a mesma regra em 24 meses erra menos que a rua.
    'predio' => ['meses' => 24, 'tolerancia' => 0.15, 'minimo' => 3, 'faixa' => [0.75, 1.33]],
    // Anúncio sem a área total, ou que repete a privativa no lugar dela: compara com apartamentos do prédio em que a área construída do IPTU é
    // compatível. Fora destes tamanhos o erro cresce. Medição de 02/01/2027 em docs/produtos/leiloes.md
    'area_estimada' => [
        'privativa' => [30, 120], 'proporcao' => 1.6, 'limites' => [1.25, 2.1], 'tolerancia' => 0.08,
        'meses' => 24, 'minimo' => 3, 'faixa' => [0.75, 1.33],
    ],
    'geosampa' => ['url' => 'https://wfs.geosampa.prefeitura.sp.gov.br/geoserver/ows', 'timeout' => 20],
];
