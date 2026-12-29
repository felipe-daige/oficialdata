<?php

namespace App\Support\Kyc;

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Api\Kyc\ResultadoKycEmpresa;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\Pdf\TextoComprovante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * A Checagem de Empresa no Estúdio: o lote de KYC pedido pela tela, uma empresa por CNPJ.
 *
 * Só lê o que o lote gravou, pela mesma projeção da API ({@see ResultadoKycEmpresa}): não consulta,
 * não cobra e não muda o lote. Enquanto o lote roda, a fonte sem resposta ainda conta como em curso,
 * e não como "não consultada".
 */
final class ChecagemDoLote
{
    /** estado => [selo, tom] */
    public const ESTADOS = [
        'com' => ['Com Apontamentos', 'at'],
        'sem' => ['Sem Apontamentos', 'ok'],
        'incompleta' => ['Incompleta', 'nao'],
        'checando' => ['Checando', 'vai'],
    ];

    private const ROTULOS = [
        'cadastro' => 'Cadastro na Receita Federal',
        'dividas' => 'Dívida Ativa da União',
        'cobrancas' => 'Cobranças, Negativações e Falência',
        'trabalhista' => 'Débito Trabalhista',
        'processos' => 'Processos em %d Tribunais',
    ];

    private const COBRANCAS = [
        'negativacoes' => ['Negativação', 'Negativações'],
        'acoes' => ['Ação de Cobrança', 'Ações de Cobrança'],
        'falencias' => ['Falência ou Recuperação', 'Falências ou Recuperações'],
        'ccf' => ['Cheque sem Fundo', 'Cheques sem Fundo'],
    ];

    private const ITENS_POR_BLOCO = 3;

    /** Os lotes de KYC que a tela pediu. O KYC da API tem a resposta dele e fica fora. */
    public static function daTela(int $userId): Builder
    {
        return ConsultaLote::query()->where('user_id', $userId)->whereNotNull('resultado_resumo->kyc')
            ->where(fn (Builder $q) => $q->whereNull('origem')->orWhere('origem', '!=', ConsultaLote::ORIGEM_API));
    }

