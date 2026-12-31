<?php

namespace App\Services\Investigacao\Cruzamento;

/**
 * Normalização determinística (abordagem A): converte o valor de um átomo numa
 * CHAVE DE MATCH estável por tipo. Dois átomos com a mesma chave são "o mesmo
 * dado" e corroboram um ao outro. Sem fuzzy.
 */
class Normalizador
{
    public function chave(AtomoFonte $a): string
    {
        return match ($a->tipo) {
            'telefone' => preg_replace('/^55(?=\d{10,11}$)/', '', $this->digitos($a->valor)),
            'endereco' => $this->endereco($a),
            'nome' => $this->texto($a->valor),
            'nascimento' => $this->data($a->valor),
            'situacao' => $this->texto($a->valor),
            default => $this->texto($a->valor),
        };
    }

    private function endereco(AtomoFonte $a): string
    {
        $cep = $this->digitos((string) ($a->dados['cep'] ?? ''));
        $numero = $this->digitos((string) ($a->dados['numero'] ?? ''));

        if ($cep === '') {
            // tenta extrair CEP do texto (ex.: "... CEP 29000-000")
            if (preg_match('/(\d{5})-?(\d{3})/', $a->valor, $m)) {
                $cep = $m[1].$m[2];
            }
        }
        if ($numero === '' && preg_match('/,\s*(\d+)/', $a->valor, $m)) {
            $numero = $m[1];
        }

        if ($cep !== '') {
            return 'cep:'.$cep.':'.$numero;
        }

        // Fallback sem CEP: texto normalizado inteiro (não colapsa endereços distintos).
        return 'txt:'.$this->texto($a->valor);
    }

    private function digitos(string $v): string
    {
        return (string) preg_replace('/\D/', '', $v);
    }

    private function data(string $v): string
    {
        $d = $this->digitos($v);
        // YYYYMMDD -> Y-m-d; DDMMYYYY -> idem
        if (strlen($d) === 8) {
            if (str_starts_with($d, '19') || str_starts_with($d, '20')) {
                return substr($d, 0, 4).'-'.substr($d, 4, 2).'-'.substr($d, 6, 2);
            }

            return substr($d, 4, 4).'-'.substr($d, 2, 2).'-'.substr($d, 0, 2);
        }

        return $d;
    }

    private function texto(string $v): string
    {
        $v = mb_strtoupper(trim($v));
        $v = $this->semAcento($v);
        $v = (string) preg_replace('/[^A-Z0-9 ]/', '', $v);

        return (string) preg_replace('/\s+/', ' ', $v);
    }

    private function semAcento(string $v): string
    {
        $de = ['Á', 'À', 'Â', 'Ã', 'Ä', 'É', 'Ê', 'È', 'Ë', 'Í', 'Ì', 'Î', 'Ï', 'Ó', 'Ô', 'Õ', 'Ò', 'Ö', 'Ú', 'Ù', 'Û', 'Ü', 'Ç', 'Ñ'];
        $pa = ['A', 'A', 'A', 'A', 'A', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I', 'O', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U', 'C', 'N'];

        return str_replace($de, $pa, $v);
    }
}
