<?php

namespace App\Support\Investigacao;

/**
 * O quadro que o usuário arrumou, desenhado no servidor para caber no PDF.
 *
 * 🔴 **A posição é a DELE, não uma nova.** O canvas guarda `grafo.nos[] = {id, x, y}` — arrastar
 * um card é uma decisão de leitura (quem fica perto de quem), e refazer o layout aqui entregaria
 * um desenho que ninguém reconhece. Nó sem posição salva (expansão que o usuário nunca moveu)
 * cai numa coluna à direita, em vez de sumir.
 *
 * Por que GD e não o PNG do navegador: `#inv-exportar` roda no cliente, com sessão e canvas. O PDF
 * é gerado no servidor, e às vezes em fila — não há tela. GD lê o mesmo `grafo` do banco e produz
 * o mesmo arranjo sem browser, sem sessão e sem headless.
 *
 * Medidas espelham o canvas (`.inv-no` = 280×138, `COLUNA` = 480). Supersampling 2× e
 * `imagescale` no fim: GD não antialiasa linha grossa, e o traço serrilhado aparece impresso.
 */
final class GrafoImagem
{
    private const LARGURA_NO = 280;

    /**
     * ⚠️ O card DESENHADO é mais baixo que o do canvas (138) de propósito: no navegador a altura
     * sobra para hover, botões e chips; no papel ela só afasta os nós e obriga a reduzir a figura
     * inteira. A POSIÇÃO salva pelo usuário não muda — só a caixa encolhe.
     */
    private const ALTURA_NO = 104;

    private const MARGEM = 48;

    private const SUPER = 2;

    /**
     * Tamanho do título do card em unidades do mundo (o `17 * $s` de `no()`).
     *
     * Serve de régua: multiplicado pela escala com que a figura chega ao papel, dá o corpo em
     * pontos com que o nome do alvo será impresso.
     */
    public const TITULO_MUNDO = 17.0;

    /**
     * 🔴 **Piso de legibilidade, em pontos.** Abaixo disso o rótulo do card não se lê no papel, e
     * uma figura sem rótulo legível não é "referência" — é enfeite. Medido no caso 20
     * (2026-08-27): 87 nós num quadro de 4.120 × 10.583 chegam à página com escala 0,125, ou seja
     * título de 2,1 pt. Quando o piso não é alcançado, o desenho tem de ser recortado (`ramo()`)
     * ou assumir-se miniatura sem texto (`mapa()`), nunca encolhido em silêncio.
     */
    public const PISO_PT = 9.0;

    /**
     * 🔴 Teto de área da tela de desenho, em pixels.
     *
     * Era 40 MP. Truecolor gasta 4 bytes por pixel, o que são 160 MB só na primeira tela — e o
     * `imagescale` do fim aloca a segunda. O caso 20 estourava o `memory_limit=256M` do container
     * em `imagecreatetruecolor` antes de o dompdf sequer começar:
     * `Allowed memory size of 268435456 bytes exhausted`.
     *
     * 🔴 O teto tem de valer também para o LADO DE LÁ: a 12 MP quem estourava passava a ser o
     * dompdf, `tried to allocate 48017761 bytes` em `Cpdf.php`, porque a imagem entra no PDF
     * descomprimida. E é gasto sem retorno — a figura ocupa ~531 pt na página, que a 200 dpi são
     * ~1.475 px de largura. Acima de 4 MP não se ganha um pixel visível, só memória.
     */
    private const AREA_MAXIMA = 4_000_000;

    /** Paleta do canvas — `COR_CLASSE` em `public/js/investigacao.js`. */
    private const CORES = [
        'raiz' => ['fundo' => '#1e4679', 'borda' => '#1e4679', 'texto' => '#ffffff', 'sub' => '#c7d7ec'],
        'empresa' => ['fundo' => '#e2f3f0', 'borda' => '#7fc2b6', 'texto' => '#0f766e', 'sub' => '#57807a'],
        'pessoa' => ['fundo' => '#e7eefa', 'borda' => '#93b0d6', 'texto' => '#1e4679', 'sub' => '#6b82a3'],
        'bem' => ['fundo' => '#eef6ee', 'borda' => '#9dc79d', 'texto' => '#2f6b32', 'sub' => '#6b8a6d'],
        'hipotese' => ['fundo' => '#fef3c7', 'borda' => '#e3b95f', 'texto' => '#92400e', 'sub' => '#a9793f'],
        'informacao' => ['fundo' => '#ffffff', 'borda' => '#cbd5e1', 'texto' => '#475569', 'sub' => '#8b97a5'],
        // Pasta de folhas (`Telefones · 10`). Azul-contato claro, como no canvas: ela é feita do
        // que recolhe, e cor própria a faria parecer uma quarta natureza de nó.
        'grupo' => ['fundo' => '#eff6ff', 'borda' => '#bfdbfe', 'texto' => '#1d4ed8', 'sub' => '#6b82a3'],
    ];

