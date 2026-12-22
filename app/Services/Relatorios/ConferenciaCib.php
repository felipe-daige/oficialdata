<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use Illuminate\Support\Str;

/**
 * "Meu imóvel está regular?" (Felipe, 22/12/2026): o cadastro da prefeitura que chega pelo CIB
 * (`cib_imovel`) comparado com a matrícula lida (`LeituraMatricula`, esquema 3). Regra pura.
 *
 * 🔴 Divergência aqui é passo de regularização (amarelo) com onde ir e o que levar, nunca impedimento:
 * o CIB não diz quem é o dono, e prefeitura desatualizada é comum. Sem dado dos dois lados, a
 * conferência fica "não comparável" (cinza) e não acende nada.
 */
class ConferenciaCib
{
    public const ACHADO = 'achado';

    public const NAO_ACHADO = 'nao_achado';

    public const SEM_RESPOSTA = 'sem_resposta';

    /** Sem dado de um dos lados: aparece na tela, não pesa no semáforo. */
    public const CINZA = 'cinza';

    /** Diferença de área que não acende: medição e arredondamento variam entre prefeitura e cartório. */
    private const TOLERANCIA_M2 = 5.0;

    private const TOLERANCIA_PCT = 0.05;

    private const UNIDADES = ['apartamento', 'sala', 'vaga'];

    private const TIPOS = ['terreno' => 'Terreno', 'casa' => 'Casa', 'apartamento' => 'Apartamento', 'sala' => 'Sala',
        'loja' => 'Loja', 'galpao' => 'Galpão', 'rural' => 'Rural', 'vaga' => 'Vaga de garagem', 'outro' => 'Outro'];

    private const LEVE_AVERBACAO = ['Habite-se da prefeitura', 'CND de obra da Receita Federal', 'Planta aprovada com ART ou RRT'];

    /**
     * @param  array<string, mixed>|null  $cib  o bloco `cib_imovel` normalizado (`CibImovelFonte::mapearSucesso`)
     * @param  array<string, mixed>  $matricula  o `imovel` da leitura
     * @return array{itens: list<array{chave: string, rotulo: string, cor: string, cib: ?string, cartorio: ?string, texto: string, acao: ?array{titulo: string, onde: string, leve: list<string>}, achado: ?string}>, gatilhos: list<array{cor: string, texto: string}>}
     */
    public function conferir(?array $cib, string $estado, array $matricula, ?string $municipio = null): array
    {
        if ($estado === self::SEM_RESPOSTA) {
            return ['itens' => [], 'gatilhos' => []];
        }
        $municipio = trim((string) ($municipio ?: ($cib['municipio'] ?? '')));
        $prefeitura = $municipio !== '' ? 'Prefeitura de '.$municipio : 'Prefeitura do município';
        $cartorio = 'Cartório de Registro de Imóveis'.(trim((string) ($matricula['cartorio'] ?? '')) !== '' ? ' ('.trim((string) $matricula['cartorio']).')' : '');

        if ($estado !== self::ACHADO || $cib === null) {
            return $this->com([$this->item('cib', 'Cadastro Imobiliário Brasileiro (CIB)', RelatorioPedido::SEMAFORO_AMARELO, null, null,
                'Não achamos o CIB deste imóvel. A prefeitura gera o código a partir do cadastro do IPTU, e a venda vai pedir o número.',
                ['titulo' => 'Pedir a inclusão no CIB', 'onde' => $prefeitura, 'leve' => ['Carnê do IPTU com a inscrição', 'Matrícula atualizada']], 'O imóvel ainda não tem CIB')]);
        }

        $ativo = str_starts_with(Str::lower(Str::ascii((string) ($cib['situacao'] ?? ''))), 'ativ');
        $itens = [$this->item('cib', 'Cadastro Imobiliário Brasileiro (CIB)', $ativo ? RelatorioPedido::SEMAFORO_VERDE : RelatorioPedido::SEMAFORO_AMARELO,
            (string) ($cib['cib'] ?? ''), null,
            $ativo ? 'O imóvel tem CIB ativo na Receita Federal.' : 'O CIB do imóvel não está ativo na Receita Federal ('.($cib['situacao'] ?? 'sem situação').').',
            $ativo ? null : ['titulo' => 'Conferir o cadastro do imóvel', 'onde' => $prefeitura, 'leve' => ['Carnê do IPTU com a inscrição', 'Matrícula atualizada']],
            $ativo ? null : 'O CIB do imóvel não está ativo')];

        $itens[] = $this->endereco($cib, $matricula, $cartorio, $prefeitura);
        [$area, $obraSemAverbar] = $this->areaConstruida($cib, $matricula, $cartorio, $prefeitura);
        $itens[] = $area;
        $itens[] = $this->tipo($cib, $matricula, $cartorio, $prefeitura) + ['sem_gatilho' => $obraSemAverbar];

        return $this->com($itens);
    }

