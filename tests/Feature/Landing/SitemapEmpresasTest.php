<?php

use App\Services\Rfb\CnpjIndexavel;
use App\Support\Marca;
use Carbon\CarbonImmutable;

use function Pest\Laravel\get;

function fakeCnpjIndexavel(int $total, array $pagina = [], ?string $publicadaEm = '2026-09-28 18:30:00'): void
{
    app()->instance(CnpjIndexavel::class, new class($total, $pagina, $publicadaEm) extends CnpjIndexavel
    {
        public array $pedidas = [];

        public function __construct(private int $t, private array $p, private ?string $em) {}

        public function disponivel(): bool
        {
            return $this->t > 0;
        }

        public function total(): int
        {
            return $this->t;
        }

        public function pagina(int $pagina, int $tamanho): array
        {
            $this->pedidas[] = [$pagina, $tamanho];

            return $this->p;
        }

        public function publicadaEm(): ?CarbonImmutable
        {
            return $this->em === null ? null : CarbonImmutable::parse($this->em);
        }
    });
}

it('divide a lista curada em sitemaps de 50 mil urls', function () {
    fakeCnpjIndexavel(120000);

    $xml = get('/sitemap-empresas.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->getContent();

    expect(substr_count($xml, '<sitemap>'))->toBe(3)
        ->and($xml)->toContain('<loc>'.Marca::url('/sitemap-empresas-3.xml').'</loc>')
        ->and($xml)->toContain('<lastmod>2026-09-28</lastmod>')
        ->and($xml)->not->toContain('sitemap-empresas-4.xml');
});

it('lista a pagina publica de cada cnpj da faixa pedida', function () {
    fakeCnpjIndexavel(120000, ['33000167000101', '00000000000191']);

    $xml = get('/sitemap-empresas-2.xml')->assertOk()->getContent();

    expect(app(CnpjIndexavel::class)->pedidas)->toBe([[2, 50000]])
        ->and(substr_count($xml, '<url>'))->toBe(2)
        ->and($xml)->toContain('<loc>'.Marca::url('/consulta/33000167000101').'</loc>')
        ->and($xml)->toContain('<lastmod>2026-09-28</lastmod>');
});

it('responde 404 para pagina fora da lista', function () {
    fakeCnpjIndexavel(120000);

    get('/sitemap-empresas-4.xml')->assertNotFound();
    get('/sitemap-empresas-0.xml')->assertNotFound();
});

it('publica indice vazio e valido quando a base local nao existe', function () {
    fakeCnpjIndexavel(0);

    $xml = get('/sitemap-empresas.xml')->assertOk()->getContent();

    expect($xml)->toContain('<sitemapindex')
        ->and($xml)->not->toContain('<sitemap>');
});

it('anuncia os dois sitemaps no robots', function () {
    get('/robots.txt')->assertOk()
        ->assertSee('Sitemap: '.Marca::url('/sitemap.xml'), false)
        ->assertSee('Sitemap: '.Marca::url('/sitemap-empresas.xml'), false);
});