    /**
     * @param  array<string,mixed>  $rede  saída de GrafoService::derivarLocal()
     * @param  array<string,mixed>  $grafo  o jsonb da investigação (layout salvo)
     * @return array{png:string,largura:int,altura:int,nos:int,arestas:int}|null
     */
    public static function desenhar(array $rede, array $grafo, int $larguraAlvo = 1700, bool $deitarNaPagina = false): ?array
    {
        $nos = $rede['nos'] ?? [];

        if ($nos === []) {
            return null;
        }

        return self::renderizar($nos, $rede['arestas'] ?? [], self::posicoes($nos, $grafo), $larguraAlvo, $deitarNaPagina, alturaAlvo: 2100);
    }

    /**
     * A rede em ARQUIVO, sem os tetos que existem por causa da página.
     *
     * 🔴 Os limites de `desenhar()` — altura de 2.100 e 4 MP de área — são do papel: acima deles a
     * imagem só engorda o PDF. Um PNG avulso não tem página, e o caso grande é justamente o que
     * ninguém consegue ler impresso; encolhê-lo aqui seria repetir no arquivo o defeito que o B0
     * corrigiu no relatório.
     *
     * ⚠️ **O teto que sobra é de memória, e é apertado de propósito.** Esta imagem nasce DEPOIS do
     * PDF, com o payload inteiro ainda vivo (~130 MB no caso 20). A 24 MP o processo morria com
     * `Allowed memory size of 268435456 bytes exhausted` — e memória exaurida é erro FATAL: o
     * `try/catch` do empacotador não pega, então não é um formato a menos no zip, é o pacote
     * inteiro perdido. A 9 MP a tela custa ~36 MB e a redução do supersampling mais ~9 MB.
     *
     * @param  array<string,mixed>  $rede
     * @param  array<string,mixed>  $grafo
     * @return array<string,mixed>|null
     */
    public static function completa(array $rede, array $grafo, int $larguraAlvo = 4000): ?array
    {
        $nos = $rede['nos'] ?? [];

        if ($nos === []) {
            return null;
        }

        return self::renderizar(
            $nos,
            $rede['arestas'] ?? [],
            self::posicoes($nos, $grafo),
            $larguraAlvo,
            deitarNaPagina: false,
            areaMaxima: 9_000_000,
        );
    }

    /**
     * A figura ainda se lê depois de reduzida à largura dada da página?
     *
     * @param  array<string,mixed>  $figura  saída de `desenhar()`/`ramo()`/`mapa()`
     */
    public static function legivel(array $figura, float $larguraPaginaPt = 515.0, float $alturaPaginaPt = 640.0): bool
    {
        // O chip usa 11 unidades, menor que o título (17); o piso vale para ambos.
        return self::corpoNaPagina($figura, $larguraPaginaPt, $alturaPaginaPt) * (11 / self::TITULO_MUNDO) >= self::PISO_PT;
    }

    /**
     * Corpo, em pontos, com que o título do card sai impresso no espaço dado da página.
     *
     * 🔴 **Os dois lados contam.** Medir só pela largura dizia que o ramo da raiz era legível —
     * ele é estreito — quando na ficha quem manda é a ALTURA do espaço reservado: uma coluna de
     * 36 nós entra em 300 pt de altura reduzida a 3% e sai como um risco cinza. O leitor não lê a
     * largura da figura; lê o menor dos dois encolhimentos.
     */
    public static function corpoNaPagina(array $figura, float $larguraPaginaPt = 515.0, float $alturaPaginaPt = 640.0): float
    {
        $largura = (float) ($figura['mundo_largura'] ?? 0);
        $altura = (float) ($figura['mundo_altura'] ?? 0);

        if ($largura <= 0 || $altura <= 0) {
            return 0.0;
        }

        // Figura deitada chega à página pelos lados trocados.
        if ($figura['deitado'] ?? false) {
            [$largura, $altura] = [$altura, $largura];
        }

        return self::TITULO_MUNDO * min($larguraPaginaPt / $largura, $alturaPaginaPt / $altura);
    }

