<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjmt\TjmtProcessoMapper;
use App\Support\Egresso\Egresso;
use App\Support\Oab;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * TJMT pela Consulta Processual unificada — PJe (1º e 2º grau), Apolo e Projudi numa busca só.
 * API pública JSON, sem login e sem captcha, medida em 2026-10-15.
 * Contrato: docs/provedores/tjmt/consulta-processual.md.
 *
 * - `Skip` é DESLOCAMENTO e `Take` vai de 1 a 60 (`422` acima). A busca alcança ~10 mil itens
 *   (Skip 9941 devolve total 0): 60 por página, no máximo `paginas_maximas` (166).
 * - Arquivados vêm por padrão; ordem por movimentação mais recente.
 * - Busca vazia devolve `itens: null`, nunca `[]`.
 * - A relação traz só o último evento: a trilha vem do DETALHE, aberto por item até `max_fichas`
 *   (o mesmo desenho do TRF4). Ficha que falha deixa o item raso, não derruba a página.
 * - OAB: a origem só recebe o NÚMERO. A UF, quando a origem a escreve, filtra o item
 *   (`TjmtProcessoMapper::conferirOab`).
 * - Por grau (01/12/2026): a origem NÃO filtra grau (o SPA só tem número, parte, OAB, comarca e ano;
 *   medido em 02/12/2026). O slug do grau lê uma JANELA fixa de `janela_por_grau` páginas da origem
 *   e fica com os itens do grau (`idGrauJurisdicao` 2 = 2º grau; 0 Apolo e 1 PJe = 1º grau): a
 *   página N do grau é a N-ésima janela, então a venda de páginas continua determinística.
 */
class TjmtConsultaProcessualProvider implements ConsultaProvider
{
    public const POR_PAGINA = 60;

    /** Ponto do `Egresso` — a chave da fonte, como no TJGO. Sem declaração própria: sai direto. */
    private const PONTO = 'tjmt_processos';

    /** Slug → grau lido (`null` = os dois, a consulta combinada do motor interno). */
    private const GRAUS = [
        'tjmt/consulta-processual' => null,
        'tjmt/consulta-processual/primeiro-grau' => 1,
        'tjmt/consulta-processual/segundo-grau' => 2,
    ];

    public function __construct(
        private TjmtProcessoMapper $mapper = new TjmtProcessoMapper,
    ) {}

    public function nome(): string
    {
        return 'tjmt_consulta';
    }

