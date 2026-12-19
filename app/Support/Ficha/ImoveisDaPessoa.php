<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\FichaPessoaPedido;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Bem;
use App\Support\Reports\LaudoImovel;
use App\Support\Uf;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Os imóveis ligados ao CPF ou CNPJ na ficha da pessoa (pedido do Felipe, 18/12/2026): matrícula, cartório, inscrição do
 * IPTU e cadastro rural de tudo que esta conta já pediu. Não consulta nada: lê as matrículas lidas, os relatórios, as
 * pesquisas de imóveis e as certidões de IPTU que estão em `ficha_pedidos.dados`.
 *
 * O que cada fonte prova é diferente, e a tela diz:
 *  - a matrícula lida diz quem é dono hoje e quem já foi;
 *  - a pesquisa nos cartórios só diz que o documento aparece naquela matrícula: "Falta confirmar";
 *  - o que o cliente digitou num pedido também falta confirmar, até a matrícula responder.
 *
 * A mesma matrícula vinda de dois pedidos é um cartão só: vale a prova mais forte e, entre iguais, a mais nova.
 */
final class ImoveisDaPessoa
{
    /** Tipo de ligação => [selo do cartão, filtro, cor do selo]. A ordem é a dos filtros e a dos cartões. */
    public const LIGACOES = [
        'dona' => ['Dono hoje', 'Dono hoje', '#A7E3BF'],
        'conjuge' => ['Do cônjuge', 'Do cônjuge', '#BFE6D0'],
        'empresa' => ['Da empresa', 'Empresa', '#A9D0E6'],
        'rural' => ['Cadastro rural', 'Rural', '#CDE59B'],
        'outro' => ['Outro vínculo', 'Outro vínculo', '#A9D0E6'],
        'pista' => ['Falta confirmar', 'Falta confirmar', '#F3D489'],
        'vendida' => ['Já foi dono', 'Já foi dono', '#C6D1C9'],
    ];

    private const MAXIMO = 60;

    /** Força da prova: a matrícula lida vale mais que o cadastro oficial, que vale mais que a pista. */
    private const LIDA = 3;

    private const CADASTRO = 2;

    private const PISTA = 1;

    private const NOMES = ['apartamento' => 'Apartamento', 'casa' => 'Casa', 'terreno' => 'Terreno', 'sala' => 'Sala comercial', 'loja' => 'Loja', 'galpao' => 'Galpão', 'rural' => 'Imóvel rural', 'vaga' => 'Vaga de garagem'];

    /**
     * @param  Collection<int, FichaPessoaPedido>  $aparicoes  com o pedido carregado
     * @return array{itens: list<array<string, mixed>>, filtros: list<array{chave: string, nome: string, n: int}>, total: int, confirmar: int, resumo: string, cobertura: array{texto: string, falta: ?string}, procurar: ?array{url: string, rotulo: string, nome: string}, agora: ?string}
     */
    public static function de(Collection $aparicoes, FichaPessoa $pessoa): array
    {
        $achados = [];
        foreach ($aparicoes->filter(fn ($a) => $a->pedido !== null)->groupBy('ficha_pedido_id') as $grupo) {
            $pedido = $grupo->first()->pedido;
            array_push($achados, ...self::daMatriculaLida($pedido, $pessoa), ...self::doImovelDoPedido($pedido, $grupo), ...self::doFiador($pedido, $pessoa), ...self::daPesquisa($pedido, $pessoa));
        }
        array_push($achados, ...self::doIptu($pessoa));

        $imoveis = self::juntar($achados);
        $ordem = array_flip(array_keys(self::LIGACOES));
        usort($imoveis, fn ($a, $b) => [$ordem[$a['ligacao']], $b['quando']?->getTimestamp() ?? 0] <=> [$ordem[$b['ligacao']], $a['quando']?->getTimestamp() ?? 0]);
        $porLigacao = array_count_values(array_column($imoveis, 'ligacao'));
        $total = count($imoveis);
        $confirmar = $porLigacao['pista'] ?? 0;
        $pesquisas = $aparicoes->pluck('pedido')->filter(fn ($p) => $p !== null && self::pesquisou($p, $pessoa))->unique('id');
        $ufs = $pesquisas->where('status', FichaPedido::PRONTO)->flatMap(fn ($p) => self::ufsQueResponderam($p))->unique()->values()->all();
        $agora = $pesquisas->firstWhere('status', FichaPedido::EM_PRODUCAO);

        return [
            'itens' => array_map(self::cartao(...), array_slice($imoveis, 0, self::MAXIMO)),
            'filtros' => $total < 2 || count($porLigacao) < 2 ? [] : [['chave' => 'todos', 'nome' => 'Todos', 'n' => $total], ...array_values(array_map(
                fn ($chave) => ['chave' => $chave, 'nome' => self::LIGACOES[$chave][1], 'n' => $porLigacao[$chave]], array_keys(array_intersect_key(self::LIGACOES, $porLigacao))))],
            'total' => $total, 'confirmar' => $confirmar,
            'resumo' => match (true) {
                $total > 0 => ($total === 1 ? '1 ligado' : $total.' ligados').($confirmar > 0 ? ', '.$confirmar.' a confirmar' : ''),
                $agora !== null => 'procurando',
                $ufs !== [] => 'nenhum encontrado',
                default => 'não pesquisado',
            },
            'cobertura' => self::cobertura($ufs),
            'procurar' => count($ufs) >= 27 ? null : self::procurar($pessoa),
            'agora' => $agora?->naArea(),
        ];
    }

