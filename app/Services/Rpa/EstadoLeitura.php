<?php

namespace App\Services\Rpa;

/**
 * TRÊS ESTADOS, NUNCA DOIS — invariante 1 da camada RPA (docs/plataforma/rpa/README.md).
 *
 * `SUCESSO` exige marcador POSITIVO na página. `VAZIO` exige o texto EXPLÍCITO de "nenhuma
 * ocorrência". Qualquer outra coisa é `FALHA`.
 *
 * 🔴 A razão é dinheiro e é reputação: tela quebrada virando "nada consta" sai num laudo
 * patrimonial que o advogado leva para execução. É a mesma classe de defeito já corrigida na
 * Busca de Bens (`docs/produtos/busca-de-bens/README.md` §1) — lá a regra é "fonte que falhou não
 * gera bem"; aqui é "página que não se provou não gera 'nada consta'".
 *
 * O contrato oficial resolve isso de graça com `QtdeOcorrencias = -1`. O RPA tem de reconstruir na
 * mão, e é por isso que a construção passa por `deMarcadores()` e não por um `if` solto.
 */
enum EstadoLeitura: string
{
    case SUCESSO = 'SUCESSO';
    case VAZIO = 'VAZIO';
    case FALHA = 'FALHA';

    /**
     * O único construtor que a regra de negócio deve usar.
     *
     * Repare que não existe caminho para `VAZIO` sem o texto explícito, nem para `SUCESSO` sem
     * marcador positivo: os dois exigem prova, e a ausência de prova cai em `FALHA`.
     */
    public static function deMarcadores(bool $marcadorPositivo, bool $textoNenhumaOcorrencia): self
    {
        // Os dois ao mesmo tempo é contradição da própria página — e contradição não é resultado.
        if ($marcadorPositivo && $textoNenhumaOcorrencia) {
            return self::FALHA;
        }

        if ($marcadorPositivo) {
            return self::SUCESSO;
        }

        if ($textoNenhumaOcorrencia) {
            return self::VAZIO;
        }

        return self::FALHA;
    }

    public static function de(?string $valor): self
    {
        return self::tryFrom((string) $valor) ?? self::FALHA;
    }

    /** `VAZIO` é resposta legítima do cartório: "procuramos e não há". Não é erro. */
    public function respondeu(): bool
    {
        return $this !== self::FALHA;
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::SUCESSO => 'Encontrou ocorrência',
            self::VAZIO => 'Nenhuma ocorrência',
            self::FALHA => 'Não foi possível ler',
        };
    }
}