    /**
     * A rede inteira em MINIATURA, sem rótulo, com os documentos numerados.
     *
     * 🔴 Existe porque a rede grande não cabe legível em página nenhuma, e fingir que cabe foi o
     * defeito medido no caso 20. O mapa não tenta ser lido: ele diz a FORMA do caso (onde está o
     * peso, quantos ramos há, quem está isolado) e remete, por número, à ficha que tem o texto.
     *
     * @param  array<string,mixed>  $rede
     * @param  array<string,mixed>  $grafo
     * @param  array<string,int>  $numeros  id do nó => número impresso na bolha
     * @return array<string,mixed>|null
     */
    public static function mapa(array $rede, array $grafo, array $numeros = [], int $larguraAlvo = 1400): ?array
    {
        $nos = $rede['nos'] ?? [];

        if ($nos === []) {
            return null;
        }

        return self::renderizar(
            $nos,
            $rede['arestas'] ?? [],
            self::posicoes($nos, $grafo),
            $larguraAlvo,
            deitarNaPagina: true,
            rotulos: false,
            numeros: $numeros,
            alturaAlvo: 1600,
        );
    }

    /**
     * O RAMO de um documento: ele e a vizinhança direta, em escala que se lê.
     *
     * É a figura que entra na ficha do Caderno B. Recorta o quadro do usuário — não o refaz —
     * enquanto o recorte alcançar o piso de legibilidade. Quando os vizinhos estão longe demais
     * uns dos outros no quadro (arrastados para cantos opostos), nenhum recorte salva: aí o
     * arranjo é recalculado em roda e a figura **declara** que foi recalculada, porque entregar em
     * silêncio um desenho que o usuário não reconhece é o erro que a §6.2 da prospecção proíbe.
     *
     * @param  array<string,mixed>  $rede
     * @param  array<string,mixed>  $grafo
     * @return array<string,mixed>|null
     */
    public static function ramo(array $rede, array $grafo, string $documento, int $larguraAlvo = 1500, float $larguraPaginaPt = 515.0, float $alturaPaginaPt = 300.0): ?array
    {
        $nos = $rede['nos'] ?? [];
        $arestas = $rede['arestas'] ?? [];

        $centros = [];

        foreach ($nos as $no) {
            if ((string) ($no['documento'] ?? '') === $documento) {
                $centros[(string) $no['id']] = true;
            }
        }

        if ($centros === []) {
            return null;
        }

        $vizinhos = $centros;

        foreach ($arestas as $aresta) {
            $de = (string) ($aresta['de'] ?? '');
            $para = (string) ($aresta['para'] ?? '');

            if (isset($centros[$de])) {
                $vizinhos[$para] = true;
            }

            if (isset($centros[$para])) {
                $vizinhos[$de] = true;
            }
        }

        $doRamo = array_values(array_filter($nos, fn ($no) => isset($vizinhos[(string) $no['id']])));

        if (count($doRamo) < 2) {
            return null;
        }

        $noRamo = array_filter(
            $arestas,
            fn ($a) => isset($vizinhos[(string) ($a['de'] ?? '')]) && isset($vizinhos[(string) ($a['para'] ?? '')]),
        );

        $posicoes = array_intersect_key(self::posicoes($nos, $grafo), $vizinhos);
        $figura = self::renderizar($doRamo, array_values($noRamo), $posicoes, $larguraAlvo, deitarNaPagina: false, alturaAlvo: 900);

        if ($figura !== null && self::legivel($figura, $larguraPaginaPt, $alturaPaginaPt)) {
            return $figura + ['rearranjado' => false];
        }

        $figura = self::renderizar(
            $doRamo,
            array_values($noRamo),
            self::emRoda(array_keys($centros), $doRamo),
            $larguraAlvo,
            deitarNaPagina: false,
            alturaAlvo: 900,
        );

        return $figura === null ? null : $figura + ['rearranjado' => true];
    }

    /**
     * Arranjo de emergência: centro no meio, vizinhança em roda(s) à volta.
     *
     * Nunca é o primeiro recurso — só entra quando o recorte do quadro real não alcança o piso.
     *
     * @param  list<string>  $centros
     * @param  list<array<string,mixed>>  $nos
     * @return array<string,array{x:float,y:float}>
     */
    private static function emRoda(array $centros, array $nos): array
    {
        $centro = $centros[0] ?? '';
        $volta = array_values(array_filter(
            array_map(fn ($no) => (string) $no['id'], $nos),
            fn ($id) => ! in_array($id, $centros, true),
        ));

        $posicoes = [];

        foreach ($centros as $indice => $id) {
            $posicoes[$id] = ['x' => $indice * (self::LARGURA_NO + 60.0), 'y' => 0.0];
        }

        // Duas rodas a partir de 18: numa só, os cards encostam e a figura vira coroa preta.
        $rodas = count($volta) > 18 ? 2 : 1;
        $porRoda = (int) ceil(count($volta) / $rodas);

        foreach ($volta as $indice => $id) {
            $roda = intdiv($indice, $porRoda);
            $naRoda = $indice % $porRoda;
            $quantos = max(1, min($porRoda, count($volta) - $roda * $porRoda));
            $raio = max(420.0, (self::LARGURA_NO + 70.0) * $quantos / (2 * M_PI)) + $roda * (self::ALTURA_NO + 260.0);
            $angulo = 2 * M_PI * $naRoda / $quantos;

            $posicoes[$id] = [
                'x' => $raio * cos($angulo) + ($centro !== '' ? 0.0 : 0.0),
                'y' => $raio * sin($angulo),
            ];
        }

        return $posicoes;
    }