    /* ------------------------------------------------------------------ de onde vem */

    /** @return list<array<string, mixed>> a matrícula pedida ou enviada pelo cliente, depois de lida */
    private static function daMatriculaLida(FichaPedido $p, FichaPessoa $pessoa): array
    {
        $l = (array) data_get($p->dados, 'motor.leitura', []);
        $base = fn (string $ligacao, array $mais) => [self::achado($p, $ligacao, self::LIDA, 'Da matrícula lida em', 'Ver a matrícula', $mais + self::lido((array) ($l['imovel'] ?? []), (array) data_get($p->dados, 'imovel', [])))];
        foreach ((array) ($l['donos'] ?? []) as $d) {
            if (self::mesmo($d['documento'] ?? null, $pessoa)) {
                return $base('dona', ['parte' => $d['fracao'] ?? null]);
            }
        }
        foreach ((array) ($l['donos'] ?? []) as $d) {
            if (self::mesmo(data_get($d, 'conjuge.documento'), $pessoa)) {
                return $base('conjuge', ['dono' => $d['nome'] ?? null]);
            }
        }
        foreach (array_reverse((array) ($l['donos_anteriores'] ?? [])) as $d) {
            if (self::mesmo($d['documento'] ?? null, $pessoa)) {
                return $base('vendida', ['ate' => $d['ate'] ?? null]);
            }
        }

        return [];
    }

