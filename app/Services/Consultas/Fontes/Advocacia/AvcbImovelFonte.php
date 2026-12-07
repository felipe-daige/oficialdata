<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Support\MunicipiosIbge;

/**
 * AVCB/CLCB do Corpo de Bombeiros de SP pelo endereço DIGITADO do imóvel (07/12/2026).
 *
 * Irmã da `pm_sp_licenca_bombeiros`: mesma origem (Via Fácil da PM-SP), mesmo provider próprio
 * `bombeiros_sp` (R$ 0 de origem + captcha de imagem), mesmo envelope e mesmo card. Muda só a
 * ENTRADA: lá o endereço é o da SEDE, vindo da consulta cadastral do CNPJ; aqui é o do imóvel,
 * digitado (`imovel_logradouro`, `imovel_numero`, `imovel_cidade`), para PF e PJ.
 *
 * Por que irmã e não a mesma fonte com campos opcionais: a mãe roda em kits e pacotes de CNPJ, e
 * campo opcional por tipo de pessoa não existe na tela. Ler os campos do cadastro aqui também está
 * fora de questão: `logradouro`, `numero_endereco` e `municipio` são reescritos pelo cadastro da
 * Receita no job, e a rua do imóvel iria com a cidade da sede. Desenho:
 * `docs/superpowers/specs/2026-12-07-avcb-por-endereco-design.md` (local).
 *
 * Continua sendo fonte de DADO: ausência de AVCB não é irregularidade por si.
 */
final class AvcbImovelFonte extends PmSpLicencaBombeirosFonte implements FonteCoberturaAlvo
{
    public function chave(): string
    {
        return 'avcb_imovel';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    protected function logradouro(array $alvo): string
    {
        return trim((string) ($alvo['imovel_logradouro'] ?? ''));
    }

    protected function numero(array $alvo): string
    {
        return trim((string) ($alvo['imovel_numero'] ?? ''));
    }

    /**
     * Grafia oficial do IBGE ("Guarujá"), ou vazio quando a cidade não é de SP. O provider compara
     * sem acento, então a grafia com acento chega igual à da base da PM.
     */
    protected function municipio(array $alvo): string
    {
        return MunicipiosIbge::canonico('SP', $this->cidadeDigitada($alvo)) ?? '';
    }

    public function foraDeCobertura(array $alvo): ?string
    {
        if ($this->cidadeDigitada($alvo) === '' || $this->municipio($alvo) !== '') {
            return null;
        }

        return 'O AVCB é consultado no Corpo de Bombeiros do estado de São Paulo. Só municípios de SP.';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->foraDeCobertura($alvo)
            ?? 'O AVCB do imóvel é consultado pelo endereço: informe logradouro, número e município '
                .'do imóvel (estado de São Paulo).';
    }

    private function cidadeDigitada(array $alvo): string
    {
        return trim((string) ($alvo['imovel_cidade'] ?? ''));
    }
}
