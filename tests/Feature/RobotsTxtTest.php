<?php

use App\Support\Marca;

/**
 * O `robots.txt` existe em DOIS lugares, e é assim de propósito enquanto a imagem não for
 * reconstruída sem o dela:
 *
 * 1. a rota `/robots.txt` (`routes/web.php`), que deriva o `Sitemap:` de `Marca::url()`;
 * 2. o arquivo `public/robots.txt`, montado `:ro` no container de produção.
 *
 * Quem responde ao robô é o **arquivo**: o nginx serve o estático antes de a requisição chegar ao
 * PHP. A rota é a fonte de verdade declarada e a que ninguém executa — e é por isso que ela
 * precisa de teste próprio: se ela apodrecer sem ninguém notar, o dia em que o mount sair (ou a
 * imagem for reconstruída) o produto passa a anunciar o que estiver escrito nela.
 *
 * O teste NÃO lê `public_path()` de propósito: `public/robots.txt` não é bind-mount no container
 * de teste, então ali `public_path()` devolve a cópia da IMAGEM, não a do repositório — e a da
 * imagem anuncia `https://fiscaldock.com/sitemap.xml`, um domínio que nunca foi nosso. Comparar
 * contra ela mediria a imagem, não o código. A cópia estática é conferida no deploy; ver
 * `docs/operacao/migracao-dominio.md`.
 */
it('deriva o Sitemap do domínio corrente, sem escrever domínio à mão', function () {
    $corpo = $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('content-type', 'text/plain; charset=utf-8')
        ->getContent();

    expect($corpo)->toContain('Sitemap: '.Marca::url('/sitemap.xml'));
});

it('nunca anuncia um domínio abandonado', function () {
    $corpo = (string) $this->get('/robots.txt')->assertOk()->getContent();

    // `fiscaldock.com` (sem `.br`) nunca pertenceu ao produto e mesmo assim é o que a imagem
    // carrega; `fiscaldock.com.br` e `portdata.com.br` são legados que hoje só devolvem 301.
    foreach (['fiscaldock.com', 'portdata.com.br'] as $abandonado) {
        expect($corpo)->not->toContain($abandonado);
    }
})->skip(
    fn () => str_contains((string) config('app.url'), 'fiscaldock.com'),
    'ambiente ainda aponta APP_URL para o domínio legado — nada a proteger aqui',
);

it('bloqueia as áreas que não devem ser indexadas', function () {
    $corpo = (string) $this->get('/robots.txt')->assertOk()->getContent();

    expect($corpo)
        ->toContain('Disallow: /app/')
        ->toContain('Disallow: /api/');
});

it('tira as exportações e a remoção da consulta pública do alcance do crawler', function () {
    // 15/12/2026: o Googlebot pedia 1.000 a 1.700 exportações por hora (PDF, CSV, JSON) e a tela de
    // remoção, com a CPU da VPS limitada pela Hostinger. A página da consulta segue indexável.
    $corpo = (string) $this->get('/robots.txt')->assertOk()->getContent();

    expect($corpo)->toContain("Disallow: /consulta/*/export/\n")
        ->toContain("Disallow: /consulta/*/remocao\n")
        ->not->toContain('Disallow: /consulta/\n');
});

it('o ExaSearchBot fica fora da consulta pública, e os outros robôs continuam lendo as páginas', function () {
    // 15/12/2026: ~2 pedidos por segundo em /consulta/{cnpj}, de muitos IPs, derrubaram a produção.
    $corpo = (string) $this->get('/robots.txt')->assertOk()->getContent();

    expect($corpo)->toContain("User-agent: ExaSearchBot\nDisallow: /consulta/\nDisallow: /app/\nDisallow: /api/\n\nUser-agent: *\n")
        ->and(explode("User-agent: *\n", $corpo)[1])->not->toContain("Disallow: /consulta/\n");
});