    /**
     * O imóvel dos relatórios (comprar, anunciar, kit, vigia). Quem veio da matrícula tem a ligação que ela mostrou; quem o
     * cliente disse que vende só é dono depois que o relatório conferiu. Se a matrícula negou, não há ligação para mostrar.
     *
     * @param  Collection<int, FichaPessoaPedido>  $grupo  os papéis da pessoa neste pedido
     * @return list<array<string, mixed>>
     */
    private static function doImovelDoPedido(FichaPedido $p, Collection $grupo): array
    {
        $imovel = (array) data_get($p->dados, 'imovel', []);
        if (blank($imovel['matricula'] ?? null) || ! self::pago($p)) {
            return [];
        }
        $lido = self::lido((array) data_get($p->dados, 'motor.resultado.laudo.imovel', []), $imovel) + ['inscricao' => data_get($p->dados, 'iptu_inscricao')];
        $saida = [];
        foreach ($grupo as $a) {
            $relatorio = fn (string $ligacao, int $forca, array $mais = []) => self::achado($p, $ligacao, $forca, $forca === self::LIDA ? 'Do relatório de' : 'Informado no pedido de', 'Ver o relatório', $mais + $lido);
            $daMatricula = $a->origem === 'matricula';
            $confere = data_get($p->dados, 'motor.resultado.laudo.perguntas.0.cor');
            $achado = match (true) {
                // A matrícula avulsa já entrou por `daMatriculaLida`.
                is_array(data_get($p->dados, 'motor.leitura.donos')) => null,
                $daMatricula && in_array($a->papel, ['dono', 'co_dono'], true) => $relatorio('dona', self::LIDA, ['parte' => $a->vinculo]),
                $daMatricula && $a->papel === 'conjuge' => $relatorio('conjuge', self::LIDA, ['dono' => preg_replace('/^cônjuge de /iu', '', (string) $a->vinculo)]),
                $daMatricula && $a->papel === 'dono_anterior' => $relatorio('vendida', self::LIDA, ['ate' => preg_replace('/^até /iu', '', (string) $a->vinculo)]),
                $a->papel === 'vendedor' && $confere === 'verde' => $relatorio('dona', self::LIDA),
                $a->papel === 'vendedor' && $confere !== 'vermelho' => $relatorio('pista', self::PISTA),
                default => null,
            };
            if ($achado !== null) {
                $saida[] = $achado;
            }
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> o imóvel que o fiador ofereceu em garantia */
    private static function doFiador(FichaPedido $p, FichaPessoa $pessoa): array
    {
        $imovel = (array) data_get($p->dados, 'fiador.imovel', []);
        if (blank($imovel['matricula'] ?? null) || ! self::pago($p) || ! self::mesmo(data_get($p->dados, 'fiador.documento'), $pessoa)) {
            return [];
        }
        $conferido = data_get($p->dados, 'motor.resultado.fiador.cor') === 'verde';

        return [self::achado($p, $conferido ? 'dona' : 'pista', $conferido ? self::LIDA : self::PISTA, $conferido ? 'Do relatório de' : 'Oferecido como garantia em', 'Ver o relatório', self::lido([], $imovel))];
    }

    /** @return list<array<string, mixed>> pesquisa prévia (um estado ou o Brasil) e "Quais imóveis essa pessoa tem?" */
    private static function daPesquisa(FichaPedido $p, FichaPessoa $pessoa): array
    {
        if ($p->status !== FichaPedido::PRONTO || ! self::pesquisou($p, $pessoa)) {
            return [];
        }
        $relatorio = PedidoFichaService::modoDe((string) $p->produto) === 'bens';
        $saida = [];
        foreach ((array) data_get($p->dados, 'motor.resultado.bens', []) as $b) {
            if (! is_array($b) || ! in_array($b['tipo'] ?? null, Bem::TIPOS_IMOVEL, true)) {
                continue;
            }
            $vinculo = $b['vinculo'] ?? null;
            $ligacao = match (true) {
                ($b['de'] ?? null) === 'empresa' => 'empresa',
                $vinculo === Bem::VINCULO_EX_PROPRIETARIO => 'vendida',
                $vinculo === Bem::VINCULO_PROPRIETARIO && $b['tipo'] !== Bem::TIPO_IMOVEL_RURAL => 'dona',
                $b['tipo'] === Bem::TIPO_IMOVEL_RURAL => 'rural',
                filled($vinculo) => 'outro',
                default => 'pista',
            };
            $codigo = (string) ($b['identificador'] ?? '');
            $semMatricula = blank($b['matricula'] ?? null);
            $saida[] = self::achado($p, $ligacao, $ligacao === 'pista' ? self::PISTA : self::CADASTRO, $relatorio ? 'Da pesquisa de imóveis de' : 'Da pesquisa prévia de', $ligacao === 'rural' ? 'Ver o cadastro' : 'Ver a pesquisa', [
                'matricula' => $b['matricula'] ?? null, 'cartorio' => $b['cartorio'] ?? null, 'cidade' => $b['municipio'] ?? null, 'uf' => $b['uf'] ?? null, 'endereco' => $b['endereco'] ?? null,
                'area' => is_numeric($b['area_ha'] ?? null) ? rtrim(rtrim(number_format((float) $b['area_ha'], 2, ',', '.'), '0'), ',').' hectares' : null,
                // O da matrícula é "CNS/número" e o "ref:" é nosso: nenhum dos dois serve para quem lê.
                'codigo' => $semMatricula && $codigo !== '' && ! str_starts_with($codigo, 'ref:') ? $codigo : null,
                'especie' => $b['tipo'] === Bem::TIPO_IMOVEL_RURAL ? 'rural' : null, 'uniao' => $b['tipo'] === Bem::TIPO_IMOVEL_UNIAO,
                'empresa' => $ligacao === 'empresa' ? LaudoImovel::nome($b['empresa'] ?? null) : null, 'vinculo' => $ligacao === 'outro' ? (Bem::VINCULOS[$vinculo] ?? null) : null,
                'pedir' => true,
            ], self::dia($b['consultado_em'] ?? null));
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> a inscrição das certidões de IPTU pedidas com este documento como dono */
    private static function doIptu(FichaPessoa $pessoa): array
    {
        return FichaPedido::where('user_id', $pessoa->user_id)->where('status', FichaPedido::PRONTO)->where('dados->proprietario->documento', $pessoa->documento)->latest('id')->limit(self::MAXIMO)->get()
            ->filter(fn (FichaPedido $p) => filled(data_get($p->dados, 'iptu.inscricao')))
            ->map(fn (FichaPedido $p) => self::achado($p, 'pista', self::PISTA, 'Da certidão de IPTU de', 'Ver a certidão', [
                'inscricao' => data_get($p->dados, 'iptu.inscricao'), 'cidade' => data_get($p->dados, 'iptu.municipio'), 'uf' => data_get($p->dados, 'iptu.uf')]))->values()->all();
    }

    /** @return array<string, mixed> */
    private static function achado(FichaPedido $p, string $ligacao, int $forca, string $origem, string $ver, array $dados, ?CarbonInterface $quando = null): array
    {
        $limpo = fn ($v) => is_scalar($v) && trim((string) $v) !== '' ? trim((string) $v) : null;
        $quando ??= $p->pago_em ?? $p->created_at;
        $cartorio = $limpo($dados['cartorio'] ?? null);

        return ['ligacao' => $ligacao, 'forca' => $forca, 'quando' => $quando, 'origem' => $origem, 'pedido' => $p, 'ver' => $p->status === FichaPedido::PRONTO ? $ver : 'Acompanhar',
            'numero' => preg_match('/^\D{0,3}(\d{1,2})\b/', (string) $cartorio, $m) === 1 ? (int) $m[1] : null, 'cartorio' => ctype_digit((string) $cartorio) ? $cartorio.'º Registro de Imóveis' : $cartorio,
            'pedir' => $dados['pedir'] ?? false, 'uniao' => $dados['uniao'] ?? false]
            + array_map($limpo, array_replace(array_fill_keys(['matricula', 'cidade', 'uf', 'inscricao', 'parte', 'ate', 'dono', 'empresa', 'area', 'codigo', 'endereco', 'especie', 'vinculo'], null),
                array_diff_key($dados, ['cartorio' => 1, 'pedir' => 1, 'uniao' => 1])));
    }

    /**
     * O que a leitura diz do imóvel, completado com o que o cliente digitou no pedido.
     *
     * @param  array<string, mixed>  $lido  imovel da leitura (matricula, cartorio, endereco, descricao)
     * @param  array<string, mixed>  $informado  imovel do pedido (matricula, cartorio, municipio, uf)
     * @return array<string, mixed>
     */
    private static function lido(array $lido, array $informado): array
    {
        $cartorio = trim((string) ($lido['cartorio'] ?? ''));
        $endereco = trim((string) ($lido['endereco'] ?? ''));
        $descricao = (string) ($lido['descricao'] ?? '');
        $cidade = $uf = null;
        // "2º Ofício de Registro de Imóveis de Lages-SC": a cidade sai do nome do cartório e vai para o lugar dela.
        if (preg_match('/^(.*im[óo]veis)\s+d[aeo]s?\s+(.+?)\s*[-\/,]\s*([A-Z]{2})\.?$/iu', $cartorio, $m) === 1) {
            [$cartorio, $cidade, $uf] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('/,\s*([^,]+?)\s*[-\/]\s*([A-Z]{2})\.?$/u', $endereco, $m) === 1) {
            [$cidade, $uf] = [$m[1], $m[2]];
        }
        [$especie, $unidade] = self::especie($descricao !== '' ? $descricao : $endereco);

        return ['matricula' => ($lido['matricula'] ?? null) ?: ($informado['matricula'] ?? null), 'cartorio' => $cartorio !== '' ? $cartorio : ($informado['cartorio'] ?? null),
            'cidade' => ($informado['municipio'] ?? null) ?: $cidade, 'uf' => ($informado['uf'] ?? null) ?: $uf, 'endereco' => $endereco, 'especie' => $especie, 'unidade' => $unidade];
    }

    /**
     * Que imóvel é, pelo texto da matrícula, que não tem um campo para isso. Na dúvida, nada: a maquete vira a casa comum.
     *
     * @return array{0: ?string, 1: ?string} a espécie e o número da unidade
     */
    private static function especie(string $texto): array
    {
        $t = Str::ascii(mb_strtolower($texto));
        $unidade = fn (string $regex) => preg_match('/(?:'.$regex.')\s*(?:sob\s+)?(?:o\s+)?(?:n(?:umero|[o.])*\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,5}[a-z]?)\b/', $t, $m) === 1 ? strtoupper(str_replace('.', '', $m[1])) : null;

        return match (true) {
            preg_match('/^\W*(?:uma?\s+)?(?:vaga|box)\b/', $t) === 1 => ['vaga', null],
            preg_match('/\b(apartamento|apto|flat|kitnet|quitinete)\b/', $t) === 1 => ['apartamento', $unidade('apartamento|apto|flat')],
            preg_match('/\b(imovel rural|gleba|fazenda|sitio|chacara|hectares?)\b/', $t) === 1 => ['rural', null],
            preg_match('/\b(galpao|barracao|armazem|pavilhao)\b/', $t) === 1 => ['galpao', null],
            preg_match('/\b(sala|conjunto) (comercial|n\w*\W*\d)|\bconjunto comercial\b/', $t) === 1 => ['sala', $unidade('sala comercial|sala|conjunto comercial|conjunto')],
            preg_match('/\bloja\b/', $t) === 1 => ['loja', $unidade('loja')],
            preg_match('/\b(casa|sobrado|residencia|predio|edificacao)\b/', $t) === 1 => ['casa', null],
            preg_match('/\b(terreno|lote|area de terras?)\b/', $t) === 1 => ['terreno', null],
            default => [null, null],
        };
    }

    /* ------------------------------------------------------------------ juntar e mostrar */

    /** @return list<array<string, mixed>> um achado por imóvel, com as lacunas completadas pelos outros pedidos */
    private static function juntar(array $achados): array
    {
        usort($achados, fn ($a, $b) => [$b['forca'], $b['quando']?->getTimestamp() ?? 0] <=> [$a['forca'], $a['quando']?->getTimestamp() ?? 0]);
        $saida = [];
        foreach ($achados as $a) {
            foreach ($saida as $i => $s) {
                if (self::mesmoImovel($s, $a)) {
                    foreach (['cartorio', 'numero', 'cidade', 'uf', 'inscricao', 'endereco', 'especie', 'area', 'codigo'] as $campo) {
                        $saida[$i][$campo] ??= $a[$campo];
                    }

                    continue 2;
                }
            }
            $saida[] = $a;
        }

        return $saida;
    }

    private static function mesmoImovel(array $a, array $b): bool
    {
        $digitos = fn ($v) => ltrim((string) preg_replace('/\D/', '', (string) $v), '0');
        $bate = fn ($x, $y) => blank($x) || blank($y) || Str::slug((string) $x) === Str::slug((string) $y);
        if (! $bate($a['uf'], $b['uf']) || ! $bate($a['cidade'], $b['cidade'])) {
            return false;
        }
        if ($digitos($a['matricula']) !== '' && $digitos($b['matricula']) !== '') {
            return $digitos($a['matricula']) === $digitos($b['matricula']) && $bate($a['numero'], $b['numero']);
        }

        return ($digitos($a['inscricao']) !== '' && $digitos($a['inscricao']) === $digitos($b['inscricao'])) || (filled($a['codigo']) && $a['codigo'] === $b['codigo']);
    }

    /** @return array<string, mixed> o cartão da tela */
    private static function cartao(array $i): array
    {
        $rua = self::rua($i['endereco']);
        $nome = $i['especie'] !== null ? trim(self::NOMES[$i['especie']].' '.($i['unidade'] ?? '')) : ($i['uniao'] ? 'Terreno da União' : null);
        $matricula = $i['matricula'] === null ? null : (ctype_digit($i['matricula']) ? number_format((int) $i['matricula'], 0, ',', '.') : $i['matricula']);
        // Nome de sítio vem no lugar do código: é o título, não um número.
        $apelido = $i['codigo'] !== null && preg_match('/\d/', $i['codigo']) !== 1 ? $i['codigo'] : null;
        $titulo = implode(', ', array_filter([$nome ?? ($rua !== null ? 'Imóvel' : null), $rua ?? $apelido]));
        $soMatricula = $titulo === '' && $matricula !== null;
        $dados = array_filter([
            $matricula !== null && ! $soMatricula ? ['Matrícula', $matricula] : null,
            ['Cartório', $i['cartorio']],
            ['Inscrição do IPTU', $i['inscricao']],
            $apelido === null ? [str_contains((string) $i['codigo'], '-') && preg_match('/^[A-Z]{2}-\d{7}/', (string) $i['codigo']) === 1 ? 'Número do CAR' : 'Código do cadastro', $i['codigo']] : null,
            ['Área', $i['area']],
            ['Parte', $i['parte'] === null ? null : trim((string) preg_replace('/\s*do im[óo]vel$/iu', '', $i['parte']))],
            ['Dono', LaudoImovel::nome($i['dono']) ?: null],
            ['Empresa', $i['empresa']],
            ['Foi dono até', $i['ate']],
            $rua === null && $matricula !== null && $i['ligacao'] === 'pista' ? ['Endereço', 'Só a matrícula mostra'] : null,
        ], fn ($d) => $d !== null && filled($d[1]));
        $vende = $i['pedir'] && $matricula !== null && DocumentosFicha::vende(DocumentosFicha::buscar('matricula'));

        return [
            'ligacao' => $i['ligacao'], 'selo' => $i['vinculo'] ?? self::LIGACOES[$i['ligacao']][0], 'cor' => self::LIGACOES[$i['ligacao']][2],
            'maquete' => match (true) {
                $i['ligacao'] === 'vendida' => 'vendida',
                $i['especie'] !== null => ['loja' => 'sala', 'vaga' => 'apartamento'][$i['especie']] ?? $i['especie'],
                $i['uniao'] => 'terreno',
                // Sem a matrícula não se sabe que imóvel é: só o contorno.
                $i['forca'] < self::LIDA => 'pista',
                default => 'casa',
            },
            'nome' => $titulo !== '' ? $titulo : ($soMatricula ? 'Matrícula '.$matricula : 'Imóvel com IPTU'),
            'lugar' => implode('/', array_filter([$i['cidade'] === null ? null : LaudoImovel::nome($i['cidade']), strtoupper((string) $i['uf']) ?: null])) ?: null,
            'dados' => array_values(array_map(fn ($d) => ['rotulo' => $d[0], 'valor' => $d[1], 'largo' => mb_strlen($d[1]) > 24 || in_array($d[0], ['Empresa', 'Dono', 'Endereço', 'Área'], true) || ($d[0] === 'Cartório' && $soMatricula)], $dados)),
            'origem' => $i['origem'].' '.($i['quando']?->timezone(AreaFicha::FUSO)->format('d/m/Y') ?? ''),
            'acao' => $vende ? ['rotulo' => 'Pedir a matrícula', 'gaveta' => true, 'url' => MarcaFicha::url('/app/certidoes/matricula/pedir?'.http_build_query(array_filter([
                'uf' => strtoupper((string) $i['uf']), 'municipio' => $i['cidade'], 'cartorio' => $i['numero'], 'matricula' => preg_replace('/\D/', '', $i['matricula'])])))]
                : ['rotulo' => $i['ver'], 'gaveta' => false, 'url' => $i['pedido']->naArea()],
        ];
    }

    /** "Rua das Palmeiras, nº 210, Cambuí, Campinas-SP." vira "Rua das Palmeiras, 210". */
    private static function rua(?string $endereco): ?string
    {
        $partes = array_values(array_filter(array_map('trim', explode(',', rtrim((string) $endereco, ' .')))));
        if ($partes === []) {
            return null;
        }
        $numero = isset($partes[1]) && preg_match('/^(?:n\S*\s*)?(\d{1,3}(?:\.\d{3})+|\d+\s?[A-Za-z]?)\b/u', $partes[1], $m) === 1 ? ', '.str_replace('.', '', $m[1]) : '';

        return Str::limit(LaudoImovel::nome($partes[0]), 60, '...').$numero;
    }

    /* ------------------------------------------------------------------ onde já se procurou */

    private static function pesquisou(FichaPedido $p, FichaPessoa $pessoa): bool
    {
        return (PedidoFichaService::modoDe((string) $p->produto) === 'bens' || in_array(data_get($p->dados, 'documento'), ['pesquisa-previa', 'pesquisa-nacional'], true))
            && self::mesmo(data_get($p->dados, 'pessoa.documento'), $pessoa);
    }

    /** @return list<string> os estados que o pedido pesquisou; o que não respondeu fica de fora */
    private static function ufsQueResponderam(FichaPedido $p): array
    {
        $mudos = array_keys(array_filter((array) data_get($p->dados, 'motor.resultado.ufs', []), fn ($u) => in_array($u['situacao'] ?? null, [LeitorResultados::NAO_RESPONDEU, LeitorResultados::NAO_CONSULTADA, LeitorResultados::INDETERMINADA], true)));

        return array_values(array_diff(array_filter((array) (data_get($p->dados, 'ufs') ?? [data_get($p->dados, 'uf')])), $mudos));
    }

    /** @return array{texto: string, falta: ?string} */
    private static function cobertura(array $ufs): array
    {
        sort($ufs);
        $n = count($ufs);

        return match (true) {
            $n === 0 => ['texto' => 'Ainda não procuramos nos cartórios de imóveis.', 'falta' => null],
            $n >= 27 => ['texto' => 'Já procuramos no Brasil inteiro.', 'falta' => null],
            default => ['texto' => 'Já procuramos em '.match (true) {
                $n === 1 => Uf::nome($ufs[0]), $n <= 6 => implode(', ', array_slice($ufs, 0, -1)).' e '.end($ufs), default => $n.' estados'
            }.'.', 'falta' => $n === 26 ? 'Falta 1 estado.' : 'Faltam '.(27 - $n).' estados.'],
        };
    }

    /** @return array{url: string, rotulo: string, nome: string}|null */
    private static function procurar(FichaPessoa $pessoa): ?array
    {
        foreach (['pesquisa-nacional' => 'Procurar no Brasil inteiro', 'pesquisa-previa' => 'Procurar em um estado'] as $slug => $rotulo) {
            if (DocumentosFicha::vende($doc = DocumentosFicha::buscar($slug))) {
                return ['url' => MarcaFicha::url('/app/certidoes/'.$slug.'/pedir?pessoa='.$pessoa->id), 'rotulo' => $rotulo, 'nome' => $doc['nome']];
            }
        }

        return null;
    }

    private static function mesmo(mixed $documento, FichaPessoa $pessoa): bool
    {
        return is_string($documento) && $documento !== '' && \App\Support\Documento::normalizar($documento) === $pessoa->documento;
    }

    private static function pago(FichaPedido $p): bool
    {
        return in_array($p->status, [FichaPedido::EM_PRODUCAO, FichaPedido::PRONTO, FichaPedido::ATENCAO], true);
    }

    private static function dia(mixed $quando): ?CarbonInterface
    {
        try {
            return is_string($quando) && $quando !== '' ? \Carbon\CarbonImmutable::parse($quando) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