    /**
     * Área como o cartório escreve ("120,50 m²", "1.234,56 m2", "120.50 m²"). Por extenso ou sem número: null.
     * Ponto seguido de 3 dígitos é milhar; seguido de 1 ou 2, decimal.
     */
    public static function area(?string $texto): ?float
    {
        if ($texto === null || ! preg_match('/\d[\d.,]*/', $texto, $m)) {
            return null;
        }
        $n = rtrim($m[0], '.,');
        if (str_contains($n, ',')) {
            $n = str_replace(['.', ','], ['', '.'], $n);
        } elseif (preg_match('/\.\d{3}(?!\d)/', $n) && ! preg_match('/\.\d{1,2}$/', $n)) {
            $n = str_replace('.', '', $n);
        }

        return is_numeric($n) && (float) $n > 0 ? round((float) $n, 2) : null;
    }

    public static function m2(?float $valor): ?string
    {
        return $valor === null ? null : number_format($valor, 2, ',', '.').' m²';
    }

    /** @param list<array<string, mixed>> $itens */
    private function com(array $itens): array
    {
        $gatilhos = [];
        foreach ($itens as $i => $item) {
            if ($item['cor'] === RelatorioPedido::SEMAFORO_AMARELO && empty($item['sem_gatilho'])) {
                $gatilhos[] = ['cor' => RelatorioPedido::SEMAFORO_AMARELO, 'texto' => $item['texto']];
            }
            unset($itens[$i]['sem_gatilho']);
        }

        return ['itens' => array_values($itens), 'gatilhos' => $gatilhos];
    }

    /** `achado`: o título curto do acerto, quando há um (a tela e a primeira página do PDF). */
    private function item(string $chave, string $rotulo, string $cor, ?string $cib, ?string $cartorio, string $texto, ?array $acao = null, ?string $achado = null): array
    {
        return compact('chave', 'rotulo', 'cor', 'cib', 'cartorio', 'texto', 'acao', 'achado');
    }

    private function endereco(array $cib, array $matricula, string $cartorio, string $prefeitura): array
    {
        $partes = array_map('trim', explode(',', (string) ($cib['endereco'] ?? '')));
        $rua = trim((string) ($cib['logradouro'] ?? '')) ?: ($partes[0] ?? '');
        $numero = ltrim(trim((string) ($cib['numero'] ?? '')) ?: (ctype_digit($partes[1] ?? '') ? $partes[1] : ''), '0');
        $doCib = trim($rua.($numero !== '' ? ', '.$numero : '')) ?: null;
        $daMatricula = trim((string) ($matricula['endereco'] ?? '')) ?: null;
        $rotulo = 'Endereço';

        if ($doCib === null || $daMatricula === null) {
            return $this->item('endereco', $rotulo, self::CINZA, $doCib, $daMatricula, 'Um dos lados não traz o endereço para comparar.');
        }
        $a = self::palavrasRua($rua);
        $b = self::palavrasRua($daMatricula);
        $comum = count(array_intersect($a, $b));
        $mesmaRua = $a !== [] && $b !== [] && $comum / min(count($a), count($b)) >= 0.6;
        preg_match_all('/\d+/', $daMatricula, $nums);
        $mesmoNumero = $numero === '' || in_array($numero, array_map(fn ($n) => ltrim($n, '0'), $nums[0]), true);

        if ($mesmaRua && $mesmoNumero) {
            return $this->item('endereco', $rotulo, RelatorioPedido::SEMAFORO_VERDE, $doCib, $daMatricula, 'A prefeitura e a matrícula dão o mesmo endereço.');
        }
        if ($mesmaRua) {
            return $this->item('endereco', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, $doCib, $daMatricula,
                'O número na prefeitura é outro que o da matrícula. Costuma ser mudança de numeração não averbada.',
                ['titulo' => 'Averbar a numeração', 'onde' => $cartorio, 'leve' => ['Certidão de numeração da prefeitura', 'Matrícula atualizada']], 'Número diferente na prefeitura');
        }

        return $this->item('endereco', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, $doCib, $daMatricula,
            'A rua na prefeitura não é a da matrícula. Pode ser rua que mudou de nome ou cadastro trocado.',
            ['titulo' => 'Conferir o endereço oficial', 'onde' => $prefeitura, 'leve' => ['Carnê do IPTU com a inscrição', 'Matrícula atualizada']], 'Rua diferente na prefeitura');
    }

