<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteRecusaDefinitiva;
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
 * Receita no job, e a rua do imóvel iria com a cidade da sede. Contrato da origem e desfechos:
 * `docs/provedores/bombeiros-sp/bombeiros-sp.md`.
 *
 * Continua sendo fonte de DADO: ausência de AVCB não é irregularidade por si.
 */
final class AvcbImovelFonte extends PmSpLicencaBombeirosFonte implements FonteCoberturaAlvo, FonteRecusaDefinitiva
{
    /** Logradouro: letras, dígitos ("Rua 25 de Março"), espaço e a pontuação de endereço. */
    private const FORMATO_LOGRADOURO = "/^[\\pL\\d\\s.'\\-\\/ºª°]{1,120}$/u";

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
        $cidade = $this->cidadeDigitada($alvo);
        if ($cidade === '' || $this->municipio($alvo) !== '') {
            return null;
        }

        return "Não achamos \"{$cidade}\" entre os municípios do estado de São Paulo. Confira a grafia "
            .'(o nome oficial, por exemplo "Embu das Artes"): o AVCB é consultado no Corpo de Bombeiros de SP.';
    }

    /**
     * Formato do endereço, conferido ANTES de cobrar em todo caminho (tela, API, reconsulta). Na
     * tela o POST já barra; na API os parâmetros só chegam aparados, e "s/n" iria à origem gastar o
     * captcha para voltar sem resultado. Campo vazio não é recusa: é "falta dado", da matriz.
     */
    public function recusaDefinitiva(array $alvo): ?string
    {
        $numero = $this->numero($alvo);
        if ($numero !== '' && preg_match('/^\d{1,6}$/', $numero) !== 1) {
            return 'Número do imóvel: informe só dígitos, até 6 (sem letra, complemento ou "s/n").';
        }

        $logradouro = $this->logradouro($alvo);
        if ($logradouro !== '' && preg_match(self::FORMATO_LOGRADOURO, $logradouro) !== 1) {
            return 'Logradouro do imóvel: use só o nome da rua (letras, números e pontuação de endereço), '
                .'até 120 caracteres.';
        }

        return null;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->recusaDefinitiva($alvo) === null && parent::aplicavelPara($alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->recusaDefinitiva($alvo)
            ?? $this->foraDeCobertura($alvo)
            ?? 'O AVCB do imóvel é consultado pelo endereço: informe logradouro, número e município '
                .'do imóvel (estado de São Paulo).';
    }

    private function cidadeDigitada(array $alvo): string
    {
        return trim((string) ($alvo['imovel_cidade'] ?? ''));
    }
}
