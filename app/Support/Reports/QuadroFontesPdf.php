<?php

namespace App\Support\Reports;

use App\Support\CertidaoBadge;

/**
 * Quadro de fontes do relatório de consulta: uma LINHA por fonte, agrupada por assunto, com o que
 * exige leitura (apontamento, resposta não confirmada) no topo e o texto repetido dito uma vez só.
 *
 * Nasceu do lote 1135 (13/11/2026): 31 pesquisas processuais, 30 sem processos, viravam 26 páginas
 * de cartões idênticos, cada um repetindo o mesmo aviso. Aqui só ganha cartão próprio a fonte que
 * tem conteúdo além do veredito.
 *
 * Não classifica resposta de origem: lê o badge que o `ResultadoDetalhePresenter` já resolveu.
 */
final class QuadroFontesPdf
{
    /** Campos que só repetem o veredito ou a data: sozinhos, não justificam um cartão. */
    private const CAMPOS_TRIVIAIS = [
        'situação informada', 'total de registros', 'status da consulta', 'situação da busca',
        'data/hora da consulta', 'data da consulta', 'consultado em',
    ];

    /**
     * Achado que não é pendência: dinheiro parado no Banco Central é notícia a favor do
     * consultado. O presenter o pinta de vermelho para chamar atenção na tela; aqui ele ganha
     * destaque próprio e não entra na conta de "com apontamento".
     */
    private const ACHADOS_A_FAVOR = ['bcb_valores_receber'];

    private const HEX_ACHADO = '#0f766e';

    /**
     * @param  array<int, array<string, mixed>>  $blocos
     * @param  callable(string): string  $temaDe  chave da fonte → assunto exibido
     */
    public static function de(array $blocos, callable $temaDe): array
    {
        $contagemNotas = array_count_values(array_filter(array_map(
            fn (array $b) => trim((string) ($b['nota'] ?? '')), $blocos
        )));
        $notasComuns = array_filter($contagemNotas, fn (int $n) => $n >= 2);

        $leituras = [];
        $linhas = [];
        $detalhados = [];
        foreach ($blocos as $bloco) {
            $situacao = self::situacao($bloco);
            $marcas = [];
            foreach ((array) ($bloco['ressalvas_leitura'] ?? []) as $ressalva) {
                $texto = trim((string) (is_array($ressalva) ? ($ressalva['texto'] ?? '') : $ressalva));
                if ($texto === '') {
                    continue;
                }
                $posicao = array_search($texto, $leituras, true);
                if ($posicao === false) {
                    $leituras[] = $texto;
                    $posicao = count($leituras) - 1;
                }
                $marcas[] = $posicao + 1;
            }

            $nota = trim((string) ($bloco['nota'] ?? ''));
            $detalhar = self::pedeCartao($bloco, $situacao);
            if ($detalhar) {
                // No cartão, a observação comum e a ressalva de leitura já estão ditas no quadro.
                $detalhados[] = array_merge($bloco, [
                    'nota' => isset($notasComuns[$nota]) ? null : ($bloco['nota'] ?? null),
                    'ressalvas_leitura' => [],
                ]);
            }

            [$orgao, $complemento] = self::partesDoTitulo((string) ($bloco['titulo'] ?? 'Fonte'));
            $linhas[] = [
                'tema' => $temaDe((string) ($bloco['chave'] ?? '')),
                'titulo' => (string) ($bloco['titulo'] ?? 'Fonte'),
                'orgao' => $orgao,
                'complemento' => $complemento,
                'rotulo' => self::rotulo($bloco),
                'hex' => $situacao === 'achado' ? self::HEX_ACHADO : ($bloco['badge']['hex'] ?? CertidaoBadge::HEX_NEUTRO),
                'situacao' => $situacao,
                'registros' => self::campo($bloco, 'total de registros'),
                'motivo' => self::motivo($bloco),
                'fatos' => self::fatos($bloco),
                'marcas' => array_values(array_unique($marcas)),
                'cartao' => $detalhar ? count($detalhados) : null,
            ];
        }

        // Dentro de cada assunto: o que exige leitura sobe; o resto mantém a ordem da contratação.
        $peso = ['apontamento' => 0, 'pendente' => 1, 'achado' => 2, 'limpo' => 3, 'dados' => 3];
        $grupos = [];
        foreach ($linhas as $ordem => $linha) {
            $grupos[$linha['tema']][] = $linha + ['ordem' => $ordem];
        }
        foreach ($grupos as $tema => $doTema) {
            usort($doTema, fn (array $a, array $b) => [$peso[$a['situacao']], $a['ordem']] <=> [$peso[$b['situacao']], $b['ordem']]);
            $grupos[$tema] = [
                'tema' => $tema,
                'linhas' => $doTema,
                'com_registros' => (bool) array_filter($doTema, fn (array $l) => $l['registros'] !== null),
            ];
        }

        return [
            'total' => count($linhas),
            'apontamentos' => array_values(array_filter($linhas, fn (array $l) => $l['situacao'] === 'apontamento')),
            'pendentes' => array_values(array_filter($linhas, fn (array $l) => $l['situacao'] === 'pendente')),
            'achados' => array_values(array_filter($linhas, fn (array $l) => $l['situacao'] === 'achado')),
            'grupos' => array_values($grupos),
            'leituras' => $leituras,
            'notas' => array_map(
                fn (string $texto, int $n) => ['texto' => $texto, 'fontes' => $n],
                array_keys($notasComuns), array_values($notasComuns)
            ),
            'detalhados' => $detalhados,
        ];
    }

