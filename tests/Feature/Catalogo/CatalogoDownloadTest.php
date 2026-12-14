<?php

use App\Models\User;
use App\Support\CatalogoComercialArquivo;
use Illuminate\Support\Facades\File;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O download do catálogo comercial na vitrine de consultas.
 *
 * A peça já existia em PDF, mas só quem tinha shell no servidor conseguia pegá-la. O botão ao lado
 * dos filtros põe o mesmo arquivo na mão de quem está na tela — inclusive do cliente, que costuma
 * ser quem precisa mandar a lista adiante.
 *
 * 🔴 **Sem gate de plano, de propósito** (decisão do Felipe, 2026-09-15: "qualquer um pode baixar
 * esse catálogo"). O que o PDF contém é preço de TABELA e nome de fonte — a mesma informação que a
 * vitrine já mostra a todo mundo, e que a landing publica sem login. Gatear o papel enquanto a tela
 * é aberta seria cerimônia sem segredo a proteger.
 *
 * 🔴 **Pasta de verdade, e não `Storage::fake('local')`.** A primeira versão destes testes usava o
 * fake e ficou verde seis vezes sobre um defeito real: o disco `local` do Laravel tem root em
 * `storage/app/private`, e o catálogo mora em `storage/app/catalogo`, que é o volume compartilhado
 * com o contêiner de RPA. O fake cria um disco temporário próprio e nunca encosta nessa
 * divergência — em produção a busca devolvia `null` com o PDF no lugar certo. Fake de disco não
 * prova caminho.
 */
beforeEach(function () {
    $this->pastaCatalogo = storage_path('framework/testing/catalogo-'.uniqid());
    File::ensureDirectoryExists($this->pastaCatalogo);
    config()->set('catalogo.pasta', $this->pastaCatalogo);
});

afterEach(function () {
    File::deleteDirectory($this->pastaCatalogo);
});

function gravarCatalogo(string $nome, string $conteudo = '%PDF-1.4 fixture'): string
{
    $caminho = test()->pastaCatalogo.'/'.$nome;
    File::put($caminho, $conteudo);

    return $caminho;
}

it('entrega o catálogo em PDF a qualquer usuário autenticado', function () {
    gravarCatalogo('catalogo-consultas-20260914.pdf');

    $resposta = $this->actingAs(User::factory()->create())
        ->get('/app/consultas/catalogo.pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // Nome ESTÁVEL no disco do cliente: o arquivo do servidor carrega a data da geração
    // (`catalogo-consultas-20260914.pdf`), que é ruído para quem baixa — e muda a cada regeração,
    // enchendo a pasta de Downloads de cópias com nomes diferentes do mesmo documento.
    expect($resposta->headers->get('content-disposition'))
        ->toContain(CatalogoComercialArquivo::NOME_DOWNLOAD);
});

it('procura o PDF na mesma pasta em que o comando o grava', function () {
    // 🔴 O teste que faltava quando o defeito passou. `catalogo:pdf` escreve aqui e o contêiner de
    // RPA imprime o PDF de volta no mesmo lugar (`/dados/app/catalogo` lá); se a leitura procurar
    // noutro root, o botão some em produção com o arquivo no disco.
    config()->set('catalogo.pasta', null);

    expect(CatalogoComercialArquivo::pasta())->toBe(storage_path('app/catalogo'));
});

it('exige login, como toda a área /app', function () {
    gravarCatalogo('catalogo-consultas-20260914.pdf');

    $this->get('/app/consultas/catalogo.pdf')->assertRedirect('/login');
});

it('entrega a geração MAIS RECENTE quando há várias no disco', function () {
    // O comando não apaga a anterior: o nome carrega a data, então convivem. Servir a ordem
    // alfabética é servir a mais nova — e é o que o teste trava, porque uma peça velha na mão do
    // cliente anuncia preço que a vitrine não pratica mais.
    gravarCatalogo('catalogo-consultas-20260901.pdf', 'velho');
    gravarCatalogo('catalogo-consultas-20260914.pdf', 'novo');

    // `BinaryFileResponse` não carrega o corpo em memória (é o ponto dele — 2 MB não passam pelo
    // PHP), então quem responde "qual arquivo saiu" é o próprio arquivo servido.
    $resposta = $this->actingAs(User::factory()->create())
        ->get('/app/consultas/catalogo.pdf')
        ->assertOk();

    expect(File::get($resposta->baseResponse->getFile()->getPathname()))->toBe('novo');
});

it('responde 404 quando nenhuma geração existe, em vez de baixar arquivo vazio', function () {
    $this->actingAs(User::factory()->create())
        ->get('/app/consultas/catalogo.pdf')
        ->assertNotFound();
});

it('ignora o HTML intermediário que mora na mesma pasta', function () {
    // `catalogo:pdf` grava o HTML e o `imprimir.js` ao lado do PDF, no volume que o contêiner de
    // RPA enxerga. Servir o HTML de 5 MB como se fosse o PDF é o engano que este teste barra.
    gravarCatalogo('catalogo-consultas-20260914.html', '<html>');
    gravarCatalogo('imprimir.js', 'console.log(1)');

    $this->actingAs(User::factory()->create())
        ->get('/app/consultas/catalogo.pdf')
        ->assertNotFound();
});

it('oferece o download ao lado dos filtros da vitrine', function () {
    gravarCatalogo('catalogo-consultas-20260914.pdf');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    $html = $this->actingAs(User::factory()->create())
        ->get('/app/consultas')
        ->assertOk()
        ->getContent();

    // `route()` devolve URL absoluta, então o href casa pelo caminho e não pela barra inicial.
    expect($html)->toContain(route('app.consulta.catalogo-pdf'))
        ->and($html)->toContain('id="catalogo-baixar-pdf"');

    // Ao lado ESQUERDO do botão de filtros, que é onde o Felipe pediu.
    expect(strpos($html, 'id="catalogo-baixar-pdf"'))
        ->toBeLessThan(strpos($html, 'id="catalogo-filtros-toggle"'));
});

it('esconde o botão quando o catálogo ainda não foi gerado', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    // Instalação nova, ou volume recém-criado: a vitrine não pode prometer um download que a rota
    // responderia com 404. A view pergunta ao MESMO `CatalogoComercialArquivo` que a rota usa.
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    expect($html)->not->toContain('id="catalogo-baixar-pdf"')
        // E o resto da faixa de filtros continua de pé — some o botão, não a linha.
        ->and($html)->toContain('id="catalogo-filtros-toggle"');
});

it('mantém busca, catálogo e filtros com a mesma altura', function () {
    gravarCatalogo('catalogo-consultas-20260914.pdf');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    // 🔴 `items-stretch` é o que amarra os três. Medido no navegador em 2026-09-15: com
    // `items-center` o botão do catálogo ficava 32px contra 38px dos vizinhos NO CELULAR, onde o
    // rótulo some e sobra o ícone de 14px — menor que a linha de texto de 20px. No desktop os três
    // já batiam, então o defeito só aparecia na largura que ninguém abre para conferir.
    //
    // O teste trava a CLASSE porque altura se mede em navegador, e o que o navegador obedece é
    // ela. Trocar de volta para `items-center` fica vermelho aqui.
    // Só a asserção positiva: `items-center` aparece em dezenas de outros blocos da mesma página,
    // e proibi-lo globalmente quebraria por causa de marcação que não tem nada a ver com esta linha.
    expect($html)->toContain('<div class="catalogo-busca-acoes flex items-stretch gap-2">');
});
