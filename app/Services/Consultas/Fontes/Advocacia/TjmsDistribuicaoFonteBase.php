<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * As certidões de distribuição do TJMS pelo SAJ lido por nós, sobre a base comum
 * {@see SajDistribuicaoDiretaFonteBase}.
 *
 * Medido em 2026-09-22, GET grátis em `esaj.tjms.jus.br/sco`: os 5 modelos do
 * `<select name="entity.cdModelo">` — `91` Ação Cível (já vendido, {@see TjmsCivelDiretaFonte}),
 * `92` Ação Criminal, `93` Falência/Concordata/Rec. Judicial e Extrajudicial, `94` Ação de Crime
 * Militar e `95` Inventários e Arrolamento.
 *
 * `consultarCamposPorModeloSelecionado.do?cdModelo=N` (grátis, sem captcha) devolve a
 * obrigatoriedade por modelo — diferente do TJAL, que devolve `[null]` nos três: aqui a fonte da
 * verdade é real, não o primeiro envio. Nos 5 modelos: `nuRG` e `flGenero` são SEMPRE obrigatórios
 * (baseline desta classe); `92` e `94` (criminal, crime militar) ACRESCENTAM `nmMae`, `nmPai` e
 * `dtNascimento` — os dois modelos que envolvem antecedente pessoal, mesma separação que o TJSP faz
 * entre `58/54/52` e `6/94`. Nenhum modelo declara `nacionalidade` nem `estado_civil` (diferente do
 * TJAL/TJBA).
 *
 * 🔴 **`95` (Inventários) DECLARA `nuCNPJ`** — ao contrário do gêmeo `54` do TJSP, que é PF-only.
 * Não presumir simetria entre tribunais: `modeloAceitaPj()` fica no default (`true`) nos 5.
 *
 * `entity.cdComarca` existe no HTML do formulário mas NENHUM dos 5 modelos o declara em
 * `consultarCamposPorModeloSelecionado.do` — confirma que a certidão é ESTADUAL: nenhuma
 * subclasse envia comarca. Ver `docs/verticais/advocacia/certidoes-distribuicao-tjms.md` §1.1.
 */
abstract class TjmsDistribuicaoFonteBase extends SajDistribuicaoDiretaFonteBase
{
    protected function tribunal(): string
    {
        return 'tjms';
    }

    /** O TJMS serve pessoa física nos 5 modelos (`nuCPF`/`nuRG`/`flGenero` declarados nos 5). */
    protected function modeloAceitaPf(): bool
    {
        return true;
    }

    /**
     * Baseline dos 5 modelos: RG e gênero sempre obrigatórios. Modelo criminal/crime militar
     * acrescenta mãe, pai e nascimento — ver as subclasses.
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return ['rg' => true, 'genero' => true];
    }
}
