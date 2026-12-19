<?php

namespace App\Services\Investigacao\Cruzamento;

/**
 * Lê o `resultado` jsonb de uma fonte e devolve os átomos tipados que ela contém.
 * Um adaptador por chave de fonte. Fonte sem adaptador, ou resultado vazio → [].
 * Leitura pura: não dispara nada, não cobra.
 */
class ExtratorAtomos
{
    /** @return AtomoFonte[] */
    public function extrair(string $chaveFonte, array $resultado): array
    {
        if ($resultado === []) {
            return [];
        }

        return match ($chaveFonte) {
            'investigativa_cpf' => $this->investigativaCpf($resultado),
            'cadastro_quod' => $this->cadastroQuod($resultado),
            'titular_telefone' => $this->titularTelefone($resultado),
            default => [],
        };
    }

    /** @return AtomoFonte[] */
    private function investigativaCpf(array $r): array
    {
        $f = 'investigativa_cpf';
        $atomos = [];

        $atomos = array_merge($atomos, $this->identidade($r['nome'] ?? null, $r['nascimento'] ?? null, $r['status_receita'] ?? null, $f));

        foreach ((array) ($r['enderecos'] ?? []) as $e) {
            // A investigativa grava endereço como STRING formatada; toleramos também
            // o shape estruturado (chaves soltas) por robustez.
            $atomo = is_array($e)
                ? $this->enderecoEstruturado($e, $f)
                : (trim((string) $e) !== '' ? new AtomoFonte('endereco', trim((string) $e), $f) : null);
            if ($atomo !== null) {
                $atomos[] = $atomo;
            }
        }

        foreach ((array) ($r['telefones'] ?? []) as $t) {
            $numero = is_array($t) ? ($t['numero'] ?? null) : $t;
            if ($numero !== null && $numero !== '') {
                $atomos[] = new AtomoFonte('telefone', (string) $numero, $f);
            }
        }

        return $atomos;
    }

    /** @return AtomoFonte[] */
    private function cadastroQuod(array $r): array
    {
        $f = 'cadastro_quod';
        $atomos = $this->identidade($r['nome'] ?? null, $r['data_nascimento'] ?? null, $r['situacao_origem'] ?? null, $f);

        foreach ((array) ($r['registros'] ?? []) as $reg) {
            if (! is_array($reg)) {
                continue;
            }
            $contato = is_string($reg['contato'] ?? null) ? trim($reg['contato']) : '';
            if ($contato === '') {
                continue;
            }
            $tipo = $reg['tipo'] ?? null;
            if ($tipo === 'Endereço') {
                // `visto_em` (dd/mm/aaaa) é a última vez que o bureau viu a pessoa ali: é o que
                // elege o endereço mais provável. A ordem da lista não indica recência.
                $atomos[] = new AtomoFonte('endereco', $contato, $f, array_filter(['visto_em' => $this->dataIso($reg['visto_em'] ?? null)]));
            } elseif ($tipo === 'Telefone') {
                $atomos[] = new AtomoFonte('telefone', $contato, $f, array_filter(['visto_em' => $this->dataIso($reg['visto_em'] ?? null)]));
            }
        }

        return $atomos;
    }

    /** @return AtomoFonte[] */
    private function titularTelefone(array $r): array
    {
        $f = 'titular_telefone';
        $atomos = [];

        if (($tel = $r['telefone'] ?? null) !== null && $tel !== '') {
            $atomos[] = new AtomoFonte('telefone', (string) $tel, $f);
        }
        if (($nome = $r['titular_nome'] ?? null) !== null && $nome !== '') {
            $atomos[] = new AtomoFonte('nome', (string) $nome, $f);
        }
        $end = $this->enderecoEstruturado($r, $f, $r['endereco'] ?? null);
        if ($end !== null) {
            $atomos[] = $end;
        }

        return $atomos;
    }

    /** @return AtomoFonte[] */
    private function identidade(?string $nome, ?string $nascimento, ?string $situacao, string $fonte): array
    {
        $atomos = [];
        foreach (['nome' => $nome, 'nascimento' => $nascimento, 'situacao' => $situacao] as $tipo => $valor) {
            $valor = $valor === null ? '' : trim((string) $valor);
            if ($valor !== '') {
                $atomos[] = new AtomoFonte($tipo, $valor, $fonte);
            }
        }

        return $atomos;
    }

    /**
     * Monta um átomo de endereço a partir de campos estruturados. `$textoPronto`
     * usa um display já formatado quando a fonte o fornece (titular_telefone).
     */
    private function enderecoEstruturado(array $e, string $fonte, ?string $textoPronto = null): ?AtomoFonte
    {
        $logradouro = $this->str($e['logradouro'] ?? null);
        $numero = $this->str($e['numero'] ?? null);
        $cidade = $this->str($e['municipio'] ?? $e['cidade'] ?? null);
        $uf = $this->str($e['uf'] ?? null);
        $cep = $this->str($e['cep'] ?? null);
        $complemento = $this->str($e['complemento'] ?? null);

        $display = $textoPronto !== null && trim($textoPronto) !== ''
            ? trim($textoPronto)
            : trim(implode(', ', array_filter([
                trim($logradouro.($numero !== '' ? ', '.$numero : '')),
                implode('/', array_filter([$cidade, $uf])),
            ], fn ($v) => $v !== '')));

        if ($display === '') {
            return null;
        }

        return new AtomoFonte('endereco', $display, $fonte, array_filter([
            'cep' => $cep,
            'numero' => $numero,
            'cidade' => $cidade,
            'complemento' => $complemento,
        ], fn ($v) => $v !== ''));
    }

    /** "03/12/2026" → "2026-12-03"; qualquer outra coisa → null. */
    private function dataIso(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', trim($v), $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? $m[3].'-'.$m[2].'-'.$m[1] : null;
    }

    private function str(mixed $v): string
    {
        return $v === null ? '' : trim((string) $v);
    }
}
