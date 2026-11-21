<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

abstract class TjbaPjeFonteBase extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function provider(): string
    {
        return 'tjba_pje';
    }

    public function sistema(): string
    {
        return 'pje';
    }

    public function grausAtendidos(): array
    {
        return [$this->caderno() === 'primeiro-grau' ? 1 : 2];
    }

    public function slug(): string
    {
        return 'tjba-pje/'.$this->caderno();
    }

    protected function tribunal(): string
    {
        return 'tjba';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da Bahia';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.05'];
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return $sistema === null || strtolower($sistema) === 'pje';
    }

    public function aceitaBuscaPorOab(): bool
    {
        return (bool) config('consultas.providers.tjba_pje.busca_partes_habilitada', false);
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return (bool) config('consultas.providers.tjba_pje.busca_partes_habilitada', false);
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjba_pje.habilitado') && filled(config('services.twocaptcha.key'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04);
    }

    public function params(array $alvo): array
    {
        $p = parent::params($alvo);
        if (empty($p['processo']) && empty($p['documento']) && empty($p['oab'])) {
            $p['nome_parte'] = trim((string) ($alvo['nome_parte'] ?? $alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        }
        // Vigilância: só a autuação recente, para não refazer a partição inteira todo dia.
        if (empty($p['processo']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($alvo['autuacao_desde'] ?? ''))) {
            $p['autuacao_desde'] = $alvo['autuacao_desde'];
        }

        return $p;
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ! empty($p['processo']) || ($this->aceitaBuscaPorDocumento()
            && (! empty($p['documento']) || ! empty($p['oab']) || ! empty($p['nome_parte'])));
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['sistema_origem', 'busca_nominal', 'identidade_confirmada']);
    }

    /** Sem teto: o provider particiona por data de autuação e declara o que ficar pendente. */
    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);
        if ($raw['data'][0]['relacao_truncada'] ?? false) {
            $out[$this->chave()]['mensagem'] .= ' '.$this->avisoDoBuraco(
                (array) ($raw['data'][0]['periodos_pendentes'] ?? []),
                is_array($raw['data'][0]['relacao_raiz'] ?? null) ? $raw['data'][0]['relacao_raiz'] : null,
                (int) ($raw['data'][0]['total_encontrado'] ?? 0),
            );
            // Sem isto o chip do topo diz "12 processos" sobre uma relação que a própria mensagem
            // declara incompleta. Mesma convenção do TRF1 e do teto do PJe desde 2026-09-11.
            $out[$this->chave()]['relacao_limitada'] = true;
        }
        if ($raw['data'][0]['processos'][0]['busca_nominal'] ?? false) {
            $out[$this->chave()]['mensagem'] .= ' Busca por nome: confirme a identidade das partes; homônimos podem aparecer.';
        }

        return $out;
    }

    /**
     * O TAMANHO do buraco da partição por datas, não só a existência dele.
     *
     * 🔴 A frase antiga ("algum período de autuação tem mais processos do que a consulta pública
     * exibe") é verdadeira e inútil: o cliente não sabe se faltam 2 processos ou 400, e por isso não
     * sabe se precisa do número do processo ou se a relação já serve. O provider agora grava, por
     * fatia pendente, o total que a ORIGEM declarou e quantos entregou (`TjbaPjeProvider::coletar`),
     * então aqui o número é somado, não estimado.
     *
     * Quatro casos, e nenhum vira o outro:
     * - `motivo: contado` → a origem declarou o total da fatia; faltam `declarados - entregues`;
     * - `limitada` → a origem cortou a contagem em 50, o total é PISO e o aviso diz "ao menos";
     * - `motivo: nao_pesquisado` → a fatia NUNCA foi buscada (orçamento de captchas ou tempo
     *   esgotado). Não é falha da origem, e dizer "não respondeu" seria culpar o tribunal;
     * - `motivo: falhou` → foi buscada e a origem não respondeu em três tentativas.
     *
     * E quando nenhuma fatia trouxe contagem, sobra o total que a origem declarou para o período
     * INTEIRO na primeira busca (`relacao_raiz`) — útil só em alvo pequeno: 🔴 medido em 07/11/2026
     * no Bradesco (`60746948000112`), o PJe BA **corta toda contagem em 50** ("somente os 50
     * primeiros"), então a raiz devolveu `50, limitada` enquanto a relação entregou 514. Para
     * litigante massivo o tamanho do buraco é **indeclarável pela origem**, e o que se declara é
     * quantas janelas ficaram de fora e qual intervalo elas cobrem.
     *
     * @param  list<array{de?: string, ate?: string, declarados?: int|null, entregues?: int, limitada?: bool|null, motivo?: string}|list<string>>  $pendentes
     * @param  array{declarados?: int, limitada?: bool}|null  $raiz
     */
    private function avisoDoBuraco(array $pendentes, ?array $raiz = null, int $entregues = 0): string
    {
        $faltam = 0;
        $piso = false;
        $naoPesquisadas = 0;
        $falharam = 0;
        $janelas = [];
        $limites = [];
        foreach ($pendentes as $fatia) {
            if (! is_array($fatia)) {
                continue;
            }
            // Formato posicional [de, ate] é o contrato anterior a 2026-11-07; resultado já
            // persistido continua legível, só sem os números.
            $de = (string) ($fatia['de'] ?? $fatia[0] ?? '');
            $ate = (string) ($fatia['ate'] ?? $fatia[1] ?? '');
            if ($de !== '' && $ate !== '') {
                $janelas[] = $this->dataBr($de).' a '.$this->dataBr($ate);
                $limites[] = $de;
                $limites[] = $ate;
            }
            $declarados = $fatia['declarados'] ?? null;
            if ($declarados === null) {
                ($fatia['motivo'] ?? 'nao_pesquisado') === 'falhou' ? $falharam++ : $naoPesquisadas++;

                continue;
            }
            $faltam += max(0, (int) $declarados - (int) ($fatia['entregues'] ?? 0));
            $piso = $piso || ($fatia['limitada'] ?? false) === true;
        }

        // Nenhuma fatia pendente trouxe número: cai no total declarado para o período inteiro.
        if ($faltam === 0 && isset($raiz['declarados'])) {
            $faltam = max(0, (int) $raiz['declarados'] - $entregues);
            $piso = $piso || ($raiz['limitada'] ?? false) === true;
        }

        $aviso = 'Lista incompleta: a consulta pública do PJe não entrega todos os processos de um '
            .'período de autuação numa busca só. Os processos listados são reais.';

        if ($faltam > 0) {
            $aviso .= ' Faltam '.($piso ? 'ao menos ' : '').$faltam.' processo(s)';
            if ($janelas !== []) {
                $aviso .= ' em '.count($janelas).' período(s) de autuação ('.$this->listarJanelas($janelas).')';
            }
            $aviso .= '.';
        }
        if ($naoPesquisadas > 0) {
            sort($limites);
            $aviso .= ' '.($faltam > 0 ? 'Outro(s) ' : '').$naoPesquisadas.' período(s) de autuação não '
                .'chegaram a ser pesquisados por limite desta consulta'
                .(count($limites) > 1 ? ', cobrindo '.$this->dataBr(reset($limites)).' a '.$this->dataBr(end($limites)) : '')
                .'; a origem não publica quantos processos há neles.';
        }
        if ($falharam > 0) {
            $aviso .= ' '.$falharam.' período(s) não responderam na origem.';
        }
        if ($faltam === 0 && $naoPesquisadas === 0 && $falharam === 0) {
            $aviso .= ' A origem não declarou quanto falta.';
        }

        return $aviso.' Para fechar um alvo assim, consulte pelo número do processo.';
    }

    /** Vírgula e "e", nunca `; ` nem ` · `: o card quebra o texto neles. */
    private function listarJanelas(array $janelas): string
    {
        $mostrar = array_slice($janelas, 0, 3);
        $resto = count($janelas) - count($mostrar);
        $texto = count($mostrar) === 1 ? $mostrar[0]
            : implode(', ', array_slice($mostrar, 0, -1)).' e '.end($mostrar);

        return $resto > 0 ? $texto.' e mais '.$resto : $texto;
    }

    private function dataBr(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) ? $m[3].'/'.$m[2].'/'.$m[1] : $iso;
    }

    public function movimentacoesDe(array $registro): array
    {
        $out = parent::movimentacoesDe($registro);
        usort($out, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $out;
    }
}
