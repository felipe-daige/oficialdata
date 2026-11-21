<?php

namespace App\Services\Investigacao\Cruzamento;

/**
 * Cruza as fontes JÁ RODADAS de um alvo. Para cada átomo (endereço, telefone)
 * conta quantas FONTES distintas o confirmam (corroboração); para os campos
 * singulares (nome, nascimento, situação) aponta divergência quando as fontes
 * discordam. Leitura pura: recebe os resultados prontos, não consulta nem cobra.
 *
 * 🔴 Não deduplica apagando ocorrência — a contagem de fontes É o sinal.
 */
class CruzamentoFontesService
{
    /** Tipos multi-ocorrência (corroboração por contagem). */
    private const MULTI = ['endereco', 'telefone'];

    /** Campos singulares por alvo (divergência quando discordam). */
    private const SINGULAR = ['nome', 'nascimento', 'situacao'];

    public function __construct(
        private readonly ExtratorAtomos $extrator = new ExtratorAtomos,
        private readonly Normalizador $norm = new Normalizador,
    ) {}

    /**
     * @param  iterable<array{chave:string,resultado:array}>  $resultados
     * @return array{multi: list<array>, identidade: list<array>}
     */
    public function cruzar(iterable $resultados): array
    {
        /** @var AtomoFonte[] $atomos */
        $atomos = [];
        foreach ($resultados as $item) {
            $chave = (string) ($item['chave'] ?? '');
            $resultado = (array) ($item['resultado'] ?? []);
            foreach ($this->extrator->extrair($chave, $resultado) as $a) {
                $atomos[] = $a;
            }
        }

        return [
            'multi' => $this->multi($atomos),
            'identidade' => $this->identidade($atomos),
        ];
    }

    /** @param AtomoFonte[] $atomos */
    private function multi(array $atomos): array
    {
        $grupos = [];
        foreach ($atomos as $a) {
            if (! in_array($a->tipo, self::MULTI, true)) {
                continue;
            }
            $chave = $a->tipo.'|'.$this->norm->chave($a);
            if (! isset($grupos[$chave])) {
                $grupos[$chave] = ['tipo' => $a->tipo, 'valor' => $a->valor, 'chave' => $chave, 'fontes' => []];
            }
            if (! in_array($a->fonte, $grupos[$chave]['fontes'], true)) {
                $grupos[$chave]['fontes'][] = $a->fonte;
            }
        }

        $itens = array_map(function (array $g) {
            $g['ocorrencias'] = count($g['fontes']);

            return $g;
        }, array_values($grupos));

        usort($itens, fn ($x, $y) => $y['ocorrencias'] <=> $x['ocorrencias']);

        return $itens;
    }

    /** @param AtomoFonte[] $atomos */
    private function identidade(array $atomos): array
    {
        $saida = [];
        foreach (self::SINGULAR as $campo) {
            $valores = [];
            foreach ($atomos as $a) {
                if ($a->tipo !== $campo) {
                    continue;
                }
                $ch = $this->norm->chave($a);
                if (! isset($valores[$ch])) {
                    $valores[$ch] = ['valor' => $a->valor, 'fontes' => []];
                }
                if (! in_array($a->fonte, $valores[$ch]['fontes'], true)) {
                    $valores[$ch]['fontes'][] = $a->fonte;
                }
            }
            if ($valores === []) {
                continue;
            }
            $lista = array_values($valores);
            $saida[] = [
                'campo' => $campo,
                'valores' => $lista,
                'divergencia' => count($lista) > 1,
            ];
        }

        return $saida;
    }
}