    /** @return list<string> */
    private static function palavrasRua(string $texto): array
    {
        $limpo = preg_replace('/[^A-Z0-9 ]+/', ' ', Str::upper(Str::ascii($texto))) ?? '';
        $fora = ['RUA', 'R', 'AV', 'AVENIDA', 'TRAVESSA', 'TV', 'TRAV', 'ALAMEDA', 'AL', 'PRACA', 'PCA', 'ESTRADA', 'EST', 'RODOVIA', 'ROD',
            'LARGO', 'LGO', 'NO', 'N', 'NUMERO', 'DE', 'DA', 'DO', 'DAS', 'DOS', 'E', 'S', 'SN'];

        return array_values(array_unique(array_filter(explode(' ', $limpo), fn ($p) => $p !== '' && ! ctype_digit($p) && ! in_array($p, $fora, true))));
    }

    /** @return array{0: array<string, mixed>, 1: bool} */
    private function areaConstruida(array $cib, array $matricula, string $cartorio, string $prefeitura): array
    {
        $tipo = $matricula['tipo'] ?? null;
        $unidade = in_array($tipo, self::UNIDADES, true) || in_array(self::tipoDoCib($cib), self::UNIDADES, true);
        $privativa = is_numeric($cib['area_privativa'] ?? null) && (float) $cib['area_privativa'] > 0 ? (float) $cib['area_privativa'] : null;
        $construida = is_numeric($cib['area_construida'] ?? null) && (float) $cib['area_construida'] > 0 ? (float) $cib['area_construida'] : null;
        $doCib = $unidade && $privativa !== null ? $privativa : $construida;
        $daMatricula = self::area(is_string($matricula['area_construida'] ?? null) ? $matricula['area_construida'] : null);
        $rotulo = $unidade && $privativa !== null ? 'Área privativa' : 'Área construída';
        $averbar = ['titulo' => 'Averbar a construção', 'onde' => $cartorio, 'leve' => self::LEVE_AVERBACAO];

        if ($doCib !== null && $daMatricula === null && $tipo === 'terreno') {
            return [$this->item('area_construida', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, self::m2($doCib), 'Só o terreno',
                'A prefeitura registra '.self::m2($doCib).' construídos e a matrícula só descreve o terreno: a construção não foi averbada.', $averbar, 'Construção sem averbar na matrícula'), true];
        }
        if ($doCib === null || $daMatricula === null) {
            return [$this->item('area_construida', $rotulo, self::CINZA, self::m2($doCib), self::m2($daMatricula),
                $doCib === null ? 'A prefeitura não informou a área.' : 'A matrícula lida não mostra a área construída.'), false];
        }
        $tolerancia = max(self::TOLERANCIA_M2, self::TOLERANCIA_PCT * max($doCib, $daMatricula));
        if (abs($doCib - $daMatricula) <= $tolerancia) {
            return [$this->item('area_construida', $rotulo, RelatorioPedido::SEMAFORO_VERDE, self::m2($doCib), self::m2($daMatricula),
                'A área da prefeitura bate com a da matrícula.'), false];
        }
        if ($doCib > $daMatricula) {
            return [$this->item('area_construida', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, self::m2($doCib), self::m2($daMatricula),
                'A prefeitura registra '.self::m2(round($doCib - $daMatricula, 2)).' a mais que a matrícula: há construção ou ampliação sem averbar.', $averbar, 'Área maior na prefeitura que na matrícula'), false];
        }

        return [$this->item('area_construida', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, self::m2($doCib), self::m2($daMatricula),
            'A matrícula tem mais área que o cadastro da prefeitura. O IPTU pode estar calculado a menor, e a prefeitura pode cobrar a diferença.',
            ['titulo' => 'Atualizar o cadastro do IPTU', 'onde' => $prefeitura, 'leve' => ['Matrícula atualizada', 'Habite-se da construção']], 'Área menor na prefeitura que na matrícula'), false];
    }

