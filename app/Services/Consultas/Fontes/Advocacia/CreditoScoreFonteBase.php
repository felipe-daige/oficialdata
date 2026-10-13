<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;
use App\Support\Consultas\ExigeDeposito;

/**
 * Score de crédito + negativações pela Sollos — base das duas consultas do mesmo layout SCPC
 * (`NET-xxx`): #49 (CPF) e #88 (CNPJ). Medidas na Fase A de 2026-10-07
 * (docs/provedores/sollos/credito-avulsas.md).
 *
 * O que decide o veredito são as NEGATIVAÇÕES, nunca o score: `NET-300-TOT-DEBITOS` (quantidade e
 * total) e `NET-301-RELACAO-DEB` (um débito por linha — com um só débito a origem devolve OBJETO,
 * não lista). `NET-146-TIT-PROT` não vazio também conta como restrição. Sem o bloco de crédito a
 * origem não respondeu à pergunta: `INDETERMINADO`, mesmo com score.
 *
 * 🔴 O `NET-146-TIT-PROT` veio VAZIO no #88 para um CNPJ com 7 protestos conhecidos (#40/#217 do
 * mesmo dia). O card não promete protesto: quem responde é `protestos` / `protestos_resumo`.
 *
 * Minimização: a resposta traz nome, documento, nascimento, sócios, endereço e contatos — nada disso
 * é gravado. O bloco leva só score e débitos.
 */
abstract class CreditoScoreFonteBase extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    private const MAX_REGISTROS = 200;

    /** Faixa textual que a origem devolve ao lado do score (`score.mensagem`). */
    private const FAIXAS = [
        'BAIXO' => 'Baixo',
        'REGULAR' => 'Regular',
        'BOM' => 'Bom',
        'MUITO BOM' => 'Muito bom',
        'OTIMO' => 'Ótimo',
        'ÓTIMO' => 'Ótimo',
        'EXCELENTE' => 'Excelente',
        'ALTO' => 'Alto',
        'MEDIO' => 'Médio',
        'MÉDIO' => 'Médio',
    ];

    /** Chave do bloco de crédito em `resultados` (`credito` no #49, `registroCredito` no #88). */
    abstract protected function chaveCredito(): string;

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && in_array($this->tipoPessoa($alvo), $this->aceitaPessoa(), true)
            && ! ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)) {
            return ExigeDeposito::MOTIVO;
        }

        return $this->aceitaPessoa() === ['PF'] ? 'Esta consulta é só para CPF.' : 'Esta consulta é só para CNPJ.';
    }

    public function colunasComprovante(): array
    {
        return [
            'informante' => 'Informante',
            'data_debito' => 'Débito em',
            'data_disponibilizacao' => 'Incluído em',
            'praca' => 'Base',
            'uf' => 'UF',
            'valor' => 'Valor',
        ];
    }

    protected function origemBase(): string
    {
        return 'Informação de bureau de crédito (base privada). Não é certidão e não substitui a consulta '
            .'formal ao SPC/Serasa/Boa Vista.';
    }

    protected function mapearSucesso(array $r): array
    {
        $score = $this->score($r['score'] ?? null);
        $faixa = $this->faixa($r['score']['mensagem'] ?? null);
        $scoreBloco = array_filter([
            'score' => $score,
            'score_faixa' => $faixa,
            'score_texto' => $score !== null
                ? 'Score '.$score.($faixa !== null ? " ({$faixa})" : '').' — estimativa da origem, não é decisão de crédito.'
                : null,
        ], fn ($v) => $v !== null);

        $credito = $r[$this->chaveCredito()] ?? null;
        if (! is_array($credito)) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem informar as negativações.'] + $scoreBloco;
        }

        $relacao = $credito['NET-301-RELACAO-DEB'] ?? [];
        $relacao = is_array($relacao) && ! array_is_list($relacao) ? [$relacao] : (array) $relacao;

        $registros = [];
        foreach ($relacao as $deb) {
            if (! is_array($deb) || count($registros) >= self::MAX_REGISTROS) {
                continue;
            }
            $registros[] = array_filter([
                'informante' => $this->texto($deb['NET-301-INFORMANTE'] ?? null),
                'data_debito' => $this->data($deb['NET-301-DT-DEBITO'] ?? null),
                'data_disponibilizacao' => $this->data($deb['NET-301-DT-DISP'] ?? null),
                'praca' => $this->texto($deb['NET-301-CIDADE'] ?? null),
                'uf' => $this->texto($deb['NET-301-UF'] ?? null),
                'valor' => $this->reais($deb['NET-301-VALORN'] ?? null),
            ], fn ($v) => $v !== null);
        }

        $totais = is_array($credito['NET-300-TOT-DEBITOS'] ?? null) ? $credito['NET-300-TOT-DEBITOS'] : [];
        $quantidade = max((int) ltrim((string) ($totais['NET-300-QUANT'] ?? '0'), '0'), count($registros));
        $protestos = is_array($credito['NET-146-TIT-PROT'] ?? null) ? count($credito['NET-146-TIT-PROT']) : 0;
        $consta = $quantidade > 0 || $protestos > 0;

        $mensagem = match (true) {
            $quantidade > 0 => "Consta(m) {$quantidade} negativação(ões) em bureau de crédito"
                .(($v = $this->reais($totais['NET-300-VALORN'] ?? null)) ? ", total de {$v}" : '').'.',
            $protestos > 0 => "A origem informou {$protestos} título(s) protestado(s). Para o detalhe, use a consulta de protestos.",
            default => 'Nenhuma negativação em bureau de crédito para este documento.',
        };

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'total_registros' => $quantidade,
            'valor_total' => $this->reais($totais['NET-300-VALORN'] ?? null),
            'primeiro_debito' => $this->data($totais['NET-300-PRIM-DEB'] ?? null),
            'ultimo_debito' => $this->data($totais['NET-300-ULTI-DEB'] ?? null),
            'protestos_informados' => $protestos,
            'registros' => $registros,
            'mensagem' => $mensagem,
        ] + $scoreBloco;
    }

    private function score(mixed $score): ?int
    {
        $valor = is_array($score) ? ($score['valor'] ?? null) : null;

        return is_numeric($valor) && (int) $valor >= 0 ? (int) $valor : null;
    }

    private function faixa(mixed $texto): ?string
    {
        $texto = $this->texto($texto);
        if ($texto === null) {
            return null;
        }

        return self::FAIXAS[mb_strtoupper($texto)] ?? mb_convert_case(mb_strtolower($texto), MB_CASE_TITLE);
    }

    /** "20260907" → "07/09/2026". */
    private function data(mixed $valor): ?string
    {
        $texto = preg_replace('/\D/', '', (string) ($valor ?? ''));

        return strlen($texto) === 8 && (int) $texto > 0
            ? substr($texto, 6, 2).'/'.substr($texto, 4, 2).'/'.substr($texto, 0, 4)
            : null;
    }
}