    /** apontamento | pendente | achado | limpo | dados */
    private static function situacao(array $bloco): string
    {
        if (in_array($bloco['chave'] ?? null, self::ACHADOS_A_FAVOR, true)
            && ($bloco['badge']['hex'] ?? null) === CertidaoBadge::HEX_IRREGULAR) {
            return 'achado';
        }

        if (($bloco['status_consulta'] ?? null) === 'EM_EMISSAO' || ($bloco['badge']['label'] ?? null) === 'Não consultada') {
            return 'pendente';
        }

        return match ($bloco['badge']['hex'] ?? null) {
            CertidaoBadge::HEX_IRREGULAR => 'apontamento',
            CertidaoBadge::HEX_INDETERMINADO, CertidaoBadge::HEX_FALHOU, CertidaoBadge::HEX_ERRO_INTERNO => 'pendente',
            CertidaoBadge::HEX_REGULAR => 'limpo',
            default => 'dados',
        };
    }

    private static function pedeCartao(array $bloco, string $situacao): bool
    {
        if (in_array($situacao, ['apontamento', 'achado'], true) || ! empty($bloco['listas']) || ($bloco['chave'] ?? '') === 'investigativa_cpf') {
            return true;
        }
        foreach ((array) ($bloco['itens'] ?? []) as $item) {
            if (! in_array(mb_strtolower(trim((string) ($item['label'] ?? ''))), self::CAMPOS_TRIVIAIS, true)) {
                return true;
            }
        }

        return false;
    }

    private static function rotulo(array $bloco): string
    {
        return (string) ($bloco['badge']['label']
            ?? self::campo($bloco, 'status da consulta')
            ?? self::campo($bloco, 'situação da busca')
            ?? 'Dados retornados');
    }

    private static function campo(array $bloco, string $rotulo): ?string
    {
        foreach ((array) ($bloco['itens'] ?? []) as $item) {
            if (mb_strtolower(trim((string) ($item['label'] ?? ''))) === $rotulo && filled($item['valor'] ?? null)) {
                return (string) $item['valor'];
            }
        }

        return null;
    }

    /** Texto da fonte que explica o veredito; some quando só repete a contagem do próprio rótulo. */
    private static function motivo(array $bloco): string
    {
        $motivo = trim((string) ($bloco['badge']['motivo'] ?? $bloco['mensagem'] ?? ''));

        return preg_match('/^\d+ processo\(s\) localizado\(s\)\.?$/u', $motivo) ? '' : $motivo;
    }

    /** Fatos curtos que acompanham um apontamento no destaque (valor, quantidade, inscrição). */
    private static function fatos(array $bloco): array
    {
        $fatos = [];
        foreach ((array) ($bloco['itens'] ?? []) as $item) {
            $valor = (string) ($item['valor'] ?? '');
            if ($valor !== '' && mb_strlen($valor) <= 60
                && preg_match('/valor|negativaç|inscriç|matrícula|quantidade/iu', (string) ($item['label'] ?? ''))) {
                $fatos[] = $item['label'].': '.$valor;
            }
        }

        return array_slice($fatos, 0, 3);
    }

    /** "TJSP / e-SAJ — Processos do 1º grau" → ["TJSP / e-SAJ", "Processos do 1º grau"]. */
    private static function partesDoTitulo(string $titulo): array
    {
        $partes = preg_split('/\s+—\s+|:\s+/u', $titulo, 2);

        return count($partes) === 2 ? [trim($partes[0]), trim($partes[1])] : [$titulo, ''];
    }
}
