<?php

use App\Services\Rfb\RepositorioDumpRfb;

/**
 * Download do dump da RFB contra um servidor HTTP LOCAL que corta a primeira resposta de cada faixa
 * no meio — o que a origem passou a fazer em 2026-09 (6 conexões estranguladas a ~20 KB/s: o
 * `CURLOPT_TIMEOUT` matava a faixa ainda andando, e a tentativa seguinte APAGAVA o que já tinha
 * vindo e recomeçava do zero; as cargas de 15/09 e 25/09 morreram assim).
 */
beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/rfbdl_'.bin2hex(random_bytes(4));
    mkdir($this->dir.'/www/2026-09', 0777, true);

    $this->conteudo = random_bytes(9 * 1024 * 1024 + 123); // acima de 8 MB, senão o código baixa com 1 conexão só
    file_put_contents($this->dir.'/www/2026-09/Socios0.zip', $this->conteudo);

    // Router: responde Range; na PRIMEIRA vez que vê cada faixa, manda só metade e cai.
    file_put_contents($this->dir.'/router.php', <<<'PHP'
<?php
$raiz = __DIR__.'/www';
$arquivo = $raiz.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$total = filesize($arquivo);
preg_match('/bytes=(\d+)-(\d+)/', $_SERVER['HTTP_RANGE'] ?? '', $m);
[$a, $b] = $m ? [(int) $m[1], (int) $m[2]] : [0, $total - 1];
file_put_contents(__DIR__.'/pedidos.log', "$a-$b\n", FILE_APPEND);
$marca = __DIR__."/visto_$b";   // pelo FIM: a retomada muda o início, não o fim
$len = $b - $a + 1;
http_response_code(206);
header("Content-Range: bytes $a-$b/$total");
header("Content-Length: $len");
$f = fopen($arquivo, 'rb');
fseek($f, $a);
if (! is_file($marca)) {
    touch($marca);
    echo fread($f, intdiv($len, 2));
    flush();
    exit;                      // conexão cai no meio: curl recebe menos que o Content-Length
}
echo fread($f, $len);
PHP);

    $this->porta = random_int(20000, 40000);
    $this->servidor = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$this->porta}", $this->dir.'/router.php'],
        [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
        $pipes,
    );
    usleep(400_000);

    config([
        'rfb.origem.base_url' => "http://127.0.0.1:{$this->porta}",
        'rfb.download.tentativas' => 3,
    ]);
});

afterEach(function () {
    proc_terminate($this->servidor);
    exec('rm -rf '.escapeshellarg($this->dir));
});

it('usa 2 conexões por padrão — 6 fazem a origem estrangular (medido 2026-09-25)', function () {
    expect((int) config('rfb.download.conexoes'))->toBe(2);
});

it('retoma cada faixa de onde parou em vez de apagar e recomeçar', function () {
    config(['rfb.download.conexoes' => 2]);
    $destino = $this->dir.'/saida.zip';

    $bytes = (new RepositorioDumpRfb)->baixar('2026-09', 'Socios0.zip', $destino, strlen($this->conteudo));

    $pedidos = array_filter(explode("\n", (string) file_get_contents($this->dir.'/pedidos.log')));
    $meio = (int) ceil(strlen($this->conteudo) / 2);

    expect($bytes)->toBe(strlen($this->conteudo))
        ->and(md5_file($destino))->toBe(md5($this->conteudo))
        // 2 faixas cortadas na metade → 2 pedidos originais + 2 RETOMADAS começando no meio de cada.
        ->and($pedidos)->toHaveCount(4)
        ->and($pedidos)->toContain('0-'.($meio - 1))
        ->and(collect($pedidos)->filter(fn ($p) => str_starts_with($p, intdiv($meio, 2).'-')))->toHaveCount(1);
});

it('quando desiste, diz o motivo em vez de só "falhou"', function () {
    config(['rfb.download.conexoes' => 1, 'rfb.download.tentativas' => 1]);

    expect(fn () => (new RepositorioDumpRfb)->baixar('2026-09', 'Socios0.zip', $this->dir.'/x.zip', strlen($this->conteudo)))
        ->toThrow(RuntimeException::class, 'curl');
});