    /** @param  string  $slug  `tjmt/consulta-processual`, com `/primeiro-grau` ou `/segundo-grau` para um grau só */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! array_key_exists($slug, self::GRAUS)) {
            return new RespostaProvider('fatal', 0, [], "Consulta do TJMT desconhecida: {$slug}.", billable: false, price: 0.0);
        }

        $grau = self::GRAUS[$slug];

        if (! (bool) config('consultas.providers.tjmt_consulta.habilitado', true)) {
            return $this->falha('A consulta ao TJMT ainda não está habilitada.');
        }

        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->falha('A saída de rede para o TJMT está recusada pela operação.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?? '';
        $pagina = max(1, (int) ($params['pagina'] ?? 1));
        $somenteRelacao = (bool) ($params['somente_relacao'] ?? false);

        if ($numero !== '') {
            return strlen($numero) === 20 ? $this->porNumero($numero, $grau) : $this->falha('Número de processo fora do padrão CNJ.');
        }

        if ($documento !== '') {
            return $this->relacao([['parteCpfCnpj' => $documento]], $pagina, $somenteRelacao, $documento, null, $grau);
        }

        if (($informada = trim((string) ($params['oab'] ?? ''))) !== '') {
            $oab = Oab::de($informada);

            return $oab === null
                ? $this->falha('OAB inválida: informe a UF e o número da inscrição.')
                : $this->relacao(self::grafiasOab($oab), $pagina, $somenteRelacao, null, $oab, $grau);
        }

        return $this->falha('A consulta ao TJMT precisa do número do processo, do CPF/CNPJ da parte ou da OAB.');
    }

    private function porNumero(string $numero, ?int $grau): RespostaProvider
    {
        [$busca, $erro] = $this->buscar(['numeroUnico' => $numero], 0, 5);

        if ($erro !== null) {
            return $erro;
        }

        if ($busca['itens'] === []) {
            return $this->vazio('Processo não localizado no TJMT.');
        }

        $processos = [];
        $noOutroGrau = 0;
        foreach ($busca['itens'] as $item) {
            if ((preg_replace('/\D/', '', (string) ($item['numeroUnico'] ?? '')) ?? '') !== $numero) {
                continue;
            }

            if ($grau !== null && self::grauDoItem($item) !== $grau) {
                $noOutroGrau++;

                continue;
            }

            if (($item['segredo'] ?? false) === true) {
                $processos[] = $this->mapper->registro($item);

                continue;
            }

            $detalhe = $this->detalhe($item);

            if ($detalhe === null) {
                return $this->retry('O TJMT não abriu a ficha do processo.');
            }

            $processos[] = $this->mapper->registro($item, $detalhe);
        }

        if ($processos === [] && $noOutroGrau > 0) {
            return $this->vazio("O processo não tem instância no {$grau}º grau do TJMT: corre só no outro grau.");
        }

        if ($processos === []) {
            return $this->retry('O TJMT não confirmou o número do processo solicitado.');
        }

        return $this->sucesso($this->ordenarInstancias($processos), 1, 1, count($processos));
    }

    /** 2 = 2º grau; 0 (Apolo) e 1 (PJe) = 1º grau — a mesma regra do `TjmtProcessoMapper`. */
    private static function grauDoItem(array $item): int
    {
        return (int) ($item['idGrauJurisdicao'] ?? 0) === 2 ? 2 : 1;
    }

    /**
     * A origem casa a OAB pela grafia GRAVADA em cada sistema — medido em 2026-10-15 com a 20607/MT:
     * `MT20607` → 282 no PJe; `20607` → 16 no Apolo (gravada `20.607`); `20607MT` → 1 no Apolo
     * (gravada `20607/MT`), sem sobreposição. Uma grafia só perderia a maior parte da carteira.
     *
     * @return list<array<string, string>>
     */
    public static function grafiasOab(Oab $oab): array
    {
        return [
            ['advogadoOAB' => $oab->uf.$oab->numero],
            ['advogadoOAB' => $oab->numero],
            ['advogadoOAB' => $oab->numero.$oab->uf],
        ];
    }

    /**
     * Uma página da relação, somando as buscas de `$filtros` (uma no documento; uma por grafia na
     * OAB). Total = soma; páginas = a maior; o mesmo processo achado por duas buscas entra uma vez.
     * Qualquer busca que falhe derruba a página: relação parcial não se afirma como inteira.
     *
     * Com `$grau`, a página é uma JANELA de `janela_por_grau` páginas da origem, filtrada no grau
     * (ver docblock da classe); a leitura para antes se a relação acabar.
     *
     * @param  list<array<string, string>>  $filtros
     */
    private function relacao(array $filtros, int $pagina, bool $somenteRelacao, ?string $documento, ?Oab $oab, ?int $grau = null): RespostaProvider
    {
        $maximas = max(1, (int) config('consultas.providers.tjmt_consulta.paginas_maximas', 166));
        $janela = $grau === null ? 1 : self::janelaPorGrau();
        $alcance = (int) ceil($maximas / $janela);

        if ($pagina > $alcance) {
            return new RespostaProvider('fatal', 0, [], "A consulta pública do TJMT alcança só as {$alcance} primeiras páginas.", billable: false, price: 0.0);
        }

        $busca = ['total' => 0, 'itens' => []];
        $paginas = 1;
        $vistos = [];
        $primeira = ($pagina - 1) * $janela + 1;
        $ultima = min($pagina * $janela, $maximas);

        for ($origem = $primeira; $origem <= $ultima; $origem++) {
            $total = 0;

            foreach ($filtros as $filtro) {
                [$parcial, $erro] = $this->buscar($filtro, ($origem - 1) * self::POR_PAGINA, self::POR_PAGINA);

                if ($erro !== null) {
                    return $erro;
                }

                $total += $parcial['total'];
                $paginas = max($paginas, (int) ceil($parcial['total'] / self::POR_PAGINA));

                foreach ($parcial['itens'] as $item) {
                    $chave = ($item['numeroUnico'] ?? '').'/'.($item['codigoProcesso'] ?? '');

                    if (! isset($vistos[$chave])) {
                        $vistos[$chave] = true;
                        $busca['itens'][] = $item;
                    }
                }
            }

            // O total declarado é o da primeira página lida: a origem reordena e recalcula entre
            // chamadas, e somar o de cada página multiplicaria o número.
            $busca['total'] = $origem === $primeira ? $total : $busca['total'];

            if ($origem >= $paginas) {
                break;
            }
        }

        $nadaConsta = $grau === null
            ? 'Nenhum processo consta no TJMT para o que foi consultado.'
            : "Nenhum processo consta no {$grau}º grau do TJMT para o que foi consultado.";

        if ($busca['total'] === 0 && $pagina === 1) {
            return $this->vazio($nadaConsta);
        }

        $lidos = count($busca['itens']);

        if ($grau !== null) {
            $busca['itens'] = array_values(array_filter($busca['itens'], fn (array $item) => self::grauDoItem($item) === $grau));

            if ($busca['itens'] === [] && $pagina === 1 && $ultima >= $paginas) {
                return $this->vazio($nadaConsta);
            }
        }

        $teto = $somenteRelacao ? 0 : max(0, (int) config('consultas.providers.tjmt_consulta.max_fichas', 60));
        $processos = [];
        $abertas = 0;
        $naoAbertas = 0;
        $restritos = 0;
        $outraUf = 0;
        $naoConfirmadas = 0;
        $identidades = [];

        foreach ($busca['itens'] as $item) {
            $estadoOab = null;

            if ($oab !== null) {
                [$estadoOab, $ids] = TjmtProcessoMapper::conferirOab($item, $oab);

                if ($estadoOab === 'outra_uf') {
                    $outraUf++;

                    continue;
                }

                foreach ($ids as $id) {
                    $identidades[$id] = true;
                }
            }

            if (($item['segredo'] ?? false) === true) {
                $restritos++;

                continue;
            }

            $detalhe = null;
            if ($abertas < $teto) {
                $abertas++;
                $this->respirar();
                $detalhe = $this->detalhe($item);
            }
            $naoAbertas += $detalhe === null ? 1 : 0;

            $registro = $this->mapper->registro($item, $detalhe, $documento);

            if ($estadoOab === 'ausente') {
                $registro['oab_nao_confirmada'] = true;
                $naoConfirmadas++;
            }

            $processos[] = $registro;
        }

        $extras = ['resultados_restritos' => $restritos];

        if ($grau !== null) {
            // A origem declara o total dos DOIS graus; o do grau só se conhece lendo. Por isso o
            // total do grau é o que esta janela achou, e o dos dois graus vai à parte.
            $extras += ['grau' => $grau, 'total_origem' => $busca['total'], 'itens_lidos' => $lidos];
        }

        if ($oab !== null) {
            $extras += [
                'oab_descartados_outra_uf' => $outraUf,
                'oab_nao_confirmadas' => $naoConfirmadas,
                'oab_cpfs_distintos' => count($identidades),
            ];
        }

        return $grau === null
            ? $this->sucesso($this->ordenarInstancias($processos), $pagina, $paginas, $busca['total'], $naoAbertas, $extras)
            : $this->sucesso($this->ordenarInstancias($processos), $pagina, (int) ceil(min($paginas, $maximas) / $janela),
                count($processos) + $restritos, $naoAbertas, $extras);
    }

    /** Páginas da origem (60 cada) lidas por página de um grau. */
    public static function janelaPorGrau(): int
    {
        return max(1, (int) config('consultas.providers.tjmt_consulta.janela_por_grau', 10));
    }

    /**
     * Mesmo número em mais de um sistema/grau — o recurso mantém o número, e o processo migrado do
     * Apolo para o PJe também (medido em 2026-10-15: `0007620-10.2019.8.11.0004` = PJe 2º grau,
     * PJe 1º grau e Apolo arquivado). A persistência grava UMA linha por número e o último registro
     * vence; por isso, dentro de cada número, a instância de movimentação mais recente vai por
     * último. Entre números diferentes, a ordem da origem fica.
     *
     * @param  list<array<string, mixed>>  $processos
     * @return list<array<string, mixed>>
     */
    private function ordenarInstancias(array $processos): array
    {
        $grupos = [];
        foreach ($processos as $i => $processo) {
            $grupos[(string) ($processo['processo'] ?? '')][] = [$i, $processo];
        }

        $saida = [];
        foreach ($grupos as $grupo) {
            usort($grupo, fn (array $a, array $b) => [(string) ($a[1]['ultimo_evento_em'] ?? ''), $a[0]]
                <=> [(string) ($b[1]['ultimo_evento_em'] ?? ''), $b[0]]);

            foreach ($grupo as [, $processo]) {
                $saida[] = $processo;
            }
        }

        return $saida;
    }

    /**
     * @param  array<string, string>  $filtro
     * @return array{0: array{total: int, itens: list<array<string, mixed>>}|null, 1: ?RespostaProvider}
     */
    private function buscar(array $filtro, int $skip, int $take): array
    {
        try {
            $resposta = $this->cliente()->get($this->url('/ProcessosJudiciais/v2'), ['Skip' => $skip, 'Take' => $take] + $filtro);
        } catch (\Throwable) {
            return [null, $this->retry('O TJMT não respondeu à consulta.')];
        }

        if ($resposta->status() === 422) {
            return [null, new RespostaProvider('fatal', 422, [],
                'O TJMT recusou os parâmetros da consulta: '.(string) ($resposta->json('message') ?? ''), billable: false, price: 0.0)];
        }

        $json = $resposta->successful() ? $resposta->json() : null;

        if (! is_array($json) || ! array_key_exists('totalRegistros', $json)) {
            return [null, $this->retry('O TJMT não devolveu uma relação reconhecida.')];
        }

        $itens = is_array($json['itens'] ?? null) ? array_values(array_filter($json['itens'], 'is_array')) : [];

        return [['total' => max(0, (int) $json['totalRegistros']), 'itens' => $itens], null];
    }

    /** @return array<string, mixed>|null */
    private function detalhe(array $item): ?array
    {
        $numero = preg_replace('/\D/', '', (string) ($item['numeroUnico'] ?? '')) ?? '';
        $codigo = preg_replace('/\D/', '', (string) ($item['codigoProcesso'] ?? '')) ?? '';

        if (strlen($numero) !== 20 || $codigo === '') {
            return null;
        }

        try {
            $resposta = $this->cliente()->get($this->url("/ProcessosJudiciais/{$numero}/{$codigo}"));
        } catch (\Throwable) {
            return null;
        }

        $json = $resposta->successful() ? $resposta->json() : null;

        return is_array($json) && (preg_replace('/\D/', '', (string) ($json['numeroUnico'] ?? '')) ?? '') === $numero ? $json : null;
    }

    private function cliente(): PendingRequest
    {
        $origem = rtrim((string) config('consultas.providers.tjmt_consulta.origem', 'https://consultaprocessual.tjmt.jus.br'), '/');

        $cliente = Http::acceptJson()
            ->timeout((int) config('consultas.providers.tjmt_consulta.timeout', 30))
            ->withHeaders([
                'User-Agent' => (string) config('consultas.providers.eproc.user_agent'),
                'Origin' => $origem,
                'Referer' => $origem.'/',
            ]);

        $proxy = Egresso::para(self::PONTO)->url();

        return $proxy === null ? $cliente : $cliente->withOptions(['proxy' => $proxy]);
    }

    private function url(string $caminho): string
    {
        return rtrim((string) config('consultas.providers.tjmt_consulta.url', 'https://hellsgate.tjmt.jus.br/consultaprocessual'), '/').$caminho;
    }

    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.tjmt_consulta.pausa_ms', 100)) * 1000);
    }

    /**
     * @param  list<array<string, mixed>>  $processos
     * @param  array<string, int>  $extras
     */
    private function sucesso(array $processos, int $pagina, int $paginas, int $total, int $naoAbertas = 0, array $extras = []): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => $processos,
            'pagina_atual' => $pagina,
            'paginas' => max(1, $paginas),
            'total_encontrado' => $total,
            'fichas_truncadas' => $naoAbertas,
        ] + $extras]], billable: false, price: 0.0);
    }

    private function vazio(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200,
            ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0]]],
            $mensagem, billable: false, price: 0.0);
    }

    private function retry(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: 0.0);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }
}
