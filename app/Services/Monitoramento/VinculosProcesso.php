<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoVinculo;
use App\Support\DataBr;

/**
 * Converte o que a fonte já entregou em `processos.extras` — `apensos`, `apensado` e
 * `outros_numeros` — nas estruturas que a tela e a busca conseguem consumir.
 *
 * Roda no mesmo passe de persistência, sem chamada externa: os três campos vêm na mesma resposta
 * paga e eram simplesmente descartados. Ver docs/verticais/advocacia/feats/.
 */
class VinculosProcesso
{
    /**
     * Sincroniza os vínculos (apensos) de um processo a partir do `extras` já gravado.
     *
     * @return int quantos vínculos existem ao fim (não quantos foram criados)
     */
    public function sincronizar(Processo $processo): int
    {
        $extras = $processo->extras ?? [];
        $desejados = [];

        foreach ($extras['apensos'] ?? [] as $apenso) {
            if (! is_array($apenso)) {
                continue;
            }

            $numero = Processo::normalizarNumero($apenso['numero'] ?? null);

            if ($numero === '' || $numero === $processo->numero_cnj) {
                continue;
            }

            $desejados[$numero.'|'.ProcessoVinculo::TIPO_APENSO] = [
                'numero_cnj' => $numero,
                'tipo' => ProcessoVinculo::TIPO_APENSO,
                'classe' => $this->texto($apenso['classe'] ?? null),
                // O e-SAJ manda `motivo` vazio ou `-` quando não há; nenhum dos dois é motivo.
                'motivo' => $this->texto($apenso['motivo'] ?? null),
                'vinculado_em' => $this->data($apenso['apensamento'] ?? null),
            ];
        }

        // `apensado` é a ponta INVERSA e vem como string única: este processo está apensado àquele.
        $apensadoA = Processo::normalizarNumero($extras['apensado'] ?? null);

        if ($apensadoA !== '' && $apensadoA !== $processo->numero_cnj) {
            $desejados[$apensadoA.'|'.ProcessoVinculo::TIPO_APENSADO_A] = [
                'numero_cnj' => $apensadoA,
                'tipo' => ProcessoVinculo::TIPO_APENSADO_A,
                'classe' => null,
                'motivo' => null,
                'vinculado_em' => null,
            ];
        }

        foreach ($desejados as $atributos) {
            // updateOrCreate e não create: a revarredura traz os mesmos apensos toda vez, e o
            // motivo/classe pode ser preenchido depois pela origem.
            //
            // Campo NULO é retirado do update: `apensado` vem só com o número (sem classe nem
            // motivo), e a revarredura de um apenso já detalhado apagaria o que a outra ponta havia
            // preenchido. É a mesma regra declarada logo abaixo — ausência ≠ inexistência —, que
            // valia para a linha inteira e não valia para o campo.
            $mudancas = array_filter($atributos, fn ($v) => $v !== null);

            ProcessoVinculo::updateOrCreate(
                [
                    'processo_id' => $processo->id,
                    'numero_cnj' => $atributos['numero_cnj'],
                    'tipo' => $atributos['tipo'],
                ],
                $mudancas + ['processo_ligado_id' => $this->idDoLigado($processo, $atributos['numero_cnj'])],
            );
        }

        // Vínculo que a fonte parou de declarar NÃO é apagado: o e-SAJ omite campo entre varreduras
        // (a paginação instável já provou que ausência ≠ inexistência), e apagar o apenso faria a
        // tela dizer "sem processos ligados" num feito que tem — o oposto do ponto da feature.
        $this->religarPendentes($processo);

        return ProcessoVinculo::where('processo_id', $processo->id)->count();
    }

    /**
     * Liga as pontas soltas que apontam para ESTE processo.
     *
     * O apenso costuma entrar no acervo depois do principal (a relação é paginada e instável), e
     * sem isto o vínculo ficaria para sempre como "não está no seu acervo" mesmo com o processo
     * já lá.
     */
    public function religarPendentes(Processo $processo): void
    {
        ProcessoVinculo::whereNull('processo_ligado_id')
            ->where('numero_cnj', $processo->numero_cnj)
            ->whereHas('processo', fn ($q) => $q->where('user_id', $processo->user_id))
            ->update(['processo_ligado_id' => $processo->id]);
    }

    /**
     * Numerações alternativas do mesmo feito, prontas para exibir e para buscar.
     *
     * @return array{lista: list<string>, busca: ?string}
     */
    public function numerosAlternativos(Processo $processo): array
    {
        $bruto = $processo->extras['outros_numeros'] ?? null;

        // É string com vírgulas, não lista — tratar como array porque "devia ser" perde o dado.
        $partes = is_array($bruto) ? $bruto : explode(',', (string) $bruto);

        $lista = [];
        $digitos = [];

        foreach ($partes as $parte) {
            $numero = trim((string) $parte);

            if ($numero === '') {
                continue;
            }

            $so = Processo::normalizarNumero($numero);

            // O próprio número do processo vem repetido dentro de `outros_numeros` — exibi-lo como
            // "também conhecido como" seria mostrar ao usuário o número que já está no título.
            if ($so === '' || $so === $processo->numero_cnj || in_array($so, $digitos, true)) {
                continue;
            }

            $lista[] = $numero;
            $digitos[] = $so;
        }

        return [
            'lista' => $lista,
            'busca' => $digitos === [] ? null : implode(',', $digitos),
        ];
    }

    private function idDoLigado(Processo $processo, string $numero): ?int
    {
        return Processo::where('user_id', $processo->user_id)
            ->where('numero_cnj', $numero)
            ->value('id');
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return ($texto === '' || $texto === '-') ? null : $texto;
    }

    /** `dd/mm/aaaa` da origem. `DataBr::parse` porque `Carbon::parse` leria 03/08 como 8 de março. */
    private function data(mixed $valor): ?string
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        return DataBr::parse(trim($valor))?->toDateString();
    }
}
