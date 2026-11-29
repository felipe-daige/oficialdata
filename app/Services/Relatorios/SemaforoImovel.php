<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use App\Services\Cartorio\LeituraMatricula;

/**
 * Semáforo do R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §6). Regra pura.
 *
 * 🔴 O verde nunca diz "imóvel livre": diz o que foi consultado e manda conferir o checklist.
 */
class SemaforoImovel
{
    public const TEXTO_VERDE = 'Não encontramos impedimento nas bases consultadas e na leitura da matrícula. Confira o checklist antes de assinar.';

    private const ONUS_VERMELHO = ['penhora', 'arresto', 'sequestro', 'indisponibilidade', 'inalienabilidade', 'compromisso_compra_venda'];

    private const ONUS_AMARELO = ['hipoteca', 'alienacao_fiduciaria', 'usufruto'];

    private const PREFEITURA_VERMELHO = ['geosampa_tombamento', 'geosampa_desapropriacao'];

    private const PREFEITURA_AMARELO = ['geosampa_areas_contaminadas', 'geosampa_melhoramento_viario', 'geosampa_imovel_notificado', 'cnd_imovel_municipal'];

    /**
     * Situação própria da certidão de IPTU: a prefeitura não conhece a inscrição. Não é negativa
     * (o imóvel não foi dado como quite), e o leitor genérico a trataria como tal.
     */
    public const IPTU_NAO_ENCONTRADA = 'nao_encontrada';

