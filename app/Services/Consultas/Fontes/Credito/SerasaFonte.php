<?php

namespace App\Services\Consultas\Fontes\Credito;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;
use App\Support\Consultas\ExigeDeposito;
use App\Support\DataBr;
use App\Support\Dinheiro;
use Illuminate\Support\Str;

class SerasaFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'serasa';
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return (string) config('consultas.providers.sollos.consultas.serasa_'.strtolower($tipoPessoa));
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.serasa', 5.49);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && ! ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)
            ? ExigeDeposito::MOTIVO
            : parent::motivoIndisponivel($alvo);
    }

    public function colunasComprovante(): array
    {
        return ['informante' => 'Informante', 'data_debito' => 'Débito em', 'valor' => 'Valor', 'natureza' => 'Natureza'];
    }

    protected function origemBase(): string
    {
        return 'Informação de crédito da Serasa (base privada). A consulta não emite certidão.';
    }

    /** O cache de deduplicação da consulta guarda o envelope retornado pelo provider. */
    public static function minimizarResposta(array $raw): array
    {
        $resultados = (array) ($raw['resultados'] ?? []);
        $score = self::campos($resultados['score'] ?? null, ['valor', 'faixa', 'descricao', 'probabilidade_inadimplencia', 'escala_referencia', 'mensagem']);
        $origem = (array) ($resultados['negativacao'] ?? []);
        $negativacao = self::campos($origem, ['possui', 'quantidade_ativas', 'quantidade_protestos', 'valor_total']);
        foreach ([
            'resumo' => ['tipo', 'quantidade', 'valorTotal'],
            'itens' => ['credor', 'data', 'valor', 'tipo'],
            'protestos' => ['data', 'valor', 'cidade', 'cartorio'],
        ] as $lista => $campos) {
            if (is_array($origem[$lista] ?? null)) {
                $negativacao[$lista] = array_map(fn ($item) => self::campos($item, $campos), self::itens($origem[$lista]));
            }
        }
        $cheques = $origem['cheques_sem_fundo'] ?? null;
        $negativacao['cheques_sem_fundo'] = is_array($cheques) ? count($cheques) : self::quantidade($cheques);

        return ['resultados' => compact('score', 'negativacao')] + self::campos($raw, ['consultaId', 'status', 'success', 'id', 'data_execucao', 'query_execution']);
    }

    private static function campos(mixed $dados, array $chaves): array
    {
        return is_array($dados) ? array_filter(array_intersect_key($dados, array_flip($chaves)), 'is_scalar') : [];
    }

    protected function mapearSucesso(array $resultados): array
    {
        $score = $this->lerScore((array) ($resultados['score'] ?? []));
        $neg = (array) ($resultados['negativacao'] ?? []);
        $registros = array_values(array_map(fn (array $item) => [
            'informante' => $this->texto($item['credor'] ?? null),
            'data_debito' => $this->data($item['data'] ?? null),
            'valor' => $this->valor($item['valor'] ?? null),
            'natureza' => $this->texto($item['tipo'] ?? null),
        ], self::itens($neg['itens'] ?? null)));
        $protestos = array_values(array_map(fn (array $item) => [
            'data' => $this->data($item['data'] ?? null),
            'valor' => $this->valor($item['valor'] ?? null),
            'cidade' => $this->texto($item['cidade'] ?? null),
            'cartorio' => $this->texto($item['cartorio'] ?? null),
        ], self::itens($neg['protestos'] ?? null)));

        $resumo = [];
        foreach (self::itens($neg['resumo'] ?? null) as $linha) {
            $tipo = Str::slug($this->texto($linha['tipo'] ?? null) ?? '', '_');
            $tipo = match ($tipo) {
                'protestos' => 'protesto',
                'cheques_sem_fundo' => 'cheque_sem_fundo',
                default => $tipo,
            };
            if ($tipo !== '') {
                $resumo[$tipo] = $linha;
            }
        }

        $ativas = self::quantidade($neg['quantidade_ativas'] ?? null);
        $qtdProtestos = self::quantidade($neg['quantidade_protestos'] ?? null);
        $qtdResumoProtestos = self::quantidade($resumo['protesto']['quantidade'] ?? null);
        $nProtestos = max($qtdProtestos ?? 0, $qtdResumoProtestos ?? 0, count($protestos));
        $cheques = max(self::quantidade($resumo['cheque_sem_fundo']['quantidade'] ?? null) ?? 0,
            is_array($neg['cheques_sem_fundo'] ?? null) ? count($neg['cheques_sem_fundo']) : (self::quantidade($neg['cheques_sem_fundo'] ?? null) ?? 0));
        $semProtestos = array_diff_key($resumo, ['protesto' => true]);
        $nResumo = array_sum(array_map(fn (array $linha) => self::quantidade($linha['quantidade'] ?? null) ?? 0, $semProtestos));
        $nDividas = max($ativas === null ? $nResumo : $ativas - $nProtestos, count($registros));

        $possui = $neg['possui'] ?? null;
        $total = Dinheiro::lerReais($neg['valor_total'] ?? null);
        $valorProtestos = Dinheiro::lerReais($resumo['protesto']['valorTotal'] ?? null);
        $consta = $possui === true || $nDividas > 0 || $nResumo > 0 || $nProtestos > 0 || $cheques > 0
            || $total > 0 || array_filter($resumo, fn ($linha) => Dinheiro::lerReais($linha['valorTotal'] ?? null) > 0) !== [];
        $nada = $possui === false && ! $consta;
        $apurouProtestos = $qtdProtestos !== null || $qtdResumoProtestos !== null || is_array($neg['protestos'] ?? null) || $nada;
        if ($valorProtestos === null && ($nProtestos > 0 || $apurouProtestos || $ativas === 0)) {
            $valorProtestos = count($protestos) === $nProtestos ? $this->somar($protestos, 'valor') : null;
        }
        $valorDividas = $resumo !== []
            ? $this->somar($semProtestos, 'valorTotal')
            : ($total !== null && $valorProtestos !== null && $total >= $valorProtestos ? $total - $valorProtestos : null);

        return [
            'status' => $consta ? 'Positiva' : ($nada ? 'Negativa' : 'INDETERMINADO'),
            'nada_consta' => $consta ? false : ($nada ? true : null),
            'total_registros' => $nDividas,
            'valor_total' => $this->valor($valorDividas),
            'registros' => $registros,
            'protestos_informados' => $apurouProtestos ? $nProtestos : null,
            'protestos_valor_total' => $this->valor($valorProtestos),
            'protestos' => $protestos,
            'cheques_sem_fundo' => $cheques,
            'mensagem' => match (true) {
                $consta => 'A Serasa informou restrições de crédito.',
                $nada => 'A Serasa não informou restrições para este documento.',
                default => 'A Serasa não confirmou o resultado das restrições.',
            },
        ] + $score;
    }

    private function lerScore(array $score): array
    {
        $valor = self::quantidade($score['valor'] ?? null);
        $faixa = $this->texto($score['faixa'] ?? $score['mensagem'] ?? null);
        $faixa = $faixa === null ? null : Str::ucfirst(mb_strtolower($faixa));
        $motivo = $this->texto($score['descricao'] ?? null);
        if ($motivo !== null) {
            $motivo = Str::ascii(mb_strtoupper($motivo)) === 'DEFAULT - DIVIDA VENCIDA COM INSTITUICAO FINANCEIRA HA MAIS DE 90 DIAS'
                ? 'Dívida com banco há mais de 90 dias'
                : Str::ucfirst(mb_strtolower(str_replace(['—', '–'], ',', $motivo)));
        }

        $escala = $this->texto($score['escala_referencia'] ?? null);

        return array_filter([
            'score' => $valor,
            'score_faixa' => $faixa,
            'score_texto' => $valor !== null
                ? 'Score '.$valor.($faixa !== null ? " ({$faixa})" : '').', estimativa da origem, não é decisão de crédito.'
                : null,
            'score_motivo' => $motivo,
            'probabilidade' => $this->texto($score['probabilidade_inadimplencia'] ?? null),
            'escala' => $escala !== null && preg_match('/^Escala de (\d+) a (\d+)$/i', $escala, $partes)
                && (int) $partes[2] > (int) $partes[1]
                ? ['minimo' => (int) $partes[1], 'maximo' => (int) $partes[2]] : null,
        ], fn ($campo) => $campo !== null);
    }

    private static function itens(mixed $valor): array
    {
        return is_array($valor) ? array_filter($valor, 'is_array') : [];
    }

    private static function quantidade(mixed $valor): ?int
    {
        return is_numeric($valor) && $valor >= 0 ? (int) $valor : null;
    }

    protected function texto(mixed $valor): ?string
    {
        return is_string($valor) || is_numeric($valor) ? parent::texto($valor) : null;
    }

    private function data(mixed $valor): ?string
    {
        $data = DataBr::formatar($this->texto($valor));

        return $data !== null && preg_match('#^\d{2}/\d{2}/\d{4}$#D', $data) ? $data : null;
    }

    private function valor(mixed $valor): ?string
    {
        $reais = Dinheiro::lerReais($valor);

        return $reais === null ? null : $this->reais($reais);
    }

    private function somar(array $itens, string $campo): ?float
    {
        $total = 0.0;
        foreach ($itens as $item) {
            $valor = Dinheiro::lerReais($item[$campo] ?? null);
            if ($valor === null) {
                return null;
            }
            $total += $valor;
        }

        return $total;
    }
}
