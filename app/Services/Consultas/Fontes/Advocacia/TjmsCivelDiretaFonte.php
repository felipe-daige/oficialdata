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
 * ⚠️ **O recorte é o da vendida: MS e PJ.** `uf_escopo` (`config/advocacia.php`) já bloqueia UF
 * fora de MS por construção da base — nenhum override aqui.
 *
 * A natureza sai do PDF real (certidão 596652, 2026-09-11): o TJMS escreve *"os registros de
 * distribuições de feitos cíveis"* e certifica em 1ª pessoa (*"verifiquei"*), onde o TJSP diz
 * *"verificou"* — quem trata as duas grafias é o `CertidaoSajPdf`.
 */
class TjmsCivelDiretaFonte extends TjmsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_direta';
    }

    protected function modelo(): string
    {
        return '91';
    }

    protected function natureza(): ?string
    {
        return '/^feitos c\S+veis/iu';
    }

    /**
     * 🔴 O cível NÃO ganha PF de carona da base: "PF entra quando a fase 4 tratar CPF" (decisão
     * original, 2026-09-11). A base declara `true` porque o TRIBUNAL serve PF no modelo 91 (JSON
     * de `consultarCamposPorModeloSelecionado.do`), mas ninguém protocolou PF pelo caminho direto
     * do cível ainda — diferente dos 4 modelos novos, que nascem PF-capazes-mas-gateados de
     * propósito. `TjspDistribuicaoDiretaFonteTest::TJMS não ganha PF de carona` trava isto.
     */
    protected function modeloAceitaPf(): bool
    {
        return false;
    }

    /**
     * 🔴 Sem este override, `dentroDoEscopoDeUf()` (a checagem genérica da base) leria
     * `catalogo_fontes.certidao_tjms_direta`, que NÃO EXISTE — só a vendida (`certidao_tjms`) tem
     * entrada no catálogo, porque o `CaminhoDiretoResolver` funde os dois num card só. Sem isso, um
     * alvo de SP passava pelo caminho direto do TJMS aplicando pra certidão errada.
     */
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