    /**
     * @param  list<array<string,mixed>>  $nos
     * @param  list<array<string,mixed>>  $arestas
     * @param  array<string,array{x:float,y:float}>  $posicoes
     * @param  array<string,int>  $numeros
     * @return array<string,mixed>|null
     */
    private static function renderizar(
        array $nos,
        array $arestas,
        array $posicoes,
        int $larguraAlvo,
        bool $deitarNaPagina,
        bool $rotulos = true,
        array $numeros = [],
        int $alturaAlvo = 0,
        int $areaMaxima = self::AREA_MAXIMA,
    ): ?array {
        if ($nos === [] || $posicoes === []) {
            return null;
        }

        [$minX, $minY, $maxX, $maxY] = self::caixa($posicoes);

        $largura = max(1, $maxX - $minX + self::MARGEM * 2);
        $altura = max(1, $maxY - $minY + self::MARGEM * 2);

        // 🔴 Escala pela largura APENAS produzia, num quadro alto e estreito como o do caso 20
        // (4.120 × 10.583), uma imagem de 20 megapixels que a página encolhia para 640 px de
        // altura de qualquer jeito. O lado que limita é o que estoura primeiro contra a página.
        $escala = min(
            1.6,
            max(0.05, min(
                $larguraAlvo / $largura,
                $alturaAlvo > 0 ? $alturaAlvo / $altura : INF,
            )),
        );

        // 🔴 O supersampling cede ANTES do teto de área. Traço serrilhado é defeito de acabamento;
        // dossiê que não gera é defeito de produto — e no caso 20 era exatamente o 2× que dobrava
        // a conta de memória do quadro inteiro.
        $super = self::SUPER;
        $s = $escala * $super;

        if ($largura * $altura * $s * $s > $areaMaxima) {
            $super = 1;
            $s = $escala;
        }

        $largPx = (int) round($largura * $s);
        $altPx = (int) round($altura * $s);

        if ($largPx * $altPx > $areaMaxima) {
            $s = sqrt($areaMaxima / ($largPx * $altPx)) * $s;
            $largPx = max(1, (int) round($largura * $s));
            $altPx = max(1, (int) round($altura * $s));
        }

        $img = imagecreatetruecolor($largPx, $altPx);
        imagealphablending($img, true);
        imagefilledrectangle($img, 0, 0, $largPx, $altPx, self::cor($img, '#ffffff'));

        $ponto = static fn (float $x, float $y): array => [
            ($x - $minX + self::MARGEM) * $s,
            ($y - $minY + self::MARGEM) * $s,
        ];

        self::arestas($img, $arestas, $posicoes, $ponto, $s, $rotulos);

        foreach ($nos as $no) {
            $pos = $posicoes[(string) $no['id']] ?? null;

            if ($pos === null) {
                continue;
            }

            self::no($img, $no, $ponto($pos['x'], $pos['y']), $s, $rotulos);
        }

        foreach ($numeros as $id => $numero) {
            $pos = $posicoes[(string) $id] ?? null;

            if ($pos === null) {
                continue;
            }

            self::bolha($img, $numero, $ponto($pos['x'] + self::LARGURA_NO / 2, $pos['y'] + self::ALTURA_NO / 2), $s);
        }

        $largFinal = max(1, (int) round($largPx / $super));
        $altFinal = max(1, (int) round($altPx / $super));

        $saida = $img;

        if ($super > 1) {
            $final = imagescale($img, $largFinal, $altFinal, IMG_BICUBIC);

            if ($final !== false) {
                imagedestroy($img);
                $saida = $final;
            } else {
                // Reduzir falhou: a imagem grande é a que existe, e destruí-la aqui deixaria o
                // resto do método desenhando sobre um recurso morto.
                $largFinal = $largPx;
                $altFinal = $altPx;
            }
        }

        $deitado = false;

        // A4 do relatório é RETRATO e o dompdf não troca orientação no meio do documento. Rede
        // larga impressa na largura da página vira miniatura ilegível; girada, o lado comprido dela
        // desce pela página e o leitor vira o papel. Só gira quando compensa.
        if ($deitarNaPagina && $largFinal > $altFinal * 1.15) {
            $girado = imagerotate($saida, -90, self::cor($saida, '#ffffff'));

            if ($girado !== false) {
                imagedestroy($saida);
                $saida = $girado;
                [$largFinal, $altFinal] = [$altFinal, $largFinal];
                $deitado = true;
            }
        }

        ob_start();
        imagepng($saida, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($saida);

        return [
            'png' => $png,
            'data_uri' => 'data:image/png;base64,'.base64_encode($png),
            'largura' => $largFinal,
            'altura' => $altFinal,
            'deitado' => $deitado,
            'nos' => count($nos),
            'arestas' => count($arestas),
            // Medidas do MUNDO (o quadro do usuário), não da imagem: são elas que dizem em que
            // escala a figura chega ao papel, e portanto se ela ainda se lê. Ver `legivel()`.
            'mundo_largura' => (float) $largura,
            'mundo_altura' => (float) $altura,
        ];
    }

    /**
     * Bolha numerada do mapa-índice: o número que remete à ficha.
     *
     * @param  \GdImage  $img
     * @param  array{0:float,1:float}  $centro
     */
    private static function bolha($img, int $numero, array $centro, float $s): void
    {
        // Tamanho fixo em pixels da imagem final, não em unidades do mundo: a bolha existe
        // justamente onde a escala do mundo é pequena demais para caber texto.
        $raio = 15.0 * max(1.0, $s);
        $corpo = 15.0 * max(1.0, $s);

        imagefilledellipse($img, (int) $centro[0], (int) $centro[1], (int) ($raio * 2), (int) ($raio * 2), self::cor($img, '#1e4679'));
        imagesetthickness($img, max(1, (int) round($s)));
        imageellipse($img, (int) $centro[0], (int) $centro[1], (int) ($raio * 2), (int) ($raio * 2), self::cor($img, '#ffffff'));
        imagesetthickness($img, 1);

        self::texto($img, (string) $numero, $centro[0], $centro[1] + $corpo * 0.36, $corpo, '#ffffff', negrito: true, centralizado: true);
    }

    /**
     * @param  list<array<string,mixed>>  $nos
     * @param  array<string,mixed>  $grafo
     * @return array<string,array{x:float,y:float}>
     */
    private static function posicoes(array $nos, array $grafo): array
    {
        $salvas = [];

        foreach (($grafo['nos'] ?? []) as $item) {
            if (isset($item['id'])) {
                $salvas[(string) $item['id']] = ['x' => (float) ($item['x'] ?? 0), 'y' => (float) ($item['y'] ?? 0)];
            }
        }

        $posicoes = [];
        $orfaos = 0;
        $direita = 0.0;

        foreach ($salvas as $p) {
            $direita = max($direita, $p['x']);
        }

        foreach ($nos as $no) {
            $id = (string) $no['id'];

            if (isset($salvas[$id])) {
                $posicoes[$id] = $salvas[$id];

                continue;
            }

            // Nó derivado que o layout nunca viu (expansão nova). Coluna à direita: some do
            // arranjo do usuário sem sumir do relatório.
            $posicoes[$id] = ['x' => $direita + 480, 'y' => $orfaos * 180.0];
            $orfaos++;
        }

        return $posicoes;
    }

    /**
     * @param  array<string,array{x:float,y:float}>  $posicoes
     * @return array{0:float,1:float,2:float,3:float}
     */
    private static function caixa(array $posicoes): array
    {
        $minX = $minY = INF;
        $maxX = $maxY = -INF;

        foreach ($posicoes as $p) {
            $minX = min($minX, $p['x']);
            $minY = min($minY, $p['y']);
            $maxX = max($maxX, $p['x'] + self::LARGURA_NO);
            $maxY = max($maxY, $p['y'] + self::ALTURA_NO);
        }

        return [$minX, $minY, $maxX, $maxY];
    }

    /**
     * @param  \GdImage  $img
     * @param  list<array<string,mixed>>  $arestas
     * @param  array<string,array{x:float,y:float}>  $posicoes
     */
    private static function arestas($img, array $arestas, array $posicoes, callable $ponto, float $s, bool $rotulos = true): void
    {
        foreach ($arestas as $aresta) {
            $de = $posicoes[$aresta['de'] ?? ''] ?? null;
            $para = $posicoes[$aresta['para'] ?? ''] ?? null;

            if ($de === null || $para === null) {
                continue;
            }

            $c1 = $ponto($de['x'] + self::LARGURA_NO / 2, $de['y'] + self::ALTURA_NO / 2);
            $c2 = $ponto($para['x'] + self::LARGURA_NO / 2, $para['y'] + self::ALTURA_NO / 2);

            $meiaL = self::LARGURA_NO / 2 * $s;
            $meiaA = self::ALTURA_NO / 2 * $s;

            $p1 = self::naBorda($c1, $c2, $meiaL, $meiaA);
            $p2 = self::naBorda($c2, $c1, $meiaL, $meiaA);

            // Cards encostados: a borda de um cai além da do outro e a reta sai invertida.
            $dx = $c2[0] - $c1[0];
            $dy = $c2[1] - $c1[1];

            if (($p2[0] - $p1[0]) * $dx + ($p2[1] - $p1[1]) * $dy <= 0) {
                continue;
            }

            $cor = self::cor($img, is_string($aresta['cor'] ?? null) ? $aresta['cor'] : '#94a3b8');
            imagesetthickness($img, max(1, (int) round(2 * $s)));
            imageline($img, (int) $p1[0], (int) $p1[1], (int) $p2[0], (int) $p2[1], $cor);
            imagesetthickness($img, 1);

            $rotulo = (string) ($aresta['vinculo_rotulo'] ?? $aresta['rotulo'] ?? '');
            $distancia = sqrt($dx * $dx + $dy * $dy);

            // Rótulo só onde a reta é longa: abaixo disso o texto encosta nos dois cards e a
            // figura vira muro de palavras — a rede, que é o assunto, some.
            if ($rotulos && $rotulo !== '' && $distancia > 260 * $s) {
                self::texto(
                    $img,
                    $rotulo,
                    ($p1[0] + $p2[0]) / 2,
                    ($p1[1] + $p2[1]) / 2 - 5 * $s,
                    12 * $s,
                    '#64748b',
                    centralizado: true,
                    fundo: '#ffffff',
                );
            }
        }
    }

    /**
     * Ponto onde a reta centro→centro cruza a borda do card.
     *
     * @param  array{0:float,1:float}  $centro
     * @param  array{0:float,1:float}  $alvo
     * @return array{0:float,1:float}
     */
    private static function naBorda(array $centro, array $alvo, float $meiaL, float $meiaA): array
    {
        $dx = $alvo[0] - $centro[0];
        $dy = $alvo[1] - $centro[1];

        if ($dx === 0.0 && $dy === 0.0) {
            return $centro;
        }

        $t = min(
            $dx !== 0.0 ? $meiaL / abs($dx) : INF,
            $dy !== 0.0 ? $meiaA / abs($dy) : INF,
        );

        return [$centro[0] + $dx * $t, $centro[1] + $dy * $t];
    }

    /**
     * @param  \GdImage  $img
     * @param  array<string,mixed>  $no
     * @param  array{0:float,1:float}  $topo
     */
    private static function no($img, array $no, array $topo, float $s, bool $rotulos = true): void
    {
        $classe = self::classe($no);
        $paleta = self::CORES[$classe];

        $x = $topo[0];
        $y = $topo[1];
        $l = self::LARGURA_NO * $s;
        $a = self::ALTURA_NO * $s;
        $raio = 9 * $s;

        self::caixaArredondada($img, $x, $y, $l, $a, $raio, self::cor($img, $paleta['fundo']), self::cor($img, $paleta['borda']), max(1, (int) round(($classe === 'raiz' ? 2 : 1.2) * $s)));

        // Miniatura: a cor do card já diz a natureza do nó, e texto nesta escala sai como uma
        // mancha cinza que só suja a forma da rede — que é a única coisa que o mapa entrega.
        if (! $rotulos) {
            return;
        }

        $pad = 14 * $s;
        $util = $l - $pad * 2;
        $cursor = $y + 28 * $s;

        // Chip do estado, no alto — mesma leitura do canvas: o que este nó É vem antes do nome.
        $chip = self::chip($no, $classe);
        self::texto($img, mb_strtoupper($chip['rotulo']), $x + $pad, $y + 20 * $s, 11 * $s, $chip['cor'], negrito: true);

        // 🔴 Num nó de cadastro o rótulo é a CATEGORIA ("Telefone") e o chip já a diz. Repetir as
        // duas gasta a linha do título com a palavra que menos informa e empurra o VALOR — que é o
        // dado — para o cinza de baixo. Aqui o valor sobe para o título.
        $informacao = $classe === 'informacao';
        $titulo = $informacao ? (string) ($no['sub'] ?? $no['rotulo'] ?? '') : (string) ($no['rotulo'] ?? '');
        $sub = $informacao ? '' : (string) ($no['sub'] ?? '');

        // Cadastro cabe em três linhas porque o card não gasta linha com sub nem qualificação —
        // e endereço cortado no meio do bairro não localiza nada.
        foreach (self::quebrar($titulo, $util, 17 * $s, true, $informacao ? 3 : 2) as $linha) {
            $cursor += 21 * $s;
            self::texto($img, $linha, $x + $pad, $cursor, 17 * $s, $paleta['texto'], negrito: true);
        }

        if ($sub !== '') {
            $cursor += 21 * $s;
            self::texto($img, self::cortarNaLargura($sub, $util, 14 * $s, false), $x + $pad, $cursor, 14 * $s, $paleta['sub']);
        }

        if ($qualificacao = (string) ($no['meta']['qualificacao'] ?? '')) {
            $cursor += 19 * $s;
            self::texto($img, self::cortarNaLargura($qualificacao, $util, 13 * $s, false), $x + $pad, $cursor, 13 * $s, $paleta['sub']);
        }
    }

    /** @param  array<string,mixed>  $no */
    private static function classe(array $no): string
    {
        $id = (string) ($no['id'] ?? '');
        $estado = (string) ($no['estado'] ?? '');

        return match (true) {
            $estado === 'raiz' => 'raiz',
            // Antes do teste de `bem`/`tipo_pessoa`: a pasta não tem nenhum dos dois e caía no
            // `default`, saindo no PNG como um card de CNPJ chamado "Telefones".
            $estado === 'grupo', str_starts_with($id, 'grp_') => 'grupo',
            str_starts_with($id, 'info_') => 'informacao',
            $estado === 'incompleto', str_starts_with($id, 'masc_') => 'hipotese',
            ! empty($no['bem']) => 'bem',
            ($no['tipo_pessoa'] ?? '') === 'PF' => 'pessoa',
            default => 'empresa',
        };
    }

    /**
     * @param  array<string,mixed>  $no
     * @return array{rotulo:string,cor:string}
     */
    private static function chip(array $no, string $classe): array
    {
        // `CHIP` em public/js/investigacao.js.
        return match ($classe) {
            'raiz' => ['rotulo' => 'Raiz', 'cor' => '#ffffff'],
            'hipotese' => ['rotulo' => 'Sem CPF', 'cor' => '#b45309'],
            'bem' => ['rotulo' => 'Bem', 'cor' => '#166534'],
            'informacao' => ['rotulo' => (string) ($no['rotulo'] ?? 'Cadastro'), 'cor' => '#475569'],
            'grupo' => ['rotulo' => 'Grupo', 'cor' => '#1d4ed8'],
            'pessoa' => ['rotulo' => 'CPF', 'cor' => '#be185d'],
            default => ['rotulo' => 'CNPJ', 'cor' => '#0f766e'],
        };
    }

    /**
     * 🔴 Quebra pela LARGURA MEDIDA do card, nunca por contagem de caracteres. "AVENIDA MARCELINO
     * PIRES, 7110, JARDIM MARCIA — DOURADOS/MS" e "T. C. R. SALMAZO LTDA" têm contagens parecidas
     * e larguras muito diferentes: com corte por caractere, o endereço vazava para fora da caixa e
     * era impresso por cima da linha do vínculo.
     *
     * @return list<string>
     */
    private static function quebrar(string $texto, float $largura, float $tamanho, bool $negrito, int $maximo): array
    {
        $palavras = preg_split('/\s+/', trim($texto)) ?: [];
        $linhas = [];
        $atual = '';

        foreach ($palavras as $palavra) {
            $candidata = $atual === '' ? $palavra : $atual.' '.$palavra;

            if (self::largura($candidata, $tamanho, $negrito) > $largura && $atual !== '') {
                $linhas[] = $atual;
                $atual = $palavra;

                if (count($linhas) === $maximo) {
                    $sobrou = true;
                    break;
                }
            } else {
                $atual = $candidata;
            }
        }

        $sobrou = ($sobrou ?? false) || ($atual !== '' && count($linhas) >= $maximo);

        if ($atual !== '' && count($linhas) < $maximo) {
            $linhas[] = $atual;
        }

        // Sem a reticência, "AVENIDA MARCELINO PIRES, 7110, JARDIM" se lê como o endereço inteiro —
        // e o bairro que ficou de fora é o que distingue dois imóveis na mesma avenida.
        if ($linhas !== [] && $sobrou) {
            $ultima = count($linhas) - 1;
            $linhas[$ultima] = self::cortarNaLargura($linhas[$ultima].' …', $largura, $tamanho, $negrito);
        }

        return $linhas;
    }

    /** Corta com reticências até caber na largura dada. */
    private static function cortarNaLargura(string $texto, float $largura, float $tamanho, bool $negrito): string
    {
        if (self::largura($texto, $tamanho, $negrito) <= $largura) {
            return $texto;
        }

        while ($texto !== '' && self::largura($texto.'…', $tamanho, $negrito) > $largura) {
            $texto = mb_substr($texto, 0, mb_strlen($texto) - 1);
        }

        return rtrim($texto, ' ,.-').'…';
    }

    private static function largura(string $texto, float $tamanho, bool $negrito): float
    {
        $caixa = imagettfbbox($tamanho, 0, self::fonte($negrito), $texto);

        return (float) abs($caixa[2] - $caixa[0]);
    }

    /** @param  \GdImage  $img */
    private static function caixaArredondada($img, float $x, float $y, float $l, float $a, float $raio, int $fundo, int $borda, int $espessura): void
    {
        $x2 = $x + $l;
        $y2 = $y + $a;
        $d = $raio * 2;

        imagefilledrectangle($img, (int) ($x + $raio), (int) $y, (int) ($x2 - $raio), (int) $y2, $fundo);
        imagefilledrectangle($img, (int) $x, (int) ($y + $raio), (int) $x2, (int) ($y2 - $raio), $fundo);
        imagefilledarc($img, (int) ($x + $raio), (int) ($y + $raio), (int) $d, (int) $d, 180, 270, $fundo, IMG_ARC_PIE);
        imagefilledarc($img, (int) ($x2 - $raio), (int) ($y + $raio), (int) $d, (int) $d, 270, 360, $fundo, IMG_ARC_PIE);
        imagefilledarc($img, (int) ($x + $raio), (int) ($y2 - $raio), (int) $d, (int) $d, 90, 180, $fundo, IMG_ARC_PIE);
        imagefilledarc($img, (int) ($x2 - $raio), (int) ($y2 - $raio), (int) $d, (int) $d, 0, 90, $fundo, IMG_ARC_PIE);

        imagesetthickness($img, $espessura);
        imageline($img, (int) ($x + $raio), (int) $y, (int) ($x2 - $raio), (int) $y, $borda);
        imageline($img, (int) ($x + $raio), (int) $y2, (int) ($x2 - $raio), (int) $y2, $borda);
        imageline($img, (int) $x, (int) ($y + $raio), (int) $x, (int) ($y2 - $raio), $borda);
        imageline($img, (int) $x2, (int) ($y + $raio), (int) $x2, (int) ($y2 - $raio), $borda);
        imagearc($img, (int) ($x + $raio), (int) ($y + $raio), (int) $d, (int) $d, 180, 270, $borda);
        imagearc($img, (int) ($x2 - $raio), (int) ($y + $raio), (int) $d, (int) $d, 270, 360, $borda);
        imagearc($img, (int) ($x + $raio), (int) ($y2 - $raio), (int) $d, (int) $d, 90, 180, $borda);
        imagearc($img, (int) ($x2 - $raio), (int) ($y2 - $raio), (int) $d, (int) $d, 0, 90, $borda);
        imagesetthickness($img, 1);
    }

    /** @param  \GdImage  $img */
    private static function texto($img, string $texto, float $x, float $y, float $tamanho, string $hex, bool $negrito = false, bool $centralizado = false, ?string $fundo = null): void
    {
        if ($texto === '') {
            return;
        }

        $fonte = self::fonte($negrito);
        $caixa = imagettfbbox($tamanho, 0, $fonte, $texto);
        $largura = abs($caixa[2] - $caixa[0]);

        if ($centralizado) {
            $x -= $largura / 2;
        }

        if ($fundo !== null) {
            $altura = abs($caixa[7] - $caixa[1]);
            imagefilledrectangle($img, (int) ($x - 3), (int) ($y - $altura - 2), (int) ($x + $largura + 3), (int) ($y + 3), self::cor($img, $fundo));
        }

        imagettftext($img, $tamanho, 0, (int) $x, (int) $y, self::cor($img, $hex), $fonte, $texto);
    }

    private static function fonte(bool $negrito): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans'.($negrito ? '-Bold' : '').'.ttf');
    }

    /** @param  \GdImage  $img */
    private static function cor($img, string $hex): int
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return imagecolorallocate(
            $img,
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        );
    }
}
