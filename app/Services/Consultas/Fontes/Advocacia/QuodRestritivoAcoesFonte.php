<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;
use App\Support\Consultas\ExigeDeposito;

/**
 * Cobranças no bureau Quod pela Sollos (#32 CPF / #34 CNPJ). Também disponível na venda avulsa administrativa do Estúdio.
 *
 * O retorno comprovado é o PJ (smoke de 23/12/2026). O envelope PF é SUPOSTO análogo, sem prova
 * paga: por isso os nomes com PJ/PF do caminho não são fixados. Se não bater, sai INDETERMINADO,
 * nunca "nada consta". O `custoCreditos()` é o do PJ (o maior dos dois).
 */
final class QuodRestritivoAcoesFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    private const RELACOES = [
        'negativacoes' => 'Negativações',
        'acoes' => 'Ações de cobrança',
        'falencias' => 'Falências e recuperações',
        'ccf' => 'Cheques sem fundo',
    ];

    public function chave(): string
    {
        return 'quod_restritivo_acoes';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.quod_restritivo_acoes');
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return (string) config('consultas.providers.sollos.consultas.quod_restritivo_acoes_'.strtolower($tipoPessoa));
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && ! ExigeDeposito::bloqueada($this->chave(), $alvo['user_id'] ?? null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ExigeDeposito::bloqueada($this->chave(), $alvo['user_id'] ?? null)
            ? ExigeDeposito::MOTIVO
            : parent::motivoIndisponivel($alvo);
    }

    public function colunasComprovante(): array
    {
        return ['relacao' => 'Relação', 'ocorrencias' => 'Ocorrências', 'valor' => 'Valor'];
    }

    protected function origemBase(): string
    {
        return 'Base privada de crédito Quod. Não é certidão. A cobertura das ações é restrita a cobranças.';
    }

    protected function mapearSucesso(array $resultados): array
    {
        // quodVerifiqPJ > VerifiQPJResponseEx > Response > Records > QdpjVerifiQPJOutput[0]
        $resposta = $this->primeiro($this->primeiro($resultados))['Response'] ?? null;
        $negativo = $this->primeiro($resposta['Records'] ?? null)[0]['Restrictive']['Negative'] ?? null;
        $indeterminado = ['status' => 'INDETERMINADO', 'mensagem' => 'O bureau não confirmou o resultado das cobranças.'];
        if (! in_array($resposta['Header']['Status'] ?? null, [0, '0'], true) || ! is_array($negativo)) {
            return $indeterminado;
        }

        $blocos = [];
        foreach ([
            'negativacoes' => ['Apontamento', 'CountApontamento', 'AmountTotal'],
            'acoes' => ['LawSuitLevelsApontamento', 'CountLawsuits', 'AmountLawsuitTotal'],
            'falencias' => ['LawSuitBankruptApontamento', 'CountLawsuits', 'AmountLawsuitTotal'],
            'ccf' => ['CCFApontamento', 'CountBounceTotal', null],
        ] as $bloco => [$nome, $contagem, $valor]) {
            $grupos = $negativo[$nome.'s'][$nome] ?? null;
            if (! is_array($grupos) || ! array_is_list($grupos)) {
                return $indeterminado;
            }
            $quantidade = $centavos = 0;
            $itens = [];
            foreach ($grupos as $grupo) {
                $qtd = $grupo[$contagem] ?? null;
                if (! is_numeric($qtd) || ! ctype_digit((string) $qtd)) {
                    return $indeterminado;
                }
                $quantidade += (int) $qtd;
                if ($valor === null) {
                    continue;
                }
                $centavos = $centavos !== null && is_numeric($grupo[$valor] ?? null)
                    ? $centavos + (int) round($grupo[$valor] * 100)
                    : ($qtd > 0 ? null : $centavos);
                $detalhes = $bloco === 'negativacoes'
                    ? ($grupo['ApontamentoDetails']['ApontamentoDetail'] ?? [])
                    : ($grupo['LawSuitDetails']['LawSuitDetail'] ?? []);
                if (! is_array($detalhes) || count($detalhes) > $qtd) {
                    return $indeterminado;
                }
                foreach ($detalhes as $item) {
                    if (is_array($item)) {
                        $itens[] = $item;
                    }
                }
            }
            $blocos[$bloco] = ['quantidade' => $quantidade];
            if ($valor !== null) {
                $blocos[$bloco]['valor_total'] = $centavos === null ? null : $centavos / 100.0;
                $blocos[$bloco]['itens'] = $this->itens($bloco, $itens);
            }
        }

        $consta = array_sum(array_column($blocos, 'quantidade')) > 0;

        $registros = [];
        foreach ($consta ? self::RELACOES : [] as $bloco => $rotulo) {
            $registros[] = array_filter([
                'relacao' => $rotulo,
                'ocorrencias' => $blocos[$bloco]['quantidade'],
                'valor' => $this->reais($blocos[$bloco]['valor_total'] ?? null),
            ], fn ($v) => $v !== null);
        }

        return $blocos + [
            'registros' => $registros,
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'mensagem' => $consta ? 'Há apontamentos no bureau de crédito.' : 'Sem apontamentos no bureau de crédito.',
        ];
    }

    private function primeiro(mixed $no): ?array
    {
        $filho = is_array($no) ? reset($no) : null;

        return is_array($filho) ? $filho : null;
    }

    private function itens(string $bloco, array $itens): array
    {
        if ($bloco === 'negativacoes') {
            return array_map(fn (array $item) => [
                'credor' => $this->texto($item['CompanyName'] ?? null),
                'natureza' => $this->texto($item['Nature'] ?? null),
                'valor' => is_numeric($item['Amount'] ?? null) ? (float) $item['Amount'] : null,
                'ocorrido_em' => $this->data($item['DateOccurred'] ?? null)?->format('d/m/Y'),
            ], array_slice($itens, 0, 100));
        }

        // Ordena antes do corte. O total publicado pelo bureau inclui as ações sem valor individual.
        $datas = array_map(fn ($item) => $this->data($item['DateDistribution'] ?? null), $itens);
        arsort($datas);
        $acoes = [];
        foreach (array_slice($datas, 0, 200, true) as $indice => $data) {
            $item = $itens[$indice];
            $acoes[] = [
                'numero' => $this->texto($item['ProcessNumber'] ?? null),
                'tipo' => $this->texto($item['ProcessType'] ?? null),
                'autor' => $this->texto($item['ProcessAuthor'] ?? null),
                'vara' => $this->texto($item['Vara'] ?? null),
                'comarca' => $this->texto($item['Comarca'] ?? null),
                'uf' => $this->texto($item['State'] ?? null),
                'distribuido_em' => $data?->format('d/m/Y'),
                'situacao' => $this->texto($item['CurrentStatus'] ?? null),
                'valor' => is_numeric($item['AmountLawsuit'] ?? null) ? (float) $item['AmountLawsuit'] : null,
            ];
        }

        return $acoes;
    }

    private function data(mixed $data): ?\DateTimeImmutable
    {
        $dia = (int) ($data['Day'] ?? 0);
        $mes = (int) ($data['Month'] ?? 0);
        $ano = (int) ($data['Year'] ?? 0);

        return checkdate($mes, $dia, $ano) ? new \DateTimeImmutable("$ano-$mes-$dia") : null;
    }
}
