<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS · WEB - Ação Cível (modelo 91) pelo SAJ lido por nós — caminho de execução da
 * `certidao_tjms`, que hoje está construída e NÃO liberada.
 *
 * Medido em 2026-09-11: `esaj.tjms.jus.br/sco` responde os MESMOS endpoints do TJSP, com chave de
 * captcha própria e os modelos 91 (cível), 92 (criminal), 93 (falências), 94 (crime militar) e
 * 95 (inventários). A revenda vende só o cível, e é o que este caminho cobre.
 *
 * ⚠️ **O recorte é o da vendida: MS e PJ.** A certidão cobre o estado inteiro e o formulário não
 * exige comarca — o `comarca` que a revenda pede é param DELA. Alargar o alvo aqui mudaria o
 * produto, não o caminho.
 *
 * A natureza sai do PDF real (certidão 596652, 2026-09-11): o TJMS escreve *"os registros de
 * distribuições de feitos cíveis"* e certifica em 1ª pessoa (*"verifiquei"*), onde o TJSP diz
 * *"verificou"* — quem trata as duas grafias é o `CertidaoSajPdf`.
 */
class TjmsCivelDiretaFonte extends SajDistribuicaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_direta';
    }

    protected function tribunal(): string
    {
        return 'tjms';
    }

    protected function modelo(): string
    {
        return '91';
    }

    protected function natureza(): ?string
    {
        return '/^feitos c\S+veis/iu';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->ehMs($alvo) && parent::aplicavelPara($alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->ehMs($alvo)
            ? parent::motivoIndisponivel($alvo)
            : 'A certidão do TJMS só se aplica a empresas de Mato Grosso do Sul.';
    }

    private function ehMs(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === 'MS';
    }
}
