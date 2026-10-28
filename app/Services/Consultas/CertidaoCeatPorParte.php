<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Consultas\Providers\CeatDiretaProvider;
use App\Services\Consultas\Providers\PjeCertidoesProvider;
use App\Support\Documento;
use App\Support\Egresso\Egresso;

trait CertidaoCeatPorParte
{
    public function paramsParaParte(array $alvo, string $tribunal): array
    {
        // Destino explícito não dispensa cadastro: SP sem município nunca passa.
        if (! preg_match('/^TRT([1-9]|1[0-9]|2[0-4])$/D', $tribunal, $m)
            || CeatTrtFonte::trtDaJurisdicao($alvo) === null) {
            throw new \RuntimeException('CEAT exige UF e, em SP, município cadastrado.');
        }
        $trt = (int) $m[1];
        if (! Documento::valido((string) ($alvo['documento'] ?? ''))) {
            throw new \RuntimeException('CPF/CNPJ inválido para a CEAT.');
        }
        if ($this->provider() === 'ceat_direta') {
            $disponivel = CeatDiretaProvider::pronta($trt);
            if (($trt === 2 && trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? '')) === '')
                || ($trt === 18 && (trim((string) ($alvo['nome_solicitante'] ?? '')) === ''
                    || ! Documento::valido((string) ($alvo['cpf_solicitante'] ?? ''))))) {
                $disponivel = false;
            }
        } elseif ($this->provider() === 'pje_certidoes') {
            $disponivel = in_array($trt, PjeCertidoesProvider::trtsAtendidos(), true)
                && Egresso::pronto(PjeCertidoesProvider::ponto($trt));
        } else {
            $disponivel = $this->aplicavelPara($alvo) && $this->trtPara($alvo) === $trt;
        }
        if (! $this->pronta() || ! $disponivel) {
            throw new \RuntimeException('CEAT indisponível neste regional pelo caminho selecionado.');
        }

        return array_replace($this->params($alvo), ['trt' => $trt]);
    }

    public function vereditoDe(array $bloco): string
    {
        return in_array($bloco['status'] ?? null, ['Positiva', 'Negativa'], true)
            ? $bloco['status'] : 'Indeterminado';
    }

    public function processosDe(array $bloco): array
    {
        if ($this->vereditoDe($bloco) !== 'Positiva') {
            return [];
        }
        $lista = (array) ($bloco['processos_cnpj'] ?? []);
        foreach ((array) ($bloco['processos_por_vara'] ?? []) as $grupo) {
            if (! str_contains((string) ($grupo['vara'] ?? ''), 'homônimo')) {
                $lista = array_merge($lista, (array) ($grupo['processos'] ?? []));
            }
        }
        $numeros = [];
        foreach ($lista as $numero) {
            if (! is_scalar($numero)) {
                continue;
            }
            $cnj = preg_replace('/\D/', '', (string) $numero);
            if (strlen($cnj) === 20) {
                $numeros[] = $cnj;
            }
        }
        $numeros = array_values(array_unique($numeros));
        sort($numeros);

        return $numeros;
    }
}