    /**
     * @param  array{
     *   leitura_status: string,
     *   recusados?: int,
     *   onus_vigentes?: list<array<string,mixed>>,
     *   conferencia?: array{vendedores: list<array<string,mixed>>, nao_informados: list<array<string,mixed>>},
     *   vendedores_cor?: list<array{nome: string, cor: string}>,
     *   donos_acao_anterior?: list<array{nome: string}>,
     *   prefeitura?: list<array{chave: string, rotulo?: string, situacao: string}>,
     *   sem_resposta?: list<string>,
     * }  $f
     * @return array{cor: string, gatilhos: list<array{cor: string, texto: string}>, texto: ?string}
     */
    public function avaliar(array $f): array
    {
        $v = RelatorioPedido::SEMAFORO_VERMELHO;
        $a = RelatorioPedido::SEMAFORO_AMARELO;
        $g = [];

        foreach ((array) data_get($f, 'conferencia.vendedores', []) as $vend) {
            if (($vend['resultado'] ?? null) === ConferenciaVendedor::NAO_CONFERE) {
                $g[] = [$v, 'O vendedor '.($vend['nome'] ?: 'informado').' não confere com o dono atual da matrícula.'];
            } elseif (($vend['resultado'] ?? null) === ConferenciaVendedor::NAO_VERIFICAVEL) {
                $g[] = [$a, 'Não foi possível conferir o vendedor '.($vend['nome'] ?: 'informado').' com a matrícula.'];
            }
        }
        foreach ((array) data_get($f, 'conferencia.nao_informados', []) as $dono) {
            $g[] = [$a, ($dono['nome'] ?: 'Um proprietário atual').' consta como dono na matrícula e não foi informado como vendedor.'];
        }

        foreach ((array) ($f['onus_vigentes'] ?? []) as $o) {
            $tipo = (string) ($o['tipo'] ?? '');
            $nome = LeituraMatricula::TIPOS_ONUS[$tipo] ?? $tipo;
            if (in_array($tipo, self::ONUS_VERMELHO, true)) {
                $g[] = [$v, "{$nome} em vigor (".($o['ato'] ?? '-').').'];
            } elseif (in_array($tipo, self::ONUS_AMARELO, true)) {
                $g[] = [$a, "{$nome} em vigor (".($o['ato'] ?? '-').'): condiciona a venda.'];
            }
        }

        foreach ((array) ($f['prefeitura'] ?? []) as $p) {
            if ($p['chave'] === 'cnd_imovel_municipal' && ($p['situacao'] ?? null) === self::IPTU_NAO_ENCONTRADA) {
                $g[] = [$a, 'Prefeitura: inscrição do IPTU não encontrada; confira o número no carnê.'];

                continue;
            }
            if (($p['situacao'] ?? null) !== LeitorResultados::POSITIVA) {
                continue;
            }
            $rotulo = (string) ($p['rotulo'] ?? $p['chave']);
            if ($p['chave'] === 'cnd_imovel_municipal') {
                $g[] = [$a, 'Prefeitura: consta débito de IPTU do imóvel. A dívida acompanha o imóvel; exija a quitação antes da escritura.'];
            } elseif (in_array($p['chave'], self::PREFEITURA_VERMELHO, true)) {
                $g[] = [$v, "Prefeitura: {$rotulo}."];
            } elseif (in_array($p['chave'], self::PREFEITURA_AMARELO, true)) {
                $g[] = [$a, "Prefeitura: {$rotulo}."];
            }
        }

        foreach ((array) ($f['vendedores_cor'] ?? []) as $vc) {
            if (in_array($vc['cor'] ?? null, [$v, $a], true)) {
                $g[] = [$vc['cor'], 'Vendedor '.$vc['nome'].': '.($vc['cor'] === $v ? 'alto risco' : 'pontos de atenção').' nas certidões e processos.'];
            }
        }

        // Alertas da leitura que mudam a compra (os demais já viraram gatilho pelos ônus acima).
        foreach ((array) ($f['alertas_leitura'] ?? []) as $al) {
            match ($al['codigo'] ?? null) {
                'venda_apos_constricao', 'titular_falecido' => $g[] = [$v, (string) $al['texto']],
                'consolidacao_fiduciaria' => $g[] = [$a, (string) $al['texto']],
                default => null,
            };
        }

        foreach ((array) ($f['donos_acao_anterior'] ?? []) as $d) {
            $g[] = [$a, 'Ação contra '.$d['nome'].' já existia quando o imóvel foi transmitido.'];
        }

        if (($f['leitura_status'] ?? null) === LeituraMatricula::STATUS_FALHOU) {
            $g[] = [$a, 'A leitura automática da matrícula não pôde ser feita (instabilidade na integração); confira o PDF anexo.'];
        } elseif (! in_array($f['leitura_status'] ?? null, [LeituraMatricula::STATUS_CONCLUIDA], true)) {
            $g[] = [$a, 'Não conseguimos ler a matrícula com segurança; confira o PDF anexo.'];
        } elseif ((int) ($f['recusados'] ?? 0) > 0) {
            $g[] = [$a, 'A leitura deixou campos em branco por não conseguir conferir o número no documento.'];
        }

        foreach ((array) ($f['sem_resposta'] ?? []) as $rotulo) {
            $g[] = [$a, "{$rotulo}: a fonte não respondeu."];
        }

        $gatilhos = array_map(fn ($x) => ['cor' => $x[0], 'texto' => $x[1]], $g);
        usort($gatilhos, fn ($x, $y) => ($x['cor'] === $v ? 0 : 1) <=> ($y['cor'] === $v ? 0 : 1));
        $cores = array_column($gatilhos, 'cor');
        $cor = in_array($v, $cores, true) ? $v : ($cores !== [] ? $a : RelatorioPedido::SEMAFORO_VERDE);

        return ['cor' => $cor, 'gatilhos' => $gatilhos, 'texto' => $cor === RelatorioPedido::SEMAFORO_VERDE ? self::TEXTO_VERDE : null];
    }

    public static function rotulo(?string $cor): string
    {
        return match ($cor) {
            RelatorioPedido::SEMAFORO_VERMELHO => 'Não compre sem resolver',
            RelatorioPedido::SEMAFORO_AMARELO => 'Atenção',
            RelatorioPedido::SEMAFORO_VERDE => 'Sem impedimento encontrado',
            default => '-',
        };
    }
}
