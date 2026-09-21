<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Alvará de Folha Corrida" (`tipoDocumento` 0, classe `alv`) — **só pessoa física**.
 *
 * Emitido em 2026-09-21 (código `f0…`, PDF real): o título NÃO é "certidão", é "ALVARÁ DE FOLHA
 * CORRIDA", e a fórmula da negativa é própria — *"é expedido o presente alvará de folha corrida
 * por não constar condenação criminal com trânsito em julgado ou pena ativa"*.
 *
 * 🔴 **Não é certidão de distribuição: é de CONDENAÇÃO.** Processo criminal em curso não aparece
 * aqui — só condenação com trânsito em julgado, ou pena ainda ativa. Quem quer saber se há ação
 * criminal correndo precisa de outra coisa, e o card diz isso com peso 4. Mesma ressalva das
 * criminais do TJBA e do TJDFT.
 *
 * ⚠️ O pedido por CNPJ é RECUSADO na origem, mesmo com o `<input name="cnpj">` existindo no HTML
 * com a classe deste documento: o formulário não publica o rádio PF/PJ aqui, e o servidor recusa.
 * Medido junto dos outros 11.
 */
class TjrsAlvaraFolhaCorridaFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_folha_corrida';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    protected function tipoDocumento(): string
    {
        return '0';
    }

    /** `pena ativa` — é o que separa este documento da certidão criminal (tipo 2). */
    protected function natureza(): string
    {
        return '/pena ativa/iu';
    }

    protected function objeto(): string
    {
        return 'condenação criminal com trânsito em julgado ou pena ativa';
    }

    protected function mensagemNegativa(): string
    {
        return 'O TJRS expediu o alvará de folha corrida por não constar condenação criminal com '
            .'trânsito em julgado nem pena ativa contra a parte, em todo o estado. 🔴 Processo '
            .'criminal em CURSO não é objeto deste documento.';
    }
}