    public static function aberto(ConsultaLote $lote): bool
    {
        return in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true);
    }

    /**
     * Quantas empresas de cada lote estão em cada estado, e o nome quando é uma só. O lote fechado fica
     * em cache pela versão das linhas: a lista não relê o resultado de mil empresas a cada visita.
     *
     * @param  iterable<ConsultaLote>  $lotes
     * @return array<int, array{com: int, sem: int, incompleta: int, checando: int, total: int, nome: ?string}>
     */
    public static function contagens(iterable $lotes): array
    {
        $lotes = collect($lotes)->keyBy('id');
        if ($lotes->isEmpty()) {
            return [];
        }
        $versoes = ConsultaResultado::whereIn('consulta_lote_id', $lotes->keys())->groupBy('consulta_lote_id')
            ->selectRaw('consulta_lote_id, max(updated_at) as versao')->pluck('versao', 'consulta_lote_id');

        return $lotes->map(function (ConsultaLote $lote, int $id) use ($versoes) {
            $contar = function () use ($lote) {
                $empresas = self::empresas($lote);
                $contagem = array_fill_keys(array_keys(self::ESTADOS), 0);
                foreach ($empresas as $empresa) {
                    $contagem[$empresa['estado']]++;
                }

                return $contagem + ['total' => count($empresas), 'nome' => count($empresas) === 1 ? $empresas[0]['nome'] : null];
            };

            return self::aberto($lote) ? $contar()
                : Cache::remember("checagem-lote:{$id}:{$lote->status}:".($versoes[$id] ?? '-'), now()->addDays(30), $contar);
        })->all();
    }

    /**
     * Uma linha por empresa, na ordem do pedido. A empresa que o lote ainda não começou entra pelo
     * cadastro do lote, em curso.
     *
     * @return list<array<string, mixed>>
     */
    public static function empresas(ConsultaLote $lote, bool $detalhe = false): array
    {
        $partes = (array) ($lote->resultado_resumo['kyc']['partes'] ?? []);
        $aberto = self::aberto($lote);
        $linhas = ConsultaResultado::where('consulta_lote_id', $lote->id)->orderBy('id')
            ->get(['id', 'participante_id', 'cliente_id', 'alvo_documento', 'resultado_dados', 'consultado_em']);
        $doLote = $lote->participantes()->pluck('participantes.id');
        $participantes = Participante::whereKey($doLote->merge($linhas->pluck('participante_id'))->filter()->unique())
            ->get(['id', 'documento', 'razao_social'])->keyBy('id');
        $clientes = Cliente::whereKey($linhas->pluck('cliente_id')->filter()->unique())
            ->get(['id', 'documento', 'razao_social', 'nome'])->keyBy('id');

        $empresas = [];
        foreach ($linhas as $linha) {
            $cadastro = $linha->participante_id ? $participantes[$linha->participante_id] ?? null : $clientes[$linha->cliente_id] ?? null;
            $chave = $linha->participante_id ? 'p'.$linha->participante_id : ($linha->cliente_id ? 'c'.$linha->cliente_id : 'r'.$linha->id);
            $empresas[$chave] = self::empresa($lote, $chave, (array) $linha->resultado_dados, $partes, $aberto, $detalhe,
                (string) ($linha->alvo_documento ?: $cadastro?->documento), (string) ($cadastro?->razao_social ?: $cadastro?->nome ?? ''),
                $linha->consultado_em);
        }
        foreach ($doLote as $id) {
            if (! isset($empresas['p'.$id]) && ($cadastro = $participantes[$id] ?? null)) {
                $empresas['p'.$id] = self::empresa($lote, 'p'.$id, [], $partes, $aberto, $detalhe,
                    (string) $cadastro->documento, (string) $cadastro->razao_social, null);
            }
        }

        return array_values($empresas);
    }

    /** @return array<string, mixed> */
    private static function empresa(ConsultaLote $lote, string $chave, array $dados, array $partes, bool $aberto, bool $detalhe,
        string $documento, string $nome, $consultadoEm): array
    {
        $kyc = ResultadoKycEmpresa::projetar($dados, $partes);
        $pendentes = $aberto ? self::pendentes($dados, $partes) : [];
        $estado = $pendentes !== [] ? 'checando' : match ($kyc['veredito']) {
            'com_apontamentos' => 'com',
            'incompleto' => 'incompleta',
            default => 'sem',
        };
        $nome = TextoComprovante::nome((string) ($dados['razao_social'] ?? '') ?: $nome) ?: 'Empresa sem Nome na Receita';
        $empresa = ['chave' => $chave, 'nome' => $nome, 'cnpj' => Documento::formatar($documento) ?? $documento, 'estado' => $estado];
        if (! $detalhe) {
            return $empresa;
        }

        $blocos = [];
        foreach ($kyc['blocos'] as $bloco => $dadosBloco) {
            $blocos[] = self::bloco($bloco, $dadosBloco, array_values(array_filter(
                $pendentes,
                fn (string $fonte) => ComposicaoKycEmpresa::blocoDe($fonte) === $bloco,
            )));
        }
        $inicio = $lote->created_at;
        $fim = $estado === 'checando' ? now() : ($consultadoEm ?? $lote->processado_em);

        return $empresa + [
            'fato' => self::fato($estado, $blocos),
            'tempo' => $inicio && $fim ? self::duracao($inicio->diffInSeconds($fim, true)).($estado === 'checando' ? ' até Agora' : '') : null,
            'blocos' => $blocos,
        ];
    }

    /**
     * Fontes do lote ainda sem desfecho nesta empresa: sem resposta gravada, ou com a falha de que o
     * motor ainda vai tentar de novo.
     *
     * @return list<string>
     */
    private static function pendentes(array $dados, array $partes): array
    {
        $pendentes = [];
        foreach (ComposicaoKycEmpresa::fontes($partes) as $fonte) {
            if (isset($dados['_fontes_excluidas'][$fonte])) {
                continue;
            }
            $erro = $dados['_fontes_erro'][$fonte] ?? null;
            $respondeu = $erro !== null
                ? ! is_array($erro) || ($erro['status'] ?? null) !== 'retry'
                : isset($dados['_fontes_meta'][$fonte]);
            if (! $respondeu) {
                $pendentes[] = $fonte;
            }
        }

        return $pendentes;
    }

    /**
     * Um dos cinco blocos: rótulo em cima, o dado embaixo, até três itens e o selo do estado.
     *
     * @param  list<string>  $pendentes
     * @return array{chave: string, rotulo: string, dado: string, itens: list<array{0: string, 1: string}>, selo: string, tom: string}
     */
    private static function bloco(string $bloco, array $b, array $pendentes): array
    {
        $tribunais = count(PdpjProcessosFonte::chaves());
        $rotulo = sprintf(self::ROTULOS[$bloco], $tribunais);
        $base = ['chave' => $bloco, 'rotulo' => $rotulo, 'itens' => []];
        if ($pendentes !== []) {
            $dado = $bloco === 'processos' && count($pendentes) < $tribunais
                ? 'Consultando, '.($tribunais - count($pendentes)).' de '.$tribunais.' Tribunais Prontos'
                : 'Consultando';

            return $base + ['dado' => $dado, 'selo' => 'Consultando', 'tom' => 'vai'];
        }
        if ($b['situacao'] === 'nao_consultado') {
            return $base + [
                'dado' => $bloco === 'cadastro' ? 'Sem Resposta da Receita' : 'Fonte sem Resposta, Valor Devolvido',
                'selo' => 'Não Consultado', 'tom' => 'nao',
            ];
        }
        $consta = (bool) ($b['apontamento'] ?? false);
        $selo = $consta ? ['selo' => 'Consta', 'tom' => 'at'] : ['selo' => 'Nada Consta', 'tom' => 'ok'];

        return match ($bloco) {
            'cadastro' => self::cadastro($base, $b, $consta),
            'dividas' => array_merge($base, $selo, self::dividas($b, $consta)),
            'cobrancas' => array_merge($base, $selo, self::cobrancas($b, $consta)),
            'trabalhista' => $base + $selo + [
                'dado' => 'Certidão '.($consta ? 'Positiva' : 'Negativa')
                    .(filled($b['data_validade'] ?? null) ? ', Válida até '.$b['data_validade'] : ''),
            ],
            'processos' => self::processos($base, $b, $consta, $tribunais),
        };
    }

    private static function cadastro(array $base, array $b, bool $consta): array
    {
        $situacao = TextoComprovante::nome(mb_strtoupper((string) ($b['situacao_cadastral'] ?? '')));
        $abertura = filled($b['data_inicio_atividade'] ?? null) ? self::data((string) $b['data_inicio_atividade']) : null;

        return $base + [
            'dado' => $situacao.($abertura ? ', Aberta em '.$abertura : ''),
            'selo' => $situacao, 'tom' => $consta ? 'at' : 'ok',
        ];
    }

    private static function dividas(array $b, bool $consta): array
    {
        if (! $consta) {
            return ['dado' => 'Nenhuma Inscrição'];
        }
        $quantidade = max(1, (int) ($b['quantidade'] ?? 0));
        $valor = TextoComprovante::reais($b['valor_total'] ?? null);
        $itens = [];
        foreach (array_slice((array) ($b['itens'] ?? []), 0, self::ITENS_POR_BLOCO) as $item) {
            $itens[] = [TextoComprovante::nome((string) ($item['descricao'] ?? '')) ?: 'Inscrição em Dívida Ativa',
                TextoComprovante::reais($item['total'] ?? null) ?? 'Valor não Informado'];
        }

        return ['dado' => self::contar($quantidade, 'Inscrição', 'Inscrições').($valor ? ', '.$valor : ''), 'itens' => $itens];
    }

    private static function cobrancas(array $b, bool $consta): array
    {
        $partes = [];
        foreach (self::COBRANCAS as $chave => [$um, $varios]) {
            if (($n = (int) ($b[$chave]['quantidade'] ?? 0)) > 0) {
                $partes[] = self::contar($n, $um, $varios);
            }
        }
        if (! $consta || $partes === []) {
            return ['dado' => $consta ? 'Restrição no Bureau de Crédito' : 'Nenhuma Negativação ou Ação'];
        }
        $itens = [];
        foreach (array_slice((array) ($b['negativacoes']['itens'] ?? []), 0, self::ITENS_POR_BLOCO) as $item) {
            $itens[] = ['Negativação'.(($valor = TextoComprovante::reais($item['valor'] ?? null)) ? ' de '.$valor : ''),
                implode(', ', array_filter([
                    filled($item['ocorrido_em'] ?? null) ? 'Desde '.$item['ocorrido_em'] : null,
                    filled($item['credor'] ?? null) ? 'Credor '.TextoComprovante::nome((string) $item['credor']) : null,
                ])) ?: 'Sem Detalhe do Credor'];
        }
        foreach (array_slice((array) ($b['acoes']['itens'] ?? []), 0, self::ITENS_POR_BLOCO - count($itens)) as $item) {
            $itens[] = [TextoComprovante::nome((string) ($item['tipo'] ?? '')) ?: 'Ação de Cobrança',
                implode(', ', array_filter([
                    filled($item['comarca'] ?? null) ? TextoComprovante::nome((string) $item['comarca']) : null,
                    filled($item['distribuido_em'] ?? null) ? 'Distribuída em '.$item['distribuido_em'] : null,
                ])) ?: 'Sem Detalhe da Ação'];
        }

        return ['dado' => implode(', ', $partes), 'itens' => $itens];
    }

    private static function processos(array $base, array $b, bool $consta, int $tribunais): array
    {
        $faltam = count((array) ($b['tribunais_nao_consultados'] ?? []));
        $onde = $faltam > 0 ? ' em '.($tribunais - $faltam).' de '.$tribunais.' Tribunais' : '';
        if (! $consta) {
            return $base + ['dado' => 'Nenhum Processo'.$onde]
                + (! empty($b['parcial']) ? ['selo' => 'Em Parte', 'tom' => 'nao'] : ['selo' => 'Nada Consta', 'tom' => 'ok']);
        }
        $itens = [];
        foreach (array_slice((array) ($b['itens'] ?? []), 0, self::ITENS_POR_BLOCO) as $item) {
            $itens[] = [TextoComprovante::nome((string) ($item['classe'] ?? $item['assunto'] ?? '')) ?: 'Processo',
                implode(', ', array_filter([
                    $item['tribunal'] ?? null,
                    filled($item['processo'] ?? null) ? (string) $item['processo'] : null,
                    filled($item['distribuicao'] ?? null) ? 'Distribuído em '.self::data((string) $item['distribuicao']) : null,
                ]))];
        }

        return array_merge($base, ['dado' => self::contar(max(1, (int) ($b['quantidade'] ?? 0)), 'Processo', 'Processos').$onde,
            'itens' => $itens, 'selo' => 'Consta', 'tom' => 'at']);
    }

    /**
     * A frase do resultado da empresa, na faixa do detalhe.
     *
     * @param  list<array<string, mixed>>  $blocos
     */
    private static function fato(string $estado, array $blocos): string
    {
        $curtos = ['cadastro' => 'Cadastro', 'dividas' => 'Dívida Ativa', 'cobrancas' => 'Cobranças',
            'trabalhista' => 'Débito Trabalhista', 'processos' => 'Processos'];
        $de = fn (string $campo, string $valor) => array_values(array_filter($blocos, fn ($b) => $b[$campo] === $valor));
        $juntar = fn (array $frases) => count($frases) > 1
            ? implode(', ', array_slice($frases, 0, -1)).' e '.end($frases) : (string) reset($frases);

        if ($estado === 'checando') {
            return (count($blocos) - count($de('tom', 'vai'))).' de '.count($blocos).' Blocos Prontos';
        }
        if ($estado === 'sem') {
            return 'Nada Consta nos '.count($blocos).' Blocos';
        }
        if ($estado === 'com') {
            return $juntar(array_map(fn ($b) => match ($b['chave']) {
                'cadastro' => 'Cadastro '.$b['selo'],
                'cobrancas', 'processos' => explode(', ', $b['dado'])[0],
                default => $curtos[$b['chave']],
            }, array_slice($de('tom', 'at'), 0, 3)));
        }
        $faltam = array_column($de('selo', 'Não Consultado'), 'chave');
        if ($faltam === []) {
            return 'Processos em Parte dos Tribunais';
        }

        // O cadastro é grátis: só as partes pagas voltam ao saldo.
        return $juntar(array_map(fn ($chave) => $curtos[$chave], $faltam)).' sem Resposta'
            .(array_diff($faltam, ['cadastro']) !== [] ? ', Valor Devolvido' : '');
    }

    private static function contar(int $n, string $um, string $varios): string
    {
        return $n.' '.($n === 1 ? $um : $varios);
    }

    private static function data(string $data): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $data;
    }

    public static function duracao(int|float $segundos): string
    {
        $segundos = (int) round($segundos);
        if ($segundos < 60) {
            return max(1, $segundos).' Seg';
        }
        $minutos = intdiv($segundos, 60);
        if ($minutos >= 60) {
            return intdiv($minutos, 60).' H'.($minutos % 60 ? ' e '.($minutos % 60).' Min' : '');
        }

        return $minutos.' Min'.($segundos % 60 ? ' e '.($segundos % 60).' Seg' : '');
    }

    /** "24/12 às 09:12" no ano corrente, com o ano nos anteriores. */
    public static function quando(?\DateTimeInterface $momento): string
    {
        if ($momento === null) {
            return '';
        }
        $local = \Carbon\CarbonImmutable::instance($momento)->setTimezone(HoraBr::FUSO);

        // As palavras de `dataEstudio.quando` (public/js/estudio-identidade.js).
        $dia = match (true) {
            $local->isToday() => 'Hoje',
            $local->isYesterday() => 'Ontem',
            default => $local->format($local->year === now(HoraBr::FUSO)->year ? 'd/m' : 'd/m/Y'),
        };

        return $dia.' às '.$local->format('H:i');
    }
}