    private function tipo(array $cib, array $matricula, string $cartorio, string $prefeitura): array
    {
        $doCib = self::tipoDoCib($cib);
        $daMatricula = in_array($matricula['tipo'] ?? null, array_keys(self::TIPOS), true) ? $matricula['tipo'] : null;
        $mostraCib = trim((string) ($cib['tipologia'] ?? '')) ?: (trim((string) ($cib['tipo_imovel'] ?? '')) ?: null);
        $mostraMatricula = $daMatricula !== null ? self::TIPOS[$daMatricula] : null;
        $rotulo = 'Tipo do imóvel';

        if ($doCib === null || $daMatricula === null) {
            return $this->item('tipo', $rotulo, self::CINZA, $mostraCib, $mostraMatricula, 'Um dos lados não diz o tipo do imóvel.');
        }
        if ($doCib === $daMatricula) {
            return $this->item('tipo', $rotulo, RelatorioPedido::SEMAFORO_VERDE, $mostraCib, $mostraMatricula, 'A prefeitura e a matrícula descrevem o mesmo tipo de imóvel.');
        }
        if ($daMatricula === 'terreno') {
            return $this->item('tipo', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, $mostraCib, $mostraMatricula,
                'A prefeitura cadastra uma construção e a matrícula só descreve o terreno.',
                ['titulo' => 'Averbar a construção', 'onde' => $cartorio, 'leve' => self::LEVE_AVERBACAO], 'Construção sem averbar na matrícula');
        }
        if ($doCib === 'terreno') {
            return $this->item('tipo', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, $mostraCib, $mostraMatricula,
                'A prefeitura cadastra só o terreno, e a matrícula já tem construção. O IPTU pode estar calculado como terreno.',
                ['titulo' => 'Atualizar o cadastro do IPTU', 'onde' => $prefeitura, 'leve' => ['Matrícula atualizada', 'Habite-se da construção']], 'A prefeitura cadastra só o terreno');
        }

        return $this->item('tipo', $rotulo, RelatorioPedido::SEMAFORO_AMARELO, $mostraCib, $mostraMatricula,
            'A prefeitura cadastra o imóvel como '.Str::lower((string) $mostraCib).' e a matrícula descreve '.Str::lower((string) $mostraMatricula).'.',
            ['titulo' => 'Conferir o cadastro do IPTU', 'onde' => $prefeitura, 'leve' => ['Matrícula atualizada', 'Carnê do IPTU com a inscrição']], 'Tipo diferente na prefeitura');
    }

    /** O tipo do CIB na mesma régua da matrícula (`LeituraMatricula::TIPOS_IMOVEL`). */
    private static function tipoDoCib(array $cib): ?string
    {
        $tipologia = Str::upper(Str::ascii((string) ($cib['tipologia'] ?? '')));
        $tipo = Str::upper(Str::ascii((string) ($cib['tipo_imovel'] ?? '')));
        foreach ([
            'apartamento' => ['APART', 'FLAT', 'COBERTURA', 'KITNET', 'KITCHENETTE'],
            'casa' => ['CASA', 'SOBRADO', 'RESIDENC'],
            'sala' => ['SALA', 'ESCRITORIO', 'CONJUNTO COMERCIAL'],
            'loja' => ['LOJA'],
            'galpao' => ['GALP', 'ARMAZ', 'DEPOSITO', 'INDUSTR'],
            'vaga' => ['GARAG', 'VAGA', 'BOX'],
            'terreno' => ['TERRENO', 'LOTE'],
        ] as $chave => $marcas) {
            foreach ($marcas as $marca) {
                if ($tipologia !== '' && str_contains($tipologia, $marca)) {
                    return $chave;
                }
            }
        }

        return str_contains($tipo, 'TERRITORIAL') ? 'terreno' : null;
    }
}
